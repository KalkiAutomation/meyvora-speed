<?php
/**
 * Self-host Google Fonts: download woff2 to /wp-content/fonts/meyvora/ and serve cached CSS.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Meyvora_Speed_Google_Fonts_Local
 */
class Meyvora_Speed_Google_Fonts_Local implements Meyvora_Speed_Module_Interface {

	/**
	 * User-Agent that receives woff2 @font-face rules from Google Fonts CSS API.
	 */
	public const USER_AGENT_WOFF2 = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36';

	/**
	 * Cached CSS validity (seconds).
	 */
	private const CSS_MAX_AGE = 604800;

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
	 * @return string Absolute path with trailing slash.
	 */
	public static function get_font_dir(): string {
		return trailingslashit( wp_normalize_path( WP_CONTENT_DIR . '/fonts/meyvora' ) );
	}

	/**
	 * @return string Public URL with trailing slash.
	 */
	public static function get_font_url_base(): string {
		return trailingslashit( content_url( 'fonts/meyvora' ) );
	}

	/**
	 * @return string Absolute path with trailing slash.
	 */
	public static function get_css_cache_dir(): string {
		$dir = Meyvora_Speed_Cache_Storage::get_dir( 'fonts' );
		return '' !== $dir ? trailingslashit( $dir ) : '';
	}

	/**
	 * @return void
	 */
	public function init(): void {
		if ( ! $this->options->is_enabled( 'google_fonts_local' ) ) {
			return;
		}

		$fs_ok = self::ensure_directories();
		if ( ! $fs_ok ) {
			if ( is_admin() ) {
				add_action( 'admin_notices', array( $this, 'maybe_filesystem_notice' ) );
			} else {
				set_transient( 'meyvora_gfl_fs_warning', 1, DAY_IN_SECONDS );
			}
			return;
		}

		if ( is_admin() ) {
			return;
		}

		add_filter( 'style_loader_src', array( $this, 'maybe_localize_fonts_url' ), 20 );
		add_filter( 'style_loader_tag', array( $this, 'maybe_localize_fonts_tag' ), 20, 4 );
	}

	/**
	 * Show notice in wp-admin when font directories are not writable.
	 *
	 * @return void
	 */
	public function maybe_filesystem_notice(): void {
		if ( ! current_user_can( MEYVORA_SPEED_CAPABILITY ) ) {
			return;
		}
		if ( get_transient( 'meyvora_gfl_fs_warning' ) ) {
			delete_transient( 'meyvora_gfl_fs_warning' );
		} elseif ( self::ensure_directories() ) {
			return;
		}
		echo '<div class="notice notice-error is-dismissible"><p>';
		echo esc_html__( 'Meyvora Speed: Self-Host Google Fonts is enabled but /wp-content/fonts/ or the CSS cache directory is not writable. Self-hosting is disabled until permissions are fixed.', 'meyvora-speed' );
		echo '</p></div>';
	}

