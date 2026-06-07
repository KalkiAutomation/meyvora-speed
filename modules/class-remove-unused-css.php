<?php
/**
 * Remove unused CSS (RUCSS): strip selectors not present in the current page HTML.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Meyvora_Speed_Remove_Unused_CSS
 */
class Meyvora_Speed_Remove_Unused_CSS implements Meyvora_Speed_Module_Interface {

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
		add_action( 'template_redirect', array( $this, 'maybe_buffer' ), 200 );
	}

	/**
	 * @return void
	 */
	public function maybe_buffer(): void {
		if ( is_customize_preview() ) {
			return;
		}
		$allow_logged_in = (bool) $this->options->get( 'rucss_logged_in', false );
		if ( ! $allow_logged_in && is_user_logged_in() ) {
			return;
		}
		if ( $this->request_uri_matches_excludes() ) {
			return;
		}
		ob_start( array( $this, 'process' ) );
	}

	/**
	 * @return bool
	 */
	private function request_uri_matches_excludes(): bool {
		$raw = (string) $this->options->get( 'rucss_exclude_urls', '' );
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
			if ( '' !== $line && str_contains( $uri, $line ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param string $html Full HTML.
	 * @return string
	 */
	public function process( string $html ): string {
		if ( '' === trim( $html ) ) {
			return $html;
		}

		$html_hash = md5( wp_strip_all_tags( $html ) );
		$dir       = Meyvora_Speed_Cache_Storage::ensure_subdir( 'rucss' );
		if ( '' === $dir ) {
			return $html;
		}

		return (string) preg_replace_callback(
			'/<link\s[^>]*>/i',
			function ( array $m ) use ( $html, $html_hash, $dir ): string {
				$tag = $m[0];
				if ( ! preg_match( '/rel\s*=\s*["\']stylesheet["\']/i', $tag ) ) {
					return $tag;
				}
				if ( ! preg_match( '/href\s*=\s*["\']([^"\']+)["\']/i', $tag, $hm ) ) {
					return $tag;
				}
				$href = trim( $hm[1] );
				if ( '' === $href || str_starts_with( $href, 'data:' ) ) {
					return $tag;
				}
				if ( ! preg_match( '#^https?://#i', $href ) ) {
					$href = home_url( $href );
				}

				$path = $this->url_to_path( $href );
				if ( '' === $path || ! is_readable( $path ) ) {
					return $tag;
				}

				$css = @file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
				if ( false === $css || '' === $css ) {
					return $tag;
				}

				$cache_key = md5( $href . $html_hash );
				$filename  = $cache_key . '.css';
				$dest      = trailingslashit( $dir ) . $filename;

				$src_mtime = @filemtime( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				$need      = true;
				if ( is_file( $dest ) ) {
					$cache_mtime = @filemtime( $dest );
					if ( false !== $cache_mtime && false !== $src_mtime && $cache_mtime >= $src_mtime ) {
						$need = false;
					}
				}

				if ( $need ) {
					$trimmed = $this->remove_unused( $css, $html );
					if ( ! Meyvora_Speed_Cache_Storage::put_contents( $dest, $trimmed ) ) {
						return $tag;
					}
				}

				$base      = Meyvora_Speed_Cache_Storage::get_url( 'rucss' );
				$cache_url = '' !== $base ? trailingslashit( $base ) . $filename : '';
				if ( preg_match( '/href\s*=\s*["\'][^"\']+["\']/i', $tag ) ) {
					return (string) preg_replace( '/href\s*=\s*["\'][^"\']+["\']/i', 'href="' . esc_url( $cache_url ) . '"', $tag, 1 );
				}

				return $tag;
			},
			$html
		);
	}

	/**
	 * Map URL to filesystem path under ABSPATH.
	 *
	 * @param string $url Full URL.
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
	 * Core: drop unused rules conservatively.
	 *
	 * @param string $css  Raw CSS.
	 * @param string $html Page HTML.
	 * @return string
	 */
	public function remove_unused( string $css, string $html ): string {
		$classes  = $this->collect_html_classes( $html );
		$ids      = $this->collect_html_ids( $html );
		$tags     = $this->collect_html_tags( $html );
		$safelist = $this->parse_safelist();

		$chunks = $this->split_top_level_css( $css );
		$kept   = array();

		foreach ( $chunks as $chunk ) {
			$chunk = trim( $chunk );
			if ( '' === $chunk ) {
				continue;
			}
			if ( $this->should_keep_at_rule_block( $chunk ) ) {
				$kept[] = $chunk;
				continue;
			}
			if ( ! str_contains( $chunk, '{' ) ) {
				$kept[] = $chunk;
				continue;
			}
			$brace = $this->first_brace_outside_strings( $chunk );
			if ( false === $brace ) {
				$kept[] = $chunk;
				continue;
			}
			$selector = trim( substr( $chunk, 0, $brace ) );
			if ( $this->selector_should_keep( $selector, $classes, $ids, $tags, $safelist ) ) {
				$kept[] = $chunk;
			}
		}

		$out = implode( "\n\n", $kept );
		$out = preg_replace( "/\n{3,}/", "\n\n", $out );

		return is_string( $out ) ? trim( $out ) : '';
	}

	/**
	 * @return array<int, string>
	 */
	private function parse_safelist(): array {
		$raw = (string) $this->options->get( 'rucss_safelist', '' );
		$raw = trim( $raw );
		if ( '' === $raw ) {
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
	 * @param string $html HTML.
	 * @return array<string, true>
	 */
	private function collect_html_classes( string $html ): array {
		$set = array();
		if ( preg_match_all( '/class\s*=\s*["\']([^"\']+)["\']/i', $html, $m ) ) {
			foreach ( $m[1] as $blob ) {
				foreach ( preg_split( '/\s+/', $blob, -1, PREG_SPLIT_NO_EMPTY ) as $c ) {
					$set[ $c ] = true;
				}
			}
		}
		return $set;
	}

	/**
	 * @param string $html HTML.
	 * @return array<string, true>
	 */
	private function collect_html_ids( string $html ): array {
		$set = array();
		if ( preg_match_all( '/id\s*=\s*["\']([^"\']+)["\']/i', $html, $m ) ) {
			foreach ( $m[1] as $id ) {
				$id = trim( $id );
				if ( '' !== $id ) {
					$set[ $id ] = true;
				}
			}
		}
		return $set;
	}

	/**
	 * @param string $html HTML.
	 * @return array<string, true>
	 */
	private function collect_html_tags( string $html ): array {
		$set = array();
		if ( preg_match_all( '/<\s*([a-z][a-z0-9-]*)\b/i', $html, $m ) ) {
			foreach ( $m[1] as $t ) {
				$set[ strtolower( $t ) ] = true;
			}
		}
		return $set;
	}

	/**
	 * @param string $block CSS starting with @.
	 * @return bool
	 */
	private function should_keep_at_rule_block( string $block ): bool {
		$b = ltrim( $block );
		if ( ! str_starts_with( $b, '@' ) ) {
			return false;
		}
		if ( preg_match( '/^@(font-face|charset|import|namespace|page)\b/i', $b ) ) {
			return true;
		}
		if ( preg_match( '/^@(media|supports|keyframes|-[a-z]+-keyframes)\b/i', $b ) ) {
			return true;
		}
		return true;
	}

	/**
	 * Split CSS into top-level statements (conservative fallback appends remainder).
	 *
	 * @param string $css CSS.
	 * @return array<int, string>
	 */
	private function split_top_level_css( string $css ): array {
		$n   = strlen( $css );
		$i   = 0;
		$out = array();
		while ( $i < $n ) {
			$i = $this->skip_ws_comments( $css, $i, $n );
			if ( $i >= $n ) {
				break;
			}
			if ( '@' === $css[ $i ] ) {
				$end = $this->consume_at_rule( $css, $i, $n );
				if ( null === $end ) {
					$out[] = substr( $css, $i );
					break;
				}
				$out[] = substr( $css, $i, $end - $i );
				$i     = $end;
				continue;
			}
			$end = $this->consume_qualified_rule( $css, $i, $n );
			if ( null === $end ) {
				$out[] = substr( $css, $i );
				break;
			}
			$out[] = substr( $css, $i, $end - $i );
			$i     = $end;
		}
		return $out;
	}

	/**
	 * @param string $css CSS.
	 * @param int    $i   Offset.
	 * @param int    $n   Length.
	 * @return int|null End offset or null.
	 */
	private function consume_at_rule( string $css, int $i, int $n ): ?int {
		if ( preg_match( '/@charset\b/i', $css, $m, 0, $i ) ) {
			return $this->consume_import_or_charset_statement( $css, $i, $n );
		}
		if ( preg_match( '/@import\b/i', $css, $m, 0, $i ) ) {
			return $this->consume_import_or_charset_statement( $css, $i, $n );
		}
		if ( preg_match( '/@font-face\b/i', $css, $m, 0, $i ) ) {
			return $this->consume_braced_block( $css, $i, $n );
		}
		if ( preg_match( '/@(media|supports|keyframes|-[a-z]+-keyframes)\b/i', $css, $m, 0, $i ) ) {
			return $this->consume_braced_block( $css, $i, $n );
		}
		return $this->consume_braced_block( $css, $i, $n );
	}

	/**
	 * @param string $css CSS.
	 * @param int    $i   Start.
	 * @param int    $n   Length.
	 * @return int|null
	 */
	private function consume_import_or_charset_statement( string $css, int $i, int $n ): ?int {
		$j = $i;
		while ( $j < $n ) {
			$c = $css[ $j ];
			if ( ';' === $c && 0 === $this->paren_depth_at( $css, $i, $j ) ) {
				return $j + 1;
			}
			if ( '{' === $c ) {
				return $this->consume_braced_block( $css, $i, $n );
			}
			++$j;
		}
		return $n;
	}

	/**
	 * @param string $css CSS.
	 * @param int    $start Start.
	 * @param int    $pos   Position.
	 * @return int
	 */
	private function paren_depth_at( string $css, int $start, int $pos ): int {
		$d = 0;
		for ( $k = $start; $k < $pos; $k++ ) {
			if ( '(' === $css[ $k ] ) {
				++$d;
			} elseif ( ')' === $css[ $k ] ) {
				--$d;
			}
		}
		return $d;
	}

	/**
	 * @param string $css CSS.
	 * @param int    $i   Offset.
	 * @param int    $n   Length.
	 * @return int|null
	 */
	private function consume_qualified_rule( string $css, int $i, int $n ): ?int {
		$open = $this->first_brace_outside_strings( substr( $css, $i ) );
		if ( false === $open ) {
			return null;
		}
		$open += $i;
		$close = $this->find_closing_brace( $css, $open, $n );
		if ( false === $close ) {
			return null;
		}
		return $close + 1;
	}

	/**
	 * @param string $css CSS.
	 * @param int    $i   Offset.
	 * @param int    $n   Length.
	 * @return int|null
	 */
	private function consume_braced_block( string $css, int $i, int $n ): ?int {
		$open = strpos( $css, '{', $i );
		if ( false === $open ) {
			return null;
		}
		$close = $this->find_closing_brace( $css, $open, $n );
		if ( false === $close ) {
			return null;
		}
		return $close + 1;
	}

	/**
	 * @param string $css   CSS.
	 * @param int    $open  Index of `{`.
	 * @param int    $n     Length.
	 * @return int|false
	 */
	private function find_closing_brace( string $css, int $open, int $n ) {
		$depth = 0;
		$j     = $open;
		while ( $j < $n ) {
			$skip = $this->skip_string_or_comment( $css, $j, $n );
			if ( $skip > $j ) {
				$j = $skip;
				continue;
			}
			$c = $css[ $j ];
			if ( '{' === $c ) {
				++$depth;
			} elseif ( '}' === $c ) {
				--$depth;
				if ( 0 === $depth ) {
					return $j;
				}
			}
			++$j;
		}
		return false;
	}

	/**
	 * @param string $css CSS.
	 * @param int    $i   Offset.
	 * @param int    $n   Length.
	 * @return int
	 */
	private function skip_ws_comments( string $css, int $i, int $n ): int {
		while ( $i < $n ) {
			if ( ctype_space( $css[ $i ] ) ) {
				++$i;
				continue;
			}
			if ( $i + 1 < $n && '/' === $css[ $i ] && '*' === $css[ $i + 1 ] ) {
				$end = strpos( $css, '*/', $i + 2 );
				if ( false === $end ) {
					return $n;
				}
				$i = $end + 2;
				continue;
			}
			break;
		}
		return $i;
	}

	/**
	 * @param string $css CSS.
	 * @param int    $i   Offset.
	 * @param int    $n   Length.
	 * @return int New offset after skipped string/comment.
	 */
	private function skip_string_or_comment( string $css, int $i, int $n ): int {
		if ( $i >= $n ) {
			return $i;
		}
		$c = $css[ $i ];
		if ( "'" === $c || '"' === $c ) {
			$q = $c;
			++$i;
			while ( $i < $n ) {
				if ( '\\' === $css[ $i ] && $i + 1 < $n ) {
					$i += 2;
					continue;
				}
				if ( $css[ $i ] === $q ) {
					return $i + 1;
				}
				++$i;
			}
			return $n;
		}
		if ( $i + 1 < $n && '/' === $css[ $i ] && '*' === $css[ $i + 1 ] ) {
			$end = strpos( $css, '*/', $i + 2 );
			return false !== $end ? $end + 2 : $n;
		}
		return $i;
	}

	/**
	 * @param string $snippet CSS snippet from position 0.
	 * @return int|false
	 */
	private function first_brace_outside_strings( string $snippet ) {
		$n = strlen( $snippet );
		$i = 0;
		while ( $i < $n ) {
			$skip = $this->skip_string_or_comment( $snippet, $i, $n );
			if ( $skip > $i ) {
				$i = $skip;
				continue;
			}
			if ( '{' === $snippet[ $i ] ) {
				return $i;
			}
			++$i;
		}
		return false;
	}

	/**
	 * @param string              $selector Full selector list.
	 * @param array<string, true> $classes Classes on page.
	 * @param array<string, true> $ids IDs.
	 * @param array<string, true> $tags Tags.
	 * @param array<int, string>  $safelist Lines.
	 * @return bool
	 */
	private function selector_should_keep( string $selector, array $classes, array $ids, array $tags, array $safelist ): bool {
		$selector = trim( $selector );
		if ( '' === $selector ) {
			return true;
		}
		foreach ( $safelist as $line ) {
			if ( '' !== $line && str_contains( $selector, $line ) ) {
				return true;
			}
		}
		$parts = array_map( 'trim', explode( ',', $selector ) );
		foreach ( $parts as $part ) {
			if ( '' === $part ) {
				continue;
			}
			if ( $this->selector_part_kept( $part, $classes, $ids, $tags ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param string              $part Selector fragment.
	 * @param array<string, true> $classes Classes.
	 * @param array<string, true> $ids IDs.
	 * @param array<string, true> $tags Tags.
	 * @return bool
	 */
	private function selector_part_kept( string $part, array $classes, array $ids, array $tags ): bool {
		if ( preg_match( '/\[[^\]]+\]/', $part ) ) {
			return true;
		}
		if ( preg_match( '/:(not|is|where|has)\s*\(/i', $part ) ) {
			return true;
		}
		if ( preg_match( '/::[a-z-]+/i', $part ) ) {
			return true;
		}
		if ( preg_match( '/:(root|lang|dir|scope)\b/i', $part ) ) {
			return true;
		}
		if ( preg_match( '/\*\s*$/', $part ) || preg_match( '/^\s*\*\s*$/', $part ) || preg_match( '/\s\*\s/', $part ) ) {
			return true;
		}
		if ( preg_match( '/\bhtml\b/i', $part ) || preg_match( '/\bbody\b/i', $part ) ) {
			return true;
		}
		if ( preg_match( '/:root\b/i', $part ) ) {
			return true;
		}

		$has_ids = preg_match_all( '/#([a-zA-Z0-9_-]+)/', $part, $im ) && ! empty( $im[1] );
		if ( $has_ids ) {
			foreach ( $im[1] as $id ) {
				if ( ! isset( $ids[ $id ] ) ) {
					return false;
				}
			}
		}
		$has_classes = preg_match_all( '/\.([a-zA-Z0-9_-]+)/', $part, $cm ) && ! empty( $cm[1] );
		if ( $has_classes ) {
			foreach ( $cm[1] as $cn ) {
				if ( ! isset( $classes[ $cn ] ) ) {
					return false;
				}
			}
		}
		if ( $has_ids || $has_classes ) {
			return true;
		}

		$stripped = preg_replace( '/:([a-z-]+)(\([^)]*\))?/i', '', $part );
		$stripped = preg_replace( '/::[a-z-]+/i', '', (string) $stripped );
		$stripped = preg_replace( '/\.[a-zA-Z0-9_-]+/', '', $stripped );
		$stripped = preg_replace( '/#[a-zA-Z0-9_-]+/', '', $stripped );
		$stripped = preg_replace( '/\[[^\]]+\]/', '', $stripped );
		$stripped = trim( preg_replace( '/\s*[>+~,]\s*/', ' ', $stripped ) );

		if ( preg_match_all( '/\b([a-z][a-z0-9-]*)\b/', $stripped, $tm ) ) {
			foreach ( $tm[1] as $tn ) {
				$tl = strtolower( $tn );
				if ( in_array( $tl, array( 'and', 'or', 'not', 'only' ), true ) ) {
					continue;
				}
				if ( ! isset( $tags[ $tl ] ) ) {
					return false;
				}
			}
			return true;
		}

		return true;
	}
}
