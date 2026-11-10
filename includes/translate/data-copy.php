<?php
/**
 * Copy the data of a page's blocks into its translations. Blocks of plugins and themes (Carbon Fields "carbon-fields/…" and the like)
 * keep their fields in a `data` attribute; a translation made by hand or by Polylang has the blocks but not the fields. This copies the
 * structure (every field and every row of a complex field), and on the way:
 * - what the translator already wrote is never overwritten (only empty and missing fields are filled);
 * - ids, numbers, flags and "_type" markers are copied as they are;
 * - an address of this site becomes the address of the page's translation, any other address stays;
 * - with a translation service connected every text is translated at once;
 * - without one, the fields that are logical to fill (a title, a name, a label, an address) get the original as a suggestion in the value,
 *   the other texts stay empty for the translator.
 *
 * @package BazaHelper
 */

namespace BazaHelper\Translate;

defined( 'ABSPATH' ) || exit;

final class DataCopy {

	/** Field names whose value is a short label that is useful to see at once even before it is translated. */
	private const LOGICAL = '/^(?:[a-z_]*title|name|heading|subheading|label|alt|caption|button_?text|cta_?label|link_?text|subtitle)$/i';

	/** Field names that hold an address. */
	private const ADDRESS = '/(?:^|_)(?:url|link|href|permalink)(?:$|_)|(?:url|link|href)$/i';

	/**
	 * Copy the blocks' data of a post into its translation in one language.
	 *
	 * @return array{id:int,edit:string,blocks:int,added:int,filled:int,translated:int,urls:int,suggested:int,empty:int,summary:string}|\WP_Error
	 */
	public static function copy( int $post_id, string $to ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return new \WP_Error( 'baza_helper_translate_missing', __( 'The page no longer exists.', 'baza-helper' ) );
		}
		$target_id = Content::existing( $post_id, $to );
		if ( ! $target_id || $target_id === $post_id ) {
			return new \WP_Error( 'baza_helper_translate_no_twin', __( 'There is no translation in this language yet. Translate the page first.', 'baza-helper' ) );
		}
		if ( ! current_user_can( 'edit_post', $target_id ) ) {
			return new \WP_Error( 'baza_helper_translate_denied', __( 'You cannot edit this translation.', 'baza-helper' ) );
		}
		$from = Content::post_language( $post_id );

		$ctx = (object) array(
			'to'        => $to,
			'api'       => Settings::configured(),
			'texts'     => array(),
			'filled'    => 0,
			'urls'      => 0,
			'suggested' => 0,
			'empty'     => 0,
		);

		$source = parse_blocks( (string) $post->post_content );
		$target = parse_blocks( (string) get_post_field( 'post_content', $target_id ) );

		// The target's blocks that carry data, by block name, in the order they appear.
		$pool = array();
		self::collect( $target, $pool );
		$used  = array();
		$added = 0;
		$seen  = 0;

		$target = self::sync( $source, $target, $pool, $used, $ctx, $added, $seen );

		// Translate the texts in one go (short ones go to the engines, long ones to the models).
		$translated = 0;
		if ( $ctx->texts ) {
			$done = Content::translate_strings( $ctx->texts, $from, $to );
			if ( is_wp_error( $done ) ) {
				return $done;
			}
			$target = self::put_texts( $target, $done );
			$translated = count( $done );
		}

		if ( $seen ) {
			$update = wp_update_post(
				array(
					'ID'           => $target_id,
					'post_content' => wp_slash( serialize_blocks( $target ) ),
				),
				true
			);
			if ( is_wp_error( $update ) ) {
				return $update;
			}
		}

