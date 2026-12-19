/**
 * @file
 * Asset Injector applies Ace Editor to simplify work.
 */

(function ($, Drupal, drupalSettings, once) {
  Drupal.behaviors.assetInjector = {
    attach() {
      /* global ace */
      if (typeof ace === 'undefined' || typeof ace.edit !== 'function') {
        return;
      }
      $('body').addClass('ace-editor-added');
      $(once('ace-editor-added', '.ace-editor')).each(function () {
        const textarea = $(this).parent().siblings().find('textarea');
        const mode = $(textarea).attr('data-ace-mode');

        if (mode) {
          $(textarea).addClass('ace-editor-text-area');

          const settings = drupalSettings.assetInjector?.ace || {};
          if (settings.basePath) {
            // A local copy loads its modes and worker from its own directory.
            // Ace can't find that directory itself when JS is aggregated.
            const basePath = `${drupalSettings.path.baseUrl}${settings.basePath}`;
            ['basePath', 'modePath', 'themePath', 'workerPath'].forEach((key) =>
              ace.config.set(key, basePath),
            );
            // Load the worker from its file, not a blob: URL, which a
            // content security policy would also have to allow.
            ace.config.set('loadWorkerFromBlob', false);
          }

          // From the CDN, the modes are loaded by the library with
          // Sub-resource Integrity, and the worker is off.
          const editor = ace.edit(this, {
            useWorker: Boolean(settings.useWorker),
          });
          editor.getSession().setMode(`ace/mode/${mode}`);
          editor.getSession().setTabSize(2);
          editor.getSession().setUseSoftTabs();

          editor.getSession().on('change', function () {
            textarea[0].value = editor.getSession().getValue();
          });

          editor.setValue(textarea[0].value);

          // When the form fails to validate because the text area is required,
          // shift the focus to the editor.
          textarea.on('focus', function () {
            editor.focus();
          });
        }
      });
    },
  };
})(jQuery, Drupal, drupalSettings, once);
