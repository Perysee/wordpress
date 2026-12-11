<?php
/**
 * The few WordPress functions the tested classes call, with the behaviour of WordPress. What the plugin writes in a
 * page is tested here; the hooks are tested in a real WordPress (see TESTING.md).
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'PERYSEE_VERSION', '0.1.0' );

function esc_attr( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}

function esc_url( $url ) {
	$url = (string) $url;

	return preg_match( '#^https?://#i', $url ) ? htmlspecialchars( str_replace( ' ', '%20', $url ), ENT_QUOTES, 'UTF-8' ) : '';
}

function wp_json_encode( $value, $flags = 0 ) {
	return json_encode( $value, $flags );
}

function wp_parse_url( $url ) {
	return parse_url( $url );
}

function wp_salt( $scheme = 'auth' ) {
	return 'test-salt-' . $scheme;
}

function wp_strip_all_tags( $text ) {
	return trim( strip_tags( (string) $text ) );
}

require __DIR__ . '/../includes/class-perysee-tag.php';
require __DIR__ . '/../includes/class-perysee-queue.php';
require __DIR__ . '/../includes/class-perysee-woocommerce.php';
