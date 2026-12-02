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
})();
