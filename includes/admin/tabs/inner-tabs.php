<?php
/** Theme-owned settings navigation, adapted from BBC's tab structure. */
if ( ! defined( 'ABSPATH' ) ) {
	exit; }
?>
<div class="bbc-inner-tabs baza-helper-tabs">
	<div class="bbc-inner-tabs-side">
		<?php // The search field is part of the page itself, so it is there at once; theme-shell.js only wires it up. ?>
		<div class="baza-helper-search"><input type="search" name="baza-helper-find" autocomplete="off" spellcheck="false" data-lpignore="true" data-1p-ignore data-form-type="other" readonly placeholder="<?php esc_attr_e( 'Search settings…', 'baza-helper' ); ?>" aria-label="<?php esc_attr_e( 'Search settings…', 'baza-helper' ); ?>"><kbd aria-hidden="true"><?php echo wp_kses( baza_helper_ui_icon( 'slash', 12 ), baza_helper_allowed_html() ); ?></kbd></div>
		<?php // On a phone the long menu is one button with the current section; it opens the list (theme-shell.js). ?>
		<?php $baza_helper_nav_now = $baza_helper_inner_tabs[ $baza_helper_inner_active ] ?? array( 'title' => '' ); ?>
		<button type="button" class="baza-helper-nav-toggle" aria-expanded="false" aria-controls="baza-helper-nav-list">
			<?php echo wp_kses( baza_helper_tab_icon( (string) ( $baza_helper_nav_now['icon'] ?? $baza_helper_inner_active ) ), baza_helper_allowed_html() ); ?>
			<span class="baza-helper-nav-toggle-label"><?php echo esc_html( (string) $baza_helper_nav_now['title'] ); ?></span>
			<?php echo wp_kses( baza_helper_ui_icon( 'chevron-down', 16, 'baza-helper-nav-toggle-chevron' ), baza_helper_allowed_html() ); ?>
		</button>
		<div class="bbc-inner-tabs-nav" id="baza-helper-nav-list" data-usage-nonce="<?php echo esc_attr( wp_create_nonce( 'baza_helper_tab_open' ) ); ?>" role="tablist" aria-orientation="vertical" aria-label="<?php esc_attr_e( 'Theme settings sections', 'baza-helper' ); ?>">
			<?php
			$baza_helper_last_group = null;
			foreach ( $baza_helper_inner_tabs as $baza_helper_inner_key => $baza_helper_inner ) :
				$baza_helper_active = $baza_helper_inner_key === $baza_helper_inner_active;
				$baza_helper_group  = $baza_helper_inner['group'] ?? '';
				if ( $baza_helper_group !== $baza_helper_last_group && isset( $baza_helper_groups[ $baza_helper_group ] ) ) :
					$baza_helper_show_group = 'overview' !== $baza_helper_group; // The first group needs no heading: it is just the Dashboard.
					// A group is one block: its heading, then its items in a box of their own, so folding one never moves the others by a gap.
					if ( null !== $baza_helper_last_group ) {
						echo '</div></div>';
					}
					$baza_helper_last_group = $baza_helper_group;
					?>
					<div class="baza-helper-nav-group<?php echo $baza_helper_show_group ? '' : ' is-plain'; ?>" data-group="<?php echo esc_attr( $baza_helper_group ); ?>">
					<?php if ( $baza_helper_show_group ) : ?>
						<button type="button" class="baza-helper-inner-tabs-group" data-group="<?php echo esc_attr( $baza_helper_group ); ?>" aria-expanded="true"><?php echo wp_kses( baza_helper_ui_icon( 'chevron-down', 14, 'baza-helper-inner-tabs-chevron' ), baza_helper_allowed_html() ); ?><span class="baza-helper-inner-tabs-label"><?php echo esc_html( $baza_helper_groups[ $baza_helper_group ] ); ?></span><span class="baza-helper-inner-tabs-count" aria-hidden="true"></span></button>
					<?php endif; ?>
					<div class="baza-helper-nav-items">
				<?php endif; ?>
				<a href="<?php echo esc_url( add_query_arg( 'section', $baza_helper_inner_key ) ); ?>" class="bbc-inner-tab<?php echo $baza_helper_active ? ' is-active' : ''; ?>" role="tab" id="baza-helper-tab-<?php echo esc_attr( $baza_helper_inner_key ); ?>" aria-controls="baza-helper-panel-<?php echo esc_attr( $baza_helper_inner_key ); ?>" aria-selected="<?php echo $baza_helper_active ? 'true' : 'false'; ?>" tabindex="<?php echo $baza_helper_active ? '0' : '-1'; ?>" data-inner-tab="<?php echo esc_attr( $baza_helper_inner_key ); ?>" data-group="<?php echo esc_attr( $baza_helper_group ); ?>">
					<?php echo wp_kses( baza_helper_tab_icon( (string) ( $baza_helper_inner['icon'] ?? $baza_helper_inner_key ) ), baza_helper_allowed_html() ); ?>
					<span><?php echo esc_html( $baza_helper_inner['title'] ); ?></span>
				</a>
			<?php endforeach; ?>
			<?php echo null !== $baza_helper_last_group ? '</div></div>' : ''; ?>
		</div>
		<?php // The folds the visitor chose are put back here, before the first paint (theme-shell.js loads later and would show everything open for a moment). ?>
		<?php wp_print_inline_script_tag( '(function(){try{var list=JSON.parse(window.localStorage.getItem("bazaHelperNavFolded")||"[]"),nav=document.currentScript.previousElementSibling,wrap=nav&&nav.closest(".baza-helper-wrap");if(!Array.isArray(list)||!list.length||!nav)return;if(wrap)wrap.classList.add("is-restoring");list.forEach(function(group){var head=nav.querySelector(".baza-helper-inner-tabs-group[data-group=\""+group+"\"]");if(!head)return;var tabs=nav.querySelectorAll(".bbc-inner-tab[data-group=\""+group+"\"]");head.setAttribute("aria-expanded","false");var count=head.querySelector(".baza-helper-inner-tabs-count");if(count)count.textContent=tabs.length;tabs.forEach(function(tab){tab.classList.add("is-folded");});});}catch(error){}})();' ); ?>
		<p class="baza-helper-search-empty" role="status" hidden><?php esc_html_e( 'Nothing matches your search.', 'baza-helper' ); ?></p>
	</div>
	<?php // Shown by theme-shell.js while more of the menu is below the edge: a click moves it on. It is fixed to the window, placed over the bottom of the menu. ?>
	<button type="button" class="baza-helper-nav-more" hidden style="position:fixed" aria-label="<?php esc_attr_e( 'Show more of the menu', 'baza-helper' ); ?>"><?php echo wp_kses( baza_helper_ui_icon( 'chevron-down', 16, 'baza-helper-nav-more-icon' ), baza_helper_allowed_html() ); ?></button>
	<button type="button" class="baza-helper-nav-less" hidden style="position:fixed" aria-label="<?php esc_attr_e( 'Show the start of the menu', 'baza-helper' ); ?>"><?php echo wp_kses( baza_helper_ui_icon( 'chevron-up', 16, 'baza-helper-nav-less-icon' ), baza_helper_allowed_html() ); ?></button>
	<div class="bbc-inner-tabs-panels">
		<?php
		// The common Save bar is for the tabs that keep settings. These act at once (lists, scans, clean-ups, the Dashboard, the licence); their
		// panel is marked `data-no-save` and the bar is hidden there until something is unsaved (_admin-modern.scss). A locked Pro tool is marked too.
		$baza_helper_no_save = array( 'dashboard', 'license', 'activity', 'seo-import', 'search-replace', 'link-checker', 'content-review', 'search-insights', 'journey-analytics', 'child-theme', 'db-cleanup', 'antivirus', 'unused-images', 'diagnostics', 'backup', 'settings-porter' );
		foreach ( $baza_helper_inner_tabs as $baza_helper_inner_key => $baza_helper_inner ) : ?>
			<div class="bbc-inner-tab-content<?php echo $baza_helper_inner_key === $baza_helper_inner_active ? ' is-active' : ''; ?>" role="tabpanel" id="baza-helper-panel-<?php echo esc_attr( $baza_helper_inner_key ); ?>" aria-labelledby="baza-helper-tab-<?php echo esc_attr( $baza_helper_inner_key ); ?>" data-inner-tab="<?php echo esc_attr( $baza_helper_inner_key ); ?>"<?php echo in_array( $baza_helper_inner_key, $baza_helper_no_save, true ) || array( 'tab-pro-locked.php' ) === ( $baza_helper_inner['includes'] ?? array() ) ? ' data-no-save' : ''; ?>>
				<header class="baza-helper-panel-heading"><h2><?php echo esc_html( $baza_helper_inner['heading'] ?? $baza_helper_inner['title'] ); ?></h2></header>
				<div class="baza-helper-fields">
					<?php
					// One tab that fails must not take the whole page with it (the other tabs and the Save bar stay): its half-printed
					// output is dropped and the reason is shown in its place, so it can be reported instead of a blank screen.
					ob_start();
					try {
						if ( $baza_helper_inner_key === 'analytics' ) {
							\BazaHelper\Landing\Admin::page( true ); }
						if ( $baza_helper_inner_key === 'cookies' ) {
							\BazaHelper\Landing\Admin::page( true, array( 'cookies' ), 'cookies' ); }
						foreach ( $baza_helper_inner['includes'] as $baza_helper_inner_include ) {
							include __DIR__ . '/' . basename( $baza_helper_inner_include ); }
						// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The tab files escape their own output.
						echo ob_get_clean();
					} catch ( \Throwable $baza_helper_inner_error ) {
						ob_end_clean();
						?>
						<div class="notice notice-error inline"><p><?php echo esc_html( sprintf( /* translators: 1: the error message, 2: file and line. */ __( 'This tab could not be shown: %1$s (%2$s)', 'baza-helper' ), $baza_helper_inner_error->getMessage(), basename( $baza_helper_inner_error->getFile() ) . ':' . $baza_helper_inner_error->getLine() ) ); ?></p></div>
						<?php
					}
					?>
				</div>
			</div>
		<?php endforeach; ?>
	</div>
</div>
