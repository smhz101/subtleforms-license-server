<?php
/**
 * Database tables.
 *
 * @package SFLS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Creates and upgrades the license and activation tables.
 */
final class SFLS_DB {

	const SCHEMA_VERSION = '19';

	/**
	 * Licence IDs whose Agency seats were already more than the plan's 25
	 * when schema 10 ran. Shown to the admin.
	 */
	const AGENCY_OVER_LIMIT = 'sfls_agency_over_limit';

	/**
	 * Set once licenses were tied to the customer of the order that issued
	 * them (1.7.0).
	 */
	const OWNERS_MIGRATED = 'sfls_owners_migrated';

	/**
	 * Set once the old proxy switch became an address list (1.17.1).
	 */
	const PROXIES_MIGRATED = 'sfls_proxies_migrated';

	/**
	 * Set when the list was filled in from the old switch; the settings
	 * screen shows a notice until the list is saved.
	 */
	const PROXIES_FILLED = 'sfls_proxies_filled';

	/**
	 * Cloudflare's published ranges, copied on 2026-12-23 from
	 * https://www.cloudflare.com/ips-v4 and https://www.cloudflare.com/ips-v6.
	 * Never fetched at runtime.
	 */
	const CLOUDFLARE_RANGES = array(
		'173.245.48.0/20',
		'103.21.244.0/22',
		'103.22.200.0/22',
		'103.31.4.0/22',
		'141.101.64.0/18',
		'108.162.192.0/18',
		'190.93.240.0/20',
		'188.114.96.0/20',
		'197.234.240.0/22',
		'198.41.128.0/17',
		'162.158.0.0/15',
		'104.16.0.0/13',
		'104.24.0.0/14',
		'172.64.0.0/13',
		'131.0.72.0/22',
		'2400:cb00::/32',
		'2606:4700::/32',
		'2803:f800::/32',
		'2405:b500::/32',
		'2405:8100::/32',
		'2a06:98c0::/29',
		'2c0f:f248::/32',
	);

	/**
	 * Loopback and private ranges, trusted together with Cloudflare when the
	 * old switch was on.
	 */
	const PRIVATE_RANGES = array(
		'127.0.0.0/8',
		'::1/128',
		'10.0.0.0/8',
		'172.16.0.0/12',
		'192.168.0.0/16',
		'fc00::/7',
	);

	/**
	 * Licenses table name.
	 */
	public static function licenses(): string {
		global $wpdb;
		return $wpdb->prefix . 'sfls_licenses';
	}

	/**
	 * Activations table name.
	 */
	public static function activations(): string {
		global $wpdb;
		return $wpdb->prefix . 'sfls_activations';
	}

	/**
	 * Activation log table name.
	 */
	public static function activation_log(): string {
		global $wpdb;
		return $wpdb->prefix . 'sfls_activation_log';
	}

	/**
	 * Used download tokens table name.
	 */
	public static function download_tokens(): string {
		global $wpdb;
		return $wpdb->prefix . 'sfls_download_tokens';
	}

	/**
	 * Processed Paddle webhook events table name.
	 */
	public static function paddle_events(): string {
		global $wpdb;
		return $wpdb->prefix . 'sfls_paddle_events';
	}

	/**
	 * Pro releases table name (1.6.0).
	 */
	public static function releases(): string {
		global $wpdb;
		return $wpdb->prefix . 'sfls_releases';
	}

	/**
	 * GitHub webhook deliveries table name (1.6.0).
	 */
	public static function github_deliveries(): string {
		global $wpdb;
		return $wpdb->prefix . 'sfls_github_deliveries';
	}

	/**
	 * Release history: one row per release action (schema 19).
	 */
	public static function release_events(): string {
		global $wpdb;
		return $wpdb->prefix . 'sfls_release_events';
	}

	/**
	 * Branding of each license (1.8.0).
	 */
	public static function branding(): string {
		global $wpdb;
		return $wpdb->prefix . 'sfls_branding';
	}

	/**
	 * Branding revisions, the newest ten per license (1.8.0).
	 */
	public static function branding_revisions(): string {
		global $wpdb;
		return $wpdb->prefix . 'sfls_branding_revisions';
	}

