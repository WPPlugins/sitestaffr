/**
 * The SiteStaffr App's passkeys (plugin #688): "Unlock with this phone" on the locked page and
 * "Use this phone's lock next time" right after a code. Vanilla JS. The server never trusts what
 * this sends; the middleware checks every answer.
 */
( function () {
	'use strict';

	var supported = !! ( window.PublicKeyCredential && navigator.credentials && window.fetch && window.isSecureContext );

	var toBytes = function ( s ) {
		var b64 = String( s ).replace( /-/g, '+' ).replace( /_/g, '/' );
		while ( b64.length % 4 ) {
			b64 += '=';
		}
		var raw = window.atob( b64 );
		var out = new Uint8Array( raw.length );
		for ( var i = 0; i < raw.length; i++ ) {
			out[ i ] = raw.charCodeAt( i );
		}
		return out.buffer;
	};
	var toText = function ( buf ) {
		var bytes = new Uint8Array( buf );
		var raw = '';
		for ( var i = 0; i < bytes.length; i++ ) {
			raw += String.fromCharCode( bytes[ i ] );
		}
		return window.btoa( raw ).replace( /\+/g, '-' ).replace( /\//g, '_' ).replace( /=+$/, '' );
	};
	var withIds = function ( list ) {
		return ( list || [] ).map( function ( c ) {
			var copy = {};
			for ( var k in c ) {
				copy[ k ] = c[ k ];
			}
			copy.id = toBytes( c.id );
			return copy;
		} );
	};
	var creation = function ( o ) {
		if ( typeof PublicKeyCredential.parseCreationOptionsFromJSON === 'function' ) {
			return PublicKeyCredential.parseCreationOptionsFromJSON( o );
		}
		var p = JSON.parse( JSON.stringify( o ) );
		p.challenge = toBytes( o.challenge );
		p.user.id = toBytes( o.user.id );
		p.excludeCredentials = withIds( o.excludeCredentials );
		return p;
	};
	var request = function ( o ) {
		if ( typeof PublicKeyCredential.parseRequestOptionsFromJSON === 'function' ) {
			return PublicKeyCredential.parseRequestOptionsFromJSON( o );
		}
		var p = JSON.parse( JSON.stringify( o ) );
		p.challenge = toBytes( o.challenge );
		p.allowCredentials = withIds( o.allowCredentials );
		return p;
	};
	var serialize = function ( cred ) {
		try {
			if ( typeof cred.toJSON === 'function' ) {
				return JSON.stringify( cred.toJSON() );
			}
		} catch ( e ) {}
		var r = cred.response;
		var out = {
			id: cred.id,
			rawId: toText( cred.rawId ),
			type: cred.type,
			authenticatorAttachment: cred.authenticatorAttachment || undefined,
			clientExtensionResults: cred.getClientExtensionResults ? cred.getClientExtensionResults() : {},
			response: { clientDataJSON: toText( r.clientDataJSON ) }
		};
		if ( r.attestationObject ) {
			out.response.attestationObject = toText( r.attestationObject );
			out.response.transports = r.getTransports ? r.getTransports() : [];
		} else {
			out.response.authenticatorData = toText( r.authenticatorData );
			out.response.signature = toText( r.signature );
			out.response.userHandle = r.userHandle ? toText( r.userHandle ) : undefined;
		}
		return JSON.stringify( out );
	};

	var unlock = document.querySelector( 'form[data-sitestaffr-passkey-unlock]' );
	if ( unlock && supported ) {
		var unlockButton = unlock.querySelector( 'button' );
		unlock.hidden = false;
		// The emailed code becomes the second way in.
		Array.prototype.forEach.call( unlock.parentNode.querySelectorAll( '.lp-btn' ), function ( b ) {
			if ( b !== unlockButton ) {
				b.classList.add( 'lp-ghost' );
			}
		} );
		unlockButton.addEventListener( 'click', function () {
			unlockButton.disabled = true;
			var body = new URLSearchParams();
			body.set( 'app_action', 'passkey_options' );
			fetch( unlock.action, { method: 'POST', body: body, credentials: 'same-origin', cache: 'no-store' } )
				.then( function ( res ) {
					return res.json();
				} )
				.then( function ( data ) {
					if ( ! data || ! data.options ) {
						throw new Error( 'options' );
					}
					return navigator.credentials.get( { publicKey: request( data.options ) } );
				} )
				.then( function ( cred ) {
					unlock.elements.response.value = serialize( cred );
					unlock.submit();
				} )
				.catch( function () {
					unlockButton.disabled = false;
				} );
		} );
	}

	var offer = document.querySelector( '[data-sitestaffr-passkey-offer]' );
	if ( offer ) {
		var next = offer.getAttribute( 'data-next' );
		var form = offer.querySelector( 'form' );
		var data = null;
		try {
			data = JSON.parse( document.getElementById( 'sitestaffr-passkey-options' ).textContent );
		} catch ( e ) {}
		if ( ! supported || ! data || ! form ) {
			window.location.replace( next );
			return;
		}
		form.hidden = false;
		var setup = form.querySelector( 'button' );
		setup.addEventListener( 'click', function () {
			setup.disabled = true;
			var options;
			try {
				options = creation( data );
			} catch ( e ) {
				window.location.replace( next );
				return;
			}
			navigator.credentials.create( { publicKey: options } )
				.then( function ( cred ) {
					form.elements.response.value = serialize( cred );
					form.submit();
				} )
				.catch( function () {
					// Canceled, or this phone already has one: the App opens anyway.
					window.location.replace( next );
				} );
		} );
	}
}() );
