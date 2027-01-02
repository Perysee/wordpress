<?php
/**
 * The first-party relay: the visitor's browser talks to this WordPress only, which serves the tracker of the instance
 * and passes what it sends on to it, under addresses drawn at random for this site. Content blockers that stop
 * requests to an analytics address do not see one.
 *
 * It is not a proxy anyone can use: it talks to the configured instance only, at fixed addresses, and passes on
 * nothing but events of this site. It tells the instance who the visitor was with the key of the one-click
 * connection, the only way the instance believes it.
 *
 * @package Perysee
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Perysee_Relay {

	/** The random part of the addresses. */
	const PATH = 'perysee_relay_path';

	const SCRIPT = 'perysee_tracker';

	/** What is passed on: the address of the instance and the largest body, by route. */
	const ROUTES = array(
		'e' => array( '/api/collect', 32768 ),
		'm' => array( '/api/vitals', 2048 ),
	);

	public static function boot() {
		add_action( 'rest_api_init', array( __CLASS__, 'register' ) );
		add_filter( 'rest_pre_serve_request', array( __CLASS__, 'serve' ), 10, 4 );
		add_action( 'update_option_' . Perysee_Settings::OPTION, array( __CLASS__, 'changed' ), 10, 2 );
	}

	/** Turned on, connected with a key, and the instance said it accepts that key. */
	public static function active() {
		$connection = Perysee_Connection::cached();

		return Perysee_Settings::get( 'relay' ) && '' !== self::key() && null !== $connection && ! empty( $connection['relay'] );
	}

	/** The key of the one-click connection, the same that sends the counts of the AI robots. */
	public static function key() {
		return (string) get_option( Perysee_Crawlers::KEY );
	}

	public static function path() {
		$path = (string) get_option( self::PATH );
		if ( ! preg_match( '/^[a-z]{8}$/', $path ) ) {
			$path = '';
			for ( $i = 0; $i < 8; $i++ ) {
				$path .= chr( random_int( 97, 122 ) );
			}
			update_option( self::PATH, $path );
		}

		return $path;
	}

	/** The tracker to print, pointed at this site instead of the instance. */
	public static function apply( array $tracker ) {
		$base                                 = self::path() . '/v1/';
		$tracker['src']                       = rest_url( $base . 's' );
		$tracker['attributes']['data-collect']  = rest_url( $base . 'e' );
		$tracker['attributes']['data-measures'] = rest_url( $base . 'm' );

		return $tracker;
	}

	public static function register() {
		if ( ! self::active() ) {
			return;
		}
		$namespace = self::path() . '/v1';
		// Open to visitors: these are the addresses their browsers send to, and what they accept is checked in forward().
		register_rest_route(
			$namespace,
			'/s',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => array( __CLASS__, 'script_response' ),
			)
		);
		foreach ( array_keys( self::ROUTES ) as $route ) {
			register_rest_route(
				$namespace,
				'/' . $route,
				array(
					'methods'             => 'POST',
					'permission_callback' => '__return_true',
					'callback'            => static function ( $request ) use ( $route ) {
						return Perysee_Relay::forward( $request, $route );
					},
				)
			);
		}
	}

	/** The tracker of the instance, kept an hour; empty when the instance gave no script (asked again in 5 minutes). */
	public static function script() {
		$kept = get_transient( self::SCRIPT );
		if ( is_string( $kept ) ) {
			return $kept;
		}
		$connection = Perysee_Connection::cached();
		$tracker    = Perysee_Tag::tracker( (array) $connection, (string) Perysee_Settings::get( 'instance_url' ) );
		if ( null === $tracker ) {
			return '';
		}
		$response = wp_remote_get( $tracker['src'], array( 'timeout' => 5, 'redirection' => 0, 'limit_response_size' => 200000 ) );
		$script   = '';
		if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response )
			&& false !== stripos( (string) wp_remote_retrieve_header( $response, 'content-type' ), 'javascript' ) ) {
			$script = (string) wp_remote_retrieve_body( $response );
		}
		set_transient( self::SCRIPT, $script, '' === $script ? 300 : 3600 );

		return $script;
	}

	public static function script_response() {
		if ( '' === self::script() ) {
			return new WP_REST_Response( null, 502 );
		}
		$response = new WP_REST_Response( null, 200 );
		$response->header( 'Content-Type', 'application/javascript; charset=UTF-8' );
		$response->header( 'Cache-Control', 'public, max-age=3600' );
		$response->header( 'X-Content-Type-Options', 'nosniff' );

		return $response;
	}

	/** These routes answer without the JSON envelope of the REST API: the script as it is, the rest empty. */
	public static function serve( $served, $result, $request, $server ) {
		$prefix = '/' . (string) get_option( self::PATH ) . '/v1/';
		$route  = (string) $request->get_route();
		if ( $served || 0 !== strpos( $route, $prefix ) ) {
			return $served;
		}
		if ( $prefix . 's' === $route && 200 === $result->get_status() ) {
			echo self::script(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the script of the instance the administrator connected, served as JavaScript.
		}

		return true;
	}

	/**
	 * Passes what the tracker sent on to the instance.
	 *
	 * @param WP_REST_Request $request The request of the browser.
	 * @param string          $route   A key of ROUTES.
	 * @return WP_REST_Response The status of the instance, with what the tracker reads of its answer.
	 */
	public static function forward( $request, $route ) {
		list( $address, $limit ) = self::ROUTES[ $route ];
		$body                    = (string) $request->get_body();
		if ( strlen( $body ) > $limit ) {
			return self::answer( 413 );
		}
		$data  = json_decode( $body, true );
		$items = is_array( $data ) && isset( $data[0] ) ? $data : array( $data );
		$site  = (string) Perysee_Settings::get( 'site_id' );
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) || ! isset( $item['site'] ) ) {
				return self::answer( 422 );
			}
			if ( $site !== $item['site'] ) {
				return self::answer( 403 );
			}
		}
		$origin = (string) $request->get_header( 'origin' );
		$agent  = (string) $request->get_header( 'user_agent' );
		if ( '' === $origin || '' === $agent ) {
			return self::answer( 403 );
		}
		$headers = array(
			'Content-Type'        => 'text/plain;charset=UTF-8',
			'Origin'              => $origin,
			'X-Perysee-Relay-Key' => self::key(),
		);
		$visitor = self::visitor();
		if ( '' !== $visitor ) {
			$headers['X-Perysee-Visitor-IP'] = $visitor;
		}
		$response = wp_remote_post(
			Perysee_Settings::get( 'instance_url' ) . $address,
			array(
				'timeout'     => 5,
				'redirection' => 0,
				'user-agent'  => $agent,
				'headers'     => $headers,
				'body'        => $body,
			)
		);
		$status = is_wp_error( $response ) ? 503 : (int) wp_remote_retrieve_response_code( $response );
		// A redirection or a nonsense is an instance that cannot be reached: the tracker waits and sends again.
		if ( $status < 200 || ( $status >= 300 && $status < 400 ) || $status > 599 ) {
			$status = 503;
		}
		$answer = self::answer( $status );
		if ( ! is_wp_error( $response ) ) {
			foreach ( array( 'Retry-After', 'X-Perysee-Truncated', 'X-Perysee-Duplicate' ) as $name ) {
				$value = (string) wp_remote_retrieve_header( $response, strtolower( $name ) );
				if ( '' !== $value ) {
					$answer->header( $name, $value );
				}
			}
		}

		return $answer;
	}

	/**
	 * The address of the visitor as the web server gives it, never from a header a browser can write. Behind a CDN or
	 * a load balancer, have the web server restore it, or use the perysee_visitor_ip filter.
	 */
	private static function visitor() {
		$address = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( $_SERVER['REMOTE_ADDR'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- an address of the server, validated below.

		return (string) filter_var( apply_filters( 'perysee_visitor_ip', $address ), FILTER_VALIDATE_IP );
	}

	private static function answer( $status ) {
		$response = new WP_REST_Response( null, $status );
		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}

	/**
	 * Turned on or off: ask the instance at once whether it accepts the key. The kept script belongs to the instance
	 * it came from.
	 */
	public static function changed( $before, $after ) {
		$toggled = ! empty( $before['relay'] ) !== ! empty( $after['relay'] );
		if ( $toggled || ( $before['instance_url'] ?? '' ) !== ( $after['instance_url'] ?? '' ) ) {
			delete_transient( self::SCRIPT );
		}
		if ( $toggled ) {
			Perysee_Connection::refresh();
		}
	}
}
