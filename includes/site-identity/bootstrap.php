<?php
namespace BazaHelper\SiteIdentity;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
const OPTION = 'baza_helper_site_identity';
const ICONS  = 'baza_helper_site_icon_assets';
foreach ( array( 'svg', 'generator', 'manager' ) as $part ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Local variable in an included template.
	require_once __DIR__ . '/' . $part . '.php'; }
Manager::boot();
