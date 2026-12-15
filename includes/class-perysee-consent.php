<?php
/**
 * The consent banner of Perysee: a basic banner the site owner adjusts in the settings (texts, position, colours),
 * restyles with CSS, or replaces with a template of the theme (perysee/consent-banner.php). It asks only for the
 * statistics of Perysee: the choice goes to the tracker (lueur.push(['consent', …])) and is kept in a first-party
 * cookie, read in the browser so that cached pages keep working.
 *
 * @package Perysee
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Perysee_Consent {

	const MODES = array( 'banner', 'wp_consent_api', 'manual' );

	const POSITIONS = array( 'bar', 'left', 'right' );

	const DEFAULTS = array(
		'consent_mode'       => 'banner',
		'consent_title'      => '',
		'consent_text'       => '',
		'consent_accept'     => '',
		'consent_refuse'     => '',
		'consent_more'       => '',
		'consent_position'   => 'bar',
		'consent_accent'     => '',
		'consent_background' => '',
		'consent_radius'     => '',
		'consent_css'        => '',
	);

	/** The custom CSS is cut there: a stylesheet, not a page. */
	const CSS_LIMIT = 20000;

	const HANDLE = 'perysee-consent';

	public static function boot() {
		// Perysee reads the statistics category of the WP Consent API (mode wp_consent_api) and writes it (banner).
		add_filter( 'wp_consent_api_registered_' . plugin_basename( PERYSEE_FILE ), '__return_true' );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'wp_footer', array( __CLASS__, 'footer' ), 20 );
		add_shortcode( 'perysee_consent_link', array( __CLASS__, 'shortcode' ) );
	}

	/** Whether the site waits for consent: what the instance says, and yes when it says nothing, as the tracker does. */
	public static function required( $integration ) {
		if ( ! is_array( $integration ) ) {
			return false;
		}
		$attributes = isset( $integration['attributes'] ) && is_array( $integration['attributes'] ) ? $integration['attributes'] : array();

		return ! isset( $attributes['data-consent-required'] ) || 'false' !== strtolower( (string) $attributes['data-consent-required'] );
	}

	/** The banner of the plugin is used: the site waits for consent and the plugin is the one asking. */
	public static function active( array $settings, $integration ) {
		return 'banner' === ( $settings['consent_mode'] ?? 'banner' ) && self::required( $integration );
	}

	/** The consent tool of the site decides, through the WP Consent API, and the site waits for consent. */
	public static function bridged( array $settings, $integration ) {
		return 'wp_consent_api' === ( $settings['consent_mode'] ?? 'banner' ) && self::required( $integration );
	}

	/**
	 * The texts of the banner: the saved ones, or the defaults, in the language of the site.
	 *
	 * @return array{title: string, text: string, accept: string, refuse: string, more: string, privacy_url: string}
	 */
	public static function texts( array $settings, $privacy_url ) {
		$defaults = array(
			'title'  => __( 'Audience statistics', 'perysee' ),
			'text'   => __( 'With your consent, we measure the visits of this site to improve it. The statistics stay with us and are never shared nor used for advertising. You can change your choice at any time.', 'perysee' ),
			'accept' => __( 'Accept', 'perysee' ),
			'refuse' => __( 'Decline', 'perysee' ),
			'more'   => __( 'Privacy policy', 'perysee' ),
		);
		$texts = array();
		foreach ( $defaults as $key => $default ) {
			$saved = isset( $settings[ 'consent_' . $key ] ) ? trim( (string) $settings[ 'consent_' . $key ] ) : '';
			$texts[ $key ] = '' !== $saved ? $saved : $default;
		}
		$texts['privacy_url'] = (string) $privacy_url;

		return apply_filters( 'perysee_consent_texts', $texts );
	}

	/**
	 * Cleans the consent part of the settings form. The custom CSS changes only for people allowed to write HTML;
	 * for the others the previous value stays.
	 */
	public static function sanitize( array $input, $can_write_html, array $previous = array() ) {
		$previous = array_merge( self::DEFAULTS, $previous );
		$clean = array();
		$mode = isset( $input['consent_mode'] ) ? (string) $input['consent_mode'] : 'banner';
		$clean['consent_mode'] = in_array( $mode, self::MODES, true ) ? $mode : 'banner';
		foreach ( array( 'title', 'accept', 'refuse', 'more' ) as $key ) {
			$clean[ 'consent_' . $key ] = isset( $input[ 'consent_' . $key ] ) ? substr( sanitize_text_field( (string) $input[ 'consent_' . $key ] ), 0, 120 ) : '';
		}
		$clean['consent_text'] = isset( $input['consent_text'] ) ? substr( sanitize_textarea_field( (string) $input['consent_text'] ), 0, 1000 ) : '';
		$position = isset( $input['consent_position'] ) ? (string) $input['consent_position'] : 'bar';
		$clean['consent_position'] = in_array( $position, self::POSITIONS, true ) ? $position : 'bar';
		foreach ( array( 'accent', 'background' ) as $key ) {
			$color = isset( $input[ 'consent_' . $key ] ) ? sanitize_hex_color( trim( (string) $input[ 'consent_' . $key ] ) ) : null;
			$clean[ 'consent_' . $key ] = is_string( $color ) ? strtolower( $color ) : '';
		}
		$radius = isset( $input['consent_radius'] ) ? trim( (string) $input['consent_radius'] ) : '';
		$clean['consent_radius'] = '' === $radius || ! is_numeric( $radius ) ? '' : max( 0, min( 24, (int) $radius ) );
		if ( $can_write_html ) {
			$css = isset( $input['consent_css'] ) ? (string) $input['consent_css'] : '';
			// Without "<", nothing can close the <style> element it is printed in; ">" stays for child selectors.
			$clean['consent_css'] = substr( trim( str_replace( '<', '', wp_strip_all_tags( $css ) ) ), 0, self::CSS_LIMIT );
		} else {
			$clean['consent_css'] = (string) $previous['consent_css'];
		}

		return $clean;
	}

	/** The CSS variables given by the simple settings, then the custom CSS, which can override anything. */
	public static function style( array $settings ) {
		$variables = array();
		if ( ! empty( $settings['consent_accent'] ) ) {
			$variables[] = '--perysee-consent-accent:' . $settings['consent_accent'];
		}
		if ( ! empty( $settings['consent_background'] ) ) {
			$variables[] = '--perysee-consent-background:' . $settings['consent_background'];
		}
		if ( isset( $settings['consent_radius'] ) && '' !== $settings['consent_radius'] ) {
			$variables[] = '--perysee-consent-radius:' . (int) $settings['consent_radius'] . 'px';
		}
		$css = $variables ? '.perysee-consent{' . implode( ';', $variables ) . '}' : '';
		$custom = isset( $settings['consent_css'] ) ? trim( (string) $settings['consent_css'] ) : '';

		return trim( $css . "\n" . $custom );
	}

	/** The template of the theme when it has one, otherwise the one of the plugin. */
	public static function template_path( $theme_template ) {
		$path = is_string( $theme_template ) && '' !== $theme_template && is_file( $theme_template ) ? $theme_template : dirname( __DIR__ ) . '/templates/consent-banner.php';

		return apply_filters( 'perysee_consent_template', $path );
	}

	/** The banner, hidden: the script shows it when the visitor has not chosen yet. */
	public static function render( array $texts, $position, $template ) {
		$position = in_array( $position, self::POSITIONS, true ) ? $position : 'bar';
		ob_start();
		( static function ( $template, $texts, $position ) {
			include $template;
		} )( $template, $texts, $position );

		return (string) ob_get_clean();
	}

	/** A link that opens the banner again, so that a visitor can withdraw as easily as they accepted. */
	public static function link( $label ) {
		$label = '' !== trim( (string) $label ) ? (string) $label : __( 'Manage my consent', 'perysee' );

		return '<a href="#" class="perysee-consent-link" data-perysee-consent-open>' . esc_html( $label ) . '</a>';
	}

	public static function shortcode( $attributes ) {
		$attributes = is_array( $attributes ) ? $attributes : array();

		return self::link( isset( $attributes['label'] ) ? (string) $attributes['label'] : '' );
	}

	/** On the pages of the site: the banner of the plugin is used and not switched off for this page. */
	public static function shown() {
		return Perysee_Plugin::tracking() && self::active( Perysee_Settings::all(), Perysee_Connection::cached() ) && apply_filters( 'perysee_consent_enabled', true );
	}

	public static function enqueue() {
		if ( Perysee_Plugin::tracking() && self::bridged( Perysee_Settings::all(), Perysee_Connection::cached() ) ) {
			// After the API's own script when it is there; without it the tracker keeps waiting for consent.
			$dependencies = wp_script_is( 'wp-consent-api', 'registered' ) ? array( 'wp-consent-api' ) : array();
			wp_enqueue_script( 'perysee-consent-api', plugins_url( 'assets/consent-api.js', PERYSEE_FILE ), $dependencies, PERYSEE_VERSION, array( 'strategy' => 'defer', 'in_footer' => true ) );
		}
		if ( ! self::shown() ) {
			return;
		}
		$base = plugins_url( 'assets/', PERYSEE_FILE );
		wp_enqueue_style( self::HANDLE, $base . 'consent.css', array(), PERYSEE_VERSION );
		$style = self::style( Perysee_Settings::all() );
		if ( '' !== $style ) {
			wp_add_inline_style( self::HANDLE, $style );
		}
		wp_enqueue_script( self::HANDLE, $base . 'consent.js', array(), PERYSEE_VERSION, array( 'strategy' => 'defer', 'in_footer' => true ) );
	}

	public static function footer() {
		if ( ! self::shown() ) {
			return;
		}
		$settings = Perysee_Settings::all();
		$texts = self::texts( $settings, function_exists( 'get_privacy_policy_url' ) ? get_privacy_policy_url() : '' );
		echo self::render( $texts, $settings['consent_position'], self::template_path( locate_template( 'perysee/consent-banner.php' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the template escapes every value.
	}
}
