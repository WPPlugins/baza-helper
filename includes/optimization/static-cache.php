<?php
/**
 * Direct HTML delivery as the WordPress.org and free builds have it: the feature is part of the Pro version and its code is not in these builds.
 * The paid build (main) carries the real class (includes/optimization/static-cache.php); tools/build-release.mjs puts this file in its place, so
 * the page cache, the media tools and the cleanup that call these methods need no change.
 *
 * @package BazaHelper
 */

namespace BazaHelper\Optimization;

defined( 'ABSPATH' ) || exit;

final class StaticCache {

	/** Never on. */
	public static function active( ?array $config = null ): bool { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- The same signature as the paid build.
		return false;
	}

	/** No direct address for any page. */
	public static function path( string $url ): string { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- The same signature as the paid build.
		return '';
	}

	public static function bucket_minutes( ?array $config = null ): int { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- The same signature as the paid build.
		return 1;
	}

	public static function publish( string $url, string $html, string $version ): void {} // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- The same signature as the paid build.

	public static function forget( string $url ): void {} // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- The same signature as the paid build.

	public static function retire(): void {}

	public static function purge(): void {}

	public static function cleanup(): void {}

	/** There is nothing to lock: false tells the caller to do its work itself. */
	public static function locked( callable $callback ): bool { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- The same signature as the paid build.
		return false;
	}
}
