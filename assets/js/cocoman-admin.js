/* Cookie Consent Manager — admin UI */
(function ($) {
	'use strict';

	var A = window.cocomanAdmin || {};
	var STR = A.strings || {};
	var OPT = 'cocoman_settings';

	// ---------------------------------------------------------- copy buttons

	$(document).on('click', '.cocoman-copy-btn', function () {
		var btn = this;
		var text = btn.getAttribute('data-copy') || '';
		function done() {
			btn.classList.add('is-copied');
			var original = btn.getAttribute('aria-label');
			if (!btn.classList.contains('cocoman-copy-icon')) {
				btn.__label = btn.__label || btn.textContent;
				btn.textContent = STR.copied || 'Copied';
			}
			setTimeout(function () {
				btn.classList.remove('is-copied');
				if (btn.__label) btn.textContent = btn.__label;
				if (original) btn.setAttribute('aria-label', original);
			}, 1400);
		}
		if (navigator.clipboard && window.isSecureContext) {
			navigator.clipboard.writeText(text).then(done, fallback);
		} else {
			fallback();
		}
		function fallback() {
			var tmp = document.createElement('textarea');
			tmp.value = text;
			tmp.setAttribute('readonly', '');
			tmp.style.position = 'fixed';
			tmp.style.opacity = '0';
			document.body.appendChild(tmp);
			tmp.select();
			try { document.execCommand('copy'); } catch (e) { /* no-op */ }
			document.body.removeChild(tmp);
			done();
		}
	});

	var form = document.getElementById('cocoman-settings-form');
	if (!form) return; // Log page: only copy buttons needed.

	// ------------------------------------------------------------------ tabs

	var tabs = Array.prototype.slice.call(form.querySelectorAll('.cocoman-tab'));
	var referer = form.querySelector('input[name="_wp_http_referer"]');

	function activate(name, focus) {
		tabs.forEach(function (t) {
			var on = t.getAttribute('data-tab') === name;
			t.classList.toggle('is-active', on);
			t.setAttribute('aria-selected', on ? 'true' : 'false');
			t.setAttribute('tabindex', on ? '0' : '-1');
			if (on && focus) t.focus();
		});
		form.querySelectorAll('.cocoman-panel').forEach(function (p) {
			p.hidden = p.getAttribute('data-panel') !== name;
		});
		// Come back to the same tab after saving.
		try {
			var url = new URL(window.location.href);
			url.searchParams.set('cocoman_tab', name);
			url.searchParams.delete('settings-updated');
			url.searchParams.delete('cocoman_notice');
			window.history.replaceState(null, '', url.toString());
			if (referer) {
				var ref = new URL(referer.value, window.location.origin);
				ref.searchParams.set('cocoman_tab', name);
				ref.searchParams.delete('settings-updated');
				ref.searchParams.delete('cocoman_notice');
				referer.value = ref.pathname + ref.search;
			}
		} catch (e) { /* old browsers: tab just won't persist */ }
		if (name === 'appearance') renderPreview();
	}

	tabs.forEach(function (tab, i) {
		tab.addEventListener('click', function () { activate(tab.getAttribute('data-tab')); });
		tab.addEventListener('keydown', function (e) {
			var dir = e.key === 'ArrowRight' ? 1 : e.key === 'ArrowLeft' ? -1 : 0;
			if (e.key === 'Home') dir = -i;
			if (e.key === 'End') dir = tabs.length - 1 - i;
			if (!dir) return;
			e.preventDefault();
			var next = tabs[(i + dir + tabs.length) % tabs.length];
			activate(next.getAttribute('data-tab'), true);
		});
	});

	// ------------------------------------------------------ unsaved changes

	// Dirty = the form differs from how it loaded. Comparing snapshots
	// (rather than listening for any change event) means widgets that fire
	// change events while initialising — like the colour picker — and
	// edits that are undone don't count as unsaved changes.
	var status = form.querySelector('.cocoman-savebar-status');
	var snapshot = null;
	var dirty = false;
	var submitting = false;
	var savedMessage = A.justSaved ? (STR.saved || 'All changes saved') : '';

	function serialize() {
		return $(form).find(':input').not('[name="_wp_http_referer"]').serialize() +
			'|' + $(form).find('.cocoman-repeater-row').length;
	}

	function refreshDirty() {
		if (snapshot === null) return;
		dirty = serialize() !== snapshot;
		if (!status) return;
		status.textContent = dirty ? (STR.unsaved || 'You have unsaved changes') : savedMessage;
		status.classList.toggle('is-dirty', dirty);
	}

	function markDirty() { refreshDirty(); }

	form.addEventListener('input', refreshDirty);
	form.addEventListener('change', refreshDirty);
	form.addEventListener('submit', function () { submitting = true; });
	window.addEventListener('beforeunload', function (e) {
		if (dirty && !submitting) {
			e.preventDefault();
			e.returnValue = '';
		}
	});
	if (status) status.textContent = savedMessage;

	// ------------------------------------------------------------ repeaters

	function syncEmpty(rep) {
		rep.classList.toggle('is-empty', !rep.querySelector('.cocoman-repeater-rows .cocoman-repeater-row'));
	}

	function addRow(rep, value, category) {
		var tpl = rep.querySelector('template');
		var frag = tpl.content.cloneNode(true);
		var row = frag.querySelector('.cocoman-repeater-row');
		var input = row.querySelector('input');
		var select = row.querySelector('select');
		input.value = value || '';
		if (category && select) select.value = category;
		rep.querySelector('.cocoman-repeater-rows').appendChild(frag);
		syncEmpty(rep);
		return input;
	}

	form.querySelectorAll('.cocoman-repeater').forEach(function (rep) {
		syncEmpty(rep);

		rep.addEventListener('click', function (e) {
			var remove = e.target.closest('[data-remove]');
			if (remove) {
				var row = remove.closest('.cocoman-repeater-row');
				var nextFocus = row.nextElementSibling || row.previousElementSibling;
				row.parentNode.removeChild(row);
				syncEmpty(rep);
				markDirty();
				var target = nextFocus ? nextFocus.querySelector('input') : rep.querySelector('[data-add]');
				if (target) target.focus();
				return;
			}
			if (e.target.closest('[data-add]')) {
				addRow(rep).focus();
				markDirty();
				return;
			}
			if (e.target.closest('[data-defaults]')) {
				var key = rep.getAttribute('data-repeater');
				var defaults = (A.defaults && A.defaults[key]) || [];
				if (!window.confirm(STR.confirmDefaults || 'Replace this list with the built-in defaults?')) return;
				rep.querySelector('.cocoman-repeater-rows').innerHTML = '';
				defaults.forEach(function (d) { addRow(rep, d.pattern, d.category); });
				syncEmpty(rep);
				markDirty();
			}
		});
	});

	var cleanupDefaults = form.querySelector('[data-cleanup-defaults]');
	if (cleanupDefaults) {
		cleanupDefaults.addEventListener('click', function () {
			if (!window.confirm(STR.confirmDefaults || 'Replace this list with the built-in defaults?')) return;
			var defs = (A.defaults && A.defaults.cookie_cleanup) || {};
			form.querySelectorAll('textarea[data-cleanup]').forEach(function (ta) {
				ta.value = (defs[ta.getAttribute('data-cleanup')] || []).join('\n');
			});
			markDirty();
		});
	}

	// ------------------------------------------------------------- confirms

	$(document).on('click', '[data-confirm="reprompt"]', function (e) {
		if (!window.confirm(STR.confirmReprompt || 'Are you sure?')) e.preventDefault();
	});

	// --------------------------------------------------------- live preview

	var host = document.getElementById('cocoman-preview-host');
	var screen = form.querySelector('.cocoman-preview-screen');
	var stage = form.querySelector('.cocoman-preview-stage');
	var previewMode = 'banner';

	// Scale the real-size frame (1100px desktop / 390px phone) to the
	// space available, and size the stage to match.
	function fitPreview() {
		if (!stage || !screen || stage.offsetParent === null) return;
		var pad = 16;
		var avail = stage.clientWidth - pad * 2;
		var w = screen.offsetWidth;
		var h = screen.offsetHeight;
		var maxH = screen.getAttribute('data-device') === 'mobile' ? 620 : 99999;
		var scale = Math.min(1, avail / w, maxH / h);
		screen.style.setProperty('--cocoman-scale', scale.toFixed(4));
		screen.style.marginLeft = Math.max(0, (avail - w * scale) / 2) + 'px';
		stage.style.height = Math.ceil(h * scale + pad * 2) + 'px';
	}
	if (stage && window.ResizeObserver) new ResizeObserver(fitPreview).observe(stage);
	window.addEventListener('resize', fitPreview);

	function field(name) {
		return form.elements[OPT + name];
	}

	function val(name, fallback) {
		var el = field(name);
		if (!el) return fallback;
		if (el instanceof RadioNodeList) return el.value || fallback;
		return el.value !== undefined && el.value !== '' ? el.value : fallback;
	}

	function checked(name) {
		var el = field(name);
		return !!(el && el.checked);
	}

	function buildConfig() {
		var base = JSON.parse(JSON.stringify(A.previewConfig || {}));
		base.texts = base.texts || {};
		base.style = base.style || {};
		base.categories = base.categories || {};

		base.texts.banner = val('[banner_text]', base.texts.banner);
		base.texts.accept = val('[accept_label]', base.texts.accept);
		base.texts.reject = val('[reject_label]', base.texts.reject);
		base.texts.customize = val('[customize_label]', base.texts.customize);
		base.texts.save = val('[save_label]', base.texts.save);

		['necessary', 'preferences', 'analytics', 'marketing'].forEach(function (k) {
			var c = base.categories[k] || {};
			c.label = val('[categories][' + k + '][label]', c.label);
			c.description = val('[categories][' + k + '][description]', c.description);
			c.enabled = k === 'necessary' ? true : checked('[categories][' + k + '][enabled]');
			base.categories[k] = c;
		});

		base.style.position = val('[position]', base.style.position);
		base.style.contentWidth = val('[content_width]', 'full');
		base.style.bg = val('[bg_color]', base.style.bg);
		base.style.text = val('[text_color]', base.style.text);
		base.style.accent = val('[accent_color]', base.style.accent);
		base.style.floatingButton = checked('[floating_button]');
		base.style.floatingPosition = val('[floating_position]', 'left');
		return base;
	}

	function syncModeButtons(mode) {
		previewMode = mode;
		form.querySelectorAll('[data-preview-mode]').forEach(function (b) {
			var on = b.getAttribute('data-preview-mode') === mode;
			b.classList.toggle('is-active', on);
			b.setAttribute('aria-pressed', on ? 'true' : 'false');
		});
	}

	var queued = false;
	function renderPreview() {
		if (!host || !window.CocomanBanner || !window.CocomanBanner.preview) return;
		if (queued) return;
		queued = true;
		window.requestAnimationFrame(function () {
			queued = false;
			var cfg = buildConfig();
			// Show the button in "Button" state even while it's switched
			// off, so the admin can still see how it would look.
			if (previewMode === 'float') cfg.style.floatingButton = true;
			window.CocomanBanner.preview(host, cfg, previewMode, syncModeButtons);
			fitPreview();
		});
	}

	if (host) {
		form.addEventListener('input', function (e) {
			if (e.target.closest('[data-preview], .cocoman-categories, .cocoman-panel[data-panel="appearance"]')) renderPreview();
		});
		form.addEventListener('change', renderPreview);

		form.querySelectorAll('[data-preview-mode]').forEach(function (b) {
			b.addEventListener('click', function () {
				syncModeButtons(b.getAttribute('data-preview-mode'));
				renderPreview();
			});
		});
		form.querySelectorAll('[data-preview-device]').forEach(function (b) {
			b.addEventListener('click', function () {
				var device = b.getAttribute('data-preview-device');
				screen.setAttribute('data-device', device);
				form.querySelectorAll('[data-preview-device]').forEach(function (o) {
					var on = o === b;
					o.classList.toggle('is-active', on);
					o.setAttribute('aria-pressed', on ? 'true' : 'false');
				});
				renderPreview();
			});
		});
	}

	// --------------------------------------------------------- colour pickers

	if ($.fn.wpColorPicker) {
		$('.cocoman-color-field').wpColorPicker({
			// Iris updates the input after this callback, so read it next tick.
			change: function () { setTimeout(function () { markDirty(); renderPreview(); }, 0); },
			clear: function () { setTimeout(function () { markDirty(); renderPreview(); }, 0); }
		});
	}

	// Initial tab (from the URL) + preview, then take the clean snapshot
	// once every widget has finished initialising.
	var initial = tabs.filter(function (t) { return t.classList.contains('is-active'); })[0];
	activate(initial ? initial.getAttribute('data-tab') : 'general');
	setTimeout(function () { snapshot = serialize(); refreshDirty(); }, 0);
})(jQuery);
