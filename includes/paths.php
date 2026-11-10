<?php
/**
 * Where WordPress keeps its folders, asked in one place.
 *
 * The plugin reads (never writes outside uploads) the content folder and the root of the installation in a few places: the backup tool packs and
 * unpacks the content folder, the speed tools turn the address of a stylesheet or a picture into its file, the security check looks for the
 * default readme. WordPress has no function that returns these two folders, so the constants are read here, once, and everything else asks these
 * functions. Files this plugin writes go to the uploads folder from wp_upload_dir(), in a folder named after the plugin.
 *
 * @package BazaHelper
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'baza_helper_content_dir' ) ) {
	/** The content folder of the site, without a slash at the end. */
	function baza_helper_content_dir(): string {
		return untrailingslashit( wp_normalize_path( WP_CONTENT_DIR ) );
	}
}

if ( ! function_exists( 'baza_helper_root_dir' ) ) {
	/** The folder WordPress is installed in, with a slash at the end. */
	function baza_helper_root_dir(): string {
		return trailingslashit( wp_normalize_path( ABSPATH ) );
	}
}

if ( ! function_exists( 'baza_helper_plugins_dir' ) ) {
	/** The folder this plugin sits in (the plugins folder), without a slash at the end: derived from the plugin's own location. */
	function baza_helper_plugins_dir(): string {
		return untrailingslashit( wp_normalize_path( dirname( untrailingslashit( BAZA_HELPER_DIR ) ) ) );
	}
}

if ( ! function_exists( 'baza_helper_read_file' ) ) {
	/**
	 * The text of a local file (never an address), whole or only its first bytes.
	 *
	 * @param string $path  Path of a file on this server.
	 * @param int    $limit How many bytes to read at most; 0 reads the whole file.
	 * @return string The text, or an empty string when the file cannot be read.
	 */
	function baza_helper_read_file( string $path, int $limit = 0 ): string {
		if ( '' === $path || false !== strpos( $path, '://' ) || ! is_file( $path ) || ! is_readable( $path ) ) {
			return '';
		}
		if ( $limit > 0 ) {
			$handle = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Reads the first bytes of a local file.
			if ( ! $handle ) {
				return '';
			}
			$text = (string) fread( $handle, $limit ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Same local file.
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Same local file.
			return $text;
		}
		if ( ! class_exists( 'WP_Filesystem_Direct' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
		}
		$text = ( new WP_Filesystem_Direct( null ) )->get_contents( $path );
		return is_string( $text ) ? $text : '';
	}
}
