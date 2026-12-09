<?php
/**
 * Tests WordPress sections in .htaccess files.
 *
 * @package calmPress
 * @since calmPress 1.0.0
 */

use calmpress\webservers\Htaccess;

require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/misc.php';
require_once ABSPATH . 'wp-admin/includes/admin-settings-validators.php';

/**
 * Tests .htaccess file layout and updates.
 *
 * @since calmPress 1.0.0
 */
class Tests_Admin_Htaccess extends WP_UnitTestCase {

	/**
	 * A malformed custom rules field causes the settings validator to throw.
	 *
	 * @since calmPress 1.0.0
	 */
	public function test_validate_htaccess_settings_throws_for_non_string_rules(): void {
		$this->expectException( UnexpectedValueException::class );
		\calmpress\admin_settings\validate_htaccess_settings( new WP_Error(), [ 'htaccess_user_section' => [] ] );
	}

	/**
	 * Generate an empty User section when the network has no saved custom rules.
	 *
	 * @since calmPress 1.0.0
	 * @group ms-required
	 */
	public function test_expected_wordpress_block_uses_empty_section_without_saved_network_rules(): void {
		delete_site_option( 'htaccess_user_section' );

		$this->assertStringContainsString( "# BEGIN User\n# END User", Htaccess::expected_wordpress_block() );
	}

	/**
	 * The comparison checks the rules inside the WordPress section.
	 *
	 * @since calmPress 1.0.0
	 */
	public function test_marker_section_matches_compares_only_the_wordpress_section(): void {
		$file  = wp_tempnam( '.htaccess' );
		$rules = 'RewriteEngine On';

		try {
			$contents = "DirectoryIndex index.php\n# BEGIN WordPress\n$rules\n# END WordPress\nErrorDocument 404 /missing.html\n# BEGIN User\nRewriteRule ^outside$ /other [R=302,L]\n# END User\n";
			file_put_contents( $file, str_replace( "\n", "\r\n", $contents ) );

			$this->assertTrue( marker_section_matches( $file, 'WordPress', $rules ) );
			$this->assertFalse( marker_section_matches( $file, 'WordPress', 'RewriteEngine Off' ) );
		} finally {
			unlink( $file );
		}
	}
}
