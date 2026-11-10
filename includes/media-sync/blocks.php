<?php
/**
 * Image sync for block and classic content. Both contents are read into the same shape: a list of blocks, where a classic page
 * is cut into paragraphs (chunks between blank lines). The pictures of the original are compared with the translation; where one
 * is missing the planner looks for the same place in the translation: the blocks that carry text must line up one to one (same
 * kind, same order) and the picture goes into the same gap between them. When they do not line up the picture is reported for a
 * manual decision, nothing is guessed. Applying only adds the missing block (or chunk), the rest of the translation is not
 * rewritten, and when the content would not survive being parsed and written back unchanged nothing is inserted.
 *
 * @package BazaHelper
 */

namespace BazaHelper\MediaSync;

defined( 'ABSPATH' ) || exit;

final class Blocks {

	/** The whitespace between top-level blocks. */
	private const GAP = "\n\n";

	/**
	 * Reads a content into blocks.
	 *
	 * @return array{mode:string,blocks:array<int,array<string,mixed>>,lossless:bool}
	 */
	public static function load( string $content ): array {
		if ( false !== strpos( $content, '<!-- wp:' ) ) {
			$blocks = parse_blocks( $content );
			return array(
				'mode'     => 'blocks',
				'blocks'   => $blocks,
				'lossless' => serialize_blocks( $blocks ) === $content,
			);
		}
		$parts  = preg_split( '/(\R[ \t]*\R\s*)/', $content, -1, PREG_SPLIT_DELIM_CAPTURE );
		$blocks = array();
		$count  = count( (array) $parts );
		for ( $i = 0; $i < $count; $i += 2 ) {
			$blocks[] = self::chunk( (string) $parts[ $i ], (string) ( $parts[ $i + 1 ] ?? '' ) );
		}
		return array(
			'mode'     => 'classic',
			'blocks'   => $blocks,
			'lossless' => true,
		);
	}

	/** @return array<string,mixed> */
	private static function chunk( string $html, string $sep ): array {
		return array(
			'blockName'    => null,
			'attrs'        => array(),
			'innerBlocks'  => array(),
			'innerHTML'    => $html,
			'innerContent' => array( $html ),
			'_sep'         => $sep,
		);
	}

	/** @param array<int,array<string,mixed>> $blocks */
	private static function write( array $blocks, string $mode ): string {
		if ( 'blocks' === $mode ) {
			return serialize_blocks( $blocks );
		}
		$out = '';
		foreach ( $blocks as $block ) {
			$out .= (string) $block['innerHTML'] . (string) ( $block['_sep'] ?? '' );
		}
		return $out;
	}

	// ── Reading blocks into nodes ────────────────────────────────────────────

	/** The HTML a block holds itself, without its inner blocks. @param array<string,mixed> $block */
	private static function own_html( array $block ): string {
		$parts = isset( $block['innerContent'] ) && is_array( $block['innerContent'] ) ? $block['innerContent'] : array( (string) ( $block['innerHTML'] ?? '' ) );
		return implode( '', array_filter( $parts, 'is_string' ) );
	}

