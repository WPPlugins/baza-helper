<?php
/**
 * Call to action tab: the contact button, its look, its motion and the channels it offers.
 *
 * @package BazaHelper
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use BazaHelper\Cta;
use BazaHelper\Cta\Icons;

$baza_helper_cta      = Cta::settings();
$baza_helper_networks = Icons::networks();
$baza_helper_groups   = array(
	'contact'   => __( 'Contact', 'baza-helper' ),
	'messenger' => __( 'Messengers', 'baza-helper' ),
	'social'    => __( 'Social networks', 'baza-helper' ),
);
// What to type for each network: a number, a handle or a full link.
$baza_helper_hints = array();
foreach ( $baza_helper_networks as $baza_helper_key => $baza_helper_net ) {
	$baza_helper_t = (string) $baza_helper_net['template'];
	if ( 'email' === $baza_helper_key ) {
		$baza_helper_hints[ $baza_helper_key ] = 'name@example.com';
	} elseif ( false !== strpos( $baza_helper_t, '{d}' ) ) {
		$baza_helper_hints[ $baza_helper_key ] = '+380 50 123 45 67';
	} elseif ( false !== strpos( $baza_helper_t, '{h}' ) ) {
		$baza_helper_hints[ $baza_helper_key ] = __( 'username or full link', 'baza-helper' );
	} else {
		$baza_helper_hints[ $baza_helper_key ] = __( 'full link', 'baza-helper' );
	}
}

/** One channel as a row. */
$baza_helper_cta_row = static function ( string $i, array $row ) use ( $baza_helper_networks, $baza_helper_groups, $baza_helper_hints ): void {
	$name    = 'baza_helper_cta[channels][' . $i . ']';
	$current = (string) ( $row['network'] ?? 'whatsapp' );
	?>
	<div class="baza-helper-cta-row" data-cta-row>
		<select name="<?php echo esc_attr( $name ); ?>[network]" data-cta-network aria-label="<?php esc_attr_e( 'Network', 'baza-helper' ); ?>">
			<?php foreach ( $baza_helper_groups as $baza_helper_g => $baza_helper_g_label ) : ?>
				<optgroup label="<?php echo esc_attr( $baza_helper_g_label ); ?>">
					<?php foreach ( $baza_helper_networks as $baza_helper_k => $baza_helper_n ) : ?>
						<?php if ( $baza_helper_n['group'] === $baza_helper_g && 'phone' !== $baza_helper_k ) : ?>
							<option value="<?php echo esc_attr( $baza_helper_k ); ?>"<?php selected( $current, $baza_helper_k ); ?>><?php echo esc_html( $baza_helper_n['label'] ); ?></option>
						<?php endif; ?>
					<?php endforeach; ?>
				</optgroup>
			<?php endforeach; ?>
		</select>
		<input type="text" name="<?php echo esc_attr( $name ); ?>[value]" value="<?php echo esc_attr( (string) ( $row['value'] ?? '' ) ); ?>" placeholder="<?php echo esc_attr( $baza_helper_hints[ $current ] ?? '' ); ?>" data-cta-value aria-label="<?php esc_attr_e( 'Number, username or link', 'baza-helper' ); ?>">
		<input type="text" name="<?php echo esc_attr( $name ); ?>[label]" value="<?php echo esc_attr( (string) ( $row['label'] ?? '' ) ); ?>" placeholder="<?php esc_attr_e( 'Label (optional)', 'baza-helper' ); ?>" aria-label="<?php esc_attr_e( 'Label', 'baza-helper' ); ?>">
		<span class="baza-helper-cta-row-tools">
			<button type="button" class="bbc-button" data-cta-up aria-label="<?php esc_attr_e( 'Move up', 'baza-helper' ); ?>"><?php echo wp_kses( baza_helper_ui_icon( 'chevron-up', 18 ), baza_helper_allowed_html() ); ?></button>
			<button type="button" class="bbc-button" data-cta-down aria-label="<?php esc_attr_e( 'Move down', 'baza-helper' ); ?>"><?php echo wp_kses( baza_helper_ui_icon( 'chevron-down', 18 ), baza_helper_allowed_html() ); ?></button>
			<button type="button" class="bbc-button" data-cta-remove aria-label="<?php esc_attr_e( 'Remove', 'baza-helper' ); ?>"><?php echo wp_kses( baza_helper_ui_icon( 'close', 18 ), baza_helper_allowed_html() ); ?></button>
		</span>
	</div>
	<?php
};

