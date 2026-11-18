<?php
/**
 * The Tips panel: a button with a counter in the header of the Baza Helper screens opens a narrow panel on the right, the full height of the
 * screen, with the tips. A new tip is told every day (three on the first day, then one more each day), so the counter says how many the person
 * has not read yet; when it grows the number counts up, the bulb shakes and a soft chime plays (a sound made in the browser, there is no file,
 * and a switch in the panel mutes it). Every tip has a category, says what a tool gives the site and one thing to try, and has a button to the
 * tool; "Got it" marks it read. Read tips share the list of the daily note on the dashboard (user meta `baza_helper_tips_closed`), so a tip read
 * here does not come back there. Tips about tools that were switched off are left out. State is per person. Filter `baza_helper_tips` (false)
 * removes the button and the panel.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class TipsPanel {

	private const NONCE = 'baza_helper_tips_panel';
	private const START = 'baza_helper_tips_start';
	private const FIRST = 3;

	private static bool $button = false;

	public static function boot(): void {
		add_action( 'wp_ajax_baza_helper_tips_panel', array( self::class, 'ajax' ) );
		add_action( 'admin_footer', array( self::class, 'panel' ) );
	}

	public static function allowed(): bool {
		return (bool) apply_filters( 'baza_helper_tips', true ) && current_user_can( 'manage_options' ) && Access::can();
	}

	private static function today(): int {
		return (int) floor( ( time() + (int) ( (float) get_option( 'gmt_offset', 0 ) * HOUR_IN_SECONDS ) ) / DAY_IN_SECONDS );
	}

	/** The day this person first met the tips (kept, so a tip a day is counted from it). */
	private static function start(): int {
		$user  = get_current_user_id();
		$start = (int) get_user_meta( $user, self::START, true );
		if ( $start <= 0 || $start > self::today() ) {
			$start = self::today();
			update_user_meta( $user, self::START, $start );
		}
		return $start;
	}

	/**
	 * Every tip that can be told on this site, in the order of telling.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function pool(): array {
		$pool = array();
		foreach ( Tips::items() as $id => $item ) {
			if ( is_array( $item ) && ! empty( $item['title'] ) && ! Tips::tool_off( $item ) ) {
				$pool[ sanitize_key( (string) $id ) ] = $item;
			}
		}
		return $pool;
	}

	/**
	 * The tips told so far.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function told(): array {
		$pool = self::pool();
		$days = max( 0, self::today() - self::start() );
		return array_slice( $pool, 0, min( count( $pool ), self::FIRST + $days ), true );
	}

	/** @return string[] The told tips this person has not read. */
	private static function unread( array $told ): array {
		return array_values( array_diff( array_keys( $told ), Tips::closed() ) );
	}

	/** The button of the header: a bulb and how many tips are waiting. Prints nothing when the person may not see tips. */
	public static function button(): void {
		if ( ! self::allowed() ) {
			return;
		}
		self::$button = true;
		$told         = self::told();
		$unread       = count( self::unread( $told ) );
		?>
		<button type="button" class="bbc-action baza-helper-tips-toggle" id="baza-helper-tips-toggle" aria-haspopup="dialog" aria-expanded="false" aria-controls="baza-helper-tips-layer" data-unread="<?php echo esc_attr( (string) $unread ); ?>" data-told="<?php echo esc_attr( (string) count( $told ) ); ?>" title="<?php esc_attr_e( 'Tips: one new idea every day', 'baza-helper' ); ?>">
			<?php echo wp_kses( baza_helper_ui_icon( 'bulb', 18 ), baza_helper_allowed_html() ); ?>
			<span class="baza-helper-notices-count baza-helper-tips-count"<?php echo $unread ? '' : ' hidden'; ?>><?php echo esc_html( (string) $unread ); ?></span>
			<span class="screen-reader-text"><?php esc_html_e( 'Tips', 'baza-helper' ); ?></span>
		</button>
		<?php
	}

	/** The panel and its script, once, at the end of the screen, when a button was printed. */
	public static function panel(): void {
		if ( ! self::$button || ! self::allowed() ) {
			return;
		}
		self::$button = false;
		$pool         = self::pool();
		$told         = self::told();
		$closed       = Tips::closed();
		$cats         = TipsData::categories();
		$pro          = License::active();
		$read         = count( array_intersect( array_keys( $pool ), $closed ) );
		$percent      = $pool ? (int) round( 100 * $read / count( $pool ) ) : 0;
		$remaining    = max( 0, count( $pool ) - count( $told ) );

		// New first, newest of them first; then the ones already read, in the order they were told.
		$ids    = array_keys( $told );
		$unread = array_reverse( array_values( array_diff( $ids, $closed ) ) );
		$done   = array_values( array_intersect( $ids, $closed ) );
		$order  = array_merge( $unread, $done );

		$counts = array();
		foreach ( $unread as $id ) {
			$cat            = isset( $cats[ $told[ $id ]['cat'] ?? '' ] ) ? (string) $told[ $id ]['cat'] : '';
			$counts[ $cat ] = ( $counts[ $cat ] ?? 0 ) + 1;
		}
		?>
		<div class="baza-helper-tips-layer" id="baza-helper-tips-layer" data-nonce="<?php echo esc_attr( wp_create_nonce( self::NONCE ) ); ?>" data-total="<?php echo esc_attr( (string) count( $pool ) ); ?>" hidden>
			<div class="baza-helper-tips-backdrop" data-tips-close></div>
			<aside class="baza-helper-tips" role="dialog" aria-modal="true" aria-labelledby="baza-helper-tips-title" tabindex="-1">
				<header class="baza-helper-tips-head">
					<span class="baza-helper-tips-mark" aria-hidden="true"><?php echo wp_kses( baza_helper_ui_icon( 'bulb', 22 ), baza_helper_allowed_html() ); ?></span>
					<div class="baza-helper-tips-heading">
						<h2 id="baza-helper-tips-title"><?php esc_html_e( 'Tips', 'baza-helper' ); ?></h2>
						<p class="baza-helper-tips-progress" aria-live="polite"><?php
							/* translators: 1: tips read, 2: all tips */
							echo esc_html( sprintf( __( '%1$d of %2$d read', 'baza-helper' ), $read, count( $pool ) ) );
						?></p>
					</div>
					<button type="button" class="baza-helper-tips-icon" id="baza-helper-tips-sound" aria-pressed="true" title="<?php esc_attr_e( 'Sound for new tips', 'baza-helper' ); ?>">
						<span class="baza-helper-tips-sound-on"><?php echo wp_kses( baza_helper_ui_icon( 'sound', 18 ), baza_helper_allowed_html() ); ?></span>
						<span class="baza-helper-tips-sound-off"><?php echo wp_kses( baza_helper_ui_icon( 'sound-off', 18 ), baza_helper_allowed_html() ); ?></span>
						<span class="screen-reader-text"><?php esc_html_e( 'Sound for new tips', 'baza-helper' ); ?></span>
					</button>
					<button type="button" class="baza-helper-tips-icon" data-tips-close title="<?php esc_attr_e( 'Close', 'baza-helper' ); ?>">
						<?php echo wp_kses( baza_helper_ui_icon( 'close', 18 ), baza_helper_allowed_html() ); ?>
						<span class="screen-reader-text"><?php esc_html_e( 'Close', 'baza-helper' ); ?></span>
					</button>
				</header>
				<div class="baza-helper-tips-bar" role="presentation"><span style="width:<?php echo esc_attr( (string) $percent ); ?>%"></span></div>
				<div class="baza-helper-tips-cats" role="group" aria-label="<?php esc_attr_e( 'Categories', 'baza-helper' ); ?>">
					<button type="button" class="is-active" data-tips-filter="all" aria-pressed="true"><?php esc_html_e( 'All', 'baza-helper' ); ?></button>
					<button type="button" data-tips-filter="unread" aria-pressed="false"><?php esc_html_e( 'New', 'baza-helper' ); ?><span class="baza-helper-tips-dot"<?php echo $unread ? '' : ' hidden'; ?>><?php echo esc_html( (string) count( $unread ) ); ?></span></button>
					<?php foreach ( $cats as $key => $label ) : ?>
						<button type="button" data-tips-filter="<?php echo esc_attr( $key ); ?>" aria-pressed="false"><?php echo esc_html( $label ); ?></button>
					<?php endforeach; ?>
				</div>
				<div class="baza-helper-tips-list">
					<?php foreach ( $order as $id ) : ?>
						<?php
						$item   = $told[ $id ];
						$is_new = ! in_array( $id, $closed, true );
						$cat    = isset( $cats[ $item['cat'] ?? '' ] ) ? (string) $item['cat'] : '';
						$offer  = ! empty( $item['pro'] ) && ! $pro;
						?>
						<article class="baza-helper-tip-card<?php echo $is_new ? ' is-new' : ' is-read'; ?>" data-id="<?php echo esc_attr( $id ); ?>" data-cat="<?php echo esc_attr( $cat ); ?>">
							<div class="baza-helper-tip-meta">
								<?php if ( '' !== $cat ) : ?>
									<span class="baza-helper-tip-cat" data-cat="<?php echo esc_attr( $cat ); ?>"><?php echo esc_html( $cats[ $cat ] ); ?></span>
								<?php endif; ?>
								<?php if ( ! empty( $item['pro'] ) ) : ?>
									<span class="baza-helper-badge is-pro"><?php esc_html_e( 'Pro', 'baza-helper' ); ?></span>
								<?php endif; ?>
							</div>
							<h3><?php echo esc_html( (string) $item['title'] ); ?></h3>
							<p><?php echo esc_html( (string) ( $item['text'] ?? '' ) ); ?></p>
							<div class="baza-helper-tip-actions">
								<a class="baza-helper-tip-btn is-primary" href="<?php echo esc_url( Tips::url( $item ) ); ?>" data-tip-open><?php echo esc_html( Tips::cta( $item ) ); ?></a>
								<button type="button" class="baza-helper-tip-btn" data-tip-read><?php esc_html_e( 'Got it', 'baza-helper' ); ?></button>
								<?php if ( $offer && defined( 'BAZA_HELPER_PRICING_URL' ) ) : ?>
									<a class="baza-helper-tip-plans" href="<?php echo esc_url( BAZA_HELPER_PRICING_URL ); ?>" target="_blank" rel="noopener noreferrer" data-tip-plans><?php esc_html_e( 'Compare plans', 'baza-helper' ); ?></a>
								<?php endif; ?>
							</div>
						</article>
					<?php endforeach; ?>
					<p class="baza-helper-tips-empty" hidden><?php esc_html_e( 'Nothing here yet. The next tip comes tomorrow.', 'baza-helper' ); ?></p>
				</div>
				<footer class="baza-helper-tips-foot">
					<span class="baza-helper-tips-next"><?php
						if ( $remaining > 0 ) {
							esc_html_e( 'Next tip tomorrow', 'baza-helper' );
						} else {
							esc_html_e( 'You have seen every tip.', 'baza-helper' );
						}
					?></span>
					<button type="button" class="baza-helper-tips-all" data-tips-all<?php echo $unread ? '' : ' hidden'; ?>><?php esc_html_e( 'Mark all as read', 'baza-helper' ); ?></button>
				</footer>
			</aside>
		</div>
		<?php
		$words = array(
			/* translators: 1: tips read, 2: all tips */
			'progress' => __( '%1$d of %2$d read', 'baza-helper' ),
		);
		wp_print_inline_script_tag(
			'window.bazaHelperTips=' . wp_json_encode(
				array(
					'ajax'  => admin_url( 'admin-ajax.php' ),
					'words' => $words,
					'told'  => count( $told ),
				)
			) . ';' . self::script()
		);
	}

	/** The behaviour of the panel: open and close, read, filters, the count that counts up and the chime. */
	private static function script(): string {
		return <<<'JS'
(function(){
var cfg=window.bazaHelperTips||{},btn=document.getElementById('baza-helper-tips-toggle'),layer=document.getElementById('baza-helper-tips-layer');
if(!btn||!layer)return;
var panel=layer.querySelector('.baza-helper-tips'),list=layer.querySelector('.baza-helper-tips-list'),countEl=btn.querySelector('.baza-helper-tips-count'),
progress=layer.querySelector('.baza-helper-tips-progress'),bar=layer.querySelector('.baza-helper-tips-bar span'),dot=layer.querySelector('.baza-helper-tips-dot'),
allBtn=layer.querySelector('[data-tips-all]'),empty=layer.querySelector('.baza-helper-tips-empty'),soundBtn=document.getElementById('baza-helper-tips-sound'),
reduce=window.matchMedia&&window.matchMedia('(prefers-reduced-motion: reduce)').matches,filter='all',lastFocus=null,
total=parseInt(layer.getAttribute('data-total'),10)||0;
function store(k,v){try{if(v===undefined)return window.localStorage.getItem(k);window.localStorage.setItem(k,String(v));}catch(e){}return null;}
function unread(){return list.querySelectorAll('.baza-helper-tip-card.is-new').length;}
function readCount(){return list.querySelectorAll('.baza-helper-tip-card.is-read').length;}
function post(data){var body=new URLSearchParams(Object.assign({action:'baza_helper_tips_panel',nonce:layer.getAttribute('data-nonce')},data));return fetch(cfg.ajax,{method:'POST',credentials:'same-origin',body:body,keepalive:true}).catch(function(){});}
// The counter: shows the number, hides at zero, and can count up to a new value.
var shown=parseInt(btn.getAttribute('data-unread'),10)||0;
function paint(n){if(!countEl)return;countEl.textContent=String(n);countEl.hidden=n<1;}
function countTo(to,from){if(reduce||from===to){paint(to);return;}var t0=null,dur=700;function step(ts){if(t0===null)t0=ts;var k=Math.min(1,(ts-t0)/dur),e=1-Math.pow(1-k,3);paint(Math.round(from+(to-from)*e));if(k<1)window.requestAnimationFrame(step);}window.requestAnimationFrame(step);}
function pulse(){btn.classList.remove('is-ringing');void btn.offsetWidth;btn.classList.add('is-ringing');window.setTimeout(function(){btn.classList.remove('is-ringing');},2400);}
// The sound is the plugin's own voice (admin-bar-live.js: BazaHelperSound) and its own switch, the same one as in the admin bar menu.
function snd(){return window.BazaHelperSound||null;}
function soundOn(){var s=snd();return !!s&&s.enabled();}
function chime(){var s=snd();if(!s||!s.enabled()||!s.ready())return false;s.play('tip');return true;}
function chimeWhenAllowed(){if(!soundOn()||chime())return;var once=function(){document.removeEventListener('pointerdown',once,true);document.removeEventListener('keydown',once,true);window.setTimeout(chime,160);};document.addEventListener('pointerdown',once,true);document.addEventListener('keydown',once,true);}
function syncSound(){if(!snd()){soundBtn.hidden=true;return;}var on=soundOn();soundBtn.setAttribute('aria-pressed',on?'true':'false');layer.classList.toggle('is-muted',!on);}
syncSound();
soundBtn.addEventListener('click',function(){var s=snd();if(!s)return;s.set(!s.enabled());syncSound();if(s.enabled()){window.setTimeout(chime,60);}});
// New tips since the last visit: the number counts up, the bulb shakes, the chime plays.
var knownTold=parseInt(store('bhTipsTold')||'0',10)||0,knownUnread=parseInt(store('bhTipsUnread')||'0',10)||0;
if(shown>0&&cfg.told>knownTold){var from=Math.min(knownUnread,shown-1);paint(from);window.setTimeout(function(){countTo(shown,from);pulse();chimeWhenAllowed();},500);}
store('bhTipsTold',cfg.told);store('bhTipsUnread',shown);
function setCount(n){var from=shown;shown=n;btn.setAttribute('data-unread',n);countTo(n,from);store('bhTipsUnread',n);if(dot){dot.textContent=String(n);dot.hidden=n<1;}if(allBtn)allBtn.hidden=n<1;}
function setProgress(){var r=readCount();progress.textContent=(cfg.words.progress||'%1$d / %2$d').replace('%1$d',r).replace('%2$d',total);bar.style.width=(total?Math.round(100*r/total):0)+'%';}
function fade(){var top=list.scrollTop>2,bottom=list.scrollHeight-list.clientHeight-list.scrollTop>2;list.style.setProperty('--bht-fade-top',top?'28px':'0px');list.style.setProperty('--bht-fade-bottom',bottom?'28px':'0px');}
list.addEventListener('scroll',fade,{passive:true});
function applyFilter(){var any=false;list.querySelectorAll('.baza-helper-tip-card').forEach(function(c){var ok=filter==='all'||(filter==='unread'&&c.classList.contains('is-new'))||c.getAttribute('data-cat')===filter;c.hidden=!ok;if(ok)any=true;});empty.hidden=any;layer.querySelectorAll('[data-tips-filter]').forEach(function(b){var on=b.getAttribute('data-tips-filter')===filter;b.classList.toggle('is-active',on);b.setAttribute('aria-pressed',on?'true':'false');});fade();}
function markRead(card){if(!card||!card.classList.contains('is-new'))return;card.classList.remove('is-new');card.classList.add('is-read');post({do:'read',id:card.getAttribute('data-id')});setCount(unread());setProgress();if(filter==='unread'){window.setTimeout(applyFilter,350);}}
list.addEventListener('click',function(e){var read=e.target.closest('[data-tip-read]');if(read){markRead(read.closest('.baza-helper-tip-card'));return;}var open=e.target.closest('[data-tip-open]');if(open){var card=open.closest('.baza-helper-tip-card');if(card&&card.classList.contains('is-new')){card.classList.remove('is-new');card.classList.add('is-read');post({do:'read',id:card.getAttribute('data-id')});}}});
layer.addEventListener('click',function(e){var f=e.target.closest('[data-tips-filter]');if(f){filter=f.getAttribute('data-tips-filter');applyFilter();return;}if(e.target.closest('[data-tips-all]')){list.querySelectorAll('.baza-helper-tip-card.is-new').forEach(function(c){c.classList.remove('is-new');c.classList.add('is-read');});post({do:'all'});setCount(0);setProgress();applyFilter();return;}if(e.target.closest('[data-tips-close]'))close();});
function schemeOf(){var wrap=document.querySelector('.baza-helper-wrap');return (wrap&&wrap.getAttribute('data-scheme'))||(document.body.classList.contains('bbc-theme-dark')?'dark':'light');}
function open(){lastFocus=document.activeElement;layer.setAttribute('data-scheme',schemeOf());layer.hidden=false;document.body.classList.add('baza-helper-tips-open');btn.setAttribute('aria-expanded','true');btn.classList.remove('is-ringing');window.requestAnimationFrame(function(){layer.classList.add('is-open');panel.focus({preventScroll:true});fade();});applyFilter();}
function close(){layer.classList.remove('is-open');btn.setAttribute('aria-expanded','false');document.body.classList.remove('baza-helper-tips-open');window.setTimeout(function(){layer.hidden=true;},reduce?0:260);if(lastFocus&&lastFocus.focus)lastFocus.focus({preventScroll:true});}
btn.addEventListener('click',function(){if(layer.classList.contains('is-open'))close();else open();});
document.addEventListener('keydown',function(e){if(layer.hidden)return;if(e.key==='Escape'){e.preventDefault();close();return;}if(e.key==='Tab'){var f=panel.querySelectorAll('a[href],button:not([hidden]):not([disabled])');f=Array.prototype.filter.call(f,function(x){return x.offsetParent!==null;});if(!f.length)return;var first=f[0],last=f[f.length-1];if(e.shiftKey&&(document.activeElement===first||document.activeElement===panel)){e.preventDefault();last.focus();}else if(!e.shiftKey&&document.activeElement===last){e.preventDefault();first.focus();}}});
})();
JS;
	}

	public static function ajax(): void {
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( ! self::allowed() ) {
			wp_send_json_error( null, 403 );
		}
		$do     = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$id     = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
		$told   = self::told();
		$closed = Tips::closed();
		if ( 'read' === $do && isset( $told[ $id ] ) ) {
			$closed[] = $id;
		} elseif ( 'all' === $do ) {
			$closed = array_merge( $closed, array_keys( $told ) );
		}
		$closed = array_values( array_unique( array_map( 'strval', $closed ) ) );
		update_user_meta( get_current_user_id(), 'baza_helper_tips_closed', $closed );
		wp_send_json_success( array( 'unread' => count( array_diff( array_keys( $told ), $closed ) ) ) );
	}
}

TipsPanel::boot();
