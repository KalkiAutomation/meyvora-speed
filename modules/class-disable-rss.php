<?php
/**
 * Disable RSS feed links from head and redirect feed URLs to homepage.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Meyvora_Speed_Disable_RSS implements Meyvora_Speed_Module_Interface {

	public function __construct( private Meyvora_Speed_Options $options ) {}

	public function init(): void {
		remove_action( 'wp_head', 'feed_links', 2 );
		remove_action( 'wp_head', 'feed_links_extra', 3 );
		add_action( 'do_feed', array( $this, 'redirect_feed' ), 1 );
		add_action( 'do_feed_rdf', array( $this, 'redirect_feed' ), 1 );
		add_action( 'do_feed_rss', array( $this, 'redirect_feed' ), 1 );
		add_action( 'do_feed_rss2', array( $this, 'redirect_feed' ), 1 );
		add_action( 'do_feed_atom', array( $this, 'redirect_feed' ), 1 );
	}

	public function redirect_feed(): void {
		wp_safe_redirect( home_url(), 301 );
		exit;
	}
}
