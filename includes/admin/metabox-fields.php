<?php
/**
 * One look for the plain form fields of the plugin's own meta box (the SEO box) on the post edit screens; other plugins' boxes are left alone.
 *
 * @package BazaHelper
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'admin_enqueue_scripts',
	static function ( string $hook ): void {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		\BazaHelper\Assets::style();
	}
);
