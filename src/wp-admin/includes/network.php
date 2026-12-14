<?php
/**
 * WordPress Network Administration API.
 *
 * @package WordPress
 * @subpackage Administration
 * @since 4.4.0
 */

/**
 * Check for an existing network.
 *
 * @since 3.0.0
 *
 * @global wpdb $wpdb WordPress database abstraction object.
 *
 * @return string|false Base domain if network exists, otherwise false.
 */
function network_domain_check() {
	global $wpdb;

	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->site ) ) ) ) {
		return $wpdb->get_var( "SELECT domain FROM $wpdb->site ORDER BY id ASC LIMIT 1" );
	}

	return false;
}

/**
 * Allow subdomain installation
 *
 * @since 3.0.0
 * @return bool Whether subdomain installation is allowed
 */
function allow_subdomain_install() {
	$home   = get_option( 'home' );
	$domain = parse_url( $home, PHP_URL_HOST );
	if ( parse_url( $home, PHP_URL_PATH ) || 'localhost' === $domain || preg_match( '|^[0-9]+\.[0-9]+\.[0-9]+\.[0-9]+$|', $domain ) ) {
		return false;
	}

	return true;
}

/**
 * Allow subdirectory installation.
 *
 * @since 3.0.0
 *
 * @global wpdb $wpdb WordPress database abstraction object.
 *
 * @return bool Whether subdirectory installation is allowed
 */
function allow_subdirectory_install() {
	global $wpdb;

	/**
	 * Filters whether to enable the subdirectory installation feature in Multisite.
	 *
	 * @since 3.0.0
	 *
	 * @param bool $allow Whether to enable the subdirectory installation feature in Multisite.
	 *                    Default false.
	 */
	if ( apply_filters( 'allow_subdirectory_install', false ) ) {
		return true;
	}

	if ( defined( 'ALLOW_SUBDIRECTORY_INSTALL' ) && ALLOW_SUBDIRECTORY_INSTALL ) {
		return true;
	}

	$post = $wpdb->get_row( "SELECT ID FROM $wpdb->posts WHERE post_date < DATE_SUB(NOW(), INTERVAL 1 MONTH) AND post_status = 'publish'" );
	if ( empty( $post ) ) {
		return true;
	}

	return false;
}

/**
 * Get base domain of network.
 *
 * @since 3.0.0
 * @return string Base domain.
 */
function get_clean_basedomain() {
	$existing_domain = network_domain_check();
	if ( $existing_domain ) {
		return $existing_domain;
	}
	$domain = preg_replace( '|https?://|', '', get_option( 'home' ) );
	$slash  = strpos( $domain, '/' );
	if ( $slash ) {
		$domain = substr( $domain, 0, $slash );
	}
	return $domain;
}

/**
 * Replace the standalone placeholder in the wp-config.php network settings section.
 *
 * @since calmPress 1.0.0
 *
 * @param string $contents Current wp-config.php contents.
 * @param string $settings Network constants as PHP statements.
 *
 * @return string Updated file contents.
 *
 * @throws UnexpectedValueException If the file has no unique network settings placeholder.
 */
function network_conversion_config_contents( #[\SensitiveParameter] string $contents, string $settings ): string {
	$updated = preg_replace_callback(
		'/^\/\* Network settings \*\/(\r?\n)\/\/ None\.(?=\r?$)/m',
		static fn ( array $match ): string => '/* Network settings */' . $match[1] . str_replace( "\n", $match[1], rtrim( $settings, "\n" ) ),
		$contents,
		-1,
		$count
	);

	if ( 1 !== $count ) {
		throw new UnexpectedValueException( 'The network settings placeholder could not be found in wp-config.php.' );
	}

	return $updated;
}

/**
 * Convert the standalone site while maintenance mode blocks new requests.
 *
 * @since calmPress 1.0.0
 *
 * @param \calmpress\filesystem\Filesystem_Access $access Filesystem access for the maintenance and configuration files.
 * @param string                                  $config_file Absolute path to wp-config.php.
 * @param string                                  $site_name Name of the network.
 * @param bool                                    $subdomain_install Whether to use subdomains.
 *
 * @return true|WP_Error Whether conversion completed, or the reason it failed.
 */
