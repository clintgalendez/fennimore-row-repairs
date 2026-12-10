<?php
/**
 * Public repair lookup: POST /wp-json/fennimore/v1/lookup.
 *
 * @package FennimoreRepairs
 */

namespace FennimoreRepairs;

defined( 'ABSPATH' ) || exit;

/**
 * Resists guessing: nonce required, per-IP and per-code rate limits, and every
 * failure (bad format, bad nonce, unknown code, wrong digits) returns the same
 * response after the same work.
 */
final class Lookup {

	const NS    = 'fennimore/v1';
	const ROUTE = '/lookup';

	const IP_LIMIT    = 5;    // Attempts per client per window.
	const IP_WINDOW   = 600;
	const CODE_LIMIT  = 10;   // Failures per ticket code per window, across all clients.
	const CODE_WINDOW = 3600;

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register_route' ) );
	}

	/**
	 * Register the route. Params are read manually so that validation failures
	 * look exactly like any other "no match".
	 */
	public static function register_route(): void {
		register_rest_route(
			self::NS,
			self::ROUTE,
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'handle' ),
				'permission_callback' => '__return_true', // Public by design; authorisation is code + digits.
			)
		);
	}

	/**
	 * Handle a lookup.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function handle( \WP_REST_Request $request ): \WP_REST_Response {
		if ( self::over_limit( 'frr_ip_' . self::hash( self::client_ip() ), self::IP_LIMIT, self::IP_WINDOW, true ) ) {
			return self::too_many();
		}

		$code     = Ticket::normalize_code( (string) $request->get_param( 'code' ) );
		$code_key = 'frr_code_' . self::hash( $code );
		if ( '' !== $code && self::over_limit( $code_key, self::CODE_LIMIT, self::CODE_WINDOW, false ) ) {
			return self::too_many();
		}

		$id = self::match( $code, (string) $request->get_param( 'last4' ), (string) $request->get_param( 'token' ) );
		if ( ! $id ) {
			if ( '' !== $code ) {
				self::over_limit( $code_key, self::CODE_LIMIT, self::CODE_WINDOW, true );
			}
			return self::respond( 404, self::no_match_body() );
		}
		return self::respond( 200, self::payload( $id ) );
	}

	/**
	 * Return the ticket ID only if everything checks out; 0 otherwise.
	 * The HMAC comparison runs even for unknown codes so timing does not reveal them.
	 *
	 * @param string $code  Canonical code or ''.
	 * @param string $last4 Submitted digits.
	 * @param string $token Submitted form token.
	 */
	public static function match( string $code, string $last4, string $token ): int {
		$nonce_ok  = self::verify_token( $token );
		$format_ok = '' !== $code && 1 === preg_match( '/^\d{4}$/', $last4 );
		$id        = $format_ok ? Ticket::find_id_by_code( $code ) : 0;
		if ( $id && 'publish' !== get_post_status( $id ) ) {
			$id = 0;
		}
		$key    = $id ? (string) get_post_meta( $id, Ticket::META_KEY, true ) : wp_salt( 'nonce' );
		$stored = $id ? (string) get_post_meta( $id, Ticket::META_PHONE, true ) : str_repeat( '0', 64 );
		$hmac   = hash_equals( $stored, Ticket::phone_hash( $last4, $key ) );
		return ( $nonce_ok && $format_ok && $id && $hmac ) ? $id : 0;
	}

	/**
	 * Fixed-window counter in a transient. Returns true once the limit is exceeded.
	 * shortcut: transients are not atomic, so parallel bursts can slip a few extra tries; fine at shop scale, use an atomic store (Redis INCR) if abused.
	 *
	 * @param string $key       Transient key.
	 * @param int    $limit     Allowed count per window.
	 * @param int    $window    Window length in seconds.
	 * @param bool   $increment Count this call.
	 */
	public static function over_limit( string $key, int $limit, int $window, bool $increment ): bool {
		$now   = time();
		$entry = get_transient( $key );
		if ( ! is_array( $entry ) || $entry['until'] <= $now ) {
			$entry = array(
				'n'     => 0,
				'until' => $now + $window,
			);
		}
		if ( $increment ) {
			++$entry['n'];
			set_transient( $key, $entry, max( 1, $entry['until'] - $now ) );
		}
		return $increment ? $entry['n'] > $limit : $entry['n'] >= $limit;
	}

	/**
	 * Client address. Hashed before storage; never stored raw.
	 *
	 * On Wasmer Edge every request reaches PHP from the platform's loopback proxy
	 * (127.0.0.100), so REMOTE_ADDR alone would make one rate-limit bucket for all
	 * visitors. Only when the peer is loopback, which an outside client cannot
	 * be, take the rightmost X-Forwarded-For entry: the one the proxy appended.
	 */
	public static function client_ip(): string {
		$remote      = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$is_loopback = str_starts_with( $remote, '127.' ) || '::1' === $remote;
		if ( $is_loopback && ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
			$hops    = explode( ',', sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) );
			$nearest = trim( (string) end( $hops ) );
			if ( false !== filter_var( $nearest, FILTER_VALIDATE_IP ) ) {
				return $nearest;
			}
		}
		return $remote;
	}

	/**
	 * Form token for the lookup: an HMAC of the 12-hour tick. It is not tied to a
	 * user or cookie, so it behaves the same for visitors and logged-in staff, and
	 * it travels in the body, where core's cookie check (which answers a bad
	 * X-WP-Nonce with its own 403) never sees it.
	 *
	 * @param int $tick_offset 0 for the current tick, 1 for the previous one.
	 */
	public static function token( int $tick_offset = 0 ): string {
		$tick = (int) floor( time() / ( 12 * HOUR_IN_SECONDS ) ) - $tick_offset;
		return substr( hash_hmac( 'sha256', 'frr_lookup|' . $tick, wp_salt( 'nonce' ) ), 0, 20 );
	}

	/**
	 * Accept the current or previous tick's token (valid 12–24 hours).
	 *
	 * @param string $token Submitted token.
	 */
	public static function verify_token( string $token ): bool {
		$current  = hash_equals( self::token(), $token );
		$previous = hash_equals( self::token( 1 ), $token );
		return $current || $previous;
	}

	/**
	 * Keyed hash so stored keys cannot be reversed to IPs or codes.
	 *
	 * @param string $value Value.
	 */
	private static function hash( string $value ): string {
		return substr( hash_hmac( 'sha256', $value, wp_salt( 'nonce' ) ), 0, 40 );
	}

	/**
	 * The one body every failure returns.
	 */
	public static function no_match_body(): array {
		return array(
			'code'    => 'frr_no_match',
			'message' => __( 'No repair matches that ticket number and those four digits.', 'fennimore-repairs' ),
		);
	}

	/**
	 * Rate-limited response. Reveals nothing about any ticket.
	 */
	private static function too_many(): \WP_REST_Response {
		return self::respond(
			429,
			array(
				'code'    => 'frr_rate_limited',
				'message' => __( 'Too many tries in a short time. Wait ten minutes, or phone us and we will look it up.', 'fennimore-repairs' ),
			)
		);
	}

	/**
	 * Public view of a ticket. No customer name, no phone data, no internal IDs.
	 *
	 * @param int $id Ticket ID.
	 */
	public static function payload( int $id ): array {
		$labels  = Status::labels();
		$status  = Ticket::status( $id );
		$history = array();
		foreach ( Ticket::history( $id ) as $entry ) {
			$history[] = array(
				'status'  => $entry['status'],
				'label'   => $labels[ $entry['status'] ] ?? $entry['status'],
				'date'    => wp_date( 'c', $entry['time'] ),
				'display' => wp_date( 'D j M, H:i', $entry['time'] ),
				'note'    => $entry['note'],
			);
		}
		return array(
			'code'    => Ticket::code( $id ),
			'device'  => get_post_field( 'post_title', $id, 'raw' ),
			'status'  => $status,
			'label'   => $labels[ $status ] ?? '',
			'message' => Status::customer_message( $status ),
			'stage'   => Status::index( $status ),
			'stages'  => array_values( $labels ),
			'history' => $history,
		);
	}

	/**
	 * JSON response that must never be cached.
	 *
	 * @param int   $status HTTP status.
	 * @param array $body   Body.
	 */
	private static function respond( int $status, array $body ): \WP_REST_Response {
		$response = new \WP_REST_Response( $body, $status );
		$response->header( 'Cache-Control', 'no-store, private' );
		return $response;
	}
}
