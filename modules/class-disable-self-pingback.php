<?php
/**
 * Disable self-pingbacks (WordPress pinging itself).
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Meyvora_Speed_Disable_Self_Pingback implements Meyvora_Speed_Module_Interface {

	public function __construct( private Meyvora_Speed_Options $options ) {}

	public function init(): void {
		add_action( 'pre_ping', array( $this, 'remove_self_links' ) );
	}

	public function remove_self_links( array &$links ): void {
		$home = home_url();
		foreach ( $links as $key => $link ) {
			if ( strpos( $link, $home ) === 0 ) {
				unset( $links[ $key ] );
			}
		}
	}
}
