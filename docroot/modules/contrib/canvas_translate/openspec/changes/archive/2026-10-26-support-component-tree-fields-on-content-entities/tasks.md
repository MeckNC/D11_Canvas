# Tasks

## 1. Backend: tree field discovery and generalized content API

- [x] 1.1 Add `TranslatableFieldGlue::treeFieldName()` and `supportedBundles()` (via `getFieldMapByFieldType`); verify with a kernel test that a page yields `components` and a node yields `field_canvas_layout`
- [x] 1.2 Generalize `translatabilitySetup()` to entity type + bundle and update `RequirementsHooks`; verify the existing blocked/excluded kernel tests still pass
- [x] 1.3 Make `ApiTranslateController` content actions, `items()`, status, hash and publish batch entity-type aware (simple fields only for pages); verify page workflow tests unchanged
- [x] 1.4 Change content routes to `/items/{entity_type}/{entity_id}/{langcode}`, 404 for unsupported types; verify `canvas_page` URLs still respond
- [x] 1.5 Generalize `PreviewController` and its route; verify a node preview renders the draft

## 2. Hooks

- [x] 2.1 Generalize `OutdatedFlagHooks` and `DraftCleanupHooks` to entities with a tree field; verify node source edit flags translations outdated and node delete removes drafts

## 3. Frontend and AI submodule

- [x] 3.1 Carry entity type through `types.ts`, `api.ts`, `drafts.ts`, routes and links; verify `npm run type-check` and existing vitest suites pass
- [x] 3.2 Update `canvas_translate_ai` content route/controller for the entity type; verify its kernel tests
- [x] 3.3 `npm run build` and commit `extension/dist/index.global.js`

## 4. Tests, specs and docs

- [x] 4.1 Kernel test: node with tree field is listed, edited, drafted, published, source untouched, blocked when bundle not translatable
- [x] 4.2 Run `php -l`, kernel tests, `npx -y @fission-ai/openspec@latest validate --specs`; update README/ARCHITECTURE mentions of pages-only scope
