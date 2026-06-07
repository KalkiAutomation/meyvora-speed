<?php
/**
 * Add async to non-critical JavaScript.
 * Excludes by handle, URL substring, or data-no-async attribute.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Meyvora_Speed_Async_Scripts implements Meyvora_Speed_Module_Interface {

	private const ALWAYS_EXCLUDE_HANDLES = array(
		'jquery',
		'jquery-core',
		'jquery-migrate',
	);

	/** @var array<int, string> */
	private array $exclude_handles = array();

	/** @var array<int, string> */
	private array $exclude_urls = array();

	public function __construct( private Meyvora_Speed_Options $options ) {}

	public function init(): void {
		$this->exclude_handles = $this->get_list( 'async_scripts_exclude' );
		$this->exclude_urls    = $this->get_list( 'async_scripts_exclude_urls' );
		add_filter( 'script_loader_tag', array( $this, 'add_async' ), 10, 3 );
	}

	public function add_async( string $tag, string $handle, string $src ): string {
		if ( is_admin() ) {
			return $tag;
		}
		if ( in_array( $handle, self::ALWAYS_EXCLUDE_HANDLES, true ) ) {
			return $tag;
		}
		if ( in_array( $handle, $this->exclude_handles, true ) ) {
			return $tag;
		}
		foreach ( $this->exclude_urls as $url ) {
			if ( '' !== $url && strpos( $src, $url ) !== false ) {
				return $tag;
			}
		}
		if ( strpos( $tag, ' src=' ) === false ) {
			return $tag;
		}
		if ( preg_match( '/\b(async|defer)\b/i', $tag ) ) {
			return $tag;
		}
		if ( strpos( $tag, 'data-no-async' ) !== false ) {
			return $tag;
		}
		return str_replace( '<script ', '<script async ', $tag );
	}

	/** @return array<int, string> */
	private function get_list( string $key ): array {
		$raw = $this->options->get( $key, '' );
		if ( ! is_string( $raw ) || '' === $raw ) {
			return array();
		}
		return array_values( array_filter( array_map( 'trim', preg_split( '/[\r\n]+/', $raw ) ) ) );
	}
}
