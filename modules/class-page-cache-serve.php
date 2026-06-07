<?php
/**
 * Standalone full-page cache serving (loaded before WordPress from advanced-cache.php).
 *
 * @package Meyvora_Speed
 */

/**
 * Class Meyvora_Speed_Page_Cache_Serve
 */
class Meyvora_Speed_Page_Cache_Serve {

	/**
	 * Resolved cache file path for the current request.
	 *
	 * @var string
	 */
	private string $cache_file;

	/**
	 * Constructor: compute cache path from the current request URL (must match Meyvora_Speed_Page_Cache).
	 */
	public function __construct() {
		$this->cache_file = self::build_cache_file_path();
	}

	/**
	 * Build absolute cache file path for the current HTTP request.
	 *
	 * @return string
	 */
	private static function build_cache_file_path(): string {
		if ( ! defined( 'MEYVORA_CACHE_DIR' ) ) {
			return '';
		}
		$url       = self::get_request_full_url();
		$cache_key = self::build_cache_key_for_request( $url );
		$hash      = md5( $cache_key );
		$sub       = substr( $hash, 0, 2 );
		$dir       = rtrim( MEYVORA_CACHE_DIR, '/\\' ) . '/' . $sub;

		return $dir . '/' . $hash . '.html';
	}

	/**
	 * Match Meyvora_Speed_Page_Cache::build_cache_key_string (no WordPress APIs).
	 *
	 * @param string $full_url Full URL for this request.
	 * @return string
	 */
	private static function build_cache_key_for_request( string $full_url ): string {
		$key = $full_url;
		if ( defined( 'MEYVORA_CACHE_MOBILE_SEPARATE' ) && MEYVORA_CACHE_MOBILE_SEPARATE && self::is_mobile_user_agent() ) {
			$key .= '|mobile';
		}
		if ( defined( 'MEYVORA_CACHE_USER_ROLES' ) && MEYVORA_CACHE_USER_ROLES ) {
			$role = self::get_logged_in_role_key();
			if ( '' !== $role ) {
				$key .= '|role:' . $role;
			}
		}
		return $key;
	}

