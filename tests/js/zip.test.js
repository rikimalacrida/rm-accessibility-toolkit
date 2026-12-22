'use strict';
const test = require('node:test');
const assert = require('node:assert');
const path = require('node:path');
const fs = require('node:fs');
const os = require('node:os');
const { execFileSync } = require('node:child_process');

const ROOT = path.join(__dirname, '..', '..');

test('release zip has production files only', { timeout: 300000 }, () => {
  const out = fs.mkdtempSync(path.join(os.tmpdir(), 'rmzip-'));
  try {
    execFileSync(path.join(ROOT, 'bin', 'build-zip.sh'), [out], { stdio: 'pipe' });
    const list = execFileSync('unzip', ['-Z1', path.join(out, 'rm-accessibility-toolkit.zip')], { encoding: 'utf8', maxBuffer: 64 * 1024 * 1024 }).split('\n');
    const has = (p) => list.some((f) => f.startsWith(p));
    assert.ok(has('rm-accessibility-toolkit/rm-accessibility-toolkit.php'));
    assert.ok(has('rm-accessibility-toolkit/uninstall.php'));
    assert.ok(has('rm-accessibility-toolkit/vendor/yahnis-elsts/plugin-update-checker/'));
    assert.ok(has('rm-accessibility-toolkit/vendor/autoload.php'));
    for (const f of ['a11y.js', 'fixes.js', 'a11y.css']) assert.ok(has('rm-accessibility-toolkit/assets/dist/' + f), f);
    assert.ok(has('rm-accessibility-toolkit/assets/js/restore.js'), 'restore.js is printed inline from the source file');
    for (const f of ['AtkinsonHyperlegible-Regular.woff2', 'AtkinsonHyperlegible-Bold.woff2', 'OpenDyslexic-Regular.woff2', 'OpenDyslexic-Bold.woff2', 'OFL-AtkinsonHyperlegible.txt', 'OFL-OpenDyslexic.txt']) {
      assert.ok(has('rm-accessibility-toolkit/assets/fonts/' + f), f);
    }
    const css = execFileSync('unzip', ['-p', path.join(out, 'rm-accessibility-toolkit.zip'), 'rm-accessibility-toolkit/assets/dist/a11y.css'], { encoding: 'utf8' });
    assert.match(css, /url\(["']?\.\.\/fonts\/AtkinsonHyperlegible-Regular\.woff2/, 'minified css still points at assets/fonts');
    assert.ok(has('rm-accessibility-toolkit/languages/rm-accessibility-toolkit-it_IT.mo'));
    assert.ok(has('rm-accessibility-toolkit/wpml-config.xml'));
    for (const bad of ['rm-accessibility-toolkit/tests/', 'rm-accessibility-toolkit/node_modules/', 'rm-accessibility-toolkit/.github/', 'rm-accessibility-toolkit/composer.json', 'rm-accessibility-toolkit/vendor/phpunit/', 'rm-accessibility-toolkit/vendor/wp-phpunit/', 'rm-accessibility-toolkit/bin/', 'rm-accessibility-toolkit/.superpowers/']) {
      assert.ok(!has(bad), 'zip must not contain ' + bad);
    }
    assert.ok(!list.some((f) => /elementor-pro/i.test(f)), 'no Elementor Pro files');
    assert.ok(list.every((f) => f === '' || f.startsWith('rm-accessibility-toolkit/')), 'single root folder');
  } finally {
    fs.rmSync(out, { recursive: true, force: true });
  }
});
