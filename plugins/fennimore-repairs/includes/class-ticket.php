<?php
/**
 * The repair ticket post type and its data.
 *
 * @package FennimoreRepairs
 */

namespace FennimoreRepairs;

defined( 'ABSPATH' ) || exit;

/**
 * Ticket storage. The post title is the public-safe device description.
 *
 * Writes go through apply(). Callers that only have generic post APIs (e.g. an
 * remote API creating posts with meta_input) set the single meta key APPLY_KEY
 * to an array {status, note, time, last4, customer}; it is consumed immediately.
 */
final class Ticket {

	const POST_TYPE = 'frr_ticket';
	const APPLY_KEY = 'frr_apply';

	const META_CODE     = '_frr_code';
	const META_STATUS   = '_frr_status';
	const META_HISTORY  = '_frr_history';
	const META_KEY      = '_frr_key';
	const META_PHONE    = '_frr_phone_hash';
	const META_CUSTOMER = '_frr_customer';

	// Crockford base32: no I, L, O, U, so codes survive handwriting.
	const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'save_post_' . self::POST_TYPE, array( __CLASS__, 'ensure_code' ) );
		add_action( 'added_post_meta', array( __CLASS__, 'consume_apply_meta' ), 10, 4 );
		add_action( 'updated_post_meta', array( __CLASS__, 'consume_apply_meta' ), 10, 4 );
	}

	/**
	 * Register the post type. Not public: tickets have no front-end URL.
	 */
	public static function register(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'          => array(
					'name'          => __( 'Repair tickets', 'fennimore-repairs' ),
					'singular_name' => __( 'Repair ticket', 'fennimore-repairs' ),
					'add_new_item'  => __( 'Log a new repair', 'fennimore-repairs' ),
					'edit_item'     => __( 'Edit repair ticket', 'fennimore-repairs' ),
					'search_items'  => __( 'Search tickets', 'fennimore-repairs' ),
					'not_found'     => __( 'No tickets yet.', 'fennimore-repairs' ),
					'menu_name'     => __( 'Repairs', 'fennimore-repairs' ),
				),
				'public'          => false,
				'show_ui'         => true,
				'show_in_rest'    => false,
				'menu_position'   => 3,
				'menu_icon'       => 'dashicons-tickets-alt',
				'supports'        => array( 'title' ),
				'capability_type' => 'post',
				'map_meta_cap'    => true,
			)
		);
	}

	/**
	 * Give every ticket a unique code on first save.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function ensure_code( int $post_id ): void {
		if ( wp_is_post_revision( $post_id ) || get_post_meta( $post_id, self::META_CODE, true ) ) {
			return;
		}
		do {
			$code = self::generate_code();
		} while ( self::find_id_by_code( $code ) );
		update_post_meta( $post_id, self::META_CODE, $code );
	}

	/**
	 * A new random code, FR-XXXX-XXXX (40 bits).
	 */
	public static function generate_code(): string {
		$chars = '';
		for ( $i = 0; $i < 8; $i++ ) {
			$chars .= self::ALPHABET[ random_int( 0, 31 ) ];
		}
		return 'FR-' . substr( $chars, 0, 4 ) . '-' . substr( $chars, 4 );
	}

	/**
	 * Normalise what a customer typed into a canonical code, or '' if it cannot be one.
	 * Accepts lower case, spaces, missing dashes and the usual handwriting confusions.
	 *
	 * @param string $input Raw input.
	 */
	public static function normalize_code( string $input ): string {
		$s = strtoupper( preg_replace( '/[\s\-]+/', '', $input ) );
		$s = strtr(
			$s,
			array(
				'O' => '0',
				'I' => '1',
				'L' => '1',
			)
		);
		if ( 10 === strlen( $s ) && str_starts_with( $s, 'FR' ) ) {
			$s = substr( $s, 2 );
		}
		if ( ! preg_match( '/^[0-9A-HJKMNP-TV-Z]{8}$/', $s ) ) {
			return '';
		}
		return 'FR-' . substr( $s, 0, 4 ) . '-' . substr( $s, 4 );
	}

	/**
	 * Find a published ticket by canonical code.
	 *
	 * @param string $code Canonical code.
	 */
	public static function find_id_by_code( string $code ): int {
		$ids = get_posts(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => 'any',
				'meta_key'         => self::META_CODE, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- single indexed meta key lookup.
				'meta_value'       => $code, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'fields'           => 'ids',
				'posts_per_page'   => 1,
				'no_found_rows'    => true,
				'suppress_filters' => true,
			)
		);
		return $ids ? (int) $ids[0] : 0;
	}

	/**
	 * Apply a change to a ticket: status (with history), public note, phone digits, customer name.
	 *
	 * @param int   $post_id Ticket ID.
	 * @param array $change  Keys: status, note, time, last4, customer. All optional.
	 * @return true|\WP_Error
	 */
	public static function apply( int $post_id, array $change ) {
		if ( self::POST_TYPE !== get_post_type( $post_id ) ) {
			return new \WP_Error( 'frr_not_ticket', __( 'That is not a repair ticket.', 'fennimore-repairs' ) );
		}
		self::ensure_code( $post_id );

		if ( isset( $change['last4'] ) && '' !== $change['last4'] ) {
			$last4 = (string) $change['last4'];
			if ( ! preg_match( '/^\d{4}$/', $last4 ) ) {
				return new \WP_Error( 'frr_bad_last4', __( 'The phone digits must be exactly four numbers.', 'fennimore-repairs' ) );
			}
			$key = bin2hex( random_bytes( 16 ) );
			update_post_meta( $post_id, self::META_KEY, $key );
			update_post_meta( $post_id, self::META_PHONE, self::phone_hash( $last4, $key ) );
		}

		if ( isset( $change['customer'] ) ) {
			update_post_meta( $post_id, self::META_CUSTOMER, sanitize_text_field( $change['customer'] ) );
		}

		if ( ! empty( $change['status'] ) ) {
			$status = (string) $change['status'];
			$time   = time();
			// Only administrators may back-date an entry (used for imports and demo data).
			if ( isset( $change['time'] ) && current_user_can( 'manage_options' ) ) {
				$time = (int) $change['time'];
			}
			$note    = isset( $change['note'] ) ? sanitize_text_field( $change['note'] ) : '';
			$history = Status::append( self::history( $post_id ), $status, $time, $note );
			if ( null === $history ) {
				return new \WP_Error(
					'frr_bad_transition',
					/* translators: %s: requested status label. */
					sprintf( __( 'A ticket cannot move to "%s" from its current status.', 'fennimore-repairs' ), Status::labels()[ $status ] ?? $status )
				);
			}
			update_post_meta( $post_id, self::META_HISTORY, $history );
			update_post_meta( $post_id, self::META_STATUS, $status );
		}
		return true;
	}

	/**
	 * Consume the APPLY_KEY meta when something sets it through generic post APIs.
	 *
	 * @param int    $meta_id    Meta ID (unused).
	 * @param int    $post_id    Post ID.
	 * @param string $meta_key   Meta key.
	 * @param mixed  $meta_value Meta value.
	 */
	public static function consume_apply_meta( $meta_id, $post_id, $meta_key, $meta_value ): void {
		if ( self::APPLY_KEY !== $meta_key || self::POST_TYPE !== get_post_type( $post_id ) ) {
			return;
		}
		delete_post_meta( $post_id, self::APPLY_KEY );
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$changes = is_array( $meta_value ) && isset( $meta_value[0] ) && is_array( $meta_value[0] ) ? $meta_value : array( (array) $meta_value );
		foreach ( $changes as $change ) {
			self::apply( (int) $post_id, $change );
		}
	}

	/**
	 * HMAC of the phone digits with a per-ticket key. The digits are never stored.
	 *
	 * @param string $last4 Four digits.
	 * @param string $key   Per-ticket key.
	 */
	public static function phone_hash( string $last4, string $key ): string {
		return hash_hmac( 'sha256', $last4, $key );
	}

	/**
	 * Status history, oldest first.
	 *
	 * @param int $post_id Ticket ID.
	 * @return array<int,array{status:string,time:int,note:string}>
	 */
	public static function history( int $post_id ): array {
		$history = get_post_meta( $post_id, self::META_HISTORY, true );
		return is_array( $history ) ? $history : array();
	}

	/**
	 * Current status key, or '' if none yet.
	 *
	 * @param int $post_id Ticket ID.
	 */
	public static function status( int $post_id ): string {
		return (string) get_post_meta( $post_id, self::META_STATUS, true );
	}

	/**
	 * Ticket code.
	 *
	 * @param int $post_id Ticket ID.
	 */
	public static function code( int $post_id ): string {
		return (string) get_post_meta( $post_id, self::META_CODE, true );
	}
}
