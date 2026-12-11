<?php

use PHPUnit\Framework\TestCase;

final class TagTest extends TestCase {

	private const INSTANCE = 'https://analytics.example.com';

	private function integration( array $attributes = array() ) {
		return array(
			'script'     => 'https://analytics.example.com/lueur.js',
			'attributes' => $attributes + array( 'data-site' => '0b0b0b0b-0b0b-4b0b-8b0b-0b0b0b0b0b0b', 'data-mode' => 'sessions', 'data-consent-required' => 'false' ),
		);
	}

	public function test_the_tracker_carries_the_attributes_of_the_instance_and_the_platform() {
		$html = Perysee_Tag::script( $this->integration( array( 'data-not-found' => 'auto' ) ), self::INSTANCE );

		$this->assertSame(
			'<script defer crossorigin="anonymous" referrerpolicy="no-referrer" src="https://analytics.example.com/lueur.js" data-not-found="auto" data-site="0b0b0b0b-0b0b-4b0b-8b0b-0b0b0b0b0b0b" data-mode="sessions" data-consent-required="false" data-platform="wordpress" data-plugin-version="0.1.0"></script>',
			$html
		);
	}

	public function test_an_attribute_cannot_break_out_of_the_tag() {
		$html = Perysee_Tag::script( $this->integration( array( 'data-exclude-paths' => '/a"><script>alert(1)</script>', 'onload' => 'alert(1)', 'data-x" onload="y' => '1' ) ), self::INSTANCE );

		$this->assertStringContainsString( 'data-exclude-paths="/a&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;"', $html );
		$this->assertStringNotContainsString( 'onload', $html );
		$this->assertSame( 1, substr_count( $html, '<script' ) );
	}

	public function test_a_script_from_another_origin_is_never_written() {
		foreach ( array( 'https://evil.example/lueur.js', 'http://analytics.example.com/lueur.js', 'https://analytics.example.com:8443/lueur.js', 'javascript:alert(1)', '' ) as $script ) {
			$this->assertSame( '', Perysee_Tag::script( array( 'script' => $script, 'attributes' => array() ), self::INSTANCE ), $script );
		}
		$this->assertSame( '', Perysee_Tag::script( array(), self::INSTANCE ) );
	}

	public function test_events_keep_what_the_tracker_keeps() {
		$this->assertNull( Perysee_Tag::event( '1bad' ) );
		$this->assertNull( Perysee_Tag::event( 'with space' ) );
		$this->assertSame( array( 'signup', array() ), Perysee_Tag::event( 'signup' ) );

		$event = Perysee_Tag::event( 'purchase', array(
			'value' => '290.456',
			'id'    => 'abc 123',
			'props' => array( 'Plan' => 'pro', 'bad key' => 'x', 'empty' => ' ', 'long' => str_repeat( 'é', 80 ), 'a' => 1, 'b' => 2, 'c' => 3, 'd' => 4 ),
		) );

		$this->assertSame( 290.46, $event[1]['value'] );
		$this->assertArrayNotHasKey( 'id', $event[1] );
		$this->assertSame( array( 'plan', 'long', 'a', 'b', 'c' ), array_keys( $event[1]['props'] ) );
		$this->assertSame( 64, mb_strlen( $event[1]['props']['long'] ) );
		$this->assertArrayNotHasKey( 'value', Perysee_Tag::event( 'x', array( 'value' => -5 ) )[1] );
	}

	public function test_the_queue_is_safe_inside_a_script_element() {
		$html = Perysee_Tag::queue( array( Perysee_Tag::event( 'purchase', array( 'props' => array( 'product' => '</script><script>alert("x")</script>' ) ) ) ) );

		$this->assertSame( 1, substr_count( $html, '</script>' ) );
		$this->assertStringContainsString( 'window.lueur=window.lueur||[]', $html );
		$this->assertStringContainsString( '\u003C/script\u003E', $html );
		$this->assertSame( '', Perysee_Tag::queue( array() ) );
		// An event without arguments is sent with an empty object, as lueur.track expects.
		$this->assertStringContainsString( 'q.push(["track","signup",{}]);', Perysee_Tag::queue( array( Perysee_Tag::event( 'signup' ) ) ) );
	}

	public function test_the_same_event_twice_in_a_page_is_queued_once() {
		Perysee_Queue::reset();
		Perysee_Queue::add( 'purchase', array( 'id' => 'x1', 'value' => 10 ) );
		Perysee_Queue::add( 'purchase', array( 'id' => 'x1', 'value' => 10 ) );
		Perysee_Queue::add( 'signup' );

		$this->assertCount( 2, Perysee_Queue::take() );
		$this->assertSame( array(), Perysee_Queue::take() );
	}
}
