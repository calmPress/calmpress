<?php
/**
 * Filesystem access over SFTP.
 *
 * @package calmPress
 * @since 1.0.0
 */

declare(strict_types=1);

namespace calmpress\filesystem;

use phpseclib4\Crypt\Common\PrivateKey;
use phpseclib4\Crypt\PublicKeyLoader;
use phpseclib4\Exception\FileSystemException;
use phpseclib4\Exception\ServiceUnavailableException;
use phpseclib4\Net\SFTP;
use phpseclib4\Net\SFTP\StatusCode;
use phpseclib4\Net\SFTP\Stream;

/**
 * Filesystem access over SFTP with password or private key authentication.
 *
 * @since 1.0.0
 */
class Filesystem_Access_Over_SFTP implements Remote_Filesystem_Access {

	use Local_Path_Validation;

	use Writable_Directory_Access;

	/**
	 * Maximum private-key content size in bytes.
	 *
	 * @since 1.0.0
	 */
	public const MAX_PRIVATE_KEY_BYTES = 65536;

	/**
	 * Form field name for the SFTP server hostname.
	 *
	 * @since 1.0.0
	 */
	public const HOST_FORM_NAME       = 'calm_sftp_host';

	/**
	 * Form field name for the SFTP server port.
	 *
	 * @since 1.0.0
	 */
	public const PORT_FORM_NAME       = 'calm_sftp_port';

	/**
	 * Form field name for the SFTP account username.
	 *
	 * @since 1.0.0
	 */
	public const USERNAME_FORM_NAME   = 'calm_sftp_username';

	/**
	 * Form field name for the SFTP login password.
	 *
	 * @since 1.0.0
	 */
	public const PASSWORD_FORM_NAME   = 'calm_sftp_password';

	/**
	 * Form field name for the local directory mapped to the remote account root.
	 *
	 * @since 1.0.0
	 */
	public const BASEDIR_FORM_NAME    = 'calm_sftp_base';

	/**
	 * Identifier for the private-key file picker.
	 *
	 * @since 1.0.0
	 */
	public const PRIVATE_KEY_FORM_NAME = 'calm_sftp_private_key';

	/**
	 * Form field name for pasted private-key content.
	 *
	 * @since 1.0.0
	 */
	public const PRIVATE_KEY_TEXT_FORM_NAME = 'calm_sftp_private_key_text';

	/**
	 * Form field name for the selected authentication method.
	 *
	 * @since 1.0.0
	 */
	public const AUTH_METHOD_FORM_NAME = 'calm_sftp_auth_method';

	/**
	 * Form field name for the private-key passphrase.
	 *
	 * @since 1.0.0
	 */
	public const PASSPHRASE_FORM_NAME = 'calm_sftp_passphrase';

	/**
	 * Hostname or IP address of the SFTP server.
	 *
	 * @since 1.0.0
	 */
	protected string $host;

	/**
	 * Port number on which the SFTP server accepts connections.
	 *
	 * @since 1.0.0
	 */
	protected int $port;

	/**
	 * User name of the SFTP account.
	 *
	 * @since 1.0.0
	 */
	protected string $username;

	/**
	 * Password of the SFTP account when password authentication is selected.
	 *
	 * @since 1.0.0
	 */
	protected string $password;

	/**
	 * Server directory that corresponds to the SFTP account's root directory.
	 *
	 * @since 1.0.0
	 */
	protected string $base_dir;

	/**
	 * Loaded key used for authentication, or null when password authentication is used.
	 *
	 * @since 1.0.0
	 */
	protected ?PrivateKey $private_key = null;

	/**
	 * Authenticated session shared by file operations on this account.
	 *
	 * @since 1.0.0
	 */
	private ?SFTP $cached_session = null;

