<?php
/**
 * Combine enqueued JavaScript files (head and footer separately).
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Meyvora_Speed_Combine_JS
 */
class Meyvora_Speed_Combine_JS implements Meyvora_Speed_Module_Interface {

	/**
	 * @var Meyvora_Speed_Options
	 */
	private Meyvora_Speed_Options $options;

	/**
	 * Never combine these handles.
	 *
	 * @var array<int, string>
	 */
	private array $jquery_handles = array( 'jquery', 'jquery-core', 'jquery-migrate' );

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
		add_action( 'wp_print_scripts', array( $this, 'process_scripts' ), 1000 );
	}

	/**
	 * @return void
	 */
	public function process_scripts(): void {
		global $wp_scripts;
		if ( ! ( $wp_scripts instanceof WP_Scripts ) || empty( $wp_scripts->queue ) ) {
			return;
		}

		$exclude = $this->parse_handle_list( (string) $this->options->get( 'combine_js_exclude', '' ) );
		$dir     = Meyvora_Speed_Cache_Storage::ensure_subdir( 'js' );
		if ( '' === $dir ) {
			return;
		}

		$head_candidates   = array();
		$footer_candidates = array();

		foreach ( $wp_scripts->queue as $handle ) {
			if ( in_array( $handle, $this->jquery_handles, true ) ) {
				continue;
			}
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

			if ( $this->is_script_in_footer( $obj, $wp_scripts, $handle ) ) {
				$footer_candidates[] = $handle;
			} else {
				$head_candidates[] = $handle;
			}
		}

		$this->combine_group( $head_candidates, $wp_scripts, $dir, false );
		$this->combine_group( $footer_candidates, $wp_scripts, $dir, true );
	}

	/**
	 * @param _WP_Dependency $obj Script object.
	 * @param WP_Scripts     $wp_scripts Scripts.
	 * @param string         $handle Handle.
	 * @return bool
	 */
	private function is_script_in_footer( $obj, WP_Scripts $wp_scripts, string $handle ): bool {
		if ( method_exists( $wp_scripts, 'get_data' ) ) {
			$g = $wp_scripts->get_data( $handle, 'group' );
			if ( false !== $g && (int) 1 === $g ) {
				return true;
			}
		}
		return ! empty( $obj->extra['group'] ) && (int) 1 === $obj->extra['group'];
	}

	/**
	 * @param array<int, string> $candidates Handles.
	 * @param WP_Scripts         $wp_scripts Scripts.
	 * @param string             $dir Cache dir.
	 * @param bool               $in_footer Footer flag.
	 * @return void
	 */
	private function combine_group( array $candidates, WP_Scripts $wp_scripts, string $dir, bool $in_footer ): void {
		if ( count( $candidates ) < 2 ) {
			return;
		}

		$ordered = $this->order_handles_by_deps( $candidates, $wp_scripts );
		$id      = md5( implode( ',', $ordered ) . ( $in_footer ? '-f' : '-h' ) );
		$fname   = 'combined-' . $id . '.js';
		$dest    = trailingslashit( $dir ) . $fname;

		if ( ! is_file( $dest ) ) {
			$parts = array();
			foreach ( $ordered as $handle ) {
				$obj  = $wp_scripts->registered[ $handle ];
				$src  = $this->get_full_script_src( $obj, $wp_scripts );
				$path = $this->url_to_path( $src );
				$raw  = @file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
				if ( false === $raw ) {
					return;
				}
				$parts[] = "\n/* " . $handle . " */\n" . $raw;
			}
			$blob = implode( '', $parts );
			if ( ! Meyvora_Speed_Cache_Storage::put_contents( $dest, $blob ) ) {
				return;
			}
		}

		$deps_merge = array();
		foreach ( $ordered as $h ) {
			if ( empty( $wp_scripts->registered[ $h ]->deps ) ) {
				continue;
			}
			foreach ( $wp_scripts->registered[ $h ]->deps as $d ) {
				if ( ! in_array( $d, $ordered, true ) ) {
					$deps_merge[] = $d;
				}
			}
		}
		$deps_merge = array_values( array_unique( $deps_merge ) );

		foreach ( $ordered as $h ) {
			wp_dequeue_script( $h );
		}

		$handle_new = $in_footer ? 'meyvora-combined-js-footer' : 'meyvora-combined-js-head';
		$base       = Meyvora_Speed_Cache_Storage::get_url( 'js' );
		$url        = '' !== $base ? trailingslashit( $base ) . $fname : '';
		if ( '' === $url ) {
			return;
		}
		wp_enqueue_script( $handle_new, $url, $deps_merge, MEYVORA_SPEED_VERSION, $in_footer );
	}

	/**
	 * @param array<int, string> $queue Queue.
	 * @param WP_Scripts         $wp_scripts Scripts.
	 * @return array<int, string>
	 */
	private function order_handles_by_deps( array $queue, WP_Scripts $wp_scripts ): array {
		$in_q     = array_flip( $queue );
		$out      = array();
		$added    = array();
		$visiting = array();

		$visit = function ( string $h ) use ( &$visit, &$out, &$added, &$visiting, $in_q, $wp_scripts ) {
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
			if ( ! empty( $wp_scripts->registered[ $h ]->deps ) ) {
				foreach ( $wp_scripts->registered[ $h ]->deps as $d ) {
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
	 * @param _WP_Dependency $dep         Script object.
	 * @param WP_Scripts     $wp_scripts Scripts.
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
