/**
 * @file
 * Clean paste from Word, Outlook and Google Docs (meck_style_checker 1.1.0,
 * 1.2.0: headings and tables kept readable in editors that cannot hold them).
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

  // 1.2.0: what the receiving editor can hold. Canvas's Text component, for
  // example, takes paragraphs, lists, links, bold and italic only, and
  // CKEditor would otherwise drop a heading's or table's structure and run
  // its text into the paragraph before it.
  function caps(editor) {
    const schema = editor.model.schema;
    return {
      headings: !!editor.commands.get('heading'),
      tables: schema.isRegistered('table'),
      strong: schema.checkAttribute(['$root', 'paragraph', '$text'], 'bold'),
    };
  }

  function clean(writer, fragment, can = { headings: true, tables: true, strong: true }) {
    let changes = 0;
    // A heading the editor cannot hold: its own paragraph, in bold.
    const flattenHeading = (node) => {
      const p = writer.rename('p', node);
      [...p.getAttributeKeys()].forEach((key) => writer.removeAttribute(key, p));
      if (can.strong && p.childCount) {
        const strong = writer.createElement('strong');
        const children = [...p.getChildren()];
        children.forEach((child) => writer.remove(child));
        writer.appendChild(children, strong);
        writer.appendChild(strong, p);
      }
    };
    // A table the editor cannot hold: one paragraph per row, cells joined.
    const flattenTable = (table) => {
      const parent = table.parent;
      let index = parent.getChildIndex(table);
      const rows = [];
      const findRows = (n) => [...n.getChildren()].forEach((c) => {
        if (c.is('element')) {
          c.name.toLowerCase() === 'tr' ? rows.push(c) : findRows(c);
        }
      });
      findRows(table);
      writer.remove(table);
      rows.forEach((tr) => {
        const p = writer.createElement('p');
        let first = true;
        [...tr.getChildren()].filter((c) => c.is('element')).forEach((cell) => {
          // Paragraphs inside a cell give their contents (no paragraph in a
          // paragraph); several are joined with a space.
          const kids = [];
          [...cell.getChildren()].forEach((k, i) => {
            if (k.is('element') && ['p', 'div'].includes(k.name.toLowerCase())) {
              if (i && kids.length) {
                kids.push(writer.createText(' '));
              }
              [...k.getChildren()].forEach((g) => {
                writer.remove(g);
                kids.push(g);
              });
            }
            else {
              kids.push(k);
            }
          });
          if (!kids.length) {
            return;
          }
          if (!first) {
            writer.appendChild(writer.createText(' – '), p);
          }
          first = false;
          kids.forEach((k) => {
            if (k.parent) {
              writer.remove(k);
            }
          });
          writer.appendChild(kids, p);
        });
        if (p.childCount) {
          writer.insertChild(index++, p, parent);
        }
      });
    };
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
        if (/^h[1-6]$/.test(name) && !can.headings) {
          flattenHeading(node);
          changes++;
          return;
        }
        if (name === 'table' && !can.tables) {
          flattenTable(node);
          changes++;
          return;
        }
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
      // Normal priority: after Paste from Office (high) has fixed Word's
      // lists, and before CKEditor inserts the paste (its own low-priority
      // listener). 1.2.1: this was "low", which ran after the insert, so
      // nothing was ever cleaned (found by testing on the IDE, Dec. 20).
      editor.plugins.get('ClipboardPipeline').on('inputTransformation', (event, data) => {
        if (!data.content || !data.dataTransfer || !data.dataTransfer.getData('text/html')) {
          return;
        }
        try {
          const changes = clean(new UpcastWriter(editor.editing.view.document), data.content, caps(editor));
          if (changes && Drupal.announce) {
            Drupal.announce(Drupal.t('Pasted text cleaned: formatting from the other program was removed.'));
          }
        }
        catch (e) {
          // Never block a paste: keep CKEditor's own result.
          window.console && console.warn('Clean paste skipped:', e);
        }
      }, { priority: 'normal' });
    }
  }

  window.CKEditor5 = window.CKEditor5 || {};
  window.CKEditor5.meckCleanPaste = { MeckCleanPaste };
})(Drupal);
