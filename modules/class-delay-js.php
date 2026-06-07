<?php
/**
 * Delay JavaScript execution until user interaction.
 * Fixes "Reduce unused JavaScript" in PageSpeed / GTmetrix.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Meyvora_Speed_Delay_JS
 */
class Meyvora_Speed_Delay_JS implements Meyvora_Speed_Module_Interface {

	public function __construct( private Meyvora_Speed_Options $options ) {}

	/**
	 * @return void
	 */
	public function init(): void {
		if ( is_admin() || wp_doing_ajax() || ( defined( 'DOING_CRON' ) && DOING_CRON ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		add_action( 'template_redirect', array( $this, 'start_buffer' ), 3 );
	}

	/**
	 * @return void
	 */
	public function start_buffer(): void {
		ob_start( array( $this, 'process_html' ) );
	}

	/**
	 * @param string $html Full page HTML.
	 * @return string
	 */
	public function process_html( string $html ): string {
		if ( trim( $html ) === '' ) {
			return $html;
		}

		$mode             = (string) $this->options->get( 'delay_js_mode', 'specific' );
		$include_patterns = $this->parse_line_list( (string) $this->options->get( 'delay_js_scripts', '' ) );
		$exclude_patterns = $this->parse_line_list( (string) $this->options->get( 'delay_js_exclude', '' ) );
		$timeout          = (int) $this->options->get( 'delay_js_timeout', 5000 );
		$has_delayed      = false;

		$html = preg_replace_callback(
			'/<script(\s[^>]*)?(>[\s\S]*?<\/script>)/is',
			function ( array $m ) use ( $mode, $include_patterns, $exclude_patterns, &$has_delayed ): string {
				$attrs   = $m[1] ?? '';
				$content = $m[2];

				if ( preg_match( '/\bid=["\']meyvora-delay-js-loader["\']/', $attrs ) ) {
					return $m[0];
				}

				$script_type = $this->get_script_type( $attrs );
				if ( ! $this->is_executable_javascript_type( $script_type ) ) {
					return $m[0];
				}

				$src            = '';
				$inline_content = '';
				if ( preg_match( '/src=["\']([^"\']+)["\']/', $attrs, $sm ) ) {
					$src = $sm[1];
				}
				if ( preg_match( '/>([\s\S]*?)<\/script>/i', $content, $cm ) ) {
					$inline_content = trim( $cm[1] );
				}

				if ( ! $this->should_delay_script( $src, $inline_content, $mode, $include_patterns, $exclude_patterns ) ) {
					return $m[0];
				}

				$new_attrs   = preg_replace( '/\btype=["\'][^"\']*["\']/', '', $attrs );
				$new_attrs   = trim( $new_attrs );
				$has_delayed = true;
				$module_attr = ( 'module' === $script_type ) ? ' data-ms-module="1"' : '';

				if ( '' !== $src ) {
					return '<script' . ( $new_attrs ? ' ' . $new_attrs : '' ) . ' type="meyvora/delayed" data-ms-external="1" data-src="' . esc_attr( $src ) . '"' . $module_attr . $content;
				}

				return '<script' . ( $new_attrs ? ' ' . $new_attrs : '' ) . ' type="meyvora/delayed" data-ms-inline="1"' . $module_attr . $content;
			},
			$html
		);

		if ( ! $has_delayed ) {
			return $html;
		}

		$loader = $this->get_loader_script( $timeout );
		$html   = str_replace( '</body>', $loader . '</body>', $html );

		return $html;
	}

	/**
	 * @param string $raw Newline-separated keywords.
	 * @return array<int, string>
	 */
	private function parse_line_list( string $raw ): array {
		if ( '' === trim( $raw ) ) {
			return array();
		}

		$lines = preg_split( '/[\r\n]+/', $raw );
		if ( ! is_array( $lines ) ) {
			$lines = array();
		}

		return array_values(
			array_filter(
				array_map(
					static function ( $line ) {
						return trim( (string) $line );
					},
					$lines
				),
				static function ( $line ) {
					return '' !== $line;
				}
			)
		);
	}

	/**
	 * @param string $attrs Script tag attribute string.
	 * @return string Lowercase MIME type or empty when absent (default JavaScript).
	 */
	private function get_script_type( string $attrs ): string {
		if ( preg_match( '/\btype=["\']([^"\']*)["\']/i', $attrs, $tm ) ) {
			return strtolower( trim( $tm[1] ) );
		}

		return '';
	}

	/**
	 * Only delay executable JavaScript; leave JSON-LD, import maps, templates, etc. untouched.
	 *
	 * @param string $type Parsed type attribute value.
	 * @return bool
	 */
	private function is_executable_javascript_type( string $type ): bool {
		if ( '' === $type ) {
			return true;
		}

		return in_array(
			$type,
			array(
				'text/javascript',
				'application/javascript',
				'application/ecmascript',
				'text/ecmascript',
				'module',
			),
			true
		);
	}

	/**
	 * @param string               $src             Script src URL, if any.
	 * @param string               $inline_content  Inline script body.
	 * @param string               $mode            specific|all.
	 * @param array<int, string>   $include_patterns URL/content keywords to delay in specific mode.
	 * @param array<int, string>   $exclude_patterns URL/content keywords never delayed.
	 * @return bool
	 */
	private function should_delay_script( string $src, string $inline_content, string $mode, array $include_patterns, array $exclude_patterns ): bool {
		foreach ( $exclude_patterns as $pattern ) {
			if ( $this->content_matches_pattern( $src, $inline_content, $pattern ) ) {
				return false;
			}
		}

		if ( 'all' === $mode ) {
			if ( '' !== $src && $this->is_protected_core_script( $src ) ) {
				return false;
			}

			return true;
		}

		foreach ( $include_patterns as $pattern ) {
			if ( $this->content_matches_pattern( $src, $inline_content, $pattern ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param string $src            Script src.
	 * @param string $inline_content Inline body.
	 * @param string $pattern        Keyword to match.
	 * @return bool
	 */
	private function content_matches_pattern( string $src, string $inline_content, string $pattern ): bool {
		if ( '' === $pattern ) {
			return false;
		}
		if ( '' !== $src && false !== stripos( $src, $pattern ) ) {
			return true;
		}
		if ( '' !== $inline_content && false !== stripos( $inline_content, $pattern ) ) {
			return true;
		}

		return false;
	}

	/**
	 * jQuery core should stay available for themes/plugins that depend on it immediately.
	 *
	 * @param string $src Script URL.
	 * @return bool
	 */
	private function is_protected_core_script( string $src ): bool {
		$needles = array(
			'jquery.min.js',
			'jquery.js',
			'/jquery/',
			'jquery-core',
			'jquery-migrate',
		);

		foreach ( $needles as $needle ) {
			if ( false !== stripos( $src, $needle ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param int $timeout Fallback timeout in milliseconds.
	 * @return string
	 */
	private function get_loader_script( int $timeout ): string {
		$t = max( 0, min( 15000, (int) $timeout ) );

		return '<script id="meyvora-delay-js-loader">
(function(){
	var _loaded = false;
	var _eventsFired = false;
	var _timeout = ' . $t . ';

	function fireLifecycleEvents(){
		if(_eventsFired){ return; }
		_eventsFired = true;
		try {
			document.dispatchEvent(new Event("DOMContentLoaded", {bubbles:true,cancelable:true}));
		} catch(e) {
			var d = document.createEvent("Event");
			d.initEvent("DOMContentLoaded", true, true);
			document.dispatchEvent(d);
		}
		try {
			window.dispatchEvent(new Event("load"));
		} catch(e) {
			var w = document.createEvent("Event");
			w.initEvent("load", false, false);
			window.dispatchEvent(w);
		}
	}

	function copyScriptAttributes(from, to){
		for(var i = 0; i < from.attributes.length; i++){
			var a = from.attributes[i];
			if(!a || !a.name){ continue; }
			var name = a.name.toLowerCase();
			if(name === "type" || name === "src" || name.indexOf("data-ms-") === 0){ continue; }
			to.setAttribute(a.name, a.value);
		}
	}

	function injectOne(node){
		return new Promise(function(resolve){
			var s = document.createElement("script");
			copyScriptAttributes(node, s);
			if(node.getAttribute("data-ms-module") === "1"){
				s.type = "module";
			}
			if(node.getAttribute("data-ms-external") === "1" && node.getAttribute("data-src")){
				s.src = node.getAttribute("data-src");
				s.onload = s.onerror = function(){ resolve(); };
				node.parentNode.replaceChild(s, node);
				return;
			}
			s.textContent = node.textContent;
			node.parentNode.replaceChild(s, node);
			resolve();
		});
	}

	function loadDelayed(){
		if(_loaded){ return; }
		_loaded = true;
		var nodes = Array.prototype.slice.call(document.querySelectorAll("script[type=\'meyvora/delayed\']"));
		var index = 0;
		function next(){
			if(index >= nodes.length){
				fireLifecycleEvents();
				return;
			}
			var node = nodes[index++];
			injectOne(node).then(next);
		}
		next();
	}

	["scroll","mousemove","keydown","touchstart","click"].forEach(function(evt){
		window.addEventListener(evt, loadDelayed, {once:true, passive:true});
	});
	if(_timeout > 0){
		setTimeout(loadDelayed, _timeout);
	}
})();
</script>';
	}
}
