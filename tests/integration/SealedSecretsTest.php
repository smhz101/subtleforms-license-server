<?php
/**
 * Integration settings storage: the Paddle and GitHub secrets are sealed in
 * their options with SFLS_SECRETS_KEY.
 *
 * @package SFLS
 */

/**
 * SFLS_Secrets and the Paddle and GitHub settings that use it.
 */
class SFLS_Sealed_Secrets_Test extends SFLS_Test_Case {

	/**
	 * Values in the clear, built from parts so no literal looks like a key.
	 *
	 * @var array<string,array<string,string>>
	 */
	private array $plain = array();

	/**
	 * Start every test without a key and with known options.
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->plain = array(
			'sfls_paddle' => array(
				'api_key'        => 'pdl_sdbx_' . 'apikey_' . bin2hex( random_bytes( 8 ) ),
				'webhook_secret' => 'pdl_ntfset_' . bin2hex( random_bytes( 8 ) ),
				'client_token'   => 'test_' . bin2hex( random_bytes( 8 ) ),
			),
			'sfls_github' => array(
				'token'  => 'github_pat_' . bin2hex( random_bytes( 8 ) ),
				'secret' => bin2hex( random_bytes( 12 ) ),
			),
		);
		$this->set_option( SFLS_Secrets::STATE_OPTION, null );
		$this->set_option(
			'sfls_paddle',
			array(
				'env'   => 'sandbox',
				'plans' => array( 'pro' => array( 'price_id' => 'pri_' . 'x1' ) ),
			) + $this->plain['sfls_paddle']
		);
		$this->set_option(
			'sfls_github',
			array(
				'repo'          => 'owner/repo',
				'asset_pattern' => 'subtleforms-pro-*.zip',
				'auto_publish'  => 0,
			) + $this->plain['sfls_github']
		);
		SFLS_Secrets::use_key_for_tests( null );
	}

	/**
	 * Back to the real constant.
	 */
	protected function tearDown(): void {
		SFLS_Secrets::use_key_for_tests( null, true );
		parent::tearDown();
	}

	/**
	 * A fresh key, base64 encoded.
	 */
	private static function new_key(): string {
		return base64_encode( random_bytes( SFLS_Secrets::KEY_BYTES ) );
	}

	/**
	 * Raw stored secret.
	 *
	 * @param string $option Option.
	 * @param string $field  Field.
	 */
	private static function raw( string $option, string $field ): string {
		return (string) ( get_option( $option )[ $field ] ?? '' );
	}

	/**
	 * Every raw secret, option.field => value.
	 */
	private static function all_raw(): array {
		$out = array();
		foreach ( SFLS_Secrets::FIELDS as $option => $fields ) {
			foreach ( $fields as $field ) {
				$out[ $option . '.' . $field ] = self::raw( $option, $field );
			}
		}
		return $out;
	}

	/**
	 * Seal and unseal give the value back; the sealed form does not hold it.
	 */
	public function test_seal_and_unseal_round_trip(): void {
		SFLS_Secrets::use_key_for_tests( self::new_key() );
		$value  = $this->plain['sfls_paddle']['api_key'];
		$sealed = SFLS_Secrets::seal( $value, 'sfls_paddle.api_key' );
		$this->assertTrue( SFLS_Secrets::is_sealed( $sealed ) );
		$this->assertStringNotContainsString( $value, $sealed );
		$this->assertNotSame( $sealed, SFLS_Secrets::seal( $value, 'sfls_paddle.api_key' ), 'A new nonce every time.' );
		$this->assertSame( $value, SFLS_Secrets::unseal( $sealed, 'sfls_paddle.api_key' ) );
		$this->assertSame( 'plain', SFLS_Secrets::unseal( 'plain', 'sfls_paddle.api_key' ), 'A value in the clear comes back as it is.' );
	}

