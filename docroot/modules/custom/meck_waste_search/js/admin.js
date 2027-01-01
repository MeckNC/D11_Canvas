/**
 * @file
 * Waste search items: narrows the list while you type.
 */
(function (Drupal, once) {
  'use strict';

  Drupal.behaviors.meckWasteAdmin = {
    attach(context) {
      once('meck-waste-admin', '.meck-waste-admin__find', context).forEach((input) => {
        const form = input.closest('form');
        const rows = [...form.querySelectorAll('.meck-waste-admin__items tbody tr')];
        const count = form.querySelector('.meck-waste-admin__count');
        // Enter must not press Undo, the page's only button.
        input.addEventListener('keydown', (event) => {
          if (event.key === 'Enter') {
            event.preventDefault();
          }
        });
        input.addEventListener('input', () => {
          const wanted = input.value.trim().toLowerCase();
          let shown = 0;
          rows.forEach((row) => {
            row.hidden = !row.textContent.toLowerCase().includes(wanted);
            shown += row.hidden ? 0 : 1;
          });
          count.textContent = Drupal.formatPlural(shown, '1 item', '@count items');
        });
      });
    },
  };
})(Drupal, once);
