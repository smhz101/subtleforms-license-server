<?php
/**
 * The visitor address is read from forwarded headers only for trusted proxies.
 *
 * @package SFLS
 */

/**
 * Trusted proxy list, client address and the upgrade from the old switch.
 */
class SFLS_Client_Ip_Proxy_Test extends SFLS_Test_Case {

	/**
	 * Request headers.
	 *
	 * @param string $remote REMOTE_ADDR.
	 * @param string $cf     CF-Connecting-IP ('' for none).
	 * @param string $xff    X-Forwarded-For ('' for none).
	 */
	private function request( string $remote, string $cf = '', string $xff = '' ): void {
		unset( $_SERVER['HTTP_CF_CONNECTING_IP'], $_SERVER['HTTP_X_FORWARDED_FOR'] );
		$_SERVER['REMOTE_ADDR'] = $remote;
		if ( '' !== $cf ) {
			$_SERVER['HTTP_CF_CONNECTING_IP'] = $cf;
		}
		if ( '' !== $xff ) {
			$_SERVER['HTTP_X_FORWARDED_FOR'] = $xff;
		}
	}

	/**
	 * Empty list: REMOTE_ADDR only.
	 */
	public function test_empty_list_uses_remote_addr(): void {
		$this->settings( array( 'trusted_proxies' => '' ) );
		$this->request( '198.51.100.20', '203.0.113.9', '203.0.113.8' );
		$this->assertSame( '198.51.100.20', SFLS_Licenses::client_ip() );
		$this->assertFalse( SFLS_Settings::trusted_proxy() );
	}

	/**
	 * Remote address in the list: CF header first, then X-Forwarded-For from the right.
	 */
	public function test_listed_proxy_headers_are_read(): void {
		$this->settings( array( 'trusted_proxies' => "198.51.100.20\n10.0.0.0/8" ) );
		$this->assertTrue( SFLS_Settings::trusted_proxy() );
		$this->request( '198.51.100.20', '203.0.113.9', '203.0.113.8' );
		$this->assertSame( '203.0.113.9', SFLS_Licenses::client_ip() );
		$this->request( '198.51.100.20', '', '192.0.2.77, 203.0.113.8, 10.1.1.1' );
		$this->assertSame( '203.0.113.8', SFLS_Licenses::client_ip() );
		$this->request( '198.51.100.20', '', 'not an address' );
		$this->assertSame( '198.51.100.20', SFLS_Licenses::client_ip() );
	}

	/**
	 * Remote address outside the list: headers ignored.
	 */
	public function test_unlisted_remote_ignores_headers(): void {
		$this->settings( array( 'trusted_proxies' => '10.0.0.0/8' ) );
		$this->request( '198.51.100.21', '203.0.113.9', '203.0.113.8' );
		$this->assertSame( '198.51.100.21', SFLS_Licenses::client_ip() );
	}

	/**
	 * CIDR ranges match for IPv4 and IPv6.
	 */
	public function test_cidr_ranges(): void {
		$this->settings( array( 'trusted_proxies' => "173.245.48.0/20\n2400:cb00::/32" ) );
		$this->request( '173.245.63.5', '203.0.113.9' );
		$this->assertSame( '203.0.113.9', SFLS_Licenses::client_ip() );
		$this->request( '173.245.64.5', '203.0.113.9' );
		$this->assertSame( '173.245.64.5', SFLS_Licenses::client_ip() );
		$this->request( '2400:cb00:1::5', '203.0.113.9' );
		$this->assertSame( '203.0.113.9', SFLS_Licenses::client_ip() );
		$this->request( '2400:cb01::5', '203.0.113.9' );
		$this->assertSame( '2400:cb01::5', SFLS_Licenses::client_ip() );
	}

	/**
	 * Saving keeps only valid, unique addresses and ranges.
	 */
	public function test_save_drops_invalid_lines(): void {
		$this->settings( array() );
		SFLS_Settings::save(
			array(
				'rules_present'   => 1,
				'trusted_proxies' => " 10.0.0.0/8 \nnot-an-ip\n10.0.0.0/8\n1.2.3.4/33\n2001:db8::/32\n192.0.2.1",
			)
		);
		$this->assertSame( array( '10.0.0.0/8', '2001:db8::/32', '192.0.2.1' ), SFLS_Settings::trusted_proxies() );
		$this->assertSame( "10.0.0.0/8\n2001:db8::/32\n192.0.2.1", SFLS_Settings::get( 'trusted_proxies' ) );
	}

	/**
	 * Old switch off: empty list, no notice.
	 */
	public function test_migration_switch_off(): void {
		$this->set_option( SFLS_Settings::OPTION, array( 'trusted_proxy' => 0 ) );
		$this->set_option( SFLS_DB::PROXIES_FILLED, null );
		SFLS_DB::migrate_trusted_proxies();
		$this->assertSame( array(), SFLS_Settings::trusted_proxies() );
		$this->assertArrayNotHasKey( 'trusted_proxy', get_option( SFLS_Settings::OPTION ) );
		$this->assertFalse( get_option( SFLS_DB::PROXIES_FILLED ) );
	}

	/**
	 * Old switch on: Cloudflare and private ranges, notice flag, idempotent.
	 */
	public function test_migration_switch_on_and_second_run(): void {
		$this->set_option( SFLS_Settings::OPTION, array( 'trusted_proxy' => 1 ) );
		$this->set_option( SFLS_DB::PROXIES_FILLED, null );
		SFLS_DB::migrate_trusted_proxies();
		$list = SFLS_Settings::trusted_proxies();
		$this->assertContains( '173.245.48.0/20', $list );
		$this->assertContains( '2c0f:f248::/32', $list );
		$this->assertContains( '192.168.0.0/16', $list );
		$this->assertContains( 'fc00::/7', $list );
		$this->assertNotEmpty( get_option( SFLS_DB::PROXIES_FILLED ) );
		$this->assertArrayNotHasKey( 'trusted_proxy', get_option( SFLS_Settings::OPTION ) );

		$stored = get_option( SFLS_Settings::OPTION );
		delete_option( SFLS_DB::PROXIES_FILLED );
		SFLS_DB::migrate_trusted_proxies();
		$this->assertSame( $stored, get_option( SFLS_Settings::OPTION ) );
		$this->assertFalse( get_option( SFLS_DB::PROXIES_FILLED ) );
	}
}
