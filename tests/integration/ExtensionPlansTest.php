<?php
/**
 * 1.15.0 extension plans: entitlement by plan set, the schema 17 migration,
 * the CLI flags and the admin handlers.
 *
 * @package SFLS
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals

/**
 * Plans per extension.
 */
class SFLS_Extension_Plans_Test extends SFLS_Test_Case {

	/**
	 * Run a handler; return the redirect location, "die" when wp_die() ran, or ''.
	 *
	 * @param callable $handler Handler.
	 * @param array    $post    Request values.
	 * @param int      $user    User ID.
	 */
	private function call( callable $handler, array $post, int $user = 1 ): string {
		wp_set_current_user( $user );
		$_REQUEST = $post;
		$_POST    = $post;
		$this->filter( 'wp_redirect', static fn( $l ) => throw new RuntimeException( "redirect:$l" ) );
		$this->filter( 'wp_die_handler', static fn() => static function () {
			throw new RuntimeException( 'die' );
		} );
		ob_start();
		try {
			$handler();
			return '';
		} catch ( RuntimeException $e ) {
			return $e->getMessage();
		} finally {
			ob_end_clean();
			$_POST = $_REQUEST = array();
		}
	}

	/**
	 * Slugs of our test extensions a plan is allowed.
	 *
	 * @param string $plan Plan.
	 */
	private function allowed( string $plan ): array {
		return array_values( array_filter( SFLS_Extensions::allowed_for_plan( $plan ), static fn( $s ) => str_starts_with( $s, 'sfltest-' ) ) );
	}

	/**
	 * A licence gets an extension when its plan is in the set and it is published.
	 */
	public function test_entitlement_by_plan_set(): void {
		$slug = $this->make_extension( 'set' );
		SFLS_Extensions::update( $slug, array( 'plans' => array( 'starter', 'agency' ) ) );
		$this->assertSame( array( 'starter', 'agency' ), SFLS_Extensions::get( $slug )['plans'] );
		$this->assertSame( array( $slug ), $this->allowed( 'starter' ), 'Included.' );
		$this->assertSame( array(), $this->allowed( 'pro' ), 'Not included, even though it ranks between two included plans.' );
		$this->assertSame( array( $slug ), $this->allowed( 'agency' ) );
		$this->assertSame( array(), $this->allowed( 'gold' ), 'An unknown plan gets nothing.' );

		SFLS_Extensions::update( $slug, array( 'status' => 'draft' ) );
		$this->assertSame( array(), $this->allowed( 'starter' ), 'Unpublished.' );

		SFLS_Extensions::update( $slug, array( 'status' => 'published', 'plans' => '' ) );
		$this->assertSame( array(), SFLS_Extensions::get( $slug )['plans'] );
		foreach ( array( 'starter', 'pro', 'agency' ) as $plan ) {
			$this->assertSame( array(), $this->allowed( $plan ), 'Empty set: no plan.' );
		}
		$lic = $this->make_license( array( 'plan' => 'pro' ) );
		$this->assertFalse( SFLS_Extensions::may_download( $lic, $slug ) );
		SFLS_Extensions::update( $slug, array( 'plans' => 'pro' ) );
		$this->assertTrue( SFLS_Extensions::may_download( $lic, $slug ) );
		$this->assertWPError( SFLS_Extensions::update( $slug, array( 'plans' => 'gold' ) ), 'invalid_plans' );
		$this->assertWPError( SFLS_Extensions::update( $slug, array( 'title' => '  ' ) ), 'missing_title' );
	}

