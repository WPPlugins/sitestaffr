/**
 * SiteStaffr Settings Page — admin JS
 *
 * Handles all interactive behavior for the Settings admin page:
 *   - Copy phone-number button
 *   - Guidance modal open/close/escape
 *   - Business-name inline validation + AJAX save (business settings)
 *   - Business description & custom greeting character counters
 *   - Greeting tone preview audio
 *   - Business phone formatting
 *   - Test email send
 *   - Notification settings AJAX save
 *   - Business hours editor (radio choice + custom schedule builder)
 *   - Generate Description from Website button
 *
 * All PHP-injected values are consumed via `window.sitestaffrSettingsPageData`
 * (aliased as `d`). That object is populated by wp_localize_script() in the
 * plugin's admin class before this file is enqueued.
 *
 * @package SiteStaffr
 * @since   1.3.0
 */

(function( $ ) {
	'use strict';
	// jQuery 4 drops $.trim (WordPress 7.3); same result for null and undefined.
	var ssTrim = function (v) { return v == null ? '' : String(v).trim(); };

	var d = window.sitestaffrSettingsPageData || {};

	$( document ).ready( function() {

		// ── Copy Phone Number Button ─────────────────────────────────────────

		$( '#sitestaffr-copy-settings-number' ).on( 'click', function() {
			var $button      = $( this );
			var number       = $button.data( 'number' );
			var $text        = $button.find( '.sitestaffr-copy-text' );
			var originalText = $text.text();

			if ( navigator.clipboard && navigator.clipboard.writeText ) {
				navigator.clipboard.writeText( number ).then( function() {
					$button.addClass( 'sitestaffr-copied' );
					$text.text( d.i18n.copied );

					setTimeout( function() {
						$button.removeClass( 'sitestaffr-copied' );
						$text.text( originalText );
					}, 2000 );
				} ).catch( function( err ) {
					console.error( 'Failed to copy:', err );
					alert( d.i18n.copyFailed );
				} );
			} else {
				// Fallback for older browsers.
				var tempInput = $( '<input>' );
				$( 'body' ).append( tempInput );
				tempInput.val( number ).select();
				try {
					document.execCommand( 'copy' );
					$button.addClass( 'sitestaffr-copied' );
					$text.text( d.i18n.copied );

					setTimeout( function() {
						$button.removeClass( 'sitestaffr-copied' );
						$text.text( originalText );
					}, 2000 );
				} catch ( err ) {
					alert( d.i18n.copyFailed );
				}
				tempInput.remove();
			}
		} );

		// ── Guidance Modal ───────────────────────────────────────────────────
		// Chrome (Esc, focus trap, focus-return, scroll lock) comes from the
		// shared component; the backdrop element keeps its own close trigger.

		var guidanceEl = document.querySelector( '[data-sitestaffr-guidance-modal]' );
		var guidanceController = guidanceEl && window.SiteStaffrModal
			? window.SiteStaffrModal.enhance( guidanceEl, {
				card: '.sitestaffr-business-guidance-dialog'
			} )
			: null;

		$( '[data-sitestaffr-guidance-open]' ).on( 'click', function() {
			if ( guidanceController ) {
				guidanceController.open();
			}
		} );

		$( '[data-sitestaffr-guidance-close]' ).on( 'click', function() {
			if ( guidanceController ) {
				guidanceController.close();
			}
		} );

		// Prevent accidental Enter-key form submission — save immediately instead
		// of waiting out the debounce.
		$( '.sitestaffr-settings-form' ).on( 'submit', function( e ) {
			e.preventDefault();
			saveBusinessSettings();
		} );

		// ── Unsaved-changes guard ────────────────────────────────────────────
		// Kept as the backstop for autosave rather than as the primary mechanism:
		// a change is dirty for the debounce interval, and for however long a
		// save takes or a failed one stays failed. Marked clean on every
		// successful save. My AI Agent and Widget & Button have used this shared
		// helper since 1.33.8; Settings loaded it as a dependency and never
		// called it, so a flipped toggle was lost on reload in silence.

		var dirtyBusiness = window.SiteStaffrSaveUX
			? window.SiteStaffrSaveUX.trackDirty(
				$( '#sitestaffr-business-save-status' ).closest( '.sitestaffr-settings-card' )
			)
			: null;

		// ── Inline Business Name Validation ─────────────────────────────────

		var $businessNameField       = $( 'input[name="sitestaffr_settings\\[business_name\\]"]' );
		var $businessNameInlineError = null;
		var businessNameTouched      = false;

		if ( $businessNameField.length ) {
			$businessNameInlineError = $( '<p id="sitestaffr-business-name-inline-error" class="description" style="display:none;color:#dc3232;margin-top:6px;"></p>' );
			$businessNameField.after( $businessNameInlineError );
		}

		function validateBusinessNameInline( showFeedback ) {
			if ( ! $businessNameField.length ) {
				return true;
			}
			var value   = ( $businessNameField.val() || '' ).trim();
			var isValid = value.length > 0;

			if ( ! isValid ) {
				$businessNameField.attr( 'aria-invalid', 'true' );
				if ( showFeedback && $businessNameInlineError ) {
					$businessNameInlineError.text( d.i18n.businessNameRequired ).show();
				}
			} else {
				$businessNameField.removeAttr( 'aria-invalid' );
				if ( $businessNameInlineError ) {
					$businessNameInlineError.hide().text( '' );
				}
			}

			return isValid;
		}

		$businessNameField.on( 'blur', function() {
			businessNameTouched = true;
			validateBusinessNameInline( true );
		} );

		$businessNameField.on( 'input', function() {
			var value = ( $businessNameField.val() || '' ).trim();
			if ( businessNameTouched || value.length === 0 ) {
				validateBusinessNameInline( true );
			} else {
				validateBusinessNameInline( false );
			}
		} );

		// ── Autosave Business Settings ───────────────────────────────────────
		//
		// There is no Save button on this card. It sat beside "Update now" and
		// both read as "Update…", which is the same confusion one level up from
		// the one that control exists to fix. Instant-save is already how My AI
		// Agent's toggles and voice select behave, so Settings was the odd one
		// out rather than this being a new idea.

		var SAVE_DEBOUNCE_MS = 900;
		var saveTimer    = null;
		var saveInFlight = false;
		var savePending  = false;
		var saveStatus   = window.SiteStaffrSaveUX
			? window.SiteStaffrSaveUX.status( '#sitestaffr-business-save-status' )
			: null;

		function saveBusinessSettings() {
			var $status     = $( '#sitestaffr-business-save-status' );

			var businessName        = $( 'input[name="sitestaffr_settings\\[business_name\\]"]' ).val();
			var businessPhone       = $( 'input[name="sitestaffr_settings\\[business_phone\\]"]' ).val();
			var businessContext     = $( 'textarea[name="sitestaffr_settings\\[business_context\\]"]' ).val();
			// business_profile is deliberately NOT collected or sent. It is edited on
			// My AI Agent → Blog Agent → Profile, and this is a debounced autosave — sending
			// an empty string for a field this screen no longer renders would wipe the stored
			// profile on the next keystroke anywhere in Business Information. Omitting the key
			// is what makes the server's "absent means leave it alone" branch fire. The greeting
			// and tone are left out for the same reason: they live on My AI Agent (#354).
			var businessHours       = $( 'input[name="sitestaffr_settings\\[business_hours\\]"]' ).val();
			var aiVoice             = $( 'select[name="sitestaffr_settings\\[ai_voice\\]"]' ).val();
			// Since 1.42.17 this screen owns the Agent Summary's opt-in only. The
			// Detailed Profile's toggle lives on Blog Agent → Profile and is NOT sent
			// from here — sending it absent would read as unticked and switch the
			// other screen's toggle off on every autosave.
			var autoUpdateSummary   = $( '#auto_update_summary' ).is( ':checked' ) ? 1 : 0;

			businessName = ( businessName || '' ).trim();
			// The business name is required, and autosaving an empty one would
			// bounce off the server on every keystroke while somebody retypes it.
			// The inline error already says what is wrong, so the change is simply
			// held — and the dirty guard keeps warning until it can be saved.
			// Focus is NOT stolen here as the old click handler did: the cursor
			// may be in another field entirely when a debounced save fires.
			if ( ! validateBusinessNameInline( true ) ) {
				if ( saveStatus ) {
					saveStatus.error( d.i18n.businessNameRequired );
				}
				return;
			}

			// One request at a time. A change made mid-flight is not dropped; it
			// re-runs once the current save answers.
			if ( saveInFlight ) {
				savePending = true;
				return;
			}
			saveInFlight = true;

			customGreeting = customGreeting.replace( /[\r\n\t]+/g, ' ' );
			customGreeting = customGreeting.replace( /\s+/g, ' ' ).trim();
			customGreeting = customGreeting.replace( /[\u2600-\u27BF]|[\uD83C-\uDBFF][\uDC00-\uDFFF]|\u200D|\uFE0F/g, '' );
			if ( customGreeting.length > 250 ) {
				customGreeting = customGreeting.substring( 0, 250 );
			}
			$( 'input[name="sitestaffr_settings\\[custom_greeting\\]"]' ).val( customGreeting );

			if ( saveStatus ) {
				saveStatus.saving();
			} else {
				$status.html( '' );
			}

			$.ajax( {
				url:  ajaxurl,
				type: 'POST',
				data: {
					action:               'sitestaffr_save_business_settings',
					nonce:                d.nonces.admin,
					business_name:        businessName,
					business_phone:       businessPhone,
					business_context:     businessContext,
					auto_update_summary:  autoUpdateSummary,
					business_hours:       businessHours,
					ai_voice:             aiVoice
				},
				success: function( response ) {
					if ( response.success ) {
						if ( dirtyBusiness ) {
							dirtyBusiness.markClean();
						}
						if ( saveStatus ) {
							saveStatus.saved( d.i18n.settingsSaved );
						}
					} else if ( saveStatus ) {
						saveStatus.error(
							response.data && response.data.message ? response.data.message : d.i18n.saveFailed
						);
					}
				},
				error: function() {
					if ( saveStatus ) {
						saveStatus.error( d.i18n.networkError );
					}
				},
				complete: function() {
					saveInFlight = false;
					if ( savePending ) {
						savePending = false;
						saveBusinessSettings();
					}
				}
			} );
		}

		// Typing is debounced; a toggle, select or radio is a finished decision
		// and saves at once.
		var $businessCard = $( '#sitestaffr-business-save-status' ).closest( '.sitestaffr-settings-card' );

		function queueBusinessSave() {
			if ( saveTimer ) {
				window.clearTimeout( saveTimer );
			}
			saveTimer = window.setTimeout( saveBusinessSettings, SAVE_DEBOUNCE_MS );
		}

		$businessCard.on( 'input', 'input[type="text"], input[type="tel"], input[type="email"], textarea', queueBusinessSave );
		$businessCard.on( 'change', 'select, input[type="checkbox"], input[type="radio"]', function() {
			if ( saveTimer ) {
				window.clearTimeout( saveTimer );
			}
			saveBusinessSettings();
		} );

		// A debounced save that has not fired yet would be lost on navigation.
		// The dirty guard still warns, but flushing first means there is usually
		// nothing left to warn about.
		$( window ).on( 'pagehide', function() {
			if ( saveTimer && dirtyBusiness && dirtyBusiness.isDirty() ) {
				window.clearTimeout( saveTimer );
				saveBusinessSettings();
			}
		} );

		// ── Business Description Character Counter ───────────────────────────

		( function() {
			var $textarea = $( '#business_context' );
			var $counter  = $( '#sitestaffr-business-context-counter' );

			if ( ! $textarea.length || ! $counter.length ) {
				return;
			}

			var maxLength = parseInt( $counter.data( 'maxlength' ), 10 ) || 1200;

			function updateBusinessDescriptionCounter() {
				var value = $textarea.val() || '';

				// Hard clamp for defensive consistency on pasted content.
				if ( value.length > maxLength ) {
					value = value.substring( 0, maxLength );
					$textarea.val( value );
				}

				$counter.find( '.sitestaffr-char-current' ).text( value.length );
				$counter.toggleClass( 'warning', value.length > Math.floor( maxLength * 0.9 ) );
			}

			$textarea.on( 'input', updateBusinessDescriptionCounter );
			updateBusinessDescriptionCounter();
		} )();

		// The Detailed Profile counter moved with its field to admin-blog-agent.js
		// (Blog Agent → Profile). Nothing on this screen renders #business_profile.

		// ── Custom Greeting Character Counter ───────────────────────────────

		( function() {
			var $input   = $( '#custom_greeting' );
			var $counter = $( '#sitestaffr-custom-greeting-counter' );

			if ( ! $input.length || ! $counter.length ) {
				return;
			}

			var maxLength = parseInt( $counter.data( 'maxlength' ), 10 ) || 250;

			function sanitizeGreeting( value, trimEdges ) {
				var output = ( value || '' ).replace( /[\r\n\t]+/g, ' ' );
				output = output.replace( /\s+/g, ' ' );
				if ( trimEdges ) {
					output = output.trim();
				}
				output = output.replace( /[\u2600-\u27BF]|[\uD83C-\uDBFF][\uDC00-\uDFFF]|\u200D|\uFE0F/g, '' );
				if ( output.length > maxLength ) {
					output = output.substring( 0, maxLength );
				}
				return output;
			}

			function updateGreetingUi( trimEdges ) {
				var sanitized = sanitizeGreeting( $input.val(), !! trimEdges );
				if ( $input.val() !== sanitized ) {
					$input.val( sanitized );
				}

				$counter.find( '.sitestaffr-char-current' ).text( sanitized.length );
				$counter.toggleClass( 'warning', sanitized.length > Math.floor( maxLength * 0.9 ) );
			}

			$input.on( 'input', function() {
				updateGreetingUi( false );
			} );
			$input.on( 'blur', function() {
				updateGreetingUi( true );
			} );

			updateGreetingUi( false );
		} )();

		// ── Greeting Tone Preview ────────────────────────────────────────────

		( function() {
			var $toneSelect = $( '#custom_greeting_tone' );
			var $previewBtn = $( '#sitestaffr-greeting-tone-preview-btn' );

			if ( ! $toneSelect.length || ! $previewBtn.length ) {
				return;
			}

			var audio = window.sitestaffrTonePreviewAudio || new Audio();
			window.sitestaffrTonePreviewAudio = audio;

			function getToneSampleUrl( toneKey ) {
				return d.pluginUrl + 'assets/audio/greeting-tone-samples/' + toneKey + '.mp3?v=' + d.pluginVersion;
			}

			function setButtonState( isPlaying ) {
				var $icon = $previewBtn.find( '.dashicons' );
				var $text = $previewBtn.find( '.sitestaffr-greeting-tone-preview-text' );
				if ( isPlaying ) {
					$icon.removeClass( 'dashicons-controls-play' ).addClass( 'dashicons-controls-pause' );
					$text.text( d.i18n.stop );
					$previewBtn.addClass( 'is-playing' );
				} else {
					$icon.removeClass( 'dashicons-controls-pause' ).addClass( 'dashicons-controls-play' );
					$text.text( d.i18n.preview );
					$previewBtn.removeClass( 'is-playing' );
				}
			}

			function stopPlayback() {
				audio.pause();
				audio.currentTime = 0;
				setButtonState( false );
			}

			$toneSelect.on( 'change', function() {
				var tone = ( $toneSelect.val() || 'warm_neutral' ).toString();
				$previewBtn.attr( 'data-tone', tone );
				if ( ! audio.paused ) {
					stopPlayback();
				}
			} );

			$previewBtn.on( 'click', function() {
				var tone = ( $toneSelect.val() || 'warm_neutral' ).toString();
				var url  = getToneSampleUrl( tone );

				if ( ! audio.paused ) {
					stopPlayback();
					return;
				}

				audio.src = url;
				audio.play().then( function() {
					setButtonState( true );
				} ).catch( function() {
					setButtonState( false );
					alert( d.i18n.tonePreviewUnavailable );
				} );
			} );

			audio.addEventListener( 'ended', function() {
				setButtonState( false );
			} );
			audio.addEventListener( 'error', function() {
				setButtonState( false );
			} );

			setButtonState( false );
		} )();

		// ── Business Phone Formatting ────────────────────────────────────────

		$( document ).on( 'input', '#business_phone', function() {
			var value = this.value.replace( /\D/g, '' );

			if ( value.length > 0 ) {
				if ( value.length <= 3 ) {
					value = '(' + value;
				} else if ( value.length <= 6 ) {
					value = '(' + value.substring( 0, 3 ) + ') ' + value.substring( 3 );
				} else {
					value = '(' + value.substring( 0, 3 ) + ') ' + value.substring( 3, 6 ) + '-' + value.substring( 6, 10 );
				}
			}

			this.value = value;
		} );

		// ── Business Hours Editor ────────────────────────────────────────────

		( function() {
			var hiddenInput       = document.getElementById( 'business_hours' );
			var scheduleBuilder   = document.getElementById( 'settings-schedule-builder' );
			// Hydration writes the hidden field too; only edits after it should save.
			var hoursReady        = false;
			var hourChoiceInputs  = document.querySelectorAll( 'input[name="hours_choice"]' );

			if ( ! hiddenInput || ! scheduleBuilder || ! hourChoiceInputs.length ) {
				return; // Elements not found, skip initialization.
			}

			function generateTimeOptions() {
				var times = [];
				for ( var hour = 0; hour < 24; hour++ ) {
					for ( var min = 0; min < 60; min += 30 ) {
						var displayHour = hour === 0 ? 12 : ( hour > 12 ? hour - 12 : hour );
						var ampm        = hour < 12 ? 'AM' : 'PM';
						var displayMin  = min.toString().length === 1 ? '0' + min : min.toString();
						times.push( displayHour + ':' + displayMin + ' ' + ampm );
					}
				}
				return times;
			}

			function initScheduleBuilder() {
				var days  = [ 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday' ];
				var times = generateTimeOptions();

				days.forEach( function( day, index ) {
					var startSelect = document.querySelector( '.start-time[data-day="' + day + '"]' );
					var endSelect   = document.querySelector( '.end-time[data-day="' + day + '"]' );

					if ( ! startSelect || ! endSelect ) {
						return;
					}

					// Clear existing options.
					startSelect.innerHTML = '';
					endSelect.innerHTML   = '';

					// Populate time dropdowns.
					times.forEach( function( time ) {
						startSelect.add( new Option( time, time ) );
						endSelect.add( new Option( time, time ) );
					} );

					// Set defaults.
					if ( index < 5 ) { // Weekdays.
						var toggle = document.querySelector( '.day-open-toggle[data-day="' + day + '"]' );
						if ( toggle ) {
							toggle.checked   = true;
							startSelect.value = '9:00 AM';
							endSelect.value   = '5:00 PM';
							toggleDayInputs( day, true );
						}
					} else { // Weekends.
						var toggle = document.querySelector( '.day-open-toggle[data-day="' + day + '"]' ); // jshint ignore:line
						if ( toggle ) {
							toggle.checked = false;
							toggleDayInputs( day, false );
						}
					}
				} );
			}

			function toggleDayInputs( day, isOpen ) {
				var timeInputs  = document.querySelector( '.sitestaffr-time-inputs[data-day="' + day + '"]' );
				var toggleLabel = document.querySelector( '.day-open-toggle[data-day="' + day + '"] + .toggle-label' );

				if ( timeInputs && toggleLabel ) {
					if ( isOpen ) {
						timeInputs.style.display  = 'flex';
						toggleLabel.textContent    = 'Open';
					} else {
						timeInputs.style.display  = 'none';
						toggleLabel.textContent    = 'Closed';
					}
				}
			}

			function parseAndPopulateSchedule( hoursString ) {
				// Parse saved hours and populate schedule builder.
				// Example: "Mon: 9:00 AM-5:00 PM, Tue: 9:00 AM-5:00 PM, ..."
				if ( ! hoursString || hoursString === '24/7' || hoursString === 'Mon-Fri 9am-5pm, Sat-Sun Closed' ) {
					return; // Use defaults.
				}

				var days    = [ 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday' ];
				var dayAbbr = [ 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun' ];

				dayAbbr.forEach( function( abbr, index ) {
					var day   = days[ index ];
					var regex = new RegExp( abbr + ':\\s*([^,]+)', 'i' );
					var match = hoursString.match( regex );

					if ( match ) {
						var timeStr = match[ 1 ].trim();
						var toggle  = document.querySelector( '.day-open-toggle[data-day="' + day + '"]' );

						if ( ! toggle ) {
							return;
						}

						if ( timeStr.toLowerCase() === 'closed' ) {
							toggle.checked = false;
							toggleDayInputs( day, false );
						} else {
							// Parse times: "9:00 AM-5:00 PM".
							var timeParts = timeStr.split( '-' );
							if ( timeParts.length === 2 ) {
								var startTime  = timeParts[ 0 ].trim();
								var endTime    = timeParts[ 1 ].trim();
								var startSelect = document.querySelector( '.start-time[data-day="' + day + '"]' );
								var endSelect   = document.querySelector( '.end-time[data-day="' + day + '"]' );

								toggle.checked = true;
								if ( startSelect && endSelect ) {
									startSelect.value = startTime;
									endSelect.value   = endTime;
								}
								toggleDayInputs( day, true );
							}
						}
					}
				} );
			}

			function determineSelectedRadio( hoursString ) {
				if ( hoursString === '24/7' ) {
					return '24/7';
				} else if ( hoursString === 'Mon-Fri 9am-5pm, Sat-Sun Closed' ) {
					return 'standard';
				} else {
					return 'custom';
				}
			}

			function collectScheduleData() {
				var schedule  = [];
				var days      = [ 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday' ];
				var dayNames  = [ 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun' ];

				days.forEach( function( day, index ) {
					var toggle = document.querySelector( '.day-open-toggle[data-day="' + day + '"]' );

					if ( toggle && toggle.checked ) {
						var start = document.querySelector( '.start-time[data-day="' + day + '"]' ).value;
						var end   = document.querySelector( '.end-time[data-day="' + day + '"]' ).value;
						schedule.push( dayNames[ index ] + ': ' + start + '-' + end );
					} else {
						schedule.push( dayNames[ index ] + ': Closed' );
					}
				} );

				return schedule.join( ', ' );
			}

			function updateBusinessHoursHiddenField() {
				var selectedRadio = document.querySelector( 'input[name="hours_choice"]:checked' );
				if ( ! selectedRadio ) {
					return;
				}

				var newValue;
				if ( selectedRadio.value === '24/7' ) {
					newValue = '24/7';
				} else if ( selectedRadio.value === 'standard' ) {
					newValue = 'Mon-Fri 9am-5pm, Sat-Sun Closed';
				} else {
					newValue = collectScheduleData();
				}

				if ( hiddenInput.value === newValue ) {
					return;
				}
				hiddenInput.value = newValue;

				// A hidden input written with .value fires nothing, so autosave
				// would never see the hours change — the one field on this card
				// that is computed rather than typed. This is also why the
				// initial hydration below must not look like an edit.
				if ( hoursReady ) {
					$( hiddenInput ).trigger( 'change' );
				}
			}

			function updateHoursUIForSelection( selectedValue ) {
				if ( selectedValue === 'custom' ) {
					scheduleBuilder.style.display = 'block';
				} else {
					scheduleBuilder.style.display = 'none';
				}
			}

			// Initialize schedule builder first so custom parsing can target populated dropdowns.
			initScheduleBuilder();

			// Pre-select based on saved value and hydrate custom schedule when needed.
			var selectedRadio = determineSelectedRadio( hiddenInput.value );
			var selectedInput = document.querySelector( 'input[name="hours_choice"][value="' + selectedRadio + '"]' );
			if ( selectedInput ) {
				selectedInput.checked = true;
			}
			if ( selectedRadio === 'custom' ) {
				parseAndPopulateSchedule( hiddenInput.value );
			}
			updateHoursUIForSelection( selectedRadio );
			updateBusinessHoursHiddenField();
			// Everything above is hydration from what is already stored. Only
			// changes made after this point are the owner editing their hours.
			hoursReady = true;

			hourChoiceInputs.forEach( function( radio ) {
				radio.addEventListener( 'change', function() {
					updateHoursUIForSelection( this.value );
					updateBusinessHoursHiddenField();
				} );
			} );

			document.querySelectorAll( '.day-open-toggle' ).forEach( function( toggle ) {
				toggle.addEventListener( 'change', function() {
					toggleDayInputs( this.dataset.day, this.checked );
					updateBusinessHoursHiddenField();
				} );
			} );

			document.querySelectorAll( '.start-time, .end-time' ).forEach( function( selectEl ) {
				selectEl.addEventListener( 'change', function() {
					updateBusinessHoursHiddenField();
				} );
			} );
		} )();

		// ── Update now: read new and changed pages, then rewrite the profile ──
		// One operation. The toggle above this button runs the same thing without
		// anyone pressing it; there is no second action anywhere on this screen.

		( function() {
			var $btn = $( '#btn-settings-refresh-knowledge' );
			if ( ! $btn.length ) {
				return;
			}

			var POLL_BUDGET_MS = 15 * 60 * 1000;

			var $card     = $btn.closest( '.sitestaffr-profile-update' );
			var $status   = $( '#sitestaffr-gen-status' );
			var $progress = $card.find( '.sitestaffr-gen-progress' );
			var $confirm  = $card.find( '.sitestaffr-profile-write-confirm' );
			var $summary  = $( '#business_context' );
			var pollTimer = null;
			var pollDelay = 2500;
			var startedAt = 0;

			function setStatus( type, message ) {
				$status
					.removeClass( 'sitestaffr-gen-success sitestaffr-gen-error sitestaffr-gen-loading' )
					.addClass( 'sitestaffr-gen-' + type )
					.show()
					.text( message );
			}

			function finish() {
				$btn.prop( 'disabled', false ).find( '.dashicons' ).removeClass( 'sitestaffr-spin' );
				$progress.removeClass( 'is-active' );
			}

			function jobAjax( action, extra ) {
				return $.ajax( {
					url:  ajaxurl,
					type: 'POST',
					data: $.extend( { action: action, nonce: d.nonces.identityJob }, extra || {} )
				} );
			}

			function apply( job ) {
				if ( ! job || ! job.status ) {
					finish();
					setStatus( 'error', d.i18n.generationFailed );
					return;
				}

				if ( job.status === 'up_to_date' ) {
					finish();
					setStatus( 'success', d.i18n.knowledgeUpToDate );
					return;
				}

				if ( job.status === 'failed' ) {
					finish();
					setStatus( 'error', job.error || d.i18n.generationFailed );
					return;
				}

				if ( job.status === 'done' ) {
					finish();
					// A run rewrites the Summary here AND the Blog Agent's Detailed
					// Profile. Only the Summary is reflected back, because this screen
					// no longer renders the profile — the server has already stored
					// both, so the Profile tab shows the new text when it is opened.
					if ( job.description ) {
						$summary.val( job.description ).trigger( 'input' );
					}
					if ( window.SiteStaffrSaveUX && dirtyBusiness ) {
						dirtyBusiness.markClean();
					}
					setStatus( 'success', d.i18n.knowledgeUpdated );
					return;
				}

				// queued | syncing | generating.
				if ( job.status === 'generating' ) {
					setStatus( 'loading', d.i18n.knowledgeWritingProfile );
				} else if ( job.total ) {
					setStatus( 'loading', d.i18n.knowledgeReading
						.replace( '%1', job.done + 1 > job.total ? job.total : job.done + 1 )
						.replace( '%2', job.total ) );
				} else {
					setStatus( 'loading', d.i18n.knowledgeStarting );
				}

				// The job advances one page per cron tick, so a fixed 2.5s poll asks
				// far more often than the answer can change. Back off toward 15s,
				// and stop asking after POLL_BUDGET_MS: a host with broken cron
				// would otherwise poll forever behind an open tab.
				if ( pollTimer ) {
					clearTimeout( pollTimer );
				}
				if ( Date.now() - startedAt > POLL_BUDGET_MS ) {
					finish();
					setStatus( 'loading', d.i18n.knowledgeStillRunning );
					return;
				}
				pollDelay = Math.min( Math.round( pollDelay * 1.4 ), 15000 );
				pollTimer = setTimeout( function() {
					jobAjax( 'sitestaffr_identity_job_status' )
						.then( function( resp ) {
							apply( resp && resp.success ? resp.data : null );
						} )
						.fail( function() {
							// A dropped poll is not a failed job — it runs on cron.
							apply( { status: 'queued', total: 0, done: 0 } );
						} );
				}, pollDelay );
			}

			function hasOwnText() {
				return ssTrim( $summary.val() || '' ) !== '' ||
					ssTrim( $profile.val() || '' ) !== '';
			}

			function run() {
				$confirm.prop( 'hidden', true );
				// The ripple markup and its keyframes were already in the card; only
				// the class that triggers them was left behind on the old button.
				$btn.addClass( 'is-pressing' );
				window.setTimeout( function() {
					$btn.removeClass( 'is-pressing' );
				}, 260 );
				$btn.prop( 'disabled', true ).find( '.dashicons' ).addClass( 'sitestaffr-spin' );
				$progress.addClass( 'is-active' );
				setStatus( 'loading', d.i18n.knowledgeStarting );
				pollDelay = 2500;
				startedAt = Date.now();

				jobAjax( 'sitestaffr_start_identity_job', { scope: 'changed', target: 'summary' } )
					.then( function( resp ) {
						apply( resp && resp.success ? resp.data : null );
					} )
					.fail( function() {
						finish();
						setStatus( 'error', d.i18n.networkError );
					} );
			}

			// Updating rewrites the two boxes, so it asks first when there is
			// wording to lose. Empty boxes have nothing to confirm away.
			$btn.on( 'click', function() {
				if ( $btn.prop( 'disabled' ) ) {
					return;
				}
				if ( hasOwnText() ) {
					$status.hide().text( '' );
					$confirm.prop( 'hidden', false );
					$confirm.find( '.sitestaffr-profile-write-go' ).trigger( 'focus' );
					return;
				}
				run();
			} );

			$confirm.on( 'click', '.sitestaffr-profile-write-cancel', function() {
				$confirm.prop( 'hidden', true );
				$btn.trigger( 'focus' );
			} );

			$confirm.on( 'click', '.sitestaffr-profile-write-go', run );
		} )();


		// ── Brand ────────────────────────────────────────────────────────────
		// Colors and logo. Autosaves like the cards around it; the whole card is
		// posted every time, so a removed color cannot read as "unchanged".

		( function() {
			var $card = $( '#sitestaffr-brand' );
			if ( ! $card.length || ! window.SiteStaffrSaveUX ) {
				return;
			}

			var $swatches  = $( '#sitestaffr-brand-swatches' );
			var max        = parseInt( $swatches.data( 'max' ), 10 ) || 5;
			var $appHeader = $( '#sitestaffr-brand-app-header' );

			// The App header pick: recorded before the card's own change handler saves it.
			$appHeader.find( 'input[name="sitestaffr_brand_app_header"]' ).on( 'change', function() {
				$appHeader.attr( 'data-picked', $( this ).val() );
			} );

			// After a save: no logo, nothing to pick; not picked yet, show the new logo's preset.
			function showAppHeader( state ) {
				if ( ! state ) {
					return;
				}
				$appHeader.prop( 'hidden', ! state.preset );
				$appHeader.attr( 'data-picked', state.pick || '' );
				$appHeader.find( 'input[value="' + ( state.pick || state.preset ) + '"]' ).prop( 'checked', true );
			}

			var auto = window.SiteStaffrSaveUX.autosave( {
				container: $card,
				status:    '#sitestaffr-brand-save-status',
				// Hold, don't fail, while a hex is half-typed: saving '#1f' would drop it.
				validate:  function() {
					return $swatches.find( '.sitestaffr-brand-color' ).filter( function() {
						return ! /^#([0-9a-f]{3}){1,2}$/i.test( ssTrim( $( this ).val() ) );
					} ).length === 0;
				},
				save:      function( done ) {
					var colors = $swatches.find( '.sitestaffr-brand-color' ).map( function() {
						return $( this ).val();
					} ).get();

					$.post( ajaxurl, {
						action:  'sitestaffr_save_brand',
						nonce:   d.nonces.admin,
						colors:  colors,
						logo_id: $( '#sitestaffr-brand-logo-id' ).val() || 0,
						icon_id: $( '#sitestaffr-brand-icon-id' ).val() || 0,
						// '' until the owner picks: the App header then follows the logo's shape.
						app_header: $appHeader.attr( 'data-picked' ) || ''
					} ).done( function( response ) {
						if ( response.success ) {
							showImage( 'logo', response.data.logo );
							showImage( 'icon', response.data.icon );
							showAppHeader( response.data.app_header );
							done( true, d.i18n.settingsSaved );
						} else {
							done( false, response.data && response.data.message ? response.data.message : d.i18n.saveFailed );
						}
					} ).fail( function() {
						done( false, d.i18n.networkError );
					} );
				}
			} );

			// The color pickers commit through .val(), which fires no event, and
			// iris fires continuously while a swatch is dragged, so queue(), not flush().
			function initPicker( $input ) {
				$input.wpColorPicker( {
					change: function( event, ui ) {
						$( event.target ).val( ui.color.toString() );
						auto.markDirty();
						auto.queue();
					}
				} );
			}

			// The first swatch is the primary; the last one cannot be removed.
			function refresh() {
				var $all = $swatches.find( '.sitestaffr-brand-swatch' );
				$all.find( '.sitestaffr-brand-swatch-role' ).text( '' );
				$all.first().find( '.sitestaffr-brand-swatch-role' ).text( d.i18n.brandPrimary );
				$all.find( '.sitestaffr-brand-swatch-remove' ).prop( 'hidden', $all.length < 2 );
				$( '#sitestaffr-brand-add-color' ).prop( 'hidden', $all.length >= max );
			}

			// The logo and the square icon: the image in use (possibly the WordPress one,
			// resolved by the server) and where it came from.
			function showImage( kind, img ) {
				if ( ! img ) {
					return;
				}
				$( '#sitestaffr-brand-' + kind + '-img' ).attr( 'src', img.url || '' ).prop( 'hidden', ! img.url );
				$( '#sitestaffr-brand-' + kind + '-empty' ).prop( 'hidden', !! img.url );
				$( '#sitestaffr-brand-' + kind + '-source' ).prop( 'hidden', ! img.is_site );
				$( '#sitestaffr-brand-' + kind + '-reset' ).prop( 'hidden', ! parseInt( $( '#sitestaffr-brand-' + kind + '-id' ).val(), 10 ) );
				$( '#sitestaffr-brand-' + kind + '-choose' ).text( img.url ? d.i18n.brandReplace : ( 'icon' === kind ? d.i18n.brandChooseIcon : d.i18n.brandChooseLogo ) );
			}

			$swatches.find( '.sitestaffr-brand-color' ).each( function() {
				initPicker( $( this ) );
			} );
			refresh();

			$( '#sitestaffr-brand-add-color' ).on( 'click', function() {
				// Rebuild the picker from a bare input: an initialized one does not clone.
				var $swatch = $swatches.find( '.sitestaffr-brand-swatch' ).first().clone();
				var $input  = $( '<input type="text" class="sitestaffr-brand-color" />' ).val( '#0a1f2b' );
				$swatch.find( '.wp-picker-container' ).replaceWith( $input );
				$swatches.append( $swatch );
				initPicker( $input );
				refresh();
				auto.markDirty();
				auto.flush();
			} );

			$swatches.on( 'click', '.sitestaffr-brand-swatch-remove', function() {
				$( this ).closest( '.sitestaffr-brand-swatch' ).remove();
				refresh();
				auto.markDirty();
				auto.flush();
			} );

			// Media library pickers for the logo and the icon, one frame each.
			$.each( [ 'logo', 'icon' ], function( i, kind ) {
				var frame = null;

				$( '#sitestaffr-brand-' + kind + '-choose' ).on( 'click', function() {
					if ( ! window.wp || ! wp.media ) {
						return;
					}
					if ( ! frame ) {
						frame = wp.media( {
							title:    'icon' === kind ? d.i18n.brandChooseIcon : d.i18n.brandChooseLogo,
							button:   { text: 'icon' === kind ? d.i18n.brandUseIcon : d.i18n.brandUseLogo },
							library:  { type: 'image' },
							multiple: false
						} );
						frame.on( 'select', function() {
							$( '#sitestaffr-brand-' + kind + '-id' ).val( frame.state().get( 'selection' ).first().toJSON().id );
							auto.markDirty();
							auto.flush();
						} );
					}
					frame.open();
				} );

				// Back to the WordPress one, which the server resolves and returns.
				$( '#sitestaffr-brand-' + kind + '-reset' ).on( 'click', function() {
					$( '#sitestaffr-brand-' + kind + '-id' ).val( 0 );
					auto.markDirty();
					auto.flush();
				} );
			} );
		} )();


		// ── Email Notifications ──────────────────────────────────────────────
		// Same autosave contract as Business Information: no Save button, toggles
		// commit at once, typing debounces. The payload is the WHOLE table every
		// time — a delta would silently switch off any event not included.

		( function() {
			var $card = $( '#sitestaffr-email-notifications' );
			if ( ! $card.length ) {
				return;
			}

			var emailTimer    = null;
			var emailInFlight = false;
			var emailPending  = false;
			var emailStatus   = window.SiteStaffrSaveUX
				? window.SiteStaffrSaveUX.status( '#sitestaffr-email-save-status' )
				: null;
			var emailDirty = window.SiteStaffrSaveUX
				? window.SiteStaffrSaveUX.trackDirty( $card )
				: null;

			var changeText     = d.i18n.emailChange;
			var useDefaultText = d.i18n.emailUseDefault;
			var noAddressText  = d.i18n.emailNoAddress;
			var plusMoreText   = d.i18n.emailPlusMore;

			function collect() {
				var data = {
					action:             'sitestaffr_save_email_notifications',
					nonce:              d.nonces.admin,
					default_email:      $( '#sitestaffr-email-default-address' ).val() || '',
					default_cc:         $( '#sitestaffr-email-default-cc' ).val() || '',
					notification_scope: $( '#sitestaffr_notification_scope' ).val() || ''
				};

				$card.find( '.sitestaffr-email-event' ).each( function() {
					var $row = $( this );
					var key  = $row.data( 'event' );
					data[ 'events[' + key + '][enabled]' ] = $row.find( '.sitestaffr-email-event-enabled' ).is( ':checked' ) ? 1 : 0;
					data[ 'events[' + key + '][email]' ]   = $row.find( '.sitestaffr-email-event-address' ).val() || '';
					data[ 'events[' + key + '][cc]' ]      = $row.find( '.sitestaffr-email-event-cc' ).val() || '';
					var $warn = $row.find( '.sitestaffr-email-event-warn' );
					if ( $warn.length ) {
						data[ 'events[' + key + '][warn]' ] = $warn.is( ':checked' ) ? 1 : 0;
					}
				} );

				return data;
			}

			function save() {
				if ( emailInFlight ) {
					emailPending = true;
					return;
				}
				emailInFlight = true;

				if ( emailStatus ) {
					emailStatus.saving();
				}

				$.ajax( {
					url:  ajaxurl,
					type: 'POST',
					data: collect(),
					success: function( response ) {
						if ( response.success ) {
							if ( emailDirty ) {
								emailDirty.markClean();
							}
							// The fallback warning is rendered server-side, so without
							// this it keeps warning about the WordPress admin after the
							// address that fixes it has already been saved.
							if ( response.data ) {
								$card.find( '.sitestaffr-email-health-warning' )
									.prop( 'hidden', ! response.data.health_falls_back );
								// Rows inherit the default, so editing the default two
								// fields away changes what five rows say.
								reflectRecipients( response.data.config );
							}
							if ( emailStatus ) {
								emailStatus.saved( d.i18n.settingsSaved );
							}
						} else if ( emailStatus ) {
							emailStatus.error(
								response.data && response.data.message ? response.data.message : d.i18n.saveFailed
							);
						}
					},
					error: function() {
						if ( emailStatus ) {
							emailStatus.error( d.i18n.networkError );
						}
					},
					complete: function() {
						emailInFlight = false;
						if ( emailPending ) {
							emailPending = false;
							save();
						}
					}
				} );
			}

			$card.on( 'input', 'input[type="email"], input[type="text"]', function() {
				if ( emailTimer ) {
					window.clearTimeout( emailTimer );
				}
				emailTimer = window.setTimeout( save, 900 );
			} );

			// Each row shows where it currently goes. Kept in sync here because the
			// default address it inherits can change two fields away, and a row
			// still showing the old address is worse than showing none.
			// Mirrors SiteStaffr_Email_Recipients::resolve(): an override replaces the
			// default outright, a CC equal to the primary is dropped, duplicates
			// collapse, and the list is capped.
			function ccList( raw, primary ) {
				var seen = {};
				var out  = [];
				$.each( String( raw || '' ).split( /[,\r\n]+/ ), function( _, candidate ) {
					var email = ssTrim( candidate ).toLowerCase();
					if ( email === '' || email === String( primary || '' ).toLowerCase() || seen[ email ] ) {
						return;
					}
					seen[ email ] = true;
					out.push( ssTrim( candidate ) );
				} );
				return out.slice( 0, 5 );
			}

			function reflectRecipients( config ) {
				if ( ! config || ! config.events ) {
					return;
				}
				$card.find( '.sitestaffr-email-event' ).each( function() {
					var $row = $( this );
					var row  = config.events[ $row.data( 'event' ) ];
					if ( ! row ) {
						return;
					}
					var own       = ssTrim( row.email || '' );
					// The weekly summary goes where the leads go (#533), so it follows the conversation row.
					var base      = ( $row.data( 'event' ) === 'weekly' && own === '' && config.events.conversation ) ? config.events.conversation : null;
					var baseOwn   = base ? ssTrim( base.email || '' ) : '';
					var fallback  = base && baseOwn !== '' ? baseOwn : ssTrim( config.default.email || '' );
					var fallbackCc = base && baseOwn !== '' ? base.cc : config.default.cc;
					var effective = own !== '' ? own : fallback;
					var cc        = ccList( own !== '' ? row.cc : fallbackCc, effective );
					var $current  = $row.find( '.sitestaffr-email-event-current' );

					if ( effective === '' ) {
						$current.html( '<em></em>' ).find( 'em' ).text( noAddressText );
					} else {
						$current.text( effective );
						if ( cc.length ) {
							$current.append(
								$( '<span class="sitestaffr-email-event-plus"></span>' )
									.attr( 'title', cc.join( ', ' ) )
									.text( ' ' + plusMoreText.replace( '%d', cc.length ) )
							);
						}
					}
					$current.toggleClass( 'is-inherited', own === '' );
					$row.toggleClass( 'has-override', own !== '' );
					$row.find( '.sitestaffr-email-event-elsewhere' )
						.text( own !== '' ? useDefaultText : changeText );
				} );
			}

			// "Change" opens the per-event address fields. Going back to the default
			// clears them, because a hidden address that is still in effect is
			// exactly the silent misrouting this screen was built to end.
			$card.on( 'click', '.sitestaffr-email-event-elsewhere', function() {
				var $btn  = $( this );
				var $row  = $btn.closest( '.sitestaffr-email-event' );
				var $to   = $row.find( '.sitestaffr-email-event-to' );
				var open  = ! $to.prop( 'hidden' );

				if ( open ) {
					var hadValue = ssTrim( $row.find( '.sitestaffr-email-event-address' ).val() || '' ) !== '' ||
						ssTrim( $row.find( '.sitestaffr-email-event-cc' ).val() || '' ) !== '';
					$row.find( '.sitestaffr-email-event-address, .sitestaffr-email-event-cc' ).val( '' );
					$to.prop( 'hidden', true );
					$row.removeClass( 'has-override' );
					$btn.attr( 'aria-expanded', 'false' ).text( changeText );
					if ( hadValue ) {
						save();
					}
					return;
				}

				$to.prop( 'hidden', false );
				$row.addClass( 'has-override' );
				$btn.attr( 'aria-expanded', 'true' ).text( useDefaultText );
				$row.find( '.sitestaffr-email-event-address' ).trigger( 'focus' );
			} );

			function reflectOffState() {
				$card.find( '.sitestaffr-email-event' ).each( function() {
					var $row = $( this );
					$row.toggleClass( 'is-off', ! $row.find( '.sitestaffr-email-event-enabled' ).is( ':checked' ) );
				} );
			}
			reflectOffState();

			$card.on( 'change', 'input[type="checkbox"], select', function() {
				reflectOffState();
				if ( emailTimer ) {
					window.clearTimeout( emailTimer );
				}
				save();
			} );

			$( window ).on( 'pagehide', function() {
				if ( emailTimer && emailDirty && emailDirty.isDirty() ) {
					window.clearTimeout( emailTimer );
					save();
				}
			} );

			// Test email goes to whatever the default address currently resolves to,
			// so it answers "did I type this right" rather than "does SendGrid work".
			$( '#sitestaffr-email-send-test' ).on( 'click', function() {
				var $btn   = $( this );
				var status = window.SiteStaffrSaveUX
					? window.SiteStaffrSaveUX.status( '#sitestaffr-email-test-status' )
					: null;

				$btn.prop( 'disabled', true );
				if ( status ) {
					status.saving( d.i18n.sendingTest );
				}

				$.ajax( {
					url:  ajaxurl,
					type: 'POST',
					data: {
						action: 'sitestaffr_send_test_email',
						nonce:  d.nonces.admin,
						email:  $( '#sitestaffr-email-default-address' ).val() || ''
					},
					success: function( response ) {
						if ( ! status ) {
							return;
						}
						if ( response.success ) {
							status.saved( ( response.data && response.data.message ) || d.i18n.testEmailSent );
						} else {
							status.error( ( response.data && response.data.message ) || d.i18n.saveFailed );
						}
					},
					error: function() {
						if ( status ) {
							status.error( d.i18n.networkError );
						}
					},
					complete: function() {
						$btn.prop( 'disabled', false );
					}
				} );
			} );
		} )();

		// NOTE: Tooltip functionality is in admin/js/sitestaffr-tooltips.js
		// Global script handles tooltips for all admin pages.

	} );

} )( jQuery );

// Account & Connection (Settings rebuild, spec 9): copy account ID +
// middleware health check.
( function( $ ) {
	'use strict';

	var d = window.sitestaffrSettingsPageData;
	if ( ! d ) {
		return;
	}

	$( document ).ready( function() {
		// Click-to-copy account ID (mirrors the session-id copy pattern).
		$( '.sitestaffr-account-id-code' ).on( 'click', function() {
			var $code = $( this );
			var value = $code.text();
			if ( ! navigator.clipboard ) {
				return;
			}
			navigator.clipboard.writeText( value ).then( function() {
				var original = value;
				$code.text( d.i18n.copied );
				setTimeout( function() {
					$code.text( original );
				}, 1500 );
			} ).catch( function() {} );
		} );

		// Middleware health check.
		$( '#sitestaffr-test-connection' ).on( 'click', function() {
			var $btn = $( this );
			var status = window.SiteStaffrSaveUX
				? window.SiteStaffrSaveUX.status( '#sitestaffr-test-connection-status' )
				: null;

			$btn.prop( 'disabled', true );
			if ( status ) {
				status.saving( d.i18n.testingConnection );
			}

			$.post( ajaxurl, {
				action: 'sitestaffr_test_mw_connection',
				nonce: d.nonces.admin
			} ).done( function( response ) {
				var message = response && response.data && response.data.message ? response.data.message : '';
				if ( response && response.success ) {
					if ( status ) {
						status.saved( message );
					}
				} else if ( status ) {
					status.error( message || d.i18n.connectionError );
				}
			} ).fail( function() {
				if ( status ) {
					status.error( d.i18n.connectionError );
				}
			} ).always( function() {
				$btn.prop( 'disabled', false );
			} );
		} );

		// ── Agency (#520) ────────────────────────────────────────────────────
		// The server sends every sentence ready to show (agency_view()); this only places them
		// with textContent and shows the one state that applies. The agency can remove the site
		// from sitestaffr.com/manage, so the row is refreshed from the middleware on load.

		var $agency = $( '#sitestaffr-agency' );
		if ( $agency.length ) {
			var $agencyInput = $( '#sitestaffr-agency-code-settings' );
			var $agencyBtn   = $( '#sitestaffr-agency-connect' );
			var $agencyMsg   = $( '#sitestaffr-agency-msg' );
			var $agencyDone  = $agency.find( '[data-agency-part="done"]' );

			var agencyPost = function( action, fields ) {
				return $.post( ajaxurl, $.extend( { action: action, nonce: d.nonces.admin, source: 'settings' }, fields || {} ) );
			};

			var agencyMessage = function( kind, text ) {
				$agencyMsg.prop( 'hidden', ! text ).text( text || '' )
					.attr( 'class', 'sitestaffr-agency-msg' + ( kind ? ' is-' + kind : '' ) )
					.attr( 'role', 'error' === kind ? 'alert' : 'status' );
				$agencyInput.toggleClass( 'sitestaffr-error', 'error' === kind );
			};

			var renderAgency = function( view ) {
				if ( ! view || ! view.status ) {
					return;
				}
				$agency.attr( 'data-agency-status', view.status );
				$agency.find( '[data-agency-slot]' ).each( function() {
					var key = this.getAttribute( 'data-agency-slot' );
					if ( Object.prototype.hasOwnProperty.call( view, key ) ) {
						this.textContent = view[ key ];
					}
				} );
				$( '#sitestaffr-agency-remove' ).attr( 'data-confirm', view.remove_confirm || '' );
				$agency.find( '[data-agency-part="connected"]' ).prop( 'hidden', 'connected' !== view.status );
				$agency.find( '[data-agency-part="removed"]' ).prop( 'hidden', 'removed' !== view.status );
				$agency.find( '[data-agency-part="none"]' ).prop( 'hidden', 'none' !== view.status );
				$agency.find( '[data-agency-part="form"]' ).prop( 'hidden', 'connected' === view.status );
				if ( 'none' !== view.status ) {
					$agencyDone.prop( 'hidden', true ).text( '' );
				}
			};

			var agencyLock = function( locked ) {
				$agencyInput.prop( 'disabled', locked );
				$agencyBtn.prop( 'disabled', locked );
			};

			var agencyRefresh = function() {
				agencyPost( 'sitestaffr_agency_status' ).done( function( response ) {
					if ( response && response.success && response.data ) {
						renderAgency( response.data.agency );
					}
				} );
			};

			var agencyConnect = function() {
				var code = ssTrim( $agencyInput.val() );
				if ( ! code || $agencyBtn.prop( 'disabled' ) ) {
					$agencyInput.trigger( 'focus' );
					return;
				}
				agencyLock( true );
				agencyPost( 'sitestaffr_agency_connect', { code: code } ).done( function( response ) {
					var data = ( response && response.data ) || {};
					if ( response && response.success && data.agency ) {
						agencyLock( false );
						$agencyInput.val( '' );
						agencyMessage( '', '' );
						renderAgency( data.agency );
						return;
					}
					if ( 'too_many_tries' === data.code ) {
						agencyMessage( 'wait', data.message );
						setTimeout( function() {
							agencyLock( false );
						}, Math.max( 1, data.retry_minutes || 15 ) * 60000 );
						return;
					}
					agencyLock( false );
					agencyMessage( 'error', data.message || d.i18n.connectionError );
					if ( 'agency_already_connected' === data.code ) {
						agencyRefresh();
					}
				} ).fail( function() {
					agencyLock( false );
					agencyMessage( 'error', d.i18n.connectionError );
				} );
			};

			$agencyBtn.on( 'click', agencyConnect );
			$agencyInput.on( 'keydown', function( e ) {
				if ( 'Enter' === e.key ) {
					e.preventDefault();
					agencyConnect();
				}
			} );

			$( '#sitestaffr-agency-remove' ).on( 'click', function() {
				var $btn = $( this );
				if ( ! window.SiteStaffrModal ) {
					return;
				}
				window.SiteStaffrModal.confirm( {
					title: d.i18n.agencyRemoveTitle,
					message: $btn.attr( 'data-confirm' ),
					confirmLabel: d.i18n.agencyRemoveConfirm,
					cancelLabel: d.i18n.agencyCancel,
					danger: true
				} ).then( function( ok ) {
					if ( ! ok ) {
						return;
					}
					$btn.prop( 'disabled', true );
					agencyPost( 'sitestaffr_agency_remove' ).done( function( response ) {
						if ( response && response.success && response.data ) {
							renderAgency( response.data.agency );
							$agencyDone.text( response.data.notice || '' ).prop( 'hidden', ! response.data.notice );
						} else {
							window.SiteStaffrModal.alertDialog( { message: d.i18n.connectionError } );
						}
					} ).fail( function() {
						window.SiteStaffrModal.alertDialog( { message: d.i18n.connectionError } );
					} ).always( function() {
						$btn.prop( 'disabled', false );
					} );
				} );
			} );

			$( '#sitestaffr-agency-dismiss' ).on( 'click', function() {
				agencyPost( 'sitestaffr_agency_dismiss_removed' ).done( function( response ) {
					if ( response && response.success && response.data ) {
						renderAgency( response.data.agency );
					}
				} );
			} );

			agencyRefresh();
		}

		// Email Notifications → SiteStaffr App → Reset link (plugin #588, mockup 4). Every App
		// link, transcript link and pass stops working; only this user is emailed. The team gets
		// the new link only on the explicit tap below (Ruling 2026-11-02).
		var $appReset = $( '#sitestaffr-app-reset' );
		if ( $appReset.length ) {
			var $appDone = $( '#sitestaffr-app-reset-done' );
			var $appTeam = $appDone.find( '.rs-team' );
			var $appSend = $( '#sitestaffr-app-send-team' );

			// "Sentence with %s" → text nodes around a <b>, so an address is never parsed as HTML.
			var boldInto = function( $el, sentence, value ) {
				var parts = String( sentence ).split( '%s' );
				$el.empty().append( document.createTextNode( parts[0] ) );
				if ( parts.length > 1 ) {
					$el.append( $( '<b>' ).text( value ), document.createTextNode( parts.slice( 1 ).join( '%s' ) ) );
				}
			};
			var listOf = function( emails ) {
				if ( emails.length < 3 ) {
					return emails.join( d.i18n.appAnd );
				}
				return emails.slice( 0, -1 ).join( ', ' ) + d.i18n.appAnd + emails[ emails.length - 1 ];
			};
			var appAlert = function( response ) {
				var message = response && response.data && response.data.message ? response.data.message : d.i18n.connectionError;
				if ( window.SiteStaffrModal ) {
					window.SiteStaffrModal.alertDialog( { message: message } );
				}
			};

			$appReset.on( 'click', function() {
				if ( ! window.SiteStaffrModal ) {
					return;
				}
				window.SiteStaffrModal.confirm( {
					title: d.i18n.appResetTitle,
					message: d.i18n.appResetMessage,
					confirmLabel: d.i18n.appResetConfirm,
					cancelLabel: d.i18n.agencyCancel,
					danger: true
				} ).then( function( ok ) {
					if ( ! ok ) {
						return;
					}
					$appReset.prop( 'disabled', true );
					$.post( ajaxurl, { action: 'sitestaffr_reset_app_link', nonce: d.nonces.admin } ).done( function( response ) {
						if ( ! response || ! response.success || ! response.data ) {
							appAlert( response );
							return;
						}
						var r = response.data;
						boldInto( $appDone.find( '.rs-said' ), r.mailed ? d.i18n.appResetEmailed : d.i18n.appResetNotEmailed, r.email );
						if ( r.url ) {
							$( '#sitestaffr-app-open' ).attr( 'href', r.url );
						}
						var team = Array.isArray( r.team ) ? r.team : [];
						$appTeam.find( '.rs-who' ).text( listOf( team ) );
						$appSend.prop( 'hidden', false ).prop( 'disabled', false );
						$appTeam.prop( 'hidden', ! team.length );
						$appDone.prop( 'hidden', false );
					} ).fail( function() {
						appAlert( null );
					} ).always( function() {
						$appReset.prop( 'disabled', false );
					} );
				} );
			} );

			var $appDevices = $( '#sitestaffr-app-devices' );
			$appDevices.on( 'click', function() {
				if ( ! window.SiteStaffrModal ) {
					return;
				}
				window.SiteStaffrModal.confirm( {
					title: d.i18n.appDevicesTitle,
					message: d.i18n.appDevicesMessage,
					confirmLabel: d.i18n.appDevicesConfirm,
					cancelLabel: d.i18n.agencyCancel,
					danger: true
				} ).then( function( ok ) {
					if ( ! ok ) {
						return;
					}
					$appDevices.prop( 'disabled', true );
					$.post( ajaxurl, { action: 'sitestaffr_remove_app_devices', nonce: d.nonces.admin } ).done( function( response ) {
						if ( ! response || ! response.success || ! response.data ) {
							appAlert( response );
							return;
						}
						var $done = $( '#sitestaffr-app-devices-done' );
						$done.find( '.rs-said' ).text( response.data.message );
						$done.prop( 'hidden', false );
					} ).fail( function() {
						appAlert( null );
					} ).always( function() {
						$appDevices.prop( 'disabled', false );
					} );
				} );
			} );

			$appSend.on( 'click', function() {
				$appSend.prop( 'disabled', true );
				$.post( ajaxurl, { action: 'sitestaffr_send_app_link_team', nonce: d.nonces.admin } ).done( function( response ) {
					if ( ! response || ! response.success || ! response.data ) {
						$appSend.prop( 'disabled', false );
						appAlert( response );
						return;
					}
					$appSend.prop( 'hidden', true );
					$appTeam.find( '.rs-who' ).text( response.data.message );
				} ).fail( function() {
					$appSend.prop( 'disabled', false );
					appAlert( null );
				} );
			} );
		}
	} );
} )( jQuery );
