<?php
/**
 * Google Fonts: the links of the finished page are cut to the weights you allow, get display=swap and an early connection.
 *
 * Works for any theme, builder or plugin that prints a Google Fonts stylesheet (Elementor, Divi, Bricks, block themes, a theme's own
 * wp_enqueue_style ...), because it reads the finished page, not a builder's settings. Nothing is added to what the page asks for.
 *
 * @package BazaHelper
 */

namespace BazaHelper\GoogleFonts;

defined( 'ABSPATH' ) || exit;

final class Settings {

	public const OPTION = 'baza_helper_fonts';

	/** @return array<string,mixed> */
	public static function defaults(): array {
		return array(
			'fonts_swap'       => 1,
			'fonts_preconnect' => 1,
			'fonts_weights'    => '400,600,700',
			'fonts_allowed'    => '',
			'fonts_used_only'  => 0,
			'fonts_local'      => 0,
		);
	}

	/** The saved values; a site that set them in the Elementor tab (where they lived first) keeps them. @return array<string,mixed> */
	public static function get(): array {
		$saved = get_option( self::OPTION, null );
		if ( ! is_array( $saved ) ) {
			$saved = array();
			$old   = get_option( 'baza_helper_elementor', array() );
			if ( is_array( $old ) ) {
				foreach ( array_keys( self::defaults() ) as $key ) {
					if ( array_key_exists( $key, $old ) ) {
						$saved[ $key ] = $old[ $key ]; }
				}
			}
		}
		return array_merge( self::defaults(), $saved );
	}

