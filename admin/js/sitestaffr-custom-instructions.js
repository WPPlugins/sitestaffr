/**
 * SiteStaffr — Custom Instructions editor.
 *
 * The business-wide instruction list: add, edit, toggle, delete. Extracted from the My AI
 * Agent screen when the Button editor needed the same list — a button shows what it inherits
 * and has to let the owner change it without being sent to another page. Two screens editing
 * one setting through two implementations is how they drift, so there is one.
 *
 * Scoped to a root element rather than the document, so the same markup can be rendered
 * inline on one screen and inside a modal on another.
 *
 * Markup contract — the partial admin/views/partials/custom-instructions-editor.php:
 *   .sitestaffr-ci-form / -textarea / -edit-id / -save / -cancel / -char-current / -char-count
 *   .sitestaffr-ci-list containing .sitestaffr-ci-card[data-ci-id]
 *   .sitestaffr-ci-add-btn
 *
 * window.SiteStaffrCustomInstructions.init( rootEl, opts ) -> { list(), count(), root }
 *   opts.nonce     sitestaffr_agent_nonce
 *   opts.limit     how many the plan allows
 *   opts.maxLength characters per instruction (default 500)
 *   opts.i18n      { saveFailed, confirmDelete, planIncludes }
 *   opts.onChange  fn(list) after any successful add/edit/toggle/delete
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/admin/js
 * @since      1.49.0
 */
