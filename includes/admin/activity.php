<?php
/**
 * Activity: what Baza Helper does on this site right now, and what it does not. Read from the real settings (never a promise): the changes
 * made to the pages visitors get, every tool and whether it is on, the servers it talks to, the tasks it runs in the background, and what it
 * keeps on the site. Each row says what happens when it is on and what is missing when it is off, with the tab that changes it.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class Activity {

	/**
	 * One row. $on is whether it is happening; $does what it does now; $not what you do not get while it is off.
	 *
	 * @return array{title:string,on:bool,does:string,not:string,section:string}
	 */
	private static function row( string $title, bool $on, string $does, string $not, string $section = '' ): array {
		return array(
			'title'   => $title,
			'on'      => $on,
			'does'    => $does,
			'not'     => $not,
			'section' => $section,
		);
	}

	/** What is changed in the pages and files visitors get, from the speed settings. @return array<int,array<string,mixed>> */
	private static function pages(): array {
		if ( ! class_exists( '\BazaHelper\Optimization\Config' ) || ! Modules::enabled( 'optimization' ) ) {
			return array();
		}
		$c     = \BazaHelper\Optimization\Config::get();
		$stats = class_exists( '\BazaHelper\Optimization\Storage' ) ? \BazaHelper\Optimization\Storage::stats() : array( 'entries' => 0 );
		$s     = 'optimization';
		$rows  = array();
		$rows[] = self::row(
			__( 'Page cache', 'baza-helper' ),
			! empty( $c['enabled'] ),
			/* translators: 1: pages in the cache, 2: lifetime in minutes. */
			sprintf( __( 'Keeps a finished copy of each page for visitors who are not logged in (%1$d pages now, each kept %2$d minutes), so the page is not built again for every visit.', 'baza-helper' ), (int) ( $stats['entries'] ?? 0 ), (int) round( (int) $c['ttl'] / 60 ) ),
			__( 'Every visit builds the page again, which is the time to first byte.', 'baza-helper' ),
			$s
		);
		$rows[] = self::row( __( 'HTML minification', 'baza-helper' ), ! empty( $c['html_minify'] ), __( 'Removes comments and indentation between tags in the page.', 'baza-helper' ), __( 'The page is sent as the theme prints it.', 'baza-helper' ), $s );
		$rows[] = self::row( __( 'Minified theme CSS and JavaScript', 'baza-helper' ), ! empty( $c['css_minify'] ) || ! empty( $c['js_minify'] ), __( 'Uses the compiled minified files of the theme where it has them.', 'baza-helper' ), __( 'The theme\'s plain files are loaded.', 'baza-helper' ), $s );
		$rows[] = self::row( __( 'Merged stylesheets and scripts', 'baza-helper' ), ! empty( $c['combine_css'] ) || ! empty( $c['combine_js'] ), __( 'Joins the stylesheets (and scripts) of this site that load one after another into one file, for visitors who are not logged in.', 'baza-helper' ), __( 'Every file is a request of its own.', 'baza-helper' ), $s );
		$rows[] = self::row( __( 'Deferred scripts', 'baza-helper' ), ! empty( $c['defer_theme_js'] ) || ! empty( $c['defer_all_js'] ) || ! empty( $c['defer_builder_js'] ) || ! empty( $c['defer_booking_js'] ), __( 'Loads scripts after the page is parsed, so they stop holding back the first paint.', 'baza-helper' ), __( 'Scripts in the head block the page while they load.', 'baza-helper' ), $s );
		$rows[] = self::row( __( 'Largest picture of each page', 'baza-helper' ), ! empty( $c['lcp_preload'] ) || ! empty( $c['protect_lcp'] ), __( 'Learns from visitors\' browsers which picture is painted largest and preloads it with high priority, never lazy-loaded.', 'baza-helper' ), __( 'The largest picture is found late and may wait behind lazy loading.', 'baza-helper' ), $s );
		$rows[] = self::row( __( 'Fonts', 'baza-helper' ), ! empty( $c['font_display_swap'] ) || ! empty( $c['font_preload_auto'] ), __( 'Shows text in a system font while fonts load, and preloads the font of the largest text.', 'baza-helper' ), __( 'Text can stay invisible until its font arrives.', 'baza-helper' ), $s );
		$rows[] = self::row( __( 'Lazy loading', 'baza-helper' ), ! empty( $c['lazy_images'] ) || ! empty( $c['lazy_video'] ), __( 'Pictures below the first screen, and autoplay videos, load only when they are near the screen.', 'baza-helper' ), __( 'Everything is downloaded at once.', 'baza-helper' ), $s );
		$rows[] = self::row( __( 'Picture sizes', 'baza-helper' ), ! empty( $c['image_dimensions'] ), __( 'Adds width and height to local pictures that have neither, so the page does not jump.', 'baza-helper' ), __( 'Pictures without dimensions can move the page while loading.', 'baza-helper' ), $s );
		$rows[] = self::row( __( 'Critical CSS', 'baza-helper' ), '' !== trim( (string) $c['critical_css'] ), /* translators: %d: kilobytes. */ sprintf( __( 'Prints the styles of the first screen (%d KB) inside every page.', 'baza-helper' ), (int) round( strlen( (string) $c['critical_css'] ) / 1024 ) ), __( 'Nothing is printed into the page ahead of the stylesheets.', 'baza-helper' ), $s );
		$rows[] = self::row( __( 'Accessibility repairs', 'baza-helper' ), ! empty( $c['aria_fix'] ), __( 'Gives buttons, links and selects that have no name a label, lets the page zoom, fixes list items and ARIA attributes that are not allowed.', 'baza-helper' ), __( 'Nameless controls stay nameless for screen readers.', 'baza-helper' ), $s );
		$rows[] = self::row( __( 'Meta description fallback', 'baza-helper' ), ! empty( $c['meta_description'] ), __( 'A page that has no description gets one from its text. A description anyone set is never replaced.', 'baza-helper' ), __( 'Pages with no description stay without one.', 'baza-helper' ), $s );
		$rows[] = self::row( __( 'WordPress extras removed', 'baza-helper' ), ! empty( $c['disable_emoji'] ) || ! empty( $c['drop_jquery_migrate'] ), __( 'Leaves out the emoji script and jQuery Migrate on the public site.', 'baza-helper' ), __( 'WordPress prints both as it does by default.', 'baza-helper' ), $s );
		if ( class_exists( '\BazaHelper\GoogleFonts\Settings' ) ) {
			$f      = \BazaHelper\GoogleFonts\Settings::get();
			$rows[] = self::row( __( 'Google Fonts links', 'baza-helper' ), ! empty( $f['fonts_swap'] ) || ! empty( $f['fonts_local'] ) || ! empty( $f['fonts_used_only'] ), ! empty( $f['fonts_local'] ) ? __( 'Keeps Google Fonts files on this site and drops the families the page does not use.', 'baza-helper' ) : __( 'Cuts the Google Fonts links to the weights you allow and adds display swap.', 'baza-helper' ), __( 'The pages ask Google for every font of the theme as it is.', 'baza-helper' ), 'fonts' );
		}
		return $rows;
	}

	/** Every tool: on or off, what it does, its live status. @return array<int,array<string,mixed>> */
	private static function tools(): array {
		$rows = array();
		foreach ( Modules::all() as $key => $tool ) {
			if ( 'optimization' === $key ) {
				continue;
			}
			$on     = ! empty( $tool['enabled'] ) && ! empty( $tool['available'] );
			$status = ! empty( $tool['status'] ) && is_array( $tool['status'] ) ? ' ' . implode( ' · ', array_map( 'strval', $tool['status'] ) ) : '';
			$off    = empty( $tool['available'] ) ? __( 'Needs Baza Theme.', 'baza-helper' ) : __( 'Turned off: nothing of it is loaded.', 'baza-helper' );
			$rows[] = self::row(
				(string) $tool['title'],
				$on,
				(string) $tool['text'] . $status,
				$off,
				(string) $key
			);
		}
		if ( class_exists( '\BazaHelper\ComingSoon' ) ) {
			$rows[] = self::row(
				__( 'Coming soon page', 'baza-helper' ),
				ComingSoon::active(),
				__( 'Visitors see a finished "being built" page (503, noindex) instead of the site; people who can edit posts and holders of the preview link see the site.', 'baza-helper' ),
				__( 'The site is shown to everyone.', 'baza-helper' ),
				'coming-soon'
			);
		}
		return $rows;
	}

	/** The servers Baza Helper talks to with the settings it has now. @return array<int,array<string,mixed>> */
	private static function servers(): array {
		$rows = array();
		if ( class_exists( '\BazaHelper\Translate\Engine' ) ) {
			$ids   = \BazaHelper\Translate\Engine::ready_ids();
			$names = array();
			foreach ( $ids as $id ) {
				$names[] = (string) ( \BazaHelper\Translate\Providers::all()[ $id ]['name'] ?? $id );
			}
			$rows[] = self::row( __( 'Translation services', 'baza-helper' ), (bool) $ids, /* translators: %s: service names. */ sprintf( __( 'Sends the texts you choose to translate to: %s. Nothing is sent until you press Translate.', 'baza-helper' ), implode( ', ', $names ) ), __( 'No service is connected, so no text leaves the site.', 'baza-helper' ), 'translate' );
		}
		if ( class_exists( '\BazaHelper\GoogleFonts\Settings' ) ) {
			$local  = ! empty( \BazaHelper\GoogleFonts\Settings::get()['fonts_local'] );
			$rows[] = self::row( __( 'Google Fonts', 'baza-helper' ), $local, __( 'Downloads the font files once from Google to this site; visitors then do not connect to Google for fonts.', 'baza-helper' ), __( 'Visitors\' browsers connect to Google for fonts when the theme asks for them.', 'baza-helper' ), 'fonts' );
		}
		if ( Modules::enabled( 'messengers' ) ) {
			$rows[] = self::row( __( 'Messengers', 'baza-helper' ), true, __( 'Sends the alerts and messages you set up to Telegram, Viber or WhatsApp.', 'baza-helper' ), '', 'messengers' );
		}
		if ( class_exists( '\BazaHelper\Updater' ) ) {
			$rows[] = self::row( __( 'Plugin updates', 'baza-helper' ), true, __( 'Asks for new versions of Baza Helper from the Plugins screen.', 'baza-helper' ), '' );
		}
		return $rows;
	}

	/** The words for how often a task repeats: WordPress's own name for the schedule (`Once Daily`, `Every five minutes`), never the key. */
	public static function schedule_label( string $key ): string {
		if ( '' === $key || 'once' === $key ) {
			return __( 'Once', 'baza-helper' );
		}

		$known = function_exists( 'wp_get_schedules' ) ? wp_get_schedules() : array();

		if ( ! empty( $known[ $key ]['display'] ) ) {
			return (string) $known[ $key ]['display'];
		}

		return self::words( $key );
	}

	/** What a background task does, in words (the hook name is the tooltip). Unknown hooks of the plugin are made readable from their name. */
	public static function task_label( string $hook ): string {
		$names = array(
			'baza_helper_entries_cleanup'    => __( 'Form entries: remove the old ones', 'baza-helper' ),
			'baza_helper_storage_cleanup'    => __( 'Data and storage: apply the retention periods', 'baza-helper' ),
			'baza_helper_image_css_prune'    => __( 'Images: remove unused stylesheet copies', 'baza-helper' ),
			'baza_helper_image_css'          => __( 'Images: make a stylesheet copy', 'baza-helper' ),
			'baza_helper_image_formats_batch' => __( 'Images: convert a batch of pictures', 'baza-helper' ),
			'baza_helper_images_parent_ready' => __( 'Images: convert the pictures of a saved post', 'baza-helper' ),
			'baza_helper_translate_tick'     => __( 'Translation: work through the queue', 'baza-helper' ),
			'baza_helper_redirects_prune'    => __( 'Redirects: remove old records of missing pages', 'baza-helper' ),
			'baza_helper_cache_cleanup'      => __( 'Page cache: remove expired pages', 'baza-helper' ),
			'baza_helper_cache_warm_batch'   => __( 'Page cache: warm the next pages', 'baza-helper' ),
			'baza_helper_fonts_local_build'  => __( 'Google Fonts: save the fonts on this site', 'baza-helper' ),
			'baza_helper_woo_clean'          => __( 'WooCommerce: clean up', 'baza-helper' ),
		);

		return $names[ $hook ] ?? self::words( $hook );
	}

	/** `baza_helper_some_task_name` as "Some task name". */
	private static function words( string $key ): string {
		$text = trim( str_replace( '_', ' ', (string) preg_replace( '/^baza_helper_/', '', $key ) ) );

		return '' === $text ? $key : ucfirst( $text );
	}

	/** The scheduled tasks of Baza Helper. @return array<int,array<string,string>> */
	private static function tasks(): array {
		$out  = array();
		$cron = function_exists( '_get_cron_array' ) ? _get_cron_array() : array();
		$now  = time();
		foreach ( (array) $cron as $time => $hooks ) {
			foreach ( (array) $hooks as $hook => $events ) {
				if ( 0 !== strpos( (string) $hook, 'baza_helper' ) ) {
					continue;
				}
				foreach ( (array) $events as $event ) {
					$out[ $hook ] = array(
						'hook'     => (string) $hook,
						'schedule' => self::schedule_label( ! empty( $event['schedule'] ) ? (string) $event['schedule'] : 'once' ),
						'next'     => (int) $time <= $now ? __( 'due now', 'baza-helper' ) : /* translators: %s: time until the task runs. */ sprintf( __( 'in %s', 'baza-helper' ), human_time_diff( $now, (int) $time ) ),
					);
				}
			}
		}
		return array_values( $out );
	}

	/** What Baza Helper keeps on this site. @return array<int,array<string,string>> */
	private static function stored(): array {
		global $wpdb;
		$out     = array();
		$uploads = wp_get_upload_dir();
		$formats_label = __( 'Lighter copies of pictures (WebP)', 'baza-helper' );
		$dirs    = array(
			'baza-helper-cache'         => __( 'Page cache and merged stylesheets', 'baza-helper' ),
			'baza-helper-image-formats' => $formats_label,
			'baza-helper-fonts'         => __( 'Google Fonts files kept on this site', 'baza-helper' ),
		);
		foreach ( $dirs as $dir => $label ) {
			$path = trailingslashit( (string) $uploads['basedir'] ) . $dir;
			if ( ! is_dir( $path ) ) {
				continue;
			}
			$key = 'baza_helper_dirsize_' . md5( $dir );
			$sum = get_transient( $key );
			if ( ! is_array( $sum ) ) {
				$files = 0;
				$bytes = 0;
				try {
					foreach ( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $path, \FilesystemIterator::SKIP_DOTS ) ) as $file ) {
						if ( $file->isFile() ) {
							++$files;
							$bytes += $file->getSize();
						}
						if ( $files > 50000 ) {
							break;
						}
					}
				} catch ( \Throwable $error ) {
					unset( $error );
				}
				$sum = array( $files, $bytes );
				set_transient( $key, $sum, 10 * MINUTE_IN_SECONDS );
			}
			$out[] = array(
				'title' => $label,
				/* translators: 1: number of files, 2: size. */
				'value' => sprintf( _n( '%1$s file, %2$s', '%1$s files, %2$s', (int) $sum[0], 'baza-helper' ), baza_helper_number( (int) $sum[0] ), size_format( (int) $sum[1] ) ),
				'where' => 'uploads/' . $dir . '/',
			);
		}
		if ( class_exists( '\BazaHelper\Redirects' ) ) {
			$c     = Redirects::counts();
			$out[] = array(
				'title' => __( 'Redirects and missing addresses', 'baza-helper' ),
				/* translators: 1: redirects, 2: missing addresses. */
				'value' => sprintf( __( '%1$d redirects, %2$d missing addresses logged', 'baza-helper' ), (int) $c['rules'], (int) $c['missing'] ),
				'where' => $wpdb->prefix . 'baza_helper_redirects, ' . $wpdb->prefix . 'baza_helper_404',
			);
		}
		return $out;
	}

	/** The whole page. */
	public static function render(): void {
		$pages   = self::pages();
		$tools   = self::tools();
		$servers = self::servers();
		$tasks   = self::tasks();
		$stored  = self::stored();
		$tabs    = function_exists( 'baza_helper_settings_tabs' ) ? baza_helper_settings_tabs()[0] : array();
		$all     = array_merge( $pages, $tools, $servers );
		// What the person chose in the filter last time (user meta): '' (all), 'on' or 'off'.
		$filter  = \BazaHelper\Filters::get( 'activity', 'state', '', array( 'on', 'off' ) );
		$is_hidden = static fn( string $state ): bool => '' !== $filter && $filter !== $state;
		$doing   = count( array_filter( $all, static fn( $r ) => $r['on'] ) );
		$not     = count( $all ) - $doing;
		$talking = count( array_filter( $servers, static fn( $r ) => $r['on'] ) );

		echo '<div class="baza-helper-landing-admin baza-helper-act" id="baza-helper-activity">';
		if ( Modules::paused() ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Baza Helper is paused: every tool below is off until you turn the pause off on the Dashboard.', 'baza-helper' ) . '</p></div>';
		}
		echo '<p class="description">' . esc_html__( 'What Baza Helper does on this site right now, read from its real settings, and what it does not do. Nothing here changes anything; use the link on a row to turn it on or off.', 'baza-helper' ) . '</p>';
		echo '<div class="baza-helper-dash-summary">';
		foreach ( array(
			array( __( 'Doing now', 'baza-helper' ), (string) $doing, '' ),
			array( __( 'Not doing (off)', 'baza-helper' ), (string) $not, '' ),
			array( __( 'Servers it talks to', 'baza-helper' ), (string) $talking, '' ),
			array( __( 'Background tasks', 'baza-helper' ), (string) count( $tasks ), '' ),
		) as $tile ) {
			echo '<div class="baza-helper-dash-tile"><span>' . esc_html( $tile[0] ) . '</span><strong>' . esc_html( $tile[1] ) . '</strong></div>';
		}
		echo '</div>';
		// The filter is an icon: its popup is moved by the script into the heading of the panel, at the right edge.
		echo '<div class="baza-helper-act-filterbox" data-act-nonce="' . esc_attr( \BazaHelper\Filters::nonce() ) . '"><button type="button" class="bbc-button baza-helper-act-filterbtn" data-act-toggle aria-haspopup="true" aria-expanded="false" title="' . esc_attr__( 'Filters', 'baza-helper' ) . '" aria-label="' . esc_attr__( 'Filters', 'baza-helper' ) . '">' . wp_kses( baza_helper_ui_icon( 'filter' ), baza_helper_svg_allowed() ) . '<span class="baza-helper-act-filterdot"' . ( '' === $filter ? ' hidden' : '' ) . '></span></button>';
		echo '<div class="baza-helper-act-pop" role="dialog" aria-label="' . esc_attr__( 'Show', 'baza-helper' ) . '" hidden><span class="baza-helper-act-poptitle">' . esc_html__( 'Show', 'baza-helper' ) . '</span>';
		foreach ( array(
			array( '', __( 'All', 'baza-helper' ), count( $all ) ),
			array( 'on', __( 'Doing', 'baza-helper' ), $doing ),
			array( 'off', __( 'Not doing', 'baza-helper' ), $not ),
		) as $option ) {
			echo '<a href="' . esc_url( '' === $option[0] ? remove_query_arg( 'act' ) : add_query_arg( 'act', $option[0] ) ) . '" class="baza-helper-act-opt' . ( $filter === $option[0] ? ' is-active' : '' ) . '" data-act-filter="' . esc_attr( $option[0] ) . '"><span>' . esc_html( $option[1] ) . '</span><b>' . esc_html( (string) $option[2] ) . '</b></a>';
		}
		echo '</div></div>';

		foreach ( array(
			array( __( 'What it changes in your pages', 'baza-helper' ), __( 'The speed and markup changes visitors get.', 'baza-helper' ), $pages ),
			array( __( 'Tools', 'baza-helper' ), __( 'Every tool of the plugin.', 'baza-helper' ), $tools ),
			array( __( 'Servers it talks to', 'baza-helper' ), __( 'Where data goes, and when it does not.', 'baza-helper' ), $servers ),
		) as $card ) {
			if ( ! $card[2] ) {
				continue;
			}
			echo '<div class="baza-helper-ui-card"><h3>' . esc_html( $card[0] ) . '</h3><p class="description">' . esc_html( $card[1] ) . '</p><ul class="baza-helper-act-list">';
			foreach ( $card[2] as $row ) {
				$link = '' !== $row['section'] && isset( $tabs[ $row['section'] ] ) ? add_query_arg( 'section', $row['section'], admin_url( 'admin.php?page=baza-helper' ) ) : '';
				echo '<li class="baza-helper-act-row is-' . ( $row['on'] ? 'on' : 'off' ) . '" data-act-state="' . ( $row['on'] ? 'on' : 'off' ) . '"' . ( $is_hidden( $row['on'] ? 'on' : 'off' ) ? ' hidden' : '' ) . '>';
				echo '<span class="baza-helper-act-state">' . ( $row['on'] ? esc_html__( 'On', 'baza-helper' ) : esc_html__( 'Off', 'baza-helper' ) ) . '</span>';
				echo '<div class="baza-helper-act-text"><strong>' . esc_html( $row['title'] ) . '</strong><span>' . esc_html( $row['on'] ? $row['does'] : $row['not'] ) . '</span></div>';
				if ( '' !== $link ) {
					echo '<a class="baza-helper-act-link" href="' . esc_url( $link ) . '">' . esc_html__( 'Open', 'baza-helper' ) . '</a>';
				}
				echo '</li>';
			}
			echo '</ul></div>';
		}

		if ( $tasks ) {
			echo '<div class="baza-helper-ui-card"><h3>' . esc_html__( 'Background tasks', 'baza-helper' ) . '</h3><p class="description">' . esc_html__( 'Scheduled with WP-Cron; they run when the site is visited.', 'baza-helper' ) . '</p><ul class="baza-helper-act-list">';
			foreach ( $tasks as $task ) {
				echo '<li class="baza-helper-act-row is-on" data-act-state="on"' . ( $is_hidden( 'on' ) ? ' hidden' : '' ) . '><span class="baza-helper-act-state">' . esc_html( $task['schedule'] ) . '</span><div class="baza-helper-act-text"><strong title="' . esc_attr( $task['hook'] ) . '">' . esc_html( self::task_label( $task['hook'] ) ) . '</strong><span>' . esc_html( $task['next'] ) . '</span></div></li>';
			}
			echo '</ul></div>';
		}
		if ( $stored ) {
			echo '<div class="baza-helper-ui-card"><h3>' . esc_html__( 'What it keeps on this site', 'baza-helper' ) . '</h3><ul class="baza-helper-act-list">';
			foreach ( $stored as $item ) {
				echo '<li class="baza-helper-act-row is-on is-plain" data-act-state="on"' . ( $is_hidden( 'on' ) ? ' hidden' : '' ) . '><div class="baza-helper-act-text"><strong>' . esc_html( $item['title'] ) . '</strong><span>' . esc_html( $item['value'] ) . ' · <code>' . esc_html( $item['where'] ) . '</code></span></div></li>';
			}
			echo '</ul></div>';
		}
		echo '</div>';
	}
}
