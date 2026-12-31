<?php
/**
 * "Are my pages measured?": the server opens one page of each kind, as a visitor would, and looks for the tracker.
 *
 * @package Perysee
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Perysee_Check {

	const OPTION = 'perysee_page_check';

	public static function boot() {
		add_action( 'admin_post_perysee_pages', array( __CLASS__, 'run' ) );
	}

	/**
	 * What one page shows.
	 *
	 * @return string ok, missing, delayed (an optimiser holds the script back) or unreachable.
	 */
	public static function read( $code, $html, $site_id ) {
		if ( ! in_array( (int) $code, array( 200, 404 ), true ) || '' === (string) $html ) {
			return 'unreachable';
		}
		if ( ! preg_match_all( '/<script\b[^>]*>/i', (string) $html, $tags ) ) {
			return 'missing';
		}
		foreach ( $tags[0] as $tag ) {
			if ( false !== strpos( $tag, 'data-site="' . $site_id . '"' ) ) {
				// Delayed scripts keep their tag but lose their address or their type.
				return preg_match( '/\stype=["\'](?!text\/javascript|module)[^"\']*["\']/i', $tag ) || ! preg_match( '/\ssrc=/i', $tag ) ? 'delayed' : 'ok';
			}
		}

		return 'missing';
	}

	/** @return array<int, array{label: string, url: string}> One page of each kind the site has. */
	public static function pages() {
		$pages = array( array( 'label' => __( 'Home page', 'perysee' ), 'url' => home_url( '/' ) ) );
		foreach ( array( 'post' => __( 'Post', 'perysee' ), 'page' => __( 'Page', 'perysee' ), 'product' => __( 'Product', 'perysee' ) ) as $type => $label ) {
			$found = get_posts( array( 'post_type' => $type, 'post_status' => 'publish', 'numberposts' => 1, 'has_password' => false ) );
			if ( $found ) {
				$pages[] = array( 'label' => $label . ' « ' . wp_strip_all_tags( get_the_title( $found[0] ) ) . ' »', 'url' => get_permalink( $found[0] ) );
			}
		}
		if ( function_exists( 'wc_get_page_permalink' ) ) {
			$pages[] = array( 'label' => __( 'Shop', 'perysee' ), 'url' => wc_get_page_permalink( 'shop' ) );
		}
		$pages[] = array( 'label' => __( '404 page', 'perysee' ), 'url' => home_url( '/perysee-missing-' . wp_generate_password( 8, false ) ) );

		return $pages;
	}

	public static function run() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You cannot change the settings of Perysee.', 'perysee' ), 403 );
		}
		check_admin_referer( 'perysee_pages' );
		$site    = (string) Perysee_Settings::get( 'site_id' );
		$results = array();
		foreach ( self::pages() as $page ) {
			// Without cookies: what an anonymous visitor is served.
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- the filter of WordPress itself for requests to its own site.
			$response  = wp_remote_get( $page['url'], array( 'timeout' => 10, 'redirection' => 3, 'cookies' => array(), 'sslverify' => apply_filters( 'https_local_ssl_verify', false ) ) );
			$results[] = $page + array( 'state' => is_wp_error( $response ) ? 'unreachable' : self::read( wp_remote_retrieve_response_code( $response ), wp_remote_retrieve_body( $response ), $site ) );
		}
		update_option( self::OPTION, array( 'at' => time(), 'pages' => $results ), false );
		wp_safe_redirect( admin_url( 'admin.php?page=perysee-settings&tab=tracking#perysee-pages' ) );
		exit;
	}
}
