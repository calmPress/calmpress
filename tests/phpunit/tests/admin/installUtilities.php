<?php
/**
 * Tests shared installation utilities.
 *
 * @package calmPress
 * @since calmPress 1.0.0
 */

require_once ABSPATH . 'wp-admin/includes/install-utilities.php';

/**
 * Covers installer cookies and configuration generation.
 *
 * @since calmPress 1.0.0
 */
class Tests_Installation_Utilities extends PHPUnit\Framework\TestCase {

	/**
	 * Checks how the installer interprets the HTTPS server variable.
	 *
	 * @since calmPress 1.0.0
	 * @dataProvider data_is_installation_request_https
	 *
	 * @covers ::is_installation_request_https
	 */
	public function test_is_installation_request_https( $value, $expected ) {
		$server = $_SERVER;

		try {
			$_SERVER['HTTPS'] = $value;

			$this->assertSame( $expected, is_installation_request_https() );
		} finally {
			$_SERVER = $server;
		}
	}

	/**
	 * Supplies server HTTPS values for the installer.
	 *
	 * @since calmPress 1.0.0
	 */
	public function data_is_installation_request_https() {
		return array(
			array(
				'on',
				true,
			),
			array(
				'ON',
				true,
			),
			array(
				'1',
				true,
			),
			array(
				'off',
				false,
			),
			array(
				'OFF',
				false,
			),
		);
	}

	/**
	 * Checks the HTTPS port fallback during installation.
	 *
	 * @since calmPress 1.0.0
	 * @covers ::is_installation_request_https
	 */
	public function test_is_installation_request_https_by_port() {
		$server = $_SERVER;

		try {
			unset( $_SERVER['HTTPS'] );
			$_SERVER['SERVER_PORT'] = '443';

			$this->assertTrue( is_installation_request_https() );
		} finally {
			$_SERVER = $server;
		}
	}

	/**
	 * Checks that the installer rejects requests without HTTPS indicators.
	 *
	 * @since calmPress 1.0.0
	 * @covers ::is_installation_request_https
	 */
	public function test_is_installation_request_https_with_no_value() {
		$server = $_SERVER;

		try {
			unset( $_SERVER['HTTPS'], $_SERVER['SERVER_PORT'] );

			$this->assertFalse( is_installation_request_https() );
		} finally {
			$_SERVER = $server;
		}
	}

	/**
	 * Configuration contents reflect the selected standalone or network layout.
	 *
	 * @since calmPress 1.0.0
	 *
	 * @dataProvider installation_layouts
	 *
	 * @param string $type             Installation type.
	 * @param string $path             Installation path.
	 * @param string $expected_setting Expected PHP configuration statement.
	 * @param string $expected_rule    Expected rewrite rule.
	 */
	public function test_installation_configuration_matches_selected_layout( string $type, string $path, string $expected_setting, string $expected_rule ): void {
		$config   = installation_network_settings( $type, 'example.test', $path );
		$htaccess = installation_htaccess_contents( $type, $path );

		$this->assertStringContainsString( $expected_setting, $config );
		$this->assertStringContainsString( $expected_rule, $htaccess );
		$this->assertStringStartsWith( "# BEGIN WordPress\n", $htaccess );
		$this->assertStringEndsWith( "# END WordPress\n", $htaccess );
	}

	/**
	 * Supply the supported layouts and their configuration requirements.
	 *
	 * @since calmPress 1.0.0
	 *
	 * @return array Configuration cases for standalone and both network types.
	 */
	public static function installation_layouts(): array {
		return [
			'standalone'    => [ 'standalone', '/calm/', '// None.', 'RewriteRule . /calm/index.php [L]' ],
			'subdirectory'  => [ 'network_subdirectory', '/calm/', "define( 'SUBDOMAIN_INSTALL', false );", 'RewriteRule ^[_0-9a-zA-Z\x80-\xFF-]+/(.*\\.php)$ /calm/$1 [L]' ],
			'subdomain'     => [ 'network_subdomain', '/', "define( 'SUBDOMAIN_INSTALL', true );", 'RewriteRule . index.php [L]' ],
		];
	}

	/**
	 * Credential cookies are restricted to HTTPS requests under the installation's admin path.
	 *
	 * @since calmPress 1.0.0
	 */
	public function test_installation_cookie_options_restrict_scope_and_javascript_access(): void {
		$server = $_SERVER;
		$_SERVER['HTTPS'] = 'on';
		$_SERVER['HTTP_HOST'] = 'example.test';
		$_SERVER['REQUEST_URI'] = '/site/wp-admin/setup-config.php';
		$_SERVER['SCRIPT_FILENAME'] = ABSPATH . 'wp-admin/setup-config.php';

		try {
			$options = installation_cookie_options( 123 );

			$this->assertSame( '/site/wp-admin/', $options['path'] );
			$this->assertTrue( $options['secure'] );
			$this->assertTrue( $options['httponly'] );
			$this->assertSame( 'Strict', $options['samesite'] );
			$this->assertSame( 123, $options['expires'] );
		} finally {
			$_SERVER = $server;
		}
	}
}
