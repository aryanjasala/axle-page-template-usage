<?php
/**
 * Template choices and usage counts.
 *
 * @package AryanX\Axle\PageTemplateUsage
 */

namespace AryanX\Axle\PageTemplateUsage;

defined( 'ABSPATH' ) || exit;

/**
 * Reads which templates the theme offers and which posts use them, and moves
 * posts from one template to another.
 */
final class Templates implements Service {

	public const META_KEY         = '_wp_page_template';
	public const DEFAULT_TEMPLATE = 'default';
	public const MISSING          = '__missing';

	private const CACHE_GROUP = 'axle-page-template-usage';

	/**
	 * Posts moved per query in reassign().
	 */
	private const BATCH = 100;

	/**
	 * Records who moved what, when there is a history. Null in tests and when built alone.
	 *
	 * @var History|null
	 */
	private ?History $history;

	/**
	 * Sets up the template data.
	 *
	 * @param History|null $history Template history, to tie moves into batches.
	 */
	public function __construct( ?History $history = null ) {
		$this->history = $history;
	}

	/**
	 * Keeps the cached usage counts fresh.
	 */
	public function register(): void {
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			add_action( $hook, array( $this, 'on_meta_change' ), 10, 3 );
		}
		add_action( 'transition_post_status', array( $this, 'on_status_change' ), 10, 3 );
	}

	/**
	 * Templates the active theme offers for a post type, keyed by file or slug.
	 *
	 * Covers PHP templates in classic themes and custom templates in block
	 * themes, including ones created in the Site Editor.
	 *
	 * @param string $post_type Post type name.
	 * @return array<string, string> Template file or slug => display name.
	 */
	public function get_templates( string $post_type ): array {
		$templates = wp_get_theme()->get_page_templates( null, $post_type );
		asort( $templates, SORT_NATURAL | SORT_FLAG_CASE );

		return $templates;
	}

	/**
	 * Whether a stored template value means "use the default template".
	 *
	 * @param string $slug Stored template value.
	 * @return bool
	 */
	public function is_default( string $slug ): bool {
		return '' === $slug || self::DEFAULT_TEMPLATE === $slug;
	}

	/**
	 * Display name of a stored template value.
	 *
	 * @param string $post_type Post type name.
	 * @param string $slug      Stored template value.
	 * @return string|null Name, or null when the theme does not have the template.
	 */
	public function get_name( string $post_type, string $slug ): ?string {
		if ( $this->is_default( $slug ) ) {
			return __( 'Default', 'axle-page-template-usage' );
		}

		$templates = $this->get_templates( $post_type );

		return $templates[ $slug ] ?? null;
	}

	/**
	 * Whether the current user may see every item of a post type, so one count fits everybody.
	 *
	 * That takes the right to edit other people's items and to read their
	 * private ones. WP-CLI and cron have no user and are trusted. Anyone else
	 * only gets counts of the items they could open in the list screen.
	 *
	 * @param string $post_type Post type name.
	 * @return bool
	 */
	public function sees_all_items( string $post_type ): bool {
		$user   = get_current_user_id();
		$all    = 0 === $user;
		$object = $all ? null : get_post_type_object( $post_type );

		if ( ! $all && $object instanceof \WP_Post_Type ) {
			$all = current_user_can( $object->cap->edit_others_posts ) && current_user_can( $object->cap->read_private_posts );
		}

		/**
		 * Filters whether counts cover every item of a post type for the current user.
		 *
		 * Return false to count only the items the user could see in the list
		 * screen: published ones, their own, and other people's drafts or
		 * private items when the capabilities allow it.
		 *
		 * @param bool   $all       Default true for users who can edit others' items and read private ones, and for WP-CLI and cron.
		 * @param string $post_type Post type name.
		 * @param int    $user      User ID, 0 for WP-CLI and cron.
		 */
		return (bool) apply_filters( 'axle_page_template_usage_counts_cover_all', $all, $post_type, $user );
	}

	/**
	 * Which statuses of other people's items the current user may see, as two flags for the count queries.
	 *
	 * @param string $post_type Post type name.
	 * @return array{int, int} Drafts and the like of others (edit_others), private items of others (read_private).
	 */
	private function other_people_flags( string $post_type ): array {
		$object = get_post_type_object( $post_type );
		if ( ! $object instanceof \WP_Post_Type ) {
			return array( 0, 0 );
		}

		return array(
			current_user_can( $object->cap->edit_others_posts ) ? 1 : 0,
			current_user_can( $object->cap->read_private_posts ) ? 1 : 0,
		);
	}

	/**
	 * Number of posts per stored template value, excluding trashed posts.
	 *
	 * Counts only items the current user could see in the list screen, so a
	 * role that cannot read private pages does not learn how many there are.
	 * Cached until a template changes (see on_meta_change), and an hour at most.
	 *
	 * @param string $post_type Post type name.
	 * @return array<string, int> Stored template value => post count.
	 */
	public function get_usage_counts( string $post_type ): array {
		global $wpdb;

		$all       = $this->sees_all_items( $post_type );
		$user      = $all ? 0 : get_current_user_id();
		$cache_key = $all ? 'counts:' . $post_type : 'counts:' . $post_type . ':' . $this->generation( $post_type ) . ':' . $user;
		$counts    = wp_cache_get( $cache_key, self::CACHE_GROUP );
		if ( is_array( $counts ) ) {
			return $counts;
		}

		// A grouped count across postmeta has no WP_Query equivalent.
		if ( $all ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT pm.meta_value AS template, COUNT(*) AS total
					FROM {$wpdb->posts} p
					INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = %s
					WHERE p.post_type = %s AND p.post_status NOT IN ( 'trash', 'auto-draft', 'inherit' )
					GROUP BY pm.meta_value",
					self::META_KEY,
					$post_type
				)
			);
		} else {
			list( $others, $private ) = $this->other_people_flags( $post_type );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT pm.meta_value AS template, COUNT(*) AS total
					FROM {$wpdb->posts} p
					INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = %s
					WHERE p.post_type = %s AND p.post_status NOT IN ( 'trash', 'auto-draft', 'inherit' )
					AND ( p.post_status = 'publish' OR p.post_author = %d
						OR ( %d = 1 AND p.post_status <> 'private' )
						OR ( %d = 1 AND p.post_status = 'private' ) )
					GROUP BY pm.meta_value",
					self::META_KEY,
					$post_type,
					$user,
					$others,
					$private
				)
			);
		}

		$counts = array();
		foreach ( $rows as $row ) {
			$counts[ (string) $row->template ] = (int) $row->total;
		}

		wp_cache_set( $cache_key, $counts, self::CACHE_GROUP, HOUR_IN_SECONDS );

		return $counts;
	}

	/**
	 * Items of a post type the current user could see, counted in buckets: by ID, by stored template, or the rest.
	 *
	 * An item in $ids is its own bucket, "#<ID>". Otherwise an item whose
	 * stored template is one of $values is counted under that value, and every
	 * other item (no template, the default one, or any other value) under "".
	 * Visibility is the same as in get_usage_counts(), and so is the cache:
	 * until a template or a status changes, an hour at most.
	 *
	 * @param string   $post_type Post type name.
	 * @param string[] $values    Stored template values that get a bucket of their own.
	 * @param int[]    $ids       Items that get a bucket of their own.
	 * @return array<string, int> Bucket => items.
	 */
	public function count_buckets( string $post_type, array $values, array $ids ): array {
		global $wpdb;

		$values = array_values( array_unique( array_map( 'strval', $values ) ) );
		$ids    = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		// An ID of 0 matches no item, and an empty value is the "rest" bucket anyway.
		$id_list    = $ids ? $ids : array( 0 );
		$value_list = $values ? $values : array( '' );
		$id_marks   = implode( ', ', array_fill( 0, count( $id_list ), '%d' ) );
		$val_marks  = implode( ', ', array_fill( 0, count( $value_list ), '%s' ) );

		$all       = $this->sees_all_items( $post_type );
		$user      = get_current_user_id();
		$cache_key = 'buckets:' . $post_type . ':' . $this->generation( $post_type ) . ':' . ( $all ? 0 : $user ) . ':' . md5( (string) wp_json_encode( array( $id_list, $value_list ) ) );
		$cached    = wp_cache_get( $cache_key, self::CACHE_GROUP );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		list( $others, $private ) = $all ? array( 1, 1 ) : $this->other_people_flags( $post_type );

		$sql = "SELECT CASE WHEN p.ID IN ( {$id_marks} ) THEN CONCAT( '#', p.ID ) WHEN pm.meta_value IN ( {$val_marks} ) THEN pm.meta_value ELSE '' END AS bucket, COUNT(*) AS total
			FROM {$wpdb->posts} p
			LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = %s
			WHERE p.post_type = %s AND p.post_status NOT IN ( 'trash', 'auto-draft', 'inherit' )
			AND ( %d = 1 OR p.post_status = 'publish' OR p.post_author = %d
				OR ( %d = 1 AND p.post_status <> 'private' )
				OR ( %d = 1 AND p.post_status = 'private' ) )
			GROUP BY bucket";

		// A grouped count by template bucket has no WP_Query equivalent. Each list gets one placeholder per entry.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$rows = (array) $wpdb->get_results( $wpdb->prepare( $sql, array_merge( $id_list, $value_list, array( self::META_KEY, $post_type, $all ? 1 : 0, $user, $others, $private ) ) ) );

		$buckets = array();
		foreach ( $rows as $row ) {
			$bucket             = (string) $row->bucket;
			$buckets[ $bucket ] = ( $buckets[ $bucket ] ?? 0 ) + (int) $row->total;
		}

		wp_cache_set( $cache_key, $buckets, self::CACHE_GROUP, HOUR_IN_SECONDS );

		return $buckets;
	}

	/**
	 * A value that changes whenever the counts of a post type are flushed, to retire every user's cached counts at once.
	 *
	 * @param string $post_type Post type name.
	 * @return string
	 */
	private function generation( string $post_type ): string {
		$generation = wp_cache_get( 'generation:' . $post_type, self::CACHE_GROUP );
		if ( ! is_string( $generation ) || '' === $generation ) {
			$generation = (string) microtime( true );
			wp_cache_set( 'generation:' . $post_type, $generation, self::CACHE_GROUP );
		}

		return $generation;
	}

	/**
	 * Number of items of a post type the current user could see in the list screen, excluding trash.
	 *
	 * @param string $post_type Post type name.
	 * @return int
	 */
	private function get_visible_total( string $post_type ): int {
		global $wpdb;

		if ( $this->sees_all_items( $post_type ) ) {
			$all = 0;
			foreach ( (array) wp_count_posts( $post_type ) as $status => $total ) {
				if ( ! in_array( $status, array( 'trash', 'auto-draft', 'inherit' ), true ) ) {
					$all += (int) $total;
				}
			}

			return $all;
		}

		list( $others, $private ) = $this->other_people_flags( $post_type );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts} p
				WHERE p.post_type = %s AND p.post_status NOT IN ( 'trash', 'auto-draft', 'inherit' )
				AND ( p.post_status = 'publish' OR p.post_author = %d
					OR ( %d = 1 AND p.post_status <> 'private' )
					OR ( %d = 1 AND p.post_status = 'private' ) )",
				$post_type,
				get_current_user_id(),
				$others,
				$private
			)
		);
	}

	/**
	 * Number of posts that use the default template, with or without the meta set.
	 *
	 * @param string $post_type Post type name.
	 * @return int
	 */
	public function get_default_count( string $post_type ): int {
		$all = $this->get_visible_total( $post_type );

		$custom = 0;
		foreach ( $this->get_usage_counts( $post_type ) as $slug => $total ) {
			if ( ! $this->is_default( (string) $slug ) ) {
				$custom += $total;
			}
		}

		return max( 0, $all - $custom );
	}

	/**
	 * Stored template values the theme does not have any more, with post counts.
	 *
	 * @param string $post_type Post type name.
	 * @return array<string, int>
	 */
	public function get_missing_counts( string $post_type ): array {
		$templates = $this->get_templates( $post_type );
		$missing   = array();

		foreach ( $this->get_usage_counts( $post_type ) as $slug => $total ) {
			$slug = (string) $slug;
			if ( ! $this->is_default( $slug ) && ! isset( $templates[ $slug ] ) ) {
				$missing[ $slug ] = $total;
			}
		}

		return $missing;
	}

	/**
	 * Whether a post type has templates to choose from, or posts still pointing at one.
	 *
	 * @param string $post_type Post type name.
	 * @return bool
	 */
	public function uses_templates( string $post_type ): bool {
		if ( '' === $post_type || ! post_type_exists( $post_type ) ) {
			return false;
		}

		return $this->get_templates( $post_type ) || $this->get_missing_counts( $post_type );
	}

	/**
	 * Post types with an admin screen that use templates.
	 *
	 * @return \WP_Post_Type[]
	 */
	public function get_post_types(): array {
		$candidates = array_filter(
			get_post_types( array( 'show_ui' => true ), 'names' ),
			static function ( string $name ): bool {
				return 'attachment' !== $name && 0 !== strpos( $name, 'wp_' );
			}
		);

		/**
		 * Filters the post types Axle Page Template Usage looks at.
		 *
		 * Post types without templates are left out on their own. Use this to
		 * skip a huge post type, or to add one that is hidden from wp-admin.
		 *
		 * @param string[] $post_types Post type names.
		 */
		$candidates = (array) apply_filters( 'axle_page_template_usage_post_types', array_values( $candidates ) );

		return array_values(
			array_filter(
				array_map( 'get_post_type_object', array_map( 'strval', $candidates ) ),
				function ( $post_type ) {
					return $post_type instanceof \WP_Post_Type && $this->uses_templates( $post_type->name );
				}
			)
		);
	}

	/**
	 * One row per template for the report: offered templates, then missing ones.
	 *
	 * @param string $post_type Post type name.
	 * @return array<int, array{slug: string, name: string, count: int, status: string}>
	 */
	public function get_report( string $post_type ): array {
		$counts = $this->get_usage_counts( $post_type );
		$rows   = array(
			array(
				'slug'   => self::DEFAULT_TEMPLATE,
				'name'   => __( 'Default', 'axle-page-template-usage' ),
				'count'  => $this->get_default_count( $post_type ),
				'status' => 'default',
			),
		);

		foreach ( $this->get_templates( $post_type ) as $slug => $name ) {
			$count  = $counts[ $slug ] ?? 0;
			$rows[] = array(
				'slug'   => (string) $slug,
				'name'   => $name,
				'count'  => $count,
				'status' => $count ? 'used' : 'unused',
			);
		}

		foreach ( $this->get_missing_counts( $post_type ) as $slug => $count ) {
			$rows[] = array(
				'slug'   => $slug,
				'name'   => $slug,
				'count'  => $count,
				'status' => 'missing',
			);
		}

		return $rows;
	}

	/**
	 * Meta query that matches posts using a template.
	 *
	 * @param string $post_type Post type name.
	 * @param string $template  Template value, DEFAULT_TEMPLATE, or MISSING for every missing template.
	 * @return array
	 */
	public function meta_query_for( string $post_type, string $template ): array {
		if ( self::DEFAULT_TEMPLATE === $template ) {
			return array(
				'relation' => 'OR',
				array(
					'key'     => self::META_KEY,
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => self::META_KEY,
					'value'   => array( '', self::DEFAULT_TEMPLATE ),
					'compare' => 'IN',
				),
			);
		}

		if ( self::MISSING === $template ) {
			return array(
				array(
					'key'     => self::META_KEY,
					'value'   => array_merge( array_keys( $this->get_templates( $post_type ) ), array( '', self::DEFAULT_TEMPLATE ) ),
					'compare' => 'NOT IN',
				),
			);
		}

		return array(
			array(
				'key'   => self::META_KEY,
				'value' => $template,
			),
		);
	}

	/**
	 * Moves posts from one template to another, a batch at a time.
	 *
	 * Moves at most $limit posts, so a click in wp-admin never times out on a
	 * site with thousands of pages. Posts the current user may not edit are
	 * skipped when $check_user is on, and they count toward a cap on posts
	 * looked at, so a person who can edit few of them never walks the whole
	 * table in one request. WP-CLI passes no limit and no check.
	 *
	 * @param string $post_type  Post type.
	 * @param string $from       Template slug, DEFAULT_TEMPLATE or MISSING.
	 * @param string $to         Template slug or DEFAULT_TEMPLATE.
	 * @param int    $limit      Most posts to move, 0 for all.
	 * @param bool   $check_user Skip posts the current user may not edit.
	 * @param string $source     Where the move comes from, for the history: bulk_move, cli or theme_switch. Empty for "other".
	 * @param string $batch      Batch ID to record the move under, so one history entry group can undo it. Empty for a new one.
	 * @param int    $user       User ID to record, or 0 for the current user.
	 * @param int    $after      Only look at posts with a higher ID, to carry on where an earlier call stopped.
	 * @return array{moved: int, skipped: int, remaining: int, batch: string, next: int}|\WP_Error `batch` is empty when nothing is recorded. `next` is the ID to pass as $after to carry on, or 0 when every post was looked at.
	 */
	public function reassign( string $post_type, string $from, string $to, int $limit = 0, bool $check_user = false, string $source = '', string $batch = '', int $user = 0, int $after = 0 ) {
		if ( ! $this->is_default( $to ) && ! isset( $this->get_templates( $post_type )[ $to ] ) ) {
			return new \WP_Error( 'axle_page_template_usage_unknown_template', __( 'The theme does not have that template.', 'axle-page-template-usage' ) );
		}

		$value    = $this->is_default( $to ) ? self::DEFAULT_TEMPLATE : $to;
		$moved    = 0;
		$skipped  = array();
		$previous = null;
		if ( $this->history ) {
			$batch    = '' !== $batch ? $batch : $this->history->new_batch();
			$previous = $this->history->enter( $source, $batch, $user ? $user : null );
		} else {
			$batch = '';
		}

		/**
		 * Fires before items move from one template to another.
		 *
		 * @param string $post_type Post type.
		 * @param string $from      Template they are on, DEFAULT_TEMPLATE or MISSING.
		 * @param string $to        Template they move to.
		 * @param int    $limit     Most items this run moves, 0 for all.
		 */
		do_action( 'axle_page_template_usage_before_reassign', $post_type, $from, $value, $limit );

		/**
		 * Filters how many times the limit a move may look at posts before it stops and hands back a place to carry on from.
		 *
		 * Posts the person may not edit are looked at but not moved, so this keeps one request short.
		 *
		 * @param int    $factor    Default 5. Looks at up to this many times the limit.
		 * @param string $post_type Post type.
		 */
		$factor    = max( 1, (int) apply_filters( 'axle_page_template_usage_reassign_scan_factor', 5, $post_type ) );
		$scan_cap  = $limit ? $limit * $factor : 0;
		$last      = $after;
		$exhausted = false;

		try {
			do {
				$size = $limit ? min( self::BATCH, $limit - $moved ) : self::BATCH;
				// Moved posts no longer match and skipped ones sit before the cursor, so every batch is the first page of what is left.
				$ids = $this->matching_ids( $post_type, $from, $size, $last );

				$done = array();
				foreach ( $ids as $post_id ) {
					$last = max( $last, $post_id );
					if ( $check_user && ! current_user_can( 'edit_post', $post_id ) ) {
						$skipped[] = $post_id;
						continue;
					}
					update_post_meta( $post_id, self::META_KEY, $value );
					$done[] = $post_id;
				}
				$moved += count( $done );

				if ( $done ) {
					/**
					 * Fires after a batch of posts moved to another template.
					 *
					 * @param string $post_type Post type.
					 * @param string $from      Template they were on.
					 * @param string $to        Template they are on now.
					 * @param int[]  $post_ids  Posts in this batch.
					 */
					do_action( 'axle_page_template_usage_reassigned', $post_type, $from, $value, $done );
				}

				$count     = count( $ids );
				$looked    = $moved + count( $skipped );
				$exhausted = $count < $size;
			} while ( $count && ( ! $limit || ( $moved < $limit && $looked < $scan_cap ) ) );
		} finally {
			if ( $this->history ) {
				$this->history->leave( $previous );
			}
		}

		$this->flush_counts( $post_type );

		return array(
			'moved'     => $moved,
			'skipped'   => count( $skipped ),
			'remaining' => max( 0, $this->count_matching( $post_type, $from ) - count( $skipped ) ),
			'batch'     => $moved ? $batch : '',
			'next'      => $exhausted ? 0 : $last,
		);
	}

	/**
	 * Sets the template of one post, recorded in the history.
	 *
	 * Does not check capabilities: the caller checks the post and its post type.
	 *
	 * @param int    $post_id  Post ID.
	 * @param string $template Template the theme offers, or DEFAULT_TEMPLATE.
	 * @param string $source   Where the change comes from, for the history.
	 * @return array{batch: string, previous: string}|\WP_Error
	 */
	public function set_template( int $post_id, string $template, string $source = 'other' ) {
		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post ) {
			return new \WP_Error( 'axle_page_template_usage_no_post', __( 'That page does not exist.', 'axle-page-template-usage' ) );
		}

		if ( ! $this->is_default( $template ) && ! isset( $this->get_templates( $post->post_type )[ $template ] ) ) {
			return new \WP_Error( 'axle_page_template_usage_unknown_template', __( 'The theme does not have that template.', 'axle-page-template-usage' ) );
		}

		$value    = $this->is_default( $template ) ? self::DEFAULT_TEMPLATE : $template;
		$previous = (string) get_post_meta( $post_id, self::META_KEY, true );
		$batch    = '';
		$context  = null;
		if ( $this->history ) {
			$batch   = $this->history->new_batch();
			$context = $this->history->enter( $source, $batch );
		}

		try {
			update_post_meta( $post_id, self::META_KEY, $value );
		} finally {
			if ( $this->history ) {
				$this->history->leave( $context );
			}
		}

		$this->flush_counts( $post->post_type );

		return array(
			'batch'    => $batch,
			'previous' => $previous,
		);
	}

	/**
	 * IDs of posts on a template, lowest ID first.
	 *
	 * @param string $post_type Post type.
	 * @param string $template  Template slug, DEFAULT_TEMPLATE or MISSING.
	 * @param int    $limit     Most IDs to return.
	 * @return int[]
	 */
	public function ids_on_template( string $post_type, string $template, int $limit ): array {
		return $this->matching_ids( $post_type, $template, $limit, 0 );
	}

	/**
	 * IDs of posts on a template.
	 *
	 * @param string $post_type Post type.
	 * @param string $template  Template slug, DEFAULT_TEMPLATE or MISSING.
	 * @param int    $limit     Most IDs to return.
	 * @param int    $after     Only IDs above this one.
	 * @return int[]
	 */
	private function matching_ids( string $post_type, string $template, int $limit, int $after ): array {
		$where = null;
		if ( $after > 0 ) {
			// A cursor on the ID, which post__not_in cannot be on a big table.
			$where = static function ( $clause, $q ) use ( $after ) {
				global $wpdb;
				return $q instanceof \WP_Query && $q->get( 'axle_after_id' ) ? $clause . $wpdb->prepare( " AND {$wpdb->posts}.ID > %d", $after ) : $clause;
			};
			add_filter( 'posts_where', $where, 10, 2 );
		}

		$query = new \WP_Query(
			array(
				'post_type'              => $post_type,
				'post_status'            => 'any',
				'posts_per_page'         => max( 1, $limit ),
				'axle_after_id'          => $after,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'update_post_term_cache' => false,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Templates are only stored in meta.
				'meta_query'             => $this->meta_query_for( $post_type, $template ),
			)
		);

		if ( null !== $where ) {
			remove_filter( 'posts_where', $where, 10 );
		}

		return array_slice( wp_parse_id_list( $query->posts ), 0, max( 1, $limit ) );
	}

	/**
	 * Number of posts on a template.
	 *
	 * @param string $post_type Post type.
	 * @param string $template  Template slug, DEFAULT_TEMPLATE or MISSING.
	 * @return int
	 */
	public function count_matching( string $post_type, string $template ): int {
		$query = new \WP_Query(
			array(
				'post_type'      => $post_type,
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Templates are only stored in meta.
				'meta_query'     => $this->meta_query_for( $post_type, $template ),
			)
		);

		return (int) $query->found_posts;
	}

	/**
	 * Forgets the cached usage counts of a post type.
	 *
	 * @param string $post_type Post type.
	 */
	public function flush_counts( string $post_type ): void {
		wp_cache_delete( 'counts:' . $post_type, self::CACHE_GROUP );
		wp_cache_delete( 'generation:' . $post_type, self::CACHE_GROUP );
	}

	/**
	 * Forgets cached counts when a post's template meta changes.
	 *
	 * @param int|int[] $meta_ids  Meta IDs.
	 * @param int       $object_id Post ID.
	 * @param string    $meta_key  Meta key.
	 */
	public function on_meta_change( $meta_ids, $object_id, $meta_key ): void {
		if ( self::META_KEY === $meta_key ) {
			$this->flush_counts( (string) get_post_type( (int) $object_id ) );
		}
	}

	/**
	 * Forgets cached counts when a post with a template changes status (trash, publish, delete).
	 *
	 * @param string   $new_status New status.
	 * @param string   $old_status Old status.
	 * @param \WP_Post $post       Post.
	 */
	public function on_status_change( $new_status, $old_status, \WP_Post $post ): void {
		if ( $new_status !== $old_status ) {
			$this->flush_counts( $post->post_type );
		}
	}
}
