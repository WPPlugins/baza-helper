<?php
/**
 * Tooltip: one bubble for the whole admin (`assets/js/admin/tooltip.js`, `assets/scss/_tooltip.scss`).
 *
 * Markup: `data-baza-helper-tip="Text"` on any element (`data-baza-helper-tip-place="top|bottom|start|end"`); inside the plugin's pages a plain
 * `title=""` is taken over by the script. PHP: `Tooltip::enqueue()` on a screen that has none of the plugin's pages' own loading
 * (the WordPress list screens where the drag handles are). The plugin's own pages get it by themselves.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class Tooltip {

	public static function boot(): void {
		add_action( 'admin_enqueue_scripts', array( self::class, 'maybe_enqueue' ), 20 );
	}

	/** The plugin's own pages: the settings screen and every submenu page under it. */
	public static function maybe_enqueue( string $hook ): void {
		if ( 'toplevel_page_baza-helper' === $hook || 0 === strpos( $hook, 'baza-helper_page_' ) ) {
			Assets::admin();
		}
	}

	/** The script alone, for a WordPress screen that does not load the plugin's core bundle (which carries it). */
	public static function enqueue(): void {
		Assets::script( 'tooltip', false );
	}
}

Tooltip::boot();
