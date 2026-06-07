<?php
/**
 * Tools page actions: clear transients, reset settings. All actions require nonce and capability.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Meyvora_Speed_Tools
 */
class Meyvora_Speed_Tools {

	const NOTICE_TRANSIENT = 'meyvora_speed_tools_notice';

	/**
	 * @var Meyvora_Speed_Options
	 */
	private $options;

	/**
	 * @param Meyvora_Speed_Options $options Options instance.
	 */
	public function __construct( Meyvora_Speed_Options $options ) {
		$this->options = $options;
	}

	/**
	 * AJAX: purge all full-page cache files.
	 *
	 * @return void
	 */
	public function ajax_clear_page_cache(): void {
		check_ajax_referer( MEYVORA_SPEED_NONCE_ACTION, 'nonce' );

		if ( ! meyvora_speed_current_user_can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'meyvora-speed' ) ), 403 );
		}

		require_once MEYVORA_SPEED_PATH . 'modules/class-page-cache.php';
		$count = Meyvora_Speed_Page_Cache::purge_all();

		wp_send_json_success(
			array(
				'count'   => $count,
				'message' => sprintf(
					/* translators: %d: number of deleted cache files */
					__( 'Cleared %d cached pages', 'meyvora-speed' ),
					$count
				),
			)
		);
	}

	/**
	 * AJAX: return page cache file count and total size.
	 *
	 * @return void
	 */
	public function ajax_cache_stats(): void {
		check_ajax_referer( MEYVORA_SPEED_NONCE_ACTION, 'nonce' );

		if ( ! meyvora_speed_current_user_can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'meyvora-speed' ) ), 403 );
		}

		require_once MEYVORA_SPEED_PATH . 'modules/class-page-cache.php';
		wp_send_json_success(
			array(
				'count' => Meyvora_Speed_Page_Cache::get_cache_count(),
				'size'  => Meyvora_Speed_Page_Cache::get_cache_size(),
			)
		);
	}

	/**
	 * AJAX: bulk-compress JPEG/PNG attachments in batches (20 per request).
	 *
	 * @return void
	 */
	public function ajax_bulk_compress_images(): void {
		check_ajax_referer( MEYVORA_SPEED_NONCE_ACTION, 'nonce' );

		if ( ! meyvora_speed_current_user_can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'meyvora-speed' ) ), 403 );
		}

		require_once MEYVORA_SPEED_PATH . 'modules/class-image-compression.php';

		if ( ! class_exists( 'Meyvora_Speed' ) ) {
			wp_send_json_error( array( 'message' => __( 'Plugin not loaded.', 'meyvora-speed' ) ), 500 );
		}

		$offset = isset( $_POST['offset'] ) ? absint( wp_unslash( $_POST['offset'] ) ) : 0;

		$batch = Meyvora_Speed_Image_Compression::query_uncompressed_batch( $offset, 20 );

		$compressor = new Meyvora_Speed_Image_Compression( Meyvora_Speed::instance()->options() );

		foreach ( $batch['posts'] as $post ) {
			if ( ! $post instanceof \WP_Post ) {
				continue;
			}
			$compressor->compress_all_for_attachment( (int) $post->ID );
		}

		$n         = count( $batch['posts'] );
		$remaining = max( 0, $batch['found_posts'] - $offset - $n );

		wp_send_json_success(
			array(
				'processed'   => $n,
				'remaining'   => $remaining,
				'offset_next' => $offset + $n,
			)
		);
	}

	/**
	 * AJAX: HTML + numbers for compression stats (Tools tab).
	 *
	 * @return void
	 */
	public function ajax_compression_stats(): void {
		check_ajax_referer( MEYVORA_SPEED_NONCE_ACTION, 'nonce' );

		if ( ! meyvora_speed_current_user_can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'meyvora-speed' ) ), 403 );
		}

		require_once MEYVORA_SPEED_PATH . 'modules/class-image-compression.php';

		$stats                = Meyvora_Speed_Image_Compression::get_compression_stats();
		$pending_uncompressed = Meyvora_Speed_Image_Compression::count_uncompressed_attachments();

		ob_start();
		include MEYVORA_SPEED_PATH . 'admin/views/partials/compression-stats.php';
		$html = (string) ob_get_clean();

		wp_send_json_success(
			array(
				'html'    => $html,
				'stats'   => $stats,
				'pending' => $pending_uncompressed,
			)
		);
	}

	/**
	 * AJAX: start cache preload (sitemap crawl).
	 *
	 * @return void
	 */
	public function ajax_start_preload(): void {
		check_ajax_referer( MEYVORA_SPEED_NONCE_ACTION, 'nonce' );

		if ( ! meyvora_speed_current_user_can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'meyvora-speed' ) ), 403 );
		}

		require_once MEYVORA_SPEED_PATH . 'modules/class-cache-preloader.php';

		$result = Meyvora_Speed_Cache_Preloader::run_ajax_start_preload();

		wp_send_json_success( $result );
	}

	/**
	 * AJAX: preload queue status.
	 *
	 * @return void
	 */
	public function ajax_preload_status(): void {
		check_ajax_referer( MEYVORA_SPEED_NONCE_ACTION, 'nonce' );

		if ( ! meyvora_speed_current_user_can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'meyvora-speed' ) ), 403 );
		}

		require_once MEYVORA_SPEED_PATH . 'modules/class-cache-preloader.php';

		wp_send_json_success( Meyvora_Speed_Cache_Preloader::get_status_static() );
	}

	/**
	 * AJAX: delete generated critical CSS cache files.
	 *
	 * @return void
	 */
	public function ajax_regenerate_critical_css(): void {
		check_ajax_referer( MEYVORA_SPEED_NONCE_ACTION, 'nonce' );

		if ( ! meyvora_speed_current_user_can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'meyvora-speed' ) ), 403 );
		}

		require_once MEYVORA_SPEED_PATH . 'modules/class-critical-css-generator.php';

		$deleted = Meyvora_Speed_Critical_CSS_Generator::purge_cache_files();

		wp_send_json_success( array( 'deleted' => $deleted ) );
	}

	/**
	 * AJAX: probe GZIP/Brotli via HTTP headers (Tools → Compression status).
	 *
	 * @return void
	 */
	public function ajax_test_compression(): void {
		check_ajax_referer( MEYVORA_SPEED_NONCE_ACTION, 'nonce' );

		if ( ! meyvora_speed_current_user_can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'meyvora-speed' ) ), 403 );
		}

		require_once MEYVORA_SPEED_PATH . 'modules/class-server-compression.php';

		wp_send_json_success( Meyvora_Speed_Server_Compression::detect_compression_support() );
	}

	/**
	 * AJAX: delete minified/combined CSS and JS cache files.
	 *
	 * @return void
	 */
	public function ajax_clear_asset_cache(): void {
		if ( ! meyvora_speed_verify_admin_nonce() ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'meyvora-speed' ) ), 403 );
		}
		if ( ! meyvora_speed_current_user_can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'meyvora-speed' ) ), 403 );
		}

		$count = 0;
		foreach ( array( 'css', 'js' ) as $subdir ) {
			$scan = array(
				Meyvora_Speed_Cache_Storage::get_dir( $subdir ),
				trailingslashit( WP_CONTENT_DIR ) . 'cache/meyvora-speed/' . $subdir,
			);
			foreach ( $scan as $dir ) {
				if ( '' === $dir || ! is_dir( $dir ) ) {
					continue;
				}
				$iterator = new RecursiveIteratorIterator(
					new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS )
				);
				foreach ( $iterator as $file ) {
					if ( $file->isFile() ) {
						$p = $file->getPathname();
						if ( @unlink( $p ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
							++$count;
						}
					}
				}
			}
		}

		wp_send_json_success(
			array(
				'count'   => $count,
				'message' => sprintf(
					/* translators: %d: number of deleted files */
					__( 'Removed %d cached asset files.', 'meyvora-speed' ),
					$count
				),
			)
		);
	}

	/**
	 * AJAX: clear REST API response cache files.
	 *
	 * @return void
	 */
	public function ajax_clear_rest_cache(): void {
		check_ajax_referer( MEYVORA_SPEED_NONCE_ACTION, 'nonce' );
		if ( ! meyvora_speed_current_user_can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'meyvora-speed' ) ), 403 );
		}
		require_once MEYVORA_SPEED_PATH . 'modules/class-rest-api-cache.php';
		$count = Meyvora_Speed_REST_API_Cache::purge_all_static();
		wp_send_json_success(
			array(
				'count'   => $count,
				'message' => sprintf(
					/* translators: %d: number of deleted files */
					__( 'Cleared %d REST API cache file(s).', 'meyvora-speed' ),
					$count
				),
			)
		);
	}

	/**
	 * Handle POST actions. Returns true if an action was handled and redirect was sent.
	 *
	 * @return bool
	 */
	public function handle_actions() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified before any action runs.
		if ( ! isset( $_POST['meyvora_speed_tool_action'] ) || ! is_string( $_POST['meyvora_speed_tool_action'] ) ) {
			return false;
		}
		if ( ! meyvora_speed_current_user_can_manage() || ! meyvora_speed_verify_admin_nonce( 'meyvora_speed_nonce' ) ) {
			$this->set_notice( 'error', __( 'Security check failed.', 'meyvora-speed' ) );
			$this->redirect_tools();
			return true;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified above before reading action.
		$action = sanitize_text_field( wp_unslash( $_POST['meyvora_speed_tool_action'] ) );
		switch ( $action ) {
			case 'clear_transients':
				$this->action_clear_transients();
				break;
			case 'reset_settings':
				$this->action_reset_settings();
				break;
			case 'flush_object_cache':
				$this->action_flush_object_cache();
				break;
			case 'optimize_database':
				$this->action_optimize_database();
				break;
			case 'convert_all_webp':
				$this->action_convert_all_webp();
				break;
			default:
				$this->set_notice( 'error', __( 'Invalid action.', 'meyvora-speed' ) );
		}
		$this->redirect_tools();
		return true;
	}

	/**
	 * Clear all transients (site-wide). Does not touch options.
	 */
	private function action_clear_transients() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bulk transient purge tool.
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_%' OR option_name LIKE '_site_transient_%'" );
		if ( is_multisite() ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bulk transient purge tool.
			$wpdb->query( "DELETE FROM {$wpdb->sitemeta} WHERE meta_key LIKE '_site_transient_%'" );
		}
		$this->set_notice( 'success', __( 'Transients cleared.', 'meyvora-speed' ) );
	}

	/**
	 * Reset plugin settings to defaults.
	 */
	private function action_reset_settings(): void {
		$this->options->reset();
		$this->set_notice( 'success', __( 'Settings reset to defaults.', 'meyvora-speed' ) );
	}

	private function action_flush_object_cache(): void {
		if ( wp_using_ext_object_cache() ) {
			wp_cache_flush();
			$this->set_notice( 'success', __( 'Object cache flushed.', 'meyvora-speed' ) );
		} else {
			$this->set_notice( 'error', __( 'No external object cache is active.', 'meyvora-speed' ) );
		}
	}

	private function action_optimize_database(): void {
		global $wpdb;
		$tables = array( $wpdb->posts, $wpdb->postmeta, $wpdb->options, $wpdb->usermeta, $wpdb->comments );
		$count  = 0;
		foreach ( $tables as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Database maintenance tool.
			$wpdb->query( "OPTIMIZE TABLE `{$table}`" );
			++$count;
		}
		$this->set_notice(
			'success',
			sprintf(
			/* translators: %d: number of tables optimized */
				__( 'Database optimized: %d tables processed.', 'meyvora-speed' ),
				$count
			)
		);
	}

	/**
	 * Bulk convert JPEG/PNG attachments to WebP (latest 100).
	 */
	private function action_convert_all_webp(): void {
		$args        = array(
			'post_type'      => 'attachment',
			'post_mime_type' => array( 'image/jpeg', 'image/png' ),
			'posts_per_page' => 100,
			'post_status'    => 'inherit',
		);
		$attachments = get_posts( $args );

		require_once MEYVORA_SPEED_PATH . 'modules/class-webp-converter.php';
		$converter = new Meyvora_Speed_WebP_Converter( $this->options );

		$files_ok        = 0;
		$attachments_any = 0;
		foreach ( $attachments as $attachment ) {
			$n = $converter->convert_attachment_files( (int) $attachment->ID );
			if ( $n > 0 ) {
				$files_ok += $n;
				++$attachments_any;
			}
		}

		if ( $files_ok <= 0 ) {
			$this->set_notice(
				'error',
				__( 'No WebP files were created. Enable GD with WebP (imagewebp) or Imagick with WEBP support, ensure uploads are writable, and confirm JPEG/PNG files exist on disk.', 'meyvora-speed' )
			);
			return;
		}

		$this->set_notice(
			'success',
			sprintf(
				/* translators: 1: number of image files with .webp, 2: number of media items processed */
				__( 'WebP conversion complete: %1$d image file(s) now have a .webp copy across %2$d attachment(s). Run again for the next batch.', 'meyvora-speed' ),
				$files_ok,
				$attachments_any
			)
		);
	}

	/**
	 * Store admin notice for next request.
	 *
	 * @param string $type 'success' or 'error'.
	 * @param string $message Message text.
	 */
	private function set_notice( $type, $message ) {
		set_transient(
			self::NOTICE_TRANSIENT,
			array(
				'type'    => $type,
				'message' => $message,
			),
			45
		);
	}

	/**
	 * Redirect to Tools tab to avoid resubmit.
	 */
	private function redirect_tools() {
		$url = add_query_arg(
			array(
				'page' => Meyvora_Speed_Admin::MENU_SLUG,
				'tab'  => 'tools',
			),
			admin_url( 'admin.php' )
		);
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Get and delete stored notice (for display).
	 *
	 * @return array{type: string, message: string}|null
	 */
	public static function get_notice() {
		$data = get_transient( self::NOTICE_TRANSIENT );
		if ( $data && is_array( $data ) && isset( $data['type'], $data['message'] ) ) {
			delete_transient( self::NOTICE_TRANSIENT );
			return $data;
		}
		return null;
	}

	/**
	 * AJAX: object cache status (Redis/Memcached drop-in).
	 *
	 * @return void
	 */
	public function ajax_object_cache_status(): void {
		check_ajax_referer( MEYVORA_SPEED_NONCE_ACTION, 'nonce' );

		if ( ! meyvora_speed_current_user_can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'meyvora-speed' ) ), 403 );
		}

		require_once MEYVORA_SPEED_PATH . 'modules/class-object-cache-manager.php';
		wp_send_json_success( Meyvora_Speed_Object_Cache_Manager::get_status() );
	}

	/**
	 * AJAX: flush object cache when our drop-in is active.
	 *
	 * @return void
	 */
	public function ajax_flush_object_cache_meyvora(): void {
		check_ajax_referer( MEYVORA_SPEED_NONCE_ACTION, 'nonce' );

		if ( ! meyvora_speed_current_user_can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'meyvora-speed' ) ), 403 );
		}

		require_once MEYVORA_SPEED_PATH . 'modules/class-object-cache-manager.php';
		$path = WP_CONTENT_DIR . '/object-cache.php';
		if ( ! file_exists( $path ) ) {
			wp_send_json_error( array( 'message' => __( 'No object cache drop-in found.', 'meyvora-speed' ) ), 400 );
		}
		$c = @file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( false === $c || false === strpos( $c, Meyvora_Speed_Object_Cache_Manager::DROPIN_MARKER ) ) {
			wp_send_json_error( array( 'message' => __( 'Object cache drop-in is not managed by Meyvora Speed.', 'meyvora-speed' ) ), 400 );
		}

		if ( function_exists( 'wp_cache_flush' ) ) {
			wp_cache_flush();
		}

		wp_send_json_success( array( 'flushed' => true ) );
	}

	/**
	 * AJAX: purge generated local Google Fonts CSS cache (font files are kept).
	 *
	 * @return void
	 */
	public function ajax_purge_font_cache(): void {
		check_ajax_referer( MEYVORA_SPEED_NONCE_ACTION, 'nonce' );

		if ( ! meyvora_speed_current_user_can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'meyvora-speed' ) ), 403 );
		}

		require_once MEYVORA_SPEED_PATH . 'modules/class-google-fonts-local.php';
		$count = Meyvora_Speed_Google_Fonts_Local::purge_font_cache();

		wp_send_json_success( array( 'deleted' => $count ) );
	}

	/**
	 * AJAX: list self-hosted .woff2 files under wp-content/fonts/meyvora/.
	 *
	 * @return void
	 */
	public function ajax_list_local_fonts(): void {
		check_ajax_referer( MEYVORA_SPEED_NONCE_ACTION, 'nonce' );

		if ( ! meyvora_speed_current_user_can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'meyvora-speed' ) ), 403 );
		}

		require_once MEYVORA_SPEED_PATH . 'modules/class-google-fonts-local.php';
		wp_send_json_success( Meyvora_Speed_Google_Fonts_Local::get_cached_fonts_list() );
	}

	/**
	 * AJAX: export plugin settings as JSON (secrets stripped).
	 *
	 * @return void
	 */
	public function ajax_export_settings(): void {
		check_ajax_referer( MEYVORA_SPEED_NONCE_ACTION, 'nonce' );

		if ( ! meyvora_speed_current_user_can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'meyvora-speed' ) ), 403 );
		}

		if ( ! class_exists( 'Meyvora_Speed' ) ) {
			wp_send_json_error( array( 'message' => __( 'Plugin not loaded.', 'meyvora-speed' ) ), 500 );
		}

		$options = Meyvora_Speed::instance()->options()->get_all();
		unset( $options['cloudflare_api_token'], $options['pagespeed_api_key'], $options['object_cache_redis_password'] );

		$export = array(
			'plugin'      => 'meyvora-speed',
			'version'     => MEYVORA_SPEED_VERSION,
			'exported_at' => current_time( 'c' ),
			'settings'    => $options,
		);

		wp_send_json_success(
			array(
				'json'     => wp_json_encode( $export, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ),
				'filename' => 'meyvora-speed-settings-' . gmdate( 'Y-m-d' ) . '.json',
			)
		);
	}

	/**
	 * AJAX: import plugin settings from JSON.
	 *
	 * @return void
	 */
	public function ajax_import_settings(): void {
		check_ajax_referer( MEYVORA_SPEED_NONCE_ACTION, 'nonce' );

		if ( ! meyvora_speed_current_user_can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'meyvora-speed' ) ), 403 );
		}

		if ( ! class_exists( 'Meyvora_Speed' ) ) {
			wp_send_json_error( array( 'message' => __( 'Plugin not loaded.', 'meyvora-speed' ) ), 500 );
		}

		$json = isset( $_POST['json'] ) ? sanitize_textarea_field( wp_unslash( $_POST['json'] ) ) : '';
		$data = json_decode( $json, true );

		if ( ! is_array( $data ) || ! isset( $data['plugin'] ) || 'meyvora-speed' !== $data['plugin'] ) {
			wp_send_json_error( array( 'message' => __( 'Invalid settings file.', 'meyvora-speed' ) ), 400 );
		}

		$settings = isset( $data['settings'] ) && is_array( $data['settings'] ) ? $data['settings'] : array();
		unset( $settings['version'] );

		$merged = array_merge( Meyvora_Speed_Options::get_defaults(), $settings );
		$merged = Meyvora_Speed_Sanitizer::sanitize_options( $merged );

		Meyvora_Speed::instance()->options()->update_all( $merged );

		wp_send_json_success( array( 'message' => __( 'Settings imported successfully. Page will reload.', 'meyvora-speed' ) ) );
	}

	/**
	 * AJAX: run database cleanup once (manual).
	 *
	 * @return void
	 */
	public function ajax_run_db_cleanup(): void {
		check_ajax_referer( MEYVORA_SPEED_NONCE_ACTION, 'nonce' );

		if ( ! meyvora_speed_current_user_can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'meyvora-speed' ) ), 403 );
		}

		require_once MEYVORA_SPEED_PATH . 'includes/class-meyvora-speed-db-cleanup.php';

		Meyvora_Speed_DB_Cleanup::run_once();

		wp_send_json_success( array( 'results' => Meyvora_Speed_DB_Cleanup::get_last_results() ) );
	}

	/**
	 * AJAX: update cleanup schedule from Tools tab (frequency only).
	 *
	 * @return void
	 */
	/**
	 * AJAX: install advanced-cache.php drop-in and WP_CACHE (page cache).
	 *
	 * @return void
	 */
	public function ajax_install_cache_dropin(): void {
		check_ajax_referer( MEYVORA_SPEED_NONCE_ACTION, 'nonce' );

		if ( ! meyvora_speed_current_user_can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'meyvora-speed' ) ), 403 );
		}

		require_once MEYVORA_SPEED_PATH . 'includes/class-page-cache-config.php';
		$installed = Meyvora_Speed_Page_Cache_Config::install();

		if ( ! $installed ) {
			wp_send_json_error(
				array(
					'message' => __( 'Another advanced-cache.php drop-in is already installed. Meyvora Speed did not overwrite it.', 'meyvora-speed' ),
				),
				409
			);
		}

		wp_send_json_success(
			array(
				'installed' => true,
				'wp_cache'  => defined( 'WP_CACHE' ) && WP_CACHE,
			)
		);
	}

	public function ajax_save_db_cleanup_frequency(): void {
		check_ajax_referer( MEYVORA_SPEED_NONCE_ACTION, 'nonce' );

		if ( ! meyvora_speed_current_user_can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'meyvora-speed' ) ), 403 );
		}

		if ( ! class_exists( 'Meyvora_Speed' ) ) {
			wp_send_json_error( array( 'message' => __( 'Plugin not loaded.', 'meyvora-speed' ) ), 500 );
		}

		$freq = isset( $_POST['frequency'] ) ? sanitize_key( wp_unslash( $_POST['frequency'] ) ) : '';
		if ( ! in_array( $freq, array( 'daily', 'weekly', 'monthly' ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid schedule.', 'meyvora-speed' ) ), 400 );
		}

		$merged                         = Meyvora_Speed::instance()->options()->get_all();
		$merged['db_cleanup_frequency'] = $freq;
		$merged                         = Meyvora_Speed_Sanitizer::sanitize_options( $merged );
		Meyvora_Speed::instance()->options()->update_all( $merged );

		require_once MEYVORA_SPEED_PATH . 'includes/class-meyvora-speed-db-cleanup.php';
		Meyvora_Speed_DB_Cleanup::reschedule_from_saved_options();

		wp_send_json_success( array( 'frequency' => $merged['db_cleanup_frequency'] ) );
	}
}
