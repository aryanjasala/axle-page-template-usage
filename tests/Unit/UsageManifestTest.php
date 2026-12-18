<?php
/**
 * Tests for the template usage manifest and the check that reads it.
 *
 * @package AryanX\Axle\PageTemplateUsage
 */

namespace AryanX\Axle\PageTemplateUsage\Tests\Unit;

use AryanX\Axle\PageTemplateUsage\TemplateFiles;
use AryanX\Axle\PageTemplateUsage\UsageManifest;
use Brain\Monkey\Functions;

final class UsageManifestTest extends TestCase {

	/**
	 * Folder of this test's theme.
	 *
	 * @var string
	 */
	private $dir = '';

	protected function setUp(): void {
		parent::setUp();

		$this->dir = sys_get_temp_dir() . '/aptu-usage-' . bin2hex( random_bytes( 6 ) );
		mkdir( $this->dir . '/templates', 0777, true );
		file_put_contents( $this->dir . '/landing.php', "<?php\n/*\n * Template Name: Landing\n */\n" );
		file_put_contents( $this->dir . '/templates/aptu-block.html', '<!-- x -->' );
		file_put_contents( $this->dir . '/theme.json', '{"customTemplates":[{"name":"aptu-block","title":"Block","postTypes":["page"]}]}' );

		Functions\when( 'untrailingslashit' )->alias(
			static function ( $value ) {
				return rtrim( (string) $value, '/\\' );
			}
		);
		Functions\when( 'sanitize_key' )->alias(
			static function ( $key ) {
				return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
			}
		);
		Functions\when( 'get_file_data' )->alias(
			static function ( $file ) {
				preg_match( '/Template Name:(.*)/', (string) file_get_contents( $file ), $match );
				return array(
					'name'  => isset( $match[1] ) ? trim( $match[1] ) : '',
					'types' => '',
				);
			}
		);
		Functions\when( 'wp_json_file_decode' )->alias(
			static function ( $file ) {
				return json_decode( (string) file_get_contents( $file ), true );
			}
		);
		Functions\when( 'get_default_block_template_types' )->justReturn( array( 'page' => array(), 'index' => array() ) );
	}

	protected function tearDown(): void {
		foreach ( array( $this->dir . '/templates/aptu-block.html', $this->dir . '/landing.php', $this->dir . '/theme.json' ) as $file ) {
			if ( is_file( $file ) ) {
				unlink( $file );
			}
		}
		foreach ( array( $this->dir . '/templates', $this->dir ) as $folder ) {
			if ( is_dir( $folder ) ) {
				rmdir( $folder );
			}
		}
		parent::tearDown();
	}

	public function test_the_manifest_lists_used_templates_with_counts_and_nothing_else(): void {
		$manifest = UsageManifest::build(
			array(
				'page' => array(
					'default'     => 90,
					''            => 4,
					'landing.php' => 40,
					'saved-one'   => 2,
					'unused.php'  => 0,
				),
				'post' => array( 'wide.php' => 3 ),
			),
			array( 'saved-one' ),
			'my-theme'
		);

		$this->assertSame( 1, $manifest['version'] );
		$this->assertSame( 'my-theme', $manifest['theme'] );
		$this->assertSame(
			array(
				array(
					'post_type' => 'page',
					'template'  => 'landing.php',
					'count'     => 40,
					'saved'     => false,
				),
				array(
					'post_type' => 'page',
					'template'  => 'saved-one',
					'count'     => 2,
					'saved'     => true,
				),
				array(
					'post_type' => 'post',
					'template'  => 'wide.php',
					'count'     => 3,
					'saved'     => false,
				),
			),
			$manifest['templates']
		);
	}

	public function test_a_manifest_survives_a_round_trip(): void {
		$manifest = UsageManifest::build( array( 'page' => array( 'landing.php' => 5 ) ) );

		$this->assertSame( $manifest['templates'], UsageManifest::parse( (string) json_encode( $manifest ) ) );
	}

	public function test_text_that_is_not_a_manifest_is_refused(): void {
		$this->expectException( \InvalidArgumentException::class );

		UsageManifest::parse( '{"hello":"world"}' );
	}

	public function test_a_manifest_from_a_newer_version_is_refused(): void {
		$this->expectException( \InvalidArgumentException::class );

		UsageManifest::parse( '{"version":99,"templates":[]}' );
	}

	public function test_a_template_the_folder_lost_is_reported_and_the_ones_it_has_are_not(): void {
		$entries = UsageManifest::parse(
			(string) json_encode(
				array(
					'version'   => 1,
					'templates' => array(
						array(
							'post_type' => 'page',
							'template'  => 'landing.php',
							'count'     => 3,
						),
						array(
							'post_type' => 'page',
							'template'  => 'aptu-block',
							'count'     => 1,
						),
						array(
							'post_type' => 'page',
							'template'  => 'templates/old.php',
							'count'     => 40,
						),
						array(
							'post_type' => 'page',
							'template'  => 'kept-in-database',
							'count'     => 2,
							'saved'     => true,
						),
						array(
							'post_type' => 'page',
							'template'  => 'meant-to-go.php',
							'count'     => 1,
						),
					),
				)
			)
		);

		$missing = UsageManifest::missing( $entries, TemplateFiles::from_dir( $this->dir ), array( 'meant-to-go.php' ) );

		$this->assertSame(
			array(
				array(
					'post_type' => 'page',
					'template'  => 'templates/old.php',
					'count'     => 40,
				),
			),
			$missing
		);
	}

	public function test_the_standalone_script_exits_1_when_a_template_is_gone_and_0_when_not(): void {
		$manifest = $this->dir . '/usage.json';
		$script   = dirname( __DIR__, 2 ) . '/bin/check-template-usage.php';
		$entry    = static function ( string $template ): array {
			return array(
				'post_type' => 'page',
				'template'  => $template,
				'count'     => 2,
			);
		};

		file_put_contents( $manifest, (string) json_encode( array( 'version' => 1, 'templates' => array( $entry( 'landing.php' ), $entry( 'aptu-block' ) ) ) ) );
		exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $script ) . ' --manifest=' . escapeshellarg( $manifest ) . ' --theme=' . escapeshellarg( $this->dir ) . ' 2>&1', $out, $code );
		$this->assertSame( 0, $code, implode( "\n", $out ) );

		file_put_contents( $manifest, (string) json_encode( array( 'version' => 1, 'templates' => array( $entry( 'landing.php' ), $entry( 'gone.php' ) ) ) ) );
		exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $script ) . ' --manifest=' . escapeshellarg( $manifest ) . ' --theme=' . escapeshellarg( $this->dir ) . ' 2>&1', $out, $code );
		$this->assertSame( 1, $code );
		$this->assertStringContainsString( 'gone.php', implode( "\n", $out ) );

		exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $script ) . ' --manifest=' . escapeshellarg( $manifest ) . ' 2>&1', $out, $code );
		$this->assertSame( 2, $code );

		unlink( $manifest );
	}
}
