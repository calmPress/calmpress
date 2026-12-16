<?php
/**
 * Apache .htaccess generation and updates.
 *
 * @package calmPress
 * @since 1.0.0
 */

namespace calmpress\webservers;

use calmpress\filesystem\Filesystem_Access;
use calmpress\filesystem\Filesystem_Access_Exception;
use calmpress\filesystem\Marker_File_Exception;
use calmpress\filesystem\Path_Lock;
use calmpress\filesystem\Utils;

require_once ABSPATH . 'wp-admin/includes/misc.php';

/**
 * The installation's Apache .htaccess file.
 *
 * @since 1.0.0
 */
class Htaccess {

	/**
	 * Generate the full .htaccess contents with the supplied WordPress section rules.
	 *
	 * Use empty file contents when the existing file cannot be read.
	 *
	 * @since 1.0.0
	 *
	 * @param string $rules Directives to place between the WordPress markers.
	 *
	 * @return string Complete file contents.
	 */
	public static function contents_with_wordpress_rules( string $rules ): string {
		$contents = (string) @file_get_contents( ABSPATH . '.htaccess' );

		if ( '' === $contents ) {
			return "# BEGIN WordPress\n" . $rules . "\n# END WordPress\n";
		}

		$lines   = preg_split( "/\r\n|\n|\r/", $contents );
		$section = explode( "\n", $rules );

		return implode( "\n", insert_with_markers_into_array( $lines, 'WordPress', $section, '#' ) );
	}

	/**
	 * Generate the WordPress section from the installation's settings.
	 *
	 * @since 1.0.0
	 *
	 * @return string Directives between the WordPress markers, including the User section.
	 */
	public static function expected_wordpress_block(): string {
		global $wp_rewrite;

		if ( ! is_multisite() ) {
			return rtrim( $wp_rewrite->mod_rewrite_rules(), "\r\n" );
		}

		$user_rules = get_site_option( 'htaccess_user_section', '' );
		$path       = get_network()->path;
		$subdomain  = is_subdomain_install();
		$protection = self::rewrite_protection( $path, ! $subdomain );
		$routing    = $subdomain ? self::network_subdomain_rewrite_rules( '' ) : self::network_subdirectory_rewrite_rules( $path, '' );

		return self::generate_based_on_template( $protection, $routing, $user_rules );
	}

