<?php
/**
 * The settings of the plugin, under Settings > Perysee.
 *
 * @package Perysee
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Perysee_Settings {

	const OPTION = 'perysee_settings';

	const DEFAULTS = array(
		'instance_url'   => '',
		'site_id'        => '',
		'excluded_roles' => array( 'administrator', 'editor' ),
		'sales'          => true,
		'add_to_cart'    => true,
		'begin_checkout' => true,
		'relay'          => false,
	);

	/** @return array The settings, with the defaults for what was never saved. */
	public static function all() {
		$saved = get_option( self::OPTION, array() );

		return array_merge( self::DEFAULTS, Perysee_Consent::DEFAULTS, is_array( $saved ) ? $saved : array() );
	}

	public static function get( $key ) {
		$all = self::all();

		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Cleans what the form sent: the address of the instance (https, or http on a local machine), the public
	 * identifier of the site (a UUID), existing roles, and the WooCommerce options.
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$clean = self::all();
		$url = isset( $input['instance_url'] ) ? esc_url_raw( trim( (string) $input['instance_url'] ), array( 'https', 'http' ) ) : '';
		$clean['instance_url'] = self::instance_url( $url );
		$site = isset( $input['site_id'] ) ? strtolower( trim( (string) $input['site_id'] ) ) : '';
		$clean['site_id'] = preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $site ) ? $site : '';
		$roles = array_keys( wp_roles()->get_names() );
		$clean['excluded_roles'] = array_values( array_intersect( isset( $input['excluded_roles'] ) && is_array( $input['excluded_roles'] ) ? array_map( 'strval', $input['excluded_roles'] ) : array(), $roles ) );
		foreach ( array( 'sales', 'add_to_cart', 'begin_checkout', 'relay' ) as $flag ) {
			$clean[ $flag ] = ! empty( $input[ $flag ] );
		}
		$clean = array_merge( $clean, Perysee_Consent::sanitize( $input, current_user_can( 'unfiltered_html' ), $clean ) );
		foreach ( array( 'consent_accent', 'consent_background' ) as $color ) {
			if ( isset( $input[ $color ] ) && '' !== trim( (string) $input[ $color ] ) && '' === $clean[ $color ] ) {
				add_settings_error( self::OPTION, $color, __( 'A colour is written as #rrggbb, for example #1d4ed8. The default colour is used instead.', 'perysee' ) );
			}
		}
		if ( '' !== $site && '' === $clean['site_id'] ) {
			add_settings_error( self::OPTION, 'site_id', __( 'The site identifier is the UUID shown in Perysee, under the tracking snippet (data-site).', 'perysee' ) );
		}
		if ( isset( $input['instance_url'] ) && '' !== trim( (string) $input['instance_url'] ) && '' === $clean['instance_url'] ) {
			add_settings_error( self::OPTION, 'instance_url', __( 'The address of Perysee must start with https://.', 'perysee' ) );
		}
		self::save_token( $input );
		// What the instance returned belongs to the previous address or site.
		$before = self::all();
		if ( $before['instance_url'] !== $clean['instance_url'] || $before['site_id'] !== $clean['site_id'] ) {
			Perysee_Connection::forget();
			Perysee_Dashboard::forget();
		}

		return $clean;
	}

	/**
	 * The API token goes to its own option, never into the settings: it is not loaded on every page and never
	 * printed back. An empty field keeps it; removing it is an explicit choice.
	 */
	private static function save_token( array $input ) {
		if ( ! empty( $input['clear_api_token'] ) ) {
			delete_option( Perysee_Dashboard::TOKEN_OPTION );
			Perysee_Dashboard::forget();

			return;
		}
		$typed = isset( $input['api_token'] ) ? trim( (string) $input['api_token'] ) : '';
		if ( '' === $typed ) {
			return;
		}
		$token = Perysee_Dashboard::clean_token( $typed );
		if ( '' === $token ) {
			add_settings_error( self::OPTION, 'api_token', __( 'This does not look like a Perysee API token: copy it again from Perysee (API access).', 'perysee' ) );

			return;
		}
		update_option( Perysee_Dashboard::TOKEN_OPTION, $token, false );
		Perysee_Dashboard::forget();
	}

	/** The address of the instance without path, query nor trailing slash; https unless the host is local. */
	public static function instance_url( $url ) {
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || empty( $parts['scheme'] ) ) {
			return '';
		}
		$scheme = strtolower( $parts['scheme'] );
		$local = in_array( strtolower( $parts['host'] ), array( 'localhost', '127.0.0.1', '[::1]' ), true ) || '.test' === substr( strtolower( $parts['host'] ), -5 );
		if ( 'https' !== $scheme && ! ( 'http' === $scheme && $local ) ) {
			return '';
		}
		$path = isset( $parts['path'] ) ? rtrim( $parts['path'], '/' ) : '';

		return $scheme . '://' . strtolower( $parts['host'] ) . ( isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '' ) . $path;
	}
}
