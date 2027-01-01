/**
 * @file
 * Canvas, closer to Layout Builder Plus (meck_canvas 0.29.0).
 *
 * Mike, Dec. 20, 2026. Built on what Canvas offers extensions: its store
 * (drupalSettings.canvas.store) and its selection helpers
 * (drupalSettings.canvas.componentSelectionUtils). Changes go through
 * Canvas's own layout actions, so Undo, auto-save, the preview and Publish
 * work as usual.
 *
 * - "+ Add" under the item you point at, and "Add content here" in empty
 *   columns, open a picker: Most used first, then the library's folders,
 *   each with a "use this when" line; sections first between sections, and
 *   no sections inside a column. Section patterns are in it too.
 * - A "where am I" trail above the settings: Section › Column 2 › Card.
 *   Click a step to select it; Esc selects the item around the selection.
 * - "Layout" on a selected section (navy bar) switches it between Full
 *   width and one to four columns and keeps its content and settings.
 * - Double-click text in the preview: its component is selected and the
 *   field holding that text gets the cursor.
 * - "More settings": spacing, colors and other layout settings fold away
 *   in the panel until asked for.
 * - The library shows each component's "use this when" line.
 */
(() => {
  if (window.meckEditorPlus) {
    return;
  }
  window.meckEditorPlus = true;

  const t = (s, a) => (window.Drupal && Drupal.t ? Drupal.t(s, a) : s);
  const canvas = () => (window.drupalSettings && drupalSettings.canvas) || {};
  const store = () => canvas().store;
  const state = () => (store() ? store().getState() : null);
  const list = (v) => (Array.isArray(v) ? v : []);
  // Canvas keeps the layout in redux-undo history: state.layoutModel.present
  // (its own selectLayout/selectModel). 0.33.0: earlier versions read
  // layoutModel.layout, which is always missing, so "+ Add", the trail, Esc,
  // the Layout switch and locks found nothing.
  const lm = () => {
    const s = state() && state().layoutModel;
    return (s && (s.present || s)) || {};
  };
  const layout = () => list(lm().layout);
  const model = () => lm().model || {};

  // Layout helpers, as Canvas's layoutUtils.
  const childrenOf = (node) => (!node ? [] : list(node.nodeType === 'component' ? node.slots : node.components));
  const idOf = (node) => (!node ? null : node.nodeType === 'component' ? node.uuid : node.id);
  function findPath(nodes, id, path = []) {
    nodes = list(nodes);
    for (let i = 0; i < nodes.length; i++) {
      if (idOf(nodes[i]) === id) {
        return path.concat(i);
      }
      const found = findPath(childrenOf(nodes[i]), id, path.concat(i));
      if (found) {
        return found;
      }
    }
    return null;
  }
  function nodeAt(path) {
    let nodes = layout();
    let node = null;
    for (const i of path) {
      node = nodes[i];
      if (!node) {
        return null;
      }
      nodes = childrenOf(node);
    }
    return node;
  }
  const typeId = (node) => String(node.type || '').split('@')[0];
  const selected = () => {
    const items = list(state() && state().ui && state().ui.selection && state().ui.selection.items);
    const id = items[items.length - 1];
    return id && !String(id).includes('/') ? id : null;
  };
  function select(uuid) {
    const utils = canvas().componentSelectionUtils;
    if (utils && utils.setSelectedComponent) {
      utils.setSelectedComponent(uuid, layout());
    }
  }
  const overlayFor = (uuid) => document.querySelector(`.componentOverlay[data-canvas-drop-item="${CSS.escape(uuid)}"]`);
  // 0.33.2: an item with no preview (an empty Shared content block) has no
  // overlay label; use the component's library name, not its machine name.
  const libraryName = (id) => {
    const q = state() && state().componentAndLayoutApi && state().componentAndLayoutApi.queries;
    const hit = q && Object.values(q).find((x) => x && x.endpointName === 'getComponents' && x.data);
    const c = hit && hit.data && hit.data[String(id).split('@')[0]];
    return c && (c.name || c.label) ? String(c.name || c.label) : '';
  };
  const nameOf = (uuid, fallback = t('Item')) => {
    const o = overlayFor(uuid);
    const label = o && o.getAttribute('aria-label');
    if (label) {
      return label.split(' · ')[0];
    }
    return libraryName(fallback) || String(fallback).split(' · ')[0];
  };
  const slotLabel = (slot) => {
    const n = { one: 1, two: 2, three: 3, four: 4 }[String(slot.name || '').replace(/^column_/, '')];
    return n ? t('Column @n', { '@n': n }) : String(slot.name || t('Area')).replace(/_/g, ' ');
  };
  const uuid4 = () => (crypto.randomUUID ? crypto.randomUUID() : 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
    const r = Math.random() * 16 | 0;
    return (c === 'x' ? r : (r & 0x3 | 0x8)).toString(16);
  }));

  // A short message at the bottom of the screen, read out (no alerts).
  function toast(text) {
    const el = document.createElement('div');
    el.className = 'meck-toast';
    el.setAttribute('role', 'status');
    el.textContent = text;
    document.body.appendChild(el);
    setTimeout(() => el.remove(), 6000);
  }

  // Data: component definitions, patterns and the picker's list.
  const cache = {};
  async function getJson(key, url) {
    if (!cache[key]) {
      cache[key] = fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
        .then((r) => (r.ok ? r.json() : null)).catch(() => null);
    }
    return cache[key];
  }
  async function components() {
    const q = state() && state().componentAndLayoutApi && state().componentAndLayoutApi.queries;
    const hit = q && Object.values(q).find((x) => x && x.endpointName === 'getComponents' && x.data);
    return (hit && hit.data) || (await getJson('components', '/canvas/api/v0/config/component')) || {};
  }

  // Builds a new component node and its model, as Canvas's library does.
  function build(component, uuid) {
    const slots = Object.keys((component.metadata && component.metadata.slots) || {}).map((name) => ({
      id: `${uuid}/${name}`, name, nodeType: 'slot', components: [],
    }));
    let data = { resolved: {} };
    if (component.propSources) {
      data = { resolved: {}, source: {} };
      Object.entries(component.propSources).forEach(([name, prop]) => {
        data.resolved[name] = (prop.default_values && prop.default_values.resolved) || [];
        data.source[name] = {
          expression: prop.expression,
          sourceType: prop.sourceType,
          value: (prop.default_values && prop.default_values.source) || [],
          sourceTypeSettings: prop.sourceTypeSettings || undefined,
        };
      });
    }
    return { node: { slots, nodeType: 'component', type: `${component.id}@${component.version}`, uuid }, data };
  }

  function insert(to, layoutModel, uuid) {
    store().dispatch({ type: 'layoutModel/insertNodes', payload: { to, layoutModel, useUUID: uuid } });
    setTimeout(() => select(uuid), 50);
    // 0.42.0: an item inside another can be selected only once the preview has
    // it; until then Canvas falls back to the item around it. Select the new
    // one then, unless the editor has picked something else.
    const path = findPath(layout(), uuid);
    const around = path && path.length > 2 ? idOf(nodeAt(path.slice(0, -2))) : null;
    let tries = 0;
    const again = setInterval(() => {
      const now = selected();
      tries += 1;
      if (tries > 40 || (now && now !== uuid && now !== around)) {
        clearInterval(again);
      }
      else if (overlayFor(uuid)) {
        clearInterval(again);
        if (now !== uuid) {
          select(uuid);
        }
      }
    }, 150);
  }

  async function addComponent(id, to) {
    const list = await components();
    const component = list[id];
    if (!component) {
      toast(t('That component could not be loaded. Reload the editor and try again.'));
      return;
    }
    const uuid = uuid4();
    const { node, data } = build(component, uuid);
    insert(to, { layout: [node], model: { [uuid]: data } }, uuid);
  }

  async function addPattern(pattern, to) {
    if (!pattern || !pattern.layoutModel) {
      return;
    }
    insert(to, pattern.layoutModel, uuid4());
  }

  // ---------------------------------------------------------------------
  // The picker.
  // ---------------------------------------------------------------------
  let picker = null;
  function closePicker() {
    if (picker) {
      picker.remove();
      picker = null;
    }
  }

  async function openPicker(target) {
    closePicker();
    const [data, patternsRaw] = await Promise.all([
      getJson('picker', '/meck-canvas/picker'),
      getJson('patterns', '/canvas/api/v0/config/pattern'),
    ]);
    if (!data) {
      toast(t('The list could not be loaded. Try again.'));
      return;
    }
    const inColumn = target.inSlot;
    const sections = new Set(data.sections || []);
    const byId = {};
    data.folders.forEach((f) => f.items.forEach((i) => { byId[i.id] = i; }));
    const patterns = patternsRaw ? Object.values(patternsRaw) : [];

    picker = document.createElement('div');
    picker.className = 'meck-picker';
    picker.setAttribute('role', 'dialog');
    picker.setAttribute('aria-modal', 'true');
    picker.setAttribute('aria-labelledby', 'meck-picker-title');
    const box = document.createElement('div');
    box.className = 'meck-picker__box';
    const head = document.createElement('div');
    head.className = 'meck-picker__head';
    const title = document.createElement('h2');
    title.id = 'meck-picker-title';
    title.textContent = target.label;
    const x = document.createElement('button');
    x.type = 'button';
    x.className = 'meck-picker__close';
    x.setAttribute('aria-label', t('Close'));
    x.textContent = '×';
    x.addEventListener('click', closePicker);
    head.append(title, x);
    const search = document.createElement('input');
    search.type = 'search';
    search.className = 'meck-picker__search';
    search.placeholder = t('Search, for example "photo" or "button"');
    search.setAttribute('aria-label', t('Search components'));
    const list = document.createElement('div');
    list.className = 'meck-picker__list';
    box.append(head, search, list);
    picker.appendChild(box);

    const choose = async (item) => {
      closePicker();
      if (item.pattern) {
        await addPattern(item.pattern, target.to);
      }
      else {
        await addComponent(item.id, target.to);
      }
    };
    const group = (name, items) => {
      if (!items.length) {
        return;
      }
      const g = document.createElement('section');
      g.className = 'meck-picker__group';
      const h = document.createElement('h3');
      h.textContent = name;
      g.appendChild(h);
      const ul = document.createElement('ul');
      items.forEach((item) => {
        const li = document.createElement('li');
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'meck-picker__item';
        b.dataset.search = `${item.name} ${item.description || ''} ${name}`.toLowerCase();
        // 0.35.0: an icon per component, like LB+'s block tiles.
        if (window.meckIcon) {
          const ic = document.createElement('span');
          ic.className = 'meck-picker__icon';
          ic.innerHTML = window.meckIcon(item.pattern ? 'pattern' : item.icon);
          b.appendChild(ic);
          b.classList.add('meck-picker__item--icon');
        }
        const n = document.createElement('span');
        n.className = 'meck-picker__name';
        n.textContent = item.name;
        b.appendChild(n);
        if (item.description) {
          const d = document.createElement('span');
          d.className = 'meck-picker__desc';
          d.textContent = item.description;
          b.appendChild(d);
        }
        b.addEventListener('click', () => choose(item));
        li.appendChild(b);
        ul.appendChild(li);
      });
      g.appendChild(ul);
      list.appendChild(g);
    };
    const allowed = (item) => !(inColumn && sections.has(item.id));
    // 0.42.0: inside Tabs, a Tab comes first; inside an Accordion, a panel.
    const host = inColumn && target.to.length > 2 ? nodeAt(target.to.slice(0, -2)) : null;
    const fits = host && byId[(data.inside || {})[typeId(host)]];
    if (fits) {
      group(t('Goes here'), [fits]);
    }
    group(t('Most used'), (data.mostUsed || []).map((id) => byId[id]).filter((i) => i && allowed(i)));
    const ordered = data.folders.slice();
    if (!inColumn) {
      ordered.sort((a, b) => (b.name === 'Sections') - (a.name === 'Sections'));
    }
    if (!inColumn && patterns.length) {
      group(t('Section patterns'), patterns.map((p) => ({ name: p.name || p.label || t('Pattern'), description: t('A ready-made section you can change.'), pattern: p })));
    }
    ordered.forEach((f) => group(f.name, f.items.filter(allowed)));
    if (inColumn && patterns.length) {
      group(t('Section patterns'), patterns.map((p) => ({ name: p.name || p.label || t('Pattern'), description: t('A ready-made section you can change.'), pattern: p })));
    }

    search.addEventListener('input', () => {
      const q = search.value.trim().toLowerCase();
      list.querySelectorAll('.meck-picker__group').forEach((g) => {
        let any = false;
        g.querySelectorAll('li').forEach((li) => {
          const hit = !q || li.firstChild.dataset.search.includes(q);
          li.hidden = !hit;
          any = any || hit;
        });
        g.hidden = !any;
      });
    });
    picker.addEventListener('click', (e) => {
      if (e.target === picker) {
        closePicker();
      }
    });
    picker.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') {
        e.stopPropagation();
        closePicker();
      }
      if (e.key === 'Tab') {
        const f = [...picker.querySelectorAll('button, input')].filter((el) => !el.closest('[hidden]'));
        if (e.shiftKey && document.activeElement === f[0]) {
          e.preventDefault();
          f[f.length - 1].focus();
        }
        else if (!e.shiftKey && document.activeElement === f[f.length - 1]) {
          e.preventDefault();
          f[0].focus();
        }
      }
    });
    document.body.appendChild(picker);
    search.focus();
  }

  // Where "+ Add" under an item puts the new one: right after it.
  function targetAfter(uuid) {
    const path = findPath(layout(), uuid);
    if (!path) {
      return null;
    }
    const to = path.slice();
    to[to.length - 1] += 1;
    const inSlot = path.length > 2;
    return { to, inSlot, label: inSlot ? t('Add after "@name"', { '@name': nameOf(uuid) }) : t('Add a section after "@name"', { '@name': nameOf(uuid) }) };
  }
  function targetInSlot(slotId) {
    const path = findPath(layout(), slotId);
    if (!path) {
      return null;
    }
    const slot = nodeAt(path);
    const host = nodeAt(path.slice(0, -1));
    return { to: path.concat(0), inSlot: true, label: t('Add to @slot of "@name"', { '@slot': slot ? slotLabel(slot) : t('this column'), '@name': host ? nameOf(host.uuid) : '' }) };
  }

  // ---------------------------------------------------------------------
  // "+ Add" and "Add content here" buttons, drawn over the preview.
  // ---------------------------------------------------------------------
  const layer = document.createElement('div');
  layer.className = 'meck-plus-layer';
  const plus = document.createElement('button');
  plus.type = 'button';
  plus.className = 'meck-plus';
  plus.hidden = true;
  layer.appendChild(plus);
  let plusTarget = null;
  const stop = (el) => ['pointerdown', 'mousedown', 'mouseup', 'dblclick'].forEach((type) => el.addEventListener(type, (e) => e.stopPropagation()));
  stop(plus);
  plus.addEventListener('click', (e) => {
    e.preventDefault();
    e.stopPropagation();
    const target = plusTarget && targetAfter(plusTarget);
    if (target) {
      openPicker(target);
    }
  });

  function paneRect(el) {
    const pane = el.closest('[class*="_editorPane_"]');
    return pane ? pane.getBoundingClientRect() : null;
  }

  // The innermost overlay under the pointer.
  let hovered = null;
  document.addEventListener('mousemove', (e) => {
    if (picker) {
      return;
    }
    const el = document.elementFromPoint(e.clientX, e.clientY);
    if (!el || el.closest('.meck-plus-layer, .meck-inline-actions')) {
      return;
    }
    const o = el.closest('.componentOverlay');
    hovered = o ? o.getAttribute('data-canvas-drop-item') : null;
    if (!hovered && !el.closest('[class*="_editorPane_"]')) {
      plus.hidden = true;
    }
  }, { passive: true });

  const emptyButtons = new Map();
  function drawEmpty() {
    const seen = new Set();
    document.querySelectorAll('.slotOverlay[data-canvas-drop-container]').forEach((slot) => {
      const id = slot.getAttribute('data-canvas-drop-container');
      if (slot.querySelector('.componentOverlay')) {
        return;
      }
      const r = slot.getBoundingClientRect();
      const view = paneRect(slot);
      if (!view || r.width < 40 || r.height < 16 || r.bottom < view.top || r.top > view.bottom) {
        return;
      }
      seen.add(id);
      let b = emptyButtons.get(id);
      if (!b) {
        b = document.createElement('button');
        b.type = 'button';
        b.className = 'meck-plus meck-plus--empty';
        b.textContent = t('+ Add content here');
        stop(b);
        b.addEventListener('click', (e) => {
          e.preventDefault();
          e.stopPropagation();
          const target = targetInSlot(id);
          if (target) {
            openPicker(target);
          }
        });
        layer.appendChild(b);
        emptyButtons.set(id, b);
      }
      b.style.left = `${Math.round(r.left + r.width / 2)}px`;
      b.style.top = `${Math.round(r.top + r.height / 2)}px`;
    });
    emptyButtons.forEach((b, id) => {
      if (!seen.has(id)) {
        b.remove();
        emptyButtons.delete(id);
      }
    });
  }

  function drawPlus() {
    const o = hovered && overlayFor(hovered);
    if (!o || picker) {
      plus.hidden = true;
      return;
    }
    const r = o.getBoundingClientRect();
    const view = paneRect(o);
    if (!view || r.bottom < view.top || r.bottom > view.bottom + 12) {
      plus.hidden = true;
      return;
    }
    const path = findPath(layout(), hovered);
    if (!path) {
      plus.hidden = true;
      return;
    }
    plusTarget = hovered;
    plus.textContent = path.length > 2 ? t('+ Add') : t('+ Add section');
    plus.setAttribute('aria-label', path.length > 2 ? t('Add after @name', { '@name': nameOf(hovered) }) : t('Add a section after @name', { '@name': nameOf(hovered) }));
    plus.style.left = `${Math.round(Math.min(Math.max(r.left + r.width / 2, view.left + 60), view.right - 60))}px`;
    plus.style.top = `${Math.round(r.bottom)}px`;
    plus.hidden = false;
  }

  // ---------------------------------------------------------------------
  // The "where am I" trail, and Esc to the item around the selection.
  // ---------------------------------------------------------------------
  function trailFor(uuid) {
    const path = findPath(layout(), uuid);
    if (!path) {
      return [];
    }
    const steps = [];
    for (let i = 1; i < path.length; i++) {
      const node = nodeAt(path.slice(0, i + 1));
      if (!node) {
        break;
      }
      if (node.nodeType === 'component') {
        steps.push({ uuid: node.uuid, label: nameOf(node.uuid, typeId(node)) });
      }
      else if (node.nodeType === 'slot') {
        const host = nodeAt(path.slice(0, i));
        if (host && list(host.slots).length > 1) {
          steps.push({ label: slotLabel(node) });
        }
      }
    }
    return steps;
  }
  function parentOf(uuid) {
    const steps = trailFor(uuid).filter((s) => s.uuid);
    return steps.length > 1 ? steps[steps.length - 2].uuid : null;
  }

  let lastTrail = '';
  function drawTrail() {
    const panel = document.querySelector('[class*="_contextualPanel_"]');
    const uuid = selected();
    let bar = panel && panel.querySelector(':scope > .meck-trail');
    if (!panel || !uuid) {
      if (bar) {
        bar.remove();
      }
      lastTrail = '';
      return;
    }
    const steps = trailFor(uuid);
    const key = uuid + steps.map((s) => s.label).join('|');
    if (bar && key === lastTrail) {
      return;
    }
    lastTrail = key;
    if (!bar) {
      bar = document.createElement('nav');
      bar.className = 'meck-trail';
      bar.setAttribute('aria-label', t('Where the selected item is'));
      panel.insertBefore(bar, panel.firstChild);
    }
    bar.textContent = '';
    steps.forEach((s, i) => {
      if (i) {
        const sep = document.createElement('span');
        sep.className = 'meck-trail__sep';
        sep.setAttribute('aria-hidden', 'true');
        sep.textContent = '›';
        bar.appendChild(sep);
      }
      if (s.uuid && i < steps.length - 1) {
        const b = document.createElement('button');
        b.type = 'button';
        b.textContent = s.label;
        b.title = t('Select @name', { '@name': s.label });
        b.addEventListener('click', () => select(s.uuid));
        bar.appendChild(b);
      }
      else {
        const span = document.createElement('span');
        span.textContent = s.label;
        if (i === steps.length - 1) {
          span.setAttribute('aria-current', 'location');
          span.className = 'meck-trail__here';
        }
        bar.appendChild(span);
      }
    });
    if (parentOf(uuid)) {
      const hint = document.createElement('span');
      hint.className = 'meck-trail__hint';
      hint.textContent = t('Esc: select the item around it');
      bar.appendChild(hint);
    }
  }

  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && picker) {
      // Esc closes the picker wherever the focus is.
      e.preventDefault();
      e.stopImmediatePropagation();
      closePicker();
      return;
    }
    if (e.key !== 'Escape' || document.querySelector('.meck-check, .meck-layout-menu, [role="menu"]')) {
      return;
    }
    const a = document.activeElement;
    if (a && (a.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(a.tagName))) {
      return;
    }
    const uuid = selected();
    const parent = uuid && parentOf(uuid);
    if (parent) {
      e.preventDefault();
      e.stopImmediatePropagation();
      select(parent);
    }
  }, true);

  // ---------------------------------------------------------------------
  // "Layout" on a selected section: switch between full width and one to
  // four columns, keeping the content and the shared settings.
  // ---------------------------------------------------------------------
  const LAYOUTS = [
    ['sdc.meck_layouts.meck_full_width', 'Full width', 1],
    ['sdc.meck_layouts.meck_one_column', 'One column', 1],
    ['sdc.meck_layouts.meck_two_column', 'Two columns', 2],
    ['sdc.meck_layouts.meck_three_column', 'Three columns', 3],
    ['sdc.meck_layouts.meck_four_column', 'Four columns', 4],
  ];
  const isSection = (id) => LAYOUTS.some(([l]) => l === id);

  async function changeLayout(uuid, toId) {
    const path = findPath(layout(), uuid);
    const old = path && nodeAt(path);
    const defs = await components();
    const component = defs[toId];
    if (!old || !component) {
      toast(t('The layout could not be changed. Reload the editor and try again.'));
      return;
    }
    if (typeId(old) === toId) {
      return;
    }
    const newUuid = uuid4();
    const { node, data } = build(component, newUuid);
    // Content: column by column; extra columns' content goes in the last one.
    const all = model();
    const piece = { [newUuid]: data };
    const keep = (n) => {
      piece[n.uuid] = all[n.uuid];
      list(n.slots).forEach((s) => list(s.components).forEach(keep));
    };
    list(old.slots).forEach((slot, i) => {
      const into = node.slots[Math.min(i, node.slots.length - 1)];
      if (!into) {
        return;
      }
      list(slot.components).forEach((child) => {
        into.components.push(JSON.parse(JSON.stringify(child)));
        keep(child);
      });
    });
    // Settings both layouts have (background, spacing, gap).
    const before = all[uuid] || {};
    Object.keys(data.resolved).forEach((name) => {
      if (before.resolved && name in before.resolved && name !== 'columns') {
        data.resolved[name] = before.resolved[name];
        if (data.source && before.source && before.source[name] && data.source[name]
          && before.source[name].expression === data.source[name].expression) {
          data.source[name] = before.source[name];
        }
      }
    });
    store().dispatch({ type: 'layoutModel/insertNodes', payload: { to: path, layoutModel: { layout: [node], model: piece }, useUUID: newUuid } });
    store().dispatch({ type: 'layoutModel/deleteNode', payload: uuid });
    setTimeout(() => select(newUuid), 50);
    // Nothing is dropped: content from columns the new layout lacks moves to
    // its last column. Say so, as the editor may want to rearrange it.
    const moved = list(old.slots).slice(node.slots.length).reduce((n, slot) => n + list(slot.components).length, 0);
    toast(moved
      ? t('Layout changed. Content from the removed columns (@n items) is now at the end of the last column. Undo (Ctrl+Z) twice to go back.', { '@n': moved })
      : t('Layout changed. Undo (Ctrl+Z) twice to go back.'));
  }

  // 0.33.0 (QA test 3): a section dropped into a column from Canvas's own
  // library (its Insert or a drag) moves out, right after the section it was
  // dropped in, with a message. Sections cannot sit inside columns.
  // 0.33.3 (QA): Canvas says only "Error 404: false" when the page was
  // deleted (in another tab, for example) or the address is wrong. Say what
  // happened and where to go, once per message.
  function explainMissingPage() {
    document.querySelectorAll('[role="alert"], [class*="error"], [class*="Error"]').forEach((box) => {
      if (box.hasAttribute('data-meck-explained') || box.closest('[data-meck-explained]') || !/Error 404:\s*false/.test(box.textContent || '')) {
        return;
      }
      box.setAttribute('data-meck-explained', '');
      const note = document.createElement('p');
      note.className = 'meck-missing-page';
      note.textContent = t('This page could not be found. It may have been deleted, perhaps in another tab or by another editor. ');
      const link = document.createElement('a');
      link.href = '/admin/content';
      link.textContent = t('Go to Content');
      note.appendChild(link);
      box.appendChild(note);
    });
  }

  const movedOut = new Set();
  function keepSectionsOut() {
    const found = [];
    const walk = (nodes, path) => list(nodes).forEach((n, i) => {
      const here = path.concat(i);
      if (n && n.nodeType === 'component' && here.length > 2 && isSection(typeId(n))) {
        found.push({ uuid: n.uuid, path: here });
        return;
      }
      walk(childrenOf(n), here);
    });
    walk(layout(), []);
    if (!found.length) {
      return;
    }
    const { uuid, path } = found[0];
    // Once per item, so a move Canvas refuses never repeats.
    if (movedOut.has(uuid)) {
      return;
    }
    movedOut.add(uuid);
    store().dispatch({ type: 'layoutModel/moveNode', payload: { uuid, to: [path[0], path[1] + 1] } });
    toast(t('Sections cannot go inside a column, so "@name" was placed after the section instead.', { '@name': nameOf(uuid) }));
  }

  function closeLayoutMenu() {
    const m = document.querySelector('.meck-layout-menu');
    if (m) {
      m.remove();
    }
  }
  function layoutButton(bar, overlay) {
    if (bar.querySelector('.meck-inline-actions__button--layout')) {
      return;
    }
    const trigger = overlay.querySelector(':scope > .canvas--sortable-item');
    const id = String((trigger && trigger.getAttribute('data-canvas-component-id')) || '').split('@')[0];
    if (!isSection(id)) {
      return;
    }
    const uuid = overlay.getAttribute('data-canvas-drop-item');
    const b = document.createElement('button');
    b.type = 'button';
    b.className = 'meck-inline-actions__button meck-inline-actions__button--layout';
    b.innerHTML = '<svg viewBox="0 0 16 16" aria-hidden="true"><rect x="2" y="3" width="12" height="10" rx="1" fill="none" stroke="currentColor" stroke-width="1.5"/><path d="M6 3v10M10 3v10" stroke="currentColor" stroke-width="1.5"/></svg>';
    b.title = t('Change the layout');
    b.setAttribute('aria-label', t('Change the layout'));
    b.setAttribute('aria-haspopup', 'menu');
    stop(b);
    b.addEventListener('click', (e) => {
      e.preventDefault();
      e.stopPropagation();
      closeLayoutMenu();
      const menu = document.createElement('div');
      menu.className = 'meck-layout-menu';
      menu.setAttribute('role', 'menu');
      menu.setAttribute('aria-label', t('Layout'));
      LAYOUTS.forEach(([layoutId, label]) => {
        const item = document.createElement('button');
        item.type = 'button';
        item.setAttribute('role', 'menuitemradio');
        item.setAttribute('aria-checked', String(layoutId === id));
        item.textContent = t(label);
        item.addEventListener('click', () => {
          closeLayoutMenu();
          changeLayout(uuid, layoutId);
        });
        menu.appendChild(item);
      });
      menu.addEventListener('keydown', (ev) => {
        const items = [...menu.querySelectorAll('button')];
        const i = items.indexOf(document.activeElement);
        if (ev.key === 'Escape') {
          ev.stopPropagation();
          closeLayoutMenu();
          b.focus();
        }
        else if (ev.key === 'ArrowDown' || ev.key === 'ArrowUp') {
          ev.preventDefault();
          items[(i + (ev.key === 'ArrowDown' ? 1 : items.length - 1)) % items.length].focus();
        }
      });
      const r = b.getBoundingClientRect();
      menu.style.left = `${Math.round(r.left)}px`;
      menu.style.top = `${Math.round(r.bottom + 4)}px`;
      document.body.appendChild(menu);
      (menu.querySelector('[aria-checked="true"]') || menu.firstChild).focus();
    });
    bar.insertBefore(b, bar.firstChild);
  }
  document.addEventListener('click', (e) => {
    if (!e.target.closest('.meck-layout-menu, .meck-inline-actions__button--layout')) {
      closeLayoutMenu();
    }
  }, true);

  // ---------------------------------------------------------------------
  // Double-click text in the preview: put the cursor in its field.
  // ---------------------------------------------------------------------
  function previewFrame() {
    let best = null;
    let area = 0;
    document.querySelectorAll('iframe').forEach((f) => {
      try {
        const r = f.getBoundingClientRect();
        if (f.contentDocument && r.width * r.height > area) {
          best = f;
          area = r.width * r.height;
        }
      }
      catch (err) {
        // Another site's frame.
      }
    });
    return best;
  }
  const norm = (s) => String(s || '').replace(/\s+/g, ' ').trim().toLowerCase();
  document.addEventListener('dblclick', (e) => {
    const o = e.target.closest && e.target.closest('.componentOverlay');
    const frame = previewFrame();
    if (!o || !frame) {
      return;
    }
    const r = frame.getBoundingClientRect();
    const scale = r.width / (frame.contentWindow.innerWidth || r.width);
    const el = frame.contentDocument.elementFromPoint((e.clientX - r.left) / scale, (e.clientY - r.top) / scale);
    const text = norm(el && el.textContent).slice(0, 40);
    if (text.length < 2) {
      return;
    }
    let tries = 0;
    const look = () => {
      const panel = document.querySelector('[class*="_contextualPanel_"]');
      const fields = panel ? [...panel.querySelectorAll('input[type="text"], input:not([type]), textarea, .ck-editor__editable')] : [];
      const field = fields.find((f) => norm(f.value !== undefined && !f.classList.contains('ck-editor__editable') ? f.value : f.textContent).includes(text));
      if (field) {
        field.scrollIntoView({ block: 'center' });
        field.focus();
        // 0.33.0: select the words, so typing replaces them (as in Layout
        // Builder's inline editing).
        if (typeof field.select === 'function') {
          field.select();
        }
        else {
          const sel = field.ownerDocument.getSelection();
          const range = field.ownerDocument.createRange();
          range.selectNodeContents(field);
          sel.removeAllRanges();
          sel.addRange(range);
        }
        field.classList.add('meck-field-flash');
        setTimeout(() => field.classList.remove('meck-field-flash'), 1800);
      }
      else if (tries++ < 10) {
        setTimeout(look, 150);
      }
    };
    setTimeout(look, 200);
  });

  // ---------------------------------------------------------------------
  // "More settings": fold layout settings away in the panel.
  // ---------------------------------------------------------------------
  const ADVANCED = /^(spacing|gap|padding|margin|anchor|css|classes|class|max_width|width|columns|bg_color|background|border|shadow|radius|ratio|height|offset|id|html_id|element_id|shades|overlay_opacity|heading_level|heading_display|heading_id|gradient|gradient_style|photo_layout|side)(_[a-z0-9_]+)?$/;
  let showMore = false;
  try {
    showMore = window.localStorage.getItem('meckMoreSettings') === '1';
  }
  catch (err) {
    showMore = false;
  }
  // Canvas names prop fields canvas_component_props[UUID][prop][0][value]
  // (selector edit-canvas-component-props-UUID-prop-0-value). 0.33.0: earlier
  // versions only read "props[prop]", so nothing ever folded.
  const UUID_RE = '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}';
  function propName(input) {
    const name = String(input.getAttribute('name') || '');
    let m = new RegExp(`^canvas_component_props\\[${UUID_RE}\\]\\[([^\\]]+)\\]`, 'i').exec(name);
    if (m) {
      return m[1];
    }
    const sel = String(input.getAttribute('data-drupal-selector') || '');
    m = new RegExp(`^edit-canvas-component-props-${UUID_RE}-(.+?)(-\\d+(-[a-z]+)*)?$`, 'i').exec(sel);
    if (m) {
      return m[1].replace(/-/g, '_');
    }
    return name.replace(/^props\[/, '').replace(/^edit-/, '').split('[')[0].replace(/-/g, '_');
  }
  function foldSettings() {
    const panel = document.querySelector('[class*="_contextualPanel_"] [role="tabpanel"]') || document.querySelector('[class*="_contextualPanel_"]');
    if (!panel || !selected()) {
      return;
    }
    const form = panel.querySelector('form');
    if (!form) {
      return;
    }
    const marked = [];
    form.querySelectorAll('input[name], select[name], textarea[name], fieldset[data-drupal-selector]').forEach((input) => {
      if (input.closest('[data-meck-advanced]') || input.type === 'hidden') {
        return;
      }
      if (ADVANCED.test(propName(input))) {
        const wrap = input.closest('.js-form-item, .form-item, .js-form-wrapper, fieldset, [class*="FormElement"], [class*="formElement"]') || input.parentElement;
        if (wrap && wrap !== form && !wrap.contains(form)) {
          wrap.setAttribute('data-meck-advanced', '');
        }
      }
    });
    form.querySelectorAll('[data-meck-advanced]').forEach((w) => marked.push(w));
    let toggle = form.querySelector(':scope > .meck-more');
    if (!marked.length) {
      if (toggle) {
        toggle.remove();
      }
      return;
    }
    form.classList.toggle('meck-more-open', showMore);
    if (!toggle) {
      toggle = document.createElement('button');
      toggle.type = 'button';
      toggle.className = 'meck-more';
      toggle.addEventListener('click', () => {
        showMore = !showMore;
        try {
          window.localStorage.setItem('meckMoreSettings', showMore ? '1' : '0');
        }
        catch (err) {
          // Private browsing: the choice lasts for this page.
        }
        form.classList.toggle('meck-more-open', showMore);
        toggle.setAttribute('aria-expanded', String(showMore));
        toggle.textContent = showMore ? t('Fewer settings') : t('More settings (@n)', { '@n': form.querySelectorAll('[data-meck-advanced]').length });
      });
      form.appendChild(toggle);
    }
    toggle.setAttribute('aria-expanded', String(showMore));
    toggle.textContent = showMore ? t('Fewer settings') : t('More settings (@n)', { '@n': marked.length });
  }

  // ---------------------------------------------------------------------
  // "Use this when" lines in Canvas's library.
  // ---------------------------------------------------------------------
  async function describeLibrary() {
    const items = document.querySelectorAll('[role="listitem"][data-canvas-component-id]:not([data-meck-described])');
    if (!items.length) {
      return;
    }
    const data = await getJson('picker', '/meck-canvas/picker');
    if (!data) {
      return;
    }
    const byId = Object.assign({}, data.descriptions || {});
    data.folders.forEach((f) => f.items.forEach((i) => { byId[i.id] = byId[i.id] || i.description; }));
    items.forEach((li) => {
      li.setAttribute('data-meck-described', '');
      const line = byId[String(li.getAttribute('data-canvas-component-id')).split('@')[0]];
      // 0.33.2: Canvas now prints the component's own description; add ours
      // only when it says something else (it was shown twice).
      if (line && !li.textContent.includes(line)) {
        const d = document.createElement('div');
        d.className = 'meck-library-desc';
        d.textContent = line;
        li.appendChild(d);
      }
    });
  }

  // ---------------------------------------------------------------------
  // Locked page parts (0.30.0): admins lock, editors see them as locked.
  // ---------------------------------------------------------------------
  const page = () => {
    const m = /\/canvas\/editor\/([a-z_]+)\/(\d+)/.exec(window.location.pathname);
    return m ? `${m[1]}/${m[2]}` : null;
  };
  let locks = { page: null, locked: {}, canLock: false };
  let csrf = null;
  async function loadLocks(force) {
    const p = page();
    if (!p || (!force && locks.page === p)) {
      return;
    }
    locks.page = p;
    const data = await fetch(`/meck-canvas/locks/${p}`, { credentials: 'same-origin', headers: { Accept: 'application/json' } }).then((r) => (r.ok ? r.json() : null)).catch(() => null);
    if (data) {
      locks = { page: p, locked: Array.isArray(data.locked) ? {} : (data.locked || {}), canLock: !!data.canLock };
    }
  }
  async function toggleLock(uuid, label) {
    const p = page();
    csrf = csrf || await (await fetch('/session/token', { credentials: 'same-origin' })).text();
    const data = await fetch(`/meck-canvas/locks/${p}`, {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': csrf },
      body: JSON.stringify({ uuid, label, locked: !locks.locked[uuid] }),
    }).then(async (r) => {
      if (r.ok) {
        return r.json();
      }
      toast(t('The lock could not be changed (@status). Reload the editor and try again.', { '@status': r.status }));
      return null;
    }).catch(() => {
      toast(t('The lock could not be changed. Check your connection and try again.'));
      return null;
    });
    if (data) {
      locks.locked = Array.isArray(data.locked) ? {} : (data.locked || {});
      if (window.Drupal && Drupal.announce) {
        Drupal.announce(locks.locked[uuid] ? t('@name is locked.', { '@name': label }) : t('@name is unlocked.', { '@name': label }));
      }
    }
  }
  const LOCK_ICON = '<svg viewBox="0 0 16 16" aria-hidden="true"><rect x="3" y="7" width="10" height="7" rx="1.5" fill="none" stroke="currentColor" stroke-width="1.5"/><path d="M5.5 7V5a2.5 2.5 0 0 1 5 0v2" fill="none" stroke="currentColor" stroke-width="1.5"/></svg>';
  function drawLocks() {
    loadLocks(false);
    document.querySelectorAll('.componentOverlay[data-canvas-drop-item]').forEach((o) => {
      const on = !!locks.locked[o.getAttribute('data-canvas-drop-item')];
      o.classList.toggle('meck-locked', on);
      if (on && !o.hasAttribute('data-meck-locked-label')) {
        o.setAttribute('data-meck-locked-label', t('Locked'));
      }
    });
    const bar = document.querySelector('.componentOverlay[data-canvas-selected="true"] > .meck-inline-actions');
    const uuid = selected();
    const isLocked = !!(uuid && locks.locked[uuid]);
    if (bar) {
      bar.classList.toggle('meck-inline-actions--locked', isLocked && !locks.canLock);
      let b = bar.querySelector('.meck-inline-actions__button--lock');
      if (locks.canLock && !b) {
        b = document.createElement('button');
        b.type = 'button';
        b.className = 'meck-inline-actions__button meck-inline-actions__button--lock';
        b.innerHTML = LOCK_ICON;
        stop(b);
        b.addEventListener('click', (e) => {
          e.preventDefault();
          e.stopPropagation();
          const id = bar.parentElement.getAttribute('data-canvas-drop-item');
          toggleLock(id, nameOf(id));
        });
        bar.appendChild(b);
      }
      if (b) {
        const label = isLocked ? t('Unlock @name', { '@name': nameOf(uuid) }) : t('Lock @name so editors cannot change it', { '@name': nameOf(uuid) });
        b.title = label;
        b.setAttribute('aria-label', label);
        b.setAttribute('aria-pressed', String(isLocked));
      }
      let badge = bar.querySelector('.meck-inline-actions__locked');
      if (isLocked && !locks.canLock && !badge) {
        badge = document.createElement('span');
        badge.className = 'meck-inline-actions__locked';
        badge.innerHTML = `${LOCK_ICON}<span>${t('Locked')}</span>`;
        badge.title = t('Locked by an administrator');
        bar.appendChild(badge);
      }
      else if (badge && !(isLocked && !locks.canLock)) {
        badge.remove();
      }
    }
    // The settings of a locked part are read only for editors.
    const panel = document.querySelector('[class*="_contextualPanel_"] [role="tabpanel"]');
    const form = panel && panel.querySelector('form');
    if (form) {
      const lockIt = isLocked && !locks.canLock;
      if (lockIt !== form.hasAttribute('inert')) {
        lockIt ? form.setAttribute('inert', '') : form.removeAttribute('inert');
      }
      let note = panel.querySelector(':scope > .meck-locked-note');
      if (lockIt && !note) {
        note = document.createElement('p');
        note.className = 'meck-locked-note';
        note.textContent = t('An administrator locked this part of the page, so it cannot be changed here.');
        panel.insertBefore(note, panel.firstChild);
      }
      else if (!lockIt && note) {
        note.remove();
      }
    }
  }

  // ---------------------------------------------------------------------
  // Start.
  // ---------------------------------------------------------------------
  function tick() {
    if (!store()) {
      return;
    }
    // Each helper runs on its own, so one problem never repeats every
    // 200 ms in the console or stops the others.
    [drawPlus, drawEmpty, drawTrail, drawLocks, keepSectionsOut, explainMissingPage, () => {
      const bar = document.querySelector('.componentOverlay[data-canvas-selected="true"] > .meck-inline-actions');
      if (bar) {
        layoutButton(bar, bar.parentElement);
      }
    }].forEach((fn, i) => {
      try {
        fn();
      }
      catch (e) {
        if (!failed[i]) {
          failed[i] = true;
          console.warn('Meck editor helper skipped:', e);
        }
      }
    });
  }
  const failed = [];
  const start = () => {
    document.body.appendChild(layer);
    setInterval(tick, 200);
    let queued = false;
    new MutationObserver(() => {
      if (!queued) {
        queued = true;
        requestAnimationFrame(() => {
          queued = false;
          foldSettings();
          describeLibrary();
        });
      }
    }).observe(document.body, { childList: true, subtree: true });
  };
  if (document.body) {
    start();
  }
  else {
    document.addEventListener('DOMContentLoaded', start);
  }

  // For tests on the box only (no side effects).
  window.meckEditorPlusTest = { findPath, build, trailFor, targetAfter, targetInSlot };
  // 0.35.0: lb-plus.js opens the picker from an empty page.
  window.meckEditorPlusApi = { openPicker };
})();
