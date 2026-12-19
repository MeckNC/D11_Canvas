## Why

Canvas Override lets an individual node carry its own layout in a
`component_tree` field (for example `field_canvas_layout`). Those component
strings live on the node, not on the bundle's content template, so Canvas
Translate never shows them: only `canvas_page` entities are listed. Editors end
up with a node translated in the usual fields but with English Canvas blocks,
and nowhere in the workspace to finish the job
([#3630905](https://www.drupal.org/project/canvas_translate/issues/3630905)).

## What Changes

- The workspace lists, edits, drafts, approves, publishes, discards and
  previews the `component_tree` field of any content entity whose bundle has
  content translation enabled and whose tree field is translatable, not only
  `canvas_page`.
- For entities other than `canvas_page`, only the component tree strings are in
  scope. Title and the other fields stay with core's content translation.
- Content endpoints and preview address an item by entity type and ID
  (`/items/{entity_type}/{id}/{langcode}`). The existing `canvas_page` paths
  keep working unchanged.
- Dashboard items for content carry their entity type; the SPA routes and
  links use it.
- Translation setup (the 409 `translation_not_enabled` guard) is evaluated per
  entity type and bundle. The workspace-wide setup gate opens when at least one
  supported entity type is translatable.
- Outdated flagging and draft cleanup on delete apply to every entity with a
  tree field.

## Capabilities

### New Capabilities
<!-- None. -->

### Modified Capabilities
- `content-translation`: the dashboard and draft cleanup cover any content
  entity with a translatable component tree field; a new requirement defines
  that scope and its per-bundle setup guard.
- `translation-status`: outdated tracking applies to those entities.
- `translation-preview`: the preview is offered for them too.

## Impact

- Backend: `src/Controller/ApiTranslateController.php`,
  `src/Controller/PreviewController.php`, `src/Service/TranslatableFieldGlue.php`
  (tree field discovery), `src/Hook/OutdatedFlagHooks.php`,
  `src/Hook/DraftCleanupHooks.php`, `canvas_translate.routing.yml`,
  `src/Hook/RequirementsHooks.php`.
- AI submodule: `canvas_translate_ai` content route and controller accept the
  entity type.
- Frontend: `extension/types.ts`, `api.ts`, `App.tsx`, `drafts.ts`,
  `Dashboard.tsx`, `PageOverview.tsx`, `PageEditor.tsx`, rebuilt
  `extension/dist`.
- Tests: kernel workflow test over a node with a tree field.
- No Canvas core changes. Entry points that exist only for `canvas_page`
  (Translate tab redirect, translation row operations, language switcher links)
  are unchanged.