	/** @param array<string,mixed> $block */
	private static function brief( array $block ): string {
		$name  = (string) ( $block['blockName'] ?? '' );
		$text  = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( self::own_html( $block ) ) ) );
		$label = '' !== $name ? (string) preg_replace( '#^core/#', '', $name ) : 'text';
		return '' !== $text ? $label . ': ' . mb_strimwidth( $text, 0, 70, '…' ) : $label;
	}

	/** @param array<string,mixed> $block */
	private static function ignorable( array $block ): bool {
		return empty( $block['blockName'] ) && '' === trim( (string) ( $block['innerHTML'] ?? '' ) ) && empty( $block['innerBlocks'] );
	}

	/** @param array<int,array{id:int,url:string}> $refs @return array<int,array{id:int,url:string}> */
	private static function add_ref( array $refs, int $id, string $url ): array {
		if ( ! Images::usable( $url, $id ) ) {
			return $refs;
		}
		$keys = Images::keys( $id, $url );
		foreach ( $refs as $ref ) {
			if ( array_intersect( $keys, Images::keys( (int) $ref['id'], (string) $ref['url'] ) ) ) {
				return $refs;
			}
		}
		$refs[] = array(
			'id'  => $id,
			'url' => $url,
		);
		return $refs;
	}

	/**
	 * One block as the planner sees it.
	 *
	 * kind: `image` is a unit that can be inserted whole (an image block, a chunk that holds only pictures), `gallery` a unit made
	 * of image blocks, `struct` anything that carries text or layout: those are the anchors.
	 *
	 * @param array<string,mixed> $block Block.
	 * @return array<string,mixed>
	 */
	private static function node( array $block, int $index, string $mode ): array {
		$name  = (string) ( $block['blockName'] ?? '' );
		$attrs = is_array( $block['attrs'] ?? null ) ? $block['attrs'] : array();
		$html  = self::own_html( $block );
		$node  = array(
			'i'        => $index,
			'kind'     => 'struct',
			'sig'      => '' !== $name ? $name : 'html',
			'refs'     => array(),
			'children' => array(),
			'block'    => $block,
			'brief'    => self::brief( $block ),
			'caption'  => false !== stripos( $html, '<figcaption' ),
		);
		$imgs  = Images::in_html( $html );
		if ( 'core/image' === $name ) {
			$refs = array();
			foreach ( $imgs as $img ) {
				$refs = self::add_ref( $refs, (int) ( $attrs['id'] ?? $img['id'] ), '' !== $img['url'] ? $img['url'] : (string) ( $attrs['url'] ?? '' ) );
			}
			if ( ! $imgs && ! empty( $attrs['id'] ) ) {
				$refs = self::add_ref( $refs, (int) $attrs['id'], (string) ( $attrs['url'] ?? '' ) );
			}
			$node['kind'] = 'image';
			$node['refs'] = $refs;
			return $node;
		}
		if ( 'core/gallery' === $name && ! empty( $block['innerBlocks'] ) ) {
			$node['children'] = self::nodes( $block['innerBlocks'], $mode );
			$node['kind']     = 'gallery';
			$node['sig']      = 'core/gallery';
			return $node;
		}
		if ( 'classic' === $mode ) {
			if ( $imgs && '' === trim( wp_strip_all_tags( $html ) ) ) {
				foreach ( $imgs as $img ) {
					$node['refs'] = self::add_ref( $node['refs'], $img['id'], $img['url'] );
				}
				$node['kind'] = 'image';
				return $node;
			}
			$node['sig'] = 'p';
		}
		if ( 'core/heading' === $name ) {
			$node['sig'] = 'core/heading:' . (int) ( $attrs['level'] ?? 2 );
		}
		$refs = array();
		if ( 'core/cover' === $name ) {
			$refs = self::add_ref( $refs, (int) ( $attrs['id'] ?? 0 ), (string) ( $attrs['url'] ?? '' ) );
		} elseif ( 'core/media-text' === $name && 'video' !== ( $attrs['mediaType'] ?? 'image' ) ) {
			$refs = self::add_ref( $refs, (int) ( $attrs['mediaId'] ?? 0 ), (string) ( $attrs['mediaUrl'] ?? '' ) );
		}
		foreach ( $imgs as $img ) {
			$refs = self::add_ref( $refs, $img['id'], $img['url'] );
		}
		$node['refs']     = $refs;
		$node['children'] = self::nodes( (array) ( $block['innerBlocks'] ?? array() ), $mode );
		return $node;
	}

	/** @param array<int,array<string,mixed>> $blocks @return array<int,array<string,mixed>> */
	private static function nodes( array $blocks, string $mode ): array {
		$out = array();
		foreach ( $blocks as $i => $block ) {
			if ( ! self::ignorable( $block ) ) {
				$out[] = self::node( $block, (int) $i, $mode );
			}
		}
		return $out;
	}

	/** Every picture in a list of nodes, inner nodes included. @param array<int,array<string,mixed>> $nodes @return array<int,array{id:int,url:string}> */
	private static function collect( array $nodes ): array {
		$refs = array();
		foreach ( $nodes as $node ) {
			$refs = array_merge( $refs, $node['refs'], self::collect( $node['children'] ) );
		}
		return $refs;
	}

	/** The pictures of a content. @return array<int,array{id:int,url:string}> */
	public static function inventory( string $content ): array {
		$loaded = self::load( $content );
		return self::collect( self::nodes( $loaded['blocks'], $loaded['mode'] ) );
	}

	// ── Planning ─────────────────────────────────────────────────────────────

	/**
	 * What is missing from the translation and where it would go.
	 *
	 * @param array<string,bool> $have Lookup of the pictures the translation has (any source).
	 * @return array{items:array<int,array<string,mixed>>,lossless:bool}
	 */
	public static function plan( string $orig_content, string $trans_content, array $have, string $seed ): array {
		$o = self::load( $orig_content );
		$t = self::load( $trans_content );
		$c = array(
			'have'  => $have,
			'items' => array(),
			'seed'  => $seed,
			'mode'  => $t['mode'],
			'blocks' => $t['blocks'],
			'orig_keys' => Images::lookup( self::collect( self::nodes( $o['blocks'], $o['mode'] ) ) ),
		);
		$on = self::nodes( $o['blocks'], $o['mode'] );
		$tn = self::nodes( $t['blocks'], $t['mode'] );
		if ( $o['mode'] !== $t['mode'] ) {
			self::report_manual( $on, $c, __( 'The original and the translation are built differently (blocks and classic text), so there is no place to compare.', 'baza-helper' ) );
		} elseif ( ! $t['lossless'] ) {
			self::report_manual( $on, $c, __( 'The translation\'s markup would be rewritten when saved, so it is left alone.', 'baza-helper' ) );
		} else {
			self::level( $on, $tn, array(), $c );
		}
		return array(
			'items'    => $c['items'],
			'lossless' => $t['lossless'],
		);
	}

	/** Emits a manual item for every missing picture below these nodes. @param array<int,array<string,mixed>> $nodes @param array<string,mixed> $c */
	private static function report_manual( array $nodes, array &$c, string $reason ): void {
		foreach ( $nodes as $node ) {
			foreach ( $node['refs'] as $ref ) {
				if ( ! Images::present( Images::keys( $ref['id'], $ref['url'] ), $c['have'] ) ) {
					self::add_item( $c, 'manual', $ref, $node['kind'], '', $reason );
				}
			}
			self::report_manual( $node['children'], $c, $reason );
		}
	}

	/**
	 * @param array<string,mixed> $c
	 * @param array{id:int,url:string} $ref
	 * @param array<string,mixed> $extra
	 */
	private static function add_item( array &$c, string $status, array $ref, string $kind, string $where, string $reason = '', array $extra = array() ): void {
		$keys = Images::keys( (int) $ref['id'], (string) $ref['url'] );
		$op   = $extra['op'] ?? array();
		$at   = $op ? implode( '/', $op['path'] ) . ':' . $op['index'] : '';
		$c['items'][] = array_merge(
			array(
				'uid'    => md5( $c['seed'] . '|' . ( $keys[0] ?? $ref['url'] ) . '|' . $at ),
				'status' => $status,
				'source' => 'gallery' === $kind ? 'gallery' : ( 'image' === $kind ? 'block' : 'inline' ),
				'image'  => Images::describe( (int) $ref['id'], (string) $ref['url'] ),
				'where'  => $where,
				'reason' => $reason,
			),
			$extra
		);
	}

	/** @param array<string,mixed> $node */
	private static function missing( array $node, array $have ): array {
		$out = array();
		foreach ( self::collect( array( $node ) ) as $ref ) {
			if ( ! Images::present( Images::keys( $ref['id'], $ref['url'] ), $have ) ) {
				$out[] = $ref;
			}
		}
		return $out;
	}

	/**
	 * One level of siblings.
	 *
	 * @param array<int,array<string,mixed>> $on Original nodes.
	 * @param array<int,array<string,mixed>> $tn Translation nodes.
	 * @param int[] $path Raw indexes of the containers that lead here.
	 * @param array<string,mixed> $c Context.
	 */
	private static function level( array $on, array $tn, array $path, array &$c ): void {
		$o_struct = array_values( array_filter( $on, static fn( $n ) => 'struct' === $n['kind'] ) );
		$t_struct = array_values( array_filter( $tn, static fn( $n ) => 'struct' === $n['kind'] ) );
		$aligned  = array_column( $o_struct, 'sig' ) === array_column( $t_struct, 'sig' );
		if ( ! $aligned ) {
			self::report_manual( $on, $c, __( 'The text blocks around it are not the same in the translation (another number or order), so the place cannot be told reliably.', 'baza-helper' ) );
			return;
		}
		if ( $path && ! $tn ) {
			self::report_manual( $on, $c, __( 'The matching block in the translation is empty, so there is nothing to anchor to.', 'baza-helper' ) );
			return;
		}
		// Anchors with a picture of their own (cover, media and text, a picture inside a paragraph) and the blocks inside them.
		foreach ( $o_struct as $k => $o ) {
			$t = $t_struct[ $k ];
			$own_missing = array();
			foreach ( $o['refs'] as $ref ) {
				if ( ! Images::present( Images::keys( $ref['id'], $ref['url'] ), $c['have'] ) ) {
					$own_missing[] = $ref;
				}
			}
			foreach ( $own_missing as $ref ) {
				if ( $t['refs'] ) {
					self::add_item( $c, 'replaced', $ref, 'struct', $t['brief'], __( 'The translation uses its own picture here.', 'baza-helper' ) );
				} else {
					self::add_item( $c, 'manual', $ref, 'struct', $t['brief'], __( 'The picture sits inside a text or layout block (cover, media and text, a paragraph). Add it by hand.', 'baza-helper' ) );
				}
			}
			if ( $o['children'] ) {
				self::level( $o['children'], $t['children'], array_merge( $path, array( $t['i'] ) ), $c );
			}
		}
		// Units in the gaps between anchors.
		$o_slots = self::slots( $on );
		$t_slots = self::slots( $tn );
		foreach ( $o_slots as $slot => $units ) {
			$anchor = $slot > 0 ? $t_struct[ $slot - 1 ]['i'] : -1;
			self::slot( $units, $t_slots[ $slot ] ?? array(), $anchor, $tn, $path, $c );
		}
	}

	/** Units grouped by how many anchors come before them. @param array<int,array<string,mixed>> $nodes @return array<int,array<int,array<string,mixed>>> */
	private static function slots( array $nodes ): array {
		$slots = array( 0 => array() );
		$n     = 0;
		foreach ( $nodes as $node ) {
			if ( 'struct' === $node['kind'] ) {
				++$n;
				$slots[ $n ] = array();
			} else {
				$slots[ $n ][] = $node;
			}
		}
		return $slots;
	}

	/**
	 * @param array<int,array<string,mixed>> $units Original units of one gap.
	 * @param array<int,array<string,mixed>> $t_units Translation units of the same gap.
	 * @param array<int,array<string,mixed>> $tn All translation nodes of the level (for the text around the place).
	 * @param int[] $path
	 * @param array<string,mixed> $c
	 */
	private static function slot( array $units, array $t_units, int $anchor, array $tn, array $path, array &$c ): void {
		if ( ! $units ) {
			return;
		}
		// Pictures of the translation that the original does not have: its own, they stand in for what is missing here.
		$extras = array();
		foreach ( $t_units as $tu ) {
			$refs = self::collect( array( $tu ) );
			if ( $refs && ! Images::present( Images::keys( $refs[0]['id'], $refs[0]['url'] ), $c['orig_keys'] ) ) {
				$extras[] = $tu;
			}
		}
		$cursor = $anchor;
		foreach ( $units as $u ) {
			$refs    = self::collect( array( $u ) );
			$missing = self::missing( $u, $c['have'] );
			$matched = self::match( $u, $t_units );
			if ( ! $missing ) {
				if ( $matched ) {
					$cursor = $matched['i'];
				}
				continue;
			}
			if ( 'gallery' === $u['kind'] && count( $missing ) < count( $refs ) ) {
				// A gallery that is there but short of some pictures: add them to that gallery.
				if ( $matched && 'gallery' === $matched['kind'] ) {
					self::level( $u['children'], $matched['children'], array_merge( $path, array( $matched['i'] ) ), $c );
					$cursor = $matched['i'];
				} else {
					foreach ( $missing as $ref ) {
						self::add_item( $c, 'manual', $ref, 'gallery', '', __( 'The pictures of this gallery are spread over the translation, there is no gallery to add to.', 'baza-helper' ) );
					}
				}
				continue;
			}
			if ( 'image' === $u['kind'] && count( $missing ) < count( $refs ) ) {
				foreach ( $missing as $ref ) {
					self::add_item( $c, 'manual', $ref, 'image', '', __( 'The block holds several pictures and only some are in the translation.', 'baza-helper' ) );
				}
				continue;
			}
			// The whole unit is absent.
			if ( $extras ) {
				$own = array_shift( $extras );
				foreach ( $missing as $ref ) {
					self::add_item( $c, 'replaced', $ref, $u['kind'], $own['brief'], __( 'The translation uses its own picture here.', 'baza-helper' ) );
				}
				$cursor = $own['i'];
				continue;
			}
			$index = $cursor + 1;
			$prev  = self::neighbour( $tn, $cursor, -1 );
			$next  = self::neighbour( $tn, $cursor, 1 );
			$where = $prev ? sprintf(
				/* translators: %s: the block the picture goes after, for example "heading: Our rooms". */
				__( 'after “%s”', 'baza-helper' ),
				$prev
			) : ( $next ? sprintf(
				/* translators: %s: the block the picture goes before. */
				__( 'before “%s”', 'baza-helper' ),
				$next
			) : __( 'at the start', 'baza-helper' ) );
			$op = array(
				'type'  => 'blocks',
				'path'  => $path,
				'index' => $index,
				'unit'  => $u['block'],
				'kind'  => $u['kind'],
				'inner' => ! empty( $path ),
			);
			self::add_item(
				$c,
				'insert',
				$missing[0],
				$u['kind'],
				$where,
				'',
				array(
					'op'      => $op,
					'prev'    => $prev,
					'next'    => $next,
					'caption' => $u['caption'],
					'images'  => array_map( static fn( $ref ) => Images::describe( (int) $ref['id'], (string) $ref['url'] ), $missing ),
				)
			);
		}
	}

	/** The translation unit that holds the same picture as an original unit. @param array<string,mixed> $u @param array<int,array<string,mixed>> $t_units @return array<string,mixed>|null */
	private static function match( array $u, array $t_units ): ?array {
		$wanted = array();
		foreach ( self::collect( array( $u ) ) as $ref ) {
			$wanted = array_merge( $wanted, Images::keys( $ref['id'], $ref['url'] ) );
		}
		foreach ( $t_units as $tu ) {
			foreach ( self::collect( array( $tu ) ) as $ref ) {
				if ( array_intersect( $wanted, Images::keys( $ref['id'], $ref['url'] ) ) ) {
					return $tu;
				}
			}
		}
		return null;
	}

	/** Text of the block before or after a raw index among the translation's nodes, '' when there is none. @param array<int,array<string,mixed>> $tn */
	private static function neighbour( array $tn, int $raw, int $dir ): string {
		$found = null;
		foreach ( $tn as $node ) {
			if ( $dir < 0 && $node['i'] <= $raw ) {
				$found = $node;
			}
			if ( $dir > 0 && $node['i'] > $raw ) {
				$found = $node;
				break;
			}
		}
		return $found ? (string) $found['brief'] : '';
	}

	// ── Applying ─────────────────────────────────────────────────────────────

	/**
	 * Writes the chosen insertions into a translation's content and returns the new content (null when nothing could be done).
	 *
	 * @param array<int,array<string,mixed>> $ops Operations of the chosen items.
	 */
	public static function apply( string $content, array $ops ): ?string {
		$loaded = self::load( $content );
		if ( ! $loaded['lossless'] ) {
			return null;
		}
		$ops = array_values( array_filter( $ops, static fn( $op ) => 'blocks' === ( $op['type'] ?? '' ) ) );
		if ( ! $ops ) {
			return null;
		}
		// Operations that land in the same gap are one splice; deeper and later gaps first, so earlier indexes stay valid.
		$groups = array();
		foreach ( $ops as $op ) {
			$key              = wp_json_encode( array_merge( $op['path'], array( $op['index'] ) ) );
			$groups[ $key ][] = $op;
		}
		uksort(
			$groups,
			static function ( $a, $b ) {
				$a = json_decode( $a, true );
				$b = json_decode( $b, true );
				$n = min( count( $a ), count( $b ) );
				for ( $i = 0; $i < $n; $i++ ) {
					if ( $a[ $i ] !== $b[ $i ] ) {
						return $b[ $i ] <=> $a[ $i ];
					}
				}
				return count( $b ) <=> count( $a );
			}
		);
		$blocks = $loaded['blocks'];
		foreach ( $groups as $group ) {
			$first = $group[0];
			$list  = &$blocks;
			$owner = null;
			foreach ( $first['path'] as $step ) {
				if ( ! isset( $list[ $step ] ) ) {
					return null;
				}
				$owner = &$list[ $step ];
				$list  = &$owner['innerBlocks'];
			}
			$units = array_map( static fn( $op ) => $op['unit'], $group );
			if ( ! self::splice( $list, $owner, (int) $first['index'], $units, $loaded['mode'] ) ) {
				return null;
			}
			unset( $list, $owner );
		}
		return self::write( $blocks, $loaded['mode'] );
	}

	/**
	 * @param array<int,array<string,mixed>> $list The blocks of the container, by reference.
	 * @param array<string,mixed>|null $owner The container block (null at the top level), by reference.
	 * @param array<int,array<string,mixed>> $units Blocks to put in.
	 */
	private static function splice( array &$list, ?array &$owner, int $index, array $units, string $mode ): bool {
		$count = count( $list );
		if ( 'classic' === $mode ) {
			foreach ( $units as &$unit ) {
				$unit['_sep'] = self::GAP;
			}
			unset( $unit );
			if ( $index >= $count ) {
				$units[ count( $units ) - 1 ]['_sep'] = '';
				if ( $count && '' === (string) ( $list[ $count - 1 ]['_sep'] ?? '' ) ) {
					$list[ $count - 1 ]['_sep'] = self::GAP;
				}
			}
			array_splice( $list, $index, 0, $units );
			return true;
		}
		if ( null === $owner ) {
			// Top level: blocks are separated by whitespace blocks of their own.
			$gap = array(
				'blockName'    => null,
				'attrs'        => array(),
				'innerBlocks'  => array(),
				'innerHTML'    => self::GAP,
				'innerContent' => array( self::GAP ),
			);
			$put = array();
			foreach ( $units as $unit ) {
				if ( 0 === $index ) {
					array_push( $put, $unit, $gap );
				} else {
					array_push( $put, $gap, $unit );
				}
			}
			array_splice( $list, $index, 0, $put );
			return true;
		}
		// Inside a block the serializer follows `innerContent`: one null stands for each inner block.
		if ( ! $count || empty( $owner['innerContent'] ) ) {
			return false;
		}
		$nulls = array_keys( array_filter( $owner['innerContent'], 'is_null' ) );
		if ( count( $nulls ) !== $count ) {
			return false;
		}
		$piece = array();
		foreach ( $units as $unit ) {
			array_push( $piece, null, "\n" );
		}
		if ( $index >= $count ) {
			array_unshift( $piece, "\n" );
			array_pop( $piece );
			array_splice( $owner['innerContent'], $nulls[ $count - 1 ] + 1, 0, $piece );
		} else {
			array_splice( $owner['innerContent'], $nulls[ $index ], 0, $piece );
		}
		array_splice( $list, $index, 0, $units );
		return true;
	}
}
