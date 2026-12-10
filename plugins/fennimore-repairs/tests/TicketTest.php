<?php
/**
 * Ticket model: codes, phone digits, writes.
 *
 * @package FennimoreRepairs
 */

use FennimoreRepairs\Ticket;

/**
 * Tests for Ticket.
 */
class TicketTest extends WP_UnitTestCase {

	/**
	 * Run as an administrator.
	 */
	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	/**
	 * New tickets get a well-formed code.
	 */
	public function test_code_assigned_on_save(): void {
		$id = self::factory()->post->create( array( 'post_type' => Ticket::POST_TYPE ) );
		$this->assertMatchesRegularExpression( '/^FR-[0-9A-HJKMNP-TV-Z]{4}-[0-9A-HJKMNP-TV-Z]{4}$/', Ticket::code( $id ) );
		$this->assertSame( $id, Ticket::find_id_by_code( Ticket::code( $id ) ) );
	}

	/**
	 * Customers can type codes loosely.
	 *
	 * @dataProvider codes
	 * @param string $typed    Input.
	 * @param string $expected Canonical code or ''.
	 */
	public function test_normalize_code( string $typed, string $expected ): void {
		$this->assertSame( $expected, Ticket::normalize_code( $typed ) );
	}

	/**
	 * Code inputs.
	 */
	public static function codes(): array {
		return array(
			'canonical'           => array( 'FR-7K3Q-92MD', 'FR-7K3Q-92MD' ),
			'lower, no dashes'    => array( 'fr7k3q92md', 'FR-7K3Q-92MD' ),
			'spaces'              => array( ' FR 7K3Q 92MD ', 'FR-7K3Q-92MD' ),
			'no prefix'           => array( '7K3Q92MD', 'FR-7K3Q-92MD' ),
			'O and I misread'     => array( 'FR-OK3Q-I2MD', 'FR-0K3Q-12MD' ),
			'body that starts FR' => array( 'FRFR-1234', 'FR-FRFR-1234' ),
			'code starting FR'    => array( 'FR-FR12-3456', 'FR-FR12-3456' ),
			'too short'           => array( 'FR-7K3Q', '' ),
			'excluded letter U'   => array( 'FR-UUUU-UUUU', '' ),
			'injection attempt'   => array( "FR-7K3Q-92MD' OR 1=1", '' ),
			'empty'               => array( '', '' ),
		);
	}

	/**
	 * Phone digits are stored only as a keyed hash.
	 */
	public function test_last4_stored_hashed(): void {
		$id = self::factory()->post->create( array( 'post_type' => Ticket::POST_TYPE ) );
		$this->assertTrue( Ticket::apply( $id, array( 'last4' => '4821' ) ) );
		$all = wp_json_encode( get_post_meta( $id ) );
		$this->assertStringNotContainsString( '4821', $all );
		$key = get_post_meta( $id, Ticket::META_KEY, true );
		$this->assertSame( Ticket::phone_hash( '4821', $key ), get_post_meta( $id, Ticket::META_PHONE, true ) );
	}

	/**
	 * Bad input is refused with a plain message.
	 */
	public function test_apply_rejects_bad_input(): void {
		$id = self::factory()->post->create( array( 'post_type' => Ticket::POST_TYPE ) );
		$this->assertWPError( Ticket::apply( $id, array( 'last4' => '12a4' ) ) );
		$this->assertTrue( Ticket::apply( $id, array( 'status' => 'received' ) ) );
		$error = Ticket::apply( $id, array( 'status' => 'received' ) );
		$this->assertWPError( $error );
		$this->assertSame( 'frr_bad_transition', $error->get_error_code() );
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$this->assertWPError( Ticket::apply( $page, array( 'status' => 'received' ) ) );
	}

	/**
	 * Status changes are recorded in history; admins may back-date.
	 */
	public function test_apply_history(): void {
		$id = self::factory()->post->create( array( 'post_type' => Ticket::POST_TYPE ) );
		Ticket::apply(
			$id,
			array(
				'status' => 'received',
				'time'   => 1700000000,
			)
		);
		Ticket::apply(
			$id,
			array(
				'status' => 'diagnosing',
				'note'   => 'Screen and frame',
				'time'   => 1700003600,
			)
		);
		$this->assertSame( 'diagnosing', Ticket::status( $id ) );
		$history = Ticket::history( $id );
		$this->assertSame( array( 'received', 'diagnosing' ), wp_list_pluck( $history, 'status' ) );
		$this->assertSame( 1700000000, $history[0]['time'] );
		$this->assertSame( 'Screen and frame', $history[1]['note'] );
	}

	/**
	 * Editors cannot back-date.
	 */
	public function test_non_admin_cannot_backdate(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$id = self::factory()->post->create( array( 'post_type' => Ticket::POST_TYPE ) );
		Ticket::apply(
			$id,
			array(
				'status' => 'received',
				'time'   => 1000,
			)
		);
		$this->assertGreaterThan( 1000, Ticket::history( $id )[0]['time'] );
	}

	/**
	 * The frr_apply meta lets generic post APIs drive tickets, and never persists.
	 */
	public function test_apply_meta_is_consumed(): void {
		$id = wp_insert_post(
			array(
				'post_type'   => Ticket::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'Pixel 7: cracked screen',
				'meta_input'  => array(
					Ticket::APPLY_KEY => array(
						array(
							'status' => 'received',
							'last4'  => '1234',
							'time'   => 1700000000,
						),
						array(
							'status' => 'diagnosing',
							'time'   => 1700086400,
						),
					),
				),
			)
		);
		$this->assertSame( 'diagnosing', Ticket::status( $id ) );
		$this->assertCount( 2, Ticket::history( $id ) );
		$this->assertSame( '', get_post_meta( $id, Ticket::APPLY_KEY, true ) );
		$this->assertNotSame( '', Ticket::code( $id ) );
	}

	/**
	 * Tickets have no public URL.
	 */
	public function test_post_type_is_private(): void {
		$type = get_post_type_object( Ticket::POST_TYPE );
		$this->assertFalse( $type->public );
		$this->assertFalse( $type->publicly_queryable );
		$this->assertFalse( $type->show_in_rest );
	}
}
