<?php
/**
 * Block user enumeration via ?author=N and REST API users endpoint.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Meyvora_Speed_Disable_User_Enum implements Meyvora_Speed_Module_Interface {

	public function __construct( private Meyvora_Speed_Options $options ) {}

	public function init(): void {
		add_action( 'init', array( $this, 'block_author_scan' ), 1 );
		add_filter( 'rest_endpoints', array( $this, 'restrict_user_endpoint' ) );
	}

	public function block_author_scan(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public author enumeration probe; no form submission.
		if ( ! is_admin() && isset( $_GET['author'] ) && ! is_user_logged_in() ) {
			wp_safe_redirect( home_url( '/' ), 301 );
			exit;
		}
	}

	/**
	 * @param array<string, array<string, mixed>> $endpoints
	 * @return array<string, array<string, mixed>>
	 */
	public function restrict_user_endpoint( array $endpoints ): array {
		if ( isset( $endpoints['/wp/v2/users'] ) && ! current_user_can( 'list_users' ) ) {
			unset( $endpoints['/wp/v2/users'] );
		}
		if ( isset( $endpoints['/wp/v2/users/(?P<id>[\d]+)'] ) && ! current_user_can( 'list_users' ) ) {
			unset( $endpoints['/wp/v2/users/(?P<id>[\d]+)'] );
		}
		return $endpoints;
	}
}
