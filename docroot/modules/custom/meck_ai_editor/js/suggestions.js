/**
 * @file
 * "Use" and "Apply" for AI suggestions on the content form (meck_ai_editor).
 *
 * Fills the field in the form only; nothing is saved until the editor
 * saves. Text with an editor (CKEditor 5) is changed through the editor.
 */
((Drupal, once) => {
  const field = (name) => document.querySelector(`[name="${CSS.escape(name)}"]`);
  const editorFor = (el) => {
    const id = el && el.getAttribute('data-ckeditor5-id');
    return id && Drupal.CKEditor5Instances ? Drupal.CKEditor5Instances.get(id) : null;
  };
  const escape = (s) => s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

  Drupal.behaviors.meckAiEditor = {
    attach(context) {
      once('meck-ai-use', '[data-meck-ai-use]', context).forEach((button) => {
        button.addEventListener('click', () => {
          const el = field(button.dataset.meckAiUse);
          if (!el) return;
          const value = button.dataset.value;
          const editor = editorFor(el);
          if (editor) editor.setData(`<p>${escape(value)}</p>`);
          else {
            el.value = value;
            el.dispatchEvent(new Event('input', { bubbles: true }));
            el.dispatchEvent(new Event('change', { bubbles: true }));
          }
          button.textContent = Drupal.t('Used');
          button.disabled = true;
        });
      });
      once('meck-ai-apply', '[data-meck-ai-apply]', context).forEach((button) => {
        button.addEventListener('click', () => {
          const el = field(button.dataset.meckAiApply);
          if (!el) return;
          const from = button.dataset.from;
          const to = button.dataset.to;
          const editor = editorFor(el);
          const html = editor ? editor.getData() : el.value;
          // The sentence as written in the HTML (text only, or escaped).
          const forms = [from, escape(from)];
          const found = forms.find((f) => html.includes(f));
          if (!found) {
            button.textContent = Drupal.t('Not found: edit by hand');
            button.disabled = true;
            return;
          }
          const next = html.replace(found, found === from ? to : escape(to));
          if (editor) editor.setData(next);
          else el.value = next;
          button.textContent = Drupal.t('Applied');
          button.disabled = true;
          button.closest('li')?.classList.add('is-applied');
        });
      });
    },
  };
})(Drupal, once);
