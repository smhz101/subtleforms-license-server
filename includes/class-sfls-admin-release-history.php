<?php
/**
 * Admin: Licenses › Release history, and the last events under each
 * product's release list.
 *
 * @package SFLS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Release history screen.
 */
final class SFLS_Admin_Release_History {

	const PAGE = 'sfls-release-history';

	/**
	 * Shared admin helpers.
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
	 * Screen URL.
	 *
	 * @param array $args Extra args.
	 */
	public static function url( array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => self::PAGE ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Name of a product.
	 *
	 * @param string $product Slug.
	 */
	private static function product_label( string $product ): string {
		if ( SFLS_Releases::PRO === $product ) {
			return __( 'SubtleForms Pro', 'subtleforms-license-server' );
		}
		$ext = SFLS_Extensions::get( $product );
		return $ext && '' !== $ext['title'] ? (string) $ext['title'] : $product;
	}

	/**
	 * Result pill.
	 *
	 * @param string $result Result.
	 */
	private static function result_pill( string $result ): string {
		$tones  = array(
			'created'   => 'ok',
			'published' => 'ok',
			'unchanged' => 'neutral',
			'edited'    => 'info',
			'refused'   => 'warn',
			'yanked'    => 'warn',
			'failed'    => 'bad',
			'deleted'   => 'bad',
		);
		$labels = array(
			'created'   => __( 'Created', 'subtleforms-license-server' ),
			'unchanged' => __( 'Unchanged', 'subtleforms-license-server' ),
			'refused'   => __( 'Refused', 'subtleforms-license-server' ),
			'failed'    => __( 'Failed', 'subtleforms-license-server' ),
			'published' => __( 'Published', 'subtleforms-license-server' ),
			'yanked'    => __( 'Yanked', 'subtleforms-license-server' ),
			'deleted'   => __( 'Deleted', 'subtleforms-license-server' ),
			'edited'    => __( 'Edited', 'subtleforms-license-server' ),
		);
		return '<span class="sfls-admin-pill sfls-admin-pill--' . esc_attr( $tones[ $result ] ?? 'neutral' ) . '">' . esc_html( $labels[ $result ] ?? $result ) . '</span>';
	}

	/**
	 * Action label.
	 *
	 * @param string $action Action.
	 */
	private static function action_label( string $action ): string {
		$labels = array(
			'upload'    => __( 'Upload', 'subtleforms-license-server' ),
			'publish'   => __( 'Publish', 'subtleforms-license-server' ),
			'unyank'    => __( 'Publish again', 'subtleforms-license-server' ),
			'unpublish' => __( 'Unpublish', 'subtleforms-license-server' ),
			'yank'      => __( 'Yank', 'subtleforms-license-server' ),
			'delete'    => __( 'Delete', 'subtleforms-license-server' ),
			'edit'      => __( 'Edit', 'subtleforms-license-server' ),
		);
		return $labels[ $action ] ?? $action;
	}

	/**
	 * Source label.
	 *
	 * @param string $source Source.
	 */
	private static function source_label( string $source ): string {
		$labels = array(
			'upload' => __( 'Admin', 'subtleforms-license-server' ),
			'api'    => __( 'CI API', 'subtleforms-license-server' ),
			'github' => __( 'GitHub', 'subtleforms-license-server' ),
			'cli'    => __( 'WP-CLI', 'subtleforms-license-server' ),
		);
		return $labels[ $source ] ?? $source;
	}

	/**
	 * Where a release is edited, if it still exists.
	 *
	 * @param array $event Event.
	 * @param array $known Release IDs by "product|version".
	 */
	private static function release_url( array $event, array $known ): string {
		$id = $known[ $event['product'] . '|' . $event['version'] ] ?? 0;
		if ( ! $id ) {
			return '';
		}
		return SFLS_Releases::PRO === $event['product']
			? SFLS_Admin_Releases::url( array( 'edit' => $id ) )
			: SFLS_Admin_Extensions::url(
				array(
					'ext' => $event['product'],
					'tab' => 'releases',
				)
			);
	}

	/**
	 * The events table.
	 *
	 * @param array[] $events       Events.
	 * @param bool    $with_product Show the product column.
	 */
	public static function table( array $events, bool $with_product = true ): void {
		$known = array();
		foreach ( SFLS_Releases::rows( SFLS_Releases::ALL_PRODUCTS ) as $rel ) {
			$known[ $rel['product'] . '|' . $rel['version'] ] = (int) $rel['id'];
		}
		$heads = array(
			'when'    => __( 'When', 'subtleforms-license-server' ),
			'product' => __( 'Product', 'subtleforms-license-server' ),
			'version' => __( 'Version', 'subtleforms-license-server' ),
			'action'  => __( 'Action', 'subtleforms-license-server' ),
			'result'  => __( 'Result', 'subtleforms-license-server' ),
			'source'  => __( 'Source', 'subtleforms-license-server' ),
			'actor'   => __( 'Actor', 'subtleforms-license-server' ),
			'details' => __( 'Details', 'subtleforms-license-server' ),
		);
		if ( ! $with_product ) {
			unset( $heads['product'] );
		}
		echo '<table class="wp-list-table widefat fixed striped sfls-table sfls-history-table"><thead><tr>';
		foreach ( $heads as $col => $label ) {
			echo '<th scope="col" class="column-' . esc_attr( $col ) . ( 'when' === $col ? ' column-primary' : '' ) . '">' . esc_html( $label ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		if ( ! $events ) {
			echo '<tr class="no-items"><td colspan="' . esc_attr( (string) count( $heads ) ) . '" class="sfls-empty">' . esc_html__( 'No release events yet. Uploads and release actions show up here.', 'subtleforms-license-server' ) . '</td></tr>';
		}
		foreach ( $events as $event ) {
			$when = (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) strtotime( $event['created_at'] . ' UTC' ) );
			echo '<tr><td class="column-when column-primary" data-colname="' . esc_attr( $heads['when'] ) . '">' . esc_html( $when ) . '<button type="button" class="toggle-row"><span class="screen-reader-text">' . esc_html__( 'Show more details', 'subtleforms-license-server' ) . '</span></button></td>';
			if ( $with_product ) {
				echo '<td data-colname="' . esc_attr( $heads['product'] ) . '">' . esc_html( self::product_label( $event['product'] ) ) . '</td>';
			}
			$url     = '' !== $event['version'] ? self::release_url( $event, $known ) : '';
			$version = '' !== $event['version'] ? esc_html( $event['version'] ) : '–';
			echo '<td data-colname="' . esc_attr( $heads['version'] ) . '" class="sfls-mono">' . ( '' !== $url ? '<a href="' . esc_url( $url ) . '">' . $version . '</a>' : $version ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
			echo '<td data-colname="' . esc_attr( $heads['action'] ) . '">' . esc_html( self::action_label( $event['action'] ) ) . '</td>';
			echo '<td data-colname="' . esc_attr( $heads['result'] ) . '">' . wp_kses_post( self::result_pill( $event['result'] ) ) . '</td>';
			echo '<td data-colname="' . esc_attr( $heads['source'] ) . '">' . esc_html( self::source_label( $event['source'] ) ) . '</td>';
			echo '<td data-colname="' . esc_attr( $heads['actor'] ) . '">' . esc_html( '' !== $event['actor'] ? $event['actor'] : __( 'Unknown', 'subtleforms-license-server' ) ) . '</td>';
			$bits = array();
			if ( '' !== $event['sha256'] ) {
				$bits[] = '<code class="sfls-sha" title="' . esc_attr( $event['sha256'] ) . '">' . esc_html( substr( $event['sha256'], 0, 12 ) ) . '</code>';
			}
			if ( (int) $event['size'] > 0 ) {
				$bits[] = esc_html( SFLS_Releases::size_label( (int) $event['size'] ) );
			}
			if ( '' !== $event['git_ref'] ) {
				$bits[] = '<span class="sfls-mono">' . esc_html( $event['git_ref'] ) . '</span>';
			}
			echo '<td data-colname="' . esc_attr( $heads['details'] ) . '">' . esc_html( $event['message'] );
			if ( '' !== $event['error_code'] ) {
				echo ' <code class="sfls-sha">' . esc_html( $event['error_code'] ) . '</code>';
			}
			if ( $bits ) {
				echo '<span class="sfls-cell-note">' . wp_kses_post( implode( ' · ', $bits ) ) . '</span>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * The last five events of a product, with a link to the full history.
	 *
	 * @param string $product Product slug.
	 */
	public static function recent_panel( string $product ): void {
		$found = SFLS_Release_Log::query( array( 'product' => $product ), 1, 5 );
		echo '<div class="sfls-release-recent"><h2>' . esc_html__( 'Recent release events', 'subtleforms-license-server' ) . '</h2>';
		self::table( $found['rows'], false );
		echo '<p><a href="' . esc_url( self::url( array( 'product' => $product ) ) ) . '">' . esc_html__( 'View all', 'subtleforms-license-server' ) . '</a></p></div>';
	}

	/**
	 * Licenses › Release history.
	 */
	public function page(): void {
		$this->admin->guard();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only filters.
		$product = isset( $_GET['product'] ) ? sanitize_key( wp_unslash( $_GET['product'] ) ) : '';
		$result  = isset( $_GET['result'] ) ? sanitize_key( wp_unslash( $_GET['result'] ) ) : '';
		$paged   = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable
		$result = in_array( $result, SFLS_Release_Log::RESULTS, true ) ? $result : '';
		$found  = SFLS_Release_Log::query(
			array(
				'product' => $product,
				'result'  => $result,
			),
			$paged
		);

		$actions = '<a href="' . esc_url( SFLS_Admin_Releases::settings_url( 'sfls-deliveries' ) ) . '" class="page-title-action">' . esc_html__( 'GitHub delivery log', 'subtleforms-license-server' ) . '</a>';
		$this->admin->header( __( 'Release history', 'subtleforms-license-server' ), $actions );
		echo '<p class="sfls-lead">' . esc_html__( 'Every release upload and action for SubtleForms Pro and the add-ons, newest first, whether it worked or not. The newest 2000 events are kept.', 'subtleforms-license-server' ) . '</p>';

		echo '<form method="get" class="sfls-search"><input type="hidden" name="page" value="' . esc_attr( self::PAGE ) . '">';
		echo '<div class="tablenav top"><div class="alignleft actions"><label class="screen-reader-text" for="sfls-history-product">' . esc_html__( 'Filter by product', 'subtleforms-license-server' ) . '</label><select id="sfls-history-product" name="product"><option value="">' . esc_html__( 'All products', 'subtleforms-license-server' ) . '</option>';
		$products = array( SFLS_Releases::PRO => self::product_label( SFLS_Releases::PRO ) );
		foreach ( SFLS_Extensions::all() as $ext ) {
			$products[ $ext['slug'] ] = self::product_label( $ext['slug'] );
		}
		if ( '' !== $product && ! isset( $products[ $product ] ) ) {
			$products[ $product ] = $product;
		}
		foreach ( $products as $slug => $label ) {
			echo '<option value="' . esc_attr( $slug ) . '"' . selected( $product, $slug, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select> <label class="screen-reader-text" for="sfls-history-result">' . esc_html__( 'Filter by result', 'subtleforms-license-server' ) . '</label><select id="sfls-history-result" name="result"><option value="">' . esc_html__( 'All results', 'subtleforms-license-server' ) . '</option>';
		foreach ( SFLS_Release_Log::RESULTS as $value ) {
			echo '<option value="' . esc_attr( $value ) . '"' . selected( $result, $value, false ) . '>' . esc_html( wp_strip_all_tags( self::result_pill( $value ) ) ) . '</option>';
		}
		echo '</select> <button class="button" type="submit">' . esc_html__( 'Filter', 'subtleforms-license-server' ) . '</button>';
		if ( '' !== $product || '' !== $result ) {
			echo ' <a class="button-link sfls-clear" href="' . esc_url( self::url() ) . '">' . esc_html__( 'Clear filters', 'subtleforms-license-server' ) . '</a>';
		}
		echo '</div><br class="clear"></div></form>';

		self::table( $found['rows'] );

		echo '<div class="tablenav bottom"><div class="tablenav-pages"><span class="displaying-num">' . esc_html( sprintf( /* translators: %s: count */ _n( '%s event', '%s events', $found['total'], 'subtleforms-license-server' ), number_format_i18n( $found['total'] ) ) ) . '</span>';
		if ( $found['pages'] > 1 ) {
			echo '<span class="pagination-links">' . wp_kses_post(
				(string) paginate_links(
					array(
						'base'      => add_query_arg( 'paged', '%#%' ),
						'format'    => '',
						'current'   => $paged,
						'total'     => $found['pages'],
						'prev_text' => '&lsaquo;',
						'next_text' => '&rsaquo;',
					)
				)
			) . '</span>';
		}
		echo '</div></div></div>';
	}
}