( function ( $ ) {
	'use strict';
	// jQuery 4 drops $.trim (WordPress 7.3); same result for null and undefined.
	var ssTrim = function (v) { return v == null ? '' : String(v).trim(); };

	function init( rootEl, opts ) {
		opts = opts || {};

		var $root = $( rootEl );
		if ( ! $root.length ) {
			return null;
		}

		var limit = parseInt( opts.limit, 10 ) || 0;
		var maxLength = parseInt( opts.maxLength, 10 ) || 500;
		var i18n = opts.i18n || {};

		var $list = $root.find( '.sitestaffr-ci-list' );
		var $form = $root.find( '.sitestaffr-ci-form' );
		var $textarea = $form.find( '.sitestaffr-ci-textarea' );
		var $editId = $form.find( '.sitestaffr-ci-edit-id' );
		var $saveBtn = $form.find( '.sitestaffr-ci-save' );
		var $addBtn = $root.find( '.sitestaffr-ci-add-btn' );
		var $charCount = $form.find( '.sitestaffr-ci-char-current' );
		var $charWrap = $form.find( '.sitestaffr-ci-char-count' );
		var $empty = $root.find( '.sitestaffr-ci-empty' );
		var $overNote = $root.find( '.sitestaffr-ci-over-note' );

		function notify( message ) {
			if ( window.SiteStaffrModal ) {
				window.SiteStaffrModal.alertDialog( { message: message } );
			} else {
				window.alert( message );
			}
		}

		function count() {
			return $list.find( '.sitestaffr-ci-card' ).length;
		}

		/** The list as data, for callers that mirror it elsewhere (the Button editor does). */
		function list() {
			return $list.find( '.sitestaffr-ci-card' ).map( function () {
				var $card = $( this );
				return {
					id: String( $card.data( 'ci-id' ) ),
					text: $card.find( '.sitestaffr-ci-text' ).text(),
					enabled: $card.find( '.sitestaffr-ci-toggle' ).is( ':checked' )
				};
			} ).get();
		}

		function changed() {
			if ( opts.onChange ) {
				opts.onChange( list() );
			}
		}

		function refreshChrome() {
			var full = limit > 0 && count() >= limit;
			$root.find( '.sitestaffr-ci-count-badge' ).text( limit ? count() + ' / ' + limit : count() );
			$addBtn.prop( 'disabled', full );
			// A disabled button says nothing on its own; name the real allowance (#494).
			$addBtn.attr( 'title', full && i18n.planIncludes ? i18n.planIncludes.replace( '%d', limit ) : null );
			$empty.toggle( 0 === count() );
			// Shown after a move to a smaller plan; gone once the owner deletes down to it.
			$overNote.toggle( count() > limit );
		}

		function resetForm() {
			$form.hide();
			$textarea.val( '' );
			$editId.val( '' );
			$charCount.text( '0' );
			$charWrap.removeClass( 'is-over' );
			$saveBtn.prop( 'disabled', true );
		}

		function buildCard( data ) {
			return '<div class="sitestaffr-ci-card' + ( data.enabled ? '' : ' is-disabled' ) + '" data-ci-id="' +
				$( '<span>' ).text( data.id ).html() + '">' +
				'<label class="sitestaffr-toggle-switch">' +
				'<input type="checkbox" class="sitestaffr-ci-toggle"' + ( data.enabled ? ' checked' : '' ) + ' />' +
				'<span class="sitestaffr-toggle-slider"></span></label>' +
				'<span class="sitestaffr-ci-text">' + $( '<span>' ).text( data.text ).html() + '</span>' +
				'<span class="sitestaffr-ci-char-badge">' + data.text.length + ' / ' + maxLength + '</span>' +
				'<span class="sitestaffr-ci-status"></span>' +
				'<div class="sitestaffr-ci-actions">' +
				'<button type="button" class="sitestaffr-ci-edit" title="' + $( '<span>' ).text( i18n.edit || 'Edit' ).html() + '">' +
				'<span class="dashicons dashicons-edit-page"></span></button>' +
				'<button type="button" class="sitestaffr-ci-delete" title="' + $( '<span>' ).text( i18n.remove || 'Delete' ).html() + '">' +
				'<span class="dashicons dashicons-trash"></span></button>' +
				'</div></div>';
		}

		$textarea.on( 'input', function () {
			var len = this.value.length;
			$charCount.text( len );
			$charWrap.toggleClass( 'is-over', len > maxLength );
			$saveBtn.prop( 'disabled', 0 === len || len > maxLength );
		} );

		$addBtn.on( 'click', function () {
			if ( limit > 0 && count() >= limit ) {
				return;
			}
			resetForm();
			$form.show();
			$textarea.trigger( 'focus' );
		} );

		$form.find( '.sitestaffr-ci-cancel' ).on( 'click', resetForm );

		$saveBtn.on( 'click', function () {
			var text = ssTrim( $textarea.val() );
			if ( ! text || text.length > maxLength ) {
				return;
			}
			var id = $editId.val();
			$saveBtn.prop( 'disabled', true );

			$.post( window.ajaxurl, {
				action: 'sitestaffr_save_custom_instruction',
				nonce: opts.nonce,
				id: id,
				text: text
			}, function ( response ) {
				if ( response && response.success ) {
					if ( id ) {
						var $card = $list.find( '[data-ci-id="' + id + '"]' );
						$card.find( '.sitestaffr-ci-text' ).text( response.data.text );
						$card.find( '.sitestaffr-ci-char-badge' ).text( response.data.text.length + ' / ' + maxLength );
					} else {
						$list.append( buildCard( response.data ) );
					}
					resetForm();
					refreshChrome();
					changed();
				} else {
					notify( ( response && response.data && response.data.message ) || i18n.saveFailed );
					$saveBtn.prop( 'disabled', false );
				}
			} ).fail( function () {
				notify( i18n.saveFailed );
				$saveBtn.prop( 'disabled', false );
			} );
		} );

		$list.on( 'change', '.sitestaffr-ci-toggle', function () {
			var $input = $( this );
			var $card = $input.closest( '.sitestaffr-ci-card' );
			var id = $card.data( 'ci-id' );
			var value = $input.is( ':checked' ) ? '1' : '0';
			// Instant-save: status feedback only, no dirty tracking.
			var status = window.SiteStaffrSaveUX.status( $card.find( '.sitestaffr-ci-status' ) );

			$card.toggleClass( 'is-disabled', '0' === value );
			status.saving();

			function revert( refused ) {
				// A refusal the server explains is not a failed save; the dialog says why.
				if ( true === refused ) {
					status.clear();
				} else {
					status.error();
				}
				$input.prop( 'checked', ! $input.is( ':checked' ) );
				$card.toggleClass( 'is-disabled', ! $input.is( ':checked' ) );
			}

			$.post( window.ajaxurl, {
				action: 'sitestaffr_toggle_custom_instruction',
				nonce: opts.nonce,
				id: id,
				value: value
			}, function ( response ) {
				if ( response && response.success ) {
					status.saved();
					changed();
				} else {
					// The plan allowance is the one refusal the owner can act on, so say it.
					var message = response && response.data && response.data.message;
					revert( !! message );
					if ( message ) {
						notify( message );
					}
				}
			} ).fail( function () {
				revert( false );
			} );
		} );

		$list.on( 'click', '.sitestaffr-ci-edit', function () {
			var $card = $( this ).closest( '.sitestaffr-ci-card' );
			var text = $card.find( '.sitestaffr-ci-text' ).text();
			resetForm();
			$editId.val( $card.data( 'ci-id' ) );
			$textarea.val( text );
			$charCount.text( text.length );
			$saveBtn.prop( 'disabled', false );
			$form.show();
			$textarea.trigger( 'focus' );
		} );

		$list.on( 'click', '.sitestaffr-ci-delete', function () {
			var $card = $( this ).closest( '.sitestaffr-ci-card' );
			var id = $card.data( 'ci-id' );

			window.SiteStaffrModal.confirm( {
				message: i18n.confirmDelete,
				danger: true
			} ).then( function ( ok ) {
				if ( ! ok ) {
					return;
				}
				$.post( window.ajaxurl, {
					action: 'sitestaffr_delete_custom_instruction',
					nonce: opts.nonce,
					id: id
				}, function ( response ) {
					if ( response && response.success ) {
						$card.remove();
						if ( String( $editId.val() ) === String( id ) ) {
							resetForm();
						}
						refreshChrome();
						changed();
					} else {
						notify( ( response && response.data && response.data.message ) || i18n.saveFailed );
					}
				} ).fail( function () {
					notify( i18n.saveFailed );
				} );
			} );
		} );

		refreshChrome();

		return { list: list, count: count, root: $root };
	}

	window.SiteStaffrCustomInstructions = { init: init };
} )( jQuery );
