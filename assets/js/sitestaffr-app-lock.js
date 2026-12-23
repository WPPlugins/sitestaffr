/**
 * The SiteStaffr App's locked page, code screen and entry page (plugin #653). Vanilla JS.
 *
 * - The locked page and the entry page post `open` by themselves: the page is the same for
 *   everyone at its address, and only that POST can tell a browser holding a pass from one without.
 * - The code screen draws what is typed into its one input across six boxes.
 */
( function () {
	'use strict';

	document.documentElement.className = document.documentElement.className.replace( /\bno-js\b/, 'js' );

	var open = document.querySelector( 'form[data-sitestaffr-auto-open]' );
	if ( open ) {
		// Once per address and half a minute, so a page served again from a cache never loops. The
		// proof (`v`) is left out of the address: a host that drops the pass on GETs would mint a new
		// one each round. The key is a hash, so the link's token is not kept in the tab's storage.
		var address = window.location.pathname + window.location.search.replace( /([?&])v=[^&]*&?/, '$1' ).replace( /[?&]$/, '' );
		var hash = 5381;
		for ( var c = 0; c < address.length; c++ ) {
			hash = ( ( hash * 33 ) ^ address.charCodeAt( c ) ) >>> 0;
		}
		var key = 'sitestaffr-app-open:' + hash.toString( 36 );
		var last = 0;
		try {
			last = parseInt( window.sessionStorage.getItem( key ) || '0', 10 );
		} catch ( e ) {}
		if ( Date.now() - last > 30000 ) {
			try {
				window.sessionStorage.setItem( key, String( Date.now() ) );
			} catch ( e ) {}
			open.submit();
		}
	}

	var input = document.querySelector( '.cs-code-input' );
	if ( input ) {
		var boxes = document.querySelectorAll( '.cs-boxes span' );
		var draw = function () {
			var digits = input.value.replace( /\D/g, '' ).slice( 0, 6 );
			if ( digits !== input.value ) {
				input.value = digits;
			}
			for ( var i = 0; i < boxes.length; i++ ) {
				boxes[ i ].textContent = digits.charAt( i );
				boxes[ i ].classList.toggle( 'is-cur', document.activeElement === input && i === Math.min( digits.length, 5 ) );
			}
		};
		[ 'input', 'focus', 'blur', 'keyup' ].forEach( function ( type ) {
			input.addEventListener( type, draw );
		} );
		draw();
	}
}() );
