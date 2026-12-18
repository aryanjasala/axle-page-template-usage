<?php
/**
 * Fails a build when a theme folder no longer offers a template that live pages use.
 *
 * Runs in plain PHP, with no WordPress and no database. It reads the theme folder
 * with the same code the plugin uses for theme update packages (file names, the
 * comment header of PHP files, theme.json), and checks it against a manifest made
 * on the live site with `wp axle-page-template-usage export-usage`.
 *
 *     php bin/check-template-usage.php --manifest=usage.json --theme=wp-content/themes/my-theme
 *
 * Options
 *   --manifest=<file>   Manifest from export-usage. Use - to read it from standard input.
 *   --theme=<folder>    Theme folder to check. Repeat for a child theme and its parent.
 *   --ignore=<template> A template that is meant to go. Repeat for several.
 *   --format=<format>   text (default), json or github (workflow annotations).
 *
 * Exit code 0: every template pages use is still there. 1: some are gone. 2: wrong use.
 *
 * Standalone script, not part of the plugin zip: it defines small stand-ins for the
 * WordPress functions the shared reader calls, so it is outside the WordPress coding rules.
 *
 * @package AryanX\Axle\PageTemplateUsage
 */

// phpcs:ignoreFile

use AryanX\Axle\PageTemplateUsage\TemplateFiles;
use AryanX\Axle\PageTemplateUsage\UsageManifest;

if ( 'cli' !== PHP_SAPI ) {
	exit( 2 );
}

define( 'ABSPATH', dirname( __DIR__ ) . '/' );

if ( ! function_exists( 'untrailingslashit' ) ) {
	function untrailingslashit( $value ) {
		return rtrim( (string) $value, '/\\' );
	}
}

if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( $key ) {
		return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
	}
}

if ( ! function_exists( 'wp_json_file_decode' ) ) {
	function wp_json_file_decode( $file, $options = array() ) {
		$text = file_get_contents( $file );
		return false === $text ? null : json_decode( $text, ! empty( $options['associative'] ) );
	}
}

if ( ! function_exists( 'get_file_data' ) ) {
	/**
	 * The same header reading as core's get_file_data(): the first 8 KB, one regular expression per header.
	 */
	function get_file_data( $file, $headers ) {
		$handle = fopen( $file, 'r' );
		$text   = $handle ? (string) fread( $handle, 8192 ) : '';
		if ( $handle ) {
			fclose( $handle );
		}

		$text = str_replace( "\r", "\n", $text );
		$data = array();
		foreach ( $headers as $field => $label ) {
			$data[ $field ] = preg_match( '/^(?:[ \t]*<\?php)?[ \t\/*#@]*' . preg_quote( $label, '/' ) . ':(.*)$/mi', $text, $match ) && $match[1]
				? trim( preg_replace( '/\s*(?:\*\/|\?>).*/', '', $match[1] ) )
				: '';
		}

		return $data;
	}
}

if ( ! function_exists( 'get_default_block_template_types' ) ) {
	function get_default_block_template_types() {
		return array_fill_keys(
			array( 'index', 'home', 'front-page', 'singular', 'single', 'page', 'archive', 'author', 'category', 'taxonomy', 'date', 'tag', 'attachment', 'search', 'privacy-policy', '404' ),
			array()
		);
	}
}

if ( ! function_exists( '__' ) ) {
	function __( $text ) {
		return $text;
	}
}

require_once dirname( __DIR__ ) . '/src/TemplateFiles.php';
require_once dirname( __DIR__ ) . '/src/UsageManifest.php';

/**
 * Prints a line and ends the run.
 *
 * @param string $message Text for standard error.
 * @param int    $code    Exit code.
 */
function aptu_check_fail( $message, $code = 2 ) {
	fwrite( STDERR, $message . "\n" );
	exit( $code );
}

$options = array(
	'manifest' => '',
	'theme'    => array(),
	'ignore'   => array(),
	'format'   => 'text',
);
foreach ( array_slice( $argv, 1 ) as $arg ) {
	if ( ! preg_match( '/^--(manifest|theme|ignore|format)=(.+)$/s', $arg, $match ) ) {
		aptu_check_fail( 'Unknown argument: ' . $arg . "\nUse --manifest=<file> --theme=<folder> [--ignore=<template>] [--format=text|json|github]." );
	}

	if ( is_array( $options[ $match[1] ] ) ) {
		$options[ $match[1] ][] = $match[2];
	} else {
		$options[ $match[1] ] = $match[2];
	}
}

if ( '' === $options['manifest'] || ! $options['theme'] ) {
	aptu_check_fail( 'Give --manifest=<file> and at least one --theme=<folder>.' );
}

if ( ! in_array( $options['format'], array( 'text', 'json', 'github' ), true ) ) {
	aptu_check_fail( 'The format is text, json or github.' );
}

$json = '-' === $options['manifest'] ? stream_get_contents( STDIN ) : ( is_readable( $options['manifest'] ) ? file_get_contents( $options['manifest'] ) : false );
if ( ! is_string( $json ) ) {
	aptu_check_fail( 'The manifest could not be read: ' . $options['manifest'] );
}

try {
	$entries = UsageManifest::parse( $json );
} catch ( InvalidArgumentException $error ) {
	aptu_check_fail( $error->getMessage() );
}

$sets = array();
foreach ( $options['theme'] as $folder ) {
	if ( ! is_dir( $folder ) ) {
		aptu_check_fail( 'The theme folder does not exist: ' . $folder );
	}
	$sets[] = TemplateFiles::from_dir( $folder );
}

$missing = UsageManifest::missing( $entries, TemplateFiles::merge( $sets ), $options['ignore'] );

if ( 'json' === $options['format'] ) {
	echo json_encode( array( 'ok' => ! $missing, 'missing' => $missing ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n";
} elseif ( ! $missing ) {
	echo 'Every template that pages use is still in the theme (' . count( $entries ) . " checked).\n";
}

foreach ( 'json' === $options['format'] ? array() : $missing as $row ) {
	$text = sprintf(
		'%s used by %d %s (%s) is not in the theme any more.',
		$row['template'],
		$row['count'],
		1 === $row['count'] ? 'item' : 'items',
		$row['post_type']
	);
	echo ( 'github' === $options['format'] ? '::error title=Template removed::' . $text : $text ) . "\n";
}

exit( $missing ? 1 : 0 );
