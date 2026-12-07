<?php
/**
 * Utilities for the calmPress filesystem.
 *
 * @package calmPress
 * @since 1.0.0
 */

declare(strict_types=1);

namespace calmpress\filesystem;

/**
 * Filesystem utilities.
 *
 * @since 1.0.0
 */
class Utils {

	/**
	 * Create or replace a file with the supplied contents and permissions.
	 *
	 * To reduce the risk of losing the existing file, write the replacement
	 * to a temporary file in the same directory and set its permissions
	 * before renaming it into place.
	 *
	 * @since 1.0.0
	 *
	 * @param Filesystem_Access $access      Filesystem access used to write and replace the file.
	 * @param string            $file        Absolute destination path.
	 * @param string            $contents    Complete contents to write.
	 * @param int               $permissions Unix permission bits for the destination file.
	 *
	 * @throws File_Write_Exception If staging the file or setting its permissions fails.
	 * @throws \RuntimeException If filesystem access or renaming fails.
	 */
	public static function write_file( Filesystem_Access $access, string $file, #[\SensitiveParameter] string $contents, int $permissions ): void {
		$temporary     = dirname( $file ) . '/.calmpress-write-' . wp_generate_uuid4() . '.tmp';
		$context       = $access->stream_context();
		$temporary_url = $access->stream_url_from_path( $temporary );
		$updated       = false;

		try {
			error_clear_last();
			$written        = @file_put_contents( $temporary_url, $contents, 0, $context );
			$reported_error = error_get_last()['message'] ?? '';

			if ( strlen( $contents ) !== $written || '' !== $reported_error ) {
				throw new File_Write_Exception( $file, File_Write_Exception::WRITE_FAILED, $reported_error );
			}

			if ( ! $access->change_permissions( $temporary, $permissions ) ) {
				throw new File_Write_Exception( $file, File_Write_Exception::PERMISSIONS_FAILED, error_get_last()['message'] ?? '' );
			}

			$access->rename_file( $temporary, $file );
			$updated = true;
		} finally {
			if ( ! $updated ) {
				try {
					@unlink( $temporary_url, $context );
				} catch ( \RuntimeException ) {
					// Preserve the original failure if cleanup also fails.
				}
			}
		}
	}
}
