<?php
/**
 * The list of templates pages use, as a file a build can check a theme against.
 *
 * @package AryanX\Axle\PageTemplateUsage
 */

namespace AryanX\Axle\PageTemplateUsage;

defined( 'ABSPATH' ) || exit;

/**
 * A manifest says which template files live pages use, and how many, with no
 * titles or other content. A pipeline checks the theme folder of a branch
 * against it and fails when a template pages use is gone. This class needs no
 * WordPress function, so bin/check-template-usage.php can run it in a build
 * that has no WordPress.
 */
final class UsageManifest {

	/**
	 * Manifest format version.
	 */
	public const VERSION = 1;

	/**
	 * Builds a manifest from usage counts.
	 *
	 * @param array<string, array<string, int>> $counts Post type => ( stored template => items ).
	 * @param string[]                          $saved  Templates saved in the Site Editor, which stay when theme files go.
	 * @param string                            $theme  Folder name of the active theme.
	 * @return array{version: int, generated: string, theme: string, templates: array<int, array{post_type: string, template: string, count: int, saved: bool}>}
	 */
	public static function build( array $counts, array $saved = array(), string $theme = '' ): array {
		$rows = array();
		foreach ( $counts as $post_type => $templates ) {
			foreach ( $templates as $template => $count ) {
				$template = (string) $template;
				if ( '' === $template || 'default' === $template || (int) $count < 1 ) {
					continue;
				}

				$rows[] = array(
					'post_type' => (string) $post_type,
					'template'  => $template,
					'count'     => (int) $count,
					'saved'     => in_array( $template, $saved, true ),
				);
			}
		}

		usort(
			$rows,
			static function ( array $a, array $b ): int {
				return array( $a['post_type'], $a['template'] ) <=> array( $b['post_type'], $b['template'] );
			}
		);

		return array(
			'version'   => self::VERSION,
			'generated' => gmdate( 'Y-m-d\TH:i:s\Z' ),
			'theme'     => $theme,
			'templates' => $rows,
		);
	}

	/**
	 * Reads a manifest from JSON.
	 *
	 * @param string $json Contents of a file made by `export-usage`.
	 * @return array<int, array{post_type: string, template: string, count: int, saved: bool}> Entries.
	 * @throws \InvalidArgumentException When the text is not a manifest this version understands.
	 */
	public static function parse( string $json ): array {
		$data = json_decode( $json, true );
		if ( ! is_array( $data ) || ! isset( $data['templates'] ) || ! is_array( $data['templates'] ) ) {
			throw new \InvalidArgumentException( 'This is not a template usage manifest.' );
		}

		if ( isset( $data['version'] ) && (int) $data['version'] > self::VERSION ) {
			throw new \InvalidArgumentException( 'This manifest comes from a newer version of Axle Page Template Usage. Update the checker.' );
		}

		$entries = array();
		foreach ( $data['templates'] as $row ) {
			if ( ! is_array( $row ) || empty( $row['template'] ) || ! is_scalar( $row['template'] ) ) {
				continue;
			}

			$entries[] = array(
				'post_type' => isset( $row['post_type'] ) && is_scalar( $row['post_type'] ) ? (string) $row['post_type'] : 'page',
				'template'  => (string) $row['template'],
				'count'     => isset( $row['count'] ) ? (int) $row['count'] : 1,
				'saved'     => ! empty( $row['saved'] ),
			);
		}

		return $entries;
	}

	/**
	 * The templates pages use that a theme folder no longer offers.
	 *
	 * @param array<int, array{post_type: string, template: string, count: int, saved: bool}> $entries Manifest entries.
	 * @param array<string, array<string, string>>                                            $offered What TemplateFiles reads from the theme folder, merged.
	 * @param string[]                                                                        $ignore  Templates to leave out, for ones that are meant to go.
	 * @return array<int, array{post_type: string, template: string, count: int}>
	 */
	public static function missing( array $entries, array $offered, array $ignore = array() ): array {
		$missing = array();
		foreach ( $entries as $entry ) {
			if ( $entry['saved'] || $entry['count'] < 1 || in_array( $entry['template'], $ignore, true ) ) {
				continue;
			}

			if ( isset( TemplateFiles::for_type( $offered, $entry['post_type'] )[ $entry['template'] ] ) ) {
				continue;
			}

			$missing[] = array(
				'post_type' => $entry['post_type'],
				'template'  => $entry['template'],
				'count'     => $entry['count'],
			);
		}

		return $missing;
	}
}
