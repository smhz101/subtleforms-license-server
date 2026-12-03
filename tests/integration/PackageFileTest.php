<?php
/**
 * Same-site updates: SFLS_REST::resolve_download() and
 * SFLS_Releases::package_file() give a site that hosts this server the
 * package without streaming it, under the same rules as the HTTP route.
 *
 * @package SFLS
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals

/**
 * Download resolution without streaming.
 */
class SFLS_Package_File_Test extends SFLS_Test_Case {

	const HOST = 'dl.example.com';

	/**
	 * Set up: a signing key and no releases.
	 */
	protected function setUp(): void {
		parent::setUp();
		SFLS_Signing::use_test_key( SFLS_Signing::generate()['secret'] );
		$this->isolate_releases();
	}

	/**
	 * Tear down: back to the configured key.
	 */
	protected function tearDown(): void {
		SFLS_Signing::use_test_key( null );
		parent::tearDown();
	}

	/**
	 * Signed link request for a published release and an activated license.
	 *
	 * @param array $override Query arguments to change.
	 * @return WP_REST_Request
	 */
	private function link_request( array $override = array() ): WP_REST_Request {
		$this->add_release( '9.4.0' );
		$lic = $this->make_license( array( 'plan' => 'pro' ) );
		SFLS_Licenses::add_activation( (int) $lic['id'], self::HOST );
		$args = array( 'version' => '9.4.0' );
		$res  = $this->rest( 'GET', '/sfls/v1/update/package', $this->query( SFLS_REST::package_address( $lic, self::HOST, $args ) ) );
		$req  = new WP_REST_Request( 'GET', '/sfls/v1/update/download' );
		foreach ( array_merge( $this->query( $res->get_headers()['Location'] ), $override ) as $name => $value ) {
			$req->set_param( $name, $value );
		}
		return $req;
	}

	/**
	 * Query arguments of an address.
	 *
	 * @param string $url Address.
	 */
	private function query( string $url ): array {
		wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $args );
		return $args;
	}

	/**
	 * A good link gives the release and its readable package, once.
	 */
	public function test_resolve_download_returns_the_release_and_uses_the_link_up(): void {
		$req     = $this->link_request();
		$server  = new SFLS_REST();
		$release = $server->resolve_download( $req );

		$this->assertIsArray( $release );
		$this->assertSame( '9.4.0', $release['version'] );
		$path = SFLS_Releases::package_file( $release );
		$this->assertNotSame( '', $path );
		$this->assertSame( hash_file( 'sha256', SFLS_Releases::package_path( $release ) ), hash_file( 'sha256', $path ) );

		$again = $server->resolve_download( $req );
		$this->assertInstanceOf( WP_REST_Response::class, $again );
		$this->assertSame( 403, $again->get_status() );
		$this->assertSame( 'link_used', $again->get_data()['reason'] );
	}

	/**
	 * The download is counted and the download action fires, as on the HTTP route.
	 */
	public function test_resolve_download_counts_the_download(): void {
		$req   = $this->link_request();
		$fired = 0;
		$hook  = static function () use ( &$fired ) {
			++$fired;
		};
		add_action( 'sfls_release_downloaded', $hook );
		$before = (int) SFLS_Releases::get( '9.4.0', true )['downloads'];
		$out    = ( new SFLS_REST() )->resolve_download( $req );
		remove_action( 'sfls_release_downloaded', $hook );

		$this->assertIsArray( $out );
		$this->assertSame( 1, $fired );
		$this->assertSame( $before + 1, (int) SFLS_Releases::get( '9.4.0', true )['downloads'] );
	}

	/**
	 * A bad signature is refused and the link is not used up.
	 */
	public function test_resolve_download_refuses_a_bad_link(): void {
		$req = $this->link_request( array( 'sig' => str_repeat( '0', 64 ) ) );
		$out = ( new SFLS_REST() )->resolve_download( $req );

		$this->assertInstanceOf( WP_REST_Response::class, $out );
		$this->assertSame( 403, $out->get_status() );
		$this->assertSame( 'invalid_signature', $out->get_data()['reason'] );
	}

	/**
	 * package_file gives the path of a readable package and '' for none.
	 */
	public function test_package_file_is_empty_without_a_package(): void {
		$release = $this->add_release( '9.4.0' );
		$this->assertNotSame( '', SFLS_Releases::package_file( $release ) );
		$release['file'] = '';
		$this->assertSame( '', SFLS_Releases::package_file( $release ) );
		$release['file'] = 'missing-file.zip';
		$this->assertSame( '', SFLS_Releases::package_file( $release ) );
	}
}
