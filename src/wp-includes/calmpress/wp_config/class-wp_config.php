<?php
/**
 * The wp-config.php file and its custom settings.
 *
 * @package calmPress
 * @since 1.0.0
 */

declare(strict_types=1);

namespace calmpress\wp_config;

use calmpress\filesystem\Filesystem_Access;
use calmpress\filesystem\Marker_File_Exception;
use calmpress\filesystem\Path_Lock;
use calmpress\filesystem\Utils;
use PhpToken;

/**
 * A wp-config.php file with a marked User section.
 *
 * @since 1.0.0
 */
class wp_config {

	// The marker identifying the user section in a wp-config.php file.
	const USER_SECTION_MARKER = 'User';

	// The prefix used before marker identifying user section in a wp-config.php file.
	const USER_SECTION_PREFIX = '//';

	/**
	 * The path to the wp-config.php file.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	private string $filename;

	/**
	 * Construct an object.
	 *
	 * @since 1.0.0
	 *
	 * @param string $filename The path to the wp-config.php file.
	 */
	public function __construct( string $filename ) {
		$this->filename = $filename;
	}

	/**
	 * The path to the actual file managed by the object.
	 *
	 * @since 1.0.0
	 *
	 * @return string The file path.
	 */
	public function filename() : string {
		return $this->filename;
	}

	/**
	 * Get the object representing the wp-config file used for the current session.
	 *
	 * @since 1.0.0
	 *
	 * @return wp_config The object.
	 */
	public static function current_wp_config() : wp_config {
		$paths       = new \calmpress\calmpress\Paths();
		$config_file = $paths->wp_config_file();

		return new wp_config( $config_file );
	}

	/**
	 * Validate a blank line, line comment, or define() call with a literal value.
	 *
	 * @since 1.0.0
	 *
	 * @param string $line Line of PHP settings.
	 *
	 * @return bool Whether the entire line is allowed.
	 */
	private static function valid_user_setting_line( string $line ): bool {
		$line = trim( $line );

		// Allow blank lines to separate settings.
		if ( '' === $line ) {
			return true;
		}

		$marker = self::USER_SECTION_PREFIX . ' %s ' . self::USER_SECTION_MARKER;

		// Reserve the User section markers for the configuration file.
		if ( in_array( $line, [ sprintf( $marker, 'BEGIN' ), sprintf( $marker, 'END' ) ], true ) ) {
			return false;
		}

		// Parse the line as PHP to catch syntax errors such as invalid numeric literals.
		try {
			$tokens = PhpToken::tokenize( '<?php ' . $line, TOKEN_PARSE );
		} catch ( \ParseError ) {
			return false;
		}

		// Skip the added opening tag and whitespace when checking the shape of the line.
		$tokens = array_values( array_filter( $tokens, static fn ( PhpToken $token ): bool => ! $token->is( [ T_OPEN_TAG, T_WHITESPACE ] ) ) );
		$last   = end( $tokens );

		// Allow a trailing // comment after a setting.
		if ( $last && $last->is( T_COMMENT ) && str_starts_with( $last->text, '//' ) ) {
			array_pop( $tokens );
		}

		// Accept a line that contains only a // comment.
		if ( [] === $tokens ) {
			return true;
		}

		$count = count( $tokens );

		// A define() call with a literal value takes seven tokens, plus one for an optional numeric sign.
		if ( 7 !== $count && 8 !== $count ) {
			return false;
		}

		// Require a define() call with two arguments separated by a comma.
		if ( 'define' !== $tokens[0]->text || ! $tokens[1]->is( '(' ) || ! $tokens[3]->is( ',' ) ) {
			return false;
		}

		// Require the closing parenthesis and semicolon at the end of the statement.
		if ( ! $tokens[$count - 2]->is( ')' ) || ! $tokens[$count - 1]->is( ';' ) ) {
			return false;
		}

		// Require a quoted constant name made of ASCII letters, digits, and underscores, starting with a letter or underscore.
		if ( ! $tokens[2]->is( T_CONSTANT_ENCAPSED_STRING ) || ! preg_match( '/\A[A-Za-z_][A-Za-z_0-9]*\z/', substr( $tokens[2]->text, 1, -1 ) ) ) {
			return false;
		}

		// Allow a leading plus or minus only on a number.
		if ( 8 === $count ) {
			return $tokens[4]->is( [ '+', '-' ] ) && $tokens[5]->is( [ T_LNUMBER, T_DNUMBER ] );
		}

		// Accept a literal string, number, or boolean as the constant value.
		return $tokens[4]->is( [ T_CONSTANT_ENCAPSED_STRING, T_LNUMBER, T_DNUMBER ] )
			|| ( $tokens[4]->is( T_STRING ) && in_array( strtolower( $tokens[4]->text ), [ 'true', 'false' ], true ) );
	}

