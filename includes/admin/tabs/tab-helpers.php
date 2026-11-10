<?php
/**
 * Helpers tab: the small tools that show on the site for an administrator, one checkbox each.
 *
 * @package BazaHelper
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use BazaHelper\Helpers;

$baza_helper_hl_set = Helpers::settings();
?>
<div class="baza-helper-landing-admin baza-helper-site-tools" data-site-tools-section="helpers" data-site-tools-action="baza_helper_helpers_save">
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Helpers', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Small tools that make daily work easier: buttons on the pages of your site that only you see while signed in as an administrator, and extras of the admin lists. Visitors never see them and they add nothing to the page for them. Tick a helper to switch it on, untick it to switch it off; switch the whole group off on the Dashboard.', 'baza-helper' ); ?></p>
		<div class="baza-helper-fields">
			<?php foreach ( Helpers::all() as $baza_helper_hl_id => $baza_helper_hl ) : ?>
				<?php if ( empty( $baza_helper_hl['available'] ) ) : ?>
					<?php continue; ?>
				<?php endif; ?>
				<?php baza_helper_site_tool_field( 'baza_helper_helpers', $baza_helper_hl_id, $baza_helper_hl['title'], (bool) ( $baza_helper_hl_set[ $baza_helper_hl_id ] ?? 1 ), 'checkbox', array(), $baza_helper_hl['text'] ); ?>
			<?php endforeach; ?>
		</div>
	</div>
</div>
