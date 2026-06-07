<?php
/**
 * Remove Gutenberg block library CSS on classic themes.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Meyvora_Speed_Disable_Block_Styles implements Meyvora_Speed_Module_Interface {

	public function __construct( private Meyvora_Speed_Options $options ) {}

	public function init(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'remove_block_css' ), 100 );
	}

	public function remove_block_css(): void {
		wp_dequeue_style( 'wp-block-library' );
		wp_dequeue_style( 'wp-block-library-theme' );
		wp_dequeue_style( 'global-styles' );
		wp_dequeue_style( 'classic-theme-styles' );
	}
}
