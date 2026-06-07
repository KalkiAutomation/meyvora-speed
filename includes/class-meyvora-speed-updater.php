<?php
/**
 * Ensures plugin options and version stamp exist on first load.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Meyvora_Speed_Updater
 */
class Meyvora_Speed_Updater {

	/**
	 * If the stored version option is empty or missing, save full defaults.
	 * No migrations — first public release.
	 *
	 * @return void
	 */
	public static function maybe_upgrade(): void {
		$stored = get_option( 'meyvora_speed_version', null );
		if ( null !== $stored && '' !== (string) $stored ) {
			return;
		}

		$defaults = Meyvora_Speed_Options::get_defaults();
		update_option( Meyvora_Speed_Options::OPTION_KEY, Meyvora_Speed_Sanitizer::sanitize_options( $defaults ), true );
		update_option( 'meyvora_speed_version', MEYVORA_SPEED_VERSION, true );
	}
}
