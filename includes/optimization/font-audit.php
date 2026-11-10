<?php
/**
 * Font audit: which font files a page's stylesheets declare, how many rules use each one, how heavy each file is and whether it is preloaded.
 *
 * It reads the stylesheets of the page (the files linked in the page and its inline styles), takes every @font-face apart and counts, for each
 * `font-weight` the stylesheets ask for, which declared file the browser would pick for it (the matching rules of CSS Fonts: for 400 to 500 the
 * weights from the asked one up to 500, then the lighter ones, then the heavier ones; below 400 the lighter first; above 500 the heavier first).
 * A file nobody picks is unused; a file that a handful of rules pick is rare and could give way to its neighbour. The speed advisor shows both,
 * and offers to preload the two files the most rules pick.
 *
 * @package BazaHelper
 */

namespace BazaHelper\Optimization;

defined( 'ABSPATH' ) || exit;

final class FontAudit {

	private const MAX_SHEETS = 8;
	private const MAX_BYTES  = 1500000;

	/**
	 * @param string $html The page.
	 * @return array{faces:array<int,array<string,mixed>>,sheets:int}
	 */
	public static function scan( string $html ): array {
		$sheets = self::sheets( $html );
		$faces  = array();
		foreach ( $sheets as $sheet ) {
			foreach ( self::declared( $sheet['css'], $sheet['url'] ) as $face ) {
				// The same file declared in two stylesheets (the theme's and the copy with font-display, or a merged file) is one face.
				$faces[ strtolower( $face['family'] ) . '|' . $face['weight'] . '|' . $face['style'] . '|' . $face['url'] ] = $face;
			}
		}
		$faces = array_values( $faces );
		if ( ! $faces ) {
			return array( 'faces' => array(), 'sheets' => count( $sheets ) );
		}
		// The rules without the font faces; a stylesheet that is a copy of another (the same rules, only the font addresses differ) counts once.
		$unique = array();
		foreach ( $sheets as $sheet ) {
			$body = (string) preg_replace( '/@font-face\s*\{[^}]*\}/is', '', $sheet['css'] );
			$unique[ md5( $body ) ] = $body;
		}
		$rest = implode( "\n", $unique );
		$asks = self::weights( $rest, $html );
		$preloaded = self::preloaded( $html );
		$by_family = array();
		foreach ( $faces as $i => $face ) {
			$faces[ $i ]['uses']      = 0;
			$faces[ $i ]['used']      = false !== stripos( $rest, trim( $face['family'], '"\' ' ) );
			$faces[ $i ]['preloaded'] = in_array( $face['url'], $preloaded, true );
			$faces[ $i ]['bytes']     = self::bytes( $face['url'] );
			$by_family[ strtolower( $face['family'] ) ][] = $i;
		}
		foreach ( $by_family as $indexes ) {
			$upright = array_filter( $indexes, static fn( $i ) => 'normal' === $faces[ $i ]['style'] );
			foreach ( $asks as $weight => $count ) {
				$pick = self::pick( $upright, $faces, (int) $weight );
				if ( null !== $pick ) {
					$faces[ $pick ]['uses'] += $count;
				}
			}
		}
		foreach ( $faces as $i => $face ) {
			if ( 'normal' !== $face['style'] ) {
				// An italic file is used when the styles or the page ask for italic at all.
				$faces[ $i ]['uses'] = ( false !== stripos( $rest, 'italic' ) || preg_match( '/<(?:em|i)[\s>]/i', $html ) ) ? 1 : 0;
			}
		}
		usort( $faces, static fn( $a, $b ) => $b['uses'] <=> $a['uses'] );
		return array( 'faces' => $faces, 'sheets' => count( $sheets ) );
	}

