<?php
/**
 * Server hints: what the hosting could change to make every page faster, read from the running PHP (no request to anything).
 *
 * The speed advisor lists them as notes. The plugin cannot change them; the owner can ask the host.
 *
 * @package BazaHelper
 */

namespace BazaHelper\Optimization;

defined( 'ABSPATH' ) || exit;

final class ServerHints {

	/** @return array<int,string> The hints, the weightiest first. */
	public static function notes(): array {
		$out = array();
		if ( version_compare( PHP_VERSION, '8.1', '<' ) ) {
			/* translators: %s: PHP version. */
			$out[] = sprintf( __( 'The site runs on PHP %s, which no longer gets fixes. PHP 8.2 or newer builds the same page noticeably faster: ask the host to switch (test the site on a copy first).', 'baza-helper' ), PHP_VERSION );
		}
		$opcache = false;
		if ( function_exists( 'opcache_get_status' ) ) {
			$status  = @opcache_get_status( false ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- The API may be restricted by the host; the setting is read below then.
			$opcache = is_array( $status ) && ! empty( $status['opcache_enabled'] );
		}
		if ( ! $opcache && extension_loaded( 'Zend OPcache' ) ) {
			$opcache = filter_var( ini_get( 'opcache.enable' ), FILTER_VALIDATE_BOOLEAN );
		}
		if ( ! $opcache ) {
			$out[] = __( 'PHP\'s OPcache is off, so every request reads and compiles the code of WordPress and its plugins again. Ask the host to turn it on: it is the cheapest speed-up there is.', 'baza-helper' );
		}
		if ( ! wp_using_ext_object_cache() ) {
			$out[] = __( 'There is no persistent object cache (Redis or Memcached), so each uncached page asks the database for the same options and menus again. It matters most for shops, booking calendars and sites with many plugins; many hosts offer Redis for free.', 'baza-helper' );
		}
		$software = isset( $_SERVER['SERVER_SOFTWARE'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) ) : '';
		if ( false !== strpos( $software, 'litespeed' ) ) {
			if ( defined( 'LSCWP_V' ) ) {
				$out[] = __( 'The server is LiteSpeed and the LiteSpeed Cache plugin is active. Let one of them keep the page cache: turn off page caching in LiteSpeed Cache (or the page cache here), and keep its CSS and JS combining off while the speed tools here combine files.', 'baza-helper' );
			} elseif ( ! wp_using_ext_object_cache() ) {
				$out[] = __( 'The server is LiteSpeed, which usually offers Redis or Memcached on the same plan. Ask the host to enable it, then connect it with an object cache drop-in.', 'baza-helper' );
			}
		}
		$limit = (int) wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) );
		if ( $limit > 0 && $limit < 128 * MB_IN_BYTES ) {
			/* translators: %s: memory limit. */
			$out[] = sprintf( __( 'PHP is allowed %s of memory per request, which is tight for a site with a page builder or a shop. 256 MB is a comfortable value.', 'baza-helper' ), size_format( $limit, 0 ) );
		}
		return $out;
	}
}
