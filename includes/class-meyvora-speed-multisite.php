<?php
/**
 * Multisite: network admin UI, new-site defaults, network cache flush.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Meyvora_Speed_Multisite
 */
class Meyvora_Speed_Multisite {

	/**
	 * Bootstrap hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'network_admin_menu', array( __CLASS__, 'register_network_menu' ), 20 );
		add_action( 'wpmu_new_blog', array( __CLASS__, 'on_wpmu_new_blog' ), 10, 1 );
		add_filter( 'plugin_action_links_' . MEYVORA_SPEED_BASENAME, array( __CLASS__, 'filter_plugin_action_links' ), 10, 1 );
		add_filter( 'network_admin_plugin_action_links_' . MEYVORA_SPEED_BASENAME, array( __CLASS__, 'filter_network_plugin_action_links' ), 10, 1 );
	}

	/**
	 * Network Admin → Plugins table.
	 *
	 * @param array<string, string> $links Existing links.
	 * @return array<string, string>
	 */
	public static function filter_network_plugin_action_links( array $links ): array {
		if ( ! is_multisite() ) {
			return $links;
		}
		return self::append_network_settings_link( $links );
	}

	/**
	 * Same link via `plugin_action_links_*` when the row is rendered in Network Admin (avoids duplicate links on the network Plugins screen).
	 *
	 * @param array<string, string> $links Existing links.
	 * @return array<string, string>
	 */
	public static function filter_plugin_action_links( array $links ): array {
		if ( ! is_multisite() || ! is_network_admin() ) {
			return $links;
		}
		return self::append_network_settings_link( $links );
	}

	/**
	 * @param array<string, string> $links Existing links.
	 * @return array<string, string>
	 */
	private static function append_network_settings_link( array $links ): array {
		$url     = network_admin_url( 'settings.php?page=meyvora-speed-network' );
		$links[] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Network Settings', 'meyvora-speed' ) . '</a>';
		return $links;
	}

	/**
	 * @return bool
	 */
	public static function is_multisite(): bool {
		return is_multisite();
	}

	/**
	 * Register Network Admin submenu (requires Meyvora_Speed bootstrapped).
	 *
	 * @return void
	 */
	public static function register_network_menu(): void {
		if ( ! class_exists( 'Meyvora_Speed' ) ) {
			return;
		}
		require_once MEYVORA_SPEED_PATH . 'admin/class-meyvora-speed-admin.php';
		Meyvora_Speed_Admin::instance( Meyvora_Speed::instance()->options() )->add_network_menu();
	}

	/**
	 * New blog: seed plugin options like a single-site activation.
	 *
	 * @param int $blog_id Site ID.
	 * @return void
	 */
	public static function on_wpmu_new_blog( $blog_id ): void {
		$blog_id = (int) $blog_id;
		if ( $blog_id < 1 ) {
			return;
		}
		switch_to_blog( $blog_id );
		try {
			Meyvora_Speed_Options::activate();
		} finally {
			restore_current_blog();
		}
	}

	/**
	 * All site IDs in the network.
	 *
	 * @return array<int, int>
	 */
	public static function get_sites(): array {
		if ( ! function_exists( 'get_sites' ) ) {
			return array();
		}
		$ids = get_sites(
			array(
				'fields' => 'ids',
				'number' => 99999,
			)
		);
		return is_array( $ids ) ? array_map( 'intval', $ids ) : array();
	}

	/**
	 * Purge page cache for every site; returns total HTML files removed.
	 *
	 * @return int
	 */
	public static function flush_network_cache(): int {
		require_once MEYVORA_SPEED_PATH . 'modules/class-page-cache.php';
		$total = 0;
		foreach ( self::get_sites() as $blog_id ) {
			switch_to_blog( $blog_id );
			try {
				$total += Meyvora_Speed_Page_Cache::purge_all();
			} finally {
				restore_current_blog();
			}
		}
		return $total;
	}
}
