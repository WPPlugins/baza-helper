<?php
/**
 * Builds a backup archive (a plain .zip) in small steps: the database as SQL files, the chosen parts of
 * wp-content, and a manifest that describes where it came from.
 *
 * @package BazaHelper
 */

namespace BazaHelper\Backup;

defined( 'ABSPATH' ) || exit;

final class Exporter {

	private const ROWS_PER_INSERT = 100;
	private const FILES_PER_BATCH = 150;

	/**
	 * A new export job.
	 *
	 * @param array<string,mixed> $scope db (bool) and parts (list of wp-content folders).
	 * @return array{state:array<string,mixed>,token:string}
	 */
	public static function create( array $scope, string $label = '' ): array {
		$parts = array_values( array_intersect( (array) ( $scope['parts'] ?? array() ), Store::parts() ) );
		$job   = Store::create(
			'export',
			array(
				'scope'   => array(
					'db'    => ! empty( $scope['db'] ),
					'parts' => $parts,
				),
				'label'   => sanitize_file_name( $label ),
				'archive' => '',
			)
		);
		return $job;
	}

	/**
	 * Do as much of the job as fits in the time given; the state is saved either way.
	 *
	 * @param array<string,mixed> $s        Job state.
	 * @param float               $deadline microtime() to stop at.
	 * @return array<string,mixed> The state.
	 */
	public static function step( array $s, float $deadline ): array {
		try {
			while ( ! $s['done'] && microtime( true ) < $deadline ) {
				switch ( $s['phase'] ) {
					case 'init':
						$s = self::init( $s );
						break;
					case 'db':
						$s = self::db( $s, $deadline );
						break;
					case 'scan':
						$s = self::scan( $s, $deadline );
						break;
					case 'zip':
						$s = self::zip( $s, $deadline );
						break;
					case 'finish':
						$s = self::finish( $s );
						break;
					default:
						$s['done'] = true;
				}
			}
		} catch ( \Throwable $e ) {
			$s['error'] = $e->getMessage();
			$s['done']  = true;
		}
		Store::save( $s );
		return $s;
	}

