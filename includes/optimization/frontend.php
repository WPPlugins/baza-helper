<?php
namespace BazaHelper\Optimization;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
final class Frontend {
	public static function boot(): void {
		add_action( 'template_redirect', array( self::class, 'run' ), 0 );
		// Polylang sets its language cookie on every anonymous response unless a cache is active (it then sets it with JavaScript), and that
		// cookie kept the page cache from ever being used on a multilingual site.
		add_filter( 'pll_is_cache_active', array( self::class, 'polylang_cache_active' ) );
		add_action( 'template_redirect', array( self::class, 'start_minify' ), 98 );
		add_action( 'template_redirect', array( self::class, 'start_deferred_jquery_guard' ), 97 );
		add_action( 'wp_before_include_template', array( \BazaHelper\Output::class, 'announce' ), 1001 );
		add_filter( 'wp_should_output_buffer_template_for_enhancement', array( \BazaHelper\Output::class, 'allow_buffer' ), PHP_INT_MAX );
		add_filter( 'style_loader_src', array( self::class, 'css' ), 40 );
		add_filter( 'script_loader_src', array( self::class, 'js' ), 40 );
		add_action(
			'wp_enqueue_scripts',
			static function (): void {
				if ( Config::get()['defer_theme_js'] && ! Config::asset_conflict() ) {
					foreach ( array( 'baza-theme-modules', 'baza-theme-widget-modules', 'baza-theme', 'bbc-theme-modules', 'bbc-theme-widget-modules', 'bbc-theme', 'baza-helper-image-formats' ) as $handle ) {
						if ( wp_script_is( $handle, 'registered' ) ) {
										wp_script_add_data( $handle, 'strategy', 'defer' ); }
					}
				}
			},
			100
		);
		add_action( 'wp_default_scripts', array( self::class, 'drop_jquery_migrate' ), 100 );
		add_action( 'init', array( self::class, 'disable_emoji' ), 20 );
		add_action( 'wp_enqueue_scripts', array( self::class, 'aria_fix' ), 20 );
		add_action( 'wp_enqueue_scripts', array( self::class, 'defer_booking' ), 101 );
		add_action( 'wp_print_scripts', array( self::class, 'defer_booking' ), 1 );
	}
	/**
	 * Opt-in: the public site no longer loads jQuery Migrate (it only serves old code that uses methods removed in jQuery 3).
	 * jquery-core stays; the admin, the login page, the customizer and builder previews keep it, so nothing in the editors changes.
	 */
	public static function drop_jquery_migrate( $scripts ): void {
		if ( ! Config::get()['drop_jquery_migrate'] || is_admin() || is_customize_preview() || isset( $_GET['elementor-preview'] ) || isset( $GLOBALS['pagenow'] ) && 'wp-login.php' === $GLOBALS['pagenow'] || ! isset( $scripts->registered['jquery'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only tells a builder preview apart; nothing is read or stored.
			return; }
		$scripts->registered['jquery']->deps = array_values( array_diff( (array) $scripts->registered['jquery']->deps, array( 'jquery-migrate' ) ) );
	}
	/**
	 * `aria_fix` (on by default): a tiny script removes `aria-valuenow` / `-min` / `-max` / `-text` from elements whose role cannot use them
	 * (PageSpeed "[aria-*] attributes do not match their roles"; Elementor's progress bar is the usual case, its script sets aria-valuenow on a plain div).
	 */
	public static function aria_fix(): void {
		if ( ! Config::get()['aria_fix'] || is_admin() || is_customize_preview() || isset( $_GET['elementor-preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only tells a builder preview apart.
			return; }
		\BazaHelper\Assets::front( 'a11y' );
	}
	/**
	 * Opt-in `disable_emoji`: WordPress's emoji script, styles and the `s.w.org` connection hint are left out (browsers draw emoji themselves),
	 * in the public site, the admin, the editor, feeds and e-mail. Typed emoji still work; only the old-browser fallback is gone.
	 */
	public static function disable_emoji(): void {
		if ( ! Config::get()['disable_emoji'] ) {
			return; }
		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
		remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
		remove_action( 'wp_print_styles', 'print_emoji_styles' );
		remove_action( 'admin_print_styles', 'print_emoji_styles' );
		remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
		remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
		remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
		add_filter( 'emoji_svg_url', '__return_false' );
		add_filter(
			'tiny_mce_plugins',
			static function ( $plugins ) {
				return is_array( $plugins ) ? array_values( array_diff( $plugins, array( 'wpemoji' ) ) ) : $plugins;
			}
		);
		add_filter(
			'wp_resource_hints',
			static function ( $urls, $relation ) {
				if ( 'dns-prefetch' !== $relation || ! is_array( $urls ) ) {
					return $urls; }
				return array_values(
					array_filter(
						$urls,
						static function ( $url ) {
							return ! ( is_string( $url ) && false !== strpos( $url, '/images/core/emoji' ) );
						}
					)
				);
			},
			10,
			2
		);
	}
	/**
	 * Opt-in: loads the booking calendar's own scripts with `defer`, so they stop blocking the first paint.
	 * Scripts that have an inline script printed after them are left alone (it may need them at once), and
	 * jQuery stays blocking, so deferred scripts still find it.
	 */
	public static function defer_booking(): void {
		if ( ! Config::booking_plugin_active() || ! Config::get()['defer_booking_js'] || Config::asset_conflict() || is_admin() ) {
			return; }
		$scripts = wp_scripts();
		foreach ( $scripts->registered as $handle => $script ) {
			$src = is_string( $script->src ) ? $script->src : '';
			if ( '' === $src || false === strpos( $src, '/plugins/baza-booking-calendar/' ) || $scripts->get_data( $handle, 'after' ) ) {
				continue; }
			wp_script_add_data( $handle, 'strategy', 'defer' );
		}
	}
	public static function current_url(): string {
		$home     = wp_parse_url( home_url( '/' ) );
		$host     = strtolower( \BazaHelper\Request::server( 'HTTP_HOST' ) );
		$expected = strtolower( $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' ) );
		if ( $host !== $expected || ( $home['scheme'] ?? 'http' ) !== ( is_ssl() ? 'https' : 'http' ) ) {
			return ''; }
		$uri = \BazaHelper\Request::uri( '/' );
		if ( $uri === '' || $uri[0] !== '/' || strlen( $uri ) > 2048 || preg_match( '/[\x00-\x20]/', $uri ) ) {
			return ''; }
		return ( is_ssl() ? 'https://' : 'http://' ) . $expected . $uri;
	}
	/** Tells Polylang a page cache is on, so it stops sending Set-Cookie with every page. */
	public static function polylang_cache_active( $active ): bool {
		return (bool) $active || ! empty( Config::get()['enabled'] );
	}
	/**
	 * Whether the visitor's browser sent a cookie that makes the page personal. Only what the browser really sent counts (PHP code can add
	 * entries to $_COOKIE while the page is built, Polylang does), and harmless cookies are skipped: analytics and ad cookies, and the
	 * language cookie when it names the language of this page. Filter `baza_helper_cache_ignored_cookies` takes a list of names, `*` at the end
	 * of a name matches any ending.
	 */
	/**
	 * Names (a trailing * means "any ending") of cookies that do not make a page personal: analytics and ad cookies, the language cookie of a
	 * multilingual plugin, the names the owner listed in "Cookies that do not stop page caching", and what a theme or plugin adds through the filter
	 * `baza_helper_cache_ignored_cookies` (a theme's own attribution cookie, say). The PHP cache and the server rules for direct HTML use the same list.
	 *
	 * @return string[]
	 */
	public static function ignored_cookie_patterns(): array {
		$own = array();
		foreach ( preg_split( '/\R/', (string) Config::get()['cache_ignore_cookies'] ) as $name ) {
			$name = trim( $name );
			if ( '' !== $name ) {
				$own[] = $name; }
		}
		$list = (array) apply_filters( 'baza_helper_cache_ignored_cookies', array_merge( array( '_ga', '_ga_*', '_gid', '_gat*', '_gcl_*', '_fbp', '_fbc', '_clck', '_clsk', 'wp-wpml_current_language' ), $own ) );
		$out  = array();
		foreach ( $list as $name ) {
			$name = (string) $name;
			if ( preg_match( '/^[A-Za-z0-9_.\-]{1,60}\*?$/', $name ) ) {
				$out[ $name ] = $name; }
		}
		return array_values( $out );
	}
	public static function request_cookie_blocks(): bool {
		$header = \BazaHelper\Request::server( 'HTTP_COOKIE' );
		if ( '' === trim( $header ) ) {
			return false;
		}
		$ignored = self::ignored_cookie_patterns();
		foreach ( explode( ';', $header ) as $pair ) {
			$pair = explode( '=', trim( $pair ), 2 );
			$name = rawurldecode( $pair[0] );
			if ( '' === $name ) {
				continue;
			}
			if ( 'pll_language' === $name && function_exists( 'pll_current_language' ) && rawurldecode( (string) ( $pair[1] ?? '' ) ) === (string) pll_current_language() ) {
				continue;
			}
			foreach ( $ignored as $pattern ) {
				$pattern = (string) $pattern;
				if ( $name === $pattern || ( '*' === substr( $pattern, -1 ) && 0 === strpos( $name, substr( $pattern, 0, -1 ) ) ) ) {
					continue 2;
				}
			}
			return true;
		}
		return false;
	}
	/**
	 * The post types whose single pages are saved in the page cache: pages, posts and every other public type (products, docs, videos ...), not the
	 * media library pages. Filter: baza_helper_cache_post_types.
	 *
	 * @return string[]
	 */
	public static function cacheable_post_types(): array {
		$types = array_values( array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) ) );
		return array_values( array_filter( (array) apply_filters( 'baza_helper_cache_post_types', $types ), 'is_string' ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- The plugin's own prefix is baza_helper_.
	}
	public static function eligible(): bool {
		if ( \BazaHelper\Request::server( 'REQUEST_METHOD' ) !== 'GET' || self::request_cookie_blocks() || \BazaHelper\Request::has( 'HTTP_AUTHORIZATION' ) || \BazaHelper\Request::has( 'REDIRECT_HTTP_AUTHORIZATION' ) || \BazaHelper\Request::has( 'PHP_AUTH_USER' ) || \BazaHelper\Request::has( 'REMOTE_USER' ) || \BazaHelper\Request::has( 'HTTP_RANGE' ) || is_user_logged_in() || is_admin() || wp_doing_ajax() || wp_doing_cron() || is_feed() || is_trackback() || is_search() || is_404() || is_preview() || post_password_required() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE ) ) {
			return false; }
		$url = self::current_url();
		if ( ! $url || strpos( $url, '?' ) !== false || strpos( $url, '#' ) !== false ) {
			return false; }
		// The posts page (the blog index) is a public page too; a numbered page of it has its own address and is left out like any other query.
		if ( ! is_front_page() && ! ( is_home() && ! is_paged() ) && ! ( is_singular( self::cacheable_post_types() ) && is_post_publicly_viewable( get_queried_object() ) ) ) {
			return false; }
		if ( function_exists( 'is_cart' ) && ( is_cart() || is_checkout() || is_account_page() ) ) {
			return false; }
		$path = rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) );
		foreach ( preg_split( '/\R/', Config::get()['excluded_paths'] ) as $exclude ) {
			$exclude = trim( $exclude );
			if ( $exclude !== '' && ( $path === rtrim( $exclude, '/' ) || strpos( $path, trailingslashit( $exclude ) ) === 0 ) ) {
				return false; }
		}
		return (bool) apply_filters( 'baza_helper_cache_eligible', true, $url );
	}
	public static function bypass_reason(): string {
		if ( is_user_logged_in() ) {
			return 'logged-in'; }
		if ( self::request_cookie_blocks() ) {
			return 'cookie-request'; }
		if ( \BazaHelper\Request::has( 'HTTP_AUTHORIZATION' ) || \BazaHelper\Request::has( 'REDIRECT_HTTP_AUTHORIZATION' ) || \BazaHelper\Request::has( 'PHP_AUTH_USER' ) || \BazaHelper\Request::has( 'REMOTE_USER' ) ) {
			return 'authorization'; }
		if ( \BazaHelper\Request::server( 'REQUEST_METHOD' ) !== 'GET' ) {
			return 'request-method'; }
		if ( \BazaHelper\Request::has( 'HTTP_RANGE' ) ) {
			return 'range-request'; }
		if ( strpos( \BazaHelper\Request::uri( '' ), '?' ) !== false ) {
			return 'url-parameters'; }
		$path = rawurldecode( \BazaHelper\Request::path() );
		foreach ( preg_split( '/\R/', Config::get()['excluded_paths'] ) as $excluded ) {
			if ( $excluded && ( $path === rtrim( $excluded, '/' ) || strpos( $path, trailingslashit( $excluded ) ) === 0 ) ) {
				return 'excluded-page'; }
		}
		return 'non-public-or-dynamic-page';
	}
	/** Whether a cookie is on the owner's list of cookies that do not stop page caching (exact name, or a prefix with a trailing *). */
	public static function cookie_ignored( string $name ): bool {
		foreach ( preg_split( '/\R/', (string) Config::get()['cache_ignore_cookies'] ) as $entry ) {
			$entry = trim( $entry );
			if ( '' === $entry ) {
				continue; }
			if ( '*' === substr( $entry, -1 ) ? 0 === strpos( $name, substr( $entry, 0, -1 ) ) : $entry === $name ) {
				return true; }
		}
		return false;
	}
	/** The name of the cookie a Set-Cookie header sets ('' when the line is not one). */
	private static function cookie_name( string $header ): string {
		return preg_match( '/^Set-Cookie:\s*([A-Za-z0-9_.\-]{1,60})=/i', $header, $m ) ? $m[1] : '';
	}
	public static function response_reason( array $headers ): string {
		foreach ( $headers as $header ) {
			if ( stripos( $header, 'Set-Cookie:' ) === 0 && ! self::cookie_ignored( self::cookie_name( $header ) ) ) {
				// Which cookies (names only, never values), so the owner can see what is making the page personal.
				$names = array();
				foreach ( $headers as $other ) {
					$one = self::cookie_name( $other );
					if ( '' !== $one && ! self::cookie_ignored( $one ) ) {
						$names[ $one ] = $one; }
				}
				return 'response-sets-cookie' . ( $names ? ' (' . implode( ', ', array_slice( array_values( $names ), 0, 4 ) ) . ')' : '' ); }
			if ( preg_match( '/^Cache-Control:.*(?:private|no-store|no-cache)/i', $header ) ) {
				return 'private-response'; }
			if ( preg_match( '/^Content-Security-Policy:.*nonce-/i', $header ) ) {
				return 'csp-nonce'; }
		}
		return 'unsafe-response-headers';
	}
	private static function bypass( string $reason ): void {
		if ( ! headers_sent() ) {
			header( 'X-Baza-Cache: BYPASS' );
			header( 'X-Baza-Cache-Reason: ' . $reason ); } }
	public static function headers_safe( array $headers ): bool {
		foreach ( $headers as $header ) {
			if ( stripos( $header, 'Set-Cookie:' ) === 0 && self::cookie_ignored( self::cookie_name( $header ) ) ) {
				continue; }
			if ( preg_match( '/^(Set-Cookie|Location):/i', $header ) || preg_match( '/^Cache-Control:.*(?:private|no-store|no-cache)/i', $header ) || preg_match( '/^Vary:.*(?:cookie|authorization|user-agent|accept-language)/i', $header ) || preg_match( '/^Content-Security-Policy:.*nonce-/i', $header ) ) {
				return false; }
			if ( stripos( $header, 'Content-Type:' ) === 0 && stripos( $header, 'text/html' ) === false ) {
				return false; }
		}
		return true;
	}
	public static function run(): void {
		$config = Config::get();
		if ( ! $config['enabled'] ) {
			return; }
		if ( ! self::eligible() ) {
			if ( $config['enabled'] ) {
				self::bypass( self::bypass_reason() );
			} return; }
		$url   = self::current_url();
		$cache = $config['enabled'] && ! Config::conflicts();
		if ( $cache && ! self::headers_safe( headers_list() ) ) {
			self::bypass( self::response_reason( headers_list() ) );
			$cache = false; }
		if ( $config['enabled'] && Config::conflicts() ) {
			self::bypass( 'external-cache-owner' ); }
		$version = Storage::version();
		if ( $cache ) {
			// The first visit of a new time slot of the direct copies: the PHP copy is used if it is not older than the slot (a full render took 2 s
			// on a phone-sized host), and it is written as the direct copy of the new slot, so the visits after it do not reach WordPress at all.
			$direct = StaticCache::active( $config ) && StaticCache::path( $url );
			$hit    = Storage::read( $url, $direct ? StaticCache::bucket_minutes( $config ) * 60 : 0 );
			if ( $hit !== null && self::headers_safe( headers_list() ) ) {
				header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );
				header( 'X-Baza-Cache: HIT' );
				if ( $direct ) {
					StaticCache::publish( $url, $hit, $version ); }
				echo $hit; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped where the markup is built.
				exit; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			header( 'X-Baza-Cache: MISS' );
		}
		// The finished page (every rewriting step has run) is stored once, complete.
		\BazaHelper\Output::finished(
			static function ( string $html ) use ( $cache, $url, $version ): void {
				if ( ! self::headers_safe( headers_list() ) ) {
					self::bypass( self::response_reason( headers_list() ) );
					return; }
				if ( strlen( $html ) > 3145728 || http_response_code() !== 200 || stripos( $html, '</html>' ) === false || ( defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE ) ) {
					self::bypass( 'incomplete-or-uncacheable-response' );
					return; }
				if ( $cache && apply_filters( 'baza_helper_cache_store', true, $html, $url ) ) {
					// A page that was not saved says why, so the warm-up list and the response headers name the cause instead of "unknown".
					if ( ! Storage::write( $url, $html, $version ) ) {
						self::bypass( 'store-failed (' . ( '' !== Storage::last_error() ? Storage::last_error() : 'unknown' ) . ')' ); }
				} elseif ( $cache ) {
					self::bypass( 'store-filtered' ); }
			}
		);
	}
	/** Output step for pages where jQuery itself is printed with defer. */
	public static function start_deferred_jquery_guard(): void {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || is_feed() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return; }
		\BazaHelper\Output::rewrite( array( self::class, 'guard_deferred_jquery' ), \BazaHelper\Output::LINKS );
	}
	/**
	 * WordPress prints jquery-core with defer when every script that needs it is deferred, but the inline scripts that WordPress and plugins
	 * attach to their handles (`jquery-ui-core-js-before` sets `jQuery.uiBackCompat`) still run at once and throw "jQuery is not defined".
	 * On such a page those inline scripts wait for DOMContentLoaded, which comes after every deferred script and before jQuery's ready handlers
	 * only when they were registered first, as these are.
	 */
	public static function guard_deferred_jquery( string $html ): string {
		// With "defer all scripts" the performance step already turns a plain jQuery setting into a module script and keeps jQuery deferred; wrapping it
		// here as well would make that step see jQuery code in the page and print jQuery as a blocking script.
		if ( ! empty( Config::get()['defer_all_js'] ) ) {
			return $html; }
		if ( ! preg_match( '~<script\b(?=[^>]*\bid=["\']jquery-core-js["\'])(?=[^>]*\s(?:defer|async)\b)[^>]*>~i', $html ) ) {
			return $html; }
		$out = preg_replace_callback(
			'~(<script\b(?![^>]*\bsrc=)[^>]*\bid=["\'][^"\']*-js-(?:before|after)["\'][^>]*>)(\s*(?:jQuery|\$)\b.*?)(</script\s*>)~is',
			static function ( array $m ): string {
				return $m[1] . "document.addEventListener('DOMContentLoaded',function(){" . rtrim( $m[2] ) . "\n});" . $m[3];
			},
			$html
		);
		return is_string( $out ) ? $out : $html;
	}
	/** Response formatting is independent from eligibility for public page caching. */
	public static function start_minify(): void {
		if ( ! Config::get()['html_minify'] || is_admin() || wp_doing_ajax() || wp_doing_cron() || is_feed() || is_trackback() || is_preview() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return; }
		\BazaHelper\Output::rewrite(
			static function ( string $html ): string {
				if ( strlen( $html ) > 5242880 || stripos( $html, '</html>' ) === false ) {
					return $html;}
				if ( ! headers_sent() ) {
					header_remove( 'Content-Length' );}
				return self::minify_html( $html );
			},
			\BazaHelper\Output::MINIFY
		);
	}
	/**
	 * Preserve text spacing, quoted attributes, JSON-LD and whitespace-sensitive blocks.
	 *
	 * Removes comments, collapses every whitespace run to one space (inside tags too, outside quotes)
	 * and drops the whitespace that sits next to a block-level or non-rendering tag, where a browser
	 * ignores it anyway. A single space between two inline elements or words is always kept.
	 */
	public static function minify_html( string $html ): string {
		$edge  = '~^</?(?:html|head|body|title|meta|link|base|div|section|article|header|footer|main|nav|aside|address|ul|ol|li|dl|dt|dd|table|thead|tbody|tfoot|tr|td|th|caption|colgroup|col|h[1-6]|p|form|fieldset|legend|blockquote|figure|figcaption|hr|br|details|summary|dialog|select|option|optgroup|datalist|source|track|template|noscript)(?=[\s/>])~i';
		$parts = preg_split( '~(<script\b[^>]*>.*?</script\s*>|<style\b[^>]*>.*?</style\s*>|<pre\b[^>]*>.*?</pre\s*>|<textarea\b[^>]*>.*?</textarea\s*>|<svg\b[^>]*>.*?</svg\s*>)~is', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		foreach ( $parts as $i => &$part ) {
			if ( $i % 2 ) {
				continue; }
			$tokens = preg_split( '~(<!--.*?-->|<(?:[^>"\']+|"[^"]*"|\'[^\']*\')*>)~s', $part, -1, PREG_SPLIT_DELIM_CAPTURE );
			foreach ( $tokens as $index => &$token ) {
				if ( $index % 2 ) {
					if ( strpos( $token, '<!--' ) === 0 ) {
						if ( ! preg_match( '/^<!--\s*(?:\[if|<!|wp:|\/wp:|ko|\/ko|\$|\/\$)/i', $token ) ) {
							$token = ''; }
					} elseif ( preg_match( '/\s/', $token ) ) {
						$token = preg_replace_callback(
							'~("[^"]*"|\'[^\']*\')|\s+~',
							static function ( array $m ): string {
								return isset( $m[1] ) && $m[1] !== '' ? $m[1] : ' '; },
							$token
						);
						$token = preg_replace( '~\s+>$~', '>', $token ); }
				} else {
					$token = preg_replace( '~\s+~', ' ', $token );
					if ( $token === '' ) {
						continue; }
					// The tag really next to the text, looking past comments that were removed.
					$before = '';
					for ( $k = $index - 1; $k >= 0 && $before === ''; $k -= 2 ) {
						$before = $tokens[ $k ]; }
					$after = '';
					for ( $k = $index + 1; isset( $tokens[ $k ] ) && $after === ''; $k += 2 ) {
						$after = $tokens[ $k ]; }
					if ( $before !== '' && preg_match( $edge, $before ) ) {
						$token = ltrim( $token ); }
					if ( $after !== '' && preg_match( $edge, $after ) ) {
						$token = rtrim( $token ); }
				}
			}
			unset( $token );
			$part = implode( '', $tokens );
		}
		unset( $part );
		return implode( '', $parts );
	}
	private static function asset( string $src, string $extension ): string {
		if ( is_admin() || Config::asset_conflict() || ! Config::get()[ $extension === 'css' ? 'css_minify' : 'js_minify' ] ) {
			return $src; }
		$parts = wp_parse_url( $src );
		$base  = wp_parse_url( get_template_directory_uri() . '/' );
		if ( ! is_array( $parts ) || strtolower( $parts['host'] ?? '' ) !== strtolower( $base['host'] ?? '' ) || strpos( $parts['path'] ?? '', $base['path'] ) !== 0 || ! preg_match( '/(?<!\.min)\.' . $extension . '$/', $parts['path'] ) ) {
			return $src; }
		$relative = rawurldecode( substr( $parts['path'], strlen( $base['path'] ) ) );
		$file     = get_template_directory() . '/' . $relative;
		$min      = substr( $file, 0, -strlen( $extension ) - 1 ) . '.min.' . $extension;
		$root     = realpath( get_template_directory() );
		$real     = realpath( $file );
		$compiled = realpath( $min );
		if ( ! $real || ! $compiled || ! $root || strpos( wp_normalize_path( $real ), trailingslashit( wp_normalize_path( $root ) ) ) !== 0 || strpos( wp_normalize_path( $compiled ), trailingslashit( wp_normalize_path( $root ) ) ) !== 0 || filemtime( $min ) < filemtime( $file ) ) {
			return $src; }
		$url = preg_replace( '/\.' . $extension . '(?=\?|$)/', '.min.' . $extension, $src );
		return add_query_arg( 'ver', filemtime( $min ), $url );
	}
	public static function css( string $src ): string {
		return self::asset( $src, 'css' ); }
	public static function js( string $src ): string {
		return self::asset( $src, 'js' ); }
}
