<?php
namespace BazaHelper\ImageFormats;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/** Static shadow stylesheets: original CSS/URLs remain untouched, no PHP CSS proxy on the frontend. */
final class Styles {
	public static function root(): string {
		return trailingslashit( Paths::uploads()['basedir'] ) . 'baza-helper-cache/css'; }
	public static function url(): string {
		return baza_helper_asset_url( trailingslashit( Paths::uploads()['baseurl'] ) . 'baza-helper-cache/css' ); }
	private static function mkdir(): bool {
		$root = self::root();
		return ! is_link( $root ) && wp_mkdir_p( $root ) && Paths::within( $root, Paths::uploads()['basedir'] ) && is_writable( $root ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- Local file inside the plugin or uploads directory.
	}
	public static function registered(): array {
		global $wpdb;
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( CSS_PREFIX ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads core option rows directly; there is no API for this lookup and no cache to invalidate.
		$urls  = array();
		foreach ( $names as $name ) {
			$record = json_decode( (string) get_option( $name, '{}' ), true );
			if ( ! empty( $record['source_url'] ) ) {
				$urls[] = $record['source_url']; }
		}
		foreach ( array( get_template_directory_uri() . '/assets/css/main.css', get_template_directory_uri() . '/assets/css/main.min.css', get_template_directory_uri() . '/packages/universal-landing/assets/widgets.css' ) as $url ) {
			if ( Paths::css_path( $url ) ) {
				$urls[] = $url; }
		}
		return array_values( array_unique( $urls ) );
	}
	public static function source( string $src ): string {
		if ( is_admin() || ! Config::get()['enabled'] || ! Config::get()['rewrite_css'] || strpos( $src, self::url() . '/' ) === 0 ) {
			return $src; }
		$file = Paths::css_path( $src );
		if ( $file === '' ) {
			return $src; }
		// A stylesheet is told by its address without ?ver=: each release or change gives a new one, and a record plus a file per version used to pile up for the same stylesheet.
		$key = CSS_PREFIX . hash( 'sha256', (string) strtok( $src, '?' ) );
		$old = json_decode( (string) get_option( $key, '{}' ), true );
		if ( is_array( $old ) && ( $old['mtime'] ?? 0 ) === filemtime( $file ) && ! empty( $old['file'] ) && Paths::within( $old['file'], self::root() ) && is_file( $old['file'] ) ) {
			return baza_helper_asset_url( $old['url'] ) . '?ver=' . filemtime( $old['file'] ); }
		update_option( $key, wp_json_encode( array( 'source_url' => $src ) ), false );
		if ( ! self::queued( $src ) ) {
			wp_schedule_single_event( time() + 3, 'baza_helper_image_css', array( $src ) ); }
		return $src;
	}
	/**
	 * Whether this stylesheet already waits for its task. A stylesheet is told by its address without the ?ver= part: each release or file change gives
	 * a new ?ver=, and one task per version used to pile up (dozens of tasks for the same file) on a site where WP-Cron is slow. At most 30 wait.
	 */
	private static function queued( string $src ): bool {
		$base  = strtok( $src, '?' );
		$count = 0;
		foreach ( (array) _get_cron_array() as $hooks ) {
			foreach ( (array) ( $hooks['baza_helper_image_css'] ?? array() ) as $event ) {
				++$count;
				if ( isset( $event['args'][0] ) && strtok( (string) $event['args'][0], '?' ) === $base ) {
					return true; }
			}
		}
		return $count >= 30;
	}
	public static function generate( string $url ): void {
		$file = Paths::css_path( $url );
		if ( $file === '' || filesize( $file ) > 2097152 || ! self::mkdir() ) {
			return; }
		$source = baza_helper_read_file( $file );
		if ( is_string( $source ) ) {
			$source = preg_replace( '~/\*[#@]\s*sourceMappingURL=.*?\*/~s', '', $source ); }
		if ( ! is_string( $source ) ) {
			return; }
		$rewriter = new Rewriter();
		// Relative resources must stay relative to the original stylesheet, not the cache folder.
		$absolute  = preg_replace_callback(
			'~url\(\s*(?:"([^"\r\n]*)"|\'([^\'\r\n]*)\'|([^\)\s]*))\s*\)~i',
			static function ( $match ) use ( $url ): string {
				$value = ( $match[1] ?? '' ) ?: ( ( $match[2] ?? '' ) ?: ( $match[3] ?? '' ) );
				if ( ! $value || preg_match( '~^(data:|#)~i', $value ) ) {
					return $match[0]; }
				return 'url("' . esc_url_raw( baza_helper_asset_url( \WP_Http::make_absolute_url( $value, $url ) ) ) . '")';
			},
			$source
		);
		$absolute  = preg_replace_callback(
			'~@import\s+(["\'])([^"\']+)\1~i',
			static function ( $match ) use ( $url ): string {
				return '@import "' . esc_url_raw( \WP_Http::make_absolute_url( $match[2], $url ) ) . '"';
			},
			$absolute
		);
		$optimized = self::optimized_rules( $absolute, $rewriter, $url );
		$output    = $absolute . ( $optimized ? "\n" . '@supports (background-image:image-set(url("") type("image/avif"))){' . $optimized . '}' : '' );
		$base      = (string) strtok( $url, '?' );
		$name      = hash( 'sha256', $base . '|' . filemtime( $file ) ) . '.css';
		$target    = self::root() . '/' . $name;
		$temp      = self::root() . '/' . wp_generate_uuid4() . '.tmp.css';
		if ( file_put_contents( $temp, $output, LOCK_EX ) !== false && rename( $temp, $target ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents,WordPress.WP.AlternativeFunctions.rename_rename -- Local file inside the plugin or uploads directory.
			// The copy this one replaces is not needed any more.
			$before = json_decode( (string) get_option( CSS_PREFIX . hash( 'sha256', $base ), '{}' ), true );
			if ( is_array( $before ) && ! empty( $before['file'] ) && $before['file'] !== $target && Paths::within( $before['file'], self::root() ) && is_file( $before['file'] ) ) {
				wp_delete_file( $before['file'] ); }
			update_option(
				CSS_PREFIX . hash( 'sha256', $base ),
				wp_json_encode(
					array(
						'source_url' => $base,
						'mtime'      => filemtime( $file ),
						'file'       => $target,
						'url'        => self::url() . '/' . $name,
					)
				),
				false
			); }
		if ( is_file( $temp ) && Paths::within( $temp, self::root() ) ) {
			wp_delete_file( $temp ); }
		self::prune();
	}
	/**
	 * Tidy up what older versions left: one record per stylesheet (the newest), no record for another ?ver= of the same address, and no file that
	 * no record points to (older than a day, so one that is just being written is safe). At most once an hour; returns the number of files removed.
	 */
	public static function prune( bool $force = false ): int {
		if ( ! $force && get_transient( 'baza_helper_css_pruned' ) ) {
			return 0; }
		set_transient( 'baza_helper_css_pruned', 1, HOUR_IN_SECONDS );
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( CSS_PREFIX ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$best = array();
		foreach ( (array) $rows as $row ) {
			$record = json_decode( (string) $row->option_value, true );
			$base   = is_array( $record ) ? (string) strtok( (string) ( $record['source_url'] ?? '' ), '?' ) : '';
			if ( '' === $base ) {
				continue; }
			$mtime = (int) ( $record['mtime'] ?? 0 );
			if ( ! isset( $best[ $base ] ) || $mtime > $best[ $base ]['mtime'] ) {
				$best[ $base ] = array( 'name' => $row->option_name, 'mtime' => $mtime, 'file' => (string) ( $record['file'] ?? '' ), 'source' => $base ); }
		}
		$keep = array();
		foreach ( (array) $rows as $row ) {
			$record = json_decode( (string) $row->option_value, true );
			$base   = is_array( $record ) ? (string) strtok( (string) ( $record['source_url'] ?? '' ), '?' ) : '';
			if ( '' !== $base && isset( $best[ $base ] ) && $best[ $base ]['name'] !== $row->option_name ) {
				delete_option( $row->option_name );
			}
		}
		foreach ( $best as $item ) {
			// The stylesheet itself is gone (a deleted post, a removed plugin): its record and copy go too, nothing will ask for them again.
			if ( '' === Paths::css_path( $item['source'] ) ) {
				delete_option( $item['name'] );
				continue; }
			if ( '' !== $item['file'] ) {
				$keep[ $item['file'] ] = true; }
		}
		$root    = self::root();
		$removed = 0;
		if ( is_dir( $root ) && ! is_link( $root ) ) {
			foreach ( (array) glob( $root . '/*.css' ) as $file ) {
				if ( ! isset( $keep[ $file ] ) && is_file( $file ) && Paths::within( $file, $root ) && filemtime( $file ) < time() - DAY_IN_SECONDS ) {
					wp_delete_file( $file );
					++$removed; }
			}
		}
		return $removed;
	}
	/** Split declarations without breaking data URLs, functions or quoted values. */
	public static function declarations( string $text ): array {
		$out    = array();
		$start  = 0;
		$depth  = 0;
		$quote  = '';
		$escape = false;
		for ( $i = 0, $length = strlen( $text ); $i < $length; $i++ ) {
			$char = $text[ $i ];
			if ( $escape ) {
				$escape = false;
				continue; }
			if ( $char === '\\' ) {
				$escape = true;
				continue; }
			if ( $quote ) {
				if ( $char === $quote ) {
					$quote = '';
				} continue; }
			if ( $char === '"' || $char === "'" ) {
				$quote = $char;
				continue; }
			if ( $char === '(' ) {
				++$depth;
			} elseif ( $char === ')' ) {
				--$depth; }
			if ( $char === ';' && $depth === 0 ) {
				$out[] = substr( $text, $start, $i - $start );
				$start = $i + 1; }
		}
		if ( $start < strlen( $text ) ) {
			$out[] = substr( $text, $start );
		} return $out;
	}
	/** Preserve at-rule context and duplicate only declarations with ready image alternatives. */
	public static function optimized_rules( string $css, Rewriter $rewriter, string $base = '' ): string {
		$out      = '';
		$boundary = 0;
		$quote    = '';
		$escape   = false;
		$comment  = false;
		for ( $i = 0, $length = strlen( $css ); $i < $length; $i++ ) {
			$char = $css[ $i ];
			if ( $comment ) {
				if ( $char === '*' && ( $css[ $i + 1 ] ?? '' ) === '/' ) {
					$comment = false;
					++$i;
				} continue; }
			if ( $escape ) {
				$escape = false;
				continue;
			} if ( $char === '\\' ) {
				$escape = true;
				continue; }
			if ( $quote ) {
				if ( $char === $quote ) {
					$quote = '';
				} continue; }
			if ( $char === '"' || $char === "'" ) {
				$quote = $char;
				continue; }
			if ( $char === '/' && ( $css[ $i + 1 ] ?? '' ) === '*' ) {
				$comment = true;
				++$i;
				continue; }
			if ( $char === ';' ) {
				$boundary = $i + 1;
				continue; }
			if ( $char !== '{' ) {
				continue; }
			$head = trim( preg_replace( '~/\*.*?\*/~s', '', substr( $css, $boundary, $i - $boundary ) ) );
			$end  = self::closing_brace( $css, $i );
			if ( $end === null ) {
				break; }
			$body        = substr( $css, $i + 1, $end - $i - 1 );
			$replacement = '';
			$phone       = '';
			if ( preg_match( '/^@(media|supports|container|scope|layer)\b/i', $head ) && ! preg_match( '/^@layer\s*$/i', $head ) ) {
				$replacement = self::optimized_rules( $body, $rewriter, $base ); } elseif ( strpos( $head, '@' ) !== 0 ) {
				foreach ( self::declarations( $body ) as $declaration ) {
					if ( ! preg_match( '/^\s*(background(?:-image)?|--[a-z0-9_-]+)\s*:(.*)$/is', $declaration, $parts ) ) {
						continue; }
					$value = $rewriter->css_values( $parts[2], $base );
					if ( $value !== $parts[2] ) {
						$replacement .= $parts[1] . ':' . $value . ';';
						$small        = $rewriter->css_values( $parts[2], $base, false, true );
						if ( $small !== $value ) {
							$phone .= $parts[1] . ':' . $small . ';'; }
					}
				}
				}
				if ( $replacement !== '' && $head !== '' ) {
					$out .= $head . '{' . $replacement . '}';
					// Phones get the smaller copy of a large picture: the same rule again, later, inside a phone-width media query.
					if ( $phone !== '' ) {
						$out .= '@media (max-width:767px){' . $head . '{' . $phone . '}}'; }
				}
				$i        = $end;
				$boundary = $end + 1;
		}
		return $out;
	}
	private static function closing_brace( string $css, int $start ): ?int {
		$depth   = 0;
		$quote   = '';
		$escape  = false;
		$comment = false;
		for ( $i = $start, $length = strlen( $css ); $i < $length; $i++ ) {
			$char = $css[ $i ];
			if ( $comment ) {
				if ( $char === '*' && ( $css[ $i + 1 ] ?? '' ) === '/' ) {
					$comment = false;
					++$i;
				} continue; }
			if ( $escape ) {
				$escape = false;
				continue;
			} if ( $char === '\\' ) {
				$escape = true;
				continue; }
			if ( $quote ) {
				if ( $char === $quote ) {
					$quote = '';
				} continue; }
			if ( $char === '"' || $char === "'" ) {
				$quote = $char;
				continue; }
			if ( $char === '/' && ( $css[ $i + 1 ] ?? '' ) === '*' ) {
				$comment = true;
				++$i;
				continue; }
			if ( $char === '{' ) {
				++$depth;
			} elseif ( $char === '}' && --$depth === 0 ) {
				return $i; }
		}
		return null;
	}
}
