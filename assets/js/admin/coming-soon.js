( function () {
	'use strict';
	// The "Choose from the media library" button of the Coming soon tab: picks the background picture and puts its address into the field.
	var text = window.bazaHelperComingSoon || {};
	var box = document.querySelector( '.baza-helper-cs-pick' ), input = document.querySelector( '[name="baza_helper_coming_soon[bg_image]"]' ), frame;
	if ( ! box || ! input ) { return; }
	function changed() {
		input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
	}
	box.querySelector( '[data-cs-pick]' ).addEventListener( 'click', function () {
		if ( ! window.wp || ! wp.media ) { return; }
		frame = frame || wp.media( { title: text.title || '', button: { text: text.button || '' }, library: { type: 'image' }, multiple: false } );
		frame.off( 'select' ).on( 'select', function () {
			var item = frame.state().get( 'selection' ).first().toJSON();
			input.value = ( item.sizes && item.sizes.full ? item.sizes.full.url : item.url );
			changed();
		} );
		frame.open();
	} );
	box.querySelector( '[data-cs-clear]' ).addEventListener( 'click', function () {
		input.value = '';
		changed();
	} );
}() );
