<?php
/**
 * Link checker: internal links in post content that point at the wrong place.
 *
 * Idea taken from the Bazadev theme's checker. It finds internal links whose target is a post in
 * another language than the post they sit in (typical after machine translation, which never
 * touches URLs), and links whose path no longer resolves but whose last segment still identifies
 * exactly one post. Languages come from Polylang or WPML when one is active; without either, only
 * the stale-path check runs.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class LinkChecker {

	/** Which language plugin answers, if any: 'polylang', 'wpml' or ''. */
	public static function engine(): string {
		if ( function_exists( 'pll_get_post_language' ) && function_exists( 'pll_get_post' ) ) {
			return 'polylang';
		}

		if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			return 'wpml';
		}

		return '';
	}

	/** @return string[] Post types that hold content with links. */
	public static function post_types(): array {
		$types = get_post_types( array( 'public' => true ), 'names' );
		unset( $types['attachment'] );

		return array_values( (array) apply_filters( 'baza_helper_link_checker_post_types', $types ) );
	}

	private static function post_language( int $post_id ): string {
		switch ( self::engine() ) {
			case 'polylang':
				return (string) pll_get_post_language( $post_id );
			case 'wpml':
				$details = apply_filters( 'wpml_post_language_details', null, $post_id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own hook.

				return is_array( $details ) ? (string) ( $details['language_code'] ?? '' ) : '';
		}

		return '';
	}

	private static function default_language(): string {
		switch ( self::engine() ) {
			case 'polylang':
				return function_exists( 'pll_default_language' ) ? (string) pll_default_language() : '';
			case 'wpml':
				return (string) apply_filters( 'wpml_default_language', '' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own hook.
		}

		return '';
	}

	/** The translation of a post in a language: its id, or 0. */
	private static function translation( int $post_id, string $lang ): int {
		switch ( self::engine() ) {
			case 'polylang':
				return (int) pll_get_post( $post_id, $lang );
			case 'wpml':
				return (int) apply_filters( 'wpml_object_id', $post_id, get_post_type( $post_id ), false, $lang ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own hook.
		}

		return 0;
	}

	/**
	 * One batch of posts to scan.
	 *
	 * @return array{ids:int[],total:int}
	 */
	public static function batch( int $offset, int $limit ): array {
		$query = new \WP_Query(
			array(
				'post_type'              => self::post_types(),
				'post_status'            => 'publish',
				'posts_per_page'         => $limit,
				'offset'                 => $offset,
				'fields'                 => 'ids',
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'lang'                   => '', // Polylang: every language, not just the guessed current one.
				'no_found_rows'          => false,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		return array(
			'ids'   => array_map( 'intval', $query->posts ),
			'total' => (int) $query->found_posts,
		);
	}

	/** @return array<int,array<string,mixed>> */
	public static function scan_post( int $post_id ): array {
		$post = get_post( $post_id );

		if ( ! $post ) {
			return array();
		}

		$links = self::post_links( $post );
		if ( ! $links ) {
			return array();
		}

		$post_lang    = self::post_language( $post_id );
		$default_lang = self::default_language();
		$check_lang   = '' !== $post_lang && '' !== self::engine();
		$home_host    = wp_parse_url( home_url(), PHP_URL_HOST );
		$issues       = array();

		// With plain permalinks a pretty path never resolves, so every one would look stale.
		if ( ! get_option( 'permalink_structure' ) ) {
			return array();
		}

		foreach ( $links as $href ) {
			$parsed = wp_parse_url( $href );
			$host   = $parsed['host'] ?? null;

			if ( $host && $host !== $home_host ) {
				continue; // External.
			}

			$path     = ( $parsed['path'] ?? '' ) . ( isset( $parsed['query'] ) ? '?' . $parsed['query'] : '' );
			$fragment = isset( $parsed['fragment'] ) ? '#' . $parsed['fragment'] : '';

			if ( '' === $path || '/' === $path ) {
				continue;
			}

			$target = (int) url_to_postid( home_url( $path ) );
			$stale  = false;

			if ( ! $target ) {
				$target = self::guess_by_slug( $path );

				if ( ! $target ) {
					continue; // Not a post address, or too ambiguous to guess.
				}

				$stale = true;
			}

			$base = array(
				'post_id'    => $post_id,
				'post_title' => get_the_title( $post_id ),
				'edit_url'   => (string) get_edit_post_link( $post_id, 'raw' ),
				'lang'       => $post_lang,
				'old_url'    => $href,
				'link_title' => get_the_title( $target ),
			);

			$target_lang = $check_lang ? self::post_language( $target ) : '';

			if ( ! $check_lang || '' === $target_lang || $target_lang === $post_lang ) {
				if ( $stale ) {
					$issues[] = $base + array(
						'new_url' => get_permalink( $target ) . $fragment,
						'reason'  => 'broken_path',
					);
				}
				continue;
			}

			if ( $post_lang === $default_lang && ! $stale ) {
				// Source-language content may link to other languages on purpose.
				continue;
			}

			$correct = self::translation( $target, $post_lang );

			if ( ! $correct || $correct === $target ) {
				$issues[] = $base + array(
					'new_url' => null,
					'reason'  => 'no_translation',
				);
				continue;
			}

			$issues[] = $base + array(
				'new_url' => get_permalink( $correct ) . $fragment,
				'reason'  => $stale ? 'broken_path' : 'wrong_language',
			);
		}

		return $issues;
	}

	/** A stale path is only trusted when its last segment names exactly one post. */
	private static function guess_by_slug( string $path ): int {
		$slug = basename( untrailingslashit( (string) wp_parse_url( $path, PHP_URL_PATH ) ) );

		if ( '' === $slug ) {
			return 0;
		}

		$matches = get_posts(
			array(
				'name'             => $slug,
				'post_type'        => self::post_types(),
				'post_status'      => 'publish',
				'posts_per_page'   => 2,
				'fields'           => 'ids',
				'lang'             => '',
			)
		);

		return 1 === count( $matches ) ? (int) $matches[0] : 0;
	}

	/** Meta keys that hold no content: WordPress' own bookkeeping and builders' generated caches. */
	private const SKIP_META = array( '_edit_lock', '_edit_last', '_thumbnail_id', '_elementor_css', '_elementor_page_assets', '_elementor_controls_usage', '_elementor_element_cache', '_menu_item_menu_item_parent', '_menu_item_object_id', '_menu_item_object', '_menu_item_type' );

	/**
	 * Every address a post links to: the content, then the custom fields (Elementor, Carbon Fields, ACF, any plugin's own).
	 *
	 * @return string[]
	 */
	private static function post_links( \WP_Post $post ): array {
		$links = self::extract_links( $post->post_content );
		foreach ( self::meta_fields( $post->ID ) as $field ) {
			foreach ( self::walk_strings( $field['data'] ) as $text ) {
				$links = array_merge( $links, self::extract_links( $text ) );
				$text  = trim( $text );
				if ( preg_match( '~^(https?://|/)[^\s<>"\']+$~', $text ) ) {
					$links[] = $text;
				}
			}
		}
		return array_values( array_unique( $links ) );
	}

	/**
	 * The custom fields of a post as data: serialized values and JSON (Elementor) are opened, plain text stays text.
	 *
	 * @return array<int,array{key:string,format:string,data:mixed}>
	 */
	private static function meta_fields( int $post_id ): array {
		$out = array();
		foreach ( (array) get_post_meta( $post_id ) as $key => $values ) {
			if ( in_array( $key, self::SKIP_META, true ) || 0 === strpos( $key, '_wp_' ) || 0 === strpos( $key, '_oembed' ) || 0 === strpos( $key, '_transient' ) ) {
				continue;
			}
			foreach ( (array) $values as $raw ) {
				if ( ! is_string( $raw ) || '' === $raw || strlen( $raw ) > 2000000 || ( false === strpos( $raw, '/' ) && false === strpos( $raw, '\\/' ) ) ) {
					continue;
				}
				$data   = maybe_unserialize( $raw );
				$format = is_string( $data ) ? 'text' : 'php';
				if ( 'text' === $format && preg_match( '/^\s*[\[{]/', $data ) ) {
					$json = json_decode( $data, true );
					if ( is_array( $json ) ) {
						$data   = $json;
						$format = 'json';
					}
				}
				$out[] = array(
					'key'    => (string) $key,
					'format' => $format,
					'data'   => $data,
				);
			}
		}
		return $out;
	}

	/**
	 * Every string inside a value of any depth.
	 *
	 * @param mixed $value Value.
	 * @return string[]
	 */
	private static function walk_strings( $value ): array {
		if ( is_string( $value ) ) {
			return array( $value );
		}
		$out = array();
		if ( is_array( $value ) || is_object( $value ) ) {
			foreach ( (array) $value as $item ) {
				$out = array_merge( $out, self::walk_strings( $item ) );
			}
		}
		return $out;
	}

	/**
	 * Swaps one address for another inside a value: a string that is exactly the address, or an href in markup.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	private static function replace_deep( $value, string $old_url, string $new_url, int &$count ) {
		if ( is_string( $value ) ) {
			if ( trim( $value ) === $old_url ) {
				++$count;
				return $new_url;
			}
			$swapped = str_replace( array( 'href="' . $old_url . '"', "href='" . $old_url . "'" ), array( 'href="' . $new_url . '"', "href='" . $new_url . "'" ), $value, $done );
			$count  += $done;
			return $swapped;
		}
		if ( is_array( $value ) ) {
			foreach ( $value as $k => $item ) {
				$value[ $k ] = self::replace_deep( $item, $old_url, $new_url, $count );
			}
		}
		return $value;
	}

	/** @return string[] */
	private static function extract_links( string $content ): array {
		if ( ! preg_match_all( '/<a\s[^>]*href=["\']([^"\']+)["\']/i', $content, $matches ) ) {
			return array();
		}

		return array_values( array_unique( $matches[1] ) );
	}

	/**
	 * Swap one address for another in a post's content and custom fields.
	 *
	 * @return int|\WP_Error The post id.
	 */
	public static function apply_fix( int $post_id, string $old_url, string $new_url ) {
		$post = get_post( $post_id );

		if ( ! $post ) {
			return new \WP_Error( 'invalid_post', __( 'Post not found.', 'baza-helper' ) );
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return new \WP_Error( 'forbidden', __( 'You cannot edit this post.', 'baza-helper' ) );
		}

		$in_content = false !== strpos( $post->post_content, $old_url );
		$fixed_meta = 0;

		if ( $in_content ) {
			$content = str_replace(
				array( 'href="' . $old_url . '"', "href='" . $old_url . "'" ),
				array( 'href="' . $new_url . '"', "href='" . $new_url . "'" ),
				$post->post_content
			);

			$result = wp_update_post(
				array(
					'ID'           => $post_id,
					'post_content' => wp_slash( $content ),
				),
				true
			);

			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}

		// The same address in the custom fields (Elementor, Carbon Fields, ACF...): each field is opened, changed and written back in its own form.
		foreach ( self::meta_fields( $post_id ) as $field ) {
			$count   = 0;
			$changed = self::replace_deep( $field['data'], $old_url, $new_url, $count );
			if ( ! $count ) {
				continue;
			}
			$stored = 'json' === $field['format'] ? wp_json_encode( $changed ) : $changed;
			update_post_meta( $post_id, $field['key'], wp_slash( $stored ) );
			++$fixed_meta;
		}

		if ( ! $in_content && ! $fixed_meta ) {
			return new \WP_Error( 'not_found', __( 'The link is no longer in the post (already fixed?).', 'baza-helper' ) );
		}

		return $post_id;
	}
}
