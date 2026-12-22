/* Accessibility Toolkit: panel, state and tool effects. No dependencies. */
(function (w, d) {
	'use strict';
	var c = w.rmA11yConfig;
	if (!c || w.rmA11y) { return; }

	var KEY = 'rm_a11y';
	var MIN = 100, MAX = 150, STEP = 10;
	var h = d.documentElement;
	var tools = (c.tools || []).slice();
	var texts = c.texts || {};
	var labels = texts.labels || {};
	var state = { size: 100, on: {} };
	var effects = {};
	var opener = null;
	var root, panel, launcher, live;

	function has(tool) { return tools.indexOf(tool) > -1; }

	function valid(s) {
		return s && s.v === 1 && typeof s.on === 'object' && s.on !== null && !Array.isArray(s.on);
	}

	function load() {
		var s;
		if (!c.remember) { return; }
		try { s = JSON.parse(w.localStorage.getItem(KEY)); } catch (e) { return; }
		if (!valid(s)) { return; }
		if (typeof s.size === 'number' && s.size >= MIN && s.size <= MAX && s.size % STEP === 0) { state.size = s.size; }
		tools.forEach(function (t) {
			if (t !== 'text_size' && s.on[t] === true) { state.on[t] = true; }
		});
		if (!has('text_size')) { state.size = 100; }
	}

	function save() {
		if (!c.remember) { return; }
		try {
			if (state.size === 100 && !Object.keys(state.on).length) { w.localStorage.removeItem(KEY); }
			else { w.localStorage.setItem(KEY, JSON.stringify({ v: 1, size: state.size, on: state.on })); }
		} catch (e) { /* private mode: keep the choices for this page only */ }
	}

	function copy() {
		var on = {};
		Object.keys(state.on).forEach(function (k) { on[k] = true; });
		return { size: state.size, on: on };
	}

	function say(msg) {
		if (!live) { return; }
		live.textContent = '';
		live.textContent = msg;
	}

	function fmt(tpl, value) { return String(tpl || '%s').replace('%s', value); }

	function emit(tool, on) {
		var e;
		try { e = new w.CustomEvent('rm:a11y', { detail: { tool: tool, on: on, state: copy() } }); }
		catch (err) { e = d.createEvent('CustomEvent'); e.initCustomEvent('rm:a11y', false, false, { tool: tool, on: on, state: copy() }); }
		d.dispatchEvent(e);
	}

	function runEffect(tool, on) {
		var fx = effects[tool];
		if (fx) {
			try { fx[on ? 'on' : 'off'](); } catch (e) { /* an effect must never break the panel */ }
		}
	}

	function applyTool(tool, on) {
		h.classList.toggle('rm-a11y-' + tool, on);
		runEffect(tool, on);
		if (root) {
			var b = root.querySelector('[data-rm-tool="' + tool + '"]');
			if (b) { b.setAttribute('aria-pressed', on ? 'true' : 'false'); }
		}
	}

	function applySize() {
		if (state.size === 100) {
			h.style.removeProperty('--rm-a11y-scale');
			h.classList.remove('rm-a11y-text-scaled');
		} else {
			h.style.setProperty('--rm-a11y-scale', String(state.size / 100));
			h.classList.add('rm-a11y-text-scaled');
		}
		runEffect('text_size', state.size !== 100);
		if (root) {
			var out = root.querySelector('.rm-a11y-size-value');
			var up = root.querySelector('[data-rm-size="up"]');
			var down = root.querySelector('[data-rm-size="down"]');
			if (out) { out.textContent = state.size + '%'; }
			if (up) { up.disabled = state.size >= MAX; }
			if (down) { down.disabled = state.size <= MIN; }
		}
	}

	var api = {
		_effects: effects,
		_exclusive: {},
		state: copy,
		toggle: function (tool, on) {
			if (!has(tool) || tool === 'text_size') { return; }
			on = typeof on === 'boolean' ? on : !state.on[tool];
			var other = api._exclusive[tool];
			if (on && other && state.on[other]) { delete state.on[other]; applyTool(other, false); }
			if (on) { state.on[tool] = true; } else { delete state.on[tool]; }
			applyTool(tool, on);
			save();
			say(fmt(on ? texts.on : texts.off, labels[tool] || tool));
			emit(tool, on);
		},
		setSize: function (n) {
			if (!has('text_size')) { return; }
			n = Math.round(Number(n) / STEP) * STEP;
			n = Math.max(MIN, Math.min(MAX, isNaN(n) ? 100 : n));
			state.size = n;
			applySize();
			save();
			say(fmt(texts.size, n + '%'));
			emit('text_size', n !== 100);
		},
		reset: function () {
			Object.keys(state.on).forEach(function (t) { applyTool(t, false); });
			state.on = {};
			state.size = 100;
			applySize();
			try { w.localStorage.removeItem(KEY); } catch (e) { /* ignore */ }
			say(texts.resetDone || '');
			emit('reset', false);
		},
		open: function () {
			if (!panel || !panel.hidden) { return; }
			opener = d.activeElement && d.activeElement !== d.body ? d.activeElement : launcher;
			panel.hidden = false;
			if (launcher) { launcher.setAttribute('aria-expanded', 'true'); }
			h.classList.add('rm-a11y-open');
			var first = focusables()[0];
			(first || panel).focus();
		},
		close: function () {
			if (!panel || panel.hidden) { return; }
			panel.hidden = true;
			if (launcher) { launcher.setAttribute('aria-expanded', 'false'); }
			h.classList.remove('rm-a11y-open');
			var back = opener && d.contains(opener) ? opener : launcher;
			if (back && back.focus) { back.focus(); }
			opener = null;
		}
	};
	w.rmA11y = api;

	function focusables() {
		return Array.prototype.filter.call(
			panel.querySelectorAll('button, a[href], input, select, textarea, [tabindex]:not([tabindex="-1"])'),
			function (el) { return !el.disabled && !el.hidden; }
		);
	}

	function isOpener(t) {
		return t && t.closest && t.closest('a[href$="#accessibilita"], .rm-open-a11y');
	}

	function bind() {
		root = d.getElementById('rm-a11y');
		if (!root) { return; }
		panel = d.getElementById('rm-a11y-panel');
		launcher = root.querySelector('.rm-a11y-launcher');
		live = root.querySelector('.rm-a11y-sr');

		Object.keys(state.on).forEach(function (t) { applyTool(t, true); });
		applySize();

		root.addEventListener('click', function (e) {
			var t = e.target.closest ? e.target : e.target.parentNode;
			var b = t.closest('button');
			if (!b || !root.contains(b)) { return; }
			if (b === launcher) { if (panel.hidden) { api.open(); } else { api.close(); } return; }
			if (b.hasAttribute('data-rm-tool')) { api.toggle(b.getAttribute('data-rm-tool')); return; }
			if (b.hasAttribute('data-rm-size')) { api.setSize(state.size + (b.getAttribute('data-rm-size') === 'up' ? STEP : -STEP)); return; }
			var action = b.getAttribute('data-rm-action');
			if (action === 'close') { api.close(); }
			if (action === 'reset') { api.reset(); }
		});

		d.addEventListener('click', function (e) {
			var o = isOpener(e.target);
			if (o && !root.contains(o)) {
				e.preventDefault();
				api.open();
				return;
			}
			if (panel && !panel.hidden && !root.contains(e.target)) { api.close(); }
		});

		d.addEventListener('keydown', function (e) {
			if ((e.key === 'Enter' || e.key === ' ') && isOpener(e.target) && e.target.tagName !== 'A' && e.target.tagName !== 'BUTTON') {
				e.preventDefault();
				api.open();
				return;
			}
			if (!panel || panel.hidden) { return; }
			if (e.key === 'Escape') { e.preventDefault(); api.close(); return; }
			if (e.key === 'Tab') {
				var f = focusables();
				if (!f.length) { return; }
				var first = f[0], last = f[f.length - 1];
				if (e.shiftKey && (d.activeElement === first || d.activeElement === panel)) { e.preventDefault(); last.focus(); }
				else if (!e.shiftKey && d.activeElement === last) { e.preventDefault(); first.focus(); }
			}
		});

		function fromHash() {
			if (w.location.hash === '#accessibilita') { api.open(); }
		}
		w.addEventListener('hashchange', fromHash);
		fromHash();
	}

	load();
	if (d.getElementById('rm-a11y') || d.readyState !== 'loading') { bind(); } else { d.addEventListener('DOMContentLoaded', bind); }
}(window, document));
