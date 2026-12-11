(function () {
	'use strict';

	window.MNS = window.MNS || {};

	function qs(sel, root) {
		return (root || document).querySelector(sel);
	}

	function qsa(sel, root) {
		return Array.prototype.slice.call((root || document).querySelectorAll(sel));
	}

	/** Round spinner on AJAX buttons (matches order-wizard Continue). */
	function setBtnLoading(btn, on) {
		if (!btn) return;
		btn.classList.toggle('is-loading', !!on);
		btn.setAttribute('aria-busy', on ? 'true' : 'false');
		if (on) {
			btn.disabled = true;
		} else if (btn.hasAttribute('data-mns-keep-disabled')) {
			btn.disabled = true;
		} else {
			btn.disabled = false;
		}
	}
	window.MNS.setBtnLoading = setBtnLoading;

	/**
	 * WordPress core `?_envelope=1` wraps as {body,status,headers}.
	 * MNS also uses `_envelope=1` to force HTTP 200 with {ok,data|error}.
	 * Unwrap WP shell when present so callers can read body.ok.
	 */
	function unwrapMns(body) {
		if (body && typeof body === 'object' && body.body && typeof body.body === 'object' && ('ok' in body.body || 'error' in body.body || 'data' in body.body)) {
			return body.body;
		}
		return body;
	}

	function toFaDigits(value) {
		return String(value).replace(/\d/g, function (d) {
			return '۰۱۲۳۴۵۶۷۸۹'[d];
		});
	}

	var MNS_SLOT_SVG_OPEN =
		'<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" focusable="false">';
	var MNS_SLOT_SKY =
		'<path d="M3 19h18" /><path d="M4 19a8 8 0 0 1 16 0" stroke-dasharray="1.2 2.6" opacity=".55" />';
	function mnsSlotSunAt(x, y) {
		return '<circle cx="' + x + '" cy="' + y + '" r="2.6" fill="currentColor" />';
	}
	var MNS_SLOT_ICONS = {
		'0-4':
			'<path d="M19 14.6A7.4 7.4 0 1 1 9.4 5a5.9 5.9 0 0 0 9.6 9.6z" fill="currentColor" /><path d="M18 3v2.6M16.7 4.3h2.6M21 8v1.8M20.1 8.9h1.8" />',
		'4-8': MNS_SLOT_SKY + mnsSlotSunAt(4.6, 15.6),
		'8-12': MNS_SLOT_SKY + mnsSlotSunAt(8.1, 10.8),
		'12-16': MNS_SLOT_SKY + mnsSlotSunAt(15.9, 10.8),
		'16-20': MNS_SLOT_SKY + mnsSlotSunAt(19.4, 15.6),
		'20-24':
			'<path d="M20 14.2A8 8 0 1 1 9.8 4a6.4 6.4 0 0 0 10.2 10.2z" fill="currentColor" /><path d="M18.5 4v3M17 5.5h3" />'
	};
	function mnsSlotIconHtml(id) {
		return MNS_SLOT_SVG_OPEN + (MNS_SLOT_ICONS[id] || MNS_SLOT_SKY) + '</svg>';
	}
	function mnsSlotOptionLabel(id) {
		var parts = String(id || '').split('-');
		var a = parseInt(parts[0], 10);
		var b = parseInt(parts[1], 10);
		if (isNaN(a) || isNaN(b)) return String(id || '');
		return 'ساعت ' + toFaDigits(a + ':00') + ' تا ' + toFaDigits(b + ':00');
	}
	function mnsDistrictActBtn(label, iconHtml) {
		var btn = document.createElement('button');
		btn.type = 'button';
		btn.className = 'mns-nvl__dact-btn';
		if (iconHtml) {
			var ic = document.createElement('span');
			ic.className = 'mns-nvl__dact-ico';
			ic.setAttribute('aria-hidden', 'true');
			ic.innerHTML = iconHtml;
			btn.appendChild(ic);
		}
		btn.appendChild(document.createTextNode(label));
		return btn;
	}

	function initDrawer() {
		var sidebar = qs('[data-mns-sidebar]');
		var expand = qs('[data-mns-sidebar-expand]');
		var closeBtn = qs('[data-mns-sidebar-close]');
		if (!sidebar || !expand) return;

		/*
		 * Expand + backdrop always live on body.
		 * On mobile, also move the sidebar to body so it is not trapped under the
		 * Elementor sticky header stacking context (header was covering the drawer).
		 * Desktop keeps the sidebar inside `.mns-dash` for the 306px grid column.
		 */
		var sidebarHome = sidebar.parentElement;
		var sidebarHomeNext = sidebar.nextSibling;

		function placeSidebarForViewport(isMobile) {
			if (isMobile) {
				if (sidebar.parentElement !== document.body) {
					document.body.appendChild(sidebar);
				}
				return;
			}
			if (!sidebarHome || sidebar.parentElement === sidebarHome) return;
			if (sidebarHomeNext && sidebarHomeNext.parentNode === sidebarHome) {
				sidebarHome.insertBefore(sidebar, sidebarHomeNext);
			} else {
				sidebarHome.appendChild(sidebar);
			}
		}

		if (expand.parentElement !== document.body) {
			document.body.appendChild(expand);
		}

		var backdrop = qs('[data-mns-sidebar-backdrop]');
		if (!backdrop) {
			backdrop = document.createElement('div');
			backdrop.className = 'mns-dash__backdrop';
			backdrop.setAttribute('data-mns-sidebar-backdrop', '');
			backdrop.setAttribute('aria-hidden', 'true');
			document.body.appendChild(backdrop);
		} else if (backdrop.parentElement !== document.body) {
			document.body.appendChild(backdrop);
		}
		backdrop.hidden = false;

		var root = document.documentElement;

		function isOpen() {
			return sidebar.classList.contains('mobile-expanded');
		}

		/* the page is held still by initOverlayGuard(); the scrollbar stays, so nothing jumps sideways */
		function lockScroll(lock) {
			root.classList.toggle('mns-drawer-open', !!lock);
		}

		function openSidebar() {
			if (isOpen()) return;
			sidebar.classList.add('mobile-expanded');
			backdrop.classList.add('is-visible');
			lockScroll(true);
			expand.setAttribute('aria-expanded', 'true');
			if (closeBtn) closeBtn.focus({ preventScroll: true });
		}

		function closeSidebar() {
			if (!isOpen()) return;
			sidebar.classList.remove('mobile-expanded');
			backdrop.classList.remove('is-visible');
			lockScroll(false);
			expand.setAttribute('aria-expanded', 'false');
			if (sidebar.contains(document.activeElement)) {
				expand.focus({ preventScroll: true });
			}
		}

		expand.removeAttribute('hidden');
		expand.setAttribute('aria-expanded', 'false');
		expand.addEventListener('click', openSidebar);
		backdrop.addEventListener('click', closeSidebar);
		if (closeBtn) {
			closeBtn.addEventListener('click', closeSidebar);
		}
		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape') closeSidebar();
		});
		if (window.matchMedia) {
			var mobile = window.matchMedia('(max-width: 767px)');
			placeSidebarForViewport(mobile.matches);
			var onChange = function (e) {
				placeSidebarForViewport(e.matches);
				if (!e.matches) closeSidebar();
			};
			if (mobile.addEventListener) {
				mobile.addEventListener('change', onChange);
			} else if (mobile.addListener) {
				mobile.addListener(onChange);
			}
		}
	}

	function normalizeIranMobile(value) {
		var digits = String(value || '')
			.replace(/[۰-۹]/g, function (d) {
				return '۰۱۲۳۴۵۶۷۸۹'.indexOf(d);
			})
			.replace(/[٠-٩]/g, function (d) {
				return '٠١٢٣٤٥٦٧٨٩'.indexOf(d);
			})
			.replace(/\D/g, '');
		if (digits.indexOf('0098') === 0) digits = '0' + digits.slice(4);
		else if (digits.indexOf('98') === 0) digits = '0' + digits.slice(2);
		else if (digits.length && digits.charAt(0) !== '0') digits = '0' + digits;
		return digits.slice(0, 11);
	}

	function initIranMobile() {
		qsa('input[data-mns-iran-mobile]').forEach(function (input) {
			input.setAttribute('maxlength', '20');
			input.setAttribute('dir', 'ltr');
			input.setAttribute('inputmode', 'tel');
			var initial = normalizeIranMobile(input.value);
			if (input.value !== initial) input.value = initial;
			input.addEventListener('input', function () {
				var next = normalizeIranMobile(input.value);
				if (input.value !== next) input.value = next;
			});
		});
	}

	/*
	 * Dropdowns of both panels (select[data-mns-select]). Markup and the single stylesheet: assets/css/dropdown.css.
	 */
	var DD = '.arp-field-block__control--select';

	function closeAllSelects(except) {
		qsa(DD + ' > .arp-select__menu.is-open').forEach(function (menu) {
			if (except && menu === except) return;
			menu.classList.remove('is-open');
			var wrap = menu.parentElement;
			wrap.classList.remove('is-open');
			var trigger = wrap.querySelector('.arp-select__trigger');
			if (trigger) trigger.setAttribute('aria-expanded', 'false');
		});
	}

	/* Persian-friendly matching: Arabic ی/ک, half-spaces, diacritics and digits do not matter. */
	function normalizeSearch(text) {
		return String(text || '')
			.replace(/[\u064A\u0649]/g, '\u06CC')
			.replace(/\u0643/g, '\u06A9')
			.replace(/[\u06F0-\u06F9]/g, function (d) { return String(d.charCodeAt(0) - 0x06F0); })
			.replace(/[\u200C\u200E\u200F\u064B-\u0652\s]+/g, '')
			.toLowerCase();
	}

	function initCustomSelects() {
		qsa('select[data-mns-select]').forEach(function (native) {
			if (native.getAttribute('data-mns-enhanced')) return;
			var control = native.closest(DD);
			if (!control) return;
			native.setAttribute('data-mns-enhanced', '1');

			var shell = document.createElement('div');
			shell.className = 'arp-select';
			var trigger = document.createElement('button');
			trigger.type = 'button';
			trigger.className = 'arp-select__trigger';
			trigger.setAttribute('aria-haspopup', 'listbox');
			trigger.setAttribute('aria-expanded', 'false');
			var menu = document.createElement('ul');
			menu.className = 'arp-select__menu';
			menu.setAttribute('role', 'listbox');
			var searchInput = null;
			var emptyItem = null;

			var slotIcons = native.hasAttribute('data-mns-slot-icons');
			var leadIco = control.querySelector('.arp-field-block__icon');
			var leadIcoDefault = leadIco ? leadIco.innerHTML : '';

			function syncLabel() {
				var selected = native.options[native.selectedIndex];
				var text = selected ? selected.textContent.trim() : '';
				trigger.textContent = text || 'انتخاب کنید';
				trigger.classList.toggle('is-placeholder', !native.value);
				trigger.disabled = native.disabled;
				control.classList.toggle('is-disabled', native.disabled);
				control.classList.toggle('is-filled', !!native.value);
				if (slotIcons && leadIco) {
					leadIco.innerHTML = native.value ? mnsSlotIconHtml(native.value) : leadIcoDefault;
				}
				if (native.disabled && menu.classList.contains('is-open')) closeAllSelects();
			}

			function visibleOptions() {
				return qsa('.arp-select__option', menu).filter(function (li) {
					return !li.hidden && !li.classList.contains('is-disabled');
				});
			}

			function setActive(li) {
				qsa('.arp-select__option.is-active', menu).forEach(function (el) { el.classList.remove('is-active'); });
				if (!li) return;
				li.classList.add('is-active');
				li.scrollIntoView({ block: 'nearest' });
			}

			function moveActive(step) {
				var items = visibleOptions();
				if (!items.length) return;
				var current = items.indexOf(menu.querySelector('.arp-select__option.is-active'));
				if (current < 0) current = items.indexOf(menu.querySelector('.arp-select__option.is-selected'));
				var next = current < 0 ? (step > 0 ? 0 : items.length - 1) : (current + step + items.length) % items.length;
				setActive(items[next]);
			}

			function filterOptions() {
				var query = normalizeSearch(searchInput.value);
				var matches = 0;
				qsa('.arp-select__option', menu).forEach(function (li) {
					var isPlaceholder = li.dataset.value === '';
					var show = !query || (!isPlaceholder && normalizeSearch(li.textContent).indexOf(query) !== -1);
					li.hidden = !show;
					if (show && !isPlaceholder) matches++;
				});
				emptyItem.hidden = matches > 0;
				setActive(query ? visibleOptions()[0] : null);
			}

			function buildSearch() {
				var item = document.createElement('li');
				item.className = 'arp-select__search';
				item.setAttribute('role', 'presentation');
				searchInput = document.createElement('input');
				searchInput.type = 'search';
				searchInput.className = 'arp-select__search-input';
				searchInput.placeholder = 'جستجو…';
				searchInput.autocomplete = 'off';
				searchInput.setAttribute('aria-label', 'جستجو در گزینه‌ها');
				searchInput.addEventListener('input', function (e) {
					e.stopPropagation(); /* typing here is not a change of the form */
					filterOptions();
				});
				searchInput.addEventListener('change', function (e) { e.stopPropagation(); });
				searchInput.addEventListener('keydown', onKey);
				item.appendChild(searchInput);
				menu.appendChild(item);
			}

			function buildOptions() {
				menu.innerHTML = '';
				searchInput = null;
				emptyItem = null;
				/* a long list (cities, provinces) gets a search box on top */
				if (!native.hasAttribute('data-mns-select-nosearch') && (native.hasAttribute('data-mns-select-search') || native.options.length > 14)) buildSearch();
				Array.prototype.forEach.call(native.options, function (opt, index) {
					var li = document.createElement('li');
					li.className = 'arp-select__option';
					li.setAttribute('role', 'option');
					li.dataset.value = opt.value;
					if (slotIcons && opt.value) {
						var ic = document.createElement('span');
						ic.className = 'arp-select__option-ico mns-nvl__slic';
						ic.setAttribute('aria-hidden', 'true');
						ic.innerHTML = mnsSlotIconHtml(opt.value);
						var txt = document.createElement('span');
						txt.textContent = opt.textContent.trim();
						li.appendChild(ic);
						li.appendChild(txt);
					} else {
						li.textContent = opt.textContent.trim();
					}
					if (opt.disabled) li.classList.add('is-disabled');
					if (opt.selected) {
						li.classList.add('is-selected');
						li.setAttribute('aria-selected', 'true');
					}
					li.addEventListener('click', function () {
						if (opt.disabled) return;
						var changed = native.selectedIndex !== index;
						native.selectedIndex = index;
						closeAllSelects();
						if (changed) native.dispatchEvent(new Event('change', { bubbles: true }));
						syncLabel();
					});
					menu.appendChild(li);
				});
				if (searchInput) {
					emptyItem = document.createElement('li');
					emptyItem.className = 'arp-select__empty';
					emptyItem.setAttribute('role', 'presentation');
					emptyItem.textContent = 'موردی یافت نشد';
					emptyItem.hidden = true;
					menu.appendChild(emptyItem);
				}
			}

			function open() {
				if (native.disabled) return;
				closeAllSelects(menu);
				buildOptions();
				menu.classList.add('is-open');
				control.classList.add('is-open');
				trigger.setAttribute('aria-expanded', 'true');
				menu.scrollTop = 0;
				if (searchInput) {
					searchInput.focus({ preventScroll: true });
				} else {
					var selected = menu.querySelector('.arp-select__option.is-selected');
					if (selected) menu.scrollTop = Math.max(0, selected.offsetTop - 60);
				}
			}

			function onKey(e) {
				var isOpen = menu.classList.contains('is-open');
				if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
					e.preventDefault();
					if (!isOpen) open();
					else moveActive(e.key === 'ArrowDown' ? 1 : -1);
				} else if (e.key === 'Enter' && isOpen) {
					e.preventDefault();
					var active = menu.querySelector('.arp-select__option.is-active') || (searchInput && visibleOptions()[0]);
					if (active) active.click();
					else closeAllSelects();
					trigger.focus({ preventScroll: true });
				} else if (e.key === 'Escape' && isOpen) {
					e.preventDefault();
					e.stopPropagation();
					closeAllSelects();
					trigger.focus({ preventScroll: true });
				} else if (e.key === 'Tab') {
					closeAllSelects();
				}
			}

			trigger.addEventListener('keydown', onKey);
			/* One handler for the whole box. The box usually sits inside a <label>, so the default click is cancelled
			   or the browser would forward it to the native control. */
			control.addEventListener('click', function (e) {
				e.preventDefault();
				e.stopPropagation();
				if (menu.contains(e.target)) return;
				if (menu.classList.contains('is-open')) closeAllSelects();
				else open();
			});
			native.addEventListener('change', function () {
				syncLabel();
				if (native.hasAttribute('data-mns-autosubmit') && native.form) {
					if (native.form.requestSubmit) native.form.requestSubmit();
					else native.form.submit();
				}
			});
			/* Other code may enable/disable the select or replace its options without firing «change». */
			if (window.MutationObserver) {
				new MutationObserver(syncLabel).observe(native, { attributes: true, attributeFilter: ['disabled'], childList: true, subtree: true });
			}
			if (native.form) {
				native.form.addEventListener('reset', function () { window.setTimeout(syncLabel, 0); });
			}

			shell.appendChild(trigger);
			native.insertAdjacentElement('afterend', shell);
			control.appendChild(menu);
			syncLabel();
		});

		document.addEventListener('click', function (e) {
			if (!e.target.closest(DD)) closeAllSelects();
		});
		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape') closeAllSelects();
		});
	}

	function initMockForms() {
		qsa('form[data-mns-mock]').forEach(function (form) {
			if (form.hasAttribute('data-mns-order-form')) return;
			form.addEventListener('submit', function (e) {
				e.preventDefault();
				var notice = form.querySelector('[data-mns-notice]') || qs('.mns-form-notice', form.parentElement);
				form.classList.add('is-busy');
				form.setAttribute('aria-busy', 'true');
				var btn = form.querySelector('[type="submit"].mns-submit-btn, [type="submit"].arp-submit-btn, [type="submit"].mns-obtn, button[type="submit"]');
				if (!btn) btn = form.querySelector('[type="submit"]');
				setBtnLoading(btn, true);
				window.setTimeout(function () {
					form.classList.remove('is-busy');
					form.setAttribute('aria-busy', 'false');
					setBtnLoading(btn, false);
					var mode = form.getAttribute('data-mns-mock') || 'ok';
					var msg =
						mode === 'no-nurse'
							? 'برای این زمان و منطقه پرستاری در دسترس نیست. زمان دیگری انتخاب کنید یا با پشتیبانی تماس بگیرید.'
							: form.getAttribute('data-mns-success') || 'با موفقیت ثبت شد.';
					if (notice) {
						notice.hidden = false;
						notice.className =
							'mns-notice mns-form-notice' + (mode === 'no-nurse' || mode === 'error' ? ' mns-notice--error' : '');
						notice.setAttribute('role', mode === 'no-nurse' || mode === 'error' ? 'alert' : 'status');
						notice.textContent = msg;
						notice.focus({ preventScroll: true });
					}
				}, 700);
			});
		});
	}

	function initSwitches() {
		qsa('[data-mns-switch]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				var on = !btn.classList.contains('is-on');
				btn.classList.toggle('is-on', on);
				btn.setAttribute('aria-pressed', on ? 'true' : 'false');
			});
		});
	}

	function initAvailabilityCalendar() {
		var root = qs('[data-mns-availability-calendar]');
		if (!root) return;
		var titleEl = qs('[data-mns-cal-title]', root);
		var grid = qs('[data-mns-cal-grid]', root);
		var detail = qs('[data-mns-cal-detail]');
		var monthOffset = 0;
		var selected = null;
		var blocked = {};
		try {
			blocked = JSON.parse(root.getAttribute('data-blocked') || '{}') || {};
		} catch (e) {
			blocked = {};
		}

		var jMonths = ['فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'];

		function render() {
			// Approximate Jalali display using Gregorian calendar grid for static UI demo.
			var now = new Date();
			var base = new Date(now.getFullYear(), now.getMonth() + monthOffset, 1);
			var year = base.getFullYear();
			var month = base.getMonth();
			var labelMonth = ((month + 9) % 12); // visual shift toward common Jalali season labels for demo
			if (titleEl) titleEl.textContent = jMonths[labelMonth] + ' / ' + toFaDigits(String(1400 + (year - 2021)));
			var firstDow = (base.getDay() + 1) % 7; // Saturday-start-ish for IR
			var daysInMonth = new Date(year, month + 1, 0).getDate();
			grid.innerHTML = '';
			var i;
			for (i = 0; i < firstDow; i++) {
				var empty = document.createElement('button');
				empty.type = 'button';
				empty.className = 'mns-availability-calendar__day is-empty';
				empty.tabIndex = -1;
				grid.appendChild(empty);
			}
			for (i = 1; i <= daysInMonth; i++) {
				var key = year + '-' + (month + 1) + '-' + i;
				var btn = document.createElement('button');
				btn.type = 'button';
				btn.className = 'mns-availability-calendar__day';
				btn.textContent = toFaDigits(String(i));
				var dow = new Date(year, month, i).getDay();
				if (dow === 5) btn.classList.add('is-friday');
				if (now.getFullYear() === year && now.getMonth() === month && now.getDate() === i) btn.classList.add('is-today');
				if (blocked[key]) btn.classList.add('is-blocked');
				if (selected === key) btn.classList.add('is-selected');
				btn.addEventListener('click', function (dayKey, dayBtn) {
					return function () {
						selected = dayKey;
						render();
						if (detail) {
							detail.hidden = false;
							var isBlocked = !!blocked[dayKey];
							detail.innerHTML =
								'<p class="mns-dash__lead" style="margin:0 0 12px">روز انتخاب‌شده: <strong dir="ltr">' +
								dayKey +
								'</strong></p>' +
								'<button type="button" class="mns-btn-outline" data-mns-toggle-block>' +
								(isBlocked ? 'رفع مسدودی روز' : 'لغو / مسدود کردن این روز') +
								'</button>';
							var t = detail.querySelector('[data-mns-toggle-block]');
							if (t) {
								t.addEventListener('click', function () {
									if (blocked[dayKey]) delete blocked[dayKey];
									else blocked[dayKey] = 1;
									selected = dayKey;
									render();
									var reopen = qs('[data-mns-cal-grid] .is-selected', root);
									if (reopen) reopen.click();
								});
							}
						}
					};
				}(key, btn));
				grid.appendChild(btn);
			}
		}

		var prev = qs('[data-mns-cal-prev]', root);
		var next = qs('[data-mns-cal-next]', root);
		if (prev) prev.addEventListener('click', function () { monthOffset -= 1; render(); });
		if (next) next.addEventListener('click', function () { monthOffset += 1; render(); });
		render();
	}

	/* Survey form: all three ratings are required; say which one is missing instead of sending zeros. */
	function initSurveyForm() {
		var FLASH_KEY = 'mns.sv.done';
		try {
			var flash = window.sessionStorage.getItem(FLASH_KEY);
			if (flash) {
				window.sessionStorage.removeItem(FLASH_KEY);
				var host = qs('.mns-sv') || qs('[data-mns-notice]') || document.body;
				showNoticeNear(host, flash, false);
			}
		} catch (eFlash) { /* private mode */ }

		qsa('form[data-mns-survey-form]').forEach(function (form) {
			var label = qs('[data-mns-submit-label]', form);
			var banner = qs('[data-mns-neg]', form);
			var submitBtn = qs('[type="submit"]', form);
			function open(el, on) {
				if (!el) return;
				el.classList.toggle('is-open', on);
				if ('inert' in el) el.inert = !on;
			}
			function isNegative(axisName) {
				var v = qs('[data-mns-star-value="' + axisName + '"]', form);
				var n = v ? parseInt(v.value, 10) || 0 : 0;
				return n > 0 && n <= 2;
			}
			/* A score of 1 or 2 opens "what went wrong" under that axis and turns the whole answer into a complaint. */
			function refresh() {
				var any = false;
				qsa('[data-mns-why]', form).forEach(function (panel) {
					var neg = isNegative(panel.getAttribute('data-mns-why'));
					any = any || neg;
					open(panel, neg);
					if (!neg) {
						qsa('input', panel).forEach(function (inp) {
							if (inp.type === 'checkbox') inp.checked = false;
							else inp.value = '';
						});
						var box = qs('.mns-sv__why-box', panel);
						if (box) box.classList.remove('is-missing');
					}
				});
				open(banner, any);
				form.classList.toggle('is-negative', any);
				if (label) label.textContent = label.getAttribute(any ? 'data-negative' : 'data-default') || label.textContent;
			}
			function finishOk(negative) {
				var msg = form.getAttribute(negative ? 'data-mns-success-negative' : 'data-mns-success') || 'نظر شما ثبت شد. سپاس.';
				var url = form.getAttribute(negative ? 'data-mns-complaint-url' : 'data-mns-done-url') || '';
				try {
					window.sessionStorage.setItem(FLASH_KEY, msg);
				} catch (eStore) { /* ignore */ }
				if (url) {
					window.location.href = url;
					return;
				}
				setBtnLoading(submitBtn, false);
				showNoticeNear(form, msg, false);
			}
			function payload() {
				var body = {
					science: parseInt((qs('[data-mns-star-value="science"]', form) || {}).value, 10) || 0,
					ethics: parseInt((qs('[data-mns-star-value="ethics"]', form) || {}).value, 10) || 0,
					orderly: parseInt((qs('[data-mns-star-value="orderly"]', form) || {}).value, 10) || 0,
					comment: ((qs('textarea[name="comment"]', form) || {}).value || '').trim(),
					reasons: {}
				};
				qsa('[data-mns-why]', form).forEach(function (panel) {
					var axis = panel.getAttribute('data-mns-why');
					if (!axis) return;
					var picked = qsa('input[type="checkbox"]:checked', panel).map(function (c) {
						return c.value;
					});
					if (picked.length) body.reasons[axis] = picked;
					var why = qs('input[name="why_' + axis + '"]', panel);
					if (why && why.value.trim()) body['why_' + axis] = why.value.trim();
				});
				return body;
			}
			form.addEventListener('mns-rated', refresh);

			form.addEventListener(
				'submit',
				function (e) {
					e.preventDefault();
					e.stopImmediatePropagation();
					var missing = qsa('.mns-sv__axis', form).filter(function (axis) {
						var v = qs('[data-mns-star-value]', axis);
						return !v || v.value === '0';
					});
					qsa('.mns-sv__axis', form).forEach(function (axis) {
						axis.classList.toggle('is-missing', missing.indexOf(axis) !== -1);
					});
					if (missing.length) {
						showNoticeNear(form, 'به هر سه بخش امتیاز بدهید.', true);
						missing[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
						return;
					}
					var lacking = qsa('[data-mns-why]', form).filter(function (panel) {
						if (!panel.classList.contains('is-open')) return false;
						var picked = qsa('input[type="checkbox"]', panel).some(function (c) {
							return c.checked;
						});
						var text = (qs('input[type="text"], input:not([type])', panel) || {}).value || '';
						var ok = picked || text.trim() !== '';
						var box = qs('.mns-sv__why-box', panel);
						if (box) box.classList.toggle('is-missing', !ok);
						return !ok;
					});
					if (lacking.length) {
						showNoticeNear(form, 'برای امتیاز پایین، علت را مشخص کنید.', true);
						lacking[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
						return;
					}

					var negative = form.classList.contains('is-negative');
					var api = (form.getAttribute('data-mns-survey-api') || '').replace(/\/$/, '');
					var nonce = form.getAttribute('data-mns-survey-nonce') || ((window.mnsPublic && window.mnsPublic.restNonce) || '');
					setBtnLoading(submitBtn, true);
					form.classList.add('is-busy');
					form.setAttribute('aria-busy', 'true');

					if (!api) {
						window.setTimeout(function () {
							finishOk(negative);
						}, 700);
						return;
					}

					fetch(api + (api.indexOf('?') >= 0 ? '&' : '?') + '_envelope=1', {
						method: 'POST',
						credentials: 'same-origin',
						headers: {
							'Content-Type': 'application/json',
							'X-WP-Nonce': nonce
						},
						body: JSON.stringify(payload())
					})
						.then(function (r) {
							return r.json();
						})
						.then(function (raw) {
							var res = unwrapMns(raw);
							if (!res || !res.ok) {
								var msg = (res && res.error && res.error.message) || 'ثبت نظر انجام نشد؛ دوباره تلاش کنید.';
								throw new Error(msg);
							}
							var neg = !!(res.data && res.data.negative) || negative;
							finishOk(neg);
						})
						.catch(function (err) {
							form.classList.remove('is-busy');
							form.setAttribute('aria-busy', 'false');
							setBtnLoading(submitBtn, false);
							showNoticeNear(form, (err && err.message) || 'ثبت نظر انجام نشد؛ دوباره تلاش کنید.', true);
						});
				},
				true
			);
			form.addEventListener('change', function (e) {
				if (e.target && e.target.closest && e.target.closest('.mns-sv__why-box')) {
					e.target.closest('.mns-sv__why-box').classList.remove('is-missing');
				}
			});
		});
	}

	function initStars() {
		qsa('[data-mns-stars]').forEach(function (group) {
			qsa('button', group).forEach(function (btn, index) {
				btn.addEventListener('click', function () {
					qsa('button', group).forEach(function (b, i) {
						b.classList.toggle('is-on', i <= index);
					});
					group.setAttribute('data-value', String(index + 1));
					qsa('button', group).forEach(function (b, i) {
						b.setAttribute('aria-checked', i === index ? 'true' : 'false');
					});
					var axis = group.closest('.mns-sv__axis');
					if (axis) {
						axis.classList.remove('is-missing');
						var word = qs('[data-mns-star-word]', axis);
						if (word) word.textContent = btn.getAttribute('data-word') || '';
					}
					var name = group.getAttribute('data-name');
					if (name) {
						var hidden = qs('[data-mns-star-value="' + name + '"]');
						if (hidden) hidden.value = String(index + 1);
					}
					/* after the hidden value is stored, so listeners read the new score */
					group.dispatchEvent(new CustomEvent('mns-rated', { bubbles: true }));
				});
			});
		});
	}

	function initRowToggles() {
		document.addEventListener('click', function (e) {
			var row = e.target.closest('.mns-table--expandable .mns-table__row');
			if (!row) return;
			var btn = row.querySelector('.mns-row-toggle');
			if (!btn) return;
			if (!e.target.closest('.mns-row-toggle') && e.target.closest('a, button, input')) return;
			var details = document.getElementById(btn.getAttribute('aria-controls'));
			if (!details) return;
			var open = btn.getAttribute('aria-expanded') !== 'true';
			btn.setAttribute('aria-expanded', open ? 'true' : 'false');
			row.classList.toggle('is-open', open);
			details.hidden = !open;
		});
	}

	function showNoticeNear(el, msg, isError) {
		var root = el.closest('.mns-dash__main') || document;
		var notice = qs('[data-mns-notice]', root) || qs('.mns-form-notice', root);
		if (!notice) return;
		notice.hidden = false;
		notice.className = 'mns-notice mns-form-notice' + (isError ? ' mns-notice--error' : '');
		notice.setAttribute('role', isError ? 'alert' : 'status');
		notice.textContent = msg;
		notice.focus({ preventScroll: true });
	}

	function initOrderForm() {
		var form = qs('form[data-mns-order-form]');
		if (!form) return;

		var wizard = qs('[data-mns-owizard]');
		var step = 1;
		var availState = 'idle';
		var availTimer = null;
		var dateSlots = [];
		var timeSlots = [];
		var locations = null;
		var districtMap = {};
		var availability = {};
		var dateLabel = '';
		var customDateLabel = '';
		var snapData = null;
		var snapReady = false;

		try {
			districtMap = JSON.parse(form.getAttribute('data-mns-districts') || '{}') || {};
		} catch (e1) {
			districtMap = {};
		}
		try {
			dateSlots = JSON.parse(form.getAttribute('data-mns-date-slots') || '[]') || [];
		} catch (e2) {
			dateSlots = [];
		}
		try {
			timeSlots = JSON.parse(form.getAttribute('data-mns-time-slots') || '[]') || [];
		} catch (e3) {
			timeSlots = [];
		}
		try {
			availability = JSON.parse(form.getAttribute('data-mns-availability') || '{}') || {};
		} catch (e4) {
			availability = {};
		}
		var categories = [];
		try {
			categories = JSON.parse(form.getAttribute('data-mns-categories') || '[]') || [];
		} catch (eCat) {
			categories = [];
		}
		var primaryCatSlug = form.getAttribute('data-mns-primary-cat') || '';
		var catalogMode = form.getAttribute('data-mns-catalog') === '1' && categories.length > 0;
		var maxStep = catalogMode ? 4 : 3;
		var STEP = catalogMode
			? { svc: 1, patient: 2, details: 3, review: 4, done: 5 }
			: { svc: 0, patient: 1, details: 2, review: 3, done: 4 };
		var savedGeo = null;
		try {
			savedGeo = JSON.parse(form.getAttribute('data-mns-saved-geo') || 'null');
		} catch (eSavedGeo) {
			savedGeo = null;
		}
		if (savedGeo && !savedGeo.prov) savedGeo = null;
		/* The place on the map, remembered per city like the address: { cityId: {lat, lng, address} }, or null when
		   the patient removed it. A city without an entry says nothing to the server. */
		var geoRoot = qs('[data-mns-geo]', form);
		var geoDialog = document.querySelector('[data-mns-geo-dialog]');
		var geoPicker = null;
		var geoSaveNote = '';
		var geoStore = {};
		if (savedGeo && savedGeo.city_id && savedGeo.lat && savedGeo.lng) {
			geoStore[String(savedGeo.city_id)] = { lat: Number(savedGeo.lat), lng: Number(savedGeo.lng), address: savedGeo.address || '' };
		}
		var serviceMap = {};
		categories.forEach(function (cat) {
			(cat.services || []).forEach(function (s) {
				serviceMap[String(s.id)] = s;
			});
		});

		var svcLabel = form.getAttribute('data-mns-svc-label') || 'سرم‌تراپی در منزل';
		var modeInput = qs('[data-mns-patient-mode]', form);
		var patientIdInput = qs('[data-mns-patient-id]', form);
		var genderInput = qs('[data-mns-nurse-gender]', form);
		var citySelect = qs('[data-mns-city]', form);
		var areaSelect = qs('[data-mns-area]', form);
		var provSelect = qs('[data-mns-prov]', form);
		var areaWrap = qs('[data-mns-area-wrap]', form);
		var areaSelectWrap = qs('[data-mns-area-select-wrap]', form);
		var areaDcardWrap = qs('[data-mns-area-dcard-wrap]', form);
		var datetimeWrap = qs('[data-mns-datetime-wrap]', form);
		/* «فوری» (default) vs «زمان‌بندی»: urgent orders carry only «arrive by» today; the admin picks the nurse. */
		var whenWrap = qs('[data-mns-when-wrap]', form);
		var whenMode = qs('[data-mns-when-mode]', form);
		var urgentWrap = qs('[data-mns-urgent-wrap]', form);
		var arriveBy = qs('[data-mns-arrive-by]', form);
		var shiftNote = qs('[data-mns-shift-note]', form);
		var shiftWrap = qs('[data-mns-shift-note-wrap]', form);
		var extraToggle = qs('[data-mns-extra-toggle]', form);
		var extraCollapse = qs('[data-mns-extra-collapse]', form);
		var extraRoot = qs('[data-mns-extra-svcs]', form);
		var svcPriceVal = qs('[data-mns-svc-price-val]', form);
		var dateValue = qs('[data-mns-date-value]', form);
		var timeValue = qs('[data-mns-time-value]', form);
		var serumTypeInput = qs('[data-mns-serum-type]', form);
		var veinInput = qs('[data-mns-vein-access]', form);
		var allergyInput = qs('[data-mns-allergy]', form);
		var detailsEl = qs('[data-mns-details]', form);
		var detailsToggle = qs('[data-mns-details-toggle]', form);
		var allergyCollapse = qs('[data-mns-allergy-collapse]', form);
		var allergyDetail = qs('[data-mns-allergy-detail]', form);
		var rxInput = qs('[data-mns-prescription-file]', form);
		var phoneInput = qs('input[name="phone"]', form);
		var rxTypes = [];
		try {
			rxTypes = JSON.parse(form.getAttribute('data-mns-rx-types') || '[]') || [];
		} catch (e5) {
			rxTypes = [];
		}
		var verifiedPhone = normalizeIranMobile(form.getAttribute('data-mns-verified-phone') || '');
		var qtyInput = qs('[data-mns-serum-qty]', form);
		var ageGroupInput = qs('[data-mns-age-group]', form);
		var patGenderInput = qs('[data-mns-patient-gender]', form);
		var step1Next = qs('[data-mns-step-1-next]', form);
		var dateInput = qs('[data-mns-date-input]', form);
		var dateHint = qs('[data-mns-date-hint]', form);
		var availGenderBox = qs('[data-mns-avail-gender]', form);
		var pickEdit = qs('[data-mns-pick-edit]', form);
		var pickChange = qs('[data-mns-pick-change]', form);
		var wizardReady = false;
		var draftTimer = null;
		var rxRestoredName = '';
		var DRAFT_TTL_MS = 24 * 60 * 60 * 1000;

		function draftStorageKey() {
			var fromServer = form.getAttribute('data-mns-draft-key');
			if (fromServer) return fromServer;
			/* Key by category + account only — service-id changes as the user ticks services and was orphaning drafts on reload. */
			var cat = form.getAttribute('data-mns-primary-cat') || form.getAttribute('data-mns-svc-label') || 'x';
			var uid = verifiedPhone || form.getAttribute('data-mns-self-patient-id') || 'g';
			return 'mns.ow.draft.v3.' + cat + '.' + uid;
		}

		function readOrderDraft() {
			try {
				var raw = window.localStorage.getItem(draftStorageKey());
				if (!raw) return null;
				var d = JSON.parse(raw);
				if (!d || !d.ts || Date.now() - d.ts > DRAFT_TTL_MS) {
					window.localStorage.removeItem(draftStorageKey());
					return null;
				}
				return d;
			} catch (eDraft) {
				return null;
			}
		}

		function clearOrderDraft() {
			try {
				window.localStorage.removeItem(draftStorageKey());
			} catch (eClear) {
				/* ignore */
			}
		}

		/* The «new patient» name: two fields, joined wherever one name is shown. */
		function newPart(which) {
			var el = qs('input[name="new_patient_' + which + '"]', form);
			return el ? el.value.trim() : '';
		}
		function newFullName() {
			return (newPart('first') + ' ' + newPart('last')).trim();
		}

		/* «این خدمت تکرار شود»: what is chosen now, and putting a choice back on the screen. */
		function repeatChoice() {
			var hidden = qs('[data-mns-is-recurring]', form);
			return {
				on: !!(hidden && hidden.value === '1'),
				pattern: (qs('[data-mns-rep-pattern]', form) || {}).value || 'weekly',
				count: parseInt((stepperInput('repeat') || {}).value, 10) || 4
			};
		}
		function setRepeat(choice) {
			var btn = qs('[data-mns-recurring-switch]', form);
			var hidden = qs('[data-mns-is-recurring]', form);
			if (!btn || !hidden) return;
			var pattern = qs('[data-mns-rep-pattern]', form);
			if (pattern && choice.pattern) {
				pattern.value = choice.pattern;
				pattern.dispatchEvent(new Event('change', { bubbles: true }));
			}
			if (choice.count) setStepper('repeat', choice.count);
			btn.classList.toggle('is-on', !!choice.on);
			btn.setAttribute('aria-pressed', choice.on ? 'true' : 'false');
			hidden.value = choice.on ? '1' : '0';
			setCollapse(qs('[data-mns-recurring-collapse]', form), !!choice.on);
			if (choice.on) updateRecurring();
		}

		/* «همان پرستار»: the nurse picked ('' = Medyar picks) and whether another one may come instead. */
		function preferredChoice() {
			var radio = qs('input[name="mns_pn"]:checked', form);
			var sw = qs('[data-mns-pn-switch]', form);
			return { nurse: radio ? radio.value : '', fallback: !sw || sw.getAttribute('aria-pressed') === 'true' };
		}
		function setPreferred(choice) {
			if (!choice) return;
			var sw = qs('[data-mns-pn-switch]', form);
			if (sw) {
				sw.setAttribute('aria-pressed', choice.fallback === false ? 'false' : 'true');
				sw.classList.toggle('is-on', choice.fallback !== false);
			}
			if (!choice.nurse) return;
			var radio = qsa('input[name="mns_pn"]', form).filter(function (r) { return r.value === String(choice.nurse) && !r.disabled; })[0];
			if (!radio) return;
			radio.checked = true;
			radio.dispatchEvent(new Event('change', { bubbles: true }));
		}

		function collectOrderDraft() {
			var svcIds = selectedSvcChecks().map(function (inp) {
				return parseInt(inp.getAttribute('data-svc-id') || '0', 10);
			}).filter(Boolean);
			var addr = qs('textarea[name="address"]', form);
			var notesEl = qs('[data-mns-notes], textarea[name="notes"]', form);
			return {
				ts: Date.now(),
				step: step,
				patientMode: modeInput ? modeInput.value : '',
				patientId: patientIdInput ? patientIdInput.value : '',
				newPatientFirst: newPart('first'),
				newPatientLast: newPart('last'),
				newPatientPhone: (qs('input[name="new_patient_phone"]', form) || {}).value || '',
				newPatientCall: !!(qs('input[name="new_patient_call"]', form) || {}).checked,
				ageGroup: ageGroupInput ? ageGroupInput.value : '',
				patientGender: patGenderInput ? patGenderInput.value : '',
				phone: phoneInput ? phoneInput.value : '',
				prov: provSelect ? provSelect.value : '',
				cityId: citySelect ? citySelect.value : '',
				area: areaKey(),
				date: dateValue ? dateValue.value : '',
				slot: timeValue ? timeValue.value : '',
				nurseGender: genderInput ? genderInput.value : '',
				address: addr ? addr.value : '',
				svcIds: svcIds,
				extraOpen: !!(extraCollapse && extraCollapse.classList.contains('is-open')),
				serumType: serumTypeInput ? serumTypeInput.value : '',
				serumQty: qtyInput ? qtyInput.value : '',
				vein: veinInput ? veinInput.value : '',
				allergy: allergyInput ? allergyInput.value : '',
				allergyDetail: allergyDetail ? allergyDetail.value : '',
				shiftNote: shiftNote ? shiftNote.value : '',
				notes: notesEl ? notesEl.value : '',
				geo: geoStore,
				rep: repeatChoice(),
				preferred: preferredChoice(),
				rxFiles: rxItems.map(function (it) {
					return { id: it.id || 0, name: it.name || '' };
				})
			};
		}

		function saveOrderDraft() {
			if (!wizardReady) return;
			try {
				window.localStorage.setItem(draftStorageKey(), JSON.stringify(collectOrderDraft()));
			} catch (eSave) {
				/* quota / private mode */
			}
		}

		function scheduleSaveDraft() {
			if (draftTimer) window.clearTimeout(draftTimer);
			draftTimer = window.setTimeout(saveOrderDraft, 180);
		}

		function setChipGroup(rootSel, value, hiddenInput) {
			var root = qs(rootSel, form);
			if (!root) return;
			qsa('[data-value]', root).forEach(function (btn) {
				var on = btn.getAttribute('data-value') === value;
				btn.classList.toggle('is-selected', on);
				btn.setAttribute('aria-checked', on ? 'true' : 'false');
			});
			if (hiddenInput) hiddenInput.value = value || '';
		}

		function timeLabelById(id) {
			return mnsSlotOptionLabel(id) || id;
		}

		function genderNurseLabel(val) {
			return val === 'female' ? 'پرستار خانم' : val === 'male' ? 'پرستار آقا' : '—';
		}

		function ageGroupFa(val) {
			var map = { child: 'کودک', adult: 'بزرگسال', elder: 'سالمند' };
			return map[val] || '';
		}

		function patientGenderFa(val) {
			return val === 'female' ? 'خانم' : val === 'male' ? 'آقا' : '';
		}

		function selectedSvcChecks() {
			return qsa('[data-mns-svc-check]:checked', form);
		}

		function selectedItems() {
			var items = [];
			selectedSvcChecks().forEach(function (inp) {
				var sid = parseInt(inp.getAttribute('data-svc-id') || '0', 10);
				if (!sid) return;
				items.push({
					service_id: sid,
					is_extra: inp.getAttribute('data-is-extra') === '1' ? 1 : 0
				});
			});
			return items;
		}

		function isManualSelection() {
			if (form.getAttribute('data-mns-manual-cat') === '1') return true;
			return selectedSvcChecks().some(function (inp) {
				return inp.getAttribute('data-manual') === '1';
			});
		}

		function syncManualUi() {
			var manual = catalogMode && isManualSelection();
			var s1 = qs('[data-mns-manual-step1-notice]', form);
			var s2 = qs('[data-mns-manual-notice]', form);
			if (s1) s1.hidden = !manual;
			if (s2) s2.hidden = !manual;
			if (shiftWrap) shiftWrap.hidden = !manual;
			if (datetimeWrap) datetimeWrap.hidden = manual;
			qsa('[data-mns-date-req], [data-mns-time-req]', form).forEach(function (el) {
				el.hidden = manual;
			});
			if (dateInput) dateInput.required = !manual;
			if (manual) {
				availState = 'manual';
				if (availGenderBox) availGenderBox.hidden = true;
				if (step1Next) step1Next.disabled = false;
			} else {
				scheduleAvailability();
			}
			syncWhenUi();
		}

		function isUrgent() {
			return !!(whenWrap && whenMode && whenMode.value === 'urgent') && !(catalogMode && isManualSelection());
		}

		function syncWhenUi() {
			if (!whenWrap) return;
			var manual = catalogMode && isManualSelection();
			var urgent = isUrgent();
			whenWrap.hidden = manual;
			if (urgentWrap) urgentWrap.hidden = !urgent;
			if (datetimeWrap) datetimeWrap.hidden = manual || urgent;
			qsa('[data-mns-date-req], [data-mns-time-req]', form).forEach(function (el) {
				el.hidden = manual || urgent;
			});
			if (dateInput) dateInput.required = !manual && !urgent;
			qsa('[data-mns-when-cards] [role="radio"]', form).forEach(function (card) {
				var on = card.getAttribute('data-value') === (whenMode.value || 'urgent');
				card.setAttribute('aria-checked', on ? 'true' : 'false');
				card.classList.toggle('is-selected', on);
			});
			if (urgent) {
				/* No availability gate: the admin coordinates urgent orders by hand. */
				availState = 'manual';
				if (availGenderBox) availGenderBox.hidden = true;
				if (step1Next) step1Next.disabled = false;
			}
		}

		if (whenWrap && whenMode) {
			qsa('[data-mns-when-cards] [role="radio"]', form).forEach(function (card) {
				card.addEventListener('click', function () {
					if (card.disabled) return;
					var next = card.getAttribute('data-value') === 'schedule' ? 'schedule' : 'urgent';
					if (whenMode.value === next) return;
					whenMode.value = next;
					syncWhenUi();
					if (next === 'schedule') {
						scheduleAvailability();
						if (dateInput && dateInput.focus) dateInput.focus({ preventScroll: true });
					} else if (arriveBy && arriveBy.focus) {
						arriveBy.focus({ preventScroll: true });
					}
					if (typeof updateSideSummary === 'function') updateSideSummary();
				});
			});
			/* arrive-by time buttons (a radiogroup) write into the hidden select */
			var arriveTimes = qs('[data-mns-arrive-times]', form);
			if (arriveBy && arriveTimes) {
				var timeBtns = qsa('.mns-ow-times__btn', arriveTimes);
				var pickTime = function (btn, focus) {
					timeBtns.forEach(function (b) {
						var on = b === btn;
						b.classList.toggle('is-selected', on);
						b.setAttribute('aria-checked', on ? 'true' : 'false');
						b.tabIndex = on ? 0 : -1;
					});
					if (focus) btn.focus({ preventScroll: true });
					if (arriveBy.value !== btn.getAttribute('data-value')) {
						arriveBy.value = btn.getAttribute('data-value');
						arriveBy.dispatchEvent(new Event('change', { bubbles: true }));
					}
				};
				timeBtns.forEach(function (btn, i) {
					btn.addEventListener('click', function () {
						pickTime(btn, false);
					});
					btn.addEventListener('keydown', function (e) {
						var step = { ArrowLeft: 1, ArrowDown: 1, ArrowRight: -1, ArrowUp: -1 }[e.key];
						if (!step) return;
						e.preventDefault();
						var next = timeBtns[(i + step + timeBtns.length) % timeBtns.length];
						pickTime(next, true);
					});
				});
				/* a value set from elsewhere (a restored draft) shows on the buttons too */
				arriveBy.addEventListener('change', function () {
					timeBtns.forEach(function (b) {
						var on = b.getAttribute('data-value') === arriveBy.value;
						b.classList.toggle('is-selected', on);
						b.setAttribute('aria-checked', on ? 'true' : 'false');
					});
				});
				/* an error focuses the select; send it to the chosen (or first) time instead */
				arriveBy.addEventListener('focus', function () {
					var cur = qs('.mns-ow-times__btn.is-selected', arriveTimes) || timeBtns[0];
					if (cur) cur.focus({ preventScroll: true });
				});
			}
			if (arriveBy) {
				arriveBy.addEventListener('change', function () {
					var block = arriveBy.closest('.mns-field-block');
					if (block) block.classList.remove('is-invalid');
					if (typeof updateSideSummary === 'function') updateSideSummary();
				});
			}
		}

		function selectedPriceRange() {
			var min = 0;
			var max = 0;
			selectedSvcChecks().forEach(function (inp) {
				min += parseInt(inp.getAttribute('data-price-from') || '0', 10) || 0;
				max += parseInt(inp.getAttribute('data-price-to') || '0', 10) || 0;
			});
			return { min: min, max: max };
		}

		function syncReviewPrice() {
			var range = selectedPriceRange();
			var min = range.min;
			var max = range.max;
			if (!catalogMode || !selectedSvcChecks().length) {
				min = parseInt(form.getAttribute('data-mns-price-min'), 10) || 0;
				max = parseInt(form.getAttribute('data-mns-price-max'), 10) || 0;
			}
			if (!min && !max) return;
			var priceTxt = fmtMoney(min) + ' تا ' + fmtMoney(max);
			var reviewPrice = qs('[data-mns-review-price]', form);
			if (reviewPrice) {
				reviewPrice.textContent = '';
				reviewPrice.appendChild(document.createTextNode(priceTxt + ' '));
				var unit = document.createElement('span');
				unit.textContent = 'تومان';
				reviewPrice.appendChild(unit);
			}
		}

		function updateSvcPrice() {
			var range = selectedPriceRange();
			var min = range.min;
			var max = range.max;
			var hidMin = parseInt(form.getAttribute('data-mns-price-min'), 10) || 0;
			var hidMax = parseInt(form.getAttribute('data-mns-price-max'), 10) || 0;
			if (catalogMode && selectedSvcChecks().length) {
				form.setAttribute('data-mns-price-min', String(min));
				form.setAttribute('data-mns-price-max', String(max));
				var priceTxt = fmtMoney(min) + ' تا ' + fmtMoney(max);
				if (svcPriceVal) svcPriceVal.textContent = priceTxt;
				var sumPrice = qs('[data-mns-sum-price]', form.closest('.mns-owizard') || document);
				if (sumPrice) sumPrice.textContent = priceTxt;
				var mobPrice = qs('[data-mns-mob-price]');
				if (mobPrice) mobPrice.textContent = priceTxt + ' تومان';
				syncReviewPrice();
			} else if (!catalogMode) {
				min = hidMin;
				max = hidMax;
			}
			var svcIdInput = qs('[data-mns-service-id]', form);
			var first = selectedSvcChecks().filter(function (inp) {
				return inp.getAttribute('data-is-extra') !== '1';
			})[0];
			if (!first) first = selectedSvcChecks()[0];
			if (svcIdInput && first) svcIdInput.value = first.getAttribute('data-svc-id') || svcIdInput.value;
			var pickedNames = qs('[data-mns-picked-names]', form);
			if (pickedNames) {
				pickedNames.textContent = selectedSvcChecks().map(function (inp) {
					var s = serviceMap[String(inp.getAttribute('data-svc-id'))];
					return s ? s.name : '';
				}).filter(Boolean).join('، ') || '—';
			}
			if (first && serviceMap[String(first.getAttribute('data-svc-id'))]) {
				svcLabel = serviceMap[String(first.getAttribute('data-svc-id'))].name || svcLabel;
			}
			syncManualUi();
			syncRxTag();
			scheduleAvailability();
			updateSideSummary();
		}

		function buildExtraServices() {
			if (!extraRoot || !catalogMode) return;
			extraRoot.innerHTML = '';
			categories.forEach(function (cat) {
				if (cat.slug === primaryCatSlug) return;
				var grp = document.createElement('div');
				grp.className = 'mns-ow-extra-group';
				var title = document.createElement('p');
				title.className = 'mns-ow-extra-group__title';
				title.innerHTML =
					'<span class="mns-ow-extra-group__name"></span><span class="mns-ow-extra-group__badge">اضافه</span>';
				title.querySelector('.mns-ow-extra-group__name').textContent = cat.label || cat.slug || '';
				grp.appendChild(title);
				var list = document.createElement('div');
				list.className = 'mns-ow-svc-list mns-ow-svc-list--nested';
				(cat.services || []).forEach(function (s) {
					var label = document.createElement('label');
					label.className = 'mns-ow-svc-check mns-ow-svc-check--extra';
					var inp = document.createElement('input');
					inp.type = 'checkbox';
					inp.setAttribute('data-mns-svc-check', '');
					inp.setAttribute('data-svc-id', String(s.id));
					inp.setAttribute('data-is-extra', '1');
					inp.setAttribute('data-price-from', String(s.price_from || 0));
					inp.setAttribute('data-price-to', String(s.price_to || 0));
					inp.setAttribute('data-requires-rx', s.requires_rx ? '1' : '0');
					inp.setAttribute('data-manual', s.manual_assign ? '1' : '0');
					inp.addEventListener('change', updateSvcPrice);
					var body = document.createElement('span');
					body.className = 'mns-ow-svc-check__body';
					var name = document.createElement('span');
					name.className = 'mns-ow-svc-check__name';
					name.textContent = s.name || '';
					var price = document.createElement('span');
					price.className = 'mns-ow-svc-check__price';
					price.textContent =
						'از ' + fmtMoney(s.price_from || 0) + ' تا ' + fmtMoney(s.price_to || 0) + ' تومان';
					body.appendChild(name);
					body.appendChild(price);
					label.appendChild(inp);
					label.appendChild(body);
					/* the same badge as in the service list: support coordination wins over prescription */
					if (s.manual_assign) label.appendChild(serviceTag('warm', 'هماهنگی با پشتیبانی'));
					else if (s.requires_rx) label.appendChild(serviceTag('rx', 'با نسخه'));
					list.appendChild(label);
				});
				if (list.children.length) {
					grp.setAttribute('data-mns-ex-group', cat.slug || '');
					(cat.services || []).forEach(function (s, i) {
						list.children[i].setAttribute('data-mns-ex-text', faSearchText([s.name, cat.label, s.search].join(' ')));
					});
					grp.appendChild(list);
					extraRoot.appendChild(grp);
				}
			});
			buildExtraSearch();
		}

		function serviceTag(kind, text) {
			var paths = kind === 'warm'
				? '<path d="M4 14v-2a8 8 0 0 1 16 0v2"/><rect x="3" y="14" width="4" height="6" rx="1.5"/><rect x="17" y="14" width="4" height="6" rx="1.5"/><path d="M19 20a3 3 0 0 1-3 2h-3"/>'
				: '<path d="M6 3h8l4 4v14H6z"/><path d="M14 3v4h4"/><path d="M9.5 11h2.2a1.6 1.6 0 0 1 0 3.2H9.5V11zm0 3.2V18m2-3.8 2.8 3.8"/>';
			var tag = document.createElement('span');
			tag.className = 'mns-qo-tag mns-qo-tag--' + kind;
			tag.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + paths + '</svg>';
			tag.appendChild(document.createTextNode(text));
			return tag;
		}

		/* Persian-friendly matching: Arabic ي/ك, digits and half-spaces must not make a search miss. */
		function faSearchText(s) {
			return String(s || '')
				.replace(/ي/g, 'ی')
				.replace(/ك/g, 'ک')
				.replace(/[٠-٩]/g, function (d) { return String(d.charCodeAt(0) - 0x0660); })
				.replace(/[۰-۹]/g, function (d) { return String(d.charCodeAt(0) - 0x06F0); })
				.replace(/[ً-ٰٟ‌-‏]/g, '')
				.toLowerCase()
				.replace(/\s+/g, ' ')
				.trim();
		}

		/* «افزودن خدمت دیگر»: the same search box and category chips as the service list. */
		function buildExtraSearch() {
			var groups = qsa('[data-mns-ex-group]', extraRoot);
			if (!groups.length) return;
			var box = document.createElement('div');
			box.className = 'mns-ow-extrafind';
			box.innerHTML =
				'<label class="arp-field-block__control mns-qo-sheet__field">' +
				'<span class="screen-reader-text">جستجو در خدمات</span>' +
				'<span class="arp-field-block__icon mns-qo-sheet__field-ico" aria-hidden="true"><svg class="mns-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg></span>' +
				'<input type="search" placeholder="نام خدمت یا آنچه نیاز دارید" autocomplete="off" enterkeyhint="search" maxlength="60">' +
				'</label>' +
				'<div class="mns-qo-sheet__chips" role="group" aria-label="دسته‌بندی"></div>';
			var none = document.createElement('p');
			none.className = 'mns-ow-extrafind__none';
			none.setAttribute('role', 'status');
			none.textContent = 'خدمتی با این نام پیدا نشد.';
			none.hidden = true;
			var input = qs('input', box);
			var chipRow = qs('.mns-qo-sheet__chips', box);
			var current = '';
			function filter() {
				var words = faSearchText(input.value).split(' ').filter(Boolean);
				var shown = 0;
				groups.forEach(function (g) {
					var inCat = !current || g.getAttribute('data-mns-ex-group') === current;
					var any = false;
					qsa('[data-mns-ex-text]', g).forEach(function (row) {
						var text = row.getAttribute('data-mns-ex-text');
						var ok = inCat && words.every(function (w) { return text.indexOf(w) > -1; });
						row.hidden = !ok;
						if (ok) { any = true; shown++; }
					});
					g.hidden = !any;
				});
				none.hidden = shown > 0;
			}
			function choose(slug) {
				current = slug;
				qsa('button', chipRow).forEach(function (c) {
					var on = c.getAttribute('data-cat') === slug;
					c.classList.toggle('is-active', on);
					c.setAttribute('aria-pressed', on ? 'true' : 'false');
				});
				filter();
			}
			[{ slug: '', label: 'همه' }].concat(groups.map(function (g) {
				return { slug: g.getAttribute('data-mns-ex-group'), label: qs('.mns-ow-extra-group__name', g).textContent };
			})).forEach(function (c) {
				var b = document.createElement('button');
				b.type = 'button';
				b.className = 'mns-qo-sheet__chip';
				b.setAttribute('data-cat', c.slug);
				b.textContent = c.label;
				b.addEventListener('click', function () { choose(c.slug); });
				chipRow.appendChild(b);
			});
			/* typing searches everywhere, so a leftover category filter must not hide the answer */
			input.addEventListener('input', function () {
				if (current) choose('');
				else filter();
			});
			input.addEventListener('keydown', function (e) {
				if (e.key === 'Enter') e.preventDefault();
			});
			extraRoot.insertBefore(box, extraRoot.firstChild);
			extraRoot.appendChild(none);
			choose('');
		}

		function patientSummary() {
			var mode = modeInput ? modeInput.value : 'self';
			if (mode === 'self') return 'خودم';
			if (mode === 'saved') {
				var pid = patientIdInput ? patientIdInput.value : '';
				var card = qs('[data-mns-patient-card="saved"][data-value="' + pid + '"]', form);
				return card ? (card.querySelector('strong') || {}).textContent || '—' : '—';
			}
			var parts = ['کاربر جدید'];
			var ag = ageGroupInput && ageGroupInput.value ? ageGroupFa(ageGroupInput.value) : '';
			var g = patGenderInput && patGenderInput.value ? patientGenderFa(patGenderInput.value) : '';
			if (ag) parts.push(ag);
			if (g) parts.push(g);
			if (newFullName()) parts[0] = newFullName();
			return parts.join('، ');
		}

		function serviceDetailSummary() {
			if (catalogMode) {
				var names = selectedSvcChecks().map(function (inp) {
					var id = inp.getAttribute('data-svc-id');
					return serviceMap[id] ? serviceMap[id].name : '';
				});
				names = names.filter(Boolean);
				return names.length ? names.join('، ') : '—';
			}
			var qty = qtyInput ? parseInt(qtyInput.value, 10) || 1 : 1;
			var type = serumTypeInput && serumTypeInput.value ? serumTypeInput.value : '—';
			return toFaDigits(String(qty)) + ' سرم ' + type;
		}

		function whenSummary() {
			if (isUrgent()) return 'فوری · پرستار تا ساعت ' + (arriveBy && arriveBy.value ? toFaDigits(arriveBy.value) : '—') + ' برسد';
			if (customDateLabel) return customDateLabel + (timeValue && timeValue.value ? '، ' + timeLabelById(timeValue.value) : '');
			if (dateLabel) return dateLabel + (timeValue && timeValue.value ? '، ' + timeLabelById(timeValue.value) : '');
			return '—';
		}

		function updateSideSummary() {
			var elPatient = qs('[data-mns-sum-patient]');
			var elTime = qs('[data-mns-sum-time]');
			var elPlace = qs('[data-mns-sum-place]');
			var elNurse = qs('[data-mns-sum-nurse]');
			var elDetail = qs('[data-mns-sum-detail]');
			var elDetailRow = qs('[data-mns-sum-detail-row]');
			var factors = qs('[data-mns-sum-price-factors]');
			renderGeo();
			if (elPatient) elPatient.textContent = patientSummary();
			if (elTime) elTime.textContent = (isUrgent() && arriveBy && arriveBy.value) || (dateValue && dateValue.value && timeValue && timeValue.value) ? whenSummary() : 'در مرحله بعد';
			if (elPlace) elPlace.textContent = placeComplete() ? placeLabel() : 'در مرحله بعد';
			if (elNurse) elNurse.textContent = (window.mnsPreferredName && window.mnsPreferredName()) || (genderInput && genderInput.value ? genderNurseLabel(genderInput.value) : 'در مرحله بعد');
			/* Journey nodes: a stop lights up once its answer is known. */
			[elPatient, elTime, elPlace, elNurse].forEach(function (el) {
				var li = el && el.closest('li');
				if (li) li.classList.toggle('is-filled', el.textContent.trim() !== 'در مرحله بعد' && el.textContent.trim() !== '');
			});
			if (elDetail && elDetailRow) {
				var showDetail = step >= STEP.details && (catalogMode ? selectedSvcChecks().length > 0 : serumTypeInput && serumTypeInput.value);
				if (showDetail) elDetail.textContent = serviceDetailSummary();
				elDetailRow.hidden = !showDetail;
				elDetailRow.classList.toggle('is-hidden', !showDetail);
			}
			if (factors) {
				factors.hidden = step < STEP.patient;
				factors.classList.toggle('is-hidden', step < STEP.patient);
			}
			var otpPhone = qs('[data-mns-otp-phone]', form);
			var phone = qs('input[name="phone"]', form);
			if (otpPhone && phone) otpPhone.textContent = phone.value || '';
		}

		function goStep(n, focusSel) {
			step = Math.max(1, Math.min(maxStep, n));
			if (step === STEP.details && typeof renderQuestions === 'function') renderQuestions();
			qsa('[data-mns-step]', form).forEach(function (sec) {
				var id = parseInt(sec.getAttribute('data-mns-step'), 10);
				var active = id === step;
				sec.hidden = !active;
				sec.classList.toggle('is-hidden', !active);
				sec.classList.toggle('is-active', active);
				if (!active) sec.setAttribute('aria-hidden', 'true');
				else sec.removeAttribute('aria-hidden');
			});
			var currentLabel = '';
			qsa('[data-mns-step-goto]', wizard || document).forEach(function (btn) {
				var id = parseInt(btn.getAttribute('data-mns-step-goto'), 10);
				btn.classList.toggle('is-current', id === step);
				btn.classList.toggle('is-done', id < step);
				btn.disabled = id > step;
				btn.setAttribute('aria-disabled', id > step ? 'true' : 'false');
				if (id === step) {
					btn.setAttribute('aria-current', 'step');
					currentLabel = btn.getAttribute('data-mns-step-label') || '';
				} else {
					btn.removeAttribute('aria-current');
				}
			});
			setWizardStep(step);
			updateSideSummary();
			if (step === STEP.details) syncRxTag();
			if (step === STEP.review) fillReview();
			syncMobileBar();
			if (wizardReady) {
				var target = focusSel ? qs(focusSel, form) : null;
				if (target) target.scrollIntoView({ behavior: 'smooth', block: 'center' });
				else revealStepTop();
				if (target) {
					/* "Edit" in the review lands on the exact field, not at the top of the step. */
					var focusable = target.matches('button, input, select, textarea') ? target : qs('button:not([disabled]), input, select, textarea', target);
					if (focusable) focusable.focus({ preventScroll: true });
				}
				scheduleSaveDraft();
			}
		}

		/* The bottom edge of a header that stays on top of the page. */
		function coveredTop() {
			if (!document.elementsFromPoint) return 0;
			var edge = 0;
			document.elementsFromPoint(Math.round(window.innerWidth / 2), 2).forEach(function (el) {
				for (; el && el !== document.body && el !== document.documentElement; el = el.parentElement) {
					var pos = window.getComputedStyle(el).position;
					if (pos !== 'fixed' && pos !== 'sticky') continue;
					var box = el.getBoundingClientRect();
					if (box.height < window.innerHeight / 3 && box.bottom > edge) edge = box.bottom;
					break;
				}
			});
			return Math.round(edge);
		}

		/*
		 * A new step starts at its top. While the steps bar is on the screen the page stays where it is; otherwise it moves
		 * there at once, in the same frame as the new step, so there is no visible hop before the bar shows the new step.
		 */
		function revealStepTop() {
			var bar = qs('[data-mns-stepper]', wizard || document) || qs('[data-mns-step].is-active', form);
			if (!bar) return;
			var covered = coveredTop();
			var top = bar.getBoundingClientRect().top;
			if (top >= covered && top < window.innerHeight * 0.5) return;
			var y = Math.max(0, Math.round(top + window.pageYOffset - covered - 12));
			try {
				window.scrollTo({ top: y, behavior: 'instant' });
			} catch (eScroll) {
				window.scrollTo(0, y);
			}
		}

		function setWizardStep(n) {
			if (!wizard) return;
			wizard.setAttribute('data-mns-current-step', String(n));
			var leadEl = qs('[data-mns-ow-lead]', wizard);
			var leads = {};
			try {
				leads = JSON.parse(wizard.getAttribute('data-mns-leads') || '{}') || {};
			} catch (eLead) {
				leads = {};
			}
			var leadKey = n >= STEP.done ? 'done' : n;
			if (leadEl && leads[leadKey]) leadEl.textContent = leads[leadKey];
		}

		function syncMobileBar() {
			var mobBtn = qs('[data-mns-mob-continue]');
			if (!mobBtn) return;
			var label = qs('[data-mns-mob-label]', mobBtn);
			var svc = qs('[data-mns-mob-svc]');
			var back = qs('[data-mns-mob-back]');
			if (back) back.hidden = step <= 1;
			if (step >= maxStep) {
				if (label) label.textContent = 'ثبت درخواست';
				mobBtn.setAttribute('data-mns-mob-mode', 'submit');
				if (svc) svc.textContent = 'بازه قیمت تقریبی';
			} else {
				if (label) label.textContent = 'ادامه';
				mobBtn.setAttribute('data-mns-mob-mode', 'next');
				if (svc) svc.textContent = form.getAttribute('data-mns-cat-label') || svcLabel;
			}
		}

		function hideNotice() {
			var notice = qs('[data-mns-notice]', form);
			if (notice) notice.hidden = true;
		}

		/* Field-level feedback: mark the field, say what is wrong right under it, scroll to it. */
		function clearFlags() {
			qsa('.is-invalid, .is-flagged', form).forEach(function (el) {
				el.classList.remove('is-invalid', 'is-flagged');
			});
			qsa('.mns-field-error', form).forEach(function (el) {
				el.remove();
			});
		}

		function fail(msg, target, opts) {
			opts = opts || {};
			if (!target) {
				showNoticeNear(form, msg, true);
				return false;
			}
			var host = target.closest('.mns-field-block') || target;
			host.classList.add(host === target ? 'is-flagged' : 'is-invalid');
			var err = document.createElement('p');
			err.className = 'mns-field-error';
			err.setAttribute('role', 'alert');
			err.textContent = msg;
			if (host.parentElement && /mns-form-row--2/.test(host.parentElement.className)) host.appendChild(err);
			else host.insertAdjacentElement('afterend', err);
			if (!opts.noScroll) {
				host.scrollIntoView({ behavior: 'smooth', block: 'center' });
			}
			if (!opts.noFocus && target.matches && target.matches('input, textarea')) {
				target.focus({ preventScroll: true });
			}
			return false;
		}

		/* «No nurse here» belongs to the narrowest place field on screen: the district (cards for Tehran, a list for
		   other divided cities), otherwise the city, otherwise the province. */
		function availTargetForReason(code) {
			if (code === 'geo') {
				if (areaNeeded()) {
					if (areaDcardWrap && !areaDcardWrap.hidden) return areaDcardWrap;
					if (areaSelect && !areaSelect.disabled) return areaSelect;
				}
				if (citySelect && citySelect.value) return citySelect;
				return provSelect;
			}
			if (code === 'gender') return qs('[data-mns-nurse-gender-cards]', form);
			if (code === 'schedule' || code === 'capacity') {
				return timeValue || dateInput || qs('[data-mns-datetime-wrap]', form);
			}
			return qs('[data-mns-datetime-wrap]', form) || citySelect || provSelect;
		}

		/* «پنجشنبه ۶ آذر، ۸ تا ۱۲» */
		function altLabel(a) {
			if (!a || !a.date) return '';
			var day = a.date;
			try {
				day = new Date(a.date + 'T12:00:00').toLocaleDateString('fa-IR', { weekday: 'long', day: 'numeric', month: 'long' });
			} catch (e) { /* keep the plain date */ }
			var hours = String(a.slot || '').split('-').map(function (h) { return toFaDigits(h); }).join(' تا ');
			return hours ? day + '، ' + hours : day;
		}

		/** Place availability diagnose messages under the related control (small field error). */
		function showAvailFieldErrors(res) {
			hideNotice();
			var reasons = res && res.reasons && res.reasons.length ? res.reasons : null;
			if (!reasons) {
				reasons = [
					{
						code: '',
						message:
							(res && res.message) ||
							'پرستار برای این انتخاب موجود نیست.'
					}
				];
			}
			var free = (res && res.alt ? res.alt : []).map(altLabel).filter(Boolean);
			if (free.length) {
				reasons = reasons.concat([{ code: 'schedule', message: 'زمان‌های آزاد نزدیک: ' + free.join(' | ') }]);
			}
			var first = true;
			reasons.forEach(function (r) {
				if (!r || !r.message) return;
				fail(r.message, availTargetForReason(r.code), { noScroll: !first, noFocus: true });
				first = false;
			});
			return false;
		}

		function failPick(msg, target) {
			setPickOpen(true); /* the field the message talks about may be folded away */
			return fail(msg, target);
		}

		/* ---- questions the selected services ask (admin «فرم سفارش بیمار») ---- */
		var qHost = qs('[data-mns-svc-questions]', form);
		var qAnswers = {};
		function selectedServices() {
			var ids = catalogMode
				? selectedSvcChecks().map(function (inp) { return String(inp.getAttribute('data-svc-id') || ''); })
				: [String((qs('[data-mns-service-id]', form) || {}).value || '')];
			var seen = {};
			return ids.filter(function (id) {
				if (!id || seen[id] || !serviceMap[id]) return false;
				seen[id] = true;
				return true;
			}).map(function (id) { return serviceMap[id]; });
		}
		function questionsOf(svc) {
			var q = svc && svc.config && svc.config.questions;
			return Array.isArray(q) ? q : [];
		}
		function rememberAnswers() {
			if (!qHost) return;
			qsa('[data-mns-q]', qHost).forEach(function (el) {
				qAnswers[el.getAttribute('data-mns-q')] = readQuestion(el);
				if (questionOtherBox(el)) qAnswers[el.getAttribute('data-mns-q') + '_other'] = questionOtherText(el);
			});
		}
		function isOtherOption(o) { return /^سایر($|[\s(（])/.test(String(o).trim()); }
		function questionOtherBox(el) { return qs('[data-mns-q-other]', el); }
		function questionOtherPicked(el) {
			return !!questionOtherBox(el) && qsa('input:checked', el).some(function (i) { return isOtherOption(i.value); });
		}
		function questionOtherText(el) { return String(qs('input', questionOtherBox(el)).value || '').trim(); }
		function readQuestion(el) {
			var type = el.getAttribute('data-type');
			if (type === 'multi') return qsa('input:checked', el).map(function (i) { return i.value; });
			if (type === 'check') { var c = qs('input:checked', el); return c ? c.value : ''; }
			if (type === 'choice') { var r = qs('input:checked', el); return r ? r.value : ''; }
			var t = qs('input', el);
			return t ? String(t.value || '').trim() : '';
		}
		function renderQuestions() {
			if (!qHost) return;
			rememberAnswers();
			qHost.innerHTML = '';
			var any = false;
			selectedServices().forEach(function (svc) {
				var qs_ = questionsOf(svc);
				if (!qs_.length) return;
				any = true;
				var box = document.createElement('div');
				box.className = 'mns-ow-qgroup';
				var h = document.createElement('p');
				h.className = 'mns-ow-qgroup__title';
				h.textContent = svc.name || '';
				box.appendChild(h);
				qs_.forEach(function (q) {
					var key = String(q.key || '');
					if (!key) return;
					var wrap = document.createElement('div');
					wrap.className = 'mns-field-block mns-ow-q';
					wrap.setAttribute('data-mns-q', key);
					wrap.setAttribute('data-type', q.type || 'text');
					if (q.required) wrap.setAttribute('data-required', '');
					var lab = document.createElement('p');
					lab.className = 'mns-field-block__label';
					lab.textContent = q.label || '';
					if (q.required) {
						var star = document.createElement('span');
						star.className = 'mns-req';
						star.textContent = '*';
						lab.appendChild(star);
					}
					wrap.appendChild(lab);
					var prev = qAnswers[key];
					var type = q.type || 'text';
					if (type === 'choice' || type === 'multi' || type === 'check') {
						var opts = type === 'check' ? ['بله', 'خیر'] : (q.options || []);
						var row = document.createElement('div');
						row.className = 'mns-chips mns-ow-q__chips';
						opts.forEach(function (o) {
							var l = document.createElement('label');
							l.className = 'mns-chip';
							var i = document.createElement('input');
							i.type = type === 'multi' ? 'checkbox' : 'radio';
							i.name = 'mnsq_' + key;
							i.value = o;
							if (type === 'multi' ? (Array.isArray(prev) && prev.indexOf(o) > -1) : prev === o) i.checked = true;
							var s = document.createElement('span');
							s.textContent = o;
							l.appendChild(i);
							l.appendChild(s);
							row.appendChild(l);
						});
						wrap.appendChild(row);
						if (type !== 'check' && opts.some(isOtherOption)) {
							var other = document.createElement('span');
							other.className = 'arp-field-block__control mns-ow-q__other';
							other.setAttribute('data-mns-q-other', '');
							var oin = document.createElement('input');
							oin.type = 'text';
							oin.maxLength = 160;
							oin.placeholder = 'توضیح «سایر» را بنویسید';
							oin.setAttribute('aria-label', 'توضیح «سایر» برای ' + (q.label || ''));
							oin.value = qAnswers[key + '_other'] || '';
							other.appendChild(oin);
							wrap.appendChild(other);
							var syncOtherQ = (function (host, box) {
								return function () { box.hidden = !questionOtherPicked(host); };
							})(wrap, other);
							row.addEventListener('change', syncOtherQ);
							syncOtherQ();
						}
					} else {
						var ctl = document.createElement('span');
						ctl.className = 'arp-field-block__control';
						var inp = document.createElement('input');
						inp.type = 'text';
						inp.maxLength = 200;
						if (type === 'number') inp.inputMode = 'decimal';
						inp.value = typeof prev === 'string' ? prev : '';
						ctl.appendChild(inp);
						if (type === 'number' && q.unit) {
							var u = document.createElement('span');
							u.className = 'mns-ow-q__unit';
							u.textContent = q.unit;
							ctl.appendChild(u);
						}
						wrap.appendChild(ctl);
					}
					if (q.help) {
						var hp = document.createElement('p');
						hp.className = 'mns-ow-q__help';
						hp.textContent = q.help;
						wrap.appendChild(hp);
					}
					box.appendChild(wrap);
				});
				qHost.appendChild(box);
			});
			qHost.hidden = !any;
		}
		function questionAnswers() {
			var out = {};
			if (!qHost) return out;
			qsa('[data-mns-q]', qHost).forEach(function (el) {
				var v = readQuestion(el);
				if (Array.isArray(v)) v = v.join('، ');
				if (v !== '') out[el.getAttribute('data-mns-q')] = v;
				if (questionOtherPicked(el) && questionOtherText(el)) out[el.getAttribute('data-mns-q') + '_other'] = questionOtherText(el);
			});
			return out;
		}
		function firstMissingQuestion() {
			if (!qHost) return null;
			var miss = null;
			qsa('[data-mns-q]', qHost).some(function (el) {
				var v = readQuestion(el);
				var empty = (Array.isArray(v) && !v.length) || v === '';
				if ((el.hasAttribute('data-required') && empty) || (questionOtherPicked(el) && !questionOtherText(el))) {
					miss = el;
					return true;
				}
				return false;
			});
			return miss;
		}
		form.addEventListener('change', function (e) {
			if (e.target && e.target.matches && e.target.matches('[data-mns-svc-check]')) renderQuestions();
		});

		function validateStep(n) {
			hideNotice();
			clearFlags();
			if (n === STEP.details) {
				var missQ = firstMissingQuestion();
				if (missQ) {
					var lbl = qs('.mns-field-block__label', missQ);
					var qName = lbl ? lbl.firstChild.textContent : '';
					return fail(questionOtherPicked(missQ) && !questionOtherText(missQ)
						? 'برای «سایر» در سؤال «' + qName + '» توضیح بنویسید.'
						: 'به سؤال «' + qName + '» پاسخ دهید.', missQ);
				}
			}
			if (catalogMode && n === STEP.svc) {
				if (!selectedSvcChecks().length) return fail('حداقل یک زیرخدمت را انتخاب کنید.', qs('[data-mns-primary-svcs]', form));
				if (isManualSelection() && shiftNote && shiftWrap && !shiftWrap.hidden && !shiftNote.value.trim()) {
					return fail('مدت یا شیفت را بنویسید.', shiftNote);
				}
				return true;
			}
			if (n === STEP.patient) {
				var mode = modeInput ? modeInput.value : 'self';
				if (mode === 'new') {
					if (!newPart('first')) return failPick('نام کاربر را وارد کنید.', qs('input[name="new_patient_first"]', form));
					if (!newPart('last')) return failPick('نام خانوادگی کاربر را وارد کنید.', qs('input[name="new_patient_last"]', form));
					if (!ageGroupInput || !ageGroupInput.value) return failPick('گروه سنی را انتخاب کنید.', qs('[data-mns-age-chips]', form));
					if (!patGenderInput || !patGenderInput.value) return failPick('جنسیت کاربر را انتخاب کنید.', qs('[data-mns-patient-gender-chips]', form));
					var own = qs('input[name="new_patient_phone"]', form);
					var call = qs('input[name="new_patient_call"]', form);
					if (own && own.value.trim() && !/^09\d{9}$/.test(normalizeIranMobile(own.value))) return failPick('شماره‌ی تماس بیمار معتبر نیست.', own);
					if (call && call.checked && !own.value.trim()) return failPick('برای تماس هماهنگی، شماره‌ی بیمار را وارد کنید.', own);
				}
				if (mode === 'saved' && (!patientIdInput || !patientIdInput.value)) return failPick('کاربر را انتخاب کنید.', qs('[data-mns-patient-cards]', form));
				if (mode === 'self' && qs('[data-mns-self-name]', form)) {
					var accFirst = qs('input[name="account_first_name"]', form);
					var accLast = qs('input[name="account_last_name"]', form);
					if (!accFirst.value.trim()) return fail('نام خود را وارد کنید.', accFirst);
					if (!accLast.value.trim()) return fail('نام خانوادگی خود را وارد کنید.', accLast);
				}
				var phone = qs('input[name="phone"]', form);
				if (!phone || !phone.value || phone.value.replace(/\s/g, '').length < 11) return failPick('شماره تماس معتبر وارد کنید.', phone);
				/* Red availability is re-checked on Continue via gateStep1Availability (forced AJAX + reasons). */
				if (!provSelect || !provSelect.value) return fail('استان را انتخاب کنید.', provSelect);
				if (!citySelect || !citySelect.value) return fail('شهر را انتخاب کنید.', citySelect);
				if (areaNeeded() && !areaKey()) return fail('منطقه را انتخاب کنید.', areaDcardWrap && !areaDcardWrap.hidden ? areaDcardWrap : areaSelect);
				var manual = catalogMode && isManualSelection();
				if (isUrgent() && (!arriveBy || !arriveBy.value)) return fail('ساعت رسیدن پرستار را انتخاب کنید.', arriveBy);
				if (!manual && !isUrgent()) {
					if (dateValue && timeValue && timeValue.value && slotStarted(dateValue.value, timeValue.value)) {
						fillTimes();
						return fail('شروع این بازه گذشته است؛ زمان دیگری انتخاب کنید.', timeValue);
					}
					if (!dateValue || !dateValue.value) return fail('تاریخ مراجعه را انتخاب کنید.', dateInput);
					if (!timeValue || !timeValue.value) {
						return fail(
							timeValue && timeValue.options && timeValue.options.length <= 1
								? 'برای این روز زمانی موجود نیست؛ روز دیگری انتخاب کنید.'
								: 'بازه زمانی را انتخاب کنید.',
							timeValue
						);
					}
				}
				if (manual && shiftNote && shiftWrap && !shiftWrap.hidden && !shiftNote.value.trim()) {
					return fail('مدت یا شیفت را بنویسید.', shiftNote);
				}
				if (!genderInput || !genderInput.value) return fail('جنسیت پرستار را انتخاب کنید.', qs('[data-mns-nurse-gender-cards]', form));
				var addr = qs('textarea[name="address"]', form) || qs('input[name="address"]', form);
				if (!addr || !addr.value.trim()) return fail('آدرس را کامل‌تر بنویسید.', addr);
				return true;
			}
			if (n === STEP.details) return validateReview(catalogMode);
			if (n === STEP.review) return true;
			return true;
		}

		/* ---- Review step: service details (inside the review), repeat, phone verification ----------------- */
		function isRxRequired() {
			if (catalogMode) {
				return rxRequiredNames().length > 0;
			}
			return !!(serumTypeInput && rxTypes.indexOf(serumTypeInput.value) !== -1);
		}

		/** Names of currently selected services that require a prescription photo. */
		function rxRequiredNames() {
			if (!catalogMode) return [];
			var names = [];
			var seen = {};
			selectedSvcChecks().forEach(function (inp) {
				if (inp.getAttribute('data-requires-rx') !== '1') return;
				var id = String(inp.getAttribute('data-svc-id') || '');
				var name = '';
				var nameEl = inp.closest('label') && inp.closest('label').querySelector('.mns-ow-svc-check__name');
				if (nameEl) name = nameEl.textContent.trim();
				if (!name && id && serviceMap[id]) name = serviceMap[id].name || '';
				if (!name) name = id ? 'خدمت ' + id : '';
				if (!name || seen[name]) return;
				seen[name] = true;
				names.push(name);
			});
			return names;
		}

		var rxFileId = 0;
		var rxUploadBusy = false;
		var rxItems = []; /* { id, name, size, url } */
		var RX_MAX = parseInt((qs('[data-mns-upload]', form) || {}).getAttribute('data-mns-rx-max') || '5', 10) || 5;

		function hasRx() {
			return rxItems.some(function (it) {
				return !!it.id;
			}) || rxItems.length > 0;
		}

		function syncPrimaryRxId() {
			rxFileId = 0;
			for (var i = 0; i < rxItems.length; i++) {
				if (rxItems[i].id) {
					rxFileId = rxItems[i].id;
					break;
				}
			}
		}

		/* Service details are their own step now; kept as a no-op for the validators below. */
		function setDetailsOpen() {}

		function syncAllergy() {
			var yes = !!(allergyInput && allergyInput.value === 'yes');
			setCollapse(allergyCollapse, yes);
			if (!yes && allergyDetail) allergyDetail.value = '';
		}

		function syncRxTag() {
			var tag = qs('[data-mns-rx-tag]', form);
			if (!tag) return;
			var names = rxRequiredNames();
			var req = catalogMode ? names.length > 0 : isRxRequired();
			if (!req) {
				tag.textContent = 'اختیاری';
			} else if (catalogMode && names.length) {
				tag.textContent = names.length === 1
					? 'لازم برای «' + names[0] + '»'
					: 'لازم برای: ' + names.join('، ');
			} else {
				tag.textContent = 'برای این نوع سرم لازم است';
			}
			tag.classList.toggle('is-required', req);
			tag.title = req && names.length ? names.join('، ') : '';
		}

		function chipLabel(rootSel, value) {
			var hit = qsa('[data-value]', qs(rootSel, form) || document).filter(function (b) {
				return b.getAttribute('data-value') === value;
			})[0];
			return hit ? hit.textContent.trim() : '';
		}

		function stepperInput(name) {
			return name === 'serum' ? qtyInput : qs('[data-mns-rep-count]', form);
		}

		function setStepper(name, val) {
			var root = qs('[data-mns-stepper="' + name + '"]', form);
			if (!root) return;
			var min = parseInt(root.getAttribute('data-min'), 10) || 1;
			var max = parseInt(root.getAttribute('data-max'), 10) || 9;
			val = Math.max(min, Math.min(max, val));
			var disp = qs('[data-step-val]', root);
			if (disp) disp.textContent = toFaDigits(val);
			var hidden = stepperInput(name);
			if (hidden) hidden.value = String(val);
			qs('[data-step="plus"]', root).disabled = val >= max;
			qs('[data-step="minus"]', root).disabled = val <= min;
			updateSideSummary();
			if (step === STEP.review) fillReview();
		}

		function fmtMoney(n) {
			try {
				return new Intl.NumberFormat('fa-IR').format(n);
			} catch (eFmt) {
				return String(n);
			}
		}

		function faDate(d) {
			try {
				return new Intl.DateTimeFormat('fa-IR-u-ca-persian', { weekday: 'long', day: 'numeric', month: 'long', timeZone: 'UTC' }).format(d);
			} catch (eDate) {
				return d.toISOString().slice(0, 10);
			}
		}

		function updateRecurring() {
			var line = qs('[data-mns-rep-line]', form);
			var dates = qs('[data-mns-rep-dates]', form);
			var cost = qs('[data-mns-rep-cost]', form);
			var pattern = qs('[data-mns-rep-pattern]', form);
			if (!line || !dates || !cost) return;
			var count = parseInt((stepperInput('repeat') || {}).value, 10) || 2;
			var every = pattern && pattern.value === 'daily' ? 1 : pattern && pattern.value === 'every_other' ? 2 : 7;
			var base = dateValue ? dateValue.value : '';
			var list = [];
			if (/^\d{4}-\d{2}-\d{2}$/.test(base)) {
				var p = base.split('-');
				for (var i = 0; i < count; i++) list.push(new Date(Date.UTC(parseInt(p[0], 10), parseInt(p[1], 10) - 1, parseInt(p[2], 10) + i * every, 12)));
			}
			var when = timeValue && timeValue.value ? '، همه ' + timeLabelById(timeValue.value) : '';
			line.textContent = toFaDigits(count) + ' بار (با همین سفارش)' + when;
			dates.innerHTML = '';
			list.slice(0, 6).forEach(function (d, i) {
				var chip = document.createElement('span');
				chip.className = 'mns-recurring__date' + (i === 0 ? ' is-first' : '');
				chip.textContent = faDate(d);
				dates.appendChild(chip);
			});
			if (list.length > 6) {
				var more = document.createElement('span');
				more.className = 'mns-recurring__more';
				more.textContent = '+' + toFaDigits(list.length - 6) + ' بار دیگر';
				dates.appendChild(more);
			}
			var min = parseInt(form.getAttribute('data-mns-price-min'), 10) || 0;
			var max = parseInt(form.getAttribute('data-mns-price-max'), 10) || 0;
			cost.textContent = min && max
				? 'هزینه‌ی تقریبی هر بار ' + fmtMoney(min) + ' تا ' + fmtMoney(max) + ' · جمع ' + toFaDigits(count) + ' بار حدود ' + fmtMoney(min * count) + ' تا ' + fmtMoney(max * count) + ' تومان · پرداخت بعد از هر بار'
				: '';
		}

		/* Phone verification: only a phone that differs from the verified account number needs a code (mock). */
		var otpState = { sent: false, phone: '', timer: null, left: 0 };

		function phoneChanged() {
			var cur = normalizeIranMobile(phoneInput ? phoneInput.value : '');
			return !!(cur && verifiedPhone && cur !== verifiedPhone);
		}

		function otpDigits() {
			return qsa('[data-mns-otp-digit]', form);
		}

		function otpValue() {
			return otpDigits()
				.map(function (el) {
					return toLatinDigits(el.value);
				})
				.join('');
		}

		function stopOtpTimer() {
			if (otpState.timer) window.clearInterval(otpState.timer);
			otpState.timer = null;
		}

		function resetOtp() {
			stopOtpTimer();
			otpState.sent = false;
			otpState.phone = '';
			otpDigits().forEach(function (el) {
				el.value = '';
			});
			setCollapse(qs('[data-mns-otp-code-collapse]', form), false);
			var send = qs('[data-mns-otp-send]', form);
			var timer = qs('[data-mns-otp-timer]', form);
			if (send) {
				send.disabled = false;
				send.textContent = 'ارسال کد';
			}
			if (timer) timer.textContent = '';
		}

		function otpTick() {
			var send = qs('[data-mns-otp-send]', form);
			var timer = qs('[data-mns-otp-timer]', form);
			if (otpState.left <= 0) {
				stopOtpTimer();
				if (send) {
					send.disabled = false;
					send.textContent = 'ارسال دوباره';
				}
				if (timer) timer.textContent = '';
				return;
			}
			var m = Math.floor(otpState.left / 60);
			var sec = otpState.left % 60;
			if (timer) timer.textContent = 'ارسال دوباره تا ' + toFaDigits('0' + m + ':' + ('0' + sec).slice(-2));
			otpState.left -= 1;
		}

		function updateVerify() {
			var changed = phoneChanged();
			var shown = phoneInput ? phoneInput.value : '';
			qsa('[data-mns-verify-phone], [data-mns-otp-phone]', form).forEach(function (el) {
				el.textContent = shown;
			});
			setCollapse(qs('[data-mns-verify-ok-collapse]', form), !changed);
			setCollapse(qs('[data-mns-otp-collapse]', form), changed);
			if (otpState.sent && (!changed || otpState.phone !== normalizeIranMobile(shown))) resetOtp();
		}

		function verifyReady() {
			if (!phoneChanged()) return true;
			if (!otpState.sent) return fail('ابتدا «ارسال کد» را بزنید.', qs('[data-mns-otp-send]', form));
			if (otpValue().length !== 4) return fail('کد چهار رقمی را وارد کنید.', qs('[data-mns-otp-boxes]', form));
			return true;
		}

		function validateReview(skipSvcPick) {
			if (catalogMode) {
				if (!skipSvcPick && !selectedSvcChecks().length) return fail('حداقل یک زیرخدمت را انتخاب کنید.', qs('[data-mns-primary-svcs]', form));
				if (isRxRequired() && !hasRx()) {
					var rxNames = rxRequiredNames();
					var rxMsg = rxNames.length
						? (rxNames.length === 1
							? 'برای «' + rxNames[0] + '» عکس نسخه لازم است.'
							: 'برای این خدمت‌ها عکس نسخه لازم است: ' + rxNames.join('، '))
						: 'برای یکی از خدمت‌های انتخاب‌شده عکس نسخه لازم است.';
					return fail(rxMsg, qs('[data-mns-upload]', form));
				}
				return true;
			}
			if (!serumTypeInput || !serumTypeInput.value) {
				setDetailsOpen(true);
				return fail('نوع سرم را انتخاب کنید.', serumTypeInput);
			}
			if (!veinInput || !veinInput.value) {
				setDetailsOpen(true);
				return fail('دسترسی رگ را انتخاب کنید.', qs('[data-mns-vein-chips]', form));
			}
			if (!allergyInput || !allergyInput.value) {
				setDetailsOpen(true);
				return fail('سابقه‌ی حساسیت را انتخاب کنید.', qs('[data-mns-allergy-chips]', form));
			}
			if (allergyInput.value === 'yes' && (!allergyDetail || !allergyDetail.value.trim())) {
				setDetailsOpen(true);
				return fail('بنویسید به چه دارو یا ماده‌ای حساسیت دارید.', allergyDetail);
			}
			if (isRxRequired() && !hasRx()) {
				setDetailsOpen(true);
				return fail('برای «' + serumTypeInput.value + '» عکس نسخه لازم است.', qs('[data-mns-upload]', form));
			}
			return true;
		}

		function reviewTags() {
			var list = qs('[data-mns-review-svcs]', form);
			var box = qs('[data-mns-review-tags]', form);
			function tag(text, cls) {
				if (!box) return;
				var el = document.createElement('span');
				el.className = 'mns-review__tag' + (cls ? ' ' + cls : '');
				el.textContent = text;
				box.appendChild(el);
			}
			if (box) box.innerHTML = '';
			if (list) {
				list.innerHTML = '';
				if (catalogMode) {
					selectedSvcChecks().forEach(function (inp) {
						var id = inp.getAttribute('data-svc-id');
						var nm = serviceMap[id] ? serviceMap[id].name : '';
						if (!nm) return;
						var from = parseInt(inp.getAttribute('data-price-from') || '0', 10) || 0;
						var to = parseInt(inp.getAttribute('data-price-to') || '0', 10) || 0;
						var li = document.createElement('li');
						li.className = 'mns-rv__svc' + (inp.getAttribute('data-is-extra') === '1' ? ' is-extra' : '');
						var nameEl = document.createElement('span');
						nameEl.className = 'mns-rv__svc-name';
						nameEl.textContent = nm;
						if (inp.getAttribute('data-is-extra') === '1') {
							var badge = document.createElement('em');
							badge.className = 'mns-rv__svc-badge';
							badge.textContent = 'اضافه';
							nameEl.appendChild(document.createTextNode(' '));
							nameEl.appendChild(badge);
						}
						var priceEl = document.createElement('span');
						priceEl.className = 'mns-rv__svc-price';
						priceEl.textContent = from || to ? 'از ' + fmtMoney(from) + ' تا ' + fmtMoney(to) + ' تومان' : '';
						li.appendChild(nameEl);
						li.appendChild(priceEl);
						list.appendChild(li);
					});
				} else {
					var liLegacy = document.createElement('li');
					liLegacy.className = 'mns-rv__svc';
					var nmL = document.createElement('span');
					nmL.className = 'mns-rv__svc-name';
					nmL.textContent = serviceDetailSummary();
					liLegacy.appendChild(nmL);
					list.appendChild(liLegacy);
				}
			}
			if (catalogMode) {
				if (hasRx()) tag(rxItems.length > 1 ? toFaDigits(String(rxItems.length)) + ' عکس نسخه ضمیمه شد' : 'نسخه ضمیمه شد', 'is-ok');
				else if (isRxRequired()) tag('عکس نسخه لازم است', 'is-warn');
				return;
			}
			var vein = chipLabel('[data-mns-vein-chips]', veinInput ? veinInput.value : '');
			if (vein) tag('رگ ' + vein);
			var allergy = allergyInput ? allergyInput.value : '';
			if (allergy === 'yes') tag('حساسیت: ' + ((allergyDetail && allergyDetail.value.trim()) || 'مشخص نشده'), 'is-warn');
			else if (allergy === 'no') tag('بدون حساسیت دارویی', 'is-ok');
			else if (allergy) tag('سابقه‌ی حساسیت: نمی‌دانم', 'is-warn');
			if (hasRx()) tag(rxItems.length > 1 ? toFaDigits(String(rxItems.length)) + ' عکس نسخه ضمیمه شد' : 'نسخه ضمیمه شد', 'is-ok');
			else if (isRxRequired()) tag('عکس نسخه لازم است', 'is-warn');
		}

		function fillReview() {
			var box = qs('[data-mns-review]', form);
			if (!box) return;
			var phone = phoneInput ? phoneInput.value : '';
			var addr = (qs('textarea[name="address"]', form) || {}).value || '';
			var catLabel = form.getAttribute('data-mns-cat-label') || svcLabel;
			var titleEl = qs('[data-mns-review-title]', box);
			if (titleEl) titleEl.textContent = catLabel;
			var chipIco = wizard ? qs('.mns-owizard__svc-chip-ico', wizard) : null;
			var headIco = qs('.mns-rv__head-ico', box);
			if (chipIco && headIco && chipIco.innerHTML) headIco.innerHTML = chipIco.innerHTML;
			var vals = {
				patient: patientSummary() + (phone ? ' · ⁦' + phone + '⁩' : ''),
				service: catLabel + ' · ' + serviceDetailSummary(),
				headline: whenSummary(),
				time: whenSummary(),
				address: placeLabel() + (addr ? '، ' + addr : '') + (geoStore[geoCity()] ? ' · موقعیت روی نقشه ثبت شد' : ''),
				nurse: (window.mnsPreferredName && window.mnsPreferredName()) || genderNurseLabel(genderInput ? genderInput.value : '')
			};
			Object.keys(vals).forEach(function (k) {
				var el = qs('[data-mns-review-val="' + k + '"]', box);
				if (el) el.textContent = vals[k];
			});
			syncReviewPrice();
			reviewTags();
			qsa('[data-mns-review-edit]', box).forEach(function (btn) {
				if (btn.getAttribute('data-mns-bound')) return;
				btn.setAttribute('data-mns-bound', '1');
				btn.addEventListener('click', function () {
					var focusMap = {
						patient: '[data-mns-pick-change]',
						time: '[data-mns-date-hint]',
						address: 'textarea[name="address"]',
						nurse: '[data-mns-nurse-gender-cards]'
					};
					goStep(parseInt(btn.getAttribute('data-mns-review-edit'), 10) || 1, focusMap[btn.getAttribute('data-mns-review-focus')] || null);
				});
			});
			updateRecurring();
			updateVerify();
		}

/* place: province > city > (district only for cities that are divided into districts) */
		function placeCity() {
			return citySelect && citySelect.value && citySelect.options[citySelect.selectedIndex] ? citySelect.options[citySelect.selectedIndex].text : '';
		}
		var areaDcardValue = '';

		function isTehranCity() {
			return placeCity() === 'تهران' && provSelect && provSelect.value === 'THR';
		}
		function areaNeeded() {
			return !!(areaWrap && !areaWrap.hidden);
		}
		/* the key the availability rules know: the district, or the city itself when it has none */
		function areaKey() {
			if (!areaNeeded()) return placeCity();
			if (areaDcardWrap && !areaDcardWrap.hidden) return areaDcardValue || '';
			return areaSelect ? areaSelect.value || '' : '';
		}
		function placeComplete() {
			return !!(provSelect && provSelect.value && citySelect && citySelect.value && (!areaNeeded() || areaKey()));
		}
		function placeLabel() {
			var parts = [placeCity()];
			if (areaNeeded()) {
				if (areaDcardWrap && !areaDcardWrap.hidden && areaDcardValue) parts.push(areaDcardValue);
				else if (areaSelect && areaSelect.value && areaSelect.options[areaSelect.selectedIndex]) {
					parts.push(areaSelect.options[areaSelect.selectedIndex].text);
				}
			}
			return parts.join('، ');
		}
		function renderTehranDistrictCard(names, preferName) {
			if (!areaDcardWrap) return;
			areaDcardWrap.innerHTML = '';
			areaDcardValue = '';
			var card = document.createElement('div');
			card.className = 'mns-nvl__dcard';
			var head = document.createElement('div');
			head.className = 'mns-nvl__dhead';
			var titleWrap = document.createElement('span');
			titleWrap.className = 'mns-nvl__dtitle';
			var title = document.createElement('b');
			title.textContent = 'مناطق تهران';
			titleWrap.appendChild(title);
			var count = document.createElement('small');
			count.setAttribute('data-mns-area-count', '');
			count.textContent = toFaDigits('0') + ' از ' + toFaDigits(String(names.length));
			titleWrap.appendChild(count);
			head.appendChild(titleWrap);
			var chips = document.createElement('div');
			chips.className = 'mns-ncl__chips';
			function syncCount() {
				count.textContent = toFaDigits(areaDcardValue ? '1' : '0') + ' از ' + toFaDigits(String(names.length));
			}
			function selectName(name) {
				areaDcardValue = name;
				if (areaSelect) areaSelect.value = name;
				qsa('.mns-ncl__chip--pick', chips).forEach(function (c) {
					var on = c.getAttribute('data-value') === name;
					c.classList.toggle('is-selected', on);
					c.setAttribute('aria-pressed', on ? 'true' : 'false');
				});
				syncCount();
				fillTimes();
				scheduleAvailability();
				updateSideSummary();
			}
			card.appendChild(head);
			names.forEach(function (name, idx) {
				var chip = document.createElement('button');
				chip.type = 'button';
				chip.className = 'mns-ncl__chip mns-ncl__chip--pick';
				chip.setAttribute('data-value', name);
				chip.setAttribute('aria-pressed', 'false');
				chip.textContent = toFaDigits(String(idx + 1));
				chip.title = name;
				chip.addEventListener('click', function () {
					selectName(areaDcardValue === name ? '' : name);
				});
				chips.appendChild(chip);
			});
			card.appendChild(chips);
			areaDcardWrap.appendChild(card);
			syncCount();
			if (preferName && names.indexOf(preferName) !== -1) selectName(preferName);
		}
		function loadLocations(cb) {
			if (locations) {
				if (cb) cb();
				return;
			}
			var url = form.getAttribute('data-mns-locations');
			if (!url) {
				if (cb) cb();
				return;
			}
			fetch(url)
				.then(function (r) {
					if (!r.ok) throw new Error('http');
					return r.json();
				})
				.then(function (d) {
					locations = d;
					if (cb) cb();
				})
				.catch(function () {
					if (citySelect) citySelect.innerHTML = '<option value="">فهرست شهرها بارگذاری نشد؛ صفحه را دوباره باز کنید</option>';
					if (cb) cb();
				});
		}
		function fillCities(restore, done) {
			if (!citySelect || !provSelect) {
				if (done) done();
				return;
			}
			var code = provSelect.value;
			var preferCity = restore && restore.cityId != null ? String(restore.cityId) : '';
			var preferArea = restore && restore.area ? String(restore.area) : '';
			citySelect.innerHTML = '<option value="">' + (code ? 'در حال بارگذاری…' : 'ابتدا استان را انتخاب کنید') + '</option>';
			citySelect.disabled = !code;
			if (!restore) citySelect.dispatchEvent(new Event('change'));
			if (!code) {
				if (done) done();
				return;
			}
			loadLocations(function () {
				if (provSelect.value !== code) {
					if (done) done();
					return;
				}
				var prov = locations.provinces.filter(function (p) {
					return p.code === code;
				})[0];
				citySelect.innerHTML = '<option value="">انتخاب کنید</option>';
				((prov && prov.cities) || []).forEach(function (name, i) {
					var opt = document.createElement('option');
					opt.value = prov.ids && prov.ids[i] ? prov.ids[i] : name;
					opt.textContent = name;
					citySelect.appendChild(opt);
				});
				citySelect.disabled = false;
				if (preferCity) {
					citySelect.value = preferCity;
					if (!citySelect.value) {
						/* Fallback: match by city label when id drifted. */
						Array.prototype.some.call(citySelect.options, function (opt) {
							if (opt.textContent.trim() === preferCity) {
								citySelect.value = opt.value;
								return true;
							}
							return false;
						});
					}
				}
				if (restore) {
					fillAreas(preferArea);
					citySelect.dataset.mnsSkipArea = '1';
					citySelect.dispatchEvent(new Event('change', { bubbles: true }));
					if (done) done();
					return;
				}
				citySelect.dispatchEvent(new Event('change'));
				if (done) done();
			});
		}
		function fillAreas(preferArea) {
			if (!areaSelect || !citySelect) return;
			var names = districtMap[(provSelect ? provSelect.value : '') + '|' + placeCity()] || null;
			areaSelect.innerHTML = '<option value="">انتخاب کنید</option>';
			(names || []).forEach(function (a) {
				var opt = document.createElement('option');
				opt.value = a;
				opt.textContent = a;
				areaSelect.appendChild(opt);
			});
			if (areaWrap) areaWrap.hidden = !names;
			var tehran = !!(names && isTehranCity());
			if (areaSelectWrap) areaSelectWrap.hidden = tehran;
			if (areaDcardWrap) {
				areaDcardWrap.hidden = !tehran;
				if (tehran) renderTehranDistrictCard(names, preferArea || '');
				else areaDcardWrap.innerHTML = '';
			}
			if (!tehran) areaDcardValue = '';
			if (!tehran && preferArea) areaSelect.value = preferArea;
			areaSelect.required = !!names && !tehran;
			areaSelect.dispatchEvent(new Event('change'));
			scheduleAvailability();
		}

		var AV_ICON = {
			check: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>',
			clock: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>',
			alert: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/><path d="M12 9v4M12 17h.01"/></svg>',
			phone: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 18v-6a9 9 0 0 1 18 0v6"/><path d="M21 19a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2h3zM3 19a2 2 0 0 0 2 2h1a2 2 0 0 0 2-2v-3a2 2 0 0 0-2-2H3z"/></svg>'
		};

		function escHtml(str) {
			return String(str).replace(/[&<>"']/g, function (ch) {
				return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch];
			});
		}

		/* ---- Date + time -------------------------------------------------------------------------------
		 * A Jalali date field (persianDatepicker, theme "mns") and a time dropdown that lists only windows
		 * that can actually be booked: not already started, and with a nurse in the chosen area. */
		var nowBase = (function () {
			var m = /^(\d{4}-\d{2}-\d{2}) (\d{2}):(\d{2})$/.exec(form.getAttribute('data-mns-now') || '');
			return m ? { iso: m[1], minutes: parseInt(m[2], 10) * 60 + parseInt(m[3], 10), at: Date.now() } : null;
		})();

		/* Minutes since midnight in the business time zone: server time at page load + time elapsed since. */
		function nowMinutes() {
			return nowBase ? nowBase.minutes + Math.floor((Date.now() - nowBase.at) / 60000) : -1;
		}

		function toLatinDigits(str) {
			return String(str)
				.replace(/[۰-۹]/g, function (d) {
					return '۰۱۲۳۴۵۶۷۸۹'.indexOf(d);
				})
				.replace(/[٠-٩]/g, function (d) {
					return '٠١٢٣٤٥٦٧٨٩'.indexOf(d);
				});
		}

		function dayById(id) {
			return dateSlots.filter(function (d) {
				return d.id === id;
			})[0];
		}

		function dayByJ(value) {
			var key = toLatinDigits(value)
				.trim()
				.replace(/^(\d{4})\/(\d{1,2})\/(\d{1,2})$/, function (all, y, m, d) {
					return y + '/' + ('0' + m).slice(-2) + '/' + ('0' + d).slice(-2);
				});
			return dateSlots.filter(function (d) {
				return d.j === key;
			})[0];
		}

		function slotStart(slot) {
			return (parseInt(String(slot.id).split('-')[0], 10) || 0) * 60;
		}

		/* A window that has begun today can no longer be booked. */
		function slotStarted(dayId, slotId) {
			if (!nowBase || !dayId) return false;
			if (dayId < nowBase.iso) return true;
			return dayId === nowBase.iso && slotStart({ id: slotId }) <= nowMinutes();
		}

		function validSlots(day, area) {
			var allowed = (availability.yellow_areas || []).indexOf(area) !== -1 ? availability.alt_slots || [] : null;
			return timeSlots.filter(function (t) {
				if (t.disabled) return false;
				if (allowed && allowed.indexOf(t.id) === -1) return false;
				if (day && slotStarted(day.id, t.id)) return false;
				return true;
			});
		}

		function setTimeSlot(id) {
			if (!timeValue) return;
			timeValue.value = id || '';
			timeValue.dispatchEvent(new Event('change', { bubbles: true }));
		}

		function fillTimes(preferId) {
			if (!timeValue) return;
			var day = dayById(dateValue ? dateValue.value : '');
			var area = areaKey();
			var list = day ? validSlots(day, area) : [];
			var keep = preferId || timeValue.value;
			timeValue.innerHTML = '';
			var ph = document.createElement('option');
			ph.value = '';
			ph.textContent = !day ? 'ابتدا تاریخ را انتخاب کنید' : (list.length ? 'انتخاب کنید' : 'برای این روز زمانی نیست');
			timeValue.disabled = !day;
			timeValue.appendChild(ph);
			list.forEach(function (t) {
				var opt = document.createElement('option');
				opt.value = t.id;
				opt.textContent = mnsSlotOptionLabel(t.id);
				timeValue.appendChild(opt);
			});
			var pick = list.filter(function (t) {
				return t.id === keep;
			})[0];
			/* No default slot — leave empty until the patient picks one. */
			setTimeSlot(pick ? pick.id : '');
		}

		function pickerOf() {
			var $ = window.jQuery;
			return $ && $.fn && $.fn.persianDatepicker && dateInput ? $(dateInput).data('persianDatepicker') : null;
		}

		/* Point the open/closed calendar at `j` (Jalali Y/m/d) so its highlight matches the field. */
		function syncPicker(j) {
			var picker = pickerOf();
			if (!picker) return;
			picker.options.selectedDate = j;
			picker.persianDate = picker.now().parse(j);
			picker.persianDate.formatDate = picker.options.formatDate;
			picker.render();
		}

		function setDay(day, preferTime) {
			if (!day || !dateValue) return;
			dateValue.value = day.id;
			dateLabel = day.label;
			customDateLabel = '';
			if (dateInput) dateInput.value = day.j;
			if (dateHint) dateHint.textContent = day.label;
			syncPicker(day.j);
			fillTimes(preferTime);
			updateSideSummary();
		}

		/* One of the preferred nurse's free times was pressed. */
		if (form) {
			form.addEventListener('mns:pick-when', function (e) {
				var day = e.detail ? dayById(e.detail.date) : null;
				if (!day) return;
				setDay(day, e.detail.slot);
				scheduleAvailability();
				scheduleSaveDraft();
			});
		}

		function initJalaliPicker() {
			var $ = window.jQuery;
			if (!dateInput || !dateSlots.length) return;
			if (!$ || !$.fn || !$.fn.persianDatepicker) {
				dateInput.readOnly = false; /* no picker available: typed, validated date */
				return;
			}
			var arrow = function (d) {
				return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="' + d + '"/></svg>';
			};
			$(dateInput).persianDatepicker({
				theme: 'mns',
				formatDate: 'YYYY/0M/0D',
				startDate: dateSlots[0].j,
				endDate: dateSlots[dateSlots.length - 1].j,
				cellWidth: 38,
				cellHeight: 34,
				fontSize: 13,
				closeOnBlur: false,
				calendarPosition: { x: 0, y: 6 },
				prevArrow: arrow('m9 6 6 6-6 6'),
				nextArrow: arrow('m15 6-6 6 6 6'),
				onShow: function (calendar) {
					var host = dateInput.closest('[data-mns-date-anchor]') || dateInput.closest('.arp-field-block__control') || dateInput;
					var rect = host.getBoundingClientRect();
					/* The library positions the calendar relative to the INPUT (which sits after the icon inside the control),
					   so offsets must be measured from the input, not from the control, or the box drifts sideways/overlaps. */
					var inRect = dateInput.getBoundingClientRect();
					var w = Math.round(rect.width);
					calendar.outerWidth(w);
					var maxLeft = document.documentElement.clientWidth - w - 8;
					var left = Math.max(8, Math.min(rect.left, maxLeft));
					this.calendarPosition.x = left - inRect.left;
					this.calendarPosition.y = rect.bottom - inRect.bottom + 6;
					/* The library's own offsets drift with page scroll, so place the box in absolute page coordinates:
					   same left edge and width as the control, 6px below it (desktop and phone). */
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
					this.selectedDate = dateInput.value;
					dateInput.dispatchEvent(new Event('change', { bubbles: true }));
				}
			});
			syncPicker(dateInput.value);
		}

		function initDateTime() {
			if (!dateSlots.length) return;
			/* No default day: the patient picks it. Until then the time list only says so. */
			if (dateValue) dateValue.value = '';
			if (dateInput) dateInput.value = '';
			if (dateHint) dateHint.textContent = '';
			fillTimes();
			initJalaliPicker();
			if (dateInput && !dateValue.value) {
				dateInput.value = '';
				/* The calendar library reads its month from the field; an empty field leaves it without a date
				   («undefined» cells). Point it at the first bookable month without selecting a day. */
				var picker = pickerOf();
				if (picker) {
					picker.persianDate = picker.now().parse(dateSlots[0].j);
					picker.persianDate.formatDate = picker.options.formatDate;
					picker.render();
				}
			}
			/* The page may stay open across a window's start: drop it from the list as soon as it begins. */
			window.setInterval(function () {
				var day = dateValue ? dateValue.value : '';
				if (!day || !timeValue) return;
				var stale = Array.prototype.some.call(timeValue.options, function (o) {
					return o.value && slotStarted(day, o.value);
				});
				if (stale) {
					fillTimes();
					scheduleAvailability();
				}
			}, 30000);
		}

		/* Availability messages now surface on Continue (notice), not as an inline gender box. */
		function hideAvailBox() {
			if (availGenderBox) {
				availGenderBox.hidden = true;
				availGenderBox.innerHTML = '';
			}
		}

		function renderGenderBlock() {
			hideAvailBox();
		}

		function renderLiveAvail() {
			hideAvailBox();
		}

		/* Tell the user which gender has no nurse in the chosen area before they commit to it. */
		function markGenderAvailability(area) {
			var redMap = availability.red_area_gender || {};
			qsa('[data-mns-nurse-gender-cards] [data-value]', form).forEach(function (card) {
				var off = !!(area && redMap[area] && redMap[area] === card.getAttribute('data-value'));
				var note = qs('[data-mns-gender-note]', card);
				card.classList.toggle('is-unavailable', off);
				if (note) note.hidden = !off;
			});
		}

		var availReqSeq = 0;
		var availGateBusy = false;

		function availScopeParams() {
			var live = form.getAttribute('data-mns-live') === '1';
			var restBase = form.getAttribute('data-mns-rest-url') || (window.mnsPublic && window.mnsPublic.restUrl) || '';
			var restNonce = form.getAttribute('data-mns-rest-nonce') || (window.mnsPublic && window.mnsPublic.restNonce) || '';
			var area = areaKey();
			var gender = genderInput ? genderInput.value : '';
			var cityId = citySelect && citySelect.value ? parseInt(citySelect.value, 10) : 0;
			var areaVal = areaKey();
			var districtNo = 0;
			if (areaVal) {
				var dm = String(areaVal).match(/(\d+)/);
				districtNo = dm ? parseInt(dm[1], 10) : 0;
			}
			var date = dateValue ? dateValue.value : '';
			var slot = timeValue ? timeValue.value : '';
			var prov = provSelect ? provSelect.value : '';
			var svcId = (qs('[data-mns-service-id]', form) || {}).value || '';
			var svcSlug = form.getAttribute('data-mns-service-slug') || '';
			var svcIds = selectedItems()
				.map(function (it) {
					return it.service_id;
				})
				.filter(Boolean);
			if (!svcIds.length && svcId) svcIds = [parseInt(svcId, 10)];
			var scope = {
				live: live,
				restBase: restBase,
				restNonce: restNonce,
				area: area,
				gender: gender,
				cityId: cityId,
				districtNo: districtNo,
				date: date,
				slot: slot,
				prov: prov,
				svcId: svcId,
				svcSlug: svcSlug,
				svcIds: svcIds,
				manual: (catalogMode && isManualSelection()) || isUrgent()
			};
			/* «همان پرستار» (preferred-nurse.js) asks about the same services, place and time. */
			form.dispatchEvent(new CustomEvent('mns:scope', { detail: { services: svcIds, prov: prov, city: cityId, district: districtNo, date: date, slot: slot, urgent: isUrgent(), manual: !!(catalogMode && isManualSelection()) } }));
			return scope;
		}

		function applyAvailResult(st, message, alts, reasons) {
			availState = st || 'idle';
			if (st === 'manual') {
				if (availGenderBox) availGenderBox.hidden = true;
				if (step1Next) step1Next.disabled = false;
				return;
			}
			renderLiveAvail(st, message || '', alts || [], reasons || []);
			/* Keep Continue enabled so a forced AJAX diagnose can still run on click. */
			if (step1Next) step1Next.disabled = false;
		}

		/**
		 * Live A-13 check. Returns a Promise resolving to {state, message, reasons, alt, ok}.
		 * @param {{force?:boolean, skipSnapshot?:boolean}} opts
		 */
		function fetchAvailability(opts) {
			opts = opts || {};
			var p = availScopeParams();
			if (!p.live || !p.restBase || !p.restNonce) {
				var redMap = availability.red_area_gender || {};
				var red = !!(p.area && p.gender && redMap[p.area] && redMap[p.area] === p.gender);
				markGenderAvailability(p.area);
				renderGenderBlock(red ? p.area : '', red ? p.gender : '');
				availState = red ? 'red' : 'idle';
				if (step1Next) step1Next.disabled = red;
				return Promise.resolve({
					ok: true,
					state: availState,
					message: red ? 'پرستار با جنسیت انتخابی شما موجود نیست.' : '',
					reasons: red ? [{ code: 'gender', message: 'پرستار با جنسیت انتخابی شما موجود نیست.' }] : [],
					alt: []
				});
			}
			if (p.manual) {
				availState = 'manual';
				if (availGenderBox) availGenderBox.hidden = true;
				if (step1Next) step1Next.disabled = false;
				return Promise.resolve({ ok: true, state: 'manual', message: '', reasons: [], alt: [] });
			}
			if (!p.prov || !p.cityId || !p.date || !p.slot || !p.gender || !p.svcIds.length) {
				availState = 'idle';
				if (availGenderBox) availGenderBox.hidden = true;
				if (step1Next) step1Next.disabled = false;
				return Promise.resolve({ ok: true, state: 'idle', message: '', reasons: [], alt: [] });
			}
			/* Instant local red from snapshot flags when possible (UX only). Forced Continue always hits the server for reasons. */
			if (
				!opts.force &&
				!opts.skipSnapshot &&
				snapReady &&
				snapData &&
				snapshotSaysRed(p.prov, p.cityId, p.districtNo, p.gender, p.date, p.slot, p.svcIds)
			) {
				var snapReasons = snapshotDiagnoseReasons(p.prov, p.cityId, p.districtNo, p.gender);
				var snapMsg =
					(snapReasons[0] && snapReasons[0].message) ||
					'برای این منطقه یا جنسیت پرستار نداریم. با پشتیبانی تماس بگیرید.';
				availState = 'red';
				renderLiveAvail('red', snapMsg, [], snapReasons);
				if (step1Next) step1Next.disabled = false;
				return Promise.resolve({
					ok: true,
					state: 'red',
					message: snapMsg,
					reasons: snapReasons,
					alt: []
				});
			}
			var seq = ++availReqSeq;
			var url =
				p.restBase.replace(/\/$/, '') +
				'/availability/check?_envelope=1&service=' +
				encodeURIComponent(p.svcSlug || p.svcId) +
				'&service_ids=' +
				encodeURIComponent(p.svcIds.join(',')) +
				'&prov=' +
				encodeURIComponent(p.prov) +
				'&city_id=' +
				encodeURIComponent(String(p.cityId)) +
				'&district=' +
				encodeURIComponent(String(p.districtNo)) +
				'&date=' +
				encodeURIComponent(p.date) +
				'&slot=' +
				encodeURIComponent(p.slot) +
				'&gender=' +
				encodeURIComponent(p.gender);
			return fetch(url, {
				method: 'GET',
				credentials: 'same-origin',
				headers: { 'X-WP-Nonce': p.restNonce }
			})
				.then(function (r) {
					return r.json();
				})
				.then(function (raw) {
					var body = unwrapMns(raw);
					if (seq !== availReqSeq && !opts.force) {
						return { ok: false, stale: true, state: availState, message: '', reasons: [], alt: [] };
					}
					if (!body || !body.ok || !body.data) {
						availState = 'soft';
						var softMsg =
							(body && body.error && body.error.message) ||
							'بررسی موجودی موقتاً ممکن نیست؛ می‌توانید ادامه دهید.';
						renderLiveAvail('yellow', softMsg);
						if (step1Next) step1Next.disabled = false;
						return { ok: false, state: 'soft', message: softMsg, reasons: [], alt: [] };
					}
					var st = body.data.state || 'idle';
					applyAvailResult(st, body.data.message || '', body.data.alt || [], body.data.reasons || []);
					return {
						ok: true,
						state: st,
						message: body.data.message || '',
						reasons: body.data.reasons || [],
						alt: body.data.alt || []
					};
				})
				.catch(function () {
					if (seq !== availReqSeq && !opts.force) {
						return { ok: false, stale: true, state: availState, message: '', reasons: [], alt: [] };
					}
					availState = 'soft';
					var softMsg = 'بررسی موجودی موقتاً ممکن نیست؛ می‌توانید ادامه دهید.';
					renderLiveAvail('yellow', softMsg);
					if (step1Next) step1Next.disabled = false;
					return { ok: false, state: 'soft', message: softMsg, reasons: [], alt: [] };
				});
		}

		function runAvailability() {
			fetchAvailability({ force: false });
		}

		function scheduleAvailability() {
			if (availTimer) window.clearTimeout(availTimer);
			availTimer = window.setTimeout(runAvailability, 300);
		}

		/* ---- the place on the map ---- */
		/* province capitals: where the map opens before a place exists */
		var GEO_CAPITALS = {
			ABZ: [35.8355, 50.9915, 'کرج'], ADL: [38.2498, 48.2933, 'اردبیل'], EAZ: [38.08, 46.2919, 'تبریز'], WAZ: [37.5498, 45.0786, 'ارومیه'],
			BHR: [28.9234, 50.8203, 'بوشهر'], CHB: [32.3256, 50.8644, 'شهرکرد'], FRS: [29.5918, 52.5837, 'شیراز'], GIL: [37.2808, 49.5832, 'رشت'],
			GLS: [36.8427, 54.4439, 'گرگان'], HDN: [34.7983, 48.5148, 'همدان'], HRZ: [27.1832, 56.2666, 'بندرعباس'], ILM: [33.6374, 46.4227, 'ایلام'],
			ESF: [32.6546, 51.668, 'اصفهان'], KRN: [30.2839, 57.0834, 'کرمان'], KRH: [34.3142, 47.065, 'کرمانشاه'], NKH: [37.475, 57.329, 'بجنورد'],
			RKH: [36.2605, 59.6168, 'مشهد'], SKH: [32.8663, 59.2211, 'بیرجند'], KHZ: [31.3183, 48.6706, 'اهواز'], KBD: [30.6682, 51.588, 'یاسوج'],
			KRD: [35.3144, 46.9923, 'سنندج'], LRS: [33.4878, 48.3558, 'خرم‌آباد'], MKZ: [34.0917, 49.6892, 'اراک'], MZN: [36.5633, 53.0601, 'ساری'],
			GZN: [36.2688, 50.0041, 'قزوین'], QHM: [34.6416, 50.8746, 'قم'], SMN: [35.5769, 53.3953, 'سمنان'], SBN: [29.4963, 60.8629, 'زاهدان'],
			THR: [35.6892, 51.389, 'تهران'], YZD: [31.8974, 54.3569, 'یزد'], ZJN: [36.6764, 48.4963, 'زنجان']
		};
		function geoCity() {
			var v = citySelect ? parseInt(citySelect.value || '0', 10) : 0;
			return v > 0 ? String(v) : '';
		}
		function geoAddress() {
			return ((qs('textarea[name="address"]', form) || {}).value || '').trim();
		}
		/* the same address written with other spaces, commas or Arabic letters is the same address */
		function sameAddress(a, b) {
			function norm(v) {
				return String(v || '').replace(/ي/g, 'ی').replace(/ك/g, 'ک').replace(/[\s\u200c،,.\-ـ]+/g, '');
			}
			return norm(a) === norm(b);
		}
		/* undefined: nothing to say · null: removed · {lat, lng}: send it */
		function geoPayload() {
			var entry = geoStore ? geoStore[geoCity()] : undefined;
			return entry ? { lat: entry.lat, lng: entry.lng } : entry;
		}
		function geoFromDraft(saved) {
			if (!saved || typeof saved !== 'object') return;
			Object.keys(saved).forEach(function (city) {
				var e = saved[city];
				if (e === null) geoStore[city] = null;
				else if (e && isFinite(e.lat) && isFinite(e.lng)) geoStore[city] = { lat: Number(e.lat), lng: Number(e.lng), address: String(e.address || '') };
			});
		}
		function renderGeo() {
			if (!geoRoot) return;
			var city = geoCity();
			var entry = city ? geoStore[city] : null;
			var state = !city ? 'nocity' : (entry ? 'set' : 'empty');
			geoRoot.setAttribute('data-state', state);
			qs('[data-mns-geo-title]', geoRoot).textContent = state === 'set' ? 'موقعیت ثبت شد' : (state === 'empty' ? 'هنوز موقعیتی ثبت نشده' : 'ابتدا استان و شهر را انتخاب کنید');
			qs('[data-mns-geo-sub]', geoRoot).textContent = state === 'set'
				? (geoSaveNote || 'برای سفارش‌های بعدی هم نگه داشته می‌شود.')
				: 'پرستار با آن زودتر شما را پیدا می‌کند.';
			qsa('[data-mns-geo-open]', geoRoot).forEach(function (btn) { btn.disabled = !city; });
			qs('[data-mns-geo-open="locate"]', geoRoot).hidden = state === 'set';
			qs('[data-mns-geo-map-label]', geoRoot).textContent = state === 'set' ? 'دیدن و ویرایش' : 'انتخاب روی نقشه';
			qs('[data-mns-geo-remove]', geoRoot).hidden = state !== 'set';
			var now = geoAddress();
			qs('[data-mns-geo-moved]', geoRoot).hidden = !(entry && entry.address && now && !sameAddress(entry.address, now));
		}
		/* Saved to the account at once (when there is an address to save with it), and again with the order. */
		function geoSaveAccount() {
			if (!geoAddress()) return;
			var sent = persistAccountGeo();
			if (!sent) return;
			sent.then(function (ok) {
				geoSaveNote = ok ? '' : 'روی این دستگاه نگه داشته شد؛ با ثبت سفارش در حساب ذخیره می‌شود.';
				renderGeo();
			});
		}
		function geoChanged() {
			geoSaveNote = '';
			renderGeo();
			onFormEdit();
			geoSaveAccount();
		}
		if (geoRoot && geoDialog) {
			geoRoot.addEventListener('click', function (e) {
				var btn = e.target.closest('button');
				if (!btn || btn.disabled) return;
				var city = geoCity();
				if (!city) return;
				if (btn.hasAttribute('data-mns-geo-remove')) {
					geoStore[city] = null;
					geoChanged();
					return;
				}
				if (btn.hasAttribute('data-mns-geo-keep')) {
					if (geoStore[city]) geoStore[city].address = geoAddress();
					geoChanged();
					return;
				}
				if (!btn.hasAttribute('data-mns-geo-open') || !window.MNSMapPicker) return;
				if (!geoPicker) geoPicker = window.MNSMapPicker(geoDialog);
				var entry = geoStore[city] || null;
				var capital = GEO_CAPITALS[provSelect ? provSelect.value : ''] || GEO_CAPITALS.THR;
				geoPicker.open({
					center: [capital[0], capital[1]],
					zoom: placeCity() === capital[2] ? 13 : 9,
					city: placeCity(),
					point: entry,
					locate: btn.getAttribute('data-mns-geo-open') === 'locate',
					onConfirm: function (point) {
						geoStore[city] = { lat: point.lat, lng: point.lng, address: geoAddress() };
						geoChanged();
					}
				});
			});
			if (citySelect) citySelect.addEventListener('change', function () {
				geoSaveNote = '';
				window.setTimeout(renderGeo, 0); /* after the address of that city is put back */
			});
			var geoAddr = qs('textarea[name="address"]', form);
			if (geoAddr) {
				geoAddr.addEventListener('input', renderGeo);
				geoAddr.addEventListener('change', function () {
					/* a place picked before the address was written belongs to what is written first */
					var entry = geoStore[geoCity()];
					if (entry && !entry.address) {
						entry.address = geoAddress();
						scheduleSaveDraft();
					}
					renderGeo();
				});
			}
		}

		function persistAccountGeo() {
			var live = form.getAttribute('data-mns-live') === '1';
			var restBase = form.getAttribute('data-mns-rest-url') || (window.mnsPublic && window.mnsPublic.restUrl) || '';
			var restNonce = form.getAttribute('data-mns-rest-nonce') || (window.mnsPublic && window.mnsPublic.restNonce) || '';
			if (!live || !restBase || !restNonce || !provSelect || !provSelect.value || !citySelect || !citySelect.value) return null;
			var cityId = parseInt(citySelect.value, 10);
			if (isNaN(cityId) || cityId <= 0) return null;
			var body = {
				prov: provSelect.value,
				city_id: cityId,
				area: areaKey(),
				address: (qs('textarea[name="address"]', form) || {}).value || ''
			};
			var place = geoPayload();
			if (place !== undefined) body.location = place;
			return fetch(restBase.replace(/\/$/, '') + '/patient/geo?_envelope=1', {
				method: 'POST',
				credentials: 'same-origin',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': restNonce
				},
				body: JSON.stringify(body)
			}).then(function (r) {
				return r.json();
			}).then(function (raw) {
				var res = unwrapMns(raw);
				return !!(res && res.ok);
			}).catch(function () {
				return false; /* the order carries it again */
			});
		}

		function advanceFromPatientStep(nextStep) {
			gateStep1Availability().then(function (ok) {
				if (!ok) return;
				persistAccountGeo();
				goStep(nextStep != null ? nextStep : STEP.details);
			});
		}

		function setStep1NextBusy(busy) {
			availGateBusy = !!busy;
			var btns = qsa('[data-mns-step-1-next]', form);
			if (mobContinue && step === STEP.patient) btns.push(mobContinue);
			btns.forEach(function (btn) {
				if (!btn) return;
				if (busy) {
					btn.setAttribute('data-mns-avail-busy', '1');
					btn.classList.add('is-loading');
					btn.disabled = true;
					btn.setAttribute('aria-busy', 'true');
				} else {
					btn.removeAttribute('data-mns-avail-busy');
					btn.classList.remove('is-loading');
					btn.disabled = false;
					btn.removeAttribute('aria-busy');
				}
			});
		}

		/**
		 * On Continue from step 1: force AJAX diagnose before advancing.
		 * @returns {Promise<boolean>}
		 */
		function gateStep1Availability() {
			if ((catalogMode && isManualSelection()) || isUrgent()) {
				return Promise.resolve(true);
			}
			var p = availScopeParams();
			if (!p.live) {
				return Promise.resolve(availState !== 'red');
			}
			setStep1NextBusy(true);
			return fetchAvailability({ force: true, skipSnapshot: true })
				.then(function (res) {
					setStep1NextBusy(false);
					if (!res) return false;
					/* «yellow» = nobody for this time (others may be free): the final submit would refuse it too. */
					if (res.ok && (res.state === 'red' || res.state === 'yellow')) {
						return showAvailFieldErrors(res);
					}
					return true;
				})
				.catch(function () {
					setStep1NextBusy(false);
					return true;
				});
		}

		function dayOffsetFromToday(iso) {
			var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(iso || ''));
			if (!m || !nowBase || !nowBase.iso) return -1;
			var a = nowBase.iso.split('-').map(function (x) {
				return parseInt(x, 10);
			});
			var t0 = Date.UTC(a[0], a[1] - 1, a[2]);
			var t1 = Date.UTC(parseInt(m[1], 10), parseInt(m[2], 10) - 1, parseInt(m[3], 10));
			return Math.round((t1 - t0) / 86400000);
		}

		function snapshotSaysRed(prov, cityId, districtNo, gender, date, slot, svcIds) {
			if (!snapData || !snapData.regions) return false;
			var restricted = (snapData.svc_restricted || []).map(function (id) {
				return parseInt(id, 10);
			});
			for (var i = 0; i < svcIds.length; i++) {
				if (restricted.indexOf(parseInt(svcIds[i], 10)) !== -1) {
					return false; /* restricted services: keep live A-13 */
				}
			}
			var key = String(prov) + ':' + String(cityId) + ':' + String(districtNo);
			var gmap = snapData.regions[key] && snapData.regions[key][gender];
			if (!gmap) return true;
			var off = dayOffsetFromToday(date);
			if (off < 0 || off >= (snapData.horizon || 0)) return false;
			var mask = gmap[String(off)];
			if (mask === undefined || mask === null) return true;
			var slots = snapData.slots || [];
			var si = slots.indexOf(slot);
			if (si < 0) return false;
			return (parseInt(mask, 10) & (1 << si)) === 0;
		}

		/** Local reason hints from snapshot coverage flags (before live A-13 confirms). */
		function snapshotDiagnoseReasons(prov, cityId, districtNo, gender) {
			if (!snapData || !snapData.flags) return [];
			var key = String(prov) + ':' + String(cityId) + ':' + String(districtNo);
			var f = snapData.flags[key];
			if (!f) {
				if (snapData.flags_complete) {
					return [{ code: 'geo', message: 'پرستار در موقعیت جغرافیایی شما موجود نیست.' }];
				}
				return [];
			}
			if (!f.any) {
				return [{ code: 'geo', message: 'پرستار در موقعیت جغرافیایی شما موجود نیست.' }];
			}
			if (gender && !f[gender]) {
				return [{ code: 'gender', message: 'پرستار با جنسیت انتخابی شما موجود نیست.' }];
			}
			return [{ code: 'schedule', message: 'در تاریخ و شیفت انتخابی پرستار موجود نیست.' }];
		}

		function fetchAvailabilitySnapshot() {
			var liveSnap = form.getAttribute('data-mns-live') === '1';
			var restBaseSnap = form.getAttribute('data-mns-rest-url') || (window.mnsPublic && window.mnsPublic.restUrl) || '';
			var restNonceSnap = form.getAttribute('data-mns-rest-nonce') || (window.mnsPublic && window.mnsPublic.restNonce) || '';
			if (!liveSnap || !restBaseSnap || !restNonceSnap) return;
			var url = restBaseSnap.replace(/\/$/, '') + '/availability/snapshot?_envelope=1';
			fetch(url, {
				method: 'GET',
				credentials: 'same-origin',
				headers: { 'X-WP-Nonce': restNonceSnap, 'Cache-Control': 'no-store' }
			})
				.then(function (r) {
					return r.json();
				})
				.then(function (raw) {
					var body = unwrapMns(raw);
					if (!body || !body.ok || !body.data) return;
					snapData = body.data;
					snapReady = true;
					scheduleAvailability();
				})
				.catch(function () {
					/* keep live A-13 */
				});
		}

		function scheduleSnapshotIdle() {
			var run = function () {
				fetchAvailabilitySnapshot();
			};
			var start = function () {
				if (typeof window.requestIdleCallback === 'function') {
					window.requestIdleCallback(run, { timeout: 4000 });
				} else {
					window.setTimeout(run, 800);
				}
			};
			if (document.readyState === 'complete') start();
			else window.addEventListener('load', start);
		}

		hideAvailBox();

		/* Smooth expand/collapse: .mns-collapse animates grid rows 0fr <-> 1fr (see CSS); inert keeps hidden content out of tab order. */
		function setCollapse(el, open) {
			if (!el) return;
			el.classList.toggle('is-open', open);
			if ('inert' in el) el.inert = !open;
		}

		/* "Who is it for?": a known answer is one summary line; the button opens/closes the full list. */
		function setPickOpen(open) {
			if (!pickEdit) return;
			var wasOpen = pickEdit.classList.contains('is-open');
			setCollapse(pickEdit, open);
			if (pickChange) {
				pickChange.setAttribute('aria-expanded', open ? 'true' : 'false');
				var lbl = qs('[data-mns-pick-change-label]', pickChange);
				if (lbl) lbl.textContent = open ? 'بستن' : 'تغییر';
			}
			if (open && !wasOpen) {
				var target = qs('[data-mns-patient-card].is-selected', pickEdit) || qs('[data-mns-patient-card]', pickEdit);
				if (target) target.focus({ preventScroll: true });
			}
			if (!open && pickChange && pickEdit.contains(document.activeElement)) pickChange.focus({ preventScroll: true });
		}

function updatePick() {
			var nameEl = qs('[data-mns-pick-name]', form);
			var tagEl = qs('[data-mns-pick-tag]', form);
			var phoneEl = qs('[data-mns-pick-phone]', form);
			var phoneInput = qs('input[name="phone"]', form);
			var callPhone = patientCallPhone();
			if (phoneEl && phoneInput) phoneEl.textContent = callPhone || phoneInput.value || '';
			var warn = qs('[data-mns-phone-warn]', form);
			if (warn) warn.hidden = !callPhone;
			var hint = qs('[data-mns-pick-hint]', form);
			if (hint) hint.textContent = hint.getAttribute(callPhone ? 'data-patient' : 'data-self');
			var mode = modeInput ? modeInput.value : 'self';
			var card = qs('[data-mns-patient-card].is-selected', form);
			var name = '';
			var tag = '';
			if (mode === 'self') {
				name = card ? ((card.querySelector('.mns-patient-cards__meta') || {}).textContent || '').trim() : '';
				tag = name ? 'خودم' : '';
				if (!name) name = 'خودم';
			} else if (mode === 'saved') {
				name = card ? ((card.querySelector('strong') || {}).textContent || '').trim() : '';
			}
			if (nameEl && name) nameEl.textContent = name;
			if (tagEl) tagEl.textContent = tag ? '· ' + tag : '';
		}

		form.addEventListener('click', function (e) {
			if (e.target.closest && e.target.closest('[data-mns-step-next]')) return;
			clearFlags();
		});

		/* The number that will be called instead of the account's: a patient with «call this number» ticked. */
		function patientCallPhone() {
			var mode = modeInput ? modeInput.value : 'self';
			if (mode === 'new') {
				var box = qs('input[name="new_patient_call"]', form);
				var own = qs('input[name="new_patient_phone"]', form);
				return box && box.checked && own && normalizeIranMobile(own.value).length === 11 ? own.value : '';
			}
			if (mode === 'saved') {
				var card = qs('[data-mns-patient-card].is-selected', form);
				return card ? card.getAttribute('data-call-phone') || '' : '';
			}
			return '';
		}
		qsa('input[name="new_patient_phone"], input[name="new_patient_call"]', form).forEach(function (el) {
			['input', 'change'].forEach(function (type) {
				el.addEventListener(type, function () {
					updatePick();
					scheduleSaveDraft();
				});
			});
		});

		if (pickChange) {
			pickChange.addEventListener('click', function () {
				setPickOpen(!(pickEdit && pickEdit.classList.contains('is-open')));
			});
		}

function selectPatientCard(card) {
			var mode = card.getAttribute('data-mns-patient-card');
			if (modeInput) modeInput.value = mode === 'saved' ? 'saved' : mode;
			if (patientIdInput) {
				if (mode === 'saved') {
					patientIdInput.value = card.getAttribute('data-value') || '';
				} else if (mode === 'self') {
					patientIdInput.value = form.getAttribute('data-mns-self-patient-id') || '';
				} else {
					patientIdInput.value = '';
				}
			}
			qsa('[data-mns-patient-card]', form).forEach(function (c) {
				var on = c === card;
				c.classList.toggle('is-selected', on);
				c.setAttribute('aria-checked', on ? 'true' : 'false');
			});
			setCollapse(qs('[data-mns-new-collapse]', form), mode === 'new');
			var selfName = qs('[data-mns-self-name]', form);
			if (selfName) selfName.hidden = mode !== 'self';
			updateSideSummary();
			updatePick();
			scheduleSaveDraft();
		}

		qsa('[data-mns-patient-card]', form).forEach(function (card) {
			card.addEventListener('click', function () {
				selectPatientCard(card);
			});
		});

		/* The name typed for «myself» shows up at once in the chooser and the summary. */
		qsa('[data-mns-self-name] input', form).forEach(function (input) {
			input.addEventListener('input', function () {
				var meta = qs('[data-mns-patient-card="self"] .mns-patient-cards__meta', form);
				if (meta) {
					meta.textContent = qsa('[data-mns-self-name] input', form).map(function (el) { return el.value.trim(); }).join(' ').trim();
				}
				updateSideSummary();
				updatePick();
			});
		});

		qsa('[data-mns-age-chips] .mns-chip', form).forEach(function (btn) {
			btn.addEventListener('click', function () {
				setChipGroup('[data-mns-age-chips]', btn.getAttribute('data-value'), ageGroupInput);
			});
		});
		qsa('[data-mns-patient-gender-chips] .mns-chip', form).forEach(function (btn) {
			btn.addEventListener('click', function () {
				setChipGroup('[data-mns-patient-gender-chips]', btn.getAttribute('data-value'), patGenderInput);
			});
		});

		if (dateInput) {
			dateInput.addEventListener('change', function () {
				var day = dayByJ(dateInput.value);
				if (!day) {
					var current = dayById(dateValue ? dateValue.value : '');
					if (current) dateInput.value = current.j; /* back to the last valid date */
					fail('تاریخ را از تقویم انتخاب کنید (از امروز تا ۳۰ روز آینده).', dateInput);
					return;
				}
				clearFlags();
				setDay(day);
			});
		}
		if (timeValue) {
			timeValue.addEventListener('change', function () {
				updateSideSummary();
				scheduleAvailability();
			});
		}

qsa('[data-mns-nurse-gender-cards] [data-value]', form).forEach(function (card) {
			card.addEventListener('click', function () {
				qsa('[data-mns-nurse-gender-cards] [data-value]', form).forEach(function (c) {
					var on = c === card;
					c.classList.toggle('is-selected', on);
					c.setAttribute('aria-checked', on ? 'true' : 'false');
				});
				if (genderInput) genderInput.value = card.getAttribute('data-value') || '';
				scheduleAvailability();
				updateSideSummary();
				scheduleSaveDraft();
			});
		});

		if (detailsToggle) {
			detailsToggle.addEventListener('click', function () {
				setDetailsOpen(!(detailsEl && detailsEl.classList.contains('is-open')));
			});
		}

		qsa('[data-mns-vein-chips] .mns-chip', form).forEach(function (btn) {
			btn.addEventListener('click', function () {
				setChipGroup('[data-mns-vein-chips]', btn.getAttribute('data-value'), veinInput);
				onFormEdit();
			});
		});
		qsa('[data-mns-allergy-chips] .mns-chip', form).forEach(function (btn) {
			btn.addEventListener('click', function () {
				setChipGroup('[data-mns-allergy-chips]', btn.getAttribute('data-value'), allergyInput);
				syncAllergy();
				if (allergyInput.value === 'yes' && allergyDetail) window.setTimeout(function () {
					allergyDetail.focus({ preventScroll: true });
				}, 120);
				onFormEdit();
			});
		});

		qsa('[data-mns-stepper]', form).forEach(function (root) {
			var name = root.getAttribute('data-mns-stepper');
			qsa('[data-step]', root).forEach(function (btn) {
				btn.addEventListener('click', function () {
					var cur = parseInt((stepperInput(name) || {}).value, 10) || 1;
					setStepper(name, cur + (btn.getAttribute('data-step') === 'plus' ? 1 : -1));
					scheduleSaveDraft();
				});
			});
		});

		/* Prescription photos: multi-image gallery (max RX_MAX). */
		function fmtFileSize(n) {
			if (n >= 1048576) return toFaDigits((n / 1048576).toFixed(1).replace('.', '٫')) + ' مگابایت';
			return toFaDigits(Math.max(1, Math.round(n / 1024))) + ' کیلوبایت';
		}

		function showRx() {
			var empty = qs('[data-mns-upload-empty]', form);
			var list = qs('[data-mns-upload-list]', form);
			var more = qs('[data-mns-upload-more]', form);
			var limitEl = qs('[data-mns-upload-limit]', form);
			var has = rxItems.length > 0;
			if (empty) empty.hidden = has;
			if (list) {
				list.hidden = !has;
				list.innerHTML = '';
				rxItems.forEach(function (it, idx) {
					var li = document.createElement('li');
					li.className = 'mns-upload__item';
					li.setAttribute('data-rx-idx', String(idx));
					var thumb = document.createElement('img');
					thumb.className = 'mns-upload__thumb';
					thumb.alt = it.name || 'نسخه';
					if (it.url) thumb.src = it.url;
					else if (it.id) {
						var src = rxFileUrl(it.id);
						if (src) {
							thumb.addEventListener('error', function () { checkLostRx(it, src); });
							thumb.src = src;
						}
					}
					var meta = document.createElement('span');
					meta.className = 'mns-upload__meta';
					var nameEl = document.createElement('span');
					nameEl.className = 'mns-upload__name';
					nameEl.dir = 'ltr';
					nameEl.textContent = it.name || 'نسخه آپلودشده';
					var sizeEl = document.createElement('span');
					sizeEl.className = 'mns-upload__size';
					sizeEl.textContent = it.size ? fmtFileSize(it.size) : (it.id ? 'ذخیره‌شده' : '');
					meta.appendChild(nameEl);
					meta.appendChild(sizeEl);
					var rm = document.createElement('button');
					rm.type = 'button';
					rm.className = 'mns-upload__remove';
					rm.setAttribute('data-mns-upload-remove', String(idx));
					rm.textContent = 'حذف';
					li.appendChild(thumb);
					li.appendChild(meta);
					li.appendChild(rm);
					list.appendChild(li);
				});
			}
			if (more) more.hidden = !has || rxItems.length >= RX_MAX;
			if (limitEl) {
				limitEl.textContent = has
					? toFaDigits(String(rxItems.length)) + ' از ' + toFaDigits(String(RX_MAX)) + ' عکس'
					: '';
			}
			syncPrimaryRxId();
		}

		/* The uploaded photo stays on the server until the order is sent (unused ones are removed after a day). */
		function rxFileUrl(id) {
			var base = form.getAttribute('data-mns-rest-url') || (window.mnsPublic && window.mnsPublic.restUrl) || '';
			var nonce = form.getAttribute('data-mns-rest-nonce') || (window.mnsPublic && window.mnsPublic.restNonce) || '';
			if (form.getAttribute('data-mns-live') !== '1' || !base || !nonce) return '';
			var url = base.replace(/\/$/, '') + '/files/' + id;
			return url + (url.indexOf('?') >= 0 ? '&' : '?') + '_wpnonce=' + encodeURIComponent(nonce);
		}
		/* A thumbnail that did not load is removed only when the server says the file is gone, never on a network hiccup. */
		function checkLostRx(item, src) {
			fetch(src + '&_envelope=1', { credentials: 'same-origin' })
				.then(function (r) {
					if (r.status === 404) return { status: 404 };
					return r.json();
				})
				.then(function (body) {
					if (body && Number(body.status) === 404) dropLostRx(item);
				})
				.catch(function () { /* the photo itself or no connection: keep it */ });
		}
		/* The temporary file is gone: say so instead of sending an order with a photo that does not exist. */
		function dropLostRx(item) {
			if (rxItems.indexOf(item) < 0) return;
			rxItems = rxItems.filter(function (it) { return it !== item; });
			showRx();
			onFormEdit();
			showNoticeNear(form, 'تصویر نسخه‌ای که قبلاً اضافه کرده بودید دیگر در دسترس نیست؛ دوباره اضافه کنید.', true);
		}

		function uploadRxFile(file) {
			var liveRx = form.getAttribute('data-mns-live') === '1';
			var restBaseRx = form.getAttribute('data-mns-rest-url') || (window.mnsPublic && window.mnsPublic.restUrl) || '';
			var restNonceRx = form.getAttribute('data-mns-rest-nonce') || (window.mnsPublic && window.mnsPublic.restNonce) || '';
			if (!file) return Promise.resolve(0);
			if (!liveRx || !restBaseRx || !restNonceRx) {
				return Promise.resolve(0);
			}
			rxUploadBusy = true;
			var fd = new FormData();
			fd.append('file', file);
			fd.append('kind', 'prescription');
			return fetch(restBaseRx.replace(/\/$/, '') + '/patient/files?_envelope=1', {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'X-WP-Nonce': restNonceRx },
				body: fd
			})
				.then(function (r) {
					return r.json();
				})
				.then(function (raw) {
					var body = unwrapMns(raw);
					rxUploadBusy = false;
					if (body && body.ok && body.data && body.data.file_id) {
						return parseInt(body.data.file_id, 10) || 0;
					}
					return 0;
				})
				.catch(function () {
					rxUploadBusy = false;
					return 0;
				});
		}

		function addRxFiles(fileList) {
			var files = Array.prototype.slice.call(fileList || []);
			var room = RX_MAX - rxItems.length;
			if (room <= 0) {
				fail('حداکثر ' + toFaDigits(String(RX_MAX)) + ' عکس می‌توانید ضمیمه کنید.', qs('[data-mns-upload]', form));
				return Promise.resolve(false);
			}
			var accepted = [];
			files.forEach(function (f) {
				if (accepted.length >= room) return;
				if (!f || f.type.indexOf('image/') !== 0 || f.size > 8 * 1048576) return;
				accepted.push(f);
			});
			if (!accepted.length) {
				fail('فقط عکس قبول می‌شود و حجم هر فایل باید کمتر از ۸ مگابایت باشد.', qs('[data-mns-upload]', form));
				return Promise.resolve(false);
			}
			var chain = Promise.resolve(true);
			accepted.forEach(function (f) {
				chain = chain.then(function () {
					var url = '';
					try {
						url = URL.createObjectURL(f);
					} catch (eUrl) {
						url = '';
					}
					var item = { id: 0, name: f.name || 'نسخه', size: f.size || 0, url: url };
					rxItems.push(item);
					showRx();
					return uploadRxFile(f).then(function (fid) {
						if (!fid) {
							if (item.url) URL.revokeObjectURL(item.url);
							rxItems = rxItems.filter(function (it) {
								return it !== item;
							});
							showRx();
							fail('آپلود «' + (f.name || 'عکس') + '» ناموفق بود.', qs('[data-mns-upload]', form));
							return false;
						}
						item.id = fid;
						syncPrimaryRxId();
						scheduleSaveDraft();
						return true;
					});
				});
			});
			return chain.then(function () {
				onFormEdit();
				return true;
			});
		}

		/** Leaving details → review: wait until every attached photo has a server file id. */
		function advanceFromDetails(nextStep) {
			var pending = rxItems.filter(function (it) {
				return !it.id;
			});
			if (rxUploadBusy || pending.length) {
				showNoticeNear(form, 'در حال ذخیره‌ی تصویر نسخه…', false);
				var tries = 0;
				var t = window.setInterval(function () {
					tries += 1;
					var still = rxItems.some(function (it) {
						return !it.id;
					});
					if ((!rxUploadBusy && !still) || tries > 80) {
						window.clearInterval(t);
						if (rxItems.some(function (it) {
							return !it.id;
						})) {
							fail('ذخیره‌ی تصویر نسخه روی سرور ناموفق بود. دوباره تلاش کنید.', qs('[data-mns-upload]', form));
							return;
						}
						hideNotice();
						goStep(nextStep);
					}
				}, 250);
				return;
			}
			goStep(nextStep);
		}

		if (rxInput) {
			rxInput.addEventListener('change', function () {
				var files = rxInput.files;
				clearFlags();
				if (!files || !files.length) return;
				addRxFiles(files).then(function () {
					rxInput.value = '';
				});
			});
		}
		var uploadRoot = qs('[data-mns-upload]', form);
		if (uploadRoot) {
			uploadRoot.addEventListener('click', function (e) {
				var btn = e.target.closest && e.target.closest('[data-mns-upload-remove]');
				if (!btn) return;
				var idx = parseInt(btn.getAttribute('data-mns-upload-remove'), 10);
				if (isNaN(idx) || idx < 0 || idx >= rxItems.length) return;
				var gone = rxItems[idx];
				if (gone && gone.url) {
					try {
						URL.revokeObjectURL(gone.url);
					} catch (eRev) {
						/* ignore */
					}
				}
				rxItems.splice(idx, 1);
				syncPrimaryRxId();
				showRx();
				onFormEdit();
			});
		}

		var notes = qs('[data-mns-notes]', form);
		var notesCount = qs('[data-mns-notes-count]', form);
		if (notes && notesCount) {
			notes.addEventListener('input', function () {
				notesCount.textContent = toFaDigits(notes.value.length) + ' / ' + toFaDigits(notes.maxLength > 0 ? notes.maxLength : 400);
			});
		}

		/* Repeat: frequency + count, with the dates and cost shown live. */
		var repSwitch = qs('[data-mns-recurring-switch]', form);
		var repHidden = qs('[data-mns-is-recurring]', form);
		var repCollapse = qs('[data-mns-recurring-collapse]', form);
		if (repSwitch) {
			repSwitch.addEventListener('click', function () {
				window.setTimeout(function () {
					var on = repSwitch.classList.contains('is-on');
					if (repHidden) repHidden.value = on ? '1' : '0';
					setCollapse(repCollapse, on);
					if (on) updateRecurring();
					scheduleSaveDraft();
				}, 0);
			});
		}
		var repPattern = qs('[data-mns-rep-pattern]', form);
		if (repPattern) repPattern.addEventListener('change', function () {
			updateRecurring();
			scheduleSaveDraft();
		});

		/* Phone verification boxes: Persian/Arabic/Latin digits, paste and SMS autofill spread across the boxes. */
		var otpSend = qs('[data-mns-otp-send]', form);
		if (otpSend) {
			otpSend.addEventListener('click', function () {
				var cur = normalizeIranMobile(phoneInput ? phoneInput.value : '');
				if (cur.length < 11) {
					fail('شماره‌ی تماس معتبر نیست؛ آن را در مرحله‌ی اول اصلاح کنید.', otpSend);
					return;
				}
				clearFlags();
				otpState.sent = true;
				otpState.phone = cur;
				setCollapse(qs('[data-mns-otp-code-collapse]', form), true);
				otpSend.disabled = true;
				otpSend.textContent = 'ارسال شد';
				stopOtpTimer();
				otpState.left = 60;
				otpTick();
				otpState.timer = window.setInterval(otpTick, 1000);
				var first = otpDigits()[0];
				if (first) window.setTimeout(function () {
					first.focus({ preventScroll: true });
				}, 150);
			});
		}
		otpDigits().forEach(function (inp, idx, arr) {
			function spread(digits, from) {
				for (var k = 0; k < digits.length && from + k < arr.length; k++) arr[from + k].value = toFaDigits(digits.charAt(k));
				arr[Math.min(arr.length - 1, from + digits.length)].focus();
			}
			inp.addEventListener('input', function () {
				var digits = toLatinDigits(inp.value).replace(/\D/g, '');
				inp.value = '';
				if (!digits) return;
				clearFlags();
				if (digits.length === 1) {
					inp.value = toFaDigits(digits);
					if (arr[idx + 1]) arr[idx + 1].focus();
				} else {
					spread(digits.slice(0, arr.length - idx), idx);
				}
			});
			inp.addEventListener('keydown', function (e) {
				if (e.key === 'Backspace' && !inp.value && arr[idx - 1]) arr[idx - 1].focus();
			});
			inp.addEventListener('paste', function (e) {
				var text = (e.clipboardData || window.clipboardData).getData('text');
				var digits = toLatinDigits(text).replace(/\D/g, '');
				if (!digits) return;
				e.preventDefault();
				spread(digits.slice(0, arr.length - idx), idx);
			});
			inp.addEventListener('focus', function () {
				inp.select();
			});
		});

function genTrackCode() {
			var n = Math.floor(10000 + Math.random() * 90000);
			return 'MD-' + String(n);
		}

		function showConfirmation(code, order) {
			var confirm = qs('[data-mns-order-confirm]');
			if (!confirm) return;
			/* Automatic assignment may already have found a nurse: that step is done, too. */
			var assignStep = qs('[data-mns-confirm-assign]', confirm);
			if (assignStep && order && order.status === 'assigned') {
				assignStep.classList.add('is-done');
				var ico = qs('.mns-oconfirm__tl-ico', assignStep);
				var firstIco = qs('.mns-oconfirm__timeline li.is-done .mns-oconfirm__tl-ico', confirm);
				if (ico && firstIco) ico.innerHTML = firstIco.innerHTML;
				var note = qs('small', assignStep);
				if (note) note.textContent = note.getAttribute('data-done') || note.textContent;
			}
			var doneCard = qs('[data-mns-done-card]');
			if (doneCard) doneCard.hidden = false;
			if (wizard) wizard.classList.add('mns-owizard--done');
			setWizardStep(STEP.done);
			form.hidden = true;
			form.classList.add('is-hidden');
			var mobBar = qs('[data-mns-owizard-mob-bar]');
			if (mobBar) mobBar.hidden = true;
			var aside = qs('[data-mns-osum]');
			if (aside) aside.hidden = true;
			var draftBanner = qs('[data-mns-order-draft-banner]');
			if (draftBanner) draftBanner.hidden = true;
			clearOrderDraft();
			confirm.hidden = false;
			confirm.classList.remove('is-hidden');
			var codeEl = qs('[data-mns-confirm-code]', confirm);
			if (codeEl) codeEl.textContent = code;
			var copyBtn = qs('[data-mns-confirm-copy]', confirm);
			if (copyBtn) copyBtn.setAttribute('data-mns-copy', code);
			var track = qs('[data-mns-confirm-track]', confirm);
			if (track) {
				try {
					var url = new URL(track.href, window.location.href);
					url.searchParams.set('mns_order', code);
					track.href = url.toString();
				} catch (err) {
					track.href = track.href.split('?')[0] + '?mns_order=' + encodeURIComponent(code);
				}
			}
			var confirmSvc = svcLabel;
			var names = [];
			if (catalogMode) {
				names = selectedItems()
					.map(function (it) {
						var row = serviceMap[String(it.service_id)];
						return row && row.name ? row.name : '';
					})
					.filter(Boolean);
				/* One line everywhere: the first service, then how many more. */
				if (names.length) confirmSvc = names[0];
				if (names.length > 1) confirmSvc += '، +' + toFaDigits(String(names.length - 1)) + ' خدمت دیگر';
			}
			var chipName = wizard ? qs('[data-mns-svc-name]', wizard) : null;
			if (chipName) {
				chipName.textContent = confirmSvc;
				chipName.parentElement.classList.remove('is-multi');
			}
			var chipLabel = wizard ? qs('.mns-owizard__svc-chip-label', wizard) : null;
			if (chipLabel) chipLabel.textContent = 'خدمت:';
			/* A nurse is already set, so the visit is next: say when. */
			var whenNote = qs('[data-mns-confirm-when]', confirm);
			var day = dateValue ? dateValue.value : '';
			var hours = timeValue ? String(timeValue.value || '') : '';
			if (whenNote && order && order.status === 'assigned' && day && /^\d+-\d+$/.test(hours) && !(catalogMode && isManualSelection())) {
				var dayText = day;
				try {
					dayText = new Date(day + 'T12:00:00').toLocaleDateString('fa-IR', { weekday: 'long', day: 'numeric', month: 'long' });
				} catch (eDay) { /* keep the plain date */ }
				whenNote.textContent = 'سفارش شما در تاریخ ' + dayText + '، ساعت ' + hours.split('-').map(function (h) { return toFaDigits(h); }).join(' تا ') + ' انجام خواهد شد.';
				whenNote.hidden = false;
			}
			var mini = qs('[data-mns-confirm-mini]', confirm);
			if (mini) {
				var nurseLabel = (window.mnsPreferredName && window.mnsPreferredName()) || (genderInput && genderInput.value === 'female' ? 'خانم' : 'آقا');
				function miniCell(tone, label, value) {
					return (
						'<div class="mns-oconfirm__mini-cell mns-oconfirm__mini-cell--' +
						tone +
						'"><span class="mns-oconfirm__mini-label">' +
						label +
						'</span><strong class="mns-oconfirm__mini-val">' +
						value +
						'</strong></div>'
					);
				}
				mini.innerHTML =
					miniCell('blue', 'خدمت', confirmSvc) +
					miniCell('amber', 'زمان', whenSummary()) +
					miniCell('green', 'منطقه', placeLabel()) +
					miniCell('violet', 'پرستار', nurseLabel);
			}
			qsa('[data-mns-step-goto]', wizard || document).forEach(function (btn) {
				btn.classList.add('is-done');
				btn.classList.remove('is-current');
				btn.disabled = true;
				btn.setAttribute('aria-disabled', 'true');
			});
			confirm.scrollIntoView({ behavior: 'smooth', block: 'start' });
		}

		form.addEventListener('submit', function (e) {
			e.preventDefault();
			hideNotice();
			clearFlags();
			if (!verifyReady()) return;
			/* Both the desktop submit and the phone bar button: label fades out, then a round spinner fades in. */
			var btns = [qs('[data-mns-order-submit]', form), qs('[data-mns-mob-continue]')];
			function unlockBtns() {
				btns.forEach(function (btn) {
					if (!btn) return;
					btn.classList.remove('is-loading');
					btn.disabled = false;
					btn.removeAttribute('aria-busy');
				});
			}
			btns.forEach(function (btn) {
				if (!btn) return;
				btn.classList.add('is-loading');
				btn.disabled = true;
				btn.setAttribute('aria-busy', 'true');
			});
			var live = form.getAttribute('data-mns-live') === '1';
			var restBase = form.getAttribute('data-mns-rest-url') || (window.mnsPublic && window.mnsPublic.restUrl) || '';
			var restNonce = form.getAttribute('data-mns-rest-nonce') || (window.mnsPublic && window.mnsPublic.restNonce) || '';
			if (!live || !restBase || !restNonce) {
				/* A real patient must never see a made-up confirmation: refuse instead of pretending the order was saved. */
				if (form.getAttribute('data-mns-real') === '1') {
					unlockBtns();
					showNoticeNear(form, 'ثبت سفارش اکنون ممکن نیست. صفحه را تازه کنید و دوباره تلاش کنید.', true);
					return;
				}
				window.setTimeout(function () {
					showConfirmation(genTrackCode());
				}, 1100);
				return;
			}
			if (rxUploadBusy) {
				unlockBtns();
				showNoticeNear(form, 'لطفاً تا پایان آپلود نسخه صبر کنید.', true);
				return;
			}
			if (isRxRequired() && !rxFileId) {
				unlockBtns();
				fail('تصویر نسخه الزامی است.', qs('[data-mns-upload]', form));
				return;
			}
			var areaVal = areaKey();
			var districtNo = 0;
			if (areaVal) {
				var m = String(areaVal).match(/(\d+)/);
				districtNo = m ? parseInt(m[1], 10) : 0;
			}
			var cityId = citySelect && citySelect.value ? parseInt(citySelect.value, 10) : 0;
			if (isNaN(cityId)) cityId = 0;
			var resolvedPatientId = patientIdInput ? parseInt(patientIdInput.value || '0', 10) : 0;
			if ((!resolvedPatientId || (modeInput && modeInput.value === 'self')) && form.getAttribute('data-mns-self-patient-id')) {
				resolvedPatientId = parseInt(form.getAttribute('data-mns-self-patient-id') || '0', 10) || resolvedPatientId;
			}
			var items = catalogMode
				? selectedItems()
				: [{ service_id: parseInt((qs('[data-mns-service-id]', form) || {}).value || '0', 10), is_extra: 0 }];
			var payload = {
				patient_id: resolvedPatientId,
				service_id: items.length ? parseInt(String(items[0].service_id), 10) : parseInt((qs('[data-mns-service-id]', form) || {}).value || '0', 10),
				items: items,
				prov: provSelect ? provSelect.value : '',
				city_id: cityId,
				district: districtNo,
				area: areaVal,
				address: (qs('textarea[name="address"]', form) || {}).value || '',
				contact_phone: normalizeIranMobile(phoneInput ? phoneInput.value : ''),
				date: dateValue ? dateValue.value : '',
				slot: timeValue ? timeValue.value : '',
				gender: genderInput ? genderInput.value : '',
				essentials: {},
				notes: (qs('textarea[name="notes"]', form) || {}).value || ''
			};
			/* Serum panel fields only when that panel is in play (legacy serum wizard). */
			if (!catalogMode) {
				payload.essentials.serum_type = serumTypeInput ? serumTypeInput.value : '';
				payload.essentials.vein_access = veinInput ? veinInput.value : '';
				payload.essentials.allergy = allergyInput ? allergyInput.value : '';
				payload.essentials.allergy_name = allergyDetail ? allergyDetail.value : '';
			}
			if (catalogMode && isManualSelection() && shiftNote && shiftNote.value.trim()) {
				payload.shift_note = shiftNote.value.trim();
			}
			if (isUrgent()) {
				/* The server sets today and the running shift. */
				payload.urgent = 1;
				payload.arrive_by = arriveBy ? arriveBy.value : '';
				payload.date = '';
				payload.slot = '';
			}
			var place = geoPayload();
			if (place !== undefined) payload.location = place;
			var repeat = repeatChoice();
			if (repeat.on) payload.recurring = { pattern: repeat.pattern, count: repeat.count };
			qsa('[data-mns-self-name] input', form).forEach(function (el) {
				payload[el.name] = el.value.trim();
			});
			if (modeInput && modeInput.value === 'new') {
				/* The server creates (or reuses) this patient and places the order for them. */
				payload.patient_id = 0;
				payload.new_patient = {
					name: newFullName(),
					first_name: newPart('first'),
					last_name: newPart('last'),
					age_group: ageGroupInput ? ageGroupInput.value : '',
					gender: patGenderInput ? patGenderInput.value : '',
					phone: normalizeIranMobile((qs('input[name="new_patient_phone"]', form) || {}).value || ''),
					call: (qs('input[name="new_patient_call"]', form) || {}).checked ? 1 : 0
				};
			}
			var rxIds = rxItems.map(function (it) {
				return it.id;
			}).filter(Boolean);
			if (rxIds.length) {
				payload.essentials.rx_file_id = String(rxIds[0]);
				payload.essentials.rx_file_ids = rxIds.join(',');
			}
			var qa = questionAnswers();
			Object.keys(qa).forEach(function (k) { payload.essentials[k] = qa[k]; });
			if (window.mnsPreferredNurse) window.mnsPreferredNurse(payload);
			var idem = (window.crypto && crypto.randomUUID) ? crypto.randomUUID() : 'mns-' + Date.now() + '-' + Math.random().toString(16).slice(2);
			fetch(restBase.replace(/\/$/, '') + '/orders?_envelope=1', {
				method: 'POST',
				credentials: 'same-origin',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': restNonce,
					'Idempotency-Key': idem
				},
				body: JSON.stringify(payload)
			})
				.then(function (r) {
					return r.json();
				})
				.then(function (raw) {
					var body = unwrapMns(raw);
					if (body && body.ok && body.data && body.data.order) {
						showConfirmation(body.data.order.code || genTrackCode(), body.data.order);
						var track = qs('[data-mns-confirm-track]');
						if (track && body.data.next && body.data.next.track_url) track.href = body.data.next.track_url;
						return;
					}
					unlockBtns();
					var msg = body && body.error && body.error.message ? body.error.message : 'ثبت نشد، دوباره تلاش کنید.';
					if (body && body.error && body.error.code === 'ERR_NO_NURSE') {
						var extra = body.error.data || {};
						goStep(STEP.patient);
						window.setTimeout(function () {
							showAvailFieldErrors({ message: msg, reasons: extra.reasons, alt: extra.alt });
						}, 450);
						return;
					}
					showNoticeNear(form, msg, true);
				})
				.catch(function () {
					unlockBtns();
					showNoticeNear(form, 'ثبت نشد، دوباره تلاش کنید.', true);
				});
		});

		if (provSelect) {
			provSelect.addEventListener('change', function () {
				if (provSelect.dataset.mnsSkipCities === '1') {
					delete provSelect.dataset.mnsSkipCities;
					scheduleSaveDraft();
					return;
				}
				fillCities();
				scheduleSaveDraft();
			});
		}
		loadLocations();
		if (citySelect) {
			citySelect.addEventListener('change', function () {
				if (citySelect.dataset.mnsSkipArea === '1') {
					delete citySelect.dataset.mnsSkipArea;
					scheduleSaveDraft();
					return;
				}
				fillAreas();
				scheduleSaveDraft();
			});
			areaSelect &&
				areaSelect.addEventListener('change', function () {
					fillTimes();
					scheduleAvailability();
					scheduleSaveDraft();
				});
		}

		qsa('[data-mns-step-next]', form).forEach(function (btn) {
			btn.addEventListener('click', function () {
				if (availGateBusy) return;
				if (!validateStep(step)) return;
				if (step === STEP.patient) {
					advanceFromPatientStep(STEP.details);
					return;
				}
				if (step === STEP.details) {
					advanceFromDetails(step + 1);
					return;
				}
				goStep(step + 1);
			});
		});
		qsa('[data-mns-step-prev]', form).forEach(function (btn) {
			btn.addEventListener('click', function () {
				goStep(step - 1);
			});
		});
		qsa('[data-mns-step-goto]', wizard || document).forEach(function (btn) {
			btn.addEventListener('click', function () {
				var target = parseInt(btn.getAttribute('data-mns-step-goto'), 10);
				if (target < step) goStep(target);
				else if (target === step + 1) {
					if (!validateStep(step)) return;
					if (step === STEP.patient) {
						advanceFromPatientStep(target);
						return;
					}
					if (step === STEP.details) {
						advanceFromDetails(target);
						return;
					}
					goStep(target);
				} else if (target > step + 1) showNoticeNear(form, 'لطفاً مراحل را به ترتیب کامل کنید.', true);
			});
		});

		var mobBack = qs('[data-mns-mob-back]');
		if (mobBack) {
			mobBack.addEventListener('click', function () {
				goStep(step - 1);
			});
		}

		var mobContinue = qs('[data-mns-mob-continue]');
		if (mobContinue) {
			mobContinue.addEventListener('click', function () {
				if (availGateBusy) return;
				if (mobContinue.getAttribute('data-mns-mob-mode') === 'submit') {
					form.requestSubmit ? form.requestSubmit() : form.dispatchEvent(new Event('submit', { cancelable: true }));
				} else if (validateStep(step)) {
					if (step === STEP.patient) {
						advanceFromPatientStep(STEP.details);
						return;
					}
					if (step === STEP.details) {
						advanceFromDetails(step + 1);
						return;
					}
					goStep(step + 1);
				}
			});
		}

		function onFormEdit() {
			updatePick();
			syncRxTag();
			if (step === STEP.review) fillReview();
			scheduleSaveDraft();
		}

		form.addEventListener('input', function (e) {
			if (e.target && e.target.matches('input, textarea, select')) onFormEdit();
		});
		form.addEventListener('change', function (e) {
			if (e.target && e.target.matches('select, input[type="checkbox"], input[type="radio"]')) onFormEdit();
		});

		function applyDefaultPatient() {
			var prepatient = form.getAttribute('data-mns-prepatient') || '';
			if (prepatient && prepatient !== 'self') {
				var pcard = qs('[data-mns-patient-card="saved"][data-value="' + prepatient + '"]', form);
				if (pcard) selectPatientCard(pcard);
			} else {
				var selfCard = qs('[data-mns-patient-card="self"]', form);
				if (selfCard && (!modeInput || modeInput.value === 'self')) selectPatientCard(selfCard);
			}
		}

		function selectNurseGender(val) {
			if (!val || !genderInput) return;
			var card = qs('[data-mns-nurse-gender-cards] [data-value="' + val + '"]', form);
			if (!card) {
				genderInput.value = val;
				return;
			}
			qsa('[data-mns-nurse-gender-cards] [data-value]', form).forEach(function (c) {
				var on = c === card;
				c.classList.toggle('is-selected', on);
				c.setAttribute('aria-checked', on ? 'true' : 'false');
			});
			genderInput.value = val;
		}

		function restoreOrderDraft(d, done) {
			if (!d) {
				done(false);
				return;
			}
			var addr = qs('textarea[name="address"]', form);
			var notesEl = qs('[data-mns-notes], textarea[name="notes"]', form);

			if (d.patientMode === 'saved' && d.patientId) {
				var savedCard = qs('[data-mns-patient-card="saved"][data-value="' + d.patientId + '"]', form);
				if (savedCard) selectPatientCard(savedCard);
			} else if (d.patientMode === 'new') {
				var newCard = qs('[data-mns-patient-card="new"]', form);
				if (newCard) selectPatientCard(newCard);
			} else if (d.patientMode === 'self') {
				var selfC = qs('[data-mns-patient-card="self"]', form);
				if (selfC) selectPatientCard(selfC);
			}
			geoFromDraft(d.geo);
			if (d.rep) setRepeat(d.rep);
			/* a draft saved before the name had two fields is split at the first space */
			var oldName = String(d.newPatientName || '').trim();
			var cut = oldName.indexOf(' ');
			var firstEl = qs('input[name="new_patient_first"]', form);
			var lastEl = qs('input[name="new_patient_last"]', form);
			if (firstEl) firstEl.value = d.newPatientFirst || (cut > 0 ? oldName.slice(0, cut) : oldName);
			if (lastEl) lastEl.value = d.newPatientLast || (cut > 0 ? oldName.slice(cut + 1) : '');
			var ownPhone = qs('input[name="new_patient_phone"]', form);
			if (ownPhone && d.newPatientPhone) ownPhone.value = d.newPatientPhone;
			var ownCall = qs('input[name="new_patient_call"]', form);
			if (ownCall) ownCall.checked = !!d.newPatientCall;
			if (d.ageGroup) setChipGroup('[data-mns-age-chips]', d.ageGroup, ageGroupInput);
			if (d.patientGender) setChipGroup('[data-mns-patient-gender-chips]', d.patientGender, patGenderInput);
			if (phoneInput && d.phone) phoneInput.value = d.phone;
			if (addr && d.address != null) addr.value = d.address;
			if (notesEl && d.notes != null) notesEl.value = d.notes;
			if (shiftNote && d.shiftNote != null) shiftNote.value = d.shiftNote;
			if (allergyDetail && d.allergyDetail != null) allergyDetail.value = d.allergyDetail;
			if (d.vein) setChipGroup('[data-mns-vein-chips]', d.vein, veinInput);
			if (d.allergy) setChipGroup('[data-mns-allergy-chips]', d.allergy, allergyInput);
			if (serumTypeInput && d.serumType) {
				serumTypeInput.value = d.serumType;
				serumTypeInput.dispatchEvent(new Event('change', { bubbles: true }));
			}
			if (d.serumQty) setStepper('serum', parseInt(d.serumQty, 10) || 2);
			if (d.svcIds && d.svcIds.length && catalogMode) {
				var idSet = {};
				d.svcIds.forEach(function (id) {
					idSet[String(id)] = true;
				});
				qsa('[data-mns-svc-check]', form).forEach(function (inp) {
					inp.checked = !!idSet[String(inp.getAttribute('data-svc-id') || '')];
				});
				var primOk = qsa('[data-mns-svc-check][data-is-extra="0"]:checked', form);
				if (!primOk.length) {
					var firstPrim = qs('[data-mns-svc-check][data-is-extra="0"]', form);
					if (firstPrim) firstPrim.checked = true;
				}
				updateSvcPrice();
			}
			if (d.extraOpen && extraToggle && extraCollapse && !extraCollapse.classList.contains('is-open')) {
				extraToggle.click();
			}
			if (d.rxFiles && d.rxFiles.length) {
				rxItems = d.rxFiles.map(function (row) {
					return {
						id: parseInt(row.id, 10) || 0,
						name: row.name || 'نسخه آپلودشده',
						size: 0,
						url: ''
					};
				}).filter(function (it) {
					return !!it.id;
				});
				syncPrimaryRxId();
				showRx();
			} else if (d.rxFileId) {
				rxItems = [{ id: parseInt(d.rxFileId, 10) || 0, name: d.rxName || 'نسخه آپلودشده', size: 0, url: '' }];
				syncPrimaryRxId();
				showRx();
			}
			selectNurseGender(d.nurseGender || '');

			function afterGeo() {
				if (d.date) {
					var day = dayById(d.date);
					/* a saved day whose windows have all begun is dropped: the first bookable day stays selected */
					if (day && validSlots(day, '').length) setDay(day, d.slot || '');
				}
				selectNurseGender(d.nurseGender || '');
				syncAllergy();
				syncRxTag();
				syncManualUi();
				updateSideSummary();
				updatePick();
				scheduleAvailability();
				done(true);
			}

			var geoProv = d.prov || '';
			var geoCityId = d.cityId || '';
			var geoArea = d.area || '';
			if (!geoProv && savedGeo && savedGeo.prov) {
				geoProv = savedGeo.prov;
				geoCityId = savedGeo.city_id != null ? savedGeo.city_id : '';
				geoArea = savedGeo.area || '';
			}
			if (geoProv && provSelect) {
				provSelect.value = geoProv;
				provSelect.dataset.mnsSkipCities = '1';
				provSelect.dispatchEvent(new Event('change', { bubbles: true }));
				fillCities({ cityId: geoCityId, area: geoArea }, afterGeo);
				return;
			}
			afterGeo();
		}

		function finishWizardBoot(startStep) {
			var repWanted = qs('[data-mns-rep-wanted]', form); /* came from «برنامه جدید» */
			if (repWanted) setRepeat({ on: true });
			goStep(Math.max(1, Math.min(maxStep, parseInt(startStep, 10) || 1)));
			updateSideSummary();
			updatePick();
			syncMobileBar();
			syncManualUi();
			scheduleAvailability();
			wizardReady = true;
			scheduleSaveDraft();
			scheduleSnapshotIdle();
			/* The restored form is complete: take the placeholder away. */
			var shell = form.closest('[data-mns-owizard]');
			if (shell) shell.classList.remove('is-restoring');
		}

		setCollapse(pickEdit, !!(pickEdit && pickEdit.classList.contains('is-open')));
		setCollapse(qs('[data-mns-new-collapse]', form), !!qs('[data-mns-new-collapse].is-open', form));
		initDateTime();

		/* Serum-panel defaults only for the legacy serum wizard — not catalog (injection etc.). */
		if (!catalogMode) {
			if (veinInput && !veinInput.value) setChipGroup('[data-mns-vein-chips]', 'normal', veinInput);
			if (allergyInput && !allergyInput.value) setChipGroup('[data-mns-allergy-chips]', 'no', allergyInput);
			setStepper('serum', parseInt(qtyInput && qtyInput.value, 10) || 2);
		}
		syncRxTag();
		setStepper('repeat', 4);
		if (catalogMode) {
			buildExtraServices();
			qsa('[data-mns-svc-check]', form).forEach(function (inp) {
				inp.addEventListener('change', function () {
					if (!inp.checked && inp.getAttribute('data-is-extra') !== '1') {
						var prim = qsa('[data-mns-svc-check][data-is-extra="0"]:checked', form);
						if (!prim.length) {
							inp.checked = true;
							return;
						}
					}
					updateSvcPrice();
					scheduleSaveDraft();
				});
			});
			updateSvcPrice();
		}
		qsa('[data-mns-add-service]', form).forEach(function (btn) {
			btn.addEventListener('click', function () { goStep(STEP.svc); });
		});
		if (extraToggle && extraCollapse) {
			var extraWrap = qs('[data-mns-extra-wrap]', form);
			var extraToggleLabel = qs('.mns-ow-extra-toggle__label', extraToggle);
			extraToggle.addEventListener('click', function () {
				var open = !extraCollapse.classList.contains('is-open');
				setCollapse(extraCollapse, open);
				extraToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
				if (extraWrap) extraWrap.classList.toggle('is-open', open);
				if (extraToggleLabel) {
					extraToggleLabel.textContent = open ? 'بستن خدمات دیگر' : 'افزودن خدمت دیگر';
				}
				scheduleSaveDraft();
			});
		}

		function bootFromSavedGeo(done) {
			if (!savedGeo || !savedGeo.prov || !provSelect) {
				done();
				return;
			}
			provSelect.value = savedGeo.prov;
			provSelect.dataset.mnsSkipCities = '1';
			provSelect.dispatchEvent(new Event('change', { bubbles: true }));
			fillCities(
				{ cityId: savedGeo.city_id != null ? savedGeo.city_id : '', area: savedGeo.area || '' },
				function () {
					done();
				}
			);
		}

		if (citySelect && savedGeo && savedGeo.address) {
			citySelect.addEventListener('change', function () {
				var addr = qs('textarea[name="address"]', form);
				if (!addr || !citySelect.value) return;
				var home = String(citySelect.value) === String(savedGeo.city_id);
				if (!home && addr.value === savedGeo.address) addr.value = '';
				else if (home && !addr.value) addr.value = savedGeo.address;
			});
		}

		/* «درخواست مجدد»: tick exactly that order's services and choose its patient, over any older draft. */
		var again = null;
		try {
			again = JSON.parse(form.getAttribute('data-mns-repeat') || 'null');
		} catch (eAgain) {
			again = null;
		}
		function applyRepeatOrder() {
			if (!again || !again.services || !again.services.length) return;
			var wanted = again.services.map(String);
			var boxes = qsa('[data-mns-svc-check]', form);
			var isWanted = function (inp) { return wanted.indexOf(String(inp.getAttribute('data-svc-id') || '')) > -1; };
			var flip = function (inp, on) {
				if (inp.checked === on) return;
				inp.checked = on;
				inp.dispatchEvent(new Event('change', { bubbles: true }));
			};
			/* tick first: the last service of the category cannot be unticked */
			boxes.filter(isWanted).forEach(function (inp) { flip(inp, true); });
			boxes.filter(function (inp) { return !isWanted(inp); }).forEach(function (inp) { flip(inp, false); });
			var card = qs('[data-mns-patient-card="saved"][data-value="' + again.patient + '"]', form) ||
				qs('[data-mns-patient-card="self"]', form);
			if (card) selectPatientCard(card);
			var note = qs('[data-mns-shift-note]', form);
			if (note && note.defaultValue) note.value = note.defaultValue;
			updateSvcPrice();
			/* a reload must keep what the visitor changes from here on */
			var keep = form.getAttribute('data-mns-repeat-url');
			if (keep && window.history && window.history.replaceState) window.history.replaceState(null, '', keep);
		}
		function tellRepeatGaps() {
			if (again && again.missing > 0) showNoticeNear(form, 'بعضی خدمات سفارش قبلی دیگر ارائه نمی‌شوند؛ انتخاب‌ها را بررسی کنید.', true);
		}

		form.addEventListener('click', function (e) {
			if (e.target.closest && e.target.closest('[data-mns-pn-switch], [data-mns-pn-auto]')) scheduleSaveDraft();
		});

		var savedDraft = readOrderDraft();
		/* a service just picked in the in-page list: keep it ticked and stay on the service step */
		var picked = form.getAttribute('data-mns-picked');
		if (picked && window.history && window.history.replaceState) {
			var clean = new URL(window.location.href);
			clean.searchParams.delete('mns_pick');
			window.history.replaceState(null, '', clean.toString());
		}
		if (savedDraft) {
			restoreOrderDraft(savedDraft, function (ok) {
				var box = picked ? qs('[data-mns-svc-check][data-svc-id="' + picked + '"]', form) : null;
				if (box) {
					/* the new pick replaces the services of an older draft; the rest of the draft stays */
					var flip = function (inp, on) {
						if (inp.checked === on) return;
						inp.checked = on;
						inp.dispatchEvent(new Event('change', { bubbles: true }));
					};
					flip(box, true);
					qsa('[data-mns-svc-check]', form).forEach(function (inp) {
						if (inp !== box) flip(inp, false);
					});
				}
				var start = parseInt(form.getAttribute('data-mns-start-step') || '1', 10) || 1;
				applyRepeatOrder();
				/* a nurse named in the address (or by «درخواست مجدد») wins over the saved choice */
				if (!again && !/[?&]mns_nurse=/.test(window.location.search)) setPreferred(savedDraft.preferred);
				finishWizardBoot(picked || again ? start : (ok ? savedDraft.step : 1));
				tellRepeatGaps();
			});
		} else {
			applyDefaultPatient();
			bootFromSavedGeo(function () {
				applyRepeatOrder();
				/* Deep link (?mns_cat / ?mns_service): the server decides, after whitelisting, whether step 1 is already done. */
				finishWizardBoot(parseInt(form.getAttribute('data-mns-start-step') || '1', 10) || 1);
				tellRepeatGaps();
			});
		}
	}

	function initOrderViewCancel() {
		var root = qs('[data-mns-oview][data-mns-live]');
		if (!root) return;
		var btn = qs('[data-mns-order-cancel-submit]', root.closest('body') || document);
		if (!btn) return;
		btn.addEventListener('click', function () {
			var code = root.getAttribute('data-mns-order-code') || '';
			if (!code || btn.classList.contains('is-loading')) return;
			var cfg = window.mnsPublic || {};
			var restBase = (cfg.restUrl || '').replace(/\/$/, '');
			var restNonce = cfg.restNonce || '';
			if (!restBase || !restNonce) {
				showNoticeNear(root, 'ثبت نشد، دوباره تلاش کنید.', true);
				return;
			}
			var reasonEl = qs('#mns-cancel-order textarea[name="reason"]');
			var reason = reasonEl ? String(reasonEl.value || '').trim() : '';
			btn.classList.add('is-loading');
			btn.disabled = true;
			fetch(restBase + '/orders/' + encodeURIComponent(code) + '/cancel?_envelope=1', {
				method: 'POST',
				credentials: 'same-origin',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': restNonce
				},
				body: JSON.stringify({ reason: reason })
			})
				.then(function (r) {
					return r.json();
				})
				.then(function (raw) {
					var body = unwrapMns(raw);
					if (body && body.ok) {
						window.location.reload();
						return;
					}
					btn.classList.remove('is-loading');
					btn.disabled = false;
					var err = body && body.error ? body.error : null;
					var msg = err && err.message ? err.message : 'ثبت نشد، دوباره تلاش کنید.';
					showNoticeNear(root, msg, true);
				})
				.catch(function () {
					btn.classList.remove('is-loading');
					btn.disabled = false;
					showNoticeNear(root, 'ثبت نشد، دوباره تلاش کنید.', true);
				});
		});
	}

	/* «خدمات دوره‌ای»: stop, continue, end a program or skip one visit. */
	function initRecurringPrograms() {
		var root = qs('[data-mns-rec]');
		if (!root) return;
		document.addEventListener('click', function (e) {
			var btn = e.target.closest ? e.target.closest('[data-mns-rec-action]') : null;
			if (!btn || btn.disabled) return;
			btn.disabled = true;
			btn.classList.add('is-loading');
			var url = (root.getAttribute('data-rest') || '').replace(/\/$/, '') + '/patient/recurring/' + btn.getAttribute('data-mns-rec-plan') + '?_envelope=1';
			fetch(url, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': root.getAttribute('data-nonce') || '' },
				body: JSON.stringify({ action: btn.getAttribute('data-mns-rec-action'), session: parseInt(btn.getAttribute('data-mns-rec-session') || '0', 10) })
			})
				.then(function (r) { return r.json(); })
				.then(function (raw) {
					var res = unwrapMns(raw);
					if (!res || !res.ok) throw new Error((res && res.error && res.error.message) || '');
					window.location.reload();
				})
				.catch(function (err) {
					btn.disabled = false;
					btn.classList.remove('is-loading');
					var open = btn.closest('.mns-dialog');
					if (open) {
						open.setAttribute('hidden', '');
						document.documentElement.classList.remove('mns-drawer-open');
					}
					showNoticeNear(root, (err && err.message) || 'انجام نشد؛ دوباره تلاش کنید.', true);
				});
		});
	}

	function initMockActions() {
		qsa('[data-mns-mock-action]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				showNoticeNear(btn, btn.getAttribute('data-mns-success') || 'انجام شد.', false);
			});
		});
		qsa('[data-mns-urgent-confirm]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				if (!window.confirm('با علامت فوری، ادمین مدیار فوراً مطلع می‌شود. ادامه می‌دهید؟')) return;
				showNoticeNear(btn, btn.getAttribute('data-mns-success') || 'اعلام شد.', false);
			});
		});
		qsa('[data-mns-finalize-report]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				var ta = qs('[data-mns-report]');
				if (ta) {
					ta.readOnly = true;
					ta.closest('.arp-field-block__control') && ta.closest('.arp-field-block__control').classList.add('is-readonly');
				}
				btn.disabled = true;
				showNoticeNear(btn, btn.getAttribute('data-mns-success') || 'ثبت شد.', false);
			});
		});
	}

	function t(key, fallback) {
		var i18n = (window.mnsPublic && window.mnsPublic.i18n) || {};
		return i18n[key] || fallback || key;
	}

	function initDevTools() {
		var root = qs('[data-mns-dev]');
		if (!root) return;
		var toggle = qs('[data-mns-dev-toggle]', root);
		var panel = qs('#mns-dev-panel', root);
		if (!toggle || !panel) return;
		toggle.addEventListener('click', function () {
			var open = panel.hasAttribute('hidden');
			if (open) panel.removeAttribute('hidden');
			else panel.setAttribute('hidden', '');
			toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
		});
	}

	function initAlerts() {
		qsa('[data-mns-alert-close]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				var alert = btn.closest('[data-mns-alert], .mns-alert');
				if (alert) alert.setAttribute('hidden', '');
			});
		});
		qsa('[data-mns-retry]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				window.location.reload();
			});
		});
	}

	/* While a popup or the side menu is open: the page does not scroll (the scrollbar is left alone, so there is no
	   sideways jump) and the popup sits above the site header. */
	function initOverlayGuard() {
		var root = document.documentElement;
		var OVERLAYS = '.mns-dialog:not([hidden]), .mns-qo-sheet:not([hidden])';
		var lifted = [];
		var dropTimer = 0;
		var touchX = 0;
		var touchY = 0;

		function locked() {
			return root.classList.contains('mns-drawer-open') || root.classList.contains('mns-qo-lock');
		}
		/* a map handles its own wheel, drag and arrow keys */
		function onMap(el) {
			return !!(el && el.closest && el.closest('.leaflet-container'));
		}
		/* Is there a box between the target and the page that can still scroll this way? */
		function canScroll(el, dy) {
			while (el && el !== document.body && el !== root) {
				if (el.nodeType === 1 && el.scrollHeight > el.clientHeight + 1 && /(auto|scroll)/.test(window.getComputedStyle(el).overflowY)) {
					if ((dy < 0 && el.scrollTop > 0) || (dy > 0 && el.scrollTop + el.clientHeight < el.scrollHeight - 1)) return true;
				}
				el = el.parentNode;
			}
			return false;
		}
		document.addEventListener('wheel', function (e) {
			if (!locked() || onMap(e.target) || e.ctrlKey || Math.abs(e.deltaX) > Math.abs(e.deltaY)) return;
			if (!canScroll(e.target, e.deltaY) && e.cancelable) e.preventDefault();
		}, { passive: false });
		document.addEventListener('touchstart', function (e) {
			if (!e.touches.length) return;
			touchX = e.touches[0].clientX;
			touchY = e.touches[0].clientY;
		}, { passive: true });
		document.addEventListener('touchmove', function (e) {
			if (!locked() || onMap(e.target) || e.touches.length !== 1) return;
			var x = e.touches[0].clientX;
			var y = e.touches[0].clientY;
			var dx = touchX - x;
			var dy = touchY - y;
			touchX = x;
			touchY = y;
			if (Math.abs(dx) > Math.abs(dy)) return;
			if (!canScroll(e.target, dy) && e.cancelable) e.preventDefault();
		}, { passive: false });
		document.addEventListener('keydown', function (e) {
			if (!locked() || onMap(e.target)) return;
			var down = { PageDown: 1, End: 1, ArrowDown: 1, ' ': 1 };
			var up = { PageUp: 1, Home: 1, ArrowUp: 1 };
			if (!down[e.key] && !up[e.key]) return;
			if (e.target.closest && e.target.closest('input, textarea, select, button, a, label, [contenteditable]')) return;
			if (!canScroll(e.target, down[e.key] ? 1 : -1)) e.preventDefault();
		});

		function drop() {
			lifted.forEach(function (el) { el.classList.remove('mns-lift', 'mns-lift-pos'); });
			lifted = [];
		}
		function lift() {
			window.clearTimeout(dropTimer);
			var open = locked() ? qsa(OVERLAYS) : [];
			if (!open.length) {
				/* after the closing animation */
				dropTimer = window.setTimeout(drop, 400);
				return;
			}
			drop();
			open.forEach(function (box) {
				for (var el = box.parentElement; el && el !== document.body; el = el.parentElement) {
					if (window.getComputedStyle(el).position === 'static') el.classList.add('mns-lift-pos');
					el.classList.add('mns-lift');
					lifted.push(el);
				}
			});
		}
		if (window.MutationObserver) {
			new MutationObserver(lift).observe(root, { attributes: true, attributeFilter: ['class'] });
		}
		lift();
	}

	function initDialogs() {
		function openDialog(id) {
			var el = document.getElementById(id);
			if (!el) return;
			/* Fixed overlays must not be trapped under `.mns-dash { isolation: isolate }`. */
			if (el.parentElement !== document.body) document.body.appendChild(el);
			window.clearTimeout(el.mnsHide);
			el.removeAttribute('hidden');
			document.documentElement.classList.add('mns-drawer-open');
			/* a bottom sheet waits below the screen until it is «open»; the reflow lets it slide up from there */
			void el.offsetWidth;
			el.classList.add('is-open');
			var panel = qs('.mns-dialog__panel', el);
			if (panel) panel.focus({ preventScroll: true });
		}
		function closeDialog(el) {
			if (!el || el.hasAttribute('hidden')) return;
			var finish = function () {
				el.setAttribute('hidden', '');
				if (!qs('.mns-dialog:not([hidden])')) {
					document.documentElement.classList.remove('mns-drawer-open');
				}
			};
			var slides = el.classList.contains('mns-dialog--sheet') && el.classList.contains('is-open');
			el.classList.remove('is-open');
			window.clearTimeout(el.mnsHide);
			if (slides) el.mnsHide = window.setTimeout(finish, 360);
			else finish();
		}
		qsa('[data-mns-dialog-open]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				openDialog(btn.getAttribute('data-mns-dialog-open'));
			});
		});
		qsa('[data-mns-dialog]').forEach(function (dlg) {
			qsa('[data-mns-dialog-close]', dlg).forEach(function (btn) {
				btn.addEventListener('click', function () {
					closeDialog(dlg);
				});
			});
		});
		document.addEventListener('keydown', function (e) {
			if (e.key !== 'Escape') return;
			qsa('.mns-dialog:not([hidden])').forEach(closeDialog);
		});
	}

	/* «کاربران من»: add, edit and delete saved people (REST), then show the fresh list. */
	function initPatients() {
		var root = qs('[data-mns-patients]');
		var form = root ? qs('[data-mns-pat-form]', root) : null;
		if (!form) return;
		var base = (root.getAttribute('data-rest') || '').replace(/\/$/, '');
		var nonce = root.getAttribute('data-nonce') || '';
		var panel = document.getElementById('mns-pat-form');
		var addBtn = qs('.mns-pat__add', root);
		var title = qs('[data-mns-pat-title]', form);
		var submit = qs('[type="submit"]', form);
		var DONE_KEY = 'mns.pat.done';

		try {
			var done = window.sessionStorage.getItem(DONE_KEY);
			if (done) {
				window.sessionStorage.removeItem(DONE_KEY);
				showNoticeNear(addBtn || root, done, false);
			}
		} catch (e) { /* private mode */ }

		function call(method, url, body) {
			return fetch(url + '?_envelope=1', {
				method: method,
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
				body: body ? JSON.stringify(body) : undefined
			}).then(function (r) { return r.json(); }).then(function (raw) {
				var res = raw && raw.body ? raw.body : raw;
				if (!res || !res.ok) {
					var err = new Error((res && res.error && res.error.message) || 'ذخیره نشد؛ دوباره تلاش کنید.');
					err.field = res && res.error ? res.error.field : '';
					throw err;
				}
				return res;
			});
		}
		function reload(message) {
			try { window.sessionStorage.setItem(DONE_KEY, message); } catch (e) { /* ignore */ }
			window.location.reload();
		}
		function setOpen(open) {
			if (panel && addBtn && panel.classList.contains('is-open') !== open) addBtn.click();
		}
		function select(name, value) {
			var el = form.elements[name];
			if (!el) return;
			el.value = value;
			el.dispatchEvent(new Event('change', { bubbles: true }));
		}
		function fill(row) {
			form.reset();
			if (form.elements.relation_other) form.elements.relation_other.value = row ? row.relation_other || '' : '';
			form.elements.id.value = row ? row.id : '';
			title.textContent = title.getAttribute(row ? 'data-edit' : 'data-add');
			var self = !!(row && row.is_self);
			select('relation', row ? row.relation_key : '');
			if (form.elements.relation) form.elements.relation.disabled = self;
			select('gender', row && row.gender ? row.gender : 'female');
			if (!row) return;
			form.elements.first_name.value = row.first_name || '';
			form.elements.last_name.value = row.last_name || '';
			form.elements.age.value = row.age || '';
			form.elements.phone.value = row.phone || '';
			form.elements.call.checked = !!row.call;
			qsa('input[name="conditions[]"]', form).forEach(function (c) {
				c.checked = (row.conditions || []).indexOf(c.value) !== -1;
			});
			form.elements.conditions_other.value = row.comorbidities || '';
			qsa('input[name="allergy"], input[name="mobility"]', form).forEach(function (r) {
				r.checked = r.value === (r.name === 'allergy' ? row.allergy : row.mobility);
			});
			form.elements.allergy_detail.value = row.allergy_detail || '';
			form.elements.medications.value = row.medications || '';
		}

		/* relation «سایر» asks which one */
		var relOther = qs('[data-mns-rel-other]', form);
		function syncRelOther() {
			if (relOther && form.elements.relation) relOther.hidden = form.elements.relation.value !== 'other';
		}
		if (form.elements.relation) form.elements.relation.addEventListener('change', syncRelOther);
		syncRelOther();

		if (addBtn) {
			addBtn.addEventListener('click', function () {
				/* a fresh «add» never keeps the person who was being edited */
				if (!panel.classList.contains('is-open') && !addBtn.mnsEditing) fill(null);
			}, true);
		}
		qsa('[data-mns-pat-edit]', root).forEach(function (btn) {
			btn.addEventListener('click', function () {
				var row;
				try { row = JSON.parse(btn.getAttribute('data-mns-pat-edit')); } catch (e) { return; }
				fill(row);
				if (addBtn) addBtn.mnsEditing = true;
				setOpen(true);
				if (addBtn) addBtn.mnsEditing = false;
				panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
			});
		});

		form.addEventListener('submit', function (e) {
			e.preventDefault();
			var id = form.elements.id.value;
			var val = function (n) { return form.elements[n] ? String(form.elements[n].value || '').trim() : ''; };
			var checked = function (n) {
				var el = qs('input[name="' + n + '"]:checked', form);
				return el ? el.value : '';
			};
			var data = {
				first_name: val('first_name'),
				last_name: val('last_name'),
				phone: val('phone') ? normalizeIranMobile(val('phone')) : '',
				call: form.elements.call.checked ? 1 : 0,
				relation: val('relation'),
				relation_other: val('relation') === 'other' ? val('relation_other') : '',
				age: val('age'),
				gender: val('gender'),
				conditions: qsa('input[name="conditions[]"]:checked', form).map(function (c) { return c.value; }),
				conditions_other: val('conditions_other'),
				allergy: checked('allergy'),
				allergy_detail: val('allergy_detail'),
				mobility: checked('mobility'),
				medications: val('medications')
			};
			var notice = qs('.mns-pat__form > [data-mns-notice]', root) || qs('[data-mns-notice]', form);
			var fail = function (msg, field) {
				showNoticeNear(submit, msg, true);
				var el = field && form.elements[field === 'new_patient_phone' ? 'phone' : field];
				if (el && el.focus) el.focus();
			};
			if (!data.first_name) return fail('نام را وارد کنید.', 'first_name');
			if (!data.last_name) return fail('نام خانوادگی را وارد کنید.', 'last_name');
			if (data.age === '') return fail('سن را وارد کنید.', 'age');
			if (!data.relation) return fail('نسبت را انتخاب کنید.', 'relation');
			if (data.relation === 'other' && !data.relation_other) return fail('نسبت را بنویسید.', 'relation_other');
			if (notice) notice.hidden = true;
			submit.disabled = true;
			submit.classList.add('is-loading');
			call(id ? 'PUT' : 'POST', base + (id ? '/' + id : ''), data)
				.then(function () { reload(id ? 'تغییرات ذخیره شد.' : 'کاربر جدید ذخیره شد.'); })
				.catch(function (err) {
					submit.disabled = false;
					submit.classList.remove('is-loading');
					fail(err.message, err.field);
				});
		});

		/* The delete dialog is moved to <body> when opened, so listen on the document. */
		document.addEventListener('click', function (e) {
			var btn = e.target.closest ? e.target.closest('[data-mns-pat-delete]') : null;
			if (!btn) return;
			call('DELETE', base + '/' + btn.getAttribute('data-mns-pat-delete'))
				.then(function () { reload('کاربر حذف شد.'); })
				.catch(function (err) { showNoticeNear(addBtn || root, err.message, true); });
		});
	}

	/* Generic fold: a button with aria-controls opens/closes its panel (CSS animates grid rows; inert keeps it out of tab order). */
	function initCollapseToggles() {
		qsa('[data-mns-collapse-toggle]').forEach(function (btn) {
			var panel = document.getElementById(btn.getAttribute('aria-controls') || '');
			if (!panel) return;
			btn.addEventListener('click', function () {
				var open = !panel.classList.contains('is-open');
				/* every toggle that controls this panel (e.g. "add" and "cancel") shows the same state */
				qsa('[data-mns-collapse-toggle]').forEach(function (other) {
					if (other.getAttribute('aria-controls') === panel.id) other.setAttribute('aria-expanded', open ? 'true' : 'false');
				});
				panel.classList.toggle('is-open', open);
				if ('inert' in panel) panel.inert = !open;
			});
		});
	}

	/* Delegated so rows swapped in by the orders list refresh keep working. */
	function copyTextFallback(text) {
		var ok = false;
		var sel = window.getSelection ? window.getSelection() : null;
		var codeEl = document.querySelector('[data-mns-confirm-code]');
		if (codeEl && sel && (codeEl.textContent || '').trim() === String(text).trim()) {
			try {
				var range = document.createRange();
				range.selectNodeContents(codeEl);
				sel.removeAllRanges();
				sel.addRange(range);
				ok = document.execCommand('copy');
				sel.removeAllRanges();
				if (ok) return true;
			} catch (errSelect) {
				ok = false;
			}
		}
		var ta = document.createElement('textarea');
		ta.value = text;
		ta.setAttribute('readonly', '');
		ta.setAttribute('aria-hidden', 'true');
		ta.style.cssText = 'position:fixed;top:0;left:0;width:1px;height:1px;padding:0;border:0;opacity:0;';
		document.body.appendChild(ta);
		ta.focus();
		ta.select();
		ta.setSelectionRange(0, text.length);
		try {
			ok = document.execCommand('copy');
		} catch (err) {
			ok = false;
		}
		document.body.removeChild(ta);
		return ok;
	}

	/* Every copy button answers the same way: its copy icon becomes a tick for a moment, then comes back.
	   No text changes and no message. */
	function tickCopyBtn(btn) {
		var icon = btn.querySelector('svg');
		if (!btn.mnsCopied) {
			btn.mnsCopied = {
				paths: icon ? icon.innerHTML : '',
				stroke: icon ? icon.getAttribute('stroke-width') : null,
				label: btn.getAttribute('aria-label')
			};
		}
		window.clearTimeout(btn.mnsTimer);
		if (icon) {
			icon.innerHTML = '<path d="M20 6 9 17l-5-5"/>';
			icon.setAttribute('stroke-width', '2.4');
		}
		btn.classList.add('is-copied');
		btn.setAttribute('aria-label', t('copied', 'کپی شد'));
		btn.mnsTimer = window.setTimeout(function () {
			var was = btn.mnsCopied;
			if (icon) {
				icon.innerHTML = was.paths;
				if (was.stroke === null) icon.removeAttribute('stroke-width');
				else icon.setAttribute('stroke-width', was.stroke);
			}
			btn.classList.remove('is-copied');
			if (was.label === null) btn.removeAttribute('aria-label');
			else btn.setAttribute('aria-label', was.label);
			btn.mnsCopied = null;
		}, 1600);
	}

	/* Only a failed copy needs words. */
	function markCopyBtn(btn, ok) {
		if (ok) {
			tickCopyBtn(btn);
			return;
		}
		showNoticeNear(btn, t('copy_failed', 'کپی نشد'), true);
	}

	/* Only Android opens «geo:» links in the installed map apps; elsewhere that button stays hidden. */
	function initGeoAppLinks() {
		if (!/Android/i.test(navigator.userAgent || '')) return;
		qsa('[data-mns-geo-app]').forEach(function (a) { a.hidden = false; });
	}

	function initCopyButtons() {
		document.addEventListener('click', function (e) {
			var btn = e.target.closest && e.target.closest('[data-mns-copy]');
			if (!btn) return;
			e.preventDefault();
			var text = btn.getAttribute('data-mns-copy') || '';
			if (!text) {
				markCopyBtn(btn, false);
				return;
			}
			if (navigator.clipboard && navigator.clipboard.writeText) {
				navigator.clipboard.writeText(text).then(
					function () {
						markCopyBtn(btn, true);
					},
					function () {
						markCopyBtn(btn, copyTextFallback(text));
					}
				);
				return;
			}
			markCopyBtn(btn, copyTextFallback(text));
		});
	}

	/* Nurse "My profile" (P-05): the affiliate panel's profile page. Photo preview/remove, the "about me" counter,
	   and an explicit save (nothing is saved while editing; leaving with changes asks first). */
	function initNurseProfile() {
		var root = qs('[data-mns-profile]');
		if (!root) return;
		var form = qs('[data-mns-pf-form]', root);
		var notice = qs('[data-mns-pf-notice]', root);
		var avatarBox = qs('[data-mns-pf-avatar]', root);
		var img = avatarBox ? qs('img', avatarBox) : null;
		var fileInput = qs('#mns-pf-avatar-input', root);
		var removeBtn = qs('[data-mns-pf-avatar-remove]', root);
		var photoMsgEl = qs('[data-mns-pf-photo-msg]', root);
		var photoBusy = false;
		function photoMsg(kind, text) {
			if (!photoMsgEl) {
				if (kind === 'error') showNotice('error', text);
				return;
			}
			photoMsgEl.textContent = text;
			photoMsgEl.classList.toggle('is-error', kind === 'error');
			photoMsgEl.hidden = !text;
		}
		/* Upload / remove the photo right away (its own request, with a spinner on the photo). */
		function photoRequest(method, body) {
			var pcfg = window.mnsPublic || {};
			var base = (pcfg.restUrl || '').replace(/\/$/, '');
			if (photoBusy) return Promise.reject('');
			if (!base || !pcfg.restNonce) return Promise.reject('اتصال برقرار نشد؛ صفحه را دوباره باز کنید.');
			photoBusy = true;
			photoMsg('', '');
			avatarBox.classList.add('is-busy');
			avatarBox.setAttribute('aria-busy', 'true');
			if (removeBtn) removeBtn.disabled = true;
			var done = function () {
				photoBusy = false;
				avatarBox.classList.remove('is-busy');
				avatarBox.removeAttribute('aria-busy');
				if (removeBtn) removeBtn.disabled = false;
			};
			var opts = { method: method, credentials: 'same-origin', headers: { 'X-WP-Nonce': pcfg.restNonce } };
			if (body) opts.body = body;
			return fetch(base + '/nurse/me/photo?_envelope=1', opts)
				.then(function (r) {
					return r.json();
				})
				.then(function (raw) {
					done();
					var pb = unwrapMns(raw);
					if (!pb || !pb.ok) throw (pb && pb.error && pb.error.message) || '';
					return pb.data;
				}, function () {
					done();
					throw 'اتصال برقرار نشد؛ دوباره تلاش کنید.';
				});
		}
		var pendingNote = qs('[data-mns-pf-photo-pending]', root);
		var pendingBadge = qs('[data-mns-pf-photo-badge]', root);
		var rejectedNote = qs('[data-mns-pf-photo-rejected]', root);
		/* After the photo step: a new photo waits for the admin; a withdrawn one brings back the approved photo. */
		function photoState(d) {
			if (!d) return;
			var waiting = !!d.photo_pending;
			if (pendingNote) pendingNote.hidden = !waiting;
			if (pendingBadge) pendingBadge.hidden = !waiting;
			if (rejectedNote) rejectedNote.hidden = true;
			if (!waiting && img && d.avatar_url) {
				img.src = d.avatar_url;
				if (removeBtn) removeBtn.hidden = !d.photo_live;
			}
		}
		var about = qs('#mns-pf-about', root);
		var count = qs('#mns-pf-about-count', root);
		var dirty = false;
		var busy = false;
		var blobUrl = '';

		function showNotice(kind, text) {
			if (!notice) return;
			notice.textContent = text;
			notice.classList.toggle('is-error', kind === 'error');
			notice.hidden = !text;
			if (text) {
				notice.focus();
				if (notice.scrollIntoView) notice.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
			}
		}
		function markDirty() {
			dirty = true;
			if (notice && !notice.classList.contains('is-error')) notice.hidden = true;
		}

		var birthday = qs('input[data-mns-jdate]', root);
		if (birthday) {
			var $ = window.jQuery;
			if (!$ || !$.fn || !$.fn.persianDatepicker) {
				birthday.readOnly = false;
			} else {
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
					onShow: function (calendar) {
						calendar.addClass('pdp-no-today'); // a birth date is never «now»
						var rect = birthday.getBoundingClientRect();
						var width = calendar.outerWidth();
						var maxLeft = document.documentElement.clientWidth - width - 8;
						var left = Math.max(8, Math.min(rect.right - width, maxLeft));
						this.calendarPosition.x = left - rect.left;
					},
					onSelect: function () {
						this.selectedDate = birthday.value;
						birthday.dispatchEvent(new Event('change', { bubbles: true }));
					}
				};
				if (/^\d{4}\/\d{2}\/\d{2}$/.test(birthday.value)) opts.selectedDate = birthday.value;
				$(birthday).persianDatepicker(opts);
			}
		}

		if (about && count) {
			var update = function () {
				if (about.value.length > 200) about.value = about.value.slice(0, 200);
				count.textContent = toFaDigits(about.value.length);
			};
			about.addEventListener('input', update);
			update();
		}

		if (fileInput && img) {
			fileInput.addEventListener('change', function () {
				var file = fileInput.files && fileInput.files[0];
				if (!file) return;
				if (['image/jpeg', 'image/png', 'image/webp', 'image/gif'].indexOf(file.type) === -1) {
					showNotice('error', 'فقط فایل تصویری (JPG، PNG، WEBP، GIF) مجاز است.');
					fileInput.value = '';
					return;
				}
				if (file.size > 5 * 1024 * 1024) {
					showNotice('error', 'حجم تصویر نباید بیشتر از ۵ مگابایت باشد.');
					fileInput.value = '';
					return;
				}
				if (photoBusy) {
					fileInput.value = '';
					return;
				}
				var before = img.src;
				var removeWas = removeBtn ? removeBtn.hidden : true;
				if (blobUrl) URL.revokeObjectURL(blobUrl);
				blobUrl = URL.createObjectURL(file);
				img.src = blobUrl;
				var fd = new FormData();
				fd.append('photo', file);
				fileInput.value = '';
				photoRequest('POST', fd).then(function (d) {
					photoState(d);
					if (removeBtn) removeBtn.hidden = false;
					if (!(d && d.photo_pending)) photoMsg('ok', 'تصویر ذخیره شد.');
				}, function (msg) {
					img.src = before;
					if (removeBtn) removeBtn.hidden = removeWas;
					photoMsg('error', msg || 'تصویر ذخیره نشد؛ دوباره تلاش کنید.');
				});
			});
		}
		if (removeBtn && img) {
			removeBtn.addEventListener('click', function () {
				if (photoBusy) return;
				var waiting = pendingNote && !pendingNote.hidden;
				if (!window.confirm(waiting ? 'تصویر جدید (در انتظار تأیید) حذف شود؟' : 'تصویر پروفایل حذف شود؟')) return;
				photoRequest('DELETE', null).then(function (d) {
					if (blobUrl) URL.revokeObjectURL(blobUrl);
					blobUrl = '';
					photoState(d);
					photoMsg('ok', waiting ? 'تصویر جدید حذف شد.' : 'تصویر پروفایل حذف شد.');
				}, function (msg) {
					photoMsg('error', msg || 'حذف نشد؛ دوباره تلاش کنید.');
				});
			});
		}

		if (form) {
			qsa('[data-mns-pf-field]', form).forEach(function (el) {
				el.addEventListener('input', markDirty);
				el.addEventListener('change', markDirty);
			});
			form.addEventListener('submit', function (e) {
				e.preventDefault();
				if (busy) return;
				var bad = null;
				qsa('[data-mns-pf-field][required]', form).forEach(function (el) {
					var block = el.closest('.mns-field-block');
					var ok = !!String(el.value).trim();
					if (ok && el.type === 'email') ok = /^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(el.value.trim());
					if (block) block.classList.toggle('is-invalid', !ok);
					if (!ok && !bad) bad = el;
				});
				var nid = qs('[data-mns-pf-nid]', form);
				if (nid) {
					var digits = nid.value.replace(/[\u06F0-\u06F9]/g, function (d) {
						return String(d.charCodeAt(0) - 0x06F0);
					});
					var nidOk = /^\d{10}$/.test(digits.trim());
					var nidBlock = nid.closest('.mns-field-block');
					if (nidBlock) nidBlock.classList.toggle('is-invalid', !nidOk);
					if (!nidOk && !bad) bad = nid;
				}
				if (bad) {
					showNotice('error', 'لطفاً فیلدهای الزامی را درست پر کنید.');
					return;
				}
				if (navigator.onLine === false) {
					showNotice('error', 'ثبت نشد، اتصال برقرار نیست.');
					return;
				}
				var btn = qs('.mns-submit-btn', form);
				busy = true;
				if (btn) {
					btn.classList.add('is-loading');
					btn.disabled = true;
				}
				var cfg = window.mnsPublic || {};
				var restBase = (cfg.restUrl || '').replace(/\/$/, '');
				var payload = {};
				qsa('[data-mns-pf-field]', form).forEach(function (el) {
					if (!el.name) return;
					if (el.name === 'mobile' || el.name === 'gender') return;
					payload[el.name] = el.value;
				});
				var aboutEl = qs('#mns-pf-about', form) || qs('[name="about"]', form);
				if (aboutEl) payload.about = aboutEl.value;
				var nidEl = qs('[data-mns-pf-nid]', form);
				if (nidEl) {
					payload.national_id = nidEl.value.replace(/[\u06F0-\u06F9]/g, function (d) {
						return String(d.charCodeAt(0) - 0x06F0);
					}).trim();
				}
				function finishOk() {
					busy = false;
					if (btn) {
						btn.classList.remove('is-loading');
						btn.disabled = false;
					}
					dirty = false;
					var email = qs('[data-mns-pf-email]', form);
					var bind = qs('[data-mns-pf-bind="email"]', root);
					if (email && bind) bind.textContent = email.value.trim();
					var first = qs('[name="first_name"]', form);
					var last = qs('[name="last_name"]', form);
					var nameBind = qs('[data-mns-pf-bind="name"]', root);
					if (first && last && nameBind) nameBind.textContent = (first.value.trim() + ' ' + last.value.trim()).trim();
					var qual = qs('select[name="qualification"]', form);
					var qualBind = qs('[data-mns-pf-bind="qualification"]', root);
					if (qual && qualBind && qual.selectedIndex > -1) qualBind.textContent = qual.options[qual.selectedIndex].textContent.trim();
					showNotice('ok', 'اطلاعات شما ذخیره شد.');
				}
				function finishErr(msg) {
					busy = false;
					if (btn) {
						btn.classList.remove('is-loading');
						btn.disabled = false;
					}
					showNotice('error', msg || 'ثبت نشد، دوباره تلاش کنید.');
				}
				if (!restBase || !cfg.restNonce) {
					window.setTimeout(finishOk, 700);
					return;
				}
				/* The photo is saved on its own when picked; this saves the fields only. */
				Promise.resolve(true)
					.then(function () {
						return fetch(restBase + '/nurse/me?_envelope=1', {
					method: 'PATCH',
					credentials: 'same-origin',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': cfg.restNonce
					},
					body: JSON.stringify(payload)
						});
					})
					.then(function (r) {
						return r.json();
					})
					.then(function (raw) {
						var body = unwrapMns(raw);
						if (body && body.ok) {
							finishOk();
							return;
						}
						var msg = body && body.error && body.error.message ? body.error.message : '';
						finishErr(msg);
					})
					.catch(function (err) {
						finishErr((err && err.mnsMsg) || 'ثبت نشد، دوباره تلاش کنید.');
					});
			});
		}

		window.addEventListener('beforeunload', function (e) {
			if (dirty) {
				e.preventDefault();
				e.returnValue = '';
			}
		});
	}

	function boot() {
		initDrawer();
		initIranMobile();
		initCustomSelects();
		initMockForms();
		initPatients();
		initSwitches();
		initAvailabilityCalendar();
		initStars();
		initRowToggles();
		initOrderForm();
		initRecurringPrograms();
		initMockActions();
		initOrderViewCancel();
		initDevTools();
		initAlerts();
		initOverlayGuard();
		initDialogs();
		initCopyButtons();
		initGeoAppLinks();
		initCollapseToggles();
		initSurveyForm();
		initLiveSearch();
		initOrdersList();
		initInvoiceView();
		initNurseDash();
		initNurseOrders();
		initNurseChecklist();
		initNurseChecklistLive();
		initNurseDrugLive();
		initNurseDonePulse();
		initNurseReport();
		initNurseDrug();
		initNurseSchedule();
		initNurseProfile();
		initAvailTabs();
		initQuickOrder();
		initNurseApply();
	}

	/* "My account → درخواست پنل پرستار": two tabs (info + documents, then schedule + regions) in one form.
	   The schedule is "these days × these time slots"; regions are cities (a whole province too), with districts where a city has them. */
	function initNurseApply() {
		var root = qs('[data-mns-na]');
		var form = root ? qs('[data-mns-na-form]', root) : null;
		if (!root || !form) return;
		var cfg = {};
		try {
			cfg = JSON.parse(root.getAttribute('data-config') || '{}') || {};
		} catch (e) {
			cfg = {};
		}
		function fa(n) {
			try { return Number(n).toLocaleString('fa-IR'); } catch (e) { return String(n); }
		}
		var tabs = qsa('[data-mns-na-tab]', root);
		var panels = qsa('[data-mns-na-panel]', root);
		var nextBtn = qs('[data-mns-na-next]', root);
		var backBtn = qs('[data-mns-na-back]', root);
		var submitBtn = qs('[data-mns-na-submit]', root);
		var current = 1;
		var fieldErrKeys = [
			'first_name', 'last_name', 'gender', 'national_id', 'license_no', 'qualification', 'experience', 'workplace',
			'national_card', 'license_card', 'military_card', 'accept_contract', 'accept_rules', 'week', 'regions', 'add'
		];

		function setErr(name, text) {
			var el = qs('[data-mns-na-err="' + name + '"]', root);
			if (el) el.textContent = text || '';
		}
		function clearFieldErrs(keys) {
			(keys || fieldErrKeys).forEach(function (k) { setErr(k, ''); });
		}
		function markInvalid(box, key, msg) {
			if (box) box.classList.add('is-invalid');
			if (key) setErr(key, msg || '');
			return box;
		}
		function clearBoxErr(box) {
			if (!box) return;
			box.classList.remove('is-invalid');
			var file = qs('.mns-na__file', box);
			if (file) file.classList.remove('is-invalid');
			var key = box.getAttribute('data-field');
			if (key) setErr(key, '');
		}
		function show(n, focusTop) {
			current = n;
			tabs.forEach(function (t) {
				var on = Number(t.getAttribute('data-mns-na-tab')) === n;
				t.classList.toggle('is-active', on);
				t.setAttribute('aria-selected', on ? 'true' : 'false');
			});
			panels.forEach(function (p) {
				p.hidden = Number(p.getAttribute('data-mns-na-panel')) !== n;
			});
			nextBtn.hidden = n !== 1;
			submitBtn.hidden = n !== 2;
			backBtn.hidden = n !== 2;
			if (n === 2) loadLocations(function () { renderPicked(); });
			if (focusTop) {
				var card = qs('.mns-na__tabs', root);
				if (card && card.scrollIntoView) card.scrollIntoView({ behavior: 'smooth', block: 'start' });
			}
		}

		/* ---------- tab 1: required fields, documents, military card ---------- */
		var genderInputs = qsa('input[name="gender"]', root);
		var military = qs('[data-mns-na-male]', root);
		function genderValue() {
			var on = genderInputs.filter(function (i) { return i.checked; })[0];
			return on ? on.value : '';
		}
		function syncMilitary() {
			if (military) military.hidden = genderValue() !== 'male';
		}
		genderInputs.forEach(function (i) { i.addEventListener('change', syncMilitary); });
		syncMilitary();
		qsa('.mns-na__file input[type="file"]', root).forEach(function (inp) {
			inp.addEventListener('change', function () {
				var file = inp.closest('.mns-na__file');
				var wrap = inp.closest('.mns-na__file-wrap') || file;
				var name = qs('[data-mns-na-file-name]', file || wrap);
				var f = inp.files && inp.files[0];
				if (name) name.textContent = f ? f.name : 'فایلی انتخاب نشده';
				if (file) file.classList.toggle('is-filled', !!f);
				clearBoxErr(wrap);
				if (f) uploadDoc(wrap, inp, f);
			});
		});

		/*
		 * Documents go to the server quietly as soon as they are picked, so a server-side error (the page reloads)
		 * never loses them. If this upload fails for network reasons the file simply travels with the form.
		 */
		var pendingUploads = 0;
		var submitAfterUploads = false;
		function uploadDoc(wrap, inp, f) {
			if (!wrap || !cfg.uploadUrl || !window.fetch || !window.FormData) return;
			var kind = wrap.getAttribute('data-field');
			var token = (wrap.mnsUpload || 0) + 1;
			wrap.mnsUpload = token;
			wrap.removeAttribute('data-uploaded');
			var fd = new FormData();
			fd.append('action', 'mns_nurse_doc');
			fd.append('nonce', cfg.uploadNonce || '');
			fd.append('kind', kind);
			fd.append('file', f);
			pendingUploads++;
			fetch(cfg.uploadUrl, { method: 'POST', credentials: 'same-origin', body: fd })
				.then(function (r) { return r.json(); })
				.then(function (body) {
					var res = { body: body };
					if (wrap.mnsUpload !== token) return;
					if (res.body && res.body.success) {
						wrap.setAttribute('data-uploaded', '1');
						inp.value = '';
					} else if (res.body && res.body.data && res.body.data.rejected) {
						/* wrong type or too large: say so now */
						inp.value = '';
						var file = qs('.mns-na__file', wrap);
						if (file) { file.classList.remove('is-filled'); file.classList.add('is-invalid'); }
						var name = qs('[data-mns-na-file-name]', wrap);
						if (name) name.textContent = 'فایلی انتخاب نشده';
						markInvalid(wrap, kind, (res.body && res.body.data && res.body.data.message) || 'این فایل پذیرفته نشد.');
						if (submitAfterUploads) {
							/* stop the waiting submit and show the problem */
							submitAfterUploads = false;
							submitBtn.disabled = false;
							submitBtn.classList.remove('is-loading');
							show(1, false);
						}
					}
				})
				.catch(function () { /* keep the file in the input; it is sent with the form */ })
				.then(function () {
					pendingUploads--;
					if (!pendingUploads && submitAfterUploads) {
						submitAfterUploads = false;
						submitBtn.disabled = false;
						submitBtn.classList.remove('is-loading');
						if (form.requestSubmit) form.requestSubmit(submitBtn);
						else submitBtn.click();
					}
				});
		}
		function hasDoc(wrap, inp) {
			return !!(wrap && wrap.getAttribute('data-uploaded')) || !!(inp && inp.files && inp.files[0]);
		}
		qsa('input, select, textarea', form).forEach(function (el) {
			el.addEventListener('input', function () {
				clearBoxErr(el.closest('.mns-field-block') || el.closest('.mns-na__check'));
			});
			el.addEventListener('change', function () {
				clearBoxErr(el.closest('.mns-field-block') || el.closest('.mns-na__check'));
			});
		});

		/* '' when fine, otherwise what is wrong. Persian/Arabic digits, spaces and dashes are accepted. */
		function nationalIdError(raw) {
			var v = String(raw || '')
				.replace(/[\u06F0-\u06F9]/g, function (d) { return String(d.charCodeAt(0) - 0x06F0); })
				.replace(/[\u0660-\u0669]/g, function (d) { return String(d.charCodeAt(0) - 0x0660); })
				.replace(/[\s\-\u200C\u200E\u200F]+/g, '');
			if (!v) return 'کد ملی را وارد کنید.';
			if (!/^[0-9]+$/.test(v)) return 'کد ملی فقط باید شامل عدد باشد.';
			if (v.length !== 10) return 'کد ملی باید دقیقاً ۱۰ رقم باشد.';
			return validNationalId(v) ? '' : 'کد ملی واردشده معتبر نیست؛ رقم‌ها را دوباره بررسی کنید.';
		}
		function validNationalId(v) {
			if (/^(\d)\1{9}$/.test(v)) return false;
			var sum = 0;
			for (var i = 0; i < 9; i++) sum += Number(v.charAt(i)) * (10 - i);
			var r = sum % 11;
			var c = Number(v.charAt(9));
			return (r < 2 && c === r) || (r >= 2 && c === 11 - r);
		}
		function validateTab1() {
			var bad = [];
			clearFieldErrs([
				'first_name', 'last_name', 'gender', 'national_id', 'license_no', 'qualification', 'experience', 'workplace',
				'national_card', 'license_card', 'military_card', 'accept_contract', 'accept_rules'
			]);
			qsa('.is-invalid', qs('[data-mns-na-panel="1"]', root)).forEach(function (el) { el.classList.remove('is-invalid'); });

			[
				['first_name', 'نام را وارد کنید.'],
				['last_name', 'نام خانوادگی را وارد کنید.']
			].forEach(function (pair) {
				var el = qs('input[name="' + pair[0] + '"]', form);
				if (!el || !el.value.trim()) bad.push(markInvalid(el ? el.closest('.mns-field-block') : null, pair[0], pair[1]));
			});

			var genderBox = qs('[data-field="gender"]', form);
			if (!genderValue()) bad.push(markInvalid(genderBox, 'gender', 'جنسیت را انتخاب کنید.'));

			var nid = qs('input[name="national_id"]', form);
			var nidBox = nid ? nid.closest('.mns-field-block') : null;
			var nidError = nationalIdError(nid ? nid.value : '');
			if (nidError) bad.push(markInvalid(nidBox, 'national_id', nidError));

			[
				['license_no', 'شماره نظام پرستاری را وارد کنید.'],
				['qualification', 'مدرک پرستاری را انتخاب کنید.'],
				['experience', 'سابقه‌ی کار را انتخاب کنید.'],
				['workplace', 'محل کار فعلی را وارد کنید.']
			].forEach(function (pair) {
				var el = qs('[name="' + pair[0] + '"]', form);
				if (!el || !String(el.value || '').trim()) {
					bad.push(markInvalid(el ? el.closest('.mns-field-block') : null, pair[0], pair[1]));
				}
			});

			[
				['national_card', 'کارت ملی را بارگذاری کنید.'],
				['license_card', 'کارت نظام پرستاری را بارگذاری کنید.']
			].forEach(function (pair) {
				var wrap = qs('.mns-na__file-wrap[data-field="' + pair[0] + '"]', form);
				var inp = wrap ? qs('input[type="file"]', wrap) : null;
				if (!hasDoc(wrap, inp)) {
					bad.push(markInvalid(wrap, pair[0], pair[1]));
					var fileEl = wrap ? qs('.mns-na__file', wrap) : null;
					if (fileEl) fileEl.classList.add('is-invalid');
				}
			});
			if (military && !military.hidden) {
				var mi = qs('input[type="file"]', military);
				if (mi && !hasDoc(military, mi)) {
					bad.push(markInvalid(military, 'military_card', 'کارت پایان خدمت یا معافیت را بارگذاری کنید.'));
					var mfile = qs('.mns-na__file', military);
					if (mfile) mfile.classList.add('is-invalid');
				}
			}

			var contractBox = qs('[data-field="accept_contract"]', form);
			var contractInp = contractBox ? qs('input[type="checkbox"]', contractBox) : null;
			if (contractInp && !contractInp.checked) {
				bad.push(markInvalid(contractBox, 'accept_contract', 'پذیرش قرارداد الزامی است.'));
			}
			var rulesBox = qs('[data-field="accept_rules"]', form);
			var rulesInp = rulesBox ? qs('input[type="checkbox"]', rulesBox) : null;
			if (rulesInp && !rulesInp.checked) {
				bad.push(markInvalid(rulesBox, 'accept_rules', 'برای ادامه، قوانین و مقررات همکاری را بپذیرید.'));
			}

			bad = bad.filter(Boolean);
			if (bad.length) {
				var first = bad[0];
				if (first && first.scrollIntoView) first.scrollIntoView({ behavior: 'smooth', block: 'center' });
				return false;
			}
			return true;
		}
		tabs.forEach(function (t) {
			t.addEventListener('click', function () {
				var n = Number(t.getAttribute('data-mns-na-tab'));
				if (n === 2 && !validateTab1()) return;
				show(n, true);
			});
		});
		nextBtn.addEventListener('click', function () {
			if (validateTab1()) show(2, true);
		});
		backBtn.addEventListener('click', function () { show(1, true); });

		/* ---------- tab 2: weekly schedule ---------- */
		var days = cfg.days || [];
		var slots = cfg.slots || [];
		var daysEl = qs('[data-mns-na-days]', root);
		var slotsEl = qs('[data-mns-na-slots]', root);
		var sumEl = qs('[data-mns-na-sum]', root);
		var selDays = {};
		var selSlots = {};
		var weekInit = cfg.week || {};
		Object.keys(weekInit).forEach(function (wd) {
			var list = weekInit[wd] || [];
			if (list.length) selDays[wd] = true;
			list.forEach(function (sid) { selSlots[sid] = true; });
		});
		function dayChip(label, on) {
			var b = document.createElement('button');
			b.type = 'button';
			b.className = 'mns-na__chip' + (on ? ' is-on' : '');
			b.setAttribute('aria-pressed', on ? 'true' : 'false');
			b.innerHTML = '<b></b>';
			b.firstChild.textContent = label;
			return b;
		}
		function slotHoursLabel(id, fallback) {
			var parts = String(id || '').split('-');
			var a = parseInt(parts[0], 10);
			var b = parseInt(parts[1], 10);
			if (isNaN(a) || isNaN(b)) return fallback || '';
			function pad(n) {
				return (n < 10 ? '0' : '') + n + ':00';
			}
			/* Latin digits + en-dash keep start→end order in RTL pages. */
			return pad(a) + ' – ' + pad(b);
		}
		function slotChip(s, on) {
			var b = document.createElement('button');
			b.type = 'button';
			b.className = 'mns-nvl__sl ' + (on ? 'is-on' : 'is-off');
			b.setAttribute('aria-pressed', on ? 'true' : 'false');
			var hours = slotHoursLabel(s.id, s.range || '');
			b.setAttribute('aria-label', (s.name || '') + (hours ? '، ' + hours : ''));
			b.title = s.name || hours || '';
			var top = document.createElement('span');
			top.className = 'mns-nvl__sltop';
			var ic = document.createElement('span');
			ic.className = 'mns-nvl__slic';
			ic.setAttribute('aria-hidden', 'true');
			ic.innerHTML = mnsSlotIconHtml(s.id);
			var hrs = document.createElement('small');
			hrs.setAttribute('dir', 'ltr');
			hrs.textContent = hours;
			top.appendChild(ic);
			top.appendChild(hrs);
			b.appendChild(top);
			if (s.name) {
				var name = document.createElement('b');
				name.textContent = s.name;
				b.appendChild(name);
			}
			return b;
		}
		function paintWeek() {
			daysEl.innerHTML = '';
			days.forEach(function (name, i) {
				var b = dayChip(name, !!selDays[i]);
				b.addEventListener('click', function () { selDays[i] = !selDays[i]; if (!selDays[i]) delete selDays[i]; setErr('week', ''); paintWeek(); });
				daysEl.appendChild(b);
			});
			slotsEl.innerHTML = '';
			slots.forEach(function (s) {
				var b = slotChip(s, !!selSlots[s.id]);
				b.addEventListener('click', function () { selSlots[s.id] = !selSlots[s.id]; if (!selSlots[s.id]) delete selSlots[s.id]; setErr('week', ''); paintWeek(); });
				slotsEl.appendChild(b);
			});
			var d = Object.keys(selDays).length;
			var s2 = Object.keys(selSlots).length;
			sumEl.textContent = d && s2 ? fa(d) + ' روز × ' + fa(s2) + ' بازه = ' + fa(d * s2) + ' بازه‌ی کاری در هفته' : '';
		}
		qsa('[data-mns-na-all]', root).forEach(function (btn) {
			btn.addEventListener('click', function () {
				var kind = btn.getAttribute('data-mns-na-all');
				if (kind === 'days') {
					var all = Object.keys(selDays).length === days.length;
					selDays = {};
					if (!all) days.forEach(function (n, i) { selDays[i] = true; });
				} else {
					var allS = Object.keys(selSlots).length === slots.length;
					selSlots = {};
					if (!allS) slots.forEach(function (s) { selSlots[s.id] = true; });
				}
				setErr('week', '');
				paintWeek();
			});
		});
		paintWeek();

		/* ---------- tab 2: regions (same chrome as nurse availability) ---------- */
		var provSel = qs('[data-mns-na-prov]', root);
		var citySel = qs('[data-mns-na-city]', root);
		var groupsEl = qs('[data-mns-na-groups]', root);
		var selH = qs('[data-mns-na-sel-h]', root);
		var draftEl = qs('[data-mns-na-draft]', root);
		var addBtnLabel = qs('[data-mns-na-add-label]', root);
		var xIconNa = (qs('[data-mns-na-x]', root) || {}).innerHTML || '';
		var iconCheckAllNa = (qs('[data-mns-na-check-all]', root) || {}).innerHTML || '';
		var iconClearAllNa = (qs('[data-mns-na-clear-all]', root) || {}).innerHTML || '';
		var data = null;
		var provByCode = {};
		var picked = []; /* {prov, city (name | '*'), districts:[int]} */
		var draft = { prov: '', city: '', districts: [] };
		var animKey = null;
		var initDone = false;
		function keyOf(prov, city) {
			return String(prov || '') + '|' + String(city || '');
		}
		function loadLocations(cb) {
			if (data) { cb(); return; }
			fetch(cfg.locationsUrl)
				.then(function (r) { if (!r.ok) throw new Error('http'); return r.json(); })
				.then(function (d) {
					data = d;
					(d.provinces || []).forEach(function (p) { provByCode[p.code] = p; });
					if (!initDone) {
						initDone = true;
						(cfg.regions || []).forEach(function (r) {
							var p = provByCode[r.prov];
							if (!p) return;
							if (!r.city_id) { picked.push({ prov: r.prov, city: '*', districts: [] }); return; }
							var idx = (p.ids || []).indexOf(String(r.city_id));
							if (idx > -1) picked.push({ prov: r.prov, city: p.cities[idx], districts: (r.districts || []).slice() });
						});
					}
					cb();
				})
				.catch(function () {
					setErr('add', 'فهرست شهرها بارگذاری نشد؛ صفحه را دوباره باز کنید.');
				});
		}
		function provName(code) {
			var p = (cfg.provinces || []).filter(function (x) { return x.code === code; })[0];
			return p ? p.name : code;
		}
		function districtsOf(prov, city) {
			if (!cfg.districts) return null;
			var key = String(prov || '').toUpperCase() + '|' + String(city || '');
			if (cfg.districts[key]) return cfg.districts[key];
			/* Fallback: match city name ignoring tiny spelling differences in the map keys. */
			var found = null;
			Object.keys(cfg.districts).forEach(function (k) {
				if (found) return;
				var parts = k.split('|');
				if (parts.length === 2 && parts[0].toUpperCase() === String(prov || '').toUpperCase() && parts[1] === city) {
					found = cfg.districts[k];
				}
			});
			return found;
		}
		function find(prov, city) {
			for (var i = 0; i < picked.length; i++) if (picked[i].prov === prov && picked[i].city === city) return i;
			return -1;
		}
		function provCityCount(code) {
			return provByCode[code] ? provByCode[code].cities.length : 0;
		}
		function buildDistrictCardNa(it, onChange) {
			var names = districtsOf(it.prov, it.city);
			if (!names) return null;
			var refresh = typeof onChange === 'function' ? onChange : function () { renderPicked(); };
			var card = document.createElement('div');
			card.className = 'mns-nvl__dcard' + (!it.districts.length ? ' is-warn' : '');
			var head = document.createElement('div');
			head.className = 'mns-nvl__dhead';
			var title = document.createElement('b');
			title.textContent = 'مناطق ' + it.city;
			var count = document.createElement('small');
			count.textContent = fa(it.districts.length) + ' از ' + fa(names.length);
			head.appendChild(title);
			head.appendChild(count);
			card.appendChild(head);
			var acts = document.createElement('div');
			acts.className = 'mns-nvl__dacts';
			var all = mnsDistrictActBtn('انتخاب همه', iconCheckAllNa);
			all.addEventListener('click', function () {
				it.districts = names.map(function (n, i) { return i + 1; });
				setErr('add', '');
				setErr('regions', '');
				refresh();
			});
			var clr = mnsDistrictActBtn('پاک‌کردن همه', iconClearAllNa);
			clr.addEventListener('click', function () {
				it.districts = [];
				setErr('add', '');
				setErr('regions', '');
				refresh();
			});
			acts.appendChild(all);
			acts.appendChild(clr);
			card.appendChild(acts);
			var chips = document.createElement('div');
			chips.className = 'mns-ncl__chips';
			names.forEach(function (n, i) {
				var num = i + 1;
				var label = document.createElement('label');
				label.className = 'mns-ncl__chip';
				label.title = n;
				var inp = document.createElement('input');
				inp.type = 'checkbox';
				inp.checked = it.districts.indexOf(num) > -1;
				inp.addEventListener('change', function () {
					var p = it.districts.indexOf(num);
					if (p > -1) it.districts.splice(p, 1);
					else it.districts.push(num);
					it.districts.sort(function (a, c) { return a - c; });
					setErr('add', '');
					setErr('regions', '');
					refresh();
				});
				var span = document.createElement('span');
				span.textContent = fa(num);
				label.appendChild(inp);
				label.appendChild(span);
				chips.appendChild(label);
			});
			card.appendChild(chips);
			if (!it.districts.length) {
				var warn = document.createElement('p');
				warn.className = 'mns-nvl__dwarn';
				warn.textContent = 'حداقل یک منطقه انتخاب کنید.';
				card.appendChild(warn);
			}
			return card;
		}
		function syncAddLabel() {
			if (!addBtnLabel) return;
			var names = districtsOf(provSel.value, citySel.value);
			addBtnLabel.textContent = names ? 'افزودن مناطق' : 'افزودن شهر';
		}
		function renderDraft() {
			syncAddLabel();
			if (!draftEl) return;
			draftEl.innerHTML = '';
			var code = provSel.value;
			var city = citySel.value;
			if (!code || !city) {
				draft = { prov: '', city: '', districts: [] };
				return;
			}
			var names = districtsOf(code, city);
			if (!names) {
				draft = { prov: '', city: '', districts: [] };
				return;
			}
			var isNewDraft = draft.prov !== code || draft.city !== city;
			if (isNewDraft) {
				draft = { prov: code, city: city, districts: [] };
			}
			var card = buildDistrictCardNa(draft, renderDraft);
			if (card) {
				if (isNewDraft) card.classList.add('is-enter');
				draftEl.appendChild(card);
			}
		}
		function renderPicked() {
			if (!groupsEl || !selH) return;
			var entering = animKey;
			animKey = null;
			var provSet = {};
			var cities = 0;
			picked.forEach(function (s) {
				provSet[s.prov] = true;
				cities += s.city === '*' ? provCityCount(s.prov) || 1 : 1;
			});
			var np = Object.keys(provSet).length;
			selH.textContent = picked.length
				? 'مناطق فعالیت شما · ' + fa(np) + ' استان، ' + fa(cities) + ' شهر'
				: 'هنوز شهری اضافه نکرده‌اید.';
			groupsEl.innerHTML = '';
			Object.keys(provSet).forEach(function (code) {
				var g = document.createElement('div');
				g.className = 'mns-nvl__grp';
				var gn = document.createElement('b');
				gn.className = 'mns-nvl__grpname';
				gn.textContent = provName(code);
				g.appendChild(gn);
				var chips = document.createElement('div');
				chips.className = 'mns-nvl__chips';
				picked.filter(function (s) { return s.prov === code; }).forEach(function (s) {
					var isNew = entering && keyOf(s.prov, s.city) === entering;
					var chip = document.createElement('span');
					chip.className = 'mns-nvl__chip' + (s.city === '*' ? ' is-all' : '') + (isNew ? ' is-enter' : '');
					var label = s.city === '*'
						? 'همه‌ی شهرها' + (provCityCount(code) ? ' (' + fa(provCityCount(code)) + ')' : '')
						: s.city + (districtsOf(s.prov, s.city) && s.districts.length ? ' · ' + fa(s.districts.length) + ' منطقه' : '');
					var lab = document.createElement('span');
					lab.textContent = label;
					chip.appendChild(lab);
					var x = document.createElement('button');
					x.type = 'button';
					x.className = 'mns-nvl__chip-x';
					x.setAttribute('aria-label', 'حذف ' + (s.city === '*' ? 'همه‌ی شهرهای ' + provName(code) : s.city));
					x.innerHTML = xIconNa;
					x.addEventListener('click', function () {
						var i = find(s.prov, s.city);
						if (i > -1) picked.splice(i, 1);
						setErr('regions', '');
						renderPicked();
					});
					chip.appendChild(x);
					chips.appendChild(chip);
					var dcard = s.city === '*' ? null : buildDistrictCardNa(s);
					if (dcard) {
						if (isNew) dcard.classList.add('is-enter');
						chips.appendChild(dcard);
					}
				});
				g.appendChild(chips);
				groupsEl.appendChild(g);
			});
		}
		provSel.addEventListener('change', function () {
			setErr('add', '');
			var code = provSel.value;
			citySel.innerHTML = '<option value="">' + (code ? 'در حال بارگذاری…' : 'ابتدا استان را انتخاب کنید') + '</option>';
			citySel.disabled = !code;
			citySel.dispatchEvent(new Event('change'));
			if (!code) return;
			loadLocations(function () {
				if (provSel.value !== code || !provByCode[code]) return;
				citySel.innerHTML = '<option value="">انتخاب کنید</option>';
				provByCode[code].cities.forEach(function (name) {
					var o = document.createElement('option');
					o.value = name;
					o.textContent = name;
					citySel.appendChild(o);
				});
				citySel.disabled = false;
				citySel.dispatchEvent(new Event('change'));
			});
		});
		citySel.addEventListener('change', function () {
			setErr('add', '');
			renderDraft();
		});
		qs('[data-mns-na-add]', root).addEventListener('click', function () {
			setErr('add', '');
			var code = provSel.value;
			var city = citySel.value;
			if (!code) { setErr('add', 'اول استان را انتخاب کنید.'); return; }
			if (!city) { setErr('add', 'شهر را انتخاب کنید.'); return; }
			if (find(code, '*') > -1) { setErr('add', 'همه‌ی شهرهای این استان قبلاً اضافه شده است.'); return; }
			if (find(code, city) > -1) { setErr('add', 'این شهر قبلاً اضافه شده است.'); return; }
			var names = districtsOf(code, city);
			var dists = [];
			if (names) {
				dists = (draft.prov === code && draft.city === city) ? draft.districts.slice() : [];
				if (!dists.length) {
					setErr('add', 'حداقل یک منطقه انتخاب کنید.');
					return;
				}
			}
			picked.push({ prov: code, city: city, districts: dists });
			draft = { prov: '', city: '', districts: [] };
			animKey = keyOf(code, city);
			setErr('regions', '');
			renderPicked();
			citySel.value = '';
			citySel.dispatchEvent(new Event('change'));
		});
		qs('[data-mns-na-addall]', root).addEventListener('click', function () {
			setErr('add', '');
			var code = provSel.value;
			if (!code) { setErr('add', 'اول استان را انتخاب کنید.'); return; }
			if (find(code, '*') > -1) { setErr('add', 'همه‌ی شهرهای این استان قبلاً اضافه شده است.'); return; }
			picked = picked.filter(function (p) { return p.prov !== code; });
			picked.push({ prov: code, city: '*', districts: [] });
			animKey = keyOf(code, '*');
			setErr('regions', '');
			renderPicked();
		});

		/* ---------- submit ---------- */
		form.addEventListener('submit', function (e) {
			if (current !== 2) {
				e.preventDefault();
				if (validateTab1()) show(2, true);
				return;
			}
			var ok = true;
			var weekBox = qs('[data-field="week"]', root);
			var regBox = qs('[data-field="regions"]', root);
			if (weekBox) weekBox.classList.remove('is-invalid');
			if (regBox) regBox.classList.remove('is-invalid');
			setErr('week', '');
			setErr('regions', '');
			if (!Object.keys(selDays).length || !Object.keys(selSlots).length) {
				setErr('week', 'حداقل یک روز و یک بازه‌ی ساعتی انتخاب کنید.');
				if (weekBox) weekBox.classList.add('is-invalid');
				ok = false;
			}
			if (!picked.length) {
				setErr('regions', 'حداقل یک شهر اضافه کنید.');
				if (regBox) regBox.classList.add('is-invalid');
				ok = false;
			} else {
				var needs = picked.filter(function (it) { return it.city !== '*' && districtsOf(it.prov, it.city) && !it.districts.length; });
				if (needs.length) {
					setErr('regions', 'برای ' + needs[0].city + ' حداقل یک منطقه انتخاب کنید.');
					if (regBox) regBox.classList.add('is-invalid');
					ok = false;
				}
			}
			if (!data && picked.length) {
				setErr('regions', 'فهرست شهرها هنوز بارگذاری نشده است؛ چند لحظه بعد دوباره تلاش کنید.');
				if (regBox) regBox.classList.add('is-invalid');
				ok = false;
			}
			if (!ok) {
				e.preventDefault();
				var firstBad = (weekBox && weekBox.classList.contains('is-invalid') ? weekBox : regBox);
				if (firstBad && firstBad.scrollIntoView) firstBad.scrollIntoView({ behavior: 'smooth', block: 'center' });
				return;
			}
			var week = {};
			Object.keys(selDays).forEach(function (wd) {
				week[wd] = slots.filter(function (s) { return selSlots[s.id]; }).map(function (s) { return s.id; });
			});
			var regions = picked.map(function (it) {
				var p = provByCode[it.prov];
				var id = 0;
				if (it.city !== '*') {
					var idx = p ? p.cities.indexOf(it.city) : -1;
					id = idx > -1 ? Number(p.ids[idx]) : 0;
				}
				return { prov: it.prov, city_id: id, districts: it.districts };
			});
			qs('[data-mns-na-week]', root).value = JSON.stringify(week);
			qs('[data-mns-na-regions]', root).value = JSON.stringify(regions);
			if (pendingUploads) {
				/* wait for the documents, then send the form (full page post) */
				e.preventDefault();
				submitAfterUploads = true;
			}
			submitBtn.disabled = true;
			submitBtn.classList.add('is-loading');
		});

		show(cfg.startTab === 2 ? 2 : 1, false);
		if (cfg.errField) {
			var badField = qs('[data-field="' + cfg.errField + '"]', root);
			if (badField) badField.classList.add('is-invalid');
			if (cfg.errMsg) setErr(cfg.errField, cfg.errMsg);
		}
	}

	/* Patient dashboard "quick order": a short card (search + category row) and one full-catalog sheet.
	   The sheet is moved to <body> so the panel shell cannot clip it; it slides up on phones, fades in as a dialog on wide screens. */
	/*
	 * Service finder. Dashboard: a card + an «all services» sheet. Order page (no service chosen yet):
	 * the same finder inline ([data-mns-finder-inline]) — no open/close, search focused on wide screens.
	 */
	function initQuickOrder() {
		var inline = qs('[data-mns-finder-inline]');
		var root = inline || qs('[data-mns-qo]');
		var sheet = inline || qs('[data-mns-qo-sheet]');
		if (!root || !sheet) return;
		if (!inline) document.body.appendChild(sheet);

		var panel = qs('.mns-qo-sheet__panel', sheet);
		var input = qs('[data-mns-qo-q]', sheet);
		var chips = qsa('[data-mns-qo-chip]', sheet);
		var groups = qsa('[data-mns-qo-group]', sheet);
		var rows = qsa('[data-mns-qo-row]', sheet);
		var countEl = qs('[data-mns-qo-count]', sheet);
		var emptyEl = qs('[data-mns-qo-empty]', sheet);
		var listEl = qs('[data-mns-qo-list]', sheet);
		var opener = null;
		var closeTimer = 0;
		var cat = '';

		/* Persian-friendly matching: Arabic ي/ك, digits, half-spaces and diacritics must not make a search miss. */
		function norm(s) {
			return String(s || '')
				.replace(/ي/g, 'ی')
				.replace(/ك/g, 'ک')
				.replace(/[٠-٩]/g, function (d) { return String(d.charCodeAt(0) - 0x0660); })
				.replace(/[۰-۹]/g, function (d) { return String(d.charCodeAt(0) - 0x06F0); })
				.replace(/[ً-ٰٟ‌‍‎‏]/g, '')
				.toLowerCase()
				.replace(/\s+/g, ' ')
				.trim();
		}
		rows.forEach(function (row) {
			row.__t = norm(row.getAttribute('data-text'));
		});
		function fa(n) {
			try { return Number(n).toLocaleString('fa-IR'); } catch (e) { return String(n); }
		}

		function filter() {
			var words = norm(input.value).split(' ').filter(Boolean);
			var shown = 0;
			groups.forEach(function (g) {
				var inCat = !cat || g.getAttribute('data-mns-qo-group') === cat;
				var any = false;
				qsa('[data-mns-qo-row]', g).forEach(function (row) {
					var ok = inCat && words.every(function (w) { return row.__t.indexOf(w) > -1; });
					row.hidden = !ok;
					if (ok) { any = true; shown++; }
				});
				g.hidden = !any;
			});
			if (emptyEl) emptyEl.hidden = shown > 0;
			if (countEl) countEl.textContent = words.length && shown > 0 ? fa(shown) + ' ' + 'نتیجه' : '';
			if (countEl) countEl.hidden = !(words.length && shown > 0);
		}

		function setCat(slug) {
			cat = slug || '';
			chips.forEach(function (c) {
				var on = (c.getAttribute('data-mns-qo-chip') || '') === cat;
				c.classList.toggle('is-active', on);
				c.setAttribute('aria-pressed', on ? 'true' : 'false');
				if (on && c.scrollIntoView) {
					try { c.scrollIntoView({ block: 'nearest', inline: 'center' }); } catch (e) { /* older browsers */ }
				}
			});
			filter();
			if (listEl) listEl.scrollTop = 0;
		}

		function open(slug, focusSearch, from) {
			window.clearTimeout(closeTimer);
			opener = from || document.activeElement;
			input.value = '';
			setCat(slug);
			sheet.hidden = false;
			document.documentElement.classList.add('mns-qo-lock');
			/* reflow so the transition runs from the closed position */
			void sheet.offsetWidth;
			sheet.classList.add('is-open');
			window.setTimeout(function () {
				if (focusSearch) input.focus();
				else panel.focus({ preventScroll: true });
			}, 60);
		}
		function close() {
			if (sheet.hidden) return;
			sheet.classList.remove('is-open');
			document.documentElement.classList.remove('mns-qo-lock');
			closeTimer = window.setTimeout(function () {
				sheet.hidden = true;
			}, 300);
			if (opener && opener.focus) opener.focus({ preventScroll: true });
		}

		qsa('[data-mns-qo-open]', root).forEach(function (btn) {
			btn.addEventListener('click', function () {
				open('', btn.getAttribute('data-mns-qo-open') === 'search', btn);
			});
		});
		qsa('[data-mns-qo-cat]', root).forEach(function (a) {
			a.addEventListener('click', function (e) {
				e.preventDefault();
				open(a.getAttribute('data-mns-qo-cat'), false, a);
			});
		});
		qsa('[data-mns-qo-close]', sheet).forEach(function (b) {
			b.addEventListener('click', close);
		});
		chips.forEach(function (c) {
			c.addEventListener('click', function () {
				setCat(c.getAttribute('data-mns-qo-chip'));
			});
		});
		input.addEventListener('input', function () {
			/* typing searches everywhere, so a leftover category filter must not hide the answer */
			if (cat) {
				cat = '';
				chips.forEach(function (c) {
					var on = !(c.getAttribute('data-mns-qo-chip'));
					c.classList.toggle('is-active', on);
					c.setAttribute('aria-pressed', on ? 'true' : 'false');
				});
			}
			filter();
			if (listEl) listEl.scrollTop = 0;
		});
		if (!inline) sheet.addEventListener('keydown', function (e) {
			if (e.key === 'Escape') {
				e.preventDefault();
				close();
				return;
			}
			if (e.key !== 'Tab') return;
			var f = qsa('button, a[href], input', panel).filter(function (el) {
				return !el.disabled && el.offsetParent !== null;
			});
			if (!f.length) return;
			var first = f[0];
			var last = f[f.length - 1];
			if (e.shiftKey && (document.activeElement === first || document.activeElement === panel)) {
				e.preventDefault();
				last.focus();
			} else if (!e.shiftKey && document.activeElement === last) {
				e.preventDefault();
				first.focus();
			}
		});

		if (inline) {
			/* Search typed elsewhere (landing page hero) arrives as ?mns_q=…; it only ever fills the input's value. */
			try {
				var preQ = new URLSearchParams(window.location.search).get('mns_q');
				if (preQ) input.value = String(preQ).slice(0, 60);
			} catch (eQ) { /* old browsers */ }
		}
		filter();
		if (inline) {
			if (window.matchMedia && window.matchMedia('(min-width: 768px)').matches) {
				try { input.focus({ preventScroll: true }); } catch (eF) { input.focus(); }
			}
			return;
		}
		if (window.location.hash === '#mns-all-services') open('', false, null);
	}

	function initAvailTabs() {
		var root = qs('[data-mns-avail-tabs]');
		if (!root) return;
		var tabs = qsa('[role="tab"][data-mns-tab]', root);
		var panels = qsa('[data-mns-tab-panel]', root);
		if (!tabs.length || !panels.length) return;

		function activate(slug, focusTab) {
			tabs.forEach(function (tab) {
				var on = tab.getAttribute('data-mns-tab') === slug;
				tab.classList.toggle('is-active', on);
				tab.setAttribute('aria-selected', on ? 'true' : 'false');
				tab.tabIndex = on ? 0 : -1;
				if (on && focusTab) tab.focus();
			});
			panels.forEach(function (panel) {
				var on = panel.getAttribute('data-mns-tab-panel') === slug;
				if (on) panel.removeAttribute('hidden');
				else panel.setAttribute('hidden', '');
			});
			try {
				var url = new URL(window.location.href);
				url.searchParams.set('mns_tab', slug);
				window.history.replaceState({}, '', url.toString());
			} catch (e) {}
		}

		tabs.forEach(function (tab, index) {
			tab.addEventListener('click', function () {
				activate(tab.getAttribute('data-mns-tab') || 'status', false);
			});
			tab.addEventListener('keydown', function (ev) {
				var key = ev.key;
				var next = -1;
				if (key === 'ArrowLeft' || key === 'ArrowRight') {
					ev.preventDefault();
					var dir = key === 'ArrowLeft' ? 1 : -1; // RTL: Left = next visually
					next = (index + dir + tabs.length) % tabs.length;
				} else if (key === 'Home') {
					ev.preventDefault();
					next = 0;
				} else if (key === 'End') {
					ev.preventDefault();
					next = tabs.length - 1;
				}
				if (next > -1) {
					activate(tabs[next].getAttribute('data-mns-tab') || 'status', true);
				}
			});
		});
	}

	function initInvoiceView() {
		var root = qs('[data-mns-invoice]');
		if (!root) return;
		var total = parseInt(root.getAttribute('data-mns-invoice-total') || '0', 10) || 0;
		var payBtns = qsa('[data-mns-invoice-pay]');
		var livePay = root.getAttribute('data-mns-live') === '1';
		var payApi = root.getAttribute('data-mns-pay-api') || '';
		var restNonce = root.getAttribute('data-mns-rest-nonce') || (window.mnsPublic && window.mnsPublic.restNonce) || '';
		/* Wallet: one choice shown twice (card + phone bar); money moves only after the confirm dialog. */
		var switches = qsa('[data-mns-wallet-switch]', root);
		var useWallet = false;
		var split = parseInt(root.getAttribute('data-mns-split') || '0', 10) || 0;
		var gatewayNote = qs('[data-mns-gateway-note]', root);
		var gatewayText = gatewayNote ? gatewayNote.textContent : '';
		function setWallet(on) {
			useWallet = on;
			switches.forEach(function (s) { s.checked = on; });
			payBtns.forEach(function (b) {
				var label = qs('[data-mns-pay-label]', b);
				if (label) label.textContent = root.getAttribute(on ? 'data-mns-label-wallet' : 'data-mns-label-online') || label.textContent;
			});
			qsa('[data-mns-split-line]', root).forEach(function (line) { line.hidden = !on; });
			if (!gatewayNote) return;
			gatewayNote.hidden = on && !split;
			gatewayNote.textContent = on && split ? gatewayNote.getAttribute('data-mns-split-note') : gatewayText;
		}
		switches.forEach(function (s) {
			s.addEventListener('change', function () { setWallet(s.checked); });
		});
		if (switches.length) setWallet(false); /* the browser may restore a ticked box */

		var walletDlg = document.getElementById('mns-wallet-dialog');
		function openWalletDialog() {
			if (!walletDlg) return;
			var err = qs('[data-mns-wallet-error]', walletDlg);
			if (err) err.hidden = true;
			walletDlg.removeAttribute('hidden');
			document.documentElement.classList.add('mns-drawer-open');
			var panel = qs('.mns-dialog__panel', walletDlg);
			if (panel) panel.focus({ preventScroll: true });
		}
		var confirmBtn = walletDlg ? qs('[data-mns-wallet-confirm]', walletDlg) : null;
		if (confirmBtn) {
			confirmBtn.addEventListener('click', function () {
				if (confirmBtn.disabled || confirmBtn.classList.contains('is-loading')) return;
				var api = root.getAttribute('data-mns-wallet-api') || '';
				var errBox = qs('[data-mns-wallet-error]', walletDlg);
				setBtnLoading(confirmBtn, true);
				if (errBox) errBox.hidden = true;
				function fail(msg) {
					setBtnLoading(confirmBtn, false);
					if (errBox) {
						errBox.textContent = msg || t('pay_wallet_fail', 'پرداخت از کیف پول انجام نشد.');
						errBox.hidden = false;
					}
				}
				if (!livePay || !api) {
					/* Static preview: nothing is paid. */
					var preview = payBtns[0] && payBtns[0].getAttribute('data-mns-pay-url');
					if (preview) window.location.href = preview;
					return;
				}
				fetch(api + (api.indexOf('?') >= 0 ? '&' : '?') + '_envelope=1', {
					method: 'POST',
					credentials: 'same-origin',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
					body: JSON.stringify({ amount: total })
				})
					.then(function (r) { return r.json(); })
					.then(function (raw) {
						var body = raw && raw.body ? raw.body : raw;
						if (body && body.ok && body.data && body.data.redirect_url) {
							window.location.href = body.data.redirect_url;
							return;
						}
						fail(body && body.error && body.error.message);
					})
					.catch(function () {
						fail(t('pay_wallet_unknown', 'ارتباط قطع شد. پیش از تلاش دوباره صفحه را تازه کنید.'));
					});
			});
		}

		payBtns.forEach(function (btn) {
			btn.addEventListener('click', function () {
				if (btn.disabled) return;
				if (useWallet && !split) {
					openWalletDialog();
					return;
				}
				payBtns.forEach(function (b) {
					setBtnLoading(b, true);
				});
				if (livePay && payApi && restNonce) {
					fetch(payApi + (payApi.indexOf('?') >= 0 ? '&' : '?') + '_envelope=1', {
						method: 'POST',
						credentials: 'same-origin',
						headers: {
							'Content-Type': 'application/json',
							'X-WP-Nonce': restNonce
						},
						body: JSON.stringify(useWallet && split ? { wallet_part: split } : {})
					})
						.then(function (r) { return r.json(); })
						.then(function (raw) {
							var body = raw && raw.body ? raw.body : raw;
							if (body && body.ok && body.data && body.data.redirect_url) {
								window.location.href = body.data.redirect_url;
								return;
							}
							payBtns.forEach(function (b) {
								setBtnLoading(b, false);
							});
							setWallet(useWallet);
							var msg = (body && body.error && body.error.message) || t('pay_fail', 'شروع پرداخت ممکن نشد.');
							window.alert(msg);
						})
						.catch(function () {
							payBtns.forEach(function (b) {
								setBtnLoading(b, false);
							});
							setWallet(useWallet);
							window.alert(t('pay_fail', 'شروع پرداخت ممکن نشد.'));
						});
					return;
				}
				/* Admin / fixture preview: soft redirect to success fixture. */
				var url = btn.getAttribute('data-mns-pay-url');
				setTimeout(function () {
					if (url) window.location.href = url;
				}, 900);
			});
		});

		var dlg = document.getElementById('mns-dispute-dialog');
		var form = dlg ? qs('[data-mns-dispute-form]', dlg) : null;
		if (dlg && dlg.hasAttribute('data-mns-autoopen')) {
			var opener = qs('[data-mns-dispute-open]');
			if (opener) opener.click();
		}
		if (form) {
			form.addEventListener('submit', function (e) {
				e.preventDefault();
				var reason = qs('textarea', form);
				if (reason && !reason.value.trim()) {
					reason.focus();
					return;
				}
				var api = form.getAttribute('data-mns-dispute-api') || '';
				var send = qs('[type="submit"]', form);
				var errBox = qs('[data-mns-dispute-error]', form);
				var failed = function (msg) {
					if (send) send.disabled = false;
					if (errBox) {
						errBox.textContent = msg || 'ثبت اعتراض ممکن نشد. دوباره تلاش کنید.';
						errBox.hidden = false;
					}
				};
				if (!api || !restNonce) {
					failed('');
					return;
				}
				if (send) {
					if (send.disabled) return;
					send.disabled = true;
				}
				if (errBox) errBox.hidden = true;
				fetch(api + (api.indexOf('?') >= 0 ? '&' : '?') + '_envelope=1', {
					method: 'POST',
					credentials: 'same-origin',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
					body: JSON.stringify({
						reason: reason ? reason.value.trim() : '',
						lines: qsa('input[name="lines[]"]:checked', form).map(function (el) { return parseInt(el.value, 10); })
					})
				})
					.then(function (r) { return r.json(); })
					.then(function (raw) {
						var body = raw && raw.body ? raw.body : raw;
						if (body && body.ok) {
							showDisputed();
							return;
						}
						failed((body && body.error && body.error.message) || '');
					})
					.catch(function () { failed(''); });
			});
			/* Only after the server has stored it: the page shows the locked state. */
			var showDisputed = function () {
				dlg.setAttribute('hidden', '');
				if (!qs('.mns-dialog:not([hidden])')) document.documentElement.classList.remove('mns-drawer-open');
				var chip = qs('[data-mns-invoice-status] .mns-ostatus', root);
				if (chip) {
					chip.className = 'mns-ostatus mns-ostatus--inv-dispute';
					var lbl = qs('.mns-ostatus__label', chip);
					if (lbl) lbl.textContent = t('dispute', 'اعتراض در حال بررسی');
				}
				payBtns.forEach(function (b) { b.disabled = true; });
				switches.forEach(function (el) { el.disabled = true; });
				qsa('[data-mns-pay-locked], [data-mns-dispute-note]', root).forEach(function (el) { el.hidden = false; });
				qsa('[data-mns-dispute-open]', root).forEach(function (el) { el.hidden = true; });
				var note = qs('[data-mns-dispute-note]', root);
				if (note) note.scrollIntoView({ behavior: 'smooth', block: 'center' });
			};
		}
	}

	/* Nurse order view: the note about a finished visit (saved only when the button is pressed). */
	document.addEventListener('submit', function (e) {
		var form = e.target && e.target.matches && e.target.matches('[data-mns-review-form]') ? e.target : null;
		if (!form) return;
		e.preventDefault();
		var send = qs('[type="submit"]', form);
		var box = qs('[data-mns-review-error]', form);
		var picked = qs('input[name="score"]:checked', form);
		var fail = function (msg) {
			setBtnLoading(send, false);
			box.textContent = msg || 'ثبت نشد، دوباره تلاش کنید.';
			box.hidden = false;
		};
		if (send.disabled) return;
		if (!picked) {
			fail('یک امتیاز انتخاب کنید.');
			return;
		}
		box.hidden = true;
		setBtnLoading(send, true);
		var api = form.getAttribute('data-mns-review-api');
		fetch(api + (api.indexOf('?') >= 0 ? '&' : '?') + '_envelope=1', {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': form.getAttribute('data-mns-review-nonce') },
			body: JSON.stringify({ score: parseInt(picked.value, 10), comment: qs('textarea', form).value })
		})
			.then(function (r) { return r.json(); })
			.then(function (raw) {
				var body = raw && raw.body ? raw.body : raw;
				if (body && body.ok) {
					window.location.reload();
					return;
				}
				fail(body && body.error && body.error.message);
			})
			.catch(function () { fail(''); });
	});

	function initOrdersList() {
		var root = qs('[data-mns-orders]');
		if (!root) return;

		var mobile = window.matchMedia ? window.matchMedia('(max-width: 767px)') : { matches: false };
		var sheet = qs('[data-mns-order-sheet]');
		var cancelDlg = qs('[data-mns-order-cancel-dialog]');
		var form = qs('[data-mns-orders-form]', root);
		var searchInput = qs('[data-mns-orders-q]', root);
		var filterBtn = qs('[data-mns-orders-filter-toggle]', root);
		var openMenu = null;
		var cancelRow = null;
		var controller = null;

		/* Fixed overlays must not be trapped under `.mns-dash { isolation: isolate }`. */
		[sheet, cancelDlg].forEach(function (el) {
			if (el && el.parentElement !== document.body) document.body.appendChild(el);
		});

		if (searchInput) {
			var desk = searchInput.getAttribute('placeholder') || '';
			var mob = searchInput.getAttribute('data-mns-placeholder-mobile') || desk;
			var syncPlaceholder = function () {
				searchInput.setAttribute('placeholder', mobile.matches ? mob : desk);
			};
			syncPlaceholder();
			if (mobile.addEventListener) mobile.addEventListener('change', syncPlaceholder);
			searchInput.addEventListener('keydown', function (e) {
				if (e.key !== 'Enter' || !form) return;
				e.preventDefault();
				submitOrdersForm();
			});
		}

		if (filterBtn && form) {
			var filterShell = qs('[data-mns-ofilters-collapse]', root) || form.closest('.mns-ofilters-collapse');
			filterBtn.addEventListener('click', function () {
				var open;
				if (filterShell) {
					open = !filterShell.classList.contains('is-open');
					filterShell.classList.toggle('is-open', open);
					if ('inert' in filterShell) filterShell.inert = !open;
				} else {
					open = form.hasAttribute('hidden');
					if (open) form.removeAttribute('hidden');
					else form.setAttribute('hidden', '');
				}
				filterBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
			});
		}

		/* —— In-place refresh (same flow as ARP initAjaxLists, without a custom endpoint) —— */
		function formUrl() {
			var params = new URLSearchParams();
			new FormData(form).forEach(function (value, key) {
				if (String(value).trim() !== '') params.append(key, value);
			});
			var url = new URL(form.getAttribute('action') || window.location.href, window.location.href);
			url.search = params.toString();
			return url.href;
		}

		function submitOrdersForm() {
			if (!form) return;
			if (form.requestSubmit) form.requestSubmit();
			else form.dispatchEvent(new Event('submit', { cancelable: true, bubbles: true }));
		}

		function syncForm(url) {
			if (!form) return;
			var params = new URL(url, window.location.href).searchParams;
			var fields = Array.prototype.slice.call(form.elements);
			if (searchInput && fields.indexOf(searchInput) === -1) fields.push(searchInput);
			fields.forEach(function (el) {
				if (!el.name || el.type === 'hidden' || el.type === 'submit') return;
				var value = params.get(el.name) || '';
				if (el.value === value) return;
				el.value = value;
				if (el.tagName === 'SELECT') {
					/* Refresh ARP's custom select label without triggering its auto-submit. */
					var shell = el.parentElement && el.parentElement.querySelector('.arp-select__trigger');
					if (shell) {
						var opt = el.options[el.selectedIndex];
						shell.textContent = opt ? opt.textContent.trim() : '';
						shell.classList.toggle('is-placeholder', !el.value);
					}
				}
			});
		}

		function swap(doc) {
			qsa('[data-mns-swap]', root).forEach(function (region) {
				var key = region.getAttribute('data-mns-swap');
				var next = doc.querySelector('[data-mns-orders] [data-mns-swap="' + key + '"]');
				if (next) region.innerHTML = next.innerHTML;
			});
			var reset = qs('[data-mns-filters-reset]', root);
			var nextReset = doc.querySelector('[data-mns-orders] [data-mns-filters-reset]');
			if (reset && nextReset) reset.hidden = nextReset.hasAttribute('hidden');
		}

		function load(url, push) {
			if (!window.fetch || !window.DOMParser) {
				window.location.href = url;
				return;
			}
			closeMenu(false);
			if (controller) controller.abort();
			controller = window.AbortController ? new AbortController() : null;
			var regions = qsa('[data-mns-swap]', root);
			regions.forEach(function (r) {
				r.classList.add('is-loading');
				r.setAttribute('aria-busy', 'true');
			});
			fetch(url, { credentials: 'same-origin', signal: controller ? controller.signal : undefined })
				.then(function (res) {
					if (!res.ok) throw new Error(t('load_failed', 'بارگذاری نشد'));
					return res.text();
				})
				.then(function (html) {
					var doc = new DOMParser().parseFromString(html, 'text/html');
					if (!doc.querySelector('[data-mns-orders]')) throw new Error(t('load_failed', 'بارگذاری نشد'));
					swap(doc);
					if (push) window.history.pushState({ mnsOrders: true }, '', url);
					var list = qs('[data-mns-swap="list"]', root);
					if (list && list.getBoundingClientRect().top < 0) list.scrollIntoView({ behavior: 'smooth', block: 'start' });
				})
				.catch(function (err) {
					if (err && err.name === 'AbortError') return;
					showNoticeNear(root, (err && err.message) || t('load_failed', 'بارگذاری نشد'), true);
				})
				.then(function () {
					qsa('[data-mns-swap]', root).forEach(function (r) {
						r.classList.remove('is-loading');
						r.setAttribute('aria-busy', 'false');
					});
				});
		}

		if (form) {
			form.addEventListener('submit', function (e) {
				e.preventDefault();
				load(formUrl(), true);
			});
		}

		window.addEventListener('popstate', function () {
			syncForm(window.location.href);
			load(window.location.href, false);
		});

		/* —— ⋯ menu / sheet / cancel —— */
		function showDialog(el) {
			if (!el) return;
			if (el.parentElement !== document.body) {
				document.body.appendChild(el);
			}
			el.removeAttribute('hidden');
			document.documentElement.classList.add('mns-drawer-open');
			if (el.classList.contains('mns-dialog--sheet')) {
				el.classList.remove('is-open');
				void el.offsetWidth;
				requestAnimationFrame(function () {
					el.classList.add('is-open');
				});
			} else {
				el.classList.add('is-open');
			}
			var panel = qs('.mns-dialog__panel', el);
			if (panel) panel.focus({ preventScroll: true });
		}

		function hideDialog(el) {
			if (!el) return;
			var finish = function () {
				el.classList.remove('is-open');
				el.setAttribute('hidden', '');
				if (!qs('.mns-dialog:not([hidden])')) {
					document.documentElement.classList.remove('mns-drawer-open');
				}
			};
			if (el.classList.contains('mns-dialog--sheet') && el.classList.contains('is-open') && !el.hasAttribute('hidden')) {
				el.classList.remove('is-open');
				var panel = qs('.mns-dialog__panel', el);
				var done = false;
				var complete = function () {
					if (done) return;
					done = true;
					finish();
				};
				if (panel) {
					panel.addEventListener('transitionend', function onEnd(ev) {
						if (ev.target !== panel) return;
						if (ev.propertyName && ev.propertyName.indexOf('transform') === -1) return;
						panel.removeEventListener('transitionend', onEnd);
						complete();
					});
				}
				window.setTimeout(complete, 420);
				return;
			}
			finish();
		}

		function closeMenu(focusTrigger) {
			if (!openMenu) return;
			openMenu.menu.setAttribute('hidden', '');
			openMenu.menu.classList.remove('is-fixed');
			openMenu.menu.style.top = '';
			openMenu.menu.style.left = '';
			openMenu.btn.setAttribute('aria-expanded', 'false');
			openMenu.row.classList.remove('is-menu-open');
			if (focusTrigger) openMenu.btn.focus({ preventScroll: true });
			openMenu = null;
		}

		/* Anchor the popover to its actions cell with fixed positioning so table scroll wraps can't clip it. */
		function placeMenu(menu, anchor) {
			var rect = anchor.getBoundingClientRect();
			menu.classList.add('is-fixed');
			var width = menu.offsetWidth;
			var height = menu.offsetHeight;
			var vw = document.documentElement.clientWidth;
			var left = Math.max(8, Math.min(rect.right - width, vw - width - 8));
			var top = rect.bottom + 8;
			if (top + height > window.innerHeight - 8 && rect.top - height - 8 > 8) top = rect.top - height - 8;
			menu.style.left = left + 'px';
			menu.style.top = top + 'px';
		}

		function openCancel(row) {
			if (!cancelDlg || !row) return;
			cancelRow = row;
			var text = qs('[data-mns-order-cancel-text]', cancelDlg);
			if (text) text.textContent = row.getAttribute('data-mns-cancel-text') || '';
			var code = qs('[data-mns-order-cancel-code]', cancelDlg);
			var trigger = qs('[data-mns-order-cancel]', row);
			if (code && trigger) code.value = trigger.getAttribute('data-mns-order-cancel') || '';
			var reason = qs('textarea', cancelDlg);
			if (reason) reason.value = '';
			showDialog(cancelDlg);
		}

		function openSheet(row, menu) {
			if (!sheet) return;
			var title = qs('[data-mns-order-sheet-title]', sheet);
			var list = qs('[data-mns-order-sheet-list]', sheet);
			if (title) title.textContent = row.getAttribute('data-mns-order-title') || '';
			if (list) {
				list.innerHTML = '';
				qsa(':scope > li', menu).forEach(function (li) {
					var clone = li.cloneNode(true);
					var cancelBtn = qs('[data-mns-order-cancel]', clone);
					if (cancelBtn) {
						cancelBtn.addEventListener('click', function () {
							hideDialog(sheet);
							openCancel(row);
						});
					}
					list.appendChild(clone);
				});
			}
			showDialog(sheet);
		}

		function isPlainClick(e) {
			return e.button === 0 && !e.metaKey && !e.ctrlKey && !e.shiftKey && !e.altKey;
		}

		root.addEventListener('click', function (e) {
			var nav = e.target.closest('[data-mns-orders-nav], .mns-olist__sort, .arp-refs-pager a');
			if (nav && nav.href && isPlainClick(e)) {
				e.preventDefault();
				syncForm(nav.href);
				load(nav.href, true);
				return;
			}

			var moreBtn = e.target.closest('[data-mns-order-more]');
			if (moreBtn) {
				var row = moreBtn.closest('[data-mns-order]');
				var menu = row ? qs('[data-mns-order-menu]', row) : null;
				if (!row || !menu) return;
				if (mobile.matches) {
					closeMenu(false);
					openSheet(row, menu);
					return;
				}
				if (openMenu && openMenu.menu === menu) {
					closeMenu(true);
					return;
				}
				closeMenu(false);
				menu.removeAttribute('hidden');
				placeMenu(menu, moreBtn.closest('.mns-order__actions') || moreBtn);
				moreBtn.setAttribute('aria-expanded', 'true');
				row.classList.add('is-menu-open');
				openMenu = { menu: menu, btn: moreBtn, row: row };
				var firstItem = qs('[role="menuitem"]', menu);
				if (firstItem) firstItem.focus({ preventScroll: true });
				return;
			}

			var cancelBtn = e.target.closest('[data-mns-order-cancel]');
			if (cancelBtn) {
				var crow = cancelBtn.closest('[data-mns-order]');
				closeMenu(false);
				openCancel(crow);
				return;
			}

			if (e.target.closest('a, button, input, select, textarea, label, [data-mns-order-menu]')) return;
			var hitRow = e.target.closest('[data-mns-order]');
			if (!hitRow) return;
			if (window.getSelection && String(window.getSelection()).trim() !== '') return;
			var link = qs('[data-mns-order-link]', hitRow);
			if (link) window.location.href = link.href;
		});

		document.addEventListener('click', function (e) {
			if (!openMenu) return;
			if (openMenu.row.contains(e.target) && e.target.closest('.mns-order__actions')) return;
			closeMenu(false);
		});

		window.addEventListener('scroll', function () {
			closeMenu(false);
		}, { passive: true });
		window.addEventListener('resize', function () {
			closeMenu(false);
		});

		document.addEventListener('keydown', function (e) {
			if (!openMenu) return;
			if (e.key === 'Escape') {
				closeMenu(true);
				return;
			}
			if (e.key !== 'ArrowDown' && e.key !== 'ArrowUp') return;
			var items = qsa('[role="menuitem"]', openMenu.menu);
			if (!items.length) return;
			e.preventDefault();
			var idx = items.indexOf(document.activeElement);
			idx = e.key === 'ArrowDown' ? (idx + 1) % items.length : (idx - 1 + items.length) % items.length;
			items[idx].focus();
		});

		if (mobile.addEventListener) {
			mobile.addEventListener('change', function () {
				closeMenu(false);
				hideDialog(sheet);
			});
		}

		var cancelForm = cancelDlg ? qs('[data-mns-order-cancel-form]', cancelDlg) : null;
		if (cancelForm) {
			cancelForm.addEventListener('submit', function (e) {
				e.preventDefault();
				var row = cancelRow;
				var codeEl = qs('[data-mns-order-cancel-code]', cancelDlg);
				var code = codeEl ? String(codeEl.value || '').trim() : '';
				var reasonEl = qs('textarea[name="reason"], [data-mns-order-cancel-reason]', cancelDlg);
				var reason = reasonEl ? String(reasonEl.value || '').trim() : '';
				var cfg = window.mnsPublic || {};
				var restBase = (cfg.restUrl || '').replace(/\/$/, '');
				var restNonce = cfg.restNonce || '';
				var live = !!(restBase && restNonce && code && /^\d{5,6}$/.test(code));
				if (live) {
					var submitBtn = qs('[type="submit"]', cancelForm);
					if (submitBtn) {
						submitBtn.disabled = true;
						submitBtn.classList.add('is-loading');
					}
					fetch(restBase + '/orders/' + encodeURIComponent(code) + '/cancel?_envelope=1', {
						method: 'POST',
						credentials: 'same-origin',
						headers: {
							'Content-Type': 'application/json',
							'X-WP-Nonce': restNonce
						},
						body: JSON.stringify({ reason: reason })
					})
						.then(function (r) {
							return r.json();
						})
						.then(function (raw) {
							var body = unwrapMns(raw);
							if (body && body.ok) {
								hideDialog(cancelDlg);
								window.location.reload();
								return;
							}
							if (submitBtn) {
								submitBtn.disabled = false;
								submitBtn.classList.remove('is-loading');
							}
							var err = body && body.error ? body.error : null;
							showNoticeNear(root, err && err.message ? err.message : 'ثبت نشد، دوباره تلاش کنید.', true);
						})
						.catch(function () {
							if (submitBtn) {
								submitBtn.disabled = false;
								submitBtn.classList.remove('is-loading');
							}
							showNoticeNear(root, 'ثبت نشد، دوباره تلاش کنید.', true);
						});
					return;
				}
				hideDialog(cancelDlg);
				if (!row) return;
				var badge = qs('[data-mns-order-badge]', row);
				if (badge) {
					badge.className = 'mns-ostatus mns-ostatus--cancelled';
					var label = qs('.mns-ostatus__label', badge);
					if (label) label.textContent = t('cancelled', 'لغوشده');
				}
				row.setAttribute('data-mns-order-status', 'cancelled');
				qsa('[data-mns-order-cancel]', row).forEach(function (btn) {
					var li = btn.closest('li');
					if (li) li.remove();
				});
				showNoticeNear(root, t('order_cancelled', 'سفارش لغو شد.'), false);
				cancelRow = null;
			});
		}
	}

	/* Nurse dashboard (P-26): accept switch, inline confirms, service timer, notices, weekly plan. */
	function initNurseDash() {
		var root = qs('[data-mns-ndash]');
		if (!root) return;

		function setCollapse(el, open) {
			if (!el) return;
			el.classList.toggle('is-open', open);
			if ('inert' in el) el.inert = !open;
		}
		/* Text changes fade out and back in instead of jumping. */
		function swapText(el, text, holder) {
			if (!el || el.textContent.trim() === text) return;
			var box = holder || el;
			box.classList.add('is-swapping');
			window.setTimeout(function () {
				el.textContent = text;
				box.classList.remove('is-swapping');
			}, 150);
		}

		/* Accept switch: changes at once, goes back if saving fails (A-10). */
		var accept = qs('[data-mns-accept]', root);
		if (accept) {
			var stateEl = qs('[data-mns-accept-state]', accept);
			var hint = qs('[data-mns-accept-hint]', root);
			var hintText = qs('[data-mns-accept-hint-text]', root);
			var noneText = qs('[data-mns-none-text]', root);
			var paint = function (on, failed) {
				accept.classList.toggle('is-on', on);
				accept.setAttribute('aria-checked', on ? 'true' : 'false');
				swapText(stateEl, accept.getAttribute(on ? 'data-on-text' : 'data-off-text') || '');
				if (hintText) {
					hintText.classList.toggle('is-error', !!failed);
					hintText.textContent = failed ? accept.getAttribute('data-fail-text') || '' : hintText.getAttribute('data-default') || '';
				}
				setCollapse(hint, !on || !!failed);
				if (noneText) swapText(noneText, noneText.getAttribute(on ? 'data-on' : 'data-off') || '');
			};
			/* The state lives on the server; other open panel tabs (dashboard, availability) follow a change at once,
			   and a page restored with «back» re-reads the last saved state. */
			var SYNC_KEY = 'mnsNurseAccepting';
			var applySynced = function (raw) {
				var on = raw === '1' ? true : raw === '0' ? false : null;
				if (on === null || accept.classList.contains('is-busy') || accept.classList.contains('is-on') === on) return;
				paint(on, false);
			};
			var readSynced = function () {
				try {
					var v = JSON.parse(window.localStorage.getItem(SYNC_KEY) || 'null');
					return v && typeof v === 'object' ? v : null;
				} catch (e) {
					return null;
				}
			};
			var loadedAt = Date.now();
			window.addEventListener('storage', function (e) {
				if (e.key !== SYNC_KEY || !e.newValue) return;
				try {
					applySynced(JSON.parse(e.newValue).on);
				} catch (err) {}
			});
			window.addEventListener('pageshow', function (e) {
				var v = readSynced();
				if (e.persisted && v && v.at > loadedAt) applySynced(v.on);
			});
			accept.addEventListener('click', function () {
				if (accept.classList.contains('is-busy')) return;
				var before = accept.classList.contains('is-on');
				var next = !before;
				/* The switch waits in a loading state (spinner in the knob) until the server answers; it moves only then. */
				accept.classList.add('is-busy');
				accept.setAttribute('aria-busy', 'true');
				if (hintText) {
					hintText.classList.remove('is-error');
					hintText.textContent = hintText.getAttribute('data-default') || '';
				}
				var restBase = (window.mnsPublic && window.mnsPublic.restUrl) || '';
				var restNonce = (window.mnsPublic && window.mnsPublic.restNonce) || '';
				var nvlRoot = qs('[data-mns-nvl]');
				var nvlCfg = {};
				try {
					nvlCfg = nvlRoot ? JSON.parse(nvlRoot.getAttribute('data-config') || '{}') || {} : {};
				} catch (e) {
					nvlCfg = {};
				}
				if (nvlCfg.restUrl) restBase = nvlCfg.restUrl;
				if (nvlCfg.restNonce) restNonce = nvlCfg.restNonce;
				function finishFail() {
					accept.classList.remove('is-busy');
					accept.removeAttribute('aria-busy');
					paint(before, true);
				}
				function finishOk(status) {
					accept.classList.remove('is-busy');
					accept.removeAttribute('aria-busy');
					paint(next, false);
					try {
						window.localStorage.setItem(SYNC_KEY, JSON.stringify({ on: next ? '1' : '0', at: Date.now() }));
					} catch (e) {}
					if (status && nvlRoot) {
						var statusEl = qs('[data-mns-nvl-status]', nvlRoot);
						var statusText = qs('[data-mns-nvl-status-text]', nvlRoot);
						var statusSub = qs('[data-mns-nvl-status-sub]', nvlRoot);
						if (statusEl && status.tone) statusEl.className = 'mns-nvl__status is-' + status.tone;
						if (statusText && status.text) statusText.textContent = status.text;
						if (statusSub && status.sub != null) statusSub.textContent = status.sub;
					}
				}
				if (navigator.onLine === false) {
					finishFail();
					return;
				}
				/* Real nurses save on every page that shows the switch (before, only the availability page saved). */
				var live = accept.getAttribute('data-live') === '1' || !!nvlCfg.live;
				if (!live) {
					window.setTimeout(function () {
						accept.classList.remove('is-busy');
						accept.removeAttribute('aria-busy');
						paint(next, false);
					}, 400);
					return;
				}
				if (!restBase || !restNonce) {
					finishFail();
					return;
				}
				fetch(restBase.replace(/\/$/, '') + '/nurse/me/accepting?_envelope=1', {
					method: 'POST',
					credentials: 'same-origin',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': restNonce
					},
					body: JSON.stringify({ on: next })
				})
					.then(function (r) {
						return r.json();
					})
					.then(function (raw) {						var body = unwrapMns(raw);						if (body && body.ok && body.data) {
							finishOk(body.data.status || null);
							return;
						}
						finishFail();
					})
					.catch(finishFail);
			});
		}

		/* Inline confirm for start / end of service: opens inside the card, never a modal. */
		qsa('[data-mns-confirm-open]', root).forEach(function (btn) {
			var panel = document.getElementById(btn.getAttribute('data-mns-confirm-open'));
			if (!panel) return;
			var ok = qs('[data-mns-confirm-ok]', panel);
			var err = qs('[data-mns-confirm-error]', panel);
			var close = function () {
				setCollapse(panel, false);
				btn.setAttribute('aria-expanded', 'false');
			};
			btn.addEventListener('click', function () {
				var open = !panel.classList.contains('is-open');
				if (err) err.textContent = '';
				setCollapse(panel, open);
				btn.setAttribute('aria-expanded', open ? 'true' : 'false');
				if (open && ok) ok.focus({ preventScroll: true });
			});
			var cancel = qs('[data-mns-confirm-cancel]', panel);
			if (cancel) {
				cancel.addEventListener('click', function () {
					close();
					btn.focus({ preventScroll: true });
				});
			}
			if (ok) {
				ok.addEventListener('click', function () {
					if (ok.classList.contains('is-loading')) return;
					if (err) err.textContent = '';
					if (navigator.onLine === false) {
						if (err) err.textContent = 'ثبت نشد، دوباره تلاش کنید.';
						return;
					}
					ok.classList.add('is-loading');
					ok.disabled = true;
					var exec = ok.getAttribute('data-mns-exec');
					var code = ok.getAttribute('data-mns-order');
					var restBase = (window.mnsPublic && window.mnsPublic.restUrl) || '';
					var restNonce = (window.mnsPublic && window.mnsPublic.restNonce) || '';
					function failExec(msg) {
						ok.classList.remove('is-loading');
						ok.disabled = false;
						if (err) err.textContent = msg || 'ثبت نشد، دوباره تلاش کنید.';
					}
					function goPreview() {
						var go = ok.getAttribute('data-mns-go');
						if (go) window.location.href = go;
					}
					if (exec && code && restBase && restNonce) {
						fetch(restBase.replace(/\/$/, '') + '/nurse/orders/' + encodeURIComponent(code) + '/' + exec + '?_envelope=1', {
							method: 'POST',
							credentials: 'same-origin',
							headers: {
								'Content-Type': 'application/json',
								'X-WP-Nonce': restNonce
							},
							body: '{}'
						})
							.then(function (r) {
								return r.json().then(function (raw) {
									return { http: r.status, raw: raw };
								});
							})
							.then(function (pack) {
								var body = typeof unwrapMns === 'function' ? unwrapMns(pack.raw) : pack.raw;
								if (body && body.ok) {
									var next = ok.getAttribute('data-mns-next');
									if (next) window.location.assign(next);
									else window.location.reload();
									return;
								}
								var msg = (body && body.error && body.error.message) || (body && body.message) || '';
								failExec(msg);
							})
							.catch(function () {
								failExec('');
							});
						return;
					}
					window.setTimeout(goPreview, 900);
				});
			}
		});

		/* Notices: "seen" folds the row away; the block folds when the last one goes. */
		var news = qs('[data-mns-news]', root);
		if (news) {
			news.addEventListener('click', function (e) {
				var btn = e.target.closest && e.target.closest('[data-mns-news-dismiss]');
				if (!btn) return;
				var item = btn.closest('[data-mns-news-item]');
				if (!item || !item.classList.contains('is-open')) return;
				/* TODO(backend): mark notice `data-mns-news-dismiss` as seen. */
				var last = qsa('[data-mns-news-item].is-open', news).length <= 1;
				setCollapse(last ? news : item, false);
				window.setTimeout(function () {
					if (last) news.hidden = true;
					else if (item.parentNode) item.parentNode.removeChild(item);
				}, 300);
			});
		}

		/* Weekly plan: pick a day in the strip, its hour view fades in (all panels share one cell, so no jump). */
		var week = qs('[data-mns-week]', root);
		if (week) {
			var dayBtns = qsa('[data-mns-week-day]', week);
			var dayPanels = qsa('[data-mns-week-panel]', week);
			dayBtns.forEach(function (btn) {
				btn.addEventListener('click', function () {
					var key = btn.getAttribute('data-mns-week-day');
					dayBtns.forEach(function (b) {
						var on = b === btn;
						b.classList.toggle('is-selected', on);
						b.setAttribute('aria-pressed', on ? 'true' : 'false');
					});
					dayPanels.forEach(function (p) {
						var on = p.getAttribute('data-mns-week-panel') === key;
						p.classList.toggle('is-selected', on);
						if ('inert' in p) p.inert = !on;
					});
				});
			});
		}

		/* Folds (invoice rows, timeline) and dismissable notes of the order workspace. */
		qsa('[data-mns-fold]', root).forEach(function (btn) {
			var panel = document.getElementById(btn.getAttribute('aria-controls'));
			if (!panel) return;
			btn.addEventListener('click', function () {
				var open = !panel.classList.contains('is-open');
				setCollapse(panel, open);
				btn.setAttribute('aria-expanded', open ? 'true' : 'false');
			});
		});
		qsa('[data-mns-note-dismiss]', root).forEach(function (btn) {
			btn.addEventListener('click', function () {
				var wrap = btn.closest('[data-mns-note]');
				if (!wrap) return;
				/* TODO(backend): mark the time change as seen. */
				setCollapse(wrap, false);
				window.setTimeout(function () {
					if (wrap.parentNode) wrap.parentNode.removeChild(wrap);
				}, 450);
			});
		});

		/* Connection lost: say so and lock the actions that must reach the server. */
		var net = qs('[data-mns-net]', root);
		var netButtons = qsa('[data-mns-needs-net]', root).filter(function (b) {
			return !b.disabled;
		});
		var syncNet = function () {
			var offline = navigator.onLine === false;
			setCollapse(net, offline);
			netButtons.forEach(function (b) {
				b.disabled = offline;
			});
			if (offline) {
				qsa('[data-mns-confirm].is-open', root).forEach(function (p) {
					setCollapse(p, false);
				});
			}
		};
		window.addEventListener('online', syncNet);
		window.addEventListener('offline', syncNet);
		syncNet();
	}

	/* Nurse orders (P-27): tabs, search, "more filters", history paging and the row menu, over server-rendered rows. */
	function initNurseOrders() {
		var root = qs('[data-mns-nord]');
		if (!root) return;
		var rows = qsa('[data-mns-nord-row]', root);
		if (!rows.length) return;
		var PAGE = 10;
		var state = { tab: root.getAttribute('data-tab') || 'all', q: '', month: '', status: '', recurring: '', page: 1 };

		var tabs = qsa('[data-mns-nord-tab]', root);
		var list = qs('[data-mns-nord-list]', root);
		var history = qs('[data-mns-nord-history]', root);
		var panes = qsa('[data-mns-nord-pane]', root);
		var search = qs('[data-mns-nord-search]', root);
		var form = qs('[data-mns-nord-form]', root);
		var toggle = qs('[data-mns-nord-filter-toggle]', root);
		var emptyBox = qs('[data-mns-nord-empty]', root);
		var histEmpty = qs('[data-mns-nord-history-empty]', root);
		var sum = qs('[data-mns-nord-sum]', root);
		var pager = qs('[data-mns-nord-pager]', root);
		var resetBox = qs('[data-mns-nord-reset-box]', root);
		var selMonth = qs('[data-mns-nord-month]', root);
		var selStatus = qs('[data-mns-nord-status]', root);
		var selRec = qs('[data-mns-nord-recurring]', root);

		function money(n) {
			return toFaDigits(String(n).replace(/\B(?=(\d{3})+(?!\d))/g, '٬'));
		}
		function attr(el, name) {
			return el.getAttribute(name) || '';
		}
		function inTab(r) {
			return state.tab === 'all' || attr(r, 'data-tab') === state.tab;
		}
		function matches(r) {
			if (!inTab(r)) return false;
			if (state.q && attr(r, 'data-text').indexOf(state.q) === -1) return false;
			if (state.recurring && attr(r, 'data-recurring') !== '1') return false;
			if (state.tab === 'done') {
				if (state.month && attr(r, 'data-month') !== state.month) return false;
				if (state.status && attr(r, 'data-status') !== state.status) return false;
			}
			return true;
		}
		function anyFilter() {
			return !!(state.q || state.month || state.status || state.recurring);
		}

		function renderPager(total, pages) {
			if (!pager) return;
			pager.innerHTML = '';
			pager.hidden = total < 1;
			if (total < 1) return;
			var info = document.createElement('p');
			info.className = 'arp-refs-pager__info';
			var from = (state.page - 1) * PAGE;
			info.textContent = pages <= 1
				? toFaDigits(total) + ' مورد'
				: 'نمایش ' + toFaDigits(from + 1) + ' تا ' + toFaDigits(Math.min(from + PAGE, total)) + ' از ' + toFaDigits(total) + ' مورد';
			pager.appendChild(info);
			if (pages <= 1) return;
			var nav = document.createElement('nav');
			nav.className = 'arp-refs-pager__nav';
			nav.setAttribute('aria-label', 'صفحه‌بندی');
			function arrow(dir, enabled) {
				var el = document.createElement(enabled ? 'a' : 'span');
				el.className = 'arp-refs-pager__btn arp-refs-pager__btn--arrow' + (enabled ? '' : ' is-disabled');
				el.innerHTML = dir === 'prev'
					? '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>'
					: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>';
				if (enabled) {
					el.href = '#';
					el.setAttribute('aria-label', dir === 'prev' ? 'صفحه‌ی قبل' : 'صفحه‌ی بعد');
					el.addEventListener('click', function (e) {
						e.preventDefault();
						state.page += dir === 'prev' ? -1 : 1;
						apply(true);
					});
				} else {
					el.setAttribute('aria-hidden', 'true');
				}
				return el;
			}
			nav.appendChild(arrow('prev', state.page > 1));
			var wrap = document.createElement('span');
			wrap.className = 'arp-refs-pager__pages arp-refs-pager__pages--full';
			for (var p = 1; p <= pages; p++) {
				(function (n) {
					var el = document.createElement(n === state.page ? 'span' : 'a');
					el.className = 'arp-refs-pager__btn' + (n === state.page ? ' is-current' : '');
					el.textContent = toFaDigits(n);
					if (n === state.page) {
						el.setAttribute('aria-current', 'page');
					} else {
						el.href = '#';
						el.addEventListener('click', function (e) {
							e.preventDefault();
							state.page = n;
							apply(true);
						});
					}
					wrap.appendChild(el);
				})(p);
			}
			nav.appendChild(wrap);
			nav.appendChild(arrow('next', state.page < pages));
			pager.appendChild(nav);
		}

		function apply(keepPage) {
			if (!keepPage) state.page = 1;
			root.setAttribute('data-tab', state.tab);
			var isDone = state.tab === 'done';
			if (list) list.hidden = isDone;
			if (history) history.hidden = !isDone;
			panes.forEach(function (p) {
				p.hidden = state.tab !== 'all' && attr(p, 'data-mns-nord-pane') !== state.tab;
			});
			if (resetBox) resetBox.hidden = !anyFilter();

			if (isDone) {
				var tableRows = rows.filter(function (r) {
					return r.tagName === 'TR';
				});
				var match = tableRows.filter(matches);
				var pages = Math.max(1, Math.ceil(match.length / PAGE));
				if (state.page > pages) state.page = pages;
				var from = (state.page - 1) * PAGE;
				var visible = {};
				match.forEach(function (r, i) {
					if (i >= from && i < from + PAGE) visible[attr(r, 'data-id')] = true;
				});
				rows.forEach(function (r) {
					if (attr(r, 'data-tab') === 'done') r.hidden = !visible[attr(r, 'data-id')];
				});
				var total = 0;
				match.forEach(function (r) {
					total += parseInt(attr(r, 'data-share'), 10) || 0;
				});
				if (sum) sum.textContent = total > 0 ? 'جمع سهم: ' + money(total) + ' تومان' : '';
				if (histEmpty) histEmpty.hidden = match.length > 0;
				renderPager(match.length, pages);
				if (emptyBox) emptyBox.hidden = true;
				return;
			}

			var found = 0;
			rows.forEach(function (r) {
				if (!inTab(r)) return;
				var ok = matches(r);
				r.hidden = !ok;
				if (ok) found++;
			});
			var headShown = false;
			panes.forEach(function (p) {
				if (p.hidden) return;
				var shown = false;
				qsa('[data-mns-nord-group]', p).forEach(function (g) {
					g.hidden = !qs('[data-mns-nord-row]:not([hidden])', g);
					if (!g.hidden) shown = true;
				});
				var head = qs('.mns-olist__head', p);
				if (head) head.hidden = !shown || headShown;
				if (shown) headShown = true;
			});
			var hasRows = rows.some(inTab);
			if (emptyBox) emptyBox.hidden = !(hasRows && found === 0);
		}

		tabs.forEach(function (a) {
			a.addEventListener('click', function (e) {
				e.preventDefault();
				var key = attr(a, 'data-mns-nord-tab');
				if (key === state.tab) return;
				state.tab = key;
				tabs.forEach(function (t) {
					var on = t === a;
					t.classList.toggle('is-active', on);
					if (on) t.setAttribute('aria-current', 'page');
					else t.removeAttribute('aria-current');
				});
				closeMenu();
				apply(false);
			});
		});
		if (search) {
			search.addEventListener('input', function () {
				state.q = (search.value || '').trim().toLowerCase();
				apply(false);
			});
		}
		if (toggle && form) {
			toggle.addEventListener('click', function () {
				var open = form.hidden;
				form.hidden = !open;
				toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
			});
			form.addEventListener('submit', function (e) {
				e.preventDefault();
			});
		}
		function bindSelect(sel, key) {
			if (!sel) return;
			sel.addEventListener('change', function () {
				state[key] = sel.value || '';
				apply(false);
			});
		}
		bindSelect(selMonth, 'month');
		bindSelect(selStatus, 'status');
		bindSelect(selRec, 'recurring');

		qsa('[data-mns-nord-reset]', root).forEach(function (a) {
			a.addEventListener('click', function (e) {
				e.preventDefault();
				state.q = '';
				state.month = '';
				state.status = '';
				state.recurring = '';
				if (search) search.value = '';
				[selMonth, selStatus, selRec].forEach(function (sel) {
					if (!sel) return;
					sel.value = '';
					sel.dispatchEvent(new Event('change', { bubbles: false }));
				});
				state.q = '';
				state.month = '';
				state.status = '';
				state.recurring = '';
				apply(false);
			});
		});

		/* The row menu: a popover under the button; inside the scrolling table it is positioned in the viewport. */
		var openMenu = null;
		function closeMenu() {
			if (!openMenu) return;
			openMenu.menu.hidden = true;
			openMenu.btn.setAttribute('aria-expanded', 'false');
			if (openMenu.row) openMenu.row.classList.remove('is-menu-open');
			openMenu = null;
		}
		root.addEventListener('click', function (e) {
			var more = e.target.closest && e.target.closest('[data-mns-order-more]');
			if (more) {
				e.preventDefault();
				var wrap = more.closest('.mns-order__actions');
				var menu = wrap ? qs('[data-mns-order-menu]', wrap) : null;
				if (!menu) return;
				var same = openMenu && openMenu.menu === menu;
				closeMenu();
				if (same) return;
				menu.hidden = false;
				more.setAttribute('aria-expanded', 'true');
				var row = more.closest('[data-mns-nord-row]');
				if (row) row.classList.add('is-menu-open');
				if (more.closest('.arp-table-wrap')) {
					var r = more.getBoundingClientRect();
					menu.classList.add('is-fixed');
					menu.style.top = Math.round(r.bottom + 8) + 'px';
					menu.style.left = Math.round(Math.min(Math.max(8, r.left), window.innerWidth - 196)) + 'px';
				}
				openMenu = { menu: menu, btn: more, row: row };
				return;
			}
			if (openMenu && !e.target.closest('[data-mns-order-menu]')) closeMenu();
			var rowEl = e.target.closest && e.target.closest('[data-mns-nord-row]');
			if (!rowEl || e.target.closest('a, button, [data-mns-order-menu]')) return;
			var href = rowEl.getAttribute('data-href');
			if (href) window.location.href = href;
		});
		document.addEventListener('click', function (e) {
			if (openMenu && !(e.target.closest && e.target.closest('[data-mns-order-menu], [data-mns-order-more]'))) closeMenu();
		});
		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape') closeMenu();
		});
		window.addEventListener('scroll', closeMenu, { passive: true });

		apply(false);
	}

	/* Nurse checklist (P-29/30): a guided list of steps (one open at a time), order-known defaults, one-tap "all normal",
	   autosave, review and final submit. */
	function initNurseChecklist() {
		var root = qs('[data-mns-ncl]');
		if (!root) return;
		var cfg = {};
		try {
			cfg = JSON.parse(root.getAttribute('data-config') || '{}') || {};
		} catch (e) {
			cfg = {};
		}
		var phase = root.getAttribute('data-phase') || 'draft';
		var locked = phase === 'submitted';
		var storeKey = root.getAttribute('data-key') || 'mns-ncl';
		var ranges = cfg.numbers || {};
		var catalog = cfg.catalog || [];
		var stepEls = qsa('[data-mns-step]', root);
		var segs = qsa('[data-mns-seg]', root);
		var progress = qs('[data-mns-ncl-progress]', root);
		var waitEl = qs('[data-mns-ncl-wait]', root);
		var finishEl = qs('[data-mns-ncl-finish]', root);
		var st = { ack: {} };

		function setCollapse(el, open) {
			if (!el) return;
			el.classList.toggle('is-open', open);
			if ('inert' in el) el.inert = !open;
		}
		function latin(s) {
			return String(s == null ? '' : s)
				.replace(/[۰-۹]/g, function (d) {
					return '۰۱۲۳۴۵۶۷۸۹'.indexOf(d);
				})
				.replace(/[٠-٩]/g, function (d) {
					return '٠١٢٣٤٥٦٧٨٩'.indexOf(d);
				})
				.replace(/[٫،]/g, '.');
		}
		function fieldsOf(stepEl) {
			return qsa('[data-mns-ncl-field]', stepEl);
		}
		function allFields() {
			return qsa('[data-mns-ncl-field]', root);
		}
		function fieldByKey(key) {
			return qs('[data-mns-ncl-field="' + key + '"]', root);
		}
		function keyOf(stepEl) {
			return stepEl.getAttribute('data-mns-step');
		}
		/* «120/80» from the two blood-pressure boxes inside scope ('' until both are filled). */
		function bpOf(scope) {
			var s = qs('[data-bp="sys"]', scope);
			var d = qs('[data-bp="dia"]', scope);
			var sv = s ? latin(s.value).trim() : '';
			var dv = d ? latin(d.value).trim() : '';
			return sv && dv ? sv + '/' + dv : '';
		}
		function readValue(el) {
			var type = el.getAttribute('data-type');
			if (type === 'bp') return bpOf(el);
			if (type === 'vitals') {
				var o = {};
				qsa('[data-part]', el).forEach(function (p) {
					var part = p.getAttribute('data-part');
					var pv = part === 'bp' ? bpOf(p) : latin((qs('input', p) || {}).value || '').trim();
					if (pv !== '') o[part] = pv;
				});
				return o;
			}
			if (type === 'number') return latin(qs('input', el).value).trim();
			if (type === 'check') return qs('input', el).checked ? 'yes' : '';
			if (type === 'text' || type === 'note') {
				var tin = qs('input, textarea', el);
				return tin ? String(tin.value || '').trim() : '';
			}
			if (type === 'multi') {
				return qsa('input:checked', el).map(function (i) {
					return i.value;
				});
			}
			var on = qs('input:checked', el);
			return on ? on.value : '';
		}
		function numberState(key, raw) {
			if (raw === '') return '';
			var n = parseFloat(raw);
			var r = ranges[key] || {};
			var el = fieldByKey(key);
			if (el && (!r || (r.min == null && r.max == null && r.warn_min == null && r.warn_max == null))) {
				r = {
					min: el.getAttribute('data-min'),
					max: el.getAttribute('data-max'),
					warn_min: el.getAttribute('data-warn_min'),
					warn_max: el.getAttribute('data-warn_max')
				};
				['min', 'max', 'warn_min', 'warn_max'].forEach(function (k) {
					if (r[k] === null || r[k] === '') r[k] = null;
					else r[k] = parseFloat(r[k]);
				});
			}
			if (isNaN(n)) return 'bad';
			if ((r.min != null && !isNaN(r.min) && n < r.min) || (r.max != null && !isNaN(r.max) && n > r.max)) return 'bad';
			if ((r.warn_min != null && !isNaN(r.warn_min) && n < r.warn_min) || (r.warn_max != null && !isNaN(r.warn_max) && n > r.warn_max)) return 'warn';
			return 'ok';
		}
		function answered(el) {
			var key = el.getAttribute('data-mns-ncl-field');
			var v = readValue(el);
			if (el.getAttribute('data-type') === 'vitals') {
				return Object.keys(v).length === qsa('[data-part]', el).length;
			}
			if (el.getAttribute('data-type') === 'number') {
				var s = numberState(key, v);
				return s === 'ok' || (s === 'warn' && !!st.ack[key]);
			}
			if (Array.isArray(v)) return v.length > 0;
			return v !== '';
		}
		function isGated(stepEl) {
			return phase === 'draft' && stepEl.hasAttribute('data-gated');
		}
		/* required fields of a step that are not answered yet (an unconfirmed unusual number counts as open) */
		function missingOf(stepEl) {
			return fieldsOf(stepEl).filter(function (el) {
				if (!el.hasAttribute('data-required')) {
					/* an optional number that holds an impossible value must still be fixed */
					if (el.getAttribute('data-type') !== 'number') return false;
					var s = numberState(el.getAttribute('data-mns-ncl-field'), readValue(el));
					return s === 'bad' || (s === 'warn' && !st.ack[el.getAttribute('data-mns-ncl-field')]);
				}
				return !answered(el);
			});
		}
		function labelOf(el) {
			return el.getAttribute('data-label') || '';
		}

		/* ---- number feedback ---- */
		function validateNumber(el) {
			var key = el.getAttribute('data-mns-ncl-field');
			var msg = qs('[data-mns-ncl-msg]', el);
			var raw = readValue(el);
			var s = numberState(key, raw);
			el.classList.toggle('is-warn', s === 'warn' && !st.ack[key]);
			el.classList.toggle('is-acked', s === 'warn' && !!st.ack[key]);
			el.classList.toggle('is-bad', s === 'bad');
			if (!msg) return;
			msg.innerHTML = '';
			if (s === 'bad') {
				msg.textContent = 'این عدد ممکن نیست؛ دوباره بررسی کنید.';
			} else if (s === 'warn' && !st.ack[key]) {
				msg.appendChild(document.createTextNode('این عدد را دوباره بررسی کنید. درست است؟ '));
				if (!locked) {
					var b = document.createElement('button');
					b.type = 'button';
					b.className = 'mns-ncl__ack';
					b.textContent = 'بله، درست است';
					b.addEventListener('click', function () {
						st.ack[key] = true;
						validateNumber(el);
						afterEdit(el);
					});
					msg.appendChild(b);
				}
			} else if (s === 'warn') {
				msg.textContent = 'مقدار تأیید شد.';
			}
		}

		/* ---- one-line summary per step ---- */
		function rowsList() {
			return qsa('[data-mns-ncl-row]', root);
		}
		function qtyOf(li) {
			return parseInt(latin(qs('[data-qty]', li).textContent), 10) || 1;
		}
		function hasFlag(stepEl) {
			return fieldsOf(stepEl).some(function (el) {
				var type = el.getAttribute('data-type');
				var v = readValue(el);
				if (type === 'number') return numberState(el.getAttribute('data-mns-ncl-field'), v) === 'warn';
				var normal = el.getAttribute('data-normal');
				return !!normal && v !== '' && v !== normal;
			});
		}
		/* ---- derived state: sections complete themselves, nothing is sequential ---- */
		function isRequiredStep(stepEl) {
			return keyOf(stepEl) !== 'extras';
		}
		function stepState(stepEl) {
			if (isGated(stepEl)) return 'locked';
			if (keyOf(stepEl) === 'extras') return rowsList().length ? 'done' : 'todo';
			var reqs = fieldsOf(stepEl).filter(function (el) {
				return el.hasAttribute('data-required');
			});
			return reqs.every(answered) && missingOf(stepEl).length === 0 ? 'done' : 'todo';
		}
		function firstOpenRequired() {
			for (var i = 0; i < stepEls.length; i++) {
				if (isRequiredStep(stepEls[i]) && stepState(stepEls[i]) === 'todo') return stepEls[i];
			}
			return null;
		}

		function render() {
			var left = 0;
			var segIdx = 0;
			var pending = 0;
			stepEls.forEach(function (el) {
				var s = stepState(el);
				el.classList.toggle('is-done', s === 'done');
				el.classList.toggle('is-locked', s === 'locked');
				el.classList.toggle('is-open', s !== 'locked');
				el.classList.toggle('has-flag', s === 'done' && hasFlag(el));
				setCollapse(qs('.mns-collapse', el), s !== 'locked');
				var sum = qs('[data-mns-step-sum]', el);
				if (sum) sum.textContent = s === 'locked' ? el.getAttribute('data-locked-hint') || '' : el.getAttribute('data-hint') || '';
				if (isRequiredStep(el)) {
					if (s !== 'done') left++;
					if (s === 'todo') pending++;
					if (segs[segIdx]) segs[segIdx].classList.toggle('is-done', s === 'done');
					segIdx++;
				}
			});
			var allDone = left === 0;
			/* nothing left to fill now: only the locked "end of service" remains */
			var waiting = !allDone && pending === 0;
			if (progress) {
				progress.classList.toggle('is-complete', allDone);
				if (allDone) progress.textContent = 'همه‌ی بخش‌ها کامل است';
				else if (waiting) progress.textContent = toFaDigits(left) + ' بخش مانده · منتظر پایان خدمت';
				else progress.textContent = toFaDigits(left) + ' بخش مانده';
			}
			setCollapse(waitEl, waiting && !locked);
			if (finishEl) finishEl.classList.toggle('is-ready', allDone);
		}

		/* no draft saving: the form is submitted once; leaving with changes asks first */
		var dirty = false;
		function scheduleSave() {
			if (locked) return;
			dirty = true;
		}
		window.addEventListener('beforeunload', function (e) {
			if (dirty && !locked) {
				e.preventDefault();
				e.returnValue = '';
			}
		});
		/* every change just re-renders */
		function afterEdit(el) {
			var stepEl = el.closest ? el.closest('[data-mns-step]') : null;
			if (stepEl) {
				var r = qs('[data-mns-step-reason]', stepEl);
				if (r) r.textContent = '';
			}
			render();
			scheduleSave();
		}

		/* ---- fields ---- */
		allFields().forEach(function (el) {
			var type = el.getAttribute('data-type');
			var key = el.getAttribute('data-mns-ncl-field');
			if (type === 'number') {
				var input = qs('input', el);
				input.addEventListener('input', function () {
					var fa = toFaDigits(latin(input.value).replace(/[^0-9.]/g, ''));
					if (fa !== input.value) input.value = fa;
					st.ack[key] = false;
					validateNumber(el);
					afterEdit(el);
				});
			} else {
				qsa('input, textarea', el).forEach(function (r) {
					r.addEventListener('change', function () {
						afterEdit(el);
					});
					if (r.tagName === 'TEXTAREA' || r.type === 'text') {
						r.addEventListener('input', function () {
							afterEdit(el);
						});
					}
				});
			}
		});
		/* ---- rows: consumables and extra services share one list ---- */
		var trashIcon = (qs('[data-mns-ncl-trash]', root) || {}).innerHTML || '×';
		var chosen = qs('[data-mns-ncl-chosen]', root);
		var catalogEl = qs('[data-mns-ncl-catalog]', root);
		var emptyEl = qs('[data-mns-ncl-empty]', root);
		var findEl = qs('[data-mns-ncl-find]', root);
		function itemById(id) {
			return (
				catalog.filter(function (c) {
					return c.id === id;
				})[0] || null
			);
		}
		function refreshEmpty() {
			if (emptyEl) emptyEl.hidden = rowsList().length > 0;
		}
		function addRow(item, qtyVal) {
			if (!chosen || qs('[data-mns-ncl-row="' + item.id + '"]', chosen)) return;
			var li = document.createElement('li');
			li.className = 'mns-ncl__row';
			li.setAttribute('data-mns-ncl-row', item.id);
			li.setAttribute('data-label', item.label);
			li.innerHTML =
				'<span class="mns-ncl__row-name"></span>' +
				(locked
					? '<b class="mns-ncl__row-qty"><output data-qty></output> عدد</b>'
					: '<span class="mns-ncl__stepper"><button type="button" class="mns-ncl__stp" data-step="-1" aria-label="کم کردن">−</button><output data-qty></output><button type="button" class="mns-ncl__stp" data-step="1" aria-label="زیاد کردن">+</button></span>' +
					  '<button type="button" class="mns-ncl__rm" data-rm aria-label="حذف">' + trashIcon + '</button>');
			qs('.mns-ncl__row-name', li).textContent = item.label;
			qs('[data-qty]', li).textContent = toFaDigits(qtyVal || 1);
			qsa('[data-step]', li).forEach(function (b) {
				b.addEventListener('click', function () {
					var n = qtyOf(li) + parseInt(b.getAttribute('data-step'), 10);
					qs('[data-qty]', li).textContent = toFaDigits(Math.max(1, Math.min(999, n)));
					afterEdit(li);
				});
			});
			var rm = qs('[data-rm]', li);
			if (rm) {
				rm.addEventListener('click', function () {
					li.parentNode.removeChild(li);
					renderCatalog();
					refreshEmpty();
					afterEdit(chosen);
				});
			}
			chosen.appendChild(li);
			refreshEmpty();
		}
		function renderCatalog() {
			if (!catalogEl) return;
			var q = latin((findEl && findEl.value) || '').trim().toLowerCase();
			catalogEl.innerHTML = '';
			catalog.forEach(function (item) {
				if (qs('[data-mns-ncl-row="' + item.id + '"]', root)) return;
				if (q && (item.label + ' ' + item.cat).toLowerCase().indexOf(q) === -1) return;
				var li = document.createElement('li');
				var b = document.createElement('button');
				b.type = 'button';
				b.className = 'mns-ncl__cat';
				b.innerHTML = '<span></span><small></small>';
				qs('span', b).textContent = item.label;
				qs('small', b).textContent = item.cat;
				b.addEventListener('click', function () {
					addRow(item, 1);
					renderCatalog();
					afterEdit(chosen);
				});
				li.appendChild(b);
				catalogEl.appendChild(li);
			});
			if (!catalogEl.children.length) {
				var none = document.createElement('li');
				none.className = 'mns-ncl__cat-none';
				none.textContent = 'موردی پیدا نشد';
				catalogEl.appendChild(none);
			}
		}
		if (findEl) findEl.addEventListener('input', renderCatalog);

		/* ---- notes ---- */
		var notes = qs('[data-mns-ncl-notes]', root);
		var counter = qs('[data-mns-ncl-counter]', root);
		function noteCount() {
			if (counter && notes) counter.textContent = toFaDigits(notes.value.length) + ' از ۱٬۰۰۰ نویسه';
		}
		if (notes) {
			notes.addEventListener('input', function () {
				noteCount();
				scheduleSave();
			});
		}

		/* ---- start state: the server's values ---- */
		Object.keys(cfg.rows || {}).forEach(function (id) {
			var item = itemById(id);
			if (item) addRow(item, cfg.rows[id]);
		});
		allFields().forEach(function (el) {
			if (el.getAttribute('data-type') === 'number') validateNumber(el);
		});
		renderCatalog();
		refreshEmpty();
		noteCount();
		render();

		/* ---- actions ---- */
		function flash(el) {
			el.classList.add('is-flash');
			window.setTimeout(function () {
				el.classList.remove('is-flash');
			}, 1600);
		}
		function scrollToEl(el, block) {
			window.setTimeout(function () {
				if (el && el.scrollIntoView) el.scrollIntoView({ block: block || 'start', behavior: 'smooth' });
			}, 460); /* after the collapse animation settled, so the target position is final */
		}
		/* ---- review + final submit ---- */
		var formView = qs('[data-mns-ncl-formview]', root);
		var reviewView = qs('[data-mns-ncl-reviewview]', root);
		var reviewBtn = qs('[data-mns-ncl-review]', root);
		var finalBtn = qs('[data-mns-ncl-final]', root);
		var editBtn = qs('[data-mns-ncl-edit]', root);
		var confirmEl = qs('#mns-ncl-confirm', root);

		function valueText(el) {
			var v = readValue(el);
			if (v === '') return '';
			var type = el.getAttribute('data-type');
			if (type === 'check') return 'تأیید شد';
			if (type === 'number') return toFaDigits(v) + (el.getAttribute('data-unit') ? ' ' + el.getAttribute('data-unit') : '');
			return v;
		}
		function buildReview() {
			var host = qs('[data-mns-ncl-summary]', root);
			host.innerHTML = '';
			stepEls.forEach(function (stepEl) {
				var key = keyOf(stepEl);
				var block = document.createElement('div');
				block.className = 'mns-ncl__rv-block';
				var h = document.createElement('p');
				h.className = 'mns-ncl__rv-h';
				h.textContent = qs('.mns-ncl__st-title', stepEl).textContent;
				block.appendChild(h);
				var ul = document.createElement('ul');
				ul.className = 'mns-ncl__sum';
				function line(a, b, cls) {
					var li = document.createElement('li');
					var x = document.createElement('span');
					var y = document.createElement('span');
					x.textContent = a;
					y.textContent = b;
					if (cls) li.className = cls;
					li.appendChild(x);
					li.appendChild(y);
					ul.appendChild(li);
				}
				if (key === 'extras') {
					rowsList().forEach(function (r) {
						line(r.getAttribute('data-label'), toFaDigits(qtyOf(r)) + ' عدد');
					});
					if (!rowsList().length) line('موردی ثبت نشده', '—', 'is-empty');
				} else {
					fieldsOf(stepEl).forEach(function (el) {
						var txt = valueText(el);
						var miss = (el.hasAttribute('data-required') && !answered(el)) || txt === '';
						var cls = '';
						if (miss && el.hasAttribute('data-required')) cls = 'is-miss';
						else if (txt === '') cls = 'is-empty';
						else if (hasFlag(stepEl) && (el.classList.contains('is-acked') || (el.getAttribute('data-normal') && readValue(el) !== el.getAttribute('data-normal')))) cls = 'is-warn';
						line(labelOf(el).replace(/\s*\(اختیاری\)$/, ''), miss && el.hasAttribute('data-required') ? 'ثبت نشده' : txt === '' ? '—' : txt, cls);
					});
				}
				block.appendChild(ul);
				host.appendChild(block);
			});
			var n = notes && notes.value.trim();
			if (n) {
				var nb = document.createElement('div');
				nb.className = 'mns-ncl__rv-block';
				nb.innerHTML = '<p class="mns-ncl__rv-h">یادداشت</p><p class="mns-ncl__rv-note"></p>';
				qs('.mns-ncl__rv-note', nb).textContent = n;
				host.appendChild(nb);
			}
		}
		function showView(review) {
			setCollapse(formView, !review);
			setCollapse(reviewView, review);
			if (review) buildReview();
			if (confirmEl) setCollapse(confirmEl, false);
			window.scrollTo({ top: 0, behavior: 'smooth' });
		}
		if (reviewBtn) {
			reviewBtn.addEventListener('click', function () {
				/* something still open: show exactly what */
				var first = firstOpenRequired();
				if (first) {
					var miss = missingOf(first);
					var reason = qs('[data-mns-step-reason]', first);
					if (reason) {
						reason.classList.remove('is-hint');
						reason.textContent = 'هنوز مانده: ' + miss.map(labelOf).join('، ');
					}
					if (miss[0]) {
						flash(miss[0]);
						miss[0].scrollIntoView({ block: 'center', behavior: 'smooth' });
					}
					return;
				}
				showView(true);
			});
		}
		if (editBtn) {
			editBtn.addEventListener('click', function () {
				showView(false);
			});
		}
		if (finalBtn) {
			finalBtn.addEventListener('click', function () {
				setCollapse(confirmEl, true);
				scrollToEl(confirmEl, 'center');
			});
		}
		if (confirmEl) {
			var ok = qs('[data-mns-confirm-ok]', confirmEl);
			var cancel = qs('[data-mns-confirm-cancel]', confirmEl);
			var err = qs('[data-mns-confirm-error]', confirmEl);
			if (cancel) {
				cancel.addEventListener('click', function () {
					setCollapse(confirmEl, false);
				});
			}
			if (ok) {
				ok.addEventListener('click', function () {
					if (ok.classList.contains('is-loading')) return;
					if (err) err.textContent = '';
					if (navigator.onLine === false) {
						if (err) err.textContent = 'ثبت نشد، دوباره تلاش کنید.';
						return;
					}
					ok.classList.add('is-loading');
					ok.disabled = true;
					/* TODO(backend): one-time key; the server validates required fields and ranges, then locks. */
					window.setTimeout(function () {
						try {
							window.localStorage.removeItem(storeKey);
						} catch (e) {
							/* ignore */
						}
						dirty = false;
						window.location.href = ok.getAttribute('data-mns-go') || window.location.href;
					}, 900);
				});
			}
		}

		/* one-tap fill fields that declare data-normal (live + fixture) */
		qsa('[data-mns-ncl-all-normal]', root).forEach(function (btn) {
			btn.addEventListener('click', function () {
				var stepEl = btn.closest('[data-mns-step]');
				if (!stepEl || locked) return;
				fieldsOf(stepEl).forEach(function (el) {
					var n = el.getAttribute('data-normal');
					if (!n) return;
					var type = el.getAttribute('data-type');
					if (type === 'chips' || type === 'choice') {
						var radio = qs('input[value="' + n.replace(/"/g, '\\"') + '"]', el);
						if (radio) {
							radio.checked = true;
							radio.dispatchEvent(new Event('change', { bubbles: true }));
						}
					} else if (type === 'number' || type === 'text') {
						var inp = qs('input', el);
						if (inp) {
							inp.value = type === 'number' ? toFaDigits(n) : n;
							inp.dispatchEvent(new Event('input', { bubbles: true }));
						}
					} else if (type === 'check' && (n === '1' || n === 'yes')) {
						var cb = qs('input', el);
						if (cb) {
							cb.checked = true;
							cb.dispatchEvent(new Event('change', { bubbles: true }));
						}
					}
				});
				afterEdit(stepEl);
			});
		});
	}

	/* Live nurse checklist (one sheet, all sections open): progress in the bottom bar, explicit draft, confirmed
	   final submit. Nothing is saved by itself. */
	function initNurseChecklistLive() {
		var root = qs('[data-mns-cl]');
		if (!root || !qs('[data-mns-cl-form]', root)) return;
		/* the medicine form's photos and fields are handled by initNurseDrugLive() */
		var form = qs('[data-mns-cl-form]', root);
		var readonly = root.classList.contains('is-readonly');
		var sections = qsa('[data-mns-cl-sec]', form);
		var fields = qsa('[data-mns-cl-field]', form);
		var track = qs('[data-mns-cl-track]', form);
		var totalEl = qs('[data-mns-cl-total]', form);
		var saveTag = qs('[data-mns-cl-save]', form);
		var statusEl = qs('[data-mns-cl-status]', form);
		var mainEl = qs('[data-mns-cl-main]', form);
		var confirmEl = qs('[data-mns-cl-confirm]', form);
		var confirmStatus = qs('[data-mns-cl-confirm-status]', form);
		var draftBtn = qs('[data-mns-cl-draft]', form);
		var finalBtn = qs('[data-mns-cl-final]', form);
		var yesBtn = qs('[data-mns-cl-yes]', form);
		var noBtn = qs('[data-mns-cl-no]', form);
		var nonce = (window.mnsPublic && window.mnsPublic.restNonce) || '';
		var dirty = false;
		var busy = false;
		var version = 0;

		function latin(s) {
			return String(s == null ? '' : s)
				.replace(/[۰-۹]/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'.indexOf(d); })
				.replace(/[٠-٩]/g, function (d) { return '٠١٢٣٤٥٦٧٨٩'.indexOf(d); })
				.replace(/[٫،]/g, '.');
		}
		function typeOf(el) { return el.getAttribute('data-type'); }
		function bpOf(scope) {
			var s = qs('[data-bp="sys"]', scope);
			var d = qs('[data-bp="dia"]', scope);
			var sv = s ? latin(s.value).trim() : '';
			var dv = d ? latin(d.value).trim() : '';
			return sv && dv ? sv + '/' + dv : '';
		}
		function read(el) {
			var type = typeOf(el);
			if (type === 'check') return qs('input', el).checked ? '1' : '';
			if (type === 'extra') {
				var out = qs('[data-mns-cl-qtyval]', el);
				if (out) return Number(out.getAttribute('data-value')) > 0 ? out.getAttribute('data-value') : '';
				return qs('input', el).checked ? '1' : '';
			}
			if (type === 'bp') return bpOf(el);
			if (type === 'vitals') {
				var o = {};
				qsa('[data-part]', el).forEach(function (p) {
					var part = p.getAttribute('data-part');
					var v = part === 'bp' ? bpOf(p) : latin(qs('input', p).value).trim();
					if (v !== '') o[part] = v;
				});
				return o;
			}
			if (type === 'photo') {
				var h = qs('[data-mns-cl-files]', el);
				return h && h.value ? h.value.split(',').filter(Boolean) : [];
			}
			if (type === 'multi') return qsa('input:checked', el).map(function (i) { return i.value; });
			if (type === 'choice' || type === 'pain') {
				var on = qs('input:checked', el);
				return on ? on.value : '';
			}
			if (type === 'number') return latin(qs('input', el).value).trim();
			var t = qs('input, textarea', el);
			return t ? String(t.value || '').trim() : '';
		}

		/* ---- numbers: '' | ok | warn (unusual, ask) | bad (impossible) ---- */
		function limit(el, name) {
			var n = parseFloat(el.getAttribute('data-' + name));
			return isNaN(n) ? null : n;
		}
		function rangeState(el, raw) {
			if (raw === '') return '';
			var n = Number(raw);
			if (isNaN(n) || (limit(el, 'min') !== null && n < limit(el, 'min')) || (limit(el, 'max') !== null && n > limit(el, 'max'))) return 'bad';
			if ((limit(el, 'warn_min') !== null && n < limit(el, 'warn_min')) || (limit(el, 'warn_max') !== null && n > limit(el, 'warn_max'))) return 'warn';
			return 'ok';
		}
		function bpState(raw) {
			if (raw === '') return '';
			var m = /^(\d{2,3})\/(\d{2,3})$/.exec(raw);
			if (!m) return 'bad';
			var sys = +m[1];
			var dia = +m[2];
			if (sys < 50 || sys > 260 || dia < 30 || dia > 160 || dia >= sys) return 'bad';
			return sys < 90 || sys > 140 || dia < 60 || dia > 90 ? 'warn' : 'ok';
		}
		/* the calm hint under a number field; we never judge a value, we only ask whether it was typed right */
		function hint(el, quiet) {
			var type = typeOf(el);
			if (type !== 'number' && type !== 'bp' && type !== 'vitals') return;
			var msg = qs('[data-mns-cl-msg]', el);
			var state = '';
			if (type === 'number') state = rangeState(el, read(el));
			else if (type === 'bp') state = bpState(bpOf(el));
			else {
				qsa('[data-part]', el).forEach(function (p) {
					var s = p.getAttribute('data-part') === 'bp' ? bpState(bpOf(p)) : rangeState(p, latin(qs('input', p).value).trim());
					/* while the nurse is still typing in a box, say nothing about it */
					if (quiet && p.contains(document.activeElement)) s = '';
					p.classList.toggle('is-warn', s === 'warn');
					p.classList.toggle('is-bad', s === 'bad');
					if (s === 'bad' || (s === 'warn' && state !== 'bad')) state = s;
				});
			}
			if (quiet && type !== 'vitals' && el.contains(document.activeElement)) state = '';
			var asked = state === 'warn' && !el.hasAttribute('data-acked');
			el.classList.toggle('is-bad', state === 'bad');
			msg.textContent = '';
			if (state === 'bad') {
				msg.textContent = 'این عدد ممکن نیست؛ دوباره بررسی کنید.';
			} else if (asked && type === 'number') {
				var q = document.createElement('span');
				q.textContent = 'عدد ' + toFaDigits(read(el)) + ' درست وارد شده؟';
				msg.appendChild(q);
				if (!readonly) {
					var b = document.createElement('button');
					b.type = 'button';
					b.className = 'mns-cl__btn mns-cl__btn--sm';
					b.textContent = 'بله، درست است';
					b.addEventListener('click', function () {
						el.setAttribute('data-acked', '');
						changed(el);
						hint(el);
					});
					msg.appendChild(b);
				}
			} else if (state === 'warn' && type !== 'number') {
				msg.textContent = 'عدد را یک بار دیگر بررسی کنید.';
			}
		}

		function answered(el) {
			var type = typeOf(el);
			var v = read(el);
			if (type === 'number') {
				var s = rangeState(el, v);
				return s === 'ok' || (s === 'warn' && el.hasAttribute('data-acked'));
			}
			if (type === 'bp') {
				var b = bpState(v);
				return b === 'ok' || b === 'warn';
			}
			if (type === 'vitals') {
				return qsa('[data-part]', el).every(function (p) {
					var part = p.getAttribute('data-part');
					var st = part === 'bp' ? bpState(bpOf(p)) : rangeState(p, latin(qs('input', p).value).trim());
					return st === 'ok' || st === 'warn';
				});
			}
			if (otherUnwritten(el)) return false;
			if (Array.isArray(v)) return v.length > 0;
			return v !== '';
		}
		/* «سایر»: a text box that is open while that option is picked */
		function otherBox(el) { return qs('[data-mns-cl-other]', el); }
		function otherPicked(el) {
			var box = otherBox(el);
			return !!box && qsa('input:checked', el).some(function (i) { return i.value === box.getAttribute('data-mns-cl-other'); });
		}
		function otherText(el) { return String(qs('input', otherBox(el)).value || '').trim(); }
		function otherUnwritten(el) { return otherPicked(el) && !otherText(el); }
		function syncOther(el) {
			var box = el && otherBox(el);
			if (box) box.hidden = !otherPicked(el);
		}
		/* a marked extra: the nurse writes what it was */
		function extraText(el) {
			var box = qs('[data-mns-cl-xtext]', el);
			return box ? String(box.value || '').trim() : '';
		}
		function extraUnwritten(el) { return typeOf(el) === 'extra' && read(el) !== '' && !extraText(el); }
		function syncExtra(el) {
			var box = el && qs('[data-mns-cl-xnote]', el);
			if (box) box.hidden = read(el) === '';
		}
		/* ---- questions that exist only after a certain answer ("key=a|b") ---- */
		function dependency(el) {
			var cond = el.getAttribute('data-showif');
			if (!cond) return null;
			var at = cond.indexOf('=');
			var scope = el.closest('[data-mns-cl-service]') || root;
			return { el: qs('[data-mns-cl-field="' + cond.slice(0, at) + '"]', scope), values: cond.slice(at + 1).split('|') };
		}
		function visible(el) {
			var d = dependency(el);
			if (!d) return true;
			return !!d.el && visible(d.el) && d.values.indexOf(read(d.el)) > -1;
		}
		function applyShow() {
			fields.forEach(function (el) {
				if (el.hasAttribute('data-showif')) el.hidden = !visible(el);
			});
		}
		function applyForce(el) {
			var rule = el && el.getAttribute('data-force');
			if (!rule) return;
			var part = rule.split('|');
			if (read(el) !== part[0]) return;
			var target = qs('[data-mns-cl-field="' + part[1] + '"]', el.closest('[data-mns-cl-service]') || root);
			if (!target) return;
			qsa('input[type="radio"]', target).forEach(function (input) {
				if (input.value === part[2]) input.checked = true;
			});
		}
		/* blocks the final submit: a required answer that is missing, or an optional number that cannot be right */
		function isMissing(el) {
			if (!visible(el)) return false;
			if (el.hasAttribute('data-required')) return !answered(el);
			if (otherUnwritten(el) || extraUnwritten(el)) return true;
			var type = typeOf(el);
			if (type === 'number') return read(el) !== '' && !answered(el);
			if (type === 'bp') return bpState(bpOf(el)) === 'bad';
			return false;
		}
		function missing() { return fields.filter(isMissing); }

		function markMiss(el, on) {
			el.classList.toggle('is-miss', on);
			var tag = qs('.mns-cl__miss', el);
			if (!on) {
				if (tag) tag.remove();
				return;
			}
			if (tag) return;
			tag = document.createElement('small');
			tag.className = 'mns-cl__miss';
			var extra = extraUnwritten(el);
			tag.textContent = otherUnwritten(el) ? 'توضیح «سایر» را بنویسید' : (extra ? 'توضیح را بنویسید' : (read(el) === '' ? 'هنوز پر نشده' : 'کامل نیست'));
			var host = extra ? qs('.mns-cl__xnote', el) : (qs('.mns-cl__tick-t', el) || qs('.mns-cl__lab', el));
			if (!host) return;
			var opt = qs('.mns-cl__opttag', host);
			if (opt) host.insertBefore(tag, opt);
			else host.appendChild(tag);
		}

		/* ---- progress: one segment per section that has required answers ---- */
		var tracked = [];
		sections.forEach(function (sec) {
			var req = qsa('[data-mns-cl-field][data-required]', sec);
			if (!req.length) return;

			var item = { sec: sec, req: req, seg: null };
			if (track) {
				var seg = document.createElement('button');
				seg.type = 'button';
				seg.className = 'mns-cl__seg';
				seg.innerHTML = '<i><b></b></i><span><em></em><u></u></span>';
				qs('em', seg).textContent = sec.getAttribute('data-title') || '';
				seg.addEventListener('click', function () { sec.scrollIntoView({ block: 'start', behavior: 'smooth' }); });
				track.appendChild(seg);
				item.seg = seg;
			}
			tracked.push(item);
		});
		if (track) {
			track.classList.toggle('is-many', tracked.length > 3);
			track.hidden = !tracked.length;
		}

		function render() {
			var done = 0;
			var total = 0;
			var nowSet = false;
			tracked.forEach(function (t) {
				var req = t.req.filter(visible);
				var n = req.filter(answered).length;
				var full = n === req.length;
				var now = !full && !nowSet && !readonly;
				if (now) nowSet = true;
				done += n;
				total += req.length;
				t.sec.classList.toggle('is-done', full);
				t.sec.classList.toggle('is-now', now);
				var tag = qs('[data-mns-cl-count]', t.sec);
				if (tag) {
					tag.hidden = false;
					tag.classList.toggle('is-ok', full);
					tag.textContent = (full ? '✓ ' : '') + toFaDigits(n) + ' از ' + toFaDigits(req.length);
				}
				if (t.seg) {
					t.seg.classList.toggle('is-done', full);
					t.seg.classList.toggle('is-now', now);
					qs('b', t.seg).style.width = (req.length ? Math.round((n / req.length) * 100) : 100) + '%';
					qs('u', t.seg).textContent = toFaDigits(n) + '/' + toFaDigits(req.length);
					t.seg.setAttribute('aria-label', (t.sec.getAttribute('data-title') || '') + '، ' + toFaDigits(n) + ' از ' + toFaDigits(req.length));
				}
			});
			if (totalEl) {
				totalEl.textContent = !total ? '' : (done === total ? 'همه‌ی موارد الزامی پر شد' : toFaDigits(done) + ' از ' + toFaDigits(total) + ' مورد الزامی');
			}
		}

		function setSave(text, tone) {
			if (!saveTag) return;
			saveTag.hidden = !text;
			saveTag.textContent = text || '';
			saveTag.classList.toggle('is-ok', tone === 'ok');
			saveTag.classList.toggle('is-warn', tone === 'warn');
		}
		function showConfirm(on) {
			if (!confirmEl || !mainEl) return;
			confirmEl.hidden = !on;
			mainEl.hidden = on;
			if (confirmStatus) confirmStatus.textContent = '';
			var focus = on ? noBtn : finalBtn;
			if (focus) focus.focus({ preventScroll: true });
		}
		function changed(el) {
			applyForce(el);
			syncOther(el);
			syncExtra(el);
			applyShow();
			version++;
			dirty = true;
			setSave(root.getAttribute('data-unsaved') || 'ذخیره‌نشده', 'warn');
			if (el && el.classList.contains('is-miss') && !isMissing(el)) markMiss(el, false);
			if (statusEl) statusEl.textContent = '';
			if (confirmEl && !confirmEl.hidden) showConfirm(false);
			render();
		}

		/* ---- inputs ---- */
		form.addEventListener('submit', function (e) { e.preventDefault(); });
		/* Enter in a one-line box must not do anything surprising */
		form.addEventListener('keydown', function (e) {
			if (e.key === 'Enter' && e.target.tagName === 'INPUT') e.preventDefault();
		});
		form.addEventListener('input', function (e) {
			var t = e.target;
			if (t.type === 'file') return;
			var el = t.closest('[data-mns-cl-field]');
			if (el) {
				var type = typeOf(el);
				if (type === 'number' || type === 'bp' || type === 'vitals') {
					var clean = toFaDigits(latin(t.value).replace(type === 'bp' || t.hasAttribute('data-bp') ? /[^0-9]/g : /[^0-9.\-]/g, ''));
					if (clean !== t.value) t.value = clean;
					el.removeAttribute('data-acked');
					hint(el, true);
				}
			}
			changed(el || t.closest('.mns-cl__item'));
		});
		form.addEventListener('change', function (e) {
			var t = e.target;
			if (t.type === 'file') return;
			if (t.type === 'checkbox' || t.type === 'radio') changed(t.closest('[data-mns-cl-field]'));
		});
		form.addEventListener('focusout', function (e) {
			var el = e.target.closest && e.target.closest('[data-mns-cl-field]');
			if (el) window.setTimeout(function () { hint(el, true); }, 0);
		});

		qsa('[data-mns-cl-normal]', root).forEach(function (btn) {
			btn.addEventListener('click', function () {
				var sec = btn.closest('[data-mns-cl-sec]');
				qsa('[data-mns-cl-field][data-normal]', sec).forEach(function (el) {
					var normal = el.getAttribute('data-normal');
					qsa('input[type="radio"], input[type="checkbox"]', el).forEach(function (input) {
						if (input.value === normal && !input.checked) {
							input.checked = true;
							changed(el);
						}
					});
				});
			});
		});

		/* «the usual visit»: every usual answer at once */
		var normalAll = qs('[data-mns-cl-normal-all]', root);
		if (normalAll) {
			normalAll.addEventListener('click', function () {
				qsa('[data-mns-cl-field][data-normal]', root).forEach(function (el) {
					qsa('input[type="radio"]', el).forEach(function (input) {
						if (input.value === el.getAttribute('data-normal') && !input.checked) {
							input.checked = true;
							changed(el);
						}
					});
				});
			});
		}

		/* ---- extra services done more than once: a − n + counter ---- */
		form.addEventListener('click', function (e) {
			var step = e.target.closest('[data-mns-cl-qty]');
			if (!step || readonly) return;
			var el = step.closest('[data-mns-cl-field]');
			var out = qs('[data-mns-cl-qtyval]', el);
			var max = parseInt(el.getAttribute('data-max'), 10) || 1;
			var n = Math.max(0, Math.min(max, Number(out.getAttribute('data-value')) + Number(step.getAttribute('data-mns-cl-qty'))));
			if (String(n) === out.getAttribute('data-value')) return;
			out.setAttribute('data-value', String(n));
			out.textContent = toFaDigits(n);
			changed(el);
		});

		/* ---- consumables the nurse bought: name + amount rows ---- */
		var buys = qs('[data-mns-cl-buys]', form);
		var buyAdd = qs('[data-mns-cl-buy-add]', form);
		if (buyAdd) {
			buyAdd.addEventListener('click', function () {
				if (qsa('[data-mns-cl-buy]', buys).length >= 30) return;
				var holder = document.createElement('div');
				holder.innerHTML = qs('[data-mns-cl-buy-template]', form).innerHTML.trim();
				var row = holder.firstElementChild;
				buys.appendChild(row);
				changed(null);
				qs('input', row).focus();
			});
		}
		if (buys) {
			buys.addEventListener('click', function (e) {
				var del = e.target.closest('[data-mns-cl-buy-remove]');
				if (!del || readonly) return;
				del.closest('[data-mns-cl-buy]').remove();
				changed(null);
			});
			buys.addEventListener('input', function (e) {
				if (!e.target.hasAttribute('data-mns-cl-buy-amount')) return;
				var digits = latin(e.target.value).replace(/[^0-9]/g, '').replace(/^0+/, '').slice(0, 9);
				e.target.value = toFaDigits(digits.replace(/\B(?=(\d{3})+(?!\d))/g, ','));
			});
		}
		function consumables() {
			return qsa('[data-mns-cl-buy]', form).map(function (row) {
				return {
					name: qs('[data-mns-cl-buy-name]', row).value.trim(),
					amount: latin(qs('[data-mns-cl-buy-amount]', row).value).replace(/[^0-9]/g, ''),
					note: qs('[data-mns-cl-buy-note]', row).value.trim()
				};
			}).filter(function (r) { return r.name || r.amount || r.note; });
		}
		function halfRows() {
			return qsa('[data-mns-cl-buy]', form).filter(function (row) {
				var name = qs('[data-mns-cl-buy-name]', row).value.trim();
				var amount = latin(qs('[data-mns-cl-buy-amount]', row).value).replace(/[^0-9]/g, '');
				var note = qs('[data-mns-cl-buy-note]', row).value.trim();
				return (name || amount || note) && (!name || !Number(amount) || !note);
			});
		}

		/* ---- photos: private upload for this order; the field keeps the file ids ---- */
		var fileApi = root.getAttribute('data-file-api') || '';
		function syncFiles(el) {
			var ids = qsa('[data-mns-cl-thumbs] li', el).map(function (li) { return li.getAttribute('data-id'); });
			qs('[data-mns-cl-files]', el).value = ids.join(',');
			var pick = qs('[data-mns-cl-pick]', el);
			if (pick) pick.hidden = ids.length >= (parseInt(el.getAttribute('data-max'), 10) || 1);
			changed(el);
		}
		function trashButton() {
			var del = document.createElement('button');
			del.type = 'button';
			del.className = 'mns-cl__trash';
			del.setAttribute('data-mns-cl-unfile', '');
			del.setAttribute('aria-label', 'حذف عکس');
			del.innerHTML = '<svg class="mns-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6M10 11v6M14 11v6"/></svg>';
			return del;
		}
		function upload(el, file) {
			var msg = qs('[data-mns-cl-msg]', el);
			if (!fileApi || !nonce) {
				msg.textContent = 'ارسال عکس در دسترس نیست.';
				return;
			}
			var fd = new FormData();
			fd.append('file', file, file.name);
			msg.textContent = 'در حال ارسال…';
			el.classList.add('is-loading');
			fetch(fileApi + (fileApi.indexOf('?') > -1 ? '&' : '?') + '_envelope=1', {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'X-WP-Nonce': nonce },
				body: fd
			})
				.then(function (r) { return r.json(); })
				.then(function (raw) {
					el.classList.remove('is-loading');
					var body = unwrapMns(raw);
					var data = body && (body.data || body);
					if (!body || body.ok === false || !data || !data.id) {
						msg.textContent = (body && body.error && body.error.message) || 'ارسال نشد؛ دوباره تلاش کنید.';
						return;
					}
					msg.textContent = '';
					var li = document.createElement('li');
					li.setAttribute('data-id', String(data.id));
					var img = document.createElement('img');
					img.src = data.url + (data.url.indexOf('?') > -1 ? '&' : '?') + '_wpnonce=' + encodeURIComponent(nonce);
					img.alt = '';
					li.appendChild(img);
					li.appendChild(trashButton());
					qs('[data-mns-cl-thumbs]', el).appendChild(li);
					syncFiles(el);
				})
				.catch(function () {
					el.classList.remove('is-loading');
					msg.textContent = 'خطای شبکه؛ دوباره تلاش کنید.';
				});
		}
		qsa('[data-mns-cl-field][data-type="photo"]', form).forEach(function (el) {
			var input = qs('[data-mns-cl-file]', el);
			if (input) {
				input.addEventListener('change', function () {
					if (input.files && input.files[0]) upload(el, input.files[0]);
					input.value = '';
				});
			}
			el.addEventListener('click', function (e) {
				var del = e.target.closest('[data-mns-cl-unfile]');
				if (!del || readonly) return;
				del.closest('li').remove();
				syncFiles(el);
			});
		});

		/* ---- save ---- */
		function collect() {
			var out = {};
			qsa('[data-mns-cl-service]', root).forEach(function (svc) {
				var values = {};
				var ack = {};
				qsa('[data-mns-cl-field]', svc).forEach(function (el) {
					if (!visible(el)) return;
					var key = el.getAttribute('data-mns-cl-field');
					var v = read(el);
					var empty = Array.isArray(v) ? !v.length : (typeof v === 'object' ? !Object.keys(v).length : v === '');
					if (!empty) values[key] = v;
					if (otherPicked(el) && otherText(el)) values[key + '__other'] = otherText(el);
					if (!empty && extraText(el)) values[key + '__note'] = extraText(el);
					if (!empty && el.hasAttribute('data-acked')) ack[key] = true;
				});
				out[svc.getAttribute('data-mns-cl-service')] = { values: values, warn_ack: ack };
			});
			return out;
		}
		function post(state, btn, out) {
			if (busy) return;
			function say(text) { if (out) out.textContent = text; }
			var url = root.getAttribute('data-rest') || '';
			if (!url || !nonce) {
				say('ذخیره در دسترس نیست؛ صفحه را دوباره باز کنید.');
				return;
			}
			if (navigator.onLine === false) {
				say('آفلاین هستید. صفحه را نبندید و بعد از وصل شدن دوباره بزنید.');
				return;
			}
			busy = true;
			say('');
			btn.classList.add('is-loading');
			btn.disabled = true;
			var sent = version;
			var notes = qs('[data-mns-cl-notes]', form);
			var payload = root.getAttribute('data-payload') === 'report'
				? { state: state, sections: collect().report }
				: { state: state, by_service: collect() };
			if (notes) payload.notes = String(notes.value || '');
			if (buys) payload.consumables = consumables();
			function release() {
				busy = false;
				btn.classList.remove('is-loading');
				btn.disabled = false;
			}
			fetch(url + (url.indexOf('?') >= 0 ? '&' : '?') + '_envelope=1', {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
				body: JSON.stringify(payload)
			})
				.then(function (r) { return r.json(); })
				.then(function (raw) {
					var body = unwrapMns(raw);
					if (!body || !body.ok) {
						release();
						say((body && body.error && body.error.message) || (body && body.message) || 'ذخیره نشد؛ دوباره تلاش کنید.');
						return;
					}
					if (state === 'done') {
						dirty = false;
						var next = root.getAttribute('data-done-url');
						if (next) window.location.replace(next);
						else window.location.reload();
						return;
					}
					release();
					if (sent === version) {
						dirty = false;
						setSave('پیش‌نویس ذخیره شد', 'ok');
					}
				})
				.catch(function () {
					release();
					say('خطای شبکه؛ صفحه را نبندید و دوباره تلاش کنید.');
				});
		}
		if (draftBtn) {
			draftBtn.addEventListener('click', function () { post('draft', draftBtn, statusEl); });
		}
		if (finalBtn) {
			finalBtn.addEventListener('click', function () {
				var drug = qs('[data-mns-dr]');
				if (drug && drug.mnsDirty && drug.mnsDirty()) {
					statusEl.textContent = 'دارو ذخیره‌نشده دارد؛ اول «ذخیره‌ی دارو» را بزنید.';
					return;
				}
				var half = halfRows();
				if (half.length) {
					statusEl.textContent = 'نام، مبلغ و توضیح هر قلم مصرفی را کامل کنید.';
					half[0].scrollIntoView({ block: 'center', behavior: 'smooth' });
					return;
				}
				var open = missing();
				fields.forEach(function (el) { markMiss(el, open.indexOf(el) > -1); });
				if (open.length) {
					open.forEach(function (el) { hint(el); });
					statusEl.textContent = toFaDigits(open.length) + ' مورد مانده؛ در صفحه مشخص شد.';
					open[0].scrollIntoView({ block: 'center', behavior: 'smooth' });
					return;
				}
				statusEl.textContent = '';
				showConfirm(true);
			});
		}
		if (noBtn) noBtn.addEventListener('click', function () { showConfirm(false); });
		if (yesBtn) yesBtn.addEventListener('click', function () { post('done', yesBtn, confirmStatus); });

		window.addEventListener('beforeunload', function (e) {
			if (dirty && !readonly) {
				e.preventDefault();
				e.returnValue = '';
			}
		});

		/* The theme clips <html> and <body> sideways, which silently turns off sticky positioning inside them. */
		if (!readonly) {
			for (var up = root.parentElement; up && up !== document.documentElement; up = up.parentElement) {
				var css = window.getComputedStyle(up);
				if (css.overflowX !== 'visible' || css.overflowY !== 'visible') up.style.overflow = 'visible';
			}
		}

		/* ---- the bar sits right above the phone's bottom navigation ---- */
		function placeBar() {
			var nav = document.querySelector('.mns-bottom-nav');
			var h = nav && window.getComputedStyle(nav).display !== 'none' ? nav.offsetHeight : 0;
			root.style.setProperty('--mns-cl-nav', h + 'px');
		}
		window.addEventListener('resize', placeBar);
		placeBar();

		fields.forEach(function (el) { hint(el); });
		applyShow();
		render();
		root.mnsDirty = function () { return dirty && !readonly; };
	}

	/* Live medicine step: its own page, or folded on top of the checklist. Saved only by its buttons; a consult
	   result is registered at once and locked; the final submit exists only after the service ended. */
	function initNurseDrugLive() {
		var root = qs('[data-mns-dr]');
		/* the fold on the checklist page */
		var toggle = qs('[data-mns-dr-toggle]');
		var fold = qs('[data-mns-dr-fold]');
		if (toggle && fold) {
			toggle.addEventListener('click', function () {
				var open = fold.hidden;
				fold.hidden = !open;
				toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
			});
		}
		if (!root || !qs('[data-mns-dr-form]', root)) return;
		var form = qs('[data-mns-dr-form]', root);
		var readonly = root.hasAttribute('data-readonly');
		var list = qs('[data-mns-dr-list]', root);
		var approval = qs('[data-mns-dr-approval]', root);
		var statusEl = qs('[data-mns-dr-status]', root);
		var saveTag = qs('[data-mns-dr-save]', root);
		var mainEl = qs('[data-mns-dr-main]', root);
		var confirmEl = qs('[data-mns-dr-confirm]', root);
		var confirmStatus = qs('[data-mns-dr-confirm-status]', root);
		var nonce = (window.mnsPublic && window.mnsPublic.restNonce) || '';
		var consulted = qs('[data-mns-dr-result]', root) && !qs('[data-mns-dr-result]', root).hidden;
		var dirty = false;
		var busy = false;
		var version = 0;
		var pending = null;
		var serial = qsa('[data-mns-dr-drug]', list).length;

		function drugs() { return qsa('[data-mns-dr-drug]', list); }
		function field(scope, key) { return qs('[data-mns-cl-field="' + key + '"]', scope); }
		function read(el) {
			if (!el) return '';
			var type = el.getAttribute('data-type');
			if (type === 'photo') {
				var h = qs('[data-mns-cl-files]', el);
				return h && h.value ? h.value.split(',').filter(Boolean) : [];
			}
			if (type === 'choice') {
				var on = qs('input:checked', el);
				return on ? on.value : '';
			}
			var t = qs('input, textarea', el);
			return t ? String(t.value || '').trim() : '';
		}
		function otherInput(el) {
			var box = qs('[data-mns-cl-other]', el);
			return box ? qs('input', box) : null;
		}
		function syncOther(el) {
			var box = qs('[data-mns-cl-other]', el);
			if (box) box.hidden = read(el) !== box.getAttribute('data-mns-cl-other');
		}
		function pathValue() {
			var on = qs('[data-mns-dr-path] input:checked', root);
			return on ? on.value : '';
		}
		function needing() {
			return drugs().filter(function (d) { return read(field(d, 'needs')) === 'بله'; });
		}
		function render() {
			var all = drugs();
			all.forEach(function (d, i) {
				qs('[data-mns-dr-title]', d).textContent = 'داروی ' + toFaDigits(i + 1);
			});
			var none = qs('[data-mns-dr-none]', root);
			if (none) none.hidden = all.length > 0;
			var add = qs('[data-mns-dr-add]', root);
			if (add) add.hidden = all.length >= 20;
			var need = needing();
			approval.hidden = !need.length;
			qs('[data-mns-dr-needing]', root).textContent = 'برای این داروها لازم است: ' + need.map(function (d, i) {
				return read(field(d, 'name')) || 'داروی ' + toFaDigits(all.indexOf(d) + 1);
			}).join('، ');
			qs('[data-mns-dr-rx]', root).hidden = pathValue() !== 'rx';
			qs('[data-mns-dr-consult]', root).hidden = pathValue() !== 'consult';
		}
		function setSave(text, ok) {
			if (!saveTag) return;
			saveTag.hidden = !text;
			saveTag.textContent = text || '';
			saveTag.classList.toggle('is-ok', !!ok);
			saveTag.classList.toggle('is-warn', !ok);
		}
		function clearMiss(el) {
			if (!el) return;
			el.classList.remove('is-miss');
			var tag = qs('.mns-cl__miss', el);
			if (tag) tag.remove();
		}
		function miss(el, text) {
			clearMiss(el);
			el.classList.add('is-miss');
			var tag = document.createElement('small');
			tag.className = 'mns-cl__miss';
			tag.textContent = text || 'هنوز پر نشده';
			var host = qs('.mns-cl__lab', el);
			if (host) host.appendChild(tag);
		}
		function changed(el) {
			if (el) {
				syncOther(el);
				clearMiss(el);
			}
			version++;
			dirty = true;
			setSave('ذخیره‌نشده', false);
			if (statusEl) statusEl.textContent = '';
			if (confirmEl && !confirmEl.hidden) showConfirm(null);
			render();
		}

		form.addEventListener('submit', function (e) { e.preventDefault(); });
		form.addEventListener('keydown', function (e) {
			if (e.key === 'Enter' && e.target.tagName === 'INPUT') e.preventDefault();
		});
		form.addEventListener('input', function (e) {
			var t = e.target;
			if (t.type === 'file' || t.type === 'radio' || t.hasAttribute('data-mns-dr-cnote')) return;
			changed(t.closest('.mns-cl__item'));
		});
		form.addEventListener('change', function (e) {
			var t = e.target;
			/* picking a consult result is not an edit of the saved form */
			if (t.type !== 'radio' || t.name === 'mns-dr-result') return;
			changed(t.closest('.mns-cl__item'));
		});

		/* ---- medicines ---- */
		var addBtn = qs('[data-mns-dr-add]', root);
		if (addBtn) {
			addBtn.addEventListener('click', function () {
				var tpl = qs('[data-mns-dr-template]', root);
				var holder = document.createElement('div');
				holder.innerHTML = tpl.innerHTML.replace(/__i__/g, 'n' + (++serial));
				var card = holder.firstElementChild;
				list.appendChild(card);
				changed(null);
				var first = qs('input', card);
				if (first) first.focus();
			});
		}

		/* ---- photos ---- */
		var fileApi = root.getAttribute('data-file-api') || '';
		function syncFiles(el) {
			var ids = qsa('[data-mns-cl-thumbs] li', el).map(function (li) { return li.getAttribute('data-id'); });
			qs('[data-mns-cl-files]', el).value = ids.join(',');
			var pick = qs('[data-mns-cl-pick]', el);
			if (pick) pick.hidden = ids.length >= (parseInt(el.getAttribute('data-max'), 10) || 1);
			changed(el);
		}
		function upload(el, file) {
			var msg = qs('[data-mns-cl-msg]', el);
			if (!fileApi || !nonce) {
				msg.textContent = 'ارسال عکس در دسترس نیست.';
				return;
			}
			var fd = new FormData();
			fd.append('file', file, file.name);
			msg.textContent = 'در حال ارسال…';
			el.classList.add('is-loading');
			fetch(fileApi + (fileApi.indexOf('?') > -1 ? '&' : '?') + '_envelope=1', {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'X-WP-Nonce': nonce },
				body: fd
			})
				.then(function (r) { return r.json(); })
				.then(function (raw) {
					el.classList.remove('is-loading');
					var body = unwrapMns(raw);
					var data = body && (body.data || body);
					if (!body || body.ok === false || !data || !data.id) {
						msg.textContent = (body && body.error && body.error.message) || 'ارسال نشد؛ دوباره تلاش کنید.';
						return;
					}
					msg.textContent = '';
					var li = document.createElement('li');
					li.setAttribute('data-id', String(data.id));
					var img = document.createElement('img');
					img.src = data.url + (data.url.indexOf('?') > -1 ? '&' : '?') + '_wpnonce=' + encodeURIComponent(nonce);
					img.alt = '';
					var del = document.createElement('button');
					del.type = 'button';
					del.className = 'mns-cl__trash';
					del.setAttribute('data-mns-cl-unfile', '');
					del.setAttribute('aria-label', 'حذف عکس');
					del.innerHTML = '<svg class="mns-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6M10 11v6M14 11v6"/></svg>';
					li.appendChild(img);
					li.appendChild(del);
					qs('[data-mns-cl-thumbs]', el).appendChild(li);
					syncFiles(el);
				})
				.catch(function () {
					el.classList.remove('is-loading');
					msg.textContent = 'خطای شبکه؛ دوباره تلاش کنید.';
				});
		}
		root.addEventListener('change', function (e) {
			var input = e.target;
			if (!input.hasAttribute || !input.hasAttribute('data-mns-cl-file')) return;
			var el = input.closest('[data-mns-cl-field]');
			if (el && input.files && input.files[0]) upload(el, input.files[0]);
			input.value = '';
		});
		root.addEventListener('click', function (e) {
			if (readonly) return;
			var unfile = e.target.closest('[data-mns-cl-unfile]');
			if (unfile) {
				var el = unfile.closest('[data-mns-cl-field]');
				unfile.closest('li').remove();
				syncFiles(el);
				return;
			}
			var remove = e.target.closest('[data-mns-dr-remove]');
			if (remove) {
				remove.closest('[data-mns-dr-drug]').remove();
				changed(null);
			}
		});

		/* ---- save ---- */
		function collect() {
			var rx = field(root, 'rx_photos');
			var doctor = field(root, 'rx_doctor');
			return {
				drugs: drugs().map(function (d) {
					var out = {};
					qsa('[data-mns-cl-field]', d).forEach(function (el) {
						var key = el.getAttribute('data-mns-cl-field');
						out[key] = read(el);
						var other = otherInput(el);
						if (other) out[key + '__other'] = String(other.value || '').trim();
					});
					return out;
				}),
				path: pathValue(),
				rx_photos: read(rx),
				rx_doctor: read(doctor)
			};
		}
		function post(state, btn, out, register, done) {
			if (busy) return;
			function say(text) { if (out) out.textContent = text; }
			var url = root.getAttribute('data-rest') || '';
			if (!url || !nonce) {
				say('ذخیره در دسترس نیست؛ صفحه را دوباره باز کنید.');
				return;
			}
			if (navigator.onLine === false) {
				say('آفلاین هستید. صفحه را نبندید و بعد از وصل شدن دوباره بزنید.');
				return;
			}
			busy = true;
			say('');
			btn.classList.add('is-loading');
			btn.disabled = true;
			var sent = version;
			var sections = collect();
			if (register) sections.register = register;
			function release() {
				busy = false;
				btn.classList.remove('is-loading');
				btn.disabled = false;
			}
			fetch(url + (url.indexOf('?') >= 0 ? '&' : '?') + '_envelope=1', {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
				body: JSON.stringify({ state: state, sections: sections })
			})
				.then(function (r) { return r.json(); })
				.then(function (raw) {
					var body = unwrapMns(raw);
					release();
					if (!body || !body.ok) {
						say((body && body.error && body.error.message) || (body && body.message) || 'ذخیره نشد؛ دوباره تلاش کنید.');
						return;
					}
					if (sent === version) {
						dirty = false;
						setSave('دارو ذخیره شد', true);
					}
					if (done) done();
				})
				.catch(function () {
					release();
					say('خطای شبکه؛ صفحه را نبندید و دوباره تلاش کنید.');
				});
		}
		/* after the final submit the form simply becomes read-only (a reload would drop unsaved checklist edits) */
		function lock() {
			readonly = true;
			dirty = false;
			qsa('input, textarea, select', form).forEach(function (i) { i.disabled = true; });
			qsa('[data-mns-dr-remove], [data-mns-cl-unfile], [data-mns-cl-pick], [data-mns-dr-add], [data-mns-dr-register-box]', root).forEach(function (n) { n.remove(); });
			if (mainEl) mainEl.remove();
			if (confirmEl) confirmEl.remove();
			mainEl = confirmEl = null;
			qs('[data-mns-dr-closed]', root).hidden = false;
		}
		function showConfirm(ask) {
			if (!confirmEl || !mainEl) return;
			pending = ask;
			confirmEl.hidden = !ask;
			mainEl.hidden = !!ask;
			confirmStatus.textContent = '';
			if (ask) {
				qs('[data-mns-dr-confirm-q]', root).textContent = ask.question;
				confirmEl.scrollIntoView({ block: 'center', behavior: 'smooth' });
			}
		}

		function problems() {
			var bad = [];
			if (!drugs().length) return ['empty'];
			drugs().forEach(function (d) {
				['name', 'dose', 'route', 'needs', 'photos'].forEach(function (key) {
					var el = field(d, key);
					var v = read(el);
					var other = otherInput(el);
					if (Array.isArray(v) ? !v.length : v === '') bad.push([el, '']);
					else if (other && !qs('[data-mns-cl-other]', el).hidden && !other.value.trim()) bad.push([el, 'توضیح «سایر» را بنویسید']);
				});
			});
			if (needing().length) {
				var path = pathValue();
				if (!path) bad.push([qs('[data-mns-dr-path]', root), '']);
				else if (path === 'rx' && !read(field(root, 'rx_photos')).length) bad.push([field(root, 'rx_photos'), '']);
				else if (path === 'consult' && !consulted) bad.push([qs('[data-mns-dr-consult]', root), 'نتیجه‌ی مشاوره ثبت نشده']);
			}
			return bad;
		}

		var draftBtn = qs('[data-mns-dr-draft]', root);
		if (draftBtn) draftBtn.addEventListener('click', function () { post('draft', draftBtn, statusEl); });
		var finalBtn = qs('[data-mns-dr-final]', root);
		if (finalBtn) {
			finalBtn.addEventListener('click', function () {
				var sheet = qs('[data-mns-cl]');
				if (sheet && sheet.mnsDirty && sheet.mnsDirty()) {
					statusEl.textContent = 'چک‌لیست ذخیره‌نشده دارد؛ اول «ذخیره‌ی پیش‌نویس» را بزنید.';
					return;
				}
				qsa('.mns-cl__item', root).forEach(clearMiss);
				var bad = problems();
				if (bad[0] === 'empty') {
					statusEl.textContent = 'دست‌کم یک دارو اضافه کنید.';
					return;
				}
				if (bad.length) {
					bad.forEach(function (b) { miss(b[0], b[1]); });
					statusEl.textContent = toFaDigits(bad.length) + ' مورد مانده؛ در صفحه مشخص شد.';
					bad[0][0].scrollIntoView({ block: 'center', behavior: 'smooth' });
					return;
				}
				showConfirm({ question: 'مرحله‌ی دارو ثبت نهایی شود؟', run: function (btn) {
					post('done', btn, confirmStatus, null, function () {
						lock();
						var next = root.getAttribute('data-done-url');
						if (next) window.location.replace(next);
					});
				} });
			});
		}

		/* ---- consult result: registered at once ---- */
		var regBtn = qs('[data-mns-dr-register]', root);
		if (regBtn) {
			regBtn.addEventListener('click', function () {
				var on = qs('input[name="mns-dr-result"]:checked', root);
				if (!on) {
					statusEl.textContent = 'نتیجه‌ی مشاوره را انتخاب کنید.';
					return;
				}
				if (!needing().some(function (d) { return read(field(d, 'name')); })) {
					statusEl.textContent = 'اول نام داروی نیازمند تأیید را بنویسید.';
					return;
				}
				var result = on.value;
				var label = on.parentNode.textContent.trim();
				var note = qs('[data-mns-dr-cnote]', root).value.trim();
				function saved() {
					var now = toFaDigits(new Date().toLocaleTimeString('en-GB', { timeZone: 'Asia/Tehran', hour: '2-digit', minute: '2-digit' }));
					on.checked = false;
					if (result === 'none') {
						var p = document.createElement('p');
						p.className = 'mns-dr__try';
						p.textContent = 'تماس بی‌پاسخ، ساعت ' + now;
						qs('[data-mns-dr-log]', root).appendChild(p);
						return;
					}
					consulted = true;
					var box = qs('[data-mns-dr-result]', root);
					box.hidden = false;
					box.classList.toggle('is-denied', result === 'denied');
					box.innerHTML = '';
					var lines = [['b', 'نتیجه: ' + label], ['small', 'ثبت شد' + (note ? ' · ' + note : '')]];
					if (result === 'denied') {
						lines.push(['small', 'دارو نباید داده شود. پشتیبانی با شما تماس می‌گیرد.']);
						needing().forEach(function (d) {
							qsa('input', field(d, 'status')).forEach(function (i) { i.checked = i.value === 'تجویز نشد'; });
						});
					}
					lines.forEach(function (l) {
						var n = document.createElement(l[0]);
						n.textContent = l[1];
						box.appendChild(n);
					});
					qs('[data-mns-dr-register-box]', root).remove();
					qsa('[data-mns-dr-path] input', root).forEach(function (i) { i.disabled = true; });
				}
				var register = { result: result, note: note };
				if (result === 'none') {
					post('draft', regBtn, statusEl, register, saved);
					return;
				}
				showConfirm({ question: 'نتیجه‌ی «' + label + '» ثبت شود؟', run: function (btn) {
					post('draft', btn, confirmStatus, register, function () {
						showConfirm(null);
						saved();
					});
				} });
			});
		}
		if (confirmEl) {
			qs('[data-mns-dr-no]', root).addEventListener('click', function () { showConfirm(null); });
			qs('[data-mns-dr-yes]', root).addEventListener('click', function () {
				if (pending) pending.run(qs('[data-mns-dr-yes]', root));
			});
		}

		window.addEventListener('beforeunload', function (e) {
			if (dirty && !readonly) {
				e.preventDefault();
				e.returnValue = '';
			}
		});
		render();
		root.mnsDirty = function () { return dirty && !readonly; };
	}

	/* Back on the order page after a final submit (?mns_done=checklist|drug|report): what changed pulses. */
	function initNurseDonePulse() {
		var view = qs('.mns-nview');
		if (!view || !window.URL) return;
		var url = new URL(window.location.href);
		var done = url.searchParams.get('mns_done');
		if (!done) return;
		url.searchParams.delete('mns_done');
		if (window.history && window.history.replaceState) window.history.replaceState(null, '', url.toString());
		var found = (done === 'report'
			? [qs('[data-mns-wait]', view), qs('[aria-labelledby="mns-nv-report"]', view), qs('[data-mns-track="report"].is-done', view)]
			: [qs('[data-mns-key="' + done.replace(/[^a-z]/g, '') + '"]', view), qs('[data-mns-track="work"].is-done', view)]
		).filter(Boolean);
		if (!found.length) return;
		window.setTimeout(function () {
			found[0].scrollIntoView({ block: 'center', behavior: 'smooth' });
			found.forEach(function (el) { el.classList.add('is-pulse'); });
		}, 350);
	}

	/* Nurse end-of-visit report (P-31): sections in any order that complete themselves, one tap for the usual visit,
	   an always-reachable urgent notice, photos with consent, autosave, review and final submit. */
	function initNurseReport() {
		var root = qs('[data-mns-nrp]');
		if (!root || !qs('[data-mns-rp-form]', root)) return;
		var cfg = {};
		try {
			cfg = JSON.parse(root.getAttribute('data-config') || '{}') || {};
		} catch (e) {
			cfg = {};
		}
		var normalVals = cfg.normal || {};
		var phase = root.getAttribute('data-phase') || 'open';
		var locked = phase === 'submitted';
		var storeKey = root.getAttribute('data-key') || 'mns-nrp';
		var secs = qsa('[data-mns-sec]', root);
		var fields = qsa('[data-mns-rp-field]', root);
		var segs = qsa('[data-mns-seg]', root);
		var progress = qs('[data-mns-rp-progress]', root);
		var quickEl = qs('[data-mns-rp-quick]', root);
		var normalRow = qs('[data-mns-rp-normalrow]', root);
		var finish = qs('[data-mns-rp-finish]', root);
		var urgentPanel = qs('[data-mns-rp-urgent]', root);
		var urgentBtn = qs('[data-mns-rp-urgent-toggle]', root);
		var urgentLabel = qs('[data-mns-rp-urgent-label]', root);
		var urgentText = qs('[data-mns-rp-urgent-text]', root);
		var urgentSet = qs('[data-mns-rp-urgent-set]', root);
		var urgentReason = qs('[data-mns-rp-urgent-reason]', root);
		var st = { open: {}, urgent: false, quickGone: false, normalGone: false };
		var files = [];

		function setCollapse(el, open) {
			if (!el) return;
			el.classList.toggle('is-open', open);
			if ('inert' in el) el.inert = !open;
		}
		function latin(s) {
			return String(s == null ? '' : s)
				.replace(/[۰-۹]/g, function (d) {
					return '۰۱۲۳۴۵۶۷۸۹'.indexOf(d);
				})
				.replace(/[٠-٩]/g, function (d) {
					return '٠١٢٣٤٥٦٧٨٩'.indexOf(d);
				});
		}
		function keyOf(el) {
			return el.getAttribute('data-mns-rp-field');
		}
		function fieldByKey(k) {
			return qs('[data-mns-rp-field="' + k + '"]', root);
		}
		function readRaw(el) {
			var type = el.getAttribute('data-type');
			if (type === 'text') return qs('textarea', el).value.trim();
			if (type === 'number') return latin(qs('input', el).value).trim();
			var on = qs('input:checked', el);
			return on ? on.value : '';
		}
		/* a field that is hidden by its condition has no value */
		function visible(el) {
			var cond = el.getAttribute('data-showif');
			if (!cond) return true;
			var p = cond.split('=');
			var dep = fieldByKey(p[0]);
			if (!dep || !visible(dep)) return false;
			return p[1].split('|').indexOf(readRaw(dep)) !== -1;
		}
		function val(k) {
			var el = fieldByKey(k);
			return el && visible(el) ? readRaw(el) : '';
		}
		function numberBad(el) {
			var raw = readRaw(el);
			if (el.getAttribute('data-type') !== 'number' || raw === '') return false;
			var n = parseFloat(raw);
			var inp = qs('input', el);
			return isNaN(n) || n < parseFloat(inp.getAttribute('data-min')) || n > parseFloat(inp.getAttribute('data-maxv'));
		}
		function missingOf(secEl) {
			return qsa('[data-mns-rp-field]', secEl).filter(function (el) {
				if (!visible(el)) return false;
				if (numberBad(el)) return true;
				return el.hasAttribute('data-required') && readRaw(el) === '';
			});
		}
		function hasAny(secEl) {
			return qsa('[data-mns-rp-field]', secEl).some(function (el) {
				return visible(el) && readRaw(el) !== '';
			});
		}
		function secComplete(secEl) {
			if (secEl.hasAttribute('data-required')) return missingOf(secEl).length === 0;
			return hasAny(secEl) && missingOf(secEl).length === 0;
		}
		function isNormal() {
			return Object.keys(normalVals).every(function (k) {
				return val(k) === normalVals[k];
			}) && val('problem_type') === '' && val('follow_type') === '';
		}
		function anyRequiredAnswered() {
			return fields.some(function (el) {
				return el.hasAttribute('data-required') && visible(el) && readRaw(el) !== '';
			});
		}

		/* ---- conditional fields + the follow-up rule ---- */
		function applyRules() {
			fields.forEach(function (el) {
				if (!el.hasAttribute('data-showif')) return;
				var show = visible(el);
				if (!show && !el.hidden) {
					/* a field that disappears forgets its answer */
					qsa('input[type=radio]', el).forEach(function (r) {
						r.checked = false;
					});
					qsa('textarea', el).forEach(function (t) {
						t.value = '';
					});
				}
				el.hidden = !show;
			});
			/* "needs follow-up" forces "follow-up: yes" */
			var needs = val('patient_status') === 'نیازمند پیگیری';
			var follow = fieldByKey('follow');
			if (follow) {
				qsa('input', follow).forEach(function (r) {
					if (r.value === 'نیازی نیست') {
						r.disabled = locked || needs;
						if (needs && r.checked) r.checked = false;
					}
					if (needs && r.value === 'بله') r.checked = true;
				});
			}
		}

		/* ---- summaries ---- */
		function summaryOf(secEl) {
			var key = secEl.getAttribute('data-mns-sec');
			var hint = secEl.getAttribute('data-hint') || '';
			if (key === 'result') {
				if (!secComplete(secEl)) return hint;
				return val('result') + (val('reason') ? ' · ' + val('reason') : '');
			}
			if (key === 'problem') {
				if (!secComplete(secEl)) return hint;
				return val('problem') === 'خیر' ? 'مشکلی نبود' : 'بله · ' + val('problem_type');
			}
			if (key === 'patient') {
				if (!secComplete(secEl)) return hint;
				return val('patient_status') + ' · ' + (val('follow') === 'بله' ? 'پیگیری: ' + val('follow_type') : 'بدون پیگیری');
			}
			if (key === 'svc') {
				var num = qs('[data-type="number"]', secEl);
				var v = num ? readRaw(num) : '';
				return v ? toFaDigits(v) + ' ' + (num.getAttribute('data-unit') || '') : hint;
			}
			if (key === 'notes') {
				var t = val('notes');
				var parts = [];
				if (t) parts.push(t.length > 36 ? t.slice(0, 36) + '…' : t);
				if (files.length) parts.push(toFaDigits(files.length) + ' عکس');
				return parts.length ? parts.join(' · ') : hint;
			}
			return hint;
		}
		function hasFlag(secEl) {
			var key = secEl.getAttribute('data-mns-sec');
			if (key === 'result') return !!val('result') && val('result') !== 'کامل انجام شد';
			if (key === 'problem') return val('problem') === 'بله';
			if (key === 'patient') return val('patient_status') === 'نیازمند پیگیری' || val('follow') === 'بله';
			return false;
		}

		function render() {
			applyRules();
			var done = 0;
			var total = 0;
			var segIdx = 0;
			secs.forEach(function (secEl) {
				var key = secEl.getAttribute('data-mns-sec');
				var req = secEl.hasAttribute('data-required');
				var ok = secComplete(secEl);
				var isOpen = !!st.open[key];
				secEl.classList.toggle('is-done', ok);
				secEl.classList.toggle('is-open', isOpen);
				secEl.classList.toggle('has-flag', ok && hasFlag(secEl));
				var head = qs('[data-mns-sec-toggle]', secEl);
				head.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
				setCollapse(qs('.mns-collapse', secEl), isOpen);
				var sum = qs('[data-mns-sec-sum]', secEl);
				if (sum) sum.textContent = summaryOf(secEl);
				if (req) {
					total++;
					if (ok) done++;
					if (segs[segIdx]) segs[segIdx].classList.toggle('is-done', ok);
					segIdx++;
				}
			});
			var left = total - done;
			if (progress) {
				progress.classList.toggle('is-complete', left === 0);
				progress.textContent = left === 0 ? 'همه‌ی بخش‌های الزامی کامل است' : toFaDigits(left) + ' بخش الزامی مانده';
			}
			var normal = isNormal();
			if (!normal) st.normalGone = false;
			setCollapse(quickEl, !locked && !anyRequiredAnswered() && !st.quickGone);
			setCollapse(normalRow, !locked && normal && !st.normalGone);
			if (urgentLabel) urgentLabel.textContent = st.urgent ? 'پیام ثبت شد' : 'پیام به پشتیبانی';
			if (urgentBtn) urgentBtn.classList.toggle('is-set', st.urgent);
			if (urgentSet) urgentSet.textContent = st.urgent ? 'برداشتن پیام' : 'ثبت پیام';
		}

		/* no draft saving: the form is submitted once; leaving with changes asks first */
		var dirty = false;
		function scheduleSave() {
			if (locked) return;
			dirty = true;
		}
		window.addEventListener('beforeunload', function (e) {
			if (dirty && !locked) {
				e.preventDefault();
				e.returnValue = '';
			}
		});
		function changed() {
			render();
			scheduleSave();
		}

		/* ---- field events ---- */
		function setValue(k, v) {
			var el = fieldByKey(k);
			if (!el) return;
			var type = el.getAttribute('data-type');
			if (type === 'chips') {
				qsa('input', el).forEach(function (r) {
					r.checked = r.value === v;
				});
			} else if (type === 'text') {
				qs('textarea', el).value = v;
			} else if (type === 'number') {
				qs('input', el).value = v ? toFaDigits(v) : '';
			}
		}
		fields.forEach(function (el) {
			var type = el.getAttribute('data-type');
			if (type === 'chips') {
				qsa('input', el).forEach(function (r) {
					r.addEventListener('change', changed);
				});
			} else if (type === 'text') {
				qs('textarea', el).addEventListener('input', changed);
			} else if (type === 'number') {
				var input = qs('input', el);
				input.addEventListener('input', function () {
					var fa = toFaDigits(latin(input.value).replace(/[^0-9]/g, ''));
					if (fa !== input.value) input.value = fa;
					var msg = qs('[data-mns-rp-msg]', el);
					el.classList.toggle('is-bad', numberBad(el));
					if (msg) msg.textContent = numberBad(el) ? 'این عدد ممکن نیست؛ دوباره بررسی کنید.' : '';
					changed();
				});
			}
		});

		/* ---- sections ---- */
		function flash(el) {
			el.classList.add('is-flash');
			window.setTimeout(function () {
				el.classList.remove('is-flash');
			}, 1600);
		}
		function scrollToEl(el, block) {
			window.setTimeout(function () {
				if (el && el.scrollIntoView) el.scrollIntoView({ block: block || 'start', behavior: 'smooth' });
			}, 460);
		}
		secs.forEach(function (secEl) {
			qs('[data-mns-sec-toggle]', secEl).addEventListener('click', function () {
				var key = secEl.getAttribute('data-mns-sec');
				st.open[key] = !st.open[key];
				render();
				if (st.open[key]) scrollToEl(secEl, 'start');
			});
		});

		/* ---- the usual visit in one tap ---- */
		var normalBtn = qs('[data-mns-rp-normal]', root);
		var problemBtn = qs('[data-mns-rp-problem]', root);
		var changeBtn = qs('[data-mns-rp-change]', root);
		if (normalBtn) {
			normalBtn.addEventListener('click', function () {
				Object.keys(normalVals).forEach(function (k) {
					setValue(k, normalVals[k]);
				});
				st.normalGone = false;
				changed();
				if (finish) scrollToEl(finish, 'center');
			});
		}
		if (problemBtn) {
			problemBtn.addEventListener('click', function () {
				st.quickGone = true;
				st.open.result = true;
				st.open.problem = true;
				render();
				scrollToEl(secs[0], 'start');
			});
		}
		if (changeBtn) {
			changeBtn.addEventListener('click', function () {
				st.normalGone = true;
				st.open.result = true;
				render();
				scrollToEl(secs[0], 'start');
			});
		}

		/* ---- urgent notice ---- */
		if (urgentBtn) {
			urgentBtn.addEventListener('click', function () {
				var open = !(urgentPanel && urgentPanel.classList.contains('is-open'));
				setCollapse(urgentPanel, open);
				urgentBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
				if (open) scrollToEl(urgentPanel, 'center');
			});
		}
		if (urgentSet) {
			urgentSet.addEventListener('click', function () {
				if (st.urgent) {
					st.urgent = false;
					if (urgentText) urgentText.value = '';
					changed();
					return;
				}
				if (!urgentText || urgentText.value.trim() === '') {
					if (urgentReason) urgentReason.textContent = 'لطفاً پیام را بنویسید.';
					if (urgentText) {
						flash(urgentText.parentNode);
						urgentText.focus();
					}
					return;
				}
				if (urgentReason) urgentReason.textContent = '';
				st.urgent = true;
				setCollapse(urgentPanel, false);
				if (urgentBtn) urgentBtn.setAttribute('aria-expanded', 'false');
				changed();
			});
		}
		if (urgentText) {
			urgentText.addEventListener('input', function () {
				if (urgentReason) urgentReason.textContent = '';
				scheduleSave();
			});
		}

		/* ---- photos (static preview: only names + thumbnails; the upload is backend work) ---- */
		var consent = qs('[data-mns-rp-consent]', root);
		var pick = qs('[data-mns-rp-pick]', root);
		var fileInput = qs('[data-mns-rp-file]', root);
		var thumbs = qs('[data-mns-rp-thumbs]', root);
		function drawThumbs() {
			if (!thumbs) return;
			thumbs.innerHTML = '';
			files.forEach(function (f, i) {
				var li = document.createElement('li');
				var img = document.createElement('img');
				img.alt = '';
				try {
					img.src = URL.createObjectURL(f);
				} catch (e) {
					img.removeAttribute('src');
				}
				var rm = document.createElement('button');
				rm.type = 'button';
				rm.className = 'mns-nrp__thumb-rm';
				rm.setAttribute('aria-label', 'حذف عکس');
				rm.innerHTML = (qs('[data-mns-rp-trash]', root) || {}).innerHTML || '×';
				rm.addEventListener('click', function () {
					files.splice(i, 1);
					drawThumbs();
					render();
				});
				li.appendChild(img);
				li.appendChild(rm);
				thumbs.appendChild(li);
			});
			if (pick) pick.classList.toggle('is-full', files.length >= 10);
		}
		if (consent && fileInput) {
			consent.addEventListener('change', function () {
				fileInput.disabled = !consent.checked || files.length >= 10;
				if (pick) pick.classList.toggle('is-off', !consent.checked);
			});
			fileInput.addEventListener('change', function () {
				Array.prototype.slice.call(fileInput.files || []).forEach(function (f) {
					if (files.length < 10) files.push(f);
				});
				fileInput.value = '';
				drawThumbs();
				render();
			});
		}

		/* ---- review + final submit ---- */
		var formView = qs('[data-mns-rp-formview]', root);
		var reviewView = qs('[data-mns-rp-reviewview]', root);
		var reviewBtn = qs('[data-mns-rp-review]', root);
		var finalBtn = qs('[data-mns-rp-final]', root);
		var editBtn = qs('[data-mns-rp-edit]', root);
		var confirmEl = qs('#mns-rp-confirm', root);

		function buildReview() {
			var host = qs('[data-mns-rp-summary]', root);
			host.innerHTML = '';
			function block(title) {
				var b = document.createElement('div');
				b.className = 'mns-ncl__rv-block';
				var h = document.createElement('p');
				h.className = 'mns-ncl__rv-h';
				h.textContent = title;
				if (title) b.appendChild(h);
				var ul = document.createElement('ul');
				ul.className = 'mns-ncl__sum';
				b.appendChild(ul);
				host.appendChild(b);
				return ul;
			}
			function line(ul, label, value, vis, cls) {
				var li = document.createElement('li');
				if (cls) li.className = cls;
				var a = document.createElement('span');
				a.appendChild(document.createTextNode(label));
				if (vis) {
					var tag = document.createElement('small');
					tag.className = 'mns-nrp__vis ' + (vis === 'mgmt' ? 'is-mgmt' : 'is-pt');
					tag.textContent = vis === 'mgmt' ? 'فقط مدیریت' : 'بیمار می‌بیند';
					a.appendChild(tag);
				}
				var b = document.createElement('span');
				b.textContent = value;
				li.appendChild(a);
				li.appendChild(b);
				ul.appendChild(li);
			}
			secs.forEach(function (secEl) {
				var title = qs('.mns-ncl__st-title', secEl).firstChild.textContent;
				var items = qsa('[data-mns-rp-field]', secEl).filter(function (el) {
					return visible(el) && readRaw(el) !== '';
				});
				if (!items.length) return;
				/* a section with one answer named like the section needs no second heading */
				var ul = block(items.length === 1 && items[0].getAttribute('data-label') === title ? '' : title);
				items.forEach(function (el) {
					var v = readRaw(el);
					var shown = el.getAttribute('data-type') === 'number' ? toFaDigits(v) + ' ' + (el.getAttribute('data-unit') || '') : v;
					line(ul, el.getAttribute('data-label').replace(/\s*\(اختیاری\)$/, ''), shown, el.getAttribute('data-vis'), '');
				});
			});
			if (files.length) {
				var pu = block('عکس‌ها');
				line(pu, 'تعداد عکس', toFaDigits(files.length), 'mgmt', '');
			}
			if (st.urgent) {
				var uu = block('پیام برای پشتیبانی');
				line(uu, 'متن پیام', urgentText ? urgentText.value.trim() : '', 'mgmt', 'is-warn');
			}
			var partial = val('result') && val('result') !== 'کامل انجام شد';
			var br = qs('[data-mns-rp-banner-review]', root);
			var bu = qs('[data-mns-rp-banner-urgent]', root);
			if (br) br.hidden = !partial;
			if (bu) bu.hidden = !st.urgent;
		}
		function showView(review) {
			setCollapse(formView, !review);
			setCollapse(reviewView, review);
			if (review) buildReview();
			if (confirmEl) setCollapse(confirmEl, false);
			window.scrollTo({ top: 0, behavior: 'smooth' });
		}
		if (reviewBtn) reviewBtn.addEventListener('click', function () {
			/* a required section is still open: show exactly where */
			var firstSec = secs.filter(function (s) {
				return s.hasAttribute('data-required') && !secComplete(s);
			})[0];
			if (firstSec) {
				var miss = missingOf(firstSec);
				st.open[firstSec.getAttribute('data-mns-sec')] = true;
				render();
				if (miss[0]) {
					flash(miss[0]);
					scrollToEl(miss[0], 'center');
				} else {
					scrollToEl(firstSec, 'start');
				}
				return;
			}
			showView(true);
		});
		if (editBtn) editBtn.addEventListener('click', function () {
			showView(false);
		});
		if (finalBtn) finalBtn.addEventListener('click', function () {
			setCollapse(confirmEl, true);
			scrollToEl(confirmEl, 'center');
		});
		if (confirmEl) {
			var ok = qs('[data-mns-confirm-ok]', confirmEl);
			var cancel = qs('[data-mns-confirm-cancel]', confirmEl);
			var err = qs('[data-mns-confirm-error]', confirmEl);
			if (cancel) {
				cancel.addEventListener('click', function () {
					setCollapse(confirmEl, false);
				});
			}
			if (ok) {
				ok.addEventListener('click', function () {
					if (ok.classList.contains('is-loading')) return;
					if (err) err.textContent = '';
					if (navigator.onLine === false) {
						if (err) err.textContent = 'ثبت نشد، دوباره تلاش کنید.';
						return;
					}
					ok.classList.add('is-loading');
					ok.disabled = true;
					/* TODO(backend): one-time key; the server validates, locks, sends the urgent SMS, flags partial visits for review. */
					window.setTimeout(function () {
						try {
							window.localStorage.removeItem(storeKey);
						} catch (e) {
							/* ignore */
						}
						dirty = false;
						window.location.href = ok.getAttribute('data-mns-go') || window.location.href;
					}, 900);
				});
			}
		}

		/* reached with answers: the first unfinished required section is open */
		if (!locked && anyRequiredAnswered()) {
			for (var i = 0; i < secs.length; i++) {
				if (secs[i].hasAttribute('data-required') && !secComplete(secs[i])) {
					st.open[secs[i].getAttribute('data-mns-sec')] = true;
					break;
				}
			}
		}
		render();
	}

	/* Nurse medication step (P-33/34): one form. The path (prescription / consult), the consult result (recorded at once,
	   then locked), drug cards with their own photo, review and final submit. Nothing is saved in between. */
	/* Nurse medication step (P-33/34): one form. The path (prescription / consult), the consult result (recorded at once,
	   then locked), drug cards with their own photo, review and final submit. Nothing is saved in between. */
	function initNurseDrug() {
		var root = qs('[data-mns-ndr]');
		if (!root || !qs('[data-mns-nd-form]', root)) return;
		var cfg = {};
		try {
			cfg = JSON.parse(root.getAttribute('data-config') || '{}') || {};
		} catch (e) {
			cfg = {};
		}
		var phase = root.getAttribute('data-phase') || 'draft';
		var locked = phase === 'submitted';
		var routes = cfg.routes || [];
		var st = { path: cfg.path || '', consult: { result: '', time: '', note: '', attempts: [] }, busy: false };
		var cs = cfg.consult || {};
		st.consult.result = cs.result || '';
		st.consult.time = cs.time || '';
		st.consult.note = cs.note || '';
		st.consult.attempts = (cs.attempts || []).slice();
		var trashIcon = (qs('[data-mns-nd-trash]', root) || {}).innerHTML || '×';
		var camIcon = (qs('[data-mns-nd-cam]', root) || {}).innerHTML || '';
		var MAX_DRUGS = 20;

		var pathField = qs('[data-mns-nd-field="path"]', root);
		var rxBlock = qs('[data-mns-nd-rx]', root);
		var consultBlock = qs('[data-mns-nd-consult]', root);
		var consultForm = qs('[data-mns-nd-consult-form]', root);
		var finalEl = qs('[data-mns-nd-final]', root);
		var finalRows = qs('[data-mns-nd-final-rows]', root);
		var denyEl = qs('[data-mns-nd-deny]', root);
		var attemptsEl = qs('[data-mns-nd-attempts]', root);
		var attemptsList = qs('[data-mns-nd-attempts-list]', root);
		var registerBtn = qs('[data-mns-nd-register]', root);
		var cnote = qs('[data-mns-nd-cnote]', root);
		var doctor = qs('[data-mns-nd-doctor]', root);
		var banner = qs('[data-mns-nd-banner]', root);
		var gate = qs('[data-mns-nd-gate]', root);
		var listWrap = qs('[data-mns-nd-listwrap]', root);
		var listEl = qs('[data-mns-nd-list]', root);
		var emptyEl = qs('[data-mns-nd-empty]', root);
		var addBtn = qs('[data-mns-nd-add]', root);
		var progress = qs('[data-mns-nd-progress]', root);
		var secPath = qs('[data-mns-sec="path"]', root);
		var secDrugs = qs('[data-mns-sec="drugs"]', root);

		function setCollapse(el, open) {
			if (!el) return;
			el.classList.toggle('is-open', open);
			if ('inert' in el) el.inert = !open;
		}
		function esc(s) {
			var d = document.createElement('div');
			d.textContent = String(s == null ? '' : s);
			return d.innerHTML.replace(/"/g, '&quot;');
		}
		function nowFa() {
			var d = new Date();
			return toFaDigits((d.getHours() < 10 ? '0' : '') + d.getHours() + ':' + (d.getMinutes() < 10 ? '0' : '') + d.getMinutes());
		}
		function flash(el) {
			if (!el) return;
			el.classList.add('is-flash');
			window.setTimeout(function () {
				el.classList.remove('is-flash');
			}, 1600);
		}
		function scrollToEl(el, block) {
			window.setTimeout(function () {
				if (el && el.scrollIntoView) el.scrollIntoView({ block: block || 'start', behavior: 'smooth' });
			}, 120);
		}

		/* nothing is saved in between: leaving with changes asks first */
		var dirty = false;
		window.addEventListener('beforeunload', function (e) {
			if (dirty && !locked) {
				e.preventDefault();
				e.returnValue = '';
			}
		});
		function changed() {
			if (locked) return;
			dirty = true;
			render();
		}

		/* ---- photos: a picker + tiles with a trash button (the real upload is backend work) ---- */
		function makePhotos(wrap, max, initial, onChange) {
			var items = (initial || []).map(function (n) {
				return { name: n };
			});
			var thumbs = qs('[data-mns-nd-thumbs]', wrap);
			var pick = qs('[data-mns-nd-pick]', wrap);
			var input = qs('[data-mns-nd-file]', wrap);
			function draw() {
				thumbs.innerHTML = '';
				items.forEach(function (it, i) {
					var li = document.createElement('li');
					if (it.file) {
						var img = document.createElement('img');
						img.alt = '';
						try {
							img.src = URL.createObjectURL(it.file);
						} catch (e) {
							img.removeAttribute('src');
						}
						li.appendChild(img);
					} else {
						var ph = document.createElement('span');
						ph.className = 'mns-ndr__ph';
						ph.innerHTML = camIcon;
						var nm = document.createElement('small');
						nm.textContent = it.name;
						ph.appendChild(nm);
						li.appendChild(ph);
					}
					if (!locked) {
						var rm = document.createElement('button');
						rm.type = 'button';
						rm.className = 'mns-nrp__thumb-rm';
						rm.setAttribute('aria-label', 'حذف عکس');
						rm.innerHTML = trashIcon;
						rm.addEventListener('click', function () {
							items.splice(i, 1);
							draw();
							onChange();
						});
						li.appendChild(rm);
					}
					thumbs.appendChild(li);
				});
				if (pick) pick.classList.toggle('is-full', items.length >= max);
				if (input) input.disabled = items.length >= max;
			}
			if (input) {
				input.addEventListener('change', function () {
					Array.prototype.slice.call(input.files || []).forEach(function (f) {
						if (items.length < max) items.push({ file: f, name: f.name });
					});
					input.value = '';
					draw();
					onChange();
				});
			}
			draw();
			return {
				count: function () {
					return items.length;
				}
			};
		}

		/* ---- consult ---- */
		function consultFinal() {
			return st.consult.result === 'ok' || st.consult.result === 'denied';
		}
		function autoRow(a, b, cls) {
			var p = document.createElement('p');
			p.className = 'mns-nrp__auto-row' + (cls ? ' ' + cls : '');
			var x = document.createElement('span');
			var y = document.createElement('b');
			x.textContent = a;
			y.textContent = b;
			p.appendChild(x);
			p.appendChild(y);
			return p;
		}
		if (registerBtn) {
			registerBtn.addEventListener('click', function () {
				if (st.busy) return;
				var reason = qs('[data-mns-nd-consult-reason]', root);
				var chosen = qs('input[name="consult_result"]:checked', consultForm);
				reason.textContent = '';
				if (!chosen) {
					reason.textContent = 'نتیجه‌ی مشاوره را انتخاب کنید.';
					flash(qs('[data-mns-nd-field="consult_result"]', root));
					return;
				}
				if (navigator.onLine === false) {
					reason.textContent = 'ثبت نشد، اتصال برقرار نیست.';
					return;
				}
				st.busy = true;
				registerBtn.classList.add('is-loading');
				registerBtn.disabled = true;
				/* TODO(backend): a separate immediate, uneditable action; server time is stored; "not approved" flags the order and notifies admins in one transaction. */
				window.setTimeout(function () {
					st.busy = false;
					registerBtn.classList.remove('is-loading');
					registerBtn.disabled = false;
					var t = nowFa();
					if (chosen.value === 'none') {
						st.consult.attempts.push(t);
						chosen.checked = false;
					} else {
						st.consult.result = chosen.value;
						st.consult.time = t;
						st.consult.note = cnote ? cnote.value.trim() : '';
					}
					render();
				}, 800);
			});
		}

		/* ---- drug cards ---- */
		var cards = [];
		var seq = 0;
		function chipsHtml(name, opts) {
			return opts
				.map(function (o) {
					return '<label class="mns-ncl__chip"><input type="radio" name="' + name + '" value="' + esc(o) + '"' + (locked ? ' disabled' : '') + '><span>' + esc(o) + '</span></label>';
				})
				.join('');
		}
		function addCard(d) {
			if (cards.length >= MAX_DRUGS) return null;
			d = d || {};
			seq++;
			var n = seq;
			var el = document.createElement('div');
			el.className = 'mns-ndr__card';
			el.innerHTML =
				'<div class="mns-ndr__card-head"><b data-mns-nd-card-title></b>' +
				(locked ? '' : '<button type="button" class="mns-ncl__rm" data-mns-nd-rm aria-label="حذف دارو">' + trashIcon + '</button>') +
				'</div>' +
				'<div class="mns-ndr__card-grid">' +
				'<label class="mns-ndr__txt"><span>نام دارو</span><input class="arp-field-block__control" type="text" autocomplete="off" data-f="name"' + (locked ? ' disabled' : '') + '></label>' +
				'<label class="mns-ndr__txt"><span>دوز یا مقدار</span><input class="arp-field-block__control" type="text" autocomplete="off" data-f="dose"' + (locked ? ' disabled' : '') + '></label>' +
				'<fieldset class="mns-ncl__field mns-ndr__f-route"><legend class="mns-ncl__label">راه مصرف</legend><div class="mns-ncl__chips">' + chipsHtml('route-' + n, routes) + '</div></fieldset>' +
				'<fieldset class="mns-ncl__field mns-ndr__f-needs"><legend class="mns-ncl__label">نسخه یا تأیید پزشک لازم است؟</legend><div class="mns-ncl__chips">' + chipsHtml('needs-' + n, ['خیر', 'بله']) + '</div>' +
				'<p class="mns-ncl__lead" data-mns-nd-needs-hint hidden>تأیید پزشک را در بخش «تأیید پزشک» همین صفحه و پیش از دادن دارو ثبت کنید.</p></fieldset>' +
				'<fieldset class="mns-ncl__field mns-ndr__f-status"><legend class="mns-ncl__label">وضعیت</legend><div class="mns-ncl__chips">' + chipsHtml('status-' + n, ['تجویز شد', 'تجویز نشد']) + '</div>' +
				'<p class="mns-ndr__forced" data-mns-nd-forced hidden>چون مشاوره تأیید نشد، وضعیت خودکار «تجویز نشد» است.</p></fieldset>' +
				'<div class="mns-ndr__f-photos"><p class="mns-ncl__label">عکس دارو <small class="mns-nrp__opt">الزامی؛ برچسب و نام دارو خوانا باشد</small></p>' +
				'<div class="mns-ndr__photos" data-max="3">' +
				(locked ? '' : '<label class="mns-nrp__pick" data-mns-nd-pick><input type="file" accept="image/*" multiple data-mns-nd-file><span><span aria-hidden="true">' + camIcon + '</span>عکس دارو را بگیرید یا انتخاب کنید</span></label>') +
				'<ul class="mns-nrp__thumbs" data-mns-nd-thumbs></ul></div></div>' +
				'<label class="mns-ndr__txt mns-ndr__f-note"><span>توضیح (اختیاری)</span><input class="arp-field-block__control" type="text" autocomplete="off" data-f="note"' + (locked ? ' disabled' : '') + '></label>' +
				'</div>' +
				'<p class="mns-ncl__reason" data-mns-nd-card-reason role="alert"></p>';
			qs('[data-f="name"]', el).value = d.name || '';
			qs('[data-f="dose"]', el).value = d.dose || '';
			qs('[data-f="note"]', el).value = d.note || '';
			qsa('input[name="route-' + n + '"]', el).forEach(function (r) {
				r.checked = r.value === d.route;
			});
			qsa('input[name="needs-' + n + '"]', el).forEach(function (r) {
				r.checked = (d.needs === 'yes' && r.value === 'بله') || (d.needs === 'no' && r.value === 'خیر');
			});
			qsa('input[name="status-' + n + '"]', el).forEach(function (r) {
				r.checked = r.value === d.status;
			});
			var card = { el: el, photos: null };
			card.photos = makePhotos(qs('.mns-ndr__photos', el), 3, d.photos || [], changed);
			var rm = qs('[data-mns-nd-rm]', el);
			if (rm) {
				rm.addEventListener('click', function () {
					cards.splice(cards.indexOf(card), 1);
					el.parentNode.removeChild(el);
					changed();
				});
			}
			el.addEventListener('input', changed);
			el.addEventListener('change', changed);
			cards.push(card);
			listEl.appendChild(el);
			return card;
		}
		function readCard(card) {
			var el = card.el;
			var route = qs('input[name^="route-"]:checked', el);
			var status = qs('input[name^="status-"]:checked', el);
			var needs = qs('input[name^="needs-"]:checked', el);
			return {
				needs: needs ? (needs.value === 'بله' ? 'yes' : 'no') : '',
				name: qs('[data-f="name"]', el).value.trim(),
				dose: qs('[data-f="dose"]', el).value.trim(),
				note: qs('[data-f="note"]', el).value.trim(),
				route: route ? route.value : '',
				status: status ? status.value : '',
				photos: card.photos.count()
			};
		}
		function missingCard(card) {
			var d = readCard(card);
			var m = [];
			if (!d.name) m.push('نام دارو');
			if (!d.dose) m.push('دوز');
			if (!d.route) m.push('راه مصرف');
			if (!d.needs) m.push('نیاز به نسخه');
			if (!d.status) m.push('وضعیت');
			if (!d.photos) m.push('عکس دارو');
			return m;
		}
		if (addBtn) {
			addBtn.addEventListener('click', function () {
				var c = addCard({});
				changed();
				if (c) scrollToEl(c.el, 'center');
			});
		}

		/* ---- path ---- */
		qsa('input', pathField).forEach(function (r) {
			r.addEventListener('change', function () {
				st.path = r.value;
				changed();
			});
		});
		if (doctor) {
			doctor.value = cfg.rx_doctor || '';
			doctor.addEventListener('input', changed);
		}
		var rxPhotos = makePhotos(qs('[data-mns-nd-rxphotos]', root), 5, cfg.rx_photos || [], changed);

		/* ---- derived state ---- */
		function needNames() {
			return cards
				.map(function (c, i) {
					var r = readCard(c);
					return r.needs === 'yes' ? r.name || 'دارو ' + toFaDigits(i + 1) : '';
				})
				.filter(Boolean);
		}
		function anyNeeds() {
			return needNames().length > 0;
		}
		function pathComplete() {
			if (!anyNeeds()) return true;
			if (st.path === 'rx') return rxPhotos.count() > 0;
			if (st.path === 'consult') return consultFinal();
			return false;
		}
		function drugsComplete() {
			return cards.length > 0 && cards.every(function (c) {
				return missingCard(c).length === 0;
			});
		}
		function render() {
			var final = consultFinal();
			var denied = st.consult.result === 'denied';
			var needs = anyNeeds();
			if (secPath) secPath.hidden = !needs;
			var listText = qs('[data-mns-nd-needs-list]', root);
			if (listText) listText.textContent = needs ? 'داروهای نیازمند نسخه یا تأیید: ' + needNames().join('، ') : '';
			qsa('input', pathField).forEach(function (r) {
				r.checked = r.value === st.path;
				r.disabled = locked || final;
			});
			if (rxBlock) rxBlock.hidden = st.path !== 'rx';
			if (consultBlock) consultBlock.hidden = st.path !== 'consult';
			if (consultForm) consultForm.hidden = final || locked;
			if (finalEl) finalEl.hidden = !final;
			if (denyEl) denyEl.hidden = !denied;
			var callBtn = qs('.mns-ndr__call', root);
			if (callBtn) callBtn.hidden = final;
			if (banner) banner.hidden = !(denied && needs);
			if (attemptsEl) {
				attemptsEl.hidden = !st.consult.attempts.length || final;
				if (attemptsList) {
					attemptsList.innerHTML = '';
					st.consult.attempts.forEach(function (t, i) {
						attemptsList.appendChild(autoRow('تلاش ' + toFaDigits(i + 1), 'بدون پاسخ · ' + t));
					});
				}
			}
			if (finalRows) {
				finalRows.innerHTML = '';
				if (final) {
					finalRows.appendChild(autoRow('نتیجه‌ی مشاوره', denied ? 'تأیید نشد' : 'تأیید شد', denied ? 'is-bad' : 'is-ok'));
					finalRows.appendChild(autoRow('زمان ثبت', 'امروز ' + st.consult.time));
					if (st.consult.note) finalRows.appendChild(autoRow('توضیح پزشک', st.consult.note));
				}
			}
			cards.forEach(function (c, i) {
				qs('[data-mns-nd-card-title]', c.el).textContent = 'دارو ' + toFaDigits(i + 1);
				var statusRadios = qsa('input[name^="status-"]', c.el);
				var forced = qs('[data-mns-nd-forced]', c.el);
				var cardNeeds = readCard(c).needs === 'yes';
				var hint = qs('[data-mns-nd-needs-hint]', c.el);
				if (hint) hint.hidden = !(cardNeeds && !pathComplete());
				if (denied && cardNeeds) {
					statusRadios.forEach(function (r) {
						r.checked = r.value === 'تجویز نشد';
						r.disabled = true;
					});
				} else {
					statusRadios.forEach(function (r) {
						r.disabled = locked;
					});
				}
				if (forced) forced.hidden = !(denied && cardNeeds);
			});
			if (emptyEl) emptyEl.hidden = cards.length > 0;
			if (addBtn) addBtn.hidden = cards.length >= MAX_DRUGS;
			var pOk = pathComplete();
			var dOk = drugsComplete();
			if (secPath) secPath.classList.toggle('is-done', pOk && needs);
			if (secDrugs) secDrugs.classList.toggle('is-done', dOk);
			var left = (pOk ? 0 : 1) + (dOk ? 0 : 1);
			if (progress) {
				progress.classList.toggle('is-complete', left === 0);
				progress.textContent = left === 0 ? 'همه‌ی بخش‌ها کامل است' : toFaDigits(left) + ' بخش مانده';
			}
		}

		/* ---- start state ---- */
		(cfg.drugs || []).forEach(function (d) {
			addCard(d);
		});
		if (!cards.length && !locked) addCard({});
		render();

		/* ---- review + final submit ---- */
		var formView = qs('[data-mns-nd-formview]', root);
		var reviewView = qs('[data-mns-nd-reviewview]', root);
		var reviewBtn = qs('[data-mns-nd-review]', root);
		var finalBtn = qs('[data-mns-nd-final]', root);
		var editBtn = qs('[data-mns-nd-edit]', root);
		var confirmEl = qs('#mns-nd-confirm', root);

		function buildReview() {
			var host = qs('[data-mns-nd-summary]', root);
			host.innerHTML = '';
			function block(title) {
				var b = document.createElement('div');
				b.className = 'mns-ncl__rv-block';
				var h = document.createElement('p');
				h.className = 'mns-ncl__rv-h';
				h.textContent = title;
				var ul = document.createElement('ul');
				ul.className = 'mns-ncl__sum';
				b.appendChild(h);
				b.appendChild(ul);
				host.appendChild(b);
				return ul;
			}
			function line(ul, a, b) {
				var li = document.createElement('li');
				var x = document.createElement('span');
				var y = document.createElement('span');
				x.textContent = a;
				y.textContent = b;
				li.appendChild(x);
				li.appendChild(y);
				ul.appendChild(li);
			}
			cards.forEach(function (c, i) {
				var d = readCard(c);
				var u = block('دارو ' + toFaDigits(i + 1));
				line(u, 'نام و دوز', d.name + ' · ' + d.dose);
				line(u, 'راه مصرف', d.route);
				line(u, 'نسخه یا تأیید پزشک', d.needs === 'yes' ? 'لازم است' : 'لازم نیست');
				line(u, 'وضعیت', d.status);
				line(u, 'عکس دارو', toFaDigits(d.photos) + ' عکس');
				if (d.note) line(u, 'توضیح', d.note);
			});
			if (anyNeeds()) {
				var u1 = block('تأیید پزشک');
				if (st.path === 'rx') {
					line(u1, 'مسیر', 'نسخه دارد');
					line(u1, 'عکس نسخه', toFaDigits(rxPhotos.count()) + ' عکس');
					if (doctor && doctor.value.trim()) line(u1, 'نام پزشک', doctor.value.trim());
				} else {
					line(u1, 'مسیر', 'نسخه ندارد (مشاوره‌ی پزشک)');
					line(u1, 'نتیجه‌ی مشاوره', st.consult.result === 'denied' ? 'تأیید نشد' : 'تأیید شد');
					line(u1, 'زمان ثبت', 'امروز ' + st.consult.time);
					if (st.consult.note) line(u1, 'توضیح پزشک', st.consult.note);
				}
			}
			var br = qs('[data-mns-nd-banner-review]', root);
			if (br) br.hidden = !(st.consult.result === 'denied' && anyNeeds());
		}
		function showView(review) {
			setCollapse(formView, !review);
			setCollapse(reviewView, review);
			if (review) buildReview();
			if (confirmEl) setCollapse(confirmEl, false);
			window.scrollTo({ top: 0, behavior: 'smooth' });
		}
		if (reviewBtn) {
			reviewBtn.addEventListener('click', function () {
				/* something is still open: show exactly where */
				var pr = qs('[data-mns-nd-reason="path"]', root);
				var dr = qs('[data-mns-nd-reason="drugs"]', root);
				pr.textContent = '';
				dr.textContent = '';
				qsa('[data-mns-nd-card-reason]', root).forEach(function (p) {
					p.textContent = '';
				});
				if (!cards.length) {
					dr.textContent = 'حداقل یک دارو اضافه کنید.';
					scrollToEl(secDrugs, 'start');
					return;
				}
				for (var i = 0; i < cards.length; i++) {
					var m = missingCard(cards[i]);
					if (m.length) {
						qs('[data-mns-nd-card-reason]', cards[i].el).textContent = 'هنوز مانده: ' + m.join('، ');
						flash(cards[i].el);
						scrollToEl(cards[i].el, 'center');
						return;
					}
				}
				if (!pathComplete()) {
					pr.textContent = !st.path
						? 'مسیر تأیید را انتخاب کنید: نسخه یا مشاوره‌ی پزشک.'
						: st.path === 'rx'
						? 'حداقل یک عکس نسخه لازم است.'
						: 'نتیجه‌ی مشاوره («تأیید شد» یا «تأیید نشد») هنوز ثبت نشده است. «پاسخ نداد» کافی نیست.';
					flash(pathField);
					scrollToEl(secPath, 'start');
					return;
				}
				showView(true);
			});
		}
		if (editBtn) editBtn.addEventListener('click', function () {
			showView(false);
		});
		if (finalBtn) finalBtn.addEventListener('click', function () {
			setCollapse(confirmEl, true);
			scrollToEl(confirmEl, 'center');
		});
		if (confirmEl) {
			var ok = qs('[data-mns-confirm-ok]', confirmEl);
			var cancel = qs('[data-mns-confirm-cancel]', confirmEl);
			var err = qs('[data-mns-confirm-error]', confirmEl);
			if (cancel) {
				cancel.addEventListener('click', function () {
					setCollapse(confirmEl, false);
				});
			}
			if (ok) {
				ok.addEventListener('click', function () {
					if (ok.classList.contains('is-loading')) return;
					if (err) err.textContent = '';
					if (navigator.onLine === false) {
						if (err) err.textContent = 'ثبت نشد، دوباره تلاش کنید.';
						return;
					}
					ok.classList.add('is-loading');
					ok.disabled = true;
					/* TODO(backend): one-time key; the server validates, uploads the files, locks. */
					window.setTimeout(function () {
						dirty = false;
						window.location.href = ok.getAttribute('data-mns-go') || window.location.href;
					}, 900);
				});
			}
		}
	}

	/* Nurse "schedule and access" (P-06/07): status that follows the accept switch, the nurse's own monthly schedule (day by day, slot by slot)
	   and the working regions across Iran (two searchable dropdowns). */
	function initNurseSchedule() {
		var root = qs('[data-mns-nvl]');
		if (!root) return;
		var cfg = {};
		try {
			cfg = JSON.parse(root.getAttribute('data-config') || '{}') || {};
		} catch (e) {
			cfg = {};
		}
		var xIcon = (qs('[data-mns-nvl-x]', root) || {}).innerHTML || '×';
		var lockIcon = (qs('[data-mns-nvl-lock]', root) || {}).innerHTML || '';
		var iconCheckAllRg = (qs('[data-mns-nvl-check-all]', root) || {}).innerHTML || '';
		var iconClearAllRg = (qs('[data-mns-nvl-clear-all]', root) || {}).innerHTML || '';
		var monthNames = cfg.monthNames || [];

		function setCollapse(el, open) {
			if (!el) return;
			el.classList.toggle('is-open', open);
			if ('inert' in el) el.inert = !open;
		}
		function mk(tag, cls, text) {
			var e = document.createElement(tag);
			if (cls) e.className = cls;
			if (text != null) e.textContent = text;
			return e;
		}
		function flash(el) {
			if (!el) return;
			el.classList.add('is-flash');
			window.setTimeout(function () {
				el.classList.remove('is-flash');
			}, 1600);
		}
		function scrollToEl(el, block) {
			window.setTimeout(function () {
				if (el && el.scrollIntoView) el.scrollIntoView({ block: block || 'start', behavior: 'smooth' });
			}, 120);
		}

		/* ---------------------------------------------------------------- status */
		var accept = qs('[data-mns-accept]', root);
		var statusEl = qs('[data-mns-nvl-status]', root);
		var statusText = qs('[data-mns-nvl-status-text]', root);
		var statusSub = qs('[data-mns-nvl-status-sub]', root);
		function paintStatus() {
			var on = !accept || accept.classList.contains('is-on');
			var s = on ? (cfg.statuses || {})[cfg.case] : { tone: 'warn', text: cfg.pausedText, sub: cfg.pausedSub };
			if (!s || !statusEl) return;
			statusEl.className = 'mns-nvl__status is-' + s.tone;
			statusText.textContent = s.text;
			statusSub.textContent = s.sub;
		}
		if (accept && window.MutationObserver) {
			new MutationObserver(paintStatus).observe(accept, { attributes: true, attributeFilter: ['class'] });
		}
		paintStatus();

		/* nothing is saved while editing: leaving with changes asks first */
		var scDirty = false;
		var rgDirty = false;
		var ugDirty = false;
		window.addEventListener('beforeunload', function (e) {
			if (scDirty || rgDirty || ugDirty) {
				e.preventDefault();
				e.returnValue = '';
			}
		});

		/* ---------------------------------------------------------------- monthly schedule */
		var slots = cfg.slots || [];
		var days = cfg.days || [];
		var byIso = {};
		var idxOf = {};
		var cur = {};
		var saved = {};
		days.forEach(function (d, i) {
			byIso[d.iso] = d;
			idxOf[d.iso] = i;
			cur[d.iso] = d.on.slice();
			saved[d.iso] = d.on.slice();
		});
		var months = [];
		days.forEach(function (d) {
			var k = d.y * 100 + d.m;
			if (months.indexOf(k) === -1) months.push(k);
		});
		var mIdx = 0;
		var selFrom = '';
		var selTo = '';
		var grid = qs('[data-mns-sc-grid]', root);
		var title = qs('[data-mns-sc-title]', root);
		var prevBtn = qs('[data-mns-sc-prev]', root);
		var nextBtn = qs('[data-mns-sc-next]', root);
		var panel = qs('[data-mns-sc-panel]', root);
		var pTitle = qs('[data-mns-sc-ptitle]', root);
		var slotsEl = qs('[data-mns-sc-slots]', root);
		var lockNote = qs('[data-mns-sc-lock]', root);
		var hint = qs('[data-mns-sc-hint]', root);
		var bar = qs('[data-mns-sc-bar]', root);
		var barText = qs('[data-mns-sc-bartext]', root);
		var scError = qs('[data-mns-sc-error]', root);
		var scDone = qs('[data-mns-sc-done]', root);
		var scBusy = false;

		function ordered(list) {
			return slots
				.filter(function (s) {
					return list.indexOf(s.id) > -1;
				})
				.map(function (s) {
					return s.id;
				});
		}
		function same(a, b) {
			return a.length === b.length && a.every(function (x) {
				return b.indexOf(x) > -1;
			});
		}
		function isOn(iso, id) {
			return cur[iso].indexOf(id) > -1;
		}
		function dayLabel(iso) {
			var d = byIso[iso];
			return d ? toFaDigits(d.d) + ' ' + monthNames[d.m - 1] : iso;
		}
		function selDays() {
			if (!selFrom) return [];
			var i = idxOf[selFrom];
			var j = idxOf[selTo || selFrom];
			if (i > j) {
				var t = i;
				i = j;
				j = t;
			}
			return days.slice(i, j + 1).filter(function (d) {
				return !d.past;
			});
		}
		function changedDays() {
			return days.filter(function (d) {
				return !d.past && !same(cur[d.iso], saved[d.iso]);
			});
		}
		function renderCal() {
			var k = months[mIdx];
			var y = Math.floor(k / 100);
			var m = k % 100;
			title.textContent = monthNames[m - 1] + ' ' + toFaDigits(y);
			prevBtn.disabled = mIdx === 0;
			nextBtn.disabled = mIdx === months.length - 1;
			grid.innerHTML = '';
			var sel = {};
			selDays().forEach(function (d) {
				sel[d.iso] = true;
			});
			var monthDays = days.filter(function (d) {
				return d.y === y && d.m === m;
			});
			for (var b = 0; b < monthDays[0].dow; b++) grid.appendChild(mk('span', 'mns-nvl__blank'));
			monthDays.forEach(function (d) {
				var btn = mk('button', 'mns-nvl__cd');
				btn.type = 'button';
				btn.disabled = d.past;
				var on = cur[d.iso];
				btn.classList.toggle('is-past', d.past);
				btn.classList.toggle('is-today', d.today);
				btn.classList.toggle('is-sel', !!sel[d.iso]);
				btn.classList.toggle('is-off', !d.past && on.length === 0);
				btn.classList.toggle('has-order', d.orders.length > 0);
				btn.classList.toggle('is-changed', !d.past && !same(cur[d.iso], saved[d.iso]));
				btn.appendChild(mk('span', 'mns-nvl__cdn', toFaDigits(d.d)));
				var bars = mk('span', 'mns-nvl__bars');
				slots.forEach(function (s) {
					bars.appendChild(mk('i', on.indexOf(s.id) > -1 ? 'is-on' : ''));
				});
				btn.appendChild(bars);
				btn.setAttribute('aria-pressed', sel[d.iso] ? 'true' : 'false');
				btn.setAttribute('aria-label', toFaDigits(d.d) + ' ' + monthNames[d.m - 1] + ' · ' + (on.length ? toFaDigits(on.length) + ' بازه در دسترس' : 'نیستم') + (d.orders.length ? ' · سفارش دارد' : ''));
				btn.addEventListener('click', function () {
					scError.textContent = '';
					scDone.hidden = true;
					/* Single day already selected → click again clears selection. */
					if (selFrom === d.iso && (!selTo || selTo === d.iso)) {
						selFrom = '';
						selTo = '';
					} else if (!selFrom || selTo) {
						selFrom = d.iso;
						selTo = '';
					} else if (d.iso < selFrom) {
						selTo = selFrom;
						selFrom = d.iso;
					} else {
						selTo = d.iso;
					}
					renderAll();
					if (selFrom && !panel.classList.contains('is-open')) scrollToEl(panel, 'nearest');
				});
				grid.appendChild(btn);
			});
		}
		/* slot icons: the sun's place on its path across the sky (sunrise -> noon -> sunset), the moon at night */
		var svgOpen = '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" focusable="false">';
		var skyBase = '<path d="M3 19h18" /><path d="M4 19a8 8 0 0 1 16 0" stroke-dasharray="1.2 2.6" opacity=".55" />';
		var sunAt = function (x, y) {
			return '<circle cx="' + x + '" cy="' + y + '" r="2.6" fill="currentColor" />';
		};
		var slotIcons = {
			'0-4': '<path d="M19 14.6A7.4 7.4 0 1 1 9.4 5a5.9 5.9 0 0 0 9.6 9.6z" fill="currentColor" /><path d="M18 3v2.6M16.7 4.3h2.6M21 8v1.8M20.1 8.9h1.8" />',
			'4-8': skyBase + sunAt(4.6, 15.6),
			'8-12': skyBase + sunAt(8.1, 10.8),
			'12-16': skyBase + sunAt(15.9, 10.8),
			'16-20': skyBase + sunAt(19.4, 15.6),
			'20-24': '<path d="M20 14.2A8 8 0 1 1 9.8 4a6.4 6.4 0 0 0 10.2 10.2z" fill="currentColor" /><path d="M18.5 4v3M17 5.5h3" />'
		};
		function slotIcon(id) {
			return mnsSlotIconHtml(id);
		}
		var iconCheck = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" focusable="false"><path d="M5 12.5l4.5 4.5L19 7.5" /></svg>';
		var iconZzz = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" focusable="false"><path d="M4 3.5h6.5L4 11h6.5" /><path d="M13 11.5h5L13 17.5h5" /><path d="M18.5 18.5h3l-3 3.5h3" /></svg>';
		var iconDash = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" focusable="false"><path d="M6 12h12" /></svg>';
		function renderPanel() {
			var sel = selDays();
			setCollapse(panel, sel.length > 0);
			hint.hidden = sel.length > 0;
			if (!sel.length) return;
			pTitle.textContent = sel.length === 1 ? dayLabel(sel[0].iso) : dayLabel(sel[0].iso) + ' تا ' + dayLabel(sel[sel.length - 1].iso) + ' (' + toFaDigits(sel.length) + ' روز)';
			slotsEl.innerHTML = '';
			var anyLocked = false;
			slots.forEach(function (s) {
				var onCount = sel.filter(function (d) {
					return isOn(d.iso, s.id);
				}).length;
				var state = onCount === sel.length ? 'on' : onCount === 0 ? 'off' : 'mixed';
				var locked = sel.some(function (d) {
					return d.orders.indexOf(s.id) > -1;
				});
				if (locked) anyLocked = true;
				var chip = mk('button', 'mns-nvl__sl' + (locked ? ' is-locked' : ' is-' + state));
				chip.type = 'button';
				chip.disabled = !!locked;
				chip.setAttribute('aria-pressed', locked ? 'true' : state === 'on' ? 'true' : 'false');
				if (locked) chip.setAttribute('aria-disabled', 'true');
				var stText = locked ? 'سفارش دارید' : state === 'on' ? 'در دسترس' : state === 'off' ? 'نیستم' : 'متفاوت';
				chip.setAttribute('aria-label', s.name + '، ' + s.label + '، ' + stText);
				chip.title = locked ? s.name + ' — قابل تغییر نیست' : s.name;
				var top = mk('span', 'mns-nvl__sltop');
				var ic = mk('span', 'mns-nvl__slic');
				ic.setAttribute('aria-hidden', 'true');
				ic.innerHTML = slotIcon(s.id);
				var hrs = mk('small', '', s.label);
				hrs.setAttribute('dir', 'ltr');
				top.appendChild(ic);
				top.appendChild(hrs);
				var st = mk('span', 'mns-nvl__slst');
				var sti = mk('span', 'mns-nvl__slsti');
				sti.setAttribute('aria-hidden', 'true');
				sti.innerHTML = locked ? '' : state === 'on' ? iconCheck : state === 'off' ? iconZzz : iconDash;
				st.appendChild(sti);
				st.appendChild(document.createTextNode(stText));
				if (locked) {
					var li = mk('span', 'mns-nvl__sllock');
					li.innerHTML = lockIcon;
					chip.appendChild(li);
				}
				chip.appendChild(top);
				chip.appendChild(st);
				if (!locked) {
					chip.addEventListener('click', function () {
						var target = state === 'on' ? 'off' : 'on';
						sel.forEach(function (d) {
							var list = cur[d.iso].slice();
							var p = list.indexOf(s.id);
							if (target === 'on' && p === -1) list.push(s.id);
							if (target === 'off' && p > -1 && d.orders.indexOf(s.id) === -1) list.splice(p, 1);
							cur[d.iso] = ordered(list);
						});
						afterEdit();
					});
				}
				slotsEl.appendChild(chip);
			});
			lockNote.hidden = !anyLocked;
		}
		function renderBar() {
			var n = changedDays().length;
			scDirty = n > 0;
			bar.hidden = n === 0;
			barText.textContent = toFaDigits(n) + ' روز تغییر کرده؛ هنوز ذخیره نشده است.';
		}
		function renderAll() {
			renderCal();
			renderPanel();
			renderBar();
		}
		function afterEdit() {
			scDone.hidden = true;
			scError.textContent = '';
			renderAll();
		}
		function applyToSel(fn) {
			selDays().forEach(function (d) {
				cur[d.iso] = ordered(fn(d));
			});
			afterEdit();
		}
		prevBtn.addEventListener('click', function () {
			if (mIdx > 0) {
				mIdx--;
				renderCal();
			}
		});
		nextBtn.addEventListener('click', function () {
			if (mIdx < months.length - 1) {
				mIdx++;
				renderCal();
			}
		});
		qs('[data-mns-sc-close]', root).addEventListener('click', function () {
			selFrom = '';
			selTo = '';
			renderAll();
		});
		qs('[data-mns-sc-allon]', root).addEventListener('click', function () {
			applyToSel(function () {
				return slots.map(function (s) {
					return s.id;
				});
			});
		});
		qs('[data-mns-sc-alloff]', root).addEventListener('click', function () {
			applyToSel(function (d) {
				return d.orders.slice();
			});
		});
		qs('[data-mns-sc-reset]', root).addEventListener('click', function () {
			applyToSel(function (d) {
				return d.base.concat(d.orders);
			});
		});
		qs('[data-mns-sc-undo]', root).addEventListener('click', function () {
			days.forEach(function (d) {
				cur[d.iso] = saved[d.iso].slice();
			});
			afterEdit();
		});
		qs('[data-mns-sc-save]', root).addEventListener('click', function () {
			if (scBusy) return;
			var btn = qs('[data-mns-sc-save]', root);
			scError.textContent = '';
			if (navigator.onLine === false) {
				scError.textContent = 'ثبت نشد، اتصال برقرار نیست.';
				return;
			}
			var changed = changedDays().map(function (d) {
				return { iso: d.iso, on: cur[d.iso].slice() };
			});
			scBusy = true;
			btn.classList.add('is-loading');
			btn.disabled = true;
			function unlock() {
				scBusy = false;
				btn.classList.remove('is-loading');
				btn.disabled = false;
			}
			function applySaved(serverDays) {
				if (serverDays && serverDays.length) {
					serverDays.forEach(function (sd) {
						if (!sd || !sd.iso || !byIso[sd.iso]) return;
						cur[sd.iso] = (sd.on || []).slice();
						saved[sd.iso] = (sd.on || []).slice();
						byIso[sd.iso].on = (sd.on || []).slice();
						byIso[sd.iso].orders = (sd.orders || []).slice();
					});
				} else {
					days.forEach(function (d) {
						saved[d.iso] = cur[d.iso].slice();
					});
				}
				renderAll();
				scDone.hidden = false;
			}
			var restBase = cfg.restUrl || (window.mnsPublic && window.mnsPublic.restUrl) || '';
			var restNonce = cfg.restNonce || (window.mnsPublic && window.mnsPublic.restNonce) || '';
			if (!cfg.live || !restBase || !restNonce) {
				window.setTimeout(function () {
					unlock();
					applySaved(null);
				}, 800);
				return;
			}
			fetch(restBase.replace(/\/$/, '') + '/nurse/schedule/days?_envelope=1', {
				method: 'PUT',
				credentials: 'same-origin',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': restNonce
				},
				body: JSON.stringify({ days: changed })
			})
				.then(function (r) {
					return r.json();
				})
				.then(function (raw) {					var body = unwrapMns(raw);					unlock();
					if (body && body.ok && body.data) {
						if (body.data.status) {
							var s = body.data.status;
							if (statusEl && s.tone) statusEl.className = 'mns-nvl__status is-' + s.tone;
							if (statusText && s.text) statusText.textContent = s.text;
							if (statusSub && s.sub != null) statusSub.textContent = s.sub;
						}
						applySaved(body.data.days || null);
						return;
					}
					var err = body && body.error ? body.error : null;
					var msg = err && err.message ? err.message : 'ثبت نشد، دوباره تلاش کنید.';
					if (err && err.code === 'ERR_SLOT_HAS_ORDER' && err.data) {
						msg = 'بازه‌ی ' + (err.data.slot || '') + ' در ' + (err.data.iso || '') + ' سفارش دارد و خاموش نمی‌شود.';
					}
					scError.textContent = msg;
				})
				.catch(function () {
					unlock();
					scError.textContent = 'ثبت نشد، دوباره تلاش کنید.';
				});
		});
		renderAll();

		/* ---------------------------------------------------------------- urgent orders: hours with no urgent order (every day)
		   Editable rows «از … تا …» (+ add, trash) and a 24-hour bar. A range past midnight (22:00 → 06:00) is one row;
		   the server splits it and merges overlaps (MNS_Urgent::normalize_ranges), the rows are rebuilt from its answer. */
		(function () {
			var ug = qs('[data-mns-ug]', root);
			if (!ug) return;
			var tpl = qs('[data-mns-ug-tpl]', ug);
			var rowsEl = qs('[data-mns-ug-rows]', ug);
			var emptyEl = qs('[data-mns-ug-empty]', ug);
			var bar = qs('[data-mns-ug-bar]', ug);
			var nowEl = qs('[data-mns-ug-now]', ug);
			var addBtn = qs('[data-mns-ug-add]', ug);
			var ugSave = qs('[data-mns-ug-save]', ug);
			var ugDone = qs('[data-mns-ug-done]', ug);
			var ugReason = qs('[data-mns-ug-reason]', ug);
			var DAY = 1440;
			function toMin(t) {
				var m = /^(\d{1,2}):(\d{2})$/.exec(t || '');
				return m ? parseInt(m[1], 10) * 60 + parseInt(m[2], 10) : -1;
			}
			function hhmm(n) {
				n = ((n % DAY) + DAY) % DAY;
				var h = Math.floor(n / 60);
				var mm = n % 60;
				return (h < 10 ? '0' : '') + h + ':' + (mm < 10 ? '0' : '') + mm;
			}
			/* server ranges → rows; "… → 24:00" + "00:00 → …" is shown as one overnight row */
			function toRows(list) {
				var r = (list || []).map(function (x) {
					return { from: toMin(x.from), to: toMin(x.to) };
				}).filter(function (x) {
					return x.from >= 0 && x.to > x.from;
				});
				var last = r.length ? r[r.length - 1] : null;
				if (r.length > 1 && r[0].from === 0 && last.to === DAY) {
					last.to = r[0].to;
					r.shift();
				}
				return r.map(function (x) {
					return { from: hhmm(x.from), to: hhmm(x.to) };
				});
			}
			var rows = toRows(cfg.urgentOff || []);
			var saved = JSON.stringify(rows);
			var ugBusy = false;

			/* minutes of the day that are off, for the bar (rows may overlap or pass midnight) */
			function offPieces() {
				var out = [];
				rows.forEach(function (r) {
					var f = toMin(r.from);
					var t = toMin(r.to);
					if (f < 0 || t < 0 || f === t) return;
					if (t === 0) t = DAY;
					if (t > f) out.push([f, t]);
					else {
						out.push([f, DAY]);
						out.push([0, t]);
					}
				});
				return out;
			}
			var nowAt = typeof cfg.nowMin === 'number' ? cfg.nowMin : -1;
			var loadedAt = Date.now();
			function drawBar() {
				bar.innerHTML = '';
				var pieces = offPieces();
				pieces.forEach(function (p) {
					var seg = mk('span', 'mns-nvl__ugseg');
					seg.style.insetInlineStart = (p[0] / DAY) * 100 + '%';
					seg.style.width = ((p[1] - p[0]) / DAY) * 100 + '%';
					bar.appendChild(seg);
				});
				var offMin = 0;
				for (var m = 0; m < DAY; m += 30) {
					if (pieces.some(function (p) { return m >= p[0] && m < p[1]; })) offMin += 30;
				}
				bar.setAttribute('aria-label', offMin === 0 ? 'در همه‌ی ساعت‌ها سفارش فوری می‌گیرید' : toFaDigits(Math.round(offMin / 6) / 10) + ' ساعت از شبانه‌روز سفارش فوری نمی‌گیرید');
				if (nowAt >= 0) {
					var now = (nowAt + Math.floor((Date.now() - loadedAt) / 60000)) % DAY;
					var mark = mk('i', 'mns-nvl__ugmark');
					mark.style.insetInlineStart = (now / DAY) * 100 + '%';
					bar.appendChild(mark);
					var isOff = pieces.some(function (p) { return now >= p[0] && now < p[1]; });
					nowEl.hidden = false;
					nowEl.className = 'mns-nvl__ugnow' + (isOff ? ' is-off' : '');
					nowEl.textContent = 'الان ' + toFaDigits(hhmm(now)) + ' · ' + (isOff ? 'سفارش فوری نمی‌گیرید' : 'سفارش فوری می‌گیرید');
				}
			}
			window.setInterval(drawBar, 60000);

			function renderRows() {
				rowsEl.innerHTML = '';
				rows.forEach(function (r, i) {
					var frag = tpl.content.cloneNode(true);
					var row = frag.firstElementChild;
					var fromSel = qs('[data-mns-ug-from]', row);
					var toSel = qs('[data-mns-ug-to]', row);
					fromSel.value = r.from;
					toSel.value = r.to;
					fromSel.addEventListener('change', function () {
						rows[i].from = fromSel.value;
						changed(false);
					});
					toSel.addEventListener('change', function () {
						rows[i].to = toSel.value;
						changed(false);
					});
					qs('[data-mns-ug-rm]', row).addEventListener('click', function () {
						if (ugBusy) return;
						rows.splice(i, 1);
						changed(true);
					});
					rowsEl.appendChild(row);
				});
				emptyEl.hidden = rows.length > 0;
				if (typeof initCustomSelects === 'function') initCustomSelects();
			}
			function changed(rebuild) {
				ugDirty = JSON.stringify(rows) !== saved;
				ugSave.hidden = !ugDirty;
				ugDone.hidden = true;
				ugReason.textContent = '';
				if (rebuild) renderRows();
				drawBar();
			}
			addBtn.addEventListener('click', function () {
				if (ugBusy) return;
				/* a sensible start: right after the last range, two hours long */
				var last = rows.length ? toMin(rows[rows.length - 1].to) : -1;
				var f = last >= 0 ? last : 22 * 60;
				rows.push({ from: hhmm(f), to: hhmm(f + 120) });
				changed(true);
				var sel = rowsEl.lastElementChild && qs('.arp-select__trigger', rowsEl.lastElementChild);
				if (sel) sel.focus({ preventScroll: true });
			});

			function ugUnlock() {
				ugBusy = false;
				ug.classList.remove('is-busy');
				ugSave.classList.remove('is-loading');
				ugSave.disabled = false;
			}
			function ugOk(list) {
				ugUnlock();
				if (list) rows = toRows(list);
				saved = JSON.stringify(rows);
				ugDirty = false;
				ugSave.hidden = true;
				ugDone.hidden = false;
				renderRows();
				drawBar();
			}
			ugSave.addEventListener('click', function () {
				if (ugBusy) return;
				ugReason.textContent = '';
				if (navigator.onLine === false) {
					ugReason.textContent = 'اتصال برقرار نیست؛ دوباره تلاش کنید.';
					return;
				}
				ugBusy = true;
				ug.classList.add('is-busy');
				ugSave.classList.add('is-loading');
				ugSave.disabled = true;
				var restBase = cfg.restUrl || (window.mnsPublic && window.mnsPublic.restUrl) || '';
				var restNonce = cfg.restNonce || (window.mnsPublic && window.mnsPublic.restNonce) || '';
				if (!cfg.live || !restBase || !restNonce) {
					window.setTimeout(function () {
						ugOk(null);
					}, 600);
					return;
				}
				fetch(restBase.replace(/\/$/, '') + '/nurse/urgent-off?_envelope=1', {
					method: 'PUT',
					credentials: 'same-origin',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': restNonce
					},
					body: JSON.stringify({ ranges: rows })
				})
					.then(function (r) {
						return r.json();
					})
					.then(function (raw) {
						var body = unwrapMns(raw);
						if (body && body.ok && body.data) {
							ugOk(body.data.urgent_off || []);
							return;
						}
						ugUnlock();
						ugReason.textContent = body && body.error && body.error.message ? body.error.message : 'ثبت نشد، دوباره تلاش کنید.';
					})
					.catch(function () {
						ugUnlock();
						ugReason.textContent = 'ثبت نشد، دوباره تلاش کنید.';
					});
			});
			renderRows();
			drawBar();
		})();

		/* ---------------------------------------------------------------- regions: two searchable dropdowns */
		var rg = qs('[data-mns-rg]', root);
		if (!rg) return;
		var provSel = qs('[data-mns-rg-prov]', rg);
		var citySel = qs('[data-mns-rg-city]', rg);
		var addBtn = qs('[data-mns-rg-add]', rg);
		var addAllBtn = qs('[data-mns-rg-addall]', rg);
		var addBtnLabel = qs('[data-mns-rg-add-label]', rg);
		var addReason = qs('[data-mns-rg-addreason]', rg);
		var draftEl = qs('[data-mns-rg-draft]', rg);
		var selH = qs('[data-mns-rg-sel-h]', rg);
		var groupsEl = qs('[data-mns-rg-groups]', rg);
		var noneEl = qs('[data-mns-rg-none]', rg);
		var warnEl = qs('[data-mns-rg-warn]', rg);
		var warnText = qs('[data-mns-rg-warn-text]', rg);
		var reasonEl = qs('[data-mns-rg-reason]', rg);
		var saveBtn = qs('[data-mns-rg-save]', rg);
		var doneEl = qs('[data-mns-rg-done]', rg);
		var distMap = cfg.districts || {};
		var orderMap = cfg.regionOrders || {};
		var data = null;
		var provByCode = {};
		var provNames = {};
		var draft = { prov: '', city: '', d: [] };
		qsa('option', provSel).forEach(function (o) {
			if (o.value) provNames[o.value] = o.textContent;
		});
		var sel = (cfg.regions || []).map(function (r) {
			return { prov: r.prov, city: r.city, d: (r.districts || []).slice() };
		});

		function canon(list) {
			return list
				.map(function (s) {
					return { prov: s.prov, city: s.city, d: s.d.slice().sort(function (a, b) { return a - b; }) };
				})
				.sort(function (a, b) {
					return a.prov + a.city < b.prov + b.city ? -1 : 1;
				});
		}
		var baseline = JSON.stringify(canon(sel));
		var baselineSel = JSON.parse(baseline);
		function keyOf(prov, city) {
			return prov + '|' + city;
		}
		function findSel(prov, city) {
			for (var i = 0; i < sel.length; i++) if (sel[i].prov === prov && sel[i].city === city) return i;
			return -1;
		}
		function provCityCount(code) {
			return provByCode[code] ? provByCode[code].cities.length : 0;
		}
		function remove(prov, city) {
			var i = findSel(prov, city);
			if (i > -1) sel.splice(i, 1);
			update();
		}

		var animKey = null;
		function renderSelected() {
			var entering = animKey;
			animKey = null;
			var provSet = {};
			var cities = 0;
			sel.forEach(function (s) {
				provSet[s.prov] = true;
				cities += s.city === '*' ? provCityCount(s.prov) || 1 : 1;
			});
			var np = Object.keys(provSet).length;
			selH.textContent = sel.length ? 'مناطق فعالیت شما · ' + toFaDigits(np) + ' استان، ' + toFaDigits(cities) + ' شهر' : 'هنوز شهری اضافه نکرده‌اید.';
			var tabCount = qs('[data-mns-rg-count]');
			if (tabCount) tabCount.textContent = sel.length ? toFaDigits(cities) + ' شهر' : '';
			groupsEl.innerHTML = '';
			Object.keys(provSet).forEach(function (code) {
				var g = mk('div', 'mns-nvl__grp');
				g.appendChild(mk('b', 'mns-nvl__grpname', provNames[code] || code));
				var chips = mk('div', 'mns-nvl__chips');
				sel.filter(function (s) {
					return s.prov === code;
				}).forEach(function (s) {
					var isNew = entering && keyOf(s.prov, s.city) === entering;
					var chip = mk('span', 'mns-nvl__chip' + (s.city === '*' ? ' is-all' : '') + (isNew ? ' is-enter' : ''));
					var label = s.city === '*' ? 'همه‌ی شهرها' + (provCityCount(code) ? ' (' + toFaDigits(provCityCount(code)) + ')' : '') : s.city + (distMap[keyOf(s.prov, s.city)] && s.d.length ? ' · ' + toFaDigits(s.d.length) + ' منطقه' : '');
					chip.appendChild(mk('span', '', label));
					var x = mk('button', 'mns-nvl__chip-x');
					x.type = 'button';
					x.setAttribute('aria-label', 'حذف ' + (s.city === '*' ? 'همه‌ی شهرهای ' + (provNames[code] || '') : s.city));
					x.innerHTML = xIcon;
					x.addEventListener('click', function () {
						remove(s.prov, s.city);
					});
					chip.appendChild(x);
					chips.appendChild(chip);
					var dcard = s.city === '*' ? null : buildDistrictCard(s);
					if (dcard) {
						if (isNew) dcard.classList.add('is-enter');
						chips.appendChild(dcard);
					}
				});
				g.appendChild(chips);
				groupsEl.appendChild(g);
			});
		}
		/* District card under a city chip, or as the pre-add draft (same chrome as nurse-apply). */
		function buildDistrictCard(s, onChange) {
			var names = distMap[keyOf(s.prov, s.city)];
			if (!names) return null;
			var refresh = typeof onChange === 'function' ? onChange : update;
			var card = mk('div', 'mns-nvl__dcard');
			card.setAttribute('data-mns-rg-dcard', keyOf(s.prov, s.city));
			var head = mk('div', 'mns-nvl__dhead');
			head.appendChild(mk('b', '', 'مناطق ' + s.city));
			head.appendChild(mk('small', '', toFaDigits(s.d.length) + ' از ' + toFaDigits(names.length)));
			card.appendChild(head);
			var acts = mk('div', 'mns-nvl__dacts');
			var all = mnsDistrictActBtn('انتخاب همه', iconCheckAllRg);
			all.addEventListener('click', function () {
				s.d = names.map(function (n, i) {
					return i + 1;
				});
				addReason.textContent = '';
				refresh();
			});
			var clr = mnsDistrictActBtn('پاک‌کردن همه', iconClearAllRg);
			clr.addEventListener('click', function () {
				s.d = [];
				addReason.textContent = '';
				refresh();
			});
			acts.appendChild(all);
			acts.appendChild(clr);
			card.appendChild(acts);
			var chips = mk('div', 'mns-ncl__chips');
			names.forEach(function (n, i) {
				var num = i + 1;
				var label = mk('label', 'mns-ncl__chip');
				var inp = document.createElement('input');
				inp.type = 'checkbox';
				inp.checked = s.d.indexOf(num) > -1;
				inp.addEventListener('change', function () {
					var p = s.d.indexOf(num);
					if (p > -1) s.d.splice(p, 1);
					else s.d.push(num);
					s.d.sort(function (a, b) { return a - b; });
					addReason.textContent = '';
					refresh();
				});
				label.appendChild(inp);
				label.appendChild(mk('span', '', toFaDigits(num)));
				label.title = n;
				chips.appendChild(label);
			});
			card.appendChild(chips);
			if (!s.d.length) {
				card.classList.add('is-warn');
				card.appendChild(mk('p', 'mns-nvl__dwarn', 'حداقل یک منطقه انتخاب کنید.'));
			}
			return card;
		}
		function syncAddLabel() {
			if (!addBtnLabel) return;
			var names = distMap[keyOf(provSel.value, citySel.value)];
			addBtnLabel.textContent = names ? 'افزودن مناطق' : 'افزودن شهر';
		}
		function renderDraft() {
			syncAddLabel();
			if (!draftEl) return;
			draftEl.innerHTML = '';
			var code = provSel.value;
			var city = citySel.value;
			if (!code || !city || !distMap[keyOf(code, city)]) {
				draft = { prov: '', city: '', d: [] };
				return;
			}
			var isNewDraft = draft.prov !== code || draft.city !== city;
			if (isNewDraft) {
				draft = { prov: code, city: city, d: [] };
			}
			var card = buildDistrictCard(draft, renderDraft);
			if (card) {
				if (isNewDraft) card.classList.add('is-enter');
				draftEl.appendChild(card);
			}
		}
		function removedOrders() {
			var msgs = [];
			var total = 0;
			baselineSel.forEach(function (b) {
				if (b.city === '*') return;
				var i = findSel(b.prov, b.city);
				var hasDistricts = !!distMap[keyOf(b.prov, b.city)];
				if (i === -1 || hasDistricts) {
					if (hasDistricts) {
						b.d.forEach(function (num) {
							if (i === -1 || sel[i].d.indexOf(num) === -1) {
								var c = orderMap[keyOf(b.prov, b.city) + '|' + num] || 0;
								if (c) {
									total += c;
									msgs.push('منطقه ' + toFaDigits(num) + ' ' + b.city);
								}
							}
						});
					} else {
						var c2 = orderMap[keyOf(b.prov, b.city)] || 0;
						if (c2) {
							total += c2;
							msgs.push(b.city);
						}
					}
				}
			});
			return total ? toFaDigits(total) + ' سفارش تخصیص‌یافته در ' + msgs.join('، ') + ' دارید. حذف منطقه روی آن‌ها اثری ندارد.' : '';
		}
		function update() {
			renderSelected();
			noneEl.hidden = sel.length > 0;
			rgDirty = JSON.stringify(canon(sel)) !== baseline;
			saveBtn.hidden = !rgDirty;
			doneEl.hidden = true;
			reasonEl.textContent = '';
			var w = rgDirty ? removedOrders() : '';
			warnEl.hidden = !w;
			warnText.textContent = w;
		}

		/* the two dropdowns */
		function loadLocations(cb) {
			if (data) {
				cb();
				return;
			}
			fetch(cfg.locationsUrl)
				.then(function (r) {
					if (!r.ok) throw new Error('http');
					return r.json();
				})
				.then(function (d) {
					data = d;
					d.provinces.forEach(function (p) {
						provByCode[p.code] = p;
					});
					cb();
					renderSelected();
				})
				.catch(function () {
					citySel.innerHTML = '<option value="">فهرست شهرها بارگذاری نشد؛ صفحه را دوباره باز کنید</option>';
				});
		}
		provSel.addEventListener('change', function () {
			addReason.textContent = '';
			var code = provSel.value;
			citySel.innerHTML = '<option value="">' + (code ? 'در حال بارگذاری…' : 'ابتدا استان را انتخاب کنید') + '</option>';
			citySel.disabled = !code;
			citySel.dispatchEvent(new Event('change'));
			if (!code) return;
			loadLocations(function () {
				if (provSel.value !== code) return;
				citySel.innerHTML = '<option value="">انتخاب کنید</option>';
				provByCode[code].cities.forEach(function (name) {
					var o = document.createElement('option');
					o.value = name;
					o.textContent = name;
					citySel.appendChild(o);
				});
				citySel.disabled = false;
				citySel.dispatchEvent(new Event('change'));
			});
		});
		citySel.addEventListener('change', function () {
			addReason.textContent = '';
			renderDraft();
		});
		function resetCity() {
			citySel.value = '';
			citySel.dispatchEvent(new Event('change'));
		}
		addBtn.addEventListener('click', function () {
			addReason.textContent = '';
			var code = provSel.value;
			var city = citySel.value;
			if (!code) {
				addReason.textContent = 'اول استان را انتخاب کنید.';
				return;
			}
			if (!city) {
				addReason.textContent = 'شهر را انتخاب کنید.';
				return;
			}
			if (findSel(code, '*') > -1) {
				addReason.textContent = 'همه‌ی شهرهای این استان قبلاً اضافه شده است.';
				return;
			}
			if (findSel(code, city) > -1) {
				addReason.textContent = 'این شهر قبلاً اضافه شده است.';
				return;
			}
			var names = distMap[keyOf(code, city)];
			var dists = [];
			if (names) {
				dists = (draft.prov === code && draft.city === city) ? draft.d.slice() : [];
				if (!dists.length) {
					addReason.textContent = 'حداقل یک منطقه انتخاب کنید.';
					return;
				}
			}
			sel.push({ prov: code, city: city, d: dists });
			draft = { prov: '', city: '', d: [] };
			animKey = keyOf(code, city);
			resetCity();
			update();
		});
		addAllBtn.addEventListener('click', function () {
			addReason.textContent = '';
			var code = provSel.value;
			if (!code) {
				addReason.textContent = 'اول استان را انتخاب کنید.';
				return;
			}
			if (findSel(code, '*') > -1) {
				addReason.textContent = 'همه‌ی شهرهای این استان قبلاً اضافه شده است.';
				return;
			}
			sel = sel.filter(function (s) {
				return s.prov !== code;
			});
			sel.push({ prov: code, city: '*', d: [] });
			draft = { prov: '', city: '', d: [] };
			animKey = keyOf(code, '*');
			resetCity();
			update();
		});
		saveBtn.addEventListener('click', function () {
			if (saveBtn.classList.contains('is-loading')) return;
			reasonEl.textContent = '';
			var missing = sel.filter(function (s) {
				return distMap[keyOf(s.prov, s.city)] && !s.d.length;
			})[0];
			if (missing) {
				reasonEl.textContent = 'برای ' + missing.city + ' حداقل یک منطقه انتخاب کنید.';
				flash(qs('[data-mns-rg-dcard="' + keyOf(missing.prov, missing.city) + '"]', rg));
				return;
			}
			if (navigator.onLine === false) {
				reasonEl.textContent = 'ثبت نشد، اتصال برقرار نیست.';
				return;
			}
			saveBtn.classList.add('is-loading');
			saveBtn.disabled = true;
			function unlockRg() {
				saveBtn.classList.remove('is-loading');
				saveBtn.disabled = false;
			}
			function finishRgOk(payload) {
				unlockRg();
				if (payload && payload.regions) {
					sel = payload.regions.map(function (r) {
						return { prov: r.prov, city: r.city === '*' || r.city_id === 0 ? '*' : r.city, d: (r.districts || []).slice() };
					});
				}
				if (payload && payload.region_orders) orderMap = payload.region_orders;
				baseline = JSON.stringify(canon(sel));
				baselineSel = JSON.parse(baseline);
				rgDirty = false;
				update();
				saveBtn.hidden = true;
				doneEl.hidden = false;
				if (payload && payload.warning && payload.warning.text) {
					warnEl.hidden = false;
					warnText.textContent = payload.warning.text;
				}
				if (payload && payload.status) {
					var s = payload.status;
					if (statusEl && s.tone) statusEl.className = 'mns-nvl__status is-' + s.tone;
					if (statusText && s.text) statusText.textContent = s.text;
					if (statusSub && s.sub != null) statusSub.textContent = s.sub;
				}
			}
			var restBase = cfg.restUrl || (window.mnsPublic && window.mnsPublic.restUrl) || '';
			var restNonce = cfg.restNonce || (window.mnsPublic && window.mnsPublic.restNonce) || '';
			if (!cfg.live || !restBase || !restNonce) {
				window.setTimeout(function () {
					finishRgOk(null);
				}, 800);
				return;
			}
			loadLocations(function () {
				var payloadRegions = sel.map(function (s) {
					var cityId = 0;
					if (s.city !== '*') {
						var p = provByCode[s.prov];
						if (p && p.cities && p.ids) {
							var ix = p.cities.indexOf(s.city);
							if (ix > -1) cityId = parseInt(p.ids[ix], 10) || 0;
						}
					}
					return { prov: s.prov, city_id: cityId, districts: (s.d || []).slice() };
				});
				fetch(restBase.replace(/\/$/, '') + '/nurse/regions?_envelope=1', {
					method: 'PUT',
					credentials: 'same-origin',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': restNonce
					},
					body: JSON.stringify({ regions: payloadRegions })
				})
					.then(function (r) {
						return r.json();
					})
					.then(function (raw) {						var body = unwrapMns(raw);						if (body && body.ok && body.data) {
							finishRgOk(body.data);
							return;
						}
						unlockRg();
						reasonEl.textContent = body && body.error && body.error.message ? body.error.message : 'ثبت نشد، دوباره تلاش کنید.';
					})
					.catch(function () {
						unlockRg();
						reasonEl.textContent = 'ثبت نشد، دوباره تلاش کنید.';
					});
			});
		});
		update();
		loadLocations(function () {});
	}

	function initLiveSearch() {
		qsa('[data-mns-live-search]').forEach(function (form) {
			var input = qs('[data-mns-live-search-input]', form);
			var list = document.querySelector('[data-mns-live-search-list]');
			if (!input || !list) return;
			input.addEventListener('input', function () {
				var q = (input.value || '').trim().toLowerCase();
				qsa('.mns-list-item', list).forEach(function (li) {
					var hay = (li.textContent || '').toLowerCase();
					li.hidden = q !== '' && hay.indexOf(q) === -1;
				});
			});
		});
	}

	// WP Rocket / delayed JS often runs after DOMContentLoaded — boot either way.
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})();
/* Forms that reload the page: a round spinner on the button that sent it (AJAX forms call preventDefault and are skipped). */
(function () {
	'use strict';
	if (window.mnsSubmitSpinner) {
		return;
	}
	window.mnsSubmitSpinner = true;

	function reset(btn) {
		btn.classList.remove('mns-is-submitting');
		btn.removeAttribute('aria-busy');
		if (btn.hasAttribute('data-mns-spin-enabled')) {
			btn.removeAttribute('data-mns-spin-enabled');
			btn.disabled = false;
		}
	}

	document.addEventListener('submit', function (e) {
		var form = e.target;
		if (!form || 'FORM' !== form.tagName) {
			return;
		}
		var btn = e.submitter || form.querySelector('button[type="submit"], button:not([type]), input[type="submit"]');
		window.setTimeout(function () {
			if (e.defaultPrevented || !btn || btn.disabled) {
				return;
			}
			if ((form.target && '_self' !== form.target) || form.hasAttribute('data-no-loading') || btn.hasAttribute('data-no-loading') || btn.classList.contains('is-loading')) {
				return;
			}
			btn.style.setProperty('--mns-spin', window.getComputedStyle(btn).color);
			btn.classList.add('mns-is-submitting');
			btn.setAttribute('aria-busy', 'true');
			btn.setAttribute('data-mns-spin-enabled', '1');
			btn.disabled = true;
			// A file download keeps the page: give the button back after a while.
			window.setTimeout(function () { reset(btn); }, 15000);
		}, 0);
	});

	window.addEventListener('pageshow', function (e) {
		if (e.persisted) {
			Array.prototype.forEach.call(document.querySelectorAll('.mns-is-submitting'), reset);
		}
	});
})();
