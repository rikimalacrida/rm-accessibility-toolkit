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
		_exclusive: { readable_font: 'dyslexia_font', dyslexia_font: 'readable_font' },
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
			var was = Object.keys(state.on);
			state.on = {};
			state.size = 100;
			was.forEach(function (t) { applyTool(t, false); });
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


	/* ---------- effects ---------- */

	var raf = w.requestAnimationFrame ? w.requestAnimationFrame.bind(w) : function (f) { return w.setTimeout(f, 16); };
	var now = w.performance && w.performance.now ? function () { return w.performance.now(); } : Date.now;

	// Text size: explicit px from each element's original computed size (read once), never compounded.
	var orig = new WeakMap();
	var done = [];
	var scale = 1;
	var observer = null;
	var debounce = null;
	var runId = 0;
	var SKIP = /^(SCRIPT|STYLE|NOSCRIPT|IFRAME|TEMPLATE|SVG|svg|CANVAS|VIDEO|AUDIO|OBJECT)$/;

	function round2(n) { return Math.round(n * 100) / 100; }

	function eligible(el) {
		if (/^(INPUT|SELECT|TEXTAREA|BUTTON)$/.test(el.tagName)) { return true; }
		for (var n = el.firstChild; n; n = n.nextSibling) {
			if (n.nodeType === 3 && n.nodeValue.trim()) { return true; }
		}
		return false;
	}

	function collect(start, list) {
		if (!start || start.nodeType !== 1) { return; }
		var walker = d.createTreeWalker(start, 1, {
			acceptNode: function (el) {
				if (SKIP.test(el.tagName) || el.id === 'rm-a11y') { return 2; }
				return 1;
			}
		});
		var el = start;
		if (SKIP.test(el.tagName) || el.id === 'rm-a11y' || (root && root.contains(el))) { return; }
		do {
			if (!orig.has(el) && eligible(el)) { list.push(el); }
			el = walker.nextNode();
		} while (el);
	}

	function readOriginal(el) {
		orig.set(el, {
			px: parseFloat(w.getComputedStyle(el).fontSize) || 16,
			inline: el.style.getPropertyValue('font-size'),
			prio: el.style.getPropertyPriority('font-size'),
			attr: el.hasAttribute('style')
		});
		done.push(el);
	}

	function write(el) {
		var o = orig.get(el);
		if (o && el.isConnected !== false) { el.style.setProperty('font-size', round2(o.px * scale) + 'px', 'important'); }
	}

	function restore(el) {
		var o = orig.get(el);
		if (!o) { return; }
		if (o.inline) { el.style.setProperty('font-size', o.inline, o.prio); }
		else {
			el.style.removeProperty('font-size');
			if (!o.attr && !el.getAttribute('style')) { el.removeAttribute('style'); }
		}
	}

	/** Run fn over items in slices of at most 8 ms per animation frame. */
	function chunked(items, fn, after) {
		var id = runId, i = 0;
		function step() {
			if (id !== runId) { return; }
			var t0 = now();
			while (i < items.length && now() - t0 < 8) { fn(items[i++]); }
			if (i < items.length) { raf(step); } else if (after) { after(); }
		}
		step();
	}

	function nearestDone(el) {
		for (var p = el.parentElement; p && p !== d.body; p = p.parentElement) {
			if (orig.has(p)) { return p; }
		}
		return null;
	}

	function scaleAdded(roots) {
		if (scale === 1) { return; }
		roots.forEach(function (r) {
			if (!r.isConnected || orig.has(r) || (root && root.contains(r))) { return; }
			var list = [];
			collect(r, list);
			if (!list.length) { return; }
			// Read the new nodes' original sizes with the nearest scaled ancestor back at its original px.
			var anc = nearestDone(r);
			if (anc) { anc.style.setProperty('font-size', orig.get(anc).px + 'px', 'important'); }
			list.forEach(readOriginal);
			if (anc) { write(anc); }
			list.forEach(write);
		});
	}

	function observe() {
		if (observer || !w.MutationObserver) { return; }
		var pending = [];
		observer = new w.MutationObserver(function (records) {
			records.forEach(function (rec) {
				Array.prototype.forEach.call(rec.addedNodes, function (n) { if (n.nodeType === 1) { pending.push(n); } });
			});
			if (!pending.length) { return; }
			w.clearTimeout(debounce);
			debounce = w.setTimeout(function () { var p = pending; pending = []; scaleAdded(p); }, 200);
		});
		observer.observe(d.body, { childList: true, subtree: true });
	}

	function unobserve() {
		if (observer) { observer.disconnect(); observer = null; }
		w.clearTimeout(debounce);
	}

	function applyScale() {
		var next = state.size / 100;
		if (next === scale) { return; }
		runId++;
		if (next === 1) {
			scale = 1;
			unobserve();
			var list = done;
			done = [];
			list.forEach(restore);
			orig = new WeakMap();
			return;
		}
		scale = next;
		if (done.length) {
			chunked(done.slice(), write);
		} else {
			var fresh = [];
			collect(d.body, fresh);
			// Read every original first (no writes in between), then write.
			chunked(fresh, readOriginal, function () { chunked(fresh, write); });
		}
		observe();
	}

	effects.text_size = { on: applyScale, off: applyScale };

	// Colour filters on <html> (the root keeps fixed and sticky elements working).
	function updateFilter() {
		var parts = [];
		if (state.on.grayscale) { parts.push('grayscale(1)'); }
		if (state.on.saturation) { parts.push('saturate(.35)'); }
		if (state.on.invert) { parts.push('invert(1) hue-rotate(180deg)'); }
		if (parts.length) {
			h.style.setProperty('--rm-a11y-filter', parts.join(' '));
			h.classList.add('rm-a11y-filtered');
		} else {
			h.style.removeProperty('--rm-a11y-filter');
			h.classList.remove('rm-a11y-filtered');
		}
	}
	['grayscale', 'saturation', 'invert'].forEach(function (t) { effects[t] = { on: updateFilter, off: updateFilter }; });

	// Reading guide.
	var guideY = null, guideQueued = false;
	function guideMove(e) {
		guideY = e.clientY;
		if (guideQueued) { return; }
		guideQueued = true;
		raf(function () {
			guideQueued = false;
			var g = root && root.querySelector('.rm-a11y-guide');
			if (g && guideY !== null) { g.style.transform = 'translateY(' + Math.round(guideY - 20) + 'px)'; }
		});
	}
	effects.reading_guide = {
		on: function () {
			var g = root && root.querySelector('.rm-a11y-guide');
			if (g) { g.hidden = false; }
			d.addEventListener('pointermove', guideMove, { passive: true });
		},
		off: function () {
			var g = root && root.querySelector('.rm-a11y-guide');
			if (g) { g.hidden = true; }
			d.removeEventListener('pointermove', guideMove);
		}
	};

	// Stop animations: pause videos and freeze same-origin GIFs (CSS stops animations and transitions).
	var pausedVideos = [];
	var frozen = [];
	effects.stop_animations = {
		on: function () {
			Array.prototype.forEach.call(d.querySelectorAll('video'), function (v) {
				if (!v.paused) { try { v.pause(); pausedVideos.push(v); } catch (e) { /* ignore */ } }
			});
			Array.prototype.forEach.call(d.querySelectorAll('img'), function (img) {
				var src = img.currentSrc || img.src || '';
				if (!/\.gif(\?|#|$)/i.test(src) || !img.complete || !img.naturalWidth) { return; }
				try {
					if (new w.URL(src, w.location.href).origin !== w.location.origin) { return; }
					var cv = d.createElement('canvas');
					cv.width = img.naturalWidth;
					cv.height = img.naturalHeight;
					var ctx = cv.getContext && cv.getContext('2d');
					if (!ctx) { return; }
					ctx.drawImage(img, 0, 0);
					frozen.push({ img: img, src: img.getAttribute('src'), srcset: img.getAttribute('srcset') });
					img.removeAttribute('srcset');
					img.setAttribute('src', cv.toDataURL());
				} catch (e) { /* cross-origin or unsupported: leave it */ }
			});
		},
		off: function () {
			pausedVideos.forEach(function (v) { try { var p = v.play(); if (p && p.catch) { p.catch(function () {}); } } catch (e) { /* ignore */ } });
			pausedVideos = [];
			frozen.forEach(function (f) {
				f.img.setAttribute('src', f.src);
				if (f.srcset) { f.img.setAttribute('srcset', f.srcset); }
			});
			frozen = [];
		}
	};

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
