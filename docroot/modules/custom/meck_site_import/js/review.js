/**
 * @file
 * The review screen: shows both pages at the same width, and finds a component
 * in both.
 */
((Drupal, once) => {
  const WIDTH = { desktop: 1280, phone: 390 };
  const HIDE = '.meck-title-hidden-preview, ed11y-element-panel, ed11y-element-result, ed11y-element-tip, ed11y-element-alt, ed11y-element-heading-label, .ed11y-element, #toolbar-administration, .gin-secondary-toolbar, .gin--navigation, .admin-toolbar, .top-bar, [data-offset-top], .meck-moderation-bar, .moderation-sidebar-info, #meck-moderation-bar, nav.tabs, .region-highlighted .contextual, form.content-moderation-entity-moderation-form, [id^="admin-toolbar"], .admin-toolbar-control-bar, .moderation-sidebar-container, dialog { display: none !important; } html, body, .dialog-off-canvas-main-canvas { padding: 0 !important; margin: 0 !important; } :root { --drupal-displace-offset-top: 0px !important; --drupal-displace-offset-left: 0px !important; --admin-toolbar-sidebar-width: 0px !important; }';
  const plain = (s) => s.toLowerCase().replace(/[^\p{L}\p{N}]+/gu, '');

  function page(frame) {
    try {
      return frame.contentDocument;
    } catch {
      return null;
    }
  }

  // The smallest part of a page with these words.
  function find(doc, words) {
    const want = plain(words);
    if (!want) {
      return null;
    }
    const root = doc.querySelector('main') || doc.body;
    let best = null;
    root.querySelectorAll('h1,h2,h3,h4,h5,h6,p,li,a,button,td,th,div,section,img').forEach((el) => {
      const text = plain(el.tagName === 'IMG' ? el.alt : el.textContent);
      if (text.includes(want) && (!best || text.length < best.size || (text.length === best.size && best.el.contains(el)))) {
        best = { el, size: text.length };
      }
    });
    return best ? best.el : null;
  }

  Drupal.behaviors.meckSiteImportReview = {
    attach(context) {
      once('msi', '[data-msi-view]', context).forEach((view) => {
        const frames = [...view.querySelectorAll('[data-msi-frame]')];
        // A phone shows both pages as a phone does, or they are too small.
        let size = window.innerWidth < 992 ? 'phone' : 'desktop';
        let whole = false;
        const fit = () => {
          frames.forEach((frame) => {
            const box = frame.parentElement;
            const scale = Math.min(1, box.clientWidth / WIDTH[size]);
            frame.style.width = `${WIDTH[size]}px`;
            if (whole) {
              // Measured small first, or a page never gets shorter again.
              frame.style.height = '800px';
              const doc = page(frame);
              if (doc?.documentElement) {
                doc.documentElement.style.overflow = 'hidden';
              }
              const length = doc?.body ? Math.max(doc.body.scrollHeight, doc.documentElement.scrollHeight, 800) : 800;
              frame.style.height = `${length}px`;
              box.style.height = `${Math.ceil(length * scale)}px`;
            }
            else {
              box.style.height = '';
              page(frame)?.documentElement?.style.removeProperty('overflow');
              frame.style.height = `${box.clientHeight / scale}px`;
            }
            frame.style.transform = `scale(${scale})`;
          });
        };
        fit();
        // The window, a side menu or the page's own layout can change the room.
        const watch = new ResizeObserver(fit);
        frames.forEach((frame) => watch.observe(frame.parentElement));
        view.querySelectorAll('[data-msi-size]').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.msiSize === size)));
        view.querySelectorAll('[data-msi-size]').forEach((button) => {
          button.addEventListener('click', () => {
            size = button.dataset.msiSize;
            view.querySelectorAll('[data-msi-size]').forEach((b) => b.setAttribute('aria-pressed', String(b === button)));
            fit();
          });
        });
        view.querySelector('[data-msi-whole]')?.addEventListener('click', (e) => {
          whole = !whole;
          e.currentTarget.setAttribute('aria-pressed', String(whole));
          fit();
        });
        // "#picture-2" shows only the two pages, from the second screen down, for
        // taking pictures of them.
        const picture = () => {
          const m = /^#picture-(\d+)$/.exec(window.location.hash);
          view.classList.toggle('msi-picture', !!m);
          if (m) {
            whole = true;
            size = 'desktop';
            // Nothing else on the screen, for any tool that reads it too.
            if (view.parentElement !== document.body) {
              // Moving it loads the pages again, so only once.
              document.body.append(view);
              // The rest of the page goes first; the two pages follow.
              frames.forEach((frame) => {
                const { src } = frame;
                frame.removeAttribute('src');
                setTimeout(() => {
                  frame.src = src;
                }, 3000);
              });
            }
            view.setAttribute('aria-hidden', 'true');
            [...document.body.children].forEach((el) => {
              if (el !== view) {
                el.hidden = true;
                el.style.display = 'none';
              }
            });
            fit();
            view.querySelector('.msi-frames').style.transform = `translateY(${(1 - m[1]) * window.innerHeight}px)`;
            view.dataset.msiScreens = Math.ceil(view.querySelector('.msi-frames').offsetHeight / window.innerHeight);
          }
        };
        window.addEventListener('hashchange', picture);
        document.addEventListener('keydown', (e) => {
          const m = /^#picture-(\d+)$/.exec(window.location.hash);
          if (m && e.key === 'ArrowRight') {
            window.location.hash = `picture-${Number(m[1]) + 1}`;
          }
        });
        picture();
        const ready = (frame) => {
          const doc = page(frame);
          if (frame.dataset.msiFrame === 'new' && doc?.head && !doc.getElementById('msi-hide')) {
            const style = doc.createElement('style');
            style.id = 'msi-hide';
            style.textContent = HIDE;
            doc.head.append(style);
          }
        };
        frames.forEach((frame) => {
          frame.addEventListener('load', () => {
            ready(frame);
            fit();
            // Pictures that come in late make a page longer.
            page(frame)?.querySelectorAll('img').forEach((img) => {
              img.loading = 'eager';
              img.addEventListener('load', () => whole && fit());
            });
          });
          ready(frame);
        });
        const buttons = [...document.querySelectorAll('[data-msi-find]')];
        buttons.forEach((button) => {
          button.disabled = !button.dataset.msiFind;
          button.addEventListener('click', () => {
            buttons.forEach((b) => b.removeAttribute('aria-current'));
            button.setAttribute('aria-current', 'true');
            frames.forEach((frame) => {
              const doc = page(frame);
              doc?.querySelectorAll('[data-msi-found]').forEach((el) => {
                el.style.outline = '';
                delete el.dataset.msiFound;
              });
              const el = doc && find(doc, button.dataset.msiFind);
              if (el) {
                el.dataset.msiFound = '';
                el.style.outline = '4px solid #d54309';
                doc.defaultView.scrollTo(0, el.getBoundingClientRect().top + doc.defaultView.scrollY - 120);
              }
            });
            view.scrollIntoView({ block: 'start' });
          });
        });
      });
    },
  };
})(Drupal, once);
