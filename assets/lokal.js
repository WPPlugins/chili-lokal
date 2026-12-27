/*!
 * Chili Lokal – Öffnungsstatus, Hinweise und Anruf-Knopf.
 * Der Status wird im Browser aus den ausgegebenen Zeiten berechnet (verträgt Seiten-Cache).
 * Es werden keine Daten gesendet und nichts im Browser gespeichert.
 */
(function (root) {
	'use strict';

	var i18n = root.wp && root.wp.i18n ? root.wp.i18n : null;
	var D = 'chili-lokal';

	function __(text, ctx) {
		if (!i18n) {
			return text;
		}
		return ctx ? i18n._x(text, ctx, D) : i18n.__(text, D);
	}

	/** Replaces %s, %1$s, %2$s … (fallback when wp.i18n is missing). */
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

	var DAYS = ['', __('Monday'), __('Tuesday'), __('Wednesday'), __('Thursday'), __('Friday'), __('Saturday'), __('Sunday')];

	function pad(n) {
		return (n < 10 ? '0' : '') + n;
	}

	function toMin(s) {
		var p = String(s).split(':');
		return parseInt(p[0], 10) * 60 + parseInt(p[1], 10);
	}

	/** Minutes since midnight as “9:30 am” or “09:30”, depending on the time format of the site (zone.h12). */
	var h12 = false;

	function fmtMin(m) {
		m = ((m % 1440) + 1440) % 1440;
		var h = Math.floor(m / 60);
		if (h12) {
			return (h % 12 === 0 ? 12 : h % 12) + ':' + pad(m % 60) + ' ' + (h < 12 ? __('AM') : __('PM'));
		}
		return pad(h) + ':' + pad(m % 60);
	}

	/** Time slots as text; slots: [['09:00','12:00'], …]. */
	function slotsText(slots, sep) {
		if (!slots || !slots.length) {
			return __('closed');
		}
		var out = [];
		for (var i = 0; i < slots.length; i++) {
			if (slots[i][0] === '00:00' && slots[i][1] === '00:00') {
				out.push(__('open all day'));
			} else {
				out.push(sprintf(__('%1$s–%2$s', 'opening time range'), fmtMin(toMin(slots[i][0])), fmtMin(toMin(slots[i][1]))));
			}
		}
		return out.join(sep === undefined ? ', ' : sep);
	}

	/** Date in the language of the page. options: Intl options; falls back to the ISO date. */
	function fmtDate(ymd, options, lang) {
		var p = ymd.split('-');
		try {
			return new Date(Date.UTC(+p[0], +p[1] - 1, +p[2], 12)).toLocaleDateString(lang || undefined, Object.assign({ timeZone: 'UTC' }, options));
		} catch (e) {
			return ymd;
		}
	}

	function addDays(ymd, n) {
		var p = ymd.split('-');
		var d = new Date(Date.UTC(+p[0], +p[1] - 1, +p[2]) + n * 86400000);
		return d.getUTCFullYear() + '-' + pad(d.getUTCMonth() + 1) + '-' + pad(d.getUTCDate());
	}

	/** ISO-Wochentag: 1 = Montag … 7 = Sonntag. */
	function weekday(ymd) {
		var p = ymd.split('-');
		var d = new Date(Date.UTC(+p[0], +p[1] - 1, +p[2])).getUTCDay();
		return d === 0 ? 7 : d;
	}

	/**
	 * Aktuelle Zeit in der Zeitzone der Website.
	 * zone: { tz: 'Europe/Berlin', offset: 60 } – offset (Minuten) ist der Rückfall ohne Zonennamen.
	 */
	function nowIn(zone, date) {
		date = date || new Date();
		zone = zone || {};
		if (zone.h12 !== undefined) {
			h12 = !!zone.h12;
		}
		var y, mo, d, h, mi;
		if (zone.tz && typeof Intl !== 'undefined' && Intl.DateTimeFormat) {
			try {
				var parts = new Intl.DateTimeFormat('en-GB', {
					timeZone: zone.tz,
					hourCycle: 'h23',
					year: 'numeric',
					month: '2-digit',
					day: '2-digit',
					hour: '2-digit',
					minute: '2-digit'
				}).formatToParts(date);
				var map = {};
				for (var i = 0; i < parts.length; i++) {
					map[parts[i].type] = parts[i].value;
				}
				y = +map.year;
				mo = +map.month;
				d = +map.day;
				h = +map.hour % 24;
				mi = +map.minute;
			} catch (e) {
				y = undefined;
			}
		}
		if (y === undefined || isNaN(y)) {
			var s = new Date(date.getTime() + (zone.offset || 0) * 60000);
			y = s.getUTCFullYear();
			mo = s.getUTCMonth() + 1;
			d = s.getUTCDate();
			h = s.getUTCHours();
			mi = s.getUTCMinutes();
		}
		var ymd = y + '-' + pad(mo) + '-' + pad(d);
		return { ymd: ymd, min: h * 60 + mi, stamp: ymd + 'T' + pad(h) + ':' + pad(mi), day: weekday(ymd) };
	}

	/** Zeitfenster eines Tages: Abwesenheit schlägt Sondertag, Sondertag schlägt Wochentag. */
	function dayInfo(loc, ymd) {
		var i, abs = loc.abs || [], sp = loc.special || [];
		for (i = 0; i < abs.length; i++) {
			if (abs[i].f <= ymd && ymd <= abs[i].t) {
				return { slots: [], reason: abs[i].l || '', kind: 'abs' };
			}
		}
		var md = ymd.slice(5), exact = null, yearly = null;
		for (i = 0; i < sp.length; i++) {
			if (sp[i].d === ymd) {
				exact = sp[i];
			} else if (sp[i].y && sp[i].d.slice(5) === md && sp[i].d <= ymd) {
				yearly = sp[i];
			}
		}
		var s = exact || yearly;
		if (s) {
			return { slots: s.s || [], reason: s.l || '', kind: 'special' };
		}
		var hours = loc.hours || {};
		return { slots: hours[weekday(ymd)] || [], reason: '', kind: 'regular' };
	}

	/**
	 * Öffnungsstatus.
	 * Ergebnis: { open, until (Minuten), left (Minuten bis Schluss), next: { ymd, min, days }, reason }.
	 */
	function status(loc, date) {
		var now = nowIn(loc, date);
		var today = dayInfo(loc, now.ymd);
		var yest = dayInfo(loc, addDays(now.ymd, -1));
		var i, f, t, until = null;

		for (i = 0; i < yest.slots.length; i++) {
			f = toMin(yest.slots[i][0]);
			t = toMin(yest.slots[i][1]);
			if (t <= f && t > 0 && now.min < t && (until === null || t > until)) {
				until = t;
			}
		}
		for (i = 0; i < today.slots.length; i++) {
			f = toMin(today.slots[i][0]);
			t = toMin(today.slots[i][1]);
			if (t <= f) {
				t += 1440;
			}
			if (now.min >= f && now.min < t && (until === null || t > until)) {
				until = t;
			}
		}

		if (until !== null) {
			// Direkt anschließende Zeitfenster zusammenziehen (auch über Mitternacht).
			var tomorrow = dayInfo(loc, addDays(now.ymd, 1)), changed = true, guard = 0;
			while (changed && guard++ < 8) {
				changed = false;
				for (i = 0; i < today.slots.length; i++) {
					f = toMin(today.slots[i][0]);
					t = toMin(today.slots[i][1]);
					if (t <= f) {
						t += 1440;
					}
					if (f <= until && t > until) {
						until = t;
						changed = true;
					}
				}
				for (i = 0; i < tomorrow.slots.length; i++) {
					f = toMin(tomorrow.slots[i][0]) + 1440;
					t = toMin(tomorrow.slots[i][1]) + 1440;
					if (t <= f) {
						t += 1440;
					}
					if (f <= until && t > until) {
						until = t;
						changed = true;
					}
				}
			}
			return { open: true, until: until % 1440, left: until - now.min, next: null, reason: '' };
		}

		for (var d = 0; d <= 120; d++) {
			var ymd = addDays(now.ymd, d);
			var info = d === 0 ? today : dayInfo(loc, ymd);
			var best = null;
			for (i = 0; i < info.slots.length; i++) {
				f = toMin(info.slots[i][0]);
				if ((d > 0 || f > now.min) && (best === null || f < best)) {
					best = f;
				}
			}
			if (best !== null) {
				return { open: false, until: null, left: 0, next: { ymd: ymd, min: best, days: d }, reason: today.reason };
			}
		}
		return { open: false, until: null, left: 0, next: null, reason: today.reason };
	}

	var statusLang = '';

	/** Status als Text: { open, label, detail }. */
	function statusText(st) {
		if (st.open) {
			return {
				open: true,
				label: __('Open now'),
				detail: st.left >= 1440 ? '' : sprintf(__('closes at %s'), fmtMin(st.until))
			};
		}
		var label = st.reason ? sprintf(__('Closed now (%s)'), st.reason) : __('Closed now');
		var detail = '';
		if (st.next) {
			var when;
			if (st.next.days === 0) {
				when = __('today');
			} else if (st.next.days === 1) {
				when = __('tomorrow');
			} else if (st.next.days < 7) {
				when = sprintf(__('on %s'), DAYS[weekday(st.next.ymd)]);
			} else {
				when = sprintf(__('on %s'), fmtDate(st.next.ymd, { day: 'numeric', month: 'numeric' }, statusLang));
			}
			detail = sprintf(__('opens again %1$s at %2$s'), when, fmtMin(st.next.min));
		}
		return { open: false, label: label, detail: detail };
	}

	/** Ist ein Zeitraum (von/bis als „JJJJ-MM-TTTHH:MM“) jetzt aktiv? Leere Grenzen gelten als offen. */
	function inRange(stamp, von, bis) {
		return (!von || von <= stamp) && (!bis || stamp <= bis);
	}

	var api = {
		days: DAYS,
		slotsText: slotsText,
		fmtDate: fmtDate,
		toMin: toMin,
		fmtMin: fmtMin,
		addDays: addDays,
		weekday: weekday,
		nowIn: nowIn,
		dayInfo: dayInfo,
		status: status,
		statusText: statusText,
		inRange: inRange
	};

	root.ChiliLokal = api;
	if (typeof module !== 'undefined' && module.exports) {
		module.exports = api;
	}

	/* ------------------------------------------------------------ Seite */

	if (typeof document === 'undefined') {
		return;
	}

	function each(sel, fn) {
		var list = document.querySelectorAll(sel);
		for (var i = 0; i < list.length; i++) {
			fn(list[i]);
		}
	}

	function setHidden(el, hidden) {
		if (hidden) {
			el.setAttribute('hidden', '');
		} else {
			el.removeAttribute('hidden');
		}
	}

	function update() {
		var data = root.chiliLokalData;
		if (!data || !data.locs) {
			return;
		}
		var zone = data.zone || {};
		statusLang = zone.lang || '';
		var now = nowIn(zone);
		var cache = {};

		function st(id) {
			if (!(id in cache)) {
				cache[id] = data.locs[id] ? status(data.locs[id]) : null;
			}
			return cache[id];
		}

		// „Jetzt geöffnet“
		each('[data-chili-lokal-status]', function (el) {
			var s = st(el.getAttribute('data-chili-lokal-status'));
			if (!s) {
				return;
			}
			var t = statusText(s);
			var key = t.label + '|' + t.detail;
			if (el.getAttribute('data-shown') === key) {
				return;
			}
			el.setAttribute('data-shown', key);
			el.className = el.className.replace(/\s*is-(open|closed)/g, '') + (t.open ? ' is-open' : ' is-closed');
			while (el.firstChild) {
				el.removeChild(el.firstChild);
			}
			var dot = document.createElement('span');
			dot.className = 'chili-lokal-status__dot';
			dot.setAttribute('aria-hidden', 'true');
			var strong = document.createElement('strong');
			strong.textContent = t.label;
			el.appendChild(dot);
			el.appendChild(strong);
			if (t.detail) {
				var span = document.createElement('span');
				span.className = 'chili-lokal-status__detail';
				span.textContent = ' · ' + t.detail;
				el.appendChild(span);
			}
		});

		// Heutige Zeile der Tabelle hervorheben
		each('[data-chili-lokal-day]', function (el) {
			var today = String(now.day) === el.getAttribute('data-chili-lokal-day');
			if (today) {
				el.setAttribute('aria-current', 'date');
			} else {
				el.removeAttribute('aria-current');
			}
		});

		// Zeitgesteuerte Einträge (Hinweise, Sondertage)
		each('[data-chili-lokal-bis]', function (el) {
			var von = el.getAttribute('data-chili-lokal-von') || '';
			var bis = el.getAttribute('data-chili-lokal-bis') || '';
			setHidden(el, !inRange(now.stamp, von, bis));
		});

		// Gruppen ohne sichtbaren Eintrag ausblenden, Leer-Text zeigen
		each('[data-chili-lokal-group]', function (el) {
			var items = el.querySelectorAll('[data-chili-lokal-bis]');
			var visible = 0;
			for (var i = 0; i < items.length; i++) {
				if (!items[i].hasAttribute('hidden')) {
					visible++;
				}
			}
			var empty = el.querySelector('[data-chili-lokal-leer]');
			if (empty) {
				setHidden(empty, visible > 0);
				setHidden(el, false);
			} else {
				setHidden(el, visible === 0);
			}
		});

		// Hinweisleiste an den Anfang der Seite setzen
		each('.chili-lokal-bar', function (el) {
			if (el.getAttribute('data-closed') === '1') {
				setHidden(el, true);
				return;
			}
			if (!el.hasAttribute('hidden') && document.body && document.body.firstChild !== el) {
				document.body.insertBefore(el, document.body.firstChild);
			}
		});

		// Anruf-Knopf: nur während der Öffnungszeiten
		each('[data-chili-lokal-open]', function (el) {
			var s = st(el.getAttribute('data-chili-lokal-open'));
			setHidden(el, !(s && s.open));
		});
		var bar = document.querySelector('.chili-lokal-btn--leiste');
		var cls = document.documentElement.className.replace(/\s*chili-lokal-has-leiste/g, '');
		if (bar && !bar.hasAttribute('hidden')) {
			cls += ' chili-lokal-has-leiste';
		}
		if (cls !== document.documentElement.className) {
			document.documentElement.className = cls;
		}
	}

	function init() {
		update();
		root.setInterval(update, 30000);

		// Leiste schließen (gilt nur für diesen Seitenaufruf, es wird nichts gespeichert)
		document.addEventListener('click', function (ev) {
			var t = ev.target;
			while (t && t !== document) {
				if (t.getAttribute && t.hasAttribute('data-chili-lokal-close')) {
					var barEl = t.parentNode;
					while (barEl && !(barEl.className && String(barEl.className).indexOf('chili-lokal-bar') !== -1)) {
						barEl = barEl.parentNode;
					}
					if (barEl) {
						barEl.setAttribute('data-closed', '1');
						setHidden(barEl, true);
					}
					return;
				}
				t = t.parentNode;
			}
			// Menü des Knopfs schließen, wenn daneben geklickt wird
			each('.chili-lokal-btn details[open]', function (d) {
				if (!d.contains(ev.target)) {
					d.removeAttribute('open');
				}
			});
		});
		document.addEventListener('keydown', function (ev) {
			if (ev.key === 'Escape' || ev.key === 'Esc') {
				each('.chili-lokal-btn details[open]', function (d) {
					d.removeAttribute('open');
					var s = d.querySelector('summary');
					if (s) {
						s.focus();
					}
				});
			}
		});
	}

	api.update = update;

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})(typeof window !== 'undefined' ? window : this);
