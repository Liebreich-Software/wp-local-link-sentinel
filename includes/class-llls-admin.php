<?php
/**
 * WordPress Admin Controller for Liebreich Local Link & Redirect Sentinel.
 *
 * Single clean entry under Tools -> Link Sentinel. Zero top-level hijacking,
 * zero nag banners, zero external CDN requests, strict nonce + capability checks.
 *
 * @package LiebreichLocalLinkSentinel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class LLLS_Admin
 */
final class LLLS_Admin {

	public const SCREEN_SLUG  = 'liebreich-local-link-sentinel';
	public const NONCE_ACTION = 'llls_admin_action';

	/**
	 * Register admin hooks.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add_menu_page' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue_assets' ) );
		add_action( 'admin_init', array( self::class, 'handle_actions' ) );
	}

	/**
	 * Register single submenu under Tools.
	 */
	public static function add_menu_page(): void {
		add_management_page(
			__( 'Local Link & Redirect Sentinel', 'liebreich-local-link-sentinel' ),
			__( 'Link Sentinel', 'liebreich-local-link-sentinel' ),
			'manage_options',
			self::SCREEN_SLUG,
			array( self::class, 'render_dashboard' )
		);
	}

	/**
	 * Enqueue zero-dependency Apple Light Glass admin CSS/JS strictly on this screen.
	 *
	 * @param string $hook_suffix Admin hook suffix.
	 */
	public static function enqueue_assets( string $hook_suffix ): void {
		if ( 'tools_page_' . self::SCREEN_SLUG !== $hook_suffix ) {
			return;
		}
		wp_enqueue_style(
			'llls-admin',
			LLLS_PLUGIN_URL . 'assets/admin.css',
			array(),
			LLLS_VERSION
		);
		wp_enqueue_script(
			'llls-admin',
			LLLS_PLUGIN_URL . 'assets/admin.js',
			array(),
			LLLS_VERSION,
			true
		);
	}

	/**
	 * Handle nonce-protected admin actions.
	 */
	public static function handle_actions(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Page routing check only; every state-changing action verifies nonce below.
		if ( ! isset( $_REQUEST['page'] ) || self::SCREEN_SLUG !== sanitize_key( wp_unslash( $_REQUEST['page'] ) ) ) {
			return;
		}

		if ( isset( $_GET['llls_action'] ) ) {
			$action = sanitize_key( wp_unslash( $_GET['llls_action'] ) );
			if ( ! check_admin_referer( self::NONCE_ACTION ) ) {
				wp_die( esc_html__( 'Security check failed.', 'liebreich-local-link-sentinel' ), 403 );
			}
			$id     = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
			$notice = 'updated';

			if ( 'export_csv' === $action ) {
				self::stream_csv_export();
			} elseif ( 'dismiss' === $action && $id > 0 ) {
				LLLS_DB::set_dismissed( $id, 1 );
			} elseif ( 'recheck' === $action && $id > 0 ) {
				$row = LLLS_DB::get_row( $id );
				if ( is_array( $row ) ) {
					$cfg = LLLS_Scanner::settings();
					$res = LLLS_Scanner::probe_url( (string) $row['url'], (int) ( $cfg['timeout_seconds'] ?? 6 ), (int) ( $cfg['max_hops'] ?? 5 ) );
					LLLS_DB::save_probe_result( (string) $row['url_hash'], $res );
				}
			} elseif ( 'unlink' === $action && $id > 0 ) {
				$notice = self::apply_unlink_row( $id );
			}
			wp_safe_redirect( admin_url( 'tools.php?page=' . self::SCREEN_SLUG . '&llls_notice=' . rawurlencode( $notice ) ) );
			exit;
		}

		if ( isset( $_POST['llls_post_action'] ) ) {
			if ( ! check_admin_referer( self::NONCE_ACTION, 'llls_nonce' ) ) {
				wp_die( esc_html__( 'Security check failed.', 'liebreich-local-link-sentinel' ), 403 );
			}
			$post_action = sanitize_key( wp_unslash( $_POST['llls_post_action'] ) );

			if ( 'run_batch' === $post_action ) {
				LLLS_Scanner::run_scheduled_batch( true );
				wp_safe_redirect( admin_url( 'tools.php?page=' . self::SCREEN_SLUG . '&llls_notice=batch_done' ) );
				exit;
			}

			if ( 'replace_url' === $post_action ) {
				$id      = isset( $_POST['link_id'] ) ? absint( $_POST['link_id'] ) : 0;
				$new_url = isset( $_POST['new_url'] ) ? esc_url_raw( wp_unslash( $_POST['new_url'] ) ) : '';
				$notice  = self::apply_replace_row( $id, $new_url );
				wp_safe_redirect( admin_url( 'tools.php?page=' . self::SCREEN_SLUG . '&llls_notice=' . rawurlencode( $notice ) ) );
				exit;
			}

			if ( 'save_settings' === $post_action ) {
				$settings = array(
					'batch_size'        => isset( $_POST['batch_size'] ) ? max( 5, min( 100, absint( $_POST['batch_size'] ) ) ) : 20,
					'host_delay_ms'     => isset( $_POST['host_delay_ms'] ) ? max( 500, min( 5000, absint( $_POST['host_delay_ms'] ) ) ) : 1500,
					'timeout_seconds'   => isset( $_POST['timeout_seconds'] ) ? max( 2, min( 15, absint( $_POST['timeout_seconds'] ) ) ) : 6,
					'max_hops'          => isset( $_POST['max_hops'] ) ? max( 1, min( 10, absint( $_POST['max_hops'] ) ) ) : 5,
					'check_images'      => ! empty( $_POST['check_images'] ) ? 1 : 0,
					'check_menus'       => ! empty( $_POST['check_menus'] ) ? 1 : 0,
					'check_woo_ext'     => ! empty( $_POST['check_woo_ext'] ) ? 1 : 0,
					'auto_cron_enabled' => ! empty( $_POST['auto_cron_enabled'] ) ? 1 : 0,
					'excluded_hosts'    => isset( $_POST['excluded_hosts'] ) ? sanitize_textarea_field( wp_unslash( $_POST['excluded_hosts'] ) ) : '',
				);
				update_option( LLLS_OPTION_SETTINGS, $settings, false );
				wp_safe_redirect( admin_url( 'tools.php?page=' . self::SCREEN_SLUG . '&tab=settings&llls_notice=settings_saved' ) );
				exit;
			}
		}
	}

