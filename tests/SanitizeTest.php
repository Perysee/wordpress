<?php

use PHPUnit\Framework\TestCase;

final class SanitizeTest extends TestCase {

	public function test_the_figures_of_the_api_are_cleaned_before_being_cached() {
		$clean = Perysee_Stats::clean(
			array(
				'totals' => array( 'pageviews' => 12, 'rate' => 1.5, 'partial' => false, 'sessions' => null ),
				'rows'   => array(
					array( 'value' => 'Chrome<script>alert(1)</script>', 'count' => 3 ),
					array( 'value' => '/caf%C3%A9', 'count' => 1 ),
					array( 'value' => '(other)', 'count' => 1 ),
				),
				'odd'    => new stdClass(),
			)
		);

		$this->assertSame( array( 'pageviews' => 12, 'rate' => 1.5, 'partial' => false, 'sessions' => null ), $clean['totals'] );
		$this->assertSame( 'Chrome', $clean['rows'][0]['value'] );
		$this->assertSame( '/caf%C3%A9', $clean['rows'][1]['value'] );
		$this->assertSame( '(other)', $clean['rows'][2]['value'] );
		$this->assertArrayNotHasKey( 'odd', $clean );
	}

	public function test_only_clean_values_of_the_integration_are_kept() {
		$integration = Perysee_Connection::integration(
			array(
				'script'     => 'https://stats.example.com/lueur.js',
				'attributes' => array(
					'data-site'     => 'abc<b>',
					'data-api'      => 'https://stats.example.com/api%20x',
					'data-consent'  => true,
					'onload'        => 'alert(1)',
					'data-nested'   => array( 'x' ),
				),
				'currency'   => 'eur',
				'mode'       => 'Cookieless<i>',
				'extra'      => 'ignored',
			)
		);

		$this->assertSame( 'https://stats.example.com/lueur.js', $integration['script'] );
		$this->assertSame( array( 'data-site' => 'abc', 'data-api' => 'https://stats.example.com/api%20x', 'data-consent' => '1' ), $integration['attributes'] );
		$this->assertSame( 'EUR', $integration['currency'] );
		$this->assertSame( 'cookielessi', $integration['mode'] );
		$this->assertArrayNotHasKey( 'extra', $integration );
	}

	public function test_a_currency_that_is_not_a_code_is_dropped() {
		$this->assertNull( Perysee_Connection::integration( array( 'currency' => '<b>euros' ) )['currency'] );
	}
}
