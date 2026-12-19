/**
 * @file
 * A Save draft button at the bottom of each tab of Canvas's right panel.
 *
 * Page data, Content and Settings each get a sticky "Save draft" button
 * (0.22.0). Canvas keeps one draft per page, so the button saves the whole
 * page, the same as "Save draft" in the top bar: it presses that button and
 * shows its state (Saving…, Draft saved 3:31 p.m.). Before saving it lets
 * the field being typed in finish sending its change.
 */
(() => {
  const top = () => document.querySelector('.meck-draft-btn:not(.meck-draft-btn--undo):not(.meck-draft-btn--close)');

  function decorate(panel) {
    if (panel.querySelector(':scope > .meck-panel-save')) {
      return;
    }
    const bar = document.createElement('div');
    bar.className = 'meck-panel-save';
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'meck-panel-save__button';
    button.textContent = 'Save draft';
    const help = document.createElement('span');
    help.className = 'meck-panel-save__help';
    help.textContent = 'Saves the whole page as a draft. Visitors still see the published page.';
    button.addEventListener('click', async () => {
      const main = top();
      if (!main || main.disabled) {
        return;
      }
      button.dataset.waiting = '1';
      button.disabled = true;
      button.textContent = 'Saving…';
      // Let the field being edited send its change first.
      if (document.activeElement && document.activeElement !== document.body) {
        document.activeElement.blur();
      }
      await new Promise((r) => { setTimeout(r, 800); });
      delete button.dataset.waiting;
      main.click();
    });
    bar.append(button, help);
    panel.appendChild(bar);
  }

  function sync() {
    const main = top();
    document.querySelectorAll('[class*="_contextualPanel_"] [role="tabpanel"]').forEach((panel) => {
      if (panel.hidden || panel.getAttribute('data-state') === 'inactive') {
        return;
      }
      decorate(panel);
      const button = panel.querySelector(':scope > .meck-panel-save .meck-panel-save__button');
      if (!button) {
        return;
      }
      button.parentElement.hidden = !main;
      if (!main || button.dataset.waiting) {
        return;
      }
      if (button.textContent !== main.textContent) {
        button.textContent = main.textContent;
      }
      if (button.disabled !== main.disabled) {
        button.disabled = main.disabled;
      }
    });
  }

  const start = () => {
    setInterval(sync, 400);
  };
  if (document.body) {
    start();
  }
  else {
    document.addEventListener('DOMContentLoaded', start);
  }
})();
