/**
 * SiteStaffr Conversations List Controls
 *
 * Makes a whole history row open its conversation, applies the date range as soon as
 * it is chosen, and adds a mobile select-all checkbox to the Trash bulk actions.
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/admin/js
 * @since      1.2.3
 */

( function() {
    'use strict';

    var d = window.sitestaffrCallsListData || {};

    var injectMobileSelectAll = function() {
        document.querySelectorAll( '.sitestaffr-calls-list-page .bulkactions' ).forEach( function( ba ) {
            if ( ba.querySelector( '.sitestaffr-mobile-select-all' ) ) {
                return;
            }

            var form = ba.closest( 'form' );
            if ( ! form ) {
                return;
            }

            var wrap = document.createElement( 'label' );
            wrap.className = 'sitestaffr-mobile-select-all-wrap';

            var cb = document.createElement( 'input' );
            cb.type = 'checkbox';
            cb.className = 'sitestaffr-mobile-select-all';
            cb.title = d.i18n.selectAll;

            var cbText = document.createElement( 'span' );
            cbText.textContent = d.i18n.selectAll;

            cb.addEventListener( 'change', function() {
                var checked = cb.checked;

                form.querySelectorAll( 'input[name="call_ids[]"]' ).forEach( function( box ) {
                    box.checked = checked;
                } );

                form.querySelectorAll( '.sitestaffr-mobile-select-all' ).forEach( function( peer ) {
                    if ( peer !== cb ) {
                        peer.checked = checked;
                    }
                } );
            } );

            wrap.appendChild( cb );
            wrap.appendChild( cbText );
            ba.insertBefore( wrap, ba.firstChild );
        } );
    };

    var initCallsListControls = function() {
        // A date range applies as soon as it is chosen.
        var sel = document.getElementById( 'sitestaffr-filter-date' );
        if ( sel && ! sel.dataset.sitestaffrBound ) {
            sel.addEventListener( 'change', function() {
                if ( sel.form ) {
                    sel.form.submit();
                }
            } );
            sel.dataset.sitestaffrBound = '1';
        }

        // The whole row is a link to the conversation (its About title is the real one).
        var table = document.querySelector( '.sitestaffr-htable' );
        if ( table && ! table.dataset.sitestaffrBound ) {
            table.addEventListener( 'click', function( e ) {
                var row = e.target.closest( 'tr[data-href]' );
                if ( ! row || e.target.closest( 'a, button, input, select, label' ) || window.getSelection().toString() ) {
                    return;
                }
                window.location.href = row.getAttribute( 'data-href' );
            } );
            table.dataset.sitestaffrBound = '1';
        }

        injectMobileSelectAll();
        window.setTimeout( injectMobileSelectAll, 0 );
        window.setTimeout( injectMobileSelectAll, 200 );
        window.setTimeout( injectMobileSelectAll, 600 );
    };

    if ( document.readyState === 'loading' ) {
        document.addEventListener( 'DOMContentLoaded', initCallsListControls );
    } else {
        initCallsListControls();
    }

    window.addEventListener( 'load', injectMobileSelectAll );
    window.addEventListener( 'resize', injectMobileSelectAll );
} )();
