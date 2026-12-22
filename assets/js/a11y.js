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
	var reading = false;
	var lastWidth = w.innerWidth;
	var resizeTimer = null;
	// The original size also travels in an attribute, so copies made by scripts (carousel
	// loops, tickers) are measured from it instead of from their already enlarged size.
	var ATTR = 'data-rm-a11y-fs';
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

	function fromAttr(el) {
		var v = el.getAttribute(ATTR);
		if (!v) { return null; }
		var p = v.split('|');
		var px = parseFloat(p[0]);
		return px > 0 ? { px: px, inline: p[1] || '', prio: p[2] || '', attr: p[3] === '1' } : null;
	}

	function readOriginal(el) {
		if (orig.has(el)) { return; }
		var o = fromAttr(el) || {
			px: parseFloat(w.getComputedStyle(el).fontSize) || 16,
			inline: el.style.getPropertyValue('font-size'),
			prio: el.style.getPropertyPriority('font-size'),
			attr: el.hasAttribute('style')
		};
		orig.set(el, o);
		el.setAttribute(ATTR, [o.px, o.inline, o.prio, o.attr ? '1' : '0'].join('|'));
		done.push(el);
	}

	function write(el) {
		var o = orig.get(el);
		if (o && el.isConnected !== false) { el.style.setProperty('font-size', round2(o.px * scale) + 'px', 'important'); }
	}

	function restore(el) {
		var o = orig.get(el);
		if (!o) { return; }
		el.removeAttribute(ATTR);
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
			if (list.every(function (el) { return el.hasAttribute(ATTR); })) {
				// Copies of scaled elements: the attribute already holds their original size.
				list.forEach(readOriginal);
				list.forEach(write);
				return;
			}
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

	function restoreAll() {
		var list = done;
		done = [];
		list.forEach(restore);
		orig = new WeakMap();
	}

	function readAndWrite() {
		var fresh = [];
		collect(d.body, fresh);
		reading = true;
		// Read every original first (no writes in between), then write with the latest scale.
		chunked(fresh, readOriginal, function () { reading = false; chunked(fresh, write); });
	}

	function applyScale() {
		var next = state.size / 100;
		if (next === scale) { return; }
		if (next === 1) {
			runId++;
			reading = false;
			scale = 1;
			unobserve();
			w.removeEventListener('resize', onResize);
			restoreAll();
			return;
		}
		scale = next;
		observe();
		w.addEventListener('resize', onResize);
		if (reading) { return; } // The read pass in progress writes with this scale when it ends.
		runId++;
		if (done.length) {
			chunked(done.slice(), write);
		} else {
			readAndWrite();
		}
	}

	// Responsive and fluid sizes change with the viewport width: measure them again.
	function onResize() {
		w.clearTimeout(resizeTimer);
		resizeTimer = w.setTimeout(function () {
			if (scale === 1 || w.innerWidth === lastWidth) { return; }
			lastWidth = w.innerWidth;
			runId++;
			reading = false;
			restoreAll();
			readAndWrite();
		}, 300);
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

	function freeze(img) {
		var src = img.currentSrc || img.src || '';
		if (!/\.gif(\?|#|&|$)/i.test(src) || !img.complete || !img.naturalWidth) { return; }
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
	}

	// Videos that start later (autoplay, background videos) and GIFs that load later (lazy
	// loading) while the tool is on. A video the visitor starts with its controls plays.
	function onPlay(e) {
		var v = e.target;
		if (!v || v.tagName !== 'VIDEO' || (v.controls && !v.autoplay)) { return; }
		try { v.pause(); if (pausedVideos.indexOf(v) < 0) { pausedVideos.push(v); } } catch (err) { /* ignore */ }
	}

	function onLoad(e) {
		if (e.target && e.target.tagName === 'IMG' && !/^data:/.test(e.target.getAttribute('src') || '')) { freeze(e.target); }
	}

	effects.stop_animations = {
		on: function () {
			Array.prototype.forEach.call(d.querySelectorAll('video'), function (v) {
				if (!v.paused) { try { v.pause(); pausedVideos.push(v); } catch (e) { /* ignore */ } }
			});
			Array.prototype.forEach.call(d.querySelectorAll('img'), freeze);
			d.addEventListener('play', onPlay, true);
			d.addEventListener('load', onLoad, true);
		},
		off: function () {
			d.removeEventListener('play', onPlay, true);
			d.removeEventListener('load', onLoad, true);
			pausedVideos.forEach(function (v) { try { var p = v.play(); if (p && p.catch) { p.catch(function () {}); } } catch (e) { /* ignore */ } });
			pausedVideos = [];
			frozen.forEach(function (f) {
				f.img.setAttribute('src', f.src);
				if (f.srcset) { f.img.setAttribute('srcset', f.srcset); }
			});
			frozen = [];
		}
	};

	/* ---------- panel colours ---------- */

	function rgb(value) {
		var v = String(value || '').trim();
		var m = /^#([0-9a-f]{3}|[0-9a-f]{6})$/i.exec(v);
		if (m) {
			var hex = m[1].length === 3 ? m[1].replace(/(.)/g, '$1$1') : m[1];
			return [0, 2, 4].map(function (i) { return parseInt(hex.substr(i, 2), 16); });
		}
		m = /^rgba?\(\s*(\d+)[\s,]+(\d+)[\s,]+(\d+)/i.exec(v);
		return m ? [+m[1], +m[2], +m[3]] : null;
	}

	function luminance(c) {
		var l = c.map(function (x) { x /= 255; return x <= 0.03928 ? x / 12.92 : Math.pow((x + 0.055) / 1.055, 2.4); });
		return 0.2126 * l[0] + 0.7152 * l[1] + 0.0722 * l[2];
	}

	function ratio(a, b) {
		var la = luminance(a), lb = luminance(b);
		return (Math.max(la, lb) + 0.05) / (Math.min(la, lb) + 0.05);
	}

	// With Elementor global colours the panel takes the site's colours, which nobody checked
	// against the panel's text: fall back to the plugin colours below WCAG AA (4.5:1).
	function checkColours() {
		var ds = c.design;
		if (!ds || !ds.globals || !w.getComputedStyle) { return; }
		var cs = w.getComputedStyle(root);
		var get = function (n) { return rgb(cs.getPropertyValue(n)); };
		[['--rm-a11y-primary', '--rm-a11y-on-primary', 'primary'], ['--rm-a11y-text', '--rm-a11y-bg', 'text']].forEach(function (pair) {
			var a = get(pair[0]), b = get(pair[1]);
			if (a && b && ratio(a, b) < 4.5 && ds[pair[2]]) { root.style.setProperty(pair[0], ds[pair[2]]); }
		});
	}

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

		checkColours();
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
