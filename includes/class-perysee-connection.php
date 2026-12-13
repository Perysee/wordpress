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

	/** @return array|null {script, attributes, currency, mode, checked_at}. */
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
		$response = wp_remote_get( $url, array( 'timeout' => 8, 'redirection' => 0, 'headers' => array( 'Accept' => 'application/json' ) ) );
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
		$integration = array(
			'script'     => (string) $data['script'],
			'attributes' => array_filter( $data['attributes'], 'is_scalar' ),
			'currency'   => isset( $data['currency'] ) && is_string( $data['currency'] ) ? strtoupper( substr( $data['currency'], 0, 3 ) ) : null,
			'mode'       => isset( $data['mode'] ) && is_string( $data['mode'] ) ? $data['mode'] : null,
			'checked_at' => time(),
		);
		if ( null === Perysee_Tag::tracker( $integration, $settings['instance_url'] ) ) {
			return 'invalid';
		}
		update_option( self::OPTION, $integration, true );

		return 'ok';
	}

	/** The "Check the connection" button. */
	public static function check() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You cannot change the settings of Perysee.', 'perysee' ), 403 );
		}
		check_admin_referer( 'perysee_check' );
		$status = self::refresh();
		wp_safe_redirect( add_query_arg( 'perysee-check', $status, admin_url( 'options-general.php?page=perysee' ) ) );
		exit;
	}
}
