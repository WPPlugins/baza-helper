<?php
/**
 * What the visitor's request says, read in one place and cleaned there: the server variables (host, method, headers, the address) and the JSON
 * payloads that the plugin's own admin screens send. Nothing else of the plugin touches `$_SERVER`.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class Request {

	/** One server variable as plain text ('' when it is not set): the host, the method, a header. */
	public static function server( string $key ): string {
		if ( ! isset( $_SERVER[ $key ] ) || ! is_scalar( $_SERVER[ $key ] ) ) {
			return '';
		}
		return sanitize_text_field( wp_unslash( (string) $_SERVER[ $key ] ) );
	}

	/** Whether a server variable has a value. */
	public static function has( string $key ): bool {
		return '' !== self::server( $key );
	}

	/** The address asked for, "/path?query", cleaned as an address (a character that does not belong in one is dropped). */
	public static function uri( string $default = '/' ): string {
		return isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : $default;
	}

	/** The path of the address asked for ('' when the address is not a clean one). */
	public static function path(): string {
		return (string) wp_parse_url( self::uri(), PHP_URL_PATH );
	}

	/**
	 * A posted array (a settings form, a list of ids) with every text made valid UTF-8 and stripped of null bytes. The caller has checked the nonce
	 * and the capability, and gives each value its own sanitizer by type; a scalar comes back as a one-item list, a missing field as an empty list.
	 *
	 * @return array<mixed>
	 */
	public static function post_array( string $key ): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Verified by the caller; scrubbed by map_deep() right here and sanitized by type by the caller.
		$value = isset( $_POST[ $key ] ) ? map_deep( wp_unslash( $_POST[ $key ] ), array( self::class, 'clean_value' ) ) : array();
		return is_array( $value ) ? $value : array( $value );
	}

	/** A posted text as it was typed (valid UTF-8, no null bytes), '' when the field is missing or is not a text. Not for markup that is stored. */
	public static function post_text( string $key ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Verified by the caller; scrubbed by clean_value() right here and sanitized by type by the caller.
		return isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? (string) self::clean_value( wp_unslash( $_POST[ $key ] ) ) : '';
	}

	/**
	 * One uploaded file of the request in the shape `$_FILES` has, with the name and type cleaned. The path of the temporary file is PHP's own; the
	 * caller checks `is_uploaded_file()` and the content before reading it.
	 *
	 * @return array{name:string,type:string,tmp_name:string,error:int,size:int}|array{}
	 */
	public static function file( string $key ): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Verified by the caller; every part is cleaned below.
		$file = isset( $_FILES[ $key ] ) && is_array( $_FILES[ $key ] ) ? $_FILES[ $key ] : array();
		if ( ! isset( $file['tmp_name'] ) || ! is_string( $file['tmp_name'] ) ) {
			return array();
		}
		return array(
			'name'     => sanitize_file_name( (string) ( $file['name'] ?? '' ) ),
			'type'     => sanitize_mime_type( (string) ( $file['type'] ?? '' ) ),
			'tmp_name' => $file['tmp_name'],
			'error'    => absint( $file['error'] ?? 0 ),
			'size'     => absint( $file['size'] ?? 0 ),
		);
	}

	/**
	 * A JSON payload posted by one of the plugin's admin screens, decoded. The caller has checked the nonce and the capability, and gives every key
	 * and value of the result its own sanitizer by type (text, address, number, a key from a fixed list) before using it. Not an array: null.
	 *
	 * @return array<mixed>|null
	 */
	public static function posted_json( string $key, int $max_bytes = 0 ): ?array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by the caller before this is read.
		if ( ! isset( $_POST[ $key ] ) || ! is_string( $_POST[ $key ] ) ) {
			return null;
		}
		if ( $max_bytes > 0 && strlen( wp_unslash( $_POST[ $key ] ) ) > $max_bytes ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only the length is read.
			return null;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON text, not markup: sanitizing it as text would damage addresses and values; each decoded value is sanitized by its caller.
		$decoded = json_decode( wp_unslash( $_POST[ $key ] ), true );
		// Every text in it is made valid UTF-8 and stripped of null bytes here; the caller then cleans each value by its type.
		return is_array( $decoded ) ? map_deep( $decoded, array( self::class, 'clean_value' ) ) : null;
	}

	/**
	 * One value of a decoded JSON body: a text becomes valid UTF-8 without null bytes, anything else stays as it is.
	 *
	 * @param mixed $value A value.
	 * @return mixed
	 */
	public static function clean_value( $value ) {
		return is_string( $value ) ? wp_kses_no_null( (string) wp_check_invalid_utf8( $value ) ) : $value;
	}
}
