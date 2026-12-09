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
	 * Register the installed main site and initialize the network configuration.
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
			$result = populate_network( $network_id, $domain, WP_TESTS_EMAIL, 'Test Network', '/', false, true );

			$this->assertTrue( $result );
			$site = get_site( 1 );
			$this->assertInstanceOf( WP_Site::class, $site );
			$this->assertSame( $network_id, (int) $site->site_id );
			$this->assertSame( $domain, $site->domain );
			$this->assertSame( '/', $site->path );
			$this->assertSame( 1, (int) get_network_option( $network_id, 'main_site' ) );
			$this->assertSame( '', get_network_option( $network_id, 'htaccess_user_section' ) );
			$this->assertSame( '/blog/%year%/%monthnum%/%day%/%postname%/', get_option( 'permalink_structure' ) );
		} finally {
			$wp_rewrite->set_permalink_structure( $original_permalinks );
		}
	}
}
