<?php
/**
 * Activity tab: what Baza Helper does on this site right now and what it does not. The content is built by BazaHelper\Activity.
 *
 * @package BazaHelper
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

\BazaHelper\Activity::render();
