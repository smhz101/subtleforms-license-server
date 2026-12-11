<?php
/**
 * Release history: one row for every release action, successful or not.
 *
 * @package SFLS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Writes and reads the release event log. Never stores a token value.
 */
final class SFLS_Release_Log {

	const KEEP     = 2000;
	const PER_PAGE = 20;
	const RESULTS  = array( 'created', 'unchanged', 'refused', 'failed', 'published', 'yanked', 'deleted', 'edited' );

	/**
	 * Label of the deploy token behind the current API request (null = none).
	 *
	 * @var string|null
	 */
	private static ?string $token_label = null;

	/**
	 * While above zero, record() does nothing (an upload that publishes logs once).
	 *
	 * @var int
	 */
	private static int $quiet = 0;

	/**
	 * Refusals and failures that happened while quiet, for the caller to log.
	 *
	 * @var array[]
	 */
	private static array $held = array();

	/**
	 * Remember the deploy token label of this API request.
	 *
	 * @param string|null $label Label, or null to forget it.
	 */
	public static function token( ?string $label ): void {
		self::$token_label = $label;
	}

	/**
	 * Run a callback without logging the actions it triggers.
	 *
	 * @param callable $callback Callback.
	 * @return mixed
	 */
	public static function quietly( callable $callback ) {
		++self::$quiet;
		try {
			return $callback();
		} finally {
			--self::$quiet;
		}
	}

	/**
	 * Take the events held back by quietly().
	 *
	 * @return array[]
	 */
	public static function held(): array {
		$held       = self::$held;
		self::$held = array();
		return $held;
	}

	/**
	 * Source of an action that does not say where it came from.
	 */
	public static function default_source(): string {
		if ( null !== self::$token_label ) {
			return 'api';
		}
		return defined( 'WP_CLI' ) && WP_CLI ? 'cli' : 'upload';
	}

	/**
	 * Who did it: user display name, token label, CLI or GitHub.
	 *
	 * @param string $source api | upload | cli | github.
	 * @return array{id:int,label:string}
	 */
	public static function actor( string $source ): array {
		if ( 'github' === $source ) {
			return array(
				'id'    => 0,
				'label' => 'GitHub',
			);
		}
		if ( 'cli' === $source ) {
			return array(
				'id'    => 0,
				'label' => 'CLI',
			);
		}
		if ( 'api' === $source ) {
			return array(
				'id'    => 0,
				'label' => (string) self::$token_label,
			);
		}
		$user = wp_get_current_user();
		return array(
			'id'    => (int) $user->ID,
			'label' => $user->ID ? (string) $user->display_name : '',
		);
	}