	/**
	 * Schema 17 gives each row every plan from its min_plan up, and can run twice.
	 */
	public function test_migration_keeps_entitlement(): void {
		global $wpdb;
		$expect = array(
			'starter' => array( 'starter', 'pro', 'agency' ),
			'pro'     => array( 'pro', 'agency' ),
			'agency'  => array( 'agency' ),
		);
		$slugs  = array();
		foreach ( array_keys( $expect ) as $min ) {
			$slugs[ $min ] = $this->make_extension( 'mig' . $min, $min );
			// A row as schema 16 left it: min_plan set, no plans list.
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . SFLS_DB::extensions() . ' SET plans = NULL WHERE slug = %s', $slugs[ $min ] ) );
		}
		SFLS_DB::migrate_extension_plans();
		SFLS_DB::migrate_extension_plans();
		foreach ( $expect as $min => $plans ) {
			$this->assertSame( $plans, SFLS_Extensions::get( $slugs[ $min ] )['plans'], $min );
		}
		foreach ( array( 'starter', 'pro', 'agency' ) as $plan ) {
			$should = array_keys( array_filter( $expect, static fn( $plans ) => in_array( $plan, $plans, true ) ) );
			$got    = array_keys( array_filter( $slugs, fn( $s ) => in_array( $s, $this->allowed( $plan ), true ) ) );
			$this->assertSame( $should, $got, "Same entitlement as min_plan for $plan." );
		}
		// A list an admin emptied on purpose is not refilled.
		SFLS_Extensions::update( $slugs['starter'], array( 'plans' => '' ) );
		SFLS_DB::migrate_extension_plans();
		$this->assertSame( array(), SFLS_Extensions::get( $slugs['starter'] )['plans'] );
	}

	/**
	 * The old flag converts, plans wins when both are sent, changes are logged.
	 */
	public function test_min_plan_flag_and_history(): void {
		$slug = $this->make_extension( 'flag', 'pro' );
		$this->assertSame( array( 'pro', 'agency' ), SFLS_Extensions::get( $slug )['plans'] );
		SFLS_Extensions::update( $slug, array( 'min-plan' => 'starter' ) );
		$this->assertSame( array( 'starter', 'pro', 'agency' ), SFLS_Extensions::get( $slug )['plans'] );
		SFLS_Extensions::update( $slug, array( 'min-plan' => 'agency', 'plans' => 'starter' ) );
		$this->assertSame( array( 'starter' ), SFLS_Extensions::get( $slug )['plans'] );
		$this->assertSame( 'starter', SFLS_Extensions::get( $slug )['min_plan'], 'min_plan follows the lowest plan for the catalog and a rollback.' );
		$kinds = array_column( SFLS_Audit::extension_entries( $slug ), 'field' );
		$this->assertContains( 'plans', $kinds );
		$this->assertContains( 'status', $kinds );
	}

	/**
	 * Release publish and yank land in the history of the extension only.
	 */
	public function test_release_changes_are_logged(): void {
		$slug = $this->make_extension( 'hist' );
		$rel  = $this->add_extension_release( $slug, '1.0.0' );
		SFLS_Releases::yank( (int) $rel['id'], 'bad build' );
		$rows = SFLS_Audit::extension_entries( $slug );
		$text = implode( '|', array_map( static fn( $r ) => $r['field'] . ':' . $r['new_value'], $rows ) );
		$this->assertStringContainsString( 'release:yanked: bad build', $text );
		$this->assertStringContainsString( 'release:published', $text );
		$this->assertSame( array(), SFLS_Audit::extension_entries( 'sfltest-other' ) );
	}

	/**
	 * The CLI takes --plans and still takes --min-plan.
	 */
	public function test_cli_flags(): void {
		$phar = getenv( 'SFLS_WP_CLI' ) ? getenv( 'SFLS_WP_CLI' ) : '/tmp/claude-0/wp-cli.phar';
		if ( ! function_exists( 'exec' ) || ! is_file( $phar ) ) {
			$this->markTestSkipped( 'WP-CLI not found. Set SFLS_WP_CLI.' );
		}
		[ $code, $out ] = $this->wp( 'sfls extension add sfltest-cliplans --title="CLI plans" --description="X." --category=fields --plans=starter,agency' );
		$this->assertSame( 0, $code, $out );
		$this->assertSame( array( 'starter', 'agency' ), SFLS_Extensions::get( 'sfltest-cliplans' )['plans'] );
		[ $code, $out ] = $this->wp( 'sfls extension update sfltest-cliplans --min-plan=pro' );
		$this->assertSame( 0, $code, $out );
		$this->assertSame( array( 'pro', 'agency' ), SFLS_Extensions::get( 'sfltest-cliplans' )['plans'] );
		[ $code, $out ] = $this->wp( 'sfls extension update sfltest-cliplans --plans=gold' );
		$this->assertNotSame( 0, $code );
		$this->assertStringContainsString( 'plans must be a list of', $out );
		[ $code, ] = $this->wp( 'sfls extension update sfltest-cliplans --plans=' );
		$this->assertSame( 0, $code );
		$this->assertSame( array(), SFLS_Extensions::get( 'sfltest-cliplans' )['plans'] );
	}

	/**
	 * Every handler refuses a user without the capability and a bad nonce.
	 */
	public function test_handlers_check_capability_and_nonce(): void {
		$slug       = $this->make_extension( 'adm' );
		$rel        = $this->add_extension_release( $slug, '1.0.0' );
		$subscriber = (int) wp_insert_user(
			array(
				'user_login' => 'sfls-sub-' . wp_generate_password( 6, false ),
				'user_email' => 'sub' . wp_generate_password( 6, false ) . '@sfls-audit.example.net',
				'user_pass'  => wp_generate_password(),
				'role'       => 'subscriber',
			)
		);
		$admin      = new SFLS_Admin_Extensions( new SFLS_Admin() );
		$cases      = array(
			array( 'handle_save', 'sfls_ext_save_' . $slug, array( 'slug' => $slug, 'title' => 'Hacked', 'plans' => array( 'starter' ) ) ),
			array( 'handle_status', 'sfls_ext_status_' . $slug, array( 'slug' => $slug, 'do' => 'unpublish' ) ),
			array( 'handle_upload', 'sfls_ext_upload_' . $slug, array( 'slug' => $slug ) ),
			array( 'handle_release', 'sfls_ext_release_' . $rel['id'], array( 'slug' => $slug, 'id' => $rel['id'], 'do' => 'yank', 'reason' => 'x' ) ),
		);
		foreach ( $cases as [ $method, $action, $post ] ) {
			$nonce = wp_create_nonce( $action );
			$this->assertSame( 'die', $this->call( array( $admin, $method ), $post + array( '_wpnonce' => $nonce ), $subscriber ), "$method without capability" );
			$this->assertSame( 'die', $this->call( array( $admin, $method ), $post + array( '_wpnonce' => 'bad' ) ), "$method with a bad nonce" );
		}
		$ext = SFLS_Extensions::get( $slug );
		$this->assertSame( 'Test adm', $ext['title'] );
		$this->assertSame( 'published', $ext['status'] );
		$this->assertSame( 'published', SFLS_Releases::get_by_id( (int) $rel['id'] )['status'] );

		// With both right, the save works.
		wp_set_current_user( 1 );
		$out = $this->call( array( $admin, 'handle_save' ), array( 'slug' => $slug, 'title' => 'Renamed', 'category' => 'site', 'plans' => array( 'starter', 'pro' ), '_wpnonce' => wp_create_nonce( 'sfls_ext_save_' . $slug ) ) );
		$this->assertStringStartsWith( 'redirect:', $out );
		$this->assertSame( array( 'starter', 'pro' ), SFLS_Extensions::get( $slug )['plans'] );
		$this->assertSame( 'Renamed', SFLS_Extensions::get( $slug )['title'] );
		$this->call( array( $admin, 'handle_release' ), array( 'slug' => $slug, 'id' => $rel['id'], 'do' => 'yank', 'reason' => '', '_wpnonce' => wp_create_nonce( 'sfls_ext_release_' . $rel['id'] ) ) );
		$this->assertSame( 'published', SFLS_Releases::get_by_id( (int) $rel['id'] )['status'], 'A yank needs a reason.' );
		$this->call( array( $admin, 'handle_release' ), array( 'slug' => $slug, 'id' => $rel['id'], 'do' => 'yank', 'reason' => 'bad', '_wpnonce' => wp_create_nonce( 'sfls_ext_release_' . $rel['id'] ) ) );
		$this->assertSame( 'yanked', SFLS_Releases::get_by_id( (int) $rel['id'] )['status'] );
	}

	/**
	 * A file that is not a zip, or is too big, is refused before anything is stored.
	 */
	public function test_upload_rejects_non_zip_and_oversize(): void {
		$admin = new SFLS_Admin_Extensions( new SFLS_Admin() );
		$tmp   = wp_tempnam( 'sfls-notzip' );
		file_put_contents( $tmp, 'plain text' );
		$this->temp_files[] = $tmp;
		$bad                = $admin->receive_zip(
			array(
				'name'     => 'notes.txt',
				'tmp_name' => $tmp,
				'size'     => 10,
				'error'    => 0,
			)
		);
		$this->assertWPError( $bad, 'not_zip' );
		$big = $admin->receive_zip(
			array(
				'name'     => 'big.zip',
				'tmp_name' => $tmp,
				'size'     => SFLS_Releases::max_size() + 1,
				'error'    => 0,
			)
		);
		$this->assertWPError( $big, 'too_large' );
		$this->assertWPError( $admin->receive_zip( array( 'name' => 'a.zip', 'tmp_name' => '', 'error' => 1 ) ), 'upload_failed' );
	}

	/**
	 * Run WP-CLI against this site.
	 *
	 * @param string $args Arguments.
	 */
	private function wp( string $args ): array {
		$phar = getenv( 'SFLS_WP_CLI' ) ? getenv( 'SFLS_WP_CLI' ) : '/tmp/claude-0/wp-cli.phar';
		$cmd  = 'php ' . escapeshellarg( $phar ) . ' --allow-root --path=' . escapeshellarg( ABSPATH ) . ' ' . $args . ' < /dev/null 2>&1';
		$out  = array();
		$code = 0;
		exec( $cmd, $out, $code );
		return array( $code, trim( implode( "\n", $out ) ) );
	}

	/**
	 * Assert a WP_Error with a code.
	 *
	 * @param mixed  $value Value.
	 * @param string $code  Code.
	 */
	private function assertWPError( $value, string $code ): void {
		$this->assertInstanceOf( WP_Error::class, $value );
		$this->assertSame( $code, $value->get_error_code() );
	}
}
