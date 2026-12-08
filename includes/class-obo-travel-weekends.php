<?php
/**
 * The weekend prices box, rendered on the server from one cached catalogue call.
 *
 * @package obo-travel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Calls find_cheapest_weekends at most once per destination, weeks and currency in
 * 12 hours (1 hour after a failure, 12 hours when the destination, weeks or currency
 * is not accepted), and renders a short list.
 */
final class OBO_Travel_Weekends {

	public const ENDPOINT         = OBO_Travel_Plugin::SITE . '/mcp';
	public const TOOL             = 'find_cheapest_weekends';
	public const TRANSIENT_PREFIX = 'obo_travel_wk_';
	public const MAX_BYTES        = 8388608;
	public const TIMEOUT          = 5;
	public const PENDING_TTL      = 60;
	public const USER_AGENT       = 'obo-travel-wordpress/0.1.0 (+https://github.com/obo-travel/obo-travel-wordpress)';
	public const MAX_ROWS         = 26;

	/**
	 * Tool error codes that cannot heal by waiting; they are kept 12 hours.
	 */
	public const LASTING_ERRORS = array( 'DESTINATION_NOT_FOUND', 'DESTINATION_AMBIGUOUS', 'INVALID_INPUT', 'UNSUPPORTED_CURRENCY' );

	/**
	 * Answers already looked up in this request, by cache key.
	 *
	 * @var array<string,array>
	 */
	private static array $request_cache = array();

