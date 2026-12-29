/**
 * @file
 * "Save draft" and "Undo changes" beside Canvas's Review button
 * (meck_canvas 0.18.0).
 *
 * Canvas stores each edit at once as a working copy (its preview needs
 * that). Editors choose what is kept:
 * - "Save draft" keeps the working copy as the saved draft. It is greyed
 *   out ("Draft saved") until something changes again.
 * - "Undo changes" drops everything since the last saved draft (or, with
 *   none, since the published page) and reloads the editor.
 * - Leaving the editor with unsaved changes asks first; opening it with
 *   unsaved changes from before offers to keep or undo them.
 * Publishing is unchanged (Canvas's Review button). The buttons sit outside
 * Canvas's React app (in <body>), placed beside the Review button.
 * Server side: \Drupal\meck_canvas\Controller\DraftController.
 */
(() => {
  if (window.meckSaveDraft) {
    return;
  }
  window.meckSaveDraft = true;

  const entityPath = () => {
    const m = /\/canvas\/(?:editor|preview)\/([a-z_]+)\/(\d+)/.exec(window.location.pathname);
    return m ? `/meck-canvas/draft/${m[1]}/${m[2]}` : null;
  };

  // Count Canvas saves in progress; any Canvas write means unsaved changes.
  let busy = 0;
  let unsaved = false;
  let checked = false;
  let published = false;
  // When the editor last typed, clicked or dropped something: a write right
  // after that is an edit, and the buttons need not wait for the server.
  let acted = 0;
  ['input', 'pointerup', 'drop', 'keydown'].forEach((type) => document.addEventListener(type, (event) => {
    if (event.isTrusted && !(event.target instanceof Element && event.target.closest('.meck-draft-btn, .meck-draft-note'))) {
      acted = Date.now();
    }
  }, true));
  const realFetch = window.fetch.bind(window);
  window.fetch = (input, init = {}) => {
    const url = typeof input === 'string' ? input : (input && input.url) || '';
    const method = (init.method || (input && input.method) || 'GET').toUpperCase();
    const write = method !== 'GET' && url.includes('/canvas/api/') && !url.includes('/auto-saves/publish');
    const publish = method !== 'GET' && url.includes('/auto-saves/publish');
    if (!write && !publish) {
      return realFetch(input, init);
    }
    busy += 1;
    if (write && !unsaved && /\/(layout|form)\//.test(url) && Date.now() - acted < 3000) {
      unsaved = true;
      published = false;
      place();
    }
    return realFetch(input, init).then((response) => {
      if (write && response.ok) {
        // Ask the server whether this differs from the saved draft (an edit
        // put back the way it was is not a change).
        clearTimeout(window.meckDraftCheck);
        window.meckDraftCheck = setTimeout(() => { refresh(); }, 250);
      }
      if (publish && response.ok) {
        // Published: nothing is waiting, nothing to undo.
        unsaved = false;
        savedTime = 0;
        published = true;
        place();
        setTimeout(refresh, 500);
      }
      return response;
    }).finally(() => {
      busy = Math.max(0, busy - 1);
    });
  };

  let token = null;
  const csrf = async () => {
    if (!token) {
      token = await (await realFetch('/session/token', { credentials: 'same-origin' })).text();
    }
    return token;
  };
  const api = async (suffix = '', method = 'GET') => {
    const base = entityPath();
    if (!base) {
      return null;
    }
    const headers = { Accept: 'application/json' };
    if (method !== 'GET') {
      headers['X-CSRF-Token'] = await csrf();
    }
    const response = await realFetch(base + suffix, { method, credentials: 'same-origin', headers });
    return response.ok ? response.json() : null;
  };

  const style = document.createElement('style');
  style.textContent = `
    .meck-draft-btn { position: fixed; z-index: 1000; display: inline-flex; align-items: center; height: 32px; padding: 0 .85rem; border: 2px solid #283e79; border-radius: 6px; background: #fff; color: #283e79; font: 600 14px/1 system-ui, sans-serif; cursor: pointer; white-space: nowrap; }
    .meck-draft-btn[hidden] { display: none; }
    .meck-draft-btn:hover:not(:disabled) { background: #f0f4fa; }
    .meck-draft-btn:focus-visible { outline: 3px solid #2491ff; outline-offset: 2px; }
    .meck-draft-btn[data-overflow] { display: none !important; }
    .meck-draft-btn:disabled { border-color: #c6cace; color: #71767a; background: #f7f7f7; cursor: default; }
    .meck-draft-btn--undo { border-color: #b50909; color: #b50909; }
    .meck-draft-btn--close { text-decoration: none; }
    .meck-draft-note { position: fixed; z-index: 1000; max-width: 24rem; padding: .7rem .85rem; border-radius: 6px; background: #1b1b1b; color: #fff; font: 14px/1.4 system-ui, sans-serif; box-shadow: 0 4px 12px rgba(0,0,0,.25); }
    .meck-draft-note[hidden] { display: none; }
    .meck-draft-note button { margin: .5rem .5rem 0 0; padding: .3rem .7rem; border: 0; border-radius: 4px; font: 600 13px system-ui, sans-serif; cursor: pointer; }
  `;
  (document.head || document.documentElement).append(style);

  const save = document.createElement('button');
  save.type = 'button';
  save.className = 'meck-draft-btn';
  save.textContent = 'Save draft';
  save.hidden = true;
  const undo = document.createElement('button');
  undo.type = 'button';
  undo.className = 'meck-draft-btn meck-draft-btn--undo';
  undo.textContent = 'Undo';
  undo.title = 'Undo the changes since the last saved draft';
  undo.setAttribute('aria-label', 'Undo the changes since the last saved draft');
  undo.hidden = true;
  // "Close": back to the page as visitors see it (0.18.2).
  const close = document.createElement('a');
  close.className = 'meck-draft-btn meck-draft-btn--close';
  close.textContent = 'Close';
  close.title = 'Close the editor and view the page';
  close.hidden = true;
  const note = document.createElement('div');
  note.className = 'meck-draft-note';
  note.setAttribute('role', 'status');
  note.hidden = true;
  const attach = () => {
    if (!save.isConnected && document.body) {
      document.body.append(close, undo, save, note);
    }
  };

  const review = () => [...document.querySelectorAll('button')].find((b) => b !== save && b !== undo && /^(Review \d+ changes?|No changes)$/.test(b.textContent.trim()));
  const reviewName = () => {
    const button = review();
    return button && /^Review/.test(button.textContent.trim()) ? button.textContent.trim() : 'Review';
  };
  const clock = (seconds) => {
    const d = seconds ? new Date(seconds * 1000) : new Date();
    let h = d.getHours();
    const m = d.getMinutes();
    const ap = h >= 12 ? 'p.m.' : 'a.m.';
    h = h % 12 || 12;
    return m ? `${h}:${String(m).padStart(2, '0')} ${ap}` : `${h} ${ap}`;
  };
  let savedTime = 0;
  let hideNote = 0;
  const say = (html, ms = 8000) => {
    note.innerHTML = '';
    if (typeof html === 'string') {
      note.textContent = html;
    }
    else {
      note.append(...html);
    }
    note.hidden = false;
    clearTimeout(hideNote);
    if (ms) {
      hideNote = setTimeout(() => { note.hidden = true; }, ms);
    }
  };

  const place = () => {
    attach();
    const target = review();
    if (!target || !document.body) {
      save.hidden = undo.hidden = true;
      return;
    }
    let group = target;
    for (let n = target.parentElement; n && n !== document.body; n = n.parentElement) {
      if (n.getBoundingClientRect().width > window.innerWidth * 0.45) {
        break;
      }
      if (n.querySelectorAll('button').length >= 2) {
        group = n;
      }
    }
    const r = target.getBoundingClientRect();
    const left = Math.min(group.getBoundingClientRect().left, r.left);
    // Close sits after Canvas's Redo button, on the left.
    // In Preview there is no Redo: there it sits after the width control.
    const m = /\/canvas\/(editor|preview)\/([a-z_]+)\/(\d+)/.exec(window.location.pathname);
    let after = document.querySelector('button[aria-label="Redo"]');
    if (!after && m && m[1] === 'preview') {
      after = [...document.querySelectorAll('[class*="_previewLeft_"] button, [class*="_previewLeft_"] [role="combobox"]')].pop() || null;
    }
    // Preview draws its controls a moment later. Until then there is no place
    // beside them, and the old place is on top of them.
    if (!after && m && m[1] === 'preview') {
      close.hidden = true;
    }
    if (after && m) {
      const rr = after.getBoundingClientRect();
      close.href = m[2] === 'node' ? `/node/${m[3]}` : `/${m[2].replace(/_/g, '-')}/${m[3]}`;
      close.hidden = false;
      close.style.top = `${Math.round(rr.top + (rr.height - 32) / 2)}px`;
      close.style.left = `${Math.round(rr.right + 12)}px`;
    }
    if (!save.classList.contains('is-working')) {
      const changes = !/^No changes$/.test(target.textContent.trim());
      if (unsaved) {
        save.disabled = false;
        save.textContent = 'Save draft';
        save.hidden = false;
      }
      else {
        save.disabled = true;
        save.textContent = `Draft saved${savedTime ? ` ${clock(savedTime)}` : ''}`;
        // Nothing waiting (published or never changed): Canvas's own "No
        // changes" says it; no second grey button.
        save.hidden = !changes;
      }
    }
    undo.hidden = !unsaved || published;

    // 0.19.1: never cover Canvas's own top bar (page title, Changed badge).
    // In the top bar when there is room left of the language and Review
    // buttons; otherwise in the empty space under Review, right of the
    // panel tabs.
    let limit = close.hidden ? 0 : close.getBoundingClientRect().right;
    document.querySelectorAll('button, a, span').forEach((el) => {
      if (el === save || el === undo || el === close || save.contains(el) || undo.contains(el)) {
        return;
      }
      const b = el.getBoundingClientRect();
      if (b.width > 0 && b.height >= 12 && b.top < 44 && b.bottom < 56 && b.right <= left - 2 && b.width < window.innerWidth * 0.4) {
        limit = Math.max(limit, b.right);
      }
    });
    // 0.23.2: measure with the buttons shown. Measuring them while hidden
    // (width 0) made them fit, show, then not fit again: they blinked every
    // 0.4 seconds. This all happens before the browser paints.
    delete save.dataset.overflow;
    delete undo.dataset.overflow;
    const widths = (save.hidden ? 0 : save.offsetWidth) + (undo.hidden ? 0 : undo.offsetWidth + 8);
    const room = left - 12 - (limit + 12);
    let rowTop;
    let rowRight;
    if (widths <= room) {
      rowTop = Math.round(r.top + (r.height - 32) / 2);
      rowRight = left - 12;
    }
    else {
      // 0.23.1: no room in the top bar. The buttons at the bottom of the
      // right panel's tabs (panel-save.js) take over, so these hide instead
      // of covering the panel tabs. They stay in the page for those buttons
      // to press.
      rowTop = Math.round(r.bottom + 10);
      rowRight = r.right;
      save.dataset.overflow = '1';
      undo.dataset.overflow = '1';
    }
    save.style.top = `${rowTop}px`;
    save.style.left = `${Math.round(rowRight - save.offsetWidth)}px`;
    undo.style.top = `${rowTop}px`;
    undo.style.left = `${Math.round(rowRight - (save.hidden ? 0 : save.offsetWidth + 8) - undo.offsetWidth)}px`;
    note.style.top = `${Math.round(Math.max(r.bottom, rowTop + 32) + 8)}px`;
    note.style.right = `${Math.round(window.innerWidth - r.right)}px`;
  };

  const refresh = async () => {
    try {
      const status = await api();
      if (status) {
        unsaved = status.unsaved;
        published = !status.draft;
        savedTime = status.savedTime || 0;
      }
    }
    catch (e) {
      // Keep the last known state.
    }
    place();
    return null;
  };

  // 0.33.2: confirm in the panel, not with a browser dialog: the first
  // click asks, a second click within 8 seconds undoes.
  let armed = 0;
  let undoLabel = '';
  const disarm = () => {
    armed = 0;
    if (undoLabel) {
      undo.textContent = undoLabel;
    }
    undo.classList.remove('is-armed');
  };
  const doUndo = async () => {
    const back = savedTime ? `the draft saved at ${clock(savedTime)}` : 'the published page';
    if (!armed) {
      undoLabel = undoLabel || undo.textContent;
      armed = window.setTimeout(disarm, 8000);
      undo.textContent = 'Click again to undo';
      undo.classList.add('is-armed');
      say(`This undoes every change since ${back}, and cannot be undone. Click "Click again to undo" to go ahead.`, 8000);
      return;
    }
    window.clearTimeout(armed);
    disarm();
    undo.disabled = true;
    const result = await api('/undo', 'POST');
    if (result && result.ok) {
      unsaved = false;
      window.removeEventListener('beforeunload', leave);
      window.location.reload();
    }
    else {
      undo.disabled = false;
      say('The changes could not be undone. Try again in a moment.');
    }
  };

  save.addEventListener('click', async () => {
    save.classList.add('is-working');
    save.disabled = true;
    save.textContent = 'Saving…';
    for (let i = 0; i < 60 && busy > 0; i++) {
      await new Promise((r) => setTimeout(r, 250));
    }
    const result = await api('/save', 'POST').catch(() => null);
    save.classList.remove('is-working');
    if (result && result.ok) {
      unsaved = false;
      savedTime = result.savedTime || Math.floor(Date.now() / 1000);
      document.dispatchEvent(new CustomEvent('meck-draft-saved'));
      const online = /\bPublished\b|\bChanged\b/.test([...document.querySelectorAll('[class*="Badge"]')].filter((b) => b.getBoundingClientRect().top < 60).map((b) => b.textContent).join(' '));
      say(`Draft saved at ${clock(savedTime).replace(/\.$/, '')}. Only editors can see it; ${online ? 'visitors still see the published page' : 'visitors cannot see this page yet'}. Publish it with "${reviewName()}" at the top right when it is ready.`);
    }
    else {
      say('The draft could not be saved. Check your connection and try again. Your changes are still here.', 10000);
    }
    place();
  });
  undo.addEventListener('click', doUndo);

  // Leaving with unsaved changes asks first.
  // Not when the publishing checks open the editor again: nothing is lost then,
  // and staying would keep the old words on the screen.
  const leave = (event) => {
    if (unsaved && !window.meckReopening) {
      event.preventDefault();
      event.returnValue = '';
    }
  };
  window.addEventListener('beforeunload', leave);

  // Opening the editor with unsaved changes from before: keep or undo.
  const firstCheck = async () => {
    if (checked || !entityPath() || !review()) {
      return;
    }
    checked = true;
    await refresh();
    if (unsaved) {
      const keep = document.createElement('button');
      keep.type = 'button';
      keep.textContent = 'Keep them';
      keep.addEventListener('click', () => { note.hidden = true; });
      const drop = document.createElement('button');
      drop.type = 'button';
      drop.textContent = 'Undo them';
      drop.addEventListener('click', () => { note.hidden = true; doUndo(); });
      const text = document.createElement('div');
      text.textContent = `This page has changes that were not saved as a draft${savedTime ? ` (last draft saved ${clock(savedTime)})` : ''}.`;
      say([text, keep, drop], 0);
      // Working on means keeping them ("Undo changes" is still there). The
      // note must not cover the settings or the Review list.
      const path = window.location.pathname;
      const away = () => {
        if (!note.contains(text)) {
          stop();
        }
        else if (window.location.pathname !== path || !unsaved) {
          note.hidden = true;
          stop();
        }
      };
      const typed = (event) => {
        if (event.isTrusted && !note.contains(event.target)) {
          if (note.contains(text)) {
            note.hidden = true;
          }
          stop();
        }
      };
      const timer = setInterval(away, 500);
      function stop() {
        clearInterval(timer);
        document.removeEventListener('input', typed, true);
        document.removeEventListener('pointerdown', typed, true);
      }
      document.addEventListener('input', typed, true);
      document.addEventListener('pointerdown', typed, true);
    }
  };

  // The width control of Preview grows while it loads: follow it closely.
  let shownAt = '';
  let until = 0;
  setInterval(() => {
    if (shownAt !== window.location.pathname) {
      shownAt = window.location.pathname;
      until = Date.now() + 6000;
    }
    if (Date.now() < until && shownAt.includes('/canvas/preview/')) {
      place();
    }
  }, 60);
  setInterval(() => { place(); firstCheck(); }, 400);
  window.addEventListener('resize', place);
})();
