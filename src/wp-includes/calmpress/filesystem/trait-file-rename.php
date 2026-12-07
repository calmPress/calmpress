<?php
/**
 * File renaming through the filesystem stream.
 *
 * @package calmPress
 * @since 1.0.0
 */

declare(strict_types=1);

namespace calmpress\filesystem;

/**
 * Stream-based file rename implementation.
 *
 * @since 1.0.0
 */
trait File_Rename {

	/**
	 * Rename a file, replacing an existing destination.
	 *
	 * @since 1.0.0
	 *
	 * @param string $source      Absolute local path to the source file.
	 * @param string $destination Absolute local path to the destination file.
	 *
	 * @throws \RuntimeException If renaming the file fails.
	 */
	public function rename_file( string $source, string $destination ): void {
		$source_url      = $this->stream_url_from_path( $source );
		$destination_url = $this->stream_url_from_path( $destination );
		$context         = $this->stream_context();

		error_clear_last();

		if ( ! @rename( $source_url, $destination_url, $context ) ) {
			throw new File_Write_Exception( $destination, File_Write_Exception::RENAME_FAILED, error_get_last()['message'] ?? '' );
		}
	}
}
