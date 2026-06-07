<?php
/**
 * Main plugin class. Singleton; wires loader and runs bootstrap.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Meyvora_Speed
 */
class Meyvora_Speed {

	/**
	 * @var Meyvora_Speed|null
	 */
	private static $instance = null;

	/**
	 * @var Meyvora_Speed_Options|null
	 */
	private $options = null;

	/**
	 * @var Meyvora_Speed_Loader|null
	 */
	private $loader = null;

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->options = new Meyvora_Speed_Options();
		$this->loader  = new Meyvora_Speed_Loader( $this->options );
	}

	/**
	 * Get singleton instance.
	 *
	 * @return Meyvora_Speed
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Run the plugin: register all hooks via the loader.
	 */
	public function run() {
		$this->loader->run();
	}

	/**
	 * Get options helper instance.
	 *
	 * @return Meyvora_Speed_Options
	 */
	public function options() {
		return $this->options;
	}

	/**
	 * Get loader instance (for tests or extensions).
	 *
	 * @return Meyvora_Speed_Loader
	 */
	public function loader() {
		return $this->loader;
	}
}
