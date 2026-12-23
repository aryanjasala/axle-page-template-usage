<?php
/**
 * Where a synced pattern is used, before you change or delete it.
 *
 * @package AryanX\Axle\PageTemplateUsage
 */

namespace AryanX\Axle\PageTemplateUsage;

use AryanX\Axle\PageTemplateUsage\Admin\ReportPage;
use const AryanX\Axle\PageTemplateUsage\PLUGIN_FILE;
use const AryanX\Axle\PageTemplateUsage\VERSION;

defined( 'ABSPATH' ) || exit;

/**
 * A synced pattern shows on every page, post, template and template part that
 * holds a `core/block` block with its ID, and a change or a delete reaches all
 * of them. Nothing in WordPress says how many places that is. This finds them,
 * including the ones that reach the pattern through another pattern, tells the
 * Site Editor, narrows a list to the items that show one pattern, and says what
 * a delete left behind. Only what the person may see is shown: items they
 * cannot read are not counted, and templates and parts need
 * `edit_theme_options`.
 */
final class PatternUsage implements Service {

	/**
	 * List filter: the pattern an items list is narrowed to.
	 */
	public const QUERY_VAR = 'axle_ptu_pattern';

	/**
	 * REST route of the Site Editor panel.
	 */
	public const ROUTE = '/pattern-usage';

	/**
	 * Cache group of what was found, per pattern.
	 */
	private const CACHE_GROUP = 'axle_page_template_usage';

	/**
	 * Most rows one lookup reads, so a pattern on every page of a huge site stays quick.
	 */
	private const SCAN_LIMIT = 2000;

	/**
	 * Patterns inside patterns followed at most this deep.
	 */
	private const MAX_DEPTH = 5;

	/**
	 * Usage worked out during this request, by pattern ID.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $found = array();

	/**
	 * Hooks in the REST route, the list filter, the delete answer and the editor panel.
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_route' ) );
		add_filter( 'rest_post_dispatch', array( $this, 'add_to_delete_response' ), 10, 3 );
		add_action( 'trashed_post', array( $this, 'on_removed' ), 10, 1 );
		add_action( 'deleted_post', array( $this, 'on_removed' ), 10, 2 );
		add_action( 'current_screen', array( $this, 'setup_list' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue' ) );
	}

	/**
	 * Whether the pattern post type exists on this site (WordPress 5.0 and later).
	 *
	 * @param int $id Post ID.
	 * @return bool
	 */
	private function is_pattern( int $id ): bool {
		$post = $id > 0 ? get_post( $id ) : null;

		return $post instanceof \WP_Post && 'wp_block' === $post->post_type;
	}

	/**
	 * Everything that shows one synced pattern, straight or through another pattern.
	 *
	 * IDs only, for everybody: visibility is decided where they are shown.
	 *
	 * @param int $pattern Pattern post ID.
	 * @return array{items: array<string, int[]>, templates: int[], parts: int[], patterns: int[], truncated: bool}
	 */
	public function find( int $pattern ): array {
		if ( isset( $this->found[ $pattern ] ) ) {
			return $this->found[ $pattern ];
		}

		$key    = 'pattern:' . $pattern . ':' . wp_cache_get_last_changed( 'posts' );
		$cached = wp_cache_get( $key, self::CACHE_GROUP );
		if ( is_array( $cached ) ) {
			$this->found[ $pattern ] = $cached;
			return $cached;
		}

		$result  = array(
			'items'     => array(),
			'templates' => array(),
			'parts'     => array(),
			'patterns'  => array(),
			'truncated' => false,
		);
		$queue   = array( $pattern );
		$visited = array( $pattern => true );

		/**
		 * Filters the most rows one lookup of where a pattern is used reads.
		 *
		 * @param int $limit Default 2000, at least 50. The answer says when it was cut short.
		 */
		$limit = max( 50, (int) apply_filters( 'axle_page_template_usage_pattern_scan_limit', self::SCAN_LIMIT ) );
		for ( $depth = 0; $queue && $depth < self::MAX_DEPTH; $depth++ ) {
			$next = array();
			foreach ( $queue as $ref ) {
				$rows = $this->referencing( $ref, $limit );
				if ( count( $rows ) > $limit ) {
					$result['truncated'] = true;
					$rows                = array_slice( $rows, 0, $limit );
				}
				foreach ( $rows as $row ) {
					$id   = (int) $row->ID;
					$type = (string) $row->post_type;
					if ( 'wp_block' === $type ) {
						// A pattern inside a pattern: its own users show this one too. The visited list stops a loop.
						if ( ! isset( $visited[ $id ] ) ) {
							$visited[ $id ]       = true;
							$result['patterns'][] = $id;
							$next[]               = $id;
						}
					} elseif ( 'wp_template' === $type ) {
						$result['templates'][] = $id;
					} elseif ( 'wp_template_part' === $type ) {
						$result['parts'][] = $id;
					} else {
						$result['items'][ $type ][] = $id;
					}
				}
				if ( count( $visited ) > $limit ) {
					$result['truncated'] = true;
					break 2;
				}
			}
			$queue = $next;
		}

		$result['truncated'] = $result['truncated'] || (bool) $queue;
		foreach ( $result['items'] as $type => $ids ) {
			$result['items'][ $type ] = array_values( array_unique( $ids ) );
		}
		$result['templates'] = array_values( array_unique( $result['templates'] ) );
		$result['parts']     = array_values( array_unique( $result['parts'] ) );

		wp_cache_set( $key, $result, self::CACHE_GROUP, HOUR_IN_SECONDS );
		$this->found[ $pattern ] = $result;

		return $result;
	}

