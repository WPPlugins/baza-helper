<?php
namespace BazaHelper\Optimization;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
final class Warm {
	/** The state of the last warm-up: running, complete, cancelled or '' when there was none. */
	public static function state(): string {
		return (string) ( self::job()['state'] ?? '' );
	}
	/** The cookies that kept pages out of the cache in the last warm-up (name => pages), without the ones the owner allowed. */
	public static function cookie_blockers(): array {
		$out = array();
		foreach ( (array) ( self::job()['cookies'] ?? array() ) as $name => $pages ) {
			if ( ! Frontend::cookie_ignored( (string) $name ) ) {
				$out[ (string) $name ] = (int) $pages;
			}
		}
		arsort( $out );
		return $out;
	}
	private static function job(): array {
		global $wpdb;
		$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name=%s", WARM_JOB ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads core option rows directly; there is no API for this lookup and no cache to invalidate.
		return is_string( $raw ) ? (array) maybe_unserialize( $raw ) : array();
	}
	private static function lock(): string {
		global $wpdb;
		$token = wp_generate_uuid4();
		$value = array(
			'token'   => $token,
			'expires' => time() + 60,
		);
		if ( add_option( 'baza_helper_warm_lock', $value, '', false ) ) {
			return $token; }
		$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name=%s", 'baza_helper_warm_lock' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads core option rows directly; there is no API for this lookup and no cache to invalidate.
		$old = is_string( $raw ) ? maybe_unserialize( $raw ) : array();
		if ( (int) ( is_array( $old ) ? ( $old['expires'] ?? 0 ) : $old ) >= time() ) {
			return ''; }
		$changed = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value=%s WHERE option_name=%s AND option_value=%s", maybe_serialize( $value ), 'baza_helper_warm_lock', $raw ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Reads core option rows directly; there is no API for this lookup and no cache to invalidate.
		wp_cache_delete( 'baza_helper_warm_lock', 'options' );
		return $changed === 1 ? $token : '';
	}
	private static function unlock( string $token ): void {
		global $wpdb;
		$raw   = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name=%s", 'baza_helper_warm_lock' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads core option rows directly; there is no API for this lookup and no cache to invalidate.
		$value = is_string( $raw ) ? (array) maybe_unserialize( $raw ) : array();
		if ( ( $value['token'] ?? '' ) !== $token ) {
			return; }
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name=%s AND option_value=%s", 'baza_helper_warm_lock', $raw ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Reads core option rows directly; there is no API for this lookup and no cache to invalidate.
		wp_cache_delete( 'baza_helper_warm_lock', 'options' );
	}
	public static function start() {
		if ( ! Config::get()['enabled'] || Config::conflicts() ) {
			return new \WP_Error( 'cache_disabled', __( 'Enable theme caching without another page-cache owner first.', 'baza-helper' ) ); }
		$token = self::lock();
		if ( ! $token ) {
			return new \WP_Error( 'cache_busy', __( 'A cache warmup is already running.', 'baza-helper' ) ); }
		try {
			$existing = self::job();
			if ( ( $existing['state'] ?? '' ) === 'running' ) {
				return new \WP_Error( 'cache_busy', __( 'A cache warmup is already running.', 'baza-helper' ) ); }
			$urls = array( home_url( '/' ) );
			foreach ( get_posts(
				array(
					'post_type'    => Frontend::cacheable_post_types(),
					'post_status'  => 'publish',
					'numberposts'  => 99,
					'orderby'      => 'modified',
					'order'        => 'DESC',
					'has_password' => false,
					'fields'       => 'ids',
				)
			) as $id ) {
				$urls[] = get_permalink( $id ); }
			$home = wp_parse_url( home_url( '/' ) );
			$urls = array_values(
				array_unique(
					array_filter(
						$urls,
						static function ( $url ) use ( $home ): bool {
							$parts = wp_parse_url( $url );
							if ( ! is_array( $parts ) || ( $parts['host'] ?? '' ) !== $home['host'] || isset( $parts['query'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
								return false; }
							$path = rawurldecode( $parts['path'] ?? '/' );
							foreach ( preg_split( '/\R/', Config::get()['excluded_paths'] ) as $exclude ) {
								if ( $exclude !== '' && ( $path === rtrim( $exclude, '/' ) || strpos( $path, trailingslashit( $exclude ) ) === 0 ) ) {
									return false; }
							}
							return true;
						}
					)
				)
			);
			$job  = array(
				'id'        => wp_generate_uuid4(),
				'state'     => 'running',
				'urls'      => $urls,
				'total'     => count( $urls ),
				'processed' => 0,
				'cached'    => 0,
				'failed'    => 0,
				'skipped'   => 0,
				'bypasses'  => array(),
				'cookies'   => array(),
				'errors'    => array(),
				'touched'   => time(),
			);
			update_option( WARM_JOB, $job, false );
			self::schedule( $job['id'] );
			return $job;
		} finally {
			self::unlock( $token ); }
	}
	private static function schedule( string $id ): void {
		if ( ! wp_next_scheduled( WARM_HOOK, array( $id ) ) ) {
			wp_schedule_single_event( time() + 3, WARM_HOOK, array( $id ) ); } }
	/**
	 * One step driven from the admin screen: WP-Cron only runs when something visits the site, so on a quiet site or one with a stopped
	 * cron a warmup would stand still. When no step was taken for 12 seconds the open panel asks for the next one itself.
	 */
	public static function step(): void {
		$job = self::job();
		if ( 'running' === ( $job['state'] ?? '' ) && ! empty( $job['id'] ) && time() - (int) ( $job['touched'] ?? 0 ) > 12 ) {
			self::tick( (string) $job['id'] );
		}
	}
	public static function tick( string $id ): void {
		$job = self::job();
		if ( ( $job['id'] ?? '' ) !== $id || ( $job['state'] ?? '' ) !== 'running' ) {
			return; }
		if ( ! Config::get()['enabled'] || Config::conflicts() ) {
			$job['state'] = 'cancelled';
			update_option( WARM_JOB, $job, false );
			return; }
		$token = self::lock();
		if ( ! $token ) {
			self::schedule( $id );
			return; }
		try {
			// One bounded same-origin request per tick. No arbitrary URL input or redirects.
			$url = array_shift( $job['urls'] );
			if ( $url ) {
				// A site behind several servers or workers keeps a saved copy on each of them, and one request reaches only one: the page is
				// asked up to three times in a row, and the asking stops after two answers from the cache in a row (or after about 15 seconds).
				$started = microtime( true );
				$hits    = 0;
				for ( $try = 0; $try < 3; $try++ ) {
					$response = wp_remote_get(
						$url,
						array(
							'timeout'             => 8,
							'sslverify'           => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter for requests the site makes to itself.
							'redirection'         => 0,
							'cookies'             => array(),
							'limit_response_size' => 3145728,
						)
					);
					$code     = is_wp_error( $response ) ? 0 : wp_remote_retrieve_response_code( $response );
					$delivery = is_wp_error( $response ) ? '' : wp_remote_retrieve_header( $response, 'x-baza-cache' );
					if ( ! is_wp_error( $response ) && wp_remote_retrieve_header( $response, 'x-baza-static' ) === 'HIT' ) {
						$delivery = 'HIT'; }
					if ( 200 !== (int) $code ) {
						break; }
					$hits = 'HIT' === strtoupper( (string) $delivery ) ? $hits + 1 : 0;
					if ( $hits >= 2 || microtime( true ) - $started > 15 ) {
						break; }
				}
				++$job['processed'];
				// The page is cached when the answer says so or, whatever the headers a proxy left, when the saved copy exists.
				if ( $code === 200 && ( strtoupper( $delivery ) === 'HIT' || Storage::read( $url ) !== null ) ) {
					++$job['cached']; } elseif ( $code === 200 ) {
					$job['skipped']  = (int) ( $job['skipped'] ?? 0 ) + 1;
					$job['bypasses'] = (array) ( $job['bypasses'] ?? array() );
					// Which cookies keep the pages out of the cache, counted over every page (the list of reasons below keeps ten).
					if ( preg_match( '/^response-sets-cookie \((.+)\)$/', (string) wp_remote_retrieve_header( $response, 'x-baza-cache-reason' ), $cookie_reason ) ) {
						$job['cookies'] = (array) ( $job['cookies'] ?? array() );
						foreach ( explode( ', ', $cookie_reason[1] ) as $cookie_name ) {
							$job['cookies'][ $cookie_name ] = (int) ( $job['cookies'][ $cookie_name ] ?? 0 ) + 1; }
					}
					if ( count( $job['bypasses'] ) < 10 ) {
						$reason            = wp_remote_retrieve_header( $response, 'x-baza-cache-reason' );
						$foreign           = '' === (string) $delivery;
						if ( ! $reason ) {
							$via    = (string) ( wp_remote_retrieve_header( $response, 'cf-ray' ) ? 'cloudflare' : wp_remote_retrieve_header( $response, 'server' ) );
							$reason = $foreign ? 'no cache header' . ( '' !== $via ? ' (' . $via . ')' : '' ) : 'unknown';
						}
						$job['bypasses'][] = array(
							'url'     => $url,
							/* translators: placeholder values (names, counts, URLs). */
							'message' => sprintf( __( 'Cache skipped: %s. Check session cookies, private headers or exclusions.', 'baza-helper' ), sanitize_text_field( (string) $reason ) )
								. ( false !== strpos( (string) $reason, 'PHPSESSID' ) ? ' ' . __( 'PHPSESSID is a PHP session: a plugin starts a session on this page, which makes it different for every visitor, so it cannot be cached. Update the plugin that does it (the booking calendar no longer does).', 'baza-helper' ) : '' )
								. ( 0 === strpos( (string) $reason, 'store-failed (version-changed' ) ? ' ' . __( 'Something saved data of the site while the page was being built (a plugin or the builder, on every view), so the saved copy would have been out of date at once.', 'baza-helper' ) : '' )
								. ( 0 === strpos( (string) $reason, 'store-failed (directory' ) || 0 === strpos( (string) $reason, 'store-failed (temp-file' ) ? ' ' . __( 'The cache folder inside uploads cannot be written: check its permissions and the free space.', 'baza-helper' ) : '' )
								. ( 0 === strpos( (string) $reason, 'store-failed (entry-limit' ) ? ' ' . __( 'The limit of saved pages is reached: raise "Maximum cached pages".', 'baza-helper' ) : ( 0 === strpos( (string) $reason, 'store-failed (size-limit' ) ? ' ' . __( 'The saved pages reached the size limit (100 MB); clear the cache.', 'baza-helper' ) : '' ) )
								. ( $foreign ? ' ' . __( 'The answer did not come from the page cache: a firewall, CDN, security plugin or another cache replies to the site\'s own requests. Visitors may still be served from the cache; check a page with the browser developer tools (the x-baza-cache header).', 'baza-helper' ) : '' ),
						); }
					} else {
						++$job['failed'];
						if ( count( $job['errors'] ) < 10 ) {
										$job['errors'][] = array(
											'url'     => $url,
											/* translators: placeholder values (names, counts, URLs). */
											'message' => is_wp_error( $response ) ? $response->get_error_message() : sprintf( __( 'HTTP %d; page cache was bypassed.', 'baza-helper' ), $code ),
										); }
					}
			}
			$current = self::job();
			if ( ( $current['id'] ?? '' ) !== $id || ( $current['state'] ?? '' ) !== 'running' ) {
				return; }
			$job['state']   = $job['urls'] ? 'running' : 'complete';
			$job['touched'] = time();
			update_option( WARM_JOB, $job, false );
			if ( $job['state'] === 'running' ) {
				self::schedule( $id ); }
		} finally {
			self::unlock( $token ); }
	}
	public static function cancel(): void {
		$job          = self::job();
		$job['state'] = 'cancelled';
		update_option( WARM_JOB, $job, false );
		wp_clear_scheduled_hook( WARM_HOOK ); }
}
