<?php
/**
 * Booking-calendar service helpers, defined only when the active theme has not already.
 * Baza Theme ships the same functions; whichever loads first is used.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// ── Services helpers ──────────────────────────────────────────────────────────

if ( ! function_exists( 'baza_helper_service_visible' ) ) {
	/** Public storefront visibility also applies to descendants of a hidden service. */
	function baza_helper_service_visible( int $id ): bool {
		$post = get_post( $id );
		if ( ! $post || $post->post_status !== 'publish' ) {
			return false;}
		foreach ( array_merge( array( $id ), get_post_ancestors( $id ) )as$ancestor ) {
			$parent = get_post( $ancestor );
			if ( ! $parent || $parent->post_status !== 'publish' || get_post_meta( $ancestor, 'hide_from_customers', true ) === 'on' ) {
				return false;}
		}
		return true;
	}
}

if ( ! function_exists( 'baza_helper_hidden_service_link' ) ) {
	/** Manual same-site anchors must not reintroduce a known hidden service. */
	function baza_helper_hidden_service_link( string $url ): bool {
		$parts = wp_parse_url( $url );
		$home  = wp_parse_url( home_url( '/' ) );
		if ( isset( $parts['host'] ) && strtolower( $parts['host'] ) !== strtolower( $home['host'] ) ) {
			return false;}
		if ( ! preg_match( '/^(\d+)(?:_(\d+))?$/', $parts['fragment'] ?? '', $match ) ) {
			return false;}
		$type = baza_helper_plugin_const( 'SERVICE_POST_TYPE', 'baza_bc_services' );
		foreach ( array_slice( $match, 1 )as$id ) {
			$post = get_post( (int) $id );
			if ( $post && $post->post_type === $type && ! baza_helper_service_visible( (int) $id ) ) {
				return true;}
		}
		return false;
	}
}


if ( ! function_exists( 'baza_helper_get_services' ) ) {
	/**
	 * Returns published BBC services as a hierarchical tree.
	 * Top-level items may contain a `children` array of nested services.
	 *
	 * @return array<int,array{slug:string,title:string,id:int,parent:int,children:array}>
	 */
	function baza_helper_get_services( bool $public = true ): array {
		if ( ! function_exists( 'apply_filters' ) ) {
			return array();
		}

		$query = apply_filters( baza_helper_plugin_hook( 'get_services' ), array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- The booking plugin's own hook, named by its own prefix.

		if ( ! ( $query instanceof WP_Query ) || ! $query->have_posts() ) {
			return array();
		}

		// Pass 1: index all services by ID
		$by_id = array();
		foreach ( $query->posts as $post ) {
			if ( $public && ! baza_helper_service_visible( (int) $post->ID ) ) {
				continue; }
			$excerpt = $post->post_excerpt
				? $post->post_excerpt
				: wp_trim_words( $post->post_content, 18, '…' );

			$by_id[ $post->ID ] = array(
				'slug'        => $post->post_name,
				'title'       => $post->post_title,
				'id'          => (int) $post->ID,
				'parent'      => (int) $post->post_parent,
				'children'    => array(),
				'image'       => (string) ( get_the_post_thumbnail_url( $post->ID, 'thumbnail' ) ?: '' ),
				'image_id'    => (int) get_post_thumbnail_id( $post->ID ),
				'description' => (string) $excerpt,
			);
		}

		// Pass 2: attach child IDs to parents; collect top-level IDs.
		// Children whose parent is not in $by_id (draft / unpublished) are skipped entirely
		// so they do not appear as orphaned top-level items.
		$top_ids = array();
		foreach ( $by_id as $id => $item ) {
			$pid = $item['parent'];
			if ( $pid ) {
				if ( isset( $by_id[ $pid ] ) ) {
					$by_id[ $pid ]['children'][] = $id;
				}
				// else: parent is draft or missing - skip child
			} else {
				$top_ids[] = $id;
			}
		}

		// Pass 3: recursively resolve child IDs into full items
		$resolve = static function ( int $id ) use ( &$by_id, &$resolve ): array {
			$item             = $by_id[ $id ];
			$item['children'] = array_map( static fn( int $cid ) => $resolve( $cid ), $item['children'] );
			return $item;
		};

		return array_map( $resolve, $top_ids );
	}
}
