<?php
/**
 * A review request: shown to administrators a week after the plugin was first used, until they answer it.
 *
 * Three answers: leave a review, remind me later (back in 3 days), already left one (never again). It appears on the
 * Baza Helper dashboard and, outside the WordPress.org build, on the WordPress dashboard and the Plugins screen (the directory build keeps its notices inside the plugin's own pages). Filter `baza_helper_review_url` changes the link.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class ReviewNotice {

	private const SINCE   = 'baza_helper_installed_at';
	private const STATE   = 'baza_helper_review_state';
	private const AFTER   = WEEK_IN_SECONDS;
	private const LATER   = 3 * DAY_IN_SECONDS;
	private const NONCE   = 'baza_helper_review';

	public static function boot(): void {
		add_action( 'admin_init', array( self::class, 'remember_start' ) );
		add_action( 'wp_ajax_baza_helper_review_answer', array( self::class, 'ajax_answer' ) );
	}

	/** The day the plugin was first used on this site (kept, so a week is counted from it). */
	public static function remember_start(): void {
		if ( ! get_option( self::SINCE ) ) {
			add_option( self::SINCE, time(), '', false );
		}
	}

	public static function due(): bool {
		if ( ! Modules::enabled( 'review' ) || ! current_user_can( 'manage_options' ) || ! \BazaHelper\Access::can() ) {
			return false;
		}
		$since = (int) get_option( self::SINCE, 0 );
		if ( ! $since || time() - $since < self::AFTER ) {
			return false;
		}
		$state = get_option( self::STATE, '' );
		if ( 'done' === $state ) {
			return false;
		}
		return ! ( is_string( $state ) && 0 === strpos( $state, 'later:' ) && (int) substr( $state, 6 ) > time() );
	}


	public static function css(): string {
		return 'body .notice.baza-helper-review{display:flex;gap:16px;align-items:flex-start;padding:16px 20px;border:1px solid #e3e3e0;border-radius:12px;background:#fff;box-shadow:none}body .notice.baza-helper-review .baza-helper-review-logo{flex:none;display:block;line-height:0}body .notice.baza-helper-review p{margin:0 0 4px;padding:0;color:#111;font-size:13px}body .notice.baza-helper-review .baza-helper-review-title{margin:0 0 4px;font-size:15px}body .notice.baza-helper-review a.button{min-height:34px;padding:0 16px;border:0;border-radius:8px;background:#f1f1ee;color:#111;font-weight:600;line-height:34px;text-decoration:none!important;box-shadow:none}body .notice.baza-helper-review a.button:hover,body .notice.baza-helper-review a.button:focus{background:#e7e7e3;color:#111}body .notice.baza-helper-review a.button.button-primary,body .notice.baza-helper-review a.button.button-primary:focus{background:#ffe050;color:#111}body .notice.baza-helper-review a.button.button-primary:hover{background:#ffd726;color:#111}body .notice.baza-helper-review a.button-link{min-height:0;padding:0;color:#555;font-size:13px;line-height:1.4;text-decoration:none!important;border:0;border-bottom:1px solid #bbb;border-radius:0;background:none}body .notice.baza-helper-review a.button-link:hover,body .notice.baza-helper-review a.button-link:focus{color:#111;border-bottom-color:#111;background:none}body .notice.baza-helper-review .baza-helper-review-actions{display:flex;flex-wrap:wrap;gap:8px 12px;align-items:center;margin:8px 0 0}';
	}

	/** The notice's logo (the Baza mark). */
	public static function logo(): string {
		return '<span class="baza-helper-review-logo" aria-hidden="true">' . '<svg xmlns="http://www.w3.org/2000/svg" width="40" height="45" viewBox="0 0 94 105" fill="none"><path fill-rule="evenodd" clip-rule="evenodd" fill="#FFE050" d="M0 0C11.2 0 20.5853 7.76868 23.0644 18.2122C29.9623 14.1712 37.9928 11.8549 46.5642 11.8549C72.281 11.8549 93.1287 32.7061 93.1287 58.4274C93.1287 84.1487 72.281 105 46.5642 105C20.948 105 0.162923 84.3113 0.000923381 58.7286L0 58.4274V0Z"/><path fill="#111111" d="M46.5 36C49.889 36 52.6367 38.7477 52.6367 42.1367V52.3633H62.8633C66.2523 52.3633 69 55.111 69 58.5C69 61.889 66.2523 64.6367 62.8633 64.6367H52.6367V74.8633C52.6367 78.2523 49.889 81 46.5 81C43.111 81 40.3633 78.2523 40.3633 74.8633V64.6367H30.1367C26.7477 64.6367 24 61.889 24 58.5C24 55.111 26.7477 52.3633 30.1367 52.3633H40.3633V42.1367C40.3633 38.7477 43.111 36 46.5 36Z"/></svg>' . '</span>';
	}

	/** Prints the notice when it is due. */
	public static function render(): void {
		if ( ! self::due() ) {
			return;
		}
		$url = (string) apply_filters( 'baza_helper_review_url', 'https://wordpress.org/support/plugin/baza-helper/reviews/#new-post' );
		?>
		<div class="notice notice-info baza-helper-review" id="baza-helper-review" data-nonce="<?php echo esc_attr( wp_create_nonce( self::NONCE ) ); ?>">
			<?php echo wp_kses( self::logo(), baza_helper_allowed_html() ); ?>
			<div class="baza-helper-review-body">
				<p class="baza-helper-review-title"><strong><?php esc_html_e( 'Enjoying Baza Helper?', 'baza-helper' ); ?></strong></p>
				<p><?php esc_html_e( 'Could you spare a minute to leave a 5-star review? It really helps other site owners find the plugin.', 'baza-helper' ); ?></p>
				<p class="baza-helper-review-actions">
					<a class="button button-primary" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer" data-answer="done"><?php esc_html_e( 'Leave a review', 'baza-helper' ); ?></a>
					<a class="button" href="#" role="button" data-answer="later"><?php esc_html_e( 'Remind me later', 'baza-helper' ); ?></a>
					<a class="button-link" href="#" role="button" data-answer="done"><?php esc_html_e( 'I have already left a review', 'baza-helper' ); ?></a>
				</p>
			</div>
		</div>
		<?php
		wp_register_style( 'baza-helper-review', false, array(), BAZA_HELPER_VERSION );
		wp_enqueue_style( 'baza-helper-review' );
		wp_add_inline_style( 'baza-helper-review', self::css() );
		wp_print_inline_script_tag(
			"(function(){var box=document.getElementById('baza-helper-review');if(!box)return;box.addEventListener('click',function(e){var a=e.target.closest('[data-answer]');if(!a)return;if(a.getAttribute('href')==='#')e.preventDefault();var body=new URLSearchParams({action:'baza_helper_review_answer',answer:a.getAttribute('data-answer'),nonce:box.getAttribute('data-nonce')});fetch(" . wp_json_encode( admin_url( 'admin-ajax.php' ) ) . ",{method:'POST',credentials:'same-origin',body:body});box.style.display='none';});})();"
		);
	}

	public static function ajax_answer(): void {
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		$answer = isset( $_POST['answer'] ) ? sanitize_key( wp_unslash( $_POST['answer'] ) ) : '';
		if ( 'later' === $answer ) {
			update_option( self::STATE, 'later:' . ( time() + self::LATER ), false );
		} elseif ( 'done' === $answer ) {
			update_option( self::STATE, 'done', false );
		}
		wp_send_json_success();
	}
}

if ( Modules::enabled( 'review' ) ) {
	ReviewNotice::boot();
}
