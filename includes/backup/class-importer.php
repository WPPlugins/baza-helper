<?php
/**
 * Restores a backup .zip (or a plain .sql dump) in small steps: files, then database, then the
 * address change, then clean-up. State lives in a file, so the steps survive the options and users
 * tables being replaced halfway through.
 *
 * @package BazaHelper
 */

namespace BazaHelper\Backup;

defined( 'ABSPATH' ) || exit;

final class Importer {

	/** Option: the plugins an import switched off because they ask for a newer PHP than this server runs (plugin file => PHP it asks for). */
	public const INACTIVE = 'baza_helper_import_inactive';

	private const FILES_PER_BATCH = 200;
	private const REPLACE_BATCH   = 200;

	/**
	 * The path of a source named as "archives/file" or "incoming/file"; null when it is not one of ours.
	 */
	public static function resolve( string $source ): ?string {
		$parts = explode( '/', $source, 2 );
		if ( 2 !== count( $parts ) || ! in_array( $parts[0], array( 'archives', 'incoming' ), true ) || $parts[1] !== basename( $parts[1] ) ) {
			return null;
		}
		$ext = strtolower( pathinfo( $parts[1], PATHINFO_EXTENSION ) );
		if ( ! in_array( $ext, array( 'bbcz', 'zip', 'sql' ), true ) ) {
			return null;
		}
		$path = Store::dir( $parts[0] ) . '/' . $parts[1];
		return is_file( $path ) ? $path : null;
	}

