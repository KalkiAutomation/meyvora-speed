<?php
/**
 * Admin menu, page routing, and asset loading.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Meyvora_Speed_Admin
 */
class Meyvora_Speed_Admin {

	const MENU_SLUG = 'meyvora-speed';

	/**
	 * @var Meyvora_Speed_Admin|null
	 */
	private static $instance = null;

	/**
	 * @var Meyvora_Speed_Options
	 */
	private $options;

	/**
	 * @var Meyvora_Speed_Settings|null
	 */
	private $settings = null;

	/**
	 * @var Meyvora_Speed_Tools|null
	 */
	private $tools = null;

	/**
	 * @var Meyvora_Speed_System_Info|null
	 */
	private $system_info = null;

	/**
	 * @param Meyvora_Speed_Options $options Options instance.
	 */
	public function __construct( Meyvora_Speed_Options $options ) {
		$this->options = $options;
	}

	/**
	 * Get singleton instance.
	 *
	 * @param Meyvora_Speed_Options $options Options instance.
	 * @return Meyvora_Speed_Admin
	 */
	public static function instance( Meyvora_Speed_Options $options ) {
		if ( null === self::$instance ) {
			self::$instance = new self( $options );
		}
		return self::$instance;
	}

	/**
	 * Register menu and hooks.
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'add_menu' ), 10 );
		add_action( 'admin_init', array( $this, 'admin_init' ), 5 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ), 10 );
		add_filter( 'plugin_action_links_' . MEYVORA_SPEED_BASENAME, array( $this, 'plugin_action_links' ), 10, 1 );
		add_action( 'wp_ajax_meyvora_speed_save_options', array( $this, 'ajax_save_options' ) );
		add_action( 'wp_ajax_meyvora_fetch_pagespeed', array( $this, 'ajax_fetch_pagespeed' ) );
		add_action( 'wp_ajax_meyvora_clear_pagespeed_cache', array( $this, 'ajax_clear_pagespeed_cache' ) );
		add_action( 'wp_ajax_meyvora_save_pagespeed_settings', array( $this, 'ajax_save_pagespeed_settings' ) );
		add_action( 'wp_ajax_meyvora_test_cloudflare', array( $this, 'ajax_test_cloudflare' ) );
		add_action( 'wp_ajax_meyvora_purge_cloudflare', array( $this, 'ajax_purge_cloudflare_all' ) );
		add_action( 'wp_ajax_meyvora_toggle_safe_mode', array( $this, 'ajax_toggle_safe_mode' ) );
	}

	/**
	 * Network Admin: Settings → Meyvora Speed.
	 *
	 * @return void
	 */
	public function add_network_menu(): void {
		if ( ! is_multisite() ) {
			return;
		}
		add_submenu_page(
			'settings.php',
			__( 'Meyvora Speed', 'meyvora-speed' ),
			__( 'Meyvora Speed', 'meyvora-speed' ),
			'manage_network_options',
			'meyvora-speed-network',
			array( $this, 'render_network_settings_page' )
		);
	}

	/**
	 * Save + render network defaults (CDN, flags).
	 *
	 * @return void
	 */
	public function render_network_settings_page(): void {
		if ( ! current_user_can( 'manage_network_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'meyvora-speed' ) );
		}

		if ( isset( $_POST['meyvora_speed_network_nonce'] ) && is_string( $_POST['meyvora_speed_network_nonce'] ) ) {
			$nonce = sanitize_text_field( wp_unslash( $_POST['meyvora_speed_network_nonce'] ) );
			if ( wp_verify_nonce( $nonce, 'meyvora_speed_network_save' ) ) {
				$cdn    = isset( $_POST['meyvora_network_cdn_url'] ) ? esc_url_raw( wp_unslash( $_POST['meyvora_network_cdn_url'] ) ) : '';
				$enable = ! empty( $_POST['meyvora_network_enable_all'] );
				update_site_option(
					Meyvora_Speed_Options::NETWORK_OPTION_KEY,
					array(
						'cdn_url'              => $cdn,
						'enable_for_all_sites' => $enable,
					)
				);
				echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Network settings saved.', 'meyvora-speed' ) . '</p></div>';
			}
		}

		include MEYVORA_SPEED_PATH . 'admin/views/network-settings.php';
	}

	/**
	 * Add "Settings" link to the plugin row on the Plugins screen.
	 *
	 * @param array<string, string> $actions Existing action links.
	 * @return array<string, string>
	 */
	public function plugin_action_links( $actions ) {
		if ( ! current_user_can( MEYVORA_SPEED_CAPABILITY ) ) {
			return $actions;
		}
		$url  = add_query_arg( 'page', self::MENU_SLUG, admin_url( 'admin.php' ) );
		$link = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'meyvora-speed' ) . '</a>';
		return array_merge( array( 'meyvora-speed-settings' => $link ), $actions );
	}

