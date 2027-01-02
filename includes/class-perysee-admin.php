<?php
/**
 * The screens of the plugin, under their own menu: dashboard, settings and connection. Everything is drawn in PHP
 * with the styles of assets/admin.css: no external library, no external asset.
 *
 * @package Perysee
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Perysee_Admin {

	public static function boot() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_bar_menu', array( __CLASS__, 'bar' ), 90 );
	}

	public static function menu() {
		add_menu_page( 'Perysee', 'Perysee', 'manage_options', 'perysee', array( __CLASS__, 'dashboard' ), self::icon() );
		add_submenu_page( 'perysee', __( 'Dashboard', 'perysee' ), __( 'Dashboard', 'perysee' ), 'manage_options', 'perysee', array( __CLASS__, 'dashboard' ) );
		add_submenu_page( 'perysee', __( 'Settings', 'perysee' ), __( 'Settings', 'perysee' ), 'manage_options', 'perysee-settings', array( __CLASS__, 'settings' ) );
		add_submenu_page( 'perysee', __( 'Connection', 'perysee' ), __( 'Connection', 'perysee' ), 'manage_options', 'perysee-connect', array( __CLASS__, 'connect' ) );
	}

	/**
	 * The mark of Perysee for the menu: one colour on a square, which WordPress repaints with the colours of the
	 * admin theme (svg-painter), like its own icons.
	 */
	private static function icon() {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="-72 -16 448 448"><path fill="#a7aaad" d="M192 0V96H288V224H224V160H128V64H64V416H0V0H192Z"/><circle fill="#a7aaad" cx="256" cy="304" r="48"/></svg>';

		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- the menu icon format of WordPress.
	}

	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, 'perysee' ) && 'index.php' !== $hook ) {
			return;
		}
		wp_enqueue_style( 'perysee-admin', plugins_url( 'assets/admin.css', PERYSEE_FILE ), array(), PERYSEE_VERSION );
		wp_enqueue_script( 'perysee-admin', plugins_url( 'assets/admin.js', PERYSEE_FILE ), array(), PERYSEE_VERSION, true );
	}

	/** The views of the page on screen over 30 days, in the bar of the site, for those who may see the figures. */
	public static function bar( $bar ) {
		if ( is_admin() || ! current_user_can( Perysee_Dashboard::capability() ) || '' === Perysee_Dashboard::token() ) {
			return;
		}
		$request = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		$path    = Perysee_Paths::current();
		$path    = '' !== $path ? $path : (string) wp_parse_url( $request, PHP_URL_PATH );
		$data    = Perysee_Stats::get( 'overview', Perysee_Stats::range( 30, current_time( 'Y-m-d' ) ) + array( 'filters' => array( 'path' => array( $path ) ) ) );
		if ( ! isset( $data['totals']['pageviews'] ) ) {
			return;
		}
		$bar->add_node(
			array(
				'id'    => 'perysee',
				/* translators: %s: number of page views. */
				'title' => esc_html( sprintf( __( 'Perysee: %s views in 30 days', 'perysee' ), number_format_i18n( (int) $data['totals']['pageviews'] ) ) ),
				'href'  => admin_url( 'admin.php?page=perysee' ),
			)
		);
	}

	private static function mark() {
		return '<img class="pz-mark" src="' . esc_url( plugins_url( 'assets/logo.svg', PERYSEE_FILE ) ) . '" alt="">';
	}

	private static function host() {
		return (string) wp_parse_url( (string) Perysee_Settings::get( 'instance_url' ), PHP_URL_HOST );
	}

	private static function connected() {
		return null !== Perysee_Connection::cached();
	}

	/* ---------- Dashboard ---------- */

	public static function dashboard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$days = isset( $_GET['days'] ) ? absint( $_GET['days'] ) : 28;
		$days = in_array( $days, Perysee_Stats::PERIODS, true ) ? $days : 28;
		echo '<div class="wrap pz"><h1 class="screen-reader-text">Perysee</h1><div class="pz-sheet">';
		self::head( __( 'Dashboard', 'perysee' ), self::connected() ? (string) wp_parse_url( home_url(), PHP_URL_HOST ) : '', $days );
		if ( ! self::connected() ) {
			self::empty_state( __( 'Connect your Perysee to measure this site.', 'perysee' ), admin_url( 'admin.php?page=perysee-connect' ), __( 'Connect', 'perysee' ) );
		} elseif ( '' === Perysee_Dashboard::token() ) {
			self::empty_state( __( 'The tracker is in place. Connect in one click, or save an API token, to see the figures here.', 'perysee' ), admin_url( 'admin.php?page=perysee-connect' ), __( 'Connect', 'perysee' ) );
		} else {
			self::figures( $days );
		}
		echo '</div></div>';
	}

	private static function head( $title, $sub, $days = null ) {
		echo '<div class="pz-head">' . self::mark() . '<b>' . esc_html( $title ) . '</b><span class="pz-dim">' . esc_html( $sub ) . '</span><div class="pz-r">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mark().
		if ( null !== $days ) {
			echo '<div class="pz-seg">';
			foreach ( Perysee_Stats::PERIODS as $period ) {
				/* translators: %d: number of days. */
				printf( '<a href="%s" class="%s">%s</a>', esc_url( admin_url( 'admin.php?page=perysee&days=' . $period ) ), $period === $days ? 'is-on' : '', esc_html( sprintf( __( '%d days', 'perysee' ), $period ) ) );
			}
			echo '</div>';
		}
		if ( self::connected() ) {
			printf( '<a class="pz-btn is-line" href="%s" target="_blank" rel="noopener">%s ↗</a>', esc_url( (string) Perysee_Settings::get( 'instance_url' ) ), esc_html__( 'Open Perysee', 'perysee' ) );
		}
		echo '</div></div>';
	}

	private static function empty_state( $text, $url, $action ) {
		printf( '<div class="pz-empty"><p>%s</p><a class="pz-btn" href="%s">%s</a></div>', esc_html( $text ), esc_url( $url ), esc_html( $action ) );
	}

	private static function figures( $days ) {
		$range    = Perysee_Stats::range( $days, current_time( 'Y-m-d' ) );
		$compared = $range + array( 'compare' => 'previous' );
		$overview = Perysee_Stats::get( 'overview', $compared );
		if ( null === $overview ) {
			self::empty_state( __( 'Perysee did not answer. The figures come back once it does.', 'perysee' ), admin_url( 'admin.php?page=perysee-settings' ), __( 'Settings', 'perysee' ) );

			return;
		}
		$figures = Perysee_Dashboard::figures( array( 'data' => $overview ) );
		$sales   = class_exists( 'WooCommerce' ) ? Perysee_Stats::get( 'events/purchase/properties', $compared ) : null;
		$cells   = array(
			array( __( 'Pageviews', 'perysee' ), $figures['pageviews']['value'], $figures['pageviews']['change'] ),
			array( __( 'Sessions', 'perysee' ), $figures['sessions']['value'], $figures['sessions']['change'] ),
		);
		if ( $sales && $sales['count'] > 0 ) {
			$money   = number_format_i18n( (float) $sales['value'], 0 ) . ' ' . $sales['currency'];
			/* translators: %s: number of orders. */
			$cells[] = array( sprintf( __( 'Sales · %s orders', 'perysee' ), number_format_i18n( $sales['count'] ) ), $money, Perysee_Stats::change( (float) $sales['value'], $sales['previous']['value'] ?? null ) );
			if ( $figures['sessions']['value'] ) {
				$cells[] = array( __( 'Conversion rate', 'perysee' ), number_format_i18n( $sales['count'] * 100 / $figures['sessions']['value'], 1 ) . ' %', null );
			}
		} else {
			$cells[] = array( __( 'Events', 'perysee' ), $figures['custom_events']['value'], $figures['custom_events']['change'] );
		}
		echo '<div class="pz-strip">';
		foreach ( $cells as $cell ) {
			$value = null === $cell[1] ? '—' : ( is_int( $cell[1] ) ? number_format_i18n( $cell[1] ) : $cell[1] );
			echo '<div class="pz-cell"><small>' . esc_html( $cell[0] ) . '</small><strong>' . esc_html( $value ) . '</strong>';
			self::delta( $cell[2] );
			echo '</div>';
		}
		echo '</div><div class="pz-body"><div>';
		self::chart( $range, $days );
		self::breakdown( __( 'Top pages', 'perysee' ), __( 'views', 'perysee' ), self::rows( 'path', $range, 8 ) );
		echo '</div><div>';
		self::breakdown( __( 'Sources', 'perysee' ), __( 'views', 'perysee' ), self::rows( 'source', $range, 7 ) );
		if ( $sales && $sales['count'] > 0 ) {
			self::breakdown( __( 'Products sold', 'perysee' ), __( 'orders', 'perysee' ), Perysee_Stats::property( $sales, 'product' ) );
		}
		echo '</div></div><div class="pz-three">';
		self::breakdown( __( 'Countries', 'perysee' ), __( 'views', 'perysee' ), self::rows( 'country', $range, 5 ) );
		self::breakdown( __( 'Devices', 'perysee' ), __( 'views', 'perysee' ), self::rows( 'device', $range, 3 ) );
		$missing = Perysee_Stats::get( 'events/not_found/properties', $range );
		self::breakdown( __( 'Pages not found', 'perysee' ), __( 'views', 'perysee' ), Perysee_Stats::property( $missing, 'path' ) );
		echo '</div>';
	}

	private static function delta( $change ) {
		if ( null !== $change ) {
			printf( '<span class="pz-delta %s">%s %s</span>', $change < 0 ? 'is-down' : 'is-up', $change < 0 ? '↓' : '↑', esc_html( abs( $change ) . ' %' ) );
		}
	}

	private static function rows( $dimension, array $range, $limit ) {
		$data = Perysee_Stats::get( 'dimensions/' . $dimension, $range );
		$rows = array();
		foreach ( array_slice( isset( $data['rows'] ) ? $data['rows'] : array(), 0, $limit ) as $row ) {
			$value = (string) $row['value'];
			if ( 'path' === $dimension && '/' === $value ) {
				$value = __( 'Home page', 'perysee' );
			}
			$rows[] = array( 'value' => self::label( $dimension, $value ), 'count' => (int) $row['count'] );
		}

		return $rows;
	}

	/** A country code or a device kind in words. */
	private static function label( $dimension, $value ) {
		if ( 'country' === $dimension && function_exists( 'locale_get_display_region' ) && 2 === strlen( $value ) ) {
			return locale_get_display_region( '-' . $value, determine_locale() );
		}
		$devices = array(
			'desktop' => __( 'Computer', 'perysee' ),
			'mobile'  => __( 'Phone', 'perysee' ),
			'tablet'  => __( 'Tablet', 'perysee' ),
		);

		return 'device' === $dimension && isset( $devices[ $value ] ) ? $devices[ $value ] : $value;
	}

	private static function breakdown( $title, $unit, array $rows ) {
		echo '<div class="pz-sect"><div class="pz-title"><i></i>' . esc_html( $title ) . '<small>' . esc_html( $unit ) . '</small></div>';
		if ( ! $rows ) {
			echo '<p class="pz-dim">' . esc_html__( 'Nothing over this period.', 'perysee' ) . '</p></div>';

			return;
		}
		$max = max( 1, max( array_column( $rows, 'count' ) ) );
		foreach ( $rows as $row ) {
			printf( '<div class="pz-row"><u style="width:%d%%"></u><span title="%s">%s</span><b>%s</b></div>', (int) round( $row['count'] * 100 / $max ), esc_attr( $row['value'] ), esc_html( $row['value'] ), esc_html( number_format_i18n( $row['count'] ) ) );
		}
		echo '</div>';
	}

	private static function chart( array $range, $days ) {
		$series = Perysee_Stats::get( 'timeseries', $range );
		$points = isset( $series['points'] ) ? $series['points'] : array();
		$before = Perysee_Stats::get( 'timeseries', Perysee_Stats::range( $days, ( new DateTimeImmutable( $range['from'] ) )->modify( '-1 day' )->format( 'Y-m-d' ) ) );
		$now    = array_map( 'intval', array_column( $points, 'pageviews' ) );
		$then   = array_map( 'intval', array_column( isset( $before['points'] ) ? $before['points'] : array(), 'pageviews' ) );
		$max    = Perysee_Stats::ceiling( max( array_merge( array( 0 ), $now, $then ) ) );
		echo '<div class="pz-sect"><div class="pz-title"><i></i>' . esc_html__( 'Pageviews per day', 'perysee' ) . '<span class="pz-leg"><em>' . esc_html__( 'This period', 'perysee' ) . '</em><em>' . esc_html__( 'Before', 'perysee' ) . '</em></span></div>';
		if ( ! $now ) {
			echo '<p class="pz-dim">' . esc_html__( 'Nothing over this period.', 'perysee' ) . '</p></div>';

			return;
		}
		$path = Perysee_Stats::curve( $now, 1000, 180, $max );
		$days_data = array_map(
			function ( $point ) {
				return array( 'd' => date_i18n( get_option( 'date_format' ), strtotime( $point['date'] ) ), 'v' => number_format_i18n( (int) $point['pageviews'] ) );
			},
			$points
		);
		echo '<div class="pz-chart" data-points="' . esc_attr( wp_json_encode( $days_data ) ) . '">';
		foreach ( array( 0, 33.3, 66.6 ) as $i => $top ) {
			printf( '<div class="pz-y" style="top:%s%%"><span>%s</span></div>', esc_attr( $top ), esc_html( number_format_i18n( (int) round( $max * ( 3 - $i ) / 3 ) ) ) );
		}
		echo '<svg viewBox="0 0 1000 180" preserveAspectRatio="none" role="img" aria-label="' . esc_attr__( 'Pageviews per day', 'perysee' ) . '">';
		if ( $then ) {
			echo '<path class="pz-then" d="' . esc_attr( Perysee_Stats::curve( $then, 1000, 180, $max ) ) . '"/>';
		}
		echo '<path class="pz-area" d="' . esc_attr( $path . ' V180 H0Z' ) . '"/><path class="pz-line" d="' . esc_attr( $path ) . '"/></svg><div class="pz-tip" hidden></div></div>';
		printf( '<div class="pz-x"><span>%s</span><span>%s</span></div></div>', esc_html( date_i18n( get_option( 'date_format' ), strtotime( $range['from'] ) ) ), esc_html( date_i18n( get_option( 'date_format' ), strtotime( $range['to'] ) ) ) );
	}

	/* ---------- Connection ---------- */

	public static function connect() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$status   = isset( $_GET['perysee-connect'] ) ? sanitize_key( wp_unslash( $_GET['perysee-connect'] ) ) : '';
		$messages = array(
			'address'     => __( 'The address of Perysee must start with https://.', 'perysee' ),
			'expired'     => __( 'The connection took too long. Start it again.', 'perysee' ),
			'denied'      => __( 'The connection was cancelled in Perysee.', 'perysee' ),
			'failed'      => __( 'Perysee did not confirm the connection. It may be an older version: enter the identifier by hand in the settings.', 'perysee' ),
			'unreachable' => __( 'Perysee could not be reached at this address. Check it, and that this server can reach it.', 'perysee' ),
		);
		echo '<div class="wrap pz"><h1 class="screen-reader-text">Perysee</h1><div class="pz-wizard"><div class="pz-sheet pz-card">' . self::mark(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mark().
		if ( isset( $messages[ $status ] ) ) {
			printf( '<p class="pz-alert">%s</p>', esc_html( $messages[ $status ] ) );
		}
		if ( self::connected() ) {
			printf( '<h2>%s</h2><p>%s</p>', esc_html__( 'Connected', 'perysee' ), esc_html( sprintf( /* translators: %s: host of the Perysee instance. */ __( 'This site is measured by %s.', 'perysee' ), self::host() ) ) );
			printf( '<a class="pz-btn" href="%s">%s</a> ', esc_url( admin_url( 'admin.php?page=perysee' ) ), esc_html__( 'Open the dashboard', 'perysee' ) );
			echo '<form class="pz-inline" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="perysee_disconnect">';
			wp_nonce_field( 'perysee_disconnect' );
			echo '<button class="pz-btn is-line">' . esc_html__( 'Disconnect', 'perysee' ) . '</button></form>';
		} else {
			printf( '<h2>%s</h2><p>%s</p>', esc_html__( 'Connect Perysee', 'perysee' ), esc_html__( 'Your statistics stay on your server. Give the address of your Perysee, then allow this site.', 'perysee' ) );
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="perysee_connect">';
			wp_nonce_field( 'perysee_connect' );
			printf( '<label for="pz-url">%s</label><input id="pz-url" type="url" name="instance_url" required placeholder="https://analytics.example.com" value="%s">', esc_html__( 'Address of Perysee', 'perysee' ), esc_attr( (string) Perysee_Settings::get( 'instance_url' ) ) );
			echo '<ul><li>' . esc_html__( 'The tracker on every page', 'perysee' ) . '</li><li>' . esc_html__( 'The dashboard in WordPress, read-only', 'perysee' ) . '</li><li>' . esc_html__( 'WooCommerce sales, without personal data', 'perysee' ) . '</li></ul>';
			echo '<button class="pz-btn">' . esc_html__( 'Connect', 'perysee' ) . ' →</button></form>';
			printf( '<p class="pz-small"><a href="%s">%s</a></p>', esc_url( admin_url( 'admin.php?page=perysee-settings' ) ), esc_html__( 'Older version of Perysee? Enter the identifier by hand', 'perysee' ) );
		}
		echo '</div></div></div>';
	}

	/* ---------- Settings ---------- */

	private static function toggle( $name, $value, $checked, $label ) {
		printf( '<label class="pz-switch"><input type="checkbox" name="%s" value="%s" %s><i></i>%s</label>', esc_attr( $name ), esc_attr( $value ), checked( $checked, true, false ), esc_html( $label ) );
	}

	private static function option( $title, $hint ) {
		echo '<div class="pz-opt"><div class="pz-opt-label"><b>' . esc_html( $title ) . '</b><small>' . esc_html( $hint ) . '</small></div><div class="pz-opt-field">';
	}

	public static function settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings   = Perysee_Settings::all();
		$connection = Perysee_Connection::cached();
		$name       = Perysee_Settings::OPTION;
		$shop       = class_exists( 'WooCommerce' );
		$tabs       = array(
			'connection' => __( 'Connection', 'perysee' ),
			'tracking'   => __( 'Tracking', 'perysee' ),
			'consent'    => __( 'Consent', 'perysee' ),
		);
		if ( $shop ) {
			$tabs['woocommerce'] = 'WooCommerce';
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'tracking';
		$tab = isset( $tabs[ $tab ] ) ? $tab : 'tracking';

		echo '<div class="wrap pz"><h1 class="screen-reader-text">Perysee</h1>';
		settings_errors( Perysee_Settings::OPTION );
		echo '<form method="post" action="options.php" class="pz-sheet" data-pz-tabs>';
		settings_fields( 'perysee' );
		echo '<div class="pz-head">' . self::mark() . '<b>' . esc_html__( 'Settings', 'perysee' ) . '</b><div class="pz-r">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in mark().
		if ( $connection ) {
			/* translators: %s: host of the Perysee instance. */
			echo '<span class="pz-status"><i></i>' . esc_html( sprintf( __( 'Connected to %s', 'perysee' ), self::host() ) ) . '</span>';
		}
		echo '<button class="pz-btn">' . esc_html__( 'Save', 'perysee' ) . '</button></div></div><div class="pz-tabs" role="tablist">';
		foreach ( $tabs as $key => $label ) {
			printf( '<button type="button" role="tab" data-tab="%s" aria-selected="%s">%s</button>', esc_attr( $key ), $key === $tab ? 'true' : 'false', esc_html( $label ) );
		}
		echo '</div>';

		// Connection.
		printf( '<div data-panel="connection" %s>', 'connection' === $tab ? '' : 'hidden' );
		self::option( __( 'Address of Perysee', 'perysee' ), __( 'The address you open Perysee at.', 'perysee' ) );
		printf( '<input type="url" name="%s[instance_url]" value="%s" placeholder="https://analytics.example.com">', esc_attr( $name ), esc_attr( $settings['instance_url'] ) );
		echo '</div></div>';
		self::option( __( 'Site identifier', 'perysee' ), __( 'Filled by the one-click connection. By hand: the data-site value of the tracking snippet.', 'perysee' ) );
		printf( '<input type="text" class="code" name="%s[site_id]" value="%s">', esc_attr( $name ), esc_attr( $settings['site_id'] ) );
		echo '</div></div>';
		self::option( __( 'API token', 'perysee' ), __( 'Read-only, for the figures shown in WordPress. It stays on this server.', 'perysee' ) );
		printf( '<input type="password" autocomplete="new-password" name="%s[api_token]" placeholder="%s">', esc_attr( $name ), esc_attr( '' !== Perysee_Dashboard::token() ? __( 'Token saved: leave empty to keep it', 'perysee' ) : '' ) );
		if ( '' !== Perysee_Dashboard::token() ) {
			self::toggle( $name . '[clear_api_token]', '1', false, __( 'Remove the token', 'perysee' ) );
		}
		echo '</div></div></div>';

		// Tracking.
		printf( '<div data-panel="tracking" %s>', 'tracking' === $tab ? '' : 'hidden' );
		self::option( __( 'Not counted', 'perysee' ), __( 'Signed-in people with these roles.', 'perysee' ) );
		foreach ( wp_roles()->get_names() as $role => $label ) {
			self::toggle( $name . '[excluded_roles][]', $role, in_array( $role, $settings['excluded_roles'], true ), translate_user_role( $label ) );
		}
		if ( array_intersect( (array) wp_get_current_user()->roles, (array) $settings['excluded_roles'] ) ) {
			echo '<p class="pz-warn">' . esc_html__( 'Your role is not counted: your own visits do not appear.', 'perysee' ) . '</p>';
		}
		echo '</div></div>';
		self::option( __( 'First-party relay', 'perysee' ), __( 'Visitors load the tracker from this site and send to it, at addresses of its own, so that content blockers do not stop them. Each send then passes through your server.', 'perysee' ) );
		self::toggle( $name . '[relay]', '1', $settings['relay'], __( 'Send through this site', 'perysee' ) );
		if ( $settings['relay'] && ! Perysee_Relay::active() ) {
			echo '<p class="pz-warn">' . esc_html( '' === Perysee_Relay::key() ? __( 'Not active: connect this site again with the one-click connection.', 'perysee' ) : __( 'Not active: Perysee did not accept the key. Check the connection, update Perysee, or connect this site again.', 'perysee' ) ) . '</p>';
		}
		echo '</div></div>';
		self::option( __( 'Are your pages measured?', 'perysee' ), __( 'The server opens one page of each kind, as a visitor, and looks for the tracker.', 'perysee' ) );
		$check  = get_option( Perysee_Check::OPTION );
		$states = array(
			'ok'          => __( 'measured', 'perysee' ),
			'missing'     => __( 'tracker not found: the theme may not call wp_head(), or a cache serves an old page', 'perysee' ),
			'delayed'     => __( 'tracker delayed by an optimisation plugin: exclude lueur.js', 'perysee' ),
			'unreachable' => __( 'the server could not open this page', 'perysee' ),
		);
		echo '<div id="perysee-pages">';
		foreach ( is_array( $check ) ? $check['pages'] : array() as $page ) {
			printf( '<div class="pz-check is-%s"><i></i><a href="%s" target="_blank" rel="noopener">%s</a><em>%s</em></div>', esc_attr( $page['state'] ), esc_url( $page['url'] ), esc_html( $page['label'] ), esc_html( $states[ $page['state'] ] ?? '' ) );
		}
		if ( Perysee_Paths::ambiguous( get_option( 'permalink_structure' ) ) ) {
			echo '<p class="pz-dim">' . esc_html__( 'Your permalinks are numbers or plain addresses: Perysee names each page from its title slug so that they stay apart.', 'perysee' ) . '</p>';
		}
		echo '</div><button class="pz-btn is-line" form="perysee-check-pages" ' . disabled( null === $connection, true, false ) . '>' . esc_html__( 'Check my pages', 'perysee' ) . '</button></div></div></div>';

		// Consent.
		self::consent( $settings, $connection, $tab );

		if ( $shop ) {
			printf( '<div data-panel="woocommerce" %s>', 'woocommerce' === $tab ? '' : 'hidden' );
			self::option( __( 'What is measured', 'perysee' ), __( 'No name, e-mail address nor order number leaves the shop.', 'perysee' ) );
			self::toggle( $name . '[sales]', '1', $settings['sales'], __( 'Sales, with their amount', 'perysee' ) );
			self::toggle( $name . '[add_to_cart]', '1', $settings['add_to_cart'], __( 'Products added to the cart', 'perysee' ) );
			self::toggle( $name . '[begin_checkout]', '1', $settings['begin_checkout'], __( 'Checkout started', 'perysee' ) );
			if ( $connection && ! empty( $connection['currency'] ) && function_exists( 'get_woocommerce_currency' ) && strtoupper( get_woocommerce_currency() ) !== strtoupper( $connection['currency'] ) ) {
				/* translators: 1: currency of the shop, 2: currency of the site in Perysee. */
				echo '<p class="pz-warn">' . esc_html( sprintf( __( 'The shop sells in %1$s but Perysee counts in %2$s: set the same currency in the settings of the site in Perysee.', 'perysee' ), get_woocommerce_currency(), $connection['currency'] ) ) . '</p>';
			}
			echo '</div></div></div>';
		} else {
			// Without WooCommerce the choices are kept as they are.
			foreach ( array( 'sales', 'add_to_cart', 'begin_checkout' ) as $flag ) {
				if ( $settings[ $flag ] ) {
					printf( '<input type="hidden" name="%s[%s]" value="1">', esc_attr( $name ), esc_attr( $flag ) );
				}
			}
		}
		echo '</form><form id="perysee-check-pages" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="perysee_pages">';
		wp_nonce_field( 'perysee_pages' );
		echo '</form></div>';
	}

	private static function choices( $name, array $choices, $current ) {
		echo '<div class="pz-chips">';
		foreach ( $choices as $value => $label ) {
			printf( '<label><input type="radio" name="%s" value="%s" %s><span>%s</span></label>', esc_attr( $name ), esc_attr( $value ), checked( $current, $value, false ), esc_html( $label ) );
		}
		echo '</div>';
	}

	private static function consent( array $settings, $connection, $tab ) {
		$name     = Perysee_Settings::OPTION;
		$defaults = Perysee_Consent::texts( array(), '' );
		printf( '<div data-panel="consent" %s>', 'consent' === $tab ? '' : 'hidden' );
		self::option( __( 'Who asks the visitor?', 'perysee' ), __( 'Visits are counted after acceptance when the site waits for consent.', 'perysee' ) );
		self::choices(
			$name . '[consent_mode]',
			array(
				'banner'         => __( 'The Perysee banner', 'perysee' ),
				'wp_consent_api' => __( 'Another tool (WP Consent API)', 'perysee' ),
				'manual'         => __( 'I handle it', 'perysee' ),
			),
			$settings['consent_mode']
		);
		if ( null !== $connection && ! Perysee_Consent::required( $connection ) ) {
			echo '<p class="pz-dim">' . esc_html__( 'In Perysee, this site does not wait for consent: no banner is shown.', 'perysee' ) . '</p>';
		}
		if ( 'wp_consent_api' === $settings['consent_mode'] && ! function_exists( 'wp_has_consent' ) ) {
			echo '<p class="pz-warn">' . esc_html__( 'The WP Consent API plugin is not active: install it, with a consent tool that supports it, or no visit is counted.', 'perysee' ) . '</p>';
		}
		echo '</div></div>';
		self::option( __( 'Position', 'perysee' ), '' );
		self::choices(
			$name . '[consent_position]',
			array(
				'bar'   => __( 'Bar at the bottom', 'perysee' ),
				'left'  => __( 'Bottom left', 'perysee' ),
				'right' => __( 'Bottom right', 'perysee' ),
			),
			$settings['consent_position']
		);
		echo '</div></div>';
		self::option( __( 'Texts', 'perysee' ), __( 'Empty fields use the default text, translated.', 'perysee' ) );
		foreach ( array( 'title', 'accept', 'refuse', 'more' ) as $key ) {
			printf( '<input type="text" maxlength="120" name="%s[consent_%s]" value="%s" placeholder="%s" data-preview="%s">', esc_attr( $name ), esc_attr( $key ), esc_attr( $settings[ 'consent_' . $key ] ), esc_attr( $defaults[ $key ] ), esc_attr( $key ) );
		}
		printf( '<textarea rows="3" maxlength="1000" name="%s[consent_text]" placeholder="%s" data-preview="text">%s</textarea>', esc_attr( $name ), esc_attr( $defaults['text'] ), esc_textarea( $settings['consent_text'] ) );
		echo '</div></div>';
		self::option( __( 'Look', 'perysee' ), __( 'Colours as #rrggbb, corners in pixels.', 'perysee' ) );
		foreach ( array( 'accent' => __( 'Button colour', 'perysee' ), 'background' => __( 'Background', 'perysee' ) ) as $key => $label ) {
			printf( '<label class="pz-inline">%s <input type="text" maxlength="7" class="pz-short" name="%s[consent_%s]" value="%s" placeholder="%s" data-preview="%s"></label>', esc_html( $label ), esc_attr( $name ), esc_attr( $key ), esc_attr( $settings[ 'consent_' . $key ] ), 'accent' === $key ? '#1d4ed8' : '#ffffff', esc_attr( $key ) );
		}
		printf( '<label class="pz-inline">%s <input type="number" min="0" max="24" class="pz-short" name="%s[consent_radius]" value="%s" placeholder="8" data-preview="radius"></label>', esc_html__( 'Corners', 'perysee' ), esc_attr( $name ), esc_attr( (string) $settings['consent_radius'] ) );
		printf( '<textarea rows="4" class="code" name="%s[consent_css]" placeholder=".perysee-consent { --perysee-consent-width: 360px; }" %s>%s</textarea>', esc_attr( $name ), disabled( ! current_user_can( 'unfiltered_html' ), true, false ), esc_textarea( $settings['consent_css'] ) );
		/* translators: %s: the shortcode. */
		echo '<p class="pz-dim">' . sprintf( esc_html__( 'Let visitors change their choice: add %s to the footer or the privacy page.', 'perysee' ), '<code>[perysee_consent_link]</code>' ) . '</p></div></div>';
		echo '<div class="pz-sect"><div class="pz-title"><i></i>' . esc_html__( 'Preview', 'perysee' ) . '</div><div class="pz-preview"><div class="pz-fake"><i></i><i></i><i></i></div><div class="pz-banner"><b data-show="title" data-default="' . esc_attr( $defaults['title'] ) . '"></b><p data-show="text" data-default="' . esc_attr( $defaults['text'] ) . '"></p><div><span data-show="accept" data-default="' . esc_attr( $defaults['accept'] ) . '"></span><span data-show="refuse" data-default="' . esc_attr( $defaults['refuse'] ) . '"></span></div></div></div></div></div>';
	}
}
