<?php
/**
 * Completely disable XML-RPC.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Meyvora_Speed_Disable_XMLRPC implements Meyvora_Speed_Module_Interface {

	public function __construct( private Meyvora_Speed_Options $options ) {}

	public function init(): void {
		add_filter( 'xmlrpc_enabled', '__return_false' );
		add_filter( 'xmlrpc_methods', array( $this, 'remove_xmlrpc_methods' ) );
		add_action( 'xmlrpc_call', array( $this, 'block_xmlrpc' ) );
	}

	public function remove_xmlrpc_methods( array $methods ): array {
		return array();
	}

	public function block_xmlrpc(): void {
		wp_die(
			esc_html__( 'XML-RPC is disabled on this site.', 'meyvora-speed' ),
			esc_html__( 'XML-RPC Disabled', 'meyvora-speed' ),
			array( 'response' => 403 )
		);
	}
}
