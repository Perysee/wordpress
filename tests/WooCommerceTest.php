<?php

use PHPUnit\Framework\TestCase;

final class WooCommerceTest extends TestCase {

	public function test_the_order_code_is_stable_unguessable_and_never_the_number() {
		$code = Perysee_WooCommerce::order_code( 1042 );

		$this->assertMatchesRegularExpression( '/^[0-9a-f]{32}$/', $code );
		$this->assertSame( $code, Perysee_WooCommerce::order_code( '1042' ) );
		$this->assertNotSame( $code, Perysee_WooCommerce::order_code( 1043 ) );
		$this->assertStringNotContainsString( '1042', $code );
	}

	public function test_a_purchase_carries_the_total_the_code_and_the_main_product_never_the_customer() {
		$order = new FakeOrder( 1042, '119.90', 'cod', array( array( 'Mug', '19.90' ), array( '<b>Formation</b> SEO', '100.00' ) ), 3 );

		list( $name, $args ) = Perysee_WooCommerce::purchase( $order );
		$event = Perysee_Tag::event( $name, $args );

		$this->assertSame( 'purchase', $event[0] );
		$this->assertSame( 119.9, $event[1]['value'] );
		$this->assertSame( Perysee_WooCommerce::order_code( 1042 ), $event[1]['id'] );
		$this->assertSame( array( 'items' => '3', 'payment' => 'cod', 'product' => 'Formation SEO' ), $event[1]['props'] );
		$this->assertStringNotContainsString( 'jane@example.com', json_encode( $event ) );
	}
}

final class FakeItem {
	private $name;
	private $total;

	public function __construct( $name, $total ) {
		$this->name = $name;
		$this->total = $total;
	}

	public function get_name() {
		return $this->name;
	}

	public function get_total() {
		return $this->total;
	}
}

final class FakeOrder {
	private $number;
	private $total;
	private $payment;
	private $items;
	private $count;

	public function __construct( $number, $total, $payment, array $items, $count ) {
		$this->number = $number;
		$this->total = $total;
		$this->payment = $payment;
		$this->items = array_map( function ( $item ) {
			return new FakeItem( $item[0], $item[1] );
		}, $items );
		$this->count = $count;
	}

	public function get_items() {
		return $this->items;
	}

	public function get_item_count() {
		return $this->count;
	}

	public function get_payment_method() {
		return $this->payment;
	}

	public function get_total() {
		return $this->total;
	}

	public function get_order_number() {
		return (string) $this->number;
	}

	public function get_billing_email() {
		return 'jane@example.com';
	}
}
