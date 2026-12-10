<?php
/**
 * Build Network Administration Menu.
 *
 * @package WordPress
 * @subpackage Multisite
 * @since 3.1.0
 */

// Don't load directly.
if ( ! defined( 'ABSPATH' ) ) {
	die( '-1' );
}

/* translators: Network menu item. */
$menu[2] = array( __( 'Dashboard' ), 'manage_network', 'index.php', '', 'menu-top menu-top-first menu-icon-dashboard', 'menu-dashboard', 'dashicons-dashboard' );

$submenu['index.php'][0] = array( __( 'Home' ), 'read', 'index.php' );

if ( current_user_can( 'update_core' ) ) {
	$cap = 'update_core';
} elseif ( current_user_can( 'update_plugins' ) ) {
	$cap = 'update_plugins';
} elseif ( current_user_can( 'update_themes' ) ) {
	$cap = 'update_themes';
} else {
	$cap = 'update_languages';
}

$update_data = wp_get_update_data();
if ( $update_data['counts']['total'] ) {
	$submenu['index.php'][10] = array(
		sprintf(
			/* translators: %s: Number of available updates. */
			__( 'Updates %s' ),
			sprintf(
				'<span class="update-plugins count-%s"><span class="update-count">%s</span></span>',
				$update_data['counts']['total'],
				number_format_i18n( $update_data['counts']['total'] )
			)
		),
		$cap,
		'update-core.php',
	);
} else {
	$submenu['index.php'][10] = array( __( 'Updates' ), $cap, 'update-core.php' );
}

unset( $cap );

$submenu['index.php'][15] = array( __( 'Upgrade Network' ), 'upgrade_network', 'upgrade.php' );

$menu[4] = array( '', 'read', 'separator1', '', 'wp-menu-separator' );

/* translators: Sites menu item. */
$menu[5]                  = array( __( 'Sites' ), 'manage_sites', 'sites.php', '', 'menu-top menu-icon-site', 'menu-site', 'dashicons-admin-multisite' );
$submenu['sites.php'][5]  = array( __( 'All Sites' ), 'manage_sites', 'sites.php' );
$submenu['sites.php'][10] = array( __( 'Add Site' ), 'create_sites', 'site-new.php' );

if ( '/' === get_network()->path ) {
	$submenu['sites.php'][15] = [ __( 'Add Site on a Separate Domain' ), 'create_sites', 'site-new.php?type=separate-domain' ];
}

$menu[10]                 = array( __( 'Users' ), 'manage_network_users', 'users.php', '', 'menu-top menu-icon-users', 'menu-users', 'dashicons-admin-users' );
$submenu['users.php'][5]  = array( __( 'All Users' ), 'manage_network_users', 'users.php' );
$submenu['users.php'][10] = array( __( 'Add User' ), 'create_users', 'user-new.php' );

// Menu for when a network administrator is viewing a specific user.
if ( isset( $_GET['user_id'] ) && is_string( $_GET['user_id'] ) && $_GET['user_id'] == (int) $_GET['user_id'] && 0 < (int) $_GET['user_id'] ) {
	$edited_user = get_userdata( (int) $_GET['user_id'] );
	if ( $edited_user && current_user_can( 'manage_network_users' ) && get_network()->has_user( $edited_user ) ) {
		/* translators: %s: User display name. */
		$menu[12] = array( sprintf( __( 'User: %s' ), $edited_user->display_name ), 'manage_network_users', 'network-edited-user', '', 'menu-top menu-icon-users', 'menu-network-edited-user', 'dashicons-admin-users' );
		$submenu['network-edited-user'][5]  = array( __( 'Account' ), 'manage_network_users', 'user-edit.php?user_id=' . $edited_user->ID );
		$submenu['network-edited-user'][10] = array( __( 'Sites' ), 'manage_network_users', 'user-sites.php?user_id=' . $edited_user->ID );
	}
}