	/** @param array<string,mixed> $s State. */
	private static function init( array $s ): array {
		global $wpdb;

		$dir = Store::job_dir( $s['id'] );
		wp_mkdir_p( $dir . '/db' );

		$s['tables'] = array();
		if ( $s['scope']['db'] ) {
			$like = $wpdb->esc_like( $wpdb->prefix ) . '%';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Listing our own tables for the export.
			$s['tables'] = array_values( array_map( 'strval', (array) $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $like ) ) ) );
		}
		$s['t']        = 0;
		$s['last']     = null;
		$s['off']      = 0;
		$s['rows']     = 0;
		$s['queue']    = array();
		foreach ( $s['scope']['parts'] as $part ) {
			if ( is_dir( baza_helper_content_dir() . '/' . $part ) ) {
				$s['queue'][] = $part;
			}
		}
		$s['files']    = 0;
		$s['bytes']    = 0;
		$s['zip_line'] = 0;
		$s['zipped']   = 0;

		$name             = ( $s['label'] ? $s['label'] : sanitize_file_name( wp_parse_url( home_url(), PHP_URL_HOST ) ) ) . '-' . gmdate( 'Ymd-His' ) . '-' . bin2hex( random_bytes( 8 ) ) . '.zip'; // 64 random bits: on a server that does not read the .htaccess of the folder (nginx) the name must not be guessable.
		$s['archive']     = $name;
		$s['phase']       = $s['tables'] ? 'db' : ( $s['queue'] ? 'scan' : 'finish' );
		return $s;
	}

	/** One SQL file per table: drop, create, then INSERTs of a hundred rows each, one statement per line. */
	private static function db( array $s, float $deadline ): array {
		global $wpdb;

		$dir = Store::job_dir( $s['id'] ) . '/db';

		while ( $s['t'] < count( $s['tables'] ) && microtime( true ) < $deadline ) {
			$table = $s['tables'][ $s['t'] ];
			$file  = sprintf( '%s/%04d.sql', $dir, $s['t'] );
			$fh    = fopen( $file, 'ab' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Our own work file.
			if ( ! $fh ) {
				throw new \RuntimeException( 'Cannot write ' . basename( $file ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal message shown to an administrator as text.
			}

			if ( null === $s['last'] && 0 === $s['off'] ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Reading the table definition.
				$create = $wpdb->get_row( $wpdb->prepare( 'SHOW CREATE TABLE %i', $table ), ARRAY_N );
				if ( ! $create || empty( $create[1] ) ) {
					fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Our own work file.
					throw new \RuntimeException( 'Cannot read the structure of ' . $table ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal message shown to an administrator as text.
				}
				// phpcs:ignore WordPress.DB.RestrictedFunctions, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Writing SQL text into the archive; nothing is run here.
				fwrite( $fh, "DROP TABLE IF EXISTS `{$table}`;\n" . preg_replace( '/\s*\R\s*/', ' ', (string) $create[1] ) . ";\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Our own work file.
				$s['pk'] = self::single_numeric_key( $table );
			}

			$batch = self::ROWS_PER_INSERT * 5;
			$pk    = $s['pk'] ?? '';
			if ( '' !== $pk ) {
				$after = null === $s['last'] ? 0 : (int) $s['last'];
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Keyset paging over our own table.
				$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE %i > %d ORDER BY %i ASC LIMIT %d', $table, $pk, $after, $pk, $batch ), ARRAY_A );
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Offset paging over our own table.
				$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i LIMIT %d OFFSET %d', $table, $batch, $s['off'] ), ARRAY_A );
			}

			if ( ! $rows ) {
				fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Our own work file.
				++$s['t'];
				$s['last'] = null;
				$s['off']  = 0;
				$s['pk']   = '';
				continue;
			}

			$cols = '`' . implode( '`,`', array_keys( $rows[0] ) ) . '`';
			foreach ( array_chunk( $rows, self::ROWS_PER_INSERT ) as $chunk ) {
				$values = array();
				foreach ( $chunk as $row ) {
					$values[] = '(' . implode( ',', array_map( array( self::class, 'literal' ), array_values( $row ) ) ) . ')';
				}
				fwrite( $fh, "INSERT INTO `{$table}` ({$cols}) VALUES " . implode( ',', $values ) . ";\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Our own work file.
			}
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Our own work file.

			$s['rows'] += count( $rows );
			if ( '' !== $pk ) {
				$s['last'] = (string) end( $rows )[ $pk ];
			} else {
				$s['off'] += count( $rows );
			}
			if ( count( $rows ) < $batch ) {
				++$s['t'];
				$s['last'] = null;
				$s['off']  = 0;
				$s['pk']   = '';
			}
		}

		if ( $s['t'] >= count( $s['tables'] ) ) {
			$s['phase'] = $s['queue'] ? 'scan' : 'finish';
		}
		return $s;
	}

	/** A value as an SQL literal. */
	public static function literal( $value ): string {
		if ( null === $value ) {
			return 'NULL';
		}
		return "'" . strtr(
			(string) $value,
			array(
				'\\'   => '\\\\',
				"'"    => "\\'",
				"\n"   => '\\n',
				"\r"   => '\\r',
				"\0"   => '\\0',
				"\x1a" => '\\Z',
			)
		) . "'";
	}

	/** The primary key column when it is a single integer column, else an empty string. */
	private static function single_numeric_key( string $table ): string {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Reading the table definition.
		$keys = (array) $wpdb->get_results( $wpdb->prepare( "SHOW KEYS FROM %i WHERE Key_name = 'PRIMARY'", $table ), ARRAY_A );
		if ( 1 !== count( $keys ) ) {
			return '';
		}
		$col = (string) $keys[0]['Column_name'];
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Reading the table definition.
		$info = $wpdb->get_row( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $table, $col ), ARRAY_A );
		return ( $info && preg_match( '/int/i', (string) $info['Type'] ) ) ? $col : '';
	}

	/** Walk the chosen folders, a few directories at a time, listing every file. */
	private static function scan( array $s, float $deadline ): array {
		$list = Store::job_dir( $s['id'] ) . '/files.txt';
		$fh   = fopen( $list, 'ab' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Our own work file.

		while ( $s['queue'] && microtime( true ) < $deadline ) {
			$rel  = array_pop( $s['queue'] );
			$path = baza_helper_content_dir() . '/' . $rel;
			if ( ! is_dir( $path ) || is_link( $path ) || Store::excluded( $rel ) ) {
				continue;
			}
			foreach ( (array) scandir( $path ) as $entry ) {
				if ( '.' === $entry || '..' === $entry ) {
					continue;
				}
				$child = $rel . '/' . $entry;
				$full  = $path . '/' . $entry;
				if ( is_link( $full ) || Store::excluded( $child ) ) {
					continue;
				}
				if ( is_dir( $full ) ) {
					$s['queue'][] = $child;
				} elseif ( is_file( $full ) && is_readable( $full ) ) {
					$size = (int) filesize( $full );
					fwrite( $fh, $child . "\t" . $size . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Our own work file.
					++$s['files'];
					$s['bytes'] += $size;
				}
			}
		}
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Our own work file.

		if ( ! $s['queue'] ) {
			$s['phase'] = 'zip';
		}
		return $s;
	}

	/** Add the listed files to the archive in batches (each batch is written when the zip is closed). */
	private static function zip( array $s, float $deadline ): array {
		$list = Store::job_dir( $s['id'] ) . '/files.txt';
		$path = Store::dir( 'archives' ) . '/' . $s['archive'];

		if ( ! class_exists( '\ZipArchive' ) ) {
			throw new \RuntimeException( 'The PHP zip extension is required.' );
		}

		if ( ! is_file( $list ) ) {
			$s['phase'] = 'finish';
			return $s;
		}

		$lines = new \SplFileObject( $list );
		$lines->seek( $s['zip_line'] );
		$store = array( 'jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'zip', 'gz', 'mp4', 'mov', 'webm', 'mp3', 'woff2', '7z', 'rar' );

		while ( ! $lines->eof() && microtime( true ) < $deadline ) {
			$zip = new \ZipArchive();
			if ( true !== $zip->open( $path, \ZipArchive::CREATE ) ) {
				throw new \RuntimeException( 'Cannot write the archive.' );
			}
			$added = 0;
			while ( ! $lines->eof() && $added < self::FILES_PER_BATCH ) {
				$line = trim( (string) $lines->current(), "\r\n" );
				$lines->next();
				++$s['zip_line'];
				if ( '' === $line ) {
					continue;
				}
				list( $rel ) = explode( "\t", $line );
				$full        = baza_helper_content_dir() . '/' . $rel;
				if ( ! is_file( $full ) ) {
					continue;
				}
				$zip->addFile( $full, 'files/' . $rel );
				if ( in_array( strtolower( pathinfo( $rel, PATHINFO_EXTENSION ) ), $store, true ) ) {
					$zip->setCompressionName( 'files/' . $rel, \ZipArchive::CM_STORE );
				}
				++$added;
				++$s['zipped'];
			}
			$zip->close();
		}

		if ( $lines->eof() ) {
			$s['phase'] = 'finish';
		}
		return $s;
	}

	/** Database files and the manifest go in last. */
	private static function finish( array $s ): array {
		global $wpdb, $wp_version;

		$path = Store::dir( 'archives' ) . '/' . $s['archive'];
		$zip  = new \ZipArchive();
		if ( true !== $zip->open( $path, \ZipArchive::CREATE ) ) {
			throw new \RuntimeException( 'Cannot write the archive.' );
		}

		$parts = array();
		foreach ( (array) glob( Store::job_dir( $s['id'] ) . '/db/*.sql' ) as $file ) {
			$zip->addFile( $file, 'database/' . basename( $file ) );
			$parts[] = 'database/' . basename( $file );
		}

		$manifest = array(
			'format'         => Store::FORMAT,
			'created'        => gmdate( 'c' ),
			'generator'      => 'Baza Helper ' . ( defined( 'BAZA_HELPER_VERSION' ) ? BAZA_HELPER_VERSION : '' ),
			'site_url'       => site_url(),
			'home_url'       => home_url(),
			'content_url'    => content_url(),
			'abspath'        => untrailingslashit( baza_helper_root_dir() ),
			'wp_version'     => $wp_version,
			'php_version'    => PHP_VERSION,
			'db_prefix'      => $wpdb->prefix,
			'charset'        => $wpdb->charset,
			'multisite'      => is_multisite(),
			'scope'          => $s['scope'],
			'tables'         => $s['tables'],
			'database_parts' => $parts,
			'rows'           => $s['rows'],
			'files'          => $s['zipped'],
			'bytes'          => $s['bytes'],
		);
		$zip->addFromString( 'manifest.json', wp_json_encode( $manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
		$zip->close();

		Store::remove_dir( Store::job_dir( $s['id'] ) . '/db' );
		wp_delete_file( Store::job_dir( $s['id'] ) . '/files.txt' );

		$s['size']  = (int) filesize( $path );
		$s['phase'] = 'done';
		$s['done']  = true;
		return $s;
	}

	/** Rough progress 0-100 for the bar. */
	public static function progress( array $s ): int {
		if ( ! empty( $s['done'] ) ) {
			return 100;
		}
		switch ( $s['phase'] ) {
			case 'db':
				return (int) min( 40, 5 + 35 * ( $s['t'] / max( 1, count( $s['tables'] ) ) ) );
			case 'scan':
				return 45;
			case 'zip':
				return (int) min( 95, 50 + 45 * ( $s['zipped'] / max( 1, $s['files'] ) ) );
			case 'finish':
				return 96;
			default:
				return 2;
		}
	}
}
