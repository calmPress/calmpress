<?php
/**
 * Tests for file write exceptions.
 *
 * @package calmPress
 * @since 1.0.0
 */

use calmpress\filesystem\File_Write_Exception;

/**
 * Tests the error reported when a file operation fails.
 *
 * @since 1.0.0
 */
class WP_Test_File_Write_Exception extends PHPUnit\Framework\TestCase {

	/**
	 * FTP URLs omit credentials from the reported error.
	 *
	 * @since 1.0.0
	 */
	public function test_to_wp_error_redacts_ftp_credentials(): void {
		$failure = new File_Write_Exception(
			'/wp-config.php',
			File_Write_Exception::RENAME_FAILED,
			'Cannot access ftp://account:secret%40password@example.test/config.php'
		);

		$error = $failure->to_wp_error();

		$this->assertSame( 'file_replace_failed', $error->get_error_code() );

		// The reported message retains the host and path and excludes the FTP credentials.
		$this->assertStringNotContainsString( 'account', $error->get_error_message() );
		$this->assertStringNotContainsString( 'secret%40password', $error->get_error_message() );
		preg_match( '~ftp://\S+~', $error->get_error_message(), $matches );
		$this->assertSame( 'ftp://example.test/config.php', $matches[0] ?? '' );
	}
}
