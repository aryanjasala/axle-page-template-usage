<?php
/**
 * A plan that could not move pages fails the WP-CLI command.
 *
 * @package AryanX\Axle\PageTemplateUsage
 */

namespace AryanX\Axle\PageTemplateUsage\Tests\Unit;

use AryanX\Axle\PageTemplateUsage\Cli\Command;
use AryanX\Axle\PageTemplateUsage\History;
use AryanX\Axle\PageTemplateUsage\Templates;
use AryanX\Axle\PageTemplateUsage\ThemeCheck;
use AryanX\Axle\PageTemplateUsage\UpdateCheck;
use Brain\Monkey\Functions;
use Mockery;

require_once dirname( __DIR__ ) . '/Stubs/cli.php';

final class Round8CliPlanErrorsTest extends TestCase {

	/** @var Command */
	private $command;

	protected function setUp(): void {
		parent::setUp();

		Functions\when( 'get_stylesheet' )->justReturn( 'child' );
		Functions\when( 'get_template' )->justReturn( 'child' );
		Functions\when( 'wp_get_theme' )->alias(
			static function () {
				$theme = Mockery::mock();
				$theme->shouldReceive( 'exists' )->andReturn( true );
				$theme->shouldReceive( 'get' )->andReturn( '2.0.0' );
				// The template the plan chose is not in the theme.
				$theme->shouldReceive( 'get_page_templates' )->andReturn( array() );
				return $theme;
			}
		);
		Functions\when( 'get_current_user_id' )->justReturn( 0 );
		Functions\when( 'wp_generate_uuid4' )->justReturn( 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa' );
		Functions\when( 'wp_clear_scheduled_hook' )->justReturn( 0 );

		$history   = new History();
		$templates = new Templates( $history );
		$theme     = new ThemeCheck( $templates, $history );

		$reflect       = new \ReflectionClass( Command::class );
		$this->command = $reflect->newInstanceWithoutConstructor();
		$parts         = array(
			'theme_check' => $theme,
			'updates'     => new UpdateCheck( $templates, $theme ),
		);
		foreach ( $parts as $name => $value ) {
			$property = $reflect->getProperty( $name );
			$property->setAccessible( true );
			$property->setValue( $this->command, $value );
		}
	}

	/**
	 * Runs a command and returns what it failed with, or an empty string.
	 */
	private function failure( string $method ): string {
		ob_start();
		try {
			$this->command->$method( array(), array() );
			return '';
		} catch ( \RuntimeException $error ) {
			return $error->getMessage();
		} finally {
			ob_end_clean();
		}
	}

	public function test_an_update_plan_that_cannot_move_pages_fails(): void {
		$this->options[ UpdateCheck::OPTION_PLANS ] = array(
			'child' => array(
				'from' => '1.0.0',
				'time' => time(),
				'user' => 1,
				'map'  => array( 'page' => array( 'templates/old.php' => 'templates/gone.php' ) ),
			),
		);

		$this->assertStringContainsString( '1 move(s) failed', $this->failure( 'apply_update_plan' ) );
	}

	public function test_a_switch_that_could_not_move_pages_fails(): void {
		$this->options[ ThemeCheck::OPTION_RESULT ] = array(
			'stylesheet' => 'child',
			'batch'      => 'b1',
			'moved'      => 0,
			'remaining'  => 0,
			'errors'     => 1,
		);

		$this->assertStringContainsString( '1 move(s) failed', $this->failure( 'apply_mapping' ) );
	}
}
