<?php
namespace BazaHelper\ImageFormats;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/** Browser-independent HTML: AVIF/WebP sources and original fallback. No Accept-dependent page cache. */
final class Rewriter {
	/** Raise when what this class prints changes: saved pages built by an older version are cleared once (see bootstrap.php). */
	public const VERSION = 7;
	private $store;
	public function __construct( ?Results $store = null ) {
		$this->store = $store ?: new Results(); }
	public static function urls( string $text, string $base = '' ): array {
		preg_match_all( '~url\(\s*(?:"([^"\r\n]*)"|\'([^\'\r\n]*)\'|([^\)\s]*))\s*\)~i', $text, $matches, PREG_SET_ORDER );
		$urls = array();
		foreach ( $matches as $match ) {
			$url = ( $match[1] ?? '' ) ?: ( ( $match[2] ?? '' ) ?: ( $match[3] ?? '' ) );
			if ( ! $url || preg_match( '~^(data:|#)~i', $url ) ) {
				continue;
			} $urls[] = $base ? \WP_Http::make_absolute_url( $url, $base ) : $url; }
		return $urls;
	}
	/** @param bool $mobile Use the phone-sized copies (record['mobile']); '' when the image has none. */
	public static function image_set( string $url, array $record, bool $mobile = false ): string {
		$parts   = array();
		$formats = $mobile ? ( $record['mobile']['formats'] ?? array() ) : ( $record['formats'] ?? array() );
		foreach ( Config::delivery_formats() as $format ) {
			if ( ! empty( $formats[ $format ]['url'] ) ) {
				$parts[] = 'url("' . esc_url_raw( $formats[ $format ]['url'] ) . '") type("image/' . $format . '")'; }
		}
		if ( ! $parts ) {
			return ''; }
		$mime    = wp_get_image_mime( $record['source'] ) ?: 'image/jpeg';
		$parts[] = 'url("' . esc_url_raw( $url ) . '") type("' . $mime . '")';
		return 'image-set(' . implode( ', ', $parts ) . ')';
	}
	public function css_values( string $css, string $base = '', bool $absolutize = false, bool $mobile = false ): string {
		// Already optimized: an image-set() (written by this plugin, or already inside generated Critical CSS) is never wrapped again.
		if ( false !== stripos( $css, 'image-set(' ) ) {
			$parts = preg_split( '~(image-set\((?:[^()]|\((?:[^()]|\([^()]*\))*\))*\))~i', $css, -1, PREG_SPLIT_DELIM_CAPTURE );
			foreach ( $parts as $index => $part ) {
				if ( 0 === $index % 2 && '' !== $part ) {
					$parts[ $index ] = $this->convert_values( $part, $base, $absolutize, $mobile ); }
			}
			return implode( '', $parts );
		}
		return $this->convert_values( $css, $base, $absolutize, $mobile );
	}
	private function convert_values( string $css, string $base, bool $absolutize, bool $mobile = false ): string {
		$urls    = self::urls( $css, $base );
		$records = $this->store->many( $urls );
		$missing = array();
		foreach ( $urls as $found ) {
			if ( ! isset( $records[ Paths::key( $found ) ] ) ) {
				$missing[] = $found; }
		}
		Manager::queue_seen( $missing );
		return (string) preg_replace_callback(
			'~url\(\s*(?:"([^"\r\n]*)"|\'([^\'\r\n]*)\'|([^\)\s]*))\s*\)~i',
			static function ( $match ) use ( $records, $base, $absolutize, $mobile ): string {
				$raw = ( $match[1] ?? '' ) ?: ( ( $match[2] ?? '' ) ?: ( $match[3] ?? '' ) );
				if ( ! $raw || preg_match( '~^(data:|#)~i', $raw ) ) {
					return $match[0]; }
				$url    = $base ? \WP_Http::make_absolute_url( $raw, $base ) : $raw;
				$record = $records[ Paths::key( $url ) ] ?? array();
				if ( $record ) {
					$set = self::image_set( $url, $record, $mobile );
					return '' === $set && $mobile ? self::image_set( $url, $record ) : $set; }
				return $absolutize ? 'url("' . esc_url_raw( $url ) . '")' : $match[0];
			},
			$css
		);
	}
	public function picture( string $tag, array $records ): string {
		$processor = new \WP_HTML_Tag_Processor( $tag );
		if ( ! $processor->next_tag( 'IMG' ) || $processor->get_attribute( 'data-baza-helper-image' ) ) {
			return $tag; }
		$src = $processor->get_attribute( 'src' );
		if ( ! is_string( $src ) || $src === '' ) {
			return $tag; }
		$srcset     = $processor->get_attribute( 'srcset' );
		$sizes      = $processor->get_attribute( 'sizes' );
		$candidates = array();
		if ( is_string( $srcset ) && $srcset !== '' ) {
			foreach ( preg_split( '/\s*,\s*/', $srcset ) as $candidate ) {
				if ( preg_match( '/^(\S+)\s+(\d+(?:\.\d+)?[wx])$/', trim( $candidate ), $parts ) ) {
					$candidates[] = array( $parts[1], $parts[2] ); }
			}
		}
		if ( ! $candidates ) {
			$candidates = array( array( $src, '' ) ); }
		$sources = '';
		foreach ( Config::delivery_formats() as $format ) {
			$set      = array();
			$complete = true;
			foreach ( $candidates as $candidate ) {
				$record = $records[ Paths::key( $candidate[0] ) ] ?? array();
				if ( empty( $record['formats'][ $format ]['url'] ) ) {
					$complete = false;
					break; }
				$set[] = $record['formats'][ $format ]['url'] . ( $candidate[1] ? ' ' . $candidate[1] : '' );
			}
			// One picture without its own srcset and with a phone-sized copy: both are offered, so a phone takes the small file.
			if ( $complete && 1 === count( $set ) && ! is_string( $srcset ) ) {
				$record = $records[ Paths::key( $src ) ] ?? array();
				$small  = $record['mobile']['formats'][ $format ] ?? array();
				$full   = $record['formats'][ $format ] ?? array();
				if ( ! empty( $small['url'] ) && ! empty( $small['width'] ) && ! empty( $full['url'] ) && ! empty( $full['width'] ) && (int) $small['width'] < (int) $full['width'] ) {
					$set = array( $small['url'] . ' ' . (int) $small['width'] . 'w', $full['url'] . ' ' . (int) $full['width'] . 'w' ); }
			}
			if ( $complete && $set ) {
				$sources .= '<source type="image/' . $format . '" srcset="' . esc_attr( implode( ', ', $set ) ) . '"' . ( is_string( $sizes ) && $sizes !== '' ? ' sizes="' . esc_attr( $sizes ) . '"' : '' ) . '>';
			} else {
				// A skipped thumbnail must not prevent delivery of a ready full source.
				// Do not substitute a smaller candidate: preserve the source resolution.
				$record = $records[ Paths::key( $src ) ] ?? array();
				if ( ! empty( $record['formats'][ $format ]['url'] ) ) {
					$sources .= '<source type="image/' . $format . '" srcset="' . esc_attr( $record['formats'][ $format ]['url'] ) . '">';
				}
			}
		}
		// A picture that is already WebP or AVIF: no converted copy, but the phone-sized one is offered next to the original (the browser
		// takes the small file on a phone and the original on a wide screen).
		if ( ! $sources && ! is_string( $srcset ) ) {
			$record = $records[ Paths::key( $src ) ] ?? array();
			$width  = (int) ( $record['width'] ?? 0 );
			foreach ( Config::delivery_formats() as $format ) {
				$small = $record['mobile']['formats'][ $format ] ?? array();
				if ( $width > 0 && ! empty( $small['url'] ) && ! empty( $small['width'] ) && 'image/' . $format === (string) wp_get_image_mime( (string) ( $record['source'] ?? '' ) ) ) {
					$sources .= '<source type="image/' . $format . '" srcset="' . esc_attr( $small['url'] . ' ' . (int) $small['width'] . 'w, ' . $src . ' ' . $width . 'w' ) . '"' . ( is_string( $sizes ) && $sizes !== '' ? ' sizes="' . esc_attr( $sizes ) . '"' : '' ) . '>';
					break; }
			}
		}
		if ( ! $sources ) {
			return $tag; }
		// The img keeps every attribute it had (alt, aria-hidden, role, width, height, class, loading, decoding, ...): only the
		// marker below is added. The one thing that is made right is alt: exactly one per image (see normalize_alt()).
		self::normalize_alt( $processor, $tag );
		$processor->set_attribute( 'data-baza-helper-image', '1' );
		$img = $processor->get_updated_html();
		if ( 1 !== self::alt_count( $img ) ) {
			return $tag; } // Cannot be made right: the page keeps the original image.
		return '<picture class="baza-helper-picture">' . $sources . $img . '</picture>';
	}

