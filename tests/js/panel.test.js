'use strict';
const test = require('node:test');
const assert = require('node:assert');
const { load } = require('./helpers');

const tick = () => new Promise((r) => setTimeout(r, 0));

test('launcher toggles panel and aria-expanded', () => {
  const p = load();
  const btn = p.$('.rm-a11y-launcher');
  const panel = p.$('#rm-a11y-panel');
  assert.strictEqual(panel.hidden, true);
  btn.click();
  assert.strictEqual(panel.hidden, false);
  assert.strictEqual(btn.getAttribute('aria-expanded'), 'true');
  btn.click();
  assert.strictEqual(panel.hidden, true);
  assert.strictEqual(btn.getAttribute('aria-expanded'), 'false');
  assert.deepStrictEqual(p.errors, []);
});

test('hash #accessibilita and .rm-open-a11y open panel', async () => {
  const p = load({ hash: '#accessibilita' });
  await tick();
  assert.strictEqual(p.$('#rm-a11y-panel').hidden, false, 'opened by hash on load');
  p.w.rmA11y.close();
  p.$('#link').click();
  assert.strictEqual(p.$('#rm-a11y-panel').hidden, false, 'opened by link');
  p.w.rmA11y.close();
  p.$('#custom').click();
  assert.strictEqual(p.$('#rm-a11y-panel').hidden, false, 'opened by class');
  p.w.rmA11y.close();
  p.key(p.$('#custom'), 'Enter');
  assert.strictEqual(p.$('#rm-a11y-panel').hidden, false, 'class element works with Enter');
});

test('Escape closes and returns focus to opener', () => {
  const p = load();
  const opener = p.$('.rm-a11y-launcher');
  opener.focus();
  opener.click();
  assert.ok(p.$('#rm-a11y-panel').contains(p.d.activeElement), 'focus moved into panel');
  p.key(p.d.activeElement, 'Escape');
  assert.strictEqual(p.$('#rm-a11y-panel').hidden, true);
  assert.strictEqual(p.d.activeElement, opener);
});

test('focus trapped inside panel', () => {
  const p = load();
  p.w.rmA11y.open();
  const focusables = p.$$('#rm-a11y-panel button, #rm-a11y-panel a[href]');
  const first = focusables[0];
  const last = focusables[focusables.length - 1];
  last.focus();
  p.key(last, 'Tab');
  assert.strictEqual(p.d.activeElement, first, 'Tab from last goes to first');
  first.focus();
  p.key(first, 'Tab', { shiftKey: true });
  assert.strictEqual(p.d.activeElement, last, 'Shift+Tab from first goes to last');
});

test('tool button toggles aria-pressed and html class', () => {
  const p = load();
  const events = [];
  p.d.addEventListener('rm:a11y', (e) => events.push(p.plain(e.detail)));
  const b = p.$('[data-rm-tool="contrast"]');
  b.click();
  assert.strictEqual(b.getAttribute('aria-pressed'), 'true');
  assert.ok(p.html.classList.contains('rm-a11y-contrast'));
  assert.strictEqual(events[0].tool, 'contrast');
  assert.strictEqual(events[0].on, true);
  assert.deepStrictEqual(events[0].state.on, { contrast: true });
  b.click();
  assert.strictEqual(b.getAttribute('aria-pressed'), 'false');
  assert.ok(!p.html.classList.contains('rm-a11y-contrast'));
  p.w.rmA11y.toggle('grayscale', true);
  assert.strictEqual(p.$('[data-rm-tool="grayscale"]').getAttribute('aria-pressed'), 'true');
  p.w.rmA11y.toggle('nope', true);
  assert.ok(!p.html.classList.contains('rm-a11y-nope'), 'unknown tools ignored');
});

test('size buttons step 10 within 100-150 and output announces value', () => {
  const p = load();
  const up = p.$('[data-rm-size="up"]');
  const down = p.$('[data-rm-size="down"]');
  const out = p.$('.rm-a11y-size-value');
  down.click();
  assert.strictEqual(p.w.rmA11y.state().size, 100);
  for (let i = 0; i < 8; i++) up.click();
  assert.strictEqual(p.w.rmA11y.state().size, 150);
  assert.strictEqual(out.textContent, '150%');
  assert.strictEqual(p.html.style.getPropertyValue('--rm-a11y-scale'), '1.5');
  assert.ok(p.html.classList.contains('rm-a11y-text-scaled'));
  assert.strictEqual(up.disabled, true, 'up disabled at max');
  down.click();
  assert.strictEqual(out.textContent, '140%');
  p.w.rmA11y.setSize(123);
  assert.strictEqual(p.w.rmA11y.state().size, 120, 'rounded to a step');
  p.w.rmA11y.setSize(100);
  assert.ok(!p.html.classList.contains('rm-a11y-text-scaled'));
  assert.strictEqual(down.disabled, true, 'down disabled at min');
});

test('state persisted to localStorage and restored on load before first paint', async () => {
  const p = load();
  p.w.rmA11y.toggle('contrast', true);
  p.w.rmA11y.setSize(130);
  assert.deepStrictEqual(p.stored(), { v: 1, size: 130, on: { contrast: true } });
  const q = load({ storage: { v: 1, size: 130, on: { contrast: true, underline_links: true } }, head: '<script>window.__classesInHead=document.documentElement.className;</script>' });
  assert.match(q.w.__classesInHead, /rm-a11y-contrast/, 'applied in <head> by the inline snippet');
  for (let i = 0; i < 50 && q.w.__classesAtDCL === null; i++) await tick();
  assert.match(q.w.__classesAtDCL, /rm-a11y-contrast/, 'class present at DOMContentLoaded');
  assert.match(q.w.__classesAtDCL, /rm-a11y-text-scaled/);
  assert.strictEqual(q.$('[data-rm-tool="contrast"]').getAttribute('aria-pressed'), 'true');
  assert.strictEqual(q.$('.rm-a11y-size-value').textContent, '130%');
  assert.strictEqual(q.html.style.getPropertyValue('--rm-a11y-scale'), '1.3');
});

