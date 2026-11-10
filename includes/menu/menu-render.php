<?php
/**
 * The menu tree on the site, for any theme: the `[baza_helper_menu]` shortcode (`[baza_menu]` still works) and baza_helper_menu() for a template.
 * Plain, accessible markup (a nav, nested lists, real buttons for mega panels) with a small stylesheet and script that
 * load only on pages that print a menu. Themes restyle it through the CSS variables documented in assets/scss/_front-menu.scss.
 *
 * Baza Theme prints the same tree with its own header markup; this renderer never replaces that.
 *
 * @package BazaHelper
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The label a visitor sees: their language, else the first one filled in. */
function baza_helper_menu_label( array $labels, string $fallback = '' ): string {
	if ( ! $labels ) {
		return $fallback;
	}
	$current = baza_helper_menu_current_lang();
	if ( $current && isset( $labels[ $current ] ) && '' !== $labels[ $current ] ) {
		return (string) $labels[ $current ];
	}
	foreach ( $labels as $text ) {
		if ( '' !== $text ) {
			return (string) $text;
		}
	}
	return $fallback;
}

function baza_helper_menu_item_url( array $item ): string {
	if ( 'hall' === $item['type'] ) {
		return baza_helper_menu_hall_url( (int) $item['hall_id'] );
	}
	return 'custom' === $item['type'] ? (string) $item['url'] : '';
}

function baza_helper_menu_item_visible( array $item ): bool {
	if ( 'hall' === ( $item['type'] ?? '' ) && '' === baza_helper_menu_hall_url( (int) ( $item['hall_id'] ?? 0 ) ) ) {
		return false;
	}
	return ! baza_helper_hidden_service_link( (string) ( $item['url'] ?? '' ) );
}

/** The items whose parent is $id, in saved order. */
function baza_helper_menu_children( array $items, string $id ): array {
	$children = array_values( array_filter( $items, static fn( array $item ): bool => $item['parent'] === $id ) );
	usort( $children, static fn( array $a, array $b ): int => $a['order'] <=> $b['order'] );
	return array_values( array_filter( $children, 'baza_helper_menu_item_visible' ) );
}

/** The item's icon as HTML ('' when none). The SVG was rebuilt from an allowlist when the menu was saved. */
function baza_helper_menu_icon( array $item ): string {
	$type = (string) ( $item['icon_type'] ?? '' );
	if ( 'svg' === $type && ! empty( $item['icon_svg'] ) ) {
		return '<span class="menu-icon menu-icon-svg" aria-hidden="true">' . $item['icon_svg'] . '</span>';
	}
	if ( 'image' === $type && ! empty( $item['icon_id'] ) ) {
		$img = wp_get_attachment_image(
			(int) $item['icon_id'],
			'thumbnail',
			false,
			array(
				'class'    => 'menu-icon-img',
				'alt'      => '',
				'loading'  => 'lazy',
				'decoding' => 'async',
			)
		);
		return '' === $img ? '' : '<span class="menu-icon menu-icon-image" aria-hidden="true">' . $img . '</span>';
	}
	return '';
}

/**
 * Escaped attribute strings, each with a leading space.
 *
 * @return array{common:string,link:string}
 */
function baza_helper_menu_link_attributes( array $item, string $label, bool $icon_only ): array {
	$common = '';
	if ( ! empty( $item['title_attr'] ) ) {
		$common .= ' title="' . esc_attr( $item['title_attr'] ) . '"';
	}
	$aria = (string) ( $item['aria_label'] ?? '' );
	if ( '' === $aria && $icon_only ) {
		$aria = $label;
	}
	if ( '' !== $aria ) {
		$common .= ' aria-label="' . esc_attr( $aria ) . '"';
	}
	foreach ( (array) ( $item['attrs'] ?? array() ) as $name => $value ) {
		if ( preg_match( '/^(data|aria)-[a-z0-9_-]{1,40}$/', (string) $name ) ) {
			$common .= ' ' . $name . '="' . esc_attr( (string) $value ) . '"';
		}
	}
	$link = '';
	$rel  = (array) ( $item['rel'] ?? array() );
	if ( ! empty( $item['target_blank'] ) ) {
		$link .= ' target="_blank"';
		$rel[] = 'noopener';
	}
	$rel = array_unique( array_filter( array_map( 'strval', $rel ) ) );
	if ( $rel ) {
		$link .= ' rel="' . esc_attr( implode( ' ', $rel ) ) . '"';
	}
	return array(
		'common' => $common,
		'link'   => $link,
	);
}

