<?php
/**
 * Add Site Administration Screen
 *
 * @package WordPress
 * @subpackage Multisite
 * @since 3.1.0
 */

/** Load WordPress Administration Bootstrap */
require_once __DIR__ . '/admin.php';

/** WordPress Translation Installation API */
require_once ABSPATH . 'wp-admin/includes/translation-install.php';

/**
 * Create a site from the Add Site submission and redirect after success.
 *
 * @since calmPress 1.0.0
 *
 * @param bool $is_mapped_domain Whether to create the site on a mapped domain.
 *
 * @return WP_Error Error encountered during site creation.
 *
 * @throws UnexpectedValueException If the submission has missing or malformed fields.
 */
function add_site_from_submitted_form( bool $is_mapped_domain ): WP_Error {
	global $wpdb;

	check_admin_referer( 'add-blog', '_wpnonce_add-blog' );

	$blog = $_POST['blog'] ?? null;

	if ( ! is_array( $blog ) ) {
		throw new UnexpectedValueException( 'Add Site submission is missing the site fields.' );
	}

	foreach ( [ 'domain', 'title' ] as $field ) {
		if ( ! is_string( $blog[ $field ] ?? null ) ) {
			throw new UnexpectedValueException( "Add Site submission requires a string for the {$field} field." );
		}
	}

	$site_name = wp_unslash( trim( $blog['domain'] ) );
	$title     = $blog['title'];

	$meta = array(
		'public' => 1,
	);

	// Handle translation installation for the new site.
	if ( isset( $_POST['WPLANG'] ) ) {
		if ( '' === $_POST['WPLANG'] ) {
			$meta['WPLANG'] = ''; // en_US
		} elseif ( in_array( $_POST['WPLANG'], get_available_languages(), true ) ) {
			$meta['WPLANG'] = $_POST['WPLANG'];
		} elseif ( current_user_can( 'install_languages' ) && wp_can_install_language_pack() ) {
			$language = wp_download_language_pack( wp_unslash( $_POST['WPLANG'] ) );
			if ( $language ) {
				$meta['WPLANG'] = $language;
			}
		}
	}

	$network = get_network();

	if ( $is_mapped_domain ) {
		$newdomain = strtolower( trim( $site_name ) );
		$newdomain = preg_replace( '/^www\./', '', $newdomain );

		if ( ! filter_var( $newdomain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME ) ) {
			return new WP_Error( 'invalid_mapped_site_domain', __( 'The domain name is invalid.' ) );
		}

		if ( ! str_contains( $newdomain, '.' ) || str_ends_with( $newdomain, '.' ) || filter_var( $newdomain, FILTER_VALIDATE_IP ) ) {
			return new WP_Error( 'invalid_mapped_site_hostname', __( 'The address must be a domain name such as example.com.' ) );
		}

		// Compare against the network domain without its www. prefix so the check also catches sibling subdomains.
		$network_domain = strtolower( $network->domain );
		$network_domain = preg_replace( '/^www\./', '', $network_domain );

		if ( $newdomain === $network_domain || str_ends_with( $newdomain, '.' . $network_domain ) ) {
			return new WP_Error( 'mapped_site_domain_in_network', __( 'This domain is part of the network domain.' ) );
		}

		$path            = '/';
		$meta['home']    = 'https://' . $newdomain;
		$meta['siteurl'] = $meta['home'];

		// A request to this domain's root must identify one site across the installation.
		$existing_sites = get_sites(
			[
				'domain'                 => $newdomain,
				'path'                   => $path,
				'number'                 => 1,
				'fields'                 => 'ids',
				'update_site_meta_cache' => false,
			]
		);

		if ( $existing_sites ) {
			return new WP_Error( 'mapped_site_domain_in_use', __( 'A site with this address already exists.' ) );
		}
	} elseif ( is_subdomain_install() ) {
		if ( ! preg_match( '|^([a-zA-Z0-9-])+$|', $site_name ) ) {
			return new WP_Error( 'invalid_subdomain', __( 'The domain is invalid.' ) );
		}

		$site_name = strtolower( $site_name );
		$newdomain = $site_name . '.' . preg_replace( '|^www\.|', '', $network->domain );
		$path      = $network->path;
	} else {
		$newdomain = $network->domain;

		if ( '' === $site_name ) {
			return new WP_Error( 'empty_subdirectory_address', __( 'The directory name is empty.' ) );
		}

		// Find the first character that is neither a letter, a combining mark (such as an accent), a decimal digit, nor a hyphen.
		$match_result = preg_match( '/[^' . \calmpress\site\Utils::SITE_DIRECTORY_NAME_CHARACTERS . ']/u', $site_name, $matches );

		if ( false === $match_result ) {
			throw new UnexpectedValueException( 'Directory name validation failed: ' . preg_last_error_msg() );
		}

		// Report the first character that violates the directory name format.
		if ( 1 === $match_result ) {
			$character = $matches[0];

			if ( ' ' === $character ) {
				return new WP_Error( 'space_in_subdirectory_address', __( 'Spaces are not allowed in a directory name.' ) );
			}

			// Use a code point for whitespace and control characters so they can be identified in the notice.
			if ( preg_match( '/[\p{Z}\p{C}]/u', $character ) ) {
				$character = sprintf( 'U+%04X', mb_ord( $character, 'UTF-8' ) );
			}

			return new WP_Error(
				'invalid_subdirectory_address',
				sprintf(
					/* translators: %s: The first character, or its Unicode code point, that is not allowed in the directory name. */
					__( 'The character “%s” is not allowed in a directory name.' ),
					$character
				)
			);
		}

		$site_name = mb_strtolower( $site_name, 'UTF-8' );

		/*
		 * Apache can return 403 Forbidden before applying .htaccess rules if the site name
		 * exceeds the filesystem limit for a directory name.
		 *
		 * Use the usual filesystem limit of 255 bytes to keep site names a reasonable length on all web servers.
		 */
		if ( strlen( $site_name ) > 255 ) {
			return new WP_Error( 'directory_name_too_long', __( 'The directory name is too long.' ) );
		}

		$segment = rawurlencode( $site_name );
		$path    = $network->path . $segment . '/';

		if ( strlen( $path ) > \calmpress\site\Utils::MAX_PATH_LENGTH ) {
			return new WP_Error( 'site_address_too_long', __( 'The site address is too long.' ) );
		}

		if ( in_array( $site_name, get_subdirectory_reserved_names(), true ) ) {
			return new WP_Error( 'reserved_site_address', __( 'That directory name is reserved.' ) );
		}
	}

	if ( domain_exists( $newdomain, $path, (int) $network->id ) ) {
		return new WP_Error( 'site_already_exists', __( 'A site with this address already exists.' ) );
	}

	$creator_id     = get_current_user_id();
	$was_installing = wp_installing();
	$wpdb->hide_errors();
	$id = wpmu_create_blog( $newdomain, $path, $title, $creator_id, $meta, get_current_network_id() );
	$wpdb->show_errors();

	if ( is_wp_error( $id ) ) {
		wp_installing( $was_installing );
		return $id;
	}

	wp_redirect(
		add_query_arg(
			array(
				'update' => 'added',
				'id'     => $id,
			),
			$is_mapped_domain ? 'site-new.php?type=separate-domain' : 'site-new.php'
		)
	);
	exit;
}

