'use strict';
const test = require('node:test');
const assert = require('node:assert');
const { load, baseConfig } = require('./helpers');

const tick = (ms) => new Promise((r) => setTimeout(r, ms || 0));

/** Scripts are deferred in production; in jsdom they wait for DOMContentLoaded, which fires asynchronously. */
async function page(body, opts) {
  opts = opts || {};
  const fixes = Object.assign({}, baseConfig().fixes, opts.fixes || {});
  const p = load(Object.assign({ bare: true, noPanel: true, scripts: ['fixes.js'], body, config: { fixes } }, opts));
  await tick(5);
  return p;
}

test('skip link inserted first and targets main', async () => {
  const p = await page('<header><a href="/">Home</a></header><main>Contenuto</main>');
  const first = p.d.body.firstElementChild;
  assert.ok(first.classList.contains('rm-a11y-skip'));
  assert.strictEqual(first.textContent, 'Salta al contenuto');
  assert.strictEqual(first.getAttribute('href'), '#rm-a11y-main');
  const main = p.$('main');
  assert.strictEqual(main.id, 'rm-a11y-main');
  assert.strictEqual(main.getAttribute('tabindex'), '-1');
});

test('skip link uses the existing id and does not add tabindex to a focusable target', async () => {
  const p = await page('<a href="/">Home</a><div id="content" tabindex="0">x</div>');
  assert.strictEqual(p.$('.rm-a11y-skip').getAttribute('href'), '#content');
  assert.strictEqual(p.$('#content').getAttribute('tabindex'), '0');
});

test('existing skip link kept', async () => {
  const p = await page('<a class="skip-link screen-reader-text" href="#main">Salta al contenuto principale</a><main id="main">x</main>');
  assert.strictEqual(p.$$('.rm-a11y-skip').length, 0);
  const en = await page('<a href="#content">Skip to content</a><div id="content">x</div>');
  assert.strictEqual(en.$$('.rm-a11y-skip').length, 0);
});

test('no target → no skip link', async () => {
  const p = await page('<a href="/">Home</a><div class="page">x</div>');
  assert.strictEqual(p.$$('.rm-a11y-skip').length, 0);
});

test('lang set only when missing', async () => {
  const p = await page('<main>x</main>', { htmlLang: null });
  assert.strictEqual(p.html.getAttribute('lang'), 'it-IT');
  const empty = await page('<main>x</main>', { htmlLang: '' });
  assert.strictEqual(empty.html.getAttribute('lang'), 'it-IT');
});

test('lang kept', async () => {
  const p = await page('<main>x</main>', { htmlLang: 'en' });
  assert.strictEqual(p.html.getAttribute('lang'), 'en');
});

test('icon links get a name from title, svg title or social class', async () => {
  const p = await page(
    '<a id="t" href="/a" title="Carrello"><i class="fa fa-cart"></i></a>' +
    '<button id="s"><svg><title>Cerca</title><path/></svg></button>' +
    '<a id="fb" class="elementor-icon elementor-social-icon elementor-social-icon-facebook-f" href="https://fb.example"><i class="fab fa-facebook-f"></i></a>' +
    '<a id="x" class="elementor-social-icon elementor-social-icon-x-twitter" href="https://x.example"><svg></svg></a>' +
    '<a id="wa" class="elementor-social-icon elementor-social-icon-whatsapp" href="https://wa.example"></a>' +
    '<a id="none" href="/b"><i class="fa fa-star"></i></a>'
  );
  assert.strictEqual(p.$('#t').getAttribute('aria-label'), 'Carrello');
  assert.strictEqual(p.$('#s').getAttribute('aria-label'), 'Cerca');
  assert.strictEqual(p.$('#fb').getAttribute('aria-label'), 'Facebook');
  assert.strictEqual(p.$('#x').getAttribute('aria-label'), 'X');
  assert.strictEqual(p.$('#wa').getAttribute('aria-label'), 'WhatsApp');
  assert.strictEqual(p.$('#none').hasAttribute('aria-label'), false, 'no source: left as is');
});

test('social icon class yields name', async () => {
  const nets = { facebook: 'Facebook', instagram: 'Instagram', linkedin: 'LinkedIn', youtube: 'YouTube', twitter: 'X', tiktok: 'TikTok', whatsapp: 'WhatsApp' };
  const body = Object.keys(nets).map((n) => '<a id="n-' + n + '" class="elementor-social-icon elementor-social-icon-' + n + '" href="#"><i></i></a>').join('');
  const p = await page(body);
  Object.keys(nets).forEach((n) => assert.strictEqual(p.$('#n-' + n).getAttribute('aria-label'), nets[n], n));
});

