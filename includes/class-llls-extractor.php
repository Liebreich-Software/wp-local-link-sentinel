<?php
/**
 * Deterministic HTML & URL Extractor for Liebreich Local Link & Redirect Sentinel.
 *
 * Uses XXE-safe `DOMDocument` (`LIBXML_NONET`) to extract anchors, images, iframes,
 * media sources, menus, and WooCommerce external product URLs cleanly.
 *
 * @package LiebreichLocalLinkSentinel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class LLLS_Extractor
 */
final class LLLS_Extractor {

	/**
	 * Extract unique HTTP(S) links from raw post/page HTML.
	 *
	 * @param string $html     HTML content fragment.
	 * @param string $base_url Site base URL for resolving relative paths.
	 * @param bool   $images   Include `<img src>` elements.
	 * @return array<int, array{url:string, url_hash:string, anchor_text:string, link_type:string, host:string}>
	 */
	public static function extract_from_html( string $html, string $base_url, bool $images = true ): array {
		if ( '' === trim( $html ) || ! class_exists( 'DOMDocument' ) ) {
			return array();
		}

		$prev = libxml_use_internal_errors( true );
		$doc  = new DOMDocument( '1.0', 'UTF-8' );
		$wrap = '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>' . $html . '</body></html>';
		$doc->loadHTML( $wrap, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );

		$xpath = new DOMXPath( $doc );
		$found = array();
		$seen  = array();

		$add = static function ( string $raw_url, string $text, string $type ) use ( $base_url, &$found, &$seen ): void {
			$resolved = self::resolve_and_validate( $raw_url, $base_url );
			if ( null === $resolved ) {
				return;
			}
			$hash = hash( 'sha256', $resolved . '|' . $type );
			if ( isset( $seen[ $hash ] ) ) {
				return;
			}
			$seen[ $hash ] = true;
			$host          = strtolower( (string) ( wp_parse_url( $resolved, PHP_URL_HOST ) ?? '' ) );
			$found[]       = array(
				'url'         => $resolved,
				'url_hash'    => hash( 'sha256', $resolved ),
				'anchor_text' => substr( trim( (string) preg_replace( '/\s+/', ' ', $text ) ), 0, 180 ),
				'link_type'   => $type,
				'host'        => $host,
			);
		};

		// 1. Anchor links (<a href>).
		$anchors = $xpath->query( '//a[@href]' );
		if ( $anchors ) {
			foreach ( $anchors as $node ) {
				if ( $node instanceof DOMElement ) {
					$add( $node->getAttribute( 'href' ), (string) $node->textContent, 'anchor' );
				}
			}
		}

		// 2. Images (<img src>).
		if ( $images ) {
			$imgs = $xpath->query( '//img[@src]' );
			if ( $imgs ) {
				foreach ( $imgs as $node ) {
					if ( $node instanceof DOMElement ) {
						$add( $node->getAttribute( 'src' ), (string) $node->getAttribute( 'alt' ), 'image' );
					}
				}
			}
		}

		// 3. Iframes & media sources (<iframe src>, <source src>).
		$embeds = $xpath->query( '//iframe[@src] | //source[@src]' );
		if ( $embeds ) {
			foreach ( $embeds as $node ) {
				if ( $node instanceof DOMElement ) {
					$add( $node->getAttribute( 'src' ), (string) $node->getAttribute( 'title' ), 'embed' );
				}
			}
		}

		return $found;
	}

