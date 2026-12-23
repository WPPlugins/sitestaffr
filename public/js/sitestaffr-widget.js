/**
 * SiteStaffr Fixed Position Widget - UI Wrapper
 *
 * Thin UI wrapper for the fixed floating widget (bottom-right corner).
 * All core voice logic (WebRTC, WebSocket, audio) is in sitestaffr-core.js
 * Text chat logic is in sitestaffr-text-chat.js
 *
 * @package    SiteStaffr
 * @since      0.11.93
 */

(function() {
	'use strict';

	// Cross-widget panel coordination — only one panel open at a time
	let floatingWidgetInstance = null;

	/**
	 * Keep the fullscreen mobile panel inside the VISUAL viewport.
	 *
	 * Below 480px the panel is `position: fixed` pinned to all four edges, which
	 * measures the LAYOUT viewport. A soft keyboard does not shrink that — it
	 * shrinks the visual viewport and scrolls it down over the layout viewport to
	 * reveal the focused input. The panel stays anchored to a layout-viewport top
	 * that is now above the screen, so the header and greeting scroll out of view
	 * and the keyboard covers the bottom, leaving blank space where the header was.
	 *
	 * 100vh cannot fix this: it resolves against the same layout viewport and is
	 * deliberately frozen at the un-shrunk height on mobile Safari. visualViewport
	 * is the only API that reports what is actually on screen, so we publish its
	 * height and offset as CSS custom properties and let the stylesheet consume
	 * them. When the API is missing the vars go unset and the media query falls
	 * back to its previous full-height behavior.
	 */
	const VisualViewportSync = (function() {
		const vv = window.visualViewport;
		let started = false;
		let frame = null;

		function apply() {
			frame = null;
			const root = document.documentElement;
			// Above the breakpoint the stylesheet ignores these, but stale values
			// would be wrong the moment the device rotates back into range.
			if (!window.matchMedia('(max-width: 480px)').matches) {
				root.style.removeProperty('--ss-vv-height');
				root.style.removeProperty('--ss-vv-top');
				root.removeAttribute('data-ss-keyboard');
				return;
			}
			root.style.setProperty('--ss-vv-height', vv.height + 'px');
			root.style.setProperty('--ss-vv-top', vv.offsetTop + 'px');
			// On a phone a focused message field means the keyboard is up; the stylesheet then
			// drops the home-indicator space, which iOS keeps reporting under the keyboard.
			root.toggleAttribute('data-ss-keyboard', isChatField(document.activeElement));
		}

		function schedule() {
			if (frame !== null) return;
			frame = requestAnimationFrame(apply);
		}

		const CHAT_FIELD = '.sitestaffr-chat-textarea';

		function isChatField(el) {
			return !!(el && el.matches && el.matches(CHAT_FIELD));
		}

		/**
		 * While the message field is focused, ask the browser to shrink the page to the
		 * space above the keyboard (interactive-widget=resizes-content), then put the
		 * site's own viewport tag back.
		 *
		 * Android Chromium can report a visual viewport shorter than what is on screen: on
		 * Mario's phone (Brave, 2026-10-11) it said 330px with 378px visible, the height of
		 * the bottom toolbar that hides when the keyboard opens, so the field sat that far
		 * above the keyboard. Resizing the page leaves the measuring to the browser, which
		 * knows its own toolbars. Safari ignores the setting and keeps the visual-viewport
		 * sizing above, which it reports correctly. A site that already sets
		 * interactive-widget keeps its own choice.
		 */
		let siteViewport = null;

		function resizeWithKeyboard(on) {
			const meta = document.querySelector('meta[name="viewport"]');
			if (!meta) return;
			if (on) {
				const content = meta.getAttribute('content') || '';
				if (siteViewport !== null || content.indexOf('interactive-widget') !== -1) return;
				siteViewport = content;
				meta.setAttribute('content', (content ? content + ', ' : '') + 'interactive-widget=resizes-content');
			} else if (siteViewport !== null) {
				meta.setAttribute('content', siteViewport);
				siteViewport = null;
			}
		}

		function onFocusIn(e) {
			if (!isChatField(e.target) || !window.matchMedia('(max-width: 480px)').matches) return;
			resizeWithKeyboard(true);
			schedule();
		}

		function onFocusOut(e) {
			if (!isChatField(e.target)) return;
			// Sending a message can blur and refocus the field; restore only if focus stays away.
			setTimeout(() => {
				if (isChatField(document.activeElement)) return;
				resizeWithKeyboard(false);
				schedule();
			}, 300);
		}

		/**
		 * Started once on load rather than per panel-open, and never detached.
		 *
		 * There are three ways a panel can open and it would only take one of them
		 * forgetting to call this to bring the bug back on that path. The listeners
		 * are two rAF-coalesced CSS-variable writes that only fire when the viewport
		 * actually moves, so there is nothing to gain by deferring them.
		 */
		function start() {
			if (started || !vv) return;
			started = true;
			vv.addEventListener('resize', schedule);
			vv.addEventListener('scroll', schedule);
			window.addEventListener('orientationchange', schedule);
			document.addEventListener('focusin', onFocusIn);
			document.addEventListener('focusout', onFocusOut);
			apply();
		}

		start();
		return { start };
	})();

	document.addEventListener('sitestaffr:panel-opening', () => {
		// An open phone half sheet is never closed by someone else opening (#358): ignore the request.
		if (window.SiteStaffrPanel && window.SiteStaffrPanel.openPhoneSheet && window.SiteStaffrPanel.openPhoneSheet()) return;
		if (floatingWidgetInstance) {
			// Close own panels if open
			if (floatingWidgetInstance.chatPanelOpen) {
				floatingWidgetInstance.closeChatPanel();
			} else if (floatingWidgetInstance.landingCardOpen) {
				floatingWidgetInstance.closeLandingCard();
			}
			// Hide widget when another widget's panel opens
			if (!floatingWidgetInstance._isOpeningOwnPanel) {
				floatingWidgetInstance.widget.style.display = 'none';
			}
		}
	});

	document.addEventListener('sitestaffr:panel-closed', () => {
		if (floatingWidgetInstance) {
			floatingWidgetInstance.widget.style.display = '';
		}
	});

	// Escape key dismisses floating widget panel
	document.addEventListener('keydown', (e) => {
		if (e.key === 'Escape' && floatingWidgetInstance) {
			if (floatingWidgetInstance.chatPanelOpen) {
				floatingWidgetInstance.closeChatPanel();
			} else if (floatingWidgetInstance.landingCardOpen) {
				floatingWidgetInstance.closeLandingCard();
			}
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
	 * SiteStaffr Fixed Widget UI
	 */
	class SiteStaffrWidget {
		constructor(element) {
			this.widget = element;
			this.button = element.querySelector('.sitestaffr-widget-button');
			this.tooltip = element.querySelector('.sitestaffr-tooltip-text');
			this.idleText = element.dataset.idleText || '';

			// Mode configuration
			this.mode = this.widget.dataset.mode || sitestaffr_widget_data.mode || 'voice';
			this.soundsEnabled = sitestaffr_widget_data.sounds_enabled !== false;
			this.position = this.widget.dataset.position || 'bottom-right';

			// Chat state
			this.chatInstance = null;
			this.panelEl = null;
			this.landingCardEl = null;
			this.chatPanelOpen = false;
			this.landingCardOpen = false;
			// The #395 panel (null while the owner has not turned it on): one element that replaces
			// both the chooser and the legacy chat panel.
			this.panel = null;
			this.panelConfig = (typeof sitestaffr_widget_data !== 'undefined' && sitestaffr_widget_data.panel) ? sitestaffr_widget_data.panel : null;
			this._streamingBubble = null;
			this._isOpeningOwnPanel = false;

			// Get configuration from data attributes
			const config = {
				siteId: this.widget.dataset.siteId,
				ajaxUrl: sitestaffr_widget_data.ajax_url || '',
				middlewareUrl: sitestaffr_widget_data.middleware_url || '',
				pluginUrl: sitestaffr_widget_data.plugin_url || '',
				channelSource: 'widget',
				persona: this.widget.dataset.persona || '',
			};

			this.config = config;

			// Only require browser voice support for voice modes
			const needsVoice = this.mode === 'voice' || this.mode === 'both';
			if (needsVoice && !this.checkBrowserSupport()) {
				// Fallback to text-only if browser doesn't support voice
				if (this.mode === 'both') {
					this.mode = 'text';
				} else {
					this.showStaticError(sitestaffr_widget_data.strings.permission || 'Browser not supported');
					return;
				}
			}

			// Initialize voice core for voice-capable modes
			if (needsVoice && this.checkBrowserSupport()) {
				this.core = new SiteStaffrCore(config, {
					onStateChange: (state, oldState) => this.handleStateChange(state, oldState),
					onError: (message) => this.handleError(message),
					onConversationStart: () => this.handleConversationStart(),
					onConversationEnd: (reason) => this.handleConversationEnd(reason),
					onSearchStart: (query) => this.showSearchIndicator(query),
					onSearchEnd: () => this.hideSearchIndicator(),
					onAgentSaid: (text) => this._panelCall({ agentText: text }),
					onVisitorSaid: (text) => this._panelCall({ visitorText: text }),
					onFieldUpdate: (field, value) => { if (this.panel) this.panel.setContactField(field, value); },
					onFieldRemove: (field) => { if (this.panel) this.panel.removeContactField(field); },
					onReadBack: () => { if (this.panel) this.panel.showDetails(); },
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

			// beforeunload for chat save
			window.addEventListener('beforeunload', () => {
				if (this.chatInstance && !this.chatInstance.ended) {
					this.chatInstance.saveViaBeacon();
				}
			});

			// Current state for UI
			this.currentState = 'idle';
			this.inConversation = false;

			this.initTooltipAutoDismiss();

			floatingWidgetInstance = this;
		}

			initTooltipAutoDismiss() {
			if (sitestaffr_widget_data.tooltipBehavior !== 'auto') return;
			if (!this.widget.classList.contains('sitestaffr-tooltip--auto-dismiss')) return;

			var tooltipEl = this.widget.querySelector('.sitestaffr-widget-tooltip');
			if (tooltipEl) {
				tooltipEl.addEventListener('animationend', () => {
					this.widget.classList.remove('sitestaffr-tooltip--auto-dismiss');
				}, { once: true });
			}

			if (this.button) {
				this.button.addEventListener('animationend', (e) => {
					if (e.animationName === 'sitestaffr-bounce-nudge') {
						this.button.style.animation = '';
					}
				}, { once: true });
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
			this._panelAvailable();

			// A phone half sheet closes only from its close button (#358). The page above it is live, so a tap on
			// this button while it is open expands it, and a tap on any other SiteStaffr button is ignored.
			const sheet = window.SiteStaffrPanel && window.SiteStaffrPanel.openPhoneSheet && window.SiteStaffrPanel.openPhoneSheet();
			if (sheet) {
				if (sheet === this.panel) sheet.expandSheet();
				return;
			}

			// Inactive plan — always show contact form
			if (sitestaffr_widget_data.entitlement === 'inactive') {
				if (this.chatPanelOpen) {
					this.closeChatPanel();
				} else {
					this.openChatPanel();
				}
				return;
			}

			// The floating widget claims attribution the same way a button does — a conversation
			// starts from one or the other, never both.
			window._sitestaffrGTM.setButtonKey(this.config.persona);

			// GTM dataLayer: widget opened
			(window.dataLayer = window.dataLayer || []).push(Object.assign({
				event: 'sitestaffr_widget_open',
				sitestaffr_mode: this.mode,
				sitestaffr_widget_type: 'floating',
			}, window._sitestaffrGTM.pageContext()));

			if (this.panelConfig) {
				// A click during a call shows the call screen (End is on it); it never hangs up.
				if (this._callActive()) {
					this._showCall();
				} else if (this.chatPanelOpen) {
					this.closeChatPanel();
				} else {
					this.openPanelStart();
				}
				return;
			}

			if (this.mode === 'voice') {
				await this.core.toggleConversation();
			} else if (this.mode === 'text') {
				this.toggleChatPanel();
			} else if (this.mode === 'both') {
				// If chat or voice is already active, handle accordingly
				if (this.chatPanelOpen) {
					this.closeChatPanel();
				} else if (this.inConversation) {
					await this.core.toggleConversation();
				} else if (this.landingCardOpen) {
					this.closeLandingCard();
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
			card.className = `sitestaffr-landing-card position-${this.position}`;
			card.innerHTML = `
				<button type="button" class="sitestaffr-landing-card-close" aria-label="Close">
					<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
				</button>
				<div class="sitestaffr-landing-card-header">
					${window.SiteStaffrChatStyle.chooserEyebrowHtml(this.widget)}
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

			// Tile click handlers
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

			// The card is appended to <body>, so the owner's look is copied across by hand.
			window.SiteStaffrChatStyle.apply(this.widget, card);

			// Propagate tooltip-bottom class so panel can raise itself above the raised widget.
			if (this.widget.classList.contains('sitestaffr-tooltip--bottom')) {
				card.classList.add('sitestaffr-tooltip--bottom');
			}

			document.body.appendChild(card);
			this.landingCardEl = card;
			return card;
		}

		openLandingCard() {
			const card = this.createLandingCard();
			this.widget.classList.add('panel-open');
			// Force reflow for animation
			void card.offsetWidth;
			this._isOpeningOwnPanel = true;
			document.dispatchEvent(new CustomEvent('sitestaffr:panel-opening'));
			this._isOpeningOwnPanel = false;
			card.classList.add('is-open');
			this.landingCardOpen = true;
		}

		closeLandingCard() {
			if (this.landingCardEl) {
				this.landingCardEl.classList.remove('is-open');
				this.widget.classList.remove('panel-open');
			}
			this.landingCardOpen = false;
		}

		/* =============================================
		   CHAT PANEL
		   ============================================= */

		createChatPanel() {
			if (this.panelEl) return this.panelEl;
			if (this._panelAvailable()) return this._createPanel();

			const panel = document.createElement('div');
			panel.className = `sitestaffr-chat-panel position-${this.position}`;

			// Mute button SVGs
			const speakerOnSvg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"></polygon><path d="M19.07 4.93a10 10 0 0 1 0 14.14"></path><path d="M15.54 8.46a5 5 0 0 1 0 7.07"></path></svg>';
			const speakerOffSvg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"></polygon><line x1="23" y1="9" x2="17" y2="15"></line><line x1="17" y1="9" x2="23" y2="15"></line></svg>';

			panel.innerHTML = `
				<div class="sitestaffr-chat-header">
					${window.SiteStaffrChatStyle.headerIdentityHtml(this.widget)}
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
			if (typeof sitestaffr_widget_data !== 'undefined' && sitestaffr_widget_data.health_note) {
				const healthNote = document.createElement('p');
				healthNote.className = 'sitestaffr-chat-health-note';
				healthNote.textContent = String(sitestaffr_widget_data.health_note);
				const healthArea = panel.querySelector('.sitestaffr-chat-input-area');
				if (healthArea) healthArea.parentNode.insertBefore(healthNote, healthArea);
			}

			// Event handlers
			const textarea = panel.querySelector('.sitestaffr-chat-textarea');
			const sendBtn = panel.querySelector('.sitestaffr-chat-send-btn');
			const closeBtn = panel.querySelector('.sitestaffr-chat-close-btn');
			const muteBtn = panel.querySelector('.sitestaffr-chat-mute-btn');
			const charCount = panel.querySelector('.sitestaffr-chat-char-count');

			sendBtn.addEventListener('click', () => this.handleSendClick());

			textarea.addEventListener('keydown', (e) => {
				if (e.key === 'Enter' && !e.shiftKey) {
					e.preventDefault();
					this.handleSendClick();
				}
			});

			textarea.addEventListener('input', () => {
				// Auto-resize
				textarea.style.height = 'auto';
				textarea.style.height = Math.min(textarea.scrollHeight, 100) + 'px';
				// Character count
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

			// The panel is appended to <body>, so the owner's look is copied across by hand.
			window.SiteStaffrChatStyle.apply(this.widget, panel);

			// Propagate tooltip-bottom class so panel can raise itself above the raised widget.
			if (this.widget.classList.contains('sitestaffr-tooltip--bottom')) {
				panel.classList.add('sitestaffr-tooltip--bottom');
			}

			document.body.appendChild(panel);
			this.panelEl = panel;
			this._bindChatLinkClicks(panel);
			return panel;
		}

		/** The #395 panel: built once, shown on its first screen, drives the same conversation code. */
		_createPanel() {
			const cfg = this.panelConfig;
			const speakerOn = window.SiteStaffrPanel.icon('vol', 18);
			const speakerOff = window.SiteStaffrPanel.icon('volOff', 18);
			// A legacy Voice only site has no text chat to type into; the first screen offers Talk alone.
			const canTalk = !!this.core && cfg.mode !== 'text';
			const canType = cfg.mode !== 'voice';
			this.panel = new window.SiteStaffrPanel.Panel({
				root: this.widget,
				config: cfg,
				canTalk,
				canType,
				soundsEnabled: this.soundsEnabled,
				position: this.position,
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
					// contactMemory already rides on every message and the final save (no new submit path).
					if (this.chatInstance && Object.prototype.hasOwnProperty.call(this.chatInstance.contactMemory, key)) {
						this.chatInstance.contactMemory[key] = value;
					}
				},
			});
			this.panelEl = this.panel.el;
			this._bindChatLinkClicks(this.panelEl);
			return this.panelEl;
		}

		/** Open the panel on its first screen (or straight to the contact form when the plan is inactive). */
		openPanelStart() {
			// An inactive plan and a reached daily cap both skip the first screen: the contact form replaces the chat.
			if (sitestaffr_widget_data.entitlement === 'inactive' || this._dailyCapToday()) {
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
			this.widget.classList.add('panel-open');
			void panel.offsetWidth;
			this._isOpeningOwnPanel = true;
			document.dispatchEvent(new CustomEvent('sitestaffr:panel-opening'));
			this._isOpeningOwnPanel = false;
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

		/** The panel was closed or hidden mid-call and the launcher was pressed: show the call again. */
		_showCall() {
			if (this.chatPanelOpen) this.panel.show('call');
			else this._showPanel('call');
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
			this.panel.show('text');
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
				channelSource: 'widget',
				persona: this.config.persona || 'default',
				saveNonce: sitestaffr_widget_data.save_nonce || '',
				finalizeNonce: sitestaffr_widget_data.finalize_nonce || '',
				chatNonce: sitestaffr_widget_data.chat_nonce || '',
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
			if (sitestaffr_widget_data.entitlement === 'inactive') {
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
				this.widget.classList.add('panel-open');
				void panel.offsetWidth;
				this._isOpeningOwnPanel = true;
				document.dispatchEvent(new CustomEvent('sitestaffr:panel-opening'));
				this._isOpeningOwnPanel = false;
				panel.classList.add('is-open');
				this.chatPanelOpen = true;
				this.showContactForm();
				return;
			}

			const panel = this.createChatPanel();
			if (this.panel) {
				// The new panel is usually open on its first screen already: switch screens, never
				// re-announce (the announcement closes this widget's own open panel).
				if (!this.chatPanelOpen) this._showPanel('text');
				this.panel.show('text');
			} else {
				this.widget.classList.add('panel-open');
				// Force reflow
				void panel.offsetWidth;
				this._isOpeningOwnPanel = true;
				document.dispatchEvent(new CustomEvent('sitestaffr:panel-opening'));
				this._isOpeningOwnPanel = false;
				panel.classList.add('is-open');
				this.chatPanelOpen = true;
			}

			// Refresh nonces for page-cached environments before creating chat instance
			if (this.core) {
				await this.core._refreshNoncesOnce();
			}

			// Initialize chat instance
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
				}

				this.chatInstance = new SiteStaffrTextChat({
					ajaxUrl: this.config.ajaxUrl,
					pluginUrl: this.config.pluginUrl,
					channelSource: 'widget',
					persona: this.config.persona || 'default',
					saveNonce: sitestaffr_widget_data.save_nonce || '',
					finalizeNonce: sitestaffr_widget_data.finalize_nonce || '',
					chatNonce: sitestaffr_widget_data.chat_nonce || '',
					soundsEnabled: this.soundsEnabled,
					priorTurns: priorTurns || undefined,
					continues: this._thread || undefined,
				}, {
					onMessage: (role, text) => this.appendMessage(role, text),
					onTextDelta: (delta) => this.appendStreamDelta(delta),
					onStreamStart: () => this.showTypingIndicator(),
					onStreamEnd: () => { this.hideTypingIndicator(); this.finalizeStreamMessage(); },
					onFieldUpdate: (field, value) => { if (this.panel) this.panel.setContactField(field, value); },
					onEndSession: (reason) => {
						if (reason === 'inactivity') {
							this.appendNotice('This conversation has ended due to inactivity.');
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

				// Display greeting instantly (no API call needed); a conversation carried over from talking was greeted already.
				if (!priorTurns) {
					const greeting = sitestaffr_widget_data.chat_greeting || 'Hi! How can I help you today?';
					this.appendMessage('assistant', greeting);
				}
				this.chatInstance.start();
			}

			// Focus textarea
			const textarea = panel.querySelector('.sitestaffr-chat-textarea');
			if (textarea) {
				setTimeout(() => textarea.focus(), 300);
			}
		}

		closeChatPanel() {
			if (this.chatInstance && !this.chatInstance.ended) {
				this.chatInstance.endConversation('visitor_close');
			}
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
			this.widget.classList.remove('panel-open');
			this.chatPanelOpen = false;
			if (this.panel) {
				this._callCardKept = false;
				this._carryTurns = [];
				this._thread = null;
				if (!this.chatInstance || this.chatInstance.ended) this.panel.resetContact();
			}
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
			// Insert before typing indicator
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
			if (typing) {
				typing.classList.remove('is-visible');
			}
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
					// Existing path: chat was active, append to conversation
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
						channelSource: 'widget',
						persona: self.config.persona || 'default',
						saveNonce: sitestaffr_widget_data.save_nonce || '',
						finalizeNonce: sitestaffr_widget_data.finalize_nonce || '',
						chatNonce: sitestaffr_widget_data.chat_nonce || '',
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
			if (messagesEl) {
				messagesEl.scrollTop = messagesEl.scrollHeight;
			}
		}

		_clearMessages() {
			if (!this.panelEl) return;
			const messagesEl = this.panelEl.querySelector('.sitestaffr-chat-messages');
			if (!messagesEl) return;
			// Remove all children except typing indicator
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

		/* =============================================
		   VOICE STATE HANDLERS (unchanged)
		   ============================================= */

		/**
		 * Handle state change from core
		 */
		handleStateChange(state, oldState) {
			this.widget.classList.remove(`state-${this.currentState}`);
			this.currentState = state;
			this.widget.classList.add(`state-${this.currentState}`);
			this.updateTooltip();
			if (this.panel) {
				// A start that failed leaves the core out of the conversation in the error state: back to the first screen.
				if (state === 'error' && !this._callActive()) this._abortCallScreen();
				else this._panelCall({ state, query: this.searchQuery || '' });
			}
		}

		/**
		 * Handle error from core
		 */
		handleError(message) {
			showSiteStaffrGlobalNotice(message, message && message.includes('Too many attempts') ? 10000 : 6000);
			// An error with no live call behind it (a start that failed): leave the call screen.
			if (this.panel && !this._callActive()) this._abortCallScreen();

			if (this.tooltip) {
				// Back to the idle wording the owner set (the Front Desk welcome line), not the stock string.
				const strings = sitestaffr_widget_data.strings || {};
				this.tooltip.textContent = this.idleText || strings.idle || 'Click to start conversation';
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
				// Text is available — switch to it
				this.mode = 'text';
				this.openChatPanel();
				setTimeout(() => {
					this._showRecoveryMessage('To use voice chat, allow microphone access in your browser\'s address bar settings, then refresh the page.');
				}, 300);
			} else if (this.mode === 'voice') {
				// No text fallback — show recovery with retry button
				this._showMicDeniedRecovery();
			}
		}

		/**
		 * Show mic-denied recovery for voice-only widgets (no text fallback).
		 * Displays a message in the widget area with a "Try Again" button.
		 */
		_showMicDeniedRecovery() {
			// Remove any existing recovery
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
			// Body-appended too, so the retry button takes the brand color only if it is copied.
			window.SiteStaffrChatStyle.apply(this.widget, recovery);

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
			this.updateTooltip();
		}

		handleConversationEnd(reason) {
			this.inConversation = false;
			this.updateTooltip();
			this._callStarting = null;
			if (!this.panel) return;
			// The notepad becomes the contact card; Type during the call opens the conversation behind it.
			this._callCardKept = this.panel.endCall({ typing: !!this._typeAfterCall });
			this._carryCallTurns();
			if (this._mutedEnded) {
				this._mutedEnded = false;
				if (this.panel.isOpen) this.appendNotice('We stopped the voice chat after a minute on mute. You can keep going by typing here.');
			}
			if (this._typeAfterCall) {
				this._typeAfterCall = false;
				this._startText();
			}
		}

		showSearchIndicator(query) {
			var displayQuery = query && query.length > 40 ? query.slice(0, 40) + '...' : query;
			this.searchQuery = displayQuery || '';
			this.updateTooltip();
			this._panelCall({ query: this.searchQuery });
		}

		hideSearchIndicator() {
			this.searchQuery = null;
			this.updateTooltip();
			this._panelCall({ query: '' });
		}

		updateTooltip() {
			if (!this.tooltip) return;

			const strings = sitestaffr_widget_data.strings || {};
			let text = '';
			const isActiveConversationState =
				this.currentState === 'connecting' ||
				this.inConversation ||
				(this.core && this.core.isInConversation());

			if (isActiveConversationState) {
				switch (this.currentState) {
					case 'connecting':
						// The voice widget's AI disclosure (BAA §8.4). It rides the connecting
						// state on purpose: that state is not in `strings`, so an owner cannot
						// rename it, and the `--off` tooltip rule exempts `state-connecting`, so
						// an owner cannot hide it either. Both are true of no other voice surface
						// — the idle tooltip is `fixed_tooltip_text` and is fully editable.
						text = 'Connecting to AI Assistant...';
						break;
					case 'listening':
						text = strings.listening || 'Listening...';
						break;
					case 'thinking':
						text = strings.thinking || 'Processing...';
						break;
					case 'searching':
						text = this.searchQuery ? 'Searching ' + this.searchQuery + '...' : 'Searching...';
						break;
					case 'speaking':
						text = strings.speaking || 'Speaking...';
						break;
					case 'error':
						return;
					default:
						text = 'Talking - Click to end';
				}
			} else {
				text = this.idleText || strings.idle || 'Click to start conversation';
			}

			this.tooltip.textContent = text;
		}

		showStaticError(message) {
			this.widget.classList.add('state-error');
			if (this.tooltip) {
				this.tooltip.textContent = message;
			}
		}
	}

	/**
	 * Initialize widget on DOM ready
	 */
	function initializeWidget() {
		const widgetElement = document.getElementById('sitestaffr-widget');

		// The owner's live preview (Task 7.3): the panel module draws the picture, and no conversation can start.
		if (window.parent !== window && window.sitestaffr_widget_data && window.sitestaffr_widget_data.preview && window.sitestaffr_widget_data.preview.on === true) return;

		if (widgetElement) {
			// Core is needed for voice modes
			const mode = widgetElement.dataset.mode || (window.sitestaffr_widget_data && sitestaffr_widget_data.mode) || 'voice';

			if (mode !== 'text' && typeof SiteStaffrCore === 'undefined') {
				console.error('SiteStaffr: Core not loaded. Make sure sitestaffr-core.js is enqueued first.');
				return;
			}

			new SiteStaffrWidget(widgetElement);
		}
	}

	// Initialize when DOM is ready
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', initializeWidget);
	} else {
		initializeWidget();
	}

})();
