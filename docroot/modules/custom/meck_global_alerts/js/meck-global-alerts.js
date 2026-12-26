/**
 * @file
 * Global alerts: as the page loads, ask www which alerts are showing now
 * and redraw the strip, so an alert switched on or off on www shows or
 * hides on every site within about a minute. This site's own alerts
 * (1.1.0) stay beside them. A visitor's "close" is
 * remembered on their device until the alert changes. Red alerts cannot be
 * closed.
 *
 * 1.3.0: the translation notice (data-mga-notice, translated pages only) is
 * printed by the server and stays the last row when the alerts are redrawn.
 * "Close" hides it for this visit (this tab). "View in English" tells the
 * language select (meck_uswds, meck-language.js) not to send a visitor with
 * a remembered language straight back.
 */
((Drupal, once) => {
  const KEY = 'meck-global-alerts-closed';
  const NOTICE_KEY = 'meck-translation-notice-closed';
  const ENGLISH_KEY = 'meck.language.english';

  const visit = (key, value) => {
    try {
      if (value === undefined) {
        return window.sessionStorage.getItem(key);
      }
      window.sessionStorage.setItem(key, value);
    } catch (e) {
      // Storage blocked: it applies to this page only.
    }
    return null;
  };

  const closed = () => {
    try {
      return JSON.parse(window.localStorage.getItem(KEY) || '{}') || {};
    } catch (e) {
      return {};
    }
  };

  const remember = (id, version) => {
    try {
      const list = closed();
      list[id] = version;
      window.localStorage.setItem(KEY, JSON.stringify(list));
    } catch (e) {
      // Private browsing: the alert closes for this page only.
    }
  };

  /**
   * Copies only links, bold, italic, paragraphs and line breaks.
   */
  const safeText = (html) => {
    const doc = new DOMParser().parseFromString(`<div>${html || ''}</div>`, 'text/html');
    const out = document.createElement('div');
    const copy = (from, to) => {
      from.childNodes.forEach((node) => {
        if (node.nodeType === Node.TEXT_NODE) {
          to.append(node.textContent);
          return;
        }
        if (node.nodeType !== Node.ELEMENT_NODE) {
          return;
        }
        const tag = node.tagName.toLowerCase();
        if (['strong', 'em', 'p', 'br', 'a'].includes(tag)) {
          const el = document.createElement(tag);
          if (tag === 'a') {
            const href = node.getAttribute('href') || '';
            if (/^(https?:\/\/|\/)/i.test(href)) {
              el.setAttribute('href', href);
            }
          }
          copy(node, el);
          to.append(el);
        } else {
          copy(node, to);
        }
      });
    };
    copy(doc.body.firstChild, out);
    return out;
  };

  // 1.2.0: the page's language, when the alert has an approved translation.
  const translate = (alert) => {
    const lang = (document.documentElement.lang || 'en').toLowerCase().split('-')[0];
    const row = alert.translations && (alert.translations[lang] || alert.translations[document.documentElement.lang]);
    if (!row) {
      return alert;
    }
    const out = Object.assign({}, alert, { lang });
    if (row.heading) {
      out.heading = row.heading;
    }
    if (row.text && row.text.replace(/<[^>]*>/g, '').trim()) {
      out.text = row.text;
    }
    if (alert.button && row.button) {
      out.button = Object.assign({}, alert.button, { title: row.button });
    }
    return out;
  };

  const build = (original) => {
    const alert = translate(original);
    const section = document.createElement('section');
    section.className = `mga__alert mga__alert--${alert.tone}`;
    section.dataset.mgaId = alert.id;
    section.dataset.mgaVersion = alert.version;
    if (alert.lang) {
      section.lang = alert.lang;
    }
    const icon = document.createElement('div');
    icon.className = 'mga__icon';
    icon.setAttribute('aria-hidden', 'true');
    // Icon markup made by www's server: a Font Awesome glyph only.
    icon.innerHTML = alert.icon_html || '';
    const body = document.createElement('div');
    body.className = 'mga__body';
    if (alert.heading) {
      const h = document.createElement('h2');
      h.className = 'mga__heading';
      h.id = `mga-${alert.id}`;
      h.textContent = alert.heading;
      body.append(h);
      section.setAttribute('aria-labelledby', h.id);
    } else {
      section.setAttribute('aria-label', Drupal.t('Alert'));
    }
    const text = safeText(alert.text);
    text.className = 'mga__text';
    body.append(text);
    if (alert.button && /^(https?:\/\/|\/)/i.test(alert.button.url)) {
      const a = document.createElement('a');
      a.className = 'mga__button';
      a.href = alert.button.url;
      a.textContent = alert.button.title;
      body.append(a);
    }
    section.append(icon, body);
    if (alert.dismissible) {
      const close = document.createElement('button');
      close.type = 'button';
      close.className = 'mga__close';
      close.dataset.mgaClose = '';
      close.setAttribute('aria-label', Drupal.t('Close this alert'));
      close.innerHTML = '<span aria-hidden="true">&times;</span>';
      section.append(close);
    }
    return section;
  };

  const tidy = (root) => {
    const list = closed();
    root.querySelectorAll('[data-mga-id]').forEach((el) => {
      const isClosed = !el.classList.contains('mga__alert--red') && String(list[el.dataset.mgaId]) === String(el.dataset.mgaVersion);
      el.hidden = isClosed;
    });
    root.hidden = !root.querySelector('[data-mga-id]:not([hidden]), [data-mga-notice]:not([hidden])');
  };

  /**
   * This site's own alerts (1.1.0), printed in the page by its server.
   */
  const siteAlerts = (root) => {
    try {
      const list = JSON.parse(root.dataset.mgaSite || '[]');
      return Array.isArray(list) ? list : [];
    } catch (e) {
      return [];
    }
  };

  /**
   * www's alerts and this site's: red, yellow, blue, green; within a color
   * www's first; at most three (as AlertData::merge()).
   */
  const TONES = { red: 0, yellow: 1, blue: 2, green: 3 };
  const merge = (global, site) => global
    .map((alert, i) => [alert, 0, i])
    .concat(site.map((alert, i) => [alert, 1, i]))
    .sort((a, b) => ((TONES[a[0].tone] ?? 2) - (TONES[b[0].tone] ?? 2)) || (a[1] - b[1]) || (a[2] - b[2]))
    .slice(0, 3)
    .map((item) => item[0]);

  Drupal.behaviors.meckGlobalAlerts = {
    attach(context) {
      once('meck-global-alerts', '[data-mga]', context).forEach((root) => {
        const notice = root.querySelector('[data-mga-notice]');
        if (notice && visit(NOTICE_KEY) === '1') {
          notice.hidden = true;
        }
        root.addEventListener('click', (event) => {
          if (notice && event.target.closest('[data-mga-english]')) {
            visit(ENGLISH_KEY, '*');
            return;
          }
          if (notice && event.target.closest('[data-mga-notice-close]')) {
            visit(NOTICE_KEY, '1');
            notice.hidden = true;
            tidy(root);
            return;
          }
          const button = event.target.closest('[data-mga-close]');
          if (!button) {
            return;
          }
          const alert = button.closest('[data-mga-id]');
          remember(alert.dataset.mgaId, alert.dataset.mgaVersion);
          tidy(root);
        });
        tidy(root);
        const feed = root.dataset.mgaFeed;
        if (!feed || !window.fetch) {
          return;
        }
        fetch(feed, { headers: { Accept: 'application/json' }, credentials: 'omit' })
          .then((response) => (response.ok ? response.json() : null))
          .then((data) => {
            if (!data || !Array.isArray(data.alerts)) {
              return;
            }
            root.replaceChildren(...merge(data.alerts, siteAlerts(root)).map(build), ...(notice ? [notice] : []));
            tidy(root);
          })
          .catch(() => {
            // www not reachable: keep the alerts this page was built with.
          });
      });
    },
  };
})(Drupal, once);

