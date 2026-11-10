<?php
/**
 * The language of the Baza Helper screens follows the address: wp-admin/admin.php?page=baza-helper&lang=ru&section=dashboard.
 *
 * Multilingual plugins that put the language of the admin into the address as `lang` (WPML, Polylang, qTranslate-XT, WP Multilang and
 * the like) send `lang=ru` (or `ru_RU`, `ru-RU`); the plugins that keep the language in the path of the site (TranslatePress, Weglot,
 * GTranslate) do not touch the admin address at all. Only the texts of Baza Helper are switched, not the admin of WordPress: the
 * language is matched against the translations the plugin has (languages/baza-helper-*.mo) and the choice is remembered for the
 * session in a cookie, so the ajax calls of the page (which carry no `lang`) answer in the same language. `lang=en` shows the English
 * source texts; `all` and a code the plugin has no translation for change nothing.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class UiLanguage {

	private const COOKIE = 'baza_helper_ui_lang';

	/** Codes that are not the code WordPress uses. */
	private const ALIASES = array( 'ua' => 'uk' );

	public static function boot(): void {
		add_action( 'init', array( self::class, 'apply' ), 1 );
	}

	/** The locales the plugin has a translation for: ['ru_RU', 'uk', ...]. */
	public static function available(): array {
		$out = array();
		foreach ( (array) glob( BAZA_HELPER_DIR . 'languages/baza-helper-*.mo' ) as $file ) {
			$out[] = substr( basename( (string) $file, '.mo' ), strlen( 'baza-helper-' ) );
		}
		return $out;
	}

	/**
	 * The locale for a code from the address: '' when the code says nothing, 'en' for English, else one of $available.
	 *
	 * @param string   $code      Value of `lang`.
	 * @param string[] $available Locales with a translation.
	 */
	public static function resolve( string $code, array $available ): string {
		$code = strtolower( str_replace( '_', '-', trim( $code ) ) );
		$code = self::ALIASES[ $code ] ?? $code;
		if ( '' === $code || 'all' === $code || ! preg_match( '/^[a-z]{2,3}(-[a-z0-9]{2,8})?$/', $code ) ) {
			return '';
		}
		if ( 'en' === substr( $code, 0, 2 ) ) {
			return 'en';
		}
		$code = str_replace( '-', '_', $code );
		foreach ( $available as $locale ) {
			if ( strtolower( $locale ) === $code ) {
				return $locale;
			}
		}
		$language = explode( '_', $code )[0];
		foreach ( $available as $locale ) {
			if ( strtolower( explode( '_', $locale )[0] ) === $language ) {
				return $locale;
			}
		}
		return '';
	}

	private static function on_helper_screen(): bool {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks the language of the texts.
		return 0 === strpos( $page, 'baza-helper' );
	}

	public static function apply(): void {
		if ( ! is_admin() ) {
			return;
		}
		$screen = self::on_helper_screen();
		$locale = '';
		if ( $screen && isset( $_GET['lang'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks the language of the texts.
			$code   = sanitize_text_field( wp_unslash( $_GET['lang'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$locale = self::resolve( $code, self::available() );
			if ( '' !== $locale && ! headers_sent() ) {
				setcookie( self::COOKIE, $locale, 0, COOKIEPATH, COOKIE_DOMAIN, is_ssl(), true );
				$_COOKIE[ self::COOKIE ] = $locale;
			}
		} elseif ( $screen || wp_doing_ajax() ) {
			$saved = isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : '';
			if ( '' !== $saved ) {
				$locale = self::resolve( $saved, self::available() );
			}
		}
		if ( '' === $locale ) {
			return;
		}
		unload_textdomain( 'baza-helper' );
		if ( 'en' !== $locale ) {
			load_textdomain( 'baza-helper', BAZA_HELPER_DIR . 'languages/baza-helper-' . $locale . '.mo' );
		}
	}
}

UiLanguage::boot();
