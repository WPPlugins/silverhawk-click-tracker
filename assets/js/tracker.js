/*!
 * SilverHawk Click Tracker
 * Privacy-friendly click counting: no cookies, no IP addresses, nothing sent to third parties.
 */
(function () {
	'use strict';

	var C = window.shctrConfig;
	if (!C || !document.addEventListener) { return; }

	function ready(fn) {
		if (document.readyState !== 'loading') { fn(); } else { document.addEventListener('DOMContentLoaded', fn); }
	}

	function isLoggedIn() {
		return document.body && document.body.classList && document.body.classList.contains('logged-in');
	}

	function device() {
		var w = window.innerWidth || document.documentElement.clientWidth || 1024;
		if (w < 768) { return 'mobile'; }
		if (w < 1025) { return 'tablet'; }
		return 'desktop';
	}

	function param(name) {
		var m = new RegExp('[?&]' + name + '=([^&#]*)', 'i').exec(window.location.search);
		if (!m) { return ''; }
		try { return decodeURIComponent(m[1].replace(/\+/g, ' ')).slice(0, 40); } catch (e) { return ''; }
	}

	// Where the visitor came from: referrer host + first path segment, or UTM tags.
	function sourceInfo() {
		var info = { rh: '', rp: '', us: param('utm_source'), um: param('utm_medium') };
		try {
			if (document.referrer) {
				var u = new URL(document.referrer);
				info.rh = u.hostname || (u.protocol === 'android-app:' ? document.referrer.replace(/^android-app:\/\//, '').split('/')[0] : '');
				info.rp = (u.pathname || '').split('/').slice(0, 2).join('/');
			}
		} catch (e) {}

		if (!C.src) { return info; }
		var own = window.location.hostname.replace(/^www\./, '');
		var external = !!(info.us || (info.rh && info.rh.replace(/^www\./, '') !== own));
		// Optional: remember the landing source for this tab only (sessionStorage, cleared when the tab closes).
		try {
			var key = 'shctr_src';
			if (external) {
				window.sessionStorage.setItem(key, JSON.stringify(info));
				return info;
			}
			var saved = window.sessionStorage.getItem(key);
			if (saved) { return JSON.parse(saved); }
			if (!info.rh) { window.sessionStorage.setItem(key, JSON.stringify(info)); }
		} catch (e2) {}
		return info;
	}

	var SRC = null;

	// Each event carries a short-lived signed token from this site. It is asked for when the visitor
	// first interacts with the page, kept in memory only, and is not used to identify anyone.
	var token = '';
	var tokenTime = 0;
	var asking = false;
	var tries = 0;
	var queue = [];
	var QKEY = 'shctr_queue';

	function fresh() { return token && Date.now() - tokenTime < 5400000; } // Renew after 90 of its 120 minutes.

	function askToken() {
		if (asking || fresh() || tries > 3 || !window.fetch) { return; }
		asking = true;
		tries++;
		var url = C.token;
		var opts = { method: 'POST', credentials: 'omit', cache: 'no-store', keepalive: true };
		if (C.endpoint === 'ajax') {
			url = C.ajax;
			opts.body = new FormData();
			opts.body.append('action', 'shctr_token');
		}
		fetch(url, opts).then(function (r) { return r.ok ? r.json() : {}; }).then(function (r) {
			asking = false;
			if (!r || !r.token) { return; }
			token = r.token;
			tokenTime = Date.now();
			tries = 0;
			flush();
		}).catch(function () { asking = false; });
	}

	function flush() {
		while (queue.length) { deliver(queue.shift()); }
	}

	// If the page closes before the token arrives, keep the waiting clicks for the next page in this tab.
	function holdQueue() {
		if (!C.src || !queue.length) { return; }
		try { window.sessionStorage.setItem(QKEY, JSON.stringify(queue.slice(0, 10))); queue = []; } catch (e) {}
	}

	function restoreQueue() {
		if (!C.src) { return; }
		try {
			var held = JSON.parse(window.sessionStorage.getItem(QKEY) || '[]');
			window.sessionStorage.removeItem(QKEY);
			if (held.length) { queue = held.concat(queue); if (fresh()) { flush(); } else { askToken(); } }
		} catch (e) {}
	}

	function send(payload) {
		if (!SRC) { SRC = sourceInfo(); }
		payload.p = window.location.pathname;
		payload.d = device();
		payload.rh = SRC.rh; payload.rp = SRC.rp; payload.us = SRC.us; payload.um = SRC.um;
		if (fresh()) { deliver(payload); return; }
		if (queue.length < 20) { queue.push(payload); }
		askToken();
	}

	function deliver(payload) {
		payload.k = token;
		var json = JSON.stringify(payload);
		try {
			if (C.endpoint === 'ajax') {
				var fd = new FormData();
				fd.append('action', 'shctr_event');
				fd.append('data', json);
				if (navigator.sendBeacon && navigator.sendBeacon(C.ajax, fd)) { return; }
				fetch(C.ajax, { method: 'POST', body: fd, keepalive: true, credentials: 'omit' });
			} else {
				var blob = new Blob([json], { type: 'text/plain' });
				if (navigator.sendBeacon && navigator.sendBeacon(C.rest, blob)) { return; }
				fetch(C.rest, { method: 'POST', body: json, keepalive: true, credentials: 'omit', headers: { 'Content-Type': 'text/plain' } });
			}
		} catch (e) {}
	}

	function textOf(el) {
		var t = (el.getAttribute && (el.getAttribute('aria-label') || el.getAttribute('title'))) || el.innerText || el.textContent || el.value || '';
		return String(t).replace(/\s+/g, ' ').trim().slice(0, 100);
	}

	function slugToLabel(cls) {
		var m = /(?:^|\s)silverhawk-track--([a-z0-9_-]+)/i.exec(cls || '');
		if (!m) { return ''; }
		return m[1].replace(/[-_]+/g, ' ').replace(/\b\w/g, function (c) { return c.toUpperCase(); });
	}

	function linkInfo(el) {
		var a = el && el.closest ? el.closest('a[href]') : null;
		if (!a) {
			return { lt: (el && el.closest && el.closest('button,[role="button"],input[type="submit"]')) ? 'button' : 'other', tg: '' };
		}
		var href = a.getAttribute('href') || '';
		var low = href.toLowerCase();
		if (low.indexOf('tel:') === 0) { return { lt: 'tel', tg: href.slice(4).replace(/[^\d+]/g, ''), a: a }; }
		if (low.indexOf('mailto:') === 0) { return { lt: 'mailto', tg: href.slice(7).split('?')[0], a: a }; }
		if (low.indexOf('sms:') === 0) { return { lt: 'sms', tg: href.slice(4).split('?')[0].replace(/[^\d+]/g, ''), a: a }; }
		try {
			var u = new URL(a.href, window.location.href);
			if (u.hostname.replace(/^www\./, '') !== window.location.hostname.replace(/^www\./, '')) {
				return { lt: 'external', tg: (u.hostname + u.pathname).slice(0, 200), a: a };
			}
			return { lt: 'internal', tg: u.pathname.slice(0, 200), a: a };
		} catch (e) {
			return { lt: 'other', tg: '', a: a };
		}
	}

	function safeClosest(el, selector) {
		try { return el.closest(selector); } catch (e) { return null; }
	}

	// Decide whether a click should be counted, and with what label.
	function match(target) {
		if (!target || !target.closest) { return null; }
		var clickable = target.closest('a[href],button,[role="button"],input[type="submit"],input[type="button"]');

		// 1. data-silverhawk-track (call bar, Elementor "Track clicks" switch, or added by hand).
		var w = target.closest('[data-silverhawk-track]');
		if (w && (w === clickable || (clickable && w.contains(clickable)) || w.matches('a,button'))) {
			var el1 = (w.matches('a,button') ? w : clickable) || w;
			return { el: el1, l: w.getAttribute('data-silverhawk-label') || textOf(el1) };
		}

		// 2. CSS class "silverhawk-track" or "silverhawk-track--your-label" (Elementor Advanced > CSS Classes).
		var c = target.closest('.silverhawk-track,[class*="silverhawk-track--"]');
		if (c) {
			var el2 = c.matches('a,button') ? c : null;
			if (!el2 && clickable && (c.contains(clickable) || clickable.contains(c))) { el2 = clickable; }
			if (el2 || !clickable) {
				el2 = el2 || c;
				return { el: el2, l: c.getAttribute('data-silverhawk-label') || slugToLabel(c.getAttribute('class')) || textOf(el2) };
			}
		}

		// 3. Custom rules from Settings (label + CSS selector).
		var rules = C.rules || [];
		for (var i = 0; i < rules.length; i++) {
			var r = safeClosest(target, rules[i].s);
			if (r) { return { el: (clickable && r.contains(clickable)) ? clickable : r, l: rules[i].l }; }
		}

		// 4. Automatic link types.
		if (clickable) {
			var info = linkInfo(clickable);
			if ((info.lt === 'tel' && C.tel) || (info.lt === 'mailto' && C.mailto) || (info.lt === 'sms' && C.sms) || (info.lt === 'external' && C.outbound)) {
				return { el: clickable, l: textOf(clickable) || info.tg };
			}
		}
		return null;
	}

	var last = { el: null, t: 0 };

	function onClick(e) {
		var m = match(e.target);
		if (!m) { return; }
		var now = Date.now ? Date.now() : new Date().getTime();
		if (last.el === m.el && now - last.t < 1000) { return; } // ignore double taps
		last = { el: m.el, t: now };
		var info = linkInfo(m.el);
		send({ t: 'click', l: m.l, lt: info.lt, tg: info.tg });
	}

	ready(function () {
		if (C.xli && isLoggedIn()) { return; }
		document.addEventListener('click', onClick, true);
		// Get the token ready on the first sign of a real visitor, before they click.
		['pointerdown', 'pointermove', 'touchstart', 'keydown', 'scroll'].forEach(function (n) {
			window.addEventListener(n, askToken, { passive: true, capture: true });
		});
		window.addEventListener('pagehide', holdQueue);
		window.addEventListener('pageshow', restoreQueue);
		if (C.pv) { send({ t: 'pageview' }); }
		// For developers: window.shctrTrack('Label') counts a custom event.
		window.shctrTrack = function (label) { send({ t: 'click', l: String(label || '').slice(0, 100), lt: 'other', tg: '' }); };
	});
})();
