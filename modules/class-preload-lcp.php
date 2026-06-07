<?php
/**
 * Output <link rel="preload"> tags for critical resources.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Meyvora_Speed_Preload_LCP implements Meyvora_Speed_Module_Interface {

	public function __construct( private Meyvora_Speed_Options $options ) {}

	public function init(): void {
		add_action( 'wp_head', array( $this, 'print_preloads' ), 1 );
	}

	public function print_preloads(): void {
		$raw = $this->options->get( 'preload_urls', '' );
		if ( ! is_string( $raw ) || trim( $raw ) === '' ) {
			return;
		}
		$lines = preg_split( '/[\r\n]+/', $raw, -1, PREG_SPLIT_NO_EMPTY );
		$seen  = array();

		foreach ( $lines as $line ) {
			$url = trim( $line );
			if ( '' === $url ) {
				continue;
			}
			if ( isset( $seen[ $url ] ) ) {
				continue;
			}
			$seen[ $url ] = true;

			$as   = $this->detect_as( $url );
			$href = esc_url( $url, array( 'https', 'http' ) );
			if ( '' === $href ) {
				continue;
			}

			if ( 'font' === $as ) {
				echo '<link rel="preload" href="' . esc_attr( $href ) . '" as="' . esc_attr( $as ) . '" crossorigin="anonymous" />' . "\n";
			} else {
				echo '<link rel="preload" href="' . esc_attr( $href ) . '" as="' . esc_attr( $as ) . '" />' . "\n";
			}
		}
	}

	private function detect_as( string $url ): string {
		$path = wp_parse_url( $url, PHP_URL_PATH );
		if ( ! is_string( $path ) ) {
			return 'fetch';
		}
		$ext        = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
		$image_exts = array( 'jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'svg' );
		$font_exts  = array( 'woff', 'woff2', 'ttf', 'otf', 'eot' );
		if ( 'css' === $ext ) {
			return 'style';
		}
		if ( 'js' === $ext ) {
			return 'script';
		}
		if ( in_array( $ext, $font_exts, true ) ) {
			return 'font';
		}
		if ( in_array( $ext, $image_exts, true ) ) {
			return 'image';
		}
		return 'fetch';
	}
}
