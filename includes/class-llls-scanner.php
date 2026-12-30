<?php
/**
 * Polite, Throttled Local Link Scanner for Liebreich Local Link & Redirect Sentinel.
 *
 * Uses `wp_safe_remote_head()` with GET-range fallback (manual redirect hops up to max_hops
 * with explicit cycle detection!), per-host cooldown throttling, zero cloud API dependency,
 * and zero false-positive flagging on bot-protected URLs (403/429/999/Cloudflare).
 *
 * @package LiebreichLocalLinkSentinel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class LLLS_Scanner
 */
final class LLLS_Scanner {

	/**
	 * Return plugin settings merged with safe defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function settings(): array {
		$defaults = array(
			'batch_size'        => 20,
			'host_delay_ms'     => 1500,
			'timeout_seconds'   => 6,
			'max_hops'          => 5,
			'check_images'      => 1,
			'check_menus'       => 1,
			'check_woo_ext'     => 1,
			'auto_cron_enabled' => 1,
			'excluded_hosts'    => '',
		);
		$saved = function_exists( 'get_option' ) ? get_option( LLLS_OPTION_SETTINGS, array() ) : array();
		return array_merge( $defaults, is_array( $saved ) ? $saved : array() );
	}

	/**
	 * Parse excluded hosts CSV/newline list.
	 *
	 * @param string $raw Raw exclusion string.
	 * @return array<int, string>
	 */
	public static function parse_excluded_hosts( string $raw ): array {
		$lines = preg_split( '/[\r\n,]+/', strtolower( $raw ) );
		$out   = array();
		foreach ( (array) $lines as $item ) {
			$h = ltrim( trim( (string) $item ), '.' );
			if ( '' !== $h && 1 === preg_match( '/^[a-z0-9.\-]+$/', $h ) ) {
				$out[] = $h;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Check whether a hostname matches the exclusion list.
	 *
	 * @param string             $host     Target hostname.
	 * @param array<int, string> $excluded Excluded host suffixes.
	 * @return bool
	 */
	public static function is_excluded_host( string $host, array $excluded ): bool {
		$h = strtolower( trim( $host ) );
		foreach ( $excluded as $ex ) {
			if ( $h === $ex || str_ends_with( $h, '.' . $ex ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Index links from published posts, pages, products, nav menus, and WooCommerce external URLs.
	 *
	 * @param int $max_posts Max posts scanned per discovery pass.
	 * @return int Number of discovered links queued.
	 */
	public static function index_site_links( int $max_posts = 200 ): int {
		$cfg      = self::settings();
		$excluded = self::parse_excluded_hosts( (string) ( $cfg['excluded_hosts'] ?? '' ) );
		$base_url = function_exists( 'home_url' ) ? (string) home_url( '/' ) : 'https://example.test/';
		$queued   = 0;

		if ( function_exists( 'get_posts' ) ) {
			$post_types = array( 'post', 'page' );
			if ( function_exists( 'post_type_exists' ) && post_type_exists( 'product' ) ) {
				$post_types[] = 'product';
			}
			$page_size = max( 1, min( 500, $max_posts ) );
			$offset    = function_exists( 'get_option' ) ? max( 0, (int) get_option( 'llls_scan_cursor', 0 ) ) : 0;
			$posts     = get_posts(
				array(
					'post_type'      => $post_types,
					'post_status'    => 'publish',
					'posts_per_page' => $page_size,
					'offset'         => $offset,
					'orderby'        => 'ID',
					'order'          => 'ASC',
					'no_found_rows'  => true,
				)
			);
			$posts_arr = is_array( $posts ) ? $posts : array();
			if ( function_exists( 'update_option' ) ) {
				$next_cursor = count( $posts_arr ) < $page_size ? 0 : ( $offset + count( $posts_arr ) );
				update_option( 'llls_scan_cursor', $next_cursor, false );
			}
			foreach ( $posts_arr as $post ) {
				$html  = (string) ( $post->post_content ?? '' );
				$links = LLLS_Extractor::extract_from_html( $html, $base_url, ! empty( $cfg['check_images'] ) );
				foreach ( $links as $lnk ) {
					if ( self::is_excluded_host( $lnk['host'], $excluded ) ) {
						continue;
					}
					$lnk['source_post_id']    = (int) $post->ID;
					$lnk['source_post_title'] = (string) ( $post->post_title ?? '' );
					$lnk['source_context']    = ( 'image' === $lnk['link_type'] ) ? 'media' : 'content';
					LLLS_DB::upsert_discovered( $lnk );
					++$queued;
				}
				// WooCommerce External/Affiliate Product URL support.
				if ( ! empty( $cfg['check_woo_ext'] ) && 'product' === ( $post->post_type ?? '' ) && function_exists( 'get_post_meta' ) ) {
					$ext = (string) get_post_meta( (int) $post->ID, '_product_url', true );
					$res = '' !== $ext ? LLLS_Extractor::resolve_and_validate( $ext, $base_url ) : null;
					if ( null !== $res ) {
						$h = strtolower( (string) ( wp_parse_url( $res, PHP_URL_HOST ) ?? '' ) );
						if ( ! self::is_excluded_host( $h, $excluded ) ) {
							LLLS_DB::upsert_discovered(
								array(
									'url'               => $res,
									'url_hash'          => hash( 'sha256', $res ),
									'host'              => $h,
									'source_post_id'    => (int) $post->ID,
									'source_post_title' => (string) ( $post->post_title ?? '' ),
									'source_context'    => 'woo_external',
									'anchor_text'       => 'External Product URL',
									'link_type'         => 'woo_ext',
								)
							);
							++$queued;
						}
					}
				}
			}
		}

		if ( ! empty( $cfg['check_menus'] ) && function_exists( 'wp_get_nav_menus' ) && function_exists( 'wp_get_nav_menu_items' ) ) {
			foreach ( (array) wp_get_nav_menus() as $menu ) {
				foreach ( (array) wp_get_nav_menu_items( $menu->term_id ) as $item ) {
					$res = LLLS_Extractor::resolve_and_validate( (string) ( $item->url ?? '' ), $base_url );
					if ( null === $res ) {
						continue;
					}
					$h = strtolower( (string) ( wp_parse_url( $res, PHP_URL_HOST ) ?? '' ) );
					if ( self::is_excluded_host( $h, $excluded ) ) {
						continue;
					}
					LLLS_DB::upsert_discovered(
						array(
							'url'               => $res,
							'url_hash'          => hash( 'sha256', $res ),
							'host'              => $h,
							'source_post_id'    => 0,
							'source_post_title' => 'Menu: ' . (string) ( $menu->name ?? '' ),
							'source_context'    => 'menu',
							'anchor_text'       => (string) ( $item->title ?? '' ),
							'link_type'         => 'menu',
						)
					);
					++$queued;
				}
			}
		}

		return $queued;
	}

	/**
	 * Probe a single URL safely with HEAD -> GET-range fallback and explicit redirect cycle detection.
	 *
	 * @param string        $url     URL to probe.
	 * @param int           $timeout Timeout seconds.
	 * @param int           $max_hop Maximum redirect hops.
	 * @param callable|null $fetcher Optional test-injection fetcher fn(string $method, string $url, array $args): array|WP_Error.
	 * @return array{http_status:int, category:string, reason:string, redirect_target:string, redirect_hops:int, retry_after:int}
	 */
	public static function probe_url( string $url, int $timeout = 6, int $max_hop = 5, ?callable $fetcher = null ): array {
		$current   = $url;
		$visited   = array( $current => true );
		$hops      = 0;
		$first_hop = '';
		$http_call = $fetcher ?? static function ( string $method, string $target, array $args ) {
			if ( 'HEAD' === $method ) {
				return wp_safe_remote_head( $target, $args );
			}
			return wp_safe_remote_get( $target, $args );
		};

		$base_args = array(
			'timeout'     => max( 2, min( 15, $timeout ) ),
			'redirection' => 0,
			'sslverify'   => true,
			'user-agent'  => 'LiebreichLinkSentinel/' . ( defined( 'LLLS_VERSION' ) ? LLLS_VERSION : '1.0.0' ) . ' (+local-check)',
		);

		while ( true ) {
			$host = strtolower( (string) ( wp_parse_url( $current, PHP_URL_HOST ) ?? '' ) );
			$resp = $http_call( 'HEAD', $current, $base_args );

			$code    = 0;
			$headers = array();
			$body    = '';
			$err_msg = '';

			if ( is_wp_error( $resp ) ) {
				$err_msg = (string) $resp->get_error_message();
				$cls     = LLLS_Classifier::classify( 0, array(), '', $err_msg, $hops, false, $host );
				return array(
					'http_status'     => 0,
					'category'        => $cls['category'],
					'reason'          => $cls['reason'],
					'redirect_target' => $first_hop,
					'redirect_hops'   => $hops,
					'retry_after'     => $cls['retry_after'],
				);
			}

			$code    = (int) ( $resp['response']['code'] ?? 0 );
			$headers = is_array( $resp['headers'] ?? null ) ? $resp['headers'] : ( is_object( $resp['headers'] ?? null ) && method_exists( $resp['headers'], 'getAll' ) ? (array) $resp['headers']->getAll() : array() );

			// GET-range fallback whenever server rejects HEAD (405/501/400/403/404 quirk!).
			if ( in_array( $code, array( 400, 403, 405, 501, 503 ), true ) ) {
				$get_args                          = $base_args;
				$get_args['limit_response_size']   = 8192;
				$get_args['headers']               = array( 'Range' => 'bytes=0-4095' );
				$get_resp                          = $http_call( 'GET', $current, $get_args );
				if ( ! is_wp_error( $get_resp ) ) {
					$code    = (int) ( $get_resp['response']['code'] ?? $code );
					$headers = is_array( $get_resp['headers'] ?? null ) ? $get_resp['headers'] : ( is_object( $get_resp['headers'] ?? null ) && method_exists( $get_resp['headers'], 'getAll' ) ? (array) $get_resp['headers']->getAll() : array() );
					$body    = substr( (string) ( $get_resp['body'] ?? '' ), 0, 4096 );
				}
			}

			if ( $code >= 300 && $code < 400 ) {
				$loc = '';
				foreach ( $headers as $hk => $hv ) {
					if ( 'location' === strtolower( (string) $hk ) ) {
						$loc = trim( is_array( $hv ) ? (string) reset( $hv ) : (string) $hv );
						break;
					}
				}
				if ( '' === $loc ) {
					$cls = LLLS_Classifier::classify( $code, $headers, $body, '', $hops, false, $host );
					return array(
						'http_status'     => $code,
						'category'        => $cls['category'],
						'reason'          => $cls['reason'],
						'redirect_target' => $first_hop,
						'redirect_hops'   => $hops,
						'retry_after'     => $cls['retry_after'],
					);
				}

				$next = LLLS_Extractor::resolve_and_validate( $loc, $current );
				if ( null === $next ) {
					return array(
						'http_status'     => $code,
						'category'        => LLLS_Classifier::CAT_DEAD,
						'reason'          => 'Redirect points to invalid or non-HTTP target.',
						'redirect_target' => substr( $loc, 0, 300 ),
						'redirect_hops'   => $hops + 1,
						'retry_after'     => 0,
					);
				}

				if ( '' === $first_hop ) {
					$first_hop = $next;
				}
				++$hops;

				// Detect exact cycle OR excessive hop chain!
				if ( isset( $visited[ $next ] ) || $hops > max( 1, $max_hop ) ) {
					$cls = LLLS_Classifier::classify( $code, $headers, $body, '', $hops, true, $host );
					return array(
						'http_status'     => $code,
						'category'        => $cls['category'],
						'reason'          => $cls['reason'],
						'redirect_target' => $next,
						'redirect_hops'   => $hops,
						'retry_after'     => 0,
					);
				}

				$visited[ $next ] = true;
				$current          = $next;
				continue;
			}

			$cls = LLLS_Classifier::classify( $code, $headers, $body, '', $hops, false, $host );
			return array(
				'http_status'     => $code,
				'category'        => $cls['category'],
				'reason'          => $cls['reason'],
				'redirect_target' => $hops > 0 ? $current : '',
				'redirect_hops'   => $hops,
				'retry_after'     => $cls['retry_after'],
			);
		}
	}

	/**
	 * Execute a polite cron batch respecting transient locking and per-host delays.
	 *
	 * @param bool $force Bypass `auto_cron_enabled` check for manual admin batch runs.
	 * @return array<string, mixed>
	 */
	public static function run_scheduled_batch( bool $force = false ): array {
		$cfg = self::settings();
		if ( ! $force && empty( $cfg['auto_cron_enabled'] ) ) {
			return array( 'skipped' => 'disabled' );
		}
		if ( function_exists( 'get_transient' ) && get_transient( 'llls_scan_lock' ) ) {
			return array( 'skipped' => 'locked' );
		}
		if ( function_exists( 'set_transient' ) ) {
			set_transient( 'llls_scan_lock', 1, 180 );
		}

		try {
			$discovered = self::index_site_links( 120 );
			$batch      = LLLS_DB::get_next_batch( (int) ( $cfg['batch_size'] ?? 20 ) );
			$probed     = 0;
			$dead_found = 0;
			$bot_found  = 0;
			$seen_hosts = array();
			$delay_us   = max( 0, min( 5000, (int) ( $cfg['host_delay_ms'] ?? 1500 ) ) ) * 1000;

			foreach ( $batch as $row ) {
				$hash = (string) ( $row['url_hash'] ?? '' );
				$url  = (string) ( $row['url'] ?? '' );
				$host = (string) ( $row['host'] ?? '' );
				if ( '' === $hash || '' === $url ) {
					continue;
				}
				// Polite per-host gap inside the same batch.
				if ( isset( $seen_hosts[ $host ] ) && $delay_us > 0 ) {
					usleep( $delay_us );
				}
				$seen_hosts[ $host ] = true;

				$res = self::probe_url( $url, (int) ( $cfg['timeout_seconds'] ?? 6 ), (int) ( $cfg['max_hops'] ?? 5 ) );
				LLLS_DB::save_probe_result( $hash, $res );
				++$probed;
				if ( in_array( $res['category'], array( 'dead', 'redirect_loop', 'server_error' ), true ) ) {
					++$dead_found;
				} elseif ( 'bot_protected' === $res['category'] ) {
					++$bot_found;
				}
			}

			$summary = array(
				'finished_at' => gmdate( 'Y-m-d H:i:s' ),
				'discovered'  => $discovered,
				'probed'      => $probed,
				'dead_in_run' => $dead_found,
				'bot_in_run'  => $bot_found,
				'counts'      => LLLS_DB::get_counts(),
			);
			if ( function_exists( 'update_option' ) ) {
				update_option( LLLS_OPTION_LAST_SCAN, $summary, false );
			}

			/**
			 * Extension hook fired after each batch (used by Pro add-on for digest alerts).
			 *
			 * @param array<string, mixed> $summary Batch summary metrics.
			 */
			do_action( 'llls_scan_batch_completed', $summary );

			return $summary;
		} finally {
			if ( function_exists( 'delete_transient' ) ) {
				delete_transient( 'llls_scan_lock' );
			}
		}
	}
}
