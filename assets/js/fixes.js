/**
 * Accessibility Toolkit — automatic fixes.
 * Each fix runs only when enabled in rmA11yConfig.fixes, never overwrites what the page already provides,
 * and never touches #rm-a11y, #rm-cc or [data-rm-ignore].
 */
(function (w, d) {
	'use strict';

	var c = w.rmA11yConfig || {};
	var f = c.fixes || {};
	var t = c.texts || {};
	var IGNORE = '#rm-a11y, #rm-cc, [data-rm-ignore]';
	var SOCIAL = { facebook: 'Facebook', instagram: 'Instagram', linkedin: 'LinkedIn', youtube: 'YouTube', x: 'X', twitter: 'X', tiktok: 'TikTok', whatsapp: 'WhatsApp' };
	var FOCUSABLE = 'a[href], button, input:not([type="hidden"]), select, textarea, iframe, [tabindex]:not([tabindex="-1"]), [contenteditable="true"]';

	function norm(s) { return (s || '').replace(/\s+/g, ' ').trim(); }

	function ignored(el) { return !!(el.closest && el.closest(IGNORE)); }

	/** Elements matching sel inside root, root included, outside ignored regions. */
	function all(root, sel) {
		var out = [];
		if (root.nodeType === 1 && root.matches(sel)) { out.push(root); }
		Array.prototype.forEach.call(root.querySelectorAll(sel), function (el) { out.push(el); });
		return out.filter(function (el) { return !ignored(el); });
	}

	/**
	 * Simplified accessible name: aria-labelledby, aria-label, text (hidden text included), non-empty img alt,
	 * and, when withTitle, the title attribute; noContent skips text and images (form fields). Not the full accname algorithm.
	 */
	function accessibleName(el, withTitle, noContent) {
		var ids = el.getAttribute('aria-labelledby');
		if (ids) {
			var txt = ids.split(/\s+/).map(function (id) { var r = d.getElementById(id); return r ? r.textContent : ''; }).join(' ');
			if (norm(txt)) { return norm(txt); }
		}
		if (norm(el.getAttribute('aria-label'))) { return norm(el.getAttribute('aria-label')); }
		if (noContent) { return withTitle ? norm(el.getAttribute('title')) : ''; }
		var clone = el.cloneNode(true);
		Array.prototype.forEach.call(clone.querySelectorAll('svg, style, script'), function (n) { n.parentNode.removeChild(n); });
		if (norm(clone.textContent)) { return norm(clone.textContent); }
		var imgs = el.querySelectorAll('img[alt]');
		for (var i = 0; i < imgs.length; i++) { if (norm(imgs[i].getAttribute('alt'))) { return norm(imgs[i].getAttribute('alt')); } }
		if (withTitle && norm(el.getAttribute('title'))) { return norm(el.getAttribute('title')); }
		return '';
	}

	/**
	 * A theme's own skip link, whatever its language: a skip-link class, or an internal link
	 * to the main content among the first few links of the page.
	 */
	function hasSkipLink(target) {
		if (d.querySelector('a.skip-link, a[class*="skip-to"], a[class*="skip_to"], a.screen-reader-shortcut')) { return true; }
		var list = d.body.querySelectorAll(FOCUSABLE);
		for (var i = 0, seen = 0; i < list.length && seen < 5; i++) {
			if (ignored(list[i])) { continue; }
			seen++;
			var href = list[i].tagName === 'A' ? (list[i].getAttribute('href') || '') : '';
			if (!/^#./.test(href)) { continue; }
			if (/salta|skip|vai al|passa al/i.test(list[i].textContent)) { return true; }
			var to = null;
			try { to = d.getElementById(decodeURIComponent(href.slice(1))); } catch (e) { to = null; }
			if (to && (to === target || to.contains(target) || target.contains(to))) { return true; }
		}
		return false;
	}

	function skipLink() {
		var target = null;
		try { target = d.querySelector(f.skip_target || 'main'); } catch (e) { target = null; }
		if (!target || ignored(target)) { return; }
		if (d.querySelector('.rm-a11y-skip') || hasSkipLink(target)) { return; }
		if (!target.id) { target.id = 'rm-a11y-main'; }
		if (!target.matches(FOCUSABLE)) { target.setAttribute('tabindex', '-1'); }
		var a = d.createElement('a');
		a.className = 'rm-a11y-skip';
		a.href = '#' + target.id;
		a.textContent = t.skip_link || 'Skip to content';
		d.body.insertBefore(a, d.body.firstChild);
	}

	function lang() {
		if (!norm(d.documentElement.getAttribute('lang')) && c.lang) { d.documentElement.setAttribute('lang', c.lang); }
	}

	function viewport() {
		var m = d.querySelector('meta[name="viewport"]');
		if (!m) { return; }
		var before = m.getAttribute('content') || '';
		var parts = before.split(',').map(norm).filter(function (p) {
			return p && !/^maximum-scale\s*=/i.test(p) && !/^user-scalable\s*=\s*(no|0)$/i.test(p);
		});
		var after = parts.join(', ');
		if (after !== norm(before).replace(/\s*,\s*/g, ', ')) { m.setAttribute('content', after); }
	}

	function iconLabels(root) {
		all(root, 'a, button').forEach(function (el) {
			if (accessibleName(el, false)) { return; }
			var name = norm(el.getAttribute('title'));
			if (!name) {
				var st = el.querySelector('svg title');
				name = st ? norm(st.textContent) : '';
			}
			if (!name) {
				var m = /(?:^|\s)elementor-social-icon-([a-z0-9]+)/.exec(el.className || '');
				name = m && SOCIAL[m[1]] ? SOCIAL[m[1]] : '';
			}
			if (name) { el.setAttribute('aria-label', name); }
		});
	}

	function iframeTitles(root) {
		all(root, 'iframe:not([title])').forEach(function (el) {
			var host = '';
			// Embeds blocked by a consent plugin or waiting for lazy loading keep their address elsewhere.
			var src = el.getAttribute('src') || el.getAttribute('data-rm-src') || el.getAttribute('data-src') || el.getAttribute('data-lazy-src') || '';
			if (/^about:/i.test(src)) { src = el.getAttribute('data-rm-src') || el.getAttribute('data-src') || el.getAttribute('data-lazy-src') || ''; }
			try { host = src ? new w.URL(src, w.location.href).host : ''; } catch (e) { host = ''; }
			host = host || w.location.host;
			el.setAttribute('title', (t.iframe_title || 'Embedded content from %s').replace('%s', host));
		});
	}

	function hasLabel(el) {
		if (accessibleName(el, true, true)) { return true; }
		if (el.labels && el.labels.length) {
			for (var i = 0; i < el.labels.length; i++) { if (norm(el.labels[i].textContent)) { return true; } }
		}
		return false;
	}

	function readable(name) {
		var s = norm(String(name).replace(/\[\]$/, '').replace(/[\[\]]+/g, ' ').replace(/[_\-]+/g, ' '));
		return s ? s.charAt(0).toUpperCase() + s.slice(1) : '';
	}

	function formLabels(root) {
		all(root, 'input, select, textarea').forEach(function (el) {
			if (el.tagName === 'INPUT' && /^(hidden|submit|button|reset|image)$/i.test(el.getAttribute('type') || '')) { return; }
			if (hasLabel(el)) { return; }
			var label = norm(el.getAttribute('placeholder')) || readable(el.getAttribute('name') || '');
			if (label) { el.setAttribute('aria-label', label); }
		});
	}

	function newWindow(root) {
		var notice = t.new_window || ' (opens in a new window)';
		var key = norm(notice).replace(/[()]/g, '').toLowerCase();
		all(root, 'a[target="_blank"]').forEach(function (a) {
			var rel = (a.getAttribute('rel') || '').split(/\s+/).filter(Boolean);
			if (rel.indexOf('noopener') < 0) { rel.push('noopener'); a.setAttribute('rel', rel.join(' ')); }
			if (a.querySelector('.rm-a11y-sr-only')) { return; }
			var said = (a.textContent + ' ' + (a.getAttribute('aria-label') || '')).toLowerCase();
			if ((key && said.indexOf(key) > -1) || /new window|new tab|nuova finestra|nuova scheda/.test(said)) { return; }
			var s = d.createElement('span');
			s.className = 'rm-a11y-sr-only';
			s.textContent = notice;
			a.appendChild(s);
		});
	}

	function tabindex(root) {
		all(root, '[tabindex]').forEach(function (el) {
			if (parseInt(el.getAttribute('tabindex'), 10) > 0) { el.setAttribute('tabindex', '0'); }
		});
	}

	function run(root) {
		root = root || d;
		var whole = root === d || root === d.documentElement || root === d.body;
		var scope = root === d ? d.body : root;
		if (!scope) { return; }
		if (whole) {
			if (f.lang) { lang(); }
			if (f.viewport_zoom) { viewport(); }
			if (f.focus_outline) { d.documentElement.classList.add('rm-a11y-focus-outline'); }
		}
		if (f.icon_labels) { iconLabels(scope); }
		if (f.iframe_titles) { iframeTitles(scope); }
		if (f.form_labels) { formLabels(scope); }
		if (f.new_window) { newWindow(scope); }
		if (f.positive_tabindex) { tabindex(scope); }
		if (whole && f.skip_link) { skipLink(); }
	}

	function observe() {
		if (!w.MutationObserver) { return; }
		var pending = [];
		var timer = null;
		new w.MutationObserver(function (records) {
			records.forEach(function (r) {
				Array.prototype.forEach.call(r.addedNodes, function (n) { if (n.nodeType === 1 && !ignored(n)) { pending.push(n); } });
			});
			if (!pending.length) { return; }
			w.clearTimeout(timer);
			timer = w.setTimeout(function () {
				var list = pending;
				pending = [];
				list.forEach(function (n) { if (n.isConnected !== false) { run(n); } });
			}, 500);
		}).observe(d.body, { childList: true, subtree: true });
	}

	w.rmA11yFixes = { run: run, accessibleName: accessibleName };

	function start() { run(d); observe(); }
	if (d.readyState === 'loading') { d.addEventListener('DOMContentLoaded', start); } else { start(); }
}(window, document));
