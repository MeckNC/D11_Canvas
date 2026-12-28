# Mecklenburg County DXP (Drupal 11)

Snapshot of the Mecklenburg County Digital Experience Platform codebase, exported from Acquia Cloud IDE on 2026-11-24.

- Source branch: `d11-step1-baseline-20261121` (commit `c539b80b7e`)
- This repo has no history. Full history lives in Azure DevOps (`meck-tfs` / PI - Digital Experience Platform) and the Acquia Site Factory repo (`mecklenburgacsf`).

## Versions

| Component | Version |
|---|---|
| Drupal core | 11.4.14 |
| PHP | 8.3 (IDE ran 8.3.37) |
| Database | MySQL 8.0 (IDE ran Percona 8.0.46). Drupal 11 needs MySQL 8.0+ or MariaDB 10.6+ |
| Composer | 2.x (IDE ran 2.11.1) |
| Node.js | 22 (IDE ran 22.23.2). Only needed to rebuild theme assets |
| Web root | `docroot/` |
| Install profile | `mecklenburg` (`docroot/profiles/custom/mecklenburg`) |

## Changes made in this copy for Drupal 11

- **Install profile:** `mecklenburg.info.yml` declared `core_version_requirement: ^9 || ^10`, so Drupal 11 would refuse it for a new install. Now `^10 || ^11`.
- **Config re-exported:** `config/default` was 437 items behind the running site (319 missing, 73 changed, 45 removed). It is now a fresh export of the working 11.4.13 site.
- **`config/fresh-install` added:** items Config Ignore keeps out of `config/default` but a brand-new site needs (see below).
- **Credentials blanked:** SearchStax key values and update token (see Secrets).
- **Removed:** the meck theme's `node_modules` (over GitHub's 100 MB file limit) and 72 hidden IDE backup folders.

## What is in the repo

- `composer.json`, `composer.lock`: PHP dependencies. `vendor/`, `docroot/core`, `docroot/modules/contrib`, `docroot/themes/contrib` and `docroot/libraries` are committed; run `composer install` anyway to restore a few gitignored build files (for example in the `ai` and `ai_ckeditor` modules).
- `config/default`: the site's configuration (sync directory; `settings.php` points at `../config`).
- `config/fresh-install`: 81 items for new installs only: 77 block placements, `system.site`, `meck_search.*` and menu link overrides. (The 3 webforms, 33 webform option lists and 3 webform block placements were removed with Webform on 2026-11-25.) In this copy `system.site` sets the front page to `/user/login` and clears the 404 page, because the original targets (`/node/536`, `/404`) are content. **Never import this folder into a site that already has a database**: it would overwrite that site's blocks and site settings.
- `config/sites`, `config/site_type`, `config/envs`: Site Factory, site-type (publisher/subscriber) and per-environment config.
- `factory-hooks/`: settings includes (`post-settings-php/000-includes.php` is loaded by `docroot/sites/default/settings.php`; the name dates from Site Factory).
- `salt.txt`: the Drupal hash salt, read by Acquia's recommended settings. Keep this repo private.
- `docroot/modules/custom`: custom modules (43 `meck_*` modules are enabled).

### Config Ignore

Config Ignore (with export filtering) keeps these out of `config/default`: `acquia_connector.*`, `acquia_contenthub.admin_settings`, `block.*`, `cohesion_*`, the site-type split statuses, `core.menu.static_menu_link_overrides`, `meck_search.*`, `miniorange_*`, `oauth_*`, `shield.shield_enable`, `system.site`, `webform.webform.*`, `webform.webform_options.*`. A normal `drush config:import` leaves them alone on an existing site.

## Themes

| Theme | Location | Role | Base theme |
|---|---|---|---|
| `meck` | `docroot/themes/custom/meck` | Default front-end theme | `stable9` (core) |
| `meck_uswds` | `docroot/themes/custom/meck_uswds` | USWDS-based theme | `uswds` |
| `uswds` | `docroot/themes/contrib/uswds` | Base for `meck_uswds` | `classy` |
| `classy` | `docroot/themes/contrib/classy` | Base for `uswds` | `stable` |
| `stable` | `docroot/themes/contrib/stable` | Base for `classy` | none |
| `gin` | `docroot/themes/contrib/gin` | Admin theme | `claro` (core) |
| `claro`, `stable9` | `docroot/core/themes` | Core themes | |

`meck` also needs core's Components (single-directory components) module. Compiled assets are committed (`meck/dist`, `meck_uswds/assets`), so the themes work without Node.

