<?php
/**
 * Local filesystem access.
 *
 * @package calmPress
 * @since 1.0.0
 */

declare(strict_types=1);

namespace calmpress\filesystem;

/**
 * Access to files and directories through PHP's local filesystem functions.
 *
 * @since 1.0.0
 */
class Local_Filesystem_Access implements Filesystem_Access {

	use Local_Path_Validation;

	/**
	 * Change permissions on a local filesystem path.
	 *
	 * @since 1.0.0
	 *
	 * @param string $path Absolute local file or directory path.
	 * @param int    $permissions Unix permission bits.
	 *
	 * @return bool Whether the permission change succeeded.
	 *
	 * @throws \DomainException If the path is not a valid absolute local path within the installation scope.
	 */
	public function change_permissions( string $path, int $permissions ): bool {
		$this->throw_if_not_absolute_local_path( $path );

		return @chmod( $path, $permissions );
	}

	/**
	 * Rename a file, replacing an existing destination.
	 *
	 * @since 1.0.0
	 *
	 * @param string $source      Absolute local path to the source file.
	 * @param string $destination Absolute local path to the destination file.
	 *
	 * @throws \DomainException If either path is invalid or outside the installation scope.
	 * @throws \RuntimeException If renaming the file fails.
	 */
	public function rename_file( string $source, string $destination ): void {
		$this->throw_if_not_absolute_local_path( $source );
		$this->throw_if_not_absolute_local_path( $destination );

		error_clear_last();

		if ( ! @rename( $source, $destination ) ) {
			throw new File_Write_Exception( $destination, File_Write_Exception::RENAME_FAILED, error_get_last()['message'] ?? '' );
		}
	}

	/**
	 * Generate a stream URL to a file. At this case just the path to the file.
	 *
	 * @since 1.0.0
	 *
	 * @param string $path Absolute local file path.
	 *
	 * @return string The same path given as parameter.
	 *
	 * @throws \DomainException If the path is not a valid absolute local path within the installation scope.
	 */
	public function stream_url_from_path( string $path ) {
		$this->throw_if_not_absolute_local_path( $path );

		return $path;
	}

	/**
	 * The stream context to be used with the stream returned by stream_url_from_path.
	 *
	 * @since 1.0.0
	 *
	 * @return null.
	 */
	public function stream_context() {
		return null;
	}
}
