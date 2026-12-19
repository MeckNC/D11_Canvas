/**
 * @file
 * "Save draft" beside Canvas's Review button (meck_canvas 0.17.0).
 *
 * Canvas keeps every change in a draft that only editors see, saved as
 * they work, until it is published. Editors asked for a button that says
 * so: "Save draft" waits for Canvas to finish saving, checks with the
 * server that the draft is stored, and confirms it with the time. Nothing
 * is published. The button sits outside Canvas's React app (in <body>),
 * placed beside the Review button, so Canvas's own buttons are untouched.
 */
(() => {
  if (window.meckSaveDraft) {
    return;
  }
  window.meckSaveDraft = true;

  // Count Canvas saves still in progress.
  let busy = 0;
  const realFetch = window.fetch.bind(window);
  window.fetch = (input, init = {}) => {
    const url = typeof input === 'string' ? input : (input && input.url) || '';
    const method = (init.method || (input && input.method) || 'GET').toUpperCase();
    const saving = method !== 'GET' && url.includes('/canvas/api/');
    if (!saving) {
      return realFetch(input, init);
    }
    busy += 1;
    return realFetch(input, init).finally(() => {
      busy = Math.max(0, busy - 1);
    });
  };

  const style = document.createElement('style');
  style.textContent = `
    .meck-save-draft { position: fixed; z-index: 1000; display: inline-flex; align-items: center; gap: .35rem; height: 32px; padding: 0 .85rem; border: 2px solid #283e79; border-radius: 6px; background: #fff; color: #283e79; font: 600 14px/1 system-ui, sans-serif; cursor: pointer; white-space: nowrap; }
    .meck-save-draft:hover:not(:disabled) { background: #f0f4fa; }
    .meck-save-draft:focus-visible { outline: 3px solid #2491ff; outline-offset: 2px; }
    .meck-save-draft:disabled { border-color: #c6cace; color: #71767a; cursor: default; }
    .meck-save-draft.is-saved { border-color: #2e7d32; color: #2e7d32; }
    .meck-save-draft-note { position: fixed; z-index: 1000; max-width: 22rem; padding: .6rem .8rem; border-radius: 6px; background: #1b1b1b; color: #fff; font: 14px/1.4 system-ui, sans-serif; box-shadow: 0 4px 12px rgba(0,0,0,.25); }
    .meck-save-draft-note[hidden] { display: none; }
  `;
  (document.head || document.documentElement).append(style);

  const button = document.createElement('button');
  button.type = 'button';
  button.className = 'meck-save-draft';
  button.textContent = 'Save draft';
  button.hidden = true;
  const note = document.createElement('div');
  note.className = 'meck-save-draft-note';
  note.setAttribute('role', 'status');
  note.hidden = true;
  // The script loads in <head>, before <body> exists.
  const attach = () => {
    if (!button.isConnected) {
      document.body.append(button, note);
    }
  };
  if (document.body) {
    attach();
  }
  else {
    document.addEventListener('DOMContentLoaded', attach);
  }

  // Canvas's Review button: "Review 2 changes" or "No changes".
  const review = () => [...document.querySelectorAll('button')].find((b) => b !== button && /^(Review \d+ changes?|No changes)$/.test(b.textContent.trim()));
  const time = () => {
    const d = new Date();
    let h = d.getHours();
    const m = d.getMinutes();
    const ap = h >= 12 ? 'p.m.' : 'a.m.';
    h = h % 12 || 12;
    return m ? `${h}:${String(m).padStart(2, '0')} ${ap}` : `${h} ${ap}`;
  };
  let savedAt = '';
  let hideNote = 0;

  const place = () => {
    if (!document.body) {
      return;
    }
    attach();
    const target = review();
    if (!target) {
      button.hidden = true;
      note.hidden = true;
      return;
    }
    // Sit left of the whole group of buttons around Review (language,
    // preview, Review), not on top of them.
    let group = target;
    for (let n = target.parentElement; n && n !== document.body; n = n.parentElement) {
      const box = n.getBoundingClientRect();
      if (box.width > window.innerWidth * 0.45) {
        break;
      }
      if (n.querySelectorAll('button').length >= 2) {
        group = n;
      }
    }
    const r = target.getBoundingClientRect();
    const left = Math.min(group.getBoundingClientRect().left, r.left);
    button.hidden = false;
    const width = button.offsetWidth;
    button.style.top = `${Math.round(r.top + (r.height - 32) / 2)}px`;
    button.style.left = `${Math.round(left - width - 12)}px`;
    note.style.top = `${Math.round(r.bottom + 8)}px`;
    note.style.right = `${Math.round(window.innerWidth - r.right)}px`;
    const changes = !/^No changes$/.test(target.textContent.trim());
    if (!button.classList.contains('is-working')) {
      button.disabled = !changes;
      if (!changes) {
        button.textContent = 'All saved';
        button.classList.remove('is-saved');
      }
      else if (!button.classList.contains('is-saved')) {
        button.textContent = 'Save draft';
      }
    }
  };

  const say = (text, ms = 8000) => {
    note.textContent = text;
    note.hidden = false;
    clearTimeout(hideNote);
    hideNote = setTimeout(() => { note.hidden = true; }, ms);
  };

  button.addEventListener('click', async () => {
    button.classList.add('is-working');
    button.classList.remove('is-saved');
    button.disabled = true;
    button.textContent = 'Saving…';
    // Let Canvas finish its last save (up to 15 seconds).
    for (let i = 0; i < 60 && busy > 0; i++) {
      await new Promise((r) => setTimeout(r, 250));
    }
    let ok = false;
    try {
      const response = await realFetch('/canvas/api/v0/auto-saves/pending', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
      ok = response.ok && busy === 0;
    }
    catch (e) {
      ok = false;
    }
    button.classList.remove('is-working');
    button.disabled = false;
    if (ok) {
      savedAt = time();
      button.textContent = 'Draft saved ✓';
      button.classList.add('is-saved');
      say(`Draft saved at ${savedAt.replace(/\.$/, '')}. Only editors can see it; visitors still see the published page. Publish it with "Review changes" when it is ready, or discard it there.`);
      setTimeout(() => { button.classList.remove('is-saved'); place(); }, 6000);
    }
    else {
      button.textContent = 'Save draft';
      say('The draft could not be confirmed. Check your connection, wait a moment and try again. Your changes are not lost.', 10000);
    }
  });

  setInterval(place, 400);
  window.addEventListener('resize', place);
})();
