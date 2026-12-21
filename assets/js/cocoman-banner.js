/**
 * Cookie Consent Manager — banner UI.
 *
 * Vanilla JS, rendered in a Shadow DOM so theme CSS can't touch it.
 * Layout responds to the width of the page via a container query, which
 * also lets the admin live preview show the true mobile layout inside a
 * narrow frame. Consent state lives in the head engine (window.__cocoman);
 * this file only draws and wires the UI.
 */
(function () {
	'use strict';

	var KEYS = ['necessary', 'preferences', 'analytics', 'marketing'];

	var ICON_COOKIE = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' +
		'<path d="M12 2a10 10 0 1 0 10 10 4 4 0 0 1-5-5 4 4 0 0 1-5-5"/><path d="M8.5 8.5v.01M16 15.5v.01M12 12v.01M11 17v.01M7 14v.01"/></svg>';
	var ICON_CLOSE = '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6L6 18"/></svg>';

	// ------------------------------------------------------------- helpers

	function esc(s) {
		return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
		});
	}

	function hex(c, fallback) {
		c = String(c || '').trim();
		if (/^#[0-9a-f]{3}$/i.test(c)) c = '#' + c[1] + c[1] + c[2] + c[2] + c[3] + c[3];
		return /^#[0-9a-f]{6}$/i.test(c) ? c.toLowerCase() : fallback;
	}

	function rgba(h, a) {
		var n = parseInt(h.slice(1), 16);
		return 'rgba(' + ((n >> 16) & 255) + ',' + ((n >> 8) & 255) + ',' + (n & 255) + ',' + a + ')';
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

	// Only used for the admin preview, where the banner text hasn't been
	// through WordPress's kses filter yet.
	function cleanHtml(html) {
		var tpl = document.createElement('template');
		tpl.innerHTML = String(html || '');
		var bad = tpl.content.querySelectorAll('script,style,iframe,frame,object,embed,link,meta,base,form,input,button,textarea,select,svg,math,template');
		for (var i = 0; i < bad.length; i++) bad[i].parentNode.removeChild(bad[i]);
		var all = tpl.content.querySelectorAll('*');
		for (var j = 0; j < all.length; j++) {
			for (var k = all[j].attributes.length - 1; k >= 0; k--) {
				var a = all[j].attributes[k];
				// Whitespace/control characters inside the scheme are ignored by browsers ("java\tscript:").
				if (/^on/i.test(a.name) || (/^(href|src|xlink:href|action|formaction)$/i.test(a.name) && /^(javascript|vbscript|data):/i.test(a.value.replace(/[\u0000-\u0020\u007f-\u009f]/g, '')))) {
					all[j].removeAttribute(a.name);
				}
			}
		}
		return tpl.innerHTML;
	}

	// ---------------------------------------------------------------- styles

	function buildCss(style) {
		var bg = hex(style.bg, '#111111');
		var fg = hex(style.text, '#f5f5f5');
		var ac = hex(style.accent, '#12cb96');
		var onAc = readableOn(ac);

		return '' +
			':host{all:initial;display:block;container-type:inline-size;container-name:cocoman}' +
			'*,*::before,*::after{box-sizing:border-box}' +
			'.bar{position:fixed;z-index:2147483000;left:0;right:0;display:flex;flex-direction:column;max-height:90%;' +
				'background:' + bg + ';color:' + fg + ';font:14px/1.55 system-ui,-apple-system,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;' +
				'-webkit-font-smoothing:antialiased;text-align:left;box-shadow:0 -6px 28px rgba(0,0,0,.18);animation:cocoman-in .25s ease-out}' +
			'.pos-bottom .bar{bottom:0}' +
			'.pos-top .bar{top:0;box-shadow:0 6px 28px rgba(0,0,0,.18)}' +
			'.is-card .bar{bottom:20px;width:440px;max-width:calc(100% - 40px);border-radius:16px;box-shadow:0 14px 44px rgba(0,0,0,.3)}' +
			'.pos-bottom-left .bar{left:20px;right:auto}' +
			'.pos-bottom-right .bar{right:20px;left:auto}' +
			'.scroll{overflow-y:auto;overscroll-behavior:contain;padding:20px 28px}' +
			// Full width by default (message left, buttons right, edge to
			// edge); "contained" keeps a centred column on wide screens.
			'.inner{max-width:none;margin:0}' +
			'.width-contained .inner{max-width:1180px;margin:0 auto}' +
			'.is-card .scroll{padding:22px}' +
			'.row{display:flex;align-items:center;gap:16px 32px}' +
			'.is-card .row{flex-direction:column;align-items:stretch}' +
			'.text{flex:1 1 auto;min-width:0}' +
			'.msg{margin:0}' +
			'.msg a,.legal a{color:inherit;text-decoration:underline;text-underline-offset:2px}' +
			'.legal{margin:8px 0 0;font-size:12.5px;opacity:.8}' +
			'.actions,.foot{display:flex;gap:10px;flex-wrap:wrap;justify-content:flex-end}' +
			'.actions{flex:0 0 auto}' +
			// Card: Accept and Reject side by side at equal width, Customize below.
			'.is-card .actions{display:grid;grid-template-columns:1fr 1fr}' +
			'.is-card .btn-accept{grid-column:2;grid-row:1}.is-card .btn-reject{grid-column:1;grid-row:1}' +
			'.is-card .btn-customize{grid-column:1 / -1;grid-row:2}' +
			'.is-card .btn{white-space:normal}' +
			'.foot{margin-top:18px}' +
			'.btn{appearance:none;-webkit-appearance:none;margin:0;font:inherit;font-size:14px;font-weight:600;line-height:1.2;min-height:44px;padding:11px 20px;' +
				'border-radius:10px;border:2px solid transparent;cursor:pointer;white-space:nowrap;text-align:center;transition:filter .15s,background-color .15s}' +
			'.btn:hover{filter:brightness(1.08)}' +
			'.btn-solid{background:' + ac + ';color:' + onAc + '}' +
			'.btn-ghost{background:transparent;color:' + fg + ';border-color:' + rgba(fg, 0.35) + '}' +
			'.btn-ghost:hover{background:' + rgba(fg, 0.08) + ';filter:none}' +
			'.btn:focus-visible,.close:focus-visible,.fab:focus-visible,.msg a:focus-visible,.legal a:focus-visible,.switch input:focus-visible+.track{outline:2px solid ' + ac + ';outline-offset:3px}' +
			'.head{display:flex;align-items:center;justify-content:space-between;gap:12px;margin:0 0 10px}' +
			'.title{margin:0;font-size:17px;font-weight:700;line-height:1.3;color:inherit}' +
			'.close{appearance:none;-webkit-appearance:none;flex:none;margin:-8px -10px -8px 0;padding:0;width:44px;height:44px;border:0;border-radius:10px;background:transparent;color:inherit;display:grid;place-items:center;cursor:pointer}' +
			'.close:hover{background:' + rgba(fg, 0.1) + '}' +
			'.cats{margin-top:16px;border-top:1px solid ' + rgba(fg, 0.15) + '}' +
			'.cat{display:flex;align-items:center;justify-content:space-between;gap:20px;padding:14px 0;border-bottom:1px solid ' + rgba(fg, 0.15) + '}' +
			'.cat-label{display:block;font-weight:600;cursor:pointer}' +
			'.cat-desc{margin:2px 0 0;font-size:13px;opacity:.75}' +
			'.always{flex:none;font-size:12px;font-weight:600;opacity:.75;white-space:nowrap}' +
			'.switch{position:relative;flex:none;width:48px;height:28px}' +
			'.switch input{position:absolute;inset:0;width:100%;height:100%;margin:0;opacity:0;cursor:pointer;z-index:1}' +
			'.track{position:absolute;inset:0;border-radius:999px;background:' + rgba(fg, 0.25) + ';transition:background-color .15s}' +
			'.track::before{content:"";position:absolute;top:4px;left:4px;width:20px;height:20px;border-radius:50%;background:#fff;box-shadow:0 1px 3px rgba(0,0,0,.3);transition:transform .15s}' +
			'.switch input:checked+.track{background:' + ac + '}' +
			'.switch input:checked+.track::before{transform:translateX(20px)}' +
			'.fab{position:fixed;z-index:2147482999;bottom:20px;left:20px;width:50px;height:50px;padding:0;border:0;border-radius:50%;' +
				'background:' + bg + ';color:' + ac + ';display:grid;place-items:center;cursor:pointer;box-shadow:0 6px 22px rgba(0,0,0,.28);transition:transform .15s;animation:cocoman-pop .2s ease-out}' +
			'.fab:hover{transform:scale(1.06)}' +
			'.fab.right{left:auto;right:20px}' +
			'.fab svg{width:24px;height:24px}' +
			'.sr{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap}' +
			'@keyframes cocoman-in{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:none}}' +
			'@keyframes cocoman-pop{from{opacity:0;transform:scale(.8)}to{opacity:1;transform:none}}' +
			'@container cocoman (max-width: 720px){' +
				'.scroll,.is-card .scroll{padding:18px 16px}' +
				'.row{flex-direction:column;align-items:stretch}' +
				'.actions,.foot{flex-direction:column;align-items:stretch}' +
				'.is-card .actions{display:flex}' +
				'.btn{width:100%;white-space:normal}' +
				'.btn-accept{order:1}.btn-reject{order:2}.btn-customize{order:3}' +
				'.foot .btn-save{order:1}.foot .btn-accept{order:2}.foot .btn-reject{order:3}' +
				'.is-card .bar{left:10px;right:10px;bottom:10px;width:auto;max-width:none}' +
				'.fab{bottom:14px;left:14px;width:46px;height:46px}.fab.right{left:auto;right:14px}' +
			'}' +
			'@media (prefers-reduced-motion: reduce){.bar,.fab{animation:none}.btn,.track,.track::before,.fab{transition:none}}';
	}

	// ------------------------------------------------------------- markup

	function legalLine(S) {
		var links = Array.isArray(S.legalLinks) ? S.legalLinks : [];
		if (!links.length) return '';
		var t = S.texts || {};
		var anchors = links.map(function (l) {
			return '<a href="' + esc(l.url) + '" target="_blank" rel="noopener noreferrer">' + esc(l.label) + '</a>';
		});
		var joined;
		if (anchors.length === 1) joined = anchors[0];
		else joined = anchors.slice(0, -1).join(', ') + ' ' + esc(t.and || 'and') + ' ' + anchors[anchors.length - 1];
		return '<p class="legal">' + esc(t.readOur || 'Read our') + ' ' + joined + '.</p>';
	}

	function categoryRows(S, chosen) {
		var t = S.texts || {};
		return KEYS.filter(function (k) {
			return k === 'necessary' || (S.categories[k] && S.categories[k].enabled);
		}).map(function (k) {
			var c = S.categories[k] || {};
			var label = esc(c.label || k);
			var desc = c.description ? '<p class="cat-desc" id="cocoman-desc-' + k + '">' + esc(c.description) + '</p>' : '';
			var control = k === 'necessary'
				? '<span class="always">' + esc(t.alwaysOn || 'Always on') + '</span>'
				: '<span class="switch"><input type="checkbox" role="switch" id="cocoman-cat-' + k + '" data-cat="' + k + '"' +
					(c.description ? ' aria-describedby="cocoman-desc-' + k + '"' : '') + (chosen && chosen[k] ? ' checked' : '') + '>' +
					'<span class="track" aria-hidden="true"></span></span>';
			var labelTag = k === 'necessary' ? '<span class="cat-label">' + label + '</span>' : '<label class="cat-label" for="cocoman-cat-' + k + '">' + label + '</label>';
			return '<div class="cat"><div class="text">' + labelTag + desc + '</div>' + control + '</div>';
		}).join('');
	}

	// ----------------------------------------------------------------- UI

	/**
	 * @param {HTMLElement} host
	 * @param {Object} S        settings (same shape as window.cocomanSettings)
	 * @param {Object} opts     { handlers, preview, closable(), chosen() }
	 */
	function UI(host, S, opts) {
		this.host = host;
		this.S = S;
		this.opts = opts || {};
		this.mode = 'none';
		this.root = host.attachShadow({ mode: 'open' });
		var self = this;

		this.root.addEventListener('click', function (e) {
			var btn = e.target.closest ? e.target.closest('[data-action]') : null;
			if (!btn) return;
			self.action(btn.getAttribute('data-action'));
		});
		this.root.addEventListener('keydown', function (e) {
			if ((e.key === 'Escape' || e.key === 'Esc') && self.mode === 'prefs' && self.isClosable()) {
				e.stopPropagation();
				self.action('close');
			}
		});
	}

	UI.prototype.isClosable = function () {
		return this.opts.closable ? !!this.opts.closable() : true;
	};

	UI.prototype.chosen = function () {
		var c = this.opts.chosen ? this.opts.chosen() : null;
		var out = {};
		KEYS.forEach(function (k) { out[k] = k === 'necessary' ? true : !!(c && c[k]); });
		return out;
	};

	UI.prototype.readToggles = function () {
		var out = { necessary: true };
		var inputs = this.root.querySelectorAll('input[data-cat]');
		for (var i = 0; i < inputs.length; i++) out[inputs[i].getAttribute('data-cat')] = inputs[i].checked;
		return out;
	};

	UI.prototype.action = function (name) {
		var h = this.opts.handlers || {};
		var payload = name === 'save' ? this.readToggles() : null;
		if (typeof h[name] === 'function') h[name](payload);
	};

	UI.prototype.render = function (mode, opts) {
		opts = opts || {};
		var S = this.S;
		var t = S.texts || {};
		var st = S.style || {};
		var hadFocus = this.root.activeElement != null;
		this.mode = mode;

		var position = ['bottom', 'top', 'bottom-left', 'bottom-right'].indexOf(st.position) >= 0 ? st.position : 'bottom';
		var isCard = position === 'bottom-left' || position === 'bottom-right';
		var bannerHtml = this.opts.preview ? cleanHtml(t.banner) : String(t.banner || '');
		var html = '<style>' + buildCss(st) + '</style>';

		if (mode === 'banner' || mode === 'prefs') {
			var prefs = mode === 'prefs';
			var body;
			if (prefs) {
				body = '' +
					'<div class="head"><h2 class="title" id="cocoman-title">' + esc(t.preferencesTitle || 'Cookie preferences') + '</h2>' +
					(this.isClosable() ? '<button type="button" class="close" data-action="close" aria-label="' + esc(t.close || 'Close') + '">' + ICON_CLOSE + '</button>' : '') +
					'</div>' +
					'<div class="msg">' + bannerHtml + '</div>' + legalLine(S) +
					'<div class="cats">' + categoryRows(S, this.chosen()) + '</div>' +
					'<div class="foot">' +
						'<button type="button" class="btn btn-ghost btn-reject" data-action="reject">' + esc(t.reject) + '</button>' +
						'<button type="button" class="btn btn-ghost btn-accept" data-action="accept">' + esc(t.accept) + '</button>' +
						'<button type="button" class="btn btn-solid btn-save" data-action="save">' + esc(t.save) + '</button>' +
					'</div>';
			} else {
				// Accept and Reject get identical styling: refusing must be
				// as easy and as prominent as accepting.
				body = '' +
					'<div class="row"><div class="text"><div class="msg">' + bannerHtml + '</div>' + legalLine(S) + '</div>' +
					'<div class="actions">' +
						'<button type="button" class="btn btn-ghost btn-customize" data-action="customize" aria-haspopup="dialog">' + esc(t.customize) + '</button>' +
						'<button type="button" class="btn btn-solid btn-reject" data-action="reject">' + esc(t.reject) + '</button>' +
						'<button type="button" class="btn btn-solid btn-accept" data-action="accept">' + esc(t.accept) + '</button>' +
					'</div></div>';
			}

			var role = prefs ? 'role="dialog" aria-modal="false" aria-labelledby="cocoman-title"' : 'role="region" aria-label="' + esc(t.dialogLabel || 'Cookie consent') + '"';
			var widthClass = st.contentWidth === 'contained' ? ' width-contained' : ' width-full';
			html += '<div class="wrap pos-' + position + (isCard ? ' is-card' : '') + widthClass + '">' +
				'<div class="bar" ' + role + '><div class="scroll"><div class="inner">' + body + '</div></div></div></div>';
		}

		if (mode === 'float' && st.floatingButton) {
			html += '<button type="button" class="fab' + (st.floatingPosition === 'right' ? ' right' : '') + '" data-action="open" aria-label="' + esc(t.manage || 'Cookie settings') + '" title="' + esc(t.manage || 'Cookie settings') + '">' + ICON_COOKIE + '</button>';
		}

		this.root.innerHTML = html;

		// Move focus only in response to the visitor's own action — the
		// first-visit banner never steals focus from the page.
		if (opts.focus && mode === 'prefs') {
			var first = this.root.querySelector('.close, input[data-cat], .btn');
			if (first) first.focus({ preventScroll: true });
		} else if (opts.returnFocus && hadFocus) {
			var fab = this.root.querySelector('.fab');
			if (fab) fab.focus({ preventScroll: true });
		}
	};

	// ------------------------------------------------------ admin preview

	/**
	 * Renders a non-functional copy of the banner into `host` (the admin
	 * live preview). Buttons switch between modes so the admin can click
	 * through every state.
	 */
	function preview(host, S, mode, onMode) {
		var ui = host.__cocomanUI;
		if (!ui) {
			var go = function (m) {
				ui.render(m);
				if (typeof host.__cocomanOnMode === 'function') host.__cocomanOnMode(m);
			};
			ui = new UI(host, S, {
				preview: true,
				closable: function () { return true; },
				chosen: function () { return { analytics: true }; },
				handlers: {
					accept: function () { go('float'); },
					reject: function () { go('float'); },
					save: function () { go('float'); },
					customize: function () { go('prefs'); },
					open: function () { go('prefs'); },
					close: function () { go('banner'); }
				}
			});
			host.__cocomanUI = ui;
		}
		host.__cocomanOnMode = onMode;
		ui.S = S;
		ui.render(mode);
		return ui;
	}

	window.CocomanBanner = { preview: preview };

	// --------------------------------------------------------- live site

	var core = window.__cocoman;
	if (!core) return; // Admin preview, or the engine didn't load.

	var S = core.settings;
	var ui = null;

	function idleMode() {
		return S.style && S.style.floatingButton ? 'float' : 'none';
	}

	function ensureUI() {
		if (ui) return ui;
		var host = document.createElement('div');
		host.id = 'cocoman-consent-root';
		document.body.appendChild(host);
		ui = new UI(host, S, {
			closable: function () { return !!core.get(); },
			chosen: function () { return core.get() || core.storedChoice(); },
			handlers: {
				accept: function () {
					var all = {};
					core.keys.forEach(function (k) { all[k] = core.visible(k); });
					finish(core.save(all, 'accept_all'));
				},
				reject: function () { finish(core.save({ necessary: true }, 'reject_all')); },
				save: function (chosen) { finish(core.save(chosen, 'custom')); },
				customize: function () { ui.render('prefs', { focus: true }); },
				open: function () { ui.render('prefs', { focus: true }); },
				close: function () { ui.render(core.get() ? idleMode() : 'banner', { returnFocus: true }); }
			}
		});
		return ui;
	}

	function finish(result) {
		if (result === 'reload') {
			ui.render('none');
			return;
		}
		ui.render(idleMode(), { returnFocus: true });
	}

	window.CocomanBanner.open = function () { ensureUI().render('prefs', { focus: true }); };
	window.CocomanBanner.close = function () { if (ui) ui.render(core.get() ? idleMode() : 'banner'); };
	window.CocomanBanner.refresh = function () {
		if (ui && ui.mode !== 'prefs') ui.render(core.get() ? idleMode() : 'banner');
	};

	// Any "Cookie settings" link: the shortcode, a menu item pointing to
	// #cocoman-preferences, or an element with data-cocoman-open.
	document.addEventListener('click', function (e) {
		// The ccm names are from 1.0.x and still work.
		var el = e.target && e.target.closest ? e.target.closest('[data-cocoman-open],.cocoman-manage-link,a[href$="#cocoman-preferences"],[data-ccm-open],.ccm-manage-link,a[href$="#ccm-preferences"]') : null;
		if (!el) return;
		e.preventDefault();
		window.CocomanBanner.open();
	});

	function boot() {
		ensureUI();
		if (core.takeOpenRequest() || location.hash === '#cocoman-preferences' || location.hash === '#ccm-preferences') {
			ui.render('prefs', { focus: true });
		} else {
			ui.render(core.get() ? idleMode() : 'banner');
		}
	}

	if (document.body) boot();
	else document.addEventListener('DOMContentLoaded', boot);
})();
