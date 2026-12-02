<?php
/**
 * Site utilities.
 *
 * @package calmPress
 * @since 1.0.0
 */

declare(strict_types=1);

namespace calmpress\site;

/**
 * Common utilities for site operations.
 *
 * @since 1.0.0
 */
class Utils {

	/**
	 * The maximum length of a stored site domain.
	 *
	 * @since 1.0.0
	 */
	public const MAX_DOMAIN_LENGTH = 253;

	/**
	 * The maximum length in bytes of a stored site path.
	 *
	 * @since 1.0.0
	 */
	public const MAX_PATH_LENGTH = 1024;

	/**
	 * Allowed characters in a site directory name, for use inside a UTF-8 regex character class.
	 *
	 * @since 1.0.0
	 */
	public const SITE_DIRECTORY_NAME_CHARACTERS = '\p{L}\p{M}\p{Nd}-';

	/**
	 * Validate, lowercase, and percent-encode a decoded subdirectory site name.
	 *
	 * @since 1.0.0
	 *
	 * @param string $segment Decoded directory name of the site.
	 *
	 * @return string|false Encoded directory name, or false if the name is invalid.
	 */
	private static function encode_site_directory_name( string $segment ): string|false {
		if ( ! preg_match( '/\A[' . self::SITE_DIRECTORY_NAME_CHARACTERS . ']+\z/u', $segment ) ) {
			return false;
		}

		return rawurlencode( mb_strtolower( $segment, 'UTF-8' ) );
	}

	/**
	 * Convert the requested subsite directory name to its stored encoding.
	 *
	 * @since 1.0.0
	 *
	 * @param string $path         Requested path, without its query string.
	 * @param string $network_path Network URL path, including its trailing slash.
	 *
	 * @return string|false Path for site lookup, or false if the directory name is invalid.
	 */
	public static function canonical_request_path( string $path, string $network_path ): string|false {
		if ( 0 !== stripos( $path, $network_path ) ) {
			return $path;
		}

		$segments = explode( '/', substr( $path, strlen( $network_path ) ), 2 );

		// Preserve the existing lookup behavior for literal ASCII paths.
		if ( ! preg_match( '/[%\x80-\xff]/', $segments[0] ) ) {
			return $path;
		}

		$segment = self::encode_site_directory_name( rawurldecode( $segments[0] ) );

		if ( false === $segment ) {
			return false;
		}

		$segments[0] = $segment;

		return substr( $path, 0, strlen( $network_path ) ) . implode( '/', $segments );
	}
}
