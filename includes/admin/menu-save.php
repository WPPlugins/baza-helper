<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'wp_ajax_baza_helper_save_menu',
	static function (): void {
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'baza-helper' ) ) );
		}

		check_ajax_referer( 'baza_helper_menu_save', 'nonce' );

		$posted = \BazaHelper\Request::posted_json( 'items' );
		if ( ! is_array( $posted ) ) {
			wp_send_json_error( array( 'message' => __( 'Nothing usable was sent.', 'baza-helper' ) ) );
		}

		// A pasted SVG icon that cannot be made safe is refused with a reason, not silently dropped.
		foreach ( $posted as $entry ) {
			if ( is_array( $entry ) && 'svg' === ( $entry['icon_type'] ?? '' ) && '' !== trim( (string) ( $entry['icon_svg'] ?? '' ) ) && class_exists( '\BazaHelper\SiteIdentity\Svg' ) ) {
				$checked = \BazaHelper\SiteIdentity\Svg::sanitize( (string) $entry['icon_svg'] );
				if ( is_wp_error( $checked ) ) {
					wp_send_json_error( array( 'message' => $checked->get_error_message() ) );
				}
			}
		}

		$menu = isset( $_POST['menu'] ) ? sanitize_key( wp_unslash( $_POST['menu'] ) ) : 'main';
		if ( ! baza_helper_menu_exists( $menu ) ) {
			wp_send_json_error( array( 'message' => __( 'This menu no longer exists.', 'baza-helper' ) ) );
		}

		$clean = baza_helper_menu_sanitize( $posted );
		baza_helper_menu_save( $menu, $clean );

		wp_send_json_success(
			array(
				'message' => __( 'Menu saved.', 'baza-helper' ),
				'items'   => $clean,
			)
		);
	}
);


/** What the studio needs to draw the menu list and the placement panel. */
function baza_helper_menu_overview(): array {
	$menus = array();
	foreach ( baza_helper_menus() as $id => $name ) {
		$menus[] = array(
			'id'    => $id,
			'name'  => $name,
			'count' => count( baza_helper_menu_get( $id ) ),
		);
	}
	$locations = array();
	foreach ( get_registered_nav_menus() as $slug => $label ) {
		$locations[] = array(
			'slug'  => (string) $slug,
			'label' => (string) $label,
		);
	}
	return array(
		'menus'     => $menus,
		'locations' => $locations,
		'assigned'  => (object) baza_helper_menu_locations(),
		'isBlock'   => function_exists( 'wp_is_block_theme' ) && wp_is_block_theme(),
		'wpMenus'   => baza_helper_menu_wp_menus(),
	);
}

/** Opens one menu: its items plus the overview. */
add_action(
	'wp_ajax_baza_helper_menu_load',
	static function (): void {
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'baza-helper' ) ) );
		}
		check_ajax_referer( 'baza_helper_menu_save', 'nonce' );
		$menu = isset( $_POST['menu'] ) ? sanitize_key( wp_unslash( $_POST['menu'] ) ) : 'main';
		if ( ! baza_helper_menu_exists( $menu ) ) {
			wp_send_json_error( array( 'message' => __( 'This menu no longer exists.', 'baza-helper' ) ) );
		}
		wp_send_json_success( array_merge( baza_helper_menu_overview(), array( 'menu' => $menu, 'items' => baza_helper_menu_get( $menu ) ) ) );
	}
);

/** Create, rename and delete menus; point theme locations at menus. */
add_action(
	'wp_ajax_baza_helper_menu_manage',
	static function (): void {
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'baza-helper' ) ) );
		}
		check_ajax_referer( 'baza_helper_menu_save', 'nonce' );

		$do   = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$menu = isset( $_POST['menu'] ) ? sanitize_key( wp_unslash( $_POST['menu'] ) ) : '';
		$name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';

		if ( 'create' === $do ) {
			$created = baza_helper_menu_create( $name );
			if ( is_wp_error( $created ) ) {
				wp_send_json_error( array( 'message' => $created->get_error_message() ) );
			}
			$menu = $created;
		} elseif ( 'import' === $do ) {
			// Takes a menu made with WordPress (Appearance > Menus) into the studio as a new menu; the WordPress menu itself is left as it is.
			$term_id = isset( $_POST['wp_menu'] ) ? absint( $_POST['wp_menu'] ) : 0;
			$wp_menu = $term_id ? wp_get_nav_menu_object( $term_id ) : false;
			if ( ! $wp_menu ) {
				wp_send_json_error( array( 'message' => __( 'This WordPress menu was not found.', 'baza-helper' ) ) );
			}
			$created = baza_helper_menu_create( '' !== $name ? $name : $wp_menu->name );
			if ( is_wp_error( $created ) ) {
				wp_send_json_error( array( 'message' => $created->get_error_message() ) );
			}
			$menu = $created;
			baza_helper_menu_save( $menu, baza_helper_menu_from_wp( $term_id ) );
			if ( ! empty( $_POST['assign'] ) ) {
				$map = baza_helper_menu_locations();
				foreach ( (array) get_nav_menu_locations() as $slug => $assigned ) {
					if ( (int) $assigned === $term_id ) {
						$map[ (string) $slug ] = $menu;
					}
				}
				baza_helper_menu_set_locations( $map );
			}
		} elseif ( 'rename' === $do ) {
			if ( ! baza_helper_menu_rename( $menu, $name ) ) {
				wp_send_json_error( array( 'message' => __( 'Could not rename the menu.', 'baza-helper' ) ) );
			}
		} elseif ( 'delete' === $do ) {
			if ( ! baza_helper_menu_delete( $menu ) ) {
				wp_send_json_error( array( 'message' => __( 'The main menu cannot be deleted.', 'baza-helper' ) ) );
			}
			$menu = 'main';
		} elseif ( 'locations' === $do ) {
			$posted = \BazaHelper\Request::posted_json( 'locations' );
			if ( ! is_array( $posted ) ) {
				wp_send_json_error( array( 'message' => __( 'Nothing usable was sent.', 'baza-helper' ) ) );
			}
			$registered = get_registered_nav_menus();
			$map        = array();
			foreach ( $posted as $slug => $id ) {
				$slug = sanitize_key( (string) $slug );
				// A location the theme registered, and a menu that exists (its id is one of the plugin's own menus, never free text).
				if ( isset( $registered[ $slug ] ) && is_scalar( $id ) && baza_helper_menu_exists( sanitize_key( (string) $id ) ) ) {
					$map[ $slug ] = sanitize_key( (string) $id );
				}
			}
			baza_helper_menu_set_locations( $map );
		} else {
			wp_send_json_error( array( 'message' => __( 'Unknown action.', 'baza-helper' ) ) );
		}

		$menu = baza_helper_menu_exists( $menu ) ? $menu : 'main';
		wp_send_json_success( array_merge( baza_helper_menu_overview(), array( 'menu' => $menu, 'items' => baza_helper_menu_get( $menu ) ) ) );
	}
);
