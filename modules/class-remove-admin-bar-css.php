<?php
/**
 * Remove admin bar CSS from frontend for non-admins.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Meyvora_Speed_Remove_Admin_Bar_CSS implements Meyvora_Speed_Module_Interface {

	public function __construct( private Meyvora_Speed_Options $options ) {}

	public function init(): void {
		if ( is_admin() ) {
			return;
		}
		add_action( 'wp_enqueue_scripts', array( $this, 'remove_admin_bar_style' ), 100 );
	}

	public function remove_admin_bar_style(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_dequeue_style( 'admin-bar' );
			wp_deregister_style( 'admin-bar' );
		}
	}
}
