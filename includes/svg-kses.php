<?php
/**
 * The tags and attributes of the plugin's own icons (inline SVG from the bundled icon tables), for wp_kses().
 *
 * @package BazaHelper
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'baza_helper_svg_allowed' ) ) {
	/** @return array<string,array<string,bool>> */
	function baza_helper_svg_allowed(): array {
		$shape = array(
			'd'                => true,
			'fill'             => true,
			'fill-rule'        => true,
			'clip-rule'        => true,
			'stroke'           => true,
			'stroke-width'     => true,
			'stroke-linecap'   => true,
			'stroke-linejoin'  => true,
			'stroke-miterlimit' => true,
			'opacity'          => true,
			'transform'        => true,
			'class'            => true,
		);
		return array(
			'svg'      => array(
				'xmlns'       => true,
				'width'       => true,
				'height'      => true,
				'viewbox'     => true,
				'fill'        => true,
				'stroke'      => true,
				'stroke-width' => true,
				'stroke-linecap' => true,
				'stroke-linejoin' => true,
				'class'       => true,
				'aria-hidden' => true,
				'focusable'   => true,
				'role'        => true,
			),
			'g'        => $shape,
			'path'     => $shape,
			'circle'   => $shape + array( 'cx' => true, 'cy' => true, 'r' => true ),
			'rect'     => $shape + array( 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'ry' => true ),
			'line'     => $shape + array( 'x1' => true, 'y1' => true, 'x2' => true, 'y2' => true ),
			'polyline' => $shape + array( 'points' => true ),
			'polygon'  => $shape + array( 'points' => true ),
			'ellipse'  => $shape + array( 'cx' => true, 'cy' => true, 'rx' => true, 'ry' => true ),
		);
	}
}

if ( ! function_exists( 'baza_helper_allowed_html' ) ) {
	/**
	 * What the admin screens of the plugin may print: the markup of a post, its own SVG icons, and form controls, each tag with the attributes
	 * every element of an admin screen may carry (class, id, style, title, role, data-*, aria-*). No script, no iframe, no event attribute.
	 *
	 * @return array<string,array<string,bool>>
	 */
	function baza_helper_allowed_html(): array {
		static $cached = null;
		if ( null !== $cached ) {
			return $cached;
		}
		$common = array(
			'class'    => true,
			'id'       => true,
			'style'    => true,
			'title'    => true,
			'role'     => true,
			'hidden'   => true,
			'inert'    => true,
			'tabindex' => true,
			'data-*'   => true,
			'aria-*'   => true,
		);
		$form   = array(
			'form'     => array( 'method' => true, 'action' => true, 'enctype' => true, 'novalidate' => true ),
			'fieldset' => array( 'disabled' => true ),
			'legend'   => array(),
			'label'    => array( 'for' => true ),
			'input'    => array(
				'type' => true, 'name' => true, 'value' => true, 'checked' => true, 'disabled' => true, 'readonly' => true, 'required' => true,
				'placeholder' => true, 'min' => true, 'max' => true, 'step' => true, 'maxlength' => true, 'minlength' => true, 'pattern' => true,
				'autocomplete' => true, 'autocapitalize' => true, 'spellcheck' => true, 'list' => true, 'size' => true, 'accept' => true,
				'multiple' => true, 'form' => true, 'inputmode' => true,
			),
			'textarea' => array( 'name' => true, 'rows' => true, 'cols' => true, 'disabled' => true, 'readonly' => true, 'placeholder' => true, 'required' => true, 'maxlength' => true, 'spellcheck' => true, 'autocomplete' => true, 'wrap' => true ),
			'select'   => array( 'name' => true, 'disabled' => true, 'multiple' => true, 'required' => true, 'size' => true, 'autocomplete' => true ),
			'option'   => array( 'value' => true, 'selected' => true, 'disabled' => true ),
			'optgroup' => array( 'label' => true, 'disabled' => true ),
			'button'   => array( 'type' => true, 'name' => true, 'value' => true, 'disabled' => true, 'form' => true ),
			'datalist' => array(),
			'details'  => array( 'open' => true ),
			'summary'  => array(),
			'progress' => array( 'value' => true, 'max' => true ),
			'meter'    => array( 'value' => true, 'min' => true, 'max' => true, 'low' => true, 'high' => true, 'optimum' => true ),
			'a'        => array( 'href' => true, 'target' => true, 'rel' => true, 'download' => true, 'hreflang' => true ),
			'img'      => array( 'src' => true, 'srcset' => true, 'sizes' => true, 'alt' => true, 'width' => true, 'height' => true, 'loading' => true, 'decoding' => true ),
			'time'     => array( 'datetime' => true ),
			'abbr'     => array( 'title' => true ),
		);
		$tags   = array();
		foreach ( array( wp_kses_allowed_html( 'post' ), baza_helper_svg_allowed(), $form ) as $set ) {
			foreach ( $set as $tag => $attributes ) {
				$tags[ $tag ] = ( $tags[ $tag ] ?? array() ) + ( is_array( $attributes ) ? $attributes : array() );
			}
		}
		foreach ( $tags as $tag => $attributes ) {
			$tags[ $tag ] += $common;
		}
		$cached = $tags;
		return $cached;
	}
}
