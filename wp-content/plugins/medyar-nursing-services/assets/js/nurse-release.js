/* Nurse order page: «لغو سفارش» asks for a reason, then gives the order back. */
( function () {
	'use strict';

	Array.prototype.forEach.call( document.querySelectorAll( '[data-mns-release]' ), function ( box ) {
		var open = box.querySelector( '[data-mns-release-open]' );
		var panel = box.querySelector( '[data-mns-release-panel]' );
		if ( ! open || ! panel || open.disabled ) {
			return;
		}
		var back = panel.querySelector( '[data-mns-release-back]' );
		var yes = panel.querySelector( '[data-mns-release-yes]' );
		var reason = panel.querySelector( 'textarea' );
		var error = panel.querySelector( '[data-mns-release-error]' );

		function show( on ) {
			panel.hidden = ! on;
			open.hidden = on;
			open.setAttribute( 'aria-expanded', on ? 'true' : 'false' );
			( on ? reason : open ).focus();
		}
		/* the button spins until the order is handed back (or the error shows) */
		function busy( on ) {
			yes.disabled = on;
			back.disabled = on;
			reason.readOnly = on;
			yes.classList.toggle( 'is-loading', on );
			yes.setAttribute( 'aria-busy', on ? 'true' : 'false' );
		}
		function tell( text ) {
			error.textContent = text;
			error.hidden = ! text;
		}

		open.addEventListener( 'click', function () { show( true ); } );
		back.addEventListener( 'click', function () { tell( '' ); show( false ); } );
		reason.addEventListener( 'input', function () { tell( '' ); } );

		yes.addEventListener( 'click', function () {
			var config = window.mnsPublic || {};
			var text = reason.value.trim();
			if ( text.length < 3 ) {
				tell( 'دلیل لغو را بنویسید.' );
				reason.focus();
				return;
			}
			if ( ! config.restUrl || ! config.restNonce ) {
				tell( 'ثبت نشد؛ صفحه را تازه کنید و دوباره تلاش کنید.' );
				return;
			}
			busy( true );
			fetch( config.restUrl.replace( /\/$/, '' ) + '/nurse/orders/' + encodeURIComponent( box.getAttribute( 'data-code' ) ) + '/release?_envelope=1', {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': config.restNonce },
				body: JSON.stringify( { reason: text } )
			} )
				.then( function ( response ) { return response.json(); } )
				.then( function ( result ) {
					/* ?_envelope=1 wraps the answer in { body, status } */
					var body = result && result.body ? result.body : result;
					if ( ! body || ! body.ok ) {
						throw new Error( body && body.error && body.error.message ? body.error.message : '' );
					}
					window.location.reload(); /* the same page now shows the order as cancelled */
				} )
				.catch( function ( problem ) {
					busy( false );
					tell( ( problem && problem.message ) || 'ثبت نشد؛ دوباره تلاش کنید.' );
				} );
		} );
	} );
}() );
