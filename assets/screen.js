/*!
 * Chili Lokal – Ladenbildschirm.
 * Zeigt die Folien in einer Schleife. Fragt regelmäßig einen Prüfwert ab und lädt neu, wenn sich etwas geändert hat.
 * Bewusst einfaches JavaScript, damit auch ältere Fernseher-Browser mitkommen.
 */
(function () {
	'use strict';

	var L = window.ChiliLokal;
	var dataEl = document.getElementById('cls-data');
	var stage = document.getElementById('cls-stage');
	if (!L || !dataEl || !stage) {
		return;
	}
	var data;
	try {
		data = JSON.parse(dataEl.textContent || dataEl.innerHTML);
	} catch (e) {
		return;
	}

	var i18n = window.wp && window.wp.i18n ? window.wp.i18n : null;

	function __(text) {
		return i18n ? i18n.__(text, 'chili-lokal') : text;
	}

	function sprintf(fmt) {
		var args = Array.prototype.slice.call(arguments, 1);
		if (i18n && i18n.sprintf) {
			return i18n.sprintf.apply(i18n, [fmt].concat(args));
		}
		var n = 0;
		return fmt.replace(/%(?:(\d+)\$)?s/g, function (m, pos) {
			return args[pos ? pos - 1 : n++];
		});
	}

	var zone = data.zone || {};
	var slides = data.slides || [];
	var current = -1;
	var shown = null;
	var shownSlide = null;
	var timer = null;

	function pad(n) {
		return (n < 10 ? '0' : '') + n;
	}

	function el(tag, cls, text) {
		var e = document.createElement(tag);
		if (cls) {
			e.className = cls;
		}
		if (text !== undefined && text !== null) {
			e.textContent = text;
		}
		return e;
	}

	function now() {
		return L.nowIn(zone);
	}

	function timeText(n) {
		return L.fmtMin(n.min);
	}

	function dateText(n) {
		var text = L.fmtDate(n.ymd, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }, zone.lang || '');
		return text === n.ymd ? L.days[n.day] + ', ' + n.ymd : text;
	}

	function slotsText(slots) {
		return L.slotsText(slots, '\n');
	}

	function activeNotes() {
		var n = now(), out = [], notes = data.notes || [];
		for (var i = 0; i < notes.length; i++) {
			if (L.inRange(n.stamp, notes[i].von, notes[i].bis)) {
				out.push(notes[i]);
			}
		}
		return out;
	}

	/** Darf die Folie jetzt gezeigt werden? Erweiterungen hängen sich über window.chiliLokalSlideFilters ein. */
	function eligible(slide) {
		var hooks = window.chiliLokalSlideFilters || [];
		var n = now();
		for (var i = 0; i < hooks.length; i++) {
			try {
				if (hooks[i](slide, n, data) === false) {
					return false;
				}
			} catch (e) {}
		}
		if (slide.type === 'hinweise') {
			return activeNotes().length > 0;
		}
		if (slide.type === 'zeiten') {
			return !!(data.locs && data.locs[slide.loc]);
		}
		if (slide.type === 'bild') {
			return !!slide.image;
		}
		if (slide.type === 'text') {
			return !!(slide.title || slide.text);
		}
		return true;
	}

	function fillStatus(node, loc) {
		var t = L.statusText(L.status(loc));
		var key = t.label + '|' + t.detail;
		if (node.getAttribute('data-shown') === key) {
			return;
		}
		node.setAttribute('data-shown', key);
		node.className = 'cls-status ' + (t.open ? 'is-open' : 'is-closed');
		while (node.firstChild) {
			node.removeChild(node.firstChild);
		}
		node.appendChild(el('span', 'cls-dot'));
		node.appendChild(el('span', '', t.label + (t.detail ? ' · ' + t.detail : '')));
	}

	function build(slide) {
		var s = el('section', 'cls-slide cls-slide--' + slide.type);
		var n = now(), i;

		if (slide.type === 'bild') {
			var img = el('img', 'cls-img' + (slide.fit === 'contain' ? ' is-contain' : ''));
			img.alt = slide.title || '';
			img.src = slide.image;
			s.appendChild(img);
			if (slide.title) {
				s.appendChild(el('p', 'cls-caption', slide.title));
			}
			return s;
		}

		if (slide.type === 'zeiten') {
			var loc = data.locs[slide.loc];
			s.appendChild(el('h1', '', slide.title || __('Opening hours')));
			var st = el('p', 'cls-status');
			st.setAttribute('data-live-status', slide.loc);
			fillStatus(st, loc);
			s.appendChild(st);
			var table = el('table', 'cls-hours');
			var body = el('tbody');
			for (i = 1; i <= 7; i++) {
				var tr = el('tr', i === n.day ? 'is-today' : '');
				tr.appendChild(el('th', '', L.days[i]));
				tr.appendChild(el('td', '', slotsText(loc.hours ? loc.hours[i] : [])));
				body.appendChild(tr);
			}
			table.appendChild(body);
			s.appendChild(table);
			var info = L.dayInfo(loc, n.ymd);
			if (info.kind !== 'regular') {
				var todayText = slotsText(info.slots).replace(/\n/g, ', ');
				s.appendChild(el('p', 'cls-today', info.reason ? sprintf(__('Today (%1$s): %2$s'), info.reason, todayText) : sprintf(__('Today: %s'), todayText)));
			}
			return s;
		}

		if (slide.type === 'hinweise') {
			s.appendChild(el('h1', '', slide.title || __('Current notices')));
			var wrap = el('div', 'cls-notes');
			var notes = activeNotes();
			for (i = 0; i < notes.length && i < 4; i++) {
				var note = el('div', 'cls-note');
				note.appendChild(el('h2', '', notes[i].titel));
				if (notes[i].text) {
					note.appendChild(el('p', '', notes[i].text));
				}
				if (notes[i].vertretung) {
					note.appendChild(el('p', '', notes[i].vertretung));
				}
				wrap.appendChild(note);
			}
			s.appendChild(wrap);
			return s;
		}

		if (slide.type === 'uhr') {
			if (slide.title) {
				s.appendChild(el('h1', '', slide.title));
			}
			var big = el('p', 'cls-clockbig', timeText(n));
			big.setAttribute('data-live-time', '1');
			s.appendChild(big);
			var date = el('p', 'cls-date', dateText(n));
			date.setAttribute('data-live-date', '1');
			s.appendChild(date);
			return s;
		}

		// Text
		if (slide.image) {
			s.className += ' has-image';
			var bg = el('img', 'cls-bg');
			bg.alt = '';
			bg.src = slide.image;
			s.appendChild(bg);
			s.appendChild(el('div', 'cls-shade'));
		}
		if (slide.title) {
			s.appendChild(el('h1', '', slide.title));
		}
		if (slide.text) {
			s.appendChild(el('p', 'cls-text', slide.text));
		}
		return s;
	}

	function show(slide, index) {
		var node = build(slide);
		stage.appendChild(node);
		// Neu zeichnen erzwingen, damit die Überblendung startet.
		void node.offsetWidth;
		node.className += ' is-on';
		if (shown) {
			var old = shown;
			old.className = old.className.replace(' is-on', '');
			window.setTimeout(function () {
				if (old.parentNode) {
					old.parentNode.removeChild(old);
				}
			}, 900);
		}
		shown = node;
		shownSlide = slide;
		current = index;
	}

	function next(step) {
		window.clearTimeout(timer);
		var count = slides.length, idx, i;
		for (i = 1; i <= count; i++) {
			idx = (((current + step * i) % count) + count) % count;
			if (eligible(slides[idx])) {
				var same = idx === current && shownSlide === slides[idx];
				if (!same || slides[idx].type === 'hinweise' || slides[idx].type === 'zeiten') {
					show(slides[idx], idx);
				}
				timer = window.setTimeout(function () {
					next(1);
				}, Math.max(3, slides[idx].duration || data.duration || 12) * 1000);
				return;
			}
		}
		// Keine Folie passt gerade: Uhr zeigen und später erneut prüfen.
		if (!shownSlide || shownSlide.type !== 'uhr' || current !== -1) {
			show({ type: 'uhr', title: data.firma || '' }, -1);
		}
		timer = window.setTimeout(function () {
			next(1);
		}, 30000);
	}

	function tick() {
		var n = now(), list, i;
		var clock = document.getElementById('cls-clock');
		if (clock && data.clock) {
			var t = timeText(n);
			if (clock.textContent !== t) {
				clock.textContent = t;
			}
		}
		list = document.querySelectorAll('[data-live-time]');
		for (i = 0; i < list.length; i++) {
			if (list[i].textContent !== timeText(n)) {
				list[i].textContent = timeText(n);
			}
		}
		list = document.querySelectorAll('[data-live-date]');
		for (i = 0; i < list.length; i++) {
			if (list[i].textContent !== dateText(n)) {
				list[i].textContent = dateText(n);
			}
		}
		list = document.querySelectorAll('[data-live-status]');
		for (i = 0; i < list.length; i++) {
			var loc = data.locs[list[i].getAttribute('data-live-status')];
			if (loc) {
				fillStatus(list[i], loc);
			}
		}
	}

	/** Prüfwert abfragen; bei Änderung neu laden. Fehler (zum Beispiel kein Netz) werden ignoriert. */
	function poll() {
		try {
			var xhr = new XMLHttpRequest();
			var url = window.location.href.split('#')[0];
			xhr.open('GET', url + (url.indexOf('?') === -1 ? '?' : '&') + 'stand=1&t=' + new Date().getTime(), true);
			xhr.onreadystatechange = function () {
				if (xhr.readyState !== 4 || xhr.status !== 200) {
					return;
				}
				try {
					var res = JSON.parse(xhr.responseText);
					if (res && res.v && res.v !== data.v) {
						window.location.reload();
					}
				} catch (e) {}
			};
			xhr.send();
		} catch (e) {}
	}

	// Kopfzeile
	var head = document.getElementById('cls-head');
	var name = document.getElementById('cls-name');
	if (head) {
		if (!data.head && !data.clock) {
			head.setAttribute('hidden', '');
		}
		if (name && data.head) {
			name.textContent = data.firma || '';
		}
	}

	tick();
	window.setInterval(tick, 1000);
	next(1);
	window.setInterval(poll, Math.max(1, data.refresh || 5) * 60000);

	document.addEventListener('keydown', function (ev) {
		if (ev.key === 'ArrowRight' || ev.keyCode === 39) {
			next(1);
		} else if (ev.key === 'ArrowLeft' || ev.keyCode === 37) {
			next(-1);
		}
	});

	// Bildschirm wach halten, wo der Browser das erlaubt.
	function wake() {
		try {
			if (navigator.wakeLock && navigator.wakeLock.request) {
				navigator.wakeLock.request('screen').catch(function () {});
			}
		} catch (e) {}
	}
	wake();
	document.addEventListener('visibilitychange', function () {
		if (document.visibilityState === 'visible') {
			wake();
		}
	});

	window.chiliLokalScreen = { next: next, eligible: eligible };
})();
