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

// A memory of options and transients, and the requests the server would make, for the classes that keep or send things.
$GLOBALS['perysee_options'] = array();
$GLOBALS['perysee_transients'] = array();
$GLOBALS['perysee_requests'] = array();
$GLOBALS['perysee_response'] = null;

function get_option( $name, $default = false ) {
	return array_key_exists( $name, $GLOBALS['perysee_options'] ) ? $GLOBALS['perysee_options'][ $name ] : $default;
}

function update_option( $name, $value, $autoload = null ) {
	$GLOBALS['perysee_options'][ $name ] = $value;

	return true;
}

function get_transient( $name ) {
	return array_key_exists( $name, $GLOBALS['perysee_transients'] ) ? $GLOBALS['perysee_transients'][ $name ] : false;
}

function delete_transient( $name ) {
	unset( $GLOBALS['perysee_transients'][ $name ] );

	return true;
}

function set_transient( $name, $value, $seconds = 0 ) {
	$GLOBALS['perysee_transients'][ $name ] = $value;

	return true;
}

function rest_url( $path = '' ) {
	return 'https://www.example.com/wp-json/' . ltrim( $path, '/' );
}

function perysee_remote( $method, $url, $args ) {
	$GLOBALS['perysee_requests'][] = array( 'method' => $method, 'url' => $url ) + $args;

	return $GLOBALS['perysee_response'];
}

function wp_remote_get( $url, $args = array() ) {
	return perysee_remote( 'GET', $url, $args );
}

function wp_remote_post( $url, $args = array() ) {
	return perysee_remote( 'POST', $url, $args );
}

function is_wp_error( $thing ) {
	return null === $thing;
}

function wp_remote_retrieve_response_code( $response ) {
	return $response['code'];
}

function wp_remote_retrieve_body( $response ) {
	return isset( $response['body'] ) ? $response['body'] : '';
}

function wp_remote_retrieve_header( $response, $name ) {
	return isset( $response['headers'][ $name ] ) ? $response['headers'][ $name ] : '';
}

final class WP_REST_Response {

	public $status;

	public $headers = array();

	public function __construct( $data = null, $status = 200 ) {
		$this->status = $status;
	}

	public function header( $name, $value ) {
		$this->headers[ $name ] = $value;
	}
}

require __DIR__ . '/../includes/class-perysee-settings.php';
require __DIR__ . '/../includes/class-perysee-relay.php';
