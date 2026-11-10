<?php
/**
 * The site's own menu tree: storage, the halls (booking services) it can point at, and the sanitizer every saved
 * tree goes through. Everything lives in options of Baza Helper, so the menu studio works with ANY theme.
 *
 * Own tree rather than WordPress's nav_menu_item posts: WPML, Polylang and TranslatePress each keep translated
 * menus in an incompatible shape, so every item stores a {language code: text} map of its own.
 *
 * @package BazaHelper
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const BAZA_HELPER_MENU_OPTION    = 'baza_helper_menu_items_main';
const BAZA_HELPER_MENUS_OPTION   = 'baza_helper_menus';
const BAZA_HELPER_LOCATIONS_OPTION = 'baza_helper_menu_locations';

/**
 * Every menu: [ id => name ]. "main" always exists and keeps its items in the option `baza_helper_menu_items_main`; every other menu
 * keeps them in `baza_helper_menu_items_<id>`.
 *
 * @return array<string,string>
 */
function baza_helper_menus(): array {
	$saved = get_option( BAZA_HELPER_MENUS_OPTION, array() );
	$out   = array( 'main' => __( 'Main menu', 'baza-helper' ) );
	foreach ( is_array( $saved ) ? $saved : array() as $id => $name ) {
		$id = sanitize_key( (string) $id );
		if ( '' !== $id && strlen( $id ) <= 40 ) {
			$out[ $id ] = '' !== trim( (string) $name ) ? sanitize_text_field( (string) $name ) : $id;
		}
	}
	return $out;
}

function baza_helper_menu_exists( string $id ): bool {
	return array_key_exists( $id, baza_helper_menus() );
}

/** The option that holds a menu's items. */
function baza_helper_menu_option_name( string $id ): string {
	return 'main' === $id ? BAZA_HELPER_MENU_OPTION : 'baza_helper_menu_items_' . sanitize_key( $id );
}

/** Per-request cache of the sanitized trees (null clears it). */
function baza_helper_menu_cache( string $id = '', $set = null ) {
	static $cache = array();
	if ( null === $set && '' === $id ) {
		$cache = array();
		return null;
	}
	if ( null !== $set ) {
		$cache[ $id ] = $set;
	}
	return $cache[ $id ] ?? null;
}

/** The saved tree of a menu (sanitized once per request); [] before anything is built or for an unknown menu. */
function baza_helper_menu_get( string $id = 'main' ): array {
	$id = sanitize_key( $id );
	if ( ! baza_helper_menu_exists( $id ) ) {
		return array();
	}
	$cached = baza_helper_menu_cache( $id );
	if ( null === $cached ) {
		$cached = baza_helper_menu_sanitize( (array) get_option( baza_helper_menu_option_name( $id ), array() ) );
		baza_helper_menu_cache( $id, $cached );
	}
	return $cached;
}

/** Saves the (already sanitized) tree of a menu. */
function baza_helper_menu_save( string $id, array $items ): bool {
	if ( ! baza_helper_menu_exists( $id ) ) {
		return false;
	}
	$name = baza_helper_menu_option_name( $id );
	if ( 'main' === $id ) {
		update_option( $name, $items );
	} else {
		update_option( $name, $items, false );
	}
	baza_helper_menu_cache();
	return true;
}

/**
 * The menus made with WordPress itself (Appearance > Menus): [ id, name, count, places ] for each, so the studio can see and take them over.
 *
 * @return array<int,array<string,mixed>>
 */
function baza_helper_menu_wp_menus(): array {
	$registered = get_registered_nav_menus();
	$places     = array();
	foreach ( (array) get_nav_menu_locations() as $slug => $term_id ) {
		if ( $term_id && isset( $registered[ $slug ] ) ) {
			$places[ (int) $term_id ][] = (string) $registered[ $slug ];
		}
	}
	$out = array();
	foreach ( wp_get_nav_menus() as $menu ) {
		$items = wp_get_nav_menu_items( $menu->term_id );
		$out[] = array(
			'id'     => (int) $menu->term_id,
			'name'   => (string) $menu->name,
			'count'  => is_array( $items ) ? count( $items ) : 0,
			'places' => $places[ (int) $menu->term_id ] ?? array(),
		);
	}
	return $out;
}

