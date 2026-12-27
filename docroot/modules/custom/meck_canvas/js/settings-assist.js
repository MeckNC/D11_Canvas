/**
 * @file
 * Alt text choice and AI suggestions in Canvas's settings panel (0.24.0).
 *
 * - Under a photo's "Alternative text": what screen readers will read (the
 *   DAM description), or a warning when the photo has none. "Alt text for
 *   this block" shows only with "Write alt text for this block only", with a
 *   "Suggest alt text" button (A06).
 * - Under short text fields (title, tag, text…): a "Suggest" button (A01).
 *   Suggestions show as cards; clicking one fills the field, clicking it
 *   again puts the earlier text back. Nothing is saved until the editor
 *   saves the draft or publishes.
 */
(() => {
  const PREFIX = 'canvas_component_props[';
  const SKIP = /url|_id\]|anchor|image_alt|icon|color|style|level|display|layout/;
  const altCache = new Map();
  let token = null;
  // 0.24.1: whether this user gets AI suggestions. Canvas builds its own
  // page, so drupalSettings from page attachments never reach it: ask.
  let ai = false;
  fetch('/meck-canvas/ai/status', { credentials: 'same-origin' })
    .then((r) => (r.ok ? r.json() : {}))
    .then((data) => { ai = !!data.aiEditor; })
    .catch(() => {});

  const csrf = async () => {
    if (!token) {
      token = await (await fetch('/session/token', { credentials: 'same-origin' })).text();
    }
    return token;
  };
  const post = async (url, data) => {
    const response = await fetch(url, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': await csrf() },
      body: JSON.stringify(data),
    });
    const json = await response.json().catch(() => ({}));
    if (!response.ok) {
      throw new Error(json.error || 'The AI service did not answer. Try again in a moment.');
    }
    return json;
  };

  // Set a field the way typing would, so Canvas saves it.
  const setValue = (el, value) => {
    const proto = el.tagName === 'TEXTAREA' ? HTMLTextAreaElement.prototype : HTMLInputElement.prototype;
    Object.getOwnPropertyDescriptor(proto, 'value').set.call(el, value);
    el.dispatchEvent(new Event('input', { bubbles: true }));
    el.dispatchEvent(new Event('change', { bubbles: true }));
  };

  // 0.38.1: formatted text. The field with the name is a hidden copy behind
  // the editor; Canvas only sees changes made in the editor itself. Looked up
  // each time, because Canvas can rebuild the editor.
  const editorOf = (input) => {
    const live = (input.name && document.getElementsByName(input.name)[0]) || input;
    let host = live.parentElement;
    for (let i = 0; host && i < 5; i++, host = host.parentElement) {
      const found = host.querySelectorAll('.ck-editor__editable');
      if (found.length) {
        return found.length === 1 ? found[0].ckeditorInstance || null : null;
      }
    }
    return null;
  };
  const read = (input) => { const editor = editorOf(input); return editor ? editor.getData() : input.value; };
  const write = (input, value) => {
    const editor = editorOf(input);
    if (editor) {
      // Undo in the editor's toolbar works.
      editor.data.set(value, { batchType: { isUndoable: true } });
    }
    else {
      setValue(input, value);
    }
  };
  // The suggestion with its formatting, as inline elements for a button:
  // links are underlined words there, not links.
  const preview = (html) => {
    const out = document.createElement('span');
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
        const el = document.createElement({ strong: 'strong', em: 'em', a: 'u', br: 'br' }[tag] || 'span');
        if (tag === 'p' || tag === 'li') {
          el.className = 'meck-ai-card__block';
          el.append(tag === 'li' ? '• ' : '');
        }
        copy(node, el);
        to.append(el);
      });
    };
    copy(new DOMParser().parseFromString(html, 'text/html').body, out);
    return out;
  };

  // 0.38.2: Canvas holds a change back while it believes a Drupal request is
  // running ("ajaxing") and sends it when that request reports that it ended.
  // A request that never reports leaves the field changed and the page not.
  // When a change is held and nothing is running, end the wait; when the page
  // still does not take it, say so.
  const pageTookIt = (tries = 0) => new Promise((resolve) => {
    setTimeout(() => {
      const held = document.body.hasAttribute('data-canvas-layout-request-in-progress')
        && !(window.drupalSettings?.canvas?.canvasLayoutRequestInProgress || []).length;
      const instances = (window.Drupal?.ajax?.instances || []).filter((i) => i && i.ajaxing);
      if (!held || !instances.length) {
        resolve(true);
        return;
      }
      if (!window.jQuery || !window.jQuery.active) {
        instances.forEach((i) => { i.ajaxing = false; });
        document.dispatchEvent(new CustomEvent('drupalAjaxStop'));
        resolve(true);
        return;
      }
      resolve(tries < 12 ? pageTookIt(tries + 1) : false);
    }, 900);
  });
  const NOT_TAKEN = 'The page has not updated yet. Save the draft and reload Canvas, then check this text.';

  // For "AI suggestions" and the page check (0.39.0).
  window.meckAssist = { read, write, setValue, post, pageTookIt };

  const uuidOf = (name) => (name.match(/^canvas_component_props\[([^\]]+)\]/) || [])[1];
  const field = (uuid, prop) => document.querySelector(`[name="${PREFIX}${uuid}][${prop}][0][value]"]`);
  const wrapperOf = (el) => el.closest('.js-form-item, .form-item, [class*="formElement"]') || el.parentElement;
  const labelOf = (el) => {
    const label = el.id ? document.querySelector(`label[for="${CSS.escape(el.id)}"]`) : null;
    return (label ? label.textContent : (el.getAttribute('aria-label') || 'Text')).replace(/\*/g, '').trim();
  };
  const note = (host, cls) => {
    let el = host.querySelector(`:scope > .${cls}`);
    if (!el) {
      el = document.createElement('div');
      el.className = cls;
      host.appendChild(el);
    }
    return el;
  };

  // Alternative text under a photo.
  async function photoAlt(select) {
    const uuid = uuidOf(select.name);
    const host = wrapperOf(select);
    const custom = field(uuid, 'image_alt');
    const customWrap = custom ? wrapperOf(custom) : null;
    const mode = select.value || 'media';
    if (customWrap) {
      customWrap.hidden = mode !== 'custom';
      if (mode === 'custom' && ai) {
        suggestAlt(uuid, custom, customWrap);
      }
    }
    const hint = note(host, 'meck-alt-hint');
    const target = document.querySelector(`[name="${PREFIX}${uuid}][image][selection][0][target_id]"]`);
    const mid = target && target.value;
    if (!mid) {
      hint.hidden = true;
      return;
    }
    hint.hidden = false;
    if (!altCache.has(mid)) {
      altCache.set(mid, fetch(`/meck-canvas/photo-alt/${mid}`, { credentials: 'same-origin' }).then((r) => (r.ok ? r.json() : { alt: '' })).catch(() => ({ alt: '' })));
    }
    const info = await altCache.get(mid);
    let text;
    let warn = false;
    if (mode === 'decorative') {
      text = 'Screen readers skip this photo.';
    }
    else if (mode === 'custom') {
      text = custom && custom.value.trim() ? `Screen readers will read: "${custom.value.trim()}"` : 'Write the alt text below.';
      warn = !(custom && custom.value.trim());
    }
    else if (info.alt) {
      text = `Screen readers will read the photo's own alt text${info.dam ? ' (its DAM description)' : ''}: "${info.alt}"`;
    }
    else {
      text = `This photo has no alt text${info.dam ? ' in the DAM' : ''}. Choose "Write alt text for this block only" and describe it, or "Decorative" if the text next to it already says what it shows. The page cannot be published until then.`;
      warn = true;
    }
    if (hint.textContent !== text) {
      hint.textContent = text;
    }
    hint.classList.toggle('meck-alt-hint--warn', warn);
  }

  function suggestAlt(uuid, input, wrap) {
    if (wrap.querySelector('.meck-ai-suggest--alt')) {
      return;
    }
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'meck-ai-suggest meck-ai-suggest--alt';
    button.textContent = 'Suggest alt text (AI)';
    const status = document.createElement('div');
    status.className = 'meck-ai-status';
    status.setAttribute('aria-live', 'polite');
    button.addEventListener('click', async () => {
      const target = document.querySelector(`[name="${PREFIX}${uuid}][image][selection][0][target_id]"]`);
      if (!target || !target.value) {
        status.textContent = 'Choose a photo first.';
        return;
      }
      const context = ['title', 'tag', 'text', 'subtitle'].map((p) => field(uuid, p)?.value || '').filter(Boolean).join(' — ');
      button.disabled = true;
      status.textContent = 'Looking at the photo…';
      try {
        const result = await post(`/meck-ai/alt-text/${target.value}`, { context });
        if (result.decorative) {
          status.textContent = 'The AI thinks this photo is decorative. If the text next to it already says what it shows, choose "Decorative".';
        }
        else if (result.alt) {
          const before = input.value;
          setValue(input, result.alt);
          pageTookIt();
          status.textContent = 'Suggestion filled in. Check it: AI can be wrong. ';
          const undo = document.createElement('button');
          undo.type = 'button';
          undo.className = 'meck-ai-undo';
          undo.textContent = 'Put back the earlier text';
          undo.addEventListener('click', () => { setValue(input, before); status.textContent = 'The earlier text is back.'; });
          status.appendChild(undo);
        }
        else {
          status.textContent = 'No suggestion this time. Try again or write it yourself.';
        }
      }
      catch (e) {
        status.textContent = e.message;
      }
      button.disabled = false;
    });
    wrap.append(button, status);
  }

  // A01 Suggest under short text fields.
  function suggestText(input) {
    const wrap = wrapperOf(input);
    if (!wrap || wrap.querySelector(':scope > .meck-ai-suggest')) {
      return;
    }
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'meck-ai-suggest';
    button.textContent = 'Suggest (AI)';
    button.title = `Suggest plainer wording for ${labelOf(input)}, in AP style`;
    const cards = document.createElement('div');
    cards.className = 'meck-ai-cards';
    cards.setAttribute('aria-live', 'polite');
    let original = null;
    button.addEventListener('click', async () => {
      const text = read(input).trim();
      // Also HTML in a plain box (a text format with no editor).
      const rich = !!editorOf(input) || /<(p|a|ul|ol|strong|em|br)\b/i.test(text);
      if (!text) {
        cards.textContent = 'Type something first, then ask for suggestions.';
        return;
      }
      // A rewrite of the whole field keeps only simple formatting.
      if (rich && /<(?!\/?(p|ul|ol|li|strong|em|a|br)\b)[a-z]/i.test(text)) {
        cards.textContent = 'This text has headings, a table, a photo or other formatting that a full rewrite would lose. Select the part to change, then use the AI button on the toolbar.';
        return;
      }
      button.disabled = true;
      cards.textContent = 'Thinking…';
      try {
        const uuid = uuidOf(input.name);
        const context = ['title', 'tag', 'text'].map((p) => field(uuid, p)).filter((f) => f && f !== input).map((f) => f.value).join(' — ');
        const max = Number(input.getAttribute('maxlength')) || 0;
        let result;
        if (rich) {
          // The same checked rewrite as the AI menu on the editor's toolbar:
          // it keeps links, numbers and notes for missing facts.
          const reply = await post('/meck-ai/rewrite', { html: text, action: 'simplify', context: '' });
          result = { options: reply.html ? [{ text: reply.html }] : [] };
        }
        else {
          result = await post('/meck-canvas/ai/text', { text, label: labelOf(input), context, max });
        }
        cards.textContent = '';
        original = read(input);
        if (!result.options || !result.options.length) {
          cards.textContent = 'No better wording to suggest. It already reads well.';
        }
        (result.options || []).forEach((option) => {
          const card = document.createElement('button');
          card.type = 'button';
          card.className = 'meck-ai-card';
          card.setAttribute('aria-pressed', 'false');
          if (rich) {
            card.append(preview(option.text));
          }
          else {
            card.textContent = option.text;
          }
          if (option.flags && option.flags.length) {
            const flag = document.createElement('span');
            flag.className = 'meck-ai-card__flag';
            flag.textContent = option.flags.join('; ');
            card.appendChild(flag);
          }
          card.addEventListener('click', () => {
            const on = card.getAttribute('aria-pressed') === 'true';
            cards.querySelectorAll('.meck-ai-card').forEach((c) => c.setAttribute('aria-pressed', 'false'));
            if (on) {
              write(input, original);
            }
            else {
              write(input, option.text);
              card.setAttribute('aria-pressed', 'true');
            }
            pageTookIt().then((ok) => {
              cards.querySelector('.meck-ai-late')?.remove();
              if (!ok) {
                const late = document.createElement('p');
                late.className = 'meck-ai-help meck-ai-late';
                late.textContent = NOT_TAKEN;
                cards.append(late);
              }
            });
          });
          cards.appendChild(card);
        });
        if (result.options && result.options.length) {
          const help = document.createElement('p');
          help.className = 'meck-ai-help';
          help.textContent = 'Click a suggestion to use it; click it again to put your text back. AI can be wrong: check every suggestion.';
          cards.prepend(help);
        }
      }
      catch (e) {
        cards.textContent = e.message;
      }
      button.disabled = false;
    });
    wrap.append(button, cards);
  }

  function scan() {
    const panel = document.querySelector('[class*="_contextualPanel_"]');
    if (!panel) {
      return;
    }
    panel.querySelectorAll(`select[name^="${PREFIX}"][name$="[image_alt_mode]"]`).forEach((select) => {
      if (!select.dataset.meckAlt) {
        select.dataset.meckAlt = '1';
        select.addEventListener('change', () => photoAlt(select));
      }
      photoAlt(select);
    });
    if (!ai) {
      return;
    }
    panel.querySelectorAll(`input[type="text"][name^="${PREFIX}"][name$="[0][value]"], textarea[name^="${PREFIX}"][name$="[0][value]"]`).forEach((input) => {
      const prop = (input.name.match(/\]\[([^\]]+)\]\[0\]\[value\]$/) || [])[1] || '';
      if (prop && !SKIP.test(`${prop}]`) && !input.closest('[data-canvas-editor-for], .ck-editor')) {
        suggestText(input);
      }
    });
  }

  const start = () => { setInterval(scan, 700); };
  if (document.body) {
    start();
  }
  else {
    document.addEventListener('DOMContentLoaded', start);
  }
})();