## Not included

- The database and uploaded files (`docroot/sites/*/files`). Do not commit them: the database holds user accounts.
- `docroot/themes/custom/meck/node_modules` (recreate with `yarn install`).
- Secrets (next section).

## Secrets to set per environment

Set these once per environment in `/mnt/files/<group>.<env>/secrets.settings.php` (template: `docroot/sites/default/example.secrets.settings.php`). Every site on the environment reads that one file (`docroot/sites/settings/global.settings.php`), and its values win over each site's Keys and settings page. Do not commit them.

- SearchStax: the `key_value` of keys `searchstax_solr_connector_credentials` and `searchstax_analytics_credentials`, and `backend_config.connector_config.update_token` on `search_api.server.searchstax_studio_stage_server`. They are blank in this copy.
- Acquia Connector, Acquia Content Hub, OAuth and miniOrange SSO settings (kept out of git by Config Ignore).

## Move to another Acquia environment

### 1. Deploy the code

```bash
git clone https://github.com/MeckNC/D11.git && cd D11
git remote add acquia <the environment's Acquia git URL>
git push acquia main
```

Then deploy that branch to the environment in the Acquia Cloud UI. On the environment, run `composer install` only if your build process does not already.

### 2a. Copy of the existing site (database and files)

1. Import the database dump, for example `gunzip -c dump.sql.gz | drush sql:cli`, or use the Cloud UI database import.
2. Copy the files into the environment's files folder (for example with `rsync` or `acli push:files`).
3. Run:

```bash
drush deploy          # database updates, config import, cache rebuild, deploy hooks
drush user:login
```

Between environments of the same Acquia application, the Cloud UI can copy the database and files directly.

### 2b. Fresh install (no content)

Run `bash scripts/d11-fresh-install.sh` from the repo root. **It replaces the current database.** It installs the `mecklenburg` profile, sets the site UUID, enables themes and contrib/core modules first, imports `config/default`, then imports `config/fresh-install` with Config Ignore paused. Read the comments in the script for why each step is needed. Then log in with `drush user:login` (from `docroot/`).

(Site Factory is retired; new MEO sites are added in Acquia Cloud, see scripts/STAGING.md.)

After a fresh install:

- There is no content. Set the front page and 404 page again once pages exist (Configuration > Basic site settings).
- Placed custom blocks whose block content does not exist yet show as broken or missing until that content is created.
- Set the secrets above, then reindex search: `drush search-api:index`.

This was tested on an Acquia Cloud IDE (Acquia MEO) on 2026-11-24, and again on 2026-11-30 after the config splits and module removals (the script now leaves out config for split-only modules such as the Meck Historic Property display, imports the search index, facets and search views with Config Ignore off, and the fresh-install blocks no longer name Collapsiblock). `settings.php` falls back to MEO's `<group>-settings.common.inc` when the classic `<group>-settings.inc` is missing.

## Upgrade notes

Steps for environments that already run this codebase. Newest first.

### 2026-12-28: the Acquia CMS starter kit is gone

Common, Document and Image are removed. A site that still has them needs two
deploys, in this order:

1. The code at #189, then `drush updb -y` and `drush cr`. That keeps the
   Image and Document media types, their fields, image styles and layouts,
   and takes the three modules off the site. Never uninstall them the usual
   way: Drupal would delete the media types and the media.
2. The code after #189, without the modules.

### 2026-11-28 (PRs #133 to #140)

