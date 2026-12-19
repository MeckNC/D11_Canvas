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
  const topUndo = () => document.querySelector('.meck-draft-btn--undo');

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
    // 0.23.1: Undo beside it, shown when the top bar's Undo would be.
    const undo = document.createElement('button');
    undo.type = 'button';
    undo.className = 'meck-panel-save__undo';
    undo.textContent = 'Undo changes';
    undo.title = 'Undo the changes since the last saved draft';
    undo.hidden = true;
    undo.addEventListener('click', () => {
      const main = topUndo();
      if (main && !main.disabled) {
        main.click();
      }
    });
    const row = document.createElement('div');
    row.className = 'meck-panel-save__row';
    row.append(button, undo);
    bar.append(row, help);
    panel.appendChild(bar);
  }

  function sync() {
    const main = top();
    document.querySelectorAll('[class*="_contextualPanel_"] [role="tabpanel"]').forEach((panel) => {
      if (panel.hidden || panel.getAttribute('data-state') === 'inactive') {
        return;
      }
      decorate(panel);
      // 0.23.2: Canvas re-renders the panel's fields, which can leave the
      // bar above them. Keep it last, so it sits at the bottom.
      const own = panel.querySelector(':scope > .meck-panel-save');
      if (own && panel.lastElementChild !== own) {
        panel.appendChild(own);
      }
      const button = panel.querySelector(':scope > .meck-panel-save .meck-panel-save__button');
      if (!button) {
        return;
      }
      button.closest('.meck-panel-save').hidden = !main;
      const undo = panel.querySelector(':scope > .meck-panel-save .meck-panel-save__undo');
      const mainUndo = topUndo();
      if (undo) {
        const show = !!mainUndo && !mainUndo.hidden;
        if (undo.hidden === show) {
          undo.hidden = !show;
        }
      }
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