	/**
	 * @return bool
	 */
	private static function is_mobile_user_agent(): bool {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Pre-WordPress bootstrap in advanced-cache drop-in.
		$ua      = isset( $_SERVER['HTTP_USER_AGENT'] ) ? strtolower( (string) $_SERVER['HTTP_USER_AGENT'] ) : '';
		$markers = array( 'mobile', 'android', 'iphone', 'ipad', 'ipod', 'blackberry', 'iemobile', 'opera mini' );
		foreach ( $markers as $m ) {
			if ( false !== strpos( $ua, $m ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Primary role slug from static roles map (LOGGED_IN cookie + meyvora-roles-map.php).
	 *
	 * @return string Empty if not logged in; otherwise role slug or 'loggedin'.
	 */
	private static function get_logged_in_role_key(): string {
		$cookie_name = '';
		if ( defined( 'MEYVORA_LOGGED_IN_COOKIE' ) && is_string( MEYVORA_LOGGED_IN_COOKIE ) ) {
			$cookie_name = MEYVORA_LOGGED_IN_COOKIE;
		} elseif ( defined( 'LOGGED_IN_COOKIE' ) && is_string( LOGGED_IN_COOKIE ) ) {
			$cookie_name = LOGGED_IN_COOKIE;
		}
		if ( '' === $cookie_name || empty( $_COOKIE[ $cookie_name ] ) ) {
			return '';
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Pre-WordPress bootstrap in advanced-cache drop-in.
		$raw      = (string) $_COOKIE[ $cookie_name ];
		$parts    = explode( '|', $raw, 2 );
		$username = isset( $parts[0] ) ? $parts[0] : '';
		if ( '' === $username ) {
			return 'loggedin';
		}
		$map = self::get_roles_map();
		if ( isset( $map[ $username ] ) && is_string( $map[ $username ] ) && '' !== $map[ $username ] ) {
			return $map[ $username ];
		}
		return 'loggedin';
	}

	/**
	 * @return array<string, string>
	 */
	private static function get_roles_map(): array {
		static $loaded = false;
		static $map    = array();
		if ( $loaded ) {
			return $map;
		}
		$loaded = true;
		if ( ! defined( 'MEYVORA_CACHE_ROLES_MAP' ) || ! is_string( MEYVORA_CACHE_ROLES_MAP ) ) {
			return $map;
		}
		$path = MEYVORA_CACHE_ROLES_MAP;
		if ( is_file( $path ) ) {
			$data = require $path;
			if ( is_array( $data ) ) {
				$map = $data;
			}
		}
		return $map;
	}

	/**
	 * Full URL for hashing, normalized to the current request scheme (no separate HTTP/HTTPS cache keys).
	 *
	 * @return string
	 */
	private static function get_request_full_url(): string {
		$scheme = self::is_https_request() ? 'https' : 'http';
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Pre-WordPress bootstrap in advanced-cache drop-in.
		$host = isset( $_SERVER['HTTP_HOST'] ) ? (string) $_SERVER['HTTP_HOST'] : '';
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Pre-WordPress bootstrap in advanced-cache drop-in.
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '/';

		return $scheme . '://' . $host . $uri;
	}

	/**
	 * Whether the current request appears to use HTTPS (aligned with typical WordPress is_ssl() behavior).
	 *
	 * @return bool
	 */
	private static function is_https_request(): bool {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Pre-WordPress bootstrap in advanced-cache drop-in.
		if ( ! empty( $_SERVER['HTTPS'] ) && 'off' !== strtolower( (string) $_SERVER['HTTPS'] ) ) {
			return true;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Pre-WordPress bootstrap in advanced-cache drop-in.
		if ( isset( $_SERVER['SERVER_PORT'] ) && '443' === (string) $_SERVER['SERVER_PORT'] ) {
			return true;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Pre-WordPress bootstrap in advanced-cache drop-in.
		if ( ! empty( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) && 'https' === strtolower( (string) $_SERVER['HTTP_X_FORWARDED_PROTO'] ) ) {
			return true;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Pre-WordPress bootstrap in advanced-cache drop-in.
		if ( ! empty( $_SERVER['HTTP_X_FORWARDED_SSL'] ) && 'on' === strtolower( (string) $_SERVER['HTTP_X_FORWARDED_SSL'] ) ) {
			return true;
		}
		return false;
	}

	/**
	 * Whether the request should never be served from static cache (cookie / method / query heuristics).
	 *
	 * @return bool
	 */
	private static function should_bypass(): bool {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Pre-WordPress bootstrap in advanced-cache drop-in.
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? (string) $_SERVER['REQUEST_METHOD'] : 'GET';
		if ( 'GET' !== strtoupper( $method ) ) {
			return true;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Pre-WordPress bootstrap in advanced-cache drop-in.
		$qs = isset( $_SERVER['QUERY_STRING'] ) ? (string) $_SERVER['QUERY_STRING'] : '';
		if ( strlen( $qs ) > 0 ) {
			return true;
		}
		if ( empty( $_COOKIE ) || ! is_array( $_COOKIE ) ) {
			return false;
		}
		foreach ( array_keys( $_COOKIE ) as $name ) {
			$name = (string) $name;
			if ( self::is_excluded_cookie_name( $name ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param string $name Cookie name.
	 * @return bool
	 */
	private static function is_excluded_cookie_name( string $name ): bool {
		$user_roles_cache = defined( 'MEYVORA_CACHE_USER_ROLES' ) && MEYVORA_CACHE_USER_ROLES;
		$prefixes         = array( 'woocommerce', 'comment_' );
		if ( ! $user_roles_cache ) {
			$prefixes[] = 'WordPress';
			$prefixes[] = 'wp';
		}
		foreach ( $prefixes as $p ) {
			if ( '' !== $p && 0 === strpos( $name, $p ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Serve cached HTML or set MISS header and continue.
	 *
	 * @return void
	 */
	public function serve(): void {
		if ( defined( 'MEYVORA_IS_MULTISITE' ) && MEYVORA_IS_MULTISITE ) {
			if ( ! headers_sent() ) {
				header( 'X-Cache: MISS' );
			}
			return;
		}

		if ( self::should_bypass() ) {
			if ( ! headers_sent() ) {
				header( 'X-Cache: MISS' );
			}
			return;
		}

		if ( '' === $this->cache_file || ! defined( 'MEYVORA_CACHE_TTL' ) ) {
			if ( ! headers_sent() ) {
				header( 'X-Cache: MISS' );
			}
			return;
		}

		if ( ! is_file( $this->cache_file ) ) {
			if ( ! headers_sent() ) {
				header( 'X-Cache: MISS' );
			}
			return;
		}

		$ttl = (int) MEYVORA_CACHE_TTL;
		if ( $ttl < 1 ) {
			$ttl = 3600;
		}

		$mtime = @filemtime( $this->cache_file );
		if ( false === $mtime || ( time() - $mtime ) > $ttl ) {
			if ( ! headers_sent() ) {
				header( 'X-Cache: MISS' );
			}
			return;
		}

		$body = @file_get_contents( $this->cache_file );
		if ( false === $body || '' === $body ) {
			if ( ! headers_sent() ) {
				header( 'X-Cache: MISS' );
			}
			return;
		}

		if ( ! headers_sent() ) {
			header( 'X-Cache: HIT' );
			header( 'Content-Type: text/html; charset=UTF-8' );
		}
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Serving validated static HTML cache file.
		echo $body;
		exit;
	}
}
