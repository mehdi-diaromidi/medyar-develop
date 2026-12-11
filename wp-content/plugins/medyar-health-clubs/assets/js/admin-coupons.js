/* Settings tab «کد تخفیف»: code generator, percent/fixed switch, Jalali dates, confirm, bulk SMS picker. */
(function () {
	'use strict';
	function qs(s, r) { return (r || document).querySelector(s); }
	function qsa(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }
	function fa(n) { try { return Number(n).toLocaleString('fa-IR'); } catch (e) { return String(n); } }
	function latin(v) {
		return String(v || '').replace(/[۰-۹]/g, function (d) { return String(d.charCodeAt(0) - 0x06F0); })
			.replace(/[٠-٩]/g, function (d) { return String(d.charCodeAt(0) - 0x0660); });
	}

	/* add / edit form */
	var form = qs('[data-mhc-cpn-form]');
	if (form) {
		var code = qs('[data-mhc-cpn-code]', form);
		var gen = qs('[data-mhc-cpn-gen]', form);
		if (gen && code) {
			gen.addEventListener('click', function () {
				var abc = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789', out = 'BP';
				var buf = new Uint32Array(6);
				(window.crypto || window.msCrypto).getRandomValues(buf);
				for (var i = 0; i < buf.length; i++) out += abc[buf[i] % abc.length];
				code.value = out;
				code.focus();
			});
			code.addEventListener('input', function () {
				var p = code.selectionStart;
				code.value = latin(code.value).toUpperCase().replace(/[^A-Z0-9\-]/g, '');
				try { code.setSelectionRange(p, p); } catch (e) {}
			});
		}
		var unit = qs('[data-mhc-cpn-unit]', form);
		var pctRow = qs('[data-mhc-cpn-percent]', form);
		var value = qs('#mhc_cpn_value', form);
		function paintType() {
			var t = (qs('[data-mhc-cpn-type]:checked', form) || {}).value || 'percent';
			if (unit) unit.textContent = t === 'fixed' ? 'تومان' : '٪';
			if (pctRow) pctRow.hidden = t === 'fixed';
			if (value) {
				if (t === 'fixed') { value.removeAttribute('max'); value.step = '1000'; }
				else { value.max = '100'; value.step = '1'; }
			}
		}
		qsa('[data-mhc-cpn-type]', form).forEach(function (r) { r.addEventListener('change', paintType); });
		paintType();
		qsa('input[type=number]', form).forEach(function (i) {
			i.addEventListener('input', function () { var v = latin(i.value); if (v !== i.value) i.value = v; });
		});
		/* Jalali calendar (Persian WooCommerce); without it the date is typed. */
		var $ = window.jQuery;
		if ($ && $.fn && $.fn.persianDatepicker) {
			qsa('.mhc-cpn__date', form).forEach(function (input) {
				var v = latin(input.value).trim();
				var ok = /^\d{4}\/\d{1,2}\/\d{1,2}$/.test(v);
				input.value = ok ? v : '';
				var opts = { theme: 'mnsa', formatDate: 'YYYY/0M/0D', cellWidth: 36, cellHeight: 32, fontSize: 13, closeOnBlur: false, calendarPosition: { x: 0, y: 4 } };
				if (ok) opts.selectedDate = v;
				$(input).persianDatepicker(opts);
				if (!ok) input.value = '';
			});
		}
	}

	/* confirm before delete */
	qsa('form[data-mhc-confirm]').forEach(function (f) {
		f.addEventListener('submit', function (e) {
			if (!window.confirm(f.getAttribute('data-mhc-confirm'))) e.preventDefault();
		});
	});

	/* bulk SMS */
	var send = qs('[data-mhc-cpn-send]');
	if (!send) return;
	var rows = qsa('[data-mhc-cpn-row]', send);
	var q = qs('[data-mhc-cpn-q]', send);
	var group = qs('[data-mhc-cpn-group]', send);
	var all = qs('[data-mhc-cpn-all]', send);
	var count = qs('[data-mhc-cpn-count]', send);
	var ids = qs('[data-mhc-cpn-ids]', send);
	var submit = qs('[data-mhc-cpn-submit]', send);
	function picks() { return qsa('[data-mhc-cpn-pick]:checked', send); }
	function visibleBoxes() {
		return rows.filter(function (r) { return !r.hidden; }).map(function (r) { return qs('[data-mhc-cpn-pick]', r); })
			.filter(function (b) { return b && !b.disabled; });
	}
	function paint() {
		var n = picks().length;
		var vis = visibleBoxes();
		var on = vis.filter(function (b) { return b.checked; }).length;
		if (all) { all.checked = vis.length > 0 && on === vis.length; all.indeterminate = on > 0 && on < vis.length; }
		var shown = rows.filter(function (r) { return !r.hidden; }).length;
		if (count) count.textContent = fa(shown) + ' نفر' + (n ? ' — ' + fa(n) + ' انتخاب‌شده' : '');
		submit.disabled = n === 0;
		submit.textContent = n ? 'ارسال پیامک به ' + fa(n) + ' نفر' : 'ارسال پیامک';
	}
	function filter() {
		var term = latin(q ? q.value : '').trim().toLowerCase();
		var g = group ? group.value : '';
		rows.forEach(function (r) {
			var okG = !g || (' ' + r.getAttribute('data-g') + ' ').indexOf(' ' + g + ' ') >= 0;
			var okT = !term || (r.getAttribute('data-s') || '').indexOf(term) >= 0;
			r.hidden = !(okG && okT);
		});
		paint();
	}
	if (q) q.addEventListener('input', filter);
	if (group) group.addEventListener('change', filter);
	if (all) all.addEventListener('change', function () {
		visibleBoxes().forEach(function (b) { b.checked = all.checked; });
		paint();
	});
	send.addEventListener('change', function (e) { if (e.target.hasAttribute('data-mhc-cpn-pick')) paint(); });
	send.addEventListener('submit', function (e) {
		var list = picks().map(function (b) { return b.value; });
		if (!list.length || !window.confirm('کد برای ' + fa(list.length) + ' نفر پیامک شود؟')) { e.preventDefault(); return; }
		ids.value = list.join(',');
		submit.disabled = true;
		submit.textContent = 'در حال ارسال…';
	});
	filter();
})();
