/**
 * @file
 * The page check in Canvas (meck_canvas 0.28.0).
 *
 * One list of what to fix before publishing, checked on Canvas's preview of
 * the working copy (what visitors will see once it is published):
 * - photos with no alt text, or a file name as alt text;
 * - link text that says nothing ("click here", "read more") or no text;
 * - empty headings and skipped heading levels;
 * - centered body text (County rule: body text is never centered);
 * - no summary (page data), a meta description over 160 characters;
 * - dates and times not in AP style (meck_style_checker's AP rules);
 * - dates that look out of date ("2025 holiday hours");
 * - a reading grade over 8, with the longest sentences.
 * Each item has "Show me", which scrolls the preview to it and selects its
 * component. "Check page" sits in the panel's Save draft bar; Publish runs
 * the check first and offers "Publish anyway" or "Fix first", unless the
 * publishing checks (meck_publish_checks) are on. The check
 * never blocks publishing, and if it fails, Publish works as usual.
 */
(() => {
  if (window.meckPageCheck) {
    return;
  }
  window.meckPageCheck = true;

  const YEAR = new Date().getFullYear();
  const VAGUE = /^(click here|here|read more|more|learn more|more info|more information|link|this link|this page|go|details|info)\.?$/i;
  const FILE = /\.(jpe?g|png|gif|webp|svg|tiff?|heic)$/i;
  const SOON = /\b(hours|holiday|schedule|deadline|due|apply by|register|registration|season|open|closed|closes|opens|event|upcoming|this year|next year)\b/i;

  const entity = () => {
    const m = /\/canvas\/editor\/([a-z_]+)\/(\d+)/.exec(window.location.pathname);
    return m ? { type: m[1], id: m[2] } : null;
  };

  // The preview: the largest same-origin frame in the editor.
  function previewDoc() {
    let best = null;
    let area = 0;
    document.querySelectorAll('iframe').forEach((frame) => {
      try {
        const doc = frame.contentDocument;
        const box = frame.getBoundingClientRect();
        if (doc && doc.body && box.width * box.height > area) {
          best = { frame, doc };
          area = box.width * box.height;
        }
      }
      catch (e) {
        // Another site's frame.
      }
    });
    return best;
  }

  const visible = (el) => {
    const view = el.ownerDocument.defaultView;
    const style = view.getComputedStyle(el);
    return style.display !== 'none' && style.visibility !== 'hidden' && !el.closest('[hidden], .visually-hidden, .sr-only, [aria-hidden="true"]');
  };
  const text = (el) => (el.textContent || '').replace(/\s+/g, ' ').trim();

  function words(str) {
    return str.split(/\s+/).filter((w) => /[A-Za-z]/.test(w));
  }
  function syllables(word) {
    const w = word.toLowerCase().replace(/[^a-z]/g, '');
    if (w.length <= 3) {
      return 1;
    }
    const groups = w.replace(/(?:[^laeiouy]es|ed|[^laeiouy]e)$/, '').replace(/^y/, '').match(/[aeiouy]{1,2}/g);
    return Math.max(1, groups ? groups.length : 1);
  }

  // Each check returns {level: 'fix'|'consider', title, where, el, hint}.
  function run(doc, data) {
    const root = doc.querySelector('main') || doc.body;
    const items = [];
    // The accessibility rule of what follows, for "Explain (AI)" (A05).
    let rule = 'img-alt';
    const add = (level, title, el, hint = '', action = '') => items.push({ level, title, el, hint, action, rule });

    root.querySelectorAll('img').forEach((img) => {
      if (!visible(img)) {
        return;
      }
      if (!img.hasAttribute('alt')) {
        add('fix', Drupal.t('Photo with no alt text'), img, Drupal.t('Choose the photo’s alt text in its settings, or mark it decorative.'));
      }
      else if (FILE.test(img.getAttribute('alt').trim())) {
        add('fix', Drupal.t('Alt text is a file name: "@alt"', { '@alt': img.getAttribute('alt').trim() }), img, Drupal.t('Say what the photo shows.'));
      }
    });

    rule = 'link-name';
    root.querySelectorAll('a[href]').forEach((a) => {
      if (!visible(a)) {
        return;
      }
      const label = (a.getAttribute('aria-label') || text(a) || (a.querySelector('img[alt]') ? a.querySelector('img[alt]').getAttribute('alt') : '')).trim();
      if (label === '') {
        add('fix', Drupal.t('Link with no text'), a, Drupal.t('Screen readers read it as the web address.'));
      }
      if (/\.pdf($|[?#])/i.test(a.getAttribute('href') || '') && !a.closest('[class*="pdf-alternative"], [class*="pdf_alternative"]')) {
        add('consider', Drupal.t('Link to a PDF: "@text"', { '@text': label.slice(0, 60) || a.getAttribute('href') }), a, Drupal.t('PDFs are hard to read on phones and with screen readers. Is there a web page version? If not, add a PDF alternative or say the file size and that it is a PDF.'));
      }
      if (label !== '' && VAGUE.test(label)) {
        add('fix', Drupal.t('Link text "@text" says nothing', { '@text': label }), a, Drupal.t('Say where it goes, for example "Apply for a permit".'));
      }
    });

    rule = 'heading-order';
    let last = 1;
    root.querySelectorAll('h1, h2, h3, h4, h5, h6').forEach((h) => {
      if (!visible(h)) {
        return;
      }
      const level = Number(h.tagName[1]);
      if (text(h) === '') {
        add('fix', Drupal.t('Empty heading (H@n)', { '@n': level }), h);
      }
      if (level > last + 1) {
        add('fix', Drupal.t('Heading skips a level: H@a to H@b, "@text"', { '@a': last, '@b': level, '@text': text(h).slice(0, 60) }), h, Drupal.t('Change the heading level in its settings.'));
      }
      last = level;
    });

    rule = 'text-centered';
    const view = doc.defaultView;
    root.querySelectorAll('p').forEach((p) => {
      if (!visible(p) || text(p).length < 40 || p.closest('header, footer, nav, figure, figcaption, [class*="hero"], [class*="banner"], [class*="card"], [class*="callout"], button')) {
        return;
      }
      if (view.getComputedStyle(p).textAlign === 'center') {
        add('fix', Drupal.t('Centered body text'), p, Drupal.t('County rule: body text is never centered. Change the text alignment.'));
      }
    });

    // Text blocks: AP style, out-of-date years, reading grade.
    rule = '';
    const blocks = [...root.querySelectorAll('p, li, td, h2, h3, h4, h5, h6, figcaption')].filter((el) => visible(el) && !el.closest('nav, footer, header') && !el.querySelector('p, li'));
    const ap = window.meckStyleCheckerAp;
    let apCount = 0;
    let all = [];
    const sentences = [];
    blocks.forEach((el) => {
      const t = text(el);
      if (t === '') {
        return;
      }
      if (ap && apCount < 6) {
        try {
          ap.edits(t, { year: YEAR }).slice(0, 2).forEach((e) => {
            if (apCount < 6) {
              apCount++;
              add('consider', Drupal.t('AP style: "@old" → "@new"', { '@old': t.slice(e.start, e.end), '@new': e.text }), el);
            }
          });
        }
        catch (e) {
          // A rule that cannot read this text skips it.
        }
      }
      t.split(/(?<=[.!?])\s+/).forEach((s) => {
        const m = /\b(20\d\d)\b/.exec(s);
        if (m && Number(m[1]) < YEAR && SOON.test(s)) {
          add('consider', Drupal.t('Out of date? "@text"', { '@text': s.length > 90 ? `${s.slice(0, 87)}…` : s }), el, Drupal.t('Check the year.'));
        }
        const w = words(s);
        if (w.length >= 3) {
          sentences.push({ s, w, el });
          all = all.concat(w);
        }
      });
    });
    if (all.length >= 80) {
      const syl = all.reduce((n, w) => n + syllables(w), 0);
      const grade = Math.round(0.39 * (all.length / sentences.length) + 11.8 * (syl / all.length) - 15.59);
      if (grade > 8) {
        add('consider', Drupal.t('Reading grade @g (aim for 8 or lower)', { '@g': grade }), null, Drupal.t('Select a long sentence and use AI › Simplify.'));
        sentences.filter((x) => x.w.length > 25).sort((a, b) => b.w.length - a.w.length).slice(0, 3).forEach((x) => {
          add('consider', Drupal.t('Long sentence (@n words): "@text"', { '@n': x.w.length, '@text': `${x.s.slice(0, 80)}…` }), x.el);
        });
      }
    }

    if (data) {
      // 0.33.4: what Page data shows now (Summary is in Page data again),
      // not only the last saved summary.
      const live = summaryField();
      const summary = live ? live.get() : data.summary;
      if (summary === '') {
        add('fix', Drupal.t('No summary'), null, Drupal.t('Cards, search results and shares show the summary. Add one under Page data.'), 'summary');
      }
      if (data.description && data.description.length > 160) {
        add('consider', Drupal.t('Meta description is @n characters (aim for 160 or fewer)', { '@n': data.description.length }), null, Drupal.t('Shorten it under Page data › Metatag.'));
      }
    }
    return items;
  }

  // For "AI suggestions" (page-ideas.js).
  window.meckCheck = { entity, previewDoc, show: (...a) => show(...a), summaryField: () => summaryField() };

  // For tests on the box only (no side effects).
  window.meckPageCheckRun = run;

  // Scrolls the preview to an element and selects its component.
  function show(item, doc, frame) {
    if (!item.el || !item.el.isConnected) {
      return;
    }
    item.el.scrollIntoView({ block: 'center' });
    item.el.classList.add('meck-check-flash');
    setTimeout(() => item.el.classList.remove('meck-check-flash'), 2200);
    setTimeout(() => {
      const box = item.el.getBoundingClientRect();
      const f = frame.getBoundingClientRect();
      // The preview can be zoomed: its own pixels are not the window's.
      const zoom = f.width / (frame.offsetWidth || f.width);
      const x = f.left + (box.left + box.width / 2) * zoom;
      const y = f.top + (box.top + Math.min(box.height / 2, 12)) * zoom;
      let best = null;
      document.querySelectorAll('.componentOverlay').forEach((o) => {
        const r = o.getBoundingClientRect();
        if (x >= r.left && x <= r.right && y >= r.top && y <= r.bottom && (!best || r.width * r.height < best.area)) {
          best = { o, area: r.width * r.height };
        }
      });
      const target = best && (best.o.querySelector(':scope > .canvas--sortable-item') || best.o);
      if (target) {
        target.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true, view: window, clientX: x, clientY: y }));
      }
    }, 350);
  }

  // The Page data Summary field: its rich text editor when it has one
  // (0.33.4; setting the hidden textarea did not reach CKEditor), else the
  // plain box. Null when Page data is not open.
  function summaryField() {
    const box = document.querySelector('textarea[name^="field_summary"], input[name^="field_summary"]');
    // Canvas's own editor has no link to the hidden textarea: use the one
    // editor in the smallest wrapper the two share.
    let editor = null;
    for (let wrap = box && box.parentElement; wrap && wrap !== document.body; wrap = wrap.parentElement) {
      const found = wrap.querySelectorAll('.ck-editor__editable');
      if (found.length) {
        editor = found.length === 1 ? found[0].ckeditorInstance : null;
        break;
      }
    }
    if (editor) {
      return {
        get: () => editor.getData().replace(/<[^>]*>/g, ' ').replace(/&nbsp;/g, ' ').trim(),
        set: (text) => {
          const p = document.createElement('p');
          p.textContent = text;
          editor.setData(p.outerHTML);
          editor.editing.view.focus();
        },
      };
    }
    if (!box) {
      return null;
    }
    return {
      get: () => box.value.replace(/<[^>]*>/g, ' ').trim(),
      set: (text) => {
        const setter = Object.getOwnPropertyDescriptor(Object.getPrototypeOf(box), 'value').set;
        setter.call(box, text);
        box.dispatchEvent(new Event('input', { bubbles: true }));
        box.dispatchEvent(new Event('change', { bubbles: true }));
        box.focus();
      },
    };
  }

  // A summary draft (A07), put in the Page data summary if it is open.
  let csrfToken = null;
  async function draftSummary(out, button) {
    const e = entity();
    if (!e) {
      return;
    }
    button.disabled = true;
    out.textContent = Drupal.t('Writing a draft…');
    try {
      csrfToken = csrfToken || await (await fetch('/session/token', { credentials: 'same-origin' })).text();
      const r = await fetch(`/meck-canvas/page-check/summary/${e.type}/${e.id}`, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-Token': csrfToken } });
      const data = await r.json().catch(() => ({}));
      if (!r.ok || !data.summary) {
        out.textContent = data.error || Drupal.t('No draft. Try again in a moment.');
        return;
      }
      out.textContent = '';
      const p = document.createElement('p');
      p.textContent = data.summary;
      out.appendChild(p);
      if (data.flags && data.flags.length) {
        const f = document.createElement('p');
        f.className = 'meck-check__hint';
        f.textContent = `${Drupal.t('Check:')} ${data.flags.join('; ')}`;
        out.appendChild(f);
      }
      const use = document.createElement('button');
      use.type = 'button';
      use.className = 'meck-check__show';
      use.textContent = Drupal.t('Put it in the summary');
      use.addEventListener('click', () => {
        const field = summaryField();
        if (!field) {
          out.appendChild(document.createTextNode(` ${Drupal.t('Open the Page data tab, then click again.')}`));
          return;
        }
        field.set(data.summary);
        use.textContent = Drupal.t('Added. Check it, then save.');
      });
      const copy = document.createElement('button');
      copy.type = 'button';
      copy.className = 'meck-check__show';
      copy.textContent = Drupal.t('Copy');
      copy.addEventListener('click', () => {
        if (navigator.clipboard) {
          navigator.clipboard.writeText(data.summary);
          copy.textContent = Drupal.t('Copied');
        }
      });
      out.append(use, copy);
    }
    catch (err) {
      out.textContent = Drupal.t('The AI service did not answer. Try again in a moment.');
    }
    finally {
      button.disabled = false;
    }
  }

  // A05: who has trouble because of this, what to do, and words to try.
  let canExplain = false;
  fetch('/meck-canvas/ai/status', { credentials: 'same-origin' })
    .then((r) => (r.ok ? r.json() : {}))
    .then((data) => { canExplain = !!data.explain; })
    .catch(() => {});
  async function explain(item, out, button) {
    button.disabled = true;
    out.textContent = Drupal.t('Asking AI…');
    try {
      const markup = item.el ? item.el.outerHTML.replace(/\s(?:class|style|id|data-[\w-]+)="[^"]*"/g, '').slice(0, 400) : '';
      const a = await window.meckAssist.post('/meck-ai/explain', { rule: item.rule, problem: `${item.title}. ${item.hint}`, markup, page: ((item.el && item.el.ownerDocument.querySelector('h1')) || {}).textContent || '' });
      out.textContent = '';
      const line = (label, words) => {
        const p = document.createElement('p');
        const b = document.createElement('strong');
        b.textContent = `${label} `;
        p.append(b, words);
        out.append(p);
      };
      if (a.who) {
        line(Drupal.t('Why it matters:'), a.who);
      }
      line(Drupal.t('What to do:'), a.how);
      if (a.words) {
        line(Drupal.t('Words to try:'), `"${a.words}"`);
      }
      const p = document.createElement('p');
      p.className = 'meck-check__hint';
      p.textContent = Drupal.t('AI can be wrong. Check it.');
      out.append(p);
      button.hidden = true;
    }
    catch (err) {
      out.textContent = err.message;
      button.disabled = false;
    }
  }

  let dialog = null;
  function close() {
    if (dialog) {
      dialog.remove();
      dialog = null;
    }
  }

  async function check(onPublish) {
    const found = previewDoc();
    if (!found) {
      return null;
    }
    let data = null;
    const e = entity();
    if (e) {
      try {
        const r = await fetch(`/meck-canvas/page-check/${e.type}/${e.id}`, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
        data = r.ok ? await r.json() : null;
      }
      catch (err) {
        data = null;
      }
    }
    const items = run(found.doc, data);
    if (!found.doc.getElementById('meck-check-style')) {
      const style = found.doc.createElement('style');
      style.id = 'meck-check-style';
      style.textContent = '.meck-check-flash{outline:3px solid #bf472d!important;outline-offset:3px;}';
      found.doc.head.appendChild(style);
    }
    return { items, found, onPublish };
  }

  function render(result) {
    close();
    const { items, found, onPublish } = result;
    const fix = items.filter((i) => i.level === 'fix').length;
    const consider = items.length - fix;
    dialog = document.createElement('div');
    dialog.className = 'meck-check';
    dialog.setAttribute('role', 'dialog');
    dialog.setAttribute('aria-modal', 'false');
    dialog.setAttribute('aria-labelledby', 'meck-check-title');
    // 0.33.0: Canvas's review popover closes when you click or focus outside
    // it, which removed its Publish button before "Publish anyway" could use
    // it. The check keeps its own clicks and focus to itself, so the popover
    // (and the Publish button) stay open behind it.
    if (onPublish) {
      ['pointerdown', 'mousedown', 'focusin', 'focusout', 'touchstart'].forEach((type) => {
        dialog.addEventListener(type, (e) => e.stopPropagation());
      });
    }
    const head = document.createElement('div');
    head.className = 'meck-check__head';
    const title = document.createElement('h2');
    title.id = 'meck-check-title';
    title.textContent = items.length
      ? Drupal.t('Page check: @fix to fix, @consider to consider', { '@fix': fix, '@consider': consider })
      : Drupal.t('Page check: nothing found');
    const x = document.createElement('button');
    x.type = 'button';
    x.className = 'meck-check__close';
    x.setAttribute('aria-label', Drupal.t('Close the page check'));
    x.textContent = '×';
    x.addEventListener('click', close);
    head.append(title, x);
    dialog.appendChild(head);
    const list = document.createElement('ul');
    list.className = 'meck-check__list';
    items.forEach((item) => {
      const li = document.createElement('li');
      li.className = `meck-check__item meck-check__item--${item.level}`;
      const t = document.createElement('p');
      t.className = 'meck-check__title';
      t.textContent = `${item.level === 'fix' ? Drupal.t('Fix:') : Drupal.t('Consider:')} ${item.title}`;
      li.appendChild(t);
      if (item.hint) {
        const h = document.createElement('p');
        h.className = 'meck-check__hint';
        h.textContent = item.hint;
        li.appendChild(h);
      }
      if (item.action === 'summary') {
        const d = document.createElement('button');
        d.type = 'button';
        d.className = 'meck-check__show';
        d.textContent = Drupal.t('Draft with AI');
        d.dataset.meckAi = '';
        const out = document.createElement('div');
        out.className = 'meck-check__draft';
        out.setAttribute('aria-live', 'polite');
        d.addEventListener('click', () => draftSummary(out, d));
        li.append(d, out);
      }
      if (item.el) {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'meck-check__show';
        b.textContent = Drupal.t('Show me');
        b.addEventListener('click', () => show(item, found.doc, found.frame));
        li.appendChild(b);
      }
      if (canExplain && item.rule && window.meckAssist) {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'meck-check__show';
        b.textContent = Drupal.t('Explain (AI)');
        b.dataset.meckAi = '';
        const out = document.createElement('div');
        out.className = 'meck-check__draft';
        out.setAttribute('aria-live', 'polite');
        b.addEventListener('click', () => explain(item, out, b));
        li.append(b, out);
      }
      list.appendChild(li);
    });
    if (!items.length) {
      const li = document.createElement('li');
      li.className = 'meck-check__item';
      li.textContent = Drupal.t('No problems found. Editoria11y checks color contrast after publishing.');
      list.appendChild(li);
    }
    dialog.appendChild(list);
    const actions = document.createElement('div');
    actions.className = 'meck-check__actions';
    const again = document.createElement('button');
    again.type = 'button';
    again.textContent = Drupal.t('Check again');
    again.addEventListener('click', async () => {
      const r = await check(onPublish);
      if (r) {
        render(r);
      }
    });
    actions.appendChild(again);
    if (onPublish) {
      const anyway = document.createElement('button');
      anyway.type = 'button';
      anyway.className = 'meck-check__publish';
      anyway.textContent = Drupal.t('Publish anyway');
      anyway.addEventListener('click', async () => {
        anyway.disabled = true;
        anyway.textContent = Drupal.t('Publishing…');
        const ok = await onPublish();
        if (ok) {
          close();
        }
        else {
          anyway.disabled = false;
          anyway.textContent = Drupal.t('Publish anyway');
          const note = document.createElement('p');
          note.className = 'meck-check__hint meck-check__note';
          note.setAttribute('role', 'status');
          note.textContent = Drupal.t('Almost there: click Review at the top right, then Publish. The check will not ask again.');
          if (!actions.querySelector('.meck-check__note')) {
            actions.parentNode.insertBefore(note, actions);
          }
          skipNext = true;
        }
      });
      const first = document.createElement('button');
      first.type = 'button';
      first.textContent = Drupal.t('Fix first');
      first.addEventListener('click', close);
      actions.append(first, anyway);
    }
    dialog.appendChild(actions);
    document.body.appendChild(dialog);
    title.setAttribute('tabindex', '-1');
    title.focus();
    if (window.Drupal && Drupal.announce) {
      Drupal.announce(title.textContent);
    }
  }

  // "Check page" in each panel's Save draft bar.
  function decorate() {
    document.querySelectorAll('.meck-panel-save__row').forEach((row) => {
      if (row.querySelector('.meck-check-open')) {
        return;
      }
      const b = document.createElement('button');
      b.type = 'button';
      b.className = 'meck-panel-save__undo meck-check-open';
      b.textContent = Drupal.t('Check page');
      b.addEventListener('click', async () => {
        const r = await check(null);
        if (r) {
          render(r);
        }
      });
      row.appendChild(b);
    });
  }

  // Publish: check first. Canvas's Publish buttons are in its review popover.
  let bypass = false;
  // After "Publish anyway" could not reach Canvas's button, the next Publish
  // goes straight through.
  let skipNext = false;
  document.addEventListener('click', async (event) => {
    const button = event.target.closest && event.target.closest('button');
    if (!button || bypass || button.closest('.meck-check')) {
      return;
    }
    // The publishing checks (meck_publish_checks) decide on the server, and
    // there is no "Publish anyway" then.
    if (window.drupalSettings && drupalSettings.meckPublishChecksOn) {
      return;
    }
    if (skipNext && /^Publish\b/i.test((button.textContent || '').trim())) {
      skipNext = false;
      close();
      return;
    }
    const text = (button.textContent || '').trim();
    if (!/^Publish\b/i.test(text) || !button.closest('[role="dialog"], [data-radix-popper-content-wrapper], [class*="_popover"], [class*="Popover"]')) {
      return;
    }
    event.preventDefault();
    event.stopImmediatePropagation();
    const label = (button.textContent || '').trim();
    // Publishes: the same button if it is still open, else Canvas's review
    // is opened again and its Publish button clicked. Never an alert.
    const go = async () => {
      const click = (b) => {
        bypass = true;
        try {
          b.click();
        }
        finally {
          setTimeout(() => { bypass = false; }, 0);
        }
      };
      if (button.isConnected) {
        click(button);
        return true;
      }
      const review = [...document.querySelectorAll('button')].find((b) => /^Review \d+ changes?$/i.test((b.textContent || '').trim()));
      if (review) {
        review.click();
        for (let i = 0; i < 20; i++) {
          await new Promise((r) => setTimeout(r, 100));
          const again = [...document.querySelectorAll('button')].find((b) => (b.textContent || '').trim() === label && b.closest('[role="dialog"], [data-radix-popper-content-wrapper], [class*="_popover"], [class*="Popover"]'));
          if (again && !again.disabled) {
            click(again);
            return true;
          }
        }
      }
      Drupal.announce(Drupal.t('Click Review, then Publish.'));
      return false;
    };
    let result = null;
    try {
      result = await check(go);
    }
    catch (e) {
      result = null;
    }
    if (!result || !result.items.length) {
      go();
      return;
    }
    render(result);
  }, true);

  const start = () => {
    decorate();
    let queued = false;
    new MutationObserver(() => {
      if (!queued) {
        queued = true;
        requestAnimationFrame(() => { queued = false; decorate(); });
      }
    }).observe(document.body, { childList: true, subtree: true });
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && dialog) {
        close();
      }
    });
  };
  if (document.body) {
    start();
  }
  else {
    document.addEventListener('DOMContentLoaded', start);
  }
})();
