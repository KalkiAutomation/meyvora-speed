<?php
/**
 * Move enqueued scripts to footer.
 * Excludes by handle list and URL substring.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Meyvora_Speed_Move_Scripts_Footer implements Meyvora_Speed_Module_Interface {

	private const NEVER_MOVE = array(
		'jquery',
		'jquery-core',
		'jquery-migrate',
		'wp-embed',
	);

	public function __construct( private Meyvora_Speed_Options $options ) {}

	public function init(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'move_to_footer' ), 9999 );
	}

	public function move_to_footer(): void {
		global $wp_scripts;
		if ( ! isset( $wp_scripts->queue ) ) {
			return;
		}

		$exclude_raw = $this->options->get( 'move_scripts_footer_exclude', '' );
		$exclude     = array();
		if ( is_string( $exclude_raw ) && '' !== $exclude_raw ) {
			$exclude = array_values( array_filter( array_map( 'trim', preg_split( '/[\r\n]+/', $exclude_raw ) ) ) );
		}

		foreach ( $wp_scripts->queue as $handle ) {
			if ( in_array( $handle, self::NEVER_MOVE, true ) ) {
				continue;
			}
			if ( in_array( $handle, $exclude, true ) ) {
				continue;
			}
			if ( ! isset( $wp_scripts->registered[ $handle ] ) ) {
				continue;
			}
			$src          = isset( $wp_scripts->registered[ $handle ]->src ) ? $wp_scripts->registered[ $handle ]->src : '';
			$url_excluded = false;
			foreach ( $exclude as $ex ) {
				if ( strpos( $ex, '/' ) !== false && '' !== $src && strpos( $src, $ex ) !== false ) {
					$url_excluded = true;
					break;
				}
			}
			if ( $url_excluded ) {
				continue;
			}

			$wp_scripts->registered[ $handle ]->extra['group'] = 1;
			$wp_scripts->registered[ $handle ]->args           = 1;
		}
	}
}
