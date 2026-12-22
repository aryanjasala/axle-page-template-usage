<?php
/**
 * Tests that the template-move route only moves items off a template that is gone.
 *
 * @package AryanX\Axle\PageTemplateUsage
 */

namespace AryanX\Axle\PageTemplateUsage\Tests\Unit;

use AryanX\Axle\PageTemplateUsage\History;
use AryanX\Axle\PageTemplateUsage\TemplateDelete;
use AryanX\Axle\PageTemplateUsage\Templates;
use Brain\Monkey\Functions;
use Mockery;

final class TemplateMoveSourceTest extends TestCase {

	/** @var TemplateDelete */
	private $delete;

	protected function setUp(): void {
		parent::setUp();

		$theme = Mockery::mock();
		$theme->shouldReceive( 'get_page_templates' )->andReturn( array( 'page-wide' => 'Wide' ) );
		Functions\when( 'wp_get_theme' )->justReturn( $theme );
		Functions\when( 'get_post_type_object' )->alias(
			static function ( $name ) {
				return new \WP_Post_Type( $name );
			}
		);
		Functions\when( 'post_type_exists' )->justReturn( true );
		Functions\when( 'current_user_can' )->justReturn( true );

		$this->delete = new TemplateDelete( new Templates( new History() ), new History() );
	}

	/**
	 * Request stand-in with the given parameters.
	 *
	 * @param array<string, mixed> $params Parameters.
	 * @return object
	 */
	private function request( array $params ) {
		$request = Mockery::mock();
		$request->shouldReceive( 'get_param' )->andReturnUsing(
			static function ( $name ) use ( $params ) {
				return $params[ $name ] ?? null;
			}
		);

		return $request;
	}

	/**
	 * @dataProvider not_gone
	 *
	 * @param string $from Template value that is not a deleted template.
	 */
	public function test_the_default_template_and_the_missing_view_are_refused( string $from ): void {
		$result = $this->delete->rest_move( $this->request( array( 'post_type' => 'page', 'template' => $from, 'to' => 'page-wide' ) ) );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'axle_page_template_usage_template_not_gone', $result->get_error_code() );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public function not_gone(): array {
		return array(
			'default' => array( 'default' ),
			'empty'   => array( '' ),
			'missing' => array( Templates::MISSING ),
		);
	}
}
