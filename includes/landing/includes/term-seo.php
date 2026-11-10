<?php
namespace BazaHelper\Landing;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }

/**
 * The SEO title and description of a category, tag or other term, kept in the term meta `_baza_helper_seo` like the page SEO of a post
 * (an array with `title` and `description`). Printed on the archive page of the term when no other SEO plugin owns the page.
 */
final class TermSEO {
	public const KEY = '_baza_helper_seo';

	/** @return string[] The taxonomies with an editing screen that have a public page. */
	public static function taxonomies(): array {
		return array_values(
			get_taxonomies(
				array(
					'public'  => true,
					'show_ui' => true,
				)
			)
		);
	}

	/** Whether this is the screen of a term of a taxonomy that gets the SEO block. */
	public static function on_screen( string $hook ): bool {
		if ( ! in_array( $hook, array( 'term.php', 'edit-tags.php' ), true ) ) {
			return false; }
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		return $screen && in_array( (string) $screen->taxonomy, self::taxonomies(), true );
	}

	public static function boot(): void {
		add_action(
			'init',
			static function (): void {
				foreach ( self::taxonomies() as $taxonomy ) {
					add_action( $taxonomy . '_add_form_fields', array( self::class, 'render_add' ) );
					add_action( $taxonomy . '_edit_form_fields', array( self::class, 'render_edit' ) );
				}
			},
			99
		);
		add_action( 'created_term', array( self::class, 'save' ), 10, 3 );
		add_action( 'edited_term', array( self::class, 'save' ), 10, 3 );
		// What the term holds is printed by SEO (title, description, robots, canonical, social tags, schema), like the SEO of a post.
	}

	/** @return array{title:string,description:string} What a term holds (the two main texts). */
	public static function get( int $term_id ): array {
		$meta = get_term_meta( $term_id, self::KEY, true );
		$meta = is_array( $meta ) ? $meta : array();

		return array(
			'title'       => trim( (string) ( $meta['title'] ?? '' ) ),
			'description' => trim( (string) ( $meta['description'] ?? '' ) ),
		);
	}

	/** The same sections as the SEO block of a post: search, social, indexing and schema (the audit reads the content of a post, so a term has none). */
	private static function panel( int $term_id ): string {
		$GLOBALS['baza_helper_seo_term_id'] = $term_id; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Read by settings() while the sections are drawn.
		ob_start();
		wp_nonce_field( 'baza_helper_term_seo_' . $term_id, 'baza_helper_term_seo_nonce' );
		$owner = SEO::external_owner();
		if ( $owner ) {
			/* translators: %s: name of an SEO plugin. */
			echo '<p class="baza-helper-landing-warning">' . esc_html( sprintf( __( '%s controls metadata; Baza Helper will avoid duplicate SEO output.', 'baza-helper' ), $owner ) ) . '</p>'; }
		echo wp_kses( Admin::sections( array( 'search', 'social', 'indexing', 'schema' ) ), baza_helper_allowed_html() );
		unset( $GLOBALS['baza_helper_seo_term_id'] );

		return '<div class="baza-helper-ui" id="baza-helper-page-seo-panel"><div class="baza-helper-landing-admin">' . (string) ob_get_clean() . '</div></div>';
	}

	public static function render_add(): void {
		if ( SEO::external_owner() ) {
			return; }
		echo wp_kses( '<div class="form-field baza-helper-term-seo"><h2>' . esc_html__( 'Baza Helper SEO', 'baza-helper' ) . '</h2>' . self::panel( 0 ) . '</div>', baza_helper_allowed_html() );
	}

	public static function render_edit( \WP_Term $term ): void {
		if ( SEO::external_owner() ) {
			return; }
		echo wp_kses( '<tr class="form-field baza-helper-term-seo"><th scope="row">' . esc_html__( 'Baza Helper SEO', 'baza-helper' ) . '</th><td>' . self::panel( (int) $term->term_id ) . '</td></tr>', baza_helper_allowed_html() );
	}

	public static function save( int $term_id, int $tt_id = 0, string $taxonomy = '' ): void {
		unset( $tt_id );

		// A new term has no id when the form is drawn, so its nonce was made for 0.
		$nonce = isset( $_POST['baza_helper_term_seo_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['baza_helper_term_seo_nonce'] ) ) : '';
		if ( '' === $nonce || ! ( wp_verify_nonce( $nonce, 'baza_helper_term_seo_' . $term_id ) || wp_verify_nonce( $nonce, 'baza_helper_term_seo_0' ) )
			|| ! current_user_can( 'edit_term', $term_id ) || ! in_array( $taxonomy, self::taxonomies(), true ) ) {
			return; }

		$input = isset( $_POST['baza_helper_landing_settings']['seo'] ) && is_array( $_POST['baza_helper_landing_settings']['seo'] ) ? \BazaHelper\Request::post_array( 'baza_helper_landing_settings' )['seo'] : null;
		if ( null === $input ) {
			return; }

		$global        = (array) get_option( OPTION, array() );
		$global['seo'] = $input;
		$sanitized     = Settings::sanitize( $global );
		update_term_meta( $term_id, self::KEY, $sanitized['seo'] );
	}
}
