<?php
/**
 * Toast: one small notice that slides in, for the admin and the front end alike.
 *
 * PHP: `Toast::flash( 'Saved' )` before the footer is printed. JS: `BazaHelperToast.show( 'Saved', { type: 'error' } )`.
 *
 * @package BazaHelper
 */

namespace BazaHelper;

defined( 'ABSPATH' ) || exit;

final class Toast {

	/** Shows a message on this page load; call it before wp_footer. */
	public static function flash( string $message, string $type = 'success', string $drop_arg = '' ): void {
		if ( '' === $message ) {
			return;
		}
		$handle  = Assets::toast();
		$options = array(
			'type'       => 'error' === $type ? 'error' : 'success',
			'closeLabel' => __( 'Close', 'baza-helper' ),
		);
		$script  = 'BazaHelperToast.show(' . wp_json_encode( $message ) . ',' . wp_json_encode( $options ) . ');';
		if ( '' !== $drop_arg ) {
			// The message belongs to this one load: the address goes back to what it was, so a reload does not repeat it.
			$script .= 'try{var u=new URL(location.href);u.searchParams.delete(' . wp_json_encode( $drop_arg ) . ');history.replaceState(null,"",u);}catch(e){}';
		}
		wp_add_inline_script( $handle, $script );
	}
}
