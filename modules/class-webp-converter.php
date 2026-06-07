<?php
/**
 * WebP / AVIF conversion: auto-convert on upload, serve next-gen on frontend.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Meyvora_Speed_WebP_Converter implements Meyvora_Speed_Module_Interface {

	public function __construct( private Meyvora_Speed_Options $options ) {}

	public function init(): void {
		if ( $this->options->is_enabled( 'webp_convert_on_upload' ) ) {
			add_filter( 'wp_handle_upload', array( $this, 'convert_on_upload' ), 10, 1 );
			add_filter( 'wp_generate_attachment_metadata', array( $this, 'convert_attachment_sizes' ), 10, 2 );
		}
		if ( $this->options->is_enabled( 'webp_avif_enabled' ) ) {
			add_filter( 'wp_handle_upload', array( $this, 'convert_on_upload_avif' ), 11, 1 );
			add_filter( 'wp_generate_attachment_metadata', array( $this, 'convert_attachment_sizes_avif' ), 11, 2 );
		}
		if ( $this->options->is_enabled( 'webp_serve_existing' ) || $this->options->is_enabled( 'webp_avif_enabled' ) ) {
			add_action( 'template_redirect', array( $this, 'start_buffer' ) );
		}
	}

	/**
	 * Convert original file on upload.
	 *
	 * @param array<string, string> $upload Upload data from wp_handle_upload.
	 * @return array<string, string>
	 */
	public function convert_on_upload( array $upload ): array {
		if ( ! isset( $upload['file'] ) ) {
			return $upload;
		}
		$this->convert_file( $upload['file'] );
		return $upload;
	}

	/**
	 * AVIF pass after WebP (same paths).
	 *
	 * @param array<string, string> $upload Upload data.
	 * @return array<string, string>
	 */
	public function convert_on_upload_avif( array $upload ): array {
		if ( ! isset( $upload['file'] ) ) {
			return $upload;
		}
		$this->convert_file_avif( $upload['file'] );
		return $upload;
	}

	/**
	 * Convert all generated sizes on upload.
	 *
	 * @param array $metadata    Attachment metadata.
	 * @param int   $attachment_id Attachment ID.
	 * @return array
	 */
	public function convert_attachment_sizes( array $metadata, int $attachment_id ): array {
		$upload_dir = wp_upload_dir();
		$base_dir   = $upload_dir['basedir'];

		$subdir = ! empty( $metadata['file'] ) ? dirname( $metadata['file'] ) : '';

		if ( ! empty( $metadata['sizes'] ) ) {
			foreach ( $metadata['sizes'] as $size ) {
				if ( ! empty( $size['file'] ) ) {
					$file_path = $base_dir . ( $subdir ? '/' . $subdir . '/' : '/' ) . $size['file'];
					$this->convert_file( $file_path );
				}
			}
		}
		return $metadata;
	}

	/**
	 * AVIF for each size.
	 *
	 * @param array $metadata    Attachment metadata.
	 * @param int   $attachment_id Attachment ID.
	 * @return array
	 */
	public function convert_attachment_sizes_avif( array $metadata, int $attachment_id ): array {
		$upload_dir = wp_upload_dir();
		$base_dir   = $upload_dir['basedir'];

		$subdir = ! empty( $metadata['file'] ) ? dirname( $metadata['file'] ) : '';

		if ( ! empty( $metadata['sizes'] ) ) {
			foreach ( $metadata['sizes'] as $size ) {
				if ( ! empty( $size['file'] ) ) {
					$file_path = $base_dir . ( $subdir ? '/' . $subdir . '/' : '/' ) . $size['file'];
					$this->convert_file_avif( $file_path );
				}
			}
		}
		return $metadata;
	}

	/**
	 * Convert the main file plus every JPEG/PNG size for an attachment (bulk tools).
	 *
	 * @param int $attachment_id Attachment post ID.
	 * @return int Number of source files that now have a non-empty .webp sibling.
	 */
	public function convert_attachment_files( int $attachment_id ): int {
		$count = 0;

		$main = get_attached_file( $attachment_id );
		if ( $main && $this->convert_file( $main ) ) {
			++$count;
		}

		$metadata = wp_get_attachment_metadata( $attachment_id );
		if ( ! is_array( $metadata ) || empty( $metadata['sizes'] ) ) {
			return $count;
		}

		$upload_dir = wp_upload_dir();
		$base_dir   = $upload_dir['basedir'];
		$subdir     = ! empty( $metadata['file'] ) ? dirname( $metadata['file'] ) : '';

		foreach ( $metadata['sizes'] as $size ) {
			if ( empty( $size['file'] ) ) {
				continue;
			}
			$file_path = $base_dir . ( $subdir ? '/' . $subdir . '/' : '/' ) . $size['file'];
			$ext       = strtolower( pathinfo( $file_path, PATHINFO_EXTENSION ) );
			if ( ! in_array( $ext, array( 'jpg', 'jpeg', 'png' ), true ) ) {
				continue;
			}
			if ( $this->convert_file( $file_path ) ) {
				++$count;
			}
		}

		return $count;
	}

	/**
	 * Whether Imagick is present and lists WebP as a supported format.
	 *
	 * Wrapped defensively: some hosts ship a broken Imagick where queryFormats()
	 * fatals or throws; front-end requests must not 500.
	 */
	private function imagick_supports_webp(): bool {
		if ( ! extension_loaded( 'imagick' ) || ! class_exists( 'Imagick' ) ) {
			return false;
		}
		if ( ! is_callable( array( 'Imagick', 'queryFormats' ) ) ) {
			return false;
		}
		try {
			$formats = \Imagick::queryFormats();
		} catch ( \Throwable $e ) {
			return false;
		}
		if ( ! is_array( $formats ) ) {
			return false;
		}
		foreach ( $formats as $fmt ) {
			if ( is_string( $fmt ) && 0 === strcasecmp( $fmt, 'WEBP' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Convert a single file to WebP using GD or Imagick.
	 *
	 * @param string $file_path Full path to JPEG/PNG file.
	 * @return bool True only if a non-empty .webp file exists when this method returns.
	 */
	public function convert_file( string $file_path ): bool {
		if ( ! file_exists( $file_path ) ) {
			return false;
		}
		$ext = strtolower( pathinfo( $file_path, PATHINFO_EXTENSION ) );
		if ( ! in_array( $ext, array( 'jpg', 'jpeg', 'png' ), true ) ) {
			return false;
		}
		$webp_path = $file_path . '.webp';
		if ( is_file( $webp_path ) && filesize( $webp_path ) > 0 ) {
			return true;
		}
		if ( is_file( $webp_path ) ) {
			// Remove empty or broken sidecars so we can regenerate.
			@unlink( $webp_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
		}

		$quality = (int) $this->options->get( 'webp_quality', 82 );

		if ( $this->imagick_supports_webp() ) {
			try {
				$imagick = new \Imagick( $file_path );
				$imagick->setImageFormat( 'webp' );
				$imagick->setImageCompressionQuality( $quality );
				$imagick->writeImage( $webp_path );
				$imagick->destroy();
				if ( is_file( $webp_path ) && filesize( $webp_path ) > 0 ) {
					return true;
				}
				if ( is_file( $webp_path ) ) {
					@unlink( $webp_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
				}
			} catch ( \Throwable $e ) {
				if ( is_file( $webp_path ) ) {
					@unlink( $webp_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
				}
				// Fall through to GD.
			}
		}

		if ( function_exists( 'imagewebp' ) ) {
			$image = null;
			if ( in_array( $ext, array( 'jpg', 'jpeg' ), true ) ) {
				$image = @imagecreatefromjpeg( $file_path );
			} elseif ( 'png' === $ext ) {
				$image = @imagecreatefrompng( $file_path );
				if ( $image ) {
					imagepalettetotruecolor( $image );
					imagealphablending( $image, true );
					imagesavealpha( $image, true );
				}
			}
			if ( $image ) {
				$result = imagewebp( $image, $webp_path, $quality );
				imagedestroy( $image );
				if ( $result && is_file( $webp_path ) && filesize( $webp_path ) > 0 ) {
					return true;
				}
				if ( is_file( $webp_path ) ) {
					@unlink( $webp_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
				}
			}
		}
		return false;
	}

	/**
	 * Convert to AVIF when server supports it; skip quietly otherwise.
	 *
	 * @param string $file_path Full path to JPEG/PNG file.
	 * @return bool True if file exists and is smaller than source or already present.
	 */
	public function convert_file_avif( string $file_path ): bool {
		if ( ! file_exists( $file_path ) ) {
			return false;
		}
		$ext = strtolower( pathinfo( $file_path, PATHINFO_EXTENSION ) );
		if ( ! in_array( $ext, array( 'jpg', 'jpeg', 'png' ), true ) ) {
			return false;
		}
		$avif_path = $file_path . '.avif';
		if ( file_exists( $avif_path ) && filesize( $avif_path ) > 0 ) {
			return true;
		}
		$quality   = (int) $this->options->get( 'webp_quality', 82 );
		$orig_size = (int) filesize( $file_path );

		if ( extension_loaded( 'imagick' ) && class_exists( 'Imagick' ) ) {
			$formats = \Imagick::queryFormats();
			if ( is_array( $formats ) && in_array( 'AVIF', $formats, true ) ) {
				try {
					$imagick = new \Imagick( $file_path );
					$imagick->setImageFormat( 'avif' );
					$imagick->setImageCompressionQuality( $quality );
					$imagick->writeImage( $avif_path );
					$imagick->destroy();
					if ( ! is_file( $avif_path ) ) {
						return false;
					}
					$new_size = (int) filesize( $avif_path );
					if ( $new_size >= $orig_size ) {
						@unlink( $avif_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
						return false;
					}
					return true;
				} catch ( \Exception $e ) {
					unset( $e );
					// AVIF conversion unavailable; try other methods below.
				}
			}
		}

		if ( function_exists( 'imageavif' ) && PHP_VERSION_ID >= 80100 ) {
			$image = null;
			if ( in_array( $ext, array( 'jpg', 'jpeg' ), true ) ) {
				$image = @imagecreatefromjpeg( $file_path );
			} elseif ( 'png' === $ext ) {
				$image = @imagecreatefrompng( $file_path );
				if ( $image ) {
					imagepalettetotruecolor( $image );
					imagealphablending( $image, true );
					imagesavealpha( $image, true );
				}
			}
			if ( $image ) {
				$ok = @imageavif( $image, $avif_path, $quality );
				imagedestroy( $image );
				if ( ! $ok || ! is_file( $avif_path ) ) {
					return false;
				}
				$new_size = (int) filesize( $avif_path );
				if ( $new_size >= $orig_size ) {
					@unlink( $avif_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
					return false;
				}
				return true;
			}
		}

		return false;
	}

	public function start_buffer(): void {
		if ( is_admin() ) {
			return;
		}
		ob_start( array( $this, 'rewrite_html' ) );
	}

	public function rewrite_html( string $html ): string {
		if ( trim( $html ) === '' ) {
			return $html;
		}
		$exclude_lines = $this->get_exclude_list();

		$html = preg_replace_callback(
			'/(<img[^>]+src=["\'])([^"\']+\.(jpe?g|png))(["\'])/i',
			function ( array $m ) use ( $exclude_lines ): string {
				$url = $m[2];
				if ( $this->is_excluded( $url, $exclude_lines ) ) {
					return $m[0];
				}
				$best = $this->best_variant_url( $url );
				if ( $best !== $url ) {
					return $m[1] . $best . $m[4];
				}
				return $m[0];
			},
			$html
		);

		$html = preg_replace_callback(
			'/srcset=["\']([^"\']+)["\']/',
			function ( array $m ) use ( $exclude_lines ): string {
				$srcset = $m[1];
				$parts  = explode( ',', $srcset );
				$new    = array();
				foreach ( $parts as $part ) {
					$part = trim( $part );
					if ( preg_match( '/^(\S+\.(jpe?g|png))(\s+.*)$/i', $part, $pm ) ) {
						$url  = $pm[1];
						$desc = $pm[3];
						if ( ! $this->is_excluded( $url, $exclude_lines ) ) {
							$best = $this->best_variant_url( $url );
							if ( $best !== $url ) {
								$new[] = $best . $desc;
								continue;
							}
						}
					}
					$new[] = $part;
				}
				return 'srcset="' . implode( ', ', $new ) . '"';
			},
			$html
		);

		return $html;
	}

	/**
	 * Prefer AVIF (if enabled, accepted, on disk), then WebP, else original URL.
	 *
	 * @param string $url Original image URL (jpg/png).
	 * @return string
	 */
	private function best_variant_url( string $url ): string {
		if ( $this->options->is_enabled( 'webp_avif_enabled' ) && $this->client_accepts_avif() && $this->derivative_exists_for_url( $url, 'avif' ) ) {
			return $url . '.avif';
		}
		if ( $this->derivative_exists_for_url( $url, 'webp' ) ) {
			return $url . '.webp';
		}
		return $url;
	}

	/**
	 * @return bool
	 */
	private function client_accepts_avif(): bool {
		$accept = Meyvora_Speed_Request::server( 'HTTP_ACCEPT', '' );
		return false !== strpos( $accept, 'image/avif' );
	}

	/**
	 * @param string $url Upload URL without extra suffix.
	 * @param string $kind 'webp'|'avif'.
	 * @return bool
	 */
	private function derivative_exists_for_url( string $url, string $kind ): bool {
		$upload_dir = wp_upload_dir();
		$base_url   = isset( $upload_dir['baseurl'] ) ? (string) $upload_dir['baseurl'] : '';
		$base_dir   = isset( $upload_dir['basedir'] ) ? (string) $upload_dir['basedir'] : '';
		if ( '' === $base_url || '' === $base_dir ) {
			return false;
		}

		$suffix = 'webp' === $kind ? '.webp' : '.avif';

		$candidates = array( $url );
		$parsed     = wp_parse_url( $url );
		$base_p     = wp_parse_url( $base_url );
		if ( ! empty( $parsed['scheme'] ) && ! empty( $base_p['scheme'] ) && $parsed['scheme'] !== $base_p['scheme'] ) {
			$swapped = preg_replace( '#^' . preg_quote( $parsed['scheme'] . '://', '#' ) . '#', $base_p['scheme'] . '://', $url, 1 );
			if ( is_string( $swapped ) && $swapped !== $url ) {
				$candidates[] = $swapped;
			}
		}

		foreach ( $candidates as $try_url ) {
			$try_url = (string) $try_url;
			if ( '' === $try_url || strpos( $try_url, $base_url ) !== 0 ) {
				continue;
			}
			$relative = substr( $try_url, strlen( $base_url ) );
			$file     = $base_dir . $relative . $suffix;
			if ( is_file( $file ) && filesize( $file ) > 0 ) {
				return true;
			}
		}

		return false;
	}

	/** @return array<int, string> */
	private function get_exclude_list(): array {
		$raw = $this->options->get( 'webp_exclude_urls', '' );
		if ( ! is_string( $raw ) || '' === $raw ) {
			return array();
		}
		return array_values( array_filter( array_map( 'trim', preg_split( '/[\r\n]+/', $raw ) ) ) );
	}

	/**
	 * @param array<int, string> $excludes
	 */
	private function is_excluded( string $url, array $excludes ): bool {
		foreach ( $excludes as $ex ) {
			if ( '' !== $ex && strpos( $url, $ex ) !== false ) {
				return true;
			}
		}
		return false;
	}
}