	/**
	 * How many `alt` attributes an HTML tag has (attribute names only: an `alt=` inside another attribute's value is not counted).
	 */
	public static function alt_count( string $tag ): int {
		$count = 0;
		$body  = preg_replace( '~^<[^\s/>]+~', '', $tag );
		if ( preg_match_all( '~([^\s"\'<>/=]+)(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s"\'=<>`]+))?~', (string) $body, $found ) ) {
			foreach ( $found[1] as $name ) {
				if ( 'alt' === strtolower( $name ) ) {
					++$count; }
			}
		}
		return $count;
	}

	/**
	 * Exactly one `alt` on the image. A meaningful alt is never touched: its text, and an empty alt as well, stay as the page wrote them.
	 * An image without alt gets `alt=""` (it says nothing; the file name or any other text is never made up). A tag that has alt twice
	 * (invalid HTML; browsers use the first) keeps the first value once.
	 */
	private static function normalize_alt( \WP_HTML_Tag_Processor $processor, string $tag ): void {
		$count = self::alt_count( $tag );
		if ( 1 === $count ) {
			return; }
		if ( 0 === $count ) {
			$processor->set_attribute( 'alt', '' );
			return; }
		$first = $processor->get_attribute( 'alt' );
		$processor->remove_attribute( 'alt' );
		$processor->set_attribute( 'alt', is_string( $first ) ? $first : '' );
	}

