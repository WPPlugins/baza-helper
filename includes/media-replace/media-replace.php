<?php
/**
 * Replace the file of an image in the media library: the attachment keeps its ID, title, alt text and
 * (when the type stays the same) its URL; sizes are rebuilt, old WebP/AVIF copies are dropped and the
 * image formats tool is asked to make new ones. A changed file type also updates the links to it.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class MediaReplace {

	/** The lock of the media window's blue button while an image tool works (media-lock.js); both tools ask for it, it is added once. */
	public static function lock_script(): void {
		\BazaHelper\Assets::script( 'media-lock', false );
		if ( ! wp_scripts()->get_data( 'baza-helper-media-lock', 'bh_text' ) ) {
			wp_scripts()->add_data( 'baza-helper-media-lock', 'bh_text', 1 );
			wp_add_inline_script( 'baza-helper-media-lock', 'window.bazaHelperMediaLock=' . wp_json_encode( array( 'text' => __( 'Wait: Baza Helper is working on this image.', 'baza-helper' ) ) ) . ';', 'before' );
		}
	}


	public const NONCE = 'baza_helper_media_replace';

	private const MIMES = array(
		'image/jpeg' => 'jpg',
		'image/png'  => 'png',
		'image/gif'  => 'gif',
		'image/webp' => 'webp',
		'image/avif' => 'avif',
		'image/svg+xml' => 'svg',
	);

	public static function boot(): void {
		add_filter( 'attachment_fields_to_edit', array( self::class, 'field' ), 20, 2 );
		add_action( 'wp_ajax_baza_helper_media_replace', array( self::class, 'ajax' ) );
		add_action( 'wp_ajax_baza_helper_media_formats', array( self::class, 'formats_ajax' ) );
		add_action( 'wp_ajax_baza_helper_media_formats_state', array( self::class, 'formats_state_ajax' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'wp_enqueue_media', array( self::class, 'assets' ) );
		// What the media library and the block editor are told about a changed file carries the time of the change, so the browser loads the new picture.
		add_filter( 'wp_prepare_attachment_for_js', array( self::class, 'version_js' ), 20, 2 );
		add_filter( 'rest_prepare_attachment', array( self::class, 'version_rest' ), 20, 2 );
	}

	/** The address with the time the file was changed (`_baza_helper_replaced`) as `v`; unchanged files keep their address. */
	private static function versioned( string $url, int $id ): string {
		$time = (int) get_post_meta( $id, '_baza_helper_replaced', true );

		return $time && '' !== $url ? add_query_arg( 'v', $time, remove_query_arg( 'v', $url ) ) : $url;
	}

	/**
	 * @param array<string,mixed> $response The attachment as the media modal and the library grid get it.
	 * @param \WP_Post           $attachment The attachment.
	 * @return array<string,mixed>
	 */
	public static function version_js( $response, $attachment ) {
		if ( ! is_array( $response ) || ! $attachment instanceof \WP_Post || ! (int) get_post_meta( $attachment->ID, '_baza_helper_replaced', true ) ) {
			return $response;
		}

		if ( ! empty( $response['url'] ) ) {
			$response['url'] = self::versioned( (string) $response['url'], $attachment->ID );
		}

		foreach ( (array) ( $response['sizes'] ?? array() ) as $name => $size ) {
			if ( is_array( $size ) && ! empty( $size['url'] ) ) {
				$response['sizes'][ $name ]['url'] = self::versioned( (string) $size['url'], $attachment->ID );
			}
		}

		return $response;
	}

	/**
	 * @param \WP_REST_Response $response The attachment as the block editor gets it.
	 * @param \WP_Post          $post     The attachment.
	 * @return \WP_REST_Response
	 */
	public static function version_rest( $response, $post ) {
		if ( ! $response instanceof \WP_REST_Response || ! $post instanceof \WP_Post || ! (int) get_post_meta( $post->ID, '_baza_helper_replaced', true ) ) {
			return $response;
		}

		$data = $response->get_data();

		if ( ! empty( $data['source_url'] ) ) {
			$data['source_url'] = self::versioned( (string) $data['source_url'], $post->ID );
		}

		foreach ( (array) ( $data['media_details']['sizes'] ?? array() ) as $name => $size ) {
			if ( is_array( $size ) && ! empty( $size['source_url'] ) ) {
				$data['media_details']['sizes'][ $name ]['source_url'] = self::versioned( (string) $size['source_url'], $post->ID );
			}
		}

		$response->set_data( $data );

		return $response;
	}

	/** @param string $hook The admin screen when called from admin_enqueue_scripts (the media modal calls it without one). */
	public static function assets( string $hook = '' ): void {
		if ( '' !== $hook && ! in_array( $hook, array( 'upload.php', 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		if ( ! current_user_can( 'upload_files' ) || wp_script_is( 'baza-helper-media-replace', 'enqueued' ) ) {
			return;
		}
		\BazaHelper\Assets::script( 'media-replace', false );
		self::lock_script();
		$fmt_formats = __( 'New WebP copies are being made.', 'baza-helper' );
		$fmt_busy = __( 'Making WebP copies…', 'baza-helper' );
		/* translators: 1: number of WebP files made, 2: bytes saved, e.g. 120 KB. */
		$fmt_done = __( 'Ready: %1$s WebP files, %2$s saved.', 'baza-helper' );
		$fmt_none = __( 'No WebP copy was made for this image.', 'baza-helper' );
		wp_localize_script(
			'baza-helper-media-replace',
			'bazaHelperMediaReplace',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( self::NONCE ),
				'max'     => wp_max_upload_size(),
				'i18n'    => array(
					'busy'     => __( 'Uploading and rebuilding sizes…', 'baza-helper' ),
					'failed'   => __( 'Request failed.', 'baza-helper' ),
					'badType'  => __( 'Choose a JPEG, PNG, GIF, WebP, AVIF or SVG image.', 'baza-helper' ),
					'tooBig'   => __( 'This file is larger than the server allows.', 'baza-helper' ),
					'done'     => __( 'File replaced.', 'baza-helper' ),
					/* translators: %d: number of places where a link was updated. */
					'links'    => __( 'Links updated in %d places.', 'baza-helper' ),
					'formats'  => $fmt_formats,
					'fmtBusy'  => $fmt_busy,
					'fmtDone'  => $fmt_done,
					'fmtNone'  => $fmt_none,
					'dropHint' => __( 'Drop a file here', 'baza-helper' ),
				),
			)
		);
	}

	/** The "Replace file" control in the attachment details (media modal and the edit screen). */
	public static function field( array $fields, $post ): array {
		if ( ! $post instanceof \WP_Post || ! current_user_can( 'edit_post', $post->ID ) || ! current_user_can( 'upload_files' ) ) {
			return $fields;
		}
		$keeps_text = __( 'Keeps the title, alt text and URL. Sizes and WebP copies are made again.', 'baza-helper' );
		$fields['baza_helper_replace'] = array(
			'label' => __( 'Replace file', 'baza-helper' ),
			'input' => 'html',
			'html'  => '<div class="baza-helper-replace" data-id="' . (int) $post->ID . '"><button type="button" class="baza-helper-mbtn baza-helper-replace-pick">' . esc_html( wp_attachment_is_image( $post ) ? __( 'Choose a new image', 'baza-helper' ) : __( 'Choose a new file', 'baza-helper' ) ) . '</button><input type="file" class="baza-helper-replace-file"  hidden><p class="baza-helper-mhint">' . esc_html( $keeps_text ) . '</p><span class="baza-helper-replace-status" role="status" aria-live="polite"></span></div>',
			'helps' => '',
		);
		return $fields;
	}

	/** What exists for this image now: "Already generated: WebP 12 KB (original 40 KB)". Empty when nothing was made. */
	private static function formats_state( int $id ): string {
		$url = wp_get_attachment_url( $id );
		if ( ! $url || ! class_exists( '\BazaHelper\ImageFormats\Results' ) ) {
			return '';
		}
		$record = ( new \BazaHelper\ImageFormats\Results() )->get( $url );
		if ( empty( $record['formats'] ) ) {
			return '';
		}
		$parts = array();
		foreach ( $record['formats'] as $format => $info ) {
			$parts[] = ( 'webp' === $format ? 'WebP' : strtoupper( (string) $format ) ) . ' ' . size_format( (int) $info['bytes'], 1 );
		}
		/* translators: 1: list like "WebP 12 KB, AVIF 9 KB", 2: size of the original file, e.g. 40 KB. */
		return sprintf( __( 'Already generated: %1$s (original %2$s).', 'baza-helper' ), implode( ', ', $parts ), size_format( (int) $record['bytes'], 1 ) );
	}

	/** Whether the generation of this image is still running, and what exists now (the page asks when the answer of the long request was lost). */
	public static function formats_state_ajax(): void {
		check_ajax_referer( self::NONCE, 'nonce' );
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		if ( ! $id || 'attachment' !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) || ! current_user_can( 'upload_files' ) ) {
			self::fail( __( 'Access denied.', 'baza-helper' ), 403 );
		}
		wp_send_json_success(
			array(
				'running' => (bool) get_transient( 'baza_helper_fmt_run_' . $id ),
				'state'   => self::formats_state( $id ),
			)
		);
	}

	public static function formats_ajax(): void {
		check_ajax_referer( self::NONCE, 'nonce' );
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		if ( ! $id || 'attachment' !== get_post_type( $id ) || ! wp_attachment_is_image( $id ) || ! current_user_can( 'edit_post', $id ) || ! current_user_can( 'upload_files' ) ) {
			self::fail( __( 'Access denied.', 'baza-helper' ), 403 );
		}
		if ( ! class_exists( '\BazaHelper\ImageFormats\Manager' ) ) {
			self::fail( __( 'Enable the image manager before starting generation.', 'baza-helper' ) );
		}
		$force = ! empty( $_POST['force'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified above.
		// A host or proxy may cut the connection before the answer is ready; the work goes on, and the page asks for the state (formats_state_ajax()).
		ignore_user_abort( true );
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Not allowed on some hosts.
		}
		$running = 'baza_helper_fmt_run_' . $id;
		set_transient( $running, 1, 10 * MINUTE_IN_SECONDS );
		register_shutdown_function( static function () use ( $running ): void { delete_transient( $running ); } );
		$result = \BazaHelper\ImageFormats\Manager::convert_attachment( $id, $force );
		if ( is_wp_error( $result ) ) {
			self::fail( $result->get_error_message() );
		}
		$result['saved_text'] = size_format( (int) $result['saved'], 1 );
		$result['state']      = self::formats_state( $id );
		// The saved pages must pick up the new copies.
		if ( $result['generated'] && class_exists( '\BazaHelper\Optimization\StaticCache' ) ) {
			\BazaHelper\Optimization\StaticCache::purge();
		}
		if ( $result['failed'] && ! $result['generated'] ) {
			self::fail( implode( ' ', $result['errors'] ) ?: __( 'Request failed.', 'baza-helper' ), 500 );
		}
		wp_send_json_success( $result );
	}

	private static function fail( string $message, int $code = 400 ): void {
		wp_send_json_error( array( 'message' => $message ), $code );
	}

	public static function ajax(): void {
		check_ajax_referer( self::NONCE, 'nonce' );
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		if ( ! $id || 'attachment' !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) || ! current_user_can( 'upload_files' ) ) {
			self::fail( __( 'Access denied.', 'baza-helper' ), 403 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above; only PHP's own temporary path and error code are used, checked with is_uploaded_file().
		$upload = \BazaHelper\Request::file( 'file' );
		$tmp    = (string) ( $upload['tmp_name'] ?? '' );
		$name   = sanitize_file_name( (string) ( $upload['name'] ?? '' ) );
		if ( UPLOAD_ERR_OK !== (int) ( $upload['error'] ?? UPLOAD_ERR_NO_FILE ) || '' === $tmp || ! is_uploaded_file( $tmp ) ) {
			self::fail( __( 'The upload did not arrive. The file may be larger than the server allows.', 'baza-helper' ) );
		}
		if ( (int) filesize( $tmp ) > wp_max_upload_size() ) {
			self::fail( __( 'This file is larger than the server allows.', 'baza-helper' ) );
		}
		if ( 'svg' === strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ) && ! Modules::enabled( 'svg-media' ) ) {
			self::fail( __( 'SVG files are switched off. Turn on "SVG uploads" on the Baza Helper dashboard.', 'baza-helper' ) );
		}
		if ( 'svg' === strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ) ) {
			// A static SVG goes through the same strict sanitizer as an upload to the library (scripts and external resources are refused).
			$file = baza_helper_svg_prepare_upload(
				array(
					'name'     => $name,
					'type'     => 'image/svg+xml',
					'tmp_name' => $tmp,
					'error'    => 0,
					'size'     => (int) filesize( $tmp ),
				)
			);
			if ( ! empty( $file['error'] ) ) {
				self::fail( (string) $file['error'] );
			}
			$mime = 'image/svg+xml';
			$ext  = 'svg';
		} else {
			// Any file type the site allows (the same list as the Media Library: video, audio, PDF, documents...). The check is by content, not by name.
			$check = wp_check_filetype_and_ext( $tmp, $name );
			$mime  = (string) ( $check['type'] ?? '' );
			$ext   = strtolower( (string) ( $check['ext'] ?? '' ) );
			if ( '' === $mime || '' === $ext || 'image/svg+xml' === $mime || ! in_array( $mime, get_allowed_mime_types(), true ) ) {
				self::fail( __( 'This file type is not allowed on this site.', 'baza-helper' ) );
			}
			if ( 0 === strpos( $mime, 'image/' ) && ! wp_getimagesize( $tmp ) ) {
				self::fail( __( 'Choose a JPEG, PNG, GIF, WebP, AVIF or SVG image.', 'baza-helper' ) );
			}
		}
		try {
			$result = self::replace( $id, $tmp, $mime, $ext );
		} catch ( \RuntimeException $e ) {
			self::fail( $e->getMessage(), 500 );
		}
		wp_send_json_success( $result );
	}

	/**
	 * @return array<string,mixed>
	 * @throws \RuntimeException When the file cannot be put in place.
	 */
	private static function replace( int $id, string $tmp, string $mime, string $ext ): array {
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';

		$attached = get_attached_file( $id, true );
		$uploads  = wp_get_upload_dir();
		if ( ! is_string( $attached ) || '' === $attached || 0 !== strpos( wp_normalize_path( $attached ), wp_normalize_path( $uploads['basedir'] ) ) ) {
			throw new \RuntimeException( __( 'The current file is not inside the uploads folder.', 'baza-helper' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Shown to an administrator as text.
		}
		$dir     = dirname( $attached );
		$meta    = wp_get_attachment_metadata( $id );
		$meta    = is_array( $meta ) ? $meta : array();
		$old_url = (string) wp_get_attachment_url( $id );
		$url_dir = trailingslashit( dirname( $old_url ) );

		// Everything the old image made: the file, its original, every size.
		$old = array( 'main' => basename( $attached ) );
		if ( ! empty( $meta['original_image'] ) ) {
			$old['original'] = basename( (string) $meta['original_image'] );
		}
		foreach ( (array) ( $meta['sizes'] ?? array() ) as $key => $size ) {
			if ( ! empty( $size['file'] ) ) {
				$old[ 'size:' . $key ] = basename( (string) $size['file'] );
			}
		}
		$backup = get_post_meta( $id, '_wp_attachment_backup_sizes', true );
		foreach ( is_array( $backup ) ? $backup : array() as $key => $size ) {
			if ( ! empty( $size['file'] ) ) {
				$old[ 'backup:' . $key ] = basename( (string) $size['file'] );
			}
		}

		// The file name the new image takes: the original's name when the type is unchanged.
		$base_old = $old['original'] ?? $old['main'];
		$old_ext  = strtolower( pathinfo( $base_old, PATHINFO_EXTENSION ) );
		$new_ext  = $ext;
		$same     = $old_ext === $new_ext || ( 'jpg' === $new_ext && 'jpeg' === $old_ext );
		$new_base = $same ? $base_old : pathinfo( $base_old, PATHINFO_FILENAME ) . '.' . $new_ext;

		// 1. Drop the generated formats and the old files.
		if ( class_exists( '\BazaHelper\ImageFormats\Results' ) ) {
			( new \BazaHelper\ImageFormats\Results() )->remove_attachment( $id );
		}
		foreach ( array_unique( $old ) as $file ) {
			$path = $dir . '/' . $file;
			if ( is_file( $path ) && 0 === strpos( wp_normalize_path( $path ), wp_normalize_path( $uploads['basedir'] ) ) ) {
				wp_delete_file( $path );
			}
		}
		if ( ! $same ) {
			$new_base = wp_unique_filename( $dir, $new_base );
		}

		// 2. Put the new file in place.
		$dest = $dir . '/' . $new_base;
		// The upload was already proven to be PHP's own with is_uploaded_file(); it is copied (not moved) and the temporary file removed.
		if ( ! copy( $tmp, $dest ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions -- Copying a verified upload to its final place.
			throw new \RuntimeException( __( 'Cannot save the new file.', 'baza-helper' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Shown to an administrator as text.
		}
		wp_delete_file( $tmp );
		$stat = stat( $dir );
		if ( $stat ) {
			chmod( $dest, $stat['mode'] & 0000666 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Same permissions WordPress gives uploads.
		}

		// 3. Point the attachment at it and rebuild the sizes.
		update_attached_file( $id, $dest );
		delete_post_meta( $id, '_wp_attachment_backup_sizes' );
		if ( get_post_mime_type( $id ) !== $mime ) {
			wp_update_post(
				array(
					'ID'             => $id,
					'post_mime_type' => $mime,
				)
			);
		}
		$new_meta = wp_generate_attachment_metadata( $id, $dest );
		wp_update_attachment_metadata( $id, $new_meta );
		clean_post_cache( $id );
		$new_url = (string) wp_get_attachment_url( $id );

		// 4. Any file name that changed (type, or sizes of a different shape) means links must follow.
		$pairs = array();
		$new_  = is_array( $new_meta ) ? $new_meta : array();
		$pairs[ $url_dir . $old['main'] ] = $new_url;
		if ( isset( $old['original'] ) ) {
			$pairs[ $url_dir . $old['original'] ] = $url_dir . ( basename( (string) ( $new_['original_image'] ?? '' ) ) ?: basename( $new_url ) );
		}
		foreach ( $old as $key => $file ) {
			if ( 0 !== strpos( $key, 'size:' ) ) {
				continue;
			}
			$size                      = substr( $key, 5 );
			$target                    = ! empty( $new_['sizes'][ $size ]['file'] ) ? $url_dir . basename( (string) $new_['sizes'][ $size ]['file'] ) : $new_url;
			$pairs[ $url_dir . $file ] = $target;
		}
		$links = self::rewrite_links( array_filter( $pairs, static fn( $to, $from ) => $to !== $from, ARRAY_FILTER_USE_BOTH ), $base_old );

		// 5. The image formats tool makes WebP/AVIF again; page caches are cleared.
		$formats = false;
		if ( str_starts_with( $mime, 'image/' ) && class_exists( '\BazaHelper\ImageFormats\Manager' ) && class_exists( '\BazaHelper\ImageFormats\Config' ) && \BazaHelper\ImageFormats\Config::get()['enabled'] ) {
			\BazaHelper\ImageFormats\Manager::queue_attachment( $id, true );
			$formats = true;
		}
		if ( class_exists( '\BazaHelper\Optimization\StaticCache' ) ) {
			\BazaHelper\Optimization\StaticCache::purge();
		}
		update_post_meta( $id, '_baza_helper_replaced', time() );
		wp_update_post( array( 'ID' => $id ) );
		/**
		 * Fires after the file of an attachment was replaced.
		 *
		 * @param int $id Attachment ID.
		 */
		do_action( 'baza_helper_media_replaced', $id );

		$info = wp_get_attachment_image_src( $id, 'full' );
		return array(
			'id'      => $id,
			'url'     => add_query_arg( 'v', time(), $new_url ),
			'width'   => $info ? (int) $info[1] : 0,
			'height'  => $info ? (int) $info[2] : 0,
			'size'    => size_format( (int) filesize( get_attached_file( $id ) ) ),
			'links'   => $links,
			'formats' => $formats,
		);
	}

	/**
	 * Change the old file URLs to the new ones in posts, post meta and options, safe for serialized data.
	 *
	 * @param array<string,string> $pairs Old URL => new URL.
	 * @param string               $file  The old file name, used to find candidate rows.
	 * @return int Number of values changed.
	 */
	private static function rewrite_links( array $pairs, string $file ): int {
		global $wpdb;
		if ( ! $pairs ) {
			return 0;
		}
		require_once BAZA_HELPER_DIR . 'includes/backup/class-replacer.php';

		$all = array();
		foreach ( $pairs as $from => $to ) {
			$all[ $from ] = $to;
			$path_from    = (string) wp_parse_url( $from, PHP_URL_PATH );
			$path_to      = (string) wp_parse_url( $to, PHP_URL_PATH );
			if ( '' !== $path_from && '' !== $path_to ) {
				$all[ $path_from ] = $path_to;
			}
		}
		foreach ( $all as $from => $to ) {
			$escaped = str_replace( '/', '\\/', $from );
			if ( $escaped !== $from ) {
				$all[ $escaped ] = str_replace( '/', '\\/', $to );
			}
		}
		$like    = '%' . $wpdb->esc_like( pathinfo( $file, PATHINFO_FILENAME ) ) . '%';
		$changed = 0;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Updating links after a media replacement.
		$last = 0;
		do {
			$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_content, post_excerpt FROM {$wpdb->posts} WHERE ID > %d AND (post_content LIKE %s OR post_excerpt LIKE %s) ORDER BY ID ASC LIMIT 200", $last, $like, $like ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb.
			foreach ( $rows as $row ) {
				$last    = (int) $row['ID'];
				$changes = array();
				foreach ( array( 'post_content', 'post_excerpt' ) as $col ) {
					$new = Backup\Replacer::value( (string) $row[ $col ], $all );
					if ( null !== $new && $new !== $row[ $col ] ) {
						$changes[ $col ] = $new;
					}
				}
				if ( $changes ) {
					$wpdb->update( $wpdb->posts, $changes, array( 'ID' => $last ) );
					clean_post_cache( $last );
					++$changed;
				}
			}
		} while ( 200 === count( $rows ) );

		foreach ( array(
			array( $wpdb->postmeta, 'meta_id', 'meta_value' ),
			array( $wpdb->options, 'option_id', 'option_value' ),
		) as $def ) {
			list( $table, $pk, $col ) = $def;
			$last                     = 0;
			do {
				$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT %i, %i FROM %i WHERE %i > %d AND %i LIKE %s ORDER BY %i ASC LIMIT 200', $pk, $col, $table, $pk, $last, $col, $like, $pk ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table and column names are fixed above.
				foreach ( $rows as $row ) {
					$last = (int) $row[ $pk ];
					$new  = Backup\Replacer::value( (string) $row[ $col ], $all );
					if ( null !== $new && $new !== $row[ $col ] ) {
						$wpdb->update( $table, array( $col => $new ), array( $pk => $last ) );
						++$changed;
					}
				}
			} while ( 200 === count( $rows ) );
		}
		// phpcs:enable
		if ( $changed ) {
			wp_cache_flush();
		}
		return $changed;
	}
}

MediaReplace::boot();

require_once __DIR__ . '/media-compress.php';
