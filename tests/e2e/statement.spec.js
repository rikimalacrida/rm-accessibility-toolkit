'use strict';
// Accessibility statement: automatic check from the admin screen, then the draft page.
const test = require('node:test');
const assert = require('node:assert');
const { chromium } = require('playwright');
const { BASE, wp, php, setSettings, newPage, axe } = require('./helpers');

let browser;
let pageId;

test.before(async () => {
  browser = await chromium.launch();
  setSettings({});
  php("delete_option( 'rm_a11y_statement' ); delete_option( 'rm_a11y_audit' );");
  wp(['user', 'meta', 'update', 'admin', 'locale', 'it_IT']);
  pageId = wp(['post', 'create', '--post_type=page', '--post_status=publish', '--post_title=Pagina con problemi',
    '--post_content=<p>Testo</p><img src="/wp-includes/images/w-logo-blue.png" width="80" height="80"><p style="color:#bbb;background:#fff">Testo poco leggibile</p>',
    '--porcelain']).trim();
});

test.after(async () => {
  await browser.close();
  wp(['user', 'meta', 'delete', 'admin', 'locale']);
  wp(['post', 'delete', pageId, '--force']);
  const generated = php("$s = get_option( 'rm_a11y_settings' ); echo (int) ( $s['statement_page_id'] ?? 0 );").trim();
  if (generated !== '0') wp(['post', 'delete', generated, '--force']);
  php("delete_option( 'rm_a11y_statement' ); delete_option( 'rm_a11y_audit' );");
  setSettings({});
});

test('automatic check, statement data and draft page', async () => {
  const { context, page } = await newPage(browser);
  await page.goto(BASE + '/wp-login.php');
  await page.fill('#user_login', 'admin');
  await page.fill('#user_pass', 'password');
  await Promise.all([page.waitForNavigation(), page.click('#wp-submit')]);
  await page.goto(BASE + '/wp-admin/admin.php?page=rm-a11y-statement');

  const v = await axe(page, '.rm-a11y-statement-screen');
  assert.deepStrictEqual(v, [], 'statement screen itself is accessible');

  await page.locator('input[name="rm_a11y_audit_page"]').evaluateAll((els) => els.forEach((el) => { el.checked = false; }));
  await page.fill('#rm-a11y-audit-extra', '/?page_id=' + pageId);
  await Promise.all([
    page.waitForNavigation({ timeout: 90000 }),
    page.click('#rm-a11y-audit-start'),
  ]);
  const report = page.locator('.rm-a11y-audit-report');
  await report.waitFor();
  assert.ok(await page.locator('tr[data-rule="image-alt"]').count(), 'missing alt text found');
  assert.ok(await page.locator('tr[data-rule="color-contrast"]').count(), 'low contrast found');
  assert.match(await page.locator('tr[data-rule="image-alt"]').textContent(), /1\.1\.1/);
  assert.match(await page.inputValue('#rm-a11y-st-non_compliant'), /1\.1\.1/, 'suggested in the form');
  assert.match(await page.locator('tr[data-rule="image-alt"] td').first().textContent(), /immagin/i, 'axe messages in the language of the administrator');

  await page.fill('#rm-a11y-st-owner', 'Rossi Srl');
  await page.fill('#rm-a11y-st-email', 'accessibilita@example.org');
  await page.check('input[name="rm_a11y_statement[checks][]"][value="keyboard"]');
  await Promise.all([page.waitForNavigation(), page.click('button[name="rm_a11y_generate"]')]);
  assert.ok(await page.locator('.notice-success').count(), 'saved notice');
  const id = php("$s = get_option( 'rm_a11y_settings' ); echo (int) $s['statement_page_id'];").trim();
  assert.notStrictEqual(id, '0');
  assert.strictEqual(wp(['post', 'get', id, '--field=post_status']).trim(), 'draft');
  const content = wp(['post', 'get', id, '--field=post_content']);
  assert.match(content, /Rossi Srl/);
  assert.match(content, /mailto:accessibilita@example\.org/);
  assert.match(content, /1\.1\.1/);

  // The panel links the page only once it is published.
  const visitor = await newPage(browser);
  await visitor.page.goto(BASE + '/?page_id=' + pageId);
  assert.strictEqual(await visitor.page.locator('.rm-a11y-statement').count(), 0);
  wp(['post', 'update', id, '--post_status=publish']);
  await visitor.page.reload();
  assert.match(await visitor.page.locator('.rm-a11y-statement').getAttribute('href'), new RegExp('page_id=' + id + '|dichiarazione|statement'));
  await visitor.context.close();
  await context.close();
});
