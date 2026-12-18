<?php
/**
 * Tests for template part usage: which template an item is shown with, and which parts a template shows.
 *
 * @package AryanX\Axle\PageTemplateUsage
 */

namespace AryanX\Axle\PageTemplateUsage\Tests\Unit;

use AryanX\Axle\PageTemplateUsage\TemplateParts;
use AryanX\Axle\PageTemplateUsage\Templates;
use Brain\Monkey\Functions;

final class TemplatePartsTest extends TestCase {

	/** @var FakeWpdb */
	private $db;

	/** @var TemplateParts */
	private $parts;

	/**
	 * Parsed blocks for each piece of markup, so tests need no block parser.
	 *
	 * @var array<string, array>
	 */
	private $blocks = array();

	/**
	 * Templates of the theme: slug => markup.
	 *
	 * @var array<string, string>
	 */
	private $theme_templates = array();

	/**
	 * Parts of the theme: slug => markup.
	 *
	 * @var array<string, string>
	 */
	private $theme_parts = array();

	/**
	 * Stored template of each item, by ID.
	 *
	 * @var array<int, string>
	 */
	private $meta = array();

	protected function setUp(): void {
		parent::setUp();

		global $wpdb;
		$this->db = new FakeWpdb();
		$wpdb     = $this->db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		Functions\when( 'wp_is_block_theme' )->justReturn( true );
		Functions\when( 'get_stylesheet' )->justReturn( 'tt' );
		Functions\when( 'get_current_user_id' )->justReturn( 1 );
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'validate_file' )->justReturn( 0 );
		Functions\when( 'get_post_types' )->justReturn( array( 'page', 'post', 'attachment' ) );
		Functions\when( 'get_post_type_object' )->alias(
			static function ( $name ) {
				return new \WP_Post_Type( $name );
			}
		);
		Functions\when( 'parse_blocks' )->alias(
			function ( $content ) {
				return $this->blocks[ $content ] ?? array();
			}
		);
		Functions\when( 'get_block_templates' )->alias(
			function ( $query, $type ) {
				$list = 'wp_template_part' === $type ? $this->theme_parts : $this->theme_templates;
				$out  = array();
				foreach ( $list as $slug => $content ) {
					$out[] = (object) array(
						'id'      => 'tt//' . $slug,
						'slug'    => $slug,
						'title'   => ucfirst( $slug ),
						'area'    => 0 === strpos( $slug, 'header' ) ? 'header' : 'uncategorized',
						'content' => $content,
					);
				}
				return $out;
			}
		);
		Functions\when( 'get_post_meta' )->alias(
			function ( $id ) {
				return $this->meta[ (int) $id ] ?? '';
			}
		);
		Functions\when( 'get_posts' )->justReturn( array() );
		Functions\when( 'wp_cache_get' )->justReturn( false );
		Functions\when( 'wp_cache_set' )->justReturn( true );
		Functions\when( 'wp_json_encode' )->alias( 'json_encode' );

