<?php
/**
 * Critical CSS: inline above-the-fold CSS, defer non-critical stylesheets.
 * Fixes "Eliminate render-blocking resources" (CSS) in PageSpeed.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Meyvora_Speed_Critical_CSS implements Meyvora_Speed_Module_Interface {

	public function __construct( private Meyvora_Speed_Options $options ) {}

	public function init(): void {
		if ( is_admin() ) {
			return;
		}
		add_action( 'template_redirect', array( $this, 'late_boot' ), 1 );
	}

	/**
	 * Manual critical CSS runs only when auto-generator is off (it handles defer + inline otherwise).
	 *
	 * @return void
	 */
	public function late_boot(): void {
		if ( is_admin() ) {
			return;
		}
		$gen_file = MEYVORA_SPEED_PATH . 'modules/class-critical-css-generator.php';
		if ( is_readable( $gen_file ) ) {
			require_once $gen_file;
			if ( class_exists( 'Meyvora_Speed_Critical_CSS_Generator' ) && Meyvora_Speed_Critical_CSS_Generator::is_module_active( $this->options ) ) {
				return;
			}
		}
		$css = trim( (string) $this->options->get( 'critical_css_content', '' ) );
		if ( '' === $css ) {
			return;
		}
		add_action( 'wp_head', array( $this, 'inject_critical_css' ), 1 );
		add_action( 'template_redirect', array( $this, 'start_buffer' ), 4 );
	}

	public function inject_critical_css(): void {
		$css = trim( (string) $this->options->get( 'critical_css_content', '' ) );
		if ( '' === $css ) {
			return;
		}
		echo '<style id="meyvora-critical-css">' . esc_html( wp_strip_all_tags( $css ) ) . '</style>' . "\n";
	}

	public function start_buffer(): void {
		ob_start( array( $this, 'defer_stylesheets' ) );
	}

	public function defer_stylesheets( string $html ): string {
		if ( trim( $html ) === '' ) {
			return $html;
		}

		$deferred = array();

		$html = preg_replace_callback(
			'/<link([^>]+rel=["\']stylesheet["\'][^>]*)>/i',
			function ( array $m ) use ( &$deferred ): string {
				$attrs = $m[1];

				if ( strpos( $attrs, 'meyvora-critical-css' ) !== false ) {
					return $m[0];
				}
				if ( preg_match( '/media=["\']print["\']/', $attrs ) ) {
					return $m[0];
				}

				if ( ! preg_match( '/href=["\']([^"\']+)["\']/', $attrs, $hm ) ) {
					return $m[0];
				}

				$original = $m[0];

				$new_attrs = str_replace( 'rel="stylesheet"', 'rel="preload" as="style" onload="this.onload=null;this.rel=\'stylesheet\'"', $attrs );
				$new_attrs = str_replace( "rel='stylesheet'", "rel='preload' as='style' onload=\"this.onload=null;this.rel='stylesheet'\"", $new_attrs );

				$deferred[] = $original;
				return '<link' . $new_attrs . '>';
			},
			$html
		);

		if ( ! empty( $deferred ) ) {
			$noscript = '<noscript>' . implode( '', $deferred ) . '</noscript>';
			$html     = str_replace( '</head>', $noscript . '</head>', $html );
		}

		return $html;
	}
}