	/**
	 * Create filesystem access from the supplied connection settings.
	 *
	 * If both a password and a private key are provided, the private key takes precedence.
	 *
	 * @since 1.0.0
	 *
	 * @param SFTP_Credentials_Parameters $parameters SFTP connection values.
	 *
	 * @throws \DomainException If the connection values are invalid.
	 * @throws SFTP_Connection_Exception If the private key cannot be parsed or decrypted.
	 */
	public function __construct( SFTP_Credentials_Parameters $parameters ) {
		$this->host     = $parameters->host;
		$this->port     = $parameters->port;
		$this->username = $parameters->username;
		$this->password = $parameters->password;
		$this->base_dir = $parameters->base_dir;

		if ( '' === $this->host ) {
			throw new \DomainException( 'SFTP hostname cannot be empty.' );
		}

		if ( $this->port < 1 || $this->port > 65535 ) {
			throw new \DomainException( 'Invalid SFTP server port.' );
		}

		if ( '' === $this->username ) {
			throw new \DomainException( 'An SFTP user name is required.' );
		}

		if ( '' === $this->password && '' === $parameters->private_key_content ) {
			throw new \DomainException( 'An SFTP authentication method is required.' );
		}

		$root = wp_normalize_path( ABSPATH );
		$base = wp_normalize_path( $this->base_dir );

		if ( '' === $this->base_dir || ! is_dir( $this->base_dir ) || ( $root !== $base && ! str_starts_with( $root, rtrim( $base, '/' ) . '/' ) ) ) {
			throw new \DomainException( 'The SFTP base directory must contain the calmPress installation.' );
		}

		if ( '' !== $parameters->private_key_content ) {
			try {
				$key = PublicKeyLoader::loadPrivateKey( $parameters->private_key_content, $parameters->passphrase );
			} catch ( \Throwable $error ) {
				throw new SFTP_Connection_Exception( 'The private key content and passphrase do not produce a usable private key.', SFTP_Connection_Exception::PRIVATE_KEY_INVALID, $error );
			}

			$this->private_key = $key;
		}

		Stream::register( 'calmpress-sftp' );
	}

