<?php

use PHPUnit\Framework\TestCase;

final class DashboardTest extends TestCase {

	/** A response of GET /api/v1/overview, as the instance sends it. */
	private function overview( array $totals, array $previous, $allowed = true ) {
		$verdict = array( 'percent_allowed' => $allowed, 'reason' => $allowed ? null : 'rebuilding' );

		return array(
			'data' => array(
				'period'     => array( 'from' => '2026-12-09', 'to' => '2026-12-15', 'timezone' => 'Europe/Paris' ),
				'totals'     => $totals,
				'comparison' => array(
					'totals'      => $previous,
					'reliability' => array( 'pageviews' => $verdict, 'sessions' => $verdict, 'custom_events' => $verdict ),
				),
			),
			'meta' => array( 'api_version' => 1 ),
		);
	}

	public function test_the_figures_and_their_change_are_read_from_the_answer() {
		$row = Perysee_Dashboard::figures( $this->overview( array( 'pageviews' => 120, 'sessions' => 40, 'custom_events' => 3 ), array( 'pageviews' => 100, 'sessions' => 50, 'custom_events' => 0 ) ) );

		$this->assertSame( array( 'value' => 120, 'change' => 20 ), $row['pageviews'] );
		$this->assertSame( array( 'value' => 40, 'change' => -20 ), $row['sessions'] );
	}

	public function test_no_change_is_shown_when_the_instance_does_not_allow_it_or_nothing_came_before() {
		$refused = Perysee_Dashboard::figures( $this->overview( array( 'pageviews' => 75, 'sessions' => 20 ), array( 'pageviews' => 60, 'sessions' => 10 ), false ) );
		$empty = Perysee_Dashboard::figures( $this->overview( array( 'pageviews' => 75, 'sessions' => 20 ), array( 'pageviews' => 0, 'sessions' => null ) ) );

		$this->assertNull( $refused['pageviews']['change'] );
		$this->assertNull( $empty['pageviews']['change'] );
		$this->assertNull( $empty['sessions']['change'] );
	}

	public function test_sessions_are_absent_in_the_mode_without_identifier() {
		$row = Perysee_Dashboard::figures( $this->overview( array( 'pageviews' => 75, 'sessions' => null ), array( 'pageviews' => 60, 'sessions' => null ) ) );

		$this->assertNull( $row['sessions']['value'] );
	}

	public function test_an_unexpected_answer_gives_no_figures() {
		$this->assertNull( Perysee_Dashboard::figures( array( 'data' => array() ) ) );
		$this->assertNull( Perysee_Dashboard::figures( array() ) );
	}

	public function test_each_answer_of_the_instance_has_its_own_outcome() {
		$this->assertSame( 'ok', Perysee_Dashboard::outcome( 200, $this->overview( array( 'pageviews' => 1 ), array( 'pageviews' => 1 ) ) ) );
		$this->assertSame( 'token', Perysee_Dashboard::outcome( 401, null ) );
		$this->assertSame( 'token', Perysee_Dashboard::outcome( 403, null ) );
		$this->assertSame( 'rate', Perysee_Dashboard::outcome( 429, null ) );
		$this->assertSame( 'unreachable', Perysee_Dashboard::outcome( 503, null ) );
		$this->assertSame( 'invalid', Perysee_Dashboard::outcome( 200, array( 'data' => 'x' ) ) );
	}

	public function test_a_token_is_kept_only_when_it_looks_like_one() {
		$this->assertSame( 'abcDEF123_-.xyz0123456789', Perysee_Dashboard::clean_token( '  abcDEF123_-.xyz0123456789 ' ) );
		$this->assertSame( '', Perysee_Dashboard::clean_token( 'short' ) );
		$this->assertSame( '', Perysee_Dashboard::clean_token( str_repeat( 'a', 65 ) ) );
		$this->assertSame( '', Perysee_Dashboard::clean_token( 'has space inside the token value' ) );
	}

	public function test_the_change_is_written_with_its_sign() {
		$this->assertSame( '+20 %', Perysee_Dashboard::change_label( 20 ) );
		$this->assertSame( '−20 %', Perysee_Dashboard::change_label( -20 ) );
		$this->assertSame( '0 %', Perysee_Dashboard::change_label( 0 ) );
		$this->assertSame( '', Perysee_Dashboard::change_label( null ) );
	}
}
