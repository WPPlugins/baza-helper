<?php
/**
 * Icon fonts to inline SVG. Option `icon_fonts_svg` (off by default).
 *
 * A page that draws three icons with Font Awesome downloads the whole font (80 KB) and its stylesheets. The finished page is read: every empty
 * `<i class="fas fa-check"></i>` (Font Awesome 5 solid, regular, brands, Elementor's eicons) becomes an inline SVG made of the drawing Elementor
 * ships for its own "Inline Font Icons" feature, and when nothing on the page needs an icon font any more, the font stylesheets, the font preloads
 * and the Font Awesome 4 shim script are removed from that page. Every page is judged on its own, so new content is always covered and a page
 * with one icon the plugin cannot draw keeps its fonts untouched. Needs Elementor (the drawings are its files).
 *
 * @package BazaHelper
 */

namespace BazaHelper\Optimization;

defined( 'ABSPATH' ) || exit;

final class IconFonts {

	/** Style class of Font Awesome 5 and its file name in Elementor. */
	private const STYLES = array(
		'fas'        => 'solid',
		'fa-solid'   => 'solid',
		'far'        => 'regular',
		'fa-regular' => 'regular',
		'fab'        => 'brands',
		'fa-brands'  => 'brands',
	);

	/** Classes that change how a Font Awesome icon is drawn (size, spin, rotation ...); such an icon is left to the font. */
	private const MODIFIER = '~^fa-(?:fw|lg|xs|sm|[0-9]+x|spin|pulse|rotate-[\w-]+|flip-[\w-]+|stack[\w-]*|inverse|border|pull-[\w-]+|li|ul|layers[\w-]*|beat[\w-]*|bounce|fade|shake)$~';

	public static function boot(): void {
		add_action( 'template_redirect', array( self::class, 'start' ), 96 );
	}

