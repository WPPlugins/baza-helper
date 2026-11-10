<?php
namespace BazaHelper\SiteIdentity;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
final class Generator {
	public static function ico( array $pngs ): string {
		$header  = pack( 'vvv', 0, 1, count( $pngs ) );
		$entries = '';
		$body    = '';
		$offset  = 6 + 16 * count( $pngs );
		foreach ( $pngs as $size => $png ) {
			$entries .= pack( 'CCCCvvVV', $size, $size, 0, 0, 1, 32, strlen( $png ), $offset );
			$body    .= $png;
			$offset  += strlen( $png ); }
		return $header . $entries . $body;
	}
	public static function generate( string $source, string $directory, string $baseurl, string $background ) {
		if ( ! is_readable( $source ) || ! wp_mkdir_p( $directory ) || is_link( $directory ) ) {
			return new \WP_Error( 'icon_path', __( 'Icon output directory is unavailable.', 'baza-helper' ) ); }
		$info = wp_getimagesize( $source );
		if ( ! $info || min( $info[0], $info[1] ) < 512 || $info[0] * $info[1] > 24000000 ) {
			return new \WP_Error( 'icon_size', __( 'Use an image at least 512 × 512 pixels, up to 24 megapixels.', 'baza-helper' ) ); }
		$id      = wp_generate_uuid4();
		$records = array();
		$pngs    = array();
		$made    = array();
		$output  = static function (): array {
			return array();
		};
		add_filter( 'image_editor_output_format', $output, PHP_INT_MAX );
		try {
			foreach ( array( 512, 16, 32, 48, 64, 180, 192, 270 ) as $size ) {
				$editor = wp_get_image_editor( $source );
				if ( is_wp_error( $editor ) ) {
					throw new \RuntimeException( $editor->get_error_message() ); }
				$resized = $editor->resize( $size, $size, true );
				if ( is_wp_error( $resized ) ) {
					throw new \RuntimeException( $resized->get_error_message() ); }
				$file  = $directory . '/icon-' . $id . '-' . $size . '.png';
				$saved = $editor->save( $file, 'image/png' );
				if ( is_wp_error( $saved ) || $saved['mime-type'] !== 'image/png' ) {
					throw new \RuntimeException( __( 'PNG icon generation failed.', 'baza-helper' ) ); }
				$made[]           = $file;
				$records[ $size ] = array(
					'file' => $file,
					'url'  => trailingslashit( $baseurl ) . basename( $file ),
				);
				if ( in_array( $size, array( 16, 32, 48 ), true ) ) {
					$pngs[ $size ] = baza_helper_read_file( $file ); }
				unset( $editor );
			}
			$ico = $directory . '/favicon-' . $id . '.ico';
			if ( file_put_contents( $ico, self::ico( $pngs ), LOCK_EX ) === false ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Local file inside the plugin or uploads directory.
				throw new \RuntimeException( __( 'ICO generation failed.', 'baza-helper' ) ); }
			$made[]         = $ico;
			$records['ico'] = array(
				'file' => $ico,
				'url'  => trailingslashit( $baseurl ) . basename( $ico ),
			);
			$mask           = $directory . '/maskable-' . $id . '.png';
			if ( self::maskable( $records[512]['file'], $mask, $background ) ) {
				$made[]              = $mask;
				$records['maskable'] = array(
					'file' => $mask,
					'url'  => trailingslashit( $baseurl ) . basename( $mask ),
				); }
			return $records;
		} catch ( \Throwable $error ) {
			foreach ( $made as $file ) {
				wp_delete_file( $file ); }
			return new \WP_Error( 'icon_generation', sanitize_text_field( $error->getMessage() ) );
		} finally {
			remove_filter( 'image_editor_output_format', $output, PHP_INT_MAX ); }
	}
	public static function build( string $source, string $directory, string $url, array $settings, array $rasterized = array(), string $svg = '' ) {
		$result    = array();
		$temporary = array();
		$made      = array();
		$output    = static function (): array {
			return array();
		};
		add_filter( 'image_editor_output_format', $output, PHP_INT_MAX );
		try {
			foreach ( array( 'light', 'dark' ) as $mode ) {
				if ( $svg !== '' ) {
					$image = $rasterized[ $mode ] ?? ''; } else {
					$image = self::compose( $source, $settings, $mode );
					if ( is_wp_error( $image ) ) {
						throw new \RuntimeException( $image->get_error_message() );
					} $temporary[] = $image; }
					$icons = self::generate( $image, $directory, $url, $settings[ 'icon_background_' . $mode ] );
					if ( is_wp_error( $icons ) ) {
						throw new \RuntimeException( $icons->get_error_message() ); }
					foreach ( $icons as $record ) {
						$made[] = $record['file']; }
					$result[ $mode ] = $icons;
			}
			if ( $svg !== '' ) {
				$variants             = array(
					'light' => Svg::variant( $svg, $settings, 'light' ),
					'dark'  => Svg::variant( $svg, $settings, 'dark' ),
				);
			} else {
				$encode   = static function ( $file ) {
					return '<svg xmlns="http://www.w3.org/2000/svg" width="512" height="512" viewBox="0 0 512 512"><image width="512" height="512" href="data:image/png;base64,' . base64_encode( baza_helper_read_file( $file ) ) . '"/></svg>'; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Required for this feature.
				};
				$variants = array(
					'light' => $encode( $result['light'][64]['file'] ),
					'dark'  => $encode( $result['dark'][64]['file'] ),
				);
			}
			foreach ( $variants as $mode => $xml ) {
				$file = $directory . '/icon-' . wp_generate_uuid4() . '-' . $mode . '.svg';
				if ( file_put_contents( $file, $xml, LOCK_EX ) === false ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Local file inside the plugin or uploads directory.
					throw new \RuntimeException( __( 'SVG icon generation failed.', 'baza-helper' ) ); }
				$made[]                 = $file;
				$result['svg'][ $mode ] = array(
					'file' => $file,
					'url'  => trailingslashit( $url ) . basename( $file ),
				);
			}
			return $result;
		} catch ( \Throwable $error ) {
			foreach ( $made as $file ) {
				wp_delete_file( $file ); }
			return new \WP_Error( 'icon_generation', sanitize_text_field( $error->getMessage() ) );
		} finally {
			remove_filter( 'image_editor_output_format', $output, PHP_INT_MAX );
			foreach ( $temporary as $file ) {
				wp_delete_file( $file ); }
		}
	}
	private static function compose( string $source, array $settings, string $mode ) {
		$editor = wp_get_image_editor( $source );
		if ( is_wp_error( $editor ) ) {
			return $editor; }
		$resized = $editor->resize( 512, 512, true );
		if ( is_wp_error( $resized ) ) {
			return $resized; }
		$temp  = wp_tempnam( 'baza-helper-site-icon.png' );
		$saved = $editor->save( $temp, 'image/png' );
		if ( is_wp_error( $saved ) ) {
			wp_delete_file( $temp );
			return $saved; }
		$file = $saved['path'];
		try {
			if ( function_exists( 'imagecreatefrompng' ) ) {
				$image  = imagecreatefrompng( $file );
				$canvas = imagecreatetruecolor( 512, 512 );
				if ( ! $image || ! $canvas ) {
					return new \WP_Error( 'icon_decode', __( 'PNG icon generation failed.', 'baza-helper' ) ); }
				try {
					imagealphablending( $canvas, false );
					imagesavealpha( $canvas, true );
					$hex = ltrim( $settings[ 'icon_background_' . $mode ], '#' );
					if ( strlen( $hex ) === 3 ) {
						$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2]; }
					$color = imagecolorallocatealpha( $canvas, hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ), $settings[ 'transparent_' . $mode ] ? 127 : 0 );
					imagefill( $canvas, 0, 0, $color );
					imagealphablending( $canvas, true );
					$offset = (int) round( 512 * $settings['icon_padding'] / 100 );
					$size   = 512 - 2 * $offset;
					imagecopyresampled( $canvas, $image, $offset, $offset, 0, 0, $size, $size, 512, 512 );
					if ( ! imagepng( $canvas, $file ) ) {
						return new \WP_Error( 'icon_write', __( 'PNG icon generation failed.', 'baza-helper' ) ); }
				} finally {
					imagedestroy( $image );
					imagedestroy( $canvas ); }
			} elseif ( class_exists( 'Imagick' ) ) {
				$image  = new \Imagick( $file );
				$canvas = new \Imagick();
				try {
					$canvas->newImage( 512, 512, $settings[ 'transparent_' . $mode ] ? 'transparent' : $settings[ 'icon_background_' . $mode ], 'png' );
					$offset = (int) round( 512 * $settings['icon_padding'] / 100 );
					$size   = 512 - 2 * $offset;
					$image->resizeImage( $size, $size, \Imagick::FILTER_LANCZOS, 1 );
					$canvas->compositeImage( $image, \Imagick::COMPOSITE_OVER, $offset, $offset );
					$canvas->writeImage( $file );
				} finally {
					$image->clear();
					$canvas->clear();}
			} else {
				return new \WP_Error( 'icon_editor', __( 'Image processing is unavailable on this server.', 'baza-helper' ) ); }
			return $file;
		} finally {
			if ( $temp !== $file ) {
				wp_delete_file( $temp ); }
		}
	}
	private static function maskable( string $source, string $file, string $background ): bool {
		// Artwork stays within the central safe circle, including its square corners.
		$size   = 288;
		$offset = ( 512 - $size ) / 2;
		if ( class_exists( 'Imagick' ) ) {
			$canvas = new \Imagick();
			$image  = new \Imagick( $source );
			try {
				$canvas->newImage( 512, 512, $background, 'png' );
				$image->resizeImage( $size, $size, \Imagick::FILTER_LANCZOS, 1 );
				$canvas->compositeImage( $image, \Imagick::COMPOSITE_OVER, $offset, $offset );
				return $canvas->writeImage( $file ); } finally {
				$canvas->clear();
				$image->clear(); }
		}
		if ( ! function_exists( 'imagecreatefrompng' ) ) {
			return false; }
		$canvas = imagecreatetruecolor( 512, 512 );
		$image  = imagecreatefrompng( $source );
		if ( ! $canvas || ! $image ) {
			return false; }
		$hex = ltrim( $background, '#' );
		if ( strlen( $hex ) === 3 ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];}
		try {
			imagefill( $canvas, 0, 0, imagecolorallocate( $canvas, hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ) ) );
			imagecopyresampled( $canvas, $image, $offset, $offset, 0, 0, $size, $size, 512, 512 );
			return imagepng( $canvas, $file ); } finally {
			imagedestroy( $canvas );
			imagedestroy( $image ); }
	}
}
