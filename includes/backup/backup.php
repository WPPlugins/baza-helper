<?php
/**
 * Backup, import and export of the whole site: ajax actions, downloads and the "restoring" gate.
 *
 * @package BazaHelper
 */

namespace BazaHelper\Backup;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-store.php';
require_once __DIR__ . '/class-replacer.php';
require_once __DIR__ . '/class-exporter.php';
require_once __DIR__ . '/class-importer.php';

final class Controller {

	public const NONCE = 'baza_helper_backup';

	public static function boot(): void {
		add_action( 'init', array( self::class, 'gate' ), 0 );
		add_action( 'admin_notices', array( self::class, 'inactive_notice' ) );

		$admin = array( 'export_start', 'export_step', 'upload', 'inspect', 'import_start', 'delete', 'folder' );
		foreach ( $admin as $action ) {
			add_action( 'wp_ajax_baza_helper_backup_' . $action, array( self::class, 'ajax_' . $action ) );
		}
		// An import replaces the users table, so its later steps are authorised by the job's own token.
		add_action( 'wp_ajax_baza_helper_backup_import_step', array( self::class, 'ajax_import_step' ) );
		add_action( 'wp_ajax_nopriv_baza_helper_backup_import_step', array( self::class, 'ajax_import_step' ) );
		add_action( 'admin_post_baza_helper_backup_download', array( self::class, 'download' ) );
	}

	/** Tells which plugins an import switched off because this server's PHP is older than they ask for; goes away once they run here (PHP updated) or are active again. */
	public static function inactive_notice(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		$list = get_option( Importer::INACTIVE, array() );

		if ( ! is_array( $list ) || ! $list ) {
			return;
		}

		$active = (array) get_option( 'active_plugins', array() );
		$rows   = array();

		foreach ( $list as $plugin => $need ) {
			if ( ! in_array( $plugin, $active, true ) && version_compare( PHP_VERSION, (string) $need, '<' ) && is_file( WP_PLUGIN_DIR . '/' . $plugin ) ) {
				$rows[] = '<code>' . esc_html( dirname( (string) $plugin ) ) . '</code> (' . esc_html( sprintf( /* translators: %s: PHP version a plugin asks for. */ __( 'needs PHP %s', 'baza-helper' ), (string) $need ) ) . ')';
			}
		}

		if ( ! $rows ) {
			delete_option( Importer::INACTIVE );

			return;
		}

		/* translators: 1: the plugins, 2: PHP version of this server. */
		echo '<div class="notice notice-warning"><p>' . wp_kses( sprintf( __( 'The import switched off plugins that ask for a newer PHP than this server runs (PHP %2$s): %1$s. Update PHP, then switch them on.', 'baza-helper' ), implode( ', ', $rows ), PHP_VERSION ), array( 'code' => array() ) ) . '</p></div>';
	}