		\WP_Block_Patterns_Registry::get_instance()->registered = array();
		$this->parts = new TemplateParts( new Templates() );
	}

	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'] );
		parent::tearDown();
	}

	/**
	 * A template part block.
	 *
	 * @param string $slug  Part slug.
	 * @param string $theme Theme attribute, empty for none.
	 * @return array
	 */
	private static function part( string $slug, string $theme = '' ): array {
		$attrs = array( 'slug' => $slug );
		if ( '' !== $theme ) {
			$attrs['theme'] = $theme;
		}

		return array(
			'blockName'   => 'core/template-part',
			'attrs'       => $attrs,
			'innerBlocks' => array(),
		);
	}

	/**
	 * A group around other blocks.
	 *
	 * @param array $inner Inner blocks.
	 * @return array
	 */
	private static function group( array $inner ): array {
		return array(
			'blockName'   => 'core/group',
			'attrs'       => array(),
			'innerBlocks' => $inner,
		);
	}

	/**
	 * A theme with templates, parts, a pattern and a synced pattern.
	 */
	private function theme(): void {
		$this->theme_templates = array(
			'index'       => 'T:index',
			'page'        => 'T:page',
			'single'      => 'T:single',
			'landing'     => 'T:landing',
			'page-about'  => 'T:about',
			'front-page'  => 'T:front',
			'home'        => 'T:home',
		);
		$this->theme_parts     = array(
			'header'      => 'P:header',
			'header-dark' => 'P:header-dark',
			'logo'        => 'P:logo',
			'footer'      => 'P:footer',
			'promo'       => 'P:promo',
		);
		$this->blocks          = array(
			'T:index'       => array( self::part( 'header', 'tt' ), self::part( 'footer' ) ),
			// A group around the parts, and a pattern that holds the promo part.
			'T:page'        => array(
				self::group( array( self::part( 'header-dark' ) ) ),
				array(
					'blockName'   => 'core/pattern',
					'attrs'       => array( 'slug' => 'tt/promo' ),
					'innerBlocks' => array(),
				),
				self::part( 'footer' ),
			),
			'T:single'      => array( self::part( 'header' ), self::part( 'footer' ) ),
			'T:landing'     => array( self::part( 'footer' ) ),
			// A part saved for another theme renders nothing, and so does one the theme lacks.
			'T:about'       => array( self::part( 'header', 'old-theme' ), self::part( 'sidebar' ) ),
			'T:front'       => array( self::part( 'header' ) ),
			'T:home'        => array( self::part( 'header' ) ),
			// header-dark holds the logo, and the logo holds itself: no endless loop.
			'P:header-dark' => array( self::part( 'logo' ) ),
			'P:logo'        => array( self::part( 'logo' ) ),
			'PAT:promo'     => array( self::part( 'promo' ) ),
		);
		\WP_Block_Patterns_Registry::get_instance()->registered = array( 'tt/promo' => array( 'content' => 'PAT:promo' ) );
	}

	public function test_a_template_shows_the_parts_in_it_inside_groups_other_parts_and_patterns(): void {
		$this->theme();

		$map = $this->parts->get_template_map();

		$this->assertSame( array( 'header-dark', 'logo', 'promo', 'footer' ), array_keys( $map['page']['parts'] ) );
		$this->assertSame( array( 'header', 'footer' ), array_keys( $map['index']['parts'] ), 'A theme attribute of the active theme is the same part.' );
		$this->assertSame( array( 'old-theme//header', 'sidebar' ), array_keys( $map['page-about']['parts'] ) );
	}

	public function test_an_item_gets_the_template_core_would_pick(): void {
		$this->theme();
		$page = static function ( int $id, string $name, string $type = 'page' ): \WP_Post {
			return new \WP_Post(
				array(
					'ID'        => $id,
					'post_name' => $name,
					'post_type' => $type,
				)
			);
		};
		$this->options['show_on_front']              = 'page';
		$this->options['page_on_front']              = 3;
		$this->options['page_for_posts']             = 4;
		$this->options['wp_page_for_privacy_policy'] = 5;
		$this->meta                                  = array(
			2 => 'landing.php',
			4 => 'landing',
			6 => 'templates/gone.php',
		);

		$this->assertSame( 'page', $this->parts->resolve( $page( 1, 'plain' ) ) );
		$this->assertSame( 'landing', $this->parts->resolve( $page( 2, 'sale' ) ), 'The .php of a stored value is dropped, like core does.' );
		$this->assertSame( 'front-page', $this->parts->resolve( $page( 3, 'welcome' ) ) );
		$this->assertSame( 'home', $this->parts->resolve( $page( 4, 'blog' ) ), 'The posts page ignores its own template.' );
		$this->assertSame( 'page', $this->parts->resolve( $page( 5, 'privacy' ) ), 'No privacy-policy template, so the page one.' );
		$this->assertSame( 'page', $this->parts->resolve( $page( 6, 'old' ) ), 'A template the theme lost falls back.' );
		$this->assertSame( 'page-about', $this->parts->resolve( $page( 7, 'about' ) ) );
		$this->assertSame( 'single', $this->parts->resolve( $page( 8, 'hello', 'post' ) ) );

		unset( $this->theme_templates['page'], $this->theme_templates['single'] );
		$this->parts = new TemplateParts( new Templates() );
		$this->assertSame( 'index', $this->parts->resolve( $page( 1, 'plain' ) ), 'No page or singular template, so index.' );
	}

	public function test_items_are_counted_per_template_and_summed_per_part_with_missing_parts_first(): void {
		$this->theme();
		$this->options['show_on_front']  = 'page';
		$this->options['page_for_posts'] = 4;
		$this->meta                      = array( 4 => 'landing' );
		Functions\when( 'get_posts' )->justReturn( array( 7 ) );
		Functions\when( 'get_post' )->alias(
			static function ( $id ) {
				return new \WP_Post(
					array(
						'ID'        => (int) $id,
						'post_name' => 7 === (int) $id ? 'about' : 'blog',
						'post_type' => 'page',
					)
				);
			}
		);
		// Pages: 10 on no template of their own, 3 on "landing", the posts page and the about page by ID. Posts: 5.
		$this->db->results = array(
			array(
				(object) array( 'bucket' => '', 'total' => 10 ),
				(object) array( 'bucket' => 'landing', 'total' => 3 ),
				(object) array( 'bucket' => '#4', 'total' => 1 ),
				(object) array( 'bucket' => '#7', 'total' => 1 ),
			),
			array( (object) array( 'bucket' => '', 'total' => 5 ) ),
		);

		$usage = $this->parts->usage();

		$this->assertSame( array( 'page', 'post' ), array_keys( $usage['footer']['items'] ), 'Attachments are not counted.' );
		$this->assertSame( 13, $usage['footer']['items']['page'], 'page.html (10) and landing (3).' );
		$this->assertSame( 5, $usage['footer']['items']['post'] );
		$this->assertSame( 10, $usage['logo']['items']['page'], 'Inside header-dark, on page.html.' );
		$this->assertSame( 10, $usage['promo']['total'], 'Inside a pattern on page.html.' );
		$this->assertSame( 6, $usage['header']['total'], 'The posts page (home) and every post.' );
		$this->assertSame( array( 'old-theme//header', 'sidebar' ), array_slice( array_keys( $usage ), 0, 2 ), 'Missing parts come first.' );
		$this->assertFalse( $usage['sidebar']['exists'] );
		$this->assertSame( 1, $usage['sidebar']['total'], 'The about page shows nothing there.' );
		$this->assertSame( array( 'page-about' ), $usage['sidebar']['templates'] );

		$sql = $this->db->queries[0];
		$this->assertStringContainsString( "p.ID IN ( 4, 7 )", $sql, 'The posts page and the about page are counted one by one.' );
		$this->assertStringContainsString( "'landing.php'", $sql, 'A stored value with .php picks the template too.' );
	}

	public function test_someone_who_cannot_edit_posts_gets_no_post_counts(): void {
		$this->theme();
		Functions\when( 'current_user_can' )->alias(
			static function ( $cap ) {
				return 'edit_posts' !== $cap;
			}
		);
		$this->db->results = array( array( (object) array( 'bucket' => '', 'total' => 2 ) ) );

		$this->assertSame( array( 'page' ), $this->parts->post_types() );
		$this->assertSame( array( 'page' => 2 ), $this->parts->usage()['footer']['items'] );
	}

	public function test_the_list_filter_matches_the_template_rules(): void {
		$this->theme();
		$this->options['show_on_front']  = 'page';
		$this->options['page_for_posts'] = 4;
		Functions\when( 'get_post' )->alias(
			static function ( $id ) {
				return new \WP_Post(
					array(
						'ID'        => (int) $id,
						'post_name' => 'blog',
						'post_type' => 'page',
					)
				);
			}
		);

		$where = $this->parts->where( 'page', 'header-dark' );

		// Only page.html shows header-dark: pages on no template of their own, and not the posts page.
		$this->assertStringContainsString( 'wp_posts.ID IN ( 0 )', $where, 'No item picked out by slug or ID shows it.' );
		$this->assertStringContainsString( 'wp_posts.ID NOT IN ( 4 )', $where );
		$this->assertStringContainsString( "IN ( 'page', 'page.php', 'page.html' ) )", $where, 'A stored value of page picks page.html too, as in core.' );
		$this->assertStringContainsString( "( 1 = 1 AND COALESCE(", $where, 'The generic page template shows it.' );
		$this->assertSame( ' AND 1 = 0', $this->parts->where( 'page', 'no-such-part' ) );
	}

	public function test_a_classic_theme_has_nothing_to_report(): void {
		Functions\when( 'wp_is_block_theme' )->justReturn( false );

		$this->assertSame( array(), $this->parts->get_parts() );
		$this->assertSame( array(), $this->parts->usage() );
	}
}
