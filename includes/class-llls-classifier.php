<?php
/**
 * Smart Bot-Blocker & HTTP Status Classifier for Liebreich Local Link & Redirect Sentinel.
 *
 * Solves the #1 complaint against legacy broken-link plugins: WAFs and bot blockers
 * (Cloudflare, Akamai, DataDome, PerimeterX, LinkedIn 999, Amazon 503/captcha, 403/429)
 * are classified strictly as `bot_protected` ("Verify Manually") instead of screaming
 * false-positive "BROKEN"!
 *
 * @package LiebreichLocalLinkSentinel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class LLLS_Classifier
 */
final class LLLS_Classifier {

	public const CAT_OK            = 'ok';
	public const CAT_DEAD          = 'dead';
	public const CAT_BOT_PROTECTED = 'bot_protected';
	public const CAT_REDIRECT      = 'redirect';
	public const CAT_SERVER_ERROR  = 'server_error';
	public const CAT_TRANSIENT     = 'transient';
	public const CAT_LOOP          = 'redirect_loop';

	/**
	 * Lowercase body/header markers indicating WAF, CAPTCHA, or bot-challenge responses.
	 *
	 * @var array<int, string>
	 */
	private const WAF_BODY_MARKERS = array(
		'just a moment...',
		'cf-browser-verification',
		'__cf_chl',
		'attention required! | cloudflare',
		'enable javascript and cookies to continue',
		'checking your browser before accessing',
		'verify you are human',
		'recaptcha',
		'hcaptcha',
		'turnstile',
		'datadome',
		'perimeterx',
		'px-captcha',
		'incapsula incident',
		'_incapsula_resource',
		'access denied - sucuri',
		'automated access to amazon',
		'enter the characters you see below',
		'bot protection',
		'request blocked by security',
	);

	/**
	 * Known high-false-positive social/marketplace hosts that frequently reject HEAD/bot requests.
	 *
	 * @var array<int, string>
	 */
	private const STRICT_BOT_HOSTS = array(
		'linkedin.com',
		'facebook.com',
		'instagram.com',
		'x.com',
		'twitter.com',
		'tiktok.com',
		'amazon.com',
		'amazon.de',
		'amazon.co.uk',
		'amazon.fr',
		'indeed.com',
		'glassdoor.com',
		'xing.com',
	);

