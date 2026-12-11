<?php
/**
 * Public helpers for themes and plugins.
 *
 * @package Perysee
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'perysee_track' ) ) {
	/**
	 * Sends a custom event from PHP: it is written in the page and sent by the tracker, after consent when the
	 * site requires it. Call it before the footer (wp_footer) of the page.
	 *
	 *     perysee_track( 'signup', array( 'props' => array( 'plan' => 'pro' ) ) );
	 *     perysee_track( 'quote_request', array( 'value' => 290 ) );
	 *
	 * @param string $name Event name: a letter, then letters, digits, _ . : - (64 at most).
	 * @param array  $args value (number), props (5 at most, 64 characters each), id (deduplication).
	 * @return bool Whether the event was queued.
	 */
	function perysee_track( $name, array $args = array() ) {
		if ( ! Perysee_Plugin::tracking() ) {
			return false;
		}

		return Perysee_Queue::add( $name, $args );
	}
}
