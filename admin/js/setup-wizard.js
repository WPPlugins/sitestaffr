/**
 * SiteStaffr Setup Wizard JavaScript
 *
 * Handles wizard navigation, validation, plan selection,
 * website scan / description generation, and AJAX form submission.
 *
 * All PHP-injected values come from window.sitestaffrWizardData
 * (set via wp_localize_script in class-sitestaffr-admin.php).
 *
 * @package    SiteStaffr
 * @subpackage SiteStaffr/admin/js
 * @since      1.0.0
 */

(function() {
    'use strict';

    var d = window.sitestaffrWizardData;
    if (!d) {
        return;
    }

    document.addEventListener('DOMContentLoaded', function() {

        try {

        // Wizard state
        var currentStep  = 1;
        // 4 when "Your chat window" (#395) is part of the wizard; the server decides (the redesign filter).
        var totalSteps   = d.totalSteps || 3;
        var selectedPlan = null;

        /**
         * Show or clear the connect failure notice above the wizard steps (#339).
         * The text is set with textContent, so a server message can never inject markup.
         */
        function showConnectError(message) {
            var box  = document.getElementById('wizard-connect-error');
            var text = document.getElementById('wizard-connect-error-text');
            if (!box || !text) return;
            if (message) {
                showBotWall(null);
                text.textContent = message;
                box.style.display = 'block';
            } else {
                box.style.display = 'none';
            }
        }

        /**
         * Show or clear the bot protection notice (#479). `allow` carries the address and user
         * agent from the middleware; the block shows only when an address came back. Set with
         * textContent, so a server value can never inject markup. Returns false when the
         * notice is not on the page.
         */
        function showBotWall(allow) {
            var box = document.getElementById('wizard-bot-wall');
            if (!box) return false;
            if (!allow) {
                box.hidden = true;
                return true;
            }
            var ip = typeof allow.ip === 'string' ? allow.ip : '';
            // The user agent alone is forgeable, so it never shows without the address.
            var ua = ip && typeof allow.user_agent === 'string' ? allow.user_agent : '';
            var rows = [['wizard-bot-wall-ip', ip], ['wizard-bot-wall-ua', ua]];
            for (var i = 0; i < rows.length; i++) {
                var dd = document.getElementById(rows[i][0]);
                var dt = document.getElementById(rows[i][0] + '-label');
                if (dd) { dd.textContent = rows[i][1]; dd.hidden = !rows[i][1]; }
                if (dt) dt.hidden = !rows[i][1];
            }
            var allowBox = document.getElementById('wizard-bot-wall-allow');
            if (allowBox) allowBox.hidden = !ip;
            box.hidden = false;
            return true;
        }

        /**
         * Ensure the site is registered with the middleware before proceeding.
         * On failure, shows why and stops: the callback is not invoked, so the wizard
         * never reaches the finish screen on a site that is not connected (#458).
         * The owner fixes the cause and presses the button again to retry.
         */
        function ensureSiteRegistered(callback) {
            var formData = new FormData();
            formData.append('action', 'sitestaffr_wizard_register_site');
            formData.append('nonce', document.getElementById('sitestaffr_wizard_nonce').value);

            var xhr = new XMLHttpRequest();
            xhr.open('POST', d.ajaxUrl, true);
            xhr.onload = function() {
                if (xhr.status === 200) {
                    try {
                        var response = JSON.parse(xhr.responseText);
                        if (response.success) {
                            showConnectError('');
                            showBotWall(null);
                            var connectedBox = document.getElementById('wizard-already-connected');
                            if (connectedBox) connectedBox.style.display = 'none';
                            callback();
                            return;
                        }
                        if (response.data && response.data.reason === 'bot_challenge') {
                            // Stop here (#479): the owner lets SiteStaffr through and presses Next again, or emails support.
                            showConnectError('');
                            var priorBox = document.getElementById('wizard-already-connected');
                            if (priorBox) priorBox.style.display = 'none';
                            if (showBotWall(response.data.allow || {})) {
                                return;
                            }
                        }
                        if (response.data && response.data.reason === 'already_connected') {
                            showBotWall(null);
                            // Stop here (#302): the site is not connected, so the wizard must not
                            // move on or ever say it is. Support has to reconnect it first.
                            showConnectError('');
                            var alreadyBox = document.getElementById('wizard-already-connected');
                            if (alreadyBox) {
                                alreadyBox.style.display = 'block';
                                return;
                            }
                        }
                        if (response.data && response.data.message) {
                            showConnectError(response.data.message);
                        }
                    } catch (e) {}
                }
                console.warn('SiteStaffr: Site registration failed, staying on this step');
                var connectBox = document.getElementById('wizard-connect-error');
                if (connectBox && connectBox.style.display === 'none') {
                    showConnectError(d.i18n.connectionError);
                }
            };
            xhr.onerror = function() {
                console.warn('SiteStaffr: Site registration request failed');
                showConnectError(d.i18n.connectionError);
            };
            xhr.send(formData);
        }

        // DOM elements
        var btnNext       = document.getElementById('btn-next');
        var wizardNav     = document.getElementById('wizard-nav');
        var backToStep1Btn = document.getElementById('back-to-step-1');
        var backToStep2Btn = document.getElementById('back-to-step-2');
        var loadingOverlay = document.getElementById('loading-overlay');

        // ===================================================================
        // Init
        // ===================================================================

        initializeWizard();

        // If returning from Stripe Checkout, auto-advance to Step 3.
        if (d.checkoutComplete === '1') {
            selectedPlan = 'paid';
            ensureSiteRegistered(function() { goToStep(3); });
        }

        function initializeWizard() {
            for (var i = 1; i <= totalSteps; i++) {
                var step = document.getElementById('wizard-step-' + i);
                if (step) {
                    step.style.display = 'none';
                    step.classList.remove('active');
                }
            }

            var step1 = document.getElementById('wizard-step-1');
            if (step1) {
                step1.style.display = 'block';
                step1.classList.add('active');
            }

            updateProgressBar();
            updateNavButtons();

            var firstInput = document.getElementById('business_name');
            if (firstInput) {
                firstInput.focus();
            }
        }

        // ===================================================================
        // Navigation
        // ===================================================================

        function goToStep(step) {
            var healthStep = document.getElementById('wizard-step-health');
            if (healthStep) {
                healthStep.style.display = 'none';
                healthStep.classList.remove('active');
            }
            for (var i = 1; i <= totalSteps; i++) {
                var stepEl = document.getElementById('wizard-step-' + i);
                if (stepEl) {
                    stepEl.style.display = 'none';
                    stepEl.classList.remove('active');
                }
            }

            var targetStep = document.getElementById('wizard-step-' + step);
            if (targetStep) {
                targetStep.style.display = 'block';
                targetStep.classList.add('active');
            }

            currentStep = step;
            updateProgressBar();
            updateNavButtons();

            // Step 2: hide nav (plan cards are the action)
            if (step === 2) {
                if (wizardNav) wizardNav.style.display = 'none';
            }

            // Step 3: hide nav (custom buttons handle completion)
            if (step === 3) {
                if (wizardNav) wizardNav.style.display = 'none';
            }

            // Scroll wizard container into view
            var container = document.querySelector('.sitestaffr-wizard-container');
            if (container) {
                container.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        }

        function updateProgressBar() {
            var progress = (currentStep / totalSteps) * 100;
            var progressFill = document.getElementById('progress-fill');
            if (progressFill) {
                progressFill.style.width = progress + '%';
            }

            var currentStepText = document.getElementById('current-step');
            if (currentStepText) {
                currentStepText.textContent = currentStep;
            }

            for (var i = 1; i <= totalSteps; i++) {
                var indicator = document.getElementById('step-indicator-' + i);
                if (indicator) {
                    indicator.classList.remove('active', 'completed');
                    if (i < currentStep) {
                        indicator.classList.add('completed');
                    } else if (i === currentStep) {
                        indicator.classList.add('active');
                    }
                }
            }
        }

        function updateNavButtons() {
            if (currentStep === 1) {
                if (btnNext) {
                    btnNext.innerHTML = d.i18n.next + ' <span class="dashicons dashicons-arrow-right-alt"></span>';
                    btnNext.disabled = false;
                }
                if (wizardNav) wizardNav.style.display = 'flex';
            } else {
                // Steps 2 and 3 hide the default nav
                if (wizardNav) wizardNav.style.display = 'none';
            }
        }

        // ===================================================================
        // Step 1: Validation & Next
        // ===================================================================

        function validateStep1() {
            clearErrors();

            var businessName  = document.getElementById('business_name').value.trim();
            var businessPhone = document.getElementById('business-phone-step1').value.trim();

            if (!businessName) {
                showError('business_name', d.i18n.businessNameRequired);
                return false;
            }

            // Phone is optional and format-flexible (international-friendly):
            // when provided, just sanity-check it has enough digits.
            if (businessPhone) {
                var phoneDigits = businessPhone.replace(/\D/g, '');
                if (phoneDigits.length < 7) {
                    showError('business-phone-step1', d.i18n.invalidPhone);
                    return false;
                }
            }

            if (ht && !healthAnswer()) {
                var ask = document.getElementById('health-ask');
                if (ask) {
                    var askError = document.createElement('span');
                    askError.className = 'sitestaffr-error-msg';
                    askError.textContent = ht.answerRequired;
                    ask.appendChild(askError);
                }
                return false;
            }

            var businessEmail = document.getElementById('business-email-step1').value.trim();
            if (!businessEmail) {
                showError('business-email-step1', 'Business email is required.');
                return false;
            }
            if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(businessEmail)) {
                showError('business-email-step1', 'Please enter a valid email address.');
                return false;
            }

            return true;
        }

        function showError(fieldId, message) {
            var field = document.getElementById(fieldId);
            if (field) {
                field.classList.add('sitestaffr-error');
                var errorEl = document.createElement('span');
                errorEl.className = 'sitestaffr-error-msg';
                errorEl.textContent = message;
                field.parentNode.appendChild(errorEl);
            }
        }

        function clearErrors() {
            var errorFields = document.querySelectorAll('.sitestaffr-error');
            errorFields.forEach(function(field) {
                field.classList.remove('sitestaffr-error');
            });
            var errorMsgs = document.querySelectorAll('.sitestaffr-error-msg');
            errorMsgs.forEach(function(msg) {
                msg.remove();
            });
        }

        // "How did you find SiteStaffr?" (#312): "Something else" opens one short box.
        var foundViaSelect = document.getElementById('found-via');
        var foundViaOther = document.getElementById('found-via-other');
        if (foundViaSelect && foundViaOther) {
            var syncFoundVia = function() {
                foundViaSelect.classList.toggle('is-filled', foundViaSelect.value !== '');
                foundViaOther.hidden = foundViaSelect.value !== 'other';
            };
            foundViaSelect.addEventListener('change', syncFoundVia);
        }

        // Save Step 1 data via AJAX, then advance to Step 2
        function saveStep1Data() {
            var businessName       = document.getElementById('business_name').value.trim();
            var businessPhoneField = document.getElementById('business-phone-step1');
            var businessPhone      = businessPhoneField ? businessPhoneField.value.trim() : '';

            var formData = new FormData();
            formData.append('action', 'sitestaffr_save_wizard');
            formData.append('nonce', document.getElementById('sitestaffr_wizard_nonce').value);
            formData.append('wizard_complete', '0');
            formData.append('business_name', businessName);
            if (businessPhone) {
                formData.append('business_phone_step1', businessPhone);
            }

            var businessEmail = document.getElementById('business-email-step1').value.trim();
            if (businessEmail) {
                formData.append('business_email', businessEmail);
            }

            var foundVia = document.getElementById('found-via');
            if (foundVia) {
                formData.append('found_via', foundVia.value);
                var foundViaText = document.getElementById('found-via-other');
                if (foundVia.value === 'other' && foundViaText) {
                    formData.append('found_via_other', foundViaText.value.trim());
                }
            }

            var xhr = new XMLHttpRequest();
            xhr.open('POST', d.ajaxUrl, true);

            xhr.onload = function() {
                if (xhr.status === 200 || xhr.status === 304) {
                    try {
                        var response = JSON.parse(xhr.responseText);
                        if (response.success) {
                            ensureSiteRegistered(function() {
                                afterStep1();
                                maybeStartBackgroundScan();
                            });
                        } else {
                            alert(response.data && response.data.message ? response.data.message : d.i18n.saveError);
                        }
                    } catch (e) {
                        // Still advance if response parsing fails
                        ensureSiteRegistered(function() {
                            afterStep1();
                            maybeStartBackgroundScan();
                        });
                    }
                } else {
                    alert(d.i18n.saveError);
                }
            };

            xhr.onerror = function() {
                alert(d.i18n.connectionError);
            };

            xhr.send(formData);
        }

        // ===================================================================
        // Health data terms (#765): a Yes on step 1 shows the terms before the plan.
        // ===================================================================

        var ht = d.healthTerms || null;

        function healthAnswer() {
            var picked = document.querySelector('input[name="handles_patient_info"]:checked');
            return picked ? picked.value : '';
        }

        function healthPost(action, fields, onDone) {
            var formData = new FormData();
            formData.append('action', action);
            formData.append('nonce', document.getElementById('sitestaffr_wizard_nonce').value);
            Object.keys(fields).forEach(function(key) { formData.append(key, fields[key]); });
            var xhr = new XMLHttpRequest();
            xhr.open('POST', d.ajaxUrl, true);
            xhr.onload = function() {
                var response = null;
                try { response = JSON.parse(xhr.responseText); } catch (e) {}
                onDone(response && typeof response === 'object' ? response : { success: false });
            };
            xhr.onerror = function() { onDone({ success: false }); };
            xhr.send(formData);
        }

        function healthError(message) {
            var box = document.getElementById('health-error');
            if (!box) return;
            box.textContent = message || '';
            box.style.display = message ? 'block' : 'none';
        }

        function afterStep1() {
            if (!ht || !document.getElementById('wizard-step-health')) {
                goToStep(2);
                return;
            }
            var yes = healthAnswer() === '1';
            healthPost('sitestaffr_wizard_health_flag', { handles_patient_info: yes ? '1' : '0' }, function(response) {
                var accepted = ht.accepted || (response.success && response.data && response.data.accepted);
                if (yes && !accepted) {
                    showHealthStep();
                } else {
                    goToStep(2);
                }
            });
        }

        function showHealthStep() {
            goToStep(1);
            if (wizardNav) wizardNav.style.display = 'none';
            var step1 = document.getElementById('wizard-step-1');
            if (step1) {
                step1.style.display = 'none';
                step1.classList.remove('active');
            }
            var healthStep = document.getElementById('wizard-step-health');
            healthStep.style.display = 'block';
            healthStep.classList.add('active');
            var indicator = document.getElementById('step-indicator-1');
            if (indicator) {
                indicator.classList.remove('active');
                indicator.classList.add('completed');
            }
            healthError('');
            var nameField = document.getElementById('ht_name');
            if (nameField) nameField.focus();
        }

        function setInviteMode(on) {
            document.getElementById('health-accept-box').style.display = on ? 'none' : 'block';
            document.getElementById('health-invite-box').style.display = on ? 'block' : 'none';
            document.getElementById('health-accept').style.display = on ? 'none' : '';
            document.getElementById('health-send').style.display = on ? '' : 'none';
            healthError('');
        }

        (function initHealthStep() {
            if (!ht || !document.getElementById('wizard-step-health')) return;
            var acceptBtn = document.getElementById('health-accept');
            var sendBtn   = document.getElementById('health-send');
            var sent      = false;

            function backToStep1() {
                goToStep(1);
            }
            document.getElementById('health-back').addEventListener('click', backToStep1);
            document.getElementById('health-change').addEventListener('click', backToStep1);
            document.getElementById('health-show-invite').addEventListener('click', function() { setInviteMode(true); });
            document.getElementById('health-hide-invite').addEventListener('click', function() { setInviteMode(false); });

            var nameInput = document.getElementById('business_name');
            var practice  = document.getElementById('health-practice');
            if (nameInput && practice) {
                nameInput.addEventListener('input', function() {
                    if (nameInput.value.trim()) practice.textContent = nameInput.value.trim();
                });
            }

            document.getElementById('health-download').addEventListener('click', function() {
                var terms = document.getElementById('health-terms-text');
                if (!terms) return;
                var page = '<!DOCTYPE html><html><head><meta charset="utf-8"><title>' + ht.stepLabel + '</title></head><body>' + terms.innerHTML + '</body></html>';
                var link = document.createElement('a');
                link.href = URL.createObjectURL(new Blob([page], { type: 'text/html' }));
                link.download = 'sitestaffr-health-data-terms-1.0.html';
                document.body.appendChild(link);
                link.click();
                link.remove();
            });

            acceptBtn.addEventListener('click', function() {
                var name  = document.getElementById('ht_name').value.trim();
                var title = document.getElementById('ht_title').value.trim();
                var box   = document.getElementById('ht_authority');
                if (!name) { healthError(ht.nameRequired); return; }
                if (!title) { healthError(ht.titleRequired); return; }
                if (!box.checked) { healthError(ht.authority); return; }
                healthError('');
                acceptBtn.disabled = true;
                healthPost('sitestaffr_wizard_health_accept', { ht_name: name, ht_title: title, ht_authority: '1' }, function(response) {
                    acceptBtn.disabled = false;
                    if (response.success) {
                        ht.accepted = true;
                        goToStep(2);
                        return;
                    }
                    healthError(response.data && response.data.message ? response.data.message : d.i18n.connectionError);
                });
            });

            sendBtn.addEventListener('click', function() {
                if (sent) {
                    goToStep(2);
                    return;
                }
                var name  = document.getElementById('ht_invite_name').value.trim();
                var email = document.getElementById('ht_invite_email').value.trim();
                if (!name || !email) { healthError(ht.inviteRequired); return; }
                healthError('');
                sendBtn.disabled = true;
                healthPost('sitestaffr_wizard_health_invite', { ht_name: name, ht_email: email }, function(response) {
                    sendBtn.disabled = false;
                    if (!response.success) {
                        healthError(response.data && response.data.message ? response.data.message : d.i18n.connectionError);
                        return;
                    }
                    sent = true;
                    var note = document.getElementById('health-sent');
                    note.textContent = ht.sent.replace('%s', name);
                    note.style.display = 'block';
                    document.getElementById('health-invite-box').style.display = 'none';
                    sendBtn.textContent = ht['continue'];
                });
            });
        })();

        // Next button — only active on Step 1
        if (btnNext) {
            btnNext.addEventListener('click', function(e) {
                e.preventDefault();
                if (currentStep === 1 && validateStep1()) {
                    saveStep1Data();
                }
            });
        }

        // Back navigation is unified on the per-step back links (the old
        // global Previous button was a duplicate and is gone from the markup).

        // ===================================================================
        // Step 2: Plan Selection
        // ===================================================================

        var checkoutMsg = document.getElementById('wizard-checkout-msg');

        function hideCheckoutMessage() {
            if (checkoutMsg) {
                checkoutMsg.hidden = true;
            }
        }

        // Refusals are answers, not failures: the owner already has a plan or checkout did not open.
        function showCheckoutMessage(title, message, canContinue, isError) {
            if (!checkoutMsg) {
                return;
            }
            checkoutMsg.className = 'sitestaffr-wizard-checkout-msg' + (isError ? ' is-error' : '');
            checkoutMsg.setAttribute('role', isError ? 'alert' : 'status');
            checkoutMsg.querySelector('.dashicons').className = 'dashicons ' + (isError ? 'dashicons-warning' : 'dashicons-yes-alt');
            document.getElementById('wizard-checkout-msg-title').textContent = title;
            document.getElementById('wizard-checkout-msg-body').textContent = message;
            document.getElementById('wizard-checkout-msg-continue').hidden = !canContinue;
            checkoutMsg.hidden = false;
        }

        function showCheckoutFailed() {
            showCheckoutMessage(d.i18n.checkoutDidNotOpen, d.i18n.checkoutNothingCharged, false, true);
        }

        var checkoutContinue = document.getElementById('wizard-checkout-msg-continue');
        if (checkoutContinue) {
            checkoutContinue.addEventListener('click', function() {
                goToStep(3);
            });
        }

        function startHostedCheckout(plan) {
            var formData = new FormData();
            formData.append('action', 'sitestaffr_create_wizard_checkout');
            formData.append('nonce', document.getElementById('sitestaffr_wizard_nonce').value);
            formData.append('plan_name', plan);

            hideCheckoutMessage();
            loadingOverlay.style.display = 'flex';

            var xhr = new XMLHttpRequest();
            xhr.open('POST', d.ajaxUrl, true);

            xhr.onload = function() {
                loadingOverlay.style.display = 'none';

                var response = null;
                try {
                    response = JSON.parse(xhr.responseText);
                } catch (e) {
                    response = null;
                }

                if (response && response.success && response.data && response.data.checkoutUrl) {
                    window.location.href = response.data.checkoutUrl;
                    return;
                }

                var data = response && response.data ? response.data : null;
                if (xhr.status === 200 && data && data.title && data.message) {
                    var hasPlan = data.reason === 'same_plan' || data.reason === 'has_plan';
                    showCheckoutMessage(data.title, data.message, hasPlan, !hasPlan);
                    return;
                }

                showCheckoutFailed();
            };

            xhr.onerror = function() {
                loadingOverlay.style.display = 'none';
                showCheckoutFailed();
            };

            xhr.send(formData);
        }

        // The plan cards share one handler: the free trial and the site's own plan just
        // advance, the paid plans go to hosted checkout.
        var planButtons = document.querySelectorAll('.sitestaffr-plan-select-btn');
        planButtons.forEach(function(btn) {
            btn.addEventListener('click', function(e) {
                e.preventDefault();
                var plan = this.getAttribute('data-plan');
                if (plan === 'current') {
                    goToStep(3);
                    return;
                }
                selectedPlan = plan;
                if (selectedPlan === 'free') {
                    goToStep(3);
                    return;
                }
                startHostedCheckout(selectedPlan);
            });
        });

        // Agency code (#520). The site is registered before step 2, so Connect links it at once.
        // The plan buttons work the same with or without a code. Text goes in with textContent only.
        (function initAgencyBox() {
            var form   = document.getElementById('sitestaffr-agency-form');
            var done   = document.getElementById('sitestaffr-agency-done');
            var input  = document.getElementById('sitestaffr-agency-code');
            var button = document.getElementById('sitestaffr-agency-connect');
            var msg    = document.getElementById('sitestaffr-agency-msg');
            var note   = document.getElementById('sitestaffr-agency-note');
            var undo   = document.getElementById('sitestaffr-agency-undo');
            if (!form || !done || !input || !button) return;
            var box = form.parentNode;

            function post(action, fields, onDone) {
                var formData = new FormData();
                formData.append('action', action);
                formData.append('nonce', document.getElementById('sitestaffr_wizard_nonce').value);
                formData.append('source', 'setup');
                Object.keys(fields).forEach(function(k) { formData.append(k, fields[k]); });
                var xhr = new XMLHttpRequest();
                xhr.open('POST', d.ajaxUrl, true);
                xhr.onload = function() {
                    var response = null;
                    try { response = JSON.parse(xhr.responseText); } catch (e) {}
                    onDone(response && typeof response === 'object' ? response : { success: false, data: {} });
                };
                xhr.onerror = function() { onDone({ success: false, data: {} }); };
                xhr.send(formData);
            }

            function setLocked(locked) {
                input.disabled  = locked;
                button.disabled = locked;
                input.classList.toggle('sitestaffr-input-inactive', locked);
            }

            function hasPlanAlready() {
                var step = document.getElementById('wizard-step-2');
                var kind = step ? step.getAttribute('data-plan-state') : '';
                return kind === 'paid' || kind === 'free' || kind === 'comped';
            }

            function showMessage(kind, text, noteText) {
                msg.hidden = !text;
                msg.className = 'sitestaffr-agency-msg' + (kind ? ' is-' + kind : '');
                msg.setAttribute('role', kind === 'error' ? 'alert' : 'status');
                msg.querySelector('.dashicons').className = 'dashicons ' + (kind === 'wait' ? 'dashicons-clock' : 'dashicons-warning');
                msg.querySelector('.sitestaffr-agency-msg-text').textContent = text || '';
                note.hidden = !noteText;
                note.textContent = noteText || '';
                input.classList.toggle('sitestaffr-error', kind === 'error');
            }

            function showConnected(agency) {
                document.getElementById('sitestaffr-agency-done-title').textContent = agency.setup_title || '';
                document.getElementById('sitestaffr-agency-done-body').textContent  = agency.setup_body || '';
                form.hidden = true;
                done.hidden = false;
                box.classList.add('is-on');
            }

            function showForm() {
                done.hidden = true;
                form.hidden = false;
                box.classList.remove('is-on');
                input.value = '';
                showMessage('', '', '');
            }

            function connect() {
                var code = input.value.trim();
                if (!code || button.disabled) {
                    input.focus();
                    return;
                }
                setLocked(true);
                post('sitestaffr_agency_connect', { code: code }, function(response) {
                    var data = response.data || {};
                    if (response.success && data.agency) {
                        setLocked(false);
                        showConnected(data.agency);
                        return;
                    }
                    if (data.code === 'too_many_tries') {
                        showMessage('wait', data.message, hasPlanAlready() ? d.i18n.agencyWaitNoteHasPlan : d.i18n.agencyWaitNote);
                        setTimeout(function() { setLocked(false); }, Math.max(1, data.retry_minutes || 15) * 60000);
                        return;
                    }
                    setLocked(false);
                    showMessage('error', data.message || d.i18n.connectionError, data.code === 'invalid_code' ? (hasPlanAlready() ? d.i18n.agencyWrongNoteHasPlan : d.i18n.agencyWrongNote) : '');
                    input.focus();
                });
            }

            button.addEventListener('click', connect);
            input.addEventListener('keydown', function(e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    connect();
                }
            });
            if (undo) {
                undo.addEventListener('click', function() {
                    undo.disabled = true;
                    var undoMsg = document.getElementById('sitestaffr-agency-undo-msg');
                    post('sitestaffr_agency_remove', {}, function(response) {
                        undo.disabled = false;
                        if (undoMsg) {
                            undoMsg.hidden = !!response.success;
                            undoMsg.textContent = response.success ? '' : d.i18n.connectionError;
                        }
                        if (response.success) {
                            showForm();
                        }
                    });
                });
            }

            if (d.agency && d.agency.status === 'connected') {
                showConnected(d.agency);
            }
        })();

        if (backToStep1Btn) {
            backToStep1Btn.addEventListener('click', function(e) {
                e.preventDefault();
                goToStep(1);
            });
        }

        if (backToStep2Btn) {
            backToStep2Btn.addEventListener('click', function(e) {
                e.preventDefault();
                goToStep(2);
            });
        }

        // ===================================================================
        // Step 3: Completion
        // ===================================================================

        // Is "Your chat window" (#395) part of this wizard, and did its script load?
        function hasLookStep() {
            return totalSteps > 3 && !!window.SiteStaffrWizardLook;
        }

        function completeWizard() {
            loadingOverlay.style.display = 'flex';

            var formData = new FormData();
            formData.append('action', 'sitestaffr_save_wizard');
            formData.append('nonce', document.getElementById('sitestaffr_wizard_nonce').value);
            formData.append('wizard_complete', '1');
            formData.append('business_name', document.getElementById('business_name').value.trim());

            var businessPhone = document.getElementById('business-phone-step1');
            if (businessPhone && businessPhone.value.trim()) {
                formData.append('business_phone_step1', businessPhone.value.trim());
            }

            var businessEmail = document.getElementById('business-email-step1');
            if (businessEmail && businessEmail.value.trim()) {
                formData.append('business_email', businessEmail.value.trim());
            }

            if (selectedPlan) {
                formData.append('selected_plan', selectedPlan);
            }

            var xhr = new XMLHttpRequest();
            xhr.open('POST', d.ajaxUrl, true);

            xhr.onload = function() {
                loadingOverlay.style.display = 'none';

                if (xhr.status === 200 || xhr.status === 304) {
                    // The wizard is saved and complete either way. With the chat window screen
                    // (#395) the owner sees it before the completion screen; it reads the
                    // business description step 3 just saved.
                    if (hasLookStep()) {
                        goToStep(4);
                        window.SiteStaffrWizardLook.open(showWizardComplete);
                    } else {
                        showWizardComplete();
                    }
                } else {
                    alert(d.i18n.saveError);
                }
            };

            xhr.onerror = function() {
                loadingOverlay.style.display = 'none';
                alert(d.i18n.connectionError);
            };

            xhr.send(formData);
        }

        function showWizardComplete() {
            // Step 3 ends the 3-step wizard; step 4 ends the wizard that has the chat window screen.
            var stepEl = document.getElementById('wizard-step-' + (hasLookStep() ? 4 : 3));
            if (stepEl) {
                // "Meet your agent" — skippable live test. The tokenized link
                // flags the session is_test_call so it stays out of stats,
                // leads, and notification emails.
                var meetAgentHtml = '';
                if (d.testWidgetUrl) {
                    meetAgentHtml =
                        '<a href="' + d.testWidgetUrl + '" target="_blank" rel="noopener" class="sitestaffr-btn-dashboard">' +
                        '<span class="dashicons dashicons-microphone"></span> ' + d.i18n.meetYourAgent +
                        '</a>' +
                        '<p class="sitestaffr-meet-agent-note">' + d.i18n.meetYourAgentNote + '</p>';
                }

                stepEl.innerHTML =
                    '<div class="sitestaffr-step-content sitestaffr-completion">' +
                    '<div class="sitestaffr-success-icon"><span class="dashicons dashicons-yes-alt"></span></div>' +
                    '<h2>' + d.i18n.allSet + '</h2>' +
                    '<p class="sitestaffr-step-description">' + d.i18n.allSetDesc + '</p>' +
                    meetAgentHtml +
                    // The wizard seeds a starter set of pages, so point at where the rest
                    // can be added instead of leaving "your AI knows your site" implied (#240).
                    (d.knowledgeUrl && d.i18n.reviewKnowledge
                        ? '<a href="' + d.knowledgeUrl + '" class="sitestaffr-btn-dashboard-secondary">' +
                          '<span class="sitestaffr-dashboard-link-text">' + d.i18n.reviewKnowledge + '</span> <span class="dashicons dashicons-arrow-right-alt2"></span>' +
                          '</a>'
                        : '') +
                    '<a href="' + d.dashboardUrl + '" class="sitestaffr-btn-dashboard-secondary">' +
                    '<span class="sitestaffr-dashboard-link-text">' + d.i18n.skipToDashboard + '</span> <span class="dashicons dashicons-arrow-right-alt2"></span>' +
                    '</a>' +
                    '</div>';
            }
            if (wizardNav) wizardNav.style.display = 'none';

            // Update progress bar to 100%
            var progressFill = document.getElementById('progress-fill');
            if (progressFill) progressFill.style.width = '100%';

            for (var i = 1; i <= totalSteps; i++) {
                var indicator = document.getElementById('step-indicator-' + i);
                if (indicator) {
                    indicator.classList.remove('active');
                    indicator.classList.add('completed');
                }
            }
        }

        // Step-3 validation speaks inline; no native dialogs on the last step.
        var step3Error = document.getElementById('wizard-step3-error');

        function showStep3Error(message) {
            step3Error.textContent = message;
            step3Error.style.display = 'block';
            step3Error.scrollIntoView({ block: 'nearest' });
        }

        function clearStep3Error() {
            if (step3Error) step3Error.style.display = 'none';
        }

        // Save & Finish button — save enhancement data, then complete
        var saveEnhancementBtn = document.getElementById('save-enhancement');
        if (saveEnhancementBtn) {
            saveEnhancementBtn.addEventListener('click', function() {
                clearStep3Error();

                var hoursValue = '';
                var selectedHoursRadio = document.querySelector('input[name="business_hours_option"]:checked');
                if (!selectedHoursRadio) {
                    showStep3Error(d.i18n.selectHours);
                    return;
                }
                if (selectedHoursRadio.value === 'custom') {
                    hoursValue = collectScheduleData();
                } else {
                    hoursValue = selectedHoursRadio.value;
                }

                var description = '';
                var manualContainer = document.getElementById('manual-entry-option');
                var manualTextarea  = document.getElementById('business_description');
                var generatedText   = document.getElementById('generated-text');

                if (manualContainer && manualContainer.style.display !== 'none' && manualTextarea && manualTextarea.value.trim()) {
                    description = manualTextarea.value.trim();
                } else if (generatedText && generatedText.textContent.trim()) {
                    description = generatedText.textContent.trim();
                }

                // A scan still in flight must not block setup: finish with no
                // description, and the owner generates or writes one later from
                // Settings (the note under the scan says exactly that).
                if (!description && scanState !== 'running') {
                    if (manualContainer && manualContainer.style.display !== 'none') {
                        showStep3Error(d.i18n.addDescription);
                    } else {
                        showStep3Error(d.i18n.generateDescription);
                    }
                    return;
                }

                saveEnhancementBtn.disabled = true;
                loadingOverlay.style.display = 'flex';

                var xhr = new XMLHttpRequest();
                xhr.open('POST', d.ajaxUrl, true);
                xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');

                xhr.onload = function() {
                    loadingOverlay.style.display = 'none';
                    saveEnhancementBtn.disabled = false;

                    if (xhr.status === 200) {
                        try {
                            var response = JSON.parse(xhr.responseText);
                            if (response.success) {
                                completeWizard();
                            } else {
                                alert(response.data && response.data.message ? response.data.message : d.i18n.saveError);
                            }
                        } catch (e) {
                            alert(d.i18n.saveEnhancementError);
                        }
                    } else {
                        alert(d.i18n.saveEnhancementError);
                    }
                };

                xhr.onerror = function() {
                    loadingOverlay.style.display = 'none';
                    saveEnhancementBtn.disabled = false;
                    alert(d.i18n.connectionError);
                };

                var formBody = 'action=sitestaffr_save_enhancement';
                formBody += '&nonce=' + encodeURIComponent(document.getElementById('sitestaffr_wizard_nonce').value);
                formBody += '&business_hours=' + encodeURIComponent(hoursValue);
                formBody += '&business_description=' + encodeURIComponent(description);

                xhr.send(formBody);
            });
        }

        // ===================================================================
        // Phone Number Formatting
        // ===================================================================

        // Phone stays free-form (no US-only input mask — international numbers
        // are welcome). Blur just sanity-checks the digit count when non-empty.
        var phoneFieldStep1 = document.getElementById('business-phone-step1');
        if (phoneFieldStep1) {
            phoneFieldStep1.addEventListener('blur', function() {
                var phone   = this.value.replace(/\D/g, '');
                var errorEl = document.getElementById('business-phone-error');

                if (phone.length > 0 && phone.length < 7) {
                    if (errorEl) errorEl.style.display = 'block';
                    this.style.borderColor = '#d63638';
                } else {
                    if (errorEl) errorEl.style.display = 'none';
                    this.style.borderColor = '';
                }
            });
        }

        // ===================================================================
        // Schedule Builder (Step 3)
        // ===================================================================

        function generateTimeOptions() {
            var times = [];
            for (var hour = 0; hour < 24; hour++) {
                for (var min = 0; min < 60; min += 30) {
                    var displayHour = hour === 0 ? 12 : (hour > 12 ? hour - 12 : hour);
                    var ampm        = hour < 12 ? 'AM' : 'PM';
                    var displayMin  = min < 10 ? '0' + min : '' + min;
                    times.push(displayHour + ':' + displayMin + ' ' + ampm);
                }
            }
            return times;
        }

        function initScheduleBuilder() {
            var days  = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];
            var times = generateTimeOptions();

            days.forEach(function(day, index) {
                var startSelect = document.querySelector('.start-time[data-day="' + day + '"]');
                var endSelect   = document.querySelector('.end-time[data-day="' + day + '"]');

                if (startSelect && endSelect) {
                    times.forEach(function(time) {
                        var opt1 = document.createElement('option');
                        opt1.value = time;
                        opt1.textContent = time;
                        startSelect.appendChild(opt1);

                        var opt2 = document.createElement('option');
                        opt2.value = time;
                        opt2.textContent = time;
                        endSelect.appendChild(opt2);
                    });

                    // Seed every day so a weekend switched to Open never saves 12:00 AM to 12:00 AM.
                    startSelect.value = '9:00 AM';
                    endSelect.value   = '5:00 PM';
                }
            });
        }

        function toggleDayInputs(day, isOpen) {
            var timeInputs  = document.querySelector('.sitestaffr-time-inputs[data-day="' + day + '"]');
            var toggleLabel = document.querySelector('.day-open-toggle[data-day="' + day + '"] + .toggle-label');

            if (timeInputs) timeInputs.style.display = isOpen ? 'flex' : 'none';
            if (toggleLabel) toggleLabel.textContent = isOpen ? d.i18n.open : d.i18n.closed;
        }

        function attachScheduleEventListeners() {
            var toggles = document.querySelectorAll('.day-open-toggle');
            toggles.forEach(function(toggle) {
                toggle.addEventListener('change', function() {
                    toggleDayInputs(this.getAttribute('data-day'), this.checked);
                });
            });
        }

        var customHoursRadio = document.getElementById('hours_custom');
        var scheduleBuilder  = document.getElementById('schedule-builder');

        if (customHoursRadio && scheduleBuilder) {
            initScheduleBuilder();
            attachScheduleEventListeners();

            customHoursRadio.addEventListener('change', function() {
                if (this.checked) scheduleBuilder.style.display = 'block';
            });

            var otherHoursRadios = document.querySelectorAll('input[name="business_hours_option"]:not(#hours_custom)');
            otherHoursRadios.forEach(function(radio) {
                radio.addEventListener('change', function() {
                    if (this.checked) scheduleBuilder.style.display = 'none';
                });
            });
        }

        function collectScheduleData() {
            var schedule  = [];
            var days      = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];
            var dayNames  = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

            days.forEach(function(day, index) {
                var toggle = document.querySelector('.day-open-toggle[data-day="' + day + '"]');
                if (toggle && toggle.checked) {
                    var start = document.querySelector('.start-time[data-day="' + day + '"]').value;
                    var end   = document.querySelector('.end-time[data-day="' + day + '"]').value;
                    schedule.push(dayNames[index] + ': ' + start + '-' + end);
                } else {
                    schedule.push(dayNames[index] + ': Closed');
                }
            });

            return schedule.join(', ');
        }

        // ===================================================================
        // Website Scan & Manual Description Toggle
        // ===================================================================

        var manualEntry = document.getElementById('manual-entry-option');
        var generatedContainer = document.getElementById('generated-description');
        var generatedTextEl = document.getElementById('generated-text');

        // Where the identity scan stands: 'idle' | 'running' | 'done' | 'manual'.
        // While it is running the owner can still finish — see the Save & Finish
        // handler — so a slow scan never dead-ends setup.
        var scanState = 'idle';
        var syncedPageCount = 0;

        function showManualDescription(prefillFromGenerated) {
            var manualTextarea = document.getElementById('business_description');
            scanState = 'manual';
            if (generatedContainer) generatedContainer.style.display = 'none';
            if (manualEntry) manualEntry.style.display = 'block';

            if (prefillFromGenerated && generatedTextEl && manualTextarea) {
                manualTextarea.value = generatedTextEl.textContent;
            }
            if (manualTextarea) {
                manualTextarea.focus();
                updateCharCount();
            }
        }

        function showGeneratedDescription(text) {
            scanState = 'done';
            if (generatedTextEl && typeof text === 'string') {
                generatedTextEl.textContent = text;
            }
            if (manualEntry) manualEntry.style.display = 'none';
            if (generatedContainer) generatedContainer.style.display = 'block';

            // Lead with the pages, not the paragraph: owners read the paragraph as
            // "everything the AI knows" when the page count is only a caption.
            var title = document.getElementById('generated-title');
            if (title && syncedPageCount > 0) {
                title.textContent = (d.i18n.readPagesTitle || 'Your agent read %d pages of your site')
                    .replace('%d', syncedPageCount);
            }
            var source = document.getElementById('generated-source');
            if (source && syncedPageCount > 0) {
                source.textContent = (d.i18n.learnedFromPages || '')
                    .replace('%d', syncedPageCount);
            }

            // The description is clamped; only offer to expand it when there is
            // actually more to read.
            var wrap = document.getElementById('generated-text-wrap');
            var toggle = document.getElementById('btn-toggle-generated');
            if (wrap && toggle) {
                wrap.classList.add('is-clamped');
                toggle.style.display = (wrap.scrollHeight > wrap.clientHeight + 1) ? '' : 'none';
                toggle.textContent = d.i18n.readFullDescription || 'Read full description';
            }
        }

        var toggleGeneratedBtn = document.getElementById('btn-toggle-generated');
        if (toggleGeneratedBtn) {
            toggleGeneratedBtn.addEventListener('click', function() {
                var wrap = document.getElementById('generated-text-wrap');
                if (!wrap) return;
                var clamped = wrap.classList.toggle('is-clamped');
                this.textContent = clamped
                    ? (d.i18n.readFullDescription || 'Read full description')
                    : (d.i18n.showLessDescription || 'Show less');
            });
        }

        var scanBtn = document.getElementById('btn-scan-website');
        var scanHero = document.getElementById('scan-hero');
        var scanPollTimer = null;

        /**
         * The identity job runs on the SERVER (cron), so the site keeps being learned
         * even if the owner reloads, closes the tab, or quits the browser. The wizard
         * only starts it and reports its progress.
         */
        function maybeStartBackgroundScan() {
            if (scanState !== 'idle') {
                return;
            }
            triggerScan();
        }

        function identityAjax(action) {
            return new Promise(function(resolve, reject) {
                var xhr = new XMLHttpRequest();
                xhr.open('POST', d.ajaxUrl, true);
                xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
                xhr.timeout = 30000;
                xhr.onload = function() {
                    try {
                        resolve(JSON.parse(xhr.responseText));
                    } catch (e) {
                        reject(new Error('Invalid response'));
                    }
                };
                xhr.onerror = function() { reject(new Error('Request failed')); };
                xhr.ontimeout = function() { reject(new Error('Request timed out')); };
                xhr.send('action=' + encodeURIComponent(action) + '&nonce=' + encodeURIComponent(d.identityJobNonce));
            });
        }

        function showScanProgress() {
            var showcase = document.getElementById('scan-showcase');
            if (scanHero) scanHero.style.display = 'none';
            if (showcase) showcase.style.display = 'block';
            if (scanBtn) scanBtn.disabled = true;
        }

        function renderJobProgress(job) {
            var statusText = document.getElementById('scan-status-text');
            var statusDetail = document.getElementById('scan-status-detail');
            var progressBar = document.getElementById('scan-progress-bar');

            if (progressBar) progressBar.style.width = (job.percent || 5) + '%';

            if (statusText) {
                if (job.status === 'generating') {
                    statusText.textContent = d.i18n.scanWriting || 'Writing your business description...';
                } else if (job.total > 0) {
                    statusText.textContent = (d.i18n.scanLearning || 'Learning your website: page %1 of %2...')
                        .replace('%1', Math.min(job.done + 1, job.total))
                        .replace('%2', job.total);
                } else {
                    statusText.textContent = d.i18n.scanPreparing || 'Finding your best pages...';
                }
            }
            if (statusDetail) statusDetail.textContent = job.current || '';
        }

        function handleJobFailure(job) {
            scanState = 'idle';
            var showcase = document.getElementById('scan-showcase');
            if (showcase) showcase.style.display = 'none';
            if (scanBtn) scanBtn.disabled = false;

            if (job && job.error_code === 'scan_rate_limited') {
                if (scanHero) scanHero.style.display = '';
                // At the daily cap the owner can still finish: open the box to write it by hand.
                showManualDescription(false);
                showStep3Error(job.error || d.i18n.scanRateLimited || 'Generation limit reached.');
                return;
            }

            // Anything else: fall back to writing it by hand, with the reason shown.
            showManualDescription(false);
            showStep3Error((job && job.error) || d.i18n.scanFailed || 'We could not learn your website automatically. Please write a short description below.');
        }

        function applyJobState(job) {
            if (!job || !job.status) return;

            // Settings runs the same job at 'changed' scope and can leave a
            // terminal status behind in the shared option that the wizard has no
            // way to produce. Treat anything outside the in-flight set as
            // finished: polling forever on an unrecognized status is the one
            // outcome that strands the owner, and it is what happened before
            // 'up_to_date' was added on the other side of this option.
            if (['queued', 'syncing', 'generating', 'done', 'failed'].indexOf(job.status) === -1) {
                scanState = 'done';
                if (scanPollTimer) { clearTimeout(scanPollTimer); scanPollTimer = null; }
                if (scanBtn) scanBtn.disabled = false;
                return;
            }

            if (job.status === 'done') {
                scanState = 'done';
                syncedPageCount = job.synced || 0;
                if (scanPollTimer) { clearTimeout(scanPollTimer); scanPollTimer = null; }
                if (scanBtn) scanBtn.disabled = false;
                var showcase = document.getElementById('scan-showcase');
                if (showcase) showcase.style.display = 'none';
                if (job.description) {
                    showGeneratedDescription(job.description);
                } else {
                    showManualDescription(false);
                }
                return;
            }

            if (job.status === 'failed') {
                if (scanPollTimer) { clearTimeout(scanPollTimer); scanPollTimer = null; }
                handleJobFailure(job);
                return;
            }

            // queued | syncing | generating: still working.
            scanState = 'running';
            showScanProgress();
            renderJobProgress(job);
            scheduleJobPoll();
        }

        function scheduleJobPoll() {
            if (scanPollTimer) clearTimeout(scanPollTimer);
            scanPollTimer = setTimeout(pollJob, 2500);
        }

        function pollJob() {
            identityAjax('sitestaffr_identity_job_status')
                .then(function(resp) {
                    if (resp && resp.success) {
                        applyJobState(resp.data);
                    } else {
                        scheduleJobPoll();
                    }
                })
                .catch(function() { scheduleJobPoll(); });
        }

        function triggerScan() {
            scanState = 'running';
            showScanProgress();
            renderJobProgress({ percent: 5, total: 0, done: 0, status: 'queued' });

            identityAjax('sitestaffr_start_identity_job')
                .then(function(resp) {
                    if (resp && resp.success) {
                        applyJobState(resp.data);
                    } else {
                        handleJobFailure(resp && resp.data);
                    }
                })
                .catch(function() {
                    handleJobFailure({ error: d.i18n.connectionError });
                });
        }

        // Returning to the wizard mid-job (reload, new tab, tomorrow): pick the job up
        // wherever the server has got to.
        function resumeIdentityJob() {
            identityAjax('sitestaffr_identity_job_status')
                .then(function(resp) {
                    if (!resp || !resp.success || !resp.data) return;
                    var job = resp.data;
                    if (job.status === 'idle' || job.status === 'up_to_date') return;
                    if (job.status === 'done' && !job.description) return;
                    applyJobState(job);
                })
                .catch(function() {});
        }

        resumeIdentityJob();

        if (scanBtn) {
            scanBtn.addEventListener('click', function(e) {
                e.stopPropagation();
                triggerScan();
            });
        }
        if (scanHero) {
            scanHero.addEventListener('click', function() {
                if (scanBtn && !scanBtn.disabled) triggerScan();
            });
        }


        var editBtn = document.getElementById('btn-edit-generated');
        if (editBtn) {
            editBtn.addEventListener('click', function() {
                showManualDescription(true);
            });
        }

        // ===================================================================
        // Character Counter
        // ===================================================================

        var manualDescField = document.getElementById('business_description');
        if (manualDescField) {
            manualDescField.addEventListener('input', updateCharCount);
            updateCharCount();
        }

        function updateCharCount() {
            var field          = document.getElementById('business_description');
            var charCountEl    = document.getElementById('char-count');
            var charCountWrapper = document.getElementById('char-count-wrapper');
            var maxLength      = 5000;

            if (field && charCountEl) {
                var length = field.value.length;
                charCountEl.textContent = length;

                if (charCountWrapper) {
                    if (length > maxLength) {
                        charCountWrapper.style.color = '#d63638';
                    } else if (length >= 50) {
                        charCountWrapper.style.color = '#10b981';
                    } else {
                        charCountWrapper.style.color = '#646970';
                    }
                }
            }
        }

        } catch (err) {
            console.error('SiteStaffr Setup Wizard error:', err);
        }

    }); // DOMContentLoaded

})();
