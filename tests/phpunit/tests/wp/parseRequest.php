<?php

/**
 * @group wp
 *
 * @covers WP::parse_request
 */
class Tests_WP_ParseRequest extends WP_UnitTestCase {

	/**
	 * @var WP
	 */
	protected $wp;

	public function set_up() {
		parent::set_up();
		$this->wp = new WP();
	}

	/**
	 * Tests the return value of the parse_request() method.
	 *
	 * @ticket 10886
	 */
	public function test_parse_request_returns_bool() {
		// Check that parse_request() returns true by default.
		$this->assertTrue( $this->wp->parse_request() );

		add_filter( 'do_parse_request', '__return_false' );

		// Check that parse_request() returns false if the request was not parsed.
		$this->assertFalse( $this->wp->parse_request() );
	}

	/**
	 * Tests that PHP 8.1 "passing null to non-nullable" deprecation notice
	 * is not thrown when the home URL has no path/trailing slash (default setup).
	 *
	 * Note: This does not test the actual functioning of the parse_request() method.
	 * It just and only tests for/against the deprecation notice.
	 *
	 * @ticket 53635
	 */
	public function test_no_deprecation_notice_when_home_url_has_no_path() {
		// Make sure rewrite rules are not empty.
		$this->set_permalink_structure( '/%year%/%monthnum%/%postname%/' );

		// Make sure the test will function independently of whatever the test user set in wp-tests-config.php.
		add_filter(
			'home_url',
			static function ( $url ) {
				return 'http://example.org';
			}
		);

		$this->wp->parse_request();
		$this->assertSame( '', $this->wp->request );
	}

	/**
	 * Verify permalink parsing strips a subsite prefix with an alternate URL encoding.
	 *
	 * @since calmPress 1.0.0
	 * @group ms-required
	 */
	public function test_parse_request_handles_localized_subsite_prefix(): void {
		global $wp_rewrite;

		$network         = get_network();
		$path            = $network->path . 'caf%C3%A9/';
		$site_id         = self::factory()->blog->create( [ 'path' => $path ] );
		$original_server = $_SERVER;

		switch_to_blog( $site_id );

		try {
			$wp_rewrite->init();
			unset( $_SERVER['PATH_INFO'] );
			$_SERVER['PHP_SELF'] = '/index.php';

			foreach ( [ 'caf%C3%A9', 'caf%c3%a9', 'c%61f%c3%a9', 'café' ] as $segment ) {
				$request_uri            = $network->path . $segment . '/sample-page/?source=network';
				$_SERVER['REQUEST_URI'] = $request_uri;
				$request                = new WP();

				$this->assertTrue( $request->parse_request() );
				$this->assertSame( 'sample-page', $request->query_vars['pagename'] );
				$this->assertSame( $request_uri, $_SERVER['REQUEST_URI'] );
			}
		} finally {
			$_SERVER = $original_server;
			restore_current_blog();
			$wp_rewrite->init();
		}
	}

	/**
	 * Verify a public home URL on a separate domain keeps its request path.
	 *
	 * @since calmPress 1.0.0
	 * @group ms-required
	 */
	public function test_encode_request_path_for_permalink_preserves_mapped_home_path(): void {
		$network   = get_network();
		$path      = $network->path . 'caf%C3%A9/';
		$site_id   = self::factory()->blog->create( [ 'path' => $path ] );
		$requested = $network->path . 'café/sample-page/';
		$encode    = new ReflectionMethod( WP::class, 'encode_request_path_for_permalink' );

		switch_to_blog( $site_id );

		try {
			update_option( 'home', 'https://mapped.example.test' . untrailingslashit( $path ) );
			$this->assertSame( $requested, $encode->invoke( new WP(), $requested, $path ) );
		} finally {
			restore_current_blog();
		}
	}
}
