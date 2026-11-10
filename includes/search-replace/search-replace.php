<?php
/**
 * Find and replace: an exact text searched through the posts, their custom fields (Elementor, Carbon Fields, ACF) and, if asked, the options;
 * every place it is found is listed with the text around it, any of them can be left out, and only then is the replacement made.
 *
 * Serialized values and JSON (Elementor's data) are opened and written back in the same form, so a length or a slash is never broken.
 * What was there before is kept for "Undo the last replacement" (when it is not too large); posts also keep a revision.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class SearchReplace {

	public const UNDO_OPTION = 'baza_helper_sr_undo';
	private const BATCH      = 40;
	private const MAX_HITS   = 600;
	private const MAX_UNDO   = 3000000;

	public static function boot(): void {
		add_action( 'wp_ajax_baza_helper_sr_scan', array( self::class, 'ajax_scan' ) );
		add_action( 'wp_ajax_baza_helper_sr_apply', array( self::class, 'ajax_apply' ) );
		add_action( 'wp_ajax_baza_helper_sr_undo', array( self::class, 'ajax_undo' ) );
	}

	private static function authorize(): void {
		if ( ! Access::can() || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'baza-helper' ) ), 403 );
		}
		check_ajax_referer( 'baza_helper_settings_save', 'nonce' );
	}

	// ── The replacement itself ────────────────────────────────────────

	/** How many times a text is found in a string. */
	private static function occurrences( string $haystack, string $needle, bool $case ): int {
		return '' === $needle ? 0 : ( $case ? substr_count( $haystack, $needle ) : substr_count( mb_strtolower( $haystack ), mb_strtolower( $needle ) ) );
	}

	/** A string with the text replaced (case-insensitive when asked). */
	private static function swap( string $subject, string $search, string $replace, bool $case ): string {
		return $case ? str_replace( $search, $replace, $subject ) : (string) preg_replace_callback( '/' . preg_quote( $search, '/' ) . '/iu', static fn(): string => $replace, $subject );
	}

	/**
	 * A value with the text replaced inside every string of it: arrays and objects are walked, a serialized string and a JSON string are opened
	 * and written back in the same form.
	 *
	 * @param mixed $value Value.
	 * @param int   $count Occurrences replaced, added up.
	 * @return mixed
	 */
	private static function walk( $value, string $search, string $replace, bool $case, int &$count ) {
		if ( is_array( $value ) ) {
			foreach ( $value as $key => $item ) {
				$value[ $key ] = self::walk( $item, $search, $replace, $case, $count );
			}
			return $value;
		}
		if ( is_object( $value ) ) {
			// An object is left alone: rewriting its properties could break what the class expects.
			return $value;
		}
		if ( ! is_string( $value ) || '' === $value ) {
			return $value;
		}
		if ( is_serialized( $value ) ) {
			$open = @unserialize( $value, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- A stored value read without creating objects.
			if ( false !== $open || 'b:0;' === $value ) {
				$inner = 0;
				$new   = self::walk( $open, $search, $replace, $case, $inner );
				if ( $inner ) {
					$count += $inner;
					return serialize( $new ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Written back as it was stored.
				}
				return $value;
			}
		}
		$first = $value[0];
		if ( ( '{' === $first || '[' === $first ) && strlen( $value ) > 1 ) {
			$open = json_decode( $value, true );
			if ( null !== $open && JSON_ERROR_NONE === json_last_error() && is_array( $open ) ) {
				$inner = 0;
				$new   = self::walk( $open, $search, $replace, $case, $inner );
				if ( $inner ) {
					$count += $inner;
					return (string) wp_json_encode( $new );
				}
				return $value;
			}
		}
		$n = self::occurrences( $value, $search, $case );
		if ( $n ) {
			$count += $n;
			return self::swap( $value, $search, $replace, $case );
		}
		return $value;
	}

	/** The text around the first place it is found, for the list: [ before, found, after ]. */
	private static function around( string $text, string $search, bool $case ): array {
		$pos = $case ? mb_strpos( $text, $search ) : mb_stripos( $text, $search );
		if ( false === $pos ) {
			return array( '', $search, '' );
		}
		$len = mb_strlen( $search );
		return array(
			( $pos > 40 ? '…' : '' ) . mb_substr( $text, max( 0, $pos - 40 ), min( 40, $pos ) ),
			mb_substr( $text, $pos, $len ),
			mb_substr( $text, $pos + $len, 40 ) . ( mb_strlen( $text ) > $pos + $len + 40 ? '…' : '' ),
		);
	}

	/** A snippet of the first string of a value that holds the text: markup and escapes taken out, so it reads. */
	private static function snippet_of( $value, string $search, bool $case ): array {
		if ( is_array( $value ) ) {
			foreach ( $value as $item ) {
				$found = self::snippet_of( $item, $search, $case );
				if ( $found ) {
					return $found;
				}
			}
			return array();
		}
		if ( ! is_string( $value ) || '' === $value ) {
			return array();
		}
		if ( is_serialized( $value ) ) {
			$open = @unserialize( $value, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- Read without creating objects.
			return false !== $open ? self::snippet_of( $open, $search, $case ) : array();
		}
		if ( ( '{' === $value[0] || '[' === $value[0] ) ) {
			$open = json_decode( $value, true );
			if ( is_array( $open ) ) {
				return self::snippet_of( $open, $search, $case );
			}
		}
		return self::occurrences( $value, $search, $case ) ? self::around( $value, $search, $case ) : array();
	}

	// ── Reading what was asked ────────────────────────────────────────

	/** @return array{search:string,replace:string,case:bool,posts:bool,meta:bool,options:bool} */
	private static function request(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified in authorize().
		return array(
			'search'  => isset( $_POST['search'] ) ? \BazaHelper\Request::post_text( 'search' ) : '',
			'replace' => isset( $_POST['replace'] ) ? \BazaHelper\Request::post_text( 'replace' ) : '',
			'case'    => ! empty( $_POST['case'] ),
			'posts'   => ! empty( $_POST['posts'] ),
			'meta'    => ! empty( $_POST['meta'] ),
			'options' => ! empty( $_POST['options'] ),
		);
		// phpcs:enable
	}

	/** SQL patterns that find the text as stored: as typed, and as JSON writes it (slashes and quotes escaped, non-Latin letters as \\uXXXX). */
	private static function patterns( string $search ): array {
		global $wpdb;
		$forms = array( $search, trim( (string) wp_json_encode( $search ), '"' ), trim( (string) wp_json_encode( $search, JSON_UNESCAPED_UNICODE ), '"' ) );
		return array_values(
			array_unique(
				array_map(
					static fn( string $form ): string => '%' . $wpdb->esc_like( $form ) . '%',
					$forms
				)
			)
		);
	}

	// ── Scan ──────────────────────────────────────────────────────────

	/**
	 * One step of the search. The cursor says where to go on: the phase (posts, meta, options) and the last id seen.
	 */
	public static function ajax_scan(): void {
		self::authorize();
		global $wpdb;
		$q = self::request();
		if ( mb_strlen( $q['search'] ) < 2 ) {
			wp_send_json_error( array( 'message' => __( 'Type at least two characters to look for.', 'baza-helper' ) ) );
		}
		if ( ! $q['posts'] && ! $q['meta'] && ! $q['options'] ) {
			wp_send_json_error( array( 'message' => __( 'Choose where to look.', 'baza-helper' ) ) );
		}
		$phase = isset( $_POST['phase'] ) ? sanitize_key( wp_unslash( $_POST['phase'] ) ) : 'posts'; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in authorize().
		$last  = isset( $_POST['last'] ) ? absint( $_POST['last'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in authorize().
		$hits  = array();
		$cs    = $q['case'];
		$pats  = self::patterns( $q['search'] );

		// A phase that is switched off is passed over.
		$order = array( 'posts', 'meta', 'options' );
		while ( $phase && ! $q[ $phase ] ) {
			$next  = array_search( $phase, $order, true );
			$phase = isset( $order[ (int) $next + 1 ] ) ? $order[ (int) $next + 1 ] : '';
			$last  = 0;
		}

		$progressed = 0;
		if ( 'posts' === $phase ) {
			$like  = '(' . implode( ' OR ', array_fill( 0, count( $pats ), 'post_content LIKE %s' ) ) . ' OR post_title LIKE %s OR post_excerpt LIKE %s)';
			$args  = array_merge( array( $wpdb->posts, $last ), $pats, array( $pats[0], $pats[0] ) );
			$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_type, post_title, post_excerpt, post_content FROM %i WHERE ID > %d AND post_status NOT IN ('trash','auto-draft','inherit') AND post_type NOT IN ('revision','nav_menu_item','customize_changeset','oembed_cache') AND {$like} ORDER BY ID LIMIT %d", array_merge( $args, array( self::BATCH ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- The placeholders are built from the patterns above.
			foreach ( (array) $rows as $row ) {
				$last = (int) $row->ID;
				foreach ( array(
					'content' => $row->post_content,
					'title'   => $row->post_title,
					'excerpt' => $row->post_excerpt,
				) as $field => $text ) {
					$n = self::occurrences( (string) $text, $q['search'], $cs );
					if ( $n ) {
						$hits[] = self::hit( 'post:' . $row->ID . ':' . $field, $n, (string) $text, $q, self::post_label( $row, $field ), get_edit_post_link( (int) $row->ID, 'raw' ) );
					}
				}
			}
			++$progressed;
			if ( count( (array) $rows ) < self::BATCH ) {
				$phase = $q['meta'] ? 'meta' : ( $q['options'] ? 'options' : '' );
				$last  = 0;
			}
		} elseif ( 'meta' === $phase ) {
			$like = '(' . implode( ' OR ', array_fill( 0, count( $pats ), 'meta_value LIKE %s' ) ) . ')';
			$args = array_merge( array( $wpdb->postmeta, $last ), $pats );
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_id, post_id, meta_key, meta_value FROM %i WHERE meta_id > %d AND meta_key NOT IN ('_edit_lock','_edit_last','_wp_old_slug') AND {$like} ORDER BY meta_id LIMIT %d", array_merge( $args, array( self::BATCH ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- The placeholders are built from the patterns above.
			foreach ( (array) $rows as $row ) {
				$last  = (int) $row->meta_id;
				$value = maybe_unserialize( $row->meta_value );
				$count = 0;
				self::walk( $value, $q['search'], '', $cs, $count );
				if ( $count ) {
					$post   = get_post( (int) $row->post_id );
					$hits[] = self::hit( 'meta:' . $row->meta_id, $count, '', $q, sprintf( /* translators: 1: custom field name, 2: post title. */ __( 'Custom field %1$s of "%2$s"', 'baza-helper' ), $row->meta_key, $post ? wp_strip_all_tags( get_the_title( $post ) ) : '#' . $row->post_id ), $post ? get_edit_post_link( (int) $row->post_id, 'raw' ) : '', $value );
				}
			}
			if ( count( (array) $rows ) < self::BATCH ) {
				$phase = $q['options'] ? 'options' : '';
				$last  = 0;
			}
		} elseif ( 'options' === $phase ) {
			$like = '(' . implode( ' OR ', array_fill( 0, count( $pats ), 'option_value LIKE %s' ) ) . ')';
			$args = array_merge( array( $wpdb->options, $last, $wpdb->esc_like( '_transient' ) . '%', $wpdb->esc_like( '_site_transient' ) . '%', $wpdb->esc_like( 'baza_helper_sr_' ) . '%' ), $pats, array( self::BATCH ) );
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_id, option_name FROM %i WHERE option_id > %d AND option_name NOT LIKE %s AND option_name NOT LIKE %s AND option_name NOT LIKE %s AND {$like} ORDER BY option_id LIMIT %d", $args ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- The placeholders are built from the patterns above.
			foreach ( (array) $rows as $row ) {
				$last  = (int) $row->option_id;
				$value = get_option( $row->option_name );
				$count = 0;
				self::walk( $value, $q['search'], '', $cs, $count );
				if ( $count ) {
					$hits[] = self::hit( 'opt:' . $row->option_name, $count, '', $q, sprintf( /* translators: %s: option name. */ __( 'Option %s', 'baza-helper' ), $row->option_name ), '', $value );
				}
			}
			if ( count( (array) $rows ) < self::BATCH ) {
				$phase = '';
				$last  = 0;
			}
		}

		wp_send_json_success(
			array(
				'hits'  => $hits,
				'phase' => $phase,
				'last'  => $last,
				'done'  => '' === $phase,
			)
		);
	}

	private static function post_label( object $row, string $field ): string {
		$title = '' !== (string) $row->post_title ? wp_strip_all_tags( (string) $row->post_title ) : '#' . $row->ID;
		$kinds = array(
			'content' => __( 'Text', 'baza-helper' ),
			'title'   => __( 'Title', 'baza-helper' ),
			'excerpt' => __( 'Excerpt', 'baza-helper' ),
		);
		return $kinds[ $field ] . ': ' . $title . ' (' . $row->post_type . ')';
	}

	/**
	 * One place the text is found, as the list shows it.
	 *
	 * @param mixed $value The value, when it is not plain text.
	 */
	private static function hit( string $id, int $count, string $text, array $q, string $label, $link, $value = null ): array {
		$ctx = array();
		if ( '' !== $text ) {
			// The text as it reads (without markup) when the match is in the words, else the raw text (a match inside an address or an attribute).
			$plain = wp_strip_all_tags( $text, false );
			$ctx   = self::around( self::occurrences( $plain, $q['search'], $q['case'] ) ? $plain : $text, $q['search'], $q['case'] );
		} else {
			$ctx = self::snippet_of( $value, $q['search'], $q['case'] );
		}
		return array(
			'id'     => $id,
			'label'  => $label,
			'count'  => $count,
			'link'   => is_string( $link ) ? esc_url_raw( $link ) : '',
			'before' => isset( $ctx[0] ) ? preg_replace( '/\s+/', ' ', (string) $ctx[0] ) : '',
			'found'  => isset( $ctx[1] ) ? (string) $ctx[1] : $q['search'],
			'after'  => isset( $ctx[2] ) ? preg_replace( '/\s+/', ' ', (string) $ctx[2] ) : '',
		);
	}

	// ── Apply and undo ────────────────────────────────────────────────

	/** Replaces in the places chosen; what they were is kept for undo. */
	public static function ajax_apply(): void {
		self::authorize();
		$q = self::request();
		if ( mb_strlen( $q['search'] ) < 2 ) {
			wp_send_json_error( array( 'message' => __( 'Type at least two characters to look for.', 'baza-helper' ) ) );
		}
		$ids = isset( $_POST['ids'] ) ? array_slice( array_map( 'strval', \BazaHelper\Request::post_array( 'ids' ) ), 0, self::MAX_HITS ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in authorize(); each id is checked against a pattern below.
		$undo    = array();
		$changed = 0;
		$places  = 0;
		foreach ( $ids as $id ) {
			if ( ! preg_match( '/^(post:\d+:(content|title|excerpt)|meta:\d+|opt:[A-Za-z0-9_\-.:]{1,191})$/', $id ) ) {
				continue;
			}
			$parts = explode( ':', $id, 3 );
			$count = 0;
			if ( 'post' === $parts[0] ) {
				$post = get_post( (int) $parts[1] );
				if ( ! $post || ! current_user_can( 'edit_post', $post->ID ) ) {
					continue;
				}
				$field = 'post_' . $parts[2];
				$old   = (string) $post->$field;
				$new   = self::walk( $old, $q['search'], $q['replace'], $q['case'], $count );
				if ( $count && $new !== $old ) {
					wp_update_post(
						array(
							'ID'    => $post->ID,
							$field  => wp_slash( $new ),
						)
					);
					$undo[] = array( $id, $old );
				}
			} elseif ( 'meta' === $parts[0] ) {
				$meta = get_metadata_by_mid( 'post', (int) $parts[1] );
				if ( ! $meta || ! current_user_can( 'edit_post', (int) $meta->post_id ) ) {
					continue;
				}
				$old = maybe_unserialize( $meta->meta_value );
				$new = self::walk( $old, $q['search'], $q['replace'], $q['case'], $count );
				if ( $count ) {
					update_metadata_by_mid( 'post', (int) $parts[1], $new ); // A value as it is stored: update_metadata_by_mid() does not strip slashes, so none are added.
					$undo[] = array( $id, $old );
				}
			} else {
				$name = substr( $id, 4 );
				$old  = get_option( $name );
				$new  = self::walk( $old, $q['search'], $q['replace'], $q['case'], $count );
				if ( $count ) {
					update_option( $name, $new );
					$undo[] = array( $id, $old );
				}
			}
			if ( $count ) {
				++$changed;
				$places += $count;
			}
		}
		$kept  = $changed > 0;
		$store = array(
			'time'    => time(),
			'search'  => $q['search'],
			'replace' => $q['replace'],
			'items'   => $undo,
		);
		if ( $kept && strlen( (string) wp_json_encode( $store ) ) <= self::MAX_UNDO ) {
			update_option( self::UNDO_OPTION, $store, false );
		} else {
			delete_option( self::UNDO_OPTION );
			$kept = $kept && false;
		}
		wp_send_json_success(
			array(
				'message' => sprintf( /* translators: 1: places replaced, 2: items changed. */ __( 'Replaced %1$d places in %2$d items.', 'baza-helper' ), $places, $changed ) . ( $changed && ! $kept ? ' ' . __( 'It is too large to undo from here: posts keep their revisions.', 'baza-helper' ) : '' ),
				'undo'    => $kept,
			)
		);
	}

	/** Puts back what the last replacement changed. */
	public static function ajax_undo(): void {
		self::authorize();
		$store = get_option( self::UNDO_OPTION, array() );
		if ( ! is_array( $store ) || empty( $store['items'] ) ) {
			wp_send_json_error( array( 'message' => __( 'There is nothing to undo.', 'baza-helper' ) ) );
		}
		$n = 0;
		foreach ( $store['items'] as $item ) {
			list( $id, $old ) = $item;
			$parts            = explode( ':', (string) $id, 3 );
			if ( 'post' === $parts[0] ) {
				if ( get_post( (int) $parts[1] ) ) {
					wp_update_post(
						array(
							'ID'                => (int) $parts[1],
							'post_' . $parts[2] => wp_slash( (string) $old ),
						)
					);
					++$n;
				}
			} elseif ( 'meta' === $parts[0] ) {
				if ( get_metadata_by_mid( 'post', (int) $parts[1] ) ) {
					update_metadata_by_mid( 'post', (int) $parts[1], $old );
					++$n;
				}
			} else {
				update_option( substr( (string) $id, 4 ), $old );
				++$n;
			}
		}
		delete_option( self::UNDO_OPTION );
		wp_send_json_success(
			array(
				/* translators: %d: items put back. */
				'message' => sprintf( _n( 'Put back %d item.', 'Put back %d items.', $n, 'baza-helper' ), $n ),
			)
		);
	}

	/** The last replacement that can be undone: [ time, search, replace, items ] or null. */
	public static function last(): ?array {
		$store = get_option( self::UNDO_OPTION, array() );
		return is_array( $store ) && ! empty( $store['items'] ) ? $store : null;
	}
}

SearchReplace::boot();
