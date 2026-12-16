<?php
require_once ABSPATH . 'wp-admin/includes/file.php';

/**
 * @group upload
 * @group media
 */
class Tests_Upload extends WP_UnitTestCase {

	public $siteurl;

	public function set_up() {
		parent::set_up();
		$this->reset_options();
	}

	private function reset_options() {
		// System defaults.
		update_option( 'upload_path', 'wp-content/uploads' );
		update_option( 'upload_url_path', '' );
		update_option( 'uploads_use_yearmonth_folders', 1 );
	}

	public function test_upload_dir_default() {
		// wp_upload_dir() with default parameters.
		$info   = wp_upload_dir();
		$subdir = date_format( date_create( 'now' ), '/Y/m' );

		$this->assertSame( get_option( 'home' ) . '/wp-content/uploads' . $subdir, $info['url'] );
		$this->assertSame( ABSPATH . 'wp-content/uploads' . $subdir, $info['path'] );
		$this->assertSame( $subdir, $info['subdir'] );
		$this->assertFalse( $info['error'] );
	}

	public function test_upload_dir_relative() {
		// wp_upload_dir() with a relative upload path that is not 'wp-content/uploads'.
		update_option( 'upload_path', 'foo/bar' );
		$info   = _wp_upload_dir();
		$subdir = date_format( date_create( 'now' ), '/Y/m' );

		$this->assertSame( get_option( 'home' ) . '/foo/bar' . $subdir, $info['url'] );
		$this->assertSame( ABSPATH . 'foo/bar' . $subdir, $info['path'] );
		$this->assertSame( $subdir, $info['subdir'] );
		$this->assertFalse( $info['error'] );
	}

	/**
	 * @ticket 5953
	 */
	public function test_upload_dir_absolute() {
		$path = get_temp_dir() . 'wp-unit-test';

		// wp_upload_dir() with an absolute upload path.
		update_option( 'upload_path', $path );

		// Doesn't make sense to use an absolute file path without setting the url path.
		update_option( 'upload_url_path', '/baz' );

		// Use `_wp_upload_dir()` directly to bypass caching and work with the changed options.
		// It doesn't create the /year/month directories.
		$info   = _wp_upload_dir();
		$subdir = date_format( date_create( 'now' ), '/Y/m' );

		$this->assertSame( '/baz' . $subdir, $info['url'] );
		$this->assertSame( $path . $subdir, $info['path'] );
		$this->assertSame( $subdir, $info['subdir'] );
		$this->assertFalse( $info['error'] );
	}

	public function test_upload_dir_no_yearnum() {
		update_option( 'uploads_use_yearmonth_folders', 0 );

		// Use `_wp_upload_dir()` directly to bypass caching and work with the changed options.
		$info = _wp_upload_dir();

		$this->assertSame( get_option( 'home' ) . '/wp-content/uploads', $info['url'] );
		$this->assertSame( ABSPATH . 'wp-content/uploads', $info['path'] );
		$this->assertSame( '', $info['subdir'] );
		$this->assertFalse( $info['error'] );
	}

	public function test_upload_path_absolute() {
		update_option( 'upload_url_path', 'http://' . WP_TESTS_DOMAIN . '/asdf' );

		// Use `_wp_upload_dir()` directly to bypass caching and work with the changed options.
		// It doesn't create the /year/month directories.
		$info   = _wp_upload_dir();
		$subdir = date_format( date_create( 'now' ), '/Y/m' );

		$this->assertSame( 'http://' . WP_TESTS_DOMAIN . '/asdf' . $subdir, $info['url'] );
		$this->assertSame( ABSPATH . 'wp-content/uploads' . $subdir, $info['path'] );
		$this->assertSame( $subdir, $info['subdir'] );
		$this->assertFalse( $info['error'] );
	}

	public function test_upload_dir_empty() {
		// Upload path setting is empty - it should default to 'wp-content/uploads'.
		update_option( 'upload_path', '' );

		// Use `_wp_upload_dir()` directly to bypass caching and work with the changed options.
		// It doesn't create the /year/month directories.
		$info   = _wp_upload_dir();
		$subdir = date_format( date_create( 'now' ), '/Y/m' );

		$this->assertSame( get_option( 'home' ) . '/wp-content/uploads' . $subdir, $info['url'] );
		$this->assertSame( ABSPATH . 'wp-content/uploads' . $subdir, $info['path'] );
		$this->assertSame( $subdir, $info['subdir'] );
		$this->assertFalse( $info['error'] );
	}

