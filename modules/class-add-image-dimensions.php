<?php
/**
 * Add missing width/height attributes to images to prevent layout shifts (CLS).
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Meyvora_Speed_Add_Image_Dimensions implements Meyvora_Speed_Module_Interface {

	public function __construct( private Meyvora_Speed_Options $options ) {}

	public function init(): void {
		add_filter( 'the_content', array( $this, 'add_dimensions' ), 20 );
	}

	public function add_dimensions( string $content ): string {
		if ( ! preg_match( '/<img/i', $content ) ) {
			return $content;
		}

		return preg_replace_callback(
			'/<img([^>]+)>/i',
			function ( array $m ): string {
				$attrs = $m[1];
				// Already has both
				if ( preg_match( '/\bwidth\s*=/i', $attrs ) && preg_match( '/\bheight\s*=/i', $attrs ) ) {
					return $m[0];
				}
				// Try to find src and get dimensions
				if ( ! preg_match( '/src=["\']([^"\']+)["\']/', $attrs, $src_m ) ) {
					return $m[0];
				}
				$src = $src_m[1];
				// Only local images
				if ( strpos( $src, home_url() ) === false && strpos( $src, '/' ) !== 0 ) {
					return $m[0];
				}
				$path = str_replace( home_url( '/' ), ABSPATH, $src );
				if ( ! file_exists( $path ) ) {
					return $m[0];
				}
				$size = @getimagesize( $path );
				if ( ! $size ) {
					return $m[0];
				}
				$new_attrs = $attrs;
				if ( ! preg_match( '/\bwidth\s*=/i', $attrs ) ) {
					$new_attrs .= ' width="' . (int) $size[0] . '"';
				}
				if ( ! preg_match( '/\bheight\s*=/i', $attrs ) ) {
					$new_attrs .= ' height="' . (int) $size[1] . '"';
				}
				return '<img' . $new_attrs . '>';
			},
			$content
		);
	}
}
