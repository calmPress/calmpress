<?php
/**
 * Unit tests covering wp_config functionality
 *
 * @package calmPress
 * @since 1.0.0
 */

use calmpress\wp_config;

require_once ABSPATH . 'wp-admin/includes/file.php';

/**
 * Tests for the methods of wp_config class.
 *
 * @since 1.0.0
 */
class WP_Test_Wp_Config extends WP_UnitTestCase {

	/**
	 * Test valid_user_setting_line.
	 *
	 * @since 1.0.0
	 * 
	 * @dataProvider line_provider
	 */
	function test_valid_user_setting_line( string $line, bool $expected ) {
		$method = new ReflectionMethod( '\calmpress\wp_config\wp_config', 'valid_user_setting_line' );

	    $this->AssertSame( $expected, $method->invoke( null, $line ) );
    }

	/**
	 * Test data provider for single line validation.
	 *
	 * @since 1.0.0
	 */
	public function line_provider() {
        $tests = [
          ['', true],
		  ["define('LIMIT', 0);", true],
		  ["define('SETTING2', true);", true],
		  ["define('LIMIT', 08);", false],
		  ["define('PATH', 'directory(name)');", true],
		  ['// BEGIN User', false],
		  ['// END User', false],           // Empty line.
		  ['    ', true],       // Line with only spaces.
		  ['// some text   ', true],  // comment line.
		  ['  // comment', true],     // comment line leading spaces.
		  ['// define("aa",tru', true],     // comment line with bad define in it.
		  [' define("gfh_', false], // Broken define, no second quote.
		  ['define("gfh_hdh",', false], // Broken define, no second parameter
		  ['define("gfh_hdh",);', false], // Broken define, no second parameter value
		  ['define("gfh_hdh",); // com)', false], // Broken define, no second parameter value
		  ['define("gfh_hdh",;);', false], // Broken define, bad second parameter value
		  ['define("gfh_hdh",for got);', false], // Broken define, bad second parameter value
		  ['define("gfh_hdh","for got"); // something', true], // Proper define
		  [' define( "gfh_hdh" , "for got" ); // something', true], // Proper define spaced
		  ['define("gfh_hdh",true);', true], // Proper define bool true
		  ['define("gfh_hdh",false);', true], // Proper define bool false
		  ['define("gfh_hdh",42);', true], // Proper define numeric
		  ['define("gfh_hdh",\'string);', false], // broken string parameter, no quote
		  ['define("gfh_hdh",\'string");', false], // broken string parameter, wrong quote
		  ['define("gfh_hdh","string);', false], // broken string parameter, no quote
		  ['define("gfh_hdh","string\');', false], // broken string parameter, wrong quote
		  ['define("gfh_hdh",\'string\');', true], // proper string parameter single quote
		  ['define("gfh_hdh","string");', true], // proper string parameter double quote
		  ['define("gfh_hdh","str\"ing");', true], // proper string parameter quote escaped
		  ['define("gfh_hdh",\'str\\\'ing\');', true], // proper string parameter quote escaped
		  ['define("gfh_hdh",\'str\'ing\');', false], // broken string parameter quote not escaped
		  ['define("gfh_hdh","str"ing");', false], // broken string parameter quote not escaped
		];

		return $tests;
    }

	/**
	 * Verify that settings with valid lines and mixed line endings are accepted.
	 *
	 * @since 1.0.0
	 */
	public function test_user_settings_are_valid_accepts_valid_lines(): void {
		$this->assertTrue( \calmpress\wp_config\wp_config::user_settings_are_valid( "// Comment\r\n\rdefine( 'SETTING', true );\n" ) );
	}

	/**
	 * Verify that an invalid line causes the entire submission to be rejected.
	 *
	 * @since 1.0.0
	 */
	public function test_user_settings_are_valid_rejects_an_invalid_line(): void {
		$this->assertFalse( \calmpress\wp_config\wp_config::user_settings_are_valid( "// Comment\ndefine( 'FIRST', true );\rInvalid line\r\ndefine( 'LAST', false );" ) );
	}

