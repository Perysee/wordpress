<?php

use PHPUnit\Framework\TestCase;

/** The requests of the tracker as the relay receives them from a browser. */
final class PeryseeRelayRequest {

	private $body;

	private $headers;

	public function __construct( $body, array $headers ) {
		$this->body    = $body;
		$this->headers = $headers;
	}

	public function get_body() {
		return $this->body;
	}

	public function get_header( $name ) {
		return isset( $this->headers[ $name ] ) ? $this->headers[ $name ] : null;
	}
}

final class RelayTest extends TestCase {

	private const SITE = '0b0b0b0b-0b0b-4b0b-8b0b-0b0b0b0b0b0b';

	private const KEY = 'pck_0123456789012345678901234567890123456789012';

	protected function setUp(): void {
		$GLOBALS['perysee_options']    = array(
			'perysee_settings'    => array( 'instance_url' => 'https://analytics.example.com', 'site_id' => self::SITE, 'relay' => true ),
			'perysee_crawl_key'   => self::KEY,
			'perysee_integration' => array( 'script' => 'https://analytics.example.com/lueur.js', 'attributes' => array(), 'relay' => true ),
		);
		$GLOBALS['perysee_transients'] = array();
		$GLOBALS['perysee_requests']   = array();
		$GLOBALS['perysee_response']   = array( 'code' => 204 );
		$_SERVER['REMOTE_ADDR']        = '198.51.100.7';
	}

	private function request( $body = null, array $headers = array() ) {
		$body = null === $body ? json_encode( array( 'v' => 1, 'site' => self::SITE ) ) : $body;

		return new PeryseeRelayRequest( $body, $headers + array( 'origin' => 'https://www.example.com', 'user_agent' => 'Mozilla/5.0 Firefox/130.0' ) );
	}

	public function test_it_is_active_only_with_the_setting_the_key_and_the_word_of_the_instance() {
		$this->assertTrue( Perysee_Relay::active() );
		foreach ( array( 'perysee_crawl_key', 'perysee_integration', 'perysee_settings' ) as $missing ) {
			$kept = $GLOBALS['perysee_options'][ $missing ];
			unset( $GLOBALS['perysee_options'][ $missing ] );
			$this->assertFalse( Perysee_Relay::active(), $missing );
			$GLOBALS['perysee_options'][ $missing ] = $kept;
		}
		$GLOBALS['perysee_options']['perysee_integration']['relay'] = false;
		$this->assertFalse( Perysee_Relay::active() );
	}

	public function test_the_tracker_is_served_and_sends_under_neutral_addresses_of_the_site() {
		$tracker = Perysee_Relay::apply( array( 'src' => 'https://analytics.example.com/lueur.js', 'attributes' => array( 'data-site' => self::SITE, 'data-collect' => 'e' ) ) );
		$path    = get_option( Perysee_Relay::PATH );

		$this->assertMatchesRegularExpression( '/^[a-z]{8}$/', $path );
		$this->assertDoesNotMatchRegularExpression( '/perysee|lueur|collect|track|stat/', $tracker['src'] );
		$this->assertSame( "https://www.example.com/wp-json/$path/v1/s", $tracker['src'] );
		$this->assertSame( "https://www.example.com/wp-json/$path/v1/e", $tracker['attributes']['data-collect'] );
		$this->assertSame( "https://www.example.com/wp-json/$path/v1/m", $tracker['attributes']['data-measures'] );
		$this->assertSame( self::SITE, $tracker['attributes']['data-site'] );
		$this->assertSame( $path, Perysee_Relay::path(), 'kept once drawn' );
	}

	public function test_an_event_is_passed_on_with_the_visitor_it_came_from() {
		$response = Perysee_Relay::forward( $this->request(), 'e' );
		$sent     = $GLOBALS['perysee_requests'][0];

		$this->assertSame( 204, $response->status );
		$this->assertSame( 'https://analytics.example.com/api/collect', $sent['url'] );
		$this->assertSame( 0, $sent['redirection'] );
		$this->assertSame( 'https://www.example.com', $sent['headers']['Origin'] );
		$this->assertSame( self::KEY, $sent['headers']['X-Perysee-Relay-Key'] );
		$this->assertSame( '198.51.100.7', $sent['headers']['X-Perysee-Visitor-IP'] );
		$this->assertSame( 'Mozilla/5.0 Firefox/130.0', $sent['user-agent'] );
		$this->assertSame( json_encode( array( 'v' => 1, 'site' => self::SITE ) ), $sent['body'] );
		$this->assertArrayNotHasKey( 'Cookie', $sent['headers'] );
		$this->assertSame( 'no-store', $response->headers['Cache-Control'] );
	}

	public function test_what_a_browser_claims_about_its_address_is_not_passed_on() {
		Perysee_Relay::forward( $this->request( null, array( 'x_forwarded_for' => '203.0.113.9', 'x_perysee_visitor_ip' => '203.0.113.9' ) ), 'e' );

		$this->assertSame( '198.51.100.7', $GLOBALS['perysee_requests'][0]['headers']['X-Perysee-Visitor-IP'] );
		$this->assertArrayNotHasKey( 'X-Forwarded-For', $GLOBALS['perysee_requests'][0]['headers'] );
	}

