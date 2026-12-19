/**
 * @file
 * The Meck color picker's look in Canvas's settings panel (0.16.0).
 *
 * Canvas draws its forms with React and saves only standard elements, so the
 * saved choice is the radios that ColorWidget prints. This script fills the
 * empty picker element after them (React leaves an element's children alone
 * when it renders none): the current color with a "Choose…" button, and a
 * panel of swatches by palette group. A swatch clicks its radio, the way a
 * person would, so Canvas saves and previews the pick. The radios are hidden
 * only once the picker is drawn.
 */
((document) => {
  if (document.meckCanvasColors) {
    return;
  }
  document.meckCanvasColors = true;

  const wrapperOf = (picker) => picker.closest('.field--widget-meck-canvas-color') || picker.parentElement;
  const radios = (picker) => [...wrapperOf(picker).querySelectorAll('input[type="radio"]')];
  // The radio of a color. The radios are in the same order as the colors;
  // "None" may have a different value in the browser (Canvas shows an empty
  // value as "0"), so match by position when the counts agree.
  const radioFor = (picker, ref) => {
    const all = radios(picker);
    const index = picker.meckColors.findIndex((c) => c.ref === ref);
    if (all.length === picker.meckColors.length && index >= 0) {
      return all[index];
    }
    return all.find((r) => r.value === ref) || (ref === '' ? all.find((r) => r.value === '0') : undefined);
  };
  const current = (picker) => {
    const all = radios(picker);
    const index = all.findIndex((r) => r.checked);
    if (index < 0) {
      return '';
    }
    return all.length === picker.meckColors.length ? picker.meckColors[index].ref : all[index].value;
  };

  // Black or white "Aa" on a swatch, whichever reads better.
  const ink = (hex) => {
    const m = /^#?([0-9a-f]{6})$/i.exec(hex || '');
    if (!m) {
      return '#1b1b1b';
    }
    const [r, g, b] = [0, 2, 4].map((i) => {
      const c = parseInt(m[1].slice(i, i + 2), 16) / 255;
      return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
    });
    const l = 0.2126 * r + 0.7152 * g + 0.0722 * b;
    return (l + 0.05) / 0.05 > 1.05 / (l + 0.05) ? '#1b1b1b' : '#fff';
  };

  const chip = (color, extra = '') => {
    const span = document.createElement('span');
    span.className = `meck-canvas-colors__chip ${extra}`.trim();
    span.setAttribute('aria-hidden', 'true');
    if (color.hex) {
      span.style.backgroundColor = color.hex;
      span.style.color = ink(color.hex);
      span.textContent = 'Aa';
    }
    else {
      span.classList.add('meck-canvas-colors__chip--none');
    }
    return span;
  };

  const refresh = (picker) => {
    const value = current(picker);
    const color = picker.meckColors.find((c) => c.ref === value) || picker.meckColors.find((c) => !c.hex) || { name: 'None', hex: '' };
    const now = picker.querySelector('.meck-canvas-colors__current');
    now.replaceChildren(chip(color), Object.assign(document.createElement('span'), { className: 'meck-canvas-colors__name', textContent: color.name }), Object.assign(document.createElement('span'), { className: 'meck-canvas-colors__hex', textContent: color.hex ? color.hex.toUpperCase() : '' }));
    picker.querySelectorAll('.meck-canvas-colors__swatch').forEach((b) => b.setAttribute('aria-pressed', b.dataset.ref === value ? 'true' : 'false'));
  };

  const build = (picker) => {
    picker.dataset.meckReady = '';
    try {
      picker.meckColors = JSON.parse(picker.dataset.meckCanvasColors || '[]');
    }
    catch (e) {
      picker.meckColors = [];
    }
    const legend = wrapperOf(picker).querySelector('legend')?.textContent.trim() || 'Color';

    const row = document.createElement('div');
    row.className = 'meck-canvas-colors__row';
    const now = document.createElement('span');
    now.className = 'meck-canvas-colors__current';
    const toggle = document.createElement('button');
    toggle.type = 'button';
    toggle.className = 'meck-canvas-colors__choose';
    toggle.setAttribute('aria-expanded', 'false');
    toggle.textContent = 'Choose…';
    toggle.setAttribute('aria-label', `Choose ${legend.toLowerCase()}`);
    row.append(now, toggle);

    const panel = document.createElement('div');
    panel.className = 'meck-canvas-colors__panel';
    panel.hidden = true;
    const groups = new Map();
    picker.meckColors.forEach((color) => {
      const key = color.hex ? (color.group || 'Colors') : '';
      if (!groups.has(key)) {
        groups.set(key, []);
      }
      groups.get(key).push(color);
    });
    groups.forEach((colors, title) => {
      const section = document.createElement('div');
      section.className = 'meck-canvas-colors__group';
      if (title) {
        const h = document.createElement('p');
        h.className = 'meck-canvas-colors__group-title';
        h.textContent = title;
        section.append(h);
      }
      const grid = document.createElement('div');
      grid.className = 'meck-canvas-colors__grid';
      colors.forEach((color) => {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'meck-canvas-colors__swatch';
        b.dataset.ref = color.ref;
        b.title = color.hex ? `${color.name} ${color.hex.toUpperCase()}` : color.name;
        b.setAttribute('aria-label', color.hex ? `${color.name}, ${color.hex.toUpperCase()}` : color.name);
        const name = document.createElement('span');
        name.className = 'meck-canvas-colors__swatch-name';
        name.textContent = color.name;
        b.append(chip(color, 'meck-canvas-colors__chip--tile'), name);
        grid.append(b);
      });
      section.append(grid);
      panel.append(section);
    });
    picker.append(row, panel);

    toggle.addEventListener('click', () => {
      const open = panel.hidden;
      panel.hidden = !open;
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      toggle.textContent = open ? 'Close' : 'Choose…';
      if (open) {
        (panel.querySelector('[aria-pressed="true"]') || panel.querySelector('button'))?.focus();
      }
    });
    panel.addEventListener('click', (event) => {
      const b = event.target.closest('.meck-canvas-colors__swatch');
      if (!b) {
        return;
      }
      const ref = b.dataset.ref;
      // Click the radio after this click has finished: a click started
      // inside another click is not seen by Canvas's React form, which then
      // puts the old value back.
      setTimeout(() => {
        const radio = radioFor(picker, ref);
        if (radio && !radio.checked) {
          radio.click();
        }
        setTimeout(() => refresh(picker), 50);
      }, 0);
      panel.hidden = true;
      toggle.setAttribute('aria-expanded', 'false');
      toggle.textContent = 'Choose…';
      toggle.focus();
    });
    panel.addEventListener('keydown', (event) => {
      if (event.key === 'Escape') {
        panel.hidden = true;
        toggle.setAttribute('aria-expanded', 'false');
        toggle.textContent = 'Choose…';
        toggle.focus();
      }
    });
    refresh(picker);
  };

  // Canvas may redraw the radios after a pick: keep the current color right.
  document.addEventListener('change', (event) => {
    if (!event.target.matches || !event.target.matches('.field--widget-meck-canvas-color input[type="radio"]')) {
      return;
    }
    event.target.closest('.field--widget-meck-canvas-color')?.querySelectorAll('[data-meck-canvas-colors][data-meck-ready]').forEach(refresh);
  });

  const scan = () => {
    document.querySelectorAll('[data-meck-canvas-colors]:not([data-meck-ready])').forEach(build);
  };
  new MutationObserver(scan).observe(document.documentElement, { childList: true, subtree: true });
  scan();
})(document);
