<?php
/**
 * Image sync: helpers shared by the block, classic and Elementor planners. An image is recognised by its attachment ID and by
 * its file path without the size suffix and extension, so a resized copy, a `-scaled` copy or a WebP twin counts as the same
 * picture. A picture that has its own translation (Polylang media) counts as the same one too.
 *
 * @package BazaHelper
 */

namespace BazaHelper\MediaSync;

defined( 'ABSPATH' ) || exit;

final class Images {

	/** @var array<string,int> */
	private static array $url_ids = array();

	/** The path of a file without the uploads folder, size suffix and extension: `2024/05/photo`. */
	public static function path_key( string $path ): string {
		$host = (string) wp_parse_url( $path, PHP_URL_HOST );
		$path = (string) wp_parse_url( $path, PHP_URL_PATH );
		$pos  = strpos( $path, '/uploads/' );
		// Outside the uploads folder the host is part of the key: two sites can both have `/photo.jpg`.
		$path = false === $pos ? ( '' === $host ? '' : $host . '/' ) . ltrim( $path, '/' ) : substr( $path, $pos + 9 );
		$path = preg_replace( '/\.[A-Za-z0-9]{2,5}$/', '', $path );
		$path = preg_replace( '/-(?:\d{2,5}x\d{2,5}|scaled|rotated|e\d{10,})$/', '', (string) $path );
		return strtolower( (string) $path );
	}

	/** Keys that say "this picture": the ID, the file path, and the same of the picture's translations. @return string[] */
	public static function keys( int $id, string $url = '' ): array {
		$keys = array();
		if ( $id <= 0 && '' !== $url && false !== strpos( $url, '/uploads/' ) ) {
			if ( ! isset( self::$url_ids[ $url ] ) ) {
				self::$url_ids[ $url ] = (int) attachment_url_to_postid( $url );
			}
			$id = self::$url_ids[ $url ];
		}
		if ( $id > 0 ) {
			$ids = array( $id );
			// A picture that has its own translation (Polylang or WPML media) is the same picture.
			if ( class_exists( '\\BazaHelper\\Translate\\Content' ) && function_exists( 'pll_get_post_translations' ) ) {
				$ids = array_merge( $ids, array_map( 'intval', array_values( (array) pll_get_post_translations( $id ) ) ) );
			} elseif ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
				foreach ( (array) apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) ) as $code => $unused ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
					$twin = (int) apply_filters( 'wpml_object_id', $id, 'attachment', false, $code ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
					if ( $twin ) {
						$ids[] = $twin;
					}
				}
			}
			foreach ( array_unique( $ids ) as $one ) {
				$keys[] = 'id:' . $one;
				$file   = (string) get_post_meta( $one, '_wp_attached_file', true );
				if ( '' !== $file ) {
					$keys[] = 'path:' . self::path_key( $file );
				}
			}
		}
		if ( '' !== $url ) {
			$keys[] = 'path:' . self::path_key( $url );
		}
		return array_values( array_unique( array_filter( $keys, static fn( $k ) => 'path:' !== $k ) ) );
	}

	/** A picture as the tab shows it. @return array{id:int,url:string,thumb:string,label:string} */
	public static function describe( int $id, string $url = '' ): array {
		$thumb = $id > 0 ? (string) wp_get_attachment_image_url( $id, 'thumbnail' ) : '';
		if ( '' === $url && $id > 0 ) {
			$url = (string) wp_get_attachment_url( $id );
		}
		$label = $id > 0 ? (string) get_the_title( $id ) : '';
		if ( '' === $label ) {
			$label = wp_basename( (string) wp_parse_url( $url, PHP_URL_PATH ) );
		}
		return array(
			'id'    => $id,
			'url'   => $url,
			'thumb' => '' !== $thumb ? $thumb : $url,
			'label' => $label,
		);
	}

	/**
	 * The pictures in a piece of HTML, in order.
	 *
	 * @return array<int,array{id:int,url:string}>
	 */
	public static function in_html( string $html ): array {
		$out = array();
		if ( ! preg_match_all( '/<img\b[^>]*>/i', $html, $tags ) ) {
			return $out;
		}
		foreach ( $tags[0] as $tag ) {
			$url = '';
			if ( preg_match( '/\ssrc\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $tag, $m ) ) {
				$url = html_entity_decode( '' !== $m[1] ? $m[1] : ( $m[2] ?? '' ) );
			}
			$id = preg_match( '/wp-image-(\d+)/', $tag, $m ) ? (int) $m[1] : 0;
			if ( '' === $url && 0 === $id ) {
				continue;
			}
			$out[] = array(
				'id'  => $id,
				'url' => $url,
			);
		}
		return $out;
	}

	/** Whether a URL is worth treating as a picture (not a placeholder, not an inline data URI). */
	public static function usable( string $url, int $id ): bool {
		if ( $id > 0 ) {
			return true;
		}
		return '' !== $url && 0 !== strpos( $url, 'data:' ) && false === strpos( $url, 'placeholder.png' );
	}

	/** The slice of one picture's keys that a translation already has. */
	public static function present( array $keys, array $have ): bool {
		foreach ( $keys as $key ) {
			if ( isset( $have[ $key ] ) ) {
				return true;
			}
		}
		return false;
	}

	/** Turns a list of pictures into a lookup of keys. @param array<int,array{id:int,url:string}> $refs @return array<string,bool> */
	public static function lookup( array $refs ): array {
		$have = array();
		foreach ( $refs as $ref ) {
			foreach ( self::keys( (int) $ref['id'], (string) $ref['url'] ) as $key ) {
				$have[ $key ] = true;
			}
		}
		return $have;
	}
}