function convert_standalone_site_to_network( \calmpress\filesystem\Filesystem_Access $access, string $config_file, string $site_name, bool $subdomain_install ): true|WP_Error {
	$config_lock = new \calmpress\filesystem\Path_Lock( $config_file );
	$maintenance = ABSPATH . '.maintenance';

	require_once ABSPATH . 'wp-admin/includes/install-utilities.php';

	$domain       = get_clean_basedomain();
	$path         = wp_parse_url( trailingslashit( get_option( 'home' ) ), PHP_URL_PATH );
	$install_type = $subdomain_install ? 'network_subdomain' : 'network_subdirectory';
	$contents     = file_get_contents( $config_file );

	try {
		$config = network_conversion_config_contents( $contents, installation_network_settings( $install_type, $domain, $path ) );
	} catch ( UnexpectedValueException ) {
		return new WP_Error( 'network_config_placeholder_missing', __( 'The network settings placeholder could not be found in wp-config.php.' ) );
	}

	$wp_config = new \calmpress\wp_config\wp_config( $config_file );

	try {
		$user_settings = $wp_config->user_section_in_file();
	} catch ( \calmpress\filesystem\Marker_File_Exception ) {
		$user_settings = '';
	}

	$administrator = wp_get_current_user();

	// Set the initial super admin and carry the active configuration into the network settings.
	$set_conversion_network_meta = static function ( array $meta ) use ( $administrator, $user_settings ): array {
		$meta['site_admins']            = [ $administrator->user_login ];
		$meta['wp_config_user_section'] = $user_settings;

		return $meta;
	};

	// The conversion writes the network's .htaccess after the database is ready.
	$skip_htaccess_flush = static fn (): bool => false;

	try {
		$maintenance_url = $access->stream_url_from_path( $maintenance );
		$context         = $access->stream_context();
		\calmpress\filesystem\Utils::write_file( $access, $maintenance, '<?php $upgrading = ' . time() . ';', 0644 );
		clearstatcache( true, $maintenance );

		if ( ! wp_is_maintenance_mode() ) {
			@unlink( $maintenance_url, $context );

			return new WP_Error( 'network_maintenance_inactive', __( 'The site could not be put into maintenance mode.' ) );
		}
	} catch ( RuntimeException ) {
		return new WP_Error( 'network_maintenance_write_failed', __( 'The .maintenance file could not be created.' ) );
	}

	try {
		add_filter( 'populate_network_meta', $set_conversion_network_meta );
		add_filter( 'flush_rewrite_rules_hard', $skip_htaccess_flush );

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		install_network();
		$result = populate_network( 1, $domain, $administrator->user_email, $site_name, $path, $subdomain_install );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		write_network_conversion_files( $access, $config_file, $config, $install_type, $path );

		delete_option( 'wp_config_user_section' );
		delete_option( 'htaccess_user_section' );
	} catch ( \calmpress\filesystem\Filesystem_Access_Exception $error ) {
		return $error->to_wp_error();
	} catch ( RuntimeException ) {
		return new WP_Error( 'network_conversion_failed', __( 'The network conversion could not be completed.' ) );
	} finally {
		remove_filter( 'flush_rewrite_rules_hard', $skip_htaccess_flush );
		remove_filter( 'populate_network_meta', $set_conversion_network_meta );

		try {
			$maintenance_removed = @unlink( $maintenance_url, $context );
		} catch ( RuntimeException ) {
			$maintenance_removed = false;
		}
	}

	if ( ! $maintenance_removed ) {
		return new WP_Error( 'network_maintenance_delete_failed', __( 'The site could not exit maintenance mode. The .maintenance file in the installation directory needs to be removed manually.' ) );
	}

	return true;
}

/**
 * Write the web server rules and activate the network in wp-config.php.
 *
 * @since calmPress 1.0.0
 *
 * @param \calmpress\filesystem\Filesystem_Access $access Filesystem access used to replace the files.
 * @param string $config_file Absolute path to wp-config.php.
 * @param string $config Prepared wp-config.php contents.
 * @param string $install_type Type of network created during conversion.
 * @param string $path Network URL path.
 *
 * @throws RuntimeException If either configuration file cannot be updated.
 */
