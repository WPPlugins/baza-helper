<?php
/**
 * Baza Helper in the admin bar: the few actions that are needed all the time, one click from any page.
 *
 *  - Clear all caches (Baza page cache, the common cache plugins, the object cache)
 *  - Delete expired transients
 *  - Refresh permalinks
 *  - Quick links to the settings, the cache tab and, on the site, a PageSpeed check of the page being viewed
 *
 * While WP_DEBUG is on, a red "WP_DEBUG is on" item sits beside it (a live site must not run with it), linking to the Diagnostics tab.
 *
 * Every action is a link with a nonce and is checked again for the capability and for Baza Helper access. Items can be
 * changed with the `baza_helper_admin_bar_items` filter, the whole menu turned off with `baza_helper_admin_bar`.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class AdminBar {

	private const ACTION = 'baza_helper_quick';

	public static function boot(): void {
		add_action( 'admin_bar_menu', array( self::class, 'menu' ), 80 );
		add_action( 'admin_bar_menu', array( self::class, 'debug_notice' ), 81 );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'run' ) );
		add_action( 'wp_enqueue_scripts', array( self::class, 'icon_css' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'icon_css' ) );
		add_action( 'wp_enqueue_scripts', array( self::class, 'flash_done' ), 20 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'flash_done' ), 20 );
	}


	public static function icon_css(): void {
		if ( ! is_admin_bar_showing() || ! self::allowed() ) {
			return;
		}
		$logo = esc_url( BAZA_HELPER_URL . 'assets/images/logo-glyph.svg' );
		wp_add_inline_style(
			'admin-bar',
			'#wpadminbar #wp-admin-bar-baza-helper>.ab-item{display:flex!important;align-items:center;gap:6px}#wpadminbar #wp-admin-bar-baza-helper>.ab-item .ab-icon{float:none!important;display:block!important;width:20px!important;height:20px!important;min-height:0!important;margin:0!important;padding:0!important}#wpadminbar #wp-admin-bar-baza-helper>.ab-item .ab-icon:before{content:""!important;display:block!important;position:relative!important;top:0!important;width:20px!important;height:20px!important;margin:0!important;padding:0!important;background:url("' . $logo . '") center/contain no-repeat!important}#wpadminbar #wp-admin-bar-baza-helper:hover>.ab-item,#wpadminbar #wp-admin-bar-baza-helper.hover>.ab-item,#wpadminbar #wp-admin-bar-baza-helper>.ab-item:focus{color:#ffe050}#wpadminbar #wp-admin-bar-baza-helper:hover>.ab-item .ab-label,#wpadminbar #wp-admin-bar-baza-helper.hover>.ab-item .ab-label,#wpadminbar #wp-admin-bar-baza-helper>.ab-item:focus .ab-label{color:#ffe050!important}#wpadminbar #wp-admin-bar-baza-helper-debug>.ab-item{background:#d63638;color:#fff;font-weight:600}#wpadminbar #wp-admin-bar-baza-helper-debug:hover>.ab-item,#wpadminbar #wp-admin-bar-baza-helper-debug>.ab-item:focus{background:#b32d2e;color:#fff}#wpadminbar .baza-helper-bar-state>.ab-item::after{content:"";display:inline-block;inline-size:8px;block-size:8px;margin-inline-start:8px;border-radius:50%;background:#8c8f94;vertical-align:middle}#wpadminbar .baza-helper-bar-state.is-on>.ab-item::after{background:#46b450}#wpadminbar .baza-helper-ab-badge *{font:inherit!important;line-height:inherit!important;vertical-align:baseline!important;color:inherit!important;background:none!important}#wpadminbar .baza-helper-ab-badge{display:inline-block;min-width:18px;padding:0 6px;margin-inline-start:4px;border-radius:9px;background:#ffe050;color:#1d1d1b;font-size:11px;font-weight:600;line-height:18px;text-align:center}#wpadminbar #wp-admin-bar-baza-helper .ab-submenu .ab-item{color:#fff}#wpadminbar #wp-admin-bar-baza-helper .ab-submenu .ab-item:hover,#wpadminbar #wp-admin-bar-baza-helper .ab-submenu .ab-item:focus{color:#ffe050}'
		);

		// The warnings by weight: the bar item is red when something is serious, yellow when it is middling, a quiet grey when it is minor; each line of the list ends
		// with a dot of its own colour (and has a faint tint when minor).
		wp_add_inline_style(
			'admin-bar',
			'#wpadminbar #wp-admin-bar-baza-helper-debug.is-medium>.ab-item{background:#f5c542;color:#1d2327}'
			. '#wpadminbar #wp-admin-bar-baza-helper-debug.is-medium:hover>.ab-item,#wpadminbar #wp-admin-bar-baza-helper-debug.is-medium>.ab-item:focus{background:#ffd75e;color:#1d2327}'
			. '#wpadminbar #wp-admin-bar-baza-helper-debug.is-low>.ab-item{background:#3c434a;color:#dcdcde;font-weight:500}'
			. '#wpadminbar #wp-admin-bar-baza-helper-debug.is-low:hover>.ab-item,#wpadminbar #wp-admin-bar-baza-helper-debug.is-low>.ab-item:focus{background:#4f565d;color:#fff}'
			// Each warning ends with a dot, as the states in the Baza Helper menu do (the tracking debugger, the sound), in the colour of its weight.
			. '#wpadminbar .baza-helper-warn>.ab-item::after{content:"";display:inline-block;inline-size:8px;block-size:8px;margin-inline-start:8px;border-radius:50%;background:#8c8f94;vertical-align:middle}'
			. '#wpadminbar .baza-helper-warn.is-high>.ab-item::after{background:#d63638}'
			. '#wpadminbar .baza-helper-warn.is-medium>.ab-item::after{background:#f5c542}'
			. '#wpadminbar .baza-helper-warn.is-low>.ab-item{background:rgba(255,255,255,.04)}'
			// The Get Pro button at the foot of the menu: the same small yellow button as in the WordPress menu, under a thin line.
			. '#wpadminbar #wp-admin-bar-baza-helper-getpro{margin-top:4px!important;padding-top:6px!important;border-top:1px solid rgba(255,255,255,.14)}'
			. '#wpadminbar #wp-admin-bar-baza-helper-getpro>.ab-item{height:auto!important;line-height:1!important;padding:0 12px 6px!important;background:transparent!important}'
			. '#wpadminbar .baza-helper-ab-getpro{display:flex;align-items:center;justify-content:center;gap:6px;padding:6px 12px;border-radius:6px;background:linear-gradient(180deg,#ffe97a,#ffe050);color:#1d2327;font-weight:700;font-size:13px;line-height:1.3;box-shadow:inset 0 1px 0 rgba(255,255,255,.6)}'
			. '#wpadminbar #wp-admin-bar-baza-helper-getpro:hover .baza-helper-ab-getpro{background:linear-gradient(180deg,#ffe050,#ffd11f)}'
		);
	}

	/**
	 * What needs fixing at once: each warning is [id, title, text, url, level] (level: high, medium or low; the URL goes straight to the section, with an anchor). Search engines blocked (the site setting, or noindex on the page being
	 * viewed), WP_DEBUG on, another cache that makes the Baza page cache step aside.
	 *
	 * @return array<int,array<string,string>>
	 */
	public static function warnings(): array {
		$out  = array();
		$tool = static fn( string $section ): string => admin_url( 'admin.php?page=baza-helper&section=' . $section );
		if ( '0' === (string) get_option( 'blog_public' ) && ! ( class_exists( '\BazaHelper\Environment' ) && Environment::active() ) ) {
			$out[] = array( 'id' => 'noindex', 'title' => __( 'Google is told not to index the site', 'baza-helper' ), 'text' => __( '"Discourage search engines" is ticked: every page is sent with noindex. Untick it in Settings > Reading.', 'baza-helper' ), 'url' => admin_url( 'options-reading.php#blog_public' ), 'level' => 'high' );
		} elseif ( ! is_admin() ) {
			$robots = (array) apply_filters( 'wp_robots', array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter.
			if ( ! empty( $robots['noindex'] ) ) {
				// The page's own SEO box (where its noindex is set) when the person can edit it, else the reading settings.
				$viewed    = (int) get_queried_object_id();
				$page_edit = $viewed && current_user_can( 'edit_post', $viewed ) ? get_edit_post_link( $viewed, 'raw' ) . '#baza-helper-page-seo' : admin_url( 'options-reading.php#blog_public' );
				$out[] = array( 'id' => 'noindex-page', 'title' => __( 'This page is set to noindex', 'baza-helper' ), 'text' => __( 'Search engines are asked to leave this page out. Check the page\'s SEO settings.', 'baza-helper' ), 'url' => $page_edit, 'level' => 'medium' );
			}
		}
		if ( class_exists( '\\BazaHelper\\ComingSoon' ) && ComingSoon::active() ) {
			$out[] = array( 'id' => 'coming-soon', 'title' => __( 'Coming soon page is on', 'baza-helper' ), 'text' => __( 'Visitors see the coming soon page, not the site. Turn it off when the site is ready.', 'baza-helper' ), 'url' => $tool( 'coming-soon' ), 'level' => 'high' );
		}
		// Google's ad bot or Googlebot asked for an address that does not exist (the 404 list of Redirects, when it keeps who asks).
		if ( class_exists( '\\BazaHelper\\Redirects' ) && ! empty( Redirects::settings()['alert_bots'] ) ) {
			$alerts = Redirects::bot_alerts();
			if ( $alerts ) {
				$ads    = count( array_filter( $alerts, static fn( $a ) => 'adsbot' === $a['agent'] ) );
				$out[]  = array(
					'id'    => 'bot-404',
					'title' => $ads
						/* translators: %d: number of addresses. */
						? sprintf( _n( 'Google\'s ad bot found %d missing page', 'Google\'s ad bot found %d missing pages', $ads, 'baza-helper' ), $ads )
						/* translators: %d: number of addresses. */
						: sprintf( _n( 'Googlebot found %d missing page', 'Googlebot found %d missing pages', count( $alerts ), 'baza-helper' ), count( $alerts ) ),
					'text'  => __( 'An ad or a search result that points to an address that does not exist is disapproved or dropped. Open the list, restore the page or add a redirect.', 'baza-helper' ),
					'url'   => $tool( 'redirects' ) . '#baza-helper-rd-404',
					'level' => $ads ? 'high' : 'medium',
				);
			}
		}
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			$out[] = array( 'id' => 'debug', 'title' => __( 'WP_DEBUG is on', 'baza-helper' ), 'text' => __( 'PHP errors may be shown on the site and written to the log. Turn it off in wp-config.php on a live site.', 'baza-helper' ), 'url' => $tool( 'diagnostics' ) . '#baza-helper-diag-install', 'level' => 'medium' );
		}
		if ( class_exists( '\\BazaHelper\\Optimization\\Config' ) && ! empty( Optimization\Config::get()['enabled'] ) && Optimization\Config::conflicts() ) {
			$out[] = array( 'id' => 'cache', 'title' => __( 'Another cache owns page caching', 'baza-helper' ), 'text' => /* translators: %s: names. */ sprintf( __( 'The Baza page cache steps aside for: %s.', 'baza-helper' ), implode( ', ', Optimization\Config::conflicts() ) ), 'url' => $tool( 'optimization' ), 'level' => 'low' );
		}
		if ( class_exists( '\\BazaHelper\\Llms' ) ) {
			$out = array_merge( $out, Llms::warnings( $tool( 'llms' ) ) );
		}
		if ( class_exists( '\\BazaHelper\\DraftNotice' ) ) {
			$out = array_merge( $out, DraftNotice::warnings() );
		}
		return $out;
	}

	/** One red item with a dropdown of everything that needs fixing at once. */
	public static function debug_notice( $bar ): void {
		if ( ! self::allowed() ) {
			return;
		}
		$list = self::warnings();
		if ( ! $list ) {
			return;
		}
		// The worst first; the item of the bar takes the colour of the worst: red (serious), yellow (middling), a faint grey (minor).
		$rank = array( 'high' => 0, 'medium' => 1, 'low' => 2 );
		usort( $list, static fn( $a, $b ): int => ( $rank[ $a['level'] ?? 'medium' ] ?? 1 ) <=> ( $rank[ $b['level'] ?? 'medium' ] ?? 1 ) );
		$worst = (string) ( $list[0]['level'] ?? 'medium' );
		$bar->add_node(
			array(
				'id'    => 'baza-helper-debug',
				/* translators: %d: number of warnings. */
				'title' => esc_html( sprintf( _n( '%d warning', '%d warnings', count( $list ), 'baza-helper' ), count( $list ) ) ),
				'href'  => admin_url( 'admin.php?page=baza-helper&section=activity' ),
				'meta'  => array(
					'title' => __( 'Baza Helper: what needs fixing at once', 'baza-helper' ),
					'class' => 'baza-helper-warn-top is-' . $worst,
				),
			)
		);
		foreach ( $list as $warning ) {
			$bar->add_node(
				array(
					'parent' => 'baza-helper-debug',
					'id'     => 'baza-helper-warn-' . $warning['id'],
					'title'  => esc_html( $warning['title'] ),
					'href'   => $warning['url'],
					'meta'   => array(
						'title' => $warning['text'],
						'class' => 'baza-helper-warn is-' . ( $warning['level'] ?? 'medium' ),
					),
				)
			);
		}
	}

	private static function allowed(): bool {
		return is_user_logged_in() && current_user_can( 'manage_options' ) && Access::can() && (bool) apply_filters( 'baza_helper_admin_bar', true );
	}

	/** Link to an action, with its nonce. */
	private static function url( string $do ): string {
		return wp_nonce_url( admin_url( 'admin-post.php?action=' . self::ACTION . '&do=' . $do ), self::ACTION . '_' . $do );
	}

	/** @param \WP_Admin_Bar $bar Admin bar. */
	public static function menu( $bar ): void {
		if ( ! self::allowed() ) {
			return;
		}
		$inbox = 0;
		$badge = $inbox ? ' <span class="baza-helper-ab-badge notranslate" translate="no" title="' . esc_attr__( 'Content Review: proposals waiting for your decision', 'baza-helper' ) . '">' . (int) $inbox . '</span>' : '';
		$bar->add_node(
			array(
				'id'    => 'baza-helper',
				'title' => '<span class="ab-icon" aria-hidden="true"></span><span class="ab-label">' . esc_html__( 'Baza Helper', 'baza-helper' ) . '</span>' . $badge,
				// While proposals wait in Content Review the main link opens them; the live bar script keeps this in step.
				'href'  => admin_url( $inbox ? 'admin.php?page=baza-helper&section=content-review' : 'admin.php?page=baza-helper' ),
				'meta'  => array( 'title' => __( 'Baza Helper quick actions', 'baza-helper' ) ),
			)
		);

		$items = array(
			'clear-cache' => array(
				'title' => __( 'Clear all caches', 'baza-helper' ),
				'href'  => self::url( 'clear_cache' ),
			),
			'clear-assets' => array(
				'title' => __( 'Clear CSS and JS cache', 'baza-helper' ),
				'href'  => self::url( 'clear_assets' ),
			),
			'transients'  => array(
				'title' => __( 'Delete expired transients', 'baza-helper' ),
				'href'  => self::url( 'transients' ),
			),
			'permalinks'  => array(
				'title' => __( 'Refresh permalinks', 'baza-helper' ),
				'href'  => self::url( 'permalinks' ),
			),
		);
		if ( ! Modules::enabled( 'optimization' ) ) {
			unset( $items['clear-assets'] );
		}
		// On the site (not in the admin): the cache of the page being looked at, nothing else.
		if ( ! is_admin() && Modules::enabled( 'optimization' ) && class_exists( '\\BazaHelper\\Optimization\\Frontend' ) ) {
			// The address of the page as the visitor has it: without what an earlier click of these menu items left behind.
			$here = remove_query_arg( array( 'baza_helper_done', 'baza_helper_warm' ), \BazaHelper\Optimization\Frontend::current_url() );
			if ( '' !== $here ) {
				$page_item = array(
					'title' => __( 'Clear the cache of this page', 'baza-helper' ),
					'href'  => add_query_arg( 'page_url', $here, self::url( 'clear_page' ) ),
				);
				$warm_item = array(
					'title' => __( 'Warm this page', 'baza-helper' ),
					'href'  => add_query_arg( 'page_url', $here, self::url( 'warm_page' ) ),
				);
				$items     = array_merge( array_slice( $items, 0, 1, true ), array( 'clear-page' => $page_item, 'warm-page' => $warm_item ), array_slice( $items, 1, null, true ) );
			}
		}
		if ( $inbox ) {
			$items['content-review'] = array(
				/* translators: %d: number of proposals. */
				'title' => sprintf( _n( 'Content Review: %d proposal waiting', 'Content Review: %d proposals waiting', $inbox, 'baza-helper' ), $inbox ),
				'href'  => admin_url( 'admin.php?page=baza-helper&section=content-review' ),
			);
		}
		if ( Modules::enabled( 'optimization' ) ) {
			$items['optimization'] = array(
				'title' => __( 'Cache & Optimization settings', 'baza-helper' ),
				'href'  => admin_url( 'admin.php?page=baza-helper&section=optimization' ),
			);
		}
		if ( ! is_admin() ) {
			$items['pagespeed'] = array(
				'title' => __( 'Check this page on PageSpeed Insights', 'baza-helper' ),
				'href'  => 'https://pagespeed.web.dev/analysis?url=' . rawurlencode( home_url( add_query_arg( array() ) ) ),
				'meta'  => array(
					'target' => '_blank',
					'rel'    => 'noopener noreferrer',
				),
			);
		}
		// The event debugger of the Analytics tool: one click to switch it on or off, always the last item of the menu.
		$debug = self::debug_state();
		if ( null !== $debug ) {
			$items['tracking-debugger'] = array(
				'title' => $debug['ready']
					? ( $debug['on'] ? __( 'Tracking debugger: on', 'baza-helper' ) : __( 'Tracking debugger: off', 'baza-helper' ) )
					: __( 'Tracking debugger (turn on analytics first)', 'baza-helper' ),
				'href'  => $debug['ready'] ? self::url( 'debug' ) : admin_url( 'admin.php?page=baza-helper&section=analytics' ),
				'meta'  => array( 'class' => 'baza-helper-bar-state' . ( $debug['ready'] && $debug['on'] ? ' is-on' : '' ) ),
			);
		}
		$items = (array) apply_filters( 'baza_helper_admin_bar_items', $items );
		if ( isset( $items['tracking-debugger'] ) ) {
			$last = $items['tracking-debugger'];
			unset( $items['tracking-debugger'] );
			$items['tracking-debugger'] = $last;
		}
		// Proposals waiting for a decision are what the owner comes to the menu for: first, before the cache actions.
		if ( isset( $items['content-review'] ) ) {
			$items = array( 'content-review' => $items['content-review'] ) + array_diff_key( $items, array( 'content-review' => 1 ) );
		}
		foreach ( $items as $id => $item ) {
			if ( ! is_array( $item ) || empty( $item['title'] ) || empty( $item['href'] ) ) {
				continue;
			}
			$bar->add_node(
				array(
					'parent' => 'baza-helper',
					'id'     => 'baza-helper-' . sanitize_key( (string) $id ),
					'title'  => esc_html( (string) $item['title'] ),
					'href'   => esc_url( (string) $item['href'] ),
					'meta'   => isset( $item['meta'] ) && is_array( $item['meta'] ) ? $item['meta'] : array(),
				)
			);
		}
	}

	/** The state of the event debugger: null when the Analytics tool is not there, else ready (analytics is on) and on (the debugger is). */
	private static function debug_state(): ?array {
		if ( ! Modules::enabled( 'analytics' ) || ! function_exists( '\\BazaHelper\\Landing\\settings' ) ) {
			return null;
		}
		$analytics = \BazaHelper\Landing\settings()['analytics'];
		return array(
			'ready' => ! empty( $analytics['enabled'] ),
			'on'    => ! empty( $analytics['debug'] ),
		);
	}

	/** The answer to the last click: a toast, once. */
	public static function flash_done(): void {
		if ( ! self::allowed() ) {
			return;
		}
		// The answer to the last click comes through a short-lived note kept for this person, not through the address: the page the person returns to is
		// exactly the page they were on, with no flag in its address (that flag made the address a different page, and a search engine could pick it up).
		$key   = 'baza_helper_done_' . get_current_user_id();
		$note  = get_transient( $key );
		$note  = is_array( $note ) ? $note : array();
		$done  = isset( $note['do'] ) ? sanitize_key( (string) $note['do'] ) : '';
		if ( '' !== $done ) {
			delete_transient( $key );
		}
		$text = array(
			'clear_cache' => __( 'Caches cleared', 'baza-helper' ),
			'clear_assets' => __( 'CSS and JS cache cleared', 'baza-helper' ),
			'clear_page'  => __( 'Cache of this page cleared', 'baza-helper' ),
			'warm_page'   => '',
			'transients'  => __( 'Expired transients deleted', 'baza-helper' ),
			'permalinks'  => __( 'Permalinks refreshed', 'baza-helper' ),
		);
		$debug = 'debug' === $done ? self::debug_state() : null;
		if ( $debug ) {
			$text['debug'] = $debug['on'] ? __( 'Tracking debugger is on: events are shown in a window on the site, not sent', 'baza-helper' ) : __( 'Tracking debugger is off', 'baza-helper' );
		}
		if ( 'warm_page' === $done ) {
			$state = isset( $note['warm'] ) ? sanitize_text_field( (string) $note['warm'] ) : '';
			if ( 'static' === $state ) {
				Toast::flash( __( 'Page warmed: it is served as a direct copy now', 'baza-helper' ), 'success', 'baza_helper_done' );
			} elseif ( 'cached' === $state ) {
				Toast::flash( __( 'Page warmed: it is served from the page cache now', 'baza-helper' ), 'success', 'baza_helper_done' );
			} else {
				/* translators: %s: the reason the page was not saved. */
				Toast::flash( sprintf( __( 'The page could not be saved in the cache: %s', 'baza-helper' ), '' !== $state ? $state : __( 'unknown', 'baza-helper' ) ), 'error', 'baza_helper_done' );
			}
			return;
		}
		if ( isset( $text[ $done ] ) && '' !== $text[ $done ] ) {
			Toast::flash( $text[ $done ], 'success', 'baza_helper_done' );
		}
	}

	public static function run(): void {
		$do = isset( $_GET['do'] ) ? sanitize_key( wp_unslash( $_GET['do'] ) ) : '';
		if ( ! self::allowed() || ! in_array( $do, array( 'clear_cache', 'clear_assets', 'clear_page', 'warm_page', 'transients', 'permalinks', 'debug' ), true ) || ! wp_verify_nonce( isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '', self::ACTION . '_' . $do ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'baza-helper' ), '', array( 'response' => 403 ) );
		}
		if ( 'clear_cache' === $do ) {
			self::clear_caches();
		} elseif ( 'clear_assets' === $do ) {
			if ( class_exists( '\\BazaHelper\\Optimization\\Admin' ) && Modules::enabled( 'optimization' ) ) {
				\BazaHelper\Optimization\Admin::clear_assets();
			}
		} elseif ( 'clear_page' === $do ) {
			self::clear_page( isset( $_GET['page_url'] ) ? esc_url_raw( sanitize_text_field( wp_unslash( $_GET['page_url'] ) ) ) : '' );
		} elseif ( 'warm_page' === $do ) {
			$warm = self::warm_page( isset( $_GET['page_url'] ) ? esc_url_raw( sanitize_text_field( wp_unslash( $_GET['page_url'] ) ) ) : '' );
		} elseif ( 'transients' === $do ) {
			delete_expired_transients( true );
		} elseif ( 'debug' === $do ) {
			// Only the one flag of the Analytics settings changes; the rest of the stored settings stays as it is. Cached pages would keep the old state.
			$stored                      = (array) get_option( \BazaHelper\Landing\OPTION, array() );
			$stored['analytics']         = is_array( $stored['analytics'] ?? null ) ? $stored['analytics'] : array();
			$stored['analytics']['debug'] = empty( $stored['analytics']['debug'] );
			update_option( \BazaHelper\Landing\OPTION, $stored );
			self::clear_caches();
		} else {
			flush_rewrite_rules( false );
		}
		// Back to the page the click was made on, exactly as it was (the page's own address when the item knows it, else the referring page).
		$page = isset( $_GET['page_url'] ) ? esc_url_raw( sanitize_text_field( wp_unslash( $_GET['page_url'] ) ) ) : '';
		$back = '' !== $page ? $page : (string) wp_get_referer();
		$back = '' !== $back ? remove_query_arg( array( 'baza_helper_done', 'baza_helper_warm' ), $back ) : admin_url();
		// The answer waits for the next page in a note of this person (read once by flash_done()), so the address stays the page's own.
		set_transient( 'baza_helper_done_' . get_current_user_id(), array( 'do' => $do, 'warm' => isset( $warm ) ? (string) $warm : '' ), 2 * MINUTE_IN_SECONDS );
		wp_safe_redirect( $back );
		exit;
	}

	/**
	 * Empties the cache of one page and asks for it twice: the first request builds it and saves it (the page cache, and the direct copy when that
	 * is on), the second shows what a visitor gets.
	 *
	 * @param string $url Address of a page of this site.
	 * @return string 'static' (served as a direct copy), 'cached' (served from the page cache), or why the page was not saved.
	 */
	public static function warm_page( string $url ): string {
		$home  = wp_parse_url( home_url( '/' ) );
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || strtolower( (string) ( $parts['host'] ?? '' ) ) !== strtolower( (string) ( $home['host'] ?? '' ) ) ) {
			return 'not a page of this site'; }
		self::clear_page( $url );
		$args     = array(
			'timeout'     => 25,
			'redirection' => 0,
			'sslverify'   => (bool) apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter for requests the site makes to itself.
			'headers'     => array( 'Cache-Control' => 'no-cache' ),
		);
		$first    = wp_remote_get( $url, $args );
		if ( is_wp_error( $first ) ) {
			return sanitize_text_field( $first->get_error_message() ); }
		$second = wp_remote_get( $url, $args );
		if ( is_wp_error( $second ) ) {
			return sanitize_text_field( $second->get_error_message() ); }
		if ( 'HIT' === wp_remote_retrieve_header( $second, 'x-baza-static' ) ) {
			return 'static'; }
		if ( 'HIT' === wp_remote_retrieve_header( $second, 'x-baza-cache' ) ) {
			return 'cached'; }
		$reason = (string) wp_remote_retrieve_header( $first, 'x-baza-cache-reason' );
		$reason = '' !== $reason ? $reason : (string) wp_remote_retrieve_header( $second, 'x-baza-cache-reason' );
		return '' !== $reason ? sanitize_text_field( $reason ) : 'HTTP ' . (int) wp_remote_retrieve_response_code( $second );
	}

	/** The cache of one page of this site: Baza's saved copy and the cache plugins' own "purge this address" calls. */
	public static function clear_page( string $url ): void {
		$home  = wp_parse_url( home_url( '/' ) );
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || strtolower( (string) ( $parts['host'] ?? '' ) ) !== strtolower( (string) ( $home['host'] ?? '' ) ) ) {
			return;
		}
		if ( class_exists( '\\BazaHelper\\Optimization\\Storage' ) && Modules::enabled( 'optimization' ) ) {
			\BazaHelper\Optimization\Storage::forget( $url );
		}
		if ( function_exists( 'rocket_clean_files' ) ) {
			rocket_clean_files( $url );
		}
		if ( function_exists( 'w3tc_flush_url' ) ) {
			w3tc_flush_url( $url );
		}
		do_action( 'litespeed_purge_url', $url ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own hook.
		do_action( 'baza_helper_clear_page_cache', $url );
	}

	/** Baza's own page cache, then the cache plugins that are installed, then the object cache. */
	public static function clear_caches(): void {
		if ( class_exists( '\BazaHelper\Optimization\Storage' ) && Modules::enabled( 'optimization' ) ) {
			\BazaHelper\Optimization\Storage::purge();
			// The merged CSS and JavaScript files too: the pages that pointed at them are gone from the cache just above.
			if ( class_exists( '\BazaHelper\Optimization\Combine' ) ) {
				\BazaHelper\Optimization\Combine::clear( 0 );
			}
		}
		// Other cache plugins, by the hooks and functions each one documents for "purge everything".
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
		}
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
		}
		if ( class_exists( '\autoptimizeCache' ) && method_exists( '\autoptimizeCache', 'clearall' ) ) {
			\autoptimizeCache::clearall();
		}
		if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
			sg_cachepress_purge_cache();
		}
		do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own hook.
		do_action( 'baza_helper_clear_caches' );
		wp_cache_flush();
	}
}
