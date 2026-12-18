/**
 * @file
 * Filters the Font Awesome icon picker in Canvas's settings panel as an
 * editor types in "Search icons". Canvas draws its forms with React, so this
 * listens on the document rather than attaching to the form's elements.
 */
((document) => {
  if (document.meckCanvasIconSearch) {
    return;
  }
  document.meckCanvasIconSearch = true;
  document.addEventListener('input', (event) => {
    const box = event.target;
    if (!box.matches || !box.matches('[data-meck-canvas-icon-search]')) {
      return;
    }
    const words = box.value.toLowerCase().trim().split(/\s+/).filter(Boolean);
    const scope = box.parentElement;
    scope.querySelectorAll('input.meck-canvas-icon').forEach((radio) => {
      const item = radio.parentElement;
      const label = item.querySelector('label');
      const text = `${radio.value} ${label ? label.textContent : ''}`.toLowerCase();
      const show = radio.checked || words.every((word) => text.includes(word));
      item.classList.toggle('meck-canvas-icon--hidden', !show);
    });
  });
})(document);
