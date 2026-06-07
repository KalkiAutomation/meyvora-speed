<?php
/**
 * Stop WordPress from saving auto-drafts and optionally clean up existing ones.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Meyvora_Speed_Disable_Auto_Drafts implements Meyvora_Speed_Module_Interface {

	public function __construct( private Meyvora_Speed_Options $options ) {}

	public function init(): void {
		// Remove the action that creates auto-drafts on new post
		remove_action( 'admin_menu', '_wp_auto_draft_cleanup' );
		// Disable the auto-draft cron
		remove_action( 'wp_scheduled_delete', 'wp_delete_auto_drafts' );
	}

	/**
	 * Delete all existing auto-drafts. Called via Tools action.
	 *
	 * @return int Number of deleted posts.
	 */
	public static function cleanup(): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Scheduled auto-draft cleanup.
		$count = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'auto-draft'"
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Scheduled auto-draft cleanup.
		$wpdb->query(
			"DELETE FROM {$wpdb->posts} WHERE post_status = 'auto-draft'"
		);
		return $count;
	}
}
