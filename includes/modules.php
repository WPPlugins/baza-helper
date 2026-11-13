<?php
/**
 * The tools Baza Helper is made of, as data: what each one is, whether it is on, and a line or
 * two of live status for the dashboard. Tools that can be switched off are simply not loaded
 * while off (see baza-helper.php) and their tab disappears.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class Modules {

	public const OPTION = 'baza_helper_modules';

	/** Keys of the tools that can be turned off. Everything else is always on. */
	public const TOGGLEABLE = array(
		'menu', 'image-formats', 'optimization', 'site-identity', 'link-checker', 'external-links', 'environment', 'backup', 'media-replace', 'security', 'redirects', 'translate', 'child-theme', 'fonts', 'unload', 'elementor', 'svg-media', 'admin-bar', 'review', 'analytics', 'seo-technical', 'diagnostics', 'settings-porter', 'shortcodes', 'cta', 'entries', 'messengers', 'search-replace', 'seo-import', 'cyr-to-lat', 'breadcrumbs', 'order', 'html-sitemap', 'media-sync', 'duplicate', 'translation-links', 'cf7', 'helpers',
		'content-review', 'internal-links', 'custom-code', 'db-cleanup', 'antivirus', 'unused-images', 'git-update', 'list-columns', 'search-insights',
	);

	/** Cards whose switch is a setting of their own (the tab stays, the thing it controls goes off): key => callable on / off. */
	public const SWITCHES = array(
		'cookies',
		'smtp',
	);

	/** Master switch: while it is on every tool below is off at once (each keeps its own switch, so turning it off again brings back what was on). */
	/** Tools that changed their key: new key => old key. */
	public const RENAMED = array( 'messengers' => 'telegram' );

	/** Tools that are not part of every build: key => the name of the feature they belong to (empty in the directory build). */
	public const PRO = array(
		'smtp'       => 'Email SMTP',
		'git-update' => 'Git Updates',
		'db-cleanup' => 'Database Cleanup',
		'antivirus' => 'Antivirus',
		'unused-images' => 'Unused Images',
		'list-columns' => 'List columns',
		'internal-links' => 'Internal links',
		'content-review' => 'Content Review',
		'custom-code' => 'Custom CSS & JavaScript',
		'search-insights' => 'Search Insights',
	);

	public const PAUSE_OPTION = 'baza_helper_paused';

	/**
	 * Whether Baza Helper is paused as a whole: `define( 'BAZA_HELPER_PAUSED', true );` in wp-config.php (works even when the
	 * admin cannot be reached), or the switch on the dashboard.
	 */
	public static function paused(): bool {
		return ( defined( 'BAZA_HELPER_PAUSED' ) && BAZA_HELPER_PAUSED ) || ! empty( get_option( self::PAUSE_OPTION, 0 ) );
	}

	/** The cookie banner's own switch (`baza_helper_landing_settings[cookie][enabled]`). */
	private static function cookie_on(): bool {
		return function_exists( '\BazaHelper\Landing\settings' ) && ! empty( \BazaHelper\Landing\settings()['cookie']['enabled'] );
	}

	/** Whether a tool is on. Safe to call before init (no translated text). */
	/** Whether a tool is not available on this site (always false in the directory build). */
	public static function locked( string $key ): bool {
		return isset( self::PRO[ $key ] ) && ! License::can( self::PRO[ $key ] );
		return false;
	}

	/**
	 * Pro options that live inside a tool (not tools of their own): they get a card on the Dashboard while locked, so the paid parts are seen
	 * without opening each screen. key => English feature name, icon (a tab icon) and the tool that holds the option.
	 *
	 * @return array<string,array{name:string,title:string,text:string,icon:string,section:string}>
	 */
	public static function pro_options(): array {
		$list = array(
			'journey-analytics' => array(
				'name'    => 'Journey analytics',
				'title'   => __( 'Journey analytics', 'baza-helper' ),
				'text'    => __( 'Collects the pages, clicks and scroll depth of a visit (after analytics consent), attaches them to form entries and draws the charts and funnels.', 'baza-helper' ),
				'icon'    => 'entries',
				'section' => 'entries',
			),
			'critical-css'      => array(
				'name'    => 'Critical CSS generator',
				'title'   => __( 'Critical CSS generator', 'baza-helper' ),
				'text'    => __( 'Makes the critical CSS of a page on the Baza Developers server, so your hosting needs no Node and no browser.', 'baza-helper' ),
				'icon'    => 'optimization',
				'section' => 'optimization',
			),
			'direct-html-delivery' => array(
				'name'    => 'Direct HTML delivery',
				'title'   => __( 'Direct HTML delivery', 'baza-helper' ),
				'text'    => __( 'The web server sends the saved copy of a page without starting WordPress: the page is ready in a few milliseconds.', 'baza-helper' ),
				'icon'    => 'optimization',
				'section' => 'optimization',
			),
			'remove-unused-css' => array(
				'name'    => 'Remove unused CSS',
				'title'   => __( 'Remove unused CSS', 'baza-helper' ),
				'text'    => __( 'Each stylesheet is replaced by a shorter copy made from what your pages really use. Nothing is removed until you press "Scan the site": it opens your pages one by one and asks them which rules they use. Scan again after changing the theme, a plugin or the design.', 'baza-helper' ),
				'icon'    => 'optimization',
				'section' => 'optimization',
			),
		);
		return array_filter(
			$list,
			static function ( array $option ): bool {
				return ! License::can( $option['name'] );
			}
		);
	}

	/** A Pro tool's place in builds and sites that do not have it: its name, the glass Pro badge and the way to the plans, nothing that works. */
	public static function pro_stub( string $label, string $text = '', string $docs = '' ): string {
		return '<div class="baza-helper-pro-stub"><div><div class="baza-helper-pro-stub-head"><strong>' . esc_html( $label ) . '</strong><span class="baza-helper-badge is-pro">' . esc_html__( 'Pro', 'baza-helper' ) . '</span></div>'
			. ( '' !== $text ? '<p class="description">' . esc_html( $text ) . '</p>' : '' )
			. ( '' !== $docs ? '<p class="description"><a href="' . esc_url( $docs ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Documentation', 'baza-helper' ) . '</a></p>' : '' ) . '</div>'
			. '<a class="bbc-button bbc-button-primary" href="' . esc_url( BAZA_HELPER_PRICING_URL ) . '" target="_blank" rel="noopener">' . esc_html__( 'Get Pro', 'baza-helper' ) . '</a></div>';
	}

	public static function enabled( string $key ): bool {
		if ( self::locked( $key ) ) {
			return false; }
		if ( ( in_array( $key, self::TOGGLEABLE, true ) || in_array( $key, self::SWITCHES, true ) ) && self::paused() ) {
			return false; }
		if ( 'cookies' === $key ) {
			return self::cookie_on(); }
		if ( ! in_array( $key, self::TOGGLEABLE, true ) ) {
			return true;
		}
		$saved = get_option( self::OPTION, array() );
		// A tool that was renamed keeps the switch it had under its old name.
		if ( is_array( $saved ) && ! array_key_exists( $key, $saved ) && isset( self::RENAMED[ $key ] ) && array_key_exists( self::RENAMED[ $key ], $saved ) ) {
			$key = self::RENAMED[ $key ];
		}
		return ! is_array( $saved ) || ! array_key_exists( $key, $saved ) || ! empty( $saved[ $key ] );
	}

	/** @param array<string,mixed> $input Posted map key => 0/1. */
	public static function save( string $key, bool $on ): void {
		if ( ! in_array( $key, self::TOGGLEABLE, true ) ) {
			return;
		}
		$saved         = get_option( self::OPTION, array() );
		$saved         = is_array( $saved ) ? $saved : array();
		$saved[ $key ] = $on ? 1 : 0;
		update_option( self::OPTION, $saved, true );
	}

	public static function boot(): void {
		add_action( 'wp_ajax_baza_helper_module_toggle', array( self::class, 'ajax_toggle' ) );
		add_action( 'wp_ajax_baza_helper_pause', array( self::class, 'ajax_pause' ) );
	}

	/** The master switch. */
	public static function ajax_pause(): void {
		if ( ! \BazaHelper\Access::can() ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'baza-helper' ) ), 403 );
		}
		check_ajax_referer( 'baza_helper_settings_save', 'nonce' );
		update_option( self::PAUSE_OPTION, empty( $_POST['on'] ) ? 0 : 1, true );
		wp_send_json_success( array( 'message' => __( 'Saved.', 'baza-helper' ) ) );
	}

	public static function ajax_toggle(): void {
		if ( ! \BazaHelper\Access::can() ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'baza-helper' ) ), 403 );
		}
		check_ajax_referer( 'baza_helper_settings_save', 'nonce' );
		$key = isset( $_POST['module'] ) ? sanitize_key( wp_unslash( $_POST['module'] ) ) : '';
		if ( 'cookies' === $key && function_exists( '\BazaHelper\Landing\settings' ) ) {
			// The cookie banner switch is the banner's own setting; the other cookie and tracking values stay as they are.
			$stored                      = \BazaHelper\Landing\settings();
			$stored['cookie']['enabled'] = ! empty( $_POST['on'] );
			update_option( \BazaHelper\Landing\OPTION, $stored );
			if ( class_exists( '\BazaHelper\ImageFormats\Manager' ) ) {
				\BazaHelper\ImageFormats\Manager::purge_page_caches(); }
			wp_send_json_success( array( 'message' => __( 'Saved.', 'baza-helper' ) ) );
		}
		if ( ! in_array( $key, self::TOGGLEABLE, true ) ) {
			wp_send_json_error( array( 'message' => __( 'Unknown tool.', 'baza-helper' ) ), 400 );
		}
		self::save( $key, ! empty( $_POST['on'] ) );
		wp_send_json_success( array( 'message' => __( 'Saved.', 'baza-helper' ) ) );
	}

	/**
	 * Everything the dashboard shows. Call after init.
	 *
	 * @return array<string,array{title:string,text:string,group:string,toggle:bool,available:bool,status:array<int,string>}>
	 */
	public static function all(): array {
		$on  = __( 'On', 'baza-helper' );
		$off = __( 'Off', 'baza-helper' );
		$yn  = static fn( $v ) => $v ? $on : $off;

		$replace_tool_text = __( 'Swap the file of an image in the media library (same ID, title, alt text and URL, with sizes and WebP made again), or compress one image on purpose: preview the result, keep a copy of the original and restore it in one click.', 'baza-helper' );
		$replace_tool_on = __( 'New WebP copies are made automatically', 'baza-helper' );
		$replace_tool_off = __( 'Turn on WebP to make copies too', 'baza-helper' );
		$list = array(
			'menu'          => array(
				'title'     => __( 'Menu studio', 'baza-helper' ),
				'text'      => __( 'A drag-and-drop menu with mega panels, languages and templates. Works with any theme: print it with [baza_helper_menu] or baza_helper_menu().', 'baza-helper' ),
				'group'     => 'content',
				'available' => true,
				'status'    => static function (): array {
					$items = function_exists( 'baza_helper_menu_get' ) ? baza_helper_menu_get() : array();
					$mega  = count( array_filter( $items, static fn( $i ) => is_array( $i ) && ( $i['type'] ?? '' ) === 'mega' ) );
					/* translators: 1: menu items, 2: mega panels. */
					return array( sprintf( __( '%1$d items, %2$d mega panels', 'baza-helper' ), count( $items ), $mega ) );
				},
			),
			'image-formats' => array(
				'title'  => __( 'Images', 'baza-helper' ),
				'text'   => __( 'Creates lighter copies of your images in the background and serves them to browsers that support them.', 'baza-helper' ),
				'group'  => 'performance',
				'status' => static function () use ( $yn ): array {
					if ( ! class_exists( '\BazaHelper\ImageFormats\Config' ) ) {
						return array();
					}
					$c = \BazaHelper\ImageFormats\Config::get();
					return array( __( 'Delivery', 'baza-helper' ) . ': ' . $yn( ! empty( $c['enabled'] ) ) );
				},
			),
			'optimization'  => array(
				'title'  => __( 'Cache & Optimization', 'baza-helper' ),
				'text'   => __( 'A page cache with warmup, direct HTML delivery and checks of how the server serves your pages.', 'baza-helper' ),
				'group'  => 'performance',
				'status' => static function () use ( $yn ): array {
					if ( ! class_exists( '\BazaHelper\Optimization\Config' ) ) {
						return array();
					}
					$c     = \BazaHelper\Optimization\Config::get();
					$stats = \BazaHelper\Optimization\Storage::stats();
					/* translators: %d: number of cached pages. */
					return array( __( 'Page cache', 'baza-helper' ) . ': ' . $yn( ! empty( $c['enabled'] ) ), sprintf( _n( '%d cached page', '%d cached pages', (int) $stats['entries'], 'baza-helper' ), (int) $stats['entries'] ) );
				},
			),
			'site-identity' => array(
				'title'  => __( 'Site Icon & Manifest', 'baza-helper' ),
				'text'   => __( 'Builds the favicon, home-screen icons (light, dark and adaptive) and the web app manifest from one image.', 'baza-helper' ),
				'group'  => 'seo',
				'status' => static function (): array {
					if ( ! class_exists( '\BazaHelper\SiteIdentity\Manager' ) ) {
						return array();
					}
					$n = count( (array) \BazaHelper\SiteIdentity\Manager::preview_data() );
					/* translators: %d: number of generated icon files. */
					return array( $n ? sprintf( _n( '%d icon file', '%d icon files', $n, 'baza-helper' ), $n ) : __( 'No icon uploaded yet', 'baza-helper' ) );
				},
			),
			'seo-technical' => array(
				'title'  => __( 'Technical SEO', 'baza-helper' ),
				'text'   => __( 'robots.txt, the XML sitemap and the rules for who is in charge of them, without fighting your SEO plugin.', 'baza-helper' ),
				'group'  => 'seo',
				'status' => static function () use ( $yn ): array {
					if ( ! class_exists( '\BazaHelper\Landing\TechnicalSEO' ) ) {
						return array();
					}
					$s = \BazaHelper\Landing\TechnicalSEO::settings();
					return array( 'robots.txt: ' . $yn( ! empty( $s['robots'] ) ), 'sitemap: ' . $yn( ! empty( $s['sitemap'] ) ) );
				},
			),
			'link-checker'  => array(
				'title'  => __( 'Link checker', 'baza-helper' ),
				'text'   => __( 'Finds internal links that point to the wrong language or to pages that moved, and fixes them in one click.', 'baza-helper' ),
				'group'  => 'seo',
				'status' => static fn(): array => array( __( 'Scans on demand', 'baza-helper' ) ),
			),
			'content-review'     => array(
				'title'  => __( 'Content Review', 'baza-helper' ),
				'text'   => __( 'Checks articles, products and pages for missing descriptions, images, translations and broken editor blocks.', 'baza-helper' ),
				'group'  => 'content',
				'ai'     => true,
				'status' => static fn(): array => array( __( 'Scans on demand', 'baza-helper' ) ),
			),
			'external-links' => array(
				'title'  => __( 'External links', 'baza-helper' ),
				'text'   => __( 'Decides what a link that leaves your site gets: a new tab, nofollow, sponsored for paid and affiliate links, with lists of trusted and own domains. Nothing is saved into the posts.', 'baza-helper' ),
				'group'  => 'seo',
				'status' => static function (): array {
					if ( ! class_exists( '\\BazaHelper\\ExternalLinks' ) ) {
						return array();
					}
					$s     = ExternalLinks::settings();
					$lines = array(
						'all' === $s['rel_mode'] ? __( 'Nofollow: every external link', 'baza-helper' ) : ( 'unlisted' === $s['rel_mode'] ? __( 'Nofollow: except trusted sites', 'baza-helper' ) : __( 'Nofollow: off', 'baza-helper' ) ),
					);
					$lines[] = $s['new_tab'] ? __( 'New tab: on', 'baza-helper' ) : __( 'New tab: off', 'baza-helper' );
					return $lines;
				},
			),
			'search-insights'    => array(
				'title'  => __( 'Search Insights', 'baza-helper' ),
				'text'   => __( 'Connects Google Search Console, keeps the data in your own database and answers questions about it: pages that lose clicks, queries that compete, pages close to page one, indexing. Your AI assistant reads the answers with a read-only key or an MCP address. IndexNow included.', 'baza-helper' ),
				'group'  => 'content',
				'status' => static function (): array {
					if ( ! class_exists( '\\BazaHelper\\SearchInsights\\Tools' ) ) {
						return array();
					}
					$s     = \BazaHelper\SearchInsights\Tools::status();
					$lines = array( $s['connected'] ? __( 'Connected to Google', 'baza-helper' ) : __( 'Not connected yet', 'baza-helper' ) );
					if ( $s['data']['days'] ) {
						/* translators: %d: number of days of data. */
						$lines[] = sprintf( _n( '%d day of data', '%d days of data', $s['data']['days'], 'baza-helper' ), $s['data']['days'] );
					}
					return $lines;
				},
			),
			'internal-links'     => array(
				'title'  => __( 'Internal links', 'baza-helper' ),
				'text'   => __( 'Finds phrases in your articles that match other articles, in every language, and links them while the page is built. You approve each link; the articles are never rewritten.', 'baza-helper' ),
				'group'  => 'content',
				'status' => static function (): array {
					if ( ! class_exists( '\BazaHelper\InternalLinks\Screen' ) ) {
						return array();
					}
					$c = \BazaHelper\InternalLinks\Screen::counts();
					/* translators: %d: number of links. */
					return array( sprintf( _n( '%d link on the pages', '%d links on the pages', $c['active'], 'baza-helper' ), $c['active'] ), sprintf( /* translators: %d: number of suggestions. */ _n( '%d suggestion waiting', '%d suggestions waiting', $c['waiting'], 'baza-helper' ), $c['waiting'] ) );
				},
			),
			'analytics'     => array(
				'title'  => __( 'Analytics & Verification', 'baza-helper' ),
				'text'   => __( 'GA4, Tag Manager and verification tags, loaded only after the visitor agrees.', 'baza-helper' ),
				'group'  => 'seo',
				'status' => static function () use ( $yn ): array {
					if ( ! function_exists( '\BazaHelper\Landing\settings' ) ) {
						return array();
					}
					$a = \BazaHelper\Landing\settings()['analytics'] ?? array();
					return array( 'GA4: ' . $yn( ! empty( $a['ga4_enabled'] ) ), 'GTM: ' . $yn( ! empty( $a['gtm_enabled'] ) ) );
				},
			),
			'cookies'       => array(
				'title'  => __( 'Cookie banner', 'baza-helper' ),
				'text'   => __( 'The window where visitors accept or refuse analytics and marketing cookies. Switch it off to stop showing it.', 'baza-helper' ),
				'group'  => 'seo',
				'status' => static function () use ( $yn ): array {
					if ( ! function_exists( '\BazaHelper\Landing\settings' ) ) {
						return array();
					}
					$a = \BazaHelper\Landing\settings()['analytics'] ?? array();
					return array( __( 'Banner', 'baza-helper' ) . ': ' . $yn( true ), ! empty( $a['ga4_enabled'] ) || ! empty( $a['gtm_enabled'] ) ? __( 'Consent is asked before tracking', 'baza-helper' ) : __( 'No tracking is on', 'baza-helper' ) );
				},
			),
			'custom-code'   => array(
				'title'  => __( 'Custom CSS & JavaScript', 'baza-helper' ),
				'text'   => __( 'Your own snippets with a code editor, placed in the head or footer, for chosen pages and audiences.', 'baza-helper' ),
				'group'  => 'developer',
				'status' => static function (): array {
					if ( ! class_exists( '\BazaHelper\CodeSnippets' ) ) {
						return array();
					}
					$rows   = \BazaHelper\CodeSnippets::data();
					$active = count( array_filter( $rows, static fn( $r ) => ! empty( $r['enabled'] ) ) );
					/* translators: 1: enabled snippets, 2: all snippets. */
					return array( sprintf( __( '%1$d of %2$d snippets enabled', 'baza-helper' ), $active, count( $rows ) ) );
				},
			),
			'diagnostics'   => array(
				'title'  => __( 'Diagnostics', 'baza-helper' ),
				'text'   => __( 'A read-only look at scheduled tasks, autoloaded options, the PHP log and the server.', 'baza-helper' ),
				'group'  => 'developer',
				'status' => static function (): array {
					$cron = SiteDiagnostics::cron();
					/* translators: %d: number of overdue cron events. */
					return array( sprintf( _n( '%d overdue task', '%d overdue tasks', $cron['overdue'], 'baza-helper' ), $cron['overdue'] ) );
				},
			),
			'db-cleanup'    => array(
				'title'  => __( 'Database cleanup', 'baza-helper' ),
				'text'   => __( 'Counts old revisions, abandoned drafts, spam comments, expired transients and orphaned meta, then removes them safely in batches.', 'baza-helper' ),
				'group'  => 'developer',
				'status' => static function (): array {
					return array();
				},
			),
			'antivirus'     => array(
				'title'  => __( 'Antivirus', 'baza-helper' ),
				'text'   => __( 'Scans the files and the database for malware, checks WordPress and plugins against the official files, keeps its rules up to date from the Baza Developers server and watches the site between scans.', 'baza-helper' ),
				'group'  => 'developer',
				'status' => static function (): array {
					return array();
				},
			),
			'unused-images' => array(
				'title'     => __( 'Unused images', 'baza-helper' ),
				'text'      => __( 'Finds pictures of the media library that no page, field, widget or setting uses, and deletes the ones you choose.', 'baza-helper' ),
				'group'     => 'content',
				'available' => class_exists( '\\BazaHelper\\UnusedImages' ),
				'status'    => static function (): array {
					return array();
				},
			),
			'media-replace' => array(
				'title'     => __( 'Replace image', 'baza-helper' ),
				'text'      => $replace_tool_text,
				'group'     => 'content',
				'available' => class_exists( '\\BazaHelper\\MediaReplace' ),
				'status'    => static function () use ( $replace_tool_on, $replace_tool_off ): array {
					return array( class_exists( '\\BazaHelper\\ImageFormats\\Config' ) && \BazaHelper\ImageFormats\Config::get()['enabled'] ? $replace_tool_on : $replace_tool_off );
				},
			),
			'redirects'     => array(
				'title'     => __( 'Redirects and 404', 'baza-helper' ),
				'text'      => __( 'Manage 301 redirects, create one automatically when an address changes, and see which missing pages people ask for.', 'baza-helper' ),
				'group'     => 'seo',
				'available' => class_exists( '\\BazaHelper\\Redirects' ),
				'status'    => static function (): array {
					if ( ! class_exists( '\\BazaHelper\\Redirects' ) ) {
						return array();
					}
					$c = Redirects::counts();
					/* translators: %d: number of redirects. */
					$lines = array( sprintf( _n( '%d redirect', '%d redirects', $c['rules'], 'baza-helper' ), $c['rules'] ) );
					if ( $c['missing'] ) {
						/* translators: %d: number of missing addresses seen. */
						$lines[] = sprintf( _n( '%d missing address seen', '%d missing addresses seen', $c['missing'], 'baza-helper' ), $c['missing'] );
					}
					return $lines;
				},
			),
			'translate'     => array(
				'title'     => __( 'Translation', 'baza-helper' ),
				'text'      => __( 'Translate pages, posts and categories with the AI models and translation services you connect, from the editor or through a queue.', 'baza-helper' ),
				'group'     => 'content',
				'ai'        => true,
				'available' => class_exists( '\\BazaHelper\\Translate\\Settings' ),
				'status'    => static function (): array {
					if ( ! class_exists( '\\BazaHelper\\Translate\\Settings' ) ) {
						return array();
					}
					$ids = \BazaHelper\Translate\Engine::ready_ids();
					if ( ! $ids ) {
						return array( __( 'No service connected yet', 'baza-helper' ) );
					}
					$names = array_map( static fn( $id ) => \BazaHelper\Translate\Providers::all()[ $id ]['name'], array_slice( $ids, 0, 3 ) );
					$lines = array( implode( ', ', $names ) );
					$wait  = \BazaHelper\Translate\Queue::waiting();
					if ( $wait ) {
						/* translators: %d: number of translations waiting. */
						$lines[] = sprintf( _n( '%d translation waiting', '%d translations waiting', $wait, 'baza-helper' ), $wait );
					}
					return $lines;
				},
			),
			'git-update'    => array(
				'title'     => __( 'Git updates', 'baza-helper' ),
				'text'      => __( 'Keep the theme in step with its Git repository: WP-Cron looks for a new commit and installs it, with a copy saved for a roll back.', 'baza-helper' ),
				'group'     => 'developer',
				'available' => class_exists( '\\BazaHelper\\GitUpdate' ),
				'status'    => static function (): array {
					return array();
				},
			),
			'fonts'         => array(
				'title'     => __( 'Google Fonts', 'baza-helper' ),
				'text'      => __( 'Hosts the fonts a page uses on your own server, or leaves out the ones it does not use, so visitors do not call Google.', 'baza-helper' ),
				'group'     => 'performance',
				'available' => class_exists( '\\BazaHelper\\GoogleFonts\\Fonts' ),
				'status'    => static fn(): array => array(),
			),
			'unload'        => array(
				'title'  => __( 'Scripts and styles', 'baza-helper' ),
				'text'   => __( 'Leaves out the CSS and JavaScript files a page does not need, on the home page, one section or the whole site.', 'baza-helper' ),
				'group'  => 'performance',
				'status' => static function (): array {
					if ( ! class_exists( '\\BazaHelper\\ElementorKit\\Unloader' ) ) {
						return array();
					}
					$n = count( \BazaHelper\ElementorKit\Unloader::rules() );
					/* translators: %d: number of files left out. */
					return array( $n ? sprintf( _n( '%d file left out', '%d files left out', $n, 'baza-helper' ), $n ) : __( 'Nothing left out yet', 'baza-helper' ) );
				},
			),
			'elementor'     => array(
				'title'  => __( 'Elementor tools', 'baza-helper' ),
				'text'   => __( 'Speed and fix settings for Elementor sites: slider preload, feature list alt texts and a check of the builder\'s own options.', 'baza-helper' ),
				'group'  => 'performance',
				'status' => static fn(): array => array(),
			),
			'svg-media'     => array(
				'title'  => __( 'SVG uploads', 'baza-helper' ),
				'text'   => __( 'Lets the media library accept SVG images, cleaned of scripts first.', 'baza-helper' ),
				'group'  => 'content',
				'status' => static fn(): array => array(),
			),
			'admin-bar'     => array(
				'title'  => __( 'Admin bar menu', 'baza-helper' ),
				'text'   => __( 'The Baza Helper entry in the toolbar: clear all caches, delete expired transients and refresh permalinks from any page.', 'baza-helper' ),
				'group'  => 'developer',
				'status' => static fn(): array => array(),
			),
			'review'        => array(
				'title'  => __( 'Review request', 'baza-helper' ),
				'text'   => __( 'A notice a week after first use asking for a review. Turn it off if you do not want to see it.', 'baza-helper' ),
				'group'  => 'developer',
				'status' => static fn(): array => array(),
			),
			'settings-porter' => array(
				'title'  => __( 'Export & import settings', 'baza-helper' ),
				'text'   => __( 'Every Baza Helper setting in one file, with a preview of what an import would change. Passwords and tokens are never exported.', 'baza-helper' ),
				'group'  => 'developer',
				'status' => static fn(): array => class_exists( '\\BazaHelper\\SettingsPorter' ) ? array( sprintf( /* translators: %d: number of setting groups. */ _n( '%d group of settings', '%d groups of settings', count( SettingsPorter::names() ), 'baza-helper' ), count( SettingsPorter::names() ) ) ) : array(),
			),
			'messengers'    => array(
				'title'  => __( 'Messenger alerts', 'baza-helper' ),
				'text'   => __( 'Messages to Telegram, WhatsApp or Viber when a form is sent, a user registers, a comment or a WooCommerce order comes in, or someone is locked out of the login. Each messenger has its own switch.', 'baza-helper' ),
				'group'  => 'developer',
				'status' => static function (): array {
					if ( ! class_exists( '\\BazaHelper\\Messengers' ) ) {
						return array();
					}
					$active = Messengers::active();
					return array( $active ? implode( ', ', $active ) : __( 'Not set up', 'baza-helper' ) );
				},
			),
			'seo-import'    => array(
				'title'  => __( 'Import from Yoast, Rank Math, SEOPress', 'baza-helper' ),
				'text'   => __( 'Copies the SEO titles, descriptions, keywords, canonical addresses, robots flags and social texts of other SEO plugins into Baza Helper, so they can be switched off.', 'baza-helper' ),
				'group'  => 'seo',
				'status' => static function (): array {
					if ( ! class_exists( '\\BazaHelper\\SeoImport' ) ) {
						return array();
					}
					$n = 0;
					foreach ( array_keys( SeoImport::sources() ) as $source ) {
						$n += SeoImport::count( $source );
					}
					/* translators: %d: number of posts. */
					return array( $n ? sprintf( _n( '%d post to import', '%d posts to import', $n, 'baza-helper' ), $n ) : __( 'Nothing to import', 'baza-helper' ) );
				},
			),
			'breadcrumbs'   => array(
				'title'  => __( 'Breadcrumbs', 'baza-helper' ),
				'text'   => __( 'The way from the home page to the current page, for every kind of page, with the markup search engines read. Put it into a layout with a shortcode, a template function or a block.', 'baza-helper' ),
				'group'  => 'seo',
				'status' => static fn(): array => array(),
			),
			'llms'          => array(
				'title'  => __( 'llms.txt and llms-full.txt', 'baza-helper' ),
				'text'   => __( 'A short map of the site and the full text of its key pages for AI assistants, made from the site\'s own content and kept in line with it: edit the entries, and see a warning when a listed page is removed or gets another address.', 'baza-helper' ),
				'group'  => 'seo',
				'status' => static fn(): array => array(),
			),
			'html-sitemap'  => array(
				'title'  => __( 'HTML sitemap', 'baza-helper' ),
				'text'   => __( 'One page for visitors that lists the pages, posts, products and categories of the site, grouped by type, with the page tree kept. Put it into a page with a shortcode.', 'baza-helper' ),
				'group'  => 'seo',
				'status' => static fn(): array => array(),
			),
			'media-sync'    => array(
				'title'  => __( 'Image sync for translations', 'baza-helper' ),
				'text'   => __( 'Finds the pictures of a page that its translations do not have and proposes where to put them, in blocks, classic text and Elementor. Nothing is written until you tick it and confirm, and every run can be undone.', 'baza-helper' ),
				'group'  => 'content',
				'status' => static function (): array {
					if ( ! class_exists( '\\BazaHelper\\MediaSync' ) ) {
						return array();
					}
					return MediaSync::available() ? array() : array( __( 'Needs Polylang', 'baza-helper' ) );
				},
			),
			'order'         => array(
				'title'  => __( 'Content order', 'baza-helper' ),
				'text'   => __( 'Drag posts, pages, products, categories, tags and other terms into your own order, right in their lists in the admin. The site follows it wherever a list does not ask for another order.', 'baza-helper' ),
				'group'  => 'content',
				'status' => static function (): array {
					if ( ! class_exists( '\\BazaHelper\\Order' ) ) {
						return array();
					}
					$s = Order::settings();
					$n = count( $s['post_types'] ) + count( $s['taxonomies'] );
					/* translators: %d: number of post types and taxonomies. */
					return array( $n ? sprintf( _n( '%d list can be dragged', '%d lists can be dragged', $n, 'baza-helper' ), $n ) : __( 'Nothing chosen yet', 'baza-helper' ) );
				},
			),
			'translation-links' => array(
				'title'  => __( 'Translation links', 'baza-helper' ),
				'text'   => __( 'See which posts are translations of each other in the list, in the editor sidebar and in one overview, and unlink, link or create a translation in a click. For Polylang, WPML and other multilingual plugins.', 'baza-helper' ),
				'group'  => 'content',
				'status' => static function (): array {
					if ( ! class_exists( '\\BazaHelper\\TranslationLinks' ) ) {
						return array();
					}
					return array( TranslationLinks::active() ? TranslationLinks::linker_name() : __( 'Needs a multilingual plugin with a post per language', 'baza-helper' ) );
				},
			),
			'cf7'           => array(
				'title'  => __( 'Contact Form 7', 'baza-helper' ),
				'text'   => __( 'Forms translated by themselves, no extra plugin and no braces. Scripts only on pages with a form, spam protection without a service, a list of mails that could not be sent and a check of every form.', 'baza-helper' ),
				'group'  => 'content',
				'status' => static function (): array {
					if ( ! class_exists( '\\BazaHelper\\Cf7' ) ) {
						return array();
					}
					if ( ! Cf7::available() ) {
						return array( __( 'Contact Form 7 is not active', 'baza-helper' ) );
					}
					$lines = array( count( Cf7::forms() ) ? sprintf( /* translators: %d: number of forms. */ _n( '%d form', '%d forms', count( Cf7::forms() ), 'baza-helper' ), count( Cf7::forms() ) ) : __( 'No forms yet', 'baza-helper' ) );
					$bad   = count( Cf7::failures() );
					if ( $bad ) {
						/* translators: %d: number of failed mails. */
						$lines[] = sprintf( _n( '%d mail could not be sent', '%d mails could not be sent', $bad, 'baza-helper' ), $bad );
					}
					return $lines;
				},
			),
			'duplicate'     => array(
				'title'  => __( 'Duplicate', 'baza-helper' ),
				'text'   => __( 'Copy a post, page, product, template or term in one click, from its list, the editor or the admin bar, or many at once. The copy keeps the content, terms, picture and custom fields (Elementor, ACF, WooCommerce).', 'baza-helper' ),
				'group'  => 'content',
				'status' => static function (): array {
					if ( ! class_exists( '\\BazaHelper\\Duplicate' ) ) {
						return array();
					}
					$n = count( Duplicate::enabled_post_types() ) + count( Duplicate::enabled_taxonomies() );
					/* translators: %d: number of post types and taxonomies. */
					return array( $n ? sprintf( _n( 'On %d list', 'On %d lists', $n, 'baza-helper' ), $n ) : __( 'Nothing chosen yet', 'baza-helper' ) );
				},
			),
			'list-columns'  => array(
				'title'  => __( 'List columns', 'baza-helper' ),
				'text'   => __( 'Add columns to the lists of posts, pages, products, terms or users: a custom field, a picture, a gallery, the featured image, terms, status and more, and change the values right in the table.', 'baza-helper' ),
				'group'  => 'content',
				'status' => static function (): array {
					return array();
				},
			),
			'helpers'       => array(
				'title'     => __( 'Helpers', 'baza-helper' ),
				'text'      => __( 'Small tools for daily work: a pencil on a picture that replaces its file at once, filters by taxonomy above the post lists, a tidy admin bar. Each one has its own checkbox.', 'baza-helper' ),
				'group'     => 'content',
				'available' => class_exists( '\\BazaHelper\\Helpers' ),
				'status'    => static function (): array {
					if ( ! class_exists( '\\BazaHelper\\Helpers' ) ) {
						return array();
					}
					$on = count( array_filter( \BazaHelper\Helpers::settings() ) );
					/* translators: %d: number of helpers that are on. */
					return array( sprintf( _n( '%d helper on', '%d helpers on', $on, 'baza-helper' ), $on ) );
				},
			),
			'cyr-to-lat'    => array(
				'title'  => __( 'Cyrillic to Latin', 'baza-helper' ),
				'text'   => __( 'Turns Cyrillic addresses and file names into Latin ones when they are saved ("Про нас" becomes "pro-nas"). On by default; existing addresses are never changed.', 'baza-helper' ),
				'group'  => 'content',
				'status' => static function (): array {
					if ( ! class_exists( '\\BazaHelper\\CyrToLat' ) ) {
						return array();
					}
					$s = CyrToLat::settings();
					return array( $s['slugs'] || $s['files'] ? __( 'Converting', 'baza-helper' ) : __( 'Both parts off', 'baza-helper' ) );
				},
			),
			'search-replace' => array(
				'title'  => __( 'Find and replace', 'baza-helper' ),
				'text'   => __( 'Looks for an exact text in posts, custom fields and options, shows every place with the words around it, lets you leave places out, and can undo the last replacement.', 'baza-helper' ),
				'group'  => 'content',
				'status' => static fn(): array => array(),
			),
			'entries'       => array(
				'title'  => __( 'Form entries', 'baza-helper' ),
				'text'   => __( 'Keeps what visitors send through your forms (Contact Form 7, Elementor, WPForms, Gravity Forms, Fluent Forms) on a page of its own: read, filter, export to CSV.', 'baza-helper' ),
				'group'  => 'content',
				'status' => static function (): array {
					if ( ! class_exists( '\\BazaHelper\\Entries' ) ) {
						return array();
					}
					$n = Entries::unread();
					/* translators: %d: number of unread form entries. */
					return array( $n ? sprintf( _n( '%d new entry', '%d new entries', $n, 'baza-helper' ), $n ) : __( 'No new entries', 'baza-helper' ) );
				},
			),
			'cta'           => array(
				'title'  => __( 'Call to action', 'baza-helper' ),
				'text'   => __( 'A floating contact button: a phone that opens a call, messengers and social networks, with colours, place and animations you choose.', 'baza-helper' ),
				'group'  => 'content',
				'status' => static function (): array {
					if ( ! class_exists( '\\BazaHelper\\Cta' ) ) {
						return array();
					}
					$s = Cta::settings();
					$n = count( (array) $s['channels'] ) + ( '' !== trim( (string) $s['phone'] ) ? 1 : 0 );
					/* translators: %d: number of contact channels. */
					return array( $n ? sprintf( _n( '%d channel', '%d channels', $n, 'baza-helper' ), $n ) : __( 'Nothing set yet', 'baza-helper' ) );
				},
			),
			'shortcodes'    => array(
				'title'  => __( 'Shortcode blocker', 'baza-helper' ),
				'text'   => __( 'Stops chosen shortcodes, or all of them, from running in chosen posts, post types or everywhere, before their code is loaded.', 'baza-helper' ),
				'group'  => 'content',
				'status' => static function (): array {
					if ( ! class_exists( '\\BazaHelper\\ShortcodeGuard' ) ) {
						return array();
					}
					$n = count( (array) ShortcodeGuard::settings()['rules'] );
					/* translators: %d: number of rules. */
					return array( $n ? sprintf( _n( '%d rule', '%d rules', $n, 'baza-helper' ), $n ) : __( 'No rules yet', 'baza-helper' ) );
				},
			),
			'smtp'          => array(
				'title'     => __( 'Email (SMTP)', 'baza-helper' ),
				'text'      => __( 'Sends the site\'s email (orders, bookings, password resets, forms) through your own mail server, so it reaches the inbox.', 'baza-helper' ),
				'group'     => 'developer',
				'available' => class_exists( '\\BazaHelper\\Smtp' ),
				'status'    => static function (): array {
					return array();
				},
			),
			'security'      => array(
				'title'     => __( 'Security', 'baza-helper' ),
				'text'      => __( 'Login protection, hardening switches and security headers, like the well-known host security plugins.', 'baza-helper' ),
				'group'     => 'developer',
				'available' => class_exists( '\\BazaHelper\\Security' ),
				'status'    => static function (): array {
					if ( ! class_exists( '\\BazaHelper\\Security' ) ) {
						return array();
					}
					$s     = Security::settings();
					$on    = count( array_filter( array_intersect_key( $s, array_flip( array( 'login_limit', 'login_generic', 'hide_version', 'disable_xmlrpc', 'disable_editor', 'block_enum', 'hide_readme', 'twofa', 'disable_feeds', 'uploads_harden', 'head_nosniff', 'head_referrer', 'head_frame', 'head_permissions', 'head_hsts', 'head_coop', 'head_csp' ) ) ) ) );
					$locks = count( Security::locks() );
					/* translators: %d: number of protections that are on. */
					$lines = array( sprintf( _n( '%d protection on', '%d protections on', $on, 'baza-helper' ), $on ) );
					if ( $locks ) {
						/* translators: %d: number of locked addresses. */
						$lines[] = sprintf( _n( '%d address locked', '%d addresses locked', $locks, 'baza-helper' ), $locks );
					}
					return $lines;
				},
			),
			'backup'        => array(
				'title'     => __( 'Backup & migration', 'baza-helper' ),
				'text'      => __( 'Export the whole site to one archive and import it on another address: files, database and a safe change of URL.', 'baza-helper' ),
				'group'     => 'developer',
				'available' => class_exists( '\\BazaHelper\\Backup\\Store' ),
				'status'    => static function (): array {
					if ( ! class_exists( '\\BazaHelper\\Backup\\Store' ) ) {
						return array();
					}
					$list = \BazaHelper\Backup\Store::archives();
					if ( ! $list ) {
						return array( __( 'No backups yet', 'baza-helper' ) );
					}
					/* translators: 1: number of backups, 2: how long ago the newest was made. */
					return array( sprintf( _n( '%1$d backup, last %2$s ago', '%1$d backups, last %2$s ago', count( $list ), 'baza-helper' ), count( $list ), human_time_diff( $list[0]['time'] ) ) );
				},
			),
			'environment'   => array(
				'title'  => __( 'Dev / staging', 'baza-helper' ),
				'text'   => __( 'Makes a test copy of the site safe: a visible badge, no indexing, no outgoing email or payments.', 'baza-helper' ),
				'group'  => 'developer',
				'status' => static function (): array {
					if ( ! class_exists( '\BazaHelper\Environment' ) ) {
						return array();
					}
					$s = Environment::status();
					return array( $s['active'] ? __( 'Active on this site', 'baza-helper' ) : __( 'Inactive: looks like the live site', 'baza-helper' ) );
				},
			),
		);

		// A tool for another plugin is not offered on a site that does not have it.
		if ( ! ( defined( 'ELEMENTOR_VERSION' ) || class_exists( '\Elementor\Plugin', false ) ) ) {
			unset( $list['elementor'] );
		}
		if ( ! ( defined( 'WPCF7_VERSION' ) || class_exists( 'WPCF7_ContactForm', false ) ) ) {
			unset( $list['cf7'] );
		}

		foreach ( $list as $key => &$tool ) {
			$tool['toggle']    = in_array( $key, self::TOGGLEABLE, true ) || in_array( $key, self::SWITCHES, true );
			$tool['pro']       = self::locked( $key );
			$tool['enabled']   = self::enabled( $key );
			// A tool that is off is not loaded, so its code is missing by design: only a tool that is on can be "unavailable" (and a card that
			// called its own tool unavailable could never be switched on again).
			$tool['available'] = $tool['enabled'] ? ( $tool['available'] ?? true ) : true;
			$status            = $tool['status'] ?? static function (): array {
				return array();
			};
			try {
				$tool['status'] = ( $tool['enabled'] && $tool['available'] ) ? (array) $status() : array();
			} catch ( \Throwable $e ) {
				// A tool switched on a moment ago may not be loaded yet in this request: its card shows no status until the next page.
				$tool['status'] = array();
			}
		}
		unset( $tool );

		return $list;
	}
}

Modules::boot();
