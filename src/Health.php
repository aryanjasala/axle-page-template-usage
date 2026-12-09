<?php
/**
 * Site Health test: pages on a template the theme no longer has.
 *
 * @package AryanX\Axle\PageTemplateUsage
 */

namespace AryanX\Axle\PageTemplateUsage;

use AryanX\Axle\PageTemplateUsage\Admin\ReportPage;
use AryanX\Axle\PageTemplateUsage\Admin\ThemeCheckTab;

defined( 'ABSPATH' ) || exit;

/**
 * Adds the test to Tools > Site Health. It only covers the post types the
 * person looking at it may edit.
 */
final class Health implements Service {

	public const TEST        = 'axle_page_template_usage_missing';
	public const TEST_UPDATE = 'axle_page_template_usage_update';
	public const TEST_PARTS  = 'axle_page_template_usage_parts';

	/**
	 * Finder of missing templates.
	 *
	 * @var Missing
	 */
	private Missing $missing;

	/**
	 * Check of waiting theme updates.
	 *
	 * @var UpdateCheck|null
	 */
	private ?UpdateCheck $updates;

	/**
	 * Template part usage.
	 *
	 * @var TemplateParts|null
	 */
	private ?TemplateParts $parts;

	/**
	 * Sets up the tests.
	 *
	 * @param Missing            $missing Finder of missing templates.
	 * @param UpdateCheck|null   $updates Check of waiting theme updates.
	 * @param TemplateParts|null $parts   Template part usage.
	 */
	public function __construct( Missing $missing, ?UpdateCheck $updates = null, ?TemplateParts $parts = null ) {
		$this->missing = $missing;
		$this->updates = $updates;
		$this->parts   = $parts;
	}

	/**
	 * Registers the test.
	 */
	public function register(): void {
		add_filter( 'site_status_tests', array( $this, 'add_test' ) );
	}

	/**
	 * Adds the direct test.
	 *
	 * @param mixed $tests Site Health tests.
	 * @return mixed
	 */
	public function add_test( $tests ) {
		if ( ! is_array( $tests ) ) {
			return $tests;
		}

		$tests['direct'][ self::TEST ] = array(
			'label' => __( 'Pages use templates the theme has', 'axle-page-template-usage' ),
			'test'  => array( $this, 'run' ),
		);

		if ( $this->updates ) {
			$tests['direct'][ self::TEST_UPDATE ] = array(
				'label' => __( 'A theme update keeps the templates pages use', 'axle-page-template-usage' ),
				'test'  => array( $this, 'run_update' ),
			);
		}

		if ( $this->parts && TemplateParts::supported() ) {
			$tests['direct'][ self::TEST_PARTS ] = array(
				'label' => __( 'Templates show only template parts the theme has', 'axle-page-template-usage' ),
				'test'  => array( $this, 'run_parts' ),
			);
		}

		return $tests;
	}

	/**
	 * Runs the test.
	 *
	 * @return array<string, mixed>
	 */
	public function run(): array {
		$rows  = $this->missing->get_missing( ReportPage::accessible_types() );
		$total = (int) array_sum( wp_list_pluck( $rows, 'count' ) );

		$result = array(
			'label'       => __( 'Every page uses a template the theme has', 'axle-page-template-usage' ),
			'status'      => 'good',
			'badge'       => array(
				'label' => __( 'Templates', 'axle-page-template-usage' ),
				'color' => 'blue',
			),
			'description' => '<p>' . esc_html__( 'No page, post or other item points at a template the active theme has lost.', 'axle-page-template-usage' ) . '</p>',
			'actions'     => '',
			'test'        => self::TEST,
		);

		if ( $total ) {
			$names = array_slice( wp_list_pluck( $rows, 'slug' ), 0, 5 );

			$result['status'] = 'recommended';
			$result['label']  = sprintf(
				/* translators: %s: number of items. */
				_n( '%s item uses a template the theme no longer has', '%s items use a template the theme no longer has', $total, 'axle-page-template-usage' ),
				number_format_i18n( $total )
			);
			$result['description'] = '<p>' . esc_html(
				sprintf(
					/* translators: %s: template names, separated by commas. */
					__( 'WordPress shows the default layout for these items. Missing: %s.', 'axle-page-template-usage' ),
					implode( ', ', $names )
				)
			) . '</p>';
			$result['actions'] = sprintf( '<p><a href="%s">%s</a></p>', esc_url( ReportPage::url( array( 'tab' => 'missing' ) ) ), esc_html__( 'Review the missing templates', 'axle-page-template-usage' ) );
		}

		/**
		 * Filters the Site Health result for missing templates.
		 *
		 * @param array<string, mixed>   $result Site Health result.
		 * @param array<int, array>      $rows   Missing templates the current user may see.
		 */
		return (array) apply_filters( 'axle_page_template_usage_health_result', $result, $rows );
	}