	/**
	 * Add top-level menu and ensure Settings/Tools/System_Info are loaded.
	 */
	public function add_menu() {
		add_menu_page(
			__( 'Meyvora Speed', 'meyvora-speed' ),
			__( 'Meyvora Speed', 'meyvora-speed' ),
			MEYVORA_SPEED_CAPABILITY,
			self::MENU_SLUG,
			array( $this, 'render_page' ),
			'dashicons-performance',
			30
		);
	}

	/**
	 * Admin init: register settings and handle tool actions.
	 * Settings are always registered when user can manage (so options.php save finds the option).
	 */
	public function admin_init() {
		if ( ! meyvora_speed_current_user_can_manage() ) {
			return;
		}

		$this->ensure_dependencies();

		if ( $this->tools && $this->tools->handle_actions() ) {
			return;
		}

		$this->settings->register();
	}

	/**
	 * Load Settings, Tools, System_Info classes.
	 */
	private function ensure_dependencies() {
		if ( null !== $this->settings ) {
			return;
		}
		require_once MEYVORA_SPEED_PATH . 'includes/class-meyvora-speed-settings.php';
		$this->settings = new Meyvora_Speed_Settings( $this->options );

		$tools_file = MEYVORA_SPEED_PATH . 'admin/class-meyvora-speed-tools.php';
		if ( file_exists( $tools_file ) ) {
			require_once $tools_file;
			$this->tools = new Meyvora_Speed_Tools( $this->options );
		}

		$info_file = MEYVORA_SPEED_PATH . 'admin/class-meyvora-speed-system-info.php';
		if ( file_exists( $info_file ) ) {
			require_once $info_file;
			$this->system_info = new Meyvora_Speed_System_Info();
		}
	}

	/**
	 * Enqueue CSS/JS only on plugin admin page.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 */
	public function enqueue_assets( $hook_suffix ) {
		if ( strpos( $hook_suffix, self::MENU_SLUG ) === false ) {
			return;
		}
		wp_enqueue_style(
			'meyvora-speed-admin',
			MEYVORA_SPEED_URL . 'assets/css/admin.css',
			array(),
			MEYVORA_SPEED_VERSION
		);
		wp_enqueue_script(
			'meyvora-speed-admin',
			MEYVORA_SPEED_URL . 'assets/js/admin.js',
			array( 'jquery' ),
			MEYVORA_SPEED_VERSION,
			true
		);
		wp_localize_script(
			'meyvora-speed-admin',
			'meyvoraSpeedAdmin',
			array(
				'confirmReset'  => __( 'Reset all settings to defaults? This cannot be undone.', 'meyvora-speed' ),
				'saving'        => __( 'Saving…', 'meyvora-speed' ),
				'save'          => __( 'Save Changes', 'meyvora-speed' ),
				'saveError'     => __( 'Save failed. Please try again.', 'meyvora-speed' ),
				'psiLoading'    => __( 'Fetching PageSpeed…', 'meyvora-speed' ),
				'psiSaved'      => __( 'Saved.', 'meyvora-speed' ),
				'psiSaveError'  => __( 'Could not save settings.', 'meyvora-speed' ),
				'psiFetchError' => __( 'Could not fetch PageSpeed data.', 'meyvora-speed' ),
			)
		);
	}

