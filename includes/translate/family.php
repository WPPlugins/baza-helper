<?php
/**
 * Translations as a family: from any list of posts, pages, products, categories and tags,
 *  - "Compare translations" opens a window that shows every language side by side (title, address, excerpt, text) to compare and edit them all
 *    at once, with the standard WordPress save rules (capabilities, kses, sanitised addresses). A page built with Elementor shows its text as
 *    read-only (its text lives in the builder) with a link to edit it there;
 *  - "Delete with translations" (only for the main item: the one the translations were made from, or the default language with Polylang)
 *    moves the item, all its translations and their child pages to the Trash in one step, after a confirmation that says how many.
 * Works with Polylang, WPML and the translations the Helper's own Translate tool makes. Free in every plan.
 *
 * @package BazaHelper
 */

namespace BazaHelper\Translate;

defined( 'ABSPATH' ) || exit;

final class Family {

	public const NONCE = 'baza_helper_family';

	public static function boot(): void {
		add_action( 'admin_init', array( self::class, 'register' ) );
		add_action( 'admin_post_baza_helper_family_delete', array( self::class, 'handle_delete' ) );
		add_action( 'wp_ajax_baza_helper_family_get', array( self::class, 'ajax_get' ) );
		add_action( 'wp_ajax_baza_helper_family_save', array( self::class, 'ajax_save' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'admin_notices', array( self::class, 'notice' ) );
	}

	public static function register(): void {
		add_filter( 'post_row_actions', array( self::class, 'post_row' ), 30, 2 );
		add_filter( 'page_row_actions', array( self::class, 'post_row' ), 30, 2 );
		foreach ( get_taxonomies( array( 'public' => true ) ) as $taxonomy ) {
			add_filter( "{$taxonomy}_row_actions", array( self::class, 'term_row' ), 30, 2 );
		}
	}

	// ── The family ───────────────────────────────────────────────────────────

	/** The item and its translations: language code => id (the item itself included). @return array<string,int> */
	public static function twins( string $kind, int $id, string $taxonomy = '' ): array {
		$out  = array();
		$root = (int) ( 'term' === $kind ? get_term_meta( $id, '_baza_helper_translated_from', true ) : get_post_meta( $id, '_baza_helper_translated_from', true ) );
		$root = $root ? $root : $id;
		foreach ( array_keys( Content::languages() ) as $code ) {
			$code = (string) $code;
			$twin = 'term' === $kind ? Content::term_twin( $root, $taxonomy, $code ) : Content::existing( $root, $code );
			if ( $twin ) {
				$out[ $code ] = (int) $twin;
			}
		}
		if ( 'post' === $kind && ! in_array( $root, $out, true ) ) {
			$out[ Content::post_language( $root ) ] = $root;
		}
		if ( ! in_array( $id, $out, true ) ) {
			$out[ 'post' === $kind ? Content::post_language( $id ) : (string) $id ] = $id;
		}
		return $out;
	}

	/** The main item of a family: the one the translations were made from (the default language with Polylang). */
	public static function is_parent( int $post_id ): bool {
		if ( count( self::twins( 'post', $post_id ) ) < 2 || get_post_meta( $post_id, '_baza_helper_translated_from', true ) ) {
			return false;
		}
		if ( function_exists( 'pll_default_language' ) && function_exists( 'pll_get_post_language' ) ) {
			return (string) pll_get_post_language( $post_id, 'slug' ) === (string) pll_default_language( 'slug' );
		}
		return true;
	}

	/** The posts that go with an item: its children and theirs. @return int[] */
	private static function children( int $post_id, int $depth = 3 ): array {
		if ( $depth < 1 || ! is_post_type_hierarchical( (string) get_post_type( $post_id ) ) ) {
			return array();
		}
		$ids = array();
		foreach ( (array) get_posts(
			array(
				'post_type'      => get_post_type( $post_id ),
				'post_parent'    => $post_id,
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page' => 100,
				'fields'         => 'ids',
			)
		) as $child ) {
			$ids[] = (int) $child;
			$ids   = array_merge( $ids, self::children( (int) $child, $depth - 1 ) );
		}
		return $ids;
	}

	/** Everything "Delete with translations" takes: the item, its translations and the children of all of them. @return int[] */
	private static function doomed( int $post_id ): array {
		$ids = array_values( self::twins( 'post', $post_id ) );
		foreach ( $ids as $id ) {
			$ids = array_merge( $ids, self::children( (int) $id ) );
		}
		return array_values( array_unique( array_map( 'intval', $ids ) ) );
	}

	// ── Row actions ──────────────────────────────────────────────────────────

	/** @param array<string,string> $actions @param \WP_Post $post @return array<string,string> */
	public static function post_row( $actions, $post ) {
		if ( ! is_array( $actions ) || ! $post instanceof \WP_Post || 'trash' === $post->post_status || ! current_user_can( 'edit_post', $post->ID ) ) {
			return $actions;
		}
		if ( count( self::twins( 'post', $post->ID ) ) > 1 ) {
			$actions['baza_helper_compare'] = '<a href="#" data-baza-family="post" data-id="' . (int) $post->ID . '">' . esc_html__( 'Compare translations', 'baza-helper' ) . '</a>';
			if ( self::is_parent( $post->ID ) && current_user_can( 'delete_post', $post->ID ) ) {
				$count = count( self::doomed( $post->ID ) );
				$url   = wp_nonce_url( admin_url( 'admin-post.php?action=baza_helper_family_delete&post=' . (int) $post->ID ), 'baza_helper_family_delete_' . (int) $post->ID );
				/* translators: %d: number of items that go to the Trash together. */
				$ask = sprintf( _n( 'Move %d item (this one, its translations and their child pages) to the Trash?', 'Move %d items (this one, its translations and their child pages) to the Trash?', $count, 'baza-helper' ), $count );
				$actions['baza_helper_delete_family'] = '<a href="' . esc_url( $url ) . '" class="submitdelete" data-baza-confirm="' . esc_attr( $ask ) . '">' . esc_html__( 'Delete with translations', 'baza-helper' ) . '</a>';
			}
		}
		return $actions;
	}

	/** @param array<string,string> $actions @param \WP_Term $term @return array<string,string> */
	public static function term_row( $actions, $term ) {
		if ( ! is_array( $actions ) || ! $term instanceof \WP_Term || ! current_user_can( 'edit_term', $term->term_id ) ) {
			return $actions;
		}
		if ( count( self::twins( 'term', $term->term_id, $term->taxonomy ) ) > 1 ) {
			$actions['baza_helper_compare'] = '<a href="#" data-baza-family="term" data-id="' . (int) $term->term_id . '" data-taxonomy="' . esc_attr( $term->taxonomy ) . '">' . esc_html__( 'Compare translations', 'baza-helper' ) . '</a>';
		}
		return $actions;
	}

	// ── Delete ───────────────────────────────────────────────────────────────

	public static function handle_delete(): void {
		$id = isset( $_GET['post'] ) ? absint( wp_unslash( $_GET['post'] ) ) : 0;
		check_admin_referer( 'baza_helper_family_delete_' . $id );
		if ( ! $id || ! get_post( $id ) || ! current_user_can( 'delete_post', $id ) || ! self::is_parent( $id ) ) {
			wp_die( esc_html__( 'You cannot delete this item with its translations.', 'baza-helper' ), '', array( 'response' => 403 ) );
		}
		$type  = (string) get_post_type( $id );
		$moved = 0;
		foreach ( self::doomed( $id ) as $one ) {
			if ( current_user_can( 'delete_post', $one ) && wp_trash_post( $one ) ) {
				++$moved;
			}
		}
		wp_safe_redirect( add_query_arg( 'baza_helper_family_trashed', $moved, admin_url( 'edit.php' . ( 'post' === $type ? '' : '?post_type=' . $type ) ) ) );
		exit;
	}

	public static function notice(): void {
		if ( ! isset( $_GET['baza_helper_family_trashed'] ) || ! current_user_can( 'edit_posts' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only says how many items were moved.
			return;
		}
		$n = absint( wp_unslash( $_GET['baza_helper_family_trashed'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		/* translators: %d: number of items moved to the Trash. */
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( _n( '%d item moved to the Trash (with its translations).', '%d items moved to the Trash (with their translations).', $n, 'baza-helper' ), $n ) ) . '</p></div>';
	}

	// ── The window ───────────────────────────────────────────────────────────

	private static function builder_post( int $id ): bool {
		return (bool) get_post_meta( $id, '_elementor_data', true ) || 'builder' === (string) get_post_meta( $id, '_elementor_edit_mode', true );
	}

	/** Checked in every endpoint: the nonce and the kind. @return array{0:string,1:int,2:string} */
	private static function request(): array {
		check_ajax_referer( self::NONCE, 'nonce' );
		$kind = isset( $_POST['kind'] ) && 'term' === $_POST['kind'] ? 'term' : 'post';
		$id   = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		$tax  = isset( $_POST['taxonomy'] ) ? sanitize_key( wp_unslash( $_POST['taxonomy'] ) ) : '';
		if ( ! $id || ( 'term' === $kind && ! taxonomy_exists( $tax ) ) ) {
			wp_send_json_error( array( 'message' => __( 'Nothing to compare.', 'baza-helper' ) ), 400 );
		}
		return array( $kind, $id, $tax );
	}

	public static function ajax_get(): void {
		list( $kind, $id, $tax ) = self::request();
		$items                   = array();
		foreach ( self::twins( $kind, $id, $tax ) as $code => $one ) {
			if ( 'term' === $kind ) {
				$term = get_term( $one, $tax );
				if ( ! $term instanceof \WP_Term ) {
					continue;
				}
				$items[] = array(
					'lang'   => (string) $code,
					'id'     => $one,
					'can'    => current_user_can( 'edit_term', $one ),
					'edit'   => (string) get_edit_term_link( $one, $tax ),
					'status' => '',
					'fields' => array(
						'name'        => (string) $term->name,
						'slug'        => (string) $term->slug,
						'description' => (string) $term->description,
					),
				);
				continue;
			}
			$post = get_post( $one );
			if ( ! $post instanceof \WP_Post || ! current_user_can( 'edit_post', $one ) ) {
				continue;
			}
			$builder = self::builder_post( $one );
			$items[] = array(
				'lang'    => (string) $code,
				'id'      => $one,
				'can'     => true,
				'edit'    => (string) get_edit_post_link( $one, 'raw' ),
				'status'  => (string) $post->post_status,
				'builder' => $builder,
				'fields'  => array(
					'title'   => (string) $post->post_title,
					'slug'    => (string) $post->post_name,
					'excerpt' => (string) $post->post_excerpt,
					'content' => $builder ? '' : (string) $post->post_content,
				),
			);
		}
		wp_send_json_success(
			array(
				'kind'      => $kind,
				'languages' => Content::languages(),
				'items'     => $items,
			)
		);
	}

	public static function ajax_save(): void {
		list( $kind, $id, $tax ) = self::request();
		$family                  = array_values( self::twins( $kind, $id, $tax ) );
		$rows                    = \BazaHelper\Request::posted_json( 'items' ) ?? array();
		$saved                   = 0;
		$failed                  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$one = isset( $row['id'] ) ? (int) $row['id'] : 0;
			$f   = isset( $row['fields'] ) && is_array( $row['fields'] ) ? $row['fields'] : array();
			if ( ! in_array( $one, $family, true ) ) {
				continue;
			}
			if ( 'term' === $kind ) {
				if ( ! current_user_can( 'edit_term', $one ) ) {
					$failed[] = $one;
					continue;
				}
				$done = wp_update_term(
					$one,
					$tax,
					array(
						'name'        => sanitize_text_field( (string) ( $f['name'] ?? '' ) ),
						'slug'        => sanitize_title( (string) ( $f['slug'] ?? '' ) ),
						'description' => wp_kses_post( (string) ( $f['description'] ?? '' ) ),
					)
				);
			} else {
				if ( ! current_user_can( 'edit_post', $one ) ) {
					$failed[] = $one;
					continue;
				}
				$args = array(
					'ID'           => $one,
					'post_title'   => sanitize_text_field( (string) ( $f['title'] ?? '' ) ),
					'post_excerpt' => sanitize_textarea_field( (string) ( $f['excerpt'] ?? '' ) ),
				);
				if ( '' !== (string) ( $f['slug'] ?? '' ) ) {
					$args['post_name'] = sanitize_title( (string) $f['slug'] );
				}
				if ( ! self::builder_post( $one ) && isset( $f['content'] ) ) {
					$args['post_content'] = (string) $f['content'];
				}
				$done = wp_update_post( wp_slash( $args ), true );
			}
			if ( is_wp_error( $done ) ) {
				$failed[] = $one;
			} else {
				++$saved;
			}
		}
		wp_send_json_success(
			array(
				'saved'  => $saved,
				'failed' => $failed,
			)
		);
	}

	public static function assets( string $hook ): void {
		if ( ! in_array( $hook, array( 'edit.php', 'edit-tags.php' ), true ) || ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		\BazaHelper\Assets::script( 'family', false );
		\BazaHelper\Assets::confirm(); // "Delete with translations" asks in the plugin's own dialog, not the browser's.
		\BazaHelper\Assets::data(
			'family',
			'bazaHelperFamily',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( self::NONCE ),
				'i18n'    => array(
					'title'     => __( 'Translations side by side', 'baza-helper' ),
					'loading'   => __( 'Loading…', 'baza-helper' ),
					'save'      => __( 'Save all', 'baza-helper' ),
					'saving'    => __( 'Saving…', 'baza-helper' ),
					'close'     => __( 'Close', 'baza-helper' ),
					'saved'     => __( 'Saved.', 'baza-helper' ),
					'failed'    => __( 'Some translations could not be saved.', 'baza-helper' ),
					'error'     => __( 'Request failed.', 'baza-helper' ),
					'nochange'  => __( 'Nothing was changed.', 'baza-helper' ),
					'edit'      => __( 'Open editor', 'baza-helper' ),
					'builder'   => __( 'Built with a page builder: edit the text there.', 'baza-helper' ),
					'blocks'    => __( 'Block markup: change only the text between the tags.', 'baza-helper' ),
					'title_f'   => __( 'Title', 'baza-helper' ),
					'name_f'    => __( 'Name', 'baza-helper' ),
					'slug_f'    => __( 'Address (slug)', 'baza-helper' ),
					'excerpt_f' => __( 'Excerpt', 'baza-helper' ),
					'content_f' => __( 'Text', 'baza-helper' ),
					'desc_f'    => __( 'Description', 'baza-helper' ),
					'chars'     => __( 'characters', 'baza-helper' ),
				),
			)
		);
	}
}
