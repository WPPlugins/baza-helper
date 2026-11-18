<?php
/**
 * The tips of the Tips panel (and the daily note): the texts and where each one leads. The order is the order they are told in: a new one
 * every day, so it mixes the topics and puts a Pro tool among the free ones every few days. A tip is: category, title, text (what it gives
 * the site and one thing to try), the tab it opens (`section`) or another admin screen (`page`), and whether it is about a Pro tool (`pro`).
 * `module` is the tool whose switch hides the tip when it is turned off (default: the section).
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class TipsData {

	/** @return array<string,string> category => label. */
	public static function categories(): array {
		return array(
			'speed'    => __( 'Speed', 'baza-helper' ),
			'seo'      => __( 'SEO', 'baza-helper' ),
			'content'  => __( 'Content and AI', 'baza-helper' ),
			'insights' => __( 'Analytics', 'baza-helper' ),
			'safety'   => __( 'Safety', 'baza-helper' ),
			'workflow' => __( 'Workflow', 'baza-helper' ),
		);
	}

	/**
	 * @return array<string,array{cat:string,title:string,text:string,section?:string,page?:string,cta?:string,pro:bool,module?:string}>
	 */
	public static function all(): array {
		return array(
			'webp'         => array(
				'cat'     => 'speed',
				'title'   => __( 'Lighter pictures, faster pages', 'baza-helper' ),
				'text'    => __( 'Every kilobyte you save is time you give your visitors. Turn the image manager on once: new uploads get a WebP copy in the background, and the pages switch to it by themselves. Your originals stay untouched.', 'baza-helper' ),
				'section' => 'image-formats',
				'cta'     => __( 'Open Images', 'baza-helper' ),
				'pro'     => false,
			),
			'content'      => array(
				'cat'     => 'content',
				'title'   => __( 'Let your AI assistant do the content work, and you decide', 'baza-helper' ),
				'text'    => __( 'Content Review lets an assistant such as Claude, ChatGPT or Gemini hand in proposals for your articles, products and pages. You read each change side by side and press Apply; every applied change can be rolled back.', 'baza-helper' ),
				'section' => 'content-review',
				'cta'     => __( 'See Content Review', 'baza-helper' ),
				'pro'     => true,
			),
			'links'        => array(
				'cat'     => 'seo',
				'title'   => __( 'Fix broken links before your visitors find them', 'baza-helper' ),
				'text'    => __( 'A dead link costs trust and rankings. The link checker walks through your content, lists every broken link and the ones that point to the wrong language, and lets you fix them from one screen.', 'baza-helper' ),
				'section' => 'link-checker',
				'cta'     => __( 'Open the link checker', 'baza-helper' ),
				'pro'     => false,
			),
			'backup'       => array(
				'cat'     => 'safety',
				'title'   => __( 'Make a backup before you change anything', 'baza-helper' ),
				'text'    => __( 'Five minutes today saves a weekend later. Export your site settings and content in one file, and restore or move them to another site when you need to.', 'baza-helper' ),
				'section' => 'backup',
				'cta'     => __( 'Open Backup', 'baza-helper' ),
				'pro'     => false,
			),
			'insights'     => array(
				'cat'     => 'insights',
				'title'   => __( 'See which pages lose clicks before you lose the customers', 'baza-helper' ),
				'text'    => __( 'Search Insights keeps your Google Search Console data in your own database: the pages that lose clicks, the queries that compete with each other and the pages close to page one, with what to improve.', 'baza-helper' ),
				'section' => 'search-insights',
				'cta'     => __( 'See Search Insights', 'baza-helper' ),
				'pro'     => true,
			),
			'cache'        => array(
				'cat'     => 'speed',
				'title'   => __( 'Serve pages without waking PHP up', 'baza-helper' ),
				'text'    => __( 'The fastest page is one the server hands over as a ready file. Turn on the page cache and, if your server is Apache or LiteSpeed, the direct-HTML rules: a visitor gets the saved page before WordPress even starts.', 'baza-helper' ),
				'section' => 'optimization',
				'pro'     => false,
			),
			'translate'    => array(
				'cat'     => 'content',
				'title'   => __( 'Translate the whole site with your own AI key', 'baza-helper' ),
				'text'    => __( 'Connect OpenAI, Claude, Gemini or DeepL and Baza Helper translates pages, posts and categories in the background, with a spelling check and a prompt you can edit. You pay the provider directly, at their price, and nobody else sees your texts.', 'baza-helper' ),
				'section' => 'translate',
				'pro'     => false,
			),
			'antivirus'    => array(
				'cat'     => 'safety',
				'title'   => __( 'Know your site is clean, not just hope so', 'baza-helper' ),
				'text'    => __( 'The antivirus compares the files of WordPress, your plugins and themes with the official ones, scans the database for injected code and puts what it finds in quarantine. Run a scan once and see what a hacked site would have shown you too late.', 'baza-helper' ),
				'section' => 'antivirus',
				'pro'     => true,
			),
			'sitemap'      => array(
				'cat'     => 'seo',
				'title'   => __( 'A sitemap that helps people too', 'baza-helper' ),
				'text'    => __( 'The HTML sitemap is a page with a clean list of your pages and posts. Visitors find what they need, and search engines reach every page in a click or two. Add it with a shortcode in a minute.', 'baza-helper' ),
				'section' => 'html-sitemap',
				'pro'     => false,
			),
			'journey'      => array(
				'cat'     => 'insights',
				'title'   => __( 'Know where every lead comes from', 'baza-helper' ),
				'text'    => __( 'Journey analytics shows the whole visit before a form was sent: the pages, the clicks and how far the visitor scrolled. Put your money where the leads really start.', 'baza-helper' ),
				'page'    => 'baza-helper-journey',
				'cta'     => __( 'See Journey analytics', 'baza-helper' ),
				'pro'     => true,
				'module'  => 'journey',
			),
			'fonts'        => array(
				'cat'     => 'speed',
				'title'   => __( 'Stop sending your visitors to Google for fonts', 'baza-helper' ),
				'text'    => __( 'Fonts hosted on your own server load without waiting for two more connections to Google. Turn on hosting and Baza Helper copies the fonts into your uploads folder and loads them from there; text shows in a system font until they arrive.', 'baza-helper' ),
				'section' => 'fonts',
				'pro'     => false,
			),
			'internal'     => array(
				'cat'     => 'seo',
				'title'   => __( 'Link your pages to each other on autopilot', 'baza-helper' ),
				'text'    => __( 'Internal links tell search engines which pages matter. The tool scans your content, suggests where one page should link to another, and adds the link only when you accept. Your articles are never rewritten, the links appear when the page is built.', 'baza-helper' ),
				'section' => 'internal-links',
				'pro'     => true,
			),
			'security'     => array(
				'cat'     => 'safety',
				'title'   => __( 'Close the doors a bot knocks on every minute', 'baza-helper' ),
				'text'    => __( 'Most hacked sites were not attacked cleverly, they were guessed. Lock an address after too many failed logins, give the same neutral error for a wrong name and a wrong password, and refuse accounts named admin or test. One switch each.', 'baza-helper' ),
				'section' => 'security',
				'pro'     => false,
			),
			'cookies'      => array(
				'cat'     => 'insights',
				'title'   => __( 'A cookie banner that visitors do not hate', 'baza-helper' ),
				'text'    => __( 'A short, clear banner with real choices, and scripts that wait for consent: analytics and ads start only after the visitor agrees. It is built in, so there is no second plugin and no second script to load.', 'baza-helper' ),
				'section' => 'cookies',
				'pro'     => false,
			),
			'critical'     => array(
				'cat'     => 'speed',
				'title'   => __( 'Show the page before the styles finish loading', 'baza-helper' ),
				'text'    => __( 'Critical CSS puts the few styles the top of the page needs right into the page, and loads the rest later. Visitors see content in the first moment instead of a blank screen. Generate it in a click and check the result on the spot.', 'baza-helper' ),
				'section' => 'optimization',
				'pro'     => false,
			),
			'smtp'         => array(
				'cat'     => 'workflow',
				'title'   => __( 'Make sure your emails reach the inbox', 'baza-helper' ),
				'text'    => __( 'Orders, bookings and password resets are worth nothing in a spam folder. Pro sends every email of the site through your own mail account, with a test message and a log of what was sent.', 'baza-helper' ),
				'section' => 'smtp',
				'cta'     => __( 'See Email (SMTP)', 'baza-helper' ),
				'pro'     => true,
			),
			'redirects'    => array(
				'cat'     => 'seo',
				'title'   => __( 'Never lose a visitor to a 404', 'baza-helper' ),
				'text'    => __( 'Moved a page or changed an address? Add a redirect in a few seconds, and let the 404 monitor show you which missing addresses visitors and search engines are still asking for.', 'baza-helper' ),
				'section' => 'redirects',
				'cta'     => __( 'Open Redirects and 404', 'baza-helper' ),
				'pro'     => false,
			),
			'avif'         => array(
				'cat'     => 'speed',
				'title'   => __( 'Go one step lighter than WebP', 'baza-helper' ),
				'text'    => __( 'AVIF pictures are usually 20 to 30 percent smaller than WebP at the same quality. Pro makes them next to your WebP copies and gives each visitor the lightest one their browser understands.', 'baza-helper' ),
				'section' => 'image-formats',
				'cta'     => __( 'See the image tools', 'baza-helper' ),
				'pro'     => true,
			),
			'access'       => array(
				'cat'     => 'safety',
				'title'   => __( 'Decide who may touch the settings', 'baza-helper' ),
				'text'    => __( 'Not every administrator needs the power to change your speed and security settings. Choose which administrators may open Baza Helper, and even which of them may use each tool. You cannot lock yourself out.', 'baza-helper' ),
				'section' => 'access',
				'pro'     => false,
			),
			'cr-translate' => array(
				'cat'     => 'content',
				'title'   => __( 'Check every translation before it goes live', 'baza-helper' ),
				'text'    => __( 'When an assistant translates a page, Content Review shows the original and the translation side by side and warns about a missing language, a copied text or a broken link. You approve what is right, and one click undoes what was not.', 'baza-helper' ),
				'section' => 'content-review',
				'cta'     => __( 'See Content Review', 'baza-helper' ),
				'pro'     => true,
				'module'  => 'content-review',
			),
			'unload'       => array(
				'cat'     => 'speed',
				'title'   => __( 'Stop loading scripts a page never uses', 'baza-helper' ),
				'text'    => __( 'Themes and plugins often load their files on every page. Scan your home page, tick what it does not need and the browser has less to download and run. Check the page afterwards, a script that looks unused may run a popup.', 'baza-helper' ),
				'section' => 'unload',
				'pro'     => false,
			),
			'git'          => array(
				'cat'     => 'workflow',
				'title'   => __( 'Update your theme from Git, and roll it back in one click', 'baza-helper' ),
				'text'    => __( 'Point Baza Helper at your repository: it checks for new commits on a schedule, installs them and keeps the previous version. A change that breaks the site is one click away from being undone.', 'baza-helper' ),
				'section' => 'git-update',
				'pro'     => true,
			),
			'seo-import'   => array(
				'cat'     => 'seo',
				'title'   => __( 'Switching from another SEO plugin? Keep every title', 'baza-helper' ),
				'text'    => __( 'The importer reads the titles, descriptions and settings that Yoast, Rank Math and others saved, and brings them into Baza Helper. You can then switch the old plugin off without losing a word you wrote.', 'baza-helper' ),
				'section' => 'seo-import',
				'pro'     => false,
			),
			'diagnostics'  => array(
				'cat'     => 'safety',
				'title'   => __( 'Something is wrong? Ask the site first', 'baza-helper' ),
				'text'    => __( 'Diagnostics checks what support always asks about: overdue scheduled tasks, bloated autoloaded options, fatal errors in the log and more. It says in plain words what is wrong and how to fix it, before you start guessing.', 'baza-helper' ),
				'section' => 'diagnostics',
				'pro'     => false,
			),
			'unused'       => array(
				'cat'     => 'workflow',
				'title'   => __( 'Free the disk space nobody uses', 'baza-helper' ),
				'text'    => __( 'Years of uploads leave pictures that no page, product or setting uses. Unused images finds them, shows how much space they take and deletes only what you choose.', 'baza-helper' ),
				'section' => 'unused-images',
				'cta'     => __( 'See Unused images', 'baza-helper' ),
				'pro'     => true,
			),
			'funnels'      => array(
				'cat'     => 'insights',
				'title'   => __( 'Find the step where your leads give up', 'baza-helper' ),
				'text'    => __( 'A funnel is the path you expect a lead to take, from the first page to the sent form. Funnels in Journey analytics show how many reach each step and where most leave. Fix that one step, and the whole path pays back.', 'baza-helper' ),
				'page'    => 'baza-helper-journey',
				'pro'     => true,
				'module'  => 'journey',
			),
			'seo'          => array(
				'cat'     => 'seo',
				'title'   => __( 'Give search engines a clear map of your site', 'baza-helper' ),
				'text'    => __( 'The robots.txt file, the XML sitemap and the ownership checks are the first things a search engine reads. Technical SEO keeps them right, in one place and without extra plugins.', 'baza-helper' ),
				'section' => 'seo-technical',
				'cta'     => __( 'Open Technical SEO', 'baza-helper' ),
				'pro'     => false,
			),
			'translation-links' => array(
				'cat'     => 'content',
				'title'   => __( 'Tie every page to its translations', 'baza-helper' ),
				'text'    => __( 'See at a glance which page has which translation: every language is a chip, filled when the translation exists and dashed when it is missing. Link a wrong one, unlink it or start a missing translation from the list or from the editor.', 'baza-helper' ),
				'section' => 'translation-links',
				'pro'     => false,
			),
			'dbclean'      => array(
				'cat'     => 'speed',
				'title'   => __( 'Give your database a spring cleaning', 'baza-helper' ),
				'text'    => __( 'Leftovers pile up in a database and slow every query. Database cleanup lists only what is safe to remove, counts each item first and deletes nothing until you press Clean and confirm. Make a backup, then enjoy a lighter site.', 'baza-helper' ),
				'section' => 'db-cleanup',
				'pro'     => true,
			),
			'llms'         => array(
				'cat'     => 'seo',
				'title'   => __( 'Be understood by AI assistants, not only by Google', 'baza-helper' ),
				'text'    => __( 'People now ask ChatGPT and Claude instead of searching. The llms.txt file tells them what your site is about and which pages matter most. Baza Helper builds it from the content of your site, and you can see which pages are new and which are gone.', 'baza-helper' ),
				'section' => 'llms',
				'pro'     => false,
			),
			'custom-code'  => array(
				'cat'     => 'workflow',
				'title'   => __( 'Add your own CSS and JavaScript, safely', 'baza-helper' ),
				'text'    => __( 'A small style fix or a tracking script should not need a child theme. The code editors let you add CSS and JavaScript for the whole site or for chosen pages, check the code before saving and turn a snippet off without deleting it.', 'baza-helper' ),
				'section' => 'custom-code',
				'pro'     => true,
			),
			'breadcrumbs'  => array(
				'cat'     => 'seo',
				'title'   => __( 'Breadcrumbs: a trail for visitors and a gift for Google', 'baza-helper' ),
				'text'    => __( 'Breadcrumbs show where a page sits in your site and appear in search results as a tidy path instead of a long address. Add them with a shortcode or a block, and the structured data comes with them.', 'baza-helper' ),
				'section' => 'breadcrumbs',
				'pro'     => false,
			),
			'media-sync'   => array(
				'cat'     => 'content',
				'title'   => __( 'Translated page, same pictures, no double work', 'baza-helper' ),
				'text'    => __( 'A translation often forgets the pictures of the original. Image sync compares them, shows which pictures a translation is missing, in blocks, classic text and Elementor, and adds the ones you choose.', 'baza-helper' ),
				'section' => 'media-sync',
				'pro'     => false,
			),
			'messengers'   => array(
				'cat'     => 'workflow',
				'title'   => __( 'Get a message the moment a lead arrives', 'baza-helper' ),
				'text'    => __( 'Connect a Telegram bot and every new form entry, order or booking reaches your phone in seconds. The faster you answer, the more often you win the customer. Send a test message to see it work.', 'baza-helper' ),
				'section' => 'messengers',
				'pro'     => false,
			),
			'entries'      => array(
				'cat'     => 'insights',
				'title'   => __( 'Keep every form entry in one place, with its story', 'baza-helper' ),
				'text'    => __( 'Form entries collects the messages from your forms, so a lead is never lost in a spam folder. Open one and see the visitor path that led to it: where they came from and what they read before they wrote.', 'baza-helper' ),
				'page'    => 'baza-helper-entries',
				'pro'     => false,
				'module'  => 'entries',
			),
			'cta'          => array(
				'cat'     => 'content',
				'title'   => __( 'A call to action on every page that needs one', 'baza-helper' ),
				'text'    => __( 'A call button that stays at the edge of every page: a tap calls you or opens a list of ways to reach you. Set the number, the text and the look once, and a visitor who is ready to talk never has to hunt for a phone number.', 'baza-helper' ),
				'section' => 'cta',
				'pro'     => false,
			),
			'search-replace' => array(
				'cat'     => 'workflow',
				'title'   => __( 'Change a phone number on a hundred pages in a minute', 'baza-helper' ),
				'text'    => __( 'Find and replace searches your content, titles and settings, shows every place it found and changes only what you confirm. The move to a new address or a new price list stops being a weekend job.', 'baza-helper' ),
				'section' => 'search-replace',
				'pro'     => false,
			),
			'list-columns' => array(
				'cat'     => 'workflow',
				'title'   => __( 'See what matters in the list of your posts', 'baza-helper' ),
				'text'    => __( 'Add your own columns to the admin lists of posts, terms, users and media: a custom field, the featured image, a gallery, terms, the order. You see what is missing at a glance instead of opening every page, and you can edit a value right in the list.', 'baza-helper' ),
				'section' => 'list-columns',
				'pro'     => true,
			),
			'settings-porter' => array(
				'cat'     => 'workflow',
				'title'   => __( 'Set up one site, and copy it to the next in a minute', 'baza-helper' ),
				'text'    => __( 'Export your Baza Helper settings to one file and import them on another site. You see what the import would change before anything is written and can leave some out. A new project starts from your tested setup.', 'baza-helper' ),
				'section' => 'settings-porter',
				'pro'     => false,
			),
			'coming-soon'  => array(
				'cat'     => 'safety',
				'title'   => __( 'Build in private, open with a bang', 'baza-helper' ),
				'text'    => __( 'The coming soon page hides a site that is not ready and lets administrators see the real one. Visitors and search engines get a clean holding page, with a status the search engines understand, until you say it is time.', 'baza-helper' ),
				'section' => 'coming-soon',
				'pro'     => false,
			),
			'order'        => array(
				'cat'     => 'workflow',
				'title'   => __( 'Put your content in the order you want, with a drag', 'baza-helper' ),
				'text'    => __( 'Pages, posts and products can be sorted by hand: drag an item to its place and the site follows. It is the quickest way to put the best offer first without a single line of code.', 'baza-helper' ),
				'section' => 'order',
				'pro'     => false,
			),
			'menu'         => array(
				'cat'     => 'workflow',
				'title'   => __( 'Build your menu with drag and drop', 'baza-helper' ),
				'text'    => __( 'The menu studio lets you build the menu of your site, with columns, images and mega panels, by dragging blocks around, and see the result as you go. It works with any theme.', 'baza-helper' ),
				'section' => 'menu',
				'cta'     => __( 'Open the menu studio', 'baza-helper' ),
				'pro'     => false,
			),
			'site-icon'    => array(
				'cat'     => 'seo',
				'title'   => __( 'One picture, every icon your site needs', 'baza-helper' ),
				'text'    => __( 'Upload your logo once and Baza Helper makes the icon for the browser tab, the bookmark, the phone home screen and the web app manifest, in light and dark. Your site looks finished everywhere it is saved.', 'baza-helper' ),
				'section' => 'site-identity',
				'pro'     => false,
			),
			'analytics'    => array(
				'cat'     => 'insights',
				'title'   => __( 'Add analytics and verification without touching the theme', 'baza-helper' ),
				'text'    => __( 'Paste the code of Google Analytics, Tag Manager or a verification tag once. They load where and when you choose, and wait for consent when the cookie banner is on. The tags are in one place, not scattered over the theme.', 'baza-helper' ),
				'section' => 'analytics',
				'pro'     => false,
			),
			'external'     => array(
				'cat'     => 'seo',
				'title'   => __( 'Decide what happens to links that leave your site', 'baza-helper' ),
				'text'    => __( 'Open outside links in a new tab with a safe rel, and add nofollow to every external link except the sites you trust. The posts are never rewritten, so the rule works on every page at once and can be turned off in one click.', 'baza-helper' ),
				'section' => 'external-links',
				'pro'     => false,
			),
			'duplicate'    => array(
				'cat'     => 'content',
				'title'   => __( 'Duplicate a page with everything it has', 'baza-helper' ),
				'text'    => __( 'One click copies a page, a post or a product with its content, terms, picture and custom fields, so a new landing page starts from one that already works. Fewer clicks, fewer forgotten details.', 'baza-helper' ),
				'section' => 'duplicate',
				'pro'     => false,
			),
			'cyr'          => array(
				'cat'     => 'seo',
				'title'   => __( 'Clean addresses even when the title is not in Latin', 'baza-helper' ),
				'text'    => __( 'Cyrillic letters in an address turn into long percent codes when the link is shared. The converter writes a short, readable Latin address when you save (Про нас becomes pro-nas), for pages, posts, categories and file names. Try it on the sample in the tab.', 'baza-helper' ),
				'section' => 'cyr-to-lat',
				'pro'     => false,
			),
			'child-theme'  => array(
				'cat'     => 'workflow',
				'title'   => __( 'Make a child theme without leaving the admin', 'baza-helper' ),
				'text'    => __( 'Customize your theme safely: create a child theme in one click, and the theme updates will never wipe your changes. No FTP and no copying of files by hand.', 'baza-helper' ),
				'section' => 'child-theme',
				'pro'     => false,
			),
			'shortcodes'   => array(
				'cat'     => 'safety',
				'title'   => __( 'Hide shortcodes that stopped working', 'baza-helper' ),
				'text'    => __( 'A removed plugin leaves its shortcodes in your texts. The shortcode blocker stops the ones you choose, on every page or only on some, so nobody sees the leftovers of an old setup while you clean up.', 'baza-helper' ),
				'section' => 'shortcodes',
				'pro'     => false,
			),
		);
	}
}