/** One block of a mega panel. */
function baza_helper_menu_render_block( array $block ): void {
	switch ( $block['type'] ) {
		case 'text':
			$text = baza_helper_menu_label( $block['labels'] );
			if ( '' !== $text ) {
				echo '<div class="baza-helper-mega-block baza-helper-mega-text">' . wp_kses_post( $text ) . '</div>';
			}
			return;

		case 'image':
			if ( '' === $block['url'] ) {
				return;
			}
			$alt = trim( (string) ( $block['alt'] ?? '' ) );
			$img = '<img src="' . esc_url( $block['url'] ) . '" alt="' . esc_attr( $alt ) . '" loading="lazy">';
			if ( $block['link'] ) {
				$label = trim( (string) ( $block['link_label'] ?? '' ) );
				if ( '' === $label && '' === $alt ) {
					$label = __( 'View details', 'baza-helper' );
				}
				$img = '<a href="' . esc_url( $block['link'] ) . '"' . ( '' !== $label ? ' aria-label="' . esc_attr( $label ) . '"' : '' ) . '>' . $img . '</a>';
			}
			echo wp_kses( '<div class="baza-helper-mega-block baza-helper-mega-image">' . $img . '</div>', baza_helper_allowed_html() );
			return;

		case 'hall_grid':
			$halls = baza_helper_menu_flatten_halls();
			$ids   = array_values( array_filter( (array) $block['hall_ids'], static fn( $id ): bool => isset( $halls[ $id ] ) ) );
			if ( ! $ids ) {
				return;
			}
			$columns = max( 1, min( 4, (int) ( $block['columns'] ?? 1 ) ) );
			echo '<div class="baza-helper-mega-block baza-helper-mega-grid" data-columns="' . (int) $columns . '">';
			foreach ( $ids as $hall_id ) {
				$hall = $halls[ $hall_id ];
				echo '<a class="baza-helper-mega-hall" href="' . esc_url( baza_helper_menu_hall_url( (int) $hall_id ) ) . '">';
				if ( $hall['image'] ) {
					echo '<img src="' . esc_url( $hall['image'] ) . '" alt="" loading="lazy">';
				}
				echo '<span>' . esc_html( $hall['title'] ) . '</span></a>';
			}
			echo '</div>';
			return;

		case 'links':
			if ( empty( $block['links'] ) ) {
				return;
			}
			$columns = max( 1, min( 4, (int) ( $block['columns'] ?? 1 ) ) );
			echo '<div class="baza-helper-mega-block baza-helper-mega-links" data-columns="' . (int) $columns . '">';
			foreach ( $block['links'] as $link ) {
				$label = baza_helper_menu_label( $link['labels'] );
				if ( '' !== $label ) {
					echo '<a href="' . esc_url( $link['url'] ) . '">' . esc_html( $label ) . '</a>';
				}
			}
			echo '</div>';
			return;
	}
}

