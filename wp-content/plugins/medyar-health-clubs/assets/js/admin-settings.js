(function () {
	'use strict';

	document.addEventListener('click', function (e) {
		var insert = e.target.closest('[data-mhc-insert]');
		if (insert) {
			e.preventDefault();
			var el = document.getElementById(insert.getAttribute('data-mhc-insert') || '');
			var token = insert.getAttribute('data-mhc-token') || '';
			if (!el) return;
			var start = el.selectionStart || 0;
			var end = el.selectionEnd || 0;
			el.value = el.value.slice(0, start) + token + el.value.slice(end);
			el.focus();
			return;
		}
		var copy = e.target.closest('[data-mhc-copy]');
		if (copy) {
			e.preventDefault();
			var area = document.getElementById(copy.getAttribute('data-mhc-copy') || '');
			if (!area) return;
			var text = area.value.replace(/\{([a-z0-9_]+)\}/gi, '%$1%');
			if (navigator.clipboard && navigator.clipboard.writeText) {
				navigator.clipboard.writeText(text);
			}
			var msg = copy.parentNode ? copy.parentNode.querySelector('[data-mhc-copy-msg]') : null;
			if (msg) msg.textContent = 'کپی شد';
		}
	});

	document.addEventListener('change', function (e) {
		var sel = e.target;
		if (!sel || !sel.matches || !sel.matches('[data-mhc-reject-preset]')) return;
		var note = sel.form ? sel.form.querySelector('[data-mhc-reject-note]') : null;
		if (!note) return;
		var show = sel.value === '__other__';
		note.hidden = !show;
		if (!show && sel.value) note.value = sel.value;
		if (show) note.value = '';
	});

	document.addEventListener('submit', function (e) {
		var form = e.target;
		if (!form || !form.getAttribute) return;
		var msg = form.getAttribute('data-mhc-confirm');
		if (msg && !window.confirm(msg)) e.preventDefault();
	});
})();
