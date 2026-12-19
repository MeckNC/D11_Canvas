/**
 * @file
 * AI suggestion cards on the content form (meck_ai_editor 0.3.0).
 *
 * Click a card to put the suggestion in its field; click it again to put
 * the earlier text back. Choosing another title card replaces the first.
 * Fills the form only; nothing is saved until the editor saves. Text with
 * an editor (CKEditor 5) is changed through the editor.
 */
((Drupal, once) => {
  const field = (name) => document.querySelector(`[name="${CSS.escape(name)}"]`);
  const editorFor = (el) => {
    const id = el && el.getAttribute('data-ckeditor5-id');
    return id && Drupal.CKEditor5Instances ? Drupal.CKEditor5Instances.get(id) : null;
  };
  const escape = (s) => s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
  const read = (el) => {
    const editor = editorFor(el);
    return editor ? editor.getData() : el.value;
  };
  const write = (el, value, html) => {
    const editor = editorFor(el);
    if (editor) {
      editor.setData(html ? value : `<p>${escape(value)}</p>`);
      return;
    }
    el.value = value;
    el.dispatchEvent(new Event('input', { bubbles: true }));
    el.dispatchEvent(new Event('change', { bubbles: true }));
  };
  // The field's text before the first suggestion was used, for undo.
  const before = new Map();

  const setPressed = (card, pressed) => {
    card.setAttribute('aria-pressed', pressed ? 'true' : 'false');
    const action = card.querySelector('.meck-ai-card__action');
    if (action) {
      action.textContent = pressed ? action.dataset.done : action.dataset.idle;
    }
  };
  // Open the collapsed sections (and tabs) a field is in, so the editor
  // sees what changed; the search description is in Metatag > Basic tags.
  const reveal = (el) => {
    for (let node = el.parentElement; node; node = node.parentElement) {
      if (node.tagName === 'DETAILS' && !node.open) {
        node.open = true;
        node.querySelector(':scope > summary')?.setAttribute('aria-expanded', 'true');
      }
      if (node.id && node.offsetParent === null) {
        document.querySelector(`a[href="#${CSS.escape(node.id)}"]`)?.click();
      }
    }
  };
  const flash = (el) => {
    reveal(el);
    const box = el.closest('.form-item, .js-form-item, .form-wrapper') || el;
    box.classList.remove('meck-ai-filled');
    // Restart the highlight.
    void box.offsetWidth;
    box.classList.add('meck-ai-filled');
    setTimeout(() => box.classList.remove('meck-ai-filled'), 2500);
    const rect = box.getBoundingClientRect();
    if (rect.bottom < 0 || rect.top > window.innerHeight) {
      box.scrollIntoView({ block: 'center', behavior: 'smooth' });
    }
  };
  const label = (card) => card.querySelector('.meck-ai-card__label')?.textContent || '';

  Drupal.behaviors.meckAiEditor = {
    attach(context) {
      once('meck-ai-use', '[data-meck-ai-use]', context).forEach((card) => {
        card.addEventListener('click', () => {
          const name = card.dataset.meckAiUse;
          const el = field(name);
          if (!el) {
            return;
          }
          if (card.getAttribute('aria-pressed') === 'true') {
            write(el, before.get(name) ?? '', true);
            before.delete(name);
            setPressed(card, false);
            flash(el);
            Drupal.announce(Drupal.t('@label removed; the earlier text is back.', { '@label': label(card) }));
            return;
          }
          if (!before.has(name)) {
            before.set(name, read(el));
          }
          document.querySelectorAll(`[data-meck-ai-use="${CSS.escape(name)}"][aria-pressed="true"]`).forEach((other) => setPressed(other, false));
          write(el, card.dataset.value, false);
          setPressed(card, true);
          flash(el);
          Drupal.announce(Drupal.t('@label put in the field. Click it again to undo.', { '@label': label(card) }));
        });
      });

      once('meck-ai-apply', '[data-meck-ai-apply]', context).forEach((card) => {
        card.addEventListener('click', () => {
          const el = field(card.dataset.meckAiApply);
          if (!el) {
            return;
          }
          const undo = card.getAttribute('aria-pressed') === 'true';
          const from = undo ? card.dataset.to : card.dataset.from;
          const to = undo ? card.dataset.from : card.dataset.to;
          const html = read(el);
          // The sentence as written in the HTML (text only, or escaped).
          const found = [from, escape(from)].find((f) => html.includes(f));
          if (!found) {
            const action = card.querySelector('.meck-ai-card__action');
            if (action) {
              action.textContent = Drupal.t('Text has changed here; edit by hand');
            }
            card.classList.add('is-missing');
            Drupal.announce(Drupal.t('That sentence is no longer in the text; edit it by hand.'));
            return;
          }
          write(el, html.replace(found, found === from ? to : escape(to)), true);
          setPressed(card, !undo);
          flash(el);
          Drupal.announce(undo ? Drupal.t('Change undone.') : Drupal.t('Change applied. Click it again to undo.'));
        });
      });
    },
  };
})(Drupal, once);
