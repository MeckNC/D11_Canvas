/**
 * @file
 * Ordinance page: Contents toggles, phone Contents bar (pinned to the top of
 * the screen, or under a fixed site header) whose button opens Contents as a
 * panel over the page, current-location highlight (only the current article
 * expanded), Filter within this ordinance, Copy link, Print, and smooth
 * in-page links that move focus to the target (no animation with
 * prefers-reduced-motion).
 */
(function (Drupal, once, drupalSettings) {
  'use strict';

  function escRe(s) { return s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'); }

  // Wrap matches in <mark> using text nodes only (no HTML parsing of input).
  function highlight(root, term) {
    const re = new RegExp(escRe(term), 'gi');
    const test = new RegExp(escRe(term), 'i');
    const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, {
      acceptNode(n) {
        const p = n.parentElement;
        if (!p || p.closest('.meck-ord__hd, button, mark')) { return NodeFilter.FILTER_REJECT; }
        return test.test(n.nodeValue) ? NodeFilter.FILTER_ACCEPT : NodeFilter.FILTER_SKIP;
      }
    });
    const nodes = [];
    while (walker.nextNode()) { nodes.push(walker.currentNode); }
    nodes.forEach((n) => {
      const frag = document.createDocumentFragment();
      let last = 0;
      n.nodeValue.replace(re, (m, i) => {
        frag.appendChild(document.createTextNode(n.nodeValue.slice(last, i)));
        const mk = document.createElement('mark');
        mk.textContent = m;
        frag.appendChild(mk);
        last = i + m.length;
        return m;
      });
      frag.appendChild(document.createTextNode(n.nodeValue.slice(last)));
      n.parentNode.replaceChild(frag, n);
    });
  }
  function unhighlight(root) {
    root.querySelectorAll('mark').forEach((m) => { m.replaceWith(document.createTextNode(m.textContent)); });
    root.normalize();
  }

  Drupal.behaviors.meckOrdinancePage = {
    attach(context) {
      once('meck-ord-page', '.meck-ord--page', context).forEach((page) => {
        document.body.classList.add('meck-ord-printing');
        const side = page.querySelector('.meck-ord__side');
        if (!side) { return; }
        const togs = [...side.querySelectorAll('.meck-ord__tog')];
        const setOpen = (b, open) => {
          b.setAttribute('aria-expanded', open ? 'true' : 'false');
          const ul = document.getElementById(b.getAttribute('aria-controls'));
          if (ul) { ul.hidden = !open; }
        };
        togs.forEach((b) => b.addEventListener('click', () => setOpen(b, b.getAttribute('aria-expanded') !== 'true')));

        // Phone bar offset: 0, or the bottom of a site header / admin toolbar
        // that is fixed or sticky and on screen right now.
        const mbar = page.querySelector('.meck-ord__mbar');
        if (mbar) {
          const mqPhone = window.matchMedia('(max-width: 900px)');
          const sel = 'header, [role="banner"], .usa-header, .region-header, #meckco-header, .meckco-header, .usa-site-alert, #toolbar-bar, .toolbar-tray-horizontal, #gin-toolbar-bar, .gin-secondary-toolbar, body > *, body > * > *, body > * > * > *';
          let cands = null;
          const measure = () => {
            if (!mqPhone.matches) { return; }
            if (!cands) {
              cands = [...document.querySelectorAll(sel)].filter((el) => !el.closest('.meck-ord') && !el.contains(page) && ['fixed', 'sticky'].includes(getComputedStyle(el).position));
            }
            let bottom = 0;
            const w = window.innerWidth;
            cands.forEach((el) => {
              const cs = getComputedStyle(el);
              if (!['fixed', 'sticky'].includes(cs.position) || cs.display === 'none' || cs.visibility === 'hidden' || parseFloat(cs.opacity) === 0) { return; }
              const r = el.getBoundingClientRect();
              // A bar across the top of the screen, not a floating widget.
              if (r.height < 1 || r.height > window.innerHeight * 0.4 || r.width < w * 0.6 || r.top > 1 || r.bottom <= 0) { return; }
              bottom = Math.max(bottom, r.bottom);
            });
            // Logged-in Drupal toolbar.
            if (document.getElementById('toolbar-administration')) {
              bottom = Math.max(bottom, parseFloat(getComputedStyle(document.body).getPropertyValue('--drupal-displace-offset-top')) || parseFloat(document.body.style.paddingTop) || 0);
            }
            page.style.setProperty('--meck-ord-top', Math.round(bottom) + 'px');
            page.style.setProperty('--meck-ord-mbar', Math.round(mbar.offsetHeight) + 'px');
          };
          let mt = false;
          const onScroll = () => { if (!mt) { mt = true; requestAnimationFrame(() => { mt = false; measure(); }); } };
          window.addEventListener('scroll', onScroll, { passive: true });
          window.addEventListener('resize', () => { cands = null; onScroll(); });
          document.addEventListener('drupalViewportOffsetChange', () => { cands = null; onScroll(); });
          measure();
        }

        // Phone Contents button: opens the list as a panel over the page,
        // right where the reader is.
        const mb = page.querySelector('.meck-ord__mtoggle');
        const closeBtn = side.querySelector('.meck-ord__close');
        if (mb) {
          const scrim = document.createElement('div');
          scrim.className = 'meck-ord__scrim';
          scrim.setAttribute('aria-hidden', 'true');
          side.after(scrim);
          const isOpen = () => side.classList.contains('is-open');
          const focusables = () => [...side.querySelectorAll('a[href], button')].filter((x) => x.offsetParent !== null && !x.closest('[hidden]'));
          const onKey = (e) => {
            if (!isOpen()) { return; }
            if (e.key === 'Escape') { e.preventDefault(); closePanel(true); return; }
            if (e.key === 'Tab') {
              // Keep focus inside the open panel.
              const f = focusables();
              if (!f.length) { return; }
              const first = f[0], last = f[f.length - 1];
              if (e.shiftKey && (document.activeElement === first || !side.contains(document.activeElement))) { e.preventDefault(); last.focus(); }
              else if (!e.shiftKey && (document.activeElement === last || !side.contains(document.activeElement))) { e.preventDefault(); first.focus(); }
            }
          };
          function closePanel(returnFocus) {
            if (!isOpen()) { return; }
            side.classList.remove('is-open');
            scrim.classList.remove('is-open');
            document.body.classList.remove('meck-ord-lock');
            mb.setAttribute('aria-expanded', 'false');
            document.removeEventListener('keydown', onKey);
            if (returnFocus) { mb.focus(); }
          }
          function openPanel() {
            side.classList.add('is-open');
            scrim.classList.add('is-open');
            document.body.classList.add('meck-ord-lock');
            mb.setAttribute('aria-expanded', 'true');
            document.addEventListener('keydown', onKey);
            // Show the current section in the list.
            const on = side.querySelector('a.is-on');
            side.scrollTop = 0;
            if (on) {
              const top = on.getBoundingClientRect().top - side.getBoundingClientRect().top + side.scrollTop;
              side.scrollTop = Math.max(0, top - side.clientHeight / 3);
            }
            (closeBtn && closeBtn.offsetParent !== null ? closeBtn : side.querySelector('a, button')).focus({ preventScroll: true });
          }
          mb.addEventListener('click', () => (isOpen() ? closePanel(true) : openPanel()));
          if (closeBtn) { closeBtn.addEventListener('click', () => closePanel(true)); }
          scrim.addEventListener('click', () => closePanel(true));
          // A link closes the panel first; the in-page link handler below then
          // scrolls to the target and moves focus there.
          side.addEventListener('click', (e) => { if (e.target.closest('a') && isOpen()) { closePanel(false); } });
          // Leaving the phone layout closes the panel.
          const mq = window.matchMedia('(max-width: 900px)');
          const onMq = () => { if (!mq.matches) { closePanel(false); } };
          if (mq.addEventListener) { mq.addEventListener('change', onMq); }
          window.addEventListener('beforeprint', () => closePanel(false));
        }

        // Copy link.
        page.querySelectorAll('.meck-ord__copy').forEach((b) => b.addEventListener('click', () => {
          const url = location.href.split('#')[0] + '#' + b.dataset.id;
          const label = b.querySelector('span');
          const done = () => { label.textContent = Drupal.t('Copied'); setTimeout(() => { label.textContent = Drupal.t('Copy link'); }, 2000); };
          if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(url).then(done, () => { location.hash = b.dataset.id; }); }
          else { location.hash = b.dataset.id; done(); }
        }));

        // Current location in Contents.
        const links = [...side.querySelectorAll('a[href^="#"]')];
        const where = page.querySelector('.meck-ord__where');
        const byId = new Map(links.map((a) => [a.getAttribute('href').slice(1), a]));
        const secs = [...page.querySelectorAll('.meck-ord__code section[id]')].filter((s) => byId.has(s.id));
        let curId = null;
        let curTog;
        let spyOff = false;
        function setCur(id) {
          if (id === curId) { return; }
          curId = id;
          links.forEach((a) => {
            const on = a.getAttribute('href') === '#' + id;
            a.classList.toggle('is-on', on);
            if (on) {
              a.setAttribute('aria-current', 'location');
              const ul = a.closest('ul[id]');
              const t = ul ? side.querySelector('[aria-controls="' + ul.id + '"]') : null;
              if (t !== curTog) {
                // Article changed: only the current article stays expanded.
                // A manual toggle is kept until the next article change.
                curTog = t;
                togs.forEach((x) => { setOpen(x, x === t); x.classList.toggle('is-cur', x === t); });
              }
              // Keep the current link visible inside a scrolling sidebar.
              if (side.scrollHeight > side.clientHeight && getComputedStyle(side).position === 'sticky') {
                const top = a.offsetTop;
                if (top < side.scrollTop || top + a.offsetHeight > side.scrollTop + side.clientHeight) {
                  side.scrollTop = Math.max(0, top - side.clientHeight / 3);
                }
              }
              if (where) { where.textContent = a.textContent; }
            }
            else { a.removeAttribute('aria-current'); }
          });
        }
        if (secs.length) {
          let ticking = false;
          const spy = () => {
            ticking = false;
            if (spyOff) { return; }
            // Same offset as the sticky header clearance (scroll-margin-top).
            const off = (parseFloat(getComputedStyle(secs[0]).scrollMarginTop) || 140) + 8;
            let cur = secs[0];
            for (const s of secs) {
              if (s.hidden) { continue; }
              if (s.getBoundingClientRect().top < off) { cur = s; } else { break; }
            }
            setCur(cur.id);
          };
          window.addEventListener('scroll', () => { if (!ticking) { ticking = true; requestAnimationFrame(spy); } }, { passive: true });
          spy();
          page.meckOrdSpy = spy;
        }

        // Filter within this ordinance.
        const f = page.querySelector('#meck-ord-filter');
        const st = page.querySelector('.meck-ord__count');
        const clr = page.querySelector('.meck-ord__clear');
        const arts = [...page.querySelectorAll('.meck-ord__art')];
        // Smallest numbered parts: subsections, else sections, else the article.
        const units = arts.flatMap((a) => {
          const ss = [...a.querySelectorAll(':scope > .meck-ord__sec')];
          if (!ss.length) { return [a]; }
          return ss.flatMap((s) => { const sub = [...s.querySelectorAll(':scope > .meck-ord__sub')]; return sub.length ? sub : [s]; });
        });
        const unitWord = (drupalSettings.meckOrdinance || {}).unitWord;
        const chapters = unitWord === 'chapter';
        const nArt = arts.length;
        const plural = (n, one, many) => (n === 1 ? one : many);
        function run() {
          const t = f.value.trim();
          let n = 0;
          units.forEach((s) => {
            unhighlight(s);
            const hit = !t || s.textContent.toLowerCase().includes(t.toLowerCase());
            s.hidden = !hit;
            if (hit && t) { n++; highlight(s, t); }
          });
          page.querySelectorAll('.meck-ord__sec').forEach((s) => {
            const sub = [...s.querySelectorAll(':scope > .meck-ord__sub')];
            if (sub.length) { s.hidden = !sub.some((x) => !x.hidden); }
          });
          arts.forEach((a) => {
            const ss = [...a.querySelectorAll(':scope > .meck-ord__sec')];
            if (ss.length) { a.hidden = !ss.some((s) => !s.hidden); }
          });
          clr.hidden = !t;
          st.textContent = t
            ? Drupal.t('@n @what match “@t”', { '@n': n, '@what': plural(n, Drupal.t('section'), Drupal.t('sections')), '@t': t })
            : !unitWord ? Drupal.t('@n @what. Type to narrow.', { '@n': units.length, '@what': plural(units.length, Drupal.t('section'), Drupal.t('sections')) })
            : Drupal.t('@n @what in @a @arts. Type to narrow.', { '@n': units.length, '@what': plural(units.length, Drupal.t('section'), Drupal.t('sections')), '@a': nArt, '@arts': chapters ? plural(nArt, Drupal.t('chapter'), Drupal.t('chapters')) : plural(nArt, Drupal.t('article'), Drupal.t('articles')) });
        }
        let tm;
        f.addEventListener('input', () => { clearTimeout(tm); tm = setTimeout(run, 150); });
        clr.addEventListener('click', () => { f.value = ''; run(); f.focus(); });
        run();

        // Print the whole ordinance.
        const clearForPrint = () => { if (f.value) { f.value = ''; run(); } };
        window.addEventListener('beforeprint', clearForPrint);
        const pr = page.querySelector('.meck-ord__print');
        if (pr) { pr.addEventListener('click', () => { clearForPrint(); window.print(); }); }

        // Smooth in-page links: Contents, cross-references, Back to top.
        const reduce = window.matchMedia('(prefers-reduced-motion: reduce)');
        const focusTarget = (el) => {
          let h = el.id === 'meck-ord-top'
            ? (page.querySelector('.meck-ord__title') || el)
            : (el.matches('h1, h2, h3, h4, h5, h6') ? el : el.querySelector('h1, h2, h3, h4, h5, h6')) || el;
          if (!h.hasAttribute('tabindex') && !h.matches('a, button, input, select, textarea')) { h.setAttribute('tabindex', '-1'); }
          h.focus({ preventScroll: true });
        };
        let resume;
        const resumeSpy = () => {
          clearTimeout(resume);
          spyOff = false;
          if (page.meckOrdSpy) { page.meckOrdSpy(); }
        };
        page.addEventListener('click', (e) => {
          const a = e.target.closest('a[href^="#"]');
          if (!a || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) { return; }
          let id;
          try { id = decodeURIComponent(a.getAttribute('href').slice(1)); } catch (err) { return; }
          const el = id && document.getElementById(id);
          if (!el || !page.contains(el)) { return; }
          e.preventDefault();
          // A filtered-out target is shown again by clearing the filter.
          if (el.closest('[hidden]')) { clearForPrint(); }
          const smooth = !reduce.matches;
          if (smooth) {
            // Pause the Contents highlight while scrolling so passing
            // articles don't open and close on the way.
            spyOff = true;
            clearTimeout(resume);
            window.addEventListener('scrollend', resumeSpy, { once: true });
            resume = setTimeout(resumeSpy, 1200);
          }
          el.scrollIntoView({ behavior: smooth ? 'smooth' : 'auto', block: 'start' });
          if (location.hash !== '#' + id) { history.pushState(null, '', '#' + id); }
          focusTarget(el);
          if (!smooth) { resumeSpy(); }
        });
      });
    }
  };
})(Drupal, once, drupalSettings);
