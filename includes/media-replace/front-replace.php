<?php
/**
 * On the site, for an administrator: a small button in the corner of a picture of the media library (shown on hover) that replaces its file at once.
 * The work is done by the same request as the Replace tool of the media library (`baza_helper_media_replace`, then `baza_helper_media_formats`
 * for the WebP/AVIF copies); the page shows the new picture without a reload. This file only prints the script and finds the attachment of a picture.
 *
 * It can be switched off on the Helpers tab of the dashboard (`Helpers::enabled( 'replace-image' )`). Filters: `baza_helper_front_replace` (false switches the button off), `baza_helper_front_replace_capability` (default `manage_options`).
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class FrontReplace {

	public static function boot(): void {
		add_action( 'wp_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'wp_ajax_baza_helper_front_attachment', array( self::class, 'find' ) );
	}

	/** Whether the signed-in person sees the button on this page. */
	private static function allowed(): bool {
		return ! is_admin() && class_exists( '\\BazaHelper\\Helpers' ) && Helpers::enabled( 'replace-image' ) && is_user_logged_in() && ! is_customize_preview()
			&& current_user_can( (string) apply_filters( 'baza_helper_front_replace_capability', 'manage_options' ) ) && current_user_can( 'upload_files' )
			&& (bool) apply_filters( 'baza_helper_front_replace', true );
	}

	public static function assets(): void {
		if ( ! self::allowed() ) {
			return;
		}

		Assets::toast();
		Assets::front( 'front-replace' );

		if ( ! wp_script_is( Assets::handle( 'front-replace' ), 'enqueued' ) ) {
			return;
		}

		$fr_formats = __( 'Making WebP copies…', 'baza-helper' );
		$fr_done    = __( 'Image replaced, WebP copies are ready.', 'baza-helper' );
		wp_localize_script(
			Assets::handle( 'front-replace' ),
			'bazaHelperFrontReplace',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( MediaReplace::NONCE ),
				'max'     => wp_max_upload_size(),
				'icon'    => baza_helper_ui_icon( 'edit' ),
				// A ring with a gap, drawn as the other icons (24px, 1.5 stroke): it has no arrow, so it looks right turning clockwise in every icon set.
				'spinner' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9" opacity=".25"/><path d="M21 12a9 9 0 0 0-9-9"/></svg>',
				'i18n'    => array(
					'title'    => __( 'Replace this image', 'baza-helper' ),
					'busy'     => __( 'Uploading and rebuilding sizes…', 'baza-helper' ),
					'formats'  => $fr_formats,
					'done'     => __( 'Image replaced.', 'baza-helper' ),
					'doneFmt'  => $fr_done,
					'failed'   => __( 'Request failed.', 'baza-helper' ),
					'timeout'  => __( 'The server did not answer in time. Check the picture in the media library.', 'baza-helper' ),
					'badType'  => __( 'Choose a JPEG, PNG, GIF, WebP or AVIF image.', 'baza-helper' ),
					'tooBig'   => __( 'This file is larger than the server allows.', 'baza-helper' ),
					'notFound' => __( 'This picture was not found in the media library.', 'baza-helper' ),
				),
			)
		);
	}

	/** The attachment a picture on the page shows, from its address (sizes, `-scaled` and WordPress's own crops are looked through). */
	public static function find(): void {
		check_ajax_referer( MediaReplace::NONCE, 'nonce' );

		$src = isset( $_POST['src'] ) ? esc_url_raw( wp_unslash( $_POST['src'] ) ) : '';
		$src = (string) strtok( $src, '?#' );
		$id  = $src ? (int) attachment_url_to_postid( $src ) : 0;

		if ( ! $id && $src ) {
			$plain = (string) preg_replace( array( '/-\d+x\d+(?=\.[a-z0-9]+$)/i', '/-scaled(?=\.[a-z0-9]+$)/i', '/-e\d{10,}(?=\.[a-z0-9]+$)/i' ), '', $src );
			$id    = $plain !== $src ? (int) attachment_url_to_postid( $plain ) : 0;
		}

		if ( ! $id || ! wp_attachment_is_image( $id ) || ! current_user_can( 'edit_post', $id ) || ! current_user_can( 'upload_files' ) ) {
			wp_send_json_error( array( 'message' => __( 'This picture was not found in the media library.', 'baza-helper' ) ), 404 );
		}

		wp_send_json_success( array( 'id' => $id ) );
	}
}

FrontReplace::boot();
