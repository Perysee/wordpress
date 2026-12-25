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

	const TRACKER = 'perysee-tracker';

	public static function boot() {
		add_action( 'init', array( __CLASS__, 'load_translations' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_setting' ) );
		add_action( 'admin_post_perysee_check', array( 'Perysee_Connection', 'check' ) );
		add_action( Perysee_Connection::CRON, array( 'Perysee_Connection', 'refresh' ) );
		add_action( 'wp_head', array( __CLASS__, 'head' ), 1 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( 'script_loader_tag', array( __CLASS__, 'tracker_tag' ), 10, 2 );
		// Before wp_print_footer_scripts (20), so the events are printed with the footer scripts.
		add_action( 'wp_footer', array( __CLASS__, 'footer' ), 5 );
		add_filter( 'plugin_action_links_' . plugin_basename( PERYSEE_FILE ), array( __CLASS__, 'links' ) );
		register_activation_hook( PERYSEE_FILE, array( __CLASS__, 'activate' ) );
		register_deactivation_hook( PERYSEE_FILE, array( __CLASS__, 'deactivate' ) );
		add_action( 'before_woocommerce_init', array( __CLASS__, 'declare_woocommerce' ) );
		add_action( 'plugins_loaded', array( 'Perysee_WooCommerce', 'boot' ) );
		Perysee_Consent::boot();
		Perysee_Dashboard::boot();
		Perysee_Admin::boot();
		Perysee_Connect::boot();
		Perysee_Check::boot();
		Perysee_Paths::boot();
		Perysee_Crawlers::boot();
	}

	/** The translations shipped with the plugin (French); those of translate.wordpress.org win when installed. */
	public static function load_translations() {
		load_plugin_textdomain( 'perysee', false, dirname( plugin_basename( PERYSEE_FILE ) ) . '/languages' );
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
		if ( self::tracking() && is_404() ) {
			echo Perysee_Tag::not_found() . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- constant markup.
		}
	}

	/** The tracker, from the instance (a third-party script the site owner set up), in the head and deferred. */
	public static function enqueue() {
		if ( ! self::tracking() ) {
			return;
		}
		$tracker = self::tracker();
		if ( null === $tracker ) {
			return;
		}
		// No version: the instance serves the tracker and sets its cache.
		wp_enqueue_script( self::TRACKER, $tracker['src'], array(), null, array( 'strategy' => 'defer', 'in_footer' => false ) ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- served by the instance, which versions it.
	}

	/** The attributes the tracker reads its settings from (site, mode, consent…), on its tag. */
	public static function tracker_tag( $tag, $handle ) {
		if ( self::TRACKER !== $handle ) {
			return $tag;
		}
		$tracker = self::tracker();

		if ( null === $tracker ) {
			return $tag;
		}
		$path = Perysee_Paths::current();
		if ( '' !== $path ) {
			$tracker['attributes']['data-path'] = $path;
		}

		return Perysee_Tag::with_attributes( $tag, $tracker['attributes'] );
	}

	public static function footer() {
		if ( ! self::tracking() ) {
			Perysee_Queue::reset();

			return;
		}
		$js = Perysee_Tag::queue( Perysee_Queue::take() );
		if ( '' === $js ) {
			return;
		}
		wp_register_script( 'perysee-events', false, array(), PERYSEE_VERSION, true );
		wp_enqueue_script( 'perysee-events' );
		wp_add_inline_script( 'perysee-events', $js );
	}

	private static function tracker() {
		return Perysee_Tag::tracker( (array) Perysee_Connection::cached(), (string) Perysee_Settings::get( 'instance_url' ) );
	}

	public static function links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=perysee-settings' ) ) . '">' . esc_html__( 'Settings', 'perysee' ) . '</a>' );

		return $links;
	}

	public static function activate() {
		if ( ! wp_next_scheduled( Perysee_Connection::CRON ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', Perysee_Connection::CRON );
		}
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( Perysee_Connection::CRON );
		wp_clear_scheduled_hook( Perysee_Crawlers::CRON );
	}

	/** The plugin keeps no order data: compatible with WooCommerce's order tables (HPOS). */
	public static function declare_woocommerce() {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', PERYSEE_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', PERYSEE_FILE, true );
		}
	}
}
