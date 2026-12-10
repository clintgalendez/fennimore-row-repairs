<?php
/**
 * Public lookup endpoint.
 *
 * @package FennimoreRepairs
 */

use FennimoreRepairs\Lookup;
use FennimoreRepairs\Ticket;

/**
 * Tests for the REST lookup.
 */
class LookupTest extends WP_UnitTestCase {

	/**
	 * Ticket under test.
	 *
	 * @var int
	 */
	private $id;

	/**
	 * Its code.
	 *
	 * @var string
	 */
	private $code;

	/**
	 * Create a ticket as admin, then look it up as a visitor.
	 */
	public function set_up(): void {
		parent::set_up();
		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		do_action( 'rest_api_init' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->id = self::factory()->post->create(
			array(
				'post_type'  => Ticket::POST_TYPE,
				'post_title' => 'iPhone 13: battery',
			)
		);
		Ticket::apply(
			$this->id,
			array(
				'customer' => 'Ada Example',
				'last4'    => '4821',
				'status'   => 'received',
				'time'     => 1700000000,
			)
		);
		Ticket::apply(
			$this->id,
			array(
				'status' => 'waiting_parts',
				'note'   => 'Battery ordered',
				'time'   => 1700090000,
			)
		);
		$this->code = Ticket::code( $this->id );
		wp_set_current_user( 0 );
		$_SERVER['REMOTE_ADDR'] = '203.0.113.' . wp_rand( 1, 250 );
	}

	/**
	 * Send a lookup.
	 *
	 * @param string      $code  Code.
	 * @param string      $last4 Digits.
	 * @param string|null $token Form token; null means a valid one.
	 */
	private function lookup( string $code, string $last4, ?string $token = null ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', '/fennimore/v1/lookup' );
		$request->set_header( 'Content-Type', 'application/json' );
		$token = $token ?? Lookup::token();
		$request->set_body( wp_json_encode( compact( 'code', 'last4', 'token' ) ) );
		return rest_get_server()->dispatch( $request );
	}

	/**
	 * Correct code and digits return the public ticket.
	 */
	public function test_match_returns_public_fields_only(): void {
		$response = $this->lookup( strtolower( str_replace( '-', ' ', $this->code ) ), '4821' );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertSame( $this->code, $data['code'] );
		$this->assertSame( 'iPhone 13: battery', $data['device'] );
		$this->assertSame( 'waiting_parts', $data['status'] );
		$this->assertSame( 2, $data['stage'] );
		$this->assertCount( 2, $data['history'] );
		$this->assertSame( 'Battery ordered', $data['history'][1]['note'] );
		$this->assertSame(
			array( 'code', 'device', 'status', 'label', 'message', 'stage', 'stages', 'history' ),
			array_keys( $data )
		);
		$json = wp_json_encode( $data );
		$this->assertStringNotContainsString( 'Ada', $json );
		$this->assertStringNotContainsString( '4821', $json );
		$this->assertSame( 'no-store, private', $response->get_headers()['Cache-Control'] );
	}

	/**
	 * Every kind of failure produces the identical response.
	 */
	public function test_failures_are_indistinguishable(): void {
		$draft = self::factory()->post->create(
			array(
				'post_type'   => Ticket::POST_TYPE,
				'post_status' => 'draft',
			)
		);
		Ticket::apply( $draft, array( 'last4' => '1111' ) );

		$cases    = array(
			'wrong digits'   => array( $this->code, '0000', null ),
			'unknown code'   => array( 'FR-ZZZZ-ZZZZ', '4821', null ),
			'malformed code' => array( 'hello', '4821', null ),
			'bad digits'     => array( $this->code, '48', null ),
			'missing token'  => array( $this->code, '4821', '' ),
			'forged token'   => array( $this->code, '4821', 'abc123' ),
			'draft ticket'   => array( Ticket::code( $draft ), '1111', null ),
		);
		$expected = null;
		foreach ( $cases as $name => $case ) {
			$_SERVER['REMOTE_ADDR'] = '198.51.100.' . wp_rand( 1, 250 ); // Fresh client per case: test sameness, not the limiter.
			$response               = $this->lookup( ...$case );
			$snapshot               = array( $response->get_status(), $response->get_data(), $response->get_headers() );
			$expected               = $expected ?? $snapshot;
			$this->assertSame( $expected, $snapshot, $name );
		}
		$this->assertSame( 404, $expected[0] );
		$this->assertSame( Lookup::no_match_body(), $expected[1] );
	}

	/**
	 * Five tries per client per window, then 429, even for correct details.
	 */
	public function test_ip_rate_limit(): void {
		for ( $i = 0; $i < Lookup::IP_LIMIT; $i++ ) {
			$this->assertSame( 404, $this->lookup( $this->code, '0000' )->get_status() );
		}
		$this->assertSame( 429, $this->lookup( $this->code, '4821' )->get_status() );
	}

	/**
	 * Failures against one code are capped across all clients.
	 */
	public function test_code_rate_limit(): void {
		for ( $i = 0; $i < Lookup::CODE_LIMIT; $i++ ) {
			$_SERVER['REMOTE_ADDR'] = '192.0.2.' . ( $i + 1 );
			$this->lookup( $this->code, sprintf( '%04d', $i ) );
		}
		$_SERVER['REMOTE_ADDR'] = '192.0.2.200';
		$this->assertSame( 429, $this->lookup( $this->code, '4821' )->get_status() );
		$this->assertSame( 404, $this->lookup( 'FR-ZZZZ-ZZZY', '4821' )->get_status(), 'other codes unaffected' );
	}

	/**
	 * Limiter keys never contain raw IPs or codes.
	 */
	public function test_limiter_keys_are_hashed(): void {
		$_SERVER['REMOTE_ADDR'] = '203.0.113.77';
		$this->lookup( $this->code, '0000' );
		global $wpdb;
		$names = $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE '%frr_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertNotEmpty( $names );
		foreach ( $names as $name ) {
			$this->assertStringNotContainsString( '203.0.113.77', $name );
			$this->assertStringNotContainsString( str_replace( '-', '', $this->code ), str_replace( '-', '', strtoupper( $name ) ) );
		}
	}

	/**
	 * Only POST is routed.
	 */
	public function test_get_not_allowed(): void {
		$request = new WP_REST_Request( 'GET', '/fennimore/v1/lookup' );
		$request->set_query_params(
			array(
				'code'  => $this->code,
				'last4' => '4821',
			)
		);
		$this->assertSame( 404, rest_get_server()->dispatch( $request )->get_status() );
	}

	/**
	 * The previous tick's token is still accepted; anything else is not.
	 */
	public function test_token_window(): void {
		$this->assertTrue( Lookup::verify_token( Lookup::token() ) );
		$this->assertTrue( Lookup::verify_token( Lookup::token( 1 ) ) );
		$this->assertFalse( Lookup::verify_token( Lookup::token( 2 ) ) );
		$this->assertFalse( Lookup::verify_token( '' ) );
	}

	/**
	 * Behind the loopback proxy the appended X-Forwarded-For hop is the client;
	 * from anywhere else the header is ignored, so it cannot be used to dodge limits.
	 *
	 * @dataProvider client_ip_cases
	 * @param string      $remote   REMOTE_ADDR.
	 * @param string|null $xff      X-Forwarded-For, or null for none.
	 * @param string      $expected Expected client address.
	 */
	public function test_client_ip( string $remote, ?string $xff, string $expected ): void {
		$_SERVER['REMOTE_ADDR'] = $remote;
		unset( $_SERVER['HTTP_X_FORWARDED_FOR'] );
		if ( null !== $xff ) {
			$_SERVER['HTTP_X_FORWARDED_FOR'] = $xff;
		}
		$this->assertSame( $expected, Lookup::client_ip() );
		unset( $_SERVER['HTTP_X_FORWARDED_FOR'] );
	}

	/**
	 * Client IP cases.
	 */
	public static function client_ip_cases(): array {
		return array(
			'direct client, no header'          => array( '203.0.113.9', null, '203.0.113.9' ),
			'direct client spoofing header'     => array( '203.0.113.9', '198.51.100.1', '203.0.113.9' ),
			'proxy, single hop'                 => array( '127.0.0.100', '198.51.100.1', '198.51.100.1' ),
			'proxy, client-supplied hop before' => array( '127.0.0.100', '6.6.6.6, 198.51.100.1', '198.51.100.1' ),
			'proxy, garbage hop'                => array( '127.0.0.100', 'not-an-ip', '127.0.0.100' ),
			'proxy, no header'                  => array( '127.0.0.100', null, '127.0.0.100' ),
			'ipv6 loopback proxy'               => array( '::1', '2001:db8::5', '2001:db8::5' ),
		);
	}
}
