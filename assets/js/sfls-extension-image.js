/**
 * Extension edit screen: choose or remove the image with the media library.
 * The server checks the file again on save.
 */
( function ( $ ) {
	'use strict';

	$( '[data-sfls-ext-image]' ).each( function () {
		var box = $( this );
		var input = box.find( 'input[name="image_id"]' );
		var preview = box.find( '.sfls-ext-preview' );
		var remove = box.find( '[data-remove]' );
		var frame;

		box.find( '[data-choose]' ).on( 'click', function () {
			if ( ! frame ) {
				frame = wp.media( {
					title: box.data( 'title' ),
					button: { text: box.data( 'button' ) },
					library: { type: [ 'image/png', 'image/jpeg', 'image/webp' ] },
					multiple: false
				} );
				frame.on( 'select', function () {
					var a = frame.state().get( 'selection' ).first().toJSON();
					var src = a.sizes && a.sizes.medium ? a.sizes.medium.url : a.url;
					input.val( a.id );
					preview.attr( 'src', src ).prop( 'hidden', false );
					remove.prop( 'hidden', false );
				} );
			}
			frame.open();
		} );

		remove.on( 'click', function () {
			input.val( '0' );
			preview.prop( 'hidden', true ).removeAttr( 'src' );
			remove.prop( 'hidden', true );
		} );
	} );
}( jQuery ) );