/**
 * A WordPress menu as studio items: the same tree, titles, links, classes, title attributes, rel and "open in a new tab"; every item is a
 * custom link (the address WordPress resolves for the page, post or category), so nothing breaks if a page is renamed later.
 *
 * @return array<int,array<string,mixed>>
 */
function baza_helper_menu_from_wp( int $term_id ): array {
	$wp_items = wp_get_nav_menu_items( $term_id );
	if ( ! is_array( $wp_items ) ) {
		return array();
	}
	$lang  = baza_helper_menu_default_lang();
	$items = array();
	foreach ( $wp_items as $wp_item ) {
		$xfn     = array_filter( preg_split( '/\s+/', (string) $wp_item->xfn ) ?: array() );
		$items[] = array(
			'id'           => 'wp' . (int) $wp_item->ID,
			'parent'       => (int) $wp_item->menu_item_parent ? 'wp' . (int) $wp_item->menu_item_parent : '',
			'order'        => (int) $wp_item->menu_order,
			'type'         => 'custom',
			'url'          => (string) $wp_item->url,
			'labels'       => array( $lang => wp_strip_all_tags( (string) $wp_item->title ) ),
			'class_item'   => implode( ' ', array_filter( array_map( 'strval', (array) $wp_item->classes ) ) ),
			'title_attr'   => (string) $wp_item->attr_title,
			'rel'          => array_values( $xfn ),
			'target_blank' => '_blank' === (string) $wp_item->target,
		);
	}
	return baza_helper_menu_sanitize( $items );
}

/** A new, empty menu. Returns its id or a WP_Error. */
function baza_helper_menu_create( string $name ) {
	$name  = trim( sanitize_text_field( $name ) );
	$menus = baza_helper_menus();
	if ( '' === $name ) {
		return new WP_Error( 'empty_name', __( 'Give the menu a name.', 'baza-helper' ) );
	}
	if ( count( $menus ) >= 30 ) {
		return new WP_Error( 'too_many', __( 'You can have up to 30 menus.', 'baza-helper' ) );
	}
	$base = substr( sanitize_title( $name ), 0, 30 );
	$base = '' !== $base ? $base : 'menu';
	$id   = $base;
	for ( $n = 2; isset( $menus[ $id ] ) || 'main' === $id; $n++ ) {
		$id = $base . '-' . $n;
	}
	$saved        = (array) get_option( BAZA_HELPER_MENUS_OPTION, array() );
	$saved[ $id ] = $name;
	update_option( BAZA_HELPER_MENUS_OPTION, $saved, false );
	return $id;
}

/** @return bool Whether the menu was renamed. */
function baza_helper_menu_rename( string $id, string $name ): bool {
	$name = trim( sanitize_text_field( $name ) );
	if ( '' === $name || ! baza_helper_menu_exists( $id ) ) {
		return false;
	}
	$saved        = (array) get_option( BAZA_HELPER_MENUS_OPTION, array() );
	$saved[ $id ] = $name;
	update_option( BAZA_HELPER_MENUS_OPTION, $saved, false );
	return true;
}

/** Deletes a menu and what points at it. "main" cannot be deleted (Baza Theme prints it). */
function baza_helper_menu_delete( string $id ): bool {
	if ( 'main' === $id || ! baza_helper_menu_exists( $id ) ) {
		return false;
	}
	$saved = (array) get_option( BAZA_HELPER_MENUS_OPTION, array() );
	unset( $saved[ $id ] );
	update_option( BAZA_HELPER_MENUS_OPTION, $saved, false );
	delete_option( baza_helper_menu_option_name( $id ) );
	baza_helper_menu_set_locations( array_diff( baza_helper_menu_locations(), array( $id ) ) );
	baza_helper_menu_cache();
	return true;
}

/**
 * Theme menu locations (register_nav_menus) that show one of these menus instead of the theme's own: [ location => menu id ].
 *
 * @return array<string,string>
 */
