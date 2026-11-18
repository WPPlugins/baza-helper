<?php
/**
 * Data and storage: what the plugin keeps in the database, how much, for how long, and a way to clear it.
 *
 * Every store that can grow registers itself as a source (the filter `baza_helper_storage_sources`): a title, how to count it, how to clear it, the
 * settings that bound it (a keep-for period, a limit) and the clean-up that applies them. The tab "Data & storage" draws one card per source, the daily
 * event `baza_helper_storage_cleanup` runs the clean-ups, and the settings live in one option. A tool that is not in a build (the Pro tools in the
 * directory build) never registers, so nothing about it shows.
 *
 * A source is: title, text, fields (setting key => label, default, min, max, help), stats (callable: count and bytes), clear (callable( $limit ):
 * deleted and left), cleanup (callable: applies the period), clear_label, confirm; or `readonly` with a `note` and a `link` (a store with its own screen).
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class Storage {

	public const OPTION = 'baza_helper_storage';
	public const CRON   = 'baza_helper_storage_cleanup';

	/** Seconds a clean-up run may work (a store with millions of rows is cleared over several days, or by the Clear button, in steps). */
	private const BUDGET = 15;

	public static function boot(): void {
		add_action( self::CRON, array( self::class, 'cleanup' ) );
		add_action( 'init', array( self::class, 'schedule' ) );
		add_action( 'wp_ajax_baza_helper_storage_save', array( self::class, 'ajax_save' ) );
		add_action( 'wp_ajax_baza_helper_storage_stats', array( self::class, 'ajax_stats' ) );
		add_action( 'wp_ajax_baza_helper_storage_clear', array( self::class, 'ajax_clear' ) );
	}

	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		}
	}

	// ── The sources ─────────────────────────────────────────────────────────

	/** @return array<string,array<string,mixed>> */
	public static function sources(): array {
		$sources = array();

		if ( class_exists( '\BazaHelper\Entries' ) ) {
			$sources['entries'] = self::entries_source();
		}

		if ( class_exists( '\BazaHelper\Redirects' ) ) {
			$sources['missing'] = self::missing_source();
		}

		/**
		 * Adds a store to Data and storage.
		 *
		 * @param array<string,array<string,mixed>> $sources Key => source (see the top of this file).
		 */
		$sources = (array) apply_filters( 'baza_helper_storage_sources', $sources ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Our own prefix, longer.

		return array_filter( $sources, 'is_array' );
	}


	/** The leads of the forms: they have their own screen and their own period. */
	private static function entries_source(): array {
		$days = (int) Entries::settings()['keep_days'];

		return array(
			'title'    => __( 'Form entries', 'baza-helper' ),
			'text'     => __( 'The messages your forms sent. They are yours to read and answer, so they are not cleared here.', 'baza-helper' ),
			'readonly' => true,
			'stats'    => static function (): array {
				return self::entries_stats( false );
			},
			'note'     => $days > 0
				/* translators: %d: number of days. */
				? sprintf( _n( 'Kept for %d day.', 'Kept for %d days.', $days, 'baza-helper' ), $days )
				: __( 'Kept for ever (set a period on the entries screen).', 'baza-helper' ),
			'link'     => Entries::url(),
		);
	}

	/** The log of addresses that were not found. */
	private static function missing_source(): array {
		global $wpdb;

		return array(
			'title'    => __( 'Missing pages (404)', 'baza-helper' ),
			'text'     => __( 'The addresses visitors and bots asked for and did not find. It keeps the latest 2000 and clears itself.', 'baza-helper' ),
			'readonly' => true,
			'stats'    => static function () use ( $wpdb ): array {
				return self::table_stats( $wpdb->prefix . 'baza_404' );
			},
			'note'     => __( 'The latest 2000 rows.', 'baza-helper' ),
		);
	}

	// ── Settings ────────────────────────────────────────────────────────────

	/** @return array<string,int> Every setting of every source, with its default. */
	public static function settings(): array {
		$saved = (array) get_option( self::OPTION, array() );
		$out   = array();

		foreach ( self::sources() as $source ) {
			foreach ( (array) ( $source['fields'] ?? array() ) as $key => $field ) {
				$out[ $key ] = array_key_exists( $key, $saved ) ? self::clamp( $saved[ $key ], $field ) : (int) $field['default'];
			}
		}

		return $out;
	}

	/** One setting, with the default the caller knows (used where the source itself may not be registered). */
	public static function get( string $key, int $default ): int {
		$saved = (array) get_option( self::OPTION, array() );

		return array_key_exists( $key, $saved ) ? max( 0, (int) $saved[ $key ] ) : $default;
	}

	/** @param array<string,mixed> $field Its rules. */
	private static function clamp( $value, array $field ): int {
		return max( (int) $field['min'], min( (int) $field['max'], (int) $value ) );
	}

	/**
	 * @param array<string,mixed> $input Posted settings.
	 * @return array<string,int>
	 */
	public static function sanitize( array $input ): array {
		$out = (array) get_option( self::OPTION, array() );

		foreach ( self::sources() as $source ) {
			foreach ( (array) ( $source['fields'] ?? array() ) as $key => $field ) {
				if ( array_key_exists( $key, $input ) ) {
					$out[ $key ] = self::clamp( $input[ $key ], $field );
				}
			}
		}

		return array_map( 'intval', $out );
	}

	// ── Counting ────────────────────────────────────────────────────────────

	/**
	 * How many entries and how many bytes. Goal clicks are the entries Baza Helper itself made (plugin "Baza Helper"); the leads are all the others.
	 *
	 * @return array{count:int,bytes:int}
	 */
	public static function entries_stats( bool $goals ): array {
		global $wpdb;

		$filter = $goals ? 'EXISTS' : 'NOT EXISTS';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- A read of the plugin's own entries; the only interpolation is a fixed keyword.
		$count = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i p WHERE p.post_type = %s AND {$filter} ( SELECT 1 FROM %i pm WHERE pm.post_id = p.ID AND pm.meta_key = '_baza_helper_plugin' AND pm.meta_value = 'Baza Helper' )",
				$wpdb->posts,
				Entries::POST_TYPE,
				$wpdb->postmeta
			)
		);
		$bytes = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COALESCE( SUM( LENGTH( p.post_content ) ), 0 ) FROM %i p WHERE p.post_type = %s AND {$filter} ( SELECT 1 FROM %i pm WHERE pm.post_id = p.ID AND pm.meta_key = '_baza_helper_plugin' AND pm.meta_value = 'Baza Helper' )",
				$wpdb->posts,
				Entries::POST_TYPE,
				$wpdb->postmeta
			)
		);
		// phpcs:enable

		return array(
			'count' => $count,
			'bytes' => $bytes + 120 * $count,
		);
	}

	/**
	 * How many records and how many bytes a post type holds, with the meta they carry (the recordings and the journal keep their data there).
	 *
	 * @param string   $type      Post type.
	 * @param string   $meta_key  Only the posts that have this meta key ('' for all).
	 * @param string[] $meta_in   With its value among these.
	 * @return array{count:int,bytes:int}
	 */
	public static function post_stats( string $type, string $meta_key = '', array $meta_in = array() ): array {
		global $wpdb;

		list( $where, $args ) = self::post_where( $type, $meta_key, $meta_in, 0 );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- A read of the plugin's own records; the WHERE is built from placeholders.
		$own   = array_merge( array( $wpdb->posts ), $args );
		$joined = array_merge( array( $wpdb->posts, $wpdb->postmeta ), $args );
		$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i p WHERE {$where}", $own ) );
		$text  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE( SUM( LENGTH( p.post_content ) ), 0 ) FROM %i p WHERE {$where}", $own ) );
		$meta  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE( SUM( LENGTH( m.meta_value ) ), 0 ) FROM %i p INNER JOIN %i m ON m.post_id = p.ID WHERE {$where}", $joined ) );
		// phpcs:enable

		return array(
			'count' => $count,
			'bytes' => $text + $meta,
		);
	}

	/**
	 * The WHERE of a set of posts, with its values: the type, optionally a meta key with its values, optionally only those made before a time.
	 *
	 * @param string[] $meta_in Values the meta key may have.
	 * @return array{0:string,1:array<int,mixed>}
	 */
	private static function post_where( string $type, string $meta_key, array $meta_in, int $before ): array {
		global $wpdb;

		$where = 'p.post_type = %s';
		$args  = array( $type );

		if ( '' !== $meta_key ) {
			$marks  = implode( ',', array_fill( 0, max( 1, count( $meta_in ) ), '%s' ) );
			$where .= " AND EXISTS ( SELECT 1 FROM %i sm WHERE sm.post_id = p.ID AND sm.meta_key = %s AND sm.meta_value IN ( {$marks} ) )";
			$args[] = $wpdb->postmeta;
			$args[] = $meta_key;
			$args   = array_merge( $args, $meta_in ? array_values( $meta_in ) : array( '' ) );
		}

		if ( $before > 0 ) {
			$where .= ' AND p.post_date_gmt < %s';
			$args[] = gmdate( 'Y-m-d H:i:s', $before );
		}

		return array( $where, $args );
	}

	/** @return array{count:int,bytes:int} The rows and size of a table of the plugin (the engine's own estimate: it is cheap on a big table). */
	public static function table_stats( string $table ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A read of the engine's own table list.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT TABLE_ROWS AS n, DATA_LENGTH + INDEX_LENGTH AS bytes FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $table ), ARRAY_A );

		return array(
			'count' => (int) ( $row['n'] ?? 0 ),
			'bytes' => (int) ( $row['bytes'] ?? 0 ),
		);
	}

	// ── Deleting ────────────────────────────────────────────────────────────

	/** @return int[] */
	private static function entry_ids( bool $goals, int $before, int $limit ): array {
		global $wpdb;

		$filter = $goals ? 'EXISTS' : 'NOT EXISTS';
		$date   = $before > 0 ? ' AND p.post_date_gmt < %s' : '';
		$args   = array( $wpdb->posts, Entries::POST_TYPE, $wpdb->postmeta );

		if ( $before > 0 ) {
			$args[] = gmdate( 'Y-m-d H:i:s', $before );
		}

		$args[] = max( 1, $limit );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The plugin's own entries; the only interpolation is a fixed keyword and a fixed clause.
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM %i p WHERE p.post_type = %s AND {$filter} ( SELECT 1 FROM %i pm WHERE pm.post_id = p.ID AND pm.meta_key = '_baza_helper_plugin' AND pm.meta_value = 'Baza Helper' ){$date} ORDER BY p.ID ASC LIMIT %d", $args ) );

		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Deletes up to `$limit` entries (goal clicks or leads), oldest first.
	 *
	 * @return array{deleted:int,left:int}
	 */
	public static function delete_entries( bool $goals, int $before, int $limit ): array {
		$deleted = 0;

		foreach ( self::entry_ids( $goals, $before, $limit ) as $id ) {
			if ( wp_delete_post( $id, true ) ) {
				++$deleted;
			}
		}

		return array(
			'deleted' => $deleted,
			'left'    => self::entries_stats( $goals )['count'],
		);
	}

	/** Deletes entries made before a time until the time `$until` (a unix time) is reached. */
	public static function delete_entries_until( bool $goals, int $before, int $until ): void {
		do {
			$step = self::delete_entries( $goals, $before, 300 );
		} while ( $step['deleted'] > 0 && time() < $until );
	}

	/**
	 * Deletes up to `$limit` posts of a set (see post_stats()), oldest first, optionally only those made before a time.
	 *
	 * @param string[] $meta_in Values the meta key may have.
	 * @return array{deleted:int,left:int}
	 */
	public static function delete_posts( string $type, int $limit, string $meta_key = '', array $meta_in = array(), int $before = 0 ): array {
		global $wpdb;

		list( $where, $args ) = self::post_where( $type, $meta_key, $meta_in, $before );
		$values = array_merge( array( $wpdb->posts ), $args, array( max( 1, $limit ) ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The plugin's own records; the WHERE is built from placeholders.
		$ids     = $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM %i p WHERE {$where} ORDER BY p.ID ASC LIMIT %d", $values ) );
		$deleted = 0;

		foreach ( (array) $ids as $id ) {
			if ( wp_delete_post( (int) $id, true ) ) {
				++$deleted;
			}
		}

		return array(
			'deleted' => $deleted,
			'left'    => self::post_stats( $type, $meta_key, $meta_in )['count'],
		);
	}

	/** Deletes the posts of a set made before a time, until the time `$until` is reached. @param string[] $meta_in Values the meta key may have. */
	public static function delete_posts_until( string $type, int $before, int $until, string $meta_key = '', array $meta_in = array() ): void {
		do {
			$step = self::delete_posts( $type, 300, $meta_key, $meta_in, $before );
		} while ( $step['deleted'] > 0 && time() < $until );
	}

	// ── The daily clean-up ──────────────────────────────────────────────────

	public static function cleanup(): void {
		$until = time() + self::BUDGET;

		foreach ( self::sources() as $source ) {
			if ( ! empty( $source['cleanup'] ) && is_callable( $source['cleanup'] ) && time() < $until ) {
				call_user_func( $source['cleanup'], $until );
			}
		}
	}

	// ── Ajax ────────────────────────────────────────────────────────────────

	private static function guard(): void {
		if ( ! Access::can() ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'baza-helper' ) ), 403 );
		}

		check_ajax_referer( 'baza_helper_settings_save', 'nonce' );
	}

	public static function ajax_save(): void {
		self::guard();
		update_option( self::OPTION, self::sanitize( \BazaHelper\Request::post_array( 'baza_helper_storage' ) ), false );
		wp_send_json_success( array( 'message' => __( 'Settings saved.', 'baza-helper' ) ) );
	}

	/** The count and size of every source (asked for when the tab is shown: they are queries over the biggest tables of the site). */
	public static function ajax_stats(): void {
		self::guard();

		$out = array();

		foreach ( self::sources() as $key => $source ) {
			if ( is_callable( $source['stats'] ?? null ) ) {
				$out[ $key ] = call_user_func( $source['stats'] );
			}
		}

		wp_send_json_success( array( 'stats' => $out ) );
	}

	/** One step of "Clear": a batch is deleted and the rest is counted, the script asks again until nothing is left. */
	public static function ajax_clear(): void {
		self::guard();

		$key     = isset( $_POST['store'] ) ? sanitize_key( wp_unslash( $_POST['store'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in guard().
		$sources = self::sources();
		$source  = $sources[ $key ] ?? null;

		if ( ! $source || ! empty( $source['readonly'] ) || ! is_callable( $source['clear'] ?? null ) ) {
			wp_send_json_error( array( 'message' => __( 'This data cannot be cleared here.', 'baza-helper' ) ), 400 );
		}

		$step = (array) call_user_func( $source['clear'], 300 );
		$stats = is_callable( $source['stats'] ?? null ) ? (array) call_user_func( $source['stats'] ) : array();

		wp_send_json_success(
			array(
				'deleted' => (int) ( $step['deleted'] ?? 0 ),
				'left'    => (int) ( $step['left'] ?? 0 ),
				'stats'   => $stats,
			)
		);
	}
}

Storage::boot();
