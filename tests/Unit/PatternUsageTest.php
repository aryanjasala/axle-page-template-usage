<?php
/**
 * Tests for finding where a synced pattern is used.
 *
 * @package AryanX\Axle\PageTemplateUsage
 */

namespace AryanX\Axle\PageTemplateUsage\Tests\Unit;

use AryanX\Axle\PageTemplateUsage\PatternUsage;
use Brain\Monkey\Actions;
use Brain\Monkey\Functions;

final class PatternUsageTest extends TestCase {

	/** @var FakeWpdb */
	private $db;

	/**
	 * Capabilities the current user lacks.
	 *
	 * @var string[]
	 */
	private $denied = array();

	/** @var PatternUsage */
	private $patterns;

	protected function setUp(): void {
		parent::setUp();

		global $wpdb;
		$this->db = new FakeWpdb();
		$wpdb     = $this->db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		$this->denied = array();
		Functions\when( 'wp_cache_get_last_changed' )->justReturn( '1' );
		Functions\when( 'wp_cache_get' )->justReturn( false );
		Functions\when( 'wp_cache_set' )->justReturn( true );
		Functions\when( 'get_post_type_object' )->alias(
			static function ( $name ) {
				return new \WP_Post_Type( $name );
			}
		);
		Functions\when( 'get_the_title' )->justReturn( 'Call to action' );
		Functions\when( 'add_query_arg' )->alias(
			static function ( $args, $url ) {
				return $url . '?' . http_build_query( $args );
			}
		);
		Functions\when( 'admin_url' )->alias(
			static function ( $path = '' ) {
				return 'https://example.test/wp-admin/' . $path;
			}
		);
		Functions\when( 'number_format_i18n' )->alias(
			static function ( $number ) {
				return (string) $number;
			}
		);
		Functions\when( '_n' )->alias(
			static function ( $one, $many, $count ) {
				return 1 === $count ? $one : $many;
			}
		);
		Functions\when( 'get_post' )->alias(
			static function ( $id ) {
				$post             = new \WP_Post();
				$post->ID         = (int) $id;
				$post->post_title = 'Title ' . $id;
				$post->post_type  = 7 === $id ? 'wp_block' : 'wp_template';
				return $post;
			}
		);
		Functions\when( 'current_user_can' )->alias(
			function ( $cap ) {
				return ! in_array( $cap, $this->denied, true );
			}
		);

		$this->patterns = new PatternUsage();
	}

	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'] );
		parent::tearDown();
	}

	/**
	 * Queues what the two lookups find: the pattern itself, then the pattern inside which it sits.
	 */
	private function queue(): void {
		$this->db->results = array(
			array(
				(object) array( 'ID' => '10', 'post_type' => 'page' ),
				(object) array( 'ID' => '11', 'post_type' => 'post' ),
				(object) array( 'ID' => '20', 'post_type' => 'wp_template' ),
				(object) array( 'ID' => '21', 'post_type' => 'wp_template_part' ),
				(object) array( 'ID' => '7', 'post_type' => 'wp_block' ),
				(object) array( 'ID' => '99', 'post_type' => 'revision' ),
				(object) array( 'ID' => '5', 'post_type' => 'wp_block' ),
			),
			array(
				(object) array( 'ID' => '12', 'post_type' => 'page' ),
				(object) array( 'ID' => '5', 'post_type' => 'wp_block' ),
			),
		);
	}

	public function test_it_finds_every_place_and_follows_a_pattern_inside_a_pattern(): void {
		$this->queue();

		$found = $this->patterns->find( 5 );

		$this->assertSame( array( 'page' => array( 10, 12 ), 'post' => array( 11 ) ), $found['items'] );
		$this->assertSame( array( 20 ), $found['templates'] );
		$this->assertSame( array( 21 ), $found['parts'] );
		$this->assertSame( array( 7 ), $found['patterns'] );
		$this->assertFalse( $found['truncated'] );
		$this->assertStringContainsString( '"ref":5}', $this->db->queries[0] );
		$this->assertStringContainsString( '"ref":5,', $this->db->queries[0] );
		$this->assertCount( 2, $this->db->queries, 'A pattern that points back at the first one is not followed again.' );
	}

	public function test_the_lookup_leaves_out_the_trash_and_revisions_in_the_query(): void {
		$this->queue();

		$this->patterns->find( 5 );

		$this->assertStringContainsString( "post_status NOT IN ( 'trash', 'auto-draft' )", $this->db->queries[0] );
		$this->assertStringContainsString( "post_type NOT IN ( 'revision'", $this->db->queries[0] );
	}

	public function test_a_person_only_counts_what_they_may_read(): void {
		$this->queue();
		Functions\when( 'current_user_can' )->alias(
			static function ( $cap, $id = 0 ) {
				return ! ( 'edit_theme_options' === $cap || ( 'read_post' === $cap && 11 === $id ) );
			}
		);

		$usage = $this->patterns->usage( 5 );

		$this->assertSame( 2, $usage['total'], 'The post they cannot read is not counted.' );
		$this->assertSame( array( 'page' ), array_column( $usage['items'], 'post_type' ) );
		$this->assertSame( array(), $usage['templates'], 'Templates need edit_theme_options.' );
		$this->assertSame( array(), $usage['parts'] );
		$this->assertCount( 1, $usage['patterns'] );
	}

	public function test_an_editor_of_themes_sees_templates_and_parts(): void {
		$this->queue();

		$usage = $this->patterns->usage( 5 );

		$this->assertSame( 3, $usage['total'] );
		$this->assertSame( array( array( 'title' => 'Title 20' ) ), $usage['templates'] );
		$this->assertSame( array( array( 'title' => 'Title 21' ) ), $usage['parts'] );
		$this->assertSame( 3 + 1 + 1 + 1, PatternUsage::places( $usage ) );
	}

	public function test_a_pattern_nobody_uses_has_no_places(): void {
		$this->db->results = array( array() );

		$usage = $this->patterns->usage( 5 );

		$this->assertSame( 0, PatternUsage::places( $usage ) );
	}

	public function test_a_lookup_cut_short_says_so(): void {
		$rows = array();
		for ( $i = 1; $i <= 120; $i++ ) {
			$rows[] = (object) array( 'ID' => (string) ( 1000 + $i ), 'post_type' => 'page' );
		}
		$this->db->results = array( $rows );
		Functions\when( 'apply_filters' )->alias(
			static function ( $hook, $value ) {
				return 'axle_page_template_usage_pattern_scan_limit' === $hook ? 50 : $value;
			}
		);

		$found = $this->patterns->find( 5 );

		$this->assertTrue( $found['truncated'] );
		$this->assertCount( 50, $found['items']['page'] );
	}

	public function test_a_removed_pattern_that_was_in_use_fires_an_action(): void {
		$this->queue();
		Functions\when( 'get_post' )->alias(
			static function ( $id ) {
				$post            = new \WP_Post();
				$post->ID        = (int) $id;
				$post->post_type = 'wp_block';
				return $post;
			}
		);
		Actions\expectDone( 'axle_page_template_usage_pattern_removed' )->once()->with( 5, \Mockery::type( 'array' ) );

		$this->patterns->on_removed( 5 );
	}
}