	/**
	 * Test user_section_in_file.
	 *
	 * @since 1.0.0
	 */
	function test_user_section_in_file() {
		$filename = wp_tempnam();
		$config = new \calmpress\wp_config\wp_config( $filename );
		file_put_contents( $filename, "test\n// BEGIN User\ntest string\n// END User\nsomething else");

		$this->AssertSame( 'test string', $config->user_section_in_file() );
		unlink( $filename );
	}

	/**
	 * Reading the User section preserves comments, blank lines, and indentation.
	 *
	 * @since 1.0.0
	 *
	 * @dataProvider user_section_line_endings
	 *
	 * @param string $line_ending File line ending.
	 */
	public function test_user_section_in_file_preserves_content( string $line_ending ): void {
		$filename = wp_tempnam();
		$config   = new \calmpress\wp_config\wp_config( $filename );
		$section  = "// First comment\n\n  define( 'EXAMPLE', true ); // Inline comment\n// Last comment\n";
		$content  = "<?php\n// Outside section\n// BEGIN User\n" . $section . "\n// END User\n// Outside section\n";

		try {
			file_put_contents( $filename, str_replace( "\n", $line_ending, $content ) );
			$this->assertSame( $section, $config->user_section_in_file() );
		} finally {
			unlink( $filename );
		}
	}

	/**
	 * Supply supported file line endings.
	 *
	 * @since 1.0.0
	 *
	 * @return array[] File line endings.
	 */
	public static function user_section_line_endings(): array {
		return [
			'LF'   => [ "\n" ],
			'CRLF' => [ "\r\n" ],
			'CR'   => [ "\r" ],
		];
	}

	/**
	 * User-section comparisons ignore line endings and retain content differences.
	 *
	 * @since 1.0.0
	 *
	 * @dataProvider user_section_comparisons
	 *
	 * @param string $section Content in the file's User section.
	 * @param string $settings Settings supplied for comparison.
	 * @param bool   $expected Whether the settings should match.
	 */
	public function test_user_section_matches_compares_content( string $section, string $settings, bool $expected ): void {
		$filename = wp_tempnam();
		$config   = new \calmpress\wp_config\wp_config( $filename );

		try {
			file_put_contents( $filename, "<?php\n// BEGIN User\n" . $section . "\n// END User\n" );
			$this->assertSame( $expected, $config->user_section_matches( $settings ) );
		} finally {
			unlink( $filename );
		}
	}

	/**
	 * Supply equivalent settings and meaningful differences.
	 *
	 * @since 1.0.0
	 *
	 * @return array[] File content, supplied settings, and expected comparison result.
	 */
	public static function user_section_comparisons(): array {
		return [
			'empty section'       => [ '', '', true ],
			'comment only'        => [ '// Comment', '// Comment', true ],
			'CRLF settings'       => [ "// Comment\ndefine( 'EXAMPLE', true );", "// Comment\r\ndefine( 'EXAMPLE', true );", true ],
			'CR settings'         => [ "// Comment\ndefine( 'EXAMPLE', true );", "// Comment\rdefine( 'EXAMPLE', true );", true ],
			'CRLF file'           => [ "// Comment\r\ndefine( 'EXAMPLE', true );", "// Comment\ndefine( 'EXAMPLE', true );", true ],
			'CR file'             => [ "// Comment\rdefine( 'EXAMPLE', true );", "// Comment\ndefine( 'EXAMPLE', true );", true ],
			'changed comment'     => [ '// Comment', '// Another comment', false ],
			'changed setting'     => [ "define( 'EXAMPLE', true );", "define( 'EXAMPLE', false );", false ],
			'indentation'         => [ " define( 'EXAMPLE', true );", "define( 'EXAMPLE', true );", false ],
			'trailing whitespace' => [ '// Comment ', '// Comment', false ],
			'blank line'          => [ "// Comment\n", '// Comment', false ],
			'empty line'          => [ "\n", '', false ],
		];
	}

