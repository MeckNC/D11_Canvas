/**
 * @file
 * Clean paste from Word, Outlook and Google Docs (meck_style_checker 1.1.0).
 *
 * CKEditor 5 plugin, hand-written, no build step, on in every editor. It
 * runs after CKEditor's own Paste from Office, which has already turned
 * Word's lists into real lists, and removes what is left of the other
 * program's formatting:
 * - fonts, sizes, colors, highlights and spacing (style, class, lang,
 *   face, color, size, align and Word's ids),
 * - <span>, <font>, <div> and Office wrappers, keeping their text,
 * - Google Docs' bold and italic spans, which become <strong> and <em>,
 * - empty paragraphs and runs of non-breaking spaces.
 * Links, images, tables (with colspan, rowspan and scope), headings,
 * lists, bold and italic stay. Nothing is sent anywhere.
 */
(function (Drupal) {
  'use strict';

  const { Plugin } = CKEditor5.dll('./src/core.js');
  const { UpcastWriter } = CKEditor5.dll('./src/engine.js');

  // Attributes kept on any element; every other attribute is removed.
  const KEEP = new Set(['href', 'src', 'alt', 'title', 'colspan', 'rowspan', 'scope', 'headers', 'start', 'reversed', 'type', 'dir', 'target', 'rel', 'data-entity-type', 'data-entity-uuid', 'data-caption', 'data-align', 'data-view-mode']);
  // Elements replaced by their contents.
  const UNWRAP = new Set(['span', 'font', 'div', 'section', 'article', 'o:p', 'u1:p', 'st1:place', 'st1:city', 'st1:state', 'st1:street', 'st1:address']);
  // Elements removed with their contents.
  const DROP = new Set(['style', 'meta', 'link', 'script', 'xml', 'title']);
  const BLANK = /^[\s\u00a0\u200b]*$/;

  function styleOf(element) {
    return (element.getAttribute('style') || '').toLowerCase();
  }

  function clean(writer, fragment) {
    let changes = 0;
    const walk = (parent) => {
      // Children change while we work: copy them first.
      [...parent.getChildren()].forEach((node) => {
        if (node.is('$text')) {
          const text = node.data.replace(/\u00a0{2,}/g, ' ').replace(/(\S)\u00a0(\S)/g, '$1 $2');
          if (text !== node.data) {
            const index = parent.getChildIndex(node);
            writer.remove(node);
            writer.insertChild(index, writer.createText(text), parent);
            changes++;
          }
          return;
        }
        if (!node.is('element')) {
          return;
        }
        const name = node.name.toLowerCase();
        if (DROP.has(name)) {
          writer.remove(node);
          changes++;
          return;
        }
        walk(node);
        // Google Docs: bold and italic are spans with a style.
        if (name === 'span' || (name === 'b' && /^docs-internal-guid/.test(node.getAttribute('id') || ''))) {
          const style = styleOf(node);
          const bold = /font-weight\s*:\s*(bold|[6-9]00)/.test(style);
          const italic = /font-style\s*:\s*italic/.test(style);
          if (name === 'span' && (bold || italic)) {
            const renamed = writer.rename(bold ? 'strong' : 'em', node);
            [...renamed.getAttributeKeys()].forEach((key) => writer.removeAttribute(key, renamed));
            if (bold && italic) {
              const em = writer.createElement('em');
              const children = [...renamed.getChildren()];
              children.forEach((child) => writer.remove(child));
              writer.appendChild(children, em);
              writer.appendChild(em, renamed);
            }
            changes++;
            return;
          }
          writer.unwrapElement(node);
          changes++;
          return;
        }
        if (UNWRAP.has(name) || name.includes(':')) {
          writer.unwrapElement(node);
          changes++;
          return;
        }
        [...node.getAttributeKeys()].forEach((key) => {
          if (!KEEP.has(key.toLowerCase())) {
            writer.removeAttribute(key, node);
            changes++;
          }
        });
        // Empty paragraphs (Word's spacing) and empty bold or italic.
        if (['p', 'strong', 'b', 'em', 'i', 'u'].includes(name) && node.childCount === 0
          || (name === 'p' && [...node.getChildren()].every((child) => child.is('$text') && BLANK.test(child.data)))) {
          writer.remove(node);
          changes++;
        }
      });
    };
    walk(fragment);
    return changes;
  }

  class MeckCleanPaste extends Plugin {
    static get pluginName() {
      return 'MeckCleanPaste';
    }

    afterInit() {
      const editor = this.editor;
      if (!editor.plugins.has('ClipboardPipeline')) {
        return;
      }
      // Low priority: after Paste from Office (high) has fixed Word's lists.
      editor.plugins.get('ClipboardPipeline').on('inputTransformation', (event, data) => {
        if (!data.content || !data.dataTransfer || !data.dataTransfer.getData('text/html')) {
          return;
        }
        try {
          const changes = clean(new UpcastWriter(editor.editing.view.document), data.content);
          if (changes && Drupal.announce) {
            Drupal.announce(Drupal.t('Pasted text cleaned: formatting from the other program was removed.'));
          }
        }
        catch (e) {
          // Never block a paste: keep CKEditor's own result.
          window.console && console.warn('Clean paste skipped:', e);
        }
      }, { priority: 'low' });
    }
  }

  window.CKEditor5 = window.CKEditor5 || {};
  window.CKEditor5.meckCleanPaste = { MeckCleanPaste };
})(Drupal);
