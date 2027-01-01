/**
 * @file
 * CheckMeck Waste Search: shows what to do with an item as you type.
 *
 * Looks at whole words in the item's name, its everyday words ("TV",
 * "fridge") and its note. Plurals and small typing mistakes still match. The
 * closest items come first. The items are the A to Z list on the page.
 */
(function (Drupal, once) {
  'use strict';

  const FIRST = 5;
  // Words that say nothing about the item.
  const SKIP = ['a', 'an', 'and', 'the', 'of', 'for', 'my', 'old', 'or', 'with', 'in', 'to', 'i', 'do', 'how', 'can', 'get', 'rid', 'dispose', 'throw', 'away', 'recycle', 'recycling', 'includes', 'items', 'similar', 'other', 'more'];

  const stem = (word) => {
    if (word.length > 4 && word.endsWith('ies')) {
      return word.slice(0, -3) + 'y';
    }
    if (word.length > 4 && /(ch|sh|ss|x|z)es$/.test(word)) {
      return word.slice(0, -2);
    }
    return word.length > 3 && word.endsWith('s') && !word.endsWith('ss') ? word.slice(0, -1) : word;
  };

  const words = (text) => text.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '')
    .replace(/[’']/g, '').split(/[^a-z0-9]+/).filter(Boolean).map(stem);

  // Whether two words differ by one letter: one added, lost, changed or two
  // swapped.
  const near = (a, b) => {
    if (Math.abs(a.length - b.length) > 1 || a[0] !== b[0]) {
      return false;
    }
    let i = 0;
    while (i < a.length && a[i] === b[i]) {
      i += 1;
    }
    const rest = (x, n) => x.slice(i + n);
    return rest(a, 1) === rest(b, 1) || rest(a, 1) === rest(b, 0) || rest(a, 0) === rest(b, 1)
      || (a[i] === b[i + 1] && a[i + 1] === b[i] && rest(a, 2) === rest(b, 2));
  };

  // How well one typed word fits an item: 0 for not at all.
  const fit = (word, item) => {
    let best = 0;
    [[item.name, 100], [item.words, 80], [item.note, 40]].forEach(([list, points]) => {
      list.forEach((w, i) => {
        let score = 0;
        if (w === word) {
          score = points;
        }
        else if (w.startsWith(word)) {
          score = points * 0.8;
        }
        else if (word.length > 4 && points > 40 && near(word, w)) {
          score = points * 0.5;
        }
        // The first word of a name says most.
        if (score && i === 0 && points === 100) {
          score += 10;
        }
        best = Math.max(best, score);
      });
    });
    return best;
  };

  const search = (query, items) => {
    let typed = words(query);
    const telling = typed.filter((word) => !SKIP.includes(word));
    typed = telling.length ? telling : typed;
    if (typed.join('').length < 2) {
      return null;
    }
    const scored = items.map((item) => {
      const fits = typed.map((word) => fit(word, item));
      return {
        item,
        all: fits.every(Boolean),
        // With several words, the last is most often the thing itself.
        score: fits.reduce((sum, points, i) => sum + points * (i === fits.length - 1 ? 2 : 1), 0),
      };
    }).filter((found) => found.score > 0);
    const exact = scored.filter((found) => found.all);
    const list = (exact.length ? exact : scored).sort((a, b) => b.score - a.score || a.item.index - b.item.index);
    return { close: !exact.length, items: list.map((found) => found.item) };
  };

  Drupal.behaviors.meckWasteSearch = {
    attach(context) {
      once('meck-waste-search', '[data-meck-waste-search]', context).forEach((root) => {
        const part = (name) => root.querySelector('.meck-waste-search__' + name);
        const form = part('form');
        const input = part('input');
        const clear = part('clear');
        const status = part('status');
        const results = part('results');
        const more = part('more');
        const items = [...root.querySelectorAll('.meck-waste-search__all .meck-waste-search__item')].map((element, index) => ({
          element,
          index,
          name: words(element.querySelector('.meck-waste-search__name').textContent),
          words: words(element.dataset.words || ''),
          note: words((element.querySelector('.meck-waste-search__note') || {}).textContent || ''),
        }));
        let timer = null;
        form.hidden = false;

        const add = (found) => found.forEach((item) => results.appendChild(item.element.cloneNode(true)));

        const say = (text, now) => {
          clearTimeout(timer);
          // While someone types, wait, so a screen reader is not interrupted.
          timer = setTimeout(() => { status.textContent = text; }, now ? 0 : 600);
        };

        const render = (now) => {
          const query = input.value.trim();
          const found = search(query, items);
          results.textContent = '';
          results.hidden = true;
          more.hidden = true;
          clear.hidden = query === '';
          if (!found) {
            say(now && query ? Drupal.t('Type at least two letters.') : '', now);
            return;
          }
          if (!found.items.length) {
            say(Drupal.t('We don’t have “@item” on the list. Try another word, or call 311.', { '@item': query }), now);
            return;
          }
          add(found.items.slice(0, FIRST));
          results.hidden = false;
          const rest = found.items.slice(FIRST);
          if (rest.length) {
            more.textContent = Drupal.formatPlural(rest.length, 'Show 1 more', 'Show @count more');
            more.hidden = false;
            more.onclick = () => {
              more.hidden = true;
              add(rest);
              const next = results.children[FIRST];
              next.tabIndex = -1;
              next.focus();
            };
          }
          say(found.close
            ? Drupal.t('“@item” isn’t on the list. These are the closest items.', { '@item': query })
            : Drupal.formatPlural(found.items.length, '1 match for “@item.”', '@count matches for “@item.”', { '@item': query }), now);
        };

        input.addEventListener('input', () => render(false));
        input.addEventListener('keydown', (event) => {
          if (event.key === 'Escape' && input.value) {
            event.preventDefault();
            input.value = '';
            render(true);
          }
        });
        clear.addEventListener('click', () => {
          input.value = '';
          render(true);
          input.focus();
        });
        form.addEventListener('submit', (event) => {
          event.preventDefault();
          render(true);
          // Puts the phone keyboard away, so the answer is in view.
          status.focus({ preventScroll: true });
        });
        root.querySelectorAll('.meck-waste-search__chip').forEach((chip) => {
          chip.addEventListener('click', () => {
            input.value = chip.textContent;
            render(true);
          });
        });
        // A link can open the page with an answer: ?item=paint.
        const asked = new URLSearchParams(window.location.search).get('item');
        if (asked) {
          input.value = asked.slice(0, 60);
          render(true);
        }
      });
    },
  };
})(Drupal, once);
