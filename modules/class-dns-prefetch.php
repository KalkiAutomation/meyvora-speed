<?php
/**
 * Output DNS prefetch and preconnect hints from saved URLs.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Meyvora_Speed_DNS_Prefetch implements Meyvora_Speed_Module_Interface {

	public function __construct( private Meyvora_Speed_Options $options ) {}

	public function init(): void {
		add_action( 'wp_head', array( $this, 'print_hints' ), 1 );
	}

	public function print_hints(): void {
		$raw = $this->options->get( 'dns_prefetch_urls', '' );
		if ( is_string( $raw ) && trim( $raw ) !== '' ) {
			$lines = preg_split( '/[\r\n]+/', $raw, -1, PREG_SPLIT_NO_EMPTY );
			$seen  = array();
			foreach ( $lines as $line ) {
				$url = trim( $line );
				if ( '' === $url ) {
					continue;
				}
				if ( strpos( $url, 'http' ) !== 0 ) {
					$url = 'https://' . $url;
				}
				$normalized = rtrim( $url, '/' );
				if ( isset( $seen[ $normalized ] ) ) {
					continue;
				}
				$parsed = wp_parse_url( $normalized );
				if ( empty( $parsed['host'] ) ) {
					continue;
				}
				$href = esc_url( $normalized, array( 'https', 'http' ) );
				if ( '' === $href ) {
					continue;
				}
				$seen[ $normalized ] = true;
				echo '<link rel="dns-prefetch" href="' . esc_attr( $href ) . '" />' . "\n";
			}
		}

		$raw2 = $this->options->get( 'dns_preconnect_urls', '' );
		if ( is_string( $raw2 ) && trim( $raw2 ) !== '' ) {
			$lines2 = preg_split( '/[\r\n]+/', $raw2, -1, PREG_SPLIT_NO_EMPTY );
			foreach ( $lines2 as $line ) {
				$url = trim( $line );
				if ( '' === $url ) {
					continue;
				}
				if ( strpos( $url, 'http' ) !== 0 ) {
					$url = 'https://' . $url;
				}
				$normalized = rtrim( $url, '/' );
				$parsed     = wp_parse_url( $normalized );
				if ( empty( $parsed['host'] ) ) {
					continue;
				}
				$href = esc_url( $normalized, array( 'https', 'http' ) );
				if ( '' === $href ) {
					continue;
				}
				echo '<link rel="preconnect" href="' . esc_attr( $href ) . '" crossorigin />' . "\n";
			}
		}
	}
}
