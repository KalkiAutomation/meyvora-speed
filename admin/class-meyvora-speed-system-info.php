<?php
/**
 * System info data for the System Info admin page.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Meyvora_Speed_System_Info
 */
class Meyvora_Speed_System_Info {

	/**
	 * Get key-value pairs for display. All values are escaped in the view.
	 *
	 * @return array<string, string>
	 */
	public function get_info() {
		$info = array();

		$info[ __( 'WordPress version', 'meyvora-speed' ) ] = get_bloginfo( 'version' );
		$info[ __( 'PHP version', 'meyvora-speed' ) ]       = PHP_VERSION;
		$info[ __( 'Active theme', 'meyvora-speed' ) ]      = wp_get_theme()->get( 'Name' ) . ' ' . wp_get_theme()->get( 'Version' );
		$info[ __( 'Site URL', 'meyvora-speed' ) ]          = site_url();
		$info[ __( 'Home URL', 'meyvora-speed' ) ]          = home_url();

		$info[ __( 'Elementor', 'meyvora-speed' ) ] = $this->is_plugin_active( 'elementor/elementor.php' )
			? __( 'Active', 'meyvora-speed' )
			: __( 'Inactive', 'meyvora-speed' );

		$info[ __( 'WooCommerce', 'meyvora-speed' ) ] = $this->is_plugin_active( 'woocommerce/woocommerce.php' )
			? __( 'Active', 'meyvora-speed' )
			: __( 'Inactive', 'meyvora-speed' );

		$info[ __( 'Memory limit', 'meyvora-speed' ) ] = WP_MEMORY_LIMIT;
		if ( function_exists( 'ini_get' ) && ini_get( 'memory_limit' ) ) {
			$info[ __( 'PHP memory limit', 'meyvora-speed' ) ] = ini_get( 'memory_limit' );
		}

		if ( ! empty( $_SERVER['SERVER_SOFTWARE'] ) && is_string( $_SERVER['SERVER_SOFTWARE'] ) ) {
			$info[ __( 'Server software', 'meyvora-speed' ) ] = sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) );
		}

		$info[ __( 'Max Execution Time', 'meyvora-speed' ) ]  = function_exists( 'ini_get' ) ? ini_get( 'max_execution_time' ) . 's' : 'N/A';
		$info[ __( 'Upload Max Filesize', 'meyvora-speed' ) ] = function_exists( 'ini_get' ) ? ini_get( 'upload_max_filesize' ) : 'N/A';
		$info[ __( 'Post Max Size', 'meyvora-speed' ) ]       = function_exists( 'ini_get' ) ? ini_get( 'post_max_size' ) : 'N/A';

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- System information screen.
		$mysql_ver                                      = $wpdb->get_var( 'SELECT VERSION()' );
		$info[ __( 'MySQL Version', 'meyvora-speed' ) ] = is_string( $mysql_ver ) ? sanitize_text_field( $mysql_ver ) : 'N/A';

		$info[ __( 'Object Cache', 'meyvora-speed' ) ]   = wp_using_ext_object_cache() ? __( 'Active (external)', 'meyvora-speed' ) : __( 'None', 'meyvora-speed' );
		$info[ __( 'Active Plugins', 'meyvora-speed' ) ] = (string) count( (array) get_option( 'active_plugins', array() ) );
		$info[ __( 'Multisite', 'meyvora-speed' ) ]      = is_multisite() ? __( 'Yes', 'meyvora-speed' ) : __( 'No', 'meyvora-speed' );
		$info[ __( 'Debug Mode', 'meyvora-speed' ) ]     = ( defined( 'WP_DEBUG' ) && WP_DEBUG ) ? __( 'Enabled', 'meyvora-speed' ) : __( 'Disabled', 'meyvora-speed' );
		$info[ __( 'HTTPS', 'meyvora-speed' ) ]          = is_ssl() ? __( 'Yes', 'meyvora-speed' ) : __( 'No', 'meyvora-speed' );

		$info[ __( 'GD WebP Support', 'meyvora-speed' ) ] = ( function_exists( 'imagewebp' ) )
			? __( 'Supported', 'meyvora-speed' ) : __( 'Not available', 'meyvora-speed' );

		$info[ __( 'Imagick WebP Support', 'meyvora-speed' ) ] = ( extension_loaded( 'imagick' ) && class_exists( 'Imagick' ) )
			? __( 'Imagick loaded', 'meyvora-speed' ) : __( 'Not available', 'meyvora-speed' );

		return $info;
	}

	/**
	 * Check if a plugin is active (by plugin path).
	 *
	 * @param string $plugin_path e.g. 'elementor/elementor.php'.
	 * @return bool
	 */
	private function is_plugin_active( $plugin_path ) {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return is_plugin_active( $plugin_path );
	}
}
