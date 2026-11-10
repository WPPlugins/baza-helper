<?php
/**
 * Compress one image of the media library on purpose: open the image, say how far to compress (quality, and optionally the largest side), look at what
 * the result will weigh before anything changes, then compress. The first original is kept in a copy (`uploads/baza-helper-originals/<id>/`) that can
 * be restored in one click or deleted. The file keeps its name, type and address; the sizes are made again and the WebP/AVIF copies follow.
 *
 * Part of the "Replace image" tool (it sits in the same attachment details, next to "Replace file").
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class MediaCompress {

	public const NONCE  = 'baza_helper_media_compress';
	public const FOLDER = 'baza-helper-originals';
	public const META   = '_baza_helper_compressed';

	/** The types that can be compressed (a GIF keeps its frames and an SVG is text, so they are left out). */
	private const MIMES = array(
		'image/jpeg' => 'jpg',
		'image/png'  => 'png',
		'image/webp' => 'webp',
		'image/avif' => 'avif',
	);

	public static function boot(): void {
		add_filter( 'attachment_fields_to_edit', array( self::class, 'field' ), 21, 2 );
		add_action( 'wp_ajax_baza_helper_compress_preview', array( self::class, 'ajax_preview' ) );
		add_action( 'wp_ajax_baza_helper_compress_apply', array( self::class, 'ajax_apply' ) );
		add_action( 'wp_ajax_baza_helper_compress_restore', array( self::class, 'ajax_restore' ) );
		add_action( 'wp_ajax_baza_helper_compress_discard', array( self::class, 'ajax_discard' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'wp_enqueue_media', array( self::class, 'assets' ) );
		add_action( 'delete_attachment', array( self::class, 'forget' ) );
	}

	/** @param string $hook The admin screen when called from admin_enqueue_scripts (the media modal calls it without one). */
	public static function assets( string $hook = '' ): void {
		if ( '' !== $hook && ! in_array( $hook, array( 'upload.php', 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		if ( ! current_user_can( 'upload_files' ) || wp_script_is( 'baza-helper-media-compress', 'enqueued' ) ) {
			return;
		}
		\BazaHelper\Assets::script( 'media-compress', false );
		MediaReplace::lock_script();
		wp_localize_script(
			'baza-helper-media-compress',
			'bazaHelperMediaCompress',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( self::NONCE ),
				'i18n'    => array(
					'busy'       => __( 'Loading…', 'baza-helper' ),
					'failed'     => __( 'Request failed.', 'baza-helper' ),
					/* translators: %s: size before, e.g. 840 KB. */
					'instead'    => __( 'instead of %s', 'baza-helper' ),
					/* translators: 1: size the result would have, 2: size now. */
					'notSmaller' => __( 'Not smaller: %1$s instead of %2$s. Lower the quality or the largest side.', 'baza-helper' ),
					'open'       => __( 'Open the preview', 'baza-helper' ),
					'applied'    => __( 'Compressed. The original is kept in a copy.', 'baza-helper' ),
					'restored'   => __( 'The original is back.', 'baza-helper' ),
					'discarded'  => __( 'The copy of the original was deleted.', 'baza-helper' ),
					'confirmRestore' => __( 'Put the original back? The compressed file will be replaced.', 'baza-helper' ),
					'confirmDiscard' => __( 'Delete the copy of the original? The compressed file can no longer be undone.', 'baza-helper' ),
					'lookFirst'  => __( 'Press "Preview" to see what the result will weigh.', 'baza-helper' ),
				),
			)
		);
	}

	// ── The control in the attachment details ────────────────────────────────

	private static function supported( int $id ): bool {
		$mime = (string) get_post_mime_type( $id );

		return isset( self::MIMES[ $mime ] ) && wp_attachment_is_image( $id ) && wp_image_editor_supports( array( 'mime_type' => $mime ) ) && '' !== (string) get_attached_file( $id );
	}

	public static function field( array $fields, $post ): array {
		if ( ! $post instanceof \WP_Post || ! self::supported( $post->ID ) || ! current_user_can( 'edit_post', $post->ID ) || ! current_user_can( 'upload_files' ) ) {
			return $fields;
		}

		$fields['baza_helper_compress'] = array(
			'label' => __( 'Compress', 'baza-helper' ),
			'input' => 'html',
			'html'  => self::box( $post->ID ),
			'helps' => '',
		);

		return $fields;
	}

	/** The control: what the file is now, the two settings, the buttons and, when it was compressed, the state with Restore. */
	private static function box( int $id ): string {
		$file   = (string) get_attached_file( $id );
		$bytes  = is_file( $file ) ? (int) filesize( $file ) : 0;
		$info   = is_file( $file ) ? wp_getimagesize( $file ) : false;
		$mime   = (string) get_post_mime_type( $id );
		$quality = (int) apply_filters( 'baza_helper_compress_default_quality', 82, $id );

		ob_start();
		?>
		<div class="baza-helper-compress" data-id="<?php echo (int) $id; ?>">
			<div class="baza-helper-compress-now">
				<span class="baza-helper-compress-pill"><?php echo esc_html( size_format( $bytes, 1 ) ); ?></span>
				<span class="baza-helper-compress-pill"><?php echo esc_html( ( $info ? (int) $info[0] : 0 ) . ' × ' . ( $info ? (int) $info[1] : 0 ) ); ?></span>
			</div>
			<div class="baza-helper-compress-row">
				<div class="baza-helper-compress-label">
					<label for="baza-helper-compress-q-<?php echo (int) $id; ?>"><?php esc_html_e( 'Quality', 'baza-helper' ); ?></label>
					<output class="baza-helper-compress-q-out"><?php echo (int) $quality; ?></output>
				</div>
				<input type="range" id="baza-helper-compress-q-<?php echo (int) $id; ?>" class="baza-helper-compress-q" min="10" max="100" step="1" value="<?php echo (int) $quality; ?>" style="--baza-helper-fill:<?php echo (int) round( ( $quality - 10 ) / 90 * 100 ); ?>%">
			</div>
			<div class="baza-helper-compress-row">
				<div class="baza-helper-compress-label"><label for="baza-helper-compress-w-<?php echo (int) $id; ?>"><?php esc_html_e( 'Largest side (optional)', 'baza-helper' ); ?></label></div>
				<span class="baza-helper-compress-unit"><input type="number" id="baza-helper-compress-w-<?php echo (int) $id; ?>" class="baza-helper-compress-w" min="100" max="10000" step="10" placeholder="<?php echo $info ? (int) max( $info[0], $info[1] ) : ''; ?>"><span aria-hidden="true">px</span></span>
			</div>
			<?php if ( 'image/png' === $mime ) : ?>
				<p class="baza-helper-mhint"><?php esc_html_e( 'A PNG is compressed without losing quality, so the saving is small. A smaller largest side saves more.', 'baza-helper' ); ?></p>
			<?php endif; ?>
			<div class="baza-helper-compress-actions">
				<button type="button" class="baza-helper-mbtn baza-helper-compress-preview"><?php esc_html_e( 'Preview', 'baza-helper' ); ?></button>
				<button type="button" class="baza-helper-mbtn is-primary baza-helper-compress-apply" disabled><?php esc_html_e( 'Compress', 'baza-helper' ); ?></button>
			</div>
			<div class="baza-helper-compress-status" aria-live="polite"></div>
			<div class="baza-helper-compress-state"><?php echo wp_kses( self::state_html( $id ), baza_helper_allowed_html() ); ?></div>
		</div>
		<?php

		return (string) ob_get_clean();
	}

	/** The record of a compression, with the buttons that act on the copy. Empty when the image was never compressed here. */
	private static function state_html( int $id ): string {
		$record = get_post_meta( $id, self::META, true );

		if ( ! is_array( $record ) || empty( $record['original_bytes'] ) ) {
			return '';
		}

		$before = (int) $record['original_bytes'];
		$after  = (int) $record['new_bytes'];
		$saved  = max( 0, $before - $after );
		$pct    = $before > 0 ? (int) round( $saved / $before * 100 ) : 0;
		$text   = sprintf(
			/* translators: 1: size before, 2: size after, 3: date. */
			__( 'Compressed from %1$s to %2$s on %3$s.', 'baza-helper' ),
			size_format( $before, 1 ),
			size_format( $after, 1 ),
			wp_date( get_option( 'date_format' ), (int) $record['time'] )
		);

		$html  = '<div class="baza-helper-compress-card">';
		$html .= '<div class="baza-helper-compress-card-head"><strong>' . esc_html( size_format( $after, 1 ) ) . '</strong><span class="baza-helper-compress-badge">&minus;' . (int) $pct . '%</span></div>';
		$html .= '<p class="baza-helper-compress-record">' . esc_html( $text ) . ' ' . esc_html(
			sprintf(
				/* translators: %s: size saved. */
				__( 'Saved %s.', 'baza-helper' ),
				size_format( $saved, 1 )
			)
		) . '</p>';
		$copy  = self::backup_path( $id );

		if ( '' !== $copy && is_file( $copy ) ) {
			$html .= '<p class="baza-helper-compress-copy">' . esc_html(
				sprintf(
					/* translators: %s: size of the original. */
					__( 'The original is kept (%s).', 'baza-helper' ),
					size_format( (int) filesize( $copy ), 1 )
				)
			) . ' <a href="' . esc_url( self::backup_url( $id ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open the original', 'baza-helper' ) . '</a></p>'
				. '<div class="baza-helper-compress-copy-actions"><button type="button" class="baza-helper-mbtn baza-helper-compress-restore">' . esc_html__( 'Restore the original', 'baza-helper' ) . '</button>'
				. '<button type="button" class="baza-helper-mlink baza-helper-compress-discard">' . esc_html__( 'Delete the copy', 'baza-helper' ) . '</button></div>';
		} else {
			$html .= '<p class="baza-helper-compress-copy">' . esc_html__( 'The copy of the original was deleted.', 'baza-helper' ) . '</p>';
		}

		$html .= '</div>';

		return $html;
	}

	// ── Where things live ────────────────────────────────────────────────────

	private static function base_dir(): string {
		$uploads = wp_get_upload_dir();

		return trailingslashit( $uploads['basedir'] ) . self::FOLDER;
	}

	/** The folder of the copies, made when needed, with a guard file so it cannot be listed. */
	private static function ensure_base(): string {
		$base = self::base_dir();

		if ( ! is_dir( $base ) ) {
			wp_mkdir_p( $base );
			file_put_contents( $base . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A local guard file inside uploads.
		}

		return $base;
	}

	/** The folder of the copies of one image, made when needed. */
	private static function folder( int $id ): string {
		$dir = self::ensure_base() . '/' . $id;
		wp_mkdir_p( $dir );

		return $dir;
	}

	/** The path of the kept original of an image, '' when there is none. */
	private static function backup_path( int $id ): string {
		$record = get_post_meta( $id, self::META, true );
		$name   = is_array( $record ) ? (string) ( $record['backup'] ?? '' ) : '';

		return '' !== $name ? self::base_dir() . '/' . $id . '/' . basename( $name ) : '';
	}

	private static function backup_url( int $id ): string {
		$uploads = wp_get_upload_dir();
		$record  = get_post_meta( $id, self::META, true );

		return trailingslashit( $uploads['baseurl'] ) . self::FOLDER . '/' . $id . '/' . rawurlencode( basename( (string) ( is_array( $record ) ? $record['backup'] : '' ) ) );
	}

	/** Remove the copies of an image when the image itself is deleted. */
	public static function forget( $id ): void {
		self::remove_dir( self::base_dir() . '/' . (int) $id );
	}

	private static function remove_dir( string $dir ): void {
		if ( ! is_dir( $dir ) || is_link( $dir ) || 0 !== strpos( wp_normalize_path( $dir ), wp_normalize_path( self::base_dir() ) . '/' ) ) {
			return;
		}

		foreach ( (array) glob( $dir . '/*' ) as $file ) {
			if ( is_file( $file ) && ! is_link( $file ) ) {
				wp_delete_file( $file );
			}
		}

		rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- An empty folder of our own inside uploads.
	}

	// ── Compressing ──────────────────────────────────────────────────────────

	/**
	 * Compress the current file of an image into a new file (the image itself is not touched).
	 *
	 * @param int $quality 10 to 100.
	 * @param int $side    Largest side in pixels, 0 to keep the size.
	 * @return array{path:string,bytes:int,width:int,height:int}|\WP_Error
	 */
	private static function make( int $id, int $quality, int $side, string $target ) {
		$file = (string) get_attached_file( $id );
		$mime = (string) get_post_mime_type( $id );

		if ( ! is_file( $file ) || ! isset( self::MIMES[ $mime ] ) ) {
			return new \WP_Error( 'baza_helper_compress_file', __( 'The file of this image was not found.', 'baza-helper' ) );
		}

		$editor = wp_get_image_editor( $file );

		if ( is_wp_error( $editor ) ) {
			return $editor;
		}

		$size = $editor->get_size();

		if ( $side > 0 && max( (int) $size['width'], (int) $size['height'] ) > $side ) {
			$resized = $editor->resize( $side, $side, false );

			if ( is_wp_error( $resized ) ) {
				return $resized;
			}
		}

		$editor->set_quality( max( 10, min( 100, $quality ) ) );
		$saved = $editor->save( $target, $mime );

		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		return array(
			'path'   => (string) $saved['path'],
			'bytes'  => (int) filesize( $saved['path'] ),
			'width'  => (int) $saved['width'],
			'height' => (int) $saved['height'],
		);
	}

	/** @return array{id:int,quality:int,side:int} The request, checked; a call that is not allowed is answered with an error and stops here. */
	private static function request(): array {
		check_ajax_referer( self::NONCE, 'nonce' );
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;

		if ( ! $id || 'attachment' !== get_post_type( $id ) || ! self::supported( $id ) || ! current_user_can( 'edit_post', $id ) || ! current_user_can( 'upload_files' ) ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'baza-helper' ) ), 403 );
		}

		$file    = wp_normalize_path( (string) get_attached_file( $id ) );
		$uploads = wp_normalize_path( wp_get_upload_dir()['basedir'] );

		if ( 0 !== strpos( $file, $uploads . '/' ) || false !== strpos( $file, '..' ) ) {
			wp_send_json_error( array( 'message' => __( 'The current file is not inside the uploads folder.', 'baza-helper' ) ), 400 );
		}

		return array(
			'id'      => $id,
			'quality' => isset( $_POST['quality'] ) ? max( 10, min( 100, absint( $_POST['quality'] ) ) ) : 82,
			'side'    => isset( $_POST['side'] ) ? max( 0, min( 10000, absint( $_POST['side'] ) ) ) : 0,
		);
	}

	private static function fail( \WP_Error $error, int $code = 400 ): void {
		wp_send_json_error( array( 'message' => $error->get_error_message() ), $code );
	}

	/** Drop the temporary previews: this image's, and any older than an hour. */
	private static function clean_previews( int $id = 0 ): void {
		$dir = self::base_dir() . '/_preview';

		if ( ! is_dir( $dir ) ) {
			return;
		}

		foreach ( (array) glob( $dir . '/*' ) as $file ) {
			if ( is_file( $file ) && ! is_link( $file ) && ( ( $id && 0 === strpos( basename( $file ), $id . '-' ) ) || filemtime( $file ) < time() - HOUR_IN_SECONDS ) ) {
				wp_delete_file( $file );
			}
		}
	}

	/** What the result will be, without changing the image: the size, how much is saved and a file to look at. */
	public static function ajax_preview(): void {
		$in = self::request();

		self::clean_previews();
		$base = self::ensure_base() . '/_preview';
		wp_mkdir_p( $base );

		$file   = (string) get_attached_file( $in['id'] );
		$ext    = self::MIMES[ (string) get_post_mime_type( $in['id'] ) ];
		$target = $base . '/' . $in['id'] . '-' . wp_generate_password( 8, false ) . '.' . $ext;
		$made   = self::make( $in['id'], $in['quality'], $in['side'], $target );

		if ( is_wp_error( $made ) ) {
			self::fail( $made, 500 );
		}

		$before = (int) filesize( $file );
		$uploads = wp_get_upload_dir();
		wp_send_json_success(
			array(
				'before'     => $before,
				'after'      => $made['bytes'],
				'before_text' => size_format( $before, 1 ),
				'after_text' => size_format( $made['bytes'], 1 ),
				'saved_pct'  => $before > 0 ? max( 0, (int) round( ( 1 - $made['bytes'] / $before ) * 100 ) ) : 0,
				'smaller'    => $made['bytes'] < $before,
				'width'      => $made['width'],
				'height'     => $made['height'],
				'url'        => trailingslashit( $uploads['baseurl'] ) . self::FOLDER . '/_preview/' . rawurlencode( basename( $made['path'] ) ),
			)
		);
	}

	/** Keep the original (the first one), put the compressed file in its place and make the sizes and the WebP/AVIF copies again. */
	public static function ajax_apply(): void {
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$in   = self::request();
		$id   = $in['id'];
		$file = (string) get_attached_file( $id );
		$dir  = self::folder( $id );
		$tmp  = $dir . '/_work-' . wp_generate_password( 6, false ) . '.' . pathinfo( $file, PATHINFO_EXTENSION );

		$made = self::make( $id, $in['quality'], $in['side'], $tmp );

		if ( is_wp_error( $made ) ) {
			self::fail( $made, 500 );
		}

		$before = (int) filesize( $file );

		if ( $made['bytes'] >= $before ) {
			wp_delete_file( $made['path'] );
			self::fail( new \WP_Error( 'baza_helper_compress_bigger', __( 'The result is not smaller than the file now. Lower the quality or the largest side.', 'baza-helper' ) ) );
		}

		// The first original is the one kept: a second compression works on the compressed file and leaves the copy as it is.
		$record = get_post_meta( $id, self::META, true );
		$record = is_array( $record ) ? $record : array();
		$copy   = self::backup_path( $id );

		if ( '' === $copy || ! is_file( $copy ) ) {
			$name = 'original-' . basename( $file );
			$copy = $dir . '/' . $name;

			if ( ! copy( $file, $copy ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_copy -- A copy of the original inside uploads.
				wp_delete_file( $made['path'] );
				self::fail( new \WP_Error( 'baza_helper_compress_backup', __( 'The copy of the original could not be saved, so nothing was changed.', 'baza-helper' ) ), 500 );
			}

			$record['backup']         = $name;
			$record['original_bytes'] = $before;
		}

		if ( ! copy( $made['path'], $file ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_copy -- The compressed file goes to the place of the old one.
			wp_delete_file( $made['path'] );
			self::fail( new \WP_Error( 'baza_helper_compress_write', __( 'Cannot write the compressed file.', 'baza-helper' ) ), 500 );
		}

		wp_delete_file( $made['path'] );
		self::clean_previews( $id );

		$record['new_bytes'] = $made['bytes'];
		$record['quality']   = $in['quality'];
		$record['side']      = $in['side'];
		$record['time']      = time();
		update_post_meta( $id, self::META, $record );

		self::rebuild( $id, $file );

		wp_send_json_success( self::answer( $id ) );
	}

	/** Put the first original back. */
	public static function ajax_restore(): void {
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$in   = self::request();
		$id   = $in['id'];
		$file = (string) get_attached_file( $id );
		$copy = self::backup_path( $id );

		if ( '' === $copy || ! is_file( $copy ) ) {
			self::fail( new \WP_Error( 'baza_helper_compress_nocopy', __( 'There is no copy of the original.', 'baza-helper' ) ) );
		}

		if ( ! copy( $copy, $file ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_copy -- Putting the original back.
			self::fail( new \WP_Error( 'baza_helper_compress_write', __( 'Cannot write the original back.', 'baza-helper' ) ), 500 );
		}

		self::remove_dir( self::base_dir() . '/' . $id );
		delete_post_meta( $id, self::META );
		self::rebuild( $id, $file );

		wp_send_json_success( self::answer( $id ) );
	}

	/** Delete the copy of the original (the compressed file stays). */
	public static function ajax_discard(): void {
		$in     = self::request();
		$id     = $in['id'];
		$record = get_post_meta( $id, self::META, true );

		self::remove_dir( self::base_dir() . '/' . $id );

		if ( is_array( $record ) ) {
			unset( $record['backup'] );
			update_post_meta( $id, self::META, $record );
		}

		wp_send_json_success( self::answer( $id ) );
	}

	/** The sizes of the image made again from the file it has now, its WebP/AVIF copies made again, the caches cleared. */
	private static function rebuild( int $id, string $file ): void {
		$old = wp_get_attachment_metadata( $id );
		$old = is_array( $old ) ? $old : array();

		if ( class_exists( '\BazaHelper\ImageFormats\Results' ) ) {
			( new \BazaHelper\ImageFormats\Results() )->remove_attachment( $id );
		}

		$dir = dirname( $file );

		foreach ( (array) ( $old['sizes'] ?? array() ) as $size ) {
			if ( ! empty( $size['file'] ) && is_file( $dir . '/' . basename( (string) $size['file'] ) ) ) {
				wp_delete_file( $dir . '/' . basename( (string) $size['file'] ) );
			}
		}

		$meta = wp_generate_attachment_metadata( $id, $file );

		// A big original that WordPress scaled down stays what it was (the compressed file is the scaled one).
		if ( is_array( $meta ) && ! empty( $old['original_image'] ) ) {
			$meta['original_image'] = $old['original_image'];
		}

		wp_update_attachment_metadata( $id, is_array( $meta ) ? $meta : array() );
		clean_post_cache( $id );

		if ( class_exists( '\BazaHelper\ImageFormats\Manager' ) && class_exists( '\BazaHelper\ImageFormats\Config' ) && \BazaHelper\ImageFormats\Config::get()['enabled'] ) {
			\BazaHelper\ImageFormats\Manager::queue_attachment( $id, true );
		}

		if ( class_exists( '\BazaHelper\Optimization\StaticCache' ) ) {
			\BazaHelper\Optimization\StaticCache::purge();
		}

		update_post_meta( $id, '_baza_helper_replaced', time() );
		wp_update_post( array( 'ID' => $id ) );
	}

	/** The answer after a change: the new facts of the file and the refreshed state. @return array<string,mixed> */
	private static function answer( int $id ): array {
		$file = (string) get_attached_file( $id );
		$info = is_file( $file ) ? wp_getimagesize( $file ) : false;
		$url  = (string) wp_get_attachment_url( $id );

		return array(
			'id'     => $id,
			'url'    => add_query_arg( 'v', time(), $url ),
			'size'   => size_format( is_file( $file ) ? (int) filesize( $file ) : 0 ),
			'width'  => $info ? (int) $info[0] : 0,
			'height' => $info ? (int) $info[1] : 0,
			'state'  => self::state_html( $id ),
			'size_text' => size_format( is_file( $file ) ? (int) filesize( $file ) : 0, 1 ),
		);
	}
}

MediaCompress::boot();