if ( ! current_user_can( 'create_sites' ) ) {
	wp_die( __( 'You are not allowed to add sites to this network.' ), '', [ 'response' => 403 ] );
}

$is_mapped_domain = 'separate-domain' === ( $_GET['type'] ?? '' );

if ( $is_mapped_domain && '/' !== get_network()->path ) {
	wp_die( __( 'Adding a site on a separate domain is only available when the network is installed at the root of its domain.' ), '', [ 'response' => 403 ] );
}

$form_error   = null;
$form_url     = 'site-new.php?action=add-site';
$domain_value = '';
$title_value  = '';

if ( $is_mapped_domain ) {
	$form_url = add_query_arg( 'type', 'separate-domain', $form_url );
}

if ( isset( $_REQUEST['action'] ) && 'add-site' == $_REQUEST['action'] ) {
	$form_error = add_site_from_submitted_form( $is_mapped_domain );

	if ( $is_mapped_domain ) {
		$domain_value = wp_unslash( $_POST['blog']['domain'] );
		$title_value  = wp_unslash( $_POST['blog']['title'] );
	}
}

if ( null === $form_error && isset( $_GET['update'] ) ) {
	$messages = array();
	if ( 'added' === $_GET['update'] ) {
		$messages[] = sprintf(
			/* translators: 1: Dashboard URL, 2: Network admin edit URL. */
			__( 'Site added. <a href="%1$s">Visit Dashboard</a> or <a href="%2$s">Edit Site</a>' ),
			esc_url( get_admin_url( absint( $_GET['id'] ) ) ),
			network_admin_url( 'site-info.php?id=' . absint( $_GET['id'] ) )
		);
	}
}

