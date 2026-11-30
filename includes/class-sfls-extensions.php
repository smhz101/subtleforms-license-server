<?php
/**
 * Extension catalog: the extensions the license server distributes, which
 * plan includes each one, and what a license may download.
 *
 * An extension is a product of the releases table (see SFLS_Releases). It is
 * entitled by plan: a license may use every published extension whose plans
 * list holds the plan of the license. min_plan is only kept in step (the
 * lowest listed plan) for the public catalog and a rollback.
 *
 * @package SFLS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Catalog table access, entitlement and the public catalog.
 */
final class SFLS_Extensions {

	const CATEGORIES = array( 'payments', 'integrations', 'fields', 'entries', 'site' );
	const STATUSES   = array( 'draft', 'published' );

	/**
	 * Transient that holds the public catalog (without its signature).
	 */
	const CACHE_KEY = 'sfls_extension_catalog';
	const CACHE_TTL = 5 * MINUTE_IN_SECONDS;

	/**
	 * Columns an admin may set.
	 */
	const FIELDS = array( 'title', 'description', 'category', 'min_plan', 'plans', 'icon', 'image_id', 'docs_url', 'status', 'sort' );

	/**
	 * Image size of the catalog image, and the rules for the picture.
	 */
	const IMAGE_SIZE  = 'sfls-extension';
	const IMAGE_MIMES = array( 'image/png', 'image/jpeg', 'image/webp' );
	const IMAGE_MIN   = 256;