	/**
	 * Parse and validate submitted SFTP credential fields.
	 *
	 * @since 1.0.0
	 *
	 * @param array $vars  Unslashed form fields. Every key must be present with a string value;
	 *                     fields for inactive authentication methods are ignored:
	 *                     - calm_sftp_host: Hostname or IP address of the SFTP server.
	 *                     - calm_sftp_port: Server port as a decimal string from 1 to 65535.
	 *                     - calm_sftp_username: Username for the SFTP account.
	 *                     - calm_sftp_base: Absolute server path corresponding to the account's root directory.
	 *                     - calm_sftp_auth_method: One of password, key_file, or key_text.
	 *                     - calm_sftp_password: Account password when using password authentication.
	 *                     - calm_sftp_private_key_text: Private key contents for either key authentication method.
	 *                     - calm_sftp_passphrase: Passphrase for an encrypted private key, if needed.
	 *
	 * @return SFTP_Credentials_Parameters|\WP_Error Connection values, or validation problems.
	 *
	 * @throws \LogicException If a required form field is missing, has an unexpected type, or specifies an unsupported authentication method.
	 */
	public static function parse_parameters( array $vars ): SFTP_Credentials_Parameters|\WP_Error {
		$fields = [
			self::HOST_FORM_NAME,
			self::PORT_FORM_NAME,
			self::USERNAME_FORM_NAME,
			self::BASEDIR_FORM_NAME,
			self::AUTH_METHOD_FORM_NAME,
			self::PASSWORD_FORM_NAME,
			self::PRIVATE_KEY_TEXT_FORM_NAME,
			self::PASSPHRASE_FORM_NAME,
		];

		foreach ( $fields as $field ) {
			if ( ! isset( $vars[ $field ] ) || ! is_string( $vars[ $field ] ) ) {
				throw new \LogicException( sprintf( 'Missing or invalid SFTP connection parameter: %s', $field ) );
			}
		}

		$host        = $vars[ self::HOST_FORM_NAME ];
		$port        = filter_var( $vars[ self::PORT_FORM_NAME ], FILTER_VALIDATE_INT );
		$username    = $vars[ self::USERNAME_FORM_NAME ];
		$base_dir    = $vars[ self::BASEDIR_FORM_NAME ];
		$auth_method = $vars[ self::AUTH_METHOD_FORM_NAME ];
		$password    = '';
		$private_key_content = '';
		$passphrase  = '';
		$errors = new \WP_Error();

		switch ( $auth_method ) {
			case 'password':
				$password = $vars[ self::PASSWORD_FORM_NAME ];

				if ( '' === trim( $password ) ) {
					$errors->add( 'authentication', __( 'Password cannot be empty.' ) );
				}
				break;

			case 'key_file':
			case 'key_text':
				$passphrase = $vars[ self::PASSPHRASE_FORM_NAME ];
				$private_key_content = $vars[ self::PRIVATE_KEY_TEXT_FORM_NAME ];

				if ( strlen( $private_key_content ) > self::MAX_PRIVATE_KEY_BYTES ) {
					$errors->add( 'private_key_too_large', __( 'The private key must be 64 KB or smaller.' ) );
				} elseif ( '' === trim( $private_key_content ) ) {
					$errors->add( 'private_key_empty', __( 'Private key cannot be empty.' ) );
				}
				break;

			default:
				throw new \LogicException( 'Invalid SFTP authentication method.' );
		}

		if ( '' === trim( $host ) ) {
			$errors->add( 'host', __( 'Hostname cannot be empty.' ) );
		}

		if ( false === $port || $port < 1 || $port > 65535 ) {
			$errors->add( 'port', __( 'Port number must be between 1 and 65535 (inclusive).' ) );
		}

		if ( '' === trim( $username ) ) {
			$errors->add( 'username', __( 'User name cannot be empty.' ) );
		}

		$root = wp_normalize_path( ABSPATH );
		$base = wp_normalize_path( trim( $base_dir ) );

		if ( '' === trim( $base_dir ) ) {
			$errors->add( 'base_dir_empty', __( 'Base directory cannot be empty.' ) );
		} elseif ( ! is_dir( trim( $base_dir ) ) ) {
			$errors->add( 'base_dir_not_directory', __( 'calmPress root directory cannot be accessed with this Base directory' ) );
		} elseif ( $root !== $base && ! str_starts_with( $root, rtrim( $base, '/' ) . '/' ) ) {
			$errors->add( 'base_dir_excludes_installation', __( 'calmPress root directory cannot be accessed with this Base directory' ) );
		}

		if ( $errors->has_errors() ) {
			return $errors;
		}

		return new SFTP_Credentials_Parameters( $host, $port, $username, $password, $base_dir, $private_key_content, $passphrase );
	}

	/**
	 * Renders a complete SFTP credentials form.
	 *
	 * The initial state is an associative array of values keyed by the form
	 * input names: calm_sftp_host, calm_sftp_port,
	 * calm_sftp_base, calm_sftp_username, calm_sftp_auth_method (password,
	 * key_file, or key_text), calm_sftp_password, calm_sftp_private_key_text, and
	 * calm_sftp_passphrase.
	 *
	 * Absent fields use form defaults.
	 *
	 * Selected files are read into the private-key text field before submission.
	 *
	 * Other fields are ignored.
	 *
	 * @since 1.0.0
	 *
	 * @param array $initial_state Values keyed by the calm_sftp_* input names listed above. Pass [] for defaults and browser-stored prefilling.
	 * @param string|null $nonce_name Nonce action and prefix for its field name, or null to omit the nonce field.
	 * @param string $submit_label Text displayed on the submit button.
	 * @param string $action_url Form submission URL.
	 *
	 * @return string Form HTML.
	 *
	 * @throws \DomainException If the authentication method is invalid.
	 */
	public static function form( array $initial_state, ?string $nonce_name, string $submit_label, string $action_url ): string {
		$prefill = [] === $initial_state ? 'true' : 'false';
		$storage_site = esc_attr( \calmpress\utils\current_site_url() );

		$id   = wp_unique_id( 'calm-sftp-credentials-' );
		$html = '<form data-credentials-site="' . $storage_site . '" data-credentials-prefill="' . $prefill . '" class="calm-credentials-form calm-validate" action="' . esc_url( $action_url ) . '" method="post" novalidate>';
		if ( null !== $nonce_name ) {
			$html .= wp_nonce_field( $nonce_name, $nonce_name . '_nonce', true, false );
		}
		$html .= '<div id="' . esc_attr( $id ) . '" class="calm-sftp-credentials" data-credentials-type="sftp" data-credentials-site="' . $storage_site . '" data-credentials-prefill="' . $prefill . '">';
		$html .= '<h2 id="connection-credentials">' . esc_html__( 'Connection credentials' ) . '</h2>';
		$html .= '<p class="description">' . esc_html__( 'Get the SFTP account details from your hosting control panel or server administrator. Use an account that can write to this installation.' ) . '</p>';
		$html .= '<table class="form-table"><tbody>' . self::form_fields( $initial_state ) . '</tbody></table>';
		$html .= '</div>';
		$html .= '<p class="submit"><input type="submit" name="submit" id="submit" class="button button-primary button-large" value="' . esc_attr( $submit_label ) . '"></p>';
		$html .= '</form>';
		wp_enqueue_script( 'calm-sftp-credentials' );

		return $html;
	}