function write_network_conversion_files( \calmpress\filesystem\Filesystem_Access $access, string $config_file, #[\SensitiveParameter] string $config, string $install_type, string $path ): void {
	if ( is_apache() ) {
		$htaccess      = ABSPATH . '.htaccess';
		$htaccess_lock = new \calmpress\filesystem\Path_Lock( $htaccess );

		$protection = \calmpress\webservers\Htaccess::rewrite_protection( $path, 'network_subdirectory' === $install_type );
		$routing    = 'network_subdomain' === $install_type ? \calmpress\webservers\Htaccess::network_subdomain_rewrite_rules() : \calmpress\webservers\Htaccess::network_subdirectory_rewrite_rules( $path );
		$rules      = \calmpress\webservers\Htaccess::generate_based_on_template( $protection, $routing );
		$updated    = \calmpress\webservers\Htaccess::contents_with_wordpress_rules( $rules );

		$permissions = @fileperms( $htaccess );
		$permissions = false === $permissions ? 0644 : $permissions & 0777;
		\calmpress\filesystem\Utils::write_file( $access, $htaccess, $updated, $permissions );
	}

	// Publish wp-config.php last because it enables the network on the next request.
	$permissions = @fileperms( $config_file );
	$permissions = false === $permissions ? 0644 : $permissions & 0777;
	\calmpress\filesystem\Utils::write_file( $access, $config_file, $config, $permissions );

	// Regenerate cached routes in the network context.
	delete_option( 'rewrite_rules' );
}

/**
 * Prints step 1 for Network installation process.
 *
 * @todo Realistically, step 1 should be a welcome screen explaining what a Network is and such.
 *       Navigating to Tools > Network should not be a sudden "Welcome to a new install process!
 *       Fill this out and click here." See also contextual help todo.
 *
 * @since 3.0.0
 * @since calmPress 1.0.0 Offers subdirectory conversion regardless of the age of published content.
 *
 * @param false|WP_Error $errors Optional. Error object. Default false.
 */
