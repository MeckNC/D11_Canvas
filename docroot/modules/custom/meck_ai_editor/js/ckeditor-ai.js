/**
 * @file
 * The AI menu in the editor toolbar (meck_ai_editor 0.6.0, 0.6.2).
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
  // 0.6.3: CKEditor 5 v45+ (Drupal 11.2+) names it ModelLiveRange; LiveRange
  // was undefined here, so remembering a selection always threw and every
  // AI action said "Select some text first".
  const engine = CKEditor5.dll('./src/engine.js');
  const LiveRange = engine.ModelLiveRange || engine.LiveRange;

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

  // 0.6.2: the last selection, kept outside the editor instance. Canvas can
  // rebuild a field's editor (or reset its text) while the AI panel opens,
  // which loses the editor's own selection; the remembered text is then
  // found again in the current editor.
  let memory = null;
  const blockTexts = (editor, fragment) => {
    const out = [];
    const walk = (node) => {
      for (const child of node.getChildren()) {
        if (child.is('$text') || child.is('$textProxy')) {
          continue;
        }
        if ([...child.getChildren()].some((c) => c.is('$text'))) {
          out.push([...child.getChildren()].map((c) => (c.is('$text') ? c.data : '\uFFFC')).join(''));
        }
        else {
          walk(child);
        }
      }
    };
    walk(fragment);
    if (!out.length) {
      const direct = [...fragment.getChildren()].map((c) => (c.is('$text') ? c.data : '\uFFFC')).join('');
      if (direct.trim()) {
        out.push(direct);
      }
    }
    return out.filter((t) => t.trim());
  };
  // Text blocks of the editor with their model offsets (one character per
  // offset, other inline items as one placeholder character).
  const textBlocks = (editor) => {
    const out = [];
    const walk = (node) => {
      for (const child of node.getChildren()) {
        if (!child.is('element')) {
          continue;
        }
        const kids = [...child.getChildren()];
        if (kids.some((c) => c.is('$text'))) {
          out.push({ el: child, text: kids.map((c) => (c.is('$text') ? c.data : '\uFFFC')).join('') });
        }
        else {
          walk(child);
        }
      }
    };
    walk(editor.model.document.getRoot());
    return out;
  };
  const findRange = (editor, pieces) => {
    if (!pieces || !pieces.length) {
      return null;
    }
    const blocks = textBlocks(editor);
    const first = pieces[0];
    const last = pieces[pieces.length - 1];
    for (let i = 0; i < blocks.length; i++) {
      const at = pieces.length === 1 ? blocks[i].text.indexOf(first) : blocks[i].text.lastIndexOf(first);
      if (at < 0 || (pieces.length > 1 && at + first.length !== blocks[i].text.length)) {
        continue;
      }
      const endBlock = blocks[i + pieces.length - 1];
      if (!endBlock) {
        return null;
      }
      const endAt = pieces.length === 1 ? at + first.length : (endBlock.text.startsWith(last) ? last.length : -1);
      if (endAt < 0) {
        continue;
      }
      return editor.model.createRange(
        editor.model.createPositionAt(blocks[i].el, at),
        editor.model.createPositionAt(endBlock.el, endAt),
      );
    }
    return null;
  };
  const usable = (ranges) => Array.isArray(ranges) && ranges.length
    && ranges.every((r) => r.root && r.root.rootName !== '$graveyard' && !r.isCollapsed);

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
          button.on('execute', () => {
            this.remember();
            this.toggle();
          });
          // 0.6.2: first on the toolbar, so it never folds under "Show more
          // items" when the field is narrow.
          toolbar.items.add(button, 0);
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
      editor.model.document.selection.on('change:range', () => this.remember());
    }

    remember() {
      const editor = this.editor;
      const selection = editor.model.document.selection;
      if (selection.isCollapsed) {
        return;
      }
      (this.lastRanges || []).forEach((r) => r.detach());
      this.lastRanges = [...selection.getRanges()].map((r) => LiveRange.fromRange(r));
      const fragment = editor.model.getSelectedContent(selection);
      this.lastSource = editor.data.stringify(fragment);
      memory = { pieces: blockTexts(editor, fragment), html: this.lastSource };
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
        else if (usable(this.lastRanges) && this.lastSource) {
          this.ranges = this.lastRanges.map((r) => LiveRange.fromRange(r.toRange()));
          this.source = this.lastSource;
        }
        else {
          const range = memory && findRange(editor, memory.pieces);
          if (!range) {
            this.msg.textContent = Drupal.t('Select some text in this box first, then choose an action.');
            return;
          }
          this.ranges = [LiveRange.fromRange(range)];
          this.source = editor.data.stringify(editor.model.getSelectedContent(editor.model.createSelection(range)));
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
      this.msg.textContent = Drupal.t('Replaced. To put the old text back, press Ctrl+Z (Command+Z on a Mac).');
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
