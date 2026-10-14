/**
 * SiteStaffr Core - Realtime Voice Integration (WebRTC)
 *
 * This core class handles realtime voice sessions via WebRTC:
 * - WebRTC peer connection to voice service (automatic audio handling)
 * - Session establishment via middleware (unified interface)
 * - Native audio via MediaStream (no manual encoding/decoding)
 * - DataChannel for events (transcripts, conversation flow)
 * - Automatic interruption handling (server-side)
 * - Transcript tracking from delta events
 * - Session management
 * - Conversation end detection
 *
 * Widget-specific UI is handled by wrapper classes:
 * - SiteStaffrWidget (fixed floating widget)
 * - SiteStaffrButtonWidget (inline button widget)
 *
 * @package    SiteStaffr
 * @since      0.13.0 (Realtime API Migration)
 * @since      0.13.18 (WebRTC Migration - automatic interruptions)
 * @since      0.13.20 (Unified interface - SDP through middleware)
 * @since      0.13.49 (Transcript saving to WordPress database)
 */

(function(window) {
	'use strict';

	// GTM dataLayer helpers — shared across widget, button, core, and text-chat JS.
	//
	// Every dataLayer.push in the plugin composes this, so a key added here appears on every
	// existing and future event. That is deliberate: attributing conversations to buttons with
	// a GTM tag per button would mean twenty buttons across five event types = a hundred tags.
	// One dataLayer variable, added once to the tags the owner already has, covers every button
	// they will ever create.
	//
	// `buttonKey` mirrors the `persona` the conversation is sent with — same identifier, so GA4
	// and the conversations table's `persona` column can be read against each other. It falls
	// back to 'default' rather than '' for the same reason the request does: a blank dimension
	// on the majority of traffic is worse than a named one.
	window._sitestaffrGTM = window._sitestaffrGTM || {
		buttonKey: '',

		// Called when a conversation is opened, before the first event fires. A conversation
		// starts from exactly one button or the floating widget, never both, so a single
		// module-level value is sufficient even on a page carrying several buttons.
		setButtonKey: function (key) {
			window._sitestaffrGTM.buttonKey = key || '';
		},

		pageContext: function () {
			return {
				sitestaffr_page_url: window.location.href,
				sitestaffr_page_title: document.title || '',
				sitestaffr_button_key: window._sitestaffrGTM.buttonKey || 'default'
			};
		}
	};

	// Test-mode support ("Test your widget" admin action). When the admin-minted
	// token rides the URL, sessions get flagged is_test_call server-side so they
	// never appear in stats, leads, or notifications. Shared by voice + text chat.
	window._sitestaffrTestMode = window._sitestaffrTestMode || (function () {
		var token = null;
		try {
			token = new URLSearchParams(window.location.search).get('sitestaffr_test');
		} catch (e) {
			token = null;
		}
		var flagged = {};

		if (token) {
			var addChip = function () {
				var chip = document.createElement('div');
				chip.className = 'sitestaffr-test-chip';
				chip.textContent = 'Test mode — this conversation won\'t appear in your stats';
				document.body.appendChild(chip);
			};
			if (document.readyState === 'loading') {
				document.addEventListener('DOMContentLoaded', addChip);
			} else {
				addChip();
			}
		}

		return {
			active: function () { return !!token; },
			flag: function (sessionId, ajaxUrl) {
				if (!token || !sessionId || !ajaxUrl || flagged[sessionId]) {
					return;
				}
				flagged[sessionId] = true;
				var body = new FormData();
				body.append('action', 'sitestaffr_flag_test_session');
				body.append('session_id', sessionId);
				body.append('token', token);
				fetch(ajaxUrl, { method: 'POST', body: body }).catch(function () { /* non-fatal: conversation works, just unflagged */ });
			}
		};
	})();

	/**
	 * Rides along on every function_call_output the widget sends.
	 *
	 * A function_call_output is the last thing in context before response.create,
	 * so whatever language it is written in competes directly with the visitor's.
	 * Staging 2026-08-23: an English search result flipped a fully Spanish call to
	 * English on the very next turn.
	 *
	 * The lifecycle outputs are the same hazard. Several are synthesized HERE and
	 * never touch the middleware, so no server-side prompt fix can reach them —
	 * and the worst offender hands the model a quoted English line to say outright
	 * ('...ask "Anything else?"'). Attaching this at the single send point covers
	 * every branch, including ones added later.
	 *
	 * ⚠️ State it SYMMETRICALLY. The first version read "the system speaks English
	 * — that is NOT the language of your reply", which holds only while the
	 * visitor speaks something else. Loria Medical, prod, 2026-09-06: an English
	 * caller got four replies in Spanish and French, each right after a
	 * function_call_output. Never name a language this reminder forbids.
	 */
	var LANGUAGE_REMINDER = 'System instructions are always written in English — that tells you nothing about your reply language. Continue in the visitor\'s language, exactly as before this tool call; if the visitor has been speaking English, continue in English.';

	// Skip retrieval for questions answerable from the system prompt.
	var PAGE_SCOPED_SKIP_PATTERNS = [
		/\b(office hours|business hours|when .*(open|close))\b/i,
		/\b(your (phone|email|address|location)|how (can|do) (i|we) (contact|reach) you|where are you (located|based))\b/i,
		/\b(what (procedures|services)|what do you (do|offer))\b/i,
		/^[\s]*(hello|hi|hey|good (morning|afternoon|evening))[.!?,\s]*$/i,
		/^[\s]*(thank( you)?|thanks|bye|goodbye)[.!?,\s]*$/i
	];

	/**
 * SiteStaffr Core Class - Realtime Voice API
	 *
	 * @param {Object} config - Configuration object
	 * @param {string} config.siteId - WordPress site ID
	 * @param {string} config.ajaxUrl - WordPress AJAX URL for token generation
	 * @param {string} config.middlewareUrl - Middleware base URL (HTTP/HTTPS)
	 * @param {string} config.pluginUrl - WordPress plugin URL for assets
	 * @param {Object} callbacks - UI callback functions
	 * @param {Function} callbacks.onStateChange - Called when state changes (state, oldState)
	 * @param {Function} callbacks.onError - Called on error (message)
	 * @param {Function} callbacks.onConversationStart - Called when conversation starts
	 * @param {Function} callbacks.onConversationEnd - Called when conversation ends (reason)
	 */
	class SiteStaffrCore {
		constructor(config, callbacks) {
			// Configuration
			this.config = {
				siteId: config.siteId || '',
				ajaxUrl: config.ajaxUrl || '',
				middlewareUrl: config.middlewareUrl || '',
				pluginUrl: config.pluginUrl || '',
				channelSource: config.channelSource || 'widget',
				persona: config.persona || '',
				// ⚠️ WITHOUT THIS LINE THE VOICE AGENT SILENTLY DROPS EVERY CUSTOM FIELD.
				//
				// This object is a whitelist, and `contactFields` was not on it. So
				// createEmptyContactMemory() — whose own comment says it is "built from the
				// fields the BUTTON declared" — could never see them, and always fell back to
				// the standard name/phone/email/reason. handleFunctionCall() then only writes a
				// key contactMemory already holds, so an update_contact_field call for
				// business_name or website_url was discarded without a word: no card row, no
				// stored value, and no error the visitor or the model could see.
				//
				// It presented as "only those two fields never display" on voice while text
				// worked perfectly, because SiteStaffrTextChat keeps the whole config object
				// instead of re-listing its keys (Mario, live voice call, 2026-08-30).
				contactFields: Array.isArray(config.contactFields) ? config.contactFields : [],
			};

			// Auth token (fetched dynamically when needed)
			this.authToken = null;

			// UI Callbacks
			this.callbacks = {
				onStateChange: callbacks.onStateChange || (() => {}),
				onError: callbacks.onError || (() => {}),
				onConversationStart: callbacks.onConversationStart || (() => {}),
				onConversationEnd: callbacks.onConversationEnd || (() => {}),
				onFieldUpdate: callbacks.onFieldUpdate || (() => {}),
				onMicDenied: callbacks.onMicDenied || (() => {}),
				onMinutesExhausted: callbacks.onMinutesExhausted || (() => {}),
			};

			// State management
			this.state = 'idle'; // idle, connecting, listening, thinking, speaking, error
			this.inConversation = false;
			this.greetingComplete = false; // Track when first AI response (greeting) is done
			this.initialGreetingInProgress = false; // Prevent UI flicker before first greeting settles
			this.sessionId = null;
			this.conversationStartTime = null; // Track when conversation started (for duration calculation)

			// WebRTC connection
			this.peerConnection = null;
			this.dataChannel = null;
			this.audioElement = null;
			this.mediaStream = null;
			this.sessionInstructions = null; // System prompt from middleware
			this.sessionModes = null;        // { greeting, answering, collecting, farewell } lifecycle mode prompts
			this.toolsByMode = null;         // { greeting: [], answering: [...], ... }
			this.lifecycleResponses = null;  // { begin_contact_collection, begin_answering, begin_farewell }
			this.conversationMode = 'greeting'; // Current lifecycle mode
			this.sessionModel = '';
			this.transcriptionModel = '';
			this.greetingTone = 'warm_neutral';
			this.customGreetingText = '';
			this.sessionTools = []; // Function calling tools from middleware
			this.contactMemory = this.createEmptyContactMemory();
			// Fields the visitor REFUSED. Kept beside contactMemory, not inside it:
			// handleFunctionCall only writes a key contactMemory already holds, and a
			// refusal is not a value. Rendered into VISITOR CONTEXT so it is restated
			// on every capture and every mode transition — a decline that lived only in
			// the conversation history did not survive either (Loria voice 2026-08-29,
			// where the visitor was asked for an email four times).
			this.declinedFields = [];
			this.searchItemIds = []; // Track search_knowledge item IDs for chunk cleanup
			this.conversationItemIds = []; // Track message item IDs for context trimming
			this.searchingCount = 0;
			this.searchPending = false;
			this._pageScopedAutoRetrieval = false; // True when page_scoped mode uses always-on retrieval
			this._retrievalItemIds = []; // Track injected retrieval context items for cleanup
			this._lastRetrievalTime = 0; // Timestamp of last successful retrieval
			this._lastRetrievalHadResults = false; // Whether last retrieval found chunks

			// Transcript tracking
			this.conversationTranscript = [];
			this.currentUserText = '';
			this.currentAiText = '';
			this.realtimeUsageTotals = this.createEmptyRealtimeUsageTotals();

			// Re-entrancy guard for endConversation
			this.isEndingConversation = false;
			this._qualifiedLeadFired = false;

			// Inactivity handling (silence watchdog)
			this.silenceTimer = null;
			this.silenceTimeoutMs = 5000; // 5 seconds between silence checks
			this.silenceChecksSent = 0;
			this.maxSilenceChecks = 1; // First check-in only; second timeout triggers goodbye + hangup
			this.isUserSpeaking = false;
			this.maxSessionDurationMs = 10 * 60 * 1000; // 10-minute hard cap per conversation
			this.sessionDurationTimer = null;
			this.initialUtteranceDurationMs = 90 * 1000; // First long-turn limit
			this.postViolationUtteranceDurationMs = 30 * 1000; // After first breach, stricter per-turn cap
			this.utteranceTimer = null;
			this.currentUtteranceStartMs = 0;
			this.utteranceViolationCount = 0;
			this.maxUtteranceViolations = 2;
			// Turn-end watchdog: OpenAI's VAD can send speech_started and then never
			// speech_stopped, leaving the widget "listening" to a quiet mic (44s on a live
			// call, 2026-09-25). If the local mic stays quiet this long, the widget ends the
			// turn itself.
			this.turnEndQuietMs = 2500;
			this.turnEndMinVoiceLevel = 0.02; // RMS the local mic must reach before a turn counts as speech
			this.turnEndTimer = null;
			this._turnPeakLevel = 0;
			this._turnLastVoiceAt = 0;
			this._forcedTurnEndAt = 0;
			this._micLevelCtx = null;
			this._micAnalyser = null;
			this._micLevelBuf = null;

			// Screen Wake Lock (prevents mobile screen sleep during calls)
			this.wakeLock = null;
			this.handleVisibilityChange = this.handleVisibilityChange.bind(this);

			// Conversation end detection (end_session function call + farewell phrase fallback)
			this.endPhrases = [
				'have a great day',
				'have a good day',
				'have a nice day',
				'have a wonderful day',
				'have an excellent day',
				'have a lovely day',
				'goodbye',
				'bye bye',
				'bye for now',
				// 'take care' lives only in checkForConversationEnd's goodbye regex, which
				// excludes "take care of" (a promise, not a goodbye).
				'talk to you later',
				'thanks for calling',
				'thank you for calling',
				'thanks for reaching out',
				'thank you for reaching out',
				'be in touch',
				'feel free to reach out',
				'feel free to contact',
				"don't hesitate to reach out",
				"don't hesitate to contact"
			];
			this.shouldAutoHangup = false;
			this.endSessionCalled = false; // True only when AI invokes end_session tool
			// begin_farewell → the next response must be a SPOKEN goodbye (tool_choice "none"),
			// and once it has been said the widget hangs up itself. gpt-realtime-2.1-mini answers
			// a plain response.create in farewell mode with end_session and no audio.
			this._farewellSpeechPending = false;
			this._awaitingFarewellSpeech = false;
			this._endedByHint = null; // 'timed_out' when a silence-timeout goodbye reuses the auto-hangup path
			this.autoHangupFallbackTimer = null;
			// Sound effects
			this.sounds = {
				open: this.createSoundPlayer('open.mp3'),
				close: this.createSoundPlayer('close.mp3'),
			};
			this.cachedSoundBlobUrls = {};

		}

		/**
		 * Check if browser supports required features
		 */
		checkBrowserSupport() {
			if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
				console.error('SiteStaffr: getUserMedia not supported');
				return false;
			}

			if (!window.RTCPeerConnection) {
				console.error('SiteStaffr: WebRTC not supported');
				return false;
			}

			return true;
		}

		/**
		 * Create audio player for sounds
		 */
		createSoundPlayer(filename) {
			const audio = new Audio();
			audio.src = this.config.pluginUrl + 'assets/audio/' + filename;
			audio.preload = 'auto';
			return audio;
		}

		/**
		 * Play a sound effect
		 */
		playSound(soundName) {
			if (soundName === 'close') {
				this.playCloseSoundWithFallback();
				return;
			}

			if (this.sounds[soundName]) {
				const primary = this.sounds[soundName];
				primary.currentTime = 0;
				primary.play().catch(error => {
					console.warn('SiteStaffr: Could not play sound:', soundName, error);
					// Fallback to a fresh audio element in case the primary player is in a bad state.
					try {
						const fallback = new Audio(primary.src);
						fallback.currentTime = 0;
						fallback.play().catch(() => {
							this.playFallbackTone();
						});
					} catch (fallbackError) {
						console.warn('SiteStaffr: Fallback sound player failed:', fallbackError);
						this.playFallbackTone();
					}
				});
			}
		}

		/**
		 * Play close.mp3 first, then try blob playback, then local tone.
		 */
		playCloseSoundWithFallback() {
			const primary = this.sounds.close;
			if (!primary) {
				this.playFallbackTone();
				return;
			}

			primary.currentTime = 0;
			primary.play().catch(async (error) => {
				console.warn('SiteStaffr: Could not play sound: close', error);
				const playedFromBlob = await this.tryPlaySoundFromBlob('close.mp3');
				if (!playedFromBlob) {
					this.playFallbackTone();
				}
			});
		}

		/**
		 * Fetch and play an audio asset via blob URL to bypass range-request issues.
		 */
		async tryPlaySoundFromBlob(filename) {
			try {
				const cacheKey = filename;
				let blobUrl = this.cachedSoundBlobUrls[cacheKey];
				if (!blobUrl) {
					const soundUrl = this.config.pluginUrl + 'assets/audio/' + filename + '?v=' + encodeURIComponent(Date.now().toString());
					const response = await fetch(soundUrl, {
						method: 'GET',
						cache: 'no-store',
						credentials: 'same-origin'
					});
					if (!response.ok) {
						return false;
					}
					const blob = await response.blob();
					blobUrl = URL.createObjectURL(blob);
					this.cachedSoundBlobUrls[cacheKey] = blobUrl;
				}

				const fallback = new Audio(blobUrl);
				fallback.currentTime = 0;
				await fallback.play();
				return true;
			} catch (e) {
				console.warn('SiteStaffr: Blob sound fallback failed:', e);
				return false;
			}
		}

		/**
		 * Last-resort local tone so close cue still plays when media asset fails.
		 */
		playFallbackTone() {
			try {
				const AudioCtx = window.AudioContext || window.webkitAudioContext;
				if (!AudioCtx) {
					return;
				}
				const ctx = new AudioCtx();
				const osc = ctx.createOscillator();
				const gain = ctx.createGain();
				osc.type = 'sine';
				osc.frequency.setValueAtTime(523.25, ctx.currentTime);
				gain.gain.setValueAtTime(0.0001, ctx.currentTime);
				gain.gain.exponentialRampToValueAtTime(0.07, ctx.currentTime + 0.01);
				gain.gain.exponentialRampToValueAtTime(0.0001, ctx.currentTime + 0.18);
				osc.connect(gain);
				gain.connect(ctx.destination);
				osc.start();
				osc.stop(ctx.currentTime + 0.2);
				setTimeout(() => ctx.close().catch(() => {}), 250);
			} catch (e) {
				console.warn('SiteStaffr: Could not play fallback tone', e);
			}
		}

		/**
		 * Get current state
		 */
		getState() {
			return this.state;
		}

		/**
		 * Check if in conversation
		 */
		isInConversation() {
			return this.inConversation;
		}

		/**
		 * Set state and notify UI
		 */
		setState(newState) {
			const oldState = this.state;
			this.state = newState;

			// Maintain inactivity timer only while actively listening for user speech.
			if (newState === 'listening') {
				this.resetSilenceTimer();
			} else {
				this.clearSilenceTimer();
			}

			this.callbacks.onStateChange(newState, oldState);
		}

		/**
		 * Reset inactivity timer while waiting for caller input.
		 */
		resetSilenceTimer() {
			if (!this.inConversation) {
				return;
			}

			this.clearSilenceTimer();
			this.silenceTimer = setTimeout(() => {
				this.handleSilenceTimeout();
			}, this.silenceTimeoutMs);
		}

		/**
		 * Clear inactivity timer.
		 */
		clearSilenceTimer() {
			if (this.silenceTimer) {
				clearTimeout(this.silenceTimer);
				this.silenceTimer = null;
			}
		}

		/**
		 * Schedule a long safety fallback for auto-hangup.
		 * Primary hangup should come from audio-ended events.
		 */
		scheduleAutoHangupFallback(timeoutMs = 15000) {
			this.clearAutoHangupFallback();
			this.autoHangupFallbackTimer = setTimeout(() => {
				if (this.shouldAutoHangup && this.inConversation) {
					this.shouldAutoHangup = false;
					this.endConversation('conversation_complete');
				}
			}, timeoutMs);
		}

		/**
		 * Clear auto-hangup safety fallback timer.
		 */
		clearAutoHangupFallback() {
			if (this.autoHangupFallbackTimer) {
				clearTimeout(this.autoHangupFallbackTimer);
				this.autoHangupFallbackTimer = null;
			}
		}

		/**
		 * Start/clear hard session duration timer.
		 */
		scheduleSessionDurationCap() {
			this.clearSessionDurationCap();
			this.sessionDurationTimer = setTimeout(() => {
				if (!this.inConversation) {
					return;
				}
				this.triggerManagedHangup('Conversation limit reached. Please reconnect if you need more help.');
			}, this.maxSessionDurationMs);
		}

		clearSessionDurationCap() {
			if (this.sessionDurationTimer) {
				clearTimeout(this.sessionDurationTimer);
				this.sessionDurationTimer = null;
			}
		}

		/**
		 * Track continuous caller speech duration.
		 */
		startUtteranceTimer() {
			this.clearUtteranceTimers();
			this.currentUtteranceStartMs = Date.now();
			const capMs = this.getCurrentUtteranceCapMs();
			this.utteranceTimer = setTimeout(() => {
				this.handleUtteranceCapExceeded();
			}, capMs);
		}

		clearUtteranceTimers() {
			if (this.utteranceTimer) {
				clearTimeout(this.utteranceTimer);
				this.utteranceTimer = null;
			}
			this.currentUtteranceStartMs = 0;
		}

		_now() {
			return Date.now();
		}

		/**
		 * Meter the local mic so the turn-end watchdog can tell when the visitor has
		 * gone quiet. Called from the click-initiated call start so the AudioContext
		 * is allowed to run.
		 */
		initMicLevelMeter() {
			this.closeMicLevelMeter();
			try {
				const AudioCtx = window.AudioContext || window.webkitAudioContext;
				if (!AudioCtx || !this.mediaStream) {
					return;
				}
				this._micLevelCtx = new AudioCtx();
				const source = this._micLevelCtx.createMediaStreamSource(this.mediaStream);
				this._micAnalyser = this._micLevelCtx.createAnalyser();
				this._micAnalyser.fftSize = 1024;
				this._micLevelBuf = new Float32Array(this._micAnalyser.fftSize);
				source.connect(this._micAnalyser);
				if (this._micLevelCtx.state === 'suspended') {
					this._micLevelCtx.resume().catch(() => {});
				}
			} catch (e) {
				this._micLevelCtx = null;
				this._micAnalyser = null;
			}
		}

		closeMicLevelMeter() {
			if (this._micLevelCtx) {
				this._micLevelCtx.close().catch(() => {});
			}
			this._micLevelCtx = null;
			this._micAnalyser = null;
			this._micLevelBuf = null;
		}

		/**
		 * RMS level of the local mic, or null when it can't be read. A suspended
		 * context reads as silence, so it must never count as "quiet".
		 */
		readMicLevel() {
			if (!this._micAnalyser || !this._micLevelCtx || this._micLevelCtx.state !== 'running') {
				return null;
			}
			this._micAnalyser.getFloatTimeDomainData(this._micLevelBuf);
			let sum = 0;
			for (let i = 0; i < this._micLevelBuf.length; i++) {
				sum += this._micLevelBuf[i] * this._micLevelBuf[i];
			}
			return Math.sqrt(sum / this._micLevelBuf.length);
		}

		startTurnEndWatchdog() {
			this.stopTurnEndWatchdog();
			this._turnPeakLevel = 0;
			this._turnLastVoiceAt = this._now();
			this.turnEndTimer = setInterval(() => this.checkTurnEnd(), 250);
		}

		stopTurnEndWatchdog() {
			if (this.turnEndTimer) {
				clearInterval(this.turnEndTimer);
				this.turnEndTimer = null;
			}
		}

		checkTurnEnd() {
			if (!this.inConversation || !this.isUserSpeaking) {
				this.stopTurnEndWatchdog();
				return;
			}
			const level = this.readMicLevel();
			if (level === null) {
				return; // Can't hear the mic: leave the turn to the server.
			}
			const now = this._now();
			if (level > this._turnPeakLevel) {
				this._turnPeakLevel = level;
			}
			// No voice seen locally (speech_started on noise): forcing a reply would make
			// the AI answer nothing.
			if (this._turnPeakLevel < this.turnEndMinVoiceLevel) {
				this._turnLastVoiceAt = now;
				return;
			}
			if (level >= Math.max(this.turnEndMinVoiceLevel / 2, this._turnPeakLevel * 0.15)) {
				this._turnLastVoiceAt = now;
				return;
			}
			if (now - this._turnLastVoiceAt >= this.turnEndQuietMs) {
				this.forceTurnEnd();
			}
		}

		/**
		 * The visitor stopped talking but the server never sent speech_stopped:
		 * commit what was said and ask for the reply.
		 */
		forceTurnEnd() {
			this.stopTurnEndWatchdog();
			console.warn('SiteStaffr: no end-of-speech from the server after the mic went quiet; ending the turn');
			this.isUserSpeaking = false;
			this.clearUtteranceTimers();
			this._forcedTurnEndAt = this._now();
			this.sendMessage({ type: 'input_audio_buffer.commit' });
			// Page-scoped retrieval runs response.create from the transcript handler.
			if (!this._pageScopedAutoRetrieval) {
				this.sendMessage({ type: 'response.create' });
			}
			this.setState('thinking');
		}

		getCurrentUtteranceCapMs() {
			return this.utteranceViolationCount > 0
				? this.postViolationUtteranceDurationMs
				: this.initialUtteranceDurationMs;
		}

		handleUtteranceCapExceeded() {
			if (!this.inConversation || !this.isUserSpeaking) {
				return;
			}

			this.utteranceViolationCount += 1;

			if (this.utteranceViolationCount >= this.maxUtteranceViolations) {
				this.triggerManagedHangup('I need to end this call now. Please reconnect and share your request in shorter steps.');
				return;
			}

			// First violation: warning, then apply stricter 30s per-turn cap for the rest of the session.
			this.sendMessage({
				type: 'response.create',
				response: {
					output_modalities: ['audio'],
					instructions: 'Politely interrupt and ask the visitor to continue in shorter chunks so you can help accurately.'
				}
			});
			// If caller continues speaking without pause, enforce the stricter second-stage cap immediately.
			this.utteranceTimer = setTimeout(() => {
				this.handleUtteranceCapExceeded();
			}, this.postViolationUtteranceDurationMs);
		}

		/**
		 * Send one final message, then auto-hangup cleanly.
		 */
		triggerManagedHangup(finalLine) {
			if (!this.inConversation) {
				return;
			}

			this.shouldAutoHangup = true;
			if (this.dataChannel && this.dataChannel.readyState === 'open') {
				this.sendMessage({
					type: 'response.create',
					response: {
						output_modalities: ['audio'],
						instructions: `${finalLine} End with: "Have a great day."`
					}
				});
				this.scheduleAutoHangupFallback(12000);
			} else {
				this.endConversation('conversation_complete');
			}
		}

		/**
		 * Handle prolonged caller silence.
		 */
		handleSilenceTimeout() {
			if (!this.inConversation || this.state !== 'listening' || this.isUserSpeaking) {
				return;
			}

			// First timeout: prompt caller to confirm they're still there.
			if (this.silenceChecksSent < this.maxSilenceChecks) {
				if (this.dataChannel && this.dataChannel.readyState === 'open') {
					this.silenceChecksSent += 1;
					this.sendMessage({
						type: 'response.create',
						response: {
							output_modalities: ['audio'],
							instructions: 'Visitor has been silent. Briefly ask if they are still there and whether they need anything else.'
						}
					});
					this.setState('thinking');
				}
				return;
			}

			// Second timeout after first check-in: graceful goodbye and auto-hangup.
			if (this.dataChannel && this.dataChannel.readyState === 'open') {
				this.shouldAutoHangup = true;
				// Silence hangups reuse the auto-hangup → 'conversation_complete' path,
				// so hint the resolver that this end is really an inactivity timeout.
				this._endedByHint = 'timed_out';
				this.sendMessage({
					type: 'response.create',
					response: {
						output_modalities: ['audio'],
						instructions: 'Visitor is still silent. Say a brief, polite goodbye. Do NOT mention ending the session, hanging up, or any internal actions — just say goodbye.'
					}
				});
				this.setState('thinking');
				// Safety fallback only; prefer audio-ended events for natural hangup timing.
				this.scheduleAutoHangupFallback(15000);
				return;
			}

			// If channel is unavailable, end immediately.
			this.endConversation('inactivity_timeout');
		}

		/**
		 * Mute or unmute microphone track
		 * Used to prevent false speech detection during AI audio playback
		 */
		setMicrophoneMuted(muted) {
			if (!this.mediaStream) {
				console.warn('SiteStaffr: Cannot mute/unmute, no media stream');
				return;
			}

			this.mediaStream.getAudioTracks().forEach(track => {
				track.enabled = !muted;
			});

		}

		/**
		 * Request screen wake lock to prevent mobile screen sleep.
		 */
		async requestWakeLock() {
			try {
				if ('wakeLock' in navigator) {
					this.wakeLock = await navigator.wakeLock.request('screen');
					document.addEventListener('visibilitychange', this.handleVisibilityChange);
				}
			} catch (err) {
			}
		}

		/**
		 * Release screen wake lock.
		 */
		async releaseWakeLock() {
			document.removeEventListener('visibilitychange', this.handleVisibilityChange);
			if (this.wakeLock) {
				await this.wakeLock.release();
				this.wakeLock = null;
			}
		}

		/**
		 * Re-acquire wake lock when page becomes visible again (browser releases on tab switch).
		 */
		async handleVisibilityChange() {
			if (document.visibilityState === 'visible' && this.inConversation) {
				await this.requestWakeLock();
			}
		}

		/**
		 * Start conversation flow
		 */
		async startConversation() {
			try {

				// Play open sound and show spinner immediately for instant feedback
				this.playSound('open');
				this.setState('connecting');
				this.callbacks.onConversationStart();

				this.inConversation = true;
				this.greetingComplete = false; // Reset greeting flag for new conversation
				this.conversationStartTime = Date.now(); // Track conversation start time

				// Register unload safety nets so transcript/billing is saved even if
				// the visitor reloads, closes tab, or navigates away mid-call.
				// pagehide is added for bfcache/mobile parity with the text-chat save triggers.
				this._boundBeforeUnload = this._onBeforeUnload.bind(this);
				this._boundPageHide = this._onBeforeUnload.bind(this);
				window.addEventListener('beforeunload', this._boundBeforeUnload);
				window.addEventListener('pagehide', this._boundPageHide);

				this.silenceChecksSent = 0;
				this.utteranceViolationCount = 0;
				this.clearUtteranceTimers();
				this.scheduleSessionDurationCap();

				// Prevent mobile screen sleep during conversation
				this.requestWakeLock();

				// Reset transcript
				this.conversationTranscript = [];
				this.currentUserText = '';
				this.currentAiText = '';
				this.realtimeUsageTotals = this.createEmptyRealtimeUsageTotals();
				this.contactMemory = this.createEmptyContactMemory();
				this.declinedFields = [];
				this._qualifiedLeadFired = false;
				// ⚠️ Both capture counters are per CONVERSATION, not per page load. Left over
				// from a previous conversation they start the next one already at the bound, so
				// the first malformed or unstated value immediately hits "stop asking" and the
				// visitor is never asked again — a silently lost lead on the second call from
				// the same page.
				this._emailRejections = 0;
				this._provenanceRejections = 0;
				this._heldToolOutputs = 0;
				this._replyOwed = false;
				this._reconnectAttempts = 0;
				this._rateLimitRetries = 0;

				// Step 1: Fetch fresh authentication token via AJAX
				const tokenData = await this.fetchAuthToken();
				if (!tokenData || !tokenData.token) {
					throw new Error('Could not get authentication token');
				}

				this.authToken = tokenData.token;
				this.config.siteId = tokenData.site_id;

				// Step 2: Request microphone permission
				await this.requestMicrophonePermission();

				// Step 3: Connect to realtime voice API via WebRTC (through middleware)
				await this.connectRealtimeAPI();

				// GTM dataLayer: voice conversation started
				(window.dataLayer = window.dataLayer || []).push(Object.assign({
					event: 'sitestaffr_conversation_start',
					sitestaffr_mode: 'voice',
					sitestaffr_session_id: this.sessionId,
				}, window._sitestaffrGTM.pageContext()));

			} catch (error) {
				// User manually ended while connection bootstrap was still in-flight.
				// Ignore late connect errors in this state to avoid false UI failures.
				if (!this.inConversation && this.state === 'idle') {
					return;
				}

				// Ensure microphone and peer resources are fully released on failed startup.
				// Without this, browser "using your microphone" indicators can persist.
				try {
					await this.releaseWakeLock();
				} catch (e) {}
				this.cleanup();

				console.error('SiteStaffr: Failed to start conversation:', error);

				if (error.message === 'MIC_DENIED') {
					this.callbacks.onMicDenied();
					this.inConversation = false;
					this.setState('idle');
					return; // Don't show generic error — widget handles recovery
				} else if (error.message && error.message.startsWith('ENTITLEMENT_BLOCKED:')) {
					const reason = error.message.split(':')[1];
					let friendlyMessage;
					switch (reason) {
						case 'minutes_exhausted':
							this.callbacks.onMinutesExhausted();
							this.inConversation = false;
							this.setState('idle');
							return; // Don't show generic error — widget handles silent fallback
						case 'trial_expired':
							this.callbacks.onMinutesExhausted();
							this.inConversation = false;
							this.setState('idle');
							return;
						case 'payment_failed':
							friendlyMessage = 'Our AI assistant is temporarily unavailable. Please contact us directly.';
							break;
						default:
							friendlyMessage = 'Our AI assistant is currently unavailable. Please contact us directly.';
					}
					this.callbacks.onError(friendlyMessage);
					setTimeout(() => {
						if (this.state === 'error' && !this.inConversation) {
							this.setState('idle');
						}
					}, 10000);
				} else if (error.message && error.message.startsWith('RATE_LIMITED:')) {
					const minutes = error.message.split(':')[1];
					const friendlyMessage = `Too many attempts. Please wait ${minutes} minute${minutes > 1 ? 's' : ''} to speak with our representative again.`;
					this.callbacks.onError(friendlyMessage);

					// Auto-clear after 10 seconds and return to idle
					setTimeout(() => {
						if (this.state === 'error' && !this.inConversation) {
							this.setState('idle');
						}
					}, 10000);
				} else if (error.message && error.message === 'IDENTIFIER_BANNED') {
					this.callbacks.onError('Access blocked for this network. Please contact the site owner if you believe this is a mistake.');

					// Auto-clear after 10 seconds and return to idle
					setTimeout(() => {
						if (this.state === 'error' && !this.inConversation) {
							this.setState('idle');
						}
					}, 10000);
				} else if (error.message && error.message.startsWith('FORBIDDEN:')) {
					const forbiddenMessage = error.message.slice('FORBIDDEN:'.length) || 'Voice session is unavailable right now. Please try again.';
					this.callbacks.onError(forbiddenMessage);

					setTimeout(() => {
						if (this.state === 'error' && !this.inConversation) {
							this.setState('idle');
						}
					}, 8000);
				} else if (error.message && error.message === 'MAINTENANCE') {
					this.callbacks.onError('Our assistant is temporarily undergoing maintenance. Please try again shortly.');

					setTimeout(() => {
						if (this.state === 'error' && !this.inConversation) {
							this.setState('idle');
						}
					}, 8000);
				} else if (error.message && error.message === 'TOKEN_AUTH_FAILED') {
					this.callbacks.onError('Connection blocked. Please disable your ad blocker for this site and try again.');

					setTimeout(() => {
						if (this.state === 'error' && !this.inConversation) {
							this.setState('idle');
						}
					}, 8000);
				} else if (error.message && error.message.startsWith('TOKEN_FETCH_FAILED:')) {
					this.callbacks.onError('Unable to start right now. Please wait a moment and try again.');

					setTimeout(() => {
						if (this.state === 'error' && !this.inConversation) {
							this.setState('idle');
						}
					}, 8000);
				} else {
					this.callbacks.onError(error.message || 'Connection failed');
				}

				this.inConversation = false;
				this.setState('error');
			}
		}

		/**
		 * Refresh nonces once per page load for page-cached environments.
		 *
		 * Page caching (LiteSpeed, Cloudflare, etc.) serves stale nonces.
		 * This fetches fresh ones via admin-ajax.php (never cached) before
		 * the first interaction. Runs once — subsequent calls are no-ops.
		 *
		 * @return {Promise<void>}
		 */
		async _refreshNoncesOnce() {
			if (SiteStaffrCore._noncesRefreshed) {
				return;
			}
			SiteStaffrCore._noncesRefreshed = true;

			try {
				const formData = new FormData();
				formData.append('action', 'sitestaffr_refresh_nonces');

				const response = await fetch(this.config.ajaxUrl, {
					method: 'POST',
					body: formData,
					credentials: 'same-origin',
				});

				if (!response.ok) {
					return; // Fall through to cached nonces — best effort
				}

				const result = await response.json();
				if (result.success && result.data) {
					const nonces = result.data;
					// Update widget data in-place so all subsequent reads get fresh nonces
					if (window.sitestaffr_widget_data) {
						Object.assign(window.sitestaffr_widget_data, nonces);
					}
					if (window.sitestaffr_button_data) {
						Object.assign(window.sitestaffr_button_data, nonces);
					}
				}
			} catch (e) {
				// Silent fail — cached nonces may still be valid
			}
		}

		/**
		 * Fetch fresh authentication token via REST API
		 *
		 * Protected with nonce and honeypot for security.
		 *
		 * @return {Promise<Object>} Token data
		 */
		async fetchAuthToken() {
			try {
				// Refresh nonces once per page load to handle page-cached environments
				// (LiteSpeed, Cloudflare, etc.) where wp_localize_script nonces go stale.
				await this._refreshNoncesOnce();

				// Get nonce from localized script data (check both widget types)
				const nonce = window.sitestaffr_widget_data?.token_nonce || window.sitestaffr_button_data?.token_nonce || '';
				if (!nonce) {
					console.error('SiteStaffr: Missing token nonce');
					throw new Error('TOKEN_AUTH_FAILED');
				}

				const formData = new FormData();
				formData.append('action', 'sitestaffr_get_token');
				formData.append('nonce', nonce);
				formData.append('email', ''); // Honeypot field (should be empty)

				const response = await fetch(this.config.ajaxUrl, {
					method: 'POST',
					body: formData,
					credentials: 'same-origin'
				});

				if (!response.ok) {
					let errorData = null;
					try {
						errorData = await response.json();
					} catch (e) {
						// Response body may be empty or non-JSON.
					}

					if (response.status === 429) {
						let retryMinutes = 5;
						if (errorData?.data?.retry_after) {
							retryMinutes = Math.ceil(Number(errorData.data.retry_after) / 60);
						}
						throw new Error(`RATE_LIMITED:${retryMinutes}`);
					}

					// Stale/missing nonce or WAF-style token auth failure.
					if (response.status === 403) {
						throw new Error('TOKEN_AUTH_FAILED');
					}

					const serverMessage = errorData?.data?.message || errorData?.message || '';
					if (serverMessage) {
						throw new Error(`TOKEN_FETCH_FAILED:${serverMessage}`);
					}

					throw new Error(`TOKEN_FETCH_FAILED:HTTP_${response.status}`);
				}

				const data = await response.json();

				if (data.success && data.data) {
					return {
						token: data.data.token,
						site_id: data.data.site_id,
						expires_in: data.data.expires_in,
					};
				} else {
					console.error('SiteStaffr: Token fetch failed:', data);
					const message = data?.data?.message || data?.message || 'Token endpoint returned an invalid response';
					throw new Error(`TOKEN_FETCH_FAILED:${message}`);
				}
			} catch (error) {
				console.error('SiteStaffr: Token fetch error:', error);
				throw error;
			}
		}

		/**
		 * Request microphone permission
		 */
		async requestMicrophonePermission() {
			// Only show the overlay if mic permission hasn't been granted yet.
			var needsOverlay = true;
			try {
				if (navigator.permissions && navigator.permissions.query) {
					var permStatus = await navigator.permissions.query({ name: 'microphone' });
					if (permStatus.state === 'granted') needsOverlay = false;
				}
			} catch (e) { /* permissions API not available — show overlay to be safe */ }
			if (needsOverlay) this._showMicOverlay();
			try {
				this.mediaStream = await navigator.mediaDevices.getUserMedia({
					audio: {
						echoCancellation: true,
						noiseSuppression: true,
						autoGainControl: true,
						sampleRate: 24000, // 24kHz for realtime voice API
					}
				});
				this._hideMicOverlay();
				this.initMicLevelMeter();
			} catch (error) {
				this._hideMicOverlay();
				console.error('SiteStaffr: Microphone permission denied:', error);
				throw new Error('MIC_DENIED');
			}
		}

		/**
		 * Show full-page overlay during mic permission prompt.
		 */
		_showMicOverlay() {
			if (this._micOverlay) return;
			const overlay = document.createElement('div');
			overlay.className = 'sitestaffr-mic-overlay';
			overlay.innerHTML = '<div class="sitestaffr-mic-overlay-text">Please allow microphone access to start a voice conversation</div>';
			document.body.appendChild(overlay);
			this._micOverlay = overlay;
			// Trigger reflow then fade in
			void overlay.offsetWidth;
			overlay.classList.add('is-visible');
		}

		/**
		 * Hide and remove the mic permission overlay.
		 */
		_hideMicOverlay() {
			if (!this._micOverlay) return;
			const overlay = this._micOverlay;
			this._micOverlay = null;
			overlay.classList.remove('is-visible');
			overlay.addEventListener('transitionend', () => overlay.remove(), { once: true });
			// Safety: remove after 500ms if transitionend doesn't fire
			setTimeout(() => { if (overlay.parentNode) overlay.remove(); }, 500);
		}

		/**
		 * Connect to realtime voice API via WebRTC (through middleware)
		 *
		 * Uses unified interface: Browser sends SDP to middleware, which proxies to voice service.
		 * This avoids CORS issues with direct browser-to-provider connection.
		 *
		 * WebRTC provides:
		 * - Automatic audio handling (no manual encoding/decoding)
		 * - Automatic interruption handling (server-side)
		 * - Lower latency than WebSocket
		 */
		async connectRealtimeAPI() {

			try {
				// Create peer connection
				this.peerConnection = new RTCPeerConnection();

				// Set up audio element to play remote audio from the model
				this.audioElement = document.createElement('audio');
				this.audioElement.autoplay = true;

				// Track audio playback state for accurate icon updates
				this.audioElement.addEventListener('playing', () => {
					// Mute microphone when AI starts speaking to prevent false speech detection
					this.setMicrophoneMuted(true);
				});

				this.audioElement.addEventListener('ended', () => {
					// Don't transition while a search is running
					if (this.searchingCount > 0 || this.searchPending) return;
					this.setMicrophoneMuted(false);
					if (this.shouldAutoHangup && this.inConversation) {
						this.clearAutoHangupFallback();
						this.shouldAutoHangup = false;
						this.endConversation('conversation_complete');
					} else if (this.inConversation && !this.initialGreetingInProgress) {
						this.setState('listening');
					}
				});

				this.peerConnection.ontrack = (e) => {
					this.audioElement.srcObject = e.streams[0];
					// Explicit play() — autoplay attribute alone is unreliable
					// when there's a delay between user gesture and audio start.
					this.audioElement.play().catch(() => {});
				};

				// Add local audio track for microphone input
				this.mediaStream.getTracks().forEach(track => {
					this.peerConnection.addTrack(track, this.mediaStream);
				});

				// Set up data channel for sending and receiving events
				this.dataChannel = this.peerConnection.createDataChannel('voice-events');

				this.dataChannel.addEventListener('open', () => {

					// For reconnects, compose resume instructions from the fresh
					// middleware instructions + preserved conversation context.
					var instructions = this.sessionInstructions;
					if (this._resumeContext) {
						// Restore lifecycle mode before building instructions
						if (this._resumeContext.mode && this.sessionModes) {
							this.conversationMode = this._resumeContext.mode;
							this.contactMemory = this._resumeContext.contact;
							var visitorCtx = this.formatVisitorContext();
							instructions = this.sessionModes[this.conversationMode].replace('{{VISITOR_CONTEXT}}', visitorCtx);
							if (this.toolsByMode && this.toolsByMode[this.conversationMode]) {
								this.sessionTools = this.toolsByMode[this.conversationMode];
							}
						}
						instructions = this.buildResumeInstructions(
							instructions,
							this._resumeContext.contact,
							this._resumeContext.transcript
						);
						this._resumeContext = null;
					}

					// Send session.update with instructions FIRST
					if (instructions) {
						this.sendMessage({
							type: 'session.update',
							session: this.buildSessionUpdatePayload(instructions)
						});
					}

					// Avoid brief listening flicker before the first greeting starts.
					if (!this.greetingComplete) {
						this.setState('thinking');
					} else {
						this.setState('listening');
					}
				});

				this.dataChannel.addEventListener('message', (e) => {
					this.handleRealtimeMessage(e.data);
				});

				this.dataChannel.addEventListener('error', (e) => {
					console.error('SiteStaffr: Data channel error:', e);
				});

				this.dataChannel.addEventListener('close', () => {
					if (this.inConversation && !this._isReconnecting) {
						this.endConversation('connection_lost');
					}
				});

				// Handle connection state changes
				this.peerConnection.onconnectionstatechange = () => {
					if (this._isReconnecting) return;
					if (this.peerConnection && (this.peerConnection.connectionState === 'failed' ||
						this.peerConnection.connectionState === 'disconnected')) {
						if (this.inConversation) {
							this.endConversation('connection_lost');
						}
					}
				};

				// Create SDP offer
				const offer = await this.peerConnection.createOffer();
				await this.peerConnection.setLocalDescription(offer);

				// Get WebRTC nonce from localized script data (check both widget types)
				const webrtcNonce = window.sitestaffr_widget_data?.webrtc_nonce || window.sitestaffr_button_data?.webrtc_nonce || '';
				if (!webrtcNonce) {
					console.error('SiteStaffr: Missing WebRTC nonce');
					throw new Error('Security verification failed: Missing nonce');
				}

				// Send offer to WordPress (which proxies to middleware with HMAC auth)
				const formData = new FormData();
				formData.append('action', 'sitestaffr_webrtc_session');
				formData.append('nonce', webrtcNonce);
				formData.append('sdp', offer.sdp);
				formData.append('site_token', this.authToken);
				if (this.config.persona) {
					formData.append('persona', this.config.persona);
				}
				if (window.sitestaffr_widget_data && window.sitestaffr_widget_data.current_post_id) {
					formData.append('current_post_id', window.sitestaffr_widget_data.current_post_id);
				}

				const sdpResponse = await fetch(this.config.ajaxUrl, {
					method: 'POST',
					body: formData,
					credentials: 'same-origin'
				});

				if (!sdpResponse.ok) {
					let errorData;
					try {
						errorData = await sdpResponse.json();
					} catch (e) {
						if (sdpResponse.status === 403) {
							throw new Error('FORBIDDEN:Voice session request was denied by the server');
						}
						throw new Error('Failed to establish voice session: ' + sdpResponse.status);
					}

					if (errorData?.data?.error_code === 'ENTITLEMENT_BLOCKED') {
						throw new Error('ENTITLEMENT_BLOCKED:' + (errorData.data.reason || 'unavailable'));
					}
					// Also check top-level error_code (non-wrapped response)
					if (errorData?.error_code === 'ENTITLEMENT_BLOCKED') {
						throw new Error('ENTITLEMENT_BLOCKED:' + (errorData.reason || 'unavailable'));
					}
					if (errorData?.data?.error_code === 'IDENTIFIER_BANNED') {
						throw new Error('IDENTIFIER_BANNED');
					}
					if (errorData?.data?.error_code === 'FORBIDDEN' || errorData?.error_code === 'FORBIDDEN') {
						const forbiddenMessage = errorData?.data?.message || errorData?.message || 'Voice session request was denied by the server';
						throw new Error('FORBIDDEN:' + forbiddenMessage);
					}

					// Maintenance mode — middleware is temporarily shut down
					if (sdpResponse.status === 503 || errorData?.data?.error === 'MAINTENANCE' || errorData?.error === 'MAINTENANCE') {
						throw new Error('MAINTENANCE');
					}

					const structuredMessage = errorData?.data?.message || errorData?.message;
					if (sdpResponse.status === 403) {
						throw new Error('FORBIDDEN:' + (structuredMessage || 'Voice session request was denied by the server'));
					}

					throw new Error(structuredMessage || ('Failed to establish voice session: ' + sdpResponse.status));
				}

				// Parse JSON response from WordPress (contains sdp, instructions, and optional model settings)
				const sessionData = await sdpResponse.json();

				if (!sessionData.success || !sessionData.data?.sdp) {
					console.error('SiteStaffr: Invalid session response:', sessionData);
					throw new Error('Invalid session response from server');
				}

				// Save instructions for session.update after DataChannel opens
				this.sessionInstructions = sessionData.data.instructions || '';
				this.sessionModel = sessionData.data.model || '';
				this.sessionVoice = sessionData.data.voice || '';
				this.transcriptionModel = sessionData.data.transcription_model || '';
				this.greetingTone = sessionData.data.greeting_tone || 'warm_neutral';
				this.customGreetingText = sessionData.data.custom_greeting || '';
				this.sessionTools = sessionData.data.tools || [];
				// Lifecycle modes (null on onboarding sessions — falls back to legacy monolithic flow)
				this.sessionModes = sessionData.data.modes || null;
				this.toolsByMode = sessionData.data.tools_by_mode || null;
				this.lifecycleResponses = sessionData.data.lifecycle_responses || null;
				// ⚠️ Adopt the mode the SERVER opened the session in. This was hardcoded to
				// 'greeting', so a collection button — whose session starts in 'collecting' —
				// got the right instructions with the wrong client-side state, and the first
				// real transition would have re-sent instructions for a mode it was already in.
				this.conversationMode = ( sessionData.data.start_mode
					&& this.sessionModes
					&& this.sessionModes[ sessionData.data.start_mode ] )
					? sessionData.data.start_mode
					: 'greeting';
				// Strip VISITOR_CONTEXT placeholder from the initial instructions (empty at session start)
				if (this.sessionInstructions) {
					this.sessionInstructions = this.sessionInstructions.replace('{{VISITOR_CONTEXT}}', '');
				}
				if (this.sessionModel) {
					this.realtimeUsageTotals.model = this.sessionModel;
				}

				// Set remote description from provider answer
				const answer = {
					type: 'answer',
					sdp: sessionData.data.sdp,
				};
				await this.peerConnection.setRemoteDescription(answer);

				// Connection is established, state will be updated when data channel opens

			} catch (error) {
				console.error('SiteStaffr: WebRTC connection failed:', error);
				if (error && error.message === 'IDENTIFIER_BANNED') {
					throw error;
				}
				if (error && error.message && error.message.startsWith('ENTITLEMENT_BLOCKED:')) {
					throw error;
				}
				if (error && error.message === 'MAINTENANCE') {
					throw error;
				}
				throw new Error('Realtime voice connection failed: ' + error.message);
			}
		}

		/**
		 * Trigger AI greeting to speak first
		 * Called after session is configured to initiate conversation
		 */
		triggerAIGreeting() {
			this.greetingComplete = true; // Prevent duplicate triggers from multiple session.updated events
			this.initialGreetingInProgress = true;
			const firstGreetingInstruction = this.getFirstGreetingInstruction();
			const responsePayload = {
				output_modalities: ['audio']
			};
			if (firstGreetingInstruction) {
				responsePayload.instructions = firstGreetingInstruction;
			}
			this.sendMessage({
				type: 'response.create',
				response: responsePayload
			});

			if (this.sessionModes) {
				// Lifecycle-modes path: leave Greeting Mode for Answering Mode so the next AI
				// response uses full answering rules. ⚠️ ONLY from 'greeting'. A collection
				// button's session opens in 'collecting' (server start_mode), and moving it to
				// 'answering' here dropped the form right after the greeting (#346).
				if (this.conversationMode === 'greeting') {
					this.transitionToMode('answering');
				}
			} else {
				// Fallback: strip the greeting from session instructions so it can
				// NEVER trigger again — context recovery, nuclear cleanup, and reconnect
				// all reuse session instructions, and the "FIRST RESPONSE RULE" would
				// cause the model to re-greet on an empty conversation.
				var cleanedInstructions = this.stripGreetingFromInstructions(this.sessionInstructions || '');
				this.sessionInstructions = cleanedInstructions;
				this.sendMessage({
					type: 'session.update',
					session: this.buildSessionUpdatePayload(cleanedInstructions)
				});
			}
		}

		getGreetingToneInstruction() {
			const tone = (this.greetingTone || 'warm_neutral').toLowerCase();
			const toneMap = {
				warm_neutral: 'Use a warm, neutral, welcoming delivery with natural energy.',
				upbeat_friendly: 'Use an upbeat, friendly delivery with bright energy and lively pacing.',
				calm_professional: 'Use a serious, professional delivery with formal tone, lower energy, measured pacing, and composed authority.',
				serious_respectful: 'Use a serious, respectful delivery with measured pacing and empathetic restraint.'
			};
			return toneMap[tone] || toneMap.warm_neutral;
		}

		getDefaultChatGreeting() {
			const localizedGreeting =
				window.sitestaffr_widget_data?.chat_greeting ||
				window.sitestaffr_button_data?.chat_greeting ||
				'';

			if (typeof localizedGreeting === 'string' && localizedGreeting.trim()) {
				return localizedGreeting.trim();
			}

			return 'Hi! How can I help you today?';
		}

		getFirstGreetingInstruction() {
			const toneInstruction = this.getGreetingToneInstruction();
			const customGreeting = (this.customGreetingText || '').trim();
			const greeting = customGreeting || this.getDefaultChatGreeting();

			return `FIRST GREETING RULE (MANDATORY): Say exactly this sentence as your first response and nothing else: ${JSON.stringify(greeting)}. Do not paraphrase. Do not add words before or after it. ${toneInstruction}`;
		}

		/**
		 * Format contactMemory into a VISITOR CONTEXT prompt header.
		 * Injected at the top of each mode's instructions on transition so
		 * the AI carries collected contact fields across state changes.
		 *
		 * The empty state is STATED, never implied by an absent section: prompt
		 * rules reason about this block ("Trust VISITOR CONTEXT"), and a small
		 * realtime model reads a missing section far more loosely than an
		 * explicit "nothing captured" (Loria voice incident 2026-08-06). Keep
		 * the wording in sync with the text-channel builder, buildVisitorContext
		 * in middleware routes/chat.js.
		 */
		formatVisitorContext() {
			var fields = this.contactMemory || {};
			var value = function (v) {
				return (typeof v === 'string' && v.trim()) ? v.trim() : '';
			};
			var lines = [];
			if (value(fields.name))     lines.push('Name: ' + value(fields.name));
			if (value(fields.phone))    lines.push('Phone: ' + value(fields.phone));
			if (value(fields.email))    lines.push('Email: ' + value(fields.email));
			if (value(fields.reason))   lines.push('Reason: ' + value(fields.reason));
			if (value(fields.location)) lines.push('Location: ' + value(fields.location));
			var body = lines.length === 0
				? 'Nothing captured yet — no name, phone, email, reason, or location on file.'
				: 'These are ON FILE and settled. NEVER ask for any of them again, in any wording, '
					+ 'and never ask the visitor to repeat or confirm one.\n' + lines.join('\n');
			return '## VISITOR CONTEXT\n' + body + '\n\n'
				+ this.formatDeclinedContext() + this.formatClosedContext();
		}

		/**
		 * Is this field settled — captured or refused?
		 *
		 * The same definition begin_contact_collection uses, so the prompt and the
		 * tool result can never disagree about whether collecting is finished.
		 */
		isFieldSettled(field) {
			var value = (this.contactMemory || {})[field];
			if (typeof value === 'string' && value.trim()) return true;
			return (this.declinedFields || []).indexOf(field) !== -1;
		}

		/**
		 * Has every contact field been settled?
		 *
		 * `reason` is excluded: it is captured silently from what the visitor already
		 * said and is never asked for, so a missing reason must not hold collection
		 * open. Every OTHER key in contactMemory counts — a button that declares
		 * business_name is not finished when name/phone/email are on file.
		 *
		 * name/phone/email are required even when contactMemory does not list them,
		 * matching the shipped begin_contact_collection gate. The effect is
		 * conservative in one direction only: a button declaring a subset never
		 * reports closed, which loses the extra hardening but never closes early.
		 */
		isCollectionClosed() {
			// A declared form is complete when every question ON it is settled. Adding name,
			// phone and email regardless meant a form asking only for an address and a date
			// could never close (staging, 2026-09-26), so its card check never came.
			var declared = (this.config.contactFields || []).map(function (f) {
				return f && typeof f.key === 'string' ? f.key : '';
			}).filter(function (k) { return k && k !== 'reason'; });
			if (declared.length) {
				for (var d = 0; d < declared.length; d++) {
					if (!this.isFieldSettled(declared[d])) return false;
				}
				return true;
			}

			var required = { name: true, phone: true, email: true };
			var memory = this.contactMemory || {};
			for (var key in memory) {
				if (memory.hasOwnProperty(key)) required[key] = true;
			}
			delete required.reason;

			var fields = Object.keys(required);
			if (fields.length === 0) return false;
			for (var i = 0; i < fields.length; i++) {
				if (!this.isFieldSettled(fields[i])) return false;
			}
			return true;
		}

		/**
		 * State the end of collection, once it has actually ended.
		 *
		 * Loria Medical voice 2026-08-31: name, phone and email were all on file and
		 * confirmed, and the agent asked for contact details three more times —
		 * twice offering a "phone or email" choice that included the number it was
		 * already holding. Nothing anywhere said collecting was OVER; the prompt
		 * only said each individual field was captured, and a mini model reads that
		 * as a fact about a field rather than as a boundary on its own behavior.
		 *
		 * The trigger to guard is specific: the visitor accepts a follow-up offer,
		 * and the model reaches for the collection script because that is what an
		 * acceptance usually means. So this block does not only forbid the ask — it
		 * says what to do with the acceptance instead. Keep the wording in sync with
		 * buildVisitorContext in the middleware
		 * (services/prompt-sections/visitor-context.js).
		 */
		formatClosedContext() {
			if (!this.isCollectionClosed()) return '';

			// ⚠️ This block fires at exactly the moment the closing card check is due, and it
			// used to forbid it: "never ask them to repeat or confirm a value" reads as a ban
			// on any confirmation at all. On 2026-09-16 the agent reached the end of a Guided
			// Form and asked "What else are you looking to do or ask about?" instead of asking
			// the visitor to check the card, then drifted until the visitor left.
			//
			// The two rules are not in conflict and the wording now says so: never re-confirm
			// an INDIVIDUAL value (that is the per-field read-back the card replaced), but DO
			// ask once, about everything at once, before it goes to the team. Naming which is
			// which is the whole fix — the model cannot be expected to infer the exception.
			//
			// Only when there is a card to look at. A button that declared no fields renders
			// none (`button-declared-fields-test.php`), so for it this block is unchanged.
			var hasCard = Array.isArray(this.config.contactFields) && this.config.contactFields.length > 0;

			// A note for the team goes into the form's own free-text question. Mario, staging voice,
			// 2026-09-26: "Can you let the team know that I'm in Russia?" got "I'll let the team
			// know", and nothing was saved anywhere the team would see it.
			//
			// ⚠️ Never an identity question. `name` and `business_name` validate as text, and a
			// custom text question can be keyed `contact_name`, so the first text field on the form
			// was often the visitor's name and the note was tacked onto it (#347). Identity keys
			// are skipped; among the rest a note-shaped key wins. With no safe field there is no
			// rule at all, which beats a note in the wrong place.
			var identityKey = /(^|_)(name|names|email|phone|mobile|telephone|company|business|website|url)(_|$)/i;
			var noteKey = /note|comment|message|detail|know|anything|other/i;
			var textFields = (this.config.contactFields || []).filter(function (f) {
				return f && f.type === 'text' && f.key && !identityKey.test(f.key);
			});
			var notesField = textFields.filter(function (f) { return noteKey.test(f.key); })[0] || textFields[0];
			var notesRule = notesField
				? '- **When the visitor asks you to pass something on to the team**, or adds a detail the '
					+ 'team should know, save it with update_contact_field as `' + notesField.key + '`, added '
					+ 'after anything already saved there (never replace it), then tell them it is noted.\n'
				: '';

			var finalCheck = hasCard
				? '- **NOW ASK THE VISITOR TO CHECK THE CARD — once, and only if you have not already.** '
					+ 'Everything they gave you is on their screen. Ask, in your own words and as a QUESTION '
					+ 'you then stop on, whether it all looks right before it goes to the team. Name no '
					+ 'values — you are pointing at the screen, not reciting it. Then WAIT. If they name '
					+ 'something to change, call update_contact_field with the corrected value and ask once '
					+ 'more. This is the ONE confirmation that still happens, and it is not a re-confirmation '
					+ 'of any single field.\n'
					+ '- Once they say it looks right: address them by name, tell them the team will be in '
					+ 'touch soon, and ask if there is anything else you can help with. Mention what it is '
					+ 'about only in the visitor\'s own words, if they told you what they need; otherwise '
					+ 'leave the topic out. Never say the word "reason" or name a field.\n'
				: '';

			return '## COLLECTION IS CLOSED\n'
				+ 'You have everything you need from this visitor. Collecting is FINISHED for the rest of '
				+ 'this conversation — you may never ask for a name, phone, email, or any other contact '
				+ 'detail again, in any wording, for any reason, no matter what the visitor asks for next.\n'
				+ finalCheck
				+ notesRule
				+ '- **When the visitor accepts a follow-up on a new topic**, do NOT restart collection and '
				+ 'do NOT ask how to reach them. Add the topic to the reason with update_contact_field, tell '
				+ 'them the team will follow up on it, and ask if there is anything else you can help with.\n'
				+ '- Never offer a "phone or email" choice, never ask them to repeat or confirm an '
				+ 'INDIVIDUAL value, and never read their details back one by one.\n\n';
		}

		/**
		 * Render the fields the visitor refused, as a do-not-ask list.
		 *
		 * A decline used to exist only as conversation history the model had to
		 * re-read and re-honor every turn, and it survived neither a mode
		 * transition nor a small model's attention — Loria Medical voice
		 * 2026-08-29 declined email twice and was asked twice more. Rendering it
		 * here makes it state: this block rides along with VISITOR CONTEXT, which
		 * is re-injected on every capture and every mode transition, so the
		 * refusal is restated in whatever mode the model happens to be in.
		 *
		 * A decline suppresses ASKING, not ACCEPTING: if the visitor volunteers
		 * the value later, capture wins and the field drops off this list. Keep
		 * the wording in sync with buildVisitorContext in the middleware
		 * (services/prompt-sections/visitor-context.js).
		 */
		formatDeclinedContext() {
			var fields = this.contactMemory || {};
			var declined = (this.declinedFields || []).filter(function (key) {
				if (typeof key !== 'string' || !key.trim()) return false;
				var captured = fields[key.trim()];
				return !(typeof captured === 'string' && captured.trim());
			}).map(function (key) { return key.trim(); });

			if (declined.length === 0) return '';

			var unique = declined.filter(function (key, i) { return declined.indexOf(key) === i; });
			return '## DECLINED — NEVER ASK AGAIN\nThe visitor refused these: ' + unique.join(', ')
				+ '. Do NOT ask for them again, do NOT rephrase the ask, do NOT raise them later "just in case", and do NOT mention them. If a declined field is the only one left, collecting is finished.\n\n';
		}

		/**
		 * True when a value offered as the visitor's reason is really a contact
		 * detail or about the contact details. gpt-realtime-2.1-mini saved "Visitor
		 * confirmed phone number: 555-123-4567" and "follow-up on contact details"
		 * as reasons, and the team would have read those (sandbox 2026-09-25).
		 */
		isNotAReason(value) {
			var text = String(value || '');
			if (text.indexOf('@') !== -1) return true;
			if (/\d{7,}/.test(text.replace(/[\s().+-]/g, ''))) return true;
			return /\b(contact (details|info|information)|phone number|email address)\b/i.test(text);
		}

		/**
		 * Store a captured field and tell the UI and the model's VISITOR CONTEXT.
		 */
		storeContactField(field, value) {
			if (this.contactMemory[field] === value) return;
			this.contactMemory[field] = value;
			this.callbacks.onFieldUpdate(field, value);
			if (this.sessionModes) {
				this.refreshVisitorContext();
			}
		}

		/**
		 * Format a snapshot of all contactMemory fields for tool output.
		 * Shows captured and missing fields so the AI always knows
		 * exactly what info it has and what it still needs.
		 */
		formatContactSnapshot(justSaved) {
			var fields = this.contactMemory || {};
			var hasCaptured = false;
			var parts = [];
			for (var key in fields) {
				if (fields.hasOwnProperty(key)) {
					if (fields[key]) hasCaptured = true;
					// A missing reason listed as "(not captured)" read as a to-do, and
					// gpt-realtime-2.1-mini asked the visitor for it (sandbox 2026-09-25).
					var missing = key === 'reason'
						? '(save it silently from what the visitor asked; never ask the visitor for it)'
						: '(not captured)';
					parts.push(key + ': ' + (fields[key] || missing));
				}
			}
			if (!hasCaptured) return '';
			// Right after a phone or email is saved, "Do not re-ask" was the last text before
			// the model spoke, and it read the number back as a statement without asking if it
			// was right (3 of 4 sandbox calls, 2026-09-25). Defer to the prompt, which decides
			// per button whether that field is read back at all.
			var tail = (justSaved === 'phone' || justSaved === 'email')
				? ' Confirm it the way your instructions say before moving on; do not ask again for any other captured field.'
				: ' Do not re-ask for captured fields.';
			// ⚠️ The save that COMPLETES a form must end on the card check. Mario's 1.59.1 retest,
			// 2026-10-13: the last question was the phone, so these were the last words before the
			// model spoke; it confirmed that one number ("The number you provided is saved") and
			// went to "anything else?" without the card check (4 of 4 harness calls on
			// gpt-realtime-2.1-mini). Only with a card: a button that declared no fields has none.
			var hasCard = Array.isArray(this.config.contactFields) && this.config.contactFields.length > 0;
			if (justSaved && hasCard && this.isCollectionClosed()) {
				tail = ' The form is complete: do not read anything back and do not ask for anything else. '
					+ 'Now ask the visitor to check the card on their screen, as COLLECTION IS CLOSED says, and wait for their answer.';
			}
			return 'Visitor info: ' + parts.join(' | ') + '.' + tail;
		}

		/**
		 * Transition to a new conversation mode.
		 * Sends session.update with the new mode's instructions and tools,
		 * patching VISITOR CONTEXT with the current contactMemory.
		 */
		transitionToMode(newMode) {
			if (!this.sessionModes || !this.sessionModes[newMode]) {
				console.warn('SiteStaffr: No instructions for mode:', newMode);
				return;
			}
			if (this.conversationMode === newMode) {
				return;
			}

			this.conversationMode = newMode;

			var visitorCtx = this.formatVisitorContext();
			var instructions = this.sessionModes[newMode].replace('{{VISITOR_CONTEXT}}', visitorCtx);
			if (this.toolsByMode && this.toolsByMode[newMode]) {
				this.sessionTools = this.toolsByMode[newMode];
			}
			this.sessionInstructions = instructions;

			this.sendMessage({
				type: 'session.update',
				session: this.buildSessionUpdatePayload(instructions)
			});
		}

		/**
		 * Re-apply current mode's instructions with fresh VISITOR CONTEXT.
		 * Call after contactMemory updates so the AI sees collected fields
		 * without switching modes.
		 */
		refreshVisitorContext() {
			if (!this.sessionModes || !this.sessionModes[this.conversationMode]) {
				return;
			}
			var visitorCtx = this.formatVisitorContext();
			var instructions = this.sessionModes[this.conversationMode].replace('{{VISITOR_CONTEXT}}', visitorCtx);
			this.sessionInstructions = instructions;
			this.sendMessage({
				type: 'session.update',
				session: this.buildSessionUpdatePayload(instructions)
			});
		}

		/**
		 * Trim older conversation message items to prevent context overflow.
		 * Audio tokens are large — each exchange can be thousands of tokens.
		 * Keeps the most recent keepItems message items, deletes the rest.
		 */
		trimConversationContext(keepItems) {
			if (this.conversationItemIds.length <= keepItems) return;
			var deleteCount = this.conversationItemIds.length - keepItems;
			var toDelete = this.conversationItemIds.splice(0, deleteCount);
			for (var i = 0; i < toDelete.length; i++) {
				this.sendMessage({ type: 'conversation.item.delete', item_id: toDelete[i] });
			}
		}

		/**
		 * Send a function_call_output response via DataChannel.
		 */
		sendFunctionCallOutput(callId, output) {
			this.sendMessage({
				type: 'conversation.item.create',
				item: {
					type: 'function_call_output',
					call_id: callId,
					output: JSON.stringify(this.withLanguageReminder(output))
				}
			});
			// The reply response.done deferred while this output was held (see there).
			if (this._replyOwed && !(this._heldToolOutputs > 0)) {
				this._replyOwed = false;
				this.sendMessage({ type: 'response.create' });
			}
		}

		/**
		 * Attach the language reminder to a function_call_output payload.
		 *
		 * Non-objects are passed through untouched, and an explicit reminder
		 * already on the payload wins — the knowledge-search formatter sets its
		 * own and must not be double-written.
		 */
		withLanguageReminder(payload) {
			if (!payload || typeof payload !== 'object' || Array.isArray(payload)) {
				return payload;
			}
			if (payload.language_reminder) {
				return payload;
			}
			payload.language_reminder = LANGUAGE_REMINDER;
			return payload;
		}

		/**
		 * Always-on retrieval for page_scoped voice: search, inject context, respond.
		 */
		_doPageScopedRetrieval(transcript) {
			if (!this.dataChannel || this.dataChannel.readyState !== 'open') return;

			for (var i = 0; i < PAGE_SCOPED_SKIP_PATTERNS.length; i++) {
				if (PAGE_SCOPED_SKIP_PATTERNS[i].test(transcript)) {
					this.sendMessage({ type: 'response.create' });
					return;
				}
			}

			// Follow-up cooldown: if last search was recent and had results,
			// skip re-searching — the model already has the context injected.
			var now = Date.now();
			if (this._lastRetrievalHadResults && (now - this._lastRetrievalTime) < 12000) {
				this.sendMessage({ type: 'response.create' });
				return;
			}

			var postId = window.sitestaffr_widget_data.current_post_id;
			var self = this;

			this.searchingCount++;
			this.callbacks.onSearchStart && this.callbacks.onSearchStart(transcript);
			this.setState('searching');

			// Clean up previous retrieval context items (keep last 2)
			if (this._retrievalItemIds.length > 2) {
				var oldItems = this._retrievalItemIds.splice(0, this._retrievalItemIds.length - 2);
				for (var i = 0; i < oldItems.length; i++) {
					this.sendMessage({ type: 'conversation.item.delete', item_id: oldItems[i] });
				}
			}

			this.trimConversationContext(4);

			SiteStaffrKnowledgeSearch.search(transcript, 3, postId)
				.then(function(result) {
					self.searchingCount = Math.max(0, self.searchingCount - 1);
					if (self.searchingCount === 0) {
						self.callbacks.onSearchEnd && self.callbacks.onSearchEnd();
					}
					if (!self.dataChannel || self.dataChannel.readyState !== 'open') return;

					var hasChunks = result.success && result.chunks && result.chunks.length > 0;
					self._lastRetrievalTime = Date.now();
					self._lastRetrievalHadResults = hasChunks;

					// Inject retrieved content (or no-results signal) as a system message
					var contextItemId = 'retrieval_ctx_' + Date.now();
					var content;
					if (hasChunks) {
						var parts = ['RETRIEVED KNOWLEDGE:'];
						if (result.chunks.length > 1) {
							parts.push('IMPORTANT: The content below may cover different recommendations for different situations. Ask the visitor about THEIR situation first (e.g. severity, type, or specifics), then give the matching recommendation. Do not list all the solutions — ask what applies to them so you can recommend the right one.');
						}
						for (var c = 0; c < result.chunks.length; c++) {
							var chunk = result.chunks[c];
							parts.push('### ' + (chunk.post_title || chunk.title || '') + '\n' + (chunk.chunk_text || chunk.content || ''));
						}
						content = parts.join('\n\n');
					} else {
						content = 'No relevant content found on this page for the visitor\'s question. Answer from PAGE OVERVIEW or BUSINESS IDENTITY if possible. If none of those cover it, say you don\'t have that detail.';
					}

					self.sendMessage({
						type: 'conversation.item.create',
						item: {
							id: contextItemId,
							type: 'message',
							role: 'system',
							content: [{ type: 'input_text', text: content }]
						}
					});
					self._retrievalItemIds.push(contextItemId);
					self.sendMessage({ type: 'response.create' });
				})
				.catch(function() {
					self.searchingCount = Math.max(0, self.searchingCount - 1);
					if (self.searchingCount === 0) {
						self.callbacks.onSearchEnd && self.callbacks.onSearchEnd();
					}
					if (!self.dataChannel || self.dataChannel.readyState !== 'open') return;
					self.sendMessage({ type: 'response.create' });
				});
		}

		/**
		 * Send message via DataChannel
		 */
		sendMessage(data) {
			if (this.dataChannel && this.dataChannel.readyState === 'open') {
				this.dataChannel.send(JSON.stringify(data));
			} else {
				console.error('SiteStaffr: Cannot send message, DataChannel not open (state:', this.dataChannel?.readyState, ')');
			}
		}


		/**
		 * Handle DataChannel messages from realtime voice API
		 *
		 * With WebRTC, audio is handled automatically by the peer connection.
		 * We only receive events for session management, transcripts, and conversation flow.
		 */
		handleRealtimeMessage(data) {
			try {
				const event = JSON.parse(data);

				switch (event.type) {
					case 'session.created':
						this.sessionId = event.session.id;
						window._sitestaffrTestMode.flag(this.sessionId, this.config.ajaxUrl);
						break;

					case 'session.updated':
						// Trigger AI greeting AFTER session config is confirmed
						if (!this.greetingComplete) {
							this.triggerAIGreeting();
						} else if (this._reconnectAttempts > 0) {
							// Reconnected session — trigger resume response (no greeting)
							this.sendMessage({
								type: 'response.create',
								response: {
									output_modalities: ['audio'],
									instructions: 'SESSION RESUMED: Do NOT greet or introduce yourself. Say: "I\'m sorry, I had a brief technical issue. Could you repeat your last question?"'
								}
							});
							this.setState('speaking');
						}
						break;

					case 'input_audio_buffer.speech_started':
						this.isUserSpeaking = true;
						this.silenceChecksSent = 0;
						this.clearSilenceTimer();
						this.startUtteranceTimer();
						this.startTurnEndWatchdog();
						this.setMicrophoneMuted(false);
						this.setState('listening');
						break;

					case 'input_audio_buffer.speech_stopped':
						this.isUserSpeaking = false;
						this.stopTurnEndWatchdog();
						this.clearUtteranceTimers();
						this.setState('thinking');
						break;

					case 'conversation.item.input_audio_transcription.completed':
						// User's speech transcribed
						this.currentUserText = event.transcript;
						this.conversationTranscript.push({
							role: 'user',
							text: this.currentUserText,
							timestamp: new Date().toISOString()
						});
						// Track user item ID for context trimming
						if (event.item_id) {
							this.conversationItemIds.push(event.item_id);
						}
						// Reset recovery counter — new user speech means fresh attempt allowed.
						this._contextRecoveryAttempts = 0;
						// ⚠️ The words the provenance guard was waiting for may have just arrived.
						this.retryPendingProvenance();
						// Page_scoped always-on retrieval: search, inject context, then respond.
						if (this._pageScopedAutoRetrieval && !this.initialGreetingInProgress && event.transcript) {
							this._doPageScopedRetrieval(event.transcript);
						}
						break;

					case 'response.created':
						// Set speaking state immediately for instant UI feedback
						this.isUserSpeaking = false;
						this.stopTurnEndWatchdog();
						this.setState('speaking');
						// Mute microphone to prevent false speech detection
						this.setMicrophoneMuted(true);
						this.currentAiText = '';
						// Safety net: ensure audio element is playing (autoplay can silently fail)
						if (this.audioElement && this.audioElement.paused) {
							this.audioElement.play().catch(() => {});
						}
						break;

					case 'response.output_item.added':
						if (event.item && event.item.type === 'function_call') {
							if (event.item.name === 'search_knowledge') {
								this.searchPending = true;
							}
						} else if (event.item && event.item.id && event.item.type === 'message') {
							// Track AI message item ID for context trimming
							this.conversationItemIds.push(event.item.id);
						}
						break;

					case 'response.content_part.added':
						// Content part added
						break;

					case 'response.audio_transcript.delta':
						// AI's speech text (streaming)
						if (event.delta) {
							this.currentAiText += event.delta;
							// If we're receiving deltas, AI is speaking
							if (this.state !== 'speaking') {
								this.setState('speaking');
							}
						}
						break;

					case 'response.audio_transcript.done': {
						const cleanText = this.stripToolTokens(this.currentAiText);
						if (cleanText && cleanText.length > 0) {
							this.conversationTranscript.push({
								role: 'assistant',
								text: cleanText,
								timestamp: new Date().toISOString()
							});
						}
						if (this.initialGreetingInProgress && cleanText && cleanText.trim().length > 0) {
							this.initialGreetingInProgress = false;
						}
						// Fallback farewell detection in case end_session tool wasn't invoked
						this.checkForConversationEnd(this.currentAiText);
						if (cleanText && this.callbacks.onAgentSaid) this.callbacks.onAgentSaid(cleanText);
						break;
					}

					case 'response.output_audio_transcript.done':
						if (event.transcript) {
							const cleanText = this.stripToolTokens(event.transcript);
							if (cleanText && cleanText.length > 0) {
								this.conversationTranscript.push({
									role: 'assistant',
									text: cleanText,
									timestamp: new Date().toISOString()
								});
							}
							if (this.initialGreetingInProgress && cleanText && cleanText.trim().length > 0) {
								this.initialGreetingInProgress = false;
							}
							// Fallback farewell detection in case end_session tool wasn't invoked
							this.checkForConversationEnd(event.transcript);
							// What the agent just asked, so a form card can highlight that row.
							if (cleanText && this.callbacks.onAgentSaid) this.callbacks.onAgentSaid(cleanText);
						}
						break;

					case 'response.audio.done':
						break;

					case 'response.function_call_arguments.done':
						// Function calling: model invoked a tool
						if (event.name && event.call_id) {
							let parsedArgs = {};
							try {
								parsedArgs = JSON.parse(event.arguments || '{}');
							} catch (parseErr) {
								console.error('SiteStaffr: Failed to parse function call arguments:', parseErr);
							}
							this.handleFunctionCall(event.name, event.call_id, parsedArgs, event.item_id);
						}
						break;

					case 'response.done':
						// Usage may appear in different shapes depending on Realtime event payload.
						const usagePayload =
							(event.response && event.response.usage) ||
							event.usage ||
							(event.response && event.response.output && event.response.output[0] && event.response.output[0].usage) ||
							null;
						if (usagePayload) {
							this.accumulateRealtimeUsage(usagePayload);
						}
						// Handle failed responses (context overflow, rate limit, or transient API error)
						if (event.response && event.response.status === 'failed') {
							var errorDetail = event.response.status_details || {};
							var errorCode = (errorDetail.error && errorDetail.error.code) || '';
							var errorMessage = (errorDetail.error && errorDetail.error.message) || '';
							var self = this;
							// Recovery retries must include continuation instruction so the model
							// doesn't fall back to greeting behavior after context has been trimmed.
							var lastQuestion = this.currentUserText || '';
							var recoveryInstructions = 'You are in the MIDDLE of a conversation. Do NOT greet or re-introduce yourself.';
							if (lastQuestion) {
								recoveryInstructions += ' The visitor just asked: "' + lastQuestion.replace(/"/g, "'") + '". Answer this question.';
							} else {
								recoveryInstructions += ' Answer the visitor\'s most recent question.';
							}
							var recoveryResponse = {
								type: 'response.create',
								response: {
									output_modalities: ['audio'],
									instructions: recoveryInstructions
								}
							};

							// Rate limit: wait the suggested time and retry (no trim, no recovery escalation)
							if (errorCode === 'rate_limit_exceeded') {
								this._rateLimitRetries = (this._rateLimitRetries || 0) + 1;
								// Parse "Please try again in 3.652s" from the error message
								var waitMatch = errorMessage.match(/try again in ([\d.]+)s/);
								var waitMs = waitMatch ? Math.ceil(parseFloat(waitMatch[1]) * 1000) + 500 : 4000;
								console.warn('[Recovery] Rate limited (retry ' + this._rateLimitRetries + '), waiting ' + waitMs + 'ms');
								if (this._rateLimitRetries <= 3) {
									setTimeout(function() {
										if (self.inConversation && self.dataChannel && self.dataChannel.readyState === 'open') {
											self.sendMessage(recoveryResponse);
										}
									}, waitMs);
								} else {
									// Persistent rate limit — trim aggressively to reduce token footprint
									console.warn('[Recovery] Persistent rate limit, trimming context');
									this.trimConversationContext(4);
									this._rateLimitRetries = 0;
									setTimeout(function() {
										if (self.inConversation && self.dataChannel && self.dataChannel.readyState === 'open') {
											self.sendMessage(recoveryResponse);
										}
									}, waitMs);
								}
							} else {
								// Context overflow or other API error — escalating recovery
								this._contextRecoveryAttempts = (this._contextRecoveryAttempts || 0) + 1;
								console.error('[Recovery] Context overflow (attempt ' + this._contextRecoveryAttempts + ')',
									JSON.stringify(errorDetail));
								if (this._contextRecoveryAttempts === 1) {
									// First failure: moderate trim + delayed retry (let deletes propagate)
									this.trimConversationContext(4);
									setTimeout(function() {
										if (self.inConversation && self.dataChannel && self.dataChannel.readyState === 'open') {
											self.sendMessage(recoveryResponse);
										}
									}, 500);
								} else if (this._contextRecoveryAttempts === 2) {
									// Second failure: nuclear cleanup — delete all message + search items
									var allItems = this.conversationItemIds.concat(this.searchItemIds);
									for (var i = 0; i < allItems.length; i++) {
										this.sendMessage({ type: 'conversation.item.delete', item_id: allItems[i] });
									}
									this.conversationItemIds = [];
									this.searchItemIds = [];
									// Greeting already stripped from sessionInstructions in
									// triggerAIGreeting() — no session.update needed here.
									setTimeout(function() {
										if (self.inConversation && self.dataChannel && self.dataChannel.readyState === 'open') {
											self.sendMessage(recoveryResponse);
										}
									}, 1000);
								} else if (this._contextRecoveryAttempts >= 3) {
									// Unrecoverable via trimming — attempt session reconnect
									this.reconnectSession();
								}
							}
						} else {
							this._contextRecoveryAttempts = 0;
							this._rateLimitRetries = 0;
						}
						var spokeText = !!(event.response && event.response.status === 'completed' &&
							event.response.output && event.response.output.some(function(o) {
								return o.type === 'message' && (o.content || []).some(function(c) {
									return ((c && (c.transcript || c.text)) || '').trim().length > 0;
								});
							}));
						// The goodbye requested after begin_farewell has been spoken: hang up once
						// its audio finishes (output_audio_buffer.stopped), exactly as end_session would.
						if (this._awaitingFarewellSpeech && spokeText) {
							this._awaitingFarewellSpeech = false;
							this.endSessionCalled = true;
							this.shouldAutoHangup = true;
							this._endSessionMinDelay = Date.now() + 500;
						}
						// If the response contained function calls but no search is pending,
						// the model needs response.create to continue.
						// Skip when end_session already fired (shouldAutoHangup) to prevent duplicate goodbye.
						// Skip during initial greeting — search_knowledge handler already sent response.create.
						if (event.response && event.response.status === 'completed' &&
							this.searchingCount === 0 && !this.searchPending && !this.shouldAutoHangup &&
							!this.initialGreetingInProgress &&
							event.response.output && event.response.output.some(function(o) { return o.type === 'function_call'; })) {
							// ⚠️ Not while a save is still waiting on its transcript. Asking for the
							// reply before the function_call_output exists left the model with
							// nothing to answer, and nothing asked again once the output landed:
							// 8s of LISTENING until the silence check-in spoke (staging,
							// 2026-09-24). sendFunctionCallOutput() pays the debt instead.
							if (this._heldToolOutputs > 0) {
								this._replyOwed = true;
							} else if (this._farewellSpeechPending) {
								this._farewellSpeechPending = false;
								if (spokeText) {
									// It already said goodbye alongside begin_farewell: don't ask for a second one.
									this.endSessionCalled = true;
									this.shouldAutoHangup = true;
									this._endSessionMinDelay = Date.now() + 500;
								} else {
									// tool_choice "none": this response can only be speech, so the model
									// cannot skip the goodbye by going straight to end_session.
									this._awaitingFarewellSpeech = true;
									this.sendMessage({
										type: 'response.create',
										response: { output_modalities: ['audio'], tool_choice: 'none' }
									});
								}
							} else {
								this.sendMessage({ type: 'response.create' });
							}
						}
						// Proactive context trimming on successful responses
						if (this.conversationItemIds.length > 10) {
							this.trimConversationContext(6);
						}
						if (this.initialGreetingInProgress && (!this.currentAiText || this.currentAiText.trim().length === 0)) {
							// Safety guard for responses that finish without transcript text.
							this.initialGreetingInProgress = false;
						}
						if (this.shouldAutoHangup) {
							this.scheduleAutoHangupFallback(15000);
						}
						break;

					case 'output_audio_buffer.stopped':
						// Don't transition while a search is running
						if (this.searchingCount > 0 || this.searchPending) break;
						this.setMicrophoneMuted(false);
						if (this.inConversation && !this.shouldAutoHangup && !this.initialGreetingInProgress) {
							this.setState('listening');
						}
						if (this.shouldAutoHangup && this.inConversation) {
							// Respect minimum delay so farewell audio can play.
							var remaining = (this._endSessionMinDelay || 0) - Date.now();
							if (remaining > 0) {
								setTimeout(() => {
									if (this.shouldAutoHangup && this.inConversation) {
										this.clearAutoHangupFallback();
										this.shouldAutoHangup = false;
										this.endConversation('conversation_complete');
									}
								}, remaining);
							} else {
								this.clearAutoHangupFallback();
								this.shouldAutoHangup = false;
								this.endConversation('conversation_complete');
							}
						}
						break;

					case 'error':
						// Silently ignore item-delete failures (stale IDs after context trimming)
						if (event.error && (
							event.error.code === 'item_delete_invalid_item_id' ||
							event.error.code === 'item_truncate_invalid_item_id' ||
							// A response.create raced the server's own VAD response. That response is
							// already running and will answer, so nothing is lost; showing it to the
							// visitor as an error notice was the only harm (2026-09-24).
							event.error.code === 'conversation_already_has_active_response' ||
							// The server closed the turn itself just after the turn-end
							// watchdog committed it; the reply is already coming.
							(event.error.code === 'input_audio_buffer_commit_empty' &&
								this._now() - this._forcedTurnEndAt < 5000)
						)) {
							break;
						}
						console.error('SiteStaffr: API error:', JSON.stringify(event.error));
						this.callbacks.onError(event.error.message || 'API error');
						break;

					case 'rate_limits.updated':
						// Token usage tracking (for cost analysis)
						break;

					default:
						// These events are informational - no action needed
						// Only log truly unexpected events
						const knownInfoEvents = [
							'conversation.item.added',
							'conversation.item.done',
							'response.content_part.done',
							'response.output_item.done',
							'input_audio_buffer.committed',
							'output_audio_buffer.started',
							'response.output_audio.done'
						];
						if (!event.type.includes('delta') && !knownInfoEvents.includes(event.type)) {
						}
				}
			} catch (error) {
				console.error('SiteStaffr: Failed to parse Realtime message:', error);
			}
		}

		/**
		 * Fallback: check if AI response contains farewell phrases.
		 * Covers cases where the model fails to invoke end_session tool.
		 */
		checkForConversationEnd(text) {
			// ⚠️ A turn that ends on a question is waiting for an answer, whatever phrase
			// it contains. 2026-09-26: "The team will be in touch soon. Is there anything
			// else I can help with?" matched 'be in touch' and hung up on the visitor.
			if (/\?\s*$/.test(String(text || '').trim())) return;
			const lowerText = text.toLowerCase();
			const endPortion = lowerText.slice(-60);
			// ⚠️ A real goodbye word gets a wider window than a soft phrase. 2026-09-26: the
			// model skipped begin_farewell and said "Thank you, have a great day! If you need
			// anything else, I'm here to help." The goodbye sat just outside the last 60
			// characters and the session kept listening. Soft phrases ('be in touch', 'feel
			// free to reach out') open a close as often as they end one, so they stay at 60.
			const goodbyePortion = lowerText.slice(-120);
			const goodbyeWords = /\b(have an? (great|good|nice|wonderful|excellent|lovely) day|goodbye|bye bye|bye for now|take care(?! of)|talk to you later)\b/;

			if (goodbyeWords.test(goodbyePortion)) {
				this.shouldAutoHangup = true;
				if (this.config.persona === 'onboarding') {
					this.endSessionCalled = true;
				}
				return;
			}

			for (const phrase of this.endPhrases) {
				if (endPortion.includes(phrase)) {
					this.shouldAutoHangup = true;
					if (this.config.persona === 'onboarding') {
						this.endSessionCalled = true;
					}
					return;
				}
			}
		}

		/**
		 * Strip internal tool-call tokens that the realtime model occasionally
		 * emits as literal spoken/transcript text instead of invoking silently
		 * (e.g. a farewell that ends "...have a great day! end_session").
		 *
		 * Deterministic plugin-side guard so saved transcripts — magic-link
		 * viewer, admin call detail, report-issue email — never display the raw
		 * token even when prompt hardening fails to suppress it. The token names
		 * are not natural language, so removing them is always safe.
		 */
		stripToolTokens(text) {
			if (typeof text !== 'string' || !text) {
				return text;
			}
			// Optional trailing call parens cover "end_session()" style emissions.
			const toolTokens = /\b(?:end_session|update_contact_field|decline_contact_field|search_knowledge|begin_contact_collection|begin_answering|begin_farewell)\b\s*(?:\([^)]*\))?/gi;
			return text
				.replace(toolTokens, '')
				.replace(/\s+([.,!?;:])/g, '$1')
				.replace(/\s{2,}/g, ' ')
				.trim();
		}

		/**
		 * Handle a function call from the Realtime API.
		 *
		 * Two tools are supported:
		 * - update_contact_field: Updates contactMemory with captured visitor info
		 * - end_session: Signals the AI wants to end the conversation
		 */
		/**
		 * Values that are never a real capture, judged without the transcript.
		 *
		 * ⚠️ Ported from the middleware's `isPlaceholderValue` (collection-fast-path.js), which
		 * VOICE never reaches — realtime turns run browser↔OpenAI directly. Two of the
		 * middleware's own incidents came through this exact gap: a model that invented the
		 * contact record "Visitor / 123-456-7890 / visitor@example.com" on collection entry
		 * (2026-07-14), and one that saved the acceptance phrase "Ok pleas" as the visitor's
		 * NAME and then closed with "Got it, Ok pleas!" (Loria, 2026-07-31).
		 *
		 * These cannot cost a real lead: nobody is called "n/a", and a number of ten identical
		 * digits is not a phone number. That is why NAME is guarded here rather than by
		 * transcript provenance — a spoken name is transcribed too variably for a substring
		 * test, and a strict check there would refuse real people.
		 *
		 * @param {string} field Contact field key.
		 * @param {string} value Candidate value.
		 * @return {boolean} True when the value is a placeholder rather than a capture.
		 */
		isPlaceholderValue(field, value) {
			var v = String(value == null ? '' : value).trim();
			if (!v) return false;

			if (field === 'name') {
				if (/^(visitor|guest|unknown( visitor)?|anonymous|client|customer|user|test( user)?|n\/?a|none|no name|not provided.*|name not provided.*|placeholder)$/i.test(v)) {
					return true;
				}
				// Every word is agreement/politeness vocabulary. A value carrying any token
				// outside the set — "Ana Please" — is a real name and is left alone.
				var AGREEMENT = ['ok','okay','okey','oke','k','kk','yes','yeah','yea','yep','yup',
					'yess','ya','sure','fine','alright','allright','absolutely','certainly',
					'definitely','definately','of','course','sounds','good','great','perfect',
					'cool','awesome','that','works','why','not','go','ahead','lets','do','it',
					'no','nope','nah','please','pleas','plase','plese','plz','pls','plse',
					'thanks','thank','thankyou','thx','ty','tks','you','hi','hello','hey',
					'hiya','sir','maam'];
				var tokens = v.toLowerCase().replace(/[^a-z\s]/g, ' ').split(/\s+/).filter(Boolean);
				return tokens.length > 0 && tokens.length <= 4
					&& tokens.every(function (tok) { return AGREEMENT.indexOf(tok) !== -1; });
			}

			if (field === 'phone') {
				var digits = v.replace(/\D/g, '');
				return digits === '1234567890' || digits === '0123456789' || /^(\d){9}$/.test(digits);
			}

			return false;
		}

		/**
		 * Give ASR a moment to deliver the words before calling a value unstated.
		 *
		 * ⚠️ Transcription runs on a SEPARATE model and its events are not ordered against
		 * response events, so for a spelled-out address the tool call routinely arrives before
		 * the words do. Refusing on the first look would throw away real emails — the single most
		 * likely way this guard could cost a lead.
		 *
		 * Polls rather than hooking the transcription event, because the value can be settled by
		 * any of several events and a poll cannot miss one that fired early. Short by design: this
		 * delays the function-call response and the model is waiting on it.
		 *
		 * @param {string} field Contact field key.
		 * @param {string} value Value awaiting provenance.
		 * @param {number} [timeoutMs] How long to wait.
		 * @return {Promise<boolean>} True once the visitor is shown to have said it.
		 */
		/**
		 * The visitor's own punctuation, for a value whose LETTERS already match theirs.
		 *
		 * ⚠️ Mario, 2026-09-16, and he is right: "when someone speaks, they don't spell
		 * thinking that they're using hyphens. The AI should NEVER hallucinate hyphens or
		 * dots or anything that the user didn't explicitly say."
		 *
		 * A person spelling "T-E-K" is saying three letters. The hyphens come from ASR, or
		 * from the model writing out what it heard — never from the visitor. So punctuation
		 * in a captured value needs POSITIVE evidence, and the strongest evidence available
		 * is the visitor's own rendering of the same string.
		 *
		 * When the alphanumeric content is identical and only the separators differ, theirs
		 * wins. That is not a guess between two candidate values — it is the same value,
		 * punctuated the way the person who owns it punctuated it. It fixes an invented
		 * hyphen and an invented dot with one rule, where a per-character heuristic needs a
		 * separate detector for each and inverts when one of them misfires.
		 *
		 * @param {string} field Contact field key.
		 * @param {string} value The value the model sent.
		 * @return {string} The visitor's rendering, or '' when there is nothing better.
		 */
		visitorPunctuationFor(field, value) {
			if (field !== 'email') return '';
			var candidate = this.emailCandidateFromTranscript();
			if (!candidate) return '';

			var bare = function (s) { return String(s).toLowerCase().replace(/[^a-z0-9]/g, ''); };
			if (bare(candidate) !== bare(value)) return '';
			return candidate === String(value).toLowerCase() ? '' : candidate;
		}

		/**
		 * Did the visitor ask for this separator character — as opposed to complaining about it?
		 *
		 * ⚠️ A bare /\b(dash|hyphen)\b/ cannot tell "no hyphen" from "hyphen", and on
		 * 2026-09-16 that ran a four-minute loop. The visitor spelled his domain
		 * "T-E-K-Support.net" — hyphens as SPELLING separators — the model stored
		 * `tek-support.invalid`, and he objected: "no hyphen", "you added a hyphen again", "I
		 * never said dot". Every objection made the detector MORE certain he had asked for
		 * one, so the stripper preserved the hyphen, so the next correction re-added it. He
		 * said "this is terrible, you're doing a really bad job" and he was right.
		 *
		 * A negated mention is evidence AGAINST the character, so it is removed before the
		 * plain mention is looked for.
		 *
		 * @param {string} word 'dash|hyphen' style alternation.
		 * @param {string} text The visitor's words.
		 * @return {boolean} True only when they asked FOR the character.
		 */
		visitorAskedForSeparator(word, text) {
			var cleaned = String(text || '');

			// Outright negation: "no hyphen", "without a dash", "I never said dot".
			cleaned = cleaned.replace(new RegExp(
				'\\b(no|not|never|without|remove|removed|drop|delete|take\\s+out|minus|isn\'?t|wasn\'?t|don\'?t|didn\'?t)\\b[^.!?]{0,24}?\\b(?:' + word + ')\\b',
				'gi'
			), ' ');

			// ⚠️ And COMPLAINT, which is not negation and cost four minutes on its own:
			// "You added a hyphen again." Scoped to the agent as the subject, so a visitor
			// who genuinely wants one ("please add a hyphen") is untouched — and one who
			// wants one normally spells it anyway ("tek dash support").
			cleaned = cleaned.replace(new RegExp(
				'\\b(you|u|why)\\b[^.!?]{0,20}?\\b(add|added|adding|adds|put|puts|putting|insert|inserted|inserting|stuck)\\b[^.!?]{0,24}?\\b(?:' + word + ')\\b',
				'gi'
			), ' ');

			return new RegExp('\\b(?:' + word + ')\\b', 'i').test(cleaned);
		}

		/**
		 * Is this field an address the visitor SPEAKS but that must be STORED as a URL?
		 *
		 * Read off the declared descriptor, never guessed from the key, so a form collecting
		 * `portfolio` or `linkedin` with the website type is covered and one collecting
		 * `notes` is not.
		 *
		 * @param {string} field Contact field key.
		 * @return {boolean}
		 */
		isUrlField(field) {
			var declared = (this.config.contactFields || []).filter(function (f) {
				return f && f.key === field;
			})[0];
			if (!declared) return false;
			return declared.format === 'url' || declared.validate === 'url' || declared.type === 'website';
		}

		/**
		 * "No", "nothing", "that's all": a reply that means there is nothing to add. Mirrors
		 * isNothingToAdd() in the middleware (prompt-sections/form-field-rules.js).
		 */
		isNothingToAdd(value) {
			return /^(no|nope|nah|none|nothing( else)?|not really|nope,? that'?s (all|it)|no,? (nothing|that'?s (all|it))|that'?s (all|it)|all good|i'?m good|n\/a)[.!\s]*$/i
				.test(String(value || '').trim());
		}

		/**
		 * The value a Choice or Number question may store, or '' when it may not store this one.
		 * Mirrors normalizeFieldValue() in the middleware (prompt-sections/form-field-rules.js),
		 * which guards text chat; this guards voice, where the save never reaches the server.
		 *
		 * Returns null for any other type: not this check's business.
		 */
		normalizeTypedValue(field, value) {
			var declared = (this.config.contactFields || []).filter(function (f) {
				return f && f.key === field;
			})[0];
			if (!declared || typeof value !== 'string' || !value.trim()) return null;
			var said = value.trim().toLowerCase();

			if (declared.type === 'choice') {
				var options = (Array.isArray(declared.options) ? declared.options : []).filter(function (o) {
					return typeof o === 'string' && o.trim();
				});
				if (!options.length) return null;
				for (var i = 0; i < options.length; i++) {
					if (options[i].trim().toLowerCase() === said) return options[i].trim();
				}
				var named = options.filter(function (o) {
					var esc = o.trim().toLowerCase().replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
					return new RegExp('\\b' + esc + '\\b').test(said);
				});
				return named.length === 1 ? named[0].trim() : '';
			}

			if (declared.type === 'number') {
				var digits = /(\d[\d,]*(?:\.\d+)?)/.exec(value);
				if (digits) return digits[1].replace(/,/g, '');
				var words = { zero: 0, one: 1, two: 2, three: 3, four: 4, five: 5, six: 6, seven: 7, eight: 8, nine: 9, ten: 10,
					eleven: 11, twelve: 12, thirteen: 13, fourteen: 14, fifteen: 15, sixteen: 16, seventeen: 17,
					eighteen: 18, nineteen: 19, twenty: 20, thirty: 30, forty: 40, fifty: 50, hundred: 100 };
				var hit = said.split(/[^a-z]+/).filter(function (w) { return words.hasOwnProperty(w); })[0];
				return hit ? String(words[hit]) : '';
			}

			return null;
		}

		/**
		 * The address the VISITOR said, pulled back out of their own words.
		 *
		 * Only ever used to TELL THE MODEL what was heard — never written to the record
		 * behind its back. A string comparison can decide that a value is disputed; it
		 * cannot decide what the value should be, and the visitor is the one who settles
		 * that. So this names a candidate and the model has to send it.
		 *
		 * Reads the spoken form too ("mario at tech support dot invalid"), because that is what
		 * the transcript usually holds — the same normalisation the guard itself compares
		 * against, so a candidate found here is one the guard will accept.
		 *
		 * @return {string} An email the visitor said, or '' when there is no clear single one.
		 */
		emailCandidateFromTranscript() {
			var turns = (this.conversationTranscript || [])
				.filter(function (t) { return t && t.role === 'user' && t.text; });
			if (!turns.length) return '';

			// ⚠️ Keeps WORD BOUNDARIES, unlike normalizeSpokenVariants(), which strips every
			// space so it can compare a whole utterance against a known value. Stripping
			// spaces here glued the surrounding sentence onto the address: "my email is
			// mario at tech support dot invalid" came back as "myemailismario@techsupport.invalid".
			// Matching needs no boundaries; EXTRACTING does.
			for (var i = turns.length - 1; i >= 0; i--) {
				var spoken = String(turns[i].text).toLowerCase()
					.replace(/\s+at\s+/g, '@')
					.replace(/\s+dot\s+/g, '.')
					.replace(/\s+(dash|hyphen)\s+/g, '-')
					.replace(/\s+underscore\s+/g, '_');

				var tokens = spoken.split(/\s+/).filter(Boolean);
				var found = [];

				for (var t = 0; t < tokens.length; t++) {
					var at = tokens[t].indexOf('@');
					if (at <= 0) continue;

					var local = tokens[t].slice(0, at).replace(/[^a-z0-9._%+-]/g, '');
					var domain = tokens[t].slice(at + 1);

					// A domain spoken as several words arrives as several tokens
					// ("tech support dot invalid" -> "@tech" + "support.net"). Absorb the next few
					// while the domain has no TLD yet — capped, so a sentence carrying on after
					// the address cannot be swallowed whole.
					var u = t + 1;
					var absorbed = 0;
					while (!/\.[a-z]{2,}$/.test(domain) && u < tokens.length && absorbed < 3
						&& /^[a-z0-9.\-]+$/.test(tokens[u])) {
						domain += tokens[u];
						u++;
						absorbed++;
					}
					t = u - 1;

					domain = domain.replace(/[^a-z0-9.\-]/g, '').replace(/\.+$/, '');
					if (local && /^[a-z0-9\-]+(\.[a-z0-9\-]+)*\.[a-z]{2,}$/.test(domain)) {
						var addr = local + '@' + domain;
						if (found.indexOf(addr) === -1) found.push(addr);
					}
				}

				// The most recent turn carrying an address wins — a visitor correcting one says
				// the new address last. Ambiguity inside that turn is not actionable: picking
				// one of two would be the same guess this whole guard exists to refuse.
				if (found.length) return found.length === 1 ? found[0] : '';
			}

			return '';
		}

		/**
		 * Re-check values the provenance guard refused, now that more speech has arrived.
		 *
		 * Called from the transcription-completed event — the moment new evidence exists.
		 * A value only clears if the visitor is NOW shown to have said it, so this rescues
		 * a real capture that lost a race and cannot admit one that was invented.
		 *
		 * Saves and paints exactly as the normal path does, and refreshes VISITOR CONTEXT
		 * so the model stops believing the field is missing — without that it would ask for
		 * the email again, which is the loop this is supposed to end.
		 */
		retryPendingProvenance() {
			var pending = this._pendingProvenance;
			if (!pending) return;

			for (var field in pending) {
				if (!Object.prototype.hasOwnProperty.call(pending, field)) continue;
				var value = pending[field];
				if (!this.isValueVisitorStated(field, value)) continue;

				delete pending[field];
				// A value the visitor has since corrected wins over the late arrival: only
				// fill a field that is still empty.
				if (typeof this.contactMemory[field] === 'string' && this.contactMemory[field]) continue;

				console.warn('[SiteStaffr capture] ' + JSON.stringify({
					field: field, value: value, outcome: 'rescued-late-transcript',
				}));
				this.contactMemory[field] = value;
				this._provenanceRejections = 0;
				this.callbacks.onFieldUpdate(field, value);
				if (this.sessionModes) {
					this.refreshVisitorContext();
				}
			}
		}

		waitForVisitorTranscript(field, value, timeoutMs) {
			var self = this;
			var deadline = Date.now() + (timeoutMs || 1500);
			return new Promise(function (resolve) {
				(function poll() {
					if (self.isValueVisitorStated(field, value)) return resolve(true);
					if (Date.now() >= deadline) return resolve(false);
					setTimeout(poll, 100);
				})();
			});
		}

		/**
		 * Normalise a stretch of visitor speech into the shapes an address or a number can be
		 * compared against.
		 *
		 * A spoken address is not the string it becomes. "mario at mariollc dot com" is what the
		 * transcript holds, and people spell the local part out — which ASR renders as
		 * "m a r i o", "M-A-R-I-O", "M. A. R. I. O." or "m, a, r, i, o" depending on the day.
		 * Every one of those has to reach the same place as the stored value.
		 *
		 * ⚠️ Digit words are mapped in ONE variant only. "four seasons dental" is a real domain
		 * and rewriting it to "4seasonsdental" would refuse a genuine capture, so the digit map
		 * is offered alongside the untouched text rather than replacing it.
		 *
		 * @param {string} text Raw visitor speech.
		 * @return {string[]} Variants to test a value against.
		 */
		normalizeSpokenVariants(text) {
			var base = String(text || '').toLowerCase()
				.replace(/\s+at\s+/g, '@')
				.replace(/\s+dot\s+/g, '.')
				.replace(/\s+plus\s+/g, '+')
				.replace(/\s+underscore\s+/g, '_')
				.replace(/\s+(dash|hyphen)\s+/g, '-');

			var digitWords = {
				zero: '0', oh: '0', one: '1', two: '2', three: '3', four: '4',
				five: '5', six: '6', seven: '7', eight: '8', nine: '9'
			};
			var digitMapped = base.replace(
				/\b(zero|oh|one|two|three|four|five|six|seven|eight|nine)\b/g,
				function (w) { return digitWords[w]; }
			);

			var out = [];
			[base, digitMapped].forEach(function (v) {
				// Whitespace only — keeps a domain's own punctuation intact.
				out.push(v.replace(/\s+/g, ''));
				// Plus the separators ASR uses when spelling letters out. Dots go too, so the
				// value is compared in its dotless form as well (see emailVariants).
				out.push(v.replace(/[\s.,\-]/g, ''));
			});
			return out;
		}

		/**
		 * Rewrite each word the visitor spelled out to the letters they gave for it.
		 *
		 * ⚠️ Staging, 2026-09-24: "Tech support, but it's spelled T-E-K", then an email the
		 * transcription model rendered `name@techsupport.example`. The realtime model heard the same
		 * sound, applied the spelling, and saved `name@teksupport.example` — the visitor's real
		 * address — and provenance refused it, because the transcript can only hold ASR's guess
		 * at a homophone. The visitor's own spelling is the one piece of evidence that settles it.
		 *
		 * Deliberately narrow, because this widens what the guard accepts:
		 *  - A spelling only replaces a word said IN THE SAME TURN that starts with the same
		 *    letter and is within two edits of it ("tech" -> "tek"), so it can only correct a
		 *    mishearing, never introduce a word the visitor did not say.
		 *  - The replacement applies only where the word STARTS a token ("techsupport", "tech
		 *    support"), not inside one ("medtech"), since the spelling was about that word.
		 *  - Runs separated only by spaces need three letters, because "a" and "I" are words.
		 *
		 * @param {Array<{text:string}>} turns Visitor turns.
		 * @param {string} joined The turns' text joined with spaces.
		 * @return {string} The joined text, lowercased, with each spelled word rewritten.
		 */
		applyVisitorSpellings(turns, joined) {
			return this.respellText(String(joined || '').toLowerCase(), this.visitorSpellings(turns));
		}

		/**
		 * The words the visitor spelled out, as letter strings, oldest first.
		 *
		 * ⚠️ The LATEST spelling of a sound wins. A visitor who spells T-E-K and later T-E-C-H is
		 * correcting the first, and an earlier spelling must never override that, or the widget
		 * fights the visitor. Spellings are compared by soundKey(), so a re-spelling replaces the
		 * one it re-spells.
		 *
		 * @param {Array<{text:string}>} turns Visitor turns.
		 * @return {string[]}
		 */
		visitorSpellings(turns) {
			var self = this;
			var spelled = [];
			(turns || []).forEach(function (t) {
				var text = String(t && t.text || '').toLowerCase();
				var runs = text.match(/\b[a-z](?:(?:\s*[-.,]\s*|\s+)[a-z]\b)+\.?/g) || [];
				runs.forEach(function (run) {
					var letters = run.replace(/[^a-z]/g, '');
					// Three letters minimum: two is too little to identify a sound, and "a" and
					// "I" are words, so short space-separated runs are mostly ordinary speech.
					if (letters.length < 3) return;
					var key = self.soundKey(letters);
					spelled = spelled.filter(function (l) { return self.soundKey(l) !== key; });
					spelled.push(letters);
				});
			});
			return spelled;
		}

		/**
		 * A rough sound key: same key, same-sounding word ("tech" and "tek" are both "tk").
		 *
		 * Deliberately small. It folds the spellings that sound alike in English (ch/ck/c/q -> k,
		 * ph -> f) and drops vowels after the first letter. It is only ever used together with an
		 * edit-distance cap and a spelling the visitor actually gave, never on its own.
		 *
		 * @param {string} word
		 * @return {string}
		 */
		soundKey(word) {
			var w = String(word || '').toLowerCase().replace(/[^a-z]/g, '')
				.replace(/ph/g, 'f').replace(/ck/g, 'k').replace(/ch/g, 'k').replace(/q/g, 'k')
				.replace(/c(?=[aou]|$)/g, 'k').replace(/x/g, 'ks').replace(/z/g, 's');
			if (!w) return '';
			var rest = w.slice(1).replace(/[aeiouhwy]/g, '');
			return (w.charAt(0) + rest).replace(/(.)\1+/g, '$1');
		}

		/**
		 * Rewrite, in `text`, each word that SOUNDS like a spelling the visitor gave to their letters.
		 *
		 * ⚠️ By sound, not by the turn it was said in. Staging 2026-09-24 6:54pm: the spelled turn
		 * was transcribed correctly ("Tek support and it's spelled T-E-K") and the next turn as
		 * "Tech and Support", so matching within one turn found nothing to fix and "Tech Support"
		 * was saved. A spelling is about a sound, and reaches that sound wherever it is.
		 *
		 * Narrow on purpose, because it rewrites what is saved:
		 *  - only a word at the START of a token ("tech support", "techsupport.net", "@techsupport"),
		 *    never inside one ("medtech");
		 *  - the longest leading run of letters with the same sound key, within two edits of the
		 *    spelling ("tech" in "techsupport", not "tec");
		 *  - only spellings of three letters or more;
		 *  - the first letter's case follows the text (Tech -> Tek, TECH -> TEK).
		 *
		 * @param {string} text
		 * @param {string[]} spelled From visitorSpellings().
		 * @return {string}
		 */
		respellText(text, spelled) {
			var self = this;
			var editDistance = function (a, b) {
				var prev = [];
				for (var j = 0; j <= b.length; j++) prev[j] = j;
				for (var i = 1; i <= a.length; i++) {
					var cur = [i];
					for (var k = 1; k <= b.length; k++) {
						cur[k] = Math.min(prev[k] + 1, cur[k - 1] + 1,
							prev[k - 1] + (a.charAt(i - 1) === b.charAt(k - 1) ? 0 : 1));
					}
					prev = cur;
				}
				return prev[b.length];
			};
			var out = String(text || '');
			(spelled || []).forEach(function (letters) {
				var key = self.soundKey(letters);
				out = out.replace(/(^|[^a-zA-Z0-9])([a-zA-Z]+)/g, function (all, pre, word) {
					var lower = word.toLowerCase();
					var best = 0;
					for (var n = Math.min(lower.length, letters.length + 2); n >= Math.max(2, letters.length - 1); n--) {
						var head = lower.slice(0, n);
						if (self.soundKey(head) === key && editDistance(head, letters) <= 2) { best = n; break; }
					}
					if (!best) return all;
					var head = word.slice(0, best);
					if (head.toLowerCase() === letters) return all;
					var to = letters;
					if (head === head.toUpperCase() && head.length > 1) {
						to = to.toUpperCase();
					} else if (head.charAt(0) === head.charAt(0).toUpperCase()) {
						to = to.charAt(0).toUpperCase() + to.slice(1);
					}
					return pre + to + word.slice(best);
				});
			});
			return out;
		}

		/**
		 * Apply the visitor's spellings to a value the model is saving.
		 *
		 * ⚠️ STATE, not wording. Staging 2026-09-24 6:28pm, gpt-realtime-2.1-mini: "Tech Support,
		 * it's spelled T-E-K" was saved as "Tech Support", and the website kept the transcript's
		 * spelling through "spelled the same way as the business name". The prompt carried both
		 * the spelled-word rule and the voice carry-over rule; the model followed neither on
		 * audio. Only name-like and address fields (isSpellableField).
		 *
		 * @param {string} value The value the model sent.
		 * @return {string} The value with the visitor's spellings applied.
		 */
		respellWithVisitorSpellings(value) {
			var turns = (this.conversationTranscript || []).filter(function (t) {
				return t && t.role === 'user' && t.text;
			});
			return this.respellText(String(value), this.visitorSpellings(turns));
		}

		/**
		 * Fields whose value is a name or an address the visitor may spell out. Free text is
		 * excluded: "tech issues" in a description is not the business name.
		 *
		 * @param {string} field Contact field key.
		 * @return {boolean}
		 */
		isProperNameField(field) {
			if (field === 'name' || field === 'business_name') return true;
			var declared = (this.config.contactFields || []).filter(function (f) {
				return f && f.key === field;
			})[0];
			return !!declared && (declared.type === 'name' || declared.type === 'business_name');
		}

		/**
		 * A name or business name the model sent with no capital at all, as a proper name.
		 *
		 * ⚠️ Mario's 1.59.1 retest, 2026-10-13: "Tech support, it's spelled T-E-K" was saved as
		 * "tek support", and in harness calls as "teksupport": the model wrote the letters the way
		 * they were spelled. Mario's rule: a business name is saved capitalized ("Tek Support")
		 * unless the visitor says otherwise. Any capital the model chose is kept ("TEK Support"),
		 * so this only ever fixes an all-lower-case value. The spacing comes from the visitor's
		 * own words when they say the same letters ("tek" + "support"), and small joining words
		 * after the first stay lower case ("Maria de la Cruz").
		 *
		 * @param {string} value
		 * @return {string}
		 */
		properNameCase(value) {
			var text = String(value || '').trim();
			if (!text || /[A-Z]/.test(text) || !/[a-z]/.test(text)) return value;

			var turns = (this.conversationTranscript || []).filter(function (t) {
				return t && t.role === 'user' && t.text;
			});
			var said = turns.map(function (t) { return String(t.text); }).join(' ');
			if (/\b(lower ?case|small letters|no capitals?|all lower)\b/i.test(said)) return value;

			// The visitor's own spacing, when the value is their words run together.
			if (!/\s/.test(text)) {
				var words = this.applyVisitorSpellings(turns, said).split(/[^a-z0-9'&-]+/).filter(Boolean);
				for (var i = 0; i < words.length; i++) {
					var joined = '';
					for (var j = i; j < words.length && j < i + 5; j++) {
						joined += words[j];
						if (j > i && joined === text) {
							text = words.slice(i, j + 1).join(' ');
							break;
						}
						if (joined.length >= text.length) break;
					}
					if (/\s/.test(text)) break;
				}
			}

			var small = { a: 1, an: 1, and: 1, at: 1, da: 1, de: 1, del: 1, di: 1, du: 1, e: 1, la: 1, las: 1, le: 1, los: 1, of: 1, the: 1, van: 1, von: 1, y: 1 };
			return text.split(/(\s+)/).map(function (part, idx) {
				if (/^\s+$/.test(part) || !part) return part;
				if (idx > 0 && small[part]) return part;
				return part.charAt(0).toUpperCase() + part.slice(1);
			}).join('');
		}

		isSpellableField(field) {
			if (field === 'name' || field === 'business_name' || field === 'email') return true;
			if (this.isUrlField(field)) return true;
			var declared = (this.config.contactFields || []).filter(function (f) {
				return f && f.key === field;
			})[0];
			return !!declared && ['name', 'business_name', 'email', 'website'].indexOf(declared.type) !== -1;
		}

		/**
		 * Did the VISITOR actually say this value?
		 *
		 * Guards the two fields where a fabricated value is a lie told to the business owner and
		 * a dead end for the lead: `email` and `phone`. Deliberately NOT applied to names or
		 * free text — those are paraphrased constantly ("Mario LLC" -> "Mario, LLC"), and
		 * trading a fabricated-lead bug for a lost-lead bug is not a fix.
		 *
		 * Unjudgeable means allowed. An empty transcript is "cannot judge YET", not "the visitor
		 * said nothing" — transcription lags the tool call, which is why the caller waits for it
		 * before refusing.
		 *
		 * @param {string} field Contact field key.
		 * @param {string} value The value the model wants to store.
		 * @return {boolean} True when the value is traceable to the visitor, or not judgeable.
		 */
		isValueVisitorStated(field, value) {
			// Judged without the transcript, and applies to NAME too — the one field the
			// transcript cannot police without refusing real people.
			if (this.isPlaceholderValue(field, value)) return false;

			if (field !== 'email' && field !== 'phone') return true;

			// ⚠️ Refused with no reference to the transcript at all. Nobody has a real address
			// at these domains, so one can only have come from the model — and this alone
			// stops the 2026-09-16 incident value. Ported from the middleware's
			// PLACEHOLDER_EMAIL_DOMAIN_RE (collection-fast-path.js).
			if (field === 'email' && /@(example\.(com|org|net)|test\.com|domain\.com|email\.com)$/i.test(String(value))) {
				return false;
			}

			var turns = (this.conversationTranscript || []).filter(function (t) {
				return t && t.role === 'user' && t.text;
			});
			if (!turns.length) return true;

			if (field === 'phone') {
				var wanted = String(value).replace(/\D/g, '');
				if (wanted.length < 10) return true; // the format guard owns short values
				wanted = wanted.slice(-10); // last ten, so a country code cannot hide a match

				// ⚠️ Per turn, plus ADJACENT PAIRS. Pooling every digit in the conversation let
				// a year, a floor area and a zip code concatenate into a "match" for a number
				// nobody said; matching a single turn alone would refuse a number read slowly
				// enough for ASR to split it.
				for (var i = 0; i < turns.length; i++) {
					var window = turns[i].text + ' ' + (i + 1 < turns.length ? turns[i + 1].text : '');
					var variants = this.normalizeSpokenVariants(window);
					for (var v = 0; v < variants.length; v++) {
						if (variants[v].replace(/\D/g, '').indexOf(wanted) !== -1) return true;
					}
				}
				return false;
			}

			var parts = String(value).toLowerCase().split('@');
			if (parts.length !== 2) return true; // malformed; the format guard owns it
			var local = parts[0];
			var domain = parts[1];
			if (!local || !domain) return true;

			// ⚠️ CONTIGUOUS, not two independent substring tests. Independent tests let the
			// model build an address out of nouns the visitor happened to say — "I'm Mario" +
			// "I work at Acme" -> mario@acme.com — which is a likelier confabulation than
			// inventing a domain. Contiguity also fixes the inversion the middleware documented
			// (contact-field-recovery.js:42-51), where a TRUNCATED value passed provenance while
			// the correct multi-word-domain value failed: "mike at north star clinic dot
			// example" normalises to mike@northstarclinic.example, which contains the correct
			// value as one run and does not contain mike@north.example at all.
			// The value is compared in three shapes: as written, without dots, and without dots
			// or hyphens. The last one matters because ASR sprays hyphens into a spelled-out
			// address — and because the stripper below is what corrects those, which it only
			// gets to do if the value survives this guard first.
			var whole = local + '@' + domain;
			var targets = [ whole, whole.replace(/\./g, ''), whole.replace(/[.\-]/g, '') ];
			var joined = turns.map(function (t) { return String(t.text); }).join(' ');
			var said = this.normalizeSpokenVariants(joined);
			// Plus the same speech with each word the visitor SPELLED rewritten to their letters.
			// See applyVisitorSpellings(): "tek" and "tech" are one sound, so the transcript can
			// only ever hold the one ASR guessed, and the visitor's spelling is the tiebreaker.
			var respelled = this.applyVisitorSpellings(turns, joined);
			if (respelled !== joined.toLowerCase()) {
				said = said.concat(this.normalizeSpokenVariants(respelled));
			}
			for (var s = 0; s < said.length; s++) {
				for (var g = 0; g < targets.length; g++) {
					if (targets[g] && said[s].indexOf(targets[g]) !== -1) return true;
				}
			}
			return false;
		}

		async handleFunctionCall(name, callId, args, itemId) {
			switch (name) {
				case 'update_contact_field': {
					const field = args.field;
					const value = args.value;
					// ⚠️ Capture diagnostics — one line per attempt, naming the branch that
					// decided it. Every refusal on this path is invisible to the server:
					// realtime runs browser↔OpenAI directly, so a dropped field surfaces only
					// as a gap in the recap, and THREE separate hypotheses about why the email
					// kept vanishing were wrong before this existed. Read them in DevTools.
					this._captureLog = this._captureLog || [];
					const logCapture = (outcome, detail) => {
						const entry = {
							field: field, value: value, outcome: outcome, detail: detail || '',
							userTurns: (this.conversationTranscript || []).filter((t) => t && t.role === 'user').length,
						};
						this._captureLog.push(entry);
						console.warn('[SiteStaffr capture] ' + JSON.stringify(entry));
					};
					if (field && value && !this.contactMemory.hasOwnProperty(field)) {
						// Silently dropped today: an undeclared key writes nothing and still
						// reports success. Worth seeing before it is worth fixing.
						logCapture('dropped-unknown-key', Object.keys(this.contactMemory).join('|'));
					}
					if (field && value && this.contactMemory.hasOwnProperty(field)) {
						var stringValue = String(value);

						if (field === 'reason' && this.isNotAReason(stringValue)) {
							this.sendFunctionCallOutput(callId, {
								success: false,
								message: 'Not saved. The reason is what the visitor wants help with, in their words'
									+ ' (for example "check engine light inspection"), never a contact detail. Save that'
									+ ' silently, and never ask the visitor for it.'
							});
							break;
						}

						// The visitor's own spelling beats the model's hearing (see
						// respellWithVisitorSpellings). Before every other check, so format,
						// provenance and the no-op guard all judge the value that will be stored.
						var respelled = '';
						if (this.isSpellableField(field)) {
							var withSpelling = this.respellWithVisitorSpellings(stringValue);
							if (withSpelling !== stringValue) {
								logCapture('respelled-to-visitor', withSpelling);
								respelled = withSpelling;
								stringValue = withSpelling;
							}
						}

						// A name is a proper name. See properNameCase().
						if (this.isProperNameField(field)) {
							var proper = this.properNameCase(stringValue);
							if (proper !== stringValue) {
								logCapture('proper-name-case', proper);
								stringValue = proper;
							}
						}

						// Phone validation: US numbers must be exactly 10 digits.
						// International numbers with + prefix accepted as-is.
						if (field === 'phone') {
							var hasCountryCode = stringValue.trim().charAt(0) === '+';
							var phoneDigits = stringValue.replace(/\D/g, '');
							var isValidUS = phoneDigits.length === 10 || (phoneDigits.length === 11 && phoneDigits.charAt(0) === '1');
							if (!hasCountryCode && !isValidUS) {
								this.sendFunctionCallOutput(callId, {
									success: false,
									message: 'Only ' + phoneDigits.length + ' digits received. US phone numbers need exactly 10 digits — tell the visitor how many digits you got and ask for the complete number.'
								});
								break;
							}
							if (!hasCountryCode && isValidUS) {
								var d = phoneDigits.length === 11 ? phoneDigits.substring(1) : phoneDigits;
								stringValue = d.substring(0, 3) + '-' + d.substring(3, 6) + '-' + d.substring(6);
							}
						}

						// Email validation, for the same reason the phone guard above
						// exists. The realtime model is a mini model and treats the
						// prompt's "must have user@domain.tld" as advice — the very
						// next prompt line says "if visitor insists, accept". On
						// 2026-08-14 it saved a spoken-form string carrying no @ at
						// all, and that string reached the team as the visitor's
						// email address. A rule the model may decline to follow is
						// not a guard; this is.
						if (field === 'email') {
							stringValue = stringValue.trim();
							if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(stringValue)) {
								this._emailRejections = (this._emailRejections || 0) + 1;

								// Bounded deliberately. Badgering is what produced the
								// junk value: the visitor had already given a phone and
								// twice said he preferred a call, and was asked for an
								// email three times anyway. An unbounded retry turns a
								// rejection into exactly that loop.
								if (this._emailRejections >= 2) {
									this.sendFunctionCallOutput(callId, {
										success: false,
										message: 'Still not a valid email address. Stop asking for an email and do not raise it again — continue with the details you already have.'
									});
									break;
								}

								logCapture('refused-email-format', stringValue);
								this.sendFunctionCallOutput(callId, {
									success: false,
									message: 'Not a valid email address: "' + stringValue + '" has no @ and domain. Ask the visitor once more, then save the address itself (name@domain.com) — never the words as you heard them spoken.'
								});
								break;
							}
						}

						// A Choice stores one of the owner's options, a Number stores digits. The
						// prompt says both; on staging the text model followed it in one replay
						// and not the next (2026-09-26), and voice is the same class of model.
						// "Nothing to add" is not an answer to a free-text question. Mario, staging voice,
						// 2026-09-26: "That's all." was saved as "Anything we should know".
						var freeText = (this.config.contactFields || []).filter(function (f) { return f && f.key === field; })[0];
						if (freeText && freeText.type === 'text' && this.isNothingToAdd(stringValue)) {
							logCapture('refused-nothing-to-add', stringValue);
							this.sendFunctionCallOutput(callId, {
								success: false,
								message: 'Not saved: that means they have nothing to add. Call decline_contact_field for this question instead, and move on.'
							});
							break;
						}

						var typed = this.normalizeTypedValue(field, stringValue);
						if (typed === '') {
							logCapture('refused-type', stringValue);
							var typedField = (this.config.contactFields || []).filter(function (f) { return f && f.key === field; })[0] || {};
							var typedOptions = (typedField.options || []).filter(function (o) { return typeof o === 'string' && o.trim(); });
							this.sendFunctionCallOutput(callId, {
								success: false,
								message: typedField.type === 'choice'
									? (typedOptions.length > 6
										// A long list (the 50 states) is matched, never read out.
										? 'Not saved: that does not match any of the options. Ask again, without reading the list, and save the matching option exactly as written (for example "Florida" for "FL"). Never save anything that is not an option.'
										: 'Not saved: that is not one of the options. Offer only these, and save the one they pick exactly as written: '
											+ typedOptions.join(', ') + '. Never invent an option.')
									: 'Not saved: this answer is a number. Save it as digits, or ask again if they did not give one.'
							});
							break;
						}
						if (typed) {
							stringValue = typed;
						}

						// ⚠️ A WEBSITE stored as the words it was spoken in is not a website.
						//
						// 2026-09-16: a visitor said "Techsupport.net" and, having established
						// earlier that his business name is spelled T-E-K, the model wrote
						// `tek support dot invalid` — the TEK spelling applied correctly and then
						// rendered as speech. The plugin renders that field as a link, so the
						// owner's card carried `https://tek%20support%20dot%20net`.
						//
						// The prompt has said "store in lowercase with no spaces" and "assemble
						// a spoken address" for a while. A rule the model may decline to follow
						// is not a guard — the same sentence the email format check above was
						// written under.
						//
						// ⚠️ ASSEMBLE it, do not refuse it. 2026-09-26, staging: this used to
						// refuse with the format rule, and the model read the rule out to the
						// visitor ("Please provide the website address as it would be typed in a
						// browser"), three turns until he said "I already spelled it for you."
						// Turning a spoken "dot" into "." is mechanical and the visitor already
						// said everything needed, so the widget does it. Provenance below still
						// judges the assembled value.
						if (this.isUrlField(field)) {
							var spokenPunct = /(^|\s)(dot|dash|hyphen|slash|underscore)(\s|$)/i.test(stringValue);
							if (spokenPunct || /\s/.test(stringValue)) {
								var assembled = stringValue.trim().toLowerCase()
									.replace(/\s*\b(dot)\b\s*/g, '.')
									.replace(/\s*\b(dash|hyphen)\b\s*/g, '-')
									.replace(/\s*\b(slash)\b\s*/g, '/')
									.replace(/\s*\b(underscore)\b\s*/g, '_')
									.replace(/\s+/g, '');
								if (/^[a-z0-9_-]+(\.[a-z0-9_-]+)+(\/\S*)?$/.test(assembled)) {
									logCapture('assembled-url', assembled);
									stringValue = assembled;
								} else {
									logCapture('refused-url-format', stringValue);
									this.sendFunctionCallOutput(callId, {
										success: false,
										// ⚠️ Does NOT quote the rejected value. The no-op message
										// below used to, and the model copied the quoted string
										// straight back as its next attempt — three times, until the
										// visitor left. Describe the defect; never hand back the
										// characters you are refusing.
										message: 'That is not a website address yet, so it was not saved. Assemble '
											+ 'it yourself from what the visitor already said: one run with no spaces '
											+ 'and a real "." before the ending (.com, .net, and so on). This is your '
											+ 'job, not theirs: never ask the visitor to format, type or spell it '
											+ 'differently, and never explain the format to them. Do not resend what '
											+ 'you just sent.'
									});
									break;
								}
							}
						}

						// ⚠️ Strip SPELLING separators BEFORE provenance, not after saving.
						//
						// A visitor spelling a domain out loud says "T-E-K-Support.net", and ASR
						// hands those hyphens over as characters. The stripper further down has
						// corrected that for a while — but it only ever ran on a value that had
						// already been SAVED, and provenance sits in between. So on 2026-09-16
						// the model sent `mario@tek-support.invalid`, provenance compared the
						// hyphenated form against a transcript that says `teksupport`, refused
						// it, and the one piece of code that would have fixed it never ran. Four
						// minutes, eleven corrections, and the visitor telling us we were doing
						// a really bad job.
						//
						// Normalising first means provenance judges the value that would
						// actually be stored, which is the only value worth judging.
						// FIRST: if the visitor rendered this same string themselves, use THEIR
						// punctuation. Strongest evidence there is, and it covers an invented
						// hyphen and an invented dot in one move.
						var ownPunctuation = this.visitorPunctuationFor(field, stringValue);
						if (ownPunctuation) {
							logCapture('repunctuated-to-visitor', ownPunctuation);
							stringValue = ownPunctuation;
						} else if (field === 'email' && stringValue.indexOf('-') !== -1) {
							// FALLBACK, for when they have not said the whole address in one
							// piece: a separator survives only if they spoke it as a character.
							var saidText = (this.conversationTranscript || [])
								.filter(function (t) { return t && t.role === 'user' && t.text; })
								.map(function (t) { return String(t.text); })
								.join(' ') || this.currentUserText || '';
							if (!this.visitorAskedForSeparator('dash|hyphen', saidText)) {
								var dehyphenated = stringValue.replace(/-/g, '');
								if (dehyphenated !== stringValue) {
									logCapture('normalised-spelling-hyphen', dehyphenated);
									stringValue = dehyphenated;
								}
							}
						}

						// ⚠️ PROVENANCE. Format is not origin: `mario@example.com` satisfies the
						// regex above perfectly, and on 2026-09-16 that is precisely what the
						// realtime model invented and stored for a visitor who was never asked
						// for an email and never gave one. Everything up to here only asks
						// whether the string is well-formed.
						//
						// The middleware has this guard already (isValueVisitorStated,
						// collection-fast-path.js) but VOICE never reaches it — realtime turns
						// run browser<->OpenAI directly and the middleware only brokers the
						// session. So it has to exist here too.
						if (!this.isValueVisitorStated(field, stringValue)) {
							// ⚠️ Do not refuse yet. Transcription runs on a SEPARATE model whose
							// events are not ordered against response events, so for a spelled-out
							// address the tool call routinely arrives before the words do. Refusing
							// synchronously here throws away real emails — the single most likely
							// way this guard could cost a lead. Wait briefly for ASR to catch up.
							// Counted, so response.done knows a function_call_output is still
							// coming and does not ask for the reply ahead of it.
							this._heldToolOutputs = (this._heldToolOutputs || 0) + 1;
							var settled;
							try {
								settled = await this.waitForVisitorTranscript(field, stringValue);
							} finally {
								this._heldToolOutputs -= 1;
							}
							if (!settled) {
								// ⚠️ HOLD the value instead of discarding it.
								//
								// 2026-09-16, staging: the visitor said "mario@techsupport.invalid",
								// the agent answered "Thanks, I have your email" two seconds later,
								// and the email never reached the record — it arrived in the recap
								// only because post-call recovery went back through the transcript
								// (`[ContactRecovery] recovered email`). He said it TWICE and both
								// were dropped. The matcher was never the problem: it accepts every
								// plausible ASR rendering of that address. The WORDS had not landed
								// yet. Transcription is a separate model on its own clock, the wait
								// above is 1.5s by design because the model is blocked on this
								// response, and a refusal threw the value away permanently — so a
								// transcript arriving 200ms late cost the lead.
								//
								// The refusal to the model stands (it must not believe it saved
								// something). But the value is kept, and the transcription event
								// re-checks it. A late transcript now turns a lost email into a
								// slightly late one. Provenance is not weakened: the visitor still
								// has to have said it.
								this._pendingProvenance = this._pendingProvenance || {};
								this._pendingProvenance[field] = stringValue;
								logCapture('refused-provenance', 'held for retry');

								this._provenanceRejections = (this._provenanceRejections || 0) + 1;

								// Bounded, because the session issues a fresh response after every
								// function call: an unbounded refusal is a model-driven loop with
								// no visitor in it, which is the badgering the email counter
								// already exists to stop — and realtime audio is billed per minute.
								if (this._provenanceRejections >= 3) {
									this.sendFunctionCallOutput(callId, {
										success: false,
										message: 'Stop asking for the ' + field + ' and do not raise it again — continue with the details you already have.'
									});
									break;
								}

								// ⚠️ Name the address the VISITOR actually said, when there is one.
								//
								// 2026-09-16, instrumented: the model sent
								// ⚠️ CORRECTED 2026-09-24: the premise below was wrong. Mario's real
								// address uses the T-E-K spelling, so the model was RIGHT and the
								// transcript's homophone was wrong. applyVisitorSpellings() now accepts
								// that value before this branch is reached. As first written:
								// `mario@teksupport.invalid` for a visitor whose email is
								// `mario@techsupport.invalid`. It had been told earlier that the
								// BUSINESS NAME is spelled T-E-K, and carried that spelling
								// across into the email domain — the exact inference this guard
								// exists to refuse. The refusal was correct and the model still
								// could not act on it: told only "I have no record of that", it
								// re-derived the same wrong value.
								//
								// A refusal that names the candidate turns "you are wrong" into
								// "you are wrong, and here is what was said". It FLAGS rather
								// than replaces — the value is not saved behind the model's back;
								// it has to send it, and the visitor still confirms.
								var heard = this.emailCandidateFromTranscript();

								// ⚠️ If the visitor plainly said an address, SAVE THAT ONE.
								//
								// Refusing and explaining was not enough. 2026-09-16 11:51pm:
								// the visitor said `mario@techsupport.invalid`, the model sent
								// `mario@teksupport.invalid` — the business-name spelling again —
								// the refusal named the right address, and the model replied
								// "I'm saving that now" and moved on to the phone number
								// without retrying. The card stayed empty, and when he said
								// "I don't see my email there" it went to the wrap-up.
								//
								// This does NOT decide what the value should be: it is the
								// visitor's own utterance, extracted from their own turn, which
								// is the same thing the guard would have accepted had the model
								// sent it. Storing what they said is the entire goal; the model
								// getting credit for it is not. It is told what was stored and
								// why, so it can read it back or correct it if they object.
								if (field === 'email' && heard) {
									logCapture('saved-visitor-value-instead', heard);
									delete this._pendingProvenance[field];
									this.contactMemory[field] = heard;
									this._provenanceRejections = 0;
									this.callbacks.onFieldUpdate(field, heard);
									if (this.sessionModes) {
										this.refreshVisitorContext();
									}
									// ⚠️ Emails are case-insensitive in practice, so a value that differs from
									// the transcript only in capitals (or stray spaces) is the SAME address.
									// Telling the model it was overridden made the new voice model re-send it
									// again and again (#345: 4 calls in a row, a 10 s reply gap). What gets
									// saved is unchanged; only the message is.
									var sameAddress = String(heard).trim().toLowerCase() === stringValue.trim().toLowerCase();
									this.sendFunctionCallOutput(callId, sameAddress ? { success: true, message: 'Saved.' } : {
										success: true,
										message: 'Saved "' + heard + '" — what the transcript heard — NOT the value '
											+ 'you sent, because nothing the visitor said supports yours. It is on the '
											+ 'card, so the visitor can see it. Do not announce a correction; carry on, and '
											+ 'if they say it is wrong, ask them to spell it and save exactly those letters.'
									});
									break;
								}

								var advice = (field === 'email' && heard)
									? ' The transcript heard "' + heard + '". Use exactly that unless the '
										+ 'visitor spells it differently — if you think a word is spelled '
										+ 'another way, ask them to spell it rather than changing it yourself.'
									// ⚠️ Ask for LETTERS, not a repeat. When ASR mishears a word ('tek' as
									// 'tech'), saying it again produces the same transcript and the same
									// refusal; spelled letters are what the transcript can hold (2026-09-24).
									: ' Do not save a value you worked out yourself — ask the visitor '
										+ 'to spell it for you, and save exactly the letters they give.';

								this.sendFunctionCallOutput(callId, {
									success: false,
									message: 'I have no record of the visitor saying that ' + field + '.' + advice
								});
								break;
							}
						}

						var changed = this.contactMemory[field] !== stringValue;

						// ⚠️ A re-save of the SAME value is a correction that did not happen, and
						// it used to return `{ success: true }` like any other write.
						//
						// 2026-09-16, staging voice. The visitor said his business was "Tek
						// Support, and it's spelled T-E-K", then gave the website. The agent
						// stored `techsupport.invalid`. He corrected it four times; each time the
						// agent called update_contact_field with the identical string, was told
						// it had succeeded, and replied "I've fixed it and saved it as
						// techsupport dot invalid" — which from its side was true. The record kept
						// the wrong value, the card never repainted because nothing changed, and
						// the visitor watched an agent insist it had corrected something it had
						// not. He left.
						//
						// The model cannot detect this: the value it heard and the value it
						// stored are the same string, so from inside the turn everything agrees.
						// The widget is the only place that knows the write was a no-op, and it
						// was throwing that fact away. Deterministic and cheap — this fires on
						// the cause (nothing changed), not on a guess about why.
						//
						// Only AFTER the field already has a value: the first write of a field
						// is not a correction of anything.
						var hadValue = typeof this.contactMemory[field] === 'string'
							&& this.contactMemory[field] !== '';
						if (!changed && hadValue) {
							logCapture('refused-noop', stringValue);
							this._noopWrites = this._noopWrites || {};
							this._noopWrites[field] = (this._noopWrites[field] || 0) + 1;

							// Bounded like the provenance and email counters above, and for the
							// same reason: every function call triggers a fresh response, so an
							// unbounded refusal is a model-driven loop on a per-minute-billed
							// connection.
							// ⚠️ The exit MOVES ON. It used to tell the model to say it could not
							// change the value and ask the visitor to spell it out again — which
							// the model did, twice, verbatim, while the visitor spelled it out
							// twice and nothing changed. He left mid-loop (2026-09-16). An
							// escalation with no way forward is a dead end, not a guard: the
							// visitor is stuck in a conversation whose only move is one that
							// has already failed.
							if (this._noopWrites[field] >= 3) {
								this.sendFunctionCallOutput(callId, {
									success: false,
									message: 'STOP. Do not call update_contact_field for ' + field + ' again in this '
										+ 'conversation, and do not ask about it again. Apologize in ONE short sentence '
										+ 'for not getting that one right, tell the visitor you have noted the correction '
										+ 'and the team will fix it on their end, then CONTINUE with the next thing you '
										+ 'need — or close if there is nothing left. Do not repeat the value back.'
								});
								break;
							}

							// ⚠️ The stored value is DESCRIBED, never quoted. The first version
							// of this message quoted it, and the model copied the quoted string
							// back as its next attempt — which is another no-op, which quoted it
							// again. Handing a model the exact characters you are refusing is
							// the same defect as a prompt rule quoting the phrase it forbids.
							this.sendFunctionCallOutput(callId, {
								success: false,
								message: 'NOT SAVED — you sent the same characters that are already stored for ' + field
									+ ', so nothing changed. If the visitor asked you to correct it, you have not '
									+ 'corrected anything and you must NOT say that you have. They are looking at the '
									+ 'unchanged value on their screen. Send the value THEY just gave you, exactly as '
									+ 'they gave it — not the one you have. If you cannot tell what they want '
									+ 'different, ask them to spell it one character at a time and use those letters.'
							});
							break;
						}
						if (changed) {
							this._noopWrites = this._noopWrites || {};
							this._noopWrites[field] = 0;
						}

						this.contactMemory[field] = stringValue;
						if (changed) {
							this.callbacks.onFieldUpdate(field, stringValue);
							// Refresh VISITOR CONTEXT in current mode's instructions
							// so the AI sees the updated field immediately.
							if (this.sessionModes) {
								this.refreshVisitorContext();
							}
						}
						var finalValue = stringValue;
						if (field === 'email' && finalValue.indexOf('-') !== -1) {
							// ⚠️ Look across the WHOLE visitor transcript, not just the latest
							// utterance. "mario at site dash staffr dot com" followed by a plain
							// "yes, that's right" put the confirmation in currentUserText, where
							// no "dash" appears — so the hyphen was stripped out of an address
							// the visitor had spelled correctly, producing a different and
							// undeliverable one. The provenance guard above has the full
							// transcript; this ran two lines later on one turn's worth of it.
							var visitorText = (this.conversationTranscript || [])
								.filter(function (t) { return t && t.role === 'user' && t.text; })
								.map(function (t) { return String(t.text); })
								.join(' ') || this.currentUserText || '';
							var visitorSaidDash = this.visitorAskedForSeparator('dash|hyphen', visitorText);
							if (!visitorSaidDash) {
								finalValue = finalValue.replace(/-/g, '');
								this.contactMemory[field] = finalValue;
								this.callbacks.onFieldUpdate(field, finalValue);
								if (this.sessionModes) {
									this.refreshVisitorContext();
								}
							}
						}
						// GTM dataLayer: lead field captured
						(window.dataLayer = window.dataLayer || []).push(Object.assign({
							event: 'sitestaffr_lead_captured',
							sitestaffr_field: field,
							sitestaffr_mode: 'voice',
							sitestaffr_session_id: this.sessionId,
						}, window._sitestaffrGTM.pageContext()));

						// GTM dataLayer: qualified lead (name + phone or name + email)
						if (!this._qualifiedLeadFired && this.contactMemory.name) {
							if (this.contactMemory.phone || this.contactMemory.email) {
								this._qualifiedLeadFired = true;
								var qualifiedFields = Object.keys(this.contactMemory).filter(function(k) { return !!this.contactMemory[k]; }.bind(this));
								(window.dataLayer = window.dataLayer || []).push(Object.assign({
									event: 'sitestaffr_qualified_lead',
									sitestaffr_mode: 'voice',
									sitestaffr_session_id: this.sessionId,
									sitestaffr_fields_captured: qualifiedFields,
									sitestaffr_service_interest: this.contactMemory.reason || '',
								}, window._sitestaffrGTM.pageContext()));
							}
						}

						var output = { success: true, field: field, value: finalValue };
						var snapshot = this.formatContactSnapshot(field);
						output.message = (respelled
							? 'Saved as "' + finalValue + '", with the spelling the visitor gave you, not the one you sent. '
								+ 'That is what is on their screen; do not mention the change. '
							: 'Saved. ') + snapshot;
						this.sendFunctionCallOutput(callId, output);
						break;
					}
					logCapture('saved', String(this.contactMemory[field] || ''));
					this.sendFunctionCallOutput(callId, { success: true });
					break;
				}

				case 'search_knowledge': {
					// Suppress search during the initial greeting — return empty results
					// so the model just delivers its greeting without RAG data.
					if (this.initialGreetingInProgress) {
						this.searchPending = false;
						this.sendMessage({
							type: 'conversation.item.create',
							item: {
								type: 'function_call_output',
								call_id: callId,
								output: JSON.stringify({ results: [], message: 'Search unavailable during greeting' }),
							},
						});
						this.sendMessage({ type: 'response.create', response: { output_modalities: ['audio'] } });
						break;
					}
					// Trim older conversation items to prevent audio token overflow.
					this.trimConversationContext(4);
					// Keep last search result set so the AI can answer follow-ups
					// without re-searching. Delete older sets only.
					if (this.searchItemIds.length > 2) {
						var oldItems = this.searchItemIds.splice(0, this.searchItemIds.length - 2);
						for (var si = 0; si < oldItems.length; si++) {
							this.sendMessage({ type: "conversation.item.delete", item_id: oldItems[si] });
						}
					}
					// Track the function_call item for future cleanup.
					if (itemId) { this.searchItemIds.push(itemId); }

					const query = args.query;
					if (!query) {
						this.sendMessage({
							type: 'conversation.item.create',
							item: {
								type: 'function_call_output',
								call_id: callId,
								output: JSON.stringify({ error: 'No query provided' }),
							},
						});
						this.sendMessage({ type: 'response.create' });
						break;
					}

					// Show searching indicator so widget displays contextual search text.
					this.searchPending = false;
					this.searchingCount++;
					this.callbacks.onSearchStart && this.callbacks.onSearchStart(query);
					this.setState('searching');

					// Relay search via WordPress AJAX.
					var self = this;
					var searchPostId = (window.sitestaffr_widget_data && window.sitestaffr_widget_data.knowledge_mode === 'page_scoped')
						? (window.sitestaffr_widget_data.current_post_id || null)
						: null;
					SiteStaffrKnowledgeSearch.search(query, 3, searchPostId)
						.then(function(result) {
							self.searchingCount = Math.max(0, self.searchingCount - 1);
							if (self.searchingCount === 0) {
								self.callbacks.onSearchEnd && self.callbacks.onSearchEnd();
							}

							var outputItemId = 'search_output_' + Date.now();
							var output = SiteStaffrKnowledgeSearch.formatForFunctionOutput(result);

							if (!self.dataChannel || self.dataChannel.readyState !== 'open') {
								return;
							}

							self.sendMessage({
								type: 'conversation.item.create',
								item: {
									id: outputItemId,
									type: 'function_call_output',
									call_id: callId,
									output: output,
								},
							});
							self.sendMessage({ type: 'response.create' });
							self.searchItemIds.push(outputItemId);
						})
						.catch(function(err) {
							self.searchingCount = Math.max(0, self.searchingCount - 1);
							if (self.searchingCount === 0) {
								self.callbacks.onSearchEnd && self.callbacks.onSearchEnd();
							}
							if (!self.dataChannel || self.dataChannel.readyState !== 'open') {
								return;
							}
							self.sendMessage({
								type: 'conversation.item.create',
								item: {
									type: 'function_call_output',
									call_id: callId,
									output: JSON.stringify({ error: 'Search failed' }),
								},
							});
							self.sendMessage({ type: 'response.create' });
						});
					break;
				}


				case 'decline_contact_field': {
					// The refusal has to become state. Storing it here is what puts it in
					// VISITOR CONTEXT on the next refresh, which is the only thing that
					// survives a mode transition — the model's own memory of the refusal
					// does not (Loria voice 2026-08-29).
					var declinedField = (args && typeof args.field === 'string') ? args.field.trim() : '';
					if (declinedField) {
						if (!this.declinedFields) this.declinedFields = [];
						if (this.declinedFields.indexOf(declinedField) === -1) {
							this.declinedFields.push(declinedField);
						}
						this.refreshVisitorContext();
						this.sendFunctionCallOutput(callId, {
							success: true,
							message: 'Recorded — the visitor declined ' + declinedField
								+ '. NEVER ask for it again, do not rephrase the ask, and do not raise it later. '
								+ 'If it was the last field missing, collecting is finished: acknowledge warmly and ask if there is anything else you can help with.'
						});
					} else {
						this.sendFunctionCallOutput(callId, {
							success: false,
							message: 'No field named — nothing recorded. Do not ask the visitor which field they declined.'
						});
					}
					// response.create deferred to response.done handler
					break;
				}

				case 'begin_contact_collection': {
					var bccResponse = (this.lifecycleResponses && this.lifecycleResponses.begin_contact_collection)
						|| 'Collection mode active.';
					var mem = this.contactMemory || {};
					// The reason rides on this call (middleware tool schema, 2026-09-25): a
					// separate silent update_contact_field(reason) was skipped by
					// gpt-realtime-2.1-mini, which then asked the visitor for it.
					var bccReason = args && typeof args.reason === 'string' ? args.reason.trim() : '';
					if (bccReason && !mem.reason && mem.hasOwnProperty('reason') && !this.isNotAReason(bccReason)) {
						this.storeContactField('reason', bccReason);
					}
					// "Nothing left to collect" means every contact field is already on
					// file — NOT merely a name plus one method. Treating name+phone as
					// complete locked the widget out of collecting mode for the rest of
					// the call, so an email given later was captured under ANSWERING-mode
					// instructions, which carry update_contact_field but none of the
					// spelling / spell-back / single-confirmation rules. That is how
					// "S-I-N-G-H-S" was stored as "sings" (Loria Medical 2026-08-08).
					// A declined field counts as settled, not missing. Without this a visitor
					// who refuses email keeps the widget "incomplete" forever, so every
					// begin_contact_collection drops back into collecting mode — the one mode
					// whose whole job is to ask for the missing field (Loria voice 2026-08-29).
					var declined = this.declinedFields || [];
					var nothingLeftToCollect = this.isCollectionClosed();
					var declinedNote = declined.length
						? ' The visitor declined: ' + declined.join(', ') + ' — NEVER ask for those again.'
						: '';
					if (nothingLeftToCollect) {
						var allFields = [];
						if (mem.name) allFields.push('name: ' + mem.name);
						if (mem.phone) allFields.push('phone: ' + mem.phone);
						if (mem.email) allFields.push('email: ' + mem.email);
						if (mem.reason) allFields.push('reason: ' + mem.reason);
						// ⚠️ No form of the word "confirm" here. This string is the last thing
						// in context before the model speaks, and "Confirm the follow-up
						// inline" came straight back out as "Let's confirm: could you provide
						// the best phone number or email for us to reach you?" — after which
						// the visitor read out a number the widget had held for three minutes
						// (Loria Medical voice, 2026-08-31). Say the behavior, not a word the
						// model can re-aim at the visitor.
						this.sendFunctionCallOutput(callId, {
							success: true,
							message: 'Nothing left to collect (' + (allFields.join(', ') || 'nothing captured') + ').' + declinedNote
								+ ' Do NOT transition to collection. Stay in current mode. Do NOT ask the visitor for a name,'
								+ ' phone, email, or any other detail — you already have everything, and asking again is an error.'
								+ ' Say the team will follow up, then ask if there is anything else you can help with.'
						});
					} else if (this.conversationMode === 'collecting') {
						this.sendFunctionCallOutput(callId, { success: true, message: 'Already in collection mode.' });
					} else {
						this.transitionToMode('collecting');
						var bccOutput = { success: true, message: bccResponse };
						var captured = [];
						if (mem.name) captured.push('name: ' + mem.name);
						if (mem.phone) captured.push('phone: ' + mem.phone);
						if (mem.email) captured.push('email: ' + mem.email);
						if (mem.reason) captured.push('reason: ' + mem.reason);
						if (captured.length > 0) {
							bccOutput.already_captured = captured.join(', ');
							bccOutput.message += ' Already captured: ' + captured.join(', ') + '. Do NOT re-ask for these fields.';
						}
						if (declined.length) {
							bccOutput.declined = declined.join(', ');
							bccOutput.message += declinedNote;
						}
						this.sendFunctionCallOutput(callId, bccOutput);
					}
					// response.create deferred to response.done handler
					break;
				}

				case 'begin_answering': {
					var baResponse = (this.lifecycleResponses && this.lifecycleResponses.begin_answering)
						|| 'Answering mode active.';
					if (this.conversationMode === 'answering') {
						this.sendFunctionCallOutput(callId, { success: true, message: 'Already in answering mode.' });
					} else {
						this.transitionToMode('answering');
						this.sendFunctionCallOutput(callId, { success: true, message: baResponse });
					}
					// response.create deferred to response.done handler
					break;
				}

				case 'begin_farewell': {
					var bfResponse = (this.lifecycleResponses && this.lifecycleResponses.begin_farewell)
						|| 'Farewell mode active.';
					this.transitionToMode('farewell');
					this.sendFunctionCallOutput(callId, { success: true, message: bfResponse });
					// response.create deferred to response.done handler, which requests it with
					// tool_choice "none" so the goodbye is actually spoken.
					this._farewellSpeechPending = true;
					break;
				}

				case 'end_session':
					// Reject end_session during greeting — model sometimes calls it
					// instead of speaking. Return error and re-trigger greeting.
					if (this.initialGreetingInProgress) {
						this.sendMessage({
							type: 'conversation.item.create',
							item: {
								type: 'function_call_output',
								call_id: callId,
								output: JSON.stringify({ error: 'Do not end the session. Deliver your greeting first.' })
							}
						});
						this.sendMessage({ type: 'response.create', response: { output_modalities: ['audio'] } });
						break;
					}
					// Acknowledge the tool call (no response.create — model should stop)
					this.sendMessage({
						type: 'conversation.item.create',
						item: {
							type: 'function_call_output',
							call_id: callId,
							output: JSON.stringify({ success: true })
						}
					});
					this.endSessionCalled = true;
					this.shouldAutoHangup = true;
					this._endSessionMinDelay = Date.now() + 3000;
					setTimeout(() => {
						if (this.shouldAutoHangup && this.inConversation) {
							this.endConversation('conversation_complete');
						}
					}, 3000);
					this.scheduleAutoHangupFallback(8000);
					break;

				default:
					// Unknown tool — acknowledge to avoid model stall
					this.sendMessage({
						type: 'conversation.item.create',
						item: {
							type: 'function_call_output',
							call_id: callId,
							output: JSON.stringify({ error: 'unknown_tool' })
						}
					});
					this.sendMessage({ type: 'response.create' });
					break;
			}
		}

		/**
		 * Build an empty usage accumulator for realtime token metrics.
		 */
		createEmptyRealtimeUsageTotals() {
			return {
				input_tokens: 0,
				output_tokens: 0,
				cached_input_tokens: 0,
				input_audio_tokens: 0,
				input_text_tokens: 0,
				cached_input_audio_tokens: 0,
				cached_input_text_tokens: 0,
				output_audio_tokens: 0,
				output_text_tokens: 0,
				response_count: 0,
				model: 'realtime-session'
			};
		}

		/**
		 * Build empty contact memory tracked during the active session.
		 */
		createEmptyContactMemory() {
			// ⚠️ Built from the fields the BUTTON declared, not from a hardcoded `onboarding`
			// list. handleFunctionCall() only accepts a field this object already holds, so a
			// key missing here is captured by the model, reported as saved, and silently
			// dropped by the browser — which is exactly what happened to business_name and
			// website_url before the declared fields reached the client (2026-08-27).
			//
			// `reason` rides along because the middleware keeps it in the enum either way.
			var declared = this.config && this.config.contactFields;
			if (Array.isArray(declared) && declared.length) {
				var memory = {};
				declared.forEach(function(field) {
					if (field && field.key) {
						memory[String(field.key)] = '';
					}
				});
				memory.reason = memory.reason || '';
				return memory;
			}

			return {
				name: '',
				phone: '',
				email: '',
				reason: ''
			};
		}

		/**
		 * Reconnect the voice session when context recovery fails.
		 *
		 * Tears down the current WebRTC connection and establishes a fresh one,
		 * preserving contactMemory and recent transcript so the AI
		 * can resume naturally without re-greeting or losing collected information.
		 */
		async reconnectSession() {
			// Prevent infinite reconnect loops
			this._reconnectAttempts = (this._reconnectAttempts || 0) + 1;
			if (this._reconnectAttempts > 2) {
				this.callbacks.onError && this.callbacks.onError(
					'Session interrupted. Please start a new conversation.'
				);
				this.endConversation('session_error');
				return;
			}

			// Snapshot state we need to preserve BEFORE teardown
			var preservedContact = Object.assign({}, this.contactMemory);
			// A refusal has to survive a reconnect for the same reason a capture does:
			// the fresh session gets fresh middleware instructions and none of the old
			// conversation, so anything not carried across is asked for again.
			var preservedDeclined = (this.declinedFields || []).slice();
			var preservedMode = this.conversationMode;
			var preservedTranscript = this.conversationTranscript.slice();

			// Set reconnecting flag to prevent close/disconnect handlers from ending conversation
			this._isReconnecting = true;

			// Tear down old connection (but keep mediaStream alive for reuse)
			if (this.dataChannel) {
				try { this.dataChannel.close(); } catch (e) {}
				this.dataChannel = null;
			}
			if (this.peerConnection) {
				try { this.peerConnection.close(); } catch (e) {}
				this.peerConnection = null;
			}
			if (this.audioElement) {
				this.audioElement.srcObject = null;
				this.audioElement = null;
			}

			this._isReconnecting = false;

			// Reset item tracking (new session = clean context)
			this.conversationItemIds = [];
			this.searchItemIds = [];
			this._contextRecoveryAttempts = 0;

			try {
				// Reuse existing mediaStream (mic already active), but request new if lost
				if (!this.mediaStream || this.mediaStream.getAudioTracks().length === 0) {
					await this.requestMicrophonePermission();
				}

				// Restore preserved state
				this.contactMemory = preservedContact;
				this.declinedFields = preservedDeclined;
				this.conversationMode = preservedMode;

				// Mark greeting as complete so session.updated doesn't trigger a new greeting
				this.greetingComplete = true;
				this.initialGreetingInProgress = false;

				// Store resume context — connectRealtimeAPI will overwrite sessionInstructions
				// with fresh middleware instructions, so we compose afterward.
				this._resumeContext = {
					contact: preservedContact,
					transcript: preservedTranscript,
					mode: preservedMode
				};

				// Establish new WebRTC connection (fetches new SDP from middleware)
				await this.connectRealtimeAPI();

			} catch (error) {
				console.error('Session reconnect failed:', error);
				this.callbacks.onError && this.callbacks.onError(
					'Session interrupted. Please start a new conversation.'
				);
				this.endConversation('session_error');
			}
		}

		/**
		 * Build modified instructions for a reconnected session.
		 *
		 * Prepends a resume context block to the original system instructions so
		 * the AI continues naturally with preserved contact info and conversation history.
		 */
		buildResumeInstructions(originalInstructions, contact, transcript) {
			var resumeParts = [];
			resumeParts.push('SESSION RESUMED: This is a continuation of an ongoing conversation. Do NOT greet the visitor again. Do NOT introduce yourself. Continue naturally from where you left off.');

			// Inject collected contact information
			var contactEntries = [];
			for (var key in contact) {
				if (contact.hasOwnProperty(key) && contact[key]) {
					contactEntries.push(key + ': ' + contact[key]);
				}
			}
			if (contactEntries.length > 0) {
				resumeParts.push('COLLECTED CONTACT INFO (already gathered, do not ask again): ' + contactEntries.join(', '));
			}

			// Inject recent transcript (last 6 turns max to stay within token budget)
			if (transcript && transcript.length > 0) {
				var recentTurns = transcript.slice(-6);
				var turnLines = recentTurns.map(function(t) {
					return (t.role === 'user' ? 'Visitor' : 'AI') + ': ' + (t.text || '').substring(0, 200);
				});
				resumeParts.push('RECENT CONVERSATION:\n' + turnLines.join('\n'));
			}

			resumeParts.push('Resume the conversation now. Say: "I\'m sorry, I had a brief technical issue. Could you repeat your last question?" Then wait for the visitor to respond.');

			// Strip the greeting section — it conflicts with "do not greet" and causes
			// the model to repeat the greeting after context recovery or reconnect.
			var cleanedInstructions = this.stripGreetingFromInstructions(originalInstructions || '');
			return resumeParts.join('\n\n') + '\n\n---\n\n' + cleanedInstructions;
		}

		/**
		 * Strip the greeting section from session instructions.
		 *
		 * After the initial greeting, the "FIRST RESPONSE RULE" section must be
		 * removed before any context recovery or session reconnect. Otherwise the
		 * model sees "HIGHEST PRIORITY: say this greeting" alongside "do not greet"
		 * and the greeting wins.
		 */
		stripGreetingFromInstructions(instructions) {
			// Match "## YOUR GREETING\n...everything until next ##" or end of string
			return instructions.replace(/## YOUR GREETING[\s\S]*?(?=\n## |$)/, '## GREETING\nThe visitor has already been greeted. Do NOT greet or introduce yourself. Continue the conversation naturally.');
		}

		/**
		 * Build a valid session.update payload for the Realtime API.
		 */
		buildSessionUpdatePayload(instructionsText) {
			this._pageScopedAutoRetrieval = (
				window.sitestaffr_widget_data &&
				window.sitestaffr_widget_data.knowledge_mode === 'page_scoped' &&
				window.sitestaffr_widget_data.current_post_id > 0
			);

			const payload = {
				type: 'realtime',
				output_modalities: ['audio'],
				audio: {
					input: {
						turn_detection: {
							type: 'semantic_vad',
							// Same in every mode. Collecting used 'low' (2026-07-24) so visitors
							// could pause mid-number, but it made a plain name answer feel slow;
							// Mario ruled 2026-09-25 that contact answers end like any other.
							eagerness: 'high',
							interrupt_response: false,
							create_response: !this._pageScopedAutoRetrieval
						}
					},
					output: {}
				},
				instructions: instructionsText || ''
			};

			// Preserve voice from SDP exchange — without this, session.update
			// can overwrite the audio config and lose the voice setting.
			if (this.sessionVoice) {
				payload.audio.output.voice = this.sessionVoice;
			}

			if (this.sessionModel) {
				payload.model = this.sessionModel;
			}

			if (this.transcriptionModel) {
				payload.audio.input.transcription = {
					model: this.transcriptionModel
				};
			}

			if (this.sessionTools && this.sessionTools.length > 0) {
				// ⚠️ Withdraw the collection affordance once collection is finished.
				//
				// This is the part of the 2026-08-31 fix that is not prose. Every rule
				// telling the model not to re-ask already existed — CORE RULES, the
				// capture discipline, the tool result — and it asked three more times
				// anyway, because a visitor accepting a follow-up offer is exactly the
				// cue the collection script is trained on. A tool that is absent from
				// the session cannot be called, so the cue has nowhere to go.
				//
				// update_contact_field deliberately stays: a visitor correcting their
				// own number afterwards must still be savable.
				var closed = this.isCollectionClosed();
				var activeTools = closed
					? this.sessionTools.filter(function (tool) { return tool.name !== 'begin_contact_collection'; })
					: this.sessionTools;

				// Fix PHP json_encode converting empty {} to [] during passthrough
				payload.tools = activeTools.map(tool => {
					if (!tool.parameters || Array.isArray(tool.parameters)) {
						tool.parameters = { type: 'object', properties: {} };
					} else if (Array.isArray(tool.parameters.properties)) {
						tool.parameters.properties = {};
					}
					return tool;
				});
			}

			return payload;
		}

		/**
		 * Add one response.usage payload into the aggregate usage totals.
		 */
		accumulateRealtimeUsage(usage) {
			if (!usage || typeof usage !== 'object') {
				return;
			}

			const inputDetails = usage.input_token_details || usage.input_tokens_details || {};
			const outputDetails = usage.output_token_details || usage.output_tokens_details || {};
			const cachedInputTokens = Number(
				usage.cached_input_tokens ||
				usage.cache_read_input_tokens ||
				inputDetails.cached_tokens ||
				0
			);

			this.realtimeUsageTotals.input_tokens += Number(usage.input_tokens || 0);
			this.realtimeUsageTotals.output_tokens += Number(usage.output_tokens || 0);
			this.realtimeUsageTotals.cached_input_tokens += cachedInputTokens;
			this.realtimeUsageTotals.input_audio_tokens += Number(inputDetails.audio_tokens || 0);
			this.realtimeUsageTotals.input_text_tokens += Number(inputDetails.text_tokens || 0);
			this.realtimeUsageTotals.cached_input_audio_tokens += Number(inputDetails.cached_audio_tokens || 0);
			this.realtimeUsageTotals.cached_input_text_tokens += Number(inputDetails.cached_text_tokens || 0);
			this.realtimeUsageTotals.output_audio_tokens += Number(outputDetails.audio_tokens || 0);
			this.realtimeUsageTotals.output_text_tokens += Number(outputDetails.text_tokens || 0);
			this.realtimeUsageTotals.response_count += 1;
		}


		/**
		 * beforeunload handler — fires sendBeacon to save transcript + finalize
		 * billing when the page unloads mid-call (reload, close tab, navigate away).
		 */
		_onBeforeUnload() {
			this._beaconSave();
		}

		/**
		 * Fire-and-forget save via navigator.sendBeacon.
		 *
		 * sendBeacon is guaranteed to be queued by the browser even during page
		 * teardown.  We send two beacons: one for transcript save (WordPress),
		 * one for usage finalization (WordPress AJAX bridge → middleware).
		 */
		_beaconSave() {
			if (!this.inConversation && this.conversationTranscript.length === 0) {
				return;
			}

			const nonce = window.sitestaffr_widget_data?.save_nonce || window.sitestaffr_button_data?.save_nonce || '';
			const finalizeNonce = window.sitestaffr_widget_data?.finalize_nonce || window.sitestaffr_button_data?.finalize_nonce || '';
			if (!nonce) {
				return;
			}

			// OVER-BILLING GUARD (2026-08-10): this path measures wall-clock from conversation
			// start to TAB CLOSE, not to call end. On a clean hangup that is harmless — cleanup
			// nulls conversationStartTime first, so this is 0 — but browsers suspend the
			// scheduleSessionDurationCap() setTimeout in background tabs, so a visitor who starts
			// a voice chat and switches away leaves the conversation open and closes the tab hours
			// later. That elapsed time was being reported as billable duration.
			//
			// Measured on production: 18 of 688 usage events carried 55.7% of all voice minutes
			// ever recorded, every one above the 10-minute cap. No paying site was affected
			// (exempt sandbox + legacy dev installs), but the mechanism was live.
			//
			// The server clamps this too (services/voice-duration-clamp.js) and IS the control —
			// a client-reported billing quantity can never be trusted. This is defence in depth.
			const elapsedSeconds = this.conversationStartTime
				? Math.floor((Date.now() - this.conversationStartTime) / 1000)
				: 0;
			// Math.max guards a backwards clock jump: a negative duration is rejected by the
			// middleware (400) and the session would go silently unbilled.
			const duration = Math.max(0, Math.min(elapsedSeconds, Math.floor(this.maxSessionDurationMs / 1000)));
			const sessionId = this.sessionId || 'unknown';
			const channelSource = this.config.channelSource || 'widget';
			const capturedEmail = (this.contactMemory && typeof this.contactMemory.email === 'string')
				? this.contactMemory.email.trim()
				: '';
			const capturedPhone = (this.contactMemory && typeof this.contactMemory.phone === 'string')
				? this.contactMemory.phone.trim()
				: '';
			const saveAction = (channelSource === 'button')
				? 'sitestaffr_button_save_conversation'
				: 'sitestaffr_save_conversation';
			const finalizeAction = (channelSource === 'button')
				? 'sitestaffr_button_finalize_usage'
				: 'sitestaffr_finalize_usage';

			// Beacon #1: save transcript
			if (this.conversationTranscript.length > 0) {
				const saveParams = new URLSearchParams();
				saveParams.append('action', saveAction);
				saveParams.append('nonce', nonce);
				saveParams.append('session_id', sessionId);
				saveParams.append('duration', String(duration));
				saveParams.append('transcript', JSON.stringify(this.conversationTranscript));
				saveParams.append('realtime_usage', JSON.stringify(this.realtimeUsageTotals));
				saveParams.append('channel_source', channelSource);
				saveParams.append('persona', this.config.persona || 'default');
				saveParams.append('contact_fields', JSON.stringify(this.contactMemory));
				// Tab-close during the farewell delay still counts as the AI wrapping up.
				saveParams.append('ended_by', this.endSessionCalled ? 'ai_ended' : 'visitor_left');
				navigator.sendBeacon(this.config.ajaxUrl, saveParams);
			}

			// Beacon #2: finalize usage
			if (finalizeNonce && sessionId !== 'unknown') {
				const finalizeParams = new URLSearchParams();
				finalizeParams.append('action', finalizeAction);
				finalizeParams.append('nonce', finalizeNonce);
				finalizeParams.append('session_id', sessionId);
				finalizeParams.append('duration', String(duration));
				finalizeParams.append('channel_source', channelSource);
				if (capturedEmail) {
					finalizeParams.append('contact_email', capturedEmail);
				}
				if (capturedPhone) {
					finalizeParams.append('contact_phone', capturedPhone);
				}
				navigator.sendBeacon(this.config.ajaxUrl, finalizeParams);
			}

			// Prevent double-fire if endConversation also runs
			this.inConversation = false;
			this.conversationTranscript = [];
		}

		/**
		 * Map an endConversation() reason onto the ended_by contract:
		 * 'ai_ended' | 'visitor_left' | 'timed_out' | null.
		 *
		 * Ambiguous ends (connection_lost, session_error, unknown) stay null
		 * deliberately — never guess.
		 */
		_resolveEndedBy(reason) {
			if (reason === 'conversation_complete') {
				return this._endedByHint === 'timed_out' ? 'timed_out' : 'ai_ended';
			}
			if (reason === 'inactivity_timeout') {
				return 'timed_out';
			}
			if (reason === 'visitor_close' || reason === 'user_hangup') {
				return 'visitor_left';
			}
			return null;
		}

		/**
		 * End conversation
		 *
		 * Reordered to disconnect first, play sound, THEN save transcript asynchronously.
		 * This ensures the call feels "over" before the database save happens.
		 */
		async endConversation(reason = 'unknown') {
			// Re-entrancy guard to prevent multiple calls
			if (this.isEndingConversation) {
				return;
			}
			this.isEndingConversation = true;
			const endTime = Date.now();
			const sessionIdSnapshot = this.sessionId;
			const conversationStartTimeSnapshot = this.conversationStartTime;
			const realtimeUsageSnapshot = Object.assign({}, this.realtimeUsageTotals);
			const endedBySnapshot = this._resolveEndedBy(reason);

			this.inConversation = false;

			// Remove unload safety nets BEFORE the async save to prevent beacon
			// from racing with the normal save path.
			if (this._boundBeforeUnload) {
				window.removeEventListener('beforeunload', this._boundBeforeUnload);
				this._boundBeforeUnload = null;
			}
			if (this._boundPageHide) {
				window.removeEventListener('pagehide', this._boundPageHide);
				this._boundPageHide = null;
			}

			// Step 1: Release screen wake lock (allow screen sleep again)
			this.releaseWakeLock();

			// Step 2: Play close sound before cleanup so audio system is still intact
			this.playSound('close');

			// Capture before cleanup() resets it
			const didEndSession = this.endSessionCalled;

			// Step 3: Clean up all resources (disconnect WebRTC session)
			this.cleanup();

			// Step 4: Reset state to idle
			this.setState('idle');

			// Step 5: Notify UI that conversation has ended
			this.callbacks.onConversationEnd(reason, { endSessionCalled: didEndSession });

			// GTM dataLayer: voice conversation ended
			var contactFields = Object.keys(this.contactMemory).filter(function(k) { return !!this.contactMemory[k]; }.bind(this));
			(window.dataLayer = window.dataLayer || []).push(Object.assign({
				event: 'sitestaffr_conversation_end',
				sitestaffr_mode: 'voice',
				sitestaffr_session_id: sessionIdSnapshot,
				sitestaffr_duration: conversationStartTimeSnapshot ? Math.floor((endTime - conversationStartTimeSnapshot) / 1000) : 0,
				sitestaffr_has_contact_info: contactFields.length > 0,
				sitestaffr_fields_captured: contactFields,
				sitestaffr_message_count: this.conversationTranscript.length,
			}, window._sitestaffrGTM.pageContext()));

			// Step 6: Save transcript/finalize usage (fire-and-forget, async)
			// This happens AFTER disconnect/sound so the call feels "over" before persistence.
			if (this.conversationTranscript.length > 0) {
				this.saveTranscript(sessionIdSnapshot, conversationStartTimeSnapshot, endTime, realtimeUsageSnapshot, endedBySnapshot).catch(error => {
					console.error('SiteStaffr: Error during transcript save:', error);
				});
			} else {
				const duration = conversationStartTimeSnapshot ? Math.floor((endTime - conversationStartTimeSnapshot) / 1000) : 0;
				this.finalizeUsage(sessionIdSnapshot, duration).catch(error => {
					console.warn('SiteStaffr: Usage finalization failed after empty transcript:', error);
				});
			}
		}

		/**
		 * Save transcript to WordPress via AJAX.
		 *
		 * Sends conversation transcript directly to WordPress for database storage.
		 * Uses AJAX (same-origin) with nonce authentication.
		 */
		async saveTranscript(sessionId = null, conversationStartTime = null, endTime = null, usageTotals = null, endedBy = null) {

			// Calculate conversation duration in seconds
			const effectiveEndTime = endTime || Date.now();
			const effectiveStartTime = conversationStartTime || this.conversationStartTime;
			const duration = effectiveStartTime ? Math.floor((effectiveEndTime - effectiveStartTime) / 1000) : 0;
			const effectiveSessionId = sessionId || this.sessionId;
			const effectiveUsageTotals = (usageTotals && typeof usageTotals === 'object') ? usageTotals : this.realtimeUsageTotals;

			try {
				// Get nonce from localized script data (check both widget types)
				const nonce = window.sitestaffr_widget_data?.save_nonce || window.sitestaffr_button_data?.save_nonce || '';
				if (!nonce) {
					console.error('SiteStaffr: Missing save nonce - cannot save transcript');
					return;
				}

				// Build form data for AJAX request
				const formData = new FormData();
				const saveAction = (this.config.channelSource === 'button')
					? 'sitestaffr_button_save_conversation'
					: 'sitestaffr_save_conversation';
				formData.append('action', saveAction);
				formData.append('nonce', nonce);
				formData.append('session_id', effectiveSessionId || 'unknown');
				formData.append('duration', duration);
				formData.append('transcript', JSON.stringify(this.conversationTranscript));
				formData.append('realtime_usage', JSON.stringify(effectiveUsageTotals));
				formData.append('channel_source', this.config.channelSource || 'widget');
				formData.append('persona', this.config.persona || 'default');
				formData.append('contact_fields', JSON.stringify(this.contactMemory));
				formData.append('page_url', window.location.href);
				formData.append('page_title', document.title || '');
				if (endedBy) {
					formData.append('ended_by', endedBy);
				}

				// Send AJAX request to WordPress
				const response = await fetch(this.config.ajaxUrl, {
					method: 'POST',
					body: formData,
					credentials: 'same-origin'
				});

				if (!response.ok) {
					console.error('SiteStaffr: Transcript save failed - HTTP error:', response.status);
					return;
				}

				const responseText = await response.text();
				let data = null;
				try {
					data = JSON.parse(responseText);
				} catch (parseError) {
					console.error('SiteStaffr: Transcript save returned non-JSON response');
					return;
				}

				if (data.success) {
				} else {
					console.error('SiteStaffr: Transcript save not successful:', data);
				}
			} catch (error) {
				console.error('SiteStaffr: Transcript save error:', error);
			} finally {
				await this.finalizeUsage(effectiveSessionId, duration);
			}
		}

		/**
		 * Finalize usage in billing system via WordPress AJAX bridge.
		 */
		async finalizeUsage(sessionId, durationSeconds) {
			const safeSessionId = (typeof sessionId === 'string' && sessionId.trim()) ? sessionId.trim() : '';
			const safeDuration = Number.isFinite(durationSeconds) ? Math.max(0, Math.floor(durationSeconds)) : 0;

			if (!safeSessionId) {
				console.warn('SiteStaffr: Skipping usage finalization - missing session_id');
				return;
			}

			const nonce =
				window.sitestaffr_widget_data?.finalize_nonce ||
				window.sitestaffr_button_data?.finalize_nonce ||
				'';

			if (!nonce) {
				console.warn('SiteStaffr: Skipping usage finalization - missing finalize nonce');
				return;
			}

			try {
				const formData = new FormData();
				const capturedEmail = (this.contactMemory && typeof this.contactMemory.email === 'string')
					? this.contactMemory.email.trim()
					: '';
				const capturedPhone = (this.contactMemory && typeof this.contactMemory.phone === 'string')
					? this.contactMemory.phone.trim()
					: '';
				const finalizeAction = (this.config.channelSource === 'button')
					? 'sitestaffr_button_finalize_usage'
					: 'sitestaffr_finalize_usage';
				formData.append('action', finalizeAction);
				formData.append('nonce', nonce);
				formData.append('session_id', safeSessionId);
				formData.append('duration', String(safeDuration));
				formData.append('channel_source', this.config.channelSource || 'widget');
				if (capturedEmail) {
					formData.append('contact_email', capturedEmail);
				}
				if (capturedPhone) {
					formData.append('contact_phone', capturedPhone);
				}

				const response = await fetch(this.config.ajaxUrl, {
					method: 'POST',
					body: formData,
					credentials: 'same-origin'
				});

				if (!response.ok) {
					console.warn('SiteStaffr: Usage finalization HTTP error:', response.status);
					return;
				}

				const responseText = await response.text();
				let payload = null;
				try {
					payload = JSON.parse(responseText);
				} catch (parseError) {
					console.warn('SiteStaffr: Usage finalization returned non-JSON response');
					return;
				}

				if (payload.success) {
				} else {
					console.warn('SiteStaffr: Usage finalization rejected:', payload);
				}
			} catch (error) {
				console.warn('SiteStaffr: Usage finalization failed:', error);
			}
		}

		/**
		 * Toggle conversation (start/end)
		 */
		async toggleConversation() {
			if (!this.inConversation) {
				await this.startConversation();
			} else {
				this.endConversation('user_hangup');
			}
		}

		/**
		 * Clean up all resources
		 */
		cleanup() {
			// Close data channel
			if (this.dataChannel) {
				try {
					this.dataChannel.close();
				} catch (e) {}
				this.dataChannel = null;
			}

			// Close peer connection (this stops audio automatically)
			if (this.peerConnection) {
				try {
					this.peerConnection.close();
				} catch (e) {}
				this.peerConnection = null;
			}

			// Clean up audio element
			if (this.audioElement) {
				this.audioElement.srcObject = null;
				this.audioElement = null;
			}

			// Stop media stream
			this.stopTurnEndWatchdog();
			this.closeMicLevelMeter();
			if (this.mediaStream) {
				this.mediaStream.getTracks().forEach(track => track.stop());
				this.mediaStream = null;
			}

			// Release any cached blob URLs used for sound fallbacks.
			Object.values(this.cachedSoundBlobUrls || {}).forEach(blobUrl => {
				try {
					URL.revokeObjectURL(blobUrl);
				} catch (e) {}
			});
			this.cachedSoundBlobUrls = {};

			// Reset state
			this.shouldAutoHangup = false;
			this.endSessionCalled = false;
			this._farewellSpeechPending = false;
			this._awaitingFarewellSpeech = false;
			this._endedByHint = null;
			this._endSessionMinDelay = 0;
			this.clearAutoHangupFallback();
			this.clearSessionDurationCap();
			this.greetingComplete = false;
			this.initialGreetingInProgress = false;
			this.clearSilenceTimer();
			this.clearUtteranceTimers();
			this.silenceChecksSent = 0;
			this.isUserSpeaking = false;
			this.utteranceViolationCount = 0;
			this.sessionId = null;
			this.conversationStartTime = null;
			this.isEndingConversation = false;
			this._reconnectAttempts = 0;
			this._rateLimitRetries = 0;
			this.realtimeUsageTotals = this.createEmptyRealtimeUsageTotals();
		}
	}

	// Export to window
	window.SiteStaffrCore = SiteStaffrCore;

	/**
	 * Chat window look — shared by the fixed widget and the in-page button.
	 *
	 * The landing card and the chat panel are appended to <body>, so they are siblings of the
	 * element the server styled, not children: no custom property and no attribute reaches them
	 * through the cascade. Everything the owner's settings decided has to be copied across by
	 * hand, and it lives here once so the two widgets cannot drift apart. Before this existed
	 * each widget kept its own list of four variables.
	 *
	 * Only the Chat Window's own settings cross (#331, #332). The launcher's colors and its
	 * Neon skin stay on the launcher: the chat window took both, so a Neon launcher with a
	 * black glow gave the chat black edges, and the Chat Window controls did nothing.
	 */
	const CHAT_STYLE_PROPS = [
		'--ss-corners',
		// The owner's own colors (#314), the ink and text step for each, plus the logo avatar.
		'--ss-bg-custom', '--ss-bg-ink', '--ss-bg-counter', '--ss-bg-text',
		'--ss-header-custom', '--ss-header-ink', '--ss-header-counter', '--ss-header-text',
		'--ss-visitor-custom', '--ss-visitor-ink', '--ss-visitor-counter', '--ss-visitor-text',
		'--ss-ai-custom', '--ss-ai-ink', '--ss-ai-counter', '--ss-ai-text', '--ss-logo'
	];

	/**
	 * Settings → Brand, written into the variables the chat stylesheet reads. Kept as
	 * --widget-* there because the proposal builder (sitestaffr-sales, capture_widget.py)
	 * repaints a prospect's brand by setting exactly those on the panel and the chooser.
	 */
	const CHAT_BRAND_PROPS = {
		'--ss-brand': '--widget-bg-color',
		'--ss-brand-rgb': '--widget-bg-rgb',
		'--ss-brand-text': '--widget-accent-text'
	};

	const escapeHtml = (text) => String(text)
		.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
		.replace(/"/g, '&quot;').replace(/'/g, '&#39;');

	window.SiteStaffrChatStyle = {
		/** Copy the root's chat variables, brand and data-ss-* attributes onto a body-appended element. */
		apply(root, el) {
			if (!root || !el) return;
			const style = getComputedStyle(root);
			CHAT_STYLE_PROPS.forEach((prop) => {
				const val = style.getPropertyValue(prop).trim();
				if (val) el.style.setProperty(prop, val);
			});
			Object.keys(CHAT_BRAND_PROPS).forEach((prop) => {
				const val = style.getPropertyValue(prop).trim();
				if (val) el.style.setProperty(CHAT_BRAND_PROPS[prop], val);
			});
			Array.from(root.attributes).forEach((attr) => {
				if (attr.name.indexOf('data-ss-') === 0) el.setAttribute(attr.name, attr.value);
			});
		},

		/** The business name the server resolved, never an owner-free-text AI label. */
		title(root) {
			const title = root && root.getAttribute('data-ss-title');
			return title && title.trim() ? title.trim() : 'Chat';
		},

		/**
		 * Header identity: initial, business name, and the AI disclosure.
		 *
		 * The disclosure is a literal, not a setting — the visitor has to be able to tell they
		 * are talking to an AI (#250), so no owner control reaches this text. Styles may move it
		 * above or below the name; none may hide it.
		 */
		headerIdentityHtml(root) {
			const title = this.title(root);
			return `<span class="sitestaffr-chat-avatar" aria-hidden="true">${escapeHtml(title.charAt(0).toUpperCase())}</span>
				<div class="sitestaffr-chat-header-identity">
					<span class="sitestaffr-chat-header-title">${escapeHtml(title)}</span>
					<span class="sitestaffr-chat-header-subtitle">AI assistant</span>
				</div>`;
		},

		/** The chooser's eyebrow (business name) above its question. */
		chooserEyebrowHtml(root) {
			return `<span class="sitestaffr-landing-card-eyebrow">${escapeHtml(this.title(root))}</span>`;
		},

		chevronSvg: '<svg class="sitestaffr-landing-tile-chevron" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"></polyline></svg>'
	};

})(window);
