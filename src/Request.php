<?php
/**
 * Read-only query arguments of a screen.
 *
 * @package AryanX\Axle\PageTemplateUsage
 */

namespace AryanX\Axle\PageTemplateUsage;

defined( 'ABSPATH' ) || exit;

/**
 * Reads query arguments that only choose what a screen shows: the tab, the
 * filters, the page number, which notice to print, which page and template a
 * preview shows. They never change data, so they carry no nonce. Every handler
 * that changes data checks its own nonce with check_admin_referer() and the
 * capability instead, and does not use this. A preview link is checked against
 * its signed token by Preview, after it is read here.
 */
final class Request {

	/**
	 * Whether a query argument is in the URL.
	 *
	 * @param string $key Argument name.
	 * @return bool
	 */
	public static function has( string $key ): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view state, see the class comment.
		return isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] );
	}

	/**
	 * A query argument as plain text, unslashed and sanitized.
	 *
	 * @param string $key Argument name.
	 * @return string An empty string when it is missing or not a string.
	 */
	public static function text( string $key ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view state, see the class comment.
		return self::has( $key ) && isset( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
	}

	/**
	 * A query argument as a key: lowercase letters, digits, dashes and underscores.
	 *
	 * @param string $key Argument name.
	 * @return string
	 */
	public static function key( string $key ): string {
		return sanitize_key( self::text( $key ) );
	}

	/**
	 * A query argument as a whole number of 0 or more.
	 *
	 * @param string $key Argument name.
	 * @return int 0 when it is missing.
	 */
	public static function int( string $key ): int {
		return absint( self::text( $key ) );
	}
}
