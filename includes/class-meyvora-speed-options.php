<?php
/**
 * Options helper: defaults, get/set, activation. All values pass through sanitization.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Meyvora_Speed_Options
 */
class Meyvora_Speed_Options {

	const OPTION_KEY = 'meyvora_speed_settings';

	/**
	 * Network-wide defaults (merged before per-site options; subsites override).
	 */
	const NETWORK_OPTION_KEY = 'meyvora_speed_network_settings';

	/** @var array<string, mixed>|null Memory cache for get_all(). */
	private ?array $cache = null;

	/**
	 * Default values for all settings. Used on activation and as fallback.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_defaults() {
		return array(
			'version'                            => '1.0.0',
			// General
			'disable_emojis'                     => false,
			'disable_embeds'                     => false,
			'remove_head_junk'                   => false,
			'disable_xmlrpc'                     => false,
			'login_optimization'                 => false,
			'remove_query_strings'               => false,
			'dns_prefetch_enabled'               => false,
			'dns_prefetch_urls'                  => '',
			'dns_preconnect_urls'                => '',
			'lazy_load_images'                   => false,
			'defer_scripts'                      => false,
			'defer_scripts_exclude'              => '',
			'preload_lcp'                        => false,
			'preload_urls'                       => '',
			'cache_control'                      => false,
			'cache_control_ttl'                  => 3600,
			'server_compression'                 => false,
			'server_compression_nginx_snippet'   => '',
			'server_compression_manual_htaccess' => '',
			'google_fonts_display_swap'          => false,
			'google_fonts_local'                 => false,
			'woocommerce_optimization'           => false,
			'woo_disable_cart_fragments'         => false,
			'elementor_optimization'             => false,
			'elementor_google_fonts'             => false,
			'elementor_font_awesome'             => false,
			'heartbeat_control'                  => false,
			'heartbeat_admin'                    => true,
			'heartbeat_editor'                   => true,
			'heartbeat_frontend'                 => false,
			'heartbeat_interval'                 => 60,
			'limit_revisions'                    => false,
			'revisions_limit'                    => 5,

			// HTML
			'minify_html'                        => false,

			// CSS
			'minify_css_inline'                  => false,
			'combine_google_fonts'               => false,
			'remove_unused_css_admin_bar'        => false,

			// JavaScript
			'move_scripts_footer'                => false,
			'async_scripts'                      => false,

			// Images
			'add_missing_dimensions'             => false,
			'disable_wp_block_styles'            => false,

			// Media
			'disable_self_pingback'              => false,
			'remove_dashicons_frontend'          => false,
			'disable_rss_feeds'                  => false,

			// Database
			'disable_auto_drafts'                => false,
			'cleanup_auto_drafts'                => false,
			'cleanup_spam_comments'              => false,
			'db_cleanup_enabled'                 => false,
			'db_cleanup_frequency'               => 'weekly',

			// Security
			'disable_file_editor'                => false,
			'disable_user_enum'                  => false,
			'hide_wp_version'                    => false,

			// WebP & image compression
			'webp_conversion'                    => false,
			'webp_serve_existing'                => true,
			'webp_quality'                       => 82,
			'webp_convert_on_upload'             => true,
			'webp_exclude_urls'                  => '',
			'webp_avif_enabled'                  => false,

			'image_compression'                  => false,
			'image_compression_quality'          => 82,
			'image_compression_mode'             => 'lossy',
			'image_strip_exif'                   => true,
			'image_compression_use_imagick'      => true,

			// Lazy load
			'lazy_load_iframes'                  => false,
			'lazy_load_videos'                   => false,
			'lazy_load_exclude_classes'          => '',
			'lazy_load_exclude_urls'             => '',
			'lazy_load_exclude_attrs'            => 'data-no-lazy',
			'lazy_load_placeholder'              => false,

			// Defer & async exclusions
			'defer_scripts_exclude_urls'         => '',
			'async_scripts_exclude'              => '',
			'async_scripts_exclude_urls'         => '',

			// CSS exclusions
			'minify_css_exclude'                 => '',
			'remove_css_exclude'                 => '',

			// Move scripts to footer — exclusions
			'move_scripts_footer_exclude'        => '',

			// Critical CSS
			'critical_css'                       => false,
			'critical_css_content'               => '',
			'critical_css_auto'                  => false,

			'critical_css_generator'             => false,
			'critical_css_safelist'              => '',
			'critical_css_cache_ttl'             => 604800,

			// Third-party origins
			'preconnect_origins'                 => '',

			// Delay JS
			'delay_js'                           => false,
			'delay_js_scripts'                   => '',
			'delay_js_exclude'                   => '',
			'delay_js_mode'                      => 'specific',
			'delay_js_timeout'                   => 5000,

			// Page cache
			'page_cache'                         => false,
			'page_cache_ttl'                     => 3600,
			'page_cache_exclude_urls'            => '',
			'page_cache_mobile_separate'         => false,
			'page_cache_user_roles'              => false,

			'rest_api_cache'                     => false,
			'rest_cache_ttl'                     => 300,
			'rest_cache_exclude_routes'          => '/wp/v2/users',

			'object_cache_manager'               => false,
			'object_cache_type'                  => 'redis',
			'object_cache_redis_host'            => '127.0.0.1',
			'object_cache_redis_port'            => 6379,
			'object_cache_redis_password'        => '',
			'object_cache_redis_db'              => 0,

			'cache_preload'                      => false,
			'preload_on_publish'                 => true,
			'preload_batch_size'                 => 5,
			'preload_max_urls'                   => 500,
			'preload_interval'                   => 'hourly',
			'preload_debug_override'             => false,

			// CDN
			'cdn_rewrite'                        => false,
			'cdn_url'                            => '',
			'cdn_included_extensions'            => 'css,js,png,jpg,jpeg,gif,webp,avif,svg,woff,woff2,ttf,eot,ico',
			'cdn_exclude_paths'                  => '/wp-content/plugins/meyvora-speed/',

			'cloudflare'                         => false,
			'cloudflare_api_token'               => '',
			'cloudflare_zone_id'                 => '',
			'cloudflare_purge_related'           => true,

			// Minify & combine assets
			'minify_css_files'                   => false,
			'combine_css'                        => false,
			'combine_css_exclude'                => '',
			'minify_js_files'                    => false,
			'minify_js_exclude'                  => 'jquery,jquery-core,jquery-migrate',
			'combine_js'                         => false,
			'combine_js_exclude'                 => 'jquery,jquery-core,jquery-migrate',

			// Remove unused CSS (RUCSS)
			'remove_unused_css'                  => false,
			'rucss_safelist'                     => '',
			'rucss_exclude_urls'                 => '',
			'rucss_logged_in'                    => false,

			// Dashboard — PageSpeed / Core Web Vitals
			'pagespeed_api_key'                  => '',
			'pagespeed_track_url'                => '',
		);
	}

	/**
	 * Single option after merge with defaults and sanitization (for activation hooks).
	 *
	 * @param string $key Option key.
	 * @param mixed  $default Fallback.
	 * @return mixed
	 */
	public static function get_saved_option( string $key, $default = null ) {
		$saved = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		$merged = array_merge( self::get_defaults(), $saved );
		$merged = Meyvora_Speed_Sanitizer::sanitize_options( $merged );
		if ( array_key_exists( $key, $merged ) ) {
			return $merged[ $key ];
		}
		return $default;
	}