	/**
	 * Safely unlink a row inside `post_content`. Keeps the DB row intact if no match was modified.
	 *
	 * @param int $id Link row ID.
	 * @return string Notice slug (`unlinked` or `not_matched`).
	 */
	public static function apply_unlink_row( int $id ): string {
		$row = $id > 0 ? LLLS_DB::get_row( $id ) : null;
		if ( ! is_array( $row ) || (int) ( $row['source_post_id'] ?? 0 ) <= 0 ) {
			return 'not_matched';
		}
		if ( 'woo_external' === (string) ( $row['source_context'] ?? '' ) ) {
			return 'not_matched';
		}
		$post = get_post( (int) $row['source_post_id'] );
		if ( ! $post || ! isset( $post->post_content ) ) {
			return 'not_matched';
		}
		$base_url = function_exists( 'home_url' ) ? (string) home_url( '/' ) : '';
		$rw       = LLLS_Extractor::rewrite_url_in_html( (string) $post->post_content, (string) $row['url'], '', $base_url );
		if ( $rw['changed'] > 0 ) {
			wp_update_post(
				array(
					'ID'           => (int) $post->ID,
					'post_content' => $rw['html'],
				)
			);
			LLLS_DB::delete_row( $id );
			return 'unlinked';
		}
		return 'not_matched';
	}

	/**
	 * Safely replace a URL inside `post_content` or WooCommerce `_product_url` meta.
	 * Keeps the DB row intact whenever nothing matched (`changed === 0`).
	 *
	 * @param int    $id      Link row ID.
	 * @param string $new_url Replacement HTTP(S) URL.
	 * @return string Notice slug (`replaced`, `invalid_url`, or `not_matched`).
	 */
	public static function apply_replace_row( int $id, string $new_url ): string {
		$clean_new = trim( $new_url );
		if ( '' === $clean_new || ! preg_match( '#^https?://#i', $clean_new ) ) {
			return 'invalid_url';
		}
		$row = $id > 0 ? LLLS_DB::get_row( $id ) : null;
		if ( ! is_array( $row ) || (int) ( $row['source_post_id'] ?? 0 ) <= 0 ) {
			return 'not_matched';
		}
		$post_id  = (int) $row['source_post_id'];
		$base_url = function_exists( 'home_url' ) ? (string) home_url( '/' ) : '';

		if ( 'woo_external' === (string) ( $row['source_context'] ?? '' ) && function_exists( 'get_post_meta' ) && function_exists( 'update_post_meta' ) ) {
			$current_meta = (string) get_post_meta( $post_id, '_product_url', true );
			$resolved     = '' !== $current_meta ? LLLS_Extractor::resolve_and_validate( $current_meta, $base_url ) : null;
			if ( $current_meta === (string) $row['url'] || $resolved === (string) $row['url'] ) {
				update_post_meta( $post_id, '_product_url', esc_url_raw( $clean_new ) );
				LLLS_DB::delete_row( $id );
				return 'replaced';
			}
			return 'not_matched';
		}

		$post = get_post( $post_id );
		if ( ! $post || ! isset( $post->post_content ) ) {
			return 'not_matched';
		}
		$rw = LLLS_Extractor::rewrite_url_in_html( (string) $post->post_content, (string) $row['url'], $clean_new, $base_url );
		if ( $rw['changed'] > 0 ) {
			wp_update_post(
				array(
					'ID'           => (int) $post->ID,
					'post_content' => $rw['html'],
				)
			);
			LLLS_DB::delete_row( $id );
			return 'replaced';
		}
		return 'not_matched';
	}

