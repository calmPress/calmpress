<?php
/**
 * HTTPS migration functions.
 *
 * @package WordPress
 * @since 5.7.0
 */

/**
 * Reports whether automatic HTTPS replacement is enabled.
 *
 * @since 5.7.0
 * @since calmPress 1.0.0 Always returns false for compatibility with WordPress plugins.
 *
 * @return bool Always false.
 */
function wp_should_replace_insecure_home_url() {
	return false;
}

/**
 * Returns the original content for plugins that use this function as a filter.
 *
 * @since 5.7.0
 * @since calmPress 1.0.0 Preserves URLs as stored.
 *
 * @param string $content Content supplied by the caller.
 *
 * @return string Unchanged content.
 */
function wp_replace_insecure_home_url( $content ) {
	return $content;
}

/**
 * Reports a successful HTTPS migration to WordPress plugins.
 *
 * @since 5.7.0
 * @since calmPress 1.0.0 Always returns true because calmPress requires HTTPS.
 *
 * @return bool Always true.
 */
function wp_update_urls_to_https() {
	return true;
}
