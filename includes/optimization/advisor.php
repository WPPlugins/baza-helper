<?php
/**
 * Speed advisor: reads the home page (and the last Lighthouse report, when one was imported) and lists what to turn on, with a button
 * that turns the chosen switches on, plus what only the theme's developer can fix.
 *
 * @package BazaHelper
 */

namespace BazaHelper\Optimization;

defined( 'ABSPATH' ) || exit;

final class Advisor {

	public static function boot(): void {
		add_action( 'wp_ajax_baza_helper_advisor_analyze', array( self::class, 'ajax_analyze' ) );
		add_action( 'wp_ajax_baza_helper_advisor_apply', array( self::class, 'ajax_apply' ) );
	}

	private static function authorize(): void {
		if ( ! \BazaHelper\Access::can() ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'baza-helper' ) ), 403 );
		}
		check_ajax_referer( 'baza_helper_settings_save', 'nonce' );
	}

	/** The switches the advisor may change, by the id of the advice. */
	private static function actions(): array {
		return array(
			'page_cache'    => array(
				'enabled'        => true,
			),
			'cache_lifetime' => array( 'ttl' => 21600 ),
			'combine_css'   => array( 'combine_css' => true ),
			'fonts'         => array(
				'font_display_swap' => true,
				'font_preload_auto' => true,
			),
			'builder_js'    => array( 'defer_builder_js' => true ),
			'defer_all'     => array( 'defer_all_js' => true ),
			'keep_theme_js' => array(),
			'defer_rest_css' => array(),
			'lcp'           => array(
				'lcp_preload' => true,
				'protect_lcp' => true,
			),
			'lazy_images'   => array( 'lazy_images' => true ),
			'lazy_video'    => array( 'lazy_video' => true ),
			'iframe_facade' => array( 'iframe_facade' => true ),
		);
	}

	/** The head of the page as lists: blocking stylesheets, scripts, font hints. */
	private static function head( string $html ): array {
		$head   = explode( '</head>', $html, 2 )[0];
		$p      = new \WP_HTML_Tag_Processor( $head );
		$out    = array(
			'css'           => 0,
			'scripts'       => array(),
			'font_hint'     => false,
			'font_preloads' => 0,
			'google_css'    => 0,
			'handles'       => array(),
		);
		$inline = 0;
		while ( $inline++ < 6000 && $p->next_tag() ) {
			$tag = $p->get_tag();
			if ( 'LINK' === $tag ) {
				$rel  = strtolower( (string) $p->get_attribute( 'rel' ) );
				$href = (string) $p->get_attribute( 'href' );
				if ( 'stylesheet' === $rel && '' !== (string) $p->get_attribute( 'id' ) ) {
					$out['handles'][ strtok( $href, '?' ) ] = preg_replace( '/-css$/', '', (string) $p->get_attribute( 'id' ) );
				}
				if ( 'stylesheet' === $rel && ! in_array( strtolower( (string) $p->get_attribute( 'media' ) ), array( 'print', 'none' ), true ) && null === $p->get_attribute( 'onload' ) ) {
					++$out['css'];
					if ( preg_match( '~^(?:https?:)?//fonts\.googleapis\.com/css~i', $href ) ) {
						++$out['google_css'];
					}
					if ( false !== stripos( $href, 'font' ) ) {
						$out['font_hint'] = true;
					}
				}
				if ( 'preload' === $rel && 'font' === strtolower( (string) $p->get_attribute( 'as' ) ) ) {
					++$out['font_preloads'];
				}
			} elseif ( 'SCRIPT' === $tag && $p->get_attribute( 'src' ) ) {
				$type = strtolower( (string) $p->get_attribute( 'type' ) );
				if ( '' === $type || false !== strpos( $type, 'javascript' ) ) {
					$out['scripts'][] = array(
						'id'      => preg_replace( '/-js$/', '', (string) $p->get_attribute( 'id' ) ),
						'src'     => (string) $p->get_attribute( 'src' ),
						'blocks'  => null === $p->get_attribute( 'defer' ) && null === $p->get_attribute( 'async' ),
					);
				}
			}
		}
		if ( false !== stripos( $head, '@font-face' ) ) {
			$out['font_hint'] = true;
		}
		return $out;
	}

	private static function owner( string $src ): string {
		$path = (string) wp_parse_url( $src, PHP_URL_PATH );
		if ( preg_match( '~/wp-content/themes/([^/]+)/~', $path, $m ) ) {
			/* translators: %s: theme folder. */
			return sprintf( __( 'theme %s', 'baza-helper' ), $m[1] );
		}
		if ( preg_match( '~/wp-content/plugins/([^/]+)/~', $path, $m ) ) {
			/* translators: %s: plugin folder. */
			return sprintf( __( 'plugin %s', 'baza-helper' ), $m[1] );
		}
		return false !== strpos( $path, '/wp-includes/' ) ? __( 'WordPress', 'baza-helper' ) : __( 'other', 'baza-helper' );
	}

	/** The first inline scripts of the page that call jQuery by themselves: a snippet of each. */
	private static function inline_jquery( string $html ): array {
		$out = array();
		if ( preg_match_all( '~<script\b(?![^>]*\bsrc=)(?![^>]*type=["\'](?:application/(?:ld\+)?json|text/(?:template|html)|importmap|speculationrules))([^>]*)>(.*?)</script>~is', $html, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $script ) {
				if ( preg_match( '~(?<![\w$.])(?:jQuery|\$)\s*[(.]~', $script[2] ) && ! ( preg_match( '~-js-before["\']~', $script[1] ) && Performance::plain_jquery_setting( $script[2] ) ) ) {
					$id    = preg_match( '~id=["\']([^"\']+)~', $script[1], $idm ) ? $idm[1] . ': ' : '';
					$out[] = $id . sanitize_text_field( mb_substr( trim( preg_replace( '~\s+~', ' ', $script[2] ) ), 0, 70 ) );
					if ( count( $out ) >= 3 ) {
						break; }
				}
			}
		}
		return $out;
	}

	/** The advice and the theme notes for a page. */
	public static function build( string $html, array $config, ?array $report ): array {
		$head   = self::head( $html );
		$advice = array();
		$notes  = array();
		$checks = array();
		foreach ( (array) ( $report['checks'] ?? array() ) as $check ) {
			if ( is_array( $check ) && ! empty( $check['id'] ) ) {
				$checks[ (string) $check['id'] ] = $check;
			}
		}
		$add = static function ( string $id, string $title, string $why, bool $needed, bool $auto = true ) use ( &$advice ): void {
			$advice[] = array(
				'id'     => $id,
				'title'  => $title,
				'why'    => $why,
				'needed' => $needed,
				'auto'   => $auto,
			);
		};
		$slow = isset( $checks['server-response-time'] ) || isset( $checks['document-latency-insight'] );
		$page_cache_needed = empty( $config['enabled'] );
		$add( 'page_cache', __( 'Page cache with static delivery', 'baza-helper' ), __( 'The page is built again for every visitor, which is the time to first byte. A saved copy answers at once.', 'baza-helper' ), $page_cache_needed );
		$add( 'cache_lifetime', __( 'A longer cache lifetime (6 hours)', 'baza-helper' ), __( 'A copy that lives five minutes is often gone when a visitor or a speed test arrives. The cache is cleared when content changes anyway.', 'baza-helper' ), ! empty( $config['enabled'] ) && (int) $config['ttl'] < 3600 );
		$blocking = $head['css'];
		$add( 'combine_css', __( 'Combine local stylesheets into one file', 'baza-helper' ), sprintf( /* translators: %d: number of stylesheets. */ _n( '%d stylesheet holds the first paint back.', '%d stylesheets hold the first paint back.', $blocking, 'baza-helper' ), $blocking ) . ' ' . __( 'One file is one request instead of many.', 'baza-helper' ), $blocking > 6 && empty( $config['combine_css'] ) );
		$add( 'fonts', __( 'Fonts: show text at once and load the main fonts early', 'baza-helper' ), __( 'Web fonts are found late (inside the stylesheets) and the text waits for them. Swap shows the text in a system font first; the preload starts the font download early.', 'baza-helper' ), ( $head['font_hint'] || isset( $checks['font-display'] ) ) && ( empty( $config['font_display_swap'] ) || empty( $config['font_preload_auto'] ) ) );
		$google = class_exists( '\BazaHelper\GoogleFonts\Settings' ) ? \BazaHelper\GoogleFonts\Settings::get() : array();
		$add( 'google_fonts', __( 'Google Fonts from this site, only the families the page uses', 'baza-helper' ), sprintf( /* translators: %d: number of stylesheets. */ _n( '%d Google Fonts stylesheet blocks the first paint: the browser first connects to Google, then downloads it. The fonts are kept on this site instead, and the families the page does not use are dropped.', '%d Google Fonts stylesheets block the first paint: the browser first connects to Google, then downloads them. The fonts are kept on this site instead, and the families the page does not use are dropped.', $head['google_css'], 'baza-helper' ), $head['google_css'] ), $head['google_css'] > 0 && $google && ( empty( $google['fonts_local'] ) || empty( $google['fonts_used_only'] ) ) );
		$builder = 0;
		foreach ( $head['scripts'] as $script ) {
			if ( $script['blocks'] && false !== strpos( $script['src'], '/plugins/elementor' ) ) {
				++$builder;
			}
		}
		$add( 'builder_js', __( 'Defer the scripts of Elementor and its add-ons', 'baza-helper' ), sprintf( /* translators: %d: number of scripts. */ _n( '%d builder script blocks the page while it loads.', '%d builder scripts block the page while they load.', $builder, 'baza-helper' ), $builder ), $builder > 0 && empty( $config['defer_builder_js'] ) );
		// Every script file of the page that blocks the first paint (builder scripts have their own advice above).
		$other = 0;
		foreach ( $head['scripts'] as $script ) {
			if ( $script['blocks'] && false === strpos( $script['src'], '/plugins/elementor' ) ) {
				++$other;
			}
		}
		$inline_jquery = self::inline_jquery( $html );
		$add( 'defer_all', __( 'Defer all scripts, jQuery and the theme included', 'baza-helper' ), sprintf( /* translators: %d: number of scripts. */ _n( '%d more script blocks the page while it loads.', '%d more scripts block the page while they load.', $other, 'baza-helper' ), $other ) . ' ' . __( 'The plugin defers them in a safe order and keeps jQuery first when the page runs inline code that needs it.', 'baza-helper' ), $other > 0 && empty( $config['defer_all_js'] ) );
		// Defer-all is on, yet the largest element is drawn long after the page arrived: a theme script shows or animates the first screen.
		$render_delay = 0;
		if ( isset( $checks['lcp-breakdown-insight']['detail'] ) && preg_match( '/Element render delay\s+([\d,. ]+)\s*ms/i', (string) $checks['lcp-breakdown-insight']['detail'], $rd ) ) {
			$render_delay = (int) preg_replace( '/\D/', '', $rd[1] );
		}
		$theme_scripts = array();
		foreach ( $head['scripts'] as $script ) {
			if ( '' !== $script['id'] && false !== strpos( $script['src'], '/wp-content/themes/' ) && preg_match( '/^[A-Za-z0-9_.-]{1,100}$/', $script['id'] ) ) {
				$theme_scripts[] = $script['id'];
			}
		}
		if ( ! empty( $config['defer_all_js'] ) && $render_delay > 1000 && $theme_scripts ) {
			set_transient( 'baza_helper_advisor_keep', $theme_scripts, HOUR_IN_SECONDS );
			$add( 'keep_theme_js', __( 'Keep the theme scripts out of the deferral', 'baza-helper' ), sprintf( /* translators: 1: milliseconds, 2: script handles. */ __( 'The first screen is drawn %1$s ms after the page arrives: a theme script shows it, and deferring that script delays the picture. Kept as they were: %2$s.', 'baza-helper' ), baza_helper_number( $render_delay ), implode( ', ', $theme_scripts ) ), true );
		}
		$add( 'lcp', __( 'Protect and preload the largest picture', 'baza-helper' ), __( 'The largest picture of the first screen is found and loaded first, and never lazy-loaded.', 'baza-helper' ), empty( $config['lcp_preload'] ) || empty( $config['protect_lcp'] ) );
		$autoplay_videos = 0;
		if ( preg_match_all( '/<video\b[^>]*>/i', $html, $video_tags ) ) {
			foreach ( $video_tags[0] as $video_tag ) {
				if ( preg_match( '/\sautoplay\b/i', $video_tag ) ) {
					++$autoplay_videos;
				}
			}
		}
		$add( 'lazy_video', __( 'Start autoplay videos after the page has loaded', 'baza-helper' ), sprintf( /* translators: %d: number of videos. */ _n( '%d video starts by itself: a phone downloads all of it before the page is ready. It starts after the page has loaded instead, only when it is on the screen.', '%d videos start by themselves: a phone downloads all of them before the page is ready. They start after the page has loaded instead, only when they are on the screen.', $autoplay_videos, 'baza-helper' ), $autoplay_videos ), $autoplay_videos > 0 && empty( $config['lazy_video'] ) );
		$youtube = preg_match_all( '~<iframe\b[^>]*\ssrc=["\'](?:https?:)?//(?:www\.)?youtube(?:-nocookie)?\.com/embed/~i', $html );
		$add( 'iframe_facade', __( 'Load embedded YouTube videos on click', 'baza-helper' ), sprintf( /* translators: %d: number of videos. */ _n( '%d embedded YouTube video loads its player with the page, hundreds of kilobytes that the visitor may never use.', '%d embedded YouTube videos load their players with the page, hundreds of kilobytes each that the visitor may never use.', $youtube, 'baza-helper' ), $youtube ), $youtube > 0 && empty( $config['iframe_facade'] ) );
		$images = substr_count( $html, '<img' );
		$add( 'lazy_images', __( 'Lazy-load the pictures below the first screen', 'baza-helper' ), sprintf( /* translators: %d: number of pictures. */ __( 'The page has %d pictures; those below the first screen can wait.', 'baza-helper' ), $images ), $images > 8 && empty( $config['lazy_images'] ) );
		// Stylesheets that the Lighthouse report says the page hardly uses (more than 90 % unused): left out of the home page by a rule of the
		// Scripts and styles tool. Only handles that are not merged copies and are known from the page.
		$unload = array();
		foreach ( (array) ( $report['unused'] ?? array() ) as $row ) {
			$key    = strtok( (string) ( $row['url'] ?? '' ), '?' );
			$handle = $head['handles'][ $key ] ?? '';
			if ( '' !== $handle && (float) ( $row['percent'] ?? 0 ) >= 90 && ! preg_match( '/^(?:baza-combined|wp-block|global-styles|admin-bar|dashicons)/', $handle ) && preg_match( '/^[A-Za-z0-9_.-]{1,100}$/', $handle ) ) {
				$unload[ $handle ] = round( (int) ( $row['bytes'] ?? 0 ) / 1024 );
			}
		}
		if ( $unload ) {
			set_transient( 'baza_helper_advisor_unload', array_keys( $unload ), HOUR_IN_SECONDS );
			$names = array();
			foreach ( $unload as $handle => $kb ) {
				$names[] = $handle . ' (' . $kb . ' KB)';
			}
			$add( 'unload_css', __( 'Leave out styles the home page does not use', 'baza-helper' ), __( 'Lighthouse found these stylesheets almost unused on the home page: ', 'baza-helper' ) . implode( ', ', $names ) . '. ' . __( 'They are left out of the home page only (Scripts and styles); check the page afterwards.', 'baza-helper' ), true );
		}
		// Scripts the Lighthouse report says the page hardly uses. A script cannot be cut down safely (what is "unused" now may run on a click), so the
		// advice is by owner: a third-party tag cannot be trimmed, only held back; the files of a theme or plugin can be left out of the pages that
		// do not need them, in the Scripts and styles tab.
		$unused_js = array();
		foreach ( array_slice( (array) ( $report['unused_js'] ?? array() ), 0, 6 ) as $row ) {
			$src = (string) ( $row['url'] ?? '' );

			if ( '' === $src || (int) ( $row['bytes'] ?? 0 ) < 10240 ) {
				continue;
			}

			$host  = (string) wp_parse_url( $src, PHP_URL_HOST );
			$local = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) === $host;
			/* translators: 1: file name or host, 2: owner, 3: kilobytes, 4: percent unused. */
			$unused_js[] = sprintf( __( '%1$s (%2$s, %3$d KB, %4$d%% unused)', 'baza-helper' ), $local ? wp_basename( (string) wp_parse_url( $src, PHP_URL_PATH ) ) : $host, $local ? self::owner( $src ) : __( 'third party', 'baza-helper' ), round( (int) $row['bytes'] / 1024 ), (int) ( $row['percent'] ?? 0 ) );
		}
		if ( $unused_js ) {
			$notes[] = __( 'Scripts the page hardly uses (Lighthouse): ', 'baza-helper' ) . implode( ', ', $unused_js ) . '. ' . __( 'A script cannot be cut down safely. A tag of another company (analytics, ads) can only be held back: Analytics has an option to load the tags when the page is idle. The files of your theme or plugins can be left out of the pages that do not need them: add a line "handle @/page-path/" in the Scripts and styles tab and check the page.', 'baza-helper' );
		}
		if ( isset( $checks['image-delivery-insight'] ) ) {
			$add( 'images_regen', __( 'Make phone-sized copies of the large pictures', 'baza-helper' ), __( 'Pictures that are larger than they are shown (Lighthouse). In the Images tab turn the image manager on and press "Generate" with "Regenerate all": wide pictures, also those that are already WebP, get a phone-sized copy that phones load instead of the big file.', 'baza-helper' ), true, false );
		}
		// The merged stylesheets are NOT advised to load after the Critical CSS any more: on two sites (agconstruction, bazadevelopers) the page showed
		// without its layout (a header 600 px tall, a menu in the middle of the page) and jumped when the stylesheet arrived (CLS 1.0), because a
		// generator only collects what is on the screen, and the rules that hide a mobile menu or place a header live in the deferred file.
		// What only the theme (or the plugin that owns a file) can fix.
		$blocking_files = array();
		foreach ( $head['scripts'] as $script ) {
			// WordPress's own files (jQuery) are for the plugin to defer ("Defer all scripts"), not for the theme developer.
			if ( $script['blocks'] && false === strpos( $script['src'], '/plugins/elementor' ) && false === strpos( $script['src'], '/wp-includes/' ) ) {
				$blocking_files[] = wp_basename( (string) wp_parse_url( $script['src'], PHP_URL_PATH ) ) . ' (' . self::owner( $script['src'] ) . ')';
			}
		}
		if ( $inline_jquery && ! empty( $config['defer_all_js'] ) ) {
			$notes[] = __( 'jQuery stays first because the page prints inline code that calls it by itself (wrap it in a DOMContentLoaded handler or print it with wp_add_inline_script): ', 'baza-helper' ) . implode( ' | ', $inline_jquery ) . '.';
		}
		if ( $blocking_files && empty( $config['defer_all_js'] ) ) {
			$notes[] = __( 'Scripts in the head without defer, which block the page: ', 'baza-helper' ) . implode( ', ', array_slice( array_unique( $blocking_files ), 0, 8 ) ) . '. ' . __( 'Print them with the defer strategy (wp_enqueue_script with strategy defer, or in the footer) and make sure they do not need to run before the first paint.', 'baza-helper' );
		}
		$labels = array(
			'forced-reflow-insight' => __( 'Forced reflow (a script reads sizes right after changing the page)', 'baza-helper' ),
			'color-contrast'        => __( 'Text colours with too little contrast', 'baza-helper' ),
			'aria-prohibited-attr'  => __( 'ARIA attributes that are not allowed on the element', 'baza-helper' ),
			'image-delivery-insight' => __( 'Pictures bigger than they are shown', 'baza-helper' ),
			'unused-css-rules'      => __( 'Styles that the page does not use', 'baza-helper' ),
			'mainthread-work-breakdown' => __( 'Too much work on the main thread', 'baza-helper' ),
		);
		foreach ( $labels as $id => $label ) {
			if ( isset( $checks[ $id ] ) ) {
				$notes[] = $label . ( '' !== trim( (string) ( $checks[ $id ]['detail'] ?? '' ) ) ? ': ' . $checks[ $id ]['detail'] : '' ) . '.';
			}
		}
		// Which fonts the stylesheets declare and how many rules ask for each: the two used the most are preloaded on request, the ones few rules use are listed.
		$audit = class_exists( __NAMESPACE__ . '\FontAudit' ) ? FontAudit::scan( $html ) : array( 'faces' => array() );
		$label = static function ( array $face ): string {
			$name = trim( $face['family'] ) . ' ' . $face['weight'] . ( 'normal' === $face['style'] ? '' : ' ' . $face['style'] );
			return $name . ' (' . ( $face['bytes'] ? size_format( $face['bytes'], 0 ) : '?' ) . ', ' . (int) $face['uses'] . ')';
		};
		$rare = array();
		$top  = array();
		foreach ( $audit['faces'] as $face ) {
			if ( $face['used'] && $face['uses'] <= 8 ) {
				$rare[] = $label( $face );
			}
			if ( $face['used'] && $face['uses'] > 0 && $face['bytes'] > 0 && 0 === strpos( $face['url'], home_url() ) ) {
				$top[] = $face;
			}
		}
		if ( $rare ) {
			$notes[] = __( 'Font files that few rules ask for (file, size, rules): ', 'baza-helper' ) . implode( ', ', array_slice( $rare, 0, 6 ) ) . '. ' . __( 'A font file is downloaded when a text uses it, and every one costs its size. If the neighbouring weight looks the same, remove that @font-face from the theme: the text then takes the nearest weight and the file is no longer loaded.', 'baza-helper' );
		}
		$top = array_slice( $top, 0, 2 );
		if ( $top ) {
			$urls   = array_column( $top, 'url' );
			$listed = array_filter( preg_split( '/\R/', (string) $config['font_preloads'] ) );
			$needed = (bool) array_diff( $urls, array_column( array_filter( $top, static fn( $f ) => $f['preloaded'] ), 'url' ) ) && ( ! empty( $config['font_preload_lcp_only'] ) || array_diff( $urls, $listed ) );
			set_transient( 'baza_helper_advisor_fonts', $urls, HOUR_IN_SECONDS );
			$add( 'font_preload_main', __( 'Preload the two fonts the page uses the most', 'baza-helper' ), sprintf( /* translators: %s: font files with their sizes and the number of rules. */ __( 'The most used fonts (file, size, rules): %s. The browser finds a font only after it has downloaded the stylesheet, so the text waits for a chain of requests. The preload starts the download with the page. This also turns off "Keep only the preload of the largest text\'s font", which would take these two out again.', 'baza-helper' ), implode( ', ', array_map( $label, $top ) ) ), $needed );
		}
		if ( class_exists( __NAMESPACE__ . '\ServerHints' ) ) {
			foreach ( ServerHints::notes() as $hint ) {
				$notes[] = $hint;
			}
		}
		// The other servers the page talks to.
		if ( class_exists( __NAMESPACE__ . '\ThirdParty' ) ) {
			$rows = ThirdParty::scan( $html );
			if ( count( $rows ) >= 3 ) {
				$names = ThirdParty::names();
				$lines = array();
				foreach ( array_slice( $rows, 0, 8 ) as $row ) {
					$lines[] = $row['host'] . ' (' . $names[ $row['kind'] ] . ', ' . $row['count'] . ')';
				}
				$notes[] = __( 'Other servers the home page talks to (host, kind, requests): ', 'baza-helper' ) . implode( ', ', $lines ) . '. ' . __( 'Each one is a new connection before it can send a byte, and its scripts compete for the main thread. Keep what you need; load chats, maps and videos on a click or after the first touch (the YouTube option above does it for videos); remove the rest.', 'baza-helper' );
			}
		}
		// A compiled file older than the source it is made from: the build was not run, or not uploaded, after the last change.
		if ( class_exists( __NAMESPACE__ . '\StaleBuild' ) ) {
			$stale = array();
			foreach ( StaleBuild::scan( $html ) as $row ) {
				/* translators: 1: compiled file, 2: its build date, 3: source file, 4: the date it was changed. */
				$stale[] = sprintf( __( '%1$s (built %2$s, but %3$s changed %4$s)', 'baza-helper' ), $row['file'], wp_date( 'Y-m-d H:i', $row['built'] ), $row['source'], wp_date( 'Y-m-d H:i', $row['changed'] ) );
			}
			if ( $stale ) {
				$notes[] = __( 'These files look out of date: a source file was changed after they were built: ', 'baza-helper' ) . implode( '; ', $stale ) . '. ' . __( 'Run the build again and upload the result; until then the page serves the old styles or scripts (a removed font or a fixed rule can still be there).', 'baza-helper' );
			}
		}
		// Cookies that kept pages out of the cache in the last warm-up.
		$blockers = class_exists( __NAMESPACE__ . '\Warm' ) ? Warm::cookie_blockers() : array();
		if ( $blockers ) {
			$names = array();
			foreach ( array_slice( $blockers, 0, 5, true ) as $cookie => $pages ) {
				$names[] = $cookie . ' (' . $pages . ')';
			}
			$notes[] = __( 'The last warm-up could not cache pages because of these cookies (cookie, pages): ', 'baza-helper' ) . implode( ', ', $names ) . '. ' . __( 'If a cookie is only a visit mark or a counter, add its name to "Cookies that do not stop page caching" in the Page cache card, and the pages are cached without it. A login, cart or session cookie must stay out of that list.', 'baza-helper' );
		}
		return array(
			'advice' => $advice,
			'notes'  => $notes,
			'report' => $report ? (string) ( $report['date'] ?? '' ) : '',
		);
	}

	public static function ajax_analyze(): void {
		self::authorize();
		$response = wp_remote_get(
			home_url( '/' ),
			array(
				'timeout'             => 12,
				'redirection'         => 2,
				'sslverify'           => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter for requests the site makes to itself.
				'limit_response_size' => 2097152,
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			wp_send_json_error( array( 'message' => is_wp_error( $response ) ? $response->get_error_message() : __( 'The home page did not answer with HTTP 200.', 'baza-helper' ) ) );
		}
		$report = get_option( 'baza_helper_lighthouse_report', null );
		wp_send_json_success( self::build( (string) wp_remote_retrieve_body( $response ), Config::get(), is_array( $report ) ? $report : null ) );
	}

	public static function ajax_apply(): void {
		self::authorize();
		$ids     = isset( $_POST['ids'] ) ? array_map( 'sanitize_key', \BazaHelper\Request::post_array( 'ids' ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in self::authorize() above; each id is sanitized and matched against the fixed list below.
		$actions = self::actions();
		$config  = Config::get();
		$changed = 0;
		$left_out = 0;
		foreach ( $ids as $id ) {
			if ( 'defer_rest_css' === $id ) {
				$config['defer_css_handles'] = implode( "\n", array_unique( array_filter( array_merge( preg_split( '/\R/', (string) $config['defer_css_handles'] ), array( 'baza-combined-css-*' ) ) ) ) );
				++$changed;
				continue;
			}
			if ( 'keep_theme_js' === $id ) {
				$keep = array_filter( (array) get_transient( 'baza_helper_advisor_keep' ), 'is_string' );
				if ( $keep ) {
					$config['defer_all_exclude'] = implode( "\n", array_unique( array_filter( array_merge( preg_split( '/\R/', (string) $config['defer_all_exclude'] ), $keep ) ) ) );
					++$changed;
				}
				continue;
			}
			if ( 'font_preload_main' === $id ) {
				$urls = array_filter( (array) get_transient( 'baza_helper_advisor_fonts' ), 'is_string' );
				if ( $urls ) {
					$config['font_preloads']        = implode( "\n", array_slice( $urls, 0, 2 ) );
					$config['font_preload_lcp_only'] = false;
					++$changed;
				}
				continue;
			}
			if ( 'google_fonts' === $id && class_exists( '\BazaHelper\GoogleFonts\Settings' ) ) {
				$fonts = array_merge( \BazaHelper\GoogleFonts\Settings::get(), array( 'fonts_local' => 1, 'fonts_used_only' => 1 ) );
				update_option( \BazaHelper\GoogleFonts\Settings::OPTION, \BazaHelper\GoogleFonts\Settings::sanitize( $fonts ) );
				++$changed;
				continue;
			}
			if ( 'unload_css' === $id && class_exists( '\BazaHelper\ElementorKit\Unloader' ) ) {
				$handles = array_filter( (array) get_transient( 'baza_helper_advisor_unload' ), 'is_string' );
				$text    = \BazaHelper\ElementorKit\Unloader::text();
				foreach ( $handles as $handle ) {
					$text .= "\n" . $handle . ' @front';
				}
				if ( $handles ) {
					update_option( \BazaHelper\ElementorKit\Unloader::OPTION, \BazaHelper\ElementorKit\Unloader::normalize( $text ), true );
					$left_out = count( $handles );
					++$changed;
				}
				continue;
			}
			if ( isset( $actions[ $id ] ) ) {
				$config = array_merge( $config, $actions[ $id ] );
				++$changed;
			}
		}
		if ( ! $changed ) {
			wp_send_json_error( array( 'message' => __( 'Choose at least one recommendation.', 'baza-helper' ) ) );
		}
		update_option( OPTION, Config::sanitize( $config ) );
		// The pages saved so far were made with the old settings; the cache starts again and is warmed up.
		if ( class_exists( __NAMESPACE__ . '\Storage' ) ) {
			Storage::purge();
		}
		if ( class_exists( __NAMESPACE__ . '\Warm' ) && Config::get()['enabled'] ) {
			Warm::start();
		}
		wp_send_json_success( array( 'message' => sprintf( /* translators: %d: number of recommendations. */ _n( '%d recommendation was turned on and the cache was cleared. Check the site now.', '%d recommendations were turned on and the cache was cleared. Check the site now.', $changed, 'baza-helper' ), $changed ) ) );
	}

	public static function render(): void {
		echo '<div class="baza-helper-ui-card" id="baza-helper-advisor"><h3>' . esc_html__( 'Speed advisor', 'baza-helper' ) . '</h3>';
		echo '<p class="description">' . esc_html__( 'Reads your home page (and the last Lighthouse report you imported below), lists what to turn on in this plugin and what only the theme can fix.', 'baza-helper' ) . '</p>';
		echo '<div class="baza-helper-image-actions"><button type="button" class="bbc-button bbc-button-primary" id="baza-helper-advisor-run">' . esc_html__( 'Analyze this site', 'baza-helper' ) . '</button></div>';
		echo '<div id="baza-helper-advisor-result" class="baza-helper-advisor-result" hidden></div></div>';
	}
}
