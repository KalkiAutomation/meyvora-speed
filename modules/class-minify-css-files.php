<?php
/**
 * Minify enqueued CSS files and serve from disk cache.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Meyvora_Speed_Minify_CSS_Files
 */
class Meyvora_Speed_Minify_CSS_Files implements Meyvora_Speed_Module_Interface {

	/**
	 * @var Meyvora_Speed_Options
	 */
	private Meyvora_Speed_Options $options;

	/**
	 * @param Meyvora_Speed_Options $options Options.
	 */
	public function __construct( Meyvora_Speed_Options $options ) {
		$this->options = $options;
	}

	/**
	 * @return void
	 */
	public function init(): void {
		if ( is_admin() ) {
			return;
		}
		add_action( 'wp_print_styles', array( $this, 'process_styles' ), 999 );
	}

	/**
	 * @return void
	 */
	public function process_styles(): void {
		global $wp_styles;
		if ( ! ( $wp_styles instanceof WP_Styles ) || empty( $wp_styles->queue ) ) {
			return;
		}

		$exclude = $this->parse_handle_list( (string) $this->options->get( 'minify_css_exclude', '' ) );
		$dir     = Meyvora_Speed_Cache_Storage::ensure_subdir( 'css' );
		if ( '' === $dir ) {
			return;
		}

		foreach ( $wp_styles->queue as $handle ) {
			if ( in_array( $handle, $exclude, true ) ) {
				continue;
			}
			if ( empty( $wp_styles->registered[ $handle ] ) ) {
				continue;
			}
			$obj = $wp_styles->registered[ $handle ];
			if ( ! $obj->src ) {
				continue;
			}

			$src = $this->get_full_style_src( $obj, $wp_styles );
			if ( '' === $src || ! $this->is_local_url( $src ) ) {
				continue;
			}

			$path = $this->url_to_path( $src );
			if ( '' === $path || ! is_readable( $path ) ) {
				continue;
			}

			$raw = @file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( false === $raw || '' === $raw ) {
				continue;
			}

			$hash     = md5( $raw );
			$safe_h   = $this->sanitize_handle_for_filename( $handle );
			$filename = $safe_h . '-' . $hash . '.min.css';
			$dest     = trailingslashit( $dir ) . $filename;

			if ( ! is_file( $dest ) ) {
				$min = $this->minify_css( $raw );
				if ( ! Meyvora_Speed_Cache_Storage::put_contents( $dest, $min ) ) {
					continue;
				}
			}

			$base      = Meyvora_Speed_Cache_Storage::get_url( 'css' );
			$cache_url = '' !== $base ? trailingslashit( $base ) . $filename : '';
			$obj->src  = $cache_url;
			$obj->ver  = null;
		}
	}

	/**
	 * @param _WP_Dependency $dep       Style object.
	 * @param WP_Styles      $wp_styles Styles instance.
	 * @return string
	 */
	private function get_full_style_src( $dep, WP_Styles $wp_styles ): string {
		$src = $dep->src;
		if ( ! is_string( $src ) || '' === $src ) {
			return '';
		}
		if ( preg_match( '|^(https?:)?//|', $src ) ) {
			if ( str_starts_with( $src, '//' ) ) {
				$scheme = wp_parse_url( home_url(), PHP_URL_SCHEME );
				$scheme = is_string( $scheme ) ? $scheme : 'https';

				return $scheme . ':' . $src;
			}
			return $src;
		}
		if ( str_starts_with( $src, '/' ) ) {
			return home_url( $src );
		}

		return $wp_styles->base_url . $src;
	}

	/**
	 * @param string $url URL.
	 * @return bool
	 */
	private function is_local_url( string $url ): bool {
		$home = wp_parse_url( home_url(), PHP_URL_HOST );
		$h    = wp_parse_url( $url, PHP_URL_HOST );
		if ( ! is_string( $home ) || ! is_string( $h ) ) {
			return false;
		}

		return strtolower( $h ) === strtolower( $home );
	}

	/**
	 * Map public URL to filesystem path under ABSPATH.
	 *
	 * @param string $url Full URL without query string.
	 * @return string
	 */
	public function url_to_path( string $url ): string {
		$url    = preg_replace( '/[?#].*$/', '', $url );
		$parsed = wp_parse_url( $url );
		if ( false === $parsed || empty( $parsed['path'] ) ) {
			return '';
		}

		$home_path = wp_parse_url( home_url(), PHP_URL_PATH );
		$home_path = is_string( $home_path ) ? $home_path : '';
		$home_path = '/' === $home_path ? '' : untrailingslashit( $home_path );

		$path = $parsed['path'];
		if ( '' !== $home_path && str_starts_with( $path, $home_path ) ) {
			$rel = substr( $path, strlen( $home_path ) );
		} else {
			$rel = $path;
		}
		$rel = ltrim( str_replace( '\\', '/', (string) $rel ), '/' );
		if ( '' === $rel ) {
			return '';
		}

		return wp_normalize_path( ABSPATH . $rel );
	}

	/**
	 * @param string $handles Comma or newline separated handles.
	 * @return array<int, string>
	 */
	private function parse_handle_list( string $handles ): array {
		$handles = str_replace( array( "\r\n", "\r", "\n" ), ',', $handles );
		$parts   = explode( ',', $handles );
		$out     = array();
		foreach ( $parts as $p ) {
			$p = sanitize_key( trim( $p ) );
			if ( '' !== $p ) {
				$out[] = $p;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * @param string $handle Script/style handle.
	 * @return string
	 */
	private function sanitize_handle_for_filename( string $handle ): string {
		$h = preg_replace( '/[^a-zA-Z0-9_-]/', '', $handle );

		return '' !== $h ? $h : 'h';
	}

	/**
	 * @param string $css Raw CSS.
	 * @return string
	 */
	public function minify_css( string $css ): string {
		$css = preg_replace( '#/\*(?!!)[\s\S]*?\*/#', '', $css );
		$css = preg_replace( '/\s+/', ' ', $css );
		$css = preg_replace( '/\s*([{}:;,>+~])\s*/', '$1', $css );
		$css = preg_replace( '/;}/', '}', $css );
		$css = preg_replace( '/([:,(])\s*0(?:px|em|rem|ex|ch|vw|vh|vmin|vmax|%|pt|pc|in|cm|mm)\b/i', '${1}0', $css );
		$css = trim( $css );

		return $css;
	}
}
