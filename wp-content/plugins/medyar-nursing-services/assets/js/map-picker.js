/*
 * Medyar Nursing Services — choose one place on the map (order wizard).
 *
 * The pin stands still in the middle and the map moves under it, so what is saved is exactly what is seen, on a phone
 * too. Zooming keeps the centre. Nothing is chosen until the user moved the map, tapped a point or asked for their own
 * position, and only a close-up point inside Iran can be confirmed. Leaflet (assets/vendor/leaflet) is loaded the first
 * time the map is opened; if it cannot load, the device position can still be saved.
 *
 * Search answers while the user types, from the service made for that (data-search-backup, Photon). The public
 * OpenStreetMap geocoder (data-search) forbids search-as-you-type and more than one request a second, so it is asked
 * only when the user presses «جست‌وجو». A street or an area only brings the map there; the user still places the pin.
 */
(function () {
	'use strict';

	var IRAN = { minLat: 24, maxLat: 40, minLng: 43.9, maxLng: 63.5 };
	var MIN_ZOOM_TO_CONFIRM = 15;
	var ROUGH_METRES = 1000; /* a reading worse than this only moves the map; the user places the pin */
	var SEARCH_GAP = 1100;   /* milliseconds between two requests to the search service */
	var SEARCH_WAIT = 9000;
	var SEARCH_SHOWN = 15;
	var TYPE_PAUSE = 450;    /* the pause in typing that starts a live search */
	var TYPE_MIN = 2;        /* letters needed for a live search */
	var leafletLoading = null;
	var lastSearchAt = 0;
	var searchCache = {};

	function inIran(lat, lng) {
		return lat >= IRAN.minLat && lat <= IRAN.maxLat && lng >= IRAN.minLng && lng <= IRAN.maxLng;
	}
	function fa(n) {
		return String(n).replace(/\d/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'[d]; });
	}

	/* Arabic letters from some keyboards are written the Persian way, as the map data is */
	function cleanQuery(v) {
		return String(v || '').replace(/ي/g, 'ی').replace(/ك/g, 'ک').replace(/\s+/g, ' ').trim();
	}

	/* the useful part of a long address: no postcode, country or administrative layers */
	function shortAddress(parts, title) {
		var seen = {};
		seen[title] = true;
		return parts.map(function (p) { return String(p || '').trim(); }).filter(function (p) {
			if (!p || seen[p] || p === 'ایران' || /^[\d۰-۹\- ]+$/.test(p) || /^(بخش|شهرستان|دهستان) /.test(p)) return false;
			seen[p] = true;
			return true;
		}).slice(-5).join('، ');
	}

	function fromNominatim(rows) {
		if (!Array.isArray(rows)) throw new Error('search');
		return rows.map(function (r) {
			var parts = String(r.display_name || '').split(/\s*[,،]\s*/);
			var title = String(r.name || parts[0] || '').trim();
			var rank = Number(r.place_rank) || 0;
			return {
				lat: Number(r.lat), lng: Number(r.lon), title: title, sub: shortAddress(parts, title),
				zoom: rank >= 28 ? 17 : (rank >= 26 ? 16 : (rank >= 18 ? 15 : 13)),
				exact: rank >= 28
			};
		});
	}

	function fromPhoton(data) {
		if (!data || !Array.isArray(data.features)) throw new Error('search');
		return data.features.map(function (f) {
			var p = f.properties || {};
			var c = (f.geometry && f.geometry.coordinates) || [];
			var title = String(p.name || p.street || '').trim();
			var type = String(p.type || '');
			return {
				lat: Number(c[1]), lng: Number(c[0]), title: title,
				sub: shortAddress([p.street, p.locality, p.district, p.city, p.state], title),
				zoom: type === 'house' ? 17 : (type === 'street' ? 16 : (type === 'district' || type === 'locality' ? 15 : 13)),
				exact: type === 'house'
			};
		});
	}

	function usable(list) {
		var seen = {};
		return list.filter(function (r) {
			var key = r.title + '|' + r.sub;
			if (!r.title || !isFinite(r.lat) || !isFinite(r.lng) || !inIran(r.lat, r.lng) || seen[key]) return false;
			seen[key] = true;
			return true;
		}).slice(0, SEARCH_SHOWN);
	}

	function loadLeaflet(js, css) {
		if (window.L && window.L.map) return Promise.resolve(window.L);
		if (leafletLoading) return leafletLoading;
		function tag(name, attrs) {
			return new Promise(function (resolve, reject) {
				var el = document.createElement(name);
				var timer = window.setTimeout(fail, 20000);
				function fail() {
					window.clearTimeout(timer);
					el.remove();
					reject(new Error('leaflet'));
				}
				Object.keys(attrs).forEach(function (k) { el.setAttribute(k, attrs[k]); });
				el.onload = function () { window.clearTimeout(timer); resolve(); };
				el.onerror = fail;
				document.head.appendChild(el);
			});
		}
		leafletLoading = Promise.all([tag('link', { rel: 'stylesheet', href: css }), tag('script', { src: js })])
			.then(function () {
				if (!window.L || !window.L.map) throw new Error('leaflet');
				return window.L;
			})
			.catch(function (err) {
				leafletLoading = null; /* the next opening tries again */
				throw err;
			});
		return leafletLoading;
	}

	/**
	 * @param {HTMLElement} dialog The dialog markup of the page ([data-mns-geo-dialog]).
	 * @return {{open: function(Object)}}
	 */
	window.MNSMapPicker = function (dialog) {
		function $(sel) { return dialog.querySelector(sel); }
		var host = $('[data-mns-geo-map]');
		var pin = $('[data-mns-geo-pin]');
		var meBtn = $('[data-mns-geo-me]');
		var statusEl = $('[data-mns-geo-status]');
		var confirmBtn = $('[data-mns-geo-confirm]');
		var loading = $('[data-mns-geo-loading]');
		var retryBtn = $('[data-mns-geo-retry]');
		var searchForm = $('[data-mns-geo-search]');
		var searchInput = $('[data-mns-geo-q]');
		var searchBtn = $('[data-mns-geo-go]');
		var resultsBox = $('[data-mns-geo-results]');
		var resultsNote = $('[data-mns-geo-results-note]');
		var resultsList = $('[data-mns-geo-results-list]');

		var map = null;
		var searchRun = 0;   /* an older search answer is ignored */
		var searching = '';  /* the query being looked up now */
		var aborter = null;
		var typeTimer = 0;
		var opts = null;
		var chosen = false;  /* the user has really picked something */
		var reading = null;  /* last device position { lat, lng, accuracy } */
		var note = '';       /* a message that stays until the user moves the map */
		var locating = false;
		var request = 0;     /* an older position answer is ignored */
		var tilesSeen = false;
		var tilesFailed = false;
		var mapFailed = false;
		var opener = null;
		var watchdog = 0;

		function centre() {
			if (map) {
				var c = map.getCenter().wrap();
				return { lat: c.lat, lng: c.lng };
			}
			return reading && reading.accuracy <= ROUGH_METRES ? { lat: reading.lat, lng: reading.lng } : null;
		}

		function paint() {
			var c = centre();
			var text = '';
			var ok = false;
			if (!map) {
				ok = chosen && !!c;
				text = mapFailed
					? (c ? 'نقشه بارگذاری نشد؛ موقعیت دستگاه شما آماده‌ی ثبت است.' : 'نقشه بارگذاری نشد. «موقعیت من» را بزنید یا دوباره تلاش کنید.')
					: '';
			} else if (!chosen) {
				text = 'جست‌وجو کنید، نقشه را جابه‌جا کنید یا «موقعیت من» را بزنید.';
			} else if (!c || !inIran(c.lat, c.lng)) {
				text = 'این نقطه خارج از ایران است.';
			} else if (map.getZoom() < MIN_ZOOM_TO_CONFIRM) {
				text = 'برای ثبت دقیق، نقشه را بزرگ‌تر کنید.';
			} else {
				ok = true;
				text = tilesFailed && !tilesSeen
					? 'تصویر نقشه بارگذاری نمی‌شود؛ فقط اگر از موقعیت مطمئنید تأیید کنید.'
					: 'سنجاق را روی درِ ساختمان تنظیم و تأیید کنید.';
			}
			if (locating) {
				ok = false;
				text = 'در حال گرفتن موقعیت…';
			} else if (note) {
				text = note;
			}
			statusEl.textContent = text;
			confirmBtn.disabled = !ok;
			meBtn.disabled = locating;
			meBtn.classList.toggle('is-busy', locating);
		}

		function userMoved() {
			chosen = true;
			note = '';
			if (locating) { /* the user is choosing by hand: a late position answer must not pull the map away */
				request++;
				locating = false;
				window.clearTimeout(watchdog);
			}
			paint();
		}

		/* ---- search ---- */
		function hideResults() {
			if (!resultsBox) return;
			resultsBox.hidden = true;
			resultsList.textContent = '';
			resultsNote.textContent = '';
		}
		function stopSearch() {
			window.clearTimeout(typeTimer);
			searchRun++;
			searching = '';
			if (aborter) aborter.abort();
			aborter = null;
			if (searchBtn) searchBtn.classList.remove('is-busy');
		}
		/* the list ends above the phone keyboard, so its last rows can be reached */
		function fitResults() {
			if (!resultsBox || resultsBox.hidden) return;
			resultsBox.style.maxHeight = '';
			var view = window.visualViewport;
			if (!view) return;
			var stage = resultsBox.parentNode.getBoundingClientRect();
			var room = Math.floor(view.offsetTop + view.height - stage.top);
			if (room >= 120 && room < stage.height) resultsBox.style.maxHeight = room + 'px';
		}
		function sayResults(message) {
			resultsList.textContent = '';
			resultsNote.textContent = message;
			resultsBox.hidden = false;
			fitResults();
		}
		function showSearch() {
			if (!searchForm) return;
			searchForm.hidden = mapFailed || !dialog.getAttribute('data-search');
			searchInput.disabled = !map;
			searchBtn.disabled = !map;
		}

		/* one request; `paced` ones are never closer than SEARCH_GAP to each other */
		function ask(url, parse, mine, paced) {
			var wait = paced ? Math.max(0, lastSearchAt + SEARCH_GAP - Date.now()) : 0;
			return new Promise(function (resolve) { window.setTimeout(resolve, wait); }).then(function () {
				if (mine !== searchRun) throw new Error('stale');
				if (paced) lastSearchAt = Date.now();
				aborter = window.AbortController ? new window.AbortController() : null;
				var current = aborter;
				var timer = window.setTimeout(function () { if (current) current.abort(); }, SEARCH_WAIT);
				return window.fetch(url, {
					credentials: 'omit',
					referrerPolicy: 'strict-origin-when-cross-origin',
					signal: current ? current.signal : undefined
				}).then(function (res) {
					if (!res.ok) throw new Error('search');
					return res.json();
				}).then(function (data) {
					window.clearTimeout(timer);
					return usable(parse(data));
				}, function (err) {
					window.clearTimeout(timer);
					throw err;
				});
			});
		}

		/* the service that allows search-as-you-type: all of Iran, nearest to the map first */
		function askLive(query, mine) {
			var url = dialog.getAttribute('data-search-backup');
			var at = map.getCenter().wrap();
			return ask(url + (url.indexOf('?') < 0 ? '?' : '&') + 'limit=' + SEARCH_SHOWN + '&bbox=' + IRAN.minLng + ',' + IRAN.minLat + ',' + IRAN.maxLng + ',' + IRAN.maxLat +
				'&lat=' + at.lat.toFixed(4) + '&lon=' + at.lng.toFixed(4) + '&q=' + encodeURIComponent(query), fromPhoton, mine, false);
		}
		/* answers that name the chosen city come first */
		function cityFirst(list, city) {
			if (!city) return list;
			function here(item) { return item.sub.indexOf(city) > -1 || item.title.indexOf(city) > -1; }
			return list.filter(here).concat(list.filter(function (item) { return !here(item); }));
		}

		/* first inside the chosen city, then anywhere in Iran, then the backup service */
		function lookUp(query, city, mine) {
			var main = dialog.getAttribute('data-search');
			var backup = dialog.getAttribute('data-search-backup');
			var c = map.getCenter().wrap();
			var box = [c.lng - 0.4, c.lat + 0.3, c.lng + 0.4, c.lat - 0.3].map(function (n) { return n.toFixed(4); }).join(',');
			function nominatim(text, near) {
				var url = main + (main.indexOf('?') < 0 ? '?' : '&') + 'format=jsonv2&limit=' + SEARCH_SHOWN + '&countrycodes=ir&accept-language=fa&q=' + encodeURIComponent(text);
				if (near) url += '&viewbox=' + box;
				return function () { return ask(url, fromNominatim, mine, true); };
			}
			var steps = [];
			if (city && query.indexOf(city) < 0) steps.push(nominatim(query + '، ' + city, false));
			steps.push(nominatim(query, true));
			if (backup) steps.push(function () { return askLive(query, mine); });
			var answered = false;
			var broken = false; /* the main service failed: go straight to the backup */
			function next(i) {
				if (i >= steps.length) {
					if (answered) return Promise.resolve([]);
					return Promise.reject(new Error('search'));
				}
				if (broken && backup && i < steps.length - 1) return next(i + 1);
				return steps[i]().then(function (list) {
					answered = true;
					return list.length ? list : next(i + 1);
				}, function (err) {
					if (mine !== searchRun) throw err;
					broken = true;
					return next(i + 1);
				});
			}
			return next(0);
		}

		function pick(item) {
			request++; /* a position answer still on the way must not pull the map away */
			locating = false;
			window.clearTimeout(watchdog);
			stopSearch();
			hideResults();
			searchInput.blur();
			chosen = item.exact;
			note = item.exact ? '' : 'نقشه به «' + item.title + '» رفت. سنجاق را روی درِ ساختمان بگذارید.';
			map.setView([item.lat, item.lng], item.zoom, { animate: false });
			paint();
		}

		function listResults(list, nothing) {
			if (!list.length) {
				sayResults(nothing || 'چیزی پیدا نشد. نام خیابان، میدان یا محله را کوتاه‌تر بنویسید.');
				return;
			}
			resultsList.textContent = '';
			resultsNote.textContent = '';
			list.forEach(function (item) {
				var li = document.createElement('li');
				var btn = document.createElement('button');
				var title = document.createElement('strong');
				var sub = document.createElement('small');
				btn.type = 'button';
				btn.className = 'mns-geo__result';
				title.textContent = item.title;
				sub.textContent = item.sub;
				btn.appendChild(title);
				if (item.sub) btn.appendChild(sub);
				btn.addEventListener('click', function () { pick(item); });
				li.appendChild(btn);
				resultsList.appendChild(li);
			});
			resultsBox.hidden = false;
			resultsList.scrollTop = 0;
			fitResults();
		}

		/* `live`: while typing (quiet, keyboard stays); otherwise the user pressed «جست‌وجو» */
		function runSearch(live) {
			if (!map) return;
			var query = cleanQuery(searchInput.value);
			if (query.length < TYPE_MIN) {
				stopSearch();
				if (live) hideResults();
				else sayResults('نام خیابان، میدان یا محله را بنویسید.');
				return;
			}
			if (live && !dialog.getAttribute('data-search-backup')) return;
			var city = cleanQuery(opts.city);
			var key = (live ? 'live|' : 'full|') + query + '|' + city;
			if (key === searching) return;
			stopSearch();
			if (!live) searchInput.blur(); /* closes the phone keyboard so the answers can be seen */
			if (searchCache[key]) {
				listResults(searchCache[key]);
				return;
			}
			var mine = searchRun;
			searching = key;
			searchBtn.classList.add('is-busy'); /* stays pressable: a new query replaces this one */
			/* while typing, the previous answers stay until the new ones arrive */
			if (!live || resultsBox.hidden || !resultsList.firstChild) sayResults('در حال جست‌وجو…');
			(live ? askLive(query, mine) : lookUp(query, city, mine)).then(function (list) {
				if (mine !== searchRun || dialog.hidden) return;
				if (live) list = cityFirst(list, city);
				if (list.length) searchCache[key] = list;
				stopSearch();
				listResults(list, live ? 'هنوز چیزی پیدا نشده. ادامه دهید یا دکمه‌ی «جست‌وجو» را بزنید.' : '');
			}, function () {
				if (mine !== searchRun || dialog.hidden) return;
				stopSearch();
				sayResults(live
					? 'پاسخی نیامد. دکمه‌ی «جست‌وجو» را بزنید.'
					: 'جست‌وجو الان در دسترس نیست. دوباره بزنید یا نقطه را روی نقشه انتخاب کنید.');
			});
		}

		function showReading() {
			if (!map || !reading) return;
			map.setView([reading.lat, reading.lng], reading.accuracy > ROUGH_METRES ? 14 : (reading.accuracy > 300 ? 16 : 17), { animate: false });
		}

		function locate() {
			if (!navigator.geolocation || window.isSecureContext === false) {
				note = 'این مرورگر موقعیت‌یابی ندارد؛ نقطه را روی نقشه انتخاب کنید.';
				paint();
				return;
			}
			var mine = ++request;
			locating = true;
			note = '';
			paint();
			function stale() { return mine !== request || dialog.hidden; }
			function done() {
				locating = false;
				window.clearTimeout(watchdog);
			}
			function success(pos) {
				if (stale()) return;
				done();
				var lat = pos.coords.latitude;
				var lng = pos.coords.longitude;
				var accuracy = Math.round(pos.coords.accuracy || 0);
				if (!inIran(lat, lng)) {
					note = 'موقعیت دریافتی خارج از ایران است. فیلترشکن را خاموش کنید یا نقطه را روی نقشه انتخاب کنید.';
					paint();
					return;
				}
				reading = { lat: lat, lng: lng, accuracy: accuracy };
				chosen = accuracy <= ROUGH_METRES;
				if (accuracy > ROUGH_METRES) {
					note = 'موقعیت دریافتی تقریبی است (حدود ' + fa(Math.round(accuracy / 1000)) + ' کیلومتر). سنجاق را روی خانه بگذارید.';
				} else if (accuracy > 100) {
					note = 'دقت موقعیت حدود ' + fa(accuracy) + ' متر است؛ سنجاق را دقیق کنید و تأیید کنید.';
				}
				showReading();
				paint();
			}
			function attempt(precise) {
				navigator.geolocation.getCurrentPosition(success, function (err) {
					if (stale()) return;
					if (precise && err && err.code !== 1) { /* no satellite fix indoors: take the network position */
						attempt(false);
						return;
					}
					done();
					note = err && err.code === 1
						? 'اجازه‌ی دسترسی به موقعیت داده نشد. از تنظیمات مرورگر اجازه دهید یا نقطه را روی نقشه انتخاب کنید.'
						: 'موقعیت پیدا نشد. مکان‌یاب (GPS) دستگاه را روشن کنید یا نقطه را روی نقشه انتخاب کنید.';
					paint();
				}, { enableHighAccuracy: precise, timeout: precise ? 12000 : 10000, maximumAge: precise ? 0 : 60000 });
			}
			/* some browsers never answer when the permission question is dismissed */
			watchdog = window.setTimeout(function () {
				if (stale() || !locating) return;
				locating = false;
				note = 'پاسخی از موقعیت‌یاب نیامد. دوباره بزنید یا نقطه را روی نقشه انتخاب کنید.';
				paint();
			}, 30000);
			attempt(true);
		}

		function buildMap(L) {
			map = L.map(host, {
				center: opts.center,
				zoom: opts.zoom,
				minZoom: 5,
				maxZoom: 19,
				scrollWheelZoom: 'center',
				doubleClickZoom: 'center',
				touchZoom: 'center',
				maxBounds: [[IRAN.minLat - 3, IRAN.minLng - 3], [IRAN.maxLat + 3, IRAN.maxLng + 3]],
				maxBoundsViscosity: 0.8
			});
			map.attributionControl.setPrefix(false);
			L.tileLayer(dialog.getAttribute('data-tiles'), { maxZoom: 19, attribution: dialog.getAttribute('data-attribution') })
				.on('tileload', function () {
					tilesSeen = true;
					if (tilesFailed) paint();
				})
				.on('tileerror', function () {
					tilesFailed = true;
					paint();
				})
				.addTo(map);
			map.on('dragstart', function () {
				hideResults();
				userMoved();
			});
			map.on('click', function (e) {
				if (resultsBox && !resultsBox.hidden) { /* the first tap beside an open list only closes it */
					stopSearch();
					hideResults();
					return;
				}
				map.panTo(e.latlng, { animate: false });
				userMoved();
			});
			map.on('moveend zoomend', paint);
			host.addEventListener('keydown', function (e) {
				if (/^Arrow/.test(e.key)) userMoved();
			});
			if (window.ResizeObserver) {
				new window.ResizeObserver(function () {
					if (!dialog.hidden) map.invalidateSize();
				}).observe(host);
			}
		}

		function showMap() {
			mapFailed = false;
			retryBtn.hidden = true;
			loading.hidden = !!map;
			pin.hidden = !map;
			showSearch();
			paint();
			loadLeaflet(dialog.getAttribute('data-leaflet-js'), dialog.getAttribute('data-leaflet-css'))
				.then(function (L) {
					if (dialog.hidden) return;
					if (!map) buildMap(L);
					loading.hidden = true;
					pin.hidden = false;
					map.invalidateSize();
					if (reading) showReading();
					else if (opts.point) map.setView([opts.point.lat, opts.point.lng], 17, { animate: false });
					else map.setView(opts.center, opts.zoom, { animate: false });
					showSearch();
					/* once more after the dialog has its final size */
					window.setTimeout(function () {
						if (!dialog.hidden) map.invalidateSize();
					}, 350);
					paint();
				})
				.catch(function () {
					mapFailed = true;
					loading.hidden = true;
					retryBtn.hidden = false;
					showSearch();
					paint();
				});
		}

		function close() {
			stopSearch();
			hideResults();
			request++;
			locating = false;
			window.clearTimeout(watchdog);
			dialog.setAttribute('hidden', '');
			if (!document.querySelector('.mns-dialog:not([hidden])')) document.documentElement.classList.remove('mns-drawer-open');
			if (opener && opener.focus) opener.focus({ preventScroll: true });
		}

		Array.prototype.forEach.call(dialog.querySelectorAll('[data-mns-geo-cancel]'), function (btn) {
			btn.addEventListener('click', close);
		});
		meBtn.addEventListener('click', function () {
			stopSearch();
			hideResults();
			locate();
		});
		if (searchForm) {
			searchForm.addEventListener('submit', function (e) {
				e.preventDefault();
				runSearch(false);
			});
			searchInput.addEventListener('input', function () {
				window.clearTimeout(typeTimer);
				if (cleanQuery(searchInput.value).length < TYPE_MIN) {
					stopSearch();
					hideResults();
					return;
				}
				typeTimer = window.setTimeout(function () {
					if (!dialog.hidden) runSearch(true);
				}, TYPE_PAUSE);
			});
			if (window.visualViewport) window.visualViewport.addEventListener('resize', fitResults);
			searchForm.parentNode.addEventListener('keydown', function (e) {
				if (e.key !== 'Escape' || resultsBox.hidden) return;
				e.stopPropagation(); /* the first Escape closes the list, the next one the dialog */
				stopSearch();
				hideResults();
				searchInput.focus();
			});
		}
		retryBtn.addEventListener('click', showMap);
		confirmBtn.addEventListener('click', function () {
			var c = centre();
			if (confirmBtn.disabled || !c || !inIran(c.lat, c.lng)) return;
			var done = opts.onConfirm;
			close();
			done({ lat: Math.round(c.lat * 1e6) / 1e6, lng: Math.round(c.lng * 1e6) / 1e6 });
		});

		return {
			/**
			 * @param {{center: number[], zoom: number, city: string, point: ?{lat:number,lng:number}, locate: boolean,
			 *          onConfirm: function({lat:number,lng:number})}} options
			 */
			open: function (options) {
				opts = options;
				opener = document.activeElement;
				chosen = !!options.point;
				reading = null;
				note = '';
				locating = false;
				tilesFailed = false;
				request++;
				stopSearch();
				hideResults();
				if (searchInput) searchInput.value = '';
				dialog.removeAttribute('hidden');
				document.documentElement.classList.add('mns-drawer-open');
				var panel = dialog.querySelector('.mns-dialog__panel');
				if (panel) panel.focus({ preventScroll: true });
				showMap();
				if (options.locate) locate();
			}
		};
	};
}());
