<?php
/**
 * Checks a WordPress export file before it is imported, and maps its templates.
 *
 * @package AryanX\Axle\PageTemplateUsage
 */

namespace AryanX\Axle\PageTemplateUsage;

defined( 'ABSPATH' ) || exit;

/**
 * An export file carries the template each page used on the old site. The
 * importer stores that value as it is, so every page that names a template this
 * theme lacks quietly shows the default layout. This reads the file with
 * XMLReader, one item at a time, lists the templates it expects with item
 * counts and whether the theme has them, keeps a plan that says what to use
 * instead, and applies the plan while the real import runs. The result is one
 * history batch with the source "Import".
 */
final class ImportCheck implements Service {

	/**
	 * Option that holds the last check and the plan.
	 */
	public const OPTION = 'axle_page_template_usage_import_plan';

	/**
	 * How long a plan waits for the import, in days.
	 */
	private const TTL_DAYS = 7;

	/**
	 * Shared template data.
	 *
	 * @var Templates
	 */
	private Templates $templates;

	/**
	 * Template history.
	 *
	 * @var History
	 */
	private History $history;

	/**
	 * Missing template finder, for its closest-template suggestion.
	 *
	 * @var Missing
	 */
	private Missing $missing;

	/**
	 * What enter() returned for the running import.
	 *
	 * @var array{source: string, batch: string, user: int|null}|null
	 */
	private ?array $previous = null;

	/**
	 * Whether an import is being recorded.
	 *
	 * @var bool
	 */
	private bool $recording = false;

	/**
	 * Batch ID of the running import.
	 *
	 * @var string
	 */
	private string $batch = '';

	/**
	 * Pages whose template was changed by the plan during the running import.
	 *
	 * @var int
	 */
	private int $applied = 0;

	/**
	 * Sets up the service.
	 *
	 * @param Templates $templates Shared template data.
	 * @param History   $history   Template history.
	 * @param Missing   $missing   Missing template finder.
	 */
	public function __construct( Templates $templates, History $history, Missing $missing ) {
		$this->templates = $templates;
		$this->history   = $history;
		$this->missing   = $missing;
	}

	/**
	 * Hooks into the WordPress importer.
	 */
	public function register(): void {
		add_action( 'import_start', array( $this, 'start_import' ) );
		add_filter( 'wp_import_post_meta', array( $this, 'map_post_meta' ), 10, 3 );
		add_action( 'import_end', array( $this, 'end_import' ) );
	}

	/**
	 * Whether the current user may check an import and keep a plan for it.
	 *
	 * Needs the plugin capability and core's own import capability. WP-CLI has no user and is trusted.
	 *
	 * @return bool
	 */
	public static function can_use(): bool {
		$allowed = 0 === get_current_user_id() && defined( 'WP_CLI' ) && WP_CLI ? true : ( current_user_can( 'import' ) && current_user_can( Admin\ReportPage::capability() ) );

		/**
		 * Filters whether the current user may check an export file and keep a plan for its import.
		 *
		 * @param bool $allowed Default: the import capability and the Axle Page Template Usage one.
		 */
		return (bool) apply_filters( 'axle_page_template_usage_can_import_check', $allowed );
	}

	// The DOM and XMLReader classes have camelCase properties.
	// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase

	/**
	 * Reads an export file and lists the templates it expects.
	 *
	 * Items are read one at a time, so a file of hundreds of megabytes needs
	 * little memory. Items with a status that stays off the site (drafts by
	 * default) and items of a post type this site or this theme does not
	 * template are counted apart and never changed.
	 *
	 * @param string $file Path of the export file.
	 * @return array{rows: array<int, array<string, mixed>>, items: int, ignored: int}|\WP_Error
	 */
	public function scan( string $file ) {
		if ( '' === $file || ! is_readable( $file ) || ! class_exists( '\XMLReader' ) ) {
			return new \WP_Error( 'axle_page_template_usage_import_unreadable', __( 'The file could not be read.', 'axle-page-template-usage' ) );
		}

		/**
		 * Filters the item statuses an import check looks at.
		 *
		 * Items with any other status are left alone: the plan does not change their template.
		 *
		 * @param string[] $statuses Default publish, future, private and pending.
		 */
		$statuses = array_map( 'strval', (array) apply_filters( 'axle_page_template_usage_import_statuses', array( 'publish', 'future', 'private', 'pending' ) ) );

		$previous = libxml_use_internal_errors( true );
		$reader   = new \XMLReader();
		// No entity substitution and no network: an export file is data, not a place to fetch things from.
		if ( ! $reader->open( $file, null, LIBXML_NONET | LIBXML_COMPACT ) ) {
			libxml_use_internal_errors( $previous );
			return new \WP_Error( 'axle_page_template_usage_import_unreadable', __( 'The file could not be read.', 'axle-page-template-usage' ) );
		}

		$counts  = array();
		$items   = 0;
		$ignored = 0;
		$seen    = false;
		while ( $reader->read() ) {
			if ( \XMLReader::ELEMENT !== $reader->nodeType ) {
				continue;
			}
			if ( 'item' !== $reader->name ) {
				continue;
			}

			$seen = true;
			$data = $this->read_item( $reader );
			if ( null === $data ) {
				continue;
			}

			++$items;
			if ( '' === $data['template'] || $this->templates->is_default( $data['template'] ) ) {
				continue;
			}

			if ( ! in_array( $data['status'], $statuses, true ) || ! post_type_exists( $data['type'] ) || array() === $this->templates->get_templates( $data['type'] ) ) {
				++$ignored;
				continue;
			}

			$counts[ $data['type'] ][ $data['template'] ] = ( $counts[ $data['type'] ][ $data['template'] ] ?? 0 ) + 1;
		}

		$failed = (bool) libxml_get_errors();
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		$reader->close();

		if ( ! $seen && $failed ) {
			return new \WP_Error( 'axle_page_template_usage_import_invalid', __( 'That does not look like a WordPress export file.', 'axle-page-template-usage' ) );
		}

		$rows = array();
		foreach ( $counts as $type => $by_template ) {
			arsort( $by_template );
			foreach ( $by_template as $template => $count ) {
				$exists = isset( $this->templates->get_templates( $type )[ $template ] );
				$name   = $this->templates->get_name( $type, $template );
				$row    = array(
					'post_type' => (string) $type,
					'template'  => (string) $template,
					'name'      => null !== $name ? $name : (string) $template,
					'count'     => (int) $count,
					'exists'    => $exists,
					'suggest'   => $exists ? '' : $this->missing->suggest( (string) $type, (string) $template )['template'],
				);
				$rows[] = $row;
			}
		}

		$result = array(
			'rows'    => $rows,
			'items'   => $items,
			'ignored' => $ignored,
		);

		/**
		 * Fires after an export file was read and its templates listed.
		 *
		 * @param array<string, mixed> $result rows (post_type, template, name, count, exists, suggest), items and ignored.
		 */
		do_action( 'axle_page_template_usage_import_checked', $result );

		return $result;
	}

	/**
	 * Reads the post type, status and template of the item the reader is on.
	 *
	 * @param \XMLReader $reader Reader on an item element.
	 * @return array{type: string, status: string, template: string}|null Null when the item cannot be read.
	 */
	private function read_item( \XMLReader $reader ): ?array {
		$document = new \DOMDocument();
		$node     = $reader->expand( $document );
		if ( ! $node instanceof \DOMNode ) {
			return null;
		}

		$type     = '';
		$status   = '';
		$template = '';
		foreach ( $node->childNodes as $child ) {
			if ( 'wp:post_type' === $child->nodeName ) {
				$type = trim( $child->textContent );
			} elseif ( 'wp:status' === $child->nodeName ) {
				$status = trim( $child->textContent );
			} elseif ( 'wp:postmeta' === $child->nodeName ) {
				$key   = '';
				$value = '';
				foreach ( $child->childNodes as $part ) {
					if ( 'wp:meta_key' === $part->nodeName ) {
						$key = trim( $part->textContent );
					} elseif ( 'wp:meta_value' === $part->nodeName ) {
						$value = trim( $part->textContent );
					}
				}
				if ( Templates::META_KEY === $key ) {
					$template = $value;
				}
			}
		}

		return array(
			'type'     => sanitize_key( $type ),
			'status'   => sanitize_key( $status ),
			'template' => $template,
		);
	}