function network_step1( $errors = false ) {

	if ( defined( 'DO_NOT_UPGRADE_GLOBAL_TABLES' ) ) {
		$cannot_define_constant_message  = '<strong>' . __( 'Error:' ) . '</strong> ';
		$cannot_define_constant_message .= sprintf(
			/* translators: %s: DO_NOT_UPGRADE_GLOBAL_TABLES */
			__( 'The constant %s cannot be defined when creating a network.' ),
			'<code>DO_NOT_UPGRADE_GLOBAL_TABLES</code>'
		);

		wp_admin_notice(
			$cannot_define_constant_message,
			array(
				'additional_classes' => array( 'error' ),
			)
		);

		echo '</div>';
		require_once ABSPATH . 'wp-admin/admin-footer.php';
		die();
	}

	$active_plugins = get_option( 'active_plugins' );
	if ( ! empty( $active_plugins ) ) {
		wp_admin_notice(
			'<strong>' . __( 'Warning:' ) . '</strong> ' . sprintf(
				/* translators: %s: URL to Plugins screen. */
				__( 'Please <a href="%s">deactivate your plugins</a> before enabling the Network feature.' ),
				admin_url( 'plugins.php?plugin_status=active' )
			),
			array( 'type' => 'warning' )
		);
		echo '<p>' . __( 'Once the network is created, you may reactivate your plugins.' ) . '</p>';
		echo '</div>';
		require_once ABSPATH . 'wp-admin/admin-footer.php';
		die();
	}

	// Strip standard port from hostname.
	$hostname = preg_replace( '/(?::80|:443)$/', '', get_clean_basedomain() );

	echo '<form method="post">';

	wp_nonce_field( 'install-network-1' );

	$error_codes = array();
	if ( is_wp_error( $errors ) ) {
		$network_created_error_message = '<p><strong>' . __( 'Error:' ) . '</strong> ' . __( 'The network could not be created.' ) . '</p>';
		foreach ( $errors->get_error_messages() as $error ) {
			$network_created_error_message .= '<p>' . esc_html( $error ) . '</p>';
		}
		wp_admin_notice(
			$network_created_error_message,
			array(
				'additional_classes' => array( 'error' ),
				'paragraph_wrap'     => false,
			)
		);
		$error_codes = $errors->get_error_codes();
	}

	if ( ! empty( $_POST['sitename'] ) && ! in_array( 'empty_sitename', $error_codes, true ) ) {
		$site_name = $_POST['sitename'];
	} else {
		/* translators: %s: Default network title. */
		$site_name = sprintf( __( '%s Sites' ), get_option( 'blogname' ) );
	}

	?>
	<p><?php _e( 'Welcome to the Network installation process!' ); ?></p>
	<p><strong><?php esc_html_e( 'Converting this site to a network is a one-way change.' ); ?></strong> <?php esc_html_e( 'Back up your site files and database before continuing so you can restore the standalone site if needed.' ); ?></p>
	<p><?php esc_html_e( 'calmPress will update the configuration files when it creates the network.' ); ?></p>
	<p><?php esc_html_e( 'You will become the network administrator. You can add more network administrators later.' ); ?></p>
	<?php

	if ( is_apache() && '' !== trim( (string) get_option( 'htaccess_user_section' ) ) ) {
		?>
		<p><?php esc_html_e( 'If you saved custom .htaccess rules in calmPress, the conversion will remove them.' ); ?></p>
		<?php
	}

	$subdomain_install = ! empty( $_POST['subdomain_install'] );

	if ( is_nginx() ) {
		?>
		<p><?php esc_html_e( 'Nginx needs to be configured to route requests for every site in the network to this calmPress installation.' ); ?></p>
		<?php
	}

	if ( allow_subdomain_install() ) {
		?>
		<p><?php esc_html_e( 'For a subdomain network, a wildcard DNS record can point all subdomains to your server. You can also set up DNS for each subdomain separately.' ); ?></p>
		<p><?php esc_html_e( 'The web server must route requests for each subdomain to this calmPress installation. HTTPS requires a wildcard certificate that covers the network\'s subdomains or a certificate for each subdomain.' ); ?></p>
		<h3><?php esc_html_e( 'Addresses of Sites in your Network' ); ?></h3>
		<p><?php _e( 'Please choose whether you would like sites in your calmPress network to use sub-domains or sub-directories.' ); ?>
			<strong><?php _e( 'You cannot change this later.' ); ?></strong></p>
		<table class="form-table" role="presentation">
			<tr>
				<th><label><input type="radio" name="subdomain_install" value="0"<?php checked( ! $subdomain_install ); ?> /> <?php _e( 'Sub-directories' ); ?></label></th>
				<td>
				<?php
				printf(
					/* translators: 1: Host name. */
					_x( 'like <code>%1$s/site1</code> and <code>%1$s/site2</code>', 'subdirectory examples' ),
					$hostname
				);
				?>
				</td>
			</tr>
			<tr>
				<th><label><input type="radio" name="subdomain_install" value="1"<?php checked( $subdomain_install ); ?> /> <?php _e( 'Sub-domains' ); ?></label></th>
				<td>
				<?php
				printf(
					/* translators: 1: Host name. */
					_x( 'like <code>site1.%1$s</code> and <code>site2.%1$s</code>', 'subdomain examples' ),
					$hostname
				);
				?>
				</td>
			</tr>
		</table>

		<?php
	}

	?>
		<h3><?php esc_html_e( 'Network Details' ); ?></h3>
		<table class="form-table" role="presentation">
		<?php
		if ( ! allow_subdomain_install() ) {
			?>
			<tr>
				<th scope="row"><?php esc_html_e( 'Subdirectory Installation' ); ?></th>
				<td><?php esc_html_e( 'This site can only be converted to a subdirectory network.' ); ?></td>
			</tr>
			<?php
		}
		?>
			<tr>
				<th scope="row"><?php esc_html_e( 'Server Address' ); ?></th>
				<td>
					<?php
					printf(
						/* translators: %s: Host name. */
						esc_html__( 'The internet address of your network will be %s.' ),
						'<code>' . esc_html( $hostname ) . '</code>'
					);
					?>
				</td>
			</tr>
			<tr>
				<th scope='row'><label for="sitename"><?php esc_html_e( 'Network Title' ); ?></label></th>
				<td>
					<input name='sitename' id='sitename' type='text' size='45' value='<?php echo esc_attr( $site_name ); ?>' />
					<p class="description">
						<?php _e( 'What would you like to call your network?' ); ?>
					</p>
				</td>
			</tr>
		</table>
		<?php submit_button( __( 'Upgrade to Network' ), 'primary', 'submit' ); ?>
	</form>
	<?php
}
