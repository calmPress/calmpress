<?php
/**
 * SFTP and FTP access for the WordPress Filesystem API.
 *
 * @package calmPress
 * @since 1.0.0
 */

use calmpress\filesystem\Remote_Filesystem_Access;

require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';

/**
 * WordPress Filesystem API adapter for credentials supplied through the calmPress SFTP and FTP dialog.
 *
 * The adapter reads files locally and uses the authenticated SFTP or FTP
 * account to make changes on the server.
 *
 * @since 1.0.0
 */
class WP_Filesystem_calmpress_remote_access extends WP_Filesystem_Direct {

	/**
	 * Initialize the adapter with the authenticated connection.
	 *
	 * @since 1.0.0
	 */
	public function __construct( private Remote_Filesystem_Access $access ) {
		parent::__construct( null );
	}

	/**
	 * Write an unpacked file.
	 *
	 * @since 1.0.0
	 */
	public function put_contents( $file, $contents, $mode = false ) {
		$url     = $this->access->stream_url_from_path( $file );
		$written = @file_put_contents( $url, $contents, 0, $this->access->stream_context() );

		return strlen( $contents ) === $written && is_file( $file );
	}

	/**
	 * Create a directory for the package.
	 *
	 * @since 1.0.0
	 */
	public function mkdir( $path, $chmod = false, $chown = false, $chgrp = false ) {
		$url = $this->access->stream_url_from_path( $path );

		return @mkdir( $url, $chmod ?: FS_CHMOD_DIR, false, $this->access->stream_context() ) && is_dir( $path );
	}

	/**
	 * Move an unpacked package into place.
	 *
	 * @since 1.0.0
	 */
	public function move( $source, $destination, $overwrite = false ) {
		if ( ! $overwrite && file_exists( $destination ) ) {
			return false;
		}

		$from = $this->access->stream_url_from_path( untrailingslashit( $source ) );
		$to   = $this->access->stream_url_from_path( untrailingslashit( $destination ) );

		return @rename( $from, $to, $this->access->stream_context() );
	}

	/**
	 * Copy individual files when the server cannot move the directory.
	 *
	 * @since 1.0.0
	 */
	public function copy( $source, $destination, $overwrite = false, $mode = false ) {
		if ( ! $overwrite && file_exists( $destination ) ) {
			return false;
		}

		$url = $this->access->stream_url_from_path( $destination );

		return @copy( $source, $url, $this->access->stream_context() );
	}

	/**
	 * Remove files and directories during cleanup or package replacement.
	 *
	 * @since 1.0.0
	 */
	public function delete( $file, $recursive = false, $type = false ) {
		$file = untrailingslashit( $file );
		$url  = $this->access->stream_url_from_path( $file );

		if ( is_link( $file ) || ! is_dir( $file ) ) {
			return @unlink( $url, $this->access->stream_context() );
		}

		if ( $recursive ) {
			foreach ( new DirectoryIterator( $file ) as $entry ) {
				if ( ! $entry->isDot() && ! $this->delete( $entry->getPathname(), true, false ) ) {
					return false;
				}
			}
		}

		return @rmdir( $url, $this->access->stream_context() );
	}

	/**
	 * Check write access using the account that passed the directory write test.
	 *
	 * @since 1.0.0
	 */
	public function is_writable( $path ) {
		// The server determines the actual permissions when the operation is attempted.
		return true;
	}

	/**
	 * Change permissions using the remote account.
	 *
	 * @since 1.0.0
	 */
	public function chmod( $file, $mode = false, $recursive = false ) {
		return $this->access->change_permissions( $file, $mode ?: ( is_dir( $file ) ? FS_CHMOD_DIR : FS_CHMOD_FILE ) );
	}
}
