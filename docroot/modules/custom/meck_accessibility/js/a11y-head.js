/**
 * @file
 * Applies saved accessibility preferences before the page is drawn.
 *
 * Inlined in <head> by meck_accessibility_page_attachments() so there is no
 * flash of the default look. It only reads browser storage and sets classes
 * and CSS custom properties on <html>; it sends nothing anywhere and is the
 * same for every visitor, so Drupal and Cloudflare page caching are kept.
 *
 * Preferences: key "meck.a11y", JSON {v: 1, ...} (see js/a11y.js DEFAULTS).
 * "Remember on this device" on: localStorage (kept across sessions); off:
 * sessionStorage (kept while the tab is open). window.meckA11yApply(prefs)
 * is reused by js/a11y.js.
 */
(function (w, d) {
  'use strict';
  var KEY = 'meck.a11y';
  var VERSION = 1;
  var root = d.documentElement;

  var read = function () {
    var raw = null;
    try {
      raw = w.localStorage.getItem(KEY) || w.sessionStorage.getItem(KEY);
    }
    catch (e) {
      return null;
    }
    if (!raw) {
      return null;
    }
    try {
      var prefs = JSON.parse(raw);
      return prefs && prefs.v === VERSION ? prefs : null;
    }
    catch (e) {
      return null;
    }
  };

  var STEPS = {
    lh: ['', '1.6', '1.9', '2.2'],
    ls: ['', '0.05em', '0.1em', '0.14em'],
    ws: ['', '0.12em', '0.2em', '0.3em'],
    ps: ['', '1.25em', '1.75em', '2.25em']
  };
  var FLAGS = ['bold', 'narrow', 'calm', 'spotlight', 'links', 'headings', 'buttons', 'noimg', 'important', 'cursor', 'targets', 'focus', 'motion'];

  w.meckA11yApply = function (p) {
    var list = root.classList;
    // Remove every class this script sets.
    Array.prototype.slice.call(list).forEach(function (name) {
      if (name.indexOf('a11y-') === 0) {
        list.remove(name);
      }
    });
    ['--a11y-scale', '--a11y-lh', '--a11y-ls', '--a11y-ws', '--a11y-ps', '--a11y-c-text', '--a11y-c-bg', '--a11y-c-link'].forEach(function (v) {
      root.style.removeProperty(v);
    });
    if (!p) {
      return;
    }
    if (p.scale && p.scale !== 100) {
      list.add('a11y-scale');
      root.style.setProperty('--a11y-scale', String(p.scale / 100));
    }
    if (p.theme && p.theme !== 'default') {
      list.add('a11y-theme-' + p.theme);
    }
    if (p.filter && p.filter !== 'none') {
      list.add('a11y-filter-' + p.filter);
    }
    if (p.custom && p.custom.on) {
      list.add('a11y-custom');
      root.style.setProperty('--a11y-c-text', p.custom.text);
      root.style.setProperty('--a11y-c-bg', p.custom.bg);
      root.style.setProperty('--a11y-c-link', p.custom.link);
    }
    if (p.font && p.font !== 'default') {
      list.add('a11y-font-' + p.font);
    }
    ['lh', 'ls', 'ws', 'ps'].forEach(function (k) {
      var value = STEPS[k][p[k] || 0];
      if (value) {
        list.add('a11y-' + k);
        root.style.setProperty('--a11y-' + k, value);
      }
    });
    FLAGS.forEach(function (k) {
      if (p[k]) {
        list.add('a11y-' + k);
      }
    });
  };

  w.meckA11yApply(read());
})(window, document);
