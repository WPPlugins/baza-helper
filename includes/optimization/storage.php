<?php
namespace BazaHelper\Optimization;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
final class Storage {
	/** @var string Why the last write was refused (empty when it was not). */
	private static $error = '';
	/** Why the last `write()` refused the page: too-large, version-changed, directory, entry-limit, link, encode, temp-file or rename. */
	public static function last_error(): string {
		return self::$error; }
	public static function root(): string {
		$uploads = wp_upload_dir( null, false );
		return trailingslashit( $uploads['basedir'] ) . 'baza-helper-cache/pages'; }
	public static function version(): string {
		$value = (string) get_option( VERSION, '' );
		if ( ! preg_match( '/^[a-z0-9-]{1,64}$/', $value ) ) {
			$value = wp_generate_uuid4();
			add_option( VERSION, $value, '', false );
			$value = (string) get_option( VERSION, $value ); }
		return $value;
	}
	public static function key( string $url ): string {
		return hash( 'sha256', $url . '|' . get_locale() . '|' . get_stylesheet() ); }
	public static function fresh_version(): string {
		global $wpdb;
		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name=%s", VERSION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads core option rows directly; there is no API for this lookup and no cache to invalidate.
	}
	public static function directory(): string {
		return self::root() . '/' . self::version(); }
	public static function owned( string $file ): bool {
		$root = realpath( self::root() );
		$path = realpath( $file );
		return $root && $path && strpos( wp_normalize_path( $path ), trailingslashit( wp_normalize_path( $root ) ) ) === 0 && ! is_link( $file );
	}
	public static function mkdir(): bool {
		$uploads = wp_upload_dir( null, false );
		if ( ! empty( $uploads['error'] ) ) {
			return false; }
		$root = self::root();
		if ( is_link( $root ) || ! wp_mkdir_p( $root ) ) {
			return false; }
		$base = realpath( $uploads['basedir'] );
		$real = realpath( $root );
		if ( ! $base || ! $real || strpos( wp_normalize_path( $real ), trailingslashit( wp_normalize_path( $base ) ) ) !== 0 ) {
			return false; }
		if ( ! is_file( $root . '/index.html' ) ) {
			file_put_contents( $root . '/index.html', '' ); } // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Local file inside the plugin or uploads directory.
		$directory = self::directory();
		return ! is_link( $directory ) && wp_mkdir_p( $directory ) && self::owned( $directory ) && is_writable( $directory ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- Local file inside the plugin or uploads directory.
	}
	/** @param int $max_age Seconds: an older copy is not returned (0 = any copy that has not expired). */
	public static function read( string $url, int $max_age = 0 ): ?string {
		$file = self::directory() . '/' . self::key( $url ) . '.json';
		if ( ! self::owned( $file ) || ! is_file( $file ) || filesize( $file ) > 4194304 ) {
			return null; }
		if ( $max_age > 0 && time() - (int) filemtime( $file ) > $max_age ) {
			return null; }
		$data = json_decode( (string) baza_helper_read_file( $file ), true );
		if ( ! is_array( $data ) || ( $data['url'] ?? '' ) !== $url || (int) ( $data['expires'] ?? 0 ) <= time() || ! is_string( $data['html'] ?? null ) ) {
			return null; }
		return $data['html'];
	}
	public static function write( string $url, string $html, string $version ): bool {
		self::$error = '';
		if ( strlen( $html ) > 3145728 ) {
			self::$error = 'too-large';
			return false; }
		if ( $version !== self::version() ) {
			// The site's data changed while the page was being built: the copy would be out of date at once.
			self::$error = 'version-changed';
			return false; }
		if ( ! self::mkdir() ) {
			self::$error = 'directory';
			return false; }
		$directory = self::directory();
		$file      = $directory . '/' . self::key( $url ) . '.json';
		if ( is_link( $file ) ) {
			self::$error = 'link';
			return false; }
		if ( ! is_file( $file ) ) {
			$count = 0;
			$bytes = 0;
			foreach ( new \FilesystemIterator( $directory, \FilesystemIterator::SKIP_DOTS ) as $entry ) {
				if ( $entry->getExtension() === 'json' ) {
					$bytes += $entry->getSize();
					if ( ++$count >= Config::get()['max_entries'] ) {
						self::$error = 'entry-limit';
						return false; }
				}
			}
			// A size limit of the saved pages (100 MB, filter baza_helper_cache_max_bytes): a new page is not saved past it; expired ones are removed by the hourly cleanup.
			if ( $bytes >= max( 5242880, (int) apply_filters( 'baza_helper_cache_max_bytes', 104857600 ) ) ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- The plugin's own prefix is baza_helper_.
				self::$error = 'size-limit';
				return false; }
		}
		$encoded = wp_json_encode(
			array(
				'url'     => $url,
				'created' => time(),
				'expires' => time() + Config::get()['ttl'],
				'html'    => $html,
			),
			JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
		);
		if ( ! is_string( $encoded ) ) {
			self::$error = 'encode';
			return false; }
		$temporary = $directory . '/' . wp_generate_uuid4() . '.tmp';
		if ( file_put_contents( $temporary, $encoded, LOCK_EX ) === false ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Local file inside the plugin or uploads directory.
			self::$error = 'temp-file';
			return false; }
		// Invalidation during a slow render must never repopulate the new generation.
		$same = $version === self::version();
		$ok   = $same && rename( $temporary, $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- A temporary file inside the plugin's uploads folder, moved into place.
		if ( ! $ok ) {
			self::$error = $same ? 'rename' : 'version-changed'; } // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Local file inside the plugin or uploads directory.
		if ( is_file( $temporary ) && self::owned( $temporary ) ) {
			wp_delete_file( $temporary ); }
		if ( $ok ) {
			StaticCache::publish( $url, $html, $version ); }
		return $ok;
	}
	/** Drops the saved copy of one page (the native static copies of the page expire by themselves within a minute). */
	public static function forget( string $url ): bool {
		StaticCache::forget( $url );
		$file = self::directory() . '/' . self::key( $url ) . '.json';
		if ( is_file( $file ) && self::owned( $file ) ) {
			wp_delete_file( $file );
			return true; }
		return false;
	}
	public static function purge(): void {
		$change = static function (): void {
			update_option( VERSION, wp_generate_uuid4(), false );
			StaticCache::retire();
		};
		if ( ! StaticCache::locked( $change ) ) {
			$change(); }
		if ( ! wp_next_scheduled( CLEAN_HOOK ) ) {
			wp_schedule_single_event( time() + 5, CLEAN_HOOK ); }
	}
	public static function cleanup(): void {
		$root = self::root();
		if ( ! is_dir( $root ) || is_link( $root ) ) {
			return; }
		$current = self::directory();
		$budget  = 0;
		foreach ( new \FilesystemIterator( $root, \FilesystemIterator::SKIP_DOTS ) as $directory ) {
			if ( $directory->isLink() || ! $directory->isDir() || $directory->getBasename() === 'static' || ! self::owned( $directory->getPathname() ) ) {
				continue; }
			$old = $directory->getPathname() !== $current;
			foreach ( new \FilesystemIterator( $directory->getPathname(), \FilesystemIterator::SKIP_DOTS ) as $entry ) {
				if ( ! $entry->isFile() || $entry->isLink() || ! self::owned( $entry->getPathname() ) ) {
					continue; }
				// An older generation goes whole, whatever its files are; the current one loses what has expired.
				if ( $old || ( in_array( $entry->getExtension(), array( 'json', 'tmp' ), true ) && $entry->getMTime() + Config::get()['ttl'] <= time() ) ) {
					if ( ++$budget > 500 ) {
						wp_schedule_single_event( time() + 10, CLEAN_HOOK );
						return; }
					wp_delete_file( $entry->getPathname() );
				}
			}
			if ( $old ) {
				@rmdir( $directory->getPathname() ); } // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Local file inside the plugin or uploads directory.
		}
	}
	public static function stats(): array {
		$out       = array(
			'entries' => 0,
			'bytes'   => 0,
			'expired' => 0,
		);
		$directory = self::directory();
		if ( ! is_dir( $directory ) || ! self::owned( $directory ) ) {
			return $out; }
		$count = 0;
		foreach ( new \FilesystemIterator( $directory, \FilesystemIterator::SKIP_DOTS ) as $entry ) {
			if ( ++$count > 2000 ) {
				break; }
			if ( $entry->isFile() && ! $entry->isLink() && $entry->getExtension() === 'json' ) {
				++$out['entries'];
				$out['bytes'] += $entry->getSize();
				if ( $entry->getMTime() + Config::get()['ttl'] <= time() ) {
					++$out['expired']; }
			}
		}
		return $out;
	}
}