/** One item with its submenu or mega panel and, recursively, its children. */
function baza_helper_menu_render_item( array $item, array $all_items ): void {
	if ( ! baza_helper_menu_item_visible( $item ) ) {
		return;
	}
	$children = baza_helper_menu_children( $all_items, $item['id'] );
	$is_mega  = 'mega' === $item['type'];
	if ( $is_mega && ! empty( $item['blocks'] ) ) {
		$halls          = baza_helper_menu_flatten_halls();
		$before         = count( $item['blocks'] );
		$item['blocks'] = array_values( array_filter( $item['blocks'], static fn( $block ): bool => 'hall_grid' !== $block['type'] || array_intersect( (array) $block['hall_ids'], array_keys( $halls ) ) ) );
		if ( $before && ! $item['blocks'] && ! $children ) {
			return;
		}
	}
	$has_panel = $children || ( $is_mega && ! empty( $item['blocks'] ) );
	$panel_id  = wp_unique_id( 'baza-helper-menu-panel-' );
	$style     = '';
	foreach ( array(
		'panel_bg'   => '--baza-helper-menu-panel-bg',
		'panel_text' => '--baza-helper-menu-panel-text',
	) as $key => $property ) {
		$color = sanitize_hex_color( $item[ $key ] ?? '' );
		if ( $color ) {
			$style .= $property . ':' . $color . ';';
		}
	}

	$icon_only = ! empty( $item['icon_type'] ) && 'only' === ( $item['icon_pos'] ?? '' );
	$classes   = array( 'menu-item' );
	if ( ! empty( $item['class_item'] ) ) {
		$classes = array_merge( $classes, explode( ' ', (string) $item['class_item'] ) );
	}
	if ( ! empty( $item['icon_type'] ) ) {
		$classes[] = 'has-menu-icon';
		$classes[] = 'menu-icon-' . ( $item['icon_pos'] ?? 'before' );
	}
	if ( $has_panel ) {
		$classes[] = 'menu-item-has-children';
	}
	if ( $is_mega ) {
		$classes[] = 'has-mega-panel';
	}
	$label = baza_helper_menu_label( $item['labels'] );
	$attrs = baza_helper_menu_link_attributes( $item, $label, $icon_only );
	$icon  = baza_helper_menu_icon( $item );
	$inner = ( 'before' === ( $item['icon_pos'] ?? 'before' ) || $icon_only ? $icon : '' )
		. '<span class="menu-label' . ( $icon_only ? ' screen-reader-text' : '' ) . '">' . esc_html( $label ) . '</span>'
		. ( 'after' === ( $item['icon_pos'] ?? '' ) ? $icon : '' );

	echo '<li class="' . esc_attr( implode( ' ', $classes ) ) . '"' . ( ! empty( $item['html_id'] ) ? ' id="' . esc_attr( $item['html_id'] ) . '"' : '' ) . '>';
	if ( $is_mega && $has_panel ) {
		echo wp_kses( '<button type="button" class="baza-helper-menu-trigger' . ( ! empty( $item['class_link'] ) ? ' ' . esc_attr( $item['class_link'] ) : '' ) . '" aria-expanded="false" aria-controls="' . esc_attr( $panel_id ) . '"' . $attrs['common'] . '>' . $inner . '</button>', baza_helper_allowed_html() );
		echo '<div class="baza-helper-mega-panel" id="' . esc_attr( $panel_id ) . '"' . ( $style ? ' style="' . esc_attr( $style ) . '"' : '' ) . '>';
		foreach ( $item['blocks'] as $block ) {
			baza_helper_menu_render_block( $block );
		}
		if ( $children ) {
			echo '<ul class="baza-helper-mega-children">';
			foreach ( $children as $child ) {
				baza_helper_menu_render_item( $child, $all_items );
			}
			echo '</ul>';
		}
		echo '</div>';
	} else {
		$url = baza_helper_menu_item_url( $item );
		echo wp_kses( '<a href="' . esc_url( '' !== $url ? $url : '#' ) . '"' . ( ! empty( $item['class_link'] ) ? ' class="' . esc_attr( $item['class_link'] ) . '"' : '' ) . $attrs['common'] . $attrs['link'] . '>' . $inner . '</a>', baza_helper_allowed_html() );
		if ( $children ) {
			echo '<ul class="sub-menu">';
			foreach ( $children as $child ) {
				baza_helper_menu_render_item( $child, $all_items );
			}
			echo '</ul>';
		}
	}
	echo '</li>';
}

/**
 * The menu as HTML.
 *
 * @param array $args menu (id, default main), class (extra classes for the nav), label (accessible name of the nav).
 */
