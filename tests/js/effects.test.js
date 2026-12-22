'use strict';
const test = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const path = require('node:path');
const { load, ROOT } = require('./helpers');

const CSS = fs.readFileSync(path.join(ROOT, 'assets/css/a11y.css'), 'utf8');
const tick = (ms) => new Promise((r) => setTimeout(r, ms || 0));

/**
 * jsdom has no layout: simulate computed font-size with a live cascade.
 * Inline px wins, then data-fs (px from a stylesheet), then data-em (relative to the parent), else inherit. Root 16px.
 */
function simulateFontSizes(w) {
  const real = w.getComputedStyle.bind(w);
  function size(el) {
    if (!el || el.nodeType !== 1) return 16;
    const inline = el.style.getPropertyValue('font-size');
    if (/px$/.test(inline)) return parseFloat(inline);
    if (el.hasAttribute('data-fs')) return parseFloat(el.getAttribute('data-fs'));
    const parent = el.parentElement;
    if (el.hasAttribute('data-em')) return size(parent) * parseFloat(el.getAttribute('data-em'));
    return parent ? size(parent) : 16;
  }
  w.getComputedStyle = (el, pseudo) => {
    const cs = real(el, pseudo);
    return new Proxy(cs, {
      get(target, prop) {
        if (prop === 'fontSize') return size(el) + 'px';
        if (prop === 'getPropertyValue') return (p) => (p === 'font-size' ? size(el) + 'px' : target.getPropertyValue(p));
        const v = target[prop];
        return typeof v === 'function' ? v.bind(target) : v;
      },
    });
  };
  return size;
}

const PAGE = '<main id="main"><h1 id="h1" data-fs="32">Titolo</h1>' +
  '<p id="p" data-fs="16">Testo <em id="em" data-em="1.25">enfasi</em> fine</p>' +
  '<p id="inline" style="font-size: 20px">Inline</p>' +
  '<div id="wrap"><span id="nested" data-em="0.5">piccolo</span></div>' +
  '<svg id="svg"><text id="svgtext">x</text></svg><input id="field" data-fs="14" value="a"></main>';

function page(opts) {
  const p = load(Object.assign({ body: PAGE, head: '<style>' + CSS + '</style>' }, opts || {}));
  p.size = simulateFontSizes(p.w);
  p.fs = (id) => p.size(p.d.getElementById(id));
  return p;
}

async function settle(p) {
  for (let i = 0; i < 20; i++) await tick(5);
}

test('text scaling sets px from original computed size', async () => {
  const p = page();
  p.w.rmA11y.setSize(130);
  await settle(p);
  assert.strictEqual(p.d.getElementById('h1').style.getPropertyValue('font-size'), '41.6px');
  assert.strictEqual(p.d.getElementById('h1').style.getPropertyPriority('font-size'), 'important');
  assert.strictEqual(p.fs('p'), 20.8);
  assert.strictEqual(p.fs('field'), 18.2, 'form fields scaled');
  assert.strictEqual(p.d.getElementById('svgtext').style.getPropertyValue('font-size'), '', 'svg skipped');
  assert.strictEqual(p.d.querySelector('.rm-a11y-title').style.getPropertyValue('font-size'), '', 'panel untouched');
});

test('nested em child not double scaled', async () => {
  const p = page();
  p.w.rmA11y.setSize(130);
  await settle(p);
  assert.strictEqual(p.fs('em'), 26, '16 * 1.25 * 1.3');
  assert.strictEqual(p.fs('nested'), 10.4, '16 * 0.5 * 1.3');
});

test('130 -> 150 -> 100 returns exact original including inline styles', async () => {
  const p = page();
  const snap = (id) => { const el = p.d.getElementById(id); return [id, p.fs(id), el.style.getPropertyValue('font-size'), el.style.getPropertyPriority('font-size'), el.hasAttribute('style')]; };
  const before = ['h1', 'p', 'em', 'inline', 'nested', 'field'].map(snap);
  p.w.rmA11y.setSize(130);
  await settle(p);
  p.w.rmA11y.setSize(150);
  await settle(p);
  assert.strictEqual(p.fs('h1'), 48);
  assert.strictEqual(p.fs('inline'), 30);
  assert.strictEqual(p.fs('em'), 30);
  p.w.rmA11y.setSize(100);
  await settle(p);
  const after = ['h1', 'p', 'em', 'inline', 'nested', 'field'].map(snap);
  assert.deepStrictEqual(after, before);
});

