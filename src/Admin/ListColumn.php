<?php
/**
 * Template column, filter and sorting on post list screens.
 *
 * @package AryanX\Axle\PageTemplateUsage
 */

namespace AryanX\Axle\PageTemplateUsage\Admin;

use AryanX\Axle\PageTemplateUsage\Preview;
use AryanX\Axle\PageTemplateUsage\Request;
use AryanX\Axle\PageTemplateUsage\Service;
use AryanX\Axle\PageTemplateUsage\Templates;
use const AryanX\Axle\PageTemplateUsage\PLUGIN_FILE;
use const AryanX\Axle\PageTemplateUsage\VERSION;

defined( 'ABSPATH' ) || exit;

/**
 * Adds the Template column to Pages (and any post type with templates).
 */
final class ListColumn implements Service {

	public const COLUMN    = 'axle_page_template_usage';
	public const QUERY_VAR = 'axle_page_template_usage';

	/**
	 * Template data.
	 *
	 * @var Templates
	 */
	private Templates $templates;

	/**
	 * Sets up the column.
	 *
	 * @param Templates $templates Template data.
	 */
	public function __construct( Templates $templates ) {
		$this->templates = $templates;
	}

	/**
	 * Hooks in once the current screen is known.
	 */
	public function register(): void {
		add_action( 'current_screen', array( $this, 'setup_screen' ) );
		// Before core's own handler (priority 1), which renders the row again after saving.
		add_action( 'wp_ajax_inline-save', array( $this, 'setup_quick_edit' ), 0 );
	}

