/**
 * @file
 * "AI suggestions" for the whole page in Canvas (meck_canvas 0.39.0).
 *
 * Beside "Check page". Two buttons in one panel:
 * - Title, summary and description (A07): click an idea to put it in its
 *   Page data field, click it again to put the earlier text back.
 * - Plain-language review (A01): sentences that could be plainer. "Use it"
 *   opens the item the sentence is in and changes the sentence in its
 *   settings; "Put it back" undoes that.
 * Nothing is saved until the editor saves the draft or publishes.
 */
(() => {
  if (window.meckPageIdeas) {
    return;
  }
  window.meckPageIdeas = true;

  let can = {};
  fetch('/meck-canvas/ai/status', { credentials: 'same-origin' })
    .then((r) => (r.ok ? r.json() : {}))
    .then((data) => { can = data; })
    .catch(() => {});

  const tidy = (s) => (s || '').replace(/\s+/g, ' ').trim();
  const wait = (ms) => new Promise((resolve) => { setTimeout(resolve, ms); });
  const make = (tag, cls, words) => {
    const el = document.createElement(tag);
    if (cls) {
      el.className = cls;
    }
    if (words) {
      el.textContent = words;
    }
    if (tag === 'button') {
      el.type = 'button';
    }
    return el;
  };
  const say = (words) => window.Drupal && Drupal.announce && Drupal.announce(words);

  let panel = null;
  let opener = null;
  function close() {
    if (panel) {
      panel.remove();
      panel = null;
      if (opener && opener.isConnected) {
        opener.focus();
      }
    }
  }

  // A block's lines: a line break ends a line, or it would join two words.
  const lines = (el) => {
    const copy = el.cloneNode(true);
    copy.querySelectorAll('br').forEach((br) => br.replaceWith('\n'));
    return el.querySelector('br') ? copy.textContent.split('\n').map(tidy).filter(Boolean) : [tidy(el.textContent)];
  };

  // The words on the page, one block on each line. A block with an address is
  // left out: the AI service may not repeat addresses.
  function blocks(doc) {
    const root = doc.querySelector('main') || doc.body;
    return [...root.querySelectorAll('p, li, td, h2, h3, h4, h5, h6, figcaption')].filter((el) => {
      const t = tidy(el.textContent);
      return t.length > 15 && !el.closest('nav, header, footer, [hidden], [aria-hidden="true"], .visually-hidden') && !el.querySelector('p, li') && !/https?:|www\.|@/.test(t);
    });
  }

  const words = (doc) => [...new Set(blocks(doc).flatMap(lines))].join('\n');

  // Page data fields. The title and description are plain boxes.
  const plain = (el) => ({ get: () => el.value, set: (v) => window.meckAssist.setValue(el, v) });
  const pageField = (name) => {
    if (name === 'summary') {
      return window.meckCheck.summaryField();
    }
    const el = document.querySelector(name === 'title' ? 'input[name="title[0][value]"]' : '[name$="[basic][description]"]');
    return el ? plain(el) : null;
  };

  // Page data is one of the right panel's tabs.
  async function openPageData(name) {
    let field = pageField(name);
    if (!field) {
      const tab = [...document.querySelectorAll('[role="tab"]')].find((t) => /^page data$/i.test(tidy(t.textContent)));
      if (tab) {
        // Radix tabs open on mousedown, not on click.
        tab.dispatchEvent(new MouseEvent('mousedown', { bubbles: true, cancelable: true, button: 0 }));
        tab.click();
      }
      for (let i = 0; i < 20 && !field; i++) {
        await wait(200);
        field = pageField(name);
      }
    }
    return field;
  }

  // Canvas makes a web address from a new title when the page has none. An
  // idea that is put back must not leave its address behind.
  const address = () => document.querySelector('input[name="path[0][alias]"]');
  const keepAddress = (before) => {
    [300, 1500].forEach((ms) => setTimeout(() => {
      const box = address();
      if (box && box.value !== before) {
        window.meckAssist.setValue(box, before);
      }
    }, ms));
  };

  function idea(name, item, list) {
    const card = make('button', 'meck-ai-card', item.text);
    card.setAttribute('aria-pressed', 'false');
    const meta = make('span', 'meck-ai-card__meta', Drupal.t('@n of @max characters', { '@n': item.length, '@max': item.max }));
    card.append(meta);
    if (item.flags && item.flags.length) {
      card.append(make('span', 'meck-ai-card__flag', `${Drupal.t('Check:')} ${item.flags.join('; ')}`));
    }
    card.addEventListener('click', async () => {
      const field = await openPageData(name);
      list.querySelector('.meck-ideas__status')?.remove();
      if (!field) {
        const note = make('p', 'meck-ideas__status', Drupal.t('Open the Page data tab, then click it again. The text was copied.'));
        list.append(note);
        navigator.clipboard?.writeText(item.text).catch(() => {});
        return;
      }
      if (card.getAttribute('aria-pressed') === 'true') {
        field.set(list.dataset.before || '');
        if (name === 'title') {
          keepAddress(list.dataset.address);
        }
        card.setAttribute('aria-pressed', 'false');
        say(Drupal.t('The earlier text is back.'));
        return;
      }
      if (!list.querySelector('[aria-pressed="true"]')) {
        list.dataset.before = field.get();
        list.dataset.address = address()?.value || '';
      }
      list.querySelectorAll('[aria-pressed="true"]').forEach((c) => c.setAttribute('aria-pressed', 'false'));
      field.set(item.text);
      card.setAttribute('aria-pressed', 'true');
      window.meckAssist.pageTookIt();
      say(Drupal.t('Put in the field. Click it again to undo.'));
    });
    return card;
  }

  async function metadata(out, button) {
    const e = window.meckCheck.entity();
    button.disabled = true;
    out.textContent = Drupal.t('Reading the page…');
    try {
      const found = window.meckCheck.previewDoc();
      const text = found ? words(found.doc) : '';
      const { ideas } = await window.meckAssist.post(`/meck-canvas/page-check/summary/${e.type}/${e.id}`, { text });
      out.textContent = '';
      out.append(make('p', 'meck-ai-help', Drupal.t('Click an idea to use it; click it again to put your text back. AI can be wrong: check every one.')));
      const groups = [['title', Drupal.t('Page title'), ideas.titles], ['summary', Drupal.t('Summary'), [ideas.summary]], ['description', Drupal.t('Description for search engines'), [ideas.description]]];
      groups.forEach(([name, label, items]) => {
        const good = items.filter((i) => i && i.text);
        if (!good.length) {
          return;
        }
        const list = make('div', 'meck-ideas__group');
        list.append(make('h3', '', label), ...good.map((i) => idea(name, i, list)));
        out.append(list);
      });
      notes(out, ideas.notes);
    }
    catch (err) {
      out.textContent = err.message;
    }
    button.disabled = false;
  }

  function notes(out, list) {
    if (list && list.length) {
      const ul = make('ul', 'meck-ideas__notes');
      list.forEach((n) => ul.append(make('li', '', n)));
      out.append(make('h3', '', Drupal.t('AI also noticed')), ul);
    }
  }

  const escape = (s) => s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
  const boxes = () => [...(document.querySelector('[class*="_contextualPanel_"]') || document).querySelectorAll('input[type="text"], textarea')].filter((i) => i.name && !i.closest('.meck-ideas'));
  // The settings field that holds a sentence, and the sentence as written.
  function holder(from) {
    for (const input of boxes()) {
      const value = window.meckAssist.read(input) || '';
      const found = [from, escape(from), escape(from).replace(/'/g, '&#039;'), from.replace(/ /g, '\u00a0')].find((f) => value.includes(f));
      if (found) {
        return { input, value, found };
      }
    }
    return null;
  }

  async function replace(from, to, el) {
    let at = holder(from);
    if (!at && el && el.isConnected) {
      const found = window.meckCheck.previewDoc();
      if (found) {
        window.meckCheck.show({ el }, found.doc, found.frame);
      }
      // The settings can take 10 seconds on a slow server. Once their boxes
      // are there and none holds the sentence, waiting longer is no use.
      let ready = 0;
      for (let i = 0; i < 100 && !at && ready < 10; i++) {
        await wait(200);
        at = holder(from);
        const item = /\/component\//.test(window.location.pathname);
        ready += item && boxes().some((i) => i.offsetParent) ? 1 : 0;
      }
    }
    if (!at) {
      return false;
    }
    const html = at.found !== from || /<[a-z]/i.test(at.value);
    window.meckAssist.write(at.input, at.value.replace(at.found, () => (html ? escape(to) : to)));
    await window.meckAssist.pageTookIt();
    return true;
  }

  function sentence(s) {
    const li = make('li', 'meck-check__item meck-check__item--consider');
    li.append(make('p', 'meck-ideas__old', s.original), make('p', 'meck-check__title', s.proposed));
    if (s.reason) {
      li.append(make('p', 'meck-check__hint', s.reason));
    }
    const use = make('button', 'meck-check__show', Drupal.t('Use it'));
    const find = make('button', 'meck-check__show', Drupal.t('Show me'));
    const status = make('p', 'meck-ideas__status');
    status.setAttribute('role', 'status');
    // The block is looked up each time: Canvas draws the page again.
    const at = (words) => {
      const found = window.meckCheck.previewDoc();
      return found ? { found, el: blocks(found.doc).find((b) => lines(b).join(' ').includes(words)) } : {};
    };
    let used = false;
    find.addEventListener('click', () => {
      const { found, el } = at(used ? s.proposed : s.original);
      if (el) {
        window.meckCheck.show({ el }, found.doc, found.frame);
      }
      else {
        status.textContent = Drupal.t('This sentence is no longer on the page.');
      }
    });
    use.addEventListener('click', async () => {
      const [from, to] = used ? [s.proposed, s.original] : [s.original, s.proposed];
      use.disabled = true;
      status.textContent = Drupal.t('Changing it…');
      const ok = await replace(from, to, at(from).el);
      use.disabled = false;
      if (!ok) {
        status.textContent = Drupal.t('It could not be changed from here: part of the sentence is a link or bold, or it is in a shared item. The new wording was copied. Change it by hand.');
        navigator.clipboard?.writeText(to).catch(() => {});
        return;
      }
      used = !used;
      use.textContent = used ? Drupal.t('Put it back') : Drupal.t('Use it');
      status.textContent = used ? Drupal.t('Changed. Check it, then save the draft.') : Drupal.t('Your text is back.');
    });
    li.append(use, find, status);
    return li;
  }

  async function review(out, button) {
    const e = window.meckCheck.entity();
    const found = window.meckCheck.previewDoc();
    if (!found) {
      return;
    }
    button.disabled = true;
    out.textContent = Drupal.t('Reading the page…');
    try {
      const text = words(found.doc);
      const data = await window.meckAssist.post(`/meck-canvas/ai/review/${e.type}/${e.id}`, { text });
      out.textContent = '';
      if (!data.suggestions.length) {
        out.append(make('p', 'meck-ai-help', Drupal.t('No better wording to suggest. It already reads well.')));
      }
      else {
        out.append(make('p', 'meck-ai-help', Drupal.t('Numbers, dates, addresses and links never change. AI can be wrong: check every one.')));
        const ul = make('ul', 'meck-check__list');
        data.suggestions.forEach((s) => ul.append(sentence(s)));
        out.append(ul);
      }
      if (data.part) {
        out.append(make('p', 'meck-ai-help', Drupal.t('This is a long page, so only the first part was reviewed.')));
      }
      notes(out, data.notes);
    }
    catch (err) {
      out.textContent = err.message;
    }
    button.disabled = false;
  }

  function open(from) {
    close();
    opener = from;
    panel = make('div', 'meck-check meck-ideas');
    panel.setAttribute('role', 'dialog');
    panel.setAttribute('aria-modal', 'false');
    panel.setAttribute('aria-labelledby', 'meck-ideas-title');
    const head = make('div', 'meck-check__head');
    const title = make('h2', '', Drupal.t('AI suggestions'));
    title.id = 'meck-ideas-title';
    title.tabIndex = -1;
    const x = make('button', 'meck-check__close', '×');
    x.setAttribute('aria-label', Drupal.t('Close AI suggestions'));
    x.addEventListener('click', close);
    head.append(title, x);
    const body = make('div', 'meck-ideas__body');
    body.append(make('p', 'meck-ai-help', Drupal.t('Suggestions only. Nothing is saved or published until you do it.')));
    const part = (label, run) => {
      const button = make('button', '', label);
      const out = make('div', 'meck-ideas__out');
      out.setAttribute('aria-live', 'polite');
      button.addEventListener('click', () => run(out, button));
      body.append(button, out);
    };
    if (can.metadata) {
      part(Drupal.t('Suggest title, summary and description'), metadata);
    }
    if (can.review) {
      part(Drupal.t('Plain-language review'), review);
    }
    panel.append(head, body);
    panel.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') {
        close();
      }
    });
    document.body.append(panel);
    title.focus();
  }

  function decorate() {
    if ((!can.metadata && !can.review) || !window.meckCheck || !window.meckAssist) {
      return;
    }
    document.querySelectorAll('.meck-panel-save__row').forEach((row) => {
      if (row.querySelector('.meck-ideas-open')) {
        return;
      }
      const b = make('button', 'meck-panel-save__undo meck-ideas-open', Drupal.t('AI suggestions'));
      b.addEventListener('click', () => open(b));
      row.append(b);
    });
  }
  setInterval(decorate, 700);
})();
