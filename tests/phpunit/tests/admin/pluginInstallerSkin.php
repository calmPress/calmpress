<?php
/**
 * Plugin installation filesystem access tests.
 *
 * @package calmPress
 * @since 1.0.0
 */

require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

/**
 * Tests for Plugin_Installer_Skin.
 *
 * @since 1.0.0
 */
class Tests_Admin_Plugin_Installer_Skin extends WP_UnitTestCase {

	/**
	 * Local installation uses the direct filesystem when the installer can write both directories.
	 *
	 * @since 1.0.0
	 */
	public function test_request_filesystem_credentials_for_direct_access() {
		add_filter( 'filesystem_method', static fn() => 'direct' );
		$skin = new Plugin_Installer_Skin( [] );

		$this->assertTrue( $skin->request_filesystem_credentials( false, WP_CONTENT_DIR, false ) );
	}

	/**
	 * A remote installation waits for credentials before unpacking the plugin.
	 *
	 * @since 1.0.0
	 */
	public function test_request_filesystem_credentials_waits_for_remote_access() {
		add_filter( 'filesystem_method', static fn() => 'ftpext' );
		$skin = new Plugin_Installer_Skin( [ 'nonce' => 'plugin-upload', 'url' => 'update.php?action=upload-plugin&package=1' ] );

		ob_start();

		try {
			$this->assertFalse( $skin->request_filesystem_credentials( false, WP_CONTENT_DIR, false ) );
		} finally {
			ob_end_clean();
		}
	}
}