	/**
	 * Classify an HTTP probe outcome cleanly into an actionable category.
	 *
	 * @param int                  $status        HTTP status code (0 if transport error).
	 * @param array<string, mixed> $headers       Response headers (case-insensitive lookup performed).
	 * @param string               $body_snippet  Optional first 4-8 KB of response body.
	 * @param string               $error_message Optional transport error string.
	 * @param int                  $redirect_hops Number of hops followed.
	 * @param bool                 $loop_detected True if redirect cycle or hop limit exceeded.
	 * @param string               $host          Target hostname (lowercase).
	 * @return array{category:string, reason:string, retry_after:int}
	 */
	public static function classify(
		int $status,
		array $headers = array(),
		string $body_snippet = '',
		string $error_message = '',
		int $redirect_hops = 0,
		bool $loop_detected = false,
		string $host = ''
	): array {
		$hdrs = self::normalize_headers( $headers );
		$body = strtolower( $body_snippet );
		$err  = strtolower( $error_message );
		$h    = strtolower( ltrim( trim( $host ), '.' ) );

		$retry_after = self::parse_retry_after( (string) ( $hdrs['retry-after'] ?? '' ) );

		// 1. Redirect loop or hop-limit overflow always wins.
		if ( $loop_detected ) {
			return array(
				'category'    => self::CAT_LOOP,
				'reason'      => sprintf( 'Redirect loop or chain exceeded max hops (%d).', $redirect_hops ),
				'retry_after' => 0,
			);
		}

		// 2. Transport / DNS / TLS errors (HTTP status 0).
		if ( 0 === $status ) {
			if ( str_contains( $err, 'could not resolve host' ) || str_contains( $err, 'name or service not known' ) || str_contains( $err, 'nxdomain' ) ) {
				return array(
					'category'    => self::CAT_DEAD,
					'reason'      => 'DNS resolution failed (domain does not resolve).',
					'retry_after' => 0,
				);
			}
			if ( str_contains( $err, 'ssl' ) || str_contains( $err, 'certificate' ) || str_contains( $err, 'curl error 60' ) || str_contains( $err, 'curl error 51' ) ) {
				return array(
					'category'    => self::CAT_DEAD,
					'reason'      => 'TLS/SSL certificate error (expired, mismatched, or invalid chain).',
					'retry_after' => 0,
				);
			}
			if ( str_contains( $err, 'timed out' ) || str_contains( $err, 'curl error 28' ) ) {
				return array(
					'category'    => self::CAT_TRANSIENT,
					'reason'      => 'Connection timed out — queued for polite retry.',
					'retry_after' => 300,
				);
			}
			if ( str_contains( $err, 'refused' ) || str_contains( $err, 'curl error 7' ) ) {
				return array(
					'category'    => self::CAT_DEAD,
					'reason'      => 'Connection refused by remote host.',
					'retry_after' => 0,
				);
			}
			return array(
				'category'    => self::CAT_TRANSIENT,
				'reason'      => '' !== $error_message ? substr( $error_message, 0, 180 ) : 'Unknown transport failure.',
				'retry_after' => 300,
			);
		}

		// 3. Explicit WAF / bot-blocker status codes.
		if ( 999 === $status ) {
			return array(
				'category'    => self::CAT_BOT_PROTECTED,
				'reason'      => 'HTTP 999 — Automated request blocked (typical LinkedIn bot protection). Verify manually in browser.',
				'retry_after' => $retry_after > 0 ? $retry_after : 3600,
			);
		}

		if ( 429 === $status ) {
			return array(
				'category'    => self::CAT_BOT_PROTECTED,
				'reason'      => 'HTTP 429 — Rate-limited by target server (not confirmed broken).',
				'retry_after' => $retry_after > 0 ? $retry_after : 3600,
			);
		}

		if ( 451 === $status ) {
			return array(
				'category'    => self::CAT_BOT_PROTECTED,
				'reason'      => 'HTTP 451 — Unavailable for legal/geo-restriction reasons. Verify manually.',
				'retry_after' => 0,
			);
		}

		$cf_mitigated = strtolower( (string) ( $hdrs['cf-mitigated'] ?? '' ) );
		$server_hdr   = strtolower( (string) ( $hdrs['server'] ?? '' ) );
		$has_waf_hdr  = (
			'challenge' === $cf_mitigated
			|| isset( $hdrs['x-datadome'] )
			|| isset( $hdrs['x-px-cookie'] )
			|| isset( $hdrs['x-sucuri-id'] )
			|| ( isset( $hdrs['cf-ray'] ) && in_array( $status, array( 403, 503 ), true ) )
			|| ( str_contains( $server_hdr, 'cloudflare' ) && in_array( $status, array( 403, 503 ), true ) )
			|| ( str_contains( $server_hdr, 'akamaighost' ) && 403 === $status )
		);

		$has_waf_body = false;
		if ( '' !== $body ) {
			foreach ( self::WAF_BODY_MARKERS as $marker ) {
				if ( str_contains( $body, $marker ) ) {
					$has_waf_body = true;
					break;
				}
			}
		}

		if ( in_array( $status, array( 401, 403, 406 ), true ) ) {
			if ( $has_waf_hdr || $has_waf_body || self::is_strict_bot_host( $h ) ) {
				$reason = sprintf( 'HTTP %d — WAF / bot-blocker challenge detected. Verify manually in browser.', $status );
			} else {
				$reason = sprintf( 'HTTP %d — Access denied / auth required (often blocks automated checks, not a confirmed 404).', $status );
			}
			return array(
				'category'    => self::CAT_BOT_PROTECTED,
				'reason'      => $reason,
				'retry_after' => $retry_after > 0 ? $retry_after : 0,
			);
		}

		if ( 503 === $status && ( $has_waf_hdr || $has_waf_body || self::is_strict_bot_host( $h ) ) ) {
			return array(
				'category'    => self::CAT_BOT_PROTECTED,
				'reason'      => 'HTTP 503 — Bot challenge / temporary interstitial (Cloudflare/Amazon/WAF). Verify manually.',
				'retry_after' => $retry_after > 0 ? $retry_after : 1800,
			);
		}

		// 4. Genuine dead link statuses.
		if ( 404 === $status ) {
			return array(
				'category'    => self::CAT_DEAD,
				'reason'      => 'HTTP 404 — Page or resource not found.',
				'retry_after' => 0,
			);
		}
		if ( 410 === $status ) {
			return array(
				'category'    => self::CAT_DEAD,
				'reason'      => 'HTTP 410 — Permanently removed (Gone).',
				'retry_after' => 0,
			);
		}
		if ( in_array( $status, array( 400, 405, 414 ), true ) ) {
			return array(
				'category'    => self::CAT_BOT_PROTECTED,
				'reason'      => sprintf( 'HTTP %d — Remote server rejected automated probe method.', $status ),
				'retry_after' => 0,
			);
		}
		if ( $status >= 400 && $status < 500 ) {
			return array(
				'category'    => self::CAT_DEAD,
				'reason'      => sprintf( 'HTTP %d — Client error on target URL.', $status ),
				'retry_after' => 0,
			);
		}

		// 5. Server errors (5xx without WAF markers).
		if ( $status >= 500 ) {
			return array(
				'category'    => self::CAT_SERVER_ERROR,
				'reason'      => sprintf( 'HTTP %d — Remote server error (retry later before removing link).', $status ),
				'retry_after' => $retry_after > 0 ? $retry_after : 900,
			);
		}

		// 6. Redirects (when recorded as redirect chain or single redirect hop).
		if ( $status >= 300 && $status < 400 ) {
			return array(
				'category'    => self::CAT_REDIRECT,
				'reason'      => sprintf( 'HTTP %d redirect (%d hop(s)).', $status, max( 1, $redirect_hops ) ),
				'retry_after' => 0,
			);
		}

		// 7. Healthy 2xx response — unless final URL landed cleanly through redirect chain (>= 2 hops).
		if ( $status >= 200 && $status < 300 ) {
			if ( $redirect_hops >= 2 ) {
				return array(
					'category'    => self::CAT_REDIRECT,
					'reason'      => sprintf( 'Healthy final HTTP %d after %d redirect hops — update link to final target.', $status, $redirect_hops ),
					'retry_after' => 0,
				);
			}
			return array(
				'category'    => self::CAT_OK,
				'reason'      => 1 === $redirect_hops
					? sprintf( 'HTTP %d (1 redirect hop).', $status )
					: sprintf( 'HTTP %d OK.', $status ),
				'retry_after' => 0,
			);
		}

		return array(
			'category'    => self::CAT_TRANSIENT,
			'reason'      => sprintf( 'Unexpected HTTP status %d.', $status ),
			'retry_after' => 300,
		);
	}

