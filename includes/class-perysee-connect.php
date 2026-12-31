<?php
/**
 * One-click connection: the administrator agrees on a screen of their Perysee, which sends back a single-use code.
 * This server trades it, with a verifier that never left it (PKCE), for the site identifier and a read token.
 *
 * @package Perysee
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Perysee_Connect {

	const PENDING = 'perysee_connect_';

	const LIFETIME = 900;

	public static function boot() {
		add_action( 'admin_post_perysee_connect', array( __CLASS__, 'start' ) );
		add_action( 'admin_post_perysee_disconnect', array( __CLASS__, 'disconnect' ) );
		add_action( 'admin_init', array( __CLASS__, 'callback' ) );
	}

	/** base64url of the SHA-256 of the verifier. */
	public static function challenge( $verifier ) {
		return rtrim( strtr( base64_encode( hash( 'sha256', (string) $verifier, true ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- PKCE.
	}

	/** The screen of the instance that asks the person to agree. */
	public static function authorize_url( $instance, $return, $state, $verifier ) {
		return $instance . '/connect/wordpress?' . http_build_query(
			array(
				'return'    => $return,
				'state'     => $state,
				'challenge' => self::challenge( $verifier ),
			)
		);
	}

	/**
	 * What the exchange answered, when it is complete.
	 *
	 * @return array{site_id: string, token: string}|null
	 */
	public static function grant( $code, $answer ) {
		if ( 200 !== (int) $code || ! is_array( $answer ) || empty( $answer['site_id'] ) || empty( $answer['token'] ) ) {
			return null;
		}
		$site = strtolower( (string) $answer['site_id'] );
		if ( ! preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $site ) || '' === Perysee_Dashboard::clean_token( $answer['token'] ) ) {
			return null;
		}

		$grant = array( 'site_id' => $site, 'token' => Perysee_Dashboard::clean_token( $answer['token'] ) );
		// Absent from a Perysee older than the AI crawlers report.
		if ( isset( $answer['crawl_key'] ) && preg_match( '/^pck_[A-Za-z0-9_-]{43}$/', (string) $answer['crawl_key'] ) ) {
			$grant['crawl_key'] = $answer['crawl_key'];
		}

		return $grant;
	}

	private static function page( array $query = array() ) {
		return add_query_arg( $query, admin_url( 'admin.php?page=perysee-connect' ) );
	}

	private static function guard( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You cannot change the settings of Perysee.', 'perysee' ), 403 );
		}
		check_admin_referer( $action );
	}

	/** "Connect": keeps the address, a state and a verifier, then goes to the instance. */
	public static function start() {
		self::guard( 'perysee_connect' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() has just checked the nonce.
		$typed    = isset( $_POST['instance_url'] ) ? esc_url_raw( sanitize_text_field( wp_unslash( $_POST['instance_url'] ) ), array( 'https', 'http' ) ) : '';
		$instance = Perysee_Settings::instance_url( $typed );
		if ( '' === $instance ) {
			wp_safe_redirect( self::page( array( 'perysee-connect' => 'address' ) ) );
			exit;
		}
		$state    = wp_generate_password( 32, false );
		$verifier = wp_generate_password( 64, false );
		set_transient( self::PENDING . get_current_user_id(), array( 'instance' => $instance, 'state' => $state, 'verifier' => $verifier ), self::LIFETIME );
		wp_redirect( self::authorize_url( $instance, admin_url( 'admin.php?page=perysee-connect' ), $state, $verifier ) ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- the address the administrator just typed.
		exit;
	}

	/** Back from the instance: the state must be the one this person started with. */
	public static function callback() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the state is the protection.
		if ( ! isset( $_GET['page'], $_GET['state'] ) || 'perysee-connect' !== $_GET['page'] || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$key     = self::PENDING . get_current_user_id();
		$pending = get_transient( $key );
		if ( ! is_array( $pending ) || ! hash_equals( $pending['state'], sanitize_text_field( wp_unslash( $_GET['state'] ) ) ) ) {
			wp_safe_redirect( self::page( array( 'perysee-connect' => 'expired' ) ) );
			exit;
		}
		delete_transient( $key );
		$code = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
		// phpcs:enable
		if ( '' === $code ) {
			wp_safe_redirect( self::page( array( 'perysee-connect' => 'denied' ) ) );
			exit;
		}
		$response = wp_remote_post(
			$pending['instance'] . '/api/connect/exchange',
			array(
				'timeout'     => 10,
				'redirection' => 0,
				'headers'     => array( 'Accept' => 'application/json' ),
				'body'        => array( 'code' => $code, 'verifier' => $pending['verifier'] ),
			)
		);
		$grant    = is_wp_error( $response ) ? null : self::grant( wp_remote_retrieve_response_code( $response ), json_decode( (string) wp_remote_retrieve_body( $response ), true ) );
		if ( null === $grant ) {
			wp_safe_redirect( self::page( array( 'perysee-connect' => 'failed' ) ) );
			exit;
		}
		$settings                 = Perysee_Settings::all();
		$settings['instance_url'] = $pending['instance'];
		$settings['site_id']      = $grant['site_id'];
		// Written as they are: the sanitizer reads a form, not these values.
		remove_all_filters( 'sanitize_option_' . Perysee_Settings::OPTION );
		update_option( Perysee_Settings::OPTION, $settings );
		update_option( Perysee_Dashboard::TOKEN_OPTION, $grant['token'], false );
		Perysee_Crawlers::forget();
		if ( isset( $grant['crawl_key'] ) ) {
			update_option( Perysee_Crawlers::KEY, $grant['crawl_key'], false );
		}
		Perysee_Connection::forget();
		Perysee_Stats::forget();
		$status = Perysee_Connection::refresh();
		wp_safe_redirect( 'ok' === $status ? admin_url( 'admin.php?page=perysee&perysee-connected=1' ) : self::page( array( 'perysee-connect' => $status ) ) );
		exit;
	}

	public static function disconnect() {
		self::guard( 'perysee_disconnect' );
		delete_option( Perysee_Dashboard::TOKEN_OPTION );
		Perysee_Crawlers::forget();
		Perysee_Connection::forget();
		Perysee_Stats::forget();
		wp_safe_redirect( self::page() );
		exit;
	}
}
