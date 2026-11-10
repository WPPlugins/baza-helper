<?php
/**
 * Image sync for Elementor pages. A translation made by copying the page keeps the element IDs of the original, so the
 * planner matches elements by ID. A picture control of a widget, section, container or column (image, image box, background,
 * overlay, slides) that is empty in the translation is filled with the original's value; a gallery or carousel that lacks some
 * pictures gets them in the original's order; a whole picture widget that is gone is put back beside its neighbour. A control
 * the translation filled with its own picture is left alone. Text widgets that hold an `<img>` and layouts that no longer line
 * up are reported for a manual decision. Applying changes only those controls and widgets.
 *
 * @package BazaHelper
 */

namespace BazaHelper\MediaSync;

defined( 'ABSPATH' ) || exit;

final class Elementor {

	/** Widgets that are only a picture or pictures: they can be put back whole. */
	private const INSERTABLE = array( 'image', 'image-gallery', 'image-carousel', 'gallery', 'basic-gallery' );

	/** The decoded `_elementor_data` of a post when the page is built with Elementor, else null. @return array<int,array<string,mixed>>|null */
	public static function data( int $post_id ): ?array {
		if ( 'builder' !== (string) get_post_meta( $post_id, '_elementor_edit_mode', true ) ) {
			return null;
		}
		$raw = get_post_meta( $post_id, '_elementor_data', true );
		$data = is_array( $raw ) ? $raw : json_decode( (string) $raw, true );
		return is_array( $data ) && $data ? $data : null;
	}

	// ── Reading controls ─────────────────────────────────────────────────────

	/** @param mixed $value */
	private static function is_media( $value ): bool {
		return is_array( $value ) && array_key_exists( 'url', $value ) && ! is_array( $value['url'] ) && array_key_exists( 'id', $value ) && ! is_array( $value['id'] );
	}

	/** @param mixed $value */
	private static function is_media_list( $value ): bool {
		if ( ! is_array( $value ) || ! $value || ! array_is_list( $value ) ) {
			return false;
		}
		foreach ( $value as $item ) {
			if ( ! self::is_media( $item ) ) {
				return false;
			}
		}
		return true;
	}

	/** @param array<string,mixed> $media @return array{id:int,url:string} */
	private static function ref( array $media ): array {
		return array(
			'id'  => (int) $media['id'],
			'url' => (string) $media['url'],
		);
	}

	/**
	 * The picture controls found in a settings array (repeaters are entered, icons skipped).
	 *
	 * @param array<mixed> $node Settings or a part of them.
	 * @param array<int,mixed> $path Keys that lead to $node; a repeater item is `array( '_id' => ... )`.
	 * @return array<int,array{kind:string,path:array<int,mixed>,refs:array<int,array{id:int,url:string}>,value:mixed}>
	 */
	public static function controls( array $node, array $path = array(), int $depth = 0 ): array {
		$out = array();
		foreach ( $node as $key => $value ) {
			if ( is_string( $key ) && ( 0 === strpos( $key, '__' ) || preg_match( '/icon/i', $key ) ) ) {
				continue;
			}
			$here = array_merge( $path, array( $key ) );
			if ( is_string( $value ) ) {
				if ( false !== stripos( $value, '<img' ) ) {
					$out[] = array(
						'kind'  => 'html',
						'path'  => $here,
						'refs'  => Images::in_html( $value ),
						'value' => $value,
					);
				}
				continue;
			}
			if ( ! is_array( $value ) ) {
				continue;
			}
			if ( self::is_media( $value ) ) {
				$out[] = array(
					'kind'  => 'single',
					'path'  => $here,
					'refs'  => Images::usable( (string) $value['url'], (int) $value['id'] ) ? array( self::ref( $value ) ) : array(),
					'value' => $value,
				);
			} elseif ( self::is_media_list( $value ) ) {
				$out[] = array(
					'kind'  => 'list',
					'path'  => $here,
					'refs'  => array_values( array_filter( array_map( array( self::class, 'ref' ), $value ), static fn( $r ) => Images::usable( $r['url'], $r['id'] ) ) ),
					'value' => $value,
				);
			} elseif ( $depth < 6 ) {
				if ( array_is_list( $value ) ) {
					foreach ( $value as $item ) {
						if ( is_array( $item ) && isset( $item['_id'] ) ) {
							$out = array_merge( $out, self::controls( $item, array_merge( $here, array( array( '_id' => (string) $item['_id'] ) ) ), $depth + 1 ) );
						}
					}
				} else {
					$out = array_merge( $out, self::controls( $value, $here, $depth + 1 ) );
				}
			}
		}
		return $out;
	}

