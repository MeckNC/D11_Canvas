## Why

Review of [#3630905](https://www.drupal.org/project/canvas_translate/issues/3630905)
(comments #6 and #7) found three gaps in translating component trees on content
entities other than `canvas_page`:

- Only the first `component_tree` field of an entity was translated. With
  exposed slots in content templates, each slot is its own tree field, so the
  other slots were silently left out of the dashboard, outdated flagging and
  the setup guard. A node whose first slot was empty was not listed at all.
- The dashboard loaded every entity in every tree bundle and ran the string
  extractor on each before filtering. Profiled at about 25 ms per node: about
  16–21 s for 1,000 nodes and 2 minutes / 800 MB for 5,000, so PHP limits are
  hit well before typical content volumes.
- Editors in core's content listing had no path to a node's Canvas strings.

## What Changes

- Every `component_tree` field of an entity is translated. Editor row keys are
  namespaced by field name (`{field}.{delta}.…`). A page's tree field is
  `components`, so page keys and drafts that already exist are unchanged. A
  node is listed when any of its tree fields has content.
- The dashboard filters content in the entity query (bundle, a non-empty tree,
  label search, and status per language) and pages it with `limit` / `offset`.
  `total` and a per-language `summary` (up to date / outdated / draft counts)
  cover every match, and the SPA's language rail and draft/outdated counts use
  them. Without `limit` every match is listed, so the per-entity overview and
  the review queue, which asks only for drafts, still get the whole set.
- Rows for a non-page entity with Canvas content get a "Translate Canvas
  content" operation into its overview, or into one language's editor on a
  translation's row.

## Capabilities

### Modified Capabilities
- `content-translation`: dashboard paging and summary; every tree field
  translated; listing by non-empty tree; row operation for non-page entities.
- `translation-status`: outdated tracking covers every tree field.

## Impact

- Backend: `ApiTranslateController`, `PreviewController`,
  `TranslatableFieldGlue`, `OutdatedFlagHooks`, `DraftCleanupHooks`,
  `RequirementsHooks`, `EntityOperationHooks`, `ExtensionUrl`.
- Frontend: `Dashboard.tsx` (pager, rail from summary), `api.ts`, `types.ts`,
  `App.tsx`, `ReviewPanel.tsx`, `ReviewDiff.tsx`; rebuilt `extension/dist`.
- Rail semantics change: a language's progress is now the share of items up to
  date in it, not the average string completeness of the loaded items.