	/**
	 * A sealed value opens only in the field it was sealed for.
	 */
	public function test_sealed_value_opens_only_in_its_field(): void {
		SFLS_Secrets::use_key_for_tests( self::new_key() );
		$sealed = SFLS_Secrets::seal( 'value', 'sfls_paddle.api_key' );
		$this->expectException( SFLS_Secret_Exception::class );
		$this->expectExceptionMessage( 'wrong_field' );
		SFLS_Secrets::unseal( $sealed, 'sfls_github.token' );
	}

	/**
	 * The key must be 32 bytes, base64.
	 */
	public function test_key_status(): void {
		$this->assertSame( 'missing', SFLS_Secrets::key_status() );
		SFLS_Secrets::use_key_for_tests( base64_encode( random_bytes( 16 ) ) );
		$this->assertSame( 'invalid', SFLS_Secrets::key_status() );
		SFLS_Secrets::use_key_for_tests( 'not base64 at all' );
		$this->assertSame( 'invalid', SFLS_Secrets::key_status() );
		SFLS_Secrets::use_key_for_tests( self::new_key() );
		$this->assertSame( 'ok', SFLS_Secrets::key_status() );
	}

	/**
	 * Upgrade on values in the clear: all five are sealed in place, the
	 * settings still read the same values, other settings are untouched.
	 */
	public function test_upgrade_seals_plaintext_in_place(): void {
		SFLS_Secrets::use_key_for_tests( self::new_key() );
		$this->assertSame( 5, SFLS_Secrets::upgrade_1171() );

		foreach ( self::all_raw() as $context => $raw ) {
			$this->assertTrue( SFLS_Secrets::is_sealed( $raw ), $context . ' is sealed.' );
		}
		$paddle = SFLS_Paddle::config();
		$github = SFLS_GitHub::config();
		foreach ( $this->plain['sfls_paddle'] as $field => $value ) {
			$this->assertSame( $value, $paddle[ $field ] );
		}
		foreach ( $this->plain['sfls_github'] as $field => $value ) {
			$this->assertSame( $value, $github[ $field ] );
		}
		$this->assertSame( 'pri_x1', $paddle['plans']['pro']['price_id'] );
		$this->assertSame( 'owner/repo', $github['repo'] );
		$this->assertNotContains( 'clear', SFLS_Secrets::status() );
		$this->assertSame( 'success', SFLS_Secrets::summary()[0] );
	}

	/**
	 * Upgrade on values that are already sealed: nothing changes.
	 */
	public function test_upgrade_twice_changes_nothing(): void {
		SFLS_Secrets::use_key_for_tests( self::new_key() );
		SFLS_Secrets::upgrade_1171();
		$first = self::all_raw();

		$this->assertSame( 0, SFLS_Secrets::upgrade_1171() );
		$this->assertSame( 0, SFLS_Secrets::maybe_seal() );
		$this->assertSame( $first, self::all_raw() );
	}

	/**
	 * Upgrade on empty values and missing options: nothing is written.
	 */
	public function test_upgrade_on_empty_values(): void {
		$this->set_option( 'sfls_paddle', array( 'env' => 'sandbox', 'api_key' => '', 'webhook_secret' => '', 'client_token' => '' ) );
		$this->set_option( 'sfls_github', null );
		SFLS_Secrets::use_key_for_tests( self::new_key() );

		$this->assertSame( 0, SFLS_Secrets::upgrade_1171() );
		$this->assertSame( '', self::raw( 'sfls_paddle', 'api_key' ) );
		$this->assertFalse( get_option( 'sfls_github' ), 'A missing option is not created.' );
		$this->assertSame( array( 'empty' ), array_values( array_unique( SFLS_Secrets::status() ) ) );
	}

