<?php
/**
 * Telegram: one of the channels Messengers writes to (a bot and the chats it writes to).
 *
 * The bot token is kept encrypted (Secrets) and never sent back to the browser; define `BAZA_HELPER_TELEGRAM_TOKEN` in wp-config.php to keep
 * it out of the database. Other code can send its own message with `do_action( 'baza_helper_telegram_send', '<b>Text</b>' )`
 * (Telegram HTML: b, i, a, code). Filters: `baza_helper_telegram_message` (the text about to be sent, with the event key).
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class Telegram {

	public const OPTION = 'baza_helper_telegram';

	/** @return array<string,mixed> */
	public static function defaults(): array {
		return array(
			'enabled' => 0,
			'token'   => '',
			'chats'   => '',
		);
	}

	/** @return array<string,mixed> */
	public static function settings(): array {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/** The token in use: the constant when it is defined, else the stored one, opened. */
	private static function token( array $s ): string {
		if ( defined( 'BAZA_HELPER_TELEGRAM_TOKEN' ) ) {
			return (string) BAZA_HELPER_TELEGRAM_TOKEN;
		}
		return Secrets::reveal( (string) $s['token'] );
	}

	public static function has_token(): bool {
		return defined( 'BAZA_HELPER_TELEGRAM_TOKEN' ) || '' !== (string) self::settings()['token'];
	}

	/** @return string[] Chat ids and channel names from free text. */
	public static function chats( string $text ): array {
		preg_match_all( '/-?\d{5,}|@[A-Za-z0-9_]{4,}/', $text, $found );
		return array_values( array_unique( array_slice( $found[0], 0, 20 ) ) );
	}

	/**
	 * @param mixed $input Posted settings.
	 * @return array<string,mixed>
	 */
	public static function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$old   = self::settings();
		$out   = array(
			'enabled' => empty( $input['enabled'] ) ? 0 : 1,
			'chats'   => implode( "\n", self::chats( (string) ( $input['chats'] ?? '' ) ) ),
		);
		// An empty token field keeps the one already stored.
		$typed        = Secrets::typed( (string) ( $input['token'] ?? '' ) );
		$out['token'] = '' !== $typed ? Secrets::seal( preg_replace( '/[^A-Za-z0-9:_\-]/', '', $typed ) ) : (string) $old['token'];
		return $out;
	}

	public static function boot(): void {
		add_action( 'wp_ajax_baza_helper_telegram_chats', array( self::class, 'ajax_chats' ) );
		add_action( 'baza_helper_telegram_send', array( self::class, 'notify' ), 10, 2 );
	}

	/** True when the channel is switched on and has what it needs. */
	public static function ready(): bool {
		$s = self::settings();
		return ! empty( $s['enabled'] ) && '' !== self::token( $s ) && (bool) self::chats( (string) $s['chats'] );
	}

	// ── Sending ───────────────────────────────────────────────────────

	/**
	 * One call to the Telegram Bot API.
	 *
	 * @return array{ok:bool,result:mixed,error:string}
	 */
	private static function call( string $token, string $method, array $body ): array {
		$response = wp_remote_post(
			'https://api.telegram.org/bot' . rawurlencode( $token ) . '/' . $method,
			array(
				'timeout' => 10,
				'body'    => $body,
			)
		);
		if ( is_wp_error( $response ) ) {
			return array(
				'ok'     => false,
				'result' => null,
				'error'  => $response->get_error_message(),
			);
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$ok   = is_array( $data ) && ! empty( $data['ok'] );
		return array(
			'ok'     => $ok,
			'result' => $ok ? $data['result'] : null,
			'error'  => $ok ? '' : ( is_array( $data ) && ! empty( $data['description'] ) ? (string) $data['description'] : 'HTTP ' . wp_remote_retrieve_response_code( $response ) ),
		);
	}

	/**
	 * Sends a message to every chat set. Returns the first error, '' when all went through.
	 *
	 * @param string $html   Telegram HTML.
	 * @param string $source The event key (for the filter).
	 */
	public static function notify( $html, $source = '' ): string {
		$s     = self::settings();
		$token = self::token( $s );
		$chats = self::chats( (string) $s['chats'] );
		if ( '' === $token || ! $chats ) {
			return __( 'The bot token and a chat are needed.', 'baza-helper' );
		}
		$text = mb_substr( (string) apply_filters( 'baza_helper_telegram_message', (string) $html, (string) $source ), 0, 3800 );
		$err  = '';
		foreach ( $chats as $chat ) {
			$answer = self::call(
				$token,
				'sendMessage',
				array(
					'chat_id'                  => $chat,
					'text'                     => $text,
					'parse_mode'               => 'HTML',
					'disable_web_page_preview' => 'true',
				)
			);
			if ( ! $answer['ok'] && '' === $err ) {
				$err = $answer['error'];
			}
		}
		return $err;
	}

	public static function esc( $text ): string {
		return htmlspecialchars( wp_specialchars_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES ), ENT_NOQUOTES, 'UTF-8' );
	}

	/** An address inside an <a href>: the ampersands as Telegram's HTML wants them. */
	public static function href( string $url ): string {
		return htmlspecialchars( esc_url_raw( $url ), ENT_QUOTES, 'UTF-8' );
	}

	public static function site(): string {
		return self::esc( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
	}

	// ── Ajax ──────────────────────────────────────────────────────────

	/** The token and chats typed on the tab (not yet saved), or what is saved. */
	private static function typed(): array {
		$s     = self::settings();
		$token = isset( $_POST['token'] ) ? preg_replace( '/[^A-Za-z0-9:_\-]/', '', Secrets::typed( \BazaHelper\Request::post_text( 'token' ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in authorize(); reduced to token characters.
		$chats = isset( $_POST['chats'] ) ? self::chats( sanitize_textarea_field( wp_unslash( $_POST['chats'] ) ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in authorize().
		return array( '' !== (string) $token ? (string) $token : self::token( $s ), $chats ? $chats : self::chats( (string) $s['chats'] ) );
	}

	/** Sends a test message with what is typed on the tab. Returns the error, '' when it went through. */
	public static function test(): string {
		list( $token, $chats ) = self::typed();
		if ( '' === $token || ! $chats ) {
			return __( 'Enter the bot token and at least one chat.', 'baza-helper' );
		}
		foreach ( $chats as $chat ) {
			$answer = self::call(
				$token,
				'sendMessage',
				array(
					'chat_id' => $chat,
					'text'    => '✅ ' . Messengers::test_text(),
				)
			);
			if ( ! $answer['ok'] ) {
				return $chat . ': ' . $answer['error'];
			}
		}
		return '';
	}

	/** The chats that have written to the bot lately: so a chat id does not have to be looked up by hand. */
	public static function ajax_chats(): void {
		Messengers::authorize();
		list( $token ) = self::typed();
		if ( '' === $token ) {
			wp_send_json_error( array( 'message' => __( 'Enter the bot token first.', 'baza-helper' ) ) );
		}
		$answer = self::call( $token, 'getUpdates', array( 'limit' => 100 ) );
		if ( ! $answer['ok'] ) {
			wp_send_json_error( array( 'message' => $answer['error'] ) );
		}
		$found = array();
		foreach ( (array) $answer['result'] as $update ) {
			foreach ( array( 'message', 'channel_post', 'my_chat_member', 'edited_message' ) as $key ) {
				$chat = is_array( $update ) && isset( $update[ $key ]['chat'] ) ? $update[ $key ]['chat'] : null;
				if ( ! is_array( $chat ) || ! isset( $chat['id'] ) ) {
					continue;
				}
				$name                      = (string) ( $chat['title'] ?? trim( ( $chat['first_name'] ?? '' ) . ' ' . ( $chat['last_name'] ?? '' ) ) );
				$found[ (string) $chat['id'] ] = '' !== $name ? $name : ( isset( $chat['username'] ) ? '@' . $chat['username'] : '' );
			}
		}
		$list = array();
		foreach ( $found as $id => $name ) {
			$list[] = array(
				'id'   => (string) $id,
				'name' => sanitize_text_field( $name ),
			);
		}
		wp_send_json_success( array( 'chats' => $list ) );
	}
}

