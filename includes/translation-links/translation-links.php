<?php
/**
 * Translation links: which posts are translations of each other, seen and changed in one place.
 *
 * A column "Languages" in the list of every translated post type (a chip per language: linked, missing, this post), a "Translations" panel in
 * the editor sidebar (block editor and classic), and a tab that lists the posts of a type with the ones that are not linked first. In all three
 * a translation can be unlinked, an existing post of another language linked, a missing one created (the plugin's own "add translation" screen)
 * and a post without a language given one. Works through the same layer as the rest of the Translate tools (`Translate\Content`): Polylang, WPML,
 * any plugin that tells the Helper about itself with the filter `baza_helper_translation_driver`, and the Helper's own links. Plugins that keep
 * every language inside one post (TranslatePress, Weglot, GTranslate, qTranslate-XT) have nothing to link, so the module stays out of their way.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

use BazaHelper\Translate\Content;

defined( 'ABSPATH' ) || exit;

// The language helpers serve this tool whether or not the Translate tool is on.
if ( ! class_exists( '\\BazaHelper\\Translate\\Content' ) ) {
	require_once __DIR__ . '/../translate/providers.php';
	require_once __DIR__ . '/../translate/settings.php';
	require_once __DIR__ . '/../translate/engine.php';
	require_once __DIR__ . '/../translate/content.php';
}

final class TranslationLinks {

	public const NONCE = 'baza_helper_tl';

	/** The most posts of one type the overview looks at. */
	private const OVERVIEW_LIMIT = 2000;

	public static function boot(): void {
		add_action( 'admin_init', array( self::class, 'register' ) );
		add_action( 'add_meta_boxes', array( self::class, 'meta_box' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'save_post', array( self::class, 'forget' ) );
		add_action( 'enqueue_block_editor_assets', array( self::class, 'editor_assets' ) );
		foreach ( array( 'state', 'unlink', 'search', 'link', 'language', 'overview', 'repair' ) as $action ) {
			add_action( 'wp_ajax_baza_helper_tl_' . $action, array( self::class, 'ajax_' . $action ) );
		}
	}

	// ── What there is to work with ──────────────────────────────────────────

	/** Whether the site has languages whose posts can be linked. */
	public static function active(): bool {
		return Content::is_multilingual() && '' === Content::inline_plugin();
	}

	/** The post types that have translations. @return string[] */
	public static function types(): array {
		$out = array();
		foreach ( get_post_types( array( 'show_ui' => true ), 'names' ) as $type ) {
			if ( 'attachment' === $type || ! Content::is_translated_type( (string) $type ) ) {
				continue;
			}
			$out[] = (string) $type;
		}
		return $out;
	}

	/** The name of whatever keeps the links. */
	public static function linker_name(): string {
		switch ( Content::linker() ) {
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

	/** The flag of a language (its own address), '' when the plugin has none. */
	public static function flags(): array {
		static $flags = null;
		if ( null !== $flags ) {
			return $flags;
		}
		$flags = array();
		if ( function_exists( 'pll_languages_list' ) && function_exists( 'PLL' ) && is_object( PLL() ) && isset( PLL()->model ) ) {
			foreach ( (array) PLL()->model->get_languages_list() as $lang ) {
				$flags[ (string) $lang->slug ] = (string) ( $lang->flag_url ?? '' );
			}
		} elseif ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
			foreach ( (array) apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) ) as $code => $lang ) {
				$flags[ (string) $code ] = (string) ( $lang['country_flag_url'] ?? '' );
			}
		}
		return $flags;
	}

	/** The screen of the plugin that starts a translation of a post in a language ('' when the plugin has none). */
	private static function add_url( int $id, string $lang ): string {
		$type = (string) get_post_type( $id );
		switch ( Content::linker() ) {
			case 'polylang':
				return wp_nonce_url( add_query_arg( array( 'post_type' => $type, 'from_post' => $id, 'new_lang' => $lang ), admin_url( 'post-new.php' ) ), 'new-post-translation' );
			case 'wpml':
				// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
				$trid = apply_filters( 'wpml_element_trid', null, $id, 'post_' . $type );
				// phpcs:enable
				return $trid ? add_query_arg( array( 'post_type' => $type, 'trid' => (int) $trid, 'lang' => $lang, 'source_lang' => Content::post_language( $id ) ), admin_url( 'post-new.php' ) ) : '';
			default:
				return '';
		}
	}

	/** One post as a line of the panel. @return array<string,mixed> */
	private static function entry( int $id ): array {
		$post   = get_post( $id );
		$status = $post ? get_post_status_object( $post->post_status ) : null;
		return array(
			'id'           => $id,
			'title'        => $post ? ( '' !== trim( (string) $post->post_title ) ? wp_strip_all_tags( $post->post_title ) : __( '(no title)', 'baza-helper' ) ) : '',
			'status'       => $post ? (string) $post->post_status : '',
			'status_label' => $status ? (string) $status->label : '',
			'edit_url'     => $post && current_user_can( 'edit_post', $id ) ? (string) get_edit_post_link( $id, 'raw' ) : '',
		);
	}

	/**
	 * Everything the screens need to draw the translations of a post: a line per language of the site (the post in it, or what is missing), the
	 * posts linked under a language the site does not have, and what is wrong.
	 *
	 * @return array<string,mixed>
	 */
	public static function state( int $id ): array {
		$languages = Content::languages();
		$flags     = self::flags();
		$lang      = Content::post_language( $id );
		$group     = array_filter( Content::translations( $id ) );
		$rows      = array();
		foreach ( $languages as $code => $name ) {
			$code = (string) $code;
			$pid  = (int) ( $group[ $code ] ?? 0 );
			$row  = array(
				'code'    => $code,
				'name'    => (string) $name,
				'flag'    => (string) ( $flags[ $code ] ?? '' ),
				'current' => $pid === $id,
				'id'      => $pid,
			);
			if ( $pid ) {
				$row += self::entry( $pid );
			} else {
				$row['add_url'] = self::add_url( $id, $code );
			}
			$rows[] = $row;
			unset( $group[ $code ] );
		}
		// Posts linked under a language the site no longer has (a deleted language): shown so they can be unlinked.
		foreach ( $group as $code => $pid ) {
			$rows[] = array(
				'code'    => (string) $code,
				'name'    => (string) $code,
				'flag'    => '',
				'current' => (int) $pid === $id,
				'id'      => (int) $pid,
				'extra'   => true,
			) + self::entry( (int) $pid );
		}
		$problems = array();
		if ( '' === $lang || ! isset( $languages[ $lang ] ) ) {
			$problems[] = 'no_language';
		}
		$linked = count( array_filter( $rows, static fn( array $row ): bool => ! empty( $row['id'] ) ) );
		return array(
			'id'        => $id,
			'type'      => (string) get_post_type( $id ),
			'lang'      => $lang,
			'linker'    => self::linker_name(),
			'rows'      => $rows,
			'linked'    => $linked,
			'languages' => count( $languages ),
			'problems'  => $problems,
			'can'       => current_user_can( 'edit_post', $id ),
			'choices'   => $languages,
		);
	}

	/** none (not linked to anything), partial (some languages missing) or full. */
	private static function health( int $id ): string {
		$count = count( array_filter( Content::translations( $id ) ) );
		if ( $count < 2 ) {
			return 'none';
		}
		return $count < count( Content::languages() ) ? 'partial' : 'full';
	}

	/** Whether a post of another language has no translation in the default language (a post without a language counts too). */
	private static function lacks_default( int $id, string $default ): bool {
		$lang = Content::post_language( $id );
		if ( $lang === $default ) {
			return false;
		}
		return empty( Content::translations( $id )[ $default ] );
	}

	/**
	 * The posts of a type that are not linked to a post in the default language, kept for two minutes (and forgotten after every change made here).
	 *
	 * @return int[]
	 */
	public static function unlinked_ids( string $type ): array {
		$key    = 'baza_helper_tl_un_' . $type;
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$default = Content::default_language();
		$out     = array();
		foreach ( (array) get_posts(
			array(
				'post_type'        => $type,
				'post_status'      => array( 'publish', 'draft', 'pending', 'future', 'private' ),
				'posts_per_page'   => 5000,
				'orderby'          => 'ID',
				'order'            => 'DESC',
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'lang'             => '', // Polylang: every language, not the one of the screen (get_posts() leaves WPML's filters out).
			)
		) as $one ) {
			if ( self::lacks_default( (int) $one, $default ) ) {
				$out[] = (int) $one;
			}
		}
		set_transient( $key, $out, 2 * MINUTE_IN_SECONDS );
		return $out;
	}

	public static function forget(): void {
		foreach ( self::types() as $type ) {
			delete_transient( 'baza_helper_tl_un_' . $type );
		}
	}

	// ── Changing the links ──────────────────────────────────────────────────

	/** @return true|\WP_Error */
	private static function guard( int $id ) {
		$post = get_post( $id );
		if ( ! $post || ! current_user_can( 'edit_post', $id ) || ! Content::is_translated_type( $post->post_type ) ) {
			return new \WP_Error( 'denied', __( 'You cannot change the translations of this post.', 'baza-helper' ) );
		}
		return true;
	}

	/**
	 * Takes a post out of its group of translations: it keeps its language and becomes a post of its own.
	 *
	 * @return true|\WP_Error
	 */
	public static function unlink( int $id ) {
		$ok = self::guard( $id );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$lang = Content::post_language( $id );
		if ( '' === $lang ) {
			return new \WP_Error( 'no_language', __( 'This post has no language yet. Give it one first.', 'baza-helper' ) );
		}
		Content::link_group( array( $lang => $id ) );
		self::forget();
		return true;
	}

	/**
	 * Makes $target the translation of $id in the language of $target.
	 *
	 * @param bool $replace Take the place of the post that already holds that language in the group (it is unlinked).
	 * @return true|\WP_Error
	 */
	public static function link( int $id, int $target, bool $replace = false ) {
		$ok = self::guard( $id );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$ok = self::guard( $target );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		if ( $id === $target || get_post_type( $id ) !== get_post_type( $target ) ) {
			return new \WP_Error( 'type', __( 'Only two different posts of the same type can be linked.', 'baza-helper' ) );
		}
		$source = Content::post_language( $id );
		$lang   = Content::post_language( $target );
		$known  = Content::languages();
		if ( '' === $source || '' === $lang || ! isset( $known[ $lang ] ) ) {
			return new \WP_Error( 'no_language', __( 'Both posts need a language before they can be linked.', 'baza-helper' ) );
		}
		if ( $source === $lang ) {
			return new \WP_Error( 'same_language', __( 'The two posts are in the same language. Choose a post in another language.', 'baza-helper' ) );
		}
		$group = array_filter( array_map( 'intval', Content::translations( $id ) ) );
		$group[ $source ] = $id;
		$held  = (int) ( $group[ $lang ] ?? 0 );
		if ( $held && $held !== $target ) {
			if ( ! $replace ) {
				return new \WP_Error( 'occupied', __( 'This post already has a translation in that language. Unlink it first.', 'baza-helper' ) );
			}
			$done = self::unlink( $held );
			if ( is_wp_error( $done ) ) {
				return $done;
			}
		}
		$group[ $lang ] = $target;
		Content::link_group( $group );
		self::forget();
		return true;
	}

	/**
	 * Polylang only: puts back the groups whose list of translations was cut down (the description of the group says fewer posts than the group holds).
	 * An older version of an unlink did that to a whole group at once. Returns the number of groups repaired.
	 */
	public static function repair(): int {
		if ( 'wpml' === Content::linker() ) {
			return self::repair_wpml();
		}
		if ( 'polylang' !== Content::linker() || ! function_exists( 'pll_get_post_language' ) ) {
			return 0;
		}
		$fixed = 0;
		foreach ( (array) get_terms( array( 'taxonomy' => 'post_translations', 'hide_empty' => false, 'number' => 0 ) ) as $term ) {
			if ( ! $term instanceof \WP_Term ) {
				continue;
			}
			$ids = array_map( 'intval', (array) get_objects_in_term( (int) $term->term_id, 'post_translations' ) );
			if ( count( $ids ) < 2 ) {
				continue;
			}
			$map = array();
			foreach ( $ids as $pid ) {
				$code = (string) pll_get_post_language( $pid, 'slug' );
				if ( '' !== $code && ! isset( $map[ $code ] ) ) {
					$map[ $code ] = $pid;
				}
			}
			$old = maybe_unserialize( $term->description );
			$old = is_array( $old ) ? $old : array();
			$cur = array_diff_key( $old, array( 'sync' => 1 ) );
			ksort( $cur );
			ksort( $map );
			if ( count( $map ) < 2 || $cur === $map ) {
				continue;
			}
			if ( ! empty( $old['sync'] ) ) {
				$map['sync'] = $old['sync'];
			}
			wp_update_term( (int) $term->term_id, 'post_translations', array( 'description' => maybe_serialize( $map ) ) );
			++$fixed;
		}
		self::forget();
		return $fixed;
	}

	/**
	 * WPML cannot lose a group by an unlink (a post leaves its group alone), but its table keeps leftovers: rows of posts that were deleted
	 * and rows whose type no longer matches the post. Both are put right. Returns the number of rows repaired.
	 */
	private static function repair_wpml(): int {
		global $wpdb;
		$table = $wpdb->prefix . 'icl_translations';
		$fixed = 0;
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT t.translation_id, t.element_type, p.post_type, p.ID AS post_id FROM %i AS t LEFT JOIN %i AS p ON p.ID = t.element_id WHERE LEFT( t.element_type, 5 ) = 'post_' AND ( p.ID IS NULL OR t.element_type <> CONCAT( 'post_', p.post_type ) ) LIMIT 2000", $table, $wpdb->posts ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- WPML's own table, read once for the repair.
		foreach ( $rows as $row ) {
			if ( null === $row->post_id ) {
				$wpdb->delete( $table, array( 'translation_id' => (int) $row->translation_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- A row of a post that no longer exists.
			} else {
				$wpdb->update( $table, array( 'element_type' => 'post_' . $row->post_type ), array( 'translation_id' => (int) $row->translation_id ), array( '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The type of the post changed.
			}
			++$fixed;
		}
		self::forget();
		return $fixed;
	}

	/** @return true|\WP_Error */
	public static function set_language( int $id, string $lang ) {
		$ok = self::guard( $id );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		if ( ! isset( Content::languages()[ $lang ] ) ) {
			return new \WP_Error( 'language', __( 'Choose one of the languages of the site.', 'baza-helper' ) );
		}
		if ( count( array_filter( Content::translations( $id ) ) ) > 1 ) {
			return new \WP_Error( 'linked', __( 'Unlink the post before changing its language: its translations would no longer match it.', 'baza-helper' ) );
		}
		Content::set_language( $id, $lang );
		self::forget();
		return true;
	}

	/**
	 * The posts that could be the translation of $id in a language: its type, that language, not yet in its group, those whose title has the words.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function candidates( int $id, string $lang, string $search ): array {
		$args = array(
			'post_type'        => (string) get_post_type( $id ),
			'post_status'      => array( 'publish', 'draft', 'pending', 'future', 'private' ),
			'posts_per_page'   => 120,
			'orderby'          => 'modified',
			'order'            => 'DESC',
			'no_found_rows'    => true,
			'lang'             => $lang,
		);
		if ( '' !== $search ) {
			$args['s'] = $search;
		}
		$group = array_filter( Content::translations( $id ) );
		$out   = array();
		// WPML lists the posts of the language the admin is in: look in the language that was asked for, then go back.
		$wpml_back = '';
		if ( 'wpml' === Content::linker() ) {
			// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter and action.
			$wpml_back = (string) apply_filters( 'wpml_current_language', '' );
			do_action( 'wpml_switch_language', $lang );
			// phpcs:enable
		}
		// A WP_Query, not get_posts(): WPML's language filters must run here.
		$found = (array) ( new \WP_Query( $args ) )->posts;
		if ( 'wpml' === Content::linker() ) {
			do_action( 'wpml_switch_language', '' !== $wpml_back ? $wpml_back : null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own action.
		}
		foreach ( $found as $post ) {
			if ( count( $out ) >= 12 ) {
				break;
			}
			// Not a post that is in this group already, nor one the person cannot edit.
			if ( (int) $post->ID === $id || in_array( (int) $post->ID, array_map( 'intval', $group ), true ) || Content::post_language( (int) $post->ID ) !== $lang || ! current_user_can( 'edit_post', $post->ID ) ) {
				continue;
			}
			$line   = self::entry( (int) $post->ID );
			$others = array();
			foreach ( array_filter( Content::translations( (int) $post->ID ) ) as $code => $pid ) {
				if ( (int) $pid !== (int) $post->ID ) {
					$others[] = array( 'code' => (string) $code, 'title' => self::entry( (int) $pid )['title'] );
				}
			}
			$line['linked'] = $others;
			$out[]          = $line;
		}
		return $out;
	}

	// ── Screens ─────────────────────────────────────────────────────────────

	public static function register(): void {
		if ( ! self::active() || ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		add_action( 'pre_get_posts', array( self::class, 'filter_list' ) );
		add_filter( 'post_row_actions', array( self::class, 'row_actions' ), 20, 2 );
		add_filter( 'page_row_actions', array( self::class, 'row_actions' ), 20, 2 );
		add_action( 'admin_post_baza_helper_trash_group', array( self::class, 'trash_group' ) );
		// "Move to Trash with the translations" is red like WordPress's own Trash link (the row action is named by its key, not by "trash").
		add_action(
			'admin_enqueue_scripts',
			static function ( $hook ) {
				if ( 'edit.php' === $hook ) {
					wp_add_inline_style( 'list-tables', '.row-actions .baza_helper_trash_group a,.row-actions .baza_helper_trash_group a:focus{color:#b32d2e}.row-actions .baza_helper_trash_group a:hover{color:#8a2424}' );
				}
			}
		);
		add_action( 'admin_notices', array( self::class, 'trashed_notice' ) );
		foreach ( self::types() as $type ) {
			add_filter( "views_edit-{$type}", array( self::class, 'view' ) );
			add_filter( "manage_{$type}_posts_columns", array( self::class, 'column' ), 999 );
			add_action( "manage_{$type}_posts_custom_column", array( self::class, 'cell' ), 10, 2 );
		}
	}

	/** The posts of the group of a post in the default language, with the post itself (ids). @return int[] */
	private static function group_of_original( int $id ): array {
		if ( Content::post_language( $id ) !== Content::default_language() ) {
			return array();
		}
		$ids = array_map( 'intval', array_values( array_filter( Content::translations( $id ) ) ) );

		return count( $ids ) > 1 ? array_values( array_unique( $ids ) ) : array();
	}

	/** "Move to Trash with the translations" under the title of a post in the default language that has translations (never under a translation). */
	public static function row_actions( array $actions, $post ): array {
		if ( ! $post instanceof \WP_Post || ! in_array( $post->post_type, self::types(), true ) || ! isset( $actions['trash'] ) ) {
			return $actions;
		}
		$ids = self::group_of_original( (int) $post->ID );
		if ( ! $ids ) {
			return $actions;
		}
		foreach ( $ids as $one ) {
			if ( ! current_user_can( 'delete_post', $one ) ) {
				return $actions;
			}
		}
		$url = wp_nonce_url( add_query_arg( array( 'action' => 'baza_helper_trash_group', 'post' => (int) $post->ID ), admin_url( 'admin-post.php' ) ), 'baza_helper_trash_group_' . (int) $post->ID );
		/* translators: %d: number of posts in all languages. */
		$ask = sprintf( __( 'Move this post and all of its translations (%d posts) to the Trash?', 'baza-helper' ), count( $ids ) );
		$actions['baza_helper_trash_group'] = '<a href="' . esc_url( $url ) . '" class="submitdelete" data-baza-confirm="' . esc_attr( $ask ) . '">' . esc_html__( 'Trash with translations', 'baza-helper' ) . '</a>';

		return $actions;
	}

	/** Moves the post and every translation of it to the Trash (they can be restored from there), then back to the list. */
	public static function trash_group(): void {
		$id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		check_admin_referer( 'baza_helper_trash_group_' . $id );
		$ids = $id ? self::group_of_original( $id ) : array();
		if ( ! $ids ) {
			wp_die( esc_html__( 'This post has no translations to remove, or it is itself a translation.', 'baza-helper' ), '', array( 'back_link' => true ) );
		}
		foreach ( $ids as $one ) {
			if ( ! current_user_can( 'delete_post', $one ) ) {
				wp_die( esc_html__( 'You are not allowed to remove one of these posts.', 'baza-helper' ), '', array( 'response' => 403, 'back_link' => true ) );
			}
		}
		$done = 0;
		foreach ( $ids as $one ) {
			if ( wp_trash_post( $one ) ) {
				++$done;
			}
		}
		self::forget();
		wp_safe_redirect( add_query_arg( array( 'post_type' => (string) get_post_type( $id ), 'baza_helper_trashed' => $done ), admin_url( 'edit.php' ) ) );
		exit;
	}

	public static function trashed_notice(): void {
		$count = isset( $_GET['baza_helper_trashed'] ) ? absint( $_GET['baza_helper_trashed'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only shows a message.
		if ( $count > 0 ) {
			/* translators: %d: number of posts. */
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( _n( '%d post moved to the Trash (the post and its translations).', '%d posts moved to the Trash (the post and its translations).', $count, 'baza-helper' ), $count ) ) . '</p></div>';
		}
	}

	/** "Not linked to EN (12)" among the links above a list: the posts that have no translation in the default language. */
	public static function view( $views ) {
		$type = isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : 'post'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks the list.
		if ( ! is_array( $views ) || ! in_array( $type, self::types(), true ) ) {
			return $views;
		}
		$default = strtoupper( Content::default_language() );
		$count   = count( self::unlinked_ids( $type ) );
		$on      = isset( $_GET['baza_helper_tl'] ) && 'unlinked' === sanitize_key( wp_unslash( $_GET['baza_helper_tl'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$url     = add_query_arg( array( 'post_type' => $type, 'baza_helper_tl' => 'unlinked' ), admin_url( 'edit.php' ) );
		/* translators: %s: language code of the default language. */
		$label   = sprintf( __( 'Not linked to %s', 'baza-helper' ), $default );
		$views['baza_helper_tl_unlinked'] = '<a href="' . esc_url( $url ) . '"' . ( $on ? ' class="current" aria-current="page"' : '' ) . '>' . esc_html( $label ) . ' <span class="count">(' . (int) $count . ')</span></a>';
		return $views;
	}

	/** The list of that view. */
	public static function filter_list( $query ): void {
		if ( ! is_admin() || ! $query instanceof \WP_Query || ! $query->is_main_query() || ! isset( $_GET['baza_helper_tl'] ) || 'unlinked' !== sanitize_key( wp_unslash( $_GET['baza_helper_tl'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks the list.
			return;
		}
		$type = (string) $query->get( 'post_type' );
		if ( ! in_array( $type, self::types(), true ) ) {
			return;
		}
		$ids = self::unlinked_ids( $type );
		$query->set( 'post__in', $ids ? $ids : array( 0 ) );
		$query->set( 'post_status', array( 'publish', 'draft', 'pending', 'future', 'private' ) );
	}

	/**
	 * The column is the last one of the list. It does what the language columns of the multilingual plugin do (a flag per language, a way to the
	 * translation) and more, so those columns (Polylang: language_xx, WPML: icl_translations) are taken away: seven narrow columns of icons made the
	 * list wider than the screen and broke the dragging of rows. The filter `baza_helper_tl_hide_plugin_columns` keeps them.
	 */
	public static function column( array $columns ): array {
		if ( apply_filters( 'baza_helper_tl_hide_plugin_columns', true ) ) {
			foreach ( array_keys( $columns ) as $key ) {
				if ( 0 === strpos( (string) $key, 'language_' ) || 'icl_translations' === $key ) {
					unset( $columns[ $key ] );
				}
			}
		}
		$columns['baza_helper_tl'] = __( 'Languages', 'baza-helper' );
		return $columns;
	}

	public static function cell( string $column, int $post_id ): void {
		if ( 'baza_helper_tl' !== $column ) {
			return;
		}
		echo '<div class="baza-helper-tl-cell" data-state="' . esc_attr( (string) wp_json_encode( self::state( $post_id ) ) ) . '"></div>';
	}

	/** The classic editor box (the block editor has its own panel in the sidebar). */
	public static function meta_box( string $type, $post ): void {
		if ( ! self::active() || ! in_array( $type, self::types(), true ) || ! $post instanceof \WP_Post || ! current_user_can( 'edit_post', $post->ID ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( $screen && method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor() ) {
			return;
		}
		add_meta_box(
			'baza_helper_tl',
			__( 'Translations', 'baza-helper' ),
			static function ( \WP_Post $current ): void {
				echo '<div class="baza-helper-tl-box" data-post="' . (int) $current->ID . '"></div>';
			},
			$type,
			'side',
			'high'
		);
	}

	/** Strings and settings of the screens. @return array<string,mixed> */
	private static function data(): array {
		return array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( self::NONCE ),
			'types'   => self::types(),
			'i18n'    => array(
				'title'       => __( 'Translations', 'baza-helper' ),
				'manage'      => __( 'Manage translations', 'baza-helper' ),
				'loading'     => __( 'Loading…', 'baza-helper' ),
				'error'       => __( 'Request failed.', 'baza-helper' ),
				'thisPost'    => __( 'This post', 'baza-helper' ),
				'thisTerm'    => __( 'This term', 'baza-helper' ),
				'linked'      => __( 'Linked', 'baza-helper' ),
				'missing'     => __( 'Not created', 'baza-helper' ),
				'noLang'      => __( 'This post has no language', 'baza-helper' ),
				'noLangHelp'  => __( 'Give it one so it can be linked to its translations.', 'baza-helper' ),
				'setLang'     => __( 'Set the language', 'baza-helper' ),
				'unlink'      => __( 'Unlink', 'baza-helper' ),
				'unlinkThis'  => __( 'Unlink this post from the others', 'baza-helper' ),
				'confirm'     => __( 'Unlink?', 'baza-helper' ),
				'yes'         => __( 'Yes, unlink', 'baza-helper' ),
				'no'          => __( 'Cancel', 'baza-helper' ),
				'linkExist'   => __( 'Link existing', 'baza-helper' ),
				'create'      => __( 'Create', 'baza-helper' ),
				'edit'        => __( 'Edit', 'baza-helper' ),
				'search'      => __( 'Search by title…', 'baza-helper' ),
				'nothing'     => __( 'No post of this type in that language.', 'baza-helper' ),
				'link'        => __( 'Link', 'baza-helper' ),
				'replace'     => __( 'Replace', 'baza-helper' ),
				'replaceWith' => __( 'Replace with another post', 'baza-helper' ),
				'nowLinked'   => __( 'Now linked with', 'baza-helper' ),
				'moves'       => __( 'Linking takes it out of that group.', 'baza-helper' ),
				'close'       => __( 'Close', 'baza-helper' ),
				'done'        => __( 'Saved.', 'baza-helper' ),
				'notLinked'   => __( 'Not linked to any translation', 'baza-helper' ),
				/* translators: 1: number of linked languages, 2: number of languages. */
				'of'          => __( '%1$d of %2$d languages', 'baza-helper' ),
				'cannot'      => __( 'You cannot change these translations.', 'baza-helper' ),
				'keep'        => __( 'Choose the post of another language that is its translation.', 'baza-helper' ),
				'tip'         => __( 'The links are saved at once, you do not need to update the post.', 'baza-helper' ),
				/* translators: %d: number of groups. */
				'repaired'    => __( '%d groups of translations put back together.', 'baza-helper' ),
				'repairNone'  => __( 'Every group of translations is in order.', 'baza-helper' ),
			),
		);
	}

	public static function assets( string $hook ): void {
		if ( ! self::active() || ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		$on_list   = 'edit.php' === $hook;
		$on_screen = in_array( $hook, array( 'post.php', 'post-new.php' ), true );
		$on_tab    = false !== strpos( $hook, 'baza-helper' ) && isset( $_GET['section'] ) && 'translation-links' === sanitize_key( wp_unslash( $_GET['section'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks the screen.
		if ( ! $on_list && ! $on_screen && ! $on_tab ) {
			return;
		}
		if ( $on_list ) {
			$type = isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : 'post'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( ! in_array( $type, self::types(), true ) ) {
				return;
			}
		}
		\BazaHelper\Assets::script( 'translation-links', $on_tab );
		\BazaHelper\Assets::data( 'translation-links', 'bazaHelperTL', self::data() );
		if ( $on_list ) {
			\BazaHelper\Assets::confirm(); // "Trash with translations" asks in the plugin's own dialog, not the browser's.
		}
	}

	/** The script and its data on a list of terms (`TermTranslationLinks`): the same renderer as the lists of posts. */
	public static function enqueue_list_assets(): void {
		\BazaHelper\Assets::script( 'translation-links', false );
		\BazaHelper\Assets::data( 'translation-links', 'bazaHelperTL', self::data() );
		\BazaHelper\Assets::confirm(); // "Delete with translations" asks in the plugin's own dialog, not the browser's.
	}

	public static function editor_assets(): void {
		if ( ! self::active() || ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		\BazaHelper\Assets::editor( 'translation-links' );
		\BazaHelper\Assets::data( 'translation-links', 'bazaHelperTL', self::data() );
		\BazaHelper\Assets::script( 'translation-links-editor', false );
	}

	// ── Ajax ────────────────────────────────────────────────────────────────

	private static function begin(): int {
		check_ajax_referer( self::NONCE, 'nonce' );
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		if ( ! $id || ! get_post( $id ) || ! current_user_can( 'edit_post', $id ) ) {
			wp_send_json_error( array( 'message' => __( 'You cannot change the translations of this post.', 'baza-helper' ) ), 403 );
		}
		return $id;
	}

	/** @param true|\WP_Error $result */
	private static function reply( int $id, $result ): void {
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( array( 'state' => self::state( $id ) ) );
	}

	public static function ajax_state(): void {
		$id = self::begin();
		wp_send_json_success( array( 'state' => self::state( $id ) ) );
	}

	public static function ajax_unlink(): void {
		$id     = self::begin();
		$target = isset( $_POST['target'] ) ? absint( $_POST['target'] ) : $id; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in begin().
		self::reply( $id, self::unlink( $target ) );
	}

	public static function ajax_link(): void {
		$id      = self::begin();
		$target  = isset( $_POST['target'] ) ? absint( $_POST['target'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in begin().
		$replace = ! empty( $_POST['replace'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		self::reply( $id, self::link( $id, $target, $replace ) );
	}

	public static function ajax_language(): void {
		$id   = self::begin();
		$lang = isset( $_POST['lang'] ) ? sanitize_key( wp_unslash( $_POST['lang'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in begin().
		self::reply( $id, self::set_language( $id, $lang ) );
	}

	public static function ajax_search(): void {
		$id     = self::begin();
		$lang   = isset( $_POST['lang'] ) ? sanitize_key( wp_unslash( $_POST['lang'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in begin().
		$search = isset( $_POST['q'] ) ? sanitize_text_field( wp_unslash( $_POST['q'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! isset( Content::languages()[ $lang ] ) ) {
			wp_send_json_error( array( 'message' => __( 'Choose one of the languages of the site.', 'baza-helper' ) ) );
		}
		wp_send_json_success( array( 'posts' => self::candidates( $id, $lang, $search ) ) );
	}

	/** Puts back the Polylang groups that were cut down (administrators only). */
	public static function ajax_repair(): void {
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You cannot change the translations.', 'baza-helper' ) ), 403 );
		}
		wp_send_json_success( array( 'fixed' => self::repair() ) );
	}

	/** The tab: the posts of a type, the ones without links first. */
	public static function ajax_overview(): void {
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( array( 'message' => __( 'You cannot change the translations.', 'baza-helper' ) ), 403 );
		}
		$type   = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : 'post';
		$filter = isset( $_POST['filter'] ) ? sanitize_key( wp_unslash( $_POST['filter'] ) ) : 'problems';
		$page   = isset( $_POST['page'] ) ? max( 1, absint( $_POST['page'] ) ) : 1;
		$search = isset( $_POST['q'] ) ? sanitize_text_field( wp_unslash( $_POST['q'] ) ) : '';
		if ( ! in_array( $type, self::types(), true ) ) {
			wp_send_json_error( array( 'message' => __( 'This post type has no translations.', 'baza-helper' ) ) );
		}
		$ids    = (array) get_posts(
			array(
				'post_type'        => $type,
				'post_status'      => array( 'publish', 'draft', 'pending', 'future', 'private' ),
				'posts_per_page'   => self::OVERVIEW_LIMIT,
				'orderby'          => 'modified',
				'order'            => 'DESC',
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'lang'             => '',
				's'                => $search,
			)
		);
		$counts  = array( 'none' => 0, 'partial' => 0, 'full' => 0, 'nodefault' => 0 );
		$keep    = array();
		$default = Content::default_language();
		foreach ( $ids as $one ) {
			$health = self::health( (int) $one );
			++$counts[ $health ];
			$lacks = self::lacks_default( (int) $one, $default );
			if ( $lacks ) {
				++$counts['nodefault'];
			}
			if ( 'all' === $filter || ( 'problems' === $filter && 'full' !== $health ) || $filter === $health || ( 'nodefault' === $filter && $lacks ) ) {
				$keep[] = (int) $one;
			}
		}
		$per   = 20;
		$total = count( $keep );
		$slice = array_slice( $keep, ( $page - 1 ) * $per, $per );
		$rows  = array();
		foreach ( $slice as $one ) {
			$rows[] = array( 'state' => self::state( $one ), 'title' => self::entry( $one ) );
		}
		wp_send_json_success(
			array(
				'rows'    => $rows,
				'counts'  => $counts,
				'total'   => $total,
				'pages'   => (int) max( 1, ceil( $total / $per ) ),
				'page'    => $page,
				'limited' => count( $ids ) >= self::OVERVIEW_LIMIT,
			)
		);
	}
}

TranslationLinks::boot();
