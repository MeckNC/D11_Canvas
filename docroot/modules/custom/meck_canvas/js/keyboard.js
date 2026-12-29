/**
 * @file
 * Lets the space bar work on buttons and checkboxes in Canvas (WCAG 2.1.1).
 *
 * Canvas takes the space bar for moving the page around ("space" in its
 * EditorFrame.tsx) and cancels what the key does anywhere else. Someone who
 * works with the keyboard could then not select a change to publish. Here only
 * that cancelling is ignored, and only on a control that was reached with
 * the keyboard. Everything else about the key stays as it is.
 */
(() => {
  if (window.meckKeyboard) {
    return;
  }
  window.meckKeyboard = true;

  const CONTROL = 'button, summary, input[type="checkbox"], input[type="radio"], input[type="button"], input[type="submit"]';
  // After a click the space bar still moves the page, and does not press the
  // button that was clicked once more.
  let pointer = false;
  window.addEventListener('pointerdown', () => {
    pointer = true;
  }, true);
  window.addEventListener('keydown', (event) => {
    if (event.key === 'Tab' || event.key.startsWith('Arrow')) {
      pointer = false;
    }
  }, true);

  const applies = (event) => (event.key === ' ' || event.code === 'Space')
    && event.target instanceof Element && event.target.matches(CONTROL) && !pointer;
  const ignore = (event) => {
    if (applies(event)) {
      event.preventDefault = () => {};
    }
  };
  const restore = (event) => {
    if (Object.hasOwn(event, 'preventDefault')) {
      delete event.preventDefault;
    }
  };
  // Canvas listens on the document: on the way in when the key goes down, and
  // on the way out when it comes up.
  const root = document.documentElement;
  window.addEventListener('keydown', ignore, true);
  root.addEventListener('keydown', restore, true);
  root.addEventListener('keyup', ignore);
  window.addEventListener('keyup', restore);
})();
