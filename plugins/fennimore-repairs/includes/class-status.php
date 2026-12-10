<?php
/**
 * Repair statuses and the rules for moving between them.
 *
 * @package FennimoreRepairs
 */

namespace FennimoreRepairs;

defined( 'ABSPATH' ) || exit;

/**
 * Pure status logic: no database access, so it is unit-testable on its own.
 */
final class Status {

	const RECEIVED   = 'received';
	const DIAGNOSING = 'diagnosing';
	const WAITING    = 'waiting_parts';
	const READY      = 'ready';
	const COLLECTED  = 'collected';

	/**
	 * Statuses in workflow order.
	 *
	 * @return string[]
	 */
	public static function order(): array {
		return array( self::RECEIVED, self::DIAGNOSING, self::WAITING, self::READY, self::COLLECTED );
	}

	/**
	 * Human labels, keyed by status.
	 *
	 * @return array<string,string>
	 */
	public static function labels(): array {
		return array(
			self::RECEIVED   => __( 'Received', 'fennimore-repairs' ),
			self::DIAGNOSING => __( 'Diagnosing', 'fennimore-repairs' ),
			self::WAITING    => __( 'Waiting for parts', 'fennimore-repairs' ),
			self::READY      => __( 'Ready', 'fennimore-repairs' ),
			self::COLLECTED  => __( 'Collected', 'fennimore-repairs' ),
		);
	}

	/**
	 * What the customer is told at each status.
	 *
	 * @param string $status Status key.
	 */
	public static function customer_message( string $status ): string {
		$messages = array(
			self::RECEIVED   => __( 'We have your device and it is in the queue. Someone will look at it within one working day.', 'fennimore-repairs' ),
			self::DIAGNOSING => __( 'It is on the bench. If the repair will cost more than we quoted, we will phone you before doing anything.', 'fennimore-repairs' ),
			self::WAITING    => __( 'We are waiting on a part. If the supplier lets us down, we will call you with options rather than keep you guessing.', 'fennimore-repairs' ),
			self::READY      => __( 'Ready to collect. Bring this ticket number. Pay at the counter by card or cash.', 'fennimore-repairs' ),
			self::COLLECTED  => __( 'Collected. Repairs carry a 90-day warranty from the collection date.', 'fennimore-repairs' ),
		);
		return $messages[ $status ] ?? '';
	}

	/**
	 * Whether the given string is a known status.
	 *
	 * @param string $status Candidate status.
	 */
	public static function is_valid( string $status ): bool {
		return in_array( $status, self::order(), true );
	}

	/**
	 * Position in the workflow, or -1 for unknown.
	 *
	 * @param string $status Status key.
	 */
	public static function index( string $status ): int {
		$i = array_search( $status, self::order(), true );
		return false === $i ? -1 : $i;
	}

	/**
	 * Staff may move forward any number of steps (skipping "waiting for parts" is
	 * normal) or back one step to correct a mistake. Collected is final.
	 * A new ticket ('' as $from) may start at any status, for back-logged repairs.
	 *
	 * @param string $from Current status, or '' for a new ticket.
	 * @param string $to   Requested status.
	 */
	public static function can_transition( string $from, string $to ): bool {
		if ( ! self::is_valid( $to ) ) {
			return false;
		}
		if ( '' === $from ) {
			return true;
		}
		if ( ! self::is_valid( $from ) || $from === $to || self::COLLECTED === $from ) {
			return false;
		}
		$delta = self::index( $to ) - self::index( $from );
		return $delta > 0 || -1 === $delta;
	}

	/**
	 * Append a transition to a history list.
	 *
	 * @param array  $history Existing history entries.
	 * @param string $to      New status.
	 * @param int    $time    Unix time of the change.
	 * @param string $note    Optional public note.
	 * @return array|null New history, or null if the transition is not allowed.
	 */
	public static function append( array $history, string $to, int $time, string $note = '' ): ?array {
		$last = end( $history );
		$from = $last ? $last['status'] : '';
		if ( ! self::can_transition( $from, $to ) ) {
			return null;
		}
		if ( $last && $time < $last['time'] ) {
			$time = $last['time']; // History must never run backwards.
		}
		$history[] = array(
			'status' => $to,
			'time'   => $time,
			'note'   => $note,
		);
		return $history;
	}
}
