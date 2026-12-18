/**
 * @file
 * Draws the Font Awesome icon picker's grid in Canvas's settings panel.
 *
 * Canvas draws its forms with React and saves only standard elements, so the
 * saved choice is the select above the grid. This script fills the empty
 * grid element (React leaves an element's children alone when it renders
 * none), filters it as an editor types in "Search icons", and sets the
 * select the way a person would, so Canvas saves and previews the pick.
 */
((document) => {
  if (document.meckCanvasIcons) {
    return;
  }
  document.meckCanvasIcons = true;

  // Icons shown before a search; a search shows every match.
  const FIRST = 120;

  const selectFor = (grid) => {
    for (let node = grid.parentElement; node; node = node.parentElement) {
      const select = node.querySelector('select.meck-canvas-icon-select');
      if (select) {
        return select;
      }
    }
    return null;
  };

  const choose = (select, value) => {
    const setter = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'value').set;
    setter.call(select, value);
    select.dispatchEvent(new Event('input', { bubbles: true }));
    select.dispatchEvent(new Event('change', { bubbles: true }));
  };

  const draw = (grid) => {
    const select = selectFor(grid);
    const list = grid.querySelector('.meck-canvas-icons__list');
    const words = grid.querySelector('input').value.toLowerCase().trim().split(/\s+/).filter(Boolean);
    // Canvas may draw the select again after a pick, so remember the pick.
    const current = grid.meckValue ?? (select ? select.value : '');
    const items = [];
    let more = 0;
    [...(select ? select.options : [])].forEach((option) => {
      const text = `${option.value} ${option.text}`.toLowerCase();
      if (!words.every((word) => text.includes(word))) {
        return;
      }
      if (!words.length && items.length >= FIRST && option.value !== current) {
        more += 1;
        return;
      }
      items.push(option);
    });
    list.replaceChildren(...items.map((option) => {
      const button = document.createElement('button');
      button.type = 'button';
      button.className = 'meck-canvas-icons__item';
      button.dataset.value = option.value;
      button.setAttribute('aria-pressed', option.value === current ? 'true' : 'false');
      const glyph = document.createElement('span');
      glyph.className = 'meck-canvas-icons__glyph';
      glyph.setAttribute('aria-hidden', 'true');
      const code = grid.meckCodes[option.value];
      if (option.value === '') {
        glyph.classList.add('meck-canvas-icons__glyph--none');
      }
      else if (code) {
        // "~" marks a glyph from the brands font.
        if (code.startsWith('~')) {
          glyph.classList.add('meck-canvas-icons__glyph--brand');
        }
        glyph.textContent = String.fromCodePoint(parseInt(code.replace('~', ''), 16));
      }
      const name = document.createElement('span');
      name.textContent = option.text;
      button.append(glyph, name);
      return button;
    }));
    const note = grid.querySelector('.meck-canvas-icons__note');
    note.textContent = more ? `Showing ${items.length} of ${items.length + more}. Search to find the rest.` : (items.length ? '' : 'No icons match.');
  };

  const build = (grid) => {
    grid.dataset.meckReady = '';
    try {
      grid.meckCodes = JSON.parse(grid.dataset.meckCanvasIcons || '{}');
    }
    catch (e) {
      grid.meckCodes = {};
    }
    const search = document.createElement('input');
    search.type = 'search';
    search.className = 'meck-canvas-icons__search';
    search.placeholder = 'Search icons';
    search.setAttribute('aria-label', 'Search icons');
    search.autocomplete = 'off';
    const list = document.createElement('div');
    list.className = 'meck-canvas-icons__list';
    const note = document.createElement('p');
    note.className = 'meck-canvas-icons__note';
    note.setAttribute('aria-live', 'polite');
    grid.append(search, list, note);
    search.addEventListener('input', () => draw(grid));
    list.addEventListener('click', (event) => {
      const button = event.target.closest('.meck-canvas-icons__item');
      const select = selectFor(grid);
      if (!button || !select) {
        return;
      }
      grid.meckValue = button.dataset.value;
      choose(select, button.dataset.value);
      draw(grid);
    });
    draw(grid);
  };

  // A pick from the select itself redraws its grid.
  document.addEventListener('change', (event) => {
    if (!event.isTrusted || !event.target.matches || !event.target.matches('select.meck-canvas-icon-select')) {
      return;
    }
    document.querySelectorAll('[data-meck-canvas-icons][data-meck-ready]').forEach((grid) => {
      if (selectFor(grid) === event.target) {
        grid.meckValue = event.target.value;
        draw(grid);
      }
    });
  });

  const scan = () => {
    document.querySelectorAll('[data-meck-canvas-icons]:not([data-meck-ready])').forEach(build);
  };
  new MutationObserver(scan).observe(document.documentElement, { childList: true, subtree: true });
  scan();
})(document);
