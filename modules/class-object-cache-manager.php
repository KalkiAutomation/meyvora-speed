<?php
/**
 * Object cache drop-in installer: Redis / Memcached via WP_Filesystem.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Meyvora_Speed_Object_Cache_Manager
 */
class Meyvora_Speed_Object_Cache_Manager implements Meyvora_Speed_Module_Interface {

	public const DROPIN_MARKER = '// Meyvora Speed Object Cache';

	public const WP_CONFIG_BLOCK_BEGIN = '// Meyvora Speed Object Cache constants (begin)';

	public const WP_CONFIG_BLOCK_END = '// Meyvora Speed Object Cache constants (end)';

	/**
	 * @var Meyvora_Speed_Options
	 */
	private Meyvora_Speed_Options $options;

	public function __construct( Meyvora_Speed_Options $options ) {
		$this->options = $options;
	}

	public function init(): void {
		add_action( 'admin_notices', array( $this, 'admin_notices' ) );
		add_action( 'admin_init', array( $this, 'handle_admin_actions' ) );
		$type = $this->options->get( 'object_cache_type', 'redis' );
		if ( 'redis' === $type ) {
			$this->maybe_generate_redis_config();
		} elseif ( 'memcached' === $type ) {
			$this->maybe_generate_memcached_config();
		}
	}

