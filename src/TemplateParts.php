<?php
/**
 * Which pages show a template part: the header, the footer and the rest.
 *
 * @package AryanX\Axle\PageTemplateUsage
 */

namespace AryanX\Axle\PageTemplateUsage;

use AryanX\Axle\PageTemplateUsage\Admin\ReportPage;

defined( 'ABSPATH' ) || exit;

/**
 * Works out, without rendering anything, which block template each item is
 * shown with, and which template parts each template shows.
 *
 * An item's template follows core's template loader: the posts page, the
 * front page and the privacy policy page first, then the item's own template,
 * then `page-{slug}`, `page-{id}` and `page` for pages, or `single-{type}-{slug}`,
 * `single-{type}` and `single` for other post types, then `singular` and
 * `index`. Templates saved in the Site Editor count, as core's
 * get_block_templates() returns them. Items are counted with one grouped query
 * per post type; only the few items a page-specific template or a reading
 * setting picks out are looked at one by one.
 *
 * A template shows a part when the part's block is in it, in a part it shows,
 * in a pattern it uses or in a synced pattern. A part block that points at a
 * part the theme does not have (or at another theme) renders nothing for
 * visitors: those are reported as missing.
 */
final class TemplateParts implements Service {

	public const QUERY_VAR = 'axle_ptu_part';
	public const ROUTE     = '/template-part-usage';

	/**
	 * Template data.
	 *
	 * @var Templates
	 */
	private Templates $templates;

	/**
	 * Template parts of the active theme, for this request.
	 *
	 * @var array<string, array{id: string, slug: string, title: string, area: string, content: string}>|null
	 */
	private ?array $parts = null;

	/**
	 * Templates of the active theme and the parts each one shows, for this request.
	 *
	 * @var array<string, array{title: string, parts: array<string, true>}>|null
	 */
	private ?array $map = null;

	/**
	 * Parts found inside a part, a pattern or a synced pattern, by key.
	 *
	 * @var array<string, array<string, true>>
	 */
	private array $inside = array();

	/**
	 * Items with a template of their own choosing, by post type: ID => template.
	 *
	 * @var array<string, array<int, string>>
	 */
	private array $exceptions = array();

	/**
	 * Sets up the template part usage.
	 *
	 * @param Templates $templates Template data.
	 */
	public function __construct( Templates $templates ) {
		$this->templates = $templates;
	}

	/**
	 * Registers the REST route the Site Editor panel reads.
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_route' ) );
	}

	/**
	 * Whether the active theme is a block theme, the only kind with template parts to look at.
	 *
	 * @return bool
	 */
	public static function supported(): bool {
		return function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() && function_exists( 'get_block_templates' );
	}

	/**
	 * Template parts the active theme has, files and Site Editor copies alike.
	 *
	 * @return array<string, array{id: string, slug: string, title: string, area: string, content: string}> Slug => part.
	 */
	public function get_parts(): array {
		if ( null !== $this->parts ) {
			return $this->parts;
		}

		$this->parts = array();
		if ( self::supported() ) {
			foreach ( get_block_templates( array(), 'wp_template_part' ) as $part ) {
				$slug                 = (string) $part->slug;
				$this->parts[ $slug ] = array(
					'id'      => (string) $part->id,
					'slug'    => $slug,
					'title'   => '' !== (string) $part->title ? (string) $part->title : $slug,
					'area'    => isset( $part->area ) ? (string) $part->area : 'uncategorized',
					'content' => (string) $part->content,
				);
			}
		}

		return $this->parts;
	}

	/**
	 * Templates the active theme has, with the parts each one shows.
	 *
	 * A part of another theme, or one the theme does not have, is keyed
	 * "theme//slug"; parts the theme has are keyed by their slug.
	 *
	 * @return array<string, array{title: string, parts: array<string, true>}> Template slug => title and parts.
	 */
	public function get_template_map(): array {
		if ( null !== $this->map ) {
			return $this->map;
		}

		$this->map = array();
		if ( self::supported() ) {
			foreach ( get_block_templates( array(), 'wp_template' ) as $template ) {
				$slug               = (string) $template->slug;
				$this->map[ $slug ] = array(
					'title' => '' !== (string) $template->title ? (string) $template->title : $slug,
					'parts' => $this->parts_in( (string) $template->content ),
				);
			}
		}

		return $this->map;
	}

