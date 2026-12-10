<?php
/**
 * Admin form for updating a configuration file.
 *
 * @package calmPress
 * @since 1.0.0
 */

declare(strict_types=1);

namespace calmpress\admin;

use calmpress\filesystem\File_Write_Exception;
use calmpress\filesystem\Filesystem_Access_Exception;
use calmpress\filesystem\Filesystem_Access_Over_FTP;
use calmpress\filesystem\Filesystem_Access_Over_FTP_Or_SFTP;
use calmpress\filesystem\Filesystem_Access_Over_SFTP;
use calmpress\filesystem\FTP_Credentials_Parameters;
use calmpress\filesystem\Marker_File_Exception;

/**
 * An FTP/SFTP form and copyable replacement contents for a configuration file.
 *
 * @since 1.0.0
 */
class Configuration_File_Update_Form {

	/**
	 * Save a configuration file using submitted FTP/SFTP credentials.
	 *
	 * @since 1.0.0
	 *
	 * @param string     $filename    Absolute path of the configuration file.
	 * @param array      $credentials Verified, unslashed form fields.
	 * @param callable   $write_file  Writer accepting a Filesystem_Access object and throwing on failure.
	 *
	 * @return bool Whether the file was saved.
	 */
	public static function save_with_credentials( string $filename, #[\SensitiveParameter] array $credentials, callable $write_file ): bool {
		try {
			$parameters = Filesystem_Access_Over_FTP_Or_SFTP::parse_parameters( $credentials );

			if ( is_wp_error( $parameters ) ) {
				self::credential_validation_failed( $parameters );
				return false;
			}

			$access = $parameters instanceof FTP_Credentials_Parameters
				? new Filesystem_Access_Over_FTP( $parameters )
				: new Filesystem_Access_Over_SFTP( $parameters );

			$write_file( $access );
			return true;
		} catch ( \DomainException $error ) {
			self::file_update_failed( basename( $filename ), $error->getMessage() );
			return false;
		} catch ( \RuntimeException $error ) {
			if ( ! $error instanceof Marker_File_Exception && ! $error instanceof Filesystem_Access_Exception ) {
				$error = new File_Write_Exception( $filename, File_Write_Exception::WRITE_FAILED, $error->getMessage() );
			}

			self::file_update_failed( basename( $filename ), $error->to_wp_error()->get_error_message() );
			return false;
		}
	}

	/**
	 * Print the credentials form and the full file contents for a manual update.
	 *
	 * @since 1.0.0
	 *
	 * @param string $escaped_title       HTML-escaped heading above the FTP/SFTP form.
	 * @param string $escaped_description HTML-escaped text introducing the FTP/SFTP form.
	 * @param string $filename            Path of the file to update.
	 * @param array  $credentials         Initial values for the FTP/SFTP form.
	 * @param string $nonce_name          Nonce action and prefix for its field name.
	 * @param string $submit_label        Label for the FTP/SFTP form's submit button.
	 * @param string|null $contents       Full replacement file contents, if available.
	 */
	public static function print_html(
		string $escaped_title,
		string $escaped_description,
		string $filename,
		array $credentials,
		string $nonce_name,
		string $submit_label,
		#[\SensitiveParameter] ?string $contents
	): void {
		?>
		<h2 id="connection-credentials"><?php echo $escaped_title; ?></h2>
		<p><?php echo $escaped_description; ?></p>
		<?php echo Filesystem_Access_Over_FTP_Or_SFTP::form( $credentials, $nonce_name, $submit_label, '' ); ?>
		<?php
		if ( null === $contents ) {
			return;
		}

		wp_enqueue_script( 'clipboard' );
		wp_add_inline_script(
			'clipboard',
			"new ClipboardJS( '.calm-configuration-file-copy', {
				target: function ( button ) {
					const contents_element = document.querySelector( button.dataset.clipboardTarget );
					contents_element.focus();
					return contents_element;
				}
			} ).on( 'success', function ( event ) {
				const status_element = event.trigger.nextElementSibling;
				status_element.textContent = status_element.dataset.copied;
				event.clearSelection();
			} );"
		);

		?>
		<h2 id="calm-configuration-file-contents-heading"><?php esc_html_e( 'File contents to apply' ); ?></h2>
		<p>
			<?php
			printf(
				/* translators: %s: Path to the configuration file. */
				esc_html__( 'To update the file manually, replace the contents of %s with the text below.' ),
				'<code>' . esc_html( $filename ) . '</code>'
			);
			?>
		</p>
		<p><textarea id="calm-configuration-file-contents" aria-labelledby="calm-configuration-file-contents-heading" rows="8" class="large-text readonly" onclick="this.select()" readonly><?php echo esc_textarea( $contents ); ?></textarea></p>
		<p>
			<button type="button" class="button calm-configuration-file-copy" data-clipboard-target="#calm-configuration-file-contents"><?php esc_html_e( 'Copy' ); ?></button>
			<span role="status" data-copied="<?php esc_attr_e( 'Copied!' ); ?>"></span>
		</p>
		<?php
	}

	/**
	 * Queue the reason a configuration file could not be updated.
	 *
	 * @since 1.0.0
	 *
	 * @param string $filename File name shown in the notice.
	 * @param string $reason Reason reported by the file operation.
	 */
	public static function file_update_failed( string $filename, string $reason ): void {
		if ( '' === trim( $reason ) ) {
			$reason = __( 'The server did not report a reason for the failure.' );
		}

		$message = sprintf(
			/* translators: 1: Name of the configuration file, 2: Failure reason. */
			esc_html__( 'Failed updating the %1$s file. %2$s' ),
			'<code>' . esc_html( $filename ) . '</code>',
			'<br>' . esc_html( $reason )
		);

		self::queue_error_notice( $message );
	}

	/**
	 * Queue the errors found in submitted FTP/SFTP credentials.
	 *
	 * @since 1.0.0
	 *
	 * @param \WP_Error $errors Credential validation errors.
	 */
	public static function credential_validation_failed( \WP_Error $errors ): void {
		$message = esc_html__( 'The connection credentials have the following problems:' );

		foreach ( $errors->get_error_messages() as $error ) {
			$message .= '<br>' . esc_html( $error );
		}

		self::queue_error_notice( $message );
	}

	/**
	 * Queue an error for the current admin screen.
	 *
	 * @since 1.0.0
	 *
	 * @param string $message Escaped notice text and markup.
	 */
	private static function queue_error_notice( string $message ): void {
		$hook = is_network_admin() ? 'all_admin_notices' : 'admin_notices';

		add_action(
			$hook,
			static function () use ( $message ) {
				wp_admin_notice( $message, [ 'type' => 'error' ] );
			},
			9
		);
	}
}
