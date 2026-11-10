<?php
/**
 * Royal Elementor Addons, widget "Feature List": the alt text of its images, from the media library.
 *
 * The widget prints `<img alt="">` when the picture's alt is not in the widget's own settings. Elementor's filter
 * `elementor/widget/render_content` hands the finished markup over, so the alt is filled in there, in Baza Helper, and no file of
 * Royal Addons is touched. For every item of the widget's `list` setting the alt is `list_image.alt`, or else the media library's
 * `_wp_attachment_image_alt` of `list_image.id`. It is written into the `<img>` inside `.wpr-feature-list-icon-wrap` of THAT item:
 * the item is found by the class Elementor prints for a repeater row (`elementor-repeater-item-<_id>`), never by position. An image
 * that cannot be matched, an image outside the icon wrap, another widget and an alt that already has text are left alone, and
 * `alt=""` stays where no alt exists anywhere.
 *
 * The markup is read with WP_HTML_Tag_Processor (tag by tag, with a stack of open elements); nothing is re-serialised, so only the
 * alt attribute of the matched images changes, and the value is escaped by the processor. The code uses no syntax newer than PHP 5.6.
 *
 * Runs while Elementor renders the widget, before the page cache stores the page and before the WebP / AVIF rewriter wraps the
 * images in <picture> (which keeps the alt as it is). When an attachment's alt changes the page caches are cleared.
 *
 * @package BazaHelper
 */

namespace BazaHelper\ElementorKit;

defined( 'ABSPATH' ) || exit;

final class FeatureListAlt {

	/** Elements with no closing tag. */
	private static $void = array( 'AREA', 'BASE', 'BR', 'COL', 'EMBED', 'HR', 'IMG', 'INPUT', 'LINK', 'META', 'PARAM', 'SOURCE', 'TRACK', 'WBR' );

	/** The widget names this applies to. */
	public static function widget_names() {
		return (array) apply_filters( 'baza_helper_feature_list_widget_names', array( 'wpr-feature-list' ) );
	}

	public static function boot() {
		add_filter( 'elementor/widget/render_content', array( __CLASS__, 'filter' ), 20, 2 );
		add_action( 'added_post_meta', array( __CLASS__, 'meta_changed' ), 10, 3 );
		add_action( 'updated_post_meta', array( __CLASS__, 'meta_changed' ), 10, 3 );
		add_action( 'deleted_post_meta', array( __CLASS__, 'meta_changed' ), 10, 3 );
	}

	/**
	 * The `elementor/widget/render_content` filter.
	 *
	 * @param string $content The widget's markup.
	 * @param object $widget  The Elementor widget.
	 * @return string
	 */
	public static function filter( $content, $widget ) {
		if ( ! is_string( $content ) || '' === $content || ! is_object( $widget ) || ! method_exists( $widget, 'get_name' ) ) {
			return $content; }
		if ( ! in_array( $widget->get_name(), self::widget_names(), true ) || ! \BazaHelper\ElementorKit\Settings::flag( 'royal_alt' ) ) {
			return $content; }
		if ( false === stripos( $content, 'wpr-feature-list-icon-wrap' ) || ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
			return $content; }
		$settings = method_exists( $widget, 'get_settings_for_display' ) ? $widget->get_settings_for_display( 'list' ) : array();
		if ( ! is_array( $settings ) || ! $settings ) {
			return $content; }
		$alts = self::item_alts( $settings );
		if ( ! $alts['by_item'] && ! $alts['by_id'] ) {
			return $content; }
		return self::apply( $content, $alts );
	}

