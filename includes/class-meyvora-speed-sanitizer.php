<?php
/**
 * Central sanitization for plugin options. Used on save and activation merge.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Meyvora_Speed_Sanitizer
 */
class Meyvora_Speed_Sanitizer {

	/**
	 * Sanitize a single option value by key.
	 *
	 * @param string $key   Option key.
	 * @param mixed  $value Raw value.
	 * @return mixed Sanitized value.
	 */
	public static function sanitize( $key, $value ) {
		$callbacks = self::get_sanitize_callbacks();
		if ( isset( $callbacks[ $key ] ) && is_callable( $callbacks[ $key ] ) ) {
			return call_user_func( $callbacks[ $key ], $value );
		}
		if ( is_bool( $value ) ) {
			return (bool) $value;
		}
		if ( is_string( $value ) ) {
			return sanitize_text_field( $value );
		}
		if ( is_array( $value ) ) {
			return array_map( 'sanitize_text_field', $value );
		}
		return $value;
	}

	/**
	 * Sanitize full options array (e.g. after form submit or activation merge).
	 *
	 * @param array<string, mixed> $raw Raw options.
	 * @return array<string, mixed>
	 */
	public static function sanitize_options( array $raw ): array {
		$defaults = Meyvora_Speed_Options::get_defaults();
		$out      = array();
		foreach ( $defaults as $key => $default_value ) {
			if ( ! array_key_exists( $key, $raw ) ) {
				$out[ $key ] = $default_value;
				continue;
			}
			$out[ $key ] = self::sanitize( $key, $raw[ $key ] );
		}
		$out['version'] = MEYVORA_SPEED_VERSION;
		return $out;
	}

