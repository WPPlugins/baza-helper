<?php
/**
 * The translation queue: jobs wait here and are done one by one, by WP-Cron in the background or by the
 * browser asking for the next one while the owner watches.
 *
 * @package BazaHelper
 */

namespace BazaHelper\Translate;

defined( 'ABSPATH' ) || exit;

final class Queue {

	public const OPTION = 'baza_helper_translate_queue';
	public const HOOK   = 'baza_helper_translate_tick';
	private const LOCK  = 'baza_helper_translate_lock';
	private const KEEP  = 200;

	public static function boot(): void {
		add_action( self::HOOK, array( self::class, 'tick' ) );
	}

	/** @return array<int,array<string,mixed>> */
	public static function all(): array {
		$list = get_option( self::OPTION, array() );
		return is_array( $list ) ? array_values( $list ) : array();
	}

	/** @param array<int,array<string,mixed>> $list */
	private static function put( array $list ): void {
		update_option( self::OPTION, array_slice( array_values( $list ), -self::KEEP ), false );
	}

	/**
	 * Add jobs: every object into every language, skipping what is already waiting.
	 *
	 * @param array<int,array{kind:string,id:int,taxonomy?:string}> $objects Posts and terms.
	 * @param string[]                                               $langs   Target languages.
	 * @return int Jobs added.
	 */
	public static function add( array $objects, array $langs ): int {
		$list  = self::all();
		$added = 0;
		foreach ( $objects as $object ) {
			foreach ( $langs as $to ) {
				$dupe = false;
				foreach ( $list as $job ) {
					if ( 'waiting' === $job['status'] && $job['kind'] === $object['kind'] && (int) $job['object'] === (int) $object['id'] && $job['to'] === $to ) {
						$dupe = true;
						break;
					}
				}
				if ( $dupe ) {
					continue;
				}
				$list[] = array(
					'id'       => wp_generate_password( 8, false ),
					'kind'     => $object['kind'],
					'object'   => (int) $object['id'],
					'taxonomy' => (string) ( $object['taxonomy'] ?? '' ),
					'to'       => $to,
					'status'   => 'waiting',
					'message'  => '',
					'result'   => 0,
					'label'    => self::label( $object ),
					'time'     => time(),
				);
				++$added;
			}
		}
		self::put( $list );
		if ( $added && Settings::get()['cron'] ) {
			self::schedule( 5 );
		}
		return $added;
	}

	/** @param array{kind:string,id:int,taxonomy?:string} $object */
	private static function label( array $object ): string {
		if ( 'term' === $object['kind'] ) {
			$term = get_term( (int) $object['id'], (string) ( $object['taxonomy'] ?? '' ) );
			return $term && ! is_wp_error( $term ) ? (string) $term->name : '#' . $object['id'];
		}
		$title = get_the_title( (int) $object['id'] );
		return '' !== $title ? $title : '#' . $object['id'];
	}

	public static function schedule( int $in = 60 ): void {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( time() + $in, self::HOOK );
		}
	}

	public static function waiting(): int {
		return count( array_filter( self::all(), static fn( $job ) => 'waiting' === $job['status'] ) );
	}

	/** Do the next waiting job. @return array<string,mixed>|null The job as it ended, null when none was waiting. */
	public static function process_one(): ?array {
		if ( get_transient( self::LOCK ) ) {
			return null;
		}
		$list = self::all();
		foreach ( $list as $i => $job ) {
			// A job left "running" by a request that died is put back in line.
			if ( 'running' === $job['status'] && time() - (int) $job['time'] > 300 ) {
				$list[ $i ]['status'] = 'waiting';
				$job['status']        = 'waiting';
			}
			if ( 'waiting' !== $job['status'] ) {
				continue;
			}
			set_transient( self::LOCK, 1, 120 );
			$list[ $i ]['status'] = 'running';
			self::put( $list );
			// A long page takes a long while: the host must not cut it off half way.
			if ( function_exists( 'set_time_limit' ) ) {
				@set_time_limit( 110 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,Squiz.PHP.DiscouragedFunctions.Discouraged -- Not every host allows it.
			}
			$result = 'term' === $job['kind'] ? Content::translate_term( (int) $job['object'], (string) $job['taxonomy'], (string) $job['to'] ) : Content::translate_post( (int) $job['object'], (string) $job['to'] );
			$list   = self::all();
			foreach ( $list as $j => $again ) {
				if ( $again['id'] === $job['id'] ) {
					$i = $j;
					break;
				}
			}
			if ( is_wp_error( $result ) ) {
				$list[ $i ]['status']  = 'error';
				$list[ $i ]['message'] = $result->get_error_message();
			} else {
				$list[ $i ]['status'] = 'done';
				$list[ $i ]['result'] = (int) $result['id'];
			}
			$list[ $i ]['time'] = time();
			self::put( $list );
			delete_transient( self::LOCK );
			return $list[ $i ];
		}
		return null;
	}

	/** WP-Cron: work for a while, then hand over to the next run if there is more. */
	public static function tick(): void {
		if ( ! Settings::get()['cron'] ) {
			return;
		}
		$until = time() + 45;
		while ( time() < $until && self::process_one() ) {
			continue;
		}
		if ( self::waiting() ) {
			self::schedule( 30 );
		}
	}

	public static function clear( bool $all = false ): void {
		self::put( $all ? array() : array_filter( self::all(), static fn( $job ) => in_array( $job['status'], array( 'waiting', 'running' ), true ) ) );
		if ( $all ) {
			wp_clear_scheduled_hook( self::HOOK );
		}
	}

	/** Put the failed jobs back in line. */
	public static function retry(): int {
		$list = self::all();
		$n    = 0;
		foreach ( $list as $i => $job ) {
			if ( 'error' === $job['status'] ) {
				$list[ $i ]['status']  = 'waiting';
				$list[ $i ]['message'] = '';
				++$n;
			}
		}
		self::put( $list );
		if ( $n && Settings::get()['cron'] ) {
			self::schedule( 5 );
		}
		return $n;
	}
}
