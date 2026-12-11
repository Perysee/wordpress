<?php
/**
 * Events waiting to be written in the page. An event raised during a request that ends in a redirection (a product
 * added to the cart without JavaScript) is kept in the WooCommerce session or a short cookie-less transient
 * until the next page.
 *
 * @package Perysee
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Perysee_Queue {

	/** @var array List of [name, args]. */
	private static $events = array();

	public static function add( $name, array $args = array() ) {
		$event = Perysee_Tag::event( $name, $args );
		if ( null === $event ) {
			return false;
		}
		// The same purchase twice in one page is one purchase; the server deduplicates by id anyway.
		foreach ( self::$events as $queued ) {
			if ( $queued === $event ) {
				return true;
			}
		}
		self::$events[] = $event;

		return true;
	}

	/** Keeps an event for the next page of this visitor (WooCommerce session), when there is one. */
	public static function defer( $name, array $args = array() ) {
		$event = Perysee_Tag::event( $name, $args );
		if ( null === $event || ! function_exists( 'WC' ) || ! WC()->session ) {
			return false;
		}
		$later = WC()->session->get( 'perysee_events', array() );
		$later = is_array( $later ) ? array_slice( $later, -9 ) : array();
		$later[] = $event;
		WC()->session->set( 'perysee_events', $later );

		return true;
	}

	/** @return array The events of this page, and those kept from the previous one. */
	public static function take() {
		$events = self::$events;
		self::$events = array();
		if ( function_exists( 'WC' ) && WC()->session ) {
			$later = WC()->session->get( 'perysee_events', array() );
			if ( is_array( $later ) && $later ) {
				WC()->session->set( 'perysee_events', array() );
				$events = array_merge( $later, $events );
			}
		}

		return $events;
	}

	public static function reset() {
		self::$events = array();
	}
}
