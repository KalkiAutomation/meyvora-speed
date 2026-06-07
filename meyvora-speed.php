<?php
/**
 * Plugin Name: Meyvora Speed – Performance & Cache Optimizer
 * Description: Complete WordPress performance solution — page cache, CDN integration, CSS/JS optimization, WebP, image compression, and Core Web Vitals monitoring. Works with Elementor and WooCommerce when those plugins are active. Runs on any host.
 * Version: 1.0.0
 * Requires at least: 6.0
 * Requires PHP: 8.0
 * Author: kalkiautomation
 * Author URI: https://kalkiautomation.com/
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: meyvora-speed
 * Domain Path: /languages
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MEYVORA_SPEED_VERSION', '1.0.0' );
define( 'MEYVORA_SPEED_FILE', __FILE__ );
define( 'MEYVORA_SPEED_PATH', plugin_dir_path( __FILE__ ) );
define( 'MEYVORA_SPEED_URL', plugin_dir_url( __FILE__ ) );
define( 'MEYVORA_SPEED_BASENAME', plugin_basename( __FILE__ ) );

define( 'MEYVORA_SPEED_CAPABILITY', 'manage_options' );
define( 'MEYVORA_SPEED_NONCE_ACTION', 'meyvora_speed_admin' );

register_activation_hook( __FILE__, 'meyvora_speed_activate' );
register_deactivation_hook( __FILE__, 'meyvora_speed_deactivate' );

/**
 * Runs on plugin activation. Sets default options and version.
 */
function meyvora_speed_activate() {
	require_once MEYVORA_SPEED_PATH . 'includes/class-meyvora-speed-options.php';
	require_once MEYVORA_SPEED_PATH . 'includes/class-meyvora-speed-sanitizer.php';
	Meyvora_Speed_Options::activate();

	require_once MEYVORA_SPEED_PATH . 'includes/class-page-cache-config.php';
	if ( Meyvora_Speed_Options::get_saved_option( 'page_cache' ) ) {
		Meyvora_Speed_Page_Cache_Config::install();
	}
}

/**
 * Runs on plugin deactivation. Removes Meyvora drop-ins and scheduled tasks when applicable.
 */
function meyvora_speed_deactivate() {
	require_once MEYVORA_SPEED_PATH . 'includes/class-page-cache-config.php';
	Meyvora_Speed_Page_Cache_Config::uninstall();

	require_once MEYVORA_SPEED_PATH . 'includes/class-meyvora-speed-db-cleanup.php';
	Meyvora_Speed_DB_Cleanup::unschedule();

	if ( file_exists( MEYVORA_SPEED_PATH . 'modules/class-object-cache-manager.php' ) ) {
		require_once MEYVORA_SPEED_PATH . 'modules/class-object-cache-manager.php';
		Meyvora_Speed_Object_Cache_Manager::deactivate_cleanup();
	}
}

require_once MEYVORA_SPEED_PATH . 'includes/class-meyvora-speed-options.php';
require_once MEYVORA_SPEED_PATH . 'includes/class-meyvora-speed-sanitizer.php';
require_once MEYVORA_SPEED_PATH . 'includes/class-meyvora-speed-module-registry.php';
require_once MEYVORA_SPEED_PATH . 'includes/interface-meyvora-speed-module.php';
require_once MEYVORA_SPEED_PATH . 'includes/class-meyvora-speed-request.php';
require_once MEYVORA_SPEED_PATH . 'includes/class-meyvora-speed-cache-storage.php';
require_once MEYVORA_SPEED_PATH . 'includes/class-meyvora-speed-safe-mode.php';
require_once MEYVORA_SPEED_PATH . 'includes/class-meyvora-speed-updater.php';
require_once MEYVORA_SPEED_PATH . 'includes/class-meyvora-speed-loader.php';
require_once MEYVORA_SPEED_PATH . 'includes/class-meyvora-speed.php';
require_once MEYVORA_SPEED_PATH . 'includes/class-meyvora-speed-db-cleanup.php';
require_once MEYVORA_SPEED_PATH . 'admin/class-meyvora-speed-tools.php';

/**
 * Check if current user can manage plugin settings (admin actions).
 *
 * @return bool
 */
function meyvora_speed_current_user_can_manage() {
	return current_user_can( MEYVORA_SPEED_CAPABILITY );
}

/**
 * Verify admin request nonce. Use for forms and destructive actions.
 *
 * @param string|null $nonce_field Optional. Request key for nonce (default 'meyvora_speed_nonce').
 * @return bool
 */
function meyvora_speed_verify_admin_nonce( $nonce_field = 'meyvora_speed_nonce' ) {
	$nonce = isset( $_REQUEST[ $nonce_field ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ $nonce_field ] ) ) : '';
	return wp_verify_nonce( $nonce, MEYVORA_SPEED_NONCE_ACTION );
}

/**
 * Bootstraps the plugin after WordPress and other plugins are loaded.
 */
function meyvora_speed_run() {
	Meyvora_Speed_Updater::maybe_upgrade();
	$plugin = Meyvora_Speed::instance();
	$plugin->run();
}

add_action( 'plugins_loaded', 'meyvora_speed_run', 5 );

/**
 * When object cache module is toggled or connection settings change, sync drop-in / wp-config.
 *
 * @param array<string, mixed> $old_value Previous value.
 * @param array<string, mixed> $value     New value.
 * @return void
 */
