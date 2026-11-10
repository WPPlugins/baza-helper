<?php
/**
 * Link checker: dashboard assets and AJAX.
 *
 * @package BazaHelper
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-link-checker.php';

add_action(
	'admin_enqueue_scripts',
	static function ( string $hook ): void {
		if ( 'toplevel_page_baza-helper' !== $hook ) {
			return;
		}

		if ( ! \BazaHelper\Assets::script( 'link-checker' ) ) {
			return;
		}

		wp_localize_script(
			'baza-helper-link-checker',
			'bazaHelperLinkChecker',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'baza_helper_links' ),
				'engine'  => \BazaHelper\LinkChecker::engine(),
				'i18n'    => array(
					'scanning'   => __( 'Scanning posts…', 'baza-helper' ),
					/* translators: 1: posts checked so far, 2: total posts. */
					'progress'   => __( 'Checked %1$d of %2$d', 'baza-helper' ),
					'clean'      => __( 'No wrong links found. Everything points where it should.', 'baza-helper' ),
					/* translators: %d: number of links. */
					'found'      => __( '%d link(s) need attention.', 'baza-helper' ),
					'fix'        => __( 'Fix', 'baza-helper' ),
					'fixAll'     => __( 'Fix all', 'baza-helper' ),
					'fixed'      => __( 'Fixed', 'baza-helper' ),
					/* translators: %d: number of links. */
					'fixedDone'  => __( '%d link(s) fixed.', 'baza-helper' ),
					/* translators: 1: number of links fixed, 2: number of links that could not be fixed. */
					'fixedPart'  => __( '%1$d link(s) fixed, %2$d could not be fixed (already changed or no longer in the post).', 'baza-helper' ),
					'failed'     => __( 'Request failed. It is safe to try again.', 'baza-helper' ),
					'edit'       => __( 'Edit post', 'baza-helper' ),
					'noFix'      => __( 'No translation to switch to', 'baza-helper' ),
					'wrongLang'  => __( 'Points to another language', 'baza-helper' ),
					'brokenPath' => __( 'The address is out of date', 'baza-helper' ),
					'colPost'    => __( 'Post', 'baza-helper' ),
					'colLink'    => __( 'Link', 'baza-helper' ),
					'colWhy'     => __( 'Problem', 'baza-helper' ),
					'colAction'  => __( 'Suggestion', 'baza-helper' ),
				),
			)
		);
	}
);

/** Shared gate for both AJAX endpoints. */
function baza_helper_links_guard(): void {
	check_ajax_referer( 'baza_helper_links', 'nonce' );

	if ( ! current_user_can( 'edit_others_posts' ) ) {
		wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'baza-helper' ) ), 403 );
	}
}

add_action(
	'wp_ajax_baza_helper_links_scan',
	static function (): void {
		baza_helper_links_guard();

		$offset = isset( $_POST['offset'] ) ? max( 0, (int) $_POST['offset'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in baza_helper_links_guard().
		$batch  = \BazaHelper\LinkChecker::batch( $offset, 40 );
		$issues = array();

		foreach ( $batch['ids'] as $post_id ) {
			$issues = array_merge( $issues, \BazaHelper\LinkChecker::scan_post( $post_id ) );
		}

		wp_send_json_success(
			array(
				'issues' => $issues,
				'next'   => $offset + count( $batch['ids'] ),
				'total'  => $batch['total'],
				'done'   => $offset + count( $batch['ids'] ) >= $batch['total'] || ! $batch['ids'],
			)
		);
	}
);

add_action(
	'wp_ajax_baza_helper_links_fix',
	static function (): void {
		baza_helper_links_guard();

		$raw   = \BazaHelper\Request::posted_json( 'fixes' );
		$fixes = is_array( $raw ) ? array_slice( $raw, 0, 200 ) : array();

		if ( ! $fixes ) {
			wp_send_json_error( array( 'message' => __( 'Nothing to fix.', 'baza-helper' ) ) );
		}

		$results = array();

		foreach ( $fixes as $fix ) {
			$post_id = isset( $fix['post_id'] ) ? (int) $fix['post_id'] : 0;
			$old_url = isset( $fix['old_url'] ) ? esc_url_raw( (string) $fix['old_url'] ) : '';
			$new_url = isset( $fix['new_url'] ) ? esc_url_raw( (string) $fix['new_url'] ) : '';

			if ( ! $post_id || ! $old_url || ! $new_url ) {
				$results[] = array(
					'ok'      => false,
					'post_id' => $post_id,
					'old_url' => $old_url,
				);
				continue;
			}

			$done      = \BazaHelper\LinkChecker::apply_fix( $post_id, $old_url, $new_url );
			$results[] = array(
				'ok'      => ! is_wp_error( $done ),
				'post_id' => $post_id,
				'old_url' => $old_url,
				'message' => is_wp_error( $done ) ? $done->get_error_message() : '',
			);
		}

		wp_send_json_success( array( 'results' => $results ) );
	}
);