	/**
	 * Returns table rows for the SFTP credential fields.
	 *
	 * @since 1.0.0
	 *
	 * @param array $initial_state Values supplied in this array override the form defaults, keyed by input name:
	 *                             - calm_sftp_host: Server hostname or IP address; defaults to 127.0.0.1.
	 *                             - calm_sftp_port: Server port; defaults to 22.
	 *                             - calm_sftp_base: Server path of the account's root directory; defaults to empty.
	 *                             - calm_sftp_username: SFTP account username; defaults to empty.
	 *                             - calm_sftp_auth_method: password, key_file, or key_text; defaults to password.
	 *                             - calm_sftp_password: Account password; defaults to empty.
	 *                             - calm_sftp_private_key_text: Pasted private key; defaults to empty.
	 *                             - calm_sftp_passphrase: Private key passphrase; defaults to empty.
	 *                             Other keys are ignored. Pass [] to use all defaults.
	 *
	 * @return string HTML table rows.
	 *
	 * @throws \DomainException If the authentication method is invalid.
	 */
	public static function form_fields( array $initial_state ): string {
		$initial_state = wp_parse_args( $initial_state, [
			self::HOST_FORM_NAME => '127.0.0.1',
			self::PORT_FORM_NAME => '22',
			self::BASEDIR_FORM_NAME => '',
			self::USERNAME_FORM_NAME => '',
			self::AUTH_METHOD_FORM_NAME => 'password',
			self::PASSWORD_FORM_NAME => '',
			self::PRIVATE_KEY_TEXT_FORM_NAME => '',
			self::PASSPHRASE_FORM_NAME => '',
		] );
		$auth_method = $initial_state[ self::AUTH_METHOD_FORM_NAME ];

		if ( ! in_array( $auth_method, [ 'password', 'key_file', 'key_text' ], true ) ) {
			throw new \DomainException( 'Invalid SFTP authentication method.' );
		}

		$host_name = esc_attr( self::HOST_FORM_NAME );
		$port_name = esc_attr( self::PORT_FORM_NAME );
		$base_name = esc_attr( self::BASEDIR_FORM_NAME );
		$user_name = esc_attr( self::USERNAME_FORM_NAME );
		$auth_name = esc_attr( self::AUTH_METHOD_FORM_NAME );
		$password_name = esc_attr( self::PASSWORD_FORM_NAME );
		$file_name = esc_attr( self::PRIVATE_KEY_FORM_NAME );
		$text_name = esc_attr( self::PRIVATE_KEY_TEXT_FORM_NAME );
		$passphrase_name = esc_attr( self::PASSPHRASE_FORM_NAME );
		$host = esc_attr( $initial_state[ self::HOST_FORM_NAME ] );
		$port = esc_attr( $initial_state[ self::PORT_FORM_NAME ] );
		$base = esc_attr( $initial_state[ self::BASEDIR_FORM_NAME ] );
		$user = esc_attr( $initial_state[ self::USERNAME_FORM_NAME ] );
		$password = esc_attr( $initial_state[ self::PASSWORD_FORM_NAME ] );
		$private_key_text = esc_textarea( $initial_state[ self::PRIVATE_KEY_TEXT_FORM_NAME ] );
		$passphrase = esc_attr( $initial_state[ self::PASSPHRASE_FORM_NAME ] );
		$password_selected = selected( $auth_method, 'password', false );
		$file_selected = selected( $auth_method, 'key_file', false );
		$text_selected = selected( $auth_method, 'key_text', false );
		$password_hidden = 'password' === $auth_method ? '' : ' hidden';
		$file_hidden = 'key_file' === $auth_method ? '' : ' hidden';
		$text_hidden = 'key_text' === $auth_method ? '' : ' hidden';
		$passphrase_hidden = 'password' === $auth_method ? ' hidden' : '';
		$password_required = 'password' === $auth_method ? ' required' : '';
		$file_required = 'key_file' === $auth_method ? ' required' : '';
		$text_required = 'key_text' === $auth_method ? ' required' : '';
		$host_label = esc_html__( 'Hostname' );
		$port_label = esc_html__( 'Port number' );
		$base_label = esc_html__( 'Base directory' );
		$auth_label = esc_html__( 'Authentication method' );
		$user_label = esc_html__( 'Username' );
		$password_label = esc_html__( 'Password' );
		$file_label = esc_html__( 'Private key file' );
		$text_label = esc_html__( 'Private key' );
		$passphrase_label = esc_html__( 'Private key passphrase' );
		$password_option = esc_html__( 'Username and password' );
		$file_option = esc_html__( 'Username and private key file' );
		$text_option = esc_html__( 'Username and private key' );
		$empty_warning = esc_html__( 'Cannot be empty.' );
		$port_warning = esc_html__( 'Should be between 1 and 65535 (inclusive).' );
		$file_selection_warning = esc_html__( 'A file must be selected.' );
		$file_read_error = esc_attr__( 'Failed to read the private key file. Select it again or paste the key.' );
		$file_size_error = esc_attr__( 'The private key must be 64 KB or smaller.' );
		$file_content_error = esc_attr__( 'The selected file does not look like a text private key. Select a private key file or paste the key.' );
		$max_key_bytes = self::MAX_PRIVATE_KEY_BYTES;
		$host_description = esc_html__( 'The SFTP server address as seen by this web server. If SFTP runs on the same machine, use localhost or 127.0.0.1.' );
		$port_description = esc_html__( 'The SFTP server port, usually 22.' );
		$base_description = esc_html__( 'The path on the server\'s filesystem to the directory this SFTP account sees as its root (/). The calmPress installation directory must be this directory or one of its subdirectories.' );
		$user_description = esc_html__( 'The account used to access the SFTP server.' );
		$password_description = esc_html__( 'The password for the SFTP account.' );
		$file_description = esc_html__( 'Selecting a file is a shortcut for entering a private key. Once loaded, the private key settings will be displayed.' );
		$text_description = esc_html__( 'The private key used to authenticate the SFTP account.' );
		$file_loaded_message = esc_html__( 'Private key loaded from file.' );
		$passphrase_description = esc_html__( 'The passphrase needed to unlock the private key, if it is protected.' );

		return <<<HTML
		<tr><th><label for="{$host_name}">{$host_label}</label></th><td>
			<input class="regular-text" type="text" id="{$host_name}" name="{$host_name}" value="{$host}" required validate="nonempty">
			<p class="validate-failure-message" aria-live="polite">{$empty_warning}</p>
			<p class="description">{$host_description}</p>
		</td></tr>
		<tr><th><label for="{$port_name}">{$port_label}</label></th><td>
			<input class="regular-text" type="number" id="{$port_name}" name="{$port_name}" value="{$port}" required min="1" max="65535" step="1" validate="integer-range">
			<p class="validate-failure-message" aria-live="polite">{$port_warning}</p>
			<p class="description">{$port_description}</p>
		</td></tr>
		<tr><th><label for="{$base_name}">{$base_label}</label></th><td>
			<input class="regular-text" type="text" id="{$base_name}" name="{$base_name}" value="{$base}" required validate="nonempty">
			<p class="validate-failure-message" aria-live="polite">{$empty_warning}</p>
			<p class="description">{$base_description}</p>
		</td></tr>
		<tr><th><label for="{$auth_name}">{$auth_label}</label></th><td>
			<select id="{$auth_name}" name="{$auth_name}">
				<option value="password"{$password_selected}>{$password_option}</option>
				<option value="key_file"{$file_selected}>{$file_option}</option>
				<option value="key_text"{$text_selected}>{$text_option}</option>
			</select>
		</td></tr>
		<tr><th><label for="{$user_name}">{$user_label}</label></th><td>
			<input class="regular-text" type="text" id="{$user_name}" name="{$user_name}" value="{$user}" required validate="nonempty">
			<p class="validate-failure-message" aria-live="polite">{$empty_warning}</p>
			<p class="description">{$user_description}</p>
		</td></tr>
		<tr data-sftp-auth-method="password"{$password_hidden}><th><label for="{$password_name}">{$password_label}</label></th><td>
			<input class="regular-text" type="password" id="{$password_name}" name="{$password_name}" value="{$password}" validate="nonempty" data-sftp-required="true"{$password_required}>
			<p class="validate-failure-message" aria-live="polite">{$empty_warning}</p>
			<p class="description">{$password_description}</p>
		</td></tr>
		<tr data-sftp-auth-method="key_file"{$file_hidden}><th><label for="{$file_name}">{$file_label}</label></th><td>
			<input class="regular-text" type="file" id="{$file_name}" data-sftp-private-key-file data-read-error="{$file_read_error}" data-max-bytes="{$max_key_bytes}" data-size-error="{$file_size_error}" data-content-error="{$file_content_error}" validate="file" data-sftp-required="true"{$file_required}>
			<p class="description" data-private-key-error role="alert" hidden></p>
			<p class="validate-failure-message" aria-live="polite">{$file_selection_warning}</p>
			<p class="description">{$file_description}</p>
		</td></tr>
		<tr data-sftp-auth-method="key_text"{$text_hidden}><th><label for="{$text_name}">{$text_label}</label></th><td>
			<textarea class="large-text code" rows="8" id="{$text_name}" name="{$text_name}" validate="nonempty" data-sftp-required="true"{$text_required}>{$private_key_text}</textarea>
			<p class="validate-failure-message" aria-live="polite">{$empty_warning}</p>
			<p class="input-success-message" data-private-key-loaded role="status" hidden>{$file_loaded_message}</p>
			<p class="description" data-private-key-description>{$text_description}</p>
		</td></tr>
		<tr data-sftp-auth-method="key_file key_text"{$passphrase_hidden}><th><label for="{$passphrase_name}">{$passphrase_label}</label></th><td>
			<input class="regular-text" type="password" id="{$passphrase_name}" name="{$passphrase_name}" value="{$passphrase}">
			<p class="description">{$passphrase_description}</p>
		</td></tr>
		HTML;
	}

