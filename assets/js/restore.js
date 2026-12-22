/* Accessibility Toolkit: early restore of the saved choices, printed inline in <head>. */
(function (w, d) {
	var c = w.rmA11yConfig, s;
	if (!c || !c.remember) { return; }
	try { s = JSON.parse(w.localStorage.getItem('rm_a11y')); } catch (e) { return; }
	if (!s || s.v !== 1 || typeof s.on !== 'object' || !s.on) { return; }
	var h = d.documentElement, i, t;
	for (i = 0; i < c.tools.length; i++) {
		t = c.tools[i];
		if (t !== 'text_size' && s.on[t] === true) { h.classList.add('rm-a11y-' + t); }
	}
	var f = [];
	if (h.classList.contains('rm-a11y-grayscale')) { f.push('grayscale(1)'); }
	if (h.classList.contains('rm-a11y-saturation')) { f.push('saturate(.35)'); }
	if (h.classList.contains('rm-a11y-invert')) { f.push('invert(1) hue-rotate(180deg)'); }
	if (f.length) { h.style.setProperty('--rm-a11y-filter', f.join(' ')); h.classList.add('rm-a11y-filtered'); }
	if (c.tools.indexOf('text_size') > -1 && typeof s.size === 'number' && s.size > 100 && s.size <= 150 && s.size % 10 === 0) {
		h.style.setProperty('--rm-a11y-scale', String(s.size / 100));
		h.classList.add('rm-a11y-text-scaled');
	}
}(window, document));
