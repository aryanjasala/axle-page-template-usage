<?php
/**
 * Tests for revisions that keep the template.
 *
 * @package AryanX\Axle\PageTemplateUsage
 */

namespace AryanX\Axle\PageTemplateUsage\Tests\Unit;

use AryanX\Axle\PageTemplateUsage\History;
use AryanX\Axle\PageTemplateUsage\Revisions;
use AryanX\Axle\PageTemplateUsage\Templates;
use Brain\Monkey\Actions;
use Brain\Monkey\Functions;
use Mockery;

final class RevisionsTest extends TestCase {

	/**
	 * Post meta by post ID, then key.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private $meta = array();

	/** @var Revisions */
	private $revisions;

	protected function setUp(): void {
		parent::setUp();

		$this->meta = array();
		$theme      = Mockery::mock();
		$theme->shouldReceive( 'get_page_templates' )->andReturn( array( 'page-wide' => 'Wide', 'page-narrow' => 'Narrow' ) );
		Functions\when( 'wp_get_theme' )->justReturn( $theme );
		Functions\when( 'post_type_supports' )->justReturn( true );
		Functions\when( 'get_post_type' )->alias(
			static function ( $id ) {
				return $id >= 100 ? 'revision' : 'page';
			}
		);
		Functions\when( 'get_post' )->alias(
			static function ( $id ) {
				$post              = new \WP_Post();
				$post->ID          = (int) $id;
				$post->post_type   = 'page';
				$post->post_status = 'publish';
				return $post;
			}
		);
		Functions\when( 'get_post_meta' )->alias(
			function ( $id, $key ) {
				return $this->meta[ $id ][ $key ] ?? '';
			}
		);
		Functions\when( 'metadata_exists' )->alias(
			function ( $type, $id, $key ) {
				return isset( $this->meta[ $id ] ) && array_key_exists( $key, $this->meta[ $id ] );
			}
		);
		Functions\when( 'update_metadata' )->alias(
			function ( $type, $id, $key, $value ) {
				$this->meta[ $id ][ $key ] = $value;
				return true;
			}
		);
		Functions\when( 'update_post_meta' )->alias(
			function ( $id, $key, $value ) {
				$this->meta[ $id ][ $key ] = $value;
				return true;
			}
		);
		Functions\when( 'wp_cache_delete' )->justReturn( true );
		Functions\when( 'wp_generate_uuid4' )->justReturn( 'aaaa-bbbb' );
		Functions\when( 'get_current_user_id' )->justReturn( 1 );
		Functions\when( 'is_wp_error' )->alias(
			static function ( $thing ) {
				return $thing instanceof \WP_Error;
			}
		);

		$this->revisions = new Revisions( new Templates( new History() ) );
	}

	public function test_the_template_joins_the_revisioned_keys_of_a_type_that_has_templates(): void {
		$this->assertSame( array( 'footnotes', '_wp_page_template' ), $this->revisions->revisioned_keys( array( 'footnotes' ), 'page' ) );
		$this->assertSame( array( '_wp_page_template' ), $this->revisions->revisioned_keys( array( '_wp_page_template' ), 'page' ), 'Not added twice.' );
	}

	public function test_a_type_without_templates_is_left_alone(): void {
		$theme = Mockery::mock();
		$theme->shouldReceive( 'get_page_templates' )->andReturn( array() );
		Functions\when( 'wp_get_theme' )->justReturn( $theme );

		$this->assertSame( array(), $this->revisions->revisioned_keys( array(), 'book' ) );
	}

	public function test_the_filter_can_turn_the_feature_off(): void {
		\Brain\Monkey\Filters\expectApplied( 'axle_page_template_usage_revision_template' )->once()->with( true, 'page' )->andReturn( false );

		$this->assertFalse( $this->revisions->tracks( 'page' ) );
	}

	public function test_the_compare_screen_gets_a_template_row(): void {
		$fields = $this->revisions->revision_fields( array( 'post_title' => 'Title' ), array( 'post_type' => 'page' ) );

		$this->assertSame( 'Template', $fields['_wp_page_template'] );
	}

