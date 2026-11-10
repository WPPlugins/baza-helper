<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Runs a page rewriter on the finished HTML and never lets it break the page: an exception, or an empty result for a non-empty page
 * (a regular expression that hit PHP's backtrack / JIT limit returns null and a cast turns it into ''), gives the original HTML back.
 */
function baza_helper_guard_html( callable $rewrite, string $html ): string {
	// WordPress's own top bar is left out: its pictures (the avatar, the icons) are not the site's content, so no rewriter changes their
	// markup, sizes or loading. It is put aside under a mark and put back after the rewrite.
	$mark = '<!--baza-helper-admin-bar-->';
	$span = baza_helper_admin_bar_span( $html );
	$bar  = '';
	$page = $html;
	if ( $span && false === strpos( $html, $mark ) ) {
		$bar  = substr( $html, $span[0], $span[1] );
		$page = substr( $html, 0, $span[0] ) . $mark . substr( $html, $span[0] + $span[1] );
	}
	try {
		$out = $rewrite( $page );
	} catch ( \Throwable $error ) {
		return $html; }
	if ( ! is_string( $out ) || ( '' === $out && '' !== $html ) ) {
		return $html;
	}
	return '' !== $bar && false !== strpos( $out, $mark ) ? str_replace( $mark, $bar, $out ) : ( '' !== $bar ? $html : $out );
}
/** Where the admin bar block (<div id="wpadminbar" ...> to its closing tag) sits in a page: [offset, length], or null when it is not there. */
function baza_helper_admin_bar_span( string $html ): ?array {
	$start = strpos( $html, '<div id="wpadminbar"' );
	if ( false === $start || ! preg_match_all( '~<div\b|</div>~i', $html, $tags, PREG_OFFSET_CAPTURE, $start ) ) {
		return null;
	}
	$depth = 0;
	foreach ( $tags[0] as $tag ) {
		$depth += 0 === strcasecmp( substr( $tag[0], 0, 2 ), '</' ) ? -1 : 1;
		if ( 0 === $depth ) {
			return array( $start, $tag[1] + strlen( $tag[0] ) - $start );
		}
	}
	return null;
}
/** Normalize this site's asset URLs without rewriting unrelated CDN origins. */
function baza_helper_asset_url( string $url ): string {
	$home  = wp_parse_url( home_url( '/' ) );
	$asset = wp_parse_url( $url );
	if ( ( is_ssl() || ( $home['scheme'] ?? '' ) === 'https' || ( is_admin() && force_ssl_admin() ) ) && strtolower( $asset['host'] ?? '' ) === strtolower( $home['host'] ?? '' ) && ( $asset['port'] ?? null ) === ( $home['port'] ?? null ) ) {
		return set_url_scheme( $url, 'https' );
	}
	return $url;
}
