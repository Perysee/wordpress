<?php
/**
 * A widget of the WordPress dashboard with the visits of the site today and over 7 days, read from the API of the
 * Perysee instance with a read-only token of the site. The token stays on the server: it is kept in its own option,
 * never loaded on every page and never sent back to the browser. Answers are kept 15 minutes.
 *
 * @package Perysee
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Perysee_Dashboard {

	const TOKEN_OPTION = 'perysee_api_token';

	const CACHE = 'perysee_dashboard';

	const METRICS = array( 'pageviews', 'sessions', 'custom_events' );

	public static function boot() {
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'register' ) );
	}

	public static function token() {
		return (string) get_option( self::TOKEN_OPTION, '' );
	}

	/** A token of the instance: 20 to 64 letters, digits, "_", "-" or "."; anything else is not kept. */
	public static function clean_token( $token ) {
		$token = trim( (string) $token );

		return preg_match( '/^[A-Za-z0-9_.-]{20,64}$/', $token ) ? $token : '';
	}

	/**
	 * The figures of one period and their change against the previous one. A change is given only when the instance
	 * allows a percentage for that measure (it refuses while data is rebuilding or incomplete) and something came
	 * before.
	 *
	 * @return array|null {pageviews|sessions|custom_events: {value: int|null, change: int|null}}, null for an answer
	 *                    that is not an overview.
	 */
	public static function figures( $answer ) {
		$data = is_array( $answer ) && isset( $answer['data'] ) && is_array( $answer['data'] ) ? $answer['data'] : null;
		if ( null === $data || ! isset( $data['totals'] ) || ! is_array( $data['totals'] ) ) {
			return null;
		}
		$comparison = isset( $data['comparison'] ) && is_array( $data['comparison'] ) ? $data['comparison'] : array();
		$previous = isset( $comparison['totals'] ) && is_array( $comparison['totals'] ) ? $comparison['totals'] : array();
		$reliability = isset( $comparison['reliability'] ) && is_array( $comparison['reliability'] ) ? $comparison['reliability'] : array();
		$figures = array();
		foreach ( self::METRICS as $metric ) {
			$value = isset( $data['totals'][ $metric ] ) && is_numeric( $data['totals'][ $metric ] ) ? (int) $data['totals'][ $metric ] : null;
			$before = isset( $previous[ $metric ] ) && is_numeric( $previous[ $metric ] ) ? (int) $previous[ $metric ] : null;
			$allowed = ! empty( $reliability[ $metric ]['percent_allowed'] );
			$change = null !== $value && null !== $before && $before > 0 && $allowed ? (int) round( ( $value - $before ) * 100 / $before ) : null;
			$figures[ $metric ] = array( 'value' => $value, 'change' => $change );
		}

		return $figures;
	}

	/** @return string ok, token (refused), rate (too many requests), unreachable or invalid. */
	public static function outcome( $code, $answer ) {
		if ( 401 === $code || 403 === $code ) {
			return 'token';
		}
		if ( 429 === $code ) {
			return 'rate';
		}
		if ( 200 !== $code ) {
			return 'unreachable';
		}

		return null === self::figures( $answer ) ? 'invalid' : 'ok';
	}

	public static function change_label( $change ) {
		if ( null === $change ) {
			return '';
		}

		return ( $change > 0 ? '+' : ( $change < 0 ? '−' : '' ) ) . abs( (int) $change ) . ' %';
	}

	/** Who sees the widget: people who manage the options of the site, unless a filter says otherwise. */
	public static function capability() {
		return (string) apply_filters( 'perysee_dashboard_capability', 'manage_options' );
	}

	public static function register() {
		if ( '' === self::token() || ! current_user_can( self::capability() ) ) {
			return;
		}
		wp_add_dashboard_widget( 'perysee_dashboard', __( 'Perysee: visits', 'perysee' ), array( __CLASS__, 'render' ) );
	}

	/** Forgets the kept answers: after a change of token, address or site. */
	public static function forget() {
		delete_transient( self::CACHE );
	}

	/** @return array {outcome: string, today?: array, week?: array} */
	public static function data() {
		$cached = get_transient( self::CACHE );
		if ( is_array( $cached ) && isset( $cached['outcome'] ) ) {
			return $cached;
		}
		$data = array( 'outcome' => 'ok' );
		foreach ( array( 'today' => 'today', 'week' => '7d' ) as $key => $period ) {
			$result = self::fetch( $period );
			if ( 'ok' !== $result['outcome'] ) {
				$data = array( 'outcome' => $result['outcome'] );
				break;
			}
			$data[ $key ] = $result['figures'];
		}
		// A failure is asked again sooner than a success.
		set_transient( self::CACHE, $data, 'ok' === $data['outcome'] ? 15 * MINUTE_IN_SECONDS : 5 * MINUTE_IN_SECONDS );

		return $data;
	}

	private static function fetch( $period ) {
		$instance = (string) Perysee_Settings::get( 'instance_url' );
		if ( '' === $instance ) {
			return array( 'outcome' => 'unreachable' );
		}
		$url = $instance . '/api/v1/overview?' . http_build_query( array( 'period' => $period, 'compare' => 'previous' ) );
		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => 8,
				'redirection' => 0,
				'headers'     => array( 'Accept' => 'application/json', 'Authorization' => 'Bearer ' . self::token() ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return array( 'outcome' => 'unreachable' );
		}
		$answer = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$outcome = self::outcome( (int) wp_remote_retrieve_response_code( $response ), $answer );

		return array( 'outcome' => $outcome, 'figures' => 'ok' === $outcome ? self::figures( $answer ) : null );
	}

	public static function render() {
		$data = self::data();
		$messages = array(
			'token'       => __( 'Perysee refused the API token. Create a token with the Overview scope for this site in Perysee (API access) and save it in Settings > Perysee.', 'perysee' ),
			'rate'        => __( 'Too many requests to Perysee for now. The figures come back in a few minutes.', 'perysee' ),
			'unreachable' => __( 'Perysee could not be reached. The figures come back once it answers.', 'perysee' ),
			'invalid'     => __( 'Perysee answered something unexpected. Check the address in Settings > Perysee.', 'perysee' ),
		);
		if ( 'ok' !== $data['outcome'] ) {
			printf( '<p>%s</p>', esc_html( $messages[ $data['outcome'] ] ?? $messages['invalid'] ) );

			return;
		}
		$labels = array(
			'pageviews'     => __( 'Pageviews', 'perysee' ),
			'sessions'      => __( 'Sessions', 'perysee' ),
			'custom_events' => __( 'Events', 'perysee' ),
		);
		?>
		<table class="widefat striped" style="border:0">
			<thead>
				<tr>
					<th scope="col"></th>
					<th scope="col" style="text-align:right"><?php esc_html_e( 'Today', 'perysee' ); ?></th>
					<th scope="col" style="text-align:right"><?php esc_html_e( 'Last 7 days', 'perysee' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $labels as $metric => $label ) : ?>
					<?php
					if ( null === $data['week'][ $metric ]['value'] ) {
						continue;
					}
					?>
					<tr>
						<th scope="row"><?php echo esc_html( $label ); ?></th>
						<?php foreach ( array( 'today', 'week' ) as $period ) : ?>
							<?php $figure = $data[ $period ][ $metric ]; ?>
							<td style="text-align:right">
								<strong><?php echo esc_html( number_format_i18n( (int) $figure['value'] ) ); ?></strong>
								<?php if ( null !== $figure['change'] ) : ?>
									<br><span class="description"><?php echo esc_html( self::change_label( $figure['change'] ) ); ?></span>
								<?php endif; ?>
							</td>
						<?php endforeach; ?>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<p class="description"><?php esc_html_e( 'Changes compare with the previous period of the same length. Updated every 15 minutes.', 'perysee' ); ?></p>
		<p><a href="<?php echo esc_url( (string) Perysee_Settings::get( 'instance_url' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open Perysee', 'perysee' ); ?></a></p>
		<?php
	}
}
