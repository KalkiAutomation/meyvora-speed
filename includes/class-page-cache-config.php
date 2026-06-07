<?php
/**
 * Install and maintain advanced-cache drop-in and cache configuration file.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Meyvora_Speed_Page_Cache_Config
 */
class Meyvora_Speed_Page_Cache_Config {

	const CONFIG_FILENAME = 'meyvora-speed-config.php';

	/**
	 * Signature marker written into advanced-cache.php so we never overwrite foreign drop-ins.
	 */
	const DROPIN_MARKER = '// Meyvora Speed Advanced Cache Drop-in';

	/**
	 * Transient key when a foreign advanced-cache.php blocks installation.
	 */
	const NOTICE_FOREIGN_DROPIN = 'meyvora_speed_foreign_advanced_cache';

	/**
	 * Transient key when WP_CACHE is already defined by another plugin or manually.
	 */
	const NOTICE_WP_CACHE_DEFINED = 'meyvora_speed_wp_cache_defined';

	/**
	 * Username → primary role map for the standalone page cache (no WordPress in advanced-cache).
	 */
	const ROLES_MAP_FILENAME = 'meyvora-roles-map.php';

	/**
	 * Relative marker in wp-config.php before which WP_CACHE may be inserted.
	 */
	const WP_CONFIG_STOP_MARKER = "/* That's all, stop editing!";

	/**
	 * Regenerate roles map when users change (only when per-role cache is enabled).
	 *
	 * @return void
	 */
	public static function register_hooks(): void {
		add_action( 'set_user_role', array( __CLASS__, 'on_user_or_role_change' ), 10, 0 );
		add_action( 'add_user_to_blog', array( __CLASS__, 'on_user_or_role_change' ), 10, 0 );
		add_action( 'added_existing_user', array( __CLASS__, 'on_user_or_role_change' ), 10, 0 );
		add_action( 'user_register', array( __CLASS__, 'on_user_or_role_change' ), 10, 0 );
		add_action( 'admin_notices', array( __CLASS__, 'admin_notices' ) );
	}

	/**
	 * Warn when drop-in or WP_CACHE could not be installed automatically.
	 *
	 * @return void
	 */
	public static function admin_notices(): void {
		if ( ! current_user_can( MEYVORA_SPEED_CAPABILITY ) ) {
			return;
		}

		if ( get_transient( self::NOTICE_FOREIGN_DROPIN ) ) {
			echo '<div class="notice notice-warning is-dismissible"><p>';
			echo esc_html__( 'Meyvora Speed: another advanced-cache.php drop-in is already installed. Page cache was not activated to avoid overwriting it. Remove the existing drop-in or use your current caching plugin instead.', 'meyvora-speed' );
			echo '</p></div>';
		}

		if ( get_transient( self::NOTICE_WP_CACHE_DEFINED ) ) {
			echo '<div class="notice notice-warning is-dismissible"><p>';
			echo esc_html__( 'Meyvora Speed: WP_CACHE is already defined in wp-config.php. Meyvora did not add its own define. Ensure caching is enabled if you rely on this plugin’s page cache.', 'meyvora-speed' );
			echo '</p></div>';
		}
	}

	/**
	 * Whether drop-in file contents belong to this plugin.
	 *
	 * @param string $contents File contents.
	 * @return bool
	 */
	public static function dropin_is_ours( string $contents ): bool {
		return false !== strpos( $contents, self::DROPIN_MARKER );
	}

