<?php
namespace BazaHelper\Landing;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
final class Schema {
	private static $faq         = array();
	private static $breadcrumbs = array();
	public const TYPES          = array( 'WebSite', 'WebPage', 'Organization', 'LocalBusiness', 'ProfessionalService', 'FAQPage', 'Service', 'Product', 'Offer', 'Person', 'ImageObject', 'VideoObject', 'BreadcrumbList' );
	public const FIELDS         = array( 'key', 'name', 'legalName', 'description', 'url', 'logo', 'image', 'telephone', 'email', 'streetAddress', 'addressLocality', 'addressRegion', 'postalCode', 'addressCountry', 'latitude', 'longitude', 'openingHours', 'priceRange', 'currenciesAccepted', 'paymentAccepted', 'sameAs', 'price', 'priceCurrency', 'availability', 'contentUrl', 'embedUrl', 'thumbnailUrl', 'uploadDate', 'width', 'height', 'provider', 'itemOffered' );
	public static function sanitize( $nodes ): array {
		$out = array();
		foreach ( array_slice( is_array( $nodes ) ? $nodes : array(), 0, 40 ) as $node ) {
			if ( ! is_array( $node ) || ! in_array( $node['type'] ?? '', self::TYPES, true ) ) {
				continue; }
			$clean = array(
				'type'    => $node['type'],
				'enabled' => ! empty( $node['enabled'] ),
			);
			foreach ( self::FIELDS as $key ) {
				$clean[ $key ] = text( $node[ $key ] ?? '' ); }
			foreach ( array( 'sameAs', 'openingHours', 'description' ) as $key ) {
				$clean[ $key ] = sanitize_textarea_field( $node[ $key ] ?? '' ); }
			foreach ( array( 'url', 'logo', 'image', 'contentUrl', 'embedUrl', 'thumbnailUrl' ) as $key ) {
				$clean[ $key ] = esc_url_raw( $clean[ $key ], array( 'http', 'https' ) ); }
			$clean['email'] = sanitize_email( $clean['email'] );
			$clean['key']   = machine_id( $clean['key'] );
			$out[]          = $clean;
		}
		return $out;
	}
	public static function record_faq( array $rows ): void {
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue; }
			$question = is_scalar( $row['question'] ?? '' ) ? trim( wp_check_invalid_utf8( (string) ( $row['question'] ?? '' ) ) ) : '';
			$answer   = wp_kses_post( $row['answer'] ?? '' );
			if ( $question !== '' && trim( wp_strip_all_tags( $answer ) ) !== '' ) {
				self::$faq[ sha1( $question . $answer ) ] = array(
					'question' => $question,
					'answer'   => $answer,
				); }
		}
	}
	public static function record_breadcrumbs( array $items ): void {
		self::$breadcrumbs = $items; }
	public static function errors( array $n ): array {
		$type     = $n['type'] ?? '';
		$errors   = array();
		$required = array(
			'WebSite'             => array( 'name', 'url' ),
			'WebPage'             => array( 'name', 'url' ),
			'Organization'        => array( 'name', 'url' ),
			'LocalBusiness'       => array( 'name', 'url', 'streetAddress', 'addressLocality', 'addressCountry' ),
			'ProfessionalService' => array( 'name', 'url', 'streetAddress', 'addressLocality', 'addressCountry' ),
			'Service'             => array( 'name', 'description' ),
			'Product'             => array( 'name', 'image' ),
			'Offer'               => array( 'price', 'priceCurrency', 'url' ),
			'Person'              => array( 'name' ),
			'ImageObject'         => array( 'contentUrl', 'width', 'height' ),
			'VideoObject'         => array( 'name', 'description', 'thumbnailUrl', 'uploadDate' ),
		);
		foreach ( $required[ $type ] ?? array() as $field ) {
			if ( ! isset( $n[ $field ] ) || '' === trim( (string) $n[ $field ] ) ) {
				$errors[] = $field . ' is required'; }
		}
		if ( ! empty( $n['priceCurrency'] ) && ! preg_match( '/^[A-Z]{3}$/', $n['priceCurrency'] ) ) {
			$errors[] = 'priceCurrency must be a three-letter code'; }
		if ( ( $n['price'] ?? '' ) !== '' && ( ! is_numeric( $n['price'] ) || (float) $n['price'] < 0 ) ) {
			$errors[] = 'price must be non-negative'; }
		foreach ( array( 'width', 'height' ) as $key ) {
			if ( ( $n[ $key ] ?? '' ) !== '' && ( ! ctype_digit( (string) $n[ $key ] ) || (int) $n[ $key ] < 1 ) ) {
				$errors[] = $key . ' must be positive'; }
		}
		foreach ( array(
			'latitude'  => 90,
			'longitude' => 180,
		) as $key => $limit ) {
			if ( ( $n[ $key ] ?? '' ) !== '' && ( ! is_numeric( $n[ $key ] ) || abs( (float) $n[ $key ] ) > $limit ) ) {
				$errors[] = $key . ' is invalid'; }
		}
		if ( ! empty( $n['uploadDate'] ) && ! preg_match( '/^\d{4}-\d{2}-\d{2}(T\d{2}:\d{2}:\d{2}(Z|[+-]\d{2}:\d{2}))?$/', $n['uploadDate'] ) ) {
			$errors[] = 'uploadDate must be an ISO date or timestamp'; }
		if ( ! empty( $n['openingHours'] ) && ! preg_match( '/^(Mo|Tu|We|Th|Fr|Sa|Su)([-,](Mo|Tu|We|Th|Fr|Sa|Su))* \d{2}:\d{2}-\d{2}:\d{2}(\n(Mo|Tu|We|Th|Fr|Sa|Su)([-,](Mo|Tu|We|Th|Fr|Sa|Su))* \d{2}:\d{2}-\d{2}:\d{2})*$/', $n['openingHours'] ) ) {
			$errors[] = 'openingHours: one Schema.org day/time range per line'; }
		if ( ! empty( $n['uploadDate'] ) ) {
			$date = date_parse( $n['uploadDate'] );
			if ( $date['error_count'] || $date['warning_count'] ) {
				$errors[] = 'uploadDate is not a real date'; }
		}
		if ( ( ( $n['latitude'] ?? '' ) !== '' ) !== ( ( $n['longitude'] ?? '' ) !== '' ) ) {
			$errors[] = 'geo requires both latitude and longitude'; }
		if ( ! empty( $n['openingHours'] ) ) {
			preg_match_all( '/(\d{2}):(\d{2})/', $n['openingHours'], $times, PREG_SET_ORDER );
			foreach ( $times as $time ) {
				if ( (int) $time[1] > 24 || (int) $time[2] > 59 || ( (int) $time[1] === 24 && (int) $time[2] !== 0 ) ) {
					$errors[] = 'openingHours contains an invalid time';
					break; }
			}
		}
		return $errors;
	}
	public static function graph( string $canonical ): array {
		$graph = array();
		$keys  = array();
		foreach ( settings()['seo']['schema'] as $n ) {
			if ( empty( $n['enabled'] ) || self::errors( $n ) ) {
				continue; }
			$type = $n['type'];
			$key  = $n['key'] ?: strtolower( $type );
			if ( isset( $keys[ $key ] ) ) {
				continue; }
			$node = array(
				'@type' => $type,
				'@id'   => strtok( $canonical, '#' ) . '#' . $key,
			);
			if ( 'FAQPage' === $type ) {
				if ( ! self::$faq ) {
					continue; }
				$node['mainEntity'] = array_map(
					static function ( $row ) {
						return array(
							'@type'          => 'Question',
							'name'           => $row['question'],
							'acceptedAnswer' => array(
								'@type' => 'Answer',
								'text'  => $row['answer'],
							),
						);
					},
					array_values( self::$faq )
				);
			} elseif ( 'BreadcrumbList' === $type ) {
				$crumbs = apply_filters( 'baza_helper_visible_breadcrumbs', self::$breadcrumbs ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Third-party or core hook.
				if ( count( $crumbs ) < 2 ) {
					continue; }
				$node['itemListElement'] = array();
				foreach ( $crumbs as $index => $crumb ) {
					if ( empty( $crumb['name'] ) || empty( $crumb['url'] ) ) {
						continue;
					} $node['itemListElement'][] = array(
						'@type'    => 'ListItem',
						'position' => $index + 1,
						'name'     => text( $crumb['name'] ),
						'item'     => esc_url_raw( $crumb['url'] ),
					); }
				if ( count( $node['itemListElement'] ) < 2 ) {
					continue; }
			} else {
				foreach ( array( 'name', 'legalName', 'description', 'url', 'logo', 'image', 'telephone', 'email', 'priceRange', 'currenciesAccepted', 'paymentAccepted', 'price', 'priceCurrency', 'contentUrl', 'embedUrl', 'thumbnailUrl', 'uploadDate' ) as $field ) {
					if ( ( $n[ $field ] ?? '' ) !== '' ) {
						$node[ $field ] = $n[ $field ]; }
				}
				foreach ( array( 'width', 'height' ) as $field ) {
					if ( ! empty( $n[ $field ] ) ) {
						$node[ $field ] = (int) $n[ $field ]; }
				}
				if ( ! empty( $n['streetAddress'] ) ) {
					$node['address'] = array( '@type' => 'PostalAddress' );
					foreach ( array( 'streetAddress', 'addressLocality', 'addressRegion', 'postalCode', 'addressCountry' ) as $field ) {
						if ( ! empty( $n[ $field ] ) ) {
							$node['address'][ $field ] = $n[ $field ]; }
					}
				}
				if ( ( $n['latitude'] ?? '' ) !== '' && ( $n['longitude'] ?? '' ) !== '' ) {
					$node['geo'] = array(
						'@type'     => 'GeoCoordinates',
						'latitude'  => (float) $n['latitude'],
						'longitude' => (float) $n['longitude'],
					); }
				if ( ! empty( $n['openingHours'] ) ) {
					$node['openingHours'] = preg_split( '/\r?\n/', $n['openingHours'] ); }
				if ( ! empty( $n['sameAs'] ) ) {
					$node['sameAs'] = array_values( array_filter( array_map( 'esc_url_raw', preg_split( '/\r?\n/', $n['sameAs'] ) ) ) ); }
				if ( in_array( $n['availability'] ?? '', array( 'InStock', 'OutOfStock', 'PreOrder', 'LimitedAvailability' ), true ) ) {
					$node['availability'] = 'https://schema.org/' . $n['availability']; }
				foreach ( array( 'provider', 'itemOffered' ) as $field ) {
					if ( ! empty( $n[ $field ] ) ) {
						$node[ $field ] = array( '@id' => strtok( $canonical, '#' ) . '#' . machine_id( $n[ $field ] ) ); }
				}
			}
			$keys[ $key ] = true;
			$graph[]      = $node;
		}
		$ids = array_column( $graph, '@id' );
		foreach ( $graph as &$node ) {
			foreach ( array( 'provider', 'itemOffered' ) as $field ) {
				if ( isset( $node[ $field ]['@id'] ) && ! in_array( $node[ $field ]['@id'], $ids, true ) ) {
					unset( $node[ $field ] ); }
			}
			if ( $node['@type'] === 'WebPage' && in_array( $canonical . '#website', $ids, true ) ) {
				$node['isPartOf'] = array( '@id' => $canonical . '#website' ); }
		}
		unset( $node );
		return self::offers_into_products( $graph );
	}

	/**
	 * An Offer whose `itemOffered` is a Product of the same page becomes the `offers` of that Product (and leaves the top level): Google asks a
	 * Product for "offers", "review" or "aggregateRating", and an Offer that only points at the Product does not count.
	 *
	 * @param array<int,array<string,mixed>> $graph The nodes.
	 * @return array<int,array<string,mixed>>
	 */
	private static function offers_into_products( array $graph ): array {
		$products = array();

		foreach ( $graph as $at => $node ) {
			if ( 'Product' === ( $node['@type'] ?? '' ) && ! empty( $node['@id'] ) ) {
				$products[ $node['@id'] ] = $at;
			}
		}

		if ( ! $products ) {
			return $graph;
		}

		foreach ( $graph as $at => $node ) {
			$target = $node['itemOffered']['@id'] ?? '';

			if ( 'Offer' !== ( $node['@type'] ?? '' ) || '' === $target || ! isset( $products[ $target ] ) || empty( $node['price'] ) ) {
				continue;
			}

			$offer = $node;
			unset( $offer['itemOffered'] );
			$have = $graph[ $products[ $target ] ]['offers'] ?? null;

			if ( null === $have ) {
				$graph[ $products[ $target ] ]['offers'] = $offer;
			} else {
				$list   = isset( $have[0] ) ? $have : array( $have );
				$list[] = $offer;
				$graph[ $products[ $target ] ]['offers'] = $list;
			}

			unset( $graph[ $at ] );
		}

		return array_values( $graph );
	}
}

add_action( 'baza_helper_visible_faq', array( Schema::class, 'record_faq' ) );