	/**
	 * Generate the rewrite directives that run before user rules.
	 *
	 * @since 1.0.0
	 *
	 * @param string $path          URL path to the installation.
	 * @param bool   $subdirectory  Whether to protect paths with a network site prefix.
	 *
	 * @return string Apache rewrite directives.
	 */
	public static function rewrite_protection( string $path, bool $subdirectory = false ): string {
		$site_prefix = '';

		if ( $subdirectory ) {
			// Include UTF-8 bytes for localized site names in Apache's decoded path.
			$site_prefix = '(?:[_0-9a-zA-Z\x80-\xFF-]+/)?';
		}

		return str_replace( "\r\n", "\n", <<<HTACCESS
		RewriteEngine On
		RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]
		RewriteBase {$path}
		RewriteRule (^|/)\. - [F]
		RewriteRule ^{$site_prefix}wp-includes/.*\.php$ - [F]
		RewriteRule ^{$site_prefix}wp-content/.*\.php$ - [F]
		RewriteCond %{REQUEST_FILENAME} -f
		RewriteRule ^wp-content/uploads/(.+\.(?i:html?|xhtml|svgz?|xml|m?js))$ - [E=CALMPRESS_MEDIA:\$1]
		RewriteCond %{ENV:CALMPRESS_MEDIA} !^$
		RewriteRule ^wp-content/uploads/ wp-includes/cp-media.php [END,QSD]
		RewriteCond %{REQUEST_FILENAME} -f
		RewriteRule ^{$site_prefix}wp-content/uploads/ - [H=default-handler]
		HTACCESS );
	}

	/**
	 * Generate the routing rules for a subdirectory network.
	 *
	 * @since 1.0.0
	 *
	 * @param string $path      Network URL path, with leading and trailing slashes.
	 * @param string $core_path Optional path to core files relative to the network path.
	 *
	 * @return string Apache rewrite rules.
	 */
	public static function network_subdirectory_rewrite_rules( string $path, string $core_path = '' ): string {
		$segment      = '[_0-9a-zA-Z\x80-\xFF-]+';
		$asset_prefix = "{$segment}/";

		if ( '' !== $core_path ) {
			$asset_prefix = "(?:{$segment}/)?";
		}

		return str_replace( "\r\n", "\n", <<<HTACCESS
		RewriteRule ^({$segment}/)?wp-admin$ \$1wp-admin/ [R=301,L]
		RewriteCond %{REQUEST_FILENAME} -f [OR]
		RewriteCond %{REQUEST_FILENAME} -d
		RewriteRule ^ - [L]
		RewriteRule ^{$asset_prefix}(wp-(content|admin|includes).*) {$path}{$core_path}\$1 [L]
		RewriteRule ^{$asset_prefix}(.*\.php)$ {$path}{$core_path}\$1 [L]
		RewriteRule . {$path}index.php [L]
		HTACCESS );
	}

	/**
	 * Generate the routing rules for a subdomain network.
	 *
	 * @since 1.0.0
	 *
	 * @param string $core_path Optional path to core files relative to the network path.
	 *
	 * @return string Apache rewrite rules.
	 */
	public static function network_subdomain_rewrite_rules( string $core_path = '' ): string {
		if ( '' === $core_path ) {
			return str_replace( "\r\n", "\n", <<<HTACCESS
			RewriteRule ^wp-admin$ wp-admin/ [R=301,L]
			RewriteCond %{REQUEST_FILENAME} !-f
			RewriteCond %{REQUEST_FILENAME} !-d
			RewriteRule . index.php [L]
			HTACCESS );
		}

		return str_replace( "\r\n", "\n", <<<HTACCESS
		RewriteRule ^wp-admin$ wp-admin/ [R=301,L]
		RewriteCond %{REQUEST_FILENAME} -f [OR]
		RewriteCond %{REQUEST_FILENAME} -d
		RewriteRule ^ - [L]
		RewriteRule ^(wp-(content|admin|includes).*) {$core_path}\$1 [L]
		RewriteRule ^(.*\.php)$ {$core_path}\$1 [L]
		RewriteRule . index.php [L]
		HTACCESS );
	}

	/**
	 * Generate the WordPress section using .htaccess.sample and the supplied directives.
	 *
	 * @since 1.0.0
	 *
	 * @param string $protection Rewrite initialization and protection directives.
	 * @param string $routing    Rewrite directives for routing requests.
	 * @param string $user_rules Administrator-supplied directives.
	 *
	 * @return string Directives between the WordPress markers, including the User section.
	 */
	public static function generate_based_on_template( string $protection, string $routing, string $user_rules = '' ): string {
		$template = extract_marked_section( ABSPATH . 'wp-admin/.htaccess.sample', 'WordPress' );

		return strtr(
			implode( "\n", $template ),
			[
				'# PROTECTION_PLACE_HOLDER' => $protection,
				'# ROUTING_PLACE_HOLDER'    => rtrim( $routing, "\n" ),
				"# BEGIN User\n"           => "# BEGIN User\n" . ( '' === $user_rules ? '' : $user_rules . "\n" ),
			]
		);
	}

	/**
	 * Update .htaccess with the expected WordPress block, preserving surrounding directives.
	 *
	 * @since 1.0.0
	 *
	 * @param Filesystem_Access $access Filesystem access for the write.
	 *
	 * @throws Marker_File_Exception If reading .htaccess fails.
	 * @throws Filesystem_Access_Exception If the filesystem operation fails.
	 * @throws \RuntimeException If the remote server fails to replace .htaccess.
	 */
	public static function update( Filesystem_Access $access ): void {
		$file    = ABSPATH . '.htaccess';
		$lock    = new Path_Lock( $file );
		$path    = $access->stream_url_from_path( $file );
		$context = $access->stream_context();
		$rules   = self::expected_wordpress_block();

		$contents = @file_get_contents( $path, false, $context );

		if ( false === $contents ) {
			throw new Marker_File_Exception( 'Failed reading .htaccess.', Marker_File_Exception::READ_FAILED );
		}

		if ( '' === $contents ) {
			$updated = "# BEGIN WordPress\n" . $rules . "\n# END WordPress\n";
		} else {
			$lines   = preg_split( "/\r\n|\n|\r/", $contents );
			$section = explode( "\n", $rules );
			$updated = implode( "\n", insert_with_markers_into_array( $lines, 'WordPress', $section, '#' ) );
		}

		$updated = str_replace( [ "\r\n", "\r" ], "\n", $updated );

		if ( $contents === $updated ) {
			return;
		}

		$permissions = @fileperms( $file );

		if ( false === $permissions ) {
			$permissions = 0644;
		}

		Utils::write_file( $access, $file, $updated, $permissions & 0777 );
	}
}