	/**
	 * Resolve a relative URL and keep ONLY valid `http` / `https` URLs.
	 * Rejects `mailto:`, `tel:`, `javascript:`, `data:`, `#anchors`, and empty values.
	 *
	 * @param string $raw      Raw href/src attribute value.
	 * @param string $base_url Base site URL (e.g. `https://example.com/`).
	 * @return string|null Normalized URL or null if non-HTTP / malformed.
	 */
	public static function resolve_and_validate( string $raw, string $base_url ): ?string {
		$url = trim( html_entity_decode( $raw, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		if ( '' === $url || str_starts_with( $url, '#' ) ) {
			return null;
		}
		if ( preg_match( '/^(mailto|tel|javascript|data|ftp|blob|sms|whatsapp):/i', $url ) ) {
			return null;
		}
		if ( str_starts_with( $url, '//' ) ) {
			$scheme = strtolower( (string) ( wp_parse_url( $base_url, PHP_URL_SCHEME ) ?: 'https' ) );
			$url    = $scheme . ':' . $url;
		} elseif ( ! preg_match( '#^https?://#i', $url ) ) {
			$base_parts = wp_parse_url( $base_url );
			if ( ! is_array( $base_parts ) || empty( $base_parts['scheme'] ) || empty( $base_parts['host'] ) ) {
				return null;
			}
			$origin = strtolower( (string) $base_parts['scheme'] ) . '://' . strtolower( (string) $base_parts['host'] );
			if ( ! empty( $base_parts['port'] ) ) {
				$origin .= ':' . (int) $base_parts['port'];
			}
			if ( str_starts_with( $url, '/' ) ) {
				$url = $origin . $url;
			} else {
				$url = $origin . '/' . ltrim( $url, './' );
			}
		}

		// Strip fragment (#section) before probing.
		$hash_pos = strpos( $url, '#' );
		if ( false !== $hash_pos ) {
			$url = substr( $url, 0, $hash_pos );
		}
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return null;
		}
		$scheme = strtolower( (string) $parts['scheme'] );
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return null;
		}
		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return null;
		}
		if ( strlen( $url ) > 2000 ) {
			return null;
		}
		return $url;
	}

	/**
	 * Safely replace or unlink a URL inside HTML content (handles raw, `&amp;`-encoded,
	 * and same-origin relative URLs when `$base_url` is supplied).
	 *
	 * @param string $html     Original post content HTML.
	 * @param string $old_url  Exact normalized URL to replace or unlink.
	 * @param string $new_url  New URL, or empty string to unlink `<a href>` keeping inner text.
	 * @param string $base_url Optional site base URL for matching relative `/path` forms.
	 * @return array{html:string, changed:int}
	 */
	public static function rewrite_url_in_html( string $html, string $old_url, string $new_url, string $base_url = '' ): array {
		$changed = 0;
		$old     = trim( $old_url );
		$new     = trim( $new_url );
		if ( '' === $old || '' === $html ) {
			return array(
				'html'    => $html,
				'changed' => 0,
			);
		}
		if ( '' !== $new && ! preg_match( '#^https?://#i', $new ) ) {
			return array(
				'html'    => $html,
				'changed' => 0,
			);
		}

		$candidates = array(
			$old,
			htmlspecialchars( $old, ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
			str_replace( '&', '&amp;', $old ),
		);
		if ( '' !== $base_url ) {
			$old_parts  = wp_parse_url( $old );
			$base_parts = wp_parse_url( $base_url );
			if (
				is_array( $old_parts )
				&& is_array( $base_parts )
				&& ! empty( $old_parts['host'] )
				&& ! empty( $base_parts['host'] )
				&& strtolower( (string) $old_parts['host'] ) === strtolower( (string) $base_parts['host'] )
				&& strtolower( (string) ( $old_parts['scheme'] ?? '' ) ) === strtolower( (string) ( $base_parts['scheme'] ?? '' ) )
				&& (int) ( $old_parts['port'] ?? 0 ) === (int) ( $base_parts['port'] ?? 0 )
			) {
				$rel = (string) ( $old_parts['path'] ?? '/' );
				if ( '' !== (string) ( $old_parts['query'] ?? '' ) ) {
					$rel .= '?' . (string) $old_parts['query'];
				}
				$candidates[] = $rel;
				$candidates[] = str_replace( '&', '&amp;', $rel );
				$candidates[] = htmlspecialchars( $rel, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				$proto_rel    = '//' . strtolower( (string) $old_parts['host'] ) . $rel;
				$candidates[] = $proto_rel;
				$candidates[] = str_replace( '&', '&amp;', $proto_rel );
			}
		}
		$candidates = array_values( array_unique( array_filter( $candidates, static fn( string $c ): bool => '' !== $c ) ) );
		// Sort longest-first so full URLs match cleanly before shorter prefixes.
		usort( $candidates, static fn( string $a, string $b ): int => strlen( $b ) <=> strlen( $a ) );
		$alt = implode( '|', array_map( static fn( string $c ): string => preg_quote( $c, '/' ), $candidates ) );

		if ( '' === $new ) {
			// Unlink anchor while preserving inner content.
			$result = preg_replace_callback(
				'/<a\b[^>]*\bhref\s*=\s*(["\'])(?:' . $alt . ')(?:#[^"\']*)?\1[^>]*>(.*?)<\/a>/is',
				static function ( array $m ) use ( &$changed ): string {
					++$changed;
					return $m[2];
				},
				$html
			);
			return array(
				'html'    => is_string( $result ) ? $result : $html,
				'changed' => $changed,
			);
		}

		$safe_new = esc_url_raw( $new );
		$result   = preg_replace_callback(
			'/(\b(?:href|src)\s*=\s*)(["\'])(?:' . $alt . ')(#[^"\']*)?\2/i',
			static function ( array $m ) use ( $safe_new, &$changed ): string {
				++$changed;
				$frag = isset( $m[3] ) ? (string) $m[3] : '';
				return $m[1] . $m[2] . esc_attr( $safe_new . $frag ) . $m[2];
			},
			$html
		);
		return array(
			'html'    => is_string( $result ) ? $result : $html,
			'changed' => $changed,
		);
	}
}
