<?php
/**
 * Administration API: Validation hooks for screens using the settings API
 *
 * @package calmpress
 * @since 1.0.0
 */

declare(strict_types=1);

namespace calmpress\admin_settings;

// Validate values submitted at the email delivery options page.
add_filter(
	'check_input_errors_email_delivery',
	/**
	 * Add WP_Error for the cases of empty host name when setting SMTP gateway
	 * and sender email address which is not a valid address.
	 * 
	 * For a network site, there is nothing to validate unless user is allowed to set gateway related settings.
	 * 
	 * @since 1.0.0
	 * 
	 * @param \WP_Error $errors  The currently collected errors.
	 * @param array     $options The options subbmitted to the page where the key is the submitted
	 *                           option name (calm_email_delivery) and the value is the various values
	 *                           submitted for it in the input fields.
	 * 
	 * @return \WP_Error $errors to which new errors might have been added. 
	 */
	function ( \WP_Error $errors, $options ): \WP_Error {

		// Nothing to do if site admin can not set gateway related setting.
		if ( ! array_key_exists( 'network_override', $options ) )  {
			return $errors;
		}

		// Check host if getway type is SMTP.
		if ( $options['calm_email_delivery']['type'] === 'smtp' ) {
			if ( empty( $options['calm_email_delivery']['host'] ) ) {
				$errors->add( 'empty_host', __( 'Host has to be specified' ) );
			}
		}

		// Check that sender email address is valid email.
		if ( ! is_email( $options['calm_email_delivery']['from_email'] ) ) {
			$errors->add( 'invalid_sender_email', __( 'Default sender email address is not a valid email address' ) );
		}

		return $errors;
	},
	10,
	2
);

// Validate values submitted at the email delivery options page.
add_filter(
	'check_network_input_errors_email_delivery',
	/**
	 * Add WP_Error for the cases of empty host name when setting SMTP gateway
	 * and sender email address which is not a valid address.
	 * 
	 * @since 1.0.0
	 * 
	 * @param \WP_Error $errors  The currently collected errors.
	 * @param array     $options The options subbmitted to the page where the key is the submitted
	 *                           option name (calm_email_delivery) and the value is the various values
	 *                           submitted for it in the input fields.
	 * 
	 * @return \WP_Error $errors to which new errors might have been added. 
	 */
	function ( \WP_Error $errors, $options ): \WP_Error {

		// Check host if getway type is SMTP.
		if ( $options['calm_email_delivery']['type'] === 'smtp' ) {
			if ( empty( $options['calm_email_delivery']['host'] ) ) {
				$errors->add( 'empty_host', __( 'Host has to be specified' ) );
			}
		}

		// Check that sender email address is valid email.
		if ( ! is_email( $options['calm_email_delivery']['from_email'] ) ) {
			$errors->add( 'invalid_sender_email', __( 'Default sender email address is not a valid email address' ) );
		}

		return $errors;
	},
	10,
	2
);

/**
 * Validates that an option value identifies an image attachment.
 *
 * @since 1.0.0
 *
 * @param \WP_Error $errors        The currently collected errors.
 * @param int       $value         The option value to validate.
 * @param string    $error_message The message to add when the value is invalid.
 *
 * @return void
 */
function validate_image_attachment_option_value( \WP_Error $errors, int $value, string $error_message ): void {
	if ( ( 0 !== $value ) && ( ! wp_attachment_is_image( $value ) ) ) {
		$errors->add( 'invalid_image_attachment', $error_message );
	}
}

// Validate values submitted at the General settings page.
add_filter(
	'check_input_errors_general',
	/**
	 * Validates image attachment options submitted from General Settings.
	 *
	 * @since 1.0.0
	 *
	 * @param \WP_Error $errors  The currently collected errors.
	 * @param array     $options Submitted option values keyed by option name.
	 *
	 * @return \WP_Error The errors collected while validating the options.
	 */
	function ( \WP_Error $errors, array $options ): \WP_Error {
		validate_image_attachment_option_value(
			$errors,
			(int) $options['custom_logo'],
			__( 'The selected logo must be an image. Please select an image file.' )
		);
		validate_image_attachment_option_value(
			$errors,
			(int) $options['site_icon'],
			__( 'The selected Site Icon must be an image. Please select an image file.' )
		);

		return $errors;
	},
	10,
	2
);

