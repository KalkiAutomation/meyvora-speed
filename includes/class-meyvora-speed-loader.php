<?php
/**
 * Central hook loader: textdomain, admin, and optimization modules.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Meyvora_Speed_Loader
 */
class Meyvora_Speed_Loader {

	/**
	 * @var Meyvora_Speed_Options
	 */
	private $options;

	/**
	 * Whether admin bootstrap (Meyvora_Speed_Admin::init) has run this request.
	 *
	 * @var bool
	 */
	private $admin_bootstrapped = false;

	/**
	 * @param Meyvora_Speed_Options $options Options instance.
	 */
	public function __construct( Meyvora_Speed_Options $options ) {
		$this->options = $options;
	}

	/**
	 * Register hooks. Called once from Meyvora_Speed::run().
	 */
	public function run() {
		add_action( 'plugins_loaded', array( $this, 'load_textdomain' ), 5 );
		add_action( 'init', array( $this, 'load_modules' ), 1 );
		// admin-ajax.php never fires admin_menu, so bootstrap admin there only for AJAX.
		add_action( 'init', array( $this, 'maybe_bootstrap_admin_for_ajax' ), 20 );
		add_action( 'admin_menu', array( $this, 'load_admin' ), 9 );
	}

	/**
	 * Load Meyvora_Speed_Admin on admin-ajax.php (admin_menu does not run there).
	 *
	 * @return void
	 */
	public function maybe_bootstrap_admin_for_ajax(): void {
		if ( ! wp_doing_ajax() || ! is_admin() ) {
			return;
		}
		$this->bootstrap_admin();
	}

	/**
	 * Load plugin textdomain for translations.
	 */
	public function load_textdomain() {
		// phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- Required for non–WordPress.org installs and custom language paths.
		load_plugin_textdomain(
			'meyvora-speed',
			false,
			dirname( MEYVORA_SPEED_BASENAME ) . '/languages'
		);
	}

	/**
	 * Load admin class and register hooks (menu, AJAX, assets) in wp-admin.
	 * Runs on admin_menu for normal screens; AJAX uses maybe_bootstrap_admin_for_ajax().
	 */
	public function load_admin() {
		if ( ! is_admin() ) {
			return;
		}
		$this->bootstrap_admin();
	}

	/**
	 * Require admin class once and call Meyvora_Speed_Admin::init().
	 *
	 * @return void
	 */
	private function bootstrap_admin(): void {
		if ( $this->admin_bootstrapped ) {
			return;
		}
		$admin_file = MEYVORA_SPEED_PATH . 'admin/class-meyvora-speed-admin.php';
		if ( ! file_exists( $admin_file ) ) {
			return;
		}
		require_once $admin_file;
		if ( ! class_exists( 'Meyvora_Speed_Admin' ) ) {
			return;
		}
		$this->admin_bootstrapped = true;
		Meyvora_Speed_Admin::instance( $this->options )->init();
	}

	/**
	 * Load enabled optimization modules. Each module class is loaded once.
	 */
	public function load_modules() {
		if ( class_exists( 'Meyvora_Speed_Safe_Mode' ) && Meyvora_Speed_Safe_Mode::is_active() ) {
			return;
		}

		$loaded_classes = array();
		$definitions    = Meyvora_Speed_Module_Registry::get_definitions();

		foreach ( $definitions as $option_key => $info ) {
			if ( ! $this->options->is_enabled( $option_key ) ) {
				continue;
			}
			$path  = $info['file'] ?? '';
			$class = $info['class'] ?? '';
			if ( empty( $path ) || empty( $class ) || ! file_exists( $path ) ) {
				continue;
			}
			if ( isset( $loaded_classes[ $class ] ) ) {
				continue;
			}
			require_once $path;
			if ( ! class_exists( $class ) ) {
				continue;
			}
			$loaded_classes[ $class ] = true;
			$instance                 = new $class( $this->options );
			if ( method_exists( $instance, 'init' ) ) {
				$instance->init();
			}
		}

		if ( (bool) $this->options->get( 'critical_css_auto', false ) && empty( $loaded_classes['Meyvora_Speed_Critical_CSS_Generator'] ) ) {
			$definitions = Meyvora_Speed_Module_Registry::get_definitions();
			$info        = $definitions['critical_css_generator'] ?? null;
			if ( is_array( $info ) && ! empty( $info['file'] ) && file_exists( $info['file'] ) ) {
				$class = $info['class'];
				require_once $info['file'];
				if ( class_exists( $class ) ) {
					$instance = new $class( $this->options );
					if ( method_exists( $instance, 'init' ) ) {
						$instance->init();
					}
				}
			}
		}
	}
}