	/**
	 * The alt text of every item that has one.
	 *
	 * @param array $items The widget's `list` setting.
	 * @return array{by_item:array<string,string>,by_id:array<int,string>} by_id holds an attachment ID only when every item with it agrees.
	 */
	public static function item_alts( $items ) {
		$by_item = array();
		$by_id   = array();
		$clash   = array();
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) || empty( $item['_id'] ) || empty( $item['list_image'] ) || ! is_array( $item['list_image'] ) ) {
				continue; }
			$image = $item['list_image'];
			$id    = isset( $image['id'] ) ? (int) $image['id'] : 0;
			$alt   = self::clean( isset( $image['alt'] ) ? $image['alt'] : '' );
			if ( '' === $alt && $id > 0 && 'attachment' === get_post_type( $id ) ) {
				$alt = self::clean( get_post_meta( $id, '_wp_attachment_image_alt', true ) ); }
			if ( '' === $alt ) {
				continue; }
			$by_item[ (string) $item['_id'] ] = array( 'alt' => $alt, 'id' => $id );
			if ( $id > 0 ) {
				if ( isset( $by_id[ $id ] ) && $by_id[ $id ] !== $alt ) {
					$clash[ $id ] = true; }
				$by_id[ $id ] = $alt;
			}
		}
		foreach ( $clash as $id => $unused ) {
			unset( $by_id[ $id ] ); }
		return array(
			'by_item' => $by_item,
			'by_id'   => $by_id,
		);
	}

	/** Plain text for an attribute: no tags, no line breaks, no stray spaces. */
	private static function clean( $value ) {
		if ( ! is_scalar( $value ) ) {
			return ''; }
		return trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $value ) ) );
	}

	/**
	 * Writes the alt into the matching images.
	 *
	 * @param string $content The widget's markup.
	 * @param array  $alts    From item_alts().
	 * @return string
	 */
	public static function apply( $content, $alts ) {
		$p     = new \WP_HTML_Tag_Processor( $content );
		$stack = array();
		$count = 0;
		while ( $p->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
			$name = $p->get_tag();
			if ( $p->is_tag_closer() ) {
				for ( $i = count( $stack ) - 1; $i >= 0; $i-- ) {
					if ( $stack[ $i ]['name'] === $name ) {
						$stack = array_slice( $stack, 0, $i );
						break; }
				}
				continue;
			}
			$class = (string) $p->get_attribute( 'class' );
			if ( 'IMG' === $name ) {
				$count += self::fill_image( $p, $stack, $class, $alts );
				continue; }
			if ( in_array( $name, self::$void, true ) || $p->has_self_closing_flag() ) {
				continue; }
			$entry = array(
				'name' => $name,
				'item' => '',
				'wrap' => false,
			);
			if ( '' !== $class ) {
				if ( preg_match( '/(?:^|\s)elementor-repeater-item-([A-Za-z0-9]+)(?:\s|$)/', $class, $m ) ) {
					$entry['item'] = $m[1]; }
				if ( preg_match( '/(?:^|\s)wpr-feature-list-icon-wrap(?:\s|$)/', $class ) ) {
					$entry['wrap'] = true; }
			}
			$stack[] = $entry;
		}
		return $count ? $p->get_updated_html() : $content;
	}

	/** One <img>: 1 when its alt was filled in. */
	private static function fill_image( $p, $stack, $class, $alts ) {
		$in_wrap = false;
		$item    = '';
		for ( $i = count( $stack ) - 1; $i >= 0; $i-- ) {
			if ( $stack[ $i ]['wrap'] ) {
				$in_wrap = true; }
			if ( '' === $item && '' !== $stack[ $i ]['item'] ) {
				$item = $stack[ $i ]['item']; }
		}
		if ( ! $in_wrap ) {
			return 0; }
		$current = $p->get_attribute( 'alt' );
		if ( is_string( $current ) && '' !== trim( $current ) ) {
			return 0; } // The alt that is there is not replaced.
		$alt = '';
		if ( '' !== $item ) {
			// The row this image belongs to; its own picture only (a row that points at another attachment than the image carries is skipped).
			if ( isset( $alts['by_item'][ $item ] ) ) {
				$row = $alts['by_item'][ $item ];
				if ( $row['id'] > 0 && preg_match( '/(?:^|\s)wp-image-(\d+)(?:\s|$)/', $class, $m ) && (int) $m[1] !== $row['id'] ) {
					return 0; }
				$alt = $row['alt'];
			}
		} elseif ( preg_match( '/(?:^|\s)wp-image-(\d+)(?:\s|$)/', $class, $m ) && isset( $alts['by_id'][ (int) $m[1] ] ) ) {
			// No row marker in the markup: the attachment ID in the image's own class, when one alt is known for it.
			$alt = $alts['by_id'][ (int) $m[1] ];
		}
		if ( '' === $alt ) {
			return 0; }
		$p->set_attribute( 'alt', $alt );
		return 1;
	}

	/** An attachment's alt changed: the pages (and Elementor's own cache of the widgets) that printed the old one are cleared, once. */
	public static function meta_changed( $meta_id, $post_id, $key ) {
		static $done = false;
		if ( $done || '_wp_attachment_image_alt' !== $key ) {
			return; }
		$done = true;
		if ( class_exists( '\BazaHelper\ImageFormats\Manager' ) ) {
			\BazaHelper\ImageFormats\Manager::purge_page_caches(); }
		if ( class_exists( '\BazaHelper\Optimization\Rebuild' ) ) {
			\BazaHelper\Optimization\Rebuild::run( 'alt' ); }
		if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) && method_exists( \Elementor\Plugin::$instance->files_manager, 'clear_cache' ) ) {
			\Elementor\Plugin::$instance->files_manager->clear_cache(); }
	}
}
