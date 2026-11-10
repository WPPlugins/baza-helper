<?php
/**
 * Opt-in: merges the site's own stylesheets and scripts that WordPress prints one after another into a single file each.
 *
 * Conservative on purpose. It only runs for visitors who are not logged in, only merges files that sit on this site,
 * keeps the printing order, and leaves out anything whose meaning could change when merged: inline code attached to a
 * handle (wp_add_inline_*, wp_localize_script), conditional comments, other media types, `@import`, strict-mode files,
 * modules and handles the site owner chose to load separately. A run of merge-able handles that is interrupted by one that
 * is not becomes two files, so the order never changes.
 *
 * @package BazaHelper
 */

namespace BazaHelper\Optimization;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }

final class Combine {

	private const MAX_FILE  = 524288;
	private const MAX_TOTAL = 2097152;

	public static function boot(): void {
		add_filter( 'print_styles_array', array( self::class, 'styles' ), 9999 );
	}

	private static function active( string $option ): bool {
		if ( isset( $_GET['baza_helper_raw'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only switches merging off for the Elementor tab's scan.
			return false; }
		return ! is_admin() && ! is_user_logged_in() && ! Config::asset_conflict() && ! empty( Config::get()[ $option ] ) && ! is_customize_preview() && ! wp_doing_ajax();
	}

	/**
	 * Which printing pass this is: 0 while the head prints (`wp_head`), 1 while the footer prints (`wp_footer`), null anywhere else.
	 * WordPress runs the filter in BOTH passes and lists the footer scripts in the first one too (it only skips them there):
	 * merging those early would mark the originals as printed before the footer pass, which then finds neither them nor the
	 * merged file (it is not in the queue) - the scripts would vanish. So a pass only merges what it prints itself.
	 */
	private static function pass(): ?int {
		if ( doing_action( 'wp_head' ) ) {
			return 0; }
		if ( doing_action( 'wp_footer' ) ) {
			return 1; }
		return null;
	}

	/** Folder and URL of the merged files. */
	public static function root(): string {
		return trailingslashit( wp_upload_dir( null, false )['basedir'] ) . 'baza-helper-cache/combined';
	}

	public static function url(): string {
		return baza_helper_asset_url( trailingslashit( wp_upload_dir( null, false )['baseurl'] ) . 'baza-helper-cache/combined' );
	}

	/** The file on disk behind a local asset URL, or '' when it is not a plain file of this site. */
	public static function file( string $src ): string {
		if ( '' === $src ) {
			return '';
		}
		if ( 0 === strpos( $src, '//' ) ) {
			$src = ( is_ssl() ? 'https:' : 'http:' ) . $src;
		} elseif ( 0 === strpos( $src, '/' ) ) {
			$src = home_url( $src );
		}
		$parts = wp_parse_url( $src );
		$home  = wp_parse_url( home_url( '/' ) );
		if ( ! is_array( $parts ) || empty( $parts['path'] ) || strtolower( $parts['host'] ?? '' ) !== strtolower( $home['host'] ?? '' ) ) {
			return '';
		}
		$path = rawurldecode( $parts['path'] );
		if ( ! preg_match( '/\.(css|js)$/i', $path ) ) {
			return '';
		}
		foreach ( array(
			array( content_url( '/' ), baza_helper_content_dir() . '/' ),
			array( includes_url( '/' ), baza_helper_root_dir() . WPINC . '/' ),
		) as $map ) {
			$base = (string) wp_parse_url( $map[0], PHP_URL_PATH );
			if ( 0 === strpos( $path, $base ) ) {
				$file = $map[1] . substr( $path, strlen( $base ) );
				$real = realpath( $file );
				$root = realpath( rtrim( $map[1], '/' ) );
				if ( $real && $root && 0 === strpos( wp_normalize_path( $real ), trailingslashit( wp_normalize_path( $root ) ) ) && is_file( $real ) && filesize( $real ) <= self::MAX_FILE ) {
					return $real;
				}
			}
		}
		return '';
	}

	/** One merged stylesheet from a list of source files, put in the plugin's folder in uploads and named by its content (a new build is a new file); returns its URL or '' (nothing is changed then). */
	private static function write_css( array $files, string $content ): string {
		$root = self::root();
		if ( is_link( $root ) || ! wp_mkdir_p( $root ) || ! is_writable( $root ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- Local folder inside uploads.
			return '';
		}
		$name   = substr( hash( 'sha256', 'css|' . implode( '|', $files ) . '|' . $content ), 0, 32 ) . '.css';
		$output = $root . '/' . $name;
		if ( is_link( $output ) ) {
			return '';
		}
		if ( ! is_file( $output ) ) {
			if ( file_put_contents( $output, $content, LOCK_EX ) === false ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Local file inside the uploads directory.
				return '';
			}
			self::prune( $root, $name );
		}
		return trailingslashit( self::url() ) . $name;
	}


	/** The merged files in the folder: stylesheets, and in the self-hosted builds scripts as well. @return string[] */
	private static function merged_files( string $root ): array {
		$files = (array) glob( $root . '/*.css' );
		return $files;
	}

	/** Removes merged files older than $age seconds (new builds get new names, so only an old copy of an external cache can still use these). */
	public static function clear( int $age ): void {
		$root = self::root();
		if ( is_link( $root ) || ! is_dir( $root ) ) {
			return; }
		foreach ( self::merged_files( $root ) as $old ) {
			if ( is_file( $old ) && ! is_link( $old ) && filemtime( $old ) < time() - $age ) {
				wp_delete_file( $old ); }
		}
	}

	/** Merged files nobody asked for in a month are removed when a new one is written. */
	private static function prune( string $root, string $keep ): void {
		foreach ( self::merged_files( $root ) as $old ) {
			if ( basename( $old ) !== $keep && is_file( $old ) && filemtime( $old ) < time() - 30 * DAY_IN_SECONDS ) {
				wp_delete_file( $old );
			}
		}
	}

	/* ---- stylesheets -------------------------------------------------------------------------------------------- */

	/** Whether this handle's stylesheet may join a run; returns [ file, media ] or null. */
	private static function style_part( \WP_Styles $styles, string $handle, array $skip ): ?array {
		$style = $styles->registered[ $handle ] ?? null;
		if ( ! $style || ! is_string( $style->src ) || '' === $style->src || in_array( $handle, $skip, true ) ) {
			return null;
		}
		$extra = (array) $style->extra;
		if ( ! empty( $extra['group'] ) || ! empty( $extra['conditional'] ) || ! empty( $extra['alt'] ) || ! empty( $extra['title'] ) || ! empty( $extra['before'] ) || ( is_rtl() && ! empty( $extra['rtl'] ) ) ) {
			return null;
		}
		$src = Frontend::css( $style->src );
		// The converted-image stylesheet copy (WebP / AVIF in the CSS) replaces the file later, at print time; merge what would be printed.
		if ( class_exists( '\\BazaHelper\\ImageFormats\\Styles' ) ) {
			$src = \BazaHelper\ImageFormats\Styles::source( $src ); }
		$file = self::file( $src );
		$css  = '' === $file ? null : self::css_of( $file, $src );
		if ( null === $css ) {
			return null; }
		// The inline CSS a plugin added after the file (wp_add_inline_style) goes into the merged file right behind it, so the order of the
		// rules stays what the page would have printed; a run no longer breaks at every stylesheet that has such a line.
		$after = trim( implode( "\n", array_filter( array_map( 'strval', (array) ( $extra['after'] ?? array() ) ) ) ) );
		if ( '' !== $after ) {
			if ( preg_match( '/@import\b/i', $after ) || false !== stripos( $after, '</style' ) ) {
				return null; }
			$css .= "\n" . self::absolute_urls( $after, home_url( '/' ) );
		}
		// A stylesheet for one media type or width (woocommerce-smallscreen, print) joins the others inside an @media block, so it does not
		// break the run either.
		$media = trim( (string) ( $style->args ?: 'all' ) );
		if ( 'all' !== strtolower( $media ) ) {
			if ( ! preg_match( '/^[a-zA-Z0-9 :,()\-.\/]{1,120}$/', $media ) ) {
				return null; }
			$css = '@media ' . $media . " {\n" . $css . "\n}";
		}
		return array( $file, 'all', $css );
	}

	/** Rewrites url() to absolute addresses (the merged file lives somewhere else) and drops @charset and source-map notes. */
	private static function css_of( string $file, string $src ): ?string {
		$css = (string) baza_helper_read_file( $file );
		if ( '' === trim( $css ) || preg_match( '/@import\b/i', $css ) ) {
			return null;
		}
		$css = preg_replace( '/^\xEF\xBB\xBF/', '', $css );
		$css = preg_replace( '/@charset\s+[^;]*;/i', '', (string) $css );
		$css = preg_replace( '~/\*#\s*sourceMappingURL=[^*]*\*/~', '', (string) $css );
		return self::absolute_urls( (string) $css, $src );
	}

	/** url() made absolute against the address the CSS came from. */
	private static function absolute_urls( string $css, string $src ): string {
		return (string) preg_replace_callback(
			'~url\(\s*(?:"([^"\r\n]*)"|\'([^\'\r\n]*)\'|([^\)\s]*))\s*\)~i',
			static function ( $match ) use ( $src ) {
				$value = ( $match[1] ?? '' ) ?: ( ( $match[2] ?? '' ) ?: ( $match[3] ?? '' ) );
				if ( '' === $value || preg_match( '~^(?:[a-z][a-z0-9+.-]*:|//|#)~i', $value ) ) {
					return $match[0];
				}
				return 'url("' . esc_url_raw( \WP_Http::make_absolute_url( $value, $src ) ) . '")';
			},
			(string) $css
		);
	}

	/**
	 * Filter `print_styles_array`: the handles WordPress is about to print, in order.
	 *
	 * @param array $todo Handles.
	 */
	public static function styles( $todo ) {
		// Stylesheets are merged in the head only: the footer's "late" styles are listed there too and would be lost the same way.
		if ( ! is_array( $todo ) || count( $todo ) < 2 || 0 !== self::pass() || ! self::active( 'combine_css' ) ) {
			return $todo;
		}
		$styles = wp_styles();
		// Stylesheets that load after the first paint (listed in `defer_css_handles`) are merged with each other only, and the merged file
		// is marked deferred too: a run never mixes the two kinds, so the blocking file stays small and the deferred one stays non-blocking.
		$critical = Config::critical_active();
		$out      = array();
		$run      = array();
		$flush    = static function () use ( &$run, &$out, $styles ): void {
			if ( count( $run ) < 2 ) {
				foreach ( $run as $item ) {
					$out[] = $item['handle'];
				}
				$run = array();
				return;
			}
			$total = 0;
			$files = array();
			$body  = '';
			foreach ( $run as $item ) {
				$css = $item['css'];
				$total += strlen( $css );
				$files[] = $item['file'] . ':' . filemtime( $item['file'] );
				$body   .= "/* " . basename( $item['file'] ) . " */\n" . $css . "\n";
			}
			$url = ( '' !== $body && $total <= self::MAX_TOTAL ) ? self::write_css( $files, $body ) : '';
			if ( '' === $url ) {
				foreach ( $run as $item ) {
					$out[] = $item['handle'];
				}
				$run = array();
				return;
			}
			$new = 'baza-combined-css-' . substr( md5( $url ), 0, 8 );
			$styles->add( $new, $url, array(), null, $run[0]['media'] );
			if ( $run[0]['defer'] ) {
				$styles->add_data( $new, 'baza_helper_defer', true );
			}
			foreach ( $run as $item ) {
				$styles->done[] = $item['handle'];
			}
			$out[] = $new;
			$run   = array();
		};
		foreach ( $todo as $handle ) {
			$part  = self::style_part( $styles, (string) $handle, array() );
			$defer = $critical && Performance::is_deferred( (string) $handle );
			if ( null === $part || ( $run && ( $run[0]['media'] !== $part[1] || $run[0]['defer'] !== $defer ) ) ) {
				$flush();
			}
			if ( null === $part ) {
				$out[] = $handle;
				continue;
			}
			$run[] = array(
				'handle' => $handle,
				'file'   => $part[0],
				'media'  => $part[1],
				'css'    => $part[2],
				'defer'  => $defer,
			);
		}
		$flush();
		return $out;
	}

}
