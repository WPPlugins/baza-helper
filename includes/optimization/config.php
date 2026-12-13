<?php
namespace BazaHelper\Optimization;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
const OPTION     = 'baza_helper_optimization';
const VERSION    = 'baza_helper_cache_generation';
const WARM_JOB   = 'baza_helper_cache_warm_job';
const WARM_HOOK  = 'baza_helper_cache_warm_batch';
const CLEAN_HOOK = 'baza_helper_cache_cleanup';
final class Config {
	public static function defaults(): array {
		return array(
			'enabled'           => false,
			'ttl'               => 3600,
			'max_entries'       => 500,
			'auto_purge'        => true,
			'html_minify'       => false,
			'css_minify'        => true,
			'js_minify'         => true,
			'defer_theme_js'    => true,
			'combine_css'       => false,
			'combine_js'        => false,
			'defer_booking_js'  => false,
			'image_dimensions'  => true,
			'lazy_images'       => false,
			'lazy_video'        => false,
			'iframe_facade'     => false,
			'video_phone_poster' => true,
			'protect_lcp'       => true,
			'lcp_preload'       => true,
			'drop_jquery_migrate' => false,
			'defer_builder_js'  => false,
			'defer_all_js'      => false,
			'defer_all_exclude' => '',
			'disable_emoji'     => false,
			'aria_fix'          => true,
			'icon_fonts_svg'    => false,
			'delay_js'          => false,
			'delay_analytics'   => true,
			'delay_js_exclude'  => '',
			'captcha_where_needed' => false,
			'captcha_keep'      => '',
			'inline_small_css'  => false,
			'meta_description'  => true,
			'font_display_swap' => true,
			'native_paste'      => false,
			'critical_css'      => '',
			'critical_front_only' => true,
			'defer_css_handles' => '',
			'rucss'             => false,
			'rucss_full'        => true,
			'rucss_pages'       => '',
			'rucss_safelist'    => '',
			'rucss_exclude'     => '',
			'defer_js_handles'  => '',
			'font_preloads'     => '',
			'font_preload_auto' => true,
			'font_preload_lcp_only' => true,
			'font_preload_max'  => 2,
			'cache_ignore_cookies' => '',
			'excluded_paths'    => "/my-account/\n/account/\n/cart/\n/checkout/\n/booking-success/\n/booking-failed/",
		);
	}
	/**
	 * Whether the Critical CSS (and the deferral of stylesheets that rests on it) applies to the page being served. The CSS is made from one
	 * page; on a page with other first-screen rules the deferred styles would show as a flash of unstyled content, so by default it
	 * is the home page's only.
	 */
	public static function critical_active(): bool {
		$config = self::get();
		return '' !== $config['critical_css'] && ( empty( $config['critical_front_only'] ) || is_front_page() );
	}
	public static function get(): array {
		$config                   = array_replace( self::defaults(), (array) get_option( OPTION, array() ) );
		$config['excluded_paths'] = implode( "\n", array_unique( array_filter( array_merge( preg_split( '/\R/', $config['excluded_paths'] ), array( '/booking-success/', '/booking-failed/' ) ) ) ) );
		return $config;
	}
	public static function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$out   = self::defaults();
		foreach ( array( 'rucss', 'rucss_full', 'enabled', 'auto_purge', 'html_minify', 'css_minify', 'js_minify', 'defer_theme_js', 'combine_css', 'combine_js', 'defer_all_js', 'defer_booking_js', 'icon_fonts_svg', 'inline_small_css', 'delay_js', 'delay_analytics', 'image_dimensions', 'lazy_images', 'lazy_video', 'iframe_facade', 'video_phone_poster', 'protect_lcp', 'lcp_preload', 'drop_jquery_migrate', 'defer_builder_js', 'disable_emoji', 'aria_fix', 'meta_description', 'font_display_swap', 'font_preload_auto', 'font_preload_lcp_only', 'native_paste', 'critical_front_only', 'captcha_where_needed' ) as $key ) {
			$out[ $key ] = ! empty( $input[ $key ] ); }
		$out['font_preload_max'] = max( 1, min( 5, absint( $input['font_preload_max'] ?? 2 ) ) );
		// Cookies that do not make a page personal (a visit mark, a counter): names only, one per line, a trailing * for a prefix.
		$cookies = array_filter( preg_split( '/[\s,]+/', is_string( $input['cache_ignore_cookies'] ?? null ) ? $input['cache_ignore_cookies'] : '' ), static fn( $name ) => (bool) preg_match( '/^[A-Za-z0-9_.-]{1,60}\*?$/', $name ) );
		$out['cache_ignore_cookies'] = implode( "\n", array_slice( array_unique( $cookies ), 0, 20 ) );
		// One pattern per line (part of a script address or its handle): scripts that are never delayed.
		$out['delay_js_exclude'] = implode( "\n", array_slice( array_unique( array_filter( array_map( static fn( $line ) => preg_replace( '/[^A-Za-z0-9_.\/\-]/', '', trim( $line ) ), preg_split( '/\R/', is_string( $input['delay_js_exclude'] ?? null ) ? $input['delay_js_exclude'] : '' ) ) ) ), 0, 30 ) );
		// Parts of addresses (paths of this site), one per line: pages that keep their captcha.
		$out['captcha_keep'] = implode( "\n", array_slice( array_unique( array_filter( array_map( static fn( $line ) => preg_replace( '/[^A-Za-z0-9_.\/\-]/', '', trim( $line ) ), preg_split( '/\R/', is_string( $input['captcha_keep'] ?? null ) ? $input['captcha_keep'] : '' ) ), 'strlen' ) ), 0, 30 ) );
		$out['ttl']         = max( 60, min( 86400, absint( $input['ttl'] ?? 3600 ) ) );
		$out['max_entries'] = max( 10, min( 2000, absint( $input['max_entries'] ?? 500 ) ) );
		$paths              = array();
		foreach ( array_slice( preg_split( '/\R/', (string) ( $input['excluded_paths'] ?? '' ) ), 0, 50 ) as $path ) {
			$path = trim( $path );
			if ( $path !== '' && $path[0] === '/' && strpos( $path, '?' ) === false && ! preg_match( '/[\x00-\x20<>]/', $path ) ) {
				$paths[] = $path; }
		}
		foreach ( array( 'defer_css_handles', 'defer_js_handles', 'defer_all_exclude' ) as $key ) {
			$handles     = array_filter( preg_split( '/[\s,]+/', is_string( $input[ $key ] ?? null ) ? $input[ $key ] : '' ), static fn( $handle )=>preg_match( 'defer_css_handles' === $key ? '/^[a-zA-Z0-9_.-]{1,100}\*?$/' : '/^[a-zA-Z0-9_.-]{1,100}$/', $handle ) );
			$out[ $key ] = implode( "\n", array_slice( array_unique( $handles ), 0, 40 ) );
		}
		$fonts               = array();
		foreach ( array_slice( preg_split( '/\R/', is_string( $input['font_preloads'] ?? null ) ? $input['font_preloads'] : '' ), 0, 5 )as$url ) {
			$url   = esc_url_raw( trim( $url ), array( 'http', 'https' ) );
			$parts = wp_parse_url( $url );
			if ( $url && ! isset( $parts['user'] ) && ! isset( $parts['pass'] ) && preg_match( '/\.(woff2?|ttf|otf)$/i', $parts['path'] ?? '' ) ) {
				$fonts[] = $url;}
		}
		$out['font_preloads']  = implode( "\n", array_unique( $fonts ) );
		$out['excluded_paths'] = implode( "\n", array_unique( array_merge( $paths, array( '/booking-success/', '/booking-failed/' ) ) ) );
		return $out;
	}
	/**
	 * Why a Critical CSS text cannot be stored ('' when it can). Child combinators (>) are normal CSS and allowed; what is
	 * refused is anything that could close the style element or run script: a tag-like "<", imports, expression(), javascript:.
	 */
	public static function critical_css_problem( string $css ): string {
		if ( strlen( $css ) > 65536 ) {
			return 'too_large';
		}
		return preg_match( '/<(\/|!|\?|[a-z][a-z0-9-]*[\s>\/])|@import|expression\s*\(|javascript\s*:/i', $css ) ? 'unsafe' : '';
	}
	/** Baza Booking Calendar is installed (the "defer booking calendar scripts" option only makes sense then). */
	public static function booking_plugin_active(): bool {
		return defined( 'BAZABC_VERSION' ) || function_exists( 'baza_bc_format_price' ) || class_exists( 'BazaBookingCalendar\\Plugin', false );
	}
	public static function conflicts(): array {
		$out = array();
		if ( defined( 'WP_CACHE' ) && WP_CACHE && is_file( baza_helper_content_dir() . '/advanced-cache.php' ) ) {
			$out[] = 'advanced-cache.php'; }
		foreach ( array(
			'WP_ROCKET_VERSION' => 'WP Rocket',
			'LSCWP_V'           => 'LiteSpeed Cache',
			'W3TC'              => 'W3 Total Cache',
			'WPCACHEHOME'       => 'WP Super Cache',
		) as $constant => $label ) {
			if ( defined( $constant ) ) {
				$out[] = $label; }
		}
		return array_values( array_unique( $out ) );
	}
	public static function asset_conflict(): bool {
		return defined( 'AUTOPTIMIZE_PLUGIN_VERSION' ) || defined( 'WP_ROCKET_VERSION' ) || defined( 'LSCWP_V' ) || defined( 'W3TC' ); }
}
