<?php
/**
 * One way to show a moment in the admin: in the site's own date and time format and language, never as a raw
 * 2026-10-12 06:41. Recent moments read as "5 minutes ago", older ones as a full date; the full date is always in the
 * tooltip.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class Time {

	/** The full date and time, as set in Settings, General (for example "October 12, 2026 at 6:41 am"). */
	public static function full( int $ts ): string {
		return sprintf(
			/* translators: 1: date, 2: time. */
			__( '%1$s at %2$s', 'baza-helper' ),
			wp_date( (string) get_option( 'date_format', 'F j, Y' ), $ts ),
			wp_date( (string) get_option( 'time_format', 'g:i a' ), $ts )
		);
	}

	/** "5 minutes ago" or "in 3 hours". */
	public static function ago( int $ts ): string {
		$diff = human_time_diff( $ts, time() );
		return $ts > time()
			/* translators: %s: a length of time, like "3 hours". */
			? sprintf( __( 'in %s', 'baza-helper' ), $diff )
			/* translators: %s: a length of time, like "5 minutes". */
			: sprintf( __( '%s ago', 'baza-helper' ), $diff );
	}

	/** Relative within two days, a full date beyond. */
	public static function smart( int $ts ): string {
		return abs( time() - $ts ) < 2 * DAY_IN_SECONDS ? self::ago( $ts ) : self::full( $ts );
	}

	/** A <time> element: the smart text, the full date as its tooltip. */
	public static function html( int $ts ): string {
		return '<time datetime="' . esc_attr( gmdate( 'c', $ts ) ) . '" title="' . esc_attr( self::full( $ts ) ) . '">' . esc_html( self::smart( $ts ) ) . '</time>';
	}
}
