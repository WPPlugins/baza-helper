<?php
/**
 * Helper `hide-mobile-bar`: the WordPress toolbar is not shown on a phone-sized screen of the site (up to 782px, where WordPress itself switches
 * to its big touch toolbar). For testing the site as a visitor sees it, without logging out. The toolbar stays on wider screens and in the admin;
 * the page loses the gap WordPress reserves for it. Off by default.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class HideMobileBar {

	/** The width WordPress itself treats as "mobile" for the toolbar. */
	private const MAX_WIDTH = 782;

	public static function boot(): void {
		// After WordPress prints its own "html { margin-top }" rule (priority 10), so the later rule wins.
		add_action( 'wp_head', array( self::class, 'print_css' ), 99999 );
	}

	public static function print_css(): void {
		if ( is_admin() || ! is_admin_bar_showing() || ! class_exists( '\\BazaHelper\\Helpers' ) || ! Helpers::enabled( 'hide-mobile-bar' ) ) {
			return;
		}

		// The responsive rule is printed in the page itself, so it works as the window is resized, not only at load. The bar's height variable is
		// zero too: a theme that reads it (a sticky header under the bar) must not keep leaving the room.
		wp_register_style( 'baza-helper-hide-mobile-bar', false, array(), BAZA_HELPER_VERSION );
		wp_add_inline_style(
			'baza-helper-hide-mobile-bar',
			sprintf(
				'@media screen and (max-width:%1$dpx){#wpadminbar{display:none!important}html,html.wp-toolbar{margin-top:0!important;padding-top:0!important}body.admin-bar{--wp-admin--admin-bar--height:0px}:root{--wp-admin--admin-bar--height:0px}}',
				(int) self::MAX_WIDTH
			)
		);
		wp_print_styles( 'baza-helper-hide-mobile-bar' );
	}
}

HideMobileBar::boot();
