<?php
/**
 * Reads which page templates a theme folder or a theme package offers, without running any of its code.
 *
 * @package AryanX\Axle\PageTemplateUsage
 */

namespace AryanX\Axle\PageTemplateUsage;

defined( 'ABSPATH' ) || exit;

/**
 * Looks only at file names and at the comment header of PHP files
 * (`get_file_data()` reads the first 8 KB as text), `theme.json` as JSON and
 * the names of block template files. Nothing from a theme is included,
 * required or executed, so a package nobody has installed yet is safe to read.
 */
final class TemplateFiles {

	/**
	 * Post type key for templates every public post type may use.
	 */
	public const ANY = '*';

	/**
	 * Largest theme.json that is read, in bytes.
	 */
	private const MAX_JSON = 1048576;

	/**
	 * The headers of a classic template, as get_file_data() takes them.
	 */
	private const HEADERS = array(
		'name'  => 'Template Name',
		'types' => 'Template Post Type',
	);

	/**
	 * Templates a theme folder offers.
	 *
	 * Classic templates are PHP files in the theme folder or one folder down with a
	 * `Template Name` header, for the post types in `Template Post Type` (page by
	 * default). Block templates are `templates/*.html` (or the older
	 * `block-templates/*.html`) that are not one of core's default templates: for the
	 * post types `theme.json` names in customTemplates, or for every post type.
	 *
	 * @param string $dir Theme folder.
	 * @return array<string, array<string, string>> Post type (or ANY) => ( template file or slug => name ).
	 */
	public static function from_dir( string $dir ): array {
		$dir = untrailingslashit( $dir );
		if ( '' === $dir || ! is_dir( $dir ) ) {
			return array();
		}

		$classic = array();
		$files   = array_merge( (array) glob( $dir . '/*.php' ), (array) glob( $dir . '/*/*.php' ) );
		foreach ( array_slice( $files, 0, 3000 ) as $file ) {
			$classic[ ltrim( substr( $file, strlen( $dir ) ), '/' ) ] = get_file_data( $file, self::HEADERS );
		}

		$blocks = array();
		foreach ( array( 'templates', 'block-templates' ) as $folder ) {
			foreach ( (array) glob( $dir . '/' . $folder . '/*.html' ) as $file ) {
				$blocks[] = basename( $file, '.html' );
			}
		}

		$json = $dir . '/theme.json';
		$data = is_readable( $json ) && filesize( $json ) <= self::MAX_JSON ? wp_json_file_decode( $json, array( 'associative' => true ) ) : null;

		return self::collect( $classic, $blocks, self::custom_templates( $data ) );
	}

	/**
	 * Turns what was read from a theme into templates per post type.
	 *
	 * @param array<string, array<string, string>>                     $classic PHP file path => its Template Name and Template Post Type headers.
	 * @param string[]                                                 $blocks  Slugs of the block template files.
	 * @param array<string, array{title: string, postTypes: string[]}> $custom  Custom templates `theme.json` declares.
	 * @return array<string, array<string, string>> Post type (or ANY) => ( template file or slug => name ).
	 */
	private static function collect( array $classic, array $blocks, array $custom ): array {
		$found = array();
		foreach ( $classic as $slug => $headers ) {
			$name = trim( (string) $headers['name'] );
			if ( '' === $name ) {
				continue;
			}

			$types = '' === trim( (string) $headers['types'] ) ? array( 'page' ) : array_filter( array_map( 'sanitize_key', explode( ',', (string) $headers['types'] ) ) );
			foreach ( $types as $type ) {
				$found[ $type ][ (string) $slug ] = $name;
			}
		}

		$defaults = function_exists( 'get_default_block_template_types' ) ? array_keys( get_default_block_template_types() ) : array();
		foreach ( $blocks as $slug ) {
			if ( in_array( $slug, $defaults, true ) ) {
				continue;
			}

			$title = isset( $custom[ $slug ]['title'] ) ? $custom[ $slug ]['title'] : $slug;
			$types = isset( $custom[ $slug ] ) ? $custom[ $slug ]['postTypes'] : array( self::ANY );
			foreach ( $types as $type ) {
				$found[ $type ][ $slug ] = $title;
			}
		}

		return $found;
	}

