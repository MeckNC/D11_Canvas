# IDE configuration compared with the repository

Snapshot: `config/ide-snapshot/` (branch ide/config-snapshot-20261219-1258,
exported Dec. 19, 2026 from the Public Information IDE, Drupal 11.5.1, PHP
8.3, theme meck_uswds). Compared with `config/default`, ignoring uuid and
_core lines. Keys in the snapshot are empty (they come from the secrets file
as overrides), checked.

## Summary

| | Count |
| --- | --- |
| Config only on the IDE | 419 |
| Config only in the repo | 7 |
| In both, different | 117 |
| In both, the same | 945 |
| Modules on the IDE, not in `config/default` core.extension | 61 |
| ...of those, not in `scripts/meck-modules.yml` either | 34 |

`config/default` is the older shared baseline (its theme is still
`mecklenburg`). MEO deploys never run `drush cim`: modules reach MEO sites
through `scripts/meck-modules.yml` and their own install config, and
site-specific settings through scripts. So the gap does not break MEO today,
but **a `drush cim` from `config/default` on the IDE (or any site set up like
it) would uninstall Canvas, the theme and the translation and AI modules.**
Do not run `drush cim` on these sites.

## Only on the IDE (419)

| Area | Files | What it is |
| --- | --- | --- |
| Canvas components, folders, patterns, templates, brand kit | 241 | Canvas library and content templates (`meck-canvas:templates`, `:library`, `:patterns`) |
| Fields and storage | 76 | Canvas section fields, Meck types' fields, DAM and listing fields |
| Languages and content translation settings | 29 | 21 languages, translation on for Canvas types and News |
| Taxonomies, views, sitemap, pathauto, metatag | 30 | Meck types' vocabularies and listings |
| AI, agents, translation jobs (tmgmt), ECA | 17 | `ai_agents`, `canvas_ai`, `tmgmt` translators, the OpenAI key entity (empty) |
| Meck module settings | 9 | header scripts, DAM collections, listing filter, shared roles... |
| Other (formats, editors, image styles, actions) | 17 | |

## Different (117)

Mostly the Meck types' displays and form displays (35), fields (31),
views (11), workflow emails (5), image styles (5), roles (4), formats and
editors (5), and site settings: `language.negotiation`, `ai.settings`,
`config_split`, `config_ignore`, `shield`, `seckit`, `password_policy`,
`honeypot`, `meck_uswds.settings`.

## Modules missing from scripts/meck-modules.yml (34)

- Canvas: canvas, canvas_ai, canvas_translate, canvas_translate_ai,
  canvas_stark, meck_canvas
- Translation: ai_translate, tmgmt, tmgmt_config, tmgmt_content,
  tmgmt_language_combination, tmgmt_local, ai_tmgmt
- AI: ai_agents, ai_image_alt_text, ai_provider_azure, ai_provider_openai
  (proof of concept only, never on Stage or MEO), tool, tool_ai_connector
- Automation: eca, eca_base, eca_content, eca_ui, modeler_api
- Accessibility: meck_accessibility
- Themes and base: meck, meck_uswds, uswds, gin, claro, classy, stable,
  stable9, text_with_summary

These are listed, commented out, as a future group in
`scripts/meck-modules.yml`; they go live there only with the v3.1 decisions
(Azure approval, beta-module exceptions).

## Next

1. Keep the snapshot as the record; take a new one after each IDE milestone.
2. Move what MEO needs into module install config or `meck-canvas:*`
   commands (Canvas library, templates, translation settings), not into
   `config/default`, matching how MEO is deployed.
3. Turn the commented group on site by site after approval.
