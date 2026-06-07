<?php
/**
 * Rewrite static asset URLs to a CDN origin.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Meyvora_Speed_CDN_Rewrite
 */
class Meyvora_Speed_CDN_Rewrite implements Meyvora_Speed_Module_Interface {

	/**
	 * @var Meyvora_Speed_Options
	 */
	private Meyvora_Speed_Options $options;

	/**
	 * Normalized CDN base URL without trailing slash (e.g. https://cdn.example.com).
	 *
	 * @var string
	 */
	private string $cdn_origin = '';

	/**
	 * Lowercase CDN hostname for comparisons.
	 *
	 * @var string
	 */
	private string $cdn_host = '';

	/**
	 * Lowercase site hostnames (home + site).
	 *
	 * @var array<int, string>
	 */
	private array $site_hosts = array();

	/**
	 * URL prefixes belonging to this site (normalized, no trailing slash), longest first.
	 *
	 * @var array<int, string>
	 */
	private array $site_url_prefixes = array();

	/**
	 * Allowed file extensions (lowercase, no dot).
	 *
	 * @var array<int, string>
	 */
	private array $extensions = array();

	/**
	 * Exclude path substrings (trimmed lines).
	 *
	 * @var array<int, string>
	 */
	private array $exclude_paths = array();

	/**
	 * @param Meyvora_Speed_Options $options Options.
	 */
	public function __construct( Meyvora_Speed_Options $options ) {
		$this->options = $options;
	}

	/**
	 * Register hooks when CDN URL is valid.
	 *
	 * @return void
	 */
	public function init(): void {
		if ( is_admin() ) {
			return;
		}

		$cdn = $this->get_normalized_cdn_url();
		if ( '' === $cdn ) {
			return;
		}

		$this->cdn_origin = $cdn;
		$cdn_parsed       = wp_parse_url( $this->cdn_origin );
		if ( false === $cdn_parsed || empty( $cdn_parsed['host'] ) ) {
			return;
		}
		$this->cdn_host = strtolower( (string) $cdn_parsed['host'] );

		$this->extensions    = $this->parse_extensions( (string) $this->options->get( 'cdn_included_extensions', '' ) );
		$this->exclude_paths = $this->parse_exclude_lines( (string) $this->options->get( 'cdn_exclude_paths', '' ) );
		$this->build_site_prefixes();

		add_action( 'template_redirect', array( $this, 'start_output_buffer' ), 99 );
		add_filter( 'wp_calculate_image_srcset', array( $this, 'rewrite_srcset' ), 10, 5 );
		add_filter( 'style_loader_src', array( $this, 'rewrite_asset_url' ), 99, 2 );
		add_filter( 'script_loader_src', array( $this, 'rewrite_asset_url' ), 99, 2 );
	}

	/**
	 * @return void
	 */
	public function start_output_buffer(): void {
		if ( is_admin() ) {
			return;
		}
		ob_start( array( $this, 'rewrite_html' ) );
	}

	/**
	 * Normalize and validate cdn_url option.
	 *
	 * @return string Empty if invalid.
	 */
	private function get_normalized_cdn_url(): string {
		$raw = trim( (string) $this->options->get( 'cdn_url', '' ) );
		if ( '' === $raw ) {
			return '';
		}
		if ( ! str_contains( $raw, '://' ) ) {
			$raw = 'https://' . ltrim( $raw, '/' );
		}
		$raw = esc_url_raw( $raw );
		if ( '' === $raw ) {
			return '';
		}
		$raw = rtrim( $raw, '/' );
		$p   = wp_parse_url( $raw );
		if ( false === $p || empty( $p['host'] ) ) {
			return '';
		}
		return $raw;
	}