test('restored state ignores tools disabled by the site', () => {
  const q = load({ config: { tools: ['text_size', 'contrast'] }, storage: { v: 1, size: 100, on: { contrast: true, invert: true } } });
  assert.ok(q.html.classList.contains('rm-a11y-contrast'));
  assert.ok(!q.html.classList.contains('rm-a11y-invert'));
});

test('remember false: nothing written', () => {
  const p = load({ config: { remember: false } });
  p.w.rmA11y.toggle('contrast', true);
  assert.strictEqual(p.w.localStorage.getItem('rm_a11y'), null);
  const q = load({ config: { remember: false }, storage: { v: 1, size: 130, on: { contrast: true } } });
  assert.ok(!q.html.classList.contains('rm-a11y-contrast'), 'stored state not applied');
});

test('localStorage throwing or corrupted: works in memory without errors', () => {
  const p = load({ storageThrows: true });
  p.w.rmA11y.toggle('contrast', true);
  p.w.rmA11y.setSize(120);
  assert.ok(p.html.classList.contains('rm-a11y-contrast'));
  assert.strictEqual(p.w.rmA11y.state().size, 120);
  p.w.rmA11y.reset();
  assert.deepStrictEqual(p.errors, []);
  for (const bad of ['{not json', '"text"', JSON.stringify({ v: 9, size: 140, on: { contrast: true } }), JSON.stringify({ v: 1, size: 'x', on: 'y' }), JSON.stringify({ v: 1, size: 999, on: { contrast: 'yes' } })]) {
    const q = load({ storage: bad });
    assert.deepStrictEqual(q.errors, [], bad);
    assert.ok(!q.html.classList.contains('rm-a11y-contrast'), bad);
    assert.strictEqual(q.w.rmA11y.state().size, 100, bad);
    q.w.rmA11y.toggle('invert', true);
    assert.ok(q.html.classList.contains('rm-a11y-invert'), bad);
  }
});

test('reset clears all and storage', () => {
  const p = load({ storage: { v: 1, size: 140, on: { contrast: true, grayscale: true } } });
  p.$('[data-rm-action="reset"]').click();
  assert.deepStrictEqual(p.plain(p.w.rmA11y.state()), { size: 100, on: {} });
  assert.ok(!/rm-a11y-(contrast|grayscale|text-scaled)/.test(p.html.className));
  assert.strictEqual(p.w.localStorage.getItem('rm_a11y'), null);
  assert.strictEqual(p.$('[data-rm-tool="contrast"]').getAttribute('aria-pressed'), 'false');
  assert.strictEqual(p.$('.rm-a11y-sr').textContent, 'Impostazioni ripristinate');
});

test('live region announces "Contrasto elevato attivato"', () => {
  const p = load();
  p.$('[data-rm-tool="contrast"]').click();
  assert.strictEqual(p.$('.rm-a11y-sr').textContent, 'Contrasto elevato attivato');
  p.$('[data-rm-tool="contrast"]').click();
  assert.strictEqual(p.$('.rm-a11y-sr').textContent, 'Contrasto elevato disattivato');
  p.$('[data-rm-size="up"]').click();
  assert.strictEqual(p.$('.rm-a11y-sr').textContent, 'Dimensione del testo: 110%');
});

test('close button and click outside close the panel', () => {
  const p = load();
  p.w.rmA11y.open();
  p.$('[data-rm-action="close"]').click();
  assert.strictEqual(p.$('#rm-a11y-panel').hidden, true);
  p.w.rmA11y.open();
  p.$('#opener').dispatchEvent(new p.w.MouseEvent('pointerdown', { bubbles: true }));
  p.$('#opener').click();
  assert.strictEqual(p.$('#rm-a11y-panel').hidden, true);
});

test('Elementor global colours too pale for white text fall back to the plugin colours', () => {
  const p = load({
    config: { design: { globals: true, primary: '#1a56db', on_primary: '#ffffff', text: '#1f2937', background: '#ffffff' } },
    head: '<style>#rm-a11y{--rm-a11y-primary:#6EC1E4;--rm-a11y-on-primary:#ffffff;--rm-a11y-bg:#ffffff;--rm-a11y-text:#7A7A7A}</style>',
  });
  const root = p.$('#rm-a11y');
  assert.strictEqual(root.style.getPropertyValue('--rm-a11y-primary'), '#1a56db', 'default Elementor primary (2:1) replaced');
  assert.strictEqual(root.style.getPropertyValue('--rm-a11y-text'), '#1f2937', 'default Elementor text (4.3:1) replaced');
  const ok = load({
    config: { design: { globals: true, primary: '#1a56db', on_primary: '#ffffff', text: '#1f2937', background: '#ffffff' } },
    head: '<style>#rm-a11y{--rm-a11y-primary:#0b3d2e;--rm-a11y-on-primary:#ffffff;--rm-a11y-bg:#ffffff;--rm-a11y-text:#222222}</style>',
  });
  assert.strictEqual(ok.$('#rm-a11y').style.getPropertyValue('--rm-a11y-primary'), '', 'a dark enough kit colour is kept');
});
