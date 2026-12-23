<?php
/**
 * Says what deleting a template breaks, and offers the move.
 *
 * @package AryanX\Axle\PageTemplateUsage
 */

namespace AryanX\Axle\PageTemplateUsage;

use AryanX\Axle\PageTemplateUsage\Admin\ReportPage;
use const AryanX\Axle\PageTemplateUsage\PLUGIN_FILE;
use const AryanX\Axle\PageTemplateUsage\VERSION;

defined( 'ABSPATH' ) || exit;

/**
 * Deleting a template in the Site Editor leaves the pages that use it on the
 * default layout, with no word about it. This adds the count to the REST
 * response of the delete, shows it as a snackbar in the Site Editor with a button
 * that moves those pages (one history batch, with Undo), and answers the same
 * question over REST and in WP-CLI. Counts cover only the post types the person
 * can edit, and only the items they could see in the list screen.
 */
final class TemplateDelete implements Service {

	/**
	 * REST namespace.
	 */
	private const NAMESPACE = 'axle-page-template-usage/v1';

	/**
	 * Most items one move request changes. The caller asks again while `remaining` is above 0.
	 */
	private const MOVE_LIMIT = 500;

	/**
	 * Shared template data.
	 *
	 * @var Templates
	 */
	private Templates $templates;

	/**
	 * Template history.
	 *
	 * @var History
	 */
	private History $history;

	/**
	 * Impact worked out during this request, by template slug.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $impacts = array();

	/**
	 * Sets up the service.
	 *
	 * @param Templates $templates Shared template data.
	 * @param History   $history   Template history.
	 */
	public function __construct( Templates $templates, History $history ) {
		$this->templates = $templates;
		$this->history   = $history;
	}

	/**
	 * Hooks in the REST routes, the delete response and the Site Editor snackbar.
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_filter( 'rest_post_dispatch', array( $this, 'add_to_delete_response' ), 10, 3 );
		add_action( 'deleted_post', array( $this, 'on_deleted' ), 10, 2 );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue' ) );
	}

	/**
	 * What would break, or broke, for one template slug.
	 *
	 * A template the theme still offers (its file, or another saved copy) breaks
	 * nothing: pages keep using it. Counts leave out post types and items the
	 * current user may not see.
	 *
	 * @param string $slug   Template slug, as pages store it.
	 * @param bool   $scoped Count only the post types the current user can edit. Cron and WP-CLI have no user and see every post type.
	 * @return array<string, mixed> slug, total, items (post_type, label, count) and restore_url.
	 */
	public function impact( string $slug, bool $scoped = true ): array {
		$items  = array();
		$total  = 0;
		$scoped = $scoped && 0 !== get_current_user_id();
		if ( '' !== $slug && ! $this->templates->is_default( $slug ) ) {
			foreach ( $this->templates->get_post_types() as $object ) {
				$type = (string) $object->name;
				if ( ( $scoped && ! ReportPage::can_access( $type ) ) || isset( $this->templates->get_templates( $type )[ $slug ] ) ) {
					continue;
				}

				$count = (int) ( $this->templates->get_usage_counts( $type )[ $slug ] ?? 0 );
				if ( $count < 1 ) {
					continue;
				}

				$items[] = array(
					'post_type' => $type,
					'label'     => TemplateParts::count_text( $type, $count ),
					'count'     => $count,
				);
				$total  += $count;
			}
		}

		$impact = array(
			'slug'        => $slug,
			'total'       => $total,
			'items'       => $items,
			'restore_url' => self::restore_url(),
		);

		/**
		 * Filters what deleting a template breaks, as the Site Editor and REST show it.
		 *
		 * @param array<string, mixed> $impact slug, total, items (post_type, label, count) and restore_url.
		 * @param string               $slug   Template slug.
		 */
		$filtered = (array) apply_filters( 'axle_page_template_usage_template_delete_impact', $impact, $slug );

		return isset( $filtered['total'], $filtered['items'] ) ? $filtered + $impact : $impact;
	}

