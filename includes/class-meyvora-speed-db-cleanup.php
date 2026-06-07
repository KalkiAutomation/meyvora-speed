<?php
/**
 * Scheduled database cleanup (spam, trash, orphaned meta, expired transients).
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Meyvora_Speed_DB_Cleanup
 */
class Meyvora_Speed_DB_Cleanup {

	public const CRON_HOOK      = 'meyvora_db_cleanup_cron';
	public const RESULTS_OPTION = 'meyvora_db_cleanup_last_results';

	/**
	 * Avoid running schedule sync twice on the same request (e.g. init + admin_init).
	 *
	 * @var bool
	 */
	private static bool $schedule_synced = false;

	/**
	 * @var bool
	 */
	private static bool $hooks_registered = false;

	/**
	 * Register cron callback and schedule sync hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		if ( self::$hooks_registered ) {
			return;
		}
		self::$hooks_registered = true;

		add_filter( 'cron_schedules', array( __CLASS__, 'register_cron_schedules' ) );
		add_action( self::CRON_HOOK, array( __CLASS__, 'run_once' ) );
		add_action( 'admin_init', array( __CLASS__, 'sync_schedule_with_options' ) );
		add_action( 'init', array( __CLASS__, 'sync_schedule_with_options' ), 30 );
		add_action( 'update_option_meyvora_speed_settings', array( __CLASS__, 'reschedule_from_saved_options' ), 20 );
	}

	/**
	 * Re-read options after save (import or Optimizations UI).
	 *
	 * @return void
	 */
	public static function reschedule_from_saved_options(): void {
		self::$schedule_synced = false;
		self::sync_schedule_with_options();
	}

	/**
	 * Ensure weekly/monthly intervals exist for wp_schedule_event.
	 *
	 * @param array<string, array<string, int|string>> $schedules Schedules.
	 * @return array<string, array<string, int|string>>
	 */
	public static function register_cron_schedules( array $schedules ): array {
		if ( ! isset( $schedules['weekly'] ) ) {
			$schedules['weekly'] = array(
				'interval' => WEEK_IN_SECONDS,
				'display'  => __( 'Once Weekly', 'meyvora-speed' ),
			);
		}
		if ( ! isset( $schedules['monthly'] ) ) {
			$schedules['monthly'] = array(
				'interval' => 30 * DAY_IN_SECONDS,
				'display'  => __( 'Once Monthly', 'meyvora-speed' ),
			);
		}
		return $schedules;
	}