	/**
	 * Renders the box. Nothing in feeds; no visible output without data.
	 *
	 * @param array $atts Attributes (destination, weeks, currency).
	 */
	public static function render( array $atts ): string {
		// is_feed() needs the main query; before the "wp" action there is none, so skip the check.
		if ( did_action( 'wp' ) && is_feed() ) {
			return '';
		}
		$destination = OBO_Travel_Plugin::destination( $atts['destination'] ?? '' );
		$weeks       = OBO_Travel_Plugin::int_in( $atts['weeks'] ?? '', 1, 26, 8 );
		$currency    = OBO_Travel_Plugin::currency( $atts['currency'] ?? '' );

		if ( '' === $destination ) {
			return self::no_data( 'no_destination' );
		}
		$state = self::lookup( $destination, $weeks, $currency );
		if ( empty( $state['ok'] ) ) {
			return self::no_data( is_string( $state['reason'] ?? null ) ? $state['reason'] : 'bad_answer' );
		}
		$rows = is_array( $state['rows'] ?? null ) ? $state['rows'] : array();
		if ( ! $rows ) {
			return self::no_data( 'empty' );
		}

		wp_enqueue_style( OBO_Travel_Plugin::STYLE );

		$place = ( is_string( $state['destination'] ?? null ) && '' !== $state['destination'] ) ? $state['destination'] : $destination;
		/* translators: %s: destination name. */
		$title = sprintf( __( 'Weekend prices in %s', 'obo-travel' ), $place );

		$html  = '<div class="obo-travel obo-travel--weekends">';
		$html .= '<p class="obo-travel__title">' . esc_html( $title ) . '</p><ul class="obo-travel__weekends">';
		foreach ( $rows as $row ) {
			/* translators: 1: check-in date, 2: check-out date. */
			$dates = sprintf( __( '%1$s to %2$s', 'obo-travel' ), $row['check_in'], $row['check_out'] );
			$label = '' !== $row['label'] ? $row['label'] : $dates;
			$html .= '<li>';
			if ( '' !== $row['url'] ) {
				$html .= '<a href="' . esc_url( $row['url'], array( 'https' ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $label ) . '</a>';
			} else {
				$html .= '<span>' . esc_html( $label ) . '</span>';
			}
			$html .= ' <span class="obo-travel__dates">' . esc_html( $dates ) . '</span>';
			if ( '' !== $row['price'] ) {
				$html .= ' <span class="obo-travel__price">' . esc_html( $row['price'] ) . '</span>';
			}
			$html .= '</li>';
		}
		$html .= '</ul><p class="obo-travel__small">' . esc_html__( 'Indicative, from tracked prices; the live price shows on the site.', 'obo-travel' ) . '</p></div>';
		return $html;
	}

	/**
	 * The transient name for one destination, weeks and currency.
	 *
	 * @param string $destination Validated destination.
	 * @param int    $weeks       1 to 26.
	 * @param string $currency    '' or three capitals.
	 */
	public static function cache_key( string $destination, int $weeks, string $currency ): string {
		$place = function_exists( 'mb_strtolower' ) ? mb_strtolower( $destination, 'UTF-8' ) : strtolower( $destination );
		return self::TRANSIENT_PREFIX . md5( $place . '|' . $weeks . '|' . $currency );
	}

	/**
	 * Forgets the answers held for the current request (the transients stay).
	 */
	public static function forget_request_cache(): void {
		self::$request_cache = array();
	}

	/**
	 * The cached answer, or one call when nothing is cached. Never calls during an admin
	 * request (classic admin screens). The block preview in the editor comes through the
	 * REST block renderer, which is not an admin request: it calls once per new key.
	 * A short "pending" marker is stored before the call so parallel page views do not
	 * call too, and a failure never replaces a good answer stored in the meantime.
	 *
	 * @param string $destination Validated destination.
	 * @param int    $weeks       1 to 26.
	 * @param string $currency    '' or three capitals.
	 * @return array{ok:bool,reason?:string,destination?:string,rows?:array}
	 */
	private static function lookup( string $destination, int $weeks, string $currency ): array {
		$key = self::cache_key( $destination, $weeks, $currency );
		if ( isset( self::$request_cache[ $key ] ) ) {
			return self::$request_cache[ $key ];
		}
		$cached = get_transient( $key );
		if ( is_array( $cached ) && isset( $cached['ok'] ) ) {
			self::$request_cache[ $key ] = $cached;
			return $cached;
		}
		if ( is_admin() ) {
			return array(
				'ok'     => false,
				'reason' => 'admin',
			);
		}
		set_transient( $key, self::fail( 'pending' ), self::PENDING_TTL );
		$state = self::fetch( $destination, $weeks, $currency );
		if ( $state['ok'] ) {
			set_transient( $key, $state, 12 * HOUR_IN_SECONDS );
		} else {
			$now = get_transient( $key );
			if ( is_array( $now ) && ! empty( $now['ok'] ) ) {
				$state = $now;
			} else {
				set_transient( $key, $state, self::failure_ttl( $state['reason'] ) );
			}
		}
		self::$request_cache[ $key ] = $state;
		return $state;
	}

	/**
	 * How long a failure is kept: 12 hours for errors waiting cannot heal, else 1 hour.
	 *
	 * @param string $reason Short reason.
	 */
	public static function failure_ttl( string $reason ): int {
		return self::is_lasting( $reason ) ? 12 * HOUR_IN_SECONDS : HOUR_IN_SECONDS;
	}

	/**
	 * Whether a reason is a tool error that waiting cannot heal.
	 *
	 * @param string $reason Short reason.
	 */
	private static function is_lasting( string $reason ): bool {
		return str_starts_with( $reason, 'tool_error:' ) && in_array( substr( $reason, 11 ), self::LASTING_ERRORS, true );
	}

	/**
	 * One POST to the MCP endpoint. No retry. Any problem is a "no data" answer.
	 *
	 * @param string $destination Validated destination.
	 * @param int    $weeks       1 to 26.
	 * @param string $currency    '' or three capitals.
	 */
	private static function fetch( string $destination, int $weeks, string $currency ): array {
		$response = wp_remote_post( self::ENDPOINT, self::request_args( $destination, $weeks, $currency ) );
		if ( is_wp_error( $response ) ) {
			return self::fail( 'request_failed' );
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		if ( $status >= 300 && $status < 400 ) {
			return self::fail( 'redirect' );
		}
		if ( 429 === $status ) {
			return self::fail( 'rate_limited' );
		}
		if ( 503 === $status ) {
			return self::fail( 'unavailable' );
		}
		if ( 200 !== $status ) {
			return self::fail( 'http_' . $status );
		}
		$body = wp_remote_retrieve_body( $response );
		if ( ! is_string( $body ) || '' === $body || strlen( $body ) > self::MAX_BYTES ) {
			return self::fail( 'bad_answer' );
		}
		$json = json_decode( $body, true );
		if ( ! is_array( $json ) || isset( $json['error'] ) || ! is_array( $json['result'] ?? null ) ) {
			return self::fail( 'bad_answer' );
		}
		$result     = $json['result'];
		$structured = is_array( $result['structuredContent'] ?? null ) ? $result['structuredContent'] : array();
		if ( ! empty( $result['isError'] ) ) {
			$code = $structured['error']['code'] ?? '';
			return self::fail( ( is_string( $code ) && 1 === preg_match( '/^[A-Z_]{2,40}$/', $code ) ) ? 'tool_error:' . $code : 'tool_error' );
		}
		if ( ! is_array( $structured['weekends'] ?? null ) ) {
			return self::fail( 'bad_answer' );
		}
		$rows = array();
		foreach ( $structured['weekends'] as $weekend ) {
			$row = is_array( $weekend ) ? self::row( $weekend ) : null;
			if ( null !== $row ) {
				$rows[] = $row;
			}
			if ( count( $rows ) >= self::MAX_ROWS ) {
				break;
			}
		}
		$place = $structured['destination'] ?? '';
		return array(
			'ok'          => true,
			'destination' => is_string( $place ) ? OBO_Travel_Plugin::destination( $place ) : '',
			'rows'        => $rows,
		);
	}

	/**
	 * The arguments for wp_remote_post: exact JSON-RPC body, no redirects, 5 s, 8 MB cap.
	 *
	 * @param string $destination Validated destination.
	 * @param int    $weeks       1 to 26.
	 * @param string $currency    '' or three capitals.
	 */
	public static function request_args( string $destination, int $weeks, string $currency ): array {
		$arguments = array(
			'destination' => $destination,
			'weeks'       => $weeks,
		);
		if ( '' !== $currency ) {
			$arguments['currency'] = $currency;
		}
		$message = array(
			'jsonrpc' => '2.0',
			'id'      => 1,
			'method'  => 'tools/call',
			'params'  => array(
				'name'      => self::TOOL,
				'arguments' => $arguments,
			),
		);
		return array(
			'timeout'             => self::TIMEOUT,
			'redirection'         => 0,
			'limit_response_size' => self::MAX_BYTES,
			'user-agent'          => self::USER_AGENT,
			'headers'             => array(
				'Content-Type' => 'application/json',
				'Accept'       => 'application/json',
				'User-Agent'   => self::USER_AGENT,
			),
			'body'                => (string) wp_json_encode( $message ),
		);
	}

	/**
	 * One weekend reduced to the fields shown, or null when its dates are unusable.
	 *
	 * @param array $weekend One item of structuredContent.weekends.
	 */
	private static function row( array $weekend ): ?array {
		$check_in  = $weekend['check_in'] ?? '';
		$check_out = $weekend['check_out'] ?? '';
		$date      = '/^\d{4}-\d{2}-\d{2}$/';
		if ( ! is_string( $check_in ) || ! is_string( $check_out ) || 1 !== preg_match( $date, $check_in ) || 1 !== preg_match( $date, $check_out ) ) {
			return null;
		}
		$label = OBO_Travel_Plugin::text( $weekend['label'] ?? '' );
		if ( 1 !== preg_match( '/^.{1,80}$/su', $label ) ) {
			$label = '';
		}
		return array(
			'check_in'  => $check_in,
			'check_out' => $check_out,
			'label'     => $label,
			'price'     => self::price_text( $weekend ),
			'url'       => self::safe_url( $weekend['search_url'] ?? null ),
		);
	}

	/**
	 * The total as the server formats it, else amount plus currency, else ''.
	 *
	 * @param array $weekend One weekend.
	 */
	private static function price_text( array $weekend ): string {
		$total = $weekend['price']['total'] ?? null;
		if ( is_array( $total ) ) {
			$formatted = OBO_Travel_Plugin::text( $total['formatted'] ?? '' );
			if ( 1 === preg_match( '/^.{1,40}$/su', $formatted ) ) {
				return $formatted;
			}
			$text = self::money( $total['amount'] ?? null, $total['currency'] ?? null );
			if ( '' !== $text ) {
				return $text;
			}
		}
		return self::money( $weekend['total_price'] ?? null, $weekend['currency'] ?? null );
	}

	/**
	 * "180 USD" or "180.50 USD", or '' when either part is unusable.
	 *
	 * @param mixed $amount   Number.
	 * @param mixed $currency Three letter code.
	 */
	private static function money( $amount, $currency ): string {
		if ( ! is_int( $amount ) && ! is_float( $amount ) ) {
			return '';
		}
		if ( ! is_finite( (float) $amount ) || $amount < 0 || ! is_string( $currency ) || 1 !== preg_match( '/^[A-Z]{3}$/', $currency ) ) {
			return '';
		}
		$decimals = ( floor( (float) $amount ) === (float) $amount ) ? 0 : 2;
		return number_format_i18n( (float) $amount, $decimals ) . ' ' . $currency;
	}

	/**
	 * The link exactly as received when it is https on onebookingonline.com, else ''.
	 *
	 * @param mixed $url Raw search_url.
	 */
	public static function safe_url( $url ): string {
		if ( ! is_string( $url ) || '' === $url || strlen( $url ) > 2048 || 1 === preg_match( '/[\s\x00-\x1f\x7f\\\\]/', $url ) ) {
			return '';
		}
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || strtolower( $parts['scheme'] ?? '' ) !== 'https' || strtolower( $parts['host'] ?? '' ) !== 'onebookingonline.com' ) {
			return '';
		}
		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) || ( isset( $parts['port'] ) && 443 !== (int) $parts['port'] ) ) {
			return '';
		}
		return $url;
	}

	/**
	 * A failure marker (also the short "pending" marker).
	 *
	 * @param string $reason Short reason.
	 */
	private static function fail( string $reason ): array {
		return array(
			'ok'     => false,
			'reason' => $reason,
		);
	}

	/**
	 * No visible output for visitors; a one line note for people who can edit posts.
	 *
	 * @param string $reason Short reason.
	 */
	private static function no_data( string $reason ): string {
		$html = '<!-- obo-travel: no weekend data -->';
		if ( ! current_user_can( 'edit_posts' ) ) {
			return $html;
		}
		switch ( $reason ) {
			case 'no_destination':
				$why = __( 'set a destination of 2 to 80 characters', 'obo-travel' );
				break;
			case 'admin':
				$why = __( 'classic admin screens never fetch; the block preview in the editor fetches once per new destination, weeks or currency, and the page itself shows the box', 'obo-travel' );
				break;
			case 'pending':
				$why = __( 'a fetch is under way; reload in a minute', 'obo-travel' );
				break;
			case 'empty':
				$why = __( 'no tracked weekend prices for this destination', 'obo-travel' );
				break;
			default:
				if ( self::is_lasting( $reason ) ) {
					/* translators: %s: short technical reason such as tool_error:DESTINATION_NOT_FOUND. */
					$why = sprintf( __( 'the server did not accept the destination, weeks or currency (%s); correct it, otherwise the next try is in at most 12 hours', 'obo-travel' ), $reason );
					break;
				}
				/* translators: %s: short technical reason such as rate_limited. */
				$why = sprintf( __( 'the server gave no data (%s); the next try is in at most one hour', 'obo-travel' ), $reason );
		}
		/* translators: %s: reason. */
		$note = sprintf( __( 'OBO Travel weekend prices: nothing shown, %s. Only people who can edit posts see this note.', 'obo-travel' ), $why );
		return $html . '<p class="obo-travel-note">' . esc_html( $note ) . '</p>';
	}
}
