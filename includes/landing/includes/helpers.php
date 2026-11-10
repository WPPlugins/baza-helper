<?php
namespace BazaHelper\Landing;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
function settings(): array {
	$s  = array_replace_recursive( Settings::defaults(), (array) get_option( OPTION, array() ) );
	$id = isset( $GLOBALS['baza_helper_seo_page_id'] ) ? absint( $GLOBALS['baza_helper_seo_page_id'] ) : ( ! is_admin() && is_singular() ? get_queried_object_id() : 0 );
	// A term (the edit screen of a category, a tag or another term; or its archive page) keeps its SEO the same way a post does, in term meta.
	$term_id = isset( $GLOBALS['baza_helper_seo_term_id'] ) ? absint( $GLOBALS['baza_helper_seo_term_id'] ) : ( ! is_admin() && ( is_category() || is_tag() || is_tax() ) ? get_queried_object_id() : 0 );
	if ( ( $term_id || isset( $GLOBALS['baza_helper_seo_term_id'] ) ) && ! $id ) {
		$meta     = $term_id ? get_term_meta( $term_id, '_baza_helper_seo', true ) : array();
		$s['seo'] = array_replace_recursive( Settings::defaults()['seo'], is_array( $meta ) ? $meta : array() );
		return $s;
	}
	if ( $id ) {
		$meta      = get_post_meta( $id, '_baza_helper_seo', true );
		$legacy_id = $s['page_id'] ?: absint( get_option( 'page_on_front' ) );
		$s['seo']  = is_array( $meta ) ? array_replace_recursive( Settings::defaults()['seo'], $meta ) : ( $legacy_id === $id ? $s['seo'] : Settings::defaults()['seo'] );
	}
	return $s;
}
function machine_id( $value ): string {
	return substr( preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) $value ), 0, 80 ); }
function text( $value ): string {
	return sanitize_text_field( is_scalar( $value ) ? (string) $value : '' ); }
function json( $value ): string {
	return (string) wp_json_encode( $value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE ); }
