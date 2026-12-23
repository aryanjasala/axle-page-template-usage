<?php
/**
 * `import-check --format=json` prints the list and nothing else.
 *
 * @package AryanX\Axle\PageTemplateUsage
 */

namespace AryanX\Axle\PageTemplateUsage\Tests\Unit;

use AryanX\Axle\PageTemplateUsage\Cli\Command;
use AryanX\Axle\PageTemplateUsage\History;
use AryanX\Axle\PageTemplateUsage\ImportCheck;
use AryanX\Axle\PageTemplateUsage\Missing;
use AryanX\Axle\PageTemplateUsage\Templates;
use Brain\Monkey\Functions;
use Mockery;

require_once dirname( __DIR__ ) . '/Stubs/cli.php';

final class Round8CliImportFormatTest extends TestCase {

	/** @var string */
	private $file;

	/** @var Command */
	private $command;

	protected function setUp(): void {
		parent::setUp();

		Functions\when( 'wp_get_theme' )->alias(
			static function () {
				$theme = Mockery::mock();
				$theme->shouldReceive( 'get_page_templates' )->andReturn( array( 'page-wide' => 'Wide' ) );
				return $theme;
			}
		);
		Functions\when( 'post_type_exists' )->justReturn( true );
		Functions\when( 'sanitize_key' )->returnArg();
		Functions\when( 'get_current_user_id' )->justReturn( 0 );

		$this->file = tempnam( sys_get_temp_dir(), 'aptu-wxr' );
		file_put_contents( $this->file, '<?xml version="1.0" encoding="UTF-8" ?><rss version="2.0" xmlns:wp="http://wordpress.org/export/1.2/"><channel><item><wp:status>publish</wp:status><wp:post_type>page</wp:post_type><wp:postmeta><wp:meta_key>_wp_page_template</wp:meta_key><wp:meta_value>templates/old.php</wp:meta_value></wp:postmeta></item></channel></rss>' );

		$templates = new Templates( new History() );
		$reflect   = new \ReflectionClass( Command::class );
		$property  = $reflect->getProperty( 'import' );
		$property->setAccessible( true );
		$this->command = $reflect->newInstanceWithoutConstructor();
		$property->setValue( $this->command, new ImportCheck( $templates, new History(), new Missing( $templates ) ) );
	}

	protected function tearDown(): void {
		unlink( $this->file );
		parent::tearDown();
	}

	private function output( array $assoc_args ): string {
		ob_start();
		try {
			$this->command->import_check( array( $this->file ), $assoc_args );
		} catch ( \RuntimeException $halt ) {
			$this->assertSame( 'halt 1', $halt->getMessage() );
		}

		return (string) ob_get_clean();
	}

	public function test_json_output_is_only_the_list(): void {
		$this->assertIsArray( json_decode( $this->output( array( 'format' => 'json' ) ), true ) );
		$this->assertIsArray( json_decode( $this->output( array( 'format' => 'json', 'save' => true, 'to-default' => true ) ), true ) );
	}

	public function test_the_table_keeps_its_summary(): void {
		$this->assertStringContainsString( '1 item(s) read', $this->output( array() ) );
	}
}
