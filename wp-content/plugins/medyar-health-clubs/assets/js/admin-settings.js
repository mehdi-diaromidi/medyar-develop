(function () {
	'use strict';

	document.addEventListener('click', function (e) {
		var insert = e.target.closest('[data-mhc-insert]');
		if (insert) {
			e.preventDefault();
			var el = document.getElementById(insert.getAttribute('data-mhc-insert') || '');
			var token = insert.getAttribute('data-mhc-token') || '';
			if (!el) return;
			var start = el.selectionStart || 0;
			var end = el.selectionEnd || 0;
			el.value = el.value.slice(0, start) + token + el.value.slice(end);
			el.focus();
			return;
		}
		var copy = e.target.closest('[data-mhc-copy]');
		if (copy) {
			e.preventDefault();
			var area = document.getElementById(copy.getAttribute('data-mhc-copy') || '');
			if (!area) return;
			// Same names as the Faraz pattern: a name starting with two hex characters gets a «v» in front.
			var text = area.value.replace(/\{([a-z0-9_]+)\}/gi, function (m, n) { return '%' + (/^[0-9a-f]{2}/i.test(n) ? 'v' + n : n) + '%'; });
			if (navigator.clipboard && navigator.clipboard.writeText) {
				navigator.clipboard.writeText(text);
			}
			var msg = copy.parentNode ? copy.parentNode.querySelector('[data-mhc-copy-msg]') : null;
			if (msg) msg.textContent = 'کپی شد';
		}
	});

	document.addEventListener('change', function (e) {
		var sel = e.target;
		if (!sel || !sel.matches || !sel.matches('[data-mhc-reject-preset]')) return;
		var note = sel.form ? sel.form.querySelector('[data-mhc-reject-note]') : null;
		if (!note) return;
		var show = sel.value === '__other__';
		note.hidden = !show;
		if (!show && sel.value) note.value = sel.value;
		if (show) note.value = '';
	});

	document.addEventListener('submit', function (e) {
		var form = e.target;
		if (!form || !form.getAttribute) return;
		var msg = form.getAttribute('data-mhc-confirm');
		if (msg && !window.confirm(msg)) e.preventDefault();
	});
	/* SMS tab: create a Faraz pattern from one text, or from every text that has no code yet. */
	(function initFarazPatterns() {
		var box = document.querySelector('[data-mhc-pattern-box]');
		if (!box) return;
		var host = box.getAttribute('data-host') || '';
		var ajax = box.getAttribute('data-ajax') || window.ajaxurl;
		var field = function (event, kind) {
			return document.getElementById('mhc_sms_' + event + '_' + kind);
		};
		var title = function (btn) {
			var block = btn.closest('.mns-set-block');
			var head = block && block.querySelector('.mns-set-block__title');
			return head ? head.textContent.trim() : btn.getAttribute('data-mhc-make-pattern');
		};
		function make(btn) {
			var event = btn.getAttribute('data-mhc-make-pattern');
			var area = field(event, 'text');
			var code = field(event, 'pattern');
			var label = btn.querySelector('[data-mhc-make-label]');
			var msg = btn.parentNode.querySelector('[data-mhc-make-msg]');
			var body = new URLSearchParams();
			body.set('action', 'mhc_sms_make_pattern');
			body.set('_ajax_nonce', box.getAttribute('data-nonce'));
			body.set('event', event);
			body.set('template', area ? area.value : '');
			btn.disabled = true;
			label.textContent = 'در حال ساخت…';
			msg.textContent = '';
			var finish = function (ok, text, stop) {
				btn.disabled = false;
				label.textContent = 'ساخت پترن در فراز';
				msg.textContent = text;
				msg.style.color = ok ? '' : '#b32d2e';
				return { ok: ok, text: text, stop: !!stop };
			};
			return fetch(ajax, { method: 'POST', credentials: 'same-origin', body: body }).then(function (r) {
				return r.json();
			}).then(function (res) {
				var data = (res && res.data) || {};
				if (data.code && code) code.value = data.code;
				if (data.text && area) area.value = data.text;
				if (res && res.success) return finish(true, 'ساخته و ذخیره شد: ' + data.code);
				return finish(false, data.message || 'ساخت پترن ممکن نشد.', data.stop);
			}).catch(function () {
				// The answer was lost: the pattern may exist, so «create all» does not carry on blindly.
				return finish(false, 'پاسخی نرسید؛ پیش از تلاش دوباره فهرست پترن‌ها را در فراز ببینید.', true);
			});
		}
		document.addEventListener('click', function (e) {
			var btn = e.target.closest && e.target.closest('[data-mhc-make-pattern]');
			if (!btn || btn.disabled) return;
			var code = field(btn.getAttribute('data-mhc-make-pattern'), 'pattern');
			var ask = 'یک پترن تازه با آدرس ' + host + ' در حساب فراز ساخته شود؟';
			if (code && code.value.trim()) ask += ' کد قبلی (' + code.value.trim() + ') در این صفحه جایگزین می‌شود.';
			if (window.confirm(ask)) make(btn);
		});
		var all = box.querySelectorAll('[data-mhc-make-all]');
		var progress = box.querySelector('[data-mhc-make-progress]');
		var errors = box.querySelector('[data-mhc-make-errors]');
		var lock = function (on) {
			Array.prototype.forEach.call(all, function (b) { b.disabled = on; });
		};
		var sendAll = function (again) {
			var queue = Array.prototype.filter.call(document.querySelectorAll('[data-mhc-make-pattern]'), function (btn) {
				var code = field(btn.getAttribute('data-mhc-make-pattern'), 'pattern');
				return code && (again || !code.value.trim());
			});
			if (!queue.length) {
				progress.textContent = 'همه‌ی پیامک‌ها کد پترن دارند.';
				return;
			}
			var total = queue.length;
			var ask = total.toLocaleString('fa-IR') + ' پترن با آدرس ' + host + ' یکی‌یکی در حساب فراز ساخته شود؟';
			if (again) ask += ' کدهای پترن فعلی این صفحه با کدهای تازه جایگزین می‌شوند و پترن‌های قبلی در فراز می‌مانند.';
			if (!window.confirm(ask)) return;
			var done = 0;
			var failed = 0;
			lock(true);
			errors.textContent = '';
			var next = function () {
				var btn = queue.shift();
				if (!btn) {
					lock(false);
					progress.textContent = 'پایان: ' + done.toLocaleString('fa-IR') + ' ساخته شد، ' + failed.toLocaleString('fa-IR') + ' ناموفق.';
					return;
				}
				progress.textContent = 'در حال ساخت ' + (done + failed + 1).toLocaleString('fa-IR') + ' از ' + total.toLocaleString('fa-IR') + '…';
				make(btn).then(function (res) {
					if (res.ok) {
						done++;
					} else {
						failed++;
						var li = document.createElement('li');
						li.textContent = title(btn) + ': ' + res.text;
						errors.appendChild(li);
					}
					if (res.stop) queue.length = 0;
					window.setTimeout(next, 1200);
				});
			};
			next();
		};
		Array.prototype.forEach.call(all, function (b) {
			b.addEventListener('click', function () {
				sendAll('again' === b.getAttribute('data-mhc-make-all'));
			});
		});
	}());
})();
