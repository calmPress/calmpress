<?php
/**
 * Tests for database upgrade entry points.
 *
 * @package calmPress
 * @since calmPress 1.0.0
 */

/**
 * WordPress source-version checks for database upgrades.
 *
 * @since calmPress 1.0.0
 * @group admin
 */
class Tests_Admin_DatabaseUpgrade extends WP_UnitTestCase {

	/**
	 * Load the database upgrade entry points.
	 *
	 * @since calmPress 1.0.0
	 */
	public function set_up() {
		parent::set_up();
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	}

	/**
	 * Verify an older WordPress database is rejected before the upgrade runs.
	 *
	 * @since calmPress 1.0.0
	 */
	public function test_wp_upgrade_rejects_database_older_than_wordpress_59(): void {
		global $wp_current_db_version;

		$previous_db_version = $wp_current_db_version;
		update_option( 'db_version', 51916 );

		$this->expectException( WPDieException::class );
		$this->expectExceptionCode( 409 );

		try {
			wp_upgrade();
		} finally {
			$wp_current_db_version = $previous_db_version;
		}
	}

	/**
	 * Verify a WordPress 5.9 database is upgraded to the current calmPress version.
	 *
	 * @since calmPress 1.0.0
	 */
	public function test_upgrade_all_accepts_wordpress_59_database(): void {
		global $wp_current_db_version;

		$previous_db_version = $wp_current_db_version;
		update_option( 'db_version', 51917 );
		delete_option( 'calmpress_db_version' );
		add_filter( 'flush_rewrite_rules_hard', '__return_false' );

		try {
			upgrade_all();

			$this->assertSame( calmpress_version(), get_option( 'calmpress_db_version' ) );
			$this->assertTrue( (bool) get_option( 'db_upgraded' ) );
		} finally {
			$wp_current_db_version = $previous_db_version;
			remove_filter( 'flush_rewrite_rules_hard', '__return_false' );
		}
	}
}