// Validate values submitted at the Network Identity settings page.
add_filter(
	'check_network_input_errors_identity',
	/**
	 * Validates image attachment options submitted from Network Identity Settings.
	 *
	 * @since 1.0.0
	 *
	 * @param \WP_Error $errors  The currently collected errors.
	 * @param array     $options Submitted option values keyed by option name.
	 *
	 * @return \WP_Error The errors collected while validating the options.
	 */
	function ( \WP_Error $errors, array $options ): \WP_Error {
		/*
		 * Validate selected network-owned media as images before saving their IDs.
		 *
		 * Network-owned media is stored in the network main site.
		 */
		switch_to_blog( get_main_site_id() );

		validate_image_attachment_option_value(
			$errors,
			(int) $options['site_icon'],
			__( 'The selected Site Icon must be an image. Please select an image file.' )
		);
		validate_image_attachment_option_value(
			$errors,
			(int) $options['custom_logo'],
			__( 'The selected logo must be an image. Please select an image file.' )
		);

		restore_current_blog();

		return $errors;
	},
	10,
	2
);

/**
 * Validate custom .htaccess rules saved by the standalone or network settings form.
 *
 * @since 1.0.0
 *
 * @param \WP_Error $errors  Settings validation errors.
 * @param array     $options Submitted options and their values.
 *
 * @return \WP_Error Settings validation errors.
 *
 * @throws \UnexpectedValueException If the custom rules field is missing or is not a string.
 */
function validate_htaccess_settings( \WP_Error $errors, array $options ): \WP_Error {
	if ( ! array_key_exists( 'htaccess_user_section', $options ) || ! is_string( $options['htaccess_user_section'] ) ) {
		throw new \UnexpectedValueException( 'The .htaccess settings submission requires a string for htaccess_user_section.' );
	}

	$user_rules = $options['htaccess_user_section'];

	// Reject lines that could be mistaken for section markers when reading .htaccess.
	if ( preg_match( '/(*ANYCRLF)^\h*(# (?:BEGIN|END) (?:WordPress|User))\h*$/m', $user_rules, $matches ) ) {
		$errors->add(
			'htaccess_reserved_marker',
			sprintf(
				/* translators: %s: Reserved .htaccess section marker. */
				__( 'The custom rules contain the reserved .htaccess section marker “%s”.' ),
				$matches[1]
			)
		);
	}

	return $errors;
}

add_filter( 'check_input_errors_htaccess', __NAMESPACE__ . '\validate_htaccess_settings', 10, 2 );
add_filter( 'check_network_input_errors_htaccess', __NAMESPACE__ . '\validate_htaccess_settings', 10, 2 );

/**
 * Validate the wp-config.php User settings before saving them.
 *
 * @since 1.0.0
 *
 * @param \WP_Error $errors  Settings validation errors.
 * @param array     $options Submitted options and their values.
 *
 * @return \WP_Error Settings validation errors.
 *
 * @throws \UnexpectedValueException If the settings field is missing or is not a string.
 */
function validate_wp_config_settings( \WP_Error $errors, array $options ): \WP_Error {
	// Check that the submission contains the field in the format the form sends.
	if ( ! isset( $options['wp_config_user_section'] ) || ! is_string( $options['wp_config_user_section'] ) ) {
		throw new \UnexpectedValueException( 'The wp-config.php settings submission requires a string for wp_config_user_section.' );
	}

	// Check the submitted directives before the Settings API saves the option.
	if ( ! \calmpress\wp_config\wp_config::user_settings_are_valid( $options['wp_config_user_section'] ) ) {
		$errors->add( 'wp_config_invalid_settings', __( 'The wp-config.php User settings contain an invalid line.' ) );
	}

	return $errors;
}

add_filter( 'check_input_errors_wp-config', __NAMESPACE__ . '\validate_wp_config_settings', 10, 2 );
add_filter( 'check_network_input_errors_wp-config', __NAMESPACE__ . '\validate_wp_config_settings', 10, 2 );