	/**
	 * The two headers a classic template has, read from the start of a PHP file the way get_file_data() reads them.
	 *
	 * @param string $text The first 8 KB of the file.
	 * @return array{name: string, types: string}
	 */
	private static function headers( string $text ): array {
		$text    = str_replace( "\r", "\n", $text );
		$headers = array();
		foreach ( self::HEADERS as $field => $label ) {
			$headers[ $field ] = preg_match( '/^(?:[ \t]*<\?php)?[ \t\/*#@]*' . preg_quote( $label, '/' ) . ':(.*)$/mi', $text, $match ) && $match[1]
				? trim( (string) preg_replace( '/\s*(?:\*\/|\?>).*/', '', $match[1] ) )
				: '';
		}

		return $headers;
	}

	/**
	 * Custom templates `theme.json` declares.
	 *
	 * @param mixed $data `theme.json`, decoded.
	 * @return array<string, array{title: string, postTypes: string[]}> Slug => details.
	 */
	private static function custom_templates( $data ): array {
		$custom = array();
		foreach ( (array) ( is_array( $data ) ? ( $data['customTemplates'] ?? array() ) : array() ) as $item ) {
			if ( ! is_array( $item ) || empty( $item['name'] ) ) {
				continue;
			}

			$name            = (string) $item['name'];
			$custom[ $name ] = array(
				'title'     => isset( $item['title'] ) ? (string) $item['title'] : $name,
				'postTypes' => isset( $item['postTypes'] ) ? array_values( array_map( 'sanitize_key', (array) $item['postTypes'] ) ) : array( 'page' ),
			);
		}

		return $custom;
	}

	/**
	 * Templates that one theme offers for a post type, with the ones for every post type added.
	 *
	 * @param array<string, array<string, string>> $found    What from_dir() returned, merged.
	 * @param string                               $post_type Post type name.
	 * @return array<string, string> Template file or slug => name.
	 */
	public static function for_type( array $found, string $post_type ): array {
		return array_merge( $found[ self::ANY ] ?? array(), $found[ $post_type ] ?? array() );
	}

	/**
	 * Merges what several theme folders offer, such as a child theme and its parent.
	 *
	 * @param array<int, array<string, array<string, string>>> $sets Results of from_dir().
	 * @return array<string, array<string, string>>
	 */
	public static function merge( array $sets ): array {
		$merged = array();
		foreach ( $sets as $set ) {
			foreach ( $set as $type => $templates ) {
				$merged[ $type ] = array_merge( $merged[ $type ] ?? array(), $templates );
			}
		}

		return $merged;
	}

	/**
	 * Templates a theme package (a zip) would offer, read from the zip without installing it.
	 *
	 * Only the pieces that matter are read, in memory: the first 8 KB of PHP files
	 * (the header), `theme.json`, and the names of the block template files.
	 * Nothing is unpacked or written anywhere.
	 *
	 * @param string $zip Path of the downloaded package.
	 * @return array<string, array<string, string>>|\WP_Error Same shape as from_dir().
	 */
	public static function from_package( string $zip ) {
		$pieces = self::list_pieces( $zip );
		if ( is_wp_error( $pieces ) ) {
			return $pieces;
		}

		$archive = new \ZipArchive();
		if ( true !== $archive->open( $zip ) ) {
			return new \WP_Error( 'axle_page_template_usage_update_zip', __( 'The update package could not be opened.', 'axle-page-template-usage' ) );
		}

		$classic = array();
		$blocks  = array();
		$data    = null;
		foreach ( $pieces as $piece ) {
			if ( 'html' === $piece['kind'] ) {
				$blocks[] = basename( $piece['path'], '.html' );
				continue;
			}

			if ( 'php' === $piece['kind'] ) {
				$text                      = $archive->getFromIndex( $piece['index'], 8192 );
				$classic[ $piece['path'] ] = self::headers( is_string( $text ) ? $text : '' );
				continue;
			}

			$stat = $archive->statIndex( $piece['index'] );
			if ( is_array( $stat ) && (int) $stat['size'] <= self::MAX_JSON ) {
				$text = $archive->getFromIndex( $piece['index'], self::MAX_JSON );
				$data = is_string( $text ) ? json_decode( $text, true ) : null;
			}
		}
		$archive->close();

		return self::collect( $classic, $blocks, self::custom_templates( $data ) );
	}

