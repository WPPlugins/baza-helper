<?php
/**
 * Site diagnostics: what is scheduled, what loads on every request and what PHP has been saying.
 *
 * Read-only, except the explicit "Clear log" button of the log card.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class SiteDiagnostics {

	/** Autoloaded options bigger than this in total slow every request down. */
	public const AUTOLOAD_WARN_BYTES = 819200;

	/**
	 * Scheduled WP-Cron events, soonest first.
	 *
	 * @return array{events:array<int,array<string,mixed>>,overdue:int,disabled:bool,total:int}
	 */
	public static function cron(): array {
		$events = array();
		$now    = time();
		$list   = _get_cron_array();
		$list   = is_array( $list ) ? $list : array();
		$schedules = wp_get_schedules();

		foreach ( $list as $timestamp => $hooks ) {
			foreach ( (array) $hooks as $hook => $items ) {
				foreach ( (array) $items as $item ) {
					$events[] = array(
						'hook'       => (string) $hook,
						'time'       => (int) $timestamp,
						'overdue'    => (int) $timestamp < $now - 300,
						'repeat_key' => ! empty( $item['schedule'] ) ? sanitize_key( (string) $item['schedule'] ) : 'once',
						'recurrence' => ! empty( $item['schedule'] ) ? ( $schedules[ $item['schedule'] ]['display'] ?? (string) $item['schedule'] ) : __( 'Once', 'baza-helper' ),
					);
				}
			}
		}

		$own_overdue = 0;
		$keys        = array();
		$duplicates  = 0;
		foreach ( self::own_events() as $event ) {
			if ( $event[0] < $now - 300 ) {
				++$own_overdue;
			}
			$key = self::event_key( $event[1], $event[2] );
			if ( isset( $keys[ $key ] ) ) {
				++$duplicates;
			}
			$keys[ $key ] = true;
		}
		// The oldest overdue task: how long WP-Cron has not run.
		$oldest = 0;
		foreach ( $events as $event ) {
			if ( $event['overdue'] && ( 0 === $oldest || $event['time'] < $oldest ) ) {
				$oldest = $event['time'];
			}
		}
		$overdue = count( array_filter( $events, static fn( $e ) => $e['overdue'] ) );
		// The admin bar shows the same number from a short cache: whoever looks at the real list refreshes it.
		set_transient( 'baza_helper_bar_cron', $overdue, 5 * MINUTE_IN_SECONDS );
		return array(
			'events'      => array_slice( $events, 0, 60 ),
			'total'       => count( $events ),
			'overdue'     => $overdue,
			'disabled'    => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
			'own_overdue' => $own_overdue,
			'duplicates'  => $duplicates,
			'oldest'      => $oldest,
		);
	}

	/**
	 * Options loaded on every request, biggest first.
	 *
	 * @return array{total:int,count:int,top:array<int,array{name:string,size:int}>}
	 */
	public static function autoload(): array {
		global $wpdb;

		$on   = array( 'yes', 'on', 'auto-on', 'auto' );
		$ph   = implode( ',', array_fill( 0, count( $on ), '%s' ) );
		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT option_name, LENGTH(option_value) AS size FROM {$wpdb->options} WHERE autoload IN ($ph) ORDER BY size DESC LIMIT 50", $on ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		$sum = $wpdb->get_row(
			$wpdb->prepare( "SELECT COUNT(*) AS n, COALESCE(SUM(LENGTH(option_value)),0) AS total FROM {$wpdb->options} WHERE autoload IN ($ph)", $on ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		// phpcs:enable

		$top = array();
		foreach ( (array) $rows as $row ) {
			$top[] = array(
				'name' => (string) $row['option_name'],
				'size' => (int) $row['size'],
			);
		}

		return array(
			'total' => (int) ( $sum['total'] ?? 0 ),
			'count' => (int) ( $sum['n'] ?? 0 ),
			'top'   => $top,
		);
	}

	/** The file PHP and WordPress write errors to ('' when none is set): WP_DEBUG_LOG, or php.ini's error_log. */
	private static function log_path(): string {
		if ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
			return is_string( WP_DEBUG_LOG ) ? WP_DEBUG_LOG : baza_helper_content_dir() . '/debug.log';
		}
		return (string) ini_get( 'error_log' );
	}

	/** Empties the log file (the file stays, so the writer keeps its permissions). */
	public static function clear_log(): bool {
		$path = self::log_path();
		if ( '' === $path || ! is_file( $path ) || is_link( $path ) || ! wp_is_writable( $path ) ) {
			return false;
		}
		$handle = fopen( $path, 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Truncating a local log file.
		if ( ! $handle ) {
			return false;
		}
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Truncating a local log file.
		return true;
	}

	/** The tasks of Baza Helper in the cron list: [ timestamp, hook, args ]. @return array<int,array{0:int,1:string,2:array}> */
	private static function own_events(): array {
		$out = array();
		foreach ( (array) _get_cron_array() as $timestamp => $hooks ) {
			foreach ( (array) $hooks as $hook => $items ) {
				if ( 0 !== strpos( (string) $hook, 'baza_helper' ) ) {
					continue;
				}
				foreach ( (array) $items as $item ) {
					$out[] = array( (int) $timestamp, (string) $hook, (array) ( $item['args'] ?? array() ) );
				}
			}
		}
		return $out;
	}

	/** One task's identity for finding duplicates: the hook and its first argument without a ?ver= part. */
	private static function event_key( string $hook, array $args ): string {
		return $hook . '|' . ( isset( $args[0] ) && is_string( $args[0] ) ? strtok( $args[0], '?' ) : wp_json_encode( $args ) );
	}

	/** Ajax: "Run overdue tasks now" - the due tasks of Baza Helper run here and now, instead of waiting for WP-Cron (at most 20, 25 seconds). */
	public static function ajax_cron_run(): void {
		delete_transient( 'baza_helper_bar_cron' ); // The admin bar keeps its count for 5 minutes: it must not show the old number after this.
		if ( ! Access::can() ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'baza-helper' ) ), 403 );
		}
		check_ajax_referer( 'baza_helper_settings_save', 'nonce' );
		$started = time();
		$done    = 0;
		$left    = 0;
		foreach ( self::own_events() as $event ) {
			if ( $event[0] > time() ) {
				continue;
			}
			if ( $done >= 20 || time() - $started > 25 ) {
				++$left;
				continue;
			}
			wp_unschedule_event( $event[0], $event[1], $event[2] );
			try {
				do_action_ref_array( $event[1], $event[2] ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Runs a due scheduled event by the hook name it was scheduled with.
			} catch ( \Throwable $error ) {
				unset( $error ); // One task that fails does not stop the others; it is gone from the list and the log has its error.
			}
			++$done;
		}
		wp_send_json_success(
			array(
				/* translators: 1: tasks run, 2: tasks still due. */
				'message' => sprintf( __( '%1$d tasks were run, %2$d are still due: press the button again.', 'baza-helper' ), $done, $left ),
			)
		);
	}

	/**
	 * Ajax: "Remove duplicate tasks" - of the tasks of Baza Helper that are the same (hook and file, whatever the ?ver=) only the newest stays.
	 * The cron list is read once, cleaned in memory and written once: hundreds of single removals each rewrote the whole list and could time out.
	 */
	public static function ajax_cron_dedupe(): void {
		delete_transient( 'baza_helper_bar_cron' ); // The admin bar keeps its count for 5 minutes: it must not show the old number after this.
		if ( ! Access::can() ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'baza-helper' ) ), 403 );
		}
		check_ajax_referer( 'baza_helper_settings_save', 'nonce' );
		if ( function_exists( 'wp_raise_memory_limit' ) ) {
			wp_raise_memory_limit( 'admin' );
		}
		$crons = _get_cron_array();
		if ( ! is_array( $crons ) ) {
			wp_send_json_error( array( 'message' => __( 'The list of scheduled tasks could not be read.', 'baza-helper' ) ) );
		}
		$events = array();
		foreach ( $crons as $timestamp => $hooks ) {
			if ( ! is_array( $hooks ) ) {
				continue;
			}
			foreach ( $hooks as $hook => $items ) {
				if ( 0 !== strpos( (string) $hook, 'baza_helper' ) || ! is_array( $items ) ) {
					continue;
				}
				foreach ( $items as $sig => $item ) {
					$events[] = array( (int) $timestamp, (string) $hook, (string) $sig, (array) ( $item['args'] ?? array() ) );
				}
			}
		}
		usort( $events, static fn( $a, $b ) => $b[0] <=> $a[0] );
		$seen    = array();
		$removed = 0;
		foreach ( $events as $event ) {
			$key = self::event_key( $event[1], $event[3] );
			if ( ! isset( $seen[ $key ] ) ) {
				$seen[ $key ] = true;
				continue;
			}
			unset( $crons[ $event[0] ][ $event[1] ][ $event[2] ] );
			if ( empty( $crons[ $event[0] ][ $event[1] ] ) ) {
				unset( $crons[ $event[0] ][ $event[1] ] );
			}
			if ( empty( $crons[ $event[0] ] ) ) {
				unset( $crons[ $event[0] ] );
			}
			++$removed;
		}
		if ( $removed ) {
			$saved = _set_cron_array( $crons, true );
			if ( is_wp_error( $saved ) || false === $saved ) {
				wp_send_json_error( array( 'message' => __( 'The list of scheduled tasks could not be saved. The duplicates are still there.', 'baza-helper' ) ) );
			}
		}
		wp_send_json_success(
			array(
				/* translators: %d: tasks removed. */
				'message' => sprintf( _n( '%d duplicate task was removed.', '%d duplicate tasks were removed.', $removed, 'baza-helper' ), $removed ),
			)
		);
	}

	/**
	 * Ajax: "Remove the overdue tasks" - the one-time tasks of Baza Helper that are already due are dropped without running (read once, written once).
	 * Repeating tasks stay: removing one would stop it for good. What a dropped task did (image CSS, for one) is queued again when a visitor needs it.
	 */
	public static function ajax_cron_clear(): void {
		delete_transient( 'baza_helper_bar_cron' ); // The admin bar keeps its count for 5 minutes: it must not show the old number after this.
		if ( ! Access::can() ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'baza-helper' ) ), 403 );
		}
		check_ajax_referer( 'baza_helper_settings_save', 'nonce' );
		if ( function_exists( 'wp_raise_memory_limit' ) ) {
			wp_raise_memory_limit( 'admin' );
		}
		$crons = _get_cron_array();
		if ( ! is_array( $crons ) ) {
			wp_send_json_error( array( 'message' => __( 'The list of scheduled tasks could not be read.', 'baza-helper' ) ) );
		}
		$removed = 0;
		$now     = time();
		foreach ( $crons as $timestamp => $hooks ) {
			if ( ! is_array( $hooks ) || (int) $timestamp > $now ) {
				continue;
			}
			foreach ( $hooks as $hook => $items ) {
				if ( 0 !== strpos( (string) $hook, 'baza_helper' ) || ! is_array( $items ) ) {
					continue;
				}
				foreach ( $items as $sig => $item ) {
					if ( ! empty( $item['schedule'] ) ) {
						continue;
					}
					unset( $crons[ $timestamp ][ $hook ][ $sig ] );
					++$removed;
				}
				if ( empty( $crons[ $timestamp ][ $hook ] ) ) {
					unset( $crons[ $timestamp ][ $hook ] );
				}
			}
			if ( empty( $crons[ $timestamp ] ) ) {
				unset( $crons[ $timestamp ] );
			}
		}
		if ( $removed ) {
			$saved = _set_cron_array( $crons, true );
			if ( is_wp_error( $saved ) || false === $saved ) {
				wp_send_json_error( array( 'message' => __( 'The list of scheduled tasks could not be saved. The overdue tasks are still there.', 'baza-helper' ) ) );
			}
		}
		wp_send_json_success(
			array(
				/* translators: %d: tasks removed. */
				'message' => sprintf( _n( '%d overdue task was removed.', '%d overdue tasks were removed.', $removed, 'baza-helper' ), $removed ),
			)
		);
	}

	/** Ajax: the "Clear log" button. */
	public static function ajax_clear_log(): void {
		if ( ! Access::can() ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'baza-helper' ) ), 403 );
		}
		check_ajax_referer( 'baza_helper_settings_save', 'nonce' );
		if ( ! self::clear_log() ) {
			wp_send_json_error( array( 'message' => __( 'The log could not be cleared: the file is missing or PHP cannot write to it.', 'baza-helper' ) ) );
		}
		wp_send_json_success( array( 'message' => __( 'The log is cleared.', 'baza-helper' ) ) );
	}

	/**
	 * The tail of the PHP / WordPress debug log, grouped by message.
	 *
	 * @return array{path:string,exists:bool,readable:bool,logging:bool,size:int,groups:array<int,array<string,mixed>>}
	 */
	public static function log(): array {
		$logging = defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG;
		$path    = self::log_path();

		$out = array(
			'path'     => $path,
			'exists'   => false,
			'readable' => false,
			'logging'  => $logging,
			'size'     => 0,
			'groups'   => array(),
		);
		if ( '' === $path || ! is_file( $path ) ) {
			return $out;
		}
		$out['exists']   = true;
		$out['size']     = (int) filesize( $path );
		$out['readable'] = is_readable( $path );
		if ( ! $out['readable'] || 0 === $out['size'] ) {
			return $out;
		}

		$handle = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Reading a local log file.
		if ( ! $handle ) {
			return $out;
		}
		$chunk = 131072;
		if ( $out['size'] > $chunk ) {
			fseek( $handle, -$chunk, SEEK_END );
		}
		$text = (string) fread( $handle, $chunk ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Reading a local log file.
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Reading a local log file.

		$groups = array();
		foreach ( preg_split( '/\r?\n/', $text ) as $line ) {
			if ( ! preg_match( '/^\[([^\]]+)\]\s+(PHP\s+)?(Fatal error|Parse error|Warning|Notice|Deprecated|Strict Standards|Error|WordPress database error)?:?\s*(.*)$/i', $line, $m ) ) {
				continue;
			}
			$level   = '' !== $m[3] ? ucfirst( strtolower( $m[3] ) ) : 'Log';
			$message = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $m[4] ) ) );
			$message = preg_replace( '/ on line \d+$/', '', $message );
			if ( '' === $message ) {
				continue;
			}
			// What changes from one line to the next without being a different error - a timestamp, a request or
			// order id, a long number - is left out of the key, so the same failure counts as one group.
			$same = preg_replace( '/\d{6,}/', '#', $message );
			$key  = md5( $level . $same );
			if ( ! isset( $groups[ $key ] ) ) {
				$groups[ $key ] = array(
					'level'   => $level,
					'message' => mb_substr( $message, 0, 260 ),
					'count'   => 0,
					'last'    => $m[1],
				);
			}
			++$groups[ $key ]['count'];
			$groups[ $key ]['last'] = $m[1];
		}
		$groups = array_values( $groups );
		usort( $groups, static fn( $a, $b ) => $b['count'] <=> $a['count'] );

		$out['groups'] = array_slice( $groups, 0, 25 );
		return $out;
	}

	/**
	 * The plain facts about this server and install.
	 *
	 * @return array<string,string>
	 */
	public static function environment(): array {
		global $wp_version, $wpdb;

		$plugins = (array) get_option( 'active_plugins', array() );
		$rules   = get_option( 'rewrite_rules' );

		return array(
			__( 'WordPress', 'baza-helper' )         => (string) $wp_version,
			__( 'PHP', 'baza-helper' )               => PHP_VERSION,
			__( 'Database', 'baza-helper' )          => (string) $wpdb->db_version(),
			__( 'Memory limit', 'baza-helper' )      => (string) ini_get( 'memory_limit' ),
			__( 'Max execution time', 'baza-helper' ) => (string) ini_get( 'max_execution_time' ) . ' s',
			__( 'Upload limit', 'baza-helper' )      => size_format( wp_max_upload_size() ),
			__( 'Active plugins', 'baza-helper' )    => (string) count( $plugins ),
			__( 'Rewrite rules', 'baza-helper' )     => is_array( $rules ) ? (string) count( $rules ) : __( 'not built yet', 'baza-helper' ),
			__( 'Object cache', 'baza-helper' )      => wp_using_ext_object_cache() ? __( 'external', 'baza-helper' ) : __( 'none (per request)', 'baza-helper' ),
			__( 'Environment type', 'baza-helper' )  => function_exists( 'wp_get_environment_type' ) ? wp_get_environment_type() : 'production',
			__( 'WP_DEBUG', 'baza-helper' )          => defined( 'WP_DEBUG' ) && WP_DEBUG ? __( 'on', 'baza-helper' ) : __( 'off', 'baza-helper' ),
			__( 'WP-Cron', 'baza-helper' )           => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ? __( 'disabled (needs a server cron)', 'baza-helper' ) : __( 'on', 'baza-helper' ),
		);
	}
}

add_action( 'wp_ajax_baza_helper_clear_log', array( SiteDiagnostics::class, 'ajax_clear_log' ) );
add_action( 'wp_ajax_baza_helper_cron_run', array( SiteDiagnostics::class, 'ajax_cron_run' ) );
add_action( 'wp_ajax_baza_helper_cron_dedupe', array( SiteDiagnostics::class, 'ajax_cron_dedupe' ) );
add_action( 'wp_ajax_baza_helper_cron_clear', array( SiteDiagnostics::class, 'ajax_cron_clear' ) );
