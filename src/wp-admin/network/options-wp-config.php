<?php
/**
 * Network wp-config.php Settings Administration Screen.
 *
 * @package calmPress
 */

declare(strict_types=1);

namespace calmpress\admin\network\wp_config;

use calmpress\admin\Configuration_File_Update_Form;
use calmpress\filesystem\Marker_File_Exception;

/** WordPress Administration Bootstrap */
require_once __DIR__ . '/admin.php';

if ( ! current_user_can( 'manage_network_options' ) ) {
	wp_die( esc_html__( 'Sorry, you are not allowed to manage wp-config.php for this installation.' ), '', [ 'response' => 403 ] );
}

$title       = __( 'wp-config.php Additional Settings' );
$parent_file = 'settings.php';
$options_url = network_admin_url( 'options.php' );

add_settings_section(
	'calm-wp-config-user-section',
	__( 'User section' ),
	'',
	'wp-config'
);

$wp_config       = \calmpress\wp_config\wp_config::current_wp_config();
$settings        = get_site_option( 'wp_config_user_section' );
$settings_errors = get_settings_errors( 'wp-config' );
$update_required = false;

$editor_settings = '';

try {
	$editor_settings = false === $settings ? $wp_config->user_section_in_file() : $settings;
} catch ( Marker_File_Exception $error ) {
	Configuration_File_Update_Form::file_update_failed( 'wp-config.php', $error->to_wp_error()->get_error_message() );
}

if ( $settings_errors ) {
	$failed_submission_key = get_current_user_id() . '_save_network_failure_' . get_current_network_id() . '_wp-config';
	$failed_submission     = get_transient( $failed_submission_key );

	if ( is_string( $failed_submission['wp_config_user_section'] ?? null ) ) {
		$editor_settings = $failed_submission['wp_config_user_section'];
		delete_transient( $failed_submission_key );
	}
}

add_settings_field(
	'calm-wp-config-user-section-code',
	__( 'Code' ),
	__NAMESPACE__ . '\code_input',
	'wp-config',
	'calm-wp-config-user-section',
	[
		'label_for' => 'calm-wp-config-user-section-code',
		'code'      => $editor_settings,
	]
);

/**
 * Output the textarea in which the user code can be edited.
 *
 * @since 1.0.0
 *
 * @param array $args Field arguments containing the code to display.
 */
function code_input( array $args ): void {
	?>
	<textarea class="large-text" name="wp_config_user_section" id="calm-wp-config-user-section-code" rows="6"><?php echo esc_textarea( $args['code'] ); ?></textarea>
	<p class="description">
		<?php
		printf(
			/* translators: 1: wp-config.php, 2: wp-config.php section indicator */
			esc_html__( 'This code is going to be saved in the %1$s file in a section marked like %2$s' ),
			'<code>wp-config.php</code>',
			'<code>// BEGIN User ... // END User</code>'
		);
		?>
	</p>
	<p class="description">
		<?php
		printf(
			/* translators: 1: br, 2: common usage explenation, 3: concrete example */
			esc_html__( 'You can add and modify defines like %1$s %2$s %1$s for example to activate caching you can add %1$s %3$s  %1$s You can also add  "//" style comments after the defines or on separate line and empty lines' ),
			'<br />',
			"<code>define('setting_name', setting_value);</code>",
			"<code>define('WP_CACHE', true);</code>"
		);
		?>
	</p>
	<?php
}

if ( false !== $settings && ! $settings_errors ) {
	if ( \calmpress\wp_config\wp_config::user_settings_are_valid( $settings ) ) {
		try {
			$update_required = ! $wp_config->user_section_matches( $settings );
		} catch ( Marker_File_Exception $error ) {
			Configuration_File_Update_Form::file_update_failed( 'wp-config.php', $error->to_wp_error()->get_error_message() );
		}
	} else {
		Configuration_File_Update_Form::file_update_failed( 'wp-config.php', __( 'The wp-config.php User settings contain an invalid line.' ) );
	}
}

$saved                    = false;
$credential_initial_state = null;
$manual_contents          = null;

if ( $update_required ) {
	if ( 'POST' === $_SERVER['REQUEST_METHOD'] ) {
		check_admin_referer( 'calm_wp_config_ftp', 'calm_wp_config_ftp_nonce' );

		$credential_initial_state = wp_unslash( $_POST );
		$saved = Configuration_File_Update_Form::save_with_credentials(
			$wp_config->filename(),
			$credential_initial_state,
			static function ( \calmpress\filesystem\Filesystem_Access $access ) use ( $wp_config, $settings ): void {
				$wp_config->save_user_section_to_file( $settings, $access );
			}
		);
	} else {
		try {
			$wp_config->save_user_section_to_file( $settings, new \calmpress\filesystem\Local_Filesystem_Access() );
			$saved = true;
		} catch ( \RuntimeException ) {
			$saved = false;
		}
	}

	if ( ! $saved ) {
		try {
			$manual_contents = $wp_config->expected_file_content( $settings );
		} catch ( \calmpress\filesystem\Marker_File_Exception $error ) {
			if ( null === $credential_initial_state ) {
				Configuration_File_Update_Form::file_update_failed( 'wp-config.php', $error->to_wp_error()->get_error_message() );
			}
		}
	}

	if ( null !== $manual_contents && null === $credential_initial_state ) {
		add_action(
			'network_admin_notices',
			static function () {
				wp_admin_notice(
					sprintf(
						/* translators: 1: The wp-config.php file name, 2: Opening link to connection credentials form, 3: Closing link. */
						esc_html__( 'Could not update %1$s. Please provide %2$sFTP or SFTP credentials%3$s to update the file.' ),
						'<code>wp-config.php</code>',
						'<a href="#connection-credentials">',
						'</a>'
					),
					[
						'type'        => 'error',
						'dismissible' => true,
					]
				);
			}
		);
	}

	if ( $saved ) {
		add_action(
			'network_admin_notices',
			static function () {
				wp_admin_notice(
					sprintf(
						/* translators: 1: The wp-config.php file name */
						esc_html__( 'The %1$s file was updated.' ),
						'<code>wp-config.php</code>'
					),
					[
						'type'        => 'success',
						'dismissible' => true,
					]
				);
			}
		);
	}
}

require ABSPATH . 'wp-admin/admin-header.php';

?>
<div class="wrap">
	<h1><?php echo esc_html( $title ); ?></h1>
	<p><?php esc_html_e( 'These settings apply to every site in this installation.' ); ?></p>
	<?php settings_errors(); ?>
	<form method="post" action="<?php echo esc_url( $options_url ); ?>" novalidate="novalidate">
		<?php
		settings_fields( 'wp-config' );
		do_settings_sections( 'wp-config' );
		submit_button();
		?>
	</form>
	<?php
	if ( $update_required && ! $saved ) {
		$form_title = __( 'Update wp-config.php' );
		Configuration_File_Update_Form::print_html(
			esc_html( $form_title ),
			esc_html__( 'Supply FTP or SFTP credentials to update wp-config.php.' ),
			$wp_config->filename(),
			$credential_initial_state ?? [],
			'calm_wp_config_ftp',
			$form_title,
			$manual_contents
		);
	}
	?>
</div>

<?php
require ABSPATH . 'wp-admin/admin-footer.php';