	/**
	 * A different key: the stored value is kept, the field is locked, nothing
	 * is sent to Paddle, and saving other settings keeps the sealed value.
	 */
	public function test_wrong_key_keeps_the_stored_value(): void {
		$right = self::new_key();
		SFLS_Secrets::use_key_for_tests( $right );
		SFLS_Secrets::upgrade_1171();
		$sealed = self::all_raw();

		SFLS_Secrets::use_key_for_tests( self::new_key() );
		$this->assertSame( '', SFLS_Paddle::config()['api_key'] );
		$this->assertTrue( SFLS_Paddle::secret_locked( 'api_key' ) );
		$this->assertTrue( SFLS_GitHub::secret_locked( 'token' ) );
		$this->assertSame( 'locked', SFLS_Secrets::status()['sfls_paddle.api_key'] );
		$this->assertSame( 'error', SFLS_Secrets::summary()[0] );

		$calls = 0;
		$this->filter(
			'pre_http_request',
			static function () use ( &$calls ) {
				++$calls;
				return array( 'response' => array( 'code' => 200 ), 'body' => '{"data":[]}' );
			}
		);
		$result = SFLS_Paddle::request( 'GET', '/prices' );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'paddle_secret_locked', $result->get_error_code() );
		$this->assertInstanceOf( WP_Error::class, SFLS_GitHub::api_get( '/repos/owner/repo' ) );
		$this->assertSame( 0, $calls, 'Neither Paddle nor GitHub is called.' );

		$this->assertSame( 0, SFLS_Secrets::maybe_seal( true ) );
		SFLS_Paddle::save_config( array( 'env' => 'live' ) );
		SFLS_GitHub::save_config( array( 'auto_publish' => 1 ) );
		$this->assertSame( $sealed, self::all_raw(), 'The sealed values are kept exactly.' );

