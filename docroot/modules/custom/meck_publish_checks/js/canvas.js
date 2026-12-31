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

  const pageId = () => (/\/canvas\/(?:editor|preview)\/node\/(\d+)/.exec(window.location.pathname) || [])[1] || null;

  const style = document.createElement('style');
  style.textContent = `
    .meck-checks-chip { position: fixed; z-index: 1000; box-sizing: border-box; display: inline-flex; align-items: center; gap: .6rem; height: 32px; padding: 0 .75rem; border: 1px solid #71767a; border-radius: 6px; background: #fff; color: #1b1b1b; font: 600 13px/1 system-ui, sans-serif; cursor: pointer; white-space: nowrap; }
    .meck-checks-chip:hover { background: #f0f4fa; }
    .meck-checks-chip:focus-visible, .meck-checks-panel button:focus-visible, .meck-checks-panel a:focus-visible { outline: 3px solid #2491ff; outline-offset: 2px; }
    [data-testid="canvas-publish-review"]:focus-visible, [data-testid="canvas-publish-reviews-content"] button:focus-visible { outline: 3px solid #2491ff !important; outline-offset: 2px !important; }
    .meck-checks-chip[hidden] { display: none; }
    .meck-checks-mark { display: inline-flex; align-items: center; gap: .3rem; }
    .meck-checks-mark b { display: inline-grid; place-items: center; width: 18px; height: 18px; border-radius: 50%; background: #565c65; color: #fff; font-size: 12px; line-height: 1; }
    .meck-checks-mark[data-state="pass"] b { background: #216e1f; }
    .meck-checks-mark[data-state="fail"] b { background: #b50909; }
    .meck-checks-mark[data-state="busy"] b { background: #283e79; }
    .meck-checks-chip--short .meck-checks-word { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
    .meck-checks-panel { position: fixed; z-index: 1001; box-sizing: border-box; width: min(26rem, calc(100vw - 1rem)); max-height: calc(100vh - 5rem); overflow: auto; padding: 1rem 1.1rem; border: 2px solid #283e79; border-radius: 8px; background: #fff; color: #1b1b1b; font: 14px/1.45 system-ui, sans-serif; text-align: left; box-shadow: 0 6px 24px rgba(0,0,0,.3); }
    .meck-checks-panel:focus { outline: 3px solid #2491ff; outline-offset: 2px; }
    .meck-checks-panel h2 { margin: 0 0 .4rem; font-size: 16px; line-height: 1.3; }
    .meck-checks-panel h3 { display: flex; justify-content: space-between; gap: .5rem; margin: .8rem 0 .2rem; font-size: 14px; }
    .meck-checks-panel h3 span[data-state="pass"] { color: #216e1f; }
    .meck-checks-panel h3 span[data-state="fail"] { color: #b50909; }
    .meck-checks-panel p { margin: 0 0 .5rem; }
    .meck-checks-panel ul { margin: .2rem 0 .5rem; padding-left: 1.2rem; list-style: disc; }
    .meck-checks-panel li { margin: 0 0 .35rem; overflow-wrap: anywhere; }
    .meck-checks-panel li small { display: block; color: #565c65; font-size: 13px; }
    .meck-checks-panel details { margin: .8rem 0 0; }
    .meck-checks-panel summary { font-weight: 600; cursor: pointer; }
    .meck-checks-panel summary:focus-visible { outline: 3px solid #2491ff; outline-offset: 2px; }
    .meck-checks-panel del { color: #b50909; }
    .meck-checks-panel ins { color: #216e1f; text-decoration: none; font-weight: 600; }
    .meck-checks-panel__back { display: block; margin: .25rem 0 0; padding: .25rem .5rem; border: 1px solid #283e79; border-radius: 4px; background: #fff; color: #283e79; font: 600 13px/1.2 system-ui, sans-serif; cursor: pointer; }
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
    if (state.same) {
      return ['pass', '✓', 'same as the live page'];
    }
    if (state.override) {
      return ['none', '!', 'let through'];
    }
    if (check.pass === null) {
      return ['none', '–', 'not checked'];
    }
    if (check.waits) {
      return ['none', '…', 'waiting for AI'];
    }
    if (check.pass && state.skipped && check === state.checks.editorial) {
      return ['pass', '✓', 'approved without AI'];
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
    // An open Canvas menu takes everything behind it out of reach of the mouse,
    // and then nothing can be measured. The chip stays where it is.
    if (chip.hidden || getComputedStyle(document.body).pointerEvents === 'none') {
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

  const review = () => document.querySelector('[data-testid="canvas-publish-review"]');
  const reviewName = () => (/^Review \d.*/.exec((review()?.textContent || '').trim()) || [''])[0];
  let drawn = '';

  const clock = (seconds) => {
    const d = new Date(seconds * 1000);
    const m = d.getMinutes();
    return `${d.getHours() % 12 || 12}${m ? `:${String(m).padStart(2, '0')}` : ''} ${d.getHours() >= 12 ? 'p.m.' : 'a.m.'}`;
  };

  // Which version this is about, in words.
  function standing() {
    const draft = state.draft;
    const visitors = state.online ? 'Visitors still see the published page.' : 'Visitors cannot see this page yet.';
    if (!draft) {
      return state.saved ? `Last saved as: ${state.saved}.` : '';
    }
    if (!draft.time) {
      return `This is about your changes, which are not saved as a draft yet. ${visitors}`;
    }
    return `This is about the draft saved at ${clock(draft.time)}${draft.unsaved ? ' and what you changed since then' : ''}. ${visitors}`.replace('.m.. ', '.m. ');
  }

  function problems(lines) {
    const list = el('ul');
    lines.slice(0, 12).forEach((problem) => {
      const item = el('li', problem.what);
      if (problem.how) {
        item.append(el('small', problem.how));
      }
      list.append(item);
    });
    if (lines.length > 12) {
      list.append(el('li', `And ${lines.length - 12} more.`));
    }
    return list;
  }

  // What the checks changed, with a way to put each change back.
  let shown = false;
  function changes() {
    const box = el('details');
    box.open = shown;
    box.addEventListener('toggle', () => { shown = box.open; });
    const list = el('ul');
    state.changes.forEach((change) => {
      const item = el('li');
      if (change.before !== change.after) {
        item.append(el('del', change.before || '(nothing)'), ' → ', el('ins', change.after || '(removed)'));
      }
      else {
        item.append(change.after);
      }
      item.append(el('small', change.why));
      if (change.undo) {
        const back = el('button', 'Put back', { type: 'button', class: 'meck-checks-panel__back', 'aria-label': `Put back: ${(change.before || change.after).slice(0, 80)}` });
        back.addEventListener('click', () => putBack(change.id, back));
        item.append(back);
      }
      list.append(item);
    });
    box.append(el('summary', state.changes.length === 1 ? 'What was corrected (1)' : `What was corrected (${state.changes.length})`), list);
    return box;
  }

  async function putBack(id, button) {
    button.disabled = true;
    button.textContent = 'Putting it back…';
    let result = null;
    try {
      result = await (await post(`undo/${encodeURIComponent(id)}`)).json();
    }
    catch (e) {
      // Told below.
    }
    if (result && result.ok) {
      remember(nid);
      window.meckReopening = true;
      window.location.reload();
      return;
    }
    button.textContent = 'Put back';
    const text = (result && result.message) || 'It could not be put back. Try again.';
    live.textContent = text;
    button.after(el('small', text));
  }

  // The errors Canvas keeps from the last "Publish" go when they are out of
  // date: after an edit, and when the page has passed.
  function dropErrors() {
    const store = window.drupalSettings && drupalSettings.canvas && drupalSettings.canvas.store;
    const kept = store && store.getState().publishReview && store.getState().publishReview.errors;
    if (!kept || !Array.isArray(kept.errors)) {
      return;
    }
    const others = kept.errors.filter((e) => e.meta && (e.meta.entity_type !== 'node' || String(e.meta.entity_id) !== String(pageId())));
    if (others.length !== kept.errors.length) {
      store.dispatch({ type: 'publishReview/setErrors', payload: others.length ? { ...kept, errors: others } : undefined });
    }
  }

  // "Published" as soon as Canvas says so: its badge waits until the whole page
  // was loaded again.
  function markPublished() {
    const store = window.drupalSettings && drupalSettings.canvas && drupalSettings.canvas.store;
    const api = store && store.getState().componentAndLayoutApi;
    Object.entries((api && api.queries) || {}).forEach(([key, query]) => {
      const args = (query && query.originalArgs) || {};
      if (query && query.data && query.endpointName === 'getPageLayout' && args.entityType === 'node' && String(args.entityId) === String(nid) && !query.data.isPublished) {
        store.dispatch({ type: 'componentAndLayoutApi/queries/queryResultPatched', payload: { queryCacheKey: key, patches: [{ op: 'replace', path: ['isPublished'], value: true }, { op: 'replace', path: ['isNew'], value: false }] } });
      }
    });
  }

  // Every reason once, in words an editor can use.
  function plainErrors(errors) {
    const field = (e) => {
      const name = /field_([a-z0-9_]+)/.exec((e.source && e.source.pointer) || '');
      return name ? name[1].charAt(0).toUpperCase() + name[1].slice(1).replace(/_/g, ' ') : '';
    };
    const seen = new Set();
    return errors.map((e) => {
      const words = new DOMParser().parseFromString(String(e.detail || ''), 'text/html').body.textContent || '';
      let detail = words.trim().replace(/ field is required\.$/, ' is required.');
      if (/^This value should not be (null|blank)\.?$/.test(detail)) {
        detail = field(e) ? `${field(e)} is required.` : (errors.length > 1 ? '' : 'Something required is empty. Look under Page data.');
      }
      return { ...e, detail };
    }).filter((e) => {
      const key = `${e.meta && e.meta.entity_id}|${e.detail}`;
      if (!e.detail || seen.has(key)) {
        return false;
      }
      seen.add(key);
      return true;
    });
  }

  function drawPanel() {
    if (!open || !state || !state.on) {
      panel.remove();
      return;
    }
    const focused = panel.contains(document.activeElement);
    panel.replaceChildren();
    let title = 'Not checked yet';
    const fixes = state.ai ? 'AI fixes what it can, and you can put back any change.' : 'AI is off, so spelling and grammar are not checked.';
    let text = state.publisher
      ? `A page goes live after both checks pass. ${fixes}`
      : `Submit the page when it is done. ${fixes} When both checks pass, a webmaster can publish it.`;
    if (state.busy) {
      title = 'Checking and fixing the page…';
      text = 'This usually takes a minute or two. Please do not edit until it is done. The editor then opens again with the changes.';
    }
    else if (state.live) {
      title = 'This page is live';
      text = 'Nothing has changed since it was published. After you edit it, run the checks before you publish.';
    }
    else if (state.same) {
      title = 'This draft reads the same as the live page';
      text = 'It can be published without another check. Any other edit needs a new check.';
    }
    else if (state.failed && state.checks.accessibility.pass === null) {
      title = 'The checks stopped';
      text = state.failed;
    }
    else if (state.waiting === 'ready_to_publish' && passed()) {
      title = 'Ready to publish';
      text = state.publisher ? 'Both checks have passed for this version.' : 'Both checks have passed. A webmaster can publish it now. Any new edit has to be submitted again.';
    }
    else if (state.checks.accessibility.pass !== null) {
      title = passed() ? 'Both checks passed' : 'Cannot be published yet';
      text = 'Fix what is listed, then run the checks again.';
      if (state.waits) {
        title = 'Waiting for AI';
        text = state.retry ? 'The page is fine so far, but AI has not answered yet. It is tried again by itself.' : 'The page is fine so far, but AI did not answer. Try again in a few minutes.';
      }
      else if (passed()) {
        text = state.publisher ? 'Both checks have passed for this version. To put it online, use Review and then Publish. Any new edit needs a new check.' : 'Both checks have passed for this version. Submit it, and a webmaster can publish it.';
      }
      else if (!state.publisher) {
        text = 'Fix what is listed, then submit the page again.';
      }
    }
    else if (held) {
      title = 'Not published yet';
      text = `${text} Your work is kept.`;
    }
    panel.append(el('h2', title), el('p', text));
    if (!state.live && !state.busy) {
      panel.append(el('p', standing()));
    }
    if (state.skipped && !state.live && !state.busy) {
      panel.append(el('p', 'Spelling and grammar were not checked, because AI is off. Read the page before you publish it.'));
    }
    if (state.note && !state.live && !state.busy) {
      panel.append(el('p', state.note));
    }
    if (state.needs && state.needs.length && !state.busy) {
      panel.append(el('h3', 'Also needed before it can be published'), problems(state.needs));
    }
    if (!state.live) {
      Object.values(state.checks).forEach((check) => {
        const [name, sign, word] = mark(check);
        const head = el('h3', check.name);
        head.append(el('span', `${sign} ${word.charAt(0).toUpperCase()}${word.slice(1)}`, { 'data-state': name }));
        panel.append(head);
        if (check.problems.length && !state.busy) {
          panel.append(problems(check.problems));
        }
      });
    }
    if (!state.busy && !state.live && state.changes.length) {
      panel.append(changes());
    }
    if (!state.busy && !state.live && state.grade) {
      panel.append(el('h3', `Reading level: grade ${state.grade}`), el('p', `Aim for grade 8 or lower. This is a warning and does not stop the page. ${state.publisher ? `Publish it as it is${state.ai ? ', have AI make it easier to read,' : ''} or edit the text yourself.` : 'Shorter sentences help most.'}`));
      if (state.publisher) {
        const easier = el('button', 'Simplify with AI', { type: 'button', 'data-meck-ai': '', class: 'meck-checks-panel__back' });
        easier.addEventListener('click', () => start(easier, '?simplify=1'));
        panel.append(easier);
      }
    }
    const actions = el('div', '', { class: 'meck-checks-panel__actions' });
    if (!state.busy && !state.live && !state.same && !state.publisher) {
      if (state.submits && !(state.waiting && passed())) {
        const send = el('button', state.checks.accessibility.pass === null || passed() ? 'Submit' : 'Submit again', { type: 'button', class: 'is-main' });
        send.addEventListener('click', () => submit(send));
        actions.append(send);
      }
    }
    else if (!state.busy && !state.live && !state.same && !(state.checks.accessibility.pass !== null && passed())) {
      const run = el('button', state.checks.accessibility.pass === null ? 'Run the checks' : 'Check again', { type: 'button', class: 'is-main' });
      run.addEventListener('click', () => start(run));
      actions.append(run);
    }
    if (!state.busy && !state.live && !state.draft && state.publisher && passed()) {
      const go = el('button', 'Publish', { type: 'button', class: 'is-main' });
      go.addEventListener('click', () => publishSaved(go));
      actions.append(go);
    }
    // Named as the button it presses.
    drawn = reviewName();
    const ready = state.same || (state.checks.accessibility.pass !== null && passed());
    if (!state.busy && !state.live && drawn && state.publisher && (ready || state.changes.length)) {
      const go = el('button', drawn, { type: 'button', class: ready ? 'is-main' : '' });
      go.addEventListener('click', () => {
        toggle(false);
        review()?.click();
      });
      actions.append(go);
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
  // open.
  let list = null;
  function tidyReview() {
    const dialog = [...document.querySelectorAll('[role="dialog"]')].find((d) => d !== panel && /Unpublished changes/.test(d.textContent || ''));
    if (dialog && dialog !== list && open) {
      toggle(false);
    }
    list = dialog || null;
    // Canvas puts its close control on the icon itself, which screen readers
    // announce as an image.
    dialog?.querySelectorAll('svg[aria-label="Close"]:not([role="button"])').forEach((icon) => {
      icon.setAttribute('role', 'button');
      icon.setAttribute('tabindex', '0');
      icon.setAttribute('focusable', 'true');
      icon.style.cursor = 'pointer';
      icon.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' || event.key === ' ') {
          event.preventDefault();
          event.stopPropagation();
          icon.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));
          setTimeout(() => review()?.focus(), 50);
        }
      });
    });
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
    if (state && state.on && !state.busy && (state.live || state.same || passed())) {
      dropErrors();
    }
    if (wasBusy && state && !state.busy && !state.made && !submitted && !passed()) {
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
    if (state && (state.busy || state.retry)) {
      timer = setTimeout(refresh, state.busy ? 4000 : 20000);
    }
  }

  const post = async (action) => {
    const token = await (await realFetch('/session/token', { credentials: 'same-origin' })).text();
    return realFetch(`/node/${nid}/publish-checks/${action}`, { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-Token': token, Accept: 'application/json' } });
  };

  // For someone who does not publish: the changes are saved and handed in.
  let submitted = false;
  async function submit(button) {
    const name = button.textContent;
    // A button that is switched off loses the focus.
    panel.focus();
    button.disabled = true;
    button.textContent = 'Submitting…';
    let result = null;
    try {
      result = await (await post('submit')).json();
    }
    catch (e) {
      // Told below.
    }
    if (result && result.ok) {
      submitted = true;
      window.meckReopening = true;
      state.busy = true;
      live.textContent = 'The page is submitted, and the checks have started.';
      drawChip();
      drawPanel();
      timer = setTimeout(refresh, 3000);
      return;
    }
    button.disabled = false;
    button.textContent = name;
    if (result && result.needs && result.needs.length) {
      state.needs = result.needs;
      drawPanel();
      live.textContent = 'The page was not submitted. Something is still missing.';
      return;
    }
    button.textContent = 'Could not submit. Try again';
  }

  async function publishSaved(button) {
    panel.focus();
    button.disabled = true;
    button.textContent = 'Publishing…';
    let result = null;
    try {
      result = await (await post('publish')).json();
    }
    catch (e) {
      // Told below.
    }
    if (result && result.ok) {
      remember(nid);
      window.meckReopening = true;
      window.location.reload();
      return;
    }
    button.textContent = 'Not published';
    const text = (result && result.message) || 'It could not be published. Try again.';
    live.textContent = text;
    button.after(el('small', text));
  }

  async function start(button, option = '') {
    panel.focus();
    button.disabled = true;
    button.textContent = 'Starting…';
    try {
      const response = await post(`start${option}`);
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
    const publish = url.includes('/auto-saves/publish');
    // What Canvas publishes, read before it is sent.
    const sent = !publish ? '' : (input instanceof Request ? input.clone().text() : Promise.resolve(String(init.body || ''))).catch(() => '');
    const response = await realFetch(input, init);
    if (method !== 'GET' && (url.includes('/canvas/api/')) && !(state && state.busy)) {
      clearTimeout(timer);
      timer = setTimeout(refresh, publish ? 300 : 700);
    }
    if (method !== 'GET' && response.ok && /\/canvas\/api\/v0\/(layout|form)\//.test(url)) {
      dropErrors();
    }
    if (publish && response.ok && state && state.publisher && nid === pageId() && (await sent).includes(`"node:${nid}`)) {
      setTimeout(markPublished, 0);
      setTimeout(markPublished, 100);
    }
    if (publish && response.status === 422) {
      try {
        const body = await response.clone().json();
        const all = plainErrors(body.errors || []);
        const errors = all.filter((e) => /has not passed the publishing checks/.test(e.detail || ''));
        if (errors.length) {
          const other = errors.find((e) => e.meta && String(e.meta.entity_id) !== String(pageId()));
          held = true;
          await refresh();
          toggle(true);
          if (other && !errors.some((e) => e.meta && String(e.meta.entity_id) === String(pageId()))) {
            panel.insertBefore(el('p', `The page that was held back is "${other.meta.label}". Open it to run its checks.`), panel.children[1]);
          }
        }
        const headers = new Headers(response.headers);
        headers.delete('content-length');
        return new Response(JSON.stringify({ ...body, errors: all }), { status: response.status, statusText: response.statusText, headers });
      }
      catch (e) {
        // Canvas shows the error itself.
      }
    }
    return response;
  };

  // "Save draft" asks the server by itself (save-draft.js).
  document.addEventListener('meck-draft-saved', () => {
    if (!(state && state.busy)) {
      clearTimeout(timer);
      refresh();
    }
  });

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
      // Canvas counts the changes a little later than the checks answer.
      if (open && state && !state.busy && drawn !== reviewName()) {
        drawPanel();
      }
    }, 800);
    document.addEventListener('click', () => setTimeout(tidyReview, 60));
    window.addEventListener('resize', place);
  };
  document.body ? boot() : document.addEventListener('DOMContentLoaded', boot);
})();
