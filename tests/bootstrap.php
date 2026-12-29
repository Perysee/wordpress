<?php
/**
 * The few WordPress functions the tested classes call, with the behaviour of WordPress. What the plugin writes in a
 * page is tested here; the hooks are tested in a real WordPress (see TESTING.md).
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'PERYSEE_VERSION', '0.1.1' );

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

function __( $text, $domain = 'default' ) {
	return $text;
}

function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}

function esc_html__( $text, $domain = 'default' ) {
	return esc_html( $text );
}

function apply_filters( $hook, $value ) {
	return $value;
}

function sanitize_text_field( $text ) {
	$text = preg_replace( '#<(script|style)[^>]*?>.*?</\\1>#si', '', (string) $text );

	return trim( preg_replace( '/\s+/', ' ', strip_tags( $text ) ) );
}

function sanitize_textarea_field( $text ) {
	return trim( strip_tags( (string) $text ) );
}

function sanitize_key( $key ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
}

function esc_url_raw( $url ) {
	$url = str_replace( ' ', '%20', (string) $url );

	return preg_match( '#^(https?://|/)#i', $url ) ? preg_replace( '/[<>"]/', '', $url ) : '';
}

function sanitize_hex_color( $color ) {
	return preg_match( '/^#([A-Fa-f0-9]{3}){1,2}$/', (string) $color ) ? $color : null;
}

require __DIR__ . '/../includes/class-perysee-tag.php';
require __DIR__ . '/../includes/class-perysee-consent.php';
require __DIR__ . '/../includes/class-perysee-dashboard.php';
require __DIR__ . '/../includes/class-perysee-queue.php';
require __DIR__ . '/../includes/class-perysee-woocommerce.php';
require __DIR__ . '/../includes/class-perysee-stats.php';
require __DIR__ . '/../includes/class-perysee-paths.php';
require __DIR__ . '/../includes/class-perysee-check.php';
require __DIR__ . '/../includes/class-perysee-connect.php';
require __DIR__ . '/../includes/class-perysee-crawlers.php';
require __DIR__ . '/../includes/class-perysee-connection.php';
