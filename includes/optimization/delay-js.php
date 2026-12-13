<?php
/**
 * Scripts that wait for the first touch. Option `delay_js` (off by default).
 *
 * A page builder's scripts (jQuery, Elementor's frontend and its widget chunks) run for hundreds of milliseconds on a phone before the visitor
 * has done anything, and that is the "Total Blocking Time" of the page. With this option the finished page keeps them in the HTML, inert
 * (`type="text/baza-delay"`), and a small script runs them, in their original order, on the first touch, scroll, key or mouse move, or a few seconds after
 * the page has loaded, whichever comes first.
 *
 * What is delayed: external scripts whose address contains one of the patterns (jQuery of WordPress and everything of Elementor by default),
 * and the inline scripts that call them (`jQuery(...)`, `$(...)`, `elementorFrontend...`), so the order is kept. Configuration that only sets a
 * variable stays where it is. What is never delayed: scripts with a pattern of the exclusion list, modules, JSON, templates. Elements that wait for
 * Elementor's entrance animation (`elementor-invisible`) are shown at once, and the first click on a tab title is replayed after loading.
 * Not applied to logged-in visitors, the admin, the customizer, previews and Elementor's editor.
 *
 * @package BazaHelper
 */

namespace BazaHelper\Optimization;

defined( 'ABSPATH' ) || exit;

final class DelayJs {

	/** Scripts delayed when the owner gives no list of their own. */
	public const DEFAULT_PATTERNS = array( '/wp-includes/js/jquery/', '/plugins/elementor/', '/plugins/elementor-pro/' );

	public static function boot(): void {
		add_action( 'template_redirect', array( self::class, 'start' ), 96 );
	}

	/** Analytics scripts delayed by the second option: Tag Manager and Google tag (address parts, also found in the inline Tag Manager loader). */
	public const ANALYTICS_PATTERNS = array( 'googletagmanager.com/gtag/js', 'googletagmanager.com/gtm.js', 'google-analytics.com/analytics.js' );

	public static function start(): void {
		$config = Config::get();
		if ( ( empty( $config['delay_js'] ) && empty( $config['delay_analytics'] ) ) || is_admin() || wp_doing_ajax() || is_feed() || is_user_logged_in() || is_customize_preview() || isset( $_GET['elementor-preview'] ) || isset( $_GET['preview'] ) || Config::asset_conflict() ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only tells an editor preview apart; nothing is read or stored.
			return; }
		if ( class_exists( '\\Elementor\\Plugin' ) && isset( \Elementor\Plugin::$instance->preview ) && \Elementor\Plugin::$instance->preview->is_preview_mode() ) {
			return; }
		\BazaHelper\Output::rewrite( array( self::class, 'rewrite' ), \BazaHelper\Output::PERFORMANCE + 15 );
	}

	/** @return string[] Patterns of the scripts to delay. */
	public static function patterns(): array {
		$config = Config::get();
		$list   = empty( $config['delay_js'] ) ? array() : array_merge( self::DEFAULT_PATTERNS, self::dependents( self::DEFAULT_PATTERNS ) );
		return array_values( array_filter( array_map( 'trim', (array) apply_filters( 'baza_helper_delay_js_patterns', $list ) ), 'strlen' ) );
	}

