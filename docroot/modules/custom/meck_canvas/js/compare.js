/**
 * @file
 * Compare versions (0.33.0): the two previews show the page as visitors see
 * it, without the admin toolbar and menus over it.
 */
(() => {
  const HIDE = '.admin-toolbar-control-bar, aside.top-bar, .top-bar, #toolbar-administration, #toolbar-bar, .toolbar-tray, .gin-secondary-toolbar, aside.admin-toolbar, nav.navigation, .admin-toolbar, [data-drupal-messages], .contextual, .meck-admin-nav { display: none !important; } html, body { margin: 0 !important; padding: 0 !important; } body { --drupal-displace-offset-top: 0px !important; --drupal-displace-offset-left: 0px !important; }';
  const clean = (frame) => {
    try {
      const doc = frame.contentDocument;
      if (!doc || doc.getElementById('meck-compare-clean')) {
        return;
      }
      const style = doc.createElement('style');
      style.id = 'meck-compare-clean';
      style.textContent = HIDE;
      doc.head.appendChild(style);
      ['toolbar-fixed', 'toolbar-horizontal', 'toolbar-tray-open', 'gin--horizontal-toolbar'].forEach((c) => doc.body.classList.remove(c));
    }
    catch (e) {
      // Another site's page: leave it.
    }
  };
  const start = () => {
    document.querySelectorAll('.meck-compare__side iframe').forEach((frame) => {
      frame.addEventListener('load', () => clean(frame));
      if (frame.contentDocument && frame.contentDocument.readyState === 'complete') {
        clean(frame);
      }
    });
  };
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start);
  }
  else {
    start();
  }
})();
