<?php
/**
 * Tests for filesystem utilities.
 *
 * @package calmPress
 * @since 1.0.0
 */

use calmpress\filesystem\File_Write_Exception;
use calmpress\filesystem\Filesystem_Access;
use calmpress\filesystem\Local_Filesystem_Access;
use calmpress\filesystem\Utils;

/**
 * Tests filesystem utilities.
 *
 * @since 1.0.0
 */
class WP_Test_Filesystem_Utils extends PHPUnit\Framework\TestCase {

	/**
	 * Directory containing the isolated file fixtures.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	private string $root;

	/**
	 * Create an isolated directory for file-writing fixtures.
	 *
	 * @since calmPress 1.0.0
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->root = WP_CONTENT_DIR . '/calmpress-write-file-' . wp_generate_uuid4();
		mkdir( $this->root, 0700 );
	}

	/**
	 * Remove the current test's file fixtures.
	 *
	 * @since calmPress 1.0.0
	 */
	protected function tearDown(): void {
		calmpress\utils\delete_directory( $this->root );
		parent::tearDown();
	}

	/**
	 * The upload filename check rejects dotfiles and wp-config.php regardless of case.
	 *
	 * @since 1.0.0
	 */
	public function test_is_allowed_upload_filename_checks_the_basename(): void {
		$this->assertFalse( Utils::is_allowed_upload_filename( '.htaccess' ) );
		$this->assertFalse( Utils::is_allowed_upload_filename( 'uploads/.hidden.txt' ) );
		$this->assertFalse( Utils::is_allowed_upload_filename( 'wp-config.php' ) );
		$this->assertFalse( Utils::is_allowed_upload_filename( 'uploads\\Wp-Config.PHP' ) );
		$this->assertTrue( Utils::is_allowed_upload_filename( 'wp-config.php.txt' ) );
		$this->assertTrue( Utils::is_allowed_upload_filename( 'photo.jpg' ) );
	}

	/**
	 * New and existing files receive the supplied contents and explicit permissions.
	 *
	 * @since calmPress 1.0.0
	 */
	public function test_write_file_creates_and_replaces_files(): void {
		foreach ( [ 'wp-config.php', '.htaccess' ] as $name ) {
			$file   = $this->root . '/' . $name;
			$access = $this->local_access( true );

			if ( 'wp-config.php' === $name ) {
				file_put_contents( $file, 'original' );
			}

			Utils::write_file( $access, $file, 'updated', 0640 );

			$this->assertSame( 'updated', file_get_contents( $file ) );
			$this->assertSame( 0640, fileperms( $file ) & 0777 );
		}

		$this->assertSame( [], glob( $this->root . '/.calmpress-*.tmp' ) );
	}

	/**
	 * Apply private permissions to the staged configuration before writing its contents.
	 *
	 * @since calmPress 1.0.0
	 */
	public function test_write_file_protects_staged_wp_config_before_writing(): void {
		$file   = $this->root . '/wp-config.php';
		$access = $this->getMockBuilder( Local_Filesystem_Access::class )
			->onlyMethods( [ 'change_permissions' ] )
			->getMock();

		$access->expects( $this->exactly( 2 ) )
			->method( 'change_permissions' )
			->willReturnCallback(
				function ( string $path, int $permissions ): bool {
					if ( 0600 === $permissions ) {
						$this->assertSame( '', file_get_contents( $path ) );
					} else {
						$this->assertSame( 0640, $permissions );
						$this->assertSame( 'configuration', file_get_contents( $path ) );
					}

					return chmod( $path, $permissions );
				}
			);

		Utils::write_file( $access, $file, 'configuration', 0640 );
		$this->assertSame( 'configuration', file_get_contents( $file ) );
	}

	/**
	 * A failed temporary write throws a file write exception.
	 *
	 * @since calmPress 1.0.0
	 */
	public function test_write_file_reports_write_failure(): void {
		$file   = $this->root . '/wp-config.php';
		$access = $this->createMock( Filesystem_Access::class );
		file_put_contents( $file, 'original' );
		$access->method( 'stream_url_from_path' )->willReturn( $this->root . '/missing/staged.tmp' );

		$this->expectException( File_Write_Exception::class );
		$this->expectExceptionCode( File_Write_Exception::WRITE_FAILED );

		Utils::write_file( $access, $file, 'updated', 0640 );
	}

	/**
	 * A failed permission change leaves the destination intact and cleans up the temporary file.
	 *
	 * @since calmPress 1.0.0
	 */
	public function test_write_file_reports_permissions_failure(): void {
		$file   = $this->root . '/wp-config.php';
		$access = $this->local_access( false );
		file_put_contents( $file, 'original' );

		$this->expectException( File_Write_Exception::class );
		$this->expectExceptionCode( File_Write_Exception::PERMISSIONS_FAILED );

		try {
			Utils::write_file( $access, $file, 'updated', 0640 );
		} finally {
			$this->assertSame( 'original', file_get_contents( $file ) );
			$this->assertSame( [], glob( $this->root . '/.calmpress-*.tmp' ) );
		}
	}

	/**
	 * A failed replacement throws a file rename exception.
	 *
	 * @since calmPress 1.0.0
	 */
	public function test_write_file_reports_replacement_failure(): void {
		$file = $this->root . '/destination';
		mkdir( $file );

		$this->expectException( File_Write_Exception::class );
		$this->expectExceptionCode( File_Write_Exception::RENAME_FAILED );

		Utils::write_file( $this->local_access( true ), $file, 'updated', 0640 );
	}

	/**
	 * A filesystem exception propagates after the temporary file is removed.
	 *
	 * @since 1.0.0
	 */
	public function test_write_file_propagates_filesystem_exception(): void {
		$file    = $this->root . '/wp-config.php';
		$failure = new RuntimeException( 'Connection closed.' );
		$access  = $this->createMock( Filesystem_Access::class );
		$access->method( 'stream_url_from_path' )->willReturnArgument( 0 );
		$access->method( 'change_permissions' )->willReturn( true );
		$access->method( 'rename_file' )->willThrowException( $failure );

		$this->expectException( RuntimeException::class );

		try {
			Utils::write_file( $access, $file, 'updated', 0640 );
		} catch ( RuntimeException $error ) {
			$this->assertSame( $failure, $error );
			$this->assertSame( [], glob( $this->root . '/.calmpress-*.tmp' ) );

			throw $error;
		}
	}

	/**
	 * Provide filesystem access using actual local stream operations in the fixture directory.
	 *
	 * @since calmPress 1.0.0
	 *
	 * @param bool $allow_permissions Whether permission changes succeed.
	 *
	 * @return Filesystem_Access Access to the local test files.
	 */
	private function local_access( bool $allow_permissions ): Filesystem_Access {
		$access = $this->getMockBuilder( Local_Filesystem_Access::class )
			->onlyMethods( [ 'change_permissions' ] )
			->getMock();
		$access->method( 'change_permissions' )->willReturnCallback(
			static function ( string $path, int $permissions ) use ( $allow_permissions ): bool {
				return $allow_permissions && chmod( $path, $permissions );
			}
		);

		return $access;
	}
}
