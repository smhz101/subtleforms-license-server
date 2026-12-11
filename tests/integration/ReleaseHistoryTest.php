<?php
/**
 * Release history: every release upload and action is logged with its
 * source, actor and result, on the screen, and the log is pruned.
 *
 * @package SFLS
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals, WordPress.DB.DirectDatabaseQuery

/**
 * Release history.
 */
class SFLS_Release_History_Test extends SFLS_Test_Case {

	/**
	 * Plain deploy token.
	 *
	 * @var string
	 */
	private string $token = '';

	/**
	 * The events the site had before the test.
	 *
	 * @var array[]
	 */
	private array $saved_events = array();

	/**
	 * Set up: an empty log, a token labelled "Test CI", no releases.
	 */
	protected function setUp(): void {
		global $wpdb;
		parent::setUp();
		$table              = SFLS_DB::release_events();
		$this->saved_events = (array) $wpdb->get_results( "SELECT * FROM {$table}", ARRAY_A );
		$wpdb->query( "DELETE FROM {$table}" );
		$this->set_option( SFLS_Deploy_Tokens::OPTION, get_option( SFLS_Deploy_Tokens::OPTION, array() ) );
		$this->token = SFLS_Deploy_Tokens::create( 'Test CI' )['token'];
		SFLS_Release_Log::token( null );
		$this->isolate_releases();
		$this->filter( 'sfls_release_api_check_uploaded', '__return_false' );
	}

	/**
	 * Put the site's own events back.
	 */
	protected function tearDown(): void {
		global $wpdb;
		SFLS_Release_Log::token( null ); // One request is one process in production; tests share one.
		$table = SFLS_DB::release_events();
		$wpdb->query( "DELETE FROM {$table}" );
		foreach ( $this->saved_events as $row ) {
			$wpdb->insert( $table, $row );
		}
		parent::tearDown();
	}

