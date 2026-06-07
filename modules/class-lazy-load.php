<?php
/**
 * Lazy load images, iframes, and videos via full-page output buffer.
 * Supports exclusion by class, URL, and attribute.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Meyvora_Speed_Lazy_Load implements Meyvora_Speed_Module_Interface {

	public function __construct( private Meyvora_Speed_Options $options ) {}

	public function init(): void {
		if ( is_admin() ) {
			return;
		}
		add_action( 'template_redirect', array( $this, 'start_buffer' ), 5 );
	}

	public function start_buffer(): void {
		ob_start( array( $this, 'process' ) );
	}

	public function process( string $html ): string {
		if ( trim( $html ) === '' ) {
			return $html;
		}

		$exclude_classes = $this->get_list( 'lazy_load_exclude_classes' );
		$exclude_urls    = $this->get_list( 'lazy_load_exclude_urls' );
		$exclude_attr    = trim( (string) $this->options->get( 'lazy_load_exclude_attrs', 'data-no-lazy' ) );
		$do_iframes      = $this->options->is_enabled( 'lazy_load_iframes' );
		$do_videos       = $this->options->is_enabled( 'lazy_load_videos' );

		$first_img = true;
		$html      = preg_replace_callback(
			'/<img(\s[^>]*)?>/is',
			function ( array $m ) use ( &$first_img, $exclude_classes, $exclude_urls, $exclude_attr ): string {
				$attrs = $m[1] ?? '';

				if ( $first_img ) {
					$first_img = false;
					return $m[0];
				}

				if ( preg_match( '/\bloading\s*=/i', $attrs ) ) {
					return $m[0];
				}

				if ( $exclude_attr && preg_match( '/\b' . preg_quote( $exclude_attr, '/' ) . '\b/i', $attrs ) ) {
					return $m[0];
				}

				if ( $exclude_classes && $this->has_excluded_class( $attrs, $exclude_classes ) ) {
					return $m[0];
				}

				if ( $exclude_urls && $this->has_excluded_url( $attrs, $exclude_urls, 'src' ) ) {
					return $m[0];
				}

				// Blur-up placeholder.
				if ( $this->options->is_enabled( 'lazy_load_placeholder' ) ) {
					$src_match = array();
					if ( preg_match( '/\bsrc=["\']([^"\']+)["\']/', $attrs, $src_match ) ) {
						$img_path    = $this->url_to_path( $src_match[1] );
						$placeholder = ( '' !== $img_path ) ? $this->generate_placeholder( $img_path ) : '';
						if ( '' !== $placeholder ) {
							// Keep the real src so native lazy load fetches the actual image.
							// Use a wrapper <picture> with the placeholder as a background so
							// there is no src-swap complexity. Simpler: use a data-placeholder
							// attribute and an inline style background, remove class on load.
							return '<img' . $attrs . ' loading="lazy"'
								. ' data-placeholder="' . esc_attr( $placeholder ) . '"'
								. ' style="background-image:url(\'' . esc_attr( $placeholder ) . '\');background-size:cover;filter:blur(6px);transition:filter 0.4s ease"'
								. ' onload="this.style.filter=\'\';this.style.backgroundImage=\'\'"'
								. '>'
								. '<noscript><img' . $attrs . '></noscript>';
						}
					}
				}
				return '<img' . $attrs . ' loading="lazy">';
			},
			$html
		);

		if ( $do_iframes ) {
			$html = preg_replace_callback(
				'/<iframe(\s[^>]*)?>/is',
				function ( array $m ) use ( $exclude_classes, $exclude_urls, $exclude_attr ): string {
					$attrs = $m[1] ?? '';

					if ( preg_match( '/\bloading\s*=/i', $attrs ) ) {
						return $m[0];
					}
					if ( $exclude_attr && preg_match( '/\b' . preg_quote( $exclude_attr, '/' ) . '\b/i', $attrs ) ) {
						return $m[0];
					}
					if ( $exclude_classes && $this->has_excluded_class( $attrs, $exclude_classes ) ) {
						return $m[0];
					}
					if ( $exclude_urls && $this->has_excluded_url( $attrs, $exclude_urls, 'src' ) ) {
						return $m[0];
					}
					return '<iframe' . $attrs . ' loading="lazy">';
				},
				$html
			);
		}

		if ( $do_videos ) {
			$html = preg_replace_callback(
				'/<video(\s[^>]*)?>/is',
				function ( array $m ) use ( $exclude_attr ): string {
					$attrs = $m[1] ?? '';
					if ( preg_match( '/\bpreload\s*=/i', $attrs ) ) {
						return $m[0];
					}
					if ( $exclude_attr && preg_match( '/\b' . preg_quote( $exclude_attr, '/' ) . '\b/i', $attrs ) ) {
						return $m[0];
					}
					return '<video' . $attrs . ' preload="none">';
				},
				$html
			);
		}

		return $html;
	}

	/** @return array<int, string> */
	private function get_list( string $key ): array {
		$raw = $this->options->get( $key, '' );
		if ( ! is_string( $raw ) || '' === $raw ) {
			return array();
		}
		return array_values( array_filter( array_map( 'trim', preg_split( '/[\r\n]+/', $raw ) ) ) );
	}

	/** @param array<int, string> $classes */
	private function has_excluded_class( string $attrs, array $classes ): bool {
		if ( ! preg_match( '/class=["\']([^"\']*)["\']/', $attrs, $m ) ) {
			return false;
		}
		$existing = preg_split( '/\s+/', $m[1], -1, PREG_SPLIT_NO_EMPTY );
		foreach ( $classes as $cls ) {
			if ( in_array( $cls, $existing, true ) ) {
				return true;
			}
		}
		return false;
	}

	/** @param array<int, string> $urls */
	private function has_excluded_url( string $attrs, array $urls, string $attr_name ): bool {
		if ( ! preg_match( '/' . preg_quote( $attr_name, '/' ) . '=["\']([^"\']*)["\']/', $attrs, $m ) ) {
			return false;
		}
		$src = $m[1];
		foreach ( $urls as $url ) {
			if ( '' !== $url && strpos( $src, $url ) !== false ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Convert a local image URL to its filesystem path.
	 *
	 * @param string $url Image URL.
	 * @return string Absolute path or empty string if not local.
	 */
	private function url_to_path( string $url ): string {
		$url    = preg_replace( '/[?#].*$/', '', $url );
		$parsed = wp_parse_url( $url );
		if ( false === $parsed || empty( $parsed['path'] ) ) {
			return '';
		}
		$home_path = wp_parse_url( home_url(), PHP_URL_PATH );
		$home_path = is_string( $home_path ) && '/' !== $home_path ? untrailingslashit( $home_path ) : '';
		$path      = $parsed['path'];
		if ( '' !== $home_path && str_starts_with( $path, $home_path ) ) {
			$path = substr( $path, strlen( $home_path ) );
		}
		$rel = ltrim( str_replace( '\\', '/', (string) $path ), '/' );
		return '' !== $rel ? wp_normalize_path( ABSPATH . $rel ) : '';
	}

	/**
	 * Generate a 20×20 JPEG base64 placeholder from a local image file.
	 * Returns empty string on any failure — lazy load still works without it.
	 *
	 * @param string $img_path Absolute file path to the source image.
	 * @return string data:image/jpeg;base64,... or empty string.
	 */
	private function generate_placeholder( string $img_path ): string {
		if ( ! function_exists( 'imagecreatetruecolor' ) ) {
			return '';
		}
		if ( ! is_readable( $img_path ) || filesize( $img_path ) > 512000 ) {
			return '';
		}

		$ext = strtolower( pathinfo( $img_path, PATHINFO_EXTENSION ) );
		$src = null;

		if ( in_array( $ext, array( 'jpg', 'jpeg' ), true ) ) {
			$src = @imagecreatefromjpeg( $img_path );
		} elseif ( 'png' === $ext ) {
			$src = @imagecreatefrompng( $img_path );
		} elseif ( 'webp' === $ext && function_exists( 'imagecreatefromwebp' ) ) {
			$src = @imagecreatefromwebp( $img_path );
		}

		if ( ! $src ) {
			return '';
		}

		$ow = (int) imagesx( $src );
		$oh = (int) imagesy( $src );
		if ( $ow < 1 || $oh < 1 ) {
			imagedestroy( $src );
			return '';
		}

		// Maintain aspect ratio — max 20px per side.
		$scale = min( 20 / $ow, 20 / $oh );
		$tw    = max( 1, (int) round( $ow * $scale ) );
		$th    = max( 1, (int) round( $oh * $scale ) );

		$thumb = @imagecreatetruecolor( $tw, $th );
		if ( ! $thumb ) {
			imagedestroy( $src );
			return '';
		}

		imagecopyresampled( $thumb, $src, 0, 0, 0, 0, $tw, $th, $ow, $oh );
		imagedestroy( $src );

		ob_start();
		imagejpeg( $thumb, null, 10 );
		$data = (string) ob_get_clean();
		imagedestroy( $thumb );

		if ( '' === $data ) {
			return '';
		}

		return 'data:image/jpeg;base64,' . base64_encode( $data ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}
}
