<?php
/**
 * Elementor tab: what Baza Helper already does for an Elementor site, and the few settings that belong to it.
 *
 * - Slideshow backgrounds (see ImageFormats\Rewriter): preload of the first slide, holding the later slides, no fade-in at start.
 * - Scripts and styles to leave out (by WordPress handle, whole site / front page / a path), picked from a scan of the home page.
 *   This one works for every site and has its own tab ("Scripts and styles"), not only the Elementor one.
 *
 * Nothing here changes Elementor's files or database.
 *
 * @package BazaHelper
 */

namespace BazaHelper\ElementorKit;

defined( 'ABSPATH' ) || exit;

final class Settings {

	public const OPTION = 'baza_helper_elementor';

	/** Elementor is installed and loaded. */
	public static function available(): bool {
		return defined( 'ELEMENTOR_VERSION' ) || class_exists( '\Elementor\Plugin', false );
	}

	/** Royal Elementor Addons is installed and active: its settings are shown only then. */
	public static function royal_active(): bool {
		if ( defined( 'WPR_ADDONS_VERSION' ) || class_exists( '\\WprAddons\\Plugin', false ) ) {
			return true;
		}
		return in_array( 'royal-elementor-addons/wpr-addons.php', (array) get_option( 'active_plugins', array() ), true );
	}

	/** @return array<string,mixed> */
	public static function defaults(): array {
		return array(
			'slide_preload'   => 1,
			'slide_hold'      => 1,
			'slide_instant'   => 1,
			'slide_mobile'    => 0,
			'first_screen'    => 1,
			'royal_alt'       => 1,
			'clear_cache_on_save' => 0,
			'sync_library_on_save' => 0,
		);
	}

	/** @return array<string,mixed> */
	public static function get(): array {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/** One yes/no setting. Without Elementor the slideshow switches keep their defaults (the rules only matter for its markup). */
	public static function flag( string $key ): bool {
		return ! empty( self::get()[ $key ] );
	}

	/**
	 * @param mixed $input Posted values.
	 * @return array<string,mixed>
	 */
	public static function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$out   = array();
		foreach ( array( 'slide_preload', 'slide_hold', 'slide_instant', 'slide_mobile', 'first_screen', 'royal_alt', 'clear_cache_on_save', 'sync_library_on_save' ) as $key ) {
			$out[ $key ] = empty( $input[ $key ] ) ? 0 : 1;
		}
		// The Royal Addons card is not on the screen without that plugin, so its switch is not posted: the saved value stays.
		if ( ! self::royal_active() ) {
			$out['royal_alt'] = (int) self::flag( 'royal_alt' );
		}
		return $out;
	}

	/**
	 * After a page is saved in the Elementor editor: ask Elementor to clear its generated files and cached data ("Clear Files & Data" of its
	 * Tools; it makes them again on the next visit), and to refresh its template library (its "Sync Library"; at most once an hour).
	 * Both only call what Elementor offers for the purpose; each is its own setting.
	 */
	public static function after_save(): void {
		if ( ! class_exists( '\\Elementor\\Plugin' ) ) {
			return;
		}
		try {
			if ( self::flag( 'clear_cache_on_save' ) && isset( \Elementor\Plugin::$instance->files_manager ) ) {
				\Elementor\Plugin::$instance->files_manager->clear_cache();
			}
			if ( self::flag( 'sync_library_on_save' ) && class_exists( '\\Elementor\\Api' ) && false === get_transient( 'baza_helper_elementor_library_sync' ) ) {
				set_transient( 'baza_helper_elementor_library_sync', 1, HOUR_IN_SECONDS );
				\Elementor\Api::get_library_data( true );
			}
		} catch ( \Throwable $error ) {
			return; // Elementor's own functions failing must never break the save.
		}
	}

	public static function boot(): void {
		if ( \BazaHelper\Modules::enabled( 'elementor' ) ) {
			add_action( 'wp_ajax_baza_helper_elementor_save', array( self::class, 'ajax_save' ) );
			add_action( 'elementor/editor/after_save', array( self::class, 'after_save' ) );
		}
		// Scripts and styles left out work for every site, not only for Elementor's.
		if ( \BazaHelper\Modules::enabled( 'unload' ) ) {
			add_action( 'wp_ajax_baza_helper_unload_save', array( self::class, 'ajax_save_unload' ) );
			add_action( 'wp_ajax_baza_helper_unload_scan', array( self::class, 'ajax_scan' ) );
			add_action( 'wp_ajax_baza_helper_unload_plan', array( self::class, 'ajax_plan' ) );
			Unloader::boot();
		}
	}

