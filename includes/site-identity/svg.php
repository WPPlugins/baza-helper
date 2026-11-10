<?php
namespace BazaHelper\SiteIdentity;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/** Static vector artwork only. Rebuild the XML rather than storing the supplied document. */
final class Svg {
	private const NS    = 'http://www.w3.org/2000/svg';
	private const TAGS  = array( 'svg', 'g', 'path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon', 'defs', 'linearGradient', 'radialGradient', 'stop', 'clipPath', 'mask', 'filter', 'feFlood', 'feBlend', 'feGaussianBlur', 'feOffset', 'feColorMatrix', 'feComposite', 'feMerge', 'feMergeNode' );
	private const ATTRS = array( 'id', 'viewBox', 'x', 'y', 'x1', 'y1', 'x2', 'y2', 'cx', 'cy', 'r', 'rx', 'ry', 'width', 'height', 'd', 'points', 'transform', 'gradientTransform', 'gradientUnits', 'clipPathUnits', 'fill', 'stroke', 'color', 'fill-rule', 'clip-rule', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'stroke-miterlimit', 'stroke-dasharray', 'stroke-dashoffset', 'opacity', 'fill-opacity', 'stroke-opacity', 'offset', 'stop-color', 'stop-opacity', 'clip-path', 'preserveAspectRatio', 'mask', 'maskUnits', 'maskContentUnits', 'mask-type', 'filter', 'filterUnits', 'primitiveUnits', 'color-interpolation-filters', 'flood-color', 'flood-opacity', 'result', 'mode', 'in', 'in2', 'stdDeviation', 'dx', 'dy', 'values', 'type', 'operator', 'k1', 'k2', 'k3', 'k4' );
	public static function sanitize( string $xml ) {
		if ( ! class_exists( '\DOMDocument' ) || strlen( $xml ) > 262144 || preg_match( '/<!\s*(DOCTYPE|ENTITY)/i', $xml ) ) {
			return self::error(); }
		$before = libxml_use_internal_errors( true );
		$source = new \DOMDocument();
		try {
			$valid = $source->loadXML( $xml, LIBXML_NONET | LIBXML_NOBLANKS ); } finally {
			libxml_clear_errors();
			libxml_use_internal_errors( $before ); }
			if ( ! $valid || $source->doctype || ! $source->documentElement || $source->documentElement->localName !== 'svg' ) {
				return self::error(); }
			$target = new \DOMDocument( '1.0', 'UTF-8' );
			$count  = 0;
			try {
				$copy = static function ( \DOMElement $node, int $depth ) use ( &$copy, &$count, $target ): \DOMElement {
					if ( ++$count > 2048 || $depth > 24 || ! in_array( $node->localName, self::TAGS, true ) || ! in_array( $node->namespaceURI, array( null, '', self::NS ), true ) ) {
						throw new \RuntimeException(); }
					$out        = $target->createElementNS( self::NS, $node->localName );
					$attributes = array();
					foreach ( $node->attributes as $attribute ) {
						if ( $attribute->namespaceURI === 'http://www.w3.org/2000/xmlns/' || in_array( $attribute->name, array( 'version', 'baseProfile', 'xml:space' ), true ) ) {
							continue; }
						if ( in_array( $attribute->name, array( 'width', 'height' ), true ) && $node->localName === 'svg' && $node->hasAttribute( 'viewBox' ) ) {
							continue; }
						if ( $attribute->name === 'style' ) {
							foreach ( explode( ';', $attribute->value ) as $rule ) {
								if ( trim( $rule ) === '' ) {
									continue; }
								$pair = explode( ':', $rule, 2 );
								if ( count( $pair ) !== 2 ) {
									throw new \RuntimeException(); }
								$attributes[ trim( $pair[0] ) ] = trim( $pair[1] );
							}
						} else {
							$attributes[ $attribute->name ] = $attribute->value; }
					}
					foreach ( $attributes as $name => $value ) {
						if ( ! in_array( $name, self::ATTRS, true ) || ! self::attribute( $name, $value ) ) {
							throw new \RuntimeException(); }
						$out->setAttribute( $name, $value );
					}
					foreach ( $node->childNodes as $child ) {
						if ( $child instanceof \DOMElement ) {
							if ( in_array( $child->localName, array( 'title', 'desc', 'metadata' ), true ) ) {
								continue; }
							$out->appendChild( $copy( $child, $depth + 1 ) );
						} elseif ( $child->nodeType === XML_TEXT_NODE && trim( $child->nodeValue ) !== '' ) {
							throw new \RuntimeException(); } elseif ( ! in_array( $child->nodeType, array( XML_TEXT_NODE, XML_COMMENT_NODE ), true ) ) {
												throw new \RuntimeException(); }
					}
					return $out;
				};
				$root = $copy( $source->documentElement, 0 );
				$target->appendChild( $root );
				if ( ! $root->hasAttribute( 'viewBox' ) ) {
					$width  = (float) $root->getAttribute( 'width' );
					$height = (float) $root->getAttribute( 'height' );
					if ( $width <= 0 || $height <= 0 ) {
						throw new \RuntimeException(); }
					$root->setAttribute( 'viewBox', '0 0 ' . $width . ' ' . $height );
				}
				$box = preg_split( '/[\s,]+/', trim( $root->getAttribute( 'viewBox' ) ) );
				if ( count( $box ) !== 4 || (float) $box[2] <= 0 || (float) $box[3] <= 0 ) {
					throw new \RuntimeException(); }
				$root->setAttribute( 'width', '512' );
				$root->setAttribute( 'height', '512' );
				$root->setAttribute( 'preserveAspectRatio', 'xMidYMid meet' );
				$root->removeAttribute( 'x' );
				$root->removeAttribute( 'y' );
				return $target->saveXML( $root );
			} catch ( \Throwable $error ) {
				return self::error(); }
	}
	private static function attribute( string $name, string $value ): bool {
		if ( strlen( $value ) > 50000 ) {
			return false; }
		if ( ! in_array( $name, array( 'id', 'fill', 'stroke', 'color', 'stop-color', 'flood-color', 'clip-path', 'mask', 'filter', 'result', 'in', 'in2' ), true ) && preg_match_all( '/[-+]?(?:\d*\.\d+|\d+\.?\d*)(?:[eE][-+]?\d+)?/', $value, $numbers ) ) {
			foreach ( $numbers[0] as $number ) {
				if ( ! is_finite( (float) $number ) || abs( (float) $number ) > 1000000 ) {
					return false; }
			}
		}
		if ( in_array( $name, array( 'fill', 'stroke', 'color', 'stop-color', 'flood-color' ), true ) ) {
			return (bool) preg_match( '/^(?:none|currentColor|#[a-f0-9]{3,8}|[a-z]{1,24}|(?:rgb|rgba|hsl|hsla)\([\d\s.,%+\/-]+\)|url\(#[a-zA-Z_][\w-]*\))$/i', $value );
		}
		if ( in_array( $name, array( 'clip-path', 'mask', 'filter' ), true ) ) {
			return (bool) preg_match( '/^(?:none|url\(#[a-zA-Z_][\w-]*\))$/', $value ); }
		if ( $name === 'id' ) {
			return (bool) preg_match( '/^[a-zA-Z_][\w-]{0,79}$/', $value ); }
		if ( $name === 'd' ) {
			return (bool) preg_match( '/^[MmZzLlHhVvCcSsQqTtAaEe\d\s.,+\-]+$/', $value ); }
		if ( in_array( $name, array( 'transform', 'gradientTransform' ), true ) ) {
			return (bool) preg_match( '/^(?:(?:matrix|translate|scale|rotate|skewX|skewY)\([\d\s.,eE+\-]+\)\s*)+$/', $value ); }
		if ( in_array( $name, array( 'fill-rule', 'clip-rule' ), true ) ) {
			return in_array( $value, array( 'nonzero', 'evenodd' ), true ); }
		if ( $name === 'stroke-linecap' ) {
			return in_array( $value, array( 'butt', 'round', 'square' ), true ); }
		if ( $name === 'stroke-linejoin' ) {
			return in_array( $value, array( 'miter', 'round', 'bevel' ), true ); }
		if ( in_array( $name, array( 'gradientUnits', 'clipPathUnits', 'maskUnits', 'maskContentUnits', 'filterUnits', 'primitiveUnits' ), true ) ) {
			return in_array( $value, array( 'userSpaceOnUse', 'objectBoundingBox' ), true ); }
		// Static effects only: a mask, a blur, a flood, a blend. Each value is from a short list or a local id; the blur is capped so a file cannot make the page slow.
		if ( $name === 'mask-type' ) {
			return in_array( $value, array( 'luminance', 'alpha' ), true ); }
		if ( $name === 'color-interpolation-filters' ) {
			return in_array( $value, array( 'sRGB', 'linearRGB', 'auto' ), true ); }
		if ( in_array( $name, array( 'result', 'in', 'in2' ), true ) ) {
			return (bool) preg_match( '/^(?:SourceGraphic|SourceAlpha|[a-zA-Z_][\w-]{0,79})$/', $value ); }
		if ( $name === 'mode' ) {
			return in_array( $value, array( 'normal', 'multiply', 'screen', 'darken', 'lighten' ), true ); }
		if ( $name === 'type' ) {
			return in_array( $value, array( 'matrix', 'saturate', 'hueRotate', 'luminanceToAlpha' ), true ); }
		if ( $name === 'operator' ) {
			return in_array( $value, array( 'over', 'in', 'out', 'atop', 'xor', 'arithmetic' ), true ); }
		if ( $name === 'stdDeviation' ) {
			return (bool) preg_match( '/^\d{1,3}(?:\.\d+)?(?:\s+\d{1,3}(?:\.\d+)?)?$/', $value ) && max( array_map( 'floatval', preg_split( '/\s+/', $value ) ) ) <= 100; }
		if ( $name === 'preserveAspectRatio' ) {
			return (bool) preg_match( '/^(?:none|x(?:Min|Mid|Max)Y(?:Min|Mid|Max)(?:\s+(?:meet|slice))?)$/', $value ); }
		return (bool) preg_match( '/^[\d\s.,eE%+\-]+$/', $value );
	}
	private static function error(): \WP_Error {
		return new \WP_Error( 'icon_svg', __( 'Use a static SVG with paths and shapes. Scripts, external resources, embedded images and text are not supported. Convert text to paths before uploading.', 'baza-helper' ) ); }
	public static function variant( string $xml, array $settings, string $mode ): string {
		$document = new \DOMDocument();
		$document->loadXML( $xml, LIBXML_NONET );
		$root = $document->documentElement;
		if ( $settings['svg_recolor'] ) {
			$color = $settings[ 'svg_color_' . $mode ];
			if ( $root->getAttribute( 'fill' ) !== 'none' ) {
				$root->setAttribute( 'fill', $color );
			} $root->setAttribute( 'color', $color );
			foreach ( $document->getElementsByTagName( '*' ) as $element ) {
				foreach ( array( 'fill', 'stroke', 'color', 'stop-color' ) as $attribute ) {
					if ( $element->hasAttribute( $attribute ) && $element->getAttribute( $attribute ) !== 'none' ) {
						$element->setAttribute( $attribute, $color ); }
				}
			}
		}
		$padding = $settings['icon_padding'];
		$size    = 512 * ( 1 - $padding / 50 );
		$offset  = 512 * $padding / 100;
		$root->setAttribute( 'x', (string) $offset );
		$root->setAttribute( 'y', (string) $offset );
		$root->setAttribute( 'width', (string) $size );
		$root->setAttribute( 'height', (string) $size );
		$background = $settings[ 'transparent_' . $mode ] ? 'none' : $settings[ 'icon_background_' . $mode ];
		return '<svg xmlns="' . self::NS . '" width="512" height="512" viewBox="0 0 512 512"><rect width="512" height="512" fill="' . esc_attr( $background ) . '"/>' . $document->saveXML( $root ) . '</svg>';
	}
}