	/** Every picture of a page. @param array<int,array<string,mixed>> $elements @return array<int,array{id:int,url:string}> */
	public static function inventory( array $elements ): array {
		$refs = array();
		foreach ( $elements as $el ) {
			foreach ( self::controls( (array) ( $el['settings'] ?? array() ) ) as $control ) {
				$refs = array_merge( $refs, $control['refs'] );
			}
			$refs = array_merge( $refs, self::inventory( (array) ( $el['elements'] ?? array() ) ) );
		}
		return $refs;
	}

	/** A short name of an element for the preview. @param array<string,mixed> $el */
	private static function brief( array $el ): string {
		$type = (string) ( $el['widgetType'] ?? $el['elType'] ?? 'element' );
		$s    = (array) ( $el['settings'] ?? array() );
		$text = '';
		foreach ( array( 'title', 'title_text', 'editor', 'text', 'description_text' ) as $key ) {
			if ( ! empty( $s[ $key ] ) && is_string( $s[ $key ] ) ) {
				$text = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $s[ $key ] ) ) );
				break;
			}
		}
		return ( '' !== $text ? $type . ': ' . mb_strimwidth( $text, 0, 70, '…' ) : $type ) . ' #' . (string) ( $el['id'] ?? '' );
	}

	/** Where an element is, by ID: the list that holds it (as a path of raw indexes) and its index. @param array<int,array<string,mixed>> $elements @return array<string,array{parent:?string,path:array<int,int>}> */
	private static function index( array $elements, ?string $parent = null, array $path = array() ): array {
		$map = array();
		foreach ( $elements as $i => $el ) {
			$id = (string) ( $el['id'] ?? '' );
			if ( '' === $id ) {
				continue;
			}
			$here        = array_merge( $path, array( (int) $i ) );
			$map[ $id ]  = array(
				'parent' => $parent,
				'path'   => $here,
			);
			$map = array_merge( $map, self::index( (array) ( $el['elements'] ?? array() ), $id, $here ) );
		}
		return $map;
	}

	/** @param array<int,array<string,mixed>> $elements @param array<int,int> $path @return array<string,mixed>|null */
	private static function at( array $elements, array $path ): ?array {
		$cur = null;
		foreach ( $path as $n => $i ) {
			$list = 0 === $n ? $elements : (array) ( $cur['elements'] ?? array() );
			if ( ! isset( $list[ $i ] ) ) {
				return null;
			}
			$cur = $list[ $i ];
		}
		return $cur;
	}

	/** @param array<mixed> $root @param array<int,mixed> $path @return mixed */
	private static function get( array $root, array $path, bool &$found ) {
		$cur   = $root;
		$found = true;
		foreach ( $path as $seg ) {
			if ( ! is_array( $cur ) ) {
				$found = false;
				return null;
			}
			if ( is_array( $seg ) ) {
				$hit = null;
				foreach ( $cur as $item ) {
					if ( is_array( $item ) && (string) ( $item['_id'] ?? '' ) === $seg['_id'] ) {
						$hit = $item;
						break;
					}
				}
				if ( null === $hit ) {
					$found = false;
					return null;
				}
				$cur = $hit;
			} else {
				if ( ! array_key_exists( $seg, $cur ) ) {
					$found = false;
					return null;
				}
				$cur = $cur[ $seg ];
			}
		}
		return $cur;
	}

	// ── Planning ─────────────────────────────────────────────────────────────

	/**
	 * @param array<int,array<string,mixed>> $orig Original `_elementor_data`.
	 * @param array<int,array<string,mixed>> $trans Translation's.
	 * @param array<string,bool> $have Lookup of the pictures the translation has.
	 * @return array{items:array<int,array<string,mixed>>}
	 */
	public static function plan( array $orig, array $trans, array $have, string $seed ): array {
		$c = array(
			'have'  => $have,
			'items' => array(),
			'seed'  => $seed,
			'trans' => $trans,
			'tmap'  => self::index( $trans ),
			'orig_keys' => Images::lookup( self::inventory( $orig ) ),
		);
		self::level( $orig, $trans, $c );
		return array( 'items' => $c['items'] );
	}

	/** @param array{id:int,url:string} $ref */
	private static function absent( array $ref, array $have ): bool {
		return ! Images::present( Images::keys( $ref['id'], $ref['url'] ), $have );
	}

	/**
	 * @param array<string,mixed> $c
	 * @param array{id:int,url:string} $ref
	 * @param array<string,mixed> $extra
	 */
	private static function add_item( array &$c, string $status, array $ref, string $where, string $reason = '', array $extra = array() ): void {
		$keys = Images::keys( $ref['id'], $ref['url'] );
		$op   = $extra['op'] ?? array();
		$at   = $op ? ( $op['id'] ?? '' ) . ':' . wp_json_encode( $op['path'] ?? '' ) : '';
		$c['items'][] = array_merge(
			array(
				'uid'    => md5( $c['seed'] . '|' . ( $keys[0] ?? $ref['url'] ) . '|' . $at ),
				'status' => $status,
				'source' => 'elementor',
				'image'  => Images::describe( $ref['id'], $ref['url'] ),
				'where'  => $where,
				'reason' => $reason,
			),
			$extra
		);
	}

	/**
	 * One list of sibling elements.
	 *
	 * @param array<int,array<string,mixed>> $o_list Original elements.
	 * @param array<int,array<string,mixed>> $t_list The same container's children in the translation.
	 * @param array<string,mixed> $c
	 */
	private static function level( array $o_list, array $t_list, array &$c, ?string $parent = null ): void {
		$t_ids = array();
		foreach ( $t_list as $el ) {
			$t_ids[ (string) ( $el['id'] ?? '' ) ] = $el;
		}
		$ids = array_map( static fn( $el ) => (string) ( $el['id'] ?? '' ), $o_list );
		foreach ( $o_list as $k => $o ) {
			$id = (string) ( $o['id'] ?? '' );
			$t  = $t_ids[ $id ] ?? null;
			if ( null === $t && isset( $c['tmap'][ $id ] ) ) {
				// Moved to another place by the translator: it is still the same element.
				$t = self::at( $c['trans'], $c['tmap'][ $id ]['path'] );
			}
			if ( $t && ( $t['elType'] ?? '' ) === ( $o['elType'] ?? '' ) && ( $t['widgetType'] ?? '' ) === ( $o['widgetType'] ?? '' ) ) {
				self::controls_of( $o, $t, $c );
				if ( ! empty( $o['elements'] ) ) {
					self::level( (array) $o['elements'], (array) ( $t['elements'] ?? array() ), $c, $id );
				}
				continue;
			}
			$missing = array_values( array_filter( self::inventory( array( $o ) ), static fn( $r ) => self::absent( $r, $c['have'] ) ) );
			if ( ! $missing ) {
				continue;
			}
			$type = (string) ( $o['widgetType'] ?? '' );
			$after  = array_reverse( array_slice( $ids, 0, $k ) );
			$before = array_slice( $ids, $k + 1 );
			$anchor = array_values( array_filter( array_merge( $after, $before ), static fn( $i ) => isset( $t_ids[ $i ] ) ) );
			$found  = array_values( array_filter( $after, static fn( $i ) => isset( $t_ids[ $i ] ) || self::planned( $c, $i ) ) );
			if ( ! in_array( $type, self::INSERTABLE, true ) ) {
				foreach ( $missing as $ref ) {
					self::add_item( $c, 'manual', $ref, self::brief( $o ), __( 'The whole block is missing in the translation and it holds more than a picture (text, layout). Rebuild it by hand.', 'baza-helper' ) );
				}
				continue;
			}
			if ( ! $anchor && ! $found ) {
				foreach ( $missing as $ref ) {
					self::add_item( $c, 'manual', $ref, self::brief( $o ), __( 'None of the neighbouring elements exist in the translation, so the place cannot be told reliably.', 'baza-helper' ) );
				}
				continue;
			}
			$prev = $after && isset( $t_ids[ $after[0] ] ) ? self::brief( $t_ids[ $after[0] ] ) : '';
			$next = '';
			foreach ( $before as $i ) {
				if ( isset( $t_ids[ $i ] ) ) {
					$next = self::brief( $t_ids[ $i ] );
					break;
				}
			}
			$s    = (array) ( $o['settings'] ?? array() );
			$note = ! empty( $s['caption'] ) || ! empty( $s['title_text'] ) || ! empty( $s['description_text'] );
			self::add_item(
				$c,
				'insert',
				$missing[0],
				'' !== $prev ? sprintf(
					/* translators: %s: the element the picture goes after, for example "heading: Our rooms #4f2a". */
					__( 'after “%s”', 'baza-helper' ),
					$prev
				) : sprintf(
					/* translators: %s: the element the picture goes before. */
					__( 'before “%s”', 'baza-helper' ),
					$next
				),
				'',
				array(
					'op'      => array(
						'type'   => 'elementor-insert',
						'id'     => $id,
						'parent' => $parent,
						'after'  => $after,
						'before' => $before,
						'unit'   => $o,
					),
					'prev'    => $prev,
					'next'    => $next,
					'caption' => $note,
					'images'  => array_map( static fn( $r ) => Images::describe( $r['id'], $r['url'] ), $missing ),
				)
			);
			$c['planned'][ $id ] = true;
		}
	}

	/** Whether an element was already planned for insertion (so the next one can sit after it). @param array<string,mixed> $c */
	private static function planned( array $c, string $id ): bool {
		return ! empty( $c['planned'][ $id ] );
	}

	/**
	 * Compares the picture controls of two matching elements.
	 *
	 * @param array<string,mixed> $o Original element.
	 * @param array<string,mixed> $t Translation's element.
	 * @param array<string,mixed> $c
	 */
	private static function controls_of( array $o, array $t, array &$c ): void {
		$o_settings = (array) ( $o['settings'] ?? array() );
		$t_settings = (array) ( $t['settings'] ?? array() );
		$id         = (string) $o['id'];
		$name       = self::brief( $t );
		foreach ( self::controls( $o_settings ) as $control ) {
			$path  = $control['path'];
			$label = self::label( $path );
			$where = $name . ' / ' . $label;
			$found = false;
			$mine  = self::get( $t_settings, $path, $found );
			if ( 'html' === $control['kind'] ) {
				// Text fields are compared by picture, wherever it is in the translation.
				$missing = array_values( array_filter( $control['refs'], static fn( $r ) => self::absent( $r, $c['have'] ) ) );
			} elseif ( 'single' === $control['kind'] ) {
				// The element is known by its ID, so an empty control is a missing picture even if the same file is used elsewhere.
				$empty   = ! ( $found && self::is_media( $mine ) && Images::usable( (string) $mine['url'], (int) $mine['id'] ) );
				$same    = ! $empty && $control['refs'] && Images::present( Images::keys( $control['refs'][0]['id'], $control['refs'][0]['url'] ), Images::lookup( array( self::ref( $mine ) ) ) );
				$missing = $control['refs'] && ! $same ? $control['refs'] : array();
			} else {
				$mine_list = $found && self::is_media_list( $mine ) ? array_map( array( self::class, 'ref' ), $mine ) : array();
				$mine_have = Images::lookup( $mine_list );
				$missing   = array_values( array_filter( $control['refs'], static fn( $r ) => self::absent( $r, $mine_have ) ) );
			}
			if ( ! $missing ) {
				continue;
			}
			if ( 'html' === $control['kind'] ) {
				foreach ( $missing as $ref ) {
					self::add_item( $c, 'manual', $ref, $where, __( 'The picture sits inside a text field. Add it by hand.', 'baza-helper' ) );
				}
				continue;
			}
			if ( 'single' === $control['kind'] ) {
				$ref = $missing[0];
				if ( $found && self::is_media( $mine ) && Images::usable( (string) $mine['url'], (int) $mine['id'] ) ) {
					self::add_item( $c, 'replaced', $ref, $where, __( 'The translation uses its own picture here.', 'baza-helper' ) );
					continue;
				}
				$parent_found = false;
				self::get( $t_settings, array_slice( $path, 0, -1 ), $parent_found );
				if ( ! $parent_found ) {
					self::add_item( $c, 'manual', $ref, $where, __( 'The same item does not exist in the translation.', 'baza-helper' ) );
					continue;
				}
				$extra = array();
				$last  = end( $path );
				if ( is_string( $last ) && preg_match( '/^(.*)_image$/', $last, $m ) ) {
					// A background needs its "classic" switch; copy it when the translation has none.
					$switch_key  = $m[1] . '_background';
					$sibling     = array_slice( $path, 0, -1 );
					$sibling[]   = $switch_key;
					$switch_have = false;
					self::get( $t_settings, $sibling, $switch_have );
					$orig_have   = false;
					$switch      = self::get( $o_settings, $sibling, $orig_have );
					if ( ! $switch_have && $orig_have ) {
						$extra[ $switch_key ] = $switch;
					}
				}
				self::add_item(
					$c,
					'insert',
					$ref,
					$where,
					'',
					array(
						'op'     => array(
							'type'  => 'elementor-set',
							'id'    => $id,
							'path'  => $path,
							'value' => $control['value'],
							'extra' => $extra,
						),
						'images' => array( Images::describe( $ref['id'], $ref['url'] ) ),
					)
				);
				continue;
			}
			// A list (gallery, carousel).
			$mine_refs = $mine_list;
			if ( $mine_refs && ! array_filter( $control['refs'], static fn( $r ) => ! self::absent( $r, Images::lookup( $mine_refs ) ) ) ) {
				// Nothing in common: the translator made a gallery of its own.
				foreach ( $missing as $ref ) {
					self::add_item( $c, 'replaced', $ref, $where, __( 'The translation has a gallery of its own here.', 'baza-helper' ) );
				}
				continue;
			}
			if ( $found && ! is_array( $mine ) ) {
				foreach ( $missing as $ref ) {
					self::add_item( $c, 'manual', $ref, $where, __( 'The field of the translation has another shape.', 'baza-helper' ) );
				}
				continue;
			}
			$parent_found = false;
			self::get( $t_settings, array_slice( $path, 0, -1 ), $parent_found );
			if ( ! $found && ! $parent_found ) {
				foreach ( $missing as $ref ) {
					self::add_item( $c, 'manual', $ref, $where, __( 'The same item does not exist in the translation.', 'baza-helper' ) );
				}
				continue;
			}
			$items = $control['value'];
			foreach ( $items as $n => $item ) {
				$ref = self::ref( $item );
				if ( ! Images::usable( $ref['url'], $ref['id'] ) || ! self::absent( $ref, $mine_have ) ) {
					continue;
				}
				$prior = array();
				for ( $p = $n - 1; $p >= 0; $p-- ) {
					$prior[] = Images::keys( (int) $items[ $p ]['id'], (string) $items[ $p ]['url'] );
				}
				self::add_item(
					$c,
					'insert',
					$ref,
					$where,
					'',
					array(
						'op'     => array(
							'type'  => 'elementor-list',
							'id'    => $id,
							'path'  => $path,
							'item'  => $item,
							'after' => $prior,
						),
						'images' => array( Images::describe( $ref['id'], $ref['url'] ) ),
					)
				);
			}
		}
	}

	/** A readable name of a setting path. @param array<int,mixed> $path */
	private static function label( array $path ): string {
		$names = array();
		foreach ( $path as $seg ) {
			$names[] = is_array( $seg ) ? '#' . $seg['_id'] : str_replace( '_', ' ', trim( (string) $seg, '_' ) );
		}
		return implode( ' > ', $names );
	}

	// ── Applying ─────────────────────────────────────────────────────────────

	/**
	 * Writes the chosen operations into a translation's data. Operations go in the original's order; one that cannot find its
	 * place is skipped and left out of `applied`.
	 *
	 * @param array<int,array<string,mixed>> $data Translation's `_elementor_data`.
	 * @param array<int,array<string,mixed>> $ops Operations, each with its `uid`.
	 * @return array{data:array<int,array<string,mixed>>,applied:string[]}
	 */
	public static function apply( array $data, array $ops ): array {
		$applied = array();
		foreach ( $ops as $op ) {
			$ok = false;
			switch ( $op['type'] ?? '' ) {
				case 'elementor-set':
					$ok = self::apply_set( $data, $op );
					break;
				case 'elementor-list':
					$ok = self::apply_list( $data, $op );
					break;
				case 'elementor-insert':
					$ok = self::apply_insert( $data, $op );
					break;
			}
			if ( $ok ) {
				$applied[] = (string) $op['uid'];
			}
		}
		return array(
			'data'    => $data,
			'applied' => $applied,
		);
	}

	/**
	 * Finds an element by ID and hands its position to a callback that may change it.
	 *
	 * @param array<int,array<string,mixed>> $elements
	 */
	private static function edit( array &$elements, string $id, callable $fn ): bool {
		foreach ( $elements as &$el ) {
			if ( (string) ( $el['id'] ?? '' ) === $id ) {
				return (bool) $fn( $el );
			}
			if ( ! empty( $el['elements'] ) && self::edit( $el['elements'], $id, $fn ) ) {
				return true;
			}
		}
		return false;
	}

	/** A reference into settings by path, or null. @param array<mixed> $root @param array<int,mixed> $path @return array<mixed>|null */
	private static function &slot( array &$root, array $path ) {
		$null = null;
		$cur  = &$root;
		foreach ( $path as $seg ) {
			if ( ! is_array( $cur ) ) {
				return $null;
			}
			if ( is_array( $seg ) ) {
				$hit = null;
				foreach ( $cur as $k => $item ) {
					if ( is_array( $item ) && (string) ( $item['_id'] ?? '' ) === $seg['_id'] ) {
						$hit = $k;
						break;
					}
				}
				if ( null === $hit ) {
					return $null;
				}
				$cur = &$cur[ $hit ];
			} else {
				if ( ! array_key_exists( $seg, $cur ) ) {
					if ( $seg === end( $path ) ) {
						$cur[ $seg ] = array();
					} else {
						return $null;
					}
				}
				$cur = &$cur[ $seg ];
			}
		}
		return $cur;
	}

	/** @param array<int,array<string,mixed>> $data @param array<string,mixed> $op */
	private static function apply_set( array &$data, array $op ): bool {
		return self::edit(
			$data,
			(string) $op['id'],
			static function ( array &$el ) use ( $op ): bool {
				$settings = (array) ( $el['settings'] ?? array() );
				$parent   = array_slice( $op['path'], 0, -1 );
				$target   = &self::slot( $settings, $parent );
				if ( ! is_array( $target ) ) {
					return false;
				}
				$last = end( $op['path'] );
				if ( isset( $target[ $last ] ) && self::is_media( $target[ $last ] ) && Images::usable( (string) $target[ $last ]['url'], (int) $target[ $last ]['id'] ) ) {
					return false;
				}
				$target[ $last ] = $op['value'];
				foreach ( (array) $op['extra'] as $key => $value ) {
					if ( ! array_key_exists( $key, $target ) ) {
						$target[ $key ] = $value;
					}
				}
				unset( $target );
				$el['settings'] = $settings;
				return true;
			}
		);
	}

	/** @param array<int,array<string,mixed>> $data @param array<string,mixed> $op */
	private static function apply_list( array &$data, array $op ): bool {
		return self::edit(
			$data,
			(string) $op['id'],
			static function ( array &$el ) use ( $op ): bool {
				$settings = (array) ( $el['settings'] ?? array() );
				$list     = &self::slot( $settings, $op['path'] );
				if ( ! is_array( $list ) || ( $list && ! array_is_list( $list ) ) ) {
					return false;
				}
				$have = Images::lookup( array_map( array( self::class, 'ref' ), array_filter( $list, array( self::class, 'is_media' ) ) ) );
				$item = $op['item'];
				if ( Images::present( Images::keys( (int) $item['id'], (string) $item['url'] ), $have ) ) {
					return false;
				}
				$at = 0;
				foreach ( (array) $op['after'] as $keys ) {
					foreach ( $list as $n => $one ) {
						if ( self::is_media( $one ) && array_intersect( (array) $keys, Images::keys( (int) $one['id'], (string) $one['url'] ) ) ) {
							$at = $n + 1;
							break 2;
						}
					}
				}
				array_splice( $list, $at, 0, array( $item ) );
				unset( $list );
				$el['settings'] = $settings;
				return true;
			}
		);
	}

	/** @param array<int,array<string,mixed>> $data @param array<string,mixed> $op */
	private static function apply_insert( array &$data, array $op ): bool {
		$put = static function ( array &$list ) use ( $op ): bool {
			$ids = array_map( static fn( $el ) => (string) ( $el['id'] ?? '' ), $list );
			if ( in_array( (string) $op['id'], $ids, true ) ) {
				return false;
			}
			foreach ( (array) $op['after'] as $id ) {
				$n = array_search( (string) $id, $ids, true );
				if ( false !== $n ) {
					array_splice( $list, $n + 1, 0, array( $op['unit'] ) );
					return true;
				}
			}
			foreach ( (array) $op['before'] as $id ) {
				$n = array_search( (string) $id, $ids, true );
				if ( false !== $n ) {
					array_splice( $list, $n, 0, array( $op['unit'] ) );
					return true;
				}
			}
			return false;
		};
		if ( null === $op['parent'] ) {
			return $put( $data );
		}
		return self::edit(
			$data,
			(string) $op['parent'],
			static function ( array &$el ) use ( $put ): bool {
				$list = (array) ( $el['elements'] ?? array() );
				if ( ! $put( $list ) ) {
					return false;
				}
				$el['elements'] = $list;
				return true;
			}
		);
	}
}
