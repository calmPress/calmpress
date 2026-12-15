<?php
/**
 * Implementation of admin notices.
 *
 * @package calmPress
 * @since 1.0.0
 */

declare(strict_types=1);

namespace calmpress\admin;

use calmpress\webservers\Htaccess;

/**
 * Utility class to group admin notices related code.
 *
 * @since 1.0.0
 */
class Admin_Notices {

	/**
	 * Show an admin error when .htaccess rules need updating.
	 *
	 * @since 1.0.0
	 */
	public static function htaccess_update_nag() {
		if ( ! is_super_admin() || ! is_apache() ) {
			return;
		}

		require_once ABSPATH . 'wp-admin/includes/misc.php';

		$file_path      = get_home_path() . '.htaccess';
		$expected_rules = Htaccess::expected_wordpress_block();

		if ( marker_section_matches( $file_path, 'WordPress', $expected_rules ) ) {
			return;
		}

		$message = sprintf(
			/* translators: %s: The file name. */
			esc_html__( 'The rules in %s differ from the configuration calmPress generates for this installation.' ),
			'<code>.htaccess</code>'
		);

		$screen             = get_current_screen();
		$on_htaccess_screen = $screen && in_array( $screen->id, [ 'options-htaccess', 'options-htaccess-network' ], true );

		if ( ! $on_htaccess_screen ) {
			$url      = is_multisite() ? network_admin_url( 'options-htaccess.php' ) : admin_url( 'options-htaccess.php' );
			$message .= ' ' . sprintf(
				/* translators: 1: Opening link to .htaccess settings, 2: Closing link. */
				esc_html__( 'Update the file on the %1$s.htaccess settings page%2$s.' ),
				'<a href="' . esc_url( $url ) . '">',
				'</a>'
			);
		}

		wp_admin_notice( $message, [ 'type' => 'error' ] );
	}

	/**
	 * Output an wp-config.php needs to be resaved admin notice when the content of
	 * the User section of the wp-config.php file is not the same as the one
	 * calculated in code.
	 *
	 * @since 1.0.0
	 */
	public static function wp_config_update_nag() {

		$nag        = false;
		$can_manage = is_multisite() ? current_user_can( 'manage_network_options' ) : is_super_admin();

		if ( $can_manage ) {
			$wp_config = \calmpress\wp_config\wp_config::current_wp_config();

			$settings  = is_multisite() ? get_site_option( 'wp_config_user_section' ) : get_option( 'wp_config_user_section', '' );

			if ( false === $settings ) {
				return;
			}

			try {
				$nag = ! $wp_config->user_section_matches( $settings );
			} catch ( \calmpress\filesystem\Marker_File_Exception ) {
				// The configuration settings screen reports invalid User markers.
				return;
			}
		}

		if ( $nag ) {
			$msg = sprintf(
				/* translators: 1: The file name, 2: the section name */
				esc_html__( 'The %1$s file contain different settings in its %2$s section than what it should have.' ),
				'<code>wp-config.php</code>',
				'<code>User</code>'
			);
			$screen = get_current_screen();

			if ( $screen && ! in_array( $screen->id, [ 'options-wp-config', 'options-wp-config-network' ], true ) ) {
				$url = is_multisite() ? network_admin_url( 'options-wp-config.php' ) : admin_url( 'options-wp-config.php' );
				$msg .= '<br>' . sprintf(
					/* translators: 1: The file name, 2: The URL of the permalink setting page */
					esc_html__( 'You can fix the %1$s file by going to the %2$swp-config.php settings page%3$s and update the file from there.' ),
					'<code>wp-config.php</code>',
					'<a href="' . esc_url( $url ) . '">',
					'</a>'
				);
			}
			echo "<div class='notice notice-error'><p>$msg</p></div>";
		}
	}

	/**
	 * Output an "Maintenance mode is active" admin notice when maintenance mode is active.
	 *
	 * The notice is displayed only to users which can deactivate maintenance mode.
	 *
	 * @since 1.0.0
	 */
	public static function maintenance_mode_active_nag() {
		if ( ! current_user_can( 'maintenance_mode' ) ) {
			return;
		}

		$nag = false;

		if ( \calmpress\calmpress\Maintenance_Mode::is_active() ) {
			$nag = true;
		}

		if ( $nag ) {
			$screen = get_current_screen();
			if ( $screen && ( 'maintenance-mode' !== $screen->id ) ) {
				$msg = sprintf(
					/* translators: 1: Openning link to Maintenance mode page, 2: Closing </a> */
					esc_html__( 'The site is in maintenance mode. You can deactivate it in the %1$sMaintenance mode page%2$s.' ),
					'<a href="' . esc_url( admin_url( 'maintenance-mode.php' ) ) . '">',
					'</a>'
				);
				echo "<div class='notice notice-error'><p>$msg</p></div>";
			}
		}
	}

