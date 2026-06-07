<?php
/**
 * Control WordPress Heartbeat: slow or disable per context. Uses late hooks for reliability.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Meyvora_Speed_Heartbeat_Control implements Meyvora_Speed_Module_Interface {

	public function __construct( private Meyvora_Speed_Options $options ) {}

	public function init(): void {
		add_filter( 'heartbeat_settings', array( $this, 'maybe_slow_heartbeat' ), 10, 2 );

		if ( is_admin() ) {
			add_action( 'admin_enqueue_scripts', array( $this, 'maybe_disable_heartbeat_admin' ), 100 );
		} else {
			add_action( 'wp_enqueue_scripts', array( $this, 'maybe_slow_or_disable_heartbeat_frontend' ), 100 );
		}
	}

	/**
	 * In admin: disable Heartbeat if user chose to (admin or editor). Runs after script is registered.
	 */
	public function maybe_disable_heartbeat_admin(): void {
		$disable_admin  = ! $this->options->get( 'heartbeat_admin', true );
		$disable_editor = ! $this->options->get( 'heartbeat_editor', true );

		if ( $disable_admin ) {
			wp_deregister_script( 'heartbeat' );
			return;
		}
		if ( $disable_editor && $this->is_editor_context() ) {
			wp_deregister_script( 'heartbeat' );
		}
	}

	/**
	 * On frontend: only slow interval (no full disable) for safety. Full disable can break plugins that expect heartbeat.
	 */
	public function maybe_slow_or_disable_heartbeat_frontend(): void {
		// No deregister on frontend in v1; heartbeat_settings filter handles slowing.
	}

	/**
	 * Slow Heartbeat interval on frontend when "Disable Heartbeat on frontend" is on. Safer than full disable.
	 *
	 * @param array  $settings  Heartbeat settings.
	 * @param string $screen_id Screen id.
	 * @return array
	 */
	public function maybe_slow_heartbeat( $settings, $screen_id ) {
		if ( ! is_array( $settings ) ) {
			return $settings;
		}
		if ( is_admin() ) {
			return $settings;
		}
		if ( ! $this->options->get( 'heartbeat_frontend', false ) ) {
			return $settings;
		}
		$interval             = (int) $this->options->get( 'heartbeat_interval', 60 );
		$settings['interval'] = max( 15, min( 300, $interval ) );
		return $settings;
	}

	/**
	 * True if block editor or Elementor editor context. Safe when screen not set.
	 *
	 * @return bool
	 */
	private function is_editor_context(): bool {
		if ( ! function_exists( 'get_current_screen' ) ) {
			return false;
		}
		$screen = get_current_screen();
		if ( ! $screen ) {
			return false;
		}
		if ( $screen->is_block_editor() ) {
			return true;
		}
		if ( 'elementor' === $screen->id ) {
			return true;
		}
		return false;
	}
}