	/**
	 * Check whether hostname matches known strict bot-blocking domains.
	 *
	 * @param string $host Lowercase hostname.
	 * @return bool
	 */
	public static function is_strict_bot_host( string $host ): bool {
		if ( '' === $host ) {
			return false;
		}
		foreach ( self::STRICT_BOT_HOSTS as $dom ) {
			if ( $host === $dom || str_ends_with( $host, '.' . $dom ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Normalize header keys to lowercase strings.
	 *
	 * @param array<string, mixed> $headers Raw headers map.
	 * @return array<string, string>
	 */
	private static function normalize_headers( array $headers ): array {
		$out = array();
		foreach ( $headers as $k => $v ) {
			$key = strtolower( trim( (string) $k ) );
			if ( is_array( $v ) ) {
				$out[ $key ] = trim( implode( ', ', array_map( 'strval', $v ) ) );
			} else {
				$out[ $key ] = trim( (string) $v );
			}
		}
		return $out;
	}

	/**
	 * Parse Retry-After header (numeric seconds capped safely at 86400).
	 *
	 * @param string $raw Raw header value.
	 * @return int
	 */
	private static function parse_retry_after( string $raw ): int {
		$val = trim( $raw );
		if ( '' !== $val && ctype_digit( $val ) ) {
			return min( 86400, max( 0, (int) $val ) );
		}
		return 0;
	}
}
