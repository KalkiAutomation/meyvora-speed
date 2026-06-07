<?php
/**
 * REST API response caching — cache JSON responses to disk for anonymous GET requests.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Meyvora_Speed_REST_API_Cache implements Meyvora_Speed_Module_Interface {

	public function __construct( private Meyvora_Speed_Options $options ) {}

	public function init(): void {
		if ( is_admin() ) {
			return;
		}
		add_filter( 'rest_pre_serve_request', array( $this, 'maybe_serve_cached' ), 5, 4 );
		add_filter( 'rest_post_dispatch', array( $this, 'maybe_cache_response' ), 99, 3 );
		add_action( 'save_post', array( $this, 'on_save_post' ), 20 );
		add_action( 'deleted_post', array( $this, 'purge_all_static' ) );
	}

	public function maybe_serve_cached( bool $served, \WP_HTTP_Response $result, \WP_REST_Request $request, \WP_REST_Server $server ): bool {
		if ( $served ) {
			return true;
		}
		if ( 'GET' !== $request->get_method() ) {
			return false;
		}
		if ( is_user_logged_in() ) {
			return false;
		}
		if ( $this->is_route_excluded( $request->get_route() ) ) {
			return false;
		}
		$file = $this->cache_file_for_request( $request );
		if ( '' === $file || ! is_file( $file ) ) {
			return false;
		}
		$ttl = (int) $this->options->get( 'rest_cache_ttl', 300 );
		if ( $ttl < 1 ) {
			$ttl = 300;
		}
		if ( ( time() - (int) @filemtime( $file ) ) > $ttl ) {
			return false;
		}
		$body = @file_get_contents( $file ); // phpcs:ignore
		if ( false === $body || '' === $body ) {
			return false;
		}
		if ( ! headers_sent() ) {
			header( 'Content-Type: application/json; charset=UTF-8' );
			header( 'X-Cache: HIT' );
		}
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		return true;
	}

	public function maybe_cache_response( \WP_REST_Response $response, \WP_REST_Server $server, \WP_REST_Request $request ): \WP_REST_Response {
		if ( 'GET' !== $request->get_method() ) {
			return $response;
		}
		if ( is_user_logged_in() ) {
			return $response;
		}
		if ( 200 !== $response->get_status() ) {
			return $response;
		}
		if ( $this->is_route_excluded( $request->get_route() ) ) {
			return $response;
		}
		$file = $this->cache_file_for_request( $request );
		if ( '' === $file ) {
			return $response;
		}
		if ( ! is_file( $file ) ) {
			$json = wp_json_encode( $response->get_data() );
			if ( false !== $json ) {
				Meyvora_Speed_Cache_Storage::ensure_subdir( 'rest-api' );
				Meyvora_Speed_Cache_Storage::put_contents( $file, $json );
			}
		}
		if ( ! headers_sent() ) {
			header( 'X-Cache: MISS' );
		}
		return $response;
	}

	public function on_save_post( int $post_id ): void {
		$post = get_post( $post_id );
		if ( $post instanceof \WP_Post && 'publish' === $post->post_status ) {
			self::purge_all_static();
		}
	}

	private function cache_file_for_request( \WP_REST_Request $request ): string {
		$dir = Meyvora_Speed_Cache_Storage::get_dir( 'rest-api' );
		if ( '' === $dir ) {
			return '';
		}
		$dir = trailingslashit( $dir );
		$key = md5( $request->get_route() . serialize( $request->get_query_params() ) );
		return $dir . substr( $key, 0, 2 ) . '/' . $key . '.json';
	}

	private function is_route_excluded( string $route ): bool {
		$raw = (string) $this->options->get( 'rest_cache_exclude_routes', '/wp/v2/users' );
		if ( '' === trim( $raw ) ) {
			return false;
		}
		foreach ( preg_split( '/[\r\n]+/', $raw ) as $line ) {
			$line = trim( $line );
			if ( '' !== $line && false !== strpos( $route, $line ) ) {
				return true;
			}
		}
		return false;
	}

	public static function purge_all_static(): int {
		$dir   = Meyvora_Speed_Cache_Storage::get_dir( 'rest-api' );
		$count = 0;
		if ( '' === $dir || ! is_dir( $dir ) ) {
			return 0;
		}
		$iter = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS )
		);
		foreach ( $iter as $file ) {
			if ( $file->isFile() && false !== strpos( $file->getFilename(), '.json' ) ) {
				if ( @unlink( $file->getPathname() ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
					++$count;
				}
			}
		}
		return $count;
	}

	public static function get_cache_count(): int {
		$dir   = Meyvora_Speed_Cache_Storage::get_dir( 'rest-api' );
		$count = 0;
		if ( ! is_dir( $dir ) ) {
			return 0;
		}
		$iter = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS )
		);
		foreach ( $iter as $file ) {
			if ( $file->isFile() && str_ends_with( $file->getFilename(), '.json' ) ) {
				++$count;
			}
		}
		return $count;
	}

	public static function get_cache_size(): string {
		$dir   = Meyvora_Speed_Cache_Storage::get_dir( 'rest-api' );
		$bytes = 0;
		if ( ! is_dir( $dir ) ) {
			return size_format( 0 );
		}
		$iter = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS )
		);
		foreach ( $iter as $file ) {
			if ( $file->isFile() ) {
				$bytes += $file->getSize();
			}
		}
		return size_format( $bytes, 1 );
	}
}
