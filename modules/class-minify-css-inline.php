<?php
/**
 * Minify inline <style> blocks in HTML output.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Meyvora_Speed_Minify_CSS_Inline implements Meyvora_Speed_Module_Interface {

	public function __construct( private Meyvora_Speed_Options $options ) {}

	public function init(): void {
		add_action( 'wp_head', array( $this, 'start_buffer' ), -999 );
		add_action( 'wp_head', array( $this, 'end_buffer' ), 999 );
	}

	public function start_buffer(): void {
		ob_start();
	}

	public function end_buffer(): void {
		$html = ob_get_clean();
		if ( false === $html ) {
			return;
		}
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Buffered head output with minified inline CSS preserved.
		echo $this->minify_style_blocks( $html );
	}

	public function minify_style_blocks( string $html ): string {
		return preg_replace_callback(
			'#<style([^>]*)>([\s\S]*?)</style>#i',
			function ( $m ) {
				$css = $m[2];
				// Remove comments
				$css = preg_replace( '#/\*[\s\S]*?\*/#', '', $css );
				// Collapse whitespace
				$css = preg_replace( '/\s+/', ' ', $css );
				// Remove spaces around : ; { } , > ~
				$css = preg_replace( '/\s*([:;{},>~])\s*/', '$1', $css );
				return '<style' . $m[1] . '>' . trim( $css ) . '</style>';
			},
			$html
		);
	}
}
