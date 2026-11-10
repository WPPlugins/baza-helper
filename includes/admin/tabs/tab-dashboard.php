<?php
/**
 * Baza Helper dashboard: every tool, what it is, how it is doing, on / off. The markup lives in dashboard-view.php.
 *
 * @package BazaHelper
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

\BazaHelper\ReviewNotice::render();
\BazaHelper\Tips::render();
?>
<div class="baza-helper-landing-admin baza-helper-dashboard" id="baza-helper-dashboard">
	<?php echo wp_kses( baza_helper_dashboard_body(), baza_helper_allowed_html() ); ?>
</div>
