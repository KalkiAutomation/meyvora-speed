<?php
/**
 * Full-page HTML cache: capture output and write static files for advanced-cache.php.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Meyvora_Speed_Page_Cache
 */
class Meyvora_Speed_Page_Cache implements Meyvora_Speed_Module_Interface {

	/**
	 * @var Meyvora_Speed_Options
	 */
	private Meyvora_Speed_Options $options;

	/**
	 * Whether this request should persist HTML to disk when the buffer ends.
	 *
	 * @var bool
	 */
	private bool $should_persist = false;

	/**
	 * @param Meyvora_Speed_Options $options Options.
	 */
	public function __construct( Meyvora_Speed_Options $options ) {
		$this->options = $options;
	}

	/**
	 * Register template output buffering.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'template_redirect', array( $this, 'maybe_start_buffer' ), 1 );
	}

	/**
	 * Start output buffering for cacheable frontend GET requests.
	 *
	 * @return void
	 */
	public function maybe_start_buffer(): void {
		if ( is_admin() || wp_doing_ajax() || ( defined( 'DOING_CRON' ) && DOING_CRON ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		if ( ! $this->should_cache_request() ) {
			return;
		}
		$this->should_persist = true;
		ob_start( array( $this, 'output_callback' ) );
	}

	/**
	 * Whether the current request may be cached.
	 *
	 * @return bool
	 */
	private function should_cache_request(): bool {
		if ( is_user_logged_in() && ! $this->options->get( 'page_cache_user_roles', false ) ) {
			return false;
		}
		$method = Meyvora_Speed_Request::server( 'REQUEST_METHOD', '' );
		if ( 'GET' !== strtoupper( $method ) ) {
			return false;
		}
		$qs = Meyvora_Speed_Request::server( 'QUERY_STRING', '' );
		if ( strlen( $qs ) > 0 ) {
			return false;
		}
		if ( $this->has_excluded_cookie() ) {
			return false;
		}
		if ( is_404() || is_search() || is_feed() ) {
			return false;
		}
		if ( class_exists( 'WooCommerce' ) && function_exists( 'is_cart' ) && ( is_cart() || is_checkout() || is_account_page() ) ) {
			return false;
		}
		if ( $this->request_uri_matches_excludes() ) {
			return false;
		}
		return true;
	}

	/**
	 * @return bool
	 */
	private function has_excluded_cookie(): bool {
		if ( empty( $_COOKIE ) || ! is_array( $_COOKIE ) ) {
			return false;
		}
		$allow_wp_auth = (bool) $this->options->get( 'page_cache_user_roles', false );
		foreach ( array_keys( $_COOKIE ) as $name ) {
			$name = (string) $name;
			if ( ! $allow_wp_auth && 0 === strpos( $name, 'WordPress' ) ) {
				return true;
			}
			if ( 0 === strpos( $name, 'woocommerce' ) ) {
				return true;
			}
			if ( 0 === strpos( $name, 'comment_' ) ) {
				return true;
			}
			if ( ! $allow_wp_auth && 0 === strpos( $name, 'wp' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @return bool
	 */
	private function request_uri_matches_excludes(): bool {
		$raw = (string) $this->options->get( 'page_cache_exclude_urls', '' );
		$raw = trim( $raw );
		if ( '' === $raw ) {
			return false;
		}
		$uri   = Meyvora_Speed_Request::server( 'REQUEST_URI', '' );
		$lines = preg_split( '/\r\n|\r|\n/', $raw );
		if ( ! is_array( $lines ) ) {
			return false;
		}
		foreach ( $lines as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			if ( false !== strpos( $uri, $line ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Full URL used for cache file naming (scheme matches current request).
	 *
	 * @return string
	 */
	private static function get_current_full_url(): string {
		$scheme = is_ssl() ? 'https' : 'http';
		$host   = Meyvora_Speed_Request::server( 'HTTP_HOST', '' );
		$uri    = Meyvora_Speed_Request::server( 'REQUEST_URI', '/' );

		return $scheme . '://' . $host . $uri;
	}

	/**
	 * Root directory for HTML cache files (per site on multisite).
	 *
	 * @return string Absolute path without trailing slash.
	 */
	public static function get_page_cache_base_dir(): string {
		$base = trailingslashit( WP_CONTENT_DIR ) . 'cache/meyvora-speed';
		if ( function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'get_current_blog_id' ) ) {
			$base = trailingslashit( $base ) . 'site-' . (int) get_current_blog_id();
		}
		return rtrim( $base, '/\\' );
	}

	/**
	 * Merged plugin options (for static helpers).
	 *
	 * @return array<string, mixed>
	 */
	private static function get_merged_options(): array {
		$defaults = Meyvora_Speed_Options::get_defaults();
		$saved    = get_option( Meyvora_Speed_Options::OPTION_KEY, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return Meyvora_Speed_Sanitizer::sanitize_options( array_merge( $defaults, $saved ) );
	}

	/**
	 * Whether the current request User-Agent looks mobile (aligned with standalone cache layer).
	 *
	 * @return bool
	 */
	private static function current_request_is_mobile(): bool {
		$ua = Meyvora_Speed_Request::server( 'HTTP_USER_AGENT', '' );
		return 1 === preg_match( '/Mobile|Android|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i', $ua );
	}

	/**
	 * Cache key string for a URL (must match Meyvora_Speed_Page_Cache_Serve).
	 *
	 * @param string               $full_url Full URL.
	 * @param array<string, mixed> $opts     Merged options.
	 * @return string
	 */
	private static function build_cache_key_string( string $full_url, array $opts ): string {
		$cache_key = $full_url;
		if ( ! empty( $opts['page_cache_mobile_separate'] ) && self::current_request_is_mobile() ) {
			$cache_key .= '|mobile';
		}
		if ( ! empty( $opts['page_cache_user_roles'] ) && is_user_logged_in() ) {
			$user = wp_get_current_user();
			$role = 'loggedin';
			if ( $user && ! empty( $user->roles ) && is_array( $user->roles ) && isset( $user->roles[0] ) ) {
				$role = (string) $user->roles[0];
			}
			$cache_key .= '|role:' . $role;
		}
		return $cache_key;
	}

	/**
	 * @param string $full_url Full URL.
	 * @return string
	 */
	private static function path_for_url( string $full_url ): string {
		$opts      = self::get_merged_options();
		$cache_key = self::build_cache_key_string( $full_url, $opts );
		$hash      = md5( $cache_key );
		$sub       = substr( $hash, 0, 2 );
		$base      = self::get_page_cache_base_dir();

		return $base . '/' . $sub . '/' . $hash . '.html';
	}

	/**
	 * All cache key strings that may exist on disk for this URL (for purging).
	 *
	 * @param string               $full_url Full URL.
	 * @param array<string, mixed> $opts     Merged options.
	 * @return array<int, string>
	 */
	private static function all_cache_key_strings_for_purge( string $full_url, array $opts ): array {
		$mob    = ! empty( $opts['page_cache_mobile_separate'] );
		$uroles = ! empty( $opts['page_cache_user_roles'] );

		if ( ! $uroles ) {
			$keys = array( $full_url );
			if ( $mob ) {
				$keys[] = $full_url . '|mobile';
			}
			return $keys;
		}

		$roles    = array( 'loggedin' );
		$wp_roles = wp_roles();
		if ( $wp_roles && isset( $wp_roles->roles ) && is_array( $wp_roles->roles ) ) {
			foreach ( array_keys( $wp_roles->roles ) as $slug ) {
				$roles[] = (string) $slug;
			}
		}
		$roles = array_unique( $roles );

		$mobile_flags = array( false );
		if ( $mob ) {
			$mobile_flags[] = true;
		}

		$out = array();
		foreach ( $mobile_flags as $is_mobile ) {
			$guest = $full_url;
			if ( $is_mobile ) {
				$guest .= '|mobile';
			}
			$out[] = $guest;
		}
		foreach ( $roles as $role ) {
			foreach ( $mobile_flags as $is_mobile ) {
				$s = $full_url;
				if ( $is_mobile ) {
					$s .= '|mobile';
				}
				$s    .= '|role:' . $role;
				$out[] = $s;
			}
		}

		return array_values( array_unique( $out ) );
	}

	/**
	 * Flush callback: optionally write cache file and return HTML.
	 *
	 * @param string $buffer HTML.
	 * @return string
	 */
	public function output_callback( string $buffer ): string {
		if ( ! $this->should_persist || ! $this->should_cache_request() ) {
			return $buffer;
		}
		if ( '' === trim( $buffer ) ) {
			return $buffer;
		}

		$url  = self::get_current_full_url();
		$path = self::path_for_url( $url );

		$generated = gmdate( 'c' );
		$safe_url  = str_replace( '--', '- -', $url );
		$suffix    = sprintf(
			"\n<!-- Meyvora Cache | Generated: %s | URL: %s -->\n",
			$generated,
			$safe_url
		);
		$to_write  = $buffer . $suffix;

		self::put_contents_fs( $path, $to_write );

		return $buffer;
	}

	/**
	 * Write file using WP_Filesystem.
	 *
	 * @param string $path Absolute path.
	 * @param string $contents File contents.
	 * @return void
	 */
	private static function put_contents_fs( string $path, string $contents ): void {
		global $wp_filesystem;
		if ( empty( $wp_filesystem ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}
		$dir = dirname( $path );
		if ( ! $wp_filesystem->is_dir( $dir ) ) {
			$wp_filesystem->mkdir( $dir, FS_CHMOD_DIR, true );
		}
		$wp_filesystem->put_contents( $path, $contents, FS_CHMOD_FILE );
	}

	/**
	 * @return \WP_Filesystem_Base
	 */
	private static function fs() {
		global $wp_filesystem;
		if ( empty( $wp_filesystem ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}
		return $wp_filesystem;
	}

	/**
	 * Delete all files under the cache directory recursively; return number of files removed.
	 *
	 * @return int
	 */
	public static function purge_all(): int {
		$fs   = self::fs();
		$base = self::get_page_cache_base_dir();
		if ( ! $fs->is_dir( $base ) ) {
			return 0;
		}
		return self::delete_directory_recursive( $base );
	}

	/**
	 * @param string $dir Directory path.
	 * @return int Files deleted.
	 */
	private static function delete_directory_recursive( string $dir ): int {
		$fs    = self::fs();
		$count = 0;
		$list  = $fs->dirlist( $dir );
		if ( false === $list || ! is_array( $list ) ) {
			return 0;
		}
		foreach ( $list as $name => $meta ) {
			$path = trailingslashit( $dir ) . $name;
			if ( isset( $meta['type'] ) && 'd' === $meta['type'] ) {
				$count += self::delete_directory_recursive( $path );
				$fs->rmdir( $path );
			} elseif ( $fs->delete( $path, false, 'f' ) ) {
					++$count;
			}
		}
		return $count;
	}

	/**
	 * Delete the cache file for a URL (path-only URLs resolved via home_url).
	 *
	 * @param string $url Full or partial URL.
	 * @return bool Whether the file existed and was removed.
	 */
	public static function purge_url( string $url ): bool {
		$full = self::normalize_purge_url( $url );
		if ( '' === $full ) {
			return false;
		}
		$opts = self::get_merged_options();
		$keys = self::all_cache_key_strings_for_purge( $full, $opts );
		$fs   = self::fs();
		$any  = false;
		foreach ( $keys as $cache_key ) {
			$hash = md5( $cache_key );
			$sub  = substr( $hash, 0, 2 );
			$base = self::get_page_cache_base_dir();
			$path = $base . '/' . $sub . '/' . $hash . '.html';
			if ( $fs->exists( $path ) && $fs->delete( $path, false, 'f' ) ) {
				$any = true;
			}
		}
		return $any;
	}

	/**
	 * Normalize to a canonical front URL (same host/path as home_url, no duplicate HTTP/HTTPS keys).
	 *
	 * @param string $url Raw URL.
	 * @return string
	 */
	private static function normalize_purge_url( string $url ): string {
		$url = trim( $url );
		if ( '' === $url ) {
			return '';
		}
		$parsed = wp_parse_url( $url );
		if ( false === $parsed ) {
			return '';
		}
		if ( empty( $parsed['host'] ) ) {
			$path = isset( $parsed['path'] ) ? $parsed['path'] : '/';

			return home_url( $path );
		}
		$path = isset( $parsed['path'] ) ? $parsed['path'] : '/';

		return home_url( $path );
	}

	/**
	 * Human-readable total size of cached HTML files.
	 *
	 * @return string
	 */
	public static function get_cache_size(): string {
		$bytes = self::get_cache_bytes();
		return size_format( $bytes, 1 );
	}

	/**
	 * @return int
	 */
	private static function get_cache_bytes(): int {
		$fs   = self::fs();
		$base = self::get_page_cache_base_dir();
		if ( ! $fs->is_dir( $base ) ) {
			return 0;
		}
		return self::directory_total_size( $base );
	}

	/**
	 * @param string $dir Directory.
	 * @return int
	 */
	private static function directory_total_size( string $dir ): int {
		$fs    = self::fs();
		$total = 0;
		$list  = $fs->dirlist( $dir );
		if ( false === $list || ! is_array( $list ) ) {
			return 0;
		}
		foreach ( $list as $name => $meta ) {
			$path = trailingslashit( $dir ) . $name;
			if ( isset( $meta['type'] ) && 'd' === $meta['type'] ) {
				$total += self::directory_total_size( $path );
			} elseif ( ! empty( $meta['size'] ) ) {
				$total += (int) $meta['size'];
			}
		}
		return $total;
	}

	/**
	 * Number of cached .html files.
	 *
	 * @return int
	 */
	public static function get_cache_count(): int {
		$fs   = self::fs();
		$base = self::get_page_cache_base_dir();
		if ( ! $fs->is_dir( $base ) ) {
			return 0;
		}
		return self::count_html_files( $base );
	}

	/**
	 * @param string $dir Directory.
	 * @return int
	 */
	private static function count_html_files( string $dir ): int {
		$fs    = self::fs();
		$count = 0;
		$list  = $fs->dirlist( $dir );
		if ( false === $list || ! is_array( $list ) ) {
			return 0;
		}
		foreach ( $list as $name => $meta ) {
			$path = trailingslashit( $dir ) . $name;
			if ( isset( $meta['type'] ) && 'd' === $meta['type'] ) {
				$count += self::count_html_files( $path );
			} elseif ( is_string( $name ) && str_ends_with( strtolower( $name ), '.html' ) ) {
				++$count;
			}
		}
		return $count;
	}
}
