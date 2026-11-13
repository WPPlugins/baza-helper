<?php
/**
 * Translation links for categories, tags and other terms: the "Languages" column of the term lists (a flag per language, a manager to link,
 * replace and unlink), next to the one of the posts (`TranslationLinks`, which draws the same panel from the state this class gives). Only the link changes:
 * never a name, slug, description, parent, SEO or the posts that use the terms. With every plugin the posts support (`Translate\TermLinker`: Polylang, WPML, the driver of the site, the Helper's own link).
 *
 * @package BazaHelper
 */

namespace BazaHelper;

use BazaHelper\Translate\Content;
use BazaHelper\Translate\TermLinker;

defined( 'ABSPATH' ) || exit;

final class TermTranslationLinks {

	public static function boot(): void {
		add_action( 'admin_init', array( self::class, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'admin_post_baza_helper_delete_term_group', array( self::class, 'delete_group_request' ) );
		add_action( 'admin_notices', array( self::class, 'deleted_notice' ) );
		foreach ( array( 'state', 'unlink', 'search', 'link', 'language' ) as $action ) {
			add_action( 'wp_ajax_baza_helper_tl_term_' . $action, array( self::class, 'ajax_' . $action ) );
		}
	}

	/** Whether the site has languages whose terms can be linked (Polylang, WPML, the plugin told to the Helper, or the Helper's own link). */
	public static function active(): bool {
		return TranslationLinks::active() && '' !== TermLinker::backend();
	}

	/** The taxonomies the multilingual plugin translates and the person can see in the admin. @return string[] */
	public static function taxonomies(): array {
		$out = array();

		foreach ( get_taxonomies( array( 'show_ui' => true ), 'names' ) as $taxonomy ) {
			if ( Content::is_translated_taxonomy( (string) $taxonomy ) ) {
				$out[] = (string) $taxonomy;
			}
		}

		return $out;
	}

	public static function register(): void {
		if ( ! self::active() ) {
			return;
		}

		foreach ( self::taxonomies() as $taxonomy ) {
			add_filter( "manage_edit-{$taxonomy}_columns", array( self::class, 'column' ), 999 );
			add_filter( "manage_{$taxonomy}_custom_column", array( self::class, 'cell' ), 10, 3 );
			add_filter( "{$taxonomy}_row_actions", array( self::class, 'row_actions' ), 20, 2 );
		}
	}

	/** The column goes last and replaces Polylang's language columns (the same filter as the posts keeps them). */
	public static function column( array $columns ): array {
		if ( apply_filters( 'baza_helper_tl_hide_plugin_columns', true ) ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Our own prefix, longer.
			foreach ( array_keys( $columns ) as $key ) {
				if ( 0 === strpos( (string) $key, 'language_' ) ) {
					unset( $columns[ $key ] );
				}
			}
		}

		$columns['baza_helper_tl'] = __( 'Languages', 'baza-helper' );

		return $columns;
	}

	/** @param string $content What the column holds so far. */
	public static function cell( $content, $column, $term_id ): string {
		if ( 'baza_helper_tl' !== $column ) {
			return (string) $content;
		}

		$taxonomy = isset( $_REQUEST['taxonomy'] ) ? sanitize_key( wp_unslash( $_REQUEST['taxonomy'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks the taxonomy to draw.
		$taxonomy = '' !== $taxonomy ? $taxonomy : (string) ( get_term( (int) $term_id )->taxonomy ?? '' );

		return (string) $content . '<div class="baza-helper-tl-cell" data-state="' . esc_attr( (string) wp_json_encode( self::state( (int) $term_id, $taxonomy ) ) ) . '"></div>';
	}

	/** One term as a line of the panel. @return array<string,mixed> */
	private static function entry( int $term_id, string $taxonomy ): array {
		$term = get_term( $term_id, $taxonomy );

		return array(
			'id'           => $term_id,
			'title'        => $term instanceof \WP_Term ? wp_strip_all_tags( $term->name ) : '',
			'status'       => 'publish',
			'status_label' => $term instanceof \WP_Term ? sprintf( /* translators: %d: number of items. */ _n( '%d item', '%d items', (int) $term->count, 'baza-helper' ), (int) $term->count ) : '',
			'edit_url'     => current_user_can( 'edit_term', $term_id ) ? (string) get_edit_term_link( $term_id, $taxonomy ) : '',
		);
	}

	/** The screen of the plugin that starts a translation of a term in a language ('' when the plugin has none: the link is made with "Link existing"). */
	private static function add_url( int $term_id, string $taxonomy, string $lang ): string {
		$post_type = (string) ( get_taxonomy( $taxonomy )->object_type[0] ?? 'post' );

		switch ( TermLinker::backend() ) {
			case 'polylang':
				// Polylang's own nonce action, checked by Polylang.
				return wp_nonce_url( add_query_arg( array( 'taxonomy' => $taxonomy, 'post_type' => $post_type, 'from_tag' => $term_id, 'new_lang' => $lang ), admin_url( 'edit-tags.php' ) ), 'new-tag-translation' );
			case 'wpml':
				$term = get_term( $term_id, $taxonomy );
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
				$trid = $term instanceof \WP_Term ? apply_filters( 'wpml_element_trid', null, (int) $term->term_taxonomy_id, 'tax_' . $taxonomy ) : null;

				return $trid ? add_query_arg( array( 'taxonomy' => $taxonomy, 'post_type' => $post_type, 'trid' => (int) $trid, 'lang' => $lang, 'source_lang' => Content::term_language( $term_id ) ), admin_url( 'edit-tags.php' ) ) : '';
		}

		return '';
	}

	/**
	 * Everything the panel needs to draw the translations of a term: a row per language of the site, the terms linked under a language the site does
	 * not have, and what is wrong. Same shape as `TranslationLinks::state()`, plus `kind` and `taxonomy` so the script asks the term routes.
	 *
	 * @return array<string,mixed>
	 */
	public static function state( int $term_id, string $taxonomy ): array {
		$languages = Content::languages();
		$flags     = TranslationLinks::flags();
		$lang      = Content::term_language( $term_id );
		$group     = array_filter( Content::term_translations( $term_id ) );
		$rows      = array();

		foreach ( $languages as $code => $name ) {
			$code = (string) $code;
			$tid  = (int) ( $group[ $code ] ?? 0 );
			$row  = array(
				'code'    => $code,
				'name'    => (string) $name,
				'flag'    => (string) ( $flags[ $code ] ?? '' ),
				'current' => $tid === $term_id,
				'id'      => $tid,
			);

			if ( $tid ) {
				$row += self::entry( $tid, $taxonomy );
			} else {
				$row['add_url'] = self::add_url( $term_id, $taxonomy, $code );
			}

			$rows[] = $row;
			unset( $group[ $code ] );
		}

		foreach ( $group as $code => $tid ) {
			$rows[] = array(
				'code'    => (string) $code,
				'name'    => (string) $code,
				'flag'    => '',
				'current' => (int) $tid === $term_id,
				'id'      => (int) $tid,
				'extra'   => true,
			) + self::entry( (int) $tid, $taxonomy );
		}

		return array(
			'kind'      => 'term',
			'taxonomy'  => $taxonomy,
			'id'        => $term_id,
			'type'      => $taxonomy,
			'lang'      => $lang,
			'linker'    => TermLinker::name(),
			'rows'      => $rows,
			'linked'    => count( array_filter( $rows, static fn( array $row ): bool => ! empty( $row['id'] ) ) ),
			'languages' => count( $languages ),
			'problems'  => '' === $lang || ! isset( $languages[ $lang ] ) ? array( 'no_language' ) : array(),
			'can'       => current_user_can( 'edit_term', $term_id ),
			'choices'   => $languages,
		);
	}

	/** @return true|\WP_Error */
	private static function guard( int $term_id, string $taxonomy ) {
		if ( ! self::active() || ! in_array( $taxonomy, self::taxonomies(), true ) || ! get_term( $term_id, $taxonomy ) instanceof \WP_Term || ! current_user_can( 'edit_term', $term_id ) ) {
			return new \WP_Error( 'denied', __( 'You cannot change the translations of this term.', 'baza-helper' ) );
		}

		return true;
	}

	/**
	 * Takes a term out of its group of translations: it keeps its language and becomes a term of its own.
	 *
	 * @return true|\WP_Error
	 */
	public static function unlink( int $term_id, string $taxonomy ) {
		$ok = self::guard( $term_id, $taxonomy );

		if ( is_wp_error( $ok ) ) {
			return $ok;
		}

		if ( '' === Content::term_language( $term_id ) ) {
			return new \WP_Error( 'no_language', __( 'This term has no language yet. Give it one first.', 'baza-helper' ) );
		}

		Content::detach_term( $term_id );

		return true;
	}

	/**
	 * Makes $target the translation of $term_id in the language of $target. The groups both terms are in are joined, nothing is replaced silently:
	 * a language that already has another term in the group is refused unless `$replace` (the old term is unlinked).
	 *
	 * @return true|\WP_Error
	 */
	public static function link( int $term_id, int $target, string $taxonomy, bool $replace = false ) {
		foreach ( array( $term_id, $target ) as $one ) {
			$ok = self::guard( $one, $taxonomy );

			if ( is_wp_error( $ok ) ) {
				return $ok;
			}
		}

		if ( $term_id === $target ) {
			return new \WP_Error( 'type', __( 'Only two different terms can be linked.', 'baza-helper' ) );
		}

		$source = Content::term_language( $term_id );
		$lang   = Content::term_language( $target );

		if ( '' === $source || '' === $lang || ! isset( Content::languages()[ $lang ] ) ) {
			return new \WP_Error( 'no_language', __( 'Both terms need a language before they can be linked.', 'baza-helper' ) );
		}

		if ( $source === $lang ) {
			return new \WP_Error( 'same_language', __( 'The two terms are in the same language. Choose a term in another language.', 'baza-helper' ) );
		}

		$group            = array_filter( array_map( 'intval', Content::term_translations( $term_id ) ) );
		$group[ $source ] = $term_id;
		$held             = (int) ( $group[ $lang ] ?? 0 );

		if ( $held && $held !== $target ) {
			if ( ! $replace ) {
				return new \WP_Error( 'occupied', __( 'This term already has a translation in that language. Unlink it first.', 'baza-helper' ) );
			}

			Content::detach_term( $held );
			unset( $group[ $lang ] );
		}

		// What the target is linked to already comes along (its other languages stay), unless a language would get two terms.
		foreach ( array_filter( array_map( 'intval', Content::term_translations( $target ) ) ) as $code => $other ) {
			if ( isset( $group[ $code ] ) && $group[ $code ] !== $other ) {
				return new \WP_Error( 'occupied', __( 'That term is linked to another term in a language this term has already. Unlink one of them first.', 'baza-helper' ) );
			}

			$group[ $code ] = $other;
		}

		$group[ $lang ] = $target;

		return Content::save_term_group( $group ) ? true : new \WP_Error( 'failed', __( 'The multilingual plugin did not save the link.', 'baza-helper' ) );
	}

	/** Terms of a language that can be linked to a term: the same taxonomy, not in its group, that the person can edit. @return array<int,array<string,mixed>> */
	public static function candidates( int $term_id, string $taxonomy, string $lang, string $search ): array {
		$args = array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => false,
			'number'     => 400,
			'orderby'    => 'name',
			'lang'       => $lang,
		);

		// WPML lists the terms of the language the admin is in: look in the language that was asked for, then go back. The language of each term is checked below.
		$wpml_back = '';

		if ( 'wpml' === TermLinker::backend() ) {
			// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter and action.
			$wpml_back = (string) apply_filters( 'wpml_current_language', '' );
			do_action( 'wpml_switch_language', $lang );
			// phpcs:enable
		}

		if ( '' !== $search ) {
			$args['search'] = $search;
		}

		$group = array_map( 'intval', array_filter( Content::term_translations( $term_id ) ) );
		$out   = array();

		$found = (array) get_terms( $args );

		if ( 'wpml' === TermLinker::backend() ) {
			do_action( 'wpml_switch_language', '' !== $wpml_back ? $wpml_back : null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own action.
		}

		foreach ( $found as $term ) {
			if ( ! $term instanceof \WP_Term || count( $out ) >= 12 ) {
				continue;
			}

			if ( $term->term_id === $term_id || in_array( (int) $term->term_id, $group, true ) || Content::term_language( (int) $term->term_id ) !== $lang || ! current_user_can( 'edit_term', $term->term_id ) ) {
				continue;
			}

			$line   = self::entry( (int) $term->term_id, $taxonomy );
			$others = array();

			foreach ( array_filter( Content::term_translations( (int) $term->term_id ) ) as $code => $tid ) {
				if ( (int) $tid !== (int) $term->term_id ) {
					$others[] = array( 'code' => (string) $code, 'title' => self::entry( (int) $tid, $taxonomy )['title'] );
				}
			}

			$line['linked'] = $others;
			$out[]          = $line;
		}

		return $out;
	}

	// ── Delete with the translations ────────────────────────────────────────

	/** The terms of a group of translations that starts at a term in the default language (never offered under a translation). @return int[] */
	public static function group_of_original( int $term_id ): array {
		if ( Content::term_language( $term_id ) !== Content::default_language() ) {
			return array();
		}

		$ids = array_values( array_unique( array_map( 'intval', Content::term_translations( $term_id ) ) ) );

		return count( $ids ) > 1 ? $ids : array();
	}

	/** Whether the person may delete every term of a group, and none of them is the default category (WordPress keeps that one). */
	private static function may_delete( array $ids, string $taxonomy ): bool {
		$default = (int) get_option( 'default_' . $taxonomy );

		foreach ( $ids as $one ) {
			if ( ! current_user_can( 'delete_term', $one ) || ( $default && $default === (int) $one ) ) {
				return false;
			}
		}

		return true;
	}

	/** "Delete with translations" under the name of a term in the default language that has translations. A term has no Trash: the terms are deleted for good. */
	public static function row_actions( $actions, $term ) {
		if ( ! is_array( $actions ) || ! $term instanceof \WP_Term || ! isset( $actions['delete'] ) ) {
			return $actions;
		}

		$ids = self::group_of_original( (int) $term->term_id );

		if ( ! $ids || ! self::may_delete( $ids, $term->taxonomy ) ) {
			return $actions;
		}

		$url = wp_nonce_url( add_query_arg( array( 'action' => 'baza_helper_delete_term_group', 'term' => (int) $term->term_id, 'taxonomy' => $term->taxonomy ), admin_url( 'admin-post.php' ) ), 'baza_helper_delete_term_group_' . (int) $term->term_id );
		/* translators: %d: number of terms in all languages. */
		$ask = sprintf( __( 'Delete this term and all of its translations (%d terms) for good? A term has no Trash. The posts stay; they only lose these terms.', 'baza-helper' ), count( $ids ) );

		$actions['baza_helper_delete_term_group'] = '<a href="' . esc_url( $url ) . '" class="submitdelete" data-baza-confirm="' . esc_attr( $ask ) . '">' . esc_html__( 'Delete with translations', 'baza-helper' ) . '</a>';

		return $actions;
	}

	/**
	 * Deletes a term and every translation of it (the rights are checked for each, and nothing is deleted when one is refused).
	 *
	 * @return int|\WP_Error How many terms were deleted.
	 */
	public static function delete_group( int $term_id, string $taxonomy ) {
		$ids = in_array( $taxonomy, self::taxonomies(), true ) ? self::group_of_original( $term_id ) : array();

		if ( ! $ids ) {
			return new \WP_Error( 'none', __( 'This term has no translations to remove, or it is itself a translation.', 'baza-helper' ) );
		}

		if ( ! self::may_delete( $ids, $taxonomy ) ) {
			return new \WP_Error( 'denied', __( 'You are not allowed to delete one of these terms, or one of them is the default category.', 'baza-helper' ) );
		}

		$done = 0;

		foreach ( $ids as $one ) {
			$result = wp_delete_term( $one, $taxonomy );

			if ( true === $result ) {
				++$done;
			}
		}

		return $done;
	}

	public static function delete_group_request(): void {
		$id       = isset( $_GET['term'] ) ? absint( $_GET['term'] ) : 0;
		$taxonomy = isset( $_GET['taxonomy'] ) ? sanitize_key( wp_unslash( $_GET['taxonomy'] ) ) : '';

		check_admin_referer( 'baza_helper_delete_term_group_' . $id );

		$done = self::delete_group( $id, $taxonomy );

		if ( is_wp_error( $done ) ) {
			wp_die( esc_html( $done->get_error_message() ), '', array( 'response' => 'denied' === $done->get_error_code() ? 403 : 400, 'back_link' => true ) );
		}

		wp_safe_redirect( add_query_arg( array( 'taxonomy' => $taxonomy, 'post_type' => (string) ( get_taxonomy( $taxonomy )->object_type[0] ?? 'post' ), 'baza_helper_term_deleted' => $done ), admin_url( 'edit-tags.php' ) ) );
		exit;
	}

	public static function deleted_notice(): void {
		$count = isset( $_GET['baza_helper_term_deleted'] ) ? absint( $_GET['baza_helper_term_deleted'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only shows a message.

		if ( $count > 0 ) {
			/* translators: %d: number of terms. */
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( _n( '%d term deleted (the term and its translations).', '%d terms deleted (the term and its translations).', $count, 'baza-helper' ), $count ) ) . '</p></div>';
		}
	}

	/** Only the screens that list terms get the script (the same script as the posts). */
	public static function assets( string $hook ): void {
		if ( 'edit-tags.php' !== $hook || ! self::active() ) {
			return;
		}

		$taxonomy = isset( $_GET['taxonomy'] ) ? sanitize_key( wp_unslash( $_GET['taxonomy'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks the screen.

		if ( ! in_array( $taxonomy, self::taxonomies(), true ) ) {
			return;
		}

		TranslationLinks::enqueue_list_assets();
	}

	// ── Ajax ────────────────────────────────────────────────────────────────

	/** @return array{0:int,1:string} The term and its taxonomy, after the nonce and the rights are checked. */
	private static function begin(): array {
		check_ajax_referer( TranslationLinks::NONCE, 'nonce' );

		$id       = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$taxonomy = isset( $_POST['taxonomy'] ) ? sanitize_key( wp_unslash( $_POST['taxonomy'] ) ) : '';
		$ok       = self::guard( $id, $taxonomy );

		if ( is_wp_error( $ok ) ) {
			wp_send_json_error( array( 'message' => $ok->get_error_message() ), 403 );
		}

		return array( $id, $taxonomy );
	}

	/** @param true|\WP_Error $result */
	private static function reply( int $id, string $taxonomy, $result ): void {
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success( array( 'state' => self::state( $id, $taxonomy ) ) );
	}

	public static function ajax_state(): void {
		list( $id, $taxonomy ) = self::begin();
		wp_send_json_success( array( 'state' => self::state( $id, $taxonomy ) ) );
	}

	public static function ajax_unlink(): void {
		list( $id, $taxonomy ) = self::begin();
		$target                = isset( $_POST['target'] ) ? absint( $_POST['target'] ) : $id; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in begin().
		$done                  = self::unlink( $target, $taxonomy );

		self::reply( $id, $taxonomy, $done );
	}

	public static function ajax_link(): void {
		list( $id, $taxonomy ) = self::begin();
		$target                = isset( $_POST['target'] ) ? absint( $_POST['target'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in begin().
		$replace               = ! empty( $_POST['replace'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing

		self::reply( $id, $taxonomy, self::link( $id, $target, $taxonomy, $replace ) );
	}

	public static function ajax_language(): void {
		list( $id, $taxonomy ) = self::begin();
		$lang                  = isset( $_POST['lang'] ) ? sanitize_key( wp_unslash( $_POST['lang'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in begin().

		if ( ! isset( Content::languages()[ $lang ] ) ) {
			wp_send_json_error( array( 'message' => __( 'Choose one of the languages of the site.', 'baza-helper' ) ) );
		}

		Content::set_term_language( $id, $lang );

		self::reply( $id, $taxonomy, true );
	}

	public static function ajax_search(): void {
		list( $id, $taxonomy ) = self::begin();
		$lang                  = isset( $_POST['lang'] ) ? sanitize_key( wp_unslash( $_POST['lang'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in begin().
		$search                = isset( $_POST['q'] ) ? sanitize_text_field( wp_unslash( $_POST['q'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing

		if ( ! isset( Content::languages()[ $lang ] ) ) {
			wp_send_json_error( array( 'message' => __( 'Choose one of the languages of the site.', 'baza-helper' ) ) );
		}

		wp_send_json_success( array( 'posts' => self::candidates( $id, $taxonomy, $lang, $search ) ) );
	}
}

TermTranslationLinks::boot();
