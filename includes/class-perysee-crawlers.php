<?php
/**
 * The robots of AI services run no script, so the tracker never sees them: WordPress recognises them by the name they
 * announce, counts the pages they fetch and sends the counts to Perysee once an hour. Nothing about people is kept,
 * and a page a cache serves before WordPress runs is not counted.
 *
 * @package Perysee
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Perysee_Crawlers {

	const KEY = 'perysee_crawl_key';

	const BUFFER = 'perysee_crawls';

	const CRON = 'perysee_crawls_send';

	const BOTS = array( 'GPTBot', 'OAI-SearchBot', 'ChatGPT-User', 'ClaudeBot', 'Claude-User', 'Claude-SearchBot', 'PerplexityBot', 'Perplexity-User', 'MistralAI-User', 'DuckAssistBot', 'CCBot', 'Bytespider', 'Amazonbot', 'Applebot', 'meta-externalagent' );

	/** Robot and page pairs kept between two sends, which is also the most one send carries. */
	const LIMIT = 100;

	public static function boot() {
		add_action( 'template_redirect', array( __CLASS__, 'record' ), 99 );
		add_action( self::CRON, array( __CLASS__, 'send' ) );
	}

	/** The robot an agent string announces, or ''. */
	public static function robot( $agent ) {
		foreach ( self::BOTS as $bot ) {
			if ( false !== stripos( (string) $agent, $bot ) ) {
				return $bot;
			}
		}

		return '';
	}

	/** The counts with one more fetch; a new pair past the limit is left out until the next send. */
	public static function add( array $buffer, $bot, $path ) {
		$key = $bot . "\n" . $path;
		if ( isset( $buffer[ $key ] ) ) {
			$buffer[ $key ]['count']++;
		} elseif ( count( $buffer ) < self::LIMIT ) {
			$buffer[ $key ] = array( 'bot' => $bot, 'path' => $path, 'count' => 1 );
		}

		return $buffer;
	}

	/** The path of an address, without its query. */
	public static function path( $uri ) {
		$parts = wp_parse_url( (string) $uri );
		$path  = is_array( $parts ) && isset( $parts['path'] ) ? $parts['path'] : '';

		return '/' . substr( ltrim( $path, '/' ), 0, 500 );
	}

	public static function record() {
		$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$bot   = self::robot( $agent );
		if ( '' === $bot || ! get_option( self::KEY ) || is_404() || is_preview() || ! isset( $_SERVER['REQUEST_URI'] ) ) {
			return;
		}
		$buffer = get_option( self::BUFFER, array() );
		update_option( self::BUFFER, self::add( is_array( $buffer ) ? $buffer : array(), $bot, self::path( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) ) ), false );
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_single_event( time() + HOUR_IN_SECONDS, self::CRON );
		}
	}

	/** Sends what was counted; a send that fails is kept for the next one. */
	public static function send() {
		$buffer   = get_option( self::BUFFER, array() );
		$key      = (string) get_option( self::KEY );
		$settings = Perysee_Settings::all();
		if ( ! is_array( $buffer ) || ! $buffer || '' === $key || '' === $settings['instance_url'] || '' === $settings['site_id'] ) {
			return;
		}
		delete_option( self::BUFFER );
		$response = wp_remote_post(
			$settings['instance_url'] . '/api/crawls',
			array(
				'timeout'     => 8,
				'redirection' => 0,
				'headers'     => array( 'Authorization' => 'Bearer ' . $key, 'Content-Type' => 'application/json' ),
				'body'        => wp_json_encode( array( 'site' => $settings['site_id'], 'hits' => array_values( $buffer ) ) ),
			)
		);
		if ( is_wp_error( $response ) || 429 === (int) wp_remote_retrieve_response_code( $response ) || 500 <= (int) wp_remote_retrieve_response_code( $response ) ) {
			update_option( self::BUFFER, $buffer, false );
			wp_schedule_single_event( time() + HOUR_IN_SECONDS, self::CRON );
		}
	}

	/** Disconnected: nothing more is counted nor kept. */
	public static function forget() {
		delete_option( self::KEY );
		delete_option( self::BUFFER );
		wp_clear_scheduled_hook( self::CRON );
	}
}