		return array(
			'id'         => $target_id,
			'edit'       => (string) get_edit_post_link( $target_id, 'raw' ),
			'blocks'     => $seen,
			'added'      => $added,
			'filled'     => $ctx->filled,
			'translated' => $translated,
			'urls'       => $ctx->urls,
			'suggested'  => $ctx->suggested,
			'empty'      => $ctx->empty,
			'summary'    => self::summary( $seen, $added, $ctx, $translated ),
		);
	}

	/** One line for the screen. */
	private static function summary( int $blocks, int $added, object $ctx, int $translated ): string {
		if ( ! $blocks ) {
			return __( 'This page has no blocks with data to copy.', 'baza-helper' );
		}
		$parts = array(
			/* translators: 1: blocks with data, 2: fields filled. */
			sprintf( __( '%1$d blocks, %2$d fields filled', 'baza-helper' ), $blocks, $ctx->filled ),
		);
		if ( $added ) {
			/* translators: %d: blocks that were missing in the translation and were added. */
			$parts[] = sprintf( __( '%d blocks added', 'baza-helper' ), $added );
		}
		if ( $translated ) {
			/* translators: %d: number of texts translated. */
			$parts[] = sprintf( __( '%d texts translated', 'baza-helper' ), $translated );
		}
		if ( $ctx->urls ) {
			/* translators: %d: number of addresses pointed at the translated pages. */
			$parts[] = sprintf( __( '%d addresses pointed at the translated pages', 'baza-helper' ), $ctx->urls );
		}
		if ( $ctx->suggested ) {
			/* translators: %d: number of fields prefilled with the original text. */
			$parts[] = sprintf( __( '%d titles and labels suggested from the original', 'baza-helper' ), $ctx->suggested );
		}
		if ( $ctx->empty ) {
			/* translators: %d: number of fields left empty for the translator. */
			$parts[] = sprintf( __( '%d texts left empty to translate', 'baza-helper' ), $ctx->empty );
		}
		return implode( '; ', $parts ) . '.';
	}

	/** A block of a plugin or theme that keeps fields in `data`. */
	private static function has_data( array $block ): bool {
		$name = (string) ( $block['blockName'] ?? '' );
		return '' !== $name && 0 !== strpos( $name, 'core/' ) && isset( $block['attrs']['data'] ) && is_array( $block['attrs']['data'] );
	}

	/** Remember the blocks with data of a tree, by name, as paths. @param array<string,array<int,string>> $pool */
	private static function collect( array $blocks, array &$pool, string $path = '' ): void {
		foreach ( $blocks as $i => $block ) {
			$here = '' === $path ? (string) $i : $path . '.' . $i;
			if ( self::has_data( $block ) ) {
				$pool[ (string) $block['blockName'] ][] = $here;
			}
			if ( ! empty( $block['innerBlocks'] ) ) {
				self::collect( $block['innerBlocks'], $pool, $here );
			}
		}
	}

	/** Read a block by its path. */
	private static function &at( array &$blocks, string $path ) {
		$ref  = &$blocks;
		$keys = explode( '.', $path );
		$last = array_pop( $keys );
		foreach ( $keys as $key ) {
			$ref = &$ref[ (int) $key ]['innerBlocks'];
		}
		return $ref[ (int) $last ];
	}

	/**
	 * Walk the source blocks; each block with data meets the next block of the same name in the translation (or is added at the same
	 * top-level place when the translation has fewer).
	 *
	 * @param array<int,array<string,mixed>> $source Source blocks.
	 * @param array<int,array<string,mixed>> $target Translation blocks.
	 * @param array<string,array<int,string>> $pool  Target paths by block name.
	 * @param array<string,int>               $used  How many of each name were taken.
	 * @return array<int,array<string,mixed>>
	 */
	private static function sync( array $source, array $target, array $pool, array &$used, object $ctx, int &$added, int &$seen, string $path = '' ): array {
		$tree    = $target;
		$inserts = array();
		$this_walk = static function ( array $blocks, string $path ) use ( &$this_walk, &$tree, &$inserts, &$pool, &$used, $ctx, &$seen ) {
			foreach ( $blocks as $i => $block ) {
				$here = '' === $path ? (string) $i : $path . '.' . $i;
				if ( self::has_data( $block ) ) {
					$name = (string) $block['blockName'];
					$n    = $used[ $name ] ?? 0;
					++$seen;
					$used[ $name ] = $n + 1;
					if ( isset( $pool[ $name ][ $n ] ) ) {
						$twin = &self::at( $tree, $pool[ $name ][ $n ] );
						$twin['attrs']['data'] = self::merge( $block['attrs']['data'], $twin['attrs']['data'], '', $ctx );
						unset( $twin );
					} elseif ( '' === $path ) {
						// Missing in the translation: the whole block comes over at the same top-level place.
						$copy = $block;
						$copy['attrs']['data'] = self::merge( $block['attrs']['data'], array(), '', $ctx );
						$inserts[] = array( (int) $i, $copy );
					}
				}
				if ( ! empty( $block['innerBlocks'] ) ) {
					$this_walk( $block['innerBlocks'], $here );
				}
			}
		};
		$this_walk( $source, $path );
		// Inserted last, so the paths of the blocks found above stay right.
		foreach ( $inserts as $offset => $insert ) {
			array_splice( $tree, min( $insert[0] + $offset, count( $tree ) ), 0, array( $insert[1] ) );
			++$added;
		}
		return $tree;
	}

	/**
	 * Fill a value from the original: keep what the translation already has, fill what is empty or missing.
	 *
	 * @param mixed $src The original value.
	 * @param mixed $dst The translation's value, or null.
	 * @return mixed
	 */
	private static function merge( $src, $dst, string $key, object $ctx ) {
		if ( is_array( $src ) ) {
			$out = is_array( $dst ) ? $dst : array();
			foreach ( $src as $k => $value ) {
				$out[ $k ] = self::merge( $value, $out[ $k ] ?? null, is_int( $k ) ? $key : (string) $k, $ctx );
			}
			return $out;
		}
		if ( null !== $dst && '' !== $dst && array() !== $dst ) {
			return $dst;
		}
		return self::leaf( $src, $key, $ctx );
	}

	/** What goes into an empty field. @param mixed $value */
	private static function leaf( $value, string $key, object $ctx ) {
		if ( ! is_string( $value ) || '' === $value ) {
			return $value;
		}
		++$ctx->filled;
		// Markers and ids: "_type", "_id", numbers.
		if ( '' !== $key && '_' === $key[0] ) {
			return $value;
		}
		if ( is_numeric( $value ) ) {
			return $value;
		}
		$plain = trim( wp_strip_all_tags( $value ) );
		if ( preg_match( '#^\S+@\S+$#', $plain ) || preg_match( '/^[+()\d\s.-]{5,}$/', $plain ) ) {
			return $value;
		}
		if ( preg_match( '#^(?:https?:)?//\S+$#', $plain ) || ( preg_match( self::ADDRESS, $key ) && preg_match( '#^(?:/|\#)#', $plain ) ) ) {
			$mapped = self::map_url( $value, $ctx->to );
			if ( $mapped !== $value ) {
				++$ctx->urls;
			}
			return $mapped;
		}
		if ( '' === $plain || ! preg_match( '/\p{L}/u', $plain ) ) {
			return $value;
		}
		if ( $ctx->api ) {
			$token                = "\0baza_text_" . count( $ctx->texts ) . "\0";
			$ctx->texts[]         = $value;
			return $token;
		}
		if ( preg_match( self::LOGICAL, $key ) ) {
			++$ctx->suggested;
			return $value;
		}
		++$ctx->empty;
		--$ctx->filled;
		return '';
	}

	/** An address of this site becomes the address of the page's translation; a page without one and any other address stay. */
	private static function map_url( string $url, string $to ): string {
		$parts = explode( '#', $url, 2 );
		$base  = $parts[0];
		$tail  = isset( $parts[1] ) ? '#' . $parts[1] : '';
		$full  = 0 === strpos( $base, '/' ) && 0 !== strpos( $base, '//' ) ? home_url( $base ) : $base;
		$host  = wp_parse_url( $full, PHP_URL_HOST );
		if ( ! $host || wp_parse_url( home_url(), PHP_URL_HOST ) !== $host ) {
			return $url;
		}
		$id = url_to_postid( $full );
		if ( ! $id ) {
			return $url;
		}
		$twin = Content::existing( $id, $to );
		if ( ! $twin || $twin === $id ) {
			return $url;
		}
		$link = (string) get_permalink( $twin );
		if ( '' === $link ) {
			return $url;
		}
		return ( 0 === strpos( $base, '/' ) ? (string) wp_make_link_relative( $link ) : $link ) . $tail;
	}

	/** Put the translated texts where the tokens are. @param array<int,array<string,mixed>> $blocks @param array<int,string> $done */
	private static function put_texts( array $blocks, array $done ): array {
		$swap = static function ( $value ) use ( &$swap, $done ) {
			if ( is_array( $value ) ) {
				foreach ( $value as $k => $v ) {
					$value[ $k ] = $swap( $v );
				}
				return $value;
			}
			if ( is_string( $value ) && preg_match( "/^\0baza_text_(\d+)\0$/", $value, $m ) ) {
				return (string) ( $done[ (int) $m[1] ] ?? '' );
			}
			return $value;
		};
		foreach ( $blocks as $i => $block ) {
			if ( self::has_data( $block ) ) {
				$blocks[ $i ]['attrs']['data'] = $swap( $block['attrs']['data'] );
			}
			if ( ! empty( $block['innerBlocks'] ) ) {
				$blocks[ $i ]['innerBlocks'] = self::put_texts( $block['innerBlocks'], $done );
			}
		}
		return $blocks;
	}
}
