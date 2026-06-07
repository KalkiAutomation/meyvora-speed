<?php
/**
 * Fired when the plugin is uninstalled. Cleans up all plugin data,
 * cache files, drop-ins, and wp-config.php modifications.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Recursively delete a directory via WP_Filesystem.
 *
 * @param string             $meyvora_speed_dir Directory path.
 * @param WP_Filesystem_Base $meyvora_speed_fs  Filesystem API.
 * @return void
 */
function meyvora_speed_uninstall_delete_dir( string $meyvora_speed_dir, $meyvora_speed_fs ): void {
	if ( ! $meyvora_speed_fs->is_dir( $meyvora_speed_dir ) ) {
		return;
	}

	$meyvora_speed_list = $meyvora_speed_fs->dirlist( $meyvora_speed_dir, false, true );
	if ( ! is_array( $meyvora_speed_list ) ) {
		return;
	}

	foreach ( $meyvora_speed_list as $meyvora_speed_item ) {
		if ( ! is_array( $meyvora_speed_item ) || empty( $meyvora_speed_item['name'] ) ) {
			continue;
		}
		$meyvora_speed_path = trailingslashit( $meyvora_speed_dir ) . $meyvora_speed_item['name'];
		if ( ! empty( $meyvora_speed_item['type'] ) && 'd' === $meyvora_speed_item['type'] ) {
			meyvora_speed_uninstall_delete_dir( $meyvora_speed_path, $meyvora_speed_fs );
			$meyvora_speed_fs->rmdir( $meyvora_speed_path, true );
		} else {
			$meyvora_speed_fs->delete( $meyvora_speed_path, false, 'f' );
		}
	}

	$meyvora_speed_fs->rmdir( $meyvora_speed_dir, true );
}

global $wp_filesystem;

if ( empty( $wp_filesystem ) ) {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	WP_Filesystem();
}

// Remove the advanced-cache drop-in when it was written by this plugin.
$meyvora_speed_advanced_cache = trailingslashit( WP_CONTENT_DIR ) . 'advanced-cache.php';
$meyvora_speed_dropin_marker  = '// Meyvora Speed Advanced Cache Drop-in';
if ( $wp_filesystem->exists( $meyvora_speed_advanced_cache ) ) {
	$meyvora_speed_contents = $wp_filesystem->get_contents( $meyvora_speed_advanced_cache );
	if ( false !== $meyvora_speed_contents && false !== strpos( $meyvora_speed_contents, $meyvora_speed_dropin_marker ) ) {
		$wp_filesystem->delete( $meyvora_speed_advanced_cache, false, 'f' );
	}
}

// Remove object-cache.php drop-in when installed by this plugin.
$meyvora_speed_object_cache = trailingslashit( WP_CONTENT_DIR ) . 'object-cache.php';
if ( $wp_filesystem->exists( $meyvora_speed_object_cache ) ) {
	$meyvora_speed_oc_contents = $wp_filesystem->get_contents( $meyvora_speed_object_cache );
	if ( false !== $meyvora_speed_oc_contents && false !== strpos( $meyvora_speed_oc_contents, 'Meyvora Speed Object Cache' ) ) {
		$wp_filesystem->delete( $meyvora_speed_object_cache, false, 'f' );
	}
}

$meyvora_speed_config_file = trailingslashit( WP_CONTENT_DIR ) . 'cache/meyvora-speed-config.php';
if ( $wp_filesystem->exists( $meyvora_speed_config_file ) ) {
	$wp_filesystem->delete( $meyvora_speed_config_file, false, 'f' );
}

$meyvora_speed_roles_map = trailingslashit( WP_CONTENT_DIR ) . 'cache/meyvora-roles-map.php';
if ( $wp_filesystem->exists( $meyvora_speed_roles_map ) ) {
	$wp_filesystem->delete( $meyvora_speed_roles_map, false, 'f' );
}

$meyvora_speed_cache_dir = trailingslashit( WP_CONTENT_DIR ) . 'cache/meyvora-speed';
if ( $wp_filesystem->is_dir( $meyvora_speed_cache_dir ) ) {
	meyvora_speed_uninstall_delete_dir( $meyvora_speed_cache_dir, $wp_filesystem );
}

$meyvora_speed_upload = wp_upload_dir();
if ( empty( $meyvora_speed_upload['error'] ) ) {
	$meyvora_speed_uploads_cache = trailingslashit( wp_normalize_path( $meyvora_speed_upload['basedir'] ) ) . 'meyvora-speed';
	if ( $wp_filesystem->is_dir( $meyvora_speed_uploads_cache ) ) {
		meyvora_speed_uninstall_delete_dir( $meyvora_speed_uploads_cache, $wp_filesystem );
	}
}

