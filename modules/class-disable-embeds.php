<?php
/**
 * Disable WordPress oEmbed and wp-embed script.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Meyvora_Speed_Disable_Embeds implements Meyvora_Speed_Module_Interface {

	public function __construct( private Meyvora_Speed_Options $options ) {}

	public function init(): void {
		remove_action( 'rest_api_init', 'wp_oembed_register_route' );
		add_filter( 'embed_oembed_discover', '__return_false' );
		remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
		remove_action( 'wp_head', 'wp_oembed_add_host_js' );
		remove_filter( 'oembed_dataparse', 'wp_filter_oembed_result', 10 );
		remove_action( 'wp_head', 'wp_oembed_add_host_js' );

		add_filter( 'tiny_mce_plugins', array( $this, 'disable_embed_tinymce' ) );
		add_action( 'wp_footer', array( $this, 'dequeue_embed_script' ), 1 );
	}

	/**
	 * Remove embed plugin from TinyMCE.
	 *
	 * @param array $plugins TinyMCE plugins.
	 * @return array
	 */
	public function disable_embed_tinymce( $plugins ) {
		if ( ! is_array( $plugins ) ) {
			return $plugins;
		}
		return array_diff( $plugins, array( 'wpembed' ) );
	}

	/**
	 * Dequeue wp-embed script on frontend.
	 */
	public function dequeue_embed_script() {
		wp_dequeue_script( 'wp-embed' );
	}
}
