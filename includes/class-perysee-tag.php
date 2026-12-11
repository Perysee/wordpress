<?php
/**
 * What the plugin writes in a page: the tracker, the 404 marker and the queued events. Pure functions of their
 * input, so they are tested without WordPress.
 *
 * @package Perysee
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Perysee_Tag {

	/** Event names the tracker accepts (lueur.js). */
	const EVENT_NAME = '/^[a-zA-Z][a-zA-Z0-9_.:-]{0,63}$/';

	const PROPERTY_KEY = '/^[a-z][a-z0-9_]{0,31}$/';

	/**
	 * The tracker tag, from what the integration endpoint of the instance returned.
	 *
	 * @param array  $integration {script: string, attributes: array<string, string>}.
	 * @param string $instance_url The address of the instance in the settings: the script must live there.
	 * @return string Empty when the integration is missing or does not belong to the instance.
	 */
	public static function script( array $integration, $instance_url ) {
		$script = isset( $integration['script'] ) && is_string( $integration['script'] ) ? $integration['script'] : '';
		if ( '' === $script || ! self::same_origin( $script, $instance_url ) ) {
			return '';
		}
		$html = '<script defer crossorigin="anonymous" referrerpolicy="no-referrer" src="' . esc_url( $script ) . '"';
		$attributes = isset( $integration['attributes'] ) && is_array( $integration['attributes'] ) ? $integration['attributes'] : array();
		$attributes['data-platform'] = 'wordpress';
		$attributes['data-plugin-version'] = PERYSEE_VERSION;
		foreach ( $attributes as $name => $value ) {
			if ( ! is_string( $name ) || ! preg_match( '/^data-[a-z][a-z-]{0,40}$/', $name ) || ! is_scalar( $value ) ) {
				continue;
			}
			$html .= ' ' . $name . '="' . esc_attr( (string) $value ) . '"';
		}

		return $html . '></script>';
	}

	/** The marker the tracker reads to send a "not found" event (data-not-found="auto"). */
	public static function not_found() {
		return '<meta name="perysee:status" content="404">';
	}

	/**
	 * Keeps what the tracker would keep of an event, so the page never carries a value it would refuse.
	 *
	 * @param string $name Event name.
	 * @param array  $args {value?: number, props?: array<string, scalar>, id?: string}.
	 * @return array|null [name, args] or null when the name is not valid.
	 */
	public static function event( $name, array $args = array() ) {
		if ( ! is_string( $name ) || ! preg_match( self::EVENT_NAME, $name ) ) {
			return null;
		}
		$clean = array();
		if ( isset( $args['value'] ) && is_numeric( $args['value'] ) && $args['value'] >= 0 && $args['value'] <= 1e9 ) {
			$clean['value'] = round( (float) $args['value'], 2 );
		}
		if ( isset( $args['id'] ) && is_scalar( $args['id'] ) && preg_match( '/^[\x21-\x7e]{1,64}$/', (string) $args['id'] ) ) {
			$clean['id'] = (string) $args['id'];
		}
		if ( isset( $args['props'] ) && is_array( $args['props'] ) ) {
			$props = array();
			foreach ( $args['props'] as $key => $value ) {
				$key = strtolower( trim( (string) $key ) );
				if ( count( $props ) >= 5 || ! preg_match( self::PROPERTY_KEY, $key ) || ! is_scalar( $value ) || is_bool( $value ) && false === $value ) {
					continue;
				}
				$text = trim( is_bool( $value ) ? 'true' : (string) $value );
				if ( '' === $text ) {
					continue;
				}
				$props[ $key ] = self::cut( $text, 64 );
			}
			if ( $props ) {
				$clean['props'] = $props;
			}
		}

		return array( $name, $clean );
	}

	/**
	 * The queued events, pushed to the tracker's queue: it works before and after the deferred script has run.
	 *
	 * @param array $events List of [name, args] from event().
	 */
	public static function queue( array $events ) {
		if ( ! $events ) {
			return '';
		}
		$lines = array();
		foreach ( $events as $event ) {
			$args = $event[1] ? $event[1] : new stdClass();
			$lines[] = 'q.push(["track",' . self::json( $event[0] ) . ',' . self::json( $args ) . ']);';
		}

		return '<script>(function(){var q=window.lueur=window.lueur||[];' . implode( '', $lines ) . '})();</script>';
	}

	/** JSON that cannot close the script element nor start an HTML comment. */
	public static function json( $value ) {
		return (string) wp_json_encode( $value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES );
	}

	/** At most $length characters (not bytes), without cutting one in half. */
	public static function cut( $text, $length ) {
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $text, 0, $length, 'UTF-8' );
		}
		preg_match( '/^.{0,' . (int) $length . '}/us', $text, $match );

		return isset( $match[0] ) ? $match[0] : '';
	}

	private static function same_origin( $url, $instance_url ) {
		$a = wp_parse_url( $url );
		$b = wp_parse_url( $instance_url );
		if ( ! is_array( $a ) || ! is_array( $b ) || ! isset( $a['scheme'], $a['host'], $b['scheme'], $b['host'] ) ) {
			return false;
		}
		$port = function ( $parts ) {
			return isset( $parts['port'] ) ? (int) $parts['port'] : ( 'https' === strtolower( $parts['scheme'] ) ? 443 : 80 );
		};

		return in_array( strtolower( $a['scheme'] ), array( 'https', 'http' ), true ) && strtolower( $a['scheme'] ) === strtolower( $b['scheme'] )
			&& strtolower( $a['host'] ) === strtolower( $b['host'] ) && $port( $a ) === $port( $b );
	}
}
