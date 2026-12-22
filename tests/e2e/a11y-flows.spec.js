'use strict';
// Runs against the native test site with Elementor, Elementor Pro and Hello Elementor active.
const test = require('node:test');
const assert = require('node:assert');
const { chromium } = require('playwright');
const { BASE, wp, php, setSettings, newPage, axe } = require('./helpers');

let browser;
let pageId;
let otherId;
let cookieWasActive = false;

const PROBLEMS = '<p><a id="fb" class="elementor-social-icon elementor-social-icon-facebook" href="https://facebook.example/"><i class="fab fa-facebook-f"></i></a> ' +
  '<button id="close" title="Chiudi"><svg width="16" height="16" aria-hidden="true"><path d="M0 0h16v16H0z"/></svg></button></p>' +
  '<iframe id="frame" src="about:blank" width="200" height="80"></iframe>' +
  '<form><input id="email" type="email" placeholder="La tua email"><input id="first" name="first_name"></form>' +
  '<p><a href="https://example.org/" target="_blank">Sito esterno</a></p>';

function elementorPage(title, widgets) {
  const data = Buffer.from(JSON.stringify([{ id: 'c1', elType: 'container', settings: {}, elements: widgets }])).toString('base64');
  return php(
    "wp_set_current_user( 1 ); $d = \\Elementor\\Plugin::$instance->documents->create( 'wp-page', array( 'post_title' => '" + title + "', 'post_status' => 'publish' ) );" +
    "$d->save( array( 'elements' => json_decode( base64_decode( '" + data + "' ), true ) ) ); echo $d->get_main_id();"
  ).trim();
}

function cookie(on) {
  const active = /Status: Active/.test(wp(['plugin', 'status', 'rm-cookie-consent']));
  if (on && !active) wp(['plugin', 'activate', 'rm-cookie-consent']);
  if (!on && active) wp(['plugin', 'deactivate', 'rm-cookie-consent']);
}

test.before(async () => {
  browser = await chromium.launch();
  setSettings({});
  cookieWasActive = /Status: Active/.test(wp(['plugin', 'status', 'rm-cookie-consent']));
  cookie(false);
  pageId = elementorPage('A11y flows', [
    { id: 'h1', elType: 'widget', widgetType: 'heading', settings: { title: 'Prova accessibilità', header_size: 'h1', typography_typography: 'custom', typography_font_size: { unit: 'px', size: 40 } } },
    { id: 't1', elType: 'widget', widgetType: 'text-editor', settings: { editor: '<p>Un paragrafo di testo per la prova.</p>' } },
    { id: 'p1', elType: 'widget', widgetType: 'html', settings: { html: PROBLEMS } },
    { id: 'f1', elType: 'widget', widgetType: 'text-editor', settings: { editor: '<p class="footer-links"><a href="#accessibilita">Accessibilità</a></p>' } },
  ]);
  otherId = elementorPage('A11y second page', [{ id: 'h2', elType: 'widget', widgetType: 'heading', settings: { title: 'Seconda pagina', header_size: 'h1' } }]);
});

test.after(async () => {
  await browser.close();
  wp(['post', 'delete', pageId, otherId, '--force']);
  setSettings({});
  php("delete_option( 'rm_cc_settings' );");
  cookie(cookieWasActive);
});

async function open(id, opts) {
  const p = await newPage(browser, opts);
  p.errors = [];
  p.page.on('pageerror', (e) => p.errors.push(String(e)));
  await p.page.goto(BASE + '/?page_id=' + (id || pageId) + ((opts && opts.hash) || ''));
  await p.page.waitForFunction(() => window.rmA11y && window.rmA11yFixes);
  return p;
}

const active = (page) => page.evaluate(() => {
  const el = document.activeElement;
  return { html: el.outerHTML.slice(0, 160), tool: el.getAttribute('data-rm-tool'), size: el.getAttribute('data-rm-size'), action: el.getAttribute('data-rm-action'), launcher: el.classList.contains('rm-a11y-launcher'), inPanel: !!el.closest('#rm-a11y-panel') };
});

