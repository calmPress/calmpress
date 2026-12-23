<?php
/**
 * Filesystem access tests for the upgrader skin.
 *
 * @package calmPress
 * @since 1.0.0
 */

require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

/**
 * Tests for WP_Upgrader_Skin.
 *
 * @since 1.0.0
 */
class Tests_Admin_WP_Upgrader_Skin extends WP_UnitTestCase {

	/**
	 * An unwritable destination requires remote access even when local unpacking is possible.
	 *
	 * @since 1.0.0
	 */
	public function test_installation_filesystem_method_for_read_only_destination() {
		$directory = get_temp_dir() . wp_generate_uuid4();
		mkdir( $directory, 0555 );

		try {
			if ( is_writable( $directory ) ) {
				$this->markTestSkipped( 'The test process can write to read-only directories.' );
			}

			add_filter( 'filesystem_method', static fn() => 'direct' );
			$this->assertSame( 'calmpress_remote_access', WP_Upgrader_Skin::installation_filesystem_method( $directory, false ) );
		} finally {
			rmdir( $directory );
		}
	}

	/**
	 * A configured remote method takes precedence over local write permissions.
	 *
	 * @since 1.0.0
	 */
	public function test_installation_filesystem_method_respects_configured_core_method() {
		add_filter( 'filesystem_method', static fn() => 'ftpext' );
		$this->assertSame( 'ftpext', WP_Upgrader_Skin::installation_filesystem_method( ABSPATH, false ) );
	}
}
