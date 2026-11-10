<?php
namespace BazaHelper\ImageFormats;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/** Non-autoloaded, indexed URL records. HTML lookups are batched; no site-wide manifest load. */
final class Results {
	private $prefix;
	private $cache = array();
	public function __construct( string $prefix = MAP_PREFIX ) {
		$this->prefix = $prefix; }
	public function put( string $url, array $record ): void {
		$key = Paths::key( $url );
		if ( $key === '' ) {
			return; }
		unset( $this->cache[ $key ] );
		update_option( $this->prefix . $key, wp_json_encode( $record ), false );
		$id = absint( $record['attachment_id'] ?? 0 );
		if ( $id ) {
			$index         = json_decode( (string) get_option( $this->prefix . 'ids_' . $id, '{}' ), true ) ?: array();
			$index[ $key ] = true;
			update_option( $this->prefix . 'ids_' . $id, wp_json_encode( $index ), false );
		}
	}
	public function many( array $urls ): array {
		global $wpdb;
		$names  = array();
		$wanted = array();
		foreach ( array_unique( $urls ) as $url ) {
			$key = Paths::key( (string) $url );
			if ( $key === '' ) {
				continue; }
			$wanted[ $key ] = true;
			if ( ! array_key_exists( $key, $this->cache ) ) {
				$names[ $this->prefix . $key ] = $key;
				$this->cache[ $key ]           = null; }
		}
		foreach ( array_chunk( array_keys( $names ), 80 ) as $chunk ) {
			$placeholders = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );
			// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQLPlaceholders,WordPress.DB.PreparedSQL -- Placeholders are generated for prepare(); no API reads these option rows in bulk.
			$rows         = $wpdb->get_results( $wpdb->prepare( "SELECT option_name,option_value FROM {$wpdb->options} WHERE option_name IN ($placeholders)", $chunk ), ARRAY_A );
			// phpcs:enable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQLPlaceholders,WordPress.DB.PreparedSQL
			foreach ( $rows as $row ) {
				$record = json_decode( $row['option_value'], true );
				if ( is_array( $record ) && $this->ready( $record ) ) {
					if ( ! empty( $record['_retimed'] ) ) {
						unset( $record['_retimed'] );
						update_option( $row['option_name'], wp_json_encode( $record ), false ); }
					$this->cache[ $names[ $row['option_name'] ] ] = $record; }
			}
		}
		return array_filter( array_intersect_key( $this->cache, $wanted ), 'is_array' );
	}
	public function get( string $url ): array {
		$records = $this->many( array( $url ) );
		return $records[ Paths::key( $url ) ] ?? array(); }
	private function ready( array &$record ): bool {
		$source = (string) ( $record['source'] ?? '' );
		if ( ! Paths::source_allowed( $source ) || ! is_file( $source ) || (int) filesize( $source ) !== (int) ( $record['bytes'] ?? 0 ) ) {
			return false; }
		if ( (int) filemtime( $source ) !== (int) ( $record['mtime'] ?? 0 ) ) {
			// Uploading a theme again gives every picture a new modification time. When the content is the same (the record has its md5), the copies stay
			// valid and the record takes the new time. A record made before the md5 existed (same size, other time) is taken once and gets its md5 now; a
			// file whose content changed is stale.
			$md5 = (string) ( $record['md5'] ?? '' );
			$now = (string) md5_file( $source );
			if ( '' !== $md5 && $now !== $md5 ) {
				return false; }
			$record['md5']      = $now;
			$record['mtime']    = (int) filemtime( $source );
			$record['_retimed'] = true; }
		$id = absint( $record['attachment_id'] ?? 0 );
		if ( $id && ! Manager::public_attachment( $id ) ) {
			return false; }
		foreach ( (array) ( $record['formats'] ?? array() ) as $format => $data ) {
			if ( ! is_array( $data ) ) {
				unset( $record['formats'][ $format ] );
				continue; }
			$file                                = $data['file'] ?? '';
			$url                                 = is_string( $data['url'] ?? null ) ? baza_helper_asset_url( esc_url_raw( $data['url'], array( 'http', 'https' ) ) ) : '';
			$record['formats'][ $format ]['url'] = $url;
			if ( ! in_array( $format, array( 'webp', 'avif' ), true ) || strpos( $url, Paths::url() . '/images/' ) !== 0 || ! is_string( $file ) || ! Paths::within( $file, Paths::root() ) || ! is_file( $file ) ) {
				unset( $record['formats'][ $format ] ); }
		}
		return ! empty( $record['formats'] );
	}
	public function remove_attachment( int $id ): void {
		$keys = json_decode( (string) get_option( $this->prefix . 'ids_' . $id, '{}' ), true ) ?: array();
		foreach ( array_keys( $keys ) as $key ) {
			if ( ! preg_match( '/^[a-f0-9]{64}$/', $key ) ) {
				continue; }
			$name   = $this->prefix . $key;
			$record = json_decode( (string) get_option( $name, '{}' ), true );
			if ( ! is_array( $record ) || absint( $record['attachment_id'] ?? 0 ) !== $id ) {
				continue; }
			foreach ( $record['formats'] ?? array() as $data ) {
				if ( Paths::within( (string) ( $data['file'] ?? '' ), Paths::root() ) ) {
					wp_delete_file( $data['file'] ); }
			}
			delete_option( $name );
		}
		delete_option( $this->prefix . 'ids_' . $id );
	}
}