test('aria-label kept', async () => {
  const p = await page(
    '<a id="a" href="/" aria-label="Pagina iniziale" title="Home"><i class="fa fa-home"></i></a>' +
    '<span id="lbl">Menu</span><button id="b" aria-labelledby="lbl" title="Apri"><i></i></button>' +
    '<a id="txt" href="/" title="Titolo">Testo visibile</a>' +
    '<a id="img" href="/" title="T"><img src="logo.png" alt="Logo"></a>' +
    '<button id="sr" title="T"><span class="screen-reader-text">Chiudi</span><i></i></button>'
  );
  assert.strictEqual(p.$('#a').getAttribute('aria-label'), 'Pagina iniziale');
  ['#b', '#txt', '#img', '#sr'].forEach((s) => assert.strictEqual(p.$(s).hasAttribute('aria-label'), false, s));
});

test('iframe without title gets one from its host', async () => {
  const p = await page('<iframe id="f" src="https://www.youtube-nocookie.com/embed/abc"></iframe><iframe id="blank"></iframe>');
  assert.strictEqual(p.$('#f').getAttribute('title'), 'Contenuto incorporato da www.youtube-nocookie.com');
  assert.strictEqual(p.$('#blank').getAttribute('title'), 'Contenuto incorporato da www.example.org');
});

test('existing title kept', async () => {
  const p = await page('<iframe id="f" title="Mappa del percorso" src="https://maps.example/x"></iframe>');
  assert.strictEqual(p.$('#f').getAttribute('title'), 'Mappa del percorso');
});

test('form fields get a label from placeholder or name', async () => {
  const p = await page(
    '<form><input id="ph" type="email" placeholder="La tua email"><input id="nm" name="first_name"><textarea id="ta" name="your-message"></textarea>' +
    '<select id="sel" name="paese[]"><option>IT</option></select>' +
    '<input id="h" type="hidden" name="token"><input id="sub" type="submit" name="send"><input id="none"></form>'
  );
  assert.strictEqual(p.$('#ph').getAttribute('aria-label'), 'La tua email');
  assert.strictEqual(p.$('#nm').getAttribute('aria-label'), 'First name');
  assert.strictEqual(p.$('#ta').getAttribute('aria-label'), 'Your message');
  assert.strictEqual(p.$('#sel').getAttribute('aria-label'), 'Paese');
  ['#h', '#sub', '#none'].forEach((s) => assert.strictEqual(p.$(s).hasAttribute('aria-label'), false, s));
});

test('label[for] respected', async () => {
  const p = await page('<label for="e">Email</label><input id="e" placeholder="nome@esempio.it"><input id="t" title="Telefono" placeholder="333">');
  assert.strictEqual(p.$('#e').hasAttribute('aria-label'), false);
  assert.strictEqual(p.$('#t').hasAttribute('aria-label'), false, 'title is an accessible name');
});

test('wrapping label respected', async () => {
  const p = await page('<label>Nome <input id="n" placeholder="Mario"></label><span id="l">Città</span><input id="c" aria-labelledby="l" placeholder="Roma">');
  assert.strictEqual(p.$('#n').hasAttribute('aria-label'), false);
  assert.strictEqual(p.$('#c').hasAttribute('aria-label'), false);
});

test('new window notice and noopener', async () => {
  const p = await page('<a id="a" href="https://example.com" target="_blank" rel="nofollow">Sito</a>');
  const a = p.$('#a');
  assert.strictEqual(a.querySelector('.rm-a11y-sr-only').textContent, ' (si apre in una nuova finestra)');
  assert.deepStrictEqual(a.getAttribute('rel').split(' ').sort(), ['nofollow', 'noopener']);
});

test('notice added once on rerun', async () => {
  const p = await page('<a id="a" href="https://example.com" target="_blank">Sito</a><a id="b" href="#" target="_blank">Già <span>(si apre in una nuova finestra)</span></a>');
  p.w.rmA11yFixes.run();
  p.w.rmA11yFixes.run(p.d);
  assert.strictEqual(p.$$('#a .rm-a11y-sr-only').length, 1);
  assert.strictEqual(p.$$('#b .rm-a11y-sr-only').length, 0, 'link already says it');
});

test('viewport zoom allowed', async () => {
  const p = await page('<main>x</main>', { head: '<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no">' });
  assert.strictEqual(p.$('meta[name="viewport"]').getAttribute('content'), 'width=device-width, initial-scale=1');
  const zero = await page('<main>x</main>', { head: '<meta name="viewport" content="width=device-width,user-scalable=0">' });
  assert.strictEqual(zero.$('meta[name="viewport"]').getAttribute('content'), 'width=device-width');
});

