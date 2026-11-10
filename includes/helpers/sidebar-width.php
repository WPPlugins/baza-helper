<?php
/**
 * Helper `sidebar-width`: in the block editor the settings sidebar (Page / Block) can be made wider or narrower by dragging its left edge. The width is kept
 * for the user (user meta), so it is the same in every browser and every editor screen; a double click on the edge puts the usual width back.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class SidebarWidth {

	public const META      = 'baza_helper_sidebar_width';
	public const META_LEFT = 'baza_helper_sidebar_width_left';
	public const MIN  = 280;
	public const MAX  = 900;

	public static function boot(): void {
		add_action( 'enqueue_block_editor_assets', array( self::class, 'enqueue' ) );
		add_filter( 'admin_body_class', array( self::class, 'body_class' ) );
		add_action( 'wp_ajax_baza_helper_sidebar_width_save', array( self::class, 'ajax_save' ) );
	}

	/** The width this user chose for the settings sidebar (right) or the left panel (list view, inserter), or 0 for the usual one. */
	public static function width( string $side = 'right' ): int {
		$width = (int) get_user_meta( get_current_user_id(), 'left' === $side ? self::META_LEFT : self::META, true );

		return $width >= self::MIN ? min( self::MAX, $width ) : 0;
	}

	private static function on(): bool {
		return class_exists( '\\BazaHelper\\Helpers' ) && Helpers::enabled( 'sidebar-width' ) && current_user_can( 'edit_posts' );
	}

	/**
	 * The class that makes the saved width apply from the first paint (the script then only adds the handle).
	 *
	 * @param string $classes Body classes of the admin, as a string.
	 */
	public static function body_class( $classes ): string {
		$classes = (string) $classes;
		$screen  = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( $screen && method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor() && self::on() ) {
			// The width classes are put by the script when the sidebar is open (see editor-sidebar-width.js); a width forced during the opening animation made it vanish.
		}

		return $classes;
	}

	public static function enqueue(): void {
		if ( ! self::on() ) {
			return;
		}

		// A way to find what breaks an editor screen: `&sbw=off` (nothing of this helper), `&sbw=css` (only its style rules), `&sbw=js` (only its script, with
		// no handle), `&sbw=handle` (script and handle, no style rules), `&sbw=debug` (all, with a small readout of the sidebar's widths in the corner). Only reads a word from the address, changes nothing.
		$debug = isset( $_GET['sbw'] ) ? sanitize_key( wp_unslash( $_GET['sbw'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A diagnostic switch that only turns parts of the helper off.
		if ( 'off' === $debug ) {
			return;
		}

		$width = self::width();
		$left  = self::width( 'left' );
		wp_register_style( 'baza-helper-sidebar-width', false, array(), BAZA_HELPER_VERSION );
		wp_enqueue_style( 'baza-helper-sidebar-width' );
		if ( 'js' === $debug ) {
			wp_add_inline_style( 'baza-helper-sidebar-width', '' );
		} else {
			self::inline_css( $width, $left, 'handle' === $debug );
		}
		if ( 'css' === $debug ) {
			return;
		}
		\BazaHelper\Assets::editor( 'editor-sidebar-width' );
		wp_localize_script(
			'baza-helper-editor-sidebar-width',
			'bazaHelperSidebarWidth',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'baza_helper_sidebar_width' ),
				'width'   => $width,
				'left'    => $left,
				'min'     => self::MIN,
				'max'     => self::MAX,
				'label'   => __( 'Drag to change the width of the sidebar. Double click puts the usual width back.', 'baza-helper' ),
				'debug'   => $debug,
			)
		);
	}

	/** The style rules of the helper: the width of the sidebar and the look of the handle. @param int $left Width of the left panel. @param bool $handle_only Only the handle (a diagnostic). */
	private static function inline_css( int $width, int $left, bool $handle_only ): void {
		wp_add_inline_style(
			'baza-helper-sidebar-width',
			( $handle_only ? '' : '@media (min-width:782px){body.baza-helper-sbl :is(.editor-list-view-sidebar,.block-editor-inserter__main-area .block-editor-tabbed-sidebar){width:var(--baza-helper-sbl)!important;min-width:var(--baza-helper-sbl)!important;max-width:none!important}}@media (min-width:782px){body.baza-helper-sbw :is(.interface-complementary-area__fill,.interface-complementary-area){width:var(--baza-helper-sbw)!important;min-width:var(--baza-helper-sbw)!important;max-width:none!important}}' )
			. '.baza-helper-sbw-handle{position:fixed;z-index:100001;inline-size:8px;margin:0;padding:0;border:0;background:transparent;cursor:col-resize;touch-action:none}'
			. '.baza-helper-sbw-handle::after{content:"";position:absolute;inset-block:0;inset-inline-start:3px;inline-size:2px;background:transparent;transition:background .12s ease}'
			. '.baza-helper-sbw-handle:hover::after,.baza-helper-sbw-handle:focus-visible::after,.baza-helper-sbw-handle.is-drag::after{background:#f5c400}'
			. 'body.baza-helper-sbw-drag{cursor:col-resize;user-select:none}'
			. '@media (max-width:781px){.baza-helper-sbw-handle{display:none}}'
		);
	}

	public static function ajax_save(): void {
		check_ajax_referer( 'baza_helper_sidebar_width', 'nonce' );

		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'baza-helper' ) ), 403 );
		}

		$width = isset( $_POST['width'] ) ? absint( wp_unslash( $_POST['width'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked above.
		$side  = isset( $_POST['side'] ) && 'left' === sanitize_key( wp_unslash( $_POST['side'] ) ) ? self::META_LEFT : self::META; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked above.

		if ( $width < self::MIN ) {
			delete_user_meta( get_current_user_id(), $side );
			wp_send_json_success( array( 'width' => 0 ) );
		}

		$width = min( self::MAX, $width );
		update_user_meta( get_current_user_id(), $side, $width );
		wp_send_json_success( array( 'width' => $width ) );
	}
}

SidebarWidth::boot();
