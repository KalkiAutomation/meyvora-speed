<?php
/**
 * Warm page cache by crawling sitemap URLs in WP-Cron batches.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Meyvora_Speed_Cache_Preloader
 */
class Meyvora_Speed_Cache_Preloader implements Meyvora_Speed_Module_Interface {

	public const TRANSIENT_QUEUE = 'meyvora_preload_queue';
	public const TRANSIENT_INDEX = 'meyvora_preload_index';
	public const TRANSIENT_LOCK  = 'meyvora_preload_lock';

	public const OPTION_LAST_RUN = 'meyvora_preload_last_run';

	public const CRON_HOOK_START = 'meyvora_preload_start';
	public const CRON_HOOK_BATCH = 'meyvora_preload_batch';

	public const LOCK_TTL = 7200;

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
		add_filter( 'cron_schedules', array( $this, 'register_custom_schedule' ) );
		add_action( 'wp_loaded', array( $this, 'maybe_hook_publish_events' ), 20 );
		add_action( self::CRON_HOOK_START, array( __CLASS__, 'handle_cron_start' ) );
		add_action( self::CRON_HOOK_BATCH, array( __CLASS__, 'handle_cron_batch' ) );
	}

	/**
	 * Register non-standard interval for WP-Cron display/scheduling.
	 *
	 * @param array<string, array<string, mixed>> $schedules Schedules.
	 * @return array<string, array<string, mixed>>
	 */
	public function register_custom_schedule( array $schedules ): array {
		$key = (string) $this->options->get( 'preload_interval', 'hourly' );
		$std = array( 'hourly', 'twicedaily', 'daily', 'weekly' );
		if ( in_array( $key, $std, true ) ) {
			return $schedules;
		}
		$schedules['meyvora_hourly_custom'] = array(
			'interval' => 3600,
			'display'  => __( 'Meyvora (custom hourly)', 'meyvora-speed' ),
		);
		return $schedules;
	}

	/**
	 * @return void
	 */
	public function maybe_hook_publish_events(): void {
		if ( ! $this->options->is_enabled( 'page_cache' ) || ! (bool) $this->options->get( 'preload_on_publish', true ) ) {
			return;
		}
		add_action( 'save_post', array( $this, 'on_save_post' ), 999, 1 );
		add_action( 'deleted_post', array( $this, 'schedule_immediate_preload' ), 999, 0 );
		add_action( 'switch_theme', array( $this, 'schedule_immediate_preload' ), 999, 0 );
	}

	/**
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public function on_save_post( $post_id ): void {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) ) {
			return;
		}
		$this->schedule_immediate_preload();
	}

	/**
	 * Purge cache and schedule full preload after a short delay.
	 *
	 * @return void
	 */
	public function schedule_immediate_preload(): void {
		if ( ! $this->should_run_preloader() || ! $this->can_preload_request() ) {
			return;
		}
		require_once MEYVORA_SPEED_PATH . 'modules/class-page-cache.php';
		Meyvora_Speed_Page_Cache::purge_all();

		wp_clear_scheduled_hook( self::CRON_HOOK_START );
		wp_schedule_single_event( time() + 60, self::CRON_HOOK_START );
	}

	/**
	 * Cron callback: begin preload run.
	 *
	 * @return void
	 */
	public static function handle_cron_start(): void {
		if ( ! class_exists( 'Meyvora_Speed' ) ) {
			return;
		}
		$preloader = new self( Meyvora_Speed::instance()->options() );
		$preloader->start_preload();
	}

	/**
	 * Cron callback: process one batch.
	 *
	 * @return void
	 */
	public static function handle_cron_batch(): void {
		if ( ! class_exists( 'Meyvora_Speed' ) ) {
			return;
		}
		$preloader = new self( Meyvora_Speed::instance()->options() );
		$preloader->preload_batch();
	}

	/**
	 * Build queue and schedule first batch.
	 *
	 * @param array<int, string>|null $urls Optional precomputed list (avoids duplicate sitemap work).
	 * @return void
	 */
	public function start_preload( ?array $urls = null ): void {
		if ( ! $this->should_run_preloader() || ! $this->can_preload_request() ) {
			return;
		}

		if ( get_transient( self::TRANSIENT_LOCK ) ) {
			return;
		}

		set_transient( self::TRANSIENT_LOCK, 1, self::LOCK_TTL );

		wp_clear_scheduled_hook( self::CRON_HOOK_BATCH );

		if ( null === $urls ) {
			$urls = $this->get_all_urls();
		}
		$urls = array_values( array_unique( array_filter( $urls ) ) );

		set_transient( self::TRANSIENT_QUEUE, $urls, self::LOCK_TTL );
		set_transient( self::TRANSIENT_INDEX, 0, self::LOCK_TTL );

		wp_schedule_single_event( time(), self::CRON_HOOK_BATCH );
	}

	/**
	 * Process up to N URLs, then reschedule or finish.
	 *
	 * @return void
	 */
	public function preload_batch(): void {
		if ( ! $this->should_run_preloader() || ! $this->can_preload_request() ) {
			$this->clear_preload_state();
			return;
		}

		$limit_bytes = ini_get( 'memory_limit' );
		if ( is_string( $limit_bytes ) && '' !== $limit_bytes && function_exists( 'wp_convert_hr_to_bytes' ) ) {
			$max = wp_convert_hr_to_bytes( $limit_bytes );
			if ( $max > 0 && memory_get_usage() > $max * 0.8 ) {
				wp_schedule_single_event( time() + 60, self::CRON_HOOK_BATCH );
				return;
			}
		}

		$queue = get_transient( self::TRANSIENT_QUEUE );
		if ( ! is_array( $queue ) ) {
			$this->clear_preload_state();
			return;
		}

		$index = (int) get_transient( self::TRANSIENT_INDEX );
		$batch = (int) $this->options->get( 'preload_batch_size', 5 );
		$batch = max( 1, min( 50, $batch ) );

		$total = count( $queue );
		$slice = array_slice( $queue, $index, $batch );

		foreach ( $slice as $url ) {
			if ( ! $this->can_preload_request() ) {
				break;
			}
			$this->preload_url( (string) $url );
		}

		$index += count( $slice );

		if ( $index >= $total ) {
			update_option( self::OPTION_LAST_RUN, time(), false );
			$this->clear_preload_state();
			return;
		}

		set_transient( self::TRANSIENT_INDEX, $index, self::LOCK_TTL );
		wp_schedule_single_event( time() + 2, self::CRON_HOOK_BATCH );
	}

	/**
	 * @return void
	 */
	public function clear_preload_state(): void {
		delete_transient( self::TRANSIENT_QUEUE );
		delete_transient( self::TRANSIENT_INDEX );
		delete_transient( self::TRANSIENT_LOCK );
	}

	/**
	 * Page cache + cache preload module enabled.
	 *
	 * @return bool
	 */
	public function should_run_preloader(): bool {
		return $this->options->is_enabled( 'page_cache' ) && $this->options->is_enabled( 'cache_preload' );
	}

	/**
	 * Respect WP_DEBUG unless override is on.
	 *
	 * @return bool
	 */
	private function can_preload_request(): bool {
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return true;
		}
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG && ! (bool) $this->options->get( 'preload_debug_override', false ) ) {
			return false;
		}
		return true;
	}

	/**
	 * @param string $url URL.
	 * @return bool
	 */
	public function preload_url( string $url ): bool {
		if ( ! $this->can_preload_request() ) {
			return false;
		}
		$url = esc_url_raw( $url );
		if ( '' === $url ) {
			return false;
		}

		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => 10,
				'blocking'    => true,
				'user-agent'  => 'MeyvoraSpeedPreloader/1.0',
				'sslverify'   => false,
				'redirection' => 3,
			)
		);

		return ! is_wp_error( $response );
	}

	/**
	 * Collect URLs from core sitemap, SEO plugins, or fallback queries.
	 *
	 * @return array<int, string>
	 */
	public function get_all_urls(): array {
		$max = (int) $this->options->get( 'preload_max_urls', 500 );
		$max = max( 1, min( 5000, $max ) );

		$urls   = array();
		$urls[] = home_url( '/' );

		if ( function_exists( 'get_sitemap_url' ) ) {
			$core = get_sitemap_url( 'posts' );
			if ( is_string( $core ) && '' !== $core ) {
				$urls = array_merge( $urls, $this->urls_from_sitemap_url( $core ) );
			}
		}

		$urls = array_merge( $urls, $this->urls_from_sitemap_url( home_url( '/wp-sitemap.xml' ) ) );

		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		if ( is_plugin_active( 'wordpress-seo/wp-seo.php' ) ) {
			$urls = array_merge( $urls, $this->urls_from_sitemap_url( home_url( '/sitemap_index.xml' ) ) );
		}
		if (
			is_plugin_active( 'seo-by-rank-math/rank-math.php' )
			|| is_plugin_active( 'rank-math/rank-math.php' )
		) {
			$urls = array_merge( $urls, $this->urls_from_sitemap_url( home_url( '/sitemap_index.xml' ) ) );
		}
		if ( is_plugin_active( 'all-in-one-seo-pack/all_in_one_seo_pack.php' ) || is_plugin_active( 'all-in-one-seo-pack-pro/all_in_one_seo_pack.php' ) ) {
			$urls = array_merge( $urls, $this->urls_from_sitemap_url( home_url( '/sitemap.xml' ) ) );
		}

		$urls = array_values( array_unique( array_filter( $urls ) ) );

		if ( count( $urls ) < 2 ) {
			$urls = array_merge( $urls, $this->get_fallback_urls() );
			$urls = array_values( array_unique( array_filter( $urls ) ) );
		}

		return array_slice( $urls, 0, $max );
	}

	/**
	 * @param string $entry_url Sitemap or index URL.
	 * @param int    $depth Recursion guard.
	 * @return array<int, string>
	 */
	private function urls_from_sitemap_url( string $entry_url, int $depth = 0 ): array {
		$out = array();
		if ( $depth > 6 ) {
			return $out;
		}
		$body = $this->http_get_body( $entry_url );
		if ( '' === $body ) {
			return $out;
		}

		if ( function_exists( 'simplexml_load_string' ) ) {
			libxml_use_internal_errors( true );
			$xml = simplexml_load_string( $body );
			libxml_clear_errors();
			if ( $xml ) {
				$locs = $xml->xpath( '//*[local-name()="loc"]' );
				if ( is_array( $locs ) ) {
					foreach ( $locs as $node ) {
						$loc = trim( (string) $node );
						if ( '' === $loc ) {
							continue;
						}
						$loc = esc_url_raw( $loc );
						if ( $this->is_sitemap_xml_url( $loc ) ) {
							$out = array_merge( $out, $this->urls_from_sitemap_url( $loc, $depth + 1 ) );
						} else {
							$out[] = $loc;
						}
					}
					return $out;
				}
			}
		}

		$locs = $this->parse_sitemap_locs( $body );
		foreach ( $locs as $loc ) {
			$loc = esc_url_raw( trim( $loc ) );
			if ( '' === $loc ) {
				continue;
			}
			if ( $this->is_sitemap_xml_url( $loc ) ) {
				$out = array_merge( $out, $this->urls_from_sitemap_url( $loc, $depth + 1 ) );
			} else {
				$out[] = $loc;
			}
		}

		return $out;
	}

	/**
	 * @param string $url URL.
	 * @return bool
	 */
	private function is_sitemap_xml_url( string $url ): bool {
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );

		return (bool) preg_match( '#\.xml$#i', $path );
	}

	/**
	 * @param string $xml Raw XML.
	 * @return array<int, string>
	 */
	private function parse_sitemap_locs( string $xml ): array {
		if ( ! preg_match_all( '#<loc>\s*([^<]+)\s*</loc>#i', $xml, $m ) ) {
			return array();
		}
		return array_map( 'trim', $m[1] );
	}

	/**
	 * @param string $url URL.
	 * @return string
	 */
	private function http_get_body( string $url ): string {
		if ( ! $this->can_preload_request() ) {
			return '';
		}
		$r = wp_remote_get(
			esc_url_raw( $url ),
			array(
				'timeout'     => 15,
				'blocking'    => true,
				'sslverify'   => false,
				'redirection' => 2,
				'user-agent'  => 'MeyvoraSpeedPreloader/1.0',
			)
		);
		if ( is_wp_error( $r ) ) {
			return '';
		}
		$code = wp_remote_retrieve_response_code( $r );
		if ( $code < 200 || $code >= 400 ) {
			return '';
		}
		$body = wp_remote_retrieve_body( $r );

		return is_string( $body ) ? $body : '';
	}

	/**
	 * Posts and public term archive links.
	 *
	 * @return array<int, string>
	 */
	private function get_fallback_urls(): array {
		$urls = array();

		$post_types = get_post_types( array( 'public' => true ), 'names' );
		foreach ( $post_types as $pt ) {
			if ( in_array( $pt, array( 'attachment' ), true ) ) {
				continue;
			}
			$ids = get_posts(
				array(
					'post_type'              => $pt,
					'post_status'            => 'publish',
					'posts_per_page'         => 200,
					'fields'                 => 'ids',
					'no_found_rows'          => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
				)
			);
			foreach ( $ids as $id ) {
				$link = get_permalink( (int) $id );
				if ( is_string( $link ) && '' !== $link ) {
					$urls[] = $link;
				}
			}
		}

		$taxes = get_taxonomies( array( 'public' => true ), 'names' );
		foreach ( $taxes as $tax ) {
			$terms = get_terms(
				array(
					'taxonomy'   => $tax,
					'hide_empty' => true,
					'number'     => 100,
				)
			);
			if ( is_wp_error( $terms ) || ! is_array( $terms ) ) {
				continue;
			}
			foreach ( $terms as $term ) {
				if ( ! isset( $term->term_id ) ) {
					continue;
				}
				$link = get_term_link( (int) $term->term_id, $tax );
				if ( ! is_wp_error( $link ) && is_string( $link ) ) {
					$urls[] = $link;
				}
			}
		}

		return $urls;
	}

	/**
	 * Status for Tools / AJAX.
	 *
	 * @return array<string, mixed>
	 */
	public function get_status(): array {
		$queue = get_transient( self::TRANSIENT_QUEUE );
		$index = (int) get_transient( self::TRANSIENT_INDEX );
		$size  = is_array( $queue ) ? count( $queue ) : 0;
		$left  = max( 0, $size - $index );

		$batch   = max( 1, (int) $this->options->get( 'preload_batch_size', 5 ) );
		$batches = $batch > 0 ? (int) ceil( $left / $batch ) : 0;
		$eta     = time() + ( $batches * 2 );

		$last = get_option( self::OPTION_LAST_RUN, 0 );

		return array(
			'queue_size'              => $size,
			'current_index'           => $index,
			'urls_remaining'          => $left,
			'last_run'                => is_numeric( $last ) ? (int) $last : 0,
			'estimated_completion_ts' => $size > 0 && $left > 0 ? $eta : null,
			'locked'                  => (bool) get_transient( self::TRANSIENT_LOCK ),
		);
	}

	/**
	 * Entry point for Tools AJAX: single get_all_urls pass, then queue + cron.
	 *
	 * @return array{estimated_urls: int, started: bool}
	 */
	public static function run_ajax_start_preload(): array {
		if ( ! class_exists( 'Meyvora_Speed' ) ) {
			return array(
				'estimated_urls' => 0,
				'started'        => false,
			);
		}
		$opts      = Meyvora_Speed::instance()->options();
		$preloader = new self( $opts );
		if ( ! $preloader->should_run_preloader() || ! $preloader->can_preload_request() ) {
			return array(
				'estimated_urls' => 0,
				'started'        => false,
			);
		}
		$urls = $preloader->get_all_urls();
		$preloader->start_preload( $urls );

		return array(
			'estimated_urls' => count( $urls ),
			'started'        => true,
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function get_status_static(): array {
		if ( ! class_exists( 'Meyvora_Speed' ) ) {
			return array();
		}
		$preloader = new self( Meyvora_Speed::instance()->options() );

		return $preloader->get_status();
	}
}