	/**
	 * What an archive says about itself, checked for things that would make an import go wrong.
	 *
	 * @return array<string,mixed>
	 * @throws \RuntimeException When the file cannot be used.
	 */
	public static function inspect( string $path ): array {
		global $wpdb;

		$size = (int) filesize( $path );
		if ( 'sql' === strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ) ) {
			return array(
				'mode'     => 'sql',
				'size'     => $size,
				'manifest' => array(),
				'warnings' => array( __( 'A plain SQL file has no information about the old address; enter it yourself if it must change.', 'baza-helper' ) ),
			);
		}
		if ( ! class_exists( '\ZipArchive' ) ) {
			throw new \RuntimeException( __( 'The PHP zip extension is required to read archives.', 'baza-helper' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Shown to an administrator as text.
		}
		$zip = new \ZipArchive();
		if ( true !== $zip->open( $path ) ) {
			throw new \RuntimeException( __( 'This file is not a readable archive.', 'baza-helper' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Shown to an administrator as text.
		}
		$raw = $zip->getFromName( 'manifest.json' );
		$num = $zip->numFiles;
		$zip->close();
		$man = is_string( $raw ) ? json_decode( $raw, true ) : null;
		if ( ! is_array( $man ) || empty( $man['format'] ) ) {
			throw new \RuntimeException( __( 'This is not a Baza Helper archive (manifest.json is missing).', 'baza-helper' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Shown to an administrator as text.
		}
		if ( (int) $man['format'] > Store::FORMAT ) {
			throw new \RuntimeException( __( 'This archive was made by a newer version of Baza Helper. Update the plugin first.', 'baza-helper' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Shown to an administrator as text.
		}
		if ( ! empty( $man['multisite'] ) || is_multisite() ) {
			throw new \RuntimeException( __( 'Multisite networks are not supported yet.', 'baza-helper' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Shown to an administrator as text.
		}
		if ( ! empty( $man['db_prefix'] ) && ! preg_match( '/^[A-Za-z0-9_]+$/', (string) $man['db_prefix'] ) ) {
			throw new \RuntimeException( __( 'The archive has an invalid table prefix.', 'baza-helper' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Shown to an administrator as text.
		}

		$warnings = array();
		if ( ! empty( $man['db_prefix'] ) && $man['db_prefix'] !== $wpdb->prefix ) {
			/* translators: 1: prefix in the archive, 2: prefix of this site. */
			$warnings[] = sprintf( __( 'The table prefix will change from %1$s to %2$s.', 'baza-helper' ), $man['db_prefix'], $wpdb->prefix );
		}
		if ( ! empty( $man['php_version'] ) && version_compare( PHP_VERSION, (string) $man['php_version'], '<' ) ) {
			/* translators: 1: PHP version in the archive, 2: PHP version here. */
			$warnings[] = sprintf( __( 'The archive was made on PHP %1$s; this server runs PHP %2$s.', 'baza-helper' ), $man['php_version'], PHP_VERSION );
		}
		return array(
			'mode'     => 'bbcz',
			'size'     => $size,
			'entries'  => $num,
			'manifest' => $man,
			'warnings' => $warnings,
		);
	}

	/**
	 * A new import job.
	 *
	 * @param array<string,mixed> $opts db (bool), files (bool), from, to.
	 * @return array{state:array<string,mixed>,token:string}
	 * @throws \RuntimeException When the source cannot be used.
	 */
	public static function create( string $source, array $opts ): array {
		$path = self::resolve( $source );
		if ( null === $path ) {
			throw new \RuntimeException( __( 'Choose an archive first.', 'baza-helper' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Shown to an administrator as text.
		}
		$info = self::inspect( $path );
		$man  = $info['manifest'];
		$sql  = 'sql' === $info['mode'];

		$job = Store::create(
			'import',
			array(
				'source'   => $source,
				'mode'     => $info['mode'],
				'manifest' => $man,
				'opts'     => array(
					'db'    => $sql ? true : ! empty( $opts['db'] ),
					'files' => $sql ? false : ! empty( $opts['files'] ),
					'from'  => (string) ( $opts['from'] ?? '' ),
					'to'    => (string) ( $opts['to'] ?? '' ),
				),
			)
		);
		Store::lock( $job['state']['id'] );
		return $job;
	}

	/**
	 * @param array<string,mixed> $s        Job state.
	 * @param float               $deadline microtime() to stop at.
	 * @return array<string,mixed>
	 */
	public static function step( array $s, float $deadline ): array {
		try {
			while ( ! $s['done'] && microtime( true ) < $deadline ) {
				Store::lock( $s['id'] );
				switch ( $s['phase'] ) {
					case 'init':
						$s = self::init( $s );
						break;
					case 'files':
						$s = self::files( $s, $deadline );
						break;
					case 'db':
						$s = self::db( $s, $deadline );
						break;
					case 'replace':
						$s = self::replace( $s, $deadline );
						break;
					case 'finish':
						$s = self::finish( $s );
						break;
					default:
						$s['done'] = true;
				}
			}
			// A plugin written into the folder by this step must not be loaded by the next request if it cannot run here.
			self::switch_off_incompatible();
		} catch ( \Throwable $e ) {
			$s['error'] = $e->getMessage();
			$s['done']  = true;
			Store::unlock();
		}
		Store::save( $s );
		return $s;
	}

	/** @param array<string,mixed> $s State. */
	private static function init( array $s ): array {
		$s['fi']       = 0;
		$s['dp']       = 0;
		$s['doff']     = 0;
		$s['rt']       = 0;
		$s['rlast']    = null;
		$s['roff']     = 0;
		$s['replaced'] = 0;
		$s['skipped']  = 0;
		$s['written']  = 0;
		$s['sql']      = 0;
		$s['rtables']  = array();
		Store::job_dir( $s['id'] );
		$s['phase'] = ( $s['opts']['files'] && 'bbcz' === $s['mode'] ) ? 'files' : ( $s['opts']['db'] ? 'db' : 'finish' );
		return $s;
	}

	/** Copy the archive's wp-content files into place, a batch at a time. */
	private static function files( array $s, float $deadline ): array {
		$path = self::resolve( $s['source'] );
		$zip  = new \ZipArchive();
		if ( null === $path || true !== $zip->open( $path ) ) {
			throw new \RuntimeException( 'The archive cannot be opened.' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal message shown to an administrator as text.
		}
		$total = $zip->numFiles;
		$done  = 0;
		while ( $s['fi'] < $total && $done < self::FILES_PER_BATCH && microtime( true ) < $deadline ) {
			$i    = $s['fi']++;
			$name = (string) $zip->getNameIndex( $i );
			if ( 0 !== strpos( $name, 'files/' ) || '/' === substr( $name, -1 ) ) {
				continue;
			}
			$rel = Store::safe_rel( substr( $name, 6 ) );
			if ( null === $rel || Store::excluded( $rel ) || Store::protected_on_import( $rel ) ) {
				continue;
			}
			$top = explode( '/', $rel )[0];
			if ( ! in_array( $top, Store::parts(), true ) ) {
				continue;
			}
			$dest = baza_helper_content_dir() . '/' . $rel;
			if ( is_link( $dest ) || is_dir( $dest ) ) {
				continue;
			}
			wp_mkdir_p( dirname( $dest ) );
			$in = $zip->getStream( $name );
			if ( ! $in ) {
				continue;
			}
			$tmp = $dest . '.baza-part';
			$out = fopen( $tmp, 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Restoring a file from the archive.
			if ( $out ) {
				stream_copy_to_stream( $in, $out );
				fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Restoring a file from the archive.
				$fs = self::filesystem();
				if ( ! $fs || ! $fs->move( $tmp, $dest, true ) ) {
					wp_delete_file( $tmp );
				} else {
					++$s['written'];
				}
			}
			fclose( $in ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Archive stream.
			++$done;
		}
		$zip->close();
		if ( $s['fi'] >= $total ) {
			$s['phase'] = $s['opts']['db'] ? 'db' : 'finish';
		}
		return $s;
	}

	/** Run the SQL, part by part, remembering the byte offset inside the current part. */
	private static function db( array $s, float $deadline ): array {
		global $wpdb;

		$native = 'bbcz' === $s['mode'];
		$man    = $s['manifest'];
		$parts  = $native ? array_values( (array) ( $man['database_parts'] ?? array() ) ) : array( 'sql' );
		$srcpre = $native ? (string) ( $man['db_prefix'] ?? $wpdb->prefix ) : $wpdb->prefix;
		$work   = Store::job_dir( $s['id'] ) . '/part.sql';

		$wpdb->suppress_errors( true );
		if ( 0 === $s['dp'] && 0 === $s['doff'] ) {
			$wpdb->query( 'SET foreign_key_checks = 0' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Restoring the database.
		}

		while ( $s['dp'] < count( $parts ) && microtime( true ) < $deadline ) {
			$part = (string) $parts[ $s['dp'] ];
			if ( $native && ! preg_match( '#^database/(\d{4})\.sql$#', $part, $pm ) ) {
				++$s['dp'];
				continue;
			}
			$file = $work;
			if ( $native ) {
				if ( 0 === $s['doff'] || ! is_file( $work ) ) {
					self::extract( self::resolve( $s['source'] ), $part, $work );
					$s['doff'] = 0;
				}
			} else {
				$file = (string) self::resolve( $s['source'] );
			}

			$fh = fopen( $file, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Reading the SQL being restored.
			if ( ! $fh ) {
				throw new \RuntimeException( 'Cannot read the database file.' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal message shown to an administrator as text.
			}
			fseek( $fh, (int) $s['doff'] );
			$finished = true;
			while ( true ) {
				if ( microtime( true ) >= $deadline ) {
					$finished = false;
					break;
				}
				$stmt = self::read_statement( $fh, $native );
				if ( null === $stmt ) {
					break;
				}
				$s['doff'] = ftell( $fh );
				if ( '' === $stmt ) {
					continue;
				}
				if ( $native && $srcpre !== $wpdb->prefix ) {
					$stmt = self::remap_table( $stmt, $srcpre, $wpdb->prefix );
				}
				$ok = $wpdb->query( $stmt ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Restoring the database from the archive.
				if ( false === $ok ) {
					fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Reading the SQL being restored.
					throw new \RuntimeException( 'SQL error: ' . $wpdb->last_error . ' - ' . substr( $stmt, 0, 120 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal message shown to an administrator as text.
				}
				++$s['sql'];
			}
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Reading the SQL being restored.
			if ( ! $finished ) {
				break;
			}

			if ( $native ) {
				$idx = (int) $pm[1];
				if ( isset( $man['tables'][ $idx ] ) && $man['tables'][ $idx ] === $srcpre . 'options' ) {
					self::ensure_active();
				}
				wp_delete_file( $work );
			}
			++$s['dp'];
			$s['doff'] = 0;
		}

		if ( $s['dp'] >= count( $parts ) ) {
			$s['phase'] = 'replace';
			$s          = self::prepare_replace( $s );
		}
		return $s;
	}

	/** Copy one entry of the archive to a work file. */
	private static function extract( ?string $archive, string $entry, string $dest ): void {
		$zip = new \ZipArchive();
		if ( null === $archive || true !== $zip->open( $archive ) ) {
			throw new \RuntimeException( 'The archive cannot be opened.' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal message shown to an administrator as text.
		}
		$in = $zip->getStream( $entry );
		if ( ! $in ) {
			$zip->close();
			throw new \RuntimeException( 'Missing in the archive: ' . $entry ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal message shown to an administrator as text.
		}
		$out = fopen( $dest, 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Work file of this job.
		stream_copy_to_stream( $in, $out );
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Work file of this job.
		fclose( $in ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Archive stream.
		$zip->close();
	}

	/**
	 * The next statement. Our own files hold one per line; a plain dump is read with quotes in mind.
	 * Returns an empty string for something to skip, null at the end of the file.
	 */
	private static function read_statement( $fh, bool $native ): ?string {
		if ( $native ) {
			$line = fgets( $fh );
			return false === $line ? null : trim( $line );
		}
		$stmt = '';
		$in   = '';
		while ( false !== ( $line = fgets( $fh ) ) ) {
			if ( '' === $stmt ) {
				$t = ltrim( $line );
				if ( '' === $t || 0 === strpos( $t, '--' ) || '#' === $t[0] ) {
					continue;
				}
			}
			$stmt .= $line;
			$n     = strlen( $line );
			for ( $k = 0; $k < $n; $k++ ) {
				$ch = $line[ $k ];
				if ( '' !== $in ) {
					if ( '\\' === $ch && '`' !== $in ) {
						++$k;
					} elseif ( $ch === $in ) {
						$in = '';
					}
				} elseif ( "'" === $ch || '"' === $ch || '`' === $ch ) {
					$in = $ch;
				}
			}
			if ( '' === $in && ';' === substr( rtrim( $stmt ), -1 ) ) {
				break;
			}
		}
		if ( '' === trim( $stmt ) ) {
			return null;
		}
		$stmt = trim( $stmt );
		if ( preg_match( '#^(/\*!|LOCK TABLES|UNLOCK TABLES)#i', $stmt ) ) {
			return '';
		}
		return $stmt;
	}

	/** Swap the table prefix in the leading table name of a statement. */
	private static function remap_table( string $stmt, string $from, string $to ): string {
		return (string) preg_replace_callback(
			'/^(DROP TABLE IF EXISTS|CREATE TABLE(?: IF NOT EXISTS)?|INSERT INTO|REPLACE INTO) `([^`]+)`/i',
			static function ( $m ) use ( $from, $to ) {
				$name = 0 === strpos( $m[2], $from ) ? $to . substr( $m[2], strlen( $from ) ) : $m[2];
				return $m[1] . ' `' . $name . '`';
			},
			$stmt,
			1
		);
	}

	/** The PHP a plugin asks for in its header, '' when it asks for none or this server has it. */
	private static function needs_newer_php( string $plugin ): string {
		$file = WP_PLUGIN_DIR . '/' . $plugin;

		if ( ! is_file( $file ) ) {
			return '';
		}

		$head = get_file_data( $file, array( 'php' => 'Requires PHP' ) );
		$need = trim( (string) $head['php'] );

		return '' !== $need && version_compare( PHP_VERSION, $need, '<' ) ? $need : '';
	}

	/**
	 * The list of active plugins without those that ask for a newer PHP than this server runs (a plugin that was written here by an import and
	 * cannot run stops every request that follows, the steps of the import included).
	 *
	 * @param array<int,string>   $list    Plugin files, as in the option active_plugins.
	 * @param array<string,string> $dropped Filled with plugin file => the PHP it asks for.
	 * @return array<int,string>
	 */
	private static function without_incompatible( array $list, array &$dropped ): array {
		return array_values(
			array_filter(
				$list,
				static function ( $plugin ) use ( &$dropped ): bool {
					$need = self::needs_newer_php( (string) $plugin );

					if ( '' !== $need ) {
						$dropped[ (string) $plugin ] = $need;

						return false;
					}

					return true;
				}
			)
		);
	}

	/** Switches such plugins off at the end of a step and remembers them for the notice. */
	private static function switch_off_incompatible(): void {
		$list = get_option( 'active_plugins', array() );

		if ( ! is_array( $list ) ) {
			return;
		}

		$cut  = array();
		$left = self::without_incompatible( $list, $cut );

		if ( ! $cut ) {
			return;
		}

		update_option( 'active_plugins', $left );
		update_option( self::INACTIVE, array_merge( (array) get_option( self::INACTIVE, array() ), $cut ), false );
	}

	/** Keep Baza Helper switched on after the options table has been replaced. */
	private static function ensure_active(): void {
		global $wpdb;
		$t = $wpdb->options;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Writing two options straight after the table was replaced.
		$me   = plugin_basename( BAZA_HELPER_DIR . 'baza-helper.php' );
		$raw  = $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $t, 'active_plugins' ) );
		$list = maybe_unserialize( $raw );
		$list = is_array( $list ) ? $list : array();
		$cut  = array();
		$list = self::without_incompatible( $list, $cut );
		if ( $cut ) {
			self::put_option( $t, self::INACTIVE, maybe_serialize( array_merge( (array) get_option( self::INACTIVE, array() ), $cut ) ) );
		}
		if ( $cut || ! in_array( $me, $list, true ) ) {
			if ( ! in_array( $me, $list, true ) ) {
				$list[] = $me;
			}
			self::put_option( $t, 'active_plugins', maybe_serialize( array_values( $list ) ) );
		}

		$raw  = $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $t, \BazaHelper\Modules::OPTION ) );
		$mods = maybe_unserialize( $raw );
		if ( is_array( $mods ) && isset( $mods['backup'] ) && empty( $mods['backup'] ) ) {
			$mods['backup'] = 1;
			self::put_option( $t, \BazaHelper\Modules::OPTION, maybe_serialize( $mods ) );
		}
		// phpcs:enable
		wp_cache_flush();
	}

	private static function put_option( string $table, string $name, string $value ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Writing an option straight after the table was replaced.
		$exists = $wpdb->update( $table, array( 'option_value' => $value ), array( 'option_name' => $name ) );
		if ( 0 === $exists ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Writing an option straight after the table was replaced; the table name comes from $wpdb.
			$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO %i (option_name, option_value, autoload) VALUES (%s, %s, 'yes')", $table, $name, $value ) );
		}
	}

	/** Decide which tables get the address change. */
	private static function prepare_replace( array $s ): array {
		global $wpdb;

		$pairs = self::pairs( $s );
		if ( ! $pairs ) {
			$s['phase'] = 'finish';
			return $s;
		}
		$list = array();
		if ( 'bbcz' === $s['mode'] ) {
			$src = (string) ( $s['manifest']['db_prefix'] ?? $wpdb->prefix );
			foreach ( (array) ( $s['manifest']['tables'] ?? array() ) as $table ) {
				$list[] = 0 === strpos( (string) $table, $src ) ? $wpdb->prefix . substr( (string) $table, strlen( $src ) ) : (string) $table;
			}
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Listing our own tables.
			$list = array_map( 'strval', (array) $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix ) . '%' ) ) );
		}
		$s['rtables'] = $list;
		$s['rt']      = 0;
		$s['rlast']   = null;
		$s['roff']    = 0;
		$s['rinfo']   = null;
		if ( ! $list ) {
			$s['phase'] = 'finish';
		}
		return $s;
	}

	/** @return array<string,string> */
	private static function pairs( array $s ): array {
		$abs_from = 'bbcz' === $s['mode'] ? (string) ( $s['manifest']['abspath'] ?? '' ) : '';
		return Replacer::pairs( (string) $s['opts']['from'], (string) $s['opts']['to'], $abs_from, untrailingslashit( baza_helper_root_dir() ) );
	}

	/** Go through the text columns of each restored table and change the address. */
	private static function replace( array $s, float $deadline ): array {
		global $wpdb;

		$pairs   = self::pairs( $s );
		$needles = array();
		$host    = (string) preg_replace( '#^(https?:)?//#', '', untrailingslashit( (string) $s['opts']['from'] ) );
		$host    = (string) strtok( $host, '/' );
		if ( '' !== $host ) {
			$needles[] = $host;
		}
		$abs = 'bbcz' === $s['mode'] ? (string) ( $s['manifest']['abspath'] ?? '' ) : '';
		if ( '' !== $abs && untrailingslashit( baza_helper_root_dir() ) !== $abs ) {
			$needles[] = $abs;
		}
		if ( ! $needles ) {
			$s['phase'] = 'finish';
			return $s;
		}

		$wpdb->suppress_errors( true );
		while ( $s['rt'] < count( $s['rtables'] ) && microtime( true ) < $deadline ) {
			$table = $s['rtables'][ $s['rt'] ];
			if ( null === $s['rinfo'] ) {
				$s['rinfo']  = self::describe( $table );
				$s['rlast']  = null;
				$s['roff']   = 0;
			}
			$info = $s['rinfo'];
			if ( ! $info['cols'] || ! $info['pk'] ) {
				++$s['rt'];
				$s['rinfo'] = null;
				continue;
			}

			$select = array_merge( $info['pk'], $info['cols'] );
			$sel    = '`' . implode( '`,`', $select ) . '`';
			$order  = '`' . implode( '`,`', $info['pk'] ) . '`';
			$like   = array();
			$args   = array();
			foreach ( $info['cols'] as $col ) {
				foreach ( $needles as $n ) {
					$like[] = "`{$col}` LIKE %s";
					$args[] = '%' . $wpdb->esc_like( $n ) . '%';
				}
			}
			$cond = '(' . implode( ' OR ', $like ) . ')';

			if ( $info['key'] ) {
				$sql    = "SELECT {$sel} FROM %i WHERE %i > %d AND {$cond} ORDER BY {$order} ASC LIMIT %d";
				$params = array_merge( array( $table, $info['pk'][0], (int) $s['rlast'] ), $args, array( self::REPLACE_BATCH ) );
			} else {
				$sql    = "SELECT {$sel} FROM %i ORDER BY {$order} ASC LIMIT %d OFFSET %d";
				$params = array( $table, self::REPLACE_BATCH, (int) $s['roff'] );
			}
			// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Paging over the restored table; the table and column names come from SHOW COLUMNS.
			$rows = (array) $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A );

			foreach ( $rows as $row ) {
				$changes = array();
				foreach ( $info['cols'] as $col ) {
					if ( $table === $wpdb->posts && 'guid' === $col ) {
						continue;
					}
					$old = (string) ( $row[ $col ] ?? '' );
					$new = Replacer::value( $old, $pairs );
					if ( null === $new ) {
						++$s['skipped'];
					} elseif ( $new !== $old ) {
						$changes[ $col ] = $new;
					}
				}
				if ( $changes ) {
					$where = array();
					foreach ( $info['pk'] as $k ) {
						$where[ $k ] = $row[ $k ];
					}
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Writing back the changed value.
					$wpdb->update( $table, $changes, $where );
					++$s['replaced'];
				}
			}

			if ( count( $rows ) < self::REPLACE_BATCH ) {
				++$s['rt'];
				$s['rinfo'] = null;
			} elseif ( $info['key'] ) {
				$s['rlast'] = (string) end( $rows )[ $info['pk'][0] ];
			} else {
				$s['roff'] += count( $rows );
			}
		}

		if ( $s['rt'] >= count( $s['rtables'] ) ) {
			$s['phase'] = 'finish';
		}
		return $s;
	}

	/**
	 * Primary key columns, whether it is a single integer, and the text columns of a table.
	 *
	 * @return array{pk:array<int,string>,key:bool,cols:array<int,string>}
	 */
	private static function describe( string $table ): array {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Reading the table definition.
		$keys = (array) $wpdb->get_results( $wpdb->prepare( "SHOW KEYS FROM %i WHERE Key_name = 'PRIMARY'", $table ), ARRAY_A );
		$cols = (array) $wpdb->get_results( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $table ), ARRAY_A );
		// phpcs:enable
		usort( $keys, static fn( $a, $b ) => (int) $a['Seq_in_index'] <=> (int) $b['Seq_in_index'] );
		$pk    = array_map( static fn( $k ) => (string) $k['Column_name'], $keys );
		$text  = array();
		$types = array();
		foreach ( $cols as $c ) {
			$types[ (string) $c['Field'] ] = strtolower( (string) $c['Type'] );
			if ( preg_match( '/char|text/', strtolower( (string) $c['Type'] ) ) ) {
				$text[] = (string) $c['Field'];
			}
		}
		$key = 1 === count( $pk ) && isset( $types[ $pk[0] ] ) && false !== strpos( $types[ $pk[0] ], 'int' );
		return array(
			'pk'   => $pk,
			'key'  => $key,
			'cols' => $text,
		);
	}

	/** Last steps: roles and meta keys follow a changed prefix, caches and rewrite rules reset. */
	private static function finish( array $s ): array {
		global $wpdb;

		if ( $s['opts']['db'] ) {
			if ( 'bbcz' === $s['mode'] ) {
				$src = (string) ( $s['manifest']['db_prefix'] ?? $wpdb->prefix );
				if ( '' !== $src && $src !== $wpdb->prefix ) {
					// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The prefix is part of these keys, so they must follow it.
					$wpdb->update( $wpdb->options, array( 'option_name' => $wpdb->prefix . 'user_roles' ), array( 'option_name' => $src . 'user_roles' ) );
					$wpdb->query(
						$wpdb->prepare(
							"UPDATE `{$wpdb->usermeta}` SET meta_key = CONCAT(%s, SUBSTRING(meta_key, %d)) WHERE meta_key LIKE %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb.
							$wpdb->prefix,
							strlen( $src ) + 1,
							$wpdb->esc_like( $src ) . '%'
						)
					);
					// phpcs:enable
				}
			}
			self::ensure_active();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Forcing the permalink rules to be rebuilt.
			$wpdb->delete( $wpdb->options, array( 'option_name' => 'rewrite_rules' ) );
		}
		wp_cache_flush();
		Store::remove_dir( Store::job_dir( $s['id'] ) . '/tmp' );
		wp_delete_file( Store::job_dir( $s['id'] ) . '/part.sql' );
		Store::unlock();
		$s['phase'] = 'done';
		$s['done']  = true;
		return $s;
	}

	/** Rough progress 0-100. */
	public static function progress( array $s ): int {
		if ( ! empty( $s['done'] ) ) {
			return 100;
		}
		$total = max( 1, (int) ( $s['manifest']['files'] ?? 0 ) + 1 );
		switch ( $s['phase'] ) {
			case 'files':
				return (int) min( 45, 3 + 42 * ( $s['written'] / $total ) );
			case 'db':
				$n = max( 1, count( (array) ( $s['manifest']['database_parts'] ?? array( 1 ) ) ) );
				return (int) min( 85, 46 + 39 * ( $s['dp'] / $n ) );
			case 'replace':
				return (int) min( 97, 86 + 11 * ( $s['rt'] / max( 1, count( $s['rtables'] ) ) ) );
			case 'finish':
				return 98;
			default:
				return 2;
		}
	}

	/** WordPress's own filesystem layer, so a restored file is put in place the way core would. */
	private static function filesystem() {
		global $wp_filesystem;
		if ( ! $wp_filesystem ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}
		return $wp_filesystem ? $wp_filesystem : null;
	}
}
