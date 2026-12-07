<?php
/**
 * File write failure.
 *
 * @package calmPress
 * @since 1.0.0
 */

declare(strict_types=1);

namespace calmpress\filesystem;

/**
 * A failure while preparing or publishing a replacement file.
 *
 * @since 1.0.0
 */
class File_Write_Exception extends Filesystem_Access_Exception {

	/** @since 1.0.0 */
	public const WRITE_FAILED = 4;

	/** @since 1.0.0 */
	public const PERMISSIONS_FAILED = 5;

	/** @since 1.0.0 */
	public const RENAME_FAILED = 6;

	/**
	 * Describe a failed file operation with a message safe to display.
	 *
	 * @since 1.0.0
	 *
	 * @param string $file           Destination file path.
	 * @param int    $code           File operation that failed.
	 * @param string $reported_error Error detail reported by the filesystem.
	 */
	public function __construct( string $file, int $code, #[\SensitiveParameter] string $reported_error ) {
		$message = sprintf(
			/* translators: %s: File name. */
			__( '%s could not be written.' ),
			basename( $file )
		);

		if ( '' !== $reported_error ) {
			$reported_error = preg_replace( '~((?:ftp|sftp)://)[^/\s]*@~i', '$1', $reported_error );
			$message       .= ' ' . sprintf(
				/* translators: %s: Error reported by the filesystem operation. */
				__( 'Reported error: %s' ),
				$reported_error
			);
		}

		parent::__construct( $message, $code );
	}

	/**
	 * Convert the file operation failure to a WordPress error.
	 *
	 * @since 1.0.0
	 *
	 * @return \WP_Error File operation error.
	 */
	public function to_wp_error(): \WP_Error {
		$code = match ( $this->getCode() ) {
			self::PERMISSIONS_FAILED => 'file_permissions_failed',
			self::RENAME_FAILED      => 'file_replace_failed',
			default                  => 'file_write_failed',
		};

		return new \WP_Error( $code, $this->getMessage() );
	}
}