function baza_helper_menu_locations(): array {
	$saved = get_option( BAZA_HELPER_LOCATIONS_OPTION, array() );
	$menus = baza_helper_menus();
	$out   = array();
	foreach ( is_array( $saved ) ? $saved : array() as $location => $menu ) {
		$location = sanitize_key( (string) $location );
		if ( '' !== $location && isset( $menus[ (string) $menu ] ) ) {
			$out[ $location ] = (string) $menu;
		}
	}
	return $out;
}

function baza_helper_menu_set_locations( array $map ): void {
	$clean = array();
	$menus = baza_helper_menus();
	foreach ( $map as $location => $menu ) {
		$location = sanitize_key( (string) $location );
		if ( '' !== $location && isset( $menus[ (string) $menu ] ) ) {
			$clean[ $location ] = (string) $menu;
		}
	}
	update_option( BAZA_HELPER_LOCATIONS_OPTION, $clean, false );
}

/**
 * Every hall / service that exists, flattened and indexed by id. Empty when the booking calendar is not installed.
 *
 * @return array<int,array{id:int,title:string,image:string,description:string,parent:int}>
 */
function baza_helper_menu_flatten_halls( bool $public = true ): array {
	static $cache = array();
	$key          = (int) $public;
	if ( isset( $cache[ $key ] ) ) {
		return $cache[ $key ];
	}
	$flat    = array();
	$collect = static function ( array $services ) use ( &$flat, &$collect ): void {
		foreach ( $services as $service ) {
			$flat[ (int) $service['id'] ] = $service;
			if ( ! empty( $service['children'] ) ) {
				$collect( $service['children'] );
			}
		}
	};
	$collect( baza_helper_get_services( $public ) );
	$cache[ $key ] = $flat;
	return $flat;
}

/** @return int[] */
function baza_helper_menu_valid_hall_ids(): array {
	return array_keys( baza_helper_menu_flatten_halls( false ) );
}

/** The halls as the studio's pickers want them. */
function baza_helper_menu_halls_for_picker(): array {
	return array_values(
		array_map(
			static fn( array $hall ): array => array(
				'id'     => (int) $hall['id'],
				'title'  => (string) $hall['title'],
				'image'  => (string) $hall['image'],
				'parent' => (int) $hall['parent'],
			),
			baza_helper_menu_flatten_halls( false )
		)
	);
}

/** The #id / #parent_id anchor the booking calendar's single page selects a hall with. */
function baza_helper_menu_hall_url( int $hall_id ): string {
	$halls = baza_helper_menu_flatten_halls();
	if ( ! isset( $halls[ $hall_id ] ) ) {
		return '';
	}
	$parent = (int) $halls[ $hall_id ]['parent'];
	return trailingslashit( home_url( '/' ) ) . '#' . ( $parent ? $parent . '_' . $hall_id : (string) $hall_id );
}

/** A {lang_code: text} map, trimmed to plain codes; markup stripped unless $allow_html. */
function baza_helper_menu_sanitize_labels( $labels, bool $allow_html = false ): array {
	$out = array();
	foreach ( is_array( $labels ) ? $labels : array() as $code => $text ) {
		$code = sanitize_key( (string) $code );
		if ( '' !== $code ) {
			$out[ $code ] = $allow_html ? wp_kses_post( (string) $text ) : sanitize_text_field( (string) $text );
		}
	}
	return $out;
}

/** Space-separated CSS classes made safe, at most ten. */
function baza_helper_menu_sanitize_classes( $value ): string {
	$out = array();
	foreach ( preg_split( '/\s+/', trim( (string) $value ) ) ?: array() as $class ) {
		$class = sanitize_html_class( $class );
		if ( '' !== $class && ! in_array( $class, $out, true ) ) {
			$out[] = $class;
		}
	}
	return implode( ' ', array_slice( $out, 0, 10 ) );
}

/**
 * Extra attributes, "name=value" per line. Only data-* and aria-* names: nothing that can run script or restyle the page.
 *
 * @return array<string,string>
 */