	public static function start(): void {
		if ( empty( Config::get()['icon_fonts_svg'] ) || ! defined( 'ELEMENTOR_ASSETS_PATH' ) || is_admin() || wp_doing_ajax() || is_feed() || is_customize_preview() || isset( $_GET['elementor-preview'] ) || isset( $_GET['preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only tells an editor preview apart; nothing is read or stored.
			return; }
		\BazaHelper\Output::rewrite( array( self::class, 'rewrite' ), \BazaHelper\Output::PERFORMANCE + 5 );
	}

	/** @var array<string,array> Decoded drawing files, by library. */
	private static $files = array();

	/**
	 * The drawing of an icon.
	 *
	 * @param string $library solid, regular, brands or eicons.
	 * @param string $name    Name without the prefix (check, chevron-down, close).
	 * @return array{0:string,1:string,2:string}|null width, height, path.
	 */
	public static function drawing( string $library, string $name ): ?array {
		if ( ! isset( self::$files[ $library ] ) ) {
			$file = 'eicons' === $library ? ELEMENTOR_ASSETS_PATH . 'lib/eicons/eicons.json' : ELEMENTOR_ASSETS_PATH . 'lib/font-awesome/json/' . $library . '.json';
			$raw  = is_readable( $file ) ? baza_helper_read_file( $file ) : '';
			$data = '' !== (string) $raw ? json_decode( (string) $raw, true ) : null;
			$list = is_array( $data ) ? ( 'eicons' === $library ? $data : ( $data['icons'] ?? array() ) ) : array();
			$map  = array();
			foreach ( $list as $key => $icon ) {
				$map[ $key ] = $icon;
				if ( 'eicons' !== $library && ! empty( $icon[2] ) && is_array( $icon[2] ) ) {
					foreach ( $icon[2] as $alias ) {
						if ( is_string( $alias ) && ! isset( $list[ $alias ] ) ) {
							$map[ $alias ] = $icon; }
					}
				}
			}
			self::$files[ $library ] = $map;
		}
		$icon = self::$files[ $library ][ $name ] ?? null;
		if ( ! is_array( $icon ) ) {
			return null; }
		if ( 'eicons' === $library ) {
			return isset( $icon['path'], $icon['width'], $icon['height'] ) ? array( (string) $icon['width'], (string) $icon['height'], (string) $icon['path'] ) : null; }
		return isset( $icon[0], $icon[1], $icon[4] ) && is_string( $icon[4] ) ? array( (string) $icon[0], (string) $icon[1], $icon[4] ) : null;
	}

	/**
	 * The SVG for the classes of an `<i>`, or null when the font has to stay.
	 *
	 * @param string $classes The class attribute.
	 * @return array{0:string,1:string}|null Markup parts: the class list for the svg and the svg inner markup with viewBox.
	 */
	public static function svg_for( string $classes ): ?array {
		$tokens = preg_split( '/\s+/', trim( $classes ), -1, PREG_SPLIT_NO_EMPTY );
		$style  = '';
		$name   = '';
		$lib    = '';
		$extra  = array();
		foreach ( $tokens as $token ) {
			if ( isset( self::STYLES[ $token ] ) ) {
				$style = self::STYLES[ $token ];
			} elseif ( 'fa' === $token ) {
				return null; // Font Awesome 4 name: the shim maps it, the font stays.
			} elseif ( preg_match( self::MODIFIER, $token ) ) {
				return null;
			} elseif ( 0 === strpos( $token, 'fa-' ) ) {
				if ( '' !== $name ) {
					return null; }
				$name = substr( $token, 3 );
			} elseif ( 0 === strpos( $token, 'eicon-' ) ) {
				if ( '' !== $name ) {
					return null; }
				$lib  = 'eicons';
				$name = substr( $token, 6 );
			} elseif ( 'eicon' === $token ) {
				continue;
			} else {
				$extra[] = $token;
			}
		}
		if ( '' === $name || ( '' === $lib && '' === $style ) ) {
			return null; }
		$lib  = '' !== $lib ? $lib : $style;
		$draw = self::drawing( $lib, $name );
		if ( ! $draw ) {
			return null; }
		$prefix = 'eicons' === $lib ? 'e-eicon-' : ( 'solid' === $lib ? 'e-fas-' : ( 'regular' === $lib ? 'e-far-' : 'e-fab-' ) );
		$class  = trim( 'e-font-icon-svg ' . $prefix . $name . ' baza-helper-icon ' . implode( ' ', array_map( 'sanitize_html_class', $extra ) ) );
		return array( $class, 'viewBox="0 0 ' . (int) $draw[0] . ' ' . (int) $draw[1] . '" xmlns="http://www.w3.org/2000/svg"><path d="' . esc_attr( $draw[2] ) . '"></path></svg>' );
	}

	public static function rewrite( string $html ): string {
		if ( strlen( $html ) > 5242880 || false === stripos( $html, '</html>' ) ) {
			return $html; }
		$done = 0;
		$out  = false !== stripos( $html, '<i' ) ? preg_replace_callback(
			'~<i\b([^>]*?)\sclass=(["\'])([^"\']*)\2([^>]*)>\s*</i>~i',
			static function ( array $m ) use ( &$done ): string {
				$svg = self::svg_for( html_entity_decode( $m[3] ) );
				if ( ! $svg ) {
					return $m[0]; }
				++$done;
				return '<svg' . $m[1] . ' class="' . esc_attr( $svg[0] ) . '"' . $m[4] . ' ' . $svg[1];
			},
			$html
		) : $html;
		if ( ! is_string( $out ) ) {
			return $html; }
		// Icons a stylesheet draws with the font (a pseudo-element with `content:"\f00c"`): the rule is rewritten to draw the same SVG as a mask.
		$sheets = self::stylesheet_icons( $out );
		if ( 0 === $done && '' === $sheets['css'] ) {
			return $out; }
		$style = 'svg.baza-helper-icon{width:1em;height:1em;fill:currentColor;display:inline-block;vertical-align:-.125em;overflow:visible}' . $sheets['css'];
		$out   = (string) preg_replace( '~</head>~i', \BazaHelper\Output::style_tag( 'baza-helper-icons', $style ) . '</head>', $out, 1 );
		return $sheets['unresolved'] || self::needs_font( $out ) ? $out : self::strip( $out );
	}

	/** Whether anything left on the page still draws with an icon font through a class (the stylesheets are judged by `stylesheet_icons()`). */
	public static function needs_font( string $html ): bool {
		return (bool) preg_match( '~class=["\'][^"\']*(?<![\w-])(?:fa[srblcd]?|fa-[a-z0-9-]+|eicon|eicon-[a-z0-9-]+)(?![\w-])~i', $html );
	}

	/**
	 * Reads the stylesheets of the page (local files and inline style elements, except the icon fonts' own) for rules that draw an icon with the
	 * font, and writes the same rules with an SVG mask.
	 *
	 * @param string $html The page.
	 * @return array{css:string,unresolved:bool} The override CSS, and whether a rule uses an icon font in a way that cannot be rewritten (then
	 *                                           the page keeps its fonts).
	 */
	public static function stylesheet_icons( string $html ): array {
		$result = array( 'css' => '', 'unresolved' => false );
		$sources = array();
		if ( preg_match_all( '~<style\b(?![^>]*\bid=["\']baza-helper-icons["\'])[^>]*>(.*?)</style>~is', $html, $inline ) ) {
			foreach ( $inline[1] as $css ) {
				$sources[] = (string) $css; }
		}
		if ( preg_match_all( '~<link\b[^>]*\brel=["\']stylesheet["\'][^>]*>~i', $html, $links ) ) {
			$seen = array();
			foreach ( $links[0] as $tag ) {
				if ( ! preg_match( '~\bhref=(["\'])([^"\']+)\1~i', $tag, $href ) ) {
					continue; }
				$url = html_entity_decode( $href[2] );
				if ( isset( $seen[ $url ] ) || self::icon_stylesheet( $url ) ) {
					continue; }
				$seen[ $url ] = true;
				$file         = self::local_file( $url );
				if ( '' !== $file ) {
					$sources[] = $file; }
			}
		}
		$present = array();
		if ( preg_match_all( '~\b(class|id)=["\']([^"\']*)["\']~i', $html, $attrs, PREG_SET_ORDER ) ) {
			foreach ( $attrs as $attr ) {
				foreach ( preg_split( '/\s+/', trim( $attr[2] ), -1, PREG_SPLIT_NO_EMPTY ) as $word ) {
					$present[ ( 'id' === strtolower( $attr[1] ) ? '#' : '.' ) . $word ] = true; }
			}
		}
		foreach ( $sources as $source ) {
			$found = self::analyze( $source, $present );
			$result['css']       .= $found['css'];
			$result['unresolved'] = $result['unresolved'] || $found['unresolved'];
		}
		return $result;
	}

	/** Path of a stylesheet file of this site ('' when it is not local or not readable). Returned with a "file:" prefix so it is told from CSS text. */
	public static function local_file( string $url ): string {
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		if ( '' !== $host && $host !== (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) {
			return ''; }
		$map = array(
			(string) wp_parse_url( content_url(), PHP_URL_PATH ) => baza_helper_content_dir(),
			(string) wp_parse_url( includes_url(), PHP_URL_PATH ) => baza_helper_root_dir() . WPINC . '/',
		);
		foreach ( $map as $prefix => $dir ) {
			$prefix = trailingslashit( $prefix );
			if ( '/' !== $prefix && 0 === strpos( $path, $prefix ) ) {
				$file = trailingslashit( $dir ) . substr( $path, strlen( $prefix ) );
				$real = realpath( $file );
				if ( $real && is_readable( $real ) && filesize( $real ) < 600000 && 0 === strpos( $real, (string) realpath( $dir ) ) && preg_match( '~\.css$~i', $real ) ) {
					return 'file:' . $real; }
			}
		}
		return '';
	}

	/** @var array<string,array> */
	private static $analysis = array();

	/**
	 * Rules of one stylesheet (CSS text, or "file:" and a path) that use an icon font.
	 *
	 * @param string[] $present Classes and ids on the page.
	 * @return array{css:string,unresolved:bool}
	 */
	private static function analyze( string $source, array $present ): array {
		$is_file = 0 === strpos( $source, 'file:' );
		$css     = $is_file ? (string) baza_helper_read_file( substr( $source, 5 ) ) : $source;
		$key     = md5( $css );
		if ( ! isset( self::$analysis[ $key ] ) ) {
			$cached = false !== stripos( $css, 'Font Awesome' ) || false !== stripos( $css, 'FontAwesome' ) || false !== stripos( $css, 'eicons' ) ? get_transient( 'baza_helper_icons2_' . $key ) : array();
			if ( ! is_array( $cached ) ) {
				$cached = self::icon_rule_list( $css );
				set_transient( 'baza_helper_icons2_' . $key, $cached, DAY_IN_SECONDS );
			}
			self::$analysis[ $key ] = $cached;
		}
		return self::apply_rules( self::$analysis[ $key ], $present );
	}

	/** @var array<string,array<string,string>> Codepoint to name, by library. */
	private static $codes = array();

	/** Name of the icon at a code point of an icon font, or ''. */
	private static function name_at( string $library, string $code ): string {
		if ( ! isset( self::$codes[ $library ] ) ) {
			$map = array();
			if ( 'eicons' === $library ) {
				$css = ELEMENTOR_ASSETS_PATH . 'lib/eicons/css/elementor-icons.min.css';
				$raw = is_readable( $css ) ? (string) baza_helper_read_file( $css ) : '';
				if ( preg_match_all( '~\.eicon-([\w-]+):before\{content:"\\\\([0-9a-f]+)"\}~i', $raw, $all, PREG_SET_ORDER ) ) {
					foreach ( $all as $one ) {
						$map[ strtolower( $one[2] ) ] = $one[1]; }
				}
			} else {
				self::drawing( $library, 'check' ); // Loads the file.
				foreach ( self::raw_icons( $library ) as $name => $icon ) {
					if ( is_array( $icon ) && ! empty( $icon[3] ) ) {
						$map[ strtolower( (string) $icon[3] ) ] = (string) $name; }
				}
			}
			self::$codes[ $library ] = $map;
		}
		return self::$codes[ $library ][ strtolower( ltrim( $code, '0' ) ) ] ?? '';
	}

	/** The decoded list of a drawing file (name to entry, no aliases). */
	private static function raw_icons( string $library ): array {
		$file = ELEMENTOR_ASSETS_PATH . 'lib/font-awesome/json/' . $library . '.json';
		$raw  = is_readable( $file ) ? (string) baza_helper_read_file( $file ) : '';
		$data = '' !== $raw ? json_decode( $raw, true ) : null;
		return is_array( $data ) && is_array( $data['icons'] ?? null ) ? $data['icons'] : array();
	}

	/** Walks the blocks of a stylesheet: calls $each( $selector, $declarations, $wrap ) for every rule; $wrap is the chain of @media / @supports preludes. */
	private static function each_rule( string $css, callable $each, array $wrap = array() ): void {
		$len = strlen( $css );
		$pos = 0;
		while ( $pos < $len ) {
			$open = strpos( $css, '{', $pos );
			if ( false === $open ) {
				return; }
			$depth = 1;
			$i     = $open + 1;
			while ( $i < $len && $depth > 0 ) {
				$c = $css[ $i ];
				if ( '{' === $c ) {
					++$depth;
				} elseif ( '}' === $c ) {
					--$depth; }
				++$i;
			}
			$prelude = trim( substr( $css, $pos, $open - $pos ) );
			$body    = substr( $css, $open + 1, $i - $open - 2 );
			$pos     = $i;
			if ( '' !== $prelude && '@' === $prelude[0] ) {
				if ( preg_match( '~^@(?:media|supports|layer)\b~i', $prelude ) ) {
					self::each_rule( $body, $each, array_merge( $wrap, array( $prelude ) ) ); }
				continue;
			}
			$each( $prelude, $body, $wrap );
		}
	}

	/**
	 * The rules of one stylesheet that use an icon font, each with its rewrite.
	 *
	 * @return array<int,array{selector:string,override:string,hard:bool}> `override` is '' when the rule cannot be rewritten; `hard` marks a font-face of the theme itself.
	 */
	public static function icon_rule_list( string $css ): array {
		$css  = (string) preg_replace( '~/\*.*?\*/~s', '', $css );
		$list = array();
		$family = '~font(?:-family)?\s*:[^;}]*(?:Font\s*Awesome|FontAwesome|eicons)~i';
		// A font-face of an icon font that the theme declares itself keeps its fonts too: it is not one of Elementor's.
		if ( preg_match( '~@font-face\s*\{[^}]*(?:Font\s*Awesome|FontAwesome|eicons)~i', $css ) ) {
			return array( array( 'selector' => '', 'override' => '', 'hard' => true ) ); }
		self::each_rule(
			$css,
			static function ( string $selector, string $body, array $wrap ) use ( &$list, $family ): void {
				if ( ! preg_match( $family, $body ) ) {
					return; }
				$entry  = array( 'selector' => $selector, 'override' => '', 'hard' => false );
				$pseudo = true;
				foreach ( explode( ',', $selector ) as $one ) {
					if ( ! preg_match( '~::?(?:before|after)\s*$~i', trim( $one ) ) ) {
						$pseudo = false; }
				}
				if ( ! $pseudo || ! preg_match( '~content\s*:\s*["\']\\\\([0-9a-f]{3,5})["\']~i', $body, $code ) ) {
					$list[] = $entry;
					return; }
				$brands = (bool) preg_match( '~Brands~i', $body );
				$eicons = (bool) preg_match( '~eicons~i', $body );
				$weight = preg_match( '~font-weight\s*:\s*(900|700|bold|[1-9]00)~i', $body ) && ! preg_match( '~font-weight\s*:\s*(?:400|normal)~i', $body );
				$lib    = $eicons ? 'eicons' : ( $brands ? 'brands' : ( $weight ? 'solid' : 'regular' ) );
				$name   = self::name_at( $lib, $code[1] );
				$draw   = '' !== $name ? self::drawing( $lib, $name ) : null;
				if ( ! $draw ) {
					$list[] = $entry;
					return; }
				$svg  = "<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 " . (int) $draw[0] . ' ' . (int) $draw[1] . "'><path d='" . $draw[2] . "'/></svg>";
				$enc  = strtr( rawurlencode( $svg ), array( '%20' => ' ', '%27' => "'", '%2F' => '/', '%3A' => ':', '%3D' => '=', '%2C' => ',', '%2E' => '.', '%2D' => '-' ) );
				$url  = 'url("data:image/svg+xml,' . $enc . '")';
				$rule = $selector . '{content:""!important;font-family:inherit!important;font-weight:inherit!important;font-style:normal;display:inline-block;width:1em;height:1em;vertical-align:-.125em;background-color:currentColor;-webkit-mask:' . $url . ' center/contain no-repeat;mask:' . $url . ' center/contain no-repeat}';
				foreach ( array_reverse( $wrap ) as $prelude ) {
					$rule = $prelude . '{' . $rule . '}'; }
				$entry['override'] = $rule;
				$list[]            = $entry;
			}
		);
		return $list;
	}

	/**
	 * Whether a rule that cannot be rewritten can touch this page: one of the classes or ids of one of its selectors is on an element of the page.
	 * A rule for a widget the page does not have (Elementor's video play button in a stylesheet shared by all pages) does not keep the fonts.
	 *
	 * @param string   $selector Selector list.
	 * @param string[] $present  Classes and ids on the page (ids with a leading #).
	 */
	private static function selector_present( string $selector, array $present ): bool {
		foreach ( explode( ',', $selector ) as $one ) {
			if ( ! preg_match_all( '~(?<![\w-])([.#][A-Za-z_][\w-]*)~', $one, $tokens ) ) {
				return true; } // Only an element name, such as `i`: it can match anything.
			foreach ( $tokens[1] as $token ) {
				if ( isset( $present[ $token ] ) ) {
					return true; }
			}
		}
		return false;
	}

	/**
	 * Rewrites the rules of one stylesheet that draw an icon with a font.
	 *
	 * @param string   $css     The stylesheet.
	 * @param string[] $present Classes and ids of the page (see selector_present()); null looks at every rule.
	 * @return array{css:string,unresolved:bool}
	 */
	public static function icon_rules( string $css, ?array $present = null ): array {
		return self::apply_rules( self::icon_rule_list( $css ), $present );
	}

	/** @param array<int,array> $list Entries of icon_rule_list(). */
	private static function apply_rules( array $list, ?array $present ): array {
		$out = '';
		$bad = false;
		foreach ( $list as $entry ) {
			if ( ! empty( $entry['hard'] ) ) {
				$bad = true;
			} elseif ( '' !== $entry['override'] ) {
				$out .= $entry['override'];
			} elseif ( null === $present || self::selector_present( $entry['selector'], $present ) ) {
				$bad = true; }
		}
		return array( 'css' => $out, 'unresolved' => $bad );
	}

	/** Removes the icon font stylesheets, preloads and the shim script that are only there for the icon fonts. */
	public static function strip( string $html ): string {
		$html = (string) preg_replace_callback(
			'~<link\b[^>]*>~i',
			static function ( array $m ): string {
				if ( ! preg_match( '~\bhref=(["\'])([^"\']+)\1~i', $m[0], $href ) ) {
					return $m[0]; }
				$url = html_entity_decode( $href[2] );
				if ( preg_match( '~\bas=["\']font["\']~i', $m[0] ) ) {
					return preg_match( '~/(?:font-awesome|eicons)/|/webfonts/fa-|/fa-(?:solid|regular|brands)-~i', $url ) ? '' : $m[0]; }
				return preg_match( '~\brel=["\']stylesheet["\']~i', $m[0] ) && self::icon_stylesheet( $url ) ? '' : $m[0];
			},
			$html
		);
		return (string) preg_replace( '~<script\b[^>]*\bid=["\']font-awesome-4-shim-js["\'][^>]*>\s*</script>~i', '', $html );
	}

	/** @var array<string,bool> */
	private static $sheets = array();

	/** Whether a stylesheet holds nothing but icon font rules (Elementor's own files, or a combined file made of them). */
	public static function icon_stylesheet( string $url ): bool {
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		if ( isset( self::$sheets[ $path ] ) ) {
			return self::$sheets[ $path ]; }
		$verdict = false;
		if ( preg_match( '~/(?:font-awesome|eicons)/css/[^/]+\.css$~', $path ) ) {
			$verdict = true;
		} elseif ( false !== strpos( $path, '/baza-helper-cache/css/' ) ) {
			$dir  = wp_upload_dir( null, false );
			$file = trailingslashit( $dir['basedir'] ) . 'baza-helper-cache/css/' . basename( $path );
			if ( is_readable( $file ) && filesize( $file ) < 300000 ) {
				$verdict = self::icon_only_css( (string) baza_helper_read_file( $file ) );
			}
		}
		return self::$sheets[ $path ] = $verdict;
	}

	/** True when the stylesheet is font-face rules for Font Awesome or eicons and rules for their classes, and nothing else. */
	public static function icon_only_css( string $css ): bool {
		$css = (string) preg_replace( '~/\*.*?\*/~s', '', $css );
		if ( ! preg_match( '~@font-face\s*\{[^}]*(?:Font\s*Awesome|eicons)~i', $css ) ) {
			return false; }
		$css = (string) preg_replace( '~@font-face\s*\{[^}]*\}~i', '', $css );
		$css = (string) preg_replace( '~@(?:-webkit-)?keyframes\s+(?:(?:fa|eicon)[\w-]*|[a-z])\s*\{(?:[^{}]*\{[^{}]*\})*[^{}]*\}~i', '', $css );
		if ( false !== strpos( $css, '@' ) ) {
			return false; }
		foreach ( explode( '}', $css ) as $rule ) {
			$rule = trim( $rule );
			if ( '' === $rule ) {
				continue; }
			$parts = explode( '{', $rule, 2 );
			if ( 2 !== count( $parts ) ) {
				return false; }
			foreach ( explode( ',', $parts[0] ) as $selector ) {
				$selector = trim( $selector );
				if ( ! preg_match( '~^(?:\.(?:fa[srblcd]?|fa-[\w-]+|eicon(?:-[\w-]+)?|elementor-icons)(?![\w-])|\.sr-only(?:-focusable)?(?![\w-])|:root|:host|\[class[\^*$]?=["\']?[^"\'\]]*(?:eicon|fa)[^"\'\]]*["\']?\])~', $selector ) ) {
					return false; }
			}
		}
		return true;
	}
}
