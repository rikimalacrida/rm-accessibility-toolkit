'use strict';
// Runs against the native test site with Elementor, Elementor Pro and Hello Elementor active.
const test = require('node:test');
const assert = require('node:assert');
const { chromium } = require('playwright');
const { BASE, wp, php, setSettings, newPage, axe } = require('./helpers');

let browser;
let pageId;
let cookieWasActive = false;
const OURS = /rm-accessibility-toolkit|rmA11y|rm-a11y/;

function elementorPage(title, widgets) {
  const data = Buffer.from(JSON.stringify([{ id: 'c1', elType: 'container', settings: {}, elements: widgets }])).toString('base64');
  return php(
    "wp_set_current_user( 1 ); $d = \\Elementor\\Plugin::$instance->documents->create( 'wp-page', array( 'post_title' => '" + title + "', 'post_status' => 'publish' ) );" +
    "$d->save( array( 'elements' => json_decode( base64_decode( '" + data + "' ), true ) ) ); echo $d->get_main_id();"
  ).trim();
}

test.before(async () => {
  browser = await chromium.launch();
  setSettings({});
  cookieWasActive = /Status: Active/.test(wp(['plugin', 'status', 'rm-cookie-consent']));
  if (cookieWasActive) wp(['plugin', 'deactivate', 'rm-cookie-consent']);
  pageId = elementorPage('A11y widget test', [
    { id: 'b1', elType: 'widget', widgetType: 'rm-a11y-button', settings: { text: 'Apri accessibilità', icon: { value: 'fas fa-universal-access', library: 'fa-solid' } } },
    { id: 'h1', elType: 'widget', widgetType: 'heading', settings: { title: 'Pagina di prova' } },
  ]);
});

test.after(async () => {
  await browser.close();
  wp(['post', 'delete', pageId, '--force']);
  setSettings({});
  if (cookieWasActive) wp(['plugin', 'activate', 'rm-cookie-consent']);
});

async function admin() {
  const { context, page } = await newPage(browser);
  await page.goto(BASE + '/wp-login.php');
  await page.fill('#user_login', 'admin');
  await page.fill('#user_pass', 'password');
  await Promise.all([page.waitForNavigation(), page.click('#wp-submit')]);
  return { context, page };
}

async function front(path) {
  const p = await newPage(browser);
  await p.page.goto(BASE + (path || '/?page_id=' + pageId));
  await p.page.waitForFunction(() => window.rmA11y);
  return p;
}

test('settings page shows the warning and has no accessibility violations', async () => {
  const { context, page } = await admin();
  for (const tab of ['panel', 'fixes', 'design', 'texts', 'tools']) {
    await page.goto(BASE + '/wp-admin/admin.php?page=rm-a11y&tab=' + tab);
    assert.match(await page.locator('.rm-a11y-warning').textContent(), /non rende il sito conforme/, tab);
    const v = await axe(page, '.rm-a11y-admin');
    assert.deepStrictEqual(v, [], tab);
  }
  await context.close();
});

test('disable a tool hides it in panel', async () => {
  const { context, page } = await admin();
  await page.goto(BASE + '/wp-admin/admin.php?page=rm-a11y&tab=panel');
  await page.getByLabel('Invert colours', { exact: true }).uncheck();
  await Promise.all([page.waitForNavigation(), page.locator('#submit').click()]);
  await page.locator('#setting-error-settings_updated').waitFor();
  assert.strictEqual(await page.getByLabel('Invert colours', { exact: true }).isChecked(), false);
  assert.strictEqual(await page.getByLabel('High contrast', { exact: true }).isChecked(), true);
  await context.close();
  const f = await front();
  assert.strictEqual(await f.page.locator('[data-rm-tool="invert"]').count(), 0);
  assert.strictEqual(await f.page.locator('[data-rm-tool="contrast"]').count(), 1);
  await f.context.close();
  setSettings({});
});

test('move launcher to bottom-right', async () => {
  const { context, page } = await admin();
  await page.goto(BASE + '/wp-admin/admin.php?page=rm-a11y&tab=panel');
  await page.locator('#rm-a11y-launcher-position').selectOption('bottom-right');
  await Promise.all([page.waitForNavigation(), page.locator('#submit').click()]);
  await context.close();
  const f = await front();
  const box = await f.page.locator('.rm-a11y-launcher').boundingBox();
  assert.ok(box.x > 1280 - 100 && box.y > 800 - 100, JSON.stringify(box));
  await f.page.locator('.rm-a11y-launcher').click();
  const panel = await f.page.locator('#rm-a11y-panel').boundingBox();
  assert.ok(panel.x + panel.width > 1200, 'panel opens on the right');
  await f.context.close();
  setSettings({});
});

test('widget opens panel on front', async () => {
  const f = await front();
  const link = f.page.locator('.elementor-widget-rm-a11y-button a.rm-open-a11y');
  assert.strictEqual(await link.getAttribute('href'), '#accessibilita');
  assert.match(await link.textContent(), /Apri accessibilità/);
  assert.strictEqual(await link.locator('.rm-a11y-button-icon').getAttribute('aria-hidden'), 'true');
  assert.strictEqual(await link.locator('svg, i').count() > 0, true, 'icon printed');
  await link.click();
  await f.page.locator('#rm-a11y-panel:not([hidden])').waitFor();
  await f.page.keyboard.press('Escape');
  await f.page.locator('#rm-a11y-panel').waitFor({ state: 'hidden' });
  assert.strictEqual(await f.page.evaluate(() => document.activeElement.classList.contains('rm-open-a11y')), true, 'focus back on the widget link');
  await f.context.close();
});

test('editor loads without panel and without console errors', async () => {
  const { context, page } = await admin();
  const errors = [];
  page.on('pageerror', (e) => errors.push(String(e.stack || e)));
  page.on('console', (m) => { if (m.type() === 'error') errors.push(m.text() + ' @ ' + (m.location().url || '')); });
  await page.goto(BASE + '/wp-admin/post.php?post=' + pageId + '&action=elementor', { timeout: 90000 });
  const frame = page.frameLocator('#elementor-preview-iframe');
  await frame.locator('.elementor-widget-rm-a11y-button').waitFor({ timeout: 90000 });
  assert.strictEqual(await frame.locator('#rm-a11y').count(), 0, 'no panel inside the editor preview');
  assert.strictEqual(await frame.locator('.rm-a11y-skip').count(), 0, 'no fixes inside the editor preview');
  assert.match(await frame.locator('.elementor-widget-rm-a11y-button a').textContent(), /Apri accessibilità/);
  const search = page.locator('#elementor-panel-elements-search-input');
  await search.waitFor({ timeout: 30000 });
  await search.fill('accessib');
  await page.locator('#elementor-panel .elementor-element .title', { hasText: 'Accessibility button' }).first().waitFor({ timeout: 10000 });
  assert.deepStrictEqual(errors.filter((x) => OURS.test(x)), []);
  await context.close();
});
