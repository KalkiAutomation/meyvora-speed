<?php
/**
 * WordPress Settings API: register option, sections, and fields for plugin settings.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Meyvora_Speed_Settings
 */
class Meyvora_Speed_Settings {

	const PAGE_SLUG = 'meyvora_speed_settings';

	/**
	 * @var Meyvora_Speed_Options
	 */
	private $options;

	/**
	 * @param Meyvora_Speed_Options $options Options instance.
	 */
	public function __construct( Meyvora_Speed_Options $options ) {
		$this->options = $options;
	}

	/**
	 * Register setting, sections, and fields. Call on admin_init.
	 */
	public function register() {
		register_setting(
			self::PAGE_SLUG,
			Meyvora_Speed_Options::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
			)
		);

		$this->add_sections();
		$this->add_fields();
	}

	/**
	 * Sanitize callback: full options array. Sets heartbeat_control so loader loads the module when any heartbeat option is changed.
	 *
	 * @param array<string, mixed> $input Raw POSTed options.
	 * @return array<string, mixed>
	 */
	public function sanitize( $input ) {
		if ( ! is_array( $input ) ) {
			return Meyvora_Speed_Options::get_defaults();
		}
		$out                      = Meyvora_Speed_Sanitizer::sanitize_options( array_merge( Meyvora_Speed_Options::get_defaults(), $input ) );
		$out['heartbeat_control'] = ( false === $out['heartbeat_admin'] || false === $out['heartbeat_editor'] || true === $out['heartbeat_frontend'] );
		return $out;
	}

	/**
	 * Add settings sections.
	 */
	private function add_sections() {
		add_settings_section(
			'meyvora_speed_general',
			__( 'General', 'meyvora-speed' ),
			array( $this, 'section_general_cb' ),
			self::PAGE_SLUG
		);

		add_settings_section(
			'meyvora_speed_assets',
			__( 'Scripts & Assets', 'meyvora-speed' ),
			array( $this, 'section_assets_cb' ),
			self::PAGE_SLUG
		);

		add_settings_section(
			'meyvora_speed_woo_elementor',
			__( 'WooCommerce & Elementor', 'meyvora-speed' ),
			array( $this, 'section_woo_elementor_cb' ),
			self::PAGE_SLUG
		);

		add_settings_section(
			'meyvora_speed_heartbeat',
			__( 'Heartbeat', 'meyvora-speed' ),
			array( $this, 'section_heartbeat_cb' ),
			self::PAGE_SLUG
		);

		add_settings_section(
			'meyvora_speed_performance',
			__( 'Performance', 'meyvora-speed' ),
			array( $this, 'section_performance_cb' ),
			self::PAGE_SLUG
		);

		add_settings_section(
			'meyvora_speed_advanced',
			__( 'Advanced', 'meyvora-speed' ),
			array( $this, 'section_advanced_cb' ),
			self::PAGE_SLUG
		);

		add_settings_section(
			'meyvora_speed_other',
			__( 'Other', 'meyvora-speed' ),
			array( $this, 'section_other_cb' ),
			self::PAGE_SLUG
		);
	}

	public function section_performance_cb(): void {
		echo '<p class="description">' . esc_html__( 'Lazy load, defer, preload, and cache headers.', 'meyvora-speed' ) . '</p>';
	}

	public function section_advanced_cb(): void {
		echo '<p class="description">' . esc_html__( 'Revisions, Heartbeat, XML-RPC, and other server-level settings.', 'meyvora-speed' ) . '</p>';
	}

	public function section_general_cb() {
		echo '<p class="description">' . esc_html__( 'General performance tweaks.', 'meyvora-speed' ) . '</p>';
	}

	public function section_assets_cb() {
		echo '<p class="description">' . esc_html__( 'Control scripts, styles, and resource hints.', 'meyvora-speed' ) . '</p>';
	}

	public function section_woo_elementor_cb() {
		echo '<p class="description">' . esc_html__( 'Applied when WooCommerce is active. Elementor support planned for a future release.', 'meyvora-speed' ) . '</p>';
	}

	public function section_heartbeat_cb() {
		echo '<p class="description">' . esc_html__( 'Control WordPress Heartbeat API (auto-save, session check).', 'meyvora-speed' ) . '</p>';
	}

	public function section_other_cb() {
		echo '<p class="description">' . esc_html__( 'Login and other optimizations.', 'meyvora-speed' ) . '</p>';
	}

	/**
	 * Add settings fields.
	 */
	private function add_fields() {
		$opt = Meyvora_Speed_Options::OPTION_KEY;

		add_settings_field(
			'disable_emojis',
			__( 'Disable emojis', 'meyvora-speed' ),
			array( $this, 'field_checkbox' ),
			self::PAGE_SLUG,
			'meyvora_speed_general',
			array(
				'key'   => 'disable_emojis',
				'label' => __( 'Remove WordPress emoji scripts and styles from the frontend.', 'meyvora-speed' ),
			)
		);

		add_settings_field(
			'disable_embeds',
			__( 'Disable embeds', 'meyvora-speed' ),
			array( $this, 'field_checkbox' ),
			self::PAGE_SLUG,
			'meyvora_speed_general',
			array(
				'key'   => 'disable_embeds',
				'label' => __( 'Remove wp-embed script (oEmbed).', 'meyvora-speed' ),
			)
		);

		add_settings_field(
			'remove_head_junk',
			__( 'Clean Up wp_head', 'meyvora-speed' ),
			array( $this, 'field_checkbox' ),
			self::PAGE_SLUG,
			'meyvora_speed_general',
			array(
				'key'   => 'remove_head_junk',
				'label' => __( 'Remove RSD, WLW manifest, shortlink, REST API link, and WordPress version from head.', 'meyvora-speed' ),
			)
		);

		add_settings_field(
			'disable_xmlrpc',
			__( 'Disable XML-RPC', 'meyvora-speed' ),
			array( $this, 'field_checkbox' ),
			self::PAGE_SLUG,
			'meyvora_speed_general',
			array(
				'key'   => 'disable_xmlrpc',
				'label' => __( 'Completely disable XML-RPC. Do not enable if using Jetpack or XML-RPC-dependent apps.', 'meyvora-speed' ),
			)
		);

		add_settings_field(
			'login_optimization',
			__( 'Login page optimization', 'meyvora-speed' ),
			array( $this, 'field_checkbox' ),
			self::PAGE_SLUG,
			'meyvora_speed_general',
			array(
				'key'   => 'login_optimization',
				'label' => __( 'Remove emoji and oEmbed from the login page.', 'meyvora-speed' ),
			)
		);

		add_settings_field(
			'remove_query_strings',
			__( 'Remove version query arg from assets', 'meyvora-speed' ),
			array( $this, 'field_checkbox' ),
			self::PAGE_SLUG,
			'meyvora_speed_assets',
			array(
				'key'   => 'remove_query_strings',
				'label' => __( 'Remove only the WordPress "ver" query arg from CSS/JS URLs (other params preserved for CDN/signing).', 'meyvora-speed' ),
			)
		);

		add_settings_field(
			'dns_prefetch_enabled',
			__( 'DNS prefetch / preconnect', 'meyvora-speed' ),
			array( $this, 'field_checkbox' ),
			self::PAGE_SLUG,
			'meyvora_speed_assets',
			array(
				'key'   => 'dns_prefetch_enabled',
				'label' => __( 'Output resource hints for URLs listed below.', 'meyvora-speed' ),
			)
		);

		add_settings_field(
			'dns_prefetch_urls',
			__( 'Prefetch URLs', 'meyvora-speed' ),
			array( $this, 'field_textarea' ),
			self::PAGE_SLUG,
			'meyvora_speed_assets',
			array(
				'key'         => 'dns_prefetch_urls',
				'placeholder' => "https://fonts.googleapis.com\nhttps://fonts.gstatic.com",
			)
		);

		add_settings_field(
			'dns_preconnect_urls',
			__( 'Preconnect URLs', 'meyvora-speed' ),
			array( $this, 'field_textarea' ),
			self::PAGE_SLUG,
			'meyvora_speed_assets',
			array(
				'key'         => 'dns_preconnect_urls',
				'placeholder' => "https://fonts.gstatic.com\nhttps://cdn.example.com",
			)
		);

		add_settings_field(
			'lazy_load_images',
			__( 'Lazy Load Images', 'meyvora-speed' ),
			array( $this, 'field_checkbox' ),
			self::PAGE_SLUG,
			'meyvora_speed_assets',
			array(
				'key'   => 'lazy_load_images',
				'label' => __( 'Add loading="lazy" to images in post content (skips LCP first image).', 'meyvora-speed' ),
			)
		);

		add_settings_field(
			'defer_scripts',
			__( 'Defer JavaScript', 'meyvora-speed' ),
			array( $this, 'field_checkbox' ),
			self::PAGE_SLUG,
			'meyvora_speed_assets',
			array(
				'key'   => 'defer_scripts',
				'label' => __( 'Add defer to non-critical scripts. jQuery is never deferred.', 'meyvora-speed' ),
			)
		);

		add_settings_field(
			'defer_scripts_exclude',
			__( 'Defer Exclusions', 'meyvora-speed' ),
			array( $this, 'field_textarea' ),
			self::PAGE_SLUG,
			'meyvora_speed_assets',
			array(
				'key'         => 'defer_scripts_exclude',
				'placeholder' => "my-slider\nmy-slider-init",
			)
		);

		add_settings_field(
			'preload_lcp',
			__( 'Preload Critical Resources', 'meyvora-speed' ),
			array( $this, 'field_checkbox' ),
			self::PAGE_SLUG,
			'meyvora_speed_assets',
			array(
				'key'   => 'preload_lcp',
				'label' => __( 'Output <link rel="preload"> for URLs listed below.', 'meyvora-speed' ),
			)
		);

		add_settings_field(
			'preload_urls',
			__( 'Preload URLs', 'meyvora-speed' ),
			array( $this, 'field_textarea' ),
			self::PAGE_SLUG,
			'meyvora_speed_assets',
			array(
				'key'         => 'preload_urls',
				'placeholder' => "https://example.com/wp-content/themes/my-theme/fonts/hero.woff2\nhttps://example.com/wp-content/themes/my-theme/css/critical.css",
			)
		);

		add_settings_field(
			'cache_control',
			__( 'Cache-Control Headers', 'meyvora-speed' ),
			array( $this, 'field_checkbox' ),
			self::PAGE_SLUG,
			'meyvora_speed_assets',
			array(
				'key'   => 'cache_control',
				'label' => __( 'Send Cache-Control headers for static pages (skipped for logged-in users and WooCommerce pages).', 'meyvora-speed' ),
			)
		);

		add_settings_field(
			'cache_control_ttl',
			__( 'Cache TTL (seconds)', 'meyvora-speed' ),
			array( $this, 'field_number' ),
			self::PAGE_SLUG,
			'meyvora_speed_assets',
			array(
				'key'  => 'cache_control_ttl',
				'min'  => 60,
				'max'  => 86400,
				'step' => 60,
			)
		);

		add_settings_field(
			'google_fonts_display_swap',
			__( 'Google Fonts Display Swap', 'meyvora-speed' ),
			array( $this, 'field_checkbox' ),
			self::PAGE_SLUG,
			'meyvora_speed_assets',
			array(
				'key'   => 'google_fonts_display_swap',
				'label' => __( 'Append font-display=swap to all Google Fonts URLs.', 'meyvora-speed' ),
			)
		);

		add_settings_field(
			'woocommerce_optimization',
			__( 'WooCommerce optimization', 'meyvora-speed' ),
			array( $this, 'field_checkbox' ),
			self::PAGE_SLUG,
			'meyvora_speed_woo_elementor',
			array(
				'key'   => 'woocommerce_optimization',
				'label' => __( 'Dequeue WooCommerce layout styles on non-shop pages (cart, checkout, account, product, and scripts are never touched).', 'meyvora-speed' ),
			)
		);

		add_settings_field(
			'woo_disable_cart_fragments',
			__( 'Disable Cart Fragments', 'meyvora-speed' ),
			array( $this, 'field_checkbox' ),
			self::PAGE_SLUG,
			'meyvora_speed_woo_elementor',
			array(
				'key'   => 'woo_disable_cart_fragments',
				'label' => __( 'Remove the wc-cart-fragments AJAX script on non-cart pages (skipped if a mini-cart widget is active).', 'meyvora-speed' ),
			)
		);

		add_settings_field(
			'elementor_optimization',
			__( 'Elementor optimization', 'meyvora-speed' ),
			array( $this, 'field_checkbox' ),
			self::PAGE_SLUG,
			'meyvora_speed_woo_elementor',
			array(
				'key'   => 'elementor_optimization',
				'label' => __( 'Enable Elementor-specific optimizations (required for options below).', 'meyvora-speed' ),
			)
		);

		add_settings_field(
			'elementor_google_fonts',
			__( 'Elementor: Remove Google Fonts', 'meyvora-speed' ),
			array( $this, 'field_checkbox' ),
			self::PAGE_SLUG,
			'meyvora_speed_woo_elementor',
			array(
				'key'   => 'elementor_google_fonts',
				'label' => __( 'Dequeue Google Fonts loaded by Elementor. Use your theme or local fonts instead.', 'meyvora-speed' ),
			)
		);

		add_settings_field(
			'elementor_font_awesome',
			__( 'Elementor: Remove Font Awesome', 'meyvora-speed' ),
			array( $this, 'field_checkbox' ),
			self::PAGE_SLUG,
			'meyvora_speed_woo_elementor',
			array(
				'key'   => 'elementor_font_awesome',
				'label' => __( "Dequeue Elementor's Font Awesome icons. Only enable if you do not use icon widgets.", 'meyvora-speed' ),
			)
		);

		add_settings_field(
			'heartbeat_admin',
			__( 'Allow Heartbeat in admin', 'meyvora-speed' ),
			array( $this, 'field_checkbox' ),
			self::PAGE_SLUG,
			'meyvora_speed_heartbeat',
			array(
				'key'   => 'heartbeat_admin',
				'label' => __( 'Keep Heartbeat in wp-admin (uncheck to disable).', 'meyvora-speed' ),
			)
		);

		add_settings_field(
			'heartbeat_editor',
			__( 'Allow Heartbeat in editor', 'meyvora-speed' ),
			array( $this, 'field_checkbox' ),
			self::PAGE_SLUG,
			'meyvora_speed_heartbeat',
			array(
				'key'   => 'heartbeat_editor',
				'label' => __( 'Keep Heartbeat in block/page editor (uncheck to disable).', 'meyvora-speed' ),
			)
		);

		add_settings_field(
			'heartbeat_frontend',
			__( 'Slow Heartbeat on frontend', 'meyvora-speed' ),
			array( $this, 'field_checkbox' ),
			self::PAGE_SLUG,
			'meyvora_speed_heartbeat',
			array(
				'key'   => 'heartbeat_frontend',
				'label' => __( 'Slow Heartbeat on the public site (interval below).', 'meyvora-speed' ),
			)
		);

		add_settings_field(
			'heartbeat_interval',
			__( 'Heartbeat Interval (seconds)', 'meyvora-speed' ),
			array( $this, 'field_number' ),
			self::PAGE_SLUG,
			'meyvora_speed_heartbeat',
			array(
				'key'  => 'heartbeat_interval',
				'min'  => 15,
				'max'  => 300,
				'step' => 5,
			)
		);

		add_settings_field(
			'limit_revisions',
			__( 'Limit Revisions', 'meyvora-speed' ),
			array( $this, 'field_checkbox' ),
			self::PAGE_SLUG,
			'meyvora_speed_advanced',
			array(
				'key'   => 'limit_revisions',
				'label' => __( 'Cap post revisions stored in the database.', 'meyvora-speed' ),
			)
		);

		add_settings_field(
			'revisions_limit',
			__( 'Max Revisions per Post', 'meyvora-speed' ),
			array( $this, 'field_number' ),
			self::PAGE_SLUG,
			'meyvora_speed_advanced',
			array(
				'key'  => 'revisions_limit',
				'min'  => 0,
				'max'  => 50,
				'step' => 1,
			)
		);
	}

	/**
	 * Checkbox field.
	 *
	 * @param array $args 'key' and 'label'.
	 */
	public function field_checkbox( $args ) {
		$key   = $args['key'];
		$value = $this->options->get( $key, false );
		$name  = Meyvora_Speed_Options::OPTION_KEY . '[' . esc_attr( $key ) . ']';
		$id    = 'meyvora-speed-' . str_replace( '_', '-', $key );
		?>
		<label for="<?php echo esc_attr( $id ); ?>">
			<input type="checkbox" name="<?php echo esc_attr( $name ); ?>" id="<?php echo esc_attr( $id ); ?>" value="1" <?php checked( $value ); ?> />
			<?php echo esc_html( $args['label'] ); ?>
		</label>
		<?php
	}

	/**
	 * Textarea field.
	 *
	 * @param array $args 'key' and optional 'placeholder'.
	 */
	public function field_textarea( $args ) {
		$key   = $args['key'];
		$value = $this->options->get( $key, '' );
		$name  = Meyvora_Speed_Options::OPTION_KEY . '[' . esc_attr( $key ) . ']';
		$id    = 'meyvora-speed-' . str_replace( '_', '-', $key );
		$ph    = isset( $args['placeholder'] ) ? $args['placeholder'] : '';
		?>
		<textarea name="<?php echo esc_attr( $name ); ?>" id="<?php echo esc_attr( $id ); ?>" rows="4" class="large-text code" placeholder="<?php echo esc_attr( $ph ); ?>"><?php echo esc_textarea( $value ); ?></textarea>
		<?php
	}

	/**
	 * Number field.
	 *
	 * @param array $args 'key', 'min', 'max', 'step'.
	 */
	public function field_number( array $args ): void {
		$key   = $args['key'];
		$value = $this->options->get( $key, 0 );
		$name  = Meyvora_Speed_Options::OPTION_KEY . '[' . esc_attr( $key ) . ']';
		$id    = 'meyvora-speed-' . str_replace( '_', '-', $key );
		$min   = isset( $args['min'] ) ? (int) $args['min'] : 0;
		$max   = isset( $args['max'] ) ? (int) $args['max'] : 9999;
		$step  = isset( $args['step'] ) ? (int) $args['step'] : 1;
		echo '<input type="number" name="' . esc_attr( $name ) . '" id="' . esc_attr( $id ) . '" value="' . esc_attr( (string) $value ) . '" min="' . esc_attr( (string) $min ) . '" max="' . esc_attr( (string) $max ) . '" step="' . esc_attr( (string) $step ) . '" class="small-text" />';
	}
}