	/**
	 * Where a deleted template can be brought back, when Axle Trash is active.
	 *
	 * @return string URL, or an empty string.
	 */
	public static function restore_url(): string {
		$url = class_exists( '\AryanX\Axle\Trash\Admin\Page' ) && current_user_can( 'read' ) ? admin_url( 'tools.php?page=axle-trash' ) : '';

		/**
		 * Filters the link to where a deleted template can be restored.
		 *
		 * @param string $url Axle Trash when it is active, else empty.
		 */
		return (string) apply_filters( 'axle_page_template_usage_template_restore_url', $url );
	}

	/**
	 * Tells the rest of the site that a template is gone and pages were left on it.
	 *
	 * @param int           $post_id Deleted post ID.
	 * @param \WP_Post|null $post    The post, from WordPress 5.5.
	 */
	public function on_deleted( $post_id, $post = null ): void {
		unset( $post_id );
		if ( ! $post instanceof \WP_Post || 'wp_template' !== $post->post_type ) {
			return;
		}

		$impact = $this->impact_once( (string) $post->post_name );
		if ( $impact['total'] > 0 ) {
			/**
			 * Fires after a template is deleted that pages still use, which now fall back to the default layout.
			 *
			 * The counts only cover what the current user may see. WP-CLI and cron see everything.
			 *
			 * @param string               $slug   Template slug.
			 * @param array<string, mixed> $impact total and items (post_type, label, count).
			 */
			do_action( 'axle_page_template_usage_template_deleted', (string) $post->post_name, $impact );
		}
	}

	/**
	 * The impact of a slug, worked out once per request.
	 *
	 * @param string $slug Template slug.
	 * @return array<string, mixed>
	 */
	private function impact_once( string $slug ): array {
		if ( ! isset( $this->impacts[ $slug ] ) ) {
			$this->impacts[ $slug ] = $this->impact( $slug );
		}

		return $this->impacts[ $slug ];
	}

	/**
	 * Adds the impact to the response of a template delete.
	 *
	 * @param mixed            $response Response.
	 * @param \WP_REST_Server  $server   Server.
	 * @param \WP_REST_Request $request  Request.
	 * @return mixed
	 */
	public function add_to_delete_response( $response, $server, $request ) {
		unset( $server );
		if ( ! $response instanceof \WP_REST_Response || 'DELETE' !== $request->get_method() || ! current_user_can( ReportPage::capability() ) ) {
			return $response;
		}

		if ( ! preg_match( '#^/wp/v2/templates/[^/]+//([^/]+)$#', $request->get_route(), $match ) || $response->is_error() ) {
			return $response;
		}

		$data = $response->get_data();
		if ( ! is_array( $data ) || empty( $data['deleted'] ) ) {
			return $response;
		}

		$slug = isset( $data['previous']['slug'] ) ? (string) $data['previous']['slug'] : (string) $match[1];
		$response->set_data( $data + array( 'axle_page_template_usage' => $this->impact_once( $slug ) ) );

		return $response;
	}

