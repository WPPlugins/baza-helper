( function ( wp ) {
	var el = wp.element.createElement;
	wp.blocks.registerBlockType( 'baza-helper/breadcrumbs', {
		edit: function () {
			var blockProps = wp.blockEditor.useBlockProps();
			return el( 'div', blockProps, el( wp.serverSideRender, { block: 'baza-helper/breadcrumbs' } ) );
		},
		save: function () { return null; }
	} );
}( window.wp ) );
