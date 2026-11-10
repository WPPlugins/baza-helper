<?php
/**
 * One consistent rebuild of everything the front end derives from the optimization settings.
 *
 * The page cache stores finished HTML, and that HTML carries things worked out from the settings: the preload links, the inline
 * Critical CSS, the file names of merged stylesheets and scripts, the converted-image rules. Clearing only some of these leaves a
 * page that still shows the old result (the next MISS then builds the same page again from stale parts). So every change that
 * affects them goes through here: the page cache and the native copy are retired together, third-party page caches are told, merged
 * files nobody can still be pointing at are removed (their names come from their content, so a new build never reuses an old
 * name), and, when asked, the pages are rebuilt in the background.
 *
 * @package BazaHelper
 */

namespace BazaHelper\Optimization;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }

final class Rebuild {
	/** Raise it when a release changes what pages are made of (preload rules, merging, Critical CSS selection): every site rebuilds once. */
	public const BUILD  = 3;
	private const OPTION = 'baza_helper_optimization_build';

	public static function boot(): void {
		add_action( 'init', array( self::class, 'upgrade' ), 25 );
	}

	/** Once per BUILD, on the first request after an update (also for a site that never opens the settings). */
	public static function upgrade(): void {
		if ( (int) get_option( self::OPTION, 0 ) >= self::BUILD ) {
			return; }
		update_option( self::OPTION, self::BUILD, true );
		self::run( 'upgrade', true );
	}

	/**
	 * @param string $reason Why (for the log hook).
	 * @param bool   $warm   Rebuild the pages in the background afterwards, when the page cache is on.
	 */
	public static function run( string $reason, bool $warm = false ): void {
		Storage::purge();
		StaticCache::purge();
		if ( class_exists( '\BazaHelper\ImageFormats\Manager' ) ) {
			\BazaHelper\ImageFormats\Manager::purge_page_caches(); }
		Combine::clear( DAY_IN_SECONDS );
		if ( $warm && Config::get()['enabled'] && ! Config::conflicts() && ! wp_doing_ajax() ) {
			Warm::start(); }
		do_action( 'baza_helper_optimization_rebuilt', $reason );
	}
}
