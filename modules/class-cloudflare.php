<?php
/**
 * Cloudflare API: edge cache purge on publish/update.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Meyvora_Speed_Cloudflare
 */
class Meyvora_Speed_Cloudflare implements Meyvora_Speed_Module_Interface {

	public const CRON_HOOK = 'meyvora_speed_cf_process_queue';

	public const TRANSIENT_QUEUE = 'meyvora_cf_url_queue';

	public const TRANSIENT_LAST_TS = 'meyvora_cf_last_purge_ts';

	public const TRANSIENT_LAST_RESULT = 'meyvora_cf_last_purge_result';

	public const RATE_LIMIT_SECONDS = 2;

	public const MAX_URLS_PER_REQUEST = 30;

	/**
	 * @var Meyvora_Speed_Options
	 */
	private Meyvora_Speed_Options $options;

	public function __construct( Meyvora_Speed_Options $options ) {
		$this->options = $options;
	}

	public function init(): void {
		if ( '' === $this->get_token() || '' === $this->get_zone_id() ) {
			add_action( 'admin_notices', array( $this, 'admin_notice_missing_credentials' ) );
			return;
		}

		add_action( 'save_post', array( $this, 'on_save_post' ), 20, 1 );
		add_action( 'switch_theme', array( $this, 'purge_all' ) );
		add_action( 'customize_save_after', array( $this, 'purge_all' ) );
		add_action( 'wp_update_nav_menu', array( $this, 'purge_all' ) );
	}