	/**
	 * Check whether every line of the User section is valid.
	 *
	 * @since 1.0.0
	 *
	 * @param string $settings Settings for the User section.
	 *
	 * @return bool Whether every line is valid.
	 */
	public static function user_settings_are_valid( string $settings ): bool {
		$lines = preg_split( "/\r\n|\n|\r/", $settings );

		// Every line must pass validation.
		foreach ( $lines as $line ) {
			if ( ! static::valid_user_setting_line( $line ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Read the User section, preserving comments and whitespace with LF line endings.
	 *
	 * @since 1.0.0
	 *
	 * @return string Content between the User markers.
	 *
	 * @throws Marker_File_Exception If the User markers are invalid.
	 */
	public function user_section_in_file(): string {
		$contents = file_get_contents( $this->filename );
		$lines    = preg_split( "/\r\n|\n|\r/", $contents );
		[ 'start' => $start, 'end' => $end ] = $this->user_section_bounds( $lines );

		return implode( "\n", array_slice( $lines, $start + 1, $end - $start - 1 ) );
	}

	/**
	 * Compare settings with the file's User section after normalizing line endings.
	 *
	 * @since 1.0.0
	 *
	 * @param string $settings User settings to compare with the file.
	 *
	 * @return bool Whether the file's User section matches the settings.
	 *
	 * @throws Marker_File_Exception If the User markers are invalid.
	 */
	public function user_section_matches( string $settings ): bool {
		$file_settings       = $this->user_section_in_file();
		$normalized_settings = str_replace( [ "\r\n", "\r" ], "\n", $settings );

		return $normalized_settings === $file_settings;
	}

	/**
	 * Save the User section by staging and replacing the configuration file.
	 *
	 * @since 1.0.0
	 *
	 * @param string            $settings User settings.
	 * @param Filesystem_Access $credentials Filesystem access used to write the replacement.
	 *
	 * @throws Marker_File_Exception If the User markers are invalid.
	 * @throws \LogicException If the settings are invalid.
	 * @throws \RuntimeException If the replacement cannot be written.
	 */
	public function save_user_section_to_file( string $settings, Filesystem_Access $credentials ) {
		$lock     = new Path_Lock( $this->filename );
		$contents = file_get_contents( $this->filename );
		$updated  = $this->contents_with_user_settings( $contents, $settings );

		if ( $contents === $updated ) {
			return;
		}

		$permissions = @fileperms( $this->filename );

		// Use the installer's file permissions when the current mode is unavailable.
		if ( false === $permissions ) {
			$permissions = 0644;
		}

		Utils::write_file( $credentials, $this->filename, $updated, $permissions & 0777 );
	}

	/**
	 * Generate the complete file contents for a manual update.
	 *
	 * @since 1.0.0
	 *
	 * @param string $user_settings Settings for the User section.
	 *
	 * @return string Complete file contents.
	 *
	 * @throws Marker_File_Exception If the User markers are invalid.
	 * @throws \LogicException If the settings are invalid.
	 */
	public function expected_file_content( string $user_settings ): string {
		return $this->contents_with_user_settings( file_get_contents( $this->filename ), $user_settings );
	}

	/**
	 * Find the opening and closing User markers in the file.
	 *
	 * @since 1.0.0
	 *
	 * @param string[] $lines Configuration file lines.
	 *
	 * @return array{start: int, end: int} Zero-based indices of the opening and closing markers.
	 *
	 * @throws Marker_File_Exception If the markers are missing, repeated, or out of order.
	 */
	private function user_section_bounds( array $lines ): array {
		$marker  = self::USER_SECTION_PREFIX . ' %s ' . self::USER_SECTION_MARKER;
		$markers = array_map( static fn ( string $line ): string => trim( $line, " \t" ), $lines );
		$start   = array_keys( $markers, sprintf( $marker, 'BEGIN' ), true );
		$end     = array_keys( $markers, sprintf( $marker, 'END' ), true );

		// Require exactly one opening marker followed by exactly one closing marker.
		if ( 1 !== count( $start ) || 1 !== count( $end ) || $start[0] >= $end[0] ) {
			throw new Marker_File_Exception( 'Invalid User section markers in wp-config.php.', Marker_File_Exception::READ_FAILED );
		}

		return [
			'start' => $start[0],
			'end'   => $end[0],
		];
	}

	/**
	 * Replace the lines between the User markers with validated settings.
	 *
	 * @since 1.0.0
	 *
	 * @param string $contents Original file contents.
	 * @param string $settings Settings for the User section.
	 *
	 * @return string Complete file contents with the new settings.
	 *
	 * @throws Marker_File_Exception If the User markers are invalid.
	 * @throws \LogicException If the settings are invalid.
	 */
	private function contents_with_user_settings( #[\SensitiveParameter] string $contents, string $settings ): string {
		$settings = str_replace( [ "\r\n", "\r" ], "\n", $settings );

		// Validate the new settings before inserting them between the markers.
		if ( ! static::user_settings_are_valid( $settings ) ) {
			throw new \LogicException( 'Invalid wp-config.php User settings.' );
		}

		$lines = preg_split( "/\r\n|\n|\r/", $contents );
		[ 'start' => $start, 'end' => $end ] = $this->user_section_bounds( $lines );

		array_splice( $lines, $start + 1, $end - $start - 1, '' === $settings ? [] : explode( "\n", $settings ) );

		return implode( "\n", $lines );
	}
}
