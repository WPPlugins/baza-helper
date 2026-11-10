<?php
/**
 * Where backups live and how a job's state is kept.
 *
 * Everything sits in one protected folder under uploads. A job keeps its state in a file of its
 * own (not in the database), because an import replaces the options table while it is running.
 *
 * @package BazaHelper
 */

namespace BazaHelper\Backup;

defined( 'ABSPATH' ) || exit;

final class Store {

	public const FORMAT = 1;

	/** The protected folder. */
	public static function root(): string {
		$uploads = wp_upload_dir( null, false );
		return trailingslashit( $uploads['basedir'] ) . 'baza-helper-backups';
	}

	/** A subfolder of the root, created and protected on first use. */
	public static function dir( string $sub = '' ): string {
		$root = self::root();
		if ( ! is_dir( $root ) ) {
			wp_mkdir_p( $root );
		}
		self::protect( $root );
		if ( '' === $sub ) {
			return $root;
		}
		$path = $root . '/' . $sub;
		if ( ! is_dir( $path ) ) {
			wp_mkdir_p( $path );
		}
		return $path;
	}

	/** Keep the folder from being listed or downloaded directly. */
	private static function protect( string $dir ): void {
		if ( file_exists( $dir . '/.htaccess' ) ) {
			return;
		}
		$files = array(
			'.htaccess' => "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n",
			'index.php' => "<?php\n// Silence is golden.\n",
		);
		foreach ( $files as $name => $content ) {
			file_put_contents( $dir . '/' . $name, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Writing inside our own protected folder.
		}
	}

	/** @return array<int,array{file:string,name:string,size:int,time:int}> Archives, newest first. */
	public static function archives(): array {
		$out = array();
		foreach ( (array) glob( self::dir( 'archives' ) . '/*.{zip,bbcz}', GLOB_BRACE ) as $path ) {
			$out[] = array(
				'file' => basename( $path ),
				'name' => basename( $path ),
				'size' => (int) filesize( $path ),
				'time' => (int) filemtime( $path ),
			);
		}
		usort( $out, static fn( $a, $b ) => $b['time'] <=> $a['time'] );
		return $out;
	}

	/** Archives or SQL files dropped into the incoming folder by FTP or a file manager. */
	public static function incoming(): array {
		$out = array();
		foreach ( (array) glob( self::dir( 'incoming' ) . '/*.{bbcz,zip,sql}', GLOB_BRACE ) as $path ) {
			$out[] = array(
				'file' => basename( $path ),
				'size' => (int) filesize( $path ),
				'time' => (int) filemtime( $path ),
			);
		}
		usort( $out, static fn( $a, $b ) => $b['time'] <=> $a['time'] );
		return $out;
	}

	public static function valid_id( $id ): bool {
		return is_string( $id ) && 1 === preg_match( '/^[a-f0-9]{16}$/', $id );
	}

	public static function job_dir( string $id ): string {
		return self::dir( 'jobs/' . $id );
	}

	/** @return array<string,mixed>|null */
	public static function load( string $id ): ?array {
		if ( ! self::valid_id( $id ) ) {
			return null;
		}
		$file = self::root() . '/jobs/' . $id . '/state.json';
		if ( ! is_file( $file ) ) {
			return null;
		}
		$data = json_decode( (string) baza_helper_read_file( $file ), true );
		return is_array( $data ) ? $data : null;
	}

	/** @param array<string,mixed> $state Job state. */
	public static function save( array $state ): void {
		$state['updated'] = time();
		file_put_contents( self::job_dir( $state['id'] ) . '/state.json', wp_json_encode( $state ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Our own state file.
	}

	/**
	 * A new job. The token lets the browser that started an import carry on after the import has
	 * replaced the users table (and with it the login) - only its hash is kept.
	 *
	 * @param array<string,mixed> $data Starting state.
	 * @return array{state:array<string,mixed>,token:string}
	 */
	public static function create( string $type, array $data = array() ): array {
		$id    = bin2hex( random_bytes( 8 ) );
		$token = bin2hex( random_bytes( 16 ) );
		$state = array_merge(
			$data,
			array(
				'id'         => $id,
				'type'       => $type,
				'token_hash' => hash( 'sha256', $token ),
				'created'    => time(),
				'phase'      => 'init',
				'done'       => false,
				'error'      => '',
			)
		);
		self::save( $state );
		return array(
			'state' => $state,
			'token' => $token,
		);
	}

	public static function remove_dir( string $dir ): void {
		if ( ! is_dir( $dir ) ) {
			return;
		}
		$items = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ), \RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $items as $item ) {
			if ( $item->isDir() && ! $item->isLink() ) {
				rmdir( $item->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Our own job folder.
			} else {
				wp_delete_file( $item->getPathname() );
			}
		}
		rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Our own job folder.
	}

	/** Parts of wp-content that can be part of a backup, and the exclusions every backup keeps. */
	public static function parts(): array {
		return array( 'uploads', 'themes', 'plugins', 'mu-plugins', 'languages' );
	}

	/** Paths (relative to wp-content) that are never archived or restored. */
	public static function excluded( string $rel ): bool {
		$rel = ltrim( str_replace( '\\', '/', $rel ), '/' );
		if ( 0 === strpos( $rel, 'uploads/baza-helper-backups' ) || 0 === strpos( $rel, 'uploads/baza-helper-cache' ) ) {
			return true;
		}
		if ( preg_match( '#(^|/)(\.git|\.svn|node_modules|\.DS_Store|cache)(/|$)#', $rel ) ) {
			return true;
		}
		return (bool) preg_match( '#\.(log|tmp|swp)$#i', $rel );
	}

	/** Files the running plugin must never overwrite while importing. */
	public static function protected_on_import( string $rel ): bool {
		return 0 === strpos( ltrim( $rel, '/' ), 'plugins/baza-helper/' );
	}

	/** A path coming from an archive, safe to join onto wp-content (no traversal). */
	public static function safe_rel( string $rel ): ?string {
		$rel = str_replace( '\\', '/', $rel );
		if ( '' === $rel || false !== strpos( $rel, "\0" ) || '/' === $rel[0] || preg_match( '#(^|/)\.\.(/|$)#', $rel ) || preg_match( '#^[a-zA-Z]:#', $rel ) ) {
			return null;
		}
		return $rel;
	}

	/** The flag that puts the site in "restoring" mode while an import runs. */
	private static function lock_file(): string {
		return self::root() . '/import.lock';
	}

	public static function lock( string $job_id ): void {
		self::dir();
		file_put_contents( self::lock_file(), wp_json_encode( array( 'job' => $job_id, 't' => time() ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Our own flag file.
	}

	public static function unlock(): void {
		if ( is_file( self::lock_file() ) ) {
			wp_delete_file( self::lock_file() );
		}
	}

	/** The id of the running import, or null when none is (a flag untouched for an hour is stale). */
	public static function locked_job(): ?string {
		$file = self::lock_file();
		if ( ! is_file( $file ) || time() - (int) filemtime( $file ) > HOUR_IN_SECONDS ) {
			return null;
		}
		$data = json_decode( (string) baza_helper_read_file( $file ), true );
		return is_array( $data ) && ! empty( $data['job'] ) ? (string) $data['job'] : null;
	}
}
