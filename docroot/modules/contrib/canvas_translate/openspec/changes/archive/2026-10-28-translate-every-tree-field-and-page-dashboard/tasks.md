# Tasks

## 1. Every tree field

- [x] 1.1 `TranslatableFieldGlue::treeFieldNames()` / `treeFields()` replace the first-field lookup; `applyValuesToComponents()` consumes keys prefixed by the field's name
- [x] 1.2 Editor rows, drafts, publish, completeness, source hash, outdated flag, preview, draft cleanup and setup guard cover every tree field
- [x] 1.3 Kernel test: a node whose first tree field is empty is listed, edited, published and flagged outdated through its second one

## 2. Dashboard query and paging

- [x] 2.1 `items()` filters bundle, non-empty tree, search and status in the entity query; `limit` / `offset` page content, then config
- [x] 2.2 `total` and a per-language `summary` over every match
- [x] 2.3 SPA: pager, rail and counts from the summary; review queue asks only for drafts; setup gate asks for no items
- [x] 2.4 Kernel test: each status filter, search, summary and paging

## 3. Row operation

- [x] 3.1 `EntityOperationHooks`: "Translate Canvas content" on non-page entities with tree content; kernel test

## 4. Verify

- [x] 4.1 Kernel tests, `npm run type-check`, `npm run build`, `openspec validate --specs`
