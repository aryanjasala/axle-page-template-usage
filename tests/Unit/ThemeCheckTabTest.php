<?php
/**
 * Tests for the Check a theme tab's form handlers.
 *
 * @package AryanX\Axle\PageTemplateUsage
 */

namespace AryanX\Axle\PageTemplateUsage\Tests\Unit;

use AryanX\Axle\PageTemplateUsage\Admin\ThemeCheckTab;
use AryanX\Axle\PageTemplateUsage\History;
use AryanX\Axle\PageTemplateUsage\Templates;
use AryanX\Axle\PageTemplateUsage\ThemeCheck;
use Brain\Monkey\Functions;

/**
 * Stops a handler where it would redirect and exit.
 */
final class RedirectedException extends \RuntimeException {
}

final class ThemeCheckTabTest extends TestCase {

	/** @var ThemeCheckTab */
	private $tab;

	protected function setUp(): void {
		parent::setUp();

		Functions\when( 'check_admin_referer' )->justReturn( 1 );
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'wp_unslash' )->returnArg();
		Functions\when( 'sanitize_text_field' )->returnArg();
		Functions\when( 'wp_get_referer' )->justReturn( false );
		Functions\when( 'admin_url' )->alias(
			static function ( $path = '' ) {
				return 'https://example.test/wp-admin/' . $path;
			}
		);
		Functions\when( 'add_query_arg' )->alias(
			static function ( $args, $url ) {
				return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . http_build_query( $args );
			}
		);
		Functions\when( 'wp_safe_redirect' )->alias(
			static function () {
				throw new RedirectedException();
			}
		);

		$history   = new History();
		$templates = new Templates( $history );
		$this->tab = new ThemeCheckTab( $templates, new ThemeCheck( $templates, $history ) );
	}

	protected function tearDown(): void {
		unset( $_POST['theme'] );
		parent::tearDown();
	}

	public function test_removing_the_plan_of_a_theme_that_is_active_now_removes_it(): void {
		// The plan was saved for "next", which is active now: its plan was not used, a filter held it back.
		Functions\when( 'get_stylesheet' )->justReturn( 'next' );
		Functions\when( 'wp_get_themes' )->justReturn( array() );
		$this->options[ ThemeCheck::OPTION_MAPS ] = array(
			'next' => array( 'map' => array( 'page' => array( 'old.php' => 'default' ) ) ),
		);
		$_POST['theme']                           = 'next';

		try {
			$this->tab->handle_clear();
			$this->fail( 'The handler redirects.' );
		} catch ( RedirectedException $done ) {
			unset( $done );
		}

		$this->assertArrayNotHasKey( 'next', $this->options[ ThemeCheck::OPTION_MAPS ] );
	}
}
