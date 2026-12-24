<?php
/**
 * The figures of the site, read from the API of the instance with the read token, on this server, and kept 15
 * minutes. The pure functions shape them for the screens and are tested without WordPress.
 *
 * @package Perysee
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Perysee_Stats {

	const VERSION_OPTION = 'perysee_stats_version';

	const PERIODS = array( 7, 28, 90 );

	public static function forget() {
		update_option( self::VERSION_OPTION, (string) time(), false );
		Perysee_Dashboard::forget();
	}

	/**
	 * One answer of the API, or null when it could not be read (no token, refused, unreachable, or an instance too
	 * old to know the route).
	 */
	public static function get( $path, array $query ) {
		$instance = (string) Perysee_Settings::get( 'instance_url' );
		$token    = Perysee_Dashboard::token();
		if ( '' === $instance || '' === $token ) {
			return null;
		}
		$url    = $instance . '/api/v1/' . $path . '?' . http_build_query( $query );
		$key    = 'perysee_s_' . md5( $url . '|' . get_option( self::VERSION_OPTION, '' ) );
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached['data'];
		}
		$response = wp_remote_get( $url, array( 'timeout' => 8, 'redirection' => 0, 'headers' => array( 'Accept' => 'application/json', 'Authorization' => 'Bearer ' . $token ) ) );
		$code     = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		$body     = 200 === $code ? json_decode( (string) wp_remote_retrieve_body( $response ), true ) : null;
		$data     = is_array( $body ) && isset( $body['data'] ) && is_array( $body['data'] ) ? $body['data'] : null;
		// A failure is asked again sooner than a success.
		set_transient( $key, array( 'data' => $data ), null === $data ? 2 * MINUTE_IN_SECONDS : 15 * MINUTE_IN_SECONDS );

		return $data;
	}

	/** @return array{from: string, to: string} The last $days days, today included, in the timezone of WordPress. */
	public static function range( $days, $today ) {
		$to = new DateTimeImmutable( $today );

		return array( 'from' => $to->modify( '-' . ( (int) $days - 1 ) . ' days' )->format( 'Y-m-d' ), 'to' => $to->format( 'Y-m-d' ) );
	}

	/** Change in percent, null when nothing came before. */
	public static function change( $value, $previous ) {
		return null === $value || null === $previous || $previous <= 0 ? null : (int) round( ( $value - $previous ) * 100 / $previous );
	}

	/**
	 * The path of a staircase: one step per value, over a box of $width by $height whose top is $max.
	 *
	 * @param array<int|float> $values
	 */
	public static function steps( array $values, $width, $height, $max ) {
		if ( ! $values ) {
			return '';
		}
		$values = array_values( $values );
		$dx     = $width / count( $values );
		$y      = function ( $value ) use ( $height, $max ) {
			return round( $height - ( $max > 0 ? min( 1, $value / $max ) : 0 ) * $height, 1 );
		};
		$path = 'M0 ' . $y( $values[0] );
		foreach ( $values as $i => $value ) {
			$path .= ' V' . $y( $value ) . ' H' . round( ( $i + 1 ) * $dx, 1 );
		}

		return $path;
	}

	/** The rounded top of an axis: 1, 2, 5 times a power of ten, at or above the value. */
	public static function ceiling( $value ) {
		if ( $value <= 0 ) {
			return 10;
		}
		$power = pow( 10, floor( log10( $value ) ) );
		foreach ( array( 1, 2, 5, 10 ) as $step ) {
			if ( $value <= $step * $power ) {
				return (int) max( 1, $step * $power );
			}
		}

		return (int) ( 10 * $power );
	}

	/**
	 * The values of one property of an event, the most frequent first.
	 *
	 * @return array<int, array{value: string, count: int}>
	 */
	public static function property( $report, $key, $limit = 5 ) {
		foreach ( is_array( $report ) && isset( $report['keys'] ) ? $report['keys'] : array() as $entry ) {
			if ( isset( $entry['key'], $entry['values'] ) && $entry['key'] === $key ) {
				$rows = array();
				foreach ( $entry['values'] as $row ) {
					if ( isset( $row['value'], $row['count'] ) && '(other)' !== $row['value'] ) {
						$rows[] = array( 'value' => (string) $row['value'], 'count' => (int) $row['count'] );
					}
				}

				return array_slice( $rows, 0, $limit );
			}
		}

		return array();
	}
}
