<?php
/**
 * The daily tip: one short, motivating note about a part of Baza Helper, a different one each day, shown to administrators at the top of the
 * Baza Helper dashboard (and, outside the WordPress.org build, on the WordPress dashboard and the Plugins screen). A note says what the tool
 * does for the site and opens that tool's tab in the plugin: nothing leaves the site. Every note can be closed ("Not now": the next one comes
 * tomorrow), and "Hide the daily tips" switches them all off for that person for good. Notes about Pro tools are not shown on a site with an
 * active Pro licence. It never shows together with the review request or the Pro offer. State is kept per person (user meta), so one
 * administrator closing a note does not hide it from the others. Filter `baza_helper_tips` (false) turns the tips off; it can also change the list.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class Tips {

	private const NONCE   = 'baza_helper_tips';
	private const CLOSED  = 'baza_helper_tips_closed';
	private const OFF     = 'baza_helper_tips_off';
	private const DAY_KEY = 'baza_helper_tips_day';

	/**
	 * The notes: id => title, text, the tab it opens (section), the label of the button and whether it is about a Pro tool.
	 * Texts say what the tool gives the site, in plain words, and nothing about prices.
	 *
	 * @return array<string,array{title:string,text:string,section:string,cta:string,pro:bool}>
	 */
	public static function items(): array {
		$items = array(
			'webp'      => array(
				'title'   => __( 'Lighter pictures, faster pages', 'baza-helper' ),
				'text'    => __( 'Every kilobyte you save is time you give your visitors. Turn the image manager on once: new uploads get a WebP copy in the background, and the pages switch to it by themselves. Your originals stay untouched.', 'baza-helper' ),
				'section' => 'image-formats',
				'cta'     => __( 'Open Images', 'baza-helper' ),
				'pro'     => false,
			),
			'content'   => array(
				'title'   => __( 'Let your AI assistant do the content work, and you decide', 'baza-helper' ),
				'text'    => __( 'Content Review lets an assistant such as Claude, ChatGPT or Gemini hand in proposals for your articles, products and pages. You read each change side by side and press Apply; every applied change can be rolled back.', 'baza-helper' ),
				'section' => 'content-review',
				'cta'     => __( 'See Content Review', 'baza-helper' ),
				'pro'     => true,
			),
			'speed'     => array(
				'title'   => __( 'Find what slows your site down', 'baza-helper' ),
				'text'    => __( 'A site that loads in a second keeps visitors and ranks higher. The speed advisor looks at your pages and tells you, in plain words, what to turn on next. Most of it is one switch each.', 'baza-helper' ),
				'section' => 'optimization',
				'cta'     => __( 'Open Cache & Optimization', 'baza-helper' ),
				'pro'     => false,
			),
			'insights'  => array(
				'title'   => __( 'See which pages lose clicks before you lose the customers', 'baza-helper' ),
				'text'    => __( 'Search Insights keeps your Google Search Console data in your own database: the pages that lose clicks, the queries that compete with each other and the pages close to page one, with what to improve.', 'baza-helper' ),
				'section' => 'search-insights',
				'cta'     => __( 'See Search Insights', 'baza-helper' ),
				'pro'     => true,
			),
			'links'     => array(
				'title'   => __( 'Fix broken links before your visitors find them', 'baza-helper' ),
				'text'    => __( 'A dead link costs trust and rankings. The link checker walks through your content, lists every broken link and the ones that point to the wrong language, and lets you fix them from one screen.', 'baza-helper' ),
				'section' => 'link-checker',
				'cta'     => __( 'Open the link checker', 'baza-helper' ),
				'pro'     => false,
			),
			'journey'   => array(
				'title'   => __( 'Know where every lead comes from', 'baza-helper' ),
				'text'    => __( 'Journey analytics shows the whole visit before a form was sent: the pages, the clicks and how far the visitor scrolled. Put your money where the leads really start.', 'baza-helper' ),
				'section' => 'journey-analytics',
				'cta'     => __( 'See Journey analytics', 'baza-helper' ),
				'pro'     => true,
			),
			'redirects' => array(
				'title'   => __( 'Never lose a visitor to a 404', 'baza-helper' ),
				'text'    => __( 'Moved a page or changed an address? Add a redirect in a few seconds, and let the 404 monitor show you which missing addresses visitors and search engines are still asking for.', 'baza-helper' ),
				'section' => 'redirects',
				'cta'     => __( 'Open Redirects and 404', 'baza-helper' ),
				'pro'     => false,
			),
			'avif'      => array(
				'title'   => __( 'Go one step lighter than WebP', 'baza-helper' ),
				'text'    => __( 'AVIF pictures are usually 20 to 30 percent smaller than WebP at the same quality. Pro makes them next to your WebP copies and gives each visitor the lightest one their browser understands.', 'baza-helper' ),
				'section' => 'image-formats',
				'cta'     => __( 'See the image tools', 'baza-helper' ),
				'pro'     => true,
			),
			'backup'    => array(
				'title'   => __( 'Make a backup before you change anything', 'baza-helper' ),
				'text'    => __( 'Five minutes today saves a weekend later. Export your site settings and content in one file, and restore or move them to another site when you need to.', 'baza-helper' ),
				'section' => 'backup',
				'cta'     => __( 'Open Backup', 'baza-helper' ),
				'pro'     => false,
			),
			'unused'    => array(
				'title'   => __( 'Free the disk space nobody uses', 'baza-helper' ),
				'text'    => __( 'Years of uploads leave pictures that no page, product or setting uses. Unused images finds them, shows how much space they take and deletes only what you choose.', 'baza-helper' ),
				'section' => 'unused-images',
				'cta'     => __( 'See Unused images', 'baza-helper' ),
				'pro'     => true,
			),
			'seo'       => array(
				'title'   => __( 'Give search engines a clear map of your site', 'baza-helper' ),
				'text'    => __( 'The robots.txt file, the XML sitemap and the ownership checks are the first things a search engine reads. Technical SEO keeps them right, in one place and without extra plugins.', 'baza-helper' ),
				'section' => 'seo-technical',
				'cta'     => __( 'Open Technical SEO', 'baza-helper' ),
				'pro'     => false,
			),
			'smtp'      => array(
				'title'   => __( 'Make sure your emails reach the inbox', 'baza-helper' ),
				'text'    => __( 'Orders, bookings and password resets are worth nothing in a spam folder. Pro sends every email of the site through your own mail account, with a test message and a log of what was sent.', 'baza-helper' ),
				'section' => 'smtp',
				'cta'     => __( 'See Email (SMTP)', 'baza-helper' ),
				'pro'     => true,
			),
			'menu'      => array(
				'title'   => __( 'Build your menu with drag and drop', 'baza-helper' ),
				'text'    => __( 'The menu studio lets you build the menu of your site, with columns, images and mega panels, by dragging blocks around, and see the result as you go. It works with any theme.', 'baza-helper' ),
				'section' => 'menu',
				'cta'     => __( 'Open the menu studio', 'baza-helper' ),
				'pro'     => false,
			),
		);
		$items = apply_filters( 'baza_helper_tips_items', $items );
		return is_array( $items ) ? $items : array();
	}

	/** The ids this person closed. */
	private static function closed(): array {
		$closed = get_user_meta( get_current_user_id(), self::CLOSED, true );
		return is_array( $closed ) ? array_map( 'strval', $closed ) : array();
	}

	/**
	 * Whether the tool a note opens was switched off: its tab is gone, so the button would lead nowhere and the note is left out. Only tools
	 * with a switch of their own count (a tool that is merely locked for want of a licence keeps its tab with the Pro offer).
	 *
	 * @param array<string,mixed> $item A note.
	 */
	private static function tool_off( array $item ): bool {
		$key = (string) ( $item['module'] ?? $item['section'] ?? '' );
		return '' !== $key && in_array( $key, Modules::TOGGLEABLE, true ) && ! Modules::locked( $key ) && ! Modules::enabled( $key );
	}

	/** The note for today: the same one all day, a different one tomorrow; closed notes and, on a Pro site, notes about Pro tools are left out. */
	private static function today(): string {
		$pool   = array();
		$closed = self::closed();
		foreach ( self::items() as $id => $item ) {
			if ( in_array( (string) $id, $closed, true ) || ( ! empty( $item['pro'] ) && License::active() ) || self::tool_off( (array) $item ) ) {
				continue;
			}
			$pool[] = (string) $id;
		}
		if ( ! $pool ) {
			return '';
		}
		$day = (int) floor( ( time() + (int) ( get_option( 'gmt_offset', 0 ) * HOUR_IN_SECONDS ) ) / DAY_IN_SECONDS );
		return $pool[ $day % count( $pool ) ];
	}

	private static function due(): bool {
		if ( ! apply_filters( 'baza_helper_tips', true ) || ! current_user_can( 'manage_options' ) || ! Access::can() ) {
			return false;
		}
		if ( get_user_meta( get_current_user_id(), self::OFF, true ) ) {
			return false;
		}
		// The review request and the Pro offer go first: one note at a time.
		if ( ReviewNotice::due() || ( class_exists( __NAMESPACE__ . '\\ProNotice', false ) && ProNotice::showing() ) ) {
			return false;
		}
		// A note closed today stays closed until tomorrow.
		return (string) get_user_meta( get_current_user_id(), self::DAY_KEY, true ) !== wp_date( 'Y-m-d' );
	}

	public static function boot(): void {
		add_action( 'wp_ajax_baza_helper_tips_answer', array( self::class, 'ajax_answer' ) );
	}


	/** Prints today's note when it is due. */
	public static function render(): void {
		if ( ! self::due() ) {
			return;
		}
		$id    = self::today();
		$items = self::items();
		if ( '' === $id || empty( $items[ $id ] ) || self::tool_off( (array) $items[ $id ] ) ) {
			return;
		}
		$item = $items[ $id ];
		$url  = add_query_arg(
			array(
				'page'    => 'baza-helper',
				'section' => $item['section'],
			),
			admin_url( 'admin.php' )
		);
		?>
		<div class="notice notice-info baza-helper-review baza-helper-tip" id="baza-helper-tip" data-id="<?php echo esc_attr( $id ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( self::NONCE ) ); ?>">
			<?php echo wp_kses( ReviewNotice::logo(), baza_helper_allowed_html() ); ?>
			<div class="baza-helper-review-body">
				<p class="baza-helper-review-title"><strong><?php echo esc_html( $item['title'] ); ?></strong></p>
				<p><?php echo esc_html( $item['text'] ); ?></p>
				<p class="baza-helper-review-actions">
					<a class="button button-primary" href="<?php echo esc_url( $url ); ?>" data-answer="open"><?php echo esc_html( $item['cta'] ); ?></a>
					<a class="button" href="#" role="button" data-answer="later"><?php esc_html_e( 'Not now', 'baza-helper' ); ?></a>
					<a class="button-link" href="#" role="button" data-answer="off"><?php esc_html_e( 'Hide the daily tips', 'baza-helper' ); ?></a>
				</p>
			</div>
		</div>
		<?php
		wp_register_style( 'baza-helper-review', false, array(), BAZA_HELPER_VERSION );
		wp_enqueue_style( 'baza-helper-review' );
		wp_add_inline_style( 'baza-helper-review', ReviewNotice::css() );
		wp_print_inline_script_tag(
			"(function(){var box=document.getElementById('baza-helper-tip');if(!box)return;box.addEventListener('click',function(e){var a=e.target.closest('[data-answer]');if(!a)return;var answer=a.getAttribute('data-answer');if(a.getAttribute('href')==='#')e.preventDefault();var body=new URLSearchParams({action:'baza_helper_tips_answer',answer:answer,id:box.getAttribute('data-id'),nonce:box.getAttribute('data-nonce')});fetch(" . wp_json_encode( admin_url( 'admin-ajax.php' ) ) . ",{method:'POST',credentials:'same-origin',body:body,keepalive:true});if(answer!=='open')box.style.display='none';});})();"
		);
	}

	public static function ajax_answer(): void {
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		$answer = isset( $_POST['answer'] ) ? sanitize_key( wp_unslash( $_POST['answer'] ) ) : '';
		$id     = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
		$user   = get_current_user_id();
		if ( 'off' === $answer ) {
			update_user_meta( $user, self::OFF, 1 );
		} elseif ( 'open' === $answer && isset( self::items()[ $id ] ) ) {
			// Opening the tool counts as read: this note does not come back.
			$closed   = self::closed();
			$closed[] = $id;
			update_user_meta( $user, self::CLOSED, array_values( array_unique( $closed ) ) );
			update_user_meta( $user, self::DAY_KEY, wp_date( 'Y-m-d' ) );
		} elseif ( 'later' === $answer ) {
			// Not now: nothing more today, the next note tomorrow.
			update_user_meta( $user, self::DAY_KEY, wp_date( 'Y-m-d' ) );
		}
		wp_send_json_success();
	}
}

Tips::boot();