	/**
	 * The files inside a package that are worth reading, with safe relative paths.
	 *
	 * @param string $zip Path of the package.
	 * @return array<int, array{index: int, path: string, kind: string}>|\WP_Error
	 */
	private static function list_pieces( string $zip ) {
		$names = array();
		if ( ! class_exists( '\ZipArchive' ) ) {
			return new \WP_Error( 'axle_page_template_usage_update_no_zip', __( 'Reading an update needs the PHP zip extension, which this server does not have.', 'axle-page-template-usage' ) );
		}

		$archive = new \ZipArchive();
		if ( true !== $archive->open( $zip ) ) {
			return new \WP_Error( 'axle_page_template_usage_update_zip', __( 'The update package could not be opened.', 'axle-page-template-usage' ) );
		}
		/**
		 * Filters the most files a theme package may hold before it is refused as a zip bomb.
		 *
		 * @param int $limit Default 20000.
		 */
		if ( $archive->count() > max( 1, (int) apply_filters( 'axle_page_template_usage_update_max_files', 20000 ) ) ) {
			$archive->close();
			return new \WP_Error( 'axle_page_template_usage_update_big', __( 'The update package holds too many files to read safely.', 'axle-page-template-usage' ) );
		}
		for ( $i = 0, $total = $archive->count(); $i < $total; $i++ ) {
			$stat = $archive->statIndex( $i );
			if ( is_array( $stat ) ) {
				$names[ $i ] = (string) $stat['name'];
			}
		}
		$archive->close();

		if ( ! $names ) {
			return new \WP_Error( 'axle_page_template_usage_update_zip', __( 'The update package could not be opened.', 'axle-page-template-usage' ) );
		}

		// Themes sit in one folder inside the zip: folder/style.css.
		$root = '';
		foreach ( $names as $name ) {
			if ( preg_match( '#^([^/]+)/style\.css$#', $name, $match ) ) {
				$root = $match[1] . '/';
				break;
			}
		}
		if ( '' === $root ) {
			return new \WP_Error( 'axle_page_template_usage_update_not_theme', __( 'The update package does not look like a theme.', 'axle-page-template-usage' ) );
		}

		$pieces = array();
		foreach ( $names as $index => $name ) {
			if ( 0 !== strpos( $name, $root ) ) {
				continue;
			}
			$path = substr( $name, strlen( $root ) );
			// Only plain names: no dots-and-slashes tricks, nothing a path could escape with.
			if ( ! preg_match( '#^[A-Za-z0-9._ -]+(/[A-Za-z0-9._ -]+)?$#', $path ) || false !== strpos( $path, '..' ) ) {
				continue;
			}

			if ( preg_match( '#^([^/]+/)?[^/]+\.php$#', $path ) ) {
				$kind = 'php';
			} elseif ( preg_match( '#^(templates|block-templates)/[^/]+\.html$#', $path ) ) {
				$kind = 'html';
			} elseif ( 'theme.json' === $path ) {
				$kind = 'json';
			} else {
				continue;
			}

			$pieces[] = array(
				'index' => (int) $index,
				'path'  => $path,
				'kind'  => $kind,
			);
		}

		return $pieces;
	}
}