	/**
	 * Parts a piece of block markup shows, with the ones inside them.
	 *
	 * @param string $content Block markup.
	 * @return array<string, true> Part key => true.
	 */
	private function parts_in( string $content ): array {
		$found = array();
		if ( '' !== $content ) {
			$this->walk( parse_blocks( $content ), $found );
		}

		return $found;
	}

	/**
	 * Collects the parts in a list of blocks.
	 *
	 * @param array<int, array<string, mixed>> $blocks Parsed blocks.
	 * @param array<string, true>              $found  Parts found so far.
	 */
	private function walk( array $blocks, array &$found ): void {
		foreach ( $blocks as $block ) {
			$name  = (string) ( $block['blockName'] ?? '' );
			$attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();

			if ( 'core/template-part' === $name && ! empty( $attrs['slug'] ) ) {
				$key           = $this->key( (string) $attrs['slug'], isset( $attrs['theme'] ) ? (string) $attrs['theme'] : '' );
				$found[ $key ] = true;
				$found        += $this->inside( 'part:' . $key );
			} elseif ( 'core/pattern' === $name && ! empty( $attrs['slug'] ) ) {
				$found += $this->inside( 'pattern:' . (string) $attrs['slug'] );
			} elseif ( 'core/block' === $name && ! empty( $attrs['ref'] ) ) {
				$found += $this->inside( 'block:' . (int) $attrs['ref'] );
			}

			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$this->walk( $block['innerBlocks'], $found );
			}
		}
	}

	/**
	 * Key of a part block: its slug when it belongs to the active theme, "theme//slug" otherwise.
	 *
	 * @param string $slug  Part slug.
	 * @param string $theme Theme the block names, empty for the active one.
	 * @return string
	 */
	private function key( string $slug, string $theme ): string {
		return '' === $theme || get_stylesheet() === $theme ? $slug : $theme . '//' . $slug;
	}

	/**
	 * Parts inside a part, a pattern or a synced pattern, worked out once per request.
	 *
	 * @param string $key "part:<key>", "pattern:<name>" or "block:<id>".
	 * @return array<string, true>
	 */
	private function inside( string $key ): array {
		if ( isset( $this->inside[ $key ] ) ) {
			return $this->inside[ $key ];
		}

		// Set before walking, so a part that shows itself (or a loop of patterns) ends here.
		$this->inside[ $key ] = array();
		list( $kind, $name )  = explode( ':', $key, 2 );
		$content              = '';

		if ( 'part' === $kind ) {
			$content = $this->get_parts()[ $name ]['content'] ?? '';
		} elseif ( 'pattern' === $kind && class_exists( '\WP_Block_Patterns_Registry' ) ) {
			$pattern = \WP_Block_Patterns_Registry::get_instance()->get_registered( $name );
			$content = is_array( $pattern ) && isset( $pattern['content'] ) ? (string) $pattern['content'] : '';
		} elseif ( 'block' === $kind ) {
			$post    = get_post( (int) $name );
			$content = $post instanceof \WP_Post && 'wp_block' === $post->post_type && 'publish' === $post->post_status ? $post->post_content : '';
		}

		$this->inside[ $key ] = $this->parts_in( $content );

		return $this->inside[ $key ];
	}

	/**
	 * Post types whose items are counted: public ones, and only those the current user can edit.
	 *
	 * WP-CLI and cron have no user and count every one.
	 *
	 * @return string[]
	 */
	public function post_types(): array {
		$names = array_values( array_diff( array_map( 'strval', get_post_types( array( 'public' => true ) ) ), array( 'attachment' ) ) );

		/**
		 * Filters the post types whose items are counted for template part usage.
		 *
		 * @param string[] $post_types Default: every public post type but attachments.
		 */
		$names = array_map( 'strval', (array) apply_filters( 'axle_page_template_usage_part_post_types', $names ) );
		// Pages first, then posts, then the rest as registered.
		$names = array_values( array_unique( array_merge( array_intersect( array( 'page', 'post' ), $names ), $names ) ) );

		return 0 === get_current_user_id() ? $names : array_values( array_intersect( $names, ReportPage::accessible_types() ) );
	}

	/**
	 * Stored template values that pick a template the theme has, with that template.
	 *
	 * Core strips ".php" and ".html" from a stored value before it looks for the block template.
	 *
	 * @return array<string, string> Stored value => template slug.
	 */
	private function custom_values(): array {
		$values = array();
		foreach ( array_keys( $this->get_template_map() ) as $slug ) {
			$slug = (string) $slug;
			if ( $this->templates->is_default( $slug ) ) {
				continue;
			}
			$values[ $slug ]           = $slug;
			$values[ $slug . '.php' ]  = $slug;
			$values[ $slug . '.html' ] = $slug;
		}

		return $values;
	}

	/**
	 * The first template of a list that the theme has.
	 *
	 * @param string[] $chain Template slugs, most specific first.
	 * @return string `index` when none is there.
	 */
	private function first( array $chain ): string {
		$map = $this->get_template_map();
		foreach ( $chain as $slug ) {
			if ( isset( $map[ $slug ] ) ) {
				return $slug;
			}
		}

		return 'index';
	}

	/**
	 * Template of an item with no template of its own and no page-specific one.
	 *
	 * @param string $post_type Post type name.
	 * @return string
	 */
	public function generic( string $post_type ): string {
		return $this->first( 'page' === $post_type ? array( 'page', 'singular', 'index' ) : array( 'single-' . $post_type, 'single', 'singular', 'index' ) );
	}

	/**
	 * Template one item is shown with, the way core's template loader picks it.
	 *
	 * @param \WP_Post $post Item.
	 * @return string Template slug.
	 */
	public function resolve( \WP_Post $post ): string {
		$chain = array();
		$name  = (string) $post->post_name;
		$type  = (string) $post->post_type;

		if ( 'page' === $type ) {
			$static = 'page' === get_option( 'show_on_front' );
			// The posts page shows the blog and never reads its own template.
			if ( $static && (int) get_option( 'page_for_posts' ) === $post->ID ) {
				return $this->first( array( 'home', 'index' ) );
			}
			if ( $static && (int) get_option( 'page_on_front' ) === $post->ID ) {
				$chain[] = 'front-page';
			}
			if ( (int) get_option( 'wp_page_for_privacy_policy' ) === $post->ID ) {
				$chain[] = 'privacy-policy';
			}
		}

		$own = (string) get_post_meta( $post->ID, Templates::META_KEY, true );
		if ( ! $this->templates->is_default( $own ) && 0 === validate_file( $own ) ) {
			$chain[] = (string) preg_replace( '/\.(php|html)$/', '', $own );
		}

		$prefix = 'page' === $type ? 'page-' : 'single-' . $type . '-';
		if ( urldecode( $name ) !== $name ) {
			$chain[] = $prefix . urldecode( $name );
		}
		$chain[] = $prefix . $name;
		if ( 'page' === $type ) {
			$chain[] = 'page-' . $post->ID;
		}

		return $this->first( array_merge( $chain, 'page' === $type ? array( 'page', 'singular', 'index' ) : array( 'single-' . $type, 'single', 'singular', 'index' ) ) );
	}

	/**
	 * Items of a post type whose template is not simply their own or the generic one, resolved one by one.
	 *
	 * The posts page, the front page and the privacy policy page, and items a
	 * template made for their slug or ID picks out. Usually none or a handful.
	 *
	 * @param string $post_type Post type name.
	 * @return array<int, string> ID => template slug.
	 */
	public function exceptions( string $post_type ): array {
		if ( isset( $this->exceptions[ $post_type ] ) ) {
			return $this->exceptions[ $post_type ];
		}

		$prefix = 'page' === $post_type ? 'page-' : 'single-' . $post_type . '-';
		$names  = array();
		$ids    = array();
		foreach ( array_keys( $this->get_template_map() ) as $slug ) {
			$slug = (string) $slug;
			if ( strlen( $slug ) <= strlen( $prefix ) || 0 !== strpos( $slug, $prefix ) ) {
				continue;
			}
			$rest    = substr( $slug, strlen( $prefix ) );
			$names[] = $rest;
			$names[] = strtolower( rawurlencode( $rest ) );
			if ( 'page' === $post_type && ctype_digit( $rest ) ) {
				$ids[] = (int) $rest;
			}
		}

		if ( 'page' === $post_type ) {
			if ( 'page' === get_option( 'show_on_front' ) ) {
				$ids[] = (int) get_option( 'page_for_posts' );
				$ids[] = (int) get_option( 'page_on_front' );
			}
			$ids[] = (int) get_option( 'wp_page_for_privacy_policy' );
		}

		$ids = array_filter( $ids );
		if ( $names ) {
			/**
			 * Filters how many items a template made for one slug (such as page-about) may pick out per post type.
			 *
			 * Usually one each. Items past the limit are counted with the generic template.
			 *
			 * @param int    $limit     Default 500.
			 * @param string $post_type Post type name.
			 */
			$limit = max( 1, (int) apply_filters( 'axle_page_template_usage_part_slug_items', 500, $post_type ) );
			$ids   = array_merge(
				$ids,
				get_posts(
					array(
						'post_type'              => $post_type,
						'post_status'            => 'any',
						'post_name__in'          => array_values( array_unique( $names ) ),
						'fields'                 => 'ids',
						'posts_per_page'         => $limit,
						'no_found_rows'          => true,
						'update_post_term_cache' => false,
					)
				)
			);
		}

		$resolved = array();
		foreach ( array_unique( array_map( 'intval', $ids ) ) as $id ) {
			$post = get_post( $id );
			if ( $post instanceof \WP_Post && $post_type === $post->post_type ) {
				$resolved[ $id ] = $this->resolve( $post );
			}
		}

		$this->exceptions[ $post_type ] = $resolved;

		return $resolved;
	}

	/**
	 * How many items of a post type are shown with each template.
	 *
	 * Counts the items the current user could see in the list, like every other count of the plugin.
	 *
	 * @param string $post_type Post type name.
	 * @return array<string, int> Template slug => items.
	 */
	public function template_counts( string $post_type ): array {
		if ( ! self::supported() ) {
			return array();
		}

		$values     = $this->custom_values();
		$exceptions = $this->exceptions( $post_type );
		$generic    = $this->generic( $post_type );
		$counts     = array();

		foreach ( $this->templates->count_buckets( $post_type, array_keys( $values ), array_keys( $exceptions ) ) as $bucket => $total ) {
			$bucket = (string) $bucket;
			if ( '' === $bucket ) {
				$slug = $generic;
			} elseif ( '#' === $bucket[0] ) {
				$slug = $exceptions[ (int) substr( $bucket, 1 ) ] ?? $generic;
			} else {
				$slug = $values[ $bucket ] ?? $generic;
			}
			$counts[ $slug ] = ( $counts[ $slug ] ?? 0 ) + (int) $total;
		}

		return $counts;
	}

	/**
	 * Every part of the theme, and every missing part a template points at, with where it shows.
	 *
	 * Missing parts come first, then headers, footers and the rest, each by title.
	 *
	 * @return array<string, array{key: string, slug: string, title: string, area: string, exists: bool, templates: string[], items: array<string, int>, total: int}> Part key => usage.
	 */
	public function usage(): array {
		$usage = array();
		foreach ( $this->get_parts() as $slug => $part ) {
			$usage[ (string) $slug ] = $this->row( (string) $slug, $part['title'], $part['area'], true );
		}

		$map = $this->get_template_map();
		foreach ( $map as $template => $data ) {
			foreach ( array_keys( $data['parts'] ) as $key ) {
				$key = (string) $key;
				if ( ! isset( $usage[ $key ] ) ) {
					$usage[ $key ] = $this->row( $key, $key, 'uncategorized', false );
				}
				$usage[ $key ]['templates'][] = (string) $template;
			}
		}

		foreach ( $this->post_types() as $post_type ) {
			foreach ( $this->template_counts( $post_type ) as $template => $count ) {
				foreach ( array_keys( $map[ $template ]['parts'] ?? array() ) as $key ) {
					$usage[ $key ]['items'][ $post_type ] = ( $usage[ $key ]['items'][ $post_type ] ?? 0 ) + $count;
					$usage[ $key ]['total']              += $count;
				}
			}
		}

		$order = array(
			'header' => 1,
			'footer' => 2,
		);
		uasort(
			$usage,
			static function ( array $a, array $b ) use ( $order ): int {
				return array( (int) $a['exists'], $order[ $a['area'] ] ?? 3, strtolower( $a['title'] ) ) <=> array( (int) $b['exists'], $order[ $b['area'] ] ?? 3, strtolower( $b['title'] ) );
			}
		);

		/**
		 * Filters the template part usage: where every part of the theme shows.
		 *
		 * @param array<string, array<string, mixed>> $usage Part key => key, slug, title, area, exists, templates, items (post type => count), total.
		 */
		return (array) apply_filters( 'axle_page_template_usage_part_usage', $usage );
	}

	/**
	 * An empty usage row.
	 *
	 * @param string $key    Part key.
	 * @param string $title  Part title.
	 * @param string $area   Part area.
	 * @param bool   $exists Whether the theme has the part.
	 * @return array{key: string, slug: string, title: string, area: string, exists: bool, templates: string[], items: array<string, int>, total: int}
	 */
	private function row( string $key, string $title, string $area, bool $exists ): array {
		$slash = strrpos( $key, '//' );

		return array(
			'key'       => $key,
			'slug'      => false === $slash ? $key : substr( $key, $slash + 2 ),
			'title'     => $title,
			'area'      => $area,
			'exists'    => $exists,
			'templates' => array(),
			'items'     => array(),
			'total'     => 0,
		);
	}

	/**
	 * Templates that show a part, directly or through another part or a pattern.
	 *
	 * @param string $key Part key.
	 * @return string[] Template slugs.
	 */
	public function templates_showing( string $key ): array {
		$showing = array();
		foreach ( $this->get_template_map() as $template => $data ) {
			if ( isset( $data['parts'][ $key ] ) ) {
				$showing[] = (string) $template;
			}
		}

		return $showing;
	}

	/**
	 * SQL that narrows a list query to the items shown with a part.
	 *
	 * @param string $post_type Post type of the list.
	 * @param string $key       Part key.
	 * @return string " AND ( ... )".
	 */
	public function where( string $post_type, string $key ): string {
		global $wpdb;

		$showing = $this->templates_showing( $key );
		if ( ! $showing ) {
			return ' AND 1 = 0';
		}

		$values     = $this->custom_values();
		$exceptions = $this->exceptions( $post_type );
		$values_in  = array_keys(
			array_filter(
				$values,
				static function ( string $slug ) use ( $showing ): bool {
					return in_array( $slug, $showing, true );
				}
			)
		);
		$except_in  = array_keys(
			array_filter(
				$exceptions,
				static function ( string $slug ) use ( $showing ): bool {
					return in_array( $slug, $showing, true );
				}
			)
		);
		$except_all = array_keys( $exceptions ) ? array_keys( $exceptions ) : array( 0 );
		$except_in  = $except_in ? $except_in : array( 0 );
		$generic_in = in_array( $this->generic( $post_type ), $showing, true ) ? 1 : 0;
		$value_list = $values_in ? $values_in : array( '' );

		// The item's stored template, the first one like get_post_meta(), or '' when it has none.
		$stored       = "COALESCE( ( SELECT aptu_part.meta_value FROM {$wpdb->postmeta} aptu_part WHERE aptu_part.post_id = {$wpdb->posts}.ID AND aptu_part.meta_key = %s ORDER BY aptu_part.meta_id LIMIT 1 ), '' )";
		$in_marks     = implode( ', ', array_fill( 0, count( $except_in ), '%d' ) );
		$all_marks    = implode( ', ', array_fill( 0, count( $except_all ), '%d' ) );
		$value_marks  = implode( ', ', array_fill( 0, count( $value_list ), '%s' ) );
		$custom_marks = implode( ', ', array_fill( 0, count( $values ), '%s' ) );

		// An item picked out by its slug, ID or a reading setting; else its own template; else the generic one.
		// Every list gets one placeholder per entry.
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		return $wpdb->prepare(
			" AND ( {$wpdb->posts}.ID IN ( {$in_marks} ) OR ( {$wpdb->posts}.ID NOT IN ( {$all_marks} ) AND ( ( %d = 1 AND {$stored} IN ( {$value_marks} ) ) OR ( %d = 1 AND {$stored} NOT IN ( {$custom_marks} ) ) ) ) )",
			array_merge(
				$except_in,
				$except_all,
				array( $values_in ? 1 : 0, Templates::META_KEY ),
				$value_list,
				array( $generic_in, Templates::META_KEY ),
				array_keys( $values )
			)
		);
		// phpcs:enable
	}

	/**
	 * Registers GET /axle-page-template-usage/v1/template-part-usage, for the Site Editor panel.
	 */
	public function register_route(): void {
		register_rest_route(
			'axle-page-template-usage/v1',
			self::ROUTE,
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'rest_usage' ),
				'permission_callback' => static function (): bool {
					return current_user_can( ReportPage::capability() );
				},
				'args'                => array(
					'id' => array(
						'description' => __( 'The template part, as theme//slug or slug.', 'axle-page-template-usage' ),
						'type'        => 'string',
						'required'    => true,
					),
				),
			)
		);
	}

	/**
	 * Where one part shows: counts per post type with links to the lists, and the templates that show it.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array<string, mixed>
	 */
	public function rest_usage( $request ): array {
		$id    = (string) $request->get_param( 'id' );
		$slash = strpos( $id, '//' );
		$key   = false === $slash ? $id : $this->key( substr( $id, $slash + 2 ), substr( $id, 0, $slash ) );
		$usage = $this->usage();
		$row   = $usage[ $key ] ?? $this->row( $key, $key, 'uncategorized', isset( $this->get_parts()[ $key ] ) );
		$map   = $this->get_template_map();
		$items = array();

		foreach ( $row['items'] as $post_type => $count ) {
			$object = get_post_type_object( (string) $post_type );
			if ( ! $count || ! $object ) {
				continue;
			}
			$items[] = array(
				'post_type' => (string) $post_type,
				'count'     => (int) $count,
				'text'      => self::count_text( (string) $post_type, (int) $count ),
				'url'       => self::list_url( (string) $post_type, $key ),
			);
		}

		return array(
			'key'       => $key,
			'title'     => $row['title'],
			'exists'    => $row['exists'],
			'total'     => (int) $row['total'],
			'items'     => $items,
			'templates' => array_map(
				static function ( string $slug ) use ( $map ): array {
					return array(
						'slug'  => $slug,
						'title' => $map[ $slug ]['title'] ?? $slug,
					);
				},
				$row['templates']
			),
			'report'    => ReportPage::url() . '#aptu-parts-title',
		);
	}

	/**
	 * "12 pages", "1 post" or "3 Books": a count with the name of the post type.
	 *
	 * @param string $post_type Post type name.
	 * @param int    $count     Items.
	 * @return string
	 */
	public static function count_text( string $post_type, int $count ): string {
		$number = number_format_i18n( $count );
		if ( 'page' === $post_type ) {
			/* translators: %s: number of pages. */
			return sprintf( _n( '%s page', '%s pages', $count, 'axle-page-template-usage' ), $number );
		}
		if ( 'post' === $post_type ) {
			/* translators: %s: number of posts. */
			return sprintf( _n( '%s post', '%s posts', $count, 'axle-page-template-usage' ), $number );
		}

		$object = get_post_type_object( $post_type );
		$label  = $object ? ( 1 === $count ? $object->labels->singular_name : $object->labels->name ) : $post_type;

		/* translators: 1: number of items, 2: post type name, such as Books. */
		return sprintf( __( '%1$s %2$s', 'axle-page-template-usage' ), $number, $label );
	}

	/**
	 * The list of a post type, narrowed to the items shown with a part.
	 *
	 * @param string $post_type Post type name.
	 * @param string $key       Part key.
	 * @return string
	 */
	public static function list_url( string $post_type, string $key ): string {
		return add_query_arg(
			array(
				'post_type'     => $post_type,
				self::QUERY_VAR => rawurlencode( $key ),
			),
			admin_url( 'edit.php' )
		);
	}
}
