<?php
namespace BazaHelper\Landing;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/** Page-owned metadata; global provider settings are in the Baza Helper dashboard. */
final class PageSEO {
	/** Every public type with an editor, like Yoast: pages, posts and custom types (not media). */
	public static function post_types(): array {
		$types = get_post_types(
			array(
				'public'  => true,
				'show_ui' => true,
			)
		);
		unset( $types['attachment'] );
		return array_values( $types );
	}
	public static function supports( string $post_type ): bool {
		return in_array( $post_type, self::post_types(), true );
	}
	public static function boot(): void {
		add_action(
			'add_meta_boxes',
			static function ( string $post_type ): void {
				if ( ! self::supports( $post_type ) ) {
					return;
				}
				add_meta_box( 'baza-helper-page-seo', __( 'Baza Helper SEO', 'baza-helper' ), array( self::class, 'render' ), $post_type, 'normal', 'default', array( '__block_editor_compatible_meta_box' => true ) );
			}
		);
		add_action( 'save_post', array( self::class, 'save' ) );
	}
	public static function render( \WP_Post $post ): void {
		$GLOBALS['baza_helper_seo_page_id'] = $post->ID; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Local variable in an included template.
		echo '<div class="baza-helper-ui" id="baza-helper-page-seo-panel"><div class="baza-helper-landing-admin">';
		wp_nonce_field( 'baza_helper_page_seo_' . $post->ID, 'baza_helper_page_seo_nonce' );
		$owner = SEO::external_owner();
		if ( $owner ) {
			/* translators: placeholder values (names, counts, URLs). */
			echo '<p class="baza-helper-landing-warning">' . esc_html( sprintf( __( '%s controls metadata; Baza Helper will avoid duplicate SEO output.', 'baza-helper' ), $owner ) ) . '</p>'; }
		echo wp_kses( Admin::sections( array( 'search', 'social', 'indexing', 'schema', 'audit' ) ), baza_helper_allowed_html() );
		echo '</div></div>';
		unset( $GLOBALS['baza_helper_seo_page_id'] );
	}
	public static function save( int $id ): void {
		if ( ! self::supports( (string) get_post_type( $id ) ) ) {
			return; }
		if ( wp_is_post_revision( $id ) || wp_is_post_autosave( $id ) || ! current_user_can( 'edit_post', $id ) || ! isset( $_POST['baza_helper_page_seo_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['baza_helper_page_seo_nonce'] ) ), 'baza_helper_page_seo_' . $id ) ) {
			return; }
		if ( isset( $_POST['baza_helper_page_slug'] ) ) {
			$slug = sanitize_title( wp_unslash( $_POST['baza_helper_page_slug'] ) );
			$post = get_post( $id );
			if ( '' !== $slug && $post && $slug !== $post->post_name && 'auto-draft' !== $post->post_status ) {
				remove_action( 'save_post', array( self::class, 'save' ) );
				wp_update_post(
					array(
						'ID'        => $id,
						'post_name' => $slug,
					)
				);
				add_action( 'save_post', array( self::class, 'save' ) );
			}
		}
		$input = isset( $_POST['baza_helper_landing_settings']['seo'] ) && is_array( $_POST['baza_helper_landing_settings']['seo'] ) ? \BazaHelper\Request::post_array( 'baza_helper_landing_settings' )['seo'] : null;
		if ( $input === null ) {
			return; }
		$global        = (array) get_option( OPTION, array() );
		$global['seo'] = $input;
		$sanitized     = Settings::sanitize( $global );
		update_post_meta( $id, '_baza_helper_seo', $sanitized['seo'] );
	}
}
