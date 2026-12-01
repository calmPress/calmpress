<?php
/**
 * Multisite utility tests.
 *
 * @package calmPress
 * @since calmPress 1.0.0
 */

use calmpress\site\Utils;

/**
 * Tests for site utilities.
 *
 * @since calmPress 1.0.0
 * @group multisite
 * @group ms-required
 */
class Tests_Site_Utils extends WP_UnitTestCase {

	/**
	 * Verify routing decodes only the site segment and rejects encoded separators.
	 *
	 * @since calmPress 1.0.0
	 */
	public function test_canonical_request_path_preserves_segment_boundaries(): void {
		$this->assertSame( '/base/caf%C3%A9/post%2Fpart', Utils::canonical_request_path( '/base/caf%c3%a9/post%2Fpart', '/base/' ) );

		foreach ( [ 'café', 'CAFÉ', 'CAF%C3%89' ] as $directory_name ) {
			$this->assertSame( '/base/caf%C3%A9/news/', Utils::canonical_request_path( '/base/' . $directory_name . '/news/', '/base/' ) );
		}

		foreach ( [ 'caf%2Fnews', 'caf%252Fnews', 'caf%5Cnews', 'caf%00', 'caf%FF' ] as $segment ) {
			$this->assertFalse( Utils::canonical_request_path( '/base/' . $segment . '/', '/base/' ) );
		}
	}
}