	/**
	 * Change permissions on a path using these credentials.
	 *
	 * @since 1.0.0
	 *
	 * @param string $path Absolute local path mapped by these credentials.
	 * @param int    $permissions Unix permission bits.
	 *
	 * @return bool Whether the permission change succeeded.
	 *
	 * @throws \DomainException If the path is invalid, outside the installation scope, or outside the SFTP base directory.
	 * @throws \RuntimeException If establishing SFTP access or changing permissions fails.
	 */
	public function change_permissions( string $path, int $permissions ): bool {
		$remote_path = $this->remote_path_from_path( $path );
		$this->session()->chmod( $remote_path, $permissions );

		return true;
	}

	/**
	 * Rename a file on the server, replacing an existing file at the destination.
	 *
	 * @since 1.0.0
	 *
	 * @param string $source      Absolute local path mapped to the source file.
	 * @param string $destination Absolute local path mapped to the destination.
	 *
	 * @throws \DomainException If either path is invalid or both paths refer to the same name.
	 * @throws \RuntimeException If the server cannot rename the file.
	 */
	public function rename_file( string $source, string $destination ): void {
		$remote_source      = $this->remote_path_from_path( $source );
		$remote_destination = $this->remote_path_from_path( $destination );

		if ( $remote_source === $remote_destination ) {
			throw new \DomainException( 'The source and destination paths must be different.' );
		}

		$session = $this->session();

		if ( ! $session->is_file( $remote_source ) ) {
			throw new File_Write_Exception( $destination, File_Write_Exception::RENAME_FAILED, __( 'The source must be an existing file.' ) );
		}

		try {
			$session->posix_rename( $remote_source, $remote_destination );
			return;
		} catch ( ServiceUnavailableException ) {
			// The server has no atomic rename extension.
		} catch ( FileSystemException $error ) {
			if ( StatusCode::OP_UNSUPPORTED !== $error->getCode() ) {
				throw new File_Write_Exception( $destination, File_Write_Exception::RENAME_FAILED, $error->getMessage() );
			}
		}

		/*
		 * Try a standard rename to publish directly when the destination is absent.
		 *
		 * If the rename fails, check that a file exists at the destination before moving it aside.
		 */
		try {
			$session->rename( $remote_source, $remote_destination );
			return;
		} catch ( FileSystemException $error ) {
			if ( ! in_array( $error->getCode(), [ StatusCode::FAILURE, StatusCode::FILE_ALREADY_EXISTS ], true ) ) {
				throw $error;
			}

			if ( ! $session->is_file( $remote_destination ) ) {
				throw $error;
			}
		}

		// Keep the original beside the destination until the replacement is in place.
		$backup = rtrim( dirname( $remote_destination ), '/' ) . '/.calmpress-replace-' . wp_generate_uuid4() . '.tmp';
		$session->rename( $remote_destination, $backup );

		try {
			$session->rename( $remote_source, $remote_destination );
		} catch ( \RuntimeException $error ) {
			// Publishing the replacement failed, so try to restore the original file.
			try {
				if ( ! $session->isConnected() ) {
					$session = $this->session();
				}

				$session->rename( $backup, $remote_destination );
			} catch ( \RuntimeException ) {
				$details = sprintf(
					/* translators: %s: Backup file name. */
					__( 'The original file could not be restored. It was moved to %s in the same directory.' ),
					basename( $backup )
				);

				throw new File_Write_Exception( $destination, File_Write_Exception::RENAME_FAILED, $details );
			}

			throw $error;
		}

		// Remove the backup once the replacement is in place.
		try {
			$session->delete( $backup, false );
		} catch ( \RuntimeException ) {
			// Leave the backup in place if cleanup fails after the replacement.
		}
	}

