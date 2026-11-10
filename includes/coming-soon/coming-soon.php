<?php
/**
 * Coming soon page: while a site is built, visitors get a finished page of its own ("The site is being built", an editable text per language, a
 * logo, colours, an optional button) instead of the unfinished site, and the site answers 503 with `noindex`, so search engines come back later and
 * keep nothing. People who can edit posts see the site as usual (a setting), and a secret preview link lets anyone else look.
 *
 * Switch: Baza Helper > Coming soon page. Filter `baza_helper_coming_soon_active` (bool) decides in code; `baza_helper_coming_soon_html` changes the page.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class ComingSoon {

	public const OPTION = 'baza_helper_coming_soon';
	private const COOKIE = 'baza_helper_preview';

	/** @return array<string,mixed> */
	public static function defaults(): array {
		return array(
			'enabled'     => 0,
			'status'      => 503,
			'allow_users' => 1,
			'secret'      => '',
			'logo'        => 1,
			'bg'          => '#f6f6f4',
			'bg_image'    => '',
			'text'        => '#111111',
			'accent'      => '#ffe050',
			'texts'       => array(),
		);
	}

	/** Built-in texts for a site that wrote none. @return array<string,string> */
	public static function builtin(): array {
		return array(
			'title'  => __( 'The site is being built', 'baza-helper' ),
			'text'   => __( 'We are putting the finishing touches on it. Please come back soon.', 'baza-helper' ),
			'button' => '',
			'url'    => '',
		);
	}

	/** @return array<string,mixed> */
	public static function settings(): array {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * @param mixed $input Posted values.
	 * @return array<string,mixed>
	 */
	public static function sanitize( $input ): array {
		$input  = is_array( $input ) ? $input : array();
		$old    = self::settings();
		$colors = array();
		foreach ( array( 'bg', 'text', 'accent' ) as $key ) {
			$color          = isset( $input[ $key ] ) ? sanitize_hex_color( (string) $input[ $key ] ) : '';
			$colors[ $key ] = $color ? $color : self::defaults()[ $key ];
		}
		$texts = array();
		foreach ( is_array( $input['texts'] ?? null ) ? $input['texts'] : array() as $code => $row ) {
			$code = sanitize_key( (string) $code );
			if ( '' === $code || ! is_array( $row ) ) {
				continue;
			}
			$clean = array(
				'title'  => mb_substr( sanitize_text_field( (string) ( $row['title'] ?? '' ) ), 0, 160 ),
				'text'   => mb_substr( wp_kses_post( (string) ( $row['text'] ?? '' ) ), 0, 3000 ),
				'button' => mb_substr( sanitize_text_field( (string) ( $row['button'] ?? '' ) ), 0, 60 ),
				'url'    => esc_url_raw( (string) ( $row['url'] ?? '' ), array( 'http', 'https', 'mailto', 'tel' ) ),
			);
			if ( array_filter( $clean ) ) {
				$texts[ $code ] = $clean;
			}
		}
		$secret = isset( $input['secret'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', (string) $input['secret'] ) : (string) $old['secret'];
		return array(
			'enabled'     => empty( $input['enabled'] ) ? 0 : 1,
			'status'      => 200 === (int) ( $input['status'] ?? 503 ) ? 200 : 503,
			'allow_users' => empty( $input['allow_users'] ) ? 0 : 1,
			'secret'      => '' !== $secret ? mb_substr( $secret, 0, 40 ) : wp_generate_password( 16, false ),
			'logo'        => empty( $input['logo'] ) ? 0 : 1,
			'bg'          => $colors['bg'],
			'bg_image'    => esc_url_raw( (string) ( $input['bg_image'] ?? '' ), array( 'http', 'https' ) ),
			'text'        => $colors['text'],
			'accent'      => $colors['accent'],
			'texts'       => $texts,
		);
	}

	public static function boot(): void {
		add_action( 'template_redirect', array( self::class, 'maybe_show' ), -100 );
		add_action( 'wp_ajax_baza_helper_coming_soon_save', array( self::class, 'ajax_save' ) );
	}

	/** Whether the page is on for visitors now (the switch, or the filter). */
	public static function active(): bool {
		return (bool) apply_filters( 'baza_helper_coming_soon_active', ! empty( self::settings()['enabled'] ) );
	}

	/** The link that lets someone without an account look at the site: the key becomes a cookie for a week. */
	public static function preview_url(): string {
		$secret = (string) self::settings()['secret'];
		return '' === $secret ? '' : add_query_arg( 'baza_preview', $secret, home_url( '/' ) );
	}

	private static function token( string $secret ): string {
		return hash_hmac( 'sha256', 'baza-helper-preview|' . $secret, wp_salt( 'auth' ) );
	}

	/** The visitor sees the real site: an editor (when allowed), or someone with the preview key. */
	private static function bypass( array $s ): bool {
		if ( ! empty( $s['allow_users'] ) && is_user_logged_in() && current_user_can( 'edit_posts' ) ) {
			return true;
		}
		$secret = (string) $s['secret'];
		if ( '' === $secret ) {
			return false;
		}
		if ( isset( $_GET['baza_preview'] ) && hash_equals( $secret, sanitize_text_field( wp_unslash( $_GET['baza_preview'] ) ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A secret link, compared in constant time.
			if ( ! headers_sent() ) {
				setcookie( self::COOKIE, self::token( $secret ), time() + WEEK_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), true ); // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.cookies_setcookie -- The preview cookie.
			}
			return true;
		}
		return isset( $_COOKIE[ self::COOKIE ] ) && hash_equals( self::token( $secret ), sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) );
	}

	public static function maybe_show(): void {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || is_robots() || is_favicon() || is_customize_preview() || isset( $_GET['elementor-preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only tells a builder preview apart.
			return;
		}
		// The preview button of the settings: an administrator sees the page whether or not it is on.
		if ( isset( $_GET['baza_helper_preview_page'] ) && current_user_can( 'manage_options' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shows a page to an administrator; changes nothing.
			nocache_headers();
			header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );
			echo apply_filters( 'baza_helper_coming_soon_html', self::html( self::settings() ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts in html().
			exit;
		}
		if ( ! self::active() ) {
			return;
		}
		$s = self::settings();
		if ( self::bypass( $s ) ) {
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- The constant the cache plugins read, so it cannot carry our prefix.
		}
		nocache_headers();
		status_header( (int) $s['status'] );
		header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );
		header( 'X-Robots-Tag: noindex, nofollow' );
		if ( 503 === (int) $s['status'] ) {
			header( 'Retry-After: 3600' );
		}
		echo apply_filters( 'baza_helper_coming_soon_html', self::html( $s ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts in html().
		exit;
	}

	/** The text row for the language being shown: its own, else the default language's, else the first written, else the built-in. @return array<string,string> */
	public static function texts_for( array $s ): array {
		$code = '';
		if ( function_exists( 'pll_current_language' ) ) {
			$code = (string) pll_current_language( 'slug' );
		} elseif ( defined( 'ICL_LANGUAGE_CODE' ) ) {
			$code = (string) ICL_LANGUAGE_CODE;
		}
		$texts   = (array) $s['texts'];
		$default = class_exists( '\BazaHelper\Translate\Content' ) ? \BazaHelper\Translate\Content::default_language() : '';
		$row     = (array) ( $texts[ $code ] ?? array() );
		foreach ( array( $default, 'default' ) as $fallback ) {
			if ( empty( $row['title'] ) && empty( $row['text'] ) && '' !== $fallback ) {
				$row = (array) ( $texts[ $fallback ] ?? array() );
			}
		}
		if ( empty( $row['title'] ) && empty( $row['text'] ) && $texts ) {
			$row = (array) reset( $texts );
		}
		$built = self::builtin();
		return array(
			'title'  => '' !== trim( (string) ( $row['title'] ?? '' ) ) ? (string) $row['title'] : $built['title'],
			'text'   => '' !== trim( (string) ( $row['text'] ?? '' ) ) ? (string) $row['text'] : ( '' !== trim( (string) ( $row['title'] ?? '' ) ) ? '' : $built['text'] ),
			'button' => (string) ( $row['button'] ?? '' ),
			'url'    => (string) ( $row['url'] ?? '' ),
		);
	}

	/** The whole page: no request to another server, the styles are inline. */
	public static function html( array $s ): string {
		$t    = self::texts_for( $s );
		$logo = '';
		if ( ! empty( $s['logo'] ) ) {
			$id   = (int) get_theme_mod( 'custom_logo' );
			$src  = $id ? wp_get_attachment_image_url( $id, 'medium' ) : '';
			$src  = $src ? $src : ( has_site_icon() ? get_site_icon_url( 192 ) : '' );
			$logo = $src ? '<img class="logo" src="' . esc_url( $src ) . '" alt="' . esc_attr( get_bloginfo( 'name' ) ) . '" width="96" height="96" onerror="this.remove()">' : '';
		}
		$bg_image = '' !== (string) $s['bg_image'] ? 'background-image:linear-gradient(rgba(0,0,0,.35),rgba(0,0,0,.35)),url(' . esc_url( (string) $s['bg_image'] ) . ');background-size:cover;background-position:center;' : '';
		$button   = '' !== $t['button'] && '' !== $t['url'] ? '<a class="button" href="' . esc_url( $t['url'] ) . '">' . esc_html( $t['button'] ) . '</a>' : '';
		$light    = '' !== (string) $s['bg_image'];
		$css      = ':root{--bg:' . $s['bg'] . ';--text:' . ( $light ? '#ffffff' : $s['text'] ) . ';--accent:' . $s['accent'] . '}'
			. '*{box-sizing:border-box}html,body{height:100%;margin:0}body{display:grid;place-items:center;padding:24px;background:var(--bg);' . $bg_image . 'color:var(--text);font:16px/1.6 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}'
			. 'main{max-width:560px;text-align:center}.logo{display:block;margin:0 auto 24px;border-radius:20px;object-fit:contain}'
			. 'h1{margin:0 0 12px;font-size:clamp(28px,5vw,40px);line-height:1.15}.text{margin:0 auto 28px;opacity:.85}.text p{margin:0 0 12px}'
			. '.button{display:inline-block;padding:12px 26px;border-radius:12px;background:var(--accent);color:#111;font-weight:600;text-decoration:none}.button:hover{filter:brightness(.95)}';
		$body     = '<main>' . $logo . '<h1>' . esc_html( $t['title'] ) . '</h1>'
			. ( '' !== $t['text'] ? '<div class="text">' . wpautop( wp_kses_post( $t['text'] ) ) . '</div>' : '' )
			. $button
			. '</main>';
		// A stand-alone page: the style system prints its stylesheet (WordPress adds what it adds to its own inline styles).
		wp_register_style( 'baza-helper-coming-soon', false, array(), BAZA_HELPER_VERSION );
		wp_add_inline_style( 'baza-helper-coming-soon', $css );
		ob_start();
		wp_print_styles( 'baza-helper-coming-soon' );
		$style_tag = (string) ob_get_clean();
		return '<!doctype html><html lang="' . esc_attr( str_replace( '_', '-', get_locale() ) ) . '"><head><meta charset="' . esc_attr( get_bloginfo( 'charset' ) ) . '"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex, nofollow"><title>' . esc_html( $t['title'] . ' - ' . get_bloginfo( 'name' ) ) . '</title>' . $style_tag . '</head><body>' . $body . '</body></html>';
	}

	public static function ajax_save(): void {
		if ( ! Access::can() ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'baza-helper' ) ), 403 );
		}
		check_ajax_referer( 'baza_helper_settings_save', 'nonce' );
		$was = ! empty( self::settings()['enabled'] );
		update_option( self::OPTION, self::sanitize( \BazaHelper\Request::post_array( 'baza_helper_coming_soon' ) ), false );
		if ( $was !== ! empty( self::settings()['enabled'] ) ) {
			// A saved copy of a page would still be shown (or still hide the notice) after the switch: the page cache starts again.
			if ( class_exists( '\BazaHelper\Optimization\Storage' ) ) {
				\BazaHelper\Optimization\Storage::purge();
			}
			if ( class_exists( '\BazaHelper\Optimization\StaticCache' ) ) {
				\BazaHelper\Optimization\StaticCache::purge();
			}
		}
		wp_send_json_success( array( 'message' => __( 'Settings saved.', 'baza-helper' ) ) );
	}
}

add_action( 'plugins_loaded', array( ComingSoon::class, 'boot' ), 6 );
