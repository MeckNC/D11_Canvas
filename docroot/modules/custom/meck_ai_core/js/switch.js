/**
 * @file
 * The switch is a link to the question, so Space has to open it too.
 */
document.addEventListener('keydown', (event) => {
  const control = event.key === ' ' && event.target.closest('.meck-ai-switch');
  if (control) {
    event.preventDefault();
    control.click();
  }
});
