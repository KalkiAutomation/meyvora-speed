<?php
/**
 * Remove unnecessary tags from wp_head.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Meyvora_Speed_Remove_Head_Junk implements Meyvora_Speed_Module_Interface {

	public function __construct( private Meyvora_Speed_Options $options ) {}

	public function init(): void {
		add_action( 'init', array( $this, 'remove_head_tags' ), 1 );
	}

	public function remove_head_tags(): void {
		remove_action( 'wp_head', 'rsd_link' );
		remove_action( 'wp_head', 'wlwmanifest_link' );
		remove_action( 'wp_head', 'wp_shortlink_wp_head', 10 );
		remove_action( 'wp_head', 'rest_output_link_wp_head', 10 );
		remove_action( 'wp_head', 'wp_generator' );
		remove_action( 'wp_head', 'wp_resource_hints', 2 );
		remove_action( 'login_head', 'rsd_link' );
		remove_action( 'login_head', 'wlwmanifest_link' );
		remove_action( 'login_head', 'wp_generator' );
	}
}