	/**
	 * Map an absolute installation path to the literal SFTP path.
	 *
	 * @since 1.0.0
	 *
	 * @param string $path Absolute local path.
	 *
	 * @return string Path on the SFTP server.
	 */
	private function remote_path_from_path( string $path ): string {
		$url = $this->stream_url_from_path( $path );

		// Keep the path literal, including characters such as # that URL parsing treats as delimiters.
		return substr( $url, strpos( $url, '/', strpos( $url, '://' ) + 3 ) );
	}

	/**
	 * Returns the SFTP stream URL for a path.
	 *
	 * @since 1.0.0
	 *
	 * @param string $path Absolute path within the account base directory.
	 *
	 * @return string SFTP stream URL.
	 *
	 * @throws \DomainException If the path is invalid, outside the installation scope, or outside the SFTP base directory.
	 */
	public function stream_url_from_path( string $path ) {
		$path = wp_normalize_path( $path );
		$this->throw_if_not_absolute_local_path( $path );
		$base = rtrim( wp_normalize_path( $this->base_dir ), '/' );

		if ( '' === $base ) {
			$base = '/';
		}

		if ( $path !== $base && ! str_starts_with( $path, rtrim( $base, '/' ) . '/' ) ) {
			throw new \DomainException( 'Path must be within the SFTP base directory.' );
		}

		$relative_path = substr( $path, strlen( $base ) );

		// Brackets separate the colons in an IPv6 address from the port in the URL.
		$host = filter_var( $this->host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 )
			? '[' . $this->host . ']'
			: $this->host;
		return 'calmpress-sftp://' . $host . ':' . $this->port . '/' . ltrim( $relative_path, '/' );
	}

