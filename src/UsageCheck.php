<?php
/**
 * Checks the templates pages use against theme folders, for deploy pipelines.
 *
 * @package AryanX\Axle\PageTemplateUsage
 */

namespace AryanX\Axle\PageTemplateUsage;

defined( 'ABSPATH' ) || exit;

/**
 * Makes the usage manifest from this site, and checks theme folders against
 * what pages use now. The same check runs without WordPress in
 * bin/check-template-usage.php, against a manifest from `export-usage`.
 */
final class UsageCheck {

	/**
	 * Shared template data.
	 *
	 * @var Templates
	 */
	private Templates $templates;

	/**
	 * Theme check.
	 *
	 * @var ThemeCheck
	 */
	private ThemeCheck $theme_check;

	/**
	 * Sets up the service.
	 *
	 * @param Templates  $templates   Shared template data.
	 * @param ThemeCheck $theme_check Theme check.
	 */
	public function __construct( Templates $templates, ThemeCheck $theme_check ) {
		$this->templates   = $templates;
		$this->theme_check = $theme_check;
	}

	/**
	 * The manifest of the templates pages use now.
	 *
	 * Counts cover every item, as it is made in WP-CLI, which has no user. It holds
	 * template names and counts only: no titles, no URLs, no authors.
	 *
	 * @param string[]|null $post_types Post types to cover, or null for every post type with templates.
	 * @return array<string, mixed> version, generated, theme and templates (post_type, template, count, saved).
	 */
	public function manifest( ?array $post_types = null ): array {
		$post_types = null === $post_types ? wp_list_pluck( $this->templates->get_post_types(), 'name' ) : $post_types;
		$counts     = array();
		foreach ( $post_types as $post_type ) {
			$counts[ (string) $post_type ] = $this->templates->get_usage_counts( (string) $post_type );
		}

		$theme    = wp_get_theme();
		$manifest = UsageManifest::build( $counts, array_map( 'strval', array_keys( $this->theme_check->saved_templates( $theme ) ) ), $theme->get_stylesheet() );

		/**
		 * Filters the manifest `export-usage` prints.
		 *
		 * Use it to drop templates a pipeline should not care about. Keep it to template
		 * names and counts: the manifest is meant to be saved as a build artifact.
		 *
		 * @param array<string, mixed> $manifest version, generated, theme and templates (post_type, template, count, saved).
		 */
		$filtered = (array) apply_filters( 'axle_page_template_usage_usage_manifest', $manifest );

		return isset( $filtered['templates'] ) && is_array( $filtered['templates'] ) ? $filtered : $manifest;
	}

	/**
	 * Templates pages use now that none of the given theme folders offers.
	 *
	 * @param string[]      $folders    Theme folders, such as a child theme and its parent.
	 * @param string[]|null $post_types Post types to cover, or null for every one.
	 * @param string[]      $ignore     Templates that are meant to go.
	 * @return array<int, array{post_type: string, template: string, count: int}>
	 */
	public function missing_in( array $folders, ?array $post_types = null, array $ignore = array() ): array {
		$sets = array();
		foreach ( $folders as $folder ) {
			$sets[] = TemplateFiles::from_dir( $folder );
		}

		$entries = UsageManifest::parse( (string) wp_json_encode( $this->manifest( $post_types ) ) );
		$missing = UsageManifest::missing( $entries, TemplateFiles::merge( $sets ), $ignore );

		/**
		 * Filters the templates a theme folder check found missing.
		 *
		 * @param array<int, array{post_type: string, template: string, count: int}> $missing Templates pages use that the folders lack.
		 * @param string[]                                                           $folders Theme folders that were checked.
		 */
		return (array) apply_filters( 'axle_page_template_usage_usage_check_missing', $missing, $folders );
	}
}
