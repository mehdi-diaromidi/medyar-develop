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

	initDoctorAccept();
	initCopy();
	initInviteSms();
	initCoursePay();
})();
