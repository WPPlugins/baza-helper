<?php
/**
 * Where a media file is used: a "Used in" column in the media library list and the same list in the attachment details
 * (the media modal and the edit screen).
 *
 * The lookup runs for one file at a time, on request: the pages and posts that show it in their content or as the featured
 * image, custom fields, the site logo and icon, widgets and other settings, and term images. The library asks for the files of
 * the visible page in one request. Results are cached for an hour and forgotten when a post is saved or deleted.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class MediaUsage {

	public const NONCE = 'baza_helper_media_usage';
	private const KEY  = 'baza_helper_usage_';
	private const VER  = 'baza_helper_usage_version';
	private const TTL  = HOUR_IN_SECONDS;
	private const MAX  = 50;

	public static function boot(): void {
		add_filter( 'manage_media_columns', array( self::class, 'column' ) );
		add_action( 'manage_media_custom_column', array( self::class, 'cell' ), 10, 2 );
		add_filter( 'attachment_fields_to_edit', array( self::class, 'field' ), 30, 2 );
		add_action( 'wp_ajax_baza_helper_media_usage', array( self::class, 'ajax' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'wp_enqueue_media', array( self::class, 'assets' ) );
		add_action( 'save_post', array( self::class, 'forget' ) );
		add_action( 'deleted_post', array( self::class, 'forget' ) );
		add_action( 'updated_option', array( self::class, 'forget_option' ) );
	}

	/** @param string $hook The admin screen when called from admin_enqueue_scripts (the media modal calls it without one). */
	public static function assets( string $hook = '' ): void {
		if ( '' !== $hook && ! in_array( $hook, array( 'upload.php', 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		if ( ! current_user_can( 'upload_files' ) || wp_script_is( 'baza-helper-media-usage', 'enqueued' ) ) {
			return;
		}
		\BazaHelper\Assets::script( 'media-usage', false );
		wp_localize_script(
			'baza-helper-media-usage',
			'bazaHelperMediaUsage',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( self::NONCE ),
				'i18n'    => array(
					'loading' => __( 'Loading…', 'baza-helper' ),
					'none'    => __( 'Not used anywhere', 'baza-helper' ),
					'failed'  => __( 'Could not check.', 'baza-helper' ),
					/* translators: %d: number of places. */
					'count'   => __( 'Used in %d places', 'baza-helper' ),
					'one'     => __( 'Used in 1 place', 'baza-helper' ),
					/* translators: %d: number of places not shown. */
					'more'    => __( 'and %d more', 'baza-helper' ),
				),
			)
		);
	}

	public static function column( array $columns ): array {
		$columns['baza_helper_usage'] = __( 'Used in', 'baza-helper' );
		return $columns;
	}

	public static function cell( string $column, int $id ): void {
		if ( 'baza_helper_usage' === $column ) {
			echo '<div class="baza-helper-usage" data-id="' . (int) $id . '"><span class="baza-helper-usage-state">' . esc_html__( 'Loading…', 'baza-helper' ) . '</span></div>';
		}
	}

	/** The block in the attachment details; the list is filled in by the script (the modal builds this markup for every file of the page). */
	public static function field( array $fields, $post ): array {
		if ( $post instanceof \WP_Post && current_user_can( 'edit_post', $post->ID ) ) {
			$fields['baza_helper_usage'] = array(
				'label' => __( 'Used in', 'baza-helper' ),
				'input' => 'html',
				'html'  => '<div class="baza-helper-usage baza-helper-usage-full" data-id="' . (int) $post->ID . '" data-full="1"><span class="baza-helper-usage-state">' . esc_html__( 'Loading…', 'baza-helper' ) . '</span></div>',
				'helps' => '',
			);
		}
		return $fields;
	}

	/** One request: the usage of up to 30 files. */
	public static function ajax(): void {
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( ! current_user_can( 'upload_files' ) ) {
			wp_send_json_error( null, 403 );
		}
		$ids = isset( $_POST['ids'] ) ? array_slice( array_filter( array_map( 'absint', \BazaHelper\Request::post_array( 'ids' ) ) ), 0, 30 ) : array();
		$out = array();
		foreach ( $ids as $id ) {
			if ( 'attachment' === get_post_type( $id ) && current_user_can( 'edit_post', $id ) ) {
				$out[ $id ] = self::find( $id );
			}
		}
		wp_send_json_success( $out );
	}

	public static function forget(): void {
		update_option( self::VER, time(), false );
	}

	/** A setting changed: widgets, theme mods and the site icon can use a file. Plugin bookkeeping options do not count. */
	public static function forget_option( string $name ): void {
		static $done = false;

		// Carbon Fields ("_root|field|…") and ACF options ("options_…") save a setting page as many options: forgotten once per request.
		$field = 0 === strpos( $name, 'options_' ) || ( 0 === strpos( $name, '_' ) && false !== strpos( $name, '|' ) );

		if ( 0 === strpos( $name, 'widget_' ) || 0 === strpos( $name, 'theme_mods_' ) || 'site_icon' === $name || ( $field && ! $done ) ) {
			$done = $done || $field;
			self::forget();
		}
	}

	/**
	 * Every place that uses a file.
	 *
	 * @return array{total:int,items:array<int,array{type:string,title:string,edit:string,view:string}>}
	 */
	public static function find( int $id ): array {
		$key    = self::KEY . $id . '_' . (int) get_option( self::VER, 0 );
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$items = array_merge( self::in_posts( $id ), self::in_meta( $id ), self::in_options( $id ), self::in_field_options( $id ), self::in_field_meta( $id ), self::in_terms( $id ) );
		$seen  = array();
		$list  = array();
		foreach ( $items as $item ) {
			$k = $item['type'] . '|' . $item['title'] . '|' . $item['edit'];
			if ( ! isset( $seen[ $k ] ) ) {
				$seen[ $k ] = true;
				$list[]     = $item;
			}
		}
		$result = array(
			'total' => count( $list ),
			'items' => array_slice( $list, 0, self::MAX ),
		);
		set_transient( $key, $result, self::TTL );
		return $result;
	}

	/** The upload path of the original without extension and size suffix: "2026/10/photo". */
	private static function stem( int $id ): string {
		$file = (string) get_post_meta( $id, '_wp_attached_file', true );
		$stem = (string) preg_replace( '/\.[^.\/]+$/', '', $file );
		return (string) preg_replace( '/-scaled$/', '', $stem );
	}

	/** Regex for the file in a text: its path with an optional size suffix, written plain or with escaped slashes (JSON). */
	private static function path_pattern( string $stem ): string {
		$quoted = str_replace( '/', '\\\\?/', preg_quote( $stem, '#' ) );
		return '#(?<![A-Za-z0-9_-])' . $quoted . '(?:-scaled)?(?:-\d+x\d+)?\.[A-Za-z0-9]{2,5}#';
	}

	private static function item( string $type, string $title, string $edit, string $view = '' ): array {
		return array(
			'type'  => $type,
			'title' => $title,
			'edit'  => $edit,
			'view'  => $view,
		);
	}

	private static function post_item( string $type, int $post_id ): ?array {
		$post = get_post( $post_id );
		// Revisions are old copies of a page that is listed itself, so they are not a place that uses the file.
		if ( ! $post || 'revision' === $post->post_type || in_array( $post->post_status, array( 'trash', 'auto-draft' ), true ) ) {
			return null;
		}
		$object = get_post_type_object( $post->post_type );
		$label  = $object ? $object->labels->singular_name : $post->post_type;
		$title  = '' !== trim( $post->post_title ) ? $post->post_title : __( '(no title)', 'baza-helper' );
		return self::item( $type . ', ' . $label, wp_strip_all_tags( $title ), (string) get_edit_post_link( $post_id, 'raw' ), 'publish' === $post->post_status ? (string) get_permalink( $post_id ) : '' );
	}

	/** Pages and posts that show the file in their text (an image block, a gallery, a link to the file, a builder's data). */
	private static function in_posts( int $id ): array {
		global $wpdb;
		$stem = self::stem( $id );
		$sql  = array();
		$args = array();
		foreach ( array( 'wp-image-' . $id, '"id":' . $id ) as $needle ) {
			$sql[]  = 'post_content LIKE %s';
			$args[] = '%' . $wpdb->esc_like( $needle ) . '%';
		}
		if ( '' !== $stem ) {
			foreach ( array( $stem, str_replace( '/', '\\/', $stem ) ) as $needle ) {
				$sql[]  = 'post_content LIKE %s OR post_excerpt LIKE %s';
				$args[] = '%' . $wpdb->esc_like( $needle ) . '%';
				$args[] = '%' . $wpdb->esc_like( $needle ) . '%';
			}
		}
		$sql[]  = 'post_content LIKE %s';
		$args[] = '%' . $wpdb->esc_like( 'ids=' ) . '%' . $id . '%';
		$where = implode( ' OR ', $sql );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- A read of the posts table; the placeholders are built above.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_content, post_excerpt FROM {$wpdb->posts} WHERE post_type NOT IN ('revision','attachment','auto-draft','nav_menu_item','customize_changeset') AND post_status NOT IN ('trash','auto-draft') AND ( $where ) LIMIT 300", $args ) );
		$path = '' !== $stem ? self::path_pattern( $stem ) : '';
		$out  = array();
		foreach ( $rows as $row ) {
			$text = $row->post_content . "\n" . $row->post_excerpt;
			$hit  = preg_match( '/wp-image-' . $id . '(?!\d)/', $text )
				|| preg_match( '/"(?:id|mediaId)":' . $id . '(?!\d)/', $text )
				|| preg_match( '/\bids="(?:[^"]*[,\s])?' . $id . '(?:[,\s][^"]*)?"/', $text )
				|| ( '' !== $path && preg_match( $path, $text ) );
			if ( $hit ) {
				$item = self::post_item( __( 'Content', 'baza-helper' ), (int) $row->ID );
				if ( $item ) {
					$out[] = $item;
				}
			}
			if ( count( $out ) >= self::MAX ) {
				break;
			}
		}
		return $out;
	}

	/** Featured image, product gallery, ACF-style fields and any custom field that holds the address. */
	private static function in_meta( int $id ): array {
		global $wpdb;
		$out = array();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads of the postmeta table.
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_thumbnail_id' AND meta_value = %s LIMIT %d", (string) $id, self::MAX ) ) as $post_id ) {
			$item = self::post_item( __( 'Featured image', 'baza-helper' ), (int) $post_id );
			if ( $item ) {
				$out[] = $item;
			}
		}
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_product_image_gallery' AND ( meta_value = %s OR meta_value LIKE %s OR meta_value LIKE %s OR meta_value LIKE %s ) LIMIT %d", (string) $id, $id . ',%', '%,' . $id . ',%', '%,' . $id, self::MAX ) ) as $post_id ) {
			$item = self::post_item( __( 'Product gallery', 'baza-helper' ), (int) $post_id );
			if ( $item ) {
				$out[] = $item;
			}
		}
		// A field made with ACF stores the ID and, beside it, "_name" holding "field_…": that pair is a picture field.
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT m.post_id, m.meta_key FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->postmeta} f ON f.post_id = m.post_id AND f.meta_key = CONCAT('_', m.meta_key) AND f.meta_value LIKE %s WHERE m.meta_value = %s AND m.meta_key NOT LIKE %s LIMIT %d", 'field\_%', (string) $id, '\_%', self::MAX ) ) as $row ) {
			/* translators: %s: custom field name. */
			$item = self::post_item( sprintf( __( 'Field %s', 'baza-helper' ), $row->meta_key ), (int) $row->post_id );
			if ( $item ) {
				$out[] = $item;
			}
		}
		$stem = self::stem( $id );
		if ( '' !== $stem ) {
			$path = self::path_pattern( $stem );
			foreach ( array( $stem, str_replace( '/', '\\/', $stem ) ) as $needle ) {
				$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE meta_value LIKE %s AND meta_key NOT IN ('_wp_attached_file','_wp_attachment_metadata','_wp_attachment_backup_sizes','_wp_attachment_image_alt') AND meta_key NOT LIKE %s AND meta_key NOT LIKE %s LIMIT 100", '%' . $wpdb->esc_like( $needle ) . '%', '\_oembed%', '\_baza%' ) );
				foreach ( $rows as $row ) {
					if ( 'attachment' === get_post_type( (int) $row->post_id ) || ! preg_match( $path, (string) $row->meta_value ) ) {
						continue;
					}
					/* translators: %s: custom field name. */
					$item = self::post_item( sprintf( __( 'Field %s', 'baza-helper' ), $row->meta_key ), (int) $row->post_id );
					if ( $item ) {
						$out[] = $item;
					}
				}
			}
		}
		// phpcs:enable
		return array_slice( $out, 0, self::MAX );
	}

	/** The site icon and logo, widgets, theme settings and any other option that holds the address. */
	private static function in_options( int $id ): array {
		global $wpdb;
		$out = array();
		if ( (int) get_option( 'site_icon' ) === $id ) {
			$out[] = self::item( __( 'Setting', 'baza-helper' ), __( 'Site icon', 'baza-helper' ), admin_url( 'customize.php' ) );
		}
		if ( (int) get_theme_mod( 'custom_logo' ) === $id ) {
			$out[] = self::item( __( 'Setting', 'baza-helper' ), __( 'Site logo', 'baza-helper' ), admin_url( 'customize.php' ) );
		}
		$stem = self::stem( $id );
		$conds = array( 'option_value LIKE %s' );
		$args  = array( '%' . $wpdb->esc_like( 'attachment_id";i:' . $id . ';' ) . '%' );
		if ( '' !== $stem ) {
			$conds[] = 'option_value LIKE %s';
			$conds[] = 'option_value LIKE %s';
			$args[]  = '%' . $wpdb->esc_like( $stem ) . '%';
			$args[]  = '%' . $wpdb->esc_like( str_replace( '/', '\\/', $stem ) ) . '%';
		}
		$args = array_merge( $args, array( '\_transient%', '\_site\_transient%', 'baza\_helper\_%', 'rewrite\_rules', 'cron', 'active\_plugins', 'recently\_activated' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- A read of the options table; the placeholders are built above.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE ( " . implode( ' OR ', $conds ) . " ) AND option_name NOT LIKE %s AND option_name NOT LIKE %s AND option_name NOT LIKE %s AND option_name NOT IN ( %s, %s, %s, %s ) LIMIT 60", $args ) );
		$path = '' !== $stem ? self::path_pattern( $stem ) : '';
		foreach ( $rows as $row ) {
			$value = (string) $row->option_value;
			if ( ! preg_match( '/attachment_id";i:' . $id . ';/', $value ) && ( '' === $path || ! preg_match( $path, $value ) ) ) {
				continue;
			}
			$name = (string) $row->option_name;
			if ( 0 === strpos( $name, 'widget_' ) ) {
				$out[] = self::item( __( 'Widget', 'baza-helper' ), $name, admin_url( 'widgets.php' ) );
			} elseif ( 0 === strpos( $name, 'theme_mods_' ) ) {
				$out[] = self::item( __( 'Setting', 'baza-helper' ), __( 'Theme settings (Customizer)', 'baza-helper' ), admin_url( 'customize.php' ) );
			} else {
				$out[] = self::item( __( 'Setting', 'baza-helper' ), $name, admin_url( 'options.php' ) );
			}
		}
		return $out;
	}

	/** Words that mark the name of a field as a picture field: logo_official, hero_image, gallery, photo ... */
	private const PICTURE_WORDS = array( 'image', 'img', 'logo', 'icon', 'thumb', 'photo', 'picture', 'media', 'avatar', 'banner', 'background', 'gallery', 'cover', 'poster', 'favicon' );

	/** Whether a field name looks like a picture field. */
	private static function picture_name( string $name ): bool {
		return (bool) preg_match( '/' . implode( '|', self::PICTURE_WORDS ) . '/i', $name );
	}

	/** "payment_gateways" and "logo_official" as "Payment gateways: logo official". */
	private static function field_title( string $root, string $field ): string {
		$words = static fn( string $s ): string => trim( str_replace( array( '_', '-', ':' ), ' ', $s ) );

		return ucfirst( $words( $root ) ) . ': ' . $words( $field );
	}

	/**
	 * The file in the settings of a theme or a plugin that keep a plain ID (Carbon Fields "_<root>|<field>|0|0|value", ACF options
	 * "options_<field>" with its field reference): a logo of a payment gateway, a picture of a settings page, a gallery written as a list of IDs.
	 */
	private static function in_field_options( int $id ): array {
		global $wpdb;
		$out  = array();
		$like = array( (string) $id, $id . ',%', '%,' . $id, '%,' . $id . ',%' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A read of the options table.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE ( option_name LIKE %s OR option_name LIKE %s ) AND ( option_value = %s OR option_value LIKE %s OR option_value LIKE %s OR option_value LIKE %s OR option_value LIKE %s ) LIMIT %d", $wpdb->esc_like( '_' ) . '%|%', $wpdb->esc_like( 'options_' ) . '%', $like[0], $like[1], $like[2], $like[3], '%"' . $wpdb->esc_like( (string) $id ) . '"%', self::MAX ) );

		foreach ( $rows as $row ) {
			$name  = (string) $row->option_name;
			$value = (string) $row->option_value;

			if ( 0 === strpos( $name, 'options_' ) ) {
				$ref   = (string) get_option( '_' . $name, '' );
				$field = 0 === strpos( $ref, 'field_' ) && function_exists( 'acf_get_field' ) ? acf_get_field( $ref ) : null;

				if ( ! is_array( $field ) || ! in_array( (string) ( $field['type'] ?? '' ), array( 'image', 'file', 'gallery' ), true ) ) {
					continue;
				}

				$out[] = self::item( __( 'Setting', 'baza-helper' ), sprintf( /* translators: %s: ACF field label. */ __( 'ACF options: %s', 'baza-helper' ), (string) ( $field['label'] ?? $name ) ), admin_url( 'options.php' ) );
				continue;
			}

			// A Carbon Fields value: the root and the field are in the name. A plain number is an ID only in a field named like a picture; a number among others only when the list looks like IDs.
			if ( ! preg_match( '/^_([a-z0-9_-]+)\|([^|]+?)(?::([^|]+))?\|/i', $name, $m ) ) {
				continue;
			}

			$field_name = '' !== (string) ( $m[3] ?? '' ) ? (string) $m[3] : (string) $m[2];

			if ( ! self::picture_name( $field_name ) || ( $value !== (string) $id && ! preg_match( '/^\d+(?:,\d+)+$/', $value ) ) ) {
				continue;
			}

			$out[] = self::item( __( 'Setting', 'baza-helper' ), self::field_title( (string) $m[1], (string) $m[2] . ( '' !== (string) ( $m[3] ?? '' ) ? ' › ' . $m[3] : '' ) ), '' );
		}

		return $out;
	}

	/** Post meta that holds the ID in a field named like a picture (Carbon Fields post fields: "_hero_image" and the like). */
	private static function in_field_meta( int $id ): array {
		global $wpdb;
		$out   = array();
		$conds = array();
		$args  = array( (string) $id );

		foreach ( self::PICTURE_WORDS as $word ) {
			$conds[] = 'meta_key LIKE %s';
			$args[]  = '%' . $wpdb->esc_like( $word ) . '%';
		}

		$args[] = self::MAX;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- A read of the postmeta table; the pieces are placeholders.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_key FROM {$wpdb->postmeta} WHERE meta_value = %s AND meta_key NOT IN ('_thumbnail_id','_product_image_gallery','_wp_attached_file','_wp_attachment_metadata','_wp_attachment_image_alt') AND ( " . implode( ' OR ', $conds ) . ' ) LIMIT %d', $args ) );

		foreach ( $rows as $row ) {
			if ( 'attachment' === get_post_type( (int) $row->post_id ) ) {
				continue;
			}

			/* translators: %s: custom field name. */
			$item = self::post_item( sprintf( __( 'Field %s', 'baza-helper' ), ltrim( (string) $row->meta_key, '_' ) ), (int) $row->post_id );

			if ( $item ) {
				$out[] = $item;
			}
		}

		return $out;
	}

	/** Term images (a product category thumbnail) and term fields that hold the file. */
	private static function in_terms( int $id ): array {
		global $wpdb;
		$out = array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A read of the termmeta table.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT term_id, meta_key FROM {$wpdb->termmeta} WHERE meta_value = %s AND meta_key NOT LIKE %s LIMIT %d", (string) $id, '\_%', self::MAX ) );
		foreach ( $rows as $row ) {
			$term = get_term( (int) $row->term_id );
			if ( $term instanceof \WP_Term && preg_match( '/(thumb|image|img|icon|logo|picture|media)/i', (string) $row->meta_key ) ) {
				$out[] = self::item( __( 'Term image', 'baza-helper' ), $term->name, (string) get_edit_term_link( $term, $term->taxonomy ), '' );
			}
		}
		return $out;
	}
}

MediaUsage::boot();
