## Context

The content half of the workspace is written against `canvas_page`: the
`components` field, `title`/`description`, `Page` type checks, and routes whose
parameter is `{canvas_page}`. Drafts are already keyed
`{entity_type}:{id}:{langcode}` and `TranslationStatus` already builds its key
from the entity type, so the stores need no change. See proposal.md for why.

## Goals / Non-Goals

**Goals:**
- One content code path for every entity with a `component_tree` field.
- No change to existing `canvas_page` URLs, draft keys, or behavior.

**Non-Goals:**
- Translating title or other node fields (core content translation does that).
- Translation entry points on nodes (Translate tab redirect, row operations,
  language switcher links).
- Config entities (content templates, regions, variants), unchanged.

## Decisions

- **Discover the tree field, don't name it.** `TranslatableFieldGlue` gets
  `treeFieldName(ContentEntityInterface)`: the first field of type
  `component_tree` on the entity. `Page` yields `components`, a node yields
  e.g. `field_canvas_layout`. Alternative: configure a field name per bundle;
  rejected as config for a value the entity already knows. Entities with more
  than one tree field use the first; that is a documented ceiling.
- **Row keys keep the `components.<delta>.…` prefix** for every entity. It is
  only a key namespace inside the draft, so drafts, the SPA, review diff and
  AI translate need no change. The real field name is resolved at read/write.
- **Simple fields only for `Page`.** `SIMPLE_FIELDS` apply when the entity type
  is `canvas_page`; other entities contribute tree rows only.
- **Routes generalize in place.** `/items/canvas_page/{canvas_page}/{langcode}`
  becomes `/items/{entity_type}/{entity_id}/{langcode}` with the entity loaded
  in the controller. `canvas_page` URLs match the new pattern unchanged. An
  unsupported type (no tree field) is a 404, so the endpoint cannot be pointed
  at arbitrary entities.
- **Per-bundle setup guard.** `translatabilitySetup()` takes the entity type
  and bundle. Blocked means content translation is off for the bundle or the
  tree field is not translatable. The dashboard only lists entities that pass,
  and `translationBlocked` is true only when no supported bundle passes, so a
  site with node overrides but page translation off is not locked out.
- **Which entities are listed.** `EntityFieldManager::getFieldMapByFieldType()`
  gives entity types and bundles with a tree field; the listing queries those
  bundles with `accessCheck(TRUE)` and skips entities with no translatable
  strings. Same in-PHP filtering ceiling as pages today.
- **Published state stays with core for non-page entities.** Publishing a page
  translation also marks it published (existing behavior). A node
  translation's published state was set by its editor through core's
  Translate tab, so publish writes only the tree and leaves it alone.
- **Hooks.** Outdated flagging and draft cleanup test "has a tree field"
  instead of `instanceof Page`. Cleanup bails out early for entities without
  one so deleting unrelated entities never scans the draft store.
- **SPA.** Content items carry `type`; routes become
  `/content/:entityType/:id[/:langcode]`, with `/page/:id[/:langcode]` kept as
  an alias for `canvas_page` so deep links from entry points still resolve.

## Risks / Trade-offs

- [Large nodes make the dashboard slow] → Same ceiling as pages.
- [A tree field on an entity type whose label/view mode is unusual] → Preview
  uses the `full` view mode and falls back with a 404 if it cannot render.
- [Canvas Override semantics change upstream] → We only rely on the public
  `component_tree` field type and `ComponentTreeItem`, as for pages.
