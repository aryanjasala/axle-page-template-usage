<?php
/**
 * Tests that revisions ask the theme for its templates once per post type.
 *
 * @package AryanX\Axle\PageTemplateUsage
 */

namespace AryanX\Axle\PageTemplateUsage\Tests\Unit;

use AryanX\Axle\PageTemplateUsage\History;
use AryanX\Axle\PageTemplateUsage\Revisions;
use AryanX\Axle\PageTemplateUsage\Templates;
use Brain\Monkey\Functions;
use Mockery;

final class RevisionsMemoTest extends TestCase {

	public function test_a_save_reads_the_theme_templates_once_per_post_type(): void {
		$theme = Mockery::mock();
		$theme->shouldReceive( 'get_page_templates' )->once()->andReturn( array( 'page-wide' => 'Wide' ) );
		Functions\when( 'wp_get_theme' )->justReturn( $theme );
		Functions\when( 'post_type_supports' )->justReturn( true );

		$revisions = new Revisions( new Templates( new History() ) );

		$this->assertTrue( $revisions->tracks( 'page' ) );
		$this->assertTrue( $revisions->tracks( 'page' ) );
		$this->assertTrue( $revisions->tracks( 'page' ) );
	}

	public function test_a_theme_switch_makes_it_ask_again(): void {
		$theme = Mockery::mock();
		$theme->shouldReceive( 'get_page_templates' )->twice()->andReturn( array( 'page-wide' => 'Wide' ) );
		Functions\when( 'wp_get_theme' )->justReturn( $theme );
		Functions\when( 'post_type_supports' )->justReturn( true );

		$revisions = new Revisions( new Templates( new History() ) );
		$revisions->tracks( 'page' );
		$revisions->forget_offers();
		$revisions->tracks( 'page' );
	}
}
