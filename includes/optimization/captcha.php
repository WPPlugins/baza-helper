<?php
/**
 * Captcha scripts only on the pages that need them. Option `captcha_where_needed` (off by default).
 *
 * reCAPTCHA, hCaptcha and Turnstile load 350 KB and about 200 ms of main-thread work on every page, though only a page with a form can use them
 * (a plugin prints the script site-wide). With this option the finished page loses the captcha scripts, their preload links and their inline calls
 * unless it needs a captcha: it holds a captcha widget (`g-recaptcha`, `h-captcha`, `cf-turnstile`, a site key), or a form that is not a search or
 * an add-to-cart form, or it is the login, registration, checkout, cart or account page, or its address is in the owner's list.
 *
 * @package BazaHelper
 */

namespace BazaHelper\Optimization;

defined( 'ABSPATH' ) || exit;

final class Captcha {

	/** Parts of a script address that belong to a captcha service or to a plugin that loads one. */
	public const SCRIPTS = array( 'recaptcha', 'hcaptcha', 'challenges.cloudflare.com/turnstile', 'turnstile' );

	/** Whether the page was kept captcha-ready on purpose (login, checkout...): decided while the page is still being built. */
	private static bool $forced = false;

	public static function boot(): void {
		add_action( 'template_redirect', array( self::class, 'start' ), 97 );
	}

	public static function start(): void {
		if ( empty( Config::get()['captcha_where_needed'] ) || is_admin() || wp_doing_ajax() || is_feed() || is_customize_preview() || isset( $_GET['elementor-preview'] ) || isset( $_GET['preview'] ) || Config::asset_conflict() ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only tells an editor preview apart; nothing is read or stored.
			return; }
		self::$forced = self::forced();
		\BazaHelper\Output::rewrite( array( self::class, 'rewrite' ), \BazaHelper\Output::PERFORMANCE + 14 );
	}

	/** Pages that keep their captcha whatever their HTML looks like. */
	private static function forced(): bool {
		if ( function_exists( 'is_checkout' ) && ( is_checkout() || is_cart() || is_account_page() ) ) {
			return true; }
		$request = (string) wp_parse_url( \BazaHelper\Request::server( 'REQUEST_URI' ), PHP_URL_PATH );
		if ( false !== strpos( $request, 'wp-login.php' ) ) {
			return true; }
		foreach ( self::keep_paths() as $path ) {
			if ( false !== strpos( $request, $path ) ) {
				return true; }
		}
		return false;
	}

	/** @return string[] Parts of an address (one per line in the setting) where the captcha stays. */
	public static function keep_paths(): array {
		$list = preg_split( '/\R/', (string) ( Config::get()['captcha_keep'] ?? '' ) );
		return array_values( array_filter( array_map( 'trim', (array) apply_filters( 'baza_helper_captcha_keep_paths', $list ) ), 'strlen' ) );
	}

	/** Whether the finished HTML of a page can use a captcha. */
	public static function needed( string $html ): bool {
		if ( self::$forced ) {
			return true; }
		if ( preg_match( '~g-recaptcha|h-captcha|cf-turnstile|data-sitekey|grecaptcha-response|wpcf7-recaptcha|class="[^"]*captcha~i', $html ) ) {
			return true; }
		if ( preg_match_all( '~<form\b([^>]*)>~i', $html, $forms ) ) {
			foreach ( $forms[1] as $attrs ) {
				if ( ! preg_match( '~role\s*=\s*["\']search|search|\bcart\b|variations_form|wishlist|add-to-cart~i', $attrs ) ) {
					return true; }
			}
		}
		return false;
	}

	public static function rewrite( string $html ): string {
		if ( false === stripos( $html, 'captcha' ) && false === stripos( $html, 'turnstile' ) ) {
			return $html; }
		if ( self::needed( $html ) ) {
			return $html; }
		$is_captcha = static function ( string $text ): bool {
			foreach ( Captcha::SCRIPTS as $part ) {
				if ( false !== stripos( $text, $part ) ) {
					return true; }
			}
			return false;
		};
		$out = preg_replace_callback(
			'~<script\b([^>]*)>(.*?)</script\s*>~is',
			static function ( array $m ) use ( $is_captcha ): string {
				if ( preg_match( '~\bsrc\s*=\s*(["\'])([^"\']+)\1~i', $m[1], $src ) ) {
					return $is_captcha( $src[2] ) ? '' : $m[0]; }
				// Inline: a call of the captcha library or the settings a plugin passes to its captcha script.
				return strlen( $m[2] ) < 4000 && preg_match( '~grecaptcha|hcaptcha|turnstile\.|[\w]+_recaptcha\b|recaptcha_?\w*\s*=~i', $m[2] ) ? '' : $m[0];
			},
			$html
		);
		if ( ! is_string( $out ) ) {
			return $html; }
		$links = preg_replace_callback(
			'~<link\b[^>]*>~i',
			static fn( array $m ): string => preg_match( '~(?:href\s*=\s*["\'][^"\']*(?:recaptcha|hcaptcha|turnstile))~i', $m[0] ) ? '' : $m[0],
			$out
		);
		return is_string( $links ) ? $links : $out;
	}
}
