<?php
/**
 * Database storage layer for Liebreich Local Link & Redirect Sentinel.
 *
 * Uses strict prepared `$wpdb` queries and zero autoloaded option bloat.
 *
 * @package LiebreichLocalLinkSentinel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class LLLS_DB
 */
final class LLLS_DB {

	/**
	 * Table name with WP prefix.
	 *
	 * @return string
	 */
	public static function table_name(): string {
		global $wpdb;
		return $wpdb->prefix . 'llls_links';
	}

	/**
	 * Create or upgrade the `llls_links` table cleanly using `dbDelta`.
	 */
	public static function create_tables(): void {
		global $wpdb;
		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
			return;
		}
		$table   = self::table_name();
		$charset = method_exists( $wpdb, 'get_charset_collate' ) ? $wpdb->get_charset_collate() : 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';

		$sql = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			url_hash char(64) NOT NULL,
			url text NOT NULL,
			host varchar(191) NOT NULL DEFAULT '',
			source_post_id bigint(20) unsigned NOT NULL DEFAULT 0,
			source_post_title varchar(255) NOT NULL DEFAULT '',
			source_context varchar(32) NOT NULL DEFAULT 'content',
			anchor_text varchar(191) NOT NULL DEFAULT '',
			link_type varchar(16) NOT NULL DEFAULT 'anchor',
			http_status smallint(5) unsigned NOT NULL DEFAULT 0,
			category varchar(24) NOT NULL DEFAULT 'pending',
			reason varchar(255) NOT NULL DEFAULT '',
			redirect_target text NULL,
			redirect_hops tinyint(3) unsigned NOT NULL DEFAULT 0,
			dismissed tinyint(1) unsigned NOT NULL DEFAULT 0,
			retry_after bigint(20) unsigned NOT NULL DEFAULT 0,
			last_checked_at datetime NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY uniq_link_source (url_hash, source_post_id, link_type),
			KEY idx_category (category, dismissed),
			KEY idx_host (host),
			KEY idx_last_checked (last_checked_at)
		) {$charset};";

		if ( defined( 'ABSPATH' ) && is_file( ABSPATH . 'wp-admin/includes/upgrade.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			dbDelta( $sql );
		}
	}

	/**
	 * Upsert a discovered link row (keeps existing status/dismissed flag if already recorded).
	 *
	 * @param array<string, mixed> $row Link descriptor.
	 */
	public static function upsert_discovered( array $row ): void {
		global $wpdb;
		$table = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table.
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO `{$table}` (url_hash, url, host, source_post_id, source_post_title, source_context, anchor_text, link_type, category)
				VALUES (%s, %s, %s, %d, %s, %s, %s, %s, 'pending')
				ON DUPLICATE KEY UPDATE
					source_post_title = VALUES(source_post_title),
					anchor_text = VALUES(anchor_text)",
				(string) $row['url_hash'],
				(string) $row['url'],
				(string) $row['host'],
				(int) $row['source_post_id'],
				substr( (string) $row['source_post_title'], 0, 250 ),
				substr( (string) $row['source_context'], 0, 32 ),
				substr( (string) $row['anchor_text'], 0, 190 ),
				substr( (string) $row['link_type'], 0, 16 )
			)
		);
	}

	/**
	 * Fetch a polite batch of URLs ready to check (pending first, then oldest non-dismissed).
	 *
	 * @param int $limit Batch size.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_next_batch( int $limit = 20 ): array {
		global $wpdb;
		$table = self::table_name();
		$now   = time();
		$lim   = max( 1, min( 100, $limit ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM `{$table}`
				WHERE dismissed = 0 AND (retry_after = 0 OR retry_after <= %d)
				ORDER BY (category = 'pending') DESC, last_checked_at ASC, id ASC
				LIMIT %d",
				$now,
				$lim
			),
			ARRAY_A
		);
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Save probe result for all rows sharing the same `url_hash` (avoids duplicate HTTP probes!).
	 *
	 * @param string               $url_hash SHA-256 of normalized URL.
	 * @param array<string, mixed> $result   Probe outcome.
	 */
	public static function save_probe_result( string $url_hash, array $result ): void {
		global $wpdb;
		$table       = self::table_name();
		$retry_until = (int) ( $result['retry_after'] ?? 0 ) > 0 ? time() + (int) $result['retry_after'] : 0;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table.
		$wpdb->update(
			$table,
			array(
				'http_status'     => (int) ( $result['http_status'] ?? 0 ),
				'category'        => (string) ( $result['category'] ?? 'transient' ),
				'reason'          => substr( (string) ( $result['reason'] ?? '' ), 0, 250 ),
				'redirect_target' => substr( (string) ( $result['redirect_target'] ?? '' ), 0, 2000 ),
				'redirect_hops'   => min( 255, max( 0, (int) ( $result['redirect_hops'] ?? 0 ) ) ),
				'retry_after'     => $retry_until,
				'last_checked_at' => gmdate( 'Y-m-d H:i:s' ),
			),
			array( 'url_hash' => $url_hash ),
			array( '%d', '%s', '%s', '%s', '%d', '%d', '%s' ),
			array( '%s' )
		);
	}

	/**
	 * Query link rows by category tab.
	 *
	 * @param string $tab   Category tab (`dead`, `bot_protected`, `redirect`, `all`).
	 * @param int    $limit Max rows.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_by_tab( string $tab, int $limit = 200 ): array {
		global $wpdb;
		$table = self::table_name();
		$lim   = max( 1, min( 500, $limit ) );
		if ( 'dead' === $tab ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM `{$table}` WHERE dismissed = 0 AND category IN ('dead','redirect_loop','server_error') ORDER BY last_checked_at DESC, id DESC LIMIT %d",
					$lim
				),
				ARRAY_A
			);
		} elseif ( 'bot_protected' === $tab ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM `{$table}` WHERE dismissed = 0 AND category = 'bot_protected' ORDER BY last_checked_at DESC, id DESC LIMIT %d",
					$lim
				),
				ARRAY_A
			);
		} elseif ( 'redirect' === $tab ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM `{$table}` WHERE dismissed = 0 AND category = 'redirect' ORDER BY redirect_hops DESC, id DESC LIMIT %d",
					$lim
				),
				ARRAY_A
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table.
			$rows = $wpdb->get_results(
				$wpdb->prepare( "SELECT * FROM `{$table}` ORDER BY id DESC LIMIT %d", $lim ),
				ARRAY_A
			);
		}
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Fetch aggregate KPI counts by category.
	 *
	 * @return array<string, int>
	 */
	public static function get_counts(): array {
		global $wpdb;
		$table  = self::table_name();
		$counts = array(
			'total'         => 0,
			'dead'          => 0,
			'bot_protected' => 0,
			'redirect'      => 0,
			'ok'            => 0,
			'pending'       => 0,
			'dismissed'     => 0,
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Aggregate counts on plugin-owned table.
		$rows = $wpdb->get_results( "SELECT category, dismissed, COUNT(*) AS cnt FROM `{$table}` GROUP BY category, dismissed", ARRAY_A );
		if ( ! is_array( $rows ) ) {
			return $counts;
		}
		foreach ( $rows as $r ) {
			$c   = (int) ( $r['cnt'] ?? 0 );
			$cat = (string) ( $r['category'] ?? '' );
			$counts['total'] += $c;
			if ( ! empty( $r['dismissed'] ) ) {
				$counts['dismissed'] += $c;
				continue;
			}
			if ( in_array( $cat, array( 'dead', 'redirect_loop', 'server_error' ), true ) ) {
				$counts['dead'] += $c;
			} elseif ( isset( $counts[ $cat ] ) ) {
				$counts[ $cat ] += $c;
			}
		}
		return $counts;
	}

	/**
	 * Fetch a single link row by ID.
	 *
	 * @param int $id Row ID.
	 * @return array<string, mixed>|null
	 */
	public static function get_row( int $id ): ?array {
		global $wpdb;
		$table = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE id = %d", $id ), ARRAY_A );
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Dismiss or restore a row.
	 *
	 * @param int $id        Row ID.
	 * @param int $dismissed 1 to dismiss, 0 to restore.
	 */
	public static function set_dismissed( int $id, int $dismissed = 1 ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table.
		$wpdb->update(
			self::table_name(),
			array( 'dismissed' => $dismissed ? 1 : 0 ),
			array( 'id' => $id ),
			array( '%d' ),
			array( '%d' )
		);
	}

	/**
	 * Delete a row after inline unlink or URL replacement.
	 *
	 * @param int $id Row ID.
	 */
	public static function delete_row( int $id ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table.
		$wpdb->delete( self::table_name(), array( 'id' => $id ), array( '%d' ) );
	}
}
