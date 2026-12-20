/**
 * @file
 * The AI menu in the editor toolbar (meck_ai_editor 0.6.0).
 *
 * CKEditor 5 plugin, hand-written, no build step, in every editor (content
 * forms and Drupal Canvas). For people who may use the AI editor, an "AI"
 * button joins the toolbar. Select text, choose Simplify, Shorten, Fix AP
 * style or Make it a list, and A01's suggestion shows under the editor.
 * Replace puts it in place of the selection (Undo works as usual); Try
 * again asks for another; Cancel closes. Nothing is saved by this.
 */
(function (Drupal) {
  'use strict';

  const { Plugin } = CKEditor5.dll('./src/core.js');
  const { ButtonView } = CKEditor5.dll('./src/ui.js');
  const { LiveRange } = CKEditor5.dll('./src/engine.js');

  const ACTIONS = [
    ['simplify', 'Simplify'],
    ['shorten', 'Shorten'],
    ['ap', 'Fix AP style'],
    ['list', 'Make it a list'],
  ];

  let status = null;
  const allowed = () => {
    status = status || fetch(Drupal.url('meck-ai/status'), { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then((r) => (r.ok ? r.json() : { aiEditor: false }))
      .catch(() => ({ aiEditor: false }));
    return status;
  };
  let token = null;
  const csrf = async () => {
    if (!token) {
      token = await (await fetch(Drupal.url('session/token'), { credentials: 'same-origin' })).text();
    }
    return token;
  };

  const plain = (html) => {
    const box = document.createElement('div');
    box.innerHTML = html;
    return (box.textContent || '').replace(/\s+/g, ' ').trim();
  };

  class MeckAiText extends Plugin {
    static get pluginName() {
      return 'MeckAiText';
    }

    afterInit() {
      const editor = this.editor;
      allowed().then((s) => {
        if (!s || !s.aiEditor) {
          return;
        }
        const add = () => {
          const toolbar = editor.ui.view.toolbar;
          if (!toolbar || this.button) {
            return;
          }
          const button = new ButtonView(editor.locale);
          button.set({
            label: Drupal.t('AI'),
            withText: true,
            tooltip: Drupal.t('AI help: simplify, shorten, fix AP style or make a list'),
            class: 'meck-ai-text__button',
          });
          button.on('execute', () => this.toggle());
          toolbar.items.add(button);
          this.button = button;
        };
        if (editor.state === 'ready') {
          add();
        }
        else {
          editor.once('ready', add);
        }
      });
      editor.on('destroy', () => this.release());
      // The last text selected in this editor, kept when focus moves to the
      // AI panel (clicking a button can collapse the editor's selection).
      editor.model.document.selection.on('change:range', () => {
        const selection = editor.model.document.selection;
        if (!selection.isCollapsed) {
          (this.lastRanges || []).forEach((r) => r.detach());
          this.lastRanges = [...selection.getRanges()].map((r) => LiveRange.fromRange(r));
          this.lastSource = editor.data.stringify(editor.model.getSelectedContent(selection));
        }
      });
    }

    panel() {
      if (this.box) {
        return this.box;
      }
      const editor = this.editor;
      const box = document.createElement('div');
      box.className = 'meck-ai-text';
      box.hidden = true;
      box.setAttribute('role', 'region');
      box.setAttribute('aria-label', Drupal.t('AI help'));
      const row = document.createElement('div');
      row.className = 'meck-ai-text__actions';
      const lists = !!editor.commands.get('bulletedList');
      ACTIONS.forEach(([key, label]) => {
        if (key === 'list' && !lists) {
          return;
        }
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'meck-ai-text__action';
        b.textContent = Drupal.t(label);
        b.addEventListener('mousedown', (e) => e.preventDefault());
        b.addEventListener('click', () => this.ask(key));
        row.appendChild(b);
      });
      const msg = document.createElement('p');
      msg.className = 'meck-ai-text__status';
      msg.setAttribute('aria-live', 'polite');
      msg.textContent = Drupal.t('Select text in the editor, then choose what to do with it.');
      const heading = document.createElement('p');
      heading.className = 'meck-ai-text__heading';
      heading.textContent = Drupal.t('AI help');
      const preview = document.createElement('div');
      preview.className = 'meck-ai-text__preview';
      preview.hidden = true;
      const notes = document.createElement('p');
      notes.className = 'meck-ai-text__notes';
      notes.hidden = true;
      const choices = document.createElement('div');
      choices.className = 'meck-ai-text__choices';
      choices.hidden = true;
      [['replace', 'Replace'], ['again', 'Try again'], ['cancel', 'Cancel']].forEach(([key, label]) => {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = `meck-ai-text__action${key === 'replace' ? ' meck-ai-text__action--primary' : ''}`;
        b.textContent = Drupal.t(label);
        b.addEventListener('mousedown', (e) => e.preventDefault());
        b.addEventListener('click', () => this[key]());
        choices.appendChild(b);
      });
      box.append(heading, row, msg, preview, notes, choices);
      const host = editor.ui.view.element;
      host.parentNode.insertBefore(box, host.nextSibling);
      Object.assign(this, { box, msg, preview, notes, choices });
      return box;
    }

    toggle() {
      const box = this.panel();
      box.hidden = !box.hidden;
      if (!box.hidden) {
        box.querySelector('button').focus();
      }
      else {
        this.cancel();
      }
    }

    async ask(action) {
      const editor = this.editor;
      const selection = editor.model.document.selection;
      if (action !== 'again') {
        this.release();
        if (!selection.isCollapsed) {
          this.ranges = [...selection.getRanges()].map((r) => LiveRange.fromRange(r));
          this.source = editor.data.stringify(editor.model.getSelectedContent(selection));
        }
        else if (this.lastRanges && this.lastSource) {
          this.ranges = this.lastRanges.map((r) => LiveRange.fromRange(r.toRange()));
          this.source = this.lastSource;
        }
        else {
          this.msg.textContent = Drupal.t('Select some text in the editor first, then choose an action.');
          return;
        }
        this.action = action;
      }
      if (!this.ranges || !this.source) {
        return;
      }
      this.preview.hidden = true;
      this.notes.hidden = true;
      this.choices.hidden = true;
      this.msg.textContent = Drupal.t('Writing a suggestion…');
      this.box.setAttribute('aria-busy', 'true');
      try {
        const response = await fetch(Drupal.url('meck-ai/rewrite'), {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': await csrf() },
          body: JSON.stringify({ html: this.source, action: this.action, context: plain(editor.getData()).slice(0, 1500) }),
        });
        const data = await response.json().catch(() => ({}));
        if (!response.ok || !data.html) {
          this.msg.textContent = data.error || Drupal.t('No suggestion. Try again in a moment.');
          return;
        }
        this.result = data.html;
        // Server-side checked and limited to p, lists, strong, em, a and br.
        this.preview.innerHTML = data.html;
        this.preview.hidden = false;
        if (data.notes && data.notes.length) {
          this.notes.textContent = `${Drupal.t('Note:')} ${data.notes.join(' ')}`;
          this.notes.hidden = false;
        }
        this.choices.hidden = false;
        this.msg.textContent = Drupal.t('Check the suggestion. Replace puts it in place of your selection.');
      }
      catch (e) {
        this.msg.textContent = Drupal.t('The AI service did not answer. Try again in a moment.');
      }
      finally {
        this.box.removeAttribute('aria-busy');
      }
    }

    again() {
      this.ask('again');
    }

    replace() {
      const editor = this.editor;
      if (!this.result || !this.ranges) {
        return;
      }
      const ranges = this.ranges.map((r) => r.toRange());
      editor.model.change(() => {
        editor.model.insertContent(editor.data.parse(this.result), editor.model.createSelection(ranges));
      });
      this.cancel();
      this.msg.textContent = Drupal.t('Replaced. Use Undo to put the old text back.');
      editor.editing.view.focus();
    }

    cancel() {
      this.release();
      this.result = null;
      if (this.preview) {
        this.preview.hidden = true;
        this.notes.hidden = true;
        this.choices.hidden = true;
        this.msg.textContent = Drupal.t('Select text in the editor, then choose what to do with it.');
      }
    }

    release() {
      (this.ranges || []).forEach((r) => r.detach());
      this.ranges = null;
      if (this.editor.state === 'destroyed') {
        (this.lastRanges || []).forEach((r) => r.detach());
        this.lastRanges = null;
      }
    }
  }

  window.CKEditor5 = window.CKEditor5 || {};
  window.CKEditor5.meckAiText = { MeckAiText };
})(Drupal);