	/**
	 * Returns a stream context using the authenticated SFTP session.
	 *
	 * @since 1.0.0
	 *
	 * @return resource SFTP stream context.
	 *
	 * @throws SFTP_Connection_Exception If the SSH connection, authentication, or SFTP service fails.
	 */
	public function stream_context() {
		return stream_context_create( [ 'calmpress-sftp' => [ 'sftp' => $this->session() ] ] );
	}

	/**
	 * Throw if the remote calmPress root directory cannot be reached through SFTP.
	 *
	 * @since 1.0.0
	 *
	 * @throws SFTP_Connection_Exception If connecting, authenticating, or accessing the installation fails.
	 */
	protected function throw_if_remote_root_directory_is_unreachable(): void {
		$session = $this->session();

		// Verify that the configured base directory maps the calmPress root to a directory this account can access.
		$base = rtrim( wp_normalize_path( $this->base_dir ), '/' );
		$root = wp_normalize_path( ABSPATH );
		$remote_root = '/' . ltrim( substr( $root, strlen( $base ) ), '/' );

		try {
			$root_accessible = $session->is_dir( $remote_root );
		} catch ( \Throwable $error ) {
			throw new SFTP_Connection_Exception( 'SFTP installation directory check failed.', SFTP_Connection_Exception::INSTALLATION_INACCESSIBLE, $error );
		}

		if ( ! $root_accessible ) {
			throw new SFTP_Connection_Exception( 'SFTP installation directory inaccessible.', SFTP_Connection_Exception::INSTALLATION_INACCESSIBLE );
		}
	}