	// phpcs:enable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase

	/**
	 * The saved check and plan, unless it is too old.
	 *
	 * @return array{created: int, items: int, ignored: int, rows: array<int, array<string, mixed>>, map: array<string, array<string, string>>}|null
	 */
	public function get_plan(): ?array {
		$plan = get_option( self::OPTION );
		if ( ! is_array( $plan ) || ! isset( $plan['rows'], $plan['created'] ) ) {
			return null;
		}

		/**
		 * Filters how many days a checked export file waits for its import.
		 *
		 * @param int $days Default 7. After that the plan is ignored and removed.
		 */
		$days = max( 1, (int) apply_filters( 'axle_page_template_usage_import_plan_days', self::TTL_DAYS ) );
		if ( (int) $plan['created'] + $days * DAY_IN_SECONDS < time() ) {
			$this->clear_plan();
			return null;
		}

		$plan['map']     = is_array( $plan['map'] ?? null ) ? $plan['map'] : array();
		$plan['items']   = (int) ( $plan['items'] ?? 0 );
		$plan['ignored'] = (int) ( $plan['ignored'] ?? 0 );

		return $plan;
	}

	/**
	 * Keeps the result of a check, with no choices yet, replacing an earlier one.
	 *
	 * @param array<string, mixed> $result What scan() returned.
	 */
	public function store_check( array $result ): void {
		update_option(
			self::OPTION,
			array(
				'created' => time(),
				'items'   => (int) $result['items'],
				'ignored' => (int) $result['ignored'],
				'rows'    => $result['rows'],
				'map'     => array(),
			),
			false
		);
	}

	/**
	 * Saves what to use instead of each missing template.
	 *
	 * Only templates the check found and the theme lacks can be mapped, and only
	 * to a template the theme has or the default. An empty choice means "leave it
	 * as it is". The plan covers the post types given, so someone who cannot edit
	 * a post type never plans for it.
	 *
	 * @param array<string, mixed> $choices Post type => template => replacement.
	 * @param string[]|null        $types   Post types the user may plan for. Null for all.
	 * @return array<string, array<string, string>>|\WP_Error The saved map.
	 */
	public function save_map( array $choices, ?array $types = null ) {
		$plan = $this->get_plan();
		if ( null === $plan ) {
			return new \WP_Error( 'axle_page_template_usage_import_no_check', __( 'Check an export file first.', 'axle-page-template-usage' ) );
		}

		$map = array();
		foreach ( $plan['rows'] as $row ) {
			$type = (string) $row['post_type'];
			$from = (string) $row['template'];
			if ( ! empty( $row['exists'] ) || ( null !== $types && ! in_array( $type, $types, true ) ) ) {
				continue;
			}

			$to = $choices[ $type ][ $from ] ?? null;
			if ( ! is_string( $to ) || '' === $to ) {
				continue;
			}

			if ( ! $this->templates->is_default( $to ) && ! isset( $this->templates->get_templates( $type )[ $to ] ) ) {
				return new \WP_Error( 'axle_page_template_usage_unknown_template', __( 'The theme does not have that template.', 'axle-page-template-usage' ) );
			}

			$map[ $type ][ $from ] = $this->templates->is_default( $to ) ? Templates::DEFAULT_TEMPLATE : $to;
		}

		$plan['map'] = $map;
		update_option( self::OPTION, $plan, false );

		/**
		 * Fires after the plan for an import was saved.
		 *
		 * @param array<string, array<string, string>> $map Post type => template in the file => template to use.
		 */
		do_action( 'axle_page_template_usage_import_plan_saved', $map );

		return $map;
	}

	/**
	 * Removes the check and the plan.
	 */
	public function clear_plan(): void {
		if ( false !== get_option( self::OPTION ) ) {
			delete_option( self::OPTION );

			/**
			 * Fires after the plan for an import was removed.
			 */
			do_action( 'axle_page_template_usage_import_plan_cleared' );
		}
	}

