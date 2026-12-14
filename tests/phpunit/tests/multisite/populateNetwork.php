<?php
/**
 * Tests for populate_network().
 *
 * @package calmPress
 * @since calmPress 1.0.0
 */

/**
 * Tests for network population during installation.
 *
 * @since calmPress 1.0.0
 * @group multisite
 * @group ms-required
 * @group ms-populate-network
 */
class Tests_Multisite_PopulateNetwork extends WP_UnitTestCase {
	/**
	 * Register the installed main site and preserve its permalink structure.
	 *
	 * @since calmPress 1.0.0
	 */
	public function test_populate_network_registers_main_site_when_requested(): void {
		global $wpdb, $wp_rewrite;

		require_once ABSPATH . 'wp-admin/includes/schema.php';

		$network_id          = 42;
		$domain              = 'install.example.test';
		$original_permalinks = get_option( 'permalink_structure' );

		// Reproduce the installer state with site tables and options but no site registration.
		$this->assertSame( 1, $wpdb->delete( $wpdb->blogs, [ 'blog_id' => 1 ] ) );
		clean_blog_cache( 1 );

		try {
			$permalink_structure = '/articles/%postname%/';
			$wp_rewrite->set_permalink_structure( $permalink_structure );

			$result = populate_network( $network_id, $domain, WP_TESTS_EMAIL, 'Test Network', '/', false, true );

			$this->assertTrue( $result );
			$site = get_site( 1 );
			$this->assertInstanceOf( WP_Site::class, $site );
			$this->assertSame( $network_id, (int) $site->site_id );
			$this->assertSame( $domain, $site->domain );
			$this->assertSame( '/', $site->path );
			$this->assertSame( 1, (int) get_network_option( $network_id, 'main_site' ) );
			$this->assertSame( '', get_network_option( $network_id, 'htaccess_user_section' ) );
			$this->assertSame( $permalink_structure, get_option( 'permalink_structure' ) );
		} finally {
			$wp_rewrite->set_permalink_structure( $original_permalinks );
		}
	}

	/**
	 * Report a failed network or main-site insert.
	 *
	 * @since calmPress 1.0.0
	 *
	 * @dataProvider data_populate_network_insert_failures
	 *
	 * @param string $table Database table where the insert fails.
	 * @param string $error_code Expected error code.
	 */
	public function test_populate_network_reports_insert_failures( string $table, string $error_code ): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/schema.php';

		$insert      = 'INSERT INTO `' . $wpdb->$table . '` ';
		$fail_insert = static function ( string $query ) use ( $insert ): string {
			return str_starts_with( $query, $insert ) ? '' : $query;
		};

		add_filter( 'query', $fail_insert );

		try {
			$result = populate_network( 42, 'install.example.test', WP_TESTS_EMAIL, 'Test Network', '/', false, true );

			$this->assertWPError( $result );
			$this->assertSame( $error_code, $result->get_error_code() );
		} finally {
			remove_filter( 'query', $fail_insert );
		}
	}

	/**
	 * Supply the inserts that create the network and register its main site.
	 *
	 * @since calmPress 1.0.0
	 *
	 * @return array[] Database tables and expected error codes.
	 */
	public static function data_populate_network_insert_failures(): array {
		return [
			'network insert'   => [ 'site', 'network_insert_failed' ],
			'main site insert' => [ 'blogs', 'main_site_insert_failed' ],
		];
	}
}
