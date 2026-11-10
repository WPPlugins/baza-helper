<?php
/**
 * The licence client as the WordPress.org and free builds have it: no key, no server, nothing is unlocked.
 * The paid build (main) carries the real class (includes/license/license.php); tools/build-release.mjs puts this file in its place.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'BAZA_HELPER_PRICING_URL' ) ) {
	define( 'BAZA_HELPER_PRICING_URL', 'https://bazadevelopers.com/baza-helper-pricing-plans/' );
}

final class License {

	/** Pro features are never unlocked in this build. */
	public static function can( string $feature ): bool { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- The same signature as the paid build.
		return false;
	}

	public static function active(): bool {
		return false;
	}

	/** The line that says a feature is part of the paid version (the free build only: the directory build prints none). */
	public static function upgrade_text( string $feature ): string {
		return sprintf(
			/* translators: 1: feature name, 2: link to the plans. */
			__( '%1$s is part of the Pro version. %2$s.', 'baza-helper' ),
			$feature,
			'<a href="' . esc_url( BAZA_HELPER_PRICING_URL ) . '" target="_blank" rel="noopener">' . esc_html__( 'See the plans', 'baza-helper' ) . '</a>'
		);
	}
}
