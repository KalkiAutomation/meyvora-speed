<?php
/**
 * WooCommerce performance optimizations.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Meyvora_Speed_WooCommerce_Optimization implements Meyvora_Speed_Module_Interface {

	public function __construct( private Meyvora_Speed_Options $options ) {}

	public function init(): void {
		if ( ! $this->is_woocommerce_active() ) {
			return;
		}
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_optimize' ), 99 );
	}

	public function maybe_optimize(): void {
		$is_woo = $this->is_woo_page();

		if ( $this->options->is_enabled( 'woocommerce_optimization' ) && ! $is_woo ) {
			wp_dequeue_style( 'woocommerce-general' );
			wp_dequeue_style( 'woocommerce-layout' );
			wp_dequeue_style( 'woocommerce-smallscreen' );
		}

		if ( $this->options->is_enabled( 'woo_disable_cart_fragments' ) && ! $is_woo ) {
			if ( ! is_active_widget( false, false, 'woocommerce_widget_cart', true ) ) {
				wp_dequeue_script( 'wc-cart-fragments' );
			}
		}
	}

	private function is_woocommerce_active(): bool {
		return function_exists( 'WC' ) && defined( 'WOOCOMMERCE_VERSION' );
	}

	private function is_woo_page(): bool {
		if ( is_cart() || is_checkout() || is_account_page() ) {
			return true;
		}
		if ( is_product() || is_shop() || is_product_category() || is_product_tag() ) {
			return true;
		}
		if ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url() ) {
			return true;
		}
		if ( function_exists( 'is_product_taxonomy' ) && is_product_taxonomy() ) {
			return true;
		}
		return false;
	}
}