	/**
	 * @param string $raw Comma-separated extensions.
	 * @return array<int, string>
	 */
	private function parse_extensions( string $raw ): array {
		if ( '' === trim( $raw ) ) {
			return array();
		}
		$parts = preg_split( '/\s*,\s*/', strtolower( $raw ) );
		if ( ! is_array( $parts ) ) {
			return array();
		}
		$out = array();
		foreach ( $parts as $p ) {
			$p = trim( (string) $p, " \t\n\r\0\x0B." );
			if ( '' !== $p ) {
				$out[] = $p;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * @param string $raw Textarea.
	 * @return array<int, string>
	 */
	private function parse_exclude_lines( string $raw ): array {
		if ( '' === trim( $raw ) ) {
			return array();
		}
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
	 * Build list of site URL prefixes to strip when rewriting.
	 *
	 * @return void
	 */
	private function build_site_prefixes(): void {
		$bases    = array( site_url(), home_url() );
		$prefixes = array();
		foreach ( $bases as $base ) {
			if ( ! is_string( $base ) || '' === $base ) {
				continue;
			}
			$norm = rtrim( $this->normalize_url_for_prefix_match( $base ), '/' );
			if ( '' !== $norm ) {
				$prefixes[] = $norm;
			}
		}
		$prefixes = array_values( array_unique( $prefixes ) );
		usort(
			$prefixes,
			static function ( string $a, string $b ): int {
				return strlen( $b ) <=> strlen( $a );
			}
		);
		$this->site_url_prefixes = $prefixes;

		$hosts = array();
		foreach ( $prefixes as $prefix ) {
			$h = wp_parse_url( $prefix, PHP_URL_HOST );
			if ( is_string( $h ) && '' !== $h ) {
				$hosts[] = strtolower( $h );
			}
		}
		$this->site_hosts = array_values( array_unique( $hosts ) );
	}

	/**
	 * Rewrite full HTML buffer.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public function rewrite_html( string $html ): string {
		if ( '' === trim( $html ) ) {
			return $html;
		}

		$pattern = '~
			(?P<href_attr>(?:src|href|action)\s*=\s*)(?P<hq>["\'])(?P<hval>[^"\']*)(?P=hq)
			|
			(?P<srcset_full>srcset\s*=\s*)(?P<sq>["\'])(?P<sval>[^"\']*)(?P=sq)
			|
			(?P<urlfn>url\s*\(\s*)(?P<uq>[\'"]?)(?P<uval>[^\'"\)]*)(?P=uq)\s*\))
		~ixu';

		return (string) preg_replace_callback(
			$pattern,
			function ( array $m ): string {
				if ( ! empty( $m['srcset_full'] ) ) {
					$new_srcset = $this->rewrite_srcset_attribute_value( $m['sval'] );
					return $m['srcset_full'] . $m['sq'] . $new_srcset . $m['sq'];
				}
				if ( ! empty( $m['urlfn'] ) ) {
					$inner = trim( $m['uval'] );
					$rew   = $this->rewrite_single_url( $inner );
					return $m['urlfn'] . $m['uq'] . $rew . $m['uq'] . ')';
				}
				if ( ! empty( $m['href_attr'] ) ) {
					$rew = $this->rewrite_single_url( $m['hval'] );
					return $m['href_attr'] . $m['hq'] . $rew . $m['hq'];
				}
				return $m[0];
			},
			$html
		);
	}

	/**
	 * Comma-separated srcset attribute value.
	 *
	 * @param string $srcset_value Attribute contents.
	 * @return string
	 */
	private function rewrite_srcset_attribute_value( string $srcset_value ): string {
		$parts = explode( ',', $srcset_value );
		$out   = array();
		foreach ( $parts as $part ) {
			$part = trim( $part );
			if ( '' === $part ) {
				$out[] = $part;
				continue;
			}
			if ( preg_match( '/^(\S+)(\s+.+)?$/', $part, $pm ) ) {
				$url   = $pm[1];
				$rest  = $pm[2] ?? '';
				$new_u = $this->rewrite_single_url( $url );
				$out[] = $new_u . $rest;
			} else {
				$out[] = $part;
			}
		}
		return implode( ', ', $out );
	}

	/**
	 * Filter: wp_calculate_image_srcset.
	 *
	 * @param array|false $sources       One or more 'url' => ... arrays.
	 * @param mixed       $size_array    Size.
	 * @param string      $image_src     Image src.
	 * @param array       $image_meta    Meta.
	 * @param int         $attachment_id Attachment ID.
	 * @return array|false
	 */
	public function rewrite_srcset( $sources, $size_array, $image_src, $image_meta, $attachment_id ) {
		if ( ! is_array( $sources ) || empty( $sources ) ) {
			return $sources;
		}
		foreach ( $sources as $w => $data ) {
			if ( ! is_array( $data ) || empty( $data['url'] ) ) {
				continue;
			}
			$data['url']   = $this->rewrite_single_url( (string) $data['url'] );
			$sources[ $w ] = $data;
		}
		return $sources;
	}

	/**
	 * Filter: style_loader_src / script_loader_src.
	 *
	 * @param string|false $src    Source URL.
	 * @param string       $handle Handle.
	 * @return string|false
	 */
	public function rewrite_asset_url( $src, $handle ) {
		unset( $handle );
		if ( ! is_string( $src ) || '' === $src ) {
			return $src;
		}
		return $this->rewrite_single_url( $src );
	}

	/**
	 * Core rewrite: one URL in, idempotent.
	 *
	 * @param string $url URL (absolute, protocol-relative, or root-relative).
	 * @return string
	 */
	public function rewrite_single_url( string $url ): string {
		$url = trim( $url );
		if ( '' === $url ) {
			return $url;
		}

		$work = $url;
		if ( str_starts_with( $work, '//' ) ) {
			$work = 'https:' . $work;
		}

		$parsed = wp_parse_url( $work );
		if ( false === $parsed ) {
			return $url;
		}

		// Root-relative only: leave path-relative (no leading slash) unchanged.
		if ( ( ! isset( $parsed['host'] ) || '' === $parsed['host'] ) && isset( $parsed['path'] ) && str_starts_with( $parsed['path'], '/' ) ) {
			$abs = home_url( $parsed['path'] );
			if ( ! empty( $parsed['query'] ) ) {
				$abs .= '?' . $parsed['query'];
			}
			if ( ! empty( $parsed['fragment'] ) ) {
				$abs .= '#' . $parsed['fragment'];
			}

			return $this->rewrite_absolute_url( $abs );
		}

		if ( ! isset( $parsed['host'] ) || '' === $parsed['host'] ) {
			return $url;
		}

		$host_l = strtolower( (string) $parsed['host'] );
		if ( $host_l === $this->cdn_host ) {
			return $url;
		}

		return $this->rewrite_absolute_url( $work );
	}

	/**
	 * @param string $url Absolute URL with scheme.
	 * @return string
	 */
	private function rewrite_absolute_url( string $url ): string {
		$url = trim( $url );
		if ( '' === $url ) {
			return $url;
		}

		if ( str_starts_with( $url, '//' ) ) {
			$url = 'https:' . $url;
		}

		$parsed = wp_parse_url( $url );
		if ( false === $parsed || empty( $parsed['host'] ) ) {
			return $url;
		}

		$host_l = strtolower( (string) $parsed['host'] );
		if ( $host_l === $this->cdn_host ) {
			return $url;
		}

		$path = $parsed['path'] ?? '';

		if ( str_contains( $path, '/wp-admin/' ) || str_contains( $path, '/wp-login.php' ) ) {
			return $url;
		}

		$query = $parsed['query'] ?? '';
		if ( '' !== $query ) {
			if ( str_contains( $query, '_wpnonce' ) || preg_match( '/(^|&)nonce=/i', $query ) ) {
				return $url;
			}
		}

		foreach ( $this->exclude_paths as $ex ) {
			if ( '' !== $ex && str_contains( $url, $ex ) ) {
				return $url;
			}
		}

		$ext = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
		if ( '' === $ext || ! in_array( $ext, $this->extensions, true ) ) {
			return $url;
		}

		if ( ! $this->is_site_host( $host_l ) ) {
			return $url;
		}

		$path_only      = 'https://' . $host_l . $path;
		$matched_prefix = '';
		foreach ( $this->site_url_prefixes as $prefix ) {
			if ( str_starts_with( $path_only, $prefix ) ) {
				$matched_prefix = $prefix;
				break;
			}
		}

		if ( '' === $matched_prefix ) {
			return $url;
		}

		$suffix = substr( $path_only, strlen( $matched_prefix ) );

		$new = $this->cdn_origin . $suffix;
		if ( '' !== $query ) {
			$new .= '?' . $query;
		}
		if ( ! empty( $parsed['fragment'] ) ) {
			$new .= '#' . (string) $parsed['fragment'];
		}

		return $new;
	}

	/**
	 * Normalize URL to https for stable prefix matching.
	 *
	 * @param string $url Absolute URL.
	 * @return string
	 */
	private function normalize_url_for_prefix_match( string $url ): string {
		$p = wp_parse_url( $url );
		if ( false === $p || empty( $p['host'] ) ) {
			return $url;
		}
		$host = strtolower( (string) $p['host'] );
		$path = $p['path'] ?? '';
		$out  = 'https://' . $host . $path;
		if ( ! empty( $p['query'] ) ) {
			$out .= '?' . $p['query'];
		}
		if ( ! empty( $p['fragment'] ) ) {
			$out .= '#' . $p['fragment'];
		}
		return $out;
	}

	/**
	 * @param string $host Lowercase host.
	 * @return bool
	 */
	private function is_site_host( string $host ): bool {
		return in_array( $host, $this->site_hosts, true );
	}
}
