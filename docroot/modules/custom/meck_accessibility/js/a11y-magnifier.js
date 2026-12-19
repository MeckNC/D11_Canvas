/**
 * @file
 * Magnifier for the Mecklenburg County accessibility panel.
 *
 * Loaded by js/a11y.js only when the magnifier is turned on. Three lenses:
 * - glass: a round lens that follows the pointer, finger or keyboard focus
 *   and shows the page enlarged under it. It shows a copy of the page taken
 *   when the lens starts (and again after the page changes): the copy is
 *   drawn by the browser from the same HTML and CSS, so text stays sharp.
 * - line: a bar along the bottom of the screen with the text under the
 *   pointer (or the focused element), enlarged.
 * - tap: tap or click a paragraph to read it in a larger window.
 *
 * Keys while the glass or line lens is on: arrows move the lens, F freezes
 * it, + and - change the zoom, Esc turns the magnifier off.
 *
 * Limits: the glass shows a still copy, so video, canvas and iframes (maps,
 * embedded forms) are left out and animations appear as they were when the
 * copy was taken (it is renewed when the page changes); typed form values
 * are copied. Parts fixed to the screen (the sticky header) appear at the
 * top of the page in the copy, so over them the lens shows what is behind.
 */
(() => {
  const SIZES = { s: 180, m: 260, l: 360 };
  const READABLE = 'p, li, h1, h2, h3, h4, h5, h6, dt, dd, td, th, blockquote, figcaption, label, legend, summary, a, button, .usa-button, .meck-button';

  let opts = null;
  let lens = null;
  let copy = null;
  let badge = null;
  let bar = null;
  let sheet = null;
  let x = window.innerWidth / 2;
  let y = window.innerHeight / 2;
  let frame = 0;
  let stale = true;
  let observer = null;
  let picked = null;

  const ours = (el) => el && el.closest && el.closest('.meck-a11y, .meck-a11y-lens, .meck-a11y-linebar, .meck-a11y-sheet');

  const style = () => {
    if (document.getElementById('meck-a11y-mag-style')) {
      return;
    }
    const css = document.createElement('style');
    css.id = 'meck-a11y-mag-style';
    css.textContent = `
      .meck-a11y-lens{position:fixed;z-index:2147483150;border:6px solid #fff;border-radius:50%;box-shadow:0 0 0 4px #0e6e77,0 12px 32px rgba(0,0,0,.35);overflow:hidden;pointer-events:none;background:#fff;contain:strict}
      .meck-a11y-lens__copy{position:absolute;left:0;top:0;transform-origin:0 0;pointer-events:none}
      .meck-a11y-lens__badge{position:fixed;z-index:2147483151;display:flex;align-items:center;gap:.3rem;padding:.3rem .75rem;border:3px solid #fff;border-radius:999px;background:#0e6e77;color:#fff;font:700 1rem/1 system-ui,sans-serif;pointer-events:none;transform:translate(-50%,-50%)}
      .meck-a11y-linebar{position:fixed;z-index:2147483150;left:0;right:0;bottom:0;max-height:40vh;overflow:hidden;padding:1rem 1.25rem calc(1rem + env(safe-area-inset-bottom));border-top:4px solid #0e6e77;background:#fff;color:#1b1b1b;font:500 calc(var(--z,2) * 1rem)/1.35 system-ui,sans-serif;box-shadow:0 -8px 24px rgba(0,0,0,.2);pointer-events:none}
      .meck-a11y-linebar:empty{display:none}
      .meck-a11y-picked{outline:4px solid #7fd4d9!important;outline-offset:3px;border-radius:4px;background:rgba(14,110,119,.15)}
      .meck-a11y-sheet{position:fixed;z-index:2147483160;left:0;right:0;bottom:0;max-height:70vh;display:flex;flex-direction:column;border-radius:18px 18px 0 0;background:#fff;color:#1b2a4e;box-shadow:0 -12px 36px rgba(0,0,0,.3);font-family:Roboto,system-ui,sans-serif}
      @media (min-width:1024px){.meck-a11y-sheet{left:50%;right:auto;bottom:auto;top:50%;width:min(46rem,90vw);border-radius:18px;transform:translate(-50%,-50%)}}
      .meck-a11y-sheet__head{display:flex;align-items:center;gap:.6rem;padding:1rem 1.25rem .5rem;font-weight:700;font-size:1.15rem}
      .meck-a11y-sheet__head span{flex:1}
      .meck-a11y-sheet__text{overflow-y:auto;padding:.25rem 1.25rem 1rem;font-size:calc(var(--z,2) * 1rem);line-height:1.35}
      .meck-a11y-sheet__foot{display:flex;align-items:center;gap:.5rem;padding:.75rem 1.25rem calc(1rem + env(safe-area-inset-bottom));border-top:1px solid #dfe1e2}
      .meck-a11y-sheet button{min-width:2.75rem;min-height:2.75rem;border:0;border-radius:8px;background:#eef1f5;color:#1b2a4e;font:600 1.2rem/1 inherit;cursor:pointer}
      .meck-a11y-sheet .meck-a11y-sheet__done{margin-left:auto;padding:0 1.5rem;background:#0e6e77;color:#fff;font-size:1.05rem}
      .meck-a11y-sheet__close{background:none!important}
      .meck-a11y-sheet :focus-visible{outline:3px solid #2058ca;outline-offset:2px}
      html.a11y-mag-tap body :is(main, [role="main"]) :is(p, li, h1, h2, h3, h4, h5, h6, dd, td, th, blockquote, figcaption){cursor:zoom-in}
    `;
    document.head.appendChild(css);
  };

  /* ------------------------------------------------------------- Glass */

  const takeCopy = () => {
    if (!lens) {
      return;
    }
    if (copy) {
      copy.remove();
    }
    copy = document.createElement('div');
    copy.className = 'meck-a11y-lens__copy';
    copy.setAttribute('aria-hidden', 'true');
    copy.style.width = `${document.documentElement.clientWidth}px`;
    // The page's own classes on <html> and <body> keep its styles.
    const page = document.body.cloneNode(true);
    page.querySelectorAll('script, noscript, .meck-a11y, .meck-a11y-lens, .meck-a11y-lens__badge, .meck-a11y-linebar, .meck-a11y-sheet, .meck-a11y-ruler, .meck-a11y-mask, dialog, iframe, video, audio').forEach((el) => el.remove());
    page.querySelectorAll('[id]').forEach((el) => el.removeAttribute('id'));
    page.querySelectorAll('input, textarea, select, a, button, [tabindex]').forEach((el) => el.setAttribute('tabindex', '-1'));
    // Copy typed values (cloneNode copies attributes, not live values).
    const live = document.body.querySelectorAll('input, textarea, select');
    const copies = page.querySelectorAll('input, textarea, select');
    copies.forEach((el, i) => {
      if (live[i] && 'value' in live[i]) {
        el.value = live[i].value;
      }
    });
    const wrapper = document.createElement('div');
    wrapper.className = document.body.className;
    wrapper.append(...page.childNodes);
    copy.appendChild(wrapper);
    lens.appendChild(copy);
    stale = false;
  };

  const drawGlass = () => {
    frame = 0;
    if (!lens) {
      return;
    }
    if (stale) {
      takeCopy();
    }
    const size = SIZES[opts.size] || SIZES.m;
    const z = opts.zoom;
    lens.style.width = `${size}px`;
    lens.style.height = `${size}px`;
    lens.style.left = `${x - size / 2}px`;
    lens.style.top = `${y - size / 2}px`;
    // The point under the pointer is shown in the middle of the lens.
    const pageX = x + window.scrollX;
    const pageY = y + window.scrollY;
    copy.style.transform = `translate(${size / 2 - 6 - pageX * z}px, ${size / 2 - 6 - pageY * z}px) scale(${z})`;
    badge.style.left = `${x}px`;
    badge.style.top = `${y + size / 2}px`;
    badge.innerHTML = `<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M21 21l-5-5M11 8v6M8 11h6"/></svg>${z}×${opts.freeze ? ' ❄' : ''}`;
  };

  /* -------------------------------------------------------------- Line */

  const textAt = (px, py) => {
    const el = document.elementFromPoint(px, py);
    if (!el || ours(el)) {
      return '';
    }
    const block = el.closest(READABLE) || el;
    const text = (block.innerText || block.textContent || '').replace(/\s+/g, ' ').trim();
    if (!text) {
      return '';
    }
    // Long blocks: the part of the text nearest the pointer.
    if (text.length <= 160) {
      return text;
    }
    const range = document.caretRangeFromPoint ? document.caretRangeFromPoint(px, py) : null;
    if (range && range.startContainer.nodeType === 3) {
      const node = range.startContainer.textContent;
      const at = range.startOffset;
      return node.slice(Math.max(0, at - 70), at + 90).replace(/\s+/g, ' ').trim();
    }
    return `${text.slice(0, 157)}…`;
  };

  const drawLine = () => {
    frame = 0;
    if (bar) {
      bar.style.setProperty('--z', opts.zoom);
      bar.textContent = textAt(x, y);
    }
  };

  /* -------------------------------------------------------------- Tap */

  const closeSheet = () => {
    if (sheet) {
      sheet.remove();
      sheet = null;
    }
    if (picked) {
      picked.classList.remove('meck-a11y-picked');
      const back = picked;
      picked = null;
      if (back.matches('a, button, [tabindex]')) {
        back.focus({ preventScroll: true });
      }
    }
  };

  const openSheet = (block) => {
    closeSheet();
    picked = block;
    block.classList.add('meck-a11y-picked');
    const t = opts.t;
    sheet = document.createElement('div');
    sheet.className = 'meck-a11y-sheet';
    sheet.setAttribute('role', 'dialog');
    sheet.setAttribute('aria-label', t('Magnified text'));
    sheet.style.setProperty('--z', opts.zoom);
    sheet.innerHTML = `
      <div class="meck-a11y-sheet__head"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M21 21l-5-5M11 8v6M8 11h6"/></svg><span>${t('Magnified text')}</span>
        <button type="button" class="meck-a11y-sheet__close" data-x aria-label="${t('Close')}">✕</button></div>
      <div class="meck-a11y-sheet__text" tabindex="0"></div>
      <div class="meck-a11y-sheet__foot">
        <button type="button" data-z="-0.5" aria-label="${t('Smaller')}">−</button><span data-zv>${opts.zoom}×</span><button type="button" data-z="0.5" aria-label="${t('Larger')}">+</button>
        <button type="button" class="meck-a11y-sheet__done" data-x>${t('Done')}</button>
      </div>`;
    sheet.querySelector('.meck-a11y-sheet__text').textContent = (block.innerText || block.textContent || '').replace(/[ \t]+/g, ' ').trim();
    sheet.addEventListener('click', (e) => {
      const b = e.target.closest('button');
      if (!b) {
        return;
      }
      if ('x' in b.dataset) {
        closeSheet();
      }
      else if (b.dataset.z) {
        opts.zoom = Math.min(4, Math.max(1.5, opts.zoom + Number(b.dataset.z)));
        sheet.style.setProperty('--z', opts.zoom);
        sheet.querySelector('[data-zv]').textContent = `${opts.zoom}×`;
        if (window.meckA11y) {
          window.meckA11y.set({ mag: { zoom: opts.zoom } });
        }
      }
    });
    sheet.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') {
        closeSheet();
      }
    });
    document.body.appendChild(sheet);
    sheet.querySelector('.meck-a11y-sheet__text').focus();
  };

  // Text blocks only: never the header, menus, forms or the panel's button.
  const TAP_BLOCKS = 'p, li, h1, h2, h3, h4, h5, h6, dt, dd, td, th, blockquote, figcaption';
  const onTap = (e) => {
    if (ours(e.target) || e.button > 0
      || e.target.closest('header, nav, form, [role="navigation"], [role="search"], [data-meck-a11y-toggle], input, select, textarea, button, label, summary, dialog')) {
      return;
    }
    const block = e.target.closest(TAP_BLOCKS);
    if (!block || !(block.innerText || '').trim()) {
      return;
    }
    // In this mode a click shows the text instead of following the link.
    e.preventDefault();
    e.stopPropagation();
    openSheet(block);
  };

  /* ---------------------------------------------------------- Movement */

  const schedule = () => {
    if (!frame) {
      frame = window.requestAnimationFrame(opts.mode === 'glass' ? drawGlass : drawLine);
    }
  };
  const onMove = (e) => {
    if (opts.freeze) {
      return;
    }
    x = e.clientX;
    y = e.clientY;
    schedule();
  };
  const onFocus = (e) => {
    if (opts.freeze || ours(e.target)) {
      return;
    }
    const r = e.target.getBoundingClientRect();
    x = r.left + Math.min(r.width / 2, 120);
    y = r.top + r.height / 2;
    schedule();
  };
  const onKey = (e) => {
    if (!opts || opts.mode === 'tap' || e.altKey || e.ctrlKey || e.metaKey) {
      return;
    }
    const field = e.target.closest && e.target.closest('input, textarea, select, [contenteditable="true"], .meck-a11y');
    if (field) {
      return;
    }
    const stepPx = e.shiftKey ? 80 : 24;
    const moves = { ArrowLeft: [-stepPx, 0], ArrowRight: [stepPx, 0], ArrowUp: [0, -stepPx], ArrowDown: [0, stepPx] };
    if (moves[e.key]) {
      e.preventDefault();
      x = Math.min(window.innerWidth, Math.max(0, x + moves[e.key][0]));
      y = Math.min(window.innerHeight, Math.max(0, y + moves[e.key][1]));
      schedule();
    }
    else if (e.key === 'f' || e.key === 'F') {
      opts.freeze = !opts.freeze;
      if (opts.onFreeze) {
        opts.onFreeze(opts.freeze);
      }
      schedule();
    }
    else if (e.key === '+' || e.key === '=' || e.key === '-') {
      opts.zoom = Math.min(4, Math.max(1.5, opts.zoom + (e.key === '-' ? -0.5 : 0.5)));
      if (window.meckA11y) {
        window.meckA11y.set({ mag: { zoom: opts.zoom } });
      }
    }
    else if (e.key === 'Escape' && window.meckA11y) {
      window.meckA11y.set({ mag: { on: false } });
    }
  };

  const teardown = () => {
    window.removeEventListener('pointermove', onMove);
    document.removeEventListener('focusin', onFocus);
    document.removeEventListener('keydown', onKey);
    document.removeEventListener('click', onTap, true);
    window.removeEventListener('scroll', schedule);
    if (observer) {
      observer.disconnect();
      observer = null;
    }
    [lens, badge, bar].forEach((el) => el && el.remove());
    lens = copy = badge = bar = null;
    closeSheet();
    document.documentElement.classList.remove('a11y-mag-tap');
  };

  window.meckA11yMagnifier = {
    start(next) {
      const modeChanged = !opts || opts.mode !== next.mode;
      opts = { ...next };
      style();
      if (modeChanged) {
        teardown();
      }
      if (opts.mode === 'glass') {
        if (!lens) {
          lens = document.createElement('div');
          lens.className = 'meck-a11y-lens';
          lens.setAttribute('aria-hidden', 'true');
          badge = document.createElement('div');
          badge.className = 'meck-a11y-lens__badge';
          badge.setAttribute('aria-hidden', 'true');
          document.body.append(lens, badge);
          stale = true;
          // Renew the copy after the page changes (at most every 800 ms).
          let timer = 0;
          observer = new MutationObserver((list) => {
            if (list.some((m) => !ours(m.target))) {
              window.clearTimeout(timer);
              timer = window.setTimeout(() => { stale = true; schedule(); }, 800);
            }
          });
          observer.observe(document.body, { childList: true, subtree: true, characterData: true });
          window.addEventListener('pointermove', onMove, { passive: true });
          window.addEventListener('scroll', schedule, { passive: true });
          document.addEventListener('focusin', onFocus);
          document.addEventListener('keydown', onKey);
        }
        schedule();
      }
      else if (opts.mode === 'line') {
        if (!bar) {
          bar = document.createElement('div');
          bar.className = 'meck-a11y-linebar';
          bar.setAttribute('aria-hidden', 'true');
          document.body.appendChild(bar);
          window.addEventListener('pointermove', onMove, { passive: true });
          document.addEventListener('focusin', onFocus);
          document.addEventListener('keydown', onKey);
        }
        schedule();
      }
      else if (opts.mode === 'tap') {
        document.documentElement.classList.add('a11y-mag-tap');
        document.removeEventListener('click', onTap, true);
        document.addEventListener('click', onTap, true);
      }
    },
    stop() {
      teardown();
      opts = null;
    },
  };
})();
