<?php
/**
 * Translations of terms (categories, tags and other taxonomies) with any multilingual plugin: who keeps the link, the language of a term, the
 * group of translations, saving a group and taking a term out of it. The same four ways the posts have (`Content::linker()`):
 *
 *  - polylang: `pll_*_term_*` functions and the `term_translations` taxonomy.
 *  - wpml: the `icl_translations` row of the term (`tax_<taxonomy>`, keyed by the term TAXONOMY id, not the term id), through WPML's filters.
 *  - custom: the driver of the site (`baza_helper_translation_driver`) when it has the term keys (`term_language`, `term_translations`,
 *    `link_terms`; optional `set_term_language`, `unlink_term`, `translated_taxonomy`).
 *  - own: the Helper's own link in term meta (`_baza_helper_translated_from` = the first term of the group, `_baza_helper_translated_lang`), for
 *    a site whose languages are set in the Translate tool only, and for a driver that has no term keys.
 *
 * Only the link (and, for `own`, the language mark) is ever written: never a name, slug, description, parent, SEO or the posts of a term.
 *
 * @package BazaHelper
 */

namespace BazaHelper\Translate;

defined( 'ABSPATH' ) || exit;

final class TermLinker {

	private const FROM = '_baza_helper_translated_from';
	private const LANG = '_baza_helper_translated_lang';

	/** polylang, wpml, custom, own, or '' when the site has no languages to link. */
	public static function backend(): string {
		if ( Content::driver_callable( 'term_translations' ) && Content::driver_callable( 'link_terms' ) ) {
			return 'custom';
		}

		if ( function_exists( 'pll_save_term_translations' ) && function_exists( 'pll_get_term_translations' ) ) {
			return 'polylang';
		}

		if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			return 'wpml';
		}