	/** While an import runs, only its own steps are served. */
	public static function gate(): void {
		if ( null === Store::locked_job() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing -- Only reading which action is requested; the step checks its token.
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
		if ( wp_doing_ajax() && 'baza_helper_backup_import_step' === $action ) {
			return;
		}
		if ( wp_doing_cron() ) {
			exit;
		}
		status_header( 503 );
		header( 'Retry-After: 120' );
		wp_die( esc_html__( 'This site is being restored from a backup. Please come back in a few minutes.', 'baza-helper' ), esc_html__( 'Restoring', 'baza-helper' ), array( 'response' => 503 ) );
	}

	private static function authorize(): void {
		if ( ! \BazaHelper\Access::can() ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'baza-helper' ) ), 403 );
		}
		check_ajax_referer( self::NONCE, 'nonce' );
	}

	/** Seconds one request may work for: well inside the server's limit. */
	private static function deadline(): float {
		$limit  = (int) ini_get( 'max_execution_time' );
		$budget = $limit > 0 ? min( 10, max( 2, $limit * 0.4 ) ) : 10;
		return microtime( true ) + $budget;
	}

	private static function text( string $key ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in self::authorize() or by the job token.
		return isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
	}

	public static function download_url( string $file ): string {
		// Plain "&" (wp_nonce_url would return "&amp;", which is wrong inside JSON); callers escape it for HTML.
		return add_query_arg(
			array(
				'action'   => 'baza_helper_backup_download',
				'file'     => rawurlencode( $file ),
				'_wpnonce' => wp_create_nonce( 'baza_helper_backup_dl' ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/** @param array<string,mixed> $s State. @return array<string,mixed> */
	private static function summary( array $s, ?string $token = null ): array {
		$out = array(
			'id'       => $s['id'],
			'type'     => $s['type'],
			'phase'    => $s['phase'],
			'done'     => (bool) $s['done'],
			'error'    => (string) $s['error'],
			'progress' => 'import' === $s['type'] ? Importer::progress( $s ) : ( 'export' === $s['type'] ? Exporter::progress( $s ) : (int) ( $s['pct'] ?? 0 ) ),
		);
		if ( null !== $token ) {
			$out['token'] = $token;
		}
		if ( 'export' === $s['type'] && $s['done'] && ! $s['error'] ) {
			$out['archive']  = $s['archive'];
			$out['size']     = size_format( (int) ( $s['size'] ?? 0 ) );
			$out['download'] = self::download_url( $s['archive'] );
		}
		if ( 'fetch' === $s['type'] && $s['done'] && ! $s['error'] ) {
			$out['source'] = $s['result'];
		}
		if ( 'import' === $s['type'] && $s['done'] && ! $s['error'] ) {
			$out['replaced'] = (int) $s['replaced'];
			$out['skipped']  = (int) $s['skipped'];
			$out['files']    = (int) $s['written'];
			$out['login']    = wp_login_url();
		}
		return $out;
	}

	// ── Export ───────────────────────────────────────────────────────────────

	public static function ajax_export_start(): void {
		self::authorize();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in self::authorize().
		$parts = isset( $_POST['parts'] ) ? array_map( 'sanitize_key', \BazaHelper\Request::post_array( 'parts' ) ) : array();
		// phpcs:enable
		$db = '1' === self::text( 'db' );
		if ( ! $db && ! $parts ) {
			wp_send_json_error( array( 'message' => __( 'Choose what to include.', 'baza-helper' ) ) );
		}
		$job = Exporter::create(
			array(
				'db'    => $db,
				'parts' => $parts,
			),
			self::text( 'label' )
		);
		$s = Exporter::step( $job['state'], self::deadline() );
		wp_send_json_success( self::summary( $s ) );
	}

	public static function ajax_export_step(): void {
		self::authorize();
		$s = Store::load( self::text( 'id' ) );
		if ( ! $s || 'export' !== $s['type'] ) {
			wp_send_json_error( array( 'message' => __( 'This job no longer exists.', 'baza-helper' ) ), 404 );
		}
		$s = Exporter::step( $s, self::deadline() );
		wp_send_json_success( self::summary( $s ) );
	}

	// ── Getting an archive onto the server ────────────────────────────────────

	/** A name for a new incoming file that does not overwrite another. */
	private static function incoming_name( string $name ): string {
		$name = sanitize_file_name( $name );
		$ext  = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
		if ( ! in_array( $ext, array( 'bbcz', 'zip', 'sql' ), true ) ) {
			$name = ( '' === $name ? 'archive' : $name ) . '.zip';
		}
		$dir = Store::dir( 'incoming' );
		if ( file_exists( $dir . '/' . $name ) ) {
			$name = pathinfo( $name, PATHINFO_FILENAME ) . '-' . substr( bin2hex( random_bytes( 3 ) ), 0, 6 ) . '.' . pathinfo( $name, PATHINFO_EXTENSION );
		}
		return $name;
	}

	/** One slice of a file the browser is uploading. */
	public static function ajax_upload(): void {
		self::authorize();
		$uid    = self::text( 'uid' );
		$name   = self::text( 'name' );
		$offset = (int) self::text( 'offset' );
		$last   = '1' === self::text( 'last' );
		$ext    = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
		if ( ! Store::valid_id( $uid ) || ! in_array( $ext, array( 'bbcz', 'zip', 'sql' ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Only .zip and .sql files can be imported.', 'baza-helper' ) ), 400 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in self::authorize(); only the temporary path PHP made is used, and it is checked with is_uploaded_file().
		$tmp = (string) ( \BazaHelper\Request::file( 'chunk' )['tmp_name'] ?? '' );
		if ( '' === $tmp || ! is_uploaded_file( $tmp ) ) {
			wp_send_json_error( array( 'message' => __( 'The upload did not arrive. The file may be larger than the server allows per request.', 'baza-helper' ) ), 400 );
		}
		$part = Store::dir( 'incoming' ) . '/' . $uid . '.part';
		if ( 0 === $offset ) {
			wp_delete_file( $part );
		} elseif ( ! is_file( $part ) || (int) filesize( $part ) !== $offset ) {
			wp_send_json_error( array( 'message' => __( 'The upload went out of order. Try again.', 'baza-helper' ) ), 409 );
		}
		$in  = fopen( $tmp, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Reading the uploaded slice.
		$out = fopen( $part, 'ab' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Appending to our own part file.
		if ( ! $in || ! $out ) {
			wp_send_json_error( array( 'message' => __( 'Cannot write the file.', 'baza-helper' ) ), 500 );
		}
		stream_copy_to_stream( $in, $out );
		fclose( $in ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Uploaded slice.
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Part file.

		if ( ! $last ) {
			wp_send_json_success( array( 'done' => false ) );
		}
		$final = self::incoming_name( $name );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Finishing our own upload inside our folder.
		if ( ! rename( $part, Store::dir( 'incoming' ) . '/' . $final ) ) {
			wp_send_json_error( array( 'message' => __( 'Cannot save the file.', 'baza-helper' ) ), 500 );
		}
		wp_send_json_success(
			array(
				'done'   => true,
				'source' => 'incoming/' . $final,
			)
		);
	}


	// ── Import ───────────────────────────────────────────────────────────────

	public static function ajax_inspect(): void {
		self::authorize();
		$path = Importer::resolve( self::text( 'source' ) );
		if ( null === $path ) {
			wp_send_json_error( array( 'message' => __( 'Choose an archive first.', 'baza-helper' ) ) );
		}
		try {
			$info = Importer::inspect( $path );
		} catch ( \RuntimeException $e ) {
			wp_send_json_error( array( 'message' => $e->getMessage() ) );
		}
		$man = $info['manifest'];
		wp_send_json_success(
			array(
				'mode'     => $info['mode'],
				'size'     => size_format( $info['size'] ),
				'created'  => ! empty( $man['created'] ) ? \BazaHelper\Time::full( (int) strtotime( (string) $man['created'] ) ) : '',
				'site'     => (string) ( $man['home_url'] ?? '' ),
				'wp'       => (string) ( $man['wp_version'] ?? '' ),
				'tables'   => count( (array) ( $man['tables'] ?? array() ) ),
				'files'    => (int) ( $man['files'] ?? 0 ),
				'has_db'   => ! empty( $man['database_parts'] ) || 'sql' === $info['mode'],
				'has_files' => ! empty( $man['files'] ),
				'from'     => (string) ( $man['home_url'] ?? '' ),
				'to'       => home_url(),
				'warnings' => $info['warnings'],
			)
		);
	}

	public static function ajax_import_start(): void {
		self::authorize();
		try {
			$job = Importer::create(
				self::text( 'source' ),
				array(
					'db'    => '1' === self::text( 'db' ),
					'files' => '1' === self::text( 'files' ),
					'from'  => esc_url_raw( self::text( 'from' ) ),
					'to'    => esc_url_raw( self::text( 'to' ) ),
				)
			);
		} catch ( \RuntimeException $e ) {
			wp_send_json_error( array( 'message' => $e->getMessage() ) );
		}
		$s = Importer::step( $job['state'], self::deadline() );
		wp_send_json_success( self::summary( $s, $job['token'] ) );
	}

	/** Open to anyone holding the job's token: the login that started it may be gone by now. */
	public static function ajax_import_step(): void {
		$s     = Store::load( self::text_token( 'id' ) );
		$token = self::text_token( 'token' );
		if ( ! $s || 'import' !== $s['type'] || ! hash_equals( (string) $s['token_hash'], hash( 'sha256', $token ) ) ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'baza-helper' ) ), 403 );
		}
		$s = Importer::step( $s, self::deadline() );
		wp_send_json_success( self::summary( $s ) );
	}

	private static function text_token( string $key ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Authorised by the job token, compared with hash_equals().
		return isset( $_POST[ $key ] ) ? sanitize_key( wp_unslash( $_POST[ $key ] ) ) : '';
	}

	// ── Files ────────────────────────────────────────────────────────────────

	public static function ajax_delete(): void {
		self::authorize();
		$path = Importer::resolve( self::text( 'source' ) );
		if ( null === $path ) {
			wp_send_json_error( array( 'message' => __( 'File not found.', 'baza-helper' ) ), 404 );
		}
		wp_delete_file( $path );
		wp_send_json_success( array( 'message' => __( 'Deleted.', 'baza-helper' ) ) );
	}

	/** Where to put archives by FTP, as a path the administrator can use. */
	public static function ajax_folder(): void {
		self::authorize();
		wp_send_json_success( array( 'path' => Store::dir( 'incoming' ) ) );
	}

	public static function download(): void {
		if ( ! \BazaHelper\Access::can() ) {
			wp_die( esc_html__( 'Access denied.', 'baza-helper' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'baza_helper_backup_dl' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified by check_admin_referer() above.
		$file = isset( $_GET['file'] ) ? sanitize_file_name( wp_unslash( $_GET['file'] ) ) : '';
		$path = Importer::resolve( 'archives/' . $file );
		if ( null === $path ) {
			wp_die( esc_html__( 'File not found.', 'baza-helper' ), '', array( 'response' => 404 ) );
		}
		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="' . $file . '"' );
		header( 'Content-Length: ' . filesize( $path ) );
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Streaming one of our own archives.
		exit;
	}
}

Controller::boot();
