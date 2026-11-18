<?php
/**
 * Messenger alerts: tells the owner in Telegram, WhatsApp or Viber when something happens on the site - a form entry, a new user, a comment,
 * a WooCommerce order, a login lockout. Each channel has its own switch and its own credentials; the events are shared.
 *
 * Other code can send its own message to every channel that is on with `do_action( 'baza_helper_messenger_send', '<b>Text</b>' )`
 * (Telegram HTML: b, i, a, code; the other channels get it as plain text). Filter: `baza_helper_messenger_message`
 * (the text about to be sent, with the event key and the channel).
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/telegram.php';
require_once __DIR__ . '/whatsapp.php';
require_once __DIR__ . '/viber.php';

final class Messengers {

	public const OPTION = 'baza_helper_messengers';

	/** The channels: key => label. */
	public static function channels(): array {
		return array(
			'telegram' => __( 'Telegram', 'baza-helper' ),
			'whatsapp' => __( 'WhatsApp', 'baza-helper' ),
			'viber'    => __( 'Viber', 'baza-helper' ),
		);
	}

	/** The events that can be sent: key => label. */
	public static function events(): array {
		$events = array(
			'entry'   => __( 'A form was sent (Form entries)', 'baza-helper' ),
			'user'    => __( 'A new user registered', 'baza-helper' ),
			'comment' => __( 'A new comment', 'baza-helper' ),
			'order'   => __( 'A new WooCommerce order', 'baza-helper' ),
			'lockout' => __( 'Someone was locked out after failed logins', 'baza-helper' ),
		);

		// Only where the antivirus (its list of vulnerabilities) is in this build.
		if ( class_exists( '\\BazaHelper\\Antivirus\\Notify' ) ) {
			$events['vulnerability'] = __( 'A new vulnerability in an installed plugin or theme (Antivirus)', 'baza-helper' );
			$events['guard']         = __( 'An update broke the site and was undone (Update Guard)', 'baza-helper' );
		}

		return $events;
	}

	/** @return array<string,int> */
	public static function defaults(): array {
		return array(
			'ev_entry'   => 1,
			'ev_user'    => 0,
			'ev_comment' => 0,
			'ev_order'   => 1,
			'ev_lockout' => 1,
			'ev_vulnerability' => 1,
			'ev_guard'   => 1,
		);
	}

	/** @return array<string,int> The events that are on; the ones Telegram kept before the channels were split are used until this is saved. */
	public static function settings(): array {
		$saved = get_option( self::OPTION, null );
		if ( ! is_array( $saved ) ) {
			$old   = get_option( Telegram::OPTION, array() );
			$saved = is_array( $old ) ? array_intersect_key( $old, self::defaults() ) : array();
		}
		return array_merge( self::defaults(), array_map( 'intval', $saved ) );
	}

	/**
	 * @param mixed $input Posted settings.
	 * @return array<string,int>
	 */
	public static function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$out   = array();
		foreach ( array_keys( self::events() ) as $key ) {
			$out[ 'ev_' . $key ] = empty( $input[ 'ev_' . $key ] ) ? 0 : 1;
		}
		return $out;
	}

	/** @return string[] The labels of the channels that are on and ready to send. */
	public static function active(): array {
		$labels = self::channels();
		$out    = array();
		foreach ( array_keys( $labels ) as $key ) {
			if ( self::ready( $key ) ) {
				$out[] = $labels[ $key ];
			}
		}
		return $out;
	}

	public static function ready( string $channel ): bool {
		switch ( $channel ) {
			case 'telegram':
				return Telegram::ready();
			case 'whatsapp':
				return WhatsApp::ready();
			case 'viber':
				return Viber::ready();
		}
		return false;
	}

	public static function boot(): void {
		add_action( 'wp_ajax_baza_helper_messengers_save', array( self::class, 'ajax_save' ) );
		add_action( 'wp_ajax_baza_helper_messengers_test', array( self::class, 'ajax_test' ) );
		add_action( 'baza_helper_messenger_send', array( self::class, 'notify' ), 10, 2 );
		Telegram::boot();

		if ( ! Telegram::ready() && ! WhatsApp::ready() && ! Viber::ready() ) {
			return;
		}
		$s = self::settings();
		if ( ! empty( $s['ev_entry'] ) ) {
			add_action( 'baza_helper_entry_saved', array( self::class, 'on_entry' ), 10, 4 );
		}
		if ( ! empty( $s['ev_user'] ) ) {
			add_action( 'user_register', array( self::class, 'on_user' ) );
		}
		if ( ! empty( $s['ev_comment'] ) ) {
			add_action( 'comment_post', array( self::class, 'on_comment' ), 10, 2 );
		}
		if ( ! empty( $s['ev_order'] ) ) {
			add_action( 'woocommerce_new_order', array( self::class, 'on_order' ), 10, 1 );
		}
		if ( ! empty( $s['ev_lockout'] ) ) {
			add_action( 'baza_helper_login_locked', array( self::class, 'on_lockout' ), 10, 2 );
		}
	}

	// ── Sending ───────────────────────────────────────────────────────

	/** Telegram HTML as plain text: a link becomes "text: address". */
	public static function plain( string $html ): string {
		$text = preg_replace_callback(
			'/<a\s[^>]*href="([^"]*)"[^>]*>(.*?)<\/a>/is',
			static function ( array $m ): string {
				return wp_strip_all_tags( $m[2] ) . ': ' . html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' );
			},
			$html
		);
		return trim( html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, 'UTF-8' ) );
	}

	/** The line a test message carries. */
	public static function test_text(): string {
		/* translators: %s: site name. */
		return sprintf( __( 'Baza Helper: the test message from %s.', 'baza-helper' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
	}

	/**
	 * Sends a message to every channel that is on. Returns the first error, '' when all went through.
	 *
	 * @param string $html   Telegram HTML.
	 * @param string $source The event key (for the filter).
	 */
	public static function notify( $html, $source = '' ): string {
		$err = '';
		if ( Telegram::ready() ) {
			$one = Telegram::notify( (string) $html, (string) $source );
			$err = '' !== $one ? $one : $err;
		}
		$plain = self::plain( (string) $html );
		foreach ( array(
			'whatsapp' => WhatsApp::class,
			'viber'    => Viber::class,
		) as $channel => $class ) {
			if ( ! self::ready( $channel ) ) {
				continue;
			}
			$text = mb_substr( (string) apply_filters( 'baza_helper_messenger_message', $plain, (string) $source, $channel ), 0, 3800 );
			$one  = $class::send( $text );
			$err  = '' !== $one && '' === $err ? $one : $err;
		}
		return $err;
	}

	// ── Events ────────────────────────────────────────────────────────

	public static function on_entry( $id, $plugin, $form, $fields ): void {
		$lines = array();
		foreach ( array_slice( (array) $fields, 0, 12, true ) as $label => $value ) {
			$lines[] = '<b>' . Telegram::esc( $label ) . ':</b> ' . Telegram::esc( mb_strimwidth( (string) $value, 0, 300, '…' ) );
		}
		$head = '<b>' . Telegram::esc( __( 'New form entry', 'baza-helper' ) ) . '</b> | ' . Telegram::site() . "\n" . Telegram::esc( '' !== $form ? $form . ' (' . $plugin . ')' : $plugin );
		self::notify( $head . "\n\n" . implode( "\n", $lines ) . "\n\n" . '<a href="' . Telegram::href( Entries::url( array( 'view' => (int) $id ) ) ) . '">' . Telegram::esc( __( 'Open', 'baza-helper' ) ) . '</a>', 'entry' );
	}

	public static function on_user( $user_id ): void {
		$user = get_userdata( (int) $user_id );
		if ( ! $user ) {
			return;
		}
		self::notify( '<b>' . Telegram::esc( __( 'New user', 'baza-helper' ) ) . '</b> | ' . Telegram::site() . "\n" . Telegram::esc( $user->user_login ) . ' | ' . Telegram::esc( $user->user_email ), 'user' );
	}

	public static function on_comment( $comment_id, $approved ): void {
		if ( 'spam' === $approved ) {
			return;
		}
		$c = get_comment( (int) $comment_id );
		if ( ! $c ) {
			return;
		}
		self::notify(
			'<b>' . Telegram::esc( __( 'New comment', 'baza-helper' ) ) . '</b> | ' . Telegram::site() . "\n" . Telegram::esc( $c->comment_author ) . ': ' . Telegram::esc( get_the_title( (int) $c->comment_post_ID ) ) . "\n\n" . Telegram::esc( mb_strimwidth( $c->comment_content, 0, 500, '…' ) ) . "\n\n" . '<a href="' . Telegram::href( admin_url( 'comment.php?action=editcomment&c=' . (int) $comment_id ) ) . '">' . Telegram::esc( __( 'Open', 'baza-helper' ) ) . '</a>',
			'comment'
		);
	}

	public static function on_order( $order_id ): void {
		if ( ! function_exists( 'wc_get_order' ) ) {
			return;
		}
		$order = wc_get_order( (int) $order_id );
		if ( ! $order ) {
			return;
		}
		self::notify(
			'<b>' . Telegram::esc( __( 'New order', 'baza-helper' ) ) . ' #' . (int) $order->get_order_number() . '</b> | ' . Telegram::site() . "\n" . Telegram::esc( trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ) ) . ' | ' . Telegram::esc( $order->get_billing_email() ) . "\n" . Telegram::esc( html_entity_decode( wp_strip_all_tags( $order->get_formatted_order_total() ), ENT_QUOTES, 'UTF-8' ) ) . ' | ' . Telegram::esc( wc_get_order_status_name( $order->get_status() ) ) . "\n\n" . '<a href="' . Telegram::href( $order->get_edit_order_url() ) . '">' . Telegram::esc( __( 'Open', 'baza-helper' ) ) . '</a>',
			'order'
		);
	}

	public static function on_lockout( $ip, $username ): void {
		self::notify( '<b>' . Telegram::esc( __( 'Login lockout', 'baza-helper' ) ) . '</b> | ' . Telegram::site() . "\n" . Telegram::esc( (string) $username ) . ' | ' . Telegram::esc( (string) $ip ), 'lockout' );
	}

	// ── Ajax ──────────────────────────────────────────────────────────

	public static function authorize(): void {
		if ( ! Access::can() ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'baza-helper' ) ), 403 );
		}
		check_ajax_referer( 'baza_helper_settings_save', 'nonce' );
	}

	/** Saves the three channels and the events in one go. */
	public static function ajax_save(): void {
		self::authorize();
		update_option( Telegram::OPTION, Telegram::sanitize( \BazaHelper\Request::post_array( 'baza_helper_telegram' ) ), false );
		update_option( WhatsApp::OPTION, WhatsApp::sanitize( \BazaHelper\Request::post_array( 'baza_helper_whatsapp' ) ), false );
		update_option( Viber::OPTION, Viber::sanitize( \BazaHelper\Request::post_array( 'baza_helper_viber' ) ), false );
		update_option( self::OPTION, self::sanitize( \BazaHelper\Request::post_array( 'baza_helper_messengers' ) ), false );
		wp_send_json_success( array( 'message' => __( 'Settings saved.', 'baza-helper' ) ) );
	}

	/** Sends a test message through one channel with what is typed on the tab. */
	public static function ajax_test(): void {
		self::authorize();
		$channel = isset( $_POST['channel'] ) ? sanitize_key( wp_unslash( $_POST['channel'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in authorize().
		$classes = array(
			'telegram' => Telegram::class,
			'whatsapp' => WhatsApp::class,
			'viber'    => Viber::class,
		);
		if ( ! isset( $classes[ $channel ] ) ) {
			wp_send_json_error( array( 'message' => __( 'Unknown channel.', 'baza-helper' ) ) );
		}
		$err = $classes[ $channel ]::test();
		if ( '' !== $err ) {
			wp_send_json_error( array( 'message' => $err ) );
		}
		wp_send_json_success( array( 'message' => __( 'Test message sent.', 'baza-helper' ) ) );
	}
}

add_action( 'plugins_loaded', array( Messengers::class, 'boot' ), 5 );
