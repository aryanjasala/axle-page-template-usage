<?php
/**
 * Check an export file before it is imported.
 *
 * @package AryanX\Axle\PageTemplateUsage
 */

namespace AryanX\Axle\PageTemplateUsage\Admin;

use AryanX\Axle\PageTemplateUsage\ImportCheck;
use AryanX\Axle\PageTemplateUsage\Request;
use AryanX\Axle\PageTemplateUsage\Service;
use AryanX\Axle\PageTemplateUsage\Templates;

defined( 'ABSPATH' ) || exit;

/**
 * A card on the Check a theme tab. Upload an export file, see which templates it
 * expects, choose what to use instead of each one this theme lacks, and save the
 * plan. The next import applies it. The file is read from where PHP put the
 * upload and never copied anywhere.
 */
final class ImportCard implements Service {

	public const ACTION_SCAN  = 'axle_page_template_usage_import_scan';
	public const ACTION_SAVE  = 'axle_page_template_usage_import_save';
	public const ACTION_CLEAR = 'axle_page_template_usage_import_clear';

	/**
	 * Template data.
	 *
	 * @var Templates
	 */
	private Templates $templates;

	/**
	 * The export file check.
	 *
	 * @var ImportCheck
	 */
	private ImportCheck $check;

	/**
	 * Sets up the card.
	 *
	 * @param Templates   $templates Template data.
	 * @param ImportCheck $check     The export file check.
	 */
	public function __construct( Templates $templates, ImportCheck $check ) {
		$this->templates = $templates;
		$this->check     = $check;
	}

	/**
	 * Hooks in the form handlers.
	 */
	public function register(): void {
		add_action( 'admin_post_' . self::ACTION_SCAN, array( $this, 'handle_scan' ) );
		add_action( 'admin_post_' . self::ACTION_SAVE, array( $this, 'handle_save' ) );
		add_action( 'admin_post_' . self::ACTION_CLEAR, array( $this, 'handle_clear' ) );
	}

	/**
	 * Where the card lives.
	 *
	 * @param string $code Result code for the notice.
	 * @return string
	 */
	private static function url( string $code = '' ): string {
		$args = array( 'tab' => 'theme' );
		if ( '' !== $code ) {
			$args['aptu_import'] = $code;
		}

		return ReportPage::url( $args ) . '#aptu-import-title';
	}

	/**
	 * Stops people who may not check an import.
	 */
	private function authorize(): void {
		if ( ! ImportCheck::can_use() ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to check an import.', 'axle-page-template-usage' ), 403 );
		}
	}

