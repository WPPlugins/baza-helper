<?php
/**
 * Google Fonts tab: cut the Google Fonts links of any theme or builder to the weights you use.
 *
 * @package BazaHelper
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use BazaHelper\GoogleFonts\Fonts;
use BazaHelper\GoogleFonts\Settings;

$baza_helper_gf      = Settings::get();
$baza_helper_gf_warn = Fonts::warnings();
?>
<div class="baza-helper-landing-admin baza-helper-site-tools baza-helper-gf" data-site-tools-section="fonts" data-site-tools-action="baza_helper_fonts_save">
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Google Fonts', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Works for every theme and page builder that loads fonts from Google: the links are changed in the finished page. Nothing is added to what the site asks for, and fonts from your own server, icon fonts and other addresses are never touched.', 'baza-helper' ); ?></p>
		<div class="baza-helper-fields">
			<?php
			baza_helper_site_tool_field( 'baza_helper_fonts', 'fonts_swap', __( 'Add display=swap', 'baza-helper' ), $baza_helper_gf['fonts_swap'], 'checkbox', array(), __( 'Text shows in a system font until the web font arrives, instead of staying invisible. An existing display value is never replaced.', 'baza-helper' ) );
			baza_helper_site_tool_field( 'baza_helper_fonts', 'fonts_preconnect', __( 'Connect to Google Fonts early', 'baza-helper' ), $baza_helper_gf['fonts_preconnect'], 'checkbox', array(), __( 'Adds preconnect hints for fonts.googleapis.com and fonts.gstatic.com, once.', 'baza-helper' ) );
			baza_helper_site_tool_field( 'baza_helper_fonts', 'fonts_weights', __( 'Only these weights', 'baza-helper' ), $baza_helper_gf['fonts_weights'], 'text', array(), __( 'For example <code>400,600,700</code>. A weight such as <code>400</code> keeps the upright style; add <code>400italic</code> to keep the italic one too. Allowed: <code>100</code> to <code>900</code> in steps of 100, each with or without <code>italic</code>. A family goes only when none of its styles is listed. Empty: the addresses are left as they are.', 'baza-helper' ) );
			baza_helper_site_tool_field( 'baza_helper_fonts', 'fonts_allowed', __( 'Allowed font families', 'baza-helper' ), $baza_helper_gf['fonts_allowed'], 'text', array(), __( 'For example <code>Open Sans, Roboto</code>. Every other family is removed from the Google Fonts address, with all its weights; the weights, italics, display and subset of the families that stay are kept. Empty: no family is removed. A family the site does not ask for is simply not added. If none of the site\'s families is on the list, the address is left as it is.', 'baza-helper' ) );
			baza_helper_site_tool_field( 'baza_helper_fonts', 'fonts_local', __( 'Host the fonts on this site', 'baza-helper' ), $baza_helper_gf['fonts_local'], 'checkbox', array(), __( 'Copies the Google Fonts stylesheet and its font files into your uploads folder and loads them from there, so the first screen does not wait for fonts.googleapis.com and fonts.gstatic.com (two more connections). The copy is made in the background after the first visit; until it exists the page keeps loading from Google. Check your privacy text: visitors no longer send their address to Google for fonts.', 'baza-helper' ) );
			baza_helper_site_tool_field( 'baza_helper_fonts', 'fonts_used_only', __( 'Also drop families the page never uses', 'baza-helper' ), $baza_helper_gf['fonts_used_only'], 'checkbox', array(), __( 'Reads the page\'s own CSS: a family it never names, and italics when nothing is italic, are left out. Check the page after turning this on.', 'baza-helper' ) );
			?>
		</div>
	</div>

	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'What the home page asks for', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Shows the families and styles found on the home page and the address that results with the values in the form above (also before you save).', 'baza-helper' ); ?></p>
		<div class="baza-helper-image-actions">
			<button type="button" class="bbc-button" id="baza-helper-gf-check"><?php esc_html_e( 'Check the home page', 'baza-helper' ); ?></button>
		</div>
		<div class="baza-helper-gf__result" id="baza-helper-gf-result" aria-live="polite"></div>
		<?php if ( $baza_helper_gf_warn ) : ?>
			<ul class="baza-helper-notes" id="baza-helper-gf-warnings">
				<?php foreach ( $baza_helper_gf_warn as $baza_helper_gf_w ) : ?>
					<li class="baza-helper-note baza-helper-note--warn"><span><strong><?php echo esc_html( 'all_removed' === $baza_helper_gf_w['code'] ? __( 'Left as it was: no style of any family would remain.', 'baza-helper' ) : ( 'none_allowed' === $baza_helper_gf_w['code'] ? __( 'Left as it was: none of its families is on the allowed list.', 'baza-helper' ) : __( 'Left as it was: the address could not be cut safely.', 'baza-helper' ) ) ); ?></strong> <code><?php echo esc_html( $baza_helper_gf_w['url'] ); ?></code></span></li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</div>
</div>
