<?php
/**
 * Network .htaccess Settings Administration Screen.
 *
 * @package calmPress
 */

declare(strict_types=1);

namespace calmpress\admin\network\htaccess;

use calmpress\webservers\Htaccess;

/** WordPress Administration Bootstrap */
require_once __DIR__ . '/admin.php';

if ( ! is_super_admin() ) {
	wp_die( esc_html__( 'Sorry, you are not allowed to manage .htaccess for this installation.' ), '', [ 'response' => 403 ] );
}

if ( ! is_apache() ) {
	wp_die( esc_html__( 'Sorry, you are not using an apache web server.' ) );
}

$title       = __( '.htaccess Settings' );
$parent_file = 'settings.php';
$options_url = network_admin_url( 'options.php' );

$file_path = ABSPATH . '.htaccess';

$user_rules = get_site_option( 'htaccess_user_section', '' );

$expected_rules  = Htaccess::expected_wordpress_block();
$update_required = ! marker_section_matches( $file_path, 'WordPress', $expected_rules );

add_settings_section(
	'calm-htaccess-user-section',
	__( 'Custom rules' ),
	'',
	'htaccess'
);

add_settings_field(
	'calm-htaccess-user-section-rules',
	__( 'Rules' ),
	static function () use ( $user_rules ) {
		rules_input( $user_rules );
	},
	'htaccess',
	'calm-htaccess-user-section',
	[ 'label_for' => 'calm-htaccess-user-section-rules' ]
);

/**
 * Output the textarea in which the user rules can be edited.
 *
 * @since 1.0.0
 *
 * @param string $user_rules Administrator-supplied directives.
 */
function rules_input( string $user_rules ) {
	?>
	<textarea class="large-text" name="htaccess_user_section" id="calm-htaccess-user-section-rules" rows="6"><?php echo esc_textarea( $user_rules ); ?></textarea>
	<p class="description">
		<?php
		printf(
			/* translators: 1: .htaccess, 2: .htaccess section indicator */
			esc_html__( 'These rules are going to be saved in the %1$s file in a section marked like %2$s' ),
			'<code>.htaccess</code>',
			'<code># BEGIN User ... # END User</code>'
		);
		?>
	</p>
	<?php
}

/**
 * An handler for when saving the rules in to the .htaccess file fails. Responsible
 * to give the user a proper notification.
 *
 * @since 1.0.0
 *
 * @param string|null $message Failure reason, or null to use the last PHP error.
 */
function save_fail_notice( ?string $message = null ) {
	$message ??= \calmpress\utils\last_error_message();
	if ( '' === trim( $message ) ) {
		$message = __( 'The server did not report a reason for the failure.' );
	}

	// Add admin notice that will report the error to the user.
	add_action(
		'all_admin_notices',
		static function () use ( $message ) {
			?>
			<div class="notice notice-error">
				<p>
				<?php
				printf(
				/* translators: 1: Name of the .htaccess file, 2: Failure reason. */
					esc_html__( 'Failed updating the %1$s file. %2$s' ),
					'<code>.htaccess</code>',
					'<br><blockquote>' . esc_html( $message ) . '</blockquote>'
				);
				?>
				</p>
			</div>
			<?php
		},
		9,
		1
	);
}

/**
 * Reports validation problems with connection credentials.
 *
 * @since 1.0.0
 *
 * @param \WP_Error $errors Credential validation errors.
 */
function validation_error_notice( \WP_Error $errors ) {
	// Add admin notice that will report the error to the user.
	add_action(
		'all_admin_notices',
		function () use ( $errors ) {
			?>
			<div class="notice notice-error">
				<p>
				<?php
				esc_html_e( 'The connection credentials have the following problems:' );
				foreach ( $errors->get_error_messages() as $error ) {
					echo '<br />' . esc_html( $error );
				}
				?>
				</p>
			</div>
			<?php
		},
		9,
		1
	);
}

$wordpress_preview     = '';
$wordpress_credentials = [];
$htaccess_saved        = false;

