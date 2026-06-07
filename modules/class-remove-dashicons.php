<?php
/**
 * Remove Dashicons from the frontend for non-logged-in users.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Meyvora_Speed_Remove_Dashicons implements Meyvora_Speed_Module_Interface {

	public function __construct( private Meyvora_Speed_Options $options ) {}

	public function init(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'remove_dashicons' ), 100 );
	}

	public function remove_dashicons(): void {
		if ( ! is_user_logged_in() ) {
			wp_dequeue_style( 'dashicons' );
			wp_deregister_style( 'dashicons' );
		}
	}
}
