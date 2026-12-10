/* Editor preview: the real form, rendered by render.php. No build step needed. */
( function ( wp ) {
	var el = wp.element.createElement;
	wp.blocks.registerBlockType( 'fennimore/repair-lookup', {
		edit: function () {
			return el(
				'div',
				wp.blockEditor.useBlockProps(),
				el( wp.serverSideRender, { block: 'fennimore/repair-lookup' } )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
