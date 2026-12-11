<?php
/**
 * Admin: Licenses › Extensions (the catalog, the plans that include each
 * extension, publishing, releases and the change history).
 *
 * @package SFLS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Extension screens and form handlers.
 */
final class SFLS_Admin_Extensions {

	const PAGE = 'sfls-extensions';

	/**
	 * Shared admin helpers (header, notices, capability).
	 *
	 * @var SFLS_Admin
	 */
	private SFLS_Admin $admin;

	/**
	 * Constructor.
	 *
	 * @param SFLS_Admin $admin Admin.
	 */
	public function __construct( SFLS_Admin $admin ) {
		$this->admin = $admin;
	}

	/**
	 * Hook the form handlers.
	 */
	public function register(): void {
		foreach ( array(
			'sfls_ext_save'    => 'handle_save',
			'sfls_ext_status'  => 'handle_status',
			'sfls_ext_upload'  => 'handle_upload',
			'sfls_ext_release' => 'handle_release',
		) as $action => $method ) {
			add_action( 'admin_post_' . $action, array( $this, $method ) );
		}
	}

	// ── Helpers ─────────────────────────────────────────────────────────

	/**
	 * Screen URL.
	 *
	 * @param array $args Extra args.
	 */
	public static function url( array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => self::PAGE ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Redirect and stop.
	 *
	 * @param string $url URL.
	 */
	private function back( string $url = '' ): void {
		wp_safe_redirect( '' !== $url ? $url : self::url() );
		exit;
	}

	/**
	 * Plan labels as badges.
	 *
	 * @param string[] $plans Plan slugs.
	 */
	private static function plan_badges( array $plans ): string {
		if ( ! $plans ) {
			return '<span class="sfls-admin-pill sfls-admin-pill--warn">' . esc_html__( 'No plan includes this extension', 'subtleforms-license-server' ) . '</span>';
		}
		$out = array();
		foreach ( $plans as $plan ) {
			$out[] = '<span class="sfls-admin-pill sfls-admin-pill--info">' . esc_html( SFLS_Plans::label( $plan ) ) . '</span>';
		}
		return implode( ' ', $out );
	}

	/**
	 * Status pill of an extension or a release.
	 *
	 * @param string $status draft | published | yanked.
	 */
	private static function pill( string $status ): string {
		$labels           = array(
			'published' => array( 'ok', __( 'Published', 'subtleforms-license-server' ) ),
			'draft'     => array( 'neutral', __( 'Draft', 'subtleforms-license-server' ) ),
			'yanked'    => array( 'bad', __( 'Yanked', 'subtleforms-license-server' ) ),
		);
		[ $tone, $label ] = $labels[ $status ] ?? array( 'neutral', $status );
		return '<span class="sfls-admin-pill sfls-admin-pill--' . esc_attr( $tone ) . '">' . esc_html( $label ) . '</span>';
	}

	/**
	 * The confirm text for taking a plan away from an extension.
	 *
	 * @param string $plan  Plan slug.
	 * @param string $title Extension title.
	 */
	public static function confirm_text( string $plan, string $title ): string {
		return sprintf(
			/* translators: 1: plan name, 2: extension name */
			__( 'Sites on %1$s will not get new downloads or updates of %2$s from their next licence check. Copies already installed keep running.', 'subtleforms-license-server' ),
			SFLS_Plans::label( $plan ),
			$title
		);
	}

	/**
	 * One line for a history row.
	 *
	 * @param array $row Audit row.
	 */
	private static function describe( array $row ): string {
		$names = static fn( string $csv ): string => '' === $csv ? __( 'none', 'subtleforms-license-server' ) : implode( ', ', array_map( array( 'SFLS_Plans', 'label' ), explode( ',', $csv ) ) );
		if ( 'plans' === $row['field'] ) {
			/* translators: 1: old plans, 2: new plans */
			return sprintf( __( 'Plans: %1$s to %2$s', 'subtleforms-license-server' ), $names( (string) $row['old_value'] ), $names( (string) $row['new_value'] ) );
		}
		if ( 'status' === $row['field'] ) {
			/* translators: 1: old status, 2: new status */
			return sprintf( __( 'Status: %1$s to %2$s', 'subtleforms-license-server' ), $row['old_value'], $row['new_value'] );
		}
		if ( 'image' === $row['field'] ) {
			if ( '' === (string) $row['old_value'] || '0' === (string) $row['old_value'] ) {
				return __( 'Image: set', 'subtleforms-license-server' );
			}
			return '' === (string) $row['new_value'] || '0' === (string) $row['new_value'] ? __( 'Image: removed', 'subtleforms-license-server' ) : __( 'Image: replaced', 'subtleforms-license-server' );
		}
		/* translators: 1: version, 2: what happened */
		return sprintf( __( 'Release %1$s: %2$s', 'subtleforms-license-server' ), $row['old_value'], $row['new_value'] );
	}

	/**
	 * The extension named in the request, or null.
	 *
	 * @param string $slug Slug.
	 */
	private function find( string $slug ): ?array {
		return SFLS_Extensions::get( $slug );
	}

	// ── Screens ─────────────────────────────────────────────────────────

	/**
	 * Licenses › Extensions.
	 */
	public function page(): void {
		$this->admin->guard();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view switch.
		$slug = isset( $_GET['ext'] ) ? sanitize_key( wp_unslash( $_GET['ext'] ) ) : '';
		if ( '' !== $slug ) {
			$this->page_edit( $slug );
			return;
		}
		$this->admin->header( __( 'Extensions', 'subtleforms-license-server' ) );
		echo '<p class="sfls-lead">' . esc_html__( 'Choose which plans include each extension. A licence gets an extension when its plan is ticked and the extension is published. Sites see a change at their next licence check.', 'subtleforms-license-server' ) . '</p>';
		$heads = array(
			'image'    => __( 'Image', 'subtleforms-license-server' ),
			'title'    => __( 'Extension', 'subtleforms-license-server' ),
			'slug'     => __( 'Slug', 'subtleforms-license-server' ),
			'category' => __( 'Category', 'subtleforms-license-server' ),
			'plans'    => __( 'Plans', 'subtleforms-license-server' ),
			'status'   => __( 'Status', 'subtleforms-license-server' ),
			'version'  => __( 'Latest version', 'subtleforms-license-server' ),
		);
		echo '<table class="wp-list-table widefat fixed striped sfls-table"><thead><tr>';
		foreach ( $heads as $col => $label ) {
			echo '<th scope="col" class="column-' . esc_attr( $col ) . ( 'title' === $col ? ' column-primary' : '' ) . '">' . esc_html( $label ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		$rows = SFLS_Extensions::all();
		if ( ! $rows ) {
			echo '<tr class="no-items"><td colspan="7" class="sfls-empty">' . esc_html__( 'No extensions yet. Add one with wp sfls extension add.', 'subtleforms-license-server' ) . '</td></tr>';
		}
		foreach ( $rows as $e ) {
			$latest = SFLS_Releases::latest( 'stable', false, $e['slug'] );
			$edit   = self::url( array( 'ext' => $e['slug'] ) );
			echo '<tr><td class="column-image" data-colname="' . esc_attr( $heads['image'] ) . '">';
			$thumb = SFLS_Extensions::image_url( $e );
			if ( '' !== $thumb ) {
				echo '<img class="sfls-ext-thumb" src="' . esc_url( $thumb ) . '" width="48" height="48" alt="">';
			} elseif ( '' !== $e['icon'] ) {
				echo '<span class="sfls-ext-icon dashicons dashicons-' . esc_attr( $e['icon'] ) . '" aria-hidden="true"></span>';
			}
			echo '</td><td class="column-title column-primary" data-colname="' . esc_attr( $heads['title'] ) . '">';
			echo '<a class="row-title" href="' . esc_url( $edit ) . '">' . esc_html( $e['title'] ) . '</a>';
			echo '<div class="row-actions"><a href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit', 'subtleforms-license-server' ) . '</a> | <a href="' . esc_url( add_query_arg( 'tab', 'releases', $edit ) ) . '">' . esc_html__( 'Releases', 'subtleforms-license-server' ) . '</a></div>';
			echo '<button type="button" class="toggle-row"><span class="screen-reader-text">' . esc_html__( 'Show more details', 'subtleforms-license-server' ) . '</span></button></td>';
			echo '<td data-colname="' . esc_attr( $heads['slug'] ) . '"><code>' . esc_html( $e['slug'] ) . '</code></td>';
			echo '<td data-colname="' . esc_attr( $heads['category'] ) . '">' . esc_html( $e['category'] ) . '</td>';
			echo '<td data-colname="' . esc_attr( $heads['plans'] ) . '">' . wp_kses_post( self::plan_badges( $e['plans'] ) ) . '</td>';
			echo '<td data-colname="' . esc_attr( $heads['status'] ) . '">' . wp_kses_post( self::pill( $e['status'] ) ) . '</td>';
			echo '<td data-colname="' . esc_attr( $heads['version'] ) . '">' . esc_html( $latest ? $latest['version'] : '–' ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Edit screen with its tabs.
	 *
	 * @param string $slug Slug.
	 */
	private function page_edit( string $slug ): void {
		$ext = $this->find( $slug );
		$all = '<a href="' . esc_url( self::url() ) . '" class="page-title-action">' . esc_html__( 'All extensions', 'subtleforms-license-server' ) . '</a>';
		if ( ! $ext ) {
			$this->admin->header( __( 'Extension', 'subtleforms-license-server' ), $all );
			echo '<p>' . esc_html__( 'Extension not found.', 'subtleforms-license-server' ) . '</p></div>';
			return;
		}
		$this->admin->header( $ext['title'], $all );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Tab switch only.
		$tab = isset( $_GET['tab'] ) && 'releases' === $_GET['tab'] ? 'releases' : 'details';
		echo '<h2 class="nav-tab-wrapper">';
		foreach ( array(
			'details'  => __( 'Details', 'subtleforms-license-server' ),
			'releases' => __( 'Releases', 'subtleforms-license-server' ),
		) as $key => $label ) {
			echo '<a class="nav-tab' . ( $tab === $key ? ' nav-tab-active' : '' ) . '" href="' . esc_url(
				self::url(
					array(
						'ext' => $slug,
						'tab' => $key,
					)
				)
			) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</h2>';
		if ( ! $ext['plans'] ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'No plan includes this extension', 'subtleforms-license-server' ) . '</p></div>';
		}
		if ( 'releases' === $tab ) {
			$this->tab_releases( $ext );
		} else {
			$this->tab_details( $ext );
		}
		echo '</div>';
	}

	/**
	 * Details tab: the form, publish or unpublish, and the history.
	 *
	 * @param array $ext Extension.
	 */
	private function tab_details( array $ext ): void {
		$slug    = $ext['slug'];
		$confirm = array();
		foreach ( SFLS_Plans::all() as $plan => $row ) {
			$confirm[ $plan ] = self::confirm_text( $plan, $ext['title'] );
		}
		echo '<div class="sfls-edit"><div class="sfls-edit-main">';
		echo '<form id="sfls-ext-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="sfls-card sfls-panel">';
		wp_nonce_field( 'sfls_ext_save_' . $slug );
		echo '<input type="hidden" name="action" value="sfls_ext_save"><input type="hidden" name="slug" value="' . esc_attr( $slug ) . '"><h2>' . esc_html__( 'Details', 'subtleforms-license-server' ) . '</h2><table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row"><label for="sfls-ext-title">' . esc_html__( 'Title', 'subtleforms-license-server' ) . '</label></th><td><input id="sfls-ext-title" name="title" value="' . esc_attr( $ext['title'] ) . '" class="regular-text" required></td></tr>';
		echo '<tr><th scope="row"><label for="sfls-ext-description">' . esc_html__( 'Description', 'subtleforms-license-server' ) . '</label></th><td><textarea id="sfls-ext-description" name="description" rows="3" class="large-text">' . esc_textarea( $ext['description'] ) . '</textarea></td></tr>';
		echo '<tr><th scope="row"><label for="sfls-ext-category">' . esc_html__( 'Category', 'subtleforms-license-server' ) . '</label></th><td><select id="sfls-ext-category" name="category">';
		foreach ( SFLS_Extensions::CATEGORIES as $category ) {
			echo '<option value="' . esc_attr( $category ) . '"' . selected( $ext['category'], $category, false ) . '>' . esc_html( $category ) . '</option>';
		}
		echo '</select></td></tr>';
		echo '<tr><th scope="row"><label for="sfls-ext-docs">' . esc_html__( 'Docs URL', 'subtleforms-license-server' ) . '</label></th><td><input id="sfls-ext-docs" type="url" name="docs_url" value="' . esc_attr( $ext['docs_url'] ) . '" class="regular-text"></td></tr>';
		$image = SFLS_Extensions::image_url( $ext );
		echo '<tr><th scope="row">' . esc_html__( 'Image', 'subtleforms-license-server' ) . '</th><td><div class="sfls-ext-image" data-sfls-ext-image data-title="' . esc_attr__( 'Choose an extension image', 'subtleforms-license-server' ) . '" data-button="' . esc_attr__( 'Use this image', 'subtleforms-license-server' ) . '">';
		echo '<input type="hidden" name="image_id" value="' . esc_attr( (string) (int) $ext['image_id'] ) . '">';
		echo '<img class="sfls-ext-preview" src="' . esc_url( $image ) . '" width="96" height="96" alt=""' . ( '' === $image ? ' hidden' : '' ) . '><p>';
		echo '<button type="button" class="button" data-choose>' . esc_html__( 'Choose image', 'subtleforms-license-server' ) . '</button> <button type="button" class="button" data-remove' . ( '' === $image ? ' hidden' : '' ) . '>' . esc_html__( 'Remove image', 'subtleforms-license-server' ) . '</button></p>';
		echo '<p class="description">' . esc_html__( 'Square PNG, JPG or WebP, 512 pixels recommended.', 'subtleforms-license-server' ) . '</p></div></td></tr>';
		echo '<tr><th scope="row"><label for="sfls-ext-icon">' . esc_html__( 'Icon', 'subtleforms-license-server' ) . '</label></th><td><input id="sfls-ext-icon" name="icon" value="' . esc_attr( $ext['icon'] ) . '" class="regular-text"><p class="description">' . esc_html__( 'A Dashicons name, such as database-export.', 'subtleforms-license-server' ) . '</p></td></tr>';
		echo '<tr><th scope="row"><label for="sfls-ext-sort">' . esc_html__( 'Sort order', 'subtleforms-license-server' ) . '</label></th><td><input id="sfls-ext-sort" type="number" name="sort" value="' . esc_attr( (string) $ext['sort'] ) . '" class="small-text"></td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Plans', 'subtleforms-license-server' ) . '</th><td><fieldset class="sfls-choice-list"><legend class="screen-reader-text">' . esc_html__( 'Plans', 'subtleforms-license-server' ) . '</legend>';
		foreach ( SFLS_Plans::all() as $plan => $row ) {
			$on = in_array( $plan, $ext['plans'], true );
			echo '<label><input type="checkbox" name="plans[]" value="' . esc_attr( $plan ) . '"' . checked( $on, true, false ) . ( $on ? ' data-was="1"' : '' ) . '> ' . esc_html( SFLS_Plans::label( $plan ) ) . '</label><br>';
		}
		echo '<p class="description">' . esc_html__( 'A licence on a ticked plan gets this extension once it is published.', 'subtleforms-license-server' ) . '</p></fieldset></td></tr>';
		echo '</tbody></table>';
		submit_button( __( 'Save extension', 'subtleforms-license-server' ) );
		echo '</form>';
		// Ask before a plan is taken away. The server saves what it is sent; this only warns.
		echo '<script>document.getElementById("sfls-ext-form").addEventListener("submit",function(e){var m=' . wp_json_encode( $confirm ) . ',t=[];this.querySelectorAll("input[name=\'plans[]\'][data-was]").forEach(function(c){if(!c.checked){t.push(m[c.value]);}});if(t.length&&!window.confirm(t.join("\n\n"))){e.preventDefault();}});</script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_json_encode output.

		echo '<div class="sfls-card sfls-panel"><h2>' . esc_html__( 'Publishing', 'subtleforms-license-server' ) . '</h2>';
		echo '<p>' . wp_kses_post( self::pill( $ext['status'] ) ) . '</p>';
		$publish = 'published' !== $ext['status'];
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"';
		if ( ! $publish && $ext['plans'] ) {
			echo ' onsubmit="return confirm(' . esc_attr( wp_json_encode( implode( "\n\n", array_map( fn( $plan ) => self::confirm_text( $plan, $ext['title'] ), $ext['plans'] ) ) ) ) . ');"';
		}
		echo '>';
		wp_nonce_field( 'sfls_ext_status_' . $slug );
		echo '<input type="hidden" name="action" value="sfls_ext_status"><input type="hidden" name="slug" value="' . esc_attr( $slug ) . '"><input type="hidden" name="do" value="' . ( $publish ? 'publish' : 'unpublish' ) . '">';
		submit_button( $publish ? __( 'Publish', 'subtleforms-license-server' ) : __( 'Unpublish', 'subtleforms-license-server' ), $publish ? 'primary' : 'secondary', 'submit', false );
		echo '</form></div>';
		echo '</div>';

		echo '<div class="sfls-edit-side"><div class="sfls-card sfls-panel"><h2>' . esc_html__( 'History', 'subtleforms-license-server' ) . '</h2>';
		$entries = SFLS_Audit::extension_entries( $slug, 20 );
		if ( ! $entries ) {
			echo '<p class="description">' . esc_html__( 'No changes logged yet.', 'subtleforms-license-server' ) . '</p>';
		} else {
			echo '<ul class="sfls-meta-list">';
			foreach ( $entries as $row ) {
				$user = (int) $row['user_id'] > 0 ? get_userdata( (int) $row['user_id'] ) : false;
				$who  = $user ? $user->display_name : __( 'WP-CLI or system', 'subtleforms-license-server' );
				$when = (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) strtotime( $row['created_at'] . ' UTC' ) );
				echo '<li><span>' . esc_html( self::describe( $row ) ) . '</span><span>' . esc_html( $who . ', ' . $when ) . '</span></li>';
			}
			echo '</ul>';
		}
		echo '</div></div></div>';
	}

	/**
	 * Releases tab.
	 *
	 * @param array $ext Extension.
	 */
	private function tab_releases( array $ext ): void {
		$slug = $ext['slug'];
		SFLS_Releases::flush();
		echo '<table class="wp-list-table widefat fixed striped sfls-table"><thead><tr>';
		foreach ( array( __( 'Version', 'subtleforms-license-server' ), __( 'Status', 'subtleforms-license-server' ), __( 'Released', 'subtleforms-license-server' ), __( 'Size', 'subtleforms-license-server' ), __( 'Actions', 'subtleforms-license-server' ) ) as $label ) {
			echo '<th scope="col">' . esc_html( $label ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		$rows = SFLS_Releases::rows( $slug );
		if ( ! $rows ) {
			echo '<tr class="no-items"><td colspan="5" class="sfls-empty">' . esc_html__( 'No releases yet. Upload the extension zip below.', 'subtleforms-license-server' ) . '</td></tr>';
		}
		foreach ( $rows as $rel ) {
			$id = (int) $rel['id'];
			echo '<tr><td><span class="sfls-mono">' . esc_html( $rel['version'] ) . '</span></td><td>' . wp_kses_post( self::pill( $rel['status'] ) );
			if ( 'yanked' === $rel['status'] && '' !== $rel['yank_reason'] ) {
				echo '<span class="sfls-cell-note">' . esc_html( $rel['yank_reason'] ) . '</span>';
			}
			echo '</td><td>' . esc_html( $rel['released_at'] ? SFLS_Releases::date_label( $rel ) : __( 'Not yet', 'subtleforms-license-server' ) ) . '</td>';
			echo '<td>' . esc_html( $rel['size'] ? SFLS_Releases::size_label( (int) $rel['size'] ) : '–' ) . '</td><td>';
			if ( 'published' !== $rel['status'] && SFLS_Releases::has_package( $rel ) ) {
				$this->release_form( $slug, $id, 'publish', 'yanked' === $rel['status'] ? __( 'Publish again', 'subtleforms-license-server' ) : __( 'Publish', 'subtleforms-license-server' ) );
			}
			if ( 'published' === $rel['status'] ) {
				$this->release_form( $slug, $id, 'draft', __( 'Unpublish to draft', 'subtleforms-license-server' ) );
				echo '<form method="post" class="sfls-inline-form" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
				wp_nonce_field( 'sfls_ext_release_' . $id );
				echo '<input type="hidden" name="action" value="sfls_ext_release"><input type="hidden" name="slug" value="' . esc_attr( $slug ) . '"><input type="hidden" name="id" value="' . esc_attr( (string) $id ) . '"><input type="hidden" name="do" value="yank">';
				echo '<label class="screen-reader-text" for="sfls-yank-' . esc_attr( (string) $id ) . '">' . esc_html__( 'Reason (only shown to admins)', 'subtleforms-license-server' ) . '</label><input id="sfls-yank-' . esc_attr( (string) $id ) . '" type="text" name="reason" required placeholder="' . esc_attr__( 'Reason to yank', 'subtleforms-license-server' ) . '"> ';
				submit_button( __( 'Yank', 'subtleforms-license-server' ), 'secondary small sfls-button-danger', 'submit', false );
				echo '</form>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';

		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="sfls-card sfls-panel" onsubmit="if(this.replace.checked){return confirm(' . esc_attr( wp_json_encode( __( 'Replace the package of this version? Sites that already have it keep the old copy, and the new zip is what everyone downloads from now on.', 'subtleforms-license-server' ) ) ) . ');}">';
		wp_nonce_field( 'sfls_ext_upload_' . $slug );
		echo '<input type="hidden" name="action" value="sfls_ext_upload"><input type="hidden" name="slug" value="' . esc_attr( $slug ) . '"><h2>' . esc_html__( 'Upload a release', 'subtleforms-license-server' ) . '</h2><table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row"><label for="sfls-ext-zip">' . esc_html__( 'Plugin zip', 'subtleforms-license-server' ) . '</label></th><td><input id="sfls-ext-zip" type="file" name="package" accept=".zip,application/zip" required><p class="description">' . esc_html(
			sprintf(
				/* translators: 1: path inside the zip, 2: size limit */
				__( 'The zip must contain %1$s, up to %2$s. The version is read from its plugin header.', 'subtleforms-license-server' ),
				'subtleforms-' . $slug . '/subtleforms-' . $slug . '.php',
				size_format( SFLS_Releases::max_size() )
			)
		) . '</p></td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'When', 'subtleforms-license-server' ) . '</th><td><label><input type="radio" name="publish" value="1" checked> ' . esc_html__( 'Publish now', 'subtleforms-license-server' ) . '</label><br><label><input type="radio" name="publish" value="0"> ' . esc_html__( 'Save as draft', 'subtleforms-license-server' ) . '</label></td></tr>';
		echo '<tr><th scope="row"><label for="sfls-ext-changelog">' . esc_html__( 'Changelog', 'subtleforms-license-server' ) . '</label></th><td><textarea id="sfls-ext-changelog" name="changelog" rows="4" class="large-text"></textarea></td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Existing version', 'subtleforms-license-server' ) . '</th><td><label><input type="checkbox" name="replace" value="1"> ' . esc_html__( 'Replace the package if this version was uploaded before', 'subtleforms-license-server' ) . '</label></td></tr>';
		echo '</tbody></table>';
		submit_button( __( 'Upload release', 'subtleforms-license-server' ) );
		echo '</form>';
		SFLS_Admin_Release_History::recent_panel( $slug );
	}

	/**
	 * A one-button release action form.
	 *
	 * @param string $slug  Extension slug.
	 * @param int    $id    Release ID.
	 * @param string $op    publish | draft.
	 * @param string $label Button label.
	 */
	private function release_form( string $slug, int $id, string $op, string $label ): void {
		echo '<form method="post" class="sfls-inline-form" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'sfls_ext_release_' . $id );
		echo '<input type="hidden" name="action" value="sfls_ext_release"><input type="hidden" name="slug" value="' . esc_attr( $slug ) . '"><input type="hidden" name="id" value="' . esc_attr( (string) $id ) . '"><input type="hidden" name="do" value="' . esc_attr( $op ) . '">';
		submit_button( $label, 'secondary small', 'submit', false );
		echo '</form> ';
	}

	// ── Handlers ────────────────────────────────────────────────────────

	/**
	 * Save the details form.
	 */
	public function handle_save(): void {
		$this->admin->guard();
		$slug = isset( $_POST['slug'] ) ? sanitize_key( wp_unslash( $_POST['slug'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked next.
		check_admin_referer( 'sfls_ext_save_' . $slug );
		$ext = $this->find( $slug );
		if ( ! $ext ) {
			$this->back();
		}
		$posted = isset( $_POST['plans'] ) && is_array( $_POST['plans'] ) ? wp_unslash( $_POST['plans'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each value is sanitized with sanitize_key() next.
		$plans  = array_map( 'sanitize_key', array_map( 'strval', $posted ) );
		$values = array(
			'title'       => isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : $ext['title'],
			'description' => isset( $_POST['description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['description'] ) ) : '',
			'category'    => isset( $_POST['category'] ) ? sanitize_key( wp_unslash( $_POST['category'] ) ) : $ext['category'],
			'docs_url'    => isset( $_POST['docs_url'] ) ? esc_url_raw( wp_unslash( $_POST['docs_url'] ) ) : '',
			'icon'        => isset( $_POST['icon'] ) ? sanitize_text_field( wp_unslash( $_POST['icon'] ) ) : '',
			'sort'        => isset( $_POST['sort'] ) ? (int) $_POST['sort'] : 0,
			'plans'       => $plans,
		);
		// Only a changed image is checked, and only by someone who may edit that attachment.
		$image = isset( $_POST['image_id'] ) ? absint( wp_unslash( $_POST['image_id'] ) ) : (int) $ext['image_id'];
		if ( $image !== (int) $ext['image_id'] ) {
			if ( $image > 0 && ! current_user_can( 'edit_post', $image ) ) {
				$this->admin->flash( __( 'You may not use that image.', 'subtleforms-license-server' ), 'error' );
				$this->back( self::url( array( 'ext' => $slug ) ) );
			}
			$values['image_id'] = $image;
		}
		$result = SFLS_Extensions::update( $slug, $values );
		if ( is_wp_error( $result ) ) {
			$this->admin->flash( $result->get_error_message(), 'error' );
		} elseif ( ! $result['plans'] ) {
			$this->admin->flash( __( 'Saved. No plan includes this extension.', 'subtleforms-license-server' ), 'warning' );
		} else {
			$this->admin->flash( __( 'Extension saved.', 'subtleforms-license-server' ) );
		}
		$this->back( self::url( array( 'ext' => $slug ) ) );
	}

	/**
	 * Publish or unpublish.
	 */
	public function handle_status(): void {
		$this->admin->guard();
		$slug = isset( $_POST['slug'] ) ? sanitize_key( wp_unslash( $_POST['slug'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked next.
		check_admin_referer( 'sfls_ext_status_' . $slug );
		$do     = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$result = SFLS_Extensions::update( $slug, array( 'status' => 'publish' === $do ? 'published' : 'draft' ) );
		if ( is_wp_error( $result ) ) {
			$this->admin->flash( $result->get_error_message(), 'error' );
		} else {
			$this->admin->flash( 'publish' === $do ? __( 'Extension published.', 'subtleforms-license-server' ) : __( 'Extension unpublished.', 'subtleforms-license-server' ) );
		}
		$this->back( self::url( array( 'ext' => $slug ) ) );
	}

	/**
	 * Check an uploaded file and move it to a private temp path.
	 *
	 * @param array $file One $_FILES entry.
	 * @return string|WP_Error Path of the temp copy.
	 */
	public function receive_zip( array $file ) {
		$name = isset( $file['name'] ) ? (string) $file['name'] : '';
		if ( empty( $file['tmp_name'] ) || ! empty( $file['error'] ) ) {
			return new WP_Error( 'upload_failed', __( 'The upload failed. Choose the zip again; check upload_max_filesize if it is large.', 'subtleforms-license-server' ) );
		}
		if ( 'zip' !== strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ) ) {
			return new WP_Error( 'not_zip', __( 'That is not a zip file. Upload the extension plugin zip.', 'subtleforms-license-server' ) );
		}
		if ( (int) ( $file['size'] ?? 0 ) > SFLS_Releases::max_size() ) {
			/* translators: %s: size limit */
			return new WP_Error( 'too_large', sprintf( __( 'That file is larger than the %s limit.', 'subtleforms-license-server' ), size_format( SFLS_Releases::max_size() ) ) );
		}
		$dir = trailingslashit( SFLS_Releases::dir() ) . 'tmp';
		wp_mkdir_p( $dir );
		$private = static fn( $uploads ) => array_merge(
			$uploads,
			array(
				'path'   => $dir,
				'url'    => '',
				'subdir' => '',
				'error'  => false,
			)
		);
		add_filter( 'upload_dir', $private );
		$moved   = wp_handle_upload(
			$file,
			array(
				'test_form'                => false,
				'mimes'                    => array( 'zip' => 'application/zip' ),
				'unique_filename_callback' => static fn() => wp_generate_password( 24, false ) . '.zip',
			)
		);
		remove_filter( 'upload_dir', $private );
		if ( ! empty( $moved['error'] ) ) {
			return new WP_Error( 'not_zip', (string) $moved['error'] );
		}
		return (string) $moved['file'];
	}

	/**
	 * Upload a release zip through the same ingest as the CLI.
	 */
	public function handle_upload(): void {
		$this->admin->guard();
		$slug = isset( $_POST['slug'] ) ? sanitize_key( wp_unslash( $_POST['slug'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked next.
		check_admin_referer( 'sfls_ext_upload_' . $slug );
		$back = self::url(
			array(
				'ext' => $slug,
				'tab' => 'releases',
			)
		);
		if ( ! $this->find( $slug ) ) {
			$this->back();
		}
		$file = isset( $_FILES['package'] ) && is_array( $_FILES['package'] ) ? $_FILES['package'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Checked by receive_zip().
		$path = $this->receive_zip( $file );
		if ( is_wp_error( $path ) ) {
			SFLS_Release_Log::for_error(
				$path,
				'upload',
				array(
					'product' => $slug,
					'source'  => 'upload',
				)
			);
			$this->admin->flash( $path->get_error_message(), 'error' );
			$this->back( $back );
		}
		$result = SFLS_Releases::ingest(
			$path,
			array(
				'source'    => 'upload',
				'product'   => $slug,
				'publish'   => ! empty( $_POST['publish'] ),
				'changelog' => isset( $_POST['changelog'] ) ? sanitize_textarea_field( wp_unslash( $_POST['changelog'] ) ) : '',
				'replace'   => ! empty( $_POST['replace'] ),
			)
		);
		wp_delete_file( $path );
		if ( is_wp_error( $result ) ) {
			$this->admin->flash( $result->get_error_message(), 'error' );
			$this->back( $back );
		}
		$rel = $result['release'];
		$this->admin->flash(
			sprintf(
				/* translators: 1: version, 2: created, replaced or existing, 3: draft or published */
				__( 'Version %1$s %2$s (%3$s).', 'subtleforms-license-server' ),
				$rel['version'],
				$result['result'],
				$rel['status']
			)
		);
		$this->back( $back );
	}

	/**
	 * Publish, unpublish or yank a release of an extension.
	 */
	public function handle_release(): void {
		$this->admin->guard();
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked next.
		check_admin_referer( 'sfls_ext_release_' . $id );
		$slug = isset( $_POST['slug'] ) ? sanitize_key( wp_unslash( $_POST['slug'] ) ) : '';
		$rel  = SFLS_Releases::get_by_id( $id );
		$back = self::url(
			array(
				'ext' => $slug,
				'tab' => 'releases',
			)
		);
		if ( ! $rel || $rel['product'] !== $slug ) {
			$this->admin->flash( __( 'That release was not found.', 'subtleforms-license-server' ), 'error' );
			$this->back( $back );
		}
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		if ( 'publish' === $do ) {
			$result = SFLS_Releases::publish( $id );
			$this->admin->flash( is_wp_error( $result ) ? $result->get_error_message() : __( 'Release published.', 'subtleforms-license-server' ), is_wp_error( $result ) ? 'error' : 'success' );
		} elseif ( 'draft' === $do ) {
			SFLS_Releases::unpublish( $id );
			$this->admin->flash( __( 'Release is a draft again.', 'subtleforms-license-server' ) );
		} elseif ( 'yank' === $do ) {
			$reason = isset( $_POST['reason'] ) ? sanitize_text_field( wp_unslash( $_POST['reason'] ) ) : '';
			if ( '' === $reason ) {
				$this->admin->flash( __( 'Give a reason to yank a release.', 'subtleforms-license-server' ), 'error' );
			} else {
				SFLS_Releases::yank( $id, $reason );
				$this->admin->flash( __( 'Release yanked.', 'subtleforms-license-server' ), 'warning' );
			}
		}
		$this->back( $back );
	}
}