test('positive tabindex becomes 0', async () => {
  const p = await page('<a id="a" href="/" tabindex="3">a</a><div id="b" tabindex="-1">b</div><div id="c" tabindex="0">c</div>');
  assert.strictEqual(p.$('#a').getAttribute('tabindex'), '0');
  assert.strictEqual(p.$('#b').getAttribute('tabindex'), '-1');
  assert.strictEqual(p.$('#c').getAttribute('tabindex'), '0');
});

test('focus outline class only when enabled', async () => {
  assert.ok(!(await page('<main>x</main>')).html.classList.contains('rm-a11y-focus-outline'));
  assert.ok((await page('<main>x</main>', { fixes: { focus_outline: true } })).html.classList.contains('rm-a11y-focus-outline'));
});

test('disabled fix does nothing', async () => {
  const off = { skip_link: false, lang: false, icon_labels: false, iframe_titles: false, form_labels: false, new_window: false, viewport_zoom: false, positive_tabindex: false, focus_outline: false };
  const body = '<a href="/" title="Home"><i></i></a><main>x</main><iframe src="https://e.example/"></iframe><input placeholder="P"><a href="/" target="_blank" tabindex="2">n</a>';
  const p = await page(body, { fixes: off, htmlLang: null, head: '<meta name="viewport" content="width=device-width, user-scalable=no">' });
  assert.strictEqual(p.$$('.rm-a11y-skip, .rm-a11y-sr-only, [aria-label]').length, 0);
  assert.strictEqual(p.html.hasAttribute('lang'), false);
  assert.strictEqual(p.$('iframe').hasAttribute('title'), false);
  assert.strictEqual(p.$('[tabindex="2"]').getAttribute('rel'), null);
  assert.strictEqual(p.$('meta[name="viewport"]').getAttribute('content'), 'width=device-width, user-scalable=no');
});

test('ignored regions are never touched', async () => {
  const p = load({
    bare: true, scripts: ['a11y.js', 'fixes.js'],
    body: '<div id="rm-cc"><a id="cc" href="/" target="_blank" title="X"><i></i></a></div><div data-rm-ignore><iframe id="ig"></iframe><input id="ii" placeholder="P"></div><main>x</main>',
  });
  await tick(5);
  assert.strictEqual(p.$$('#cc .rm-a11y-sr-only').length, 0);
  assert.strictEqual(p.$('#cc').hasAttribute('aria-label'), false);
  assert.strictEqual(p.$('#ig').hasAttribute('title'), false);
  assert.strictEqual(p.$('#ii').hasAttribute('aria-label'), false);
  assert.strictEqual(p.$$('#rm-a11y .rm-a11y-sr-only').length, 0, 'panel untouched');
});

test('fixes run on added subtree', async () => {
  const p = await page('<main>x</main>');
  const popup = p.d.createElement('div');
  popup.innerHTML = '<a id="late" href="https://e.example" target="_blank" title="Esterno"><i></i></a><iframe id="lf" src="https://maps.example/x"></iframe><input id="li" name="last_name">';
  p.d.body.appendChild(popup);
  await tick(600);
  assert.strictEqual(p.$('#late').getAttribute('aria-label'), 'Esterno');
  assert.strictEqual(p.$$('#late .rm-a11y-sr-only').length, 1);
  assert.strictEqual(p.$('#lf').getAttribute('title'), 'Contenuto incorporato da maps.example');
  assert.strictEqual(p.$('#li').getAttribute('aria-label'), 'Last name');
});

test('translated or later theme skip links are recognised', async () => {
  const it = await page('<a class="skip-link screen-reader-text" href="#content">Vai al contenuto</a><main id="content">x</main>');
  assert.strictEqual(it.$$('.rm-a11y-skip').length, 0, 'Hello Elementor in Italian');
  const second = await page('<a href="/">Logo</a><a href="#main">Passa al contenuto</a><main id="main">x</main>');
  assert.strictEqual(second.$$('.rm-a11y-skip').length, 0, 'an internal link to the main target among the first links');
});

test('blocked embeds are titled from their real address', async () => {
  const p = await page('<iframe id="cc" data-rm-src="https://www.youtube.com/embed/abc" data-rm-category="marketing" hidden></iframe><iframe id="lazy" data-src="https://player.vimeo.com/video/1"></iframe>');
  assert.strictEqual(p.$('#cc').getAttribute('title'), 'Contenuto incorporato da www.youtube.com');
  assert.strictEqual(p.$('#lazy').getAttribute('title'), 'Contenuto incorporato da player.vimeo.com');
});
