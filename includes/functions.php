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

if ( ! function_exists( 'perysee_consent_link' ) ) {
	/**
	 * A link that opens the consent banner again, for the footer or the privacy page of a theme. The shortcode
	 * [perysee_consent_link label="…"] writes the same link; any element with data-perysee-consent-open works too.
	 *
	 * @param string $label Text of the link; "Manage my consent" by default.
	 * @return string Escaped HTML.
	 */
	function perysee_consent_link( $label = '' ) {
		return Perysee_Consent::link( $label );
	}
}
