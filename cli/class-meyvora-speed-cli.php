<?php
/**
 * WP-CLI commands for Meyvora Speed.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

/**
 * Manage Meyvora Speed from the command line.
 */
class Meyvora_Speed_CLI extends \WP_CLI_Command {

	/**
	 * Clear Meyvora Speed cache files.
	 *
	 * ## OPTIONS
	 * [--type=<type>] : page, css, js, or all (default: all)
	 *
	 * ## EXAMPLES
	 *     wp meyvora-speed flush
	 *     wp meyvora-speed flush --type=page
	 *
	 * @subcommand flush
	 */
	public function flush( array $args, array $assoc_args ): void {
		$type  = \WP_CLI\Utils\get_flag_value( $assoc_args, 'type', 'all' );
		$count = 0;

		if ( in_array( $type, array( 'page', 'all' ), true ) ) {
			require_once MEYVORA_SPEED_PATH . 'modules/class-page-cache.php';
			$count += Meyvora_Speed_Page_Cache::purge_all();
		}

		if ( in_array( $type, array( 'css', 'js', 'all' ), true ) ) {
			$dirs = 'all' === $type
				? array( 'css', 'js', 'rucss', 'critical-css', 'fonts', 'rest-api' )
				: array( $type );
			foreach ( $dirs as $sub ) {
				$scan = array(
					Meyvora_Speed_Cache_Storage::get_dir( $sub ),
					trailingslashit( WP_CONTENT_DIR ) . 'cache/meyvora-speed/' . $sub,
				);
				foreach ( $scan as $dir ) {
					if ( '' === $dir || ! is_dir( $dir ) ) {
						continue;
					}
					$it = new \RecursiveIteratorIterator(
						new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS )
					);
					foreach ( $it as $file ) {
						if ( $file->isFile() && wp_delete_file( $file->getPathname() ) ) {
							++$count;
						}
					}
				}
			}
		}

		\WP_CLI::success( sprintf( 'Cleared %d cached file(s).', $count ) );
	}

	/**
	 * Enable a module by its option key.
	 *
	 * ## OPTIONS
	 * <module> : e.g. page_cache, cdn_rewrite, minify_html
	 *
	 * ## EXAMPLES
	 *     wp meyvora-speed enable page_cache
	 *
	 * @subcommand enable
	 */
	public function enable( array $args, array $assoc_args ): void {
		$module = sanitize_key( $args[0] ?? '' );
		if ( ! isset( Meyvora_Speed_Module_Registry::get_definitions()[ $module ] ) ) {
			\WP_CLI::error( "Unknown module \"{$module}\". Run `wp meyvora-speed status` to list valid keys." );
		}
		$opts           = new Meyvora_Speed_Options();
		$all            = $opts->get_all();
		$all[ $module ] = true;
		$opts->update_all( $all );
		\WP_CLI::success( "Module \"{$module}\" enabled." );
	}

	/**
	 * Disable a module by its option key.
	 *
	 * ## OPTIONS
	 * <module> : e.g. page_cache
	 *
	 * ## EXAMPLES
	 *     wp meyvora-speed disable page_cache
	 *
	 * @subcommand disable
	 */
	public function disable( array $args, array $assoc_args ): void {
		$module = sanitize_key( $args[0] ?? '' );
		if ( ! isset( Meyvora_Speed_Module_Registry::get_definitions()[ $module ] ) ) {
			\WP_CLI::error( "Unknown module \"{$module}\"." );
		}
		$opts           = new Meyvora_Speed_Options();
		$all            = $opts->get_all();
		$all[ $module ] = false;
		$opts->update_all( $all );
		\WP_CLI::success( "Module \"{$module}\" disabled." );
	}

	/**
	 * Show status of all modules.
	 *
	 * ## EXAMPLES
	 *     wp meyvora-speed status
	 *
	 * @subcommand status
	 */
	public function status( array $args, array $assoc_args ): void {
		$opts = new Meyvora_Speed_Options();
		$rows = array();
		foreach ( Meyvora_Speed_Module_Registry::get_definitions() as $key => $def ) {
			$rows[] = array(
				'Module' => $key,
				'Label'  => (string) ( $def['label'] ?? $key ),
				'Status' => $opts->is_enabled( $key ) ? 'enabled' : 'disabled',
				'Impact' => (string) ( $def['impact'] ?? '—' ),
				'Group'  => (string) ( $def['group'] ?? '—' ),
			);
		}
		\WP_CLI\Utils\format_items( 'table', $rows, array( 'Module', 'Label', 'Status', 'Impact', 'Group' ) );
	}

	/**
	 * Show plugin and server info.
	 *
	 * ## EXAMPLES
	 *     wp meyvora-speed info
	 *
	 * @subcommand info
	 */
	public function info( array $args, array $assoc_args ): void {
		require_once MEYVORA_SPEED_PATH . 'modules/class-page-cache.php';
		\WP_CLI\Utils\format_items(
			'table',
			array(
				array(
					'Key'   => 'Plugin Version',
					'Value' => MEYVORA_SPEED_VERSION,
				),
				array(
					'Key'   => 'PHP Version',
					'Value' => PHP_VERSION,
				),
				array(
					'Key'   => 'WordPress',
					'Value' => get_bloginfo( 'version' ),
				),
				array(
					'Key'   => 'Cached Pages',
					'Value' => (string) Meyvora_Speed_Page_Cache::get_cache_count(),
				),
				array(
					'Key'   => 'Cache Size',
					'Value' => Meyvora_Speed_Page_Cache::get_cache_size(),
				),
				array(
					'Key'   => 'Drop-in Installed',
					'Value' => file_exists( WP_CONTENT_DIR . '/advanced-cache.php' ) ? 'yes' : 'NO — page cache broken',
				),
				array(
					'Key'   => 'WP_CACHE',
					'Value' => ( defined( 'WP_CACHE' ) && WP_CACHE ) ? 'true' : 'false',
				),
				array(
					'Key'   => 'GD WebP',
					'Value' => function_exists( 'imagewebp' ) ? 'yes' : 'no',
				),
				array(
					'Key'   => 'Redis ext',
					'Value' => extension_loaded( 'redis' ) ? 'yes' : 'no',
				),
				array(
					'Key'   => 'Object Cache',
					'Value' => wp_using_ext_object_cache() ? 'yes' : 'no',
				),
				array(
					'Key'   => 'Multisite',
					'Value' => is_multisite() ? 'yes' : 'no',
				),
			),
			array( 'Key', 'Value' )
		);
	}

	/**
	 * Reset all settings to defaults.
	 *
	 * ## OPTIONS
	 * [--yes] : Skip confirmation.
	 *
	 * ## EXAMPLES
	 *     wp meyvora-speed reset --yes
	 *
	 * @subcommand reset
	 */
	public function reset( array $args, array $assoc_args ): void {
		\WP_CLI::confirm( 'Reset ALL Meyvora Speed settings to defaults?', $assoc_args );
		( new Meyvora_Speed_Options() )->reset();
		\WP_CLI::success( 'All settings reset to defaults.' );
	}
}
