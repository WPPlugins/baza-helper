<?php
/**
 * Helper `term-editor`: the description of a category, a tag or another term is written in the visual editor (the one of posts) instead of a plain
 * text box. On the edit screen of a term and, as far as WordPress allows, on the add screen. The text is saved in the usual term description, so
 * themes that print `term_description()` show it as it is. Off by default.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class TermEditor {

	public static function boot(): void {
		add_action(
			'admin_init',
			static function (): void {
				foreach ( get_taxonomies( array( 'show_ui' => true ) ) as $taxonomy ) {
					add_action( $taxonomy . '_edit_form_fields', array( self::class, 'edit_row' ), 5 );
					add_action( $taxonomy . '_add_form_fields', array( self::class, 'add_row' ), 5 );
				}
			}
		);
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
	}

	private static function on(): bool {
		return class_exists( '\\BazaHelper\\Helpers' ) && Helpers::enabled( 'term-editor' );
	}

	private static function editor( string $content ): string {
		ob_start();
		wp_editor(
			$content,
			'baza-helper-term-description',
			array(
				'textarea_name' => 'description',
				'textarea_rows' => 10,
				'media_buttons' => current_user_can( 'upload_files' ),
				'teeny'         => false,
				'quicktags'     => true,
			)
		);
		return (string) ob_get_clean();
	}

	public static function edit_row( \WP_Term $term ): void {
		if ( ! self::on() ) {
			return;
		}
		echo wp_kses( '<tr class="form-field baza-helper-term-editor"><th scope="row"><label for="baza-helper-term-description">' . esc_html__( 'Description', 'baza-helper' ) . '</label></th><td>' . self::editor( html_entity_decode( (string) $term->description ) ) . '<p class="description">' . esc_html__( 'The description is not prominent by default; however, some themes may show it.', 'baza-helper' ) . '</p></td></tr>', baza_helper_allowed_html() );
	}

	public static function add_row(): void {
		if ( ! self::on() ) {
			return;
		}
		echo wp_kses( '<div class="form-field baza-helper-term-editor"><label for="baza-helper-term-description">' . esc_html__( 'Description', 'baza-helper' ) . '</label>' . self::editor( '' ) . '</div>', baza_helper_allowed_html() );
	}

	/** Hides the plain description box (and keeps it from being sent) and takes care of the add screen, which sends the form by Ajax. */
	public static function assets( string $hook ): void {
		if ( ! self::on() || ! in_array( $hook, array( 'term.php', 'edit-tags.php' ), true ) ) {
			return;
		}
		// The editor's own styles and scripts go into the head with everything else: asked for only when the editor is printed in the middle of the
		// page they came late, and the two toolbars (Visual and Code) showed together, unstyled. Then the plugin's look for the editor.
		wp_enqueue_editor();

		if ( current_user_can( 'upload_files' ) ) {
			wp_enqueue_media();
		}

		Assets::style();
		wp_register_script( 'baza-helper-term-editor', false, array( 'jquery' ), BAZA_HELPER_VERSION, true );
		wp_enqueue_script( 'baza-helper-term-editor' );
		wp_add_inline_style( 'common', '.term-description-wrap{display:none!important}' );
		wp_add_inline_script(
			'baza-helper-term-editor',
			"(function($){\n" .
			"\t// The plain box does not go with the form: the editor sends the description.\n" .
			"\t$('.term-description-wrap textarea, textarea#tag-description').not('#baza-helper-term-description').prop('disabled', true).closest('.form-field').hide();\n" .
			"\t// The add screen sends the form by Ajax: the editor's text is put into its box first, and the editor is emptied after the term is added.\n" .
			"\t$('#addtag').on('submit', function(){ if (window.tinymce) { tinymce.triggerSave(); } });\n" .
			"\t$(document).ajaxSuccess(function(e, xhr, opts){ if (opts && opts.data && /action=add-tag/.test(opts.data) && window.tinymce) { var ed = tinymce.get('baza-helper-term-description'); if (ed) { ed.setContent(''); } $('#baza-helper-term-description').val(''); } });\n" .
			"})(jQuery);"
		);
	}
}

TermEditor::boot();