	/**
	 * Runs the test for templates that point at a template part the theme does not have.
	 *
	 * Such a part renders nothing, and visitors get no warning: a header or footer just goes.
	 * Counts cover the post types the person looking may edit.
	 *
	 * @return array<string, mixed>
	 */
	public function run_parts(): array {
		$result = array(
			'label'       => __( 'Templates show only template parts the theme has', 'axle-page-template-usage' ),
			'status'      => 'good',
			'badge'       => array(
				'label' => __( 'Templates', 'axle-page-template-usage' ),
				'color' => 'blue',
			),
			'description' => '<p>' . esc_html__( 'Every template part that the theme\'s templates show exists, so no page loses its header, footer or another part.', 'axle-page-template-usage' ) . '</p>',
			'actions'     => '',
			'test'        => self::TEST_PARTS,
		);

		$missing = array();
		$total   = 0;
		foreach ( $this->parts ? $this->parts->usage() : array() as $row ) {
			if ( ! $row['exists'] && $row['total'] ) {
				$missing[] = (string) $row['slug'];
				$total    += (int) $row['total'];
			}
		}

		if ( $total ) {
			$result['status'] = 'recommended';
			$result['label']  = sprintf(
				/* translators: %s: number of items. */
				_n( '%s item shows nothing where a template part should be', '%s items show nothing where a template part should be', $total, 'axle-page-template-usage' ),
				number_format_i18n( $total )
			);
			$result['description'] = '<p>' . esc_html(
				sprintf(
					/* translators: %s: template part names, separated by commas. */
					__( 'Their templates point at template parts the theme does not have, so that part of the page is empty and visitors see no warning. Missing: %s.', 'axle-page-template-usage' ),
					implode( ', ', array_slice( $missing, 0, 5 ) )
				)
			) . '</p>';
			$result['actions'] = sprintf( '<p><a href="%s">%s</a></p>', esc_url( ReportPage::url() . '#aptu-parts-title' ), esc_html__( 'See the template parts', 'axle-page-template-usage' ) );
		}

		/**
		 * Filters the Site Health result for template parts the theme does not have.
		 *
		 * @param array<string, mixed> $result  Site Health result.
		 * @param string[]             $missing Slugs of the missing parts that items show.
		 */
		return (array) apply_filters( 'axle_page_template_usage_parts_health_result', $result, $missing );
	}

	/**
	 * Runs the test for a waiting theme update that was checked and would take away templates in use.
	 *
	 * It only reports what the person looking at it may see: their post types and items.
	 *
	 * @return array<string, mixed>
	 */
	public function run_update(): array {
		$result = array(
			'label'       => __( 'No waiting theme update takes away a template in use', 'axle-page-template-usage' ),
			'status'      => 'good',
			'badge'       => array(
				'label' => __( 'Templates', 'axle-page-template-usage' ),
				'color' => 'blue',
			),
			'description' => '<p>' . esc_html__( 'No theme update that was checked would remove a template that pages use. Updates are checked from Appearance > Template Usage > Check a theme, before you install them.', 'axle-page-template-usage' ) . '</p>',
			'actions'     => '',
			'test'        => self::TEST_UPDATE,
		);

		$affected  = array();
		$unchecked = array();
		$total     = 0;
		if ( $this->updates && UpdateCheck::can_check() ) {
			foreach ( $this->updates->pending_updates() as $stylesheet => $update ) {
				$report = $this->updates->report( (string) $stylesheet );
				if ( $report && $report['total'] ) {
					$affected[] = $update['name'];
					$total     += $report['total'];
				}
			}
			$unchecked = array_column( $this->updates->unchecked(), 'name' );
		}

		if ( $affected ) {
			$result['status'] = 'recommended';
			$result['label']  = sprintf(
				/* translators: %s: number of items. */
				_n( 'A theme update would take the template away from %s item', 'A theme update would take the templates away from %s items', $total, 'axle-page-template-usage' ),
				number_format_i18n( $total )
			);
			$result['description'] = '<p>' . esc_html(
				sprintf(
					/* translators: %s: theme names, separated by commas. */
					__( 'The waiting update of %s removes templates that items use. They would show the default layout. Choose what they use instead before you update.', 'axle-page-template-usage' ),
					implode( ', ', $affected )
				)
			) . '</p>';
			$result['actions'] = sprintf( '<p><a href="%s">%s</a></p>', esc_url( ThemeCheckTab::url() ), esc_html__( 'Check the update', 'axle-page-template-usage' ) );
		} elseif ( $unchecked ) {
			$result['status']      = 'recommended';
			$result['label']       = _n( 'A theme update is waiting and was not checked', 'Theme updates are waiting and were not checked', count( $unchecked ), 'axle-page-template-usage' );
			$result['description'] = '<p>' . esc_html(
				sprintf(
					/* translators: %s: theme names, separated by commas. */
					__( 'Nobody checked the waiting update of %s. Pages use templates, and an update can take a template away, so they would show the default layout. Check it before you update.', 'axle-page-template-usage' ),
					implode( ', ', $unchecked )
				)
			) . '</p>';
			$result['actions'] = sprintf( '<p><a href="%s">%s</a></p>', esc_url( ThemeCheckTab::url() ), esc_html__( 'Check the update', 'axle-page-template-usage' ) );
		}

		/**
		 * Filters the Site Health result for a theme update that takes away templates.
		 *
		 * @param array<string, mixed> $result    Site Health result.
		 * @param string[]             $affected  Names of the themes whose update takes away templates in use.
		 * @param string[]             $unchecked Names of the themes with a waiting update nobody checked, while pages use templates.
		 */
		return (array) apply_filters( 'axle_page_template_usage_update_health_result', $result, $affected, $unchecked );
	}
}