test('added nodes after load get scaled', async () => {
  const p = page();
  p.w.rmA11y.setSize(150);
  await settle(p);
  const popup = p.d.createElement('div');
  popup.innerHTML = '<h2 id="late" data-fs="24">Popup</h2><p id="late-rel">relativo <b id="late-em" data-em="2">b</b></p>';
  p.d.getElementById('p').appendChild(popup);
  await tick(260);
  await settle(p);
  assert.strictEqual(p.fs('late'), 36, 'absolute size from a stylesheet: 24 * 1.5');
  assert.strictEqual(p.fs('late-rel'), 24, 'inherits the paragraph: 16 * 1.5');
  assert.strictEqual(p.fs('late-em'), 48, '16 * 2 * 1.5, not compounded');
  const deep = p.d.createElement('span');
  deep.id = 'deep';
  deep.setAttribute('data-em', '0.5');
  deep.textContent = 'dentro un elemento ereditato';
  p.d.getElementById('em').appendChild(deep);
  await tick(260);
  await settle(p);
  assert.strictEqual(p.fs('deep'), 15, '16 * 1.25 * 0.5 * 1.5: read against the unscaled chain');
  p.w.rmA11y.setSize(100);
  await settle(p);
  assert.strictEqual(p.fs('late'), 24);
  const again = p.d.createElement('p');
  again.id = 'after-reset';
  again.textContent = 'x';
  p.d.getElementById('main').appendChild(again);
  await tick(260);
  assert.strictEqual(again.style.getPropertyValue('font-size'), '', 'observer disconnected at 100%');
});

test('filter string combines tools', () => {
  const p = page();
  const f = () => p.html.style.getPropertyValue('--rm-a11y-filter');
  assert.strictEqual(f(), '');
  p.w.rmA11y.toggle('grayscale', true);
  assert.strictEqual(f(), 'grayscale(1)');
  p.w.rmA11y.toggle('invert', true);
  assert.strictEqual(f(), 'grayscale(1) invert(1) hue-rotate(180deg)');
  p.w.rmA11y.toggle('saturation', true);
  assert.strictEqual(f(), 'grayscale(1) saturate(.35) invert(1) hue-rotate(180deg)');
  assert.ok(p.html.classList.contains('rm-a11y-filtered'));
  ['grayscale', 'invert', 'saturation'].forEach((t) => p.w.rmA11y.toggle(t, false));
  assert.strictEqual(f(), '');
  assert.ok(!p.html.classList.contains('rm-a11y-filtered'));
});

test('readable and dyslexia fonts are mutually exclusive', () => {
  const p = page();
  p.w.rmA11y.toggle('readable_font', true);
  p.w.rmA11y.toggle('dyslexia_font', true);
  assert.ok(!p.html.classList.contains('rm-a11y-readable_font'));
  assert.strictEqual(p.$('[data-rm-tool="readable_font"]').getAttribute('aria-pressed'), 'false');
  assert.ok(p.html.classList.contains('rm-a11y-dyslexia_font'));
});

test('icon elements keep font-family with readable font', () => {
  const icons = '<p id="txt">testo <i id="it">corsivo</i></p><i id="fa" class="fa fa-user"></i><span id="eicon" class="eicon-close"></span>' +
    '<i id="empty"></i><span id="ph" class="ph ph-house"></span><span id="dash" class="dashicons dashicons-admin"></span>' +
    '<style>#fa,#eicon,#empty,#ph,#dash{font-family:IconFont}</style>';
  for (const tool of ['readable_font', 'dyslexia_font']) {
    const p = load({ body: icons, head: '<style>' + CSS + '</style>' });
    p.w.rmA11y.toggle(tool, true);
    const ff = (id) => p.w.getComputedStyle(p.d.getElementById(id)).fontFamily;
    const expected = tool === 'readable_font' ? /Atkinson Hyperlegible/ : /OpenDyslexic/;
    assert.match(ff('txt'), expected, tool + ' text');
    assert.match(ff('it'), expected, tool + ' italic text in <i>');
    for (const id of ['fa', 'eicon', 'empty', 'ph', 'dash']) {
      assert.strictEqual(ff(id), 'IconFont', tool + ' keeps icon font on #' + id);
    }
  }
});

test('stop animations pauses videos and restores them', () => {
  const p = page({ body: '<video id="v1" autoplay muted loop></video><video id="v2"></video>' });
  const v1 = p.d.getElementById('v1');
  const v2 = p.d.getElementById('v2');
  let played = 0;
  let paused = 0;
  Object.defineProperty(v1, 'paused', { configurable: true, get: () => paused === played });
  v1.pause = () => { paused++; };
  v1.play = () => { played++; return Promise.resolve(); };
  played = 1;
  Object.defineProperty(v2, 'paused', { configurable: true, get: () => true });
  v2.play = () => { throw new Error('should not play'); };
  v2.pause = () => {};
  p.w.rmA11y.toggle('stop_animations', true);
  assert.strictEqual(paused, 1);
  p.w.rmA11y.toggle('stop_animations', false);
  assert.strictEqual(played, 2, 'only the video that was playing resumes');
});

test('reading guide follows the pointer and hides when off', async () => {
  const p = page();
  const guide = p.$('.rm-a11y-guide');
  assert.strictEqual(guide.getAttribute('aria-hidden'), 'true');
  p.w.rmA11y.toggle('reading_guide', true);
  assert.strictEqual(guide.hidden, false);
  p.d.dispatchEvent(new p.w.MouseEvent('pointermove', { clientX: 10, clientY: 300 }));
  await tick(40);
  assert.strictEqual(guide.style.transform, 'translateY(280px)');
  p.w.rmA11y.toggle('reading_guide', false);
  assert.strictEqual(guide.hidden, true);
});
