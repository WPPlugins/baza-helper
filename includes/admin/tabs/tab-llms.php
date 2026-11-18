<?php
/**
 * llms.txt tab: the addresses, what is listed, what changed, the entries to edit, the owner's own links and a preview.
 *
 * @package BazaHelper
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use BazaHelper\Llms;

$baza_helper_ll      = Llms::settings();
$baza_helper_changes = Llms::changes();
$baza_helper_kinds   = array(
	'gone' => __( 'Gone: deleted, unpublished or made private', 'baza-helper' ),
	'url'  => __( 'Another address', 'baza-helper' ),
	'text' => __( 'Another title or excerpt', 'baza-helper' ),
	'new'  => __( 'New page, not in the list', 'baza-helper' ),
);
?>
<div class="baza-helper-landing-admin baza-helper-site-tools baza-helper-llms" data-site-tools-section="llms" data-site-tools-action="baza_helper_llms_save">
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'llms.txt and llms-full.txt', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Two plain text files for AI assistants: a short map of the site (a name, a summary, links with a line about each page) and the same pages with their full text. They are made from the content of the site, nothing is written to the disk, and you can edit every entry.', 'baza-helper' ); ?></p>
		<ul class="baza-helper-hs__how">
			<li><a href="<?php echo esc_url( Llms::url() ); ?>" target="_blank" rel="noopener"><?php echo esc_html( Llms::url() ); ?></a></li>
			<li><a href="<?php echo esc_url( Llms::url( true ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html( Llms::url( true ) ); ?></a></li>
		</ul>
		<div class="baza-helper-fields">
			<?php
			baza_helper_site_tool_field( 'baza_helper_llms', 'summary', __( 'Summary (one paragraph)', 'baza-helper' ), $baza_helper_ll['summary'], 'textarea', array(), __( 'One to three plain sentences: who the company is and what it makes, no advertising words. Shown under the name as a quote. Empty: the tagline of the site.', 'baza-helper' ) );
			baza_helper_site_tool_field( 'baza_helper_llms', 'menu', __( 'The pages of the main menu go first', 'baza-helper' ), $baza_helper_ll['menu'], 'checkbox' );
			baza_helper_site_tool_field( 'baza_helper_llms', 'per_type', __( 'How many entries of each type', 'baza-helper' ), $baza_helper_ll['per_type'], 'number' );
			baza_helper_site_tool_field( 'baza_helper_llms', 'exclude', __( 'Leave out these IDs', 'baza-helper' ), $baza_helper_ll['exclude'], 'text', array(), __( 'Post, page or product IDs separated by commas.', 'baza-helper' ) );
			baza_helper_site_tool_field( 'baza_helper_llms', 'skip', __( 'Leave out (rules)', 'baza-helper' ), $baza_helper_ll['skip'], 'textarea', array(), __( 'Pages that never go into llms.txt and llms-full.txt, whatever their type. One rule per line: an ID, a piece of the address (-vs-, alternative, /news/), cat:slug, tag:slug or term:taxonomy:slug. Comparisons with competitors are best left out here: write -vs- and alternative. Nothing is left out until you write a rule. The links you type by hand are not affected.', 'baza-helper' ) );
			baza_helper_site_tool_field( 'baza_helper_llms', 'post_limit', __( 'How many posts', 'baza-helper' ), $baza_helper_ll['post_limit'], 'number', array(), __( 'The newest posts only. 0: the number above.', 'baza-helper' ) );
			baza_helper_site_tool_field( 'baza_helper_llms', 'order', __( 'Section order', 'baza-helper' ), $baza_helper_ll['order'], 'textarea', array(), __( 'One section name per line, from the top. The names are the headings of the file (Products, Pricing, Quick facts, Services, Pages, Posts, Comparisons and guides ...); sections not named follow in their usual order. A heading of your own is made with a line ## Pricing in the extra links.', 'baza-helper' ) );
			?>
		</div>
		<h4><?php esc_html_e( 'Post types', 'baza-helper' ); ?></h4>
		<div class="baza-helper-order-list">
			<?php foreach ( Llms::post_types() as $baza_helper_slug => $baza_helper_object ) : ?>
				<div class="baza-helper-choice"><label class="baza-helper-choice__label"><input type="checkbox" name="baza_helper_llms[post_types][]" value="<?php echo esc_attr( (string) $baza_helper_slug ); ?>" <?php checked( in_array( $baza_helper_slug, (array) $baza_helper_ll['post_types'], true ) ); ?>><span><?php echo esc_html( $baza_helper_object->labels->name ); ?></span></label></div>
			<?php endforeach; ?>
		</div>
	</div>

	<?php if ( $baza_helper_changes ) : ?>
		<div class="baza-helper-ui-card" id="baza-helper-llms-changes">
			<h3><?php esc_html_e( 'The file needs fixing', 'baza-helper' ); ?></h3>
			<p class="description"><?php esc_html_e( 'Since the list was last accepted these pages changed. The file already shows the new state; accepting a change tells the tool you have seen it.', 'baza-helper' ); ?></p>
			<?php $baza_helper_short = static fn( string $url ): string => '' === $url ? '' : ( (string) wp_parse_url( $url, PHP_URL_PATH ) ?: $url ); ?>
			<ul class="baza-helper-llms-changes">
				<?php foreach ( $baza_helper_changes as $baza_helper_change ) : ?>
					<li>
						<strong class="baza-helper-llms-changes__title"><?php echo esc_html( $baza_helper_change['title'] ); ?></strong>
						<span class="baza-helper-llms-changes__kind"><?php echo esc_html( $baza_helper_kinds[ $baza_helper_change['kind'] ] ?? $baza_helper_change['kind'] ); ?></span>
						<code class="baza-helper-llms-changes__path" title="<?php echo esc_attr( trim( $baza_helper_change['old'] . ' → ' . $baza_helper_change['new'], ' →' ) ); ?>"><?php echo esc_html( trim( $baza_helper_short( $baza_helper_change['old'] ) . ( '' !== $baza_helper_change['old'] && '' !== $baza_helper_change['new'] ? ' → ' : '' ) . $baza_helper_short( $baza_helper_change['new'] ) ) ); ?></code>
						<button type="button" class="bbc-button" data-llms-fix="<?php echo esc_attr( (string) $baza_helper_change['id'] ); ?>"><?php esc_html_e( 'Accept', 'baza-helper' ); ?></button>
					</li>
				<?php endforeach; ?>
			</ul>
			<p><button type="button" class="bbc-button bbc-button-primary" data-llms-fix=""><?php esc_html_e( 'Accept all', 'baza-helper' ); ?></button></p>
		</div>
	<?php endif; ?>

	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Entries', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Change the title or the line of a page for the file (empty: the title of the page and its excerpt), or hide it. Save to apply.', 'baza-helper' ); ?></p>
		<table class="baza-helper-table baza-helper-sortable baza-helper-llms-table">
			<thead><tr><th><?php esc_html_e( 'Page', 'baza-helper' ); ?></th><th><?php esc_html_e( 'Section', 'baza-helper' ); ?></th><th data-nosort><?php esc_html_e( 'Title in the file', 'baza-helper' ); ?></th><th data-nosort><?php esc_html_e( 'Line about it', 'baza-helper' ); ?></th><th data-nosort><?php esc_html_e( 'Hide', 'baza-helper' ); ?></th></tr></thead>
			<tbody>
				<?php $baza_helper_auto = Llms::auto_entries( method_exists( '\BazaHelper\Translate\Content', 'default_language' ) && \BazaHelper\Translate\Content::is_multilingual() ? (string) \BazaHelper\Translate\Content::default_language() : '' ); ?>
				<?php if ( ! $baza_helper_auto ) : ?>
					<tr><td colspan="5"><?php esc_html_e( 'No pages to list yet. Pick at least one page type above (and a menu or a home page) and save: the pages appear here. On a multilingual site only pages in the default language are shown.', 'baza-helper' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $baza_helper_auto as $baza_helper_entry ) : ?>
					<?php $baza_helper_over = $baza_helper_ll['overrides'][ $baza_helper_entry['id'] ] ?? array(); ?>
					<tr>
						<td><a href="<?php echo esc_url( $baza_helper_entry['url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( wp_parse_url( $baza_helper_entry['url'], PHP_URL_PATH ) ?: $baza_helper_entry['url'] ); ?></a></td>
						<td><?php echo esc_html( $baza_helper_entry['section'] ); ?></td>
						<td><input type="text" aria-label="<?php /* translators: %s: address of a page. */ echo esc_attr( sprintf( __( 'Title for %s', 'baza-helper' ), (string) ( wp_parse_url( $baza_helper_entry['url'], PHP_URL_PATH ) ?: $baza_helper_entry['url'] ) ) ); ?>" name="baza_helper_llms[overrides][<?php echo esc_attr( (string) $baza_helper_entry['id'] ); ?>][title]" value="<?php echo esc_attr( (string) ( $baza_helper_over['title'] ?? '' ) ); ?>" placeholder="<?php echo esc_attr( $baza_helper_entry['title'] ); ?>"></td>
						<td><input type="text" aria-label="<?php /* translators: %s: address of a page. */ echo esc_attr( sprintf( __( 'Description for %s', 'baza-helper' ), (string) ( wp_parse_url( $baza_helper_entry['url'], PHP_URL_PATH ) ?: $baza_helper_entry['url'] ) ) ); ?>" name="baza_helper_llms[overrides][<?php echo esc_attr( (string) $baza_helper_entry['id'] ); ?>][desc]" value="<?php echo esc_attr( (string) ( $baza_helper_over['desc'] ?? '' ) ); ?>" placeholder="<?php echo esc_attr( $baza_helper_entry['desc'] ); ?>"></td>
						<td><input type="checkbox" aria-label="<?php /* translators: %s: address of a page. */ echo esc_attr( sprintf( __( 'Leave %s out', 'baza-helper' ), (string) ( wp_parse_url( $baza_helper_entry['url'], PHP_URL_PATH ) ?: $baza_helper_entry['url'] ) ) ); ?>" name="baza_helper_llms[overrides][<?php echo esc_attr( (string) $baza_helper_entry['id'] ); ?>][hide]" value="1" <?php checked( ! empty( $baza_helper_over['hide'] ) ); ?>></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>

	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Your own text and links', 'baza-helper' ); ?></h3>
		<div class="baza-helper-fields">
			<?php
			baza_helper_site_tool_field( 'baza_helper_llms', 'notes', __( 'Text under the summary', 'baza-helper' ), $baza_helper_ll['notes'], 'textarea', array(), __( 'Free text for assistants: how to quote the site, what it is not, contact rules.', 'baza-helper' ) );
			baza_helper_site_tool_field( 'baza_helper_llms', 'custom', __( 'Extra links', 'baza-helper' ), $baza_helper_ll['custom'], 'textarea', array(), __( 'One per line: Title | https://address | a line about it. A line ## Pricing starts a section of that name; the links under it belong there. Prices are not made up: write them in Quick facts or in the line about the page.', 'baza-helper' ) );
			?>
		</div>
	</div>

	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Guides, comparisons and quick facts', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Pages that must be in the file whatever the menu and the limits say. One per line: Title | /address/ | a line about the page. A page that is noindex, moved by a redirect, a "thank you" page or not found is left out by itself.', 'baza-helper' ); ?></p>
		<div class="baza-helper-fields">
			<?php
			baza_helper_site_tool_field( 'baza_helper_llms', 'guides', __( 'Comparisons and guides', 'baza-helper' ), $baza_helper_ll['guides'], 'textarea', array(), __( 'Shown as the section "Comparisons and guides". Example: Best booking plugins | /best-wordpress-booking-plugins/ | Ten plugins compared', 'baza-helper' ) );
			baza_helper_site_tool_field( 'baza_helper_llms', 'geo', __( 'GEO and AI search', 'baza-helper' ), $baza_helper_ll['geo'], 'textarea', array(), __( 'Shown as the section "GEO and AI search". The same line format.', 'baza-helper' ) );
			baza_helper_site_tool_field( 'baza_helper_llms', 'facts', __( 'Quick facts', 'baza-helper' ), $baza_helper_ll['facts'], 'textarea', array(), __( 'One fact per line: the company, the exact names of the products, who it is for, the price and the date it was checked, where to download, the languages. Shown as the section "Quick facts".', 'baza-helper' ) );
			baza_helper_site_tool_field( 'baza_helper_llms', 'static', __( 'Write real files llms.txt and llms-full.txt', 'baza-helper' ), $baza_helper_ll['static'], 'checkbox' );
			?>
		</div>
		<?php $baza_helper_files = Llms::file_state(); ?>
		<p class="description">
			<?php
			if ( in_array( 'other', $baza_helper_files, true ) ) {
				esc_html_e( 'A file made by hand already lies in the site folder; the web server hands it out and this tool leaves it alone.', 'baza-helper' );
			} elseif ( $baza_helper_ll['static'] ) {
				esc_html_e( 'The files are written into the site folder when you save this tool and after a page or the menu changes, so the web server hands them out as text/plain without PHP. A server or a CDN may keep the old file for a long time (nginx often sets a year for .txt): after a change purge the cache of the CDN.', 'baza-helper' );
				$baza_helper_wrote = Llms::last_write();
				if ( $baza_helper_wrote['time'] ) {
					echo ' ';
					/* translators: %s: date and time. */
					echo esc_html( sprintf( $baza_helper_wrote['ok'] ? __( 'Written: %s.', 'baza-helper' ) : __( 'The last write failed (%s): check that the site folder is writable.', 'baza-helper' ), wp_date( 'Y-m-d H:i', $baza_helper_wrote['time'] ) ) );
				}
			} else {
				esc_html_e( 'Without real files the answer comes from WordPress: the text is made once, kept, sent with ETag and a one-hour cache header, and made again only when a page or this list changes. Turn this on to skip PHP entirely.', 'baza-helper' );
			}
			?>
		</p>
	</div>

	<?php baza_helper_accordion_start( __( 'Preview of llms.txt', 'baza-helper' ) ); ?>
	<pre class="baza-helper-cr-code"><?php echo esc_html( Llms::text() ); ?></pre>
	<?php baza_helper_accordion_end(); ?>
</div>
