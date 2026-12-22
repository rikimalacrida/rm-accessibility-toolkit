'use strict';
const test = require('node:test');
const assert = require('node:assert');
const path = require('node:path');
const zlib = require('node:zlib');
const esbuild = require('esbuild');

const ROOT = path.join(__dirname, '..', '..');

function minified(file, loader) {
  const out = esbuild.buildSync({ entryPoints: [path.join(ROOT, file)], bundle: false, minify: true, write: false, loader: { ['.' + loader]: loader } });
  return Buffer.from(out.outputFiles[0].contents);
}

test('visitor assets stay under 15 KB gzipped', () => {
  const parts = [['assets/js/a11y.js', 'js'], ['assets/js/fixes.js', 'js'], ['assets/css/a11y.css', 'css']].map(([f, l]) => [f, zlib.gzipSync(minified(f, l), { level: 9 }).length]);
  const total = parts.reduce((s, p) => s + p[1], 0);
  assert.ok(parts[2][1] > 800, 'stylesheet is not empty');
  assert.ok(total < 15360, parts.map((p) => p.join(': ')).join(', ') + ' = ' + total);
});
