<?php
/**
 * Status workflow rules.
 *
 * @package FennimoreRepairs
 */

use FennimoreRepairs\Status;

/**
 * Tests for Status.
 */
class StatusTest extends WP_UnitTestCase {

	/**
	 * Order matches the shop's workflow.
	 */
	public function test_order(): void {
		$this->assertSame( array( 'received', 'diagnosing', 'waiting_parts', 'ready', 'collected' ), Status::order() );
		$this->assertSame( array( 'Received', 'Diagnosing', 'Waiting for parts', 'Ready', 'Collected' ), array_values( Status::labels() ) );
	}

	/**
	 * Allowed and refused transitions.
	 *
	 * @dataProvider transitions
	 * @param string $from    From.
	 * @param string $to      To.
	 * @param bool   $allowed Expected.
	 */
	public function test_can_transition( string $from, string $to, bool $allowed ): void {
		$this->assertSame( $allowed, Status::can_transition( $from, $to ) );
	}

	/**
	 * Transition table.
	 */
	public static function transitions(): array {
		return array(
			'new ticket starts anywhere'   => array( '', 'received', true ),
			'new back-logged ticket'       => array( '', 'ready', true ),
			'one step forward'             => array( 'received', 'diagnosing', true ),
			'skip waiting for parts'       => array( 'diagnosing', 'ready', true ),
			'one step back to fix mistake' => array( 'ready', 'waiting_parts', true ),
			'two steps back refused'       => array( 'ready', 'received', false ),
			'same status refused'          => array( 'diagnosing', 'diagnosing', false ),
			'collected is final'           => array( 'collected', 'ready', false ),
			'unknown target refused'       => array( 'received', 'lost', false ),
			'unknown source refused'       => array( 'lost', 'ready', false ),
			'empty target refused'         => array( 'received', '', false ),
		);
	}

	/**
	 * Append records history, refuses bad moves, and never lets time run backwards.
	 */
	public function test_append(): void {
		$h = Status::append( array(), 'received', 1000, 'Dropped off' );
		$h = Status::append( $h, 'diagnosing', 2000 );
		$this->assertCount( 2, $h );
		$this->assertSame(
			array(
				'status' => 'received',
				'time'   => 1000,
				'note'   => 'Dropped off',
			),
			$h[0]
		);
		$this->assertNull( Status::append( $h, 'diagnosing', 3000 ), 'same status twice' );
		$h = Status::append( $h, 'ready', 1500 );
		$this->assertSame( 2000, $h[2]['time'], 'clamped to the previous entry' );
	}

	/**
	 * Every status has a customer message and a stage index.
	 */
	public function test_messages_and_index(): void {
		foreach ( Status::order() as $i => $status ) {
			$this->assertNotSame( '', Status::customer_message( $status ) );
			$this->assertSame( $i, Status::index( $status ) );
		}
		$this->assertSame( -1, Status::index( 'nope' ) );
		$this->assertSame( '', Status::customer_message( 'nope' ) );
	}
}