	/**
	 * Slideshow backgrounds that Elementor builds in the browser. Elementor keeps the slide addresses in the wrapper's
	 * `data-settings` JSON (key `background_slideshow_gallery`) and, once the page is parsed, creates one
	 * `<div class="elementor-background-slideshow__slide__image" style="background-image: url(...)">` per slide - all at once,
	 * and Swiper measures them straight away, so the browser asks for the original files before any script of ours can swap them.
	 * The only moment that is early enough is the cascade: rules keyed on the slide's own `style` text are in the page from the
	 * first byte, and an image is fetched for the computed value, never for the declaration that lost.
	 *
	 * @param string $chunk A piece of HTML outside script / style / textarea.
	 * @return array<int,array{urls:string[],lazy:bool,hidden:bool}> One entry per slideshow, slide addresses in gallery order.
	 */
	public static function slideshows( string $chunk ): array {
		if ( stripos( $chunk, 'background_slideshow_gallery' ) === false ) {
			return array(); }
		$found = array();
		preg_match_all( '~<[a-z][a-z0-9:-]*\b(?:[^>"\']+|"[^"]*"|\'[^\']*\')*>~is', $chunk, $tags );
		foreach ( $tags[0] as $tag ) {
			if ( stripos( $tag, 'data-settings' ) === false || stripos( $tag, 'background_slideshow_gallery' ) === false ) {
				continue; }
			$processor = new \WP_HTML_Tag_Processor( $tag );
			if ( ! $processor->next_tag() ) {
				continue; }
			$json = $processor->get_attribute( 'data-settings' );
			$data = is_string( $json ) ? json_decode( $json, true ) : null;
			if ( ! is_array( $data ) || 'slideshow' !== ( $data['background_background'] ?? '' ) || empty( $data['background_slideshow_gallery'] ) || ! is_array( $data['background_slideshow_gallery'] ) ) {
				continue; }
			$urls = array();
			foreach ( array_slice( $data['background_slideshow_gallery'], 0, 40 ) as $slide ) {
				$url = is_array( $slide ) && is_string( $slide['url'] ?? null ) ? $slide['url'] : '';
				// The text goes into a quoted CSS attribute selector: nothing that could end the string or the style element.
				if ( '' !== $url && strlen( $url ) <= 2048 && preg_match( '~^(?:https?:)?//[^\s"\'\\\\<>]+$|^/[^\s"\'\\\\<>/][^\s"\'\\\\<>]*$~i', $url ) ) {
					$urls[] = $url; }
			}
			if ( $urls ) {
				$found[] = array(
					'urls'   => $urls,
					'lazy'   => 'yes' === ( $data['background_slideshow_lazyload'] ?? '' ),
					// Hidden on some screen sizes by Elementor's own classes: its slides may never be shown, so nothing is preloaded for it.
					'hidden' => (bool) preg_match( '/\belementor-hidden-(?:desktop|tablet|mobile|widescreen|laptop|tablet_extra|mobile_extra)\b/', (string) $processor->get_attribute( 'class' ) ),
				); }
		}
		return $found;
	}


