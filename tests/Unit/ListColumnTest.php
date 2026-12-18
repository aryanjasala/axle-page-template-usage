<?php
/**
 * Tests for the Template column on list screens: sorting and the Missing template view.
 *
 * @package AryanX\Axle\PageTemplateUsage
 */

namespace AryanX\Axle\PageTemplateUsage\Tests\Unit;

use AryanX\Axle\PageTemplateUsage\Admin\ListColumn;
use AryanX\Axle\PageTemplateUsage\Templates;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Mockery;

final class ListColumnTest extends TestCase {

	/** @var ListColumn */
	private $column;

	/** @var array<string, int> Items per stored template value. */
	private $counts = array();

	protected function setUp(): void {
		parent::setUp();

		global $wpdb;
		$wpdb = new FakeWpdb(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		$theme = Mockery::mock();
		$theme->shouldReceive( 'get_page_templates' )->andReturn( array( 'page-wide' => 'Wide' ) );
		Functions\when( 'wp_get_theme' )->justReturn( $theme );
		Functions\when( 'get_current_screen' )->justReturn( (object) array( 'post_type' => 'page' ) );
		Functions\when( 'get_current_user_id' )->justReturn( 1 );
		Functions\when( 'current_user_can' )->justReturn( true );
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
		Functions\when( 'number_format_i18n' )->alias(
			static function ( $number ) {
				return number_format( (float) $number );
			}
		);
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

		$this->column = new ListColumn( new Templates() );
	}

	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'], $_GET[ ListColumn::QUERY_VAR ] );
		parent::tearDown();
	}

	/**
	 * The main list query, asked to sort by the Template column.
	 *
	 * @param string $order ASC or DESC.
	 * @return \WP_Query&\Mockery\MockInterface
	 */
	private function sorted_query( string $order = 'ASC' ) {
		$query = Mockery::mock( \WP_Query::class );
		$query->shouldReceive( 'is_main_query' )->andReturn( true );
		$query->shouldReceive( 'get' )->andReturnUsing(
			static function ( $key ) use ( $order ) {
				return array(
					'orderby' => ListColumn::COLUMN,
					'order'   => $order,
				)[ $key ] ?? '';
			}
		);

		return $query;
	}

	public function test_sorting_by_template_reads_only_the_template_meta_and_puts_every_default_page_together(): void {
		$query = $this->sorted_query( 'DESC' );
		// The old recipe, EXISTS OR NOT EXISTS, joins every meta row of a page and sorts pages without a template by some other value.
		$query->shouldNotReceive( 'set' )->with( 'meta_query', Mockery::any() );
		$query->shouldReceive( 'set' )->zeroOrMoreTimes();

		$this->column->filter_query( $query );
		$clauses = $this->column->sort_clauses(
			array(
				'join'    => '',
				'where'   => ' AND 1=1',
				'groupby' => '',
				'orderby' => 'wp_posts.post_date DESC',
			),
			$query
		);

		$this->assertSame( '', $clauses['join'], 'No join, so a page is never listed twice.' );
		$this->assertMatchesRegularExpression( "/^COALESCE\\( NULLIF\\( \\( SELECT .+\\.meta_key = '_wp_page_template' .+ LIMIT 1 \\), '' \\), 'default' \\) DESC, /s", $clauses['orderby'] );
		$this->assertStringContainsString( 'wp_posts.ID', $clauses['orderby'], 'Pages on one template keep a fixed order, so paging is stable.' );
	}

	public function test_other_queries_are_not_sorted(): void {
		$query = Mockery::mock( \WP_Query::class );
		$query->shouldReceive( 'is_main_query' )->andReturn( false );
		$query->shouldReceive( 'get' )->andReturn( ListColumn::COLUMN );

		$clauses = array(
			'join'    => '',
			'orderby' => 'wp_posts.post_date DESC',
		);

		$this->assertSame( $clauses, $this->column->sort_clauses( $clauses, $query ) );
	}

	public function test_the_list_gets_a_missing_template_view_with_its_count(): void {
		$this->counts = array(
			'page-wide'             => 2,
			'templates/gone.php'    => 1200,
			'templates/retired.php' => 3,
		);

		$views = $this->column->add_missing_view(
			array(
				'all'     => '<a href="edit.php?post_type=page" class="current" aria-current="page">All <span class="count">(1,210)</span></a>',
				'publish' => '<a href="edit.php?post_status=publish&amp;post_type=page">Published <span class="count">(1,210)</span></a>',
			)
		);

		$this->assertSame( array( 'all', 'publish', 'aptu_missing' ), array_keys( $views ) );
		$this->assertStringContainsString( 'Missing template <span class="count">(1,203)</span>', $views['aptu_missing'] );
		$this->assertStringContainsString( ListColumn::QUERY_VAR . '=' . rawurlencode( Templates::MISSING ), $views['aptu_missing'] );
		$this->assertStringNotContainsString( 'current', $views['aptu_missing'] );
	}

	public function test_the_missing_view_is_current_while_the_list_shows_missing_templates(): void {
		$this->counts                    = array( 'templates/gone.php' => 1 );
		$_GET[ ListColumn::QUERY_VAR ] = Templates::MISSING;
		Functions\when( 'wp_unslash' )->returnArg();
		Functions\when( 'sanitize_text_field' )->returnArg();

		$views = $this->column->add_missing_view( array( 'all' => 'All' ) );

		$this->assertStringContainsString( 'class="current" aria-current="page"', $views['aptu_missing'] );
	}

	public function test_no_missing_view_when_nothing_is_missing_or_a_filter_says_so(): void {
		$this->counts = array( 'page-wide' => 2 );
		$this->assertSame( array( 'all' => 'All' ), $this->column->add_missing_view( array( 'all' => 'All' ) ) );

		$this->counts = array( 'templates/gone.php' => 1 );
		Filters\expectApplied( 'axle_page_template_usage_missing_view' )->once()->with( true, 'page', 1 )->andReturn( false );
		$this->assertSame( array( 'all' => 'All' ), $this->column->add_missing_view( array( 'all' => 'All' ) ) );
	}
}
