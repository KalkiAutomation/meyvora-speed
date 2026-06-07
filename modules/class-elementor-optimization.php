<?php
/**
 * Elementor frontend optimizations.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Meyvora_Speed_Elementor_Optimization implements Meyvora_Speed_Module_Interface {

	public function __construct( private Meyvora_Speed_Options $options ) {}

	public function init(): void {
		if ( ! $this->is_elementor_active() ) {
			return;
		}
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_optimize' ), 999 );
	}

	public function maybe_optimize(): void {
		if ( $this->is_editor_or_preview() ) {
			return;
		}

		if ( $this->options->is_enabled( 'elementor_google_fonts' ) ) {
			wp_dequeue_style( 'elementor-google-fonts' );
			global $wp_styles;
			if ( isset( $wp_styles->registered ) ) {
				foreach ( $wp_styles->registered as $handle => $style ) {
					if ( isset( $style->src ) && strpos( $style->src, 'fonts.googleapis.com' ) !== false ) {
						wp_dequeue_style( $handle );
					}
				}
			}
		}

		if ( $this->options->is_enabled( 'elementor_font_awesome' ) ) {
			wp_dequeue_style( 'font-awesome' );
			wp_dequeue_style( 'elementor-icons' );
			wp_dequeue_style( 'elementor-icons-fa-solid' );
			wp_dequeue_style( 'elementor-icons-fa-regular' );
			wp_dequeue_style( 'elementor-icons-fa-brands' );
		}
	}

	private function is_elementor_active(): bool {
		return did_action( 'elementor/loaded' ) || defined( 'ELEMENTOR_VERSION' );
	}

	private function is_editor_or_preview(): bool {
		if ( ! class_exists( '\Elementor\Plugin' ) || ! isset( \Elementor\Plugin::$instance ) ) {
			return false;
		}
		$p = \Elementor\Plugin::$instance;
		if ( isset( $p->editor ) && is_callable( array( $p->editor, 'is_edit_mode' ) ) && $p->editor->is_edit_mode() ) {
			return true;
		}
		if ( isset( $p->preview ) && is_callable( array( $p->preview, 'is_preview_mode' ) ) && $p->preview->is_preview_mode() ) {
			return true;
		}
		return false;
	}
}
