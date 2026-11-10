<?php
/**
 * Helper `list-filters`: a drop-down for every taxonomy above a post list (tablenav top), made by WordPress's own function, so it looks like the
 * category filter of WordPress. No settings: every taxonomy that has an admin screen and is not filtered by WordPress itself gets one. Off by default.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class ListFilters {

	/** A taxonomy with more terms than this is left out: a drop-down of thousands of tags is not a filter. */
	private const MAX_TERMS = 300;

	public static function boot(): void {
		add_action( 'restrict_manage_posts', array( self::class, 'print_filters' ), 20, 2 );
		add_action( 'pre_get_posts', array( self::class, 'filter_query' ) );
	}

	private static function active(): bool {
		return class_exists( '\\BazaHelper\\Helpers' ) && Helpers::enabled( 'list-filters' );
	}

	/** @return \WP_Taxonomy[] The taxonomies to offer for a post type. */
	public static function taxonomies( string $post_type ): array {
		$out = array();
		foreach ( get_object_taxonomies( $post_type, 'objects' ) as $tax ) {
			if ( ! $tax->show_ui || ! $tax->show_in_menu && ! $tax->show_admin_column && ! $tax->public ) {
				continue; }
			if ( 'category' === $tax->name && 'post' === $post_type ) {
				continue; } // WordPress prints this one itself.
			$out[ $tax->name ] = $tax;
		}
		return (array) apply_filters( 'baza_helper_list_filter_taxonomies', $out, $post_type );
	}

	/** The name of the address parameter of a taxonomy: its query variable when it has one, else its own name. */
	private static function param( \WP_Taxonomy $tax ): string {
		return is_string( $tax->query_var ) && '' !== $tax->query_var ? $tax->query_var : $tax->name;
	}

	public static function print_filters( $post_type = '', $which = 'top' ): void {
		if ( ! self::active() || 'top' !== $which || ! is_string( $post_type ) || '' === $post_type ) {
			return; }
		foreach ( self::taxonomies( $post_type ) as $tax ) {
			if ( (int) wp_count_terms( array( 'taxonomy' => $tax->name, 'hide_empty' => false ) ) > self::MAX_TERMS ) {
				continue; }
			$param = self::param( $tax );
			wp_dropdown_categories(
				array(
					/* translators: %s: plural name of a taxonomy, for example "All Tags". */
					'show_option_all' => sprintf( __( 'All %s', 'baza-helper' ), $tax->labels->name ),
					'taxonomy'        => $tax->name,
					'name'            => $param,
					'id'              => 'baza-helper-filter-' . $tax->name,
					'orderby'         => 'name',
					'value_field'     => 'slug',
					'selected'        => isset( $_GET[ $param ] ) ? sanitize_title( wp_unslash( $_GET[ $param ] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A list filter, nothing is saved.
					'hierarchical'    => (bool) $tax->hierarchical,
					'hide_empty'      => false,
					'show_count'      => false,
					'class'           => 'postform',
				)
			);
		}
	}

	/** A taxonomy that has no query variable is read from its parameter here. */
	public static function filter_query( \WP_Query $query ): void {
		if ( ! is_admin() || ! $query->is_main_query() || ! self::active() ) {
			return; }
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'edit' !== $screen->base || '' === $screen->post_type ) {
			return; }
		foreach ( self::taxonomies( $screen->post_type ) as $tax ) {
			$param = self::param( $tax );
			if ( $param !== $tax->name || empty( $_GET[ $param ] ) || ! is_string( $_GET[ $param ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A list filter, nothing is saved.
				continue; }
			$tax_query   = (array) $query->get( 'tax_query' );
			$tax_query[] = array(
				'taxonomy' => $tax->name,
				'field'    => 'slug',
				'terms'    => sanitize_title( wp_unslash( $_GET[ $param ] ) ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A list filter, nothing is saved.
			);
			$query->set( 'tax_query', $tax_query );
		}
	}
}

ListFilters::boot();