	public function test_the_row_names_the_template_and_says_default_for_a_tracked_revision_without_one(): void {
		$tracked          = new \WP_Post();
		$tracked->ID      = 101;
		$tracked->post_type = 'revision';
		$tracked->post_parent = 5;
		$this->meta[101]  = array( Revisions::MARKER => 1 );
		$untracked        = new \WP_Post();
		$untracked->ID    = 102;
		$untracked->post_type = 'revision';
		$untracked->post_parent = 5;

		$this->assertSame( 'Wide', $this->revisions->display( 'page-wide', '_wp_page_template', $tracked ) );
		$this->assertSame( 'Default', $this->revisions->display( '', '_wp_page_template', $tracked ) );
		$this->assertSame( 'Default', $this->revisions->display( '', '_wp_page_template', $untracked ), 'Saved before tracking: the page has no template either, so no row.' );
		$this->meta[5] = array( '_wp_page_template' => 'page-wide' );
		$this->assertSame( 'Wide', $this->revisions->display( '', '_wp_page_template', $untracked ), 'Saved before tracking: unknown, so it shows the page own template and the compare screen adds no false row.' );
		$this->assertSame( 'gone.php', $this->revisions->display( 'gone.php', '_wp_page_template', $tracked ), 'A template the theme lost shows its stored value.' );
		$this->meta[5] = array( '_wp_page_template' => 'gone.php' );
		$this->assertSame( 'gone.php', $this->revisions->display( '', '_wp_page_template', $untracked ), 'An unmarked revision of a page whose template was lost matches the page side.' );
	}

	public function test_a_new_revision_is_marked(): void {
		$this->revisions->mark( 101, 5 );

		$this->assertSame( 1, $this->meta[101][ Revisions::MARKER ] );
	}

	public function test_restoring_gives_the_page_the_template_the_revision_had(): void {
		$this->meta[5]   = array( '_wp_page_template' => 'page-narrow' );
		$this->meta[101] = array(
			'_wp_page_template' => 'page-wide',
			Revisions::MARKER   => 1,
		);
		Actions\expectDone( 'axle_page_template_usage_revision_template_restored' )->once();

		$this->revisions->before_restore( 5, 101 );
		$this->revisions->after_restore( 5, 101 );

		$this->assertSame( 'page-wide', $this->meta[5]['_wp_page_template'] );
	}

	public function test_a_tracked_revision_without_a_template_brings_back_the_default(): void {
		$this->meta[5]   = array( '_wp_page_template' => 'page-narrow' );
		$this->meta[101] = array( Revisions::MARKER => 1 );

		$this->revisions->after_restore( 5, 101 );

		$this->assertSame( 'default', $this->meta[5]['_wp_page_template'] );
	}

	public function test_a_revision_from_before_tracking_leaves_the_template_alone(): void {
		$this->meta[5] = array( '_wp_page_template' => 'page-narrow' );

		$this->revisions->after_restore( 5, 101 );

		$this->assertSame( 'page-narrow', $this->meta[5]['_wp_page_template'] );
	}

	public function test_a_template_the_theme_lost_is_not_restored(): void {
		$this->meta[5]   = array( '_wp_page_template' => 'page-narrow' );
		$this->meta[101] = array( '_wp_page_template' => 'removed.php' );
		Actions\expectDone( 'axle_page_template_usage_revision_template_skipped' )->once();

		$this->revisions->after_restore( 5, 101 );

		$this->assertSame( 'page-narrow', $this->meta[5]['_wp_page_template'] );
	}

	public function test_nothing_happens_when_the_template_is_the_same(): void {
		$this->meta[5]   = array( '_wp_page_template' => 'page-wide' );
		$this->meta[101] = array( '_wp_page_template' => 'page-wide' );
		Actions\expectDone( 'axle_page_template_usage_revision_template_restored' )->never();

		$this->revisions->after_restore( 5, 101 );

		$this->assertSame( 'page-wide', $this->meta[5]['_wp_page_template'] );
	}

	public function test_the_filter_can_keep_the_current_template(): void {
		$this->meta[5]   = array( '_wp_page_template' => 'page-narrow' );
		$this->meta[101] = array( '_wp_page_template' => 'page-wide' );
		\Brain\Monkey\Filters\expectApplied( 'axle_page_template_usage_restore_revision_template' )->once()->andReturn( false );

		$this->revisions->after_restore( 5, 101 );

		$this->assertSame( 'page-narrow', $this->meta[5]['_wp_page_template'] );
	}

	public function test_core_is_kept_from_restoring_the_template_itself(): void {
		$this->assertSame( array( 'footnotes' ), $this->revisions->without_template( array( 'footnotes', '_wp_page_template' ) ) );
	}
}
