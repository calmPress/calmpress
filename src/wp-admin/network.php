<?php
/**
 * Network installation administration panel.
 *
 * Converts a standalone calmPress site to a network.
 *
 * @since 3.0.0
 * @since calmPress 1.0.0 Redirects existing networks to the Network Dashboard.
 *
 * @package WordPress
 * @subpackage Administration
 */

use calmpress\filesystem\Filesystem_Access_Over_FTP_Or_SFTP;
use calmpress\filesystem\Local_Filesystem_Access;

define( 'WP_INSTALLING_NETWORK', true );

/** WordPress Administration Bootstrap */
require_once __DIR__ . '/admin.php';

if ( ! current_user_can( 'setup_network' ) ) {
	wp_die( __( 'Sorry, you are not allowed to manage options for this site.' ) );
}

if ( is_multisite() ) {
	wp_redirect( network_admin_url() );
	exit;
}

require_once __DIR__ . '/includes/network.php';

// We need to create references to ms global tables to enable Network.
foreach ( $wpdb->tables( 'ms_global' ) as $table => $prefixed_table ) {
	$wpdb->$table = $prefixed_table;
}

// Used in the HTML title tag.
$title                 = __( 'Create a Network of calmPress Sites' );
$parent_file           = 'tools.php';
$setup_result          = false;
$show_credentials      = false;
$submitted_credentials = false;
$credentials           = [];
$site_name             = '';
$subdomain_install     = false;

if ( 'POST' === $_SERVER['REQUEST_METHOD'] ) {
	$submitted_credentials = isset( $_POST['calm_network_files_nonce'] );

	if ( $submitted_credentials ) {
		check_admin_referer( 'calm_network_files', 'calm_network_files_nonce' );
		$credentials = wp_unslash( $_POST );
	} else {
		check_admin_referer( 'install-network-1' );
	}

	$site_name         = trim( wp_unslash( $_POST['sitename'] ) );
	$subdomain_install = allow_subdomain_install() && ! empty( $_POST['subdomain_install'] );
	$config_file       = \calmpress\wp_config\wp_config::current_wp_config()->filename();
	$config_directory  = dirname( $config_file );

	if ( '' === $site_name ) {
		$setup_result = new WP_Error( 'empty_sitename', __( 'The network name cannot be empty.' ) );
	} elseif ( $submitted_credentials ) {
		$access = Filesystem_Access_Over_FTP_Or_SFTP::writable_directory_access( $credentials, $config_directory );

		if ( is_wp_error( $access ) ) {
			$setup_result     = $access;
			$show_credentials = true;
		} else {
			$setup_result = convert_standalone_site_to_network( $access, $config_file, $site_name, $subdomain_install );
		}
	} elseif ( ! wp_is_writable( $config_directory ) ) {
		$show_credentials = true;
	} else {
		$setup_result = convert_standalone_site_to_network( new Local_Filesystem_Access(), $config_file, $site_name, $subdomain_install );
	}

	if ( true === $setup_result ) {
		wp_safe_redirect( wp_login_url( admin_url( 'network/' ) ) );
		exit;
	}

	if ( is_wp_error( $setup_result ) && 'network_maintenance_write_failed' === $setup_result->get_error_code() ) {
		$show_credentials = true;
	}
}

require_once ABSPATH . 'wp-admin/admin-header.php';
?>
<div class="wrap">
<h1><?php echo esc_html( $title ); ?></h1>

<?php
if ( $show_credentials ) {

	if ( $submitted_credentials && is_wp_error( $setup_result ) ) {
		wp_admin_notice( implode( '<br>', array_map( 'esc_html', $setup_result->get_error_messages() ) ), [ 'type' => 'error' ] );
	}

	?>
	<h2><?php esc_html_e( 'FTP or SFTP Credentials' ); ?></h2>
	<p><?php esc_html_e( 'Supply FTP or SFTP credentials so calmPress can write the files needed to convert this site to a network.' ); ?></p>
	<?php
	unset( $credentials['calm_ftp_password'], $credentials['calm_sftp_password'], $credentials['calm_sftp_private_key_text'], $credentials['calm_sftp_passphrase'] );

	$form   = Filesystem_Access_Over_FTP_Or_SFTP::form( $credentials, 'calm_network_files', __( 'Continue' ), '' );
	$fields = '<input type="hidden" name="sitename" value="' . esc_attr( $site_name ) . '">';
	$fields .= '<input type="hidden" name="subdomain_install" value="' . ( $subdomain_install ? '1' : '0' ) . '">';
	echo str_replace( '</form>', $fields . '</form>', $form );
} else {
	network_step1( $setup_result );
}
?>
</div>

<?php require_once ABSPATH . 'wp-admin/admin-footer.php'; ?>
