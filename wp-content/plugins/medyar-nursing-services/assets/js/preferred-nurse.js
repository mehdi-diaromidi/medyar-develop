/**
 * «همان پرستار» in the order form. public.js owns the wizard; this file only talks to it through:
 *   mns:scope      (from the wizard)  the chosen services, place and time
 *   mns:pick-when  (to the wizard)    choose one of the nurse's free times
 *   window.mnsPreferredNurse(payload) and window.mnsPreferredName()
 *
 * The wizard announces its scope very often, so asking the server is strictly rationed:
 *   - nothing is sent until the address, date and time are all chosen;
 *   - the same question is answered from memory for a minute;
 *   - changes are gathered for a moment, only one request runs at a time (a newer one cancels it),
 *     and two requests are never closer than MIN_GAP, nor more than PER_MINUTE in a minute;
 *   - a failure is not retried on its own: the patient presses «دوباره».
 */
(function () {
	'use strict';

	var DEBOUNCE = 700;
	var MIN_GAP = 2500;
	var PER_MINUTE = 12;
	var REMEMBER = 60000;
	var AFTER_ERROR = 10000;
	var AFTER_LIMIT = 60000;
	var TIMEOUT = 15000;

	function init() {
		var box = document.querySelector('[data-mns-pn]');
		if (!box) return;
		var form = box.closest('form');
		if (!form) return;

		var radios = Array.prototype.slice.call(box.querySelectorAll('input[name="mns_pn"]'));
		var more = box.querySelector('[data-mns-pn-more]');
		var card = box.querySelector('[data-mns-pn-state]');
		var titleEl = box.querySelector('[data-mns-pn-title]');
		var subEl = box.querySelector('[data-mns-pn-sub]');
		var retryBtn = box.querySelector('[data-mns-pn-retry]');
		var autoBtn = box.querySelector('[data-mns-pn-auto]');
		var timesBox = box.querySelector('[data-mns-pn-times]');
		var timesList = box.querySelector('[data-mns-pn-list]');
		var sw = box.querySelector('[data-mns-pn-switch]');
		var swRow = box.querySelector('[data-mns-pn-switch-row]');
		var swNote = box.querySelector('[data-mns-pn-switch-note]');

		var scope = null;
		var answers = {};      // query → { at, data }
		var wanted = '';       // the question the panel should be showing
		var running = null;    // { query, controller }
		var timer = null;
		var holdUntil = 0;     // no request before this moment
		var sentAt = [];       // moments of recent requests

		function chosen() {
			return radios.filter(function (r) { return r.checked && r.value; })[0] || null;
		}

		function fallbackOn() {
			return sw.getAttribute('aria-pressed') === 'true';
		}

		/* Urgent order, «دستی» assignment or a support-coordinated service: the admin picks the nurse, so the chosen
		   one is only a preference — no «only this nurse» switch and no free/busy check. */
		function prefOnly() {
			var mode = form.querySelector('[data-mns-when-mode]');
			return box.getAttribute('data-pref-only') === '1' || (mode && mode.value === 'urgent') || !!(scope && scope.manual);
		}
		function applyPrefOnly() {
			if (swRow) swRow.hidden = prefOnly();
		}

		function show(state, title, sub, extra) {
			extra = extra || {};
			card.setAttribute('data-state', state);
			card.setAttribute('aria-busy', state === 'wait' ? 'true' : 'false');
			titleEl.textContent = title;
			subEl.textContent = sub || '';
			subEl.hidden = !sub;
			retryBtn.hidden = !extra.retry;
			autoBtn.hidden = !extra.auto;
			if (!extra.times) {
				timesBox.hidden = true;
				timesList.textContent = '';
			}
		}

		function showTimes(times) {
			timesList.textContent = '';
			(times || []).forEach(function (t) {
				var button = document.createElement('button');
				button.type = 'button';
				var day = document.createElement('strong');
				day.textContent = t.day || t.label;
				var hours = document.createElement('span');
				hours.textContent = t.hours || '';
				button.appendChild(day);
				button.appendChild(hours);
				button.addEventListener('click', function () {
					/* One press: the others wait until the new answer is in. */
					Array.prototype.forEach.call(timesList.children, function (b) { b.disabled = true; });
					form.dispatchEvent(new CustomEvent('mns:pick-when', { detail: { date: t.date, slot: t.slot } }));
				});
				timesList.appendChild(button);
			});
			timesBox.hidden = !timesList.children.length;
		}

		function render(nurse, data) {
			var name = nurse.getAttribute('data-name');
			if (data.state === 'free') {
				show('free', name + ' در این زمان آزاد است', 'با ثبت سفارش، درخواست شما برای او ثبت می‌شود.');
				return;
			}
			if (data.state === 'busy') {
				var some = !!(data.times && data.times.length);
				show('busy', name + ' در این زمان آزاد نیست', some ? 'یکی از زمان‌های آزاد او را انتخاب کنید.' : 'در دو هفته‌ی پیش رو زمان آزادی ندارد.', { times: true, auto: !some });
				showTimes(data.times);
				return;
			}
			if (data.state === 'unknown') {
				show('idle', data.message, '');
				return;
			}
			show('no', name + ' برای این سفارش در دسترس نیست', data.message, { auto: true });
		}

		function missingOf(s) {
			var missing = [];
			if (!s || !s.services || !s.services.length) missing.push('خدمت');
			if (!s || !s.prov || !s.city) missing.push('نشانی');
			if (!s || !s.date) missing.push('تاریخ');
			if (!s || !s.slot) missing.push('ساعت');
			return missing;
		}

		function queryOf(nurse, s) {
			return new URLSearchParams({
				nurse_id: nurse.value,
				services: s.services.slice().sort().join(','),
				prov: s.prov,
				city: s.city,
				district: s.district || '',
				date: s.date,
				slot: s.slot
			}).toString();
		}

		function cancelRunning() {
			if (!running) return;
			running.controller.abort();
			running = null;
		}

		/* Decide what the panel shows now, and whether a request is needed at all. */
		function plan(delay) {
			window.clearTimeout(timer);
			var nurse = chosen();
			if (!nurse) {
				wanted = '';
				cancelRunning();
				return;
			}
			applyPrefOnly();
			if (prefOnly()) {
				wanted = '';
				cancelRunning();
				show('idle', nurse.getAttribute('data-name') + ' را ترجیح داده‌اید', 'درخواست شما به همکاران ما گفته می‌شود؛ اگر آزاد نباشد، پرستار دیگری برایتان تعیین می‌شود.');
				return;
			}
			var missing = missingOf(scope);
			if (missing.length) {
				wanted = '';
				cancelRunning();
				show('idle', 'برای بررسی، ' + missing.join('، ') + ' را انتخاب کنید', '');
				return;
			}
			var query = queryOf(nurse, scope);
			wanted = query;
			var known = answers[query];
			if (known && Date.now() - known.at < REMEMBER) {
				cancelRunning();
				render(nurse, known.data);
				return;
			}
			if (running && running.query === query) return;
			cancelRunning();
			show('wait', 'در حال بررسی زمان ' + nurse.getAttribute('data-name'), '');
			timer = window.setTimeout(function () { send(query); }, delay === undefined ? DEBOUNCE : delay);
		}

		function send(query) {
			var nurse = chosen();
			if (!nurse || query !== wanted || running) return;
			var now = Date.now();
			sentAt = sentAt.filter(function (t) { return now - t < 60000; });
			var wait = Math.max(
				holdUntil - now,
				sentAt.length ? sentAt[sentAt.length - 1] + MIN_GAP - now : 0,
				sentAt.length >= PER_MINUTE ? sentAt[0] + 60000 - now : 0
			);
			if (wait > 0) {
				timer = window.setTimeout(function () { send(query); }, wait + 50);
				return;
			}
			sentAt.push(now);
			var controller = new AbortController();
			var mine = { query: query, controller: controller };
			var timedOut = false;
			running = mine;
			var limit = window.setTimeout(function () { timedOut = true; controller.abort(); }, TIMEOUT);
			var url = box.getAttribute('data-url');
			fetch(url + (url.indexOf('?') === -1 ? '?' : '&') + query + '&_envelope=1', {
				credentials: 'same-origin',
				signal: controller.signal,
				headers: { 'X-WP-Nonce': box.getAttribute('data-nonce') }
			})
				.then(function (r) {
					if (r.status === 429) throw new Error('limit');
					return r.json();
				})
				.then(function (raw) {
					if (raw && raw.status === 429) throw new Error('limit');
					var body = raw && raw.body ? raw.body : raw;
					var data = body && body.data;
					if (!data || !data.state) throw new Error(body && body.error && /rate/i.test(body.error.code || '') ? 'limit' : 'bad');
					answers[query] = { at: Date.now(), data: data };
					if (query === wanted && chosen()) render(chosen(), data);
				})
				.catch(function (error) {
					if (controller.signal.aborted && !timedOut) return; /* replaced by a newer question */
					var limited = error && error.message === 'limit';
					holdUntil = Date.now() + (limited ? AFTER_LIMIT : 0);
					if (query !== wanted) return;
					show('error', limited ? 'بررسی‌ها زیاد شد' : 'بررسی انجام نشد',
						limited ? 'یک دقیقه بعد دوباره امتحان کنید. ثبت سفارش ممکن است.' : 'هنگام ثبت سفارش دوباره بررسی می‌شود.',
						{ retry: !limited });
				})
				.then(function () {
					window.clearTimeout(limit);
					if (running === mine) running = null;
				});
		}

		function updateSwitchNote() {
			swNote.textContent = fallbackOn()
				? 'سفارش شما معطل نمی‌ماند.'
				: 'فقط همین پرستار؛ اگر آزاد نباشد سفارش ثبت نمی‌شود.';
		}

		function choose() {
			var nurse = chosen();
			updateSwitchNote(); /* a restored draft may have flipped the switch */
			form.classList.toggle('mns-pn-chosen', !!nurse);
			more.hidden = !nurse;
			if (nurse) {
				/* The nurse decides the gender: press the matching card so the wizard checks it as usual. */
				var gender = form.querySelector('[data-mns-nurse-gender-cards] [data-value="' + nurse.getAttribute('data-gender') + '"]');
				if (gender && gender.getAttribute('aria-checked') !== 'true') gender.click();
			}
			plan();
		}

		radios.forEach(function (r) { r.addEventListener('change', choose); });
		/* «سفارش فوری» / «زمان‌بندی» changes what the choice means */
		form.addEventListener('click', function (e) {
			if (!e.target.closest || !e.target.closest('[data-mns-when-cards]')) return;
			window.setTimeout(function () {
				applyPrefOnly();
				if (chosen()) plan(0);
			}, 0);
		});
		sw.addEventListener('click', function () {
			var on = !fallbackOn();
			sw.setAttribute('aria-pressed', on ? 'true' : 'false');
			sw.classList.toggle('is-on', on);
			updateSwitchNote();
		});
		retryBtn.addEventListener('click', function () {
			/* A second press within the pause does nothing but wait. */
			retryBtn.hidden = true;
			holdUntil = Math.max(holdUntil, (sentAt[sentAt.length - 1] || 0) + AFTER_ERROR);
			plan(0);
		});
		autoBtn.addEventListener('click', function () {
			var auto = radios.filter(function (r) { return !r.value; })[0];
			if (!auto) return;
			auto.checked = true;
			choose();
			auto.focus();
		});
		form.addEventListener('mns:scope', function (e) {
			var next = e.detail || null;
			if (JSON.stringify(next) === JSON.stringify(scope)) return;
			scope = next;
			applyPrefOnly();
			if (chosen()) plan();
		});

		window.mnsPreferredNurse = function (payload) {
			var nurse = chosen();
			if (!nurse) return;
			payload.preferred_nurse = parseInt(nurse.value, 10);
			payload.preferred_only = prefOnly() || fallbackOn() ? 0 : 1;
			payload.gender = nurse.getAttribute('data-gender');
		};
		window.mnsPreferredName = function () {
			var nurse = chosen();
			return nurse ? nurse.getAttribute('data-name') : '';
		};

		updateSwitchNote();
		applyPrefOnly();
		/* A restored draft may press a gender card after us: the chosen nurse wins. */
		window.setTimeout(choose, 600);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