	/**
	 * Selector for the slide whose inline style names this address. Elementor writes `url("…")`, older releases `url(…)`, and the
	 * browser may re-serialize the style attribute, so all three spellings are matched; the closing quote / bracket after the address
	 * keeps `slider-bg.jpg` from matching `slider-bg.jpg2`.
	 */
	private static function slide_selector( string $prefix, string $url ): string {
		$out = array();
		foreach ( array( 'url(\"' . $url . '\")', "url('" . $url . "')", 'url(' . $url . ')' ) as $needle ) {
			$out[] = $prefix . '[style*="' . $needle . '"]'; }
		return implode( ',', $out );
	}

	/**
	 * `<link rel="preload" as="image" fetchpriority="high">` for the first slide of the first visible slideshow, so the browser asks for it
	 * while it parses the head, not after Elementor has built the slides. ONE file only, and only the best converted format with its
	 * `type`: a browser that cannot decode it does not fetch it, and one that can picks the same file from the style rule (AVIF first,
	 * else WebP), so the later CSS request reuses this one. The original JPG is never preloaded. `media="(scripting:enabled)"` keeps the
	 * preload for the browsers it is safe in: it does not match without JavaScript (Elementor builds no slides then) and it is not
	 * understood by browsers older than Chrome 120 / Safari 17 / Firefox 113 - the ones that may decode AVIF yet ignore image-set(type()).
	 *
	 * @param array $slideshows From slideshows().
	 */
	public function slideshow_preload( array $slideshows ): string {
		if ( ! self::elementor_flag( 'slide_preload' ) ) {
			return ''; }
		foreach ( $slideshows as $show ) {
			if ( ! empty( $show['lazy'] ) || ! empty( $show['hidden'] ) ) {
				continue; }
			$url    = $show['urls'][0];
			$record = $this->store->get( $url );
			foreach ( Config::delivery_formats() as $format ) {
				if ( ! empty( $record['formats'][ $format ]['url'] ) ) {
					return '<link rel="preload" as="image" href="' . esc_url( $record['formats'][ $format ]['url'] ) . '" type="image/' . $format . '" media="(scripting:enabled)" fetchpriority="high">'; }
			}
			return ''; // The first visible slideshow has no converted first slide yet: preload nothing rather than guess.
		}
		return '';
	}