Deploy with **Turn on modules** ticked, then follow `scripts/STAGING.md` in
order: listing filters and parks (park import: list, then apply), the
historic property config, the hl.mecknc.gov import and the county GIS
details (list, then apply), the service index fields and the facility
archive. Highlights: Meck Listing Filter and Explorer, Meck Park, Meck
Property Page, Meck Global Alerts and Global Content, Font Awesome Pro with
the county's own icons, Meck Image Text Card 1.3.0, config splits per site
(no `drush cim` until one site is tried and signed off), and the Site
Factory leftovers removed. Make the Acquia deploy keys new first (see
`scripts/STAGING.md`, after the Acquia security incident). Pull requests are
tested on Stage as described in `scripts/STAGING.md` ("Testing a pull
request on Stage").

### 2026-11-25 (PRs #57 to #73)

**Code and packages**

| Package | Was | Now |
|---|---|---|
| Drupal core (with core-recommended, scaffold, project-message, core-dev) | 11.4.13 | 11.4.14 |
| drupal/field_group | 3.6.0 | 4.0.0 |
| drupal/geofield | 1.67.0 | 10.3.5 (the 8.x-1.x branch is no longer maintained) |
| drupal/search_api_solr | 4.x-dev snapshot | 4.4.0 stable (`^4.4@stable`) |
| drupal/webform | installed | removed (not used) |
| acquia_cms_event, acquia_cms_person, acquia_cms_place, telephone | installed | removed |

**Deploy**

```bash
composer install
drush updb -y        # meck_hero_search_update_10004 moves Hero search buttons saved with the old orange (#BF472D) to Light Orange
drush cim -y
drush cr
```

- **`composer install` may stop with "The .git directory is missing from .../docroot/modules/contrib/search_api_solr".** The old 4.x-dev build was installed from git. Delete that folder and run `composer install` again; it then installs 4.4.0 and applies `patches/search_api_solr-add-hash-field.patch`.
- **Search index:** `search_api.index.content` is now exported with `status: true`. Before, every config import disabled it ("Cannot search on a disabled index"). Never save the index or the Search API server form on the IDE or on stage: they point at the shared production SearchStax collection.
- **Stage reads the production SearchStax collection read-only** (`$meck_search_writable = FALSE` in `docroot/sites/settings/global.settings.php`). At cutover: set it to `TRUE`, deploy, run `drush search-api:index content` on each site, and stop indexing from D10.
- **SearchStax module stays on 1.12.0.** 1.13.0 and 1.14.0 conflict with Solarium 7, which every current Search API Solr needs. Update when 1.15 is released.
- **Predictive search:** keys per environment at `/admin/config/meck-components/keys` (the IDE and local use the Dev fields). The dictionary lives in SearchStax (Optimizations > Auto-Suggest); suggestions need at least 2 characters.
- **Fresh installs:** `config/fresh-install` no longer has Webform items (39 files); with Webform removed they would stop the import.
- **Footer menu (content, not config):** on www, run `drush php:script ../scripts/footer-menu.php` (from `docroot/`), then `drush cr`. It adds the Website Information, Getting Started and Assistance columns with the same links as www.mecknc.gov (not Employee Access, which D11 does not use). Safe to run again.

**Behavior changes editors may notice**

- Full width sections with any inner spacing now inset their content to the navigation bar gutter; inner spacing None stays edge to edge (meck_layouts 2.0.27).
- All search buttons (header, phone menu, search page, Hero search) are Light Orange #DF663D with black text (meck_uswds 1.0.61, meck_hero_search 1.5.1).
- Commissioner cards are one per row on phones.
- Every Meck custom module is listed under **Mecklenburg Components** on Extend.
- Public registration is set to administrators only (`user.settings: register: admin_only`).

## Local development (DDEV, optional)

`.ddev/config.yaml` still pins MariaDB 10.3 and Node 16, which are too old for Drupal 11. Update it first:

```bash
ddev config --database=mysql:8.0 --nodejs-version=22
ddev start
ddev composer install
```

Then follow 2a or 2b with `ddev drush`.

## Theme development

### meck (Yarn, webpack)

```bash
cd docroot/themes/custom/meck
yarn install
npm run build     # production build into dist/
npm run develop   # webpack watch
```

Other scripts: `npm run lint`, `npm run test`, `npm run format`.

### meck_uswds (npm, Sass)

```bash
cd docroot/themes/custom/meck_uswds
npm ci
npm run build     # compiles CSS and tokens, copies USWDS JS, images and fonts into assets/
```

## Notes

- Hidden IDE backup folders (names like `.something-backup-<timestamp>`) were removed and are ignored via `.gitignore`.
- The codebase was built for Acquia Site Factory (`acsf` modules, `meck_acsf`, `config/sites`, `factory-hooks/`). On a plain Acquia Cloud environment these stay enabled; the running IDE site already works with them outside Site Factory.
- Site Factory is retired. Its Azure DevOps pipelines, `scripts/azure/`, the `manual-deploy-*.sh` scripts (which ran `drush cim` on every site) and the Site Factory-only hooks (`factory-hooks/db-update`, `post-install`, `post-site-install`) are removed. Still to remove, in this order: uninstall `acsf`, `acsf_duplication`, `acsf_theme`, `acsf_variables` and `meck_acsf` on every site (`drush pmu`, Stage first), then drop `drupal/acsf`, `acquia/acsf-tools` and `acquia/drs-acsf` with Composer. Removing the code while those modules are on would break the sites.
- The repo root also holds working files from development (zip files, logs, `composer.json.pre-*` backups). Drupal does not use them.
