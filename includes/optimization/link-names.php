<?php
namespace BazaHelper\Optimization;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * Accessibility markup the page pass repairs: links with no name, and a page with no main landmark (see main()).
 *
 * Links that have no name for a screen reader ("Links do not have a discernible name"): an icon-only link, an image link with an empty
 * alt, a link whose text is a hidden element. Such a link gets an `aria-label` made from where it goes: the title of the page it
 * points to on this site, else the address (host, or the e-mail / phone number). A link that already has a name (text, an image with
 * alt, aria-label, aria-labelledby, title), a hidden link and a link with no address are left alone; nothing else in the tag changes.
 * Switch: option `aria_fix` (on by default).
 */
final class LinkNames {

	public static function boot(): void {
		add_action( 'template_redirect', array( self::class, 'start' ), 99 );
	}

	public static function start(): void {
		$config = Config::get();
		if ( ( ! $config['aria_fix'] && ! $config['meta_description'] ) || is_admin() || wp_doing_ajax() || is_feed() || is_trackback() || is_customize_preview() || is_preview() || isset( $_GET['elementor-preview'] ) || isset( $_GET['baza_helper_raw'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only tells a builder preview apart.
			return; }
		\BazaHelper\Output::rewrite(
			static function ( string $html ) use ( $config ): string {
				if ( stripos( $html, '</html>' ) === false || strlen( $html ) > 5242880 ) {
					return $html; }
				if ( $config['aria_fix'] ) {
					$html = self::controls( self::label_roles( self::fix( $html ) ) ); }
				return $config['meta_description'] ? self::description( $html ) : $html;
			},
			\BazaHelper\Output::LINKS
		);
	}

	/**
	 * A page with no description at all gets one before </head>: the excerpt or the start of the text, the tagline on the home page, a term's
	 * description. Never when the page already has a description (an SEO plugin, the Helper's own SEO fields, the theme), and never a
	 * text shorter than 40 characters.
	 */
	public static function description( string $html ): string {
		if ( preg_match( '~<meta\b[^>]*\bname\s*=\s*["\']description["\']~i', $html ) || false === stripos( $html, '</head>' ) || ! did_action( 'wp' ) ) {
			return $html; }
		$text = '';
		if ( is_front_page() ) {
			$tagline = trim( (string) get_bloginfo( 'description' ) );
			$text    = 'Just another WordPress site' === $tagline ? '' : $tagline; }
		if ( '' === $text && is_singular() && ! post_password_required() ) {
			$post = get_queried_object();
			if ( $post instanceof \WP_Post ) {
				$text = '' !== trim( (string) $post->post_excerpt ) ? (string) $post->post_excerpt : (string) strip_shortcodes( (string) $post->post_content ); }
		} elseif ( '' === $text && ( is_category() || is_tag() || is_tax() ) ) {
			// The raw description of the term, not term_description(): that one runs the filters of every plugin on the page (SEO plugins and
			// page builders hook it and may ask for the description again), and a page of a category must not depend on them. Shortcodes are dropped.
			$term = get_queried_object();
			$text = $term instanceof \WP_Term ? (string) strip_shortcodes( (string) $term->description ) : ''; }
		$text = trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( preg_replace( '~<(script|style)\b.*?</\1>~is', '', $text ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
		if ( mb_strlen( $text ) < 40 ) {
			return $html; }
		if ( mb_strlen( $text ) > 155 ) {
			$text = rtrim( mb_substr( $text, 0, 155 ) );
			$cut  = mb_strrpos( $text, ' ' );
			$text = ( $cut && $cut > 100 ? mb_substr( $text, 0, $cut ) : $text ) . '…'; }
		// A callback, not a replacement string: a "$1" or a backslash in the text would be read as a reference and eat part of the description.
		$meta = '<meta name="description" content="' . esc_attr( $text ) . '">' . "\n";
		$out  = preg_replace_callback( '~</head>~i', static fn( array $found ): string => $meta . $found[0], $html, 1 );
		return is_string( $out ) && '' !== $out ? $out : $html;
	}

	/**
	 * A plain div or span with an aria-label and no role ("ARIA attributes are not allowed on the element": a generic element cannot carry a
	 * name) gets role="group", which is a role that can: the name is read as a labelled group. Nothing else in the tag changes; scripts, styles,
	 * comments and textareas are left as they are.
	 */
	public static function label_roles( string $html ): string {
		$parts = preg_split( '~(<!--.*?-->|<script\b[^>]*>.*?</script\s*>|<style\b[^>]*>.*?</style\s*>|<textarea\b[^>]*>.*?</textarea\s*>)~is', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( ! is_array( $parts ) ) {
			return $html; }
		foreach ( $parts as $i => $part ) {
			if ( 0 === $i % 2 ) {
				$parts[ $i ] = (string) preg_replace_callback(
					'~<(div|span)\b((?:[^>"\']+|"[^"]*"|\'[^\']*\')*)>~i',
					static function ( array $m ): string {
						return preg_match( '~\saria-label\s*=\s*(?:"[^"\s][^"]*"|\'[^\'\s][^\']*\')~i', $m[2] ) && ! preg_match( '~\srole\s*=~i', $m[2] )
							? '<' . $m[1] . $m[2] . ' role="group">'
							: $m[0]; },
					$part
				); }
		}
		return implode( '', $parts );
	}

	/**
	 * Words in a control's class, id or name that say what it is, most telling first; the value is the label (translated when printed).
	 *
	 * @return array<string,string> token => label key
	 */
	private static function vocabulary(): array {
		return array(
			'close'    => 'close', 'dismiss' => 'close', 'cancel' => 'close',
			'prev'     => 'prev', 'previous' => 'prev', 'back' => 'prev',
			'next'     => 'next', 'forward' => 'next',
			'search'   => 'search',
			'menu'     => 'menu', 'hamburger' => 'menu', 'burger' => 'menu', 'navicon' => 'menu',
			'minus'    => 'minus', 'decrease' => 'minus', 'plus' => 'plus', 'increase' => 'plus',
			'play'     => 'play', 'pause' => 'pause', 'zoom' => 'zoom', 'share' => 'share', 'filter' => 'filter',
			'cart'     => 'cart', 'basket' => 'cart', 'bag' => 'cart',
			'wishlist' => 'wishlist', 'favorite' => 'wishlist', 'favourite' => 'wishlist',
			'account'  => 'account', 'login' => 'account', 'user' => 'account', 'profile' => 'account',
			'logo'     => 'logo',
			'phone'    => 'phone', 'call' => 'phone', 'email' => 'email', 'mail' => 'email',
			'facebook' => 'Facebook', 'instagram' => 'Instagram', 'tiktok' => 'TikTok', 'youtube' => 'YouTube', 'twitter' => 'X (Twitter)', 'linkedin' => 'LinkedIn',
			'pinterest' => 'Pinterest', 'telegram' => 'Telegram', 'whatsapp' => 'WhatsApp', 'viber' => 'Viber', 'snapchat' => 'Snapchat', 'vimeo' => 'Vimeo',
		);
	}

	/** The words of a tag's attributes that describe the control: class, id, name and data-* names. @return string[] */
	private static function tokens( string $attrs ): array {
		$text = '';
		if ( preg_match_all( '~\b(?:class|id|name|data-[a-z0-9_-]+)\s*=\s*(?:"([^"]*)"|\'([^\']*)\')~i', $attrs, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $pair ) {
				$text .= ' ' . ( '' !== $pair[1] ? $pair[1] : ( $pair[2] ?? '' ) );
			}
		}
		if ( preg_match_all( '~\bdata-([a-z0-9_-]+)\s*=~i', $attrs, $names ) ) {
			$text .= ' ' . implode( ' ', $names[1] );
		}
		return array_values( array_filter( preg_split( '~[^a-z0-9]+~', strtolower( $text ) ) ) );
	}

	/** A name for an icon-only control from the words of its attributes and of the icon inside it, or ''. */
	public static function guess( string $attrs, string $inner = '' ): string {
		$words = self::tokens( $attrs );
		if ( preg_match_all( '~(?:href|xlink:href)\s*=\s*["\']#?([a-z0-9_-]+)~i', $inner, $uses ) ) {
			$words = array_merge( $words, array_filter( preg_split( '~[^a-z0-9]+~', strtolower( implode( ' ', $uses[1] ) ) ) ) );
		}
		if ( preg_match( '~<title[^>]*>([^<]+)</title>~i', $inner, $title ) && '' !== trim( $title[1] ) ) {
			return trim( html_entity_decode( $title[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		}
		$labels = array(
			'close'    => __( 'Close', 'baza-helper' ),
			'prev'     => __( 'Previous', 'baza-helper' ),
			'next'     => __( 'Next', 'baza-helper' ),
			'search'   => __( 'Search', 'baza-helper' ),
			'menu'     => __( 'Menu', 'baza-helper' ),
			'minus'    => __( 'Decrease quantity', 'baza-helper' ),
			'plus'     => __( 'Increase quantity', 'baza-helper' ),
			'play'     => __( 'Play', 'baza-helper' ),
			'pause'    => __( 'Pause', 'baza-helper' ),
			'zoom'     => __( 'Zoom', 'baza-helper' ),
			'share'    => __( 'Share', 'baza-helper' ),
			'filter'   => __( 'Filter', 'baza-helper' ),
			'cart'     => __( 'Cart', 'baza-helper' ),
			'wishlist' => __( 'Wishlist', 'baza-helper' ),
			'account'  => __( 'Account', 'baza-helper' ),
			'logo'     => html_entity_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
			'phone'    => __( 'Phone', 'baza-helper' ),
			'email'    => __( 'Email', 'baza-helper' ),
		);
		$vocabulary = self::vocabulary();
		foreach ( $vocabulary as $token => $key ) {
			if ( in_array( $token, $words, true ) ) {
				return $labels[ $key ] ?? $key;
			}
		}
		return '';
	}

	/** A name for a select that has no label, from its id or name. */
	private static function select_label( string $attrs ): string {
		$words = self::tokens( $attrs );
		foreach ( array(
			'currency' => __( 'Currency', 'baza-helper' ),
			'lang'     => __( 'Language', 'baza-helper' ),
			'language' => __( 'Language', 'baza-helper' ),
			'orderby'  => __( 'Sort by', 'baza-helper' ),
			'sort'     => __( 'Sort by', 'baza-helper' ),
			'country'  => __( 'Country', 'baza-helper' ),
			'state'    => __( 'State', 'baza-helper' ),
			'size'     => __( 'Size', 'baza-helper' ),
			'color'    => __( 'Color', 'baza-helper' ),
			'colour'   => __( 'Color', 'baza-helper' ),
			'quantity' => __( 'Quantity', 'baza-helper' ),
			'qty'      => __( 'Quantity', 'baza-helper' ),
			'category' => __( 'Category', 'baza-helper' ),
		) as $token => $label ) {
			if ( in_array( $token, $words, true ) ) {
				return $label;
			}
		}
		// The control's own id or name, as words: "billing_city" becomes "Billing city".
		if ( preg_match( '~\b(?:name|id)\s*=\s*["\']([A-Za-z][A-Za-z0-9_\[\]-]{1,60})["\']~', $attrs, $m ) ) {
			return ucfirst( trim( preg_replace( '~[\s_\[\]-]+~', ' ', $m[1] ) ) );
		}
		return '';
	}

	/** Whether a tag's attribute text already carries a non-empty value for any of these attributes. */
	private static function has_any( string $attrs, array $names ): bool {
		foreach ( $names as $name ) {
			if ( preg_match( '~\s' . preg_quote( $name, '~' ) . '\s*=\s*(?:"[^"\s][^"]*"|\'[^\'\s][^\']*\')~i', ' ' . $attrs ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The other things Lighthouse's accessibility audit counts: a button or select with no name, a list item that is not in a list (a carousel
	 * script moved it into a div), an anchor with no address that carries an aria-label, and a viewport that forbids zooming.
	 */
	public static function controls( string $html ): string {
		$parts = preg_split( '~(<!--.*?-->|<script\b[^>]*>.*?</script\s*>|<style\b[^>]*>.*?</style\s*>|<textarea\b[^>]*>.*?</textarea\s*>)~is', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( ! is_array( $parts ) ) {
			return $html;
		}
		$attrs = '((?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+)';
		foreach ( $parts as $i => $part ) {
			if ( 0 !== $i % 2 ) {
				continue;
			}
			// Zoom: the viewport must not forbid it.
			$part = (string) preg_replace_callback(
				'~<meta\b' . $attrs . '>~i',
				static function ( array $m ): string {
					if ( ! preg_match( '~\sname\s*=\s*["\']viewport["\']~i', ' ' . $m[1] ) || ! preg_match( '~(user-scalable\s*=\s*(?:no|0)|maximum-scale\s*=\s*[0-4](?:\.\d+)?\b)~i', $m[1] ) ) {
						return $m[0];
					}
					return (string) preg_replace( '~\scontent\s*=\s*(["\'])[^"\']*\1~i', ' content="width=device-width, initial-scale=1"', $m[0], 1 );
				},
				$part
			);
			// Buttons with no name.
			$part = (string) preg_replace_callback(
				'~<button\b' . $attrs . '>(.*?)</button\s*>~is',
				static function ( array $m ): string {
					if ( self::named( $m[2] ) || self::has_any( $m[1], array( 'aria-label', 'aria-labelledby', 'title', 'value' ) ) || preg_match( '~\saria-hidden\s*=\s*["\']true["\']~i', $m[1] ) ) {
						return $m[0];
					}
					$label = self::guess( $m[1], $m[2] );
					return '' === $label ? $m[0] : '<button' . $m[1] . ' aria-label="' . esc_attr( $label ) . '">' . $m[2] . '</button>';
				},
				$part
			);
			// Selects with no label.
			$part = (string) preg_replace_callback(
				'~<select\b' . $attrs . '>~i',
				static function ( array $m ) use ( $html ): string {
					if ( self::has_any( $m[1], array( 'aria-label', 'aria-labelledby', 'title' ) ) ) {
						return $m[0];
					}
					if ( preg_match( '~\bid\s*=\s*["\']([^"\']+)["\']~', $m[1], $id ) && preg_match( '~<label\b[^>]*\bfor\s*=\s*["\']' . preg_quote( $id[1], '~' ) . '["\']~i', $html ) ) {
						return $m[0];
					}
					$label = self::select_label( $m[1] );
					return '' === $label ? $m[0] : '<select' . $m[1] . ' aria-label="' . esc_attr( $label ) . '">';
				},
				$part
			);
			// A list item that sits straight in a div is not in a list: it is left as a plain block for assistive technology.
			$part = (string) preg_replace_callback(
				'~(<div\b' . $attrs . '>\s*)<li\b' . $attrs . '>~i',
				static function ( array $m ): string {
					return preg_match( '~\srole\s*=~i', ' ' . $m[3] ) ? $m[0] : $m[1] . '<li' . $m[3] . ' role="presentation">';
				},
				$part
			);
			// An anchor with no address cannot carry a name: a close or toggle is a button, anything else a labelled group.
			$part = (string) preg_replace_callback(
				'~<a\b' . $attrs . '>~i',
				static function ( array $m ): string {
					if ( preg_match( '~\s(?:href|role)\s*=~i', ' ' . $m[1] ) || ! self::has_any( $m[1], array( 'aria-label' ) ) ) {
						return $m[0];
					}
					$button = preg_match( '~\b(?:close|toggle|trigger|btn|button|dismiss)\b~i', $m[1] );
					return '<a' . $m[1] . ' role="' . ( $button ? 'button' : 'group' ) . '"' . ( $button && ! preg_match( '~\stabindex\s*=~i', ' ' . $m[1] ) ? ' tabindex="0"' : '' ) . '>';
				},
				$part
			);
			$parts[ $i ] = $part;
		}
		return implode( '', $parts );
	}

	/** Link texts that say nothing about where the link goes ("Links do not have descriptive text"). */
	private static function generic_texts(): array {
		return array(
			'click here', 'click this', 'click', 'go', 'here', 'this', 'start', 'right here', 'more', 'learn more', 'read more', 'more info', 'more information', 'see more', 'view more', 'view', 'details', 'continue', 'link', 'find out more', 'discover', 'shop now', 'read on',
			'подробнее', 'читать далее', 'узнать больше', 'узнать подробнее', 'читать больше', 'далее', 'здесь', 'дізнатися більше', 'докладніше', 'детальніше', 'читати далі', 'тут',
			'mehr erfahren', 'weiterlesen', 'mehr', 'hier', 'więcej', 'czytaj więcej', 'dowiedz się więcej', 'saiba mais', 'leia mais', 'en savoir plus', 'lire la suite', 'más información', 'leer más', 'scopri di più',
		);
	}

	/**
	 * A link whose text is only "Learn more" gets the name of where it goes, in a visually hidden span after the text: "Learn more – Warranty".
	 * The text people see does not change; search engines and screen readers read the whole. Only for links to a page of this site (or to a named
	 * host), never for a link with no real address.
	 *
	 * @param array<int,string> $match The link: [0] the whole, [1] the attributes, [2] what is inside.
	 */
	private static function context( array $match ): ?string {
		if ( false !== strpos( $match[2], 'baza-helper-sr' ) ) {
			return null; }
		$text = trim( (string) preg_replace( '/[\s\x{00A0}]+/u', ' ', html_entity_decode( wp_strip_all_tags( (string) preg_replace( '~<(script|style)\b.*?</\1>~is', '', $match[2] ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
		$text = trim( mb_strtolower( (string) preg_replace( '/[\p{P}\p{S}\s]+$|^[\p{P}\p{S}\s]+/u', '', $text ) ) );
		if ( '' === $text || ! in_array( $text, self::generic_texts(), true ) ) {
			return null; }
		if ( ! preg_match( '~\shref\s*=\s*(?:"([^"]*)"|\'([^\']*)\')~i', ' ' . $match[1], $href ) ) {
			return null; }
		$label = self::label( '' !== $href[1] ? $href[1] : ( $href[2] ?? '' ) );
		if ( '' === $label || mb_strtolower( $label ) === $text ) {
			return null; }
		return '<a' . $match[1] . '>' . $match[2] . '<span class="baza-helper-sr" style="position:absolute;width:1px;height:1px;margin:-1px;padding:0;overflow:hidden;clip:rect(0,0,0,0);clip-path:inset(50%);white-space:nowrap;border:0"> – ' . esc_html( $label ) . '</span></a>';
	}

	/** Whether the markup inside a link gives it a name. */
	private static function named( string $inner ): bool {
		if ( preg_match( '~<img\b[^>]*\balt\s*=\s*(?:"([^"]*[^"\s][^"]*)"|\'([^\']*[^\'\s][^\']*)\')~i', $inner ) ) {
			return true; }
		$text = preg_replace( '~<(script|style)\b.*?</\1>~is', '', $inner );
		$text = trim( preg_replace( '/[\s\x{00A0}\x{200B}-\x{200D}\x{FEFF}]+/u', ' ', html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
		return '' !== $text;
	}

	/** The label for an address, or ''. */
	public static function label( string $href ): string {
		static $memo = array();
		if ( isset( $memo[ $href ] ) ) {
			return $memo[ $href ]; }
		$href = trim( html_entity_decode( $href, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		$out  = '';
		if ( '' === $href || '#' === $href[0] || preg_match( '~^(javascript|data):~i', $href ) ) {
			$out = '';
		} elseif ( preg_match( '~^(mailto|tel):(.+)$~i', $href, $m ) ) {
			$out = trim( rawurldecode( (string) strtok( $m[2], '?' ) ) );
		} else {
			$home = wp_parse_url( home_url( '/' ) );
			$url  = wp_parse_url( \WP_Http::make_absolute_url( $href, home_url( '/' ) ) );
			if ( is_array( $url ) && strtolower( (string) ( $url['host'] ?? '' ) ) === strtolower( (string) ( $home['host'] ?? '' ) ) ) {
				$path  = (string) ( $url['path'] ?? '/' );
				$query = isset( $url['query'] ) && '' !== $url['query'] ? '?' . $url['query'] : '';
				if ( '' === $query && untrailingslashit( $path ) === untrailingslashit( (string) ( $home['path'] ?? '/' ) ) ) {
					$out = (string) get_bloginfo( 'name' );
				} else {
					$id  = url_to_postid( home_url( $path ) . $query );
					$out = $id ? wp_strip_all_tags( get_the_title( $id ) ) : '';
					if ( '' === $out ) {
						$slug = basename( untrailingslashit( rawurldecode( $path ) ) );
						$out  = ucfirst( trim( str_replace( array( '-', '_' ), ' ', $slug ) ) ); }
				}
			} elseif ( is_array( $url ) && ! empty( $url['host'] ) ) {
				$out = (string) preg_replace( '/^www\./i', '', (string) $url['host'] ); }
		}
		// Titles come HTML-encoded (&amp;, &#038;); the attribute encodes them once more, so a screen reader would read the entity.
		return $memo[ $href ] = trim( preg_replace( '/\s+/', ' ', html_entity_decode( $out, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
	}

	/** A page with no main landmark gets role="main" on its content container (#content, #main, #primary, .site-content, .site-main, .entry-content, then the first .elementor). */
	public static function main( string $html ): string {
		if ( preg_match( '~<main\b|\brole\s*=\s*["\']main["\']~i', $html ) || ! preg_match( '~<body\b~i', $html, $body, PREG_OFFSET_CAPTURE ) ) {
			return $html; }
		$from = (int) $body[0][1];
		foreach ( array( 'id' => array( 'content', 'main', 'primary', 'main-content', 'page-content' ), 'class' => array( 'site-content', 'site-main', 'entry-content', 'elementor' ) ) as $attribute => $names ) {
			foreach ( $names as $name ) {
				$pattern = 'id' === $attribute ? '~<(?:div|section|article)\b[^>]*\bid\s*=\s*["\']' . $name . '["\'][^>]*>~i' : '~<(?:div|section|article)\b[^>]*\bclass\s*=\s*["\'][^"\']*\b' . $name . '\b[^"\']*["\'][^>]*>~i';
				if ( ! preg_match( $pattern, $html, $found, PREG_OFFSET_CAPTURE, $from ) ) {
					continue; }
				$tag = new \WP_HTML_Tag_Processor( $found[0][0] );
				if ( ! $tag->next_tag() || null !== $tag->get_attribute( 'role' ) ) {
					continue; }
				$tag->set_attribute( 'role', 'main' );
				return substr_replace( $html, $tag->get_updated_html(), (int) $found[0][1], strlen( $found[0][0] ) );
			}
		}
		return $html;
	}

	/** The page with the repairs, or the page as it was when anything goes wrong (a regular expression limit, an error): never an empty page. */
	public static function fix( string $html ): string {
		try {
			$out = self::repair( $html );
		} catch ( \Throwable $error ) {
			return $html; }
		return is_string( $out ) && '' !== $out ? $out : $html;
	}

	private static function repair( string $html ) {
		$count = 0;
		$html  = self::main( $html );
		return preg_replace_callback(
			'~<a\b((?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+)>(.*?)</a>~is',
			static function ( $match ) use ( &$count ): string {
				if ( $count >= 300 ) {
					return $match[0]; }
				if ( self::named( $match[2] ) ) {
					return self::context( $match ) ?? $match[0]; }
				$tag = new \WP_HTML_Tag_Processor( '<a' . $match[1] . '>' );
				if ( ! $tag->next_tag( 'A' ) ) {
					return $match[0]; }
				foreach ( array( 'aria-label', 'aria-labelledby', 'title' ) as $attribute ) {
					if ( null !== $tag->get_attribute( $attribute ) && '' !== trim( (string) $tag->get_attribute( $attribute ) ) ) {
						return $match[0]; }
				}
				if ( 'true' === $tag->get_attribute( 'aria-hidden' ) || '-1' === (string) $tag->get_attribute( 'tabindex' ) || 'presentation' === $tag->get_attribute( 'role' ) || 'none' === $tag->get_attribute( 'role' ) ) {
					return $match[0]; }
				$href = $tag->get_attribute( 'href' );
				if ( ! is_string( $href ) ) {
					return $match[0]; }
				$label = self::label( $href );
				if ( '' === $label && ( '' === trim( $href ) || '#' === trim( $href )[0] || preg_match( '~^javascript:~i', trim( $href ) ) ) ) {
					$label = self::guess( $match[1], $match[2] ); }
				if ( '' === $label ) {
					return $match[0]; }
				++$count;
				$tag->set_attribute( 'aria-label', $label );
				return substr( $tag->get_updated_html(), 0, -1 ) . '>' . $match[2] . '</a>';
			},
			$html
		);
	}
}
