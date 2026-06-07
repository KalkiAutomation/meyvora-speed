<?php
/**
 * Disable the theme/plugin file editor in wp-admin.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Meyvora_Speed_Disable_File_Editor implements Meyvora_Speed_Module_Interface {

	public function __construct( private Meyvora_Speed_Options $options ) {}

	public function init(): void {
		if ( ! defined( 'DISALLOW_FILE_EDIT' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress core constant.
			define( 'DISALLOW_FILE_EDIT', true );
		}
		// Remove the menu items regardless
		add_action( 'admin_menu', array( $this, 'remove_editor_menus' ), 999 );
	}

	public function remove_editor_menus(): void {
		remove_submenu_page( 'themes.php', 'theme-editor.php' );
		remove_submenu_page( 'plugins.php', 'plugin-editor.php' );
	}
}
