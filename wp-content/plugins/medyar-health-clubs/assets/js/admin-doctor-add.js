/* «افزودن پزشک»: same behaviour as «افزودن پرستار» (live search, quick checks, saving without leaving the page). */
( function () {
	'use strict';

	function all( sel, root ) {
		return Array.prototype.slice.call( ( root || document ).querySelectorAll( sel ) );
	}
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
	function toEn( s ) {
		return String( s ).replace( /[۰-۹]/g, function ( d ) { return '۰۱۲۳۴۵۶۷۸۹'.indexOf( d ); } )
			.replace( /[٠-٩]/g, function ( d ) { return '٠١٢٣٤٥٦٧٨٩'.indexOf( d ); } );
	}

	/* ---- who is the doctor: results while typing ---- */
	function finder() {
		var root = document.querySelector( '[data-mhc-dadd-finder]' );
		if ( ! root ) {
			return;
		}
		var input = root.querySelector( '[data-mhc-dadd-q]' );
		var out = root.querySelector( '[data-mhc-dadd-results]' );
		var spin = root.querySelector( '[data-mhc-dadd-spin]' );
		var timer = 0;
		var asked = '';
		function show( data ) {
			out.innerHTML = '';
			if ( data[ 'new' ] ) {
				out.appendChild( make( 'p', 'mns-nadd__none', 'حسابی با این موبایل نیست.' ) );
				var add = make( 'a', 'button button-primary button-large', 'ساخت حساب با ' + data[ 'new' ].mobile + ' و ادامه' );
				add.href = data[ 'new' ].url;
				out.appendChild( add );
				return;
			}
			if ( ! data.users.length ) {
				out.appendChild( make( 'p', 'mns-nadd__none', 'حسابی پیدا نشد. برای ساخت حساب، شماره‌ی موبایل کامل را بنویسید.' ) );
				return;
			}
			var ul = make( 'ul', 'mns-nadd__found' );
			data.users.forEach( function ( u ) {
				var li = make( 'li' );
				var who = make( 'span', 'mns-nadd__who' );
				who.appendChild( make( 'strong', '', u.name ) );
				var phone = make( 'bdi', '', u.phone || u.login );
				phone.dir = 'ltr';
				who.appendChild( phone );
				var a = make( 'a', 'button' + ( u.open ? ' button-primary' : '' ), u.open ? 'انتخاب' : 'پرونده‌ی پزشک دارد' );
				a.href = u.url;
				li.appendChild( who );
				li.appendChild( a );
				ul.appendChild( li );
			} );
			out.appendChild( ul );
		}
		function ask() {
			var q = input.value.trim();
			asked = q;
			if ( q.length < 2 ) {
				out.innerHTML = '';
				spin.hidden = true;
				return;
			}
			spin.hidden = false;
			fetch( window.ajaxurl + '?action=mhc_dadd_find&nonce=' + encodeURIComponent( root.getAttribute( 'data-nonce' ) ) + '&q=' + encodeURIComponent( q ), { credentials: 'same-origin' } )
				.then( function ( r ) { return r.json(); } )
				.then( function ( p ) {
					if ( q === asked ) {
						spin.hidden = true;
						if ( p && p.success ) {
							show( p.data );
						}
					}
				} )
				.catch( function () {
					if ( q === asked ) {
						spin.hidden = true;
					}
				} );
		}
		input.addEventListener( 'input', function () {
			window.clearTimeout( timer );
			spin.hidden = input.value.trim().length < 2;
			timer = window.setTimeout( ask, 300 );
		} );
		root.querySelector( 'form' ).addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			var links = out.querySelectorAll( 'a.button-primary' );
			if ( links.length === 1 && asked === input.value.trim() ) {
				window.location.assign( links[ 0 ].href );
			} else {
				window.clearTimeout( timer );
				ask();
			}
		} );
	}

	/* ---- the site's specialists: filter as you type ---- */
	function importList() {
		var box = document.querySelector( '[data-mhc-dadd-import]' );
		var input = box && box.querySelector( '[data-mhc-dadd-filter]' );
		if ( ! input ) {
			return;
		}
		var rows = all( '[data-mhc-dadd-row]', box );
		var empty = box.querySelector( '[data-mhc-dadd-empty]' );
		var spec = box.querySelector( '[data-mhc-dadd-spec]' );
		function apply() {
			var q = toEn( input.value.trim() ).replace( /\s+/g, ' ' );
			var s = spec ? spec.value : '';
			var seen = 0;
			rows.forEach( function ( row ) {
				var on = ( ! q || toEn( row.textContent ).indexOf( q ) > -1 ) && ( ! s || row.getAttribute( 'data-spec' ) === s );
				row.hidden = ! on;
				seen += on ? 1 : 0;
			} );
			empty.hidden = seen > 0;
		}
		input.addEventListener( 'input', apply );
		if ( spec ) {
			spec.addEventListener( 'change', apply );
		}
		all( 'form', box ).forEach( function ( form ) {
			form.addEventListener( 'submit', function () {
				var btn = form.querySelector( 'button' );
				btn.disabled = true;
				btn.textContent = 'در حال ایمپورت…';
			} );
		} );
	}

	/* ---- the form ---- */
	function form() {
		var f = document.querySelector( '[data-mhc-dadd]' );
		if ( ! f ) {
			return;
		}
		var errorBox = f.querySelector( '[data-mhc-dadd-error]' );
		var dirty = false;
		var busy = false;
		function say( text ) {
			errorBox.textContent = text;
			errorBox.hidden = ! text;
		}
		function wrapOf( key ) {
			return f.querySelector( '[data-field="' + key + '"]' );
		}
		function goTo( key ) {
			var w = wrapOf( key );
			if ( w ) {
				w.scrollIntoView( { behavior: 'smooth', block: 'center' } );
				var el = w.querySelector( 'input,select' );
				if ( el && el.type !== 'file' ) {
					el.focus( { preventScroll: true } );
				}
			}
		}

		all( '[data-digits]', f ).forEach( function ( input ) {
			input.addEventListener( 'input', function () {
				var clean = toEn( input.value ).replace( /\D/g, '' ).slice( 0, Number( input.getAttribute( 'data-digits' ) ) );
				if ( clean !== input.value ) {
					input.value = clean;
				}
			} );
		} );

		var prov = f.querySelector( '[data-mhc-prov]' );
		var city = f.querySelector( '[data-mhc-city]' );
		prov.addEventListener( 'change', function () {
			var code = prov.value;
			Array.prototype.forEach.call( city.options, function ( o ) {
				if ( o.value ) {
					o.hidden = o.getAttribute( 'data-prov' ) !== code;
				}
			} );
			city.value = '';
			city.disabled = ! code;
		} );

		all( '[data-mhc-dadd-doc]', f ).forEach( function ( tile ) {
			var input = tile.querySelector( 'input[type="file"]' );
			var name = tile.querySelector( '[data-mhc-dadd-file]' );
			var thumb = tile.querySelector( '.mns-nadd__thumb' );
			function show() {
				var file = input.files && input.files[ 0 ];
				var problem = file && ! /\.(jpe?g|png|webp|pdf)$/i.test( file.name ) ? 'نوع فایل مجاز نیست.' : '';
				if ( problem ) {
					input.value = '';
					file = null;
				}
				if ( ! file && ! problem ) {
					return;
				}
				tile.classList.toggle( 'is-filled', !! file );
				tile.classList.toggle( 'is-bad', !! problem );
				name.textContent = problem || file.name;
				thumb.innerHTML = '';
				if ( file && /^image\//.test( file.type ) ) {
					var img = document.createElement( 'img' );
					img.alt = '';
					img.src = URL.createObjectURL( file );
					thumb.appendChild( img );
				} else {
					thumb.appendChild( make( 'span', 'dashicons dashicons-' + ( file ? 'media-document' : 'upload' ) ) );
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
				}
			} );
		} );

		f.addEventListener( 'input', function () { dirty = true; } );
		f.addEventListener( 'change', function ( e ) {
			dirty = true;
			var w = e.target.closest( '[data-field]' );
			if ( w ) {
				w.classList.remove( 'is-bad' );
			}
		} );
		f.addEventListener( 'keydown', function ( e ) {
			if ( e.key !== 'Enter' || e.target.tagName !== 'INPUT' ) {
				return;
			}
			e.preventDefault();
			var fields = all( 'input:not([type="hidden"]):not([type="file"]):not([type="radio"]), select', f ).filter( function ( el ) { return el.offsetParent && ! el.disabled; } );
			var next = fields[ fields.indexOf( e.target ) + 1 ];
			if ( next ) {
				next.focus();
			}
		} );

		f.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			if ( busy ) {
				return;
			}
			all( '.is-bad', f ).forEach( function ( el ) { el.classList.remove( 'is-bad' ); } );
			var left = all( '[required]', f ).filter( function ( el ) { return ! el.value.trim(); } );
			if ( left.length ) {
				left.forEach( function ( el ) { el.closest( '[data-field]' ).classList.add( 'is-bad' ); } );
				say( 'اول موارد ستاره‌دار را کامل کنید.' );
				goTo( left[ 0 ].name );
				return;
			}
			say( '' );
			var button = e.submitter || f.querySelector( '[type="submit"]' );
			var data = new FormData( f );
			data.set( 'then', button.value );
			var buttons = all( '[type="submit"]', f );
			var label = button.textContent;
			busy = true;
			buttons.forEach( function ( b ) { b.disabled = true; } );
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
			fetch( f.getAttribute( 'action' ), { method: 'POST', body: data, credentials: 'same-origin', headers: { 'X-MNS-Ajax': '1' } } )
				.then( function ( r ) { return r.json(); } )
				.then( function ( p ) {
					if ( ! p || ! p.success ) {
						release( ( p && p.data && p.data.message ) || 'ثبت نشد؛ دوباره تلاش کنید.', p && p.data ? p.data.field : '' );
						return;
					}
					dirty = false;
					window.location.assign( p.data.next );
				} )
				.catch( function () { release( 'پاسخی از سرور نیامد. پیش از تلاش دوباره، فهرست پزشکان را ببینید.' ); } );
		} );
		window.addEventListener( 'beforeunload', function ( e ) {
			if ( dirty ) {
				e.preventDefault();
				e.returnValue = '';
			}
		} );
	}

	function init() {
		finder();
		importList();
		form();
	}
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}() );
