/**
 * @file
 * Mecklenburg County accessibility panel (meck_accessibility).
 *
 * Opened by the existing accessibility button in the header
 * ([data-meck-a11y-toggle]). The panel is built the first time it opens.
 * Every change applies at once (live preview) through
 * window.meckA11yApply() from js/a11y-head.js, is kept in browser storage
 * (no server requests, no cookies) and can be undone or reset.
 *
 * Preferences, schema version 1 (key "meck.a11y"): see DEFAULTS. A later
 * version adds a migration in migrate(). Storage is behind store() so a
 * shared store (for example a cookie on .mecknc.gov for all County sites)
 * can replace it without changing the rest.
 *
 * The magnifier lives in js/a11y-magnifier.js and is loaded only when it is
 * turned on.
 */
((Drupal, drupalSettings, once) => {
  const KEY = 'meck.a11y';
  const VERSION = 1;
  const t = (s, a) => Drupal.t(s, a);

  const DEFAULTS = {
    v: VERSION,
    scale: 100,
    theme: 'default',
    filter: 'none',
    custom: { on: false, text: '#1b1b1b', bg: '#ffffff', link: '#005ea2' },
    font: 'default',
    bold: false,
    lh: 0,
    ls: 0,
    ws: 0,
    ps: 0,
    narrow: false,
    calm: false,
    ruler: false,
    mask: false,
    spotlight: false,
    links: false,
    headings: false,
    buttons: false,
    noimg: false,
    important: false,
    cursor: false,
    targets: false,
    focus: false,
    motion: false,
    skip: false,
    mag: { on: false, mode: 'glass', zoom: 2, size: 'm', freeze: false },
    preset: '',
    remember: true,
  };

  const PRESETS = {
    lowvision: {
      name: t('Low vision'),
      desc: t('Larger text, high contrast and underlined links'),
      icon: 'eye',
      set: { scale: 125, theme: 'high', links: true, focus: true },
    },
    reading: {
      name: t('Easy reading'),
      desc: t('Wider spacing and shorter lines'),
      icon: 'book',
      set: { font: 'readable', lh: 2, ls: 1, ws: 1, ps: 2, narrow: true },
    },
    focus: {
      name: t('Focus mode'),
      desc: t('Less motion and fewer distractions'),
      icon: 'target',
      set: { motion: true, calm: true, spotlight: true },
    },
    color: {
      name: t('Color assistance'),
      desc: t('Distinct colors and added symbols'),
      icon: 'contrast',
      set: { filter: 'redgreen', links: true, buttons: true, important: true },
    },
    motor: {
      name: t('Motor assistance'),
      desc: t('Larger buttons and stronger focus outlines'),
      icon: 'pointer',
      set: { targets: true, cursor: true, focus: true, skip: true },
    },
    light: {
      name: t('Light sensitivity'),
      desc: t('Dark background and muted colors'),
      icon: 'sun',
      set: { theme: 'dark', filter: 'muted', motion: true },
    },
  };

  /* ------------------------------------------------------------ Storage */

  const clone = (o) => JSON.parse(JSON.stringify(o));
  const migrate = (p) => (p && p.v === VERSION ? p : null);
  const store = {
    read() {
      try {
        const raw = window.localStorage.getItem(KEY) || window.sessionStorage.getItem(KEY);
        return raw ? migrate(JSON.parse(raw)) : null;
      }
      catch (e) {
        return null;
      }
    },
    write(p) {
      try {
        const json = JSON.stringify(p);
        // Remember on: kept across sessions. Off: only while the tab is open.
        (p.remember ? window.localStorage : window.sessionStorage).setItem(KEY, json);
        (p.remember ? window.sessionStorage : window.localStorage).removeItem(KEY);
      }
      catch (e) {
        // Storage blocked: settings last until the page is left.
      }
    },
    clear() {
      try {
        window.localStorage.removeItem(KEY);
        window.sessionStorage.removeItem(KEY);
      }
      catch (e) {
        // Nothing to clear.
      }
    },
  };

  const merge = (base, extra) => {
    const out = clone(base);
    Object.keys(extra || {}).forEach((k) => {
      out[k] = extra[k] && typeof extra[k] === 'object' && !Array.isArray(extra[k]) ? { ...out[k], ...extra[k] } : extra[k];
    });
    return out;
  };

  let prefs = merge(DEFAULTS, store.read() || {});
  const history = [];

  /* ------------------------------------------------------------- Effects */

  const svgFilters = () => {
    if (document.getElementById('meck-a11y-filters')) {
      return;
    }
    // Daltonization (Fidaner, Lin and Ozguven) in sRGB: red-green from the
    // deuteranopia correction, blue-yellow from the tritanopia correction at
    // 40% strength.
    const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    svg.setAttribute('id', 'meck-a11y-filters');
    svg.setAttribute('aria-hidden', 'true');
    svg.setAttribute('focusable', 'false');
    svg.style.cssText = 'position:absolute;width:0;height:0;overflow:hidden';
    svg.innerHTML = '<filter id="meck-a11y-redgreen" color-interpolation-filters="sRGB"><feColorMatrix type="matrix" values="1 0 0 0 0  0.2023 0.7977 0 0 0  0.5174 -0.5174 1 0 0  0 0 0 1 0"/></filter>'
      + '<filter id="meck-a11y-blueyellow" color-interpolation-filters="sRGB"><feColorMatrix type="matrix" values="2.0457 -1.0458 0 0 0  0.6457 0.7542 0 0 0  0 0 1 0 0  0 0 0 1 0"/></filter>';
    document.body.appendChild(svg);
  };

  // Reading ruler and mask follow the pointer or the focused element.
  let guideY = window.innerHeight / 2;
  let guideFrame = 0;
  const guides = {};
  const drawGuides = () => {
    guideFrame = 0;
    const band = Math.max(48, parseFloat(getComputedStyle(document.documentElement).fontSize) * 3.2);
    if (guides.ruler) {
      guides.ruler.style.top = `${guideY}px`;
    }
    if (guides.top) {
      guides.top.style.height = `${Math.max(0, guideY - band / 2)}px`;
      guides.bottom.style.height = `${Math.max(0, window.innerHeight - guideY - band / 2)}px`;
    }
  };
  const moveGuide = (y) => {
    guideY = y;
    if (!guideFrame) {
      guideFrame = window.requestAnimationFrame(drawGuides);
    }
  };
  const onPointer = (e) => moveGuide(e.clientY);
  const onFocusGuide = (e) => {
    if (e.target.closest && !e.target.closest('.meck-a11y')) {
      const r = e.target.getBoundingClientRect();
      moveGuide(r.top + r.height / 2);
    }
  };
  const setGuides = (ruler, mask) => {
    const want = ruler || mask;
    if (ruler && !guides.ruler) {
      guides.ruler = document.createElement('div');
      guides.ruler.className = 'meck-a11y-ruler';
      guides.ruler.setAttribute('aria-hidden', 'true');
      document.body.appendChild(guides.ruler);
    }
    if (!ruler && guides.ruler) {
      guides.ruler.remove();
      delete guides.ruler;
    }
    if (mask && !guides.top) {
      guides.top = document.createElement('div');
      guides.top.className = 'meck-a11y-mask meck-a11y-mask--top';
      guides.bottom = document.createElement('div');
      guides.bottom.className = 'meck-a11y-mask meck-a11y-mask--bottom';
      [guides.top, guides.bottom].forEach((el) => {
        el.setAttribute('aria-hidden', 'true');
        document.body.appendChild(el);
      });
    }
    if (!mask && guides.top) {
      guides.top.remove();
      guides.bottom.remove();
      delete guides.top;
      delete guides.bottom;
    }
    // Listeners only while a guide is on: nothing runs otherwise.
    if (want && !guides.listening) {
      window.addEventListener('pointermove', onPointer, { passive: true });
      document.addEventListener('focusin', onFocusGuide);
      guides.listening = true;
    }
    if (!want && guides.listening) {
      window.removeEventListener('pointermove', onPointer);
      document.removeEventListener('focusin', onFocusGuide);
      guides.listening = false;
    }
    if (want) {
      drawGuides();
    }
  };

  // Skip links to the main parts of the page.
  const setSkip = (on) => {
    let bar = document.getElementById('meck-a11y-skip');
    document.documentElement.classList.toggle('a11y-skipbar', on);
    if (!on) {
      if (bar) {
        bar.remove();
      }
      return;
    }
    if (bar) {
      return;
    }
    const targets = [
      [t('Skip to main content'), document.querySelector('main, [role="main"], #main-content')],
      [t('Skip to navigation'), document.querySelector('#meck-header nav, header nav, nav')],
      [t('Skip to search'), document.querySelector('input[type="search"], #meck-search-panel input, form[role="search"] input')],
      [t('Skip to footer'), document.querySelector('footer, [role="contentinfo"]')],
    ].filter(([, el]) => el);
    if (!targets.length) {
      return;
    }
    bar = document.createElement('nav');
    bar.id = 'meck-a11y-skip';
    bar.className = 'meck-a11y-skip';
    bar.setAttribute('aria-label', t('Skip links'));
    targets.forEach(([label, el]) => {
      const a = document.createElement('a');
      a.href = '#';
      a.textContent = label;
      a.addEventListener('click', (e) => {
        e.preventDefault();
        if (!el.matches('a, button, input, select, textarea, [tabindex]')) {
          el.setAttribute('tabindex', '-1');
        }
        el.scrollIntoView({ block: 'start' });
        el.focus({ preventScroll: true });
      });
      bar.appendChild(a);
    });
    document.body.prepend(bar);
  };

  // The magnifier is loaded only when it is turned on.
  let magnifier = null;
  let magnifierLoading = null;
  const loadMagnifier = () => {
    if (window.meckA11yMagnifier) {
      return Promise.resolve(window.meckA11yMagnifier);
    }
    if (!magnifierLoading) {
      magnifierLoading = new Promise((resolve, reject) => {
        const s = document.createElement('script');
        s.src = (drupalSettings.meckA11y || {}).magnifier;
        s.async = true;
        s.onload = () => resolve(window.meckA11yMagnifier);
        s.onerror = reject;
        document.head.appendChild(s);
      });
    }
    return magnifierLoading;
  };
  const setMagnifier = (m) => {
    if (m.on) {
      loadMagnifier().then((mag) => {
        magnifier = mag;
        mag.start({ ...m, t, onFreeze: (freeze) => set({ mag: { freeze } }, null, true) });
      }).catch(() => announce(t('The magnifier could not be loaded.')));
    }
    else if (magnifier) {
      magnifier.stop();
    }
  };

  const apply = () => {
    if (prefs.filter === 'redgreen' || prefs.filter === 'blueyellow') {
      svgFilters();
    }
    window.meckA11yApply(prefs);
    setGuides(prefs.ruler, prefs.mask);
    setSkip(prefs.skip);
    setMagnifier(prefs.mag);
  };

  /* ---------------------------------------------------------- Changes */

  let panel = null;
  let view = 'main';
  let opener = null;

  const announce = (text) => {
    const live = panel && panel.querySelector('.meck-a11y__status');
    if (live) {
      live.textContent = '';
      window.setTimeout(() => { live.textContent = text; }, 30);
    }
  };

  // quiet: an internal update (no undo step, no new rendering).
  function set(changes, message, quiet) {
    if (!quiet) {
      history.push(clone(prefs));
      if (history.length > 30) {
        history.shift();
      }
    }
    prefs = merge(prefs, changes);
    if (!('preset' in changes) && !quiet) {
      prefs.preset = '';
    }
    store.write(prefs);
    apply();
    if (!quiet) {
      render();
    }
    if (message) {
      announce(message);
    }
  }

  const undo = () => {
    if (!history.length) {
      return;
    }
    prefs = history.pop();
    store.write(prefs);
    apply();
    render();
    announce(t('Last change undone.'));
  };

  const reset = () => {
    history.push(clone(prefs));
    prefs = merge(DEFAULTS, { remember: prefs.remember });
    store.clear();
    if (prefs.remember) {
      store.write(prefs);
    }
    apply();
    view = 'main';
    render();
    announce(t('All settings reset.'));
  };

  /* ---------------------------------------------------------- Rendering */

  const ICONS = {
    close: '<path d="M6 6l12 12M18 6L6 18"/>',
    back: '<path d="M15 6l-6 6 6 6"/>',
    next: '<path d="M9 6l6 6-6 6"/>',
    sliders: '<path d="M4 8h10M18 8h2M4 16h3M11 16h9"/><circle cx="16" cy="8" r="2"/><circle cx="9" cy="16" r="2"/>',
    text: '<path d="M3 19L8.5 5 14 19M5 14h7M15 9h6M18 9v10"/>',
    pause: '<circle cx="12" cy="12" r="9"/><path d="M10 9v6M14 9v6"/>',
    zoom: '<circle cx="11" cy="11" r="7"/><path d="M21 21l-5-5M11 8v6M8 11h6"/>',
    book: '<path d="M3 5c3-1 6-1 9 1 3-2 6-2 9-1v14c-3-1-6-1-9 1-3-2-6-2-9-1z"/><path d="M12 6v14"/>',
    contrast: '<circle cx="12" cy="12" r="9"/><path d="M12 3v18" /><path d="M12 3a9 9 0 010 18z" fill="currentColor"/>',
    target: '<path d="M4 8V5a1 1 0 011-1h3M16 4h3a1 1 0 011 1v3M20 16v3a1 1 0 01-1 1h-3M8 20H5a1 1 0 01-1-1v-3"/><circle cx="12" cy="12" r="3"/>',
    pointer: '<path d="M5 3l14 10-6 1.2 3.5 6.3-2.6 1.4-3.5-6.4L5 19z"/>',
    eye: '<path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
    sun: '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M2 12h2M20 12h2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
    undo: '<path d="M9 14L4 9l5-5"/><path d="M4 9h11a5 5 0 010 10h-3"/>',
    line: '<rect x="3" y="7" width="18" height="10" rx="2"/><path d="M7 12h10"/>',
    list: '<path d="M9 6h11M9 12h11M9 18h11M4 6h.01M4 12h.01M4 18h.01"/>',
  };
  const icon = (name) => `<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">${ICONS[name] || ''}</svg>`;
  const esc = (s) => String(s).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]);

  const sw = (key, name, desc, ic) => `
    <div class="meck-a11y__row">
      ${ic ? `<span class="meck-a11y__row-icon">${icon(ic)}</span>` : ''}
      <span class="meck-a11y__text" id="meck-a11y-l-${key}"><span class="meck-a11y__name">${name}</span>${desc ? `<span class="meck-a11y__desc">${desc}</span>` : ''}</span>
      <button type="button" class="meck-a11y__switch" role="switch" aria-checked="${prefs[key] ? 'true' : 'false'}" aria-labelledby="meck-a11y-l-${key}" data-toggle="${key}"></button>
    </div>`;

  const stepper = (key, name, value, minDisabled, maxDisabled, ic) => `
    <div class="meck-a11y__row">
      ${ic ? `<span class="meck-a11y__row-icon">${icon(ic)}</span>` : ''}
      <span class="meck-a11y__name" id="meck-a11y-l-${key}">${name}</span>
      <span class="meck-a11y__stepper" role="group" aria-labelledby="meck-a11y-l-${key}">
        <button type="button" class="meck-a11y__step" data-step="${key}" data-dir="-1" aria-label="${esc(t('Less @name', { '@name': name }))}"${minDisabled ? ' disabled' : ''}>−</button>
        <span class="meck-a11y__value" aria-live="polite">${value}</span>
        <button type="button" class="meck-a11y__step" data-step="${key}" data-dir="1" aria-label="${esc(t('More @name', { '@name': name }))}"${maxDisabled ? ' disabled' : ''}>+</button>
      </span>
    </div>`;

  const seg = (key, options, value, cols) => `
    <div class="meck-a11y__seg" style="--cols:${cols || options.length}" role="group">
      ${options.map(([v, label, cls]) => `<button type="button" class="${cls || ''}" data-set="${key}" data-value="${v}" aria-pressed="${String(value) === String(v)}">${label}</button>`).join('')}
    </div>`;

  const tool = (to, ic, name, desc) => `
    <button type="button" class="meck-a11y__tool" data-view="${to}">
      ${icon(ic)}<span class="meck-a11y__text"><span class="meck-a11y__name">${name}</span><span class="meck-a11y__desc">${desc}</span></span>${icon('next')}
    </button>`;

  const choice = (group, value, ic, name, desc, checked) => `
    <button type="button" class="meck-a11y__choice" role="radio" aria-checked="${checked}" data-choice="${group}" data-value="${value}">
      ${icon(ic)}<span class="meck-a11y__text"><span class="meck-a11y__name">${name}</span><span class="meck-a11y__desc">${desc}</span></span><span class="meck-a11y__radio" aria-hidden="true"></span>
    </button>`;

  const STEP_LABELS = [t('Off'), t('Small'), t('Medium'), t('Large')];

  // WCAG contrast ratio of two #rrggbb colors.
  const lum = (hex) => {
    const c = hex.replace('#', '').match(/../g).map((x) => {
      const v = parseInt(x, 16) / 255;
      return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4;
    });
    return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2];
  };
  const ratio = (a, b) => {
    const [x, y] = [lum(a), lum(b)].sort((m, n) => n - m);
    return (x + 0.05) / (y + 0.05);
  };

  const views = {
    main: () => ({
      title: t('Accessibility'),
      body: `
        <button type="button" class="meck-a11y__card" data-view="presets">
          ${icon('sliders')}<span class="meck-a11y__text"><span class="meck-a11y__name">${t('Choose a preset')}</span><span class="meck-a11y__desc">${prefs.preset ? esc(t('Using @name', { '@name': PRESETS[prefs.preset].name })) : t('Apply several settings at once')}</span></span>${icon('next')}
        </button>
        ${stepper('scale', t('Text size'), `${prefs.scale}%`, prefs.scale <= 80, prefs.scale >= 200, 'text')}
        ${seg('theme', [['default', t('Default')], ['dark', t('Dark'), 'meck-a11y__swatch--dark'], ['high', t('High contrast'), 'meck-a11y__swatch--high']], prefs.theme)}
        ${sw('motion', t('Reduce motion'), '', 'pause')}
        <h3 class="meck-a11y__label">${t('Explore tools')}</h3>
        ${tool('magnifier', 'zoom', t('Magnifier'), t('Enlarge a word, line or paragraph'))}
        ${tool('reading', 'book', t('Reading'), t('Fonts, spacing, ruler and mask'))}
        ${tool('color', 'contrast', t('Color and contrast'), t('Color vision options and custom colors'))}
        ${tool('highlights', 'target', t('Focus and highlights'), t('Spotlight, links and important dates'))}
        ${tool('navigation', 'pointer', t('Navigation'), t('Page outline, keyboard and pointer'))}`,
    }),
    presets: () => {
      const p = prefs.preset && PRESETS[prefs.preset];
      return {
        title: t('Presets'),
        back: true,
        body: `
          <p class="meck-a11y__intro">${t('Choose a starting point. You can adjust each setting afterward.')}</p>
          <div role="radiogroup" aria-label="${esc(t('Presets'))}">
            ${Object.entries(PRESETS).map(([id, def]) => choice('preset', id, def.icon, def.name, def.desc, prefs.preset === id)).join('')}
          </div>
          ${p ? `<p class="meck-a11y__note">${t('Previewing <strong>@name</strong> · @size text size', { '@name': p.name, '@size': `${prefs.scale}%` })}</p>` : ''}`,
      };
    },
    magnifier: () => ({
      title: t('Magnifier'),
      back: true,
      body: `
        <div class="meck-a11y__row"><span class="meck-a11y__row-icon">${icon('zoom')}</span><span class="meck-a11y__name" id="meck-a11y-l-mag">${t('Magnifier')}</span>
          <button type="button" class="meck-a11y__switch" role="switch" aria-checked="${prefs.mag.on}" aria-labelledby="meck-a11y-l-mag" data-mag-toggle></button></div>
        <h3 class="meck-a11y__label">${t('Choose a lens')}</h3>
        <div role="radiogroup" aria-label="${esc(t('Choose a lens'))}">
          ${choice('mode', 'glass', 'zoom', t('Magnifying glass'), t('Move the lens over the page.'), prefs.mag.mode === 'glass')}
          ${choice('mode', 'line', 'line', t('Reading lens'), t('Enlarge one line at a time.'), prefs.mag.mode === 'line')}
          ${choice('mode', 'tap', 'pointer', t('Tap or click to enlarge'), t('Open a paragraph in a larger view.'), prefs.mag.mode === 'tap')}
        </div>
        ${stepper('zoom', t('Zoom'), `${prefs.mag.zoom}×`, prefs.mag.zoom <= 1.5, prefs.mag.zoom >= 4, 'text')}
        ${prefs.mag.mode === 'glass' ? `
          <h3 class="meck-a11y__label">${t('Lens size')}</h3>
          ${seg('size', [['s', t('Small')], ['m', t('Medium')], ['l', t('Large')]], prefs.mag.size)}
          <div class="meck-a11y__row"><span class="meck-a11y__text" id="meck-a11y-l-freeze"><span class="meck-a11y__name">${t('Freeze lens')}</span><span class="meck-a11y__desc">${t('Keep it in place as you move the pointer.')}</span></span>
            <button type="button" class="meck-a11y__switch" role="switch" aria-checked="${prefs.mag.freeze}" aria-labelledby="meck-a11y-l-freeze" data-mag-freeze></button></div>` : ''}
        <p class="meck-a11y__note">${prefs.mag.mode === 'tap'
          ? t('Choose Done, then tap or click a paragraph to read it in a larger window.')
          : t('Use the arrow keys to move the lens, F to freeze it and + or − to zoom. Press Esc to turn it off.')}</p>`,
    }),
    reading: () => ({
      title: t('Reading'),
      back: true,
      body: `
        <h3 class="meck-a11y__label">${t('Font')}</h3>
        ${seg('font', [['default', t('Default')], ['readable', t('Easy to read')], ['serif', t('Serif')]], prefs.font)}
        ${sw('bold', t('Bold text'))}
        ${stepper('lh', t('Line spacing'), STEP_LABELS[prefs.lh], prefs.lh <= 0, prefs.lh >= 3)}
        ${stepper('ls', t('Letter spacing'), STEP_LABELS[prefs.ls], prefs.ls <= 0, prefs.ls >= 3)}
        ${stepper('ws', t('Word spacing'), STEP_LABELS[prefs.ws], prefs.ws <= 0, prefs.ws >= 3)}
        ${stepper('ps', t('Paragraph spacing'), STEP_LABELS[prefs.ps], prefs.ps <= 0, prefs.ps >= 3)}
        ${sw('ruler', t('Reading ruler'), t('A band that follows the pointer.'))}
        ${sw('mask', t('Reading mask'), t('Darkens the page above and below the pointer.'))}
        ${sw('narrow', t('Narrow reading width'), t('Shorter lines of text.'))}
        ${sw('calm', t('Distraction-free reading'), t('Hides side content, prompts and motion.'))}`,
    }),
    color: () => {
      const c = prefs.custom;
      const r1 = ratio(c.text, c.bg);
      const r2 = ratio(c.link, c.bg);
      const ok = r1 >= 4.5 && r2 >= 4.5;
      return {
        title: t('Color and contrast'),
        back: true,
        body: `
          <h3 class="meck-a11y__label">${t('Colors')}</h3>
          ${seg('theme', [['default', t('Default')], ['dark', t('Dark'), 'meck-a11y__swatch--dark'], ['high', t('High contrast'), 'meck-a11y__swatch--high'], ['light', t('Light contrast')]], prefs.theme, 2)}
          <h3 class="meck-a11y__label">${t('Color vision')}</h3>
          ${seg('filter', [['none', t('None')], ['grayscale', t('Grayscale')], ['redgreen', t('Red-green')], ['blueyellow', t('Blue-yellow')]], prefs.filter, 2)}
          <h3 class="meck-a11y__label">${t('Custom colors')}</h3>
          <div class="meck-a11y__row"><span class="meck-a11y__name" id="meck-a11y-l-custom">${t('Use my colors')}</span>
            <button type="button" class="meck-a11y__switch" role="switch" aria-checked="${c.on}" aria-labelledby="meck-a11y-l-custom" data-custom-toggle></button></div>
          <div class="meck-a11y__colors">
            <label for="meck-a11y-c-text">${t('Text')}</label><input type="color" id="meck-a11y-c-text" value="${c.text}" data-color="text">
            <label for="meck-a11y-c-bg">${t('Background')}</label><input type="color" id="meck-a11y-c-bg" value="${c.bg}" data-color="bg">
            <label for="meck-a11y-c-link">${t('Links')}</label><input type="color" id="meck-a11y-c-link" value="${c.link}" data-color="link">
          </div>
          <p class="meck-a11y__ratio ${ok ? 'meck-a11y__ratio--ok' : 'meck-a11y__ratio--bad'}">
            ${t('Contrast: text @a:1, links @b:1', { '@a': (Math.floor(r1 * 10) / 10).toFixed(1), '@b': (Math.floor(r2 * 10) / 10).toFixed(1) })} ·
            ${ok ? t('Meets WCAG AA (4.5:1)') : t('Below 4.5:1: hard to read for many people')}
          </p>`,
      };
    },
    highlights: () => ({
      title: t('Focus and highlights'),
      back: true,
      body: `
        ${sw('spotlight', t('Focus spotlight'), t('Dims the page around the focused item.'))}
        ${sw('links', t('Highlight links'))}
        ${sw('headings', t('Highlight headings'))}
        ${sw('buttons', t('Outline buttons'))}
        ${sw('important', t('Highlight important information'), t('Alerts, notices and dates.'))}
        ${sw('noimg', t('Hide decorative images'))}
        ${sw('motion', t('Reduce motion'))}`,
    }),
    navigation: () => ({
      title: t('Navigation'),
      back: true,
      body: `
        <button type="button" class="meck-a11y__card" data-outline>
          ${icon('list')}<span class="meck-a11y__text"><span class="meck-a11y__name">${t('Page outline')}</span><span class="meck-a11y__desc">${t('Jump to a heading or part of the page')}</span></span>${icon('next')}
        </button>
        ${sw('skip', t('Skip links'), t('Links to the main content, navigation, search and footer.'))}
        ${sw('focus', t('Enhanced keyboard focus'))}
        ${sw('cursor', t('Larger cursor'))}
        ${sw('targets', t('Larger click and tap targets'))}`,
    }),
  };

  function render() {
    if (!panel) {
      return;
    }
    const v = views[view]();
    const scroll = panel.querySelector('.meck-a11y__body')?.scrollTop || 0;
    const sameView = panel.dataset.screen === view;
    panel.dataset.screen = view;
    panel.querySelector('.meck-a11y__head').innerHTML = `
      ${v.back ? `<button type="button" class="meck-a11y__icon-btn meck-a11y__icon-btn--plain" data-view="main" aria-label="${esc(t('Back'))}">${icon('back')}</button>` : ''}
      <h2 class="meck-a11y__title" id="meck-a11y-title" tabindex="-1">${v.title}</h2>
      <button type="button" class="meck-a11y__icon-btn" data-close aria-label="${esc(t('Close'))}">${icon('close')}</button>`;
    panel.querySelector('.meck-a11y__body').innerHTML = v.body;
    panel.querySelector('[data-undo]').disabled = !history.length;
    panel.querySelector('[data-remember]').checked = prefs.remember;
    if (sameView) {
      panel.querySelector('.meck-a11y__body').scrollTop = scroll;
    }
  }

  const go = (to) => {
    view = to;
    render();
    panel.querySelector('.meck-a11y__body').scrollTop = 0;
    panel.querySelector('#meck-a11y-title').focus({ preventScroll: true });
  };

  /* -------------------------------------------------------- Page outline */

  const outline = () => {
    let dlg = document.getElementById('meck-a11y-outline');
    if (dlg) {
      dlg.remove();
    }
    dlg = document.createElement('dialog');
    dlg.id = 'meck-a11y-outline';
    dlg.className = 'meck-a11y-outline meck-a11y';
    dlg.style.position = 'fixed';
    const items = [];
    const seen = new Set();
    document.querySelectorAll('main, [role="main"], header, nav, footer, [role="search"], h1, h2, h3').forEach((el) => {
      if (el.closest('.meck-a11y, #meck-a11y-skip, [hidden], [aria-hidden="true"]') || seen.has(el) || !el.getClientRects().length) {
        return;
      }
      seen.add(el);
      const tag = el.tagName.toLowerCase();
      let label = '';
      let landmark = false;
      if (/^h[1-3]$/.test(tag)) {
        label = el.textContent.replace(/\s+/g, ' ').trim();
      }
      else {
        landmark = true;
        const names = { main: t('Main content'), header: t('Header'), nav: t('Navigation'), footer: t('Footer') };
        label = el.getAttribute('aria-label') || names[tag] || t('Search');
      }
      if (label) {
        items.push({ el, label, level: /^h[1-3]$/.test(tag) ? Number(tag[1]) : 0, landmark });
      }
    });
    dlg.innerHTML = `<div class="meck-a11y-outline__head"><h2 tabindex="-1">${t('Page outline')}</h2>
      <button type="button" class="meck-a11y__icon-btn" data-close-outline aria-label="${esc(t('Close'))}">${icon('close')}</button></div>
      <ol>${items.map((it, i) => `<li style="padding-left:${Math.max(0, it.level - 1)}rem"><a href="#" data-i="${i}" class="${it.landmark ? 'is-landmark' : ''}">${esc(it.label.slice(0, 120))}</a></li>`).join('')}</ol>`;
    dlg.addEventListener('click', (e) => {
      if (e.target.closest('[data-close-outline]') || e.target === dlg) {
        dlg.close();
        return;
      }
      const a = e.target.closest('a[data-i]');
      if (a) {
        e.preventDefault();
        const el = items[Number(a.dataset.i)].el;
        dlg.close();
        closePanel(false);
        if (!el.matches('a, button, input, select, textarea, [tabindex]')) {
          el.setAttribute('tabindex', '-1');
        }
        el.scrollIntoView({ block: 'start' });
        el.focus({ preventScroll: true });
      }
    });
    dlg.addEventListener('close', () => dlg.remove());
    document.body.appendChild(dlg);
    dlg.showModal();
    dlg.querySelector('h2').focus();
  };

  /* -------------------------------------------------------- Open, close */

  const toggles = () => Array.from(document.querySelectorAll('[data-meck-a11y-toggle]'));

  const place = () => {
    if (!panel || panel.hidden) {
      return;
    }
    const desktop = window.matchMedia('(min-width: 1024px)').matches;
    const button = opener && opener.getClientRects().length ? opener.getBoundingClientRect() : null;
    if (desktop && button) {
      const right = Math.max(16, window.innerWidth - button.right - 16);
      panel.style.setProperty('--meck-a11y-top', `${Math.round(button.bottom + 14)}px`);
      panel.style.setProperty('--meck-a11y-right', `${Math.round(right)}px`);
      panel.style.setProperty('--meck-a11y-arrow', `${Math.round(window.innerWidth - right - (button.left + button.width / 2) - 8)}px`);
    }
    else {
      const bar = document.querySelector('[data-meck-navbar]');
      const top = bar ? Math.max(0, bar.getBoundingClientRect().bottom) : 0;
      panel.style.setProperty('--meck-a11y-top', `${Math.round(top)}px`);
    }
  };

  const build = () => {
    panel = document.createElement('div');
    panel.id = 'meck-a11y-panel';
    panel.className = 'meck-a11y';
    panel.setAttribute('role', 'dialog');
    panel.setAttribute('aria-modal', 'false');
    panel.setAttribute('aria-labelledby', 'meck-a11y-title');
    panel.hidden = true;
    panel.innerHTML = `
      <div class="meck-a11y__head"></div>
      <div class="meck-a11y__body"></div>
      <div class="meck-a11y__foot">
        <label class="meck-a11y__remember"><input type="checkbox" data-remember> ${t('Remember on this device')}</label>
        <div class="meck-a11y__actions">
          <button type="button" class="meck-a11y__link" data-undo>${icon('undo')}${t('Undo')}</button>
          <button type="button" class="meck-a11y__link" data-reset>${t('Reset all')}</button>
          <button type="button" class="meck-a11y__done" data-close>${t('Done')}</button>
        </div>
      </div>
      <div class="meck-a11y__status" role="status" aria-live="polite"></div>`;
    document.body.appendChild(panel);

    panel.addEventListener('click', (e) => {
      const el = e.target.closest('button, [data-remember]');
      if (!el) {
        return;
      }
      const d = el.dataset;
      if ('close' in d) {
        closePanel(true);
      }
      else if (d.view) {
        go(d.view);
      }
      else if ('undo' in d) {
        undo();
      }
      else if ('reset' in d) {
        reset();
      }
      else if (d.toggle) {
        const on = !prefs[d.toggle];
        set({ [d.toggle]: on }, on ? t('On') : t('Off'));
      }
      else if (d.step) {
        const dir = Number(d.dir);
        if (d.step === 'scale') {
          set({ scale: Math.min(200, Math.max(80, prefs.scale + dir * 10)) }, t('Text size @n%', { '@n': Math.min(200, Math.max(80, prefs.scale + dir * 10)) }));
        }
        else if (d.step === 'zoom') {
          const z = Math.min(4, Math.max(1.5, Math.round((prefs.mag.zoom + dir * 0.5) * 2) / 2));
          set({ mag: { zoom: z } }, `${z}×`);
        }
        else {
          set({ [d.step]: Math.min(3, Math.max(0, prefs[d.step] + dir)) });
        }
      }
      else if (d.set) {
        if (d.set === 'size') {
          set({ mag: { size: d.value } });
        }
        else {
          set({ [d.set]: d.value });
        }
      }
      else if (d.choice === 'preset') {
        const def = PRESETS[d.value];
        // A preset starts from the defaults, keeping "remember" and the
        // magnifier as they are.
        set({ ...merge(DEFAULTS, def.set), remember: prefs.remember, mag: prefs.mag, preset: d.value }, t('@name preset on', { '@name': def.name }));
      }
      else if (d.choice === 'mode') {
        set({ mag: { mode: d.value } });
      }
      else if ('magToggle' in d) {
        set({ mag: { on: !prefs.mag.on } }, prefs.mag.on ? t('Magnifier off') : t('Magnifier on'));
      }
      else if ('magFreeze' in d) {
        set({ mag: { freeze: !prefs.mag.freeze } });
      }
      else if ('customToggle' in d) {
        set({ custom: { on: !prefs.custom.on } });
      }
      else if ('outline' in d) {
        outline();
      }
    });
    panel.addEventListener('change', (e) => {
      if (e.target.matches('[data-remember]')) {
        set({ remember: e.target.checked }, e.target.checked ? t('Settings will be remembered on this device.') : t('Settings will be forgotten when you close the browser.'));
      }
      else if (e.target.dataset.color) {
        set({ custom: { [e.target.dataset.color]: e.target.value, on: true } });
      }
    });
    panel.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') {
        e.stopPropagation();
        closePanel(true);
      }
    });
    window.addEventListener('resize', place);
  };

  function openPanel(button) {
    if (!panel) {
      build();
    }
    opener = button;
    view = 'main';
    // The language window, menu and search share the header: close them.
    document.querySelectorAll('[data-meck-menu-toggle][aria-expanded="true"], [data-meck-search-toggle][aria-expanded="true"]').forEach((other) => other.click());
    const langPanel = document.querySelector('[data-meck-lang-panel]');
    if (langPanel && langPanel.open) {
      langPanel.close();
    }
    render();
    panel.hidden = false;
    place();
    toggles().forEach((b) => b.setAttribute('aria-expanded', 'true'));
    panel.querySelector('#meck-a11y-title').focus({ preventScroll: true });
  }

  function closePanel(returnFocus) {
    if (!panel || panel.hidden) {
      return;
    }
    panel.hidden = true;
    toggles().forEach((b) => b.setAttribute('aria-expanded', 'false'));
    if (returnFocus && opener) {
      // Opened from the phone menu, which has closed: back to the menu button.
      const back = opener.getClientRects().length ? opener : document.querySelector('[data-meck-menu-toggle]');
      if (back && back.getClientRects().length) {
        back.focus();
      }
    }
  }

  Drupal.behaviors.meckAccessibility = {
    attach(context) {
      once('meck-a11y-toggle', '[data-meck-a11y-toggle]', context).forEach((button) => {
        button.addEventListener('click', (e) => {
          e.preventDefault();
          if (panel && !panel.hidden && opener === button) {
            closePanel(true);
          }
          else {
            openPanel(button);
          }
        });
      });
      once('meck-a11y-init', 'html', context).forEach(() => {
        // Effects that need the page (ruler, skip links, magnifier) start
        // here; classes were already set in <head>.
        if (prefs.ruler || prefs.mask || prefs.skip || prefs.mag.on || prefs.filter === 'redgreen' || prefs.filter === 'blueyellow') {
          apply();
        }
        document.addEventListener('keydown', (e) => {
          if (e.key === 'Escape' && panel && !panel.hidden && !panel.contains(document.activeElement)) {
            closePanel(false);
          }
        });
      });
    },
  };

  // For the magnifier and for testing.
  window.meckA11y = {
    get: () => clone(prefs),
    set: (c) => set(c),
    reset,
    undo,
  };
})(Drupal, drupalSettings, once);
