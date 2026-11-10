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
