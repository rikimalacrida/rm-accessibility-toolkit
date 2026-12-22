'use strict';
const test = require('node:test');
const assert = require('node:assert');
const { chromium } = require('playwright');
const { BASE, wp, setSettings, pagesOn, pagesOff, newPage, diff, pixel, contrast } = require('./helpers');

const URL = BASE + '/?rm-e2e-page=elementor-like';
const SITE = new globalThis.URL(BASE).host;
let browser;
let cookieWasActive = false;

test.before(async () => {
  browser = await chromium.launch();
  pagesOn();
  setSettings({});
  cookieWasActive = /Status: Active/.test(wp(['plugin', 'status', 'rm-cookie-consent']));
  if (cookieWasActive) wp(['plugin', 'deactivate', 'rm-cookie-consent']);
});

test.after(async () => {
  await browser.close();
  pagesOff();
  setSettings({});
  if (cookieWasActive) wp(['plugin', 'activate', 'rm-cookie-consent']);
});

async function open(opts) {
  const p = await newPage(browser, opts);
  p.requests = [];
  p.page.on('request', (r) => p.requests.push(r.url()));
  await p.page.goto(URL);
  await p.page.waitForFunction(() => window.rmA11y);
  return p;
}

async function shot(page) {
  await page.evaluate(() => document.fonts.ready);
  await page.waitForTimeout(150);
  return page.screenshot({ animations: 'disabled', mask: [page.locator('.e2e-gif'), page.locator('.e2e-anim')] });
}

