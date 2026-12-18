<?php
/**
 * Tests for the count and the move after a template is deleted.
 *
 * @package AryanX\Axle\PageTemplateUsage
 */

namespace AryanX\Axle\PageTemplateUsage\Tests\Unit;

use AryanX\Axle\PageTemplateUsage\History;
use AryanX\Axle\PageTemplateUsage\TemplateDelete;
use AryanX\Axle\PageTemplateUsage\Templates;
use Brain\Monkey\Actions;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Mockery;

final class TemplateDeleteTest extends TestCase {

	/**
	 * Capabilities the current user has.
	 *
	 * @var string[]
	 */
	private $caps = array( 'edit_pages', 'edit_posts', 'edit_others_pages', 'read_private_pages', 'edit_others_posts', 'read_private_posts' );

	/**
	 * Templates the theme offers for pages.
	 *
	 * @var array<string, string>
	 */
	private $offered = array( 'page-wide' => 'Wide' );

	/** @var TemplateDelete */
	private $delete;

	protected function setUp(): void {
		parent::setUp();

		$theme = Mockery::mock();
		$theme->shouldReceive( 'get_page_templates' )->andReturnUsing(
			function () {
				return $this->offered;
			}
		);
		Functions\when( 'wp_get_theme' )->justReturn( $theme );

		$types = array(
			'page' => new \WP_Post_Type( 'page' ),
			'post' => new \WP_Post_Type( 'post' ),
		);
		Functions\when( 'get_post_type_object' )->alias(
			static function ( $name ) use ( $types ) {
				return $types[ $name ] ?? null;
			}
		);
		Functions\when( 'get_post_types' )->justReturn( array( 'page' => 'page', 'post' => 'post' ) );
		Functions\when( 'post_type_exists' )->justReturn( true );
		Functions\when( 'current_user_can' )->alias(
			function ( $cap ) {
				return in_array( $cap, $this->caps, true );
			}
		);
		Functions\when( 'get_current_user_id' )->justReturn( 5 );
		Functions\when( 'wp_cache_set' )->justReturn( true );
		Functions\when( 'admin_url' )->alias(
			static function ( $path = '' ) {
				return 'https://example.test/wp-admin/' . $path;
			}
		);
		Functions\when( 'wp_cache_get' )->alias(
			static function ( $key ) {
				$counts = array(
					'counts:page' => array(
						'aptu-gone' => 40,
						'page-wide' => 5,
					),
					'counts:post' => array( 'aptu-gone' => 3 ),
				);
				return $counts[ $key ] ?? false;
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

		$this->delete = new TemplateDelete( new Templates( new History() ), new History() );
	}

	public function test_a_deleted_template_counts_the_pages_that_used_it(): void {
		$impact = $this->delete->impact( 'aptu-gone' );

		$this->assertSame( 43, $impact['total'] );
		$this->assertSame( array( 'page', 'post' ), array_column( $impact['items'], 'post_type' ) );
		$this->assertSame( '40 pages', $impact['items'][0]['label'] );
		$this->assertSame( '3 posts', $impact['items'][1]['label'] );
	}

	public function test_a_template_the_theme_still_offers_breaks_nothing(): void {
		$this->assertSame( 0, $this->delete->impact( 'page-wide' )['total'] );
	}

	public function test_post_types_the_person_cannot_edit_are_left_out(): void {
		$this->caps = array( 'edit_pages', 'edit_others_pages', 'read_private_pages', 'edit_others_posts', 'read_private_posts' );

		$impact = $this->delete->impact( 'aptu-gone' );

		$this->assertSame( 40, $impact['total'] );
		$this->assertSame( array( 'page' ), array_column( $impact['items'], 'post_type' ) );
	}

	public function test_the_default_template_and_nothing_have_no_impact(): void {
		$this->assertSame( 0, $this->delete->impact( 'default' )['total'] );
		$this->assertSame( 0, $this->delete->impact( '' )['total'] );
	}

	public function test_the_filter_has_the_last_word_on_the_impact(): void {
		Filters\expectApplied( 'axle_page_template_usage_template_delete_impact' )->once()->andReturnUsing(
			static function ( $impact ) {
				$impact['restore_url'] = 'https://example.test/restore';
				return $impact;
			}
		);

		$this->assertSame( 'https://example.test/restore', $this->delete->impact( 'aptu-gone' )['restore_url'] );
	}

	public function test_the_restore_link_appears_only_when_something_can_restore(): void {
		$this->assertSame( '', TemplateDelete::restore_url() );

		Filters\expectApplied( 'axle_page_template_usage_template_restore_url' )->once()->with( '' )->andReturn( 'https://example.test/trash' );
		$this->assertSame( 'https://example.test/trash', TemplateDelete::restore_url() );
	}

	public function test_the_delete_response_carries_the_count(): void {
		$request         = new \WP_REST_Request();
		$request->method = 'DELETE';
		$request->route  = '/wp/v2/templates/twentytwentyfive//aptu-gone';
		$response        = new \WP_REST_Response(
			array(
				'deleted'  => true,
				'previous' => array( 'slug' => 'aptu-gone' ),
			)
		);

		$result = $this->delete->add_to_delete_response( $response, null, $request )->get_data();

		$this->assertSame( 43, $result['axle_page_template_usage']['total'] );
	}

	public function test_other_requests_are_left_alone(): void {
		$get         = new \WP_REST_Request();
		$get->route  = '/wp/v2/templates/twentytwentyfive//aptu-gone';
		$parts       = new \WP_REST_Request();
		$parts->method = 'DELETE';
		$parts->route  = '/wp/v2/template-parts/twentytwentyfive//header';
		$data        = array( 'deleted' => true );

		$this->assertSame( $data, $this->delete->add_to_delete_response( new \WP_REST_Response( $data ), null, $get )->get_data() );
		$this->assertSame( $data, $this->delete->add_to_delete_response( new \WP_REST_Response( $data ), null, $parts )->get_data() );
	}

	public function test_a_person_without_the_capability_gets_the_plain_response(): void {
		$this->caps      = array( 'edit_posts', 'edit_others_pages', 'read_private_pages', 'edit_others_posts', 'read_private_posts' );
		$request         = new \WP_REST_Request();
		$request->method = 'DELETE';
		$request->route  = '/wp/v2/templates/twentytwentyfive//aptu-gone';
		$data            = array( 'deleted' => true );

		$this->assertSame( $data, $this->delete->add_to_delete_response( new \WP_REST_Response( $data ), null, $request )->get_data() );
	}

	public function test_an_action_fires_when_a_template_that_pages_use_is_deleted(): void {
		Actions\expectDone( 'axle_page_template_usage_template_deleted' )->once()->with( 'aptu-gone', Mockery::type( 'array' ) );
		$post            = new \WP_Post();
		$post->post_type = 'wp_template';
		$post->post_name = 'aptu-gone';

		$this->delete->on_deleted( 9, $post );
	}

	public function test_no_action_fires_for_other_post_types_or_when_nothing_broke(): void {
		Actions\expectDone( 'axle_page_template_usage_template_deleted' )->never();
		$page            = new \WP_Post();
		$page->post_type = 'page';
		$page->post_name = 'aptu-gone';
		$quiet            = new \WP_Post();
		$quiet->post_type = 'wp_template';
		$quiet->post_name = 'page-wide';

		$this->delete->on_deleted( 9, $page );
		$this->delete->on_deleted( 10, $quiet );
	}
}
