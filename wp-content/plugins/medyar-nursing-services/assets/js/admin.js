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

	/* «افزودن پرستار»: live search, checks while typing, quick picks, and saving without leaving the page. */
	function initNurseAdd() {
		initNurseAddFinder();
		var form = document.querySelector( '[data-mns-nadd]' );
		if ( ! form ) {
			return;
		}
		var LAST = 'mns.nadd.last';
		var maxSize = Number( form.getAttribute( 'data-max' ) ) || 0;
		var errorBox = form.querySelector( '[data-mns-nadd-error]' );
		var leftBox = form.querySelector( '[data-mns-nadd-left]' );
		var dirty = false;
		var busy = false;

		function all( sel, root ) {
			return Array.prototype.slice.call( ( root || form ).querySelectorAll( sel ) );
		}
		function wrapOf( key ) {
			return form.querySelector( '[data-field="' + key + '"]' );
		}
		function fieldMessage( input, text, good ) {
			var wrap = input.closest( '[data-field]' );
			var msg = wrap && wrap.querySelector( '[data-mns-nadd-msg]' );
			if ( msg ) {
				msg.textContent = text;
				msg.hidden = ! text;
				msg.classList.toggle( 'is-ok', !! good );
			}
			if ( wrap ) {
				wrap.classList.toggle( 'is-bad', !! text && ! good );
			}
			input.mnsBad = !! text && ! good ? text : '';
		}

		/* ---- numbers: Persian digits are accepted and shown as typed digits only ---- */
		var nidTimer = 0;
		function validNationalId( v ) {
			if ( ! /^\d{10}$/.test( v ) || /^(\d)\1{9}$/.test( v ) ) {
				return false;
			}
			var sum = 0;
			for ( var i = 0; i < 9; i++ ) {
				sum += Number( v[ i ] ) * ( 10 - i );
			}
			var r = sum % 11;
			return Number( v[ 9 ] ) === ( r < 2 ? r : 11 - r );
		}
		function checkNationalId( input ) {
			var v = input.value;
			window.clearTimeout( nidTimer );
			if ( v.length < 10 ) {
				fieldMessage( input, '' );
				return;
			}
			if ( ! validNationalId( v ) ) {
				fieldMessage( input, 'کد ملی معتبر نیست؛ رقم‌ها را دوباره ببینید.' );
				return;
			}
			fieldMessage( input, 'در حال بررسی…', true );
			nidTimer = window.setTimeout( function () {
				var url = window.ajaxurl + '?action=mns_nadd_nid&nonce=' + encodeURIComponent( form.getAttribute( 'data-nonce' ) ) +
					'&nid=' + v + '&user_id=' + encodeURIComponent( form.elements.user_id.value );
				fetch( url, { credentials: 'same-origin' } )
					.then( function ( r ) { return r.json(); } )
					.then( function ( p ) {
						if ( input.value !== v || ! p || ! p.success ) {
							return;
						}
						fieldMessage( input, p.data.problem || 'کد ملی درست است.', ! p.data.problem );
						status();
					} )
					.catch( function () { fieldMessage( input, '' ); } ); /* checked again when saving */
			}, 250 );
		}
		all( '[data-digits]' ).forEach( function ( input ) {
			input.addEventListener( 'input', function () {
				var clean = toEn( input.value ).replace( /\D/g, '' ).slice( 0, Number( input.getAttribute( 'data-digits' ) ) );
				if ( clean !== input.value ) {
					input.value = clean;
				}
				if ( input.name === 'national_id' ) {
					checkNationalId( input );
				} else if ( input.name === 'mobile' ) {
					fieldMessage( input, input.value.length === 11 && ! /^09/.test( input.value ) ? 'شماره باید با ۰۹ شروع شود.' : '' );
				}
			} );
			if ( input.name === 'national_id' && input.value ) {
				checkNationalId( input );
			}
		} );

		/* ---- gender decides the military card ---- */
		var male = form.querySelector( '[data-mns-nadd-male]' );
		all( '[data-mns-nadd-gender]' ).forEach( function ( radio ) {
			radio.addEventListener( 'change', function () {
				var on = radio.checked && radio.value === 'male';
				male.hidden = ! on;
				male.querySelector( 'input' ).required = on;
			} );
		} );

		/* ---- documents: choose or drop, see what was picked ---- */
		all( '[data-mns-nadd-doc]' ).forEach( function ( tile ) {
			var input = tile.querySelector( 'input[type="file"]' );
			var name = tile.querySelector( '[data-mns-nadd-file]' );
			var thumb = tile.querySelector( '.mns-nadd__thumb' );
			function show() {
				var file = input.files && input.files[ 0 ];
				var problem = '';
				if ( file && maxSize && file.size > maxSize ) {
					problem = 'حجم فایل بیش از حد مجاز است.';
				} else if ( file && ! /\.(jpe?g|png|webp|pdf)$/i.test( file.name ) ) {
					problem = 'نوع فایل مجاز نیست.';
				}
				if ( problem ) {
					input.value = '';
					file = null;
				}
				tile.classList.toggle( 'is-filled', !! file );
				tile.classList.toggle( 'is-bad', !! problem );
				name.textContent = problem || ( file ? file.name : 'انتخاب نشده' );
				thumb.innerHTML = '';
				if ( file && /^image\//.test( file.type ) ) {
					var img = document.createElement( 'img' );
					img.alt = '';
					img.src = URL.createObjectURL( file );
					img.onload = function () { URL.revokeObjectURL( img.src ); };
					thumb.appendChild( img );
				} else {
					var icon = document.createElement( 'span' );
					icon.className = 'dashicons dashicons-' + ( file ? 'media-document' : 'upload' );
					thumb.appendChild( icon );
				}
			}
			input.addEventListener( 'change', show );
			[ 'dragenter', 'dragover' ].forEach( function ( type ) {
				tile.addEventListener( type, function ( e ) {
					e.preventDefault();
					tile.classList.add( 'is-over' );
				} );
			} );
			tile.addEventListener( 'dragleave', function () { tile.classList.remove( 'is-over' ); } );
			tile.addEventListener( 'drop', function ( e ) {
				e.preventDefault();
				tile.classList.remove( 'is-over' );
				if ( e.dataTransfer && e.dataTransfer.files.length ) {
					input.files = e.dataTransfer.files;
					dirty = true;
					show();
					status();
				}
			} );
		} );

		/* ---- the week: presets, a whole day, a whole time window ---- */
		var boxes = all( '.mns-nadd__week input' );
		function hours( id ) {
			var part = String( id ).split( '-' );
			return [ Number( part[ 0 ] ), Number( part[ 1 ] ) ];
		}
		function toggleSet( set ) {
			var on = set.some( function ( b ) { return ! b.checked; } );
			set.forEach( function ( b ) { b.checked = on; } );
		}
		all( '[data-mns-nadd-week]' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				var kind = btn.getAttribute( 'data-mns-nadd-week' );
				boxes.forEach( function ( b ) {
					var h = hours( b.value );
					var day = Number( b.getAttribute( 'data-day' ) );
					b.checked = kind === 'all' ||
						( kind === 'day' && h[ 0 ] >= 8 && h[ 1 ] <= 20 ) ||
						( kind === 'work' && day <= 4 && h[ 0 ] >= 8 && h[ 1 ] <= 16 );
				} );
				dirty = true;
				status();
			} );
		} );
		all( '[data-mns-nadd-row]' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				toggleSet( boxes.filter( function ( b ) { return b.getAttribute( 'data-day' ) === btn.getAttribute( 'data-mns-nadd-row' ); } ) );
				dirty = true;
				status();
			} );
		} );
		all( '[data-mns-nadd-col]' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				toggleSet( boxes.filter( function ( b ) { return b.value === btn.getAttribute( 'data-mns-nadd-col' ); } ) );
				dirty = true;
				status();
			} );
		} );

		/* ---- regions ---- */
		var box = form.querySelector( '[data-mns-nadd-regions]' );
		var provinces = [];
		try {
			provinces = JSON.parse( box.getAttribute( 'data-locations' ) ).provinces || [];
		} catch ( e ) {
			provinces = [];
		}
		var hidden = box.querySelector( '[data-mns-nadd-value]' );
		var prov = box.querySelector( '[data-mns-nadd-prov]' );
		var city = box.querySelector( '[data-mns-nadd-city]' );
		var addBtn = box.querySelector( '[data-mns-nadd-add]' );
		var area = box.querySelector( '[data-mns-nadd-districts]' );
		var list = box.querySelector( '[data-mns-nadd-list]' );
		var picked = [];
		try {
			picked = JSON.parse( hidden.value ) || [];
		} catch ( e ) {
			picked = [];
		}
		function provinceOf( code ) {
			return provinces.filter( function ( p ) { return p.code === code; } )[ 0 ] || null;
		}
		function cityOf( code, id ) {
			var p = provinceOf( code );
			return p ? p.cities.filter( function ( c ) { return c.id === id; } )[ 0 ] || null : null;
		}
		function entry() {
			return picked.filter( function ( i ) { return i.prov === prov.value && i.city_id === Number( city.value ); } )[ 0 ] || null;
		}
		function put( districts ) {
			var id = Number( city.value );
			var old = entry();
			var next = { prov: prov.value, city_id: id, districts: districts };
			if ( old ) {
				picked.splice( picked.indexOf( old ), 1, next );
			} else {
				picked.push( next );
			}
		}
		function option( select, value, label ) {
			var o = document.createElement( 'option' );
			o.value = value;
			o.textContent = label;
			select.appendChild( o );
		}
		function fillCities() {
			var p = provinceOf( prov.value );
			city.innerHTML = '';
			if ( ! p ) {
				return;
			}
			p.cities.forEach( function ( c ) { option( city, c.id, c.name ); } );
			option( city, 0, 'همه‌ی شهرهای این استان' );
			/* start on the city that carries the province's name, when there is one */
			p.cities.forEach( function ( c ) {
				if ( c.name === p.name ) {
					city.value = String( c.id );
				}
			} );
			fillDistricts();
		}
		/* A divided city: the district buttons are the pick itself, nothing more to press. */
		function fillDistricts() {
			var c = cityOf( prov.value, Number( city.value ) );
			var current = entry();
			area.innerHTML = '';
			area.hidden = ! ( c && c.districts.length );
			addBtn.hidden = ! area.hidden;
			if ( area.hidden ) {
				return;
			}
			var tools = document.createElement( 'p' );
			[ [ 'همه‌ی مناطق', true ], [ 'هیچ‌کدام', false ] ].forEach( function ( pair ) {
				var b = document.createElement( 'button' );
				b.type = 'button';
				b.className = 'button button-small';
				b.textContent = pair[ 0 ];
				b.addEventListener( 'click', function () {
					all( 'input', area ).forEach( function ( i ) { i.checked = pair[ 1 ]; } );
					syncDistricts();
				} );
				tools.appendChild( b );
			} );
			area.appendChild( tools );
			var grid = document.createElement( 'div' );
			grid.className = 'mns-nadd__dgrid';
			c.districts.forEach( function ( d ) {
				var label = document.createElement( 'label' );
				label.title = d.label;
				var input = document.createElement( 'input' );
				input.type = 'checkbox';
				input.value = d.no;
				input.checked = !! ( current && current.districts.indexOf( d.no ) > -1 );
				input.addEventListener( 'change', syncDistricts );
				var text = document.createElement( 'span' );
				text.textContent = d.label;
				label.appendChild( input );
				label.appendChild( text );
				grid.appendChild( label );
			} );
			area.appendChild( grid );
		}
		function syncDistricts() {
			var districts = all( 'input:checked', area ).map( function ( i ) { return Number( i.value ); } );
			if ( districts.length ) {
				put( districts );
			} else if ( entry() ) {
				picked.splice( picked.indexOf( entry() ), 1 );
			}
			dirty = true;
			draw();
		}
		function draw() {
			hidden.value = JSON.stringify( picked );
			list.innerHTML = '';
			picked.forEach( function ( item ) {
				var p = provinceOf( item.prov );
				var c = cityOf( item.prov, item.city_id );
				var text = ( p ? p.name : item.prov ) + '، ' + ( item.city_id ? ( c ? c.name : item.city_id ) : 'همه‌ی شهرها' );
				if ( item.districts && item.districts.length ) {
					text += c && item.districts.length === c.districts.length ? ' (همه‌ی مناطق)' : ' (' + item.districts.length.toLocaleString( 'fa-IR' ) + ' منطقه)';
				}
				var li = document.createElement( 'li' );
				var span = document.createElement( 'span' );
				span.textContent = text;
				var del = document.createElement( 'button' );
				del.type = 'button';
				del.className = 'button-link button-link-delete';
				del.textContent = 'حذف';
				del.addEventListener( 'click', function () {
					picked.splice( picked.indexOf( item ), 1 );
					dirty = true;
					fillDistricts();
					draw();
				} );
				li.appendChild( span );
				li.appendChild( del );
				list.appendChild( li );
			} );
			status();
		}

		/* ---- what is still missing ---- */
		function missing() {
			var out = [];
			var seen = {};
			all( '[required]' ).forEach( function ( input ) {
				if ( seen[ input.name ] ) {
					return;
				}
				seen[ input.name ] = true;
				var empty;
				if ( input.type === 'radio' ) {
					empty = ! form.querySelector( 'input[name="' + input.name + '"]:checked' );
				} else if ( input.type === 'checkbox' ) {
					empty = ! input.checked;
				} else if ( input.type === 'file' ) {
					empty = ! input.files.length;
				} else {
					empty = ! input.value.trim() || !! input.mnsBad;
					if ( input.name === 'national_id' && input.value.length !== 10 ) {
						empty = true;
					}
					if ( input.name === 'mobile' && ! /^09\d{9}$/.test( input.value ) ) {
						empty = true;
					}
				}
				if ( empty ) {
					out.push( { key: input.name, label: input.getAttribute( 'data-label' ) || input.name } );
				}
			} );
			if ( ! boxes.some( function ( b ) { return b.checked; } ) ) {
				out.push( { key: 'week', label: 'برنامه' } );
			}
			if ( ! picked.length ) {
				out.push( { key: 'regions', label: 'مناطق' } );
			}
			var order = all( '[data-field]' ).map( function ( el ) { return el.getAttribute( 'data-field' ); } );
			return out.sort( function ( a, b ) { return order.indexOf( a.key ) - order.indexOf( b.key ); } );
		}
		function goTo( key ) {
			var wrap = wrapOf( key );
			if ( ! wrap ) {
				return;
			}
			wrap.scrollIntoView( { block: 'center', behavior: 'smooth' } );
			var input = wrap.matches( 'input' ) ? wrap : wrap.querySelector( 'input:not([type="hidden"]), select' );
			if ( input ) {
				input.focus( { preventScroll: true } );
			}
		}
		function status() {
			var left = missing();
			leftBox.innerHTML = '';
			leftBox.classList.toggle( 'is-ok', ! left.length );
			if ( ! left.length ) {
				leftBox.textContent = 'همه‌چیز کامل است.';
				return;
			}
			var title = document.createElement( 'span' );
			title.textContent = left.length.toLocaleString( 'fa-IR' ) + ' مورد مانده:';
			leftBox.appendChild( title );
			left.forEach( function ( item ) {
				var b = document.createElement( 'button' );
				b.type = 'button';
				b.className = 'button-link';
				b.textContent = item.label;
				b.addEventListener( 'click', function () { goTo( item.key ); } );
				leftBox.appendChild( b );
			} );
		}
		function say( text ) {
			errorBox.textContent = text;
			errorBox.hidden = ! text;
		}

		/* ---- «like the last nurse»: this browser remembers the last saved week and places ---- */
		var reuse = box.querySelector( '[data-mns-nadd-reuse]' );
		var last = null;
		try {
			last = JSON.parse( window.localStorage.getItem( LAST ) || 'null' );
		} catch ( e ) {
			last = null;
		}
		if ( last && last.regions && last.week ) {
			reuse.hidden = false;
			reuse.addEventListener( 'click', function () {
				picked = JSON.parse( JSON.stringify( last.regions ) );
				boxes.forEach( function ( b ) { b.checked = last.week.indexOf( b.name + '|' + b.value ) > -1; } );
				dirty = true;
				fillDistricts();
				draw();
			} );
		}

		provinces.forEach( function ( p ) { option( prov, p.code, p.name ); } );
		prov.addEventListener( 'change', fillCities );
		city.addEventListener( 'change', fillDistricts );
		addBtn.addEventListener( 'click', function () {
			if ( prov.value ) {
				put( [] );
				dirty = true;
				draw();
			}
		} );

		form.addEventListener( 'input', function () { dirty = true; status(); } );
		form.addEventListener( 'change', function ( e ) {
			if ( e.target !== prov && e.target !== city ) {
				dirty = true;
			}
			var wrap = e.target.closest( '[data-field]' );
			if ( wrap && ! e.target.mnsBad && e.target.type !== 'file' ) {
				wrap.classList.remove( 'is-bad' );
			}
			status();
		} );
		/* Enter moves to the next box instead of sending a half-filled form. */
		form.addEventListener( 'keydown', function ( e ) {
			if ( e.key !== 'Enter' || e.target.tagName !== 'INPUT' || e.target.type === 'submit' ) {
				return;
			}
			e.preventDefault();
			var fields = all( 'input:not([type="hidden"]):not([type="file"]):not([type="checkbox"]), select' ).filter( function ( el ) { return el.offsetParent; } );
			var next = fields[ fields.indexOf( e.target ) + 1 ];
			if ( next ) {
				next.focus();
			}
		} );

		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			e.stopImmediatePropagation();
			if ( busy ) {
				return;
			}
			var left = missing();
			all( '.is-bad' ).forEach( function ( el ) { el.classList.remove( 'is-bad' ); } );
			if ( left.length ) {
				left.forEach( function ( item ) {
					if ( wrapOf( item.key ) ) {
						wrapOf( item.key ).classList.add( 'is-bad' );
					}
				} );
				say( 'اول موارد مانده را کامل کنید.' );
				goTo( left[ 0 ].key );
				return;
			}
			say( '' );
			var button = e.submitter || form.querySelector( '[type="submit"]' );
			var data = new FormData( form );
			data.set( 'then', button.value );
			var buttons = all( '[type="submit"]' );
			busy = true;
			buttons.forEach( function ( b ) { b.disabled = true; } );
			var label = button.textContent;
			button.textContent = 'در حال ثبت…';
			function release( text, field ) {
				busy = false;
				buttons.forEach( function ( b ) { b.disabled = false; } );
				button.textContent = label;
				say( text );
				if ( field && wrapOf( field ) ) {
					wrapOf( field ).classList.add( 'is-bad' );
					goTo( field );
				}
			}
			fetch( form.getAttribute( 'action' ), { method: 'POST', body: data, credentials: 'same-origin', headers: { 'X-MNS-Ajax': '1' } } )
				.then( function ( r ) { return r.json(); } )
				.then( function ( p ) {
					if ( ! p || ! p.success ) {
						release( ( p && p.data && p.data.message ) || 'ثبت نشد؛ دوباره تلاش کنید.', p && p.data ? p.data.field : '' );
						return;
					}
					try {
						window.localStorage.setItem( LAST, JSON.stringify( {
							regions: picked,
							week: boxes.filter( function ( b ) { return b.checked; } ).map( function ( b ) { return b.name + '|' + b.value; } )
						} ) );
					} catch ( err ) { /* private mode */ }
					dirty = false;
					window.location.assign( p.data.next );
				} )
				.catch( function () { release( 'پاسخی از سرور نیامد. پیش از تلاش دوباره، فهرست پرستاران را ببینید.' ); } );
		}, true );
		window.addEventListener( 'beforeunload', function ( e ) {
			if ( dirty ) {
				e.preventDefault();
				e.returnValue = '';
			}
		} );

		fillCities();
		draw();
	}

	/* Finding the person: results appear while typing; Enter opens the only possible one. */
	function initNurseAddFinder() {
		var root = document.querySelector( '[data-mns-nadd-finder]' );
		if ( ! root ) {
			return;
		}
		var input = root.querySelector( '[data-mns-nadd-q]' );
		var out = root.querySelector( '[data-mns-nadd-results]' );
		var timer = 0;
		var asked = '';
		function make( tag, cls, text ) {
			var el = document.createElement( tag );
			if ( cls ) {
				el.className = cls;
			}
			if ( text ) {
				el.textContent = text;
			}
			return el;
		}
		function show( data ) {
			out.innerHTML = '';
			if ( data.users.length ) {
				var ul = make( 'ul', 'mns-nadd__found' );
				data.users.forEach( function ( u ) {
					var li = make( 'li' );
					var who = make( 'span', 'mns-nadd__who' );
					who.appendChild( make( 'strong', '', u.name ) );
					var phone = make( 'bdi', '', u.phone || u.login );
					phone.dir = 'ltr';
					who.appendChild( phone );
					var a = make( 'a', 'button' + ( u.open ? ' button-primary' : '' ), u.open ? 'انتخاب' : 'پرونده‌ی پرستاری دارد' );
					a.href = u.url;
					li.appendChild( who );
					li.appendChild( a );
					ul.appendChild( li );
				} );
				out.appendChild( ul );
			} else {
				out.appendChild( make( 'p', 'mns-nadd__none', 'حسابی پیدا نشد. برای ساخت حساب، شماره‌ی موبایل کامل را بنویسید.' ) );
			}
			if ( data[ 'new' ] ) {
				out.innerHTML = '';
				var add = make( 'a', 'button button-primary button-large', 'ساخت حساب با ' + data[ 'new' ].mobile + ' و ادامه' );
				add.href = data[ 'new' ].url;
				out.appendChild( make( 'p', 'mns-nadd__none', 'حسابی با این موبایل نیست.' ) );
				out.appendChild( add );
			}
		}
		function ask() {
			var q = input.value.trim();
			asked = q;
			if ( q.length < 2 ) {
				out.innerHTML = '';
				return;
			}
			fetch( window.ajaxurl + '?action=mns_nadd_find&nonce=' + encodeURIComponent( root.getAttribute( 'data-nonce' ) ) + '&q=' + encodeURIComponent( q ), { credentials: 'same-origin' } )
				.then( function ( r ) { return r.json(); } )
				.then( function ( p ) {
					if ( q === asked && p && p.success ) {
						show( p.data );
					}
				} )
				.catch( function () { /* the search button still works */ } );
		}
		input.addEventListener( 'input', function () {
			window.clearTimeout( timer );
			timer = window.setTimeout( ask, 300 );
		} );
		root.querySelector( 'form' ).addEventListener( 'submit', function ( e ) {
			var links = out.querySelectorAll( 'a.button-primary' );
			if ( links.length === 1 && asked === input.value.trim() ) {
				e.preventDefault();
				window.location.assign( links[ 0 ].href );
			}
		} );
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

	/**
	 * Searchable category picker (admin service create/edit).
	 * Expects data-categories JSON: [{key,label},…] and hidden name=category + name=category_label.
	 */
	function MNS_Cat_Picker( root ) {
		if ( ! root || root.getAttribute( 'data-mns-cat-ready' ) ) {
			return;
		}
		root.setAttribute( 'data-mns-cat-ready', '1' );
		var input = root.querySelector( '[data-mns-cat-input]' );
		var list = root.querySelector( '[data-mns-cat-list]' );
		var keyIn = root.querySelector( 'input[type="hidden"][name="category"]' );
		var labIn = root.querySelector( 'input[type="hidden"][name="category_label"]' );
		var cats = [];
		try {
			cats = JSON.parse( root.getAttribute( 'data-categories' ) || '[]' ) || [];
		} catch ( err ) {
			cats = [];
		}
		if ( ! input || ! list || ! keyIn || ! labIn ) {
			return;
		}
		var selectedLabel = labIn.value || keyIn.value || '';

		function escAttr( s ) {
			return String( s || '' ).replace( /&/g, '&amp;' ).replace( /"/g, '&quot;' ).replace( /</g, '&lt;' );
		}

		function render( q ) {
			var qq = String( q || '' ).trim().toLowerCase();
			var html = '';
			var n = 0;
			cats.forEach( function ( row ) {
				var key = String( row.key || '' );
				var lab = String( row.label || key );
				var hay = ( lab + ' ' + key ).toLowerCase();
				if ( qq && hay.indexOf( qq ) < 0 ) {
					return;
				}
				if ( n >= 50 ) {
					return;
				}
				n++;
				var active = key === keyIn.value ? ' is-active' : '';
				html += '<button type="button" class="mns-picker-item' + active + '" role="option" data-key="' +
					escAttr( key ) + '" data-label="' + escAttr( lab ) + '"><span>' + escAttr( lab ) +
					'</span> <code class="mns-muted" dir="ltr">' + escAttr( key ) + '</code></button>';
			} );
			list.innerHTML = html || '<span class="mns-muted">دسته‌ای یافت نشد</span>';
			list.hidden = false;
			input.setAttribute( 'aria-expanded', 'true' );
		}

		function pick( key, lab ) {
			keyIn.value = key || '';
			labIn.value = lab || '';
			selectedLabel = lab || key || '';
			input.value = selectedLabel;
			list.hidden = true;
			input.setAttribute( 'aria-expanded', 'false' );
		}

		input.addEventListener( 'focus', function () {
			render( input.value );
		} );
		input.addEventListener( 'input', function () {
			render( input.value );
		} );
		input.addEventListener( 'keydown', function ( e ) {
			if ( e.key === 'Escape' ) {
				list.hidden = true;
				input.setAttribute( 'aria-expanded', 'false' );
				input.value = selectedLabel;
			}
		} );
		list.addEventListener( 'click', function ( e ) {
			var btn = e.target.closest && e.target.closest( '.mns-picker-item' );
			if ( ! btn ) {
				return;
			}
			pick( btn.getAttribute( 'data-key' ) || '', btn.getAttribute( 'data-label' ) || '' );
		} );
		document.addEventListener( 'click', function ( e ) {
			if ( ! root.contains( e.target ) ) {
				list.hidden = true;
				input.setAttribute( 'aria-expanded', 'false' );
				if ( keyIn.value ) {
					input.value = selectedLabel;
				}
			}
		} );
		var form = root.closest( 'form' );
		if ( form ) {
			form.addEventListener( 'submit', function ( e ) {
				if ( keyIn.value ) {
					return;
				}
				// No catalog yet (first service): accept typed label and slugify a key.
				if ( ! cats.length ) {
					var typed = String( input.value || '' ).trim();
					if ( typed ) {
						labIn.value = typed;
						keyIn.value = typed.toLowerCase().replace( /[^a-z0-9]+/g, '_' ).replace( /^_|_$/g, '' ) || 'other';
						return;
					}
				}
				e.preventDefault();
				input.focus();
				render( input.value );
				window.alert( 'لطفاً یک دسته از فهرست انتخاب کنید.' );
			} );
		}
	}

	window.MNS_Cat_Picker = MNS_Cat_Picker;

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

	/*
	 * Light AJAX forms: <form data-mns-ajax> posts to the same admin-post handler with X-MNS-Ajax;
	 * MNS_Admin_Ui::redirect()/fail() answer JSON. The page stays put, the result shows beside the button.
	 * Options: data-mns-ajax-remove="tr" (drop that ancestor on success),
	 *          data-mns-ajax-note="selector" (prepend the typed note to that list; created after the form if missing).
	 */
	function escHtml( str ) {
		return String( str ).replace( /[&<>"']/g, function ( c ) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ];
		} );
	}

	function announce( msg ) {
		var live = document.getElementById( 'mns-admin-live' );
		if ( live ) {
			live.textContent = msg;
		}
	}

	// Header menus (<details class="mns-menu">): close on outside click / Escape.
	document.addEventListener( 'click', function ( e ) {
		each( 'details.mns-menu[open]', function ( d ) {
			if ( ! d.contains( e.target ) ) {
				d.removeAttribute( 'open' );
			}
		} );
	} );
	document.addEventListener( 'keydown', function ( e ) {
		if ( 'Escape' === e.key ) {
			each( 'details.mns-menu[open]', function ( d ) {
				d.removeAttribute( 'open' );
			} );
		}
	} );

	document.addEventListener( 'submit', function ( e ) {
		var form = e.target;
		if ( ! form.matches || ! form.matches( 'form[data-mns-ajax]' ) || ! window.fetch ) {
			return;
		}
		e.preventDefault();
		e.stopImmediatePropagation();
		var btn = e.submitter || form.querySelector( '[type="submit"]' );
		var fd = new FormData( form );
		if ( btn && btn.name && ! fd.has( btn.name ) ) {
			fd.append( btn.name, btn.value || '1' );
		}
		var status = form.querySelector( '.mns-ajax-status' );
		if ( ! status ) {
			status = document.createElement( 'span' );
			status.className = 'mns-ajax-status';
			status.setAttribute( 'role', 'status' );
			if ( btn && btn.parentNode ) {
				btn.parentNode.insertBefore( status, btn.nextSibling );
			} else {
				form.appendChild( status );
			}
		}
		var noteField = form.querySelector( 'textarea[name="note"], input[name="note"]' );
		var noteText = noteField ? noteField.value.trim() : '';
		status.className = 'mns-ajax-status is-busy';
		status.textContent = 'در حال ذخیره…';
		if ( btn ) {
			btn.disabled = true;
		}
		fetch( form.getAttribute( 'action' ), { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-MNS-Ajax': '1' } } )
			.then( function ( r ) { return r.json().catch( function () { return null; } ); } )
			.then( function ( p ) {
				if ( btn ) {
					btn.disabled = false;
				}
				var ok = !! ( p && p.success );
				var msg = p && p.data && p.data.message ? p.data.message : ( ok ? 'ذخیره شد.' : 'ذخیره نشد؛ دوباره تلاش کنید.' );
				status.className = 'mns-ajax-status ' + ( ok ? 'is-ok' : 'is-error' );
				status.textContent = msg;
				announce( msg );
				if ( ! ok ) {
					return;
				}
				setTimeout( function () {
					if ( status.classList.contains( 'is-ok' ) ) {
						status.textContent = '';
						status.className = 'mns-ajax-status';
					}
				}, 3500 );
				var removeSel = form.getAttribute( 'data-mns-ajax-remove' );
				if ( removeSel ) {
					var gone = form.closest( removeSel );
					if ( gone ) {
						gone.classList.add( 'mns-row-done' );
						setTimeout( function () { gone.remove(); }, 400 );
					}
				}
				var noteSel = form.getAttribute( 'data-mns-ajax-note' );
				if ( noteSel !== null && noteText ) {
					var list = noteSel ? document.querySelector( noteSel ) : null;
					if ( ! list ) {
						list = document.createElement( 'ul' );
						list.className = 'mns-timeline mns-ajax-notes';
						form.parentNode.insertBefore( list, form.nextSibling );
					}
					var li = document.createElement( 'li' );
					li.className = 'is-note is-new';
					li.innerHTML = '<div class="mns-timeline__head"><strong>شما</strong><span class="mns-muted">همین حالا</span></div><div class="mns-timeline__note">' + escHtml( noteText ) + '</div>';
					list.insertBefore( li, list.firstChild );
					var empty = list.parentNode && list.parentNode.querySelector( '.mns-empty' );
					if ( empty ) {
						empty.remove();
					}
				}
				if ( noteField ) {
					noteField.value = '';
				}
			} )
			.catch( function () {
				if ( btn ) {
					btn.disabled = false;
				}
				status.className = 'mns-ajax-status is-error';
				status.textContent = 'اتصال برقرار نشد؛ دوباره تلاش کنید.';
			} );
	}, true );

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
		// UI polish: Persian digits, same separator as PHP MNS_Admin_Ui::money().
		return String( parseInt( n, 10 ) || 0 ).replace( /\B(?=(\d{3})+(?!\d))/g, ',' ).replace( /\d/g, function ( d ) { return '۰۱۲۳۴۵۶۷۸۹'[ d ]; } );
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
		var dateText = form.querySelector( '[data-mns-date-text]' );
		var dateHidden = form.querySelector( '[data-mns-date]' );
		var dateMsg = form.querySelector( '[data-mns-date-msg]' );
		var dayMap = {};
		try {
			dayMap = JSON.parse( ( dateText && dateText.getAttribute( 'data-days' ) ) || '{}' );
		} catch ( err ) {
			dayMap = {};
		}
		/* The Jalali field fills the date the form sends; a new day asks for the free slots again. */
		function syncDate() {
			if ( ! dateText || ! dateHidden ) {
				return;
			}
			var parts = String( dateText.value || '' ).replace( /[\u06F0-\u06F9]/g, function ( d ) {
				return String( d.charCodeAt( 0 ) - 0x06F0 );
			} ).trim().split( /[\/\-]/ );
			var key = parts.length === 3 ? parts[ 0 ] + '/' + ( '0' + parts[ 1 ] ).slice( -2 ) + '/' + ( '0' + parts[ 2 ] ).slice( -2 ) : '';
			var iso = dayMap[ key ] || '';
			if ( dateMsg ) {
				dateMsg.textContent = iso || ! dateText.value ? '' : 'این روز خارج از بازه‌ی ثبت سفارش است.';
			}
			if ( iso !== dateHidden.value ) {
				dateHidden.value = iso;
				dateHidden.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			}
		}
		if ( dateText ) {
			[ 'change', 'input', 'blur' ].forEach( function ( type ) {
				dateText.addEventListener( type, syncDate );
			} );
		}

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
						'<span class="mns-svc-name">' + svc.name + '</span> <span class="mns-muted mns-svc-range">' + faMoney( svc.price_from ) + ' تا ' + faMoney( svc.price_to ) + ' تومان</span></label>';
				} );
				cats.forEach( function ( oc ) {
					if ( String( oc.slug ) === String( cat.slug ) ) {
						return;
					}
					var block = '';
					( oc.services || [] ).forEach( function ( svc ) {
						extraCount++;
						block += '<label data-mns-extra-item data-search-text="' + ( svc.name + ' ' + oc.label ).replace( /"/g, '' ) + '"><input type="checkbox" name="extra_services[]" value="' + String( svc.id ) + '" data-price-from="' + svc.price_from + '" data-price-to="' + svc.price_to + '" data-requires-rx="' + ( svc.requires_rx ? '1' : '0' ) + '" /> ' +
							'<span class="mns-svc-name">' + svc.name + '</span> <span class="mns-muted mns-svc-range">' + faMoney( svc.price_from ) + ' تا ' + faMoney( svc.price_to ) + ' تومان</span></label>';
					} );
					if ( block ) {
						eh += '<details class="mns-manual-extra-cat" data-mns-extra-cat><summary><span>' + oc.label + '</span> <span class="mns-muted" data-mns-extra-count>۰</span></summary><div class="mns-manual-svc-list mns-manual-svc-list--extra">' + block + '</div></details>';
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
					badge.textContent = n.toLocaleString( 'fa-IR' );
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
			// A search opens the groups that have a match and puts away the others.
			extraWrap.querySelectorAll( '[data-mns-extra-cat]' ).forEach( function ( det ) {
				var hit = !! det.querySelector( '[data-mns-extra-item]:not([hidden])' );
				det.hidden = q !== '' && ! hit;
				det.open = q !== '' ? hit : !! det.querySelector( 'input:checked' );
			} );
		}

		/* The side box repeats what has been chosen, so it can be read back to the caller. */
		function updateSummary() {
			var put = function ( key, text ) {
				var el = form.querySelector( '[data-mns-sum="' + key + '"]' );
				if ( el ) {
					el.textContent = text || '—';
				}
			};
			var chosen = function ( selector ) {
				var sel = form.querySelector( selector );
				var opt = sel && sel.options[ sel.selectedIndex ];
				return opt && opt.value && opt.value !== '0' ? opt.textContent.trim() : '';
			};
			var names = [];
			form.querySelectorAll( 'input[name="primary_services[]"]:checked, input[name="extra_services[]"]:checked' ).forEach( function ( el ) {
				var name = el.parentNode.querySelector( '.mns-svc-name' );
				if ( name ) {
					names.push( name.textContent );
				}
			} );
			put( 'services', names.join( '، ' ) );
			var district = '';
			if ( distHidden && distSelect ) {
				for ( var i = 0; i < distSelect.options.length; i++ ) {
					if ( distSelect.options[ i ].value === distHidden.value && distHidden.value !== '0' ) {
						district = distSelect.options[ i ].textContent.trim();
					}
				}
			}
			put( 'area', [ chosen( '[data-mns-city]' ), district ].filter( Boolean ).join( '، ' ) );
			var slot = form.querySelector( 'input[name="slot"]:checked' );
			var slotText = slot ? slot.closest( '.mns-slot-pill' ).textContent.trim() : '';
			var day = dateHidden && dateHidden.value && dateText ? dateText.value : '';
			put( 'when', [ day.replace( /[0-9]/g, function ( d ) { return String.fromCharCode( 0x06F0 + Number( d ) ); } ), slotText ].filter( Boolean ).join( ' · ' ) );
		}
		[ 'change', 'click' ].forEach( function ( type ) {
			form.addEventListener( type, function () {
				window.setTimeout( updateSummary, 0 );
			} );
		} );
		document.addEventListener( 'click', function ( e ) {
			if ( e.target.closest && e.target.closest( '.mns-addr-pick' ) ) {
				window.setTimeout( updateSummary, 400 );
			}
		} );
		window.setTimeout( updateSummary, 400 );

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

		/* The slots are checked only when the operator presses the button; a changed choice makes the colours old. */
		var a13Run = 0; // answers of an earlier choice are ignored.
		var a13Found = {}; // slot => { state, message } of the last check.
		var a13Btn = form.querySelector( '[data-mns-a13-btn]' );
		var a13Label = form.querySelector( '[data-mns-a13-label]' );
		var A13_ASK = 'برای دیدن وضعیت بازه‌ها «بررسی بازه‌ها» را بزنید.';

		function a13Busy( on ) {
			if ( a13Btn ) {
				a13Btn.disabled = on;
				a13Btn.classList.toggle( 'is-busy', on );
			}
			if ( a13Label ) {
				a13Label.textContent = on ? 'در حال بررسی…' : 'بررسی بازه‌ها';
			}
		}

		function paintDots( state ) {
			if ( slotsRoot ) {
				slotsRoot.querySelectorAll( '[data-mns-slot-dot]' ).forEach( function ( d ) {
					setDot( d, state );
				} );
			}
		}

		/* The sentence and «اجبار ثبت» follow the slot that is picked, from the last answers. */
		function showPicked() {
			var picked = form.querySelector( 'input[name="slot"]:checked' );
			var found = picked ? a13Found[ picked.value ] : null;
			if ( a13Msg ) {
				a13Msg.textContent = found ? found.message : A13_ASK;
			}
			if ( forceWrap ) {
				forceWrap.hidden = ! found || found.state === 'green' || found.state === 'manual' || found.state === 'unknown';
			}
		}

		function queueA13() {
			a13Run++;
			a13Found = {};
			a13Busy( false );
			var force = form.querySelector( '[data-mns-force]' );
			var cat = catBySlug( catSel ? catSel.value : '' );
			var manual = !! ( cat && cat.manual_assign );
			if ( a13Btn ) {
				a13Btn.hidden = manual;
			}
			paintDots( manual ? 'manual' : 'unknown' );
			if ( a13Msg ) {
				a13Msg.textContent = manual ? a13Fallback( 'manual' ) : A13_ASK;
			}
			if ( forceWrap ) {
				forceWrap.hidden = true;
			}
			// A «force» ticked for an earlier choice must not travel with the new one.
			if ( force && a13Touched ) {
				force.checked = false;
			}
			a13Touched = true;
		}
		var a13Touched = false; // the first paint keeps what the server restored after an error.

		function setDot( dot, state ) {
			if ( ! dot ) {
				return;
			}
			dot.className = 'mns-slot-pill__dot is-' + state;
		}

		function runA13() {
			var ids = selectedServiceIds();
			var prov = ( form.querySelector( '[name="prov"]' ) || {} ).value || '';
			var city = ( form.querySelector( '[name="city_id"]' ) || {} ).value || '';
			var dist = distHidden ? distHidden.value : '0';
			var date = ( form.querySelector( '[name="date"]' ) || {} ).value || '';
			var genderEl = form.querySelector( 'input[name="gender"]:checked' );
			var gender = genderEl ? genderEl.value : '';
			var missing = ! ids.length ? 'برای دیدن بازه‌های آزاد، خدمت را انتخاب کنید.' : ( ! date || ! gender || ! city ? 'برای دیدن بازه‌های آزاد، تاریخ و نشانی را کامل کنید.' : '' );
			if ( missing || ! restBase ) {
				if ( a13Msg ) {
					a13Msg.textContent = missing;
				}
				return;
			}
			var run = ++a13Run;
			var slotInputs = form.querySelectorAll( 'input[name="slot"]' );
			var left = slotInputs.length;
			var failed = false;
			a13Found = {};
			a13Busy( true );
			paintDots( 'loading' );
			if ( forceWrap ) {
				forceWrap.hidden = true;
			}
			if ( a13Msg ) {
				a13Msg.textContent = 'در حال بررسی بازه‌ها…';
			}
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
				var done = function ( state, message ) {
					if ( run !== a13Run ) {
						return;
					}
					setDot( dot, state );
					a13Found[ slot ] = { state: state, message: message };
					failed = failed || state === 'unknown';
					left--;
					if ( left > 0 ) {
						return;
					}
					a13Busy( false );
					showPicked();
				};
				var broken = 'بررسی بازه‌ها ممکن نشد؛ کمی بعد دوباره دکمه را بزنید.';
				fetch( restBase.replace( /\/$/, '' ) + '/availability/check?' + q, {
					credentials: 'same-origin',
					headers: { 'X-WP-Nonce': nonce }
				} ).then( function ( r ) {
					return r.json();
				} ).then( function ( raw ) {
					// «_envelope=1» wraps the answer: { body: { ok, data }, status, headers }.
					var res = raw && raw.body ? raw.body : raw;
					var st = res && res.ok && res.data ? String( res.data.state || '' ) : '';
					if ( ! st ) {
						done( 'unknown', ( res && res.error && res.error.message ) || broken );
						return;
					}
					st = st === 'green' || st === 'yellow' || st === 'manual' ? st : 'red';
					done( st, res.data.message || a13Fallback( st ) );
				} ).catch( function () {
					done( 'unknown', broken );
				} );
			} );
		}

		if ( a13Btn ) {
			a13Btn.addEventListener( 'click', runA13 );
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
			if ( t.name === 'prov' || t.name === 'city_id' || t.name === 'date' || t.name === 'gender' ) {
				syncDistrictToHidden();
				maybeDistrictCards();
				queueA13();
			}
			if ( t.name === 'slot' && Object.keys( a13Found ).length ) {
				showPicked();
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
							liveSay( data && data.success ? 'ترتیب ذخیره شد' : 'خطا در ذخیره‌ی ترتیب' );
						} )
						.catch( function () { liveSay( 'خطا در ذخیره‌ی ترتیب' ); } );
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

	function initRejectForm() {
		each( '[data-mns-reject-form]', function ( form ) {
			var sel = form.querySelector( '[data-mns-reject-preset]' );
			var noteWrap = form.querySelector( '[data-mns-reject-note]' );
			var note = form.querySelector( '#reject_note' );
			if ( ! sel || ! noteWrap ) {
				return;
			}
			function sync() {
				var other = sel.value === '__other__';
				noteWrap.hidden = ! other;
				if ( note ) {
					if ( other ) {
						note.setAttribute( 'required', 'required' );
					} else {
						note.removeAttribute( 'required' );
						note.value = '';
					}
				}
			}
			sel.addEventListener( 'change', sync );
			sync();
		} );
	}

	initLocations();
	initNurseAdd();
	initSuggestPicks();
	initAssignBoard();
	initManualOrder();
	initNurseSvcFilter();
	initServiceAdmin();
	initRejectForm();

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
				el.parentNode.classList.toggle( 'mns-warn-text', sum !== 100 );
			}
		}
		refresh();
		each( '[data-mns-weight]', function ( input ) {
			if ( root.contains( input ) ) {
				input.addEventListener( 'input', refresh );
			}
		} );
		refresh();
	} );

	each( '[data-mns-reset-default]', function ( button ) {
		button.addEventListener( 'click', function () {
			var field = document.getElementById( button.getAttribute( 'data-mns-reset-default' ) );
			if ( ! field ) {
				return;
			}
			var value = button.getAttribute( 'data-default' );
			if ( field.type === 'checkbox' ) {
				field.checked = value === '1';
			} else {
				field.value = value;
			}
			field.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			button.parentNode.hidden = true;
			field.focus();
		} );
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

	each( '[data-mns-cat-picker]', function ( root ) {
		MNS_Cat_Picker( root );
	} );

	if ( ! document.getElementById( 'mns-admin-live' ) ) {
		var live = document.createElement( 'div' );
		live.id = 'mns-admin-live';
		live.className = 'screen-reader-text';
		live.setAttribute( 'aria-live', 'polite' );
		document.body.appendChild( live );
	}

	/* T-L.2 global search */
	/* Jalali calendar on admin date fields; without Persian WooCommerce the field stays a typed date. */
	( function initDatePickers() {
		var $ = window.jQuery;
		if ( ! $ || ! $.fn || ! $.fn.persianDatepicker ) {
			return;
		}
		var latin = function ( value ) {
			return String( value || '' ).replace( /[\u06F0-\u06F9]/g, function ( d ) { return String( d.charCodeAt( 0 ) - 0x06F0 ); } ).trim();
		};
		var arrow = function ( d ) {
			return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="' + d + '"/></svg>';
		};
		Array.prototype.forEach.call( document.querySelectorAll( 'input.mns-date-input' ), function ( input ) {
			var value = latin( input.value );
			var valid = /^\d{4}\/\d{1,2}\/\d{1,2}$/.test( value );
			input.value = valid ? value : '';
			input.setAttribute( 'autocomplete', 'off' );
			input.setAttribute( 'dir', 'ltr' );
			var options = {
				theme: 'mnsa',
				formatDate: 'YYYY/0M/0D',
				cellWidth: 36,
				cellHeight: 32,
				fontSize: 13,
				closeOnBlur: false,
				calendarPosition: { x: 0, y: 4 },
				prevArrow: arrow( 'm15 6-6 6 6 6' ),
				nextArrow: arrow( 'm9 6 6 6-6 6' ),
				onShow: function ( calendar ) {
					var rect = input.getBoundingClientRect();
					var width = calendar.outerWidth();
					var maxLeft = document.documentElement.clientWidth - width - 8;
					var left = Math.max( 8, Math.min( rect.right - width, maxLeft ) );
					this.calendarPosition.x = left - rect.left;
				},
				onSelect: function () {
					this.selectedDate = input.value;
					input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
				}
			};
			if ( valid ) {
				options.selectedDate = value;
			}
			/* a field that only takes some days greys the others out */
			if ( input.getAttribute( 'data-min' ) ) {
				options.startDate = input.getAttribute( 'data-min' );
				options.endDate = input.getAttribute( 'data-max' );
			}
			$( input ).persianDatepicker( options );
			var picker = $( input ).data( 'persianDatepicker' );
			/* with limits the library selects the first day itself: put the chosen one back */
			if ( picker && valid && options.startDate ) {
				picker.selectedDate = value;
				input.value = value;
			}
			if ( picker && ! valid ) {
				/* an empty field leaves the library without a month («undefined» cells): start at today */
				input.value = '';
				picker.persianDate = picker.now();
				picker.persianDate.formatDate = options.formatDate;
				picker.render();
			}
			input.addEventListener( 'keydown', function ( e ) {
				if ( e.key === 'Backspace' || e.key === 'Delete' ) {
					e.preventDefault();
					input.value = '';
				}
			} );
		} );
	}() );

	/* SMS page: the text as a Faraz pattern ({code} becomes %code%), ready to paste into their panel. */
	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest && e.target.closest( '[data-mns-copy-pattern]' );
		if ( ! btn ) {
			return;
		}
		var area = document.getElementById( btn.getAttribute( 'data-mns-copy-pattern' ) );
		var label = btn.querySelector( '[data-mns-copy-label]' );
		if ( ! area || ! label ) {
			return;
		}
		var text = area.value.replace( /\r\n/g, '\n' ).replace( /[{%]([a-z_]+)[}%]/g, function ( all, name ) {
			// Faraz eats a name that starts with two hex characters («date» → «vdate»).
			return '%' + ( /^[0-9a-fA-F]{2}/.test( name ) ? 'v' : '' ) + name + '%';
		} ).trim();
		var say = function ( ok ) {
			label.textContent = ok ? 'کپی شد' : 'کپی نشد';
			window.clearTimeout( btn.mnsTimer );
			btn.mnsTimer = window.setTimeout( function () {
				label.textContent = 'کپی پترن فراز';
			}, 1600 );
		};
		var fallback = function () {
			var box = document.createElement( 'textarea' );
			box.value = text;
			box.style.position = 'fixed';
			box.style.opacity = '0';
			document.body.appendChild( box );
			box.select();
			var ok = false;
			try {
				ok = document.execCommand( 'copy' );
			} catch ( err ) {
				ok = false;
			}
			box.remove();
			say( ok );
		};
		if ( navigator.clipboard && navigator.clipboard.writeText ) {
			navigator.clipboard.writeText( text ).then( function () {
				say( true );
			}, fallback );
		} else {
			fallback();
		}
	} );

	/* SMS page: create a pattern in the Faraz panel, one text or every text that has no code yet. */
	( function initFarazPatterns() {
		var box = document.querySelector( '[data-mns-pattern-box]' );
		if ( ! box || ! cfg.ajaxUrl ) {
			return;
		}
		var host = box.getAttribute( 'data-host' ) || '';
		var field = function ( event, kind ) {
			return document.getElementById( 'sms_' + kind + '_' + event );
		};
		var title = function ( btn ) {
			var block = btn.closest( '.mns-set-block' );
			var head = block && block.querySelector( '.mns-set-block__title' );
			return head ? head.textContent.trim() : btn.getAttribute( 'data-mns-make-pattern' );
		};
		function make( btn ) {
			var event = btn.getAttribute( 'data-mns-make-pattern' );
			var area = field( event, 'template' );
			var code = field( event, 'pattern' );
			var label = btn.querySelector( '[data-mns-make-label]' );
			var msg = btn.parentNode.querySelector( '[data-mns-make-msg]' );
			var body = new URLSearchParams();
			body.set( 'action', 'mns_sms_make_pattern' );
			body.set( '_ajax_nonce', box.getAttribute( 'data-nonce' ) );
			body.set( 'event', event );
			body.set( 'template', area ? area.value : '' );
			btn.disabled = true;
			label.textContent = 'در حال ساخت…';
			msg.textContent = '';
			msg.classList.remove( 'is-error' );
			var finish = function ( ok, text, stop ) {
				btn.disabled = false;
				label.textContent = 'ساخت پترن در فراز';
				msg.textContent = text;
				msg.classList.toggle( 'is-error', ! ok );
				return { ok: ok, text: text, stop: !! stop };
			};
			return fetch( cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } ).then( function ( r ) {
				return r.json();
			} ).then( function ( res ) {
				var data = ( res && res.data ) || {};
				if ( data.code && code ) {
					code.value = data.code;
				}
				if ( res && res.success ) {
					return finish( true, 'ساخته و ذخیره شد: ' + data.code );
				}
				return finish( false, data.message || 'ساخت پترن ممکن نشد.', data.stop );
			} ).catch( function () {
				// The answer was lost: the pattern may exist, so «create all» does not carry on blindly.
				return finish( false, 'پاسخی نرسید؛ پیش از تلاش دوباره فهرست پترن‌ها را در فراز ببینید.', true );
			} );
		}
		document.addEventListener( 'click', function ( e ) {
			var btn = e.target.closest && e.target.closest( '[data-mns-make-pattern]' );
			if ( ! btn || btn.disabled ) {
				return;
			}
			var code = field( btn.getAttribute( 'data-mns-make-pattern' ), 'pattern' );
			var ask = 'یک پترن تازه با آدرس ' + host + ' در حساب فراز ساخته شود؟';
			if ( code && code.value.trim() ) {
				ask += ' کد قبلی (' + code.value.trim() + ') در این صفحه جایگزین می‌شود.';
			}
			if ( window.confirm( ask ) ) {
				make( btn );
			}
		} );
		var all = box.querySelectorAll( '[data-mns-make-all]' );
		var progress = box.querySelector( '[data-mns-make-progress]' );
		var errors = box.querySelector( '[data-mns-make-errors]' );
		var lock = function ( on ) {
			Array.prototype.forEach.call( all, function ( b ) {
				b.disabled = on;
			} );
		};
		/* One after the other: «empty» takes the texts without a code, «again» takes every text. */
		var sendAll = function ( again ) {
			var queue = Array.prototype.filter.call( document.querySelectorAll( '[data-mns-make-pattern]' ), function ( btn ) {
				var code = field( btn.getAttribute( 'data-mns-make-pattern' ), 'pattern' );
				return code && ( again || ! code.value.trim() );
			} );
			if ( ! queue.length ) {
				progress.textContent = 'همه‌ی پیامک‌ها کد پترن دارند.';
				return;
			}
			var total = queue.length;
			var ask = total.toLocaleString( 'fa-IR' ) + ' پترن با آدرس ' + host + ' یکی‌یکی در حساب فراز ساخته شود؟';
			if ( again ) {
				ask += ' کدهای پترن فعلی این صفحه با کدهای تازه جایگزین می‌شوند و پترن‌های قبلی در فراز می‌مانند.';
			}
			if ( ! window.confirm( ask ) ) {
				return;
			}
			var done = 0;
			var failed = 0;
			lock( true );
			errors.textContent = '';
			var next = function () {
				var btn = queue.shift();
				if ( ! btn ) {
					lock( false );
					progress.textContent = 'پایان: ' + done.toLocaleString( 'fa-IR' ) + ' ساخته شد، ' + failed.toLocaleString( 'fa-IR' ) + ' ناموفق.';
					return;
				}
				progress.textContent = 'در حال ساخت ' + ( done + failed + 1 ).toLocaleString( 'fa-IR' ) + ' از ' + total.toLocaleString( 'fa-IR' ) + '…';
				make( btn ).then( function ( res ) {
					if ( res.ok ) {
						done++;
					} else {
						failed++;
						var li = document.createElement( 'li' );
						li.textContent = title( btn ) + ': ' + res.text;
						errors.appendChild( li );
					}
					if ( res.stop ) {
						queue.length = 0;
					}
					window.setTimeout( next, 1200 );
				} );
			};
			next();
		};
		Array.prototype.forEach.call( all, function ( b ) {
			b.addEventListener( 'click', function () {
				sendAll( 'again' === b.getAttribute( 'data-mns-make-all' ) );
			} );
		} );
	}() );

	( function initGlobalSearch() {
		var wrap = document.querySelector( '.mns-admin-wrap, .wrap' );
		if ( ! wrap || ! cfg.ajaxUrl || ! cfg.searchNonce ) {
			return;
		}
		if ( document.getElementById( 'mns-global-search' ) ) {
			return;
		}
		// Service editor: keep the title row WP-native (h1 + page-title-action only).
		if ( /[?&]page=mns-services\b/.test( window.location.search ) && /[?&]edit=/.test( window.location.search ) ) {
			return;
		}
		// Order monitor has its own search and filters.
		if ( /[?&]page=mns-monitor\b/.test( window.location.search ) ) {
			return;
		}
		// Nurses list/detail: ARP-style title row — no global search field.
		if ( /[?&]page=mns-nurses\b/.test( window.location.search ) ) {
			return;
		}
		var box = document.createElement( 'div' );
		box.id = 'mns-global-search';
		box.className = 'mns-global-search';
		box.innerHTML = '<label class="screen-reader-text" for="mns-gs-input">جستجوی سراسری</label>' +
			'<input type="search" id="mns-gs-input" class="mns-global-search__input" placeholder="جستجو ( / ) — کد، موبایل، نام…" autocomplete="off" />' +
			'<div class="mns-global-search__drop" id="mns-gs-drop" hidden></div>';
		var header = wrap.querySelector( 'h1' );
		var headerEnd = wrap.querySelector( 'hr.wp-header-end' );
		if ( headerEnd && headerEnd.parentNode === wrap ) {
			// UI polish: sit on the title row (inline-end side) instead of splitting title and its action buttons.
			box.classList.add( 'mns-global-search--head' );
			wrap.insertBefore( box, headerEnd );
		} else if ( header && header.parentNode ) {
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
				html = '<p class="mns-muted">موردی یافت نشد. Enter برای صفحه‌ی نتایج.</p>';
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

/* =====================================================================
   Service editor (one page): checklist blocks, patient questions, option chips, live preview.
   Markup: admin/views/service-edit.php ([data-mns-svc-ed]).
   ===================================================================== */
( function () {
	var form = document.querySelector( '[data-mns-svc-ed]' );
	if ( ! form ) {
		return;
	}
	function $( sel, root ) { return ( root || form ).querySelector( sel ); }
	function $$( sel, root ) { return Array.prototype.slice.call( ( root || form ).querySelectorAll( sel ) ); }
	function parse( attr, fb ) { try { return JSON.parse( form.getAttribute( attr ) || '' ) || fb; } catch ( e ) { return fb; } }
	function clone( o ) { return JSON.parse( JSON.stringify( o ) ); }
	function fa( v ) { return String( v == null ? '' : v ).replace( /\d/g, function ( d ) { return '۰۱۲۳۴۵۶۷۸۹'[ d ]; } ); }
	function en( v ) { return String( v == null ? '' : v ).replace( /[۰-۹]/g, function ( d ) { return '۰۱۲۳۴۵۶۷۸۹'.indexOf( d ); } ).replace( /[٠-٩]/g, function ( d ) { return '٠١٢٣٤٥٦٧٨٩'.indexOf( d ); } ); }
	function h( tag, cls, text ) {
		var n = document.createElement( tag );
		if ( cls ) { n.className = cls; }
		if ( text != null ) { n.textContent = text; }
		return n;
	}
	function icon( name ) { var s = h( 'span', 'dashicons dashicons-' + name ); s.setAttribute( 'aria-hidden', 'true' ); return s; }
	function iconBtn( name, label, cls ) {
		var b = h( 'button', 'mns-ed-ibtn' + ( cls ? ' ' + cls : '' ) );
		b.type = 'button';
		b.setAttribute( 'aria-label', label );
		b.title = label;
		b.appendChild( icon( name ) );
		return b;
	}
	function money( v ) { var n = parseInt( en( v ).replace( /\D/g, '' ), 10 ) || 0; return fa( n.toLocaleString( 'en-US' ) ); }

	var TYPES = parse( 'data-types', {} );
	var QTYPES = parse( 'data-q-types', {} );
	var PARTS = parse( 'data-vital-parts', {} );
	var DEFAULT_STEPS = parse( 'data-cl-default', [] );
	var cl = parse( 'data-cl', { mode: 'none', steps: [] } );
	if ( ! Array.isArray( cl.steps ) ) { cl.steps = []; }
	var questions = parse( 'data-questions', [] );
	var active = 0;
	var dirty = false;

	var sectionsHost = $( '[data-mns-clb2-sections]' );
	var qList = $( '[data-mns-qb-list]' );
	var modeEl = $( '[data-mns-ed-cl-mode]' );
	var dirtyEl = $( '[data-mns-ed-dirty]' );

	function touch( isChecklist ) {
		dirty = true;
		if ( isChecklist && cl.mode !== 'custom' ) { cl.mode = 'custom'; }
		if ( dirtyEl ) { dirtyEl.textContent = 'تغییرات ذخیره‌نشده دارید'; dirtyEl.classList.add( 'is-dirty' ); }
		paintMode();
		preview();
		counts();
		/* A change made in the builder shows in the price table; the table never redraws under the cursor. */
		if ( exHost && ! exHost.contains( document.activeElement ) ) { renderExtras(); }
	}

	/* ---- «extra» questions and their prices as one table (same objects as the builder) ---- */
	var exHost = $( '[data-mns-ex]' );
	function extraRefs() {
		var out = [];
		( cl.steps || [] ).forEach( function ( s ) {
			( s.fields || [] ).forEach( function ( f ) { if ( f.type === 'extra' ) { out.push( { sec: s, field: f } ); } } );
		} );
		return out;
	}
	function toNumber( v ) { return parseInt( en( v ).replace( /[^0-9]/g, '' ), 10 ) || 0; }
	function grouped( n ) { return fa( Number( n || 0 ).toLocaleString( 'en-US' ) ); }
	/* Redraws the builder and the figures after a change typed in the table. */
	function fromTable() {
		touch( true );
		var sum = exHost.querySelector( '[data-mns-ex-range]' );
		if ( sum ) { sum.textContent = rangeText(); }
		var badge = $( '[data-mns-ed-count-ex]' );
		if ( badge ) { badge.textContent = fa( extraRefs().length ); }
	}
	function rangeText() {
		var base = toNumber( ( $( '[data-mns-ed-pfrom]' ) || {} ).value || '' );
		return 'قیمت این خدمت: از ' + grouped( base ) + ' تا ' + grouped( maxPrice() ) + ' تومان';
	}
	function renderExtras() {
		if ( ! exHost ) { return; }
		var refs = extraRefs();
		var badge = $( '[data-mns-ed-count-ex]' );
		if ( badge ) { badge.textContent = fa( refs.length ); }
		exHost.innerHTML = '';
		if ( ! refs.length ) {
			exHost.appendChild( h( 'p', 'mns-ex__empty', 'برای این خدمت خدمت اضافه‌ای تعریف نشده است.' ) );
		} else {
			var table = h( 'table', 'widefat striped mns-ex' );
			var head = h( 'tr' );
			[ 'عنوان', 'قیمت هر بار (تومان)', 'بیشترین تعداد', 'حداکثر مبلغ', '' ].forEach( function ( t ) { head.appendChild( h( 'th', '', t ) ); } );
			table.appendChild( h( 'thead' ) ).appendChild( head );
			var body = table.appendChild( h( 'tbody' ) );
			refs.forEach( function ( ref ) {
				var f = ref.field;
				var tr = h( 'tr' );
				var most = h( 'strong' );
				var showMost = function () { most.textContent = grouped( ( Number( f.price ) || 0 ) * ( Number( f.max_qty ) || 1 ) ) + ' تومان'; };

				var label = h( 'input', 'mns-ex__label' );
				label.type = 'text'; label.value = f.label || ''; label.maxLength = 120; label.placeholder = 'مثلاً تزریق اضافه';
				label.setAttribute( 'aria-label', 'عنوان خدمت اضافه' );
				label.addEventListener( 'input', function () { f.label = label.value; fromTable(); } );
				label.addEventListener( 'change', renderSections );

				var price = h( 'input', 'mns-ex__price' );
				price.type = 'text'; price.inputMode = 'numeric'; price.dir = 'ltr';
				price.value = Number( f.price || 0 ).toLocaleString( 'en-US' );
				price.setAttribute( 'aria-label', 'قیمت هر بار، ' + ( f.label || '' ) );
				price.addEventListener( 'input', function () { f.price = toNumber( price.value ); showMost(); fromTable(); } );
				price.addEventListener( 'change', function () { price.value = Number( f.price || 0 ).toLocaleString( 'en-US' ); renderSections(); } );

				var qty = h( 'select' );
				qty.setAttribute( 'aria-label', 'بیشترین تعداد، ' + ( f.label || '' ) );
				for ( var q = 1; q <= 20; q++ ) { var o = h( 'option', '', fa( q ) ); o.value = q; if ( ( Number( f.max_qty ) || 1 ) === q ) { o.selected = true; } qty.appendChild( o ); }
				qty.addEventListener( 'change', function () { f.max_qty = parseInt( qty.value, 10 ); showMost(); fromTable(); renderSections(); } );

				var del = iconBtn( 'trash', 'حذف', 'is-danger' );
				del.addEventListener( 'click', function () {
					if ( ! window.confirm( '«' + ( f.label || 'این مورد' ) + '» حذف شود؟' ) ) { return; }
					var at = ref.sec.fields.indexOf( f );
					if ( at > -1 ) { ref.sec.fields.splice( at, 1 ); }
					fromTable(); renderExtras(); renderSections();
				} );

				showMost();
				[ label, price, qty, most, del ].forEach( function ( node, i ) {
					var td = h( 'td', i === 4 ? 'mns-ex__end' : '' );
					td.appendChild( node );
					if ( i === 0 && f.shared ) { td.appendChild( h( 'span', 'mns-ex__note', 'مشترک: در سفارش چندخدمتی فقط یک بار پرسیده می‌شود' ) ); }
					tr.appendChild( td );
				} );
				body.appendChild( tr );
			} );
			exHost.appendChild( table );
		}
		var range = h( 'p', 'mns-ex__range', rangeText() );
		range.setAttribute( 'data-mns-ex-range', '' );
		exHost.appendChild( range );
	}
	var exAdd = $( '[data-mns-ex-add]' );
	if ( exAdd ) {
		exAdd.addEventListener( 'click', function () {
			var refs = extraRefs();
			var sec = refs.length ? refs[ refs.length - 1 ].sec : null;
			if ( ! sec ) {
				( cl.steps || [] ).forEach( function ( s ) { if ( ! sec && s.title === 'خدمات اضافه' ) { sec = s; } } );
			}
			if ( ! sec ) { sec = { key: '', title: 'خدمات اضافه', hint: '', needs: '', fields: [] }; cl.steps.push( sec ); }
			if ( ! Array.isArray( sec.fields ) ) { sec.fields = []; }
			var field = newField( 'extra' );
			sec.fields.push( field );
			fromTable(); renderExtras(); renderSections();
			var inputs = exHost.querySelectorAll( '.mns-ex__label' );
			if ( inputs.length ) { inputs[ inputs.length - 1 ].focus(); inputs[ inputs.length - 1 ].select(); }
		} );
	}
	var baseInput = $( '[data-mns-ed-pfrom]' );
	if ( baseInput ) {
		baseInput.addEventListener( 'input', function () {
			var sum = exHost && exHost.querySelector( '[data-mns-ex-range]' );
			if ( sum ) { sum.textContent = rangeText(); }
		} );
	}
	window.addEventListener( 'beforeunload', function ( e ) {
		if ( dirty ) { e.preventDefault(); e.returnValue = ''; }
	} );
	form.addEventListener( 'input', function ( e ) {
		if ( e.target.closest( '[data-mns-clb2], [data-mns-qb], [data-mns-ex]' ) ) { return; }
		touch( false );
	} );
	form.addEventListener( 'change', function ( e ) {
		if ( e.target.closest( '[data-mns-clb2], [data-mns-qb], [data-mns-ex]' ) ) { return; }
		touch( false );
	} );

	/* ---------- chip editor (options lists) ---------- */
	function chipEditor( host, values, onChange, placeholder ) {
		host.innerHTML = '';
		host.classList.add( 'mns-chipedit' );
		function draw() {
			host.innerHTML = '';
			values.forEach( function ( v, i ) {
				var c = h( 'span', 'mns-chipedit__chip' );
				c.appendChild( h( 'span', '', v ) );
				var x = h( 'button', 'mns-chipedit__x', '×' );
				x.type = 'button';
				x.setAttribute( 'aria-label', 'حذف ' + v );
				x.addEventListener( 'click', function () { values.splice( i, 1 ); draw(); onChange( values ); } );
				c.appendChild( x );
				host.appendChild( c );
			} );
			var inp = h( 'input', 'mns-chipedit__in' );
			inp.type = 'text';
			inp.placeholder = placeholder || 'گزینه‌ی جدید + Enter';
			inp.addEventListener( 'keydown', function ( e ) {
				if ( e.key === 'Enter' || e.key === ',' || e.key === '،' ) {
					e.preventDefault();
					add();
				} else if ( e.key === 'Backspace' && inp.value === '' && values.length ) {
					values.pop(); draw(); onChange( values );
				}
			} );
			inp.addEventListener( 'blur', add );
			function add() {
				var v = inp.value.trim();
				if ( v && values.indexOf( v ) < 0 ) { values.push( v ); draw(); onChange( values ); host.querySelector( 'input' ).focus(); }
				else { inp.value = ''; }
			}
			host.appendChild( inp );
		}
		draw();
	}
	$$( '[data-mns-chipedit]' ).forEach( function ( box ) {
		var src = $( '[data-mns-chipedit-src]', box );
		var ui = $( '[data-mns-chipedit-ui]', box );
		var vals = src.value.split( /\r?\n/ ).map( function ( s ) { return s.trim(); } ).filter( Boolean );
		chipEditor( ui, vals, function ( v ) { src.value = v.join( '\n' ); touch( false ); } );
	} );

	/* ---------- checklist builder ---------- */
	function newField( type ) {
		var label = { check: 'مورد جدید', choice: 'سؤال انتخابی', multi: 'چند انتخابی', number: 'عدد', text: 'متن کوتاه', note: 'توضیحات', bp: 'فشار خون', vitals: 'علائم حیاتی', pain: 'شدت درد بیمار', photo: 'عکس', extra: 'خدمت اضافه', guide: 'متن راهنما برای پرستار' }[ type ] || 'مورد جدید';
		var f = { key: '', type: type, label: label, help: '', shared: false, required: type !== 'guide' && type !== 'note' && type !== 'photo' && type !== 'extra' };
		if ( type === 'extra' ) { f.price = 0; f.max_qty = 1; }
		if ( type === 'choice' || type === 'multi' ) { f.options = [ 'گزینه ۱', 'گزینه ۲' ]; }
		if ( type === 'number' ) { f.unit = ''; f.min = null; f.max = null; f.warn_min = null; f.warn_max = null; }
		if ( type === 'vitals' ) { f.parts = [ 'bp', 'pulse', 'temp' ]; }
		if ( type === 'photo' ) { f.max_count = 1; }
		if ( type === 'guide' ) { f.tone = 'info'; }
		if ( type === 'text' || type === 'note' ) { f.max_len = type === 'note' ? 1000 : 200; }
		return f;
	}
	function move( arr, from, to ) {
		if ( to < 0 || to >= arr.length ) { return; }
		var x = arr.splice( from, 1 )[ 0 ];
		arr.splice( to, 0, x );
	}
	var drag = null;

	function settingsFor( f, onChange ) {
		var box = h( 'div', 'mns-clb2__set' );
		function row( label, control ) {
			var r = h( 'label', 'mns-clb2__setrow' );
			r.appendChild( h( 'span', '', label ) );
			r.appendChild( control );
			box.appendChild( r );
		}
		function input( val, cb, attrs ) {
			var i = h( 'input' );
			i.type = 'text';
			i.value = val == null ? '' : fa( val );
			Object.keys( attrs || {} ).forEach( function ( k ) { i.setAttribute( k, attrs[ k ] ); } );
			i.addEventListener( 'input', function () { cb( i.value ); onChange(); } );
			return i;
		}
		if ( f.type !== 'guide' ) {
			row( 'راهنمای کوتاه زیر سؤال', input( f.help, function ( v ) { f.help = v; }, { placeholder: 'اختیاری' } ) );
		}
		if ( f.type === 'choice' || f.type === 'multi' ) {
			var ce = h( 'div' );
			chipEditor( ce, f.options || ( f.options = [] ), function () { syncNormal(); onChange(); } );
			row( 'گزینه‌ها', ce );
			if ( f.type === 'choice' ) {
				var sel = h( 'select' );
				var syncNormal = function () {
					sel.innerHTML = '';
					var o0 = h( 'option', '', '— ندارد —' ); o0.value = ''; sel.appendChild( o0 );
					( f.options || [] ).forEach( function ( o ) { var op = h( 'option', '', o ); op.value = o; if ( f.normal === o ) { op.selected = true; } sel.appendChild( op ); } );
					if ( f.normal && ( f.options || [] ).indexOf( f.normal ) < 0 ) { f.normal = ''; }
				};
				syncNormal();
				sel.addEventListener( 'change', function () { f.normal = sel.value; onChange(); } );
				row( 'پاسخ معمول (برای دکمه‌ی «همه عادی»)', sel );
			} else {
				var syncNormal = function () {};
			}
		}
		if ( f.type === 'number' ) {
			var num = function ( k ) { return input( f[ k ], function ( v ) { v = en( v ).trim(); f[ k ] = v === '' ? null : parseFloat( v ); }, { inputmode: 'decimal', dir: 'ltr', class: 'mns-clb2__num' } ); };
			row( 'واحد', input( f.unit, function ( v ) { f.unit = v; }, { placeholder: 'مثلاً mmHg یا °C' } ) );
			var rng = h( 'span', 'mns-clb2__range' );
			rng.appendChild( h( 'small', '', 'حداقل ممکن' ) ); rng.appendChild( num( 'min' ) );
			rng.appendChild( h( 'small', '', 'حداکثر ممکن' ) ); rng.appendChild( num( 'max' ) );
			row( 'بازه‌ی مجاز', rng );
			var nrm = h( 'span', 'mns-clb2__range' );
			nrm.appendChild( h( 'small', '', 'از' ) ); nrm.appendChild( num( 'warn_min' ) );
			nrm.appendChild( h( 'small', '', 'تا' ) ); nrm.appendChild( num( 'warn_max' ) );
			row( 'بازه‌ی طبیعی (بیرون از آن هشدار)', nrm );
		}
		if ( f.type === 'vitals' ) {
			var parts = h( 'span', 'mns-clb2__parts' );
			Object.keys( PARTS ).forEach( function ( p ) {
				var l = h( 'label' );
				var c = h( 'input' ); c.type = 'checkbox'; c.checked = ( f.parts || [] ).indexOf( p ) > -1;
				c.addEventListener( 'change', function () {
					f.parts = Object.keys( PARTS ).filter( function ( k ) { var cb = parts.querySelector( '[data-p="' + k + '"]' ); return cb && cb.checked; } );
					onChange();
				} );
				c.setAttribute( 'data-p', p );
				l.appendChild( c ); l.appendChild( document.createTextNode( PARTS[ p ] ) );
				parts.appendChild( l );
			} );
			row( 'موارد اندازه‌گیری', parts );
		}
		if ( f.type === 'photo' ) {
			var mc = h( 'select' );
			[ 1, 2, 3, 4 ].forEach( function ( n ) { var o = h( 'option', '', fa( n ) ); o.value = n; if ( ( f.max_count || 1 ) === n ) { o.selected = true; } mc.appendChild( o ); } );
			mc.addEventListener( 'change', function () { f.max_count = parseInt( mc.value, 10 ); onChange(); } );
			row( 'حداکثر تعداد عکس', mc );
		}
		if ( f.type === 'extra' ) {
			row( 'قیمت هر بار (تومان)', input( f.price, function ( v ) { f.price = parseInt( en( v ).replace( /\D+/g, '' ), 10 ) || 0; }, { inputmode: 'numeric', dir: 'ltr', placeholder: 'مثلاً ۸۰۰۰۰' } ) );
			var mq = h( 'select' );
			for ( var q = 1; q <= 20; q++ ) { var qo = h( 'option', '', fa( q ) ); qo.value = q; if ( ( f.max_qty || 1 ) === q ) { qo.selected = true; } mq.appendChild( qo ); }
			mq.addEventListener( 'change', function () { f.max_qty = parseInt( mq.value, 10 ); onChange(); } );
			row( 'بیشترین تعداد در یک مراجعه', mq );
		}
		if ( f.type === 'guide' ) {
			var tone = h( 'select' );
			[ [ 'info', 'آبی (اطلاع)' ], [ 'warn', 'زرد (هشدار)' ] ].forEach( function ( t ) { var o = h( 'option', '', t[ 1 ] ); o.value = t[ 0 ]; if ( ( f.tone || 'info' ) === t[ 0 ] ) { o.selected = true; } tone.appendChild( o ); } );
			tone.addEventListener( 'change', function () { f.tone = tone.value; onChange(); } );
			row( 'رنگ', tone );
		}
		return box;
	}

	function fieldRow( f, si, fi ) {
		var sec = cl.steps[ si ];
		var li = h( 'li', 'mns-clb2__f mns-clb2__f--' + f.type );
		li.setAttribute( 'data-fi', fi );
		var top = h( 'div', 'mns-clb2__frow' );
		var handle = h( 'span', 'mns-clb2__handle dashicons dashicons-menu' );
		handle.title = 'کشیدن برای جابه‌جایی';
		handle.addEventListener( 'mousedown', function () { li.draggable = true; } );
		li.addEventListener( 'dragstart', function ( e ) { drag = { si: si, fi: fi }; li.classList.add( 'is-drag' ); e.dataTransfer.effectAllowed = 'move'; try { e.dataTransfer.setData( 'text/plain', 'f' ); } catch ( err ) {} } );
		li.addEventListener( 'dragend', function () { li.draggable = false; li.classList.remove( 'is-drag' ); drag = null; } );
		li.addEventListener( 'dragover', function ( e ) { if ( drag ) { e.preventDefault(); li.classList.add( 'is-over' ); } } );
		li.addEventListener( 'dragleave', function () { li.classList.remove( 'is-over' ); } );
		li.addEventListener( 'drop', function ( e ) {
			e.preventDefault();
			li.classList.remove( 'is-over' );
			if ( ! drag ) { return; }
			var item = cl.steps[ drag.si ].fields.splice( drag.fi, 1 )[ 0 ];
			var to = fi;
			if ( drag.si === si && drag.fi < fi ) { to = fi - 1; }
			var r = li.getBoundingClientRect();
			if ( e.clientY > r.top + r.height / 2 ) { to++; }
			cl.steps[ si ].fields.splice( to, 0, item );
			drag = null;
			touch( true );
			renderSections();
		} );
		top.appendChild( handle );
		var tmeta = TYPES[ f.type ] || [ f.type, 'marker' ];
		var badge = h( 'span', 'mns-clb2__type' );
		badge.appendChild( icon( tmeta[ 1 ] ) );
		badge.appendChild( h( 'span', '', tmeta[ 0 ] ) );
		top.appendChild( badge );
		var lab = h( f.type === 'guide' ? 'textarea' : 'input', 'mns-clb2__label' );
		if ( f.type !== 'guide' ) { lab.type = 'text'; } else { lab.rows = 2; }
		lab.value = f.label || '';
		lab.setAttribute( 'aria-label', 'عنوان' );
		lab.maxLength = f.type === 'guide' ? 300 : 120;
		lab.addEventListener( 'input', function () { f.label = lab.value; touch( true ); } );
		top.appendChild( lab );
		if ( f.type === 'extra' ) {
			/* the price stands where «required» would: an extra is never required */
			var priceTag = h( 'span', 'mns-clb2__req', '' );
			var showPrice = function () { priceTag.textContent = '+ ' + fa( Number( f.price || 0 ).toLocaleString( 'en-US' ) ) + ( ( f.max_qty || 1 ) > 1 ? ' × ' + fa( f.max_qty ) : '' ); };
			showPrice();
			li.addEventListener( 'input', showPrice );
			li.addEventListener( 'change', showPrice );
			top.appendChild( priceTag );
		} else if ( f.type !== 'guide' ) {
			var req = h( 'label', 'mns-clb2__req' );
			var rc = h( 'input' ); rc.type = 'checkbox'; rc.checked = !! f.required;
			rc.addEventListener( 'change', function () { f.required = rc.checked; touch( true ); } );
			req.appendChild( rc ); req.appendChild( document.createTextNode( 'الزامی' ) );
			top.appendChild( req );
		}
		/* shared between services: with several services in one order it is asked only in the first one */
		var once = h( 'label', 'mns-clb2__req mns-clb2__shared' );
		once.title = 'اگر یک سفارش چند خدمت داشته باشد، موردِ مشترک با همین نوع و همین متن فقط در اولین خدمت نشان داده می‌شود.';
		var oc = h( 'input' ); oc.type = 'checkbox'; oc.checked = !! f.shared;
		oc.addEventListener( 'change', function () { f.shared = oc.checked; touch( true ); } );
		once.appendChild( oc ); once.appendChild( document.createTextNode( 'مشترک' ) );
		top.appendChild( once );
		var more = iconBtn( 'admin-generic', 'تنظیمات', 'mns-clb2__more' );
		var up = iconBtn( 'arrow-up-alt2', 'بالا' );
		var down = iconBtn( 'arrow-down-alt2', 'پایین' );
		var del = iconBtn( 'trash', 'حذف', 'is-danger' );
		up.addEventListener( 'click', function () { move( sec.fields, fi, fi - 1 ); touch( true ); renderSections(); } );
		down.addEventListener( 'click', function () { move( sec.fields, fi, fi + 1 ); touch( true ); renderSections(); } );
		del.addEventListener( 'click', function () { sec.fields.splice( fi, 1 ); touch( true ); renderSections(); } );
		top.appendChild( more ); top.appendChild( up ); top.appendChild( down ); top.appendChild( del );
		li.appendChild( top );
		var set = settingsFor( f, function () { touch( true ); } );
		set.hidden = true;
		more.addEventListener( 'click', function () { set.hidden = ! set.hidden; more.classList.toggle( 'is-on', ! set.hidden ); } );
		li.appendChild( set );
		return li;
	}

	function renderSections() {
		sectionsHost.innerHTML = '';
		if ( ! cl.steps.length ) {
			var empty = h( 'div', 'mns-clb2__empty' );
			empty.appendChild( h( 'p', '', 'این خدمت چک‌لیست ندارد.' ) );
			empty.appendChild( h( 'p', '', 'با «بخش جدید» شروع کنید یا «بازگشت به پیش‌فرض» را بزنید.' ) );
			sectionsHost.appendChild( empty );
		}
		cl.steps.forEach( function ( s, si ) {
			if ( ! Array.isArray( s.fields ) ) { s.fields = []; }
			var card = h( 'div', 'mns-clb2__sec' + ( si === active ? ' is-active' : '' ) );
			card.addEventListener( 'focusin', function () { setActive( si ); } );
			card.addEventListener( 'click', function () { setActive( si ); } );
			var head = h( 'div', 'mns-clb2__shead' );
			head.appendChild( h( 'span', 'mns-clb2__num', fa( si + 1 ) ) );
			var title = h( 'input', 'mns-clb2__stitle' );
			title.type = 'text'; title.value = s.title || ''; title.placeholder = 'عنوان بخش'; title.maxLength = 120;
			title.addEventListener( 'input', function () { s.title = title.value; touch( true ); } );
			head.appendChild( title );
			var after = h( 'label', 'mns-clb2__after' );
			var ac = h( 'input' ); ac.type = 'checkbox'; ac.checked = s.needs === 'ended';
			ac.addEventListener( 'change', function () { s.needs = ac.checked ? 'ended' : ''; s.locked_hint = ac.checked ? 'بعد از پایان خدمت باز می‌شود' : ''; touch( true ); } );
			after.appendChild( ac ); after.appendChild( document.createTextNode( 'بعد از پایان خدمت' ) );
			head.appendChild( after );
			var up = iconBtn( 'arrow-up-alt2', 'بالا' ), down = iconBtn( 'arrow-down-alt2', 'پایین' ), del = iconBtn( 'trash', 'حذف بخش', 'is-danger' );
			up.addEventListener( 'click', function ( e ) { e.stopPropagation(); move( cl.steps, si, si - 1 ); active = Math.max( 0, si - 1 ); touch( true ); renderSections(); } );
			down.addEventListener( 'click', function ( e ) { e.stopPropagation(); move( cl.steps, si, si + 1 ); active = Math.min( cl.steps.length - 1, si + 1 ); touch( true ); renderSections(); } );
			del.addEventListener( 'click', function ( e ) {
				e.stopPropagation();
				if ( s.fields.length && ! window.confirm( 'این بخش و ' + fa( s.fields.length ) + ' جزء آن حذف شود؟' ) ) { return; }
				cl.steps.splice( si, 1 ); active = 0; touch( true ); renderSections();
			} );
			head.appendChild( up ); head.appendChild( down ); head.appendChild( del );
			card.appendChild( head );
			var hint = h( 'input', 'mns-clb2__shint' );
			hint.type = 'text'; hint.value = s.hint || ''; hint.placeholder = 'توضیح کوتاه زیر عنوان (اختیاری)';
			hint.addEventListener( 'input', function () { s.hint = hint.value; touch( true ); } );
			card.appendChild( hint );
			var ul = h( 'ol', 'mns-clb2__fields' );
			s.fields.forEach( function ( f, fi ) { ul.appendChild( fieldRow( f, si, fi ) ); } );
			ul.addEventListener( 'dragover', function ( e ) { if ( drag ) { e.preventDefault(); } } );
			ul.addEventListener( 'drop', function ( e ) {
				if ( ! drag || e.target !== ul ) { return; }
				e.preventDefault();
				var item = cl.steps[ drag.si ].fields.splice( drag.fi, 1 )[ 0 ];
				s.fields.push( item ); drag = null; touch( true ); renderSections();
			} );
			if ( ! s.fields.length ) {
				var em = h( 'li', 'mns-clb2__fempty', 'از نوار بالا یک جزء به این بخش اضافه کنید.' );
				ul.appendChild( em );
			}
			card.appendChild( ul );
			sectionsHost.appendChild( card );
		} );
	}
	function setActive( si ) {
		if ( active === si ) { return; }
		active = si;
		$$( '.mns-clb2__sec', sectionsHost ).forEach( function ( c, i ) { c.classList.toggle( 'is-active', i === si ); } );
	}
	$$( '[data-add-field]' ).forEach( function ( b ) {
		b.addEventListener( 'click', function () {
			if ( ! cl.steps.length ) { cl.steps.push( { key: '', title: 'بخش جدید', hint: '', needs: '', fields: [] } ); active = 0; }
			var sec = cl.steps[ Math.min( active, cl.steps.length - 1 ) ];
			sec.fields.push( newField( b.getAttribute( 'data-add-field' ) ) );
			touch( true );
			renderSections();
			var last = sectionsHost.querySelectorAll( '.mns-clb2__sec' )[ Math.min( active, cl.steps.length - 1 ) ];
			var inputs = last ? last.querySelectorAll( '.mns-clb2__label' ) : [];
			if ( inputs.length ) { inputs[ inputs.length - 1 ].focus(); inputs[ inputs.length - 1 ].select(); }
		} );
	} );
	var addSec = $( '[data-add-section]' );
	if ( addSec ) {
		addSec.addEventListener( 'click', function () {
			cl.steps.push( { key: '', title: 'بخش جدید', hint: '', needs: '', fields: [] } );
			active = cl.steps.length - 1;
			touch( true );
			renderSections();
			var t = sectionsHost.querySelectorAll( '.mns-clb2__stitle' );
			if ( t.length ) { t[ t.length - 1 ].focus(); t[ t.length - 1 ].select(); }
		} );
	}
	var resetBtn = $( '[data-mns-ed-cl-reset]' );
	if ( resetBtn ) {
		resetBtn.addEventListener( 'click', function () {
			if ( ! DEFAULT_STEPS.length ) { window.alert( 'برای این خدمت چک‌لیست پیش‌فرض نوشته نشده است.' ); return; }
			if ( cl.mode === 'custom' && ! window.confirm( 'تغییرات چک‌لیست کنار گذاشته شود و پیش‌فرض برگردد؟' ) ) { return; }
			cl = { mode: 'default', steps: clone( DEFAULT_STEPS ) };
			active = 0;
			touch( false );
			renderSections();
		} );
	}
	function paintMode() {
		if ( ! modeEl ) { return; }
		var map = { 'default': [ 'پیش‌فرض این خدمت', 'is-default' ], custom: [ 'ویرایش‌شده توسط ادمین', 'is-custom' ], none: [ 'بدون چک‌لیست', 'is-none' ] };
		var m = map[ cl.mode ] || map.custom;
		modeEl.textContent = m[ 0 ];
		modeEl.className = 'mns-ed-mode ' + m[ 1 ];
		if ( resetBtn ) { resetBtn.hidden = cl.mode === 'default' || ! DEFAULT_STEPS.length; }
	}

	/* ---------- patient questions builder ---------- */
	function renderQuestions() {
		qList.innerHTML = '';
		if ( ! questions.length ) {
			qList.appendChild( h( 'p', 'mns-qb__empty', 'سؤال اختصاصی ندارد.' ) );
		}
		questions.forEach( function ( q, qi ) {
			var card = h( 'div', 'mns-qb__q' );
			var top = h( 'div', 'mns-qb__top' );
			top.appendChild( h( 'span', 'mns-clb2__type', QTYPES[ q.type ] || q.type ) );
			var lab = h( 'input', 'mns-clb2__label' );
			lab.type = 'text'; lab.value = q.label || ''; lab.placeholder = 'متن سؤال'; lab.maxLength = 120;
			lab.addEventListener( 'input', function () { q.label = lab.value; touch( false ); } );
			top.appendChild( lab );
			var req = h( 'label', 'mns-clb2__req' );
			var rc = h( 'input' ); rc.type = 'checkbox'; rc.checked = !! q.required;
			rc.addEventListener( 'change', function () { q.required = rc.checked; touch( false ); } );
			req.appendChild( rc ); req.appendChild( document.createTextNode( 'الزامی' ) );
			top.appendChild( req );
			var up = iconBtn( 'arrow-up-alt2', 'بالا' ), down = iconBtn( 'arrow-down-alt2', 'پایین' ), del = iconBtn( 'trash', 'حذف', 'is-danger' );
			up.addEventListener( 'click', function () { move( questions, qi, qi - 1 ); touch( false ); renderQuestions(); } );
			down.addEventListener( 'click', function () { move( questions, qi, qi + 1 ); touch( false ); renderQuestions(); } );
			del.addEventListener( 'click', function () { questions.splice( qi, 1 ); touch( false ); renderQuestions(); } );
			top.appendChild( up ); top.appendChild( down ); top.appendChild( del );
			card.appendChild( top );
			var body = h( 'div', 'mns-clb2__set' );
			var help = h( 'input' ); help.type = 'text'; help.value = q.help || ''; help.placeholder = 'راهنمای کوتاه برای بیمار (اختیاری)';
			help.addEventListener( 'input', function () { q.help = help.value; touch( false ); } );
			var hr = h( 'label', 'mns-clb2__setrow' ); hr.appendChild( h( 'span', '', 'راهنما' ) ); hr.appendChild( help ); body.appendChild( hr );
			if ( q.type === 'choice' || q.type === 'multi' ) {
				var ce = h( 'div' );
				chipEditor( ce, q.options || ( q.options = [] ), function () { touch( false ); } );
				var orow = h( 'div', 'mns-clb2__setrow' ); orow.appendChild( h( 'span', '', 'گزینه‌ها' ) ); orow.appendChild( ce ); body.appendChild( orow );
			}
			if ( q.type === 'number' ) {
				var unit = h( 'input' ); unit.type = 'text'; unit.value = q.unit || ''; unit.placeholder = 'مثلاً کیلوگرم';
				unit.addEventListener( 'input', function () { q.unit = unit.value; touch( false ); } );
				var ur = h( 'label', 'mns-clb2__setrow' ); ur.appendChild( h( 'span', '', 'واحد' ) ); ur.appendChild( unit ); body.appendChild( ur );
			}
			card.appendChild( body );
			qList.appendChild( card );
		} );
	}
	$$( '[data-add-q]' ).forEach( function ( b ) {
		b.addEventListener( 'click', function () {
			var t = b.getAttribute( 'data-add-q' );
			var q = { key: '', type: t, label: '', help: '', required: false };
			if ( t === 'choice' || t === 'multi' ) { q.options = [ 'گزینه ۱', 'گزینه ۲' ]; }
			questions.push( q );
			touch( false );
			renderQuestions();
			var l = qList.querySelectorAll( '.mns-clb2__label' );
			if ( l.length ) { l[ l.length - 1 ].focus(); }
		} );
	} );

	/* ---------- live preview ---------- */
	var pvPatient = $( '[data-mns-ed-pv-patient]' );
	var pvNurse = $( '[data-mns-ed-pv-nurse]' );
	$$( '[data-mns-ed-pv]' ).forEach( function ( tab ) {
		tab.addEventListener( 'click', function () {
			var which = tab.getAttribute( 'data-mns-ed-pv' );
			$$( '[data-mns-ed-pv]' ).forEach( function ( t ) { var on = t === tab; t.classList.toggle( 'is-active', on ); t.setAttribute( 'aria-selected', on ? 'true' : 'false' ); } );
			pvPatient.hidden = which !== 'patient';
			pvNurse.hidden = which !== 'nurse';
		} );
	} );
	/* the highest price: base + every «extra» of the checklist at its highest count */
	function maxPrice() {
		var total = parseInt( en( ( $( '[data-mns-ed-pfrom]' ) || {} ).value || '' ).replace( /[^0-9]/g, '' ), 10 ) || 0;
		( cl.steps || [] ).forEach( function ( s ) {
			( s.fields || [] ).forEach( function ( f ) { if ( f.type === 'extra' ) { total += ( Number( f.price ) || 0 ) * ( Number( f.max_qty ) || 1 ); } } );
		} );
		return total;
	}
	function preview() {
		var name = ( $( '[data-mns-ed-name]' ) || {} ).value || '—';
		var catSel = $( '[data-mns-ed-cat]' );
		var cat = catSel && catSel.selectedIndex > -1 ? catSel.options[ catSel.selectedIndex ].text : '';
		var on = ( $( '[data-mns-ed-active]' ) || {} ).checked;
		pvPatient.innerHTML = '';
		var card = h( 'div', 'mns-pv-svc' + ( on ? '' : ' is-off' ) );
		card.appendChild( h( 'span', 'mns-pv-svc__cat', cat ) );
		card.appendChild( h( 'strong', 'mns-pv-svc__name', name ) );
		card.appendChild( h( 'span', 'mns-pv-svc__price', 'از ' + money( ( $( '[data-mns-ed-pfrom]' ) || {} ).value ) + ' تا ' + money( String( maxPrice() ) ) + ' تومان' ) );
		var tags = h( 'span', 'mns-pv-svc__tags' );
		if ( ( $( '[data-mns-ed-flag="requires_rx"]' ) || {} ).checked ) { tags.appendChild( h( 'span', 'mns-pv-tag', 'با نسخه' ) ); }
		if ( ( $( '[data-mns-ed-flag="manual_assign"]' ) || {} ).checked ) { tags.appendChild( h( 'span', 'mns-pv-tag mns-pv-tag--warm', 'هماهنگی با پشتیبانی' ) ); }
		if ( ! on ) { tags.appendChild( h( 'span', 'mns-pv-tag mns-pv-tag--off', 'در کاتالوگ دیده نمی‌شود' ) ); }
		if ( tags.childNodes.length ) { card.appendChild( tags ); }
		pvPatient.appendChild( card );
		if ( questions.length ) {
			pvPatient.appendChild( h( 'p', 'mns-pv-h', 'سؤال‌ها در مرحله‌ی «جزئیات خدمت»' ) );
			questions.forEach( function ( q ) {
				var r = h( 'div', 'mns-pv-q' );
				r.appendChild( h( 'span', '', ( q.label || 'سؤال بدون متن' ) + ( q.required ? ' *' : '' ) ) );
				if ( ( q.type === 'choice' || q.type === 'multi' ) && q.options ) {
					var ch = h( 'span', 'mns-pv-q__opts' );
					q.options.slice( 0, 4 ).forEach( function ( o ) { ch.appendChild( h( 'span', 'mns-pv-chip', o ) ); } );
					r.appendChild( ch );
				} else if ( q.type === 'check' ) {
					var yn = h( 'span', 'mns-pv-q__opts' ); yn.appendChild( h( 'span', 'mns-pv-chip', 'بله' ) ); yn.appendChild( h( 'span', 'mns-pv-chip', 'خیر' ) ); r.appendChild( yn );
				} else {
					r.appendChild( h( 'span', 'mns-pv-input', q.type === 'number' ? ( q.unit || 'عدد' ) : '' ) );
				}
				pvPatient.appendChild( r );
			} );
		}
		pvNurse.innerHTML = '';
		if ( ! cl.steps.length ) { pvNurse.appendChild( h( 'p', 'mns-pv-empty', 'چک‌لیستی ندارد.' ) ); }
		cl.steps.forEach( function ( s, i ) {
			var sec = h( 'div', 'mns-pv-sec' );
			var t = h( 'p', 'mns-pv-sec__t' );
			t.appendChild( h( 'b', '', fa( i + 1 ) ) );
			t.appendChild( h( 'span', '', s.title || 'بخش بدون عنوان' ) );
			if ( s.needs === 'ended' ) { t.appendChild( icon( 'lock' ) ); }
			sec.appendChild( t );
			( s.fields || [] ).forEach( function ( f ) {
				if ( f.type === 'guide' ) { sec.appendChild( h( 'p', 'mns-pv-guide' + ( f.tone === 'warn' ? ' is-warn' : '' ), f.label ) ); return; }
				var r = h( 'div', 'mns-pv-f' );
				r.appendChild( icon( ( TYPES[ f.type ] || [ '', 'marker' ] )[ 1 ] ) );
				r.appendChild( h( 'span', '', ( f.label || '' ) + ( f.required ? ' *' : '' ) ) );
				if ( f.type === 'vitals' && f.parts ) { r.appendChild( h( 'small', '', f.parts.map( function ( p ) { return PARTS[ p ]; } ).join( '، ' ) ) ); }
				if ( f.type === 'number' && f.unit ) { r.appendChild( h( 'small', '', f.unit ) ); }
				sec.appendChild( r );
			} );
			pvNurse.appendChild( sec );
		} );
	}
	function counts() {
		var n = 0;
		cl.steps.forEach( function ( s ) { n += ( s.fields || [] ).filter( function ( f ) { return f.type !== 'guide'; } ).length; } );
		var a = $( '[data-mns-ed-count-cl]' ), b = $( '[data-mns-ed-count-q]' );
		if ( a ) { a.textContent = fa( n ); }
		if ( b ) { b.textContent = fa( questions.length ); }
	}

	/* ---------- category label + active label follow the controls ---------- */
	var catSel = $( '[data-mns-ed-cat]' ), catLabel = $( '[data-mns-ed-catlabel]' );
	if ( catSel && catLabel ) {
		catSel.addEventListener( 'change', function () { catLabel.value = catSel.options[ catSel.selectedIndex ].text; } );
	}
	var act = $( '[data-mns-ed-active]' ), actLabel = $( '[data-mns-ed-active-label]' );
	if ( act && actLabel ) {
		act.addEventListener( 'change', function () { actLabel.textContent = act.checked ? 'فعال در کاتالوگ بیمار' : 'غیرفعال'; } );
	}

	/* ---------- submit: check, then serialize the builders ---------- */
	function problem() {
		for ( var i = 0; i < cl.steps.length; i++ ) {
			var s = cl.steps[ i ];
			if ( ! ( s.title || '' ).trim() ) { return 'عنوان بخش ' + fa( i + 1 ) + ' خالی است.'; }
			if ( ! s.fields.length ) { return 'بخش «' + s.title + '» هیچ جزئی ندارد.'; }
			for ( var j = 0; j < s.fields.length; j++ ) {
				var f = s.fields[ j ];
				if ( ! ( f.label || '' ).trim() ) { return 'یکی از اجزای بخش «' + s.title + '» عنوان ندارد.'; }
				if ( ( f.type === 'choice' || f.type === 'multi' ) && ( f.options || [] ).length < 2 ) { return '«' + f.label + '» حداقل دو گزینه لازم دارد.'; }
				if ( f.type === 'vitals' && ! ( f.parts || [] ).length ) { return 'برای «' + f.label + '» حداقل یک مورد اندازه‌گیری انتخاب کنید.'; }
			}
		}
		for ( var k = 0; k < questions.length; k++ ) {
			var q = questions[ k ];
			if ( ! ( q.label || '' ).trim() ) { return 'متن سؤال ' + fa( k + 1 ) + ' خالی است.'; }
			if ( ( q.type === 'choice' || q.type === 'multi' ) && ( q.options || [] ).length < 2 ) { return 'سؤال «' + q.label + '» حداقل دو گزینه لازم دارد.'; }
		}
		return '';
	}
	form.addEventListener( 'submit', function ( e ) {
		var err = problem();
		var msg = $( '[data-mns-ed-dirty]' );
		if ( err ) {
			e.preventDefault();
			if ( msg ) { msg.textContent = err; msg.classList.add( 'is-error' ); }
			window.alert( err );
			return;
		}
		var payload;
		if ( cl.mode === 'default' ) { payload = { v: 2, mode: 'default' }; }
		else if ( ! cl.steps.length ) { payload = { v: 2, mode: 'none', steps: [] }; }
		else { payload = { v: 2, mode: 'custom', steps: cl.steps }; }
		$( '[data-mns-ed-cl-json]' ).value = cl.mode === 'none' && ! dirty ? '' : JSON.stringify( payload );
		$( '[data-mns-ed-q-json]' ).value = JSON.stringify( questions );
		dirty = false;
	}, true );

	renderSections();
	renderExtras();
	renderQuestions();
	paintMode();
	preview();
	counts();
}() );

/* SMS settings: insert-var + segment counter (ARP parity). */
( function () {
	'use strict';
	var FA = '\u06F0\u06F1\u06F2\u06F3\u06F4\u06F5\u06F6\u06F7\u06F8\u06F9';
	function toFa( n ) {
		return String( n ).replace( /\d/g, function ( d ) {
			return FA.charAt( Number( d ) );
		} );
	}
	function each( sel, fn ) {
		Array.prototype.forEach.call( document.querySelectorAll( sel ), fn );
	}
	function initCounters() {
		each( '.mns-sms-counter', function ( out ) {
			var area = document.getElementById( out.getAttribute( 'data-for' ) );
			if ( ! area ) {
				return;
			}
			function sync() {
				var text = area.value;
				var unicode = /[^\x00-\x7F]/.test( text );
				var single = unicode ? 70 : 160;
				var multi = unicode ? 67 : 153;
				var len = text.length;
				var parts = len <= single ? ( len ? 1 : 0 ) : Math.ceil( len / multi );
				out.textContent = toFa( len ) + ' \u06A9\u0627\u0631\u0627\u06A9\u062A\u0631 \u2014 ' + toFa( parts ) + ' \u067E\u06CC\u0627\u0645\u06A9 (\u067E\u06CC\u0634 \u0627\u0632 \u062C\u0627\u06CC\u06AF\u0632\u06CC\u0646\u06CC \u0645\u062A\u063A\u06CC\u0631\u0647\u0627)';
			}
			area.addEventListener( 'input', sync );
			sync();
		} );
	}
	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest && e.target.closest( '.mns-insert-var' );
		if ( ! btn ) {
			return;
		}
		var area = document.getElementById( btn.getAttribute( 'data-target' ) );
		var token = btn.getAttribute( 'data-var' );
		if ( ! area || ! token ) {
			return;
		}
		var start = area.selectionStart || area.value.length;
		var end = area.selectionEnd || start;
		area.value = area.value.slice( 0, start ) + token + area.value.slice( end );
		area.focus();
		area.selectionStart = area.selectionEnd = start + token.length;
		area.dispatchEvent( new Event( 'input' ) );
	} );
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', initCounters );
	} else {
		initCounters();
	}
}() );

