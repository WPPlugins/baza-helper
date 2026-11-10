<?php
/**
 * Other plugins' admin notices, kept out of the Baza Helper screen.
 *
 * WordPress prints every plugin's notices at the top of every admin page and its script then drops them
 * into the first heading of the page - which on this screen is the middle of a settings panel. Here they
 * are caught as they are printed and shown in one place instead: the bell in the page header, with a count.
 * Nothing is thrown away and nothing is changed; each notice is output exactly as its plugin wrote it.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class Notices {

	/** @var string[] Notice markup caught on this request. */
	private static array $held = array();

	/** @var int How many separate notices that was. */
	private static int $count = 0;

	public static function boot(): void {
		add_action( 'load-toplevel_page_baza-helper', array( self::class, 'hold' ) );
		// The Form entries and Journey analytics screens have the same header with the bell (Entries::page_header()).
		add_action(
			'current_screen',
			static function ( $screen ): void {
				if ( is_object( $screen ) && preg_match( '/baza-helper-(?:entries|journey)$/', (string) $screen->id ) ) {
					self::hold();
				}
			}
		);
	}

	/** Start catching, before any notice is printed. */
	public static function hold(): void {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;
		foreach ( array( 'network_admin_notices', 'user_admin_notices', 'admin_notices', 'all_admin_notices' ) as $hook ) {
			add_action( $hook, array( self::class, 'open' ), -PHP_INT_MAX );
			add_action( $hook, array( self::class, 'close' ), PHP_INT_MAX );
		}
	}

	public static function open(): void {
		ob_start();
	}

	public static function close(): void {
		$html = (string) ob_get_clean();
		if ( '' === trim( wp_strip_all_tags( $html ) ) ) {
			return;
		}
		// WordPress's own script moves every .notice it finds on the page to the top of the first heading; the
		// "inline" class is the one it leaves where it is.
		$html = (string) preg_replace_callback(
			'/<(div|p)([^>]*?)class="([^"]*\b(?:notice|updated|error|update-nag)\b[^"]*)"/i',
			static function ( array $m ): string {
				return '<' . $m[1] . $m[2] . 'class="' . $m[3] . ( false === strpos( $m[3], 'inline' ) ? ' inline' : '' ) . '"';
			},
			$html
		);
		self::$held[] = $html;
		// Only the notice itself counts, not the parts of it: a class like "bbc-notice-icon" or "notice-error" is not another notice (one notice of
		// Baza Booking Calendar has seven such parts and showed as seven).
		self::$count += max( 1, (int) preg_match_all( '/class="(?:[^"]*\s)?(?:notice|updated|error|update-nag)(?:\s[^"]*)?"/i', $html ) );
	}

	public static function count(): int {
		return self::$count;
	}

	/** @return string[] */
	public static function all(): array {
		return self::$held;
	}
}

add_action( 'plugins_loaded', array( Notices::class, 'boot' ), 5 );