	/**
	 * Both upload APIs reject reserved names before filename sanitization.
	 *
	 * @since calmPress 1.0.0
	 */
	public function test_upload_apis_reject_reserved_names(): void {
		foreach ( [ '.htaccess', '.hidden.txt', 'WP-CONFIG.PHP', 'wp-config.php', 'wp config.php' ] as $name ) {
			$upload = wp_upload_bits( $name, null, 'sample' );
			$this->assertNotEmpty( $upload['error'], $name );

			$temp = wp_tempnam( 'upload-test' );
			file_put_contents( $temp, 'sample' );

			try {
				$file   = [ 'name' => $name, 'tmp_name' => $temp, 'error' => 0 ];
				$upload = wp_handle_sideload( $file, [ 'test_form' => false, 'test_type' => false ] );
				$this->assertNotEmpty( $upload['error'], $name );
			} finally {
				unlink( $upload['file'] ?? $temp );
			}
		}
	}

	/**
	 * A file with an unknown extension keeps its contents and receives a generic MIME type.
	 *
	 * @since calmPress 1.0.0
	 */
	public function test_wp_upload_bits_accepts_unknown_extension(): void {
		$upload = wp_upload_bits( 'example.cpunknown', null, 'sample' );
		$this->assertFalse( $upload['error'] );

		try {
			$this->assertSame( 'application/octet-stream', $upload['type'] );
			$this->assertSame( 'sample', file_get_contents( $upload['file'] ) );
		} finally {
			unlink( $upload['file'] );
		}
	}

	/**
	 * Sideloads accept files with an extension outside the MIME mapping.
	 *
	 * @since calmPress 1.0.0
	 */
	public function test_wp_handle_sideload_accepts_unknown_extension(): void {
		$temp = wp_tempnam( 'upload-test' );
		file_put_contents( $temp, 'sample' );

		try {
			$file   = [ 'name' => 'example.cpunknown', 'tmp_name' => $temp, 'error' => 0 ];
			$upload = wp_handle_sideload( $file, [ 'test_form' => false ] );
			$this->assertSame( 'application/octet-stream', $upload['type'] );
			$this->assertSame( 'sample', file_get_contents( $upload['file'] ) );
		} finally {
			unlink( $upload['file'] ?? $temp );
		}
	}

	/**
	 * Plugins can restrict uploads to their own MIME list or request standard validation.
	 *
	 * @since calmPress 1.0.0
	 */
	public function test_wp_handle_sideload_respects_type_overrides(): void {
		$images = [ 'mimes' => [ 'png' => 'image/png' ] ];
		$temp   = wp_tempnam( 'upload-test' );
		file_put_contents( $temp, 'Plain text sample.' );

		try {
			$file   = [ 'name' => 'sample.txt', 'tmp_name' => $temp, 'error' => 0 ];
			$upload = wp_handle_sideload( $file, $images + [ 'test_form' => false ] );
			$this->assertNotEmpty( $upload['error'] );

			$file['name'] = 'sample.cpunknown';
			$upload       = wp_handle_sideload( $file, [ 'test_form' => false, 'test_type' => true ] );
			$this->assertNotEmpty( $upload['error'] );

			$upload = wp_handle_sideload( $file, $images + [ 'test_form' => false, 'test_type' => false ] );
			$this->assertSame( '', $upload['type'] );
			$this->assertFileExists( $upload['file'] );
		} finally {
			unlink( $upload['file'] ?? $temp );
		}
	}

	/**
	 * A file matching the plugin's MIME list retains its type.
	 *
	 * @since calmPress 1.0.0
	 */
	public function test_wp_handle_sideload_accepts_plugin_allowed_type(): void {
		$temp = wp_tempnam( 'upload-test' );
		file_put_contents( $temp, 'Plain text sample.' );

		try {
			$file   = [ 'name' => 'sample.txt', 'tmp_name' => $temp, 'error' => 0 ];
			$upload = wp_handle_sideload( $file, [ 'test_form' => false, 'mimes' => [ 'txt' => 'text/plain' ] ] );
			$this->assertSame( 'text/plain', $upload['type'] );
		} finally {
			unlink( $upload['file'] ?? $temp );
		}
	}
}
