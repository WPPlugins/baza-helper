<?php
/**
 * A Pro tool's tab without the licence: the shared template with the tool's screenshot, points and links.
 *
 * @package BazaHelper
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
\BazaHelper\ProTeaser::render( (string) $baza_helper_inner_key );
