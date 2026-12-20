/**
 * @file
 * Tables in page text: names, header rows, stacking and scrolling.
 *
 * - #347: a table with one header row gets each column's header as a
 *   data-label on its cells; under 40em the CSS shows each row as a card of
 *   "Header: value" lines, so no column is hidden off to the side.
 * - 1.0.98 (#526): a table with no header cells whose first row is all bold
 *   (or all th) gets that row as its header row.
 * - 1.0.98 (#527–#540): a table with no caption or accessible name is named
 *   by the heading just before it, or else by its column headers.
 * - 1.0.98 (#525): a table that can't stack scrolls inside its own box
 *   (a focusable, named region) instead of making the page scroll sideways.
 * - 1.0.140 (#883–#886): the same for tables in news and advisory story
 *   bodies (meck_news_page), not only Text blocks.
 */
(function (Drupal, once) {
  'use strict';

  let counter = 0;

  function uid(prefix) {
    counter += 1;
    return `${prefix}-${counter}`;
  }

  function text(node) {
    return (node.textContent || '').replace(/\s+/g, ' ').trim();
  }

  // A first row that is clearly a header: every cell is a th, or every
  // non-empty cell's text is entirely bold.
  function looksLikeHeader(row) {
    const cells = [...row.cells];
    if (cells.length < 2) {
      return false;
    }
    if (cells.every((cell) => cell.tagName === 'TH')) {
      return true;
    }
    const filled = cells.filter((cell) => text(cell) !== '');
    return filled.length === cells.length && filled.every((cell) => {
      const bold = [...cell.querySelectorAll('strong, b')].map(text).join(' ');
      return bold !== '' && bold.replace(/\s/g, '') === text(cell).replace(/\s/g, '');
    });
  }

  function promoteHeader(table) {
    if (table.tHead || table.querySelector('th')) {
      return;
    }
    const body = table.tBodies[0];
    const first = body ? body.rows[0] : table.rows[0];
    if (!first || !looksLikeHeader(first) || (body && body.rows.length < 2)) {
      return;
    }
    const head = table.createTHead();
    const row = head.insertRow();
    [...first.cells].forEach((cell) => {
      const th = document.createElement('th');
      th.scope = 'col';
      th.innerHTML = cell.innerHTML;
      if (cell.colSpan > 1) {
        th.colSpan = cell.colSpan;
      }
      row.appendChild(th);
    });
    first.remove();
  }

  // The nearest heading before the table, in the same text block or section.
  function headingBefore(table) {
    let node = table;
    for (let depth = 0; node && depth < 6; depth += 1) {
      let prev = node.previousElementSibling;
      while (prev) {
        if (/^H[2-6]$/.test(prev.tagName)) {
          return prev;
        }
        const inner = prev.querySelectorAll ? prev.querySelectorAll('h2, h3, h4, h5, h6') : [];
        if (inner.length) {
          return inner[inner.length - 1];
        }
        if (prev.tagName === 'TABLE') {
          return null;
        }
        prev = prev.previousElementSibling;
      }
      node = node.parentElement;
      if (!node || node.matches('main, .meck-section, section, article')) {
        break;
      }
    }
    return null;
  }

  function nameTable(table) {
    if (table.caption && text(table.caption) !== '') {
      return text(table.caption);
    }
    if (table.getAttribute('aria-label') || table.getAttribute('aria-labelledby') || table.getAttribute('title')) {
      return table.getAttribute('aria-label') || table.getAttribute('title') || '';
    }
    const heading = headingBefore(table);
    if (heading && text(heading) !== '') {
      if (!heading.id) {
        heading.id = uid('meck-table-heading');
      }
      table.setAttribute('aria-labelledby', heading.id);
      return text(heading);
    }
    const headers = table.tHead && table.tHead.rows[0]
      ? [...table.tHead.rows[0].cells].map(text).filter(Boolean)
      : [];
    const label = headers.length
      ? Drupal.t('Table: @columns', { '@columns': headers.slice(0, 4).join(', ') })
      : Drupal.t('Table');
    table.setAttribute('aria-label', label);
    return label;
  }

  function stack(table) {
    const rows = table.tHead ? table.tHead.rows : [];
    if (rows.length !== 1) {
      return false;
    }
    const labels = [...rows[0].cells].map((cell) => text(cell));
    if (labels.some((label) => label === '') || [...rows[0].cells].some((cell) => cell.colSpan > 1)) {
      return false;
    }
    [...table.tBodies].forEach((body) => {
      [...body.rows].forEach((row) => {
        if (row.cells.length !== labels.length) {
          return;
        }
        [...row.cells].forEach((cell, i) => cell.setAttribute('data-label', labels[i]));
      });
    });
    table.classList.add('meck-table--stack');
    return true;
  }

  function scrollBox(table, name) {
    if (table.parentElement && table.parentElement.classList.contains('meck-table-scroll')) {
      return;
    }
    const box = document.createElement('div');
    box.className = 'meck-table-scroll';
    box.setAttribute('role', 'region');
    box.setAttribute('tabindex', '0');
    box.setAttribute('aria-label', name || Drupal.t('Table'));
    table.parentNode.insertBefore(box, table);
    box.appendChild(table);
  }

  Drupal.behaviors.meckStackTables = {
    attach(context) {
      once('meck-stack-table', 'main .meck-text table, main .meck-news-story__body table', context).forEach((table) => {
        promoteHeader(table);
        const name = nameTable(table);
        if (!stack(table)) {
          scrollBox(table, name);
        }
      });
      // 1.0.186 (QA, Dec. 20, 2026): any other table in the page (pasted
      // HTML, embeds) scrolls inside its own box too, so a wide one never
      // makes the page scroll sideways on a phone.
      once('meck-scroll-table', 'main table', context).forEach((table) => {
        if (table.closest('.meck-table-scroll, .meck-text, .meck-news-story__body, [contenteditable], .ck-editor')) {
          return;
        }
        if (table.scrollWidth > (table.parentElement ? table.parentElement.clientWidth : window.innerWidth) || /width\s*:/i.test(table.getAttribute('style') || '') || table.getAttribute('width')) {
          scrollBox(table, nameTable(table));
        }
      });
    },
  };
})(Drupal, once);
