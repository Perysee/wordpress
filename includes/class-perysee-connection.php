<?php
/**
 * What the instance says about the site: the address of the tracker, the attributes of its snippet (mode, consent,
 * automatic tracking) and its currency. Read when the administrator checks the connection, then once a day, so a
 * change made in Perysee reaches the pages without touching WordPress.
 *
 * @package Perysee
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Perysee_Connection {

	const OPTION = 'perysee_integration';

	const CRON = 'perysee_refresh';

	/** @return array|null {script, attributes, currency, mode, relay, checked_at}. */
	public static function cached() {
		$value = get_option( self::OPTION );

		return is_array( $value ) && ! empty( $value['script'] ) ? $value : null;
	}

	public static function forget() {
		delete_option( self::OPTION );
	}

	/**
	 * Asks the instance, and reports the platform and version of the plugin on the way.
	 *
	 * @return string ok, unknown, unreachable, invalid or incomplete.
	 */
	public static function refresh() {
		$settings = Perysee_Settings::all();
		if ( '' === $settings['instance_url'] || '' === $settings['site_id'] ) {
			return 'incomplete';
		}
		$query = array( 'platform' => 'wordpress', 'version' => PERYSEE_VERSION );
		if ( class_exists( 'WooCommerce' ) ) {
			$query['woocommerce'] = 1;
			if ( $settings['sales'] ) {
				$query['sales'] = 1;
			}
		}
		$url = $settings['instance_url'] . '/api/sites/' . rawurlencode( $settings['site_id'] ) . '/integration?' . http_build_query( $query );
		$headers = array( 'Accept' => 'application/json' );
		// With the relay turned on, the instance is asked whether it accepts the key this server would show.
		if ( $settings['relay'] && '' !== Perysee_Relay::key() ) {
			$headers['Authorization'] = 'Bearer ' . Perysee_Relay::key();
		}
		$response = wp_remote_get( $url, array( 'timeout' => 8, 'redirection' => 0, 'headers' => $headers ) );
		if ( is_wp_error( $response ) ) {
			return 'unreachable';
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 404 === $code ) {
			self::forget();

			return 'unknown';
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $code || ! is_array( $data ) || empty( $data['script'] ) || ! is_array( $data['attributes'] ?? null ) ) {
			return 200 === $code ? 'invalid' : 'unreachable';
		}
		$integration = self::integration( $data );
		if ( null === Perysee_Tag::tracker( $integration, $settings['instance_url'] ) ) {
			return 'invalid';
		}
		update_option( self::OPTION, $integration, true );

		return 'ok';
	}

	/** What is kept of the answer of the instance, every value sanitized before it is stored. */
	public static function integration( array $data ) {
		$attributes = array();
		foreach ( isset( $data['attributes'] ) && is_array( $data['attributes'] ) ? $data['attributes'] : array() as $name => $value ) {
			if ( ! preg_match( '/^data-[a-z][a-z-]{0,40}$/', (string) $name ) || ! is_scalar( $value ) ) {
				continue;
			}
			$value               = (string) $value;
			$attributes[ $name ] = preg_match( '#^(https?://|/)#i', $value ) ? esc_url_raw( $value ) : sanitize_text_field( $value );
		}
		$currency = isset( $data['currency'] ) && is_string( $data['currency'] ) ? strtoupper( $data['currency'] ) : '';

		return array(
			'script'     => isset( $data['script'] ) && is_string( $data['script'] ) ? esc_url_raw( $data['script'] ) : '',
			'attributes' => $attributes,
			'currency'   => preg_match( '/^[A-Z]{3}$/', $currency ) ? $currency : null,
			'mode'       => isset( $data['mode'] ) && is_string( $data['mode'] ) ? sanitize_key( $data['mode'] ) : null,
			'relay'      => isset( $data['relay'] ) && true === $data['relay'],
			'checked_at' => time(),
		);
	}

	/** The "Check the connection" button. */
	public static function check() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You cannot change the settings of Perysee.', 'perysee' ), 403 );
		}
		check_admin_referer( 'perysee_check' );
		$status = self::refresh();
		wp_safe_redirect( add_query_arg( 'perysee-check', $status, admin_url( 'admin.php?page=perysee-settings' ) ) );
		exit;
	}
}