	/**
	 * Record one event.
	 *
	 * @param array $event product, version, action, result, error_code, message, source, actor, actor_id, sha256, git_ref, size.
	 * @return int Row ID (0 when nothing was written).
	 */
	public static function record( array $event ): int {
		global $wpdb;
		if ( self::$quiet > 0 ) {
			// A failed step inside a quiet call (a publish that could not sign) is still worth a row.
			if ( in_array( $event['result'] ?? '', array( 'refused', 'failed' ), true ) ) {
				self::$held[] = $event;
			}
			return 0;
		}
		$source = isset( $event['source'] ) && '' !== $event['source'] ? (string) $event['source'] : self::default_source();
		$actor  = self::actor( $source );
		$row    = array(
			'created_at' => current_time( 'mysql', true ),
			'product'    => substr( (string) ( $event['product'] ?? SFLS_Releases::PRO ), 0, 64 ),
			'version'    => substr( (string) ( $event['version'] ?? '' ), 0, 40 ),
			'action'     => substr( (string) ( $event['action'] ?? '' ), 0, 20 ),
			'result'     => substr( (string) ( $event['result'] ?? '' ), 0, 20 ),
			'error_code' => substr( (string) ( $event['error_code'] ?? '' ), 0, 64 ),
			'message'    => substr( wp_strip_all_tags( (string) ( $event['message'] ?? '' ) ), 0, 500 ),
			'source'     => $source,
			'actor_id'   => (int) ( $event['actor_id'] ?? $actor['id'] ),
			'actor'      => substr( (string) ( $event['actor'] ?? $actor['label'] ), 0, 190 ),
			'sha256'     => substr( (string) ( $event['sha256'] ?? '' ), 0, 64 ),
			'git_ref'    => substr( (string) ( $event['git_ref'] ?? '' ), 0, 190 ),
			'size'       => max( 0, (int) ( $event['size'] ?? 0 ) ),
		);
		$table  = SFLS_DB::release_events();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		if ( ! $wpdb->insert( $table, $row ) ) {
			return 0;
		}
		$id = (int) $wpdb->insert_id;
		// Keep the newest events only.
		$keep = max( 1, (int) apply_filters( 'sfls_release_log_keep', self::KEEP ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$cut = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} ORDER BY id DESC LIMIT 1 OFFSET %d", $keep ) );
		if ( $cut > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE id <= %d", $cut ) );
		}
		return $id;
	}

	/**
	 * Record an event from a release row.
	 *
	 * @param array|null $release Release (null when it is gone).
	 * @param string     $action  Action.
	 * @param string     $result  Result.
	 * @param string     $message Message.
	 * @param array      $extra   More columns for record().
	 */
	public static function for_release( ?array $release, string $action, string $result, string $message = '', array $extra = array() ): int {
		return self::record(
			array_merge(
				array(
					'product' => $release ? (string) $release['product'] : SFLS_Releases::PRO,
					'version' => $release ? (string) $release['version'] : '',
					'action'  => $action,
					'result'  => $result,
					'message' => $message,
					'sha256'  => $release ? (string) $release['sha256'] : '',
					'git_ref' => $release ? (string) $release['git_ref'] : '',
					'size'    => $release ? (int) $release['size'] : 0,
				),
				$extra
			)
		);
	}

	/**
	 * Record a refusal or failure from a WP_Error.
	 *
	 * @param WP_Error $error  Error.
	 * @param string   $action Action.
	 * @param array    $extra  More columns for record().
	 */
	public static function for_error( WP_Error $error, string $action, array $extra = array() ): int {
		$data   = (array) $error->get_error_data();
		$status = (int) ( $data['status'] ?? 400 );
		return self::record(
			array_merge(
				array(
					'version'    => (string) ( $data['version'] ?? '' ),
					'action'     => $action,
					'result'     => $status >= 500 ? 'failed' : 'refused',
					'error_code' => (string) $error->get_error_code(),
					'message'    => $error->get_error_message(),
				),
				$extra
			)
		);
	}

	/**
	 * Events, newest first.
	 *
	 * @param array $filters product, result.
	 * @param int   $page    Page, from 1.
	 * @param int   $per     Rows per page.
	 * @return array{rows:array[],total:int,pages:int}
	 */
	public static function query( array $filters = array(), int $page = 1, int $per = self::PER_PAGE ): array {
		global $wpdb;
		$table = SFLS_DB::release_events();
		$where = array( '1=1' );
		$args  = array();
		$prod  = sanitize_key( (string) ( $filters['product'] ?? '' ) );
		if ( '' !== $prod ) {
			$where[] = 'product = %s';
			$args[]  = $prod;
		}
		$result = sanitize_key( (string) ( $filters['result'] ?? '' ) );
		if ( in_array( $result, self::RESULTS, true ) ) {
			$where[] = 'result = %s';
			$args[]  = $result;
		}
		$per   = max( 1, $per );
		$page  = max( 1, $page );
		$where = implode( ' AND ', $where );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		$total = (int) ( $args ? $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE {$where}", $args ) ) : $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ) );
		$rows  = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE {$where} ORDER BY id DESC LIMIT %d OFFSET %d", array_merge( $args, array( $per, ( $page - 1 ) * $per ) ) ),
			ARRAY_A
		);
		// phpcs:enable
		return array(
			'rows'  => (array) $rows,
			'total' => $total,
			'pages' => (int) max( 1, ceil( $total / $per ) ),
		);
	}
}
