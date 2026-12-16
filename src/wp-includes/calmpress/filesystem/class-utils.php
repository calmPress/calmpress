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
	 * Check whether an uploaded file can use the specified name.
	 *
	 * Filenames beginning with a dot and all case variants of wp-config.php are not allowed.
	 *
	 * @since 1.0.0
	 *
	 * @param string $filename Upload filename.
	 *
	 * @return bool Whether the filename is allowed.
	 */
	public static function is_allowed_upload_filename( string $filename ): bool {
		$name = basename( str_replace( '\\', '/', $filename ) );

		return ! str_starts_with( $name, '.' ) && 0 !== strcasecmp( $name, 'wp-config.php' );
	}

	/**
	 * Generate a temporary path beside the destination file.
	 *
	 * @since 1.0.0
	 *
	 * @param string $file Absolute destination path.
	 * @param bool   $backup Whether the temporary file will hold the original.
	 *
	 * @return string Absolute temporary path.
	 */
	public static function temporary_sibling( string $file, bool $backup ): string {
		$operation = $backup ? 'replace' : 'write';
		$prefix    = 'wp-config.php' === basename( $file ) ? '.calmpress-wp-config-' : '.calmpress-';

		return rtrim( dirname( $file ), '/\\' ) . '/' . $prefix . $operation . '-' . wp_generate_uuid4() . '.tmp';
	}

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
		$temporary     = self::temporary_sibling( $file, false );
		$context       = $access->stream_context();
		$temporary_url = $access->stream_url_from_path( $temporary );
		$updated       = false;

		try {
			if ( 'wp-config.php' === basename( $file ) ) {
				// Restrict staged configuration before writing database credentials.
				error_clear_last();

				if ( 0 !== @file_put_contents( $temporary_url, '', 0, $context ) ) {
					throw new File_Write_Exception( $file, File_Write_Exception::WRITE_FAILED, error_get_last()['message'] ?? '' );
				}

				error_clear_last();

				if ( ! $access->change_permissions( $temporary, 0600 ) ) {
					throw new File_Write_Exception( $file, File_Write_Exception::PERMISSIONS_FAILED, error_get_last()['message'] ?? '' );
				}
			}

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
