/**
 * SiteStaffr Button Widget - UI Wrapper
 *
 * Thin UI wrapper for the inline button widget ([sitestaffr_button] shortcode).
 * All core voice logic (WebRTC, WebSocket, audio) is in sitestaffr-core.js
 * Text chat logic is in sitestaffr-text-chat.js
 *
 * @package    SiteStaffr
 * @since      0.11.93
 */

(function() {
	'use strict';

	// Track the single active panel across all button widget instances
	let activePanel = null; // { el, widget }

	/**
	 * Which row of the form the agent is asking about: an index into `rows`, or -1 for none.
	 *
	 * Mario, 2026-09-24: "could we make it so that it focuses on the input that it is asking
	 * about?" The agent asks in form order, so the first empty row is almost always right. When
	 * the agent's own words name a different EMPTY row (an optional field skipped, a question
	 * asked out of order), that row wins, the longest label first so "business name" beats
	 * "name". A filled row is never picked.
	 *
	 * @param {Array<{label:string, empty:boolean}>} rows In card order.
	 * @param {string} agentText What the agent last said ('' when unknown).
	 * @return {number}
	 */
	function pickAskedField(rows, agentText) {
		var norm = function (s) {
			return String(s || '').toLowerCase().replace(/[^a-z0-9À-ɏ]+/g, ' ').trim();
		};
		var said = ' ' + norm(agentText) + ' ';
		var best = -1;
		var bestLength = 0;
		var firstEmpty = -1;
		(rows || []).forEach(function (row, i) {
			if (!row || !row.empty) return;
			if (firstEmpty === -1) firstEmpty = i;
			var label = norm(row.label);
			if (label && said.indexOf(' ' + label + ' ') !== -1 && label.length > bestLength) {
				best = i;
				bestLength = label.length;
			}
		});
		return best !== -1 ? best : firstEmpty;
	}
	window.SiteStaffrAskedField = pickAskedField;

	/**
	 * Whether a row already shows this value, compared the way it is stored: emails ignore case,
	 * phones compare digits, anything else must match exactly. Used so a re-save of the same value
	 * does not run the "updated" animation (Mario's text retest, 2026-10-13: the phone row flashed).
	 */
	function sameShownValue(field, shown, value) {
		var a = String(shown || '').trim();
		var b = String(value || '').trim();
		if (!a) return false;
		if (field === 'email') return a.toLowerCase() === b.toLowerCase();
		if (field === 'phone') {
			var digits = function (s) { return s.replace(/\D/g, '').replace(/^1(?=\d{10}$)/, ''); };
			return digits(a) === digits(b);
		}
		return a === b;
	}
	window.SiteStaffrSameShownValue = sameShownValue;

	// Listen for other widgets (including floating widget) opening panels
	document.addEventListener('sitestaffr:panel-opening', () => {
		// An open phone half sheet is never closed by someone else opening (#358): ignore the request.
		if (window.SiteStaffrPanel && window.SiteStaffrPanel.openPhoneSheet && window.SiteStaffrPanel.openPhoneSheet()) return;
		if (activePanel) {
			activePanel.widget._forceClosePanel();
			activePanel = null;
		}
	});

	// Escape key dismisses any open panel
	document.addEventListener('keydown', (e) => {
		if (e.key === 'Escape' && activePanel) {
			activePanel.widget._forceClosePanel();
			activePanel = null;
		}
	});

	function showSiteStaffrGlobalNotice(message, timeoutMs = 6000) {
		if (!message) return;

		let notice = document.getElementById('sitestaffr-global-notice');
		if (!notice) {
			notice = document.createElement('div');
			notice.id = 'sitestaffr-global-notice';
			notice.setAttribute('role', 'status');
			notice.setAttribute('aria-live', 'polite');
			notice.style.position = 'fixed';
			notice.style.left = '50%';
			notice.style.bottom = '24px';
			notice.style.transform = 'translateX(-50%)';
			notice.style.background = 'rgba(185, 28, 28, 0.96)';
			notice.style.color = '#fff';
			notice.style.padding = '10px 14px';
			notice.style.borderRadius = '8px';
			notice.style.boxShadow = '0 10px 30px rgba(0,0,0,0.22)';
			notice.style.fontSize = '13px';
			notice.style.lineHeight = '1.4';
			notice.style.maxWidth = 'min(92vw, 560px)';
			notice.style.zIndex = '999999';
			notice.style.opacity = '0';
			notice.style.transition = 'opacity .18s ease';
			notice.style.pointerEvents = 'none';
			document.body.appendChild(notice);
		}

		notice.textContent = message;
		notice.style.opacity = '1';

		if (window.sitestaffrNoticeTimer) {
			clearTimeout(window.sitestaffrNoticeTimer);
		}
		window.sitestaffrNoticeTimer = setTimeout(() => {
			notice.style.opacity = '0';
		}, timeoutMs);
	}

	/**
	 * SiteStaffr Button Widget UI
	 */
	class SiteStaffrButtonWidget {
		constructor(container) {
			this.container = container;
			this.button = container.querySelector('.sitestaffr-button-widget');
			this.buttonText = container.querySelector('.sitestaffr-button-text');
			this.buttonIcon = container.querySelector('.sitestaffr-button-icon');

			// Mode configuration
			this.mode = this.container.dataset.mode || sitestaffr_button_data.mode || 'voice';
			this.soundsEnabled = sitestaffr_button_data.sounds_enabled !== false;

			// Chat state
			this.chatInstance = null;
			this.panelEl = null;
			this.landingCardEl = null;
			this.chatPanelOpen = false;
			this.landingCardOpen = false;
			this.panel = null;
			this.panelConfig = null;
			this._streamingBubble = null;

			// Get configuration from data attributes
			const config = {
				siteId: this.container.dataset.siteId,
				ajaxUrl: sitestaffr_button_data.ajax_url || '',
				middlewareUrl: sitestaffr_button_data.middleware_url || '',
				pluginUrl: sitestaffr_button_data.plugin_url || '',
				channelSource: 'button',
				persona: this.container.dataset.persona || '',
				// What this button is allowed to capture. The voice core only accepts an
				// update_contact_field call for a key it already holds, so a declared field the
				// client does not know about is answered by the visitor and then dropped.
				contactFields: (function (raw) {
					try {
						var parsed = JSON.parse(raw || '[]');
						return Array.isArray(parsed) ? parsed : [];
					} catch (e) {
						return [];
					}
				})(this.container.dataset.contactFields),
			};

			this.config = config;

			// Get UI-specific settings from data attributes
			this.uiConfig = {
				listeningText: this.container.dataset.listeningText || 'Listening...',
				idleText: this.container.dataset.idleText || 'Talk to Us',
			};

			// Only require voice support for voice modes
			const needsVoice = this.mode === 'voice' || this.mode === 'both';
			if (needsVoice && !this.checkBrowserSupport()) {
				if (this.mode === 'both') {
					this.mode = 'text';
				} else {
					this.showStaticError(sitestaffr_button_data.strings.permission || 'Browser not supported');
					return;
				}
			}

			// Initialize voice core for voice-capable modes
			if (needsVoice && this.checkBrowserSupport()) {
				this.core = new SiteStaffrCore(config, {
					onStateChange: (state, oldState) => this.handleStateChange(state, oldState),
					onError: (message) => this.handleError(message),
					onConversationStart: () => this.handleConversationStart(),
					onConversationEnd: (reason, detail) => this.handleConversationEnd(reason, detail),
					onFieldUpdate: (field, value) => this.handleFieldUpdate(field, value),
					onFieldRemove: (field) => { if (this.panel) this.panel.removeContactField(field); },
					onReadBack: () => { if (this.panel) this.panel.showDetails(); },
					onAgentSaid: (text) => { this._markAskedField(text); this._panelCall({ agentText: text }); },
					onVisitorSaid: (text) => this._panelCall({ visitorText: text }),
					onSearchStart: (query) => this.showSearchIndicator(query),
					onSearchEnd: () => this.hideSearchIndicator(),
					onMicDenied: () => this.handleMicDenied(),
					onMinutesExhausted: () => this.handleMinutesExhausted(),
					onMutedCheckIn: () => this._panelCall({ notice: 'Still there? Unmute to keep talking, or tap Type.' }),
					onMutedLimit: () => { this._mutedEnded = true; },
				});
			} else {
				this.core = null;
			}

			// Event listeners
			this.button.addEventListener('click', () => this.handleButtonClick());

			// Save chat on unload/hide — three complementary triggers so mobile bfcache and hard
			// closes don't silently drop the conversation. All three call the same saveViaBeacon()
			// which has an internal double-save guard (this.saved).
			const _saveChat = () => {
				if (this.chatInstance && !this.chatInstance.ended) {
					this.chatInstance.saveViaBeacon();
				}
			};
			window.addEventListener('beforeunload', _saveChat);
			window.addEventListener('pagehide', _saveChat);
			document.addEventListener('visibilitychange', () => {
				if (document.visibilityState === 'hidden') {
					_saveChat();
				}
			});

			// Reposition open panels on resize
			window.addEventListener('resize', () => {
				if (this._resizeTimer) clearTimeout(this._resizeTimer);
				this._resizeTimer = setTimeout(() => {
					const openPanel = this.landingCardEl && this.landingCardOpen ? this.landingCardEl
						: this.panelEl && this.chatPanelOpen ? this.panelEl
						: null;
					if (openPanel) {
						openPanel.style.transition = 'none';
						this._positionFloatingPanel(openPanel);
						void openPanel.offsetWidth;
						openPanel.style.transition = '';
					}
					if (this.onboardingCard && this.onboardingCard.classList.contains('is-docked')) {
						this.setOnboardingCardOpen(true);
					}
				}, 100);
			});

			// Current state for UI
			this.currentState = 'idle';
			this.inConversation = false;

			// Expose for page-level JS hooks (e.g., onboarding card)
			this.container._sitestaffrWidget = this;

			// The captured-details card. Rendered whenever the button DECLARES fields to collect
			// — it used to exist only for a button keyed `onboarding`, with five fixed rows.
			// ⚠️ Scoped to THIS container, not to its parent. The lookup used to walk up to
			// parentElement because the card was a sibling — which meant two
			// [sitestaffr_button] shortcodes in one wrapper both bound the FIRST card and
			// drove each other's UI. The card is a child now, so this is both correct and
			// strictly narrower.
			this.onboardingCard = this.container.querySelector('.sitestaffr-onboarding-card');
			this.onboardingBackdrop = this.container.querySelector('.sitestaffr-onboarding-backdrop');
			// Where the conversation's live state renders while the card is covering the button.
			// Both refs cached here, like every other element this class touches — the label is
			// rewritten on every state change and every search tick, several times a turn.
			this.onboardingStatus = this.container.querySelector('.sitestaffr-onboarding-status');
			this.onboardingStatusLabel = this.onboardingStatus
				? this.onboardingStatus.querySelector('.sitestaffr-onboarding-status__label')
				: null;

			this.bindOnboardingCardDismiss();

			// The #395 first screen replaces the Voice/Text gate for a Talk-or-type button with no
			// Guided Form. A button with a form, or in a single mode, opens straight into its
			// conversation exactly as before (plan decision 8).
			this.panelConfig = (sitestaffr_button_data.panel && this.mode === 'both' && !this.onboardingCard)
				? Object.assign({}, sitestaffr_button_data.panel, { mode: 'both' })
				: null;
		}

		/**
		 * Fill the chosen option in a Choice row and clear the others.
		 *
		 * The options are shown, not clickable (Mario, 2026-09-26: "I think the click option might
		 * cause issues"). A tap on a voice call can land while the agent is speaking, or on a question
		 * it has not reached yet. The visitor says or types the option; this highlights what was saved.
		 */
		_markChosenOption(fieldEl, value) {
			if (!fieldEl) return;
			var wanted = String(value || '').trim().toLowerCase();
			var opts = fieldEl.querySelectorAll('.sitestaffr-onboarding-option');
			for (var i = 0; i < opts.length; i++) {
				var v = String(opts[i].getAttribute('data-value') || '').trim().toLowerCase();
				opts[i].classList.toggle('is-selected', !!wanted && v === wanted);
			}
		}

		/**
		 * Give the card a way out.
		 *
		 * ⚠️ As a modal it covers the button, and the button is the ONLY control that can end
		 * the conversation — so without this the visitor is sealed in. Worse on a COMPLETED
		 * flow, where the card deliberately stays up to show the success state and nothing
		 * ever takes it down.
		 *
		 * Dismissing is not hanging up. The conversation keeps running and the button becomes
		 * reachable again, which is what someone who just wants their screen back expects; a
		 * close box that silently killed a live call would be a worse surprise than no close
		 * box at all.
		 */
		bindOnboardingCardDismiss() {
			if (!this.onboardingCard) return;

			var closeBtn = this.onboardingCard.querySelector('.sitestaffr-onboarding-close');
			if (closeBtn) {
				closeBtn.addEventListener('click', () => this.setOnboardingCardOpen(false));
			}

			if (this.onboardingBackdrop) {
				this.onboardingBackdrop.addEventListener('click', () => {
					// ⚠️ Not while a conversation is running. Mario, 2026-09-16: "I pressed
					// outside of the form and the form escaped and there was no way for me to
					// go back to the form." Click-outside is the easiest gesture to make by
					// accident and the only one with no intent behind it, so it is the one
					// that must not strand someone mid-answer. The close button and Escape
					// are deliberate and still work.
					if (this.inConversation) return;
					this.setOnboardingCardOpen(false);
				});
			}

			// Bound once per widget and scoped by the `hidden` check, so two buttons on one
			// page cannot both act on a single Escape.
			document.addEventListener('keydown', (e) => {
				if (e.key === 'Escape' && !this.onboardingCard.hidden) {
					this.setOnboardingCardOpen(false);
				}
			});
		}

		/**
		 * Open or close the card and its backdrop together.
		 *
		 * One place owns both, because they were toggled independently for exactly as long as
		 * it took to leave a backdrop dimming the page over a card that was no longer there.
		 */
		setOnboardingCardOpen(open) {
			var wasOpen = this.onboardingCard && !this.onboardingCard.hidden;

			// ⚠️ In TEXT chat the card must not be a modal. Mario, 2026-09-26 (staging): after
			// the first answer the card opened over the chat panel and covered the box he was
			// typing into. The modal was designed for voice, where the card IS the screen. In
			// text the conversation is the chat panel, so the card docks beside it: no
			// backdrop, no focus theft, and only where there is room. With no room (a phone)
			// it stays closed and the typed answers in the chat are the record.
			var docked = false;
			if (open && this.onboardingCard && this._textChatIsOpen()) {
				docked = true;
				if (!this._dockCardBesidePanel()) open = false;
			}
			if (this.onboardingCard) {
				this.onboardingCard.classList.toggle('is-docked', open && docked);
				if (!(open && docked)) this._clearCardDock();
			}

			if (this.onboardingCard) this.onboardingCard.hidden = !open;
			if (this.onboardingBackdrop) this.onboardingBackdrop.hidden = !open || docked;
			if (!this.onboardingCard) return;

			// Move focus in, and put it back where it came from on close. Without this the card
			// announces itself as a dialog while the keyboard is still somewhere behind it, and
			// Escape is bound to a card the user never reached. Deliberately NOT paired with
			// `aria-modal` — see the note in the template: we move and restore focus but do not
			// trap it, and claiming modality we do not enforce is worse than not claiming it.
			if (open && !wasOpen && !docked) {
				this._focusBeforeCard = document.activeElement;
				var closeBtn = this.onboardingCard.querySelector('.sitestaffr-onboarding-close');
				if (closeBtn) closeBtn.focus();
			} else if (!open && wasOpen && this._focusBeforeCard) {
				var back = this._focusBeforeCard;
				this._focusBeforeCard = null;
				if (back && typeof back.focus === 'function' && document.contains(back)) {
					back.focus();
				} else if (this.button) {
					this.button.focus();
				}
			}

			// ⚠️ Which surface shows the conversation's state depends entirely on whether this
			// card is up, so both have to be re-synced HERE and not only on the next state
			// change. The card is dismissable mid-conversation: without this, closing it leaves
			// a bare button with no indicator until the agent happens to change state, and
			// opening it leaves the strip blank for the same window.
			this._applyButtonState();
			this._syncCardStatus();
		}

		/**
		 * Is a text conversation on screen in the chat panel?
		 */
		_textChatIsOpen() {
			return !!(this.chatPanelOpen && this.panelEl && this.panelEl.classList.contains('is-open'));
		}

		/**
		 * Place the card beside the open chat panel, right side first, then left.
		 *
		 * @return {boolean} false when neither side has room for a readable card.
		 */
		_dockCardBesidePanel() {
			var card = this.onboardingCard;
			if (!card || !this.panelEl) return false;
			var rect = this.panelEl.getBoundingClientRect();
			var gap = 16, edge = 16, minW = 280, maxW = 420;
			var right = window.innerWidth - rect.right - gap - edge;
			var left = rect.left - gap - edge;
			var width, x;
			if (right >= minW) {
				width = Math.min(maxW, right);
				x = rect.right + gap;
			} else if (left >= minW) {
				width = Math.min(maxW, left);
				x = rect.left - gap - width;
			} else {
				return false;
			}
			var top = Math.max(edge, rect.top);
			card.style.left = Math.round(x) + 'px';
			card.style.top = Math.round(top) + 'px';
			card.style.width = Math.round(width) + 'px';
			card.style.maxHeight = Math.max(160, Math.round(window.innerHeight - top - edge)) + 'px';
			return true;
		}

		_clearCardDock() {
			var card = this.onboardingCard;
			if (!card) return;
			card.style.left = card.style.top = card.style.width = card.style.maxHeight = '';
		}

		/**
		 * Is the form modal currently covering the button?
		 */
		_cardIsOpen() {
			return !!this.onboardingCard && !this.onboardingCard.hidden;
		}

		/**
		 * Paint the current state onto the button — unless the card is covering it.
		 *
		 * ⚠️ `this.currentState` stays authoritative either way. Only the CLASSES are withheld,
		 * so the moment the card is dismissed the button is correct without replaying anything.
		 *
		 * Strips every `state-*` class rather than remembering the previous one. It used to
		 * remove exactly `state-${this.currentState}` before overwriting it, which only works
		 * while that class is guaranteed to have been added — and suppression breaks precisely
		 * that guarantee. It also mops up the `state-error` that showStaticError() sets outside
		 * this path.
		 */
		_applyButtonState() {
			var next = this._cardIsOpen() ? null : this.currentState;

			[this.button, this.container].forEach(function(el) {
				if (!el) return;
				Array.prototype.slice.call(el.classList).forEach(function(cls) {
					if (cls.indexOf('state-') === 0) el.classList.remove(cls);
				});
				if (next) el.classList.add('state-' + next);
			});
		}

		/**
		 * Render the conversation's state above the form.
		 *
		 * Shown only while the card is open AND the state is one with something to say. An idle
		 * or errored conversation gets no strip at all rather than an empty one — during a live
		 * call the state is always one of the five, so this does not flicker per turn; it comes
		 * up when the conversation starts and goes down when it ends.
		 */
		_syncCardStatus() {
			if (!this.onboardingStatus) return;

			// ⚠️ Hidden for the two states where silence is the RIGHT answer, and for those only.
			// Anything else gets a strip even if this build has no wording for it — see below.
			if (!this._cardIsOpen() || this.currentState === 'idle' || this.currentState === 'error') {
				this.onboardingStatus.hidden = true;
				this.onboardingStatus.removeAttribute('data-state');
				return;
			}

			// ⚠️ An UNKNOWN state must not be a silent one. If sitestaffr-core.js ever grows a
			// state this build has no wording for, falling through to a hidden strip would show
			// the visitor nothing — while the button behind the card is suppressed and also
			// showing nothing. That is exactly the defect #287 exists to fix, reintroduced
			// quietly by a change in another file. Something generic and true beats nothing.
			this.onboardingStatus.hidden = false;
			this.onboardingStatus.setAttribute('data-state', this.currentState);

			if (this.onboardingStatusLabel) {
				this.onboardingStatusLabel.textContent = this.conversationStatusText() || 'Working...';
			}
		}

		/**
		 * Check browser voice support
		 */
		checkBrowserSupport() {
			return !!(
				navigator.mediaDevices &&
				navigator.mediaDevices.getUserMedia &&
				window.MediaRecorder &&
				window.WebSocket
			);
		}

		/**
		 * Handle button click — mode-aware routing
		 */
		async handleButtonClick() {
			// A phone half sheet closes only from its close button (#358). The page above it is live, so a tap on
			// this button while it is open expands it, and a tap on any other SiteStaffr button is ignored.
			const sheet = window.SiteStaffrPanel && window.SiteStaffrPanel.openPhoneSheet && window.SiteStaffrPanel.openPhoneSheet();
			if (sheet) {
				if (sheet === this.panel) sheet.expandSheet();
				return;
			}

			// Inactive plan — always show contact form
			if (sitestaffr_button_data.entitlement === 'inactive') {
				if (this.chatPanelOpen) {
					this.closeChatPanel();
				} else {
					this.openChatPanel();
				}
				return;
			}

			// Claim the attribution for this conversation before the first event fires, so every
			// later event — including sitestaffr_qualified_lead, which is the one worth
			// attributing — carries the button that opened it.
			window._sitestaffrGTM.setButtonKey(this.config.persona);

			// GTM dataLayer: widget opened
			(window.dataLayer = window.dataLayer || []).push(Object.assign({
				event: 'sitestaffr_widget_open',
				sitestaffr_mode: this.mode,
				sitestaffr_widget_type: 'button',
			}, window._sitestaffrGTM.pageContext()));

			if (this.mode === 'voice') {
				await this.core.toggleConversation();
			} else if (this.mode === 'text') {
				this.toggleChatPanel();
			} else if (this.mode === 'both') {
				if (this._panelAvailable() && this._callActive()) {
					// A click during a call shows the call screen (End is on it); it never hangs up.
					this._showCall();
				} else if (this.chatPanelOpen) {
					this.closeChatPanel();
				} else if (this.inConversation) {
					await this.core.toggleConversation();
				} else if (this.landingCardOpen) {
					this.closeLandingCard();
				} else if (this._panelAvailable()) {
					this.openPanelStart();
				} else {
					this.openLandingCard();
				}
			}
		}

		/* =============================================
		   LANDING CARD (both mode)
		   ============================================= */

		createLandingCard() {
			if (this.landingCardEl) return this.landingCardEl;

			const card = document.createElement('div');
			card.className = 'sitestaffr-landing-card';
			card.innerHTML = `
				<button type="button" class="sitestaffr-landing-card-close" aria-label="Close">
					<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
				</button>
				<div class="sitestaffr-landing-card-header">
					${window.SiteStaffrChatStyle.chooserEyebrowHtml(this.container)}
					<h3>How would you like to connect?</h3>
					<p>Choose your preferred way to chat</p>
				</div>
				<div class="sitestaffr-landing-card-tiles">
					<div class="sitestaffr-landing-tile" data-choice="voice">
						<div class="sitestaffr-landing-tile-icon">
							<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
								<path d="M12 1a3 3 0 0 0-3 3v8a3 3 0 0 0 6 0V4a3 3 0 0 0-3-3z"></path>
								<path d="M19 10v2a7 7 0 0 1-14 0v-2"></path>
								<line x1="12" y1="19" x2="12" y2="23"></line>
								<line x1="8" y1="23" x2="16" y2="23"></line>
							</svg>
						</div>
						<span class="sitestaffr-landing-tile-text">
							<span class="sitestaffr-landing-tile-label">Voice</span>
							<span class="sitestaffr-landing-tile-desc">Talk with our AI assistant</span>
						</span>
						${window.SiteStaffrChatStyle.chevronSvg}
					</div>
					<div class="sitestaffr-landing-tile" data-choice="text">
						<div class="sitestaffr-landing-tile-icon">
							<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
								<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path>
							</svg>
						</div>
						<span class="sitestaffr-landing-tile-text">
							<span class="sitestaffr-landing-tile-label">Text</span>
							<span class="sitestaffr-landing-tile-desc">Type your questions</span>
						</span>
						${window.SiteStaffrChatStyle.chevronSvg}
					</div>
				</div>
			`;

			card.querySelector('[data-choice="voice"]').addEventListener('click', async () => {
				this.closeLandingCard();
				if (this.core) {
					await this.core.toggleConversation();
				}
			});

			card.querySelector('[data-choice="text"]').addEventListener('click', () => {
				this.closeLandingCard();
				this.openChatPanel();
			});

			card.querySelector('.sitestaffr-landing-card-close').addEventListener('click', () => {
				this.closeLandingCard();
			});

			this._propagateCssVars(card);

			document.body.appendChild(card);
			this.landingCardEl = card;
			return card;
		}

		openLandingCard() {
			const card = this.createLandingCard();
			this._positionFloatingPanel(card);
			document.dispatchEvent(new CustomEvent('sitestaffr:panel-opening'));
			activePanel = { el: card, widget: this };
			void card.offsetWidth;
			card.classList.add('is-open');
			this.landingCardOpen = true;
		}

		closeLandingCard() {
			if (this.landingCardEl) {
				this.landingCardEl.classList.remove('is-open');
			}
			this.landingCardOpen = false;
			if (activePanel && activePanel.widget === this) activePanel = null;
			document.dispatchEvent(new CustomEvent('sitestaffr:panel-closed'));
		}

		/**
		 * Force-close whichever panel this widget has open.
		 * Called by cross-widget coordination, not by user action.
		 * Note: closeChatPanel() already calls endConversation('visitor_close')
		 * fire-and-forget, satisfying the spec's requirement.
		 */
		_forceClosePanel() {
			if (this.chatPanelOpen) {
				this.closeChatPanel();
			} else if (this.landingCardOpen) {
				this.closeLandingCard();
			}
		}

		/* =============================================
		   CHAT PANEL
		   ============================================= */

		createChatPanel() {
			if (this.panelEl) return this.panelEl;
			if (this._panelAvailable()) return this._createPanel();

			const speakerOnSvg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"></polygon><path d="M19.07 4.93a10 10 0 0 1 0 14.14"></path><path d="M15.54 8.46a5 5 0 0 1 0 7.07"></path></svg>';
			const speakerOffSvg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"></polygon><line x1="23" y1="9" x2="17" y2="15"></line><line x1="17" y1="9" x2="23" y2="15"></line></svg>';

			const panel = document.createElement('div');
			panel.className = 'sitestaffr-chat-panel';
			panel.innerHTML = `
				<div class="sitestaffr-chat-header">
					${window.SiteStaffrChatStyle.headerIdentityHtml(this.container)}
					<div class="sitestaffr-chat-header-actions">
						${this.soundsEnabled ? `<button type="button" class="sitestaffr-chat-header-btn sitestaffr-chat-mute-btn" aria-label="Toggle sounds">${speakerOnSvg}</button>` : ''}
						<button type="button" class="sitestaffr-chat-header-btn sitestaffr-chat-close-btn" aria-label="Close chat">
							<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
						</button>
					</div>
				</div>
				<div class="sitestaffr-chat-messages">
					<div class="sitestaffr-chat-typing">
						<span class="sitestaffr-chat-typing-dot"></span>
						<span class="sitestaffr-chat-typing-dot"></span>
						<span class="sitestaffr-chat-typing-dot"></span>
					</div>
				</div>
				<div class="sitestaffr-chat-char-count"></div>
				<div class="sitestaffr-chat-input-area">
					<div class="sitestaffr-chat-input-wrapper">
						<textarea class="sitestaffr-chat-textarea" placeholder="Type a message..." rows="1" maxlength="2000"></textarea>
					</div>
					<button type="button" class="sitestaffr-chat-send-btn" aria-label="Send message">
						<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="22" y1="2" x2="11" y2="13"></line><polygon points="22 2 15 22 11 13 2 9 22 2"></polygon></svg>
					</button>
				</div>
			`;

			// A practice's chat asks visitors not to share medical details (plugin #765). Set as text.
			if (typeof sitestaffr_button_data !== 'undefined' && sitestaffr_button_data.health_note) {
				const healthNote = document.createElement('p');
				healthNote.className = 'sitestaffr-chat-health-note';
				healthNote.textContent = String(sitestaffr_button_data.health_note);
				const healthArea = panel.querySelector('.sitestaffr-chat-input-area');
				if (healthArea) healthArea.parentNode.insertBefore(healthNote, healthArea);
			}

			const textarea = panel.querySelector('.sitestaffr-chat-textarea');
			const sendBtn = panel.querySelector('.sitestaffr-chat-send-btn');
			const closeBtn = panel.querySelector('.sitestaffr-chat-close-btn');
			const muteBtn = panel.querySelector('.sitestaffr-chat-mute-btn');

			sendBtn.addEventListener('click', () => this.handleSendClick());

			textarea.addEventListener('keydown', (e) => {
				if (e.key === 'Enter' && !e.shiftKey) {
					e.preventDefault();
					this.handleSendClick();
				}
			});

			textarea.addEventListener('input', () => {
				textarea.style.height = 'auto';
				textarea.style.height = Math.min(textarea.scrollHeight, 100) + 'px';
				this.updateCharCount();
			});

			closeBtn.addEventListener('click', () => this.closeChatPanel());

			if (muteBtn) {
				muteBtn.addEventListener('click', () => {
					if (this.chatInstance) {
						const muted = this.chatInstance.toggleMute();
						muteBtn.innerHTML = muted ? speakerOffSvg : speakerOnSvg;
						muteBtn.classList.toggle('is-muted', muted);
					}
				});
			}

			// Propagate widget CSS variables (panel is on body, not inside container)
			this._propagateCssVars(panel);

			document.body.appendChild(panel);
			this.panelEl = panel;
			this._bindChatLinkClicks(panel);
			return panel;
		}

		/** The #395 panel, built once; the conversation code below drives it through the same inner class names. */
		_createPanel() {
			const speakerOn = window.SiteStaffrPanel.icon('vol', 18);
			const speakerOff = window.SiteStaffrPanel.icon('volOff', 18);
			this.panel = new window.SiteStaffrPanel.Panel({
				root: this.container,
				config: this.panelConfig,
				canTalk: !!this.core,
				canType: true,
				soundsEnabled: this.soundsEnabled,
				position: null,
				notepadFields: this.config.contactFields || [],
				onTalk: () => this._panelTalk(),
				onType: () => this._panelType(),
				onAsk: (question) => this._panelAsk(question),
				onCallMute: (muted) => { if (this.core) this.core.setVisitorMuted(muted); },
				onCallType: () => this._panelCallType(),
				onCallEnd: () => this._panelCallEnd(),
				onTellUs: () => this._panelType(),
				onNotice: (kind) => window.SiteStaffrPanel.cantAnswer.act(this, kind),
				onClose: () => this.closeChatPanel(),
				onMute: (btn) => {
					if (!this.chatInstance) return;
					const muted = this.chatInstance.toggleMute();
					btn.innerHTML = muted ? speakerOff : speakerOn;
					btn.classList.toggle('is-muted', muted);
				},
				onSend: () => this._panelSend(),
				onInput: () => this.updateCharCount(),
				onContactEdit: (key, value) => {
					// contactMemory rides on every message and the final save: no new submit path.
					if (this.chatInstance && Object.prototype.hasOwnProperty.call(this.chatInstance.contactMemory, key)) {
						this.chatInstance.contactMemory[key] = value;
					}
				},
			});
			this.panelEl = this.panel.el;
			this._bindChatLinkClicks(this.panelEl);
			return this.panelEl;
		}

		openPanelStart() {
			// An inactive plan and a reached daily cap both skip the first screen: the contact form replaces the chat.
			if (sitestaffr_button_data.entitlement === 'inactive' || this._dailyCapToday()) {
				this.openChatPanel();
				return;
			}
			this._showPanel('start');
		}

		/** Whether today's conversation cap was reached (kept in sessionStorage so it survives page loads). */
		_dailyCapToday() {
			if (!this._dailyCapReached) {
				try {
					if (window.SiteStaffrDailyCap.reachedToday()) {
						this._dailyCapReached = true;
					}
				} catch (e) { /* helper missing */ }
			}
			return !!this._dailyCapReached;
		}

		/** The panel script loads after this one; if it never arrived, the 1.59 panel serves the visitor. */
		_panelAvailable() {
			if (this.panelConfig && !(window.SiteStaffrPanel && window.SiteStaffrPanel.Panel)) this.panelConfig = null;
			return !!this.panelConfig;
		}

		_showPanel(screen) {
			const panel = this.createChatPanel();
			this.panel.show(screen);
			this._positionFloatingPanel(panel);
			document.dispatchEvent(new CustomEvent('sitestaffr:panel-opening'));
			activePanel = { el: panel, widget: this };
			this.panel.open();
			this.chatPanelOpen = true;
		}

		/** A second tap while the first is still starting a conversation does nothing: no second call, no second send. */
		async _panelOnce(start) {
			if (this._panelStarting) return;
			this._panelStarting = true;
			try {
				await start();
			} finally {
				this._panelStarting = false;
			}
		}

		/* ===== CALL SCREEN (Front Desk, #395 Phase 3) ===== */

		_callActive() {
			return !!(this.core && this.core.isInConversation());
		}

		/** Talk, or the mic in the message box: the call happens on the panel's call screen. */
		async _panelTalk() {
			if (!this.core || this.mode === 'text') return;
			if (this._callActive()) {
				this.panel.show('call');
				this._positionFloatingPanel(this.panelEl);
				return;
			}
			// Held only while this start is in flight: End (or the call ending) frees it at once, so
			// End during Connecting followed by Talk is never ignored.
			if (this._callStarting) return;
			const token = this._callStarting = {};
			try {
				// One live channel at a time: a text chat in progress ends when the call starts.
				if (this.chatInstance && !this.chatInstance.ended) {
					// Talk is a switch, not the end: the server keeps the lead and email for the whole chat (#635).
					this.chatInstance.switching = true;
					this.chatInstance.endConversation('visitor_close');
				}
				const handoff = this._handoffFromText();
				this.core.setThread(this._thread);
				this._callCardKept = false;
				this._typeAfterCall = false;
				this._mutedEnded = false;
				// Talk pressed from the typed conversation is a switch, not a call opening: no open sound.
				if (this.panel.screen === 'text') this.core.skipNextSound('open');
				this.panel.beginCall({ resumed: !!(handoff && handoff.turns.length) });
				if (handoff) {
					this.core.setHandoff(handoff);
					Object.keys(handoff.contact).forEach((k) => this.panel.setContactField(k, handoff.contact[k], { silent: true }));
				}
				// The call screen is taller than the first screen: re-place the panel beside the button.
				this._positionFloatingPanel(this.panelEl);
				await this.core.toggleConversation();
			} finally {
				if (this._callStarting === token) this._callStarting = null;
			}
		}

		/* ===== TALK <-> TYPE HANDOFF (#504) =====
		   Switching modes keeps the conversation: the turns so far (this._carryTurns, in order, across
		   any number of switches) and the captured contact details travel to the other mode, so the AI
		   continues instead of greeting again. Closing the panel starts over. */

		/** Talk pressed: what the text chat so far hands the call, or null when there is nothing to carry. */
		_handoffFromText() {
			if (!this.panel) return null;
			this._carryTurns = this._carryTurns || [];
			const chat = this.chatInstance;
			if (chat && !chat._turnsCarried && Array.isArray(chat.transcript)) {
				chat._turnsCarried = true;
				if (!this._thread && chat.transcript.length) this._thread = chat.sessionId;
				this._carryTurns = this._carryTurns.concat(chat.transcript.map((t) => ({ role: t.role, text: t.text })));
			}
			const contact = {};
			[this.panel.contact || {}, (chat && chat.contactMemory) || {}].forEach((src) => {
				Object.keys(src).forEach((k) => { if (typeof src[k] === 'string' && src[k].trim()) contact[k] = src[k]; });
			});
			if (!this._carryTurns.length && !Object.keys(contact).length) return null;
			return { turns: this._carryTurns.slice(), contact };
		}

		/** The call ended with the panel open on the conversation: its turns join the transcript there. */
		_carryCallTurns() {
			if (!this.panel || !this.panel.isOpen || this.panel.screen !== 'text' || !this.core) return;
			const turns = this.core.handoffTurns();
			this._carryTurns = (this._carryTurns || []).concat(turns);
			if (!this._thread && turns.length) this._thread = this.core.lastSessionId();
			// The call's turns stay in the conversation as messages, under dividers that say how it moved (#510).
			if (!turns.length) return;
			this.panel.addDivider('talked', this.panel.lastCallSeconds);
			turns.forEach((t) => this.appendMessage(t.role, t.text));
			this.panel.addDivider(this._typeAfterCall ? 'typing' : 'ended');
		}

		/** Forward what the call is doing to the call screen; a no-op off the call screen. */
		_panelCall(update) {
			if (this.panel && this.panel.screen === 'call') this.panel.setCall(update);
		}

		/** The panel was closed or hidden mid-call and the button was pressed: show the call again. */
		_showCall() {
			if (this.chatPanelOpen) {
				this.panel.show('call');
				this._positionFloatingPanel(this.panelEl);
			} else {
				this._showPanel('call');
			}
		}

		/** Type during a call: end the call, then open Type (never two live channels). */
		_panelCallType() {
			if (this._callActive()) {
				this._typeAfterCall = true;
				this.core.markSwitching();
				// Type during a call is a switch, not the call ending: no close sound.
				this.core.skipNextSound('close');
				this.core.toggleConversation();
			} else {
				this.panel.abortCall();
				this._panelType();
			}
		}

		_panelCallEnd() {
			if (this._callActive()) this.core.toggleConversation();
			else this.panel.abortCall();
		}

		/** The call never got going (mic refused, limit, connection error): the first screen again. */
		_abortCallScreen() {
			this._callStarting = null;
			this._typeAfterCall = false;
			this.inConversation = false;
			if (this.panel) this.panel.abortCall();
		}

		/** Send from the composer; with no live text chat behind it (after a call), start one first, keeping the contact card. */
		_panelSend() {
			// No live text chat behind the screen (a call that captured nothing, a chat that ended): start one.
			if (this.chatInstance && !this.chatInstance.ended) return this.handleSendClick();
			return this._panelOnce(async () => {
				await this._startText();
				this.handleSendClick();
			});
		}

		_startText() {
			return this.openChatPanel();
		}

		_panelType() {
			return this._panelOnce(() => this._startText());
		}

		/** "Start a new one" after the length limit: the long chat is saved, and a fresh one opens with its composer back. */
		_newChat() {
			if (this.chatInstance && !this.chatInstance.ended) this.chatInstance.endConversation('visitor_close');
			const textarea = this.panelEl.querySelector('.sitestaffr-chat-textarea');
			const sendBtn = this.panelEl.querySelector('.sitestaffr-chat-send-btn');
			if (textarea) { textarea.disabled = false; textarea.placeholder = 'Type a message...'; }
			if (sendBtn) sendBtn.disabled = false;
			this._carryTurns = [];
			this._thread = null;
			return this._panelOnce(() => this.openChatPanel());
		}

		/** A chat object that exists only to save the leave-your-details form when no conversation was started. */
		_minimalChat() {
			const chat = new SiteStaffrTextChat({
				ajaxUrl: this.config.ajaxUrl,
				pluginUrl: this.config.pluginUrl,
				channelSource: 'button',
				persona: this.config.persona || 'default',
				contactFields: this.config.contactFields || [],
				saveNonce: sitestaffr_button_data.save_nonce || '',
				finalizeNonce: sitestaffr_button_data.finalize_nonce || '',
				chatNonce: sitestaffr_button_data.chat_nonce || '',
				soundsEnabled: false,
			}, {
				onMessage() {}, onTextDelta() {}, onStreamStart() {}, onStreamEnd() {}, onFieldUpdate() {},
				onEndSession() {}, onShowContactForm() {}, onDisableInput() {}, onError() {},
			});
			chat.startTime = Date.now();
			this.chatInstance = chat;
			return chat;
		}

		_panelAsk(question) {
			return this._panelOnce(async () => {
				await this._startText();
				const textarea = this.panelEl.querySelector('.sitestaffr-chat-textarea');
				if (!textarea || !this.chatInstance || !question) return;
				// The question goes out through the composer; whatever the visitor had typed there stays theirs.
				const draft = textarea.value;
				textarea.value = question;
				this.handleSendClick();
				textarea.value = draft;
				textarea.style.height = 'auto';
				if (draft) textarea.style.height = Math.min(textarea.scrollHeight, 100) + 'px';
				this.updateCharCount();
			});
		}

		/**
		 * Links in AI messages open in a new tab, so following one leaves this
		 * conversation running. Record the click and let the browser do the rest.
		 * Delegated from the panel so streamed bubbles are covered too.
		 */
		_bindChatLinkClicks(panel) {
			panel.addEventListener('click', (e) => {
				const target = e.target;
				if (!target || typeof target.closest !== 'function') return;
				const link = target.closest('a[data-sitestaffr-link]');
				if (!link) return;
				// Never preventDefault — the browser still follows the link.
				if (this.chatInstance && typeof this.chatInstance.recordLinkClick === 'function') {
					this.chatInstance.recordLinkClick(link.getAttribute('href'));
				}
			});
		}

		async openChatPanel() {
			this._panelAvailable();
			// Inactive plan — always show contact form
			if (sitestaffr_button_data.entitlement === 'inactive') {
				this._entitlementInactive = true;
			}

			// Check if daily cap was already reached today (persists across page loads)
			if (!this._dailyCapReached && !this._entitlementInactive) {
				try {
					if (window.SiteStaffrDailyCap.reachedToday()) {
						this._dailyCapReached = true;
					}
				} catch (e) { /* helper missing */ }
			}

			if (this._dailyCapReached || this._entitlementInactive) {
				if (this.panelConfig) {
					// Skip the first screen: the assistant cannot answer, so the first screen is the leave-your-details form.
					if (!this.chatPanelOpen) this._showPanel('help');
					this.showContactForm();
					return;
				}
				const panel = this.createChatPanel();
				this._positionFloatingPanel(panel);
				document.dispatchEvent(new CustomEvent('sitestaffr:panel-opening'));
				activePanel = { el: panel, widget: this };
				void panel.offsetWidth;
				panel.classList.add('is-open');
				this.chatPanelOpen = true;
				this.showContactForm();
				return;
			}

			const panel = this.createChatPanel();
			if (this.panel) {
				// Usually already open on its first screen: switch screens and re-place the taller
				// panel, never re-announce (the announcement closes this widget's own panel).
				if (!this.chatPanelOpen) {
					this._showPanel('text');
				} else {
					this.panel.show('text');
					this._positionFloatingPanel(panel);
				}
			} else {
				this._positionFloatingPanel(panel);
				document.dispatchEvent(new CustomEvent('sitestaffr:panel-opening'));
				activePanel = { el: panel, widget: this };
				void panel.offsetWidth;
				panel.classList.add('is-open');
				this.chatPanelOpen = true;
			}

			// Refresh nonces for page-cached environments before creating chat instance
			if (this.core) {
				await this.core._refreshNoncesOnce();
			}

			if (!this.chatInstance || this.chatInstance.ended) {
				// What a call captured rides into the text chat that follows it (read before the clear resets it).
				const carried = this.panel && this._callCardKept ? Object.assign({}, this.panel.contact) : null;
				// After a switch from talking the transcript is already on screen and stays (#504).
				const priorTurns = this.panel && this._carryTurns && this._carryTurns.length ? this._carryTurns.slice() : null;
				if (priorTurns) {
					this._callCardKept = false;
					this._streamingBubble = null;
				} else {
					this._clearMessages();
					// A new conversation starts on an empty card (see _resetOnboardingCard).
					this._resetOnboardingCard();
				}

				this.chatInstance = new SiteStaffrTextChat({
					ajaxUrl: this.config.ajaxUrl,
					pluginUrl: this.config.pluginUrl,
					channelSource: 'button',
					persona: this.config.persona || 'default',
					contactFields: this.config.contactFields || [],
					saveNonce: sitestaffr_button_data.save_nonce || '',
					finalizeNonce: sitestaffr_button_data.finalize_nonce || '',
					chatNonce: sitestaffr_button_data.chat_nonce || '',
					soundsEnabled: this.soundsEnabled,
					priorTurns: priorTurns || undefined,
					continues: this._thread || undefined,
				}, {
					onMessage: (role, text) => this.appendMessage(role, text),
					onTextDelta: (delta) => this.appendStreamDelta(delta),
					onStreamStart: () => this.showTypingIndicator(),
					onStreamEnd: () => {
						var said = this._streamingBubble ? this._streamingBubble.textContent : '';
						this.hideTypingIndicator();
						this.finalizeStreamMessage();
						this._markAskedField(said);
					},
					onFieldUpdate: (field, value) => this.handleFieldUpdate(field, value),
					onFarewell: () => this._showTextFinish(),
					onEndSession: (reason) => {
						if (reason === 'inactivity') {
							this.appendNotice('This conversation has ended due to inactivity.');
							setTimeout(() => this.closeChatPanel(), 5000);
						}
					},
				onShowContactForm: () => this.showContactForm(),
				onDisableInput: () => {
					var textarea = this.panelEl.querySelector('.sitestaffr-chat-textarea');
					var sendBtn = this.panelEl.querySelector('.sitestaffr-chat-send-btn');
					if (textarea) { textarea.disabled = true; textarea.placeholder = ''; }
					if (sendBtn) { sendBtn.disabled = true; }
				},
				onError: (message, info) => this.appendNotice(message, info),
				});

				if (carried) {
					Object.keys(carried).forEach((k) => {
						if (!carried[k]) return;
						this.chatInstance.contactMemory[k] = carried[k];
						// The card was not on screen (the visitor tapped Type before the read-back): the panel still holds them.
						this.panel.setContactField(k, carried[k], { silent: true });
					});
				}

				// Display greeting instantly (no API call needed).
				//
				// \u26a0\ufe0f There used to be a special case here: a button keyed `onboarding` opened with
				// "thanks for your interest in SiteStaffr!" \u2014 left behind when the middleware's
				// onboarding persona was deleted. On any site but ours that is our brand name in a
				// customer's chat panel, on a button they happened to name `onboarding`. A button
				// is an ordinary button; it opens with the site's greeting like every other one.
				// This button's own greeting wins over the site's. `sitestaffr_button_data` is
				// localized once per page, so it cannot differ between two buttons on one page.
				var ownGreeting = (this.container.dataset.greeting || '').trim();
				var greeting = ownGreeting
					|| sitestaffr_button_data.chat_greeting
					|| 'Hi! How can I help you today?';
				// A conversation carried over from talking was greeted already (#504).
				if (!priorTurns) this.appendMessage('assistant', greeting);
				this.chatInstance.start();
			}

			const textarea = panel.querySelector('.sitestaffr-chat-textarea');
			if (textarea) {
				setTimeout(() => textarea.focus(), 300);
			}
		}

		closeChatPanel() {
			if (this.chatInstance && !this.chatInstance.ended) {
				this.chatInstance.endConversation('visitor_close');
			}
			var cardWasDocked = this.onboardingCard && this.onboardingCard.classList.contains('is-docked');
			// Closing the panel hangs up, like closing a text chat ends it: no call keeps listening behind a closed panel.
			if (this.panel && this._callActive()) {
				this._typeAfterCall = false;
				this.core.toggleConversation();
			}
			if (this.panel) {
				this.panel.close();
			} else if (this.panelEl) {
				this.panelEl.classList.remove('is-open');
			}
			this.chatPanelOpen = false;
			if (this.panel) {
				this._callCardKept = false;
				this._carryTurns = [];
				this._thread = null;
				if (!this.chatInstance || this.chatInstance.ended) this.panel.resetContact();
			}
			if (cardWasDocked) this.setOnboardingCardOpen(false);
			if (activePanel && activePanel.widget === this) activePanel = null;
			document.dispatchEvent(new CustomEvent('sitestaffr:panel-closed'));
		}

		toggleChatPanel() {
			if (this.chatPanelOpen) {
				this.closeChatPanel();
			} else {
				this.openChatPanel();
			}
		}

		/* =============================================
		   CHAT INTERACTION
		   ============================================= */

		handleSendClick() {
			if (!this.panelEl || !this.chatInstance) {
				return;
			}

			const textarea = this.panelEl.querySelector('.sitestaffr-chat-textarea');
			const text = textarea.value.trim();
			if (!text) return;

			if (!this.chatInstance.sendMessage(text)) return;

			textarea.value = '';
			textarea.style.height = 'auto';
			this.updateCharCount();
		}

		appendMessage(role, text) {
			if (!this.panelEl) return;
			if (role !== 'user' && this.panel) this.panel.noteAgentText(text);
			// Concierge labels every turn with who is speaking; the shared panel builds that markup.
			if (this.panel && this.panel.labelsTurns()) {
				this.panel.addMessage(role, role === 'user' ? text : this._renderMarkdown(text));
				this.scrollToBottom();
				return;
			}
			const messagesEl = this.panelEl.querySelector('.sitestaffr-chat-messages');
			const bubble = document.createElement('div');
			bubble.className = `sitestaffr-chat-message sitestaffr-chat-message--${role === 'user' ? 'visitor' : 'assistant'}`;
			if (role === 'user') {
				bubble.textContent = text;
			} else {
				bubble.innerHTML = this._renderMarkdown(text);
			}
			const typing = messagesEl.querySelector('.sitestaffr-chat-typing');
			messagesEl.insertBefore(bubble, typing);
			this.scrollToBottom();
		}

		appendStreamDelta(delta) {
			if (!this.panelEl) return;
			const messagesEl = this.panelEl.querySelector('.sitestaffr-chat-messages');

			if (!this._streamingBubble && this.panel && this.panel.labelsTurns()) {
				this._streamingBubble = this.panel.addMessage('assistant', '', 'sitestaffr-chat-message--streaming');
			}
			if (!this._streamingBubble) {
				this._streamingBubble = document.createElement('div');
				this._streamingBubble.className = 'sitestaffr-chat-message sitestaffr-chat-message--assistant sitestaffr-chat-message--streaming';
				const typing = messagesEl.querySelector('.sitestaffr-chat-typing');
				messagesEl.insertBefore(this._streamingBubble, typing);
			}

			this._streamingBubble.textContent += delta;
			this.scrollToBottom();
		}

		finalizeStreamMessage() {
			if (this._streamingBubble) {
				const said = this._streamingBubble.textContent;
				this._streamingBubble.innerHTML = this._renderMarkdown(said);
				this._streamingBubble.classList.remove('sitestaffr-chat-message--streaming');
				this._streamingBubble = null;
				// A reply that asks the visitor to check what was saved is the read-back: the details card appears with it.
				if (this.panel) this.panel.noteAgentText(said);
			}
		}

		/**
		 * Lightweight markdown to HTML for chat bubbles.
		 * Supports: **bold**, *italic*, `code`, unordered lists (- item), ordered lists (1. item).
		 * Escapes HTML to prevent XSS.
		 */
		_renderMarkdown(text) {
			// Escape HTML entities first
			const escaped = text
				.replace(/&/g, '&amp;')
				.replace(/</g, '&lt;')
				.replace(/>/g, '&gt;')
				.replace(/"/g, '&quot;');

			const lines = escaped.split('\n');
			const result = [];
			let inUl = false;
			let inOl = false;

			for (let i = 0; i < lines.length; i++) {
				let line = lines[i];

				// Headings: "## heading" or "### heading"
				const headingMatch = line.match(/^\s*(#{1,4})\s+(.+)/);
				if (headingMatch) {
					if (inUl) { result.push('</ul>'); inUl = false; }
					if (inOl) { result.push('</ol>'); inOl = false; }
					result.push('<p><strong>' + this._renderInline(headingMatch[2]) + '</strong></p>');
					continue;
				}

				// Unordered list: "- item" or "* item"
				const ulMatch = line.match(/^\s*[-*]\s+(.+)/);
				// Ordered list: "1. item"
				const olMatch = line.match(/^\s*\d+\.\s+(.+)/);

				if (ulMatch || olMatch) {
					const itemText = ulMatch ? ulMatch[1] : olMatch[1];
					// Lines ending with ":" are section headers, not list items
					if (itemText.trim().endsWith(':')) {
						if (inUl) { result.push('</ul>'); inUl = false; }
						if (inOl) { result.push('</ol>'); inOl = false; }
						result.push('<p><strong>' + this._renderInline(itemText) + '</strong></p>');
					} else {
						if (inOl) { result.push('</ol>'); inOl = false; }
						if (!inUl) { result.push('<ul>'); inUl = true; }
						result.push('<li>' + this._renderInline(itemText) + '</li>');
					}
				} else {
					if (inUl) { result.push('</ul>'); inUl = false; }
					if (inOl) { result.push('</ol>'); inOl = false; }
					if (line.trim() === '') {
						result.push('<br>');
					} else {
						result.push('<p>' + this._renderInline(line) + '</p>');
					}
				}
			}

			if (inUl) result.push('</ul>');
			if (inOl) result.push('</ol>');

			return result.join('');
		}

		_renderInline(text) {
			// Links first so URL characters can't be mangled by bold/italic passes.
			// http(s) or site-relative URLs only; text is already HTML-escaped.
			//
			// _blank, deliberately: same-tab navigation unloaded the page and
			// killed the conversation mid-capture. `rel` is required with it —
			// without noopener the opened page gets a handle on this window via
			// window.opener and can navigate it.
			return text
				.replace(/\[([^\]]+)\]\((https?:\/\/[^)\s]+|\/[^)\s]*)\)/g, '<a href="$2" class="sitestaffr-chat-link" data-sitestaffr-link="1" target="_blank" rel="noopener noreferrer">$1</a>')
				// Anything still in link syntax had an unusable href — typically a
				// "(#)" placeholder the model invented when it had no real URL.
				// Show the label so the visitor never sees raw markdown brackets.
				.replace(/\[([^\]]+)\]\([^)]*\)/g, '$1')
				.replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>')
				.replace(/\*(.+?)\*/g, '<em>$1</em>')
				.replace(/`(.+?)`/g, '<code>$1</code>');
		}

		showTypingIndicator() {
			if (!this.panelEl) return;
			const typing = this.panelEl.querySelector('.sitestaffr-chat-typing');
			if (typing) {
				typing.classList.add('is-visible');
				this.scrollToBottom();
			}
		}

		hideTypingIndicator() {
			if (!this.panelEl) return;
			const typing = this.panelEl.querySelector('.sitestaffr-chat-typing');
			if (typing) typing.classList.remove('is-visible');
		}

		_escapeHtml(text) {
			var div = document.createElement('div');
			div.textContent = text;
			return div.innerHTML;
		}

		/** A line in the conversation. An error from the text chat brings its way forward as buttons on the new panel (#534). */
		appendNotice(text, info) {
			if (!this.panelEl) return;
			if (this.panel && info && info.actions) {
				window.SiteStaffrPanel.cantAnswer.notice(this, text, info);
				return;
			}
			if (info && info.plain) text = info.plain;
			this.appendPlainNotice(text);
		}

		appendPlainNotice(text) {
			if (!this.panelEl) return;
			const messagesEl = this.panelEl.querySelector('.sitestaffr-chat-messages');
			const notice = document.createElement('div');
			notice.className = 'sitestaffr-chat-notice';
			notice.textContent = text;
			const typing = messagesEl.querySelector('.sitestaffr-chat-typing');
			messagesEl.insertBefore(notice, typing);
			this.scrollToBottom();
		}

		showContactForm() {
			const panel = this.panelEl;
			if (!panel) return;
			// The new panel draws the form as the look's own details card (#534).
			if (this.panel) {
				window.SiteStaffrPanel.cantAnswer.help(this);
				return;
			}

			// Hide chat input area and messages (contact form replaces the chat UI)
			const inputArea = panel.querySelector('.sitestaffr-chat-input-area');
			const charCount = panel.querySelector('.sitestaffr-chat-char-count');
			const messagesEl = panel.querySelector('.sitestaffr-chat-messages');
			if (inputArea) inputArea.style.display = 'none';
			if (charCount) charCount.style.display = 'none';
			if (messagesEl) messagesEl.style.display = 'none';

			// Remove existing form if any
			const existing = panel.querySelector('.sitestaffr-contact-form');
			if (existing) return;

			const formHTML = `
				<div class="sitestaffr-contact-form">
					<p class="sitestaffr-contact-form-intro">Want us to reach out? Leave your details below.</p>
					<form class="sitestaffr-contact-form-fields">
						<input type="text" name="contact_name" placeholder="Your name" required class="sitestaffr-contact-input" />
						<input type="email" name="contact_email" placeholder="Your email" required class="sitestaffr-contact-input" />
						<textarea name="contact_message" placeholder="How can we help?" required rows="3" class="sitestaffr-contact-textarea"></textarea>
						<button type="submit" class="sitestaffr-contact-submit">Send Message</button>
					</form>
				</div>
			`;

			if (messagesEl) messagesEl.insertAdjacentHTML('afterend', formHTML);

			const form = panel.querySelector('.sitestaffr-contact-form-fields');
			const self = this;
			form.addEventListener('submit', function(e) {
				e.preventDefault();
				const submitBtn = form.querySelector('.sitestaffr-contact-submit');
				submitBtn.disabled = true;
				submitBtn.textContent = 'Sending...';

				const name = form.querySelector('[name="contact_name"]').value;
				const email = form.querySelector('[name="contact_email"]').value;
				const message = form.querySelector('[name="contact_message"]').value;

				const endReason = self._entitlementInactive ? 'entitlement_contact' : 'daily_cap_contact';

				if (self.chatInstance) {
					self.chatInstance.contactMemory.name = name;
					self.chatInstance.contactMemory.email = email;
					self.chatInstance.contactMemory.reason = message;
					self.chatInstance.submissionSource = 'contact_form';
					self.chatInstance.transcript.push({
						role: 'user',
						text: message,
						timestamp: new Date().toISOString()
					});
					self.chatInstance.endConversation(endReason);
				} else {
					// No chat instance (entitlement fallback) — create minimal instance to save
					self.chatInstance = new SiteStaffrTextChat({
						ajaxUrl: self.config.ajaxUrl,
						pluginUrl: self.config.pluginUrl,
						channelSource: 'button',
						persona: self.config.persona || 'default',
						contactFields: self.config.contactFields || [],
						saveNonce: sitestaffr_button_data.save_nonce || '',
						finalizeNonce: sitestaffr_button_data.finalize_nonce || '',
						chatNonce: sitestaffr_button_data.chat_nonce || '',
						soundsEnabled: false,
					}, {
						onMessage: function() {},
						onTextDelta: function() {},
						onStreamStart: function() {},
						onStreamEnd: function() {},
						onFieldUpdate: function() {},
						onEndSession: function() {},
						onShowContactForm: function() {},
						onDisableInput: function() {},
						onError: function() {},
					});
					self.chatInstance.startTime = Date.now();
					self.chatInstance.contactMemory.name = name;
					self.chatInstance.contactMemory.email = email;
					self.chatInstance.contactMemory.reason = message;
					self.chatInstance.submissionSource = 'contact_form';
					self.chatInstance.transcript.push({
						role: 'user',
						text: message,
						timestamp: new Date().toISOString()
					});
					self.chatInstance.endConversation(endReason);
				}

				const formContainer = panel.querySelector('.sitestaffr-contact-form');
				formContainer.innerHTML = '<p class="sitestaffr-contact-form-success">Thanks! We\'ll be in touch.</p>';
			});

			// Flag so reopening panel shows form
			this._dailyCapReached = true;
		}

		updateCharCount() {
			if (!this.panelEl) return;
			const textarea = this.panelEl.querySelector('.sitestaffr-chat-textarea');
			const charCountEl = this.panelEl.querySelector('.sitestaffr-chat-char-count');
			if (!textarea || !charCountEl) return;

			const len = textarea.value.length;
			if (len > 0) {
				charCountEl.textContent = len + ' / 2000';
				charCountEl.classList.add('is-visible');
				charCountEl.classList.toggle('near-limit', len > 1800);
			} else {
				charCountEl.classList.remove('is-visible');
			}
		}

		scrollToBottom() {
			if (!this.panelEl) return;
			const messagesEl = this.panelEl.querySelector('.sitestaffr-chat-messages');
			if (messagesEl) messagesEl.scrollTop = messagesEl.scrollHeight;
		}

		_clearMessages() {
			if (!this.panelEl) return;
			const messagesEl = this.panelEl.querySelector('.sitestaffr-chat-messages');
			if (!messagesEl) return;
			const typing = messagesEl.querySelector('.sitestaffr-chat-typing');
			const callCard = this.panel && this._callCardKept ? messagesEl.querySelector('.sitestaffr-panel-contact') : null;
			messagesEl.innerHTML = '';
			if (typing) messagesEl.appendChild(typing);
			if (callCard) messagesEl.insertBefore(callCard, typing || null);
			else if (this.panel) this.panel.resetContact();
			this._callCardKept = false;
			this._streamingBubble = null;
		}

		_escapeHtml(text) {
			const div = document.createElement('div');
			div.textContent = text;
			return div.innerHTML;
		}

		/**
		 * Copy the chat window's custom properties to a body-appended element.
		 *
		 * Body-appended panels are siblings of the widget, not children, so nothing
		 * reaches them through the cascade; the variables have to be carried over by hand.
		 */
		_propagateCssVars(el) {
			window.SiteStaffrChatStyle.apply(this.container, el);
		}

		/**
		 * Position a floating panel relative to the button using quadrant detection.
		 * Uses fixed positioning so it's never clipped by ancestor overflow.
		 * Skips positioning on mobile (CSS handles fullscreen).
		 */
		_positionFloatingPanel(el) {
			// Mobile: CSS handles fullscreen, no JS positioning needed
			if (window.innerWidth <= 480) return;

			const rect = this.button.getBoundingClientRect();
			const panelWidth = parseInt(getComputedStyle(el).getPropertyValue('--chat-panel-width')) || 380;
			const panelHeight = el.offsetHeight || 520;
			const margin = 12;
			const gap = 8;

			el.style.position = 'fixed';
			el.style.zIndex = '999998';

			// Vertical: place on whichever side has more space, prefer below when equal
			const spaceBelow = window.innerHeight - rect.bottom - gap;
			const spaceAbove = rect.top - gap;

			if (spaceBelow >= panelHeight + margin || spaceBelow >= spaceAbove) {
				el.style.top = (rect.bottom + gap) + 'px';
				el.style.bottom = 'auto';
				// Clamp: don't let panel go off bottom
				const maxTop = window.innerHeight - panelHeight - margin;
				if (rect.bottom + gap > maxTop) {
					el.style.top = Math.max(margin, maxTop) + 'px';
				}
			} else {
				el.style.bottom = (window.innerHeight - rect.top + gap) + 'px';
				el.style.top = 'auto';
				// Clamp: don't let panel go off top
				const panelTop = rect.top - gap - panelHeight;
				if (panelTop < margin) {
					el.style.bottom = 'auto';
					el.style.top = margin + 'px';
				}
			}

			// Horizontal: align to button edge based on which half of viewport
			const buttonCenter = rect.left + rect.width / 2;
			const viewportCenter = window.innerWidth / 2;

			if (buttonCenter >= viewportCenter) {
				// Button in right half: align panel's right edge to button's right edge
				let right = window.innerWidth - rect.right;
				if (right < margin) right = margin;
				if (right + panelWidth > window.innerWidth - margin) {
					right = window.innerWidth - panelWidth - margin;
				}
				el.style.right = right + 'px';
				el.style.left = 'auto';
			} else {
				// Button in left half: align panel's left edge to button's left edge
				let left = rect.left;
				if (left < margin) left = margin;
				if (left + panelWidth > window.innerWidth - margin) {
					left = window.innerWidth - panelWidth - margin;
				}
				el.style.left = left + 'px';
				el.style.right = 'auto';
			}
		}

		/* =============================================
		   VOICE STATE HANDLERS (unchanged)
		   ============================================= */

		handleStateChange(state, oldState) {
			this.currentState = state;
			if (this.panel) {
				// A start that failed leaves the core out of the conversation in the error state: back to the first screen.
				if (state === 'error' && !this._callActive()) this._abortCallScreen();
				else this._panelCall({ state, query: this.searchQuery || '' });
			}

			// ⚠️ The button is no longer painted from here. `_applyButtonState()` decides whether
			// it gets the class at all, because while the form modal is up the button sits under
			// a backdrop where none of this is visible (#287).
			this._applyButtonState();

			this.updateButtonUI();
		}

		handleError(message) {
			showSiteStaffrGlobalNotice(message, message && message.includes('Too many attempts') ? 10000 : 6000);
			// An error with no live call behind it (a start that failed): leave the call screen.
			if (this.panel && !this._callActive()) this._abortCallScreen();

			if (this.buttonText) {
				this.buttonText.textContent = this.uiConfig.idleText || 'Talk to Us';
			}

			const isRateLimitError = message && message.includes('Too many attempts');
			const timeout = isRateLimitError ? 10000 : 3000;

			if (this.errorTimeout) {
				clearTimeout(this.errorTimeout);
			}

			this.errorTimeout = setTimeout(() => {
				if (this.currentState === 'error') {
					this.handleStateChange('idle', 'error');
				}
			}, timeout);
		}

		/**
		 * Handle microphone permission denied — fall back to text or show recovery.
		 */
		handleMicDenied() {
			this._abortCallScreen();
			if (this.mode === 'both') {
				this.mode = 'text';
				this.openChatPanel();
				setTimeout(() => {
					this._showRecoveryMessage('To use voice chat, allow microphone access in your browser\'s address bar settings, then refresh the page.');
				}, 300);
			} else if (this.mode === 'voice') {
				this._showMicDeniedRecovery();
			}
		}

		/**
		 * Show mic-denied recovery for voice-only widgets (no text fallback).
		 */
		_showMicDeniedRecovery() {
			const existing = document.getElementById('sitestaffr-mic-recovery');
			if (existing) existing.remove();

			const recovery = document.createElement('div');
			recovery.id = 'sitestaffr-mic-recovery';
			recovery.className = 'sitestaffr-mic-overlay is-visible';
			recovery.innerHTML =
				'<div class="sitestaffr-mic-overlay-text">' +
					'To use voice chat, allow microphone access in your browser\'s address bar settings, then refresh the page.' +
					'<br><br>' +
					'<button type="button" class="sitestaffr-mic-retry-btn">Try Again</button>' +
					'<br>' +
					'<button type="button" class="sitestaffr-mic-dismiss-btn">Dismiss</button>' +
				'</div>';

			recovery.querySelector('.sitestaffr-mic-retry-btn').addEventListener('click', async () => {
				recovery.remove();
				if (this.core) {
					await this.core.toggleConversation();
				}
			});

			recovery.querySelector('.sitestaffr-mic-dismiss-btn').addEventListener('click', () => {
				recovery.remove();
			});

			document.body.appendChild(recovery);
		}

		/**
		 * Handle minutes exhausted — silently fall back to text chat.
		 */
		handleMinutesExhausted() {
			// Out of voice minutes, or the site's daily voice cap: the call screen never got going, and the
			// panel stops offering Talk anywhere (a visitor must never end a live text chat for a call that cannot start).
			if (this.panel) {
				this._abortCallScreen();
				this.panel.setCanTalk(false);
			}
			this.mode = 'text';
			this.openChatPanel();
		}

		/**
		 * Show a system message in the chat panel.
		 */
		_showRecoveryMessage(text) {
			if (!this.panelEl) return;
			const messagesEl = this.panelEl.querySelector('.sitestaffr-chat-messages');
			if (!messagesEl) return;
			const bubble = document.createElement('div');
			bubble.className = 'sitestaffr-chat-bubble sitestaffr-chat-bubble--system';
			bubble.textContent = text;
			messagesEl.appendChild(bubble);
			messagesEl.scrollTop = messagesEl.scrollHeight;
		}

		handleConversationStart() {
			this.inConversation = true;
			this.updateButtonUI();

			// Show onboarding card.
			if (this.onboardingCard) {
				this.setOnboardingCardOpen(true);
				this._resetOnboardingCard();
			}
		}

		/**
		 * Put the card back to an empty form: every row shown and blank, no finish screen.
		 *
		 * ⚠️ Every new conversation needs this, not only a voice one. Sandbox, 2026-10-13: a voice
		 * form finished ("You're all set"), the visitor opened Text on the same button, and the
		 * first saved answer re-opened the card still on the finish screen, beside the chat at
		 * question 2. Only the voice start reset the card; the text start never did.
		 */
		_resetOnboardingCard() {
			if (this.onboardingCard) {
				var fields = this.onboardingCard.querySelectorAll('.sitestaffr-onboarding-field');
				for (var j = 0; j < fields.length; j++) {
					fields[j].classList.remove('is-filled', 'is-filling');
					this._markChosenOption(fields[j], '');
					fields[j].style.display = '';
					var val = fields[j].querySelector('.sitestaffr-onboarding-value');
					if (val) val.textContent = '';
				}
				var successEl = this.onboardingCard.querySelector('.sitestaffr-onboarding-success');
				if (successEl) successEl.hidden = true;
				var h3 = this.onboardingCard.querySelector('h3');
				if (h3) h3.style.display = '';
				this._markAskedField('');
			}
		}

		handleConversationEnd(reason, detail) {
			this.inConversation = false;
			this.updateButtonUI();
			this._callStarting = null;
			if (this.panel) {
				// The notepad becomes the contact card; Type during the call opens the conversation behind it.
				this._callCardKept = this.panel.endCall({ typing: !!this._typeAfterCall });
				this._carryCallTurns();
				if (this._mutedEnded) {
					this._mutedEnded = false;
					if (this.panel.isOpen) this.appendNotice('We stopped the voice chat after a minute on mute. You can keep going by typing here.');
				}
				if (this.chatPanelOpen) this._positionFloatingPanel(this.panelEl);
				if (this._typeAfterCall) {
					this._typeAfterCall = false;
					this._startText();
				}
			}

			if (this.onboardingCard) {
				// Clean up any running typewriter timers.
				var fields = this.onboardingCard.querySelectorAll('.sitestaffr-onboarding-field');
				for (var j = 0; j < fields.length; j++) {
					fields[j].classList.remove('is-current');
					if (fields[j]._typewriterTimer) {
						clearInterval(fields[j]._typewriterTimer);
						fields[j]._typewriterTimer = null;
					}
				}

				if (detail && detail.endSessionCalled) {
					// AI completed the flow — show success state.
					this._showCardFinish(true);
				} else {
					// Early hangup — hide the card so the button is reusable.
					this.setOnboardingCardOpen(false);
				}
			}
		}

		/**
		 * Swap the card between its question rows and its finish screen. Values are kept either
		 * way, so a text visitor who corrects a detail after the goodbye gets their rows back.
		 */
		_showCardFinish(on) {
			if (!this.onboardingCard) return;
			var h3 = this.onboardingCard.querySelector('h3');
			if (h3) h3.style.display = on ? 'none' : '';
			var fields = this.onboardingCard.querySelectorAll('.sitestaffr-onboarding-field');
			for (var k = 0; k < fields.length; k++) {
				fields[k].style.display = on ? 'none' : '';
			}
			var successEl = this.onboardingCard.querySelector('.sitestaffr-onboarding-success');
			if (successEl) successEl.hidden = !on;
		}

		/**
		 * Did the visitor answer anything on the form?
		 *
		 * The text goodbye (begin_farewell) also follows "what are your hours? thanks, bye" on a
		 * form button, and "You're all set, we've got your details" would be false there. It is
		 * deliberately NOT "every required row": the middleware already decides when collection
		 * is over (its premature-close guard, and a visitor declining a question), and a visitor
		 * who declined their phone and was wrapped up correctly must still see the finish screen.
		 */
		_cardAnswered() {
			if (!this.onboardingCard) return false;
			var rows = this.onboardingCard.querySelectorAll('.sitestaffr-onboarding-field');
			for (var i = 0; i < rows.length; i++) {
				var valueEl = rows[i].querySelector('.sitestaffr-onboarding-value');
				if (rows[i].classList.contains('is-filled') || rows[i].classList.contains('is-filling')
					|| (valueEl && valueEl.textContent.trim())) {
					return true;
				}
			}
			return false;
		}

		/**
		 * The agent said goodbye in a text chat: show the form's finish screen.
		 *
		 * ⚠️ #369. Voice shows the finish screen when the call ends on end_session; text has no
		 * end_session (it stays open until the visitor closes it), so a visitor who finished a
		 * form by text never saw "You're all set" or the owner's own finish message. Mario's text
		 * test, 2026-10-13: "after the visitor's farewell the text chat ends with no thank you".
		 *
		 * Where it shows: on the card when the card is on screen beside the chat, otherwise in the
		 * chat itself. On a phone the card never docks, so the chat is the only place it can go.
		 * The copy is read off the card's own finish screen, which the server already filled with
		 * the form's finish heading and message (or the defaults).
		 */
		_showTextFinish() {
			if (!this.onboardingCard || !this._cardAnswered()) return;
			// A card that is not on screen is left alone, so it can never later open on a finish
			// screen the visitor did not see arrive.
			if (!this.onboardingCard.hidden) {
				this._showCardFinish(true);
				return;
			}
			if (!this.panelEl) return;

			var messagesEl = this.panelEl.querySelector('.sitestaffr-chat-messages');
			if (!messagesEl) return;
			// A second goodbye moves the finish screen under it rather than leaving it mid-history.
			var earlier = messagesEl.querySelector('.sitestaffr-chat-finish');
			if (earlier) earlier.remove();
			var titleEl = this.onboardingCard.querySelector('.sitestaffr-onboarding-success__title');
			var textEl = this.onboardingCard.querySelector('.sitestaffr-onboarding-success__text');
			var finish = document.createElement('div');
			finish.className = 'sitestaffr-chat-finish';
			finish.setAttribute('role', 'status');
			finish.innerHTML =
				'<svg class="sitestaffr-chat-finish__icon" width="32" height="32" viewBox="0 0 48 48" fill="none" aria-hidden="true">' +
					'<circle cx="24" cy="24" r="22" stroke="currentColor" stroke-width="3"/>' +
					'<path d="M14 24l7 7 13-13" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>' +
				'</svg>' +
				'<p class="sitestaffr-chat-finish__title"></p>' +
				'<p class="sitestaffr-chat-finish__text"></p>';
			finish.querySelector('.sitestaffr-chat-finish__title').textContent = titleEl ? titleEl.textContent.trim() : '';
			finish.querySelector('.sitestaffr-chat-finish__text').textContent = textEl ? textEl.textContent.trim() : '';
			messagesEl.insertBefore(finish, messagesEl.querySelector('.sitestaffr-chat-typing'));
			this.scrollToBottom();
		}

		/** The visitor carried on after the goodbye and changed a detail: back to the rows. */
		_leaveTextFinish() {
			var successEl = this.onboardingCard && this.onboardingCard.querySelector('.sitestaffr-onboarding-success');
			if (successEl && !successEl.hidden) this._showCardFinish(false);
			var finish = this.panelEl && this.panelEl.querySelector('.sitestaffr-chat-finish');
			if (finish) finish.remove();
		}

		showSearchIndicator(query) {
			var displayQuery = query && query.length > 40 ? query.slice(0, 40) + '...' : query;
			this.searchQuery = displayQuery || '';
			this._panelCall({ query: this.searchQuery });
			// updateButtonUI, not updateButtonText — the searched-for term has to reach the
			// modal's strip too, and while the card is open that is the only surface showing it.
			this.updateButtonUI();
		}

		hideSearchIndicator() {
			this.searchQuery = null;
			this._panelCall({ query: '' });
			this.updateButtonUI();
		}

		/**
		 * Highlight the card row the agent is asking about (see pickAskedField()).
		 *
		 * @param {string} agentText What the agent just said, or '' to fall back to form order.
		 */
		_markAskedField(agentText) {
			if (!this.onboardingCard || this.onboardingCard.hidden) return;
			var rows = Array.prototype.filter.call(
				this.onboardingCard.querySelectorAll('.sitestaffr-onboarding-field'),
				function (el) { return el.style.display !== 'none'; }
			);
			var picked = pickAskedField(rows.map(function (el) {
				var labelEl = el.querySelector('.sitestaffr-onboarding-label');
				var valueEl = el.querySelector('.sitestaffr-onboarding-value');
				return {
					label: labelEl ? labelEl.textContent : '',
					empty: !el.classList.contains('is-filling') && !(valueEl && valueEl.textContent.trim()),
				};
			}), agentText);
			rows.forEach(function (el, i) { el.classList.toggle('is-current', i === picked); });
			if (picked !== -1 && typeof rows[picked].scrollIntoView === 'function') {
				rows[picked].scrollIntoView({ block: 'nearest', behavior: 'smooth' });
			}
		}

		/**
		 * Handle field update from onboarding — typewriter + glow animation.
		 */
		handleFieldUpdate(field, value) {
			// A text conversation in the new panel shows what it captured as a contact card; a call, as the notepad.
			if (this.panel && (this.panel.screen === 'text' || this.panel.screen === 'call')) this.panel.setContactField(field, value);
			if (!this.onboardingCard) return;

			// The same value again is not an update: no animation, and no re-opening the card.
			var shownRow = this.onboardingCard.querySelector('[data-field="' + field + '"]');
			var shownValue = shownRow && shownRow.querySelector('.sitestaffr-onboarding-value');
			if (shownRow && shownValue && shownRow.classList.contains('is-filled')
				&& sameShownValue(field, shownValue.textContent, value)) {
				return;
			}

			// ⚠️ Re-open if it was dismissed. Closing the card does not end the conversation,
			// and nothing else could bring it back — the button ends the call rather than
			// reopening the card — so a visitor who dismissed it was left answering questions
			// into a screen that showed none of them, with no way back. The card is there to
			// show captured details; a newly captured detail is exactly when it earns the
			// screen again.
			if (this.onboardingCard.hidden) {
				this.setOnboardingCardOpen(true);
			}

			var fieldEl = this.onboardingCard.querySelector('[data-field="' + field + '"]');
			if (!fieldEl) return;

			var valueEl = fieldEl.querySelector('.sitestaffr-onboarding-value');
			if (!valueEl) return;

			// A changed detail after a TEXT goodbye reopens the form (see _showTextFinish()). Only
			// text, and only for a row the card has: a late voice update must not undo end_session's.
			if (this._textChatIsOpen()) this._leaveTextFinish();

			if (fieldEl._typewriterTimer) {
				clearInterval(fieldEl._typewriterTimer);
			}

			fieldEl.classList.remove('is-filled');
			this._markChosenOption(fieldEl, value);
			fieldEl.classList.add('is-filling');
			// The row being answered is no longer the one being asked; move to the next.
			this._markAskedField('');

			// How the field's TYPE says to render it — email, phone, url, date or plain text.
			// Read off the row rather than guessed from the key, so a form collecting `mobile`
			// still gets the phone treatment and one collecting `notes` does not.
			var render = fieldEl.getAttribute('data-render') || 'text';
			valueEl.className = 'sitestaffr-onboarding-value is-render-' + render;

			var chars = value.split('');
			var i = 0;
			valueEl.textContent = '';

			fieldEl._typewriterTimer = setInterval(function() {
				if (i < chars.length) {
					valueEl.textContent += chars[i];
					i++;
				} else {
					clearInterval(fieldEl._typewriterTimer);
					fieldEl._typewriterTimer = null;
					fieldEl.classList.remove('is-filling');
					fieldEl.classList.add('is-filled');
				}
			}, 40);
		}

		updateButtonUI() {
			this.updateButtonText();
			this._syncCardStatus();
		}

		/**
		 * What the live conversation is doing, in words. `''` when there is nothing to report.
		 *
		 * ⚠️ ONE source for this wording, read by both the button and the modal's status strip.
		 * They describe the same state on two surfaces and the visitor may see either, so the
		 * same state must not get two different names — least of all 'connecting', which carries
		 * the AI disclosure a visitor has to meet exactly once however they meet it.
		 */
		conversationStatusText() {
			switch (this.currentState) {
				case 'connecting':
					// Same AI disclosure as the main widget — see the note there. Kept
					// identical in both, because a visitor meets whichever one the site
					// happens to embed.
					return 'Connecting to AI Assistant...';
				case 'listening':
					return this.uiConfig.listeningText;
				case 'thinking':
					return 'Processing...';
				case 'searching':
					return this.searchQuery ? 'Searching ' + this.searchQuery + '...' : 'Searching...';
				case 'speaking':
					return 'Speaking...';
				default:
					return '';
			}
		}

		updateButtonText() {
			if (!this.buttonText) return;

			if (this.inConversation || (this.core && this.core.isInConversation())) {
				// The error message is written by handleError() and must not be overwritten here.
				if (this.currentState === 'error') return;
				// 'Click to end' is an affordance rather than a state, so it lives here
				// rather than in the shared wording — the strip has no button to describe.
				this.buttonText.textContent = this.conversationStatusText() || 'Click to end';
			} else {
				this.buttonText.textContent = this.uiConfig.idleText;
			}
		}

		showStaticError(message) {
			this.button.classList.add('state-error');
			this.container.classList.add('state-error');

			if (this.buttonText) {
				this.buttonText.textContent = message;
			}
		}
	}

	/**
	 * Initialize button widgets on DOM ready
	 */
	function initializeButtonWidgets() {
		const containers = document.querySelectorAll('.sitestaffr-button-container');

		// Determine if any button needs voice
		let anyNeedsVoice = false;
		containers.forEach(c => {
			const m = c.dataset.mode || (window.sitestaffr_button_data && sitestaffr_button_data.mode) || 'voice';
			if (m !== 'text') anyNeedsVoice = true;
		});


		if (anyNeedsVoice && typeof SiteStaffrCore === 'undefined') {
			console.error('SiteStaffr: Core not loaded. Make sure sitestaffr-core.js is enqueued first.');
			return;
		}

		// The owner's live preview (Task 7.3) is a picture of the floating panel: no button on it starts a conversation.
		if (window.parent !== window && window.sitestaffr_widget_data && window.sitestaffr_widget_data.preview && window.sitestaffr_widget_data.preview.on === true) return;

		containers.forEach(container => {
			try {
				new SiteStaffrButtonWidget(container);
			} catch (e) {
				console.error('SiteStaffr: Button widget initialization failed.', e);
			}
		});
	}

	// Initialize when DOM is ready
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', initializeButtonWidgets);
	} else {
		initializeButtonWidgets();
	}

})();
