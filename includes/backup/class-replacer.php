<?php
/**
 * Changes the site address inside database values without breaking them: plain text, JSON
 * (escaped slashes) and PHP-serialized data (string lengths are recounted byte by byte).
 *
 * @package BazaHelper
 */

namespace BazaHelper\Backup;

defined( 'ABSPATH' ) || exit;

final class Replacer {

	/**
	 * The strings to look for and what each becomes.
	 *
	 * @return array<string,string>
	 */
	public static function pairs( string $from, string $to, string $path_from = '', string $path_to = '' ): array {
		$from  = untrailingslashit( trim( $from ) );
		$to    = untrailingslashit( trim( $to ) );
		$pairs = array();

		if ( '' !== $from && $from !== $to ) {
			$pairs[ $from ] = $to;
			$alt            = 0 === strpos( $from, 'https://' ) ? 'http://' . substr( $from, 8 ) : ( 0 === strpos( $from, 'http://' ) ? 'https://' . substr( $from, 7 ) : '' );
			if ( '' !== $alt ) {
				$pairs[ $alt ] = $to;
			}
			$host_from = preg_replace( '#^https?:#', '', $from );
			$host_to   = preg_replace( '#^https?:#', '', $to );
			if ( 0 === strpos( (string) $host_from, '//' ) && 0 === strpos( (string) $host_to, '//' ) ) {
				$pairs[ $host_from ] = $host_to;
			}
		}
		$path_from = untrailingslashit( $path_from );
		$path_to   = untrailingslashit( $path_to );
		if ( '' !== $path_from && '' !== $path_to && $path_from !== $path_to ) {
			$pairs[ $path_from ] = $path_to;
		}

		// The same pairs as they appear inside JSON, where every slash is escaped.
		foreach ( $pairs as $a => $b ) {
			$ea = str_replace( '/', '\\/', $a );
			if ( $ea !== $a ) {
				$pairs[ $ea ] = str_replace( '/', '\\/', $b );
			}
		}
		return $pairs;
	}

	/** Whether the text holds anything to replace (cheap check before the real work). */
	public static function needs( string $value, array $pairs ): bool {
		foreach ( $pairs as $a => $unused ) {
			if ( false !== strpos( $value, (string) $a ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param array<string,string> $pairs Search => replacement.
	 * @return string|null The new value, or null when serialized data could not be rewritten safely.
	 */
	public static function value( string $value, array $pairs ): ?string {
		if ( ! self::needs( $value, $pairs ) ) {
			return $value;
		}
		if ( is_serialized( $value ) ) {
			return self::serialized( $value, $pairs );
		}
		return strtr( $value, $pairs );
	}

	/** A string found inside serialized data; it may itself be serialized data. */
	private static function text( string $str, array $pairs ): string {
		if ( ! self::needs( $str, $pairs ) ) {
			return $str;
		}
		if ( is_serialized( $str ) ) {
			$inner = self::serialized( $str, $pairs );
			return null === $inner ? $str : $inner;
		}
		return strtr( $str, $pairs );
	}

	/** Walk serialized data token by token, rewriting strings with their new lengths. */
	private static function serialized( string $s, array $pairs ): ?string {
		$out = '';
		$len = strlen( $s );
		$i   = 0;
		while ( $i < $len ) {
			$c = $s[ $i ];
			if ( 's' === $c && preg_match( '/\Gs:(\d+):"/', $s, $m, 0, $i ) ) {
				$n     = (int) $m[1];
				$start = $i + strlen( $m[0] );
				$str   = substr( $s, $start, $n );
				if ( strlen( $str ) !== $n || '";' !== substr( $s, $start + $n, 2 ) ) {
					return null;
				}
				$new  = self::text( $str, $pairs );
				$out .= 's:' . strlen( $new ) . ':"' . $new . '";';
				$i    = $start + $n + 2;
				continue;
			}
			if ( 'O' === $c && preg_match( '/\GO:(\d+):"/', $s, $m, 0, $i ) ) {
				$n     = (int) $m[1];
				$start = $i + strlen( $m[0] );
				$out  .= $m[0] . substr( $s, $start, $n );
				$i     = $start + $n;
				if ( ! preg_match( '/\G":\d+:\{/', $s, $m2, 0, $i ) ) {
					return null;
				}
				$out .= $m2[0];
				$i   += strlen( $m2[0] );
				continue;
			}
			if ( preg_match( '/\G(?:[ibd]:[^;]*;|N;|a:\d+:\{|\}|[rR]:\d+;)/', $s, $m, 0, $i ) ) {
				$out .= $m[0];
				$i   += strlen( $m[0] );
				continue;
			}
			return null;
		}
		return $out;
	}
}