	/**
	 * Addresses of the scripts that need a delayed one (jQuery, Elementor): the registered scripts that have it among their dependencies, however far.
	 * They cannot run first - WooCommerce, YITH, a theme's carousel and the like would stop with "jQuery is not defined" - so they wait too, in their order.
	 *
	 * @param string[] $base Patterns of the scripts that are delayed in any case.
	 * @return string[] Paths of the dependent scripts (without the query string).
	 */
	public static function dependents( array $base ): array {
		global $wp_scripts;
		if ( ! $wp_scripts instanceof \WP_Scripts ) {
			return array(); }
		$registered = $wp_scripts->registered;
		$known      = array();
		$needs      = static function ( string $handle ) use ( &$needs, &$known, $registered, $base ): bool {
			if ( isset( $known[ $handle ] ) ) {
				return $known[ $handle ]; }
			$known[ $handle ] = false; // Guards a dependency loop.
			if ( ! isset( $registered[ $handle ] ) ) {
				return false; }
			$src = is_string( $registered[ $handle ]->src ) ? $registered[ $handle ]->src : '';
			if ( '' !== $src && self::matches( $src, $base ) ) {
				return $known[ $handle ] = true; }
			foreach ( (array) $registered[ $handle ]->deps as $dep ) {
				if ( $needs( (string) $dep ) ) {
					return $known[ $handle ] = true; }
			}
			return false;
		};
		$out = array();
		foreach ( $registered as $handle => $script ) {
			$src = is_string( $script->src ) ? $script->src : '';
			if ( '' === $src || ! $needs( (string) $handle ) ) {
				continue; }
			$path = (string) wp_parse_url( $src, PHP_URL_PATH );
			if ( strlen( $path ) > 6 && ! self::matches( $path, $base ) ) {
				$out[ $path ] = true; }
		}
		return array_keys( $out );
	}

	/** @return string[] Patterns of the analytics scripts to delay (option `delay_analytics`). */
	public static function analytics(): array {
		$list = empty( Config::get()['delay_analytics'] ) ? array() : self::ANALYTICS_PATTERNS;
		return array_values( array_filter( array_map( 'trim', (array) apply_filters( 'baza_helper_delay_analytics_patterns', $list ) ), 'strlen' ) );
	}

	/** @return string[] Patterns of the scripts never delayed: the owner's list, one per line. */
	public static function excluded(): array {
		$list = preg_split( '/\R/', (string) ( Config::get()['delay_js_exclude'] ?? '' ) );
		return array_values( array_filter( array_map( 'trim', (array) apply_filters( 'baza_helper_delay_js_exclude', $list ) ), 'strlen' ) );
	}

	private static function matches( string $haystack, array $patterns ): bool {
		foreach ( $patterns as $pattern ) {
			if ( false !== strpos( $haystack, $pattern ) ) {
				return true; }
		}
		return false;
	}

	/** Whether the code of an inline script calls what is delayed (a call, not a bare variable assignment). */
	public static function needs_delayed( string $code ): bool {
		return (bool) preg_match( '~(?:(?<![\w$.])|(?<=window\.))(?:jQuery|\$|elementorFrontend|elementorProFrontend|elementorModules)\s*[(.]~', $code );
	}

	/** Whether an inline script is a loader of the delayed analytics (the Tag Manager snippet creates its script tag itself); a plain `gtag()` stub is not. */
	public static function loads_analytics( string $code ): bool {
		return (bool) preg_match( '~googletagmanager\.com/(?:gtm|gtag/js)|google-analytics\.com/analytics\.js~i', $code );
	}

