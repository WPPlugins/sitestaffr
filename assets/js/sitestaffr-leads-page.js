/**
 * The leads page's optional install button (plugin #445, 5-rev3), freshness, and Print (#580).
 *
 * Install is never required (Mario, 2026-10-17). Where the browser offers its own
 * install prompt (Chrome and Edge on Android, Windows, Mac and ChromeOS), the button
 * calls it. iPhone and iPad Safari have no prompt to call, so there the button opens
 * the two-step Add to Home Screen tip. Everywhere else the button stays hidden.
 * Vanilla JS, no dependencies.
 */
( function () {
	'use strict';

	var cfg = window.sitestaffrLeadsApp || {};
	var loaded = Date.now();

	// The worker's scope is the leads page's own address prefix, so it controls nothing
	// else on the site. Chrome needs it before it will offer the install prompt.
	if ( 'serviceWorker' in navigator && cfg.sw && cfg.scope ) {
		navigator.serviceWorker.register( cfg.sw, { scope: cfg.scope } ).catch( function () {} );
	}

	// An installed app can sit open for hours: reload when it comes back into view after
	// five minutes, and keep the "Updated" note honest meanwhile.
	document.addEventListener( 'visibilitychange', function () {
		if ( 'visible' === document.visibilityState && Date.now() - loaded > 5 * 60 * 1000 ) {
			window.location.reload();
		}
	} );
	var updated = document.querySelector( '.lp-updated' );
	if ( updated ) {
		window.setInterval( function () {
			var minutes = Math.floor( ( Date.now() - loaded ) / 60000 );
			if ( minutes >= 1 ) {
				updated.textContent = 1 === minutes ? 'Updated 1 min ago' : 'Updated ' + minutes + ' min ago';
			}
		}, 60000 );
	}

	// Everyone's Print (plugin #580): the stylesheet's print rules leave the app around the list out.
	var print = document.querySelector( '[data-print]' );
	if ( print ) {
		print.addEventListener( 'click', function () {
			window.print();
		} );
	}

	var box = document.querySelector( '.lp-install' );
	var standalone = window.matchMedia( '(display-mode: standalone)' ).matches || true === window.navigator.standalone;
	if ( ! box || standalone ) {
		return;
	}

	var ua = window.navigator.userAgent;
	var ios = /iPhone|iPad|iPod/i.test( ua ) || ( 'MacIntel' === window.navigator.platform && window.navigator.maxTouchPoints > 1 );
	var phone = ios || /Android/i.test( ua );
	var button = box.querySelector( phone ? '[data-install-phone]' : '[data-install-computer]' );
	var other = box.querySelector( phone ? '[data-install-computer]' : '[data-install-phone]' );
	var tip = box.querySelector( '.lp-tip' );
	var deferred = null;

	function show() {
		other.hidden = true;
		button.hidden = false;
		box.hidden = false;
	}

	window.addEventListener( 'beforeinstallprompt', function ( event ) {
		event.preventDefault();
		deferred = event;
		show();
	} );
	window.addEventListener( 'appinstalled', function () {
		box.hidden = true;
	} );

	if ( ios ) {
		show();
	}

	button.addEventListener( 'click', function () {
		if ( deferred ) {
			deferred.prompt();
			deferred.userChoice.then( function ( choice ) {
				if ( 'accepted' === choice.outcome ) {
					box.hidden = true;
				}
				deferred = null;
			} );
		} else if ( ios ) {
			tip.hidden = ! tip.hidden;
			button.setAttribute( 'aria-expanded', tip.hidden ? 'false' : 'true' );
		}
	} );
}() );
