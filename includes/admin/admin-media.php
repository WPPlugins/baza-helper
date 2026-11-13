<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/** Shared accessible upload/drop field; controller configuration stays in its own adapter. */
function baza_helper_media_upload_field( array $args ): void {
	$args = wp_parse_args(
		$args,
		array(
			'key'    => 'media',
			'id'     => 'baza-helper-media-file',
			'name'   => 'media',
			'url'    => '',
			'accept' => 'image/png,image/jpeg',
			'label'  => __( 'Choose image', 'baza-helper' ),
			'remove' => __( 'Remove image', 'baza-helper' ),
			'hint'   => __( 'Drop an image here, or click to choose one.', 'baza-helper' ),
		)
	);
	?>
	<div class="baza-helper-logo baza-helper-media-upload<?php echo $args['url'] ? ' has-photo' : ''; ?>" data-theme-media-upload="<?php echo esc_attr( $args['key'] ); ?>">
		<label class="baza-helper-logo-drop" role="button" tabindex="0" aria-label="<?php echo esc_attr( $args['label'] ); ?>" for="<?php echo esc_attr( $args['id'] ); ?>">
			<span class="baza-helper-logo-preview">
			<?php
			if ( $args['url'] ) :
				?>
				<img src="<?php echo esc_url( $args['url'] ); ?>" alt=""><?php endif; ?></span>
			<span class="baza-helper-logo-overlay" aria-hidden="true"><?php echo wp_kses( baza_helper_ui_icon( 'gallery', 18 ), baza_helper_allowed_html() ); ?></span>
			<span class="baza-helper-logo-spinner" aria-hidden="true"></span>
			<input type="file" name="<?php echo esc_attr( $args['name'] ); ?>" id="<?php echo esc_attr( $args['id'] ); ?>" accept="<?php echo esc_attr( $args['accept'] ); ?>">
		</label>
		<div class="baza-helper-logo-actions"><span class="baza-helper-logo-hint"><?php echo esc_html( $args['hint'] ); ?></span><span class="baza-helper-logo-filename" aria-live="polite"></span><button type="button" class="baza-helper-logo-remove<?php echo $args['url'] ? '' : ' bbc-hidden'; ?>"><?php echo esc_html( $args['remove'] ); ?></button></div>
	</div>
	<?php
}

/** The words of the picture picker and its fields (the script reads them from `bazaHelperMedia.i18n`). @return array<string,string> */
function baza_helper_media_field_i18n(): array {
	return array(
		'title'     => __( 'Choose a picture', 'baza-helper' ),
		'use'       => __( 'Use this picture', 'baza-helper' ),
		'choose'    => __( 'Choose image', 'baza-helper' ),
		'replace'   => __( 'Replace image', 'baza-helper' ),
		/* translators: %s: allowed file types, e.g. "JPG, PNG". */
		'type'      => __( 'This file type is not allowed. Use: %s.', 'baza-helper' ),
		/* translators: 1: size of the file, 2: the limit. */
		'large'     => __( 'The file is too large (%1$s, the limit is %2$s).', 'baza-helper' ),
		/* translators: 1: width, 2: height of the picture in pixels, 3: smallest width, 4: smallest height. */
		'small'     => __( 'The picture is %1$d x %2$d px; at least %3$d x %4$d px is needed.', 'baza-helper' ),
		'failed'    => __( 'The upload failed.', 'baza-helper' ),
		'noLibrary' => __( 'The media library is not available.', 'baza-helper' ),
		'noUpload'  => __( 'The upload is not available here: choose a picture from the library.', 'baza-helper' ),
	);
}

/**
 * What the picture fields need on a screen: WordPress's media library and uploader, the plugin's stylesheet and the script of the field with its words.
 * Called by baza_helper_media_field() and, early (in `admin_enqueue_scripts`), by a screen that prints fields, so the style is in the head.
 */
function baza_helper_media_field_assets(): void {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;
	wp_enqueue_media();
	\BazaHelper\Assets::style();
	if ( ! \BazaHelper\Assets::script( 'media-field', false ) ) {
		return;
	}
}

/**
 * A picture field: a drop zone with the preview, the file name and size, Choose or Replace, Remove. One place for every picture the admin asks for
 * (assets/js/admin/media-field.js, BazaHelperMediaField). It keeps the attachment id (`store` id) or its address (`store` url) in a hidden input.
 *
 * @param array<string,mixed> $args name, id, value (id or address), store (id|url), mimes (array), min_width, min_height, max_bytes, shape
 *                                  (square|round|wide), preview_size (a registered size), title, button, label, hint (empty: made from the rules).
 */
