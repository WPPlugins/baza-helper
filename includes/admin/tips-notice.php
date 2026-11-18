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
	 * The notes: id => category, title, text, the tab (section) or screen (page) it opens, the label of the button and whether it is about a
	 * Pro tool. They live in tips-data.php, in the order they are told. Texts say what the tool gives the site, in plain words.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function items(): array {
		$items = apply_filters( 'baza_helper_tips_items', TipsData::all() );
		return is_array( $items ) ? $items : array();
	}

	/** Where a tip leads: a tab of Baza Helper, or another admin screen of it. */
	public static function url( array $item ): string {
		if ( ! empty( $item['page'] ) ) {
			return add_query_arg( array( 'page' => (string) $item['page'] ), admin_url( 'admin.php' ) );
		}
		return add_query_arg(
			array(
				'page'    => 'baza-helper',
				'section' => (string) ( $item['section'] ?? 'dashboard' ),
			),
			admin_url( 'admin.php' )
		);
	}

	/** The label of the button of a tip: its own, or a plain one (a Pro tool of a site without the licence says so). */
	public static function cta( array $item ): string {
		if ( ! empty( $item['cta'] ) ) {
			return (string) $item['cta'];
		}
		return ! empty( $item['pro'] ) && ! License::active() ? __( 'See it in Pro', 'baza-helper' ) : __( 'Open the tool', 'baza-helper' );
	}

	/** The ids this person closed. */
	public static function closed(): array {
		$closed = get_user_meta( get_current_user_id(), self::CLOSED, true );
		return is_array( $closed ) ? array_map( 'strval', $closed ) : array();
	}

	/**
	 * Whether the tool a note opens was switched off: its tab is gone, so the button would lead nowhere and the note is left out. Only tools
	 * with a switch of their own count (a tool that is merely locked for want of a licence keeps its tab with the Pro offer).
	 *
	 * @param array<string,mixed> $item A note.
	 */
	public static function tool_off( array $item ): bool {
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
		$url  = self::url( $item );
		?>
		<div class="notice notice-info baza-helper-review baza-helper-tip" id="baza-helper-tip" data-id="<?php echo esc_attr( $id ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( self::NONCE ) ); ?>">
			<?php echo wp_kses( ReviewNotice::logo(), baza_helper_allowed_html() ); ?>
			<div class="baza-helper-review-body">
				<p class="baza-helper-review-title"><strong><?php echo esc_html( $item['title'] ); ?></strong></p>
				<p><?php echo esc_html( $item['text'] ); ?></p>
				<p class="baza-helper-review-actions">
					<a class="button button-primary" href="<?php echo esc_url( $url ); ?>" data-answer="open"><?php echo esc_html( self::cta( $item ) ); ?></a>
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
