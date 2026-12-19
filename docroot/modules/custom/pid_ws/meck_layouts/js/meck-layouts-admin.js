/**
 * @file
 * Keeps wide admin tables within a keyboard-scrollable wrapper.
 */
((Drupal, once) => {
  const tableSelector = ':is(.region-content, #block-gin-content) table:not(.sticky-header, .ck-content table, table table)';

  const observers = new WeakMap();

  function adminTables(context) {
    const tables = [...context.querySelectorAll(tableSelector)];
    if (context.matches?.(tableSelector)) {
      tables.unshift(context);
    }
    return tables;
  }

  Drupal.behaviors.meckAdminTables = {
    attach(context) {
      once('meck-admin-table', adminTables(context)).forEach((table) => {
        if (table.closest('#layout-builder, .meck-layout-builder-canvas')) {
          return;
        }

        const wrapper = document.createElement('div');
        wrapper.className = 'meck-admin-table-scroll';
        table.before(wrapper);
        wrapper.append(table);

        const resize = new ResizeObserver(() => {
          const scrollable = wrapper.scrollWidth > wrapper.clientWidth;
          if (scrollable) {
            wrapper.tabIndex = 0;
            wrapper.setAttribute('role', 'region');
            wrapper.setAttribute('aria-label', table.caption?.textContent.trim() || Drupal.t('Scrollable table'));
          }
          else {
            wrapper.removeAttribute('tabindex');
            wrapper.removeAttribute('role');
            wrapper.removeAttribute('aria-label');
          }
        });
        resize.observe(wrapper);
        resize.observe(table);
        observers.set(table, resize);
      });
    },

    detach(context, settings, trigger) {
      if (trigger === 'unload') {
        adminTables(context).forEach((table) => {
          observers.get(table)?.disconnect();
          observers.delete(table);
        });
      }
    },
  };

  /**
   * The Gin top bar grows to two rows when its tools wrap (for example the
   * moderation state on edit forms), but the page and sidebar are placed
   * for one row (54px), so the title, first fields and sidebar sat under
   * it (Dec. 19, 2026). Measure the bar, offset the page by its real height
   * (CSS in meck-layouts-admin.css), and tell Drupal.displace, so
   * CKEditor's sticky toolbar and scrolling to a field stop below it too.
   */
  Drupal.behaviors.meckTopBarHeight = {
    attach(context) {
      once('meck-top-bar-height', '.gin--navigation-top-bar', context).forEach((bar) => {
        const root = document.documentElement;
        let last = -1;
        const update = () => {
          const fixed = getComputedStyle(bar).position === 'fixed';
          const height = fixed ? Math.ceil(bar.getBoundingClientRect().height) : 0;
          if (height === last) {
            return;
          }
          last = height;
          root.style.setProperty('--meck-top-bar-height', `${height}px`);
          root.classList.toggle('meck-top-bar-sized', fixed && height > 0);
          if (fixed) {
            bar.setAttribute('data-offset-top', '');
          }
          else {
            bar.removeAttribute('data-offset-top');
          }
          if (Drupal.displace) {
            Drupal.displace(true);
          }
        };
        new ResizeObserver(update).observe(bar);
        window.addEventListener('resize', update, { passive: true });
        update();
      });
    },
  };
})(Drupal, once);
