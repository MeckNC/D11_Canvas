# MEO rollout: languages and native accessibility (41 sites)

Running record of the D11_Canvas work that has to be carried over to the
MEO sites (MeckNC/D11, Acquia MEO). Everything here is in code or in the
commands listed; nothing was changed by hand on the IDE that isn't listed.
Update this file with each pull request in this area.

## What changed, by pull request

| PR | What | Where |
|----|------|-------|
| #11–#12 | Canvas pages and settings translatable; translate on publish | meck_canvas |
| #13 | Language select (Dec. 18 design); only translated pages in other languages | meck_canvas, meck_uswds |
| #14 | County languages admin page (Quick access 4 / More 18 / Inactive) | meck_canvas |
| #15 | `translate-now --all`, `ai-setup` (OpenAI key from the secrets file) | meck_canvas |
| #16 | `scripts/translate-es-vi.sh` (phone-friendly key prompt) | scripts |
| #17, #19 | Translations keep links, mailto and mecknc.gov links | meck_canvas |
| #18, #20, #21 | Language button: no background, check moves, Font Awesome language icon | meck_uswds |
| #22 | Employment / Accessibility Support in the phone menu (`meck_banner_row`) | meck_uswds |
| #23 | Blocks placed in Canvas (hero) translated | meck_canvas |
| #24–#27 | Site text (menus, header, footer, views, search) translated: `translate-site`, cron | meck_canvas, meck_regions, meck_uswds |
| #28 | Department menu home link and first breadcrumb translated | meck_uswds 1.0.176 |
| #29 | translate-site also covers t() text in the theme's PHP and the search page summary | meck_canvas 0.15.4 |
| #30 | Native accessibility panel; Recite Me off unless provider is `legacy`; phone menu opens with Language and Accessibility buttons (icons moved out of the navy bar) | meck_accessibility 0.1.1, meck_reciteme 1.2.0, meck_uswds 1.0.178 |

The accessibility work is merged (#30). Its provider switch keeps Recite Me
everywhere except the IDE until `$settings['meck_accessibility_provider']` is
set.

The IDE's live configuration (modules, languages, Canvas, AI and translation
settings) is recorded with `bash scripts/ide-config-snapshot.sh`, which pushes
`config/ide-snapshot/` on its own branch for comparison with `config/default`.
On the IDE, `bash scripts/ide-autosync.sh install` keeps the IDE on GitHub's
main (pull every 5 minutes, then updb and cr) and pushes the configuration to
`ide/config-latest` once a day when it changed.
MEO deploys never run `drush cim`; modules reach MEO sites through
`scripts/meck-modules.yml`.

| #39 | County AI agents: gate, audit, AI Center; A10 links with draft fixes and Monday.com; A05 checks; A01/A07 suggestions; A06 prompt (docs/ai-agents.md) | meck_ai_core, meck_ai_quality, meck_ai_editor |

## Per-site steps (after the code is deployed to MEO)

Each MEO site has its own database, so these run once per site
(`drush @<site>.<env> ...` or with `--uri`):

1. `drush updb -y && drush cim -y && drush cr` (or the usual deploy hooks).
2. Languages: enable only the ones the site will publish, e.g.
   `drush meck-canvas:languages` / the County languages page at
   `/admin/config/regional/county-languages`.
3. AI key: in `/mnt/files/<group>.<env>/secrets.settings.php` (never in
   git). `drush meck-canvas:ai-setup` connects it.
4. Translate pages: `drush meck-canvas:translate-now --all --languages=es,vi`
5. Translate news (optional, from a date): `drush meck-canvas:translate-news --since=2026-07-01 --languages=es,vi --dry-run`,
   then the same without `--dry-run`.
6. Translate site text: open one page per language (so the site records the
   text it shows), then `drush meck-canvas:translate-site --languages=es,vi`.
7. Accessibility (only once approved): `drush en meck_accessibility -y`, and
   set `$settings['meck_accessibility_provider']` per environment.
   Without the setting, non-IDE environments stay on Recite Me (`legacy`).

## Cost and rate limits

- Run ONE translation job at a time per OpenAI key; two at once caused the
  "Request rate limit has been exceeded" errors. With 41 sites, run them one
  after another (a loop), not in parallel.
- First run on the Public Information IDE site (2 languages): about $2.
  Re-runs only translate new or changed text.

## Not done yet / to decide

- SearchStax on the IDE is unreachable ("An error occurred while
  searching"); needs a Dev token. Not related to translation.
- Whether GTM-N2WXR4H also loads Recite Me on production (outside Drupal).
- The accessibility test report (13 items) and approval before any merge.

## Whole-site translation with Azure batch jobs (meck_canvas 0.36.0)

For the first translation of each site into the approved languages, at batch
prices and with data processed in the US. Day-to-day translation stays on the
queue (translate on publish). Per site:

1. Azure (once, County subscription): an Azure OpenAI resource in a US region
   with a **Data Zone Batch** deployment of the translation model. In
   `/mnt/files/<group>.<env>/secrets.settings.php` (never in git):
   ```php
   $settings['meck_canvas_azure_batch'] = [
     'endpoint' => 'https://RESOURCE.openai.azure.com',
     'deployment' => 'DEPLOYMENT-NAME',
     'api_key' => '...',
   ];
   ```
2. Languages: make the site's languages active on the County languages page.
3. Estimate: `drush meck-canvas:batch-prepare --languages=all --dry-run`
   (pages, requests, tokens, estimated cost; writes nothing).
4. Pilot first: `drush meck-canvas:batch-prepare --languages=es,vi --nids=1,2,3`.
5. `drush meck-canvas:batch-prepare --languages=all` writes the job and
   prints its name; `drush meck-canvas:batch-submit <job>` starts it.
6. `drush meck-canvas:batch-status <job>` until every batch is `completed`
   (Azure aims for 24 hours), then `drush meck-canvas:batch-apply <job>`.
7. `drush meck-canvas:translate-now` for anything batch-apply queued.
8. Site text (menus, header, footer): `drush meck-canvas:translate-site`
   as before.

