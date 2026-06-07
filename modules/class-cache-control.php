<?php
/**
 * Send Cache-Control and Expires headers for cacheable front-end pages.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Meyvora_Speed_Cache_Control implements Meyvora_Speed_Module_Interface {

	public function __construct( private Meyvora_Speed_Options $options ) {}

	public function init(): void {
		if ( defined( 'WP_CACHE' ) && WP_CACHE ) {
			return;
		}
		add_action( 'template_redirect', array( $this, 'send_headers' ), 1 );
	}

	public function send_headers(): void {
		if ( headers_sent() ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_trigger_error -- Debug-only notice when headers were already sent.
				trigger_error( 'Meyvora Speed: Cache-Control headers could not be sent — headers already sent.', E_USER_WARNING );
			}
			return;
		}
		if ( is_user_logged_in() ) {
			return;
		}
		if ( function_exists( 'is_cart' ) && ( is_cart() || is_checkout() || is_account_page() ) ) {
			return;
		}
		if ( ! ( is_singular() || is_home() || is_front_page() || is_archive() || is_tax() ) ) {
			return;
		}

		$ttl = (int) $this->options->get( 'cache_control_ttl', 3600 );
		$ttl = max( 60, min( 86400, $ttl ) );

		header( 'Cache-Control: public, max-age=' . $ttl . ', s-maxage=' . $ttl );
		header( 'Expires: ' . gmdate( 'D, d M Y H:i:s', time() + $ttl ) . ' GMT' );
		header( 'Vary: Accept-Encoding' );
	}
}