test('keyboard only: open via launcher, toggle every tool, reset, close with Escape', async () => {
  const { context, page, errors } = await open();
  await page.keyboard.press('Shift+Tab');
  const last = await active(page);
  assert.ok(last.launcher, 'the launcher is the last stop in the tab order: ' + last.html);
  await page.keyboard.press('Enter');
  await page.locator('#rm-a11y-panel:not([hidden])').waitFor();
  assert.ok((await active(page)).inPanel, 'focus moved into the panel');
  const toggled = new Set();
  let sizeUp = false;
  for (let i = 0; i < 40; i++) {
    const a = await active(page);
    assert.ok(a.inPanel, 'focus stays in the panel (step ' + i + ')');
    if (a.size === 'up' && !sizeUp) { await page.keyboard.press('Enter'); sizeUp = true; }
    if (a.tool && !toggled.has(a.tool)) { await page.keyboard.press(toggled.size % 2 ? 'Space' : 'Enter'); toggled.add(a.tool); }
    if (a.action === 'reset') break;
    await page.keyboard.press('Tab');
  }
  assert.ok(sizeUp, 'text size reached by keyboard');
  assert.strictEqual(toggled.size, 13, 'every tool reached: ' + [...toggled].join(', '));
  const state = await page.evaluate(() => window.rmA11y.state());
  assert.strictEqual(state.size, 110);
  // dyslexia_font switches readable_font off: 12 tools stay on.
  assert.strictEqual(Object.keys(state.on).length, 12, JSON.stringify(state.on));
  assert.strictEqual(await page.locator('.rm-a11y-tool[aria-pressed="true"]').count(), 12);
  await page.keyboard.press('Enter'); // reset
  const after = await page.evaluate(() => ({ s: window.rmA11y.state(), cls: document.documentElement.className }));
  assert.deepStrictEqual(after.s.on, {});
  assert.strictEqual(after.s.size, 100);
  assert.doesNotMatch(after.cls, /rm-a11y-(?!open)/, 'no tool class left: ' + after.cls);
  assert.match(await page.locator('.rm-a11y-sr').textContent(), /reset/i);
  await page.keyboard.press('Escape');
  await page.locator('#rm-a11y-panel').waitFor({ state: 'hidden' });
  assert.ok((await active(page)).launcher, 'focus back on the launcher');
  assert.deepStrictEqual(errors, []);
  await context.close();
});

test('choices persist across pages', async () => {
  const p = await open();
  await p.page.evaluate(() => { window.rmA11y.toggle('contrast', true); window.rmA11y.setSize(130); });
  await p.page.goto(BASE + '/?page_id=' + otherId);
  await p.page.waitForFunction(() => window.rmA11y);
  const cls = await p.page.evaluate(() => document.documentElement.className);
  assert.match(cls, /rm-a11y-contrast/);
  assert.strictEqual(await p.page.locator('[data-rm-tool="contrast"]').getAttribute('aria-pressed'), 'true');
  assert.strictEqual(await p.page.locator('.rm-a11y-size-value').textContent(), '130%');
  await p.page.waitForTimeout(200);
  const h1 = await p.page.locator('.elementor-widget-heading h1').evaluate((el) => el.style.getPropertyValue('font-size'));
  assert.ok(h1.endsWith('px') && parseFloat(h1) > 0, 'heading rescaled after reload: ' + h1);
  const stored = await p.page.evaluate(() => JSON.parse(localStorage.getItem('rm_a11y')));
  assert.deepStrictEqual(stored, { v: 1, size: 130, on: { contrast: true } });
  const cookies = await p.context.cookies();
  assert.ok(!cookies.some((c) => /a11y/.test(c.name)), 'no cookie used');
  await p.context.close();
});

