<?php

/**
 * Tests for link-template.php and related URL functions.
 *
 * @group url
 */
class Tests_URL extends WP_UnitTestCase {

	/**
	 * Author user ID.
	 *
	 * @var int $author_id
	 */
	public static $author_id;

	public static function wpSetUpBeforeClass( WP_UnitTest_Factory $factory ) {
		self::$author_id = $factory->user->create( array( 'role' => 'author' ) );
	}

	public function set_up() {
		parent::set_up();
		$GLOBALS['pagenow'] = '';
	}

	/**
	 * Checks admin URLs for different paths.
	 *
	 * @since calmPress 1.0.0
	 * @dataProvider data_admin_urls
	 *
	 * @param string $url      Test URL.
	 * @param string $expected Expected result.
	 *
	 * @covers ::admin_url
	 */
	public function test_admin_url( $url, $expected ) {
		$base = set_url_scheme( get_option( 'home' ), 'https' );

		$this->assertSame( $base . $expected, admin_url( $url ) );
	}

	public function data_admin_urls() {
		return array(
			array(
				null,
				'/wp-admin/',
			),
			array(
				0,
				'/wp-admin/',
			),
			array(
				-1,
				'/wp-admin/',
			),
			array(
				'///',
				'/wp-admin/',
			),
			array(
				'',
				'/wp-admin/',
			),
			array(
				'foo',
				'/wp-admin/foo',
			),
			array(
				'/foo',
				'/wp-admin/foo',
			),
			array(
				'/foo/',
				'/wp-admin/foo/',
			),
			array(
				'foo.php',
				'/wp-admin/foo.php',
			),
			array(
				'/foo.php',
				'/wp-admin/foo.php',
			),
			array(
				'/foo.php?bar=1',
				'/wp-admin/foo.php?bar=1',
			),
		);
	}

	/**
	 * Checks home URLs for different paths.
	 *
	 * @since calmPress 1.0.0
	 * @dataProvider data_home_urls
	 *
	 * @param string $url      Test URL.
	 * @param string $expected Expected result.
	 *
	 * @covers ::home_url
	 */
	public function test_home_url( $url, $expected ) {
		$base = set_url_scheme( get_option( 'home' ), 'https' );

		$this->assertSame( $base . $expected, home_url( $url ) );
	}

	public function data_home_urls() {
		return array(
			array(
				null,
				'',
			),
			array(
				0,
				'',
			),
			array(
				-1,
				'',
			),
			array(
				'///',
				'/',
			),
			array(
				'',
				'',
			),
			array(
				'foo',
				'/foo',
			),
			array(
				'/foo',
				'/foo',
			),
			array(
				'/foo/',
				'/foo/',
			),
			array(
				'foo.php',
				'/foo.php',
			),
			array(
				'/foo.php',
				'/foo.php',
			),
			array(
				'/foo.php?bar=1',
				'/foo.php?bar=1',
			),
		);
	}

	/**
	 * Checks that runtime URLs use HTTPS behind a TLS-terminating proxy.
	 *
	 * @since calmPress 1.0.0
	 */
	public function test_is_ssl_behind_proxy(): void {
		$_SERVER['HTTPS'] = 'off';

		$this->assertTrue( is_ssl() );

		foreach ( [ 'dashboard', 'front' ] as $screen ) {
			set_current_screen( $screen );
			$this->assertStringStartsWith( 'https://', home_url() );
			$this->assertStringStartsWith( 'https://', network_home_url() );
		}
	}

	/**
	 * Checks the default HTTPS scheme and explicit scheme overrides.
	 *
	 * @since calmPress 1.0.0
	 * @covers ::set_url_scheme
	 */
	public function test_set_url_scheme() {
		$links = array(
			'http://wordpress.org/',
			'https://wordpress.org/',
			'http://wordpress.org/news/',
			'http://wordpress.org',
		);

		$https_links = array(
			'https://wordpress.org/',
			'https://wordpress.org/',
			'https://wordpress.org/news/',
			'https://wordpress.org',
		);

		$http_links = array(
			'http://wordpress.org/',
			'http://wordpress.org/',
			'http://wordpress.org/news/',
			'http://wordpress.org',
		);

		$relative_links = array(
			'/',
			'/',
			'/news/',
			'',
		);

		$i            = 0;
		foreach ( $links as $link ) {
			$this->assertSame( $https_links[ $i ], set_url_scheme( $link, 'https' ) );
			$this->assertSame( $http_links[ $i ], set_url_scheme( $link, 'http' ) );
			$this->assertSame( $relative_links[ $i ], set_url_scheme( $link, 'relative' ) );

			$_SERVER['HTTPS'] = 'on';
			$this->assertSame( $https_links[ $i ], set_url_scheme( $link ) );

			$_SERVER['HTTPS'] = 'off';
			$this->assertSame( $https_links[ $i ], set_url_scheme( $link ) );

			$this->assertSame( $https_links[ $i ], set_url_scheme( $link, 'admin' ) );
			$this->assertSame( $https_links[ $i ], set_url_scheme( $link, 'login_post' ) );
			$this->assertSame( $https_links[ $i ], set_url_scheme( $link, 'login' ) );
			$this->assertSame( $https_links[ $i ], set_url_scheme( $link, 'rpc' ) );

			++$i;
		}
	}

