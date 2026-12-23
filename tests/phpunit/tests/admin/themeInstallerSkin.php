<?php
/**
 * Theme installation filesystem access tests.
 *
 * @package calmPress
 * @since 1.0.0
 */

require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

/**
 * Tests for Theme_Installer_Skin.
 *
 * @since 1.0.0
 */
class Tests_Admin_Theme_Installer_Skin extends WP_UnitTestCase {

	/**
	 * Retrying a theme overwrite requests access to the theme root and preserves the overwrite choice.
	 *
	 * @since 1.0.0
	 */
	public function test_request_filesystem_credentials_for_theme_overwrite() {
		$skin = new Theme_Installer_Skin(
			[
				'url'       => 'update.php?action=upload-theme&package=1',
				'nonce'     => 'theme-upload',
				'overwrite' => 'upgrade-theme',
			]
		);

		add_filter(
			'request_filesystem_credentials',
			function ( $credentials, $url, $type, $error, $context ) {
				$this->assertSame( get_theme_root(), $context );
				parse_str( wp_parse_url( html_entity_decode( $url ), PHP_URL_QUERY ), $query );
				$this->assertSame( 'upgrade-theme', $query['overwrite'] );

				return false;
			},
			10,
			5
		);

		$this->assertFalse( $skin->request_filesystem_credentials( true, WP_CONTENT_DIR, false ) );
	}
}
