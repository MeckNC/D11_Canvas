/**
 * @file
 * Collapses Layout Builder sections with no rendered content.
 */
((Drupal) => {
  const sectionSelector = '.meck-section';
  const editorSelector = '#layout-builder, .layout-builder, .layout-builder-form';
  const titleBlock = [
    '.block-meck-layouts-page-title',
    '.block-datum-block-page-title',
    '.block-page-title-block',
    '.block-core-page-title-block',
    '.block-system-page-title-block',
  ].join(', ');

  function hasContent(container) {
    return Array.from(container.childNodes).some((child) => {
      if (child.nodeType === Node.TEXT_NODE) {
        return child.textContent.trim() !== '';
      }
      if (child.nodeType !== Node.ELEMENT_NODE) {
        return false;
      }
      // An empty place in the Canvas editor: the section has to show, so that
      // content can be dropped there. Visitors never get this element.
      if (child.matches('.canvas--slot-empty-placeholder')) {
        return true;
      }
      if (child.matches(titleBlock)) {
        return hasContent(child);
      }
      // Look through structural wrappers while keeping blocks and other
      // rendered elements, including media without text.
      return !child.matches('div:not(.block), section.meck-section') || hasContent(child);
    });
  }

  Drupal.behaviors.meckEmptySections = {
    attach(context) {
      const sections = new Set(context.querySelectorAll(sectionSelector));
      // Ajax and BigPipe can add content inside an existing section.
      if (context.nodeType === Node.ELEMENT_NODE) {
        for (let section = context.closest(sectionSelector); section; section = section.parentElement?.closest(sectionSelector)) {
          sections.add(section);
        }
      }
      sections.forEach((section) => {
        if (section.closest(editorSelector)) {
          section.classList.remove('meck-section--empty');
          return;
        }
        section.classList.toggle('meck-section--empty', !hasContent(section));
      });
    },
  };
})(Drupal);