	private static function authorize(): void {
		if ( ! \BazaHelper\Access::can() ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'baza-helper' ) ), 403 );
		}
		check_ajax_referer( 'baza_helper_settings_save', 'nonce' );
	}

	public static function ajax_save(): void {
		self::authorize();
		// The rules used to live in this option: keep them when this save would drop the old key.
		if ( null === get_option( Unloader::OPTION, null ) && '' !== Unloader::text() ) {
			add_option( Unloader::OPTION, Unloader::text(), '', true ); }
		$clean = self::sanitize( \BazaHelper\Request::post_array( 'baza_helper_elementor' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- authorize() checks the nonce; self::sanitize() cleans the values.
		update_option( self::OPTION, $clean, true );
		// The header and footer of the same tab are saved with it (one Save button for the whole tab).
		if ( isset( $_POST['baza_helper_elhf'] ) && class_exists( __NAMESPACE__ . '\\Templates' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in authorize().
			update_option( Templates::OPTION, Templates::sanitize( \BazaHelper\Request::post_array( 'baza_helper_elhf' ) ), true ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Sanitized by Templates::sanitize().
		}
		// Pages saved with the old switches would keep printing the old rules.
		if ( class_exists( '\BazaHelper\Optimization\Rebuild' ) ) {
			\BazaHelper\Optimization\Rebuild::run( 'elementor' );
		} elseif ( class_exists( '\BazaHelper\ImageFormats\Manager' ) ) {
			\BazaHelper\ImageFormats\Manager::purge_page_caches(); }
		wp_send_json_success( array( 'message' => __( 'Settings saved.', 'baza-helper' ) ) );
	}

	public static function ajax_save_unload(): void {
		self::authorize();
		$posted = \BazaHelper\Request::post_array( 'baza_helper_unload' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- authorize() checks the nonce; Unloader::normalize() cleans the text.
		$rules  = Unloader::normalize( is_array( $posted ) && is_string( $posted['rules'] ?? null ) ? $posted['rules'] : '' );
		update_option( Unloader::OPTION, $rules, true );
		if ( class_exists( '\BazaHelper\Optimization\Rebuild' ) ) {
			\BazaHelper\Optimization\Rebuild::run( 'unload' );
		} elseif ( class_exists( '\BazaHelper\ImageFormats\Manager' ) ) {
			\BazaHelper\ImageFormats\Manager::purge_page_caches(); }
		wp_send_json_success( array( 'message' => __( 'Settings saved.', 'baza-helper' ) ) );
	}

	/**
	 * The pages to read for a scan of the whole site: the home page, the blog and archive pages, and a few of the newest pages of every public post
	 * type (the same file is often loaded on some kinds of pages only: a shop, a form, a post). Filter `baza_helper_unload_scan_pages` changes the list.
	 */
	public static function ajax_plan(): void {
		self::authorize();
		$per   = max( 1, min( 20, isset( $_POST['per'] ) ? absint( wp_unslash( $_POST['per'] ) ) : 4 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in authorize().
		$pages = array( array( 'url' => home_url( '/' ), 'label' => __( 'Home page', 'baza-helper' ) ) );
		$blog  = (int) get_option( 'page_for_posts' );
		if ( $blog ) {
			$pages[] = array( 'url' => (string) get_permalink( $blog ), 'label' => __( 'Blog page', 'baza-helper' ) );
		}
		$types = get_post_types( array( 'public' => true ), 'objects' );
		unset( $types['attachment'] );
		foreach ( $types as $type => $object ) {
			$archive = is_string( $type ) && $object->has_archive ? get_post_type_archive_link( $type ) : '';
			if ( $archive ) {
				$pages[] = array( 'url' => (string) $archive, 'label' => $object->labels->name );
			}
			foreach ( get_posts( array( 'post_type' => $type, 'post_status' => 'publish', 'posts_per_page' => $per, 'orderby' => 'date', 'order' => 'DESC', 'fields' => 'ids', 'no_found_rows' => true, 'has_password' => false ) ) as $id ) {
				$pages[] = array( 'url' => (string) get_permalink( (int) $id ), 'label' => (string) wp_parse_url( (string) get_permalink( (int) $id ), PHP_URL_PATH ) );
			}
		}
		$term = get_terms( array( 'taxonomy' => 'category', 'number' => 1, 'hide_empty' => true ) );
		if ( is_array( $term ) && ! empty( $term[0] ) && ! is_wp_error( get_term_link( $term[0] ) ) ) {
			$pages[] = array( 'url' => (string) get_term_link( $term[0] ), 'label' => __( 'A category', 'baza-helper' ) );
		}
		$seen = array();
		$out  = array();
		foreach ( (array) apply_filters( 'baza_helper_unload_scan_pages', $pages ) as $page ) {
			$url = (string) ( $page['url'] ?? '' );
			if ( '' !== $url && ! isset( $seen[ $url ] ) && count( $out ) < 60 ) {
				$seen[ $url ] = true;
				$out[]        = array( 'url' => $url, 'label' => (string) ( $page['label'] ?? $url ) );
			}
		}
		wp_send_json_success( array( 'pages' => $out ) );
	}

	public static function ajax_scan(): void {
		self::authorize();
		$url = isset( $_POST['url'] ) ? esc_url_raw( wp_unslash( $_POST['url'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in authorize().
		// Only a page of this site: the address is read from here, with no way to make the server fetch another host.
		if ( '' !== $url && wp_parse_url( $url, PHP_URL_HOST ) !== wp_parse_url( home_url( '/' ), PHP_URL_HOST ) ) {
			wp_send_json_error( array( 'message' => __( 'That address is not a page of this site.', 'baza-helper' ) ), 400 );
		}
		$report = Report::scan( $url );
		if ( is_wp_error( $report ) ) {
			wp_send_json_error( array( 'message' => $report->get_error_message() ), 502 ); }
		wp_send_json_success( $report );
	}
}

/** Scripts and styles left out of the page, by WordPress handle. */
final class Unloader {

	public const OPTION = 'baza_helper_unload';

	/** Never removed: the rest of the page cannot run without them. */
	private const PROTECTED = array( 'jquery', 'jquery-core', 'jquery-migrate' );

	/** Kept while the toolbar is on screen: its icons are Dashicons, without them the toolbar shows empty squares (visitors still get the page without them). */
	private const TOOLBAR = array( 'dashicons', 'admin-bar', 'elementor-icons', 'elementor-admin-bar' );

	public static function boot(): void {
		add_filter( 'print_scripts_array', array( self::class, 'scripts' ), 99999 );
		add_filter( 'print_styles_array', array( self::class, 'styles' ), 99999 );
	}

	/** The saved rules text. Sites saved before this had its own option keep what the Elementor tab stored. */
	public static function text(): string {
		$saved = get_option( self::OPTION, null );
		if ( is_string( $saved ) ) {
			return $saved; }
		$legacy = get_option( Settings::OPTION, array() );
		return is_array( $legacy ) && is_string( $legacy['unload'] ?? null ) ? $legacy['unload'] : '';
	}

	/** One handle per line, optionally `@front` or `@/path/`. Returns the cleaned text. */
	public static function normalize( string $text ): string {
		$lines = array();
		foreach ( array_slice( preg_split( '/\R/', $text ), 0, 200 ) as $line ) {
			if ( preg_match( '~^\s*([A-Za-z0-9_.-]{1,100})\s*(?:@\s*(front|/[A-Za-z0-9_\-./]{0,200}))?\s*$~', $line, $m ) && ! in_array( $m[1], self::PROTECTED, true ) ) {
				$lines[ $m[1] . '|' . ( $m[2] ?? '' ) ] = $m[1] . ( isset( $m[2] ) && '' !== $m[2] ? ' @' . $m[2] : '' ); }
		}
		return implode( "\n", array_values( $lines ) );
	}

	/** @return array<string,string[]> handle => scopes ('' = everywhere) */
	public static function rules( ?string $text = null ): array {
		$rules = array();
		foreach ( preg_split( '/\R/', null === $text ? self::text() : $text ) as $line ) {
			if ( preg_match( '~^\s*([A-Za-z0-9_.-]{1,100})\s*(?:@\s*(front|/\S*))?\s*$~', $line, $m ) ) {
				$rules[ $m[1] ][] = $m[2] ?? ''; }
		}
		return $rules;
	}

	/** Whether this request is one the rules apply to (not the editor, the preview or the admin). */
	private static function applies(): bool {
		if ( is_admin() || wp_doing_ajax() || is_customize_preview() || isset( $_GET['elementor-preview'] ) || isset( $_GET['preview'] ) || isset( $_GET['baza_helper_raw'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads whether this is a preview.
			return false; }
		if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->preview ) && \Elementor\Plugin::$instance->preview->is_preview_mode() ) {
			return false; }
		return true;
	}

	public static function matches( array $scopes ): bool {
		$path = (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/', PHP_URL_PATH );
		foreach ( $scopes as $scope ) {
			if ( '' === $scope || ( 'front' === $scope && is_front_page() ) || ( '/' === ( $scope[0] ?? '' ) && 0 === strpos( $path, $scope ) ) ) {
				return true; }
		}
		return false;
	}

	/** @param mixed $todo Handles WordPress is about to print. */
	private static function strip( $todo, \WP_Dependencies $deps ) {
		if ( ! is_array( $todo ) || ! $todo || ! self::applies() ) {
			return $todo; }
		$rules = self::rules();
		if ( ! $rules ) {
			return $todo; }
		$out = array();
		foreach ( $todo as $handle ) {
			if ( isset( $rules[ $handle ] ) && ! in_array( $handle, self::PROTECTED, true ) && ! ( in_array( $handle, self::TOOLBAR, true ) && is_admin_bar_showing() ) && self::matches( $rules[ $handle ] ) ) {
				// Marked as printed, so nothing asks for it again (and its inline data is not printed either).
				$deps->done[] = $handle;
				continue; }
			$out[] = $handle;
		}
		return $out;
	}

	/** @param mixed $todo Handles. */
	public static function scripts( $todo ) {
		return self::strip( $todo, wp_scripts() );
	}

	/** @param mixed $todo Handles. */
	public static function styles( $todo ) {
		return self::strip( $todo, wp_styles() );
	}
}

/** What the admin tab shows. */
final class Report {

	/**
	 * Fetches the home page the way a visitor gets it (merging off, so the original handles show) and lists every stylesheet and script
	 * with the plugin or theme it comes from and the size of its file.
	 *
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function scan( string $url = '' ) {
		$response = wp_remote_get(
			add_query_arg( 'baza_helper_raw', '1', '' !== $url ? $url : home_url( '/' ) ),
			array(
				'timeout'     => 25,
				'redirection' => 3,
				'sslverify'   => (bool) apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own loopback filter.
				'cookies'     => array(),
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return new \WP_Error( 'scan_failed', '' !== $url ? __( 'The page could not be fetched from here.', 'baza-helper' ) : __( 'The home page could not be fetched from here.', 'baza-helper' ) );
		}
		return self::parse( (string) wp_remote_retrieve_body( $response ) );
	}

	/** @return array<string,mixed> */
	public static function parse( string $html ): array {
		$items = array();
		$tags  = new \WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag() ) {
			$name = $tags->get_tag();
			if ( 'LINK' === $name && false !== stripos( (string) $tags->get_attribute( 'rel' ), 'stylesheet' ) ) {
				$url = (string) $tags->get_attribute( 'href' );
				$id  = (string) $tags->get_attribute( 'id' );
				$kind = 'css';
			} elseif ( 'SCRIPT' === $name && is_string( $tags->get_attribute( 'src' ) ) ) {
				$url = (string) $tags->get_attribute( 'src' );
				$id  = (string) $tags->get_attribute( 'id' );
				$kind = 'js';
			} else {
				continue; }
			$handle = preg_match( '/^(.+)-(?:css|js)$/', $id, $m ) ? $m[1] : '';
			$items[] = array(
				'kind'   => $kind,
				'handle' => $handle,
				'url'    => $url,
			);
		}
		$groups = array();
		foreach ( $items as $item ) {
			$group = self::group( $item['url'] );
			$key   = $group['key'];
			$groups[ $key ] = $groups[ $key ] ?? array(
				'key'   => $key,
				'label' => $group['label'],
				'type'  => $group['type'],
				'items' => array(),
				'bytes' => 0,
			);
			$bytes                        = self::bytes( $item['url'] );
			$groups[ $key ]['bytes']     += $bytes;
			$groups[ $key ]['items'][]    = array(
				'kind'   => $item['kind'],
				'handle' => $item['handle'],
				'file'   => self::short( $item['url'] ),
				'bytes'  => $bytes,
			);
		}
		uasort( $groups, static fn( $a, $b ) => $b['bytes'] <=> $a['bytes'] );
		return array(
			'groups' => array_values( $groups ),
			'rules'  => array_keys( Unloader::rules() ),
		);
	}

	/** @return array{key:string,label:string,type:string} */
	private static function group( string $url ): array {
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$home = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		if ( '' !== $host && $host !== $home ) {
			return array( 'key' => 'ext:' . $host, 'label' => $host, 'type' => 'external' ); }
		if ( preg_match( '~/plugins/([^/]+)/~', $path, $m ) ) {
			return array( 'key' => 'plugin:' . $m[1], 'label' => $m[1], 'type' => 'plugin' ); }
		if ( preg_match( '~/themes/([^/]+)/~', $path, $m ) ) {
			return array( 'key' => 'theme:' . $m[1], 'label' => $m[1], 'type' => 'theme' ); }
		if ( false !== strpos( $path, '/baza-helper-cache/' ) ) {
			return array( 'key' => 'baza', 'label' => 'Baza Helper', 'type' => 'plugin' ); }
		if ( false !== strpos( $path, '/wp-includes/' ) ) {
			return array( 'key' => 'core', 'label' => 'WordPress', 'type' => 'core' ); }
		return array( 'key' => 'other', 'label' => __( 'Other', 'baza-helper' ), 'type' => 'other' );
	}

	private static function short( string $url ): string {
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		return preg_replace( '~^.*/(?:plugins|themes)/[^/]+/~', '', $path );
	}

	/** Size of the file on disk (0 for a file outside this site or one that cannot be mapped). */
	private static function bytes( string $url ): int {
		if ( class_exists( '\BazaHelper\Optimization\Combine' ) ) {
			$file = \BazaHelper\Optimization\Combine::file( $url );
			if ( '' !== $file ) {
				return (int) filesize( $file ); }
		}
		return 0;
	}

	/**
	 * The list of what Baza Helper does for Elementor, with the state of each.
	 *
	 * @return array<int,array{state:string,title:string,text:string,tab:string}> state: on | off | note
	 */
	public static function status(): array {
		$set  = Settings::get();
		$opt  = class_exists( '\BazaHelper\Optimization\Config' ) ? \BazaHelper\Optimization\Config::get() : array();
		$img  = class_exists( '\BazaHelper\ImageFormats\Config' ) ? \BazaHelper\ImageFormats\Config::get() : array();
		$rows = array();
		$row  = static function ( bool $on, string $title, string $text, string $tab = '' ) use ( &$rows ): void {
			$rows[] = array( 'state' => $on ? 'on' : 'off', 'title' => $title, 'text' => $text, 'tab' => $tab );
		};
		$slide_title        = __( 'WebP for slideshow backgrounds', 'baza-helper' );
		$slide_off          = __( 'Turn on the image manager and "rewrite CSS backgrounds" in WebP.', 'baza-helper' );
		$slide_preload_text = __( 'One preload (WebP) with high priority, so the first picture is requested while the head is read.', 'baza-helper' );
		$converted = ! empty( $img['enabled'] ) && ! empty( $img['rewrite_css'] );
		$row( $converted, $slide_title, $converted ? __( 'Elementor builds the slides in the browser; a style rule printed in the head makes the browser fetch the converted copy, never the original JPG.', 'baza-helper' ) : $slide_off, 'image-formats' );
		$row( $converted && $set['slide_preload'], __( 'First slide preloaded', 'baza-helper' ), $slide_preload_text );
		$row( $converted && $set['slide_hold'], __( 'Later slides wait for the first', 'baza-helper' ), __( 'Slides after the first are fetched once the first one has arrived, so they do not compete with it.', 'baza-helper' ) );
		$row( $converted && $set['slide_instant'], __( 'No fade-in of the first slide', 'baza-helper' ), __( 'The first slide appears at once instead of fading in over the slider\'s transition time, which would delay the largest-paint measurement.', 'baza-helper' ) );
		$row( $set['slide_mobile'], __( 'Static background on phones', 'baza-helper' ), __( 'On screens up to 767 px wide only the first background is built: no slider, no automatic change, the later pictures are never requested.', 'baza-helper' ) );
		$critical = strlen( (string) ( $opt['critical_css'] ?? '' ) );
		$deferred = count( array_filter( preg_split( '/\R/', (string) ( $opt['defer_css_handles'] ?? '' ) ) ) );
		$row( $critical > 0 && $deferred > 0, __( 'Critical CSS and non-blocking stylesheets', 'baza-helper' ), $critical > 0 ? sprintf( /* translators: 1: size in KB, 2: number of stylesheets. */ __( 'Critical CSS %1$s KB; %2$d stylesheets load after the first screen.', 'baza-helper' ), baza_helper_number( $critical / 1024, 1 ), $deferred ) : __( 'Not generated yet: Cache & Optimization > Critical CSS > Generate automatically (tick the box to load the stylesheets later).', 'baza-helper' ), 'optimization' );
		$row( ! empty( $opt['combine_css'] ) || ! empty( $opt['combine_js'] ), __( 'Merged files', 'baza-helper' ), __( 'Local stylesheets / scripts that load one after another become one file each (opt-in, in Cache & Optimization).', 'baza-helper' ), 'optimization' );
		$bc = class_exists( '\BazaHelper\Optimization\BrowserCache' ) ? \BazaHelper\Optimization\BrowserCache::status() : array( 'active' => false );
		$row( ! empty( $bc['active'] ), __( 'Browser cache for static files', 'baza-helper' ), __( 'Images, fonts, CSS and JS get a long lifetime (the rules in .htaccess, or the lines for Nginx).', 'baza-helper' ), 'optimization' );
		$fonts = class_exists( '\BazaHelper\GoogleFonts\Settings' ) ? \BazaHelper\GoogleFonts\Settings::get() : array( 'fonts_swap' => 0, 'fonts_preconnect' => 0, 'fonts_weights' => '' );
		$row( (bool) ( $fonts['fonts_swap'] || $fonts['fonts_preconnect'] || '' !== $fonts['fonts_weights'] ), __( 'Google Fonts', 'baza-helper' ), __( 'display=swap, an early connection to Google, and optionally only the weights you list (for every theme and builder, set in the Google Fonts tab).', 'baza-helper' ), 'fonts' );
		$count = count( Unloader::rules() );
		$row( $count > 0, __( 'Scripts and styles left out', 'baza-helper' ), $count > 0 ? sprintf( /* translators: %d: number of rules. */ _n( '%d rule.', '%d rules.', $count, 'baza-helper' ), $count ) : __( 'Nothing is left out yet: scan the home page in the Scripts and styles tab and pick what the page does not need.', 'baza-helper' ), 'unload' );
		return $rows;
	}

	/**
	 * Elementor's own switches that matter for speed, read from its options (never changed here).
	 *
	 * @return array<int,array{on:bool,title:string,where:string}>
	 */
	public static function elementor_switches(): array {
		$active = static function ( string $experiment ): bool {
			$value = get_option( 'elementor_experiment-' . $experiment, 'default' );
			return 'active' === $value;
		};
		return array(
			array( 'on' => $active( 'e_font_icon_svg' ), 'title' => __( 'Inline SVG icons instead of the Font Awesome / eicons font files', 'baza-helper' ), 'where' => 'Elementor > Settings > Features' ),
			array( 'on' => $active( 'e_optimized_css_loading' ), 'title' => __( 'Optimized CSS loading (only the widgets\' styles that the page uses)', 'baza-helper' ), 'where' => 'Elementor > Settings > Features' ),
			array( 'on' => $active( 'e_optimized_markup' ), 'title' => __( 'Optimized markup (fewer wrapper elements)', 'baza-helper' ), 'where' => 'Elementor > Settings > Features' ),
			array( 'on' => $active( 'e_lazyload' ), 'title' => __( 'Lazy-load of background images below the first screen', 'baza-helper' ), 'where' => 'Elementor > Settings > Features' ),
			array( 'on' => 'inline' === get_option( 'elementor_css_print_method', 'external' ) || 'internal' === get_option( 'elementor_css_print_method', 'external' ), 'title' => __( 'Per-page CSS printed in the page ("Internal embedding") - one request fewer', 'baza-helper' ), 'where' => 'Elementor > Settings > Advanced > CSS Print Method' ),
		);
	}
}

require_once __DIR__ . '/feature-list-alt.php';
if ( \BazaHelper\Modules::enabled( 'elementor' ) ) {
	FeatureListAlt::boot();
}
Settings::boot();

// Header, footer and template import: only where Elementor is. Asked once the plugins are loaded (this plugin is loaded before Elementor).
add_action(
	'plugins_loaded',
	static function (): void {
		if ( Settings::available() && \BazaHelper\Modules::enabled( 'elementor' ) ) {
			require_once __DIR__ . '/templates.php';
			Templates::boot();
			require_once __DIR__ . '/first-screen.php';
			FirstScreen::boot();
		}
	},
	30
);
