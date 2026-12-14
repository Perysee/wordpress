<?php

use PHPUnit\Framework\TestCase;

final class ConsentTest extends TestCase {

	private function integration( $required ) {
		return array(
			'script'     => 'https://analytics.example.com/lueur.js',
			'attributes' => array( 'data-site' => '0b0b0b0b-0b0b-4b0b-8b0b-0b0b0b0b0b0b', 'data-consent-required' => $required ),
		);
	}

	private function settings( array $overrides = array() ) {
		return array_merge( Perysee_Consent::DEFAULTS, $overrides );
	}

	public function test_the_banner_is_shown_only_when_the_site_waits_for_consent_and_the_plugin_handles_it() {
		$this->assertTrue( Perysee_Consent::active( $this->settings(), $this->integration( 'true' ) ) );
		// An instance that says nothing about consent waits for it, as the tracker does by default.
		$this->assertTrue( Perysee_Consent::active( $this->settings(), array( 'attributes' => array() ) ) );
		$this->assertFalse( Perysee_Consent::active( $this->settings(), $this->integration( 'false' ) ) );
		$this->assertFalse( Perysee_Consent::active( $this->settings(), null ) );
		$this->assertFalse( Perysee_Consent::active( $this->settings( array( 'consent_mode' => 'wp_consent_api' ) ), $this->integration( 'true' ) ) );
		$this->assertFalse( Perysee_Consent::active( $this->settings( array( 'consent_mode' => 'manual' ) ), $this->integration( 'true' ) ) );
	}

	public function test_the_wp_consent_api_decides_only_in_its_mode_and_when_the_site_waits_for_consent() {
		$this->assertTrue( Perysee_Consent::bridged( $this->settings( array( 'consent_mode' => 'wp_consent_api' ) ), $this->integration( 'true' ) ) );
		$this->assertFalse( Perysee_Consent::bridged( $this->settings( array( 'consent_mode' => 'wp_consent_api' ) ), $this->integration( 'false' ) ) );
		$this->assertFalse( Perysee_Consent::bridged( $this->settings(), $this->integration( 'true' ) ) );
		$this->assertFalse( Perysee_Consent::bridged( $this->settings( array( 'consent_mode' => 'manual' ) ), $this->integration( 'true' ) ) );
	}

	public function test_the_texts_have_defaults_and_the_saved_ones_win() {
		$texts = Perysee_Consent::texts( $this->settings( array( 'consent_title' => 'Statistiques', 'consent_accept' => '' ) ), 'https://shop.example/privacy/' );

		$this->assertSame( 'Statistiques', $texts['title'] );
		$this->assertSame( 'Accept', $texts['accept'] );
		$this->assertSame( 'Decline', $texts['refuse'] );
		$this->assertNotSame( '', $texts['text'] );
		$this->assertSame( 'https://shop.example/privacy/', $texts['privacy_url'] );
	}

	public function test_the_settings_are_cleaned() {
		$clean = Perysee_Consent::sanitize(
			array(
				'consent_mode'       => 'other',
				'consent_title'      => '<b>Title</b>',
				'consent_text'       => "Line one\n<script>alert(1)</script>",
				'consent_position'   => 'top',
				'consent_accent'     => 'red;}body{display:none',
				'consent_background' => '#FAFAFA',
				'consent_radius'     => '99',
				'consent_css'        => '.perysee-consent > p{color:red}</style><script>alert(1)</script>',
			),
			true
		);

		$this->assertSame( 'banner', $clean['consent_mode'] );
		$this->assertSame( 'Title', $clean['consent_title'] );
		$this->assertStringNotContainsString( '<script>', $clean['consent_text'] );
		$this->assertSame( 'bar', $clean['consent_position'] );
		$this->assertSame( '', $clean['consent_accent'] );
		$this->assertSame( '#fafafa', $clean['consent_background'] );
		$this->assertSame( 24, $clean['consent_radius'] );
		$this->assertStringNotContainsString( '<', $clean['consent_css'] );
		$this->assertStringContainsString( '.perysee-consent > p{color:red}', $clean['consent_css'] );
	}

	public function test_only_people_allowed_to_write_html_can_change_the_custom_css() {
		$clean = Perysee_Consent::sanitize( array( 'consent_css' => 'body{display:none}' ), false, array( 'consent_css' => '.kept{}' ) );

		$this->assertSame( '.kept{}', $clean['consent_css'] );
	}

	public function test_the_style_turns_the_settings_into_css_variables_then_adds_the_custom_css() {
		$css = Perysee_Consent::style( $this->settings( array( 'consent_accent' => '#123456', 'consent_radius' => 4, 'consent_css' => '.perysee-consent{bottom:2rem}' ) ) );

		$this->assertStringContainsString( '--perysee-consent-accent:#123456', $css );
		$this->assertStringContainsString( '--perysee-consent-radius:4px', $css );
		$this->assertStringNotContainsString( '--perysee-consent-background', $css );
		$this->assertStringEndsWith( '.perysee-consent{bottom:2rem}', $css );
	}

	public function test_the_banner_is_written_hidden_with_two_equal_choices_and_escaped_texts() {
		$texts = Perysee_Consent::texts( $this->settings( array( 'consent_title' => 'Vos <choix>' ) ), 'https://shop.example/privacy/' );

		$html = Perysee_Consent::render( $texts, 'right', Perysee_Consent::template_path( '' ) );

		$this->assertStringContainsString( 'id="perysee-consent"', $html );
		$this->assertStringContainsString( 'hidden', $html );
		$this->assertStringContainsString( 'role="dialog"', $html );
		$this->assertStringContainsString( 'perysee-consent--right', $html );
		$this->assertStringContainsString( 'Vos &lt;choix&gt;', $html );
		$this->assertSame( 1, substr_count( $html, 'data-perysee-consent="granted"' ) );
		$this->assertSame( 1, substr_count( $html, 'data-perysee-consent="denied"' ) );
		$this->assertMatchesRegularExpression( '/class="perysee-consent__button"[^>]*data-perysee-consent="denied"/', $html );
		$this->assertMatchesRegularExpression( '/class="perysee-consent__button"[^>]*data-perysee-consent="granted"/', $html );
		$this->assertStringContainsString( 'href="https://shop.example/privacy/"', $html );
	}

	public function test_a_theme_can_replace_the_template() {
		$theme = sys_get_temp_dir() . '/perysee-banner-' . bin2hex( random_bytes( 4 ) ) . '.php';
		file_put_contents( $theme, '<div id="perysee-consent" class="theme"><?php echo esc_html( $texts["accept"] ); ?></div>' );

		$html = Perysee_Consent::render( Perysee_Consent::texts( $this->settings(), '' ), 'bar', Perysee_Consent::template_path( $theme ) );
		unlink( $theme );

		$this->assertSame( '<div id="perysee-consent" class="theme">Accept</div>', trim( $html ) );
	}

	public function test_without_a_privacy_page_the_banner_has_no_link() {
		$html = Perysee_Consent::render( Perysee_Consent::texts( $this->settings(), '' ), 'bar', Perysee_Consent::template_path( '' ) );

		$this->assertStringNotContainsString( '<a ', $html );
	}

	public function test_the_link_reopens_the_choice() {
		$this->assertSame( '<a href="#" class="perysee-consent-link" data-perysee-consent-open>Cookies</a>', Perysee_Consent::link( 'Cookies' ) );
		$this->assertStringContainsString( '>Manage my consent</a>', Perysee_Consent::link( '' ) );
		$this->assertStringContainsString( '&lt;b&gt;', Perysee_Consent::link( '<b>' ) );
	}
}