	/**
	 * @param mixed $input Posted values.
	 * @return array<string,mixed>
	 */
	public static function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$out   = array();
		foreach ( array( 'fonts_swap', 'fonts_preconnect', 'fonts_used_only', 'fonts_local' ) as $key ) {
			$out[ $key ] = empty( $input[ $key ] ) ? 0 : 1; }
		$out['fonts_weights'] = Fonts::normalize_weights( is_string( $input['fonts_weights'] ?? null ) ? $input['fonts_weights'] : '' );
		$out['fonts_allowed'] = Fonts::normalize_allowed( isset( $input['fonts_allowed'] ) && is_string( $input['fonts_allowed'] ) ? $input['fonts_allowed'] : '' );
		return $out;
	}

	public static function boot(): void {
		add_action( 'wp_ajax_baza_helper_fonts_save', array( self::class, 'ajax_save' ) );
		add_action( 'wp_ajax_baza_helper_fonts_check', array( self::class, 'ajax_check' ) );
		Fonts::boot();
	}

	private static function authorize(): void {
		if ( ! \BazaHelper\Access::can() ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'baza-helper' ) ), 403 );
		}
		check_ajax_referer( 'baza_helper_settings_save', 'nonce' );
	}

	public static function ajax_save(): void {
		self::authorize();
		$posted = \BazaHelper\Request::post_array( 'baza_helper_fonts' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- authorize() checks the nonce; sanitize() cleans the values.
		$clean  = self::sanitize( $posted );
		update_option( self::OPTION, $clean, true );
		$typed    = is_array( $posted ) && isset( $posted['fonts_allowed'] ) && is_string( $posted['fonts_allowed'] ) ? $posted['fonts_allowed'] : '';
		$allowed  = Fonts::parse_allowed( $typed );
		$rejected = $allowed['rejected'];
		Fonts::clear_warnings();
		// Pages saved with the old links would keep printing them.
		if ( class_exists( '\BazaHelper\Optimization\Rebuild' ) ) {
			\BazaHelper\Optimization\Rebuild::run( 'fonts' );
		} elseif ( class_exists( '\BazaHelper\ImageFormats\Manager' ) ) {
			\BazaHelper\ImageFormats\Manager::purge_page_caches(); }
		$message = __( 'Settings saved.', 'baza-helper' );
		if ( $rejected ) {
			/* translators: %s: family names that were skipped. */
			$message .= ' ' . sprintf( __( 'Not a family name, skipped: %s', 'baza-helper' ), implode( ', ', $rejected ) ); }
		wp_send_json_success(
			array(
				'message'  => $message,
				'rejected' => $rejected,
			)
		);
	}

	/** The Google Fonts links of the home page as the site prints them, and what each becomes with the form's current (unsaved) values. */
	public static function ajax_check(): void {
		self::authorize();
		$raw      = \BazaHelper\Request::post_array( 'baza_helper_fonts' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- authorize() checks the nonce; sanitize() cleans the values.
		$posted   = self::sanitize( $raw );
		$typed    = is_array( $raw ) && isset( $raw['fonts_allowed'] ) && is_string( $raw['fonts_allowed'] ) ? $raw['fonts_allowed'] : '';
		$allowed  = Fonts::parse_allowed( $typed );
		$settings = array_merge( self::get(), $posted );
		$response = wp_remote_get(
			add_query_arg( 'baza_helper_raw', '1', home_url( '/' ) ),
			array(
				'timeout'     => 25,
				'redirection' => 3,
				'sslverify'   => (bool) apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own loopback filter.
				'cookies'     => array(),
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			wp_send_json_error( array( 'message' => __( 'The home page could not be fetched from here.', 'baza-helper' ) ), 502 ); }
		$html = (string) wp_remote_retrieve_body( $response );
		$usage = 'off';
		if ( ! empty( $settings['fonts_used_only'] ) && '' !== $settings['fonts_weights'] ) {
			$settings['used'] = Fonts::usage( $html );
			$usage            = $settings['used'] ? 'read' : 'uncertain'; }
		$rows = array();
		$seen = array();
		if ( preg_match_all( '~<link\b[^>]*>~i', $html, $links ) ) {
			foreach ( $links[0] as $link ) {
				$tag = new \WP_HTML_Tag_Processor( $link );
				$href = $tag->next_tag( 'LINK' ) ? $tag->get_attribute( 'href' ) : null;
				if ( is_string( $href ) && Fonts::is_google_css( $href ) && empty( $seen[ $href ] ) ) {
					$seen[ $href ] = true;
					$rows[]        = Fonts::report( $href, $settings ); }
			}
		}
		wp_send_json_success(
			array(
				'links'    => $rows,
				'usage'    => $usage,
				'rejected' => $allowed['rejected'],
				'warnings' => Fonts::warnings(),
			)
		);
	}

}

/**
 * Google Fonts links in the finished page.
 *
 * A site often asks for every family with every weight and italic of each (Elementor does by default). With a weight list
 * set (`fonts_weights`) the address is cut to the styles on that list; nothing is added, nothing else in the address changes.
 */
final class Fonts {

	private const LOG = 'baza_helper_elementor_fonts_log';

	public static function boot(): void {
		add_action( 'template_redirect', array( self::class, 'start' ), 97 );
		add_action( Local::HOOK, array( Local::class, 'build' ) );
	}

	/** Never in the admin, an editor or a preview; there the original links stay. */
	public static function applies(): bool {
		if ( is_admin() || wp_doing_ajax() || is_feed() || is_customize_preview() || is_preview() ) {
			return false; }
		// Preview and editor requests of the usual page builders, and the tab's own scan (which needs the original links).
		foreach ( array( 'elementor-preview', 'preview', 'baza_helper_raw', 'et_fb', 'bricks', 'fl_builder', 'ct_builder', 'vc_editable', 'brizy-edit', 'siteorigin_panels_live_editor' ) as $key ) {
			if ( isset( $_GET[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads whether this is a preview, an editor or the tab's scan.
				return false; }
		}
		if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->preview ) && \Elementor\Plugin::$instance->preview->is_preview_mode() ) {
			return false; }
		return true;
	}

	public static function start(): void {
		$settings = Settings::get();
		if ( ! self::applies() || ( ! $settings['fonts_swap'] && ! $settings['fonts_preconnect'] && empty( $settings['fonts_local'] ) && '' === $settings['fonts_weights'] && '' === $settings['fonts_allowed'] ) ) {
			return; }
		\BazaHelper\Output::rewrite(
			static function ( string $html ): string {
				return baza_helper_guard_html( array( self::class, 'page' ), $html );
			},
			\BazaHelper\Output::FONTS
		);
	}

	/** Whether an address is a Google Fonts stylesheet (css or css2). Icon fonts (/icon) and other hosts are not. */
	public static function is_google_css( string $url ): bool {
		$parts = wp_parse_url( html_entity_decode( $url, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		return is_array( $parts ) && 'fonts.googleapis.com' === strtolower( (string) ( $parts['host'] ?? '' ) ) && in_array( rtrim( (string) ( $parts['path'] ?? '' ), '/' ), array( '/css', '/css2' ), true );
	}

	/** The finished page: every Google Fonts stylesheet link is rewritten, repeated links are dropped, the connection hints are added once. */
	public static function page( string $html ): string {
		if ( false === stripos( $html, 'fonts.googleapis.com' ) ) {
			return $html; }
		$settings = Settings::get();
		$found    = false;
		$moved    = false;
		$seen     = array();
		if ( ! empty( $settings['fonts_used_only'] ) && '' !== $settings['fonts_weights'] ) {
			$settings['used'] = self::usage( $html ); }
		$html = (string) preg_replace_callback(
			'~<link\b(?:[^>"\']+|"[^"]*"|\'[^\']*\')*>~is',
			static function ( $match ) use ( $settings, &$found, &$seen, &$moved ): string {
				$tag = new \WP_HTML_Tag_Processor( $match[0] );
				if ( ! $tag->next_tag( 'LINK' ) ) {
					return $match[0]; }
				$rel  = strtolower( (string) $tag->get_attribute( 'rel' ) );
				$href = $tag->get_attribute( 'href' );
				// The stylesheet itself, and the preload of it: both must ask for the same (cut) address or the browser fetches twice.
				if ( ! is_string( $href ) || ( false === strpos( $rel, 'stylesheet' ) && ! ( false !== strpos( $rel, 'preload' ) && 'style' === strtolower( (string) $tag->get_attribute( 'as' ) ) ) ) || ! self::is_google_css( $href ) ) {
					return $match[0]; }
				$found = true;
				$notes = array();
				$new   = self::url( $href, $settings, $notes );
				foreach ( $notes as $code ) {
					self::log( $code, $href ); }
				if ( ! empty( $settings['fonts_local'] ) ) {
					$local = Local::address( html_entity_decode( $new, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
					if ( '' !== $local ) {
						$new   = $local;
						$moved = true; }
				}
				// The same address with the same role twice is one connection too many.
				$key = $rel . '|' . $new . '|' . strtolower( (string) $tag->get_attribute( 'media' ) );
				if ( isset( $seen[ $key ] ) ) {
					return ''; }
				$seen[ $key ] = true;
				if ( $new === html_entity_decode( $href, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) && $new === $href ) {
					return $match[0]; }
				$tag->set_attribute( 'href', $new );
				return $tag->get_updated_html();
			},
			$html
		);
		// Every Google Fonts stylesheet now comes from this site: the connection hints to Google (the page's own or a plugin's) are unused ("Preconnect to an unused origin").
		if ( $moved && ! preg_match( '~fonts\.googleapis\.com/css~i', $html ) ) {
			$html = (string) preg_replace_callback(
				'~<link\b(?:[^>"\']+|"[^"]*"|\'[^\']*\')*>~is',
				static function ( $match ): string {
					$tag = new \WP_HTML_Tag_Processor( $match[0] );
					if ( ! $tag->next_tag( 'LINK' ) ) {
						return $match[0]; }
					$rel = strtolower( (string) $tag->get_attribute( 'rel' ) );
					return ( 'preconnect' === $rel || 'dns-prefetch' === $rel ) && '' !== self::font_origin( (string) $tag->get_attribute( 'href' ) ) ? '' : $match[0];
				},
				$html
			); }
		// Connection hints: one per origin, whatever the page (or another plugin) already printed - with or without the trailing slash.
		if ( $settings['fonts_preconnect'] ) {
			$html = self::dedupe_preconnect( $html ); }
		// Fonts that now come from this site need no connection to Google; while a copy is still being made the hints stay.
		if ( $found && $settings['fonts_preconnect'] && ! ( $moved && false === stripos( $html, 'fonts.googleapis.com' ) ) ) {
			$have  = self::preconnect_origins( $html );
			$hints = '';
			if ( empty( $have['https://fonts.googleapis.com'] ) ) {
				$hints .= '<link rel="preconnect" href="https://fonts.googleapis.com">'; }
			if ( empty( $have['https://fonts.gstatic.com'] ) ) {
				$hints .= '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>'; }
			if ( '' !== $hints && false !== stripos( $html, '<head' ) ) {
				$html = (string) preg_replace( '~(<head\b[^>]*>)~i', '$1' . $hints, $html, 1 ); }
		}
		return $html;
	}

	/** The origin a preconnect hint is for, in one form (lower case, no trailing slash), or '' when it is not for Google Fonts. */
	private static function font_origin( string $href ): string {
		$origin = strtolower( rtrim( trim( html_entity_decode( $href, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ), '/' ) );
		return in_array( $origin, array( 'https://fonts.googleapis.com', 'https://fonts.gstatic.com' ), true ) ? $origin : '';
	}

	/** @return array<string,int> the Google Fonts origins that already have a preconnect hint => how many */
	private static function preconnect_origins( string $html ): array {
		$out = array();
		if ( preg_match_all( '~<link\b(?:[^>"\']+|"[^"]*"|\'[^\']*\')*>~is', $html, $links ) ) {
			foreach ( $links[0] as $link ) {
				$tag = new \WP_HTML_Tag_Processor( $link );
				if ( $tag->next_tag( 'LINK' ) && 'preconnect' === strtolower( trim( (string) $tag->get_attribute( 'rel' ) ) ) ) {
					$origin = self::font_origin( (string) $tag->get_attribute( 'href' ) );
					if ( '' !== $origin ) {
						$out[ $origin ] = ( $out[ $origin ] ?? 0 ) + 1; }
				}
			}
		}
		return $out;
	}

	/**
	 * Two preconnect hints for the same Google Fonts origin (one with a trailing slash, one without, or one from the theme and one from
	 * a plugin) cost nothing but are noise: the first one stays, except that a hint with `crossorigin` wins over one without (fonts are
	 * fetched in CORS mode, so only that one is reused).
	 */
	public static function dedupe_preconnect( string $html ): string {
		if ( ! preg_match_all( '~<link\b(?:[^>"\']+|"[^"]*"|\'[^\']*\')*>~is', $html, $links, PREG_OFFSET_CAPTURE ) ) {
			return $html; }
		$best = array();
		$all  = array();
		foreach ( $links[0] as $index => $match ) {
			$tag = new \WP_HTML_Tag_Processor( $match[0] );
			if ( ! $tag->next_tag( 'LINK' ) || 'preconnect' !== strtolower( trim( (string) $tag->get_attribute( 'rel' ) ) ) ) {
				continue; }
			$origin = self::font_origin( (string) $tag->get_attribute( 'href' ) );
			if ( '' === $origin ) {
				continue; }
			$cors            = null !== $tag->get_attribute( 'crossorigin' );
			$all[ $origin ][] = $index;
			if ( ! isset( $best[ $origin ] ) || ( $cors && empty( $best[ $origin ][1] ) ) ) {
				$best[ $origin ] = array( $index, $cors ); }
		}
		$drop = array();
		foreach ( $all as $origin => $indexes ) {
			foreach ( $indexes as $index ) {
				if ( count( $indexes ) > 1 && $index !== $best[ $origin ][0] ) {
					$drop[] = $index; }
			}
		}
		if ( ! $drop ) {
			return $html; }
		rsort( $drop );
		foreach ( $drop as $index ) {
			$html = substr_replace( $html, '', $links[0][ $index ][1], strlen( $links[0][ $index ][0] ) ); }
		return $html;
	}

	/* ---- the allowed families ------------------------------------------------------------------------------------ */

	/**
	 * The "allowed families" text: names separated by commas, semicolons, vertical bars or new lines, optionally in quotes.
	 * A name is letters, digits, spaces and hyphens (what Google Fonts uses), at most 60 characters; at most 30 names; a name
	 * that is not that is returned in `rejected`, and one written twice (in any case) is kept once.
	 *
	 * Written without syntax newer than PHP 5.6, like allowed_map() and filter_families().
	 *
	 * @param string $text As typed.
	 * @return array{names:string[],rejected:string[]}
	 */
	public static function parse_allowed( $text ) {
		$names    = array();
		$rejected = array();
		$seen     = array();
		$pieces   = preg_split( '/[,;|\r\n]+/', (string) $text );
		foreach ( $pieces as $piece ) {
			$name = trim( preg_replace( '/\s+/', ' ', str_replace( '+', ' ', trim( $piece, " \t\"'" ) ) ) );
			if ( '' === $name ) {
				continue; }
			if ( ! preg_match( '/^[A-Za-z0-9][A-Za-z0-9 -]{0,59}$/', $name ) || count( $names ) >= 30 ) {
				$rejected[] = substr( $name, 0, 60 );
				continue; }
			$key = strtolower( $name );
			if ( isset( $seen[ $key ] ) ) {
				continue; }
			$seen[ $key ] = true;
			$names[]      = $name;
		}
		return array(
			'names'    => $names,
			'rejected' => $rejected,
		);
	}

	/** The allowed families as they are saved: one line of names separated by ", ". */
	public static function normalize_allowed( $text ) {
		$parsed = self::parse_allowed( $text );
		return implode( ', ', $parsed['names'] );
	}

	/** Lower-case name => true for the allowed families of a settings array (empty when the filter is off). */
	public static function allowed_map( $settings ) {
		$map = array();
		if ( ! is_array( $settings ) || empty( $settings['fonts_allowed'] ) ) {
			return $map; }
		$parsed = self::parse_allowed( $settings['fonts_allowed'] );
		foreach ( $parsed['names'] as $name ) {
			$map[ strtolower( $name ) ] = true; }
		return $map;
	}

	/**
	 * Whether a family of an address stays under the allowed list. With no list everything stays.
	 *
	 * @param string $name    Family name as read from the address.
	 * @param array  $allowed From allowed_map().
	 */
	public static function name_allowed( $name, $allowed ) {
		if ( ! $allowed ) {
			return true; }
		return isset( $allowed[ strtolower( trim( str_replace( '+', ' ', $name ) ) ) ] );
	}

	/* ---- the weight list ---------------------------------------------------------------------------------------- */

	/**
	 * The weight list as saved: tokens `100`..`900` (step 100) for the upright style and `100italic`..`900italic` for the italic one,
	 * written in any order, with commas, spaces or semicolons. Unknown tokens are dropped; the rest is sorted and not repeated.
	 */
	public static function normalize_weights( string $text ): string {
		$keep = array();
		foreach ( preg_split( '/[\s,;|]+/', strtolower( $text ) ) as $token ) {
			if ( preg_match( '/^([1-9]00)(italic)?$/', $token, $m ) ) {
				$keep[ $m[1] . ( $m[2] ?? '' ) ] = array( (int) $m[1], isset( $m[2] ) && '' !== $m[2] ? 1 : 0, $token ); }
		}
		usort( $keep, static fn( $a, $b ) => array( $a[1], $a[0] ) <=> array( $b[1], $b[0] ) );
		return implode( ',', array_slice( array_column( $keep, 2 ), 0, 18 ) );
	}

	/** @return array<string,array{r:bool,i:bool}> weight => which styles are allowed */
	public static function parse_weights( string $text ): array {
		$out = array();
		foreach ( explode( ',', self::normalize_weights( $text ) ) as $token ) {
			if ( '' === $token ) {
				continue; }
			$weight = substr( $token, 0, 3 );
			$out[ $weight ] = $out[ $weight ] ?? array( 'r' => false, 'i' => false );
			$out[ $weight ][ strlen( $token ) > 3 ? 'i' : 'r' ] = true;
		}
		return $out;
	}

	/* ---- reading and cutting one address ------------------------------------------------------------------------ */

	/** `400` / `bold` / `italic` / `700italic` / `bi` ... of the old format as [ weight|range, italic ], or null when it is not a known token. */
	private static function token_style( string $token ): ?array {
		$token = strtolower( trim( $token ) );
		$map   = array(
			'regular' => array( '400', false ),
			'r'       => array( '400', false ),
			'italic'  => array( '400', true ),
			'i'       => array( '400', true ),
			'bold'    => array( '700', false ),
			'b'       => array( '700', false ),
			'bolditalic' => array( '700', true ),
			'bi'      => array( '700', true ),
		);
		if ( isset( $map[ $token ] ) ) {
			return $map[ $token ]; }
		if ( preg_match( '/^([1-9]00)(italic|i)?$/', $token, $m ) ) {
			return array( $m[1], ! empty( $m[2] ) ); }
		return null;
	}

	private static function allowed( array $style, array $allowed ): bool {
		// A range (a variable font) cannot be cut to a list; it stays.
		if ( false !== strpos( (string) $style[0], '.' ) ) {
			return true; }
		return ! empty( $allowed[ $style[0] ][ $style[1] ? 'i' : 'r' ] );
	}

	/**
	 * Reads the address: the parameters in order, and the families with their styles.
	 *
	 * @return array{base:string,params:array<int,array{0:string,1:?string}>,families:array<int,array{name:string,v2:bool,styles:array,axes:string,tuples:array,raw:string}>}|null null when it cannot be read as a Google Fonts address
	 */
	public static function read( string $url ): ?array {
		$url   = html_entity_decode( $url, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$parts = explode( '?', $url, 2 );
		if ( 2 !== count( $parts ) || '' === $parts[1] || ! self::is_google_css( $url ) ) {
			return null; }
		$v2     = false !== strpos( $parts[0], '/css2' );
		$params = array();
		$fams   = array();
		foreach ( explode( '&', $parts[1] ) as $pair ) {
			if ( '' === $pair ) {
				continue; }
			$pieces = explode( '=', $pair, 2 );
			if ( 'family' !== $pieces[0] ) {
				$params[] = array( $pieces[0], $pieces[1] ?? null );
				continue; }
			$value = urldecode( $pieces[1] ?? '' );
			foreach ( $v2 ? array( $value ) : explode( '|', $value ) as $one ) {
				$family = self::read_family( $one, $v2 );
				if ( null === $family ) {
					return null; }
				$params[] = array( 'family', count( $fams ) );
				$fams[]   = $family;
			}
		}
		return $fams ? array(
			'base'     => $parts[0],
			'params'   => $params,
			'families' => $fams,
		) : null;
	}

	private static function read_family( string $value, bool $v2 ): ?array {
		$halves = explode( ':', $value, 2 );
		$name   = trim( $halves[0] );
		if ( '' === $name || preg_match( '/[<>"\']/', $name ) ) {
			return null; }
		$family = array(
			'name'   => $name,
			'v2'     => $v2,
			'styles' => array(),
			'axes'   => '',
			'tuples' => array(),
			'tokens' => array(),
		);
		if ( 1 === count( $halves ) || '' === $halves[1] ) {
			return $family; } // No styles listed: the regular style only.
		if ( $v2 ) {
			if ( false === strpos( $halves[1], '@' ) ) {
				return null; }
			list( $axes, $tuples ) = explode( '@', $halves[1], 2 );
			$names = explode( ',', $axes );
			$at    = array_search( 'wght', $names, true );
			$ital  = array_search( 'ital', $names, true );
			$family['axes'] = $axes;
			foreach ( explode( ';', $tuples ) as $tuple ) {
				$cells = explode( ',', $tuple );
				$w     = false === $at ? '400' : ( $cells[ $at ] ?? '' );
				if ( ! preg_match( '/^(?:[1-9]00|[1-9]00\.\.[1-9]00)$/', $w ) ) {
					$w = false === $at ? '400' : ''; }
				$family['tuples'][] = $tuple;
				$family['styles'][] = array( '' === $w ? '?' : $w, false !== $ital && '1' === ( $cells[ $ital ] ?? '0' ) );
			}
			return $family;
		}
		foreach ( explode( ',', $halves[1] ) as $token ) {
			$family['tokens'][] = $token;
			$style = self::token_style( $token );
			$family['styles'][] = $style ?? array( '?', false );
		}
		return $family;
	}

	/** Labels of the styles of one family, for people: `400`, `400italic`, `100..900`. @return string[] */
	public static function labels( array $family ): array {
		if ( ! $family['styles'] ) {
			return array( '400' ); }
		$out = array();
		foreach ( $family['styles'] as $style ) {
			$out[] = $style[0] . ( $style[1] ? 'italic' : '' ); }
		return array_values( array_unique( $out ) );
	}

	/** The cut copy of a family: the styles that are allowed, or null when none is (the family goes). */
	private static function cut( array $family, array $allowed ): ?array {
		if ( ! $family['styles'] ) {
			return ! empty( $allowed['400']['r'] ) ? $family : null; }
		$list = $family['v2'] ? $family['tuples'] : $family['tokens'];
		$keep = array();
		foreach ( $family['styles'] as $index => $style ) {
			// A style that could not be read is kept: it is not ours to judge.
			if ( '?' === $style[0] || self::allowed( $style, $allowed ) ) {
				$keep[] = $index; }
		}
		if ( ! $keep ) {
			return null; }
		$family['styles'] = array_values( array_intersect_key( $family['styles'], array_flip( $keep ) ) );
		$family[ $family['v2'] ? 'tuples' : 'tokens' ] = array_values( array_intersect_key( $list, array_flip( $keep ) ) );
		return $family;
	}

	private static function write_family( array $family ): string {
		$name = str_replace( ' ', '+', $family['name'] );
		if ( ! $family['styles'] && ! $family['tokens'] && ! $family['tuples'] ) {
			return $name; }
		return $family['v2'] ? $name . ':' . $family['axes'] . '@' . implode( ';', $family['tuples'] ) : $name . ':' . implode( ',', $family['tokens'] );
	}

	/**
	 * One Google Fonts address, cut to the allowed styles.
	 *
	 *  - Off when `fonts_weights` is empty (only `display=swap` may be added, when asked for and missing).
	 *  - A style stays when its weight is on the list, in its own form: `400` keeps the upright 400, `400italic` the italic one.
	 *  - Nothing is added: a weight that is on the list but not in the address is not asked for.
	 *  - A family goes only when none of its styles is allowed. When no family would be left, or the result cannot be read, the original
	 *    address is returned and a note is added to `$notes` ('all_removed', 'unreadable').
	 *  - Every other parameter (display, subset, text ...) is passed on as it was, in its place.
	 *  - With `fonts_allowed` set, every family that is not on that list goes (its weights, italics and all); the subset, display and any
	 *    other parameter, and the styles of the families that stay, are untouched. Works with or without a weight list.
	 *  - With `used` (from usage()) set, families the page's CSS never names, and italics when nothing is italic, go too.
	 *
	 * @param array<string,mixed> $settings Settings (fonts_swap, fonts_weights) and optionally `used`.
	 * @param string[]            $notes    Filled with diagnostic codes.
	 */
	public static function url( string $url, array $settings, array &$notes = array() ): string {
		$decoded = html_entity_decode( $url, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$wanted  = self::parse_weights( (string) ( $settings['fonts_weights'] ?? '' ) );
		$allowed = self::allowed_map( $settings );
		$used    = is_array( $settings['used'] ?? null ) ? $settings['used'] : null;
		$read    = ( $wanted || $allowed ) ? self::read( $decoded ) : null;
		if ( ( $wanted || $allowed ) && null === $read && self::is_google_css( $decoded ) ) {
			$notes[] = 'unreadable'; }
		$result = $decoded;
		if ( ( $wanted || $allowed ) && $read ) {
			if ( $used && $wanted ) {
				// Only what the page really uses, out of what is allowed (never to nothing).
				$narrow = array();
				foreach ( $wanted as $weight => $styles ) {
					if ( in_array( (string) $weight, $used['weights'], true ) ) {
						$narrow[ $weight ] = array(
							'r' => $styles['r'],
							'i' => $styles['i'] && ! empty( $used['italic'] ),
						); }
				}
				$wanted = $narrow ? $narrow : $wanted;
			}
			$kept      = array();
			$permitted = 0;
			foreach ( $read['families'] as $index => $family ) {
				// The allowed list first: a family that is not on it goes whole, with every style it asked for.
				if ( ! self::name_allowed( $family['name'], $allowed ) ) {
					continue; }
				++$permitted;
				if ( $used && ! self::name_used( $family['name'], $used ) ) {
					continue; }
				$cut = $wanted ? self::cut( $family, $wanted ) : $family;
				if ( $cut ) {
					$kept[ $index ] = $cut; }
			}
			if ( ! $kept ) {
				// Nothing of this address is on the allowed list: say so, and leave the address as the site prints it.
				$notes[] = $allowed && ! $permitted ? 'none_allowed' : 'all_removed';
			} else {
				$out     = array();
				$grouped = false;
				foreach ( $read['params'] as $param ) {
					if ( 'family' !== $param[0] ) {
						$out[] = $param[0] . ( null === $param[1] ? '' : '=' . $param[1] );
						continue; }
					if ( $read['families'][ $param[1] ]['v2'] ) {
						// Fonts CSS2: one family= parameter per family, where it was.
						if ( isset( $kept[ $param[1] ] ) ) {
							$out[] = 'family=' . self::write_family( $kept[ $param[1] ] ); }
					} elseif ( ! $grouped ) {
						// The old format: all families in one parameter, joined by |.
						$out[]   = 'family=' . implode( '|', array_map( array( self::class, 'write_family' ), $kept ) );
						$grouped = true; }
				}
				$candidate = $read['base'] . '?' . implode( '&', $out );
				if ( self::valid( $candidate ) ) {
					$result = $candidate;
				} else {
					$notes[] = 'unreadable'; }
			}
		}
		if ( ! empty( $settings['fonts_swap'] ) && self::is_google_css( $result ) && ! preg_match( '/[?&]display=/', $result ) ) {
			$result .= '&display=swap'; }
		return $result;
	}

	/** An address that still names a family, with nothing in it that could break the attribute or the page. */
	private static function valid( string $url ): bool {
		return (bool) preg_match( '~^https?://fonts\.googleapis\.com/css2?\?(?:[^&]*&)*family=[^&\s<>"\']+~i', $url ) && ! preg_match( '/[\s<>"\']/', $url );
	}

	/* ---- diagnostics -------------------------------------------------------------------------------------------- */

	/** Warnings the front end raised (an address left as it was): the last ones, each reported once. @return array<int,array{time:int,code:string,url:string}> */
	public static function warnings(): array {
		$log = get_option( self::LOG, array() );
		return is_array( $log ) ? $log : array();
	}

	private static function log( string $code, string $url ): void {
		$log = self::warnings();
		foreach ( $log as $row ) {
			if ( ( $row['code'] ?? '' ) === $code && ( $row['url'] ?? '' ) === $url ) {
				return; }
		}
		array_unshift(
			$log,
			array(
				'time' => time(),
				'code' => $code,
				'url'  => substr( $url, 0, 500 ),
			)
		);
		update_option( self::LOG, array_slice( $log, 0, 10 ), false );
	}

	public static function clear_warnings(): void {
		delete_option( self::LOG );
	}

	/**
	 * What the tab shows for one address: the families and styles found, the address after cutting, and what was said about it.
	 *
	 * @param array<string,mixed> $settings Settings to apply (the unsaved form values).
	 * @return array<string,mixed>
	 */
	public static function report( string $url, array $settings ): array {
		$notes  = array();
		$result = self::url( $url, $settings, $notes );
		$read   = self::read( $url );
		$after  = $result !== html_entity_decode( $url, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ? self::read( $result ) : $read;
		$names  = array();
		foreach ( (array) ( $after['families'] ?? array() ) as $family ) {
			$names[ $family['name'] ] = self::labels( $family ); }
		$rows = array();
		foreach ( (array) ( $read['families'] ?? array() ) as $family ) {
			$used   = is_array( $settings['used'] ?? null ) ? $settings['used'] : null;
			$rows[] = array(
				'name'   => $family['name'],
				'before' => self::labels( $family ),
				'after'  => $names[ $family['name'] ] ?? array(),
				// Why it stays (a declaration, a selector or a variable), or that nothing on the page uses it; null when usage is not judged.
				'why'    => $used ? ( self::reason( $family['name'], $used ) ?? array( 'type' => 'unused' ) ) : null,
				// The allowed list took it out (as opposed to its weights or the page's CSS).
				'not_allowed' => ! self::name_allowed( $family['name'], self::allowed_map( $settings ) ),
			);
		}
		return array(
			'original' => html_entity_decode( $url, ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
			'result'   => $result,
			'families' => $rows,
			'notes'    => $notes,
		);
	}

	/* ---- what the page uses (opt-in) ---------------------------------------------------------------------------- */

	/**
	 * What the page really uses, read from its own CSS: inline <style> blocks and the local stylesheet files it links to.
	 *
	 * A family counts as used only when it stands in a real `font-family` declaration of a rule that can apply to this page, or in the
	 * value of a custom property (`--e-global-typography-secondary-font-family: "Roboto Slab"`) that such a declaration reads through
	 * `var()`. A name that only appears in a comment, an @font-face, a custom property nothing reads, a rule for classes or ids the page
	 * does not have, the Google Fonts address or a builder's metadata is not use. Anything that cannot be read with confidence (broken
	 * CSS, a `font` shorthand that cannot be split) gives null: then nothing is dropped.
	 *
	 * @return array{families:array<string,array<string,string>>,weights:string[],italic:bool}|null `families`: lower-case name => why it is used (type declaration|variable, selector, declaration, variable)
	 */
	public static function usage( string $html ): ?array {
		$sheets = array();
		if ( preg_match_all( '~<style\b[^>]*>(.*?)</style>~is', $html, $blocks ) ) {
			$sheets = $blocks[1]; }
		$files = 0;
		if ( preg_match_all( '~<link\b[^>]*>~i', $html, $links ) && class_exists( '\BazaHelper\Optimization\Combine' ) ) {
			foreach ( $links[0] as $link ) {
				$tag = new \WP_HTML_Tag_Processor( $link );
				if ( ! $tag->next_tag( 'LINK' ) || false === stripos( (string) $tag->get_attribute( 'rel' ), 'stylesheet' ) ) {
					continue; }
				$file = \BazaHelper\Optimization\Combine::file( html_entity_decode( (string) $tag->get_attribute( 'href' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
				if ( '' === $file || ++$files > 40 ) {
					continue; }
				$sheets[] = (string) baza_helper_read_file( $file );
			}
		}
		$rules = array();
		foreach ( $sheets as $sheet ) {
			$read = self::css_rules( $sheet );
			if ( null === $read ) {
				return null; } // Broken CSS: nothing can be said, nothing is dropped.
			$rules = array_merge( $rules, $read );
		}
		if ( ! $rules ) {
			return null; }
		$page = self::page_tokens( $html );
		$vars = array();
		foreach ( $rules as $rule ) {
			foreach ( $rule['decls'] as $decl ) {
				if ( 0 === strpos( $decl[0], '--' ) ) {
					$vars[ $decl[0] ][] = $decl[1]; }
			}
		}
		$families = array();
		$weights  = array( '400' => '400' );
		$any      = false;
		$shorthand_italic = false;
		foreach ( $rules as $rule ) {
			if ( ! self::selector_applies( $rule['sel'], $page ) ) {
				continue; }
			foreach ( $rule['decls'] as $decl ) {
				$name = $decl[0];
				if ( 'font-weight' === $name && preg_match( '/^(\d{3}|bold|bolder|normal)\b/i', trim( $decl[1] ), $m ) ) {
					$w = strtolower( $m[1] );
					$w = 'bold' === $w || 'bolder' === $w ? '700' : ( 'normal' === $w ? '400' : $w );
					$weights[ $w ] = $w;
				}
				if ( 'font' === $name ) {
					if ( preg_match( '/\b(?:italic|oblique)\b/i', $decl[1] ) ) {
						$shorthand_italic = true; }
					if ( preg_match( '/(?:^|\s)([1-9]00|bold|bolder)(?=\s)/i', $decl[1], $w ) ) {
						$w = strtolower( $w[1] );
						$w = ctype_digit( $w ) ? $w : '700';
						$weights[ $w ] = $w; }
					$value = self::font_shorthand_families( $decl[1] );
					if ( null === $value ) {
						return null; } // A shorthand that cannot be split: not safe to judge.
					$decl = array( 'font-family', $value );
				}
				if ( 'font-family' !== $name && 'font' !== $name ) {
					continue; }
				$any = true;
				foreach ( self::names_in( $decl[1], $vars, 0 ) as $found ) {
					$key = strtolower( $found['name'] );
					if ( ! isset( $families[ $key ] ) ) {
						$families[ $key ] = array(
							'type'        => $found['var'] ? 'variable' : 'declaration',
							'selector'    => trim( preg_replace( '/\s+/', ' ', $rule['sel'] ) ),
							'declaration' => 'font-family: ' . trim( $decl[1] ),
							'variable'    => $found['var'],
						);
					}
				}
			}
		}
		if ( ! $any || ! $families ) {
			return null; }
		if ( preg_match( '~<(?:h[1-6]|strong|b|th)[\s>]~i', $html ) ) {
			$weights['700'] = '700'; }
		$all    = implode( "\n", array_map( static fn( $r ) => implode( ';', array_map( static fn( $d ) => $d[0] . ':' . $d[1], $r['decls'] ) ), $rules ) );
		$italic = $shorthand_italic || (bool) preg_match( '/font-style\s*:\s*italic/i', $all ) || (bool) preg_match( '~<(?:em|i|cite|dfn|var)[\s>]~i', $html );
		return array(
			'families' => $families,
			'weights'  => array_values( $weights ),
			'italic'   => $italic,
		);
	}

	/** Why a family is kept, as `usage()` found it; null when it is not in use (or nothing was read). */
	public static function reason( string $name, ?array $used ): ?array {
		return $used['families'][ strtolower( trim( str_replace( '+', ' ', rawurldecode( $name ) ) ) ) ] ?? null;
	}

	private static function name_used( string $name, array $used ): bool {
		return null !== self::reason( $name, $used );
	}

	/** Class names and ids the page has (for judging whether a rule can apply); null parts when none could be read. @return array{classes:array<string,true>,ids:array<string,true>} */
	private static function page_tokens( string $html ): array {
		$classes = array();
		$ids     = array();
		if ( preg_match_all( '~\sclass\s*=\s*(?:"([^"]*)"|\'([^\']*)\')~i', $html, $m ) ) {
			foreach ( array_merge( $m[1], $m[2] ) as $list ) {
				foreach ( preg_split( '/\s+/', trim( $list ) ) as $class ) {
					if ( '' !== $class ) {
						$classes[ $class ] = true; }
				}
			}
		}
		if ( preg_match_all( '~\sid\s*=\s*(?:"([^"]*)"|\'([^\']*)\')~i', $html, $m ) ) {
			foreach ( array_merge( $m[1], $m[2] ) as $id ) {
				if ( '' !== $id ) {
					$ids[ $id ] = true; }
			}
		}
		return array(
			'classes' => $classes,
			'ids'     => $ids,
		);
	}

	/**
	 * Whether a rule's selector can match something on the page: every class and id it names must exist in the page, apart from state
	 * classes a script adds later (is-*, has-*, active, open, swiper-*...). A selector that cannot be read counts as applying.
	 */
	private static function selector_applies( string $selector, array $page ): bool {
		if ( ! $page['classes'] && ! $page['ids'] ) {
			return true; }
		foreach ( preg_split( '/,(?![^(\[]*[)\]])/', $selector ) as $part ) {
			$part = preg_replace( '/:(?:not|is|where|has|matches)\((?:[^()]|\([^()]*\))*\)/i', '', $part );
			$part = preg_replace( '/\[[^\]]*\]/', '', (string) $part );
			$part = preg_replace( '/::?[a-z-]+(?:\([^)]*\))?/i', '', (string) $part );
			$ok   = true;
			if ( preg_match_all( '/([.#])((?:\\\\.|[A-Za-z0-9_-])+)/', (string) $part, $tokens, PREG_SET_ORDER ) ) {
				foreach ( $tokens as $token ) {
					$name = stripslashes( $token[2] );
					if ( '.' === $token[1] ) {
						if ( empty( $page['classes'][ $name ] ) && ! preg_match( '/^(?:is-|has-|current|active|open|show|visible|hidden|collapsed|expanded|selected|focus|hover|swiper-|elementor-sticky|e-(?:active|open))/i', $name ) ) {
							$ok = false;
							break; }
					} elseif ( empty( $page['ids'][ $name ] ) ) {
						$ok = false;
						break; }
				}
			}
			if ( $ok ) {
				return true; }
		}
		return false;
	}

	/**
	 * Family names in a `font-family` value; `var(--x, fallback)` is followed to the values of --x.
	 *
	 * A name that stands AFTER a system font or a generic family in the same stack is a fallback of the system stack, not a font the
	 * page asks for: in `-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif` Roboto is only what an Android phone falls
	 * back to, so a Google Fonts Roboto that is loaded does not make it "used". The names before the first system font count.
	 *
	 * @return array<int,array{name:string,var:string}>
	 */
	private static function names_in( string $value, array $vars, int $depth ): array {
		$out = array();
		foreach ( self::split_top( $value, ',' ) as $item ) {
			$item = trim( $item );
			if ( preg_match( '/^(?:system-ui|ui-[a-z-]+|-apple-system|blinkmacsystemfont|[\'"]?segoe ui[\'"]?|serif|sans-serif|monospace|cursive|fantasy)$/i', $item ) ) {
				break; }
			if ( preg_match( '/^var\(\s*(--[A-Za-z0-9_-]+)\s*(?:,(.*))?\)$/s', $item, $m ) ) {
				if ( $depth < 5 ) {
					foreach ( (array) ( $vars[ $m[1] ] ?? array() ) as $def ) {
						foreach ( self::names_in( $def, $vars, $depth + 1 ) as $found ) {
							$out[] = array(
								'name' => $found['name'],
								'var'  => '' !== $found['var'] ? $found['var'] : $m[1],
							);
						}
					}
					if ( isset( $m[2] ) && '' !== trim( $m[2] ) ) {
						foreach ( self::names_in( $m[2], $vars, $depth + 1 ) as $found ) {
							$out[] = array(
								'name' => $found['name'],
								'var'  => $m[1],
							);
						}
					}
				}
				continue;
			}
			$name = trim( $item, " \t\n\r\"'" );
			if ( '' === $name || preg_match( '/^(?:serif|sans-serif|monospace|cursive|fantasy|system-ui|ui-[a-z-]+|math|emoji|fangsong|inherit|initial|unset|revert|revert-layer|-apple-system|blinkmacsystemfont)$/i', $name ) || false !== strpos( $name, '(' ) ) {
				continue; }
			$out[] = array(
				'name' => $name,
				'var'  => '',
			);
		}
		return $out;
	}

	/** The family part of a `font:` shorthand ("italic 700 16px/1.4 Roboto, sans-serif"), or null when it cannot be split. */
	private static function font_shorthand_families( string $value ): ?string {
		$value = trim( $value );
		if ( preg_match( '/^(?:inherit|initial|unset|revert|caption|icon|menu|message-box|small-caption|status-bar)$/i', $value ) ) {
			return ''; }
		if ( preg_match( '/(?:^|\s)(?:[\d.]+(?:px|em|rem|%|pt|vw|vh|ex|ch)|(?:xx?-)?(?:small|large)|medium|smaller|larger|var\([^)]*\)|calc\([^)]*\)|clamp\([^)]*\))(?:\s*\/\s*[^\s]+)?\s+(.+)$/i', $value, $m ) ) {
			return $m[1]; }
		return null;
	}

	/** Splits at a top-level separator (not inside quotes or brackets). @return string[] */
	private static function split_top( string $text, string $separator ): array {
		$parts = array();
		$depth = 0;
		$quote = '';
		$start = 0;
		for ( $i = 0, $n = strlen( $text ); $i < $n; $i++ ) {
			$c = $text[ $i ];
			if ( '' !== $quote ) {
				if ( '\\' === $c ) {
					++$i;
				} elseif ( $c === $quote ) {
					$quote = ''; }
				continue; }
			if ( '"' === $c || "'" === $c ) {
				$quote = $c;
			} elseif ( '(' === $c || '[' === $c ) {
				++$depth;
			} elseif ( ')' === $c || ']' === $c ) {
				$depth = max( 0, $depth - 1 );
			} elseif ( $c === $separator && 0 === $depth ) {
				$parts[] = substr( $text, $start, $i - $start );
				$start   = $i + 1; }
		}
		$parts[] = substr( $text, $start );
		return $parts;
	}

	/**
	 * The style rules of a stylesheet (inside @media / @supports / @layer / @container too) as [ sel, decls ]. @font-face, @keyframes,
	 * @property, @page and comments are left out. Null when the braces do not balance.
	 *
	 * @return array<int,array{sel:string,decls:array<int,array{0:string,1:string}>}>|null
	 */
	public static function css_rules( string $css ): ?array {
		$css = (string) preg_replace( '~/\*.*?\*/~s', '', $css );
		$pos = 0;
		$out = self::css_block( $css, $pos, 0 );
		return null === $out || $pos < strlen( $css ) ? null : $out;
	}

	private static function css_block( string $css, int &$pos, int $level ): ?array {
		$rules = array();
		$n     = strlen( $css );
		while ( $pos < $n ) {
			if ( '}' === $css[ $pos ] ) {
				if ( 0 === $level ) {
					return null; }
				return $rules; }
			$start = $pos;
			$quote = '';
			$depth = 0;
			while ( $pos < $n ) {
				$c = $css[ $pos ];
				if ( '' !== $quote ) {
					if ( '\\' === $c ) {
						++$pos;
					} elseif ( $c === $quote ) {
						$quote = ''; }
				} elseif ( '"' === $c || "'" === $c ) {
					$quote = $c;
				} elseif ( '(' === $c ) {
					++$depth;
				} elseif ( ')' === $c ) {
					$depth = max( 0, $depth - 1 );
				} elseif ( 0 === $depth && ( '{' === $c || ';' === $c || '}' === $c ) ) {
					break; }
				++$pos;
			}
			$head = trim( substr( $css, $start, $pos - $start ) );
			if ( $pos >= $n ) {
				return '' === $head && 0 === $level ? $rules : null; }
			if ( ';' === $css[ $pos ] ) {
				++$pos;
				continue; }
			if ( '}' === $css[ $pos ] ) {
				return 0 === $level ? null : $rules; }
			++$pos; // The brace that opens the block.
			if ( 0 === strpos( $head, '@' ) ) {
				if ( preg_match( '/^@(?:media|supports|layer|container|document|scope|-moz-document)\b/i', $head ) ) {
					$inner = self::css_block( $css, $pos, $level + 1 );
					if ( null === $inner || $pos >= $n || '}' !== $css[ $pos ] ) {
						return null; }
					++$pos;
					$rules = array_merge( $rules, $inner );
				} else {
					$pos = self::skip_block( $css, $pos );
					if ( $pos < 0 ) {
						return null; }
				}
				continue;
			}
			$body_start = $pos;
			$pos        = self::skip_block( $css, $pos );
			if ( $pos < 0 ) {
				return null; }
			$body  = substr( $css, $body_start, $pos - 1 - $body_start );
			$decls = array();
			foreach ( self::split_top( $body, ';' ) as $declaration ) {
				$colon = strpos( $declaration, ':' );
				if ( false === $colon ) {
					continue; }
				$name = strtolower( trim( substr( $declaration, 0, $colon ) ) );
				if ( '' !== $name && ! preg_match( '/[{}]/', $name ) ) {
					$decls[] = array( $name, trim( substr( $declaration, $colon + 1 ) ) ); }
			}
			if ( '' !== $head ) {
				$rules[] = array(
					'sel'   => $head,
					'decls' => $decls,
				);
			}
		}
		return 0 === $level ? $rules : null;
	}

	/** The position after the brace that closes the block that was just opened, -1 when it never closes. */
	private static function skip_block( string $css, int $pos ): int {
		$depth = 1;
		$quote = '';
		for ( $n = strlen( $css ); $pos < $n; $pos++ ) {
			$c = $css[ $pos ];
			if ( '' !== $quote ) {
				if ( '\\' === $c ) {
					++$pos;
				} elseif ( $c === $quote ) {
					$quote = ''; }
				continue; }
			if ( '"' === $c || "'" === $c ) {
				$quote = $c;
			} elseif ( '{' === $c ) {
				++$depth;
			} elseif ( '}' === $c ) {
				--$depth;
				if ( 0 === $depth ) {
					return $pos + 1; }
			}
		}
		return -1;
	}

}

Settings::boot();

/**
 * Google Fonts served from this site: the stylesheet and its woff2 files are copied into the uploads folder once, so the first screen needs
 * no connection to fonts.googleapis.com and fonts.gstatic.com (two extra origins with their own DNS and TLS handshakes).
 *
 * The copy is made in the background (WP-Cron), never while a visitor waits: until it exists the page keeps the original address. The
 * stylesheet is fetched the way a current browser asks (so Google answers with woff2 files per unicode-range), every file address in it
 * must be a woff2 on fonts.gstatic.com, each file is checked to be a real woff2 and size-limited, and the result is written with
 * addresses of this site. The file name is a hash of the (cut) address, so changing the weights makes a new copy.
 */
final class Local {

	public const HOOK = 'baza_helper_fonts_local_build';
	private const DIR = 'baza-helper-fonts';
	private const MAX_FILES = 40;
	private const MAX_BYTES = 614400;

	public static function root(): string {
		$uploads = wp_get_upload_dir();
		return trailingslashit( $uploads['basedir'] ) . self::DIR; }

	private static function base_url(): string {
		$uploads = wp_get_upload_dir();
		return function_exists( 'baza_helper_asset_url' ) ? baza_helper_asset_url( trailingslashit( $uploads['baseurl'] ) . self::DIR ) : trailingslashit( $uploads['baseurl'] ) . self::DIR; }

	private static function name( string $url ): string {
		return hash( 'sha256', $url ); }

	/** The address of the local stylesheet for a Google Fonts address, or '' (not made yet: the build is scheduled). */
	public static function address( string $url ): string {
		if ( ! Fonts::is_google_css( $url ) ) {
			return ''; }
		$name = self::name( $url ) . '.css';
		if ( is_file( self::root() . '/' . $name ) && ! is_link( self::root() . '/' . $name ) ) {
			return self::base_url() . '/' . $name; }
		if ( ! wp_next_scheduled( self::HOOK, array( $url ) ) ) {
			wp_schedule_single_event( time() + 2, self::HOOK, array( $url ) ); }
		return '';
	}

	/** @return array{files:int,bytes:int} */
	public static function stats(): array {
		$out = array(
			'files' => 0,
			'bytes' => 0,
		);
		$dir = self::root();
		if ( ! is_dir( $dir ) || is_link( $dir ) ) {
			return $out; }
		foreach ( new \FilesystemIterator( $dir, \FilesystemIterator::SKIP_DOTS ) as $entry ) {
			if ( $entry->isFile() && ! $entry->isLink() ) {
				++$out['files'];
				$out['bytes'] += $entry->getSize(); }
		}
		return $out;
	}

	/** Deletes every local copy (they are made again when a page asks). */
	public static function clear(): void {
		$dir = self::root();
		if ( ! is_dir( $dir ) || is_link( $dir ) ) {
			return; }
		foreach ( new \FilesystemIterator( $dir, \FilesystemIterator::SKIP_DOTS ) as $entry ) {
			if ( $entry->isFile() && ! $entry->isLink() ) {
				wp_delete_file( $entry->getPathname() ); }
		}
	}

	private static function get( string $url, int $limit ): string {
		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 10,
				'redirection'         => 2,
				'limit_response_size' => $limit,
				'user-agent'          => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36',
			)
		);
		return ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ? (string) wp_remote_retrieve_body( $response ) : '';
	}

	/** Makes the local copy of one Google Fonts stylesheet. Returns true when it exists afterwards. */
	public static function build( $url ): bool {
		$url = is_string( $url ) ? $url : '';
		if ( ! Fonts::is_google_css( $url ) || ! wp_mkdir_p( self::root() ) || is_link( self::root() ) ) {
			return false; }
		$target = self::root() . '/' . self::name( $url ) . '.css';
		if ( is_file( $target ) ) {
			return true; }
		$lock = 'baza_helper_fonts_local_' . substr( self::name( $url ), 0, 20 );
		if ( get_transient( $lock ) ) {
			return false; }
		set_transient( $lock, 1, 2 * MINUTE_IN_SECONDS );
		try {
			return self::make( $url, $target );
		} finally {
			delete_transient( $lock ); }
	}

	private static function make( string $url, string $target ): bool {
		$css = self::get( $url, 262144 );
		if ( '' === $css || false === stripos( $css, '@font-face' ) ) {
			return false; }
		if ( ! preg_match_all( '#url\(\s*([\'"]?)(https://fonts\.gstatic\.com/[A-Za-z0-9_./%~+-]{1,300})\1\s*\)#', $css, $found ) ) {
			return false; }
		$files = array_slice( array_unique( $found[2] ), 0, self::MAX_FILES );
		if ( count( array_unique( $found[2] ) ) > self::MAX_FILES ) {
			return false; }
		$map = array();
		foreach ( $files as $remote ) {
			$body = self::get( $remote, self::MAX_BYTES );
			if ( strlen( $body ) < 200 || 'wOF2' !== substr( $body, 0, 4 ) ) {
				return false; }
			$name = substr( hash( 'sha256', $remote ), 0, 32 ) . '.woff2';
			if ( false === file_put_contents( self::root() . '/' . $name, $body, LOCK_EX ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Local file inside the uploads directory.
				return false; }
			$map[ $remote ] = self::base_url() . '/' . $name;
		}
		$local = (string) preg_replace_callback(
			'#url\(\s*([\'"]?)(https://fonts\.gstatic\.com/[A-Za-z0-9_./%~+-]{1,300})\1\s*\)#',
			static function ( $m ) use ( $map ): string {
				return isset( $map[ $m[2] ] ) ? 'url("' . $map[ $m[2] ] . '")' : $m[0];
			},
			$css
		);
		if ( false !== strpos( $local, 'fonts.gstatic.com' ) ) {
			return false; }
		$temporary = self::root() . '/' . wp_generate_uuid4() . '.tmp';
		$ok        = false !== file_put_contents( $temporary, $local, LOCK_EX ) && rename( $temporary, $target ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents,WordPress.WP.AlternativeFunctions.rename_rename -- Local file inside the uploads directory.
		if ( is_file( $temporary ) ) {
			wp_delete_file( $temporary ); }
		if ( $ok && class_exists( '\BazaHelper\ImageFormats\Manager' ) ) {
			\BazaHelper\ImageFormats\Manager::purge_page_caches(); }
		return $ok;
	}
}
