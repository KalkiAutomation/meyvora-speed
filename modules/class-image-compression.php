<?php
/**
 * JPEG/PNG compression on upload using Imagick (preferred) or GD.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Meyvora_Speed_Image_Compression
 */
class Meyvora_Speed_Image_Compression implements Meyvora_Speed_Module_Interface {

	private const MAX_BYTES = 10485760; // 10 MB.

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
		add_filter( 'wp_handle_upload', array( $this, 'on_handle_upload' ), 20, 1 );
		add_filter( 'wp_generate_attachment_metadata', array( $this, 'on_generate_attachment_metadata' ), 20, 2 );
	}

	/**
	 * Compress newly uploaded file (no attachment ID yet).
	 *
	 * @param array<string, string> $upload Upload data.
	 * @return array<string, string>
	 */
	public function on_handle_upload( array $upload ): array {
		if ( ! isset( $upload['file'] ) || ! empty( $upload['error'] ) ) {
			return $upload;
		}
		$this->compress_file( $upload['file'], null );
		return $upload;
	}

	/**
	 * Compress full-size file and all intermediate sizes.
	 *
	 * @param array<string, mixed> $metadata    Metadata.
	 * @param int                  $attachment_id Attachment ID.
	 * @return array<string, mixed>
	 */
	public function on_generate_attachment_metadata( array $metadata, int $attachment_id ): array {
		$this->compress_all_for_attachment( $attachment_id, $metadata );
		return $metadata;
	}

	/**
	 * Compress main file and all intermediate sizes for one attachment (Tools bulk).
	 *
	 * @param int                       $attachment_id Attachment ID.
	 * @param array<string, mixed>|null $metadata Optional metadata (avoids extra read).
	 * @return void
	 */
	public function compress_all_for_attachment( int $attachment_id, ?array $metadata = null ): void {
		if ( $this->attachment_skipped_by_third_party( $attachment_id ) ) {
			return;
		}
		if ( null === $metadata ) {
			$metadata = wp_get_attachment_metadata( $attachment_id );
		}
		if ( ! is_array( $metadata ) ) {
			$main = get_attached_file( $attachment_id );
			if ( $main && is_readable( $main ) ) {
				$this->compress_file( $main, $attachment_id );
			}
			return;
		}

		$paths = $this->collect_attachment_paths( $metadata, $attachment_id );
		foreach ( $paths as $path ) {
			$this->compress_file( $path, $attachment_id );
		}
	}

	/**
	 * Collect absolute paths for main file and generated sizes.
	 *
	 * @param array<string, mixed> $metadata    Metadata.
	 * @param int                  $attachment_id Attachment ID.
	 * @return array<int, string>
	 */
	private function collect_attachment_paths( array $metadata, int $attachment_id ): array {
		$paths  = array();
		$upload = wp_upload_dir();
		$base   = $upload['basedir'];
		$main   = get_attached_file( $attachment_id );
		if ( $main && is_string( $main ) && '' !== $main && file_exists( $main ) ) {
			$paths[] = $main;
		}

		$subdir = ! empty( $metadata['file'] ) ? dirname( $metadata['file'] ) : '';
		if ( ! empty( $metadata['sizes'] ) && is_array( $metadata['sizes'] ) ) {
			foreach ( $metadata['sizes'] as $size ) {
				if ( empty( $size['file'] ) ) {
					continue;
				}
				$file_path = $base . ( $subdir ? '/' . $subdir . '/' : '/' ) . $size['file'];
				if ( file_exists( $file_path ) ) {
					$paths[] = $file_path;
				}
			}
		}

		return array_values( array_unique( $paths ) );
	}

	/**
	 * Skip if another optimizer already manages this attachment.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return bool
	 */
	private function attachment_skipped_by_third_party( int $attachment_id ): bool {
		if ( get_post_meta( $attachment_id, '_shortpixel_meta', true ) ) {
			return true;
		}
		if ( get_post_meta( $attachment_id, '_wp_smush_data', true ) ) {
			return true;
		}
		if ( get_post_meta( $attachment_id, 'ewww_image_optimizer', true ) ) {
			return true;
		}
		return false;
	}

	/**
	 * Compress a JPEG or PNG in place. Optionally records savings on the attachment.
	 *
	 * @param string   $file_path     Absolute path.
	 * @param int|null $attachment_id Attachment ID for meta, or null during upload.
	 * @return bool True if the file was processed (including no-op restore).
	 */
	public function compress_file( string $file_path, ?int $attachment_id = null ): bool {
		$file_path = wp_normalize_path( $file_path );
		if ( ! is_readable( $file_path ) ) {
			return false;
		}

		$ext = strtolower( pathinfo( $file_path, PATHINFO_EXTENSION ) );
		if ( ! in_array( $ext, array( 'jpg', 'jpeg', 'png' ), true ) ) {
			return false;
		}

		if ( null !== $attachment_id && $this->attachment_skipped_by_third_party( $attachment_id ) ) {
			return false;
		}

		$orig_size = filesize( $file_path );
		if ( false === $orig_size || $orig_size <= 0 ) {
			return false;
		}

		if ( $orig_size > self::MAX_BYTES ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log( '[Meyvora Speed] Skipped compression: file exceeds 10 MB (' . $file_path . ').' );
			return false;
		}

		$mode    = (string) $this->options->get( 'image_compression_mode', 'lossy' );
		$lossy   = ( 'lossy' === $mode );
		$quality = (int) $this->options->get( 'image_compression_quality', 82 );
		$quality = max( 60, min( 100, $quality ) );

		$use_imagick = (bool) $this->options->get( 'image_compression_use_imagick', true )
			&& extension_loaded( 'imagick' )
			&& class_exists( 'Imagick' );

		$backup = wp_tempnam( 'meyvora-compress-' );
		if ( ! $backup || ! @copy( $file_path, $backup ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return false;
		}

		$ok = false;
		if ( $use_imagick ) {
			$ok = $this->compress_with_imagick( $file_path, $ext, $quality, $lossy );
		}
		if ( ! $ok ) {
			$ok = $this->compress_with_gd( $file_path, $ext, $quality, $lossy );
		}

		if ( ! $ok ) {
			@copy( $backup, $file_path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			wp_delete_file( $backup );
			return false;
		}

		$new_size = file_exists( $file_path ) ? filesize( $file_path ) : false;
		if ( false === $new_size ) {
			@copy( $backup, $file_path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			wp_delete_file( $backup );
			return false;
		}

		if ( $new_size >= $orig_size ) {
			@copy( $backup, $file_path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			$new_size = $orig_size;
		}

		wp_delete_file( $backup );

		if ( null !== $attachment_id && $new_size < $orig_size ) {
			$this->merge_compression_meta( $attachment_id, $orig_size, $new_size );
		}

		return true;
	}

	/**
	 * @param int $attachment_id Attachment ID.
	 * @param int $orig_size   Bytes before.
	 * @param int $new_size    Bytes after.
	 * @return void
	 */
	private function merge_compression_meta( int $attachment_id, int $orig_size, int $new_size ): void {
		$prev = get_post_meta( $attachment_id, '_meyvora_compressed', true );
		$o    = $orig_size;
		$c    = $new_size;
		if ( is_array( $prev ) && isset( $prev['original'], $prev['compressed'] ) ) {
			$o = (int) $prev['original'] + $orig_size;
			$c = (int) $prev['compressed'] + $new_size;
		}
		update_post_meta(
			$attachment_id,
			'_meyvora_compressed',
			array(
				'original'   => $o,
				'compressed' => $c,
				'date'       => time(),
			)
		);
	}

	/**
	 * @param string $file_path File path.
	 * @param string $ext       Extension (jpeg/png).
	 * @param int    $quality   60–100.
	 * @param bool   $lossy     Lossy mode.
	 * @return bool
	 */
	private function compress_with_imagick( string $file_path, string $ext, int $quality, bool $lossy ): bool {
		$strip = (bool) $this->options->get( 'image_strip_exif', true );

		try {
			$im = new \Imagick( $file_path );
			if ( in_array( $ext, array( 'jpg', 'jpeg' ), true ) ) {
				$jpeg_q = $lossy ? $quality : max( 60, 95 );
				$im->setImageFormat( 'jpeg' );
				$im->setImageCompression( \Imagick::COMPRESSION_JPEG );
				$im->setImageCompressionQuality( $jpeg_q );
				if ( $strip ) {
					$im->stripImage();
				}
			} elseif ( 'png' === $ext ) {
				$im->setImageFormat( 'png' );
				$png_q = $lossy ? max( 60, min( 100, $quality ) ) : 99;
				$im->setImageCompressionQuality( $png_q );
				$im->setOption( 'png:compression-filter', '5' );
				$im->setOption( 'png:compression-strategy', '1' );
				if ( $strip ) {
					$im->stripImage();
				}
			} else {
				$im->destroy();
				return false;
			}

			$im->writeImage( $file_path );
			$im->destroy();
			return true;
		} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
			return false;
		}
	}

	/**
	 * @param string $file_path File path.
	 * @param string $ext       Extension.
	 * @param int    $quality   60–100.
	 * @param bool   $lossy     Lossy mode.
	 * @return bool
	 */
	private function compress_with_gd( string $file_path, string $ext, int $quality, bool $lossy ): bool {
		$strip = (bool) $this->options->get( 'image_strip_exif', true );

		if ( in_array( $ext, array( 'jpg', 'jpeg' ), true ) ) {
			if ( ! function_exists( 'imagecreatefromjpeg' ) || ! function_exists( 'imagejpeg' ) ) {
				return false;
			}
			$jpeg_q = $lossy ? $quality : max( 60, 95 );
			$src    = @imagecreatefromjpeg( $file_path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( ! $src ) {
				return false;
			}
			if ( $strip ) {
				$w = imagesx( $src );
				$h = imagesy( $src );
				if ( $w < 1 || $h < 1 ) {
					imagedestroy( $src );
					return false;
				}
				$dst = imagecreatetruecolor( $w, $h );
				if ( ! $dst ) {
					imagedestroy( $src );
					return false;
				}
				imagecopy( $dst, $src, 0, 0, 0, 0, $w, $h );
				imagedestroy( $src );
				$src = $dst;
			}
			$ok = imagejpeg( $src, $file_path, $jpeg_q );
			imagedestroy( $src );
			return (bool) $ok;
		}

		if ( 'png' === $ext ) {
			if ( ! function_exists( 'imagecreatefrompng' ) || ! function_exists( 'imagepng' ) ) {
				return false;
			}
			$src = @imagecreatefrompng( $file_path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( ! $src ) {
				return false;
			}
			imagealphablending( $src, false );
			imagesavealpha( $src, true );
			$png_compression = $lossy ? max( 0, min( 9, 9 - (int) floor( $quality / 11 ) ) ) : 9;
			$ok              = imagepng( $src, $file_path, $png_compression );
			imagedestroy( $src );
			return (bool) $ok;
		}

		return false;
	}

	/**
	 * Summary of all compressed attachments.
	 *
	 * @return array{count: int, saved_bytes: int, saved_human: string}
	 */
	public static function get_compression_stats(): array {
		$q = new \WP_Query(
			array(
				'post_type'              => 'attachment',
				'post_status'            => 'inherit',
				'posts_per_page'         => -1,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bulk compression admin query.
				'meta_query'             => array(
					array(
						'key'     => '_meyvora_compressed',
						'compare' => 'EXISTS',
					),
				),
			)
		);

		$count       = 0;
		$saved_bytes = 0;

		foreach ( $q->posts as $id ) {
			$m = get_post_meta( (int) $id, '_meyvora_compressed', true );
			if ( ! is_array( $m ) || ! isset( $m['original'], $m['compressed'] ) ) {
				continue;
			}
			$o = (int) $m['original'];
			$c = (int) $m['compressed'];
			if ( $o > $c ) {
				++$count;
				$saved_bytes += ( $o - $c );
			}
		}

		return array(
			'count'       => $count,
			'saved_bytes' => $saved_bytes,
			'saved_human' => size_format( $saved_bytes, 1 ),
		);
	}

	/**
	 * Bulk-query args shared by batch and count.
	 *
	 * @return array<string, mixed>
	 */
	private static function get_uncompressed_query_args(): array {
		return array(
			'post_type'              => 'attachment',
			'post_status'            => 'inherit',
			'post_mime_type'         => array( 'image/jpeg', 'image/png' ),
			'orderby'                => 'ID',
			'order'                  => 'ASC',
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bulk compression admin query.
			'meta_query'             => array(
				'relation' => 'AND',
				array(
					'key'     => '_meyvora_compressed',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => '_shortpixel_meta',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => '_wp_smush_data',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => 'ewww_image_optimizer',
					'compare' => 'NOT EXISTS',
				),
			),
		);
	}

	/**
	 * Bulk: find attachments not yet compressed by Meyvora and not owned by other optimizers.
	 *
	 * @param int $offset Offset.
	 * @param int $limit  Batch size.
	 * @return array{posts: array<int, \WP_Post>, found_posts: int}
	 */
	public static function query_uncompressed_batch( int $offset, int $limit = 20 ): array {
		$args                   = self::get_uncompressed_query_args();
		$args['posts_per_page'] = $limit;
		$args['offset']         = $offset;
		$args['no_found_rows']  = false;

		$q = new \WP_Query( $args );

		return array(
			'posts'       => $q->posts,
			'found_posts' => (int) $q->found_posts,
		);
	}

	/**
	 * @return int
	 */
	public static function count_uncompressed_attachments(): int {
		$args                   = self::get_uncompressed_query_args();
		$args['posts_per_page'] = 1;
		$args['fields']         = 'ids';
		$args['no_found_rows']  = false;

		$q = new \WP_Query( $args );

		return (int) $q->found_posts;
	}
}
