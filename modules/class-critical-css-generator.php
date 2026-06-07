<?php
/**
 * Auto-generate critical CSS per page type from enqueued stylesheets.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Meyvora_Speed_Critical_CSS_Generator
 */
class Meyvora_Speed_Critical_CSS_Generator implements Meyvora_Speed_Module_Interface {

	/**
	 * @var Meyvora_Speed_Options
	 */
	private Meyvora_Speed_Options $options;

	/**
	 * Current page-type key for this request.
	 *
	 * @var string
	 */
	private string $page_type = '';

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
		if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		add_action( 'template_redirect', array( $this, 'start_buffer' ), 4 );
		add_action( 'template_redirect', array( $this, 'bootstrap' ), 5 );
	}

	/**
	 * Whether automatic critical CSS should run (module enabled via toggle or legacy option).
	 *
	 * @return bool
	 */
	public static function is_module_active( Meyvora_Speed_Options $options ): bool {
		return $options->is_enabled( 'critical_css_generator' ) || (bool) $options->get( 'critical_css_auto', false );
	}

	/**
	 * @return void
	 */
	public function start_buffer(): void {
		if ( ! $this->should_handle_request() ) {
			return;
		}
		ob_start( array( $this, 'defer_stylesheets' ) );
	}

	/**
	 * @return void
	 */
	public function bootstrap(): void {
		if ( ! $this->should_handle_request() ) {
			return;
		}

		$this->page_type = $this->get_page_type();
		if ( '' === $this->page_type ) {
			add_action( 'wp_head', array( $this, 'inject_manual_fallback_only' ), 1 );
			return;
		}

		$file = $this->get_cache_file_path( $this->page_type );
		if ( $this->is_cache_valid( $file ) ) {
			add_action( 'wp_head', array( $this, 'inject_cached_critical' ), 1 );
			return;
		}

		add_action( 'wp_head', array( $this, 'generate_and_cache' ), 999 );
	}

	/**
	 * @return bool
	 */
	private function should_handle_request(): bool {
		if ( ! self::is_module_active( $this->options ) ) {
			return false;
		}
		if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return false;
		}
		if ( defined( 'DOING_CRON' ) && DOING_CRON ) {
			return false;
		}
		return true;
	}

	/**
	 * Page-type slug used for cache filename.
	 *
	 * @return string
	 */
	public function get_page_type(): string {
		if ( function_exists( 'is_shop' ) && function_exists( 'is_product' ) ) {
			if ( is_shop() ) {
				return 'woo-shop';
			}
			if ( is_product() ) {
				return 'woo-product';
			}
		}

		if ( is_front_page() ) {
			return 'front_page';
		}

		if ( is_singular( 'post' ) ) {
			return 'single-post';
		}

		if ( is_page() ) {
			return 'single-page-' . (int) get_queried_object_id();
		}

		if ( is_category() ) {
			return 'category-' . (int) get_queried_object_id();
		}

		if ( is_tag() ) {
			return 'tag-' . (int) get_queried_object_id();
		}

		if ( is_tax() ) {
			$t = get_queried_object();
			if ( $t && isset( $t->taxonomy, $t->term_id ) ) {
				return 'tax-' . sanitize_key( (string) $t->taxonomy ) . '-' . (int) $t->term_id;
			}
		}

		if ( is_post_type_archive() ) {
			$pt = get_query_var( 'post_type' );
			if ( is_array( $pt ) ) {
				$pt = reset( $pt );
			}
			$pt = is_string( $pt ) && '' !== $pt ? $pt : get_post_type();
			if ( is_string( $pt ) && '' !== $pt ) {
				return 'archive-' . sanitize_key( $pt );
			}
		}

		if ( is_home() && ! is_front_page() ) {
			return 'archive-post';
		}

		if ( is_archive() ) {
			return 'archive-general';
		}

		return '';
	}

	/**
	 * @param string $page_type Page-type key.
	 * @return string
	 */
	public function get_cache_file_path( string $page_type ): string {
		$safe = sanitize_file_name( str_replace( array( '/', '\\' ), '-', $page_type ) );
		if ( '' === $safe ) {
			$safe = 'default';
		}

		return trailingslashit( $this->get_cache_dir() ) . $safe . '.css';
	}

	/**
	 * @return string
	 */
	private function get_cache_dir(): string {
		return Meyvora_Speed_Cache_Storage::ensure_subdir( 'critical-css' );
	}

	/**
	 * @param string $file Absolute path.
	 * @return bool
	 */
	private function is_cache_valid( string $file ): bool {
		if ( '' === $file || ! is_readable( $file ) ) {
			return false;
		}
		$ttl = (int) $this->options->get( 'critical_css_cache_ttl', 604800 );
		$ttl = max( 3600, min( 31536000, $ttl ) );

		return ( time() - (int) filemtime( $file ) ) < $ttl;
	}

	/**
	 * @return void
	 */
	public function inject_cached_critical(): void {
		$file = $this->get_cache_file_path( $this->page_type );
		if ( ! is_readable( $file ) ) {
			$this->inject_manual_fallback_only();
			return;
		}
		$css = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( false === $css || trim( $css ) === '' ) {
			$this->inject_manual_fallback_only();
			return;
		}
		echo '<style id="meyvora-critical-css">' . wp_strip_all_tags( $css ) . '</style>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * @return void
	 */
	public function inject_manual_fallback_only(): void {
		$css = trim( (string) $this->options->get( 'critical_css_content', '' ) );
		if ( '' === $css ) {
			return;
		}
		echo '<style id="meyvora-critical-css">' . wp_strip_all_tags( $css ) . '</style>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * @return void
	 */
	public function generate_and_cache(): void {
		global $wp_styles;
		if ( ! ( $wp_styles instanceof \WP_Styles ) ) {
			$this->inject_manual_fallback_only();
			return;
		}

		$combined = '';
		foreach ( (array) $wp_styles->queue as $handle ) {
			if ( ! isset( $wp_styles->registered[ $handle ] ) ) {
				continue;
			}
			$obj = $wp_styles->registered[ $handle ];
			$src = is_object( $obj ) && isset( $obj->src ) ? (string) $obj->src : '';
			if ( '' === $src ) {
				continue;
			}
			$url = $this->style_src_to_url( $src, $wp_styles->base_url ?? '' );
			if ( '' === $url ) {
				continue;
			}
			$path = $this->url_to_path( $url );
			if ( '' === $path || ! is_readable( $path ) ) {
				continue;
			}
			$raw = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( false === $raw || '' === $raw ) {
				continue;
			}
			$combined .= "\n" . $raw;
		}

		$critical = $this->extract_critical( $combined, $this->page_type );
		if ( trim( $critical ) === '' ) {
			$critical = trim( (string) $this->options->get( 'critical_css_content', '' ) );
		}

		if ( trim( $critical ) === '' ) {
			return;
		}

		$file = $this->get_cache_file_path( $this->page_type );
		if ( '' !== $file ) {
			Meyvora_Speed_Cache_Storage::put_contents( $file, $critical );
		}

		echo '<style id="meyvora-critical-css">' . wp_strip_all_tags( $critical ) . '</style>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * @param string $src  Registered src.
	 * @param string $base WP_Styles base_url.
	 * @return string
	 */
	private function style_src_to_url( string $src, string $base ): string {
		$src = trim( $src );
		if ( preg_match( '#^https?://#i', $src ) ) {
			return esc_url_raw( $src );
		}
		if ( str_starts_with( $src, '//' ) ) {
			$scheme = is_ssl() ? 'https:' : 'http:';

			return esc_url_raw( $scheme . $src );
		}
		if ( '' !== $base ) {
			return esc_url_raw( $base . '/' . ltrim( $src, '/' ) );
		}

		return esc_url_raw( site_url( $src ) );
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
	 * @param string $css       Full CSS.
	 * @param string $page_type Page type key.
	 * @return string
	 */
	public function extract_critical( string $css, string $page_type ): string {
		$css      = $this->strip_css_comments( $css );
		$safelist = $this->parse_safelist_lines();

		$selector_needles = array_merge(
			array(
				':root',
				'html',
				'body',
				'h1',
				'h2',
				'h3',
				'header',
				'nav',
				'.site-header',
				'.navbar',
				'.header',
				'.hero',
				'.banner',
				'.jumbotron',
				'*',
				'*::before',
				'*::after',
			),
			$this->get_page_type_extra_patterns( $page_type ),
			$safelist
		);

		$parts = array();

		if ( preg_match_all( '/@charset[^;]+;/i', $css, $m ) ) {
			$parts = array_merge( $parts, $m[0] );
		}
		if ( preg_match_all( '/@import[^;]+;/i', $css, $m ) ) {
			$parts = array_merge( $parts, $m[0] );
		}

		$offset = 0;
		$n      = strlen( $css );
		while ( $offset < $n ) {
			$ff  = stripos( $css, '@font-face', $offset );
			$kf  = stripos( $css, '@keyframes', $offset );
			$pos = false;
			if ( false !== $ff && ( false === $kf || $ff <= $kf ) ) {
				$pos = $ff;
			} elseif ( false !== $kf ) {
				$pos = $kf;
			}
			if ( false === $pos ) {
				break;
			}
			$slice = substr( $css, $pos );
			$block = $this->extract_balanced_block_from_brace( $slice );
			if ( '' !== $block ) {
				$parts[] = trim( $block );
				$offset  = $pos + strlen( $block );
			} else {
				$offset = $pos + 1;
			}
		}

		if ( preg_match_all( '/:root\s*\{[^}]*\}/is', $css, $m ) ) {
			foreach ( $m[0] as $rule ) {
				$parts[] = trim( $rule );
			}
		}

		foreach ( $selector_needles as $needle ) {
			$needle = trim( (string) $needle );
			if ( '' === $needle ) {
				continue;
			}
			$q = preg_quote( $needle, '/' );
			if ( preg_match_all( '/' . $q . '[^{]*\{[^}]*\}/is', $css, $m ) ) {
				foreach ( $m[0] as $rule ) {
					$parts[] = trim( $rule );
				}
			}
		}

		if ( preg_match_all( '/@media[^{]*\{[^}]*\}/is', $css, $m ) ) {
			foreach ( $m[0] as $media_block ) {
				foreach ( $selector_needles as $needle ) {
					$needle = trim( (string) $needle );
					if ( '' === $needle ) {
						continue;
					}
					if ( stripos( $media_block, $needle ) !== false ) {
						$parts[] = trim( $media_block );
						break;
					}
				}
			}
		}

		$parts  = array_unique( array_filter( array_map( 'trim', $parts ) ) );
		$merged = trim( implode( "\n\n", $parts ) );

		return $this->collapse_blank_lines( $merged );
	}

	/**
	 * Extract @rule ... { ... } starting at beginning of string (e.g. @font-face {).
	 *
	 * @param string $slice CSS starting at @rule.
	 * @return string
	 */
	private function extract_balanced_block_from_brace( string $slice ): string {
		$open = strpos( $slice, '{' );
		if ( false === $open ) {
			return '';
		}
		$depth = 0;
		$len   = strlen( $slice );
		for ( $i = $open; $i < $len; $i++ ) {
			if ( '{' === $slice[ $i ] ) {
				++$depth;
			} elseif ( '}' === $slice[ $i ] ) {
				--$depth;
				if ( 0 === $depth ) {
					return substr( $slice, 0, $i + 1 );
				}
			}
		}

		return '';
	}

	/**
	 * @param string $page_type Page type.
	 * @return array<int, string>
	 */
	private function get_page_type_extra_patterns( string $page_type ): array {
		$extra = array();
		if ( 'front_page' === $page_type ) {
			$extra[] = '.home';
			$extra[] = '.front-page';
			$fid     = (int) get_option( 'page_on_front' );
			if ( $fid > 0 ) {
				$extra[] = '.page-id-' . $fid;
			}
		}
		if ( 'single-post' === $page_type ) {
			$extra = array_merge( $extra, array( '.single', '.post', '.entry', '.single-post' ) );
		}
		if ( str_starts_with( $page_type, 'single-page-' ) ) {
			$extra[] = '.page';
		}
		if ( 'woo-shop' === $page_type ) {
			$extra = array_merge( $extra, array( '.woocommerce', '.products', '.shop' ) );
		}
		if ( 'woo-product' === $page_type ) {
			$extra = array_merge( $extra, array( '.woocommerce', '.product', 'single-product' ) );
		}
		if ( str_starts_with( $page_type, 'category-' ) || 'category' === $page_type ) {
			$extra[] = '.category';
		}

		return $extra;
	}

	/**
	 * @return array<int, string>
	 */
	private function parse_safelist_lines(): array {
		$raw   = (string) $this->options->get( 'critical_css_safelist', '' );
		$lines = preg_split( '/\r\n|\r|\n/', $raw );
		if ( ! is_array( $lines ) ) {
			return array();
		}
		$out = array();
		foreach ( $lines as $line ) {
			$line = trim( $line );
			if ( '' !== $line ) {
				$out[] = $line;
			}
		}

		return $out;
	}

	/**
	 * @param string $css CSS.
	 * @return string
	 */
	private function strip_css_comments( string $css ): string {
		return (string) preg_replace( '#/\*[^*]*\*+([^/*][^*]*\*+)*/#', '', $css );
	}

	/**
	 * @param string $css CSS.
	 * @return string
	 */
	private function collapse_blank_lines( string $css ): string {
		$css = preg_replace( "/\n{3,}/", "\n\n", $css );

		return is_string( $css ) ? trim( $css ) : '';
	}

	/**
	 * Same as manual critical CSS: defer stylesheets + noscript fallback.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public function defer_stylesheets( string $html ): string {
		if ( trim( $html ) === '' ) {
			return $html;
		}

		$deferred = array();

		$html = preg_replace_callback(
			'/<link([^>]+rel=["\']stylesheet["\'][^>]*)>/i',
			function ( array $m ) use ( &$deferred ): string {
				$attrs = $m[1];

				if ( strpos( $attrs, 'meyvora-critical-css' ) !== false ) {
					return $m[0];
				}
				if ( preg_match( '/media=["\']print["\']/', $attrs ) ) {
					return $m[0];
				}

				if ( ! preg_match( '/href=["\']([^"\']+)["\']/', $attrs, $hm ) ) {
					return $m[0];
				}

				$original = $m[0];

				$new_attrs = str_replace( 'rel="stylesheet"', 'rel="preload" as="style" onload="this.onload=null;this.rel=\'stylesheet\'"', $attrs );
				$new_attrs = str_replace( "rel='stylesheet'", "rel='preload' as='style' onload=\"this.onload=null;this.rel='stylesheet'\"", $new_attrs );

				$deferred[] = $original;
				return '<link' . $new_attrs . '>';
			},
			$html
		);

		if ( ! empty( $deferred ) ) {
			$noscript = '<noscript>' . implode( '', $deferred ) . '</noscript>';
			$html     = str_replace( '</head>', $noscript . '</head>', $html );
		}

		return $html;
	}

	/**
	 * Delete all cached critical CSS files.
	 *
	 * @return int Number of files deleted.
	 */
	public static function purge_cache_files(): int {
		return Meyvora_Speed_Cache_Storage::purge_subdir( 'critical-css', 'css' );
	}
}
