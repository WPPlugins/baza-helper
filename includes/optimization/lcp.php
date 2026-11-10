<?php
namespace BazaHelper\Optimization;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * The largest picture of a page, found by the visitor's browser and preloaded for the next ones.
 *
 * The server cannot know which file the browser will paint as the largest element: it can be an <img>, a CSS background of a
 * section or a slide, a picture in a widget, a poster. The browser knows exactly (Largest Contentful Paint entry, with the
 * address it really loaded). A tiny script reports that address; when two visits agree, the page gets
 * <link rel="preload" as="image" fetchpriority="high"> in its head, so the request starts from the HTML and not after the CSS.
 * Phones and larger screens are learned separately (the picture often differs) and the link carries a media condition.
 *
 * When the largest element is text, the same report carries the font it is set in (family, weight, style from the computed style);
 * that is matched with the @font-face rules of the stored Critical CSS and the font file gets a preload. A font is never preloaded
 * on a guess: only one that two visits proved the LCP text needs (see Performance::auto_font_preloads()).
 */
final class Lcp {
	public const STORE  = 'baza_helper_lcp';
	public const ACTION = 'baza_helper_lcp';
	private const MAX   = 300;
	private const NEED  = 2;
	private const PHONE = '(max-width:767px)';
	private const WIDE  = '(min-width:768px)';

	public static function boot(): void {
		add_action( 'wp_head', array( self::class, 'head' ), 1 );
		add_action( 'wp_footer', array( self::class, 'script' ), 99 );
		add_action( 'wp_ajax_nopriv_' . self::ACTION, array( self::class, 'ajax' ) );
		add_action( 'wp_ajax_' . self::ACTION, array( self::class, 'ajax' ) );
		add_action(
			'save_post',
			static function ( $id ): void {
				if ( ! wp_is_post_revision( $id ) && ! wp_is_post_autosave( $id ) ) {
					$link  = (string) get_permalink( $id );
					$query = (string) wp_parse_url( $link, PHP_URL_QUERY );
					self::forget( (string) wp_parse_url( $link, PHP_URL_PATH ) . ( '' !== $query ? '?' . $query : '' ) ); }
			}
		);
		add_action( 'baza_helper_image_formats_updated', array( self::class, 'forget_all' ) );
	}

	public static function enabled(): bool {
		return ! empty( Config::get()['lcp_preload'] );
	}

	/** The path of the page being served ('' when it should not take part: other query strings, admin, previews, search, 404). Plain permalinks (?page_id=N, ?p=N) take part. */
	private static function page_path(): string {
		if ( is_admin() || is_user_logged_in() || is_404() || is_search() || is_feed() || is_preview() || is_customize_preview() || is_embed() ) {
			return ''; }
		$uri  = \BazaHelper\Request::uri( '/' );
		$path = self::clean_path( $uri );
		// Only an address the server can name again: the home page, or the permalink of the page being shown. A path a plugin
		// serves under a page (an account's /login/, /register/ ...) is not one, so the report would be refused with a 400
		// (and printed in every visitor's console) - such a page takes no part.
		if ( '' !== $path && ! self::is_own_address( $path ) ) {
			return ''; }
		return $path;
	}