	/**
	 * Map of option key => sanitize callback. Used for modular field registration.
	 *
	 * @return array<string, callable>
	 */
	public static function get_sanitize_callbacks(): array {
		return array(
			'version'                            => function ( $v ) {
				return is_string( $v ) ? sanitize_text_field( $v ) : MEYVORA_SPEED_VERSION;
			},
			'disable_emojis'                     => 'rest_sanitize_boolean',
			'disable_embeds'                     => 'rest_sanitize_boolean',
			'remove_head_junk'                   => 'rest_sanitize_boolean',
			'disable_xmlrpc'                     => 'rest_sanitize_boolean',
			'login_optimization'                 => 'rest_sanitize_boolean',
			'remove_query_strings'               => 'rest_sanitize_boolean',
			'dns_prefetch_enabled'               => 'rest_sanitize_boolean',
			'dns_prefetch_urls'                  => function ( $v ) {
				return is_string( $v ) ? sanitize_textarea_field( $v ) : '';
			},
			'dns_preconnect_urls'                => function ( $v ) {
				return is_string( $v ) ? sanitize_textarea_field( $v ) : '';
			},
			'lazy_load_images'                   => 'rest_sanitize_boolean',
			'defer_scripts'                      => 'rest_sanitize_boolean',
			'defer_scripts_exclude'              => function ( $v ) {
				return is_string( $v ) ? sanitize_textarea_field( $v ) : '';
			},
			'preload_lcp'                        => 'rest_sanitize_boolean',
			'preload_urls'                       => function ( $v ) {
				return is_string( $v ) ? sanitize_textarea_field( $v ) : '';
			},
			'cache_control'                      => 'rest_sanitize_boolean',
			'cache_control_ttl'                  => function ( $v ) {
				return max( 60, min( 86400, absint( $v ) ) );
			},
			'server_compression'                 => 'rest_sanitize_boolean',
			'server_compression_nginx_snippet'   => function ( $v ) {
				return is_string( $v ) ? sanitize_textarea_field( $v ) : '';
			},
			'server_compression_manual_htaccess' => function ( $v ) {
				return is_string( $v ) ? sanitize_textarea_field( $v ) : '';
			},
			'google_fonts_display_swap'          => 'rest_sanitize_boolean',
			'google_fonts_local'                 => 'rest_sanitize_boolean',
			'woocommerce_optimization'           => 'rest_sanitize_boolean',
			'woo_disable_cart_fragments'         => 'rest_sanitize_boolean',
			'elementor_optimization'             => 'rest_sanitize_boolean',
			'elementor_google_fonts'             => 'rest_sanitize_boolean',
			'elementor_font_awesome'             => 'rest_sanitize_boolean',
			'heartbeat_control'                  => 'rest_sanitize_boolean',
			'heartbeat_admin'                    => 'rest_sanitize_boolean',
			'heartbeat_editor'                   => 'rest_sanitize_boolean',
			'heartbeat_frontend'                 => 'rest_sanitize_boolean',
			'heartbeat_interval'                 => function ( $v ) {
				return max( 15, min( 300, absint( $v ) ) );
			},
			'limit_revisions'                    => 'rest_sanitize_boolean',
			'revisions_limit'                    => function ( $v ) {
				return max( 0, min( 50, absint( $v ) ) );
			},

			'minify_html'                        => 'rest_sanitize_boolean',
			'minify_css_inline'                  => 'rest_sanitize_boolean',
			'combine_google_fonts'               => 'rest_sanitize_boolean',
			'remove_unused_css_admin_bar'        => 'rest_sanitize_boolean',
			'move_scripts_footer'                => 'rest_sanitize_boolean',
			'async_scripts'                      => 'rest_sanitize_boolean',
			'add_missing_dimensions'             => 'rest_sanitize_boolean',
			'disable_wp_block_styles'            => 'rest_sanitize_boolean',
			'disable_self_pingback'              => 'rest_sanitize_boolean',
			'remove_dashicons_frontend'          => 'rest_sanitize_boolean',
			'disable_rss_feeds'                  => 'rest_sanitize_boolean',
			'disable_auto_drafts'                => 'rest_sanitize_boolean',
			'cleanup_auto_drafts'                => 'rest_sanitize_boolean',
			'cleanup_spam_comments'              => 'rest_sanitize_boolean',
			'db_cleanup_enabled'                 => 'rest_sanitize_boolean',
			'db_cleanup_frequency'               => function ( $v ) {
				$v = is_string( $v ) ? $v : '';
				return in_array( $v, array( 'daily', 'weekly', 'monthly' ), true ) ? $v : 'weekly';
			},
			'disable_file_editor'                => 'rest_sanitize_boolean',
			'disable_user_enum'                  => 'rest_sanitize_boolean',
			'hide_wp_version'                    => 'rest_sanitize_boolean',

			'webp_conversion'                    => 'rest_sanitize_boolean',
			'webp_serve_existing'                => 'rest_sanitize_boolean',
			'webp_quality'                       => function ( $v ) {
				return max( 1, min( 100, absint( $v ) ) );
			},
			'webp_convert_on_upload'             => 'rest_sanitize_boolean',
			'webp_exclude_urls'                  => function ( $v ) {
				return is_string( $v ) ? sanitize_textarea_field( $v ) : '';
			},
			'webp_avif_enabled'                  => 'rest_sanitize_boolean',

			'image_compression'                  => 'rest_sanitize_boolean',
			'image_compression_quality'          => function ( $v ) {
				return max( 60, min( 100, absint( $v ) ) );
			},
			'image_compression_mode'             => function ( $v ) {
				$v = is_string( $v ) ? $v : '';
				return in_array( $v, array( 'lossless', 'lossy' ), true ) ? $v : 'lossy';
			},
			'image_strip_exif'                   => 'rest_sanitize_boolean',
			'image_compression_use_imagick'      => 'rest_sanitize_boolean',

			'lazy_load_iframes'                  => 'rest_sanitize_boolean',
			'lazy_load_videos'                   => 'rest_sanitize_boolean',
			'lazy_load_exclude_classes'          => function ( $v ) {
				return is_string( $v ) ? sanitize_textarea_field( $v ) : '';
			},
			'lazy_load_exclude_urls'             => function ( $v ) {
				return is_string( $v ) ? sanitize_textarea_field( $v ) : '';
			},
			'lazy_load_exclude_attrs'            => function ( $v ) {
				return is_string( $v ) ? sanitize_text_field( $v ) : 'data-no-lazy';
			},
			'lazy_load_placeholder'              => 'rest_sanitize_boolean',
			'defer_scripts_exclude_urls'         => function ( $v ) {
				return is_string( $v ) ? sanitize_textarea_field( $v ) : '';
			},
			'async_scripts_exclude'              => function ( $v ) {
				return is_string( $v ) ? sanitize_textarea_field( $v ) : '';
			},
			'async_scripts_exclude_urls'         => function ( $v ) {
				return is_string( $v ) ? sanitize_textarea_field( $v ) : '';
			},
			'minify_css_exclude'                 => function ( $v ) {
				return is_string( $v ) ? sanitize_textarea_field( $v ) : '';
			},
			'remove_css_exclude'                 => function ( $v ) {
				return is_string( $v ) ? sanitize_textarea_field( $v ) : '';
			},
			'move_scripts_footer_exclude'        => function ( $v ) {
				return is_string( $v ) ? sanitize_textarea_field( $v ) : '';
			},
			'critical_css'                       => 'rest_sanitize_boolean',
			'critical_css_content'               => function ( $v ) {
				return is_string( $v ) ? wp_strip_all_tags( $v ) : '';
			},
			'critical_css_auto'                  => 'rest_sanitize_boolean',

			'critical_css_generator'             => 'rest_sanitize_boolean',
			'critical_css_safelist'              => function ( $v ) {
				return is_string( $v ) ? sanitize_textarea_field( $v ) : '';
			},
			'critical_css_cache_ttl'             => function ( $v ) {
				return max( 3600, min( 31536000, absint( $v ) ) );
			},
			'preconnect_origins'                 => function ( $v ) {
				return is_string( $v ) ? sanitize_textarea_field( $v ) : '';
			},
			'delay_js'                           => 'rest_sanitize_boolean',
			'delay_js_scripts'                   => function ( $v ) {
				return is_string( $v ) ? sanitize_textarea_field( $v ) : '';
			},
			'delay_js_exclude'                   => function ( $v ) {
				return is_string( $v ) ? sanitize_textarea_field( $v ) : '';
			},
			'delay_js_mode'                      => function ( $v ) {
				return in_array( $v, array( 'specific', 'all' ), true ) ? $v : 'specific';
			},
			'delay_js_timeout'                   => function ( $v ) {
				return max( 0, min( 15000, absint( $v ) ) );
			},

			'page_cache'                         => 'rest_sanitize_boolean',
			'page_cache_ttl'                     => function ( $v ) {
				return max( 60, min( 86400, absint( $v ) ) );
			},
			'page_cache_exclude_urls'            => function ( $v ) {
				return is_string( $v ) ? sanitize_textarea_field( $v ) : '';
			},
			'page_cache_mobile_separate'         => 'rest_sanitize_boolean',
			'page_cache_user_roles'              => 'rest_sanitize_boolean',

			'rest_api_cache'                     => 'rest_sanitize_boolean',
			'rest_cache_ttl'                     => function ( $v ) {
				return max( 30, min( 86400, absint( $v ) ) );
			},
			'rest_cache_exclude_routes'          => function ( $v ) {
				return is_string( $v ) ? sanitize_textarea_field( $v ) : '';
			},

			'object_cache_manager'               => 'rest_sanitize_boolean',
			'object_cache_type'                  => function ( $v ) {
				return in_array( $v, array( 'redis', 'memcached' ), true ) ? $v : 'redis';
			},
			'object_cache_redis_host'            => function ( $v ) {
				return is_string( $v ) ? sanitize_text_field( $v ) : '127.0.0.1';
			},
			'object_cache_redis_port'            => function ( $v ) {
				return max( 1, min( 65535, absint( $v ) ) );
			},
			'object_cache_redis_password'        => function ( $v ) {
				return is_string( $v ) ? sanitize_text_field( $v ) : '';
			},
			'object_cache_redis_db'              => function ( $v ) {
				return max( 0, min( 15, absint( $v ) ) );
			},

			'cache_preload'                      => 'rest_sanitize_boolean',
			'preload_on_publish'                 => 'rest_sanitize_boolean',
			'preload_batch_size'                 => function ( $v ) {
				return max( 1, min( 50, absint( $v ) ) );
			},
			'preload_max_urls'                   => function ( $v ) {
				return max( 1, min( 5000, absint( $v ) ) );
			},
			'preload_interval'                   => function ( $v ) {
				$v = is_string( $v ) ? $v : 'hourly';
				$allowed = array( 'hourly', 'twicedaily', 'daily', 'weekly', 'meyvora_hourly_custom' );
				return in_array( $v, $allowed, true ) ? $v : 'hourly';
			},
			'preload_debug_override'             => 'rest_sanitize_boolean',

			'cdn_rewrite'                        => 'rest_sanitize_boolean',
			'cdn_url'                            => function ( $v ) {
				if ( ! is_string( $v ) ) {
					return '';
				}
				$v = rtrim( $v, '/' );
				if ( '' === $v ) {
					return '';
				}
				if ( ! str_contains( $v, '://' ) ) {
					$v = 'https://' . ltrim( $v, '/' );
				}

				return esc_url_raw( $v );
			},
			'cdn_included_extensions'            => function ( $v ) {
				return is_string( $v ) ? sanitize_text_field( $v ) : '';
			},
			'cdn_exclude_paths'                  => function ( $v ) {
				return is_string( $v ) ? sanitize_textarea_field( $v ) : '';
			},

			'cloudflare'                         => 'rest_sanitize_boolean',
			'cloudflare_api_token'               => function ( $v ) {
				$v = is_string( $v ) ? trim( $v ) : '';
				if ( '' === $v ) {
					$prev = get_option( Meyvora_Speed_Options::OPTION_KEY, array() );
					return isset( $prev['cloudflare_api_token'] ) && is_string( $prev['cloudflare_api_token'] )
						? $prev['cloudflare_api_token']
						: '';
				}
				if ( ! class_exists( 'Meyvora_Speed_Cloudflare' ) ) {
					require_once MEYVORA_SPEED_PATH . 'modules/class-cloudflare.php';
				}
				$enc = Meyvora_Speed_Cloudflare::encrypt( sanitize_text_field( $v ) );
				if ( '' === $enc ) {
					$prev = get_option( Meyvora_Speed_Options::OPTION_KEY, array() );
					return isset( $prev['cloudflare_api_token'] ) && is_string( $prev['cloudflare_api_token'] )
						? $prev['cloudflare_api_token']
						: '';
				}

				return $enc;
			},
			'cloudflare_zone_id'                 => function ( $v ) {
				return is_string( $v ) ? sanitize_text_field( trim( $v ) ) : '';
			},
			'cloudflare_purge_related'           => 'rest_sanitize_boolean',

			'minify_css_files'                   => 'rest_sanitize_boolean',
			'combine_css'                        => 'rest_sanitize_boolean',
			'combine_css_exclude'                => function ( $v ) {
				return is_string( $v ) ? sanitize_textarea_field( $v ) : '';
			},
			'minify_js_files'                    => 'rest_sanitize_boolean',
			'combine_js'                         => 'rest_sanitize_boolean',
			'minify_js_exclude'                  => function ( $v ) {
				return is_string( $v ) ? sanitize_text_field( $v ) : '';
			},
			'combine_js_exclude'                 => function ( $v ) {
				return is_string( $v ) ? sanitize_textarea_field( $v ) : '';
			},

			'remove_unused_css'                  => 'rest_sanitize_boolean',
			'rucss_safelist'                     => function ( $v ) {
				return is_string( $v ) ? sanitize_textarea_field( $v ) : '';
			},
			'rucss_exclude_urls'                 => function ( $v ) {
				return is_string( $v ) ? sanitize_textarea_field( $v ) : '';
			},
			'rucss_logged_in'                    => 'rest_sanitize_boolean',

			'pagespeed_api_key'                  => function ( $v ) {
				return is_string( $v ) ? sanitize_text_field( $v ) : '';
			},
			'pagespeed_track_url'                => function ( $v ) {
				if ( ! is_string( $v ) || '' === trim( $v ) ) {
					return '';
				}
				return esc_url_raw( $v );
			},
		);
	}
}
