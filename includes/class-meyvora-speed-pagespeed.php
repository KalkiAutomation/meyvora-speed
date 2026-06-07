<?php
/**
 * Google PageSpeed Insights API (server-side only).
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Meyvora_Speed_PageSpeed
 */
class Meyvora_Speed_PageSpeed {

	public const API_URL = 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed';

	public const CACHE_TTL = HOUR_IN_SECONDS;

	public const RATE_LIMIT_TRANSIENT = 'meyvora_psi_rate_limited';

	/**
	 * @param string $url      Full URL to test.
	 * @param string $strategy mobile|desktop.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function fetch( string $url, string $strategy = 'mobile' ) {
		if ( get_transient( self::RATE_LIMIT_TRANSIENT ) ) {
			return new WP_Error(
				'psi_rate_limited',
				__( 'PageSpeed Insights quota is temporarily exhausted. Try again in about an hour or add an API key under Advanced.', 'meyvora-speed' )
			);
		}

		$strategy = in_array( $strategy, array( 'mobile', 'desktop' ), true ) ? $strategy : 'mobile';

		$args = array(
			'url'      => $url,
			'strategy' => $strategy,
			'category' => 'performance',
		);

		$settings = get_option( Meyvora_Speed_Options::OPTION_KEY, array() );
		if ( is_array( $settings ) && ! empty( $settings['pagespeed_api_key'] ) && is_string( $settings['pagespeed_api_key'] ) ) {
			$key = trim( $settings['pagespeed_api_key'] );
			if ( '' !== $key ) {
				$args['key'] = $key;
			}
		}

		$request_url = self::API_URL . '?' . http_build_query( $args, '', '&', PHP_QUERY_RFC3986 );

		$response = wp_remote_get(
			$request_url,
			array(
				'timeout'   => 30,
				'sslverify' => true,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = wp_remote_retrieve_body( $response );

		if ( 429 === (int) $code ) {
			set_transient( self::RATE_LIMIT_TRANSIENT, 1, self::CACHE_TTL );
			return new WP_Error(
				'psi_rate_limited',
				__( 'Too many requests to PageSpeed Insights. Please wait before trying again.', 'meyvora-speed' )
			);
		}

		if ( $code < 200 || $code >= 300 ) {
			$data = json_decode( $body, true );
			if ( is_array( $data ) && isset( $data['error'] ) && is_array( $data['error'] ) ) {
				$msg = isset( $data['error']['message'] ) ? (string) $data['error']['message'] : '';
				if ( false !== stripos( $msg, 'quota' ) || false !== stripos( $msg, 'rate' ) || false !== stripos( $msg, 'limit' ) ) {
					set_transient( self::RATE_LIMIT_TRANSIENT, 1, self::CACHE_TTL );
				}
				return new WP_Error(
					'psi_http_error',
					'' !== $msg ? $msg : __( 'PageSpeed API returned an error.', 'meyvora-speed' ),
					array( 'status' => $code )
				);
			}
			return new WP_Error(
				'psi_http_error',
				sprintf(
					/* translators: %d: HTTP status code */
					__( 'PageSpeed API request failed (HTTP %d).', 'meyvora-speed' ),
					(int) $code
				),
				array( 'status' => $code )
			);
		}

		$data = json_decode( $body, true );
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'psi_json', __( 'Invalid JSON from PageSpeed API.', 'meyvora-speed' ) );
		}

		if ( isset( $data['error'] ) && is_array( $data['error'] ) ) {
			$msg = isset( $data['error']['message'] ) ? (string) $data['error']['message'] : __( 'PageSpeed API error.', 'meyvora-speed' );
			if ( false !== stripos( $msg, 'quota' ) || false !== stripos( $msg, 'rate' ) || false !== stripos( $msg, 'limit' ) ) {
				set_transient( self::RATE_LIMIT_TRANSIENT, 1, self::CACHE_TTL );
			}
			return new WP_Error( 'psi_api_error', $msg );
		}

		$lh = $data['lighthouseResult'] ?? null;
		if ( ! is_array( $lh ) ) {
			return new WP_Error( 'psi_no_lighthouse', __( 'No Lighthouse data in API response.', 'meyvora-speed' ) );
		}

		$categories = $lh['categories'] ?? array();
		$perf       = is_array( $categories ) && isset( $categories['performance'] ) && is_array( $categories['performance'] )
			? $categories['performance']
			: array();
		$score_raw  = isset( $perf['score'] ) ? (float) $perf['score'] : 0.0;
		$score      = (int) round( $score_raw * 100 );

		$audits = isset( $lh['audits'] ) && is_array( $lh['audits'] ) ? $lh['audits'] : array();

		$get_display = static function ( array $audits, string $id ): string {
			if ( ! isset( $audits[ $id ] ) || ! is_array( $audits[ $id ] ) ) {
				return '—';
			}
			$v = $audits[ $id ]['displayValue'] ?? '';
			return is_string( $v ) && '' !== $v ? $v : '—';
		};

		return array(
			'score'       => $score,
			'lcp'         => $get_display( $audits, 'largest-contentful-paint' ),
			'fid'         => $get_display( $audits, 'total-blocking-time' ),
			'cls'         => $get_display( $audits, 'cumulative-layout-shift' ),
			'ttfb'        => $get_display( $audits, 'server-response-time' ),
			'speed_index' => $get_display( $audits, 'speed-index' ),
			'strategy'    => $strategy,
			'url'         => $url,
			'fetched_at'  => time(),
		);
	}

	/**
	 * @param string $url      URL.
	 * @param string $strategy Strategy.
	 * @return array<string, mixed>|null
	 */
	public static function get_cached( string $url, string $strategy ): ?array {
		$key = 'meyvora_psi_' . md5( $url . $strategy );
		$val = get_transient( $key );
		return is_array( $val ) ? $val : null;
	}

	/**
	 * @param string $url      URL.
	 * @param string $strategy Strategy.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function fetch_and_cache( string $url, string $strategy ) {
		$result = self::fetch( $url, $strategy );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$tkey = 'meyvora_psi_' . md5( $url . $strategy );
		set_transient( $tkey, $result, self::CACHE_TTL );
		return $result;
	}

	/**
	 * @param int $score 0–100.
	 * @return string poor|needs-improvement|good
	 */
	public static function get_score_class( int $score ): string {
		if ( $score < 50 ) {
			return 'poor';
		}
		if ( $score < 90 ) {
			return 'needs-improvement';
		}
		return 'good';
	}

	/**
	 * @param int $score 0–100.
	 * @return string Hex color.
	 */
	public static function get_score_color( int $score ): string {
		if ( $score < 50 ) {
			return '#E24B4A';
		}
		if ( $score < 90 ) {
			return '#EF9F27';
		}
		return '#639922';
	}

	/**
	 * Map score class to CSS modifier on widget.
	 *
	 * @param string $class poor|needs-improvement|good.
	 * @return string ms-psi-poor|ms-psi-needs-improvement|ms-psi-good
	 */
	public static function score_class_to_modifier( string $class ): string {
		switch ( $class ) {
			case 'poor':
				return 'ms-psi-poor';
			case 'needs-improvement':
				return 'ms-psi-needs-improvement';
			default:
				return 'ms-psi-good';
		}
	}

	/**
	 * Delete all meyvora_psi_* transients (and timeouts).
	 *
	 * @return int Approximate rows deleted.
	 */
	public static function clear_all_caches(): int {
		global $wpdb;

		$patterns = array(
			$wpdb->esc_like( '_transient_meyvora_psi_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_meyvora_psi_' ) . '%',
		);

		$total = 0;
		foreach ( $patterns as $like ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$total += (int) $wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
					$like
				)
			);
		}

		return $total;
	}
}