	/**
	 * Client sites that fetched the branding (1.8.0).
	 */
	public static function branding_sites(): string {
		global $wpdb;
		return $wpdb->prefix . 'sfls_branding_sites';
	}

	/**
	 * Admin audit log table name (schema 13).
	 */
	public static function audit_log(): string {
		global $wpdb;
		return $wpdb->prefix . 'sfls_audit_log';
	}

	/**
	 * Saved reports (schema 14).
	 */
	public static function reports(): string {
		global $wpdb;
		return $wpdb->prefix . 'sfls_reports';
	}

	/**
	 * Rate limit counters, one row per bucket (schema 8).
	 */
	public static function rate_limits(): string {
		global $wpdb;
		return $wpdb->prefix . 'sfls_rate_limits';
	}

	/**
	 * Extension catalog table (schema 15).
	 */
	public static function extensions(): string {
		global $wpdb;
		return $wpdb->prefix . 'sfls_extensions';
	}

	/**
	 * Create or upgrade the tables and the private release folder.
	 */
	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset  = $wpdb->get_charset_collate();
		$licenses = self::licenses();
		$acts     = self::activations();
		$log      = self::activation_log();
		$tokens   = self::download_tokens();
		$events   = self::paddle_events();
		$releases = self::releases();
		$hooks    = self::github_deliveries();
		$brand    = self::branding();
		$brev     = self::branding_revisions();
		$bsites   = self::branding_sites();
		$rates    = self::rate_limits();
		$audit    = self::audit_log();
		$reports  = self::reports();
		$exts     = self::extensions();
		$revents  = self::release_events();

