<?php
/**
 * Turns a post or a term into its translation: picks the texts out of the blocks, has them translated, and
 * creates (or updates) the translated item, linked to the original when Polylang or WPML is active.
 *
 * Only the visible texts travel: the block markup, the layout attributes, links and images stay as they are.
 *
 * @package BazaHelper
 */

namespace BazaHelper\Translate;

defined( 'ABSPATH' ) || exit;

final class Content {

	/** Block attributes that hold text for people (their nested lists are walked too). */
	private const TEXT_KEYS = array( 'title', 'heading', 'subheading', 'lead', 'kicker', 'eyebrow', 'text', 'label', 'question', 'answer', 'caption', 'alt', 'description', 'content', 'buttonText', 'ctaLabel', 'badge', 'name', 'role', 'quote', 'summary', 'placeholder', 'value', 'items', 'tabs', 'rows', 'columns', 'cards', 'slides', 'features', 'steps', 'faq' );

	/** The SEO fields of the page that are text. */
	private const SEO_KEYS = array( 'title', 'description', 'og_title', 'og_description', 'keyword' );

	/** The languages a site can translate into when no multilingual plugin names them. @return array<string,string> */
	public static function common_languages(): array {
		return array(
			'en' => 'English',
			'uk' => 'Українська',
			'ru' => 'Русский',
			'de' => 'Deutsch',
			'fr' => 'Français',
			'es' => 'Español',
			'it' => 'Italiano',
			'pt' => 'Português',
			'pl' => 'Polski',
			'nl' => 'Nederlands',
			'cs' => 'Čeština',
			'tr' => 'Türkçe',
			'ar' => 'العربية',
			'zh' => '中文',
			'ja' => '日本語',
			'ko' => '한국어',
		);
	}

