( function ( wp ) {
	var el = wp.element.createElement;
	var menus = window.bazaHelperMenus || { main: 'Main menu' };
	var options = Object.keys( menus ).map( function ( id ) { return { value: id, label: menus[ id ] }; } );

	wp.blocks.registerBlockType( 'baza-helper/menu', {
		edit: function ( props ) {
			var blockProps = wp.blockEditor.useBlockProps();
			return el( 'div', blockProps,
				el( wp.blockEditor.InspectorControls, null,
					el( wp.components.PanelBody, { title: wp.i18n.__( 'Menu', 'baza-helper' ) },
						el( wp.components.SelectControl, {
							label: wp.i18n.__( 'Menu', 'baza-helper' ),
							value: props.attributes.menu,
							options: options,
							onChange: function ( value ) { props.setAttributes( { menu: value } ); }
						} )
					)
				),
				el( wp.serverSideRender, { block: 'baza-helper/menu', attributes: props.attributes } )
			);
		},
		save: function () { return null; }
	} );
}( window.wp ) );
