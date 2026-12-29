/**
 * @file
 * Duplicate, Move up, Move down and Delete buttons on the canvas (0.21.0).
 *
 * Canvas offers these only from the Layers panel or a right-click menu. Like
 * Layout Builder, this puts them on the selected section or component itself:
 * a small bar at its top right corner. Each button opens Canvas's own menu for
 * that item and picks the matching entry, so Canvas does the work (undo,
 * drafts and validation behave as usual).
 */
(() => {
  const ACTIONS = [
    { key: 'duplicate', label: 'Duplicate', icon: '<svg viewBox="0 0 16 16" aria-hidden="true"><rect x="5" y="5" width="9" height="9" rx="1.5" fill="none" stroke="currentColor" stroke-width="1.5"/><path d="M11 3.5V3a1 1 0 0 0-1-1H3a1 1 0 0 0-1 1v7a1 1 0 0 0 1 1h.5" fill="none" stroke="currentColor" stroke-width="1.5"/></svg>', path: ['Duplicate'] },
    { key: 'up', label: 'Move up', icon: '<svg viewBox="0 0 16 16" aria-hidden="true"><path d="M8 13V3M3.5 7.5 8 3l4.5 4.5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>', path: ['Move', 'Move up'] },
    { key: 'down', label: 'Move down', icon: '<svg viewBox="0 0 16 16" aria-hidden="true"><path d="M8 3v10M3.5 8.5 8 13l4.5-4.5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>', path: ['Move', 'Move down'] },
    // 0.29.0: Copy and Paste (Canvas's own, also Ctrl+C and Ctrl+V; a copy
    // can be pasted on another page in the same browser).
    { key: 'copy', label: 'Copy', icon: '<svg viewBox="0 0 16 16" aria-hidden="true"><rect x="5" y="2" width="9" height="11" rx="1.5" fill="none" stroke="currentColor" stroke-width="1.5"/><path d="M3 5v8.5A1.5 1.5 0 0 0 4.5 15H11" fill="none" stroke="currentColor" stroke-width="1.5"/></svg>', path: ['Copy'] },
    { key: 'paste', label: 'Paste after', icon: '<svg viewBox="0 0 16 16" aria-hidden="true"><rect x="3" y="3" width="10" height="11" rx="1.5" fill="none" stroke="currentColor" stroke-width="1.5"/><path d="M6 2.5h4v2H6zM8 7v5M5.5 9.5 8 12l2.5-2.5" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/></svg>', path: ['Paste'] },
    // 0.30.0: Save as pattern (Canvas's "Create pattern"; needs "administer
    // patterns": webmasters and content admins).
    { key: 'pattern', label: 'Save as pattern', icon: '<svg viewBox="0 0 16 16" aria-hidden="true"><path d="M3 2.5h7l3 3v8H3z" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/><path d="M5.5 2.5v4h5v-4M5.5 13.5v-4h5v4" fill="none" stroke="currentColor" stroke-width="1.4"/></svg>', path: ['Create pattern'] },
    { key: 'delete', label: 'Delete', icon: '<svg viewBox="0 0 16 16" aria-hidden="true"><path d="M3 4.5h10M6.5 4.5V3h3v1.5M4.5 4.5l.6 8.5h5.8l.6-8.5" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>', path: ['Delete'] },
  ];

  // 0.35.0: a drag handle first, as in Layout Builder Plus. Pressing it
  // starts Canvas's own drag of the item (the same as dragging the item in
  // the preview), so it can go into any section or column.
  const GRIP = '<svg viewBox="0 0 16 16" aria-hidden="true"><g fill="currentColor"><circle cx="5.5" cy="3.5" r="1.3"/><circle cx="10.5" cy="3.5" r="1.3"/><circle cx="5.5" cy="8" r="1.3"/><circle cx="10.5" cy="8" r="1.3"/><circle cx="5.5" cy="12.5" r="1.3"/><circle cx="10.5" cy="12.5" r="1.3"/></g></svg>';
  function startDrag(overlay, e) {
    const item = overlay.querySelector(':scope > .canvas--sortable-item');
    if (!item) {
      return;
    }
    item.dispatchEvent(new PointerEvent('pointerdown', {
      bubbles: true, cancelable: true, view: window,
      clientX: e.clientX, clientY: e.clientY, screenX: e.screenX, screenY: e.screenY,
      pointerId: e.pointerId, pointerType: e.pointerType || 'mouse', isPrimary: true, button: 0, buttons: 1,
    }));
  }

  const wait = (ms) => new Promise((r) => { setTimeout(r, ms); });
  const items = () => [...document.querySelectorAll('[role="menuitem"]')];
  const find = (text) => items().find((i) => (i.textContent || '').replace(/[⌘⌫⇧]\s*\S?$/, '').trim().startsWith(text));
  const close = () => {
    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', code: 'Escape', bubbles: true }));
  };

  // 0.33.0: Duplicate, Move up and Move down go straight to Canvas's store
  // (the same actions its menu dispatches), as opening the right-click menu
  // with made-up events did not work reliably. The rest still use the menu.
  const store = () => (window.drupalSettings && drupalSettings.canvas && drupalSettings.canvas.store) || null;
  function direct(uuid, key) {
    const s = store();
    if (!s || !uuid) {
      return false;
    }
    if (key === 'duplicate') {
      s.dispatch({ type: 'layoutModel/duplicateNode', payload: { uuid } });
      return true;
    }
    if (key === 'up' || key === 'down') {
      s.dispatch({ type: 'layoutModel/shiftNode', payload: { uuid, direction: key } });
      return true;
    }
    return false;
  }

  async function run(overlay, action) {
    if (direct(overlay.getAttribute('data-canvas-drop-item'), action.key)) {
      return;
    }
    const trigger = overlay.querySelector(':scope > .canvas--sortable-item') || overlay.querySelector('.canvas--sortable-item');
    if (!trigger) {
      return;
    }
    const box = trigger.getBoundingClientRect();
    trigger.dispatchEvent(new MouseEvent('contextmenu', {
      bubbles: true, cancelable: true, button: 2, view: window,
      clientX: box.left + 8, clientY: box.top + 8,
    }));
    await wait(150);
    let item = find(action.path[0]);
    if (item && action.path.length > 1) {
      item.focus();
      item.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowRight', code: 'ArrowRight', bubbles: true }));
      await wait(150);
      item = find(action.path[1]);
    }
    if (!item || item.getAttribute('aria-disabled') === 'true' || item.hasAttribute('data-disabled')) {
      close();
      if (window.Drupal && Drupal.announce) {
        Drupal.announce(`${action.label} is not available for this item.`);
      }
      return;
    }
    item.click();
  }

  function decorate(overlay) {
    if (overlay.querySelector(':scope > .meck-inline-actions')) {
      return;
    }
    const bar = document.createElement('div');
    bar.className = 'meck-inline-actions';
    bar.setAttribute('role', 'toolbar');
    const name = (overlay.getAttribute('aria-label') || 'this item').split(' · ')[0];
    bar.setAttribute('aria-label', `Actions for ${name}`);
    const grip = document.createElement('button');
    grip.type = 'button';
    grip.className = 'meck-inline-actions__button meck-inline-actions__button--drag';
    grip.innerHTML = GRIP;
    grip.title = `Drag to move ${name} anywhere on the page`;
    grip.setAttribute('aria-label', `Drag to move ${name}. With a keyboard, use Move up and Move down.`);
    grip.addEventListener('pointerdown', (e) => {
      e.preventDefault();
      e.stopPropagation();
      startDrag(overlay, e);
    });
    ['mousedown', 'mouseup', 'dblclick', 'click'].forEach((type) => {
      grip.addEventListener(type, (e) => { e.stopPropagation(); });
    });
    bar.appendChild(grip);
    ACTIONS.forEach((action) => {
      const button = document.createElement('button');
      button.type = 'button';
      button.className = `meck-inline-actions__button meck-inline-actions__button--${action.key}`;
      button.innerHTML = action.icon;
      button.title = `${action.label} ${name}`;
      button.setAttribute('aria-label', `${action.label} ${name}`);
      // Keep Canvas from starting a drag or reselecting.
      ['pointerdown', 'mousedown', 'mouseup', 'dblclick'].forEach((type) => {
        button.addEventListener(type, (e) => { e.stopPropagation(); });
      });
      button.addEventListener('click', (e) => {
        e.preventDefault();
        e.stopPropagation();
        run(overlay, action);
      });
      bar.appendChild(button);
    });
    overlay.appendChild(bar);
  }

  // Keep the bar inside the visible part of the preview: a wide section can
  // run under the settings panel, or above the top when scrolled.
  function place(overlay, bar) {
    const pane = overlay.closest('[class*="_editorPane_"]');
    if (!pane) {
      return;
    }
    const view = pane.getBoundingClientRect();
    const box = overlay.getBoundingClientRect();
    const right = Math.max(0, box.right - (view.right - 6));
    const top = Math.max(0, (view.top + 6) - box.top);
    const wantRight = `${Math.min(right, Math.max(0, box.width - bar.offsetWidth))}px`;
    // The bar stands above the item, so that it does not cover its words. With
    // no room above, it stands below a low item, or inside a tall one.
    const high = bar.offsetHeight;
    let at = -high;
    if (box.top - high < view.top + 6) {
      at = box.height > 3 * high ? Math.min(top, box.height - high) : box.height;
    }
    const wantTop = `${at}px`;
    if (bar.style.right !== wantRight) {
      bar.style.right = wantRight;
    }
    if (bar.style.top !== wantTop) {
      bar.style.top = wantTop;
    }
  }

  // 0.35.0: the bar also shows, lighter, on the item under the pointer
  // (Layout Builder Plus shows its tools on hover), so it takes no click to
  // reach Duplicate, Move or Delete.
  let hovered = null;
  function refresh() {
    document.querySelectorAll('.componentOverlay').forEach((overlay) => {
      const selected = overlay.getAttribute('data-canvas-selected') === 'true';
      const show = selected || overlay === hovered;
      const bar = overlay.querySelector(':scope > .meck-inline-actions');
      if (show) {
        decorate(overlay);
        const b = overlay.querySelector(':scope > .meck-inline-actions');
        b.classList.toggle('meck-inline-actions--hover', !selected);
        place(overlay, b);
      }
      else if (bar && !bar.contains(document.activeElement)) {
        bar.remove();
      }
    });
  }
  let hoverQueued = false;
  document.addEventListener('mousemove', (e) => {
    const s = store();
    if (s && s.getState().ui && s.getState().ui.dragging && s.getState().ui.dragging.isDragging) {
      return;
    }
    const el = document.elementFromPoint(e.clientX, e.clientY);
    const o = el && el.closest('.componentOverlay');
    if (o === hovered) {
      return;
    }
    hovered = o;
    if (!hoverQueued) {
      hoverQueued = true;
      requestAnimationFrame(() => { hoverQueued = false; refresh(); });
    }
  }, { passive: true });

  let queued = false;
  const start = () => {
    // Scrolling and zooming move the preview without changing the page.
    setInterval(() => {
      document.querySelectorAll('.componentOverlay > .meck-inline-actions').forEach((bar) => {
        place(bar.parentElement, bar);
      });
    }, 250);
    new MutationObserver(() => {
      if (!queued) {
        queued = true;
        requestAnimationFrame(() => { queued = false; refresh(); });
      }
    }).observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['data-canvas-selected'] });
  };
  if (document.body) {
    start();
  }
  else {
    document.addEventListener('DOMContentLoaded', start);
  }
})();