	/**
	 * Static background on phones. Elementor reads the gallery from the wrapper's `data-settings` when it starts, builds one slide per
	 * entry and, with two or more, starts Swiper with autoplay (and so downloads every later picture). With a single entry it builds that
	 * slide and nothing else. This tiny script keeps only the first entry on screens up to 767 px wide, before Elementor starts: it
	 * trims every slideshow wrapper as the parser adds it (and once more at DOMContentLoaded). The page is the same for every device, so
	 * the decision has to be made here, in the browser; the server-side rules, the preload and the converted copy of the first slide
	 * stay exactly as they were. A phone turned into a wider window keeps the static background until the next page load.
	 */
	public static function mobile_script(): string {
		// The width is asked when a wrapper arrives, not when the script starts: the viewport meta tag after it has not been read yet then.
		$script = '(function(){if(!window.matchMedia)return;'
			. 'function t(r){if(!matchMedia("(max-width:767px)").matches)return;var l=(r.querySelectorAll?r.querySelectorAll("[data-settings*=background_slideshow_gallery]"):[]);for(var i=0;i<l.length;i++)f(l[i]);if(r.getAttribute&&r.getAttribute("data-settings"))f(r)}'
			. 'function f(e){var v=e.getAttribute("data-settings");if(!v||v.indexOf("background_slideshow_gallery")<0)return;try{var d=JSON.parse(v);if(d.background_background==="slideshow"&&d.background_slideshow_gallery&&d.background_slideshow_gallery.length>1){d.background_slideshow_gallery=d.background_slideshow_gallery.slice(0,1);e.setAttribute("data-settings",JSON.stringify(d))}}catch(x){}}'
			. 'var o=new MutationObserver(function(m){for(var i=0;i<m.length;i++)for(var j=0;j<m[i].addedNodes.length;j++)if(m[i].addedNodes[j].nodeType===1)t(m[i].addedNodes[j])});o.observe(document.documentElement,{childList:true,subtree:true});'
			. 'document.addEventListener("DOMContentLoaded",function(){t(document);o.disconnect()})})();';
		return \BazaHelper\Output::script_tag( 'baza-helper-slideshow-mobile', $script );
	}

	/** A switch of the Elementor tab (all on until it is saved; on when that tab is not loaded). */
	private static function elementor_flag( string $key ): bool {
		return ! class_exists( '\BazaHelper\ElementorKit\Settings' ) || \BazaHelper\ElementorKit\Settings::flag( $key );
	}

