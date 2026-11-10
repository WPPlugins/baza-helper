<?php
/**
 * The filter of a list as the plugin draws it everywhere: one icon, and a pop-up with a group of link choices for each filter. The choice is
 * kept with the person (user meta, see `BazaHelper\Filters`); the behaviour (opening, marking the choice, the dot on the icon, saving) is one
 * script for every screen (`BazaHelperFilterBox` in `assets/js/toast.js`), a screen only listens to the event `baza:filter`.
 *
 * @package BazaHelper
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'baza_helper_filterbox' ) ) {
	/**
	 * The markup of a filter. The first choice of a group is its default (stored as nothing).
	 *
	 * @param string                                                                 $screen Name for the saved choices (`Filters` screen).
	 * @param string                                                                 $prefix Prefix of the saved keys (a card or a list).
	 * @param array<string,array{0:string,1:array<string,string>,2?:string}>        $groups Group name => label, choices (value => text) and, optionally, the way a value is compared (`min` or `eq`).
	 * @return string Trusted markup: every part is escaped here.
	 */
	function baza_helper_filterbox( string $screen, string $prefix, array $groups ): string {
		$on  = false;
		$out = '';

		foreach ( $groups as $name => $group ) {
			$first = (string) array_key_first( $group[1] );
			$saved = \BazaHelper\Filters::get( $screen, $prefix . '_' . $name, '', array_map( 'strval', array_keys( $group[1] ) ) );
			$out  .= '<div class="baza-helper-cr-filtergroup" role="group" data-fb-group="' . esc_attr( (string) $name ) . '" data-fb-op="' . esc_attr( $group[2] ?? 'eq' ) . '" aria-label="' . esc_attr( $group[0] ) . '"><span class="baza-helper-act-poptitle">' . esc_html( $group[0] ) . '</span>';

			foreach ( $group[1] as $value => $text ) {
				$active = ( '' === $saved ? $first : $saved ) === (string) $value;
				$on     = $on || ( $active && (string) $value !== $first );
				$out   .= '<a href="#" class="baza-helper-act-opt' . ( $active ? ' is-active' : '' ) . '" data-fb-opt data-value="' . esc_attr( (string) $value ) . '"><span>' . esc_html( (string) $text ) . '</span></a>';
			}

			$out .= '</div>';
		}

		return '<div class="baza-helper-act-filterbox" data-fb data-fb-screen="' . esc_attr( $screen ) . '" data-fb-prefix="' . esc_attr( $prefix ) . '" data-fb-nonce="' . esc_attr( \BazaHelper\Filters::nonce() ) . '">'
			. '<button type="button" class="bbc-button baza-helper-act-filterbtn" data-fb-toggle aria-haspopup="true" aria-expanded="false" title="' . esc_attr__( 'Filters', 'baza-helper' ) . '" aria-label="' . esc_attr__( 'Filters', 'baza-helper' ) . '">' . baza_helper_ui_icon( 'filter' ) . '<span class="baza-helper-act-filterdot"' . ( $on ? '' : ' hidden' ) . '></span></button>'
			. '<div class="baza-helper-act-pop" role="dialog" aria-label="' . esc_attr__( 'Filters', 'baza-helper' ) . '" hidden>' . $out . '</div></div>';
	}
}
