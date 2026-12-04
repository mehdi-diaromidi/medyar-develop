/* Doctor signup: province/city (nursing locations JSON) and document upload/remove. */
(function () {
	'use strict';

	function qs(sel, root) {
		return (root || document).querySelector(sel);
	}
	function qsa(sel, root) {
		return Array.prototype.slice.call((root || document).querySelectorAll(sel));
	}

	function fillCities(form) {
		var prov = qs('[data-mns-prov]', form);
		var city = qs('[data-mns-city]', form);
		if (!prov || !city) return;
		var url = form.getAttribute('data-mhc-locations') || '';
		var prefer = form.getAttribute('data-mhc-city') || '';
		function apply(data) {
			var code = prov.value;
			var placeholder = code ? 'انتخاب کنید' : 'ابتدا استان را انتخاب کنید';
			city.innerHTML = '';
			var empty = document.createElement('option');
			empty.value = '';
			empty.textContent = placeholder;
			city.appendChild(empty);
			city.disabled = !code;
			if (!code || !data || !data.provinces) {
				city.dispatchEvent(new Event('change', { bubbles: true }));
				return;
			}
			var found = null;
			data.provinces.forEach(function (p) {
				if (String(p.code).toUpperCase() === String(code).toUpperCase()) found = p;
			});
			var names = (found && found.cities) || [];
			var ids = (found && found.ids) || [];
			names.forEach(function (name, i) {
				var opt = document.createElement('option');
				opt.value = ids[i] ? String(ids[i]) : String(name);
				opt.textContent = name;
				city.appendChild(opt);
			});
			city.disabled = false;
			if (prefer) {
				city.value = prefer;
				if (!city.value) {
					Array.prototype.some.call(city.options, function (opt) {
						if (opt.textContent.trim() === prefer) {
							city.value = opt.value;
							return true;
						}
						return false;
					});
				}
			}
			city.dispatchEvent(new Event('change', { bubbles: true }));
		}
		if (!url) {
			apply(null);
			return;
		}
		var cached = form._mhcLocations;
		if (cached) {
			apply(cached);
			return;
		}
		fetch(url, { credentials: 'same-origin' })
			.then(function (r) { return r.json(); })
			.then(function (data) {
				form._mhcLocations = data;
				apply(data);
			})
			.catch(function () {
				city.innerHTML = '<option value="">فهرست شهرها بارگذاری نشد</option>';
			});
	}

	function bindLocations(form) {
		var prov = qs('[data-mns-prov]', form);
		if (!prov || prov.getAttribute('data-mhc-bound')) return;
		prov.setAttribute('data-mhc-bound', '1');
		prov.addEventListener('change', function () {
			form.setAttribute('data-mhc-city', '');
			fillCities(form);
		});
		fillCities(form);
	}

	function setClearFlag(wrap, on) {
		var flag = qs('[data-mhc-clear-flag]', wrap);
		if (!flag) return;
		flag.disabled = !on;
	}

	function setRemoveVisible(wrap, on) {
		var btn = qs('[data-mhc-file-remove]', wrap);
		if (btn) btn.hidden = !on;
	}

	function markFile(wrap, name, ok, message) {
		var file = qs('.mns-na__file', wrap);
		var label = qs('[data-mhc-file-name]', wrap);
		var err = qs('[data-mhc-err]', wrap);
		if (label) label.textContent = name || 'فایلی انتخاب نشده';
		if (file) {
			file.classList.toggle('is-filled', !!ok);
			file.classList.toggle('is-invalid', !ok && !!message);
		}
		if (wrap) wrap.classList.toggle('is-invalid', !ok && !!message);
		if (err) err.textContent = message || '';
		if (ok) {
			wrap.setAttribute('data-uploaded', '1');
			setClearFlag(wrap, false);
			setRemoveVisible(wrap, true);
		} else {
			wrap.removeAttribute('data-uploaded');
			setRemoveVisible(wrap, false);
		}
	}

	function uploadDoc(form, wrap, input, file) {
		var url = form.getAttribute('data-mhc-upload') || '';
		var nonce = form.getAttribute('data-mhc-nonce') || '';
		var action = form.getAttribute('data-mhc-action') || '';
		var kind = wrap.getAttribute('data-field') || '';
		if (!url || !window.FormData) return;
		var token = (wrap._mhcToken || 0) + 1;
		wrap._mhcToken = token;
		setClearFlag(wrap, false);
		var fd = new FormData();
		fd.append('action', action);
		fd.append('nonce', nonce);
		fd.append('kind', kind);
		fd.append('file', file);
		form._mhcPending = (form._mhcPending || 0) + 1;
		fetch(url, { method: 'POST', credentials: 'same-origin', body: fd })
			.then(function (r) { return r.json(); })
			.then(function (body) {
				if (wrap._mhcToken !== token) return;
				if (body && body.success) {
					markFile(wrap, (body.data && body.data.name) || file.name, true, '');
					input.value = '';
					wrap.removeAttribute('data-mhc-kept');
				} else if (body && body.data && body.data.rejected) {
					input.value = '';
					markFile(wrap, 'فایلی انتخاب نشده', false, body.data.message || 'این فایل پذیرفته نشد.');
					setClearFlag(wrap, !!wrap.getAttribute('data-mhc-kept'));
				}
			})
			.catch(function () { /* the file stays in the input and is posted with the form */ })
			.then(function () {
				form._mhcPending = Math.max(0, (form._mhcPending || 1) - 1);
				if (!form._mhcPending && form._mhcSubmitWait) {
					form._mhcSubmitWait = false;
					if (form.requestSubmit) form.requestSubmit();
					else form.submit();
				}
			});
	}

	function clearDoc(form, wrap) {
		var url = form.getAttribute('data-mhc-upload') || '';
		var nonce = form.getAttribute('data-mhc-nonce') || '';
		var kind = wrap.getAttribute('data-field') || '';
		var input = qs('input[type="file"]', wrap);
		// Invalidate any in-flight upload so a late success cannot clear the × flag.
		wrap._mhcToken = (wrap._mhcToken || 0) + 1;
		if (input) input.value = '';
		markFile(wrap, 'فایلی انتخاب نشده', false, '');
		setClearFlag(wrap, true);
		setRemoveVisible(wrap, false);
		wrap.removeAttribute('data-mhc-kept');
		if (!url || !window.FormData || !kind) return;
		var fd = new FormData();
		fd.append('action', 'mhc_doctor_doc_clear');
		fd.append('nonce', nonce);
		fd.append('kind', kind);
		fetch(url, { method: 'POST', credentials: 'same-origin', body: fd }).catch(function () {});
	}

	function bindUploads(form) {
		qsa('.mns-na__file-wrap', form).forEach(function (wrap) {
			var input = qs('input[type="file"]', wrap);
			var remove = qs('[data-mhc-file-remove]', wrap);
			if (input && !input.getAttribute('data-mhc-bound')) {
				input.setAttribute('data-mhc-bound', '1');
				input.addEventListener('change', function () {
					var f = input.files && input.files[0];
					if (!f) {
						if (!wrap.getAttribute('data-uploaded')) markFile(wrap, 'فایلی انتخاب نشده', false, '');
						return;
					}
					markFile(wrap, f.name, true, '');
					uploadDoc(form, wrap, input, f);
				});
			}
			if (remove && !remove.getAttribute('data-mhc-bound')) {
				remove.setAttribute('data-mhc-bound', '1');
				remove.addEventListener('click', function (e) {
					e.preventDefault();
					clearDoc(form, wrap);
				});
			}
			setRemoveVisible(wrap, !!wrap.getAttribute('data-uploaded'));
		});
		form.addEventListener('submit', function (e) {
			if (form._mhcPending) {
				e.preventDefault();
				form._mhcSubmitWait = true;
				var btn = qs('[data-mhc-submit]', form);
				if (btn) {
					btn.disabled = true;
					btn.classList.add('is-loading');
				}
			}
		});
	}

	function focusFirstError(form) {
		var bad = qs('.mns-field-block.is-invalid, .mns-na__file-wrap.is-invalid', form);
		if (bad && bad.scrollIntoView) {
			bad.scrollIntoView({ behavior: 'smooth', block: 'center' });
			var input = qs('input, select, textarea', bad);
			if (input && input.focus) {
				try { input.focus({ preventScroll: true }); } catch (err) { input.focus(); }
			}
		}
	}

	qsa('form[data-mhc-doctor-form]').forEach(function (form) {
		bindLocations(form);
		bindUploads(form);
		focusFirstError(form);
	});
	qsa('form[data-mhc-patient-form]').forEach(function (form) {
		bindLocations(form);
		focusFirstError(form);
	});

	/* ---------- D-03 availability switch (mirrors MNS initNurseDash accept) ---------- */
	function initDoctorAccept() {
		var root = qs('[data-mhc-ddash]') || qs('[data-mns-ndash]');
		var accept = qs('[data-mhc-accept]', root) || qs('[data-mns-accept][data-live="1"]');
		if (!accept || accept.getAttribute('data-mhc-accept-bound')) return;
		accept.setAttribute('data-mhc-accept-bound', '1');

		var stateEl = qs('[data-mhc-accept-state]', accept) || qs('[data-mns-accept-state]', accept);
		var hint = qs('[data-mhc-accept-hint]', root) || qs('[data-mns-accept-hint]', root);
		var hintText = qs('[data-mhc-accept-hint-text]', root) || qs('[data-mns-accept-hint-text]', root);

		function setCollapse(el, open) {
			if (!el) return;
			el.classList.toggle('is-open', open);
			if ('inert' in el) el.inert = !open;
		}
		function swapText(el, text) {
			if (!el || el.textContent.trim() === text) return;
			el.textContent = text;
		}
		function paint(on, failed) {
			accept.classList.toggle('is-on', on);
			accept.setAttribute('aria-checked', on ? 'true' : 'false');
			swapText(stateEl, accept.getAttribute(on ? 'data-on-text' : 'data-off-text') || '');
			if (hintText) {
				hintText.classList.toggle('is-error', !!failed);
				hintText.textContent = failed
					? accept.getAttribute('data-fail-text') || ''
					: hintText.getAttribute('data-default') || '';
			}
			setCollapse(hint, !on || !!failed);
		}

		var SYNC_KEY = 'mhcDoctorAvailable';
		function applySynced(raw) {
			var on = raw === '1' ? true : raw === '0' ? false : null;
			if (on === null || accept.classList.contains('is-busy') || accept.classList.contains('is-on') === on) return;
			paint(on, false);
		}
		window.addEventListener('storage', function (e) {
			if (e.key !== SYNC_KEY || !e.newValue) return;
			try {
				applySynced(JSON.parse(e.newValue).on);
			} catch (err) {}
		});

		accept.addEventListener('click', function () {
			if (accept.classList.contains('is-busy')) return;
			var before = accept.classList.contains('is-on');
			var next = !before;
			accept.classList.add('is-busy');
			accept.setAttribute('aria-busy', 'true');
			function finishFail() {
				accept.classList.remove('is-busy');
				accept.removeAttribute('aria-busy');
				paint(before, true);
			}
			function finishOk() {
				accept.classList.remove('is-busy');
				accept.removeAttribute('aria-busy');
				paint(next, false);
				try {
					window.localStorage.setItem(SYNC_KEY, JSON.stringify({ on: next ? '1' : '0', at: Date.now() }));
				} catch (e) {}
			}
			if (navigator.onLine === false) {
				finishFail();
				return;
			}
			var restBase = (window.mhcPublic && window.mhcPublic.restUrl) || '';
			var restNonce = (window.mhcPublic && window.mhcPublic.restNonce) || '';
			if (!restBase || !restNonce) {
				finishFail();
				return;
			}
			fetch(restBase.replace(/\/$/, '') + '/doctor/me/available', {
				method: 'POST',
				credentials: 'same-origin',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': restNonce
				},
				body: JSON.stringify({ on: next })
			})
				.then(function (r) {
					return r.json().then(function (body) {
						return { status: r.status, body: body };
					});
				})
				.then(function (res) {
					if (res.body && res.body.ok) {
						finishOk();
						return;
					}
					finishFail();
				})
				.catch(finishFail);
		});
	}

	/* ---------- Copy link with «کپی شد» ---------- */
	function initCopy() {
		qsa('[data-mhc-copy]').forEach(function (btn) {
			if (btn.getAttribute('data-mhc-bound')) return;
			btn.setAttribute('data-mhc-bound', '1');
			btn.addEventListener('click', function () {
				var text = btn.getAttribute('data-mhc-copy') || '';
				var done = btn.getAttribute('data-mhc-copy-done') || 'کپی شد';
				var label = qs('[data-mhc-copy-label]', btn);
				var original = label ? label.textContent : '';
				function flash() {
					if (label) label.textContent = done;
					btn.classList.add('is-copied');
					window.setTimeout(function () {
						if (label) label.textContent = original;
						btn.classList.remove('is-copied');
					}, 1600);
				}
				if (navigator.clipboard && navigator.clipboard.writeText) {
					navigator.clipboard.writeText(text).then(flash).catch(function () {
						fallbackCopy(text);
						flash();
					});
				} else {
					fallbackCopy(text);
					flash();
				}
			});
		});
	}
	function fallbackCopy(text) {
		var ta = document.createElement('textarea');
		ta.value = text;
		ta.setAttribute('readonly', '');
		ta.style.position = 'fixed';
		ta.style.insetInlineStart = '-9999px';
		document.body.appendChild(ta);
		ta.select();
		try {
			document.execCommand('copy');
		} catch (e) {}
		document.body.removeChild(ta);
	}

	function toLatinDigits(s) {
		return String(s || '').replace(/[۰-۹]/g, function (d) {
			return String('۰۱۲۳۴۵۶۷۸۹'.indexOf(d));
		}).replace(/[٠-٩]/g, function (d) {
			return String('٠١٢٣٤٥٦٧٨٩'.indexOf(d));
		});
	}
	function toFaDigits(s) {
		return String(s || '').replace(/\d/g, function (d) {
			return '۰۱۲۳۴۵۶۷۸۹'[d];
		});
	}
	function normalizeMobile(raw) {
		var digits = toLatinDigits(raw).replace(/\D+/g, '');
		if (digits.indexOf('0098') === 0) digits = '0' + digits.slice(4);
		else if (digits.indexOf('98') === 0 && digits.length >= 12) digits = '0' + digits.slice(2);
		else if (digits.length === 10 && digits.charAt(0) === '9') digits = '0' + digits;
		return /^09\d{9}$/.test(digits) ? digits : '';
	}
	function formatMobileUi(phone) {
		if (!phone || phone.length !== 11) return toFaDigits(phone || '');
		return toFaDigits(phone.slice(0, 4) + ' ' + phone.slice(4, 7) + ' ' + phone.slice(7));
	}

	/* ---------- D-07 invite SMS ---------- */
	function initInviteSms() {
		var root = qs('[data-mhc-invite-sms]');
		if (!root || root.getAttribute('data-mhc-bound')) return;
		root.setAttribute('data-mhc-bound', '1');
		var phoneEl = qs('[data-mhc-invite-phone]', root);
		var errEl = qs('[data-mhc-invite-err]', root);
		var okEl = qs('[data-mhc-invite-ok]', root);
		var sendBtn = qs('[data-mhc-invite-send]', root);
		var quota = qs('[data-mhc-quota]');
		var hint = qs('[data-mhc-invite-hint]', root);
		if (!sendBtn) return;

		function setErr(msg) {
			if (!errEl) return;
			if (msg) {
				errEl.hidden = false;
				errEl.textContent = msg;
				var block = phoneEl && phoneEl.closest('.mns-field-block');
				if (block) block.classList.add('is-invalid');
			} else {
				errEl.hidden = true;
				errEl.textContent = '';
				var block2 = phoneEl && phoneEl.closest('.mns-field-block');
				if (block2) block2.classList.remove('is-invalid');
			}
		}
		function updateQuota(sent, limit) {
			if (!quota) return;
			quota.setAttribute('data-sent', String(sent));
			quota.setAttribute('data-limit', String(limit));
			var bar = qs('[data-mhc-quota-bar]', quota);
			var text = qs('[data-mhc-quota-text]', quota);
			var pct = limit > 0 ? Math.min(100, Math.round((sent / limit) * 100)) : 0;
			if (bar) bar.style.width = pct + '%';
			if (text) text.textContent = toFaDigits(sent) + ' از ' + toFaDigits(limit);
			if (sent >= limit) {
				sendBtn.disabled = true;
				if (phoneEl) phoneEl.disabled = true;
				if (hint) {
					hint.textContent =
						'امروز به سقف پیامک دعوت رسیده‌اید. دکمه تا فردا غیرفعال است و فقط کپی لینک کار می‌کند.';
				}
			}
		}
		function prependRow(phone, statusLabel) {
			var tbody = qs('[data-mhc-invite-tbody]');
			var empty = qs('[data-mhc-invite-empty]');
			var table = tbody ? tbody.closest('table') : null;
			if (empty) empty.hidden = true;
			if (table) table.hidden = false;
			if (!tbody) return;
			var tr = document.createElement('tr');
			tr.innerHTML =
				'<td><b style="color:var(--mns-heading)" dir="ltr">' +
				formatMobileUi(phone) +
				'</b></td><td class="bp-small">امروز</td><td><span class="bp-badge">' +
				(statusLabel || 'ارسال شد') +
				'</span></td>';
			tbody.insertBefore(tr, tbody.firstChild);
		}

		sendBtn.addEventListener('click', function () {
			if (sendBtn.disabled || sendBtn.classList.contains('is-loading')) return;
			setErr('');
			if (okEl) {
				okEl.hidden = true;
				okEl.textContent = '';
			}
			var phone = normalizeMobile(phoneEl ? phoneEl.value : '');
			if (!phone) {
				setErr('شماره موبایل معتبر نیست.');
				return;
			}
			if (navigator.onLine === false) {
				setErr('اتصال اینترنت برقرار نیست.');
				return;
			}
			var restBase = (window.mhcPublic && window.mhcPublic.restUrl) || '';
			var restNonce = (window.mhcPublic && window.mhcPublic.restNonce) || '';
			if (!restBase || !restNonce) {
				setErr('ارسال ممکن نشد.');
				return;
			}
			sendBtn.classList.add('is-loading');
			sendBtn.disabled = true;
			fetch(restBase.replace(/\/$/, '') + '/doctor/me/invite-sms', {
				method: 'POST',
				credentials: 'same-origin',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': restNonce,
					Accept: 'application/json'
				},
				body: JSON.stringify({ phone: phone })
			})
				.then(function (r) {
					var ct = (r.headers.get('content-type') || '').toLowerCase();
					if (ct.indexOf('application/json') === -1) {
						return r.text().then(function () {
							return { status: r.status, body: null, nonJson: true };
						});
					}
					return r.json().then(
						function (body) {
							return { status: r.status, body: body, nonJson: false };
						},
						function () {
							return { status: r.status, body: null, nonJson: true };
						}
					);
				})
				.then(function (res) {
					sendBtn.classList.remove('is-loading');
					var body = res.body || {};
					if (!res.nonJson && body.ok && body.data) {
						var sent = body.data.sent || 0;
						var limit = body.data.limit || 10;
						updateQuota(sent, limit);
						if (sent < limit) sendBtn.disabled = false;
						if (phoneEl) phoneEl.value = '';
						prependRow(phone, 'ارسال شد');
						if (okEl) {
							okEl.hidden = false;
							okEl.textContent = body.data.message || 'پیامک دعوت ثبت شد.';
						}
						return;
					}
					var atLimit =
						res.status === 429 ||
						(body.data && typeof body.data.sent !== 'undefined' && body.data.sent >= (body.data.limit || 10));
					var msg = atLimit
						? 'سقف پیامک امروز پر شده است.'
						: res.nonJson
							? 'ارسال نشد، دوباره تلاش کنید.'
							: (body.error && body.error.message) ||
								(body.data && body.data.message) ||
								'ارسال نشد، دوباره تلاش کنید.';
					if (atLimit && quota) {
						var lim = (body.data && body.data.limit) || parseInt(quota.getAttribute('data-limit') || '10', 10) || 10;
						var snt = (body.data && typeof body.data.sent !== 'undefined') ? body.data.sent : lim;
						updateQuota(snt, lim);
					} else {
						sendBtn.disabled = false;
					}
					setErr(msg);
				})
				.catch(function () {
					sendBtn.classList.remove('is-loading');
					sendBtn.disabled = false;
					setErr('ارسال نشد، دوباره تلاش کنید.');
				});
		});
	}

	/* ---------- P-04 course pay ---------- */
	function initCoursePay() {
		var root = qs('[data-mhc-course-pay]');
		if (!root || root.getAttribute('data-mhc-bound')) return;
		root.setAttribute('data-mhc-bound', '1');
		var btns = qsa('[data-mhc-pay-btn]');
		var errEl = qs('[data-mhc-pay-err]', root);
		var walletSwitches = qsa('[data-mhc-wallet-switch]');
		var splitNote = qs('[data-mhc-split-note]', root);
		var testBtn = qs('[data-mhc-pay-test]', root);
		var total = parseInt(root.getAttribute('data-mhc-course-total') || '0', 10) || 0;
		var wallet = parseInt(root.getAttribute('data-mhc-wallet') || '0', 10) || 0;
		var split = parseInt(root.getAttribute('data-mhc-split') || '0', 10) || 0;
		var courseId = root.getAttribute('data-mhc-course-id') || '';
		var restBase = (root.getAttribute('data-mhc-rest-url') || '').replace(/\/$/, '');
		var restNonce = root.getAttribute('data-mhc-rest-nonce') || '';

		function setErr(msg) {
			if (!errEl) return;
			if (msg) {
				errEl.hidden = false;
				errEl.textContent = msg;
			} else {
				errEl.hidden = true;
				errEl.textContent = '';
			}
		}
		function walletOn() {
			return walletSwitches.some(function (sw) {
				return !!sw.checked;
			});
		}
		function walletPart() {
			if (!walletOn()) return 0;
			if (wallet >= total) return total;
			return split;
		}
		function setBusy(on) {
			btns.forEach(function (b) {
				b.disabled = !!on;
				b.classList.toggle('is-loading', !!on);
			});
		}
		function formatToman(n) {
			try {
				return n.toLocaleString('fa-IR');
			} catch (e) {
				return String(n);
			}
		}
		function paintSplit() {
			var use = walletOn() && wallet < total && split > 0;
			if (splitNote) splitNote.hidden = !use;
			var due = total;
			if (walletOn()) {
				due = wallet >= total ? 0 : Math.max(0, total - (split || 0));
			}
			btns.forEach(function (b) {
				var label = b.getAttribute('data-mhc-pay-label') || 'پرداخت و ادامه';
				var span = b.querySelector('span');
				var text = due > 0 && due < total ? 'پرداخت آنلاین ' + formatToman(due) + ' تومان' : label;
				if (span) span.textContent = text;
				else if (!b.querySelector('.mns-icon')) b.textContent = text;
			});
		}
		function syncWallet(from) {
			walletSwitches.forEach(function (sw) {
				if (sw !== from) sw.checked = !!from.checked;
			});
			paintSplit();
		}
		walletSwitches.forEach(function (sw) {
			sw.addEventListener('change', function () {
				syncWallet(sw);
			});
		});
		paintSplit();

		var payFailMsg = 'پرداخت انجام نشد، دوباره تلاش کنید.';

		function post(path, body) {
			return fetch(restBase + path, {
				method: 'POST',
				credentials: 'same-origin',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': restNonce,
					Accept: 'application/json'
				},
				body: JSON.stringify(body || {})
			}).then(function (r) {
				var ct = (r.headers.get('content-type') || '').toLowerCase();
				if (ct.indexOf('application/json') === -1) {
					return r.text().then(function () {
						return { status: r.status, body: null, nonJson: true };
					});
				}
				return r.json().then(
					function (body) {
						return { status: r.status, body: body, nonJson: false };
					},
					function () {
						return { status: r.status, body: null, nonJson: true };
					}
				);
			});
		}

		function payErr(res, fallback) {
			if (res && res.nonJson) return payFailMsg;
			return (res && res.body && res.body.error && res.body.error.message) || fallback || payFailMsg;
		}

		function pay() {
			setErr('');
			if (!restBase || !restNonce || !courseId) {
				setErr('پرداخت ممکن نیست.');
				return;
			}
			var part = walletPart();
			setBusy(true);
			if (part >= total && total > 0) {
				post('/courses/' + courseId + '/pay-wallet', { amount: total })
					.then(function (res) {
						setBusy(false);
						if (!res.nonJson && res.body && res.body.ok) {
							window.location.href =
								window.location.pathname +
								window.location.search.replace(/([?&])mhc_result=[^&]*/, '') +
								(window.location.search.indexOf('?') >= 0 ? '&' : '?') +
								'mhc_result=success&course=' +
								courseId;
							return;
						}
						setErr(payErr(res, 'پرداخت ناموفق بود.'));
					})
					.catch(function () {
						setBusy(false);
						setErr(payFailMsg);
					});
				return;
			}
			post('/courses/' + courseId + '/pay', { wallet_part: part })
				.then(function (res) {
					setBusy(false);
					var data = res.body && res.body.data;
					if (!res.nonJson && res.body && res.body.ok && data && data.redirect_url) {
						window.location.href = data.redirect_url;
						return;
					}
					if (!res.nonJson && res.body && res.body.ok && data && data.paid) {
						window.location.reload();
						return;
					}
					setErr(payErr(res, 'پرداخت ناموفق بود.'));
				})
				.catch(function () {
					setBusy(false);
					setErr(payFailMsg);
				});
		}

		btns.forEach(function (b) {
			b.addEventListener('click', pay);
		});
		if (testBtn) {
			testBtn.addEventListener('click', function () {
				setErr('');
				setBusy(true);
				post('/courses/' + courseId + '/pay-test', {})
					.then(function (res) {
						setBusy(false);
						if (!res.nonJson && res.body && res.body.ok) {
							window.location.href =
								window.location.pathname +
								'?mhc_panel=patient&mhc_page=course&course=' +
								courseId +
								'&mhc_result=success';
							return;
						}
						setErr(payErr(res, 'پرداخت آزمایشی ناموفق بود.'));
					})
					.catch(function () {
						setBusy(false);
						setErr(payFailMsg);
					});
			});
		}
	}

	/* ——— BP chart (reusable) ——— */
	function faDigits(s) {
		return String(s).replace(/\d/g, function (d) {
			return '۰۱۲۳۴۵۶۷۸۹'[d];
		});
	}

	window.MhcChart = {
		bp: function (el, payload) {
			if (!el) return;
			var reads = (payload && payload.reads) || [];
			var futureFrom = (payload && payload.future_from != null) ? payload.future_from : reads.length;
			el.innerHTML = buildBpSvg(reads, futureFrom, 836, 300);
		},
		hr: function (el, payload) {
			if (!el) return;
			var reads = (payload && payload.reads) || [];
			var futureFrom = (payload && payload.future_from != null) ? payload.future_from : reads.length;
			el.innerHTML = buildHrSvg(reads, futureFrom, 836, 190);
		}
	};

	function buildBpSvg(reads, futureFrom, w, h) {
		var pl = 46, pr = 16, pt = 14, pb = 40;
		var n = Math.max(reads.length, 1);
		var lo = 60, hi = 180;
		function X(i) { return pl + (w - pl - pr) * (i + 0.5) / n; }
		function Y(v) { return pt + (h - pt - pb) * (hi - v) / (hi - lo); }
		var s = '<svg class="bp-chart" viewBox="0 0 ' + w + ' ' + h + '" xmlns="http://www.w3.org/2000/svg" font-family="IRANYekanXFANum" font-size="11">';
		var v;
		for (v = 60; v <= 180; v += 20) {
			s += '<line x1="' + pl + '" x2="' + (w - pr) + '" y1="' + Y(v).toFixed(1) + '" y2="' + Y(v).toFixed(1) + '" stroke="#eeeeee"/>';
			s += '<text x="' + (pl - 8) + '" y="' + Y(v).toFixed(1) + '" fill="#a6a6a6" text-anchor="end" dominant-baseline="middle">' + faDigits(v) + '</text>';
		}
		[140, 90].forEach(function (ref) {
			s += '<line x1="' + pl + '" x2="' + (w - pr) + '" y1="' + Y(ref).toFixed(1) + '" y2="' + Y(ref).toFixed(1) + '" stroke="#b7791f" stroke-dasharray="2 4" stroke-width="1.5"/>';
		});
		reads.forEach(function (r, i) {
			var missed = !!r.missed && i < futureFrom;
			var tfill = missed ? '#c4c4c4' : '#747474';
			s += '<text x="' + X(i).toFixed(1) + '" y="' + (h - 22) + '" fill="' + tfill + '" text-anchor="middle">' + faDigits(r.time || '') + '</text>';
			if (missed) {
				s += '<circle cx="' + X(i).toFixed(1) + '" cy="' + (h - pb) + '" r="4.5" fill="#fff" stroke="#c4c4c4" stroke-width="2"><title>این نوبت ثبت نشد</title></circle>';
			}
			if ((r.idx || 0) === 0) {
				s += '<text x="' + X(i).toFixed(1) + '" y="' + (h - 4) + '" fill="#383838" font-weight="700" text-anchor="middle">روز ' + faDigits(r.day || 1) + '</text>';
				if (i) {
					s += '<line x1="' + (X(i) - (w - pl - pr) / n / 2).toFixed(1) + '" x2="' + (X(i) - (w - pl - pr) / n / 2).toFixed(1) + '" y1="' + pt + '" y2="' + (h - pb) + '" stroke="#e6e6e6"/>';
				}
			}
		});
		s += bridgeLines(reads, X, Y, [
			{ get: function (r) { return r.r ? r.r[0] : null; }, color: '#d60043', dash: false },
			{ get: function (r) { return r.r ? r.r[1] : null; }, color: '#d60043', dash: true },
			{ get: function (r) { return r.l ? r.l[0] : null; }, color: '#16a34a', dash: false },
			{ get: function (r) { return r.l ? r.l[1] : null; }, color: '#16a34a', dash: true }
		]);
		return s + '</svg>';
	}

	function buildHrSvg(reads, futureFrom, w, h) {
		var pl = 46, pr = 16, pt = 14, pb = 40;
		var n = Math.max(reads.length, 1);
		var lo = 50, hi = 110;
		function X(i) { return pl + (w - pl - pr) * (i + 0.5) / n; }
		function Y(v) { return pt + (h - pt - pb) * (hi - v) / (hi - lo); }
		var s = '<svg class="bp-chart" viewBox="0 0 ' + w + ' ' + h + '" xmlns="http://www.w3.org/2000/svg" font-family="IRANYekanXFANum" font-size="11">';
		var v;
		for (v = 50; v <= 110; v += 20) {
			s += '<line x1="' + pl + '" x2="' + (w - pr) + '" y1="' + Y(v).toFixed(1) + '" y2="' + Y(v).toFixed(1) + '" stroke="#eeeeee"/>';
			s += '<text x="' + (pl - 8) + '" y="' + Y(v).toFixed(1) + '" fill="#a6a6a6" text-anchor="end" dominant-baseline="middle">' + faDigits(v) + '</text>';
		}
		reads.forEach(function (r, i) {
			var missed = !!r.missed && i < futureFrom;
			s += '<text x="' + X(i).toFixed(1) + '" y="' + (h - 22) + '" fill="' + (missed ? '#c4c4c4' : '#747474') + '" text-anchor="middle">' + faDigits(r.time || '') + '</text>';
			if (missed) {
				s += '<circle cx="' + X(i).toFixed(1) + '" cy="' + (h - pb) + '" r="4.5" fill="#fff" stroke="#c4c4c4" stroke-width="2"/>';
			}
			if ((r.idx || 0) === 0) {
				s += '<text x="' + X(i).toFixed(1) + '" y="' + (h - 4) + '" fill="#383838" font-weight="700" text-anchor="middle">روز ' + faDigits(r.day || 1) + '</text>';
			}
		});
		s += bridgeLines(reads, X, Y, [
			{ get: function (r) { return r.pulse != null ? r.pulse : null; }, color: '#114b5f', dash: false }
		]);
		return s + '</svg>';
	}

	function bridgeLines(reads, X, Y, series) {
		var out = '';
		series.forEach(function (ser) {
			var pts = [];
			reads.forEach(function (r, i) {
				var val = ser.get(r);
				if (val != null) pts.push({ i: i, x: X(i), y: Y(val) });
			});
			var a, b, j;
			for (j = 0; j < pts.length - 1; j++) {
				a = pts[j];
				b = pts[j + 1];
				if (b.i - a.i > 1) {
					out += '<line x1="' + a.x.toFixed(1) + '" y1="' + a.y.toFixed(1) + '" x2="' + b.x.toFixed(1) + '" y2="' + b.y.toFixed(1) + '" stroke="' + ser.color + '" stroke-opacity=".45" stroke-width="1.6" stroke-dasharray="1.5 4" stroke-linecap="round"/>';
				} else {
					out += '<line x1="' + a.x.toFixed(1) + '" y1="' + a.y.toFixed(1) + '" x2="' + b.x.toFixed(1) + '" y2="' + b.y.toFixed(1) + '" stroke="' + ser.color + '" stroke-width="2.2"' + (ser.dash ? ' stroke-dasharray="6 5"' : '') + '/>';
				}
			}
			pts.forEach(function (p) {
				out += '<circle cx="' + p.x.toFixed(1) + '" cy="' + p.y.toFixed(1) + '" r="3.6" fill="#fff" stroke="' + ser.color + '" stroke-width="2"/>';
			});
		});
		return out;
	}

	function restPost(base, nonce, path, body) {
		return fetch(base.replace(/\/?$/, '/') + path.replace(/^\//, ''), {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': nonce,
				Accept: 'application/json'
			},
			body: JSON.stringify(body || {})
		}).then(function (r) {
			var ct = (r.headers.get('content-type') || '').toLowerCase();
			if (ct.indexOf('application/json') === -1) {
				return r.text().then(function () {
					return { status: r.status, body: null, nonJson: true };
				});
			}
			return r.json().then(
				function (b) { return { status: r.status, body: b, nonJson: false }; },
				function () { return { status: r.status, body: null, nonJson: true }; }
			);
		});
	}

	function chipValues(root) {
		return qsa('.bp-chip.is-on', root).map(function (b) {
			return b.getAttribute('data-value') || '';
		}).filter(Boolean);
	}

	function bindChips(root) {
		qsa('[data-mhc-chips]', root).forEach(function (wrap) {
			var exclusiveNone = wrap.getAttribute('data-mhc-exclusive-none') === '1';
			wrap.addEventListener('click', function (e) {
				var btn = e.target.closest('.bp-chip');
				if (!btn || btn.disabled || wrap.closest('[data-mhc-readonly="1"]')) return;
				var val = btn.getAttribute('data-value') || '';
				var on = btn.classList.contains('is-on');
				if (exclusiveNone) {
					if (val === 'none') {
						qsa('.bp-chip', wrap).forEach(function (c) { c.classList.remove('is-on'); });
						btn.classList.add('is-on');
					} else {
						var noneBtn = qs('.bp-chip[data-value="none"]', wrap);
						if (noneBtn) noneBtn.classList.remove('is-on');
						btn.classList.toggle('is-on', !on);
					}
				} else {
					btn.classList.toggle('is-on', !on);
				}
				wrap.dispatchEvent(new CustomEvent('mhc:chips', { bubbles: true }));
			});
		});
	}

	function latinNum(raw) {
		return String(raw || '')
			.replace(/[۰-۹]/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'.indexOf(d); })
			.replace(/[٠-٩]/g, function (d) { return '٠١٢٣٤٥٦٧٨٩'.indexOf(d); })
			.replace(/[^\d.]/g, '');
	}

	function initIntake() {
		var form = qs('[data-mhc-intake]');
		if (!form || form.getAttribute('data-mhc-readonly') === '1') return;
		bindChips(form);
		var hEl = qs('[data-mhc-height]', form);
		var wEl = qs('[data-mhc-weight]', form);
		var bmiEl = qs('[data-mhc-bmi]', form);
		function updBmi() {
			var h = parseFloat(latinNum(hEl && hEl.value));
			var w = parseFloat(latinNum(wEl && wEl.value));
			if (!h || !w || h < 50) {
				if (bmiEl) bmiEl.textContent = '—';
				return;
			}
			var bmi = w / Math.pow(h / 100, 2);
			if (bmiEl) bmiEl.textContent = faDigits(bmi.toFixed(1));
		}
		if (hEl) hEl.addEventListener('input', updBmi);
		if (wEl) wEl.addEventListener('input', updBmi);
		updBmi();

		var meds = qs('[data-mhc-meds]', form);
		var tpl = qs('#mhc-med-row-tpl');
		var addBtn = qs('[data-mhc-med-add]', form);
		if (addBtn && tpl && meds) {
			addBtn.addEventListener('click', function () {
				var node = tpl.content.cloneNode(true);
				meds.appendChild(node);
			});
		}
		if (meds) {
			meds.addEventListener('click', function (e) {
				var del = e.target.closest('[data-mhc-med-del]');
				if (!del) return;
				var row = del.closest('[data-mhc-med-row]');
				var rows = qsa('[data-mhc-med-row]', meds);
				if (row && rows.length > 1) row.remove();
			});
		}

		form.addEventListener('submit', function (e) {
			e.preventDefault();
			var btn = qs('[data-mhc-intake-submit]', form);
			var err = qs('[data-mhc-intake-err]', form);
			var base = form.getAttribute('data-mhc-rest-url') || '';
			var nonce = form.getAttribute('data-mhc-rest-nonce') || '';
			var cid = form.getAttribute('data-mhc-course-id') || '';
			function setErr(msg) {
				if (!err) return;
				if (msg) {
					err.hidden = false;
					err.textContent = msg;
				} else {
					err.hidden = true;
					err.textContent = '';
				}
			}
			var names = qsa('[name="med_name[]"]', form);
			var doses = qsa('[name="med_dose[]"]', form);
			var freqs = qsa('[name="med_freq[]"]', form);
			var whens = qsa('[name="med_when[]"]', form);
			var medList = [];
			names.forEach(function (inp, i) {
				var name = (inp.value || '').trim();
				var dose = ((doses[i] && doses[i].value) || '').trim();
				var freq = ((freqs[i] && freqs[i].value) || '').trim();
				var when = ((whens[i] && whens[i].value) || '').trim();
				if (!name && !dose) return;
				medList.push({ name: name, dose: dose, freq: freq, when: when });
			});
			var hxYes = !!(qs('input[name="hx_diagnosed"]:checked', form) && qs('input[name="hx_diagnosed"]:checked', form).value === '1');
			var payload = {
				height_cm: latinNum(hEl && hEl.value),
				weight_kg: latinNum(wEl && wEl.value),
				hx_diagnosed: hxYes ? 1 : 0,
				hx_since: (qs('[name="hx_since"]', form) || {}).value || '',
				hx_on_meds: (qs('input[name="hx_on_meds"]:checked', form) || {}).value === '1' ? 1 : 0,
				hx_hospitalized: (qs('input[name="hx_hospitalized"]:checked', form) || {}).value === '1' ? 1 : 0,
				conditions: chipValues(qs('[data-mhc-chips="conditions"]', form)),
				symptoms: chipValues(qs('[data-mhc-chips="symptoms"]', form)),
				symptom_other: (qs('[name="symptom_other"]', form) || {}).value || '',
				notes: (qs('[name="notes"]', form) || {}).value || '',
				meds: medList
			};
			setErr('');
			if (btn) {
				btn.classList.add('is-loading');
				btn.disabled = true;
			}
			restPost(base, nonce, 'courses/' + cid + '/intake', payload)
				.then(function (res) {
					if (btn) {
						btn.classList.remove('is-loading');
						btn.disabled = false;
					}
					if (!res.nonJson && res.body && res.body.ok) {
						var url = res.body.data && res.body.data.redirect;
						window.location.href = url || window.location.href;
						return;
					}
					setErr((res.body && res.body.error && res.body.error.message) || 'ثبت پرونده ممکن نشد.');
				})
				.catch(function () {
					if (btn) {
						btn.classList.remove('is-loading');
						btn.disabled = false;
					}
					setErr('ثبت پرونده ممکن نشد.');
				});
		});
	}

	function initSchedule() {
		var root = qs('[data-mhc-schedule]');
		if (!root) return;
		var ymd = root.getAttribute('data-mhc-start-ymd') || '';
		var hour = root.getAttribute('data-mhc-start-hour') || '';
		var base = root.getAttribute('data-mhc-rest-url') || '';
		var nonce = root.getAttribute('data-mhc-rest-nonce') || '';
		var cid = root.getAttribute('data-mhc-course-id') || '';
		var preview = qs('[data-mhc-schedule-preview]', root);
		var err = qs('[data-mhc-schedule-err]', root);
		var btn = qs('[data-mhc-schedule-submit]', root);

		function setErr(msg) {
			if (!err) return;
			if (msg) {
				err.hidden = false;
				err.textContent = msg;
			} else {
				err.hidden = true;
				err.textContent = '';
			}
		}

		function refreshPreview() {
			if (!preview || !ymd || !hour) return;
			var url = base.replace(/\/?$/, '/') + 'courses/' + cid + '/schedule-preview?start_ymd=' + encodeURIComponent(ymd) + '&start_hour=' + encodeURIComponent(hour);
			fetch(url, { credentials: 'same-origin', headers: { 'X-WP-Nonce': nonce, Accept: 'application/json' } })
				.then(function (r) { return r.json(); })
				.then(function (body) {
					var slots = (body && body.data && body.data.slots) || [];
					var html = '';
					var day = 0;
					slots.forEach(function (s) {
						if (s.day !== day) {
							day = s.day;
							html += '<li class="bp-day">روز ' + faDigits(day) + '<span class="bp-small">' + (s.jday || '') + '</span></li>';
						}
						html += '<li class="bp-slot" style="grid-template-columns:120px 1fr"><span class="bp-slot__time">نوبت ' + faDigits((s.idx || 0) + 1) + '</span><span>' + faDigits(s.time) + ' تا ' + faDigits(s.until) + '</span></li>';
					});
					preview.innerHTML = html;
					if (btn) {
						var label = 'شروع پایش';
						if (ymd && hour) label = 'شروع پایش از ساعت ' + faDigits(hour);
						var span = qs('span', btn) || btn;
						span.textContent = label;
					}
				})
				.catch(function () {});
		}

		qsa('[data-mhc-day-chips] .bp-chip', root).forEach(function (b) {
			b.addEventListener('click', function () {
				if (b.disabled) return;
				qsa('[data-mhc-day-chips] .bp-chip', root).forEach(function (x) { x.classList.remove('is-on'); });
				b.classList.add('is-on');
				ymd = b.getAttribute('data-ymd') || '';
				root.setAttribute('data-mhc-start-ymd', ymd);
				refreshPreview();
			});
		});
		qsa('[data-mhc-hour-chips] .bp-chip', root).forEach(function (b) {
			b.addEventListener('click', function () {
				qsa('[data-mhc-hour-chips] .bp-chip', root).forEach(function (x) { x.classList.remove('is-on'); });
				b.classList.add('is-on');
				hour = b.getAttribute('data-hour') || '';
				root.setAttribute('data-mhc-start-hour', hour);
				refreshPreview();
			});
		});
		refreshPreview();

		if (btn) {
			btn.addEventListener('click', function () {
				setErr('');
				btn.classList.add('is-loading');
				btn.disabled = true;
				restPost(base, nonce, 'courses/' + cid + '/schedule', { start_ymd: ymd, start_hour: hour })
					.then(function (res) {
						btn.classList.remove('is-loading');
						btn.disabled = false;
						if (!res.nonJson && res.body && res.body.ok) {
							window.location.href = (res.body.data && res.body.data.redirect) || window.location.href;
							return;
						}
						setErr((res.body && res.body.error && res.body.error.message) || 'شروع پایش ممکن نشد.');
					})
					.catch(function () {
						btn.classList.remove('is-loading');
						btn.disabled = false;
						setErr('شروع پایش ممکن نشد.');
					});
			});
		}
	}

	function initMonitor() {
		var root = qs('[data-mhc-monitor]');
		if (!root) return;
		var chartData = {};
		try {
			chartData = JSON.parse(root.getAttribute('data-mhc-chart') || '{}') || {};
		} catch (e) {
			chartData = {};
		}
		window.MhcChart.bp(qs('[data-mhc-chart-bp]', root), chartData);
		window.MhcChart.hr(qs('[data-mhc-chart-hr]', root), chartData);

		var card = qs('[data-mhc-record-card]', root);
		if (!card) return;
		bindChips(card);

		var otherWrap = qs('[data-mhc-other-wrap]', card);
		var chestNote = qs('[data-mhc-chest-note]', card);
		card.addEventListener('mhc:chips', function () {
			var syms = chipValues(qs('[data-mhc-chips="symptoms"]', card));
			if (otherWrap) otherWrap.hidden = syms.indexOf('other') < 0;
			if (chestNote) chestNote.hidden = syms.indexOf('chest') < 0;
		});

		var btn = qs('[data-mhc-record-submit]', card);
		var err = qs('[data-mhc-record-err]', card);
		var base = root.getAttribute('data-mhc-rest-url') || '';
		var nonce = root.getAttribute('data-mhc-rest-nonce') || '';
		var slotId = card.getAttribute('data-mhc-slot-id') || '';

		function clearFieldErrs() {
			qsa('[data-mhc-err]', card).forEach(function (el) { el.textContent = ''; });
		}
		function setFieldErrs(fields) {
			Object.keys(fields || {}).forEach(function (k) {
				var el = qs('[data-mhc-err="' + k + '"]', card);
				if (el) el.textContent = fields[k];
			});
		}

		if (btn) {
			btn.addEventListener('click', function () {
				clearFieldErrs();
				if (err) {
					err.hidden = true;
					err.textContent = '';
				}
				function val(name) {
					var el = qs('[data-mhc-f="' + name + '"]', card);
					return el ? latinNum(el.value) : '';
				}
				var payload = {
					r_sys: val('r_sys'),
					r_dia: val('r_dia'),
					l_sys: val('l_sys'),
					l_dia: val('l_dia'),
					pulse: val('pulse'),
					states: chipValues(qs('[data-mhc-chips="states"]', card)),
					symptoms: chipValues(qs('[data-mhc-chips="symptoms"]', card)),
					symptom_other: (qs('[data-mhc-f="symptom_other"]', card) || {}).value || '',
					note: (qs('[data-mhc-f="note"]', card) || {}).value || ''
				};
				var localErrs = {};
				function inRange(n, lo, hi) {
					var v = parseInt(n, 10);
					return !isNaN(v) && v >= lo && v <= hi;
				}
				if (!inRange(payload.r_sys, 60, 260)) localErrs.r_sys = 'فشار بالای دست راست باید بین ۶۰ و ۲۶۰ باشد.';
				if (!inRange(payload.r_dia, 30, 160)) localErrs.r_dia = 'فشار پایین دست راست باید بین ۳۰ و ۱۶۰ باشد.';
				if (!inRange(payload.l_sys, 60, 260)) localErrs.l_sys = 'فشار بالای دست چپ باید بین ۶۰ و ۲۶۰ باشد.';
				if (!inRange(payload.l_dia, 30, 160)) localErrs.l_dia = 'فشار پایین دست چپ باید بین ۳۰ و ۱۶۰ باشد.';
				if (!inRange(payload.pulse, 30, 220)) localErrs.pulse = 'ضربان باید بین ۳۰ و ۲۲۰ باشد.';
				if (!localErrs.r_sys && !localErrs.r_dia && parseInt(payload.r_sys, 10) <= parseInt(payload.r_dia, 10)) {
					localErrs.r_sys = 'فشار بالای دست راست باید از پایین بیشتر باشد.';
				}
				if (!localErrs.l_sys && !localErrs.l_dia && parseInt(payload.l_sys, 10) <= parseInt(payload.l_dia, 10)) {
					localErrs.l_sys = 'فشار بالای دست چپ باید از پایین بیشتر باشد.';
				}
				if (!payload.states.length) localErrs.states = 'حداقل یک حالت را انتخاب کنید.';
				if (!payload.symptoms.length) localErrs.symptoms = 'علائم این نوبت را انتخاب کنید.';
				if (payload.symptoms.indexOf('other') >= 0 && !String(payload.symptom_other || '').trim()) {
					localErrs.symptom_other = 'علامت «سایر» را بنویسید.';
				}
				if (Object.keys(localErrs).length) {
					setFieldErrs(localErrs);
					if (err) {
						err.hidden = false;
						err.textContent = localErrs[Object.keys(localErrs)[0]];
					}
					return;
				}
				btn.classList.add('is-loading');
				btn.disabled = true;
				restPost(base, nonce, 'slots/' + slotId + '/record', payload)
					.then(function (res) {
						btn.classList.remove('is-loading');
						btn.disabled = false;
						if (!res.nonJson && res.body && res.body.ok) {
							window.location.reload();
							return;
						}
						var fields = res.body && res.body.error && res.body.error.fields;
						if (fields) setFieldErrs(fields);
						if (err) {
							err.hidden = false;
							err.textContent = res.nonJson
								? 'ثبت نشد، دوباره تلاش کنید.'
								: (res.body && res.body.error && res.body.error.message) || 'ثبت نشد، دوباره تلاش کنید.';
						}
					})
					.catch(function () {
						btn.classList.remove('is-loading');
						btn.disabled = false;
						if (err) {
							err.hidden = false;
							err.textContent = 'ثبت نشد، دوباره تلاش کنید.';
						}
					});
			});
		}
	}

	function initDoctorReview() {
		var root = qs('[data-mhc-doctor-review]');
		if (root && window.MhcChart) {
			var chartData = {};
			try {
				chartData = JSON.parse(root.getAttribute('data-mhc-chart') || '{}') || {};
			} catch (e) {
				chartData = {};
			}
			window.MhcChart.bp(qs('[data-mhc-chart-bp]', root), chartData);
			window.MhcChart.hr(qs('[data-mhc-chart-hr]', root), chartData);
		}

		var card = qs('[data-mhc-decision-card]');
		if (!card) return;
		var review = qs('[data-mhc-doctor-review]') || card;
		var base = (review.getAttribute('data-mhc-rest-url') || (qs('[data-mhc-doctor-review]') || {}).getAttribute && '') || '';
		var nonce = review.getAttribute('data-mhc-rest-nonce') || '';
		var courseId = review.getAttribute('data-mhc-course-id') || '';
		if (!base) {
			base = review.getAttribute('data-mhc-rest-url') || '';
		}
		if (!courseId) {
			var wrap = qs('[data-mhc-doctor-review]');
			if (wrap) {
				base = wrap.getAttribute('data-mhc-rest-url') || base;
				nonce = wrap.getAttribute('data-mhc-rest-nonce') || nonce;
				courseId = wrap.getAttribute('data-mhc-course-id') || courseId;
			}
		}
		var err = qs('[data-mhc-decision-err]', card);
		var labels = {
			rx: 'ادامه: نوشتن نسخه',
			repeat: 'ثبت تصمیم',
			in_person: 'ثبت تصمیم'
		};

		if (card.getAttribute('data-mhc-seen-only') === '1') {
			var seenBtn = qs('[data-mhc-seen-submit]', card);
			if (seenBtn) {
				seenBtn.addEventListener('click', function () {
					seenBtn.classList.add('is-loading');
					seenBtn.disabled = true;
					restPost(base, nonce, 'doctor/courses/' + courseId + '/seen', {})
						.then(function (res) {
							seenBtn.classList.remove('is-loading');
							seenBtn.disabled = false;
							if (!res.nonJson && res.body && res.body.ok) {
								var redir = res.body.data && res.body.data.redirect;
								window.location.href = redir || window.location.href;
								return;
							}
							if (err) {
								err.hidden = false;
								err.textContent = res.nonJson
									? 'ثبت نشد، دوباره تلاش کنید.'
									: (res.body && res.body.error && res.body.error.message) || 'ثبت نشد، دوباره تلاش کنید.';
							}
						})
						.catch(function () {
							seenBtn.classList.remove('is-loading');
							seenBtn.disabled = false;
							if (err) {
								err.hidden = false;
								err.textContent = 'ثبت نشد، دوباره تلاش کنید.';
							}
						});
				});
			}
			return;
		}

		var chips = qs('[data-mhc-decision-chips]', card);
		var submit = qs('[data-mhc-decision-submit]', card);
		var labelEl = qs('[data-mhc-decision-label]', card);
		var decision = 'rx';
		var rxUrl = (qs('[data-mhc-doctor-review]') || card).getAttribute('data-mhc-rx-url') || '';
		if (chips) {
			chips.addEventListener('click', function (e) {
				var lab = e.target.closest('.bp-decide__card, .bp-chip');
				if (!lab) return;
				qsa('.bp-decide__card, .bp-chip', chips).forEach(function (b) { b.classList.remove('is-on'); });
				lab.classList.add('is-on');
				var input = qs('input[type="radio"]', lab);
				decision = (input && input.value) || lab.getAttribute('data-value') || 'rx';
				if (input) input.checked = true;
				if (labelEl) labelEl.textContent = labels[decision] || labels.rx;
			});
		}
		if (submit) {
			submit.addEventListener('click', function () {
				if (decision === 'rx') {
					window.location.href = rxUrl || (window.location.href + (window.location.href.indexOf('?') >= 0 ? '&' : '?') + 'mhc_next=rx');
					return;
				}
				var msg = (qs('[data-mhc-decision-msg]', card) || {}).value || '';
				submit.classList.add('is-loading');
				submit.disabled = true;
				restPost(base, nonce, 'doctor/courses/' + courseId + '/decision', {
					decision: decision,
					message: msg
				})
					.then(function (res) {
						submit.classList.remove('is-loading');
						submit.disabled = false;
						if (!res.nonJson && res.body && res.body.ok) {
							var redir = res.body.data && res.body.data.redirect;
							window.location.href = redir || window.location.href;
							return;
						}
						if (err) {
							err.hidden = false;
							err.textContent = res.nonJson
								? 'ثبت نشد، دوباره تلاش کنید.'
								: (res.body && res.body.error && res.body.error.message) || 'ثبت نشد، دوباره تلاش کنید.';
						}
					})
					.catch(function () {
						submit.classList.remove('is-loading');
						submit.disabled = false;
						if (err) {
							err.hidden = false;
							err.textContent = 'ثبت نشد، دوباره تلاش کنید.';
						}
					});
			});
		}
	}

	function initRxForm() {
		var root = qs('[data-mhc-rx-form]');
		if (!root) return;
		var base = root.getAttribute('data-mhc-rest-url') || '';
		var nonce = root.getAttribute('data-mhc-rest-nonce') || '';
		var courseId = root.getAttribute('data-mhc-course-id') || '';
		var drugs = qs('[data-mhc-rx-drugs]', root);
		var tpl = qs('[data-mhc-rx-tpl]', root);
		var err = qs('[data-mhc-rx-err]', root);
		var confirmBox = qs('[data-mhc-rx-confirm]', root);
		var dialog = qs('[data-mhc-rx-dialog]', root);
		var previewBody = qs('[data-mhc-rx-preview-body]', root);

		function renumber() {
			qsa('[data-mhc-rx-drug]', drugs).forEach(function (card, i) {
				var t = qs('[data-mhc-rx-title]', card) || qs('b', card);
				if (t) t.textContent = 'داروی ' + (i + 1);
			});
		}

		function collectItems() {
			var items = [];
			qsa('[data-mhc-rx-drug]', drugs).forEach(function (card) {
				var get = function (f) {
					var el = qs('[data-f="' + f + '"]', card);
					return el ? String(el.value || '').trim() : '';
				};
				items.push({
					name_en: get('name_en'),
					name_fa: get('name_fa'),
					dose: get('dose'),
					route: get('route') || 'oral',
					freq: get('freq') || '1d',
					time: get('time') || 'morning',
					duration: get('duration'),
					note: get('note')
				});
			});
			return items;
		}

		function payload() {
			return {
				items: collectItems(),
				tracking_code: (qs('[data-mhc-rx-tracking]', root) || {}).value || '',
				valid_until: (qs('[data-mhc-rx-valid]', root) || {}).value || '',
				message: (qs('[data-mhc-rx-msg]', root) || {}).value || ''
			};
		}

		root.addEventListener('click', function (e) {
			var del = e.target.closest('[data-mhc-rx-del]');
			if (del) {
				var card = del.closest('[data-mhc-rx-drug]');
				if (card && qsa('[data-mhc-rx-drug]', drugs).length > 1) {
					card.parentNode.removeChild(card);
					renumber();
				}
				return;
			}
			if (e.target.closest('[data-mhc-rx-add]') && tpl && drugs) {
				var node = tpl.content.cloneNode(true);
				drugs.appendChild(node);
				renumber();
				if (window.MnsPublic && typeof window.MnsPublic.enhanceSelects === 'function') {
					window.MnsPublic.enhanceSelects(drugs);
				} else if (typeof window.mnsEnhanceSelects === 'function') {
					window.mnsEnhanceSelects(drugs);
				}
				return;
			}
			if (e.target.closest('[data-mhc-rx-preview]')) {
				var items = collectItems();
				var html = '<table class="bp-rx-preview-table"><thead><tr><th>#</th><th>دارو</th><th>دوز</th><th>مصرف</th><th>مدت</th></tr></thead><tbody>';
				items.forEach(function (it, i) {
					html +=
						'<tr><td>' +
						(i + 1) +
						'</td><td><b dir="ltr">' +
						(it.name_en || '—') +
						'</b><br>' +
						(it.name_fa || '') +
						'</td><td dir="ltr">' +
						(it.dose || '') +
						'</td><td>' +
						(it.freq || '') +
						' / ' +
						(it.time || '') +
						'</td><td>' +
						(it.duration || '') +
						'</td></tr>';
				});
				html += '</tbody></table>';
				html +=
					'<p class="bp-small">کد پیگیری: <b dir="ltr">' +
					((qs('[data-mhc-rx-tracking]', root) || {}).value || '—') +
					'</b> · اعتبار: ' +
					((qs('[data-mhc-rx-valid]', root) || {}).value || '—') +
					'</p>';
				if (previewBody) previewBody.innerHTML = html;
				if (dialog && typeof dialog.showModal === 'function') dialog.showModal();
				return;
			}
			if (e.target.closest('[data-mhc-rx-submit]')) {
				if (confirmBox) confirmBox.hidden = false;
				return;
			}
			if (e.target.closest('[data-mhc-rx-confirm-no]')) {
				if (confirmBox) confirmBox.hidden = true;
				return;
			}
			if (e.target.closest('[data-mhc-rx-confirm-yes]')) {
				var btn = e.target.closest('[data-mhc-rx-confirm-yes]');
				btn.classList.add('is-loading');
				btn.disabled = true;
				if (err) err.hidden = true;
				restPost(base, nonce, 'doctor/courses/' + courseId + '/write-rx', payload())
					.then(function (res) {
						btn.classList.remove('is-loading');
						btn.disabled = false;
						if (!res.nonJson && res.body && res.body.ok) {
							var redir = res.body.data && res.body.data.redirect;
							window.location.href = redir || window.location.href;
							return;
						}
						if (err) {
							err.hidden = false;
							err.textContent = res.nonJson
								? 'ثبت نشد، دوباره تلاش کنید.'
								: (res.body && res.body.error && res.body.error.message) || 'ثبت نشد، دوباره تلاش کنید.';
						}
					})
					.catch(function () {
						btn.classList.remove('is-loading');
						btn.disabled = false;
						if (err) {
							err.hidden = false;
							err.textContent = 'ثبت نشد، دوباره تلاش کنید.';
						}
					});
			}
		});
		renumber();
	}

	function initPhase2() {
		var root = qs('[data-mhc-phase2]');
		if (!root) return;
		var base = root.getAttribute('data-mhc-rest-url') || '';
		var nonce = root.getAttribute('data-mhc-rest-nonce') || '';
		var courseId = root.getAttribute('data-mhc-course-id') || '';
		var mode = root.getAttribute('data-mhc-mode') || 'phase2';
		var confirmBox = qs('[data-mhc-phase2-confirm]', root);
		var err = qs('[data-mhc-phase2-err]', root);
		var path = mode === 'repeat' ? 'courses/' + courseId + '/start-repeat' : 'courses/' + courseId + '/start-phase2';

		root.addEventListener('click', function (e) {
			if (e.target.closest('[data-mhc-phase2-start]')) {
				if (confirmBox) confirmBox.hidden = false;
				return;
			}
			if (e.target.closest('[data-mhc-phase2-no]')) {
				if (confirmBox) confirmBox.hidden = true;
				return;
			}
			var yes = e.target.closest('[data-mhc-phase2-yes]');
			if (!yes) return;
			yes.classList.add('is-loading');
			yes.disabled = true;
			if (err) err.hidden = true;
			restPost(base, nonce, path, {})
				.then(function (res) {
					yes.classList.remove('is-loading');
					yes.disabled = false;
					if (!res.nonJson && res.body && res.body.ok) {
						var redir = res.body.data && res.body.data.redirect;
						window.location.href = redir || window.location.href;
						return;
					}
					if (err) {
						err.hidden = false;
						err.textContent = res.nonJson
							? 'شروع نشد، دوباره تلاش کنید.'
							: (res.body && res.body.error && res.body.error.message) || 'شروع نشد، دوباره تلاش کنید.';
					}
				})
				.catch(function () {
					yes.classList.remove('is-loading');
					yes.disabled = false;
					if (err) {
						err.hidden = false;
						err.textContent = 'شروع نشد، دوباره تلاش کنید.';
					}
				});
		});
	}

	function initRate() {
		var root = qs('[data-mhc-rate]');
		if (!root) return;
		var base = root.getAttribute('data-mhc-rest-url') || '';
		var nonce = root.getAttribute('data-mhc-rest-nonce') || '';
		var courseId = root.getAttribute('data-mhc-course-id') || '';
		var err = qs('[data-mhc-rate-err]', root);
		var btn = qs('[data-mhc-rate-submit]', root);

		qsa('[data-mhc-rate-stars]', root).forEach(function (wrap) {
			var hidden = qs('[data-mhc-rate-f]', wrap);
			qsa('[data-mhc-star]', wrap).forEach(function (starBtn) {
				starBtn.addEventListener('click', function () {
					var v = parseInt(starBtn.getAttribute('data-mhc-star'), 10) || 0;
					if (hidden) hidden.value = String(v);
					qsa('[data-mhc-star]', wrap).forEach(function (b) {
						var n = parseInt(b.getAttribute('data-mhc-star'), 10) || 0;
						b.classList.toggle('on', n <= v);
					});
				});
			});
		});

		if (!btn) return;
		btn.addEventListener('click', function () {
			var payload = { comment: (qs('[data-mhc-rate-comment]', root) || {}).value || '' };
			['speed', 'clarity', 'satisfaction'].forEach(function (k) {
				var el = qs('[data-mhc-rate-f="' + k + '"]', root);
				payload[k] = el ? parseInt(el.value, 10) || 0 : 0;
			});
			btn.classList.add('is-loading');
			btn.disabled = true;
			if (err) err.hidden = true;
			restPost(base, nonce, 'courses/' + courseId + '/rate', payload)
				.then(function (res) {
					btn.classList.remove('is-loading');
					btn.disabled = false;
					if (!res.nonJson && res.body && res.body.ok) {
						location.reload();
						return;
					}
					if (err) {
						err.hidden = false;
						err.textContent = res.nonJson
							? 'ثبت نشد، دوباره تلاش کنید.'
							: (res.body && res.body.error && res.body.error.message) || 'ثبت نشد.';
					}
				})
				.catch(function () {
					btn.classList.remove('is-loading');
					btn.disabled = false;
					if (err) {
						err.hidden = false;
						err.textContent = 'ثبت نشد، دوباره تلاش کنید.';
					}
				});
		});
	}

	function initNewCourse() {
		var root = qs('[data-mhc-new-course]');
		if (!root) return;
		var list = qs('[data-mhc-courses-list]') || root;
		var base = list.getAttribute('data-mhc-rest-url') || '';
		var nonce = list.getAttribute('data-mhc-rest-nonce') || '';
		var err = qs('[data-mhc-new-err]', root);
		var modeInput = qs('[data-mhc-new-mode-val]', root);
		var submit = qs('[data-mhc-new-submit]', root);

		document.querySelectorAll('[data-mhc-scroll-new]').forEach(function (b) {
			b.addEventListener('click', function () {
				root.scrollIntoView({ behavior: 'smooth', block: 'start' });
			});
		});

		root.addEventListener('click', function (e) {
			var pick = e.target.closest('[data-mhc-new-pick]');
			if (pick && !pick.disabled) {
				qsa('[data-mhc-new-pick]', root).forEach(function (p) {
					p.classList.toggle('is-on', p === pick);
				});
				if (modeInput) modeInput.value = pick.getAttribute('data-mhc-new-pick') || '';
			}
		});

		function createCourse() {
			var consent = qs('[data-mhc-new-consent]', root);
			if (!consent || !consent.checked) {
				if (err) {
					err.hidden = false;
					err.textContent = 'پذیرش قوانین الزامی است.';
				}
				return;
			}
			var mode = modeInput ? modeInput.value : '';
			if (!mode) {
				if (err) {
					err.hidden = false;
					err.textContent = 'یک گزینه را انتخاب کنید.';
				}
				return;
			}
			if (submit) {
				submit.classList.add('is-loading');
				submit.disabled = true;
			}
			if (err) err.hidden = true;
			restPost(base, nonce, 'courses/new', { consent: 1, mode: mode })
				.then(function (res) {
					if (submit) {
						submit.classList.remove('is-loading');
						submit.disabled = false;
					}
					if (!res.nonJson && res.body && res.body.ok) {
						var redir = res.body.data && res.body.data.redirect;
						window.location.href = redir || window.location.href;
						return;
					}
					if (err) {
						err.hidden = false;
						err.textContent = res.nonJson
							? 'خطا؛ دوباره تلاش کنید.'
							: (res.body && res.body.error && res.body.error.message) || 'ایجاد دوره ممکن نشد.';
					}
				})
				.catch(function () {
					if (submit) {
						submit.classList.remove('is-loading');
						submit.disabled = false;
					}
					if (err) {
						err.hidden = false;
						err.textContent = 'خطا؛ دوباره تلاش کنید.';
					}
				});
		}

		if (submit) submit.addEventListener('click', createCourse);
	}

	initDoctorAccept();
	initCopy();
	initInviteSms();
	initCoursePay();
	initIntake();
	initDoctorReview();
	initSchedule();
	initMonitor();
	initRxForm();
	initPhase2();
	initRate();
	initNewCourse();
})();
