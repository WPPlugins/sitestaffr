/**
 * SiteStaffr — Shared save-UX helpers.
 *
 * One implementation of the two behaviors every settings surface needs:
 *
 * 1. Inline save status — SiteStaffrSaveUX.status( el ) returns
 *    { saving(), saved(msg), error(msg), clear() }. States are CSS classes
 *    on `.sitestaffr-inline-status` (is-saving / is-saved / is-error), never
 *    inline colors; the element gets role="status" for screen readers and
 *    "saved" auto-clears after a moment.
 *
 * 2. Dirty-state tracking — SiteStaffrSaveUX.trackDirty( containerEl )
 *    marks the section dirty on any input/change inside it and arms ONE
 *    shared beforeunload guard while anything tracked is dirty. Call
 *    markClean() after a successful save.
 *
 * Instant-save controls should use status() only — they never hold
 * unsaved state, so they are not tracked.
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/admin/js
 * @since      1.33.8
 */
( function () {
	'use strict';

	var l10n = window.sitestaffrSaveUxL10n || {};
	var SAVED_CLEAR_MS = 2000;
	var dirtySections = [];
	var unloadArmed = false;

	function anyDirty() {
		return dirtySections.some( function ( s ) {
			return s.dirty;
		} );
	}

	function onBeforeUnload( e ) {
		if ( ! anyDirty() ) {
			return undefined;
		}
		e.preventDefault();
		// Chrome requires returnValue to be set; the browser shows its own text.
		e.returnValue = '';
		return '';
	}

	function armUnloadGuard() {
		if ( ! unloadArmed ) {
			unloadArmed = true;
			window.addEventListener( 'beforeunload', onBeforeUnload );
		}
	}

	/**
	 * Wrap an inline-status element. Accepts an element or a selector.
	 */
	function status( target ) {
		var el = 'string' === typeof target ? document.querySelector( target ) : target;
		if ( el && el.jquery ) {
			el = el[ 0 ];
		}

		function set( stateClass, text ) {
			if ( ! el ) {
				return;
			}
			// Timer lives on the element, not the wrapper, so two status()
			// wrappers for the same element can't clear each other's state.
			if ( el._sitestaffrStatusTimer ) {
				clearTimeout( el._sitestaffrStatusTimer );
				el._sitestaffrStatusTimer = null;
			}
			el.classList.add( 'sitestaffr-inline-status' );
			if ( ! el.getAttribute( 'role' ) ) {
				el.setAttribute( 'role', 'status' );
			}
			el.classList.remove( 'is-saving', 'is-saved', 'is-error' );
			if ( stateClass ) {
				el.classList.add( stateClass );
			}
			el.textContent = text || '';
		}

		var api = {
			saving: function ( msg ) {
				set( 'is-saving', msg || l10n.saving || 'Saving…' );
				return api;
			},
			saved: function ( msg ) {
				set( 'is-saved', msg || l10n.saved || 'Saved.' );
				if ( el ) {
					el._sitestaffrStatusTimer = setTimeout( function () {
						set( '', '' );
					}, SAVED_CLEAR_MS );
				}
				return api;
			},
			error: function ( msg ) {
				set( 'is-error', msg || l10n.error || 'Save failed.' );
				return api;
			},
			clear: function () {
				set( '', '' );
				return api;
			}
		};
		return api;
	}

	/**
	 * Did this event come from inside `[data-autosave-skip]`? Such controls sit in a section
	 * but are saved by their own button (the Chat Window's Publish, #584), so the section's
	 * autosave neither marks itself dirty nor saves for them.
	 */
	function skipped( e ) {
		var t = e && e.target;
		return !! ( t && t.closest && t.closest( '[data-autosave-skip]' ) );
	}

	/**
	 * Track unsaved changes inside a container. Any input/change marks the
	 * section dirty; call markClean() after a successful save.
	 */
	function trackDirty( containerEl ) {
		var el = 'string' === typeof containerEl ? document.querySelector( containerEl ) : containerEl;
		if ( el && el.jquery ) {
			el = el[ 0 ];
		}
		var section = { dirty: false };
		if ( ! el ) {
			// Missing container (markup variant) — return an inert tracker so
			// callers don't need to guard.
			return {
				markDirty: function () {},
				markClean: function () {},
				isDirty: function () {
					return false;
				}
			};
		}

		function markDirty( e ) {
			if ( skipped( e ) ) {
				return;
			}
			section.dirty = true;
		}
		// Bind through jQuery when present so programmatic .trigger()'d
		// events (e.g. color pickers) mark dirty too, not just native ones.
		if ( window.jQuery ) {
			window.jQuery( el ).on( 'input change', markDirty );
		} else {
			el.addEventListener( 'input', markDirty );
			el.addEventListener( 'change', markDirty );
		}
		dirtySections.push( section );
		armUnloadGuard();

		return {
			// For value writes that fire no event at all (e.g. iris color
			// commits via .val()), callers mark the section dirty directly.
			markDirty: markDirty,
			markClean: function () {
				section.dirty = false;
			},
			isDirty: function () {
				return section.dirty;
			}
		};
	}

	/**
	 * Autosave a settings section: no Save button, no unsaved state to lose.
	 *
	 * Extracted from the Settings screen's own implementation, which is the one
	 * that had been through real use — the behavior here is not new, it is that
	 * behavior stopped being copied per screen. Every rule below exists because
	 * the naive version got it wrong:
	 *
	 *  - Typing debounces (900ms); a select/checkbox/radio saves immediately,
	 *    because a discrete choice has no "still typing" state to wait out.
	 *  - One request at a time. A change made mid-flight is not dropped — it
	 *    re-runs once the current save answers, so the last thing typed wins.
	 *  - `pagehide` flushes a debounced save that has not fired yet. Without it
	 *    a change made in the last second before navigating is silently lost and
	 *    the only signal is the unload prompt.
	 *  - `validate()` HOLDS the save rather than failing it. Autosaving on every
	 *    keystroke means an incomplete value is normal, not an error, so a
	 *    half-typed required field must not bounce off the server repeatedly.
	 *  - `snapshot()` exists because a save can fire long after the edit that
	 *    caused it — debounced, or deferred behind one in flight — and a screen
	 *    that edits one record at a time out of a list may be showing a
	 *    DIFFERENT record by then. Reading the fields at save time then writes
	 *    the wrong record. Captured at queue/flush time instead, which is the
	 *    moment of the edit, and handed back to save().
	 *
	 * @param {Object}   o
	 * @param {string|Element} o.container  Section to watch.
	 * @param {Function} o.save             fn(done, snapshot) — performs the request,
	 *                                      calls done(ok) exactly once.
	 * @param {string|Element} [o.status]   Inline status element.
	 * @param {Function} [o.validate]       Return false to hold the save.
	 * @param {Function} [o.snapshot]       Return the payload for the edit being made
	 *                                      now, or null to keep the last one. Declaring
	 *                                      it also holds the save until something has
	 *                                      been captured.
	 * @param {number}   [o.debounce=900]
	 * @return {Object} { flush(), isDirty(), markClean() }
	 */
	function autosave( o ) {
		var $ = window.jQuery;
		var el = 'string' === typeof o.container ? document.querySelector( o.container ) : o.container;
		if ( el && el.jquery ) {
			el = el[ 0 ];
		}
		if ( ! el || ! $ ) {
			return { flush: function () {}, isDirty: function () { return false; }, markClean: function () {} };
		}

		var debounceMs = 'number' === typeof o.debounce ? o.debounce : 900;
		var dirty      = trackDirty( el );
		var stat       = o.status ? status( o.status ) : null;
		var timer      = null;
		var inFlight   = false;
		var pending    = false;
		var snapshot   = null;

		// Taken at the moment of the edit, not when the request goes out. A null return means
		// "nothing to capture right now" and leaves the last one standing, so a save deferred
		// behind another still writes the edit it was queued for.
		function capture() {
			if ( ! o.snapshot ) {
				return;
			}
			var taken = o.snapshot();
			if ( null !== taken && undefined !== taken ) {
				snapshot = taken;
			}
		}

		function run() {
			if ( o.validate && false === o.validate() ) {
				return; // Held, not failed — the dirty guard keeps warning.
			}
			if ( o.snapshot && null === snapshot ) {
				return; // Nothing has been captured yet; there is no edit to write.
			}
			if ( inFlight ) {
				pending = true;
				return;
			}
			inFlight = true;
			if ( stat ) {
				stat.saving();
			}
			o.save( function ( ok, message ) {
				inFlight = false;
				if ( ok ) {
					dirty.markClean();
					if ( stat ) {
						stat.saved( message );
					}
				} else if ( stat ) {
					stat.error( message );
				}
				if ( pending ) {
					pending = false;
					run();
				}
			}, snapshot );
		}

		function queue() {
			capture();
			if ( timer ) {
				window.clearTimeout( timer );
			}
			timer = window.setTimeout( run, debounceMs );
		}

		function flush() {
			capture();
			if ( timer ) {
				window.clearTimeout( timer );
				timer = null;
			}
			run();
		}

		// Sliders queue like typing: a drag fires input on every step, and the debounce makes
		// it one save. They were missing, so a glow strength slid on its own never saved (#317).
		$( el ).on( 'input', 'input[type="text"], input[type="tel"], input[type="email"], input[type="number"], input[type="time"], input[type="range"], textarea', function ( e ) {
			if ( ! skipped( e ) ) {
				queue();
			}
		} );
		$( el ).on( 'change', 'select, input[type="checkbox"], input[type="radio"], input[type="time"], input[type="color"]', function ( e ) {
			if ( ! skipped( e ) ) {
				flush();
			}
		} );

		$( window ).on( 'pagehide', function () {
			if ( timer && dirty.isDirty() ) {
				flush();
			}
		} );

		return {
			// queue() is for value changes that fire NO event — a color picker
			// committing through a hidden input via .val() is the real case. Without
			// it such a change marks the section dirty and then never saves, which
			// with no Save button on screen means it is silently lost. Debounced,
			// because iris fires continuously while a swatch is dragged.
			queue: queue,
			flush: flush,
			isDirty: dirty.isDirty,
			markClean: dirty.markClean,
			markDirty: dirty.markDirty
		};
	}

	window.SiteStaffrSaveUX = {
		status: status,
		trackDirty: trackDirty,
		autosave: autosave
	};
} )();