	/**
	 * AJAX: fetch PageSpeed Insights scores (server-side).
	 *
	 * @return void
	 */
	public function ajax_fetch_pagespeed(): void {
		check_ajax_referer( MEYVORA_SPEED_NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( MEYVORA_SPEED_CAPABILITY ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'meyvora-speed' ) ), 403 );
		}

		require_once MEYVORA_SPEED_PATH . 'includes/class-meyvora-speed-pagespeed.php';

		$url = isset( $_POST['url'] ) ? esc_url_raw( wp_unslash( $_POST['url'] ) ) : '';
		if ( '' === $url ) {
			$url = home_url( '/' );
		}

		$strategy = isset( $_POST['strategy'] ) ? sanitize_key( wp_unslash( $_POST['strategy'] ) ) : 'mobile';
		if ( ! in_array( $strategy, array( 'mobile', 'desktop' ), true ) ) {
			$strategy = 'mobile';
		}

		$cache_only = ! empty( $_POST['cache_only'] );
		if ( $cache_only ) {
			$cached = Meyvora_Speed_PageSpeed::get_cached( $url, $strategy );
			if ( ! is_array( $cached ) ) {
				wp_send_json_success( array( 'cache_miss' => true ) );
			}
			$score                 = isset( $cached['score'] ) ? (int) $cached['score'] : 0;
			$sc                    = Meyvora_Speed_PageSpeed::get_score_class( $score );
			$cached['score_class'] = $sc;
			$cached['score_color'] = Meyvora_Speed_PageSpeed::get_score_color( $score );
			$cached['modifier']    = Meyvora_Speed_PageSpeed::score_class_to_modifier( $sc );
			$cached['cache_label'] = sprintf(
				/* translators: %s: human-readable time difference */
				__( 'Cached score from %s ago (valid 1 hour).', 'meyvora-speed' ),
				human_time_diff( (int) $cached['fetched_at'], time() )
			);
			wp_send_json_success( $cached );
		}

		$result = Meyvora_Speed_PageSpeed::fetch_and_cache( $url, $strategy );

		if ( is_wp_error( $result ) ) {
			$status = ( 'psi_rate_limited' === $result->get_error_code() ) ? 429 : 400;
			wp_send_json_error(
				array(
					'message' => $result->get_error_message(),
					'code'    => $result->get_error_code(),
				),
				$status
			);
		}

		$score = isset( $result['score'] ) ? (int) $result['score'] : 0;
		$sc    = Meyvora_Speed_PageSpeed::get_score_class( $score );

		$result['score_class'] = $sc;
		$result['score_color'] = Meyvora_Speed_PageSpeed::get_score_color( $score );
		$result['modifier']    = Meyvora_Speed_PageSpeed::score_class_to_modifier( $sc );
		$result['cache_label'] = sprintf(
			/* translators: %s: human-readable time difference */
			__( 'Cached score from %s ago (valid 1 hour).', 'meyvora-speed' ),
			human_time_diff( (int) $result['fetched_at'], time() )
		);

		wp_send_json_success( $result );
	}

	/**
	 * AJAX: delete all PageSpeed transients.
	 *
	 * @return void
	 */
	public function ajax_clear_pagespeed_cache(): void {
		check_ajax_referer( MEYVORA_SPEED_NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( MEYVORA_SPEED_CAPABILITY ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'meyvora-speed' ) ), 403 );
		}

		require_once MEYVORA_SPEED_PATH . 'includes/class-meyvora-speed-pagespeed.php';

		$deleted = Meyvora_Speed_PageSpeed::clear_all_caches();

		wp_send_json_success( array( 'deleted' => $deleted ) );
	}

	/**
	 * AJAX: save API key and test URL from dashboard widget.
	 *
	 * @return void
	 */
	public function ajax_save_pagespeed_settings(): void {
		check_ajax_referer( MEYVORA_SPEED_NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( MEYVORA_SPEED_CAPABILITY ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'meyvora-speed' ) ), 403 );
		}

		$api = isset( $_POST['pagespeed_api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['pagespeed_api_key'] ) ) : '';
		$tr  = isset( $_POST['pagespeed_track_url'] ) ? esc_url_raw( wp_unslash( $_POST['pagespeed_track_url'] ) ) : '';

		$all                        = $this->options->get_all();
		$all['pagespeed_api_key']   = $api;
		$all['pagespeed_track_url'] = $tr;
		$this->options->update_all( $all );

		wp_send_json_success( array( 'message' => __( 'Settings saved.', 'meyvora-speed' ) ) );
	}

	/**
	 * AJAX handler: save all options from the categorized optimization UI.
	 */
	public function ajax_save_options(): void {
		check_ajax_referer( MEYVORA_SPEED_NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( MEYVORA_SPEED_CAPABILITY ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'meyvora-speed' ) ), 403 );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Values sanitized via Meyvora_Speed_Sanitizer below.
		$raw = isset( $_POST['options'] ) && is_array( $_POST['options'] ) ? wp_unslash( $_POST['options'] ) : array();

		// Start from current saved values so unknown/un-submitted keys keep their
		// existing value rather than being reset to defaults.
		$defaults = Meyvora_Speed_Options::get_defaults();
		$current  = $this->options->get_all();
		// Ensure all known keys exist (handles newly added options on upgrade).
		$merged = array_merge( $defaults, $current );

		foreach ( $raw as $key => $value ) {
			$key = sanitize_key( $key );
			if ( ! array_key_exists( $key, $defaults ) ) {
				continue; // Reject unknown keys.
			}
			$merged[ $key ] = $value;
		}

		$this->ensure_dependencies();
		$sanitized = $this->settings->sanitize( $merged );

		$this->options->update_all( $sanitized );

		wp_send_json_success(
			array(
				'message' => __( 'Settings saved.', 'meyvora-speed' ),
			)
		);
	}

	/**
	 * AJAX: test Cloudflare API token + zone ID.
	 *
	 * @return void
	 */
	public function ajax_test_cloudflare(): void {
		check_ajax_referer( MEYVORA_SPEED_NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( MEYVORA_SPEED_CAPABILITY ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'meyvora-speed' ) ), 403 );
		}

		$token = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
		$zone  = isset( $_POST['zone'] ) ? sanitize_text_field( wp_unslash( $_POST['zone'] ) ) : '';

		require_once MEYVORA_SPEED_PATH . 'modules/class-cloudflare.php';
		wp_send_json_success( Meyvora_Speed_Cloudflare::test_connection( $token, $zone ) );
	}

	/**
	 * AJAX: purge entire Cloudflare zone cache.
	 *
	 * @return void
	 */
	public function ajax_purge_cloudflare_all(): void {
		check_ajax_referer( MEYVORA_SPEED_NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( MEYVORA_SPEED_CAPABILITY ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'meyvora-speed' ) ), 403 );
		}

		require_once MEYVORA_SPEED_PATH . 'modules/class-cloudflare.php';
		$cf     = new Meyvora_Speed_Cloudflare( $this->options );
		$result = $cf->purge_all();

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}

		wp_send_json_success( $result );
	}

	/**
	 * AJAX: enable or disable Safe Mode (cookie-based).
	 *
	 * @return void
	 */
	public function ajax_toggle_safe_mode(): void {
		check_ajax_referer( MEYVORA_SPEED_NONCE_ACTION, 'nonce' );

		if ( ! meyvora_speed_current_user_can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'meyvora-speed' ) ), 403 );
		}

		require_once MEYVORA_SPEED_PATH . 'includes/class-meyvora-speed-safe-mode.php';

		$enable = isset( $_POST['enable'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['enable'] ) );
		if ( $enable ) {
			Meyvora_Speed_Safe_Mode::enable();
		} else {
			Meyvora_Speed_Safe_Mode::disable();
		}

		wp_send_json_success(
			array(
				'active'   => (bool) $enable,
				'safe_url' => Meyvora_Speed_Safe_Mode::get_safe_mode_url(),
			)
		);
	}

	/**
	 * Get current tab (dashboard, optimizations, tools, system-info).
	 *
	 * @return string
	 */
	public function get_current_tab() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin tab navigation.
		$tab     = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : '';
		$allowed = array( 'dashboard', 'optimizations', 'tools', 'system-info' );
		if ( ! in_array( $tab, $allowed, true ) ) {
			return 'dashboard';
		}
		return $tab;
	}

	/**
	 * Render the main admin page with tabs.
	 */
	public function render_page() {
		if ( ! meyvora_speed_current_user_can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'meyvora-speed' ) );
		}

		$this->ensure_dependencies();
		$current_tab = $this->get_current_tab();

		$base_url = admin_url( 'admin.php?page=' . self::MENU_SLUG );
		$tabs     = array(
			'dashboard'     => __( 'Dashboard', 'meyvora-speed' ),
			'optimizations' => __( 'Optimizations', 'meyvora-speed' ),
			'tools'         => __( 'Tools', 'meyvora-speed' ),
			'system-info'   => __( 'System Info', 'meyvora-speed' ),
		);

		$admin = $this;
		include MEYVORA_SPEED_PATH . 'admin/views/wrapper.php';
	}

	/**
	 * Render tab content (called from wrapper).
	 *
	 * @param string $tab Current tab.
	 */
	public function render_tab_content( $tab ) {
		$view_file = MEYVORA_SPEED_PATH . 'admin/views/' . $tab . '.php';
		if ( file_exists( $view_file ) ) {
			include $view_file;
		} else {
			echo '<p>' . esc_html__( 'View not found.', 'meyvora-speed' ) . '</p>';
		}
	}

	/**
	 * Active optimization group slug for the optimizations tab.
	 *
	 * @return string
	 */
	public function get_active_optimization_group(): string {
		$groups = Meyvora_Speed_Module_Registry::get_groups();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin tab navigation.
		$active_group = isset( $_GET['group'] ) ? sanitize_key( wp_unslash( $_GET['group'] ) ) : '';
		if ( '' === $active_group || ! array_key_exists( $active_group, $groups ) ) {
			reset( $groups );
			$active_group = (string) key( $groups );
		}
		return $active_group;
	}

	/**
	 * @return Meyvora_Speed_Options
	 */
	public function get_options() {
		return $this->options;
	}

	/**
	 * @return Meyvora_Speed_Settings|null
	 */
	public function get_settings() {
		return $this->settings;
	}

	/**
	 * @return Meyvora_Speed_System_Info|null
	 */
	public function get_system_info() {
		return $this->system_info;
	}
}