	/**
	 * Starts recording the import as one history batch, when a plan waits for it.
	 */
	public function start_import(): void {
		$plan = $this->get_plan();
		if ( null === $plan || array() === $plan['map'] || $this->recording ) {
			return;
		}

		$this->recording = true;
		$this->applied   = 0;
		$this->batch     = $this->history->new_batch();
		$this->previous  = $this->history->enter( 'import', $this->batch );
	}

	/**
	 * Swaps the template of an imported item for the one the plan chose.
	 *
	 * Runs for each item, from the importer's own filter. Items with a status the
	 * check ignores, post types without templates and values the plan does not
	 * name are left as they come.
	 *
	 * @param mixed $postmeta Meta of the item: arrays with key and value.
	 * @param mixed $post_id  ID the item was saved under.
	 * @param mixed $post     The item as the importer read it.
	 * @return mixed
	 */
	public function map_post_meta( $postmeta, $post_id = 0, $post = array() ) {
		if ( ! $this->recording || ! is_array( $postmeta ) || ! is_array( $post ) ) {
			return $postmeta;
		}

		$plan = $this->get_plan();
		$type = sanitize_key( (string) ( $post['post_type'] ?? '' ) );
		if ( null === $plan || ! isset( $plan['map'][ $type ] ) ) {
			return $postmeta;
		}

		/** This filter is documented in src/ImportCheck.php */
		$statuses = array_map( 'strval', (array) apply_filters( 'axle_page_template_usage_import_statuses', array( 'publish', 'future', 'private', 'pending' ) ) );
		$status   = sanitize_key( (string) ( $post['status'] ?? $post['post_status'] ?? '' ) );
		if ( ! in_array( $status, $statuses, true ) ) {
			return $postmeta;
		}

		foreach ( $postmeta as $index => $meta ) {
			if ( ! is_array( $meta ) || Templates::META_KEY !== ( $meta['key'] ?? '' ) ) {
				continue;
			}

			$from = (string) ( $meta['value'] ?? '' );
			if ( ! isset( $plan['map'][ $type ][ $from ] ) ) {
				continue;
			}

			$to = (string) $plan['map'][ $type ][ $from ];

			/**
			 * Filters the template an imported item gets instead of the one in the file.
			 *
			 * @param string $to        Template the plan chose.
			 * @param string $from      Template in the export file.
			 * @param string $post_type Post type.
			 * @param int    $post_id   ID the item was saved under.
			 */
			$to = (string) apply_filters( 'axle_page_template_usage_import_template', $to, $from, $type, (int) $post_id );
			if ( $this->templates->is_default( $to ) ) {
				$to = Templates::DEFAULT_TEMPLATE;
			} elseif ( ! isset( $this->templates->get_templates( $type )[ $to ] ) ) {
				// A filter must not store a template the theme lacks: that is the problem this solves.
				continue;
			}

			$postmeta[ $index ]['value'] = $to;
			++$this->applied;

			/**
			 * Fires when an imported item got another template than the one in the file.
			 *
			 * @param int    $post_id   ID the item was saved under.
			 * @param string $from      Template in the export file.
			 * @param string $to        Template stored.
			 * @param string $post_type Post type.
			 */
			do_action( 'axle_page_template_usage_import_mapped', (int) $post_id, $from, $to, $type );
		}

		return $postmeta;
	}

	/**
	 * Ends the import: writes the history batch and removes the plan.
	 */
	public function end_import(): void {
		if ( ! $this->recording ) {
			return;
		}

		$this->history->leave( $this->previous );
		$this->recording = false;
		$this->previous  = null;
		$batch           = $this->batch;
		$applied         = $this->applied;
		$this->batch     = '';
		$this->applied   = 0;
		$this->clear_plan();

		/**
		 * Fires when an import that had a plan is over.
		 *
		 * @param int    $applied Items that got another template than the file named.
		 * @param string $batch   History batch ID of the import. Undo it from the History tab.
		 */
		do_action( 'axle_page_template_usage_import_applied', $applied, $batch );
	}
}
