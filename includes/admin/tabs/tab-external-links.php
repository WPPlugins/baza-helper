<?php
/**
 * External links tab: what a link that leaves the site gets, the lists of domains, and a scan of what the site links to.
 *
 * @package BazaHelper
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use BazaHelper\ExternalLinks;

$baza_helper_el = ExternalLinks::settings();
?>
<div class="baza-helper-landing-admin baza-helper-site-tools baza-helper-extlinks" data-site-tools-section="external-links" data-site-tools-action="baza_helper_extlinks_save">
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'What an external link gets', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'The links in your content are changed when the page is built; the posts themselves are never rewritten, so a new rule works on every page at once and turning the tool off brings the old links back. A link can be left alone with the attribute data-baza-links="keep" or the class no-external-links.', 'baza-helper' ); ?></p>
		<div class="baza-helper-fields">
			<?php
			baza_helper_site_tool_field( 'baza_helper_external_links', 'new_tab', __( 'Open external links in a new tab', 'baza-helper' ), $baza_helper_el['new_tab'], 'checkbox', array(), __( 'Such a link always gets rel="noopener", so the page it opens cannot reach this one.', 'baza-helper' ) );
			baza_helper_site_tool_field( 'baza_helper_external_links', 'noreferrer', __( 'Do not tell the other site where the visitor came from', 'baza-helper' ), $baza_helper_el['noreferrer'], 'checkbox', array(), __( 'Adds noreferrer to the links that open in a new tab. The other site then sees the visit as direct traffic, which hides it from its analytics.', 'baza-helper' ) );
			baza_helper_site_tool_field(
				'baza_helper_external_links',
				'rel_mode',
				__( 'Search engines and external links', 'baza-helper' ),
				$baza_helper_el['rel_mode'],
				'select',
				array(
					'none'     => __( 'Leave as written', 'baza-helper' ),
					'unlisted' => __( 'Nofollow, except the trusted sites', 'baza-helper' ),
					'all'      => __( 'Nofollow every external link', 'baza-helper' ),
				),
				__( 'Nofollow asks search engines not to pass the page\'s weight on. "Except the trusted sites" is the usual choice: a link to a source you vouch for keeps its value.', 'baza-helper' )
			);
			baza_helper_site_tool_field( 'baza_helper_external_links', 'detect_aff', __( 'Mark affiliate links by their address', 'baza-helper' ), $baza_helper_el['detect_aff'], 'checkbox', array(), __( 'A link with an affiliate or referral parameter (tag=, aff=, ref_id=), a short link of a known network (amzn.to) or a path such as /go/ or /out/ gets rel="sponsored nofollow", as search engines ask for paid links.', 'baza-helper' ) );
			baza_helper_site_tool_field( 'baza_helper_external_links', 'mark', __( 'Add the class external-link', 'baza-helper' ), $baza_helper_el['mark'], 'checkbox', array(), __( 'For your own styling, for example an icon after the link.', 'baza-helper' ) );
			baza_helper_site_tool_field( 'baza_helper_external_links', 'in_content', __( 'In the text of posts and pages', 'baza-helper' ), $baza_helper_el['in_content'], 'checkbox' );
			baza_helper_site_tool_field( 'baza_helper_external_links', 'in_widgets', __( 'In text and block widgets', 'baza-helper' ), $baza_helper_el['in_widgets'], 'checkbox' );
			baza_helper_site_tool_field( 'baza_helper_external_links', 'in_menus', __( 'In menus', 'baza-helper' ), $baza_helper_el['in_menus'], 'checkbox' );
			?>
		</div>
	</div>
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Lists of domains', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'One domain per line. A domain also covers its subdomains; a leading dot (.gov.ua) covers a whole zone. www is ignored.', 'baza-helper' ); ?></p>
		<div class="baza-helper-fields">
			<?php
			baza_helper_site_tool_field( 'baza_helper_external_links', 'own', __( 'Our own sites', 'baza-helper' ), $baza_helper_el['own'], 'textarea', array(), __( 'Other addresses of this site or your other sites. Links to them count as internal and are never changed.', 'baza-helper' ) );
			baza_helper_site_tool_field( 'baza_helper_external_links', 'trusted', __( 'Trusted sites', 'baza-helper' ), $baza_helper_el['trusted'], 'textarea', array(), __( 'Sources and partners you vouch for. They keep their value when nofollow is on.', 'baza-helper' ) );
			baza_helper_site_tool_field( 'baza_helper_external_links', 'sponsored', __( 'Paid and affiliate sites', 'baza-helper' ), $baza_helper_el['sponsored'], 'textarea', array(), __( 'Links to them get rel="sponsored nofollow".', 'baza-helper' ) );
			baza_helper_site_tool_field( 'baza_helper_external_links', 'skip', __( 'Never touch', 'baza-helper' ), $baza_helper_el['skip'], 'textarea', array(), __( 'Links to these domains stay exactly as written.', 'baza-helper' ) );
			?>
		</div>
	</div>
	<div class="baza-helper-ui-card" id="baza-helper-extlinks-scan" data-extlinks-scan>
		<h3><?php esc_html_e( 'What your site links to', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'The latest 400 posts and pages are read and the domains they link to are counted. Put each one where it belongs with one click: the choice is saved at once.', 'baza-helper' ); ?></p>
		<div class="baza-helper-button-row">
			<button type="button" class="bbc-button" data-extlinks-run><?php esc_html_e( 'Scan the content', 'baza-helper' ); ?></button>
		</div>
		<div class="baza-helper-extlinks-table" data-extlinks-table></div>
	</div>
</div>
