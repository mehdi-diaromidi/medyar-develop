/* Medyar Nursing Services — admin (ARP-standard, no deps). */
( function () {
	'use strict';

	var FA = '۰۱۲۳۴۵۶۷۸۹';
	var cfg = window.mnsAdmin || {};

	function toEn( value ) {
		return String( value ).replace( /[۰-۹]/g, function ( d ) {
			return FA.indexOf( d );
		} ).replace( /[٠-٩]/g, function ( d ) {
			return '٠١٢٣٤٥٦٧٨٩'.indexOf( d );
		} );
	}

	function group( digits ) {
		return digits.replace( /\B(?=(\d{3})+(?!\d))/g, ',' );
	}

	function each( selector, fn ) {
		Array.prototype.forEach.call( document.querySelectorAll( selector ), fn );
	}

	function fillSelect( select, items, valueKey, labelKey, selected ) {
		if ( ! select ) {
			return;
		}
		var html = '';
		items.forEach( function ( item ) {
			var val = String( item[ valueKey ] );
			var lab = String( item[ labelKey ] );
			html += '<option value="' + val.replace( /"/g, '&quot;' ) + '"' +
				( String( selected ) === val ? ' selected' : '' ) + '>' + lab + '</option>';
		} );
		select.innerHTML = html;
	}

	function initLocations() {
		var root = document.querySelector( '[data-mns-locations]' );
		if ( ! root || ! cfg.locations || ! cfg.locations.provinces ) {
			return;
		}
		var provSel = root.querySelector( '[data-mns-prov]' );
		var citySel = root.querySelector( '[data-mns-city]' );
		var distSel = root.querySelector( '[data-mns-dist]' );
		if ( ! provSel || ! citySel || ! distSel ) {
			return;
		}

		var provinces = cfg.locations.provinces;

		function currentProv() {
			for ( var i = 0; i < provinces.length; i++ ) {
				if ( provinces[ i ].code === provSel.value ) {
					return provinces[ i ];
				}
			}
			return provinces[ 0 ] || null;
		}

		function currentCity( prov ) {
			if ( ! prov ) {
				return null;
			}
			var id = parseInt( citySel.value, 10 ) || 0;
			for ( var i = 0; i < prov.cities.length; i++ ) {
				if ( prov.cities[ i ].id === id ) {
					return prov.cities[ i ];
				}
			}
			return prov.cities[ 0 ] || null;
		}

		function syncCities() {
			var prov = currentProv();
			var cities = prov ? prov.cities : [];
			fillSelect( citySel, cities, 'id', 'name', cities[ 0 ] ? cities[ 0 ].id : 0 );
			syncDistricts();
		}

		function syncDistricts() {
			var prov = currentProv();
			var city = currentCity( prov );
			var dists = city && city.districts ? city.districts : [];
			if ( ! dists.length ) {
				distSel.innerHTML = '<option value="0">بدون منطقه</option>';
				distSel.disabled = true;
				return;
			}
			distSel.disabled = false;
			fillSelect( distSel, dists, 'no', 'label', dists[ 0 ].no );
		}

		provSel.addEventListener( 'change', syncCities );
		citySel.addEventListener( 'change', syncDistricts );

		if ( ! provSel.options.length ) {
			fillSelect( provSel, provinces, 'code', 'name', provinces[ 0 ] ? provinces[ 0 ].code : '' );
		}
		syncCities();
	}

	function initSuggestPicks() {
		each( '[data-mns-pick-nurse]', function ( btn ) {
			btn.addEventListener( 'click', function () {
				var form = btn.closest( 'tr' ) && btn.closest( 'tr' ).querySelector( 'form.mns-assign-form' );
				var id = btn.getAttribute( 'data-mns-pick-nurse' );
				if ( ! form || ! id ) {
					return;
				}
				var input = form.querySelector( '[name="nurse_id"]' );
				if ( input ) {
					input.value = id;
					if ( input.tagName === 'SELECT' ) {
						input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
					}
				}
			} );
		} );
	}

	function ensureConfirmDialog() {
		var dlg = document.getElementById( 'mns-confirm-dialog' );
		if ( dlg ) {
			return dlg;
		}
		dlg = document.createElement( 'dialog' );
		dlg.id = 'mns-confirm-dialog';
		dlg.className = 'mns-confirm-dialog';
		dlg.setAttribute( 'aria-labelledby', 'mns-confirm-title' );
		dlg.innerHTML =
			'<form method="dialog" class="mns-confirm-dialog__box">' +
			'<h2 id="mns-confirm-title" class="mns-confirm-dialog__title">تأیید</h2>' +
			'<p class="mns-confirm-dialog__msg" id="mns-confirm-msg"></p>' +
			'<div class="mns-confirm-dialog__actions">' +
			'<button type="submit" value="cancel" class="button">انصراف</button>' +
			'<button type="submit" value="ok" class="button button-primary" id="mns-confirm-ok">تأیید</button>' +
			'</div></form>';
		document.body.appendChild( dlg );
		return dlg;
	}

	function askConfirm( message, onOk ) {
		var dlg = ensureConfirmDialog();
		var msg = dlg.querySelector( '#mns-confirm-msg' );
		if ( msg ) {
			msg.textContent = message || 'این کار را تأیید می‌کنید؟';
		}
		if ( typeof dlg.showModal === 'function' ) {
			dlg.showModal();
			dlg.addEventListener( 'close', function onClose() {
				dlg.removeEventListener( 'close', onClose );
				if ( 'ok' === dlg.returnValue && typeof onOk === 'function' ) {
					onOk();
				}
			} );
			return;
		}
		if ( window.confirm( message ) && typeof onOk === 'function' ) {
			onOk();
		}
	}

	/**
	 * Searchable nurse picker. Nurses JSON once per page via data-nurses / mnsAdmin.nurses.
	 */
	function MNS_Nurse_Picker( root ) {
		if ( ! root || root.getAttribute( 'data-mns-picker-ready' ) ) {
			return;
		}
		root.setAttribute( 'data-mns-picker-ready', '1' );
		var input = root.querySelector( '[data-mns-picker-input]' );
		var hidden = root.querySelector( 'input[type="hidden"][name]' );
		var list = root.querySelector( '[data-mns-picker-list]' );
		var nurses = [];
		try {
			var raw = root.getAttribute( 'data-nurses' );
			nurses = raw ? JSON.parse( raw ) : ( cfg.nurses || [] );
		} catch ( err ) {
			nurses = cfg.nurses || [];
		}
		if ( ! input || ! hidden || ! list ) {
			return;
		}

		function render( q ) {
			var qq = String( q || '' ).trim().toLowerCase();
			var html = '';
			var n = 0;
			nurses.forEach( function ( row ) {
				var name = String( row.name || '' );
				if ( qq && name.toLowerCase().indexOf( qq ) < 0 && String( row.id ).indexOf( qq ) < 0 ) {
					return;
				}
				if ( n >= 40 ) {
					return;
				}
				n++;
				html += '<button type="button" class="mns-picker-item" data-id="' + String( row.id ) + '" data-name="' +
					name.replace( /"/g, '&quot;' ) + '">' + name + '</button>';
			} );
			list.innerHTML = html || '<span class="mns-muted">پرستاری یافت نشد</span>';
			list.hidden = false;
		}

		input.addEventListener( 'focus', function () {
			render( input.value );
		} );
		input.addEventListener( 'input', function () {
			hidden.value = '0';
			render( input.value );
		} );
		list.addEventListener( 'click', function ( e ) {
			var btn = e.target.closest && e.target.closest( '.mns-picker-item' );
			if ( ! btn ) {
				return;
			}
			hidden.value = btn.getAttribute( 'data-id' ) || '0';
			input.value = btn.getAttribute( 'data-name' ) || '';
			list.hidden = true;
			root.dispatchEvent( new CustomEvent( 'mns-nurse-picked', { bubbles: true, detail: { id: hidden.value } } ) );
		} );
		document.addEventListener( 'click', function ( e ) {
			if ( ! root.contains( e.target ) ) {
				list.hidden = true;
			}
		} );
	}

	window.MNS_Nurse_Picker = MNS_Nurse_Picker;

	document.addEventListener( 'click', function ( e ) {
		var mnsConfirm = e.target.closest && e.target.closest( '[data-mns-confirm]' );
		if ( mnsConfirm ) {
			e.preventDefault();
			var msg = mnsConfirm.getAttribute( 'data-mns-confirm' ) || 'این کار را تأیید می‌کنید؟';
			askConfirm( msg, function () {
				if ( mnsConfirm.tagName === 'A' && mnsConfirm.href ) {
					window.location.href = mnsConfirm.href;
					return;
				}
				var form = mnsConfirm.form || mnsConfirm.closest( 'form' );
				if ( form ) {
					if ( form.requestSubmit ) {
						form.requestSubmit( mnsConfirm.tagName === 'BUTTON' ? mnsConfirm : undefined );
					} else {
						form.submit();
					}
				}
			} );
			return;
		}

		var el = e.target.closest && e.target.closest( '[data-confirm]' );
		if ( el ) {
			e.preventDefault();
			askConfirm( el.getAttribute( 'data-confirm' ) || '', function () {
				if ( el.tagName === 'A' && el.href ) {
					window.location.href = el.href;
					return;
				}
				var form = el.form || el.closest( 'form' );
				if ( form ) {
					form.submit();
				}
			} );
			return;
		}

		var copy = e.target.closest && ( e.target.closest( '[data-copy]' ) || e.target.closest( '.mns-copy' ) );
		if ( copy && navigator.clipboard ) {
			navigator.clipboard.writeText( copy.getAttribute( 'data-copy' ) || '' ).then( function () {
				var label = copy.textContent;
				copy.textContent = 'کپی شد';
				var live = document.getElementById( 'mns-admin-live' );
				if ( live ) {
					live.textContent = 'کپی شد';
				}
				setTimeout( function () {
					copy.textContent = label;
				}, 1400 );
			} );
		}
	} );

	document.addEventListener( 'input', function ( e ) {
		var input = e.target;
		if ( ! input.matches || ! input.matches( '.mns-money' ) ) {
			return;
		}
		var raw = input.value;
		var caret = typeof input.selectionStart === 'number' ? input.selectionStart : raw.length;
		var digitsBefore = toEn( raw.slice( 0, caret ) ).replace( /\D/g, '' ).length;
		var digits = toEn( raw ).replace( /\D/g, '' ).replace( /^0+(?=\d)/, '' );
		var formatted = digits ? group( digits ) : '';
		if ( formatted === raw ) {
			return;
		}
		input.value = formatted;
		if ( typeof input.setSelectionRange !== 'function' ) {
			return;
		}
		var pos = 0;
		var seen = 0;
		while ( pos < formatted.length && seen < digitsBefore ) {
			if ( /\d/.test( formatted.charAt( pos ) ) ) {
				seen++;
			}
			pos++;
		}
		try {
			input.setSelectionRange( pos, pos );
		} catch ( err ) { /* ignore */ }
	} );

	document.addEventListener( 'change', function ( e ) {
		var select = e.target;
		if ( ! select.matches || ! select.matches( '.mns-autosubmit' ) || ! select.form ) {
			return;
		}
		if ( select.form.requestSubmit ) {
			select.form.requestSubmit();
		} else {
			select.form.submit();
		}
	} );

	document.addEventListener( 'submit', function ( e ) {
		var form = e.target;
		if ( e.defaultPrevented || ! form.closest || ! form.closest( '.mns-wrap' ) || form.querySelector( '[name="mns_dl"]' ) ) {
			return;
		}
		var submitter = e.submitter;
		if ( submitter && 'post' === ( form.getAttribute( 'method' ) || 'get' ).toLowerCase() ) {
			setTimeout( function () {
				submitter.disabled = true;
			}, 0 );
		}
	} );

	window.addEventListener( 'pageshow', function ( e ) {
		if ( e.persisted ) {
			each( '.mns-wrap [type="submit"]:disabled', function ( btn ) {
				btn.disabled = false;
			} );
		}
	} );

	function initAssignBoard() {
		var board = document.querySelector( '[data-mns-assign-board]' );
		if ( ! board ) {
			return;
		}
		board.addEventListener( 'click', function ( e ) {
			var pick = e.target.closest && e.target.closest( '[data-mns-focus-nurse-picker]' );
			if ( ! pick ) {
				return;
			}
			var inp = board.querySelector( '[data-mns-picker-input]' );
			if ( inp ) {
				inp.focus();
				inp.scrollIntoView( { block: 'nearest' } );
			}
		} );
		var mainForm = board.querySelector( '[data-mns-assign-main]' );
		var ctxBody = board.querySelector( '[data-mns-assign-context-body]' );
		var ajaxUrl = cfg.ajaxUrl || ( typeof window.ajaxurl === 'string' ? window.ajaxurl : '' );
		if ( ! mainForm || ! ajaxUrl || ! window.fetch ) {
			return;
		}

		mainForm.addEventListener( 'submit', function ( e ) {
			var nurseInput = mainForm.querySelector( 'input[name="nurse_id"]' );
			var nurseId = nurseInput ? parseInt( nurseInput.value, 10 ) : 0;
			if ( ! nurseId ) {
				return;
			}
			e.preventDefault();
			var fd = new FormData( mainForm );
			fd.set( 'action', 'mns_assign_board' );
			fd.set( 'nonce', cfg.assignNonce || '' );
			var submitBtn = mainForm.querySelector( '[type="submit"]' );
			if ( submitBtn ) {
				submitBtn.disabled = true;
			}
			fetch( ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' } )
				.then( function ( r ) { return r.json(); } )
				.then( function ( payload ) {
					if ( ! payload || ! payload.success ) {
						var msg = payload && payload.data && payload.data.message ? payload.data.message : 'خطا در تخصیص';
						window.alert( msg );
						return;
					}
					var data = payload.data || {};
					var removed = data.removed_oid;
					if ( removed ) {
						var row = board.querySelector( '[data-mns-queue-link][data-oid="' + removed + '"]' );
						if ( row && row.parentElement ) {
							row.parentElement.remove();
						}
					}
					if ( data.context_html && ctxBody ) {
						ctxBody.innerHTML = data.context_html;
						each( '[data-mns-nurse-picker]', function ( root ) {
							root.removeAttribute( 'data-mns-picker-ready' );
							MNS_Nurse_Picker( root );
						} );
					}
					var live = document.getElementById( 'mns-admin-live' );
					if ( live && data.message ) {
						live.textContent = data.message;
					}
					if ( data.next_oid ) {
						var links = board.querySelectorAll( '[data-mns-queue-link]' );
						Array.prototype.forEach.call( links, function ( a ) {
							a.parentElement.classList.toggle( 'is-active', a.getAttribute( 'data-oid' ) === String( data.next_oid ) );
						} );
					}
				} )
				.catch( function () {
					mainForm.removeAttribute( 'data-no-ajax' );
					if ( mainForm.requestSubmit ) {
						mainForm.requestSubmit();
					} else {
						mainForm.submit();
					}
				} )
				.finally( function () {
					if ( submitBtn ) {
						submitBtn.disabled = false;
					}
				} );
		} );
	}

	function faMoney( n ) {
		return String( n ).replace( /\B(?=(\d{3})+(?!\d))/g, ',' );
	}

	function initManualOrder() {
		var form = document.querySelector( '[data-mns-manual-order]' );
		if ( ! form ) {
			return;
		}
		var cats = [];
		try {
			cats = JSON.parse( form.getAttribute( 'data-mns-categories' ) || '[]' );
		} catch ( err ) {
			cats = [];
		}
		var catSel = form.querySelector( '[data-mns-category]' );
		var primaryWrap = form.querySelector( '[data-mns-primary-svcs]' );
		var extraWrap = form.querySelector( '[data-mns-extra-groups]' );
		var extrasShell = form.querySelector( '[data-mns-extras-wrap]' );
		var extraSearch = form.querySelector( '[data-mns-extra-search]' );
		var priceEl = form.querySelector( '[data-mns-price-range]' );
		var rxRow = form.querySelector( '[data-mns-rx-row]' );
		var shiftRow = form.querySelector( '[data-mns-shift-row]' );
		var manualNote = form.querySelector( '[data-mns-manual-assign-note]' );
		var restBase = form.getAttribute( 'data-mns-rest' ) || '';
		var nonce = form.getAttribute( 'data-mns-nonce' ) || '';
		var distHidden = form.querySelector( '[data-mns-dist-value]' );
		var distSelect = form.querySelector( '[data-mns-dist]' );
		var distCards = form.querySelector( '[data-mns-dist-cards]' );
		var distSelectWrap = form.querySelector( '[data-mns-dist-select-wrap]' );
		var a13Msg = form.querySelector( '[data-mns-a13-msg]' );
		var forceWrap = form.querySelector( '[data-mns-force-wrap]' );
		var slotsRoot = form.querySelector( '[data-mns-slots]' );

		function catBySlug( slug ) {
			for ( var i = 0; i < cats.length; i++ ) {
				if ( String( cats[ i ].slug ) === String( slug ) ) {
					return cats[ i ];
				}
			}
			return cats[ 0 ] || null;
		}

		function renderServices() {
			if ( ! catSel || ! primaryWrap || ! extraWrap ) {
				return;
			}
			var cat = catBySlug( catSel.value );
			var ph = '';
			var eh = '';
			var manual = cat && cat.manual_assign;
			if ( manualNote ) {
				manualNote.hidden = ! manual;
			}
			if ( shiftRow ) {
				shiftRow.hidden = ! manual;
			}
			var extraCount = 0;
			if ( cat && cat.services ) {
				cat.services.forEach( function ( svc, idx ) {
					var id = String( svc.id );
					ph += '<label><input type="checkbox" name="primary_services[]" value="' + id + '" data-price-from="' + svc.price_from + '" data-price-to="' + svc.price_to + '" data-requires-rx="' + ( svc.requires_rx ? '1' : '0' ) + '"' + ( idx === 0 ? ' checked' : '' ) + ' /> ' +
						svc.name + ' <span class="mns-muted">(' + faMoney( svc.price_from ) + '–' + faMoney( svc.price_to ) + ')</span></label>';
				} );
				cats.forEach( function ( oc ) {
					if ( String( oc.slug ) === String( cat.slug ) ) {
						return;
					}
					var block = '';
					( oc.services || [] ).forEach( function ( svc ) {
						extraCount++;
						block += '<label data-mns-extra-item data-search-text="' + ( svc.name + ' ' + oc.label ).replace( /"/g, '' ) + '"><input type="checkbox" name="extra_services[]" value="' + String( svc.id ) + '" data-price-from="' + svc.price_from + '" data-price-to="' + svc.price_to + '" data-requires-rx="' + ( svc.requires_rx ? '1' : '0' ) + '" /> ' +
							svc.name + ' <span class="mns-muted">(' + faMoney( svc.price_from ) + '–' + faMoney( svc.price_to ) + ')</span></label>';
					} );
					if ( block ) {
						eh += '<details class="mns-manual-extra-cat" open data-mns-extra-cat><summary><span>' + oc.label + '</span> <span class="mns-muted" data-mns-extra-count>۰</span></summary><div class="mns-manual-svc-list mns-manual-svc-list--extra">' + block + '</div></details>';
					}
				} );
			}
			primaryWrap.innerHTML = ph;
			if ( extraWrap ) {
				extraWrap.innerHTML = eh;
			}
			if ( extrasShell ) {
				extrasShell.hidden = extraCount <= 0;
			}
			updateExtraCounts();
			updatePrice();
			updateRxRow();
			queueA13();
		}

		function a13Fallback( st ) {
			if ( st === 'green' ) {
				return 'پرستار برای این زمان موجود است.';
			}
			if ( st === 'yellow' ) {
				return 'ظرفیت محدود است؛ می‌توانید با «اجبار ثبت» ادامه دهید.';
			}
			if ( st === 'manual' ) {
				return 'این خدمت با هماهنگی پشتیبانی تخصیص می‌یابد.';
			}
			return 'پرستار موجود نیست؛ می‌توانید با «اجبار ثبت» ثبت کنید.';
		}

		function updateExtraCounts() {
			if ( ! extraWrap ) {
				return;
			}
			extraWrap.querySelectorAll( '[data-mns-extra-cat]' ).forEach( function ( det ) {
				var n = det.querySelectorAll( 'input[name="extra_services[]"]:checked' ).length;
				var badge = det.querySelector( '[data-mns-extra-count]' );
				if ( badge ) {
					badge.textContent = String( n );
				}
			} );
		}

		function filterExtraItems() {
			if ( ! extraWrap || ! extraSearch ) {
				return;
			}
			var q = ( extraSearch.value || '' ).trim().toLowerCase();
			extraWrap.querySelectorAll( '[data-mns-extra-item]' ).forEach( function ( lab ) {
				var hay = ( lab.getAttribute( 'data-search-text' ) || lab.textContent || '' ).toLowerCase();
				lab.hidden = q !== '' && hay.indexOf( q ) < 0;
			} );
		}

		function selectedServiceIds() {
			var ids = [];
			form.querySelectorAll( 'input[name="primary_services[]"]:checked, input[name="extra_services[]"]:checked' ).forEach( function ( el ) {
				ids.push( parseInt( el.value, 10 ) );
			} );
			return ids;
		}

		function updatePrice() {
			if ( ! priceEl ) {
				return;
			}
			var min = 0;
			var max = 0;
			form.querySelectorAll( 'input[name="primary_services[]"]:checked, input[name="extra_services[]"]:checked' ).forEach( function ( el ) {
				min += parseInt( el.getAttribute( 'data-price-from' ) || '0', 10 );
				max += parseInt( el.getAttribute( 'data-price-to' ) || '0', 10 );
			} );
			priceEl.textContent = min ? ( faMoney( min ) + ' تا ' + faMoney( max ) + ' تومان' ) : '—';
		}

		function updateRxRow() {
			if ( ! rxRow ) {
				return;
			}
			var need = false;
			form.querySelectorAll( 'input[name="primary_services[]"]:checked, input[name="extra_services[]"]:checked' ).forEach( function ( el ) {
				if ( el.getAttribute( 'data-requires-rx' ) === '1' ) {
					need = true;
				}
			} );
			rxRow.hidden = ! need;
		}

		function syncDistrictToHidden() {
			if ( ! distHidden ) {
				return;
			}
			if ( distSelect && ! distSelect.disabled ) {
				distHidden.value = distSelect.value || '0';
			}
		}

		function maybeDistrictCards() {
			if ( ! distCards || ! distSelect ) {
				return;
			}
			var citySel = form.querySelector( '[data-mns-city]' );
			var provSel = form.querySelector( '[data-mns-prov]' );
			var isTeh = false;
			if ( citySel && provSel && provSel.value === 'THR' ) {
				var opt = citySel.options[ citySel.selectedIndex ];
				isTeh = opt && opt.textContent.indexOf( 'تهران' ) >= 0;
			}
			if ( ! isTeh ) {
				distCards.hidden = true;
				if ( distSelectWrap ) {
					distSelectWrap.hidden = false;
				}
				syncDistrictToHidden();
				return;
			}
			distCards.hidden = false;
			if ( distSelectWrap ) {
				distSelectWrap.hidden = true;
			}
			var html = '';
			for ( var i = 0; i < distSelect.options.length; i++ ) {
				var o = distSelect.options[ i ];
				if ( ! o.value || o.value === '0' ) {
					continue;
				}
				html += '<button type="button" class="mns-dist-card" data-dist="' + o.value + '">' + o.textContent + '</button>';
			}
			distCards.innerHTML = html;
			var cur = parseInt( distHidden.value || '0', 10 );
			distCards.querySelectorAll( '.mns-dist-card' ).forEach( function ( btn ) {
				if ( parseInt( btn.getAttribute( 'data-dist' ), 10 ) === cur ) {
					btn.classList.add( 'is-selected' );
				}
			} );
		}

		var a13Timer = null;
		function queueA13() {
			if ( a13Timer ) {
				clearTimeout( a13Timer );
			}
			a13Timer = setTimeout( runA13, 300 );
		}

		function setDot( dot, state ) {
			if ( ! dot ) {
				return;
			}
			dot.className = 'mns-slot-pill__dot is-' + state;
		}

		function runA13() {
			var cat = catBySlug( catSel ? catSel.value : '' );
			if ( cat && cat.manual_assign ) {
				if ( slotsRoot ) {
					slotsRoot.querySelectorAll( '[data-mns-slot-dot]' ).forEach( function ( d ) {
						setDot( d, 'manual' );
					} );
				}
				if ( a13Msg ) {
					a13Msg.textContent = a13Fallback( 'manual' );
				}
				if ( forceWrap ) {
					forceWrap.hidden = true;
				}
				return;
			}
			var ids = selectedServiceIds();
			if ( ! ids.length || ! restBase ) {
				return;
			}
			var prov = ( form.querySelector( '[name="prov"]' ) || {} ).value || '';
			var city = ( form.querySelector( '[name="city_id"]' ) || {} ).value || '';
			var dist = distHidden ? distHidden.value : '0';
			var date = ( form.querySelector( '[name="date"]' ) || {} ).value || '';
			var genderEl = form.querySelector( 'input[name="gender"]:checked' );
			var gender = genderEl ? genderEl.value : '';
			if ( ! date || ! gender || ! city ) {
				return;
			}
			var slotInputs = form.querySelectorAll( 'input[name="slot"]' );
			slotInputs.forEach( function ( slotIn ) {
				var slot = slotIn.value;
				var dot = slotIn.closest( '.mns-slot-pill' );
				dot = dot ? dot.querySelector( '[data-mns-slot-dot]' ) : null;
				var q = 'service_ids=' + encodeURIComponent( ids.join( ',' ) ) +
					'&prov=' + encodeURIComponent( prov ) +
					'&city_id=' + encodeURIComponent( city ) +
					'&district=' + encodeURIComponent( dist ) +
					'&date=' + encodeURIComponent( date ) +
					'&slot=' + encodeURIComponent( slot ) +
					'&gender=' + encodeURIComponent( gender ) +
					'&_envelope=1';
				fetch( restBase.replace( /\/$/, '' ) + '/availability/check?' + q, {
					credentials: 'same-origin',
					headers: { 'X-WP-Nonce': nonce }
				} ).then( function ( r ) {
					return r.json();
				} ).then( function ( body ) {
					var st = body && body.data && body.data.state ? body.data.state : ( body && body.state ? body.state : 'red' );
					setDot( dot, st === 'green' ? 'green' : ( st === 'yellow' ? 'yellow' : ( st === 'manual' ? 'manual' : 'red' ) ) );
					if ( slotIn.checked && a13Msg ) {
						var apiMsg = ( body && body.data && body.data.message ) ? body.data.message : ( body && body.message ? body.message : '' );
						a13Msg.textContent = apiMsg || a13Fallback( st );
						if ( forceWrap ) {
							forceWrap.hidden = ( st === 'green' || st === 'manual' );
						}
					}
				} ).catch( function () {
					setDot( dot, 'red' );
				} );
			} );
		}

		if ( extraSearch ) {
			extraSearch.addEventListener( 'input', filterExtraItems );
		}
		if ( catSel ) {
			catSel.addEventListener( 'change', renderServices );
		}
		form.addEventListener( 'change', function ( e ) {
			var t = e.target;
			if ( ! t || ! t.name ) {
				return;
			}
			if ( t.name === 'primary_services[]' || t.name === 'extra_services[]' ) {
				updatePrice();
				updateRxRow();
				updateExtraCounts();
				queueA13();
			}
			if ( t.name === 'prov' || t.name === 'city_id' || t.name === 'date' || t.name === 'gender' || t.name === 'slot' ) {
				syncDistrictToHidden();
				maybeDistrictCards();
				queueA13();
			}
		} );
		if ( distSelect ) {
			distSelect.addEventListener( 'change', function () {
				syncDistrictToHidden();
				queueA13();
			} );
		}
		if ( distCards ) {
			distCards.addEventListener( 'click', function ( e ) {
				var btn = e.target.closest && e.target.closest( '.mns-dist-card' );
				if ( ! btn || ! distHidden ) {
					return;
				}
				distHidden.value = btn.getAttribute( 'data-dist' ) || '0';
				distCards.querySelectorAll( '.mns-dist-card' ).forEach( function ( b ) {
					b.classList.toggle( 'is-selected', b === btn );
				} );
				queueA13();
			} );
		}
		document.querySelectorAll( '.mns-addr-pick' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				var addr = form.querySelector( '#address' );
				var prov = form.querySelector( '#mns-prov' );
				var city = form.querySelector( '#mns-city' );
				if ( addr ) {
					addr.value = btn.getAttribute( 'data-address' ) || '';
				}
				if ( prov && btn.getAttribute( 'data-prov' ) ) {
					prov.value = btn.getAttribute( 'data-prov' );
					prov.dispatchEvent( new Event( 'change', { bubbles: true } ) );
				}
				if ( city && btn.getAttribute( 'data-city' ) ) {
					setTimeout( function () {
						city.value = btn.getAttribute( 'data-city' );
						city.dispatchEvent( new Event( 'change', { bubbles: true } ) );
						if ( distHidden ) {
							distHidden.value = btn.getAttribute( 'data-district' ) || '0';
						}
						if ( distSelect ) {
							distSelect.value = btn.getAttribute( 'data-district' ) || '0';
						}
						maybeDistrictCards();
						queueA13();
					}, 80 );
				}
			} );
		} );

		renderServices();
		setTimeout( function () {
			syncDistrictToHidden();
			maybeDistrictCards();
		}, 120 );
	}

	function initNurseSvcFilter() {
		var input = document.querySelector( '[data-mns-svc-filter]' );
		if ( ! input ) {
			return;
		}
		input.addEventListener( 'input', function () {
			var q = ( input.value || '' ).toLowerCase().trim();
			each( '[data-mns-svc-name]', function ( lab ) {
				var name = ( lab.getAttribute( 'data-mns-svc-name' ) || '' ).toLowerCase();
				lab.style.display = ! q || name.indexOf( q ) !== -1 ? '' : 'none';
			} );
		} );
		each( '[data-mns-cat-all]', function ( btn ) {
			btn.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				var cat = btn.getAttribute( 'data-mns-cat-all' );
				var box = document.querySelector( '[data-mns-cat="' + cat + '"]' );
				if ( ! box ) {
					return;
				}
				each( 'input[type="checkbox"]', function ( cb ) {
					if ( box.contains( cb ) && cb.offsetParent !== null ) {
						cb.checked = true;
					}
				} );
			} );
		} );
	}

	function liveSay( msg ) {
		var el = document.getElementById( 'mns-svc-live' ) || document.getElementById( 'mns-admin-live' );
		if ( el ) {
			el.textContent = msg || '';
		}
	}

	function initServiceAdmin() {
		each( '[data-mns-svc-toggle]', function ( input ) {
			input.addEventListener( 'change', function () {
				var id = input.getAttribute( 'data-id' );
				var fd = new FormData();
				fd.append( 'action', 'mns_service_toggle' );
				fd.append( 'nonce', cfg.serviceNonce || '' );
				fd.append( 'id', id );
				fd.append( 'active', input.checked ? '1' : '0' );
				input.disabled = true;
				fetch( cfg.ajaxUrl || '/wp-admin/admin-ajax.php', { method: 'POST', body: fd, credentials: 'same-origin' } )
					.then( function ( r ) { return r.json(); } )
					.then( function ( data ) {
						input.disabled = false;
						if ( ! data || ! data.success ) {
							input.checked = ! input.checked;
							liveSay( ( data && data.data && data.data.message ) || 'خطا در تغییر وضعیت' );
							return;
						}
						liveSay( data.data && data.data.label ? ( 'وضعیت: ' + data.data.label ) : 'ذخیره شد' );
					} )
					.catch( function () {
						input.disabled = false;
						input.checked = ! input.checked;
						liveSay( 'خطای شبکه' );
					} );
			} );
		} );

		each( '[data-mns-svc-sortable]', function ( tbody ) {
			var dragging = null;
			each( 'tr', function ( tr ) {
				if ( ! tbody.contains( tr ) ) {
					return;
				}
				tr.draggable = true;
				tr.addEventListener( 'dragstart', function ( e ) {
					dragging = tr;
					tr.classList.add( 'is-dragging' );
					try { e.dataTransfer.setData( 'text/plain', tr.getAttribute( 'data-svc-id' ) || '' ); } catch ( err ) {}
				} );
				tr.addEventListener( 'dragend', function () {
					tr.classList.remove( 'is-dragging' );
					dragging = null;
					var order = [];
					Array.prototype.forEach.call( tbody.querySelectorAll( 'tr[data-svc-id]' ), function ( row ) {
						order.push( row.getAttribute( 'data-svc-id' ) );
					} );
					var fd = new FormData();
					fd.append( 'action', 'mns_service_sort' );
					fd.append( 'nonce', tbody.getAttribute( 'data-nonce' ) || cfg.serviceNonce || '' );
					order.forEach( function ( id ) { fd.append( 'order[]', id ); } );
					fetch( cfg.ajaxUrl || '/wp-admin/admin-ajax.php', { method: 'POST', body: fd, credentials: 'same-origin' } )
						.then( function ( r ) { return r.json(); } )
						.then( function ( data ) {
							liveSay( data && data.success ? 'ترتیب ذخیره شد' : 'خطا در ذخیرهٔ ترتیب' );
						} )
						.catch( function () { liveSay( 'خطا در ذخیرهٔ ترتیب' ); } );
				} );
				tr.addEventListener( 'dragover', function ( e ) {
					e.preventDefault();
					if ( ! dragging || dragging === tr ) {
						return;
					}
					var rect = tr.getBoundingClientRect();
					var before = ( e.clientY - rect.top ) < rect.height / 2;
					tbody.insertBefore( dragging, before ? tr : tr.nextSibling );
				} );
			} );
		} );

		var cl = document.querySelector( '[data-mns-cl-editor]' );
		if ( cl ) {
			function refreshCount() {
				var n = cl.querySelectorAll( 'input[name="checklist_items[]"]' ).length;
				var c = document.querySelector( '[data-mns-cl-count]' );
				if ( c ) {
					c.textContent = String( n ).replace( /\d/g, function ( d ) { return '۰۱۲۳۴۵۶۷۸۹'[ d ]; } );
				}
			}
			each( '[data-mns-cl-add]', function ( btn ) {
				btn.addEventListener( 'click', function ( e ) {
					e.preventDefault();
					var li = document.createElement( 'li' );
					li.className = 'mns-cl-editor__row';
					li.innerHTML = '<span class="dashicons dashicons-menu mns-cl-handle" aria-hidden="true"></span>' +
						'<input type="text" name="checklist_items[]" value="" class="regular-text" />' +
						'<button type="button" class="button-link-delete" data-mns-cl-remove aria-label="حذف">حذف</button>';
					cl.appendChild( li );
					refreshCount();
				} );
			} );
			cl.addEventListener( 'click', function ( e ) {
				var t = e.target;
				if ( t && t.getAttribute && t.getAttribute( 'data-mns-cl-remove' ) !== null ) {
					e.preventDefault();
					var row = t.closest( 'li' );
					if ( row ) {
						row.parentNode.removeChild( row );
						refreshCount();
					}
				}
			} );
		}
	}

	initLocations();
	initSuggestPicks();
	initAssignBoard();
	initManualOrder();
	initNurseSvcFilter();
	initServiceAdmin();

	each( '[data-mns-weights]', function ( root ) {
		function refresh() {
			var sum = 0;
			each( '[data-mns-weight]', function ( input ) {
				if ( ! root.contains( input ) ) {
					return;
				}
				var v = parseInt( input.value, 10 ) || 0;
				sum += v;
				var out = input.parentNode.querySelector( 'output' );
				if ( out ) {
					out.textContent = String( v ).replace( /\d/g, function ( d ) { return '۰۱۲۳۴۵۶۷۸۹'[ d ]; } );
				}
			} );
			var el = root.querySelector( '[data-mns-weight-sum]' );
			if ( el ) {
				el.textContent = String( sum ).replace( /\d/g, function ( d ) { return '۰۱۲۳۴۵۶۷۸۹'[ d ]; } );
			}
		}
		each( '[data-mns-weight]', function ( input ) {
			if ( root.contains( input ) ) {
				input.addEventListener( 'input', refresh );
			}
		} );
		refresh();
	} );

	each( '[data-mns-settings-form]', function ( form ) {
		var dirty = false;
		form.addEventListener( 'change', function () { dirty = true; } );
		form.addEventListener( 'input', function () { dirty = true; } );
		form.addEventListener( 'submit', function () { dirty = false; } );
		window.addEventListener( 'beforeunload', function ( e ) {
			if ( dirty ) {
				e.preventDefault();
				e.returnValue = '';
			}
		} );
	} );

	each( '[data-mns-nurse-picker]', function ( root ) {
		MNS_Nurse_Picker( root );
	} );

	if ( ! document.getElementById( 'mns-admin-live' ) ) {
		var live = document.createElement( 'div' );
		live.id = 'mns-admin-live';
		live.className = 'screen-reader-text';
		live.setAttribute( 'aria-live', 'polite' );
		document.body.appendChild( live );
	}

	/* T-L.2 global search */
	( function initGlobalSearch() {
		var wrap = document.querySelector( '.mns-admin-wrap, .wrap' );
		if ( ! wrap || ! cfg.ajaxUrl || ! cfg.searchNonce ) {
			return;
		}
		if ( document.getElementById( 'mns-global-search' ) ) {
			return;
		}
		var box = document.createElement( 'div' );
		box.id = 'mns-global-search';
		box.className = 'mns-global-search';
		box.innerHTML = '<label class="screen-reader-text" for="mns-gs-input">جستجوی سراسری</label>' +
			'<input type="search" id="mns-gs-input" class="mns-global-search__input" placeholder="جستجو ( / ) — کد، موبایل، نام…" autocomplete="off" />' +
			'<div class="mns-global-search__drop" id="mns-gs-drop" hidden></div>';
		var header = wrap.querySelector( 'h1' );
		if ( header && header.parentNode ) {
			header.parentNode.insertBefore( box, header.nextSibling );
		} else {
			wrap.insertBefore( box, wrap.firstChild );
		}
		var input = document.getElementById( 'mns-gs-input' );
		var drop = document.getElementById( 'mns-gs-drop' );
		var timer = null;
		var labels = { orders: 'سفارش‌ها', patients: 'بیماران', nurses: 'پرستاران', invoices: 'فاکتورها' };

		function render( pack ) {
			if ( ! pack ) {
				drop.hidden = true;
				drop.innerHTML = '';
				return;
			}
			if ( pack.direct ) {
				window.location.href = pack.direct;
				return;
			}
			var html = '';
			Object.keys( labels ).forEach( function ( key ) {
				var rows = ( pack.groups && pack.groups[ key ] ) || [];
				if ( ! rows.length ) {
					return;
				}
				html += '<div class="mns-global-search__group"><strong>' + labels[ key ] + ' <span class="mns-muted">(' + rows.length + ')</span></strong><ul>';
				rows.forEach( function ( r ) {
					html += '<li><a href="' + String( r.url ).replace( /"/g, '&quot;' ) + '">' + String( r.label ) + '</a></li>';
				} );
				html += '</ul></div>';
			} );
			if ( ! html ) {
				html = '<p class="mns-muted">موردی یافت نشد. Enter برای صفحهٔ نتایج.</p>';
			}
			drop.innerHTML = html;
			drop.hidden = false;
		}

		function runSearch( q ) {
			if ( q.length < 2 ) {
				render( null );
				return;
			}
			var fd = new FormData();
			fd.append( 'action', 'mns_admin_search' );
			fd.append( 'nonce', cfg.searchNonce );
			fd.append( 'q', q );
			fetch( cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd } )
				.then( function ( r ) { return r.json(); } )
				.then( function ( json ) {
					if ( json && json.success ) {
						render( json.data );
					}
				} )
				.catch( function () { render( null ); } );
		}

		input.addEventListener( 'input', function () {
			clearTimeout( timer );
			var q = input.value.trim();
			timer = setTimeout( function () { runSearch( q ); }, 280 );
		} );
		input.addEventListener( 'keydown', function ( e ) {
			if ( e.key === 'Enter' ) {
				e.preventDefault();
				var q = input.value.trim();
				if ( cfg.searchPage ) {
					window.location.href = cfg.searchPage + ( cfg.searchPage.indexOf( '?' ) >= 0 ? '&' : '?' ) + 'q=' + encodeURIComponent( q );
				}
			}
			if ( e.key === 'Escape' ) {
				render( null );
				input.blur();
			}
		} );
		document.addEventListener( 'keydown', function ( e ) {
			if ( e.key !== '/' || e.ctrlKey || e.metaKey || e.altKey ) {
				return;
			}
			var t = e.target;
			if ( t && ( t.tagName === 'INPUT' || t.tagName === 'TEXTAREA' || t.isContentEditable ) ) {
				return;
			}
			e.preventDefault();
			input.focus();
		} );
		document.addEventListener( 'click', function ( e ) {
			if ( ! box.contains( e.target ) ) {
				render( null );
			}
		} );
	} )();

	/* T-M.2 checklist builder */
	( function initChecklistBuilder() {
		var root = document.querySelector( '[data-mns-cl-builder]' );
		if ( ! root ) {
			return;
		}
		var jsonInput = document.getElementById( 'mns-cl-json' );
		var stepsHost = root.querySelector( '[data-mns-cl-steps]' );
		var stepTpl = document.getElementById( 'mns-cl-step-tpl' );
		var fieldTpl = document.getElementById( 'mns-cl-field-tpl' );
		var dirtyEl = root.querySelector( '[data-mns-cl-dirty]' );
		var typeLabels = {};
		var templates = {};
		try { typeLabels = JSON.parse( root.getAttribute( 'data-type-labels' ) || '{}' ); } catch ( e1 ) {}
		try { templates = JSON.parse( root.getAttribute( 'data-templates' ) || '{}' ); } catch ( e2 ) {}
		var state = { v: 2, mode: 'none', builtin: '', steps: [] };
		try { state = JSON.parse( jsonInput.value || '{}' ); } catch ( e3 ) {}
		if ( ! state.steps ) { state.steps = []; }
		var dirty = false;

		function markDirty() {
			dirty = true;
			if ( dirtyEl ) { dirtyEl.hidden = false; }
			syncJson();
			counts();
		}
		function syncJson() {
			if ( jsonInput ) {
				jsonInput.value = JSON.stringify( state );
			}
		}
		function counts() {
			var sc = root.querySelector( '[data-mns-cl-step-count]' );
			var fc = root.querySelector( '[data-mns-cl-field-count]' );
			var fn = 0;
			( state.steps || [] ).forEach( function ( s ) { fn += ( s.fields || [] ).length; } );
			if ( sc ) { sc.textContent = String( ( state.steps || [] ).length ); }
			if ( fc ) { fc.textContent = String( fn ); }
		}
		function slug( prefix ) {
			return prefix + '_' + Math.random().toString( 16 ).slice( 2, 6 );
		}
		function setMode( mode ) {
			state.mode = mode;
			each( '[data-mns-cl-panel]', function ( p ) {
				p.hidden = p.getAttribute( 'data-mns-cl-panel' ) !== mode;
			} );
			if ( mode === 'builtin' ) {
				var sel = root.querySelector( '[data-mns-cl-builtin]' );
				state.builtin = sel ? sel.value : state.builtin;
				renderBuiltinPreview();
			}
			markDirty();
		}
		function renderBuiltinPreview() {
			var box = root.querySelector( '[data-mns-cl-builtin-preview]' );
			var id = state.builtin || ( root.querySelector( '[data-mns-cl-builtin]' ) || {} ).value;
			var tpl = templates[ id ];
			if ( ! box ) { return; }
			if ( ! tpl ) { box.innerHTML = ''; return; }
			var html = '<p><strong>' + ( tpl.label || '' ) + '</strong>' + ( tpl.note ? ' <span class="mns-muted">(' + tpl.note + ')</span>' : '' ) + '</p>';
			( tpl.steps || [] ).forEach( function ( st ) {
				html += '<h4>' + ( st.title || '' ) + '</h4><ul>';
				( st.fields || [] ).forEach( function ( f ) {
					html += '<li>' + ( f.label || '' ) + ' <span class="mns-muted">(' + ( typeLabels[ f.type ] || f.type || '' ) + ')</span></li>';
				} );
				html += '</ul>';
			} );
			box.innerHTML = html;
		}
		function collectFromDom() {
			if ( state.mode !== 'custom' || ! stepsHost ) { return; }
			var steps = [];
			Array.prototype.forEach.call( stepsHost.querySelectorAll( '[data-mns-cl-step]' ), function ( stepEl ) {
				var fields = [];
				Array.prototype.forEach.call( stepEl.querySelectorAll( '[data-mns-cl-field]' ), function ( fEl ) {
					var type = ( fEl.querySelector( '[data-cl="type"]' ) || {} ).value || 'check';
					var row = {
						key: ( fEl.querySelector( '[data-cl="key"]' ) || {} ).value || slug( 'f' ),
						type: type,
						label: ( fEl.querySelector( '[data-cl="label"]' ) || {} ).value || '',
						help: ( fEl.querySelector( '[data-cl="help"]' ) || {} ).value || '',
						required: !!( fEl.querySelector( '[data-cl="required"]' ) || {} ).checked
					};
					if ( type === 'choice' || type === 'multi' ) {
						var opts = ( ( fEl.querySelector( '[data-cl="options"]' ) || {} ).value || '' ).split( /\n+/ ).map( function ( s ) { return s.trim(); } ).filter( Boolean );
						row.options = opts;
						if ( type === 'choice' ) {
							row.normal = ( fEl.querySelector( '[data-cl="normal"]' ) || {} ).value || '';
						}
					}
					if ( type === 'number' ) {
						row.unit = ( fEl.querySelector( '[data-cl="unit"]' ) || {} ).value || '';
						[ 'min', 'max', 'warn_min', 'warn_max' ].forEach( function ( k ) {
							var v = ( fEl.querySelector( '[data-cl="' + k + '"]' ) || {} ).value;
							row[ k ] = v === '' || v == null ? null : Number( v );
						} );
					}
					if ( type === 'text' || type === 'note' ) {
						row.max_len = Number( ( fEl.querySelector( '[data-cl="max_len"]' ) || {} ).value || 200 );
					}
					var pf = ( fEl.querySelector( '[data-cl="prefill"]' ) || {} ).value || '';
					row.prefill = pf || null;
					fields.push( row );
				} );
				var needsEnded = !!( stepEl.querySelector( '[data-cl="needs_ended"]' ) || {} ).checked;
				steps.push( {
					key: ( stepEl.querySelector( '[data-cl="key"]' ) || {} ).value || slug( 's' ),
					title: ( stepEl.querySelector( '[data-cl="title"]' ) || {} ).value || '',
					hint: ( stepEl.querySelector( '[data-cl="hint"]' ) || {} ).value || '',
					needs: needsEnded ? 'ended' : '',
					locked_hint: ( stepEl.querySelector( '[data-cl="locked_hint"]' ) || {} ).value || '',
					fields: fields
				} );
			} );
			state.steps = steps;
		}
		function refreshFieldUi( fEl ) {
			var type = ( fEl.querySelector( '[data-cl="type"]' ) || {} ).value || 'check';
			var label = ( fEl.querySelector( '[data-cl="label"]' ) || {} ).value || 'فیلد';
			var sumL = fEl.querySelector( '[data-cl-sum-label]' );
			var sumT = fEl.querySelector( '[data-cl-sum-type]' );
			var sumR = fEl.querySelector( '[data-cl-sum-req]' );
			if ( sumL ) { sumL.textContent = label; }
			if ( sumT ) { sumT.textContent = typeLabels[ type ] || type; }
			if ( sumR ) { sumR.hidden = !( fEl.querySelector( '[data-cl="required"]' ) || {} ).checked; }
			Array.prototype.forEach.call( fEl.querySelectorAll( '[data-cl-box]' ), function ( box ) {
				var kind = box.getAttribute( 'data-cl-box' );
				if ( kind === 'options' ) { box.hidden = !( type === 'choice' || type === 'multi' ); }
				else if ( kind === 'number' ) { box.hidden = type !== 'number'; }
				else if ( kind === 'text' ) { box.hidden = !( type === 'text' || type === 'note' ); }
				else if ( kind === 'normal' ) { box.hidden = type !== 'choice'; }
			} );
			if ( type === 'choice' ) {
				var opts = ( ( fEl.querySelector( '[data-cl="options"]' ) || {} ).value || '' ).split( /\n+/ ).map( function ( s ) { return s.trim(); } ).filter( Boolean );
				var sel = fEl.querySelector( '[data-cl="normal"]' );
				if ( sel ) {
					var cur = sel.value;
					sel.innerHTML = '<option value="">—</option>' + opts.map( function ( o ) {
						return '<option value="' + o.replace( /"/g, '&quot;' ) + '"' + ( o === cur ? ' selected' : '' ) + '>' + o + '</option>';
					} ).join( '' );
				}
			}
		}
		function bindField( fEl, data ) {
			data = data || {};
			( fEl.querySelector( '[data-cl="key"]' ) || {} ).value = data.key || slug( 'f' );
			( fEl.querySelector( '[data-cl="type"]' ) || {} ).value = data.type || 'check';
			( fEl.querySelector( '[data-cl="label"]' ) || {} ).value = data.label || '';
			( fEl.querySelector( '[data-cl="help"]' ) || {} ).value = data.help || '';
			( fEl.querySelector( '[data-cl="required"]' ) || {} ).checked = !!data.required;
			( fEl.querySelector( '[data-cl="options"]' ) || {} ).value = ( data.options || [] ).join( '\n' );
			( fEl.querySelector( '[data-cl="unit"]' ) || {} ).value = data.unit || '';
			[ 'min', 'max', 'warn_min', 'warn_max' ].forEach( function ( k ) {
				var el = fEl.querySelector( '[data-cl="' + k + '"]' );
				if ( el ) { el.value = data[ k ] == null ? '' : data[ k ]; }
			} );
			( fEl.querySelector( '[data-cl="max_len"]' ) || {} ).value = data.max_len || 200;
			( fEl.querySelector( '[data-cl="prefill"]' ) || {} ).value = data.prefill || '';
			refreshFieldUi( fEl );
			if ( data.normal ) {
				var n = fEl.querySelector( '[data-cl="normal"]' );
				if ( n ) { n.value = data.normal; }
			}
			fEl.addEventListener( 'input', function () { refreshFieldUi( fEl ); markDirty(); collectFromDom(); } );
			fEl.addEventListener( 'change', function () { refreshFieldUi( fEl ); markDirty(); collectFromDom(); } );
			var del = fEl.querySelector( '[data-mns-cl-del-field]' );
			if ( del ) {
				del.addEventListener( 'click', function ( e ) {
					e.preventDefault();
					e.stopPropagation();
					if ( window.confirm( 'این فیلد حذف شود؟' ) ) {
						fEl.remove();
						markDirty();
						collectFromDom();
					}
				} );
			}
			var dup = fEl.querySelector( '[data-mns-cl-field-dup]' );
			if ( dup ) {
				dup.addEventListener( 'click', function ( e ) {
					e.preventDefault();
					e.stopPropagation();
					collectFromDom();
					var host = fEl.parentNode;
					var cloneData = null;
					Array.prototype.forEach.call( host.querySelectorAll( '[data-mns-cl-field]' ), function ( el, i ) {
						if ( el === fEl ) {
							var stepIdx = Array.prototype.indexOf.call( stepsHost.querySelectorAll( '[data-mns-cl-step]' ), fEl.closest( '[data-mns-cl-step]' ) );
							cloneData = JSON.parse( JSON.stringify( ( state.steps[ stepIdx ] || {} ).fields[ i ] || {} ) );
							cloneData.key = slug( 'f' );
						}
					} );
					if ( cloneData ) {
						var node = fieldTpl.content.firstElementChild.cloneNode( true );
						host.insertBefore( node, fEl.nextSibling );
						bindField( node, cloneData );
						markDirty();
						collectFromDom();
					}
				} );
			}
		}
		function bindStep( stepEl, data ) {
			data = data || {};
			( stepEl.querySelector( '[data-cl="key"]' ) || {} ).value = data.key || slug( 's' );
			( stepEl.querySelector( '[data-cl="title"]' ) || {} ).value = data.title || '';
			( stepEl.querySelector( '[data-cl="hint"]' ) || {} ).value = data.hint || '';
			( stepEl.querySelector( '[data-cl="needs_ended"]' ) || {} ).checked = data.needs === 'ended';
			( stepEl.querySelector( '[data-cl="locked_hint"]' ) || {} ).value = data.locked_hint || 'بعد از پایان خدمت باز می‌شود';
			var fieldsHost = stepEl.querySelector( '[data-mns-cl-fields]' );
			( data.fields || [] ).forEach( function ( f ) {
				var node = fieldTpl.content.firstElementChild.cloneNode( true );
				fieldsHost.appendChild( node );
				bindField( node, f );
			} );
			stepEl.querySelector( '[data-mns-cl-add-field]' ).addEventListener( 'click', function ( e ) {
				e.preventDefault();
				var node = fieldTpl.content.firstElementChild.cloneNode( true );
				fieldsHost.appendChild( node );
				bindField( node, { type: 'check', label: '' } );
				markDirty();
				collectFromDom();
			} );
			stepEl.querySelector( '[data-mns-cl-del-step]' ).addEventListener( 'click', function ( e ) {
				e.preventDefault();
				if ( window.confirm( 'این بخش حذف شود؟' ) ) {
					stepEl.remove();
					markDirty();
					collectFromDom();
				}
			} );
			stepEl.addEventListener( 'input', function () { markDirty(); collectFromDom(); } );
			stepEl.addEventListener( 'change', function () { markDirty(); collectFromDom(); } );
			if ( window.jQuery && jQuery.fn.sortable ) {
				jQuery( fieldsHost ).sortable( { handle: '.mns-cl-handle', update: function () { markDirty(); collectFromDom(); } } );
			}
		}
		function renderSteps() {
			if ( ! stepsHost || ! stepTpl ) { return; }
			stepsHost.innerHTML = '';
			( state.steps || [] ).forEach( function ( st ) {
				var node = stepTpl.content.firstElementChild.cloneNode( true );
				stepsHost.appendChild( node );
				bindStep( node, st );
			} );
			if ( window.jQuery && jQuery.fn.sortable ) {
				jQuery( stepsHost ).sortable( { handle: '.mns-clb__step-head .mns-cl-handle', update: function () { markDirty(); collectFromDom(); } } );
			}
			counts();
		}

		each( 'input[name="cl_mode_ui"]', function ( r ) {
			r.addEventListener( 'change', function () { setMode( r.value ); } );
		} );
		var bsel = root.querySelector( '[data-mns-cl-builtin]' );
		if ( bsel ) {
			bsel.addEventListener( 'change', function () {
				state.builtin = bsel.value;
				renderBuiltinPreview();
				markDirty();
			} );
		}
		var copyBtn = root.querySelector( '[data-mns-cl-copy-builtin]' );
		if ( copyBtn ) {
			copyBtn.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				var id = ( root.querySelector( '[data-mns-cl-builtin]' ) || {} ).value;
				var tpl = templates[ id ];
				if ( ! tpl ) { return; }
				state.mode = 'custom';
				state.builtin = '';
				state.steps = JSON.parse( JSON.stringify( tpl.steps || [] ) );
				var radio = root.querySelector( 'input[name="cl_mode_ui"][value="custom"]' );
				if ( radio ) { radio.checked = true; }
				setMode( 'custom' );
				renderSteps();
			} );
		}
		var addStep = root.querySelector( '[data-mns-cl-add-step]' );
		if ( addStep ) {
			addStep.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				state.steps.push( { key: slug( 's' ), title: '', hint: '', needs: '', fields: [] } );
				renderSteps();
				markDirty();
			} );
		}
		var form = root.closest( 'form' );
		if ( form ) {
			form.addEventListener( 'submit', function () {
				collectFromDom();
				if ( state.mode === 'none' ) {
					state = { v: 2, mode: 'none', steps: [] };
				}
				if ( state.mode === 'builtin' ) {
					state = { v: 2, mode: 'builtin', builtin: state.builtin || ( bsel && bsel.value ) || '' };
				}
				syncJson();
				dirty = false;
			} );
		}
		window.addEventListener( 'beforeunload', function ( e ) {
			if ( dirty ) {
				e.preventDefault();
				e.returnValue = '';
			}
		} );

		// Init panels.
		var checked = root.querySelector( 'input[name="cl_mode_ui"]:checked' );
		setMode( ( checked && checked.value ) || state.mode || 'none' );
		if ( state.mode === 'custom' ) { renderSteps(); }
		else { counts(); syncJson(); dirty = false; if ( dirtyEl ) dirtyEl.hidden = true; }
		renderBuiltinPreview();
	} )();

	window.MNSAdmin = window.MNSAdmin || cfg;
} )();
