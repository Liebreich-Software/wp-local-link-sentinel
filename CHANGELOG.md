# Changelog — Liebreich Local Link & Redirect Sentinel

## 1.0.1 — 2026-12-30
- Replaced short license notice with canonical full GNU General Public License Version 2 (`LICENSE`, FSF text) cleanly matching `Liebreich Local Link & Redirect Sentinel`.
- Zero functional or hook changes from audited `1.0.0` Free Core.

## 1.0.0 — 2026-12-30
- Initial WordPress.org Free Core release (100% unlocked, zero cloud account, zero credit card, zero telemetry).
- Smart bot-blocker classifier separating `403`, `429`, `999`, `451`, and Cloudflare/Akamai/Amazon WAF challenges from genuine `404`, `410`, DNS NXDOMAIN, TLS, and redirect-loop failures.
- Polite hourly WP-Cron batch scanner (`wp_safe_remote_head()` with `GET`-range fallback and manual hop cycle detection).
- WooCommerce HPOS (`custom_order_tables`) compatibility plus menu, image, embed, and WooCommerce external product URL extraction.
- Inline re-check, dismiss, unlink, URL replace, and CWE-1236 formula-safe CSV export.
- Clean `uninstall.php` removing only `llls_*` tables, options, transients, and scheduled hooks.
