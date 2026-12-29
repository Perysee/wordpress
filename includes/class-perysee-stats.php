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
		$data     = is_array( $body ) && isset( $body['data'] ) && is_array( $body['data'] ) ? self::clean( $body['data'] ) : null;
		// A failure is asked again sooner than a success.
		set_transient( $key, array( 'data' => $data ), null === $data ? 2 * MINUTE_IN_SECONDS : 15 * MINUTE_IN_SECONDS );

		return $data;
	}

	/**
	 * What may be kept of an answer: numbers as they are, addresses and texts sanitized, anything else dropped.
	 */
	public static function clean( array $data ) {
		$clean = array();
		foreach ( $data as $key => $value ) {
			$key = is_int( $key ) ? $key : sanitize_text_field( $key );
			if ( is_array( $value ) ) {
				$clean[ $key ] = self::clean( $value );
			} elseif ( is_string( $value ) ) {
				// A path keeps its percent-encoded characters, which sanitize_text_field() removes.
				$clean[ $key ] = 0 === strpos( $value, '/' ) ? esc_url_raw( $value ) : sanitize_text_field( $value );
			} elseif ( is_int( $value ) || is_float( $value ) || is_bool( $value ) || null === $value ) {
				$clean[ $key ] = $value;
			}
		}

		return $clean;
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
	 * A smooth line through the middle of each value, over a box of $width by $height whose top is $max. The curve is
	 * monotone (Fritsch-Carlson), as in Perysee: it never dips below zero nor rises above a value that was measured.
	 *
	 * @param array<int|float> $values
	 */
	public static function curve( array $values, $width, $height, $max ) {
		if ( ! $values ) {
			return '';
		}
		$values = array_values( $values );
		$count  = count( $values );
		$dx     = $width / $count;
		$y      = function ( $value ) use ( $height, $max ) {
			return $height - ( $max > 0 ? min( 1, $value / $max ) : 0 ) * $height;
		};
		$points = array( array( 0, $y( $values[0] ) ) );
		foreach ( $values as $i => $value ) {
			$points[] = array( ( $i + 0.5 ) * $dx, $y( $value ) );
		}
		$points[] = array( $width, $y( $values[ $count - 1 ] ) );
		$last     = count( $points ) - 1;
		$slopes   = array();
		for ( $i = 0; $i < $last; $i++ ) {
			$slopes[] = ( $points[ $i + 1 ][1] - $points[ $i ][1] ) / ( $points[ $i + 1 ][0] - $points[ $i ][0] );
		}
		$tangents = array( $slopes[0] );
		for ( $i = 1; $i < $last; $i++ ) {
			$tangents[] = $slopes[ $i - 1 ] * $slopes[ $i ] <= 0 ? 0 : ( $slopes[ $i - 1 ] + $slopes[ $i ] ) / 2;
		}
		$tangents[] = $slopes[ $last - 1 ];
		foreach ( $slopes as $i => $slope ) {
			if ( 0 == $slope ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- an integer or a float zero.
				$tangents[ $i ]     = 0;
				$tangents[ $i + 1 ] = 0;
				continue;
			}
			$length = hypot( $tangents[ $i ] / $slope, $tangents[ $i + 1 ] / $slope );
			if ( $length > 3 ) {
				$tangents[ $i ]     *= 3 / $length;
				$tangents[ $i + 1 ] *= 3 / $length;
			}
		}
		$n    = function ( $number ) {
			return round( $number, 1 ) + 0;
		};
		$path = 'M' . $n( $points[0][0] ) . ' ' . $n( $points[0][1] );
		for ( $i = 0; $i < $last; $i++ ) {
			list( $ax, $ay ) = $points[ $i ];
			list( $bx, $by ) = $points[ $i + 1 ];
			$third           = ( $bx - $ax ) / 3;
			$path           .= ' C' . $n( $ax + $third ) . ' ' . $n( $ay + $tangents[ $i ] * $third ) . ' ' . $n( $bx - $third ) . ' ' . $n( $by - $tangents[ $i + 1 ] * $third ) . ' ' . $n( $bx ) . ' ' . $n( $by );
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