	/**
	 * Adds the column, filter and sorting to list screens of post types with templates.
	 *
	 * `current_screen` fires before the list table query on edit.php.
	 *
	 * @param \WP_Screen $screen Current admin screen.
	 */
	public function setup_screen( \WP_Screen $screen ): void {
		if ( 'edit' !== $screen->base || ! $this->templates->uses_templates( (string) $screen->post_type ) ) {
			return;
		}

		$post_type = $screen->post_type;

		add_filter( "manage_{$post_type}_posts_columns", array( $this, 'add_column' ) );
		add_action( "manage_{$post_type}_posts_custom_column", array( $this, 'render_column' ), 10, 2 );
		add_filter( "manage_edit-{$post_type}_sortable_columns", array( $this, 'make_sortable' ) );
		add_action( 'restrict_manage_posts', array( $this, 'render_filter' ) );
		add_action( 'pre_get_posts', array( $this, 'filter_query' ) );
		add_filter( 'posts_clauses', array( $this, 'sort_clauses' ), 10, 2 );
		add_filter( "views_{$screen->id}", array( $this, 'add_missing_view' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_styles' ) );
		add_filter( 'page_row_actions', array( $this, 'add_history_action' ), 10, 2 );
		add_filter( 'post_row_actions', array( $this, 'add_history_action' ), 10, 2 );
	}

	/**
	 * Adds "Template history" to the row actions, a link to the History tab filtered to that page.
	 *
	 * @param mixed $actions Row actions.
	 * @param mixed $post    Post of the row.
	 * @return mixed
	 */
	public function add_history_action( $actions, $post ) {
		if ( ! is_array( $actions ) || ! $post instanceof \WP_Post || ! ReportPage::can_access( $post->post_type ) ) {
			return $actions;
		}

		$actions['aptu_history'] = sprintf(
			'<a href="%1$s" aria-label="%2$s">%3$s</a>',
			esc_url( HistoryTab::url( array( 'post' => $post->ID ) ) ),
			/* translators: %s: post title. */
			esc_attr( sprintf( __( 'Template history of "%s"', 'axle-page-template-usage' ), get_the_title( $post ) ) ),
			esc_html__( 'Template history', 'axle-page-template-usage' )
		);

		if ( Preview::can_preview( $post->ID ) ) {
			$actions['aptu_preview'] = sprintf(
				'<a href="%1$s" aria-label="%2$s">%3$s</a>',
				esc_url( PreviewTab::url( $post->ID ) ),
				/* translators: %s: post title. */
				esc_attr( sprintf( __( 'Preview "%s" with another template', 'axle-page-template-usage' ), get_the_title( $post ) ) ),
				esc_html__( 'Preview with…', 'axle-page-template-usage' )
			);
		}

		return $actions;
	}

	/**
	 * Adds the column to the row that Quick Edit re-renders after saving.
	 *
	 * The inline-save ajax request builds the list table without firing
	 * `current_screen`, so the screen is taken from the request instead. Core
	 * checks the same nonce and the right to edit the post right after this, and
	 * this only decides whether the row gets the column.
	 */
	public function setup_quick_edit(): void {
		if ( false === check_ajax_referer( 'inlineeditnonce', '_inline_edit', false ) || ! isset( $_POST['screen'] ) ) {
			return;
		}

		$this->setup_screen( \WP_Screen::get( sanitize_key( wp_unslash( $_POST['screen'] ) ) ) );
	}

	/**
	 * Adds the Template column after the title.
	 *
	 * @param array<string, string> $columns List table columns.
	 * @return array<string, string>
	 */
	public function add_column( array $columns ): array {
		$label   = __( 'Template', 'axle-page-template-usage' );
		$updated = array();

		foreach ( $columns as $key => $title ) {
			$updated[ $key ] = $title;
			if ( 'title' === $key ) {
				$updated[ self::COLUMN ] = $label;
			}
		}

		$updated[ self::COLUMN ] = $updated[ self::COLUMN ] ?? $label;

		return $updated;
	}

	/**
	 * Makes the column sortable.
	 *
	 * @param array<string, string> $columns Sortable columns.
	 * @return array<string, string>
	 */
	public function make_sortable( array $columns ): array {
		$screen = get_current_screen();

		/**
		 * Filters whether the Template column can sort the list.
		 *
		 * Sorting reads each item's template from postmeta, which is slow on
		 * very large sites. Return false there to keep the column and the
		 * filter without sorting.
		 *
		 * @param bool   $sortable  Default true.
		 * @param string $post_type Post type of the list.
		 */
		if ( apply_filters( 'axle_page_template_usage_sortable', true, $screen ? (string) $screen->post_type : '' ) ) {
			$columns[ self::COLUMN ] = self::COLUMN;
		}

		return $columns;
	}

	/**
	 * Prints the template name, linked to the list filtered by that template.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Post ID.
	 */
	public function render_column( string $column, int $post_id ): void {
		if ( self::COLUMN !== $column ) {
			return;
		}

		$post_type = (string) get_post_type( $post_id );
		$slug      = (string) get_page_template_slug( $post_id );
		$name      = $this->templates->get_name( $post_type, $slug );

		if ( $this->templates->is_default( $slug ) ) {
			printf(
				'<a href="%s" class="aptu-default">%s</a>',
				esc_url( $this->filter_url( $post_type, Templates::DEFAULT_TEMPLATE ) ),
				esc_html( (string) $name )
			);
			return;
		}

		if ( null !== $name ) {
			printf( '<a href="%s">%s</a>', esc_url( $this->filter_url( $post_type, $slug ) ), esc_html( $name ) );
			return;
		}

		printf(
			'<a href="%1$s" class="aptu-missing" title="%2$s"><span class="dashicons dashicons-warning" aria-hidden="true"></span>%3$s</a><code class="aptu-slug">%4$s</code>',
			esc_url( $this->filter_url( $post_type, Templates::MISSING ) ),
			esc_attr__( 'The active theme no longer has this template, so WordPress shows the default template instead.', 'axle-page-template-usage' ),
			esc_html__( 'Missing template', 'axle-page-template-usage' ),
			esc_html( $slug )
		);
	}

	/**
	 * Prints the template dropdown above the list, with post counts.
	 *
	 * Templates with a count of 0 are unused, which is the quickest way to spot
	 * templates that are safe to remove from a theme.
	 *
	 * @param string $post_type Post type of the current list.
	 */
	public function render_filter( string $post_type ): void {
		$current = $this->requested_template();
		$options = array( '' => __( 'All templates', 'axle-page-template-usage' ) );

		foreach ( $this->templates->get_report( $post_type ) as $row ) {
			if ( 'missing' === $row['status'] ) {
				continue;
			}
			$options[ $row['slug'] ] = sprintf( '%s (%s)', $row['name'], number_format_i18n( $row['count'] ) );
		}

		$missing = array_sum( $this->templates->get_missing_counts( $post_type ) );
		if ( $missing ) {
			$options[ Templates::MISSING ] = sprintf(
				/* translators: %s: number of posts. */
				__( 'Missing template (%s)', 'axle-page-template-usage' ),
				number_format_i18n( $missing )
			);
		}

		printf(
			'<label for="filter-by-template" class="screen-reader-text">%s</label><select name="%s" id="filter-by-template">',
			esc_html__( 'Filter by template', 'axle-page-template-usage' ),
			esc_attr( self::QUERY_VAR )
		);

		foreach ( $options as $value => $label ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( (string) $value ), selected( $current, (string) $value, false ), esc_html( $label ) );
		}

		echo '</select>';
	}

	/**
	 * Adds "Missing template (N)" to the views above the list, next to All and Published.
	 *
	 * Notices only show on the plugin's own screen, so this view is where the
	 * list says that items lost their template. It is a filter of the list, like
	 * core's views, and it only shows while something is missing.
	 *
	 * @param mixed $views Views above the list: key => link.
	 * @return mixed
	 */
	public function add_missing_view( $views ) {
		$screen    = get_current_screen();
		$post_type = $screen ? (string) $screen->post_type : '';
		if ( ! is_array( $views ) || '' === $post_type ) {
			return $views;
		}

		// Counts only the items the current user could see in this list.
		$count = (int) array_sum( $this->templates->get_missing_counts( $post_type ) );

		/**
		 * Filters whether a list screen gets the "Missing template" view.
		 *
		 * @param bool   $show      Default true while items use a template the theme no longer has.
		 * @param string $post_type Post type of the list.
		 * @param int    $count     Items on a missing template the current user can see.
		 */
		if ( ! $count || ! apply_filters( 'axle_page_template_usage_missing_view', true, $post_type, $count ) ) {
			return $views;
		}

		$views['aptu_missing'] = sprintf(
			'<a href="%1$s"%2$s>%3$s</a>',
			esc_url( $this->filter_url( $post_type, Templates::MISSING ) ),
			Templates::MISSING === $this->requested_template() ? ' class="current" aria-current="page"' : '',
			sprintf(
				/* translators: %s: number of items, in brackets. */
				esc_html__( 'Missing template %s', 'axle-page-template-usage' ),
				'<span class="count">(' . esc_html( number_format_i18n( $count ) ) . ')</span>'
			)
		);

		return $views;
	}

	/**
	 * Narrows the list to the requested template.
	 *
	 * @param \WP_Query $query Query being prepared.
	 */
	public function filter_query( \WP_Query $query ): void {
		$requested = $this->requested_template();
		if ( ! $query->is_main_query() || '' === $requested ) {
			return;
		}

		$clauses = array( $this->templates->meta_query_for( (string) get_current_screen()->post_type, $requested ) );

		$existing = $query->get( 'meta_query' );
		if ( $existing ) {
			$clauses[] = $existing;
		}

		$query->set( 'meta_query', array_merge( array( 'relation' => 'AND' ), $clauses ) );
	}

	/**
	 * Sorts the list by template when its column heading was clicked.
	 *
	 * Each item is sorted by its own stored template, read with a subquery on
	 * the template key alone: no join of every meta row, no item listed twice,
	 * and items without the meta sort as "default" next to the ones that say
	 * so. Title, then ID, keep items on one template in a fixed order for paging.
	 *
	 * @param mixed $clauses Query clauses: join, where, orderby and the rest.
	 * @param mixed $query   Query being run.
	 * @return mixed
	 */
	public function sort_clauses( $clauses, $query ) {
		global $wpdb;

		if ( ! is_array( $clauses ) || ! $query instanceof \WP_Query || ! $query->is_main_query() || self::COLUMN !== $query->get( 'orderby' ) ) {
			return $clauses;
		}

		$order    = 'DESC' === strtoupper( (string) $query->get( 'order' ) ) ? 'DESC' : 'ASC';
		$template = $wpdb->prepare(
			"( SELECT aptu_sort.meta_value FROM {$wpdb->postmeta} aptu_sort WHERE aptu_sort.post_id = {$wpdb->posts}.ID AND aptu_sort.meta_key = %s ORDER BY aptu_sort.meta_id LIMIT 1 )",
			Templates::META_KEY
		);

		$clauses['orderby'] = "COALESCE( NULLIF( {$template}, '' ), 'default' ) {$order}, {$wpdb->posts}.post_title ASC, {$wpdb->posts}.ID ASC";

		return $clauses;
	}

	/**
	 * Column styles.
	 */
	public function enqueue_styles(): void {
		wp_enqueue_style( 'axle-page-template-usage', plugins_url( 'assets/admin.css', PLUGIN_FILE ), array(), VERSION );
	}

	/**
	 * URL of the list screen filtered by a template.
	 *
	 * @param string $post_type Post type name.
	 * @param string $template  Template value to filter by.
	 * @return string
	 */
	public function filter_url( string $post_type, string $template ): string {
		return add_query_arg(
			array(
				'post_type'     => $post_type,
				self::QUERY_VAR => $template,
			),
			admin_url( 'edit.php' )
		);
	}

	/**
	 * Template filter requested in the URL, or an empty string.
	 *
	 * @return string
	 */
	private function requested_template(): string {
		// Read-only list filter, like core's own list table filters.
		return Request::text( self::QUERY_VAR );
	}
}
