/**
 * @file
 * Language select (1.0.169), from the Dec. 18 design.
 *
 * The banner tab (desktop) and the globe button (phones) open the
 * "Select a language" <dialog> as a modal: a centered window on desktop, a
 * sheet under the navy bar on phones. The close button, Escape and a click
 * on the dimmed page close it; focus goes back to the button.
 *
 * The search box filters by own name, English name or code.
 *
 * "Remember my choice on this device": picking a language with the box
 * ticked keeps its code in this browser's localStorage (no cookie, so page
 * caching is not affected, and nothing is sent to the server). Later pages
 * that are published in that language open in it. Picking with the box
 * cleared forgets the choice.
 */
((Drupal, once) => {
  const KEY = 'meck.language';

  const stored = () => {
    try {
      return window.localStorage.getItem(KEY);
    }
    catch (e) {
      return null;
    }
  };
  const store = (code) => {
    try {
      if (code) {
        window.localStorage.setItem(KEY, code);
      }
      else {
        window.localStorage.removeItem(KEY);
      }
    }
    catch (e) {
      // Storage blocked: the choice is simply not remembered.
    }
  };

  const ENGLISH = 'meck.language.english';

  /**
   * Whether this page was opened with "View in English" (this tab only).
   */
  const english = (current) => {
    try {
      const page = window.sessionStorage.getItem(ENGLISH);
      if (!page) {
        return false;
      }
      if (page === window.location.pathname || (page === '*' && current && current.dataset.meckLangCode === 'en')) {
        window.sessionStorage.setItem(ENGLISH, window.location.pathname);
        return true;
      }
      window.sessionStorage.removeItem(ENGLISH);
    }
    catch (e) {
      // Storage blocked: nothing was remembered either.
    }
    return false;
  };

  Drupal.behaviors.meckLanguageSelect = {
    attach(context) {
      once('meck-lang', '[data-meck-lang-panel]', context).forEach((panel) => {
        // Open the remembered language if this page is published in it.
        const remembered = stored();
        const current = panel.querySelector('[data-meck-lang-browse] [aria-current="true"]');
        // 1.0.187: "View in English" in the translation notice
        // (meck_global_alerts) was picked for this page: stay on it.
        const stay = english(current);
        if (!stay && remembered && current && current.dataset.meckLangCode !== remembered) {
          const target = panel.querySelector(`[data-meck-lang-browse] [data-meck-lang-code="${CSS.escape(remembered)}"]`);
          if (target && target.href && target.href !== window.location.href) {
            window.location.replace(target.href);
            return;
          }
        }

        const header = panel.closest('[data-meck-header]') || document;
        const toggles = () => Array.from(document.querySelectorAll(`[data-meck-lang-toggle][aria-controls="${panel.id}"]`));
        const search = panel.querySelector('[data-meck-lang-search]');
        const browse = panel.querySelector('[data-meck-lang-browse]');
        const results = panel.querySelector('[data-meck-lang-results]');
        const count = panel.querySelector('[data-meck-lang-count]');
        const remember = panel.querySelector('[data-meck-lang-remember]');
        const modal = typeof panel.showModal === 'function';
        let opener = null;

        // Phones: the sheet starts under the navy bar.
        const place = () => {
          const bar = header.querySelector('[data-meck-navbar]');
          const top = bar ? Math.max(0, Math.round(bar.getBoundingClientRect().bottom)) : 0;
          panel.style.setProperty('--meck-lang-top', `${top}px`);
        };

        const filter = () => {
          const query = search.value.trim().toLowerCase();
          browse.hidden = query !== '';
          results.hidden = query === '';
          if (!query) {
            count.textContent = '';
            return;
          }
          let shown = 0;
          results.querySelectorAll('[data-meck-lang-terms]').forEach((item) => {
            const match = item.dataset.meckLangTerms.includes(query);
            item.hidden = !match;
            shown += match ? 1 : 0;
          });
          count.textContent = shown ? count.dataset.label.replace('@count', shown) : count.dataset.none;
        };

        const open = (button) => {
          opener = button;
          // The phone menu and the search panel share the space: close them.
          document.querySelectorAll('[data-meck-menu-toggle][aria-expanded="true"], [data-meck-search-toggle][aria-expanded="true"]').forEach((other) => other.click());
          remember.checked = stored() !== null || remember.defaultChecked;
          place();
          if (modal) {
            panel.showModal();
          }
          else {
            panel.setAttribute('open', '');
          }
          document.documentElement.classList.add('meck-lang-open');
          toggles().forEach((toggle) => toggle.setAttribute('aria-expanded', 'true'));
          panel.querySelector('#meck-language-title')?.focus({ preventScroll: true });
        };

        const close = () => {
          if (modal && panel.open) {
            panel.close();
          }
          else {
            panel.removeAttribute('open');
          }
        };

        panel.addEventListener('close', () => {
          document.documentElement.classList.remove('meck-lang-open');
          toggles().forEach((toggle) => toggle.setAttribute('aria-expanded', 'false'));
          search.value = '';
          filter();
          // 1.0.178: opened from the phone menu, which has closed: back to
          // the menu button instead.
          const back = opener && opener.getClientRects().length ? opener : document.querySelector('[data-meck-menu-toggle]');
          back?.focus();
          opener = null;
        });

        toggles().forEach((toggle) => {
          toggle.addEventListener('click', (event) => {
            event.stopPropagation();
            if (panel.open) {
              close();
            }
            else {
              open(toggle);
            }
          });
        });
        panel.querySelector('[data-meck-lang-close]')?.addEventListener('click', close);
        // A click on the dimmed page around the window (the dialog itself,
        // not its frame) closes it.
        panel.addEventListener('click', (event) => {
          if (event.target === panel) {
            close();
          }
        });
        if (!modal) {
          document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && panel.open) {
              close();
            }
          });
        }
        search.addEventListener('input', filter);
        // Enter in the search box opens the only match.
        search.addEventListener('keydown', (event) => {
          if (event.key !== 'Enter') {
            return;
          }
          const matches = Array.from(results.querySelectorAll('[data-meck-lang-terms]:not([hidden]) a'));
          if (matches.length === 1) {
            event.preventDefault();
            matches[0].click();
          }
        });
        panel.addEventListener('click', (event) => {
          const link = event.target.closest('a[data-meck-lang-code]');
          if (!link) {
            return;
          }
          store(remember.checked ? link.dataset.meckLangCode : null);
          // 1.0.181: show that the page in that language is loading. A click
          // that opens a new tab or window leaves this page as it is.
          if (!(event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button > 0)) {
            loading(link);
          }
          // Move the check to the chosen language right away (in every list
          // it is in), so the tap shows while the page in that language loads.
          const code = link.dataset.meckLangCode;
          const check = panel.querySelector('.meck-lang-panel__check');
          panel.querySelectorAll('a[data-meck-lang-code]').forEach((a) => {
            const chosen = a.dataset.meckLangCode === code;
            a.classList.toggle('is-current', chosen);
            if (chosen) {
              a.setAttribute('aria-current', 'true');
              if (check && !a.querySelector('.meck-lang-panel__check')) {
                a.appendChild(check.cloneNode(true));
              }
            }
            else {
              a.removeAttribute('aria-current');
              a.querySelector('.meck-lang-panel__check')?.remove();
            }
          });
        });
        // 1.0.181: a spinner on the chosen language and "Loading…" while
        // its page loads. Back to normal if the browser shows this page again
        // from its history (Back button).
        const status = document.createElement('p');
        status.className = 'meck-lang-panel__status';
        status.setAttribute('role', 'status');
        status.setAttribute('aria-live', 'polite');
        panel.querySelector('.meck-lang-panel__remember, [data-meck-lang-remember]')?.before(status);
        if (!status.isConnected) {
          panel.appendChild(status);
        }
        const loading = (link) => {
          panel.querySelectorAll('.is-loading').forEach((a) => a.classList.remove('is-loading'));
          link.classList.add('is-loading');
          panel.setAttribute('aria-busy', 'true');
          const name = link.querySelector('.meck-lang-panel__name')?.textContent.trim() || link.textContent.trim();
          const english = link.querySelector('.meck-lang-panel__english')?.textContent.trim();
          status.textContent = Drupal.t('Loading @language…', { '@language': english && english !== name ? `${name} (${english})` : name });
          status.hidden = false;
        };
        window.addEventListener('pageshow', (event) => {
          if (event.persisted) {
            panel.querySelectorAll('.is-loading').forEach((a) => a.classList.remove('is-loading'));
            panel.removeAttribute('aria-busy');
            status.textContent = '';
            status.hidden = true;
          }
        });
        status.hidden = true;
        // Clearing the box forgets the choice right away.
        remember.addEventListener('change', () => {
          if (!remember.checked) {
            store(null);
          }
        });
        window.addEventListener('resize', () => panel.open && place());
        document.addEventListener('meck:header-resize', () => panel.open && place());
      });
    },
  };
})(Drupal, once);
