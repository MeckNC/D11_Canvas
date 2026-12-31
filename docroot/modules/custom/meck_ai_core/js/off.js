/**
 * @file
 * While all AI is stopped, AI buttons and links stay in place, grayed out.
 *
 * They keep their place in the Tab order, so that people who use a keyboard
 * or a screen reader hear why nothing happens. The server refuses every AI
 * call as well: this only tells people before they try.
 *
 * A new AI control needs the attribute data-meck-ai, nothing else.
 */
((Drupal, drupalSettings) => {
  if (!drupalSettings.meckAiOff || window.meckAiOff) {
    return;
  }
  window.meckAiOff = true;

  // The second row is controls of other modules, which have no attribute.
  const AI = [
    '[data-meck-ai]', '.meck-ai-suggest', '.meck-ideas-open', '.meck-ai-text__button', '.meck-missing-alt__suggest',
    'button[aria-label="Open AI Panel"]', '.ai-alt-text-generation', 'a[href*="/ai_translate/translate/"]', 'a[href*="/admin/content/draft-with-ai"]',
  ].join(',');
  const WHY = Drupal.t('AI is turned off on this site.');

  const why = document.createElement('span');
  why.id = 'meck-ai-off-why';
  why.hidden = true;
  why.textContent = WHY;

  const mark = () => {
    if (!why.isConnected) {
      document.body.append(why);
    }
    document.querySelectorAll(AI).forEach((control) => {
      if (control.classList.contains('meck-ai-off') && control.getAttribute('aria-disabled') === 'true') {
        return;
      }
      control.classList.add('meck-ai-off');
      control.setAttribute('aria-disabled', 'true');
      const about = (control.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean);
      if (!about.includes(why.id)) {
        control.setAttribute('aria-describedby', [...about, why.id].join(' '));
      }
      control.title = WHY;
    });
  };

  let note = null;
  let timer = 0;
  const tell = () => {
    note = note || document.createElement('div');
    note.className = 'meck-ai-off-note';
    note.setAttribute('aria-hidden', 'true');
    note.textContent = WHY;
    document.body.append(note);
    clearTimeout(timer);
    timer = setTimeout(() => note.remove(), 4000);
    Drupal.announce(WHY);
  };

  // Before any other script: Drupal's AJAX buttons start on mousedown.
  const stop = (event) => {
    const control = event.target instanceof Element && event.target.closest(AI);
    if (!control || (event.type.startsWith('key') && event.key !== 'Enter' && event.key !== ' ')) {
      return;
    }
    event.preventDefault();
    event.stopImmediatePropagation();
    if (event.type === 'click' || event.type === 'keydown') {
      tell();
    }
    if (event.type === 'mousedown') {
      control.focus();
    }
  };
  ['pointerdown', 'mousedown', 'click', 'auxclick', 'keydown', 'keypress', 'keyup'].forEach((type) => window.addEventListener(type, stop, true));

  // Canvas and the text editor draw their buttons later, and draw them again.
  let waiting = false;
  const soon = () => {
    if (!waiting) {
      waiting = true;
      requestAnimationFrame(() => { waiting = false; mark(); });
    }
  };
  const start = () => {
    mark();
    new MutationObserver(soon).observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['class', 'aria-disabled'] });
  };
  document.body ? start() : document.addEventListener('DOMContentLoaded', start);
})(Drupal, drupalSettings);
