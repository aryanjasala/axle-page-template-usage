<?php
/**
 * Tests for the Site Health tests.
 *
 * @package AryanX\Axle\PageTemplateUsage
 */

namespace AryanX\Axle\PageTemplateUsage\Tests\Unit;

use AryanX\Axle\PageTemplateUsage\Health;
use AryanX\Axle\PageTemplateUsage\History;
use AryanX\Axle\PageTemplateUsage\Missing;
use AryanX\Axle\PageTemplateUsage\Templates;
use AryanX\Axle\PageTemplateUsage\ThemeCheck;
use AryanX\Axle\PageTemplateUsage\UpdateCheck;
use Brain\Monkey\Functions;
use Mockery;

final class HealthTest extends TestCase {

	/** @var Health */
	private $health;

	/** @var array<string, int> Items per stored template value, for pages. */
	private $counts = array();

	protected function setUp(): void {
		parent::setUp();

		Functions\when( 'get_stylesheet' )->justReturn( 'child' );
		Functions\when( 'get_template' )->justReturn( 'child' );
		Functions\when( 'wp_get_theme' )->alias(
			static function () {
				$theme = Mockery::mock();
				$theme->shouldReceive( 'exists' )->andReturn( true );
				$theme->shouldReceive( 'get' )->andReturnUsing(
					static function ( $field ) {
						return 'Version' === $field ? '1.0.0' : 'Child';
					}
				);
				$theme->shouldReceive( 'get_page_templates' )->andReturn( array( 'wide.php' => 'Wide' ) );
				return $theme;
			}
		);
		Functions\when( 'get_site_transient' )->justReturn(
			(object) array(
				'response' => array(
					'child' => array(
						'new_version' => '2.0.0',
						'package'     => 'https://example.test/child.zip',
					),
				),
			)
		);
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'get_current_user_id' )->justReturn( 1 );
		Functions\when( 'get_post_types' )->justReturn( array( 'page' ) );
		Functions\when( 'post_type_exists' )->justReturn( true );
		Functions\when( 'get_post_type_object' )->alias(
			static function ( $name ) {
				return new \WP_Post_Type( $name );
			}
		);
		Functions\when( 'wp_cache_get' )->alias(
			function ( $key ) {
				return 'counts:page' === $key ? $this->counts : false;
			}
		);
		Functions\when( 'number_format_i18n' )->alias( 'strval' );
		Functions\when( 'admin_url' )->alias(
			static function ( $path = '' ) {
				return 'https://example.test/wp-admin/' . $path;
			}
		);
		Functions\when( 'add_query_arg' )->alias(
			static function ( $args, $url ) {
				return $url . '?' . http_build_query( $args );
			}
		);

		$history      = new History();
		$templates    = new Templates( $history );
		$this->health = new Health( new Missing( $templates ), new UpdateCheck( $templates, new ThemeCheck( $templates, $history ) ) );
	}

	public function test_an_update_nobody_checked_is_not_called_good_while_pages_use_templates(): void {
		$this->counts = array( 'wide.php' => 3 );

		$result = $this->health->run_update();

		$this->assertSame( 'recommended', $result['status'] );
		$this->assertStringContainsString( 'not checked', $result['label'] );
		$this->assertStringContainsString( 'Child', $result['description'] );
	}

	public function test_an_unchecked_update_is_fine_when_no_page_uses_a_template(): void {
		$this->counts = array( 'default' => 5 );

		$this->assertSame( 'good', $this->health->run_update()['status'] );
	}
}