	/**
	 * The posts whose content holds a core/block block with this ID.
	 *
	 * The ID sits in the block comment as `"ref":123` followed by a comma or a
	 * closing brace, so 12 never matches 123. Revisions, the trash and
	 * auto-drafts do not count.
	 *
	 * @param int $ref   Pattern post ID.
	 * @param int $limit Most rows.
	 * @return array<int, object> Rows with ID and post_type.
	 */
	private function referencing( int $ref, int $limit ): array {
		global $wpdb;

		$closing = '%' . $wpdb->esc_like( '"ref":' . $ref . '}' ) . '%';
		$comma   = '%' . $wpdb->esc_like( '"ref":' . $ref . ',' ) . '%';

		// A search of post content by a number, run only when someone opens a pattern or deletes one, and cached with the posts cache.
		// The types and statuses that do not count are left out here, so they never use up the rows and hide a real place.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_type FROM {$wpdb->posts} WHERE ( post_content LIKE %s OR post_content LIKE %s ) AND post_status NOT IN ( 'trash', 'auto-draft' ) AND post_type NOT IN ( 'revision', 'nav_menu_item', 'wp_global_styles', 'customize_changeset', 'oembed_cache' ) ORDER BY ID LIMIT %d",
				$closing,
				$comma,
				$limit + 50
			)
		);
		// phpcs:enable

		$skip = array( 'revision', 'nav_menu_item', 'wp_global_styles', 'customize_changeset', 'oembed_cache' );
		$rows = array_filter(
			is_array( $rows ) ? $rows : array(),
			static function ( $row ) use ( $ref, $skip ): bool {
				return (int) $row->ID !== $ref && ! in_array( (string) $row->post_type, $skip, true );
			}
		);

		return array_values( $rows );
	}

	/**
	 * What one person may see of where a pattern is used.
	 *
	 * Items need the right to read them, and templates and template parts need
	 * `edit_theme_options`. Counts leave out everything else.
	 *
	 * @param int $pattern Pattern post ID.
	 * @return array<string, mixed> id, title, total, items (post_type, count, text, url), templates, parts, patterns (title, url) and truncated.
	 */
	public function usage( int $pattern ): array {
		$found = $this->find( $pattern );
		$items = array();
		$total = 0;
		foreach ( $found['items'] as $type => $ids ) {
			$visible = array_filter(
				$ids,
				static function ( int $id ): bool {
					return current_user_can( 'read_post', $id );
				}
			);
			if ( ! $visible || ! get_post_type_object( (string) $type ) ) {
				continue;
			}

			$items[] = array(
				'post_type' => (string) $type,
				'count'     => count( $visible ),
				'text'      => TemplateParts::count_text( (string) $type, count( $visible ) ),
				'url'       => self::list_url( (string) $type, $pattern ),
			);
			$total  += count( $visible );
		}

		$can_theme = current_user_can( 'edit_theme_options' );
		$titles    = function ( array $ids ): array {
			$out = array();
			foreach ( $ids as $id ) {
				$post = get_post( (int) $id );
				if ( $post instanceof \WP_Post ) {
					$out[] = array( 'title' => '' !== $post->post_title ? $post->post_title : $post->post_name );
				}
			}
			return $out;
		};

		$patterns = array();
		foreach ( $found['patterns'] as $id ) {
			$post = get_post( (int) $id );
			if ( $post instanceof \WP_Post && current_user_can( 'read_post', $id ) ) {
				$patterns[] = array( 'title' => '' !== $post->post_title ? $post->post_title : (string) $id );
			}
		}

		$usage = array(
			'id'        => $pattern,
			'title'     => (string) get_the_title( $pattern ),
			'total'     => $total,
			'items'     => $items,
			'templates' => $can_theme ? $titles( $found['templates'] ) : array(),
			'parts'     => $can_theme ? $titles( $found['parts'] ) : array(),
			'patterns'  => $patterns,
			'truncated' => $found['truncated'],
		);

		/**
		 * Filters where a synced pattern is used, as the Site Editor panel and REST show it.
		 *
		 * @param array<string, mixed> $usage   id, title, total, items, templates, parts, patterns and truncated.
		 * @param int                  $pattern Pattern post ID.
		 */
		$filtered = (array) apply_filters( 'axle_page_template_usage_pattern_usage', $usage, $pattern );

		return isset( $filtered['total'], $filtered['items'] ) ? $filtered + $usage : $usage;
	}

	/**
	 * How many places show the pattern, for what the current person may see.
	 *
	 * @param array<string, mixed> $usage What usage() returned.
	 * @return int Items, templates, parts and patterns together.
	 */
	public static function places( array $usage ): int {
		return (int) $usage['total'] + count( (array) $usage['templates'] ) + count( (array) $usage['parts'] ) + count( (array) $usage['patterns'] );
	}

	/**
	 * Registers GET /axle-page-template-usage/v1/pattern-usage, for the Site Editor panel.
	 */
	public function register_route(): void {
		register_rest_route(
			'axle-page-template-usage/v1',
			self::ROUTE,
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'rest_usage' ),
				'permission_callback' => static function ( $request ): bool {
					$id = (int) $request->get_param( 'id' );

					return $id > 0 && current_user_can( 'edit_post', $id );
				},
				'args'                => array(
					'id' => array(
						'description'       => __( 'The synced pattern: its post ID.', 'axle-page-template-usage' ),
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
	}

	/**
	 * Where one pattern is used.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function rest_usage( $request ) {
		$id = (int) $request->get_param( 'id' );
		if ( ! $this->is_pattern( $id ) ) {
			return new \WP_Error( 'axle_page_template_usage_not_a_pattern', __( 'That is not a synced pattern.', 'axle-page-template-usage' ), array( 'status' => 404 ) );
		}

		return $this->usage( $id );
	}

	/**
	 * The list of a post type, narrowed to the items that show a pattern.
	 *
	 * @param string $post_type Post type name.
	 * @param int    $pattern   Pattern post ID.
	 * @return string
	 */
	public static function list_url( string $post_type, int $pattern ): string {
		return add_query_arg(
			array(
				'post_type'     => $post_type,
				self::QUERY_VAR => $pattern,
			),
			admin_url( 'edit.php' )
		);
	}

	/**
	 * The pattern a list is narrowed to, from the URL.
	 *
	 * @return int Pattern ID, or 0.
	 */
	public static function requested(): int {
		// Read-only list filter, like core's own list table filters.
		return Request::int( self::QUERY_VAR );
	}

	/**
	 * Narrows a list screen to the items that show a pattern, when the URL asks for it.
	 *
	 * @param \WP_Screen $screen Current admin screen.
	 */
	public function setup_list( \WP_Screen $screen ): void {
		if ( 'edit' !== $screen->base || 0 === self::requested() || ! $this->is_pattern( self::requested() ) || ! current_user_can( 'edit_post', self::requested() ) ) {
			return;
		}

		add_action( 'pre_get_posts', array( $this, 'narrow' ) );
		add_filter( "views_{$screen->id}", array( $this, 'add_view' ) );
	}

	/**
	 * Limits the main list query to the items that show the pattern.
	 *
	 * @param \WP_Query $query Query being run.
	 */
	public function narrow( \WP_Query $query ): void {
		$screen = get_current_screen();
		if ( ! $query->is_main_query() || ! $screen ) {
			return;
		}

		$ids = $this->find( self::requested() )['items'][ (string) $screen->post_type ] ?? array();
		// The list query itself only returns what the person may see, so an ID they cannot read never shows.
		$query->set( 'post__in', $ids ? $ids : array( 0 ) );
	}

	/**
	 * Shows the pattern filter as the current view, so the list says why it is shorter and All brings everything back.
	 *
	 * @param mixed $views Views above the list: key => link.
	 * @return mixed
	 */
	public function add_view( $views ) {
		$screen = get_current_screen();
		if ( ! is_array( $views ) || ! $screen ) {
			return $views;
		}

		$pattern = self::requested();
		$ids     = $this->find( $pattern )['items'][ (string) $screen->post_type ] ?? array();
		$count   = count(
			array_filter(
				$ids,
				static function ( int $id ): bool {
					return current_user_can( 'read_post', $id );
				}
			)
		);

		$views['aptu_pattern'] = sprintf(
			'<a href="%1$s" class="current" aria-current="page">%2$s</a>',
			esc_url( self::list_url( (string) $screen->post_type, $pattern ) ),
			sprintf(
				/* translators: 1: synced pattern name, 2: number of items, in brackets. */
				esc_html__( 'Shows “%1$s” %2$s', 'axle-page-template-usage' ),
				esc_html( get_the_title( $pattern ) ),
				'<span class="count">(' . esc_html( number_format_i18n( $count ) ) . ')</span>'
			)
		);

		return $views;
	}

	/**
	 * Adds what a delete left behind to the answer of the Site Editor's pattern delete.
	 *
	 * @param mixed            $response Response.
	 * @param \WP_REST_Server  $server   Server.
	 * @param \WP_REST_Request $request  Request.
	 * @return mixed
	 */
	public function add_to_delete_response( $response, $server, $request ) {
		unset( $server );
		if ( ! $response instanceof \WP_REST_Response || 'DELETE' !== $request->get_method() || $response->is_error() ) {
			return $response;
		}

		if ( ! preg_match( '#^/wp/v2/blocks/(\d+)$#', $request->get_route(), $match ) ) {
			return $response;
		}

		$data = $response->get_data();
		if ( ! is_array( $data ) || ( empty( $data['deleted'] ) && 'trash' !== ( $data['status'] ?? '' ) ) ) {
			return $response;
		}

		$usage = $this->usage( (int) $match[1] );
		if ( self::places( $usage ) > 0 ) {
			$usage['restore_url'] = TemplateDelete::restore_url();
			$response->set_data( $data + array( 'axle_page_template_usage_pattern' => $usage ) );
		}

		return $response;
	}

	/**
	 * Tells the rest of the site that a pattern is gone while places still show it.
	 *
	 * @param int           $post_id Trashed or deleted post ID.
	 * @param \WP_Post|null $post    The post, passed on a delete from WordPress 5.5. A trashed post is read.
	 */
	public function on_removed( $post_id, $post = null ): void {
		$post = $post instanceof \WP_Post ? $post : get_post( (int) $post_id );
		if ( ! $post instanceof \WP_Post || 'wp_block' !== $post->post_type ) {
			return;
		}

		$found = $this->find( (int) $post_id );
		$count = count( $found['templates'] ) + count( $found['parts'] ) + count( $found['patterns'] ) + array_sum( array_map( 'count', $found['items'] ) );
		if ( $count > 0 ) {
			/**
			 * Fires after a synced pattern is trashed or deleted while places still show it, and they now show nothing in its place.
			 *
			 * @param int                  $pattern Pattern post ID.
			 * @param array<string, mixed> $found   items (post type => IDs), templates, parts, patterns (IDs) and truncated.
			 */
			do_action( 'axle_page_template_usage_pattern_removed', (int) $post_id, $found );
		}
	}

	/**
	 * Loads the panel and the delete snackbar in the editors.
	 */
	public function enqueue(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( (string) $screen->base, array( 'site-editor', 'post' ), true ) || ! current_user_can( 'edit_posts' ) ) {
			return;
		}

		wp_enqueue_script(
			'axle-page-template-usage-patterns',
			plugins_url( 'assets/pattern-usage.js', PLUGIN_FILE ),
			array( 'wp-plugins', 'wp-editor', 'wp-element', 'wp-components', 'wp-data', 'wp-api-fetch', 'wp-i18n', 'wp-url', 'wp-notices' ),
			VERSION,
			true
		);
		wp_set_script_translations( 'axle-page-template-usage-patterns', 'axle-page-template-usage' );
	}
}
