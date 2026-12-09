<?php
/**
 * Unit tests covering Local_Filesystem_Access functionality
 *
 * @package calmPress
 * @since 1.0.0
 */

declare(strict_types=1);

use calmpress\filesystem\Local_Filesystem_Access;

class WP_Test_Local_Filesystem_Access extends WP_UnitTestCase {

	/**
	 * Test the stream_context method. Always return null
	 *
	 * @since 1.0.0
	 */
	function test_stream_context() {
		$cred    = new Local_Filesystem_Access();
		$context = $cred->stream_context();
		$this->assertSame( null, $context );
	}

	/**
	 * Test the stream_url_from_path method. Should return the parameter given
	 *
	 * @since 1.0.0
	 */
	function test_stream_url_from_path() {

		$creds = new Local_Filesystem_Access();
		$path  = ABSPATH . 'wp-content/test/path.txt';
		$this->assertSame( $path, $creds->stream_url_from_path( $path ) );
	}

	/**
	 * Tests that a relative path is rejected instead of using PHP's working directory.
	 *
	 * @since 1.0.0
	 */
	function test_stream_url_from_path_rejects_relative_path() {
		$creds = new Local_Filesystem_Access();
		$this->expectException( \DomainException::class );

		$creds->stream_url_from_path( 'wp-config.php' );
	}

	/**
	 * Tests that direct file credentials do not accept another stream wrapper.
	 *
	 * @since 1.0.0
	 */
	function test_stream_url_from_path_rejects_stream_url() {
		$creds = new Local_Filesystem_Access();
		$this->expectException( \DomainException::class );

		$creds->stream_url_from_path( 'ftp://example.test/wp-config.php' );
	}

	/**
	 * Allow the files needed to stage and replace a parent-directory wp-config.php.
	 *
	 * @since 1.0.0
	 */
	public function test_stream_url_from_path_accepts_parent_configuration_staging_files(): void {
		$access = new Local_Filesystem_Access();
		$config = trailingslashit( dirname( ABSPATH ) ) . 'wp-config.php';

		foreach ( [ false, true ] as $backup ) {
			$temporary = \calmpress\filesystem\Utils::temporary_sibling( $config, $backup );
			$this->assertSame( $temporary, $access->stream_url_from_path( $temporary ) );
		}
	}

	/**
	 * Allow the temporary write probe next to a parent-directory wp-config.php.
	 *
	 * @since 1.0.0
	 */
	public function test_stream_url_from_path_accepts_parent_directory_write_probe(): void {
		$access = new Local_Filesystem_Access();
		$probe  = trailingslashit( dirname( ABSPATH ) ) . '.calmpress-access-' . wp_generate_uuid4();

		$this->assertSame( $probe, $access->stream_url_from_path( $probe ) );
	}

	/**
	 * A local rename rejects an absolute destination outside the installation.
	 *
	 * @since 1.0.0
	 */
	public function test_rename_file_rejects_destination_outside_installation(): void {
		$access      = new Local_Filesystem_Access();
		$destination = dirname( untrailingslashit( ABSPATH ) ) . '/outside.txt';
		$this->expectException( \DomainException::class );

		$access->rename_file( ABSPATH . '.staged.tmp', $destination );
	}

	/**
	 * Permission changes reject relative paths before calling the local filesystem.
	 *
	 * @since 1.0.0
	 */
	public function test_change_permissions_rejects_relative_path(): void {
		$access = new Local_Filesystem_Access();
		$this->expectException( \DomainException::class );

		$access->change_permissions( 'wp-config.php', 0644 );
	}
}
