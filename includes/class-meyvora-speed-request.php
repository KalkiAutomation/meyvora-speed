<?php
/**
 * Sanitized access to request superglobals when WordPress is loaded.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Meyvora_Speed_Request
 */
class Meyvora_Speed_Request {

	/**
	 * Sanitized $_SERVER value.
	 *
	 * @param string $key     Server key.
	 * @param string $default Default when missing.
	 * @return string
	 */
	public static function server( string $key, string $default = '' ): string {
		if ( ! isset( $_SERVER[ $key ] ) ) {
			return $default;
		}

		return sanitize_text_field( wp_unslash( (string) $_SERVER[ $key ] ) );
	}

	/**
	 * Sanitized cookie value.
	 *
	 * @param string $name    Cookie name.
	 * @param string $default Default when missing.
	 * @return string
	 */
	public static function cookie( string $name, string $default = '' ): string {
		if ( ! isset( $_COOKIE[ $name ] ) ) {
			return $default;
		}

		return sanitize_text_field( wp_unslash( (string) $_COOKIE[ $name ] ) );
	}
}