	public function test_batches_and_measures_go_to_their_own_address() {
		$this->assertSame( 204, Perysee_Relay::forward( $this->request( json_encode( array( array( 'site' => self::SITE ), array( 'site' => self::SITE ) ) ) ), 'e' )->status );
		$this->assertSame( 204, Perysee_Relay::forward( $this->request(), 'm' )->status );
		$this->assertSame( 'https://analytics.example.com/api/vitals', $GLOBALS['perysee_requests'][1]['url'] );
	}

	public function test_nothing_but_the_events_of_this_site_leaves() {
		$other = '1c1c1c1c-1c1c-4c1c-8c1c-1c1c1c1c1c1c';
		$cases = array(
			403 => array(
				$this->request( json_encode( array( 'site' => $other ) ) ),
				$this->request( json_encode( array( array( 'site' => self::SITE ), array( 'site' => $other ) ) ) ),
				$this->request( null, array( 'origin' => null ) ),
				$this->request( null, array( 'user_agent' => null ) ),
			),
			422 => array( $this->request( 'not json' ), $this->request( '[]' ), $this->request( '"x"' ), $this->request( '[1]' ) ),
			413 => array( $this->request( str_repeat( ' ', 32769 ) ) ),
		);
		foreach ( $cases as $status => $requests ) {
			foreach ( $requests as $request ) {
				$this->assertSame( $status, Perysee_Relay::forward( $request, 'e' )->status );
			}
		}
		$this->assertSame( 413, Perysee_Relay::forward( $this->request( str_repeat( ' ', 2049 ) ), 'm' )->status );
		$this->assertSame( array(), $GLOBALS['perysee_requests'] );
	}

	public function test_the_answer_of_the_instance_comes_back_for_the_tracker_to_back_off() {
		$GLOBALS['perysee_response'] = array( 'code' => 429, 'headers' => array( 'retry-after' => '60', 'set-cookie' => 'a=b' ) );
		$response                    = Perysee_Relay::forward( $this->request(), 'e' );

		$this->assertSame( 429, $response->status );
		$this->assertSame( '60', $response->headers['Retry-After'] );
		$this->assertArrayNotHasKey( 'Set-Cookie', $response->headers );

		$GLOBALS['perysee_response'] = null;
		$this->assertSame( 503, Perysee_Relay::forward( $this->request(), 'e' )->status );
		$GLOBALS['perysee_response'] = array( 'code' => 302 );
		$this->assertSame( 503, Perysee_Relay::forward( $this->request(), 'e' )->status );
	}

	public function test_the_script_of_the_instance_is_fetched_once_an_hour() {
		$GLOBALS['perysee_response'] = array( 'code' => 200, 'body' => '(()=>{})();', 'headers' => array( 'content-type' => 'application/javascript; charset=UTF-8' ) );

		$this->assertSame( '(()=>{})();', Perysee_Relay::script() );
		$this->assertSame( '(()=>{})();', Perysee_Relay::script() );
		$this->assertCount( 1, $GLOBALS['perysee_requests'] );
		$this->assertSame( 'https://analytics.example.com/lueur.js', $GLOBALS['perysee_requests'][0]['url'] );
		$this->assertSame( 0, $GLOBALS['perysee_requests'][0]['redirection'] );
	}

	public function test_anything_but_a_script_from_the_instance_is_not_served() {
		$GLOBALS['perysee_response'] = array( 'code' => 200, 'body' => '<html>', 'headers' => array( 'content-type' => 'text/html' ) );
		$this->assertSame( '', Perysee_Relay::script() );

		$GLOBALS['perysee_transients']                             = array();
		$GLOBALS['perysee_options']['perysee_integration']['script'] = 'https://elsewhere.example.net/x.js';
		$GLOBALS['perysee_requests']                               = array();
		$this->assertSame( '', Perysee_Relay::script() );
		$this->assertSame( array(), $GLOBALS['perysee_requests'] );
	}

	public function test_the_integration_keeps_whether_the_instance_accepts_the_key() {
		$this->assertTrue( Perysee_Connection::integration( array( 'relay' => true ) )['relay'] );
		$this->assertFalse( Perysee_Connection::integration( array( 'relay' => 'yes' ) )['relay'] );
		$this->assertFalse( Perysee_Connection::integration( array() )['relay'] );
	}

	public function test_the_kept_script_goes_with_the_instance_it_came_from() {
		$GLOBALS['perysee_transients'][ Perysee_Relay::SCRIPT ] = 'x';
		Perysee_Relay::changed( array( 'instance_url' => 'https://a.example.com' ), array( 'instance_url' => 'https://a.example.com' ) );
		$this->assertSame( 'x', get_transient( Perysee_Relay::SCRIPT ) );
		Perysee_Relay::changed( array( 'instance_url' => 'https://a.example.com' ), array( 'instance_url' => 'https://b.example.com' ) );
		$this->assertFalse( get_transient( Perysee_Relay::SCRIPT ) );
	}
}
