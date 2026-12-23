<?php
/**
 * Tests for checking an export file and mapping its templates before the import.
 *
 * @package AryanX\Axle\PageTemplateUsage
 */

namespace AryanX\Axle\PageTemplateUsage\Tests\Unit;

use AryanX\Axle\PageTemplateUsage\History;
use AryanX\Axle\PageTemplateUsage\ImportCheck;
use AryanX\Axle\PageTemplateUsage\Missing;
use AryanX\Axle\PageTemplateUsage\Templates;
use Brain\Monkey\Actions;
use Brain\Monkey\Functions;
use Mockery;

final class ImportCheckTest extends TestCase {

	/** @var ImportCheck */
	private $import;

	/**
	 * Files made by a test, removed afterwards.
	 *
	 * @var string[]
	 */
	private $files = array();

	protected function setUp(): void {
		parent::setUp();

		Functions\when( 'wp_get_theme' )->alias(
			static function () {
				$theme = Mockery::mock();
				$theme->shouldReceive( 'get_page_templates' )->andReturnUsing(
					static function ( $post, $type ) {
						return 'page' === $type ? array( 'page-wide' => 'Wide', 'templates/landing.php' => 'Landing' ) : array();
					}
				);
				return $theme;
			}
		);
		Functions\when( 'post_type_exists' )->alias(
			static function ( $type ) {
				return in_array( $type, array( 'page', 'post', 'book' ), true );
			}
		);
		Functions\when( 'sanitize_key' )->alias(
			static function ( $key ) {
				return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $key ) );
			}
		);
		Functions\when( 'get_current_user_id' )->justReturn( 0 );
		Functions\when( 'wp_generate_uuid4' )->justReturn( 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa' );

		$templates    = new Templates( new History() );
		$this->import = new ImportCheck( $templates, new History(), new Missing( $templates ) );
	}

	protected function tearDown(): void {
		foreach ( $this->files as $file ) {
			if ( is_file( $file ) ) {
				unlink( $file );
			}
		}
		parent::tearDown();
	}

	/**
	 * Writes an export file with the given items.
	 *
	 * @param array<int, array{0: string, 1: string, 2: string}> $items Post type, status, template.
	 * @return string Path.
	 */
	private function export( array $items ): string {
		$xml = '<?xml version="1.0" encoding="UTF-8" ?><rss version="2.0" xmlns:wp="http://wordpress.org/export/1.2/" xmlns:content="http://purl.org/rss/1.0/modules/content/"><channel><title>Old site</title>';
		foreach ( $items as $i => $item ) {
			$meta = '' === $item[2] ? '' : '<wp:postmeta><wp:meta_key><![CDATA[_wp_page_template]]></wp:meta_key><wp:meta_value><![CDATA[' . $item[2] . ']]></wp:meta_value></wp:postmeta>';
			$xml .= '<item><title>Item ' . $i . '</title><content:encoded><![CDATA[Hello]]></content:encoded><wp:post_id>' . ( $i + 1 ) . '</wp:post_id><wp:status><![CDATA[' . $item[1] . ']]></wp:status><wp:post_type><![CDATA[' . $item[0] . ']]></wp:post_type>' . $meta . '</item>';
		}
		$xml .= '</channel></rss>';

		$file          = tempnam( sys_get_temp_dir(), 'aptu-wxr' );
		$this->files[] = $file;
		file_put_contents( $file, $xml );

		return $file;
	}

	public function test_it_lists_the_templates_a_file_expects_and_whether_the_theme_has_them(): void {
		$result = $this->import->scan(
			$this->export(
				array(
					array( 'page', 'publish', 'page-wide' ),
					array( 'page', 'publish', 'templates/old.php' ),
					array( 'page', 'private', 'templates/old.php' ),
					array( 'page', 'publish', 'templates/landing.php' ),
					array( 'page', 'publish', 'default' ),
					array( 'page', 'publish', '' ),
				)
			)
		);

		$this->assertIsArray( $result );
		$this->assertSame( 6, $result['items'] );
		$this->assertSame( 0, $result['ignored'] );
		$by_template = array_column( $result['rows'], null, 'template' );
		$this->assertSame( 2, $by_template['templates/old.php']['count'] );
		$this->assertFalse( $by_template['templates/old.php']['exists'] );
		$this->assertSame( 'default', $by_template['templates/old.php']['suggest'] );
		$this->assertTrue( $by_template['page-wide']['exists'] );
		$this->assertTrue( $by_template['templates/landing.php']['exists'] );
		$this->assertCount( 3, $result['rows'], 'The default template needs no row.' );
	}

	public function test_it_suggests_the_same_file_in_another_folder(): void {
		$result = $this->import->scan( $this->export( array( array( 'page', 'publish', 'old-folder/landing.php' ) ) ) );

		$this->assertSame( 'templates/landing.php', $result['rows'][0]['suggest'] );
	}

	public function test_drafts_and_post_types_the_theme_does_not_template_are_left_alone(): void {
		$result = $this->import->scan(
			$this->export(
				array(
					array( 'page', 'draft', 'templates/old.php' ),
					array( 'page', 'auto-draft', 'templates/old.php' ),
					array( 'book', 'publish', 'templates/old.php' ),
					array( 'gone_type', 'publish', 'templates/old.php' ),
					array( 'page', 'publish', 'templates/old.php' ),
				)
			)
		);

		$this->assertSame( 5, $result['items'] );
		$this->assertSame( 4, $result['ignored'] );
		$this->assertCount( 1, $result['rows'] );
		$this->assertSame( 1, $result['rows'][0]['count'] );
	}

	public function test_a_file_that_is_not_an_export_is_refused(): void {
		$file          = tempnam( sys_get_temp_dir(), 'aptu-wxr' );
		$this->files[] = $file;
		file_put_contents( $file, 'not xml at all <<<' );

		$result = $this->import->scan( $file );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'axle_page_template_usage_import_invalid', $result->get_error_code() );
		$this->assertInstanceOf( \WP_Error::class, $this->import->scan( '/no/such/file.xml' ) );
	}

	/**
	 * Keeps a check with one missing template, as the screen does.
	 */
	private function keep_check(): void {
		$this->import->store_check(
			array(
				'items'   => 3,
				'ignored' => 0,
				'rows'    => array(
					array( 'post_type' => 'page', 'template' => 'templates/old.php', 'name' => 'templates/old.php', 'count' => 3, 'exists' => false, 'suggest' => 'default' ),
					array( 'post_type' => 'page', 'template' => 'page-wide', 'name' => 'Wide', 'count' => 1, 'exists' => true, 'suggest' => '' ),
					array( 'post_type' => 'book', 'template' => 'templates/old.php', 'name' => 'templates/old.php', 'count' => 1, 'exists' => false, 'suggest' => 'default' ),
				),
			)
		);
	}

	public function test_a_plan_only_covers_missing_templates_and_templates_the_theme_has(): void {
		$this->keep_check();

		$map = $this->import->save_map(
			array(
				'page' => array(
					'templates/old.php' => 'page-wide',
					'page-wide'         => 'default',
					'never/seen.php'    => 'page-wide',
				),
				'book' => array( 'templates/old.php' => 'default' ),
			),
			array( 'page' )
		);

		$this->assertSame( array( 'page' => array( 'templates/old.php' => 'page-wide' ) ), $map );

		$bad = $this->import->save_map( array( 'page' => array( 'templates/old.php' => 'templates/not-there.php' ) ), array( 'page' ) );
		$this->assertInstanceOf( \WP_Error::class, $bad );
		$this->assertSame( 'page-wide', $this->import->get_plan()['map']['page']['templates/old.php'], 'A refused plan keeps the earlier one.' );
	}

	public function test_a_plan_needs_a_check_first(): void {
		$this->assertInstanceOf( \WP_Error::class, $this->import->save_map( array() ) );
	}

	public function test_an_old_plan_is_dropped(): void {
		$this->keep_check();
		$this->options[ ImportCheck::OPTION ]['created'] = time() - 30 * DAY_IN_SECONDS;

		$this->assertNull( $this->import->get_plan() );
		$this->assertArrayNotHasKey( ImportCheck::OPTION, $this->options );
	}

	public function test_the_import_gets_the_planned_template_and_leaves_the_rest(): void {
		$this->keep_check();
		$this->import->save_map( array( 'page' => array( 'templates/old.php' => 'page-wide' ) ), array( 'page' ) );
		Actions\expectDone( 'axle_page_template_usage_import_mapped' )->once()->with( 12, 'templates/old.php', 'page-wide', 'page' );

		$this->import->start_import();
		$meta = array(
			array( 'key' => '_wp_page_template', 'value' => 'templates/old.php' ),
			array( 'key' => 'other', 'value' => 'templates/old.php' ),
		);

		$mapped = $this->import->map_post_meta( $meta, 12, array( 'post_type' => 'page', 'status' => 'publish' ) );
		$this->assertSame( 'page-wide', $mapped[0]['value'] );
		$this->assertSame( 'templates/old.php', $mapped[1]['value'], 'Only the template meta is changed.' );

		$draft = $this->import->map_post_meta( $meta, 13, array( 'post_type' => 'page', 'status' => 'draft' ) );
		$this->assertSame( 'templates/old.php', $draft[0]['value'], 'Drafts keep what the file says.' );

		$other = $this->import->map_post_meta( $meta, 14, array( 'post_type' => 'post', 'status' => 'publish' ) );
		$this->assertSame( 'templates/old.php', $other[0]['value'], 'A post type the plan does not name is left alone.' );

		Actions\expectDone( 'axle_page_template_usage_import_applied' )->once()->with( 1, Mockery::type( 'string' ) );
		$this->import->end_import();
		$this->assertNull( $this->import->get_plan(), 'The plan is used up by the import.' );
	}

	public function test_nothing_changes_without_a_saved_plan(): void {
		$meta = array( array( 'key' => '_wp_page_template', 'value' => 'templates/old.php' ) );

		$this->import->start_import();

		$this->assertSame( $meta, $this->import->map_post_meta( $meta, 12, array( 'post_type' => 'page', 'status' => 'publish' ) ) );
	}
}
