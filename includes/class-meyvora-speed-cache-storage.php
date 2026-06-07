<?php
/**
 * Writable asset cache under uploads (Plugin Check–compliant).
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores generated CSS/JS and related assets in uploads/meyvora-speed/.
 */
class Meyvora_Speed_Cache_Storage {

	private const BASE_SLUG = 'meyvora-speed';

	/**
	 * Absolute cache directory under uploads.
	 *
	 * @param string $subdir Optional subdirectory (css, js, rucss, etc.).
	 * @return string Normalized path without trailing slash, or empty on failure.
	 */
	public static function get_dir( string $subdir = '' ): string {
		$upload = wp_upload_dir();
		if ( ! empty( $upload['error'] ) ) {
			return '';
		}

		$path = trailingslashit( wp_normalize_path( $upload['basedir'] ) ) . self::BASE_SLUG;
		if ( '' !== $subdir ) {
			$path = trailingslashit( $path ) . trim( $subdir, '/' );
		}

		return wp_normalize_path( $path );
	}

	/**
	 * Public URL for cached assets.
	 *
	 * @param string $subdir Optional subdirectory.
	 * @return string URL without trailing slash, or empty on failure.
	 */
	public static function get_url( string $subdir = '' ): string {
		$upload = wp_upload_dir();
		if ( ! empty( $upload['error'] ) ) {
			return '';
		}

		$url = trailingslashit( $upload['baseurl'] ) . self::BASE_SLUG;
		if ( '' !== $subdir ) {
			$url = trailingslashit( $url ) . trim( $subdir, '/' );
		}

		return $url;
	}

	/**
	 * Ensure directory exists with index.php guards.
	 *
	 * @param string $subdir Subdirectory slug.
	 * @return string Directory path or empty.
	 */
	public static function ensure_subdir( string $subdir ): string {
		$dir = self::get_dir( $subdir );
		if ( '' === $dir || ! wp_mkdir_p( $dir ) ) {
			return '';
		}

		self::write_index_guard( $dir );
		$parent = dirname( $dir );
		if ( is_string( $parent ) && '' !== $parent ) {
			self::write_index_guard( $parent );
		}
		$root = self::get_dir();
		if ( '' !== $root ) {
			self::write_index_guard( $root );
		}

		return $dir;
	}

	/**
	 * Write a file via WP_Filesystem.
	 *
	 * @param string $path    Absolute file path.
	 * @param string $contents File contents.
	 * @return bool
	 */
	public static function put_contents( string $path, string $contents ): bool {
		if ( '' === $path ) {
			return false;
		}

		global $wp_filesystem;
		if ( empty( $wp_filesystem ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}

		$dir = dirname( $path );
		if ( ! $wp_filesystem->is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}

		return (bool) $wp_filesystem->put_contents( $path, $contents, FS_CHMOD_FILE );
	}

	/**
	 * @param string $dir Directory to protect.
	 * @return void
	 */
	private static function write_index_guard( string $dir ): void {
		$index = trailingslashit( $dir ) . 'index.php';
		if ( is_file( $index ) ) {
			return;
		}
		self::put_contents( $index, "<?php\n// Silence is golden.\n" );
	}

	/**
	 * Delete files in a cache subdirectory (keeps index.php).
	 *
	 * @param string $subdir    Subdirectory slug.
	 * @param string $extension Optional extension filter (e.g. css).
	 * @return int Files removed.
	 */
	public static function purge_subdir( string $subdir, string $extension = '' ): int {
		$dir = self::get_dir( $subdir );
		if ( '' === $dir || ! is_dir( $dir ) ) {
			return 0;
		}

		$pattern = trailingslashit( $dir ) . ( '' !== $extension ? '*.' . ltrim( $extension, '.' ) : '*' );
		$files   = glob( $pattern );
		if ( ! is_array( $files ) ) {
			return 0;
		}

		$count = 0;
		foreach ( $files as $file ) {
			if ( ! is_file( $file ) || 'index.php' === basename( $file ) ) {
				continue;
			}
			if ( wp_delete_file( $file ) ) {
				++$count;
			}
		}

		return $count;
	}
}
