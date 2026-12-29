/**
 * @file
 * Athletics forms: warns before unsaved work is lost, and puts the keyboard
 * on the message after a save.
 */
((Drupal, once) => {
  'use strict';

  // What a person typed, without the hidden fields that scripts change.
  const state = (form) => JSON.stringify([...form.elements]
    .filter((e) => e.name && !['hidden', 'submit', 'button'].includes(e.type))
    .map((e) => [e.name, e.type === 'checkbox' || e.type === 'radio' ? e.checked : e.value]));
  const forms = new Map();
  let leaving = false;

  Drupal.behaviors.parkRecAthleticsForms = {
    attach(context) {
      once('pra-unsaved', 'main form[method="post"], .region-content form[method="post"]', context).forEach((form) => {
        // A form that came back with an error still holds unsaved work.
        const entry = { start: state(form), back: !!form.querySelector('.error, [aria-invalid="true"]'), touched: false };
        forms.set(form, entry);
        ['input', 'change'].forEach((type) => form.addEventListener(type, () => { entry.touched = true; }));
        form.addEventListener('submit', () => {
          leaving = true;
          // A download or a stopped submit leaves the person on the page.
          setTimeout(() => { leaving = false; }, 8000);
        });
      });
      once('pra-message', '[data-drupal-messages] .messages--status, [data-drupal-messages] .messages--error', context).slice(0, 1).forEach((message) => {
        if (document.querySelector('[data-pra-done]')) {
          return;
        }
        message.tabIndex = -1;
        message.focus();
      });
    },
  };

  window.addEventListener('beforeunload', (event) => {
    const unsaved = [...forms].some(([form, entry]) => form.isConnected && (entry.back || (entry.touched && state(form) !== entry.start)));
    if (unsaved && !leaving) {
      event.preventDefault();
      event.returnValue = '';
    }
  });
})(Drupal, once);
