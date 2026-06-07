<?php
/**
 * Minify enqueued JavaScript files and serve from disk cache.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Meyvora_Speed_Minify_JS_Files
 */
class Meyvora_Speed_Minify_JS_Files implements Meyvora_Speed_Module_Interface {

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
		add_action( 'wp_print_scripts', array( $this, 'process_scripts' ), 999 );
	}

	/**
	 * @return void
	 */
	public function process_scripts(): void {
		global $wp_scripts;
		if ( ! ( $wp_scripts instanceof WP_Scripts ) || empty( $wp_scripts->queue ) ) {
			return;
		}

		$exclude = $this->parse_handle_list( (string) $this->options->get( 'minify_js_exclude', '' ) );
		$dir     = Meyvora_Speed_Cache_Storage::ensure_subdir( 'js' );
		if ( '' === $dir ) {
			return;
		}

		foreach ( $wp_scripts->queue as $handle ) {
			if ( in_array( $handle, $exclude, true ) ) {
				continue;
			}
			if ( empty( $wp_scripts->registered[ $handle ] ) ) {
				continue;
			}
			$obj = $wp_scripts->registered[ $handle ];
			if ( ! $obj->src ) {
				continue;
			}

			$src = $this->get_full_script_src( $obj, $wp_scripts );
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
			$filename = $safe_h . '-' . $hash . '.min.js';
			$dest     = trailingslashit( $dir ) . $filename;

			if ( ! is_file( $dest ) ) {
				$min = $this->minify_js( $raw );
				if ( ! Meyvora_Speed_Cache_Storage::put_contents( $dest, $min ) ) {
					continue;
				}
			}

			$base      = Meyvora_Speed_Cache_Storage::get_url( 'js' );
			$cache_url = '' !== $base ? trailingslashit( $base ) . $filename : '';
			$obj->src  = $cache_url;
			$obj->ver  = null;
		}
	}

	/**
	 * @param _WP_Dependency $dep         Script object.
	 * @param WP_Scripts     $wp_scripts Scripts instance.
	 * @return string
	 */
	private function get_full_script_src( $dep, WP_Scripts $wp_scripts ): string {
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

		return $wp_scripts->base_url . $src;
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
	 * @param string $handle Handle.
	 * @return string
	 */
	private function sanitize_handle_for_filename( string $handle ): string {
		$h = preg_replace( '/[^a-zA-Z0-9_-]/', '', $handle );

		return '' !== $h ? $h : 'h';
	}

	/**
	 * Conservative JS minification.
	 *
	 * @param string $js Raw JS.
	 * @return string
	 */
	public function minify_js( string $js ): string {
		$protected = array();
		$key       = 0;

		$replaced = preg_replace_callback(
			'/(?:\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\]|\\\\.)*"|`(?:[^`\\\\]|\\\\.)*`)/s',
			function ( array $m ) use ( &$protected, &$key ): string {
				$k               = '___MEYVORAP' . $key . '___';
				$protected[ $k ] = $m[0];
				$key++;
				return $k;
			},
			$js
		);

		if ( null === $replaced ) {
			return $js;
		}
		$js = $replaced;

		$js = preg_replace( '#/\*(?!!)[\s\S]*?\*/#', '', $js );
		$js = preg_replace( '#//[^\n]*#', '', $js );
		$js = preg_replace( '/[ \t]+/', ' ', $js );
		$js = preg_replace( '/\s*\n\s*/', "\n", $js );

		foreach ( $protected as $k => $orig ) {
			$js = str_replace( $k, $orig, $js );
		}

		return trim( $js );
	}
}