	/**
	 * Create dirs, index.php placeholders, and verify writable.
	 *
	 * @return bool
	 */
	public static function ensure_directories(): bool {
		$dirs = array(
			self::get_font_dir(),
			Meyvora_Speed_Cache_Storage::ensure_subdir( 'fonts' ),
		);
		foreach ( $dirs as $dir ) {
			if ( '' === $dir || ! wp_mkdir_p( $dir ) ) {
				return false;
			}
			$index = trailingslashit( $dir ) . 'index.php';
			if ( ! is_file( $index ) ) {
				Meyvora_Speed_Cache_Storage::put_contents( $index, "<?php\n// Silence is golden.\n" );
			}
			$wp_dir = wp_normalize_path( $dir );
			global $wp_filesystem;
			if ( empty( $wp_filesystem ) ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
				WP_Filesystem();
			}
			if ( ! $wp_filesystem->is_writable( $wp_dir ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * @param string $src Stylesheet URL.
	 * @return string
	 */
	public function maybe_localize_fonts_url( string $src ): string {
		if ( '' === $src || ! self::is_google_fonts_stylesheet_url( $src ) ) {
			return $src;
		}
		$local = self::get_or_generate_local_css( $src );
		return is_string( $local ) && '' !== $local ? $local : $src;
	}

	/**
	 * @param string $tag    Full link tag HTML.
	 * @param string $handle Style handle.
	 * @param string $href   Stylesheet URL (WordPress 5.8+).
	 * @param string $_media Media attribute (unused; filter signature).
	 * @return string
	 */
	public function maybe_localize_fonts_tag( string $tag, string $handle, string $href = '', string $_media = 'all' ): string {
		if ( '' === $href && preg_match( '/href=[\'"]([^\'"]+)[\'"]/', $tag, $m ) ) {
			$href = $m[1];
		}
		if ( '' === $href ) {
			return $tag;
		}
		if ( ! self::is_google_fonts_stylesheet_url( $href ) ) {
			return $tag;
		}
		$local = self::get_or_generate_local_css( $href );
		if ( ! is_string( $local ) || '' === $local ) {
			return $tag;
		}
		return str_replace( $href, esc_url( $local ), $tag );
	}

	/**
	 * @param string $url URL to test.
	 * @return bool
	 */
	public static function is_google_fonts_stylesheet_url( string $url ): bool {
		return false !== strpos( $url, 'fonts.googleapis.com' );
	}

	/**
	 * @param string $gfonts_url Google Fonts CSS URL.
	 * @return string|false Local CSS URL or false.
	 */
	public static function get_or_generate_local_css( string $gfonts_url ): string|false {
		$gfonts_url = esc_url_raw( $gfonts_url );
		if ( '' === $gfonts_url || ! self::is_google_fonts_stylesheet_url( $gfonts_url ) ) {
			return false;
		}

		$cache_key = md5( $gfonts_url );
		$css_file  = self::get_css_cache_dir() . $cache_key . '.css';

		if ( is_readable( $css_file ) ) {
			$mtime = (int) filemtime( $css_file );
			if ( $mtime > 0 && ( time() - $mtime ) < self::CSS_MAX_AGE ) {
				return self::file_path_to_content_url( $css_file );
			}
		}

		if ( self::download_and_cache( $gfonts_url, $css_file ) ) {
			return self::file_path_to_content_url( $css_file );
		}

		return false;
	}

	/**
	 * @param string $abs_path Absolute path under uploads or wp-content.
	 * @return string
	 */
	private static function file_path_to_content_url( string $abs_path ): string {
		$abs_path = wp_normalize_path( $abs_path );
		$upload   = wp_upload_dir();
		if ( empty( $upload['error'] ) ) {
			$upload_base = wp_normalize_path( $upload['basedir'] );
			if ( 0 === strpos( $abs_path, $upload_base ) ) {
				$rel = ltrim( substr( $abs_path, strlen( $upload_base ) ), '/' );
				return trailingslashit( $upload['baseurl'] ) . $rel;
			}
		}
		$base = wp_normalize_path( WP_CONTENT_DIR );
		if ( 0 !== strpos( $abs_path, $base ) ) {
			return '';
		}
		$rel = ltrim( substr( $abs_path, strlen( $base ) ), '/' );
		return content_url( $rel );
	}

	/**
	 * @param string $gfonts_url Remote CSS URL.
	 * @param string $css_file   Destination file.
	 * @return bool
	 */
	public static function download_and_cache( string $gfonts_url, string $css_file ): bool {
		if ( ! self::ensure_directories() ) {
			return false;
		}

		$response = wp_remote_get(
			$gfonts_url,
			array(
				'timeout'     => 15,
				'user-agent'  => self::USER_AGENT_WOFF2,
				'headers'     => array(
					'Accept' => 'text/css,*/*',
				),
				'redirection' => 3,
			)
		);

		if ( is_wp_error( $response ) ) {
			return false;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 300 ) {
			return false;
		}

		$body = wp_remote_retrieve_body( $response );
		if ( ! is_string( $body ) || '' === $body ) {
			return false;
		}

		$css = self::localize_font_urls_in_css( $body );
		$css = self::ensure_font_display_swap( $css );

		$dir = dirname( $css_file );
		if ( ! wp_mkdir_p( $dir ) ) {
			return false;
		}

		if ( ! Meyvora_Speed_Cache_Storage::put_contents( $css_file, $css ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Replace fonts.gstatic.com woff2 URLs with local copies; keep originals on failure.
	 *
	 * @param string $css Raw CSS from Google.
	 * @return string
	 */
	private static function localize_font_urls_in_css( string $css ): string {
		if ( ! preg_match_all( '/url\s*\(\s*[\'"]?(https?:\/\/[^)]+?)[\'"]?\s*\)/i', $css, $matches, PREG_SET_ORDER ) ) {
			return $css;
		}

		$seen = array();
		foreach ( $matches as $m ) {
			$raw_url = $m[1];
			if ( isset( $seen[ $raw_url ] ) ) {
				continue;
			}
			$seen[ $raw_url ] = true;

			$parsed = wp_parse_url( $raw_url );
			$host   = isset( $parsed['host'] ) ? strtolower( (string) $parsed['host'] ) : '';
			if ( 'fonts.gstatic.com' !== $host ) {
				continue;
			}

			$path = isset( $parsed['path'] ) ? (string) $parsed['path'] : '';
			if ( false === stripos( $path, '.woff2' ) && false === stripos( $raw_url, 'woff2' ) ) {
				continue;
			}

			$local_url = self::download_single_font_file( $raw_url );
			if ( is_string( $local_url ) && '' !== $local_url ) {
				$css = str_replace( $raw_url, $local_url, $css );
			}
		}

		return $css;
	}

	/**
	 * Download a single font file to FONT_DIR; return local URL or empty string on failure.
	 *
	 * @param string $url Remote URL (must be fonts.gstatic.com).
	 * @return string
	 */
	private static function download_single_font_file( string $url ): string {
		$parsed = wp_parse_url( $url );
		$host   = isset( $parsed['host'] ) ? strtolower( (string) $parsed['host'] ) : '';
		if ( 'fonts.gstatic.com' !== $host ) {
			return '';
		}

		$path     = isset( $parsed['path'] ) ? (string) $parsed['path'] : '';
		$filename = sanitize_file_name( basename( $path ) );
		if ( '' === $filename || false === stripos( $filename, '.woff2' ) ) {
			return '';
		}

		$local_path = self::get_font_dir() . $filename;
		if ( is_readable( $local_path ) && filesize( $local_path ) > 0 ) {
			return self::get_font_url_base() . $filename;
		}

		$response = wp_remote_get(
			$url,
			array(
				'timeout'    => 30,
				'user-agent' => self::USER_AGENT_WOFF2,
			)
		);

		if ( is_wp_error( $response ) ) {
			return '';
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 300 ) {
			return '';
		}

		$data = wp_remote_retrieve_body( $response );
		if ( ! is_string( $data ) || strlen( $data ) < 32 ) {
			return '';
		}

		if ( ! wp_mkdir_p( self::get_font_dir() ) ) {
			return '';
		}

		if ( ! Meyvora_Speed_Cache_Storage::put_contents( $local_path, $data ) ) {
			return '';
		}

		return self::get_font_url_base() . $filename;
	}

	/**
	 * @param string $css CSS text.
	 * @return string
	 */
	private static function ensure_font_display_swap( string $css ): string {
		return (string) preg_replace_callback(
			'/@font-face\s*\{([^}]*)\}/is',
			static function ( array $m ): string {
				$inner = $m[1];
				if ( false !== stripos( $inner, 'font-display' ) ) {
					return $m[0];
				}
				$inner = trim( $inner );
				return '@font-face { font-display: swap; ' . $inner . ' }';
			},
			$css
		);
	}

	/**
	 * Delete cached CSS files (not font binaries).
	 *
	 * @return int Number of files removed.
	 */
	public static function purge_font_cache(): int {
		$dir = self::get_css_cache_dir();
		if ( ! is_dir( $dir ) ) {
			return 0;
		}
		$count = 0;
		$files = glob( trailingslashit( $dir ) . '*' );
		if ( ! is_array( $files ) ) {
			return 0;
		}
		foreach ( $files as $file ) {
			if ( ! is_string( $file ) || ! is_file( $file ) ) {
				continue;
			}
			$b = basename( $file );
			if ( 'index.php' === $b ) {
				continue;
			}
			if ( @unlink( $file ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
				++$count;
			}
		}
		return $count;
	}

	/**
	 * @return array<int, array{filename: string, size: int, url: string}>
	 */
	public static function get_cached_fonts_list(): array {
		$dir = self::get_font_dir();
		if ( ! is_dir( $dir ) ) {
			return array();
		}
		$out   = array();
		$files = glob( trailingslashit( $dir ) . '*.woff2' );
		if ( ! is_array( $files ) ) {
			return array();
		}
		$base = self::get_font_url_base();
		foreach ( $files as $path ) {
			if ( ! is_readable( $path ) ) {
				continue;
			}
			$name  = basename( $path );
			$out[] = array(
				'filename' => $name,
				'size'     => (int) filesize( $path ),
				'url'      => $base . $name,
			);
		}
		return $out;
	}

	/**
	 * @return int
	 */
	public static function get_css_cache_count(): int {
		$dir = self::get_css_cache_dir();
		if ( ! is_dir( $dir ) ) {
			return 0;
		}
		$n     = 0;
		$files = glob( trailingslashit( $dir ) . '*.css' );
		if ( is_array( $files ) ) {
			$n = count( $files );
		}
		return $n;
	}
}
