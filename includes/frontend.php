<?php
/**
 * The plugin's front-end stylesheet that every page gets: the picture wrapper and the cookie banner (see includes/assets.php).
 *
 * @package BazaHelper
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'wp_enqueue_scripts',
	static function (): void {
		\BazaHelper\Assets::front( 'front' );
	}
);
