/*
 * Cookie Consent Manager — consent engine.
 * Printed inline at the very top of the page head so it runs before any tracker.
 * Owns consent state, Google Consent Mode, unblocking, embed placeholders
 * and clean-up on withdrawal. The banner UI (cocoman-banner.js) sits on top.
 * NOTE: this file is printed inline in the page, so neither this source nor
 * its minified copy may contain anything that looks like a script tag
 * (opening or closing, even inside a string or comment) or an HTML comment
 * opener. HTML optimisers can mistake those for real tags. The build check
 * (npm run check) enforces this.
 */
(function () {
	'use strict';

	var S = window.cocomanSettings;
	if (!S || window.__cocoman) return;

	var COOKIE = 'cocoman_consent';
	var LEGACY_COOKIE = 'ccm_consent'; // 1.0.x name, carried over once.
	var KEYS = ['necessary', 'preferences', 'analytics', 'marketing'];
	var DAY = 86400000;
	// 1.0.x pages (e.g. still in a page cache) use data-ccm-* attributes.
	var SELECTOR = 'script[data-cocoman-category],iframe[data-cocoman-category],script[data-ccm-category],iframe[data-ccm-category]';

	// Reads data-cocoman-<name>, falling back to the 1.0.x data-ccm-<name>.
	function dattr(el, name) {
		var v = el.getAttribute('data-cocoman-' + name);
		return v !== null ? v : el.getAttribute('data-ccm-' + name);
	}
	function dremove(el, name) {
		el.removeAttribute('data-cocoman-' + name);
		el.removeAttribute('data-ccm-' + name);
	}

	// ---------------------------------------------------------------- state

	function visible(key) {
		return key === 'necessary' || !!(S.categories[key] && S.categories[key].enabled);
	}

	function normalize(cats) {
		var out = {};
		KEYS.forEach(function (k) {
			out[k] = k === 'necessary' ? true : (!!(cats && cats[k]) && visible(k));
		});
		return out;
	}

	function readCookie(name) {
		var m = document.cookie.match(new RegExp('(?:^|;\\s*)' + name + '=([^;]*)'));
		if (!m) return null;
		try {
			var r = JSON.parse(decodeURIComponent(m[1]));
			return r && typeof r === 'object' && r.categories ? r : null;
		} catch (e) {
			return null;
		}
	}

	function readRecord() {
		return readCookie(COOKIE) || readCookie(LEGACY_COOKIE);
	}

	// A decision counts only if it was made under the current policy
	// version and within the configured lifetime, measured from when the
	// visitor actually decided (not from their latest visit).
	function isValid(r) {
		if (!r || String(r.policyVersion) !== String(S.policyVersion)) return false;
		var ts = +r.ts || 0;
		return ts > 0 && (Date.now() - ts) < (S.expiryDays || 90) * DAY;
	}

	var record = readRecord();
	var current = isValid(record) ? normalize(record.categories) : null;

	// Carry a 1.0.x choice over to the new cookie name, keeping its
	// original date so it still expires on schedule. The old cookie stays
	// until the visitor next decides, so any page still served from an old
	// cache keeps respecting it.
	if (current && !readCookie(COOKIE)) {
		writeRecord({ uuid: record.uuid, categories: current, policyVersion: String(S.policyVersion), ts: +record.ts, v: 2 },
			+record.ts + (S.expiryDays || 90) * DAY);
	}

	function uuid() {
		if (window.crypto && window.crypto.randomUUID) return window.crypto.randomUUID();
		var b = new Uint8Array(16);
		if (window.crypto && window.crypto.getRandomValues) window.crypto.getRandomValues(b);
		else for (var i = 0; i < 16; i++) b[i] = Math.floor(Math.random() * 256);
		b[6] = (b[6] & 0x0f) | 0x40;
		b[8] = (b[8] & 0x3f) | 0x80;
		var h = Array.prototype.map.call(b, function (x) { return (x + 0x100).toString(16).slice(1); }).join('');
		return h.slice(0, 8) + '-' + h.slice(8, 12) + '-' + h.slice(12, 16) + '-' + h.slice(16, 20) + '-' + h.slice(20);
	}

	function writeRecord(rec, expiresAt) {
		var secure = location.protocol === 'https:' ? '; Secure' : '';
		document.cookie = COOKIE + '=' + encodeURIComponent(JSON.stringify(rec)) +
			'; expires=' + new Date(expiresAt).toUTCString() + '; path=/; SameSite=Lax' + secure;
	}

	// ---------------------------------------------------- Google Consent Mode

	window.dataLayer = window.dataLayer || [];
	if (typeof window.gtag !== 'function') {
		window.gtag = function () { window.dataLayer.push(arguments); };
	}

	function gcm(c) {
		c = c || {};
		return {
			ad_storage: c.marketing ? 'granted' : 'denied',
			ad_user_data: c.marketing ? 'granted' : 'denied',
			ad_personalization: c.marketing ? 'granted' : 'denied',
			analytics_storage: c.analytics ? 'granted' : 'denied',
			personalization_storage: c.preferences ? 'granted' : 'denied',
			functionality_storage: 'granted',
			security_storage: 'granted'
		};
	}

	var defaults = gcm(null);
	defaults.wait_for_update = 500;
	window.gtag('consent', 'default', defaults);
	window.gtag('set', 'ads_data_redaction', true);
	// Returning visitor: Google tags get the real state immediately,
	// before any of them load — not later at DOMContentLoaded.
	if (current) window.gtag('consent', 'update', gcm(current));

	// ------------------------------------------------- restoring blocked tags

	// Restored scripts run strictly in document order: each external
	// script must finish loading before the next blocked script is added,
	// so inline code that depends on a library always finds it.
	var queue = [];
	var running = false;

	function enqueue(el) {
		if (el.__cocomanQueued || !isBlocked(el)) return;
		el.__cocomanQueued = true;
		queue.push(el);
		if (!running) next();
	}

	function replaceNode(oldEl, newEl) {
		if (oldEl.parentNode) oldEl.parentNode.replaceChild(newEl, oldEl);
		else (document.head || document.documentElement).appendChild(newEl);
	}

	function next() {
		var el = queue.shift();
		if (!el) { running = false; return; }
		running = true;

		if (el.tagName === 'IFRAME') {
			restoreIframe(el);
			next();
			return;
		}
		if (el.tagName !== 'SCRIPT') { next(); return; }

		var s = document.createElement('script');
		var src = null;
		for (var i = 0; i < el.attributes.length; i++) {
			var a = el.attributes[i];
			if (a.name === 'type' || a.name === 'data-cocoman-category' || a.name === 'data-ccm-category') continue;
			if (a.name === 'data-cocoman-type' || a.name === 'data-ccm-type') { s.setAttribute('type', a.value); continue; }
			if (a.name === 'data-cocoman-src' || a.name === 'data-ccm-src') { src = a.value; continue; }
			s.setAttribute(a.name, a.value);
		}

		if (!src) {
			s.text = el.text;
			replaceNode(el, s);
			next();
			return;
		}

		var waitForIt = !el.hasAttribute('async');
		var done = false;
		function go() { if (!done) { done = true; next(); } }
		if (waitForIt) {
			s.addEventListener('load', go);
			s.addEventListener('error', go);
			setTimeout(go, 8000);
		}
		s.async = !waitForIt ? true : false;
		s.src = src;
		replaceNode(el, s);
		if (!waitForIt) next();
	}

	function restoreIframe(el) {
		var src = dattr(el, 'src');
		var lazy = dattr(el, 'data-lazy-src');
		var dsrc = dattr(el, 'data-src');

		dremove(el, 'category');
		dremove(el, 'placeholder');
		el.removeAttribute('srcdoc');
		dremove(el, 'src');
		if (lazy !== null) { dremove(el, 'data-lazy-src'); el.setAttribute('data-lazy-src', lazy); }
		if (dsrc !== null) { dremove(el, 'data-src'); el.setAttribute('data-src', dsrc); }

		var real = src && !hasScheme(src, /^(about|data|javascript):/i) ? src : (lazy || dsrc || src);
		if (real && !hasScheme(real, /^(javascript|vbscript):/i)) el.setAttribute('src', real);
	}

	// Browsers ignore whitespace and control characters inside a URL's
	// scheme ("java\tscript:"), so strip them before checking it.
	function hasScheme(url, re) {
		return re.test(String(url).replace(/[\u0000-\u0020\u007f-\u009f]/g, ''));
	}

	// Only script tags of type text/plain and iframe tags can be blocked tags.
	// Any other element carrying the attribute is ignored: post content
	// from users without the unfiltered_html capability may contain
	// data-* attributes, and restoring e.g. a link carrying data-cocoman-category
	// would turn its text into a running script (stored XSS).
	function isBlocked(el) {
		if (!el || el.nodeType !== 1 || !el.getAttribute) return null;
		var cat = dattr(el, 'category');
		if (!cat || KEYS.indexOf(cat) < 0) return null;
		if (el.tagName === 'SCRIPT') return (el.getAttribute('type') || '').toLowerCase() === 'text/plain' ? cat : null;
		if (el.tagName === 'IFRAME') return cat;
		return null;
	}

	// ---------------------------------------------------- embed placeholders

	function hex(c, fallback) {
		c = String(c || '').trim();
		if (/^#[0-9a-f]{3}$/i.test(c)) c = '#' + c[1] + c[1] + c[2] + c[2] + c[3] + c[3];
		return /^#[0-9a-f]{6}$/i.test(c) ? c : fallback;
	}

	function readableOn(bg) {
		var n = parseInt(bg.slice(1), 16);
		var ch = [(n >> 16) & 255, (n >> 8) & 255, n & 255].map(function (v) {
			v /= 255;
			return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4);
		});
		var L = 0.2126 * ch[0] + 0.7152 * ch[1] + 0.0722 * ch[2];
		return L > 0.4 ? '#0b0b0b' : '#ffffff';
	}

	function placeholder(el) {
		if (dattr(el, 'placeholder') !== null) return;
		var cat = dattr(el, 'category');
		if (KEYS.indexOf(cat) < 0) return;

		var t = S.texts || {};
		var st = S.style || {};
		var bg = hex(st.bg, '#111111');
		var fg = hex(st.text, '#f5f5f5');
		var accent = hex(st.accent, '#12CB96');
		var label = (S.categories[cat] && S.categories[cat].label) || cat;
		var host = '';
		try {
			host = new URL(dattr(el, 'src') || dattr(el, 'data-lazy-src') || dattr(el, 'data-src') || '', location.href).hostname.replace(/^www\./, '');
		} catch (e) { /* ignore */ }

		var msg = String(t.placeholderText || '')
			.replace('%1$s', host || t.thisProvider || '')
			.replace('%2$s', label);

		var css = 'html,body{margin:0;height:100%}' +
			'body{display:flex;align-items:center;justify-content:center;box-sizing:border-box;padding:16px;background:' + bg + ';color:' + fg + ';font:14px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;text-align:center}' +
			'.w{max-width:420px}p{margin:0 0 14px}' +
			'button{font:inherit;font-weight:600;cursor:pointer;border:0;border-radius:8px;padding:10px 18px;min-height:44px;background:' + accent + ';color:' + readableOn(accent) + '}' +
			'button:focus-visible,a:focus-visible{outline:2px solid ' + accent + ';outline-offset:3px}' +
			'a{display:inline-block;margin-top:10px;color:inherit;opacity:.8;font-size:13px}';

		// The placeholder is built with DOM methods once its empty frame has
		// loaded, never from an HTML string. This file is printed inline, and
		// HTML optimisers look for landmarks such as the closing head or body
		// tag, style or script tags anywhere in the page, including inside
		// scripts. Markup in here would make them cut this script apart.
		el.__cocomanPlaceholder = {
			css: css,
			msg: msg,
			button: String(t.placeholderButton || ''),
			link: String(t.placeholderLink || '')
		};
		if (!el.__cocomanListening) {
			el.__cocomanListening = true;
			el.addEventListener('load', function () { fillPlaceholder(el); });
		}
		el.setAttribute('data-cocoman-placeholder', '');
		el.setAttribute('srcdoc', ' ');
	}

	function fillPlaceholder(el) {
		if (dattr(el, 'placeholder') === null || !el.__cocomanPlaceholder) return; // Real content loaded.
		var d;
		try { d = el.contentDocument; } catch (e) { return; }
		if (!d || !d.body || d.getElementById('a')) return;
		var p = el.__cocomanPlaceholder;

		function make(tag, attrs, text) {
			var n = d.createElement(tag);
			for (var k in attrs) n.setAttribute(k, attrs[k]);
			if (text) n.textContent = text;
			return n;
		}

		var style = make('style', {}, p.css);
		(d.head || d.documentElement).appendChild(style);
		var wrap = make('div', { 'class': 'w' });
		var allow = make('button', { type: 'button', id: 'a' }, p.button);
		var settings = make('a', { href: '#', id: 's' }, p.link);
		wrap.appendChild(make('p', {}, p.msg));
		wrap.appendChild(allow);
		wrap.appendChild(make('br', {}));
		wrap.appendChild(settings);
		d.body.appendChild(wrap);

		allow.addEventListener('click', function () { window.cocomanConsent.allow(dattr(el, 'category')); });
		settings.addEventListener('click', function (e) { e.preventDefault(); window.cocomanConsent.openPreferences(); });
	}

	// ---------------------------------------------------------------- sweep

	function sweep() {
		var nodes = document.querySelectorAll(SELECTOR);
		for (var i = 0; i < nodes.length; i++) {
			var el = nodes[i];
			var cat = isBlocked(el);
			if (!cat) continue;
			if (current && current[cat]) enqueue(el);
			else if (el.tagName === 'IFRAME') placeholder(el);
		}
	}

	// Returning visitors: restore allowed tags *while the page is still
	// being parsed*, so trackers start as early as they normally would
	// (and still see DOMContentLoaded). An element is only processed once
	// the parser has moved past it (it has a next sibling), so inline
	// script text is always complete.
	var observer = null;
	var pending = [];

	function flush(all) {
		while (pending.length && (all || pending[0].nextSibling)) enqueue(pending.shift());
	}

	if (current && window.MutationObserver) {
		observer = new MutationObserver(function (mutations) {
			for (var i = 0; i < mutations.length; i++) {
				var added = mutations[i].addedNodes;
				for (var j = 0; j < added.length; j++) {
					var n = added[j];
					if (n.nodeType !== 1) continue;
					var cat = isBlocked(n);
					if (cat && current && current[cat] && n.tagName === 'SCRIPT') pending.push(n);
					else if (cat && current && current[cat]) enqueue(n);
				}
			}
			flush(false);
		});
		observer.observe(document.documentElement, { childList: true, subtree: true });
	}

	function onReady(fn) {
		if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', fn);
		else fn();
	}

	onReady(function () {
		if (observer) { observer.disconnect(); observer = null; }
		flush(true);
		sweep();
	});

	// ------------------------------------------- withdrawal: cookie clean-up

	function patternToRegex(p) {
		return new RegExp('^' + String(p).replace(/[.+?^${}()|[\]\\]/g, '\\$&').replace(/\*/g, '.*') + '$');
	}

	function expireEverywhere(name) {
		var parts = location.hostname.split('.');
		var domains = [''];
		for (var i = 0; i < parts.length - 1; i++) {
			var d = parts.slice(i).join('.');
			domains.push(d, '.' + d);
		}
		var paths = ['/'];
		var segs = location.pathname.split('/');
		for (var k = 2; k <= segs.length; k++) paths.push(segs.slice(0, k).join('/') || '/');
		domains.forEach(function (d) {
			paths.forEach(function (p) {
				document.cookie = name + '=; expires=Thu, 01 Jan 1970 00:00:00 GMT; max-age=0; path=' + p + (d ? '; domain=' + d : '');
			});
		});
	}

	function deleteCookiesFor(category) {
		var patterns = (S.cleanup && S.cleanup[category]) || [];
		if (!patterns.length) return;
		var res = patterns.map(patternToRegex);
		document.cookie.split(';').forEach(function (c) {
			var name = c.split('=')[0].trim();
			if (!name || name === COOKIE || name === LEGACY_COOKIE) return;
			for (var i = 0; i < res.length; i++) {
				if (res[i].test(name)) { expireEverywhere(name); return; }
			}
		});
	}

	// --------------------------------------------------------------- logging

	function log(id, cats, method) {
		try {
			if (!window.fetch || !S.restUrl) return;
			window.fetch(S.restUrl, {
				method: 'POST',
				headers: { 'Content-Type': 'application/json' },
				credentials: 'omit',
				keepalive: true,
				body: JSON.stringify({
					consent_uuid: id,
					categories: cats,
					consent_method: method,
					policy_version: String(S.policyVersion),
					// Page only — no query string or #fragment, which can hold personal data.
					page_url: location.origin + location.pathname
				})
			}).catch(function () { /* logging must never affect the visitor */ });
		} catch (e) { /* ditto */ }
	}

	// ------------------------------------------------------------ save choice

	/**
	 * Records a new decision. Returns 'reload' when the page is about to
	 * reload (a category that was active on this page was withdrawn — a
	 * tracker that has already run can't be unloaded any other way).
	 */
	function save(categories, method) {
		var prev = current;
		var cats = normalize(categories);
		var existing = readRecord();
		var id = existing && /^[a-f0-9-]{36}$/i.test(existing.uuid || '') ? existing.uuid : uuid();
		var now = Date.now();

		writeRecord({ uuid: id, categories: cats, policyVersion: String(S.policyVersion), ts: now, v: 2 },
			now + (S.expiryDays || 90) * DAY);
		current = cats;
		expireEverywhere(LEGACY_COOKIE); // the 1.0.x cookie is replaced by the new decision

		window.gtag('consent', 'update', gcm(cats));

		// Refused categories: remove their known first-party cookies.
		KEYS.forEach(function (k) { if (!cats[k]) deleteCookiesFor(k); });

		log(id, cats, method);

		try {
			document.dispatchEvent(new CustomEvent('cocomanConsentUpdated', { detail: { categories: cats, method: method } }));
			document.dispatchEvent(new CustomEvent('ccmConsentUpdated', { detail: { categories: cats, method: method } })); // 1.0.x name
		} catch (e) { /* old browsers */ }

		var withdrew = !!prev && KEYS.some(function (k) { return prev[k] && !cats[k]; });
		if (withdrew) {
			setTimeout(function () { location.reload(); }, 350);
			return 'reload';
		}

		sweep();
		return 'ok';
	}

	// ------------------------------------------------------------ public API

	var openRequested = false;

	window.__cocoman = {
		settings: S,
		keys: KEYS,
		visible: visible,
		normalize: normalize,
		get: function () { return current ? normalize(current) : null; },
		storedChoice: function () {
			var r = readRecord();
			return r ? normalize(r.categories) : null;
		},
		save: save,
		takeOpenRequest: function () { var r = openRequested; openRequested = false; return r; }
	};

	window.cocomanConsent = {
		getConsent: function () { return current ? normalize(current) : null; },
		hasConsent: function (category) { return !!(current && current[category]); },
		openPreferences: function () {
			if (window.CocomanBanner && window.CocomanBanner.open) window.CocomanBanner.open();
			else openRequested = true;
		},
		// Used by embed placeholders: allow one category on top of the
		// visitor's existing choices.
		allow: function (category) {
			if (!visible(category)) return;
			var next = current ? normalize(current) : normalize(null);
			next[category] = true;
			save(next, 'custom');
			if (window.CocomanBanner && window.CocomanBanner.refresh) window.CocomanBanner.refresh();
		}
	};
	// 1.0.x name for the public API, kept for existing theme code.
	window.ccmConsent = window.cocomanConsent;
})();
