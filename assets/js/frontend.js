/**
 * Kite Wholesale Pricing: کادر قیمت زنده در صفحه‌ی محصول و پذیرش ارقام فارسی در کادر تعداد.
 * محاسبه‌ها هم‌ارز KWP_Rules::pct() در PHP است؛ قیمت نهایی را سرور در سبد حساب می‌کند.
 */
jQuery(function ($) {
	'use strict';

	var L = window.kwpL10n || {};

	function toLatin(s) {
		return String(s)
			.replace(/[۰-۹]/g, function (d) { return d.charCodeAt(0) - 1776; })
			.replace(/[٠-٩]/g, function (d) { return d.charCodeAt(0) - 1632; });
	}

	function esc(s) {
		return String(s).replace(/[&<>"']/g, function (c) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
		});
	}

	/* جای‌گذاری %1$s، %2$s و %3$s؛ مقادیر باید از قبل escape شده باشند. */
	function fmt(str) {
		var args = arguments;
		return String(str || '').replace(/%(\d)\$s/g, function (m, i) { return args[+i] !== undefined ? args[+i] : ''; });
	}

	function num(n) {
		try {
			return Number(n).toLocaleString(L.locale || undefined, { maximumFractionDigits: 2 });
		} catch (e) {
			return String(n);
		}
	}

	function money(n) {
		var d = parseInt(L.decimals, 10) || 0;
		var text;
		try {
			text = Number(n).toLocaleString(L.locale || undefined, { minimumFractionDigits: d, maximumFractionDigits: d });
		} catch (e) {
			text = Number(n).toFixed(d);
		}
		return esc(fmt(L.priceFormat || '%2$s %1$s', L.currency || '', text));
	}

	function roundPrice(x) {
		var p = Math.pow(10, parseInt(L.decimals, 10) || 0);
		return Math.round(x * p) / p;
	}

	function pct(q, base, floor, tiers) {
		if (q < floor) { return null; }
		if (!tiers || !tiers.length) { return 0; }
		var r = Math.round((q / base) * 1e4) / 1e4, i;
		if (r >= tiers[0][0]) { return tiers[0][1]; }
		for (i = 0; i < tiers.length - 1; i++) {
			if (r >= tiers[i + 1][0]) {
				return tiers[i][1] + (tiers[i + 1][1] - tiers[i][1]) * (tiers[i][0] - r) / (tiers[i][0] - tiers[i + 1][0]);
			}
		}
		return tiers[tiers.length - 1][1];
	}

	function digitsOnly(input) {
		var v = toLatin(input.value).replace(/[^0-9]/g, '');
		if (v !== input.value) { input.value = v; }
	}

	function prepInputs($inputs) {
		$inputs.each(function () {
			this.type = 'text';
			this.setAttribute('inputmode', 'numeric');
			this.setAttribute('autocomplete', 'off');
		});
	}

	/* ---------- صفحه‌ی محصول ---------- */
	var $box = $('.kwp-live').first();
	if ($box.length) {
		var cfg = $box.data('kwp') || {};
		var cur = null;
		var $form = $box.closest('form.cart');
		var $qty = $form.find('input.qty').first();
		var $btn = $form.find('.single_add_to_cart_button');
		var unit = esc(cfg.unit || '');

		var setLink = function (n) {
			return '<a href="#" class="kwp-set" data-q="' + esc(n) + '"><b>' + esc(num(n)) + '</b></a>';
		};

		var draw = function () {
			var c = cur || cfg;
			if (!c.regular || !c.base) {
				$box.prop('hidden', true);
				$btn.prop('disabled', false);
				return;
			}
			$box.prop('hidden', false);

			var q = parseFloat(toLatin($qty.val())) || 0;
			var st = c.step || 1;
			var fl = c.floor;
			var msg = '';
			var head = '<small class="kwp-rules">' +
				fmt(L.basePrice, esc(num(c.base)), unit) + '<br>' +
				fmt(L.minOrder, esc(num(fl)), unit) + '<br>' +
				fmt(L.stepOf, esc(num(st))) + '</small>';

			if (q <= 0) {
				msg = esc(L.enterQty);
			} else if (Math.abs(Math.round(q / st) * st - q) > 1e-6) {
				var lo = Math.floor(q / st) * st, hi = Math.ceil(q / st) * st, opts = [];
				if (lo >= fl) { opts.push(lo); }
				opts.push(Math.max(hi, fl));
				msg = fmt(L.notMultiple, esc(num(st)), unit, opts.map(setLink).join(esc(L.or)));
			} else if (q < fl) {
				msg = fmt(L.belowMin, esc(num(fl)), unit, setLink(fl));
			}

			if (msg) {
				$box.html(head + '<p class="kwp-error">' + msg + '</p>');
				$btn.prop('disabled', true);
				return;
			}

			$btn.prop('disabled', false);
			var p = pct(q, c.base, fl, cfg.tiers);
			var u = roundPrice(c.regular * (1 + p / 100));
			var html = head +
				'<p class="kwp-price">' + fmt(L.unitPrice, unit, esc(num(q)), '<b>' + money(u) + '</b>') + '</p>' +
				'<p class="kwp-total">' + fmt(L.total, '<b>' + money(u * q) + '</b>') + '</p>';
			if (p) { html += '<small>' + fmt(L.aboveBase, esc(num(c.base)), unit) + '</small>'; }
			if (cfg.grouped) { html += '<small class="kwp-group-note">' + esc(L.groupNote) + '</small>'; }
			$box.html(html);
		};

		prepInputs($form.find('input.qty'));
		$form.on('input change', 'input.qty', function () { digitsOnly(this); draw(); });
		$box.on('click', '.kwp-set', function (e) {
			e.preventDefault();
			$qty.val($(this).data('q')).trigger('change');
		});

		$form.filter('.variations_form')
			.on('found_variation', function (e, v) {
				cur = { base: v.kwp_base, floor: v.kwp_floor, step: v.kwp_step, regular: v.kwp_regular };
				if (v.kwp_base) {
					var st = v.kwp_step || 1;
					$qty.attr('min', v.kwp_floor).attr('step', st).val(Math.ceil(v.kwp_base / st) * st);
				}
				draw();
			})
			.on('reset_data', function () { cur = null; draw(); });

		draw();
	}

	/* ---------- سبد خرید ---------- */
	var $cartForm = $('.woocommerce-cart-form');
	if ($cartForm.length) {
		prepInputs($cartForm.find('input.qty'));
		$(document).on('input', '.woocommerce-cart-form input.qty', function () { digitsOnly(this); });
		$(document.body).on('updated_cart_totals', function () { prepInputs($('.woocommerce-cart-form input.qty')); });
	}
});