	/**
	 * An API request.
	 *
	 * @param string      $method Method.
	 * @param string      $route  Route.
	 * @param array       $params Params.
	 * @param string|null $token  Token (null = the test token, '' = none).
	 * @param string      $zip    Zip to send.
	 */
	private function api( string $method, string $route, array $params = array(), ?string $token = null, string $zip = '' ): WP_REST_Response {
		$request = new WP_REST_Request( $method, $route );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}
		$token = null === $token ? $this->token : $token;
		if ( '' !== $token ) {
			$request->set_header( 'Authorization', 'Bearer ' . $token );
		}
		if ( '' !== $zip ) {
			$request->set_file_params(
				array(
					'package' => array(
						'name'     => basename( $zip ),
						'type'     => 'application/zip',
						'tmp_name' => $zip,
						'error'    => 0,
						'size'     => filesize( $zip ),
					),
				)
			);
		}
		return rest_ensure_response( rest_do_request( $request ) );
	}

	/**
	 * Newest events first.
	 *
	 * @param array $filters Filters.
	 */
	private function events( array $filters = array() ): array {
		return SFLS_Release_Log::query( $filters )['rows'];
	}

	/**
	 * An administrator with a known display name.
	 */
	private function admin_user( string $name = 'Release Admin' ): int {
		$id = wp_insert_user(
			array(
				'user_login'   => 'sflshist' . wp_generate_password( 6, false ),
				'user_pass'    => wp_generate_password(),
				'user_email'   => wp_generate_password( 8, false ) . '@sfls-test.invalid',
				'display_name' => $name,
				'role'         => 'administrator',
			)
		);
		$this->assertIsInt( $id );
		$this->users[] = $id;
		wp_set_current_user( $id ); // Nonces belong to the current user.
		return $id;
	}

	/**
	 * Run an admin handler; return the redirect location or "die".
	 *
	 * @param callable $handler Handler.
	 * @param array    $post    Request values.
	 * @param int      $user    User ID.
	 */
	private function call( callable $handler, array $post, int $user ): string {
		wp_set_current_user( $user );
		$_REQUEST = $post;
		$_POST    = $post;
		$this->filter( 'wp_redirect', static fn( $l ) => throw new RuntimeException( "redirect:$l" ) );
		$this->filter(
			'wp_die_handler',
			static fn() => static function () {
				throw new RuntimeException( 'die' );
			}
		);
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
	 * A successful API upload: source, actor (the token label), result, package facts.
	 */
	public function test_api_upload_is_logged(): void {
		$zip = $this->pro_zip( '9.7.0' );
		$res = $this->api(
			'POST',
			'/sfls/v1/releases',
			array(
				'publish' => 'true',
				'git_ref' => 'v9.7.0',
			),
			null,
			$zip
		);
		$this->assertSame( 201, $res->get_status() );
		$events = $this->events();
		$this->assertCount( 1, $events, 'The publish inside the upload is not a second event.' );
		$event = $events[0];
		$this->assertSame( 'upload', $event['action'] );
		$this->assertSame( 'created', $event['result'] );
		$this->assertSame( 'api', $event['source'] );
		$this->assertSame( 'Test CI', $event['actor'] );
		$this->assertSame( SFLS_Releases::PRO, $event['product'] );
		$this->assertSame( '9.7.0', $event['version'] );
		$this->assertSame( hash_file( 'sha256', $zip ), $event['sha256'] );
		$this->assertSame( (string) filesize( $zip ), $event['size'] );
		$this->assertSame( 'v9.7.0', $event['git_ref'] );
		$this->assertStringNotContainsString( $this->token, (string) wp_json_encode( $events ), 'A token value is never stored.' );

		$this->api( 'POST', '/sfls/v1/releases', array(), null, $zip );
		$this->assertSame( 'unchanged', $this->events()[0]['result'], 'The same zip again changes nothing.' );
	}

	/**
	 * A wrong token, a missing package and a 409 duplicate are logged as refused.
	 */
	public function test_refused_api_uploads_are_logged(): void {
		$zip     = $this->pro_zip( '9.8.0' );
		$unknown = 'sflsdt_' . str_repeat( '0', 48 );
		$this->assertSame( 401, $this->api( 'POST', '/sfls/v1/releases', array(), $unknown, $zip )->get_status() );
		$event = $this->events()[0];
		$this->assertSame( 'refused', $event['result'] );
		$this->assertSame( 'invalid_token', $event['error_code'] );
		$this->assertSame( 'api', $event['source'] );
		$this->assertSame( '', $event['actor'], 'An unknown token has no label.' );
		$this->assertStringNotContainsString( $unknown, (string) wp_json_encode( $event ) );

		$this->assertSame( 400, $this->api( 'POST', '/sfls/v1/releases' )->get_status() );
		$event = $this->events()[0];
		$this->assertSame( 'missing_package', $event['error_code'] );
		$this->assertSame( 'Test CI', $event['actor'] );

		$this->api( 'POST', '/sfls/v1/releases', array( 'publish' => 'true' ), null, $zip );
		$other = $this->pro_zip( '9.8.0', array( 'subtleforms-pro/changed.txt' => 'x' ) );
		$this->assertSame( 409, $this->api( 'POST', '/sfls/v1/releases', array(), null, $other )->get_status() );
		$event = $this->events()[0];
		$this->assertSame( 'refused', $event['result'] );
		$this->assertSame( 'version_exists', $event['error_code'] );
		$this->assertSame( '9.8.0', $event['version'] );
		$this->assertSame( 'Test CI', $event['actor'] );
		$this->assertSame( hash_file( 'sha256', $other ), $event['sha256'] );

		$mismatch = $this->api( 'POST', '/sfls/v1/releases', array(), null, $this->pro_zip( '9.8.1' ) );
		$this->assertSame( 201, $mismatch->get_status() );
		$this->assertCount( 5, $this->events() );
	}

	/**
	 * An upload that asks to publish but cannot sign keeps the publish failure.
	 */
	public function test_publish_failure_inside_an_upload_is_logged(): void {
		$this->filter( 'sfls_require_signing', '__return_true', 20 );
		$this->filter( 'sfls_release_api_allow_http', '__return_false', 20 );
		$this->assertFalse( SFLS_Signing::enabled(), 'Fixture check: the test site has no signing key.' );
		$res = $this->api( 'POST', '/sfls/v1/releases', array( 'publish' => 'true' ), null, $this->pro_zip( '9.2.0' ) );
		$this->assertSame( 403, $res->get_status(), 'Plain http is refused here.' );
		$this->assertCount( 0, $this->events(), 'An https_required answer is not logged.' );

		$this->filter( 'sfls_release_api_allow_http', '__return_true', 30 );
		$res = $this->api( 'POST', '/sfls/v1/releases', array( 'publish' => 'true' ), null, $this->pro_zip( '9.2.0' ) );
		$this->assertSame( 201, $res->get_status() );
		$events = $this->events();
		$this->assertCount( 2, $events );
		$this->assertSame( array( 'created', 'upload' ), array( $events[1]['result'], $events[1]['action'] ) );
		$this->assertSame( array( 'failed', 'publish', 'signing_unavailable', '9.2.0', 'Test CI' ), array( $events[0]['result'], $events[0]['action'], $events[0]['error_code'], $events[0]['version'], $events[0]['actor'] ) );
	}

	/**
	 * A manual upload: source upload, actor the user's display name. PHP
	 * refuses a CLI file as "not uploaded", so the handler is run for the
	 * refusal and the ingest it calls for the success.
	 */
	public function test_manual_upload_is_logged(): void {
		$slug  = $this->make_extension( 'hist' );
		$user  = $this->admin_user();
		$zip   = $this->extension_zip( $slug, '1.2.0' );
		$admin = new SFLS_Admin_Extensions( new SFLS_Admin() );
		$_FILES = array(
			'package' => array(
				'name'     => 'subtleforms-' . $slug . '.zip',
				'type'     => 'application/zip',
				'tmp_name' => $zip,
				'error'    => 0,
				'size'     => filesize( $zip ),
			),
		);
		try {
			$where = $this->call(
				array( $admin, 'handle_upload' ),
				array(
					'slug'     => $slug,
					'_wpnonce' => wp_create_nonce( 'sfls_ext_upload_' . $slug ),
				),
				$user
			);
		} finally {
			$_FILES = array();
		}
		$this->assertStringStartsWith( 'redirect:', $where );
		$event = $this->events()[0];
		$this->assertSame( array( 'upload', 'refused', 'upload', 'Release Admin', $slug ), array( $event['action'], $event['result'], $event['source'], $event['actor'], $event['product'] ) );
		$this->assertSame( 'not_zip', $event['error_code'] );

		wp_set_current_user( $user );
		$result = SFLS_Releases::ingest(
			$zip,
			array(
				'source'  => 'upload',
				'product' => $slug,
				'publish' => true,
			)
		);
		$this->assertIsArray( $result );
		$event = $this->events()[0];
		$this->assertSame( array( 'upload', 'created', 'upload', 'Release Admin', (string) $user, $slug, '1.2.0' ), array( $event['action'], $event['result'], $event['source'], $event['actor'], $event['actor_id'], $event['product'], $event['version'] ) );
		$this->assertSame( hash_file( 'sha256', $zip ), $event['sha256'] );
	}

	/**
	 * Yank and publish again through the API: the token label is the actor.
	 */
	public function test_api_yank_and_publish_are_logged(): void {
		global $wpdb;
		$this->add_release( '9.9.0' );
		$wpdb->query( 'DELETE FROM ' . SFLS_DB::release_events() );

		$this->assertSame( 200, $this->api( 'POST', '/sfls/v1/releases/9.9.0/yank', array( 'reason' => 'bad build' ) )->get_status() );
		$event = $this->events()[0];
		$this->assertSame( array( 'yank', 'yanked', 'api', 'Test CI', 'bad build', '9.9.0' ), array( $event['action'], $event['result'], $event['source'], $event['actor'], $event['message'], $event['version'] ) );

		$this->assertSame( 200, $this->api( 'POST', '/sfls/v1/releases/9.9.0/publish' )->get_status() );
		$event = $this->events()[0];
		$this->assertSame( array( 'unyank', 'published', 'Test CI' ), array( $event['action'], $event['result'], $event['actor'] ) );

		$this->assertSame( 404, $this->api( 'POST', '/sfls/v1/releases/0.0.1/publish' )->get_status() );
		$this->assertCount( 2, $this->events(), 'An unknown release is not an event.' );
	}

	/**
	 * Admin row actions and the edit form.
	 */
	public function test_admin_actions_are_logged(): void {
		global $wpdb;
		$this->add_release( '9.9.1' );
		$wpdb->query( 'DELETE FROM ' . SFLS_DB::release_events() );
		$user  = $this->admin_user();
		$admin = new SFLS_Admin_Releases( new SFLS_Admin() );
		$id    = (int) SFLS_Releases::get( '9.9.1', true )['id'];
		$where = $this->call(
			array( $admin, 'handle_yank' ),
			array(
				'id'       => $id,
				'reason'   => 'wrong zip',
				'_wpnonce' => wp_create_nonce( 'sfls_release_yank_' . $id ),
			),
			$user
		);
		$this->assertStringStartsWith( 'redirect:', $where );
		$event = $this->events()[0];
		$this->assertSame( array( 'yank', 'yanked', 'upload', 'Release Admin' ), array( $event['action'], $event['result'], $event['source'], $event['actor'] ) );

		$_GET = array(
			'id'       => (string) $id,
			'do'       => 'publish',
			'_wpnonce' => wp_create_nonce( 'sfls_release_' . $id ),
		);
		$this->call( array( $admin, 'handle_row_action' ), $_GET, $user );
		$_GET  = array();
		$event = $this->events()[0];
		$this->assertSame( array( 'unyank', 'published', 'Release Admin' ), array( $event['action'], $event['result'], $event['actor'] ) );

		$this->call(
			array( $admin, 'handle_edit' ),
			array(
				'id'        => $id,
				'channel'   => 'beta',
				'changelog' => '* Changed',
				'_wpnonce'  => wp_create_nonce( 'sfls_release_edit_' . $id ),
			),
			$user
		);
		$event = $this->events()[0];
		$this->assertSame( array( 'edit', 'edited', 'Changed: channel, changelog.' ), array( $event['action'], $event['result'], $event['message'] ) );

		$count = count( $this->events() );
		$this->call(
			array( $admin, 'handle_edit' ),
			array(
				'id'        => $id,
				'channel'   => 'beta',
				'changelog' => '* Changed',
				'_wpnonce'  => wp_create_nonce( 'sfls_release_edit_' . $id ),
			),
			$user
		);
		$this->assertCount( $count, $this->events(), 'Saving without a change to channel or changelog logs nothing.' );

		$deleted = $this->api( 'DELETE', '/sfls/v1/releases/9.9.1' );
		$this->assertSame( 200, $deleted->get_status() );
		$event = $this->events()[0];
		$this->assertSame( array( 'delete', 'deleted', 'api', 'Test CI' ), array( $event['action'], $event['result'], $event['source'], $event['actor'] ) );
	}

	/**
	 * CLI and GitHub name themselves as the actor.
	 */
	public function test_cli_and_github_actors(): void {
		SFLS_Releases::ingest( $this->pro_zip( '9.6.0' ), array( 'source' => 'cli' ) );
		$event = $this->events()[0];
		$this->assertSame( array( 'cli', 'CLI', 'created' ), array( $event['source'], $event['actor'], $event['result'] ) );

		SFLS_Releases::ingest( $this->pro_zip( '9.6.1' ), array( 'source' => 'github' ) );
		$event = $this->events()[0];
		$this->assertSame( array( 'github', 'GitHub' ), array( $event['source'], $event['actor'] ) );

		$this->set_option(
			SFLS_GitHub::OPTION,
			array(
				'repo'          => 'acme/subtleforms-pro',
				'token'         => '',
				'secret'        => 'x',
				'asset_pattern' => 'subtleforms-pro-*.zip',
			)
		);
		$out = SFLS_GitHub::process(
			'release',
			array(
				'action'     => 'published',
				'repository' => array( 'full_name' => 'acme/subtleforms-pro' ),
				'release'    => array(
					'tag_name' => 'v9.6.2',
					'assets'   => array(),
				),
			)
		);
		$this->assertSame( 'failed', $out['result'] );
		$event = $this->events()[0];
		$this->assertSame( array( 'github', 'GitHub', 'failed', 'no_asset', '9.6.2', 'v9.6.2' ), array( $event['source'], $event['actor'], $event['result'], $event['error_code'], $event['version'], $event['git_ref'] ) );
	}

	/**
	 * Filters by product and result, newest first, paged.
	 */
	public function test_query_filters_and_pages(): void {
		for ( $i = 1; $i <= 5; $i++ ) {
			SFLS_Release_Log::record(
				array(
					'product' => 'sfltest-q',
					'version' => '1.0.' . $i,
					'action'  => 'upload',
					'result'  => 1 === $i % 2 ? 'created' : 'refused',
					'source'  => 'cli',
				)
			);
		}
		SFLS_Release_Log::record(
			array(
				'version' => '2.0.0',
				'action'  => 'upload',
				'result'  => 'created',
				'source'  => 'cli',
			)
		);
		$all = SFLS_Release_Log::query();
		$this->assertSame( 6, $all['total'] );
		$this->assertSame( '2.0.0', $all['rows'][0]['version'], 'Newest first.' );

		$product = SFLS_Release_Log::query( array( 'product' => 'sfltest-q' ) );
		$this->assertSame( 5, $product['total'] );
		$this->assertSame( '1.0.5', $product['rows'][0]['version'] );

		$both = SFLS_Release_Log::query(
			array(
				'product' => 'sfltest-q',
				'result'  => 'refused',
			)
		);
		$this->assertSame( array( '1.0.4', '1.0.2' ), array_column( $both['rows'], 'version' ) );
		$this->assertSame( 6, SFLS_Release_Log::query( array( 'result' => 'bogus' ) )['total'], 'An unknown result is ignored.' );

		$page = SFLS_Release_Log::query( array( 'product' => 'sfltest-q' ), 2, 2 );
		$this->assertSame( 3, $page['pages'] );
		$this->assertSame( array( '1.0.3', '1.0.2' ), array_column( $page['rows'], 'version' ) );
	}

	/**
	 * Only the newest events are kept.
	 */
	public function test_log_is_pruned(): void {
		$this->filter( 'sfls_release_log_keep', static fn() => 4 );
		for ( $i = 1; $i <= 7; $i++ ) {
			SFLS_Release_Log::record(
				array(
					'version' => '3.0.' . $i,
					'action'  => 'upload',
					'result'  => 'created',
					'source'  => 'cli',
				)
			);
		}
		$this->assertSame( array( '3.0.7', '3.0.6', '3.0.5', '3.0.4' ), array_column( $this->events(), 'version' ) );
		$this->assertSame( 2000, SFLS_Release_Log::KEEP );
	}

	/**
	 * The screen: needs the license capability, shows events escaped, filters
	 * by product, links to the delivery log, and the product list shows the last five.
	 */
	public function test_screen(): void {
		$admin = new SFLS_Admin();
		$page  = new SFLS_Admin_Release_History( $admin );
		SFLS_Release_Log::record(
			array(
				'version' => '4.0.0',
				'action'  => 'upload',
				'result'  => 'refused',
				'source'  => 'api',
				'actor'   => '<script>alert(1)</script>',
				'message' => 'Nope',
			)
		);
		for ( $i = 1; $i <= 6; $i++ ) {
			SFLS_Release_Log::record(
				array(
					'version' => '4.1.' . $i,
					'action'  => 'upload',
					'result'  => 'created',
					'source'  => 'cli',
				)
			);
		}

		wp_set_current_user( $this->admin_user() );
		$_GET = array(
			'page'    => 'sfls-release-history',
			'product' => SFLS_Releases::PRO,
			'result'  => 'refused',
		);
		ob_start();
		$page->page();
		$html = (string) ob_get_clean();
		$_GET = array();
		$this->assertStringContainsString( '4.0.0', $html );
		$this->assertStringNotContainsString( '4.1.1', $html, 'The result filter applies.' );
		$this->assertStringNotContainsString( '<script>alert(1)</script>', $html );
		$this->assertStringContainsString( '&lt;script&gt;', $html );
		$this->assertStringContainsString( 'sfls-deliveries', $html, 'Links to the GitHub delivery log.' );

		ob_start();
		SFLS_Admin_Release_History::recent_panel( SFLS_Releases::PRO );
		$recent = (string) ob_get_clean();
		$this->assertSame( 5, substr_count( $recent, '<tr><td' ), 'Last five events.' );
		$this->assertStringContainsString( 'page=sfls-release-history&#038;product=subtleforms-pro', $recent );

		$low = $this->call( array( $page, 'page' ), array(), 0 );
		$this->assertSame( 'die', $low, 'Needs the license capability.' );
	}

	/**
	 * The menu lists Release history after Extensions.
	 */
	public function test_menu_entry(): void {
		global $submenu;
		wp_set_current_user( 1 );
		( new SFLS_Admin() )->menu();
		$slugs = array_column( (array) $submenu['sfls'], 2 );
		$this->assertSame( array_search( 'sfls-extensions', $slugs, true ) + 1, array_search( 'sfls-release-history', $slugs, true ) );
	}
}
