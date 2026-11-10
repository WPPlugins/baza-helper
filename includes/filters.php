<?php
/**
 * What a person chose in the filters of the plugin's screens (the order of the Content Review journal, the type of its proposals, the
 * problem and language of its scan report, the Activity filter) is kept in their user meta, so every list opens as they left it.
 * The Search Insights popups keep their own choices the same way (`Screen::FILTERS_META`).
 *
 * The meta holds `array( screen => array( key => value ) )`; a value is a short plain string and is checked against the choices of the
 * filter when it is read (`get()` with `$allowed`).
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class Filters {

	public const META  = 'baza_helper_filters';
	public const NONCE = 'baza_helper_filters';
	private const MAX  = 40;

	public static function boot(): void {
		add_action( 'wp_ajax_baza_helper_filter_save', array( self::class, 'ajax_save' ) );
	}

	/** The token a screen puts on its filter, for the script that saves a choice. */
	public static function nonce(): string {
		return wp_create_nonce( self::NONCE );
	}

	/**
	 * One saved choice of the current person.
	 *
	 * @param array<int,string|int>|null $allowed The choices that are valid now; anything else gives the default.
	 */
	public static function get( string $screen, string $key, string $default = '', ?array $allowed = null ): string {
		$all   = get_user_meta( get_current_user_id(), self::META, true );
		$value = is_array( $all ) && isset( $all[ $screen ][ $key ] ) && is_scalar( $all[ $screen ][ $key ] ) ? (string) $all[ $screen ][ $key ] : $default;

		if ( null !== $allowed && ! in_array( $value, array_map( 'strval', $allowed ), true ) ) {
			return $default;
		}

		return $value;
	}

	/** Keeps one choice of the current person (an empty value forgets it). */
	public static function put( string $screen, string $key, string $value ): void {
		$all = get_user_meta( get_current_user_id(), self::META, true );
		$all = is_array( $all ) ? $all : array();

		if ( '' === $value ) {
			unset( $all[ $screen ][ $key ] );
		} elseif ( isset( $all[ $screen ][ $key ] ) || count( (array) ( $all[ $screen ] ?? array() ) ) < self::MAX ) {
			$all[ $screen ][ $key ] = substr( $value, 0, 80 );
		}

		update_user_meta( get_current_user_id(), self::META, $all );
	}

	/** Keeps one choice (an empty value forgets it). */
	public static function ajax_save(): void {
		if ( ! check_ajax_referer( self::NONCE, 'nonce', false ) || ! is_user_logged_in() || ! Access::can() ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'baza-helper' ) ), 403 );
		}

		$screen = isset( $_POST['screen'] ) ? sanitize_key( wp_unslash( $_POST['screen'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked above.
		$key    = isset( $_POST['key'] ) ? sanitize_key( wp_unslash( $_POST['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked above.
		$value  = isset( $_POST['value'] ) ? substr( sanitize_text_field( wp_unslash( $_POST['value'] ) ), 0, 80 ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked above.

		if ( '' === $screen || '' === $key ) {
			wp_send_json_error( array( 'message' => __( 'Unknown filter.', 'baza-helper' ) ), 400 );
		}

		self::put( $screen, $key, $value );

		wp_send_json_success();
	}
}

Filters::boot();
