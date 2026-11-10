<?php
/**
 * WhatsApp: a channel of Messengers that writes through the WhatsApp Cloud API (Meta).
 *
 * The access token is kept encrypted (Secrets); define `BAZA_HELPER_WHATSAPP_TOKEN` in wp-config.php to keep it out of the database.
 * WhatsApp only lets a business write free text to a number that wrote to it in the last 24 hours (otherwise an approved template is needed).
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class WhatsApp {

	public const OPTION = 'baza_helper_whatsapp';

	/** @return array<string,mixed> */
	public static function defaults(): array {
		return array(
			'enabled'  => 0,
			'token'    => '',
			'phone_id' => '',
			'to'       => '',
		);
	}

	/** @return array<string,mixed> */
	public static function settings(): array {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/** The token in use: the constant when it is defined, else the stored one, opened. */
	private static function token( array $s ): string {
		if ( defined( 'BAZA_HELPER_WHATSAPP_TOKEN' ) ) {
			return (string) BAZA_HELPER_WHATSAPP_TOKEN;
		}
		return Secrets::reveal( (string) $s['token'] );
	}

	public static function has_token(): bool {
		return defined( 'BAZA_HELPER_WHATSAPP_TOKEN' ) || '' !== (string) self::settings()['token'];
	}

	/** @return string[] Phone numbers, digits only with the country code, from free text. */
	public static function numbers( string $text ): array {
		$found = array();
		foreach ( preg_split( '/[\r\n,;]+/', $text ) as $line ) {
			$digits = preg_replace( '/\D+/', '', (string) $line );
			if ( strlen( $digits ) >= 8 && strlen( $digits ) <= 15 ) {
				$found[] = $digits;
			}
		}
		return array_values( array_unique( array_slice( $found, 0, 20 ) ) );
	}

	/**
	 * @param mixed $input Posted settings.
	 * @return array<string,mixed>
	 */
	public static function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$old   = self::settings();
		$typed = Secrets::typed( (string) ( $input['token'] ?? '' ) );
		return array(
			'enabled'  => empty( $input['enabled'] ) ? 0 : 1,
			'phone_id' => preg_replace( '/\D+/', '', (string) ( $input['phone_id'] ?? '' ) ),
			'to'       => implode( "\n", self::numbers( (string) ( $input['to'] ?? '' ) ) ),
			'token'    => '' !== $typed ? Secrets::seal( preg_replace( '/[^A-Za-z0-9_\-]/', '', $typed ) ) : (string) $old['token'],
		);
	}

	/** True when the channel is switched on and has what it needs. */
	public static function ready(): bool {
		$s = self::settings();
		return ! empty( $s['enabled'] ) && '' !== self::token( $s ) && '' !== (string) $s['phone_id'] && (bool) self::numbers( (string) $s['to'] );
	}

	/** One text message to one number. Returns the error, '' when it went through. */
	private static function send_one( string $token, string $phone_id, string $to, string $text ): string {
		$response = wp_remote_post(
			'https://graph.facebook.com/v21.0/' . rawurlencode( $phone_id ) . '/messages',
			array(
				'timeout' => 10,
				'headers' => array(
					'Authorization' => 'Bearer ' . $token,
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'messaging_product' => 'whatsapp',
						'to'                => $to,
						'type'              => 'text',
						'text'              => array(
							'preview_url' => false,
							'body'        => $text,
						),
					)
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response->get_error_message();
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code >= 200 && $code < 300 ) {
			return '';
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		return is_array( $data ) && ! empty( $data['error']['message'] ) ? (string) $data['error']['message'] : 'HTTP ' . $code;
	}

	/** Sends plain text to every number set. Returns the first error, '' when all went through. */
	public static function send( string $text ): string {
		$s     = self::settings();
		$token = self::token( $s );
		$to    = self::numbers( (string) $s['to'] );
		if ( '' === $token || '' === (string) $s['phone_id'] || ! $to ) {
			return __( 'The access token, the phone number id and a recipient are needed.', 'baza-helper' );
		}
		$err = '';
		foreach ( $to as $number ) {
			$one = self::send_one( $token, (string) $s['phone_id'], $number, $text );
			if ( '' !== $one && '' === $err ) {
				$err = $number . ': ' . $one;
			}
		}
		return $err;
	}

	/** Sends a test message with what is typed on the tab. Returns the error, '' when it went through. */
	public static function test(): string {
		$s     = self::settings();
		$typed = isset( $_POST['token'] ) ? preg_replace( '/[^A-Za-z0-9_\-]/', '', Secrets::typed( \BazaHelper\Request::post_text( 'token' ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in Messengers::authorize(); reduced to token characters.
		$token = '' !== (string) $typed ? (string) $typed : self::token( $s );
		$phone = isset( $_POST['phone_id'] ) ? preg_replace( '/\D+/', '', \BazaHelper\Request::post_text( 'phone_id' ) ) : (string) $s['phone_id']; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in Messengers::authorize(); digits only.
		$to    = isset( $_POST['to'] ) ? self::numbers( sanitize_textarea_field( wp_unslash( $_POST['to'] ) ) ) : self::numbers( (string) $s['to'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in Messengers::authorize().
		if ( '' === $token || '' === (string) $phone || ! $to ) {
			return __( 'Enter the access token, the phone number id and a recipient.', 'baza-helper' );
		}
		foreach ( $to as $number ) {
			$one = self::send_one( $token, (string) $phone, $number, Messengers::test_text() );
			if ( '' !== $one ) {
				return $number . ': ' . $one;
			}
		}
		return '';
	}
}
