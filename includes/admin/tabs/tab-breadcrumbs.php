<?php
/**
 * Breadcrumbs tab: how they look, where they appear, and how to put them into a layout.
 *
 * @package BazaHelper
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use BazaHelper\Breadcrumbs;

$baza_helper_bc  = Breadcrumbs::settings();
$baza_helper_how = array(
	array( __( 'Shortcode: in a page, a text widget, or the Shortcode widget of Elementor and other builders', 'baza-helper' ), '[baza_helper_breadcrumbs]' ),
	array( __( 'Theme template (header.php, single.php...)', 'baza-helper' ), '<?php baza_helper_breadcrumbs(); ?>' ),
	array( __( 'Block editor and block themes: add the block "Baza breadcrumbs" (in the Design group)', 'baza-helper' ), '' ),
);
?>
<div class="baza-helper-landing-admin baza-helper-site-tools baza-helper-bc" data-site-tools-section="breadcrumbs" data-site-tools-action="baza_helper_breadcrumbs_save">
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Breadcrumbs', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'The way from the home page to the page being read: a page and its parents, a post and its category, a product and its shop, archives, categories, authors, dates, search and 404. Search engines read it too (BreadcrumbList), unless an SEO plugin already prints it. Switch the whole tool off on the Dashboard.', 'baza-helper' ); ?></p>
		<div class="baza-helper-fields">
			<?php
			baza_helper_site_tool_field( 'baza_helper_breadcrumbs', 'home_label', __( 'Name of the home page', 'baza-helper' ), $baza_helper_bc['home_label'], 'text', array(), __( 'Empty: "Home" in the site\'s language.', 'baza-helper' ) );
			baza_helper_site_tool_field( 'baza_helper_breadcrumbs', 'separator', __( 'Separator', 'baza-helper' ), $baza_helper_bc['separator'], 'text', array(), __( 'A character, or a little HTML (a span, an icon, a small image). Pick one below to put it in the field.', 'baza-helper' ) );
			?>
			<div class="baza-helper-bc__seps" role="group" aria-label="<?php esc_attr_e( 'Ready separators', 'baza-helper' ); ?>">
				<?php foreach ( Breadcrumbs::separators() as $baza_helper_one ) : ?>
					<a href="#" class="baza-helper-bc__sep" data-bc-sep="<?php echo esc_attr( $baza_helper_one ); ?>"><?php echo wp_kses( $baza_helper_one, Breadcrumbs::separator_tags() ); ?></a>
				<?php endforeach; ?>
			</div>
			<?php
			baza_helper_site_tool_field( 'baza_helper_breadcrumbs', 'show_current', __( 'Show the page itself at the end', 'baza-helper' ), $baza_helper_bc['show_current'], 'checkbox' );
			baza_helper_site_tool_field( 'baza_helper_breadcrumbs', 'link_current', __( 'Make the page itself a link', 'baza-helper' ), $baza_helper_bc['link_current'], 'checkbox' );
			baza_helper_site_tool_field( 'baza_helper_breadcrumbs', 'on_front', __( 'Show them on the home page too', 'baza-helper' ), $baza_helper_bc['on_front'], 'checkbox' );
			baza_helper_site_tool_field( 'baza_helper_breadcrumbs', 'schema', __( 'Add the markup search engines read (BreadcrumbList)', 'baza-helper' ), $baza_helper_bc['schema'], 'checkbox' );
			baza_helper_site_tool_field(
				'baza_helper_breadcrumbs',
				'auto',
				__( 'Print them by themselves', 'baza-helper' ),
				$baza_helper_bc['auto'],
				'select',
				array(
					'off'           => __( 'No: I put them into the layout myself', 'baza-helper' ),
					'above_content' => __( 'Above the content of every post and page', 'baza-helper' ),
				),
				__( 'For a theme where nothing can be placed. Not printed where you already placed them.', 'baza-helper' )
			);
			?>
		</div>
	</div>
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Put them into the layout', 'baza-helper' ); ?></h3>
		<?php foreach ( $baza_helper_how as $baza_helper_how_row ) : ?>
			<div class="baza-helper-bc-how">
				<p class="description"><?php echo esc_html( $baza_helper_how_row[0] ); ?></p>
				<?php if ( '' !== $baza_helper_how_row[1] ) : ?>
					<p class="baza-helper-copy-line"><code class="baza-helper-copy-code" role="button" tabindex="0" title="<?php esc_attr_e( 'Click to copy', 'baza-helper' ); ?>" data-bc-copy="<?php echo esc_attr( $baza_helper_how_row[1] ); ?>"><?php echo esc_html( $baza_helper_how_row[1] ); ?></code></p>
				<?php endif; ?>
			</div>
		<?php endforeach; ?>
		<p class="description"><?php esc_html_e( 'A shortcode can take a class and a home name for one place: [baza_helper_breadcrumbs class="my-class" home="Start"].', 'baza-helper' ); ?></p>
	</div>
</div>