function meyvora_speed_on_options_update_object_cache( $old_value, $value ): void {
	if ( ! is_array( $old_value ) ) {
		$old_value = array();
	}
	if ( ! is_array( $value ) ) {
		return;
	}
	require_once MEYVORA_SPEED_PATH . 'modules/class-object-cache-manager.php';
	Meyvora_Speed_Object_Cache_Manager::handle_settings_change( $old_value, $value );
}
add_action( 'update_option_meyvora_speed_settings', 'meyvora_speed_on_options_update_object_cache', 10, 2 );

/**
 * When Full Page Cache settings change, sync advanced-cache config and roles map.
 *
 * @param array<string, mixed>|mixed $old_value Previous value.
 * @param array<string, mixed>|mixed $value     New value.
 * @return void
 */
function meyvora_speed_on_options_update_page_cache( $old_value, $value ): void {
	if ( ! is_array( $value ) ) {
		return;
	}
	require_once MEYVORA_SPEED_PATH . 'includes/class-page-cache-config.php';
	if ( ! empty( $value['page_cache'] ) ) {
		Meyvora_Speed_Page_Cache_Config::install();
	} else {
		Meyvora_Speed_Page_Cache_Config::uninstall();
	}
}
add_action( 'update_option_meyvora_speed_settings', 'meyvora_speed_on_options_update_page_cache', 15, 2 );

/**
 * Register page-cache config hooks (roles map regeneration).
 *
 * @return void
 */
function meyvora_speed_page_cache_register_hooks(): void {
	require_once MEYVORA_SPEED_PATH . 'includes/class-page-cache-config.php';
	Meyvora_Speed_Page_Cache_Config::register_hooks();
}
add_action( 'init', 'meyvora_speed_page_cache_register_hooks', 0 );

/**
 * WP-Cron: process deferred Cloudflare purge queue.
 *
 * @return void
 */
function meyvora_speed_cloudflare_cron_process_queue(): void {
	require_once MEYVORA_SPEED_PATH . 'includes/class-meyvora-speed-options.php';
	require_once MEYVORA_SPEED_PATH . 'modules/class-cloudflare.php';
	$options = new Meyvora_Speed_Options();
	if ( ! $options->is_enabled( 'cloudflare' ) ) {
		return;
	}
	$cf = new Meyvora_Speed_Cloudflare( $options );
	$cf->cron_process_queue();
}
add_action( 'meyvora_speed_cf_process_queue', 'meyvora_speed_cloudflare_cron_process_queue' );

/**
 * Register Tools AJAX handlers early so admin-ajax.php works before admin_menu runs.
 *
 * @return void
 */
function meyvora_speed_register_page_cache_ajax(): void {
	static $registered = false;
	if ( $registered || ! is_admin() || ! class_exists( 'Meyvora_Speed' ) ) {
		return;
	}
	$registered = true;

	$tools = new Meyvora_Speed_Tools( Meyvora_Speed::instance()->options() );
	add_action( 'wp_ajax_meyvora_clear_page_cache', array( $tools, 'ajax_clear_page_cache' ) );
	add_action( 'wp_ajax_meyvora_cache_stats', array( $tools, 'ajax_cache_stats' ) );
	add_action( 'wp_ajax_meyvora_clear_asset_cache', array( $tools, 'ajax_clear_asset_cache' ) );
	add_action( 'wp_ajax_meyvora_clear_rest_cache', array( $tools, 'ajax_clear_rest_cache' ) );
	add_action( 'wp_ajax_meyvora_bulk_compress', array( $tools, 'ajax_bulk_compress_images' ) );
	add_action( 'wp_ajax_meyvora_compression_stats', array( $tools, 'ajax_compression_stats' ) );
	add_action( 'wp_ajax_meyvora_start_preload', array( $tools, 'ajax_start_preload' ) );
	add_action( 'wp_ajax_meyvora_preload_status', array( $tools, 'ajax_preload_status' ) );
	add_action( 'wp_ajax_meyvora_regenerate_critical_css', array( $tools, 'ajax_regenerate_critical_css' ) );
	add_action( 'wp_ajax_meyvora_test_compression', array( $tools, 'ajax_test_compression' ) );
	add_action( 'wp_ajax_meyvora_object_cache_status', array( $tools, 'ajax_object_cache_status' ) );
	add_action( 'wp_ajax_meyvora_flush_object_cache', array( $tools, 'ajax_flush_object_cache_meyvora' ) );
	add_action( 'wp_ajax_meyvora_purge_font_cache', array( $tools, 'ajax_purge_font_cache' ) );
	add_action( 'wp_ajax_meyvora_list_local_fonts', array( $tools, 'ajax_list_local_fonts' ) );
	add_action( 'wp_ajax_meyvora_export_settings', array( $tools, 'ajax_export_settings' ) );
	add_action( 'wp_ajax_meyvora_import_settings', array( $tools, 'ajax_import_settings' ) );
	add_action( 'wp_ajax_meyvora_run_db_cleanup', array( $tools, 'ajax_run_db_cleanup' ) );
	add_action( 'wp_ajax_meyvora_save_db_cleanup_frequency', array( $tools, 'ajax_save_db_cleanup_frequency' ) );
	add_action( 'wp_ajax_meyvora_install_cache_dropin', array( $tools, 'ajax_install_cache_dropin' ) );
}
add_action( 'init', 'meyvora_speed_register_page_cache_ajax', 20 );

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once MEYVORA_SPEED_PATH . 'cli/class-meyvora-speed-cli.php';
	WP_CLI::add_command( 'meyvora-speed', 'Meyvora_Speed_CLI' );
}

if ( is_multisite() ) {
	require_once MEYVORA_SPEED_PATH . 'includes/class-meyvora-speed-multisite.php';
	Meyvora_Speed_Multisite::init();
}