	/** The CSS for those slideshows: converted formats for every slide, and the later slides held back until the page has loaded. */
	public function slideshow_css( array $slideshows ): string {
		if ( ! $slideshows ) {
			return ''; }
		$all = array();
		foreach ( $slideshows as $show ) {
			$all = array_merge( $all, $show['urls'] ); }
		$records = $all ? $this->store->many( $all ) : array();
		$slide   = '.elementor-background-slideshow__slide__image';
		$convert = '';
		$hold    = '';
		$done    = array();
		foreach ( $slideshows as $show ) {
			$first = $show['urls'][0] ?? '';
			foreach ( $show['urls'] as $position => $url ) {
				$record = $records[ Paths::key( $url ) ] ?? array();
				$set    = $record ? self::image_set( $url, $record ) : '';
				if ( '' !== $set && ! isset( $done[ 'c' . $url ] ) ) {
					$done[ 'c' . $url ] = true;
					$convert           .= self::slide_selector( $slide, $url ) . '{background-image:' . $set . '!important}'; }
				// Slides after the first are not on screen yet: they wait until the first one has arrived, so they cannot compete with it.
				// (Elementor's "lazy load" option fetches the next slide itself, through a script, in its own order: no hold there.
				// That script still preloads the original file with `new Image()`, which no style rule can stop - the picture itself
				// is shown from the converted copy, as before.)
				if ( self::elementor_flag( 'slide_hold' ) && ! $show['lazy'] && $position > 0 && $url !== $first && ! isset( $done[ 'h' . $url ] ) ) {
					$done[ 'h' . $url ] = true;
					$hold              .= self::slide_selector( 'html.baza-helper-hold ' . $slide, $url ) . '{background-image:none!important}'; }
			}
		}
		$css = '';
		if ( '' !== $convert ) {
			$css .= '@supports (background-image:image-set(url("") type("image/avif"))){' . $convert . '}'; }
		// The first slide fades in over the slider's transition time (seconds, by default): that delays the largest paint. While
		// the later slides are held (the first seconds of the page) nothing fades, so the first slide is simply there.
		$instant = self::elementor_flag( 'slide_instant' ) ? 'html.baza-helper-hold .elementor-background-slideshow .swiper-slide{transition:none!important}' : '';
		// Phones with the static background on: the one slide that is built is simply there, nothing fades or drifts.
		$mobile = self::elementor_flag( 'slide_mobile' ) ? '@media (max-width:767px){.elementor-background-slideshow .swiper-slide{opacity:1!important;transition:none!important}.elementor-background-slideshow .elementor-ken-burns{animation:none!important;transition:none!important;transform:none!important}}' : '';
		return $css . $hold . $instant . $mobile;
	}
	public function html( string $html ): string {
		$settings  = Config::get();
		$overrides   = array();
		$overrides_m = array();
		// Leave script/textarea/picture contents intact. Never nest a second picture wrapper.
		$chunks          = preg_split( '~(<!--.*?-->|<script\b[^>]*>.*?</script\s*>|<textarea\b[^>]*>.*?</textarea\s*>|<picture\b[^>]*>.*?</picture\s*>|<style\b[^>]*>.*?</style\s*>)~is', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		$all_backgrounds = array();
		foreach ( $chunks as $index => $chunk ) {
			if ( $index % 2 && stripos( $chunk, '<style' ) !== 0 ) {
				continue; }
			$all_backgrounds = array_merge( $all_backgrounds, self::urls( html_entity_decode( $chunk, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
		}
		$this->store->many( $all_backgrounds );
		$seen_urls  = $all_backgrounds;
		$slideshows = array();
		foreach ( $chunks as $index => $chunk ) {
			if ( $index % 2 ) {
				if ( $settings['rewrite_css'] && preg_match( '~^<style\b[^>]*>(.*?)</style>~is', $chunk, $style_match ) ) {
					$css = Styles::optimized_rules( $style_match[1], $this );
					if ( $css ) {
						$chunks[ $index ] = str_replace( '</style>', '@supports (background-image:image-set(url("") type("image/avif"))){' . $css . '}</style>', $chunk ); }
				}
				continue;
			}
			if ( $settings['rewrite_css'] ) {
				$slideshows = array_merge( $slideshows, self::slideshows( $chunk ) ); }
			if ( $settings['rewrite_html'] ) {
				preg_match_all( '~<img\b(?:[^>"\']+|"[^"]*"|\'[^\']*\')*>~is', $chunk, $tags );
				$urls = array();
				foreach ( $tags[0] as $tag ) {
					$p = new \WP_HTML_Tag_Processor( $tag );
					if ( ! $p->next_tag( 'IMG' ) ) {
						continue; }
					$src = $p->get_attribute( 'src' );
					if ( is_string( $src ) ) {
						$urls[] = $src; }
					$set = $p->get_attribute( 'srcset' );
					if ( is_string( $set ) ) {
						foreach ( preg_split( '/\s*,\s*/', $set ) as $candidate ) {
							$urls[] = preg_split( '/\s+/', trim( $candidate ) )[0]; }
					}
				}
				$records   = $this->store->many( $urls );
				$seen_urls = array_merge( $seen_urls, $urls );
				$chunk     = preg_replace_callback(
					'~<img\b(?:[^>"\']+|"[^"]*"|\'[^\']*\')*>~is',
					function ( $match ) use ( $records ): string {
						return $this->picture( $match[0], $records );
					},
					$chunk
				);
			}
			if ( $settings['rewrite_html'] && false !== stripos( $chunk, '<video' ) ) {
				// The poster of a video (a hero loop is often shown by its poster first) is an image too: its WebP copy is used when there is one.
				$chunk = preg_replace_callback(
					'~<video\b(?:[^>"\']+|"[^"]*"|\'[^\']*\')*>~is',
					function ( $match ): string {
						$p = new \WP_HTML_Tag_Processor( $match[0] );
						if ( ! $p->next_tag( 'VIDEO' ) ) {
							return $match[0]; }
						$poster = $p->get_attribute( 'poster' );
						if ( ! is_string( $poster ) || '' === $poster ) {
							return $match[0]; }
						$record = $this->store->many( array( $poster ) )[ Paths::key( $poster ) ] ?? array();
						// A poster has no srcset and no <picture>: one address. The smallest copy that is still at least 1024 px wide is used (the phone-sized
						// copy when it is wide enough, else the full one; filter `baza_helper_poster_min_width`), because a poster is the picture a visitor sees
						// first and must stay sharp. AVIF is used when the licence delivers it and the script that steps back to WebP for a browser that cannot
						// draw AVIF is on the page (the option "Start autoplay videos after the page has loaded"); otherwise WebP.
						$min  = max( 320, (int) apply_filters( 'baza_helper_poster_min_width', 1024 ) );
						$pick = static function ( array $record, string $format ) use ( $min ): string {
							$full  = $record['formats'][ $format ] ?? array();
							$small = $record['mobile']['formats'][ $format ] ?? array();
							if ( empty( $full['url'] ) ) {
								return ''; }
							if ( ! empty( $small['url'] ) && ! empty( $small['width'] ) && (int) $small['width'] >= $min && ( empty( $full['width'] ) || (int) $small['width'] < (int) $full['width'] ) ) {
								return (string) $small['url']; }
							return (string) $full['url'];
						};
						$webp = $pick( $record, 'webp' );
						$avif = in_array( 'avif', Config::delivery_formats(), true ) && class_exists( '\BazaHelper\Optimization\Config' ) && ! empty( \BazaHelper\Optimization\Config::get()['lazy_video'] ) ? $pick( $record, 'avif' ) : '';
						if ( '' === $webp && '' === $avif ) {
							return $match[0]; }
						if ( '' !== $avif ) {
							$p->set_attribute( 'poster', $avif );
							if ( '' !== $webp ) {
								$p->set_attribute( 'data-baza-helper-poster-fallback', $webp ); }
						} else {
							$p->set_attribute( 'poster', $webp ); }
						return $p->get_updated_html();
					},
					$chunk
				);
			}
			if ( $settings['rewrite_css'] ) {
				$chunk = preg_replace_callback(
					'~<[a-z][a-z0-9:-]*\b(?:[^>"\']+|"[^"]*"|\'[^\']*\')*>~is',
					function ( $match ) use ( &$overrides, &$overrides_m ): string {
						$tag = new \WP_HTML_Tag_Processor( $match[0] );
						if ( ! $tag->next_tag() ) {
							return $match[0]; }
						$style = $tag->get_attribute( 'style' );
						if ( ! is_string( $style ) || stripos( $style, 'url(' ) === false ) {
							return $match[0]; }
						$optimized = $this->css_values( $style );
						if ( $optimized === $style ) {
							return $match[0]; }
						$key          = substr( hash( 'sha256', $style ), 0, 16 );
						$declarations = array();
						$variables    = '';
						$phone        = '';
						foreach ( Styles::declarations( $style ) as $index => $declaration ) {
							if ( ! preg_match( '/^\s*(background(?:-image)?|--[a-z0-9_-]+)\s*:(.*)$/is', $declaration, $parts ) ) {
								$declarations[] = $declaration;
								continue; }
							$value = $this->css_values( $parts[2] );
							if ( $value === $parts[2] ) {
								$declarations[] = $declaration;
								continue; }
							$important      = preg_match( '/!important\s*$/i', $parts[2] ) ? ' !important' : '';
							$original       = preg_replace( '/!important\s*$/i', '', $parts[2] );
							$value          = preg_replace( '/!important\s*$/i', '', $value );
							$name           = '--baza-helper-ready-' . $key . '-' . $index;
							$variables     .= $name . ':' . $value . ';';
							$small          = preg_replace( '/!important\s*$/i', '', $this->css_values( $parts[2], '', false, true ) );
							if ( $small !== $value ) {
								$phone .= $name . ':' . $small . ';'; }
							$declarations[] = $parts[1] . ':var(' . $name . ',' . $original . ')' . $important;
						}
						if ( $variables === '' ) {
							return $match[0]; }
						$tag->set_attribute( 'data-baza-helper-bg', $key );
						$tag->set_attribute( 'style', implode( ';', $declarations ) );
						$overrides[ $key ] = $variables;
						if ( '' !== $phone ) {
							$overrides_m[ $key ] = $phone; }
						return $tag->get_updated_html();
					},
					$chunk
				);
			}
			if ( $settings['rewrite_css'] ) {
				// Stylesheets however they were printed (builders such as Divi print their own links).
				$chunk = preg_replace_callback(
					'~<link\b(?:[^>"\']+|"[^"]*"|\'[^\']*\')*>~is',
					static function ( $match ): string {
						$tag = new \WP_HTML_Tag_Processor( $match[0] );
						if ( ! $tag->next_tag( 'LINK' ) || ! preg_match( '/\bstylesheet\b/i', (string) $tag->get_attribute( 'rel' ) ) ) {
							return $match[0]; }
						$href = $tag->get_attribute( 'href' );
						if ( ! is_string( $href ) || $href === '' ) {
							return $match[0]; }
						$new = Styles::source( $href );
						if ( $new === $href ) {
							return $match[0]; }
						$tag->set_attribute( 'href', $new );
						return $tag->get_updated_html();
					},
					$chunk
				);
			}
			$chunks[ $index ] = $chunk;
		}
		// Whatever the page printed that has no converted copy yet is converted in the background.
		foreach ( $slideshows as $show ) {
			$seen_urls = array_merge( $seen_urls, $show['urls'] ); }
		$have = $this->store->many( $seen_urls );
		Manager::queue_seen( array_values( array_filter( array_unique( $seen_urls ), static fn( $u ) => ! isset( $have[ Paths::key( (string) $u ) ] ) ) ) );
		$html = implode( '', $chunks );
		$slide_css = $slideshows ? $this->slideshow_css( $slideshows ) : '';
		if ( '' !== $slide_css ) {
			$preload = $this->slideshow_preload( $slideshows );
			// The learned largest-picture preload (Optimization\Lcp) may already ask for the same file: one request only.
			if ( '' !== $preload && preg_match( '/href="([^"]+)"/', $preload, $href ) && preg_match( '~<link\b[^>]*\bhref="' . preg_quote( $href[1], '~' ) . '"[^>]*\bdata-baza-helper-lcp~', $html ) ) {
				$preload = ''; }
			$style   = ( '' !== $preload && false === strpos( $html, $preload ) ? $preload : '' ) . \BazaHelper\Output::style_tag( 'baza-helper-slideshow-backgrounds', $slide_css );
			$html  = strpos( $html, '</head>' ) !== false ? str_replace( '</head>', $style . '</head>', $html ) : $style . $html;
			if ( self::elementor_flag( 'slide_mobile' ) && ! preg_match( '/id=["\']baza-helper-slideshow-mobile["\']/', $html ) ) {
				// First thing in the head (after the charset declaration, which has to stay within the first 1024 bytes), so its observer
				// is in place before any other script can start Elementor.
				$pattern = preg_match( '~<head\b[^>]*>\s*<meta\b[^>]*\bcharset\b[^>]*>~i', $html ) ? '~<head\b[^>]*>\s*<meta\b[^>]*\bcharset\b[^>]*>~i' : '~<head\b[^>]*>~i';
				$html    = preg_match( $pattern, $html ) ? (string) preg_replace( $pattern, '$0' . self::mobile_script(), $html, 1 ) : self::mobile_script() . $html;
			}
		}
		if ( $overrides ) {
			$css = '@supports (background-image:image-set(url("") type("image/avif"))){';
			foreach ( $overrides as $key => $value ) {
				$css .= '[data-baza-helper-bg="' . $key . '"]{' . $value . '}'; }
			// Phones get the smaller copy of a large picture (the later rule wins).
			foreach ( $overrides_m as $key => $value ) {
				$css .= '@media (max-width:767px){[data-baza-helper-bg="' . $key . '"]{' . $value . '}}'; }
			$style = \BazaHelper\Output::style_tag( 'baza-helper-ready-backgrounds', $css . '}' );
			$html  = strpos( $html, '</head>' ) !== false ? str_replace( '</head>', $style . '</head>', $html ) : $style . $html;
		}
		return $html;
	}
}
