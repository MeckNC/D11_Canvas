/**
 * @file
 * Language select (1.0.168).
 *
 * The banner tab (desktop) and the globe button (phones) open one
 * "Select a language" card, placed under the button that opened it. Close
 * button, Escape and a click outside close it; focus goes back to the
 * button.
 */
((Drupal, once) => {
  Drupal.behaviors.meckLanguageSelect = {
    attach(context) {
      once('meck-lang', '[data-meck-lang-panel]', context).forEach((panel) => {
        const header = panel.closest('[data-meck-header]') || panel.parentElement;
        const toggles = () => Array.from(document.querySelectorAll(`[data-meck-lang-toggle][aria-controls="${panel.id}"]`));
        let opener = null;

        const place = () => {
          if (!opener || panel.hidden) {
            return;
          }
          const box = header.getBoundingClientRect();
          const button = opener.getBoundingClientRect();
          const desktop = window.matchMedia('(min-width: 1024px)').matches;
          if (desktop) {
            panel.style.top = `${Math.round(button.bottom - box.top)}px`;
            panel.style.right = `${Math.max(16, Math.round(box.right - button.right))}px`;
          }
          else {
            const bar = header.querySelector('[data-meck-navbar]');
            const bottom = bar ? bar.getBoundingClientRect().bottom : button.bottom;
            panel.style.top = `${Math.round(bottom - box.top + 12)}px`;
            panel.style.right = '';
          }
          // Lets the language list scroll within the space below the card's top.
          panel.style.setProperty('--meck-lang-top', `${Math.max(0, Math.round(panel.getBoundingClientRect().top))}px`);
        };

        const set = (open, button) => {
          if (open) {
            opener = button;
            // The phone menu and the search panel share the space: close them.
            document.querySelectorAll('[data-meck-menu-toggle][aria-expanded="true"], [data-meck-search-toggle][aria-expanded="true"]').forEach((other) => other.click());
          }
          panel.hidden = !open;
          toggles().forEach((toggle) => toggle.setAttribute('aria-expanded', open ? 'true' : 'false'));
          if (open) {
            place();
            const title = panel.querySelector('#meck-language-title');
            (title || panel).focus({ preventScroll: true });
          }
        };

        const close = (returnFocus) => {
          if (panel.hidden) {
            return;
          }
          const button = opener;
          set(false);
          if (returnFocus && button) {
            button.focus();
          }
        };

        toggles().forEach((toggle) => {
          toggle.addEventListener('click', (event) => {
            event.stopPropagation();
            if (!panel.hidden && opener === toggle) {
              close(false);
            }
            else {
              set(true, toggle);
            }
          });
        });
        panel.querySelector('[data-meck-lang-close]')?.addEventListener('click', () => close(true));
        document.addEventListener('keydown', (event) => {
          if (event.key === 'Escape' && !panel.hidden) {
            close(panel.contains(document.activeElement));
          }
        });
        document.addEventListener('click', (event) => {
          if (!panel.hidden && !panel.contains(event.target) && !toggles().some((toggle) => toggle.contains(event.target))) {
            close(false);
          }
        });
        window.addEventListener('resize', place);
        document.addEventListener('meck:header-resize', place);
      });
    },
  };
})(Drupal, once);