		dbDelta(
			"CREATE TABLE {$licenses} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  license_key varchar(64) NOT NULL,
  plan varchar(32) NOT NULL DEFAULT 'pro',
  status varchar(20) NOT NULL DEFAULT 'active',
  sites_allowed int(11) NOT NULL DEFAULT 1,
  customer_email varchar(190) NOT NULL DEFAULT '',
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  order_id bigint(20) unsigned NOT NULL DEFAULT 0,
  product_id bigint(20) unsigned NOT NULL DEFAULT 0,
  notes text NULL,
  reminders text NULL,
  expires_at datetime NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  billing varchar(20) NOT NULL DEFAULT '',
  billing_status varchar(20) NOT NULL DEFAULT '',
  renews_at datetime NULL,
  cancels_at datetime NULL,
  billing_amount varchar(32) NOT NULL DEFAULT '',
  billing_currency varchar(3) NOT NULL DEFAULT '',
  paddle_customer_id varchar(64) NOT NULL DEFAULT '',
  paddle_subscription_id varchar(64) NOT NULL DEFAULT '',
  paddle_price_id varchar(64) NOT NULL DEFAULT '',
  paddle_transaction_id varchar(64) NOT NULL DEFAULT '',
  checkout_token_hash varchar(64) NOT NULL DEFAULT '',
  billing_synced_at datetime NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY license_key (license_key),
  KEY customer_email (customer_email),
  KEY order_id (order_id),
  KEY status (status),
  KEY expires_at (expires_at),
  KEY created_at (created_at),
  KEY plan (plan),
  KEY user_id (user_id),
  KEY paddle_subscription_id (paddle_subscription_id),
  KEY paddle_transaction_id (paddle_transaction_id)
) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$acts} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  license_id bigint(20) unsigned NOT NULL,
  domain varchar(190) NOT NULL,
  is_local tinyint(1) NOT NULL DEFAULT 0,
  plugin_version varchar(20) NOT NULL DEFAULT '',
  activated_at datetime NOT NULL,
  last_seen_at datetime NOT NULL,
  legacy tinyint(1) NOT NULL DEFAULT 0,
  legacy_joined_by varchar(190) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  UNIQUE KEY license_domain (license_id,domain),
  KEY license_id (license_id),
  KEY last_seen_at (last_seen_at)
) {$charset};"
		);

		// Schema 3 (1.3.0): who activated or deactivated which site, from where.
		dbDelta(
			"CREATE TABLE {$log} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  license_id bigint(20) unsigned NOT NULL,
  domain varchar(190) NOT NULL,
  event varchar(20) NOT NULL,
  source varchar(20) NOT NULL DEFAULT '',
  ip varchar(45) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY license_id (license_id),
  KEY created_at (created_at)
) {$charset};"
		);

		// Schema 3 (1.3.0): signed download links that were already used.
		dbDelta(
			"CREATE TABLE {$tokens} (
  token char(32) NOT NULL,
  used_at datetime NOT NULL,
  PRIMARY KEY  (token),
  KEY used_at (used_at)
) {$charset};"
		);

		// Schema 4 (1.4.0): Paddle webhook events already handled (idempotency).
		dbDelta(
			"CREATE TABLE {$events} (
  event_id varchar(64) NOT NULL,
  event_type varchar(64) NOT NULL DEFAULT '',
  occurred_at datetime NULL,
  received_at datetime NOT NULL,
  status varchar(20) NOT NULL DEFAULT '',
  license_id bigint(20) unsigned NOT NULL DEFAULT 0,
  note text NULL,
  PRIMARY KEY  (event_id),
  KEY received_at (received_at)
) {$charset};"
		);

		// Schema 5 (1.6.0): every Pro release, with its channel, status and package.
		dbDelta(
			"CREATE TABLE {$releases} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  product varchar(64) NOT NULL DEFAULT 'subtleforms-pro',
  version varchar(40) NOT NULL,
  channel varchar(10) NOT NULL DEFAULT 'stable',
  status varchar(10) NOT NULL DEFAULT 'draft',
  file varchar(190) NOT NULL DEFAULT '',
  size bigint(20) unsigned NOT NULL DEFAULT 0,
  sha256 char(64) NOT NULL DEFAULT '',
  requires varchar(20) NOT NULL DEFAULT '',
  tested varchar(20) NOT NULL DEFAULT '',
  requires_php varchar(20) NOT NULL DEFAULT '',
  requires_free varchar(20) NULL,
  requires_pro varchar(20) NULL,
  changelog text NULL,
  source varchar(10) NOT NULL DEFAULT 'upload',
  git_ref varchar(190) NOT NULL DEFAULT '',
  git_commit varchar(64) NOT NULL DEFAULT '',
  notes text NULL,
  yank_reason varchar(255) NOT NULL DEFAULT '',
  package_sig varchar(128) NOT NULL DEFAULT '',
  replaced_files text NULL,
  downloads bigint(20) unsigned NOT NULL DEFAULT 0,
  released_at datetime NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY product_version (product,version),
  KEY product_status (product,status),
  KEY status (status)
) {$charset};"
		);

		// Schema 5 (1.6.0): GitHub webhook deliveries, kept so they can be retried.
		dbDelta(
			"CREATE TABLE {$hooks} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  delivery_id varchar(64) NOT NULL DEFAULT '',
  event varchar(40) NOT NULL DEFAULT '',
  action varchar(40) NOT NULL DEFAULT '',
  tag varchar(100) NOT NULL DEFAULT '',
  result varchar(20) NOT NULL DEFAULT '',
  message text NULL,
  release_version varchar(40) NOT NULL DEFAULT '',
  payload longtext NULL,
  received_at datetime NOT NULL,
  processed_at datetime NULL,
  PRIMARY KEY  (id),
  KEY delivery_id (delivery_id),
  KEY received_at (received_at)
) {$charset};"
		);

		// Schema 7 (1.8.0): white-label branding per license, its last ten
		// revisions and the client sites that fetched it. Existing sites get
		// the tables on the next load (maybe_upgrade), nothing needs copying.
		dbDelta(
			"CREATE TABLE {$brand} (
  license_id bigint(20) unsigned NOT NULL,
  version int(11) unsigned NOT NULL DEFAULT 0,
  enabled tinyint(1) NOT NULL DEFAULT 0,
  profile longtext NULL,
  logo_file varchar(190) NOT NULL DEFAULT '',
  updated_at datetime NOT NULL,
  updated_by bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (license_id)
) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$brev} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  license_id bigint(20) unsigned NOT NULL,
  version int(11) unsigned NOT NULL DEFAULT 0,
  enabled tinyint(1) NOT NULL DEFAULT 0,
  profile longtext NULL,
  logo_file varchar(190) NOT NULL DEFAULT '',
  action varchar(20) NOT NULL DEFAULT 'save',
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY license_id (license_id)
) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$bsites} (
  license_id bigint(20) unsigned NOT NULL,
  domain varchar(190) NOT NULL,
  site_url varchar(255) NOT NULL DEFAULT '',
  version int(11) unsigned NOT NULL DEFAULT 0,
  fetched_at datetime NOT NULL,
  PRIMARY KEY  (license_id,domain)
) {$charset};"
		);

		// Schema 8: atomic rate limit counters. Licenses got indexes on status
		// and expires_at.
		dbDelta(
			"CREATE TABLE {$rates} (
  bucket char(32) NOT NULL,
  window_start int(11) unsigned NOT NULL DEFAULT 0,
  hits int(11) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (bucket),
  KEY window_start (window_start)
) {$charset};"
		);

		// Schema 13 (1.11.0): admin audit log. Additive only.
		dbDelta(
			"CREATE TABLE {$audit} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created_at datetime NOT NULL,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  license_id bigint(20) unsigned NOT NULL DEFAULT 0,
  field varchar(40) NOT NULL DEFAULT '',
  old_value text NULL,
  new_value text NULL,
  context varchar(40) NOT NULL DEFAULT 'admin',
  PRIMARY KEY  (id),
  KEY license_id (license_id),
  KEY created_at (created_at)
) {$charset};"
		);

		// Schema 14 (1.13.0): saved custom reports. Additive only (the new
		// licence and activation indexes are in their CREATE TABLE above).
		dbDelta(
			"CREATE TABLE {$reports} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(190) NOT NULL DEFAULT '',
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  shared tinyint(1) NOT NULL DEFAULT 0,
  definition longtext NULL,
  schedule varchar(20) NOT NULL DEFAULT '',
  recipients text NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY user_id (user_id)
) {$charset};"
		);

		// Schema 15 (1.15.0): the extension catalog. Additive only.
		dbDelta(
			"CREATE TABLE {$exts} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  slug varchar(64) NOT NULL,
  title varchar(190) NOT NULL DEFAULT '',
  description text NULL,
  category varchar(20) NOT NULL DEFAULT 'integrations',
  min_plan varchar(20) NOT NULL DEFAULT 'pro',
  plans varchar(190) NULL,
  icon varchar(40) NOT NULL DEFAULT '',
  image_id bigint(20) unsigned NULL,
  docs_url varchar(255) NOT NULL DEFAULT '',
  status varchar(20) NOT NULL DEFAULT 'draft',
  sort int(11) NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY slug (slug),
  KEY status (status)
) {$charset};"
		);

		// Schema 19: release history, every release action with its result. Additive only.
		dbDelta(
			"CREATE TABLE {$revents} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created_at datetime NOT NULL,
  product varchar(64) NOT NULL DEFAULT '',
  version varchar(40) NOT NULL DEFAULT '',
  action varchar(20) NOT NULL DEFAULT '',
  result varchar(20) NOT NULL DEFAULT '',
  error_code varchar(64) NOT NULL DEFAULT '',
  message varchar(500) NOT NULL DEFAULT '',
  source varchar(20) NOT NULL DEFAULT '',
  actor_id bigint(20) unsigned NOT NULL DEFAULT 0,
  actor varchar(190) NOT NULL DEFAULT '',
  sha256 varchar(64) NOT NULL DEFAULT '',
  git_ref varchar(190) NOT NULL DEFAULT '',
  size bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY product (product,id),
  KEY result (result,id)
) {$charset};"
		);

		self::backfill_billing();

		// Schema 9: package signatures moved from an option into releases.package_sig.
		SFLS_Signing::migrate_to_column();

		// Schema 10: Agency licences issued unlimited (0 seats) get the plan's seats.
		// Only when crossing the boundary: install() also runs on every activation, and
		// an admin may have set an Agency licence to 0 (unlimited) on purpose since.
		$previous = (string) get_option( 'sfls_schema_version', '' );
		if ( '' !== $previous && version_compare( $previous, '10', '<' ) ) {
			self::migrate_agency_seats();
		}

		// Schema 11: a host-only activation that exists now is a legacy row, decided
		// once here and never from the version a site reports later. Only when
		// crossing the boundary, so a host-only row added after the deploy stays a
		// current root site with a seat of its own.
		if ( '' !== $previous && version_compare( $previous, '11', '<' ) ) {
			self::mark_legacy_activations();
		}

		// Schema 12 (1.10.0): free trials were removed. Drop their tables, columns and settings.
		if ( version_compare( $previous, '12', '<' ) ) {
			self::remove_trials();
		}

		// Schema 15: releases are per product. dbDelta added the product column (existing
		// rows take the default, subtleforms-pro) and the (product, version) key; the old
		// key on version alone would stop two products from sharing a version number.
		self::drop_old_version_key();

		// Schema 17 (1.15.0): each extension lists the plans that include it. dbDelta added
		// the column; rows without a list take every plan ranked at or above their min_plan.
		self::migrate_extension_plans();

		// Schema 18 (1.15.0): extensions get an optional image (an attachment ID). dbDelta added
		// the nullable column; existing rows stay without an image.

		update_option( 'sfls_schema_version', self::SCHEMA_VERSION );

		// Private folder for release packages.
		$dir = SFLS_Releases::dir();
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		if ( ! file_exists( $dir . '/.htaccess' ) || str_contains( (string) file_get_contents( $dir . '/.htaccess' ), 'Deny from all' ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			file_put_contents( $dir . '/.htaccess', "Require all denied\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		if ( ! file_exists( $dir . '/index.php' ) ) {
			file_put_contents( $dir . '/index.php', "<?php\n// Silence.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}

		// Schema 5 (1.6.0): move the releases out of the two options.
		SFLS_Releases::migrate_from_options();
	}

	/**
	 * Schema 15: drop the unique key on releases.version, which the
	 * (product, version) key replaces. Does nothing when it is gone.
	 */
	public static function drop_old_version_key(): void {
		global $wpdb;
		$table = self::releases();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$has_new = $wpdb->get_var( "SHOW INDEX FROM {$table} WHERE Key_name = 'product_version'" );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$has_old = $wpdb->get_var( "SHOW INDEX FROM {$table} WHERE Key_name = 'version'" );
		if ( $has_new && $has_old ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query( "ALTER TABLE {$table} DROP INDEX version" );
		}
	}

	/**
	 * Schema 10: an Agency licence with 0 sites (unlimited) gets 25 seats, or
	 * its active domain count when that is more. A licence that already uses
	 * more than 25 keeps its count, gets a line in the activity log and is
	 * listed in AGENCY_OVER_LIMIT. Returns the IDs listed. install() calls it
	 * only when the stored schema version is below 10.
	 *
	 * @return int[]
	 */
	public static function migrate_agency_seats(): array {
		global $wpdb;
		$licenses = self::licenses();
		$acts     = self::activations();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT l.id, COUNT(a.id) AS domains FROM {$licenses} l LEFT JOIN {$acts} a ON a.license_id = l.id WHERE l.plan = %s AND l.sites_allowed = %d GROUP BY l.id", 'agency', 0 ), ARRAY_A );
		$over = array();
		foreach ( $rows as $row ) {
			$id      = (int) $row['id'];
			$domains = (int) $row['domains'];
			$wpdb->update( $licenses, array( 'sites_allowed' => max( 25, $domains ) ), array( 'id' => $id ) );
			if ( $domains > 25 ) {
				$over[] = $id;
				SFLS_Licenses::log( $id, '', 'over_limit', 'schema' );
			}
		}
		// phpcs:enable
		if ( $over ) {
			update_option( self::AGENCY_OVER_LIMIT, $over, false );
		}
		return $over;
	}

	/**
	 * Schema 11: mark every host-only activation (no path) as a legacy row.
	 * install() calls it only when the stored schema version is below 11.
	 * Returns how many rows were marked.
	 */
	public static function mark_legacy_activations(): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->query( $wpdb->prepare( 'UPDATE %i SET legacy = 1 WHERE domain NOT LIKE %s', self::activations(), '%/%' ) );
	}

	/**
	 * Schema 12 (1.10.0): remove what free trials left behind. Drops the claims
	 * and codes tables and the trial columns of the licenses table (only when
	 * they exist), strips trial_days and trial_price_id from every Paddle plan
	 * and the trial-only keys from the settings. Safe to run again.
	 */
	public static function remove_trials(): void {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}sfls_trial_claims" );
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}sfls_trial_codes" );
		$table = self::licenses();
		foreach ( array( 'trial', 'trial_started_at', 'trial_ends_at' ) as $column ) {
			if ( $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM {$table} LIKE %s", $column ) ) ) {
				$wpdb->query( "ALTER TABLE {$table} DROP COLUMN {$column}" );
			}
		}
		// phpcs:enable

		$paddle = get_option( 'sfls_paddle' );
		if ( is_array( $paddle ) && is_array( $paddle['plans'] ?? null ) ) {
			foreach ( $paddle['plans'] as $plan => $row ) {
				if ( is_array( $row ) ) {
					unset( $row['trial_days'], $row['trial_price_id'] );
					$paddle['plans'][ $plan ] = $row;
				}
			}
			update_option( 'sfls_paddle', $paddle, false );
		}
		$settings = get_option( SFLS_Settings::OPTION );
		if ( is_array( $settings ) ) {
			foreach ( array( 'trial_notice', 'trial_verify', 'block_disposable', 'disposable_extra' ) as $key ) {
				unset( $settings[ $key ] );
			}
			update_option( SFLS_Settings::OPTION, $settings );
		}
		delete_option( 'sfls_paddle_rejected' );
	}

	/**
	 * Schema 4: licenses issued before 1.4.0 get their billing source:
	 * woocommerce when an order issued them, manual otherwise.
	 */
	private static function backfill_billing(): void {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( "UPDATE {$wpdb->prefix}sfls_licenses SET billing = 'woocommerce' WHERE billing = '' AND order_id > 0" );
		$wpdb->query( "UPDATE {$wpdb->prefix}sfls_licenses SET billing = 'manual' WHERE billing = ''" );
		// phpcs:enable
	}

	/**
	 * One-time data migrations that need WooCommerce (run on init).
	 */
	public static function run_migrations(): void {
		if ( ! get_option( self::OWNERS_MIGRATED ) ) {
			self::migrate_owners();
		}
		if ( ! get_option( self::PROXIES_MIGRATED ) ) {
			self::migrate_trusted_proxies();
		}
		if ( ! get_option( SFLS_Releases::PRIVATE_NAMES_OPTION ) ) {
			SFLS_Releases::make_names_private();
		}
	}

	/**
	 * 1.17.1: the old trusted_proxy switch becomes a list of addresses.
	 * Switch off or missing: empty list. Switch on and no list yet:
	 * Cloudflare's ranges plus loopback and private ranges, and a notice
	 * flag. The old key is removed. A second run changes nothing.
	 */
	public static function migrate_trusted_proxies(): void {
		$settings = get_option( SFLS_Settings::OPTION );
		if ( is_array( $settings ) && array_key_exists( 'trusted_proxy', $settings ) ) {
			if ( ! empty( $settings['trusted_proxy'] ) && '' === trim( (string) ( $settings['trusted_proxies'] ?? '' ) ) ) {
				$settings['trusted_proxies'] = implode( "\n", array_merge( self::CLOUDFLARE_RANGES, self::PRIVATE_RANGES ) );
				update_option( self::PROXIES_FILLED, gmdate( 'c' ), false );
			}
			unset( $settings['trusted_proxy'] );
			update_option( SFLS_Settings::OPTION, $settings );
		}
		update_option( self::PROXIES_MIGRATED, gmdate( 'c' ), true );
	}

	/**
	 * Schema 6 (1.7.0): a license belongs to the customer account of the
	 * order that issued it, never to an account found by email. Licenses
	 * from guest orders become unclaimed (user_id 0) until their buyer
	 * confirms the address or uses the signed guest link. Licenses without
	 * an order (Paddle, manual) and licenses whose order is gone keep their
	 * owner. Only user_id changes, so entitlement dates stay as they are.
	 * Returns how many licenses changed owner.
	 */
	public static function migrate_owners(): int {
		global $wpdb;
		if ( ! function_exists( 'wc_get_order' ) ) {
			return 0;
		}
		$changed = 0;
		$last    = 0;
		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, order_id, user_id FROM {$wpdb->prefix}sfls_licenses WHERE order_id > 0 AND id > %d ORDER BY id ASC LIMIT 200", $last ), ARRAY_A );
			foreach ( $rows as $row ) {
				$last  = (int) $row['id'];
				$order = wc_get_order( (int) $row['order_id'] );
				if ( ! $order instanceof WC_Order ) {
					continue;
				}
				$customer = (int) $order->get_customer_id();
				if ( $customer !== (int) $row['user_id'] ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
					$wpdb->update( self::licenses(), array( 'user_id' => $customer ), array( 'id' => (int) $row['id'] ) );
					++$changed;
				}
			}
		} while ( count( $rows ) === 200 );
		update_option( self::OWNERS_MIGRATED, gmdate( 'c' ), true );
		return $changed;
	}

	/**
	 * Delete activation log entries (they hold IP addresses) and handled
	 * Paddle webhook events (they hold payload notes) older than the
	 * retention setting. Runs daily; 0 days keeps everything. Returns how
	 * many rows were deleted.
	 */
	public static function prune(): int {
		global $wpdb;
		$counters = self::prune_counters() + SFLS_Licenses::prune_legacy_rows(); // Not activity history: always pruned.
		$days     = SFLS_Settings::retention_days();
		if ( $days <= 0 ) {
			return $counters;
		}
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$log    = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}sfls_activation_log WHERE created_at < %s", $cutoff ) );
		$events = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}sfls_paddle_events WHERE received_at < %s", $cutoff ) );
		$audit  = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}sfls_audit_log WHERE created_at < %s", $cutoff ) );
		// phpcs:enable
		return $log + $events + $audit + $counters;
	}

	/**
	 * Delete rate limit counters whose window ended more than a day ago.
	 * Returns how many rows were deleted.
	 */
	public static function prune_counters(): int {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rates = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}sfls_rate_limits WHERE window_start < %d", time() - DAY_IN_SECONDS ) );
		// phpcs:enable
		return $rates;
	}

	/**
	 * User meta the plugin writes on accounts.
	 */
	const USER_META = array( '_sfls_claim', '_sfls_claim_sent', '_sfls_paddle_customer_id', '_sfls_paddle_customer_email' );

	/**
	 * Uninstall: remove the user meta the plugin wrote and the order lock
	 * options that requests which crashed left behind.
	 */
	public static function remove_leftovers(): void {
		global $wpdb;
		foreach ( self::USER_META as $key ) {
			delete_metadata( 'user', 0, $key, '', true );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'sfls\\_issue\\_lock\\_%' OR option_name LIKE 'sfls\\_paddle\\_lock\\_%'" );
		wp_cache_delete( 'alloptions', 'options' );
	}

	/**
	 * Fill `plans` of extensions that have none yet (NULL) from min_plan. Safe to
	 * run again: a row with a list, even an empty one, is never touched.
	 */
	public static function migrate_extension_plans(): void {
		global $wpdb;
		$table = self::extensions();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = (array) $wpdb->get_results( "SELECT id, min_plan FROM {$table} WHERE plans IS NULL", ARRAY_A );
		foreach ( $rows as $row ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update( $table, array( 'plans' => implode( ',', SFLS_Extensions::plans_from( (string) $row['min_plan'] ) ) ), array( 'id' => (int) $row['id'] ) );
		}
		if ( $rows ) {
			SFLS_Extensions::forget_catalog_cache();
		}
	}

	/**
	 * Run the installer when the schema changed, and ask for a rewrite flush
	 * when the plugin version changed.
	 */
	public static function maybe_upgrade(): void {
		if ( get_option( 'sfls_schema_version' ) !== self::SCHEMA_VERSION ) {
			self::install();
			// A new schema can come with new My Account endpoints (Branding, 1.8.0).
			update_option( 'sfls_flush_rewrite', 1 );
		}
		if ( get_option( 'sfls_version' ) !== SFLS_VERSION ) {
			$previous = (string) get_option( 'sfls_version', '' );
			if ( '' !== $previous && version_compare( $previous, '1.5.0', '<' ) ) {
				SFLS_Settings::migrate_150();
			}
			if ( '' !== $previous && version_compare( $previous, '1.17.1', '<' ) ) {
				SFLS_Secrets::upgrade_1171(); // Seals the stored secrets when SFLS_SECRETS_KEY is set; the init sweep covers a key added later.
			}
			update_option( 'sfls_version', SFLS_VERSION );
			update_option( 'sfls_flush_rewrite', 1 );
			SFLS_Settings::maybe_default_support_email();
		}
	}
}
