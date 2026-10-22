/**
 * Service worker for the installable leads page (plugin #445, 5-rev3).
 *
 * Served by SiteStaffr_Leads_Page::serve_service_worker() and registered with the scope
 * `/?sitestaffr_leads=1`, so it controls leads-page addresses only. It caches nothing:
 * lead details are personal and must never sit in a browser cache. Its one job is the
 * fetch handler Chrome requires before it offers the install prompt, which also shows
 * a short offline note instead of the browser's error page.
 */
'use strict';

var OFFLINE_PAGE = '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">'
	+ '<meta name="viewport" content="width=device-width, initial-scale=1.0">'
	+ '<title>Offline</title></head>'
	+ '<body style="margin:0;padding:48px 24px;background:#FDFBF7;color:#1D2327;'
	+ 'font:16px/1.5 -apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Arial,sans-serif;text-align:center">'
	+ '<h1 style="font-size:22px;color:#004D40">You\'re offline</h1>'
	+ '<p>Your leads will show here when you\'re back online.</p>'
	+ '<p><a href="" style="color:#00838F;font-weight:600">Try again</a></p>'
	+ '</body></html>';

self.addEventListener( 'install', function () {
	self.skipWaiting();
} );

self.addEventListener( 'activate', function ( event ) {
	event.waitUntil( self.clients.claim() );
} );

self.addEventListener( 'fetch', function ( event ) {
	// Only page loads; Mark followed up (a form POST) and everything else go straight
	// to the network untouched.
	if ( 'navigate' !== event.request.mode || 'GET' !== event.request.method ) {
		return;
	}
	event.respondWith(
		fetch( event.request ).catch( function () {
			return new Response( OFFLINE_PAGE, { headers: { 'Content-Type': 'text/html; charset=utf-8' } } );
		} )
	);
} );
