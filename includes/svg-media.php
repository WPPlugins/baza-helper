<?php
/** Upload static SVG artwork through the theme's established strict sanitizer. */
if ( ! defined( 'ABSPATH' ) ) {
	exit; }

add_filter(
	'upload_mimes',
	static function ( array $mimes ): array {
		if ( current_user_can( 'upload_files' ) ) {
			$mimes['svg'] = 'image/svg+xml'; }
		return $mimes;
	}
);

if ( ! function_exists( 'baza_helper_svg_prepare_upload' ) ) {
	/**
	 * Checks and cleans an uploaded SVG (also used by Replace image): scripts and external resources are refused, the size is fixed.
	 *
	 * @param array $file The upload: name, tmp_name, error ...
	 * @return array The same array, with an error text when the SVG cannot be used.
	 */
	function baza_helper_svg_prepare_upload( array $file ): array {
		if ( strtolower( pathinfo( $file['name'] ?? '', PATHINFO_EXTENSION ) ) !== 'svg' ) {
			return $file; }
		if ( ! current_user_can( 'upload_files' ) || empty( $file['tmp_name'] ) || ! is_file( $file['tmp_name'] ) || filesize( $file['tmp_name'] ) > 262144 ) {
			$file['error'] = __( 'This SVG cannot be uploaded.', 'baza-helper' );
			return $file;
		}
		$source = baza_helper_read_file( $file['tmp_name'] );
		$clean  = is_string( $source ) ? \BazaHelper\SiteIdentity\Svg::sanitize( $source ) : new WP_Error( 'svg_read' );
		if ( is_wp_error( $clean ) ) {
			$file['error'] = __( 'Use a static SVG with paths and shapes; scripts and external resources are blocked.', 'baza-helper' );
			return $file;
		}
		$vector = new DOMDocument();
		if ( ! $vector->loadXML( $clean, LIBXML_NONET ) ) {
			$file['error'] = __( 'Invalid SVG.', 'baza-helper' );
			return $file; }
		$box   = preg_split( '/[\s,]+/', trim( $vector->documentElement->getAttribute( 'viewBox' ) ) );
		$ratio = min( 100, max( 0.01, (float) $box[2] / (float) $box[3] ) );
		// The size the artwork was drawn with (plain numbers or px, within 1 to 512) is kept; a file without one, or with a percentage or a larger size, is fitted into a 512 box.
		// The sanitizer has already fitted the size into a square, so the drawing's own size is read from the file as it was uploaded.
		$drawn = new DOMDocument();
		$root  = is_string( $source ) && $drawn->loadXML( $source, LIBXML_NONET ) && $drawn->documentElement ? $drawn->documentElement : null;
		$own_w = $root && preg_match( '/^\s*(\d+(?:\.\d+)?)\s*(?:px)?\s*$/i', $root->getAttribute( 'width' ), $w ) ? (float) $w[1] : 0.0;
		$own_h = $root && preg_match( '/^\s*(\d+(?:\.\d+)?)\s*(?:px)?\s*$/i', $root->getAttribute( 'height' ), $h ) ? (float) $h[1] : 0.0;
		if ( $own_w >= 1 && $own_h >= 1 && $own_w <= 512 && $own_h <= 512 ) {
			$vector->documentElement->setAttribute( 'width', (string) round( $own_w ) );
			$vector->documentElement->setAttribute( 'height', (string) round( $own_h ) );
		} else {
			$vector->documentElement->setAttribute( 'width', (string) round( min( 512, 512 * $ratio ) ) );
			$vector->documentElement->setAttribute( 'height', (string) round( min( 512, 512 / $ratio ) ) );
		}
		if ( false === file_put_contents( $file['tmp_name'], $vector->saveXML( $vector->documentElement ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Local file inside the plugin or uploads directory.
			$file['error'] = __( 'The SVG could not be prepared for upload.', 'baza-helper' );
		}
		return $file;
	}
}

add_filter( 'wp_handle_upload_prefilter', 'baza_helper_svg_prepare_upload' );
// A picture fetched by another plugin and put in the library (sideload) goes through the same cleaning as one that was uploaded.
add_filter( 'wp_handle_sideload_prefilter', 'baza_helper_svg_prepare_upload' );

add_filter(
	'wp_check_filetype_and_ext',
	static function ( array $data, string $file, string $filename ): array {
		if ( ! current_user_can( 'upload_files' ) || strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) ) !== 'svg' ) {
			return $data; }
		if ( ! is_file( $file ) ) {
			return $data; }
		// A file that is too big or that the cleaner refuses is not an SVG for the library at all (it used to be left to WordPress's own verdict).
		$refused = array(
			'ext'             => false,
			'type'            => false,
			'proper_filename' => false,
		);
		if ( filesize( $file ) > 262144 ) {
			return $refused; }
		$xml = baza_helper_read_file( $file );
		if ( ! is_string( $xml ) || is_wp_error( \BazaHelper\SiteIdentity\Svg::sanitize( $xml ) ) ) {
			return $refused; }
		return array(
			'ext'             => 'svg',
			'type'            => 'image/svg+xml',
			'proper_filename' => false,
		);
	},
	10,
	3
);

add_filter(
	'wp_generate_attachment_metadata',
	static function ( $metadata, int $attachment_id ) {
		if ( get_post_mime_type( $attachment_id ) !== 'image/svg+xml' ) {
			return $metadata; }
		$path = get_attached_file( $attachment_id );
		if ( ! $path || ! is_file( $path ) || filesize( $path ) > 262144 ) {
			return $metadata; }
		$xml = baza_helper_read_file( $path );
		if ( ! is_string( $xml ) || is_wp_error( \BazaHelper\SiteIdentity\Svg::sanitize( $xml ) ) ) {
			return $metadata; }
		$vector = new DOMDocument();
		if ( ! $vector->loadXML( $xml, LIBXML_NONET ) ) {
			return $metadata; }
		$width  = (int) $vector->documentElement->getAttribute( 'width' );
		$height = (int) $vector->documentElement->getAttribute( 'height' );
		if ( $width < 1 || $height < 1 ) {
			return $metadata; }
		return array_merge(
			is_array( $metadata ) ? $metadata : array(),
			array(
				'width'  => $width,
				'height' => $height,
				'file'   => _wp_relative_upload_path( $path ),
			)
		);
	},
	10,
	2
);
