'use strict';
const fs = require('node:fs');
const path = require('node:path');
const { JSDOM, VirtualConsole } = require('jsdom');

const ROOT = path.join(__dirname, '..', '..');
const read = (f) => fs.readFileSync(path.join(ROOT, f), 'utf8');
const FIXTURE = fs.readFileSync(path.join(__dirname, 'fixtures/page.html'), 'utf8');
const TOOLS = ['text_size', 'spacing', 'line_height', 'readable_font', 'dyslexia_font', 'contrast', 'invert', 'grayscale', 'saturation', 'underline_links', 'big_cursor', 'reading_guide', 'stop_animations', 'hide_images'];

function baseConfig(over) {
  return Object.assign({
    tools: TOOLS, remember: true, lang: 'it-IT',
    fixes: { skip_link: true, skip_target: 'main, #main, #content, [role="main"]', lang: true, icon_labels: true, iframe_titles: true, form_labels: true, new_window: true, viewport_zoom: true, positive_tabindex: true, focus_outline: false },
    texts: {
      title: 'Accessibilità', reset: 'Ripristina', statement: 'Dichiarazione di accessibilità', launcher_label: 'Strumenti di accessibilità',
      skip_link: 'Salta al contenuto', new_window: ' (si apre in una nuova finestra)', iframe_title: 'Contenuto incorporato da %s', size: 'Dimensione del testo: %s', on: '%s attivato', off: '%s disattivato', resetDone: 'Impostazioni ripristinate',
      labels: { text_size: 'Dimensione del testo', contrast: 'Contrasto elevato', invert: 'Inverti i colori', readable_font: 'Font leggibile', dyslexia_font: 'Font per dislessia' }
    },
    fontsUrl: 'https://www.example.org/wp-content/plugins/rm-accessibility-toolkit/assets/fonts/'
  }, over || {});
}

/**
 * Load a page with config, the early-restore snippet, the panel markup and the scripts.
 * opts: config, storage, htmlLang (null omits it), bare (no opener elements), noPanel, head, (string|object stored under rm_a11y), storageThrows, body, hash, scripts (default ['a11y.js']).
 */
function load(opts) {
  opts = opts || {};
  const errors = [];
  const vc = new VirtualConsole();
  vc.on('jsdomError', (e) => errors.push(e));
  vc.on('error', (e) => errors.push(e));
  const config = baseConfig(opts.config);
  const scripts = (opts.scripts || ['a11y.js']).map((s) => '<script>' + read('assets/js/' + s) + '</script>').join('');
  const lang = opts.htmlLang === undefined ? ' lang="it"' : (opts.htmlLang === null ? '' : ' lang="' + opts.htmlLang + '"');
  const openers = opts.bare ? '' : '<button id="opener">open</button><a id="link" href="#accessibilita">Accessibilità</a><span class="rm-open-a11y" id="custom" tabindex="0">apri</span>';
  const html = '<!doctype html><html' + lang + '><head>' +
    '<script id="rm-a11y-config">window.rmA11yConfig=' + JSON.stringify(config) + ';</script>' +
    '<script id="rm-a11y-restore">' + read('assets/js/restore.js') + '</script>' +
    '<script>window.__classesAtDCL=null;document.addEventListener("DOMContentLoaded",function(){window.__classesAtDCL=document.documentElement.className;});</script>' +
    (opts.head || '') +
    '</head><body>' + openers +
    (opts.body || '') + (opts.noPanel ? '' : FIXTURE) + scripts + '</body></html>';
  const dom = new JSDOM(html, {
    url: 'https://www.example.org/page/' + (opts.hash || ''),
    runScripts: 'dangerously',
    pretendToBeVisual: true,
    virtualConsole: vc,
    beforeParse(w) {
      if (opts.storageThrows) {
        Object.defineProperty(w, 'localStorage', { configurable: true, get() { throw new w.DOMException('denied', 'SecurityError'); } });
      } else if (opts.storage !== undefined) {
        w.localStorage.setItem('rm_a11y', typeof opts.storage === 'string' ? opts.storage : JSON.stringify(opts.storage));
      }
      w.HTMLElement.prototype.scrollIntoView = function () {};
    }
  });
  const w = dom.window;
  const html_ = w.document.documentElement;
  return {
    dom, w, d: w.document, html: html_, errors,
    $: (s) => w.document.querySelector(s),
    $$: (s) => Array.from(w.document.querySelectorAll(s)),
    key: (el, key, extra) => el.dispatchEvent(new w.KeyboardEvent('keydown', Object.assign({ key, bubbles: true, cancelable: true }, extra || {}))),
    stored: () => { try { return JSON.parse(w.localStorage.getItem('rm_a11y')); } catch (e) { return 'unreadable'; } },
    plain: (o) => JSON.parse(JSON.stringify(o)),
  };
}

module.exports = { load, baseConfig, TOOLS, ROOT };
