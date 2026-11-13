<?php
/**
 * Helper `draft-notice`: the admin bar warns while drafts of the chosen post types are waiting (nothing is published by it). The post types are
 * ticked on the Helpers tab (option `baza_helper_helpers`, key `draft_types`; never saved = pages and posts). Off by default.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class DraftNotice {

	/** @return array<string,array<string,mixed>> */
	public static function rows(): array {
		return array(
			'draft-notice' => array(
				'title'     => __( 'Warn about drafts', 'baza-helper' ),
				'text'      => __( 'While pages, posts or other content of the post types you tick below are left as drafts, the admin bar shows a yellow line with their number and a link to the list of drafts. Nothing is published by it.', 'baza-helper' ),
				'available' => class_exists( '\\BazaHelper\\AdminBar' ),
				'default'   => 0,
			),
		);
	}

	/** @return array<string,\WP_Post_Type> Public post types a draft can be checked for. */
	public static function available_types(): array {
		$types = get_post_types( array( 'public' => true ), 'objects' );
		unset( $types['attachment'] );
		return $types;
	}

	/** @return string[] The ticked post types that exist. */
	public static function types(): array {
		$saved = get_option( Helpers::OPTION, array() );
		$list  = is_array( $saved ) && isset( $saved['draft_types'] ) && is_array( $saved['draft_types'] ) ? $saved['draft_types'] : array( 'page', 'post' );
		return array_values( array_filter( array_map( 'sanitize_key', $list ), static fn( $t ) => post_type_exists( $t ) ) );
	}

	/**
	 * Lines for the admin bar.
	 *
	 * @return array<int,array<string,string>>
	 */
	public static function warnings(): array {
		if ( ! Helpers::enabled( 'draft-notice' ) ) {
			return array();
		}

		$total = 0;
		$parts = array();
		$first = '';
		foreach ( self::types() as $type ) {
			$object = get_post_type_object( $type );
			$count  = (int) ( wp_count_posts( $type )->draft ?? 0 );
			if ( ! $object || $count < 1 ) {
				continue;
			}
			$total  += $count;
			$parts[] = $count . ' ' . $object->labels->name;
			$first   = '' === $first ? $type : $first;
		}
		if ( ! $total ) {
			return array();
		}

		return array(
			array(
				'id'    => 'drafts',
				/* translators: %d: number of drafts. */
				'title' => sprintf( _n( '%d draft is waiting', '%d drafts are waiting', $total, 'baza-helper' ), $total ),
				'text'  => implode( ', ', $parts ),
				'url'   => admin_url( 'edit.php?post_status=draft&post_type=' . $first ),
				'level' => 'medium',
			),
		);
	}
}
