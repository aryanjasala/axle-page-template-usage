<?php
/**
 * Page revisions that remember the template.
 *
 * @package AryanX\Axle\PageTemplateUsage
 */

namespace AryanX\Axle\PageTemplateUsage;

defined( 'ABSPATH' ) || exit;

/**
 * Core keeps the template of a page out of its revisions, so restoring last
 * week's version of a page leaves it in the new layout. This adds the template
 * to the revisioned meta (without exposing it through the REST API), restores
 * it together with the content as one history entry with its own source, and
 * shows a "Template" row on the revisions compare screen.
 */
final class Revisions implements Service {

	/**
	 * Marks a revision that was saved while this plugin tracked the template, so a missing value means "default template".
	 */
	public const MARKER = '_axle_page_template_usage_tracked';

	/**
	 * Shared template data.
	 *
	 * @var Templates
	 */
	private Templates $templates;

	/**
	 * Whether the active theme offers templates, per post type, for this request.
	 *
	 * @var array<string, bool>
	 */
	private array $offers = array();

	/**
	 * Sets up the service.
	 *
	 * @param Templates $templates Shared template data.
	 */
	public function __construct( Templates $templates ) {
		$this->templates = $templates;
	}

	/**
	 * Hooks into revisions.
	 */
	public function register(): void {
		add_filter( 'wp_post_revision_meta_keys', array( $this, 'revisioned_keys' ), 10, 2 );
		add_filter( '_wp_post_revision_fields', array( $this, 'revision_fields' ), 10, 2 );
		add_filter( '_wp_post_revision_field_' . Templates::META_KEY, array( $this, 'display' ), 10, 3 );
		add_action( '_wp_put_post_revision', array( $this, 'mark' ), 20, 2 );
		add_action( 'wp_restore_post_revision', array( $this, 'before_restore' ), 5, 2 );
		add_action( 'wp_restore_post_revision', array( $this, 'after_restore' ), 15, 2 );
		add_action( 'switch_theme', array( $this, 'forget_offers' ) );
	}

	/**
	 * Drops what was learned about the theme's templates, because the theme just changed.
	 */
	public function forget_offers(): void {
		$this->offers = array();
	}

	/**
	 * Whether the revisions of a post type keep the template.
	 *
	 * @param string $post_type Post type name.
	 * @return bool
	 */
	public function tracks( string $post_type ): bool {
		if ( '' === $post_type || ! post_type_supports( $post_type, 'revisions' ) ) {
			return false;
		}

		/**
		 * Filters whether the revisions of a post type keep the template, and restore it.
		 *
		 * @param bool   $track     Default true for post types with revisions that offer templates in the active theme.
		 * @param string $post_type Post type name.
		 */
		return (bool) apply_filters( 'axle_page_template_usage_revision_template', $this->offers_templates( $post_type ), $post_type );
	}

	/**
	 * Whether the active theme offers templates for a post type.
	 *
	 * A save asks this several times, and for a block theme each answer reads the Site Editor templates, so it is kept for the request.
	 *
	 * @param string $post_type Post type name.
	 * @return bool
	 */
	private function offers_templates( string $post_type ): bool {
		if ( ! isset( $this->offers[ $post_type ] ) ) {
			$this->offers[ $post_type ] = array() !== $this->templates->get_templates( $post_type );
		}

		return $this->offers[ $post_type ];
	}

	/**
	 * Adds the template to the meta keys core copies into revisions.
	 *
	 * @param mixed  $keys      Meta keys.
	 * @param string $post_type Post type name.
	 * @return mixed
	 */
	public function revisioned_keys( $keys, $post_type = '' ) {
		if ( ! is_array( $keys ) || ! $this->tracks( (string) $post_type ) || in_array( Templates::META_KEY, $keys, true ) ) {
			return $keys;
		}

		$keys[] = Templates::META_KEY;

		return $keys;
	}

	/**
	 * Adds a "Template" row to the revisions compare screen.
	 *
	 * @param mixed $fields Revisioned post fields, label by field.
	 * @param mixed $post   The post, as an array or an object.
	 * @return mixed
	 */
	public function revision_fields( $fields, $post = null ) {
		$type = is_array( $post ) ? (string) ( $post['post_type'] ?? '' ) : ( $post instanceof \WP_Post ? (string) $post->post_type : '' );
		if ( ! is_array( $fields ) || ! $this->tracks( $type ) ) {
			return $fields;
		}

		$fields[ Templates::META_KEY ] = __( 'Template', 'axle-page-template-usage' );

		return $fields;
	}