	/** The languages to offer: the multilingual plugin's own, else the common ones. @return array<string,string> code => name */
	public static function languages(): array {
		$out = array();
		if ( function_exists( 'pll_languages_list' ) && function_exists( 'PLL' ) && is_object( PLL() ) && isset( PLL()->model ) ) {
			foreach ( (array) PLL()->model->get_languages_list() as $lang ) {
				$out[ (string) $lang->slug ] = (string) $lang->name;
			}
		} elseif ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
			foreach ( (array) apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) ) as $code => $lang ) {
				$out[ (string) $code ] = (string) ( $lang['native_name'] ?? $code );
			}
		}
		return $out ? $out : self::common_languages();
	}

	/** Which multilingual plugin links the translations: polylang, wpml or none. */
	public static function linker(): string {
		if ( null !== self::driver() ) {
			return 'custom';
		}
		if ( function_exists( 'pll_set_post_language' ) && function_exists( 'pll_save_post_translations' ) ) {
			return 'polylang';
		}
		if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			return 'wpml';
		}
		return 'none';
	}

	/**
	 * Any multilingual plugin that keeps each translation as a post of its own can be told to the Helper, so Content Review, the compare window and
	 * the translation tools work with it. Polylang and WPML are known; for another plugin return, from the filter `baza_helper_translation_driver`,
	 * an array of callables (every key optional, a missing one falls back to the Helper's own link in post meta):
	 *   'languages'       fn(): string[]                  the language codes of the site
	 *   'default'         fn(): string                    the default (original) language code
	 *   'post_language'   fn( int $id ): string           the language code of a post
	 *   'translations'    fn( int $id ): array            language code => post id, the post itself included
	 *   'set_language'    fn( int $id, string $lang )     give a post a language
	 *   'link'            fn( array $group )              make the posts (language code => id) one group of translations
	 *   'translated_type' fn( string $type ): bool        whether a post type has translations
 *   'current'         fn(): string                    the language code being served
	 * Terms (categories, tags), all optional; without `term_translations` and `link_terms` the Helper's own link in term meta is used:
	 *   'term_language'       fn( int $term_id ): string    the language code of a term
	 *   'term_translations'   fn( int $term_id ): array     language code => term id, the term itself included
	 *   'link_terms'          fn( array $group )            make the terms (language code => id) one group; a group of one takes the term out
	 *   'set_term_language'   fn( int $term_id, string $lang )
	 *   'unlink_term'         fn( int $term_id )            take a term out of its group (else link_terms with a group of one)
	 *   'translated_taxonomy' fn( string $taxonomy ): bool  whether a taxonomy has translations
	 *
	 * @return array<string,callable>|null
	 */
	public static function driver(): ?array {
		$driver = apply_filters( 'baza_helper_translation_driver', null );
		return is_array( $driver ) && $driver ? $driver : null;
	}

	/** One callable of the driver, or null. */
	private static function via( string $name ): ?callable {
		$driver = self::driver();
		return isset( $driver[ $name ] ) && is_callable( $driver[ $name ] ) ? $driver[ $name ] : null;
	}

	/**
	 * The name of a translation plugin that keeps the translations INSIDE the same post or page (no post of its own per language: TranslatePress,
	 * Weglot, GTranslate, qTranslate-XT, Falang...), or ''. There is nothing to compare between posts for such a plugin, so the checks for missing
	 * and outdated translations are not made on its sites.
	 */
	public static function inline_plugin(): string {
		foreach ( array(
			'TRP_PLUGIN_VERSION'  => 'TranslatePress',
			'WEGLOT_VERSION'      => 'Weglot',
			'GTRANSLATE_VERSION'  => 'GTranslate',
			'QTX_VERSION'         => 'qTranslate-XT',
			'FALANG_VERSION'      => 'Falang',
			'TRANSLATEPRESS_VER'  => 'TranslatePress',
		) as $constant => $name ) {
			if ( defined( $constant ) ) {
				return $name;
			}
		}
		foreach ( array(
			'TRP_Translate_Press' => 'TranslatePress',
			'GTranslate'          => 'GTranslate',
			'Weglot\Client\Client' => 'Weglot',
		) as $class => $name ) {
			if ( class_exists( $class, false ) ) {
				return $name;
			}
		}
		return '';
	}

	/** The language of a post. */
	public static function post_language( int $post_id ): string {
		if ( $via = self::via( 'post_language' ) ) {
			$lang = (string) $via( $post_id );
			if ( '' !== $lang ) {
				return $lang;
			}
		}
		if ( function_exists( 'pll_get_post_language' ) ) {
			$slug = (string) pll_get_post_language( $post_id, 'slug' );
			if ( '' !== $slug ) {
				return $slug;
			}
		}
		if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
			$details = apply_filters( 'wpml_post_language_details', null, $post_id );
			if ( is_array( $details ) && ! empty( $details['language_code'] ) ) {
				return (string) $details['language_code'];
			}
		}
		$source = (string) Settings::get()['source'];
		return '' !== $source ? $source : substr( determine_locale(), 0, 2 );
	}

	/**
	 * The languages of the site as codes: Polylang's, WPML's, else the Translate tool's own (the source and its targets).
	 * A single code means the site has one language.
	 *
	 * @return string[]
	 */
	public static function site_languages(): array {
		if ( $via = self::via( 'languages' ) ) {
			$list = array_values( array_filter( array_map( 'strval', (array) $via() ) ) );
			if ( $list ) {
				return $list;
			}
		}
		$linker = self::linker();
		if ( 'polylang' === $linker && function_exists( 'pll_languages_list' ) ) {
			return array_values( array_map( 'strval', (array) pll_languages_list() ) );
		}
		if ( 'wpml' === $linker ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
			return array_values( array_map( 'strval', array_keys( (array) apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) ) ) ) );
		}
		$settings = Settings::get();
		$source   = '' !== (string) $settings['source'] ? (string) $settings['source'] : substr( determine_locale(), 0, 2 );

		return array_values( array_unique( array_merge( array( $source ), array_map( 'strval', (array) $settings['targets'] ) ) ) );
	}

	/** Whether the site has more than one language to keep in step. */
	public static function is_multilingual(): bool {
		return count( self::site_languages() ) > 1;
	}

	/** The default (original) language code of the site. */
	public static function default_language(): string {
		if ( $via = self::via( 'default' ) ) {
			$code = (string) $via();
			if ( '' !== $code ) {
				return $code;
			}
		}
		$linker = self::linker();
		if ( 'polylang' === $linker && function_exists( 'pll_default_language' ) ) {
			return (string) pll_default_language( 'slug' );
		}
		if ( 'wpml' === $linker ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
			return (string) apply_filters( 'wpml_default_language', null );
		}
		$languages = self::site_languages();

		return (string) reset( $languages );
	}

	/** Whether a post type has translations (every type does when no multilingual plugin says otherwise). */
	public static function is_translated_type( string $type ): bool {
		if ( $via = self::via( 'translated_type' ) ) {
			return (bool) $via( $type );
		}
		if ( 'polylang' === self::linker() && function_exists( 'pll_is_translated_post_type' ) ) {
			return (bool) pll_is_translated_post_type( $type );
		}
		if ( 'wpml' === self::linker() ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
			return (bool) apply_filters( 'wpml_is_translated_post_type', false, $type );
		}

		return true;
	}

	/** A post and its translations: language code => post id (the post itself included). @return array<string,int> */
	public static function translations( int $post_id ): array {
		if ( $via = self::via( 'translations' ) ) {
			return array_map( 'intval', (array) $via( $post_id ) );
		}
		if ( 'polylang' === self::linker() && function_exists( 'pll_get_post_translations' ) ) {
			return array_map( 'intval', (array) pll_get_post_translations( $post_id ) );
		}
		$out  = array();
		$root = (int) get_post_meta( $post_id, '_baza_helper_translated_from', true );
		$root = $root ? $root : $post_id;
		foreach ( self::site_languages() as $code ) {
			$twin = self::existing( $root, $code );
			if ( $twin ) {
				$out[ $code ] = $twin;
			}
		}
		$out[ self::post_language( $root ) ] = $out[ self::post_language( $root ) ] ?? $root;
		$out[ self::post_language( $post_id ) ] = $out[ self::post_language( $post_id ) ] ?? $post_id;

		return $out;
	}

	/** The language being served now ('' when the site has no multilingual plugin or the driver does not say). */
	public static function current_language(): string {
		if ( $via = self::via( 'current' ) ) {
			return (string) $via();
		}
		if ( function_exists( 'pll_current_language' ) ) {
			return (string) pll_current_language();
		}
		if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
			return (string) apply_filters( 'wpml_current_language', '' );
		}
		return '';
	}

	/** The address of the home page in the language being served. */
	public static function home_url(): string {
		if ( function_exists( 'pll_home_url' ) ) {
			return (string) pll_home_url();
		}
		if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
			$url = (string) apply_filters( 'wpml_home_url', home_url( '/' ) );
			return '' !== $url ? $url : home_url( '/' );
		}
		return home_url( '/' );
	}

	/** The post in the language being served that stands for $post_id (the post itself when there is none). */
	public static function in_current_language( int $post_id ): int {
		$lang = self::current_language();
		if ( '' === $lang ) {
			return $post_id;
		}
		$all = self::translations( $post_id );
		return isset( $all[ $lang ] ) ? (int) $all[ $lang ] : $post_id;
	}

	/** The language of a term ('' when it has none): `TermLinker` knows Polylang, WPML, the driver of the site and the Helper's own link. */
	public static function term_language( int $term_id ): string {
		return TermLinker::language( $term_id );
	}

	/** The group of translations of a term, language => term id, the term included (an empty array when it is not linked to another term). @return array<string,int> */
	public static function term_translations( int $term_id ): array {
		return TermLinker::group( $term_id );
	}

	/** Give a term a language. */
	public static function set_term_language( int $term_id, string $lang ): void {
		TermLinker::set_language( $term_id, $lang );
	}

	/**
	 * Ties a term to the term it translates: the group of translations of the original gets this term in `$lang`.
	 *
	 * @return bool Whether the terms are linked now.
	 */
	public static function link_term( int $term_id, int $original_id, string $lang ): bool {
		if ( '' === $lang || ! $term_id || ! $original_id || '' === TermLinker::backend() ) {
			return false;
		}

		$group          = TermLinker::group( $original_id );
		$from           = TermLinker::language( $original_id );
		$group[ $lang ] = $term_id;

		if ( '' !== $from ) {
			$group[ $from ] = $original_id;
		}

		return count( $group ) > 1 && TermLinker::save( $group );
	}

	/** Whether the multilingual plugin gives the terms of a taxonomy a language. */
	public static function is_translated_taxonomy( string $taxonomy ): bool {
		return TermLinker::translated( $taxonomy );
	}

	/**
	 * Saves a group of translations of terms, language => term id, as it is given. Nothing of the terms themselves changes: not the name, the
	 * slug, the texts, the SEO or the posts that use them.
	 */
	public static function save_term_group( array $group ): bool {
		return TermLinker::save( $group );
	}

	/** Takes a term out of its group of translations; the others stay linked. */
	public static function detach_term( int $term_id ): void {
		TermLinker::detach( $term_id );
	}

	/** Takes a Polylang term out of its group (used by `TermLinker`). */
	public static function polylang_detach_term( int $term_id ): void {
		self::polylang_detach( $term_id, 'term_translations' );
	}

	/** One callable of the driver of the site, or null (used by `TermLinker`). */
	public static function driver_callable( string $name ): ?callable {
		return self::via( $name );
	}

	/** Give a post a language in the multilingual plugin (nothing to do without one). */
	public static function set_language( int $post_id, string $lang ): void {
		if ( '' === $lang ) {
			return;
		}
		if ( $via = self::via( 'set_language' ) ) {
			$via( $post_id, $lang );
			return;
		}
		if ( 'polylang' === self::linker() ) {
			pll_set_post_language( $post_id, $lang );
		} elseif ( 'wpml' === self::linker() ) {
			$type = 'post_' . get_post_type( $post_id );
			// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filters and actions.
			do_action(
				'wpml_set_element_language_details',
				array(
					'element_id'    => $post_id,
					'element_type'  => $type,
					'trid'          => apply_filters( 'wpml_element_trid', null, $post_id, $type ),
					'language_code' => $lang,
				)
			);
			// phpcs:enable
		} else {
			update_post_meta( $post_id, '_baza_helper_translated_lang', $lang );
		}
	}

	/** Takes a post (or a term, `$taxonomy` = term_translations) out of its Polylang group of translations and leaves the others linked (a group that is left with one is removed). */
	private static function polylang_detach( int $post_id, string $taxonomy = 'post_translations' ): void {
		$terms = wp_get_object_terms( $post_id, $taxonomy );
		if ( is_wp_error( $terms ) || ! $terms ) {
			return;
		}
		$term = $terms[0];
		wp_remove_object_terms( $post_id, (int) $term->term_id, $taxonomy );
		$left = array_map( 'intval', (array) get_objects_in_term( (int) $term->term_id, $taxonomy ) );
		$old  = maybe_unserialize( $term->description );
		$old  = is_array( $old ) ? $old : array();
		$map  = array();
		foreach ( $old as $code => $id ) {
			if ( 'sync' !== $code && in_array( (int) $id, $left, true ) ) {
				$map[ (string) $code ] = (int) $id;
			}
		}
		if ( count( $map ) < 2 ) {
			wp_delete_term( (int) $term->term_id, $taxonomy );
			return;
		}
		if ( ! empty( $old['sync'] ) && is_array( $old['sync'] ) ) {
			$map['sync'] = array_diff( $old['sync'], array( $post_id ) );
		}
		wp_update_term( (int) $term->term_id, $taxonomy, array( 'description' => maybe_serialize( $map ) ) );
	}

	/** Whether a post has a language in the multilingual plugin of the site (a page made before the plugin was installed has none). */
	private static function has_language( int $post_id ): bool {
		if ( $via = self::via( 'post_language' ) ) {
			return '' !== (string) $via( $post_id );
		}
		if ( 'polylang' === self::linker() ) {
			return '' !== (string) pll_get_post_language( $post_id, 'slug' );
		}
		if ( 'wpml' === self::linker() ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
			$details = apply_filters( 'wpml_post_language_details', null, $post_id );
			return is_array( $details ) && ! empty( $details['language_code'] );
		}
		return true;
	}

	/**
	 * Ties a new post to the post it translates, in whatever the site uses to keep translations (Polylang, WPML, a plugin told to the Helper through
	 * the driver filter, or the Helper's own link). The new post gets its language first. The original has to be in the group with a language of its own:
	 * a page made before the multilingual plugin was installed (the home page is the usual one) has none, and linking to it would then link nothing - so
	 * it is given the default language of the site. The original stands first in the group (WPML takes the group of the first post). The result is read
	 * back, so a link that did not take is known and not guessed.
	 *
	 * @return bool Whether the new post is now a translation of the original (true when there is nothing to tie: no language, no original).
	 */
	public static function link_translation( int $post_id, string $lang, int $original ): bool {
		if ( '' === $lang ) {
			return true;
		}
		self::set_language( $post_id, $lang );
		if ( ! $original || $original === $post_id ) {
			return true;
		}
		if ( ! self::has_language( $original ) ) {
			self::set_language( $original, self::default_language() );
		}
		$from = self::post_language( $original );
		if ( '' === $from || $from === $lang ) {
			return false;
		}
		$group = self::translations( $original );
		if ( ! in_array( $original, $group, true ) ) {
			$group = array( $from => $original ) + $group;
		}
		$group[ $lang ] = $post_id;
		$first          = array_search( $original, $group, true );
		if ( false !== $first ) {
			$group = array( $first => $original ) + $group;
		}
		self::link_group( $group );

		return in_array( $original, self::translations( $post_id ), true );
	}

	/**
	 * Make these posts one translation group (language code => post id). A group of one takes the post out of its group.
	 *
	 * @param array<string,int> $group Language code => post id.
	 */
	public static function link_group( array $group ): void {
		if ( $via = self::via( 'link' ) ) {
			$via( $group );
			return;
		}
		$linker = self::linker();
		if ( 'polylang' === $linker ) {
			// A group of one takes the post OUT of its group. pll_save_post_translations() with one post would rewrite the whole group down to that
			// post (the others keep their link to the group but lose their place in it), so the post is detached by hand.
			if ( count( $group ) < 2 ) {
				foreach ( $group as $post_id ) {
					self::polylang_detach( (int) $post_id );
				}
				return;
			}
			pll_save_post_translations( $group );
			return;
		}
		if ( 'wpml' === $linker ) {
			$first = (int) reset( $group );
			$type  = 'post_' . get_post_type( $first );
			// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filters and actions.
			// The group is the one the first post already belongs to. A first post that WPML does not know yet (made before WPML was installed) has none:
			// it is registered first, and the group it gets is what the others are put in (taken before the loop, a missing group would give every
			// post a group of its own and nothing would be linked).
			$trid = count( $group ) > 1 ? apply_filters( 'wpml_element_trid', null, $first, $type ) : null;
			$from = (string) key( $group );
			foreach ( $group as $lang => $post_id ) {
				do_action(
					'wpml_set_element_language_details',
					array(
						'element_id'           => (int) $post_id,
						'element_type'         => 'post_' . get_post_type( (int) $post_id ),
						'trid'                 => $trid,
						'language_code'        => (string) $lang,
						'source_language_code' => (int) $post_id === $first ? null : $from,
					)
				);
				if ( ! $trid && count( $group ) > 1 && (int) $post_id === $first ) {
					$trid = apply_filters( 'wpml_element_trid', null, $first, $type );
				}
			}
			// phpcs:enable
			return;
		}
		$root_lang = isset( $group[ self::default_language() ] ) ? self::default_language() : (string) key( $group );
		$root      = (int) $group[ $root_lang ];
		foreach ( $group as $lang => $post_id ) {
			if ( (int) $post_id === $root || count( $group ) < 2 ) {
				delete_post_meta( (int) $post_id, '_baza_helper_translated_from' );
				continue;
			}
			update_post_meta( (int) $post_id, '_baza_helper_translated_from', $root );
			update_post_meta( (int) $post_id, '_baza_helper_translated_lang', (string) $lang );
		}
	}

	/**
	 * Walk the blocks, handing every visible text to $fn (which returns what to put there).
	 *
	 * @param array<int,array<string,mixed>> $blocks Parsed blocks.
	 * @return array<int,array<string,mixed>>
	 */
	private static function walk( array $blocks, callable $fn ): array {
		foreach ( $blocks as &$block ) {
			if ( ! empty( $block['attrs'] ) && is_array( $block['attrs'] ) ) {
				$block['attrs'] = self::walk_attrs( $block['attrs'], $fn, false );
			}
			if ( ! empty( $block['innerContent'] ) && is_array( $block['innerContent'] ) ) {
				foreach ( $block['innerContent'] as $i => $chunk ) {
					if ( is_string( $chunk ) && self::has_text( $chunk ) ) {
						$block['innerContent'][ $i ] = $fn( $chunk );
					}
				}
				$block['innerHTML'] = implode( '', array_filter( $block['innerContent'], 'is_string' ) );
			}
			if ( ! empty( $block['innerBlocks'] ) ) {
				$block['innerBlocks'] = self::walk( $block['innerBlocks'], $fn );
			}
		}
		unset( $block );
		return $blocks;
	}

	/** @param array<mixed> $attrs */
	private static function walk_attrs( array $attrs, callable $fn, bool $inside ): array {
		foreach ( $attrs as $key => $value ) {
			$wanted = $inside || ( is_string( $key ) && in_array( $key, self::TEXT_KEYS, true ) );
			if ( is_array( $value ) ) {
				if ( $wanted ) {
					$attrs[ $key ] = self::walk_attrs( $value, $fn, true );
				}
			} elseif ( is_string( $value ) && $wanted && ( ! $inside || is_int( $key ) || in_array( $key, self::TEXT_KEYS, true ) ) && self::has_text( $value ) ) {
				$attrs[ $key ] = $fn( $value );
			}
		}
		return $attrs;
	}

	/** Whether a string has words in it (not only tags, numbers, addresses or symbols). */
	private static function has_text( string $html ): bool {
		$plain = trim( wp_strip_all_tags( $html ) );
		if ( '' === $plain || ! preg_match( '/\p{L}/u', $plain ) ) {
			return false;
		}
		return ! preg_match( '#^(https?:)?//\S+$|^\S+@\S+$#', $plain );
	}

	/**
	 * Translate a list of texts, sending the short ones to the engines and the long ones to the models.
	 *
	 * @param string[] $texts Texts.
	 * @return string[]|\WP_Error Same keys.
	 */
	public static function translate_strings( array $texts, string $from, string $to ) {
		return self::translate_texts( $texts, $from, $to );
	}

	/**
	 * The same, for callers inside this class.
	 *
	 * @param string[] $texts Texts.
	 * @return string[]|\WP_Error Same keys.
	 */
	private static function translate_texts( array $texts, string $from, string $to ) {
		$short = array();
		$long  = array();
		foreach ( $texts as $i => $text ) {
			if ( mb_strlen( wp_strip_all_tags( $text ) ) <= 90 && false === strpos( $text, '<' ) ) {
				$short[ $i ] = $text;
			} else {
				$long[ $i ] = $text;
			}
		}
		$out = array();
		foreach ( array(
			'short' => $short,
			'long'  => $long,
		) as $kind => $group ) {
			if ( ! $group ) {
				continue;
			}
			$result = Engine::translate( array_values( $group ), $from, $to, $kind );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			foreach ( array_keys( $group ) as $n => $i ) {
				$out[ $i ] = (string) ( $result['strings'][ $n ] ?? $group[ $i ] );
			}
		}
		ksort( $out );
		return $out;
	}

	/** The translated copy of a post in a language, if there is one. */
	public static function existing( int $post_id, string $to ): int {
		if ( self::via( 'translations' ) ) {
			return (int) ( self::translations( $post_id )[ $to ] ?? 0 );
		}
		if ( function_exists( 'pll_get_post' ) ) {
			return (int) pll_get_post( $post_id, $to );
		}
		if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
			return (int) apply_filters( 'wpml_object_id', $post_id, get_post_type( $post_id ), false, $to );
		}
		$found = get_posts(
			array(
				'post_type'      => get_post_type( $post_id ),
				'post_status'    => 'any',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- A handful of rows at most.
					array(
						'key'   => '_baza_helper_translated_from',
						'value' => $post_id,
					),
					array(
						'key'   => '_baza_helper_translated_lang',
						'value' => $to,
					),
				),
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);
		return $found ? (int) $found[0] : 0;
	}

	/**
	 * Translate one post into one language.
	 *
	 * @return array{id:int,provider:string,created:bool}|\WP_Error
	 */
	public static function translate_post( int $post_id, string $to ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return new \WP_Error( 'baza_helper_translate_missing', __( 'The page no longer exists.', 'baza-helper' ) );
		}
		$settings = Settings::get();
		$from     = self::post_language( $post_id );
		if ( $from === $to ) {
			return new \WP_Error( 'baza_helper_translate_same', __( 'The page is already in this language.', 'baza-helper' ) );
		}
		$target = self::existing( $post_id, $to );
		if ( $target && empty( $settings['overwrite'] ) ) {
			return new \WP_Error( 'baza_helper_translate_exists', __( 'A translation already exists. Turn on “Replace an existing translation” to redo it.', 'baza-helper' ) );
		}

		// 1. Collect.
		$texts  = array( 'title' => (string) $post->post_title );
		$blocks = parse_blocks( (string) $post->post_content );
		if ( '' !== trim( (string) $post->post_excerpt ) ) {
			$texts['excerpt'] = (string) $post->post_excerpt;
		}
		$seo = get_post_meta( $post_id, '_baza_helper_seo', true );
		if ( is_array( $seo ) ) {
			foreach ( self::SEO_KEYS as $key ) {
				if ( ! empty( $seo[ $key ] ) && is_string( $seo[ $key ] ) ) {
					$texts[ 'seo_' . $key ] = $seo[ $key ];
				}
			}
		}
		$bodies = array();
		self::walk(
			$blocks,
			static function ( string $text ) use ( &$bodies ): string {
				$bodies[] = $text;
				return $text;
			}
		);

		// 2. Translate.
		$all  = array_merge( array_values( $texts ), $bodies );
		$done = self::translate_texts( $all, $from, $to );
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		$done  = array_values( $done );
		$count = count( $texts );
		$named = array_combine( array_keys( $texts ), array_slice( $done, 0, $count ) );
		$rest  = array_slice( $done, $count );

		// 3. Put back.
		$n          = 0;
		$translated = self::walk(
			$blocks,
			static function ( string $text ) use ( &$n, $rest ): string {
				$value = $rest[ $n ] ?? $text;
				++$n;
				return $value;
			}
		);

		$args = array(
			'post_type'    => $post->post_type,
			'post_title'   => wp_strip_all_tags( $named['title'] ),
			'post_content' => wp_slash( serialize_blocks( $translated ) ),
			'post_excerpt' => isset( $named['excerpt'] ) ? wp_strip_all_tags( $named['excerpt'] ) : '',
		);
		if ( $target ) {
			$args['ID'] = $target;
		} else {
			$args['post_status']    = 'pending' === $settings['status'] ? 'pending' : 'draft';
			$args['post_author']    = get_current_user_id() ? get_current_user_id() : (int) $post->post_author;
			$args['menu_order']     = (int) $post->menu_order;
			$args['comment_status'] = $post->comment_status;
			$args['post_parent']    = $post->post_parent ? ( self::existing( (int) $post->post_parent, $to ) ? self::existing( (int) $post->post_parent, $to ) : 0 ) : 0;
			if ( ! empty( $settings['slug'] ) ) {
				$args['post_name'] = sanitize_title( remove_accents( $named['title'] ) );
			}
		}
		$new = $target ? wp_update_post( $args, true ) : wp_insert_post( $args, true );
		if ( is_wp_error( $new ) ) {
			return $new;
		}
		$new = (int) $new;

		if ( ! $target ) {
			self::link_post( $post_id, $new, $from, $to, $post->post_type );
			self::copy_meta( $post_id, $new );
			update_post_meta( $new, '_baza_helper_translated_from', $post_id );
			update_post_meta( $new, '_baza_helper_translated_lang', $to );
			foreach ( get_object_taxonomies( $post->post_type ) as $taxonomy ) {
				$terms = wp_get_object_terms( $post_id, $taxonomy, array( 'fields' => 'ids' ) );
				$map   = array();
				foreach ( (array) $terms as $term_id ) {
					$twin = self::term_twin( (int) $term_id, $taxonomy, $to );
					if ( $twin ) {
						$map[] = $twin;
					}
				}
				if ( $map ) {
					wp_set_object_terms( $new, $map, $taxonomy );
				}
			}
		}
		if ( is_array( $seo ) ) {
			foreach ( self::SEO_KEYS as $key ) {
				if ( isset( $named[ 'seo_' . $key ] ) ) {
					$seo[ $key ] = wp_strip_all_tags( $named[ 'seo_' . $key ] );
				}
			}
			// The address of the page is not the original's.
			unset( $seo['canonical'] );
			update_post_meta( $new, '_baza_helper_seo', $seo );
		}
		update_post_meta( $new, '_baza_helper_translated_at', time() );
		return array(
			'id'       => $new,
			'provider' => '',
			'created'  => ! $target,
		);
	}

	/** Meta that makes the copy the same page: image, template, and the page's own settings (not the SEO texts). */
	private static function copy_meta( int $from_id, int $to_id ): void {
		foreach ( array( '_thumbnail_id', '_wp_page_template' ) as $key ) {
			$value = get_post_meta( $from_id, $key, true );
			if ( '' !== $value ) {
				update_post_meta( $to_id, $key, $value );
			}
		}
		if ( ! metadata_exists( 'post', $to_id, '_baza_helper_seo' ) ) {
			$seo = get_post_meta( $from_id, '_baza_helper_seo', true );
			if ( is_array( $seo ) ) {
				update_post_meta( $to_id, '_baza_helper_seo', $seo );
			}
		}
	}

	/** Tell the multilingual plugin the new post is the original's translation. */
	private static function link_post( int $from_id, int $to_id, string $from, string $to, string $type ): void {
		$linker = self::linker();
		if ( 'polylang' === $linker ) {
			pll_set_post_language( $to_id, $to );
			// An original with no language (made before Polylang was installed) is given the one it is written in, or there is nothing to tie to.
			if ( function_exists( 'pll_get_post_language' ) && ! pll_get_post_language( $from_id, 'slug' ) ) {
				pll_set_post_language( $from_id, $from );
			}
			$group          = function_exists( 'pll_get_post_translations' ) ? (array) pll_get_post_translations( $from_id ) : array();
			$group[ $from ] = $from_id;
			$group[ $to ]   = $to_id;
			pll_save_post_translations( $group );
		} elseif ( 'wpml' === $linker ) {
			// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filters and actions.
			$trid = apply_filters( 'wpml_element_trid', null, $from_id, 'post_' . $type );
			if ( ! $trid ) {
				// WPML does not know the original yet (made before WPML was installed): it is registered in its language, and its group is the one the
				// translation joins - without it the translation would start a group of its own.
				do_action(
					'wpml_set_element_language_details',
					array(
						'element_id'    => $from_id,
						'element_type'  => 'post_' . $type,
						'trid'          => null,
						'language_code' => $from,
					)
				);
				$trid = apply_filters( 'wpml_element_trid', null, $from_id, 'post_' . $type );
			}
			do_action(
				'wpml_set_element_language_details',
				array(
					'element_id'           => $to_id,
					'element_type'         => 'post_' . $type,
					'trid'                 => $trid,
					'language_code'        => $to,
					'source_language_code' => $from,
				)
			);
			// phpcs:enable
		} elseif ( 'custom' === $linker ) {
			$group          = self::translations( $from_id );
			$group[ $from ] = $from_id;
			$group[ $to ]   = $to_id;
			self::set_language( $to_id, $to );
			self::link_group( $group );
		}
	}

	/** The term in the other language that belongs to this one (made on the way by a category translation). */
	public static function term_twin( int $term_id, string $taxonomy, string $to ): int {
		if ( function_exists( 'pll_get_term' ) ) {
			return (int) pll_get_term( $term_id, $to );
		}
		if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
			return (int) apply_filters( 'wpml_object_id', $term_id, $taxonomy, false, $to );
		}
		$found = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'fields'     => 'ids',
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- A handful of rows at most.
					array(
						'key'   => '_baza_helper_translated_from',
						'value' => $term_id,
					),
					array(
						'key'   => '_baza_helper_translated_lang',
						'value' => $to,
					),
				),
				'number'     => 1,
			)
		);
		return is_array( $found ) && $found ? (int) $found[0] : 0;
	}

	/**
	 * Translate one category, tag or other term.
	 *
	 * @return array{id:int,provider:string,created:bool}|\WP_Error
	 */
	public static function translate_term( int $term_id, string $taxonomy, string $to ) {
		$term = get_term( $term_id, $taxonomy );
		if ( ! $term || is_wp_error( $term ) ) {
			return new \WP_Error( 'baza_helper_translate_missing', __( 'The term no longer exists.', 'baza-helper' ) );
		}
		$settings = Settings::get();
		$from     = (string) $settings['source'];
		if ( function_exists( 'pll_get_term_language' ) ) {
			$from = (string) pll_get_term_language( $term_id, 'slug' ) ? (string) pll_get_term_language( $term_id, 'slug' ) : $from;
		}
		$from = '' !== $from ? $from : substr( determine_locale(), 0, 2 );
		if ( $from === $to ) {
			return new \WP_Error( 'baza_helper_translate_same', __( 'The term is already in this language.', 'baza-helper' ) );
		}
		$twin = self::term_twin( $term_id, $taxonomy, $to );
		if ( $twin && empty( $settings['overwrite'] ) ) {
			return new \WP_Error( 'baza_helper_translate_exists', __( 'A translation already exists. Turn on “Replace an existing translation” to redo it.', 'baza-helper' ) );
		}
		$texts = array( (string) $term->name );
		if ( '' !== trim( (string) $term->description ) ) {
			$texts[] = (string) $term->description;
		}
		$done = self::translate_texts( $texts, $from, $to );
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		$done = array_values( $done );
		$args = array(
			'name'        => wp_strip_all_tags( $done[0] ),
			'description' => isset( $done[1] ) ? $done[1] : '',
		);
		if ( $twin ) {
			$result = wp_update_term( $twin, $taxonomy, $args );
		} else {
			$args['slug'] = ! empty( $settings['slug'] ) ? sanitize_title( remove_accents( $args['name'] ) ) . ( 'none' === self::linker() ? '' : '-' . $to ) : '';
			$parent       = $term->parent ? self::term_twin( (int) $term->parent, $taxonomy, $to ) : 0;
			if ( $parent ) {
				$args['parent'] = $parent;
			}
			$result = wp_insert_term( $args['name'], $taxonomy, $args );
		}
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$new = (int) $result['term_id'];
		if ( ! $twin ) {
			$linker = self::linker();
			if ( 'polylang' === $linker && function_exists( 'pll_set_term_language' ) && function_exists( 'pll_save_term_translations' ) ) {
				pll_set_term_language( $new, $to );
				$group          = function_exists( 'pll_get_term_translations' ) ? (array) pll_get_term_translations( $term_id ) : array();
				$group[ $from ] = $term_id;
				$group[ $to ]   = $new;
				pll_save_term_translations( $group );
			} elseif ( 'wpml' === $linker ) {
				// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filters and actions.
				$trid = apply_filters( 'wpml_element_trid', null, $term_id, 'tax_' . $taxonomy );
				do_action(
					'wpml_set_element_language_details',
					array(
						'element_id'           => (int) $result['term_taxonomy_id'],
						'element_type'         => 'tax_' . $taxonomy,
						'trid'                 => $trid,
						'language_code'        => $to,
						'source_language_code' => $from,
					)
				);
				// phpcs:enable
			}
			update_term_meta( $new, '_baza_helper_translated_from', $term_id );
			update_term_meta( $new, '_baza_helper_translated_lang', $to );
		}
		return array(
			'id'       => $new,
			'provider' => '',
			'created'  => ! $twin,
		);
	}
}

require_once __DIR__ . '/term-linker.php';