	/**
	 * Runs on plugin activation. Saves defaults or merged+sanitized options.
	 */
	public static function activate(): void {
		$existing = get_option( self::OPTION_KEY, false );
		if ( false === $existing || ! is_array( $existing ) ) {
			update_option( self::OPTION_KEY, self::get_defaults(), true );
		} else {
			$merged = array_merge( self::get_defaults(), $existing );
			$merged = Meyvora_Speed_Sanitizer::sanitize_options( $merged );
			update_option( self::OPTION_KEY, $merged, true );
		}
		update_option( 'meyvora_speed_version', MEYVORA_SPEED_VERSION, true );
	}

	/**
	 * Get the full options array (merged with defaults, sanitized). Cached per request.
	 *
	 * @return array<string, mixed>
	 */
	public function get_all(): array {
		if ( null !== $this->cache ) {
			return $this->cache;
		}
		$defaults = self::get_defaults();
		$saved    = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		$network_layer = array();
		if ( function_exists( 'is_multisite' ) && is_multisite() ) {
			$raw_net = get_site_option( self::NETWORK_OPTION_KEY, array() );
			if ( is_array( $raw_net ) ) {
				$network_layer = $raw_net;
			}
		}

		$merged = array_merge( $defaults, $network_layer, $saved );

		// CDN URL: use network default when the site never set a non-empty value.
		if ( function_exists( 'is_multisite' ) && is_multisite() && isset( $network_layer['cdn_url'] ) && is_string( $network_layer['cdn_url'] ) && '' !== $network_layer['cdn_url'] ) {
			if ( ! isset( $saved['cdn_url'] ) || '' === $saved['cdn_url'] ) {
				$merged['cdn_url'] = $network_layer['cdn_url'];
			}
		}

		$this->cache = Meyvora_Speed_Sanitizer::sanitize_options( $merged );
		return $this->cache;
	}

	/**
	 * Get a single option value with default fallback.
	 *
	 * @param string $key Option key.
	 * @param mixed  $default Optional default if key missing.
	 * @return mixed
	 */
	public function get( $key, $default = null ) {
		$all = $this->get_all();
		if ( array_key_exists( $key, $all ) ) {
			return $all[ $key ];
		}
		return $default;
	}

	/**
	 * Check if a boolean option is enabled.
	 *
	 * @param string $key Option key.
	 * @return bool
	 */
	public function is_enabled( $key ): bool {
		return (bool) $this->get( $key, false );
	}

	/**
	 * Update all options. Input is sanitized. Clears cache.
	 *
	 * @param array<string, mixed> $options New options (merged with defaults and sanitized).
	 * @return bool
	 */
	public function update_all( array $options ): bool {
		$sanitized   = Meyvora_Speed_Sanitizer::sanitize_options( $options );
		$this->cache = null;
		return update_option( self::OPTION_KEY, $sanitized, true );
	}

	/**
	 * Reset options to defaults. Clears cache.
	 *
	 * @return bool
	 */
	public function reset(): bool {
		$this->cache = null;
		return update_option( self::OPTION_KEY, self::get_defaults(), true );
	}
}
