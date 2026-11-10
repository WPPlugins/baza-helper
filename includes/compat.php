<?php
/**
 * Small helpers the moved modules expect from the theme. Each is defined only if the active theme
 * has not already defined it, so Baza Theme and any other theme both work.
 *
 * @package BazaHelper
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Defined late (after the theme has loaded its own, fuller version) and only if still missing.
add_action(
	'after_setup_theme',
	static function (): void {
		if ( function_exists( 'baza_helper_setting' ) ) {
			return;
		}

		/**
		 * A Baza Theme setting, or the default when the theme is not active.
		 *
		 * @param string $key     Setting name.
		 * @param mixed  $default Fallback.
		 * @return mixed
		 */
		function baza_helper_setting( string $key, $default = '' ) {
			$saved = get_option( baza_helper_theme_contract( 'option', 'settings' ), array() );

			return is_array( $saved ) && array_key_exists( $key, $saved ) ? $saved[ $key ] : $default;
		}
	},
	999
);

require_once __DIR__ . '/admin/ui-icon-set.php';

if ( ! function_exists( 'baza_helper_number' ) ) {
	/**
	 * A number in the format of the language (thousands and decimal separators), as plain text. number_format_i18n() gives the thousands
	 * separator of some languages (Russian, Ukrainian, French) as the entity "&nbsp;"; printed through esc_html() or textContent that
	 * shows as the letters "&nbsp;" ("1&nbsp;435"). Here the entity is turned into the real non-breaking space, safe to escape and to print.
	 */
	function baza_helper_number( $number, int $decimals = 0 ): string {
		return html_entity_decode( number_format_i18n( $number, $decimals ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}
}

if ( ! function_exists( 'baza_helper_ui_icon' ) ) {
	/** A single trusted glyph of the plugin's icon set (see admin/ui-icon-set.php); an inline svg needs no xmlns. */
	function baza_helper_ui_icon( string $name, int $size = 24, string $class_name = '' ): string {
		$set  = baza_helper_ui_icon_set();
		$name = 'chevron' === $name ? 'chevron-down' : $name;
		if ( ! isset( $set[ $name ] ) ) {
			return '';
		}
		$size  = max( 8, min( 64, $size ) );
		$class = '' === $class_name ? '' : ' class="' . esc_attr( $class_name ) . '"';
		return '<svg' . $class . ' width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $set[ $name ] . '</svg>';
	}
}
