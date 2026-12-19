/**
 * @file
 * County languages page: move language tiles between Quick access, More
 * languages and Inactive, order Quick access, search inactive languages.
 *
 * The "Language codes" fields follow every move; Save sends them.
 */
((Drupal, once) => {
  Drupal.behaviors.meckLanguagesAdmin = {
    attach(context) {
      once('meck-langs', '[data-meck-langs]', context).forEach((form) => {
        form.classList.add('meck-langs--js');
        const max = parseInt(form.dataset.maxQuick, 10) || 4;
        const list = (key) => form.querySelector(`[data-meck-langs-list="${key}"]`);
        const field = (key) => form.querySelector(`[data-meck-langs-field="${key}"]`);
        const search = form.querySelector('[data-meck-langs-search]');
        const none = form.querySelector('[data-meck-langs-none]');
        const status = document.createElement('div');
        status.className = 'visually-hidden';
        status.setAttribute('role', 'status');
        form.prepend(status);

        const names = {
          quick: Drupal.t('Quick access'),
          more: Drupal.t('More languages'),
          inactive: Drupal.t('Inactive languages'),
        };

        const sortAZ = (ul) => {
          Array.from(ul.children)
            .sort((a, b) => a.dataset.english.localeCompare(b.dataset.english))
            .forEach((li) => ul.appendChild(li));
        };

        const filter = () => {
          if (!search) {
            return;
          }
          const query = search.value.trim().toLowerCase();
          let shown = 0;
          list('inactive').querySelectorAll('.meck-langs__tile').forEach((li) => {
            const match = !query || li.dataset.terms.includes(query);
            li.hidden = !match;
            shown += match ? 1 : 0;
          });
          none.hidden = shown > 0;
        };

        const update = () => {
          ['quick', 'more', 'inactive'].forEach((key) => {
            const count = form.querySelector(`[data-meck-langs-group="${key}"] [data-meck-langs-count]`);
            if (count) {
              count.textContent = `(${list(key).children.length})`;
            }
          });
          const codes = (key) => Array.from(list(key).children).map((li) => li.dataset.code).join(', ');
          field('quick').value = codes('quick');
          field('more').value = codes('more');
          const full = list('quick').children.length >= max;
          form.querySelectorAll('[data-meck-langs-move="quick"]').forEach((button) => {
            button.disabled = full;
            button.title = full ? Drupal.t('Quick access is full (@max). Move one out first.', { '@max': max }) : '';
          });
          // Arrows: the first and last Quick access tile cannot go further.
          const tiles = Array.from(list('quick').children);
          tiles.forEach((li, i) => {
            const up = li.querySelector('[data-meck-langs-move="up"]');
            const down = li.querySelector('[data-meck-langs-move="down"]');
            // The site language stays first.
            const first = tiles[0]?.hasAttribute('data-site-language') ? 1 : 0;
            if (up) {
              up.disabled = i <= first;
            }
            if (down) {
              down.disabled = i === tiles.length - 1;
            }
          });
        };

        form.addEventListener('click', (event) => {
          const button = event.target.closest('[data-meck-langs-move]');
          if (!button || button.disabled) {
            return;
          }
          event.preventDefault();
          const li = button.closest('.meck-langs__tile');
          const move = button.dataset.meckLangsMove;
          const label = li.querySelector('.meck-langs__english')?.textContent || li.querySelector('.meck-langs__name').textContent;
          let to = move;
          if (move === 'up' && li.previousElementSibling) {
            li.parentElement.insertBefore(li, li.previousElementSibling);
            to = null;
          }
          else if (move === 'down' && li.nextElementSibling) {
            li.parentElement.insertBefore(li.nextElementSibling, li);
            to = null;
          }
          else if (move === 'active') {
            to = 'more';
          }
          if (to) {
            const target = list(to);
            target.appendChild(li);
            li.hidden = false;
            if (to !== 'quick') {
              sortAZ(target);
            }
            status.textContent = Drupal.t('@lang moved to @group.', { '@lang': label, '@group': names[to] });
          }
          else {
            status.textContent = Drupal.t('@lang moved.', { '@lang': label });
          }
          update();
          filter();
          // Keep focus on the tile: the same arrow, or its first button.
          const again = li.querySelector(`[data-meck-langs-move="${move}"]`);
          const visible = Array.from(li.querySelectorAll('.meck-langs__btn')).find((b) => b.offsetParent !== null && !b.disabled);
          ((again && again.offsetParent !== null && !again.disabled) ? again : visible)?.focus();
          li.classList.add('is-moved');
          setTimeout(() => li.classList.remove('is-moved'), 900);
        });

        search?.addEventListener('input', filter);
        // Enter in the search box must not save the page.
        search?.addEventListener('keydown', (event) => {
          if (event.key === 'Enter') {
            event.preventDefault();
          }
        });
        update();
      });
    },
  };
})(Drupal, once);
