/**
 * @file
 * "Suggest alt text (AI)" under every image picker's custom alt text (0.5.0).
 *
 * The Meck image pickers (Layout Builder blocks and Meck blocks in Canvas)
 * share one "Alt text for this block" field (AltText). This adds a button
 * under it that asks A06 for a draft from the picked photo and fills the
 * field, with a way to put the earlier text back. The editor saves it.
 */
(() => {
  let token = null;
  const csrf = async () => {
    if (!token) {
      token = await (await fetch('/session/token', { credentials: 'same-origin' })).text();
    }
    return token;
  };

  const setValue = (el, value) => {
    const proto = el.tagName === 'TEXTAREA' ? HTMLTextAreaElement.prototype : HTMLInputElement.prototype;
    Object.getOwnPropertyDescriptor(proto, 'value').set.call(el, value);
    el.dispatchEvent(new Event('input', { bubbles: true }));
    el.dispatchEvent(new Event('change', { bubbles: true }));
  };

  // The picked photo nearest before the field: "media:ID" -> ID.
  const mediaFor = (input) => {
    for (let box = input.parentElement; box && box !== document.body; box = box.parentElement) {
      const pickers = [...box.querySelectorAll('[data-mmp-picker-value]')].filter((p) => /^media:\d+$/.test(p.value || ''));
      if (pickers.length) {
        const before = pickers.filter((p) => p.compareDocumentPosition(input) & Node.DOCUMENT_POSITION_FOLLOWING);
        const picked = (before.length ? before[before.length - 1] : pickers[0]).value;
        return { id: picked.slice(6), box };
      }
    }
    return null;
  };

  const contextFor = (box) => [...box.querySelectorAll('input[type="text"]')]
    .filter((i) => /title|heading|name|label|caption/i.test(i.name || '') && !/alt|url|link|anchor/i.test(i.name || '') && i.value.trim())
    .slice(0, 3).map((i) => i.value.trim()).join(' — ');

  function decorate(input) {
    if (input.dataset.meckAltAi) {
      return;
    }
    input.dataset.meckAltAi = '1';
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'meck-ai-suggest meck-ai-suggest--alt button button--small';
    button.textContent = 'Suggest alt text (AI)';
    const status = document.createElement('div');
    status.className = 'meck-ai-status';
    status.setAttribute('aria-live', 'polite');
    button.addEventListener('click', async () => {
      const found = mediaFor(input);
      if (!found) {
        status.textContent = 'Choose a photo first.';
        return;
      }
      button.disabled = true;
      status.textContent = 'Looking at the photo…';
      try {
        const response = await fetch(`/meck-ai/alt-text/${found.id}`, {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': await csrf() },
          body: JSON.stringify({ context: contextFor(found.box) }),
        });
        const result = await response.json().catch(() => ({}));
        if (!response.ok) {
          throw new Error(result.error || 'The AI service did not answer. Try again in a moment.');
        }
        if (result.decorative) {
          status.textContent = 'The AI thinks this photo is decorative. If the text next to it already says what it shows, choose "Decorative".';
        }
        else if (result.alt) {
          const before = input.value;
          setValue(input, result.alt);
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
    const wrap = input.closest('.js-form-item, .form-item') || input.parentElement;
    wrap.append(button, status);
  }

  const scan = () => {
    document.querySelectorAll('input[data-meck-alt-input]').forEach(decorate);
  };
  if (window.Drupal && Drupal.behaviors) {
    Drupal.behaviors.meckAltSuggest = { attach: scan };
  }
  // Canvas draws forms without behaviors: look again now and then.
  setInterval(scan, 800);
})();