test('each tool changes the page and off restores pixels', async () => {
  const { context, page } = await open();
  await page.mouse.move(400, 300);
  const base = await shot(page);
  const visual = ['spacing', 'line_height', 'readable_font', 'dyslexia_font', 'contrast', 'invert', 'grayscale', 'saturation', 'underline_links', 'reading_guide', 'hide_images'];
  for (const tool of visual) {
    await page.evaluate((t) => window.rmA11y.toggle(t, true), tool);
    await page.mouse.move(400, 310);
    const on = await shot(page);
    assert.ok(diff(base, on) > 0.0001, tool + ' changes the page (' + diff(base, on) + ')');
    await page.evaluate((t) => window.rmA11y.toggle(t, false), tool);
    await page.mouse.move(400, 300);
    const off = await shot(page);
    assert.ok(diff(base, off) < 0.001, tool + ' off restores the page (' + diff(base, off) + ')');
  }
  // Text size: 130 -> 150 -> 100 back to the exact original.
  const h1 = () => page.locator('.e2e-h1').evaluate((el) => getComputedStyle(el).fontSize);
  const strong = () => page.locator('.e2e-rel strong').evaluate((el) => getComputedStyle(el).fontSize);
  assert.strictEqual(await h1(), '32px');
  await page.evaluate(() => window.rmA11y.setSize(130));
  await page.waitForTimeout(100);
  assert.strictEqual(await h1(), '41.6px');
  await page.evaluate(() => window.rmA11y.setSize(150));
  await page.waitForTimeout(100);
  assert.strictEqual(await h1(), '48px');
  assert.strictEqual(await strong(), '30px', '16 * 1.25 * 1.5, not compounded');
  await page.evaluate(() => window.rmA11y.setSize(100));
  await page.waitForTimeout(100);
  assert.strictEqual(await h1(), '32px');
  assert.ok(diff(base, await shot(page)) < 0.001, 'text size back to the original pixels');
  // Big cursor and stop animations are not visible in screenshots: check their effect directly.
  await page.evaluate(() => window.rmA11y.toggle('big_cursor', true));
  assert.match(await page.locator('.e2e-link').evaluate((el) => getComputedStyle(el).cursor), /^url\("data:image\/svg\+xml/);
  await page.evaluate(() => window.rmA11y.toggle('big_cursor', false));
  assert.strictEqual(await page.locator('.e2e-link').evaluate((el) => getComputedStyle(el).cursor), 'pointer');
  const gif = page.locator('.e2e-gif');
  await page.evaluate(() => window.rmA11y.toggle('stop_animations', true));
  assert.match(await gif.getAttribute('src'), /^data:image\/png/, 'same-origin GIF frozen');
  assert.match(await page.locator('.e2e-anim').evaluate((el) => getComputedStyle(el).animationDuration), /^1e-0\d+s$|^0\.00001s$|^0s$/);
  await page.evaluate(() => window.rmA11y.toggle('stop_animations', false));
  assert.strictEqual(await gif.getAttribute('src'), '/?rm-e2e-asset=anim.gif');
  await context.close();
});

test('sticky header stays fixed with invert and grayscale', async () => {
  const { context, page } = await open();
  await page.evaluate(() => { window.rmA11y.toggle('invert', true); window.rmA11y.toggle('grayscale', true); });
  await page.mouse.wheel(0, 900);
  await page.waitForTimeout(300);
  assert.ok((await page.evaluate(() => window.scrollY)) > 500, 'page scrolled');
  const header = await page.locator('.e2e-sticky').boundingBox();
  const fixed = await page.locator('.e2e-fixed').boundingBox();
  assert.strictEqual(Math.round(header.y), 0, 'sticky header at the top');
  assert.strictEqual(Math.round(fixed.y), 120, 'fixed element in place');
  const launcher = await page.locator('.rm-a11y-launcher').boundingBox();
  assert.ok(launcher.y > 600, 'launcher still at the bottom of the viewport ' + JSON.stringify(launcher));
  await context.close();
});

test('panel readable with invert', async () => {
  const { context, page } = await open();
  await page.evaluate(() => window.rmA11y.open());
  await page.waitForTimeout(150);
  const before = await page.locator('#rm-a11y-panel').boundingBox();
  await page.evaluate(() => window.rmA11y.toggle('invert', true));
  await page.waitForTimeout(150);
  const after = await page.locator('#rm-a11y-panel').boundingBox();
  assert.deepStrictEqual(after, before, 'panel does not move with invert');
  assert.ok(after.y >= 0 && after.y + after.height <= 800, 'panel inside the viewport');
  const head = await page.locator('.rm-a11y-head').boundingBox();
  const tool = await page.locator('[data-rm-tool="spacing"]').boundingBox();
  const buf = await page.screenshot();
  const headBg = pixel(buf, Math.round(head.x + head.width - 70), Math.round(head.y + 6));
  const toolBg = pixel(buf, Math.round(tool.x + 6), Math.round(tool.y + tool.height - 6));
  assert.ok(contrast([255, 255, 255], headBg) >= 4.5, 'header text on header background ' + headBg);
  assert.ok(contrast([0x1b, 0x24, 0x30], toolBg) >= 4.5, 'tool label on tool background ' + toolBg);
  await context.close();
});

test('fonts requested only after enabling tool', async () => {
  const p = await open();
  await p.page.waitForTimeout(300);
  assert.deepStrictEqual(p.requests.filter((u) => /\.woff2/.test(u)), []);
  await p.page.evaluate(() => window.rmA11y.toggle('readable_font', true));
  await p.page.evaluate(() => document.fonts.ready);
  await p.page.waitForTimeout(200);
  const fonts = p.requests.filter((u) => /\.woff2/.test(u));
  assert.ok(fonts.some((u) => /AtkinsonHyperlegible-Regular\.woff2/.test(u)), fonts.join(' '));
  assert.ok(!fonts.some((u) => /OpenDyslexic/.test(u)));
  assert.match(await p.page.locator('.e2e-icon').evaluate((el) => getComputedStyle(el).fontFamily), /Font Awesome/, 'icon keeps its font');
  assert.match(await p.page.locator('.e2e-p').evaluate((el) => getComputedStyle(el).fontFamily), /Atkinson/);
  await p.context.close();
});

test('no requests to other domains', async () => {
  const p = await open();
  await p.page.evaluate(() => window.rmA11y.toggle('dyslexia_font', true));
  await p.page.evaluate(() => document.fonts.ready);
  await p.page.waitForTimeout(300);
  const external = p.requests.filter((u) => !/^(data|blob):/.test(u) && new globalThis.URL(u).host !== SITE);
  assert.deepStrictEqual(external, []);
  await p.context.close();
});

test('panel and launcher have no transitions under prefers-reduced-motion', async () => {
  const { context, page } = await open({ reducedMotion: 'reduce' });
  const t = await page.locator('.rm-a11y-launcher').evaluate((el) => getComputedStyle(el).transitionDuration);
  assert.strictEqual(t, '0s');
  await context.close();
  const normal = await open();
  assert.notStrictEqual(await normal.page.locator('.rm-a11y-launcher').evaluate((el) => getComputedStyle(el).transitionDuration), '0s');
  await normal.context.close();
});

test('high contrast keeps icon-only SVGs visible and focus rings drawn with box-shadow', async () => {
  const { context, page } = await open();
  await page.evaluate(() => {
    const host = document.createElement('div');
    host.innerHTML = '<a href="#s" class="e2e-svg-link" aria-label="Cerca"><svg width="20" height="20" viewBox="0 0 20 20"><path d="M0 0h20v20H0z" style="fill:#111111"></path></svg></a>' +
      '<div class="elementor-icon e2e-svg-icon"><svg width="20" height="20" viewBox="0 0 20 20" style="fill:#222222"><path d="M0 0h20v20H0z"></path></svg></div>' +
      '<button class="e2e-ring" style="outline:none">Invia</button><style>.e2e-ring:focus-visible{box-shadow:0 0 0 3px #f00}</style>';
    document.querySelector('main, body').appendChild(host);
  });
  await page.evaluate(() => window.rmA11y.toggle('contrast', true));
  const fill = (sel) => page.locator(sel).evaluate((el) => getComputedStyle(el).fill);
  assert.strictEqual(await fill('.e2e-svg-link path'), 'rgb(255, 225, 77)', 'icon in a link follows the link colour');
  assert.strictEqual(await fill('.e2e-svg-icon svg'), 'rgb(255, 255, 255)', 'Elementor icon follows the text colour');
  await page.locator('.e2e-ring').focus();
  await page.keyboard.press('Shift+Tab');
  await page.keyboard.press('Tab');
  const ring = await page.locator('.e2e-ring').evaluate((el) => {
    const cs = getComputedStyle(el);
    return { shadow: cs.boxShadow, outline: cs.outlineStyle + ' ' + cs.outlineWidth };
  });
  assert.ok(ring.shadow !== 'none' || !/^none|0px/.test(ring.outline), 'keyboard focus still visible ' + JSON.stringify(ring));
  await context.close();
});

test('saved stop animations freezes GIFs that load after the page', async () => {
  const { context, page } = await open({ storage: { v: 1, on: { stop_animations: true }, size: 100 } });
  await page.evaluate(() => {
    const img = document.createElement('img');
    img.className = 'e2e-late-gif';
    img.alt = 'Animazione';
    img.src = '/?rm-e2e-asset=anim.gif&late=1';
    document.body.appendChild(img);
  });
  await page.waitForFunction(() => /^data:image\/png/.test(document.querySelector('.e2e-late-gif').getAttribute('src')), null, { timeout: 5000 });
  await context.close();
});
