/**
 * @file
 * The site menu inside Canvas (meck_canvas 0.19.0).
 *
 * A "Site menu" button at the bottom of Canvas's left bar opens a panel
 * with the same sections as the Gin sidebar (core Navigation), read from
 * /meck-canvas/site-menu with the editor's access. Links open in the same
 * tab; leaving with unsaved changes still asks first (save-draft.js).
 * The panel sits outside Canvas's React app (in <body>).
 */
(() => {
  if (window.meckSiteMenu) {
    return;
  }
  window.meckSiteMenu = true;

  const css = document.createElement('style');
  css.textContent = `
    .meck-site-menu-toggle { position: fixed; left: 6px; bottom: 56px; z-index: 1001; width: 36px; height: 36px; display: grid; place-items: center; border: 0; border-radius: 8px; background: transparent; color: #001e62; cursor: pointer; }
    .meck-site-menu-toggle:hover, .meck-site-menu-toggle[aria-expanded="true"] { background: #e6ebf5; }
    .meck-site-menu-toggle:focus-visible { outline: 3px solid #2491ff; outline-offset: 2px; }
    .meck-site-menu-toggle svg { width: 20px; height: 20px; }
    .meck-site-menu { position: fixed; top: 0; bottom: 0; left: 48px; z-index: 1001; width: 280px; overflow: auto; padding: 12px 0 24px; background: #fff; border-right: 1px solid #d8e0f0; box-shadow: 4px 0 16px rgba(0,30,98,.12); font: 14px/1.4 system-ui, sans-serif; color: #1b1b1b; }
    .meck-site-menu[hidden] { display: none; }
    .meck-site-menu h2 { margin: 0 16px 8px; font-size: 13px; font-weight: 700; color: #001e62; text-transform: none; }
    .meck-site-menu details { border-top: 1px solid #eef1f7; }
    .meck-site-menu summary { padding: 8px 16px; font-weight: 600; cursor: pointer; list-style: none; display: flex; justify-content: space-between; }
    .meck-site-menu summary::-webkit-details-marker { display: none; }
    .meck-site-menu summary::after { content: "›"; transition: transform .15s; }
    .meck-site-menu details[open] summary::after { transform: rotate(90deg); }
    .meck-site-menu a { display: block; padding: 6px 16px 6px 28px; color: #001e62; text-decoration: none; }
    .meck-site-menu a.meck-site-menu__top { padding-left: 16px; font-weight: 600; border-top: 1px solid #eef1f7; }
    .meck-site-menu a:hover { background: #f4f6fb; text-decoration: underline; }
    .meck-site-menu a:focus-visible, .meck-site-menu summary:focus-visible { outline: 3px solid #2491ff; outline-offset: -3px; }
    .meck-site-menu__account { margin-top: 12px; border-top: 1px solid #d8e0f0; padding-top: 8px; }
    @media (prefers-reduced-motion: reduce) { .meck-site-menu summary::after { transition: none; } }
  `;
  (document.head || document.documentElement).append(css);

  const toggle = document.createElement('button');
  toggle.type = 'button';
  toggle.className = 'meck-site-menu-toggle';
  toggle.setAttribute('aria-expanded', 'false');
  toggle.setAttribute('aria-controls', 'meck-site-menu');
  toggle.setAttribute('aria-label', 'Site menu');
  toggle.title = 'Site menu';
  toggle.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 6h16M4 12h16M4 18h16"/></svg>';
  const panel = document.createElement('nav');
  panel.className = 'meck-site-menu';
  panel.id = 'meck-site-menu';
  panel.setAttribute('aria-label', 'Site menu');
  panel.hidden = true;

  let loaded = false;
  const el = (tag, props = {}, text = '') => Object.assign(document.createElement(tag), props, text ? { textContent: text } : {});
  const load = async () => {
    if (loaded) {
      return;
    }
    loaded = true;
    panel.append(el('h2', {}, 'Site menu'));
    try {
      const data = await (await fetch('/meck-canvas/site-menu', { credentials: 'same-origin', headers: { Accept: 'application/json' } })).json();
      (data.sections || []).forEach((section) => {
        if (!section.children.length) {
          panel.append(el('a', { href: section.url, className: 'meck-site-menu__top', title: section.description || '' }, section.title));
          return;
        }
        const box = el('details');
        box.append(el('summary', {}, section.title));
        box.append(el('a', { href: section.url }, `${section.title} overview`));
        section.children.forEach((link) => box.append(el('a', { href: link.url, title: link.description || '' }, link.title)));
        panel.append(box);
      });
      if (data.account) {
        const account = el('div', { className: 'meck-site-menu__account' });
        account.append(el('a', { href: data.account.url, className: 'meck-site-menu__top' }, `My account (${data.account.name})`));
        panel.append(account);
      }
    }
    catch (e) {
      panel.append(el('p', { style: 'padding: 0 16px' }, 'The menu could not be loaded. Use Close to leave the editor.'));
    }
  };
  const open = async (show) => {
    panel.hidden = !show;
    toggle.setAttribute('aria-expanded', show ? 'true' : 'false');
    if (show) {
      await load();
      panel.querySelector('summary, a')?.focus();
    }
  };
  toggle.addEventListener('click', () => open(panel.hidden));
  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && !panel.hidden) {
      open(false);
      toggle.focus();
    }
  });
  document.addEventListener('click', (event) => {
    if (!panel.hidden && !panel.contains(event.target) && !toggle.contains(event.target)) {
      open(false);
    }
  });

  const attach = () => {
    if (document.body && !toggle.isConnected) {
      document.body.append(toggle, panel);
    }
  };
  if (document.body) {
    attach();
  }
  else {
    document.addEventListener('DOMContentLoaded', attach);
  }
})();
