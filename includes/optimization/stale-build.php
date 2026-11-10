<?php
/**
 * Stale build detector: a compiled stylesheet or script that is older than the source it is made from.
 *
 * A theme or plugin that is built (Sass, Less, TypeScript, a bundler) keeps its sources next to the result. When a source file was changed after the compiled file
 * was written, the page still serves the old build: a font that was removed from the source is still declared, a fixed rule is still the old one.
 * The advisor names such files so the build can be run and uploaded again. Only files of this site's wp-content are looked at, and only the
 * sources the compiled file is known to come from (its source map, or the file of the same name).
 *
 * @package BazaHelper
 */

namespace BazaHelper\Optimization;

defined( 'ABSPATH' ) || exit;

final class StaleBuild {

	/** The sources a compiled file can come from, by what it is: a stylesheet from Sass or Less, a script from TypeScript or JSX (a script is never judged by a style source). */
	private const SOURCES = array(
		'css' => array( 'scss', 'sass', 'less', 'styl' ),
		'js'  => array( 'ts', 'tsx', 'jsx', 'mjs', 'coffee' ),
	);
	private const SLACK   = 120;

	/**
	 * The stylesheets and scripts linked in a page that are older than their sources.
	 *
	 * @param string $html The page.
	 * @return array<int,array{file:string,built:int,source:string,changed:int}>
	 */
	public static function scan( string $html ): array {
		$out = array();
		if ( ! preg_match_all( '/<(?:link|script)\b[^>]*>/i', $html, $tags ) ) {
			return $out;
		}
		$seen = array();
		foreach ( $tags[0] as $tag ) {
			if ( ! preg_match( '/\b(?:href|src)\s*=\s*["\']([^"\']+)["\']/i', $tag, $m ) ) {
				continue;
			}
			$path = self::path( html_entity_decode( $m[1] ) );
			if ( '' === $path || isset( $seen[ $path ] ) || ! preg_match( '/\.(?:css|js)$/i', $path ) ) {
				continue;
			}
			$seen[ $path ] = true;
			$found         = self::newer_source( $path, strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ) );
			if ( $found ) {
				$out[] = array(
					'file'    => basename( $path ),
					'built'   => (int) filemtime( $path ),
					'source'  => $found['name'],
					'changed' => $found['time'],
				);
			}
			if ( count( $out ) >= 5 ) {
				break;
			}
		}
		return $out;
	}

	/** The file behind an address of this site's wp-content ('' for anything else, a missing file or a minified copy of a file that has no source nearby). */
	private static function path( string $url ): string {
		$content = content_url();
		if ( 0 === strpos( $url, '//' ) ) {
			$url = 'https:' . $url;
		}
		if ( ! preg_match( '~^https?://~', $url ) ) {
			$url = home_url( '/' . ltrim( $url, '/' ) );
		}
		if ( 0 !== strpos( $url, $content ) ) {
			return '';
		}
		$relative = rawurldecode( (string) strtok( substr( $url, strlen( $content ) ), '?#' ) );
		if ( false !== strpos( $relative, '..' ) ) {
			return '';
		}
		$path = baza_helper_content_dir() . $relative;
		return is_file( $path ) ? $path : '';
	}

	/**
	 * The source file a compiled one was made from, when it was changed after the compiled file was written. The sources are named by the source map
	 * beside the file (`style.css.map`, its `sources` list) when there is one; else by the name: `app.min.js` from `app.ts` in its folder, the one above
	 * or the `src`, `scss` and `sass` folders next to them. Nothing else in the folder is judged, so an unrelated file never makes a build look old.
	 *
	 * @return array{name:string,time:int}|null
	 */
	private static function newer_source( string $path, string $type ): ?array {
		$built = (int) filemtime( $path );
		$kinds = self::SOURCES[ $type ] ?? array();
		if ( ! $kinds ) {
			return null;
		}
		$files = array();
		$map   = $path . '.map';
		if ( is_file( $map ) && filesize( $map ) < 3000000 ) {
			$json = json_decode( (string) baza_helper_read_file( $map ), true );
			foreach ( array_slice( (array) ( $json['sources'] ?? array() ), 0, 400 ) as $source ) {
				$source = (string) preg_replace( '~^(?:webpack:)?/+~', '', (string) $source );
				if ( '' !== $source && false === strpos( $source, 'node_modules' ) ) {
					$files[] = dirname( $path ) . '/' . ltrim( (string) ( $json['sourceRoot'] ?? '' ), '/' ) . '/' . $source;
					$files[] = dirname( $path ) . '/' . $source;
				}
			}
		}
		$stem = (string) preg_replace( '/\.min$/', '', pathinfo( $path, PATHINFO_FILENAME ) );
		$dir  = dirname( $path );
		foreach ( array( $dir, dirname( $dir ), dirname( $dir ) . '/src', dirname( $dir ) . '/scss', dirname( $dir ) . '/sass', $dir . '/src', $dir . '/scss' ) as $folder ) {
			foreach ( $kinds as $ext ) {
				$files[] = $folder . '/' . $stem . '.' . $ext;
				$files[] = $folder . '/_' . $stem . '.' . $ext;
			}
		}
		$newest = null;
		foreach ( array_unique( $files ) as $file ) {
			$real = realpath( $file );
			if ( false === $real || ! is_file( $real ) || false === strpos( wp_normalize_path( $real ), '/wp-content/' ) ) {
				continue;
			}
			$time = (int) filemtime( $real );
			if ( $time > $built + self::SLACK && ( null === $newest || $time > $newest['time'] ) ) {
				$newest = array( 'name' => basename( $real ), 'time' => $time );
			}
		}
		return $newest;
	}
}