function baza_helper_menu_sanitize_attrs( $value ): array {
	$lines = is_array( $value ) ? $value : preg_split( '/\R/', (string) $value );
	$out   = array();
	foreach ( (array) $lines as $key => $line ) {
		if ( is_array( $value ) ) {
			$name = (string) $key;
			$val  = (string) $line;
		} else {
			$parts = explode( '=', (string) $line, 2 );
			$name  = trim( $parts[0] );
			$val   = isset( $parts[1] ) ? trim( $parts[1], " \t\"'" ) : '';
		}
		$name = strtolower( $name );
		if ( preg_match( '/^(data|aria)-[a-z0-9_-]{1,40}$/', $name ) && count( $out ) < 12 ) {
			$out[ $name ] = sanitize_text_field( $val );
		}
	}
	return $out;
}

/** A pasted SVG icon, rebuilt from the plugin's strict allowlist; '' when it cannot be made safe. */
function baza_helper_menu_sanitize_svg( $svg ): string {
	$svg = trim( (string) $svg );
	if ( '' === $svg || strlen( $svg ) > 65536 || ! class_exists( '\BazaHelper\SiteIdentity\Svg' ) ) {
		return '';
	}
	$clean = \BazaHelper\SiteIdentity\Svg::sanitize( $svg );
	return is_wp_error( $clean ) ? '' : (string) $clean;
}

/** One block inside a mega panel; unknown types are dropped. */
function baza_helper_menu_sanitize_block( $block ): ?array {
	$block = is_array( $block ) ? $block : array();
	switch ( (string) ( $block['type'] ?? '' ) ) {
		case 'text':
			return array(
				'type'   => 'text',
				'labels' => baza_helper_menu_sanitize_labels( $block['labels'] ?? array(), true ),
			);
		case 'image':
			return array(
				'type'       => 'image',
				'url'        => esc_url_raw( (string) ( $block['url'] ?? '' ) ),
				'link'       => esc_url_raw( (string) ( $block['link'] ?? '' ) ),
				'alt'        => sanitize_text_field( (string) ( $block['alt'] ?? '' ) ),
				'link_label' => sanitize_text_field( (string) ( $block['link_label'] ?? '' ) ),
			);
		case 'hall_grid':
			$ids = array_map( 'intval', (array) ( $block['hall_ids'] ?? array() ) );
			return array(
				'type'     => 'hall_grid',
				'hall_ids' => array_values( array_intersect( $ids, baza_helper_menu_valid_hall_ids() ) ),
				'columns'  => max( 1, min( 4, (int) ( $block['columns'] ?? 1 ) ) ),
			);
		case 'links':
			$links = array();
			foreach ( (array) ( $block['links'] ?? array() ) as $link ) {
				$link    = is_array( $link ) ? $link : array();
				$links[] = array(
					'url'    => esc_url_raw( (string) ( $link['url'] ?? '' ) ),
					'labels' => baza_helper_menu_sanitize_labels( $link['labels'] ?? array() ),
				);
			}
			return array(
				'type'    => 'links',
				'links'   => $links,
				'columns' => max( 1, min( 4, (int) ( $block['columns'] ?? 1 ) ) ),
			);
	}
	return null;
}

/**
 * The posted tree, made safe: every field escaped or whitelisted, unknown item and block types dropped, hall and parent
 * references checked, cycles broken, so neither the studio nor the renderer ever meets a loop or a dangling reference.
 */
