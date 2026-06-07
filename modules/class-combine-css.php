<?php
/**
 * Combine enqueued CSS files into one cached stylesheet.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Meyvora_Speed_Combine_CSS
 */
class Meyvora_Speed_Combine_CSS implements Meyvora_Speed_Module_Interface {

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
		add_action( 'wp_print_styles', array( $this, 'process_styles' ), 1000 );
	}

	/**
	 * @return void
	 */
	public function process_styles(): void {
		global $wp_styles;
		if ( ! ( $wp_styles instanceof WP_Styles ) || empty( $wp_styles->queue ) ) {
			return;
		}

		$exclude = $this->parse_handle_list( (string) $this->options->get( 'combine_css_exclude', '' ) );
		$dir     = Meyvora_Speed_Cache_Storage::ensure_subdir( 'css' );
		if ( '' === $dir ) {
			return;
		}

		$candidates = array();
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
			$candidates[] = $handle;
		}

		if ( count( $candidates ) < 2 ) {
			return;
		}

		$ordered = $this->order_handles_by_deps( $candidates, $wp_styles );
		$id      = md5( implode( ',', $ordered ) );
		$fname   = 'combined-' . $id . '.css';
		$dest    = trailingslashit( $dir ) . $fname;

		if ( ! is_file( $dest ) ) {
			$parts = array();
			foreach ( $ordered as $handle ) {
				$obj  = $wp_styles->registered[ $handle ];
				$src  = $this->get_full_style_src( $obj, $wp_styles );
				$path = $this->url_to_path( $src );
				$raw  = @file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
				if ( false === $raw ) {
					return;
				}
				$fixed   = $this->prefix_css_urls( $raw, $src );
				$parts[] = "\n/* " . $handle . " */\n" . $fixed;
			}
			$blob = implode( '', $parts );
			if ( ! Meyvora_Speed_Cache_Storage::put_contents( $dest, $blob ) ) {
				return;
			}
		}

		$deps_merge = array();
		foreach ( $ordered as $h ) {
			if ( empty( $wp_styles->registered[ $h ]->deps ) ) {
				continue;
			}
			foreach ( $wp_styles->registered[ $h ]->deps as $d ) {
				if ( ! in_array( $d, $ordered, true ) ) {
					$deps_merge[] = $d;
				}
			}
		}
		$deps_merge = array_values( array_unique( $deps_merge ) );

		foreach ( $ordered as $h ) {
			wp_dequeue_style( $h );
		}

		$base = Meyvora_Speed_Cache_Storage::get_url( 'css' );
		$url  = '' !== $base ? trailingslashit( $base ) . $fname : '';
		if ( '' === $url ) {
			return;
		}
		wp_enqueue_style( 'meyvora-combined-css', $url, $deps_merge, MEYVORA_SPEED_VERSION );
	}

	/**
	 * @param string $css  CSS text.
	 * @param string $file_url Source file URL.
	 * @return string
	 */
	private function prefix_css_urls( string $css, string $file_url ): string {
		$base = trailingslashit( dirname( $file_url ) );

		return (string) preg_replace_callback(
			'#url\s*\(\s*([\'"]?)([^\'"\)]+)\1\s*\)#i',
			function ( array $m ) use ( $base ): string {
				$q   = $m[1];
				$ref = trim( $m[2] );
				if ( '' === $ref || str_starts_with( $ref, 'data:' ) || str_starts_with( $ref, '#' ) ) {
					return $m[0];
				}
				if ( preg_match( '#^(https?:)?//#', $ref ) ) {
					return $m[0];
				}
				if ( str_starts_with( $ref, '/' ) ) {
					$abs = home_url( $ref );
				} else {
					$abs = $this->resolve_relative_url( $base, $ref );
				}

				return 'url(' . $q . $abs . $q . ')';
			},
			$css
		);
	}

	/**
	 * @param string $base_dir_url Directory URL ending with /.
	 * @param string $relative Relative reference.
	 * @return string
	 */
	private function resolve_relative_url( string $base_dir_url, string $relative ): string {
		$p = wp_parse_url( $base_dir_url );
		if ( false === $p || empty( $p['scheme'] ) || empty( $p['host'] ) ) {
			return $base_dir_url . $relative;
		}
		$scheme = $p['scheme'];
		$host   = $p['host'];
		$path   = isset( $p['path'] ) ? $p['path'] : '/';
		$merged = $path . $relative;
		$parts  = explode( '/', $merged );
		$stack  = array();
		foreach ( $parts as $seg ) {
			if ( '' === $seg || '.' === $seg ) {
				continue;
			}
			if ( '..' === $seg ) {
				array_pop( $stack );
				continue;
			}
			$stack[] = $seg;
		}
		$new_path = '/' . implode( '/', $stack );

		return $scheme . '://' . $host . $new_path;
	}

	/**
	 * @param array<int, string> $queue Handles.
	 * @param WP_Styles          $wp_styles Styles.
	 * @return array<int, string>
	 */
	private function order_handles_by_deps( array $queue, WP_Styles $wp_styles ): array {
		$in_q     = array_flip( $queue );
		$out      = array();
		$added    = array();
		$visiting = array();

		$visit = function ( string $h ) use ( &$visit, &$out, &$added, &$visiting, $in_q, $wp_styles ) {
			if ( ! isset( $in_q[ $h ] ) ) {
				return;
			}
			if ( isset( $added[ $h ] ) ) {
				return;
			}
			if ( isset( $visiting[ $h ] ) ) {
				return;
			}
			$visiting[ $h ] = true;
			if ( ! empty( $wp_styles->registered[ $h ]->deps ) ) {
				foreach ( $wp_styles->registered[ $h ]->deps as $d ) {
					$visit( $d );
				}
			}
			unset( $visiting[ $h ] );
			$added[ $h ] = true;
			$out[]       = $h;
		};

		foreach ( $queue as $h ) {
			$visit( $h );
		}

		return $out;
	}

	/**
	 * @param _WP_Dependency $dep       Style object.
	 * @param WP_Styles      $wp_styles Styles.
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
	 * @param string $url Full URL.
	 * @return string
	 */
	private function url_to_path( string $url ): string {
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
	 * @param string $handles List string.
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
}
