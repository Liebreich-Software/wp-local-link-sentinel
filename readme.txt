=== Liebreich Local Link & Redirect Sentinel ===
Contributors: liebreichsoftware
Tags: broken-link-checker, link-checker, 404, seo, woocommerce
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

100% local broken link checker: zero account, zero cloud, smart bot-blocker filter (403/429 != broken), polite batches & HPOS support.

== Description ==

**Stop creating mandatory cloud accounts or feeding a credit card just to check dead links on your own WordPress site.**

**Liebreich Local Link & Redirect Sentinel** runs **100% locally inside WordPress PHP** using polite, throttled background batches (`wp_safe_remote_head()` with automatic `GET`-range fallback). No cloud account, no credit card wall, no forced SaaS banners, no hidden uninstall traps, and zero external telemetry.

= Why Admins Switch to Local Link & Redirect Sentinel =

* **Smart Bot-Blocker Classifier (Fewer False Positives)** — Cloudflare, Akamai, DataDome, LinkedIn (`HTTP 999`), Amazon (`503` challenge), `403`, and `429` rate-limits are cleanly separated into **"Bot-Protected — Verify Manually"** instead of falsely screaming `BROKEN`!
* **Real Dead Links First** — Clearly flags genuine `404`, `410 Gone`, DNS NXDOMAIN, expired/invalid TLS certificates, and redirect loops/chains (`>= 2` hops).
* **Polite Shared-Host-Safe Batches** — Configurable batch size (`5–100` URLs), per-host delay (`500–5000 ms`), transient lock protection, and automatic deduplication so identical URLs across 50 posts are only probed once.
* **WooCommerce & Menu Ready** — Scans posts, pages, products, images (`<img src>`), embeds (`<iframe>`/`<source>`), WordPress navigation menus, and WooCommerce external/affiliate product URLs (`_product_url`). Declares **HPOS (`custom_order_tables`)** compatibility.
* **1-Click Inline Fixes & Formula-Safe CSV Export** — Re-check, Dismiss/Ignore, Unlink (keeps anchor text), inline Replace URL directly inside `post_content`, and export CWE-1236-safe CSV files.
* **100% Unlocked Free Core** — Zero license-key screens, zero locked code, zero nag popups, and zero frontend JS/CSS loaded on visitor pages.

= Optional Separate Pro Add-On =

This WordPress.org plugin contains **zero trialware and zero locked features**. Agencies and high-traffic stores needing an Auto-301/410 Redirect Manager (with loop detector), bulk CSV/Regex redirect import/export with rollback, scheduled weekly digest email/webhook alerts, or printable White-Label A4 Client Reports can review the separately distributed Pro add-on at [liebreichsoftware.com/de/](https://liebreichsoftware.com/de/).

== Installation ==

1. Upload `liebreich-local-link-sentinel` to `/wp-content/plugins/`, or install via **Plugins → Add New**.
2. Activate the plugin (requires PHP 8.1+; WordPress 6.2+).
3. Open **Tools → Link Sentinel** and click **Scan Next Batch Now**.
4. Review genuine **Dead Links** separately from **Bot-Protected — Verify Manually** and **Redirects & Chains**.

== Frequently Asked Questions ==

= Does this plugin require a cloud account or credit card? =

**No.** Zero account, zero API key, zero credit card, and zero third-party link-checking servers. Every check runs directly from your own WordPress server.

= Why does it have a "Bot-Protected — Verify Manually" tab? =

Major sites (LinkedIn, Amazon, Cloudflare-protected SaaS docs) deliberately block automated requests with `HTTP 403`, `429`, `503` challenges, or `999`. Legacy link checkers mislabel those as broken. Separating them saves hours of chasing false positives.

= Does it slow down my storefront or visitor pages? =

**No.** Zero CSS or JavaScript is loaded on frontend pages. Background scans run in small polite hourly cron batches with per-host delays.

= Are any features locked behind a license key? =

**No.** Every line of code shipped in this WordPress.org plugin is 100% free and unlocked forever.

== Screenshots ==

1. Dead Links dashboard with smart Bot-Protected separation, KPI strip, and one-click batch scan.
2. Bot-Protected (Verify Manually) queue filtering out Cloudflare, LinkedIn 999, 403, and 429 false positives.
3. Polite batch throttling, exclusion hosts, and 100% local-first privacy settings.

== Changelog ==

= 1.0.1 =
* Bundled canonical full GNU GPLv2 license text (`LICENSE`) cleanly matching `Liebreich Local Link & Redirect Sentinel`.
* No functional changes from verified `1.0.0` Free Core (WordPress.org Guideline #5 clean, HPOS compatible).

= 1.0.0 =
* Initial WordPress.org Free Core release (zero trialware, zero cloud account, zero telemetry).
* Smart bot-blocker classifier separating `403`/`429`/`999`/WAF challenges from real `404`/`410`/DNS/SSL/loop errors.
* Polite hourly cron batch scanner (`wp_safe_remote_head()` + `GET`-range fallback) with WooCommerce HPOS support.
* Inline unlink, URL replace, re-check, dismiss, and CWE-1236-safe CSV export.
* Clean `uninstall.php` removing only `llls_*` tables, options, transients, and cron hooks.

== Upgrade Notice ==

= 1.0.1 =
License packaging hygiene update bundling the canonical GNU GPLv2 text. Safe drop-in replacement for 1.0.0.

= 1.0.0 =
Initial release. Requires PHP 8.1+ and WordPress 6.2+ (tested up to WordPress 7.2 and WooCommerce 11.4, HPOS compatible).