		return Content::is_multilingual() ? 'own' : '';
	}

	/** The name of whatever keeps the links of terms. */
	public static function name(): string {
		switch ( self::backend() ) {
			case 'polylang':
				return 'Polylang';
			case 'wpml':
				return 'WPML';
			case 'custom':
				return __( 'Translation plugin', 'baza-helper' );
			default:
				return 'Baza Helper';
		}
	}

	/** Whether the terms of a taxonomy have translations. */
	public static function translated( string $taxonomy ): bool {
		switch ( self::backend() ) {
			case 'polylang':
				return function_exists( 'pll_is_translated_taxonomy' ) && (bool) pll_is_translated_taxonomy( $taxonomy );
			case 'wpml':
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
				return (bool) apply_filters( 'wpml_is_translated_taxonomy', null, $taxonomy );
			case 'custom':
				$via = Content::driver_callable( 'translated_taxonomy' );

				return $via ? (bool) $via( $taxonomy ) : true;
			case 'own':
				return true;
		}

		return false;
	}

	/** Whether a term with no language can be given one by a link (the Helper's own link only: the other plugins own the language of a term). */
	public static function assigns_language(): bool {
		return 'own' === self::backend();
	}

	/** The language of a term ('' when it has none). */
	public static function language( int $term_id ): string {
		switch ( self::backend() ) {
			case 'custom':
				$via = Content::driver_callable( 'term_language' );

				return $via ? (string) $via( $term_id ) : '';
			case 'polylang':
				return function_exists( 'pll_get_term_language' ) ? (string) pll_get_term_language( $term_id, 'slug' ) : '';
			case 'wpml':
				$ttid = self::ttid( $term_id );
				$type = self::wpml_type( $term_id );

				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
				return $ttid ? (string) apply_filters( 'wpml_element_language_code', null, array( 'element_id' => $ttid, 'element_type' => $type ) ) : '';
			case 'own':
				return (string) get_term_meta( $term_id, self::LANG, true );
		}

		return '';
	}

	/**
	 * The group of translations of a term, language => term id, the term itself included; an empty array when it is not linked to another term.
	 *
	 * @return array<string,int>
	 */
	public static function group( int $term_id ): array {
		$group = array();

		switch ( self::backend() ) {
			case 'custom':
				$via   = Content::driver_callable( 'term_translations' );
				$found = $via ? (array) $via( $term_id ) : array();
				break;
			case 'polylang':
				$found = function_exists( 'pll_get_term_translations' ) ? (array) pll_get_term_translations( $term_id ) : array();
				break;
			case 'wpml':
				$found = self::wpml_group( $term_id );
				break;
			case 'own':
				$found = self::own_group( $term_id );
				break;
			default:
				$found = array();
		}

		foreach ( $found as $lang => $id ) {
			if ( (int) $id > 0 && '' !== (string) $lang ) {
				$group[ (string) $lang ] = (int) $id;
			}
		}

		return count( $group ) > 1 ? $group : array();
	}

	/** Gives a term a language. */
	public static function set_language( int $term_id, string $lang ): void {
		if ( '' === $lang || ! $term_id ) {
			return;
		}

		switch ( self::backend() ) {
			case 'custom':
				$via = Content::driver_callable( 'set_term_language' );

				if ( $via ) {
					$via( $term_id, $lang );
				}

				return;
			case 'polylang':
				if ( function_exists( 'pll_set_term_language' ) ) {
					pll_set_term_language( $term_id, $lang );
				}

				return;
			case 'wpml':
				self::wpml_set( $term_id, $lang, null, null );

				return;
			case 'own':
				update_term_meta( $term_id, self::LANG, $lang );

				return;
		}
	}

	/** Takes the language mark away (the Helper's own link only: it is the only plugin that has such a mark of its own to remove). */
	public static function clear_language( int $term_id ): void {
		if ( 'own' === self::backend() ) {
			delete_term_meta( $term_id, self::LANG );
		}
	}

	/**
	 * Saves a group of translations as it is given, language => term id. Terms that are in another group leave it for this one.
	 *
	 * @param array<string,int> $group At least two terms in two languages.
	 */
	public static function save( array $group ): bool {
		if ( count( $group ) < 2 ) {
			return false;
		}

		$group = array_map( 'intval', $group );

		switch ( self::backend() ) {
			case 'custom':
				$via = Content::driver_callable( 'link_terms' );

				if ( ! $via ) {
					return false;
				}

				$via( $group );

				return true;
			case 'polylang':
				pll_save_term_translations( $group );

				return true;
			case 'wpml':
				return self::wpml_save( $group );
			case 'own':
				self::own_save( $group );

				return true;
		}

		return false;
	}

	/** Takes a term out of its group of translations; the others stay linked. It keeps its language. */
	public static function detach( int $term_id ): void {
		if ( ! $term_id ) {
			return;
		}

		switch ( self::backend() ) {
			case 'custom':
				$via = Content::driver_callable( 'unlink_term' );

				if ( $via ) {
					$via( $term_id );

					return;
				}

				$link = Content::driver_callable( 'link_terms' );
				$lang = self::language( $term_id );

				// Like the posts: a group of one takes the term out.
				if ( $link && '' !== $lang ) {
					$link( array( $lang => $term_id ) );
				}

				return;
			case 'polylang':
				Content::polylang_detach_term( $term_id );

				return;
			case 'wpml':
				$lang = self::language( $term_id );

				if ( '' !== $lang ) {
					self::wpml_set( $term_id, $lang, null, null );
				}

				return;
			case 'own':
				self::own_detach( $term_id );

				return;
		}
	}

	// ── WPML ────────────────────────────────────────────────────────────────

	/** WPML keeps a term by its term TAXONOMY id. */
	private static function ttid( int $term_id ): int {
		$term = get_term( $term_id );

		return $term instanceof \WP_Term ? (int) $term->term_taxonomy_id : 0;
	}

	private static function wpml_type( int $term_id ): string {
		$term = get_term( $term_id );

		return 'tax_' . ( $term instanceof \WP_Term ? $term->taxonomy : '' );
	}

	/** @return array<string,int> */
	private static function wpml_group( int $term_id ): array {
		$ttid = self::ttid( $term_id );
		$type = self::wpml_type( $term_id );
		$out  = array();

		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filters.
		$trid = $ttid ? apply_filters( 'wpml_element_trid', null, $ttid, $type ) : null;

		if ( ! $trid ) {
			return $out;
		}

		foreach ( (array) apply_filters( 'wpml_get_element_translations', array(), $trid, $type ) as $lang => $row ) {
			$row   = (object) $row;
			$found = isset( $row->element_id ) ? get_term_by( 'term_taxonomy_id', (int) $row->element_id ) : false;

			if ( $found instanceof \WP_Term ) {
				$out[ (string) ( $row->language_code ?? $lang ) ] = (int) $found->term_id;
			}
		}
		// phpcs:enable

		return $out;
	}

	/**
	 * Gives a term its place in WPML: a language and a group (`$trid` null = a group of its own).
	 *
	 * @param int|null    $trid   The group.
	 * @param string|null $source The language the translation was made from.
	 */
	private static function wpml_set( int $term_id, string $lang, ?int $trid, ?string $source ): void {
		$ttid = self::ttid( $term_id );

		if ( ! $ttid ) {
			return;
		}

		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own action.
		do_action(
			'wpml_set_element_language_details',
			array(
				'element_id'           => $ttid,
				'element_type'         => self::wpml_type( $term_id ),
				'trid'                 => $trid,
				'language_code'        => $lang,
				'source_language_code' => $source,
			)
		);
		// phpcs:enable
	}

	/** @param array<string,int> $group Language => term id. */
	private static function wpml_save( array $group ): bool {
		$first = (int) reset( $group );
		$from  = (string) key( $group );
		$type  = self::wpml_type( $first );
		$trid  = null;

		// The group is the one a member belongs to already (the first one that has a group). A term WPML does not know yet gets a group of its
		// own when it is registered, and the group it gets is what the others are put in.
		foreach ( $group as $term_id ) {
			$ttid = self::ttid( (int) $term_id );
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
			$have = $ttid ? apply_filters( 'wpml_element_trid', null, $ttid, $type ) : null;

			if ( $have ) {
				$trid = (int) $have;
				break;
			}
		}

		// A term that is in the group now and not in the saved one leaves it (a group is saved as it is given, like Polylang does).
		foreach ( $group as $term_id ) {
			foreach ( self::wpml_group( (int) $term_id ) as $other ) {
				if ( ! in_array( (int) $other, $group, true ) ) {
					self::detach( (int) $other );
				}
			}
		}

		foreach ( $group as $lang => $term_id ) {
			self::wpml_set( (int) $term_id, (string) $lang, $trid, (int) $term_id === $first ? null : $from );

			if ( ! $trid ) {
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
				$trid = (int) apply_filters( 'wpml_element_trid', null, self::ttid( $first ), $type );
			}
		}

		return (bool) $trid;
	}

	// ── The Helper's own link ───────────────────────────────────────────────

	/** @return int[] The terms that were made as translations of this one. */
	private static function own_dependents( int $root, string $taxonomy ): array {
		$found = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'fields'     => 'ids',
				'number'     => 0,
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- A handful of rows at most.
					array(
						'key'   => self::FROM,
						'value' => $root,
					),
				),
			)
		);

		return is_array( $found ) ? array_map( 'intval', $found ) : array();
	}

	/** @return array<string,int> */
	private static function own_group( int $term_id ): array {
		$term = get_term( $term_id );

		if ( ! $term instanceof \WP_Term ) {
			return array();
		}

		$root  = (int) get_term_meta( $term_id, self::FROM, true );
		$root  = $root ? $root : $term_id;
		$out   = array();
		$among = array_merge( array( $root ), self::own_dependents( $root, $term->taxonomy ) );

		foreach ( $among as $id ) {
			$lang = (string) get_term_meta( $id, self::LANG, true );

			if ( '' !== $lang ) {
				$out[ $lang ] = (int) $id;
			}
		}

		return $out;
	}

	/** @param array<string,int> $group Language => term id. */
	private static function own_save( array $group ): void {
		// A term that is in the group now and not in the saved one leaves it (a group is saved as it is given, like Polylang does).
		foreach ( $group as $id ) {
			$term = get_term( (int) $id );
			$root = (int) get_term_meta( (int) $id, self::FROM, true );
			$root = $root ? $root : (int) $id;

			if ( $term instanceof \WP_Term ) {
				foreach ( array_merge( array( $root ), self::own_dependents( $root, $term->taxonomy ) ) as $other ) {
					if ( ! in_array( (int) $other, $group, true ) ) {
						self::own_detach( (int) $other );
					}
				}
			}
		}

		$root = 0;

		foreach ( $group as $id ) {
			if ( ! (int) get_term_meta( (int) $id, self::FROM, true ) ) {
				$root = (int) $id;
				break;
			}
		}

		$root = $root ? $root : (int) reset( $group );

		foreach ( $group as $lang => $id ) {
			update_term_meta( (int) $id, self::LANG, (string) $lang );

			if ( (int) $id === $root ) {
				delete_term_meta( (int) $id, self::FROM );
			} else {
				update_term_meta( (int) $id, self::FROM, $root );
			}
		}
	}

	private static function own_detach( int $term_id ): void {
		$term = get_term( $term_id );

		if ( ! $term instanceof \WP_Term ) {
			return;
		}

		if ( (int) get_term_meta( $term_id, self::FROM, true ) ) {
			delete_term_meta( $term_id, self::FROM );

			return;
		}

		// The first term of a group leaves: the next one becomes the first, and the others follow it.
		$rest = self::own_dependents( $term_id, $term->taxonomy );

		if ( ! $rest ) {
			return;
		}

		$new = (int) array_shift( $rest );

		delete_term_meta( $new, self::FROM );

		foreach ( $rest as $id ) {
			update_term_meta( $id, self::FROM, $new );
		}
	}
}