	/**
	 * Reads the uploaded file and keeps what it expects.
	 */
	public function handle_scan(): void {
		check_admin_referer( self::ACTION_SCAN );
		$this->authorize();

		// Nonce checked above. PHP made the temporary path for this upload, and the file is only read from there.
		$upload = isset( $_FILES['aptu_import_file'] ) && is_array( $_FILES['aptu_import_file'] ) ? $_FILES['aptu_import_file'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$error  = isset( $upload['error'] ) ? (int) $upload['error'] : UPLOAD_ERR_NO_FILE;
		$path   = isset( $upload['tmp_name'] ) && is_string( $upload['tmp_name'] ) ? $upload['tmp_name'] : '';
		if ( UPLOAD_ERR_OK !== $error || '' === $path || ! is_uploaded_file( $path ) ) {
			wp_safe_redirect( self::url( 'no_file' ) );
			exit;
		}

		$result = $this->check->scan( $path );
		if ( is_wp_error( $result ) ) {
			wp_safe_redirect( self::url( 'axle_page_template_usage_import_invalid' === $result->get_error_code() ? 'invalid' : 'unreadable' ) );
			exit;
		}

		$this->check->store_check( $result );
		wp_safe_redirect( self::url( 'scanned' ) );
		exit;
	}

	/**
	 * Saves the choices from the form.
	 */
	public function handle_save(): void {
		check_admin_referer( self::ACTION_SAVE );
		$this->authorize();

		$raw = isset( $_POST['map'] ) && is_array( $_POST['map'] ) ? map_deep( wp_unslash( $_POST['map'] ), 'sanitize_text_field' ) : array();
		// A plan only covers the post types this user can edit.
		$types  = ReportPage::accessible_types();
		$result = $this->check->save_map( array_intersect_key( (array) $raw, array_flip( $types ) ), $types );
		if ( is_wp_error( $result ) ) {
			wp_safe_redirect( self::url( 'axle_page_template_usage_import_no_check' === $result->get_error_code() ? 'no_check' : 'mapping' ) );
			exit;
		}

		wp_safe_redirect( self::url( 'saved' ) );
		exit;
	}

	/**
	 * Removes the check and the plan.
	 */
	public function handle_clear(): void {
		check_admin_referer( self::ACTION_CLEAR );
		$this->authorize();

		$this->check->clear_plan();
		wp_safe_redirect( self::url( 'cleared' ) );
		exit;
	}

	/**
	 * Prints the result of the last button.
	 */
	private function render_notice(): void {
		// Display-only code set by our own redirect. Only known codes, so a crafted link cannot put its own text in a notice.
		$messages = array(
			'scanned'    => array( 'success', __( 'The file was checked. Choose what to use for each template the theme lacks, then save the plan.', 'axle-page-template-usage' ) ),
			'saved'      => array( 'success', __( 'The plan is saved. The next import uses it. Nothing has been imported yet.', 'axle-page-template-usage' ) ),
			'cleared'    => array( 'success', __( 'The plan was removed.', 'axle-page-template-usage' ) ),
			'no_file'    => array( 'error', __( 'No file was uploaded. Choose the export file and try again.', 'axle-page-template-usage' ) ),
			'invalid'    => array( 'error', __( 'That does not look like a WordPress export file.', 'axle-page-template-usage' ) ),
			'unreadable' => array( 'error', __( 'The file could not be read.', 'axle-page-template-usage' ) ),
			'mapping'    => array( 'error', __( 'The plan was not saved: the theme does not have one of the templates you chose.', 'axle-page-template-usage' ) ),
			'no_check'   => array( 'error', __( 'Check an export file first.', 'axle-page-template-usage' ) ),
		);
		$code     = Request::has( 'aptu_import' ) ? Request::key( 'aptu_import' ) : '';
		if ( ! isset( $messages[ $code ] ) ) {
			return;
		}

		printf( '<div class="notice notice-%1$s inline is-dismissible aptu-live" role="status"><p>%2$s</p></div>', esc_attr( $messages[ $code ][0] ), esc_html( $messages[ $code ][1] ) );
	}

	/**
	 * Prints the card.
	 */
	public function render(): void {
		if ( ! ImportCheck::can_use() ) {
			return;
		}

		$plan  = $this->check->get_plan();
		$types = ReportPage::accessible_types();
		$rows  = array();
		foreach ( $plan ? $plan['rows'] : array() as $row ) {
			if ( in_array( $row['post_type'], $types, true ) ) {
				$rows[] = $row;
			}
		}
		?>
		<section class="axle-card aptu-import" aria-labelledby="aptu-import-title">
			<h2 class="axle-card__title" id="aptu-import-title"><?php esc_html_e( 'Check an export file before you import it', 'axle-page-template-usage' ); ?></h2>
			<?php $this->render_notice(); ?>
			<p>
				<?php esc_html_e( 'A file from another site names the template each page used there. If this theme lacks one, the imported pages quietly show the default layout. Check the file here, choose a template for each one the theme lacks, and the import stores your choice instead. The file is read and not kept.', 'axle-page-template-usage' ); ?>
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" class="aptu-import-upload">
				<?php wp_nonce_field( self::ACTION_SCAN ); ?>
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_SCAN ); ?>">
				<label for="aptu-import-file"><?php esc_html_e( 'Export file (.xml)', 'axle-page-template-usage' ); ?></label>
				<input type="file" id="aptu-import-file" name="aptu_import_file" accept=".xml,text/xml,application/xml" required>
				<button type="submit" class="button"><?php esc_html_e( 'Check the file', 'axle-page-template-usage' ); ?></button>
			</form>

			<?php if ( $plan ) : ?>
				<?php $this->render_plan( $plan, $rows ); ?>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * Prints what the last checked file expects, with the choices.
	 *
	 * @param array<string, mixed>             $plan The saved check and plan.
	 * @param array<int, array<string, mixed>> $rows The rows of the post types the person may change.
	 */
	private function render_plan( array $plan, array $rows ): void {
		$missing = 0;
		foreach ( $rows as $row ) {
			if ( empty( $row['exists'] ) ) {
				++$missing;
			}
		}
		?>
		<h3><?php esc_html_e( 'What the last file expects', 'axle-page-template-usage' ); ?></h3>
		<p>
			<?php
			echo esc_html(
				sprintf(
					/* translators: 1: number of items in the file, 2: number of items left alone. */
					_n( '%1$s item was read. %2$s was left alone: a draft, or a type this theme has no templates for.', '%1$s items were read. %2$s were left alone: drafts, or a type this theme has no templates for.', (int) $plan['items'], 'axle-page-template-usage' ),
					number_format_i18n( (int) $plan['items'] ),
					number_format_i18n( (int) $plan['ignored'] )
				)
			);
			?>
		</p>
		<?php if ( ! $rows ) : ?>
			<div class="axle-empty">
				<p><?php esc_html_e( 'The file names no template other than the default one, so there is nothing to map.', 'axle-page-template-usage' ); ?></p>
			</div>
		<?php else : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="aptu-mapping-form">
				<?php wp_nonce_field( self::ACTION_SAVE ); ?>
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_SAVE ); ?>">
				<div class="axle-scroll" tabindex="0" role="region" aria-label="<?php esc_attr_e( 'Templates the file expects', 'axle-page-template-usage' ); ?>">
					<table class="widefat striped aptu-table">
						<thead>
							<tr>
								<th scope="col"><?php esc_html_e( 'Template in the file', 'axle-page-template-usage' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Type', 'axle-page-template-usage' ); ?></th>
								<th scope="col" class="num"><?php esc_html_e( 'Items', 'axle-page-template-usage' ); ?></th>
								<th scope="col"><?php esc_html_e( 'This theme', 'axle-page-template-usage' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Use instead', 'axle-page-template-usage' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $rows as $row ) : ?>
								<?php $this->render_row( $row, $plan['map'] ); ?>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
				<?php if ( $missing ) : ?>
					<p class="aptu-mapping-actions">
						<button type="submit" class="button button-primary"><?php esc_html_e( 'Save the plan', 'axle-page-template-usage' ); ?></button>
						<span class="description"><?php esc_html_e( 'Saving imports nothing. Run the importer in Tools, Import afterwards, or wp import. The result shows in History as one batch you can undo.', 'axle-page-template-usage' ); ?></span>
					</p>
				<?php endif; ?>
			</form>
		<?php endif; ?>

		<?php if ( $plan['map'] ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="aptu-inline-form">
				<?php wp_nonce_field( self::ACTION_CLEAR ); ?>
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_CLEAR ); ?>">
				<p>
					<?php esc_html_e( 'A plan is waiting for the next import.', 'axle-page-template-usage' ); ?>
					<button type="submit" class="button-link"><?php esc_html_e( 'Remove the plan', 'axle-page-template-usage' ); ?></button>
				</p>
			</form>
		<?php endif; ?>
		<?php
	}

	/**
	 * Prints one template the file expects.
	 *
	 * @param array<string, mixed>                 $row  post_type, template, name, count, exists, suggest.
	 * @param array<string, array<string, string>> $map  The saved choices.
	 */
	private function render_row( array $row, array $map ): void {
		$type     = (string) $row['post_type'];
		$object   = get_post_type_object( $type );
		$field_id = 'aptu-import-' . md5( $type . $row['template'] );
		$exists   = ! empty( $row['exists'] );
		$targets  = array(
			''                          => __( 'Keep what the file says', 'axle-page-template-usage' ),
			Templates::DEFAULT_TEMPLATE => __( 'Default', 'axle-page-template-usage' ),
		) + $this->templates->get_templates( $type );
		$selected = $map[ $type ][ $row['template'] ] ?? ( (string) $row['suggest'] );
		?>
		<tr class="aptu-map-row" data-template="<?php echo esc_attr( (string) $row['template'] ); ?>">
			<td>
				<strong><?php echo esc_html( (string) $row['name'] ); ?></strong>
				<?php if ( $row['name'] !== $row['template'] ) : ?>
					<code class="aptu-slug"><?php echo esc_html( (string) $row['template'] ); ?></code>
				<?php endif; ?>
			</td>
			<td><?php echo esc_html( $object ? $object->labels->name : $type ); ?></td>
			<td class="num"><?php echo esc_html( number_format_i18n( (int) $row['count'] ) ); ?></td>
			<td>
				<?php if ( $exists ) : ?>
					<span class="axle-badge axle-badge--good"><?php esc_html_e( 'Has it', 'axle-page-template-usage' ); ?></span>
				<?php else : ?>
					<span class="axle-badge axle-badge--error"><?php esc_html_e( 'Missing', 'axle-page-template-usage' ); ?></span>
				<?php endif; ?>
			</td>
			<td>
				<?php if ( $exists ) : ?>
					<span class="axle-muted"><?php esc_html_e( 'Nothing to change', 'axle-page-template-usage' ); ?></span>
				<?php else : ?>
					<label class="screen-reader-text" for="<?php echo esc_attr( $field_id ); ?>">
						<?php
						/* translators: %s: template name or file. */
						echo esc_html( sprintf( __( 'Template to use instead of %s', 'axle-page-template-usage' ), (string) $row['name'] ) );
						?>
					</label>
					<select name="map[<?php echo esc_attr( $type ); ?>][<?php echo esc_attr( (string) $row['template'] ); ?>]" id="<?php echo esc_attr( $field_id ); ?>">
						<?php foreach ( $targets as $value => $label ) : ?>
							<option value="<?php echo esc_attr( (string) $value ); ?>" <?php selected( $selected, (string) $value ); ?>><?php echo esc_html( (string) $label ); ?></option>
						<?php endforeach; ?>
					</select>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}
}