	/**
	 * Neutralize OWASP CWE-1236 spreadsheet formula-injection cells.
	 *
	 * @param mixed $value Cell value.
	 * @return string
	 */
	public static function safe_csv_cell( mixed $value ): string {
		$s = str_replace( array( "\r\n", "\r" ), "\n", (string) $value );
		if ( '' !== $s && 1 === preg_match( '/^[\s\x00-\x1f\x{00A0}\x{FEFF}\x{200B}-\x{200D}]*[=+\-@|]/u', $s ) ) {
			$s = "'" . $s;
		}
		if ( 1 === preg_match( '/\n[=+\-@|]/', $s ) ) {
			$s = (string) preg_replace( '/\n([=+\-@|])/', "\n'$1", $s );
		}
		return $s;
	}

	/**
	 * Stream CWE-1236-safe CSV export of all tracked links.
	 */
	private static function stream_csv_export(): void {
		$rows = LLLS_DB::get_by_tab( 'all', 500 );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="local-link-sentinel-' . gmdate( 'Y-m-d' ) . '.csv"' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Referrer-Policy: no-referrer' );

		$out = fopen( 'php://output', 'w' );
		if ( false === $out ) {
			exit;
		}
		fputcsv( $out, array( 'Category', 'HTTP', 'URL', 'Reason', 'SourcePostID', 'SourceTitle', 'Context', 'RedirectTarget', 'Hops', 'LastCheckedUTC' ), ';' );
		foreach ( $rows as $r ) {
			fputcsv(
				$out,
				array(
					self::safe_csv_cell( $r['category'] ?? '' ),
					(string) (int) ( $r['http_status'] ?? 0 ),
					self::safe_csv_cell( $r['url'] ?? '' ),
					self::safe_csv_cell( $r['reason'] ?? '' ),
					(string) (int) ( $r['source_post_id'] ?? 0 ),
					self::safe_csv_cell( $r['source_post_title'] ?? '' ),
					self::safe_csv_cell( $r['source_context'] ?? '' ),
					self::safe_csv_cell( $r['redirect_target'] ?? '' ),
					(string) (int) ( $r['redirect_hops'] ?? 0 ),
					self::safe_csv_cell( $r['last_checked_at'] ?? '' ),
				),
				';'
			);
		}
		fclose( $out );
		exit;
	}

	/**
	 * Render admin dashboard view.
	 */
	public static function render_dashboard(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'liebreich-local-link-sentinel' ), 403 );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab/notice routing.
		$active_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'dead';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status flag.
		$notice     = isset( $_GET['llls_notice'] ) ? sanitize_key( wp_unslash( $_GET['llls_notice'] ) ) : '';
		$counts     = LLLS_DB::get_counts();
		$settings   = LLLS_Scanner::settings();
		$last_scan  = get_option( LLLS_OPTION_LAST_SCAN, array() );
		$base_url   = admin_url( 'tools.php?page=' . self::SCREEN_SLUG );

		$tabs = apply_filters(
			'llls_admin_tabs',
			array(
				'dead'          => sprintf( /* translators: %d: count */ __( 'Dead Links (%d)', 'liebreich-local-link-sentinel' ), (int) $counts['dead'] ),
				'bot_protected' => sprintf( /* translators: %d: count */ __( 'Bot-Protected — Verify (%d)', 'liebreich-local-link-sentinel' ), (int) $counts['bot_protected'] ),
				'redirect'      => sprintf( /* translators: %d: count */ __( 'Redirects & Chains (%d)', 'liebreich-local-link-sentinel' ), (int) $counts['redirect'] ),
				'settings'      => __( 'Settings & Privacy', 'liebreich-local-link-sentinel' ),
			)
		);
		if ( ! isset( $tabs[ $active_tab ] ) ) {
			$active_tab = 'dead';
		}

		$rows = in_array( $active_tab, array( 'dead', 'bot_protected', 'redirect' ), true )
			? LLLS_DB::get_by_tab( $active_tab, 200 )
			: array();

		include LLLS_PLUGIN_DIR . 'admin/views/dashboard.php';
	}
}
