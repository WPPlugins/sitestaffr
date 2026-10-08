/**
 * Brand swatches in every color picker (Mario, #315): "an easy sort of picker where it
 * shows the branding colors for users to easily click and apply to anything color related."
 *
 * A row of the Settings → Brand colors inside each open WordPress color picker; one click
 * applies the color through the picker, so its change handling (preview, autosave) runs as
 * if the owner had dragged to it.
 *
 * Added when a picker is first opened rather than when it is created, so it reaches every
 * picker on the screen, including ones added later (a new Blog Agent swatch), without any
 * page's own init having to know about it. Not iris's `palettes` option: iris sizes each
 * swatch to fill the width, and a one-color brand became a 180px block.
 */
( function ( $ ) {
	'use strict';

	var data = window.sitestaffrBrandSwatches || {};
	var colors = data.colors || [];

	if ( ! colors.length ) {
		return;
	}

	function ensureRow( $container ) {
		if ( $container.find( '.sitestaffr-brand-swatches' ).length ) {
			return;
		}

		var $row = $( '<div class="sitestaffr-brand-swatches" />' );
		$row.append( $( '<span class="sitestaffr-brand-swatches-label" />' ).text( data.label ) );

		colors.forEach( function ( hex ) {
			$( '<button type="button" class="sitestaffr-brand-swatches-pick" />' )
				.attr( { title: hex, 'aria-label': data.apply.replace( '%s', hex ) } )
				.css( 'background-color', hex )
				// Bound here, not delegated: the picker stops every click inside it from
				// reaching the document, so it does not close itself.
				.on( 'click', function ( event ) {
					event.preventDefault();
					$container.find( 'input.wp-color-picker' ).wpColorPicker( 'color', hex );
				} )
				.appendTo( $row );
		} );

		$container.find( '.wp-picker-holder' ).append( $row );
	}

	// Capture phase: the picker's own button handler stops the click from bubbling.
	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest && event.target.closest( '.wp-picker-container .wp-color-result' );
		if ( ! button ) {
			return;
		}
		var $container = $( button ).closest( '.wp-picker-container' );
		ensureRow( $container );
		// Match the square's width once it is showing.
		window.setTimeout( function () {
			$container.find( '.sitestaffr-brand-swatches' ).css( 'width', $container.find( '.iris-picker' ).outerWidth() );
		}, 0 );
	}, true );
}( jQuery ) );
