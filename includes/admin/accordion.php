<?php
/**
 * Div accordion for the admin screens (replaces <details>). Behaviour: assets/js/admin/accordion.js.
 *
 * @package BazaHelper
 */

defined( 'ABSPATH' ) || exit;

/**
 * Open an accordion. Echo the body, then call baza_helper_accordion_end().
 *
 * @param string $title Already-translated heading.
 * @param bool   $open  Start expanded.
 */
function baza_helper_accordion_start( $title, $open = false ) {
	static $sequence = 0;
	++$sequence;
	$id = 'baza-helper-acc-' . $sequence . '-php';
	echo '<div class="baza-helper-acc' . ( $open ? ' is-open' : '' ) . '"><div class="baza-helper-acc-head"><button type="button" class="baza-helper-acc-toggle" id="' . esc_attr( $id ) . '-toggle" aria-expanded="' . ( $open ? 'true' : 'false' ) . '" aria-controls="' . esc_attr( $id ) . '"><span class="baza-helper-acc-title">' . esc_html( $title ) . '</span></button></div><div class="baza-helper-acc-panel" id="' . esc_attr( $id ) . '" role="region" aria-labelledby="' . esc_attr( $id ) . '-toggle"' . ( $open ? '' : ' inert' ) . '><div class="baza-helper-acc-inner"><div class="baza-helper-acc-body">';
}

/**
 * Close the accordion opened by baza_helper_accordion_start().
 */
function baza_helper_accordion_end() {
	echo '</div></div></div></div>';
}

/**
 * The same accordion as a string, for markup built in PHP (a timeline, a card of checks).
 *
 * @param string $title_html Title, already escaped (it may carry a <span> with a count).
 * @param string $body_html  Body, already escaped.
 * @param bool   $open       Start expanded.
 * @param string $class      Extra classes of the accordion.
 */
function baza_helper_accordion_html( $title_html, $body_html, $open = false, $class = '' ) {
	static $sequence = 0;
	++$sequence;
	$id = 'baza-helper-acc-' . $sequence . '-html';
	return '<div class="baza-helper-acc' . ( $open ? ' is-open' : '' ) . ( '' !== $class ? ' ' . esc_attr( $class ) : '' ) . '"><div class="baza-helper-acc-head"><button type="button" class="baza-helper-acc-toggle" id="' . esc_attr( $id ) . '-toggle" aria-expanded="' . ( $open ? 'true' : 'false' ) . '" aria-controls="' . esc_attr( $id ) . '"><span class="baza-helper-acc-title">' . $title_html . '</span></button></div><div class="baza-helper-acc-panel" id="' . esc_attr( $id ) . '" role="region" aria-labelledby="' . esc_attr( $id ) . '-toggle"' . ( $open ? '' : ' inert' ) . '><div class="baza-helper-acc-inner"><div class="baza-helper-acc-body">' . $body_html . '</div></div></div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Title and body arrive escaped.
}
