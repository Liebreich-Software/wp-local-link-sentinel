# Liebreich Local Link & Redirect Sentinel

![Liebreich Local Link & Redirect Sentinel Banner](wporg-assets/banner-1544x500.png)

**100% local broken link checker for WordPress & WooCommerce (HPOS compatible).**  
Zero cloud account. Zero credit card wall. Zero external telemetry. Zero frontend CSS/JS bloat.

- **Homepage & Documentation:** https://liebreichsoftware.com/de/
- **License:** GPL-2.0-or-later
- **Compatibility:** WordPress `6.2+` (tested up to `7.2`) · PHP `8.1+` · WooCommerce HPOS (`custom_order_tables`)

---

## Why Admins Choose Local-First Checking

- **Smart Bot-Blocker Classifier** — Separates `HTTP 403`, `429` (`Retry-After` respected), `999` (LinkedIn), `451`, `405`, and Cloudflare/Akamai/Amazon WAF challenges into **Bot-Protected — Verify Manually** instead of falsely labeling reachable sites as broken.
- **Confirmed Dead Links First** — Clearly prioritizes genuine `404`, `410 Gone`, DNS NXDOMAIN, expired/invalid TLS certificates, plain `5xx` errors, and redirect loops/multi-hop chains.
- **Polite Shared-Host-Safe Batches** — Configurable batch size (`5–100`), per-host delay (`500–5000 ms`), transient lock protection, deduplication by URL hash, and rotating `llls_scan_cursor` pagination (`ORDER BY ID ASC`) across sites with `> 120` posts.
- **WooCommerce & Content Coverage** — Scans posts, pages, products, images (`<img src>`), embeds (`<iframe>`/`<source>`), WordPress navigation menus, and WooCommerce external/affiliate product URLs (`_product_url`).
- **Honest 1-Click Inline Fixes & Formula-Safe CSV** — Re-check, Dismiss, Unlink (preserves anchor text), Replace URL (raw, `&amp;`-encoded, same-origin relative, and WooCommerce `_product_url` meta — keeps the row if nothing matched!), and CWE-1236-safe CSV export.
- **Clean Uninstall** — Removes only `llls_*` tables, options, transients, and scheduled cron hooks.

![Dead Links Dashboard](wporg-assets/screenshot-1.png)

---

## Download Verified Free Core (`v1.0.0`)

Download `liebreich-local-link-sentinel-1.0.0.zip` and `SHA256SUMS.txt` from the [v1.0.0 Release](https://github.com/Liebreich-Software/wp-local-link-sentinel/releases/tag/v1.0.0).

```bash
sha256sum -c SHA256SUMS.txt
# Expected:
# 769fe796fa45b92a2d90bbe632eae504c3a45ecc1d75ecade158d218e99c5202  liebreich-local-link-sentinel-1.0.0.zip
```

Install via **WordPress Admin → Plugins → Add New → Upload Plugin**, activate, and open **Tools → Link Sentinel**.

---

## Automated Verification (`PHP 8.3.6`)

- `php -l`: `8/8` Free Core PHP files pass.
- Unit & integration suite: `103/103` assertions pass (`0` failures, `0` warnings) across Free Core and extension hooks, covering bot-blocker vs. dead classification, redirect cycle / `max_hops` detection, `HEAD 405 -> GET Range 206` fallback, XXE-safe `DOMDocument` extraction, `&amp;` / relative / WooCommerce `_product_url` rewrites, non-destructive `changed === 0` handling, rotating `> 120`-post cursor pagination, CWE-1236 CSV neutralization, and clean `uninstall.php`.
- WordPress.org Guideline #5 static check: `PASS` (`0` license-key screens, `0` locked features, `0` raw `<script>`/`<link>`/inline `style=`/`on*=` attributes).

---

## Screenshots

| Bot-Protected Queue (Verify Manually) | Local-First Throttling & Privacy Settings |
|---|---|
| ![Bot-Protected Queue](wporg-assets/screenshot-2.png) | ![Settings & Privacy](wporg-assets/screenshot-3.png) |

---

## Notes

- **Optional Separately Distributed Pro Add-On:** This public repository contains **only** the 100% unlocked Free Core (`GPL-2.0-or-later`). Optional agency features (Auto-301/410 Redirect Manager, Bulk CSV/Regex import with rollback, scheduled digest email/webhook alerts, printable A4 reports) are distributed separately outside this repository at [liebreichsoftware.com/de/](https://liebreichsoftware.com/de/).
- **Packaging Note (`v1.0.0`):** The repository root `LICENSE` names `Liebreich Local Link & Redirect Sentinel` cleanly. The byte-exact sealed `v1.0.0` release ZIP retains its reviewed digest (`769fe796...`); a minor copy-paste plugin label inside the ZIP's bundled `LICENSE` file is queued for cleanup in `v1.0.1` prior to WordPress.org SVN tagging.
