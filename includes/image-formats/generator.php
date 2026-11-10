<?php
namespace BazaHelper\ImageFormats;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
final class Generator {
	/** The encode in progress (file, format, library): the worker's shutdown handler reads it to say which picture a PHP time or memory fatal belongs to. @var array<string,string> */
	private static array $current = array();

	/** @var callable|null Called with the encode about to start (file, format, library). */
	private static $watcher = null;

	public static function watch( ?callable $watcher ): void {
		self::$watcher = $watcher; }

	/** @return array<string,string> */
	public static function current(): array {
		return self::$current; }

	/** The pixel and time safety net. Bytes of PHP memory per pixel (picture in memory plus the encoder's own copy) for each format, and the fixed overhead. */
	private const MEMORY_PER_PIXEL = array(
		'webp' => 10,
		'avif' => 14,
	);
	private const MEMORY_BASE      = 25165824; // 24 MB for WordPress itself.
	private const ENCODE_SECONDS   = 120;

	/**
	 * What the editor needs, so a picture that cannot fit in memory is skipped with a clear instruction instead of killing the worker.
	 *
	 * @return array{needed:int,limit:int}|array Empty when it fits (or PHP has no limit).
	 */
	public static function memory_shortfall( int $width, int $height, string $format ): array {
		if ( function_exists( 'wp_raise_memory_limit' ) ) {
			wp_raise_memory_limit( 'image' ); }
		$limit = wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) );
		if ( $limit <= 0 ) {
			return array(); }
		$needed = (int) ( $width * $height * ( self::MEMORY_PER_PIXEL[ $format ] ?? 14 ) + self::MEMORY_BASE );
		return $needed + memory_get_usage() > $limit ? array(
			'needed' => $needed,
			'limit'  => $limit,
		) : array();
	}

	private static function megabytes( int $bytes ): string {
		return baza_helper_number( ceil( $bytes / 1048576 ) ) . ' MB'; }

	private static function format_label( string $format ): string {
		return 'avif' === $format ? 'AVIF' : 'WebP'; }

	/** One problem, in the shape the queue stores: a cause shared by many pictures (`message`, the thing to do) and what is specific to this one (`detail`). */
	private static function problem( string $code, string $format, string $detail = '' ): array {
		$messages = array(
			'memory'  => __( 'Not enough PHP memory to encode these pictures. Raise PHP memory_limit (or WP_MAX_MEMORY_LIMIT in wp-config.php) above the amount shown, or lower "Maximum source size".', 'baza-helper' ),
			'pixels'  => __( 'These pictures are larger than "Maximum source size". Raise that limit to convert them.', 'baza-helper' ),
			'verify'  => __( 'The image library wrote a file that failed the check, so it was not used. The original picture is untouched.', 'baza-helper' ),
			'commit'  => __( 'The finished copy could not be saved into uploads/baza-helper-image-formats. Check that the folder is writable.', 'baza-helper' ),
			'encode'  => __( 'The image library could not encode these pictures.', 'baza-helper' ),
			'engine'  => __( 'No image library on this server can write this format from these pictures.', 'baza-helper' ),
			'time'    => __( 'PHP stopped while encoding these pictures (time limit). Raise max_execution_time, or lower "Maximum source size" or the batch size.', 'baza-helper' ),
			'oom'     => __( 'PHP ran out of memory while encoding these pictures. Raise PHP memory_limit (or WP_MAX_MEMORY_LIMIT in wp-config.php) or lower "Maximum source size".', 'baza-helper' ),
			'crash'   => __( 'PHP stopped while encoding these pictures. Raise PHP memory_limit and max_execution_time, or lower "Maximum source size".', 'baza-helper' ),
			'path'    => __( 'The picture or the output folder is unavailable.', 'baza-helper' ),
			'type'    => __( 'Only supported, local raster images are converted.', 'baza-helper' ),
			'animated' => __( 'Animated images are preserved without conversion.', 'baza-helper' ),
		);
		return array(
			'code'    => $code,
			'format'  => $format,
			'message' => $messages[ $code ] ?? $messages['encode'],
			'detail'  => $detail,
		);
	}

	/** The problem as a plain line (for the single-picture screen and WP-CLI). */
	public static function problem_text( array $problem ): string {
		$label = '' !== (string) ( $problem['format'] ?? '' ) ? self::format_label( (string) $problem['format'] ) . ': ' : '';
		return $label . $problem['message'] . ( '' !== (string) $problem['detail'] ? ' (' . $problem['detail'] . ')' : '' );
	}

	public static function problem_for( string $code, string $format = '', string $detail = '' ): array {
		return self::problem( $code, $format, $detail ); }

	/** The libraries that can read this type and write this format, best first, minus the ones that already failed on this picture. @return string[] */
	private static function editors( string $mime, string $format, array $avoid = array() ): array {
		$found = array();
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Asks core's own filter which image libraries it would use (the same call core makes).
		foreach ( (array) apply_filters( 'wp_image_editors', array( 'WP_Image_Editor_Imagick', 'WP_Image_Editor_GD' ) ) as $class ) {
			if ( in_array( $class, $avoid, true ) ) {
				continue; }
			// A server without the Imagick extension makes WordPress's own Imagick check throw for some types: that editor simply is not available.
			try {
				if ( class_exists( $class ) && $class::test() && $class::supports_mime_type( $mime ) && $class::supports_mime_type( 'image/' . $format ) ) {
					$found[] = $class; }
			} catch ( \Throwable $error ) {
				continue; }
		}
		return $found;
	}

	/** Whether another image library than `$editor` can write this format from this type: a crash is retried with it. */
	public static function has_alternative( string $mime, string $format, string $editor ): bool {
		return (bool) self::editors( $mime, $format, array( $editor ) ); }

	/** GD cannot write WebP or AVIF from a palette (indexed, and grey) PNG: the file comes out empty. Such a picture is first turned into a true-colour copy, transparency kept. @return string The temporary copy, or '' when none is needed. */
	private static function flatten_palette( string $file, string $mime, string $head ): string {
		if ( 'image/png' !== $mime || strlen( $head ) < 26 || ! in_array( ord( $head[25] ), array( 0, 3 ), true ) || ! function_exists( 'imagecreatefrompng' ) || ! function_exists( 'imagepalettetotruecolor' ) ) {
			return ''; }
		$image = @imagecreatefrompng( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- GD warns about damaged files; the false result is handled.
		if ( ! $image ) {
			return ''; }
		$copy = Paths::root() . '/images/' . wp_generate_uuid4() . '.src.png';
		imagepalettetotruecolor( $image );
		imagealphablending( $image, false );
		imagesavealpha( $image, true );
		$written = imagepng( $image, $copy, 1 );
		imagedestroy( $image );
		return $written && is_file( $copy ) && filesize( $copy ) > 0 ? $copy : '';
	}

	/** Whether the file written by the encoder really is a WebP / AVIF picture: not empty, the right signature. @return string The reason it is not, or ''. */
	private static function verify( string $path, string $format ): string {
		clearstatcache( true, $path );
		if ( ! is_file( $path ) || filesize( $path ) < 32 ) {
			return __( 'the library wrote an empty file', 'baza-helper' ); }
		$head = (string) baza_helper_read_file( $path, 32 );
		if ( 'webp' === $format ? ( 'RIFF' !== substr( $head, 0, 4 ) || 'WEBP' !== substr( $head, 8, 4 ) ) : ( 'ftyp' !== substr( $head, 4, 4 ) || ! preg_match( '/avif|avis/', substr( $head, 8, 24 ) ) ) ) {
			return __( 'the file is not a valid image of this type', 'baza-helper' ); }
		return '';
	}

	/**
	 * Writes one copy: tries the usable libraries in turn (Imagick, then GD), so a picture one of them cannot handle is still converted.
	 *
	 * @return array{path:string}|array{problem:array}
	 */
	private static function encode( string $source, string $mime, string $format, int $quality, string $target, int $resize, array $avoid ): array {
		$editors = self::editors( $mime, $format, $avoid );
		if ( ! $editors ) {
			return array( 'problem' => self::problem( 'engine', $format ) ); }
		$last = array();
		foreach ( $editors as $class ) {
			$result = self::encode_with( $class, $source, $format, $quality, $target, $resize );
			if ( isset( $result['path'] ) ) {
				return $result; }
			$last = $result['problem'];
		}
		return array( 'problem' => $last );
	}

	private static function encode_with( string $class, string $source, string $format, int $quality, string $target, int $resize ): array {
		$selector       = static function () use ( $class ): array {
			return array( $class ); };
		$output_filter  = static function (): array {
			return array(); };
		// WordPress resets the quality to its default when the output type differs from the source type, so the chosen value also goes through its own filter.
		$quality_filter = static function () use ( $quality ): int {
			return $quality; };
		add_filter( 'wp_image_editors', $selector, PHP_INT_MAX );
		add_filter( 'wp_editor_set_quality', $quality_filter, PHP_INT_MAX );
		add_filter( 'image_editor_output_format', $output_filter, PHP_INT_MAX );
		$temporary       = Paths::root() . '/images/' . wp_generate_uuid4() . '.tmp.' . $format;
		self::$current   = array(
			'file'   => $source,
			'format' => $format,
			'editor' => $class,
		);
		if ( null !== self::$watcher ) {
			( self::$watcher )( self::$current ); }
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( self::ENCODE_SECONDS ); } // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,Squiz.PHP.DiscouragedFunctions.Discouraged -- Not allowed on some hosts; the time limit then stays as it is.
		try {
			$editor = wp_get_image_editor( $source );
			if ( is_wp_error( $editor ) ) {
				return array( 'problem' => self::problem( 'encode', $format, $editor->get_error_message() ) ); }
			$step = $editor->maybe_exif_rotate();
			if ( ! is_wp_error( $step ) && $resize > 0 ) {
				$step = $editor->resize( $resize, null, false ); }
			if ( ! is_wp_error( $step ) ) {
				$step = $editor->set_quality( $quality ); }
			if ( is_wp_error( $step ) ) {
				return array( 'problem' => self::problem( 'encode', $format, $step->get_error_message() ) ); }
			$saved = $editor->save( $temporary, 'image/' . $format );
			if ( is_wp_error( $saved ) ) {
				return array( 'problem' => self::problem( 'encode', $format, $saved->get_error_message() ) ); }
			$path = (string) $saved['path'];
			if ( ! Paths::within( $path, Paths::root() ) ) {
				return array( 'problem' => self::problem( 'verify', $format, __( 'the file was written outside the cache folder', 'baza-helper' ) ) ); }
			$reason = self::verify( $path, $format );
			if ( '' !== $reason ) {
				return array( 'problem' => self::problem( 'verify', $format, $reason ) ); }
			if ( ! rename( $path, $target ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Local file inside the plugin or uploads directory.
				return array( 'problem' => self::problem( 'commit', $format ) ); }
			return array( 'path' => $target );
		} catch ( \Throwable $error ) {
			return array( 'problem' => self::problem( 'encode', $format, sanitize_text_field( $error->getMessage() ) ) );
		} finally {
			self::$current = array();
			remove_filter( 'wp_image_editors', $selector, PHP_INT_MAX );
			remove_filter( 'wp_editor_set_quality', $quality_filter, PHP_INT_MAX );
			remove_filter( 'image_editor_output_format', $output_filter, PHP_INT_MAX );
			unset( $editor );
			if ( is_file( $temporary ) && Paths::within( $temporary, Paths::root() ) ) {
				wp_delete_file( $temporary ); }
		}
	}

	/** @return array|\WP_Error The record of the copies made, or an error when the picture was skipped as a whole. */
	public static function convert( string $file, string $url, array $settings, int $attachment_id = 0 ) {
		$fail = static function ( string $code, string $detail = '' ): \WP_Error {
			$problem = self::problem( $code, '', $detail );
			return new \WP_Error( 'baza_helper_image_' . $code, $problem['message'], $problem ); };
		if ( ! Paths::source_allowed( $file ) || ! Paths::mkdir() ) {
			return $fail( 'path' ); }
		$mime = wp_get_image_mime( $file );
		if ( ! in_array( $mime, array( 'image/jpeg', 'image/png', 'image/webp', 'image/avif' ), true ) ) {
			return $fail( 'type' ); }
		$info = wp_getimagesize( $file );
		if ( ! $info || $info[0] * $info[1] > $settings['max_megapixels'] * 1000000 ) {
			return $fail( 'pixels', $info ? sprintf( /* translators: 1: the picture's size in megapixels, 2: the limit in megapixels. */ __( '%1$s MP, limit %2$s MP', 'baza-helper' ), baza_helper_number( $info[0] * $info[1] / 1000000, 1 ), baza_helper_number( (float) $settings['max_megapixels'] ) ) : '' ); }
		$head = baza_helper_read_file( $file, 65536 );
		if ( ( $mime === 'image/webp' && strpos( $head, 'ANIM' ) !== false ) || ( $mime === 'image/png' && strpos( $head, 'acTL' ) !== false ) || ( $mime === 'image/avif' && strpos( substr( $head, 0, 64 ), 'avis' ) !== false ) ) {
			return $fail( 'animated' ); }
		$record       = array(
			'source'        => $file,
			'url'           => $url,
			'mtime'         => filemtime( $file ),
			'bytes'         => filesize( $file ),
			'md5'           => (string) md5_file( $file ), // A deploy that only touches the file (new modification time) does not turn the converted copies stale.
			'width'         => (int) $info[0],
			'attachment_id' => $attachment_id,
			'formats'       => array(),
			'skipped'       => array(),
			'errors'        => array(),
			'problems'      => array(),
		);
		$capabilities = Config::capabilities();
		$avoid_format = (array) ( $settings['avoid_formats'] ?? array() );
		$avoid_editor = (array) ( $settings['avoid_editors'] ?? array() );
		// A palette PNG is edited through a true-colour copy, deleted at the end.
		$flat   = self::flatten_palette( $file, $mime, (string) $head );
		$source = '' !== $flat ? $flat : $file;
		$fault  = static function ( array $problem ) use ( &$record ): void {
			$record['problems'][] = $problem;
			$record['errors'][]   = self::problem_text( $problem ); };
		try {
			foreach ( array( 'webp', 'avif' ) as $format ) {
				if ( empty( $settings[ $format ] ) || ! $capabilities[ $format ] || $mime === 'image/' . $format || in_array( $format, $avoid_format, true ) ) {
					continue; }
				$quality = (int) $settings[ $format . '_quality' ];
				$name    = hash( 'sha256', $file . '|' . $record['mtime'] . '|' . $record['bytes'] . '|' . $settings[ $format . '_quality' ] . '|' . $format ) . '.' . $format;
				$target  = Paths::root() . '/images/' . $name;
				// A copy that exists is reused unless the job was started as "regenerate all" (setting `force`).
				if ( ! is_file( $target ) || ! empty( $settings['force'] ) ) {
					$short = self::memory_shortfall( (int) $info[0], (int) $info[1], $format );
					if ( $short ) {
						$fault( self::problem( 'memory', $format, sprintf( /* translators: 1: memory the picture needs, 2: PHP memory limit. */ __( 'needs about %1$s, PHP allows %2$s', 'baza-helper' ), self::megabytes( $short['needed'] ), self::megabytes( $short['limit'] ) ) ) );
						continue; }
					$result = self::encode( $source, $mime, $format, $quality, $target, 0, $avoid_editor );
					if ( isset( $result['problem'] ) ) {
						$fault( $result['problem'] );
						continue; }
				}
				if ( ! is_file( $target ) ) {
					continue; }
				$bytes = filesize( $target );
				if ( $settings['only_smaller'] && $bytes >= $record['bytes'] ) {
					$record['skipped'][] = $format;
					if ( Paths::within( $target, Paths::root() ) ) {
						wp_delete_file( $target );
					} continue; }
				$size                         = wp_getimagesize( $target );
				$record['formats'][ $format ] = array(
					'file'   => $target,
					'url'    => Paths::url() . '/images/' . $name,
					'bytes'  => $bytes,
					'width'  => $size[0],
					'height' => $size[1],
				);
			}
			// A picture that is already WebP or AVIF has no converted copy, but a wide one still gets the phone-sized copy in its own format.
			$native = in_array( $mime, array( 'image/webp', 'image/avif' ), true );
			if ( $info[0] > self::MOBILE_FROM && ( ! empty( $record['formats'] ) || $native ) ) {
				$mobile = self::mobile( $file, $source, $mime, $settings, $info, $record );
				if ( $mobile ) {
					$record['mobile'] = $mobile; }
			}
		} finally {
			if ( '' !== $flat && Paths::within( $flat, Paths::root() ) ) {
				wp_delete_file( $flat ); }
		}
		return $record;
	}

	/** Phones need no 1920 px picture: a copy at MOBILE_WIDTH px wide, for the CSS rule that applies up to 767 px. Only formats smaller than the full-size copy are kept. */
	private const MOBILE_FROM  = 1000;
	private const MOBILE_WIDTH = 900;

	/** @return array{width:int,height:int,formats:array}|array */
	private static function mobile( string $file, string $source, string $mime, array $settings, array $info, array $record ): array {
		$out = array();
		foreach ( Config::delivery_formats() as $format ) {
			// The full-size copy to beat: the converted one, or the source itself when it is already in this format.
			$base = (int) ( $record['formats'][ $format ]['bytes'] ?? ( 'image/' . $format === $mime ? $record['bytes'] : 0 ) );
			if ( $base <= 0 ) {
				continue; }
			$quality = (int) $settings[ $format . '_quality' ];
			$name    = hash( 'sha256', $file . '|' . $record['mtime'] . '|' . $record['bytes'] . '|' . $settings[ $format . '_quality' ] . '|' . $format . '|m' . self::MOBILE_WIDTH ) . '.' . $format;
			$target  = Paths::root() . '/images/' . $name;
			if ( ! is_file( $target ) || ! empty( $settings['force'] ) ) {
				// The phone copy is a bonus: a picture that does not fit in memory simply has none.
				if ( self::memory_shortfall( (int) $info[0], (int) $info[1], $format ) ) {
					continue; }
				$result = self::encode( $source, $mime, $format, $quality, $target, self::MOBILE_WIDTH, (array) ( $settings['avoid_editors'] ?? array() ) );
				if ( isset( $result['problem'] ) ) {
					continue; }
			}
			if ( ! is_file( $target ) ) {
				continue; }
			$bytes = filesize( $target );
			if ( $bytes >= $base ) {
				if ( Paths::within( $target, Paths::root() ) ) {
					wp_delete_file( $target ); }
				continue; }
			$size = wp_getimagesize( $target );
			if ( ! $size ) {
				continue; }
			$out[ $format ] = array(
				'file'   => $target,
				'url'    => Paths::url() . '/images/' . $name,
				'bytes'  => $bytes,
				'width'  => $size[0],
				'height' => $size[1],
			);
		}
		return $out ? array( 'formats' => $out ) : array();
	}
}
