<?php
/**
 * The free build (bazadevelopers.com) is a demonstration: it is not updated, so it gets no security fixes. Administrators see a notice in the
 * admin once a day, saying why an update through the Pro or the WordPress.org version matters. The notice exists only where the build defines
 * BAZA_HELPER_FREE_BUILD (the free build; the WordPress.org build has that line removed by tools/build-release.mjs).
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class FreeNotice {

	/** Option: the day (Y-m-d, site time) the notice was last shown to an administrator. */
	private const SHOWN = 'baza_helper_free_notice_day';

	public static function boot(): void {
		if ( ! defined( 'BAZA_HELPER_FREE_BUILD' ) || ! apply_filters( 'baza_helper_free_notice', true ) ) {
			return;
		}

		add_action( 'admin_notices', array( self::class, 'show' ) );
	}

	/** Shows the notice once a day to an administrator. */
	public static function show(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$today = wp_date( 'Y-m-d' );

		if ( get_option( self::SHOWN ) === $today ) {
			return;
		}

		update_option( self::SHOWN, $today, false );

		$url = defined( 'BAZA_HELPER_PRICING_URL' ) ? BAZA_HELPER_PRICING_URL : 'https://bazadevelopers.com/baza-helper-pricing-plans/';

		echo '<div class="notice notice-warning is-dismissible baza-helper-free-notice"><p><strong>' . esc_html__( 'Baza Helper: free demo version', 'baza-helper' ) . '</strong></p>';
		echo '<p>' . esc_html__( 'This is the free demonstration build. It is not updated automatically and gets no security fixes, so the site stays exposed to problems that are already fixed elsewhere.', 'baza-helper' ) . '</p>';
		echo '<p>' . esc_html__( 'Get updates and security fixes by installing the Pro version or the version from the WordPress.org plugin directory. Updates keep the antivirus, the file checks and the optimisation tools working as they should.', 'baza-helper' ) . '</p>';
		echo '<p><a class="button button-primary" href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html__( 'See the plans', 'baza-helper' ) . '</a></p></div>';
	}
}

FreeNotice::boot();
