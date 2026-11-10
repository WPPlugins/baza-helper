<?php
/**
 * Social meta tags for every public page, made from the page itself: Open Graph and Twitter Card with a picture, `article:*` for posts, and the
 * canonical address of the pages WordPress leaves without one (the blog page, category, tag and other archives). Nothing to fill in by hand.
 *
 * The picture is the first that exists: the one chosen in the Page SEO metabox, the featured image, the first picture of the text (a library
 * file), the picture the site offers (filter `baza_helper_social_default_image`, else the logo, else the site icon).
 *
 * It steps aside when another SEO plugin is active. On a page the Page SEO metabox prints Open Graph for (`Landing\SEO`), it only adds what that
 * left out (the picture, the site name, the language, `article:*`, the Twitter picture), never a second copy of a tag.
 * Switch: Technical SEO tab, "Social meta tags" (`baza_helper_seo_technical[social_meta]`, on by default). Filters: `baza_helper_social_meta`
 * (the tags, false to print nothing), `baza_helper_social_default_image` (an attachment id).
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class SocialMeta {

	public static function boot(): void {
		add_action( 'wp_head', array( self::class, 'print' ), 11 );
		add_action( 'wp_head', array( self::class, 'canonical' ), 11 );
	}

	public static function enabled(): bool {
		if ( ! class_exists( '\BazaHelper\Landing\TechnicalSEO' ) ) {
			return true;
		}
		$settings = \BazaHelper\Landing\TechnicalSEO::settings();

		return ! array_key_exists( 'social_meta', $settings ) || ! empty( $settings['social_meta'] );
	}

	private static function elsewhere(): bool {
		foreach ( array( 'WPSEO_VERSION', 'RANK_MATH_VERSION', 'AIOSEO_VERSION', 'SEOPRESS_VERSION', 'THE_SEO_FRAMEWORK_VERSION' ) as $constant ) {
			if ( defined( $constant ) ) {
				return true;
			}
		}

		return (bool) apply_filters( 'baza_helper_seo_external_owner', '' );
	}

	/** Whether the Page SEO metabox prints the page's own Open Graph (then only the missing tags are added). */
	private static function owned(): bool {
		return class_exists( '\BazaHelper\Landing\SEO' ) && \BazaHelper\Landing\SEO::active() && \BazaHelper\Landing\SEO::owns();
	}

	private static function sent( string $key ): bool {
		return class_exists( '\BazaHelper\Landing\SEO' ) && \BazaHelper\Landing\SEO::sent( $key );
	}

	private static function usable(): bool {
		return ! is_admin() && ! is_feed() && ! is_404() && ! is_search() && ! is_preview() && ! post_password_required() && self::enabled() && ! self::elsewhere();
	}

	// ── The data ──────────────────────────────────────────────────────────────

	/** A plain-text summary: the given text, else the post's excerpt, else the start of its text (200 characters at most). */
	private static function summary( \WP_Post $post ): string {
		$text = '' !== trim( (string) $post->post_excerpt ) ? (string) $post->post_excerpt : wp_strip_all_tags( strip_shortcodes( (string) preg_replace( '~<(script|style)\b.*?</\1>~is', '', (string) $post->post_content ) ) );

		return self::clip( $text );
	}

	private static function clip( string $text ): string {
		$text = trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );

		return mb_strlen( $text ) > 200 ? rtrim( mb_substr( $text, 0, 197 ) ) . '…' : $text;
	}

	/** The picture of a page: [url, width, height, alt, mime] or an empty array. @return array<int|string,mixed> */
	private static function image( ?\WP_Post $post ): array {
		$ids = array();

		if ( $post ) {
			$seo = get_post_meta( $post->ID, '_baza_helper_seo', true );
			$ids[] = is_array( $seo ) ? (int) ( $seo['og_image'] ?? 0 ) : 0;
			$ids[] = (int) get_post_thumbnail_id( $post );

			if ( preg_match( '~<img\b[^>]*\bsrc=["\']([^"\']+)["\']~i', (string) $post->post_content, $found ) ) {
				$ids[] = (int) attachment_url_to_postid( $found[1] );
			}
		}

		$ids[] = (int) apply_filters( 'baza_helper_social_default_image', 0 );
		$ids[] = (int) get_theme_mod( 'custom_logo' );
		$ids[] = (int) get_option( 'site_icon' );

		foreach ( $ids as $id ) {
			$src = $id ? wp_get_attachment_image_src( $id, 'full' ) : false;

			if ( $src && ! empty( $src[0] ) ) {
				$alt = trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) );

				return array(
					'url'    => $src[0],
					'width'  => (int) $src[1],
					'height' => (int) $src[2],
					'alt'    => '' !== $alt ? $alt : (string) get_the_title( $id ),
					'mime'   => (string) get_post_mime_type( $id ),
				);
			}
		}

		return array();
	}

	private static function locale(): string {
		$locale = function_exists( 'pll_current_language' ) ? (string) pll_current_language( 'locale' ) : '';

		return str_replace( '-', '_', '' !== $locale ? $locale : (string) get_locale() );
	}

	/**
	 * The tags of the page being shown: key => value(s). Empty when nothing should be printed.
	 *
	 * @return array<string,string|string[]>
	 */
	public static function tags(): array {
		$tags = array();
		$post = is_singular() ? get_queried_object() : null;
		$post = $post instanceof \WP_Post ? $post : null;

		if ( $post ) {
			$types   = (array) apply_filters( 'baza_helper_article_schema_types', array( 'post' ) );
			$article = in_array( $post->post_type, $types, true );
			$seo     = get_post_meta( $post->ID, '_baza_helper_seo', true );
			$seo     = is_array( $seo ) ? $seo : array();

			$tags['og:title']       = ! empty( $seo['og_title'] ) ? (string) $seo['og_title'] : ( ! empty( $seo['title'] ) ? (string) $seo['title'] : get_the_title( $post ) );
			$tags['og:description'] = ! empty( $seo['og_description'] ) ? (string) $seo['og_description'] : ( ! empty( $seo['description'] ) ? self::clip( (string) $seo['description'] ) : self::summary( $post ) );
			$tags['og:url']         = (string) wp_get_canonical_url( $post );
			$tags['og:type']        = $article ? 'article' : ( 'product' === $post->post_type ? 'product' : 'website' );

			if ( $article ) {
				$tags['article:published_time'] = (string) get_post_time( 'c', true, $post );
				$tags['article:modified_time']  = (string) get_post_modified_time( 'c', true, $post );
				$tags['article:author']         = (string) get_author_posts_url( (int) $post->post_author );
				$terms                          = get_the_terms( $post, 'category' );

				if ( is_array( $terms ) && $terms ) {
					$tags['article:section'] = (string) $terms[0]->name;
				}

				$keywords = get_the_terms( $post, 'post_tag' );

				if ( is_array( $keywords ) && $keywords ) {
					$tags['article:tag'] = array_slice( wp_list_pluck( $keywords, 'name' ), 0, 6 );
				}
			}

			$image = self::image( $post );
		} else {
			$title = wp_get_document_title();
			$text  = is_category() || is_tag() || is_tax() ? term_description() : get_bloginfo( 'description' );

			$tags['og:title']       = $title;
			$tags['og:description'] = self::clip( '' !== trim( wp_strip_all_tags( (string) $text ) ) ? (string) $text : (string) get_bloginfo( 'description' ) );
			$tags['og:url']         = self::canonical_url();
			$tags['og:type']        = 'website';
			$image                  = self::image( null );
		}

		$tags['og:site_name'] = (string) get_bloginfo( 'name' );
		$tags['og:locale']    = self::locale();

		if ( $image ) {
			$tags['og:image']        = $image['url'];
			$tags['og:image:width']  = (string) $image['width'];
			$tags['og:image:height'] = (string) $image['height'];
			$tags['og:image:alt']    = $image['alt'];

			if ( '' !== $image['mime'] ) {
				$tags['og:image:type'] = $image['mime'];
			}
		}

		$tags['twitter:card']        = $image && $image['width'] >= 600 ? 'summary_large_image' : 'summary';
		$tags['twitter:title']       = $tags['og:title'];
		$tags['twitter:description'] = $tags['og:description'];

		if ( $image ) {
			$tags['twitter:image']     = $image['url'];
			$tags['twitter:image:alt'] = $image['alt'];
		}

		return array_filter(
			(array) apply_filters( 'baza_helper_social_meta', $tags, $post ),
			static fn( $value ) => is_array( $value ) ? (bool) $value : '' !== (string) $value
		);
	}

	// ── Printing ──────────────────────────────────────────────────────────────

	public static function print(): void {
		if ( ! self::usable() ) {
			return;
		}

		$tags = self::tags();

		if ( ! $tags ) {
			return;
		}

		$owned = self::owned();

		foreach ( $tags as $key => $values ) {
			// A tag the metabox already printed is never printed twice; the rest of its page is completed.
			if ( $owned && self::sent( $key ) ) {
				continue;
			}

			$attribute = 0 === strpos( $key, 'twitter:' ) ? 'name' : 'property';

			foreach ( (array) $values as $value ) {
				echo wp_kses( '<meta ' . $attribute . '="' . esc_attr( $key ) . '" content="' . esc_attr( (string) $value ) . '">' . "\n", array( 'meta' => array( 'name' => true, 'property' => true, 'content' => true ) ) );
			}
		}
	}

	// ── The canonical address of the pages WordPress leaves without one ──────

	/** The address of the page being shown without query strings; '' when it is not a page that should have one. */
	private static function canonical_url(): string {
		$url = '';

		if ( is_home() || is_front_page() ) {
			$url = is_front_page() ? home_url( '/' ) : (string) get_permalink( (int) get_option( 'page_for_posts' ) );
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			$url  = $term instanceof \WP_Term ? (string) get_term_link( $term ) : '';
		} elseif ( is_post_type_archive() ) {
			$url = (string) get_post_type_archive_link( (string) get_query_var( 'post_type' ) );
		} elseif ( is_author() ) {
			$url = (string) get_author_posts_url( (int) get_queried_object_id() );
		}

		if ( '' === $url || is_wp_error( $url ) ) {
			return '';
		}

		$page = (int) get_query_var( 'paged' );

		if ( $page > 1 ) {
			$url = trailingslashit( $url ) . user_trailingslashit( 'page/' . $page, 'paged' );
			$url = get_option( 'permalink_structure' ) ? $url : add_query_arg( 'paged', $page, $url );
		}

		return $url;
	}

	public static function canonical(): void {
		if ( ! self::usable() || is_singular() || self::owned() ) {
			return;
		}

		$url = self::canonical_url();

		if ( '' !== $url ) {
			echo '<link rel="canonical" href="' . esc_url( $url ) . '">' . "\n";
		}
	}
}

SocialMeta::boot();
