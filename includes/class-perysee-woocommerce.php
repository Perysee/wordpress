<?php
/**
 * WooCommerce: sales, products added to the cart and checkouts started, as events of the tracker.
 *
 * - purchase, on the order received page: value = order total, id = an unguessable code of the order (so a reloaded
 *   page counts once, and nobody can claim a future order number), props = items, payment, product (the line that
 *   weighs most; an order of several products is classed under it).
 * - add_to_cart: kept in the WooCommerce session and sent on the next page, whatever added it (a form, the AJAX
 *   button, the blocks of the Store API).
 * - begin_checkout: on the checkout page.
 *
 * Never a name, an e-mail address, an address nor the order number.
 *
 * @package Perysee
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Perysee_WooCommerce {

	public static function boot() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		add_action( 'wp', array( __CLASS__, 'page' ) );
		add_action( 'woocommerce_thankyou', array( __CLASS__, 'thank_you' ), 5 );
		add_action( 'woocommerce_add_to_cart', array( __CLASS__, 'added' ), 10, 4 );
	}

	/** The code sent as id: the HMAC of the order number with a secret of the site, 32 hexadecimal characters. */
	public static function order_code( $number ) {
		return substr( hash_hmac( 'sha256', 'perysee-order:' . (string) $number, wp_salt( 'auth' ) ), 0, 32 );
	}

	/**
	 * The purchase event of an order.
	 *
	 * @param WC_Order $order Order.
	 * @return array{0: string, 1: array}
	 */
	public static function purchase( $order ) {
		$top = null;
		$best = -1.0;
		foreach ( $order->get_items() as $item ) {
			$total = (float) $item->get_total();
			if ( $total > $best ) {
				$best = $total;
				$top = $item->get_name();
			}
		}
		$props = array( 'items' => (string) $order->get_item_count() );
		if ( '' !== (string) $order->get_payment_method() ) {
			$props['payment'] = (string) $order->get_payment_method();
		}
		if ( null !== $top && '' !== trim( wp_strip_all_tags( $top ) ) ) {
			$props['product'] = trim( wp_strip_all_tags( $top ) );
		}

		return array( 'purchase', array( 'value' => (float) $order->get_total(), 'id' => self::order_code( $order->get_order_number() ), 'props' => $props ) );
	}

	/** Reads the order of the order received page, only with its key: the page of someone else's order says nothing. */
	public static function page() {
		if ( ! Perysee_Plugin::tracking() ) {
			return;
		}
		$settings = Perysee_Settings::all();
		if ( function_exists( 'is_order_received_page' ) && is_order_received_page() ) {
			if ( $settings['sales'] ) {
				$order = wc_get_order( absint( get_query_var( 'order-received' ) ) );
				$key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the order key is the proof.
				if ( $order && '' !== $key && hash_equals( (string) $order->get_order_key(), (string) $key ) ) {
					self::queue_purchase( $order );
				}
			}

			return;
		}
		if ( $settings['begin_checkout'] && function_exists( 'is_checkout' ) && is_checkout() && ! ( function_exists( 'is_checkout_pay_page' ) && is_checkout_pay_page() ) ) {
			Perysee_Queue::add( 'begin_checkout', self::cart_value() );
		}
	}

	/** Themes that print the order received page without the query var still call this hook. */
	public static function thank_you( $order_id ) {
		if ( ! Perysee_Plugin::tracking() || ! Perysee_Settings::get( 'sales' ) ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( $order ) {
			self::queue_purchase( $order );
		}
	}

	private static function queue_purchase( $order ) {
		if ( $order->has_status( array( 'failed', 'cancelled' ) ) ) {
			return;
		}
		$event = self::purchase( $order );
		Perysee_Queue::add( $event[0], $event[1] );
	}

	/** A product added to the cart, from any page or API: sent on the next page of the visitor. */
	public static function added( $cart_item_key, $product_id, $quantity, $variation_id = 0 ) {
		if ( ! Perysee_Settings::get( 'add_to_cart' ) || ! Perysee_Plugin::counted_person() ) {
			return;
		}
		$product = wc_get_product( $variation_id ? $variation_id : $product_id );
		$props = array( 'quantity' => (string) max( 1, (int) $quantity ) );
		if ( $product ) {
			$props['product'] = trim( wp_strip_all_tags( $product->get_name() ) );
		}
		$args = array( 'props' => $props );
		if ( $product && '' !== (string) $product->get_price() ) {
			$args['value'] = (float) $product->get_price() * max( 1, (int) $quantity );
		}
		Perysee_Queue::defer( 'add_to_cart', $args );
	}

	private static function cart_value() {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return array();
		}

		return array( 'value' => (float) WC()->cart->get_total( 'edit' ), 'props' => array( 'items' => (string) WC()->cart->get_cart_contents_count() ) );
	}
}
