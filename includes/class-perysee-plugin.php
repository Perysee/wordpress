<?php
/**
 * The hooks of the plugin.
 *
 * @package Perysee
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Perysee_Plugin {

	public static function boot() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_setting' ) );
		add_action( 'admin_post_perysee_check', array( 'Perysee_Connection', 'check' ) );
		add_action( Perysee_Connection::CRON, array( 'Perysee_Connection', 'refresh' ) );
		add_action( 'wp_head', array( __CLASS__, 'head' ), 1 );
		add_action( 'wp_footer', array( __CLASS__, 'footer' ), 100 );
		add_filter( 'plugin_action_links_' . plugin_basename( PERYSEE_FILE ), array( __CLASS__, 'links' ) );
		register_activation_hook( PERYSEE_FILE, array( __CLASS__, 'activate' ) );
		register_deactivation_hook( PERYSEE_FILE, array( __CLASS__, 'deactivate' ) );
		add_action( 'before_woocommerce_init', array( __CLASS__, 'declare_woocommerce' ) );
		add_action( 'plugins_loaded', array( 'Perysee_WooCommerce', 'boot' ) );
	}

	public static function menu() {
		add_options_page( 'Perysee', 'Perysee', 'manage_options', 'perysee', array( 'Perysee_Settings', 'page' ) );
	}

	public static function register_setting() {
		register_setting( 'perysee', Perysee_Settings::OPTION, array( 'type' => 'array', 'sanitize_callback' => array( 'Perysee_Settings', 'sanitize' ), 'default' => Perysee_Settings::DEFAULTS ) );
	}

	/**
	 * Whether this page is counted: the connection is checked, the page is not in the administration, a preview or
	 * a feed, and the person is not signed in with an excluded role.
	 */
	public static function tracking() {
		if ( is_admin() || is_feed() || is_preview() || is_customize_preview() || ( function_exists( 'wp_is_json_request' ) && wp_is_json_request() ) ) {
			return false;
		}

		return self::counted_person();
	}

	/** The connection is checked and the person is not signed in with an excluded role; true in any request. */
	public static function counted_person() {
		if ( null === Perysee_Connection::cached() ) {
			return false;
		}
		if ( is_user_logged_in() ) {
			$user = wp_get_current_user();
			if ( array_intersect( (array) $user->roles, (array) Perysee_Settings::get( 'excluded_roles' ) ) ) {
				return false;
			}
		}

		return true;
	}

	public static function head() {
		if ( ! self::tracking() ) {
			return;
		}
		if ( is_404() ) {
			echo Perysee_Tag::not_found() . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- constant markup.
		}
		echo Perysee_Tag::script( Perysee_Connection::cached(), (string) Perysee_Settings::get( 'instance_url' ) ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by Perysee_Tag.
	}

	public static function footer() {
		if ( ! self::tracking() ) {
			Perysee_Queue::reset();

			return;
		}
		echo Perysee_Tag::queue( Perysee_Queue::take() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON with HTML characters escaped.
	}

	public static function links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=perysee' ) ) . '">' . esc_html__( 'Settings', 'perysee' ) . '</a>' );

		return $links;
	}

	public static function activate() {
		if ( ! wp_next_scheduled( Perysee_Connection::CRON ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', Perysee_Connection::CRON );
		}
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( Perysee_Connection::CRON );
	}

	/** The plugin keeps no order data: compatible with WooCommerce's order tables (HPOS). */
	public static function declare_woocommerce() {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', PERYSEE_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', PERYSEE_FILE, true );
		}
	}
}
