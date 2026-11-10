<?php
/**
 * The order of the side menu of the settings follows what the person uses.
 *
 * The groups keep their places. Inside a group the tabs that are opened often stand first (the more often and the more lately, the higher: a count
 * that loses half of its weight in 45 days), then the rest in alphabetical order, and last the tabs that are set up once and left alone (the site
 * icon, the child theme, an import) - unless the person goes to one of them often. The "set up once" tabs go last from the first day, the rest of the
 * order is learned from what the person opens. Kept in user meta of the person, nobody else's order changes. Nothing is sent anywhere. Filters:
 * `baza_helper_menu_by_usage` (false turns the whole thing off), `baza_helper_menu_rare` (the list of "set up once" tabs).
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class MenuUsage {

	public const META = 'baza_helper_tab_usage';

	/** A count of this weight puts a tab in the ranked part of the menu. */
	private const RANKED = 2.0;

	/** The "set once" tabs climb out of the bottom of their group when they have been opened this much. */
	private const BUSY = 4.0;

	private const HALF_LIFE = 45 * DAY_IN_SECONDS;

	/** Tabs that are set up once and then left alone (the filter `baza_helper_menu_rare` changes the list). */
	private const RARE = array( 'site-identity', 'child-theme', 'seo-import', 'settings-porter', 'git-update', 'environment', 'access', 'coming-soon', 'cyr-to-lat', 'smtp', 'messengers' );

	public static function boot(): void {
		add_action( 'wp_ajax_baza_helper_tab_open', array( self::class, 'ajax' ) );
	}

	/** @return string[] */
	public static function rare(): array {
		return array_values( array_filter( array_map( 'sanitize_key', (array) apply_filters( 'baza_helper_menu_rare', self::RARE ) ) ) );
	}

	/** Whether the menu is ordered by use at all (filter `baza_helper_menu_by_usage`). */
	public static function enabled(): bool {
		return (bool) apply_filters( 'baza_helper_menu_by_usage', true );
	}

	/** The weight of a tab as of now: what was counted, worn down by the days since it was last opened. */
	public static function weight( array $row, ?int $now = null ): float {
		$now   = $now ?? time();
		$score = (float) ( $row['s'] ?? 0 );
		$at    = (int) ( $row['t'] ?? 0 );
		if ( $score <= 0 || $at <= 0 ) {
			return 0.0;
		}
		return $score * pow( 0.5, max( 0, $now - $at ) / self::HALF_LIFE );
	}

	/** @return array<string,float> tab => its weight now, for the person. */
	public static function scores( ?int $user_id = null ): array {
		$user_id = $user_id ?? get_current_user_id();
		$saved   = $user_id ? get_user_meta( $user_id, self::META, true ) : array();
		$out     = array();
		if ( ! is_array( $saved ) ) {
			return $out;
		}
		$now = time();
		foreach ( $saved as $tab => $row ) {
			if ( is_array( $row ) ) {
				$out[ sanitize_key( (string) $tab ) ] = self::weight( $row, $now );
			}
		}
		return $out;
	}

	/** Counts one opening of a tab for the person. */
	public static function record( string $tab, ?int $user_id = null ): void {
		$user_id = $user_id ?? get_current_user_id();
		if ( ! $user_id || '' === $tab ) {
			return;
		}
		$saved = get_user_meta( $user_id, self::META, true );
		$saved = is_array( $saved ) ? $saved : array();
		$now   = time();
		$row   = is_array( $saved[ $tab ] ?? null ) ? $saved[ $tab ] : array();
		// Two openings within half a minute are one (a person looking for something).
		if ( $now - (int) ( $row['t'] ?? 0 ) < 30 ) {
			return;
		}
		$saved[ $tab ] = array( 's' => round( self::weight( $row, $now ) + 1, 3 ), 't' => $now );
		update_user_meta( $user_id, self::META, $saved );
	}

	/** The tab is counted when it has been open for a moment (the script waits), once for the person at a time. */
	public static function ajax(): void {
		check_ajax_referer( 'baza_helper_tab_open', 'nonce' );
		if ( ! Access::can() ) {
			wp_send_json_error( array(), 403 );
		}
		$tab = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked above.
		// Only a tab that exists on this site is kept, so the meta cannot be filled with anything.
		if ( function_exists( 'baza_helper_settings_tabs' ) ) {
			[ $tabs ] = baza_helper_settings_tabs();
			if ( ! isset( $tabs[ $tab ] ) ) {
				wp_send_json_success();
			}
		}
		self::record( $tab );
		wp_send_json_success();
	}

	/**
	 * Which part of its group a tab stands in: 0 for one that is opened often, 1 for the others, 2 for one that is set up once and left alone.
	 *
	 * @param array<string,float> $scores
	 */
	public static function bucket( string $tab, array $scores ): int {
		$score = (float) ( $scores[ $tab ] ?? 0 );
		if ( $score >= self::RANKED && ( ! in_array( $tab, self::rare(), true ) || $score >= self::BUSY ) ) {
			return 0;
		}
		return ( in_array( $tab, self::rare(), true ) && $score < self::BUSY ) ? 2 : 1;
	}
}

MenuUsage::boot();
