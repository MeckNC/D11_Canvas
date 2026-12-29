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

  const unsaved = () => !leaving && [...forms].some(([form, entry]) => form.isConnected && (entry.back || (entry.touched && state(form) !== entry.start)));

  // A link on the page gets a question of our own, with "Stay" picked. The
  // Back button and closing the tab get the browser's, which cannot be changed.
  const ask = (href) => {
    const dialog = document.createElement('dialog');
    dialog.className = 'pra-leave';
    dialog.setAttribute('aria-labelledby', 'pra-leave-title');
    const title = document.createElement('h2');
    title.id = 'pra-leave-title';
    title.textContent = Drupal.t('Your changes are not saved');
    const text = document.createElement('p');
    text.textContent = Drupal.t('If you leave this page, what you typed is lost.');
    const row = document.createElement('div');
    row.className = 'pra-leave__row';
    [[Drupal.t('Stay on this page'), 'button button--primary', null], [Drupal.t('Leave without saving'), 'button', href]].forEach(([label, classes, to]) => {
      const button = document.createElement('button');
      button.type = 'button';
      button.className = classes;
      button.textContent = label;
      button.autofocus = !to;
      button.addEventListener('click', () => {
        dialog.close();
        if (to) {
          leaving = true;
          window.location.assign(to);
        }
      });
      row.append(button);
    });
    dialog.append(title, text, row);
    dialog.addEventListener('close', () => dialog.remove());
    document.body.append(dialog);
    dialog.showModal();
  };
  document.addEventListener('click', (event) => {
    const link = event.target.closest('a[href]');
    if (!link || event.defaultPrevented || event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
      return;
    }
    const url = new URL(link.href, window.location.href);
    const same = url.pathname === window.location.pathname && url.search === window.location.search && url.hash;
    if (link.target === '_blank' || link.hasAttribute('download') || !url.protocol.startsWith('http') || same || !unsaved()) {
      return;
    }
    event.preventDefault();
    ask(link.href);
  });

  window.addEventListener('beforeunload', (event) => {
    if (unsaved()) {
      event.preventDefault();
      event.returnValue = '';
    }
  });
})(Drupal, once);
