<?php
/**
 * Response handler for uploads that browsers could interpret as active content.
 *
 * @package calmPress
 * @since 1.0.0
 */

// Apache prefixes the rewrite variable with REDIRECT_ when it dispatches the request to this file.
$relative_path = $_SERVER['REDIRECT_CALMPRESS_MEDIA'] ?? '';

if ( '' === $relative_path || preg_match( '~(?:^|/)\.~', $relative_path ) ) {
	http_response_code( 404 );
	exit;
}

$method = $_SERVER['REQUEST_METHOD'];

if ( 'GET' !== $method && 'HEAD' !== $method ) {
	header( 'Allow: GET, HEAD' );
	http_response_code( 405 );
	exit;
}

$uploads = realpath( dirname( __DIR__ ) . '/wp-content/uploads' );

if ( false === $uploads ) {
	http_response_code( 404 );
	exit;
}

// Check the resolved path as well, since a symlink can point outside uploads or to a hidden file.
$file = realpath( $uploads . '/' . $relative_path );

if ( false === $file || ! str_starts_with( $file, $uploads . '/' ) ) {
	http_response_code( 404 );
	exit;
}

$extensions = [ 'html', 'htm', 'xhtml', 'svg', 'svgz', 'xml', 'js', 'mjs' ];

if ( str_contains( substr( $file, strlen( $uploads ) ), '/.' ) || ! is_file( $file ) ) {
	http_response_code( 404 );
	exit;
}

foreach ( [ $relative_path, $file ] as $path ) {
	if ( ! in_array( strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ), $extensions, true ) ) {
		http_response_code( 404 );
		exit;
	}
}

$stream = @fopen( $file, 'rb' );

if ( false === $stream ) {
	http_response_code( 404 );
	exit;
}

// Restrict SVG documents even when visitors open the image URL directly.
$extension = strtolower( pathinfo( $relative_path, PATHINFO_EXTENSION ) );

if ( 'svg' === $extension || 'svgz' === $extension ) {
	header( 'Content-Type: image/svg+xml' );
	header( 'Content-Disposition: inline' );
	header( "Content-Security-Policy: sandbox; default-src 'none'; style-src 'unsafe-inline'; img-src data:" );

	if ( 'svgz' === $extension ) {
		header( 'Content-Encoding: gzip' );
	}
} else {
	$filename = rawurlencode( basename( $relative_path ) );
	header( 'Content-Type: application/octet-stream' );
	header( "Content-Disposition: attachment; filename*=UTF-8''" . $filename );
}

header( 'X-Content-Type-Options: nosniff' );
header( 'Content-Length: ' . fstat( $stream )['size'] );

if ( 'GET' === $method ) {
	fpassthru( $stream );
}

fclose( $stream );