	/**
	 * @covers ::get_adjacent_post
	 */
	public function test_get_adjacent_post() {
		$now      = time();
		$post_id  = self::factory()->post->create( array( 'post_date' => gmdate( 'Y-m-d H:i:s', $now - 1 ) ) );
		$post_id2 = self::factory()->post->create( array( 'post_date' => gmdate( 'Y-m-d H:i:s', $now ) ) );

		if ( ! isset( $GLOBALS['post'] ) ) {
			$GLOBALS['post'] = null;
		}
		$orig_post       = $GLOBALS['post'];
		$GLOBALS['post'] = get_post( $post_id2 );

		$p = get_adjacent_post();
		$this->assertInstanceOf( 'WP_Post', $p );
		$this->assertSame( $post_id, $p->ID );

		// The same again to make sure a cached query returns the same result.
		$p = get_adjacent_post();
		$this->assertInstanceOf( 'WP_Post', $p );
		$this->assertSame( $post_id, $p->ID );

		// Test next.
		$p = get_adjacent_post( false, '', false );
		$this->assertSame( '', $p );

		unset( $GLOBALS['post'] );
		$this->assertNull( get_adjacent_post() );

		$GLOBALS['post'] = $orig_post;
	}

	/**
	 * Test get_adjacent_post returns the next private post when the author is the currently logged in user.
	 *
	 * @ticket 30287
	 *
	 * @covers ::get_adjacent_post
	 */
	public function test_get_adjacent_post_should_return_private_posts_belonging_to_the_current_user() {
		$u       = self::$author_id;
		$old_uid = get_current_user_id();
		wp_set_current_user( $u );

		$now = time();
		$p1  = self::factory()->post->create(
			array(
				'post_author' => $u,
				'post_status' => 'private',
				'post_date'   => gmdate( 'Y-m-d H:i:s', $now - 1 ),
			)
		);
		$p2  = self::factory()->post->create(
			array(
				'post_author' => $u,
				'post_date'   => gmdate( 'Y-m-d H:i:s', $now ),
			)
		);

		if ( ! isset( $GLOBALS['post'] ) ) {
			$GLOBALS['post'] = null;
		}
		$orig_post = $GLOBALS['post'];

		$GLOBALS['post'] = get_post( $p2 );

		$p = get_adjacent_post();
		$this->assertSame( $p1, $p->ID );

		$GLOBALS['post'] = $orig_post;
		wp_set_current_user( $old_uid );
	}

	/**
	 * @ticket 30287
	 *
	 * @covers ::get_adjacent_post
	 */
	public function test_get_adjacent_post_should_return_private_posts_belonging_to_other_users_if_the_current_user_can_read_private_posts() {
		$u1      = self::$author_id;
		$u2      = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$old_uid = get_current_user_id();
		wp_set_current_user( $u2 );

		$now = time();
		$p1  = self::factory()->post->create(
			array(
				'post_author' => $u1,
				'post_status' => 'private',
				'post_date'   => gmdate( 'Y-m-d H:i:s', $now - 1 ),
			)
		);
		$p2  = self::factory()->post->create(
			array(
				'post_author' => $u1,
				'post_date'   => gmdate( 'Y-m-d H:i:s', $now ),
			)
		);

		if ( ! isset( $GLOBALS['post'] ) ) {
			$GLOBALS['post'] = null;
		}
		$orig_post = $GLOBALS['post'];

		$GLOBALS['post'] = get_post( $p2 );

		$p = get_adjacent_post();
		$this->assertSame( $p1, $p->ID );

		$GLOBALS['post'] = $orig_post;
		wp_set_current_user( $old_uid );
	}

