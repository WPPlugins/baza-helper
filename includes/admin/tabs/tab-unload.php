<?php
/**
 * Scripts and styles tab: leave out files a page does not need, for any theme, plugin or builder.
 *
 * @package BazaHelper
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use BazaHelper\ElementorKit\Unloader;

$baza_helper_unload_text = Unloader::text();
?>
<div class="baza-helper-landing-admin baza-helper-site-tools baza-helper-el" data-site-tools-section="unload" data-site-tools-action="baza_helper_unload_save">
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Scripts and styles left out', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Themes, plugins and builders often load their files on every page. Scan the home page, then tick what the page does not need: a tick adds a rule for the place chosen in the form below. Always check the page afterwards: a script that looks unused may run a popup, a form or a menu.', 'baza-helper' ); ?></p>
		<div class="baza-helper-el__toolbar">
			<button type="button" class="bbc-button" id="baza-helper-el-scan"><?php esc_html_e( 'Scan the home page', 'baza-helper' ); ?></button>
			<button type="button" class="bbc-button bbc-button-primary" id="baza-helper-el-scan-all"><?php esc_html_e( 'Scan the whole site', 'baza-helper' ); ?></button>
		</div>
		<div class="baza-helper-el__scan" id="baza-helper-el-result" aria-live="polite"></div>
		<div class="baza-helper-el__rulebox">
			<h4><?php esc_html_e( 'Rules', 'baza-helper' ); ?></h4>
			<p class="description"><?php esc_html_e( 'The same file can be left out in several places: add one rule for each. Nothing is changed in the admin, in previews or in the Elementor editor; on the site itself the rules apply to everyone, including you while logged in, so you can check the result. jQuery is never removed.', 'baza-helper' ); ?></p>
			<div class="baza-helper-el__rulelist" id="baza-helper-el-rulelist" aria-live="polite"></div>
			<div class="baza-helper-el__add">
				<label><span><?php esc_html_e( 'File handle', 'baza-helper' ); ?></span>
					<input type="text" id="baza-helper-el-newhandle" list="baza-helper-el-handles" placeholder="wp-embed" autocomplete="off" spellcheck="false"></label>
				<datalist id="baza-helper-el-handles"></datalist>
				<label><span><?php esc_html_e( 'Where', 'baza-helper' ); ?></span>
					<select id="baza-helper-el-newscope">
						<option value=""><?php esc_html_e( 'the whole site', 'baza-helper' ); ?></option>
						<option value="front"><?php esc_html_e( 'the home page only', 'baza-helper' ); ?></option>
						<option value="path"><?php esc_html_e( 'a page or section...', 'baza-helper' ); ?></option>
					</select></label>
				<label class="baza-helper-el__addpath" hidden><span><?php esc_html_e( 'Address starting with', 'baza-helper' ); ?></span>
					<input type="text" id="baza-helper-el-newpath" placeholder="/blog/" autocomplete="off" spellcheck="false"></label>
				<button type="button" class="bbc-button bbc-button-primary" id="baza-helper-el-addrule"><?php esc_html_e( 'Add the rule', 'baza-helper' ); ?></button>
			</div>
		</div>
		<?php baza_helper_accordion_start( __( 'Edit the rules as text', 'baza-helper' ) ); ?>
		<div class="baza-helper-fields baza-helper-el__rules">
			<?php baza_helper_site_tool_field( 'baza_helper_unload', 'rules', __( 'Rules', 'baza-helper' ), $baza_helper_unload_text, 'textarea', array(), __( 'One WordPress handle per line. Add <code>@front</code> for the home page only, or <code>@/blog/</code> for addresses starting with that path. jQuery is never removed. Nothing is changed in the admin, in previews or in the Elementor editor; on the site itself the rules apply to everyone, including you while logged in, so you can check the result.', 'baza-helper' ) ); ?>
		</div>
		<?php baza_helper_accordion_end(); ?>
	</div>
</div>
