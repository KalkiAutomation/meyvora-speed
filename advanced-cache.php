<?php
/**
 * Meyvora Speed — Advanced Cache Drop-in.
 * // Meyvora Speed Advanced Cache Drop-in
 * Copied to WP_CONTENT_DIR/advanced-cache.php when page cache is enabled.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$meyvora_config = __DIR__ . '/cache/meyvora-speed-config.php';
if ( file_exists( $meyvora_config ) ) {
	require_once $meyvora_config;
}

if ( ! defined( 'MEYVORA_PLUGIN_PATH' ) ) {
	return;
}

$meyvora_serve_class = MEYVORA_PLUGIN_PATH . 'modules/class-page-cache-serve.php';
if ( ! file_exists( $meyvora_serve_class ) ) {
	return;
}

require_once $meyvora_serve_class;

( new Meyvora_Speed_Page_Cache_Serve() )->serve();
