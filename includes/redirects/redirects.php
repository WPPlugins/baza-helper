<?php
/**
 * Redirects and the 404 monitor: manage 301/302/307/308 redirects (exact, prefix or regular
 * expression), 410 and 451 answers, create a redirect when a slug changes, and see which missing
 * addresses visitors and bots keep asking for.
 *
 * Rules live in their own table so that the lookup of an exact address is one indexed query.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-agents.php';

final class Redirects {

	public const OPTION     = 'baza_helper_redirects';
	public const DB_VERSION = '2';
	private const DB_OPTION = 'baza_helper_redirects_db';
	private const CRON      = 'baza_helper_redirects_prune';
	private const CODES     = array( 301, 302, 303, 307, 308, 410, 451 );
	private const TYPES     = array( 'exact', 'prefix', 'regex' );
	private const LOG_MAX   = 2000;
	private const ACK       = 'baza_helper_rd_alert_ack';

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'baza_helper_redirects';
	}

	/** A moment as the log stores it: the site's own time (`current_time( 'mysql' )`), as text. */
	private static function local_time( int $timestamp ): string {
		return wp_date( 'Y-m-d H:i:s', $timestamp );
	}

	/** The timestamp of a time the log stored in the site's own time. */
	private static function stamp( string $local ): int {
		return (int) strtotime( get_gmt_from_date( $local ) . ' UTC' );
	}

	public static function log_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'baza_helper_404';
	}

	/** @return array<string,mixed> */
	public static function defaults(): array {
		return array(
			'auto_slug'     => 1,
			'auto_term'     => 1,
			'ignore_slash'  => 1,
			'ignore_case'   => 1,
			'pass_query'    => 0,
			'log_404'       => 1,
			'log_days'      => 30,
			'log_agents'    => 1,
			'log_ip'        => 0,
			'alert_bots'    => 1,
			'alert_mail'    => 0,
			'ignore_paths'  => "/favicon.ico\n/apple-touch-icon.png\n/apple-touch-icon-precomposed.png\n/robots.txt\n.map\n/wp-content/cache/",
		);
	}

	/** @return array<string,mixed> */
	public static function settings(): array {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * @param mixed $input Posted values.
	 * @return array<string,mixed>
	 */
	public static function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$paths = array();
		foreach ( preg_split( '/\R/', (string) ( $input['ignore_paths'] ?? '' ) ) as $line ) {
			$line = trim( sanitize_text_field( $line ) );
			if ( '' !== $line ) {
				$paths[] = substr( $line, 0, 120 );
			}
		}
		return array(
			'auto_slug'    => empty( $input['auto_slug'] ) ? 0 : 1,
			'auto_term'    => empty( $input['auto_term'] ) ? 0 : 1,
			'ignore_slash' => empty( $input['ignore_slash'] ) ? 0 : 1,
			'ignore_case'  => empty( $input['ignore_case'] ) ? 0 : 1,
			'pass_query'   => empty( $input['pass_query'] ) ? 0 : 1,
			'log_404'      => empty( $input['log_404'] ) ? 0 : 1,
			'log_days'     => max( 1, min( 365, (int) ( $input['log_days'] ?? 30 ) ) ),
			'log_agents'   => empty( $input['log_agents'] ) ? 0 : 1,
			'log_ip'       => empty( $input['log_ip'] ) ? 0 : 1,
			'alert_bots'   => empty( $input['alert_bots'] ) ? 0 : 1,
			'alert_mail'   => empty( $input['alert_mail'] ) ? 0 : 1,
			'ignore_paths' => implode( "\n", array_slice( $paths, 0, 50 ) ),
		);
	}

	// ── Storage ──────────────────────────────────────────────────────────────

	/**
	 * The tables are really there: the version option alone is not proof (a site moved with a database copy that left the tables out, a
	 * restore, a manual drop). When they are missing the option is forgotten and the tables are made again, before anything asks them
	 * a question, so there is no "table doesn't exist" error on the screen or in the log. Checked once an hour at most.
	 */
	public static function ensure(): void {
		global $wpdb;
		// An update that changed the tables is carried out on the first request (not only when someone opens the admin).
		if ( get_option( self::DB_OPTION ) !== self::DB_VERSION ) {
			self::install();
		}
		if ( false !== get_transient( 'baza_helper_redirects_tables' ) ) {
			return;
		}
		foreach ( array( self::table(), self::log_table() ) as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A one-row check of our own table, cached by the transient above.
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) {
				delete_option( self::DB_OPTION );
				self::install();
				break;
			}
		}
		set_transient( 'baza_helper_redirects_tables', 1, HOUR_IN_SECONDS );
	}

	public static function install(): void {
		global $wpdb;
		if ( get_option( self::DB_OPTION ) === self::DB_VERSION ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$rules   = self::table();
		$log     = self::log_table();
		// Version 2: one row is an address and who asked for it. The old unique key (the address alone) goes first; dbDelta adds the new one.
		if ( '1' === get_option( self::DB_OPTION ) ) {
			$quiet = $wpdb->suppress_errors( true );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Our own table.
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i DROP INDEX url_hash', $log ) );
			$wpdb->suppress_errors( $quiet );
		}
		dbDelta(
			"CREATE TABLE {$rules} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				group_name varchar(60) NOT NULL DEFAULT '',
				source varchar(255) NOT NULL,
				match_type varchar(10) NOT NULL DEFAULT 'exact',
				target text NOT NULL,
				code smallint(5) unsigned NOT NULL DEFAULT 301,
				enabled tinyint(1) NOT NULL DEFAULT 1,
				hits bigint(20) unsigned NOT NULL DEFAULT 0,
				last_hit datetime DEFAULT NULL,
				created datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY source (source(191)),
				KEY lookup (match_type, enabled)
			) {$charset};"
		);
		dbDelta(
			"CREATE TABLE {$log} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				url_hash char(32) NOT NULL,
				url varchar(255) NOT NULL,
				hits bigint(20) unsigned NOT NULL DEFAULT 1,
				referrer varchar(255) NOT NULL DEFAULT '',
				agent varchar(16) NOT NULL DEFAULT '',
				agent_name varchar(60) NOT NULL DEFAULT '',
				verified tinyint(1) DEFAULT NULL,
				ip_hint varchar(45) NOT NULL DEFAULT '',
				first_seen datetime NOT NULL,
				last_seen datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY url_agent (url_hash, agent),
				KEY agent_seen (agent, last_seen),
				KEY last_seen (last_seen)
			) {$charset};"
		);
		update_option( self::DB_OPTION, self::DB_VERSION, false );
	}

	public static function boot(): void {
		add_action( 'init', array( self::class, 'ensure' ), 1 );
		add_action( 'admin_init', array( self::class, 'install' ) );
		add_action( 'template_redirect', array( self::class, 'handle' ), 1 );
		add_action( 'post_updated', array( self::class, 'slug_changed' ), 10, 3 );
		add_action( 'edit_terms', array( self::class, 'term_before' ), 10, 2 );
		add_action( 'edited_term', array( self::class, 'term_changed' ), 10, 3 );
		add_action( self::CRON, array( self::class, 'prune' ) );
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		}
		foreach ( array( 'save', 'list', 'delete', 'toggle', 'import', 'log_list', 'log_delete', 'log_clear', 'log_ack', 'bulk', 'audit' ) as $action ) {
			add_action( 'wp_ajax_baza_helper_redirects_' . $action, array( self::class, 'ajax_' . $action ) );
		}
		add_action( 'wp_ajax_baza_helper_redirects_settings', array( self::class, 'ajax_settings' ) );
		add_action( 'admin_post_baza_helper_redirects_export', array( self::class, 'export' ) );
		add_action( 'rest_api_init', array( self::class, 'rest_routes' ) );
	}

	// ── Read-only REST access to the 404 log ─────────────────────────────────

	/** GET /wp-json/baza-helper/v1/missing-urls (administrators; works with application passwords). */
	public static function rest_routes(): void {
		register_rest_route(
			'baza-helper/v1',
			'/missing-urls',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'rest_missing' ),
				// The same limit as the Redirects tool itself: a person kept out of it by the access list does not read its 404 log either.
				'permission_callback' => static fn() => \BazaHelper\Access::can_module( 'redirects' ),
				'args'                => array(
					'page'     => array( 'type' => 'integer', 'default' => 1, 'minimum' => 1, 'sanitize_callback' => 'absint' ),
					'per_page' => array( 'type' => 'integer', 'default' => 50, 'minimum' => 1, 'maximum' => 200, 'sanitize_callback' => 'absint' ),
					'min_hits' => array( 'type' => 'integer', 'default' => 1, 'minimum' => 1, 'sanitize_callback' => 'absint' ),
					'days'     => array( 'type' => 'integer', 'default' => 0, 'minimum' => 0, 'sanitize_callback' => 'absint' ),
					'type'     => array( 'type' => 'string', 'default' => '', 'enum' => array( '', 'human', 'search_engine', 'ai_crawler', 'seo_service', 'scanner', 'other' ), 'sanitize_callback' => 'sanitize_key' ),
				),
			)
		);
	}

	/** Visitor type of the public answer for one kind of the agent list. */
	private static function visitor_type( string $agent ): string {
		$kinds = Redirects\Agents::kinds();
		$group = isset( $kinds[ $agent ] ) ? (string) $kinds[ $agent ][1] : 'visitor';
		$map   = array(
			'visitor' => 'human',
			'google'  => 'search_engine',
			'search'  => 'search_engine',
			'ai'      => 'ai_crawler',
			'seo'     => 'seo_service',
			'probe'   => 'scanner',
		);
		return $map[ $group ] ?? 'other';
	}

	public static function rest_missing( \WP_REST_Request $request ): \WP_REST_Response {
		global $wpdb;
		$tbl   = self::log_table();
		$s     = self::settings();
		$where = 'hits >= %d';
		$vals  = array( max( 1, (int) $request['min_hits'] ) );
		if ( (int) $request['days'] > 0 ) {
			$where .= ' AND last_seen >= %s';
			$vals[] = self::local_time( time() - (int) $request['days'] * DAY_IN_SECONDS );
		}
		$type = (string) $request['type'];
		if ( '' !== $type ) {
			$keys = array();
			foreach ( array_keys( Redirects\Agents::kinds() ) as $key ) {
				if ( self::visitor_type( (string) $key ) === $type ) {
					$keys[] = (string) $key;
				}
			}
			if ( 'human' === $type ) {
				$keys[] = '';
			}
			$keys   = $keys ? $keys : array( '-' );
			$where .= ' AND agent IN (' . implode( ',', array_fill( 0, count( $keys ), '%s' ) ) . ')';
			$vals   = array_merge( $vals, $keys );
		}
		$per  = min( 200, max( 1, (int) $request['per_page'] ) );
		$page = max( 1, (int) $request['page'] );
		// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Our own tables.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$where}", array_merge( array( $tbl ), $vals ) ) );
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT url, hits, referrer, agent, agent_name, verified, first_seen, last_seen FROM %i WHERE {$where} ORDER BY hits DESC, last_seen DESC LIMIT %d OFFSET %d", array_merge( array( $tbl ), $vals, array( $per, ( $page - 1 ) * $per ) ) ), ARRAY_A );
		$exact = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT source, target, code, match_type FROM %i WHERE enabled = 1 AND match_type = 'exact' LIMIT 5000", self::table() ) ) as $rule ) {
			$exact[ (string) $rule->source ] = $rule;
		}
		// phpcs:enable
		$patterns = self::pattern_rules();
		$items    = array();
		foreach ( $rows as $row ) {
			$path  = (string) wp_parse_url( (string) $row['url'], PHP_URL_PATH );
			$hit   = self::route( '' !== $path ? $path : (string) $row['url'], $exact, $patterns, $s );
			$items[] = array(
				'url'           => (string) $row['url'],
				'hits'          => (int) $row['hits'],
				'first_seen'    => gmdate( 'c', self::stamp( (string) $row['first_seen'] ) ),
				'last_seen'     => gmdate( 'c', self::stamp( (string) $row['last_seen'] ) ),
				'referrer'      => (string) $row['referrer'],
				'visitor_type'  => self::visitor_type( (string) $row['agent'] ),
				'visitor'       => '' !== (string) $row['agent_name'] ? (string) $row['agent_name'] : Redirects\Agents::label( (string) $row['agent'] ),
				'verified'      => null === $row['verified'] ? null : (bool) $row['verified'],
				'redirect'      => $hit ? array( 'target' => (string) $hit[1], 'code' => (int) $hit[0]->code ) : null,
			);
		}
		$response = new \WP_REST_Response( array( 'total' => $total, 'page' => $page, 'per_page' => $per, 'items' => $items ) );
		$response->header( 'X-WP-Total', (string) $total );
		$response->header( 'X-WP-TotalPages', (string) (int) ceil( $total / $per ) );
		return $response;
	}

	// ── Matching ─────────────────────────────────────────────────────────────

	/** The requested address as "path" or "path?query", relative to the site's own path. */
	private static function request(): array {
		$uri  = \BazaHelper\Request::uri( '/' );
		$home = (string) wp_parse_url( home_url(), PHP_URL_PATH );
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$qs   = (string) wp_parse_url( $uri, PHP_URL_QUERY );
		if ( '' !== $home && 0 === strpos( $path, $home ) ) {
			$path = substr( $path, strlen( $home ) );
		}
		$path = '/' . ltrim( rawurldecode( $path ), '/' );
		return array( $path, $qs );
	}

	private static function normalize( string $path, array $s ): string {
		if ( $s['ignore_slash'] && '/' !== $path ) {
			$path = rtrim( $path, '/' );
		}
		return $s['ignore_case'] ? strtolower( $path ) : $path;
	}

	/** @return array<int,object> Enabled prefix and regex rules (kept in one transient-like option for speed). */
	private static function pattern_rules(): array {
		global $wpdb;
		$cache = wp_cache_get( 'patterns', 'baza_helper_redirects' );
		if ( false !== $cache ) {
			return $cache;
		}
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table; cached in the object cache below.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, source, match_type, target, code FROM %i WHERE enabled = 1 AND match_type <> 'exact' ORDER BY id ASC LIMIT 500", $table ) );
		wp_cache_set( 'patterns', $rows, 'baza_helper_redirects', 300 );
		return $rows;
	}

	public static function handle(): void {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		global $wpdb;
		$s              = self::settings();
		list( $path, $qs ) = self::request();
		$table          = self::table();
		$norm           = self::normalize( $path, $s );
		$with_query     = '' !== $qs ? $norm . '?' . $qs : '';

		$rule = null;
		// 1. Exact: the address as asked (with its query), then without the query.
		$candidates = array_unique( array_filter( array( $with_query, $norm, $path, $norm . '/' ) ) );
		if ( $candidates ) {
			$ph = implode( ',', array_fill( 0, count( $candidates ), '%s' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Indexed lookup in our own table.
			$rule = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE enabled = 1 AND match_type = 'exact' AND source IN ($ph) ORDER BY id ASC LIMIT 1", array_merge( array( $table ), array_values( $candidates ) ) ) );
		}
		$target = null;
		if ( $rule ) {
			$target = (string) $rule->target;
		} else {
			// 2. Prefix and regular expression rules.
			foreach ( self::pattern_rules() as $candidate ) {
				$source = (string) $candidate->source;
				if ( 'prefix' === $candidate->match_type ) {
					$prefix = self::normalize( $source, $s );
					if ( 0 === strpos( $norm, $prefix ) ) {
						$rule   = $candidate;
						$target = (string) $candidate->target;
						break;
					}
				} elseif ( 'regex' === $candidate->match_type ) {
					$pattern = '#' . str_replace( '#', '\#', $source ) . '#' . ( $s['ignore_case'] ? 'i' : '' );
					if ( @preg_match( $pattern, $path, $m ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A stored pattern may be invalid; that must not break the site.
						$rule   = $candidate;
						$target = (string) preg_replace_callback( '/\$(\d)/', static fn( $x ) => $m[ (int) $x[1] ] ?? '', (string) $candidate->target );
						// What the visitor typed in the address must not become the place he is sent to ("/go/https://evil.example" with the rule
						// "^/go/(.*)" and the target "$1"): unless the target of the rule itself starts with http(s)://, the result is only a path of this site.
						if ( ! preg_match( '#^https?://#i', (string) $candidate->target ) ) {
							$target = '/' . ltrim( (string) preg_replace( '#^[a-z][a-z0-9+.\-]*:/*#i', '', $target ), '/\\' );
						}
						break;
					}
				}
			}
		}

		if ( $rule ) {
			$code = (int) $rule->code;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Counting a hit in our own table.
			$wpdb->query( $wpdb->prepare( "UPDATE %i SET hits = hits + 1, last_hit = %s WHERE id = %d", $table, current_time( 'mysql' ), (int) $rule->id ) );
			if ( in_array( $code, array( 410, 451 ), true ) ) {
				status_header( $code );
				nocache_headers();
				$message = 410 === $code ? esc_html__( 'This page is gone.', 'baza-helper' ) : esc_html__( 'This page is not available for legal reasons.', 'baza-helper' );
				wp_die( $message, '', array( 'response' => $code ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped on the line above.
			}
			$url = self::resolve_target( $target, $s['pass_query'] ? $qs : '' );
			if ( '' !== $url && untrailingslashit( $url ) !== untrailingslashit( home_url( $path ) ) ) {
				// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Redirect targets are set by administrators and may point to other sites on purpose.
				wp_redirect( $url, $code, 'Baza Helper' );
				exit;
			}
			return;
		}

		// 3. Nothing matched: remember the 404.
		if ( $s['log_404'] && is_404() ) {
			self::log_404( $with_query ?: $path, $s );
		}
	}

	private static function resolve_target( string $target, string $query ): string {
		$target = trim( $target );
		if ( '' === $target ) {
			return '';
		}
		$url = preg_match( '#^https?://#i', $target ) ? $target : home_url( '/' . ltrim( $target, '/' ) );
		if ( '' !== $query && false === strpos( $url, '?' ) ) {
			$url .= '?' . $query;
		}
		return $url;
	}

	// ── The 404 log ──────────────────────────────────────────────────────────

	private static function ignored( string $url, array $s ): bool {
		foreach ( preg_split( '/\R/', (string) $s['ignore_paths'] ) as $needle ) {
			if ( '' !== $needle && false !== stripos( $url, $needle ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Remembers a missing address and who asked for it (the kind of visitor from the User-Agent, see Redirects\Agents). A named search engine
	 * is checked afterwards, once the page has been sent. A missing address that Google's ad bot or Googlebot asked for raises the alert of the
	 * admin bar (and, if wished, a message to the administrator).
	 */
	private static function log_404( string $url, array $s ): void {
		global $wpdb;
		if ( self::ignored( $url, $s ) ) {
			return;
		}
		$url   = substr( $url, 0, 255 );
		$ref   = isset( $_SERVER['HTTP_REFERER'] ) ? substr( esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ), 0, 255 ) : '';
		$now   = current_time( 'mysql' );
		$tbl   = self::log_table();
		$hash  = md5( strtolower( $url ) );
		$agent = array( 'key' => '', 'name' => '' );
		$ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$hint  = '';

		if ( ! empty( $s['log_agents'] ) ) {
			$ua    = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
			$agent = Redirects\Agents::identify( $ua, $url );
			$hint  = ! empty( $s['log_ip'] ) ? Redirects\Agents::anonymise( $ip ) : '';
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table.
		$changed = (int) $wpdb->query( $wpdb->prepare( "INSERT INTO %i (url_hash, url, hits, referrer, agent, agent_name, ip_hint, first_seen, last_seen) VALUES (%s, %s, 1, %s, %s, %s, %s, %s, %s) ON DUPLICATE KEY UPDATE hits = hits + 1, last_seen = VALUES(last_seen), agent_name = VALUES(agent_name), ip_hint = IF(VALUES(ip_hint) <> '', VALUES(ip_hint), ip_hint), referrer = IF(VALUES(referrer) <> '', VALUES(referrer), referrer)", $tbl, $hash, $url, $ref, $agent['key'], substr( $agent['name'], 0, 60 ), $hint, $now, $now ) );

		if ( '' === $agent['key'] ) {
			return;
		}

		if ( in_array( $agent['key'], Redirects\Agents::CRITICAL, true ) ) {
			delete_transient( 'baza_helper_rd_alerts' );

			// A new address (1 row inserted, not 2 for an update): the administrator may be told, once an hour for one address.
			if ( 1 === $changed && ! empty( $s['alert_mail'] ) && false === get_transient( 'baza_helper_rd_mail_' . $hash ) ) {
				set_transient( 'baza_helper_rd_mail_' . $hash, 1, HOUR_IN_SECONDS );
				self::alert_mail( $url, $agent['key'], $agent['name'] );
			}
		}

		// Is it really that crawler? A lookup of the network can take a moment, so it waits until the answer has gone to the visitor.
		if ( Redirects\Agents::checkable( $agent['key'] ) && '' !== $ip ) {
			add_action(
				'shutdown',
				static function () use ( $tbl, $hash, $agent, $ip ): void {
					if ( function_exists( 'fastcgi_finish_request' ) ) {
						fastcgi_finish_request();
					}
					$ok = Redirects\Agents::verify( $agent['key'], $ip );
					if ( null === $ok ) {
						return;
					}
					global $wpdb;
					// A genuine request keeps the row genuine: one that pretends cannot take it back.
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table.
					$wpdb->query( $wpdb->prepare( 'UPDATE %i SET verified = IF(verified = 1, 1, %d) WHERE url_hash = %s AND agent = %s', $tbl, $ok ? 1 : 0, $hash, $agent['key'] ) );
					delete_transient( 'baza_helper_rd_alerts' );
				}
			);
		}
	}

	private static function alert_mail( string $url, string $key, string $name ): void {
		$subject = sprintf(
			/* translators: 1: site name, 2: the crawler (Google Ads bot or Googlebot). */
			__( '[%1$s] %2$s found a missing page', 'baza-helper' ),
			wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			Redirects\Agents::label( $key )
		);
		$body = sprintf(
			/* translators: 1: the crawler, 2: its User-Agent word, 3: the address, 4: the screen address. */
			__( "%1\$s (%2\$s) asked for an address that does not exist on your site:\n\n%3\$s\n\nIf an ad or a search result points there, the ad can be disapproved (\"landing page does not work\") or the page dropped from search. Add a redirect or restore the page:\n%4\$s", 'baza-helper' ),
			Redirects\Agents::label( $key ),
			'' !== $name ? $name : $key,
			home_url( $url ),
			admin_url( 'admin.php?page=baza-helper&section=redirects' )
		);
		wp_mail( (string) get_option( 'admin_email' ), $subject, $body );
	}

	/**
	 * Missing addresses that Google's ad bot or Googlebot asked for in the last 7 days (not those that only pretended to be Google): the
	 * list behind the warning of the admin bar. Kept for two minutes.
	 *
	 * @return array<int,array{id:int,url:string,agent:string,hits:int,seen:string,verified:?int}>
	 */
	public static function bot_alerts(): array {
		$cached = get_transient( 'baza_helper_rd_alerts' );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		global $wpdb;
		$keys = Redirects\Agents::CRITICAL;
		// Only what is newer than the 7 days and than the moment the administrator marked the alert as seen.
		$since = max( self::local_time( time() - 7 * DAY_IN_SECONDS ), (string) get_option( self::ACK, '' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own small table.
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, url, agent, hits, last_seen, verified FROM %i WHERE agent IN (%s, %s) AND ( verified IS NULL OR verified = 1 ) AND last_seen > %s ORDER BY ( agent = %s ) DESC, last_seen DESC LIMIT 20', self::log_table(), $keys[0], $keys[1], $since, $keys[0] ), ARRAY_A );
		$out  = array();

		foreach ( $rows as $row ) {
			$out[] = array(
				'id'       => (int) $row['id'],
				'url'      => (string) $row['url'],
				'agent'    => (string) $row['agent'],
				'hits'     => (int) $row['hits'],
				'seen'     => (string) $row['last_seen'],
				'verified' => null === $row['verified'] ? null : (int) $row['verified'],
			);
		}

		set_transient( 'baza_helper_rd_alerts', $out, 2 * MINUTE_IN_SECONDS );

		return $out;
	}

	public static function prune(): void {
		global $wpdb;
		$days = (int) self::settings()['log_days'];
		$tbl  = self::log_table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table.
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE last_seen < %s", $tbl, self::local_time( time() - $days * DAY_IN_SECONDS ) ) );
		$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i", $tbl ) );
		if ( $count > self::LOG_MAX ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM %i ORDER BY last_seen ASC LIMIT %d", $tbl, $count - self::LOG_MAX ) );
		}
		// phpcs:enable
	}

	// ── A slug changed: keep the old address working ─────────────────────────

	public static function slug_changed( $post_id, $after, $before ): void {
		if ( ! self::settings()['auto_slug'] || ! $after instanceof \WP_Post || ! $before instanceof \WP_Post ) {
			return;
		}
		if ( 'publish' !== $before->post_status || 'publish' !== $after->post_status || ! is_post_type_viewable( $after->post_type ) ) {
			return;
		}
		if ( $before->post_name === $after->post_name && $before->post_parent === $after->post_parent ) {
			return;
		}
		$old = (string) wp_parse_url( get_permalink( $before ), PHP_URL_PATH );
		$new = (string) get_permalink( $after );
		if ( '' === $old || '/' === $old || untrailingslashit( $old ) === untrailingslashit( (string) wp_parse_url( $new, PHP_URL_PATH ) ) ) {
			return;
		}
		self::add(
			array(
				'source'     => $old,
				'target'     => $new,
				'code'       => 301,
				'match_type' => 'exact',
				'group_name' => 'auto',
			)
		);
	}

	// ── A category or term changed its slug or parent: its address (and its children's) moves ─────────

	/** @var array<string,string> Addresses (path) of the term and its children before the change, keyed "taxonomy:id". */
	private static array $term_before = array();

	public static function term_before( $term_id, $taxonomy ): void {
		$tax = get_taxonomy( (string) $taxonomy );
		if ( ! self::settings()['auto_term'] || ! $tax || empty( $tax->public ) ) {
			return;
		}
		$ids = array( (int) $term_id );
		if ( is_taxonomy_hierarchical( (string) $taxonomy ) ) {
			$children = get_term_children( (int) $term_id, (string) $taxonomy );
			$ids      = array_merge( $ids, is_wp_error( $children ) ? array() : array_map( 'intval', $children ) );
		}
		foreach ( $ids as $id ) {
			$link = get_term_link( $id, (string) $taxonomy );
			if ( ! is_wp_error( $link ) ) {
				self::$term_before[ $taxonomy . ':' . $id ] = (string) wp_parse_url( $link, PHP_URL_PATH );
			}
		}
	}

	public static function term_changed( $term_id, $tt_id, $taxonomy ): void {
		unset( $tt_id );
		$prefix = $taxonomy . ':';
		foreach ( self::$term_before as $key => $old ) {
			if ( 0 !== strpos( $key, $prefix ) ) {
				continue;
			}
			unset( self::$term_before[ $key ] );
			$link = get_term_link( (int) substr( $key, strlen( $prefix ) ), (string) $taxonomy );
			if ( is_wp_error( $link ) ) {
				continue;
			}
			$path = (string) wp_parse_url( $link, PHP_URL_PATH );
			if ( '' === $old || '/' === $old || untrailingslashit( $old ) === untrailingslashit( $path ) ) {
				continue;
			}
			self::add(
				array(
					'source'     => $old,
					'target'     => $link,
					'code'       => 301,
					'match_type' => 'exact',
					'group_name' => 'auto',
				)
			);
		}
	}

	// ── Rules ────────────────────────────────────────────────────────────────

	/**
	 * Validate and store one rule. Returns the id, or a WP_Error saying what is wrong.
	 *
	 * @param array<string,mixed> $data Rule fields.
	 * @return int|\WP_Error
	 */
	public static function add( array $data, int $id = 0 ) {
		global $wpdb;
		$s      = self::settings();
		$type   = (string) ( $data['match_type'] ?? 'exact' );
		$type   = in_array( $type, self::TYPES, true ) ? $type : 'exact';
		$code   = (int) ( $data['code'] ?? 301 );
		$code   = in_array( $code, self::CODES, true ) ? $code : 301;
		$source = trim( sanitize_text_field( (string) ( $data['source'] ?? '' ) ) );
		$target = trim( (string) ( $data['target'] ?? '' ) );
		if ( '' === $source ) {
			return new \WP_Error( 'source', __( 'Enter the address to redirect from.', 'baza-helper' ) );
		}
		if ( 'regex' === $type ) {
			if ( false === @preg_match( '#' . str_replace( '#', '\#', $source ) . '#', '' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Testing whether the pattern compiles.
				return new \WP_Error( 'regex', __( 'This regular expression is not valid.', 'baza-helper' ) );
			}
		} else {
			if ( preg_match( '#^https?://#i', $source ) ) {
				$source = (string) wp_parse_url( $source, PHP_URL_PATH ) . ( wp_parse_url( $source, PHP_URL_QUERY ) ? '?' . wp_parse_url( $source, PHP_URL_QUERY ) : '' );
			}
			$source = '/' . ltrim( $source, '/' );
			if ( 'exact' === $type ) {
				$source = self::normalize( $source, $s );
			}
		}
		if ( in_array( $code, array( 410, 451 ), true ) ) {
			$target = '';
		} else {
			$target = preg_match( '#^https?://#i', $target ) ? esc_url_raw( $target ) : ( '' === $target ? '' : '/' . ltrim( sanitize_text_field( $target ), '/' ) );
			if ( '' === $target ) {
				return new \WP_Error( 'target', __( 'Enter where the address should lead.', 'baza-helper' ) );
			}
		}
		if ( 'regex' !== $type && untrailingslashit( $source ) === untrailingslashit( $target ) ) {
			return new \WP_Error( 'loop', __( 'The address and the target are the same: that would loop.', 'baza-helper' ) );
		}
		$row = array(
			'group_name' => substr( sanitize_text_field( (string) ( $data['group_name'] ?? '' ) ), 0, 60 ),
			'source'     => substr( $source, 0, 255 ),
			'match_type' => $type,
			'target'     => $target,
			'code'       => $code,
			'enabled'    => isset( $data['enabled'] ) ? ( empty( $data['enabled'] ) ? 0 : 1 ) : 1,
		);
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table.
		$table = self::table();
		if ( $id ) {
			$wpdb->update( $table, $row, array( 'id' => $id ) );
		} else {
			if ( 'exact' === $type ) {
				$dupe = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE match_type = 'exact' AND source = %s LIMIT 1", $table, $row['source'] ) );
				if ( $dupe ) {
					$wpdb->update( $table, $row, array( 'id' => $dupe ) );
					wp_cache_delete( 'patterns', 'baza_helper_redirects' );
					return $dupe;
				}
			}
			$row['created'] = current_time( 'mysql' );
			$wpdb->insert( $table, $row );
			$id = (int) $wpdb->insert_id;
		}
		// phpcs:enable
		wp_cache_delete( 'patterns', 'baza_helper_redirects' );
		return $id;
	}

	/** @return array{items:array<int,array<string,mixed>>,total:int} */
	public static function query( array $args ): array {
		global $wpdb;
		$table = self::table();
		$where = array( '1=1' );
		$vals  = array();
		if ( ! empty( $args['search'] ) ) {
			$like    = '%' . $wpdb->esc_like( (string) $args['search'] ) . '%';
			$where[] = '(source LIKE %s OR target LIKE %s)';
			array_push( $vals, $like, $like );
		}
		if ( ! empty( $args['code'] ) ) {
			$where[] = 'code = %d';
			$vals[]  = (int) $args['code'];
		}
		if ( ! empty( $args['type'] ) && in_array( $args['type'], self::TYPES, true ) ) {
			$where[] = 'match_type = %s';
			$vals[]  = $args['type'];
		}
		if ( ! empty( $args['group'] ) ) {
			$where[] = 'group_name = %s';
			$vals[]  = (string) $args['group'];
		}
		if ( isset( $args['status'] ) && in_array( $args['status'], array( 'on', 'off' ), true ) ) {
			$where[] = 'enabled = %d';
			$vals[]  = 'on' === $args['status'] ? 1 : 0;
		}
		$page = max( 1, (int) ( $args['page'] ?? 1 ) );
		$per  = 25;
		$sql  = implode( ' AND ', $where );
		// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Our own table; the WHERE text is assembled from fixed fragments above.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$sql}", array_merge( array( $table ), $vals ) ) );
		$q     = "SELECT * FROM %i WHERE {$sql} ORDER BY id DESC LIMIT %d OFFSET %d";
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( $q, array_merge( array( $table ), $vals, array( $per, ( $page - 1 ) * $per ) ) ), ARRAY_A );
		// phpcs:enable
		return array(
			'items' => $rows,
			'total' => $total,
		);
	}

	/** @return array<int,string> Distinct group names. */
	public static function groups(): array {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table.
		return array_values( array_filter( array_map( 'strval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT group_name FROM %i ORDER BY group_name ASC LIMIT 50", $table ) ) ) ) );
	}

	/** @return array{rules:int,hits:int,missing:int} */
	public static function counts(): array {
		global $wpdb;
		$t = self::table();
		$l = self::log_table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own tables.
		$a = (array) $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS n, COALESCE(SUM(hits),0) AS h FROM %i", $t ), ARRAY_A );
		$m = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i", $l ) );
		// phpcs:enable
		return array(
			'rules'   => (int) ( $a['n'] ?? 0 ),
			'hits'    => (int) ( $a['h'] ?? 0 ),
			'missing' => $m,
		);
	}

	// ── Ajax ─────────────────────────────────────────────────────────────────

	private static function authorize(): void {
		if ( ! \BazaHelper\Access::can() ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'baza-helper' ) ), 403 );
		}
		check_ajax_referer( 'baza_helper_settings_save', 'nonce' );
	}

	private static function post( string $key ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in self::authorize().
		return isset( $_POST[ $key ] ) ? sanitize_textarea_field( wp_unslash( $_POST[ $key ] ) ) : '';
	}

	public static function ajax_settings(): void {
		self::authorize();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Sanitized by self::sanitize(); nonce verified in self::authorize().
		update_option( self::OPTION, self::sanitize( \BazaHelper\Request::post_array( 'baza_helper_redirects' ) ), true );
		wp_send_json_success( array( 'message' => __( 'Settings saved.', 'baza-helper' ) ) );
	}

	public static function ajax_save(): void {
		self::authorize();
		$id     = (int) self::post( 'id' );
		$result = self::add(
			array(
				'source'     => self::post( 'source' ),
				'target'     => self::post( 'target' ),
				'code'       => self::post( 'code' ),
				'match_type' => self::post( 'match_type' ),
				'group_name' => self::post( 'group_name' ),
				'enabled'    => '0' === self::post( 'enabled' ) ? 0 : 1,
			),
			$id
		);
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success(
			array(
				'message' => __( 'Redirect saved.', 'baza-helper' ),
				'id'      => $result,
			)
		);
	}

	public static function ajax_list(): void {
		self::authorize();
		$data = self::query(
			array(
				'search' => self::post( 'search' ),
				'code'   => self::post( 'code' ),
				'type'   => self::post( 'type' ),
				'group'  => self::post( 'group' ),
				'status' => self::post( 'status' ),
				'page'   => self::post( 'page' ),
			)
		);
		foreach ( $data['items'] as &$row ) {
			$hit                = $row['last_hit'] ? self::stamp( (string) $row['last_hit'] ) : 0;
			$row['last_hit']    = $hit ? \BazaHelper\Time::smart( $hit ) : '';
			$row['last_hit_at'] = $hit ? \BazaHelper\Time::full( $hit ) : '';
		}
		unset( $row );
		wp_send_json_success(
			$data + array(
				'pages'  => (int) max( 1, ceil( $data['total'] / 25 ) ),
				'counts' => self::counts(),
			)
		);
	}

	public static function ajax_delete(): void {
		self::authorize();
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table.
		$wpdb->delete( self::table(), array( 'id' => (int) self::post( 'id' ) ) );
		wp_cache_delete( 'patterns', 'baza_helper_redirects' );
		wp_send_json_success( array( 'message' => __( 'Redirect deleted.', 'baza-helper' ) ) );
	}

	public static function ajax_toggle(): void {
		self::authorize();
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table.
		$wpdb->update( self::table(), array( 'enabled' => '1' === self::post( 'enabled' ) ? 1 : 0 ), array( 'id' => (int) self::post( 'id' ) ) );
		wp_cache_delete( 'patterns', 'baza_helper_redirects' );
		wp_send_json_success( array( 'message' => __( 'Saved.', 'baza-helper' ) ) );
	}

	/** Apply one action to several rules at once. */
	public static function ajax_bulk(): void {
		self::authorize();
		global $wpdb;
		$ids = array_filter( array_map( 'absint', explode( ',', self::post( 'ids' ) ) ) );
		if ( ! $ids ) {
			wp_send_json_error( array( 'message' => __( 'Select at least one redirect.', 'baza-helper' ) ) );
		}
		$ph    = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$table = self::table();
		$do    = self::post( 'do' );
		// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Our own table; the placeholders are generated above.
		if ( 'delete' === $do ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE id IN ($ph)", array_merge( array( $table ), $ids ) ) );
		} elseif ( in_array( $do, array( 'enable', 'disable' ), true ) ) {
			$wpdb->query( $wpdb->prepare( "UPDATE %i SET enabled = %d WHERE id IN ($ph)", array_merge( array( $table, 'enable' === $do ? 1 : 0 ), $ids ) ) );
		}
		// phpcs:enable
		wp_cache_delete( 'patterns', 'baza_helper_redirects' );
		wp_send_json_success( array( 'message' => __( 'Done.', 'baza-helper' ) ) );
	}

	public static function ajax_log_list(): void {
		self::authorize();
		global $wpdb;
		$tbl   = self::log_table();
		$min   = max( 1, (int) self::post( 'min' ) );
		$days  = (int) self::post( 'days' );
		$where = 'hits >= %d';
		$vals  = array( $min );
		if ( $days > 0 ) {
			$where .= ' AND last_seen >= %s';
			$vals[] = self::local_time( time() - $days * DAY_IN_SECONDS );
		}
		$who = sanitize_key( self::post( 'who' ) );
		if ( '' !== $who && isset( Redirects\Agents::groups()[ $who ] ) ) {
			$keys   = Redirects\Agents::keys_of( $who );
			$where .= ' AND agent IN (' . implode( ',', array_fill( 0, count( $keys ), '%s' ) ) . ')';
			$vals   = array_merge( $vals, $keys );
		}
		$page = max( 1, (int) self::post( 'page' ) );
		$per  = 25;
		// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Our own table.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$where}", array_merge( array( $tbl ), $vals ) ) );
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, url, hits, referrer, last_seen, agent, agent_name, verified FROM %i WHERE {$where} ORDER BY hits DESC, last_seen DESC LIMIT %d OFFSET %d", array_merge( array( $tbl ), $vals, array( $per, ( $page - 1 ) * $per ) ) ), ARRAY_A );
		// phpcs:enable
		foreach ( $rows as &$row ) {
			$seen                = self::stamp( (string) $row['last_seen'] );
			$row['last_seen']    = \BazaHelper\Time::smart( $seen );
			$row['last_seen_at'] = \BazaHelper\Time::full( $seen );
			$row['who']          = Redirects\Agents::badge( (string) $row['agent'], (string) $row['agent_name'], null === $row['verified'] ? null : (int) $row['verified'] );
			unset( $row['agent_name'], $row['verified'] );
		}
		unset( $row );
		wp_send_json_success(
			array(
				'items'   => $rows,
				'total'   => $total,
				'per'     => $per,
				'summary' => self::who_summary( $days ),
				'alerts'  => self::alert_rows(),
			)
		);
	}

	/**
	 * Who asked for missing addresses in the period: the kinds with the number of requests and addresses, the busiest first.
	 *
	 * @return array<int,array{key:string,hits:int,urls:int,label:string,who:string}>
	 */
	private static function who_summary( int $days ): array {
		global $wpdb;
		$since = self::local_time( time() - ( $days > 0 ? $days : 30 ) * DAY_IN_SECONDS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own small table.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT agent, SUM(hits) AS hits, COUNT(*) AS urls FROM %i WHERE agent <> '' AND last_seen >= %s GROUP BY agent ORDER BY hits DESC LIMIT 12", self::log_table(), $since ), ARRAY_A );
		$out  = array();

		foreach ( $rows as $row ) {
			$out[] = array(
				'key'   => (string) $row['agent'],
				'hits'  => (int) $row['hits'],
				'urls'  => (int) $row['urls'],
				'label' => Redirects\Agents::label( (string) $row['agent'] ),
				'who'   => Redirects\Agents::badge( (string) $row['agent'] ),
			);
		}

		return $out;
	}

	/** The alerts for the screen: address, who, how often, when. @return array<int,array<string,mixed>> */
	private static function alert_rows(): array {
		$out = array();

		foreach ( self::bot_alerts() as $alert ) {
			$seen  = self::stamp( (string) $alert['seen'] );
			$out[] = array(
				'id'   => $alert['id'],
				'url'  => $alert['url'],
				'hits' => $alert['hits'],
				'when' => \BazaHelper\Time::smart( $seen ),
				'who'  => Redirects\Agents::badge( $alert['agent'], '', $alert['verified'] ),
			);
		}

		return $out;
	}

	/** The alert is marked as seen: it comes back only for a missing address that Google asks for after this moment. */
	public static function ajax_log_ack(): void {
		self::authorize();
		update_option( self::ACK, current_time( 'mysql' ), false );
		delete_transient( 'baza_helper_rd_alerts' );
		wp_send_json_success( array( 'message' => __( 'The warning is hidden until Google finds another missing page.', 'baza-helper' ) ) );
	}

	public static function ajax_log_delete(): void {
		self::authorize();
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table.
		$wpdb->delete( self::log_table(), array( 'id' => (int) self::post( 'id' ) ) );
		delete_transient( 'baza_helper_rd_alerts' );
		wp_send_json_success( array( 'message' => __( 'Removed from the list.', 'baza-helper' ) ) );
	}

	public static function ajax_log_clear(): void {
		self::authorize();
		global $wpdb;
		$tbl = self::log_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table.
		$wpdb->query( $wpdb->prepare( "TRUNCATE TABLE %i", $tbl ) );
		delete_transient( 'baza_helper_rd_alerts' );
		delete_option( self::ACK );
		wp_send_json_success( array( 'message' => __( 'The 404 list is empty.', 'baza-helper' ) ) );
	}

	// ── Audit: duplicates, chains, loops, rules that never fire ──────────────

	/** Where the rules send a path: the winning rule (exact first, then prefix and regex in id order), or null. */
	private static function route( string $path, array $exact, array $patterns, array $s ): ?array {
		$norm = self::normalize( $path, $s );
		$rule = $exact[ $norm ] ?? ( $exact[ $path ] ?? null );
		if ( $rule ) {
			return array( $rule, (string) $rule->target );
		}
		foreach ( $patterns as $candidate ) {
			$source = (string) $candidate->source;
			if ( 'prefix' === $candidate->match_type ) {
				if ( 0 === strpos( $norm, self::normalize( $source, $s ) ) ) {
					return array( $candidate, (string) $candidate->target );
				}
			} else {
				$pattern = '#' . str_replace( '#', '\#', $source ) . '#' . ( $s['ignore_case'] ? 'i' : '' );
				if ( @preg_match( $pattern, $path, $m ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A stored pattern may be invalid.
					return array( $candidate, (string) preg_replace_callback( '/\$(\d)/', static fn( $x ) => $m[ (int) $x[1] ] ?? '', (string) $candidate->target ) );
				}
			}
		}
		return null;
	}

	/** The path of a target on this site ('' for another site or no target). */
	private static function own_path( string $target ): string {
		$target = trim( $target );
		if ( '' === $target ) {
			return '';
		}
		if ( preg_match( '#^https?://#i', $target ) ) {
			$host = strtolower( (string) wp_parse_url( $target, PHP_URL_HOST ) );
			if ( $host !== strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
				return '';
			}
			$query  = (string) wp_parse_url( $target, PHP_URL_QUERY );
			$target = (string) wp_parse_url( $target, PHP_URL_PATH ) . ( '' !== $query ? '?' . $query : '' );
		}
		return '/' . ltrim( $target, '/' );
	}

	/**
	 * Looks through every rule for what goes wrong in practice: the same address twice, A to B to C chains (every visitor and
	 * crawler pays one extra request per hop), loops, and prefix rules that an earlier prefix rule always catches first.
	 *
	 * @return array<int,array{type:string,message:string,ids:array<int,int>}>
	 */
	public static function audit(): array {
		global $wpdb;
		$s     = self::settings();
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Our own table.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, source, match_type, target, code, enabled FROM %i ORDER BY id ASC LIMIT 5000', $table ) );
		$out  = array();

		// 1. The same source and match type twice (a disabled copy still gets in the way when it is switched on).
		$seen = array();
		foreach ( $rows as $row ) {
			$key = $row->match_type . '|' . ( 'exact' === $row->match_type ? self::normalize( (string) $row->source, $s ) : (string) $row->source );
			$seen[ $key ][] = $row;
		}
		foreach ( $seen as $group ) {
			if ( count( $group ) > 1 ) {
				$out[] = array(
					'type'    => 'duplicate',
					'message' => sprintf( /* translators: 1: address, 2: rule numbers. */ __( 'The address %1$s has %3$d rules (#%2$s). Only the first enabled one works; delete the others.', 'baza-helper' ), (string) $group[0]->source, implode( ', #', wp_list_pluck( $group, 'id' ) ), count( $group ) ),
					'ids'     => array_map( 'intval', wp_list_pluck( $group, 'id' ) ),
				);
			}
		}

		// 2. Chains and loops: follow each enabled rule's target through the other rules, as a visitor would be sent.
		$exact    = array();
		$patterns = array();
		foreach ( $rows as $row ) {
			if ( ! $row->enabled ) {
				continue;
			}
			if ( 'exact' === $row->match_type ) {
				$exact[ self::normalize( (string) $row->source, $s ) ] = $exact[ self::normalize( (string) $row->source, $s ) ] ?? $row;
			} else {
				$patterns[] = $row;
			}
		}
		$reported = array();
		foreach ( $rows as $row ) {
			if ( ! $row->enabled || 'regex' === $row->match_type || in_array( (int) $row->code, array( 410, 451 ), true ) ) {
				continue;
			}
			$trail = array( (string) $row->source );
			$ids   = array( (int) $row->id );
			$next  = self::own_path( (string) $row->target );
			$loop  = false;
			for ( $hop = 0; $hop < 10 && '' !== $next; $hop++ ) {
				if ( in_array( self::normalize( $next, $s ), array_map( static fn( $p ) => self::normalize( $p, $s ), $trail ), true ) ) {
					$loop = true;
					break;
				}
				$route = self::route( $next, $exact, $patterns, $s );
				if ( ! $route || in_array( (int) $route[0]->code, array( 410, 451 ), true ) ) {
					break;
				}
				$trail[] = $next;
				$ids[]   = (int) $route[0]->id;
				$next    = self::own_path( $route[1] );
			}
			if ( count( $trail ) < 2 && ! $loop ) {
				continue;
			}
			$key = $loop ? 'loop|' . implode( ',', array_unique( $ids ) ) : 'chain|' . $trail[0];
			sort( $ids );
			if ( $loop ) {
				$key = 'loop|' . implode( ',', array_unique( $ids ) );
			}
			if ( isset( $reported[ $key ] ) ) {
				continue;
			}
			$reported[ $key ] = true;
			$out[]            = array(
				'type'    => $loop ? 'loop' : 'chain',
				'message' => $loop
					? sprintf( /* translators: %s: addresses joined by arrows. */ __( 'Redirect loop: %s. The browser gives up with "too many redirects".', 'baza-helper' ), implode( ' > ', array_merge( $trail, array( $next ) ) ) )
					: sprintf( /* translators: 1: addresses joined by arrows, 2: final address. */ __( 'Chain: %1$s. Point the first rule straight at %2$s: every hop is one more request for visitors and search engines.', 'baza-helper' ), implode( ' > ', array_merge( $trail, array( $next ?: (string) $trail[ count( $trail ) - 1 ] ) ) ), '' !== $next ? $next : (string) $trail[ count( $trail ) - 1 ] ),
				'ids'     => array_values( array_unique( $ids ) ),
			);
		}

		// 3. A prefix rule that an earlier enabled prefix rule always catches first never fires.
		$prefixes = array_values( array_filter( $patterns, static fn( $r ) => 'prefix' === $r->match_type ) );
		foreach ( $prefixes as $i => $later ) {
			for ( $j = 0; $j < $i; $j++ ) {
				$earlier = $prefixes[ $j ];
				if ( 0 === strpos( self::normalize( (string) $later->source, $s ), self::normalize( (string) $earlier->source, $s ) ) ) {
					$out[] = array(
						'type'    => 'shadowed',
						'message' => sprintf( /* translators: 1: rule number, 2: address, 3: earlier rule number, 4: earlier address. */ __( 'Rule #%1$d (%2$s) never fires: rule #%3$d (%4$s) matches the same addresses first.', 'baza-helper' ), (int) $later->id, (string) $later->source, (int) $earlier->id, (string) $earlier->source ),
						'ids'     => array( (int) $later->id, (int) $earlier->id ),
					);
					break;
				}
			}
		}
		return $out;
	}

	public static function ajax_audit(): void {
		self::authorize();
		$findings = self::audit();
		wp_send_json_success(
			array(
				'findings' => $findings,
				'message'  => $findings
					? sprintf( /* translators: %d: number of problems. */ _n( '%d problem found.', '%d problems found.', count( $findings ), 'baza-helper' ), count( $findings ) )
					: __( 'No duplicates, chains or loops found.', 'baza-helper' ),
			)
		);
	}

	// ── Import and export ────────────────────────────────────────────────────

	/** Rules from CSV (source,target,code,type,enabled,group) or JSON (this tool's, or the Redirection plugin's export). */
	public static function ajax_import(): void {
		self::authorize();
		$text = trim( \BazaHelper\Request::post_text( 'data' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Parsed below and every field is sanitized in self::add(); nonce verified in self::authorize().
		if ( '' === $text || strlen( $text ) > 2000000 ) {
			wp_send_json_error( array( 'message' => __( 'Nothing to import.', 'baza-helper' ) ) );
		}
		$rows = array();
		if ( '[' === $text[0] || '{' === $text[0] ) {
			$json = json_decode( $text, true );
			$list = is_array( $json ) && isset( $json['redirects'] ) ? $json['redirects'] : ( is_array( $json ) ? $json : array() );
			foreach ( (array) $list as $r ) {
				if ( ! is_array( $r ) ) {
					continue;
				}
				// This tool: source/target. The Redirection plugin: url + action_data.url + action_code + match_type.
				$rows[] = array(
					'source'     => $r['source'] ?? ( $r['url'] ?? '' ),
					'target'     => $r['target'] ?? ( is_array( $r['action_data'] ?? null ) ? ( $r['action_data']['url'] ?? '' ) : ( $r['action_data'] ?? '' ) ),
					'code'       => $r['code'] ?? ( $r['action_code'] ?? 301 ),
					'match_type' => ! empty( $r['regex'] ) ? 'regex' : ( $r['match_type'] ?? 'exact' ),
					'group_name' => $r['group_name'] ?? '',
					'enabled'    => $r['enabled'] ?? ( isset( $r['status'] ) ? ( 'enabled' === $r['status'] ? 1 : 0 ) : 1 ),
				);
			}
		} else {
			foreach ( preg_split( '/\R/', $text ) as $line ) {
				$cols = str_getcsv( $line );
				if ( count( $cols ) < 2 || in_array( strtolower( trim( $cols[0] ) ), array( 'source', 'from', 'url' ), true ) ) {
					continue;
				}
				$rows[] = array(
					'source'     => $cols[0],
					'target'     => $cols[1],
					'code'       => $cols[2] ?? 301,
					'match_type' => $cols[3] ?? 'exact',
					'enabled'    => $cols[4] ?? 1,
					'group_name' => $cols[5] ?? '',
				);
			}
		}
		$ok     = 0;
		$failed = 0;
		foreach ( array_slice( $rows, 0, 5000 ) as $row ) {
			is_wp_error( self::add( $row ) ) ? ++$failed : ++$ok;
		}
		wp_send_json_success(
			array(
				/* translators: 1: imported, 2: skipped. */
				'message' => sprintf( __( 'Imported %1$d redirects, skipped %2$d.', 'baza-helper' ), $ok, $failed ),
			)
		);
	}

	public static function export(): void {
		if ( ! \BazaHelper\Access::can() ) {
			wp_die( esc_html__( 'Access denied.', 'baza-helper' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'baza_helper_redirects_export' );
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT source, target, code, match_type, enabled, group_name FROM %i ORDER BY id ASC", $table ), ARRAY_A );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified by check_admin_referer() above.
		$json = isset( $_GET['format'] ) && 'json' === sanitize_key( wp_unslash( $_GET['format'] ) );
		nocache_headers();
		header( 'Content-Type: ' . ( $json ? 'application/json' : 'text/csv' ) . '; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="redirects-' . gmdate( 'Ymd' ) . ( $json ? '.json"' : '.csv"' ) );
		if ( $json ) {
			echo wp_json_encode( array( 'redirects' => $rows ), JSON_PRETTY_PRINT | JSON_HEX_TAG | JSON_HEX_AMP ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON download.
		} else {
			$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streaming a download.
			fputcsv( $out, array( 'source', 'target', 'code', 'type', 'enabled', 'group' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputcsv -- Streaming a download.
			foreach ( $rows as $r ) {
				fputcsv( $out, array( $r['source'], $r['target'], $r['code'], $r['match_type'], $r['enabled'], $r['group_name'] ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputcsv -- Streaming a download.
			}
			fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Streaming a download.
		}
		exit;
	}
}

add_action( 'plugins_loaded', array( Redirects::class, 'boot' ), 5 );
