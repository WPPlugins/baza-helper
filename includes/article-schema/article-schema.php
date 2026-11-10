<?php
/**
 * Article structured data for posts: a ready, filled-in schema.org BlogPosting printed as JSON-LD in the head of every single post.
 * Everything comes from the post itself (title, excerpt, dates, author, picture, category, tags, language), the Helper's own SEO fields
 * when the post has them, and the site's logo for the publisher. Nothing to fill in by hand.
 *
 * It steps aside when another SEO plugin is active (Yoast, Rank Math, All in One SEO, SEOPress, The SEO Framework print their own).
 * Switch: Technical SEO tab, "Article structured data" (`baza_helper_seo_technical[article_schema]`, on by default). Filters:
 * `baza_helper_article_schema_types` (post types, default `post`), `baza_helper_article_schema` (the data array, false to print nothing),
 * `baza_helper_article_schema_yield_to_custom` (default true: no automatic data on a page that has structured data of its own),
 * `baza_helper_has_custom_schema` (say that a page has data of its own). `baza_helper_has_custom_schema()` is the same question for a theme.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class ArticleSchema {

	public static function boot(): void {
		add_action( 'wp_head', array( self::class, 'print' ), 25 );
	}

	/** Whether the switch is on. */
	public static function enabled(): bool {
		if ( ! class_exists( '\BazaHelper\Landing\TechnicalSEO' ) ) {
			return true;
		}
		return ! empty( \BazaHelper\Landing\TechnicalSEO::settings()['article_schema'] );
	}

	/** Another SEO plugin prints article data of its own. */
	private static function owned_elsewhere(): bool {
		foreach ( array( 'WPSEO_VERSION', 'RANK_MATH_VERSION', 'AIOSEO_VERSION', 'SEOPRESS_VERSION', 'THE_SEO_FRAMEWORK_VERSION' ) as $constant ) {
			if ( defined( $constant ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether the page has structured data set by hand: a node (Organization, Service, FAQ ...) enabled and complete in the Page SEO metabox
	 * (tab "Structured data") or, on the landing page, in the Analytics and verification settings. Such a page gets no automatic article data:
	 * the person decided what it says. Filter: `baza_helper_has_custom_schema` (a theme or a plugin can say that the page has its own).
	 *
	 * @param int $post_id The page (0 for the one being shown).
	 */
	public static function has_custom( int $post_id = 0 ): bool {
		$post_id = $post_id ? $post_id : (int) get_queried_object_id();
		$custom  = false;

		if ( $post_id && class_exists( '\UniversalLanding\Schema' ) ) {
			if ( $post_id === (int) get_queried_object_id() && function_exists( 'UniversalLanding\settings' ) ) {
				$nodes = \UniversalLanding\settings()['seo']['schema'] ?? array();
			} else {
				$meta  = get_post_meta( $post_id, '_baza_helper_seo', true );
				$nodes = is_array( $meta ) && is_array( $meta['schema'] ?? null ) ? $meta['schema'] : array();
			}
			foreach ( (array) $nodes as $node ) {
				if ( is_array( $node ) && ! empty( $node['enabled'] ) && ! \UniversalLanding\Schema::errors( $node ) ) {
					$custom = true;
					break;
				}
			}
		}

		return (bool) apply_filters( 'baza_helper_has_custom_schema', $custom, $post_id );
	}

	public static function print(): void {
		$types = (array) apply_filters( 'baza_helper_article_schema_types', array( 'post' ) );
		if ( is_admin() || is_feed() || ! is_singular( $types ) || post_password_required() || ! self::enabled() || self::owned_elsewhere() ) {
			return;
		}
		// Data written by hand for this page wins over the automatic one (switch off with the filter below).
		if ( self::has_custom() && apply_filters( 'baza_helper_article_schema_yield_to_custom', true ) ) {
			return;
		}
		$data = self::data( get_queried_object() );
		$data = apply_filters( 'baza_helper_article_schema', $data, get_queried_object() );
		if ( ! is_array( $data ) || ! $data ) {
			return;
		}
		wp_print_inline_script_tag(
			(string) wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP ),
			array(
				'type' => 'application/ld+json',
				'id'   => 'baza-helper-article-schema',
			)
		);
	}

	/** A plain-text description: the post's excerpt, else the start of its text. */
	private static function description( \WP_Post $post, array $seo ): string {
		$text = ! empty( $seo['description'] ) && is_string( $seo['description'] ) ? $seo['description'] : ( '' !== trim( (string) $post->post_excerpt ) ? (string) $post->post_excerpt : (string) strip_shortcodes( (string) $post->post_content ) );
		$text = trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( (string) preg_replace( '~<(script|style)\b.*?</\1>~is', '', $text ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
		if ( mb_strlen( $text ) > 200 ) {
			$text = rtrim( mb_substr( $text, 0, 197 ) ) . '…';
		}
		return $text;
	}

	/** The pictures of the post: the featured image first, else the first picture of the text. @return array<int,array<string,mixed>> */
	private static function images( \WP_Post $post ): array {
		$id = (int) get_post_thumbnail_id( $post );
		if ( ! $id && preg_match( '~<img\b[^>]*\bsrc=["\']([^"\']+)["\']~i', (string) $post->post_content, $m ) ) {
			$id = (int) attachment_url_to_postid( $m[1] );
		}
		if ( ! $id ) {
			return array();
		}
		$src = wp_get_attachment_image_src( $id, 'full' );
		if ( ! $src ) {
			return array();
		}
		return array(
			array(
				'@type'  => 'ImageObject',
				'url'    => $src[0],
				'width'  => (int) $src[1],
				'height' => (int) $src[2],
			),
		);
	}

	/** The publisher: the site as an organisation with its logo. @return array<string,mixed> */
	private static function publisher(): array {
		$out  = array(
			'@type' => 'Organization',
			'name'  => html_entity_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
			'url'   => home_url( '/' ),
		);
		$logo = (int) get_theme_mod( 'custom_logo' );
		$src  = $logo ? wp_get_attachment_image_src( $logo, 'full' ) : false;
		if ( $src ) {
			$out['logo'] = array(
				'@type'  => 'ImageObject',
				'url'    => $src[0],
				'width'  => (int) $src[1],
				'height' => (int) $src[2],
			);
		} elseif ( has_site_icon() ) {
			$out['logo'] = array(
				'@type' => 'ImageObject',
				'url'   => get_site_icon_url( 512 ),
			);
		}
		return $out;
	}

	/**
	 * The BlogPosting of a post.
	 *
	 * @param mixed $post The queried post.
	 * @return array<string,mixed>
	 */
	public static function data( $post ): array {
		if ( ! $post instanceof \WP_Post ) {
			return array();
		}
		$seo       = get_post_meta( $post->ID, '_baza_helper_seo', true );
		$seo       = is_array( $seo ) ? $seo : array();
		$url       = (string) get_permalink( $post );
		$title     = ! empty( $seo['title'] ) && is_string( $seo['title'] ) ? $seo['title'] : get_the_title( $post );
		$headline  = trim( html_entity_decode( wp_strip_all_tags( (string) $title ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		$author_id = (int) $post->post_author;
		$language  = function_exists( 'pll_get_post_language' ) ? (string) pll_get_post_language( $post->ID, 'locale' ) : (string) get_locale();
		$data      = array(
			'@context'         => 'https://schema.org',
			'@type'            => 'BlogPosting',
			'@id'              => $url . '#article',
			'mainEntityOfPage' => array(
				'@type' => 'WebPage',
				'@id'   => $url,
			),
			'url'              => $url,
			'headline'         => mb_substr( $headline, 0, 110 ),
			'datePublished'    => get_post_time( 'c', false, $post ),
			'dateModified'     => get_post_modified_time( 'c', false, $post ),
			'inLanguage'       => str_replace( '_', '-', $language ),
			'publisher'        => self::publisher(),
		);
		$description = self::description( $post, $seo );
		if ( '' !== $description ) {
			$data['description'] = $description;
		}
		$name = (string) get_the_author_meta( 'display_name', $author_id );
		if ( '' !== $name ) {
			$data['author'] = array(
				'@type' => 'Person',
				'name'  => $name,
				'url'   => get_author_posts_url( $author_id ),
			);
		}
		$images = self::images( $post );
		if ( $images ) {
			$data['image'] = $images;
		}
		$categories = get_the_category( $post->ID );
		if ( $categories ) {
			$data['articleSection'] = html_entity_decode( (string) $categories[0]->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		}
		$tags = get_the_tags( $post->ID );
		if ( $tags ) {
			$data['keywords'] = implode( ', ', array_map( static fn( $tag ) => html_entity_decode( (string) $tag->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ), array_slice( $tags, 0, 12 ) ) );
		}
		$words = str_word_count( wp_strip_all_tags( strip_shortcodes( (string) $post->post_content ) ) );
		if ( $words > 0 ) {
			$data['wordCount'] = $words;
		}
		return $data;
	}
}

if ( ! function_exists( 'baza_helper_has_custom_schema' ) ) {
	/** For themes: whether the page has structured data set by hand (then the automatic data of the theme should step aside too). */
	function baza_helper_has_custom_schema( int $post_id = 0 ): bool {
		return ArticleSchema::has_custom( $post_id );
	}
}

ArticleSchema::boot();