	public static function rewrite( string $html ): string {
		if ( strlen( $html ) > 5242880 || false === stripos( $html, '</body>' ) ) {
			return $html; }
		$patterns  = self::patterns();
		$analytics = self::analytics();
		$excluded  = self::excluded();
		$count    = 0;
		$out      = preg_replace_callback(
			'~<script\b([^>]*)>(.*?)</script\s*>~is',
			static function ( array $m ) use ( $patterns, $analytics, $excluded, &$count ): string {
				$attrs = $m[1];
				$code  = $m[2];
				$is_module = (bool) preg_match( '~\btype\s*=\s*(["\'])module\1~i', $attrs );
				if ( preg_match( '~\btype\s*=\s*(["\'])(?!\s*(?:text/javascript|application/javascript)?\s*\1)[^"\']*\1~i', $attrs ) && ! ( $is_module && ! preg_match( '~\bsrc\s*=~i', $attrs ) && self::needs_delayed( $code ) ) ) {
					return $m[0]; } // A module, JSON, a template, a speculation rules block. An inline module that calls jQuery is the performance step's own wrapper of a plain jQuery setting: it waits with the library.
				if ( preg_match( '~\bsrc\s*=\s*(["\'])([^"\']+)\1~i', $attrs, $src ) ) {
					$url = html_entity_decode( $src[2] );
					if ( ! ( self::matches( $url, $patterns ) || self::matches( $url, $analytics ) ) || self::matches( $url, $excluded ) || self::matches( (string) ( preg_match( '~\bid\s*=\s*(["\'])([^"\']+)\1~i', $attrs, $id ) ? $id[2] : '' ), $excluded ) ) {
						return $m[0]; }
					$attrs = (string) preg_replace( '~\bsrc\s*=~i', 'data-baza-src=', $attrs, 1 );
				} elseif ( '' === trim( $code ) || self::matches( $code, $excluded ) || ! ( ( $patterns && self::needs_delayed( $code ) ) || ( $analytics && self::loads_analytics( $code ) ) ) ) {
					return $m[0];
				}
				$attrs = (string) preg_replace( '~\s(?:defer|async)(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+))?(?=[\s>]|$)~i', '', $attrs );
				$attrs = (string) preg_replace( '~\s*\btype\s*=\s*(["\'])[^"\']*\1~i', '', $attrs );
				++$count;
				return '<script type="text/baza-delay"' . $attrs . '>' . $code . '</script>';
			},
			$html
		);
		if ( ! is_string( $out ) || 0 === $count ) {
			return $html; }
		$seconds = (int) apply_filters( 'baza_helper_delay_js_seconds', 5 );
		$css     = \BazaHelper\Output::style_tag( 'baza-helper-delay-js-css', '.elementor-invisible{visibility:visible!important}' );
		$out     = (string) preg_replace( '~</head>~i', $css . '</head>', $out, 1 );
		return (string) preg_replace( '~</body>~i', \BazaHelper\Output::script_tag( 'baza-helper-delay-js', self::loader( $seconds ) ) . '</body>', $out, 1 );
	}

	/** The script that runs the delayed ones. Plain ES5, no library. */
	public static function loader( int $seconds ): string {
		$ms = max( 0, min( 60, $seconds ) ) * 1000;
		return '(function(d,w){var q=[].slice.call(d.querySelectorAll(\'script[type="text/baza-delay"]\')),started=false,held=false,timer=0,clicked=null,'
			. 'ev=["pointerdown","mousedown","mousemove","keydown","touchstart","wheel","scroll"];'
			. 'function off(){ev.forEach(function(e){w.removeEventListener(e,go,true)});clearTimeout(timer)}'
			. 'function copy(o){var s=d.createElement("script");for(var i=0;i<o.attributes.length;i++){var a=o.attributes[i];if(a.name==="type")continue;if(a.name==="data-baza-src"){s.src=a.value}else{s.setAttribute(a.name,a.value)}}s.async=false;return s}'
			. 'function hold(){if(!held&&w.jQuery&&w.jQuery.holdReady&&!w.jQuery.isReady){held=true;w.jQuery.holdReady(true)}}'
			. 'function release(){if(held){held=false;try{w.jQuery.holdReady(false)}catch(e){}}}'
			. 'function done(){release();d.documentElement.classList.add("baza-delay-ready");if(clicked&&clicked.isConnected){var t=clicked;setTimeout(function(){t.click()},30)}}'
			. 'function next(i){if(i>=q.length){done();return}var o=q[i],s=copy(o);if(o.hasAttribute("data-baza-src")){s.onload=s.onerror=function(){hold();next(i+1)};o.parentNode.replaceChild(s,o)}else{s.text=o.textContent;o.parentNode.replaceChild(s,o);hold();next(i+1)}}'
			. 'function go(){if(started)return;started=true;off();next(0)}'
			. 'd.addEventListener("click",function(e){if(!started&&e.target&&e.target.closest){clicked=e.target.closest(".e-n-tab-title,.elementor-tab-title")}},true);'
			. 'ev.forEach(function(e){w.addEventListener(e,go,{capture:true,passive:true,once:true})});'
			. 'function arm(){timer=setTimeout(go,' . $ms . ')}'
			. 'if(d.readyState==="complete"){arm()}else{w.addEventListener("load",arm)}'
			. '})(document,window);';
	}
}
