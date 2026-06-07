<?php
/**
 * Limit post revisions stored in the database.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Meyvora_Speed_Limit_Revisions implements Meyvora_Speed_Module_Interface {

	public function __construct( private Meyvora_Speed_Options $options ) {}

	public function init(): void {
		if ( defined( 'WP_POST_REVISIONS' ) && WP_POST_REVISIONS !== true ) {
			return;
		}
		add_filter( 'wp_revisions_to_keep', array( $this, 'limit' ), 10, 2 );
	}

	public function limit( int $num, WP_Post $post ): int {
		$limit = (int) $this->options->get( 'revisions_limit', 5 );
		return max( 0, min( 50, $limit ) );
	}
}