if ( $update_required ) {
	if ( isset( $_POST['calm_htaccess_wordpress_ftp_nonce'] ) ) {
		check_admin_referer( 'calm_htaccess_wordpress_ftp', 'calm_htaccess_wordpress_ftp_nonce' );

		$wordpress_credentials = wp_unslash( $_POST );

		try {
			$access = \calmpress\filesystem\Filesystem_Access_Over_FTP_Or_SFTP::writable_directory_access( $wordpress_credentials, ABSPATH );

			if ( is_wp_error( $access ) ) {
				validation_error_notice( $access );
			} else {
				Htaccess::update( $access );
				$htaccess_saved = true;
			}
		} catch ( \calmpress\filesystem\Marker_File_Exception | \calmpress\filesystem\Filesystem_Access_Exception $error ) {
			save_fail_notice( $error->to_wp_error()->get_error_message() );
		} catch ( \RuntimeException $error ) {
			$failure = new \calmpress\filesystem\File_Write_Exception( $file_path, \calmpress\filesystem\File_Write_Exception::WRITE_FAILED, $error->getMessage() );
			save_fail_notice( $failure->getMessage() );
		}
	} else {
		try {
			Htaccess::update( new \calmpress\filesystem\Local_Filesystem_Access() );
			$htaccess_saved = true;
		} catch ( \RuntimeException ) {
			$htaccess_saved = false;
		}
	}

	$update_required = ! $htaccess_saved;

	if ( $update_required ) {
		$wordpress_preview = Htaccess::contents_with_wordpress_rules( $expected_rules );
	}
}

if ( $update_required ) {
	wp_enqueue_script( 'clipboard' );
	wp_add_inline_script(
		'clipboard',
		"new ClipboardJS( '.calm-htaccess-copy', {
			target: function ( button ) {
				const rules = document.querySelector( button.dataset.clipboardTarget );
				rules.focus();
				return rules;
			}
		} ).on( 'success', function ( event ) {
			const status = event.trigger.nextElementSibling;
			status.textContent = status.dataset.copied;
			event.clearSelection();
		} );"
	);
}

require ABSPATH . 'wp-admin/admin-header.php';

?>
<div class="wrap">
	<h1><?php echo esc_html( $title ); ?></h1>
	<p><?php esc_html_e( 'These rules apply to every site in this installation.' ); ?></p>

	<?php
	if ( $htaccess_saved ) {
		wp_admin_notice( esc_html__( 'The .htaccess file was updated.' ), [ 'type' => 'success' ] );
	}
	?>
	<?php settings_errors(); ?>
	<?php if ( $update_required ) { ?>
		<h2><?php esc_html_e( 'Configuration update' ); ?></h2>
		<p><?php esc_html_e( 'Supply FTP or SFTP credentials to update .htaccess.' ); ?></p>
		<?php echo \calmpress\filesystem\Filesystem_Access_Over_FTP_Or_SFTP::form( $wordpress_credentials, 'calm_htaccess_wordpress_ftp', __( 'Update .htaccess' ), '' ); ?>
		<h3 id="calm-htaccess-rules-heading"><?php esc_html_e( '.htaccess rules to apply' ); ?></h3>
		<p><?php esc_html_e( 'To update the file manually, replace its contents with the rules below.' ); ?></p>
		<p><textarea id="calm-htaccess-rules" aria-labelledby="calm-htaccess-rules-heading" rows="8" class="large-text readonly" onclick="this.select()" readonly="readonly"><?php echo esc_textarea( $wordpress_preview ); ?></textarea></p>
		<p>
			<button type="button" class="button calm-htaccess-copy" data-clipboard-target="#calm-htaccess-rules"><?php esc_html_e( 'Copy rules' ); ?></button>
			<span role="status" data-copied="<?php esc_attr_e( 'Copied!' ); ?>"></span>
		</p>
	<?php } else { ?>
		<form method="post" action="<?php echo esc_url( $options_url ); ?>" novalidate="novalidate">
			<?php
			settings_fields( 'htaccess' );
			do_settings_sections( 'htaccess' );
			submit_button();
			?>
		</form>
	<?php } ?>
</div>

<?php
require ABSPATH . 'wp-admin/admin-footer.php';
