<?php
/**
 * Keys and tokens at rest: encrypted with a key derived from the site's salt, so a copy of the database alone does not
 * reveal them. Never sent to a browser.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class Secrets {

	/** What a saved secret looks like in its field: dots, never the secret. A form that sends them back changes nothing. */
	public const MASK = '••••••••••••••••';

	/** Whether a posted value is only the dots of a saved secret. */
	public static function is_mask( string $typed ): bool {
		return self::MASK === trim( $typed );
	}

	/** What was really typed into a secret field: '' for an empty field and for the dots. */
	public static function typed( string $posted ): string {
		$posted = trim( $posted );
		return self::is_mask( $posted ) ? '' : $posted;
	}

	public static function seal( string $plain ): string {
		if ( '' === $plain ) {
			return '';
		}
		if ( function_exists( 'openssl_encrypt' ) ) {
			$key = self::key();
			$iv  = random_bytes( 16 );
			$raw = openssl_encrypt( $plain, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv );
			if ( false !== $raw ) {
				return 'enc:' . base64_encode( $iv . $raw ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Binary to text for storage, not obfuscation.
			}
		}
		return 'b64:' . base64_encode( $plain ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Fallback storage when OpenSSL is missing.
	}

	/**
	 * The encryption key. wp_salt() lives in pluggable.php, which is not loaded yet while plugins
	 * load, so the same salt is read from the constants when the function is missing.
	 */
	private static function key(): string {
		if ( function_exists( 'wp_salt' ) ) {
			$salt = wp_salt( 'auth' );
		} else {
			$salt = ( defined( 'AUTH_KEY' ) ? AUTH_KEY : '' ) . ( defined( 'AUTH_SALT' ) ? AUTH_SALT : '' );
		}
		return hash( 'sha256', $salt, true );
	}

	public static function reveal( string $stored ): string {
		if ( 0 === strpos( $stored, 'enc:' ) && function_exists( 'openssl_decrypt' ) ) {
			$bin = base64_decode( substr( $stored, 4 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Reading back what seal() stored.
			if ( false === $bin || strlen( $bin ) < 17 ) {
				return '';
			}
			$key   = self::key();
			$plain = openssl_decrypt( substr( $bin, 16 ), 'aes-256-cbc', $key, OPENSSL_RAW_DATA, substr( $bin, 0, 16 ) );
			return false === $plain ? '' : $plain;
		}
		if ( 0 === strpos( $stored, 'b64:' ) ) {
			return (string) base64_decode( substr( $stored, 4 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Reading back what seal() stored.
		}
		return '';
	}
}