test('#accessibilita footer link opens panel', async () => {
  const p = await open();
  await p.page.locator('.footer-links a[href="#accessibilita"]').click();
  await p.page.locator('#rm-a11y-panel:not([hidden])').waitFor();
  await p.page.keyboard.press('Escape');
  assert.strictEqual(await p.page.evaluate(() => document.activeElement.getAttribute('href')), '#accessibilita');
  await p.context.close();
  const direct = await open(pageId, { hash: '#accessibilita' });
  await direct.page.locator('#rm-a11y-panel:not([hidden])').waitFor();
  await direct.context.close();
});

test('axe: no violations in open panel (wcag2a, wcag2aa, wcag22aa)', async () => {
  for (const variant of [{}, { reducedMotion: 'reduce' }, { viewport: { width: 375, height: 667 } }]) {
    const p = await open(pageId, variant);
    await p.page.evaluate(() => window.rmA11y.open());
    await p.page.waitForTimeout(150);
    assert.deepStrictEqual(await axe(p.page, '#rm-a11y'), [], JSON.stringify(variant));
    await p.page.evaluate(() => { window.rmA11y.toggle('contrast', true); window.rmA11y.toggle('dyslexia_font', true); window.rmA11y.setSize(150); });
    await p.page.waitForTimeout(150);
    assert.deepStrictEqual(await axe(p.page, '#rm-a11y'), [], 'with tools on ' + JSON.stringify(variant));
    const box = await p.page.locator('#rm-a11y-panel').boundingBox();
    const vp = p.page.viewportSize();
    assert.ok(box.x >= 0 && box.y >= 0 && box.x + box.width <= vp.width && box.y + box.height <= vp.height, 'panel inside the viewport ' + JSON.stringify(box));
    await p.context.close();
  }
});

test('axe before/after fixes: violations for image-alt-less icon links, frame-title and label decrease', async () => {
  const RULES = ['link-name', 'button-name', 'frame-title', 'label'];
  const count = async () => {
    const p = await open();
    await p.page.waitForTimeout(700);
    const v = await axe(p.page, '.elementor-widget-html');
    await p.context.close();
    return v.filter((x) => RULES.includes(x.split(':')[0]));
  };
  setSettings({ fixes: { skip_link: false, lang: false, icon_labels: false, iframe_titles: false, form_labels: false, new_window: false, viewport_zoom: false, positive_tabindex: false } });
  const before = await count();
  setSettings({});
  const after = await count();
  for (const rule of ['link-name', 'frame-title', 'label']) {
    assert.ok(before.some((x) => x.startsWith(rule + ':')), 'the page really has a ' + rule + ' problem: ' + before.join(' | '));
    assert.ok(!after.some((x) => x.startsWith(rule + ':')), rule + ' fixed: ' + after.join(' | '));
  }
  assert.ok(after.length < before.length);
  const p = await open();
  await p.page.waitForTimeout(700);
  assert.strictEqual(await p.page.locator('#fb').getAttribute('aria-label'), 'Facebook');
  assert.strictEqual(await p.page.locator('#close').getAttribute('aria-label'), 'Chiudi');
  assert.match(await p.page.locator('#frame').getAttribute('title'), /localhost/);
  assert.strictEqual(await p.page.locator('#email').getAttribute('aria-label'), 'La tua email');
  assert.strictEqual(await p.page.locator('#first').getAttribute('aria-label'), 'First name');
  assert.strictEqual(await p.page.locator('a[target="_blank"] .rm-a11y-sr-only').count(), 1);
  assert.strictEqual(await p.page.locator('.rm-a11y-skip').count(), 0, 'Hello Elementor already has a skip link');
  await p.context.close();
});

