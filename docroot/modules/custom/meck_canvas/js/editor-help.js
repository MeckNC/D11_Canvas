/**
 * @file
 * Canvas: current names in Layers, and shorter ways for the keyboard.
 *
 * - Layers names each item after its own text (ItemLabels.php does so when the
 *   page is saved). Here the names follow while someone is editing.
 * - Skip links go to the top bar and the page settings, past the library and
 *   its long list.
 * - Fields in a closed group are out of the Tab order until it is opened.
 */
(() => {
  if (window.meckEditorHelp) {
    return;
  }
  window.meckEditorHelp = true;

  const SEPARATOR = ' · ';
  const MAX = 40;
  // The same settings as ItemLabels::KEYS.
  const KEYS = ['label', 'title', 'heading', 'button_1_label', 'primary_text', 'button_text', 'story_title', 'text', 'body', 'form_id', 'part'];
  const t = (s) => (window.Drupal && Drupal.t ? Drupal.t(s) : s);
  const state = () => {
    const store = window.drupalSettings && drupalSettings.canvas && drupalSettings.canvas.store;
    return store ? store.getState() : null;
  };

  // -------------------------------------------------------------------
  // Names in Layers.
  // -------------------------------------------------------------------
  const plain = (value) => {
    let v = value;
    while (v && typeof v === 'object' && 'value' in v) {
      v = v.value;
    }
    if (typeof v !== 'string' && typeof v !== 'number') {
      return '';
    }
    const html = String(v).replace(/</g, ' <');
    return (new DOMParser().parseFromString(html, 'text/html').body.textContent || '').replace(/\s+/g, ' ').trim();
  };
  const short = (text) => {
    if (text.length <= MAX) {
      return text;
    }
    const cut = text.slice(0, MAX - 1);
    const space = cut.lastIndexOf(' ');
    return `${(space > 0 ? cut.slice(0, space) : cut).trim()}…`;
  };
  let seen = null;
  const names = new Map();
  function readNames(model) {
    if (model === seen) {
      return;
    }
    seen = model;
    names.clear();
    Object.entries(model || {}).forEach(([uuid, item]) => {
      const values = (item && item.resolved) || {};
      const key = KEYS.find((k) => plain(values[k]) !== '');
      names.set(uuid, key ? short(plain(values[key])) : '');
    });
  }
  const textNode = (row) => {
    const walker = document.createTreeWalker(row, NodeFilter.SHOW_TEXT);
    for (let n = walker.nextNode(); n; n = walker.nextNode()) {
      if (n.nodeValue.trim()) {
        return n;
      }
    }
    return null;
  };
  function layers() {
    const rows = document.querySelectorAll('[role="treeitem"][data-canvas-type="component"][data-canvas-uuid]');
    const s = rows.length ? state() : null;
    if (!s || !s.layoutModel) {
      return;
    }
    readNames((s.layoutModel.present || s.layoutModel).model);
    rows.forEach((row) => {
      const uuid = row.getAttribute('data-canvas-uuid');
      const title = document.getElementById(`layer-${uuid}-name`);
      const node = title && names.has(uuid) ? textNode(title) : null;
      if (!node) {
        return;
      }
      const at = node.nodeValue.indexOf(SEPARATOR);
      const type = at > 0 ? node.nodeValue.slice(0, at) : node.nodeValue;
      const text = names.get(uuid);
      const want = text ? `${type}${SEPARATOR}${text}` : type;
      // The text of the node only: Canvas keeps the node itself.
      if (node.nodeValue !== want) {
        node.nodeValue = want;
      }
    });
  }

  // -------------------------------------------------------------------
  // Skip links.
  // -------------------------------------------------------------------
  const TARGETS = [
    [t('Skip to the top bar'), () => document.querySelector('.meck-draft-btn--close:not([hidden])') || document.querySelector('[data-testid="canvas-topbar"] a, [data-testid="canvas-topbar"] button:not(:disabled)')],
    [t('Skip to Review'), () => document.querySelector('[data-testid="canvas-publish-review"]:not(:disabled)')],
    [t('Skip to the settings'), () => document.querySelector('[class*="_contextualPanel_"] [role="tab"][data-state="active"]')],
  ];
  function skipLinks() {
    if (document.querySelector('.meck-skip')) {
      return;
    }
    const nav = document.createElement('nav');
    nav.className = 'meck-skip';
    nav.setAttribute('aria-label', t('Skip links'));
    TARGETS.forEach(([label, find]) => {
      const button = document.createElement('button');
      button.type = 'button';
      button.className = 'meck-skip__link';
      button.textContent = label;
      button.addEventListener('click', () => {
        const target = find();
        if (target) {
          target.focus();
        }
      });
      nav.append(button);
    });
    document.body.prepend(nav);
  }
  function skipState() {
    document.querySelectorAll('.meck-skip__link').forEach((button, i) => {
      const missing = !TARGETS[i][1]();
      if (button.hidden !== missing && button !== document.activeElement) {
        button.hidden = missing;
      }
    });
  }

  // -------------------------------------------------------------------
  // Closed groups of fields.
  // -------------------------------------------------------------------
  function closedGroups() {
    document.querySelectorAll('[class*="_contextualPanel_"] [data-state="closed"], [class*="_contextualPanel_"] [data-meck-inert]').forEach((group) => {
      if (group.matches('button, [role="tab"], [role="tabpanel"], [role="combobox"]')) {
        return;
      }
      // Only what is folded away: its fields are there but cannot be seen.
      const closed = group.getAttribute('data-state') === 'closed' && group.getBoundingClientRect().height < 2;
      if (closed !== group.hasAttribute('data-meck-inert')) {
        group.toggleAttribute('data-meck-inert', closed);
        group.inert = closed;
      }
    });
  }

  const start = () => {
    skipLinks();
    setInterval(() => {
      [layers, skipState, closedGroups].forEach((fn) => {
        try {
          fn();
        }
        catch (e) {
          // A help, never in the way of the editor.
        }
      });
    }, 400);
  };
  document.body ? start() : document.addEventListener('DOMContentLoaded', start);
})();