function baza_helper_media_field( array $args ): void {
	$args = wp_parse_args(
		$args,
		array(
			'name'         => '',
			'id'           => '',
			'value'        => '',
			'store'        => 'id',
			'mimes'        => array( 'image/jpeg', 'image/png', 'image/webp' ),
			'min_width'    => 0,
			'min_height'   => 0,
			'max_bytes'    => 0,
			'shape'        => 'square',
			'preview_size' => 'medium',
			'title'        => '',
			'button'       => '',
			'label'        => '',
			'hint'         => '',
		)
	);
	baza_helper_media_field_assets();

	$store = 'url' === $args['store'] ? 'url' : 'id';
	$shape = in_array( $args['shape'], array( 'square', 'round', 'wide' ), true ) ? (string) $args['shape'] : 'square';
	$value = 'url' === $store ? esc_url_raw( (string) $args['value'] ) : absint( $args['value'] );
	$id    = (int) ( 'id' === $store ? $value : 0 );
	$file  = '';
	$thumb = '';
	$meta  = '';

	if ( 'id' === $store && $id && 'attachment' === get_post_type( $id ) ) {
		$thumb = (string) wp_get_attachment_image_url( $id, (string) $args['preview_size'] );
		$file  = wp_basename( (string) get_attached_file( $id ) );
		$info  = wp_get_attachment_metadata( $id );
		$bytes = (int) filesize( (string) get_attached_file( $id ) );
		$bits  = array();
		if ( ! empty( $info['width'] ) && ! empty( $info['height'] ) ) {
			$bits[] = (int) $info['width'] . ' x ' . (int) $info['height'] . ' px';
		}
		if ( $bytes ) {
			$bits[] = size_format( $bytes );
		}
		$meta = implode( ', ', $bits );
	} elseif ( 'url' === $store && '' !== $value ) {
		$thumb = (string) $value;
		$file  = wp_basename( (string) wp_parse_url( (string) $value, PHP_URL_PATH ) );
	}

	$has   = '' !== $thumb;
	$hint  = (string) $args['hint'];
	if ( '' === $hint ) {
		$parts = array( __( 'Drop a picture here, or click to choose one.', 'baza-helper' ) );
		if ( $args['min_width'] || $args['min_height'] ) {
			/* translators: 1: width, 2: height in pixels. */
			$parts[] = sprintf( __( 'At least %1$d x %2$d px.', 'baza-helper' ), (int) $args['min_width'], (int) $args['min_height'] );
		}
		$names = array();
		foreach ( (array) $args['mimes'] as $mime ) {
			$names[] = strtoupper( str_replace( array( 'image/', 'svg+xml', 'jpeg' ), array( '', 'svg', 'jpg' ), (string) $mime ) );
		}
		if ( $names ) {
			/* translators: %s: file types, e.g. "JPG, PNG, WEBP". */
			$parts[] = sprintf( __( 'Types: %s.', 'baza-helper' ), implode( ', ', $names ) );
		}
		if ( $args['max_bytes'] ) {
			/* translators: %s: size, e.g. "5 MB". */
			$parts[] = sprintf( __( 'Up to %s.', 'baza-helper' ), size_format( (int) $args['max_bytes'] ) );
		}
		$hint = implode( ' ', $parts );
	}
	$label = '' !== (string) $args['label'] ? (string) $args['label'] : __( 'Choose image', 'baza-helper' );
	$rules = wp_json_encode(
		array(
			'store'       => $store,
			'mimes'       => array_values( (array) $args['mimes'] ),
			'minWidth'    => (int) $args['min_width'],
			'minHeight'   => (int) $args['min_height'],
			'maxBytes'    => (int) $args['max_bytes'],
			'previewSize' => (string) $args['preview_size'],
			'title'       => (string) $args['title'],
			'button'      => (string) $args['button'],
		)
	);
	?>
	<div class="baza-helper-mf is-<?php echo esc_attr( $shape ); ?><?php echo $has ? ' has-file' : ''; ?>" data-baza-media-field="<?php echo esc_attr( (string) $rules ); ?>">
		<input type="hidden" class="baza-helper-mf-value" name="<?php echo esc_attr( (string) $args['name'] ); ?>"<?php echo '' !== (string) $args['id'] ? ' id="' . esc_attr( (string) $args['id'] ) . '"' : ''; ?> value="<?php echo esc_attr( (string) $value ); ?>">
		<div class="baza-helper-mf-drop" role="button" tabindex="0" aria-label="<?php echo esc_attr( $label ); ?>">
			<span class="baza-helper-mf-preview"><?php echo $has ? '<img src="' . esc_url( $thumb ) . '" alt="">' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from an escaped address. ?></span>
			<span class="baza-helper-mf-overlay" aria-hidden="true"><?php echo wp_kses( baza_helper_ui_icon( 'gallery', 20 ), baza_helper_allowed_html() ); ?></span>
			<span class="baza-helper-mf-spinner" aria-hidden="true"></span>
		</div>
		<div class="baza-helper-mf-side">
			<span class="baza-helper-mf-name" aria-live="polite"><?php echo esc_html( $file ); ?></span>
			<span class="baza-helper-mf-meta"><?php echo esc_html( $meta ); ?></span>
			<span class="baza-helper-mf-hint"><?php echo esc_html( $hint ); ?></span>
			<span class="baza-helper-mf-actions">
				<button type="button" class="baza-helper-mf-btn" data-mf="choose"><?php echo esc_html( $has ? __( 'Replace image', 'baza-helper' ) : $label ); ?></button>
				<button type="button" class="baza-helper-mf-btn is-quiet" data-mf="remove"<?php echo $has ? '' : ' hidden'; ?>><?php esc_html_e( 'Remove', 'baza-helper' ); ?></button>
			</span>
		</div>
	</div>
	<?php
}