test('works alongside rm-cookie-consent', async () => {
  cookie(true);
  php("delete_option( 'rm_cc_settings' );");
  try {
    const overlap = (a, b) => !(a.x + a.width <= b.x || b.x + b.width <= a.x || a.y + a.height <= b.y || b.y + b.height <= a.y);
    // Default: cookie box bottom-left, accessibility button bottom-left.
    let p = await open();
    const banner = p.page.locator('#rm-cc [data-rm-view="info"]:not([hidden]), #rm-cc [data-rm-view="banner"]:not([hidden])');
    await banner.waitFor();
    await p.page.waitForTimeout(400);
    const b = await banner.boundingBox();
    let l = await p.page.locator('.rm-a11y-launcher').boundingBox();
    assert.ok(!overlap(b, l), 'button above the banner: ' + JSON.stringify({ b, l }));
    assert.ok(l.y + l.height <= b.y, 'button sits over the banner');
    await p.page.locator('.rm-a11y-launcher').click();
    const panel = await p.page.locator('#rm-a11y-panel').boundingBox();
    assert.ok(panel.y >= 0, 'panel still inside the viewport');
    await p.page.keyboard.press('Escape');
    await banner.locator('[data-rm-action="ok"], [data-rm-action="accept"]').first().click();
    await p.page.waitForTimeout(300);
    l = await p.page.locator('.rm-a11y-launcher').boundingBox();
    assert.strictEqual(Math.round(800 - (l.y + l.height)), 16, 'button back in its corner once the banner closes');
    await p.context.close();
    // Cookie floating button in the same corner: after the choice the two buttons are stacked.
    php("update_option( 'rm_cc_settings', array( 'floating_icon' => true ) );");
    p = await open();
    const box = p.page.locator('#rm-cc [data-rm-view="info"]:not([hidden]), #rm-cc [data-rm-view="banner"]:not([hidden])');
    await box.waitFor();
    await box.locator('[data-rm-action="ok"], [data-rm-action="accept"]').first().click();
    await p.page.locator('#rm-cc .rm-cc-launcher').waitFor({ state: 'visible' });
    await p.page.waitForTimeout(300);
    const ccl = await p.page.locator('#rm-cc .rm-cc-launcher').boundingBox();
    l = await p.page.locator('.rm-a11y-launcher').boundingBox();
    assert.ok(!overlap(ccl, l), 'buttons do not overlap: ' + JSON.stringify({ ccl, l }));
    assert.ok(l.y + l.height <= ccl.y, 'accessibility button above the cookie button');
    await p.page.locator('.rm-a11y-launcher').click();
    const over = await p.page.locator('#rm-a11y-panel').boundingBox();
    assert.ok(!overlap(over, ccl) && over.y >= 0, 'panel clear of the cookie button and inside the viewport');
    await p.page.keyboard.press('Escape');
    // Next page view, choice already stored: still stacked.
    await p.page.reload();
    await p.page.locator('#rm-cc .rm-cc-launcher').waitFor({ state: 'visible' });
    l = await p.page.locator('.rm-a11y-launcher').boundingBox();
    assert.ok(l.y + l.height <= ccl.y, 'still above after a reload');
    await p.context.close();
    // Cookie bar: the button moves above the bar.
    php("update_option( 'rm_cc_settings', array( 'layout' => 'bar' ) );");
    p = await open();
    await banner.waitFor().catch(() => {});
    await p.page.locator('#rm-cc [data-rm-view]:not([hidden])').first().waitFor();
    await p.page.waitForTimeout(400);
    const bar = await p.page.locator('#rm-cc [data-rm-view]:not([hidden])').first().boundingBox();
    l = await p.page.locator('.rm-a11y-launcher').boundingBox();
    assert.ok(!overlap(bar, l), 'button above the bar');
    await p.context.close();
    // Opposite corners: the button does not move.
    php("update_option( 'rm_cc_settings', array( 'layout' => 'box', 'position' => 'bottom-right' ) );");
    p = await open();
    await p.page.locator('#rm-cc [data-rm-view]:not([hidden])').first().waitFor();
    await p.page.waitForTimeout(400);
    l = await p.page.locator('.rm-a11y-launcher').boundingBox();
    assert.strictEqual(Math.round(800 - (l.y + l.height)), 16, 'button stays in its corner');
    assert.deepStrictEqual(p.errors, []);
    await p.context.close();
  } finally {
    php("delete_option( 'rm_cc_settings' );");
    cookie(false);
  }
});
