/**
 * @file
 * Ordinance list: Filter ordinances, Sort A–Z / Z–A, show 9 then Show more.
 * From 3 letters the filter also searches the full text (data-search-url
 * JSON): title and description matches rank first, then full-text matches,
 * each card showing up to 3 matching sections. If the request fails the
 * filter falls back to titles and descriptions. Without JavaScript every
 * card shows.
 */
(function (Drupal, once) {
  'use strict';
  const STEP = 9;

  Drupal.behaviors.meckOrdinanceList = {
    attach(context) {
      once('meck-ord-list', '[data-meck-ord-list]', context).forEach((root) => {
        const list = root.querySelector('.meck-ord__cards');
        if (!list) { return; }
        const ctl = root.querySelector('.meck-ord__lctl');
        const q = root.querySelector('.meck-ord__q');
        const sort = root.querySelector('.meck-ord__sort');
        const st = root.querySelector('.meck-ord__count');
        const nm = root.querySelector('.meck-ord__nomatch');
        const qt = root.querySelector('.meck-ord__qterm');
        const clr = root.querySelector('.meck-ord__clear');
        const clr2 = root.querySelector('.meck-ord__clear2');
        const more = root.querySelector('.meck-ord__more');
        const moreWrap = root.querySelector('.meck-ord__more-wrap');
        const fade = root.querySelector('.meck-ord__fade');
        const cards = [...list.children];
        ctl.hidden = false;
        const url = root.dataset.searchUrl;
        const found = new Map();
        let shown = STEP;
        let matches = [];
        let text = null;
        let busy = false;
        let ctrl = null;

        const key = () => q.value.trim().toLowerCase().replace(/\s+/g, ' ');
        function compute() {
          const term = key();
          const dir = sort.value === 'za' ? -1 : 1;
          text = term.length >= 3 && found.get(term) ? found.get(term) : null;
          const rank = (c) => (!term || c.dataset.search.includes(term) ? 0 : 1);
          matches = cards.filter((c) => rank(c) === 0 || (text && text.has(c.dataset.nid)));
          matches.sort((a, b) => (rank(a) - rank(b)) || a.dataset.title.localeCompare(b.dataset.title, 'en', { sensitivity: 'base', numeric: true }) * dir);
        }
        function hits(card) {
          const old = card.querySelector('.meck-ord__hitbox');
          if (old) { old.remove(); }
          const r = text && text.get(card.dataset.nid);
          if (!r) { return; }
          const box = document.createElement('div');
          box.className = 'meck-ord__hitbox';
          const ul = document.createElement('ul');
          ul.className = 'meck-ord__hits';
          ul.setAttribute('aria-label', Drupal.t('Matching sections in @t', { '@t': card.dataset.title }));
          r.hits.forEach((h) => {
            const li = document.createElement('li');
            const a = document.createElement('a');
            a.href = h.href;
            const b = document.createElement('strong');
            b.textContent = [h.label, h.heading].filter(Boolean).join(' ');
            const m = document.createElement('mark');
            m.textContent = h.match;
            a.append(b, document.createElement('br'), h.pre, m, h.post);
            li.appendChild(a);
            ul.appendChild(li);
          });
          box.appendChild(ul);
          if (r.count > r.hits.length) {
            const p = document.createElement('p');
            p.className = 'meck-ord__hitmore';
            p.textContent = Drupal.formatPlural(r.count - r.hits.length, '1 more matching section', '@count more matching sections');
            box.appendChild(p);
          }
          card.appendChild(box);
        }
        function fetchText(term) {
          if (!url || term.length < 3 || found.has(term)) { return; }
          if (ctrl) { ctrl.abort(); }
          ctrl = new AbortController();
          busy = true;
          fetch(url + '?q=' + encodeURIComponent(term), { signal: ctrl.signal, headers: { Accept: 'application/json' } })
            .then((r) => (r.ok ? r.json() : Promise.reject(r.status)))
            .then((d) => { found.set(term, new Map(d.results.map((x) => [String(x.nid), x]))); })
            .catch((e) => { if (e && e.name === 'AbortError') { throw e; } found.set(term, null); })
            .then(() => { busy = false; if (key() === term) { draw(); } })
            .catch(() => {});
        }
        function status() {
          const term = q.value.trim();
          const n = Math.min(shown, matches.length);
          const word = matches.length === 1 ? (root.dataset.one || Drupal.t('ordinance')) : (root.dataset.many || Drupal.t('ordinances'));
          let secs = 0;
          if (text) { text.forEach((r) => { secs += r.count; }); }
          st.textContent = term
            ? Drupal.t('Showing @n of @m @w matching “@t”', { '@n': n, '@m': matches.length, '@w': word, '@t': term }) +
              (busy ? '. ' + Drupal.t('Searching the full text…') : '') +
              (text && secs ? '. ' + Drupal.formatPlural(secs, '1 matching section in the full text', '@count matching sections in the full text') : '')
            : Drupal.t('Showing @n of @m @w, @o', { '@n': n, '@m': matches.length, '@w': word, '@o': sort.value === 'za' ? Drupal.t('Z to A') : Drupal.t('A to Z') });
          const left = matches.length - n;
          moreWrap.hidden = left <= 0;
          fade.hidden = left <= 0;
          if (left > 0) { more.querySelector('.meck-ord__n').textContent = Drupal.t('(@n more)', { '@n': Math.min(STEP, left) }); }
        }
        function paint(from) {
          matches.forEach((c, i) => { c.hidden = i >= shown; c.classList.toggle('is-new', from !== undefined && i >= from && i < shown); });
        }
        function draw() {
          shown = STEP;
          compute();
          const set = new Set(matches);
          cards.forEach((c) => { if (!set.has(c)) { c.hidden = true; } });
          matches.forEach((c) => list.appendChild(c));
          cards.forEach(hits);
          paint();
          const term = q.value.trim();
          list.hidden = !matches.length && !busy;
          nm.hidden = !!matches.length || busy;
          clr.hidden = !term;
          qt.textContent = term;
          status();
        }
        more.addEventListener('click', () => {
          const start = shown;
          shown += STEP;
          paint(start);
          status();
          const first = matches[start];
          if (first) { first.querySelector('a').focus(); }
        });
        let t;
        q.addEventListener('input', () => {
          clearTimeout(t);
          t = setTimeout(() => {
            const term = key();
            busy = false;
            if (ctrl && !found.has(term)) { ctrl.abort(); }
            fetchText(term);
            draw();
          }, 250);
        });
        sort.addEventListener('change', draw);
        [clr, clr2].forEach((b) => b.addEventListener('click', () => { q.value = ''; draw(); q.focus(); }));
        draw();
      });
    }
  };
})(Drupal, once);
