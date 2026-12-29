/**
 * @file
 * Rainout or change: shows the games of the places that are picked, and says
 * on the button what it will do.
 */
((Drupal, once) => {
  'use strict';

  Drupal.behaviors.leagueChangeDay = {
    attach(context) {
      once('ls-done', '[data-pra-done]', context).forEach((message) => message.focus());
      once('ls-change-day', '[data-pra-go]', context).forEach((button) => {
        const form = button.form;
        const places = [...form.querySelectorAll('[data-pra-pick]')];
        const rows = [...form.querySelectorAll('[data-pra-place]')];
        const list = form.querySelector('.pra-games');
        const empty = form.querySelector('[data-pra-empty]');
        const all = form.querySelector('[data-pra-fields]');
        const day = form.querySelector('[name="new_date"]');
        const what = () => form.querySelector('[name="what"]:checked')?.value || 'cancel';
        const update = () => {
          const on = places.filter((p) => p.checked).map((p) => p.dataset.praPick);
          const mode = what();
          let count = 0;
          let shown = 0;
          rows.forEach((row) => {
            const canceled = row.dataset.praCanceled === '1';
            const fits = on.includes(row.dataset.praPlace) && (mode === 'move' || canceled === (mode === 'restore'));
            row.hidden = !fits;
            shown += fits ? 1 : 0;
            count += fits && row.querySelector('input').checked ? 1 : 0;
          });
          list.hidden = !shown;
          empty.hidden = shown > 0;
          empty.textContent = on.length ? Drupal.t('No games at these places fit your choice.') : Drupal.t('Pick a place first.');
          button.disabled = !count;
          const games = Drupal.formatPlural(count, '1 game', '@count games');
          const date = day && day.value ? new Date(`${day.value}T12:00`) : null;
          const months = ['Jan.', 'Feb.', 'March', 'April', 'May', 'June', 'July', 'Aug.', 'Sept.', 'Oct.', 'Nov.', 'Dec.'];
          if (mode === 'move') {
            button.value = date ? Drupal.t('Move @games to @day', { '@games': games, '@day': `${months[date.getMonth()]} ${date.getDate()}` }) : Drupal.t('Move @games', { '@games': games });
          }
          else {
            button.value = mode === 'restore' ? Drupal.t('Put @games back on', { '@games': games }) : Drupal.t('Cancel @games', { '@games': games });
          }
        };
        if (all) {
          all.hidden = false;
          all.addEventListener('click', () => {
            const ids = all.dataset.praFields.split(' ');
            places.forEach((p) => { p.checked = ids.includes(p.dataset.praPick); });
            update();
          });
        }
        // Drupal knows a button by the words it was made with.
        const words = button.value;
        form.addEventListener('submit', () => { button.value = words; });
        form.addEventListener('change', update);
        update();
      });
    },
  };
})(Drupal, once);
