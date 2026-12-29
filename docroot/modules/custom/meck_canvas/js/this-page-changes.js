/**
 * @file
 * "Unpublished changes" lists only the page being edited (0.20.0).
 *
 * Canvas's review panel lists every page on the site with unpublished
 * changes, and "Publish" sends every checked one live. This narrows the
 * pending list Canvas loads to the page in the editor, so the panel, its
 * error list, the "Review N changes" count and Publish cover only that page.
 * Shared items (page regions, templates, components: config with text IDs)
 * always stay, since they go live with the page. A "Show all pages" link at
 * the bottom of the panel switches back to the whole site; the choice is
 * kept in this browser. The server publishes only what the panel sends.
 */
(() => {
  const KEY = 'meckCanvasAllChanges';
  const all = () => {
    try {
      return window.localStorage.getItem(KEY) === '1';
    }
    catch (e) {
      return false;
    }
  };
  const remember = (on) => {
    try {
      window.localStorage.setItem(KEY, on ? '1' : '0');
    }
    catch (e) {
      // Private browsing: the choice lasts until the page reloads.
    }
    window.meckCanvasAll = on;
  };
  // The page being edited, also in Preview (0.41.0). While Canvas goes from one
  // to the other, it is still the last page.
  let last = null;
  const current = () => {
    const path = window.location.pathname;
    const m = /\/canvas\/(?:editor|preview)\/([a-z_]+)\/(\d+)/.exec(path);
    if (m) {
      last = { type: m[1], id: m[2] };
    }
    else if (!/\/canvas\/?(?:editor|preview)?\/?$/.test(path)) {
      last = null;
    }
    return last;
  };
  let hidden = 0;
  let lastAll = null;

  const realFetch = window.fetch.bind(window);
  window.fetch = (input, init = {}) => {
    const url = typeof input === 'string' ? input : (input && input.url) || '';
    const method = (init.method || (input && input.method) || 'GET').toUpperCase();
    if (method !== 'GET' || !/\/canvas\/api\/v0\/auto-saves\/pending(\?|$)/.test(url)) {
      return realFetch(input, init);
    }
    return realFetch(input, init).then(async (response) => {
      const page = current();
      const showAll = window.meckCanvasAll ?? all();
      if (!response.ok || !page) {
        hidden = 0;
        return response;
      }
      let body;
      try {
        body = await response.clone().json();
      }
      catch (e) {
        return response;
      }
      const list = body && typeof body === 'object' && body.data && typeof body.data === 'object' ? body.data : body;
      let others = 0;
      Object.keys(list || {}).forEach((key) => {
        const item = list[key] || {};
        const id = String(item.entity_id ?? '');
        // Content (numeric IDs) for another page: hide. Config: keep.
        if (/^\d+$/.test(id) && !(item.entity_type === page.type && id === page.id)) {
          others += 1;
          if (!showAll) {
            delete list[key];
          }
        }
      });
      hidden = others;
      lastAll = showAll;
      label();
      if (showAll) {
        return response;
      }
      const headers = new Headers(response.headers);
      headers.delete('content-length');
      return new Response(JSON.stringify(body), { status: response.status, statusText: response.statusText, headers });
    });
  };

  // The switch at the bottom of the panel.
  function label() {
    const dialog = [...document.querySelectorAll('[role="dialog"]')].find((d) => /Unpublished changes/.test(d.textContent || ''));
    if (!dialog) {
      return;
    }
    let bar = dialog.querySelector('.meck-changes-scope');
    if (!bar) {
      bar = document.createElement('p');
      bar.className = 'meck-changes-scope';
      bar.setAttribute('aria-live', 'polite');
      dialog.appendChild(bar);
    }
    const showAll = lastAll ?? window.meckCanvasAll ?? all();
    const text = showAll
      ? 'Showing every page with unpublished changes. '
      : (hidden ? `Showing this page only (${hidden} other page${hidden === 1 ? '' : 's'} with unpublished changes). ` : 'Showing this page only. ');
    const want = text + (showAll ? 'This page only' : 'Show all pages');
    if (bar.dataset.text === want) {
      return;
    }
    bar.dataset.text = want;
    bar.textContent = text;
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'meck-changes-scope__toggle';
    button.textContent = showAll ? 'This page only' : 'Show all pages';
    button.addEventListener('click', () => {
      remember(!showAll);
      lastAll = !showAll;
      bar.dataset.text = '';
      label();
      // Canvas reloads the list when the window regains focus.
      window.dispatchEvent(new Event('focus'));
      document.dispatchEvent(new Event('visibilitychange'));
    });
    bar.appendChild(button);
  }

  const start = () => {
    new MutationObserver(() => label()).observe(document.body, { childList: true, subtree: true });
  };
  if (document.body) {
    start();
  }
  else {
    document.addEventListener('DOMContentLoaded', start);
  }
})();
