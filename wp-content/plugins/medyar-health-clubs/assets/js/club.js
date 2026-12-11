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
	/* Birthday: the same Jalali picker as the nurse profile (MNS initNurseProfile). */
	function bindBirthday(form) {
		var input = qs('input[data-mhc-birthday]', form);
		if (!input || input.getAttribute('data-mhc-bound')) return;
		input.setAttribute('data-mhc-bound', '1');
		var $ = window.jQuery;
		if (!$ || !$.fn || !$.fn.persianDatepicker) {
			input.readOnly = false; // no picker: let the user type 1370/01/01
			input.setAttribute('placeholder', '۱۳۷۰/۰۱/۰۱');
			return;
		}
		var arrow = function (d) {
			return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="' + d + '"/></svg>';
		};
		var years = [];
		for (var y = new Date().getFullYear() - 621; y >= 1300; y--) years.push(y);
		var opts = {
			theme: 'mns',
			formatDate: 'YYYY/0M/0D',
			cellWidth: 38,
			cellHeight: 34,
			fontSize: 13,
			closeOnBlur: false,
			calendarPosition: { x: 0, y: 6 },
			selectableYears: years,
			prevArrow: arrow('m9 6 6 6-6 6'),
			nextArrow: arrow('m15 6-6 6 6 6'),
			/* Same as the MNS new-order date picker: the box takes the control's width and sits 6px under it. */
			onShow: function (calendar) {
				calendar.addClass('pdp-no-today'); // a birth date is never «now»
				var host = input.closest('.arp-field-block__control') || input;
				var rect = host.getBoundingClientRect();
				var inRect = input.getBoundingClientRect();
				var w = Math.round(rect.width);
				calendar.outerWidth(w);
				var maxLeft = document.documentElement.clientWidth - w - 8;
				var left = Math.max(8, Math.min(rect.left, maxLeft));
				this.calendarPosition.x = left - inRect.left;
				this.calendarPosition.y = rect.bottom - inRect.bottom + 6;
				window.requestAnimationFrame(function () {
					var el = document.querySelector('.pdp-mns');
					if (!el) return;
					var r = host.getBoundingClientRect();
					var cw = document.documentElement.clientWidth;
					el.style.width = Math.round(r.width) + 'px';
					el.style.left = Math.round(Math.max(8, Math.min(r.left, cw - r.width - 8)) + window.pageXOffset) + 'px';
					el.style.top = Math.round(r.bottom + window.pageYOffset + 6) + 'px';
				});
			},
			onSelect: function () {
				this.selectedDate = input.value;
				input.dispatchEvent(new Event('change', { bubbles: true }));
			}
		};
		if (/^\d{4}\/\d{2}\/\d{2}$/.test(input.value)) opts.selectedDate = input.value;
		$(input).persianDatepicker(opts);
	}

	/* Patient signup: one error under its field (same look as the nurse forms); cleared when the field changes. */
	function fieldBlock(form, field) {
		var input = qs('[name="' + field + '"]', form);
		return input ? (input.closest('.mns-field-block, .mns-na__check') || input.parentNode) : null;
	}
	function clearFieldErr(block) {
		if (!block) return;
		block.classList.remove('is-invalid');
		qsa('.mns-na__err[data-mhc-err]', block).forEach(function (el) { el.parentNode.removeChild(el); });
	}
	function showFieldErr(form, field, msg) {
		var block = fieldBlock(form, field);
		if (!block) return null;
		clearFieldErr(block);
		block.classList.add('is-invalid');
		var err = document.createElement('span');
		err.className = 'mns-na__err';
		err.setAttribute('data-mhc-err', field);
		err.setAttribute('role', 'alert');
		err.textContent = msg;
		block.appendChild(err);
		return block;
	}
	function toLatinDigits(v) {
		return String(v || '')
			.replace(/[\u06F0-\u06F9]/g, function (d) { return String(d.charCodeAt(0) - 0x06F0); })
			.replace(/[\u0660-\u0669]/g, function (d) { return String(d.charCodeAt(0) - 0x0660); });
	}
	/* '' when fine, otherwise what is wrong (same rule as the server and the nurse form). */
	function nationalIdError(raw) {
		var v = toLatinDigits(raw).replace(/[\s\-\u200C\u200E\u200F]+/g, '');
		if (!v) return 'کد ملی را وارد کنید.';
		if (!/^[0-9]+$/.test(v)) return 'کد ملی فقط باید شامل عدد باشد.';
		if (v.length !== 10) return 'کد ملی باید دقیقاً ۱۰ رقم باشد.';
		if (/^(\d)\1{9}$/.test(v)) return 'کد ملی واردشده معتبر نیست؛ رقم‌ها را دوباره بررسی کنید.';
		var sum = 0;
		for (var k = 0; k < 9; k++) sum += Number(v.charAt(k)) * (10 - k);
		var r = sum % 11;
		var c = Number(v.charAt(9));
		return ((r < 2 && c === r) || (r >= 2 && c === 11 - r)) ? '' : 'کد ملی واردشده معتبر نیست؛ رقم‌ها را دوباره بررسی کنید.';
	}
	function patientFormErrors(form) {
		var out = [];
		var val = function (name) {
			var el = qs('[name="' + name + '"]', form);
			return el ? String(el.value || '').trim() : '';
		};
		if (!val('first_name')) out.push(['first_name', 'نام را وارد کنید.']);
		if (!val('last_name')) out.push(['last_name', 'نام خانوادگی را وارد کنید.']);
		var nidErr = nationalIdError(val('national_id'));
		if (nidErr) out.push(['national_id', nidErr]);
		var birth = toLatinDigits(val('birth_date'));
		if (!birth) out.push(['birth_date', 'تاریخ تولد را انتخاب کنید.']);
		else if (!/^\d{4}\/\d{1,2}\/\d{1,2}$/.test(birth)) out.push(['birth_date', 'تاریخ تولد را به شکل ۱۳۷۰/۰۱/۰۱ وارد کنید.']);
		if (!qs('input[name="gender"]:checked', form)) out.push(['gender', 'جنسیت را انتخاب کنید.']);
		if (!val('province')) out.push(['province', 'استان را انتخاب کنید.']);
		if (!val('city_id')) out.push(['city_id', 'شهر را انتخاب کنید.']);
		if (!val('insurance_base')) out.push(['insurance_base', 'بیمه‌ی پایه را انتخاب کنید.']);
		var consent = qs('input[name="consent"]', form);
		if (consent && !consent.checked) out.push(['consent', 'برای ادامه، قوانین و رضایت‌نامه را بپذیرید.']);
		return out;
	}
	function bindPatientChecks(form) {
		if (form.getAttribute('data-mhc-checks')) return;
		form.setAttribute('data-mhc-checks', '1');
		qsa('input, select, textarea', form).forEach(function (el) {
			var clear = function () { clearFieldErr(el.closest('.mns-field-block, .mns-na__check')); };
			el.addEventListener('input', clear);
			el.addEventListener('change', clear);
		});
		// National ID: say it is wrong as soon as the user leaves the field, not only on submit.
		var nid = qs('input[name="national_id"]', form);
		if (nid) {
			nid.addEventListener('blur', function () {
				if (!nid.value.trim()) return;
				var msg = nationalIdError(nid.value);
				if (msg) showFieldErr(form, 'national_id', msg);
			});
		}
		form.addEventListener('submit', function (e) {
			var errs = patientFormErrors(form);
			if (!errs.length) return;
			e.preventDefault();
			var first = null;
			errs.forEach(function (pair) {
				var block = showFieldErr(form, pair[0], pair[1]);
				if (!first) first = block;
			});
			if (first && first.scrollIntoView) first.scrollIntoView({ behavior: 'smooth', block: 'center' });
			var input = first ? qs('input:not([type="hidden"]):not([readonly]), select, textarea', first) : null;
			if (input && input.focus) {
				try { input.focus({ preventScroll: true }); } catch (err) { input.focus(); }
			}
		});
	}
	/* Server-side error after submit (anything the browser could not know). */
	function markServerError(form) {
		var field = form.getAttribute('data-mhc-err-field');
		if (!field) return;
		var block = showFieldErr(form, field, form.getAttribute('data-mhc-err-msg') || '');
		if (block && 'consent' === field && block.scrollIntoView) block.scrollIntoView({ behavior: 'smooth', block: 'center' });
	}

	/* «این دوره برای کیست؟»: picking a person refills the form with their saved club profile (blank for a new one). */
	function bindPatientPick(form) {
		var group = qs('[data-mhc-pick]', form);
		var input = qs('[data-mhc-pick-input]', form);
		var mapEl = qs('[data-mhc-pick-map]', form);
		if (!group || !input || !mapEl) return;
		var map = {};
		try { map = JSON.parse(mapEl.textContent || '{}') || {}; } catch (e) { map = {}; }
		var hint = qs('[data-mhc-pick-hint]', form);
		function setVal(name, value) {
			var el = form.elements[name];
			if (!el) return;
			value = value == null ? '' : String(value);
			if (el.length && !el.tagName) {
				Array.prototype.forEach.call(el, function (r) { r.checked = r.value === value; });
				return;
			}
			el.value = value;
			if ('SELECT' === el.tagName) el.dispatchEvent(new Event('change', { bubbles: true }));
		}
		function paintHint(card) {
			if (!hint) return;
			var key = card.getAttribute('data-value');
			var text = card.getAttribute('data-open') ? hint.getAttribute('data-open') : ('new' === key ? hint.getAttribute('data-new') : '');
			hint.textContent = text || '';
			hint.hidden = !text;
		}
		// «افزودن بیمار جدید» opens a panel under the cards (like the nursing order form):
		// the patient-details fields move into it, and section ۲ is hidden meanwhile.
		var details = qs('[data-mhc-details]', form);
		var detailsBody = qs('[data-mhc-details-body]', form);
		var newPanel = qs('[data-mhc-new-panel]', form);
		var newCollapse = qs('[data-mhc-new-collapse]', form);
		var faDigits = '۰۱۲۳۴۵۶۷۸۹';
		function renumber() {
			var n = 0;
			qsa('.bp-sec', form).forEach(function (sec) {
				var num = qs('.bp-sec__n', sec);
				if (!num || 'none' === sec.style.display) return;
				n += 1;
				num.textContent = String(n).replace(/\d/g, function (d) { return faDigits.charAt(+d); });
			});
		}
		function syncNew(on) {
			if (!details || !detailsBody || !newPanel || !newCollapse) return;
			if (on) {
				newPanel.appendChild(detailsBody);
				details.style.display = 'none';
				newCollapse.classList.add('is-open');
			} else {
				newCollapse.classList.remove('is-open');
				details.appendChild(detailsBody);
				details.style.display = '';
			}
			renumber();
		}
		function choose(card, refill) {
			qsa('[data-mns-patient-card]', group).forEach(function (c) {
				var on = c === card;
				c.classList.toggle('is-selected', on);
				c.setAttribute('aria-checked', on ? 'true' : 'false');
			});
			var key = card.getAttribute('data-value') || 'self';
			input.value = key;
			paintHint(card);
			syncNew('new' === key);
			if (!refill) return;
			var p = map[key] || {};
			['first_name', 'last_name', 'national_id', 'gender', 'insurance_no'].forEach(function (k) { setVal(k, p[k]); });
			setVal('birth_date', p.birth_date_raw || '');
			setVal('insurance_base', p.insurance_base);
			setVal('insurance_extra', p.insurance_extra);
			var prov = qs('[data-mns-prov]', form);
			if (prov) {
				prov.value = String(p.province || '').toUpperCase();
				prov.dispatchEvent(new Event('change', { bubbles: true })); // syncs the dropdown face, clears the city
				form.setAttribute('data-mhc-city', p.city_id || '');
				fillCities(form);
			}
			qsa('.is-invalid, [data-mhc-field-err]', form).forEach(function (el) {
				if (el.hasAttribute('data-mhc-field-err')) el.remove(); else el.classList.remove('is-invalid');
			});
			var first = form.elements.first_name;
			if ('new' === key && first && first.focus) first.focus({ preventScroll: true });
		}
		group.addEventListener('click', function (e) {
			var card = e.target.closest('[data-mns-patient-card]');
			if (!card || !group.contains(card) || card.classList.contains('is-selected')) return;
			choose(card, true);
		});
		var current = qs('[data-mns-patient-card].is-selected', group);
		if (current) paintHint(current);
		if (current && 'new' === current.getAttribute('data-value')) syncNew(true);
	}

	qsa('form[data-mhc-patient-form]').forEach(function (form) {
		bindLocations(form);
		bindPatientPick(form);
		bindBirthday(form);
		bindPatientChecks(form);
		markServerError(form);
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
			setCollapse(hint, !!failed); // only an error is shown under the switch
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

		/* Discount code: applied and removed in place; the box, totals and pay buttons follow. */
		var cpnBox = qs('[data-mhc-coupon]', root);
		var cpnInput = cpnBox && qs('[data-mhc-coupon-input]', cpnBox);
		var cpnBtn = cpnBox && qs('[data-mhc-coupon-apply]', cpnBox);
		var cpnErr = cpnBox && qs('[data-mhc-coupon-err]', cpnBox);
		var cpnBody = cpnBox && qs('[data-mhc-coupon-body]', cpnBox);
		var cpnSummary = cpnBox && qs('summary', cpnBox);
		var cpnRemove = qs('[data-mhc-coupon-remove]', root);
		var still = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
		var cpnAnim = null;
		function cpnSay(msg) {
			if (!cpnErr) return;
			cpnErr.hidden = !msg;
			cpnErr.textContent = msg || '';
		}
		function setText(sel, text) {
			var el = qs(sel, root);
			if (el) el.textContent = text;
		}
		function fadeIn(el) {
			if (still || !el.animate) return;
			el.animate([{ opacity: 0, transform: 'translateY(-4px)' }, { opacity: 1, transform: 'none' }], { duration: 220, easing: 'ease-out' });
		}
		/* Paint the box from the server's quote. */
		function cpnPaint(d) {
			var on = d.discount > 0;
			if (d.final > 0 && wallet > 0 && !qs('[data-mhc-wallet-switch]', root)) {
				window.location.reload(); /* the wallet choice was not on the page */
				return;
			}
			setText('[data-mhc-cpn-list]', d.list_txt);
			setText('[data-mhc-cpn-off]', d.off_txt);
			setText('[data-mhc-cpn-code]', d.code || '');
			setText('[data-mhc-cpn-final]', d.final_txt);
			setText('[data-mhc-cpn-total-label]', on ? 'مبلغ قابل پرداخت' : 'مبلغ دوره');
			qsa('[data-mhc-cpn-show]', root).forEach(function (row) {
				var was = row.hidden;
				row.hidden = !on;
				if (on && was) fadeIn(row);
			});
			if (cpnBox) {
				cpnBox.hidden = on;
				if (!on) {
					cpnBox.open = false;
					cpnBox.classList.remove('is-open', 'is-closing');
					if (cpnInput) cpnInput.value = '';
					cpnSay('');
				}
			}
			total = d.final;
			split = d.split || 0;
			root.setAttribute('data-mhc-course-total', String(total));
			root.setAttribute('data-mhc-split', String(split));
			setText('[data-mhc-split-amt]', d.split_txt || '');
			var free = total < 1;
			qsa('.mns-invd__wallet').forEach(function (w) { w.hidden = free; });
			var note = qs('[data-mhc-gateway-note]', root);
			if (note) note.hidden = free;
			btns.forEach(function (b) { b.setAttribute('data-mhc-pay-label', free ? 'ثبت و ادامه' : 'پرداخت و ادامه'); });
			if (free) walletSwitches.forEach(function (sw) { sw.checked = false; });
			paintSplit();
		}
		function cpnBusy(btn, on) {
			btn.disabled = !!on;
			btn.classList.toggle('is-loading', !!on);
		}
		function cpnApply() {
			var code = (cpnInput.value || '').trim();
			if (!code) {
				cpnSay('کد تخفیف را بنویسید.');
				cpnInput.focus();
				return;
			}
			cpnSay('');
			setErr('');
			cpnBusy(cpnBtn, true);
			post('/courses/' + courseId + '/coupon', { code: code })
				.then(function (res) {
					cpnBusy(cpnBtn, false);
					if (!res.nonJson && res.body && res.body.ok && res.body.data) {
						cpnPaint(res.body.data);
						if (cpnRemove) cpnRemove.focus();
						return;
					}
					cpnSay(payErr(res, 'کد تخفیف اعمال نشد.'));
				})
				.catch(function () {
					cpnBusy(cpnBtn, false);
					cpnSay('ارتباط برقرار نشد، دوباره تلاش کنید.');
				});
		}
		if (cpnBtn && cpnInput) {
			cpnBtn.addEventListener('click', cpnApply);
			cpnInput.addEventListener('keydown', function (e) {
				if (e.key === 'Enter') {
					e.preventDefault();
					cpnApply();
				}
			});
			cpnInput.addEventListener('input', function () {
				cpnSay('');
			});
			/* The box slides open and shut instead of jumping. */
			if (cpnBody && cpnSummary && cpnBody.animate && !still) {
				cpnSummary.addEventListener('click', function (e) {
					e.preventDefault();
					var opening = !cpnBox.open || cpnBox.classList.contains('is-closing');
					var from = cpnBody.getBoundingClientRect().height;
					if (cpnAnim) cpnAnim.cancel();
					cpnBox.classList.toggle('is-closing', !opening);
					if (opening) {
						cpnBox.open = true;
						cpnBox.classList.add('is-open');
					} else {
						cpnBox.classList.remove('is-open');
					}
					var to = opening ? cpnBody.scrollHeight : 0;
					cpnAnim = cpnBody.animate(
						[
							{ height: from + 'px', opacity: opening ? 0 : 1, transform: opening ? 'translateY(-4px)' : 'none' },
							{ height: to + 'px', opacity: opening ? 1 : 0, transform: opening ? 'none' : 'translateY(-4px)' }
						],
						{ duration: opening ? 260 : 200, easing: 'cubic-bezier(.2,.7,.2,1)' }
					);
					cpnAnim.onfinish = function () {
						cpnAnim = null;
						if (!opening) {
							cpnBox.open = false;
							cpnBox.classList.remove('is-closing');
						} else {
							cpnInput.focus();
						}
					};
				});
			} else {
				cpnBox.addEventListener('toggle', function () {
					cpnBox.classList.toggle('is-open', cpnBox.open);
					if (cpnBox.open) cpnInput.focus();
				});
			}
		}
		if (cpnRemove) {
			cpnRemove.addEventListener('click', function () {
				cpnBusy(cpnRemove, true);
				fetch(restBase + '/courses/' + courseId + '/coupon', {
					method: 'DELETE',
					credentials: 'same-origin',
					headers: { 'X-WP-Nonce': restNonce, Accept: 'application/json' }
				})
					.then(function (r) {
						return r.json();
					})
					.then(function (body) {
						cpnBusy(cpnRemove, false);
						if (body && body.ok && body.data) {
							cpnPaint(body.data);
							if (cpnSummary) cpnSummary.focus();
							return;
						}
						window.location.reload();
					})
					.catch(function () {
						cpnBusy(cpnRemove, false);
						window.location.reload();
					});
			});
		}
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

	/* Open/close a block by height + fade (same motion as the patient medicine rows). */
	function slideBlock(el, opening, done) {
		var still = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
		if (still || !el.animate) {
			if (done) done();
			return;
		}
		var cs = window.getComputedStyle(el);
		var frames = [
			{ height: '0px', marginBottom: '0px', paddingTop: '0px', paddingBottom: '0px', opacity: 0 },
			{ height: el.offsetHeight + 'px', marginBottom: cs.marginBottom, paddingTop: cs.paddingTop, paddingBottom: cs.paddingBottom, opacity: 1 }
		];
		el.style.overflow = 'hidden';
		var anim = el.animate(opening ? frames : frames.slice().reverse(), { duration: 260, easing: 'cubic-bezier(0.2, 0.7, 0.3, 1)' });
		anim.onfinish = function () {
			el.style.overflow = '';
			if (done) done();
		};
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
			chartTip(el, reads, 'bp');
		},
		hr: function (el, payload) {
			if (!el) return;
			var reads = (payload && payload.reads) || [];
			var futureFrom = (payload && payload.future_from != null) ? payload.future_from : reads.length;
			el.innerHTML = buildHrSvg(reads, futureFrom, 836, 190);
			chartTip(el, reads, 'hr');
		}
	};

	/* Hover box on chart points, same look as the partner dashboard (Chart.js default tooltip). */
	function chartTip(el, reads, kind) {
		var tip = document.createElement('div');
		tip.className = 'bp-ctip';
		tip.setAttribute('role', 'tooltip');
		tip.hidden = true;
		el.classList.add('bp-chart-wrap');
		el.appendChild(tip);
		var hot = -1;
		function line(color, label, value) {
			return '<p class="bp-ctip__row"><i style="background:' + color + '"></i><span>' + label + ': ' + value + '</span></p>';
		}
		function body(r) {
			if (!r.r && r.pulse == null) return '<p class="bp-ctip__row"><span>این نوبت ثبت نشد</span></p>';
			if (kind === 'hr') return line('#114b5f', 'ضربان', faDigits(r.pulse));
			return line('#d60043', 'دست راست', faDigits(r.r[0] + ' / ' + r.r[1])) + line('#16a34a', 'دست چپ', faDigits(r.l[0] + ' / ' + r.l[1]));
		}
		function hide() {
			tip.hidden = true;
			hot = -1;
			qsa('.bp-chart__pt.is-hot', el).forEach(function (c) { c.classList.remove('is-hot'); });
		}
		function show(target) {
			var i = parseInt(target.getAttribute('data-i'), 10);
			var r = reads[i];
			if (!r) return;
			if (i !== hot) {
				hide();
				hot = i;
				tip.innerHTML = '<p class="bp-ctip__title">روز ' + faDigits(r.day || 1) + ' · ساعت ' + faDigits(r.time || '') + '</p>' + body(r);
				qsa('.bp-chart__pt[data-i="' + i + '"]', el).forEach(function (c) { c.classList.add('is-hot'); });
			}
			tip.hidden = false;
			/* Above the highest point of this reading; below it if there is no room. */
			var box = el.getBoundingClientRect();
			var top = Infinity, cx = 0;
			qsa('.bp-chart__pt[data-i="' + i + '"]', el).forEach(function (c) {
				var b = c.getBoundingClientRect();
				if (b.top < top) { top = b.top; cx = b.left + b.width / 2; }
			});
			var x = cx - box.left, y = top - box.top;
			var tw = tip.offsetWidth, th = tip.offsetHeight;
			var below = box.top + y - th - 10 < 70; /* room on screen above the point (sticky header ~70px) */
			tip.classList.toggle('is-below', below);
			var left = Math.min(Math.max(x - tw / 2, 0), box.width - tw);
			tip.style.left = left + 'px';
			tip.style.top = (below ? y + 22 : y - th - 10) + 'px';
			tip.style.setProperty('--caret', (x - left) + 'px');
		}
		el.addEventListener('mouseover', function (e) {
			var t = e.target.closest && e.target.closest('.bp-chart__hit');
			if (t) show(t);
		});
		el.addEventListener('mouseout', function (e) {
			var t = e.target.closest && e.target.closest('.bp-chart__hit');
			var to = e.relatedTarget && e.relatedTarget.closest && e.relatedTarget.closest('.bp-chart__hit');
			if (t && (!to || to.getAttribute('data-i') !== t.getAttribute('data-i'))) hide();
		});
		el.addEventListener('click', function (e) {
			var t = e.target.closest && e.target.closest('.bp-chart__hit');
			if (t) show(t);
			else hide();
		});
	}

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
				s += '<circle class="bp-chart__pt bp-chart__hit" data-i="' + i + '" cx="' + X(i).toFixed(1) + '" cy="' + (h - pb) + '" r="4.5" fill="#fff" stroke="#c4c4c4" stroke-width="2"/>';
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
				s += '<circle class="bp-chart__pt bp-chart__hit" data-i="' + i + '" cx="' + X(i).toFixed(1) + '" cy="' + (h - pb) + '" r="4.5" fill="#fff" stroke="#c4c4c4" stroke-width="2"/>';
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
				out += '<circle class="bp-chart__pt" data-i="' + p.i + '" cx="' + p.x.toFixed(1) + '" cy="' + p.y.toFixed(1) + '" r="3.6" fill="#fff" stroke="' + ser.color + '" stroke-width="2"/>';
			});
			pts.forEach(function (p) {
				out += '<circle class="bp-chart__hit" data-i="' + p.i + '" cx="' + p.x.toFixed(1) + '" cy="' + p.y.toFixed(1) + '" r="11" fill="transparent"/>';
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
		var bmiWrap = qs('[data-mhc-bmi-wrap]', form);
		/* BMI only from a believable height and weight; otherwise say which one is wrong. */
		function hwState() {
			var h = parseFloat(latinNum(hEl && hEl.value));
			var w = parseFloat(latinNum(wEl && wEl.value));
			var st = { h: h, w: w, hBad: '', wBad: '', bmi: 0 };
			if (hEl && hEl.value.trim() && !(h >= 100 && h <= 250)) st.hBad = 'با این قد شاخص توده‌ی بدن حساب نمی‌شود؛ قد را بین ۱۰۰ تا ۲۵۰ سانتی‌متر بنویسید.';
			if (wEl && wEl.value.trim() && !(w >= 30 && w <= 300)) st.wBad = 'با این وزن شاخص توده‌ی بدن حساب نمی‌شود؛ وزن را بین ۳۰ تا ۳۰۰ کیلوگرم بنویسید.';
			if (h && w && !st.hBad && !st.wBad) {
				st.bmi = w / Math.pow(h / 100, 2);
				if (st.bmi < 10 || st.bmi > 70) {
					st.wBad = 'قد و وزن با هم جور نیستند و شاخص توده‌ی بدن حساب نمی‌شود؛ هر دو را دوباره بررسی کنید.';
					st.bmi = 0;
				}
			}
			return st;
		}
		function updBmi() {
			var st = hwState();
			// Keep the last number while the line fades out.
			if (st.bmi && bmiEl) bmiEl.textContent = faDigits(st.bmi.toFixed(1));
			if (bmiWrap) bmiWrap.classList.toggle('is-open', !!st.bmi);
			if (!st.hBad) unflagEl(hEl);
			if (!st.wBad) unflagEl(wEl);
		}
		function checkHW() {
			var st = hwState();
			if (st.hBad) flag(hEl, st.hBad);
			if (st.wBad) flag(wEl, st.wBad);
		}
		if (hEl) hEl.addEventListener('change', checkHW);
		if (wEl) wEl.addEventListener('change', checkHW);
		if (hEl) hEl.addEventListener('input', updBmi);
		if (wEl) wEl.addEventListener('input', updBmi);
		updBmi();

		/* «از چه زمانی؟» opens right under «بله». */
		var sinceFold = qs('[data-mhc-hx-since-wrap]', form);
		if (sinceFold) {
			qsa('input[name="hx_diagnosed"]', form).forEach(function (r) {
				r.addEventListener('change', function () {
					var yes = r.checked && r.value === '1';
					sinceFold.classList.toggle('is-open', yes);
					if (yes) sinceFold.removeAttribute('inert');
					else sinceFold.setAttribute('inert', '');
				});
			});
		}

		/* Medicine rows are all on the page (hidden ones disabled) so the panel dropdown works on each. */
		var meds = qs('[data-mhc-meds]', form);
		var addBtn = qs('[data-mhc-med-add]', form);
		function medFields(row) {
			return qsa('input, select', row);
		}
		var still = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
		function syncMeds() {
			if (!meds) return;
			if (addBtn) addBtn.hidden = !qs('[data-mhc-med-row][hidden]', meds);
		}
		/* Rows slide open / closed: height, gap below and opacity together. */
		function slideRow(row, opening, done) {
			if (still || !row.animate) {
				if (done) done();
				return;
			}
			var cs = window.getComputedStyle(row);
			var h = row.offsetHeight;
			var mb = cs.marginBottom;
			var frames = [
				{ height: '0px', marginBottom: '0px', opacity: 0, transform: 'translateY(-6px)' },
				{ height: h + 'px', marginBottom: mb, opacity: 1, transform: 'none' }
			];
			row.style.overflow = 'hidden';
			var anim = row.animate(opening ? frames : frames.slice().reverse(), { duration: 260, easing: 'cubic-bezier(0.2, 0.7, 0.3, 1)' });
			anim.onfinish = function () {
				row.style.overflow = '';
				if (done) done();
			};
		}
		if (addBtn && meds) {
			addBtn.addEventListener('click', function () {
				var row = qs('[data-mhc-med-row][hidden]', meds);
				if (!row) return;
				row.hidden = false;
				medFields(row).forEach(function (f) { f.disabled = false; });
				syncMeds();
				slideRow(row, true);
				var first = qs('input', row);
				if (first) first.focus({ preventScroll: true });
			});
		}
		if (meds) {
			meds.addEventListener('click', function (e) {
				var del = e.target.closest('[data-mhc-med-del]');
				if (!del) return;
				var row = del.closest('[data-mhc-med-row]');
				if (!row || row === qs('[data-mhc-med-row]', meds) || row.getAttribute('data-closing')) return;
				row.setAttribute('data-closing', '1');
				slideRow(row, false, function () {
					medFields(row).forEach(function (f) {
						f.value = '';
						f.disabled = true;
						if (f.tagName === 'SELECT') f.dispatchEvent(new Event('change', { bubbles: true }));
					});
					row.hidden = true;
					row.removeAttribute('data-closing');
					meds.appendChild(row);
					syncMeds();
				});
			});
		}

		/* Field-level feedback like the nursing order form: mark the field, say what is wrong under it. */
		function clearFlags() {
			qsa('.mns-field-block.is-invalid', form).forEach(function (el) { el.classList.remove('is-invalid'); });
			qsa('.mns-field-error', form).forEach(function (el) { el.remove(); });
		}
		function flag(el, msg) {
			if (!el) return;
			var host = el.closest('.mns-field-block') || el.parentElement;
			if (!host || host.classList.contains('is-invalid')) return;
			host.classList.add('is-invalid');
			var p = document.createElement('span');
			p.className = 'mns-field-error';
			p.setAttribute('role', 'alert');
			p.textContent = msg;
			host.appendChild(p);
		}
		function goTo(el) {
			var host = el.closest('.mns-field-block') || el;
			host.scrollIntoView({ behavior: 'smooth', block: 'center' });
			if (el.matches('input, textarea')) el.focus({ preventScroll: true });
		}
		form.addEventListener('input', unflag);
		form.addEventListener('change', unflag);
		function unflagEl(el) {
			var host = el && el.closest && el.closest('.mns-field-block.is-invalid');
			if (!host) return;
			host.classList.remove('is-invalid');
			var m = qs('.mns-field-error', host);
			if (m) m.remove();
		}
		function unflag(e) {
			if (e.target === hEl || e.target === wEl) return; // height/weight are judged together
			var host = e.target && e.target.closest && e.target.closest('.mns-field-block.is-invalid');
			if (!host) return;
			host.classList.remove('is-invalid');
			var m = qs('.mns-field-error', host);
			if (m) m.remove();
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
			clearFlags();
			var medList = [];
			var medRows = [];
			var firstBad = null;
			function bad(el, msg) {
				if (!firstBad) firstBad = el;
				flag(el, msg);
			}
			var hw = hwState();
			if (!(hEl && hEl.value.trim())) bad(hEl, 'قد را بنویسید.');
			else if (hw.hBad) bad(hEl, hw.hBad);
			if (!(wEl && wEl.value.trim())) bad(wEl, 'وزن را بنویسید.');
			else if (hw.wBad) bad(wEl, hw.wBad);
			var hxYes = !!(qs('input[name="hx_diagnosed"]:checked', form) && qs('input[name="hx_diagnosed"]:checked', form).value === '1');
			var sinceEl = qs('[name="hx_since"]', form);
			if (hxYes && sinceEl && !sinceEl.value) bad(sinceEl, 'مشخص کنید از چه زمانی فشار خون بالا دارید.');
			qsa('[data-mhc-med-row]:not([hidden])', form).forEach(function (row) {
				function f(n) { return qs('[name="' + n + '[]"]', row); }
				function v(n) { var el = f(n); return ((el && el.value) || '').trim(); }
				var name = v('med_name');
				var dose = v('med_dose');
				var freq = v('med_freq');
				var when = v('med_when');
				if (!name && !dose && !freq && !when) return;
				if (!name) bad(f('med_name'), 'نام دارو را بنویسید.');
				if (!dose) bad(f('med_dose'), 'مقدار دارو را بنویسید.');
				if (!freq) bad(f('med_freq'), 'دفعات مصرف در روز را انتخاب کنید.');
				if (!when) bad(f('med_when'), 'زمان مصرف را انتخاب کنید.');
				medList.push({ name: name, dose: dose, freq: freq, when: when });
				medRows.push(row);
			});
			if (firstBad) {
				goTo(firstBad);
				return;
			}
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
					var e = res.body && res.body.error;
					if (e && e.field) {
						var target = null;
						if (/^med_/.test(e.field) && typeof e.row === 'number' && medRows[e.row]) {
							target = qs('[name="' + e.field + '[]"]', medRows[e.row]);
						} else {
							target = qs('[name="' + e.field + '"]', form);
						}
						if (target) {
							flag(target, e.message || 'این فیلد را بررسی کنید.');
							goTo(target);
							return;
						}
					}
					if (e && e.message) {
						setErr(e.message);
						return;
					}
					setErr(res.nonJson
						? 'ثبت پرونده ممکن نشد: سرور پاسخ نامعتبر داد (کد ' + faDigits(String(res.status || '?')) + '). صفحه را تازه کنید و دوباره بزنید.'
						: 'ثبت پرونده ممکن نشد. دوباره تلاش کنید.');
				})
				.catch(function () {
					if (btn) {
						btn.classList.remove('is-loading');
						btn.disabled = false;
					}
					setErr('ثبت پرونده ممکن نشد: اتصال برقرار نشد. اینترنت را بررسی کنید و دوباره بزنید.');
				});
		});
	}

	function initSchedule() {
		var root = qs('[data-mhc-schedule]');
		if (!root) return;
		var ymd = root.getAttribute('data-mhc-start-ymd') || '';
		var hour = '';
		var base = root.getAttribute('data-mhc-rest-url') || '';
		var nonce = root.getAttribute('data-mhc-rest-nonce') || '';
		var cid = root.getAttribute('data-mhc-course-id') || '';
		var preview = qs('[data-mhc-schedule-preview]', root);
		var buildWrap = qs('[data-mhc-build-wrap]', root);
		var buildBtn = qs('[data-mhc-schedule-build]', root);
		var planWrap = qs('[data-mhc-plan-wrap]', root);
		var btn = qs('[data-mhc-schedule-submit]', root);
		var err = qs('[data-mhc-schedule-err]', root);
		var startErr = qs('[data-mhc-start-err]', root);
		var dayBtns = qsa('[data-mhc-day-chips] [data-ymd]', root);
		var hourBtns = qsa('[data-mhc-hour-chips] [data-hour]', root);
		var built = false;
		var seq = 0;

		function say(el, msg) {
			if (!el) return;
			el.hidden = !msg;
			el.textContent = msg || '';
		}
		function pick(list, el) {
			list.forEach(function (x) {
				var on = x === el;
				x.classList.toggle('is-on', on);
				x.setAttribute('aria-pressed', on ? 'true' : 'false');
			});
		}
		/* Today closes when the chosen wake-up hour has already passed; the choice then moves to the next open day. */
		function syncDays() {
			var current = null;
			dayBtns.forEach(function (d) {
				var past = (d.getAttribute('data-past') || '').split(',').filter(Boolean);
				var gone = d.getAttribute('data-closed') === '1' || (hour && past.indexOf(hour) > -1);
				d.disabled = !!gone;
				var note = qs('[data-mhc-day-note]', d);
				if (note) note.textContent = gone ? (d.getAttribute('data-closed') === '1' ? 'ساعت‌های امروز گذشته' : 'این ساعت امروز گذشته') : (d.getAttribute('data-date') || '');
				if (d.classList.contains('is-on') && !gone) current = d;
			});
			if (!current) {
				current = dayBtns.filter(function (d) { return !d.disabled; })[0] || null;
				pick(dayBtns, current);
				ymd = current ? current.getAttribute('data-ymd') : '';
			}
		}
		function closePlan() {
			say(err, '');
			say(startErr, '');
			seq++; /* a build still in flight is now stale */
			if (buildBtn) {
				buildBtn.classList.remove('is-loading');
				buildBtn.disabled = false;
			}
			if (!built) return;
			built = false;
			if (planWrap) {
				planWrap.classList.remove('is-open');
				planWrap.setAttribute('inert', '');
			}
			if (buildWrap) buildWrap.hidden = false;
		}
		function moment(t) {
			var h = parseInt(String(t).split(':')[0], 10);
			if (h >= 4 && h < 11) return 'صبح';
			if (h >= 11 && h < 15) return 'ظهر';
			if (h >= 15 && h < 19) return 'عصر';
			return 'شب';
		}
		function render(slots) {
			var names = ['اول', 'دوم', 'سوم', 'چهارم', 'پنجم'];
			var days = {};
			var order = [];
			slots.forEach(function (s) {
				if (!days[s.day]) {
					days[s.day] = { head: s.jlong || s.jday || '', items: [] };
					order.push(s.day);
				}
				days[s.day].items.push(s);
			});
			var html = '';
			order.forEach(function (d, i) {
				html += '<div class="bp-plan__day"><p class="bp-plan__head"><b>روز ' + (names[i] || faDigits(i + 1)) + '</b><span>' + days[d].head + '</span></p><ol class="bp-plan__slots">';
				days[d].items.forEach(function (s) {
					html += '<li><span>' + moment(s.time) + '</span><b>' + faDigits(s.time) + '</b></li>';
				});
				html += '</ol></div>';
			});
			preview.innerHTML = html;
		}

		hourBtns.forEach(function (b) {
			b.addEventListener('click', function () {
				pick(hourBtns, b);
				hour = b.getAttribute('data-hour') || '';
				syncDays();
				closePlan();
			});
		});
		dayBtns.forEach(function (b) {
			b.addEventListener('click', function () {
				if (b.disabled) return;
				pick(dayBtns, b);
				ymd = b.getAttribute('data-ymd') || '';
				closePlan();
			});
		});
		syncDays();

		if (buildBtn) {
			buildBtn.addEventListener('click', function () {
				say(err, '');
				if (!hour) {
					say(err, 'ساعت بیدار شدنتان را انتخاب کنید.');
					if (hourBtns[0]) hourBtns[0].focus();
					return;
				}
				if (!ymd) {
					say(err, 'روز شروع را انتخاب کنید.');
					return;
				}
				var my = ++seq;
				buildBtn.classList.add('is-loading');
				buildBtn.disabled = true;
				var url = base.replace(/\/?$/, '/') + 'courses/' + cid + '/schedule-preview?start_ymd=' + encodeURIComponent(ymd) + '&start_hour=' + encodeURIComponent(hour);
				fetch(url, { credentials: 'same-origin', headers: { 'X-WP-Nonce': nonce, Accept: 'application/json' } })
					.then(function (r) { return r.json(); })
					.then(function (body) {
						if (my !== seq) return;
						buildBtn.classList.remove('is-loading');
						buildBtn.disabled = false;
						var slots = (body && body.data && body.data.slots) || [];
						if (!slots.length) {
							say(err, (body && body.error && body.error.message) || 'ساخت برنامه ممکن نشد؛ دوباره امتحان کنید.');
							return;
						}
						render(slots);
						built = true;
						if (buildWrap) buildWrap.hidden = true;
						if (planWrap) {
							planWrap.removeAttribute('inert');
							planWrap.classList.add('is-open');
							setTimeout(function () {
								var r = planWrap.getBoundingClientRect();
								if (r.bottom > window.innerHeight) planWrap.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
							}, 320);
						}
					})
					.catch(function () {
						if (my !== seq) return;
						buildBtn.classList.remove('is-loading');
						buildBtn.disabled = false;
						say(err, 'ساخت برنامه ممکن نشد؛ دوباره امتحان کنید.');
					});
			});
		}

		if (btn) {
			btn.addEventListener('click', function () {
				say(startErr, '');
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
						say(startErr, (res.body && res.body.error && res.body.error.message) || 'شروع پایش ممکن نشد.');
					})
					.catch(function () {
						btn.classList.remove('is-loading');
						btn.disabled = false;
						say(startErr, 'شروع پایش ممکن نشد.');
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
		var err = qs('[data-mhc-rx-err]', root);
		var confirmBox = qs('[data-mhc-rx-confirm]', root);
		var dialog = qs('[data-mhc-rx-dialog]', root);
		/* Preview dialog closes with an animation: Esc, the red × and a click on the backdrop all go through here. */
		function closeDialog() {
			if (!dialog || !dialog.open || dialog.classList.contains('is-closing')) return;
			var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
			if (reduce) { dialog.close(); return; }
			dialog.classList.add('is-closing');
			var done = function () {
				dialog.classList.remove('is-closing');
				if (dialog.open) dialog.close();
			};
			setTimeout(done, 200);
		}
		if (dialog) {
			dialog.addEventListener('cancel', function (e) { e.preventDefault(); closeDialog(); });
			dialog.addEventListener('click', function (e) {
				if (e.target === dialog || e.target.closest('[data-mhc-rx-dialog-close]')) {
					e.preventDefault();
					closeDialog();
				}
			});
		}
		var previewBody = qs('[data-mhc-rx-preview-body]', root);

		var addBtn = qs('[data-mhc-rx-add]', root);
		function live() {
			return qsa('[data-mhc-rx-drug]', drugs).filter(function (c) { return !c.hidden; });
		}
		function renumber() {
			if (addBtn) addBtn.hidden = !qs('[data-mhc-rx-drug][hidden]', drugs);
			live().forEach(function (card, i) {
				var t = qs('[data-mhc-rx-title]', card) || qs('b', card);
				if (t) t.textContent = 'داروی ' + faDigits(i + 1);
			});
		}

		function collectItems() {
			var items = [];
			live().forEach(function (card) {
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
				if (!card || card.getAttribute('data-closing')) return;
				card.setAttribute('data-closing', '1');
				slideBlock(card, false, function () {
					qsa('input, select', card).forEach(function (f) {
						if (f.tagName === 'SELECT') {
							f.selectedIndex = 0;
							f.disabled = true;
							f.dispatchEvent(new Event('change', { bubbles: true }));
						} else {
							f.value = '';
							f.disabled = true;
						}
					});
					card.hidden = true;
					card.removeAttribute('data-closing');
					drugs.appendChild(card);
					renumber();
				});
				return;
			}
			if (e.target.closest('[data-mhc-rx-add]') && drugs) {
				var next = qs('[data-mhc-rx-drug][hidden]', drugs);
				if (!next) return;
				next.hidden = false;
				qsa('input, select', next).forEach(function (f) { f.disabled = false; });
				renumber();
				slideBlock(next, true);
				var first = qs('input', next);
				if (first) first.focus({ preventScroll: true });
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

	/* Test tool: course back to its first step (two clicks). */
	/* Test tool: fill the open round's empty slots with random readings, then reload to see the charts. */
	function initTestFill() {
		var box = qs('[data-mhc-test-reset-box]');
		var btn = box ? qs('[data-mhc-test-fill]', box) : null;
		if (!btn) return;
		var err = qs('[data-mhc-test-reset-err]', box);
		btn.addEventListener('click', function () {
			btn.disabled = true;
			btn.classList.add('is-loading');
			if (err) err.hidden = true;
			fetch((box.getAttribute('data-mhc-rest-url') || '') + 'courses/' + box.getAttribute('data-mhc-course-id') + '/test-fill', {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': box.getAttribute('data-mhc-rest-nonce') || '' },
				body: '{}'
			})
				.then(function (r) { return r.json().catch(function () { return null; }); })
				.then(function (body) {
					if (body && body.ok) {
						window.location.reload();
						return;
					}
					btn.disabled = false;
					btn.classList.remove('is-loading');
					if (err) {
						err.hidden = false;
						err.textContent = (body && body.error && body.error.message) || 'پر کردن ممکن نشد.';
					}
				})
				.catch(function () {
					btn.disabled = false;
					btn.classList.remove('is-loading');
					if (err) {
						err.hidden = false;
						err.textContent = 'پر کردن ممکن نشد.';
					}
				});
		});
	}

	function initTestReset() {
		var box = qs('[data-mhc-test-reset-box]');
		if (!box) return;
		var btn = qs('[data-mhc-test-reset]', box);
		var err = qs('[data-mhc-test-reset-err]', box);
		var label = btn ? qs('span', btn) : null;
		var first = label ? label.textContent : '';
		var armed = false;
		var timer = null;
		if (!btn) return;
		btn.addEventListener('click', function () {
			if (!armed) {
				armed = true;
				btn.classList.add('is-armed');
				if (label) label.textContent = btn.getAttribute('data-mhc-confirm-label') || first;
				timer = window.setTimeout(function () {
					armed = false;
					btn.classList.remove('is-armed');
					if (label) label.textContent = first;
				}, 4000);
				return;
			}
			window.clearTimeout(timer);
			btn.disabled = true;
			if (err) err.hidden = true;
			fetch((box.getAttribute('data-mhc-rest-url') || '') + 'courses/' + box.getAttribute('data-mhc-course-id') + '/test-reset', {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': box.getAttribute('data-mhc-rest-nonce') || '' },
				body: '{}'
			})
				.then(function (r) { return r.json().catch(function () { return null; }); })
				.then(function (body) {
					var data = body && (body.data || body);
					if (body && body.ok && data && data.redirect) {
						window.location.href = data.redirect;
						return;
					}
					btn.disabled = false;
					armed = false;
					btn.classList.remove('is-armed');
					if (label) label.textContent = first;
					if (err) {
						err.hidden = false;
						err.textContent = (body && (body.message || (body.error && body.error.message))) || 'بازنشانی انجام نشد.';
					}
				})
				.catch(function () {
					btn.disabled = false;
					if (err) { err.hidden = false; err.textContent = 'بازنشانی انجام نشد.'; }
				});
		});
	}

	/* Doctor › my patients: live search + tabs + pager refresh in place (same flow as the nursing lists). */
	function initPatientsList() {
		var root = document.querySelector('[data-mhc-patients]');
		if (!root || !window.fetch || !window.DOMParser) return;
		var form = root.querySelector('[data-mhc-patients-form]');
		var input = root.querySelector('[data-mhc-patients-q]');
		var timer = null;
		var controller = null;
		var lastQ = input ? input.value.trim() : '';

		function regions() { return root.querySelectorAll('[data-mhc-swap]'); }

		function load(url, push) {
			if (controller) controller.abort();
			controller = window.AbortController ? new AbortController() : null;
			Array.prototype.forEach.call(regions(), function (r) { r.classList.add('is-loading'); r.setAttribute('aria-busy', 'true'); });
			fetch(url, { credentials: 'same-origin', signal: controller ? controller.signal : undefined })
				.then(function (res) {
					if (!res.ok) throw new Error('load');
					return res.text();
				})
				.then(function (html) {
					var doc = new DOMParser().parseFromString(html, 'text/html');
					if (!doc.querySelector('[data-mhc-patients]')) throw new Error('load');
					Array.prototype.forEach.call(regions(), function (region) {
						var next = doc.querySelector('[data-mhc-patients] [data-mhc-swap="' + region.getAttribute('data-mhc-swap') + '"]');
						if (next) region.innerHTML = next.innerHTML;
					});
					var params = new URL(url, window.location.href).searchParams;
					var hidden = root.querySelector('[data-mhc-patients-filter]');
					if (hidden) hidden.value = params.get('mhc_filter') || 'all';
					if (push) window.history.pushState({ mhcPatients: true }, '', url);
					var list = root.querySelector('[data-mhc-swap="list"]');
					if (list && list.getBoundingClientRect().top < 0) list.scrollIntoView({ behavior: 'smooth', block: 'start' });
				})
				.catch(function (err) {
					if (err && err.name === 'AbortError') return;
					window.location.href = url;
				})
				.then(function () {
					Array.prototype.forEach.call(regions(), function (r) { r.classList.remove('is-loading'); r.setAttribute('aria-busy', 'false'); });
				});
		}

		function searchUrl() {
			var url = new URL(window.location.href);
			var q = input ? input.value.trim() : '';
			if (q) url.searchParams.set('mhc_q', q);
			else url.searchParams.delete('mhc_q');
			url.searchParams.delete('mhc_p');
			return url.href;
		}

		function runSearch() {
			var q = input ? input.value.trim() : '';
			if (q === lastQ) return;
			lastQ = q;
			load(searchUrl(), true);
		}

		if (input) {
			input.addEventListener('input', function () {
				clearTimeout(timer);
				timer = setTimeout(runSearch, 350);
			});
		}
		if (form) {
			form.addEventListener('submit', function (e) {
				e.preventDefault();
				clearTimeout(timer);
				lastQ = null;
				runSearch();
			});
		}

		root.addEventListener('click', function (e) {
			var a = e.target.closest('[data-mhc-patients-nav], .arp-refs-pager a');
			if (!a || !a.href || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
			e.preventDefault();
			load(a.href, true);
		});

		window.addEventListener('popstate', function () {
			var q = new URL(window.location.href).searchParams.get('mhc_q') || '';
			if (input) input.value = q;
			lastQ = q;
			load(window.location.href, false);
		});
	}

	/* Test tool on the rx page: reveal 4 drug cards and fill them with sample blood-pressure drugs. */
	function initRxTestFill() {
		var root = document.querySelector('[data-mhc-rx-form]');
		var btn = root && root.querySelector('[data-mhc-rx-test-fill]');
		if (!btn) return;
		var sample = [
			{ name_en: 'Amlodipine', name_fa: 'آملودیپین', dose: '5 mg', route: 'oral', freq: '1d', time: 'morning', duration: '۳ ماه · ۹۰ عدد', note: '' },
			{ name_en: 'Losartan', name_fa: 'لوزارتان', dose: '50 mg', route: 'oral', freq: '2d', time: 'with_meal', duration: '۳ ماه · ۱۸۰ عدد', note: 'صبح و شب' },
			{ name_en: 'Hydrochlorothiazide', name_fa: 'هیدروکلروتیازید', dose: '12.5 mg', route: 'oral', freq: '1d', time: 'morning', duration: '۱ ماه · ۳۰ عدد', note: 'با آب کافی' },
			{ name_en: 'Atorvastatin', name_fa: 'آتورواستاتین', dose: '20 mg', route: 'oral', freq: '1d', time: 'bedtime', duration: '۳ ماه · ۹۰ عدد', note: '' }
		];
		btn.addEventListener('click', function () {
			var drugs = root.querySelector('[data-mhc-rx-drugs]');
			var add = root.querySelector('[data-mhc-rx-add]');
			var live = function () {
				return Array.prototype.filter.call(drugs.querySelectorAll('[data-mhc-rx-drug]'), function (c) { return !c.hidden; });
			};
			for (var guard = 0; live().length < sample.length && add && !add.hidden && guard < 10; guard++) add.click();
			live().slice(0, sample.length).forEach(function (card, i) {
				var d = sample[i];
				Object.keys(d).forEach(function (f) {
					var el = card.querySelector('[data-f="' + f + '"]');
					if (!el) return;
					el.value = d[f];
					el.dispatchEvent(new Event(el.tagName === 'SELECT' ? 'change' : 'input', { bubbles: true }));
				});
			});
			var track = root.querySelector('[data-mhc-rx-tracking]');
			if (track && !track.value) track.value = 'TEST-' + String(Date.now()).slice(-8);
			var msg = root.querySelector('[data-mhc-rx-msg]');
			if (msg && !msg.value) msg.value = 'داروها را از فردا صبح شروع کنید و بعد از ۵ روز دوباره فشارتان را ثبت کنید.';
			btn.blur();
			var first = live()[0];
			if (first) first.scrollIntoView({ behavior: 'smooth', block: 'start' });
		});
	}

	/* Doctor profile photo: uploads at once, then waits for the admin (same flow as the nurse profile). */
	function initDoctorPhoto() {
		var box = document.querySelector('[data-mhc-pf-avatar]');
		if (!box) return;
		var img = box.querySelector('img');
		var input = box.querySelector('input[type="file"]');
		var removeBtn = box.querySelector('[data-mhc-pf-avatar-remove]');
		var badge = box.querySelector('[data-mhc-pf-photo-badge]');
		var side = box.parentNode;
		var msgEl = side.querySelector('[data-mhc-pf-photo-msg]');
		var pendingNote = side.querySelector('[data-mhc-pf-photo-pending]');
		var rejectedNote = side.querySelector('[data-mhc-pf-photo-rejected]');
		var busy = false;
		var blobUrl = '';
		function msg(kind, text) {
			if (!msgEl) return;
			msgEl.textContent = text;
			msgEl.classList.toggle('is-error', kind === 'error');
			msgEl.hidden = !text;
		}
		function state(d) {
			var waiting = !!(d && d.photo_pending);
			if (pendingNote) pendingNote.hidden = !waiting;
			if (badge) badge.hidden = !waiting;
			if (rejectedNote) rejectedNote.hidden = true;
			if (!waiting && d && d.avatar_url) {
				img.src = d.avatar_url;
				if (removeBtn) removeBtn.hidden = !d.photo_live;
			}
		}
		function send(fd) {
			if (busy) return Promise.reject('');
			busy = true;
			msg('', '');
			box.classList.add('is-busy');
			box.setAttribute('aria-busy', 'true');
			if (removeBtn) removeBtn.disabled = true;
			fd.append('action', 'mhc_doctor_photo');
			fd.append('nonce', box.getAttribute('data-nonce') || '');
			var done = function () {
				busy = false;
				box.classList.remove('is-busy');
				box.removeAttribute('aria-busy');
				if (removeBtn) removeBtn.disabled = false;
			};
			return fetch(box.getAttribute('data-url'), { method: 'POST', credentials: 'same-origin', body: fd })
				.then(function (r) { return r.json(); })
				.then(function (res) {
					done();
					if (!res || !res.success) throw (res && res.data && res.data.message) || '';
					return res.data;
				}, function () {
					done();
					throw 'اتصال برقرار نشد؛ دوباره تلاش کنید.';
				});
		}
		if (input) {
			input.addEventListener('change', function () {
				var file = input.files && input.files[0];
				if (!file) return;
				if (['image/jpeg', 'image/png', 'image/webp', 'image/gif'].indexOf(file.type) === -1) {
					msg('error', 'فقط فایل تصویری (JPG، PNG، WEBP، GIF) مجاز است.');
					input.value = '';
					return;
				}
				if (file.size > 5 * 1024 * 1024) {
					msg('error', 'حجم تصویر نباید بیشتر از ۵ مگابایت باشد.');
					input.value = '';
					return;
				}
				if (busy) {
					input.value = '';
					return;
				}
				var before = img.src;
				var removeWas = removeBtn ? removeBtn.hidden : true;
				if (blobUrl) URL.revokeObjectURL(blobUrl);
				blobUrl = URL.createObjectURL(file);
				img.src = blobUrl;
				var fd = new FormData();
				fd.append('op', 'upload');
				fd.append('photo', file);
				input.value = '';
				send(fd).then(function (d) {
					state(d);
					if (removeBtn) removeBtn.hidden = false;
				}, function (m) {
					img.src = before;
					if (removeBtn) removeBtn.hidden = removeWas;
					msg('error', m || 'تصویر ذخیره نشد؛ دوباره تلاش کنید.');
				});
			});
		}
		if (removeBtn) {
			removeBtn.addEventListener('click', function () {
				if (busy) return;
				var waiting = pendingNote && !pendingNote.hidden;
				if (!window.confirm(waiting ? 'تصویر جدید (در انتظار تأیید) حذف شود؟' : 'تصویر پروفایل حذف شود؟')) return;
				var fd = new FormData();
				fd.append('op', 'remove');
				send(fd).then(function (d) {
					if (blobUrl) URL.revokeObjectURL(blobUrl);
					blobUrl = '';
					state(d);
					msg('ok', waiting ? 'تصویر جدید حذف شد.' : 'تصویر پروفایل حذف شد.');
				}, function (m) {
					msg('error', m || 'حذف نشد؛ دوباره تلاش کنید.');
				});
			});
		}
	}

	initTestReset();
	initTestFill();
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
	initPatientsList();
	initRxTestFill();
	initDoctorPhoto();
})();
