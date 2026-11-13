<?php
/**
 * Elementor tab: what Baza Helper already does for an Elementor site, plus the settings that belong to it.
 *
 * @package BazaHelper
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use BazaHelper\ElementorKit\Report;
use BazaHelper\ElementorKit\Settings;

$baza_helper_el       = Settings::get();
$baza_helper_el_rows  = Report::status();
$baza_helper_el_tabs  = array(
	'image-formats' => 'image-formats',
	'optimization'  => 'optimization',
);
$baza_helper_el_base  = admin_url( 'admin.php?page=baza-helper' );
$baza_helper_el_flags = Report::elementor_switches();
?>
<div class="baza-helper-landing-admin baza-helper-site-tools baza-helper-el" data-site-tools-section="elementor" data-site-tools-action="baza_helper_elementor_save">
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'What is already done for this site', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Baza Helper never edits Elementor\'s files or data. Each line below is a thing it does while the page is sent, with its current state.', 'baza-helper' ); ?></p>
		<ul class="baza-helper-status">
			<?php foreach ( $baza_helper_el_rows as $baza_helper_el_row ) : ?>
				<li data-state="<?php echo esc_attr( $baza_helper_el_row['state'] ); ?>">
					<span class="baza-helper-status__badge"><?php echo esc_html( 'on' === $baza_helper_el_row['state'] ? __( 'On', 'baza-helper' ) : __( 'Off', 'baza-helper' ) ); ?></span>
					<span class="baza-helper-status__text">
						<strong><?php echo esc_html( $baza_helper_el_row['title'] ); ?></strong>
						<small><?php echo esc_html( $baza_helper_el_row['text'] ); ?></small>
					</span>
					<?php if ( '' !== $baza_helper_el_row['tab'] ) : ?>
						<a class="baza-helper-status__link" href="<?php echo esc_url( add_query_arg( 'section', $baza_helper_el_row['tab'], $baza_helper_el_base ) ); ?>"><?php esc_html_e( 'Open', 'baza-helper' ); ?></a>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
	</div>

	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'First screen', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Elementor hides every element with an entrance animation until its scripts have run, so the main heading can appear seconds late (PageSpeed: a long element render delay of the largest paint).', 'baza-helper' ); ?></p>
		<div class="baza-helper-fields">
			<?php
			baza_helper_site_tool_field( 'baza_helper_elementor', 'first_screen', __( 'Show the first block of a page at once', 'baza-helper' ), $baza_helper_el['first_screen'], 'checkbox', array(), __( 'The elements of the first block of the page content are visible from the first paint and skip their entrance animation. Later blocks keep their animations.', 'baza-helper' ) );
			?>
		</div>
	</div>

	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Elementor files and library', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'What Elementor offers as buttons in its Tools, done for you when you save a page in its editor. Only Elementor\'s own functions are called; nothing of its data is edited.', 'baza-helper' ); ?></p>
		<div class="baza-helper-fields">
			<?php
			baza_helper_site_tool_field( 'baza_helper_elementor', 'clear_cache_on_save', __( 'Clear Elementor\'s files and data when a page is saved', 'baza-helper' ), $baza_helper_el['clear_cache_on_save'], 'checkbox', array(), __( 'The same as "Clear Files & Data": outdated CSS files and cached data (rendered HTML, JS and CSS assets) are removed and made again the next time someone visits a page. Use it when styles of a saved page do not update.', 'baza-helper' ) );
			baza_helper_site_tool_field( 'baza_helper_elementor', 'sync_library_on_save', __( 'Sync the template library when a page is saved', 'baza-helper' ), $baza_helper_el['sync_library_on_save'], 'checkbox', array(), __( 'The same as "Sync Library". Elementor updates its library once a day by itself; this refreshes it after a save too, at most once an hour.', 'baza-helper' ) );
			?>
		</div>
	</div>

	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Slideshow backgrounds', 'baza-helper' ); ?></h3>
		<?php
		$slide_note = __( 'For sections with a "Slideshow" background. These work together with the converted WebP copies from the Images tab.', 'baza-helper' );
		?>
		<p class="description"><?php echo esc_html( $slide_note ); ?></p>
		<div class="baza-helper-fields">
			<?php
			baza_helper_site_tool_field( 'baza_helper_elementor', 'slide_preload', __( 'Preload the first slide', 'baza-helper' ), $baza_helper_el['slide_preload'], 'checkbox', array(), __( 'The picture the visitor waits for is requested while the head is read, with high priority.', 'baza-helper' ) );
			baza_helper_site_tool_field( 'baza_helper_elementor', 'slide_hold', __( 'Fetch the later slides after the first one', 'baza-helper' ), $baza_helper_el['slide_hold'], 'checkbox', array(), __( 'Elementor creates every slide at once; without this the browser downloads them next to the first one.', 'baza-helper' ) );
			baza_helper_site_tool_field( 'baza_helper_elementor', 'slide_instant', __( 'Show the first slide without the fade-in', 'baza-helper' ), $baza_helper_el['slide_instant'], 'checkbox', array(), __( 'The slider\'s transition time (often 1-2 seconds) otherwise delays the largest paint. Later slides still fade.', 'baza-helper' ) );
			baza_helper_site_tool_field( 'baza_helper_elementor', 'slide_mobile', __( 'Turn off the automatic slider on phones', 'baza-helper' ), $baza_helper_el['slide_mobile'], 'checkbox', array(), __( 'On screens up to 767 px wide the background shows only its first picture: no slider, no automatic change, the other pictures are never downloaded. Desktop and tablet stay as they are. Visitors who ask their device for less motion never see a transition.', 'baza-helper' ) );
			?>
		</div>
	</div>

	<?php if ( \BazaHelper\ElementorKit\Settings::royal_active() ) : ?>
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Royal Elementor Addons', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Works without changing any file of the addon.', 'baza-helper' ); ?></p>
		<div class="baza-helper-fields">
			<?php
			baza_helper_site_tool_field( 'baza_helper_elementor', 'royal_alt', __( 'Alt text for Feature List images', 'baza-helper' ), $baza_helper_el['royal_alt'], 'checkbox', array(), __( 'The Feature List widget prints empty alt text when it is not set in the widget. With this on, the alt text of each picture is read from the media library and written into that picture only. Alt text that is already there is never replaced.', 'baza-helper' ) );
			?>
		</div>
	</div>
	<?php endif; ?>

	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Google Fonts', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Elementor asks for every weight and italic of each font by default. The cut-down of those links works for every theme and builder, so it has its own tab.', 'baza-helper' ); ?></p>
		<a class="bbc-button" href="<?php echo esc_url( add_query_arg( 'section', 'fonts', $baza_helper_el_base ) ); ?>"><?php esc_html_e( 'Open the Google Fonts settings', 'baza-helper' ); ?></a>
	</div>

	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Scripts and styles left out', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Addons often load their files on every page. Leaving files out works for every theme and plugin, so it has its own tab.', 'baza-helper' ); ?></p>
		<a class="bbc-button" href="<?php echo esc_url( add_query_arg( 'section', 'unload', $baza_helper_el_base ) ); ?>"><?php esc_html_e( 'Open the Scripts and styles settings', 'baza-helper' ); ?></a>
	</div>

	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Elementor\'s own speed switches', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'These are settings inside Elementor. Baza Helper only reads them; change them where shown, and test the site after each change.', 'baza-helper' ); ?></p>
		<ul class="baza-helper-status">
			<?php foreach ( $baza_helper_el_flags as $baza_helper_el_flag ) : ?>
				<li data-state="<?php echo $baza_helper_el_flag['on'] ? 'on' : 'off'; ?>">
					<span class="baza-helper-status__badge"><?php echo esc_html( $baza_helper_el_flag['on'] ? __( 'On', 'baza-helper' ) : __( 'Off', 'baza-helper' ) ); ?></span>
					<span class="baza-helper-status__text">
						<strong><?php echo esc_html( $baza_helper_el_flag['title'] ); ?></strong>
						<small><?php echo esc_html( $baza_helper_el_flag['where'] ); ?></small>
					</span>
				</li>
			<?php endforeach; ?>
		</ul>
		<p class="description"><?php esc_html_e( 'Large CSS files, the number of addon files and the Swiper slides in the page come from Elementor and its addons: fewer widgets and fewer addons help most.', 'baza-helper' ); ?></p>
	</div>

	<?php require __DIR__ . '/tab-elementor-templates.php'; ?>
</div>