		SFLS_Secrets::use_key_for_tests( $right );
		$this->assertSame( $this->plain['sfls_paddle']['api_key'], SFLS_Paddle::config()['api_key'], 'The right key still opens them.' );
		$this->assertSame( 'live', SFLS_Paddle::config()['env'] );
	}

	/**
	 * The key removed after sealing: locked, kept, and the webhooks answer
	 * 503 so Paddle and GitHub retry later.
	 */
	public function test_missing_key_after_sealing_locks_and_webhooks_wait(): void {
		SFLS_Secrets::use_key_for_tests( self::new_key() );
		SFLS_Secrets::upgrade_1171();
		$sealed = self::all_raw();

		SFLS_Secrets::use_key_for_tests( null );
		$this->assertTrue( SFLS_Paddle::secret_locked( 'webhook_secret' ) );
		$paddle = $this->rest( 'POST', '/sfls/v1/paddle/webhook' );
		$this->assertSame( 503, $paddle->get_status() );
		$this->assertSame( 'secret_locked', $paddle->get_data()['error'] );
		$github = $this->rest( 'POST', '/sfls/v1/github/webhook' );
		$this->assertSame( 503, $github->get_status() );
		$this->assertSame( $sealed, self::all_raw() );
	}

	/**
	 * The upgrade runs before the constant exists; the key is added later:
	 * the next sweep seals everything without another upgrade.
	 */
	public function test_key_added_after_the_upgrade_ran(): void {
		$this->assertSame( 0, SFLS_Secrets::upgrade_1171() );
		$this->assertSame( $this->plain['sfls_paddle']['api_key'], self::raw( 'sfls_paddle', 'api_key' ) );
		$this->assertSame( $this->plain['sfls_paddle']['api_key'], SFLS_Paddle::config()['api_key'], 'Unsealed values keep working.' );
		$this->assertSame( 'warning', SFLS_Secrets::summary()[0] );

		SFLS_Secrets::use_key_for_tests( self::new_key() );
		$this->assertSame( 5, SFLS_Secrets::maybe_seal() );
		foreach ( self::all_raw() as $context => $raw ) {
			$this->assertTrue( SFLS_Secrets::is_sealed( $raw ), $context . ' is sealed.' );
		}
		$this->assertSame( $this->plain['sfls_github']['token'], SFLS_GitHub::config()['token'] );
		$this->assertSame( 0, SFLS_Secrets::maybe_seal(), 'The state stops later sweeps from reading the options.' );
	}

	/**
	 * A sweep whose write does not land leaves the state unset, so the next
	 * sweep tries again.
	 */
	public function test_failed_write_leaves_the_sweep_to_retry(): void {
		SFLS_Secrets::use_key_for_tests( self::new_key() );
		$this->filter( 'pre_update_option_sfls_paddle', static fn( $value, $old ) => $old, 10, 2 );
		SFLS_Secrets::maybe_seal();
		$this->assertFalse( SFLS_Secrets::is_sealed( self::raw( 'sfls_paddle', 'api_key' ) ) );
		$this->assertFalse( get_option( SFLS_Secrets::STATE_OPTION ) );

		remove_all_filters( 'pre_update_option_sfls_paddle' );
		$this->assertSame( 5, SFLS_Secrets::maybe_seal() );
		$this->assertTrue( SFLS_Secrets::is_sealed( self::raw( 'sfls_paddle', 'api_key' ) ) );
	}

	/**
	 * Saved without a key: stored as it is, then sealed once the key exists.
	 * Saved with a key: sealed at once.
	 */
	public function test_save_seals_when_it_can(): void {
		$new = 'pdl_sdbx_' . 'apikey_' . bin2hex( random_bytes( 8 ) );
		SFLS_Paddle::save_config( array( 'api_key' => $new ) );
		$this->assertSame( $new, self::raw( 'sfls_paddle', 'api_key' ) );

		SFLS_Secrets::use_key_for_tests( self::new_key() );
		SFLS_Secrets::maybe_seal();
		$this->assertTrue( SFLS_Secrets::is_sealed( self::raw( 'sfls_paddle', 'api_key' ) ) );

		$token = 'github_pat_' . bin2hex( random_bytes( 8 ) );
		SFLS_GitHub::save_config( array( 'token' => $token ) );
		$this->assertTrue( SFLS_Secrets::is_sealed( self::raw( 'sfls_github', 'token' ) ) );
		$this->assertSame( $token, SFLS_GitHub::config()['token'] );
		$secret = SFLS_GitHub::generate_secret();
		$this->assertTrue( SFLS_Secrets::is_sealed( self::raw( 'sfls_github', 'secret' ) ) );
		$this->assertSame( $secret, SFLS_GitHub::config()['secret'] );
	}

	/**
	 * The order payment page does not start Paddle.js with a token it cannot read.
	 */
	public function test_payment_page_waits_for_a_readable_token(): void {
		SFLS_Secrets::use_key_for_tests( self::new_key() );
		SFLS_Secrets::upgrade_1171();
		SFLS_Secrets::use_key_for_tests( self::new_key() );

		$order = $this->make_order( array( $this->make_license_product() ) );
		$order->set_status( 'pending' );
		$order->update_meta_data( '_sfls_paddle_txn_id', 'txn_' . 'x1' );
		$order->save();
		wp_dequeue_script( 'sfls-paddle-inline' );
		ob_start();
		( new SFLS_Woo_Paddle() )->receipt_page( $order->get_id() );
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'Payment is not available right now', $html );
		$this->assertFalse( wp_script_is( 'sfls-paddle-inline', 'enqueued' ) );
	}

	/**
	 * The settings screens say Saved and never print the value or part of it.
	 */
	public function test_settings_field_never_shows_the_value(): void {
		SFLS_Secrets::use_key_for_tests( self::new_key() );
		SFLS_Secrets::upgrade_1171();
		$value = $this->plain['sfls_paddle']['api_key'];
		$html  = SFLS_Admin::secret_field( 'sfls-paddle-key', 'api_key', 'sfls_paddle.api_key', 'pdl_…', 'Help' );
		$this->assertStringContainsString( 'Saved', $html );
		$this->assertStringContainsString( 'Replace', $html );
		$this->assertStringNotContainsString( $value, $html );
		$this->assertStringNotContainsString( substr( $value, -4 ), $html );
		$this->assertStringNotContainsString( self::raw( 'sfls_paddle', 'api_key' ), $html );
	}
}
