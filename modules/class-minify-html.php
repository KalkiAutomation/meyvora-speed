<?php
/**
 * Minify HTML output by removing unnecessary whitespace and comments.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Meyvora_Speed_Minify_HTML implements Meyvora_Speed_Module_Interface {

	public function __construct( private Meyvora_Speed_Options $options ) {}

	public function init(): void {
		if ( is_admin() ) {
			return;
		}
		add_action( 'template_redirect', array( $this, 'start_buffer' ), 0 );
	}

	public function start_buffer(): void {
		ob_start( array( $this, 'minify' ) );
	}

	public function minify( string $html ): string {
		if ( trim( $html ) === '' ) {
			return $html;
		}

		// Preserve verbatim blocks: <pre>, <textarea>, <script>, <style>.
		// IMPORTANT: use a plain-text token with NO HTML comment syntax
		// (no <!-- or -->) so the comment-stripping step below cannot
		// accidentally delete these placeholders before they are restored.
		$preserved = array();
		$index     = 0;

		$html = preg_replace_callback(
			'#(<pre[\s\S]*?</pre>|<textarea[\s\S]*?</textarea>|<script[\s\S]*?</script>|<style[\s\S]*?</style>)#i',
			function ( array $m ) use ( &$preserved, &$index ): string {
				$key               = 'MEYVORABLK_' . $index . '_MEYVORABLK';
				$preserved[ $key ] = $m[0];
				$index++;
				return $key;
			},
			$html
		);

		// Remove HTML comments (preserve IE conditional comments <!--[if).
		// Safe now: our placeholders contain no <!-- or --> sequences.
		$html = preg_replace( '/<!--(?!\[if)[\s\S]*?-->/i', '', $html );

		// Collapse runs of whitespace between tags to a single space.
		$html = preg_replace( '/>\s{2,}</', '> <', $html );

		// Collapse runs of spaces/tabs only — do NOT collapse newlines,
		// because newlines act as statement terminators in some inline JS.
		$html = preg_replace( '/[ \t]{2,}/', ' ', $html );

		// Restore the preserved verbatim blocks.
		foreach ( $preserved as $key => $value ) {
			$html = str_replace( $key, $value, $html );
		}

		return trim( $html );
	}
}