	/**
	 * Show status in admin when relevant.
	 *
	 * @return void
	 */
	public function admin_notices(): void {
		if ( ! current_user_can( MEYVORA_SPEED_CAPABILITY ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && isset( $screen->id ) && 'toplevel_page_meyvora-speed' !== $screen->id ) {
			return;
		}

		$status = self::get_status();
		if ( $status['dropin'] && ! $status['dropin_ours'] ) {
			echo '<div class="notice notice-warning"><p>';
			echo esc_html__( 'Another object-cache.php drop-in is present. Meyvora Speed cannot install its own until that file is removed.', 'meyvora-speed' );
			echo '</p></div>';
			return;
		}

		if ( ! $status['extension'] && 'redis' === $status['type'] ) {
			echo '<div class="notice notice-error"><p>';
			echo esc_html__( 'Object Cache: install the Redis PHP extension or Predis, or switch to Memcached in settings.', 'meyvora-speed' );
			echo '</p></div>';
		} elseif ( ! $status['extension'] && 'memcached' === $status['type'] ) {
			echo '<div class="notice notice-error"><p>';
			echo esc_html__( 'Object Cache: install the Memcached or Memcache PHP extension.', 'meyvora-speed' );
			echo '</p></div>';
		} elseif ( $status['dropin_ours'] && ! $status['redis_connected'] && $status['active'] ) {
			echo '<div class="notice notice-warning"><p>';
			echo esc_html__( 'Object cache drop-in is active but the server connection test failed. Using in-memory fallback; check Redis/Memcached and wp-config constants.', 'meyvora-speed' );
			echo '</p></div>';
		}
	}

	/**
	 * Manual remove action from notice / tools.
	 *
	 * @return void
	 */
	public function handle_admin_actions(): void {
		if ( ! isset( $_GET['meyvora_oc_remove'] ) || ! current_user_can( MEYVORA_SPEED_CAPABILITY ) ) {
			return;
		}
		if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'meyvora_oc_remove' ) ) {
			return;
		}
		$this->remove_object_cache_dropin();
		self::remove_meyvora_constants_block();
		wp_safe_redirect( remove_query_arg( array( 'meyvora_oc_remove', '_wpnonce' ) ) );
		exit;
	}

	/**
	 * @return void
	 */
	public function maybe_generate_redis_config(): void {
		if ( ! self::redis_extension_available() ) {
			return;
		}
		$this->install_object_cache_dropin( 'redis' );
	}

	/**
	 * @return void
	 */
	public function maybe_generate_memcached_config(): void {
		if ( ! self::memcached_extension_available() ) {
			return;
		}
		$this->install_object_cache_dropin( 'memcached' );
	}

	/**
	 * @return bool
	 */
	public static function redis_extension_available(): bool {
		return extension_loaded( 'redis' ) || class_exists( '\Predis\Client', true );
	}

	/**
	 * @return bool
	 */
	public static function memcached_extension_available(): bool {
		return ( extension_loaded( 'memcached' ) || extension_loaded( 'memcache' ) ) && class_exists( '\Memcached', false );
	}

	/**
	 * Install object-cache.php drop-in.
	 *
	 * @param string $type redis|memcached.
	 * @return bool
	 */
	public function install_object_cache_dropin( string $type ): bool {
		if ( ! in_array( $type, array( 'redis', 'memcached' ), true ) ) {
			return false;
		}

		global $wp_filesystem;
		if ( empty( $wp_filesystem ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}

		$src = MEYVORA_SPEED_PATH . 'includes/object-cache-' . $type . '.php';
		$dst = trailingslashit( WP_CONTENT_DIR ) . 'object-cache.php';

		if ( ! $wp_filesystem->exists( $src ) ) {
			return false;
		}

		if ( $wp_filesystem->exists( $dst ) ) {
			$contents = $wp_filesystem->get_contents( $dst );
			if ( false !== $contents && false === strpos( $contents, self::DROPIN_MARKER ) ) {
				return false;
			}
		}

		self::write_wp_config_constants( $this->options, $type );

		return (bool) $wp_filesystem->copy( $src, $dst, true, FS_CHMOD_FILE );
	}

	/**
	 * Remove our drop-in only.
	 *
	 * @return bool
	 */
	public function remove_object_cache_dropin(): bool {
		return self::remove_object_cache_dropin_static();
	}

	/**
	 * @return bool
	 */
	public static function remove_object_cache_dropin_static(): bool {
		global $wp_filesystem;
		if ( empty( $wp_filesystem ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}

		$dst = trailingslashit( WP_CONTENT_DIR ) . 'object-cache.php';
		if ( ! $wp_filesystem->exists( $dst ) ) {
			return true;
		}

		$contents = $wp_filesystem->get_contents( $dst );
		if ( false === $contents || false === strpos( $contents, self::DROPIN_MARKER ) ) {
			return false;
		}

		return $wp_filesystem->delete( $dst, false, 'f' );
	}

	/**
	 * Write Meyvora Redis/Memcached constants into wp-config.php (before “stop editing”).
	 *
	 * @param Meyvora_Speed_Options $options Options.
	 * @param string                $type    redis|memcached.
	 * @return bool
	 */
	public static function write_wp_config_constants( Meyvora_Speed_Options $options, string $type ): bool {
		global $wp_filesystem;
		if ( empty( $wp_filesystem ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}

		$wp_config = self::locate_wp_config();
		if ( ! $wp_config || ! $wp_filesystem->is_readable( $wp_config ) || ! $wp_filesystem->is_writable( $wp_config ) ) {
			return false;
		}

		$all  = $options->get_all();
		$host = isset( $all['object_cache_redis_host'] ) ? (string) $all['object_cache_redis_host'] : '127.0.0.1';
		$port = isset( $all['object_cache_redis_port'] ) ? (int) $all['object_cache_redis_port'] : 6379;
		$pass = isset( $all['object_cache_redis_password'] ) ? (string) $all['object_cache_redis_password'] : '';
		$db   = isset( $all['object_cache_redis_db'] ) ? (int) $all['object_cache_redis_db'] : 0;

		if ( 'redis' === $type ) {
			$block  = self::DROPIN_MARKER . " constants\n";
			$block .= self::WP_CONFIG_BLOCK_BEGIN . "\n";
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- Generates wp-config.php constants.
			$block .= "if ( ! defined( 'WP_REDIS_HOST' ) ) {\n\tdefine( 'WP_REDIS_HOST', " . var_export( $host, true ) . " );\n}\n";
			$block .= "if ( ! defined( 'WP_REDIS_PORT' ) ) {\n\tdefine( 'WP_REDIS_PORT', " . (int) $port . " );\n}\n";
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- Generates wp-config.php constants.
			$block .= "if ( ! defined( 'WP_REDIS_PASSWORD' ) ) {\n\tdefine( 'WP_REDIS_PASSWORD', " . var_export( $pass, true ) . " );\n}\n";
			$block .= "if ( ! defined( 'WP_REDIS_DATABASE' ) ) {\n\tdefine( 'WP_REDIS_DATABASE', " . (int) $db . " );\n}\n";
			$block .= "if ( ! defined( 'WP_REDIS_PREFIX' ) ) {\n\tdefine( 'WP_REDIS_PREFIX', 'meyvora:' );\n}\n";
			$block .= "if ( ! defined( 'WP_REDIS_TIMEOUT' ) ) {\n\tdefine( 'WP_REDIS_TIMEOUT', 1 );\n}\n";
			$block .= self::WP_CONFIG_BLOCK_END . "\n";
		} else {
			$block   = self::DROPIN_MARKER . " constants\n";
			$block  .= self::WP_CONFIG_BLOCK_BEGIN . "\n";
			$servers = array( array( $host, (int) $port ) );
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- Generates wp-config.php constants.
			$block .= "if ( ! defined( 'WP_MEMCACHED_SERVERS' ) ) {\n\tdefine( 'WP_MEMCACHED_SERVERS', " . var_export( $servers, true ) . " );\n}\n";
			$block .= "if ( ! defined( 'WP_MEMCACHED_PREFIX' ) ) {\n\tdefine( 'WP_MEMCACHED_PREFIX', 'ms:' );\n}\n";
			$block .= self::WP_CONFIG_BLOCK_END . "\n";
		}

		$contents = $wp_filesystem->get_contents( $wp_config );
		if ( false === $contents ) {
			return false;
		}

		$contents = self::strip_meyvora_constants_block( $contents );
		$marker   = "/* That's all, stop editing!";
		$pos      = strpos( $contents, $marker );
		if ( false === $pos ) {
			return false;
		}

		$new = substr_replace( $contents, $block . "\n", $pos, 0 );
		return false !== $wp_filesystem->put_contents( $wp_config, $new, FS_CHMOD_FILE );
	}

	/**
	 * @param string $contents wp-config body.
	 * @return string
	 */
	public static function strip_meyvora_constants_block( string $contents ): string {
		$line_marker = self::DROPIN_MARKER . ' constants';
		$start       = strpos( $contents, $line_marker );
		if ( false === $start ) {
			$start = strpos( $contents, self::WP_CONFIG_BLOCK_BEGIN );
		}
		if ( false === $start ) {
			return $contents;
		}
		$end = strpos( $contents, self::WP_CONFIG_BLOCK_END, $start );
		if ( false === $end ) {
			return $contents;
		}
		$end += strlen( self::WP_CONFIG_BLOCK_END );
		if ( isset( $contents[ $end ] ) && "\n" === $contents[ $end ] ) {
			++$end;
		}
		return substr( $contents, 0, $start ) . substr( $contents, $end );
	}

	/**
	 * @return void
	 */
	public static function remove_meyvora_constants_block(): void {
		global $wp_filesystem;
		if ( empty( $wp_filesystem ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}
		$wp_config = self::locate_wp_config();
		if ( ! $wp_config || ! $wp_filesystem->is_readable( $wp_config ) || ! $wp_filesystem->is_writable( $wp_config ) ) {
			return;
		}
		$contents = $wp_filesystem->get_contents( $wp_config );
		if ( false === $contents ) {
			return;
		}
		$new = self::strip_meyvora_constants_block( $contents );
		if ( $new !== $contents ) {
			$wp_filesystem->put_contents( $wp_config, $new, FS_CHMOD_FILE );
		}
	}

	/**
	 * @return string|false
	 */
	public static function locate_wp_config() {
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

	/**
	 * React to settings changes (module on/off, type).
	 *
	 * @param array<string, mixed> $old_value Old option.
	 * @param array<string, mixed> $new_value New option.
	 * @return void
	 */
	public static function handle_settings_change( array $old_value, array $new_value ): void {
		$defaults = Meyvora_Speed_Options::get_defaults();
		$old      = array_merge( $defaults, is_array( $old_value ) ? $old_value : array() );
		$new      = array_merge( $defaults, is_array( $new_value ) ? $new_value : array() );

		$was_on = ! empty( $old['object_cache_manager'] );
		$now_on = ! empty( $new['object_cache_manager'] );

		if ( $was_on && ! $now_on ) {
			self::remove_object_cache_dropin_static();
			self::remove_meyvora_constants_block();
			return;
		}

		if ( ! $now_on ) {
			return;
		}

		$opts = new Meyvora_Speed_Options();
		$type = isset( $new['object_cache_type'] ) && 'memcached' === $new['object_cache_type'] ? 'memcached' : 'redis';

		if ( 'redis' === $type && self::redis_extension_available() ) {
			self::write_wp_config_constants( $opts, 'redis' );
			$mgr = new self( $opts );
			$mgr->install_object_cache_dropin( 'redis' );
		} elseif ( 'memcached' === $type && self::memcached_extension_available() ) {
			self::write_wp_config_constants( $opts, 'memcached' );
			$mgr = new self( $opts );
			$mgr->install_object_cache_dropin( 'memcached' );
		}
	}

	/**
	 * On plugin deactivation: remove drop-in only if ours.
	 *
	 * @return void
	 */
	public static function deactivate_cleanup(): void {
		$st = self::get_status();
		if ( ! empty( $st['dropin_ours'] ) ) {
			self::remove_object_cache_dropin_static();
			self::remove_meyvora_constants_block();
		}
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function get_status(): array {
		$dropin_path = trailingslashit( WP_CONTENT_DIR ) . 'object-cache.php';
		$dropin      = file_exists( $dropin_path );
		$ours        = false;
		if ( $dropin ) {
			$c    = @file_get_contents( $dropin_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$ours = ( false !== $c && false !== strpos( $c, self::DROPIN_MARKER ) );
		}

		$opts = new Meyvora_Speed_Options();
		$type = $opts->get( 'object_cache_type', 'redis' );
		if ( ! in_array( $type, array( 'redis', 'memcached' ), true ) ) {
			$type = 'redis';
		}

		$ext_ok = 'redis' === $type ? self::redis_extension_available() : self::memcached_extension_available();

		$active = function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache();

		$redis_connected  = false;
		$objects_in_cache = 0;

		if ( function_exists( 'wp_cache_set' ) && function_exists( 'wp_cache_get' ) ) {
			$test = 'meyvora_oc_ping_' . wp_generate_password( 8, false );
			wp_cache_set( $test, '1', 'meyvora_speed', 60 );
			$redis_connected = ( wp_cache_get( $test, 'meyvora_speed' ) === '1' );
			wp_cache_delete( $test, 'meyvora_speed' );
		}

		if ( isset( $GLOBALS['wp_object_cache'] ) && is_object( $GLOBALS['wp_object_cache'] ) && method_exists( $GLOBALS['wp_object_cache'], 'meyvora_object_count' ) ) {
			$objects_in_cache = (int) $GLOBALS['wp_object_cache']->meyvora_object_count();
		}

		return array(
			'active'           => $active,
			'type'             => $type,
			'extension'        => $ext_ok,
			'dropin'           => $dropin,
			'dropin_ours'      => $ours,
			'redis_connected'  => $redis_connected,
			'objects_in_cache' => $objects_in_cache,
		);
	}
}
