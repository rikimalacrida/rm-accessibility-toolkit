'use strict';
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');
const { PNG } = require('pngjs');

const BASE = process.env.RM_E2E_URL || 'http://localhost:8889';
const WP_CLI = process.env.RM_WP_CLI || '/home/user/wp-env/wp-cli.phar';
const WP_PATH = process.env.RM_WP_PATH || '/home/user/wp-env/wordpress';
const AXE = fs.readFileSync(require.resolve('axe-core/axe.min.js'), 'utf8');
const MU_DIR = path.join(WP_PATH, 'wp-content/mu-plugins');

function wp(args) {
  return execFileSync('php', [WP_CLI, '--path=' + WP_PATH, '--allow-root', '--skip-themes'].concat(args), { encoding: 'utf8' });
}

function php(code) {
  return wp(['eval', code]);
}

/** Reset plugin settings to defaults plus a patch (deep-merged). */
function setSettings(patch) {
  const b64 = Buffer.from(JSON.stringify(patch || {})).toString('base64');
  php("$p = json_decode( base64_decode( '" + b64 + "' ), true ); update_option( 'rm_a11y_settings', \\RM\\A11yToolkit\\Settings::merge( \\RM\\A11yToolkit\\Settings::defaults(), $p ) );");
}

/** Link the e2e page server mu-plugin. */
function pagesOn() {
  fs.mkdirSync(MU_DIR, { recursive: true });
  const target = path.join(MU_DIR, 'rm-a11y-e2e-pages.php');
  if (!fs.existsSync(target)) fs.symlinkSync(path.join(__dirname, 'fixtures', 'e2e-pages.php'), target);
}
function pagesOff() {
  const target = path.join(MU_DIR, 'rm-a11y-e2e-pages.php');
  if (fs.existsSync(target)) fs.unlinkSync(target);
}

async function newPage(browser, opts) {
  const o = Object.assign({}, opts || {});
  const storage = o.storage;
  delete o.storage;
  const context = await browser.newContext(Object.assign({ viewport: { width: 1280, height: 800 } }, o));
  if (storage) {
    await context.addInitScript((v) => { try { localStorage.setItem('rm_a11y', v); } catch (e) { /* ignore */ } }, JSON.stringify(storage));
  }
  const page = await context.newPage();
  return { context, page };
}

async function axe(page, selector) {
  await page.addScriptTag({ content: AXE });
  return page.evaluate(async (sel) => {
    const r = await window.axe.run(sel, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa'] } });
    return r.violations.map((v) => v.id + ': ' + v.nodes.map((n) => n.target.join(' ')).join(', '));
  }, selector);
}

/** Share of pixels that differ by more than a small threshold (0..1). */
function diff(a, b) {
  const pa = PNG.sync.read(a);
  const pb = PNG.sync.read(b);
  if (pa.width !== pb.width || pa.height !== pb.height) return 1;
  let changed = 0;
  for (let i = 0; i < pa.data.length; i += 4) {
    const d = Math.abs(pa.data[i] - pb.data[i]) + Math.abs(pa.data[i + 1] - pb.data[i + 1]) + Math.abs(pa.data[i + 2] - pb.data[i + 2]);
    if (d > 24) changed++;
  }
  return changed / (pa.width * pa.height);
}

/** RGB of one pixel of a screenshot. */
function pixel(buf, x, y) {
  const p = PNG.sync.read(buf);
  const i = (p.width * y + x) * 4;
  return [p.data[i], p.data[i + 1], p.data[i + 2]];
}

function luminance(rgb) {
  const c = rgb.map((v) => { v /= 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); });
  return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2];
}

function contrast(a, b) {
  const la = luminance(a);
  const lb = luminance(b);
  return (Math.max(la, lb) + 0.05) / (Math.min(la, lb) + 0.05);
}

module.exports = { BASE, wp, php, setSettings, pagesOn, pagesOff, newPage, axe, diff, pixel, contrast };