	/** The path is the home page's or the permalink of the queried page/post - not a virtual sub-path of it. */
	private static function is_own_address( string $path ): bool {
		$bare = untrailingslashit( strtok( $path, '?' ) );
		if ( is_front_page() && untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) ) === $bare ) {
			return true; }
		$id = is_singular() ? (int) get_queried_object_id() : 0;
		if ( ! $id ) {
			return false; }
		$link = (string) get_permalink( $id );
		if ( false !== strpos( $path, '?' ) ) {
			return true; // Plain permalinks (?page_id=N): the query string is the address, and is checked by clean_path().
		}
		return untrailingslashit( (string) wp_parse_url( $link, PHP_URL_PATH ) ) === $bare;
	}

	private static function clean_path( string $path ): string {
		$path = rawurldecode( $path );
		return strlen( $path ) <= 512 && preg_match( '#^/[A-Za-z0-9_./%~-]*(\?(?:page_id|p)=\d{1,10})?$#D', $path ) && false === strpos( $path, '..' ) ? $path : '';
	}

	private static function key( string $path ): string {
		return substr( md5( strtolower( untrailingslashit( $path ) ) ), 0, 16 );
	}

	private static function store(): array {
		$store = get_option( self::STORE, array() );
		return is_array( $store ) ? $store : array();
	}

	/** An address the plugin accepts: this site or its uploads folder, an image file, short and clean. */
	private static function image_url( string $url ): string {
		$url   = esc_url_raw( $url, array( 'http', 'https' ) );
		$parts = wp_parse_url( $url );
		if ( '' === $url || strlen( $url ) > 1000 || ! is_array( $parts ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || empty( $parts['host'] ) || ! preg_match( '/\.(jpe?g|png|webp|avif|gif|svg)$/i', (string) ( $parts['path'] ?? '' ) ) ) {
			return ''; }
		$hosts = array( strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ), strtolower( (string) wp_parse_url( wp_get_upload_dir()['baseurl'], PHP_URL_HOST ) ) );
		return in_array( strtolower( $parts['host'] ), $hosts, true ) ? $url : '';
	}

	/** The file behind an address in the uploads folder is gone: no preload for it. */
	private static function file_gone( string $url ): bool {
		$uploads = wp_get_upload_dir();
		$base    = trailingslashit( $uploads['baseurl'] );
		if ( 0 !== strpos( $url, $base ) ) {
			return false; }
		$relative = rawurldecode( (string) strtok( substr( $url, strlen( $base ) ), '?' ) );
		return false !== strpos( $relative, '..' ) || ! is_file( trailingslashit( $uploads['basedir'] ) . $relative );
	}

	public static function head(): void {
		if ( ! self::enabled() ) {
			return; }
		$path = self::page_path();
		if ( '' === $path ) {
			return; }
		$entry = self::store()[ self::key( $path ) ] ?? array();
		$phone = (string) ( $entry['m']['u'] ?? '' );
		$wide  = (string) ( $entry['d']['u'] ?? '' );
		if ( '' !== $phone && $phone === $wide ) {
			self::link( $phone, '' );
			return; }
		if ( '' !== $phone ) {
			self::link( $phone, self::PHONE ); }
		if ( '' !== $wide ) {
			self::link( $wide, self::WIDE ); }
	}

	/** The picture(s) learned as the largest of the page being served: the paths of the files that get a preload, to keep them out of lazy loading. */
	public static function known_paths(): array {
		if ( ! self::enabled() || ! Config::get()['protect_lcp'] ) {
			return array(); }
		$path = self::page_path();
		if ( '' === $path ) {
			return array(); }
		$entry = self::store()[ self::key( $path ) ] ?? array();
		$out   = array();
		foreach ( array( 'm', 'd' ) as $slot ) {
			$url = (string) ( $entry[ $slot ]['u'] ?? '' );
			if ( '' !== $url ) {
				$out[] = (string) wp_parse_url( $url, PHP_URL_PATH ); }
		}
		return array_values( array_unique( array_filter( $out ) ) );
	}

	/** The @font-face rules the plugin can match a reported font against: those of the stored Critical CSS. */
	private static function faces(): array {
		static $faces = null;
		$css = (string) Config::get()['critical_css'];
		if ( null === $faces || ( $faces['css'] ?? '' ) !== $css ) {
			$faces = array(
				'css'   => $css,
				'faces' => '' === $css ? array() : Performance::font_faces( $css, home_url( '/' ) ),
			);
		}
		return $faces['faces'];
	}

	/** First number of a font-weight value: "400", "bold", "300 700" (a range gives its two ends). */
	private static function weights( string $weight ): array {
		$weight = strtolower( trim( $weight ) );
		if ( 'normal' === $weight ) {
			return array( 400, 400 ); }
		if ( 'bold' === $weight ) {
			return array( 700, 700 ); }
		if ( preg_match( '/^(\d{1,4})(?:\s+(\d{1,4}))?$/', $weight, $m ) ) {
			return array( (int) $m[1], (int) ( $m[2] ?? $m[1] ) ); }
		return array( 400, 400 );
	}

	/**
	 * The @font-face a browser really used for a text: the first family of the CSS font-family list that has a face here, then the face
	 * of the style asked for whose weight range holds the weight, or lies nearest to it. null when the font is not one of the site's own.
	 */
	private static function face_for( string $family_list, string $weight, string $style ): ?array {
		$faces = self::faces();
		if ( ! $faces ) {
			return null; }
		$style = false !== strpos( $style, 'italic' ) || false !== strpos( $style, 'oblique' ) ? 'italic' : 'normal';
		$want  = self::weights( $weight )[0];
		foreach ( explode( ',', $family_list ) as $family ) {
			$family = strtolower( trim( $family, " \t\r\n\"'" ) );
			$best   = null;
			$gap    = PHP_INT_MAX;
			foreach ( $faces as $face ) {
				if ( '' === $family || $face['family'] !== $family ) {
					continue; }
				$face_style = false !== strpos( $face['style'], 'italic' ) || false !== strpos( $face['style'], 'oblique' ) ? 'italic' : 'normal';
				if ( $face_style !== $style ) {
					continue; }
				list( $low, $high ) = self::weights( $face['weight'] );
				$distance           = $want < $low ? $low - $want : ( $want > $high ? $want - $high : 0 );
				if ( $distance < $gap ) {
					$gap  = $distance;
					$best = $face; }
			}
			if ( $best ) {
				return $best; }
		}
		return null;
	}

	private static function face_key( array $face ): string {
		return $face['family'] . '|' . $face['weight'] . '|' . $face['style'];
	}

	/**
	 * The fonts that two visits reported as the ones the LCP text of the page being served is set in: url and the media condition
	 * (phones and larger screens are learned separately; one font for both gets no condition).
	 *
	 * @return array<int, array{url:string,media:string}>
	 */
	public static function fonts(): array {
		if ( ! self::enabled() ) {
			return array(); }
		$path = self::page_path();
		if ( '' === $path ) {
			return array(); }
		$entry = self::store()[ self::key( $path ) ] ?? array();
		$found = array();
		foreach ( array( 'm' => self::PHONE, 'd' => self::WIDE ) as $slot => $media ) {
			$key = (string) ( $entry[ $slot ]['f'] ?? '' );
			foreach ( self::faces() as $face ) {
				if ( '' !== $key && self::face_key( $face ) === $key ) {
					$found[ $slot ] = $face['url'];
					break; }
			}
		}
		if ( isset( $found['m'], $found['d'] ) && $found['m'] === $found['d'] ) {
			return array( array( 'url' => $found['d'], 'media' => '' ) );
		}
		$out = array();
		foreach ( array( 'm' => self::PHONE, 'd' => self::WIDE ) as $slot => $media ) {
			if ( isset( $found[ $slot ] ) ) {
				$out[] = array( 'url' => $found[ $slot ], 'media' => $media ); }
		}
		return $out;
	}

	/** A reported font as [resolved face key, raw report], or null when it is not a font of the site. */
	private static function font_report( string $family, string $weight, string $style ): ?array {
		$family = substr( $family, 0, 300 );
		if ( '' === $family || ! preg_match( '/^(?:\d{1,4}|normal|bold)$/', $weight ) || ! preg_match( '/^(?:normal|italic|oblique)(?: [-+0-9a-z.]+)?$/', $style ) ) {
			return null; }
		$face = self::face_for( $family, $weight, $style );
		return $face ? array( self::face_key( $face ), $family . '|' . $weight . '|' . $style ) : null;
	}

	private static function link( string $url, string $media ): void {
		$url = self::image_url( $url );
		if ( '' === $url || self::file_gone( $url ) ) {
			return; }
		$types = array(
			'avif' => 'image/avif',
			'webp' => 'image/webp',
		);
		$type  = $types[ strtolower( pathinfo( (string) wp_parse_url( $url, PHP_URL_PATH ), PATHINFO_EXTENSION ) ) ] ?? '';
		echo '<link rel="preload" as="image" href="' . esc_url( $url ) . '"' . ( $type ? ' type="' . esc_attr( $type ) . '"' : '' ) . ( $media ? ' media="' . esc_attr( $media ) . '"' : '' ) . ' fetchpriority="high" data-baza-helper-lcp>' . "\n";
	}

	/** The reporting script: one beacon per visit, only when the largest picture is not already the preloaded one. */
	public static function script(): void {
		if ( ! self::enabled() ) {
			return; }
		$path = self::page_path();
		if ( '' === $path ) {
			return; }
		$entry = self::store()[ self::key( $path ) ] ?? array();
		$cfg   = array(
			'url'   => admin_url( 'admin-ajax.php' ),
			'action'  => self::ACTION,
			'page'  => $path,
			'known' => array(
				'm' => (string) ( $entry['m']['u'] ?? '' ),
				'd' => (string) ( $entry['d']['u'] ?? '' ),
			),
			'font'  => array(
				'm' => (string) ( $entry['m']['r'] ?? '' ),
				'd' => (string) ( $entry['d']['r'] ?? '' ),
			),
		);
		wp_print_inline_script_tag( '(function(c){if(!window.PerformanceObserver||!navigator.sendBeacon||document.visibilityState==="hidden")return;var last=null,done=false,hidden=false;try{new PerformanceObserver(function(l){var e=l.getEntries();last=e[e.length-1]}).observe({type:"largest-contentful-paint",buffered:true})}catch(x){return}function send(){if(done||hidden||!last)return;done=true;var u=last.url||"",m=matchMedia("(max-width:767px)").matches?"m":"d",f=new URLSearchParams(),r="";if(u.indexOf("http")===0){if(c.known[m]===u)return;f.set("url",u)}else{var el=last.element;if(!el||el.nodeType!==1||!window.getComputedStyle)return;var s=getComputedStyle(el);r=s.fontFamily+"|"+s.fontWeight+"|"+s.fontStyle;if(c.font[m]===r)return;f.set("family",s.fontFamily);f.set("weight",s.fontWeight);f.set("fstyle",s.fontStyle)}f.set("action",c.action);f.set("page",c.page);f.set("device",m);navigator.sendBeacon(c.url,f)}addEventListener("visibilitychange",function(){if(document.visibilityState==="hidden"){send()}});addEventListener("pagehide",send);addEventListener("load",function(){setTimeout(send,3500)})})(' . wp_json_encode( $cfg ) . ');', array( 'id' => 'baza-helper-lcp' ) );
	}

	/** Receives a report. Anyone can send one, so it is checked: a real public page of this site, an image of this site, two agreeing visits. */
	public static function ajax(): void {
		if ( ! self::enabled() ) {
			wp_send_json_error( null, 403 ); }
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- A public beacon from cached pages cannot carry a nonce; every value is validated below and nothing is stored before two visits agree.
		$path   = self::clean_path( isset( $_POST['page'] ) ? sanitize_text_field( wp_unslash( $_POST['page'] ) ) : '' );
		$url    = self::image_url( isset( $_POST['url'] ) ? sanitize_text_field( wp_unslash( $_POST['url'] ) ) : '' );
		$device = isset( $_POST['device'] ) && 'm' === $_POST['device'] ? 'm' : 'd';
		$font   = '' === $url ? self::font_report(
			isset( $_POST['family'] ) ? sanitize_text_field( wp_unslash( $_POST['family'] ) ) : '',
			isset( $_POST['weight'] ) ? sanitize_text_field( wp_unslash( $_POST['weight'] ) ) : '',
			isset( $_POST['fstyle'] ) ? sanitize_text_field( wp_unslash( $_POST['fstyle'] ) ) : ''
		) : null;
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( '' === $path || ( '' === $url && null === $font ) || ! self::public_page( $path ) ) {
			wp_send_json_error( null, 400 ); }
		$ip   = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$gate = 'baza_helper_lcp_' . md5( $ip );
		$hits = (int) get_transient( $gate );
		if ( $hits >= 40 ) {
			wp_send_json_error( null, 429 ); }
		set_transient( $gate, $hits + 1, 10 * MINUTE_IN_SECONDS );

		$store = self::store();
		$key   = self::key( $path );
		$entry = $store[ $key ] ?? array( 'p' => $path );
		$slot  = $entry[ $device ] ?? array();
		$new   = false;
		if ( null !== $font ) {
			// Text is the largest element: two agreeing visits make its font the one to preload, and a picture learned before no longer applies.
			if ( ( $slot['f'] ?? '' ) === $font[0] ) {
				$slot['fc'] = '';
				$slot['fn'] = 0;
				$slot['r']  = $font[1]; } else {
				$slot['fn'] = ( ( $slot['fc'] ?? '' ) === $font[0] ) ? (int) ( $slot['fn'] ?? 0 ) + 1 : 1;
				$slot['fc'] = $font[0];
				if ( $slot['fn'] >= self::NEED ) {
					$slot['f'] = $font[0];
					$slot['r'] = $font[1];
					$slot['fc'] = '';
					$slot['fn'] = 0;
					unset( $slot['u'], $slot['c'], $slot['n'] );
					$new = true; }
			}
		} elseif ( ( $slot['u'] ?? '' ) === $url ) {
			$slot['c'] = '';
			$slot['n'] = 0; } else {
			$slot['n'] = ( ( $slot['c'] ?? '' ) === $url ) ? (int) ( $slot['n'] ?? 0 ) + 1 : 1;
			$slot['c'] = $url;
			// A converted WebP/AVIF copy made by this plugin is the file the page's own rule chose (image-set()): one report is enough.
			if ( $slot['n'] >= ( self::generated( $url ) ? 1 : self::NEED ) ) {
				$slot['u'] = $url;
				$slot['c'] = '';
				$slot['n'] = 0;
				unset( $slot['f'], $slot['fc'], $slot['fn'], $slot['r'] );
				$new       = true; }
		}
		$entry[ $device ] = $slot;
		$entry['t']       = time();
		unset( $store[ $key ] );
		$store[ $key ] = $entry;
		$store         = array_slice( $store, -self::MAX, null, true );
		update_option( self::STORE, $store, false );
		if ( $new ) {
			self::purge(); }
		wp_send_json_success();
	}

	/** The address is a copy made by the image formats tool. */
	private static function generated( string $url ): bool {
		return class_exists( '\BazaHelper\ImageFormats\Paths' ) && 0 === strpos( $url, \BazaHelper\ImageFormats\Paths::url() . '/images/' );
	}

	private static function public_page( string $path ): bool {
		$home = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		if ( untrailingslashit( $path ) === untrailingslashit( $home ) ) {
			return true; }
		$id   = url_to_postid( home_url( $path ) );
		$post = $id ? get_post( $id ) : null;
		return $post && is_post_publicly_viewable( $post ) && '' === $post->post_password;
	}

	private static function purge(): void {
		if ( class_exists( '\BazaHelper\ImageFormats\Manager' ) ) {
			\BazaHelper\ImageFormats\Manager::purge_page_caches();
		} else {
			Storage::purge(); }
	}

	/** A page was saved: its largest picture may be another one now. */
	public static function forget( string $path ): void {
		$store = self::store();
		$key   = self::key( $path );
		if ( '' !== $path && isset( $store[ $key ] ) ) {
			unset( $store[ $key ] );
			update_option( self::STORE, $store, false ); }
	}

	public static function forget_all(): void {
		delete_option( self::STORE );
	}
}