	/**
	 * Test save_user_section_to_file.
	 *
	 * @since 1.0.0
	 */
	function test_save_user_section_to_file() {
		$creds = new \calmpress\filesystem\Local_Filesystem_Access();
		$created_content_directory = ! is_dir( WP_CONTENT_DIR );

		if ( $created_content_directory ) {
			mkdir( WP_CONTENT_DIR, 0755, true );
		}

		$filename = tempnam( WP_CONTENT_DIR, 'wp-config-test-' );

		try {
			$config = new \calmpress\wp_config\wp_config( $filename );
			file_put_contents( $filename, "test\n// BEGIN User\n// END User\nsomething else" );

			// Test with valid content.
			$config->save_user_section_to_file( '//test', $creds );
			$this->assertSame( "test\n// BEGIN User\n//test\n// END User\nsomething else", file_get_contents( $filename ) );

			try {
				$config->save_user_section_to_file( "def\n//test 2", $creds );
				$this->fail( 'Invalid settings should raise a logic exception.' );
			} catch ( \LogicException ) {
				$this->assertSame( "test\n// BEGIN User\n//test\n// END User\nsomething else", file_get_contents( $filename ) );
			}
		} finally {
			unlink( $filename );

			if ( $created_content_directory ) {
				rmdir( WP_CONTENT_DIR );
			}

		}
	}

	/**
	 * Report invalid markers when the User section cannot be compared.
	 *
	 * @since 1.0.0
	 */
	public function test_user_section_matches_throws_for_unclosed_marker(): void {
		$filename = wp_tempnam();

		try {
			file_put_contents( $filename, "<?php\n// BEGIN User\n// Existing setting\n" );
			$config = new \calmpress\wp_config\wp_config( $filename );

			$this->expectException( \calmpress\filesystem\Marker_File_Exception::class );
			$this->expectExceptionCode( \calmpress\filesystem\Marker_File_Exception::READ_FAILED );

			$config->user_section_matches( '// Existing setting' );
		} finally {
			unlink( $filename );
		}
	}

	/**
	 * Test filename.
	 * Test that the method returns the path with which the object was constructed
	 *
	 * @since 1.0.0
	 */
	function test_filename() {
		$config = new \calmpress\wp_config\wp_config( '/some/path/cpnfig.txt' );
		$this->assertSame( '/some/path/cpnfig.txt', $config->filename() );
	}

	/**
	 * Test expected_file_content.
	 *
	 * @since 1.0.0
	 */
	function test_expected_file_content() {
		$filename = wp_tempnam();
		$config = new \calmpress\wp_config\wp_config( $filename );
		file_put_contents( $filename, "test\n// BEGIN User\n// END User\nsomething else");
		$content = $config->expected_file_content( "// comment\ndefine('a',5);" );
		$this->assertSame( "test\n// BEGIN User\n// comment\ndefine('a',5);\n// END User\nsomething else", $content );
	}

	/**
	 * Preserve the file when the User section has no closing marker.
	 *
	 * @since 1.0.0
	 */
	public function test_save_user_section_to_file_preserves_file_with_unclosed_marker(): void {
		$filename = tempnam( WP_CONTENT_DIR, 'wp-config-test-' );
		$contents = "<?php\n// BEGIN User\n// Existing setting\n/* Keep the rest of the configuration. */";

		try {
			file_put_contents( $filename, $contents );
			$config = new \calmpress\wp_config\wp_config( $filename );

			try {
				$config->save_user_section_to_file( '// Replacement', new \calmpress\filesystem\Local_Filesystem_Access() );
				$this->fail( 'An unclosed marker should raise a file exception.' );
			} catch ( \calmpress\filesystem\Marker_File_Exception $error ) {
				$this->assertSame( \calmpress\filesystem\Marker_File_Exception::READ_FAILED, $error->getCode() );
				$this->assertSame( $contents, file_get_contents( $filename ) );
			}
		} finally {
			unlink( $filename );
		}
	}

	/**
	 * Reject an invalid user setting before the Settings API persists the option.
	 *
	 * @since 1.0.0
	 */
	public function test_wp_config_settings_filter_rejects_invalid_php(): void {
		require_once ABSPATH . 'wp-admin/includes/admin-settings-validators.php';

		$settings = [ 'wp_config_user_section' => "define('LIMIT', 08);" ];

		foreach ( [ 'check_input_errors_wp-config', 'check_network_input_errors_wp-config' ] as $filter ) {
			$errors = apply_filters( $filter, new WP_Error(), $settings );

			$this->assertSame( 'wp_config_invalid_settings', $errors->get_error_code() );
		}
	}
}
