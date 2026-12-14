<?php
/**
 * Tests for the configuration generated during standalone-to-network conversion.
 *
 * @package calmPress
 * @since calmPress 1.0.0
 */

require_once ABSPATH . 'wp-admin/includes/network.php';
require_once ABSPATH . 'wp-admin/includes/install-utilities.php';

/**
 * Tests the network configuration file transformation.
 *
 * @since calmPress 1.0.0
 */
class Tests_Admin_NetworkConversionConfig extends WP_UnitTestCase {

	/**
	 * Replace the standalone placeholder in the network settings section.
	 *
	 * @since calmPress 1.0.0
	 */
	public function test_network_conversion_config_contents_replaces_the_network_settings_placeholder(): void {
		$contents = "<?php\r\n/* Network settings */\r\n// None.\n\r\n// BEGIN User\r\n// None.\r\n// END User\r\nrequire_once ABSPATH . 'wp-settings.php';\r\n";
		$settings = installation_network_settings( 'network_subdirectory', 'example.test', '/' );
		$updated  = network_conversion_config_contents( $contents, $settings );
		$expected = str_replace(
			"/* Network settings */\r\n// None.",
			"/* Network settings */\r\n" . str_replace( "\n", "\r\n", rtrim( $settings, "\n" ) ),
			$contents
		);

		$this->assertSame( $expected, $updated );
	}

	/**
	 * Reject a configuration without the network settings placeholder.
	 *
	 * @since calmPress 1.0.0
	 */
	public function test_network_conversion_config_contents_requires_the_network_settings_placeholder(): void {
		$contents = "<?php\n// None.\nrequire_once ABSPATH . 'wp-settings.php';";
		$settings = installation_network_settings( 'network_subdirectory', 'example.test', '/' );

		$this->expectException( UnexpectedValueException::class );

		network_conversion_config_contents( $contents, $settings );
	}

	/**
	 * Stop conversion before database setup when the maintenance file cannot be written.
	 *
	 * @since calmPress 1.0.0
	 * @group ms-excluded
	 */
	public function test_convert_standalone_site_to_network_requires_maintenance_mode(): void {
		global $wpdb;

		$config_file   = wp_tempnam( 'network-conversion-config.php' );
		$previous_site = $wpdb->site;
		$wpdb->site    = $wpdb->tables( 'ms_global' )['site'];
		$access        = $this->createMock( \calmpress\filesystem\Filesystem_Access::class );
		$populate_runs = did_action( 'before_populate_network' );

		file_put_contents( $config_file, "<?php\n/* Network settings */\n// None.\n" );
		$access->method( 'stream_url_from_path' )->willReturn( ABSPATH . '.maintenance' );
		$access->method( 'stream_context' )->willThrowException( new RuntimeException( 'Filesystem unavailable.' ) );

		try {
			$result = convert_standalone_site_to_network( $access, $config_file, 'Test Network', false );

			$this->assertWPError( $result );
			$this->assertSame( 'network_maintenance_write_failed', $result->get_error_code() );
			$this->assertSame( $populate_runs, did_action( 'before_populate_network' ) );
		} finally {
			$wpdb->site = $previous_site;
			unlink( $config_file );
		}
	}
}
