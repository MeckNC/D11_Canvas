/**
 * @file
 * Canvas: the two publishing checks in the top bar.
 *
 * The chip shows both approvals for what is on the screen now: any edit makes
 * it "Not checked" again. Its panel lists what to fix and runs the checks.
 * When the checks have changed something, the editor is opened again, because
 * the changes are in the working copy on the server.
 */
(() => {
  if (window.meckPublishChecks) {
    return;
  }
  window.meckPublishChecks = true;
  const realFetch = window.fetch.bind(window);
  const REOPEN = 'meckChecksReopen';
  let nid = null;
  let state = null;
  let open = false;
  let held = false;
  let timer = null;

  const pageId = () => (/\/canvas\/editor\/node\/(\d+)/.exec(window.location.pathname) || [])[1] || null;

  const style = document.createElement('style');
  style.textContent = `
    .meck-checks-chip { position: fixed; z-index: 1000; box-sizing: border-box; display: inline-flex; align-items: center; gap: .6rem; height: 32px; padding: 0 .75rem; border: 1px solid #71767a; border-radius: 6px; background: #fff; color: #1b1b1b; font: 600 13px/1 system-ui, sans-serif; cursor: pointer; white-space: nowrap; }
    .meck-checks-chip:hover { background: #f0f4fa; }
    .meck-checks-chip:focus-visible, .meck-checks-panel button:focus-visible, .meck-checks-panel a:focus-visible { outline: 3px solid #2491ff; outline-offset: 2px; }
    .meck-checks-chip[hidden] { display: none; }
    .meck-checks-mark { display: inline-flex; align-items: center; gap: .3rem; }
    .meck-checks-mark b { display: inline-grid; place-items: center; width: 18px; height: 18px; border-radius: 50%; background: #565c65; color: #fff; font-size: 12px; line-height: 1; }
    .meck-checks-mark[data-state="pass"] b { background: #216e1f; }
    .meck-checks-mark[data-state="fail"] b { background: #b50909; }
    .meck-checks-mark[data-state="busy"] b { background: #283e79; }
    .meck-checks-chip--short .meck-checks-word { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
    .meck-checks-panel { position: fixed; z-index: 1001; box-sizing: border-box; width: min(26rem, calc(100vw - 1rem)); max-height: calc(100vh - 5rem); overflow: auto; padding: 1rem 1.1rem; border: 2px solid #283e79; border-radius: 8px; background: #fff; color: #1b1b1b; font: 14px/1.45 system-ui, sans-serif; text-align: left; box-shadow: 0 6px 24px rgba(0,0,0,.3); }
    .meck-checks-panel h2 { margin: 0 0 .4rem; font-size: 16px; line-height: 1.3; }
    .meck-checks-panel h3 { display: flex; justify-content: space-between; gap: .5rem; margin: .8rem 0 .2rem; font-size: 14px; }
    .meck-checks-panel h3 span[data-state="pass"] { color: #216e1f; }
    .meck-checks-panel h3 span[data-state="fail"] { color: #b50909; }
    .meck-checks-panel p { margin: 0 0 .5rem; }
    .meck-checks-panel ul { margin: .2rem 0 .5rem; padding-left: 1.2rem; list-style: disc; }
    .meck-checks-panel li { margin: 0 0 .35rem; overflow-wrap: anywhere; }
    .meck-checks-panel li small { display: block; color: #565c65; font-size: 13px; }
    .meck-checks-panel__actions { display: flex; flex-wrap: wrap; gap: .5rem; margin-top: .9rem; }
    .meck-checks-panel__actions button, .meck-checks-panel__actions a { padding: .5rem .9rem; border: 2px solid #283e79; border-radius: 6px; background: #fff; color: #283e79; font: 600 14px/1.2 system-ui, sans-serif; text-decoration: none; cursor: pointer; }
    .meck-checks-panel__actions .is-main { background: #283e79; color: #fff; }
    .meck-checks-panel__actions button:disabled { opacity: .6; cursor: default; }
  `;
  (document.head || document.documentElement).append(style);

  const el = (tag, text, attributes = {}) => {
    const node = document.createElement(tag);
    if (text) {
      node.textContent = text;
    }
    Object.entries(attributes).forEach(([key, value]) => node.setAttribute(key, value));
    return node;
  };
  const chip = el('button', '', { type: 'button', class: 'meck-checks-chip', 'aria-expanded': 'false', 'aria-controls': 'meck-checks-panel', hidden: '' });
  const panel = el('div', '', { class: 'meck-checks-panel', id: 'meck-checks-panel', role: 'dialog', 'aria-label': 'Publishing checks', tabindex: '-1' });
  const live = el('div', '', { 'aria-live': 'polite', style: 'position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%)' });

  const mark = (check) => {
    if (state.busy) {
      return ['busy', '…', 'checking'];
    }
    if (state.live) {
      return ['pass', '✓', 'live, no changes'];
    }
    if (state.override) {
      return ['none', '!', 'let through'];
    }
    if (check.pass === null) {
      return ['none', '–', 'not checked'];
    }
    return check.pass ? ['pass', '✓', 'approved'] : ['fail', '✕', 'not approved'];
  };
  const passed = () => state.override || Object.values(state.checks).every((c) => c.pass);

  function drawChip() {
    chip.hidden = !state || !state.on;
    if (chip.hidden) {
      return;
    }
    chip.replaceChildren();
    const words = [];
    Object.entries(state.checks).forEach(([id, check]) => {
      const [name, sign, word] = mark(check);
      const item = el('span', '', { class: 'meck-checks-mark', 'data-state': name, 'aria-hidden': 'true' });
      item.append(el('b', sign), el('span', id === 'accessibility' ? 'Accessibility' : 'Editorial', { class: 'meck-checks-word' }));
      chip.append(item);
      words.push(`${check.name}: ${word}`);
    });
    chip.setAttribute('aria-label', `Publishing checks. ${words.join('. ')}.`);
    chip.title = words.join(', ');
    place();
  }

  // Beside Canvas's Review button. Icons only when there is little room.
  function place() {
    if (chip.hidden) {
      return;
    }
    const review = [...document.querySelectorAll('button')].find((b) => /^(Review \d+ change|No changes|Review)/i.test((b.textContent || '').trim()) && b.getBoundingClientRect().top < 60);
    const box = review && review.getBoundingClientRect();
    if (!box || !box.width) {
      chip.style.left = 'auto';
      chip.style.right = '8px';
      chip.style.top = '56px';
      return;
    }
    // Everything else in the bar that the chip must not cover.
    let end = box.left;
    let start = 0;
    // Not what has scrolled up behind the bar. What the chip itself covers
    // counts: the Preview button moves when the Review button gets wider.
    const seen = (b, r) => {
      const top = document.elementsFromPoint(r.left + r.width / 2, Math.max(1, r.top + r.height / 2)).find((e) => !chip.contains(e) && !panel.contains(e));
      return !!top && (b === top || b.contains(top) || top.contains(b) && top.getBoundingClientRect().height < 60);
    };
    document.querySelectorAll('button, a, [class*="Badge"], .meck-draft-btn').forEach((b) => {
      const r = b.getBoundingClientRect();
      if (b === chip || b === review || !r.width || r.top > 48 || r.bottom < 4 || r.right > box.left + 2 || !seen(b, r)) {
        return;
      }
      if (box.left - r.right < 60 && r.width < 60) {
        end = Math.min(end, r.left);
      }
    });
    document.querySelectorAll('button, a, [class*="Badge"], .meck-draft-btn').forEach((b) => {
      const r = b.getBoundingClientRect();
      if (b !== chip && r.width && r.top < 48 && r.bottom > 4 && r.right <= end + 1 && seen(b, r)) {
        start = Math.max(start, r.right);
      }
    });
    chip.classList.remove('meck-checks-chip--short');
    if (chip.offsetWidth + 20 > end - start) {
      chip.classList.add('meck-checks-chip--short');
    }
    const fits = chip.offsetWidth + 20 <= end - start;
    chip.style.right = 'auto';
    chip.style.top = fits ? `${box.top + (box.height - 32) / 2}px` : '56px';
    chip.style.left = `${(fits ? end : window.innerWidth) - chip.offsetWidth - 10}px`;
    if (open) {
      const c = chip.getBoundingClientRect();
      panel.style.top = `${c.bottom + 8}px`;
      panel.style.left = `${Math.max(8, Math.min(c.right, window.innerWidth - 8) - panel.offsetWidth)}px`;
    }
  }

  function drawPanel() {
    if (!open || !state || !state.on) {
      panel.remove();
      return;
    }
    const focused = panel.contains(document.activeElement);
    panel.replaceChildren();
    let title = 'Not checked yet';
    let text = 'A page goes live after both checks pass. AI fixes what it can, and you can put back any change.';
    if (state.busy) {
      title = 'Checking and fixing the page…';
      text = 'This usually takes a minute or two. Please do not edit until it is done. The editor then opens again with the changes.';
    }
    else if (state.live) {
      title = 'This page is live';
      text = 'Nothing has changed since it was published. After you edit it, run the checks before you publish.';
    }
    else if (state.failed && state.checks.accessibility.pass === null) {
      title = 'The checks stopped';
      text = state.failed;
    }
    else if (state.checks.accessibility.pass !== null) {
      title = passed() ? 'Both checks passed' : 'Cannot be published yet';
      text = passed() ? 'Both checks have passed for this version. To put it online, use Review and then Publish. Any new edit needs a new check.' : 'Fix what is listed, then run the checks again.';
    }
    else if (held) {
      title = 'Not published yet';
      text = `${text} Your work is kept.`;
    }
    panel.append(el('h2', title), el('p', text));
    if (state.saved && !state.live) {
      panel.append(el('p', `Last saved as: ${state.saved}.`));
    }
    if (!state.live) {
      Object.values(state.checks).forEach((check) => {
        const [name, sign, word] = mark(check);
        const head = el('h3', check.name);
        head.append(el('span', `${sign} ${word.charAt(0).toUpperCase()}${word.slice(1)}`, { 'data-state': name }));
        panel.append(head);
        if (check.problems.length && !state.busy) {
          const list = el('ul');
          check.problems.slice(0, 12).forEach((problem) => {
            const item = el('li', problem.what);
            if (problem.how) {
              item.append(el('small', problem.how));
            }
            list.append(item);
          });
          if (check.problems.length > 12) {
            list.append(el('li', `And ${check.problems.length - 12} more.`));
          }
          panel.append(list);
        }
      });
    }
    const actions = el('div', '', { class: 'meck-checks-panel__actions' });
    if (!state.busy && !state.live && !(state.checks.accessibility.pass !== null && passed())) {
      const run = el('button', state.checks.accessibility.pass === null ? 'Run the checks' : 'Check again', { type: 'button', class: 'is-main' });
      run.addEventListener('click', () => start(run));
      actions.append(run);
    }
    if (!state.busy && state.changes) {
      actions.append(el('a', state.changes === 1 ? 'See 1 change' : `See ${state.changes} changes`, { href: state.url }));
    }
    const close = el('button', 'Close', { type: 'button' });
    close.addEventListener('click', () => { toggle(false); chip.focus(); });
    actions.append(close);
    panel.append(actions);
    if (!panel.isConnected) {
      document.body.append(panel);
    }
    place();
    if (focused) {
      panel.focus();
    }
  }

  function toggle(to) {
    open = to;
    held = held && to;
    chip.setAttribute('aria-expanded', String(to));
    drawPanel();
    if (to) {
      panel.focus();
    }
  }
  chip.addEventListener('click', () => toggle(!open));
  document.addEventListener('keydown', (event) => {
    // Canvas sends an Escape of its own while it starts.
    if (event.isTrusted && event.key === 'Escape' && open && panel.contains(document.activeElement)) {
      toggle(false);
      chip.focus();
    }
  });

  // Canvas's Review list opens in the same corner, so only one of the two is
  // open. Its message that the checks have not passed goes when they have.
  let list = null;
  function tidyReview() {
    const dialog = [...document.querySelectorAll('[role="dialog"]')].find((d) => d !== panel && /Unpublished changes/.test(d.textContent || ''));
    if (dialog && dialog !== list && open) {
      toggle(false);
    }
    list = dialog || null;
    if (!dialog || !state || state.busy || state.live || !passed()) {
      return;
    }
    const count = [...dialog.querySelectorAll('button')].find((b) => /^\d+ Errors?$/.test((b.textContent || '').trim()));
    const block = count && count.parentElement;
    if (block && !block.hidden && /^1 /.test(count.textContent.trim()) && /has not passed the publishing checks/.test(block.textContent) && block.querySelector(`a[href*="/node/${nid}"]`)) {
      // With the colored strip around it.
      let strip = block;
      while (strip.parentElement !== dialog && strip.parentElement.textContent.trim() === block.textContent.trim()) {
        strip = strip.parentElement;
      }
      block.hidden = true;
      strip.style.display = 'none';
    }
  }

  const remember = (value) => {
    try {
      if (value) {
        window.sessionStorage.setItem(REOPEN, value);
        return null;
      }
      const saved = window.sessionStorage.getItem(REOPEN);
      window.sessionStorage.removeItem(REOPEN);
      return saved;
    }
    catch (e) {
      return null;
    }
  };

  const announce = () => {
    live.textContent = passed() ? 'Both publishing checks have passed.' : 'The publishing checks are done. The page cannot be published yet.';
  };

  async function refresh() {
    clearTimeout(timer);
    const id = pageId();
    if (!id) {
      return;
    }
    let next = null;
    try {
      const response = await realFetch(`/node/${id}/publish-checks/canvas`, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
      next = response.ok ? await response.json() : null;
    }
    catch (e) {
      timer = setTimeout(refresh, 10000);
      return;
    }
    if (id !== pageId()) {
      return;
    }
    const wasBusy = state && state.busy && nid === id;
    state = next;
    nid = id;
    if (wasBusy && state && !state.busy && !state.made) {
      // Nothing was changed: the page on the screen is the one that was checked.
      drawChip();
      toggle(true);
      announce();
      return;
    }
    if (wasBusy && !(state && state.busy)) {
      // The changes are on the server: open the editor again to show them.
      remember(id);
      window.meckReopening = true;
      window.location.reload();
      return;
    }
    drawChip();
    drawPanel();
    if (state && state.busy) {
      timer = setTimeout(refresh, 4000);
    }
  }

  async function start(button) {
    button.disabled = true;
    button.textContent = 'Starting…';
    try {
      const token = await (await realFetch('/session/token', { credentials: 'same-origin' })).text();
      const response = await realFetch(`/node/${nid}/publish-checks/start`, { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-Token': token, Accept: 'application/json' } });
      if (!response.ok) {
        throw new Error('refused');
      }
      state.busy = true;
      live.textContent = 'The publishing checks have started.';
      drawChip();
      drawPanel();
      timer = setTimeout(refresh, 3000);
    }
    catch (e) {
      button.disabled = false;
      button.textContent = 'Could not start. Try again';
    }
  }

  // What Canvas saves changes what was approved. What it does not publish
  // opens the panel.
  window.fetch = async (input, init = {}) => {
    const url = typeof input === 'string' ? input : (input && input.url) || '';
    const method = ((init && init.method) || (input && input.method) || 'GET').toUpperCase();
    const response = await realFetch(input, init);
    const publish = url.includes('/auto-saves/publish');
    if (method !== 'GET' && (url.includes('/canvas/api/') || url.includes('/meck-canvas/draft/')) && !(state && state.busy)) {
      clearTimeout(timer);
      timer = setTimeout(refresh, publish ? 600 : 1500);
    }
    if (publish && response.status === 422) {
      try {
        const errors = ((await response.clone().json()).errors || []).filter((e) => /has not passed the publishing checks/.test(e.detail || ''));
        if (errors.length) {
          const other = errors.find((e) => e.meta && String(e.meta.entity_id) !== String(pageId()));
          held = true;
          await refresh();
          toggle(true);
          if (other && !errors.some((e) => e.meta && String(e.meta.entity_id) === String(pageId()))) {
            panel.insertBefore(el('p', `The page that was held back is "${other.meta.label}". Open it to run its checks.`), panel.children[1]);
          }
        }
      }
      catch (e) {
        // Canvas shows the error itself.
      }
    }
    return response;
  };

  const boot = () => {
    document.body.append(chip, live);
    refresh().then(() => {
      if (remember() === pageId() && state && state.on) {
        toggle(true);
        announce();
      }
    });
    // Canvas changes pages without loading them, and redraws its bar.
    let path = window.location.pathname;
    setInterval(() => {
      if (path !== window.location.pathname) {
        path = window.location.pathname;
        const id = pageId();
        if (!id) {
          // Not on a page, or Canvas is still starting.
          chip.hidden = true;
          panel.remove();
        }
        else if (id === nid) {
          drawChip();
          drawPanel();
        }
        else {
          open = false;
          panel.remove();
          refresh();
        }
      }
      place();
      tidyReview();
    }, 800);
    document.addEventListener('click', () => setTimeout(tidyReview, 60));
    window.addEventListener('resize', place);
  };
  document.body ? boot() : document.addEventListener('DOMContentLoaded', boot);
})();
