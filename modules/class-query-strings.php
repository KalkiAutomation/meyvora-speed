<?php
/**
 * Remove WordPress core 'ver' query arg from static asset URLs. Conservative: only 'ver', preserve rest.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Meyvora_Speed_Query_Strings implements Meyvora_Speed_Module_Interface {

	public function __construct( private Meyvora_Speed_Options $options ) {}

	public function init(): void {
		add_filter( 'script_loader_src', array( $this, 'remove_ver_arg' ), 15, 2 );
		add_filter( 'style_loader_src', array( $this, 'remove_ver_arg' ), 15, 2 );
	}

	/**
	 * Remove only the 'ver' query arg from asset URL. Preserves other params (e.g. CDN signing).
	 *
	 * @param string $src    Source URL.
	 * @param string $handle Handle name.
	 * @return string
	 */
	public function remove_ver_arg( $src, $handle ) {
		if ( ! is_string( $src ) || '' === $src ) {
			return $src;
		}
		if ( strpos( $src, '?' ) === false ) {
			return $src;
		}
		if ( $this->has_signing_params( $src ) ) {
			return $src;
		}
		return remove_query_arg( 'ver', $src );
	}

	/**
	 * True if URL contains params often used for signed/secure URLs. Don't alter those.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	private function has_signing_params( $url ) {
		$parsed = wp_parse_url( $url, PHP_URL_QUERY );
		if ( null === $parsed || false === $parsed ) {
			return false;
		}
		parse_str( $parsed, $args );
		$signing_keys = array( 'token', 'signature', 'sig', 'sign', 'expires', 'key' );
		foreach ( array_keys( $args ) as $key ) {
			$lower = strtolower( $key );
			foreach ( $signing_keys as $s ) {
				if ( strpos( $lower, $s ) !== false ) {
					return true;
				}
			}
		}
		return false;
	}
}
