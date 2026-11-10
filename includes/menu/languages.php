<?php
/**
 * Languages for the menu studio and the menu on the site, from whichever multilingual plugin is active:
 * WPML, Polylang or TranslatePress; without one, an optional "en:English, de:Deutsch" list (the
 * `header_lang_list` setting Baza Theme keeps) and the visitor's `baza_helper_lang` cookie.
 *
 * @package BazaHelper
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Active languages from the first source that has any.
 *
 * @return array<int,array{code:string,name:string,url:string,is_current:bool,flag:string}>
 */
function baza_helper_menu_languages(): array {
	$out = array();

	if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
		$raw = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own hook.
		foreach ( is_array( $raw ) ? $raw : array() as $item ) {
			$out[] = array(
				'code'       => (string) ( $item['language_code'] ?? '' ),
				'name'       => (string) ( $item['translated_name'] ?? $item['native_name'] ?? '' ),
				'url'        => (string) ( $item['url'] ?? '' ),
				'is_current' => ! empty( $item['active'] ),
				'flag'       => (string) ( $item['country_flag_url'] ?? '' ),
			);
		}
	}

	if ( ! $out && function_exists( 'pll_the_languages' ) ) {
		$raw = pll_the_languages(
			array(
				'raw'          => 1,
				'hide_current' => 0,
			)
		);
		foreach ( is_array( $raw ) ? $raw : array() as $item ) {
			$out[] = array(
				'code'       => (string) ( $item['slug'] ?? '' ),
				'name'       => (string) ( $item['name'] ?? '' ),
				'url'        => (string) ( $item['url'] ?? '' ),
				'is_current' => ! empty( $item['current_lang'] ),
				'flag'       => (string) ( $item['flag'] ?? '' ),
			);
		}
	}

	if ( ! $out && class_exists( 'TRP_Translate_Press' ) ) {
		$settings = get_option( 'trp_settings' );
		$codes    = is_array( $settings ) ? (array) ( $settings['translation-languages'] ?? array() ) : array();
		$names    = is_array( $settings ) ? (array) ( $settings['url-slugs'] ?? array() ) : array();
		$default  = is_array( $settings ) ? (string) ( $settings['default-language'] ?? '' ) : '';
		$current  = function_exists( 'trp_get_current_language' ) ? trp_get_current_language() : $default;
		foreach ( $codes as $code ) {
			$code = (string) $code;
			if ( '' === $code ) {
				continue;
			}
			$out[] = array(
				'code'       => $code,
				'name'       => (string) ( $names[ $code ] ?? $code ),
				'url'        => '',
				'is_current' => ( $code === $current ),
				'flag'       => '',
			);
		}
	}

	if ( ! $out ) {
		$out = baza_helper_menu_cookie_languages();
	}

	return array_values( array_filter( $out, static fn( array $lang ): bool => '' !== $lang['code'] ) );
}

/**
 * The "en:English, es:Español" fallback (setting `header_lang_list`).
 *
 * @return array<int,array{code:string,name:string,url:string,is_current:bool,flag:string}>
 */
function baza_helper_menu_cookie_languages(): array {
	$config = trim( (string) baza_helper_setting( 'header_lang_list', '' ) );
	if ( '' === $config ) {
		return array();
	}
	$cookie  = isset( $_COOKIE['baza_helper_lang'] ) ? sanitize_key( wp_unslash( $_COOKIE['baza_helper_lang'] ) ) : '';
	$current = $cookie ? $cookie : substr( get_locale(), 0, 2 );
	$out     = array();
	$found   = false;
	foreach ( explode( ',', $config ) as $pair ) {
		$parts = explode( ':', trim( $pair ), 2 );
		$code  = sanitize_key( trim( $parts[0] ) );
		if ( '' === $code ) {
			continue;
		}
		$name  = sanitize_text_field( trim( $parts[1] ?? '' ) );
		$is    = $code === $current;
		$found = $found || $is;
		$out[] = array(
			'code'       => $code,
			'name'       => '' !== $name ? $name : strtoupper( $code ),
			'url'        => add_query_arg( 'lang', $code, remove_query_arg( 'lang' ) ),
			'is_current' => $is,
			'flag'       => '',
		);
	}
	if ( ! $found && $out ) {
		$out[0]['is_current'] = true;
	}
	return $out;
}

/** The language code this request is shown in ('' when no languages are configured). */
function baza_helper_menu_current_lang(): string {
	$langs = baza_helper_menu_languages();
	foreach ( $langs as $lang ) {
		if ( ! empty( $lang['is_current'] ) ) {
			return (string) $lang['code'];
		}
	}
	return (string) ( $langs[0]['code'] ?? '' );
}

/** The site's own default language: the menu studio opens each item on it. */
function baza_helper_menu_default_lang(): string {
	if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
		$default = apply_filters( 'wpml_default_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own hook.
		if ( $default ) {
			return (string) $default;
		}
	}
	if ( function_exists( 'pll_default_language' ) && pll_default_language() ) {
		return (string) pll_default_language();
	}
	if ( class_exists( 'TRP_Translate_Press' ) ) {
		$settings = get_option( 'trp_settings' );
		$default  = is_array( $settings ) ? (string) ( $settings['default-language'] ?? '' ) : '';
		if ( '' !== $default ) {
			return $default;
		}
	}
	$langs = baza_helper_menu_languages();
	return (string) ( $langs[0]['code'] ?? '' );
}
