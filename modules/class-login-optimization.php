<?php
/**
 * Lightweight login page optimization: remove unnecessary scripts/styles.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Meyvora_Speed_Login_Optimization implements Meyvora_Speed_Module_Interface {

	public function __construct( private Meyvora_Speed_Options $options ) {}

	public function init(): void {
		add_action( 'login_enqueue_scripts', array( $this, 'remove_login_scripts' ), 99 );
	}

	/**
	 * Remove unnecessary scripts from login page (emoji, embed). Does not remove core login styles or jQuery.
	 */
	public function remove_login_scripts() {
		remove_action( 'login_head', 'print_emoji_detection_script', 7 );
		remove_action( 'login_footer', 'print_emoji_detection_script' );
		remove_action( 'login_head', 'wp_oembed_add_host_js' );
	}
}
