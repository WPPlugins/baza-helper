<?php
/**
 * The pager under a list: an empty navigation that assets/js/admin/pager.js draws (Previous, the page numbers with ellipses, Next). One
 * markup for every list in the admin. The key names the list: the screen that owns it listens for "baza-helper:page" on the pager.
 *
 * @package BazaHelper
 */

defined( 'ABSPATH' ) || exit;

/**
 * Prints the pager of one list, hidden until the script finds more than one page.
 *
 * @param string $key   The list it turns (data-pager). Unique on the screen.
 * @param int    $pages Pages the server found on the first draw (0 when the script finds them).
 */
function baza_helper_pager( string $key, int $pages = 0 ): void {
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every part is escaped here.
	echo '<nav class="baza-helper-pager" data-pager="' . esc_attr( $key ) . '"' . ( $pages > 0 ? ' data-pages="' . esc_attr( (string) $pages ) . '"' : '' )
		. ' data-prev="' . esc_attr__( 'Previous page', 'baza-helper' ) . '" data-next="' . esc_attr__( 'Next page', 'baza-helper' ) . '"'
		. ' aria-label="' . esc_attr__( 'Pages', 'baza-helper' ) . '" hidden></nav>';
}
