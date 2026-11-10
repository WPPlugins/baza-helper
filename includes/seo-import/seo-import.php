<?php
/**
 * SEO import: the titles, descriptions, focus keywords, canonical addresses, robots and social texts that Yoast SEO, Rank Math or SEOPress
 * saved for each post, copied into Baza Helper's own page SEO (`_baza_helper_seo`), so the other plugin can be switched off.
 *
 * Nothing is deleted from the other plugin. By default only empty fields are filled, so what was already written here stays. A preview shows
 * the first posts as they would be saved. Variables of the other plugin (%%title%%, %sitename%, #post_title...) are resolved to real text.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class SeoImport {

	private const BATCH = 50;

	/**
	 * What each plugin keeps in post meta. Field => meta key (or, for the robots flags, key => value that means "yes").
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function sources(): array {
		return array(
			'yoast'    => array(
				'label'  => 'Yoast SEO',
				'keys'   => array(
					'title'               => '_yoast_wpseo_title',
					'description'         => '_yoast_wpseo_metadesc',
					'focus_keyword'       => '_yoast_wpseo_focuskw',
					'canonical'           => '_yoast_wpseo_canonical',
					'og_title'            => '_yoast_wpseo_opengraph-title',
					'og_description'      => '_yoast_wpseo_opengraph-description',
					'og_image'            => '_yoast_wpseo_opengraph-image-id',
					'twitter_title'       => '_yoast_wpseo_twitter-title',
					'twitter_description' => '_yoast_wpseo_twitter-description',
					'twitter_image'       => '_yoast_wpseo_twitter-image-id',
				),
				'flags'  => array(
					'noindex'  => array( '_yoast_wpseo_meta-robots-noindex', '1' ),
					'nofollow' => array( '_yoast_wpseo_meta-robots-nofollow', '1' ),
				),
			),
			'rankmath' => array(
				'label'  => 'Rank Math',
				'keys'   => array(
					'title'               => 'rank_math_title',
					'description'         => 'rank_math_description',
					'focus_keyword'       => 'rank_math_focus_keyword',
					'canonical'           => 'rank_math_canonical_url',
					'og_title'            => 'rank_math_facebook_title',
					'og_description'      => 'rank_math_facebook_description',
					'og_image'            => 'rank_math_facebook_image_id',
					'twitter_title'       => 'rank_math_twitter_title',
					'twitter_description' => 'rank_math_twitter_description',
				),
				'robots' => 'rank_math_robots',
			),
			'seopress' => array(
				'label' => 'SEOPress',
				'keys'  => array(
					'title'               => '_seopress_titles_title',
					'description'         => '_seopress_titles_desc',
					'focus_keyword'       => '_seopress_analysis_target_kw',
					'canonical'           => '_seopress_robots_canonical',
					'og_title'            => '_seopress_social_fb_title',
					'og_description'      => '_seopress_social_fb_desc',
					'og_image'            => '_seopress_social_fb_img',
					'twitter_title'       => '_seopress_social_twitter_title',
					'twitter_description' => '_seopress_social_twitter_desc',
					'twitter_image'       => '_seopress_social_twitter_img',
				),
				'flags' => array(
					'noindex'  => array( '_seopress_robots_index', 'yes' ),
					'nofollow' => array( '_seopress_robots_follow', 'yes' ),
				),
			),
		);
	}

	/** Every meta key a source uses. @return string[] */
	private static function all_keys( array $source ): array {
		$keys = array_values( $source['keys'] );
		foreach ( (array) ( $source['flags'] ?? array() ) as $flag ) {
			$keys[] = $flag[0];
		}
		if ( ! empty( $source['robots'] ) ) {
			$keys[] = $source['robots'];
		}
		return $keys;
	}

	public static function boot(): void {
		add_action( 'wp_ajax_baza_helper_seoimport_detect', array( self::class, 'ajax_detect' ) );
		add_action( 'wp_ajax_baza_helper_seoimport_run', array( self::class, 'ajax_run' ) );
	}

	private static function authorize(): void {
		if ( ! Access::can() || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'baza-helper' ) ), 403 );
		}
		check_ajax_referer( 'baza_helper_settings_save', 'nonce' );
	}

	/** @return string[] Post types that have the page SEO box. */
	private static function types(): array {
		return array_values( array_filter( get_post_types( array( 'public' => true ) ), static fn( string $t ): bool => \BazaHelper\Landing\PageSEO::supports( $t ) ) );
	}

	/** How many posts have something saved by a source. */
	public static function count( string $source ): int {
		global $wpdb;
		$def = self::sources()[ $source ] ?? null;
		if ( ! $def ) {
			return 0;
		}
		$keys  = self::all_keys( $def );
		$marks = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT post_id) FROM %i WHERE meta_key IN ({$marks}) AND meta_value <> ''", array_merge( array( $wpdb->postmeta ), $keys ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Placeholders built from the key list; a count on one screen.
	}

	public static function ajax_detect(): void {
		self::authorize();
		$found = array();
		foreach ( self::sources() as $id => $def ) {
			$found[ $id ] = array(
				'label'  => $def['label'],
				'posts'  => self::count( $id ),
				'active' => 'yoast' === $id ? defined( 'WPSEO_VERSION' ) : ( 'rankmath' === $id ? class_exists( 'RankMath' ) : defined( 'SEOPRESS_VERSION' ) ),
			);
		}
		wp_send_json_success( array( 'sources' => $found ) );
	}

	// ── Mapping ───────────────────────────────────────────────────────

	/** Variables of the other plugins turned into real text for one post. */
	private static function resolve( string $text, \WP_Post $post ): string {
		if ( '' === $text || ( false === strpos( $text, '%' ) && false === strpos( $text, '#' ) ) ) {
			return trim( $text );
		}
		$cats   = get_the_category( $post->ID );
		$cat    = $cats ? (string) $cats[0]->name : '';
		$site   = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$tag    = wp_specialchars_decode( get_bloginfo( 'description' ), ENT_QUOTES );
		$title  = wp_strip_all_tags( get_the_title( $post ) );
		$map    = array(
			'title'            => $title,
			'post_title'       => $title,
			'sitename'         => $site,
			'site_title'       => $site,
			'sitedesc'         => $tag,
			'tagline'          => $tag,
			'sep'              => '-',
			'separator_sa'     => '-',
			'excerpt'          => wp_trim_words( wp_strip_all_tags( has_excerpt( $post ) ? $post->post_excerpt : $post->post_content ), 30, '' ),
			'post_excerpt'     => wp_trim_words( wp_strip_all_tags( has_excerpt( $post ) ? $post->post_excerpt : $post->post_content ), 30, '' ),
			'category'         => $cat,
			'primary_category' => $cat,
			'category_title'   => $cat,
			'currentyear'      => gmdate( 'Y' ),
			'current_year'     => gmdate( 'Y' ),
			'date'             => get_the_date( '', $post ),
			'post_date'        => get_the_date( '', $post ),
			'page'             => '',
			'pt_single'        => (string) ( get_post_type_object( $post->post_type )->labels->singular_name ?? '' ),
		);
		$out = (string) preg_replace_callback(
			'/%%([a-z_]+)%%|%([a-z_]+)%|#([a-z_]+)/i',
			static function ( array $m ) use ( $map ): string {
				$name = strtolower( $m[1] ?: ( $m[2] ?: $m[3] ) );
				return $map[ $name ] ?? '';
			},
			$text
		);
		$out = trim( (string) preg_replace( '/\s+/', ' ', $out ) );
		// A separator left hanging at an end because the variable beside it was empty.
		return trim( (string) preg_replace( '/^[\-–—|\x{00B7}•]\s*|\s*[\-–—|\x{00B7}•]$/u', '', $out ) );
	}

	/** An attachment id from a stored id or an address. */
	private static function image( $value ): int {
		if ( is_numeric( $value ) && (int) $value > 0 ) {
			return wp_attachment_is_image( (int) $value ) ? (int) $value : 0;
		}
		$url = is_string( $value ) ? esc_url_raw( $value ) : '';
		return '' !== $url ? (int) attachment_url_to_postid( $url ) : 0;
	}

	/**
	 * One post's data from a source, as Baza Helper's fields.
	 *
	 * @return array<string,mixed>
	 */
	public static function read( string $source, \WP_Post $post ): array {
		$def = self::sources()[ $source ];
		$out = array();
		foreach ( $def['keys'] as $field => $key ) {
			$value = get_post_meta( $post->ID, $key, true );
			if ( '' === (string) $value || ! is_scalar( $value ) ) {
				continue;
			}
			if ( in_array( $field, array( 'og_image', 'twitter_image' ), true ) ) {
				$id = self::image( $value );
				if ( $id ) {
					$out[ $field ] = $id;
				}
				continue;
			}
			$value = (string) $value;
			if ( 'focus_keyword' === $field ) {
				$value = trim( (string) strtok( $value, ',' ) );
			} elseif ( 'canonical' !== $field ) {
				$value = self::resolve( $value, $post );
			}
			if ( '' !== $value ) {
				$out[ $field ] = $value;
			}
		}
		foreach ( (array) ( $def['flags'] ?? array() ) as $field => $flag ) {
			if ( (string) get_post_meta( $post->ID, $flag[0], true ) === $flag[1] ) {
				$out[ $field ] = true;
			}
		}
		if ( ! empty( $def['robots'] ) ) {
			$robots = get_post_meta( $post->ID, $def['robots'], true );
			foreach ( is_array( $robots ) ? $robots : array() as $flag ) {
				if ( in_array( $flag, array( 'noindex', 'nofollow', 'noarchive', 'nosnippet' ), true ) ) {
					$out[ $flag ] = true;
				}
			}
		}
		return $out;
	}

	/**
	 * The page SEO to save: what is there now, with the imported fields added (only into empty fields when asked).
	 *
	 * @return array<string,mixed>
	 */
	private static function merge( int $post_id, array $import, bool $only_empty ): array {
		$current = get_post_meta( $post_id, '_baza_helper_seo', true );
		$current = is_array( $current ) ? $current : array();
		$seo     = $current;
		foreach ( $import as $field => $value ) {
			$have = $current[ $field ] ?? '';
			if ( $only_empty && ! empty( $have ) ) {
				continue;
			}
			$seo[ $field ] = $value;
		}
		return (array) \BazaHelper\Landing\Settings::sanitize( array( 'seo' => $seo ) )['seo'];
	}

	// ── Run ───────────────────────────────────────────────────────────

	/**
	 * One batch: posts after the cursor, imported or only previewed.
	 */
	public static function ajax_run(): void {
		self::authorize();
		global $wpdb;
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified in authorize().
		$source = isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : '';
		$last   = isset( $_POST['last'] ) ? absint( $_POST['last'] ) : 0;
		$dry    = ! empty( $_POST['dry'] );
		$only   = ! empty( $_POST['only_empty'] );
		// phpcs:enable
		$def = self::sources()[ $source ] ?? null;
		if ( ! $def ) {
			wp_send_json_error( array( 'message' => __( 'Unknown source.', 'baza-helper' ) ) );
		}
		$keys  = self::all_keys( $def );
		$types = self::types();
		$kmark = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
		$tmark = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$limit = $dry ? 10 : self::BATCH;
		$ids   = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT m.post_id FROM %i m INNER JOIN %i p ON p.ID = m.post_id WHERE m.post_id > %d AND m.meta_key IN ({$kmark}) AND m.meta_value <> '' AND p.post_type IN ({$tmark}) AND p.post_status NOT IN ('trash','auto-draft') ORDER BY m.post_id LIMIT %d", array_merge( array( $wpdb->postmeta, $wpdb->posts, $last ), $keys, $types, array( $limit ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Placeholders built from the key and type lists.
		$done    = 0;
		$skipped = 0;
		$rows    = array();
		foreach ( (array) $ids as $id ) {
			$last = (int) $id;
			$post = get_post( $last );
			if ( ! $post ) {
				continue;
			}
			$import = self::read( $source, $post );
			if ( ! $import ) {
				++$skipped;
				continue;
			}
			$seo = self::merge( $last, $import, $only );
			if ( $dry ) {
				$rows[] = array(
					'title'       => wp_strip_all_tags( get_the_title( $post ) ),
					'link'        => (string) get_edit_post_link( $last, 'raw' ),
					'seo_title'   => (string) ( $seo['title'] ?? '' ),
					'description' => (string) ( $seo['description'] ?? '' ),
					'keyword'     => (string) ( $seo['focus_keyword'] ?? '' ),
					'noindex'     => ! empty( $seo['noindex'] ),
				);
				continue;
			}
			if ( $seo === ( get_post_meta( $last, '_baza_helper_seo', true ) ?: array() ) ) {
				++$skipped;
				continue;
			}
			update_post_meta( $last, '_baza_helper_seo', $seo );
			++$done;
		}
		wp_send_json_success(
			array(
				'done'    => $done,
				'skipped' => $skipped,
				'rows'    => $rows,
				'last'    => $last,
				'finish'  => count( (array) $ids ) < $limit || $dry,
			)
		);
	}
}

SeoImport::boot();
