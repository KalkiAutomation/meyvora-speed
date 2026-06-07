<?php
/**
 * Combine multiple Google Fonts requests into a single URL.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Meyvora_Speed_Combine_Google_Fonts implements Meyvora_Speed_Module_Interface {

	/** @var array<string, string> handle => src */
	private array $font_handles = array();

	public function __construct( private Meyvora_Speed_Options $options ) {}

	public function init(): void {
		add_action( 'wp_print_styles', array( $this, 'collect_fonts' ), 9999 );
	}

	public function collect_fonts(): void {
		global $wp_styles;
		if ( ! isset( $wp_styles->queue ) ) {
			return;
		}

		$families  = array();
		$to_remove = array();

		foreach ( $wp_styles->queue as $handle ) {
			if ( ! isset( $wp_styles->registered[ $handle ] ) ) {
				continue;
			}
			$src = $wp_styles->registered[ $handle ]->src;
			if ( ! is_string( $src ) ) {
				continue;
			}
			if ( strpos( $src, 'fonts.googleapis.com/css' ) === false ) {
				continue;
			}

			$query = wp_parse_url( $src, PHP_URL_QUERY );
			if ( ! $query ) {
				continue;
			}
			parse_str( $query, $params );
			if ( ! empty( $params['family'] ) ) {
				$families[]  = $params['family'];
				$to_remove[] = $handle;
			}
		}

		if ( count( $families ) < 2 ) {
			return;
		}

		foreach ( $to_remove as $h ) {
			wp_dequeue_style( $h );
			wp_deregister_style( $h );
		}

		$combined = 'https://fonts.googleapis.com/css?family=' . implode( '|', $families ) . '&display=swap';
		wp_enqueue_style( 'meyvora-combined-google-fonts', $combined, array(), MEYVORA_SPEED_VERSION );
	}
}
