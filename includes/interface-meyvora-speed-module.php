<?php
/**
 * Module interface. Every optimization module must implement this.
 *
 * @package Meyvora_Speed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface Meyvora_Speed_Module_Interface {
	public function __construct( Meyvora_Speed_Options $options );
	public function init(): void;
}