// Used in the HTML title tag.
$title       = $is_mapped_domain ? __( 'Add Site on a Separate Domain' ) : __( 'Add Site' );
$parent_file = 'sites.php';

if ( $is_mapped_domain ) {
	$submenu_file = 'site-new.php?type=separate-domain';
}

wp_enqueue_script( 'calm-form-validate' );

require_once ABSPATH . 'wp-admin/admin-header.php';

?>

<div class="wrap">
<h1 id="add-new-site"><?php echo esc_html( $title ); ?></h1>
<?php
if ( is_wp_error( $form_error ) ) {
	wp_admin_notice( esc_html( $form_error->get_error_message() ), [ 'type' => 'error' ] );
}

if ( ! empty( $messages ) ) {
	$notice_args = array(
		'type'        => 'success',
		'dismissible' => true,
		'id'          => 'message',
	);

	foreach ( $messages as $msg ) {
		wp_admin_notice( $msg, $notice_args );
	}
}
?>
<?php if ( $is_mapped_domain ) { ?>
	<p><?php esc_html_e( 'Create a site on this network using a domain of its own.' ); ?></p>
	<p><?php esc_html_e( 'Visitors will see a site with its own domain. Users sign in on that domain with their network accounts, even if they are already signed in on another site in the network.' ); ?></p>
	<p><?php esc_html_e( 'The site stays in the network. It uses the themes and plugins the network makes available, and network super admins can manage it.' ); ?></p>
	<p id="site-address-desc"><?php esc_html_e( 'The web server must route requests for the domain to the same calmPress installation as the rest of the network and use an HTTPS certificate that covers the domain.' ); ?></p>
	<p><?php esc_html_e( 'You’ll be the site’s first administrator. If someone else will run the site, you can invite them to join it as an administrator.' ); ?></p>
<?php } elseif ( is_subdomain_install() ) { ?>
	<p><?php esc_html_e( 'Create a site on this network by giving it a subdomain.' ); ?></p>
	<p><?php esc_html_e( 'A wildcard DNS record is the recommended way to point the network’s subdomains to your server. If you can’t use a wildcard record, this subdomain needs its own DNS record pointing to your server.' ); ?></p>
	<p><?php esc_html_e( 'The web server must route requests to this calmPress installation. It can use a wildcard to handle all network subdomains or be configured for this subdomain by name. The HTTPS certificate must also cover the subdomain, either by name or with a wildcard.' ); ?></p>
	<p><?php esc_html_e( 'You’ll be the site’s first administrator, and network super admins can manage it too. If someone else will run the site, you can invite them to join it as an administrator.' ); ?></p>
<?php } else { ?>
	<p><?php esc_html_e( 'Create a site on this network by giving it a directory name. That name sets the site’s address, and the new site handles all pages under it.' ); ?></p>
	<p>
		<?php
		printf(
			/* translators: 1: Example site homepage URL. 2: Example page URL within that site. */
			esc_html__( 'For example, if you enter “news”, the new site’s homepage will be at %1$s. If you then create a page called “Local” from that site’s dashboard, it could be at %2$s.' ),
			esc_html( network_home_url( 'news/', 'https' ) ),
			esc_html( network_home_url( 'news/local/', 'https' ) )
		);
		?>
	</p>
	<p><?php esc_html_e( 'You’ll be the site’s first administrator, and network super admins can manage it too. If someone else will run the site, you can invite them to join it as an administrator.' ); ?></p>
<?php } ?>
<p><?php echo wp_required_field_message(); ?></p>
<form class="calm-validate" method="post" enctype="multipart/form-data" action="<?php echo esc_url( network_admin_url( $form_url ) ); ?>" novalidate="novalidate">
<?php wp_nonce_field( 'add-blog', '_wpnonce_add-blog' ); ?>
	<table class="form-table" role="presentation">
		<tr class="form-field form-required">
			<th scope="row">
				<label for="site-address">
					<?php
					echo $is_mapped_domain ? esc_html__( 'Domain name' ) : esc_html__( 'Site Address (URL)' );
					echo ' ' . wp_required_field_indicator();
					?>
				</label>
			</th>
			<td>
			<?php if ( $is_mapped_domain ) { ?>
				<span class="ltr" dir="ltr">https://</span><input name="blog[domain]" type="text" class="regular-text ltr" id="site-address" aria-describedby="site-address-desc site-address-warning" validate="nonempty" autocapitalize="none" autocorrect="off" value="<?php echo esc_attr( $domain_value ); ?>" required />
			<?php } elseif ( is_subdomain_install() ) { ?>
				<input name="blog[domain]" type="text" class="regular-text ltr" id="site-address" aria-describedby="site-address-desc site-address-warning" validate="nonempty" autocapitalize="none" autocorrect="off" required /><span class="no-break">.<?php echo preg_replace( '|^www\.|', '', get_network()->domain ); ?></span>
				<?php
				$address_description = __( 'Only lowercase letters (a-z), numbers, and hyphens are allowed.' );
			} else {
				echo get_network()->domain . get_network()->path
				?>
				<input name="blog[domain]" type="text" class="regular-text ltr" id="site-address" aria-describedby="site-address-desc site-address-warning" validate="nonempty" autocapitalize="none" autocorrect="off" required />
				<?php
				$address_description = __( 'The directory name can contain letters, combining marks (such as accents), digits, and hyphens.' );
			}

			if ( ! $is_mapped_domain ) {
				echo '<p class="description" id="site-address-desc">' . esc_html( $address_description ) . '</p>';
			}
			?>
			<p class="validate-failure-message" id="site-address-warning" aria-live="polite"><?php esc_html_e( 'Cannot be empty.' ); ?></p>
			</td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="site-title"><?php _e( 'Site Title' ); ?></label></th>
			<td><input name="blog[title]" type="text" class="regular-text" id="site-title" value="<?php echo esc_attr( $title_value ); ?>" /></td>
		</tr>
		<?php
		$languages    = get_available_languages();
		$translations = wp_get_available_translations();
		if ( ! empty( $languages ) || ! empty( $translations ) ) :
			?>
			<tr class="form-field form-required">
				<th scope="row"><label for="site-language"><?php _e( 'Site Language' ); ?></label></th>
				<td>
					<?php
					// Network default.
					$lang = get_site_option( 'WPLANG' );

					// Use English if the default isn't available.
					if ( ! in_array( $lang, $languages, true ) ) {
						$lang = '';
					}

					if ( $is_mapped_domain && is_wp_error( $form_error ) && is_string( $_POST['WPLANG'] ?? null ) ) {
						$lang = wp_unslash( $_POST['WPLANG'] );
					}

					wp_dropdown_languages(
						array(
							'name'                        => 'WPLANG',
							'id'                          => 'site-language',
							'selected'                    => $lang,
							'languages'                   => $languages,
							'translations'                => $translations,
							'show_available_translations' => current_user_can( 'install_languages' ) && wp_can_install_language_pack(),
						)
					);
					?>
				</td>
			</tr>
		<?php endif; // Languages. ?>
	</table>

	<?php
	/**
	 * Fires at the end of the new site form in network admin.
	 *
	 * @since 4.5.0
	 */
	do_action( 'network_site_new_form' );

	submit_button( __( 'Add Site' ), 'primary', 'add-site' );
	?>
	</form>
</div>
<?php
require_once ABSPATH . 'wp-admin/admin-footer.php';
