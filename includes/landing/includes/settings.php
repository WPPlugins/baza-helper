<?php
namespace BazaHelper\Landing;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
final class Settings {
	public static function defaults(): array {
		return array(
			'page_id'   => 0,
			'seo'       => array(
				'ownership'           => 'auto',
				'title'               => '',
				'focus_keyword'       => '',
				'description'         => '',
				'canonical'           => '',
				'noindex'             => false,
				'nofollow'            => false,
				'noarchive'           => false,
				'nosnippet'           => false,
				'noimageindex'        => false,
				'max_snippet'         => '',
				'max_image_preview'   => '',
				'max_video_preview'   => '',
				'og_title'            => '',
				'og_description'      => '',
				'og_image'            => 0,
				'og_alt'              => '',
				'og_type'             => 'website',
				'twitter_title'       => '',
				'twitter_description' => '',
				'twitter_image'       => 0,
				'twitter_card'        => 'summary_large_image',
				'google_verify'       => '',
				'bing_verify'         => '',
				'pinterest_verify'    => '',
				'custom_verify_name'  => '',
				'custom_verify_value' => '',
				'schema'              => array(),
			),
			'analytics' => array(
				'enabled'          => false,
				'delivery'         => 'direct',
				'ga4_enabled'      => false,
				'ga4_id'           => '',
				'ga4_in_gtm'       => false,
				'enhanced'         => true,
				'gtm_enabled'      => false,
				'gtm_id'           => '',
				'meta_enabled'     => false,
				'meta_id'          => '',
				'clarity_enabled'  => false,
				'clarity_id'       => '',
				'ads_id'           => '',
				'ads_label'        => '',
				'ads_events'       => array(),
				'meta_events'      => array(),
				'consent_required' => true,
				'google_early'     => false,
				'gtm_category'     => 'marketing',
				'debug'            => false,
				'scroll'           => false,
				'forms'            => false,
				'attribution'      => false,
				'delay_load'       => true,
				'delay_granted'    => true,
				'idle_load'        => true,
				'custom_scripts'   => array(),
			),
			'cookie'    => \BazaHelper\CookieBanner::defaults(),
		);
	}
	public static function boot(): void {
		add_action(
			'admin_init',
			static function (): void {
				register_setting(
					'baza_helper_landing_group',
					OPTION,
					array(
						'type'              => 'array',
						'sanitize_callback' => array( self::class, 'sanitize' ),
						'default'           => self::defaults(),
					)
				);
			}
		);
	}
	public static function sanitize( $input ): array {
		$input          = is_array( $input ) ? $input : array();
		$out            = self::defaults();
		$out['page_id'] = absint( $input['page_id'] ?? ( get_option( OPTION, array() )['page_id'] ?? 0 ) );
		$seo            = is_array( $input['seo'] ?? null ) ? $input['seo'] : (array) ( get_option( OPTION, array() )['seo'] ?? array() );
		if ( ( $input['_scope'] ?? '' ) === 'site' ) {
			$seo = array_replace( (array) ( get_option( OPTION, array() )['seo'] ?? array() ), $seo ); }
		foreach ( $out['seo'] as $key => $default ) {
			if ( is_bool( $default ) ) {
				$out['seo'][ $key ] = ! empty( $seo[ $key ] ); } elseif ( ! is_array( $default ) ) {
				$out['seo'][ $key ] = text( $seo[ $key ] ?? $default ); }
		}
		foreach ( array( 'og_image', 'twitter_image' ) as $key ) {
			$out['seo'][ $key ] = absint( $seo[ $key ] ?? 0 ); }
		$out['seo']['canonical'] = esc_url_raw( text( $seo['canonical'] ?? '' ), array( 'http', 'https' ) );
		foreach ( array(
			'ownership'         => array( 'auto', 'external', 'ours' ),
			'og_type'           => array( 'website', 'article', 'profile' ),
			'twitter_card'      => array( 'summary', 'summary_large_image' ),
			'max_image_preview' => array( '', 'none', 'standard', 'large' ),
		) as $key => $values ) {
			if ( ! in_array( $out['seo'][ $key ], $values, true ) ) {
				$out['seo'][ $key ] = self::defaults()['seo'][ $key ]; }
		}
		foreach ( array( 'max_snippet', 'max_video_preview' ) as $key ) {
			$out['seo'][ $key ] = ( $seo[ $key ] ?? '' ) === '' ? '' : (string) max( -1, (int) $seo[ $key ] ); }
		$name = $out['seo']['custom_verify_name'];
		if ( ! preg_match( '/^[a-z0-9_-]{1,80}$/i', $name ) || in_array( strtolower( $name ), array( 'robots', 'description', 'keywords', 'google-site-verification', 'msvalidate.01', 'p:domain_verify' ), true ) ) {
			$out['seo']['custom_verify_name'] = ''; }
		$out['seo']['schema'] = Schema::sanitize( $seo['schema'] ?? array() );
		// The cookie banner has its own group; a save that does not post it (page SEO, verification only) keeps what is stored.
		$out['cookie'] = is_array( $input['cookie'] ?? null )
			? \BazaHelper\CookieBanner::sanitize( $input['cookie'] )
			: array_replace( \BazaHelper\CookieBanner::defaults(), (array) ( get_option( OPTION, array() )['cookie'] ?? array() ) );
		$analytics            = is_array( $input['analytics'] ?? null ) ? $input['analytics'] : array();
		foreach ( $out['analytics'] as $key => $default ) {
			if ( is_bool( $default ) ) {
				$out['analytics'][ $key ] = ! empty( $analytics[ $key ] ); } elseif ( ! is_array( $default ) ) {
				$out['analytics'][ $key ] = text( $analytics[ $key ] ?? $default ); }
		}
		foreach ( array(
			'ga4_id'     => '/^G-[A-Z0-9]{4,20}$/',
			'gtm_id'     => '/^GTM-[A-Z0-9]{4,20}$/',
			'meta_id'    => '/^[0-9]{5,25}$/',
			'clarity_id' => '/^[a-z0-9]{4,30}$/i',
			'ads_id'     => '/^AW-[0-9]{5,20}$/',
			'ads_label'  => '/^[a-zA-Z0-9_-]{1,100}$/',
		) as $key => $pattern ) {
			if ( $out['analytics'][ $key ] && ! preg_match( $pattern, $out['analytics'][ $key ] ) ) {
				$out['analytics'][ $key ] = '';
				/* translators: placeholder values (names, counts, URLs). */
				add_settings_error( OPTION, $key, sprintf( __( 'Invalid tracking identifier: %s', 'baza-helper' ), $key ) ); }
		}
		if ( ! in_array( $out['analytics']['delivery'], array( 'direct', 'gtm' ), true ) ) {
			$out['analytics']['delivery'] = 'direct'; }
		if ( ! in_array( $out['analytics']['gtm_category'], array( 'analytics', 'marketing' ), true ) ) {
			$out['analytics']['gtm_category'] = 'marketing'; }
		foreach ( is_string( $analytics['ads_events'] ?? null ) ? array_map( 'trim', explode( ',', $analytics['ads_events'] ) ) : (array) ( $analytics['ads_events'] ?? array() ) as $event ) {
			if ( preg_match( '/^[a-z][a-z0-9_]{0,39}$/', text( $event ) ) ) {
				$out['analytics']['ads_events'][] = text( $event ); }
		}
		$allowed_meta = array( 'Lead', 'Contact', 'Schedule', 'Purchase', 'ViewContent', 'CompleteRegistration' );
		$meta_events  = isset( $analytics['meta_events_json'] ) ? json_decode( is_string( $analytics['meta_events_json'] ) ? $analytics['meta_events_json'] : '', true ) : ( $analytics['meta_events'] ?? array() );
		if ( ! is_array( $meta_events ) ) {
			$meta_events = settings()['analytics']['meta_events'];
			add_settings_error( OPTION, 'meta_events', __( 'Meta event mappings must be a valid JSON object.', 'baza-helper' ) ); }
		foreach ( $meta_events as $event => $meta ) {
			if ( preg_match( '/^[a-z][a-z0-9_]{0,39}$/', (string) $event ) && in_array( $meta, $allowed_meta, true ) ) {
				$out['analytics']['meta_events'][ $event ] = $meta; }
		}
		return $out;
	}
}
