<?php
/**
 * Router of the test server: redirects each `/to-<target>.jpg` path, and serves `/image.jpg`.
 *
 * @package templates-patterns-collection
 */

$redirects = array(
	'/to-own.jpg'      => '/image.jpg',
	'/to-metadata.jpg' => 'http://169.254.169.254/latest/image.jpg',
	'/to-shared.jpg'   => 'http://100.100.100.200/image.jpg',
	'/to-dns.jpg'      => 'http://dns.google/image.jpg',
);
$path      = (string) parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH );

if ( isset( $redirects[ $path ] ) ) {
	header( 'Location: ' . $redirects[ $path ], true, 301 );
} elseif ( $path === '/image.jpg' ) {
	// A 1x1 GIF, which image functions read whatever the extension.
	header( 'Content-Type: image/gif' );
	echo base64_decode( 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7' );
} else {
	http_response_code( 404 );
}

return true;
