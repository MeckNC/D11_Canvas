/**
 * @file
 * Canvas, looking and behaving more like Layout Builder Plus (0.35.0).
 *
 * Mike, Dec. 20, 2026:
 * - Icons: every component gets an icon (Picker::ICONS) in Canvas's library
 *   and in the "+ Add" picker, like LB+'s block tiles. The icon set is
 *   window.meckIcons, used by editor-plus.js too.
 * - The library is the block tray: it opens on its own the first time the
 *   editor loads, and its items drag onto the page (Canvas's own drag).
 * - The page fits the window: the preview opens scaled so the whole page
 *   width shows, instead of 100% scrolled to the middle with both sides cut
 *   off. It fits again when a side panel opens or closes, until the editor
 *   picks a zoom of their own.
 * - A simpler editor: Pages and Extensions are hidden for everyone without
 *   the developer tools (Code, Templates and Brand kit already are).
 * - An empty page says what to do, with "Add a section" and patterns.
 */
(() => {
  if (window.meckLbPlus) {
    return;
  }
  window.meckLbPlus = true;

  const t = (s, a) => (window.Drupal && Drupal.t ? Drupal.t(s, a) : s);
  const store = () => (window.drupalSettings && drupalSettings.canvas && drupalSettings.canvas.store) || null;
  const state = () => (store() ? store().getState() : null);

  // -------------------------------------------------------------------
  // Icons: 24 x 24 line drawings in the currentColor.
  // -------------------------------------------------------------------
  const svg = (body) => `<svg class="meck-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">${body}</svg>`;
  const ICONS = {
    full: svg('<rect x="2" y="6" width="20" height="12" rx="1"/><path d="M2 9h20"/>'),
    col1: svg('<rect x="4" y="4" width="16" height="16" rx="1.5"/><path d="M8 9h8M8 13h8M8 17h5"/>'),
    col2: svg('<rect x="3" y="4" width="18" height="16" rx="1.5"/><path d="M12 4v16"/>'),
    col3: svg('<rect x="2.5" y="4" width="19" height="16" rx="1.5"/><path d="M8.8 4v16M15.2 4v16"/>'),
    col4: svg('<rect x="2" y="4" width="20" height="16" rx="1.5"/><path d="M7 4v16M12 4v16M17 4v16"/>'),
    card: svg('<rect x="4" y="5" width="16" height="14" rx="2"/><path d="M8 10h8M8 14h5"/>'),
    cards: svg('<rect x="2.5" y="6" width="5.5" height="12" rx="1.2"/><rect x="9.25" y="6" width="5.5" height="12" rx="1.2"/><rect x="16" y="6" width="5.5" height="12" rx="1.2"/>'),
    text: svg('<path d="M4 6h16M4 10h16M4 14h16M4 18h10"/>'),
    heading: svg('<path d="M6 5v14M18 5v14M6 12h12"/>'),
    button: svg('<rect x="3" y="8" width="18" height="8" rx="4"/><path d="M9 12h6"/>'),
    link: svg('<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1"/><path d="M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>'),
    links: svg('<rect x="3" y="4" width="8" height="7" rx="1.2"/><rect x="13" y="4" width="8" height="7" rx="1.2"/><rect x="3" y="13" width="8" height="7" rx="1.2"/><rect x="13" y="13" width="8" height="7" rx="1.2"/>'),
    accordion: svg('<rect x="3" y="4" width="18" height="5" rx="1"/><rect x="3" y="11" width="18" height="9" rx="1"/><path d="m16 6 1.5 1L19 6"/>'),
    shared: svg('<circle cx="6" cy="12" r="2.5"/><circle cx="18" cy="6" r="2.5"/><circle cx="18" cy="18" r="2.5"/><path d="m8.2 10.8 7.6-3.6M8.2 13.2l7.6 3.6"/>'),
    tabs: svg('<path d="M3 20V8h6V5h6v3h6v12z"/><path d="M9 8h6"/>'),
    steps: svg('<circle cx="5" cy="6" r="2"/><circle cx="5" cy="18" r="2"/><path d="M10 6h10M10 18h10M5 8v8"/>'),
    table: svg('<rect x="3" y="5" width="18" height="14" rx="1"/><path d="M3 10h18M3 14.5h18M9 5v14"/>'),
    alert: svg('<path d="M12 3 2.5 20h19z"/><path d="M12 10v4M12 17h.01"/>'),
    stats: svg('<path d="M4 20V10M10 20V4M16 20v-7M21 20H3"/>'),
    doc: svg('<path d="M6 3h8l4 4v14H6z"/><path d="M14 3v4h4M9 12h6M9 16h6"/>'),
    hero: svg('<rect x="2" y="4" width="20" height="16" rx="1.5"/><path d="m2 16 6-5 5 4 3-2 6 5"/><path d="M6 8h6"/>'),
    image: svg('<rect x="3" y="5" width="18" height="14" rx="1.5"/><circle cx="9" cy="10" r="1.8"/><path d="m3 17 5-4 4 3 3-2 6 4"/>'),
    gallery: svg('<rect x="6" y="3" width="15" height="12" rx="1.2"/><path d="M3 7v12a2 2 0 0 0 2 2h12"/><path d="m6 12 4-3 3 2 3-2 5 4"/>'),
    video: svg('<rect x="2.5" y="5" width="19" height="14" rx="2"/><path d="m10 9 5 3-5 3z"/>'),
    map: svg('<path d="M12 21s-6.5-6-6.5-11a6.5 6.5 0 0 1 13 0C18.5 15 12 21 12 21z"/><circle cx="12" cy="10" r="2.3"/>'),
    news: svg('<path d="M4 5h13v14H5a1 1 0 0 1-1-1z"/><path d="M17 9h3v9a1 1 0 0 1-1 1h-2M7 9h7M7 12.5h7M7 16h4"/>'),
    calendar: svg('<rect x="3" y="5" width="18" height="16" rx="1.5"/><path d="M3 10h18M8 3v4M16 3v4M7.5 14h2M11 14h2M14.5 14h2"/>'),
    list: svg('<path d="M9 6h12M9 12h12M9 18h12"/><path d="M4 6h.01M4 12h.01M4 18h.01" stroke-width="2.6"/>'),
    people: svg('<circle cx="9" cy="8" r="3"/><path d="M3.5 19a5.5 5.5 0 0 1 11 0"/><circle cx="17" cy="9" r="2.3"/><path d="M15.5 14.2A4.5 4.5 0 0 1 21 18.5"/>'),
    clock: svg('<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>'),
    phone: svg('<path d="M5 3h4l2 5-2.5 1.5a11 11 0 0 0 6 6L16 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 5a2 2 0 0 1 2-2z"/>'),
    form: svg('<rect x="4" y="3" width="16" height="18" rx="1.5"/><path d="M8 8h8M8 12h8"/><rect x="8" y="15" width="5" height="3" rx="1"/>'),
    search: svg('<circle cx="11" cy="11" r="6.5"/><path d="m16 16 5 5"/>'),
    pattern: svg('<rect x="3" y="3" width="18" height="6" rx="1"/><rect x="3" y="11" width="8" height="10" rx="1"/><rect x="13" y="11" width="8" height="10" rx="1"/>'),
    block: svg('<rect x="4" y="4" width="16" height="16" rx="2"/>'),
  };
  window.meckIcons = ICONS;
  window.meckIcon = (key) => ICONS[key] || ICONS.block;

  // The picker's data (icons, and whether this user gets the simple editor),
  // shared with editor-plus.js's request.
  let dataPromise = null;
  const pickerData = () => {
    if (!dataPromise) {
      dataPromise = fetch('/meck-canvas/picker', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
        .then((r) => (r.ok ? r.json() : null)).catch(() => null);
    }
    return dataPromise;
  };

  // -------------------------------------------------------------------
  // Icons in Canvas's library: ours in place of Canvas's generic one.
  // -------------------------------------------------------------------
  async function libraryIcons() {
    const items = document.querySelectorAll('[role="listitem"][data-canvas-component-id]:not([data-meck-icon])');
    if (!items.length) {
      return;
    }
    const data = await pickerData();
    const icons = (data && data.icons) || {};
    items.forEach((li) => {
      li.setAttribute('data-meck-icon', '');
      const id = String(li.getAttribute('data-canvas-component-id')).split('@')[0];
      const old = li.querySelector('svg');
      if (!old || old.closest('button')) {
        return;
      }
      const span = document.createElement('span');
      span.className = 'meck-library-icon';
      span.innerHTML = window.meckIcon(icons[id]);
      old.replaceWith(span);
    });
  }

  // -------------------------------------------------------------------
  // The library is the block tray: open it once, when the editor first
  // loads with no side panel open.
  // -------------------------------------------------------------------
  let trayDone = false;
  function openTray() {
    if (trayDone || !state()) {
      return;
    }
    const pane = document.querySelector('[class*="_editorPane_"]');
    const button = document.querySelector('button[aria-label="Library"]');
    if (!pane || !button) {
      return;
    }
    trayDone = true;
    const panel = state().primaryPanel || {};
    if (!panel.activePanel || panel.isHidden) {
      button.click();
    }
  }

  // -------------------------------------------------------------------
  // Fit the page to the window.
  // -------------------------------------------------------------------
  let fitted = null;
  let userZoomed = false;
  let lastWidth = 0;
  // The middle of the page in the middle of the window, so that neither side
  // is under a panel. Canvas keeps its scroll position when the scale or the
  // panels change, which moved the page sideways (0.41.0).
  function center(pane) {
    const page = [...pane.querySelectorAll('iframe')].map((f) => f.getBoundingClientRect()).find((r) => r.width > 0);
    const room = pane.getBoundingClientRect();
    if (!page || page.width > pane.clientWidth) {
      return;
    }
    const off = page.left + page.width / 2 - (room.left + pane.clientWidth / 2);
    if (Math.abs(off) > 2) {
      pane.scrollLeft += off;
    }
  }
  function fit() {
    const s = state();
    const pane = document.querySelector('[class*="_editorPane_"]');
    if (!s || !pane || !s.ui || !s.ui.firstLoadComplete) {
      return;
    }
    const vp = s.ui.editorViewPort || {};
    // The editor chose a zoom: leave it alone from now on.
    if (fitted !== null && Math.abs((vp.scale || 1) - fitted) > 0.001) {
      userZoomed = true;
    }
    const width = pane.clientWidth;
    if (width < 200 || width === lastWidth) {
      return;
    }
    lastWidth = width;
    // Canvas changes the page and its scroll position a little later.
    [60, 350, 900].forEach((ms) => setTimeout(() => center(pane), ms));
    if (userZoomed) {
      return;
    }
    const page = s.ui.viewportWidth || 1920;
    const scale = Math.min(1, Math.max(0.25, (width - 32) / page));
    fitted = Math.round(scale * 1000) / 1000;
    store().dispatch({ type: 'ui/setEditorFrameViewPort', payload: { x: vp.x, y: vp.y, scale: fitted } });
  }

  // -------------------------------------------------------------------
  // A simpler editor for staff: no Pages or Extensions.
  // -------------------------------------------------------------------
  const SIMPLE_HIDE = ['Pages', 'Extensions'];
  let simple = null;
  async function simplify() {
    if (simple === null) {
      simple = false;
      const data = await pickerData();
      simple = !!(data && data.simple);
    }
    if (!simple) {
      return;
    }
    SIMPLE_HIDE.forEach((label) => {
      const b = document.querySelector(`button[aria-label="${label}"]:not([data-meck-hidden])`);
      if (b) {
        b.setAttribute('data-meck-hidden', '');
        b.hidden = true;
      }
    });
  }

  // -------------------------------------------------------------------
  // An empty page says what to do.
  // -------------------------------------------------------------------
  let empty = null;
  function drawEmptyPage() {
    const s = state();
    const pane = document.querySelector('[class*="_editorPane_"]');
    const lm = s && s.layoutModel && (s.layoutModel.present || s.layoutModel);
    const regions = lm && Array.isArray(lm.layout) ? lm.layout : null;
    // The page's own region: "canvas_slot_content" on pages built from a
    // content template (the only region then), "content" otherwise; other
    // regions are site parts.
    const index = !regions ? -1 : regions.length === 1 ? 0 : regions.findIndex((r) => r.id === 'canvas_slot_content' || r.id === 'content');
    const content = index >= 0 ? regions[index] : null;
    const isEmpty = !!(s && s.ui && s.ui.firstLoadComplete && content && !(content.components || []).length);
    if (!isEmpty || !pane) {
      if (empty) {
        empty.remove();
        empty = null;
      }
      return;
    }
    if (empty) {
      return;
    }
    empty = document.createElement('div');
    empty.className = 'meck-empty-page';
    empty.setAttribute('role', 'region');
    empty.setAttribute('aria-label', t('Empty page'));
    const h = document.createElement('h2');
    h.textContent = t('This page has no sections yet');
    const p = document.createElement('p');
    p.textContent = t('Start with a section, then add text, photos and cards inside it. Or drag a component from the library on the left onto the page.');
    const add = document.createElement('button');
    add.type = 'button';
    add.className = 'meck-empty-page__add';
    add.innerHTML = `${window.meckIcon('col1')}<span>${t('Add a section')}</span>`;
    add.addEventListener('click', () => {
      const api = window.meckEditorPlusApi;
      if (api && api.openPicker) {
        api.openPicker({ to: [index, 0], inSlot: false, label: t('Add the first section') });
      }
    });
    empty.append(h, p, add);
    pane.appendChild(empty);
  }

  // -------------------------------------------------------------------
  // Start.
  // -------------------------------------------------------------------
  const failed = [];
  function tick() {
    if (!store()) {
      return;
    }
    [openTray, fit, simplify, drawEmptyPage, libraryIcons].forEach((fn, i) => {
      try {
        const r = fn();
        if (r && r.catch) {
          r.catch(() => {});
        }
      }
      catch (e) {
        if (!failed[i]) {
          failed[i] = true;
          console.warn('Meck LB+ helper skipped:', e);
        }
      }
    });
  }
  const start = () => setInterval(tick, 300);
  if (document.body) {
    start();
  }
  else {
    document.addEventListener('DOMContentLoaded', start);
  }
})();