function baza_helper_menu_sanitize( $items ): array {
	$items = is_array( $items ) ? $items : array();
	$ids   = array();
	foreach ( $items as $item ) {
		$id = sanitize_key( (string) ( is_array( $item ) ? ( $item['id'] ?? '' ) : '' ) );
		if ( '' !== $id ) {
			$ids[ $id ] = true;
		}
	}

	$valid_halls = baza_helper_menu_valid_hall_ids();
	$out         = array();
	$seen        = array();

	foreach ( $items as $item ) {
		$item = is_array( $item ) ? $item : array();
		$id   = sanitize_key( (string) ( $item['id'] ?? '' ) );
		if ( '' === $id || isset( $seen[ $id ] ) ) {
			continue;
		}
		$seen[ $id ] = true;

		$parent = sanitize_key( (string) ( $item['parent'] ?? '' ) );
		if ( '' === $parent || $parent === $id || ! isset( $ids[ $parent ] ) ) {
			$parent = '';
		}
		$type = (string) ( $item['type'] ?? 'custom' );
		if ( ! in_array( $type, array( 'custom', 'hall', 'mega' ), true ) ) {
			$type = 'custom';
		}

		$clean = array(
			'id'         => $id,
			'parent'     => $parent,
			'order'      => (int) ( $item['order'] ?? 0 ),
			'type'       => $type,
			'url'        => 'custom' === $type ? esc_url_raw( (string) ( $item['url'] ?? '' ) ) : '',
			'hall_id'    => 'hall' === $type && in_array( (int) ( $item['hall_id'] ?? 0 ), $valid_halls, true ) ? (int) $item['hall_id'] : 0,
			'labels'     => baza_helper_menu_sanitize_labels( $item['labels'] ?? array() ),
			'blocks'     => array(),
			'panel_bg'   => sanitize_hex_color( (string) ( $item['panel_bg'] ?? '' ) ) ?: '',
			'panel_text' => sanitize_hex_color( (string) ( $item['panel_text'] ?? '' ) ) ?: '',
		);

		$icon_type = (string) ( $item['icon_type'] ?? '' );
		$icon_type = in_array( $icon_type, array( 'svg', 'image' ), true ) ? $icon_type : '';
		$icon_id   = 'image' === $icon_type ? absint( $item['icon_id'] ?? 0 ) : 0;
		if ( $icon_id && ! wp_attachment_is_image( $icon_id ) ) {
			$icon_id = 0;
		}
		$icon_svg = 'svg' === $icon_type ? baza_helper_menu_sanitize_svg( $item['icon_svg'] ?? '' ) : '';
		if ( ( 'svg' === $icon_type && '' === $icon_svg ) || ( 'image' === $icon_type && ! $icon_id ) ) {
			$icon_type = '';
		}
		$pos   = (string) ( $item['icon_pos'] ?? 'before' );
		$rel   = array_values( array_intersect( array( 'nofollow', 'noopener', 'noreferrer', 'sponsored', 'ugc', 'external' ), array_map( 'strval', (array) ( $item['rel'] ?? array() ) ) ) );
		$clean = array_merge(
			$clean,
			array(
				'icon_type'    => $icon_type,
				'icon_svg'     => $icon_svg,
				'icon_id'      => $icon_id,
				'icon_pos'     => in_array( $pos, array( 'before', 'after', 'only' ), true ) ? $pos : 'before',
				'class_item'   => baza_helper_menu_sanitize_classes( $item['class_item'] ?? '' ),
				'class_link'   => baza_helper_menu_sanitize_classes( $item['class_link'] ?? '' ),
				'html_id'      => sanitize_html_class( (string) ( $item['html_id'] ?? '' ) ),
				'title_attr'   => sanitize_text_field( (string) ( $item['title_attr'] ?? '' ) ),
				'aria_label'   => sanitize_text_field( (string) ( $item['aria_label'] ?? '' ) ),
				'rel'          => $rel,
				'target_blank' => ! empty( $item['target_blank'] ),
				'attrs'        => baza_helper_menu_sanitize_attrs( $item['attrs'] ?? array() ),
			)
		);

		if ( 'mega' === $type ) {
			foreach ( (array) ( $item['blocks'] ?? array() ) as $block ) {
				$block = baza_helper_menu_sanitize_block( $block );
				if ( null !== $block ) {
					$clean['blocks'][] = $block;
				}
			}
		}
		$out[] = $clean;
	}

	// Break cycles before the studio or the recursive renderer sees them.
	$parents = array_column( $out, 'parent', 'id' );
	foreach ( $out as &$entry ) {
		$visited  = array( $entry['id'] => true );
		$ancestor = $entry['parent'];
		while ( '' !== $ancestor ) {
			if ( isset( $visited[ $ancestor ] ) ) {
				$entry['parent'] = '';
				break;
			}
			$visited[ $ancestor ] = true;
			$ancestor             = $parents[ $ancestor ] ?? '';
		}
	}
	unset( $entry );
	return $out;
}