	/** The stylesheets of the page: files linked in it (up to eight, of this site) and its inline styles, as [url, css]. */
	private static function sheets( string $html ): array {
		$out  = array();
		$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		if ( preg_match_all( '/<link\b[^>]*>/i', $html, $tags ) ) {
			foreach ( $tags[0] as $tag ) {
				if ( ! preg_match( '/\brel\s*=\s*["\']?stylesheet/i', $tag ) || ! preg_match( '/\bhref\s*=\s*["\']([^"\']+)["\']/i', $tag, $href ) || count( $out ) >= self::MAX_SHEETS ) {
					continue;
				}
				$url = \WP_Http::make_absolute_url( html_entity_decode( $href[1] ), home_url( '/' ) );
				if ( strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) !== $host ) {
					continue;
				}
				$response = wp_remote_get( $url, array( 'timeout' => 6, 'limit_response_size' => self::MAX_BYTES ) );
				if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
					$out[] = array( 'url' => $url, 'css' => (string) wp_remote_retrieve_body( $response ) );
				}
			}
		}
		if ( preg_match_all( '/<style\b[^>]*>(.*?)<\/style>/is', $html, $inline ) ) {
			foreach ( array_slice( $inline[1], 0, 20 ) as $css ) {
				$out[] = array( 'url' => home_url( '/' ), 'css' => (string) $css );
			}
		}
		return $out;
	}

	/** The @font-face rules of a stylesheet: family, weight (a range keeps its lower end), style, the best file (woff2 first) as an absolute address. */
	private static function declared( string $css, string $base ): array {
		$out = array();
		if ( ! preg_match_all( '/@font-face\s*\{([^}]*)\}/is', $css, $blocks ) ) {
			return $out;
		}
		foreach ( $blocks[1] as $body ) {
			if ( ! preg_match( '/font-family\s*:\s*([^;]+)/i', $body, $family ) || ! preg_match( '/src\s*:\s*([^;]+)/i', $body, $src ) ) {
				continue;
			}
			$url = '';
			if ( preg_match_all( '/url\(\s*["\']?([^"\')]+)["\']?\s*\)/i', $src[1], $urls ) ) {
				foreach ( $urls[1] as $candidate ) {
					if ( 0 === strpos( $candidate, 'data:' ) ) {
						continue;
					}
					if ( '' === $url || preg_match( '/\.woff2(?:[?#]|$)/i', $candidate ) ) {
						$url = $candidate;
					}
				}
			}
			if ( '' === $url ) {
				continue;
			}
			$weight = 400;
			if ( preg_match( '/font-weight\s*:\s*([^;]+)/i', $body, $w ) ) {
				$weight = self::weight( $w[1] );
			}
			$style = preg_match( '/font-style\s*:\s*(italic|oblique)/i', $body ) ? 'italic' : 'normal';
			$out[] = array(
				'family' => trim( $family[1], " \t\"'" ),
				'weight' => $weight,
				'style'  => $style,
				'url'    => \WP_Http::make_absolute_url( html_entity_decode( $url ), $base ),
			);
		}
		return $out;
	}

	/** A font-weight value as a number (normal 400, bold 700, a range its lower end); 0 when it is not a weight. */
	private static function weight( string $value ): int {
		$value = strtolower( trim( $value ) );
		if ( 'normal' === $value ) {
			return 400;
		}
		if ( 'bold' === $value || 'bolder' === $value ) {
			return 700;
		}
		if ( 'lighter' === $value ) {
			return 300;
		}
		return preg_match( '/^([1-9]00)\b/', $value, $m ) ? (int) $m[1] : 0;
	}

	/** How many rules ask for each weight: the `font-weight` declarations, the `font` shorthands, and the weights a heading, strong or th gets by default. */
	private static function weights( string $css, string $html ): array {
		$asks = array( 400 => 1 );
		if ( preg_match_all( '/font-weight\s*:\s*([^;}{!]+)/i', $css, $found ) ) {
			foreach ( $found[1] as $value ) {
				$w = self::weight( $value );
				if ( $w ) {
					$asks[ $w ] = ( $asks[ $w ] ?? 0 ) + 1;
				}
			}
		}
		if ( preg_match_all( '/(?<![\w-])font\s*:\s*(?:(?:italic|oblique)\s+)?([1-9]00|bold|normal)\b/i', $css, $short ) ) {
			foreach ( $short[1] as $value ) {
				$w = self::weight( $value );
				if ( $w ) {
					$asks[ $w ] = ( $asks[ $w ] ?? 0 ) + 1;
				}
			}
		}
		if ( preg_match( '/<(?:h[1-6]|strong|b|th)[\s>]/i', $html ) ) {
			$asks[700] = ( $asks[700] ?? 0 ) + 1;
		}
		return $asks;
	}

	/** The face the browser takes for a weight, among the given indexes (CSS Fonts, font matching); null when there is none. */
	private static function pick( array $indexes, array $faces, int $want ): ?int {
		if ( ! $indexes ) {
			return null;
		}
		$weights = array();
		foreach ( $indexes as $i ) {
			$weights[ $faces[ $i ]['weight'] ] = $i;
		}
		ksort( $weights );
		$have = array_keys( $weights );
		$lt   = array_reverse( array_filter( $have, static fn( $w ) => $w < $want ) );
		$gt   = array_values( array_filter( $have, static fn( $w ) => $w > $want ) );
		if ( isset( $weights[ $want ] ) ) {
			return $weights[ $want ];
		}
		if ( $want >= 400 && $want <= 500 ) {
			$mid = array_values( array_filter( $gt, static fn( $w ) => $w <= 500 ) );
			$order = array_merge( $mid, $lt, array_values( array_filter( $gt, static fn( $w ) => $w > 500 ) ) );
		} elseif ( $want < 400 ) {
			$order = array_merge( $lt, $gt );
		} else {
			$order = array_merge( $gt, $lt );
		}
		return $order ? $weights[ $order[0] ] : null;
	}

	/** The addresses of the fonts the page preloads. */
	private static function preloaded( string $html ): array {
		$out = array();
		if ( preg_match_all( '/<link\b[^>]*>/i', explode( '</head>', $html, 2 )[0], $tags ) ) {
			foreach ( $tags[0] as $tag ) {
				if ( preg_match( '/\brel\s*=\s*["\']?preload/i', $tag ) && preg_match( '/\bas\s*=\s*["\']?font/i', $tag ) && preg_match( '/\bhref\s*=\s*["\']([^"\']+)["\']/i', $tag, $href ) ) {
					$out[] = \WP_Http::make_absolute_url( html_entity_decode( $href[1] ), home_url( '/' ) );
				}
			}
		}
		return $out;
	}

	/** The size of a font file: from the disk when it is in wp-content, else from a HEAD request. */
	private static function bytes( string $url ): int {
		$content = content_url();
		if ( 0 === strpos( $url, $content ) ) {
			$path = baza_helper_content_dir() . rawurldecode( (string) strtok( substr( $url, strlen( $content ) ), '?#' ) );
			if ( false === strpos( $path, '..' ) && is_file( $path ) ) {
				return (int) filesize( $path );
			}
		}
		$response = wp_safe_remote_head( $url, array( 'timeout' => 5 ) );
		return is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_header( $response, 'content-length' );
	}
}
