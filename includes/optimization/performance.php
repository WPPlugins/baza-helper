<?php
namespace BazaHelper\Optimization;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/** Independent, opt-in resource transformations; never modify provider source files. */
final class Performance {
	public static function handles( string $key ): array {
		return array_values( array_filter( preg_split( '/\R/', Config::get()[ $key ] ) ) );}
	public static function boot(): void {
		add_action( 'template_redirect', array( self::class, 'buffer' ), 60 );
		add_action( 'wp_enqueue_scripts', array( self::class, 'scripts' ), 120 );
		add_action( 'wp_print_scripts', array( self::class, 'defer_builder_js' ), 1 );
		add_action( 'wp_print_footer_scripts', array( self::class, 'defer_builder_js' ), 1 );
		add_action( 'wp_print_scripts', array( self::class, 'defer_all_js' ), 2 );
		add_action( 'wp_print_footer_scripts', array( self::class, 'defer_all_js' ), 2 );
		add_filter( 'style_loader_src', array( self::class, 'fonts' ), 60 );
		add_filter( 'style_loader_tag', array( self::class, 'style_tag' ), 60, 4 );
		add_action( 'wp_head', array( self::class, 'head' ), 2 );
		add_action( 'wp_head', array( self::class, 'auto_font_preloads' ), 3 );
		add_filter(
			baza_helper_theme_contract( 'hook', 'js_config' ),
			static function ( array $config ): array {
				$config['reveal']['initiallyVisible'] = Config::get()['protect_lcp'] ? 'static' : 'animate';
				return $config;
			}
		);
	}
	private static function active(): bool {
		return ! is_admin() && ! is_preview() && ! wp_doing_ajax() && ! wp_doing_cron() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST );}
	public static function scripts(): void {
		if ( ! self::active() || Config::asset_conflict() ) {
			return;}
		foreach ( self::handles( 'defer_js_handles' )as$handle ) {
			if ( wp_script_is( $handle, 'registered' ) ) {
				wp_script_add_data( $handle, 'strategy', 'defer' );}
		}
		if ( Config::get()['lazy_video'] ) {
			\BazaHelper\Assets::front( 'lazy-video' );
			wp_add_inline_script( 'baza-helper-lazy-video', 'window.bazaHelperLazyVideo=' . wp_json_encode( array( 'phonePoster' => (bool) Config::get()['video_phone_poster'] ) ) . ';', 'before' );
		}
		if ( Config::get()['iframe_facade'] ) {
			\BazaHelper\Assets::front( 'facade' );
		}
		if ( ( Config::critical_active() && self::handles( 'defer_css_handles' ) ) || Config::get()['native_paste'] ) {
			\BazaHelper\Assets::front( 'performance' );
			wp_add_inline_script( 'baza-helper-performance', 'window.bazaHelperPerformance=' . wp_json_encode( array( 'nativePaste' => Config::get()['native_paste'] ) ) . ';', 'before' );
		}
	}
	/**
	 * Opt-in `defer_builder_js`: the scripts of Elementor and its add-ons (waypoints, numerator, frontend, webpack runtime, modules, core UI,
	 * Happy / Royal / Elementor Pro files...) are the long list of requests PageSpeed shows under "Network dependency tree". They are found by
	 * where they live (an Elementor plugin folder), not by name, so new add-ons and versions are covered. Rules that keep it safe:
	 * jQuery itself stays as it is; a script with an inline script printed AFTER it keeps blocking (that code would run before the deferred
	 * file); WordPress's own dependency logic keeps order (a blocking script that needs a deferred one makes it blocking too); nothing changes
	 * in the editor, the preview or for a handle that already has a strategy.
	 */
	public static function defer_builder_js(): void {
		if ( ! Config::get()['defer_builder_js'] || ! self::active() || Config::asset_conflict() || isset( $_GET['elementor-preview'] ) || is_customize_preview() ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only tells a builder preview apart.
			return; }
		$scripts = wp_scripts();
		$folders = array( '/plugins/elementor/', '/plugins/elementor-pro/', '/plugins/happy-elementor-addons/', '/plugins/royal-elementor-addons/', '/plugins/essential-addons-for-elementor-lite/', '/plugins/header-footer-elementor/' );
		foreach ( $scripts->registered as $handle => $script ) {
			$src = is_string( $script->src ) ? $script->src : '';
			if ( '' === $src || 0 === strpos( $handle, 'jquery' ) || $scripts->get_data( $handle, 'strategy' ) || $scripts->get_data( $handle, 'after' ) ) {
				continue; }
			foreach ( $folders as $folder ) {
				if ( false !== strpos( $src, $folder ) ) {
					wp_script_add_data( $handle, 'strategy', 'defer' );
					break; }
			}
		}
	}
	/**
	 * Opt-in `defer_all_js`: every script the page loads from a file, jQuery and the theme's own included, is printed with the defer strategy,
	 * so none of them holds the first paint back. It is as safe as the three rules WordPress applies by itself (a blocking script that needs a
	 * deferred one keeps it blocking; a script with an inline script printed AFTER it stays as it is; handles that already have a strategy are
	 * left alone), plus two of ours: visitors who are logged in see the page as it is, and when the page prints an inline script that calls
	 * jQuery by itself (it would run before the deferred jQuery) the page buffer takes defer off jQuery again (`guard_jquery()`).
	 * Handles can be kept out with the filter `baza_helper_defer_all_exclude`.
	 */
	public static function defer_all_js(): void {
		if ( ! Config::get()['defer_all_js'] || ! self::active() || Config::asset_conflict() || is_user_logged_in() || isset( $_GET['elementor-preview'] ) || is_customize_preview() ) { // phpcs:ignore WordPress.Security.NonceVerification
			return; }
		$scripts = wp_scripts();
		$skip    = (array) apply_filters( 'baza_helper_defer_all_exclude', array_merge( array( 'wp-i18n', 'wp-hooks' ), self::handles( 'defer_all_exclude' ) ) );
		foreach ( $scripts->registered as $handle => $script ) {
			$src = is_string( $script->src ) ? $script->src : '';
			if ( '' === $src || in_array( $handle, $skip, true ) || $scripts->get_data( $handle, 'strategy' ) || $scripts->get_data( $handle, 'after' ) ) {
				continue; }
			wp_script_add_data( $handle, 'strategy', 'defer' );
		}
	}
	/**
	 * Inline code that only sets a jQuery option to a plain value (WordPress's own `jQuery.uiBackCompat = true;` before jQuery UI): it can
	 * wait for jQuery as a module script, which runs in document order together with the deferred scripts.
	 */
	public static function plain_jquery_setting( string $code ): bool {
		$code = trim( (string) preg_replace( '~//#\s*sourceURL=\S+~', '', $code ) );
		return '' !== $code && (bool) preg_match( '~^(?:\s*jQuery(?:\.\w+)+\s*=\s*(?:true|false|null|-?\d+(?:\.\d+)?|"[^"\\\r\n]*"|\'[^\'\\\r\n]*\')\s*;)+$~', $code );
	}

	/** The page prints inline code that calls jQuery itself: jQuery keeps loading before it (defer taken off its two files). */
	public static function guard_jquery( string $html ): string {
		if ( ! preg_match_all( '~<script\b(?![^>]*\bsrc=)(?![^>]*type=["\'](?:application/(?:ld\+)?json|text/(?:template|html)|importmap|speculationrules))[^>]*>(.*?)</script>~is', $html, $inline ) ) {
			return $html; }
		// A plain setting is moved to a module script (it waits for jQuery in document order) instead of holding jQuery back.
		$html = (string) preg_replace_callback(
			'~<script\b(?![^>]*\bsrc=)(?![^>]*\btype=)([^>]*\bid=["\'][^"\']*-js-before["\'][^>]*)>(.*?)</script>~is',
			static function ( array $m ): string {
				return self::plain_jquery_setting( $m[2] ) ? '<script type="module" ' . trim( $m[1] ) . '>' . $m[2] . '</script>' : $m[0]; },
			$html
		);
		preg_match_all( '~<script\b(?![^>]*\bsrc=)(?![^>]*type=["\'](?:application/(?:ld\+)?json|text/(?:template|html)|importmap|speculationrules|module))[^>]*>(.*?)</script>~is', $html, $inline );
		$uses = false;
		foreach ( $inline[1] as $code ) {
			if ( preg_match( '~(?<![\w$.])(?:jQuery|\$)\s*[(.]~', $code ) ) {
				$uses = true;
				break; }
		}
		if ( ! $uses ) {
			return $html; }
		return (string) preg_replace_callback(
			'~<script\b[^>]*\bsrc=["\'][^"\']*/wp-includes/js/jquery/jquery(?:-migrate)?(?:\.min)?\.js[^"\']*["\'][^>]*>~i',
			static function ( array $m ): string {
				return preg_replace( '~\s(?:defer|data-wp-strategy=["\']defer["\'])(?=[\s>])~i', '', $m[0] ); },
			$html
		);
	}
	public static function head(): void {
		if ( ! self::active() || Config::asset_conflict() ) {
			return;}
		$config = Config::get();
		$mimes = array(
			'woff2' => 'font/woff2',
			'woff'  => 'font/woff',
			'ttf'   => 'font/ttf',
			'otf'   => 'font/otf',
		);
		foreach ( array_filter( preg_split( '/\R/', $config['font_preloads'] ) )as$url ) {
			$url       = baza_helper_asset_url( $url );
			$extension = strtolower( pathinfo( wp_parse_url( $url, PHP_URL_PATH ), PATHINFO_EXTENSION ) );
			if ( isset( $mimes[ $extension ] ) ) {
				echo wp_kses( '<link rel="preload" as="font" crossorigin href="' . esc_url( $url ) . '" type="' . esc_attr( $mimes[ $extension ] ) . '">' . "\n", array( 'link' => array( 'rel' => true, 'as' => true, 'crossorigin' => true, 'href' => true, 'type' => true, 'media' => true, 'data-baza-helper-lcp-font' => true ) ) );}
		}
	}
	/** The first Latin font file of every @font-face in a stylesheet, woff2 first; absolute URLs. */
	public static function font_files( string $css, string $base ): array {
		return array_values( array_unique( array_filter( wp_list_pluck( self::font_faces( $css, $base ), 'url' ) ) ) );
	}
	/**
	 * Every Latin @font-face of a stylesheet as family, weight and style as declared, and the best file (woff2 first, absolute URL).
	 *
	 * @return array<int, array{family:string,weight:string,style:string,url:string}>
	 */
	public static function font_faces( string $css, string $base ): array {
		$out = array();
		if ( ! preg_match_all( '/@font-face\s*\{([^{}]*)\}/i', $css, $faces ) ) {
			return $out;
		}
		foreach ( $faces[1] as $body ) {
			if ( preg_match( '/unicode-range\s*:([^;}]*)/i', $body, $range ) && stripos( $range[1], 'U+00' ) === false ) {
				continue;
			}
			if ( ! preg_match_all( '~url\(\s*(?:"([^"\r\n]*)"|\'([^\'\r\n]*)\'|([^)\s]*))\s*\)(?:\s*format\(\s*["\']?([a-z0-9-]+))?~i', $body, $urls, PREG_SET_ORDER ) ) {
				continue;
			}
			$best = '';
			foreach ( $urls as $match ) {
				$value = $match[1] ?: ( $match[2] ?: $match[3] );
				$path  = strtolower( (string) wp_parse_url( $value, PHP_URL_PATH ) );
				if ( '' === $value || str_starts_with( $value, 'data:' ) || ! preg_match( '/\.(woff2?|ttf|otf)$/', $path, $ext ) ) {
					continue;
				}
				if ( '' === $best || ( 'woff2' === $ext[1] && ! str_ends_with( strtolower( (string) wp_parse_url( $best, PHP_URL_PATH ) ), '.woff2' ) ) ) {
					$best = $value;
				}
			}
			if ( '' === $best ) {
				continue;
			}
			$family = preg_match( '/font-family\s*:\s*([^;}]*)/i', $body, $m ) ? strtolower( trim( $m[1], " \t\r\n\"'" ) ) : '';
			$weight = preg_match( '/font-weight\s*:\s*([^;}]*)/i', $body, $m ) ? strtolower( trim( $m[1] ) ) : '400';
			$style  = preg_match( '/font-style\s*:\s*([^;}]*)/i', $body, $m ) ? strtolower( trim( $m[1] ) ) : 'normal';
			$out[]  = array(
				'family' => $family,
				'weight' => $weight,
				'style'  => $style,
				'url'    => esc_url_raw( \WP_Http::make_absolute_url( $best, $base ) ),
			);
		}
		return $out;
	}
	/**
	 * Preloads a font only when the visitors' browsers reported that the largest element of this page (its LCP) is text set in it
	 * (`Lcp::fonts()`); a font nobody proved the LCP needs is not preloaded, because every preloaded file is fetched at high priority and
	 * competes with the blocking stylesheet. The manual list `font_preloads` counts toward the same limit (`font_preload_max`).
	 */
	public static function auto_font_preloads(): void {
		$config = Config::get();
		if ( ! self::active() || Config::asset_conflict() || ! $config['font_preload_auto'] ) {
			return;
		}
		$manual = array_map( 'baza_helper_asset_url', array_filter( preg_split( '/\R/', $config['font_preloads'] ) ) );
		$mimes  = array(
			'woff2' => 'font/woff2',
			'woff'  => 'font/woff',
			'ttf'   => 'font/ttf',
			'otf'   => 'font/otf',
		);
		$slots  = max( 0, (int) $config['font_preload_max'] - count( $manual ) );
		$done   = array();
		foreach ( Lcp::fonts() as $font ) {
			if ( count( $done ) >= $slots ) {
				break;
			}
			$url       = baza_helper_asset_url( $font['url'] );
			$extension = strtolower( pathinfo( (string) wp_parse_url( $url, PHP_URL_PATH ), PATHINFO_EXTENSION ) );
			if ( in_array( $url, $manual, true ) || in_array( $url . '|' . $font['media'], $done, true ) || ! isset( $mimes[ $extension ] ) ) {
				continue;
			}
			$done[] = $url . '|' . $font['media'];
			echo wp_kses( '<link rel="preload" as="font" crossorigin href="' . esc_url( $url ) . '" type="' . esc_attr( $mimes[ $extension ] ) . '"' . ( $font['media'] ? ' media="' . esc_attr( $font['media'] ) . '"' : '' ) . ' data-baza-helper-lcp-font>' . "\n", array( 'link' => array( 'rel' => true, 'as' => true, 'crossorigin' => true, 'href' => true, 'type' => true, 'media' => true, 'data-baza-helper-lcp-font' => true ) ) );
		}
	}
	/**
	 * Whether a stylesheet handle is loaded after the first paint: listed in `defer_css_handles` (a trailing * matches a prefix, so a
	 * merged file whose handle changes with its content, `baza-combined-css-*`, can be listed), or a merged file made only of such handles.
	 */
	public static function is_deferred( string $handle ): bool {
		foreach ( self::handles( 'defer_css_handles' ) as $entry ) {
			if ( $entry === $handle || ( '*' === substr( $entry, -1 ) && 0 === strpos( $handle, substr( $entry, 0, -1 ) ) ) ) {
				return true;
			}
		}
		return (bool) wp_styles()->get_data( $handle, 'baza_helper_defer' );
	}
	public static function style_tag( string $tag, string $handle, string $href, string $media ): string {
		if ( ! self::active() || Config::asset_conflict() || ! Config::critical_active() || ! self::is_deferred( $handle ) ) {
			return $tag;}
		$processor = new \WP_HTML_Tag_Processor( $tag );
		if ( ! $processor->next_tag( 'LINK' ) || $processor->get_attribute( 'rel' ) !== 'stylesheet' ) {
			return $tag;}
		$processor->set_attribute( 'media', 'print' );
		$processor->set_attribute( 'data-baza-helper-style-media', $media ?: 'all' );
		// No preload: a media="print" stylesheet is fetched at the lowest priority, which is the point. A preload would make every
		// deferred file compete with the first picture and the fonts. The script swaps media once it has loaded; <noscript> keeps it working without JS.
		return $processor->get_updated_html() . '<noscript>' . $tag . '</noscript>';
	}
	/** Insert font-display in a copied local stylesheet, retaining all selectors/media scopes. */
	public static function fonts( string $src ): string {
		$config = Config::get();
		if ( ! self::active() || Config::asset_conflict() || ! $config['font_display_swap'] ) {
			return $src;}
		$url  = wp_parse_url( $src );
		$home = wp_parse_url( home_url( '/' ) );
		if ( strtolower( $url['host'] ?? '' ) !== strtolower( $home['host'] ?? '' ) ) {
			return $src;}
		$file = \BazaHelper\ImageFormats\Paths::css_path( $src );
		if ( ! $file || filesize( $file ) > 524288 ) {
			return $src;}
		$css = (string) baza_helper_read_file( $file );
		if ( stripos( $css, '@font-face' ) === false ) {
			return $src;}
		$updated = preg_replace_callback(
			'/(@font-face\s*\{)([^{}]*)(\})/i',
			static function ( $match ) {
				$body = preg_replace( '/font-display\s*:[^;}]*(?:;|$)/i', '', $match[2] );
				return $match[1] . rtrim( $body ) . ';font-display:swap;' . $match[3];
			},
			$css
		);
		if ( $updated === $css ) {
			return $src;}
		$updated = preg_replace_callback(
			'~url\(\s*(?:"([^"\r\n]*)"|\'([^\'\r\n]*)\'|([^\)\s]*))\s*\)~i',
			static function ( $match ) use ( $src ) {
				$value = ( $match[1] ?? '' ) ?: ( ( $match[2] ?? '' ) ?: ( $match[3] ?? '' ) );
				if ( ! $value || preg_match( '~^(?:[a-z][a-z0-9+.-]*:|//|#)~i', $value ) ) {
					return $match[0];
				}return 'url("' . esc_url_raw( \WP_Http::make_absolute_url( $value, $src ) ) . '")';
			},
			$updated
		);
		$root    = \BazaHelper\ImageFormats\Styles::root();
		if ( is_link( $root ) || ! wp_mkdir_p( $root ) || ! \BazaHelper\ImageFormats\Paths::within( $root, \BazaHelper\ImageFormats\Paths::uploads()['basedir'] ) ) {
			return $src;}
		$name   = 'font-' . hash( 'sha256', $src . '|' . $updated ) . '.css';
		$output = $root . '/' . $name;
		if ( is_link( $output ) ) {
			return $src;}
		if ( ! is_file( $output ) && file_put_contents( $output, $updated, LOCK_EX ) === false ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Local file inside the plugin or uploads directory.
			return $src;}
		return trailingslashit( \BazaHelper\ImageFormats\Styles::url() ) . $name;
	}
	/**
	 * Width and height of a local image from its file (uploads, wp-content or wp-includes): JPEG, PNG, GIF, WebP, AVIF and SVG.
	 * An SVG has no pixel size of its own, so its `width` / `height` (or, without them, its `viewBox`) give the proportions the browser
	 * needs to reserve the space; the file is read as text (first 4 KB, no XML parser).
	 *
	 * @return int[] [width, height] or an empty array.
	 */
	public static function image_size( string $url ): array {
		if ( ! preg_match( '~^[a-z][a-z0-9+.-]*:~i', $url ) ) {
			$url = \WP_Http::make_absolute_url( $url, home_url( '/' ) );}
		static $cache = array();
		if ( isset( $cache[ $url ] ) ) {
			return $cache[ $url ];
		}if ( count( $cache ) > 300 ) {
			return array();}
		$parsed = wp_parse_url( $url );
		if ( ! is_array( $parsed ) || ! preg_match( '/\.(png|jpe?g|gif|webp|avif|svg)$/i', $parsed['path'] ?? '' ) ) {
			return $cache[ $url ] = array();}
		$uploads = wp_upload_dir( null, false );
		$roots   = array(
			array( $uploads['baseurl'], $uploads['basedir'] ),
			array( content_url(), baza_helper_content_dir() ),
			array( includes_url(), baza_helper_root_dir() . WPINC . '/' ),
		);
		$path    = rawurldecode( (string) $parsed['path'] );
		$file    = '';
		foreach ( $roots as $root ) {
			$base = wp_parse_url( $root[0] );
			if ( ! is_array( $base ) || strtolower( $parsed['host'] ?? '' ) !== strtolower( $base['host'] ?? '' ) ) {
				continue; }
			$prefix = trailingslashit( $base['path'] ?? '' );
			if ( 0 === strpos( $path, $prefix ) ) {
				$file = trailingslashit( $root[1] ) . substr( $path, strlen( $prefix ) );
				break; }
		}
		if ( '' === $file || false !== strpos( $file, '..' ) || ! is_file( $file ) ) {
			return $cache[ $url ] = array();}
		if ( preg_match( '/\.svg$/i', $file ) ) {
			return $cache[ $url ] = self::svg_size( $file );}
		$info = wp_getimagesize( $file );
		return $cache[ $url ] = $info ? array( (int) $info[0], (int) $info[1] ) : array();
	}
	/** Size of an SVG from the root element: numeric width and height, else the viewBox. Percentages and other units are not guessed. */
	private static function svg_size( string $file ): array {
		$head = baza_helper_read_file( $file, 4096 );
		if ( ! is_string( $head ) || ! preg_match( '/<svg\b([^>]*)>/is', $head, $tag ) ) {
			return array(); }
		$number = static function ( string $name ) use ( $tag ): float {
			return preg_match( '/\s' . $name . '\s*=\s*["\']\s*([0-9]*\.?[0-9]+)\s*(?:px)?\s*["\']/i', $tag[1], $m ) ? (float) $m[1] : 0.0;
		};
		$w = $number( 'width' );
		$h = $number( 'height' );
		if ( ( $w <= 0 || $h <= 0 ) && preg_match( '/\sviewBox\s*=\s*["\']\s*[-0-9.]+[\s,]+[-0-9.]+[\s,]+([0-9]*\.?[0-9]+)[\s,]+([0-9]*\.?[0-9]+)\s*["\']/i', $tag[1], $m ) ) {
			$w = (float) $m[1];
			$h = (float) $m[2]; }
		return $w > 0 && $h > 0 ? array( (int) round( $w ), (int) round( $h ) ) : array();
	}
	/** @var string[] Paths of the pictures learned as the largest ones of this page; they are never lazy-loaded. */
	private static $lcp_paths = array();
	public static function images( string $html ): string {
		$config    = Config::get();
		$processor = new \WP_HTML_Tag_Processor( $html );
		$count     = 0;
		while ( $processor->next_tag( 'IMG' ) ) {
			++$count;
			$src = $processor->get_attribute( 'src' );
			if ( is_string( $src ) ) {
				$processor->set_attribute( 'src', baza_helper_asset_url( $src ) );}
			if ( $config['image_dimensions'] && ( ! $processor->get_attribute( 'width' ) || ! $processor->get_attribute( 'height' ) ) ) {
				$src  = $processor->get_attribute( 'src' );
				$size = is_string( $src ) ? self::image_size( $src ) : array();
				if ( $size && ! $processor->get_attribute( 'width' ) && ! $processor->get_attribute( 'height' ) ) {
					$processor->set_attribute( 'width', $size[0] );
					$processor->set_attribute( 'height', $size[1] );}
			}
			if ( self::$lcp_paths && 'lazy' === $processor->get_attribute( 'loading' ) && is_string( $processor->get_attribute( 'src' ) ) && in_array( (string) wp_parse_url( $processor->get_attribute( 'src' ), PHP_URL_PATH ), self::$lcp_paths, true ) ) {
				// The preloaded largest picture must not wait for lazy loading: that asks the browser for two opposite things.
				$processor->remove_attribute( 'loading' );
				$processor->set_attribute( 'fetchpriority', 'high' );
			}
			if ( $config['lazy_images'] && $count > 3 && ! $processor->get_attribute( 'loading' ) && $processor->get_attribute( 'fetchpriority' ) !== 'high' ) {
				$processor->set_attribute( 'loading', 'lazy' );
				$processor->set_attribute( 'decoding', 'async' );}
		}
		$html = $processor->get_updated_html();
		return baza_helper_theme_accessible_markup( $html );
	}
	/**
	 * Autoplay videos (a hero loop of many megabytes) are not downloaded while the page is loading: the address moves to `data-baza-helper-src`, the
	 * script `lazy-video.js` puts it back after the page has loaded, when the video is on the screen and the connection is not slow. A video
	 * the visitor starts by hand keeps its address and loads only its first frame (`preload="metadata"`).
	 */
	public static function videos( string $html ): string {
		if ( false === stripos( $html, '<video' ) ) {
			return $html;}
		$processor = new \WP_HTML_Tag_Processor( $html );
		$inside    = false;
		$lazy      = false;
		while ( $processor->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
			$tag = $processor->get_tag();
			if ( 'VIDEO' === $tag ) {
				if ( $processor->is_tag_closer() ) {
					$inside = false;
					continue;}
				$inside = true;
				$lazy   = null !== $processor->get_attribute( 'autoplay' );
				if ( $lazy ) {
					$processor->set_attribute( 'preload', 'none' );
					$processor->set_attribute( 'data-baza-helper-video', '1' );
					$src = $processor->get_attribute( 'src' );
					if ( is_string( $src ) && '' !== $src ) {
						$processor->set_attribute( 'data-baza-helper-src', $src );
						$processor->remove_attribute( 'src' );}
				} elseif ( 'none' !== $processor->get_attribute( 'preload' ) ) {
					$processor->set_attribute( 'preload', 'metadata' );}
			} elseif ( 'SOURCE' === $tag && $inside && $lazy && ! $processor->is_tag_closer() ) {
				$src = $processor->get_attribute( 'src' );
				if ( is_string( $src ) && '' !== $src ) {
					$processor->set_attribute( 'data-baza-helper-src', $src );
					$processor->remove_attribute( 'src' );}
			}
		}
		return $processor->get_updated_html();
	}
	/**
	 * An embedded YouTube video (an iframe of youtube.com/embed or youtube-nocookie.com/embed) becomes a cover: the picture of the video and a play button.
	 * The player, which is hundreds of kilobytes of script, is loaded by assets/js/facade.js when the visitor clicks. Only the plain embeds are changed:
	 * one that starts by itself (autoplay=1) or carries data-baza-no-facade is left as it is.
	 */
	public static function facades( string $html ): string {
		if ( false === stripos( $html, '<iframe' ) ) {
			return $html;
		}
		$styled = false;
		return (string) preg_replace_callback(
			'~<iframe\b[^>]*>\s*</iframe>~i',
			static function ( array $match ) use ( &$styled ): string {
				$tag = new \WP_HTML_Tag_Processor( $match[0] );
				if ( ! $tag->next_tag( 'iframe' ) || null !== $tag->get_attribute( 'data-baza-no-facade' ) ) {
					return $match[0];
				}
				$src = (string) ( $tag->get_attribute( 'src' ) ?? '' );
				if ( ! preg_match( '~^(?:https?:)?//(?:www\.)?youtube(?:-nocookie)?\.com/embed/([A-Za-z0-9_-]{11})(?:[/?#].*)?$~i', $src, $id ) || preg_match( '/[?&]autoplay=1/', $src ) ) {
					return $match[0];
				}
				$width  = max( 1, (int) $tag->get_attribute( 'width' ) ) > 1 ? (int) $tag->get_attribute( 'width' ) : 16;
				$height = max( 1, (int) $tag->get_attribute( 'height' ) ) > 1 ? (int) $tag->get_attribute( 'height' ) : 9;
				$title  = trim( (string) $tag->get_attribute( 'title' ) );
				$class  = trim( 'baza-helper-facade ' . preg_replace( '/[^A-Za-z0-9_ -]/', '', (string) $tag->get_attribute( 'class' ) ) );
				$embed  = ( 0 === strpos( $src, '//' ) ? 'https:' . $src : $src ) . ( false === strpos( $src, '?' ) ? '?' : '&' ) . 'autoplay=1';
				$css    = '';
				if ( ! $styled ) {
					$styled = true;
					$css    = \BazaHelper\Output::style_tag( 'baza-helper-facade', '.baza-helper-facade{position:relative;display:block;width:100%;max-width:100%;background:#000;overflow:hidden;cursor:pointer}.baza-helper-facade img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover}.baza-helper-facade-play{position:absolute;left:50%;top:50%;width:68px;height:48px;margin:-24px 0 0 -34px;padding:0;border:0;border-radius:12px;background:rgba(0,0,0,.72);cursor:pointer}.baza-helper-facade-play:before{content:"";position:absolute;left:27px;top:14px;border-style:solid;border-width:10px 0 10px 18px;border-color:transparent transparent transparent #fff}.baza-helper-facade:hover .baza-helper-facade-play,.baza-helper-facade-play:focus-visible{background:#f00}' );
				}
				return $css . '<div class="' . esc_attr( $class ) . '" data-baza-helper-facade="' . esc_url( $embed ) . '" data-baza-helper-title="' . esc_attr( $title ) . '" style="aspect-ratio:' . $width . ' / ' . $height . '">'
					. '<img src="https://i.ytimg.com/vi/' . esc_attr( $id[1] ) . '/hqdefault.jpg" alt="" width="480" height="360" loading="lazy" decoding="async">'
					. '<button type="button" class="baza-helper-facade-play" aria-label="' . esc_attr( '' !== $title ? sprintf( /* translators: %s: title of the video. */ __( 'Play: %s', 'baza-helper' ), $title ) : __( 'Play the video', 'baza-helper' ) ) . '"></button></div>';
			},
			$html
		);
	}
	/**
	 * Takes every font preload out of the page but the ones for the fonts that visitors' browsers reported as the font of the largest
	 * text (`Lcp::fonts()`), whoever printed it: each preloaded font is fetched at high priority and competes with the stylesheet the first
	 * screen waits for. Without the learning (`lcp_preload` off) there is nothing to compare with and the page is left as it is.
	 */
	public static function font_preloads_only( string $html ): string {
		if ( ! class_exists( '\\BazaHelper\\Optimization\\Lcp' ) || ! Lcp::enabled() ) {
			return $html;
		}
		$keep = array();
		foreach ( Lcp::fonts() as $font ) {
			$keep[] = (string) wp_parse_url( baza_helper_asset_url( $font['url'] ), PHP_URL_PATH );
		}
		return (string) preg_replace_callback(
			'~<link\b[^>]*>\s*~i',
			static function ( array $match ) use ( $keep ): string {
				$tag = $match[0];
				if ( ! preg_match( '~\brel\s*=\s*["\']?preload["\']?~i', $tag ) || ! preg_match( '~\bas\s*=\s*["\']?font["\']?~i', $tag ) ) {
					return $tag;
				}
				if ( false !== strpos( $tag, 'data-baza-helper-lcp-font' ) ) {
					return $tag;
				}
				$path = preg_match( '~\bhref\s*=\s*["\']([^"\']+)["\']~i', $tag, $href ) ? (string) wp_parse_url( html_entity_decode( $href[1] ), PHP_URL_PATH ) : '';
				return '' !== $path && in_array( $path, $keep, true ) ? $tag : '';
			},
			$html
		);
	}

	public static function buffer(): void {
		$config = Config::get();
		if ( ! self::active() || is_feed() || is_trackback() || ( ! $config['image_dimensions'] && ! $config['lazy_images'] && ! $config['defer_all_js'] && ! $config['lazy_video'] && ! $config['iframe_facade'] && ! $config['font_preload_lcp_only'] ) ) {
			return;}
		self::$lcp_paths = class_exists( '\BazaHelper\Optimization\Lcp' ) ? Lcp::known_paths() : array();
		\BazaHelper\Output::rewrite(
			static function ( string $html ): string {
				if ( strlen( $html ) > 5242880 || stripos( $html, '</html>' ) === false ) {
					return $html;
				}
				if ( Config::get()['font_preload_lcp_only'] ) {
					$html = baza_helper_guard_html( array( self::class, 'font_preloads_only' ), $html );
				}
				$html = baza_helper_guard_html( array( self::class, 'images' ), $html );
				if ( Config::get()['lazy_video'] ) {
					$html = baza_helper_guard_html( array( self::class, 'videos' ), $html );}
				if ( Config::get()['iframe_facade'] ) {
					$html = baza_helper_guard_html( array( self::class, 'facades' ), $html );}
				return Config::get()['defer_all_js'] ? baza_helper_guard_html( array( self::class, 'guard_jquery' ), $html ) : $html;
			},
			\BazaHelper\Output::PERFORMANCE
		);
	}
}
