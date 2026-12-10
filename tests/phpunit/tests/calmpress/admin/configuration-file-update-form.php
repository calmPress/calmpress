<?php
/**
 * Tests for the configuration file save flow.
 *
 * @package calmPress
 * @since 1.0.0
 */

use calmpress\admin\Configuration_File_Update_Form;
use calmpress\filesystem\Filesystem_Access;

/**
 * Configuration file save tests.
 *
 * @since 1.0.0
 */
class Tests_Calmpress_Admin_Configuration_File_Update_Form extends WP_UnitTestCase {

	/**
	 * Pass FTP access to the writer before making any remote filesystem calls.
	 *
	 * @since 1.0.0
	 */
	public function test_save_with_credentials_passes_ftp_access_to_the_writer(): void {
		$credentials = [
			'calm_credentials_protocol' => 'ftp',
			'calm_ftp_host'             => '127.0.0.1',
			'calm_ftp_port'             => '1',
			'calm_ftp_username'         => 'example',
			'calm_ftp_password'         => 'example',
			'calm_ftp_base'             => ABSPATH,
		];

		$saved = Configuration_File_Update_Form::save_with_credentials(
			ABSPATH . '.htaccess',
			$credentials,
			function ( Filesystem_Access $access ): void {
				$this->assertInstanceOf( \calmpress\filesystem\Filesystem_Access_Over_FTP::class, $access );
			}
		);

		$this->assertTrue( $saved );
	}
}
