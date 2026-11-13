<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; }
$baza_helper_identity = \BazaHelper\SiteIdentity\Manager::settings();
$preview  = get_site_icon_url( 192 );
$baza_helper_assets   = \BazaHelper\SiteIdentity\Manager::assets();
$baza_helper_icons    = \BazaHelper\SiteIdentity\Manager::preview_data();
?>
<div class="baza-helper-landing-admin baza-helper-site-tools" data-site-tools-section="site-identity" data-site-tools-action="baza_helper_site_identity_save" data-icon-svg="<?php echo ! empty( $baza_helper_assets['source_is_svg'] ) ? 'true' : 'false'; ?>">
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Favicon and Site Icon', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Upload a raster image at least 512 × 512 px, or a static SVG up to 256 KB. The original is preserved.', 'baza-helper' ); ?></p>
		<?php
		baza_helper_media_upload_field(
			array(
				'key'    => 'favicon',
				'id'     => 'baza-helper-favicon-file',
				'name'   => 'favicon',
				'url'    => $preview,
				'accept' => 'image/png,image/jpeg,image/webp,image/avif,image/svg+xml,.svg',
				'label'  => __( 'Upload site icon', 'baza-helper' ),
				'remove' => __( 'Remove site icon', 'baza-helper' ),
			)
		);
		?>
	</div>
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Icon appearance', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Light and dark refer to the browser interface. Save to regenerate all icons using these settings.', 'baza-helper' ); ?></p>
		<div class="baza-helper-fields">
			<?php
			baza_helper_site_tool_field( 'baza_helper_site_identity', 'svg_recolor', __( 'Recolor SVG artwork', 'baza-helper' ), $baza_helper_identity['svg_recolor'], 'checkbox', array(), __( 'Paint an SVG site icon in the artwork colors below. Only for an SVG icon; a picture in another format keeps its own colors.', 'baza-helper' ) );
			?>
		</div>
		<div class="baza-helper-icon-appearance-grid">
		<?php
		foreach ( array(
			'light' => __( 'Light appearance', 'baza-helper' ),
			'dark'  => __( 'Dark appearance', 'baza-helper' ),
		)as$mode => $baza_helper_label ) :
			?>
			<fieldset class="baza-helper-icon-appearance"><legend><?php echo esc_html( $baza_helper_label ); ?></legend><div class="baza-helper-fields">
									<?php
									baza_helper_site_tool_field( 'baza_helper_site_identity', 'icon_background_' . $mode, __( 'Icon background', 'baza-helper' ), $baza_helper_identity[ 'icon_background_' . $mode ], 'color' );
									baza_helper_site_tool_field( 'baza_helper_site_identity', 'transparent_' . $mode, __( 'Transparent background', 'baza-helper' ), $baza_helper_identity[ 'transparent_' . $mode ], 'checkbox' );
									baza_helper_site_tool_field( 'baza_helper_site_identity', 'svg_color_' . $mode, __( 'SVG artwork color', 'baza-helper' ), $baza_helper_identity[ 'svg_color_' . $mode ], 'color' );
									?>
			</div></fieldset>
		<?php endforeach; ?>
		</div>
		<div class="baza-helper-fields">
			<?php
			baza_helper_site_tool_field( 'baza_helper_site_identity', 'icon_padding', __( 'Artwork inset (%)', 'baza-helper' ), $baza_helper_identity['icon_padding'], 'number', array(), __( 'The empty margin around the artwork, from 0 to 30. 0 (the default) lets the picture fill the whole square, as the icons of other sites fill the browser tab and the bookmark; add a margin, for example 8, for a loose logo without a background of its own. Save to make the icons again.', 'baza-helper' ) );
			baza_helper_site_tool_field(
				'baza_helper_site_identity',
				'app_icon_theme',
				__( 'Home screen and app icon appearance', 'baza-helper' ),
				$baza_helper_identity['app_icon_theme'],
				'select',
				array(
					'light' => __( 'Light appearance', 'baza-helper' ),
					'dark'  => __( 'Dark appearance', 'baza-helper' ),
				)
			);
			?>
		</div>
	</div>
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Generated icon previews', 'baza-helper' ); ?></h3>
		<p class="description" id="baza-helper-icon-preview-status" role="status"><?php esc_html_e( 'Previews show the last successfully generated files. Labels explain where each icon is used.', 'baza-helper' ); ?></p>
		<div id="baza-helper-icon-gallery" class="baza-helper-icon-gallery">
			<?php
			foreach ( array(
				'light'    => __( 'Light appearance', 'baza-helper' ),
				'dark'     => __( 'Dark appearance', 'baza-helper' ),
				'adaptive' => __( 'Automatic appearance', 'baza-helper' ),
			)as$mode => $baza_helper_label ) :
				$baza_helper_rows = array_filter( $baza_helper_icons, static fn( $baza_helper_row )=>$baza_helper_row['theme'] === $mode );
				?>
			<section class="baza-helper-icon-preview-group" data-icon-group="<?php echo esc_attr( $mode ); ?>"<?php echo $baza_helper_rows ? '' : ' hidden'; ?>><h4><?php echo esc_html( $baza_helper_label ); ?></h4><div class="baza-helper-icon-preview-grid">
																				<?php
																				foreach ( $baza_helper_rows as$baza_helper_row ) :
																					?>
																					<figure class="baza-helper-icon-preview-card"><div class="baza-helper-icon-preview-stage<?php echo $mode === 'dark' ? ' is-dark' : ''; ?>"><img src="<?php echo esc_url( $baza_helper_row['url'] ); ?>" width="<?php echo absint( is_numeric( $baza_helper_row['kind'] ) ? min( 96, (int) $baza_helper_row['kind'] ) : 64 ); ?>" height="<?php echo absint( is_numeric( $baza_helper_row['kind'] ) ? min( 96, (int) $baza_helper_row['kind'] ) : 64 ); ?>" alt="" loading="lazy"></div><figcaption><strong><?php echo esc_html( $baza_helper_row['size'] ); ?></strong><span><?php echo esc_html( $baza_helper_row['label'] ); ?></span><a href="<?php echo esc_url( $baza_helper_row['url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open file', 'baza-helper' ); ?></a></figcaption></figure><?php endforeach; ?>
			</div></section>
			<?php endforeach; ?>
		</div>
		<p id="baza-helper-icon-preview-empty" class="description"<?php echo $baza_helper_icons ? ' hidden' : ''; ?>><?php esc_html_e( 'Upload an icon to see the generated variants.', 'baza-helper' ); ?></p>
	</div>
	<div class="baza-helper-ui-card"><h3><?php esc_html_e( 'Web app manifest', 'baza-helper' ); ?></h3><div class="baza-helper-fields">
		<?php
		baza_helper_site_tool_field( 'baza_helper_site_identity', 'manifest', __( 'Generate web app manifest', 'baza-helper' ), $baza_helper_identity['manifest'], 'checkbox' );
		baza_helper_site_tool_field( 'baza_helper_site_identity', 'name', __( 'Application name', 'baza-helper' ), $baza_helper_identity['name'] );
		baza_helper_site_tool_field( 'baza_helper_site_identity', 'short_name', __( 'Short application name', 'baza-helper' ), $baza_helper_identity['short_name'] );
		baza_helper_site_tool_field( 'baza_helper_site_identity', 'theme_color', __( 'Theme color', 'baza-helper' ), $baza_helper_identity['theme_color'], 'color' );
		baza_helper_site_tool_field( 'baza_helper_site_identity', 'background_color', __( 'Application background color', 'baza-helper' ), $baza_helper_identity['background_color'], 'color' );
		baza_helper_site_tool_field(
			'baza_helper_site_identity',
			'display',
			__( 'Application display mode', 'baza-helper' ),
			$baza_helper_identity['display'],
			'select',
			array(
				'browser'    => __( 'Browser', 'baza-helper' ),
				'standalone' => __( 'Standalone', 'baza-helper' ),
				'minimal-ui' => __( 'Minimal UI', 'baza-helper' ),
			)
		);
		?>
	</div><p class="description"><?php esc_html_e( 'No service worker is installed. A manifest alone does not guarantee app installation.', 'baza-helper' ); ?></p></div>
</div>
