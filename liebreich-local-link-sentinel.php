<?php
/**
 * Plugin Name:       Liebreich Local Link & Redirect Sentinel
 * Plugin URI:        https://liebreichsoftware.com/de/
 * Description:       100% local broken link checker for WordPress & WooCommerce: zero cloud account, zero credit card, smart bot-blocker classifier (403/429 != broken), throttled batches, and inline link fixes.
 * Version:           1.0.0
 * Requires at least: 6.2
 * Requires PHP:      8.1
 * Tested up to:      7.2
 * Author:            Liebreich Software
 * Author URI:        https://liebreichsoftware.com/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       liebreich-local-link-sentinel
 * Domain Path:       /languages
 * WC requires at least: 7.0
 * WC tested up to:   11.4
 *
 * @package LiebreichLocalLinkSentinel
 */

defined( 'ABSPATH' ) || exit;

define( 'LLLS_VERSION', '1.0.0' );
define( 'LLLS_PLUGIN_FILE', __FILE__ );
define( 'LLLS_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'LLLS_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'LLLS_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'LLLS_OPTION_SETTINGS', 'llls_settings' );
define( 'LLLS_OPTION_VERSION', 'llls_version' );
define( 'LLLS_OPTION_LAST_SCAN', 'llls_last_scan_summary' );
define( 'LLLS_CRON_HOOK', 'llls_batch_scan_hook' );
define( 'LLLS_MIN_PHP_VERSION', '8.1.0' );

if ( version_compare( PHP_VERSION, LLLS_MIN_PHP_VERSION, '<' ) ) {
	add_action(
		'admin_notices',
		static function (): void {
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html(
					sprintf(
						/* translators: %s: required PHP version */
						__( 'Liebreich Local Link & Redirect Sentinel requires PHP %s or higher.', 'liebreich-local-link-sentinel' ),
						LLLS_MIN_PHP_VERSION
					)
				)
			);
		}
	);
	return;
}

require_once LLLS_PLUGIN_DIR . 'includes/class-llls-classifier.php';
require_once LLLS_PLUGIN_DIR . 'includes/class-llls-extractor.php';
require_once LLLS_PLUGIN_DIR . 'includes/class-llls-db.php';
require_once LLLS_PLUGIN_DIR . 'includes/class-llls-scanner.php';
require_once LLLS_PLUGIN_DIR . 'includes/class-llls-admin.php';

/**
 * Bootstrap plugin hooks cleanly (zero frontend bloat, zero nag notices).
 */
final class LLLS_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Return singleton instance.
	 *
	 * @return self
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Whether extension registration has already fired.
	 *
	 * @var bool
	 */
	private static bool $extensions_registered = false;

	/**
	 * Defer singleton boot until `plugins_loaded` so add-on plugins loaded later
	 * alphabetically can hook `llls_register_extensions` before it fires.
	 */
	public static function register_bootstrap(): void {
		add_action( 'plugins_loaded', array( self::class, 'boot' ), 20 );
	}

	/**
	 * Boot plugin singleton and fire extension registration once all plugins loaded.
	 *
	 * @return self
	 */
	public static function boot(): self {
		$plugin = self::instance();
		if ( ! self::$extensions_registered ) {
			self::$extensions_registered = true;
			/**
			 * Extension hook for separate add-on plugins (e.g. Auto-301 manager, bulk CSV/regex, alerts).
			 */
			do_action( 'llls_register_extensions' );
		}
		return $plugin;
	}

	/**
	 * Wire core hooks.
	 */
	private function __construct() {
		add_action( LLLS_CRON_HOOK, array( 'LLLS_Scanner', 'run_scheduled_batch' ) );
		add_filter( 'plugin_action_links_' . LLLS_PLUGIN_BASENAME, array( $this, 'action_links' ) );

		if ( is_admin() ) {
			LLLS_Admin::register();
		}
	}

	/**
	 * Activation handler — creates tables and non-autoloaded default settings.
	 */
	public static function activate(): void {
		LLLS_DB::create_tables();
		add_option( LLLS_OPTION_VERSION, LLLS_VERSION, '', false );
		add_option(
			LLLS_OPTION_SETTINGS,
			array(
				'batch_size'        => 20,
				'host_delay_ms'     => 1500,
				'timeout_seconds'   => 6,
				'max_hops'          => 5,
				'check_images'      => 1,
				'check_menus'       => 1,
				'check_woo_ext'     => 1,
				'auto_cron_enabled' => 1,
				'excluded_hosts'    => '',
			),
			'',
			false
		);
		if ( function_exists( 'wp_next_scheduled' ) && ! wp_next_scheduled( LLLS_CRON_HOOK ) && function_exists( 'wp_schedule_event' ) ) {
			wp_schedule_event( time() + 600, 'hourly', LLLS_CRON_HOOK );
		}
	}

	/**
	 * Deactivation handler — clears cron cleanly while keeping audit history.
	 */
	public static function deactivate(): void {
		if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
			wp_clear_scheduled_hook( LLLS_CRON_HOOK );
		}
		delete_transient( 'llls_scan_lock' );
	}

	/**
	 * Add direct Tools link on Plugins screen (zero promo links).
	 *
	 * @param array<int, string> $links Existing plugin action links.
	 * @return array<int, string>
	 */
	public function action_links( array $links ): array {
		$url = admin_url( 'tools.php?page=' . LLLS_Admin::SCREEN_SLUG );
		array_unshift(
			$links,
			'<a href="' . esc_url( $url ) . '">' . esc_html__( 'Open Sentinel', 'liebreich-local-link-sentinel' ) . '</a>'
		);
		return $links;
	}
}

register_activation_hook( __FILE__, array( 'LLLS_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'LLLS_Plugin', 'deactivate' ) );

add_action(
	'before_woocommerce_init',
	static function (): void {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

LLLS_Plugin::register_bootstrap();