if ( current_user_can( 'update_themes' ) && $update_data['counts']['themes'] ) {
	$menu[15] = array(
		sprintf(
			/* translators: %s: Number of available theme updates. */
			__( 'Themes %s' ),
			sprintf(
				'<span class="update-plugins count-%s"><span class="theme-count">%s</span></span>',
				$update_data['counts']['themes'],
				number_format_i18n( $update_data['counts']['themes'] )
			)
		),
		'manage_network_themes',
		'themes.php',
		'',
		'menu-top menu-icon-appearance',
		'menu-appearance',
		'dashicons-admin-appearance',
	);
} else {
	$menu[15] = array( __( 'Themes' ), 'manage_network_themes', 'themes.php', '', 'menu-top menu-icon-appearance', 'menu-appearance', 'dashicons-admin-appearance' );
}
$submenu['themes.php'][5]  = array( __( 'Installed Themes' ), 'manage_network_themes', 'themes.php' );
$submenu['themes.php'][10] = array( __( 'Add Theme' ), 'install_themes', 'theme-install.php' );

if ( current_user_can( 'update_plugins' ) && $update_data['counts']['plugins'] ) {
	$menu[20] = array(
		sprintf(
			/* translators: %s: Number of available plugin updates. */
			__( 'Plugins %s' ),
			sprintf(
				'<span class="update-plugins count-%s"><span class="plugin-count">%s</span></span>',
				$update_data['counts']['plugins'],
				number_format_i18n( $update_data['counts']['plugins'] )
			)
		),
		'manage_network_plugins',
		'plugins.php',
		'',
		'menu-top menu-icon-plugins',
		'menu-plugins',
		'dashicons-admin-plugins',
	);
} else {
	$menu[20] = array( __( 'Plugins' ), 'manage_network_plugins', 'plugins.php', '', 'menu-top menu-icon-plugins', 'menu-plugins', 'dashicons-admin-plugins' );
}
$submenu['plugins.php'][5]  = array( __( 'Installed Plugins' ), 'manage_network_plugins', 'plugins.php' );
$submenu['plugins.php'][10] = array( __( 'Add Plugin' ), 'install_plugins', 'plugin-install.php' );

$menu[25] = array( __( 'Settings' ), 'manage_network_options', 'settings.php', '', 'menu-top menu-icon-settings', 'menu-settings', 'dashicons-admin-settings' );
$submenu['settings.php'][5]  = array( __( 'Network' ), 'manage_network_options', 'settings.php' );

if ( is_apache() && is_super_admin() ) {
	$submenu['settings.php'][8] = [ __( '.htaccess' ), 'manage_network_options', 'options-htaccess.php' ];
}

$submenu['settings.php'][9]  = [ __( 'wp-config.php' ), 'manage_network_options', 'options-wp-config.php' ];
$submenu['settings.php'][7]  = array( __( 'Identity' ), 'manage_network_options', 'identity.php' );
$submenu['settings.php'][15] = array( __( 'Email Delivery' ), 'manage_network_options', 'options-email.php' );
$submenu['settings.php'][20] = array( __( 'Notifications' ), 'manage_network_options', 'options-notifications.php' );
if ( defined( 'MULTISITE' ) && defined( 'WP_ALLOW_MULTISITE' ) && WP_ALLOW_MULTISITE ) {
	$submenu['settings.php'][10] = array( __( 'Network Setup' ), 'setup_network', 'setup.php' );
}

$menu[30] = array( __( 'Tools' ), 'tools_menu', 'tools.php', '', 'menu-top menu-icon-tools', 'menu-tools', 'dashicons-admin-tools' );
$submenu['tools.php'][5] = array( __( 'Test Email Delivery' ), 'manage_network_options', 'test-email-delivery.php' );

unset( $update_data );

$menu[90]                  = array( __( 'My Profile' ), 'exist', 'profile.php', '', 'menu-top menu-icon-users', 'menu-users', 'dashicons-admin-users' );
$submenu['profile.php'][5]  = array( __( 'Account' ), 'exist', 'profile.php' );
$submenu['profile.php'][10] = array( __( 'Sites' ), 'exist', 'profile-sites.php' );
$submenu['profile.php'][20] = array( __( 'Device Login' ), 'exist', 'webauthn.php' );
if ( wp_is_application_passwords_available_for_user( get_current_user_id() ) ) {
	$submenu['profile.php'][50] = array( __( 'Application Passwords' ), 'exist', 'application-passwords.php' );
}

$menu[99] = array( '', 'exist', 'separator-last', '', 'wp-menu-separator' );

require_once ABSPATH . 'wp-admin/includes/menu.php';
