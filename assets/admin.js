/* Chili Lokal – admin: add/remove rows, copy link, media library, fields per slide type. */
(function () {
	'use strict';
	var __ = window.wp.i18n.__;
	var counter = 1000;

	function closest(el, test) {
		while (el && el !== document) {
			if (test(el)) {
				return el;
			}
			el = el.parentNode;
		}
		return null;
	}

	function addRow(tplId, intoId) {
		var tpl = document.getElementById(tplId);
		var into = document.getElementById(intoId);
		if (!tpl || !into) {
			return null;
		}
		var html = tpl.innerHTML.replace(/__i__/g, String(counter++));
		var holder = document.createElement(into.tagName === 'TBODY' ? 'tbody' : 'div');
		holder.innerHTML = html;
		var node = holder.firstElementChild;
		if (node) {
			into.appendChild(node);
			var input = node.querySelector('input,select,textarea');
			if (input) {
				input.focus();
			}
		}
		return node;
	}

	document.addEventListener('click', function (ev) {
		var t = ev.target;
		if (!t || !t.getAttribute) {
			return;
		}

		if (t.hasAttribute('data-chili-confirm') && !window.confirm(t.getAttribute('data-chili-confirm'))) {
			ev.preventDefault();
			return;
		}

		if (t.hasAttribute('data-chili-add')) {
			ev.preventDefault();
			addRow(t.getAttribute('data-chili-add'), t.getAttribute('data-chili-into'));
			return;
		}

		if (t.hasAttribute('data-chili-remove')) {
			ev.preventDefault();
			var row = closest(t, function (el) {
				return el.tagName === 'TR' || (el.className && String(el.className).indexOf('chili-slot') !== -1);
			});
			if (row && row.parentNode) {
				row.parentNode.removeChild(row);
			}
			return;
		}

		if (t.hasAttribute('data-chili-copy-monday')) {
			ev.preventDefault();
			var mon = document.getElementById('cl-day-1');
			if (!mon) {
				return;
			}
			var rows = mon.querySelectorAll('.chili-slot');
			for (var d = 2; d <= 5; d++) {
				var box = document.getElementById('cl-day-' + d);
				if (!box) {
					continue;
				}
				box.innerHTML = '';
				for (var i = 0; i < rows.length; i++) {
					var src = rows[i].querySelectorAll('input');
					var node = addRow('cl-day-tpl-' + d, 'cl-day-' + d);
					if (node && src.length > 1) {
						var dst = node.querySelectorAll('input');
						dst[0].value = src[0].value;
						dst[1].value = src[1].value;
					}
				}
			}
			t.focus();
			return;
		}

		if (t.hasAttribute('data-chili-copy')) {
			ev.preventDefault();
			var field = document.getElementById(t.getAttribute('data-chili-copy'));
			if (field) {
				field.select();
				if (navigator.clipboard && navigator.clipboard.writeText) {
					navigator.clipboard.writeText(field.value);
				} else {
					document.execCommand('copy');
				}
				t.textContent = __('Copied', 'chili-lokal');
			}
			return;
		}

		if (t.hasAttribute('data-chili-media')) {
			ev.preventDefault();
			var target = document.getElementById(t.getAttribute('data-chili-media'));
			if (!target || !window.wp || !window.wp.media) {
				return;
			}
			var frame = window.wp.media({ title: __('Choose image', 'chili-lokal'), library: { type: 'image' }, multiple: false, button: { text: __('Use image', 'chili-lokal') } });
			frame.on('select', function () {
				var item = frame.state().get('selection').first().toJSON();
				target.value = item.url || '';
			});
			frame.open();
		}
	});

	// Nur die Felder zeigen, die zur Folienart passen.
	function toggleTypes(select) {
		var rows = document.querySelectorAll('[data-chili-types]');
		for (var i = 0; i < rows.length; i++) {
			var ok = (' ' + rows[i].getAttribute('data-chili-types') + ' ').indexOf(' ' + select.value + ' ') !== -1;
			rows[i].style.display = ok ? '' : 'none';
		}
	}
	var sel = document.querySelector('[data-chili-slide-type]');
	if (sel) {
		toggleTypes(sel);
		sel.addEventListener('change', function () {
			toggleTypes(sel);
		});
	}
})();
