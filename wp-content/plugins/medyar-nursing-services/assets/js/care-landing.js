/* Landing page: the questions and the call-back box open and close smoothly (plain <details> without this file). */
( function () {
	'use strict';

	var still = window.matchMedia( '(prefers-reduced-motion: reduce)' );

	function smooth( box ) {
		var head = box.querySelector( 'summary' );
		var run = null;
		var closing = false;

		if ( ! head || ! box.animate ) {
			return;
		}

		head.addEventListener( 'click', function ( event ) {
			if ( still.matches ) {
				return;
			}
			event.preventDefault();

			var from = box.offsetHeight;
			var open = ! box.open || closing;
			if ( run ) {
				run.cancel();
			}
			closing = ! open;
			box.open = true;
			box.classList.toggle( 'is-closing', closing );

			var to = open ? box.offsetHeight : head.offsetHeight + box.offsetHeight - box.clientHeight;
			box.style.overflow = 'hidden';
			run = box.animate( { height: [ from + 'px', to + 'px' ] }, { duration: 280, easing: 'cubic-bezier(0.2, 0.7, 0.3, 1)' } );
			run.onfinish = function () {
				if ( closing ) {
					box.open = false;
					closing = false;
				}
				box.classList.remove( 'is-closing' );
				box.style.overflow = '';
				run = null;
			};
		} );
	}

	Array.prototype.forEach.call( document.querySelectorAll( '.mns-lp-faq details, details.mns-lp-callback' ), smooth );
}() );
