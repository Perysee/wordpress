<?php
/**
 * Every page counted under its own path. The tracker drops the query string and hides purely numeric segments, so a
 * site with plain (?p=12) or numeric (/archives/12) permalinks would count many pages as one: the plugin then gives
 * the tracker a readable path. It also keeps cache plugins from delaying or merging the tracker.
 *
 * @package Perysee
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Perysee_Paths {

	public static function boot() {
		add_filter( 'rocket_exclude_js', array( __CLASS__, 'exclude' ) );
		add_filter( 'rocket_delay_js_exclusions', array( __CLASS__, 'exclude' ) );
		add_filter( 'rocket_minify_excluded_external_js', array( __CLASS__, 'exclude_hosts' ) );
		add_filter( 'litespeed_optimize_js_excludes', array( __CLASS__, 'exclude' ) );
		add_filter( 'litespeed_optm_js_defer_exc', array( __CLASS__, 'exclude' ) );
		add_filter( 'sgo_javascript_combine_excluded_external_paths', array( __CLASS__, 'exclude' ) );
		add_filter( 'autoptimize_filter_js_exclude', array( __CLASS__, 'exclude_list' ) );
	}

	public static function exclude( $list ) {
		$list   = is_array( $list ) ? $list : array();
		$list[] = 'lueur.js';

		return $list;
	}

	public static function exclude_hosts( $list ) {
		$host = wp_parse_url( (string) Perysee_Settings::get( 'instance_url' ) );
		$list = is_array( $list ) ? $list : array();
		if ( is_array( $host ) && ! empty( $host['host'] ) ) {
			$list[] = $host['host'];
		}

		return $list;
	}

	public static function exclude_list( $list ) {
		return trim( (string) $list . ', lueur.js', ', ' );
	}

	/** Whether the permalinks of the site would merge pages: plain addresses, or made of numbers only. */
	public static function ambiguous( $structure ) {
		$structure = (string) $structure;

		return '' === $structure || ( false !== strpos( $structure, '%post_id%' ) && false === strpos( $structure, '%postname%' ) );
	}

	/**
	 * A path that names the page: /kind/slug. Numeric slugs are prefixed so the tracker does not hide them.
	 *
	 * @param string $kind post type, taxonomy or "search".
	 */
	public static function path( $kind, $slug ) {
		$clean = function ( $part ) {
			$part = trim( preg_replace( '/[^\p{L}\p{N}_-]+/u', '-', (string) $part ), '-' );

			return preg_match( '/^\d+$/', $part ) ? 'n-' . $part : $part;
		};
		$kind = $clean( $kind );
		$slug = $clean( $slug );

		return '/' . implode( '/', array_filter( array( $kind, $slug ), 'strlen' ) );
	}

	/** The path of the page being shown, or '' to let the tracker read the address. */
	public static function current() {
		if ( ! self::ambiguous( get_option( 'permalink_structure' ) ) || is_front_page() || is_404() ) {
			return '';
		}
		$object = get_queried_object();
		if ( is_singular() && $object instanceof WP_Post ) {
			return self::path( $object->post_type, $object->post_name );
		}
		if ( ( is_category() || is_tag() || is_tax() ) && $object instanceof WP_Term ) {
			return self::path( $object->taxonomy, $object->slug );
		}

		return is_search() ? '/search' : '';
	}
}