	/**
	 * @ticket 30287
	 *
	 * @covers ::get_adjacent_post
	 */
	public function test_get_adjacent_post_should_not_return_private_posts_belonging_to_other_users_if_the_current_user_cannot_read_private_posts() {
		$u1      = self::$author_id;
		$u2      = self::factory()->user->create( array( 'role' => 'author' ) );
		$old_uid = get_current_user_id();
		wp_set_current_user( $u2 );

		$now = time();
		$p1  = self::factory()->post->create(
			array(
				'post_author' => $u1,
				'post_date'   => gmdate( 'Y-m-d H:i:s', $now - 2 ),
			)
		);
		$p2  = self::factory()->post->create(
			array(
				'post_author' => $u1,
				'post_status' => 'private',
				'post_date'   => gmdate( 'Y-m-d H:i:s', $now - 1 ),
			)
		);
		$p3  = self::factory()->post->create(
			array(
				'post_author' => $u1,
				'post_date'   => gmdate( 'Y-m-d H:i:s', $now ),
			)
		);

		if ( ! isset( $GLOBALS['post'] ) ) {
			$GLOBALS['post'] = null;
		}
		$orig_post = $GLOBALS['post'];

		$GLOBALS['post'] = get_post( $p3 );

		$p = get_adjacent_post();
		$this->assertSame( $p1, $p->ID );

		$GLOBALS['post'] = $orig_post;
		wp_set_current_user( $old_uid );
	}

	/**
	 * Test that *_url functions handle paths with ".."
	 *
	 * @ticket 19032
	 *
	 * @covers ::site_url
	 * @covers ::home_url
	 * @covers ::admin_url
	 * @covers ::network_admin_url
	 * @covers ::user_admin_url
	 * @covers ::includes_url
	 * @covers ::network_site_url
	 * @covers ::network_home_url
	 * @covers ::content_url
	 * @covers ::plugins_url
	 */
	public function test_url_functions_for_dots_in_paths() {
		$functions = array(
			'site_url',
			'home_url',
			'admin_url',
			'network_admin_url',
			'user_admin_url',
			'includes_url',
			'network_site_url',
			'network_home_url',
			'content_url',
			'plugins_url',
		);

		foreach ( $functions as $function ) {
			$this->assertSame(
				call_user_func( $function, '/' ) . '../',
				call_user_func( $function, '../' )
			);
			$this->assertSame(
				call_user_func( $function, '/' ) . 'something...here',
				call_user_func( $function, 'something...here' )
			);
		}

		// These functions accept a blog ID argument.
		foreach ( array( 'get_site_url', 'get_home_url', 'get_admin_url' ) as $function ) {
			$this->assertSame(
				call_user_func( $function, null, '/' ) . '../',
				call_user_func( $function, null, '../' )
			);
			$this->assertSame(
				call_user_func( $function, null, '/' ) . 'something...here',
				call_user_func( $function, null, 'something...here' )
			);
		}
	}

	/**
	 * Test get_adjacent_post with posts having identical post_date.
	 *
	 * @ticket 8107
	 * @covers ::get_adjacent_post
	 */
	public function test_get_adjacent_post_with_identical_dates() {
		$identical_date = gmdate( 'Y-m-d H:i:s', time() );

		// Create 3 posts with identical dates but different IDs.
		$post_ids = array();
		for ( $i = 1; $i <= 3; $i++ ) {
			$post_ids[] = self::factory()->post->create(
				array(
					'post_title' => "Identical Post $i",
					'post_date'  => $identical_date,
				)
			);
		}

		// Test from the middle post (2nd post).
		$GLOBALS['post'] = get_post( $post_ids[1] );

		// Previous post should be the 1st post (lower ID, same date).
		$previous = get_adjacent_post( false, '', true );
		$this->assertInstanceOf( 'WP_Post', $previous );
		$this->assertSame( $post_ids[0], $previous->ID );

		// Next post should be the 3rd post (higher ID, same date).
		$next = get_adjacent_post( false, '', false );
		$this->assertInstanceOf( 'WP_Post', $next );
		$this->assertSame( $post_ids[2], $next->ID );

		// Test from the first post.
		$GLOBALS['post'] = get_post( $post_ids[0] );

		// Previous should be empty (no earlier posts).
		$previous = get_adjacent_post( false, '', true );
		$this->assertSame( '', $previous );

		// Next should be the 2nd post.
		$next = get_adjacent_post( false, '', false );
		$this->assertInstanceOf( 'WP_Post', $next );
		$this->assertSame( $post_ids[1], $next->ID );

		// Test from the last post.
		$GLOBALS['post'] = get_post( $post_ids[2] );

		// Previous should be the 2nd post.
		$previous = get_adjacent_post( false, '', true );
		$this->assertInstanceOf( 'WP_Post', $previous );
		$this->assertSame( $post_ids[1], $previous->ID );

		// Next should be empty (no later posts).
		$next = get_adjacent_post( false, '', false );
		$this->assertSame( '', $next );
	}
}