$baza_helper_f = static function ( string $key, string $label, string $type = 'text', array $choices = array(), string $help = '' ) use ( $baza_helper_cta ): void {
	baza_helper_site_tool_field( 'baza_helper_cta', $key, $label, $baza_helper_cta[ $key ], $type, $choices, $help );
};
?>
<div class="baza-helper-landing-admin baza-helper-site-tools baza-helper-cta-tab" data-site-tools-section="cta" data-site-tools-action="baza_helper_cta_save" data-cta-hints="<?php echo esc_attr( wp_json_encode( $baza_helper_hints ) ); ?>">
	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Phone and behaviour', 'baza-helper' ); ?></h3>
		<div class="baza-helper-fields">
			<?php
			$baza_helper_f( 'phone', __( 'Phone number', 'baza-helper' ), 'tel', array(), __( 'With the country code: +380 50 123 45 67. It is the first entry of the list and what the button calls.', 'baza-helper' ) );
			$baza_helper_f(
				'on_click',
				__( 'A tap on a phone', 'baza-helper' ),
				'select',
				array(
					'open' => __( 'Open the list, with a Call button in it', 'baza-helper' ),
					'call' => __( 'Call at once', 'baza-helper' ),
				),
				__( 'A touch screen has no hover, so this decides what a tap does. With a mouse the list opens on hover or click and a call is one click on its Call entry.', 'baza-helper' )
			);
			$baza_helper_f( 'hover_open', __( 'Open the list when the mouse is over the button (not on touch screens)', 'baza-helper' ), 'checkbox' );
			$baza_helper_f( 'tooltip', __( 'Text beside the closed button and its screen reader name', 'baza-helper' ), 'text', array(), __( 'For example "Call us". Leave empty for none.', 'baza-helper' ) );
			?>
		</div>
	</div>

	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Look and place', 'baza-helper' ); ?></h3>
		<div class="baza-helper-fields">
			<?php
			$baza_helper_f( 'position', __( 'Side', 'baza-helper' ), 'select', array( 'right' => __( 'Right', 'baza-helper' ), 'left' => __( 'Left', 'baza-helper' ) ) );
			$baza_helper_f( 'offset_x', __( 'Distance from the side (px)', 'baza-helper' ), 'number' );
			$baza_helper_f( 'offset_y', __( 'Distance from the bottom (px)', 'baza-helper' ), 'number' );
			$baza_helper_f( 'size', __( 'Button size (px)', 'baza-helper' ), 'number' );
			$baza_helper_f( 'shape', __( 'Shape', 'baza-helper' ), 'select', array( 'circle' => __( 'Circle', 'baza-helper' ), 'rounded' => __( 'Rounded square', 'baza-helper' ) ) );
			$baza_helper_f(
				'glyph',
				__( 'Icon', 'baza-helper' ),
				'select',
				array(
					'phone'      => __( 'Phone', 'baza-helper' ),
					'phone-ring' => __( 'Ringing phone', 'baza-helper' ),
					'chat'       => __( 'Chat bubble', 'baza-helper' ),
					'headset'    => __( 'Headset', 'baza-helper' ),
				)
			);
			$baza_helper_f( 'color_bg', __( 'Button colour', 'baza-helper' ), 'color' );
			$baza_helper_f( 'color_icon', __( 'Icon colour', 'baza-helper' ), 'color' );
			$baza_helper_f( 'color_panel', __( 'Label and card colour', 'baza-helper' ), 'color' );
			$baza_helper_f( 'color_text', __( 'Label text colour', 'baza-helper' ), 'color' );
			$baza_helper_f( 'color_ring', __( 'Wave and glow colour', 'baza-helper' ), 'color', array(), __( 'Empty: the button colour.', 'baza-helper' ) );
			$baza_helper_f( 'brand', __( 'Each network in its own brand colour', 'baza-helper' ), 'checkbox' );
			$baza_helper_f( 'show_labels', __( 'Show the name beside each entry', 'baza-helper' ), 'checkbox' );
			$baza_helper_f( 'shadow', __( 'Shadow', 'baza-helper' ), 'checkbox' );
			$baza_helper_f( 'z_index', __( 'Layer (z-index)', 'baza-helper' ), 'number' );
			?>
		</div>
	</div>

	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Motion', 'baza-helper' ); ?></h3>
		<div class="baza-helper-fields">
			<?php
			$baza_helper_f(
				'idle',
				__( 'The button while nobody touches it', 'baza-helper' ),
				'select',
				array(
					'none'   => __( 'Still', 'baza-helper' ),
					'pulse'  => __( 'Pulse', 'baza-helper' ),
					'wave'   => __( 'Waves', 'baza-helper' ),
					'ring'   => __( 'Ringing icon', 'baza-helper' ),
					'bounce' => __( 'Bounce', 'baza-helper' ),
					'glow'   => __( 'Glow', 'baza-helper' ),
					'swing'  => __( 'Swing', 'baza-helper' ),
				)
			);
			$baza_helper_f(
				'hover',
				__( 'The button under the mouse', 'baza-helper' ),
				'select',
				array(
					'none'   => __( 'Nothing', 'baza-helper' ),
					'grow'   => __( 'Grow', 'baza-helper' ),
					'rotate' => __( 'Turn the icon', 'baza-helper' ),
					'shake'  => __( 'Shake', 'baza-helper' ),
					'jelly'  => __( 'Jelly', 'baza-helper' ),
				)
			);
			$baza_helper_f(
				'opened',
				__( 'How the list flies out', 'baza-helper' ),
				'select',
				array(
					'stack'  => __( 'Stack: one above another', 'baza-helper' ),
					'fan'    => __( 'Fan: an arc around the button', 'baza-helper' ),
					'spread' => __( 'Spread: a row beside the button', 'baza-helper' ),
					'pop'    => __( 'Card: names in a card', 'baza-helper' ),
				),
				__( 'Animations stop for visitors who asked their system for less motion.', 'baza-helper' )
			);
			?>
		</div>
	</div>

	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Channels', 'baza-helper' ); ?></h3>
		<p class="description"><?php esc_html_e( 'The list the button opens, after the call. Type a number, a username or a full link; the logos are built in. Use the arrows to set the order.', 'baza-helper' ); ?></p>
		<div class="baza-helper-cta-rows" id="baza-helper-cta-rows">
			<?php foreach ( array_values( (array) $baza_helper_cta['channels'] ) as $baza_helper_i => $baza_helper_row ) { $baza_helper_cta_row( (string) $baza_helper_i, (array) $baza_helper_row ); } ?>
		</div>
		<p><button type="button" class="bbc-button" id="baza-helper-cta-add"><?php esc_html_e( 'Add a channel', 'baza-helper' ); ?></button></p>
		<template id="baza-helper-cta-template"><?php $baza_helper_cta_row( '__i__', array() ); ?></template>
	</div>

	<div class="baza-helper-ui-card">
		<h3><?php esc_html_e( 'Where and when', 'baza-helper' ); ?></h3>
		<div class="baza-helper-fields">
			<?php
			$baza_helper_f( 'devices', __( 'Devices', 'baza-helper' ), 'select', array( 'all' => __( 'All', 'baza-helper' ), 'mobile' => __( 'Phones and tablets only', 'baza-helper' ), 'desktop' => __( 'Desktop only', 'baza-helper' ) ) );
			$baza_helper_f( 'delay', __( 'Show after (seconds)', 'baza-helper' ), 'number' );
			$baza_helper_f( 'hide_ids', __( 'Hide on these posts and pages (IDs)', 'baza-helper' ), 'text', array(), __( 'For example 12, 34. Filter baza_helper_cta_show can hide it by code.', 'baza-helper' ) );
			?>
		</div>
		<p class="description"><?php esc_html_e( 'The icons are drawn for this plugin and stand for the networks; brand names belong to their owners.', 'baza-helper' ); ?></p>
	</div>
</div>
