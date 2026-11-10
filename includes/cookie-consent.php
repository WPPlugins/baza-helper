<?php
/** Visitor-facing controls for the existing Universal Landing consent API. */
if ( ! defined( 'ABSPATH' ) ) {
	exit; }

require_once __DIR__ . '/cookie-banner.php';

function baza_helper_cookie_consent_enabled(): bool {
	if ( \BazaHelper\Modules::paused() ) {
		return false; }
	if ( ! function_exists( '\BazaHelper\Landing\settings' ) ) {
		return false; }
	$settings  = \BazaHelper\Landing\settings();
	$analytics = $settings['analytics'] ?? array();
	return ! empty( $analytics['enabled'] ) && ! empty( $analytics['consent_required'] ) && ! empty( $settings['cookie']['enabled'] );
}

add_action(
	'wp_enqueue_scripts',
	static function (): void {
		if ( ! baza_helper_cookie_consent_enabled() ) {
			return; }
		\BazaHelper\Assets::front( 'cookie-consent' );
	},
	30
);

add_action(
	'wp_footer',
	static function (): void {
		if ( ! baza_helper_cookie_consent_enabled() ) {
			return; }
		$cookie  = \BazaHelper\Landing\settings()['cookie'];
		$t       = \BazaHelper\CookieBanner::texts( $cookie );
		$privacy = '' !== $cookie['privacy_url'] ? $cookie['privacy_url'] : (string) get_privacy_policy_url();
		$icon    = baza_helper_ui_icon( 'finger-scan', 20 );

		// An icon that has rules (after a scroll depth, only on some sections) is in the page from the first paint, already transparent (`is-away`):
		// the script fades it in when its rules allow, so it never flashes at load. One that is never shown stays `hidden`; one that is always
		// shown is made visible by the script at once.
		$mode    = (string) ( $cookie['icon_visibility'] ?? 'always' );
		$delayed = 'never' !== $mode && ( 'rules' === $mode || (int) ( $cookie['icon_after'] ?? 0 ) > 0 || '' !== trim( (string) ( $cookie['icon_show_sections'] ?? '' ) ) || '' !== trim( (string) ( $cookie['icon_hide_sections'] ?? '' ) ) );
		?>
	<div class="baza-helper-cookie" id="baza-helper-cookie" data-position="<?php echo esc_attr( $cookie['position'] ); ?>" data-start="<?php echo esc_attr( $cookie['start'] ); ?>"<?php foreach ( \BazaHelper\CookieBanner::icon_attributes( $cookie ) as $baza_helper_attr => $baza_helper_value ) { echo ' ' . esc_attr( $baza_helper_attr ) . '="' . esc_attr( $baza_helper_value ) . '"'; } ?> style="<?php echo esc_attr( \BazaHelper\CookieBanner::style( $cookie ) ); ?>">
		<section class="baza-helper-cookie__box" id="theme-cookie-consent" role="dialog" aria-labelledby="baza-helper-cookie-title" hidden>
			<div class="baza-helper-cookie__head">
				<h2 class="baza-helper-cookie__title" id="baza-helper-cookie-title"><?php echo esc_html( $t['title'] ); ?></h2>
				<a href="#" role="button" class="baza-helper-cookie__min" data-cookie-action="minimize" aria-label="<?php echo esc_attr( $t['icon'] ); ?>">
					<?php echo wp_kses( baza_helper_ui_icon( 'close', 12 ), baza_helper_allowed_html() ); ?>
				</a>
			</div>
			<p class="baza-helper-cookie__text"><?php echo esc_html( $t['text'] ); ?>
				<?php if ( $privacy ) : ?>
					<a href="<?php echo esc_url( $privacy ); ?>"><?php echo esc_html( $t['privacy'] ); ?></a>
				<?php endif; ?>
			</p>
			<div class="baza-helper-cookie__options">
				<label class="baza-helper-cookie__option"><span><?php echo esc_html( $t['necessary'] ); ?></span><input type="checkbox" class="baza-helper-cookie__switch" checked disabled></label>
				<label class="baza-helper-cookie__option"><span><?php echo esc_html( $t['analytics'] ); ?></span><input type="checkbox" class="baza-helper-cookie__switch" name="theme-cookie-analytics"<?php checked( ! empty( $cookie['analytics_default'] ) ); ?>></label>
				<label class="baza-helper-cookie__option"><span><?php echo esc_html( $t['marketing'] ); ?></span><input type="checkbox" class="baza-helper-cookie__switch" name="theme-cookie-marketing"<?php checked( ! empty( $cookie['marketing_default'] ) ); ?>></label>
			</div>
			<div class="baza-helper-cookie__actions">
				<a href="#" role="button" class="baza-helper-cookie__btn" data-cookie-action="reject"><?php echo esc_html( $t['reject'] ); ?></a>
				<a href="#" role="button" class="baza-helper-cookie__btn" data-cookie-action="save"><?php echo esc_html( $t['save'] ); ?></a>
				<a href="#" role="button" class="baza-helper-cookie__btn is-primary" data-cookie-action="accept"><?php echo esc_html( $t['accept'] ); ?></a>
			</div>
		</section>
		<a href="#" role="button" class="baza-helper-cookie__icon<?php echo $delayed ? ' is-away' : ''; ?>" data-cookie-open aria-label="<?php echo esc_attr( $t['icon'] ); ?>"<?php echo $delayed ? '' : ' hidden'; ?>><?php echo wp_kses( $icon, baza_helper_allowed_html() ); ?></a>
	</div>
		<?php
	},
	5
);