	/**
	 * Suggest admins to switch to editor or author role or dedicated user if they are
	 * creating new content.
	 *
	 * @since 1.0.0
	 */
	public static function suggest_reduce_admin_role() {

		$screen = get_current_screen();

		// Check if on new post page as admin.
		if ( 'post' === $screen->base && 'add' === $screen->action && current_user_can( 'administrator' ) ) {
			// Give notice if role is not already switched.
			$user = wp_get_current_user();
			if ( '' === $user->mocked_role() ) {
				$profile_url = is_multisite() ? admin_url( 'site-profile.php' ) : admin_url( 'user-edit.php' );
				$msg = sprintf(
					/* translators: 1: Openning link to profile page, 2: Closing </a> */
					esc_html__( 'It seems like you are using the administrator user to create content. You should probably create a dediated user for that, alternatively to reduce the admin clutter you can make your account to behave like editor or author in your %1$sprofile settings page%2$s.' ),
					'<a href="' . esc_url( $profile_url . '#mock-role-wrap' ) . '">',
					'</a>'
				);
				echo "<div class='notice notice-warning is-dismissible'><p>$msg</p></div>";
			}
		}

	}

	/**
	 * Notify admin when opcache miss rate is too high (above 5%) after a statistically meaningful
	 * amount of hits (10k).
	 *
	 * @since 1.0.0
	 */
	public static function opcache_miss_rate() {

		$screen = get_current_screen();
		if ( $screen && ( 'opcache' !== $screen->id ) ) {
			if ( current_user_can( 'manage_server' ) && \calmpress\opcache\Opcache::api_is_available() ) {
				$opcache = new \calmpress\opcache\Opcache();
				$stats   = $opcache->stats();
				if ( 5.0 < $stats->miss_rate() && 10000 < $stats->hits() ) {
					$msg = sprintf(
						/* translators: 1: Openning link to opcache page, 2: Closing </a> */
						esc_html__( 'The Opcode Cache has a poor performance, you should look for the reason in the %1$sOpcode Cache page%2$s and notify your server`s administrator.' ),
						'<a href="' . esc_url( admin_url( 'opcache.php' ) ) . '">',
						'</a>'
					);
					echo "<div class='notice notice-error'><p>$msg</p></div>";
				}
			}
		}
	}

	/**
	 * Notify installer when his email address requires verification.
	 *
	 * @since 1.0.0
	 */
	public static function notify_installer_email_verification(): void {
		global $pagenow;

		$user = wp_get_current_user();
		if ( get_user_meta( $user->ID, 'installer_verify_email', true ) ) {
			// Show message when user is not on his profile page, prompting him to 
			// go there.
			if ( $pagenow !== 'user-edit.php' ) {
				$msg = sprintf(
					/* translators: 1: Openning link to user's profile page, 2: Closing </a> */
					esc_html__( 'You need to verify the email address you used when installing calmPress. You can do this from your %1$sprofile page%2$s.' ),
					'<a href="' . esc_url( admin_url( 'user-edit.php' ) ) . '">',
					'</a>'
				);
				echo "<div class='notice notice-info'><p>$msg</p></div>";
			}
		}
	}

	/**
	 * Suggest the webauthn management page when it seem like user had tried to use it to login
	 * and failed.
	 * 
	 * webauthn_attempted cookie is supposed to be set at the login page when wbeauthn authentication
	 * had started but the user aborted or fail authenticating with it.
	 *
	 * @since 1.0.0
	 */
	public static function suggest_webauthn_management(): void {

		if ( empty( $_COOKIE['webauthn_attempted'] ) ) {
			return;
		}

		setcookie( 'webauthn_attempted', '', time() - 3600, '/' );

		$msg = sprintf(
					/* translators: 1: Openning link to user's webauthn management page, 2: Closing </a> */
					esc_html__( 'Looking to log in with this device? You can set it up in your %1$sDevice Login page%2$s.' ),
					'<a href="' . esc_url( admin_url( 'webauthn.php' ) ) . '">',
					'</a>'
				);

		echo '<div class="notice notice-info is-dismissible"><p>' . $msg . '</p></div>';
	}
}
