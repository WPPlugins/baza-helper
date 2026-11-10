<?php
/**
 * Cookie banner settings: defaults, sanitising and the texts for the visitor's language.
 *
 * The settings live inside the Universal Landing option (group "cookie"), so they are saved by the same
 * Analytics & Verification screen as the tracking providers.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CookieBanner {

	/** Text keys a language can override; an empty one falls back to the built-in (translated) string. */
	public const TEXT_KEYS = array( 'title', 'text', 'necessary', 'analytics', 'marketing', 'reject', 'save', 'accept', 'privacy', 'icon' );

	/** Colour keys: empty means "take it from the theme (Baza Theme tokens) or the neutral fallback". */
	public const COLOR_KEYS = array( 'bg', 'text', 'muted', 'border', 'accent', 'accent_text' );

	/** @return array<string,mixed> */
	public static function defaults(): array {
		return array(
			'enabled'           => true,
			'position'          => 'left',
			'start'             => 'open',
			'icon_visibility'   => 'always',
			'icon_after'        => 0,
			'icon_after_unit'   => 'px',
			'icon_show_sections' => '',
			'icon_hide_sections' => '',
			'icon_hide_full'    => false,
			'icon_gap'          => 0,
			'width'             => 340,
			'offset'            => 16,
			'padding'           => 16,
			'radius'            => 12,
			'font_size'         => 13,
			'bg'                => '',
			'text'              => '',
			'muted'             => '',
			'border'            => '',
			'accent'            => '',
			'accent_text'       => '',
			'analytics_default' => false,
			'analytics_first'   => false,
			'marketing_first'   => false,
			'marketing_default' => false,
			'privacy_url'       => '',
			'texts'             => array(),
		);
	}

	/** Built-in strings, translated by the plugin's own language files. */
	public static function builtin(): array {
		return array(
			'title'     => __( 'Cookie preferences', 'baza-helper' ),
			'text'      => __( 'Choose whether analytics and marketing tools may be used. Necessary site features stay available.', 'baza-helper' ),
			'necessary' => __( 'Necessary', 'baza-helper' ),
			'analytics' => __( 'Analytics', 'baza-helper' ),
			'marketing' => __( 'Marketing', 'baza-helper' ),
			'reject'    => __( 'Reject optional', 'baza-helper' ),
			'save'      => __( 'Save choices', 'baza-helper' ),
			'accept'    => __( 'Accept all', 'baza-helper' ),
			'privacy'   => __( 'Privacy policy', 'baza-helper' ),
			'icon'      => __( 'Cookie preferences', 'baza-helper' ),
		);
	}

	/** One CSS selector per line, at most 6, only characters a selector needs. Returns the lines joined by a line break. */
	public static function selectors( string $text ): string {
		$out = array();
		foreach ( array_slice( preg_split( '/\R/', $text ), 0, 6 ) as $line ) {
			$line = trim( preg_replace( '/[^A-Za-z0-9_\-#.\[\]=\'":>~+*(), ]/', '', $line ) );
			if ( '' !== $line ) {
				$out[] = mb_substr( $line, 0, 120 );
			}
		}
		return implode( "\n", array_unique( $out ) );
	}

	/** The attributes that tell the script when to show the icon. @param array<string,mixed> $cookie @return array<string,string> */
	public static function icon_attributes( array $cookie ): array {
		return array(
			'data-icon'       => (string) ( $cookie['icon_visibility'] ?? 'always' ),
			'data-icon-after' => (string) (int) ( $cookie['icon_after'] ?? 0 ),
			'data-icon-unit'  => (string) ( $cookie['icon_after_unit'] ?? 'px' ),
			'data-icon-show'  => wp_json_encode( array_values( array_filter( explode( "\n", (string) ( $cookie['icon_show_sections'] ?? '' ) ) ) ) ),
			'data-icon-hide'  => wp_json_encode( array_values( array_filter( explode( "\n", (string) ( $cookie['icon_hide_sections'] ?? '' ) ) ) ) ),
			'data-icon-hide-full' => ! empty( $cookie['icon_hide_full'] ) ? '1' : '0',
			'data-analytics-first' => ! empty( $cookie['analytics_first'] ) ? '1' : '0',
			'data-marketing-first' => ! empty( $cookie['marketing_first'] ) ? '1' : '0',
			'data-icon-gap'   => (string) (int) ( $cookie['icon_gap'] ?? 0 ),
		);
	}

	/** Clean a posted "cookie" group into the stored shape. */
	public static function sanitize( array $in ): array {
		$out = self::defaults();

		$out['enabled']           = ! empty( $in['enabled'] );
		$out['analytics_default'] = ! empty( $in['analytics_default'] );
		$out['analytics_first']   = ! empty( $in['analytics_first'] );
		$out['marketing_first']   = ! empty( $in['marketing_first'] );
		$out['marketing_default'] = ! empty( $in['marketing_default'] );

		$out['position'] = in_array( $in['position'] ?? '', array( 'left', 'right' ), true ) ? $in['position'] : 'left';
		$out['start']    = in_array( $in['start'] ?? '', array( 'open', 'icon' ), true ) ? $in['start'] : 'open';

		$out['icon_visibility'] = in_array( $in['icon_visibility'] ?? '', array( 'always', 'rules', 'never' ), true ) ? $in['icon_visibility'] : 'always';
		$out['icon_after_unit'] = 'percent' === ( $in['icon_after_unit'] ?? '' ) ? 'percent' : 'px';
		$out['icon_after']      = max( 0, min( 'percent' === $out['icon_after_unit'] ? 100 : 20000, (int) ( $in['icon_after'] ?? 0 ) ) );
		foreach ( array( 'icon_show_sections', 'icon_hide_sections' ) as $key ) {
			$out[ $key ] = self::selectors( (string) ( $in[ $key ] ?? '' ) );
		}
		$out['icon_hide_full'] = ! empty( $in['icon_hide_full'] );
		$out['icon_gap']       = max( 0, min( 600, (int) ( $in['icon_gap'] ?? 0 ) ) );

		foreach ( array(
			'width'     => array( 260, 640 ),
			'offset'    => array( 0, 80 ),
			'padding'   => array( 8, 48 ),
			'radius'    => array( 0, 32 ),
			'font_size' => array( 11, 20 ),
		) as $key => $range ) {
			$value        = isset( $in[ $key ] ) && '' !== $in[ $key ] ? (int) $in[ $key ] : self::defaults()[ $key ];
			$out[ $key ] = max( $range[0], min( $range[1], $value ) );
		}

		foreach ( self::COLOR_KEYS as $key ) {
			$color       = isset( $in[ $key ] ) ? sanitize_hex_color( trim( (string) $in[ $key ] ) ) : '';
			$out[ $key ] = $color ? $color : '';
		}

		$out['privacy_url'] = isset( $in['privacy_url'] ) ? esc_url_raw( trim( (string) $in['privacy_url'] ), array( 'http', 'https' ) ) : '';

		$texts = array();
		foreach ( is_array( $in['texts'] ?? null ) ? $in['texts'] : array() as $locale => $row ) {
			$locale = (string) $locale;
			if ( 'default' !== $locale && ! preg_match( '/^[a-z]{2,3}(_[A-Za-z0-9]{2,8}){0,2}$/', $locale ) ) {
				continue;
			}
			$clean = array();
			foreach ( self::TEXT_KEYS as $key ) {
				$value = is_array( $row ) && isset( $row[ $key ] ) && is_scalar( $row[ $key ] ) ? sanitize_textarea_field( (string) $row[ $key ] ) : '';
				if ( '' !== $value ) {
					$clean[ $key ] = mb_substr( $value, 0, 600 );
				}
			}
			if ( $clean ) {
				$texts[ $locale ] = $clean;
			}
		}
		$out['texts'] = $texts;

		return $out;
	}

	/**
	 * The languages a text can be written for: the site's own, English, the installed ones and the languages
	 * of Polylang or WPML when one of them runs.
	 *
	 * @return array<string,string> locale => label
	 */
	public static function locales(): array {
		$codes = array( get_locale(), 'en_US' );
		foreach ( get_available_languages() as $code ) {
			$codes[] = $code;
		}
		if ( function_exists( 'pll_languages_list' ) ) {
			foreach ( (array) pll_languages_list( array( 'fields' => 'locale' ) ) as $code ) {
				$codes[] = $code;
			}
		}
		if ( has_filter( 'wpml_active_languages' ) ) {
			$wpml = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own hook.
			foreach ( (array) $wpml as $lang ) {
				if ( ! empty( $lang['default_locale'] ) ) {
					$codes[] = $lang['default_locale'];
				}
			}
		}
		$out = array();
		foreach ( array_unique( array_filter( array_map( 'strval', $codes ) ) ) as $code ) {
			$out[ $code ] = self::label( $code );
		}
		return $out;
	}

	private static function label( string $locale ): string {
		if ( class_exists( '\Locale' ) ) {
			$name = \Locale::getDisplayName( $locale, $locale );
			if ( is_string( $name ) && '' !== $name && $name !== $locale ) {
				return ucfirst( $name ) . ' (' . $locale . ')';
			}
		}
		return $locale;
	}

	/**
	 * The strings for the visitor's language: an exact locale, then the same language (de for de_AT),
	 * then the "default" set, then the built-in ones.
	 *
	 * @param array<string,mixed> $cookie The stored group.
	 * @return array<string,string>
	 */
	public static function texts( array $cookie, string $locale = '' ): array {
		$locale = '' !== $locale ? $locale : determine_locale();
		$saved  = is_array( $cookie['texts'] ?? null ) ? $cookie['texts'] : array();
		$lang   = strtok( $locale, '_' );
		$out    = self::builtin();

		$rows = array( $saved['default'] ?? array() );
		foreach ( $saved as $code => $row ) {
			if ( 'default' !== $code && strtok( (string) $code, '_' ) === $lang ) {
				$rows[] = $row;
			}
		}
		$rows[] = $saved[ $locale ] ?? array();

		foreach ( $rows as $row ) {
			foreach ( (array) $row as $key => $value ) {
				if ( '' !== $value && isset( $out[ $key ] ) ) {
					$out[ $key ] = (string) $value;
				}
			}
		}
		return $out;
	}

	/** Inline custom properties for the wrapper; only the set ones, so the theme tokens stay the fallback. */
	public static function style( array $c ): string {
		$vars = array(
			'--baza-helper-cookie-w'      => (int) $c['width'] . 'px',
			'--baza-helper-cookie-off'    => (int) $c['offset'] . 'px',
			'--baza-helper-cookie-pad'    => (int) $c['padding'] . 'px',
			'--baza-helper-cookie-r'      => (int) $c['radius'] . 'px',
			'--baza-helper-cookie-fs'     => (int) $c['font_size'] . 'px',
		);
		$map  = array(
			'bg'          => '--baza-helper-cookie-bg',
			'text'        => '--baza-helper-cookie-text',
			'muted'       => '--baza-helper-cookie-muted',
			'border'      => '--baza-helper-cookie-border',
			'accent'      => '--baza-helper-cookie-accent',
			'accent_text' => '--baza-helper-cookie-accent-text',
		);
		foreach ( $map as $key => $var ) {
			if ( ! empty( $c[ $key ] ) ) {
				$vars[ $var ] = $c[ $key ];
			}
		}
		// A chosen text colour carries the muted text and the border with it, so they never clash with a new background.
		if ( ! empty( $c['text'] ) ) {
			if ( empty( $c['muted'] ) ) {
				$vars['--baza-helper-cookie-muted'] = 'color-mix(in srgb, ' . $c['text'] . ' 72%, transparent)';
			}
			if ( empty( $c['border'] ) ) {
				$vars['--baza-helper-cookie-border'] = 'color-mix(in srgb, ' . $c['text'] . ' 24%, transparent)';
			}
		}
		$css = '';
		foreach ( $vars as $name => $value ) {
			$css .= $name . ':' . $value . ';';
		}
		return $css;
	}
}
