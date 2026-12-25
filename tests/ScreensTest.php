<?php
/**
 * The pure parts of the connection, the figures, the paths and the page check.
 *
 * @package Perysee
 */

use PHPUnit\Framework\TestCase;

final class ScreensTest extends TestCase {

	public function test_the_challenge_is_the_one_of_the_instance() {
		// The example of RFC 7636.
		$this->assertSame( 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM', Perysee_Connect::challenge( 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk' ) );
		$url = Perysee_Connect::authorize_url( 'https://stats.example', 'https://shop.example/wp-admin/admin.php?page=perysee-connect', 'state123', 'verifier' );
		$this->assertStringStartsWith( 'https://stats.example/connect/wordpress?return=https%3A%2F%2Fshop.example', $url );
		$this->assertStringNotContainsString( 'verifier=', $url );
	}

	public function test_only_a_complete_answer_of_the_exchange_is_kept() {
		$answer = array( 'site_id' => '0b0b0b0b-1111-4222-8333-444444444444', 'token' => 'psy_' . str_repeat( 'a', 40 ) );
		$this->assertSame( $answer, Perysee_Connect::grant( 200, $answer ) );
		$this->assertNull( Perysee_Connect::grant( 404, $answer ) );
		$this->assertNull( Perysee_Connect::grant( 200, array( 'site_id' => 'x', 'token' => $answer['token'] ) ) );
		$this->assertNull( Perysee_Connect::grant( 200, null ) );
	}

	public function test_numeric_and_plain_permalinks_get_a_readable_path() {
		$this->assertTrue( Perysee_Paths::ambiguous( '' ) );
		$this->assertTrue( Perysee_Paths::ambiguous( '/archives/%post_id%' ) );
		$this->assertFalse( Perysee_Paths::ambiguous( '/%postname%/' ) );
		$this->assertFalse( Perysee_Paths::ambiguous( '/%year%/%monthnum%/%postname%/' ) );
		$this->assertSame( '/post/hello-world', Perysee_Paths::path( 'post', 'hello-world' ) );
		$this->assertSame( '/page/n-2026', Perysee_Paths::path( 'page', '2026' ) );
	}

	public function test_a_page_is_read_as_measured_missing_delayed_or_unreachable() {
		$tag = '<script data-site="abc" src="https://stats.example/lueur.js" defer></script>';
		$this->assertSame( 'ok', Perysee_Check::read( 200, $tag, 'abc' ) );
		$this->assertSame( 'ok', Perysee_Check::read( 404, $tag, 'abc' ) );
		$this->assertSame( 'missing', Perysee_Check::read( 200, '<p>Hello</p>', 'abc' ) );
		$this->assertSame( 'delayed', Perysee_Check::read( 200, '<script type="rocketlazyloadscript" data-site="abc" data-rocket-src="x"></script>', 'abc' ) );
		$this->assertSame( 'unreachable', Perysee_Check::read( 500, $tag, 'abc' ) );
	}

	public function test_figures_are_shaped_for_the_screens() {
		$this->assertSame( array( 'from' => '2026-12-18', 'to' => '2026-12-24' ), Perysee_Stats::range( 7, '2026-12-24' ) );
		$this->assertSame( 50, Perysee_Stats::change( 30, 20 ) );
		$this->assertNull( Perysee_Stats::change( 30, 0 ) );
		// Flat over the half days at the edges, and never above what was measured in between.
		$curve = Perysee_Stats::curve( array( 5, 10 ), 100, 180, 10 );
		$this->assertStringStartsWith( 'M0 90 C', $curve );
		$this->assertStringEndsWith( ' 100 0', $curve );
		preg_match_all( '/-?[0-9.]+ (-?[0-9.]+)/', $curve, $found );
		$this->assertGreaterThanOrEqual( 0, min( $found[1] ) );
		$this->assertLessThanOrEqual( 90, max( $found[1] ) );
		$this->assertSame( array( 10, 500, 1000 ), array( Perysee_Stats::ceiling( 0 ), Perysee_Stats::ceiling( 420 ), Perysee_Stats::ceiling( 612 ) ) );
		$report = array( 'keys' => array( array( 'key' => 'path', 'values' => array( array( 'value' => '/old', 'count' => 3 ), array( 'value' => '(other)', 'count' => 9 ) ) ) ) );
		$this->assertSame( array( array( 'value' => '/old', 'count' => 3 ) ), Perysee_Stats::property( $report, 'path' ) );
	}
}