	/**
	 * Clear and schedule recurring cleanup.
	 *
	 * @param string $frequency daily|weekly|monthly.
	 * @return void
	 */
	public static function schedule( string $frequency ): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );
		if ( ! in_array( $frequency, array( 'daily', 'weekly', 'monthly' ), true ) ) {
			$frequency = 'weekly';
		}
		wp_schedule_event( time(), $frequency, self::CRON_HOOK );
	}

	/**
	 * Remove scheduled cleanup.
	 *
	 * @return void
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * Enable or disable cron from plugin options.
	 *
	 * @return void
	 */
	public static function sync_schedule_with_options(): void {
		if ( self::$schedule_synced ) {
			return;
		}
		self::$schedule_synced = true;

		if ( ! class_exists( 'Meyvora_Speed_Options' ) ) {
			return;
		}
		$defaults = Meyvora_Speed_Options::get_defaults();
		$saved    = get_option( Meyvora_Speed_Options::OPTION_KEY, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		$merged = Meyvora_Speed_Sanitizer::sanitize_options( array_merge( $defaults, $saved ) );

		if ( empty( $merged['db_cleanup_enabled'] ) ) {
			self::unschedule();
			return;
		}

		$frequency = isset( $merged['db_cleanup_frequency'] ) ? (string) $merged['db_cleanup_frequency'] : 'weekly';
		if ( ! in_array( $frequency, array( 'daily', 'weekly', 'monthly' ), true ) ) {
			$frequency = 'weekly';
		}

		$next = wp_next_scheduled( self::CRON_HOOK );
		if ( $next && wp_get_schedule( self::CRON_HOOK ) === $frequency ) {
			return;
		}

		self::schedule( $frequency );
	}

	/**
	 * Run all cleanup queries; safe to call multiple times.
	 *
	 * @return array<string, int|string>
	 */
	public static function run_once(): array {
		global $wpdb;

		$results = array();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- intentional maintenance queries.

		$n                        = $wpdb->query( "DELETE FROM {$wpdb->comments} WHERE comment_approved = 'spam'" );
		$results['spam_comments'] = false === $n ? 0 : (int) $n;

		$n                           = $wpdb->query( "DELETE FROM {$wpdb->comments} WHERE comment_approved = 'trash'" );
		$results['trashed_comments'] = false === $n ? 0 : (int) $n;

		$pending_before                  = gmdate( 'Y-m-d H:i:s', strtotime( '-30 days' ) );
		$n                               = $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->comments} WHERE comment_approved = '0' AND comment_date < %s",
				$pending_before
			)
		);
		$results['old_pending_comments'] = false === $n ? 0 : (int) $n;

		$n                                = $wpdb->query(
			"DELETE cm FROM {$wpdb->commentmeta} cm
			LEFT JOIN {$wpdb->comments} c ON c.comment_ID = cm.comment_id
			WHERE c.comment_ID IS NULL"
		);
		$results['orphaned_comment_meta'] = false === $n ? 0 : (int) $n;

		$timeout_like                  = $wpdb->esc_like( '_transient_timeout_' ) . '%';
		$n                             = $wpdb->query(
			$wpdb->prepare(
				"DELETE a, b FROM {$wpdb->options} a
				INNER JOIN {$wpdb->options} b ON b.option_name = REPLACE( a.option_name, '_transient_timeout_', '_transient_' )
				WHERE a.option_name LIKE %s AND a.option_value < %d",
				$timeout_like,
				time()
			)
		);
		$results['expired_transients'] = false === $n ? 0 : (int) $n;

		$draft_before               = gmdate( 'Y-m-d H:i:s', strtotime( '-7 days' ) );
		$n                          = $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->posts} WHERE post_status = 'auto-draft' AND post_modified < %s",
				$draft_before
			)
		);
		$results['old_auto_drafts'] = false === $n ? 0 : (int) $n;

		$trash_before         = gmdate( 'Y-m-d H:i:s', strtotime( '-30 days' ) );
		$n                    = $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->posts} WHERE post_status = 'trash' AND post_modified < %s",
				$trash_before
			)
		);
		$results['old_trash'] = false === $n ? 0 : (int) $n;

		$n                             = $wpdb->query(
			"DELETE pm FROM {$wpdb->postmeta} pm
			LEFT JOIN {$wpdb->posts} p ON p.ID = pm.post_id
			WHERE p.ID IS NULL"
		);
		$results['orphaned_post_meta'] = false === $n ? 0 : (int) $n;

		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		$results['run_at'] = current_time( 'mysql' );

		$sum_keys = array(
			'spam_comments',
			'trashed_comments',
			'old_pending_comments',
			'orphaned_comment_meta',
			'expired_transients',
			'old_auto_drafts',
			'old_trash',
			'orphaned_post_meta',
		);
		$total    = 0;
		foreach ( $sum_keys as $k ) {
			if ( isset( $results[ $k ] ) && is_int( $results[ $k ] ) ) {
				$total += $results[ $k ];
			}
		}
		$results['total_rows'] = $total;

		update_option( self::RESULTS_OPTION, $results, false );

		return $results;
	}

	/**
	 * @return array<string, int|string>
	 */
	public static function get_last_results(): array {
		$r = get_option( self::RESULTS_OPTION, array() );
		return is_array( $r ) ? $r : array();
	}
}

Meyvora_Speed_DB_Cleanup::init();