	/**
	 * @return void
	 */
	public function admin_notice_missing_credentials(): void {
		if ( ! current_user_can( MEYVORA_SPEED_CAPABILITY ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && isset( $screen->id ) && 'toplevel_page_meyvora-speed' !== $screen->id ) {
			return;
		}
		echo '<div class="notice notice-warning"><p>';
		echo esc_html__( 'Cloudflare Integration: add an API token and Zone ID to enable automatic cache purging.', 'meyvora-speed' );
		echo '</p></div>';
	}

	/**
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public function on_save_post( int $post_id ): void {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) ) {
			return;
		}
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post ) {
			return;
		}
		if ( ! is_post_type_viewable( $post->post_type ) ) {
			return;
		}
		if ( 'publish' !== $post->post_status ) {
			return;
		}

		$url = get_permalink( $post_id );
		if ( ! is_string( $url ) || '' === $url ) {
			return;
		}

		$urls = array( $url );

		if ( $this->options->get( 'cloudflare_purge_related', true ) ) {
			$urls[] = home_url( '/' );
			$arch   = get_post_type_archive_link( $post->post_type );
			if ( is_string( $arch ) && '' !== $arch ) {
				$urls[] = $arch;
			}
			$cats = get_the_category( $post_id );
			if ( is_array( $cats ) ) {
				foreach ( $cats as $cat ) {
					if ( $cat instanceof WP_Term ) {
						$link = get_category_link( $cat->term_id );
						if ( is_string( $link ) && '' !== $link ) {
							$urls[] = $link;
						}
					}
				}
			}
			$tags = get_the_tags( $post_id );
			if ( is_array( $tags ) ) {
				foreach ( $tags as $tag ) {
					if ( $tag instanceof WP_Term ) {
						$link = get_tag_link( $tag->term_id );
						if ( is_string( $link ) && '' !== $link ) {
							$urls[] = $link;
						}
					}
				}
			}
		}

		$this->purge_urls( array_values( array_unique( array_filter( $urls ) ) ) );
	}

	/**
	 * Purge specific URLs at Cloudflare (batched, rate-limited).
	 *
	 * @param array<int, string> $urls URLs.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function purge_urls( array $urls ) {
		$urls = $this->normalize_url_list( $urls );
		if ( empty( $urls ) ) {
			return new WP_Error( 'meyvora_cf_empty', __( 'No URLs to purge.', 'meyvora-speed' ) );
		}

		$queue = $this->get_queue();
		if ( $this->is_rate_limited() ) {
			$queue['urls'] = array_values( array_unique( array_merge( $queue['urls'], $urls ) ) );
			$this->save_queue( $queue );
			$this->schedule_queue_processing();
			$this->log_last_result(
				array(
					'success' => true,
					'queued'  => true,
					'count'   => count( $urls ),
					'time'    => time(),
				)
			);
			return array(
				'success' => true,
				'queued'  => true,
				'message' => __( 'URLs queued (rate limit).', 'meyvora-speed' ),
			);
		}

		$queue['urls'] = array_values( array_unique( array_merge( $queue['urls'], $urls ) ) );
		$this->save_queue( $queue );

		return $this->process_url_queue_now();
	}

	/**
	 * Purge entire zone cache.
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	public function purge_all() {
		if ( $this->is_rate_limited() ) {
			$queue              = $this->get_queue();
			$queue['purge_all'] = true;
			$this->save_queue( $queue );
			$this->schedule_queue_processing();
			$this->log_last_result(
				array(
					'success'   => true,
					'queued'    => true,
					'purge_all' => true,
					'time'      => time(),
				)
			);
			return array(
				'success' => true,
				'queued'  => true,
				'message' => __( 'Full purge queued (rate limit).', 'meyvora-speed' ),
			);
		}

		$result = $this->request_purge_everything();
		$this->mark_purge_time();
		if ( is_wp_error( $result ) ) {
			$this->log_last_result(
				array(
					'success' => false,
					'error'   => $result->get_error_message(),
					'time'    => time(),
				)
			);
			return $result;
		}
		$this->log_last_result(
			array(
				'success'          => true,
				'purge_everything' => true,
				'response'         => $result,
				'time'             => time(),
			)
		);
		return $result;
	}

	/**
	 * Cron: drain queued purges.
	 *
	 * @return void
	 */
	public function cron_process_queue(): void {
		$this->process_url_queue_now();
	}

	/**
	 * Process queued URLs / purge_all flag.
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	private function process_url_queue_now() {
		$queue = $this->get_queue();

		if ( ! empty( $queue['purge_all'] ) ) {
			if ( $this->is_rate_limited() ) {
				$this->schedule_queue_processing();
				return array(
					'success' => true,
					'queued'  => true,
				);
			}
			$r = $this->request_purge_everything();
			$this->mark_purge_time();
			if ( is_wp_error( $r ) ) {
				$this->log_last_result(
					array(
						'success' => false,
						'error'   => $r->get_error_message(),
						'time'    => time(),
					)
				);
				return $r;
			}
			$this->log_last_result(
				array(
					'success'          => true,
					'purge_everything' => true,
					'response'         => $r,
					'time'             => time(),
				)
			);
			$queue              = $this->get_queue();
			$queue['purge_all'] = false;
			$this->save_queue( $queue );
		}

		$queue = $this->get_queue();
		$urls  = $queue['urls'];
		if ( empty( $urls ) ) {
			return array( 'success' => true );
		}

		$last_response = null;
		while ( ! empty( $urls ) ) {
			if ( $this->is_rate_limited() ) {
				$queue['urls'] = $urls;
				$this->save_queue( $queue );
				$this->schedule_queue_processing();
				$this->log_last_result(
					array(
						'success' => true,
						'queued'  => true,
						'partial' => true,
						'time'    => time(),
					)
				);
				return array(
					'success' => true,
					'queued'  => true,
					'message' => __( 'Partial purge; remainder queued.', 'meyvora-speed' ),
				);
			}

			$chunk         = array_splice( $urls, 0, self::MAX_URLS_PER_REQUEST );
			$last_response = $this->request_purge_files( $chunk );
			$this->mark_purge_time();
			if ( is_wp_error( $last_response ) ) {
				$queue['urls'] = array_merge( $chunk, $urls );
				$this->save_queue( $queue );
				$this->log_last_result(
					array(
						'success' => false,
						'error'   => $last_response->get_error_message(),
						'time'    => time(),
					)
				);
				return $last_response;
			}
		}

		$queue['urls'] = array();
		$this->save_queue( $queue );

		if ( null !== $last_response ) {
			$this->log_last_result(
				array(
					'success'  => true,
					'response' => $last_response,
					'time'     => time(),
				)
			);
			return $last_response;
		}

		return array( 'success' => true );
	}

	/**
	 * @return bool
	 */
	private function is_rate_limited(): bool {
		$last = get_transient( self::TRANSIENT_LAST_TS );
		if ( false === $last ) {
			return false;
		}
		return ( microtime( true ) - (float) $last ) < self::RATE_LIMIT_SECONDS;
	}

	/**
	 * @return void
	 */
	private function mark_purge_time(): void {
		set_transient( self::TRANSIENT_LAST_TS, (string) microtime( true ), 120 );
	}

	/**
	 * @return array{urls: string[], purge_all: bool}
	 */
	private function get_queue(): array {
		$q = get_transient( self::TRANSIENT_QUEUE );
		if ( ! is_array( $q ) ) {
			return array(
				'urls'      => array(),
				'purge_all' => false,
			);
		}
		$q['urls']      = isset( $q['urls'] ) && is_array( $q['urls'] ) ? array_values( array_filter( array_map( 'strval', $q['urls'] ) ) ) : array();
		$q['purge_all'] = ! empty( $q['purge_all'] );

		return $q;
	}

	/**
	 * @param array{urls: string[], purge_all: bool} $queue Queue.
	 * @return void
	 */
	private function save_queue( array $queue ): void {
		set_transient( self::TRANSIENT_QUEUE, $queue, HOUR_IN_SECONDS );
	}

	/**
	 * @return void
	 */
	private function schedule_queue_processing(): void {
		if ( wp_next_scheduled( self::CRON_HOOK ) ) {
			return;
		}
		wp_schedule_single_event( time() + self::RATE_LIMIT_SECONDS, self::CRON_HOOK );
	}

	/**
	 * @param array<string, mixed> $data Data without secrets.
	 * @return void
	 */
	private function log_last_result( array $data ): void {
		set_transient( self::TRANSIENT_LAST_RESULT, $data, 5 * MINUTE_IN_SECONDS );
	}

	/**
	 * @param array<int, string> $urls URLs.
	 * @return array<int, string>
	 */
	private function normalize_url_list( array $urls ): array {
		$out = array();
		foreach ( $urls as $u ) {
			$u = esc_url_raw( (string) $u );
			if ( '' !== $u ) {
				$out[] = $u;
			}
		}

		return array_values( array_unique( $out ) );
	}

	/**
	 * @param array<int, string> $files URLs.
	 * @return array<string, mixed>|\WP_Error
	 */
	private function request_purge_files( array $files ) {
		$zone = $this->get_zone_id();
		$tok  = $this->get_token();
		$url  = sprintf( 'https://api.cloudflare.com/client/v4/zones/%s/purge_cache', rawurlencode( $zone ) );

		$response = wp_remote_post(
			$url,
			array(
				'timeout' => 10,
				'headers' => array(
					'Authorization' => 'Bearer ' . $tok,
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode( array( 'files' => array_values( $files ) ) ),
			)
		);

		return $this->parse_cf_response( $response );
	}

	/**
	 * @return array<string, mixed>|\WP_Error
	 */
	private function request_purge_everything() {
		$zone = $this->get_zone_id();
		$tok  = $this->get_token();
		$url  = sprintf( 'https://api.cloudflare.com/client/v4/zones/%s/purge_cache', rawurlencode( $zone ) );

		$response = wp_remote_post(
			$url,
			array(
				'timeout' => 10,
				'headers' => array(
					'Authorization' => 'Bearer ' . $tok,
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode( array( 'purge_everything' => true ) ),
			)
		);

		return $this->parse_cf_response( $response );
	}

	/**
	 * @param array|\WP_Error $response HTTP response.
	 * @return array<string, mixed>|\WP_Error
	 */
	private function parse_cf_response( $response ) {
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = wp_remote_retrieve_response_code( $response );
		$body = wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );
		if ( ! is_array( $data ) ) {
			return new WP_Error(
				'meyvora_cf_bad_json',
				__( 'Invalid response from Cloudflare.', 'meyvora-speed' ),
				array( 'status' => $code )
			);
		}
		if ( 200 !== (int) $code || empty( $data['success'] ) ) {
			$msg = '';
			if ( ! empty( $data['errors'] ) && is_array( $data['errors'] ) ) {
				$first = reset( $data['errors'] );
				if ( is_array( $first ) && isset( $first['message'] ) ) {
					$msg = (string) $first['message'];
				}
			}
			if ( '' === $msg ) {
				$msg = __( 'Cloudflare API error.', 'meyvora-speed' );
			}

			return new WP_Error(
				'meyvora_cf_api',
				$msg,
				array(
					'status' => $code,
					'body'   => $data,
				)
			);
		}

		return $data;
	}

	/**
	 * @param string $token   API token (plaintext).
	 * @param string $zone_id Zone ID.
	 * @return array{success: bool, zone_name: string|null, error: string|null}
	 */
	public static function test_connection( string $token, string $zone_id ): array {
		$token   = trim( $token );
		$zone_id = trim( $zone_id );
		if ( '' === $token || '' === $zone_id ) {
			return array(
				'success'   => false,
				'zone_name' => null,
				'error'     => __( 'Token and Zone ID are required.', 'meyvora-speed' ),
			);
		}

		$url = sprintf( 'https://api.cloudflare.com/client/v4/zones/%s', rawurlencode( $zone_id ) );

		$response = wp_remote_get(
			$url,
			array(
				'timeout' => 10,
				'headers' => array(
					'Authorization' => 'Bearer ' . $token,
					'Content-Type'  => 'application/json',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'success'   => false,
				'zone_name' => null,
				'error'     => $response->get_error_message(),
			);
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );
		if ( ! is_array( $data ) || empty( $data['success'] ) ) {
			$msg = __( 'Could not read zone.', 'meyvora-speed' );
			if ( is_array( $data ) && ! empty( $data['errors'][0]['message'] ) ) {
				$msg = (string) $data['errors'][0]['message'];
			}

			return array(
				'success'   => false,
				'zone_name' => null,
				'error'     => $msg,
			);
		}

		$name = null;
		if ( isset( $data['result']['name'] ) ) {
			$name = (string) $data['result']['name'];
		}

		return array(
			'success'   => true,
			'zone_name' => $name,
			'error'     => null,
		);
	}

	/**
	 * @param string $token   Token.
	 * @param string $zone_id Zone.
	 * @return string
	 */
	public static function get_zone_name( string $token, string $zone_id ): string {
		$r = self::test_connection( $token, $zone_id );
		if ( empty( $r['success'] ) || empty( $r['zone_name'] ) ) {
			return '';
		}

		return (string) $r['zone_name'];
	}

	/**
	 * @param string $plain Plaintext.
	 * @return string Encrypted blob for storage.
	 */
	public static function encrypt( string $plain ): string {
		if ( '' === $plain ) {
			return '';
		}
		if ( ! defined( 'AUTH_KEY' ) || '' === AUTH_KEY ) {
			return '';
		}
		if ( ! function_exists( 'openssl_encrypt' ) ) {
			return '';
		}
		$key = substr( hash( 'sha256', AUTH_KEY . 'meyvora_cf_token', true ), 0, 32 );
		$iv  = random_bytes( 16 );
		$enc = openssl_encrypt( $plain, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv );
		if ( false === $enc ) {
			return '';
		}

		return base64_encode( $iv . $enc );
	}

	/**
	 * @param string $stored Stored ciphertext.
	 * @return string Plaintext or empty.
	 */
	public static function decrypt( string $stored ): string {
		$stored = trim( $stored );
		if ( '' === $stored ) {
			return '';
		}
		if ( ! defined( 'AUTH_KEY' ) || '' === AUTH_KEY ) {
			return '';
		}
		if ( ! function_exists( 'openssl_decrypt' ) ) {
			return '';
		}
		$raw = base64_decode( $stored, true );
		if ( false === $raw || strlen( $raw ) < 17 ) {
			return '';
		}
		$iv  = substr( $raw, 0, 16 );
		$enc = substr( $raw, 16 );
		$key = substr( hash( 'sha256', AUTH_KEY . 'meyvora_cf_token', true ), 0, 32 );
		$dec = openssl_decrypt( $enc, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv );

		return is_string( $dec ) ? $dec : '';
	}

	/**
	 * @return string
	 */
	private function get_token(): string {
		$raw = trim( (string) $this->options->get( 'cloudflare_api_token', '' ) );

		return self::decrypt( $raw );
	}

	/**
	 * @return string
	 */
	private function get_zone_id(): string {
		return trim( (string) $this->options->get( 'cloudflare_zone_id', '' ) );
	}
}
