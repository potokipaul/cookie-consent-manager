/**
 * Cookie Consent Manager — front-end banner.
 * Vanilla JS, Shadow DOM (so it can't collide with theme CSS), no build step.
 */
(function () {
	'use strict';

	if (typeof window.ccmSettings === 'undefined') return;

	var SETTINGS = window.ccmSettings;
	var COOKIE_NAME = 'ccm_consent';
	var CATEGORY_KEYS = ['necessary', 'preferences', 'analytics', 'marketing'];

	// ---------- cookie helpers ----------

	function readCookie(name) {
		var match = document.cookie.match(new RegExp('(?:^|; )' + name + '=([^;]*)'));
		if (!match) return null;
		try {
			return JSON.parse(decodeURIComponent(match[1]));
		} catch (e) {
			return null;
		}
	}

	function writeCookie(name, valueObj, days) {
		var expires = new Date();
		expires.setTime(expires.getTime() + days * 24 * 60 * 60 * 1000);
		var secure = location.protocol === 'https:' ? '; Secure' : '';
		document.cookie = name + '=' + encodeURIComponent(JSON.stringify(valueObj)) +
			'; expires=' + expires.toUTCString() + '; path=/; SameSite=Lax' + secure;
	}

	function uuid() {
		if (window.crypto && window.crypto.randomUUID) return window.crypto.randomUUID();
		return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function (c) {
			var r = (Math.random() * 16) | 0, v = c === 'x' ? r : (r & 0x3) | 0x8;
			return v.toString(16);
		});
	}

	// ---------- Google Consent Mode v2 ----------

	function pushConsentUpdate(categories) {
		window.dataLayer = window.dataLayer || [];
		if (typeof window.gtag !== 'function') {
			window.gtag = function () { window.dataLayer.push(arguments); };
		}
		window.gtag('consent', 'update', {
			ad_storage: categories.marketing ? 'granted' : 'denied',
			ad_user_data: categories.marketing ? 'granted' : 'denied',
			ad_personalization: categories.marketing ? 'granted' : 'denied',
			analytics_storage: categories.analytics ? 'granted' : 'denied',
			personalization_storage: categories.preferences ? 'granted' : 'denied'
		});
	}

	// ---------- unblock scripts marked inert by the PHP-side blockers ----------

	function unblockScripts(categories) {
		var blocked = document.querySelectorAll('script[type="text/plain"][data-ccm-category]');
		blocked.forEach(function (oldScript) {
			var category = oldScript.getAttribute('data-ccm-category');
			if (!categories[category]) return;

			var newScript = document.createElement('script');
			for (var i = 0; i < oldScript.attributes.length; i++) {
				var attr = oldScript.attributes[i];
				if (attr.name === 'type' || attr.name === 'data-ccm-category') continue;
				if (attr.name === 'data-ccm-src') {
					newScript.setAttribute('src', attr.value);
				} else {
					newScript.setAttribute(attr.name, attr.value);
				}
			}
			if (oldScript.text) newScript.text = oldScript.text;
			oldScript.parentNode.replaceChild(newScript, oldScript);
		});
	}

	// ---------- logging ----------

	function logConsent(consentUuid, categories, method) {
		try {
			fetch(SETTINGS.restUrl, {
				method: 'POST',
				headers: { 'Content-Type': 'application/json' },
				keepalive: true,
				body: JSON.stringify({
					consent_uuid: consentUuid,
					categories: categories,
					consent_method: method,
					policy_version: SETTINGS.policyVersion,
					page_url: window.location.href
				})
			});
		} catch (e) { /* never let logging block the visitor's page */ }
	}

	// ---------- apply + persist ----------

	function applyConsent(categories, method, opts) {
		opts = opts || {};
		var record = readCookie(COOKIE_NAME);
		var id = (record && record.uuid) ? record.uuid : uuid();

		writeCookie(COOKIE_NAME, {
			uuid: id,
			categories: categories,
			policyVersion: SETTINGS.policyVersion,
			ts: Date.now()
		}, 180);

		pushConsentUpdate(categories);
		unblockScripts(categories);

		if (!opts.silent) {
			logConsent(id, categories, method);
		}

		document.dispatchEvent(new CustomEvent('ccmConsentUpdated', { detail: { categories: categories } }));
	}

	// ---------- banner UI ----------

	var root, shadow, panelOpen = false;

	function buildStyles() {
		var s = SETTINGS.style;
		return '' +
			':host{all:initial;}' +
			'.ccm-bar{position:fixed;left:0;right:0;z-index:2147483000;font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;' +
			'background:' + s.bg + ';color:' + s.text + ';box-shadow:0 -2px 16px rgba(0,0,0,.25);}' +
			'.ccm-bar.pos-bottom{bottom:0;}' +
			'.ccm-bar.pos-top{top:0;}' +
			'.ccm-bar.pos-bottom-left{bottom:16px;left:16px;right:auto;max-width:420px;border-radius:12px;}' +
			'.ccm-bar.pos-bottom-right{bottom:16px;right:16px;left:auto;max-width:420px;border-radius:12px;}' +
			'.ccm-inner{padding:18px 20px;display:flex;flex-wrap:wrap;gap:14px;align-items:center;}' +
			'.ccm-msg{flex:1 1 320px;font-size:14px;line-height:1.5;margin:0;}' +
			'.ccm-actions{display:flex;gap:8px;flex-wrap:wrap;}' +
			'.ccm-btn{cursor:pointer;border:1px solid transparent;border-radius:8px;padding:9px 16px;font-size:13px;font-weight:600;font-family:inherit;}' +
			'.ccm-btn:focus-visible{outline:2px solid ' + s.accent + ';outline-offset:2px;}' +
			'.ccm-btn-accept{background:' + s.accent + ';color:#0b0b0b;}' +
			'.ccm-btn-reject{background:transparent;color:' + s.text + ';border-color:' + s.text + '55;}' +
			'.ccm-btn-customize{background:transparent;color:' + s.text + ';text-decoration:underline;border:none;padding:9px 4px;}' +
			'.ccm-panel{padding:4px 20px 18px;border-top:1px solid ' + s.text + '22;}' +
			'.ccm-cat{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;padding:10px 0;border-bottom:1px solid ' + s.text + '15;}' +
			'.ccm-cat-label{font-weight:600;font-size:13px;}' +
			'.ccm-cat-desc{font-size:12px;opacity:.75;margin-top:2px;}' +
			'.ccm-switch{position:relative;width:40px;height:22px;flex:none;}' +
			'.ccm-switch input{opacity:0;width:100%;height:100%;position:absolute;margin:0;cursor:pointer;}' +
			'.ccm-slider{position:absolute;inset:0;background:' + s.text + '33;border-radius:999px;transition:.15s;pointer-events:none;}' +
			'.ccm-slider:before{content:"";position:absolute;width:16px;height:16px;left:3px;top:3px;background:#fff;border-radius:50%;transition:.15s;}' +
			'.ccm-switch input:checked + .ccm-slider{background:' + s.accent + ';}' +
			'.ccm-switch input:checked + .ccm-slider:before{transform:translateX(18px);}' +
			'.ccm-switch input:disabled + .ccm-slider{opacity:.5;}' +
			'.ccm-save-row{margin-top:10px;display:flex;justify-content:flex-end;}' +
			'.ccm-legal-line{font-size:12px;opacity:.75;margin:12px 0 0;}' +
			'.ccm-legal-line a{color:inherit;text-decoration:underline;}' +
			'.ccm-legal-line a:focus-visible{outline:2px solid ' + s.accent + ';outline-offset:2px;}';
	}

	function buildLegalLine(links) {
		if (!links || !links.length) return '';

		var anchors = links.map(function (l) {
			return '<a href="' + l.url + '" target="_blank" rel="noopener noreferrer">' + l.label + '</a>';
		});

		var joined;
		if (anchors.length === 1) {
			joined = anchors[0];
		} else if (anchors.length === 2) {
			joined = anchors[0] + ' and ' + anchors[1];
		} else {
			joined = anchors.slice(0, -1).join(', ') + ', and ' + anchors[anchors.length - 1];
		}

		return '<p class="ccm-legal-line">Read our ' + joined + '.</p>';
	}

	function categoryDescription(key) {
		var map = {
			necessary: 'Required for the site to function. Cannot be turned off.',
			preferences: 'Remembers choices like language or region.',
			analytics: 'Helps us understand how visitors use the site.',
			marketing: 'Used to show relevant ads and measure their performance.'
		};
		return map[key] || '';
	}

	function currentCategoriesFromCookie() {
		var record = readCookie(COOKIE_NAME);
		var cats = {};
		CATEGORY_KEYS.forEach(function (k) {
			cats[k] = record && record.categories ? !!record.categories[k] : (k === 'necessary');
		});
		return cats;
	}

	function render(showPanel) {
		if (!root) {
			root = document.createElement('div');
			root.id = 'ccm-consent-root';
			document.body.appendChild(root);
			shadow = root.attachShadow({ mode: 'open' });
		}
		panelOpen = !!showPanel;

		var t = SETTINGS.texts;
		var cats = currentCategoriesFromCookie();
		var posClass = 'pos-' + (SETTINGS.style.position || 'bottom');

		var legalLinks = Array.isArray(SETTINGS.legalLinks) ? SETTINGS.legalLinks : [];
		var legalLine = buildLegalLine(legalLinks);

		var categoryRows = CATEGORY_KEYS.filter(function (k) { return k !== 'necessary'; })
			.filter(function (k) { return SETTINGS.categories[k] && SETTINGS.categories[k].enabled !== false; })
			.map(function (k) {
				var label = SETTINGS.categories[k].label || k;
				return '' +
					'<div class="ccm-cat">' +
					'<div><div class="ccm-cat-label">' + label + '</div>' +
					'<div class="ccm-cat-desc">' + categoryDescription(k) + '</div></div>' +
					'<label class="ccm-switch"><input type="checkbox" data-cat="' + k + '" ' + (cats[k] ? 'checked' : '') + '/>' +
					'<span class="ccm-slider"></span></label>' +
					'</div>';
			}).join('');

		shadow.innerHTML = '' +
			'<style>' + buildStyles() + '</style>' +
			'<div class="ccm-bar ' + posClass + '" role="dialog" aria-live="polite" aria-label="Cookie consent">' +
			'<div class="ccm-inner">' +
			'<p class="ccm-msg">' + t.banner + '</p>' +
			'<div class="ccm-actions">' +
			'<button class="ccm-btn ccm-btn-customize" id="ccm-toggle-panel" aria-expanded="' + panelOpen + '">' + t.customize + '</button>' +
			'<button class="ccm-btn ccm-btn-reject" id="ccm-reject">' + t.reject + '</button>' +
			'<button class="ccm-btn ccm-btn-accept" id="ccm-accept">' + t.accept + '</button>' +
			'</div>' +
			'</div>' +
			(panelOpen ? (
				'<div class="ccm-panel">' +
				'<div class="ccm-cat"><div><div class="ccm-cat-label">' + (SETTINGS.categories.necessary.label || 'Necessary') + '</div>' +
				'<div class="ccm-cat-desc">' + categoryDescription('necessary') + '</div></div>' +
				'<label class="ccm-switch"><input type="checkbox" checked disabled/><span class="ccm-slider"></span></label></div>' +
				categoryRows +
				legalLine +
				'<div class="ccm-save-row"><button class="ccm-btn ccm-btn-accept" id="ccm-save">' + t.save + '</button></div>' +
				'</div>'
			) : '') +
			'</div>';

		shadow.getElementById('ccm-toggle-panel').addEventListener('click', function () { render(!panelOpen); });
		shadow.getElementById('ccm-accept').addEventListener('click', function () {
			var all = {}; CATEGORY_KEYS.forEach(function (k) { all[k] = true; });
			applyConsent(all, 'accept_all');
			hide();
		});
		shadow.getElementById('ccm-reject').addEventListener('click', function () {
			var only = {}; CATEGORY_KEYS.forEach(function (k) { only[k] = (k === 'necessary'); });
			applyConsent(only, 'reject_all');
			hide();
		});
		if (panelOpen) {
			shadow.getElementById('ccm-save').addEventListener('click', function () {
				var chosen = { necessary: true };
				shadow.querySelectorAll('input[data-cat]').forEach(function (input) {
					chosen[input.getAttribute('data-cat')] = input.checked;
				});
				applyConsent(chosen, 'custom');
				hide();
			});
		}

		var focusTarget = shadow.querySelector('.ccm-btn-customize');
		if (focusTarget) focusTarget.focus();
	}

	function hide() {
		if (root) root.remove();
		root = null;
	}

	// ---------- public API for theme/developer use ----------

	window.ccmConsent = {
		getConsent: function () {
			var r = readCookie(COOKIE_NAME);
			return r ? r.categories : null;
		},
		hasConsent: function (category) {
			var r = readCookie(COOKIE_NAME);
			return !!(r && r.categories && r.categories[category]);
		},
		// Wire this to a "Manage Cookies" footer link:
		// <a href="#" onclick="ccmConsent.openPreferences();return false;">Manage Cookies</a>
		openPreferences: function () {
			render(true);
		}
	};

	// ---------- boot ----------

	document.addEventListener('DOMContentLoaded', function () {
		var record = readCookie(COOKIE_NAME);
		if (record && record.policyVersion === SETTINGS.policyVersion) {
			// Returning visitor, same policy version: re-apply silently,
			// no re-prompt, no duplicate log entry.
			applyConsent(record.categories, 'restored', { silent: true });
		} else {
			render(false);
		}
	});
})();