	/**
	 * Connects and authenticates an SFTP session.
	 *
	 * @since 1.0.0
	 *
	 * @return SFTP Authenticated session.
	 *
	 * @throws SFTP_Connection_Exception If the SSH connection, authentication, or SFTP service fails.
	 */
	protected function session(): SFTP {
		if ( null !== $this->cached_session && $this->cached_session->isConnected() ) {
			return $this->cached_session;
		}

		try {
			$session = new SFTP( $this->host, $this->port );
			$host_key = $session->getServerPublicHostKey();
		} catch ( \Throwable $error ) {
			throw new SFTP_Connection_Exception( 'SSH connection failed.', SFTP_Connection_Exception::SSH_CONNECTION_FAILED, $error );
		}

		if ( null === $host_key ) {
			throw new SFTP_Connection_Exception( 'SSH server signature invalid.', SFTP_Connection_Exception::SSH_SIGNATURE_INVALID );
		}

		// Use the private key when both a key and a password were supplied.
		try {
			$authenticated = $session->login( $this->username, $this->private_key ?? $this->password );
		} catch ( \Throwable $error ) {
			throw new SFTP_Connection_Exception( 'SFTP authentication failed.', SFTP_Connection_Exception::AUTHENTICATION_FAILED, $error );
		}

		if ( ! $authenticated ) {
			throw new SFTP_Connection_Exception( 'SFTP authentication failed.', SFTP_Connection_Exception::AUTHENTICATION_FAILED );
		}

		$this->cached_session = $session;

		return $session;
	}
}