	/**
	 * Whether a string is a usable extension slug (not Pro itself).
	 *
	 * @param string $slug Slug.
	 */
	public static function valid_slug( string $slug ): bool {
		return SFLS_Releases::PRO !== $slug && strlen( $slug ) <= 64 && (bool) preg_match( '/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug );
	}

	/**
	 * One catalog entry by slug (any status), or null.
	 *
	 * @param string $slug Slug.
	 */
	public static function get( string $slug ): ?array {
		global $wpdb;
		if ( ! self::valid_slug( $slug ) ) {
			return null;
		}
		$table = SFLS_DB::extensions();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE slug = %s", $slug ), ARRAY_A );
		return $row ? self::normalize( $row ) : null;
	}

	/**
	 * Every catalog entry, or only the published ones, in catalog order.
	 *
	 * @param bool $published_only Leave out drafts.
	 * @return array[]
	 */
	public static function all( bool $published_only = false ): array {
		global $wpdb;
		$table = SFLS_DB::extensions();
		$where = $published_only ? "WHERE status = 'published'" : '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = (array) $wpdb->get_results( "SELECT * FROM {$table} {$where} ORDER BY sort ASC, slug ASC", ARRAY_A );
		return array_map( array( self::class, 'normalize' ), $rows );
	}

	/**
	 * Cast the numeric columns.
	 *
	 * @param array $row Row.
	 */
	private static function normalize( array $row ): array {
		$row['id']          = (int) $row['id'];
		$row['sort']        = (int) $row['sort'];
		$row['image_id']    = isset( $row['image_id'] ) && (int) $row['image_id'] > 0 ? (int) $row['image_id'] : null;
		$row['description'] = (string) $row['description'];
		$row['plans']       = array_values( array_filter( explode( ',', (string) ( $row['plans'] ?? '' ) ) ) );
		return $row;
	}

	/**
	 * The plans ranked at or above a plan, smallest first (none when it is unknown).
	 *
	 * @param string $plan Plan slug.
	 * @return string[]
	 */
	public static function plans_from( string $plan ): array {
		$rank = SFLS_Plans::rank( $plan );
		return $rank < 0 ? array() : array_values( array_filter( array_keys( SFLS_Plans::all() ), static fn( $slug ) => SFLS_Plans::rank( $slug ) >= $rank ) );
	}

	/**
	 * Clean and check a set of fields. Only the fields that are present are
	 * returned, so an update changes only what it names.
	 *
	 * @param array $values Raw values, keyed by column (dashes allowed).
	 * @return array|WP_Error
	 */
	private static function clean( array $values ) {
		$values = array_combine( array_map( static fn( $k ) => str_replace( '-', '_', (string) $k ), array_keys( $values ) ), array_values( $values ) );
		$out    = array();
		foreach ( self::FIELDS as $field ) {
			if ( ! array_key_exists( $field, $values ) ) {
				continue;
			}
			$value = $values[ $field ];
			switch ( $field ) {
				case 'title':
					$value = substr( sanitize_text_field( (string) $value ), 0, 190 );
					break;
				case 'description':
					$value = sanitize_textarea_field( (string) $value );
					break;
				case 'category':
					$value = sanitize_key( (string) $value );
					if ( ! in_array( $value, self::CATEGORIES, true ) ) {
						return new WP_Error( 'invalid_category', 'category must be one of: ' . implode( ', ', self::CATEGORIES ) . '.' );
					}
					break;
				case 'min_plan':
					$value = sanitize_key( (string) $value );
					if ( null === SFLS_Plans::get( $value ) ) {
						return new WP_Error( 'invalid_min_plan', 'min-plan must be one of: ' . implode( ', ', array_keys( SFLS_Plans::all() ) ) . '.' );
					}
					if ( ! array_key_exists( 'plans', $values ) ) {
						// The old flag: every plan from that one up.
						$out['plans'] = implode( ',', self::plans_from( $value ) );
					}
					break;
				case 'plans':
					$items = is_array( $value ) ? $value : explode( ',', (string) $value );
					$items = array_values( array_unique( array_filter( array_map( 'sanitize_key', array_map( 'strval', $items ) ) ) ) );
					foreach ( $items as $plan ) {
						if ( null === SFLS_Plans::get( $plan ) ) {
							return new WP_Error( 'invalid_plans', 'plans must be a list of: ' . implode( ', ', array_keys( SFLS_Plans::all() ) ) . '.' );
						}
					}
					usort( $items, static fn( $a, $b ) => SFLS_Plans::rank( $a ) <=> SFLS_Plans::rank( $b ) );
					$value = implode( ',', $items );
					if ( $items ) {
						$out['min_plan'] = $items[0];
					}
					break;
				case 'icon':
					$value = substr( (string) preg_replace( '/[^a-z0-9\-]/', '', strtolower( (string) $value ) ), 0, 40 );
					break;
				case 'image_id':
					$value = self::clean_image( $value );
					if ( is_wp_error( $value ) ) {
						return $value;
					}
					break;
				case 'docs_url':
					$value = '' === (string) $value ? '' : substr( esc_url_raw( (string) $value, array( 'https', 'http' ) ), 0, 255 );
					break;
				case 'status':
					$value = sanitize_key( (string) $value );
					if ( ! in_array( $value, self::STATUSES, true ) ) {
						return new WP_Error( 'invalid_status', 'status must be draft or published.' );
					}
					break;
				case 'sort':
					$value = (int) $value;
					break;
			}
			$out[ $field ] = $value;
		}
		return $out;
	}

	/**
	 * Check an image attachment. Zero or an empty value removes the image.
	 * The file itself is read, so the attachment record is not trusted: it
	 * must be a PNG, JPG or WebP (never SVG), at least 256 px, nearly square.
	 *
	 * @param mixed $value Attachment ID.
	 * @return int|null|WP_Error ID, or null to clear.
	 */
	private static function clean_image( $value ) {
		if ( null === $value || '' === $value || 0 === $value || '0' === $value ) {
			return null;
		}
		if ( ! is_int( $value ) && ! ( is_string( $value ) && ctype_digit( $value ) ) ) {
			return new WP_Error( 'invalid_image', 'The image must be an attachment ID.' );
		}
		$id   = (int) $value;
		$file = 'attachment' === get_post_type( $id ) ? get_attached_file( $id ) : false;
		$info = $file && is_file( $file ) ? wp_getimagesize( $file ) : false;
		if ( ! $info || ! in_array( (string) ( $info['mime'] ?? '' ), self::IMAGE_MIMES, true ) || ! in_array( get_post_mime_type( $id ), self::IMAGE_MIMES, true ) ) {
			return new WP_Error( 'invalid_image', 'The image must be a PNG, JPG or WebP file from the media library. SVG is not allowed.' );
		}
		[ $w, $h ] = array( (int) $info[0], (int) $info[1] );
		if ( $w < self::IMAGE_MIN || $h < self::IMAGE_MIN ) {
			return new WP_Error( 'image_too_small', sprintf( 'The image is %1$d by %2$d px. It must be at least %3$d by %3$d px.', $w, $h, self::IMAGE_MIN ) );
		}
		$ratio = $w / $h;
		if ( $ratio < 0.9 || $ratio > 1.1 ) {
			return new WP_Error( 'image_not_square', sprintf( 'The image is %1$d by %2$d px. It must be square or close to it.', $w, $h ) );
		}
		$meta = wp_get_attachment_metadata( $id );
		if ( empty( $meta['sizes'][ self::IMAGE_SIZE ] ) ) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
			wp_update_image_subsizes( $id );
		}
		return $id;
	}

