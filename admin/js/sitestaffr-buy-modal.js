/**
 * SiteStaffr — "Add voice minutes" window (shared component)
 *
 * Works on any page that includes the buy-minutes-modal.php partial.
 * Open triggers: #sitestaffr-open-buy-modal OR [data-open-buy-modal]; a trigger's
 * data-buy-packs opens it at that many packs (Usage & Billing sizes it to the shortfall).
 * Chrome (focus trap, Esc, backdrop, close X, focus-return) comes from
 * SiteStaffrModal.enhance(); this file owns only the stepper math.
 */
(function($) {
	'use strict';

	$(document).ready(function() {
		// One pack: 60 voice minutes for $20 (middleware ADDON_CONFIG.minutes_50).
		var ADDON_MINUTES = 60;
		var ADDON_PRICE = 20;
		var MIN_QTY = 1;
		var MAX_QTY = 10;
		var openQty = MIN_QTY;

		var modalEl = document.getElementById('sitestaffr-buy-modal');
		if (!modalEl || !window.SiteStaffrModal) {
			return;
		}

		// Minutes the rest of the cycle needs at this pace; empty off the Usage page.
		var shortfallRaw = String(modalEl.getAttribute('data-shortfall') || '');
		var shortfall = shortfallRaw === '' ? null : parseInt(shortfallRaw, 10);

		var controller = window.SiteStaffrModal.enhance(modalEl, {
			onOpen: function() {
				$('#sitestaffr-addon-quantity').val(openQty);
				updateModalDisplay();
			}
		});

		function updateModalDisplay() {
			var $quantityInput = $('#sitestaffr-addon-quantity');
			var qty = parseInt($quantityInput.val(), 10) || MIN_QTY;
			qty = Math.max(MIN_QTY, Math.min(MAX_QTY, qty));
			$quantityInput.val(qty);
			$('#sitestaffr-buy-quantity').val(qty);

			var minutes = qty * ADDON_MINUTES;
			var price = '$' + (qty * ADDON_PRICE);
			$('#sitestaffr-buy-packs-label').text((qty === 1 ? '1 pack' : qty + ' packs') + ', ' + minutes + ' minutes');
			$('#sitestaffr-modal-minutes').text(minutes + ' voice minutes');
			$('#sitestaffr-modal-price').text(price);
			$('#sitestaffr-modal-total').text(price);

			var $lasts = $('#sitestaffr-buy-lasts span');
			var lasts = shortfall !== null && Number.isFinite(shortfall) && minutes >= shortfall;
			$lasts.text(String($lasts.data(lasts ? 'lasts' : 'plain') || ''));

			$(modalEl).find('.sitestaffr-stepper-minus').prop('disabled', qty <= MIN_QTY);
			$(modalEl).find('.sitestaffr-stepper-plus').prop('disabled', qty >= MAX_QTY);
		}

		// Open modal triggers
		$(document).on('click', '#sitestaffr-open-buy-modal, [data-open-buy-modal]', function(e) {
			e.preventDefault();
			var packs = parseInt($(this).attr('data-buy-packs'), 10);
			openQty = Number.isFinite(packs) ? Math.max(MIN_QTY, Math.min(MAX_QTY, packs)) : MIN_QTY;
			controller.open();
		});

		// The "voice minutes may run out" email's button lands here with the pack count sized to the gap (#533).
		var linkedPacks = parseInt(new URLSearchParams(window.location.search).get('buy_packs'), 10);
		if (Number.isFinite(linkedPacks) && linkedPacks > 0) {
			openQty = Math.max(MIN_QTY, Math.min(MAX_QTY, linkedPacks));
			controller.open();
		}

		// Cancel button (close X + backdrop + Esc are component-handled)
		$(document).on('click', '#sitestaffr-buy-modal .sitestaffr-modal-cancel', function(e) {
			e.preventDefault();
			controller.close();
		});

		// Steppers
		$(document).on('click', '#sitestaffr-buy-modal .sitestaffr-stepper-minus', function(e) {
			e.preventDefault();
			var $quantityInput = $('#sitestaffr-addon-quantity');
			$quantityInput.val((parseInt($quantityInput.val(), 10) || MIN_QTY) - 1);
			updateModalDisplay();
		});

		$(document).on('click', '#sitestaffr-buy-modal .sitestaffr-stepper-plus', function(e) {
			e.preventDefault();
			var $quantityInput = $('#sitestaffr-addon-quantity');
			$quantityInput.val((parseInt($quantityInput.val(), 10) || MIN_QTY) + 1);
			updateModalDisplay();
		});

		// Sync quantity before submit
		$(document).on('submit', '#sitestaffr-buy-form', updateModalDisplay);
	});
})(jQuery);
