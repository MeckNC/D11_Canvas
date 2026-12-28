/**
 * @file
 * Shows the result as soon as the checks are done.
 */
((Drupal, drupalSettings, once) => {
  Drupal.behaviors.meckPublishChecks = {
    attach(context) {
      const settings = drupalSettings.meckPublishChecks;
      once('meck-publish-checks', '.meck-checks__state', context).forEach(() => {
        if (!settings || !settings.status) {
          return;
        }
        const ask = () => {
          fetch(settings.status, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
            .then((response) => (response.ok ? response.json() : { busy: true }))
            .then((state) => {
              if (state.busy) {
                setTimeout(ask, 4000);
              }
              else {
                // Without the form data of the button that was pressed.
                window.location.replace(window.location.pathname);
              }
            })
            .catch(() => setTimeout(ask, 8000));
        };
        setTimeout(ask, 3000);
      });
    },
  };
})(Drupal, drupalSettings, once);
