<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * How Baza Helper meets the booking calendar's admin screens.
 *
 * The admin shell mode (the stripped WordPress sidebar, the burger drawer, "Switch to WordPress" / "Switch to Baza Theme", the per-user
 * mode) is not here: it belongs to Baza Theme (inc/admin-shell.php there). The helper only styles the calendar's screens and tells the
 * theme where its own full-width screens are.
 */

/** Whoever may see the calendar's screens in the helper's styling: the plugin's administrators and the calendar's managers. */
function baza_helper_can_style_bbc_screens(): bool {
	return \BazaHelper\Access::can() || current_user_can( baza_helper_plugin_cap( 'admin_manage' ) );
}

add_action(
	'admin_enqueue_scripts',
	static function (): void {
		if ( ! baza_helper_can_style_bbc_screens() ) {
			return;
		}
		\BazaHelper\Assets::style();
	}
);

add_filter(
	'admin_body_class',
	static function ( string $classes ): string {
		if ( ! baza_helper_can_style_bbc_screens() ) {
			return $classes;
		}
		// Plugin-owned markup keeps its original class; add our styling marker at this boundary.
		if ( false !== strpos( $classes, 'baza-booking-calendar-body' ) || baza_helper_plugin_call( 'is_plugin_admin_page' ) ) {
			$classes .= ' baza-helper-body';
		}
		return $classes;
	},
	1000
);

// The tracking screen needs the full WordPress sidebar (Elementor and the editors link out of it): the theme's shell stands aside there.
add_filter(
	'bbc_theme_shell_suspended',
	static function ( $suspended ) {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen selection.
		return $suspended || 'baza-helper-tracking' === $page;
	}
);

// Screens of the helper that sit in the shell: the theme adds its shell marker to them.
add_filter(
	'bbc_theme_shell_pages',
	static function ( array $pages ): array {
		$pages[] = 'baza-helper';
		return $pages;
	}
);
