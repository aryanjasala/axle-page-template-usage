<?php
/**
 * Tests for reading the templates of a theme package without unpacking it.
 *
 * @package AryanX\Axle\PageTemplateUsage
 */

namespace AryanX\Axle\PageTemplateUsage\Tests\Unit;

use AryanX\Axle\PageTemplateUsage\TemplateFiles;
use Brain\Monkey\Functions;

final class TemplateFilesTest extends TestCase {

	/**
	 * Folder of this test's files.
	 *
	 * @var string
	 */
	private $dir = '';

	protected function setUp(): void {
		parent::setUp();

		if ( ! class_exists( '\ZipArchive' ) ) {
			$this->markTestSkipped( 'Needs the zip extension.' );
		}

		$this->dir = sys_get_temp_dir() . '/aptu-test-' . bin2hex( random_bytes( 6 ) );
		mkdir( $this->dir );

		Functions\when( 'is_wp_error' )->alias(
			static function ( $thing ) {
				return $thing instanceof \WP_Error;
			}
		);
		Functions\when( 'sanitize_key' )->alias(
			static function ( $key ) {
				return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
			}
		);
	}

	protected function tearDown(): void {
		foreach ( (array) glob( $this->dir . '/*' ) as $file ) {
			unlink( $file );
		}
		if ( is_dir( $this->dir ) ) {
			rmdir( $this->dir );
		}
		parent::tearDown();
	}

	/**
	 * Writes a zip with the given files.
	 *
	 * @param array<string, string> $files Path in the zip => contents.
	 * @return string Path of the zip.
	 */
	private function package( array $files ): string {
		$path = $this->dir . '/package.zip';
		$zip  = new \ZipArchive();
		$zip->open( $path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE );
		foreach ( $files as $name => $contents ) {
			$zip->addFromString( $name, $contents );
		}
		$zip->close();

		return $path;
	}

	public function test_a_package_is_read_in_memory_and_none_of_its_code_runs(): void {
		$marker = $this->dir . '/ran';
		$zip    = $this->package(
			array(
				'demo/style.css'                => "/*\nTheme Name: Demo\n*/\n",
				'demo/functions.php'            => "<?php\nfile_put_contents( '{$marker}', 'ran' );\n",
				'demo/page-templates/wide.php'  => "<?php\n/*\n * Template Name: Wide\n * Template Post Type: page, post\n */\nfile_put_contents( '{$marker}', 'ran' );\n",
				'demo/page-templates/plain.php' => "<?php\n// No header, so not a template.\n",
				'demo/templates/landing.html'   => '<!-- wp:post-content /-->',
				'demo/templates/gone.html'      => '<!-- wp:post-content /-->',
				'demo/theme.json'               => json_encode(
					array(
						'version'         => 2,
						'customTemplates' => array(
							array(
								'name'      => 'landing',
								'title'     => 'Landing',
								'postTypes' => array( 'page' ),
							),
						),
					)
				),
			)
		);

		$found = TemplateFiles::from_package( $zip );

		$this->assertSame(
			array(
				'page' => array(
					'page-templates/wide.php' => 'Wide',
					'landing'                 => 'Landing',
				),
				'post' => array( 'page-templates/wide.php' => 'Wide' ),
				'*'    => array( 'gone' => 'gone' ),
			),
			$found
		);
		$this->assertFileDoesNotExist( $marker );
		// Only the package itself: nothing was unpacked next to it.
		$this->assertSame( array( $zip ), glob( $this->dir . '/*' ) );
	}

	public function test_paths_that_could_leave_the_theme_are_skipped(): void {
		$zip = $this->package(
			array(
				'demo/style.css'      => "/*\nTheme Name: Demo\n*/\n",
				'demo/../escape.php'  => "<?php\n/* Template Name: Escape */\n",
				'demo/a/b/deep.php'   => "<?php\n/* Template Name: Too deep */\n",
				'demo/landing.php'    => "<?php\n/* Template Name: Landing */\n",
				'other/elsewhere.php' => "<?php\n/* Template Name: Elsewhere */\n",
			)
		);

		$this->assertSame( array( 'page' => array( 'landing.php' => 'Landing' ) ), TemplateFiles::from_package( $zip ) );
	}

	public function test_a_zip_that_is_not_a_theme_is_refused(): void {
		$zip = $this->package( array( 'readme.txt' => 'Hello' ) );

		$result = TemplateFiles::from_package( $zip );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'axle_page_template_usage_update_not_theme', $result->get_error_code() );
	}
}
