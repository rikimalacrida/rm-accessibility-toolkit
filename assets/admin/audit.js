/**
 * Accessibility statement: automatic check.
 * Opens each chosen page of this site in a hidden-from-layout frame, runs axe-core in it
 * (WCAG 2.0/2.1 A and AA rules) and sends the summary to the REST route.
 */
(function () {
  'use strict';
  var cfg = window.rmA11yAudit;
  var start = document.getElementById('rm-a11y-audit-start');
  if (!cfg || !start) {
    return;
  }
  var status = document.getElementById('rm-a11y-audit-status');
  var preview = document.getElementById('rm-a11y-audit-preview');
  var TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'];
  var locale = null;

  function say(text) {
    status.textContent = text;
  }

  function format(text, args) {
    var i = 0;
    return text.replace(/%(\d)\$[sd]/g, function (m, n) {
      return String(args[Number(n) - 1]);
    }).replace(/%[sd]/g, function () {
      return String(args[i++]);
    });
  }

  function sameSite(url) {
    try {
      return new URL(url, cfg.home).host === new URL(cfg.home).host;
    } catch (e) {
      return false;
    }
  }

  function wait(ms) {
    return new Promise(function (resolve) {
      setTimeout(resolve, ms);
    });
  }

  function loadLocale() {
    if (!cfg.locale || locale) {
      return Promise.resolve();
    }
    return fetch(cfg.locale, { credentials: 'same-origin' })
      .then(function (r) {
        return r.ok ? r.json() : null;
      })
      .then(function (json) {
        locale = json;
      })
      .catch(function () {});
  }

  function injectAxe(doc) {
    return new Promise(function (resolve, reject) {
      var s = doc.createElement('script');
      s.src = cfg.axe;
      s.onload = resolve;
      s.onerror = reject;
      (doc.head || doc.documentElement).appendChild(s);
    });
  }

  function checkPage(url) {
    return new Promise(function (resolve) {
      var frame = document.createElement('iframe');
      var done = false;
      var timer;
      function finish(result, reason) {
        if (done) {
          return;
        }
        done = true;
        clearTimeout(timer);
        frame.remove();
        resolve(result || { url: url, reason: reason || 'error' });
      }
      timer = setTimeout(function () {
        finish(null, 'timeout');
      }, 45000);
      frame.title = url;
      frame.setAttribute('tabindex', '-1');
      frame.setAttribute('aria-hidden', 'true');
      frame.addEventListener('load', function () {
        var win;
        var doc;
        try {
          win = frame.contentWindow;
          doc = frame.contentDocument;
          if (!doc || !doc.body) {
            throw new Error('no document');
          }
        } catch (e) {
          finish(null, 'blocked');
          return;
        }
        wait(1500)
          .then(function () {
            return injectAxe(doc);
          })
          .then(function () {
            if (locale) {
              win.axe.configure({ locale: locale });
            }
            return win.axe.run(
              { exclude: [['#wpadminbar']] },
              { runOnly: { type: 'tag', values: TAGS }, resultTypes: ['violations'] }
            );
          })
          .then(function (res) {
            finish({
              url: url,
              violations: res.violations.map(function (v) {
                return { id: v.id, impact: v.impact, help: v.help, help_url: v.helpUrl, tags: v.tags, nodes: v.nodes.length };
              })
            });
          })
          .catch(function () {
            finish(null, 'error');
          });
      });
      // The flag makes the page ignore the choices saved in this browser's accessibility panel.
      var src = new URL(url);
      src.searchParams.set('rm_a11y_audit', '1');
      frame.src = src.href;
      preview.appendChild(frame);
    });
  }

  function chosen() {
    var urls = [];
    document.querySelectorAll('input[name="rm_a11y_audit_page"]:checked').forEach(function (el) {
      urls.push(el.value);
    });
    var extra = document.getElementById('rm-a11y-audit-extra');
    (extra ? extra.value : '').split(/\r?\n/).forEach(function (line) {
      line = line.trim();
      if (line) {
        urls.push(new URL(line, cfg.home).href);
      }
    });
    return urls.filter(function (u, i) {
      return urls.indexOf(u) === i;
    });
  }

  start.addEventListener('click', function () {
    var urls;
    try {
      urls = chosen();
    } catch (e) {
      say(cfg.texts.foreign);
      return;
    }
    if (!urls.length) {
      say(cfg.texts.none);
      return;
    }
    if (urls.some(function (u) { return !sameSite(u); })) {
      say(cfg.texts.foreign);
      return;
    }
    urls = urls.slice(0, cfg.max);
    start.disabled = true;
    preview.hidden = false;
    var pages = [];
    var skipped = [];
    var chain = loadLocale();
    urls.forEach(function (url, i) {
      chain = chain.then(function () {
        say(format(cfg.texts.progress, [i + 1, urls.length, url]));
        return checkPage(url).then(function (result) {
          if (result.violations) {
            pages.push(result);
          } else {
            skipped.push(result);
          }
        });
      });
    });
    chain
      .then(function () {
        say(cfg.texts.saving);
        return fetch(cfg.rest, {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce },
          body: JSON.stringify({ pages: pages, skipped: skipped })
        });
      })
      .then(function (r) {
        if (!r.ok) {
          throw new Error(String(r.status));
        }
        window.location.reload();
      })
      .catch(function () {
        say(cfg.texts.failed);
        start.disabled = false;
        preview.hidden = true;
      });
  });
})();