	/**
	 * The https URL of the 512 px version of an extension image, or '' when
	 * the extension has none (or the file is gone).
	 *
	 * @param array $entry Catalog entry.
	 */
	public static function image_url( array $entry ): string {
		if ( empty( $entry['image_id'] ) ) {
			return '';
		}
		$src = wp_get_attachment_image_src( (int) $entry['image_id'], self::IMAGE_SIZE );
		return $src ? set_url_scheme( (string) $src[0], 'https' ) : '';
	}

	/**
	 * Add an extension (a draft unless the values say otherwise).
	 *
	 * @param string $slug   Extension slug, such as google-sheets.
	 * @param array  $values title, description, category, plans (or min_plan), icon, image_id, docs_url, sort.
	 * @return array|WP_Error The new entry.
	 */
	public static function create( string $slug, array $values ) {
		global $wpdb;
		if ( ! self::valid_slug( $slug ) ) {
			return new WP_Error( 'invalid_slug', 'The slug must be lowercase letters, numbers and dashes (and not subtleforms-pro).' );
		}
		if ( self::get( $slug ) ) {
			return new WP_Error( 'exists', sprintf( 'Extension %s already exists.', $slug ) );
		}
		$values = array_merge(
			array(
				'category' => 'integrations',
				'min_plan' => 'pro',
				'status'   => 'draft',
			),
			$values
		);
		$clean  = self::clean( $values );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}
		$clean['plans'] = $clean['plans'] ?? '';
		if ( '' === ( $clean['title'] ?? '' ) ) {
			return new WP_Error( 'missing_title', 'A title is required.' );
		}
		$now = current_time( 'mysql', true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			SFLS_DB::extensions(),
			array_merge(
				$clean,
				array(
					'slug'       => $slug,
					'created_at' => $now,
					'updated_at' => $now,
				)
			)
		);
		self::forget_catalog_cache();
		SFLS_Audit::record_extension( $slug, 'plans', '', (string) $clean['plans'] );
		if ( ! empty( $clean['image_id'] ) ) {
			SFLS_Audit::record_extension( $slug, 'image', '', (string) $clean['image_id'] );
		}
		return self::get( $slug ) ?? new WP_Error( 'insert_failed', 'The extension could not be saved.' );
	}

	/**
	 * Change fields of an extension.
	 *
	 * @param string $slug   Slug.
	 * @param array  $values Fields to change.
	 * @return array|WP_Error The entry after the change.
	 */
	public static function update( string $slug, array $values ) {
		global $wpdb;
		$before = self::get( $slug );
		if ( ! $before ) {
			return new WP_Error( 'not_found', sprintf( 'Extension %s not found.', $slug ) );
		}
		$clean = self::clean( $values );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}
		if ( isset( $clean['title'] ) && '' === $clean['title'] ) {
			return new WP_Error( 'missing_title', 'A title is required.' );
		}
		if ( ! $clean ) {
			return new WP_Error( 'nothing_to_update', 'Name at least one field: ' . implode( ', ', self::FIELDS ) . '.' );
		}
		$clean['updated_at'] = current_time( 'mysql', true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update( SFLS_DB::extensions(), $clean, array( 'slug' => $slug ) );
		self::forget_catalog_cache();
		if ( isset( $clean['plans'] ) && implode( ',', $before['plans'] ) !== $clean['plans'] ) {
			SFLS_Audit::record_extension( $slug, 'plans', implode( ',', $before['plans'] ), $clean['plans'] );
		}
		if ( array_key_exists( 'image_id', $clean ) && (int) $before['image_id'] !== (int) $clean['image_id'] ) {
			SFLS_Audit::record_extension( $slug, 'image', (string) (int) $before['image_id'], (string) (int) $clean['image_id'] );
		}
		if ( isset( $clean['status'] ) && $before['status'] !== $clean['status'] ) {
			SFLS_Audit::record_extension( $slug, 'status', $before['status'], $clean['status'] );
		}
		return (array) self::get( $slug );
	}

	// ── Entitlement ─────────────────────────────────────────────────────

	/**
	 * The extension slugs a plan includes: published entries whose plans list
	 * holds the plan, sorted alphabetically so the signed body is
	 * stable.
	 *
	 * @param string $plan Plan slug.
	 * @return string[]
	 */
	public static function allowed_for_plan( string $plan ): array {
		$out = array();
		foreach ( self::all( true ) as $entry ) {
			if ( SFLS_Plans::rank( $plan ) >= 0 && in_array( $plan, $entry['plans'], true ) ) {
				$out[] = (string) $entry['slug'];
			}
		}
		sort( $out, SORT_STRING );
		return $out;
	}

	/**
	 * The `extensions` object of a licence answer, or null when the licence
	 * is not one a site may use (suspended or refunded). Valid, grace and
	 * expired licences all get their list: an expired licence keeps it so
	 * installed extensions keep running; downloads are refused separately.
	 *
	 * @param array $lic License.
	 * @return array{plan:string,allowed:string[]}|null
	 */
	public static function entitlement( array $lic ): ?array {
		if ( ! in_array( SFLS_Licenses::state( $lic )['status'], array( 'valid', 'grace_period', 'expired' ), true ) ) {
			return null;
		}
		return array(
			'plan'    => (string) $lic['plan'],
			'allowed' => self::allowed_for_plan( (string) $lic['plan'] ),
		);
	}

	/**
	 * Whether a license may download an extension now. Pro is not a catalog
	 * extension and keeps its own rules. An extension needs a license in
	 * valid or grace status and a place in the allowed list.
	 *
	 * @param array  $lic     License.
	 * @param string $product Extension slug.
	 */
	public static function may_download( array $lic, string $product ): bool {
		return SFLS_Licenses::state( $lic )['valid'] && in_array( $product, self::allowed_for_plan( (string) $lic['plan'] ), true );
	}

	// ── Public catalog ──────────────────────────────────────────────────

	/**
	 * Published entries with the version and requirements of the latest
	 * published release of each product (null while there is none). Kept for
	 * five minutes.
	 *
	 * @return array[]
	 */
	public static function public_catalog(): array {
		$cached = get_transient( self::CACHE_KEY );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$list = array();
		foreach ( self::all( true ) as $entry ) {
			$release = SFLS_Releases::latest( 'stable', false, (string) $entry['slug'] );
			$image   = self::image_url( $entry );
			$item    = array(
				'slug'          => (string) $entry['slug'],
				'title'         => (string) $entry['title'],
				'description'   => (string) $entry['description'],
				'category'      => (string) $entry['category'],
				'min_plan'      => (string) $entry['min_plan'],
				'icon'          => (string) $entry['icon'],
				'docs_url'      => (string) $entry['docs_url'],
				'sort'          => (int) $entry['sort'],
				'version'       => $release ? (string) $release['version'] : null,
				'requires_free' => $release && '' !== (string) $release['requires_free'] ? (string) $release['requires_free'] : null,
				'requires_pro'  => $release && '' !== (string) $release['requires_pro'] ? (string) $release['requires_pro'] : null,
				'requires_wp'   => $release && '' !== (string) $release['requires'] ? (string) $release['requires'] : null,
				'requires_php'  => $release && '' !== (string) $release['requires_php'] ? (string) $release['requires_php'] : null,
				'tested'        => $release && '' !== (string) $release['tested'] ? (string) $release['tested'] : null,
			);
			if ( '' !== $image ) {
				$item['image'] = $image;
			}
			$list[] = $item;
		}
		set_transient( self::CACHE_KEY, $list, self::CACHE_TTL );
		return $list;
	}

	/**
	 * Drop the cached public catalog (a catalog or release change).
	 */
	public static function forget_catalog_cache(): void {
		delete_transient( self::CACHE_KEY );
	}
}
