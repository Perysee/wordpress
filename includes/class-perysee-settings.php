<?php
/**
 * The settings of the plugin, under Settings > Perysee.
 *
 * @package Perysee
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Perysee_Settings {

	const OPTION = 'perysee_settings';

	const DEFAULTS = array(
		'instance_url'   => '',
		'site_id'        => '',
		'excluded_roles' => array( 'administrator', 'editor' ),
		'sales'          => true,
		'add_to_cart'    => true,
		'begin_checkout' => true,
	);

	/** @return array The settings, with the defaults for what was never saved. */
	public static function all() {
		$saved = get_option( self::OPTION, array() );

		return array_merge( self::DEFAULTS, Perysee_Consent::DEFAULTS, is_array( $saved ) ? $saved : array() );
	}

	public static function get( $key ) {
		$all = self::all();

		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Cleans what the form sent: the address of the instance (https, or http on a local machine), the public
	 * identifier of the site (a UUID), existing roles, and the WooCommerce options.
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$clean = self::all();
		$url = isset( $input['instance_url'] ) ? esc_url_raw( trim( (string) $input['instance_url'] ), array( 'https', 'http' ) ) : '';
		$clean['instance_url'] = self::instance_url( $url );
		$site = isset( $input['site_id'] ) ? strtolower( trim( (string) $input['site_id'] ) ) : '';
		$clean['site_id'] = preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $site ) ? $site : '';
		$roles = array_keys( wp_roles()->get_names() );
		$clean['excluded_roles'] = array_values( array_intersect( isset( $input['excluded_roles'] ) && is_array( $input['excluded_roles'] ) ? array_map( 'strval', $input['excluded_roles'] ) : array(), $roles ) );
		foreach ( array( 'sales', 'add_to_cart', 'begin_checkout' ) as $flag ) {
			$clean[ $flag ] = ! empty( $input[ $flag ] );
		}
		$clean = array_merge( $clean, Perysee_Consent::sanitize( $input, current_user_can( 'unfiltered_html' ), $clean ) );
		foreach ( array( 'consent_accent', 'consent_background' ) as $color ) {
			if ( isset( $input[ $color ] ) && '' !== trim( (string) $input[ $color ] ) && '' === $clean[ $color ] ) {
				add_settings_error( self::OPTION, $color, __( 'A colour is written as #rrggbb, for example #1d4ed8. The default colour is used instead.', 'perysee' ) );
			}
		}
		if ( '' !== $site && '' === $clean['site_id'] ) {
			add_settings_error( self::OPTION, 'site_id', __( 'The site identifier is the UUID shown in Perysee, under the tracking snippet (data-site).', 'perysee' ) );
		}
		if ( isset( $input['instance_url'] ) && '' !== trim( (string) $input['instance_url'] ) && '' === $clean['instance_url'] ) {
			add_settings_error( self::OPTION, 'instance_url', __( 'The address of Perysee must start with https://.', 'perysee' ) );
		}
		self::save_token( $input );
		// What the instance returned belongs to the previous address or site.
		$before = self::all();
		if ( $before['instance_url'] !== $clean['instance_url'] || $before['site_id'] !== $clean['site_id'] ) {
			Perysee_Connection::forget();
			Perysee_Dashboard::forget();
		}

		return $clean;
	}

	/**
	 * The API token goes to its own option, never into the settings: it is not loaded on every page and never
	 * printed back. An empty field keeps it; removing it is an explicit choice.
	 */
	private static function save_token( array $input ) {
		if ( ! empty( $input['clear_api_token'] ) ) {
			delete_option( Perysee_Dashboard::TOKEN_OPTION );
			Perysee_Dashboard::forget();

			return;
		}
		$typed = isset( $input['api_token'] ) ? trim( (string) $input['api_token'] ) : '';
		if ( '' === $typed ) {
			return;
		}
		$token = Perysee_Dashboard::clean_token( $typed );
		if ( '' === $token ) {
			add_settings_error( self::OPTION, 'api_token', __( 'This does not look like a Perysee API token: copy it again from Perysee (API access).', 'perysee' ) );

			return;
		}
		update_option( Perysee_Dashboard::TOKEN_OPTION, $token, false );
		Perysee_Dashboard::forget();
	}

	/** The address of the instance without path, query nor trailing slash; https unless the host is local. */
	public static function instance_url( $url ) {
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || empty( $parts['scheme'] ) ) {
			return '';
		}
		$scheme = strtolower( $parts['scheme'] );
		$local = in_array( strtolower( $parts['host'] ), array( 'localhost', '127.0.0.1', '[::1]' ), true ) || '.test' === substr( strtolower( $parts['host'] ), -5 );
		if ( 'https' !== $scheme && ! ( 'http' === $scheme && $local ) ) {
			return '';
		}
		$path = isset( $parts['path'] ) ? rtrim( $parts['path'], '/' ) : '';

		return $scheme . '://' . strtolower( $parts['host'] ) . ( isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '' ) . $path;
	}

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings = self::all();
		$connection = Perysee_Connection::cached();
		$status = isset( $_GET['perysee-check'] ) ? sanitize_key( wp_unslash( $_GET['perysee-check'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$roles = wp_roles()->get_names();
		$woocommerce = class_exists( 'WooCommerce' );
		?>
		<div class="wrap">
			<h1>Perysee</h1>
			<?php settings_errors( self::OPTION ); ?>
			<?php self::notice( $status, $connection ); ?>
			<?php if ( $woocommerce && $connection && ! empty( $connection['currency'] ) && function_exists( 'get_woocommerce_currency' ) && strtoupper( get_woocommerce_currency() ) !== strtoupper( $connection['currency'] ) ) : ?>
				<div class="notice notice-warning"><p>
					<?php
					/* translators: 1: currency of the shop, 2: currency of the site in Perysee. */
					printf( esc_html__( 'The shop sells in %1$s, but the site counts amounts in %2$s in Perysee. Sales are sent as they are, without conversion: set the same currency in the settings of the site in Perysee.', 'perysee' ), esc_html( get_woocommerce_currency() ), esc_html( $connection['currency'] ) );
					?>
				</p></div>
			<?php endif; ?>
			<form method="post" action="options.php">
				<?php settings_fields( 'perysee' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="perysee-instance"><?php esc_html_e( 'Address of Perysee', 'perysee' ); ?></label></th>
						<td><input id="perysee-instance" class="regular-text" type="url" name="<?php echo esc_attr( self::OPTION ); ?>[instance_url]" value="<?php echo esc_attr( $settings['instance_url'] ); ?>" placeholder="https://analytics.example.com" required>
						<p class="description"><?php esc_html_e( 'The address you open Perysee at.', 'perysee' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><label for="perysee-site"><?php esc_html_e( 'Site identifier', 'perysee' ); ?></label></th>
						<td><input id="perysee-site" class="regular-text code" type="text" name="<?php echo esc_attr( self::OPTION ); ?>[site_id]" value="<?php echo esc_attr( $settings['site_id'] ); ?>" placeholder="0b0b0b0b-…" required>
						<p class="description"><?php esc_html_e( 'In Perysee: the site, then Settings > Tracking, the data-site value of the snippet.', 'perysee' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Not counted', 'perysee' ); ?></th>
						<td><fieldset>
							<?php foreach ( $roles as $role => $label ) : ?>
								<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[excluded_roles][]" value="<?php echo esc_attr( $role ); ?>" <?php checked( in_array( $role, $settings['excluded_roles'], true ) ); ?>> <?php echo esc_html( translate_user_role( $label ) ); ?></label><br>
							<?php endforeach; ?>
							<p class="description"><?php esc_html_e( 'Signed-in people with these roles get no tracker: their visits are not counted.', 'perysee' ); ?></p>
						</fieldset></td>
					</tr>
					<tr>
						<th scope="row"><label for="perysee-api-token"><?php esc_html_e( 'Dashboard widget', 'perysee' ); ?></label></th>
						<td>
							<input id="perysee-api-token" class="regular-text code" type="password" autocomplete="new-password" name="<?php echo esc_attr( self::OPTION ); ?>[api_token]" value="" placeholder="<?php echo esc_attr( '' !== Perysee_Dashboard::token() ? __( 'Token saved: leave empty to keep it', 'perysee' ) : '' ); ?>">
							<?php if ( '' !== Perysee_Dashboard::token() ) : ?>
								<br><label><input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[clear_api_token]" value="1"> <?php esc_html_e( 'Remove the token', 'perysee' ); ?></label>
							<?php endif; ?>
							<p class="description"><?php esc_html_e( 'Optional. A token of this site with the Overview scope, created in Perysee under API access, shows the visits of today and of the last 7 days on the dashboard of WordPress. It stays on this server.', 'perysee' ); ?></p>
						</td>
					</tr>
					<?php self::consent_rows( $settings, $connection ); ?>
					<?php if ( $woocommerce ) : ?>
					<tr>
						<th scope="row">WooCommerce</th>
						<td><fieldset>
							<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[sales]" value="1" <?php checked( $settings['sales'] ); ?>> <?php esc_html_e( 'Sales: a purchase event with the amount on the order confirmation page', 'perysee' ); ?></label><br>
							<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[add_to_cart]" value="1" <?php checked( $settings['add_to_cart'] ); ?>> <?php esc_html_e( 'Products added to the cart (add_to_cart)', 'perysee' ); ?></label><br>
							<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[begin_checkout]" value="1" <?php checked( $settings['begin_checkout'] ); ?>> <?php esc_html_e( 'Checkout started (begin_checkout)', 'perysee' ); ?></label>
							<p class="description"><?php esc_html_e( 'No name, e-mail address nor order number leaves the shop: the order is sent as an unguessable code, so a reloaded confirmation page counts once.', 'perysee' ); ?></p>
						</fieldset></td>
					</tr>
					<?php endif; ?>
				</table>
				<?php submit_button(); ?>
			</form>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="perysee_check">
				<?php wp_nonce_field( 'perysee_check' ); ?>
				<?php submit_button( __( 'Check the connection', 'perysee' ), 'secondary', 'submit', false ); ?>
			</form>
		</div>
		<?php
	}

	/** The consent part of the form: who asks the visitor, then the texts and the look of the banner of the plugin. */
	private static function consent_rows( array $settings, $connection ) {
		$name = esc_attr( self::OPTION );
		$required = null === $connection || Perysee_Consent::required( $connection );
		$modes = array(
			'banner'         => __( 'The banner of Perysee, below', 'perysee' ),
			'wp_consent_api' => __( 'Another consent tool, through the WP Consent API', 'perysee' ),
			'manual'         => __( 'I handle it myself (lueur.push([\'consent\', true]))', 'perysee' ),
		);
		$positions = array(
			'bar'   => __( 'Bar at the bottom', 'perysee' ),
			'left'  => __( 'Box at the bottom left', 'perysee' ),
			'right' => __( 'Box at the bottom right', 'perysee' ),
		);
		$defaults = Perysee_Consent::texts( array(), '' );
		$text_fields = array(
			'title'  => __( 'Title', 'perysee' ),
			'accept' => __( 'Accept button', 'perysee' ),
			'refuse' => __( 'Decline button', 'perysee' ),
			'more'   => __( 'Privacy policy link', 'perysee' ),
		);
		?>
		<tr>
			<th scope="row"><?php esc_html_e( 'Consent', 'perysee' ); ?></th>
			<td><fieldset>
				<?php if ( ! $required ) : ?>
					<p class="description"><?php esc_html_e( 'In Perysee, this site does not wait for consent: no banner is shown. Change the consent policy of the site in Perysee to ask for it.', 'perysee' ); ?></p>
				<?php endif; ?>
				<?php foreach ( $modes as $mode => $label ) : ?>
					<label><input type="radio" name="<?php echo $name; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>[consent_mode]" value="<?php echo esc_attr( $mode ); ?>" <?php checked( $settings['consent_mode'], $mode ); ?>> <?php echo esc_html( $label ); ?></label><br>
				<?php endforeach; ?>
				<?php if ( 'wp_consent_api' === $settings['consent_mode'] && ! function_exists( 'wp_has_consent' ) ) : ?>
					<p class="description" style="color:#b32d2e"><?php esc_html_e( 'The WP Consent API plugin is not active: install it, with a consent tool that supports it, or no visit is counted.', 'perysee' ); ?></p>
				<?php endif; ?>
				<p class="description"><?php esc_html_e( 'Visits are counted only once the visitor has accepted, when the site waits for consent. With the WP Consent API, the statistics category decides, once a consent tool sets the consent type.', 'perysee' ); ?></p>
			</fieldset></td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Banner texts', 'perysee' ); ?></th>
			<td>
				<?php foreach ( $text_fields as $key => $label ) : ?>
					<p><label for="perysee-consent-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label><br>
					<input id="perysee-consent-<?php echo esc_attr( $key ); ?>" class="regular-text" type="text" maxlength="120" name="<?php echo $name; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>[consent_<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $settings[ 'consent_' . $key ] ); ?>" placeholder="<?php echo esc_attr( $defaults[ $key ] ); ?>"></p>
				<?php endforeach; ?>
				<p><label for="perysee-consent-text"><?php esc_html_e( 'Text', 'perysee' ); ?></label><br>
				<textarea id="perysee-consent-text" class="large-text" rows="3" maxlength="1000" name="<?php echo $name; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>[consent_text]" placeholder="<?php echo esc_attr( $defaults['text'] ); ?>"><?php echo esc_textarea( $settings['consent_text'] ); ?></textarea></p>
				<p class="description"><?php esc_html_e( 'Leave a field empty to use the default text, translated in the language of the site. The link goes to the privacy policy page set in Settings > Privacy.', 'perysee' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Banner look', 'perysee' ); ?></th>
			<td>
				<p><label for="perysee-consent-position"><?php esc_html_e( 'Position', 'perysee' ); ?></label><br>
				<select id="perysee-consent-position" name="<?php echo $name; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>[consent_position]">
					<?php foreach ( $positions as $position => $label ) : ?>
						<option value="<?php echo esc_attr( $position ); ?>" <?php selected( $settings['consent_position'], $position ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select></p>
				<p><label for="perysee-consent-accent"><?php esc_html_e( 'Button colour', 'perysee' ); ?></label>
				<input id="perysee-consent-accent" class="code" style="width:7.5em" type="text" maxlength="7" name="<?php echo $name; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>[consent_accent]" value="<?php echo esc_attr( $settings['consent_accent'] ); ?>" placeholder="#1d4ed8">
				<label for="perysee-consent-background"><?php esc_html_e( 'Background', 'perysee' ); ?></label>
				<input id="perysee-consent-background" class="code" style="width:7.5em" type="text" maxlength="7" name="<?php echo $name; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>[consent_background]" value="<?php echo esc_attr( $settings['consent_background'] ); ?>" placeholder="#ffffff">
				<label for="perysee-consent-radius"><?php esc_html_e( 'Corners (px)', 'perysee' ); ?></label>
				<input id="perysee-consent-radius" class="small-text" type="number" min="0" max="24" name="<?php echo $name; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>[consent_radius]" value="<?php echo esc_attr( (string) $settings['consent_radius'] ); ?>" placeholder="8"></p>
				<p><label for="perysee-consent-css"><?php esc_html_e( 'Custom CSS', 'perysee' ); ?></label><br>
				<textarea id="perysee-consent-css" class="large-text code" rows="5" name="<?php echo $name; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>[consent_css]" placeholder=".perysee-consent { --perysee-consent-width: 360px; }" <?php disabled( ! current_user_can( 'unfiltered_html' ) ); ?>><?php echo esc_textarea( $settings['consent_css'] ); ?></textarea></p>
				<p class="description">
					<?php esc_html_e( 'The banner uses the classes .perysee-consent, .perysee-consent__title, __text, __actions and __button, and CSS variables named --perysee-consent-*. For a banner of your own, copy templates/consent-banner.php of the plugin to perysee/consent-banner.php in your theme.', 'perysee' ); ?>
				</p>
				<p class="description">
					<?php
					/* translators: %s: the shortcode. */
					printf( esc_html__( 'Let visitors change their choice: add %s to the footer or the privacy page.', 'perysee' ), '<code>[perysee_consent_link]</code>' );
					?>
				</p>
			</td>
		</tr>
		<?php
	}

	private static function notice( $status, $connection ) {
		$messages = array(
			'ok'          => array( 'success', __( 'Connected: the tracker is on every page of the site.', 'perysee' ) ),
			'unknown'     => array( 'error', __( 'Perysee does not know this site identifier. Copy it again from the tracking snippet.', 'perysee' ) ),
			'unreachable' => array( 'error', __( 'Perysee could not be reached at this address. Check it, and that this server can reach it.', 'perysee' ) ),
			'invalid'     => array( 'error', __( 'Perysee answered something unexpected. Check the address.', 'perysee' ) ),
			'incomplete'  => array( 'warning', __( 'Give the address of Perysee and the site identifier, then save.', 'perysee' ) ),
		);
		if ( isset( $messages[ $status ] ) ) {
			printf( '<div class="notice notice-%1$s"><p>%2$s</p></div>', esc_attr( $messages[ $status ][0] ), esc_html( $messages[ $status ][1] ) );
		} elseif ( ! $connection ) {
			printf( '<div class="notice notice-info"><p>%s</p></div>', esc_html__( 'Save the settings, then check the connection: the tracker is added once Perysee has answered.', 'perysee' ) );
		}
	}
}
