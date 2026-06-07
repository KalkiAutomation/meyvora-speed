<?php
/**
 * Append font-display=swap to Google Fonts URLs to fix FOIT and improve CLS.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Meyvora_Speed_Local_Fonts implements Meyvora_Speed_Module_Interface {

	public function __construct( private Meyvora_Speed_Options $options ) {}

	public function init(): void {
		add_filter( 'style_loader_src', array( $this, 'add_display_swap' ), 10, 1 );
	}

	public function add_display_swap( string $src ): string {
		if ( ! $this->is_google_fonts_url( $src ) ) {
			return $src;
		}
		if ( false !== strpos( $src, 'display=' ) ) {
			return $src;
		}
		return add_query_arg( 'display', 'swap', $src );
	}

	private function is_google_fonts_url( string $src ): bool {
		return false !== strpos( $src, 'fonts.googleapis.com' )
			|| false !== strpos( $src, 'fonts.gstatic.com' );
	}
}
