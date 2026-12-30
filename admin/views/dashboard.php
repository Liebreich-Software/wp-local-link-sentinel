<?php
/**
 * Apple-Light-Glass Admin Dashboard for Liebreich Local Link & Redirect Sentinel.
 *
 * Strictly zero inline styles/handlers, zero external CDNs, zero nag banners,
 * zero trialware / license-key screens (WordPress.org Guideline #5 clean).
 *
 * @package LiebreichLocalLinkSentinel
 * @var string                          $active_tab
 * @var string                          $notice
 * @var array<string, int>              $counts
 * @var array<string, mixed>            $settings
 * @var array<string, mixed>            $last_scan
 * @var string                          $base_url
 * @var array<string, string>           $tabs
 * @var array<int, array<string,mixed>> $rows
 */

defined( 'ABSPATH' ) || exit;

$llls_nonce_url = static function ( string $query ) use ( $base_url ): string {
	return wp_nonce_url( $base_url . '&' . $query, LLLS_Admin::NONCE_ACTION );
};
$llls_notice_map = array(
	'updated'        => __( 'Link status updated.', 'liebreich-local-link-sentinel' ),
	'batch_done'     => __( 'Batch scan completed cleanly.', 'liebreich-local-link-sentinel' ),
	'unlinked'       => __( 'Link removed while keeping anchor text.', 'liebreich-local-link-sentinel' ),
	'replaced'       => __( 'URL replaced inside post content or WooCommerce product URL.', 'liebreich-local-link-sentinel' ),
	'not_matched'    => __( 'URL was not found in the stored content or product meta — row kept for manual review.', 'liebreich-local-link-sentinel' ),
	'invalid_url'    => __( 'Replacement URL must start with http:// or https://.', 'liebreich-local-link-sentinel' ),
	'settings_saved' => __( 'Throttling & scope settings saved.', 'liebreich-local-link-sentinel' ),
);
$llls_warn_notices = array( 'not_matched', 'invalid_url' );
?>
<div class="wrap llls-wrap">
	<header class="llls-header">
		<div>
			<h1><?php esc_html_e( 'Local Link & Redirect Sentinel', 'liebreich-local-link-sentinel' ); ?></h1>
			<p class="llls-subtitle">
				<?php esc_html_e( '100% local broken link checker with smart bot-blocker filtering. Zero cloud account, zero credit card, zero telemetry.', 'liebreich-local-link-sentinel' ); ?>
			</p>
		</div>
		<div class="llls-header-actions">
			<span class="llls-pill llls-pill-ok"><?php esc_html_e( '100% Local · Free Core', 'liebreich-local-link-sentinel' ); ?></span>
			<form method="post" action="<?php echo esc_url( $base_url ); ?>" class="llls-inline-form">
				<?php wp_nonce_field( LLLS_Admin::NONCE_ACTION, 'llls_nonce' ); ?>
				<input type="hidden" name="llls_post_action" value="run_batch" />
				<button type="submit" class="llls-btn-primary"><?php esc_html_e( 'Scan Next Batch Now', 'liebreich-local-link-sentinel' ); ?></button>
			</form>
			<a class="button" href="<?php echo esc_url( $llls_nonce_url( 'llls_action=export_csv' ) ); ?>"><?php esc_html_e( 'Export CSV', 'liebreich-local-link-sentinel' ); ?></a>
		</div>
	</header>

	<?php if ( '' !== $notice && isset( $llls_notice_map[ $notice ] ) ) : ?>
		<div class="<?php echo esc_attr( in_array( $notice, $llls_warn_notices, true ) ? 'llls-callout llls-callout-amber' : 'llls-notice llls-notice-ok' ); ?>" role="status">
			<?php echo esc_html( $llls_notice_map[ $notice ] ); ?>
		</div>
	<?php endif; ?>

	<div class="llls-kpi-grid">
		<div class="llls-card llls-kpi">
			<span class="llls-kpi-label"><?php esc_html_e( 'Confirmed Dead / Loops', 'liebreich-local-link-sentinel' ); ?></span>
			<strong class="llls-kpi-value llls-text-crit"><?php echo esc_html( (string) (int) ( $counts['dead'] ?? 0 ) ); ?></strong>
			<span class="llls-kpi-meta"><?php esc_html_e( '404, 410, DNS, TLS, 5xx & loops', 'liebreich-local-link-sentinel' ); ?></span>
		</div>
		<div class="llls-card llls-kpi">
			<span class="llls-kpi-label"><?php esc_html_e( 'Bot-Protected (Verify)', 'liebreich-local-link-sentinel' ); ?></span>
			<strong class="llls-kpi-value llls-text-warn"><?php echo esc_html( (string) (int) ( $counts['bot_protected'] ?? 0 ) ); ?></strong>
			<span class="llls-kpi-meta"><?php esc_html_e( '403, 429, 999 & WAF challenges', 'liebreich-local-link-sentinel' ); ?></span>
		</div>
		<div class="llls-card llls-kpi">
			<span class="llls-kpi-label"><?php esc_html_e( 'Redirects & Chains', 'liebreich-local-link-sentinel' ); ?></span>
			<strong class="llls-kpi-value llls-text-info"><?php echo esc_html( (string) (int) ( $counts['redirect'] ?? 0 ) ); ?></strong>
			<span class="llls-kpi-meta"><?php esc_html_e( 'Multi-hop chains worth flattening', 'liebreich-local-link-sentinel' ); ?></span>
		</div>
		<div class="llls-card llls-kpi">
			<span class="llls-kpi-label"><?php esc_html_e( 'Healthy / Pending', 'liebreich-local-link-sentinel' ); ?></span>
			<strong class="llls-kpi-value llls-text-ok"><?php echo esc_html( (string) (int) ( $counts['ok'] ?? 0 ) ); ?> <small>/ <?php echo esc_html( (string) (int) ( $counts['pending'] ?? 0 ) ); ?></small></strong>
			<span class="llls-kpi-meta">
				<?php
				echo esc_html(
					! empty( $last_scan['finished_at'] )
						? sprintf( /* translators: %s: UTC timestamp */ __( 'Last batch: %s UTC', 'liebreich-local-link-sentinel' ), (string) $last_scan['finished_at'] )
						: __( 'Ready for first local batch', 'liebreich-local-link-sentinel' )
				);
				?>
			</span>
		</div>
	</div>

	<nav class="llls-tabs" aria-label="<?php esc_attr_e( 'Sentinel Sections', 'liebreich-local-link-sentinel' ); ?>">
		<?php foreach ( $tabs as $llls_slug => $llls_label ) : ?>
			<a href="<?php echo esc_url( $base_url . '&tab=' . rawurlencode( (string) $llls_slug ) ); ?>" class="llls-tab <?php echo esc_attr( $active_tab === $llls_slug ? 'is-active' : '' ); ?>">
				<?php echo esc_html( (string) $llls_label ); ?>
			</a>
		<?php endforeach; ?>
	</nav>

	<?php if ( in_array( $active_tab, array( 'dead', 'bot_protected', 'redirect' ), true ) ) : ?>
		<section class="llls-card">
			<?php if ( 'bot_protected' === $active_tab ) : ?>
				<div class="llls-callout llls-callout-amber">
					<strong><?php esc_html_e( 'Why these are NOT marked broken:', 'liebreich-local-link-sentinel' ); ?></strong>
					<?php esc_html_e( 'Hosts like LinkedIn (HTTP 999), Cloudflare, Akamai, and Amazon often block automated HEAD/GET checks with 403, 429, or CAPTCHA pages even when visitors load them normally. Open to verify manually or dismiss.', 'liebreich-local-link-sentinel' ); ?>
				</div>
			<?php endif; ?>

			<?php if ( empty( $rows ) ) : ?>
				<p class="llls-empty"><?php esc_html_e( 'No URLs in this view yet. Click "Scan Next Batch Now" above to index and probe your site links politely.', 'liebreich-local-link-sentinel' ); ?></p>
			<?php else : ?>
				<div class="llls-table-scroll">
					<table class="widefat striped llls-table">
						<thead>
							<tr>
								<th scope="col"><?php esc_html_e( 'Status', 'liebreich-local-link-sentinel' ); ?></th>
								<th scope="col"><?php esc_html_e( 'URL & Diagnostics', 'liebreich-local-link-sentinel' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Source', 'liebreich-local-link-sentinel' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Actions', 'liebreich-local-link-sentinel' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $rows as $llls_row ) : ?>
								<?php
								$llls_id     = (int) ( $llls_row['id'] ?? 0 );
								$llls_status = (int) ( $llls_row['http_status'] ?? 0 );
								$llls_cat    = (string) ( $llls_row['category'] ?? '' );
								$llls_pill   = 'bot_protected' === $llls_cat ? 'llls-pill-warn' : ( 'redirect' === $llls_cat ? 'llls-pill-info' : 'llls-pill-crit' );
								$llls_url    = (string) ( $llls_row['url'] ?? '' );
								$llls_target = (string) ( $llls_row['redirect_target'] ?? '' );
								$llls_post   = (int) ( $llls_row['source_post_id'] ?? 0 );
								?>
								<tr>
									<td>
										<span class="llls-pill <?php echo esc_attr( $llls_pill ); ?>">
											<?php echo esc_html( $llls_status > 0 ? 'HTTP ' . $llls_status : strtoupper( $llls_cat ) ); ?>
										</span>
										<?php if ( ! empty( $llls_row['redirect_hops'] ) ) : ?>
											<div class="llls-meta"><?php echo esc_html( sprintf( /* translators: %d: hop count */ __( '%d hop(s)', 'liebreich-local-link-sentinel' ), (int) $llls_row['redirect_hops'] ) ); ?></div>
										<?php endif; ?>
									</td>
									<td>
										<a href="<?php echo esc_url( $llls_url ); ?>" target="_blank" rel="noopener noreferrer" class="llls-url-link"><?php echo esc_html( $llls_url ); ?></a>
										<div class="llls-meta"><?php echo esc_html( (string) ( $llls_row['reason'] ?? '' ) ); ?></div>
										<?php if ( '' !== $llls_target ) : ?>
											<div class="llls-meta"><strong><?php esc_html_e( 'Target:', 'liebreich-local-link-sentinel' ); ?></strong> <code><?php echo esc_html( $llls_target ); ?></code></div>
										<?php endif; ?>
									</td>
									<td>
										<strong><?php echo esc_html( (string) ( $llls_row['source_post_title'] ?? 'Site' ) ); ?></strong>
										<div class="llls-meta"><code><?php echo esc_html( (string) ( $llls_row['source_context'] ?? 'content' ) ); ?></code></div>
									</td>
									<td class="llls-actions-cell">
										<div class="llls-row-actions">
											<a class="button button-small" href="<?php echo esc_url( $llls_nonce_url( 'llls_action=recheck&id=' . $llls_id ) ); ?>"><?php esc_html_e( 'Re-check', 'liebreich-local-link-sentinel' ); ?></a>
											<a class="button button-small" href="<?php echo esc_url( $llls_nonce_url( 'llls_action=dismiss&id=' . $llls_id ) ); ?>"><?php esc_html_e( 'Dismiss', 'liebreich-local-link-sentinel' ); ?></a>
											<?php if ( $llls_post > 0 && 'anchor' === (string) ( $llls_row['link_type'] ?? '' ) ) : ?>
												<a class="button button-small" href="<?php echo esc_url( $llls_nonce_url( 'llls_action=unlink&id=' . $llls_id ) ); ?>"><?php esc_html_e( 'Unlink', 'liebreich-local-link-sentinel' ); ?></a>
											<?php endif; ?>
											<?php
											$llls_extra = apply_filters( 'llls_row_actions', array(), $llls_row );
											foreach ( (array) $llls_extra as $llls_act ) {
												if ( is_array( $llls_act ) && ! empty( $llls_act['url'] ) && ! empty( $llls_act['label'] ) ) {
													echo '<a class="button button-small button-primary" href="' . esc_url( (string) $llls_act['url'] ) . '">' . esc_html( (string) $llls_act['label'] ) . '</a>';
												}
											}
											?>
										</div>
										<?php if ( $llls_post > 0 ) : ?>
											<details class="llls-replace-box">
												<summary><?php esc_html_e( 'Replace URL', 'liebreich-local-link-sentinel' ); ?></summary>
												<form method="post" action="<?php echo esc_url( $base_url ); ?>" class="llls-replace-form">
													<?php wp_nonce_field( LLLS_Admin::NONCE_ACTION, 'llls_nonce' ); ?>
													<input type="hidden" name="llls_post_action" value="replace_url" />
													<input type="hidden" name="link_id" value="<?php echo esc_attr( (string) $llls_id ); ?>" />
													<label class="screen-reader-text" for="llls-new-<?php echo esc_attr( (string) $llls_id ); ?>"><?php esc_html_e( 'Replacement URL', 'liebreich-local-link-sentinel' ); ?></label>
													<input id="llls-new-<?php echo esc_attr( (string) $llls_id ); ?>" type="url" name="new_url" placeholder="https://" value="<?php echo esc_attr( $llls_target ); ?>" required />
													<button type="submit" class="button button-small button-primary"><?php esc_html_e( 'Apply', 'liebreich-local-link-sentinel' ); ?></button>
												</form>
											</details>
										<?php endif; ?>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		</section>
	<?php elseif ( 'settings' === $active_tab ) : ?>
		<div class="llls-two-col">
			<section class="llls-card">
				<h2><?php esc_html_e( 'Polite Batch & Scanner Settings', 'liebreich-local-link-sentinel' ); ?></h2>
				<form method="post" action="<?php echo esc_url( $base_url ); ?>">
					<?php wp_nonce_field( LLLS_Admin::NONCE_ACTION, 'llls_nonce' ); ?>
					<input type="hidden" name="llls_post_action" value="save_settings" />
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="llls_batch_size"><?php esc_html_e( 'Batch Size (URLs/run)', 'liebreich-local-link-sentinel' ); ?></label></th>
							<td><input id="llls_batch_size" name="batch_size" type="number" min="5" max="100" value="<?php echo esc_attr( (string) (int) $settings['batch_size'] ); ?>" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="llls_host_delay_ms"><?php esc_html_e( 'Per-Host Delay (ms)', 'liebreich-local-link-sentinel' ); ?></label></th>
							<td><input id="llls_host_delay_ms" name="host_delay_ms" type="number" min="500" max="5000" step="100" value="<?php echo esc_attr( (string) (int) $settings['host_delay_ms'] ); ?>" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="llls_timeout"><?php esc_html_e( 'HTTP Timeout (seconds)', 'liebreich-local-link-sentinel' ); ?></label></th>
							<td><input id="llls_timeout" name="timeout_seconds" type="number" min="2" max="15" value="<?php echo esc_attr( (string) (int) $settings['timeout_seconds'] ); ?>" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="llls_max_hops"><?php esc_html_e( 'Max Redirect Hops', 'liebreich-local-link-sentinel' ); ?></label></th>
							<td><input id="llls_max_hops" name="max_hops" type="number" min="1" max="10" value="<?php echo esc_attr( (string) (int) $settings['max_hops'] ); ?>" /></td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Content Scope', 'liebreich-local-link-sentinel' ); ?></th>
							<td>
								<label><input type="checkbox" name="check_images" value="1" <?php checked( ! empty( $settings['check_images'] ) ); ?> /> <?php esc_html_e( 'Check images (<img src>)', 'liebreich-local-link-sentinel' ); ?></label><br />
								<label><input type="checkbox" name="check_menus" value="1" <?php checked( ! empty( $settings['check_menus'] ) ); ?> /> <?php esc_html_e( 'Check navigation menus', 'liebreich-local-link-sentinel' ); ?></label><br />
								<label><input type="checkbox" name="check_woo_ext" value="1" <?php checked( ! empty( $settings['check_woo_ext'] ) ); ?> /> <?php esc_html_e( 'Check WooCommerce external product URLs', 'liebreich-local-link-sentinel' ); ?></label><br />
								<label><input type="checkbox" name="auto_cron_enabled" value="1" <?php checked( ! empty( $settings['auto_cron_enabled'] ) ); ?> /> <?php esc_html_e( 'Enable hourly polite WP-Cron batches', 'liebreich-local-link-sentinel' ); ?></label>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="llls_excluded_hosts"><?php esc_html_e( 'Excluded Hosts (one per line)', 'liebreich-local-link-sentinel' ); ?></label></th>
							<td><textarea id="llls_excluded_hosts" name="excluded_hosts" rows="4" class="large-text code"><?php echo esc_textarea( (string) $settings['excluded_hosts'] ); ?></textarea></td>
						</tr>
					</table>
					<?php submit_button( __( 'Save Settings', 'liebreich-local-link-sentinel' ) ); ?>
				</form>
			</section>

			<section class="llls-card">
				<h2><?php esc_html_e( '100% Local-First Privacy Promise', 'liebreich-local-link-sentinel' ); ?></h2>
				<ul class="llls-check-list">
					<li><?php esc_html_e( 'Zero external cloud account or credit card required', 'liebreich-local-link-sentinel' ); ?></li>
					<li><?php esc_html_e( 'Zero telemetry, analytics, CDNs, or Google Fonts', 'liebreich-local-link-sentinel' ); ?></li>
					<li><?php esc_html_e( 'Zero frontend CSS/JS loaded on visitor pages', 'liebreich-local-link-sentinel' ); ?></li>
					<li><?php esc_html_e( 'Clean uninstall drops only llls_* plugin tables & options', 'liebreich-local-link-sentinel' ); ?></li>
				</ul>
				<hr />
				<h3><?php esc_html_e( 'Optional Separate Pro Add-On', 'liebreich-local-link-sentinel' ); ?></h3>
				<p class="llls-meta">
					<?php esc_html_e( 'Need an Auto-301/410 Redirect Manager with loop detection, bulk CSV/Regex redirect import with rollback, scheduled weekly digest alerts, or White-Label A4 Client Reports? Those are distributed separately outside WordPress.org.', 'liebreich-local-link-sentinel' ); ?>
				</p>
				<p>
					<a class="button" href="<?php echo esc_url( 'https://liebreichsoftware.com/de/' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Liebreich Software Documentation', 'liebreich-local-link-sentinel' ); ?></a>
				</p>
			</section>
		</div>
	<?php else : ?>
		<?php do_action( 'llls_render_extension_tab', $active_tab ); ?>
	<?php endif; ?>
</div>