	/**
	 * The template name shown in the compare screen.
	 *
	 * @param mixed    $value    Stored template.
	 * @param string   $field    Field name.
	 * @param \WP_Post $revision The revision or the current post.
	 * @return string
	 */
	public function display( $value, $field = '', $revision = null ): string {
		$value = is_scalar( $value ) ? (string) $value : '';
		$id    = $revision instanceof \WP_Post ? (int) $revision->ID : 0;
		$type  = $revision instanceof \WP_Post ? ( 'revision' === $revision->post_type ? (string) get_post_type( (int) $revision->post_parent ) : (string) $revision->post_type ) : '';

		if ( '' === $value && ( ! $revision instanceof \WP_Post || 'revision' !== $revision->post_type || metadata_exists( 'post', $id, self::MARKER ) ) ) {
			return $this->templates->get_name( $type, '' ) ?? '';
		}

		if ( '' === $value ) {
			// Saved before tracking: the template is unknown, so show the page's own and the compare screen adds no false row.
			$current = (string) get_post_meta( (int) $revision->post_parent, Templates::META_KEY, true );

			return $this->templates->get_name( $type, $current ) ?? $current;
		}

		return $this->templates->get_name( $type, $value ) ?? $value;
	}

	/**
	 * Marks a new revision as one that tracked the template.
	 *
	 * @param int $revision_id Revision ID.
	 * @param int $post_id     Parent post ID.
	 */
	public function mark( $revision_id, $post_id ): void {
		if ( $this->tracks( (string) get_post_type( (int) $post_id ) ) ) {
			update_metadata( 'post', (int) $revision_id, self::MARKER, 1 );
		}
	}

	/**
	 * Keeps core from restoring the template itself, which would write two history entries and wipe it for old revisions.
	 *
	 * @param int $post_id     Post ID.
	 * @param int $revision_id Revision ID.
	 */
	public function before_restore( $post_id, $revision_id ): void {
		unset( $revision_id );
		if ( $this->tracks( (string) get_post_type( (int) $post_id ) ) ) {
			add_filter( 'wp_post_revision_meta_keys', array( $this, 'without_template' ), PHP_INT_MAX );
		}
	}

	/**
	 * Takes the template out of the meta keys while core restores the rest.
	 *
	 * @param mixed $keys Meta keys.
	 * @return mixed
	 */
	public function without_template( $keys ) {
		return is_array( $keys ) ? array_values( array_diff( $keys, array( Templates::META_KEY ) ) ) : $keys;
	}

	/**
	 * Puts the revision's template back, as one history entry.
	 *
	 * A revision saved before this plugin tracked templates has no template to give back, and leaves the page's alone.
	 *
	 * @param int $post_id     Post ID.
	 * @param int $revision_id Revision ID.
	 */
	public function after_restore( $post_id, $revision_id ): void {
		remove_filter( 'wp_post_revision_meta_keys', array( $this, 'without_template' ), PHP_INT_MAX );

		$post_id     = (int) $post_id;
		$revision_id = (int) $revision_id;
		$post_type   = (string) get_post_type( $post_id );
		if ( ! $this->tracks( $post_type ) ) {
			return;
		}

		if ( metadata_exists( 'post', $revision_id, Templates::META_KEY ) ) {
			$target = (string) get_post_meta( $revision_id, Templates::META_KEY, true );
		} elseif ( metadata_exists( 'post', $revision_id, self::MARKER ) ) {
			$target = Templates::DEFAULT_TEMPLATE;
		} else {
			return;
		}

		$current = (string) get_post_meta( $post_id, Templates::META_KEY, true );

		/**
		 * Filters whether restoring a revision also restores its template.
		 *
		 * @param bool   $restore     Default true.
		 * @param int    $post_id     Page being restored.
		 * @param int    $revision_id Revision it is restored from.
		 * @param string $template    Template the revision had, or default.
		 */
		if ( ! apply_filters( 'axle_page_template_usage_restore_revision_template', true, $post_id, $revision_id, $target ) ) {
			return;
		}

		$same = $this->templates->is_default( $current ) ? $this->templates->is_default( $target ) : $current === $target;
		if ( $same ) {
			return;
		}

		$result = $this->templates->set_template( $post_id, $target, 'revision' );
		if ( is_wp_error( $result ) ) {
			/**
			 * Fires when a restored revision's template could not be put back, for example because the theme no longer has it.
			 *
			 * @param int       $post_id     Page.
			 * @param int       $revision_id Revision.
			 * @param string    $template    Template the revision had.
			 * @param \WP_Error $error       Why not.
			 */
			do_action( 'axle_page_template_usage_revision_template_skipped', $post_id, $revision_id, $target, $result );
			return;
		}

		/**
		 * Fires after a restored revision gave its template back to the page.
		 *
		 * @param int    $post_id     Page.
		 * @param int    $revision_id Revision.
		 * @param string $template    Template now on the page.
		 * @param string $previous    Template it had before the restore.
		 * @param string $batch       History batch ID.
		 */
		do_action( 'axle_page_template_usage_revision_template_restored', $post_id, $revision_id, $target, $current, $result['batch'] );
	}
}
