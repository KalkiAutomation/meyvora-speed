<?php
/**
 * Troubleshoot / Safe Mode: disable frontend optimizations without changing saved settings.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Meyvora_Speed_Safe_Mode
 */
class Meyvora_Speed_Safe_Mode {

	public const COOKIE_NAME = 'meyvora_safe_mode';

	public const QUERY_PARAM = 'meyvora_safe';

	/**
	 * Whether safe mode should apply (cookie or valid admin GET).
	 *
	 * @return bool
	 */
	public static function is_active(): bool {
		if ( '1' === Meyvora_Speed_Request::cookie( self::COOKIE_NAME ) ) {
			return true;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified below for admin safe-mode link.
		if ( empty( $_GET[ self::QUERY_PARAM ] ) || '1' !== sanitize_text_field( wp_unslash( $_GET[ self::QUERY_PARAM ] ) ) ) {
			return false;
		}

		if ( ! isset( $_GET['meyvora_safe_nonce'] ) || ! is_string( $_GET['meyvora_safe_nonce'] ) ) {
			return false;
		}

		$nonce = sanitize_text_field( wp_unslash( $_GET['meyvora_safe_nonce'] ) );
		if ( ! function_exists( 'wp_verify_nonce' ) || ! wp_verify_nonce( $nonce, 'meyvora_safe' ) ) {
			return false;
		}

		if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Set the safe-mode cookie (must run before output).
	 *
	 * @return void
	 */
	public static function enable(): void {
		if ( headers_sent() ) {
			return;
		}
		$args = array(
			'expires'  => time() + HOUR_IN_SECONDS,
			'path'     => '/',
			'httponly' => true,
			'samesite' => 'Lax',
		);
		setcookie( self::COOKIE_NAME, '1', $args );
	}

	/**
	 * Clear the safe-mode cookie.
	 *
	 * @return void
	 */
	public static function disable(): void {
		if ( headers_sent() ) {
			return;
		}
		$args = array(
			'expires'  => time() - HOUR_IN_SECONDS,
			'path'     => '/',
			'httponly' => true,
			'samesite' => 'Lax',
		);
		setcookie( self::COOKIE_NAME, '', $args );
	}

	/**
	 * Frontend URL that enables safe mode for logged-in admins (nonce in query).
	 *
	 * @return string
	 */
	public static function get_safe_mode_url(): string {
		return add_query_arg(
			array(
				self::QUERY_PARAM    => '1',
				'meyvora_safe_nonce' => wp_create_nonce( 'meyvora_safe' ),
			),
			home_url( '/' )
		);
	}
}
