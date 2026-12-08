/* Landing FAQ: smooth open/close like the nursing care landing accordion. */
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

			var to = box.offsetHeight;
			if ( ! open ) {
				// Measure the real closed height (padding + border included).
				box.open = false;
				to = box.offsetHeight;
				box.open = true;
			}
			box.style.overflow = 'hidden';
			run = box.animate(
				{ height: [ from + 'px', to + 'px' ] },
				{ duration: 280, easing: 'cubic-bezier(0.2, 0.7, 0.3, 1)' }
			);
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

	Array.prototype.forEach.call( document.querySelectorAll( '.bp-lp-faq details' ), smooth );
}() );