/* Regions settings: province + fixed Tehran districts (search / select-all). */
( function () {
	'use strict';
	var FA = '\u06F0\u06F1\u06F2\u06F3\u06F4\u06F5\u06F6\u06F7\u06F8\u06F9';
	function toFa( n ) {
		return String( n ).replace( /\d/g, function ( d ) {
			return FA.charAt( Number( d ) );
		} );
	}
	function norm( s ) {
		return String( s || '' )
			.toLowerCase()
			.replace( /[\u064A\u06CC]/g, '\u064A' )
			.replace( /[\u0643\u06A9]/g, '\u0643' )
			.replace( /\u200C/g, '' )
			.trim();
	}
	function form() {
		return document.querySelector( '[data-mns-regions-form]' );
	}
	function syncCount( boxSel, metaSel, noun ) {
		var root = form();
		if ( ! root ) {
			return;
		}
		var boxes = root.querySelectorAll( boxSel );
		var n = 0;
		var total = boxes.length;
		Array.prototype.forEach.call( boxes, function ( el ) {
			if ( el.checked ) {
				n += 1;
			}
		} );
		var meta = root.querySelector( metaSel );
		if ( ! meta ) {
			return;
		}
		if ( ! n ) {
			meta.textContent = '\u0647\u06CC\u0686\u200C\u06A9\u062F\u0627\u0645 \u0627\u0646\u062A\u062E\u0627\u0628 \u0646\u0634\u062F\u0647 (\u0630\u062E\u06CC\u0631\u0647 = \u0647\u0645\u0647 \u0641\u0639\u0627\u0644)';
		} else if ( n >= total ) {
			meta.textContent = '\u0647\u0645\u0647\u200c\u06cc ' + toFa( total ) + ' ' + noun + ' \u0641\u0639\u0627\u0644';
		} else {
			meta.textContent = toFa( n ) + ' \u0627\u0632 ' + toFa( total ) + ' ' + noun + ' \u0641\u0639\u0627\u0644';
		}
	}
	function syncProvCount() {
		syncCount( '[data-mns-reg-prov]', '[data-mns-reg-prov-count]', '\u0627\u0633\u062A\u0627\u0646' );
	}
	function syncDistCount() {
		syncCount( '[data-mns-reg-dist]', '[data-mns-reg-dist-count]', '\u0645\u0646\u0637\u0642\u0647' );
	}
	function filterChips( scope, q, chipSel, emptySel ) {
		var query = norm( q );
		var shown = 0;
		Array.prototype.forEach.call( scope.querySelectorAll( chipSel ), function ( chip ) {
			var hay = norm( chip.getAttribute( 'data-q' ) || chip.textContent || '' );
			var ok = ! query || hay.indexOf( query ) !== -1;
			chip.hidden = ! ok;
			chip.style.display = ok ? '' : 'none';
			if ( ok ) {
				shown += 1;
			}
		} );
		var empty = scope.querySelector( emptySel );
		if ( empty ) {
			if ( query && ! shown ) {
				empty.hidden = false;
				empty.classList.remove( 'is-hidden' );
			} else {
				empty.hidden = true;
				empty.classList.add( 'is-hidden' );
			}
		}
	}
	function filterProvinces() {
		var root = form();
		if ( ! root ) {
			return;
		}
		var block = root.querySelector( '[data-mns-reg-prov-block]' ) || root;
		var input = root.querySelector( '[data-mns-reg-prov-q]' );
		filterChips( block, input ? input.value : '', '[data-mns-reg-chip]', '[data-mns-reg-prov-empty]' );
	}
	function filterDistricts() {
		var root = form();
		if ( ! root ) {
			return;
		}
		var block = root.querySelector( '[data-mns-reg-dist-block]' );
		if ( ! block ) {
			return;
		}
		var input = block.querySelector( '[data-mns-reg-dist-q]' );
		filterChips( block, input ? input.value : '', '[data-mns-reg-dist-chip]', '[data-mns-reg-dist-empty]' );
	}
	function setAll( sel, on ) {
		var root = form();
		if ( ! root ) {
			return;
		}
		Array.prototype.forEach.call( root.querySelectorAll( sel ), function ( el ) {
			el.checked = !! on;
		} );
	}
	document.addEventListener( 'click', function ( e ) {
		var t = e.target;
		if ( ! t || ! t.closest ) {
			return;
		}
		if ( t.closest( '[data-mns-reg-prov-all]' ) ) {
			setAll( '[data-mns-reg-prov]', true );
			syncProvCount();
			return;
		}
		if ( t.closest( '[data-mns-reg-prov-none]' ) ) {
			setAll( '[data-mns-reg-prov]', false );
			syncProvCount();
			return;
		}
		if ( t.closest( '[data-mns-reg-dist-all]' ) ) {
			setAll( '[data-mns-reg-dist]', true );
			syncDistCount();
			return;
		}
		if ( t.closest( '[data-mns-reg-dist-none]' ) ) {
			setAll( '[data-mns-reg-dist]', false );
			syncDistCount();
		}
	} );
	document.addEventListener( 'change', function ( e ) {
		if ( ! e.target || ! e.target.matches ) {
			return;
		}
		if ( e.target.matches( '[data-mns-reg-prov]' ) ) {
			syncProvCount();
		} else if ( e.target.matches( '[data-mns-reg-dist]' ) ) {
			syncDistCount();
		}
	} );
	document.addEventListener( 'input', function ( e ) {
		var t = e.target;
		if ( ! t || ! t.matches ) {
			return;
		}
		if ( t.matches( '[data-mns-reg-prov-q]' ) ) {
			filterProvinces();
		} else if ( t.matches( '[data-mns-reg-dist-q]' ) ) {
			filterDistricts();
		}
	} );
	function boot() {
		syncProvCount();
		syncDistCount();
	}
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
}() );
