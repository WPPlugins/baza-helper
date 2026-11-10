<?php
/**
 * Viber: a channel of Messengers that writes through a Viber bot (chatapi.viber.com).
 *
 * The bot's authentication token is kept encrypted (Secrets); define `BAZA_HELPER_VIBER_TOKEN` in wp-config.php to keep it out of the database.
 * Viber writes only to people who subscribed to the bot: the receivers are their Viber user ids.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class Viber {

	public const OPTION = 'baza_helper_viber';

	/** @return array<string,mixed> */
	public static function defaults(): array {
		return array(
			'enabled' => 0,
			'token'   => '',
			'name'    => '',
			'to'      => '',
		);
	}

	/** @return array<string,mixed> */
	public static function settings(): array {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/** The token in use: the constant when it is defined, else the stored one, opened. */
	private static function token( array $s ): string {
		if ( defined( 'BAZA_HELPER_VIBER_TOKEN' ) ) {
			return (string) BAZA_HELPER_VIBER_TOKEN;
		}
		return Secrets::reveal( (string) $s['token'] );
	}

	public static function has_token(): bool {
		return defined( 'BAZA_HELPER_VIBER_TOKEN' ) || '' !== (string) self::settings()['token'];
	}

	/** @return string[] Viber user ids from free text. */
	public static function receivers( string $text ): array {
		preg_match_all( '/[A-Za-z0-9+\/=_\-]{16,40}/', $text, $found );
		return array_values( array_unique( array_slice( $found[0], 0, 20 ) ) );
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
			'enabled' => empty( $input['enabled'] ) ? 0 : 1,
			'name'    => mb_substr( sanitize_text_field( (string) ( $input['name'] ?? '' ) ), 0, 28 ),
			'to'      => implode( "\n", self::receivers( (string) ( $input['to'] ?? '' ) ) ),
			'token'   => '' !== $typed ? Secrets::seal( preg_replace( '/[^A-Za-z0-9:_\-]/', '', $typed ) ) : (string) $old['token'],
		);
	}

	/** True when the channel is switched on and has what it needs. */
	public static function ready(): bool {
		$s = self::settings();
		return ! empty( $s['enabled'] ) && '' !== self::token( $s ) && (bool) self::receivers( (string) $s['to'] );
	}

	/** The name shown as the sender: the one set, else the site's name. */
	private static function sender( string $name ): string {
		$name = '' !== $name ? $name : wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		return mb_substr( $name, 0, 28 );
	}

	/** One text message to one subscriber. Returns the error, '' when it went through. */
	private static function send_one( string $token, string $name, string $to, string $text ): string {
		$response = wp_remote_post(
			'https://chatapi.viber.com/pa/send_message',
			array(
				'timeout' => 10,
				'headers' => array(
					'X-Viber-Auth-Token' => $token,
					'Content-Type'       => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'receiver'        => $to,
						'min_api_version' => 1,
						'sender'          => array( 'name' => self::sender( $name ) ),
						'type'            => 'text',
						'text'            => $text,
					)
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response->get_error_message();
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( is_array( $data ) && isset( $data['status'] ) && 0 === (int) $data['status'] ) {
			return '';
		}
		return is_array( $data ) && ! empty( $data['status_message'] ) ? (string) $data['status_message'] : 'HTTP ' . (int) wp_remote_retrieve_response_code( $response );
	}

	/** Sends plain text to every receiver set. Returns the first error, '' when all went through. */
	public static function send( string $text ): string {
		$s     = self::settings();
		$token = self::token( $s );
		$to    = self::receivers( (string) $s['to'] );
		if ( '' === $token || ! $to ) {
			return __( 'The bot token and a receiver are needed.', 'baza-helper' );
		}
		$err = '';
		foreach ( $to as $id ) {
			$one = self::send_one( $token, (string) $s['name'], $id, $text );
			if ( '' !== $one && '' === $err ) {
				$err = $one;
			}
		}
		return $err;
	}

	/** Sends a test message with what is typed on the tab. Returns the error, '' when it went through. */
	public static function test(): string {
		$s     = self::settings();
		$typed = isset( $_POST['token'] ) ? preg_replace( '/[^A-Za-z0-9:_\-]/', '', Secrets::typed( \BazaHelper\Request::post_text( 'token' ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in Messengers::authorize(); reduced to token characters.
		$token = '' !== (string) $typed ? (string) $typed : self::token( $s );
		$name  = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : (string) $s['name']; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in Messengers::authorize().
		$to    = isset( $_POST['to'] ) ? self::receivers( sanitize_textarea_field( wp_unslash( $_POST['to'] ) ) ) : self::receivers( (string) $s['to'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in Messengers::authorize().
		if ( '' === $token || ! $to ) {
			return __( 'Enter the bot token and at least one receiver.', 'baza-helper' );
		}
		foreach ( $to as $id ) {
			$one = self::send_one( $token, $name, $id, Messengers::test_text() );
			if ( '' !== $one ) {
				return $one;
			}
		}
		return '';
	}
}