	/**
	 * Registers the REST routes: what a template is used by, the move and its undo.
	 */
	public function register_routes(): void {
		$can_use = static function (): bool {
			return current_user_can( ReportPage::capability() );
		};

		register_rest_route(
			self::NAMESPACE,
			'/template-usage',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'rest_usage' ),
				'permission_callback' => $can_use,
				'args'                => array(
					'template' => array(
						'description'       => __( 'The template, as pages store it: a file or a slug.', 'axle-page-template-usage' ),
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/template-move',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'rest_move' ),
				'permission_callback' => $can_use,
				'args'                => array(
					'template'  => array(
						'description'       => __( 'The template the items are on now.', 'axle-page-template-usage' ),
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'post_type' => array(
						'description'       => __( 'The post type.', 'axle-page-template-usage' ),
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_key',
					),
					'to'        => array(
						'description'       => __( 'The template to move them to. Default: the default template.', 'axle-page-template-usage' ),
						'type'              => 'string',
						'default'           => Templates::DEFAULT_TEMPLATE,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'batch'     => array(
						'description'       => __( 'The batch of an earlier call, when the first one left items.', 'axle-page-template-usage' ),
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_key',
					),
					'after'     => array(
						'description'       => __( 'The next value of an earlier call, to carry on where it stopped.', 'axle-page-template-usage' ),
						'type'              => 'integer',
						'default'           => 0,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/template-undo',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'rest_undo' ),
				'permission_callback' => $can_use,
				'args'                => array(
					'batch' => array(
						'description'       => __( 'The batch to undo.', 'axle-page-template-usage' ),
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_key',
					),
				),
			)
		);
	}

	/**
	 * GET /template-usage: the items that use a template.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array<string, mixed>
	 */
	public function rest_usage( $request ): array {
		return $this->impact( (string) $request->get_param( 'template' ) );
	}

	/**
	 * POST /template-move: moves the items of a template that is gone, for post types the person can edit.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function rest_move( $request ) {
		$type = (string) $request->get_param( 'post_type' );
		if ( ! ReportPage::can_access( $type ) ) {
			return new \WP_Error( 'axle_page_template_usage_forbidden', __( 'You cannot change the templates of that post type.', 'axle-page-template-usage' ), array( 'status' => rest_authorization_required_code() ) );
		}

		$from = (string) $request->get_param( 'template' );
		// The default template and "any missing template" are not a deleted template: moving them would reassign pages that nothing broke.
		if ( $this->templates->is_default( $from ) || Templates::MISSING === $from ) {
			return new \WP_Error( 'axle_page_template_usage_template_not_gone', __( 'That is not a template that was deleted, so nothing is moved.', 'axle-page-template-usage' ), array( 'status' => 400 ) );
		}
		if ( isset( $this->templates->get_templates( $type )[ $from ] ) ) {
			return new \WP_Error( 'axle_page_template_usage_template_exists', __( 'The theme still has that template, so nothing is moved.', 'axle-page-template-usage' ), array( 'status' => 400 ) );
		}

		/**
		 * Filters the most items one move request from a deleted template changes.
		 *
		 * @param int $limit Default 500. The Site Editor asks again while items are left.
		 */
		$limit  = max( 1, (int) apply_filters( 'axle_page_template_usage_template_move_limit', self::MOVE_LIMIT ) );
		$result = $this->templates->reassign( $type, $from, (string) $request->get_param( 'to' ), $limit, true, 'bulk_move', (string) $request->get_param( 'batch' ), 0, (int) $request->get_param( 'after' ) );
		if ( is_wp_error( $result ) ) {
			$result->add_data( array( 'status' => 400 ) );
			return $result;
		}

		$result['label'] = TemplateParts::count_text( $type, (int) $result['moved'] );

		return $result;
	}

	/**
	 * POST /template-undo: undoes a move, for the post types the person can edit.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function rest_undo( $request ) {
		$result = $this->history->undo_batch( (string) $request->get_param( 'batch' ), 0, true, ReportPage::accessible_types() );
		if ( is_wp_error( $result ) ) {
			$result->add_data( array( 'status' => 404 ) );
		}

		return $result;
	}

	/**
	 * Loads the snackbar script in the Site Editor.
	 */
	public function enqueue(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'site-editor' !== $screen->base || ! current_user_can( ReportPage::capability() ) ) {
			return;
		}

		wp_enqueue_script(
			'axle-page-template-usage-template-delete',
			plugins_url( 'assets/template-delete.js', PLUGIN_FILE ),
			array( 'wp-api-fetch', 'wp-data', 'wp-notices', 'wp-i18n' ),
			VERSION,
			true
		);
		wp_set_script_translations( 'axle-page-template-usage-template-delete', 'axle-page-template-usage' );
	}
}
