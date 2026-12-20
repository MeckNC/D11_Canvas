/**
 * @file
 * "Suggest alt text (AI)" on News photos missing alt text (1.7.0).
 *
 * Asks meck_ai_editor's A06 for a draft of one photo's alt text and puts it
 * in that photo's box. Nothing is saved until the editor clicks Save.
 */
(() => {
  let token = null;
  const csrf = async () => {
    if (!token) {
      token = await (await fetch(Drupal.url('session/token'), { credentials: 'same-origin' })).text();
    }
    return token;
  };

  Drupal.behaviors.meckMissingAlt = {
    attach(context) {
      once('meck-missing-alt', '.meck-missing-alt__suggest', context).forEach((button) => {
        const row = button.closest('.meck-missing-alt__row');
        const box = row && row.querySelector('.meck-missing-alt__alt');
        if (!box) {
          return;
        }
        const status = document.createElement('div');
        status.className = 'meck-missing-alt__status';
        status.setAttribute('aria-live', 'polite');
        button.after(status);
        button.addEventListener('click', async () => {
          button.disabled = true;
          status.textContent = Drupal.t('Writing a suggestion…');
          try {
            const response = await fetch(Drupal.url(`meck-ai/alt-text/${button.dataset.mediaId}`), {
              method: 'POST',
              credentials: 'same-origin',
              headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': await csrf() },
              body: JSON.stringify({ context: button.dataset.context || '' }),
            });
            const data = await response.json();
            if (!response.ok || !data.alt) {
              status.textContent = data.error || Drupal.t('No suggestion. Try again in a moment.');
              return;
            }
            box.value = data.alt;
            box.dispatchEvent(new Event('input', { bubbles: true }));
            status.textContent = Drupal.t('Suggestion added. Check it, change it if needed, then save.');
          }
          catch (e) {
            status.textContent = Drupal.t('The AI service did not answer. Try again in a moment.');
          }
          finally {
            button.disabled = false;
          }
        });
      });
    },
  };
})();