$meyvora_speed_fonts_dir = trailingslashit( WP_CONTENT_DIR ) . 'fonts/meyvora';
if ( $wp_filesystem->is_dir( $meyvora_speed_fonts_dir ) ) {
	meyvora_speed_uninstall_delete_dir( $meyvora_speed_fonts_dir, $wp_filesystem );
	$meyvora_speed_fonts_parent = trailingslashit( WP_CONTENT_DIR ) . 'fonts';
	if ( $wp_filesystem->is_dir( $meyvora_speed_fonts_parent ) ) {
		$meyvora_speed_remaining = $wp_filesystem->dirlist( $meyvora_speed_fonts_parent );
		if ( empty( $meyvora_speed_remaining ) ) {
			$wp_filesystem->rmdir( $meyvora_speed_fonts_parent, false );
		}
	}
}

$meyvora_speed_wp_config_paths = array(
	ABSPATH . 'wp-config.php',
	dirname( ABSPATH ) . '/wp-config.php',
);

foreach ( $meyvora_speed_wp_config_paths as $meyvora_speed_wp_config ) {
	if ( ! $wp_filesystem->exists( $meyvora_speed_wp_config ) || ! $wp_filesystem->is_writable( $meyvora_speed_wp_config ) ) {
		continue;
	}

	$meyvora_speed_config_contents = $wp_filesystem->get_contents( $meyvora_speed_wp_config );
	if ( false === $meyvora_speed_config_contents ) {
		continue;
	}

	$meyvora_speed_lines    = preg_split( '/\r\n|\r|\n/', $meyvora_speed_config_contents );
	$meyvora_speed_filtered = array();
	foreach ( $meyvora_speed_lines as $meyvora_speed_line ) {
		if (
			false !== strpos( $meyvora_speed_line, 'Meyvora Speed page cache' ) &&
			preg_match( "/define\s*\(\s*([\"'])WP_CACHE\\1\s*,\s*true\s*\)/", $meyvora_speed_line )
		) {
			continue;
		}
		$meyvora_speed_filtered[] = $meyvora_speed_line;
	}

	$meyvora_speed_new_config = implode( "\n", $meyvora_speed_filtered );
	if ( $meyvora_speed_new_config !== $meyvora_speed_config_contents ) {
		$wp_filesystem->put_contents( $meyvora_speed_wp_config, $meyvora_speed_new_config, FS_CHMOD_FILE );
	}
	break;
}

wp_clear_scheduled_hook( 'meyvora_preload_batch' );
wp_clear_scheduled_hook( 'meyvora_preload_start' );
wp_clear_scheduled_hook( 'meyvora_db_cleanup_cron' );
wp_clear_scheduled_hook( 'meyvora_speed_cf_process_queue' );

delete_option( 'meyvora_speed_settings' );
delete_option( 'meyvora_speed_version' );
delete_transient( 'meyvora_speed_tools_notice' );
delete_transient( 'meyvora_preload_queue' );
delete_transient( 'meyvora_preload_index' );
delete_transient( 'meyvora_psi_rate_limited' );
delete_option( 'meyvora_db_cleanup_last_results' );
delete_transient( 'meyvora_cf_purge_queue' );
delete_transient( 'meyvora_speed_htaccess_compress_notice' );
delete_transient( 'meyvora_speed_foreign_advanced_cache' );
delete_transient( 'meyvora_speed_wp_cache_defined' );

if ( is_multisite() ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup across all network sites.
	$meyvora_speed_blog_ids = $wpdb->get_col( "SELECT blog_id FROM {$wpdb->blogs}" );
	foreach ( $meyvora_speed_blog_ids as $meyvora_speed_blog_id ) {
		switch_to_blog( (int) $meyvora_speed_blog_id );
		delete_option( 'meyvora_speed_settings' );
		delete_option( 'meyvora_speed_version' );
		delete_transient( 'meyvora_speed_tools_notice' );
		delete_transient( 'meyvora_preload_queue' );
		delete_transient( 'meyvora_preload_index' );
		delete_transient( 'meyvora_psi_rate_limited' );
		wp_clear_scheduled_hook( 'meyvora_preload_batch' );
		wp_clear_scheduled_hook( 'meyvora_preload_start' );
		wp_clear_scheduled_hook( 'meyvora_db_cleanup_cron' );
		wp_clear_scheduled_hook( 'meyvora_speed_cf_process_queue' );
		delete_option( 'meyvora_db_cleanup_last_results' );
		delete_transient( 'meyvora_cf_purge_queue' );
		restore_current_blog();
	}
	delete_site_option( 'meyvora_speed_network_settings' );
}
