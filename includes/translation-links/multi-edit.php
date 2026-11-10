<?php
/**
 * Edit a post in all of its languages on one screen: a column for every translation (title, address, excerpt and text), side by side, scrolling to
 * the right when there are many languages. Opened from "All languages" under the title of a post in a list. For text that lives in the post itself
 * (the block editor, the classic editor); a post made with a page builder (Elementor, Divi, Beaver Builder, WPBakery, Bricks, Oxygen, Breakdance)
 * keeps its content elsewhere and is not offered here.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

use BazaHelper\Translate\Content;

defined( 'ABSPATH' ) || exit;

final class MultiEdit {

	public const PAGE = 'baza-helper-all-languages';

	public static function boot(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_post_baza_helper_all_languages', array( self::class, 'save' ) );
		add_filter( 'post_row_actions', array( self::class, 'row_actions' ), 25, 2 );
		add_filter( 'page_row_actions', array( self::class, 'row_actions' ), 25, 2 );
	}

	public static function menu(): void {
		// A page with no menu item of its own: it is reached from a list.
		add_submenu_page( null, __( 'All languages', 'baza-helper' ), '', 'edit_posts', self::PAGE, array( self::class, 'render' ) );
	}

	/** Whether a page builder owns the content of the post (Elementor, Divi, Beaver Builder, WPBakery, Bricks, Oxygen, Breakdance). */
	public static function built_with_builder( int $id ): bool {
		return 'builder' === get_post_meta( $id, '_elementor_edit_mode', true )
			|| 'on' === get_post_meta( $id, 'et_pb_use_builder', true )
			|| (bool) get_post_meta( $id, '_fl_builder_enabled', true )
			|| 'true' === get_post_meta( $id, '_wpb_vc_js_status', true )
			|| '' !== (string) get_post_meta( $id, '_bricks_page_content_2', true ) && false !== get_post_meta( $id, '_bricks_page_content_2', true )
			|| '' !== (string) get_post_meta( $id, 'ct_builder_json', true )
			|| '' !== (string) get_post_meta( $id, '_breakdance_data', true );
	}

	/** The ids of the post and its translations, original first. @return int[] */
	private static function group( int $id ): array {
		$ids = array_map( 'intval', array_values( array_filter( Content::translations( $id ) ) ) );
		if ( ! in_array( $id, $ids, true ) ) {
			$ids[] = $id;
		}
		$default = Content::default_language();
		usort( $ids, static fn( int $a, int $b ): int => ( Content::post_language( $a ) === $default ? 0 : 1 ) <=> ( Content::post_language( $b ) === $default ? 0 : 1 ) );

		return array_values( array_unique( $ids ) );
	}

	public static function url( int $id ): string {
		return add_query_arg( array( 'page' => self::PAGE, 'post' => $id ), admin_url( 'admin.php' ) );
	}

	public static function row_actions( array $actions, $post ): array {
		if ( ! $post instanceof \WP_Post || ! TranslationLinks::active() || ! in_array( $post->post_type, TranslationLinks::types(), true ) || count( self::group( (int) $post->ID ) ) < 2 ) {
			return $actions;
		}
		$actions['baza_helper_all_languages'] = '<a href="' . esc_url( self::url( (int) $post->ID ) ) . '">' . esc_html__( 'All languages', 'baza-helper' ) . '</a>';

		return $actions;
	}

	public static function render(): void {
		$id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Opens a screen.
		if ( ! $id || ! current_user_can( 'edit_post', $id ) ) {
			wp_die( esc_html__( 'You are not allowed to edit this post.', 'baza-helper' ) );
		}
		$ids = self::group( $id );
		echo '<div class="wrap baza-helper-all-lang"><h1>' . esc_html__( 'All languages', 'baza-helper' ) . '</h1>';
		if ( isset( $_GET['saved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only a message.
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Saved.', 'baza-helper' ) . '</p></div>'; }
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="baza_helper_all_languages"><input type="hidden" name="post" value="' . esc_attr( (string) $id ) . '">';
		wp_nonce_field( 'baza_helper_all_languages_' . $id );
		echo '<div class="baza-helper-all-lang-scroll">';
		$flags = Content::languages();
		foreach ( $ids as $one ) {
			$post = get_post( $one );
			if ( ! $post ) {
				continue; }
			$lang = Content::post_language( $one );
			$can  = current_user_can( 'edit_post', $one ) && ! self::built_with_builder( $one );
			echo '<section class="baza-helper-all-lang-col' . ( $can ? '' : ' is-locked' ) . '">';
			echo '<h2>' . esc_html( strtoupper( $lang ) . ( isset( $flags[ $lang ] ) ? ' · ' . $flags[ $lang ] : '' ) ) . ' <small><a href="' . esc_url( (string) get_edit_post_link( $one, 'raw' ) ) . '">' . esc_html__( 'Open the editor', 'baza-helper' ) . '</a></small></h2>';
			if ( ! $can ) {
				echo '<p class="description">' . esc_html__( 'This post is made with a page builder or you cannot edit it: change it in its own editor.', 'baza-helper' ) . '</p></section>';
				continue; }
			$n = 'p[' . $one . ']';
			echo '<label>' . esc_html__( 'Title', 'baza-helper' ) . '<input type="text" class="large-text" name="' . esc_attr( $n ) . '[title]" value="' . esc_attr( $post->post_title ) . '"></label>';
			echo '<label>' . esc_html__( 'Address (slug)', 'baza-helper' ) . '<input type="text" class="large-text code" name="' . esc_attr( $n ) . '[slug]" value="' . esc_attr( $post->post_name ) . '"></label>';
			echo '<label>' . esc_html__( 'Excerpt', 'baza-helper' ) . '<textarea rows="3" class="large-text" name="' . esc_attr( $n ) . '[excerpt]">' . esc_textarea( $post->post_excerpt ) . '</textarea></label>';
			echo '<label>' . esc_html__( 'Text', 'baza-helper' ) . '<textarea rows="22" class="large-text code" spellcheck="false" name="' . esc_attr( $n ) . '[content]">' . esc_textarea( $post->post_content ) . '</textarea></label>';
			echo '</section>';
		}
		echo '</div>';
		submit_button( __( 'Save all languages', 'baza-helper' ) );
		echo '</form></div>';
		wp_register_style( 'baza-helper-all-languages', false, array(), BAZA_HELPER_VERSION );
		wp_enqueue_style( 'baza-helper-all-languages' );
		wp_add_inline_style( 'baza-helper-all-languages', '.baza-helper-all-lang-scroll{display:flex;gap:20px;overflow-x:auto;padding-bottom:12px;align-items:flex-start}.baza-helper-all-lang-col{flex:0 0 min(520px,88vw);background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:16px;box-sizing:border-box}.baza-helper-all-lang-col h2{margin:0 0 12px;font-size:15px}.baza-helper-all-lang-col label{display:block;margin:0 0 12px;font-weight:600}.baza-helper-all-lang-col input,.baza-helper-all-lang-col textarea{display:block;width:100%;margin-top:4px;font-weight:400}.baza-helper-all-lang-col.is-locked{opacity:.75}' );
	}

	public static function save(): void {
		$id = isset( $_POST['post'] ) ? absint( $_POST['post'] ) : 0;
		check_admin_referer( 'baza_helper_all_languages_' . $id );
		$allowed = $id ? self::group( $id ) : array();
		$input   = isset( $_POST['p'] ) && is_array( $_POST['p'] ) ? \BazaHelper\Request::post_array( 'p' ) : array();
		foreach ( $input as $one => $fields ) {
			$one = (int) $one;
			if ( ! in_array( $one, $allowed, true ) || ! current_user_can( 'edit_post', $one ) || self::built_with_builder( $one ) || ! is_array( $fields ) ) {
				continue; }
			$data = array( 'ID' => $one );
			if ( isset( $fields['title'] ) && is_scalar( $fields['title'] ) ) {
				$data['post_title'] = sanitize_text_field( (string) $fields['title'] ); }
			if ( isset( $fields['slug'] ) && is_scalar( $fields['slug'] ) && '' !== sanitize_title( (string) $fields['slug'] ) ) {
				$data['post_name'] = sanitize_title( (string) $fields['slug'] ); }
			if ( isset( $fields['excerpt'] ) && is_scalar( $fields['excerpt'] ) ) {
				$data['post_excerpt'] = sanitize_textarea_field( (string) $fields['excerpt'] ); }
			if ( isset( $fields['content'] ) && is_scalar( $fields['content'] ) && current_user_can( 'unfiltered_html' ) ) {
				$data['post_content'] = (string) $fields['content'];
			} elseif ( isset( $fields['content'] ) && is_scalar( $fields['content'] ) ) {
				$data['post_content'] = wp_kses_post( (string) $fields['content'] ); }
			wp_update_post( wp_slash( $data ) );
		}
		wp_safe_redirect( add_query_arg( 'saved', '1', self::url( $id ) ) );
		exit;
	}
}

MultiEdit::boot();