function baza_helper_menu_html( array $args = array() ): string {
	$args = wp_parse_args(
		$args,
		array(
			'menu'  => 'main',
			'class' => '',
			'label' => '',
		)
	);
	$menu = sanitize_key( (string) $args['menu'] );
	$menu = baza_helper_menu_exists( $menu ) ? $menu : 'main';
	if ( '' === (string) $args['label'] ) {
		$args['label'] = baza_helper_menus()[ $menu ];
	}
	$all  = baza_helper_menu_get( $menu );
	$top  = baza_helper_menu_children( $all, '' );
	if ( ! $top ) {
		return '';
	}
	\BazaHelper\Assets::front( 'widgets' );
	\BazaHelper\Assets::front( 'menu' );
	$list_id = wp_unique_id( 'baza-helper-menu-list-' );
	ob_start();
	echo '<nav class="' . esc_attr( trim( 'baza-helper-menu ' . sanitize_text_field( (string) $args['class'] ) ) ) . '" aria-label="' . esc_attr( (string) $args['label'] ) . '">';
	echo '<button type="button" class="baza-helper-menu-toggle" aria-expanded="false" aria-controls="' . esc_attr( $list_id ) . '"><span class="screen-reader-text">' . esc_html__( 'Menu', 'baza-helper' ) . '</span><span class="baza-helper-menu-bars" aria-hidden="true"></span></button>';
	echo '<ul class="baza-helper-menu-list" id="' . esc_attr( $list_id ) . '">';
	foreach ( $top as $item ) {
		baza_helper_menu_render_item( $item, $all );
	}
	echo '</ul></nav>';
	return (string) ob_get_clean();
}

/** Prints the menu (for a theme template). */
function baza_helper_menu( array $args = array() ): void {
	echo wp_kses( baza_helper_menu_html( $args ), baza_helper_allowed_html() );
}

/** The `[baza_helper_menu]` shortcode; `[baza_menu]` (its first name) stays registered so pages that use it keep working. */
foreach ( array( 'baza_helper_menu', 'baza_menu' ) as $baza_helper_tag ) {
	add_shortcode(
		$baza_helper_tag,
		static function ( $atts, $content = '', $tag = 'baza_helper_menu' ): string {
			$atts = shortcode_atts(
				array(
					'id'    => 'main',
					'class' => '',
					'label' => '',
				),
				(array) $atts,
				$tag
			);
			$atts['menu'] = $atts['id'];
			unset( $atts['id'] );
			return baza_helper_menu_html( array_filter( $atts, static fn( $value ): bool => '' !== $value ) );
		}
	);
}

/**
 * Theme menu locations the user pointed at one of these menus: the theme's wp_nav_menu() call prints it instead of its own.
 * Returning a string from pre_wp_nav_menu short-circuits wp_nav_menu().
 */
add_filter(
	'pre_wp_nav_menu',
	static function ( $output, $args ) {
		$location = is_object( $args ) ? sanitize_key( (string) ( $args->theme_location ?? '' ) ) : '';
		if ( '' === $location || null !== $output ) {
			return $output;
		}
		$map = baza_helper_menu_locations();
		if ( ! isset( $map[ $location ] ) ) {
			return $output;
		}
		$html = baza_helper_menu_html( array( 'menu' => $map[ $location ] ) );
		return '' !== $html ? $html : $output;
	},
	10,
	2
);

/** Block "Baza menu": prints one of the menus; works in block themes (Site Editor) and in content. */
add_action(
	'init',
	static function (): void {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		\BazaHelper\Assets::register();
		register_block_type(
			'baza-helper/menu',
			array(
				'api_version'     => 3,
				'title'           => __( 'Baza menu', 'baza-helper' ),
				'description'     => __( 'Prints one of the menus built in Menu studio.', 'baza-helper' ),
				'category'        => 'design',
				'icon'            => 'menu',
				'attributes'      => array( 'menu' => array( 'type' => 'string', 'default' => 'main' ) ),
				'editor_script'   => 'baza-helper-menu-block',
				'render_callback' => static fn( array $attributes ): string => baza_helper_menu_html( array( 'menu' => (string) ( $attributes['menu'] ?? 'main' ) ) ),
			)
		);
	}
);

add_action(
	'enqueue_block_editor_assets',
	static function (): void {
		if ( wp_script_is( 'baza-helper-menu-block', 'registered' ) ) {
			wp_add_inline_script( 'baza-helper-menu-block', 'window.bazaHelperMenus = ' . wp_json_encode( baza_helper_menus() ) . ';', 'before' );
		}
	}
);

