<?php
/**
 * Template part usage in wp-admin: the card on the Templates tab, the list filter and the Site Editor panel.
 *
 * @package AryanX\Axle\PageTemplateUsage
 */

namespace AryanX\Axle\PageTemplateUsage\Admin;

use AryanX\Axle\PageTemplateUsage\Request;
use AryanX\Axle\PageTemplateUsage\Service;
use AryanX\Axle\PageTemplateUsage\TemplateParts;
use const AryanX\Axle\PageTemplateUsage\PLUGIN_FILE;
use const AryanX\Axle\PageTemplateUsage\VERSION;

defined( 'ABSPATH' ) || exit;

/**
 * "Which pages show this header": every part of a block theme with the pages
 * and posts that show it, the same answer in the Site Editor next to the part,
 * and the list of those pages one click away.
 */
final class PartsCard implements Service {

	private const TEMPLATES_SHOWN = 4;

	/**
	 * Template part usage.
	 *
	 * @var TemplateParts
	 */
	private TemplateParts $parts;

	/**
	 * Sets up the card.
	 *
	 * @param TemplateParts $parts Template part usage.
	 */
	public function __construct( TemplateParts $parts ) {
		$this->parts = $parts;
	}

	/**
	 * Hooks in the list filter and the Site Editor panel.
	 */
	public function register(): void {
		add_action( 'current_screen', array( $this, 'setup_list' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_editor' ) );
	}

	/**
	 * The part a list is narrowed to, from the URL.
	 *
	 * @return string Part key, or empty.
	 */
	public static function requested(): string {
		// Read-only list filter, like core's own list table filters.
		return Request::text( TemplateParts::QUERY_VAR );
	}

	/**
	 * Narrows a list screen to the items that show a part, when the URL asks for it.
	 *
	 * @param \WP_Screen $screen Current admin screen.
	 */
	public function setup_list( \WP_Screen $screen ): void {
		if ( 'edit' !== $screen->base || '' === self::requested() || ! TemplateParts::supported() || ! in_array( (string) $screen->post_type, $this->parts->post_types(), true ) ) {
			return;
		}

		add_filter( 'posts_where', array( $this, 'narrow' ), 10, 2 );
		add_filter( "views_{$screen->id}", array( $this, 'add_view' ) );
	}

	/**
	 * Adds the part's condition to the main list query.
	 *
	 * @param mixed $where WHERE clause.
	 * @param mixed $query Query being run.
	 * @return mixed
	 */
	public function narrow( $where, $query ) {
		$screen = get_current_screen();
		if ( ! is_string( $where ) || ! $query instanceof \WP_Query || ! $query->is_main_query() || ! $screen ) {
			return $where;
		}

		return $where . $this->parts->where( (string) $screen->post_type, self::requested() );
	}

	/**
	 * Shows the part filter as the current view, so the list says why it is shorter and All brings everything back.
	 *
	 * @param mixed $views Views above the list: key => link.
	 * @return mixed
	 */
	public function add_view( $views ) {
		$screen = get_current_screen();
		if ( ! is_array( $views ) || ! $screen ) {
			return $views;
		}

		$post_type = (string) $screen->post_type;
		$key       = self::requested();
		$counts    = $this->parts->template_counts( $post_type );
		$count     = 0;
		foreach ( $this->parts->templates_showing( $key ) as $template ) {
			$count += $counts[ $template ] ?? 0;
		}
		$title = $this->parts->get_parts()[ $key ]['title'] ?? $key;

		$views['aptu_part'] = sprintf(
			'<a href="%1$s" class="current" aria-current="page">%2$s</a>',
			esc_url( TemplateParts::list_url( $post_type, $key ) ),
			sprintf(
				/* translators: 1: template part name, such as Header, 2: number of items, in brackets. */
				esc_html__( 'Shows “%1$s” %2$s', 'axle-page-template-usage' ),
				esc_html( $title ),
				'<span class="count">(' . esc_html( number_format_i18n( $count ) ) . ')</span>'
			)
		);

		return $views;
	}

	/**
	 * Loads the "Where it shows" panel in the Site Editor.
	 */
	public function enqueue_editor(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'site-editor' !== $screen->base || ! TemplateParts::supported() || ! current_user_can( ReportPage::capability() ) ) {
			return;
		}

		wp_enqueue_script(
			'axle-page-template-usage-parts',
			plugins_url( 'assets/parts-panel.js', PLUGIN_FILE ),
			array( 'wp-plugins', 'wp-editor', 'wp-element', 'wp-components', 'wp-data', 'wp-api-fetch', 'wp-i18n', 'wp-url' ),
			VERSION,
			true
		);
		wp_set_script_translations( 'axle-page-template-usage-parts', 'axle-page-template-usage' );
	}

	/**
	 * Prints the card on the Templates tab: every part of the theme, where it shows, and the parts templates miss.
	 */
	public function render(): void {
		if ( ! TemplateParts::supported() ) {
			return;
		}

		$usage   = $this->parts->usage();
		$map     = $this->parts->get_template_map();
		$parts   = $this->parts->get_parts();
		$missing = array_filter(
			$usage,
			static function ( array $row ): bool {
				return ! $row['exists'] && $row['total'];
			}
		);
		?>
		<section class="axle-card aptu-parts" aria-labelledby="aptu-parts-title">
			<h2 class="axle-card__title" id="aptu-parts-title"><?php esc_html_e( 'Template parts', 'axle-page-template-usage' ); ?></h2>
			<p class="description">
				<?php esc_html_e( 'Before you edit a header, footer or other part in the Site Editor, see every page and post that shows it. Worked out from the theme\'s templates, the ones saved in the Site Editor and the patterns they use.', 'axle-page-template-usage' ); ?>
			</p>

			<?php if ( $usage ) : ?>
				<?php $lost = (int) array_sum( array_column( $missing, 'total' ) ); ?>
				<div class="axle-stats">
					<div class="axle-stat">
						<span class="axle-stat__value"><?php echo esc_html( number_format_i18n( count( $parts ) ) ); ?></span>
						<span class="axle-stat__label"><?php echo esc_html( _n( 'template part', 'template parts', count( $parts ), 'axle-page-template-usage' ) ); ?></span>
					</div>
					<div class="axle-stat aptu-parts-missing<?php echo esc_attr( $lost ? ' axle-stat--error' : '' ); ?>">
						<span class="axle-stat__value"><?php echo esc_html( number_format_i18n( $lost ) ); ?></span>
						<span class="axle-stat__label"><?php echo esc_html( _n( 'item shows nothing where a part should be', 'items show nothing where a part should be', $lost, 'axle-page-template-usage' ) ); ?></span>
					</div>
				</div>
			<?php endif; ?>

			<?php if ( ! $usage ) : ?>
				<div class="axle-empty">
					<p><?php esc_html_e( 'The active theme has no template parts.', 'axle-page-template-usage' ); ?></p>
				</div>
			<?php else : ?>
				<table class="wp-list-table widefat striped table-view-list aptu-parts-table">
					<thead>
						<tr>
							<th scope="col" class="column-primary"><?php esc_html_e( 'Template part', 'axle-page-template-usage' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Area', 'axle-page-template-usage' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Shown on', 'axle-page-template-usage' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Templates', 'axle-page-template-usage' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $usage as $key => $row ) : ?>
							<?php $this->render_row( (string) $key, $row, $map, $parts ); ?>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * Prints one part.
	 *
	 * @param string                                                       $key   Part key.
	 * @param array<string, mixed>                                         $row   Usage: title, area, exists, templates, items, total.
	 * @param array<string, array{title: string, parts: array}>            $map   Templates of the theme.
	 * @param array<string, array{id: string, slug: string, area: string}> $parts Parts of the theme.
	 */
	private function render_row( string $key, array $row, array $map, array $parts ): void {
		$areas = array();
		foreach ( function_exists( 'get_allowed_block_template_part_areas' ) ? get_allowed_block_template_part_areas() : array() as $area ) {
			$areas[ (string) $area['area'] ] = (string) $area['label'];
		}
		$names = array();
		foreach ( (array) $row['templates'] as $template ) {
			$names[] = $map[ $template ]['title'] ?? (string) $template;
		}
		$shown = array_slice( $names, 0, self::TEMPLATES_SHOWN );
		$more  = count( $names ) - count( $shown );
		?>
		<tr data-part="<?php echo esc_attr( $key ); ?>">
			<td class="column-primary">
				<strong><?php echo esc_html( (string) $row['title'] ); ?></strong>
				<?php if ( $row['title'] !== $key ) : ?>
					<code class="aptu-slug"><?php echo esc_html( $key ); ?></code>
				<?php endif; ?>
				<?php if ( ! $row['exists'] ) : ?>
					<span class="axle-badge axle-badge--error"><?php esc_html_e( 'Missing', 'axle-page-template-usage' ); ?></span>
				<?php endif; ?>
				<?php if ( isset( $parts[ $key ] ) && current_user_can( 'edit_theme_options' ) ) : ?>
					<?php
					$edit = add_query_arg(
						array(
							'postType' => 'wp_template_part',
							'postId'   => rawurlencode( $parts[ $key ]['id'] ),
							'canvas'   => 'edit',
						),
						admin_url( 'site-editor.php' )
					);
					/* translators: %s: template part name. */
					$label = sprintf( __( 'Edit "%s" in the Site Editor', 'axle-page-template-usage' ), (string) $row['title'] );
					?>
					<div class="row-actions">
						<span class="aptu_edit_part"><a href="<?php echo esc_url( $edit ); ?>" aria-label="<?php echo esc_attr( $label ); ?>"><?php esc_html_e( 'Edit in the Site Editor', 'axle-page-template-usage' ); ?></a></span>
					</div>
				<?php endif; ?>
				<?php AxleUi::toggle_row(); ?>
			</td>
			<td data-colname="<?php esc_attr_e( 'Area', 'axle-page-template-usage' ); ?>">
				<?php if ( $row['exists'] ) : ?>
					<?php echo esc_html( $areas[ (string) $row['area'] ] ?? ucfirst( (string) $row['area'] ) ); ?>
				<?php else : ?>
					<span class="axle-muted"><?php esc_html_e( 'Not known', 'axle-page-template-usage' ); ?></span>
				<?php endif; ?>
			</td>
			<td data-colname="<?php esc_attr_e( 'Shown on', 'axle-page-template-usage' ); ?>">
				<?php
				$links = array();
				foreach ( (array) $row['items'] as $post_type => $count ) {
					if ( ! $count ) {
						continue;
					}
					$links[] = sprintf(
						'<a href="%1$s">%2$s</a>',
						esc_url( TemplateParts::list_url( (string) $post_type, $key ) ),
						esc_html( TemplateParts::count_text( (string) $post_type, (int) $count ) )
					);
				}
				if ( $links ) {
					echo wp_kses( implode( ', ', $links ), array( 'a' => array( 'href' => true ) ) );
				} else {
					echo '<span class="axle-muted">' . esc_html__( 'No page or post', 'axle-page-template-usage' ) . '</span>';
					// Archives, search, the 404 page and the blog home are not pages or posts, so a part only they show still counts as in use.
					if ( $names ) {
						echo '<br><span class="description">' . esc_html__( 'Archive, search and 404 views may still show it.', 'axle-page-template-usage' ) . '</span>';
					}
				}
				if ( ! $row['exists'] && $links ) {
					echo '<br><span class="description">' . esc_html__( 'Nothing shows in its place.', 'axle-page-template-usage' ) . '</span>';
				}
				?>
			</td>
			<td data-colname="<?php esc_attr_e( 'Templates', 'axle-page-template-usage' ); ?>">
				<?php if ( $names ) : ?>
					<?php echo esc_html( implode( ', ', $shown ) ); ?>
					<?php if ( $more ) : ?>
						<?php
						/* translators: %s: number of other templates. */
						echo esc_html( sprintf( _n( 'and %s more', 'and %s more', $more, 'axle-page-template-usage' ), number_format_i18n( $more ) ) );
						?>
					<?php endif; ?>
				<?php else : ?>
					<span class="axle-muted"><?php esc_html_e( 'No template', 'axle-page-template-usage' ); ?></span>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}
}
