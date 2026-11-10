<?php
/**
 * The place of a Pro tool in a build without it: one shared template with what the tool does, a real screenshot, the way to the plans, to the
 * product page and to the documentation. Used for Content Review, Search Insights and Journey analytics; a tool that is unlocked never gets it.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class ProTeaser {

	/** Where the product pages and the documentation live (the owner changes them in one place, or with the filter). */
	private const DOCS = 'https://bazadevelopers.com/docs/baza-helper/';

	/**
	 * The tools shown with the template: tab key => English feature name of the licence, title, lead, points, product page and tab icon.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function items(): array {
		$items = array(
			'content-review'    => array(
				'feature' => 'Content Review',
				'title'   => __( 'Content Review', 'baza-helper' ),
				'lead'    => __( 'Ask an assistant to change your articles, products and pages, or let it scan the whole site. You see every change side by side and approve it before anything is published.', 'baza-helper' ),
				'points'  => array(
					__( 'Side-by-side review of every change, with one-click undo', 'baza-helper' ),
					__( 'Scan reports for missing descriptions, images and broken blocks', 'baza-helper' ),
					__( 'Works with your AI assistant and every language of your site', 'baza-helper' ),
					__( 'A journal of what changed, when and by whom', 'baza-helper' ),
				),
				'page'    => 'https://bazadevelopers.com/ai-content-management/',
				'icon'    => 'content-review',
				'docs'    => 'https://bazadevelopers.com/docs/baza-helper/content-review-step-by-step-guide/',
			),
			'search-insights'   => array(
				'feature' => 'Search Insights',
				'title'   => __( 'Search Insights', 'baza-helper' ),
				'lead'    => __( 'Connect Google Search Console once and keep the data in your own database. Ask what is going on: which pages lose clicks, which queries compete, which pages are close to page one.', 'baza-helper' ),
				'points'  => array(
					__( 'Pages that lose clicks and queries that compete with each other', 'baza-helper' ),
					__( 'Pages close to the first page of Google, with what to improve', 'baza-helper' ),
					__( 'IndexNow: tell search engines about a changed page at once', 'baza-helper' ),
					__( 'Charts in the admin bar and on your Dashboard', 'baza-helper' ),
				),
				'page'    => 'https://bazadevelopers.com/search-insights/',
				'icon'    => 'search-insights',
				'docs'    => 'https://bazadevelopers.com/docs/baza-helper/search-insights-setup-step-by-step/',
			),
			'list-columns'      => array(
				'feature' => 'List columns',
				'title'   => __( 'List columns', 'baza-helper' ),
				'lead'    => __( 'Make the lists of your posts, pages, products and users show what matters to you, and change the values without opening each item.', 'baza-helper' ),
				'points'  => array(
					__( 'Columns for posts, pages, products, terms and users', 'baza-helper' ),
					__( 'A custom field, picture, gallery, featured image, terms or status in a column', 'baza-helper' ),
					__( 'Edit the values right in the table', 'baza-helper' ),
					__( 'Choose who sees each column and where it stands', 'baza-helper' ),
				),
				'page'    => 'https://bazadevelopers.com/products/baza-helper/',
				'icon'    => 'list-columns',
				'docs'    => 'https://bazadevelopers.com/docs/baza-helper/list-columns-for-wordpress-edit-content-from-admin-lists/',
			),
			'smtp'              => array(
				'feature' => 'Email SMTP',
				'title'   => __( 'Email (SMTP)', 'baza-helper' ),
				'lead'    => __( 'Send every email of your site through your own mail account, so form entries, orders and password resets reach the inbox and not the spam folder.', 'baza-helper' ),
				'points'  => array(
					__( 'Any provider: host, port, encryption and login', 'baza-helper' ),
					__( 'A test message and a log of what was sent', 'baza-helper' ),
					__( 'One sender name and address for the whole site', 'baza-helper' ),
					__( 'The password is stored encrypted', 'baza-helper' ),
				),
				'page'    => 'https://bazadevelopers.com/products/baza-helper/',
				'icon'    => 'smtp',
				'docs'    => 'https://bazadevelopers.com/docs/baza-helper/email-smtp-send-site-email-through-your-own-mail-server/',
			),
			'internal-links'    => array(
				'feature' => 'Internal links',
				'title'   => __( 'Internal links', 'baza-helper' ),
				'lead'    => __( 'Find the pages that nobody links to and add useful links between your articles, with every change shown before it is saved.', 'baza-helper' ),
				'points'  => array(
					__( 'Orphan pages and pages with too few links', 'baza-helper' ),
					__( 'Suggestions of pages to link to, with the anchor text', 'baza-helper' ),
					__( 'Review and undo each change', 'baza-helper' ),
					__( 'Works with every language of your site', 'baza-helper' ),
				),
				'page'    => 'https://bazadevelopers.com/products/baza-helper/',
				'icon'    => 'internal-links',
				'docs'    => 'https://bazadevelopers.com/docs/baza-helper/internal-links/',
			),
			'unused-images'     => array(
				'feature' => 'Unused Images',
				'title'   => __( 'Unused images', 'baza-helper' ),
				'lead'    => __( 'Find pictures in the media library that no page, product, widget or setting uses, check them and free the disk space.', 'baza-helper' ),
				'points'  => array(
					__( 'A scan that looks at content, builders, widgets and options', 'baza-helper' ),
					__( 'Size of every file and the total you can free', 'baza-helper' ),
					__( 'Move to trash first, delete for good only when you decide', 'baza-helper' ),
					__( 'Nothing is deleted without your confirmation', 'baza-helper' ),
				),
				'page'    => 'https://bazadevelopers.com/products/baza-helper/',
				'icon'    => 'unused-images',
				'docs'    => 'https://bazadevelopers.com/docs/baza-helper/unused-images-find-and-delete-pictures-nothing-uses/',
			),
			'antivirus'         => array(
				'feature' => 'Antivirus',
				'title'   => __( 'Antivirus', 'baza-helper' ),
				'lead'    => __( 'Find malware before your visitors and search engines do: files, database and the official WordPress code, checked against rules that update every day.', 'baza-helper' ),
				'points'  => array(
					__( 'Scheduled and manual scans of files and the database', 'baza-helper' ),
					__( 'Rules and known malware list synced from the Baza Developers server', 'baza-helper' ),
					__( 'Uploads checked before they are kept, changed files checked every five minutes', 'baza-helper' ),
					__( 'Quarantine with restore, and the official file brought back in one click', 'baza-helper' ),
				),
				'page'    => 'https://bazadevelopers.com/products/baza-helper/',
				'icon'    => 'antivirus',
				'docs'    => 'https://bazadevelopers.com/docs/baza-helper/antivirus-scan-your-site-read-the-findings-and-restore-files/',
			),
			'custom-code'       => array(
				'feature' => 'Custom CSS & JavaScript',
				'title'   => __( 'Custom CSS & JavaScript', 'baza-helper' ),
				'lead'    => __( 'Add your own CSS, JavaScript and HTML snippets without touching the theme, and choose exactly where and for whom each one runs.', 'baza-helper' ),
				'points'  => array(
					__( 'A code editor with highlighting for CSS, JavaScript and HTML', 'baza-helper' ),
					__( 'Place a snippet in the head or the footer of the site', 'baza-helper' ),
					__( 'Run it only on chosen pages, post types or audiences', 'baza-helper' ),
					__( 'Switch any snippet on and off with one click', 'baza-helper' ),
				),
				'page'    => 'https://bazadevelopers.com/products/baza-helper/',
				'icon'    => 'custom-code',
				'docs'    => 'https://bazadevelopers.com/docs/baza-helper/custom-css-and-javascript-snippets/',
			),
			'git-update'        => array(
				'feature' => 'Git Updates',
				'title'   => __( 'Git updates', 'baza-helper' ),
				'lead'    => __( 'Keep a theme or a plugin in step with its Git repository: see what changed and update the site from the admin, without FTP.', 'baza-helper' ),
				'points'  => array(
					__( 'Connect a GitHub or GitLab repository, public or private', 'baza-helper' ),
					__( 'See the new commits before you update', 'baza-helper' ),
					__( 'Update the site in one click and roll back if needed', 'baza-helper' ),
					__( 'The access token is stored encrypted', 'baza-helper' ),
				),
				'page'    => 'https://bazadevelopers.com/products/baza-helper/',
				'icon'    => 'git-update',
				'docs'    => 'https://bazadevelopers.com/docs/baza-helper/git-updates-keep-a-theme-in-sync-with-a-repository/',
			),
			'db-cleanup'        => array(
				'feature' => 'Database Cleanup',
				'title'   => __( 'Database cleanup', 'baza-helper' ),
				'lead'    => __( 'Remove revisions, expired transients, spam and leftovers of deleted plugins, and see how much space the database takes.', 'baza-helper' ),
				'points'  => array(
					__( 'Revisions, auto-drafts, trashed items and transients', 'baza-helper' ),
					__( 'The size of every table and of the whole database', 'baza-helper' ),
					__( 'A preview of what will be removed', 'baza-helper' ),
					__( 'Optional scheduled cleanup', 'baza-helper' ),
				),
				'page'    => 'https://bazadevelopers.com/products/baza-helper/',
				'icon'    => 'db-cleanup',
				'docs'    => 'https://bazadevelopers.com/docs/baza-helper/database-cleanup-remove-revisions-drafts-and-expired-data/',
			),
			'journey-analytics' => array(
				'feature' => 'Journey analytics',
				'title'   => __( 'Journey analytics', 'baza-helper' ),
				'lead'    => __( 'See the path behind every form entry: the pages visited, the clicks, the scroll depth and the time on the site, collected only after analytics consent.', 'baza-helper' ),
				'points'  => array(
					__( 'Every lead arrives with the path that led to it', 'baza-helper' ),
					__( 'Entries per day, visit length, top pages and sources', 'baza-helper' ),
					__( 'Funnels built from your own pages and goals', 'baza-helper' ),
					__( 'A live bar in the admin bar for the current visit', 'baza-helper' ),
				),
				'page'    => 'https://bazadevelopers.com/journey-analytics/',
				'icon'    => 'entries',
				'docs'    => 'https://bazadevelopers.com/docs/baza-helper/journey-analytics/',
			),
		);
		return (array) apply_filters( 'baza_helper_pro_teasers', $items );
	}

	/** Whether this tool's teaser is due: the tool is not unlocked here. */
	public static function due( string $key ): bool {
		$items = self::items();
		return isset( $items[ $key ] ) && ! License::can( (string) $items[ $key ]['feature'] );
	}

	/** The teaser of one tool. */
	public static function render( string $key ): void {
		$items = self::items();
		if ( ! isset( $items[ $key ] ) ) {
			return;
		}
		$item  = $items[ $key ];
		$shot  = BAZA_HELPER_URL . 'assets/images/pro/' . $key . '.webp';
		$has   = is_readable( BAZA_HELPER_DIR . 'assets/images/pro/' . $key . '.webp' );
		$docs  = (string) apply_filters( 'baza_helper_docs_url', ! empty( $item['docs'] ) ? (string) $item['docs'] : self::DOCS, $key );
		$plans = BAZA_HELPER_PRICING_URL;
		?>
		<div class="baza-helper-landing-admin baza-helper-site-tools baza-helper-teaser">
			<section class="baza-helper-teaser-hero">
				<a class="baza-helper-teaser-docs" href="<?php echo esc_url( $docs ); ?>" target="_blank" rel="noopener"><?php echo wp_kses( baza_helper_ui_icon( 'book', 16, 'baza-helper-teaser-docs-icon' ), baza_helper_allowed_html() ); ?><span><?php esc_html_e( 'Documentation', 'baza-helper' ); ?></span></a>
				<div class="baza-helper-teaser-copy">
					<p class="baza-helper-teaser-kicker"><span class="baza-helper-badge is-pro"><?php esc_html_e( 'Pro', 'baza-helper' ); ?></span><span><?php esc_html_e( 'Included in Baza Helper Pro', 'baza-helper' ); ?></span></p>
					<h2><?php echo esc_html( (string) $item['title'] ); ?></h2>
					<p class="baza-helper-teaser-lead"><?php echo esc_html( (string) $item['lead'] ); ?></p>
					<ul class="baza-helper-teaser-points">
						<?php foreach ( (array) $item['points'] as $point ) : ?>
							<li><?php echo wp_kses( baza_helper_ui_icon( 'check', 16, 'baza-helper-teaser-check' ), baza_helper_allowed_html() ); ?><span><?php echo esc_html( (string) $point ); ?></span></li>
						<?php endforeach; ?>
					</ul>
					<div class="baza-helper-teaser-actions">
						<a class="bbc-button bbc-button-primary baza-helper-getpro" href="<?php echo esc_url( $plans ); ?>" target="_blank" rel="noopener"><span><?php esc_html_e( 'Get Pro', 'baza-helper' ); ?></span></a>
						<a class="bbc-button" href="<?php echo esc_url( (string) $item['page'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Learn more', 'baza-helper' ); ?></a>
					</div>
				</div>
				<?php if ( $has ) : ?>
				<button type="button" class="baza-helper-teaser-shot" data-lightbox="<?php echo esc_url( $shot ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: tool name. */ __( '%s in Baza Helper Pro', 'baza-helper' ), (string) $item['title'] ) ); ?>">
					<img src="<?php echo esc_url( $shot ); ?>" width="1440" height="900" loading="lazy" alt="<?php echo esc_attr( sprintf( /* translators: %s: tool name. */ __( '%s in Baza Helper Pro', 'baza-helper' ), (string) $item['title'] ) ); ?>">
				</button>
				<?php endif; ?>
			</section>
			<section class="baza-helper-teaser-more">
				<h3><?php esc_html_e( 'Also in Pro', 'baza-helper' ); ?></h3>
				<p class="description"><?php esc_html_e( 'More tools and options that come with Baza Helper Pro.', 'baza-helper' ); ?></p>
				<div class="baza-helper-dash-grid">
					<?php foreach ( self::others( $key ) as $other ) : ?>
						<article class="baza-helper-mod" data-module="<?php echo esc_attr( $other['key'] ); ?>">
							<div class="baza-helper-mod-head">
								<span class="baza-helper-mod-icon"><?php echo wp_kses( baza_helper_tab_icon( $other['icon'] ), baza_helper_allowed_html() ); ?></span>
								<div class="baza-helper-mod-title"><h3><?php echo esc_html( $other['title'] ); ?></h3></div>
								<span class="baza-helper-badge is-pro"><?php esc_html_e( 'Pro', 'baza-helper' ); ?></span>
							</div>
							<p class="baza-helper-mod-text"><?php echo esc_html( $other['text'] ); ?></p>
							<ul class="baza-helper-mod-meta"><li><?php esc_html_e( 'Part of Pro', 'baza-helper' ); ?></li></ul>
							<a class="baza-helper-mod-link" href="<?php echo esc_url( $other['url'] ); ?>"<?php echo $other['external'] ? ' target="_blank" rel="noopener"' : ''; ?>><?php echo esc_html( $other['label'] ); ?></a>
						</article>
					<?php endforeach; ?>
				</div>
			</section>
		</div>
		<?php
	}

	/**
	 * Everything else the licence adds, as cards: the Pro tools (their own tab, which holds the note or the teaser) and the Pro options inside other
	 * tools (the way to the plans). Same names and texts as the Dashboard cards.
	 *
	 * @return array<int,array{key:string,icon:string,title:string,text:string,url:string,label:string,external:bool}>
	 */
	private static function others( string $current ): array {
		$out   = array();
		$items = self::items();
		foreach ( Modules::all() as $tool_key => $tool ) {
			if ( (string) $tool_key === $current || empty( $tool['pro'] ) ) {
				continue;
			}
			$out[ $tool_key ] = array(
				'key'      => (string) $tool_key,
				'icon'     => (string) ( $items[ $tool_key ]['icon'] ?? $tool_key ),
				'title'    => (string) $tool['title'],
				'text'     => (string) $tool['text'],
				'url'      => add_query_arg( 'section', $tool_key, admin_url( 'admin.php?page=baza-helper' ) ),
				'label'    => __( 'Open', 'baza-helper' ),
				'external' => false,
			);
		}
		foreach ( Modules::pro_options() as $option_key => $option ) {
			if ( (string) $option_key === $current ) {
				continue;
			}
			$out[ $option_key ] = array(
				'key'      => (string) $option_key,
				'icon'     => (string) $option['icon'],
				'title'    => (string) $option['title'],
				'text'     => (string) $option['text'],
				'url'      => isset( $items[ $option_key ] ) ? add_query_arg( 'section', $option_key, admin_url( 'admin.php?page=baza-helper' ) ) : BAZA_HELPER_PRICING_URL,
				'label'    => isset( $items[ $option_key ] ) ? __( 'Open', 'baza-helper' ) : __( 'Get Pro', 'baza-helper' ),
				'external' => ! isset( $items[ $option_key ] ),
			);
		}
		if ( isset( $items['journey-analytics'] ) && 'journey-analytics' !== $current && ! isset( $out['journey-analytics'] ) ) {
			$out['journey-analytics'] = array(
				'key'      => 'journey-analytics',
				'icon'     => (string) $items['journey-analytics']['icon'],
				'title'    => (string) $items['journey-analytics']['title'],
				'text'     => (string) $items['journey-analytics']['lead'],
				'url'      => add_query_arg( 'section', 'journey-analytics', admin_url( 'admin.php?page=baza-helper' ) ),
				'label'    => __( 'Open', 'baza-helper' ),
				'external' => false,
			);
		}
		return array_values( $out );
	}

	/** The button of the sidebar: shown to everyone who has no Pro licence. */
	public static function button( string $class = '' ): string {
		return '<a class="bbc-button bbc-button-primary baza-helper-getpro' . ( '' !== $class ? ' ' . esc_attr( $class ) : '' ) . '" href="' . esc_url( BAZA_HELPER_PRICING_URL ) . '" target="_blank" rel="noopener"><span>' . esc_html__( 'Get Pro', 'baza-helper' ) . '</span></a>';
	}
}