	/**
	 * @return void
	 */
	public static function on_user_or_role_change(): void {
		$defaults = Meyvora_Speed_Options::get_defaults();
		$saved    = get_option( Meyvora_Speed_Options::OPTION_KEY, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		$merged = Meyvora_Speed_Sanitizer::sanitize_options( array_merge( $defaults, $saved ) );
		if ( empty( $merged['page_cache'] ) || empty( $merged['page_cache_user_roles'] ) ) {
			return;
		}
		self::write();
	}

	/**
	 * Write MEYVORA_* constants for the standalone cache layer.
	 *
	 * @return void
	 */
	public static function write(): void {
		global $wp_filesystem;
		if ( empty( $wp_filesystem ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}

		$defaults = Meyvora_Speed_Options::get_defaults();
		$saved    = get_option( Meyvora_Speed_Options::OPTION_KEY, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		$merged = Meyvora_Speed_Sanitizer::sanitize_options( array_merge( $defaults, $saved ) );
		$ttl    = isset( $merged['page_cache_ttl'] ) ? absint( $merged['page_cache_ttl'] ) : 3600;
		if ( $ttl < 1 ) {
			$ttl = 3600;
		}

		$mobile_separate = ! empty( $merged['page_cache_mobile_separate'] );
		$user_roles      = ! empty( $merged['page_cache_user_roles'] );

		$cache_dir   = trailingslashit( wp_normalize_path( WP_CONTENT_DIR . '/cache/meyvora-speed' ) );
		$plugin_path = trailingslashit( wp_normalize_path( MEYVORA_SPEED_PATH ) );

		$roles_map_path = wp_normalize_path( WP_CONTENT_DIR . '/cache/' . self::ROLES_MAP_FILENAME );

		$site_url       = (string) get_option( 'siteurl', '' );
		$cookiehash     = md5( $site_url );
		$logged_in_name = 'wordpress_logged_in_' . $cookiehash;

		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- Generates PHP config for the advanced-cache drop-in.
		$cache_dir_export = var_export( $cache_dir, true );
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export
		$ttl_export = var_export( $ttl, true );
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export
		$plugin_export = var_export( $plugin_path, true );
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export
		$roles_map_export = var_export( $roles_map_path, true );
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export
		$logged_in_cookie_exp = var_export( $logged_in_name, true );
		$is_multisite         = is_multisite();

		$contents  = "<?php\n";
		$contents .= 'define( \'MEYVORA_CACHE_DIR\', ' . $cache_dir_export . " );\n";
		$contents .= 'define( \'MEYVORA_CACHE_TTL\', ' . $ttl_export . " );\n";
		$contents .= 'define( \'MEYVORA_PLUGIN_PATH\', ' . $plugin_export . " );\n";
		$contents .= 'define( \'MEYVORA_IS_MULTISITE\', ' . ( $is_multisite ? 'true' : 'false' ) . " );\n";
		$contents .= 'define( \'MEYVORA_CACHE_MOBILE_SEPARATE\', ' . ( $mobile_separate ? 'true' : 'false' ) . " );\n";
		$contents .= 'define( \'MEYVORA_CACHE_USER_ROLES\', ' . ( $user_roles ? 'true' : 'false' ) . " );\n";
		$contents .= 'define( \'MEYVORA_CACHE_ROLES_MAP\', ' . $roles_map_export . " );\n";
		$contents .= 'define( \'MEYVORA_LOGGED_IN_COOKIE\', ' . $logged_in_cookie_exp . " );\n";

		$config_path = trailingslashit( WP_CONTENT_DIR ) . 'cache/' . self::CONFIG_FILENAME;
		$config_dir  = dirname( $config_path );
		if ( ! $wp_filesystem->is_dir( $config_dir ) ) {
			$wp_filesystem->mkdir( $config_dir, FS_CHMOD_DIR, true );
		}

		$wp_filesystem->put_contents( $config_path, $contents, FS_CHMOD_FILE );

		if ( $user_roles ) {
			self::write_roles_map_file( $wp_filesystem );
		} else {
			self::delete_roles_map_file( $wp_filesystem );
		}
	}

	/**
	 * Write WP_CONTENT_DIR/cache/meyvora-roles-map.php for standalone role lookup.
	 *
	 * @param \WP_Filesystem_Base $wp_filesystem Filesystem API.
	 * @return void
	 */
	private static function write_roles_map_file( $wp_filesystem ): void {
		$map = array();
		foreach ( get_users( array( 'number' => -1 ) ) as $user ) {
			if ( ! $user instanceof WP_User ) {
				continue;
			}
			$roles   = $user->roles;
			$primary = 'loggedin';
			if ( ! empty( $roles ) && is_array( $roles ) && isset( $roles[0] ) ) {
				$primary = (string) $roles[0];
			}
			$map[ $user->user_login ] = $primary;
		}
		$dir = trailingslashit( WP_CONTENT_DIR ) . 'cache';
		if ( ! $wp_filesystem->is_dir( $dir ) ) {
			$wp_filesystem->mkdir( $dir, FS_CHMOD_DIR, true );
		}
		$path = trailingslashit( $dir ) . self::ROLES_MAP_FILENAME;
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- Generates PHP roles map for the advanced-cache drop-in.
		$export = var_export( $map, true );
		$php    = "<?php\nreturn " . $export . ";\n";
		$wp_filesystem->put_contents( $path, $php, FS_CHMOD_FILE );
	}

	/**
	 * @param \WP_Filesystem_Base $wp_filesystem Filesystem API.
	 * @return void
	 */
	private static function delete_roles_map_file( $wp_filesystem ): void {
		$path = trailingslashit( WP_CONTENT_DIR ) . 'cache/' . self::ROLES_MAP_FILENAME;
		if ( $wp_filesystem->exists( $path ) ) {
			$wp_filesystem->delete( $path );
		}
	}

	/**
	 * Copy advanced-cache.php, write config, enable WP_CACHE in wp-config.php.
	 *
	 * @return bool True when the drop-in was installed or refreshed; false when blocked by a foreign drop-in.
	 */
	public static function install(): bool {
		global $wp_filesystem;
		if ( empty( $wp_filesystem ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}

		$src = MEYVORA_SPEED_PATH . 'advanced-cache.php';
		$dst = trailingslashit( WP_CONTENT_DIR ) . 'advanced-cache.php';

		$dropin_ok = true;
		if ( $wp_filesystem->exists( $dst ) ) {
			$existing = $wp_filesystem->get_contents( $dst );
			if ( false !== $existing && ! self::dropin_is_ours( $existing ) ) {
				set_transient( self::NOTICE_FOREIGN_DROPIN, 1, DAY_IN_SECONDS );
				$dropin_ok = false;
			}
		}

		if ( $dropin_ok && $wp_filesystem->exists( $src ) ) {
			$wp_filesystem->copy( $src, $dst, true, FS_CHMOD_FILE );
			delete_transient( self::NOTICE_FOREIGN_DROPIN );
		}

		self::write();
		self::add_wp_cache_define();

		return $dropin_ok;
	}

	/**
	 * Remove drop-in, config file, and WP_CACHE define.
	 *
	 * @return void
	 */
	public static function uninstall(): void {
		global $wp_filesystem;
		if ( empty( $wp_filesystem ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}

		$advanced = trailingslashit( WP_CONTENT_DIR ) . 'advanced-cache.php';
		if ( $wp_filesystem->exists( $advanced ) ) {
			$contents = $wp_filesystem->get_contents( $advanced );
			if ( false !== $contents && self::dropin_is_ours( $contents ) ) {
				$wp_filesystem->delete( $advanced );
			}
		}

		$config = trailingslashit( WP_CONTENT_DIR ) . 'cache/' . self::CONFIG_FILENAME;
		if ( $wp_filesystem->exists( $config ) ) {
			$wp_filesystem->delete( $config );
		}

		$roles_map = trailingslashit( WP_CONTENT_DIR ) . 'cache/' . self::ROLES_MAP_FILENAME;
		if ( $wp_filesystem->exists( $roles_map ) ) {
			$wp_filesystem->delete( $roles_map );
		}

		self::remove_wp_cache_define();

		delete_transient( self::NOTICE_FOREIGN_DROPIN );
		delete_transient( self::NOTICE_WP_CACHE_DEFINED );
	}

	/**
	 * Insert define( 'WP_CACHE', true ); before the stop editing marker in wp-config.php.
	 *
	 * @return void
	 */
	private static function add_wp_cache_define(): void {
		$wp_config = self::locate_wp_config();
		global $wp_filesystem;
		if ( empty( $wp_filesystem ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}

		if ( ! $wp_config || ! $wp_filesystem->is_readable( $wp_config ) || ! $wp_filesystem->is_writable( $wp_config ) ) {
			return;
		}

		$contents = $wp_filesystem->get_contents( $wp_config );
		if ( false === $contents ) {
			return;
		}

		if ( preg_match( "/define\s*\(\s*([\"'])WP_CACHE\\1\s*,\s*true\s*\)/", $contents ) ) {
			if ( false === strpos( $contents, 'Meyvora Speed page cache' ) ) {
				set_transient( self::NOTICE_WP_CACHE_DEFINED, 1, DAY_IN_SECONDS );
			}
			return;
		}

		if ( preg_match( "/define\s*\(\s*([\"'])WP_CACHE\\1\s*,/", $contents ) ) {
			set_transient( self::NOTICE_WP_CACHE_DEFINED, 1, DAY_IN_SECONDS );
			return;
		}

		$pos = strpos( $contents, self::WP_CONFIG_STOP_MARKER );
		if ( false === $pos ) {
			return;
		}

		$insert = "define( 'WP_CACHE', true ); // Meyvora Speed page cache.\n\n";
		$new    = substr_replace( $contents, $insert, $pos, 0 );
		$wp_filesystem->put_contents( $wp_config, $new, FS_CHMOD_FILE );
		delete_transient( self::NOTICE_WP_CACHE_DEFINED );
	}

	/**
	 * Remove Meyvora-added WP_CACHE line from wp-config.php.
	 *
	 * @return void
	 */
	private static function remove_wp_cache_define(): void {
		$wp_config = self::locate_wp_config();
		global $wp_filesystem;
		if ( empty( $wp_filesystem ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}

		if ( ! $wp_config || ! $wp_filesystem->is_readable( $wp_config ) || ! $wp_filesystem->is_writable( $wp_config ) ) {
			return;
		}

		$contents = $wp_filesystem->get_contents( $wp_config );
		if ( false === $contents ) {
			return;
		}

		$lines    = preg_split( '/\r\n|\r|\n/', $contents );
		$filtered = array();
		foreach ( $lines as $line ) {
			if ( false !== strpos( $line, 'Meyvora Speed page cache' ) && preg_match( "/define\s*\(\s*([\"'])WP_CACHE\\1\s*,\s*true\s*\)/", $line ) ) {
				continue;
			}
			$filtered[] = $line;
		}
		$new = implode( "\n", $filtered );
		if ( $new !== $contents ) {
			$wp_filesystem->put_contents( $wp_config, $new, FS_CHMOD_FILE );
		}
	}

	/**
	 * Path to wp-config.php.
	 *
	 * @return string|false
	 */
	private static function locate_wp_config() {
		$path = ABSPATH . 'wp-config.php';
		if ( file_exists( $path ) ) {
			return $path;
		}
		$alt = dirname( ABSPATH ) . '/wp-config.php';
		if ( file_exists( $alt ) ) {
			return $alt;
		}
		return false;
	}
}