/**
 * 1.0.1 (Mike, Dec. 10, 2026): alerts below Drupal's fixed admin top bar.
 *
 * For signed-in editors (Layout Builder included) the top bar is fixed over
 * the top of the window and the page is pushed down by Drupal's measured
 * offset, but the alerts come first in the page, outside that, and sat under
 * the bar. They now start below the bar's real height (it can wrap to two
 * rows), and the page under them drops its own offset, so nothing is
 * covered and there is no extra gap. Visitors have no bar: nothing changes.
 */
(function (Drupal, once) {
  'use strict';

  Drupal.behaviors.meckGlobalAlertsTopBar = {
    attach(context) {
      once('mga-top-bar', 'body', context).forEach(() => {
        const bar = document.querySelector('.top-bar');
        const alerts = document.querySelector('body > .mga');
        if (!bar || !alerts) {
          return;
        }
        const canvas = document.querySelector('.dialog-off-canvas-main-canvas');
        const fit = () => {
          const fixed = getComputedStyle(bar).position === 'fixed' && !alerts.hidden;
          alerts.style.marginTop = fixed ? `${bar.offsetHeight}px` : '';
          if (canvas) {
            canvas.style.marginTop = fixed ? '0px' : '';
          }
        };
        fit();
        if ('ResizeObserver' in window) {
          new ResizeObserver(fit).observe(bar);
        }
        window.addEventListener('resize', fit);
      });
    },
  };
})(Drupal, once);

