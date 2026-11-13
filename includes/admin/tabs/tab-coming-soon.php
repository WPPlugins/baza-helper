<?php
/**
 * Coming soon page tab.
 *
 * @package BazaHelper
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use BazaHelper\ComingSoon;

$baza_helper_cs      = ComingSoon::settings();
$baza_helper_cs_built = ComingSoon::builtin();
$baza_helper_cs_langs = \BazaHelper\Translate\Content::is_multilingual() ? \BazaHelper\Translate\Content::languages() : array();
$baza_helper_cs_codes = $baza_helper_cs_langs ? array_keys( $baza_helper_cs_langs ) : array( 'default' );
$baza_helper_cs_pre   = ComingSoon::preview_url();
$baza_helper_cs_color = static function ( string $key, string $label, string $value ): void {
	$id = 'baza-helper-cs-' . $key;
	echo '<div class="baza-helper-field"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label><div class="baza-helper-field-input"><input id="' . esc_attr( $id ) . '" class="baza-helper-color-picker color-picker" type="text" autocomplete="off" name="baza_helper_coming_soon[' . esc_attr( $key ) . ']" value="' . esc_attr( $value ) . '"></div></div>';
};
?>
<div class="baza-helper-landing-admin baza-helper-site-tools" data-site-tools-section="coming-soon" data-site-tools-action="baza_helper_coming_soon_save">
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'The page', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'While the site is built, visitors see a finished page with your text instead of the unfinished site. Search engines are told to come back later and keep nothing. People who can edit posts still see the site.', 'baza-helper' ); ?></p>
		<div class="baza-helper-fields">
			<?php
			baza_helper_site_tool_field( 'baza_helper_coming_soon', 'enabled', __( 'Show the coming soon page to visitors', 'baza-helper' ), $baza_helper_cs['enabled'], 'checkbox' );
			baza_helper_site_tool_field(
				'baza_helper_coming_soon',
				'status',
				__( 'What search engines are told', 'baza-helper' ),
				(string) $baza_helper_cs['status'],
				'select',
				array(
					'503' => __( '503: the site is temporarily down, come back later (recommended)', 'baza-helper' ),
					'200' => __( '200: an ordinary page', 'baza-helper' ),
				),
				__( 'With 503 a search engine keeps what it already knows about the site and tries again. Use 200 only if you do not care.', 'baza-helper' )
			);
			baza_helper_site_tool_field( 'baza_helper_coming_soon', 'allow_users', __( 'People who can edit posts see the site as usual', 'baza-helper' ), $baza_helper_cs['allow_users'], 'checkbox' );
			baza_helper_site_tool_field( 'baza_helper_coming_soon', 'secret', __( 'Preview key', 'baza-helper' ), $baza_helper_cs['secret'], 'text', array(), __( 'Anyone who opens the link below sees the real site for a week, without an account. Change the key to cancel the old links.', 'baza-helper' ) );
			?>
		</div>
		<?php if ( '' !== $baza_helper_cs_pre ) : ?>
			<p class="description"><?php esc_html_e( 'Preview link:', 'baza-helper' ); ?> <code><?php echo esc_html( $baza_helper_cs_pre ); ?></code></p>
		<?php endif; ?>
		<p><a class="bbc-button" href="<?php echo esc_url( add_query_arg( 'baza_helper_preview_page', '1', home_url( '/' ) ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open the page', 'baza-helper' ); ?></a></p>
	</div>

	<?php foreach ( $baza_helper_cs_codes as $baza_helper_cs_code ) : ?>
		<?php $baza_helper_cs_row = (array) ( $baza_helper_cs['texts'][ $baza_helper_cs_code ] ?? array() ); ?>
		<div class="baza-helper-ui-card">
			<h3><?php echo esc_html( 'default' === $baza_helper_cs_code ? __( 'Text', 'baza-helper' ) : sprintf( /* translators: %s: language name. */ __( 'Text: %s', 'baza-helper' ), (string) ( $baza_helper_cs_langs[ $baza_helper_cs_code ] ?? $baza_helper_cs_code ) ) ); ?></h3>
			<div class="baza-helper-fields">
				<?php
				$baza_helper_cs_prefix = 'baza_helper_coming_soon[texts][' . $baza_helper_cs_code . ']';
				baza_helper_site_tool_field( $baza_helper_cs_prefix, 'title', __( 'Title', 'baza-helper' ), (string) ( $baza_helper_cs_row['title'] ?? '' ), 'text', array(), 'default' === $baza_helper_cs_code ? sprintf( /* translators: %s: the built-in title. */ __( 'Empty shows: %s', 'baza-helper' ), $baza_helper_cs_built['title'] ) : '' );
				baza_helper_site_tool_field( $baza_helper_cs_prefix, 'text', __( 'Text', 'baza-helper' ), (string) ( $baza_helper_cs_row['text'] ?? '' ), 'textarea', array(), 'default' === $baza_helper_cs_code ? sprintf( /* translators: %s: the built-in text. */ __( 'Empty shows: %s Links, bold and line breaks are allowed.', 'baza-helper' ), $baza_helper_cs_built['text'] ) : '' );
				baza_helper_site_tool_field( $baza_helper_cs_prefix, 'button', __( 'Button text (optional)', 'baza-helper' ), (string) ( $baza_helper_cs_row['button'] ?? '' ), 'text' );
				baza_helper_site_tool_field( $baza_helper_cs_prefix, 'url', __( 'Button address', 'baza-helper' ), (string) ( $baza_helper_cs_row['url'] ?? '' ), 'url', array(), __( 'A page, mailto: or tel: address. The button shows only when both fields are filled.', 'baza-helper' ) );
				?>
			</div>
			<?php if ( $baza_helper_cs_langs && 'default' !== $baza_helper_cs_code ) : ?>
				<p class="description"><?php esc_html_e( 'A language left empty shows the text of the default language.', 'baza-helper' ); ?></p>
			<?php endif; ?>
		</div>
	<?php endforeach; ?>

	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Look', 'baza-helper' ); ?></h3>
		<div class="baza-helper-fields">
			<?php
			baza_helper_site_tool_field( 'baza_helper_coming_soon', 'logo', __( 'Show the site logo (or the site icon)', 'baza-helper' ), $baza_helper_cs['logo'], 'checkbox' );
			$baza_helper_cs_color( 'bg', __( 'Background', 'baza-helper' ), (string) $baza_helper_cs['bg'] );
			$baza_helper_cs_color( 'text', __( 'Text', 'baza-helper' ), (string) $baza_helper_cs['text'] );
			$baza_helper_cs_color( 'accent', __( 'Button', 'baza-helper' ), (string) $baza_helper_cs['accent'] );
			?>
			<div class="baza-helper-field">
				<label for="baza-helper-tool-baza_helper_coming_soon-bg_image"><?php esc_html_e( 'Background picture (optional)', 'baza-helper' ); ?></label>
				<div class="baza-helper-field-input">
					<?php
					// The picture field of the plugin (assets/js/admin/media-field.js): the address is stored, the picture is chosen from the library or dropped here.
					baza_helper_media_field(
						array(
							'name'       => 'baza_helper_coming_soon[bg_image]',
							'id'         => 'baza-helper-tool-baza_helper_coming_soon-bg_image',
							'value'      => (string) $baza_helper_cs['bg_image'],
							'store'      => 'url',
							'shape'      => 'wide',
							'mimes'      => array( 'image/jpeg', 'image/png', 'image/webp' ),
							'min_width'  => 1280,
							'min_height' => 720,
							'max_bytes'  => 8 * MB_IN_BYTES,
							'title'      => __( 'Background picture', 'baza-helper' ),
							'button'     => __( 'Use this picture', 'baza-helper' ),
						)
					);
					?>
					<p class="description"><?php esc_html_e( 'With a picture the text is white on a darkened picture.', 'baza-helper' ); ?></p>
				</div>
			</div>
		</div>
	</div>
</div>
