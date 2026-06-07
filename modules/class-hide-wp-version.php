<?php
/**
 * Hide WordPress version from generator tag, RSS feeds, and scripts.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Meyvora_Speed_Hide_WP_Version implements Meyvora_Speed_Module_Interface {

	public function __construct( private Meyvora_Speed_Options $options ) {}

	public function init(): void {
		add_filter( 'the_generator', '__return_empty_string' );
		add_filter( 'wp_generator', '__return_empty_string' );
		add_filter( 'style_loader_src', array( $this, 'remove_version' ), 9999 );
		add_filter( 'script_loader_src', array( $this, 'remove_version' ), 9999 );
	}

	public function remove_version( string $src ): string {
		if ( strpos( $src, 'ver=' . get_bloginfo( 'version' ) ) !== false ) {
			$src = remove_query_arg( 'ver', $src );
		}
		return $src;
	}
}
