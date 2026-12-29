/**
 * @file
 * Shows the result as soon as the checks are done, and keeps the focus.
 */
((Drupal, drupalSettings, once) => {
  const MARK = 'meckChecksFocus';
  const mark = (value) => {
    try {
      if (value) {
        window.sessionStorage.setItem(MARK, window.location.pathname);
        return false;
      }
      const here = window.sessionStorage.getItem(MARK) === window.location.pathname;
      window.sessionStorage.removeItem(MARK);
      return here;
    }
    catch (e) {
      return false;
    }
  };

  Drupal.behaviors.meckPublishChecks = {
    attach(context) {
      const settings = drupalSettings.meckPublishChecks;
      once('meck-publish-checks', '.meck-checks__state', context).forEach((state) => {
        // A button loads the page again, and the button may be gone then. The
        // focus goes to the result, so the keyboard goes on from there.
        document.querySelectorAll('.meck-checks input[type="submit"], .meck-checks button[type="submit"], [form^="meck-publish-checks-page"]').forEach((button) => {
          button.addEventListener('click', () => mark(true));
        });
        if (mark()) {
          state.focus();
        }
        if (!settings || !settings.status) {
          return;
        }
        let timer = null;
        const show = () => {
          if (state.contains(document.activeElement) || document.activeElement === document.body) {
            mark(true);
          }
          // Without the form data of the button that was pressed.
          window.location.replace(window.location.pathname);
        };
        const later = (ms) => {
          clearTimeout(timer);
          timer = setTimeout(ask, ms);
        };
        function ask() {
          clearTimeout(timer);
          fetch(settings.status, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } })
            .then((response) => (response.ok ? response.json() : { busy: !settings.retry, retry: settings.retry }))
            .then((now) => {
              // Drawn while AI did not answer: a new try has started.
              if (settings.retry ? now.busy || !now.retry : !now.busy) {
                show();
              }
              else {
                later(settings.retry ? 20000 : 4000);
              }
            })
            .catch(() => later(8000));
        }
        later(3000);
        // Browsers slow down a tab that is not on top.
        document.addEventListener('visibilitychange', () => {
          if (!document.hidden) {
            ask();
          }
        });
        window.addEventListener('pageshow', (event) => {
          if (event.persisted) {
            ask();
          }
        });
      });
    },
  };
})(Drupal, drupalSettings, once);
