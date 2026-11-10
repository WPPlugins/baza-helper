<?php
/**
 * Baza Booking Calendar's classes, functions, constants and hooks, asked for by short name, and the few identifiers of
 * other products Baza Helper has to know. This file is the ONLY place that names them; everything else in the plugin
 * speaks `baza_helper_` / `BazaHelper` and asks here.
 *
 * Baza Booking Calendar (3.2 and newer) names its global functions baza_bc_*, its constants BAZABC_* and the hooks it
 * fires baza_bc_*, and keeps its classes in the BazaBookingCalendar namespace.
 *
 * @package BazaHelper
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'baza_helper_plugin_is_current' ) ) {
	/** Whether the booking calendar is installed. */
	function baza_helper_plugin_is_current(): bool {
		return function_exists( 'baza_bc_format_price' ) || defined( 'BAZABC_VERSION' );
	}
}

if ( ! function_exists( 'baza_helper_plugin_class' ) ) {
	/**
	 * One of the plugin's classes by its short name (Users, LoyaltyPrograms ...), from the BazaBookingCalendar
	 * namespace. '' when the plugin does not have it.
	 */
	function baza_helper_plugin_class( string $name ): string {
		$namespaced = 'BazaBookingCalendar\\' . $name;

		return class_exists( $namespaced ) ? $namespaced : '';
	}
}

if ( ! function_exists( 'baza_helper_plugin_function' ) ) {
	/** The plugin's global function by short name (booking_calendar, price_html ...), or ''. */
	function baza_helper_plugin_function( string $name ): string {
		foreach ( array( 'baza_bc_', 'baza_' ) as $prefix ) {
			if ( function_exists( $prefix . $name ) ) {
				return $prefix . $name;
			}
		}

		return '';
	}
}

if ( ! function_exists( 'baza_helper_plugin_call' ) ) {
	/** The plugin's function called by short name; null when the plugin does not have it. */
	function baza_helper_plugin_call( string $name, ...$args ) {
		$function = baza_helper_plugin_function( $name );

		return '' === $function ? null : $function( ...$args );
	}
}

if ( ! function_exists( 'baza_helper_plugin_defined' ) ) {
	/** Whether the plugin defines this constant (PLUGIN_DIR, VERSION ...). */
	function baza_helper_plugin_defined( string $name ): bool {
		return defined( 'BAZABC_' . $name );
	}
}

if ( ! function_exists( 'baza_helper_plugin_const' ) ) {
	/** A constant of the plugin by short name, or $default. */
	function baza_helper_plugin_const( string $name, $default = null ) {
		return defined( 'BAZABC_' . $name ) ? constant( 'BAZABC_' . $name ) : $default;
	}
}

if ( ! function_exists( 'baza_helper_plugin_hook' ) ) {
	/** A hook the plugin fires, by short name (get_services, before_header ...). */
	function baza_helper_plugin_hook( string $name ): string {
		return 'baza_bc_' . $name;
	}
}

if ( ! function_exists( 'baza_helper_plugin_option' ) ) {
	/** One of the plugin's general settings (its GENERAL_OPTIONS_DATA), or the default. */
	function baza_helper_plugin_option( string $key, $default = null ) {
		$options = baza_helper_plugin_const( 'GENERAL_OPTIONS_DATA' );

		return is_array( $options ) && array_key_exists( $key, $options ) ? $options[ $key ] : $default;
	}
}

if ( ! function_exists( 'baza_helper_plugin_cap' ) ) {
	/**
	 * A capability of the booking calendar by short name. Its manager role carries `bbc_admin_manage` in the database,
	 * so that literal is kept HERE (and only here) until the booking calendar renames it.
	 */
	function baza_helper_plugin_cap( string $name ): string {
		return 'admin_manage' === $name ? 'bbc_admin_manage' : $name;
	}
}

if ( ! function_exists( 'baza_helper_theme_contract' ) ) {
	/**
	 * What Baza Theme calls things that Baza Helper watches or reads. Asked by short name; '' when unknown. The theme
	 * keeps these names until it is renamed, and this is the only place that spells them.
	 *
	 * @param string $kind option | hook.
	 * @param string $name Short name.
	 */
	function baza_helper_theme_contract( string $kind, string $name ): string {
		$map = array(
			'option' => array(
				'settings' => 'bbc_theme_settings',
				'widgets'  => 'bbc_theme_widgets',
			),
			'hook'   => array(
				'faq_rendered' => 'bbc_theme_faq_rendered',
				'js_config'    => 'bbc_theme_js_config',
			),
		);
		return $map[ $kind ][ $name ] ?? '';
	}
}

if ( ! function_exists( 'baza_helper_theme_accessible_markup' ) ) {
	/** Baza Theme's accessibility pass over a piece of HTML (`baza_theme_accessible_markup`), or the HTML as it is. */
	function baza_helper_theme_accessible_markup( string $html ): string {
		return function_exists( 'baza_theme_accessible_markup' ) ? baza_theme_accessible_markup( $html ) : $html;
	}
}

if ( ! function_exists( 'baza_theme_cookie_consent_enabled' ) ) {
	/** The name Baza Theme's footer still asks for; the answer comes from Baza Helper's own function. */
	function baza_theme_cookie_consent_enabled(): bool { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Baza Theme's own name, kept here on purpose.
		return function_exists( 'baza_helper_cookie_consent_enabled' ) && baza_helper_cookie_consent_enabled();
	}
}

if ( ! function_exists( 'baza_helper_legacy_flag' ) ) {
	/** Whether a recovery constant is set under the name releases before the rename documented (`BAZA_THEME_<NAME>`). */
	function baza_helper_legacy_flag( string $name ): bool {
		return defined( 'BAZA_THEME_' . $name ) && (bool) constant( 'BAZA_THEME_' . $name );
	}
}

if ( ! function_exists( 'baza_helper_plugin_image_url' ) ) {
	/** URL of one of the booking calendar's images by short name (resize ...), or ''. */
	function baza_helper_plugin_image_url( string $name ): string {
		$files = array( 'resize' => 'bbc-resize.svg' );

		// The calendar plugin says where it is (its own constant); nothing is guessed from a folder name.
		return isset( $files[ $name ] ) && defined( 'BAZABC_PLUGIN_DIR' ) ? plugin_dir_url( BAZABC_PLUGIN_DIR . 'baza-booking-calendar.php' ) . 'assets/images/' . $files[ $name ] : '';
	}
}
