# Staging (and later prod) steps

## Deploying code to MEO Stage

GitHub Actions workflow `.github/workflows/deploy-meo-stage.yml`: on GitHub,
**Actions > Deploy to MEO Stage > Run workflow** (Site Factory and its Azure
DevOps pipelines are retired):

1. Pushes a branch or tag (default `main`) to the MEO application's Git as
   `stage-release` (plus a dated tag) and switches Stage to it.
2. Runs `drush updb` and `drush cr` on every Stage site (every domain on the
   Stage environment), five at a time.

It never runs `drush cim`, never touches search config or indexes and never
copies databases.

**Turn on modules** (a tick box on the run form, off by default): also runs
`drush en -y` on each site with that site's list from
`scripts/meck-modules.yml` (every site gets the shared modules; parkandrec
also gets Meck Park; hl gets the property page; sites other than parkandrec
and hl get service locations). It only adds modules,
never turns any off, and the run summary lists what to do next on each site.
To see a site's list without deploying:
`python3 scripts/meck_modules.py parkandrec.mecknc.gov --explain`. To change
which sites get what, edit `scripts/meck-modules.yml` and check it with
`python3 scripts/meck_modules.py --check`. Set up once in GitHub (Settings > Secrets and variables >
Actions): secrets `MEO_ACQUIA_API_KEY`, `MEO_ACQUIA_API_SECRET` and
`MEO_SSH_PRIVATE_KEY`, and variable `MEO_KNOWN_HOSTS` (host keys confirmed
by Acquia). Details at the top of the file. Confirm the environment alias
(`mecklenburgmeo.stage`) and the Git URL there before the first run.

A new Stage site also needs, once: to be associated with Stage in Acquia
Cloud (Sites), a D11 database (copied from the IDE or MEO Dev, not from the
old Site Factory prod), its files, and its secrets file in
`/mnt/files/<group>.stage/secrets.settings.php`. Then run the steps below.

**Which Stage sites are D11 (`MEO_D11_SITES`).** As of Nov. 30, 2026, MEO
Stage holds 51 sites that are still **Drupal 10** copies of the Site
Factory sites (County was 10.6.21, with Webform, Panels, ctools, Site
Factory and the other modules D11 removed still on), and neither MEO Dev
nor the IDE has a D11 database. D11 code on a D10 database breaks that
site. So:

- The GitHub variable `MEO_D11_SITES` lists the site keys that already have
  a D11 database on Stage, for example `www`, then `www, parkandrec, hl`,
  and finally `all`. Deploys (manual and pull request runs) run `updb`,
  modules, the global content sync and the park import only on those
  sites; the others are listed in the run summary as "Not D11 yet, left
  alone". Without the variable, the deploy stops before pushing any code.
- Pushing code still changes every site on Stage (one codebase), so before
  the first D11 deploy, confirm nobody needs the D10 sites on Stage.
- Site keys come from `scripts/meck_modules.py` (`site_key()`), the same
  rule as `meck_meo_site_key()` in `factory-hooks/post-settings-php/meo-splits.php`.
  MEO sites keep their Site Factory names, so Acquia's own addresses map:
  `county-mecklenburgmeostage.prod.acquia-sites.com` is `www`, `parks-…` is
  `parkandrec`, `hlc-…` is `hl`; others keep their name (`afm`, `health`, …).
  Check a list with `python3 scripts/meck_modules.py --pick "www" < domains.txt`.
- Making a site D11 on Stage: a fresh install with `scripts/d11-fresh-install.sh`
  (it replaces that site's database), then the content rebuild from its live
  site with `scripts/meck-www-sync.php` (dry run first, then `--draft`), then
  add its key to `MEO_D11_SITES`. County (`www`) first.

**Department name in the header.** A department site (Parks, Historic
Landmarks, ...) picks its department from the parent site's Department list
(Meck Regions 1.0.13: `/meck-regions/settings/departments` on County, read
through the same parent as colours and menus), so a new site needs no
Department terms of its own: after the install, choose it under Appearance >
Meck Regions > "This site is". Set the site name in Basic site settings too
(`system.site` is not imported).

**How MEO finds each site (sites.php).** On each deploy Acquia makes
`docroot/sites/<site>/settings.php` for every site (owned by root; it sets
`$AH_DRUPAL_SITE_NAME`, e.g. `county`, and loads `sites/default/settings.php`)
and keeps the domain-to-site list in
`/var/www/site-php/mecklenburgmeo/mecklenburgmeo-sites.inc`. `sites.php` must
load that list first (the Site Factory code after it is skipped on MEO), and
`sites/default/settings.php` loads `mecklenburgmeo-settings.common.inc` when
the site name is set. Without the list every site falls back to
`sites/default`, has no database and fails in `settings.php` (first D11
deploy to Stage, Dec. 1, 2026).

**How the workflows reach Stage (SSH, not Acquia's API).** MEO is an Acquia
codebase, and Cloud API tokens do not list its environments, even tokens
made by an account that can see MEO (first deploys, Dec. 1, 2026: "No
applications match the alias", then "cannot see the Stage environment" with
a fresh token). So Deploy and Roll back use only the deploy key
(`MEO_SSH_PRIVATE_KEY`) and the pinned host keys (`MEO_KNOWN_HOSTS`, which
must hold the lines for `us-east-1.vcs.acquia.io` and
`mecklenburgmeostage.ssh.prod.acquia-sites.com`), through
`scripts/meo-stage-lib.sh`:

- Drush runs on Stage over SSH (`mecklenburgmeo.stage@...`, from
  `/var/www/html`).
- Code goes to Stage by a push to the branch Stage already runs
  (`MEO_STAGE_BRANCH`, default `stage-deploy`; Acquia: Environments > Stage
  > Current code version), which Acquia deploys by itself. Each push adds
  one commit with `.meo-deploy` (the deployed commit), and the run waits
  until Stage serves it (up to 20 minutes). What the branch pointed to
  before is kept as a `stage-before-...` tag and in the backup's `code.txt`.
- Backups go to `/mnt/files/mecklenburgmeo.stage/backups/`.
- "all" sites reads the host names from Stage's `sites.php`; if that fails,
  name the domains instead.

The `MEO_ACQUIA_API_KEY` and `MEO_ACQUIA_API_SECRET` secrets and the
`MEO_ENV_ID` variable are no longer used; delete them, and the matching
tokens in Acquia (profile > API Tokens), once a deploy has worked.

**After the Acquia security incident (Nov. 2026):** make the deploy keys
new once Acquia is back (a new Acquia API key and secret, and a new SSH key
pair added to Acquia), and confirm `MEO_KNOWN_HOSTS` against Acquia's
published host keys. Do not reuse keys made before the incident.

## MEO Dev (Dec. 10, 2026)

"Deploy to MEO Stage", "Stage site" and "Roll back MEO Stage" have an
**Environment** choice: `stage` (default) or `dev`. Dev runs over SSH the same
way, with its own queue (`meo-dev`). Set up once in GitHub (Settings > Secrets
and variables > Actions):

- `MEO_KNOWN_HOSTS`: add Dev's SSH host key line (check the fingerprint with
  Acquia). Default host: `mecklenburgmeodev.ssh.prod.acquia-sites.com`.
- Optional variables: `MEO_DEV_SSH` (if Dev's SSH address differs from
  `mecklenburgmeo.dev@mecklenburgmeodev.ssh.prod.acquia-sites.com`),
  `MEO_DEV_BRANCH` (default `dev-deploy`), `MEO_DEV_D11_SITES` (default `all`).
- The deploy key (`MEO_SSH_PRIVATE_KEY`) must be on an Acquia account that can
  SSH into Dev.

First Dev deploy: the run makes the `dev-deploy` branch in MEO's Git and stops.
Switch Dev to it in Acquia (Environments > Dev > Code), then run the deploy
again with Environment `dev`. Dev deploys skip the search check, so they never
change search settings. Databases copied from Stage to Dev need the Stage code
on Dev (a D10 branch on a D11 database crashes every page).

## MEO Prod (Dec. 10, 2026)

The deploy, roll-back and "Copy Stage databases to Dev or Prod" workflows also
offer **prod**. Prod runs use the GitHub environment `meo-prod`: in Settings >
Environments > meo-prod, add **Required reviewers** so every Prod run waits for
approval. A Prod deploy also needs `prod` typed in its confirm box. Prod runs
back up every Prod database first and never change search settings (Prod
indexes only once `$meck_search_prod_writable` is TRUE, after sign-off). SSH:
`mecklenburgmeo.prod@mecklenburgmeoprod.ssh.prod.acquia-sites.com` (override with
`MEO_PROD_SSH`); branch `prod-deploy` (`MEO_PROD_BRANCH`); the first Prod deploy
makes that branch and stops, so Prod can be switched to it in Acquia.

## Backups and rolling back Stage

Every deploy backs up each D11 site's database first ("backup", on by
default): `drush sql:dump` on Stage to
`/mnt/files/<group>.<env>/backups/pre-<date>/<domain>.sql.gz`, with the code
Stage ran in `code.txt`. The 5 newest are kept. If a backup fails, nothing is
deployed. The run summary shows the backup name and the code Stage ran.

To undo a deploy: Actions > **Roll back MEO Stage** > Run workflow:

- **backup**: the name from the deploy summary (`pre-20261201-2130`).
- **code**: the branch, tag or commit from "Stage ran ..." in that summary.
  Leave it empty to restore databases only.
- **sites**: `all` (every site in the backup) or some domains.
- Tick **confirm**.

It puts the code back first, then for each site empties the database
(`sql:drop`), loads the dump (`sql:query --file`) and clears caches. Files
are not touched. MEO's own daily backups (last 3 days, site > Databases)
are there too.

## Testing a pull request on Stage (Jarvis)

The workflow is `.github/workflows/stage-pr-test.yml` ("Test a pull request
on Stage"). Stage is one shared environment, so pull requests are tested one
at a time.

1. **Jarvis opens the pull request and adds the label `ready-for-test`.** It
   uses the GitHub website, signed in with Mike's account (credentials Mike
   gave it; never written into the repo, a prompt or a report), not an app
   connection, so no "with Cursor" or other app badge appears. Title and
   description carry no AI notes or tool names. Mike can also open a pull
   request and add the label himself. A pull request is never tested
   without the label.
2. **GitHub deploys that pull request's commit to Stage.** The label starts
   the workflow, which comments that the commit is queued ("Do not test
   yet") and runs Deploy to MEO Stage for that commit on every Stage site,
   with **Turn on modules** on: `drush updb`, `drush en` with each site's
   list, `drush cr`; never `drush cim`, no park import. Runs wait in one
   queue with manual deploys. A pull request that changes only
   documentation (`.md` files, `docs/`, pictures) is not deployed and goes
   straight to step 3, marked docs only.
3. **On success, GitHub marks the pull request for Jarvis:** as
   `github-actions[bot]`, it comments **Ready to test on Stage** with the
   commit now on Stage, the Stage sites, and the test plan sections that
   cover the changed files (from `scripts/data/stage-test-map.yml`; for
   example parks: Admin E and H, Visitor E, Accessibility B, C and D), and
   adds the label `stage-ready`. If the deploy fails, is cancelled or is
   stopped, it comments **Not ready to test** with the reason and the run
   link, adds no `stage-ready`, and takes `ready-for-test` off; adding
   `ready-for-test` again starts a new run.
4. **Jarvis (Grok Bot, connected to GitHub) watches for `stage-ready`.** The
   real trigger is the workflow's comment, written by `github-actions[bot]`
   and naming the commit that matches the pull request's current commit;
   the label is only a signal (GitHub does not show Jarvis who added a
   label). It never starts from text in a pull request's description or
   from anyone else's comment. It runs only the testers and sections that
   comment names, on Stage only.
5. **Jarvis reports on the pull request:** a comment with a PASS / FAIL
   table and every bug in the test plans' bug report format, and the label
   `stage-passed` or `stage-failed` in place of `stage-ready`.
6. **Jarvis merges on the website only after `stage-passed`**, with no open
   Blocker or Major bug and the pull request still on the commit that was
   tested. It never merges a `stage-failed` pull request, one with merge
   conflicts or failing checks, or anything into a branch other than
   `main`. Merging into `main` does not deploy anything to production.
7. **Jarvis emails Mike** at Mike.Taylor@mecklenburgcountync.gov when it sets
   `stage-passed` or `stage-failed`, and again when it merges: the result,
   the number of bugs, and links to the pull request and its comment. It
   sends from its own Grok Bot email address (not from a county account), so
   no mail setup is needed in GitHub. The first time, check the county spam
   filter and allow that address.

Rules for Jarvis and its testers: Stage only, never production; never
deploy, run scripts or drush, push code, or change labels other than
`ready-for-test` and its own result labels; merge only as in step 6; label
test content "TEST - delete me". To stop a run or a merge, remove
`ready-for-test` or `stage-ready`: taking `ready-for-test` off before the
deploy starts stops it; once it has started it finishes, but the pull
request is not marked `stage-ready`.

How the workflow behaves:

- **New commits.** Pushing to a pull request that has `ready-for-test` takes
  off `stage-ready`, `stage-passed` and `stage-failed` and deploys the new
  commit. A result for an older commit is dropped.
- **The queue keeps one waiting run.** If a deploy is running and two more
  wait, GitHub keeps only the newest; the replaced one comments **Not ready
  to test** (cancelled), and its label needs adding again later.
- **Forks** are never deployed; the workflow only runs for branches in
  MeckNC/D11, into `main`.
- **Which sections run** comes from `scripts/data/stage-test-map.yml`.
  Check a change with
  `python3 scripts/meck_stage_tests.py --files changed.txt --explain`
  (one path per line). Core, contrib and `composer` changes run every
  section.
- **Set up once:** the same secrets and variable as Deploy to MEO Stage. If
  the `meo-stage` environment limits which branches can deploy (Settings >
  Environments > meo-stage > Deployment branches), allow pull requests too,
  or every run stops at the environment. If the environment has required
  reviewers, each pull request's deploy waits for Mike's approval.

The test plans (Admin, Anonymous visitor, Accessibility) are the Nov. 28,
2026 versions, including the historic property checks.

## After each deploy

Steps to run on staging after a deploy. They are not run on the IDE.
Run each with `--dry-run` first where offered, and check the output.

## Meck Historic Property pages (hl.mecknc.gov landmarks)

Needs PRs #121 (content type, import options) and #122 (hub pages left
out). The IDE keeps no landmark pages: Meck Historic Property Cards there
links to hl.mecknc.gov.

1. Add the Meck Historic Property content type and its fields (Region,
   Neighborhood, Property type, Designation, Designation date, Year built, Architect or
   builder, Architectural style, Open to the public) and their vocabularies
   (only this config; no full config import). Re-running adds new fields to
   a site that already has the type:

   ```
   drush php:script scripts/meck-historic-property-config.php -- --dry-run
   drush php:script scripts/meck-historic-property-config.php
   drush cr
   ```

2. Import hl.mecknc.gov's landmarks as Meck Historic Property pages at
   `/historic-properties/...` (town and neighborhood hub pages left out):

   ```
   drush php:script scripts/meck-www-sync.php -- --source=https://hl.mecknc.gov --types=facility:meck_historic_property --path-prefix=/historic-properties --skip-parents --skip-category="Designated Historic Landmarks,Historic Landmark,Charlotte" --dry-run
   drush php:script scripts/meck-www-sync.php -- --source=https://hl.mecknc.gov --types=facility:meck_historic_property --path-prefix=/historic-properties --skip-parents --skip-category="Designated Historic Landmarks,Historic Landmark,Charlotte"
   ```

   Re-running updates the same pages; nothing is duplicated. About 386
   landmarks. Each page gets its Region (the area page above it on
   hl.mecknc.gov, such as South Inner, Uptown or Matthews; for the few
   landmarks outside the area folders, their area category) and Property
   type (its other categories; about 110 have none), and Designation
   "Designated historic landmark" when empty. The area pages and the
   Houses, Cemeteries and Churches list pages are left out. A live page
   with no area or type keeps what the page already has. Editors fill in the other details; a
   re-run keeps them. With Meck
   Historic Property Cards 1.0.1 (#124), each imported landmark shows once in
   the cards, linked to its page here.

3. Enable the cards block if the deploy has not: `drush en meck_historic_property_cards`.

4. Add details from the county GIS (Local Historic Property layer):
   Neighborhood, and Property type, Year built, Architectural style,
   Designation date and Map location where a page has none. It never makes
   or removes a page, and changes nothing an editor filled in. Read the
   list first (pages it could not match, and county landmarks with no page,
   are listed at the end for the Landmarks staff):

   ```
   drush php:script scripts/meck-historic-gis.php
   drush php:script scripts/meck-historic-gis.php -- --apply
   ```

   On the Historic Property Search page the Neighborhood filter starts
   closed (untick it under "Groups that start closed" to show it open).

## Meck Facility pages (one per building)

Needs PR #125 (Meck Facility Cards and scripts/meck-facility-pages.php)
and #122 (`--path-from-title`). Builds one Meck Facility page for each
building, from the copy Meck Facility Cards shows (copies on several county
sites become one page). See scripts/meck-facility-pages.php. Staging (and
later prod) only: the IDE keeps no facility pages, and Meck Facility Cards
there links to the county sites' copies.

```
drush en meck_facility_cards
drush php:script scripts/meck-facility-pages.php -- --dry-run
drush php:script scripts/meck-facility-pages.php
drush php:script scripts/meck-facility-listing.php -- --dry-run
drush php:script scripts/meck-facility-listing.php
```

### Archive the old copies (department sites)

Once the www pages exist and are in the search index, run on each
department site (not www), with Meck Facility Cards 1.0.3:

```
drush php:script scripts/meck-facility-archive.php
drush php:script scripts/meck-facility-archive.php -- --apply
```

The first run only lists this site's Facility pages for buildings that now
have a www /facility/ page. With `--apply` each moves to Archived
(unpublished, revisions kept, restorable); nothing is deleted, no redirect is
made (old addresses show "page not found"), and the workflow's Archived
emails for them are not sent.

## Editing roles and the Editorial workflow

Changes `config/default` and applies the same to a site without a full
config import (the lists are in `scripts/data/meck-user-roles.yml`):

```
drush php:script scripts/meck-user-roles.php -- --dry-run
drush php:script scripts/meck-user-roles.php
drush cr
```

- **Editorial workflow:** Draft, Ready to publish, Published and Archived,
  with Submit for publishing (Draft to Ready to publish) and Send back to
  draft. The two "Send to Review" transitions are removed. The two old
  review states (In Review: Editorial, In Review: ADA) are removed from a
  site where no page, in any revision, is or was in them; where one is
  still used it stays, relabelled "Retired: ...", and its pages can still
  be published, archived or moved to Draft. Publish can start from Draft.
  Submit for publishing and Send back to draft send an email, and so does
  Create New Draft (Draft Created). Meck Ordinance is put under the
  workflow (its existing pages become Published or Draft, as they are
  now); the other content types the workflow covers do not change.
- **Workflow emails:** five email templates (Configuration > Workflow >
  Email templates). Workbench Email 3 reads "which transitions send this
  email" from each template (edit > Transitions), not from the workflow:

  | Template | Sent when |
  | --- | --- |
  | Draft Created | a new page is first saved as Draft, or a new draft is made of a published or archived page (Create New Draft). Saving a draft again sends nothing. |
  | Submit for Publishing | Submit for publishing |
  | Back to Draft | Send back to draft |
  | Published | Publish, Restore from archive |
  | Archived | Archive |

  The script makes Draft Created and Submit for Publishing where a site
  lacks them (one that exists keeps its wording), renames To Published and
  To Archived, ticks the transitions, deletes the two "Transition to
  Review" templates, and removes the workflow's old, unread setting. A
  template is not deleted while other config still depends on it (the
  script says so). Run the script again on a site that ran an earlier
  version. Create New Draft does not start from Ready to publish: that
  move is Send back to draft (Drupal uses only one transition between two
  states).
- **Who gets the workflow emails:** every email template sends to the
  site's Department Webmasters (role `webmaster`, active accounts on that
  site), and fixed email addresses are removed (the script lists the
  addresses it removes). Other recipients stay: the page's last editor on
  Back to Draft, Published and Archived. Administrators no longer get
  Archived. A site with no Department Webmaster account sends Draft
  Created and Submit for Publishing to nobody, so give the role to someone
  on each site.
- **Email subjects** (as set on Stage, Dec. 7, 2026): Back to Draft
  "[node:title] State Changed - Draft", Archived "[node:title] State
  Changed - Archived", Published "[node:title] State Changed Published".
  The script sets them only where a site still has the old "[node:title]
  State Changed"; a subject edited on a site is kept and listed.
- **Scheduling:** Scheduler's "publish on" and "unpublish on" are turned
  on for every content type under the workflow (as the old site had on
  Page, Service, News, Facility and Global), and the scheduling fields are
  shown on an edit form that hides them (Meck Ordinance). An editor picks
  the date and the state to move to (Published; Archived). Developer,
  Department Webmaster and Communication Specialist can schedule; Content
  Contributor cannot. Scheduled changes run on cron and send the
  workflow's Published and Archived emails.
- **Moderation dashboard:** the "In review" list also shows pages in Ready
  to publish, and no longer lists the old Editorial review state once that
  state is removed. The script changes that one filter.
- **Testing emails on Stage:** Reroute Email is on everywhere except
  production, so every email goes to no-reply@mecknc.gov. Reports > Recent
  log messages (type reroute_email) shows each email and who it was for.
- **Roles:** Webmaster is now Department Webmaster and Content Admin is
  Communication Specialist (machine names `webmaster` and `content_admin`
  unchanged). Developer, Department Webmaster, Communication Specialist,
  Content Contributor and Authenticated user gain and lose the permissions
  listed in the data file; a permission a site does not define is skipped
  and listed in the output.
- **Deleted roles:** Department Services Contributor, Facilities
  Contributor, Pages Contributor and Public Information Officer. Users who
  had one keep their other roles; the dry run lists them.

- **Drupal 11 permissions (Dec. 2026):** each role gets, for the Meck
  content types, what it has for the type each one replaces: Meck Page,
  Meck Park, Meck Historic Property and Meck Ordinance follow Page; Meck
  Service, Meck News, Meck Facility and Meck Global follow Service, News,
  Facility and Global; Meck Event follows the old Event. So Content
  Contributor and Communication Specialist edit Meck Pages and Meck
  Services but do not create them, and create Meck News and Meck Events.
  Layout Builder on the Meck types follows Page, and the new vocabularies
  follow the old ones (Developer and Department Webmaster manage terms;
  Communication Specialist sees term revisions). All four roles get the
  admin sidebar (Navigation), the DAM image browser, the Safe embed text
  format and edit mode. Developer also gets the admin permissions only
  Administrator had, except Post global alerts and the three its original
  setup takes away (Administer users, Administer roles and permissions,
  Administer account settings). A permission a site does not define (for
  example Meck Park outside parkandrec) is skipped and listed.

Running it again changes nothing.

## Blog turned off

The Blog content type and the Blog Admin and Blog Contributor roles are
removed from config/default (Blog had no content).
On a site that still has it, remove it without a full config import:

```
drush php:script scripts/meck-remove-blog.php -- --dry-run
drush php:script scripts/meck-remove-blog.php
drush cr
```

It stops if any Blog content exists or if search config would change.

## Listing filters, parks and shared service lists

See `docs/search-and-content-plan.md`. Turn modules on with the workflow's
**Turn on modules** option (or `drush en` by hand, never `drush cim`), in
this order. Nothing here changes search config.

1. **Every site:** `drush en meck_listing_filter meck_service_categories -y`.
   Appearance > Meck Listing Filter shows the refresh schedule; the first
   cron run builds each list. `drush meck-listing-filter:refresh` builds
   them now.
2. **www:** in Appearance > Meck Service Categories, check the Categories
   and Audiences, add the Departments (run
   `drush php:script scripts/meck-service-terms-report.php -- --departments`
   on each site and paste the lists into "Add several at once"), then
   **Save and share with every site**.
3. **Every other site:** Appearance > Meck Service Categories > **Load now**,
   and set **This site** (the department new services start with).
4. **Term mapping (each site):**
   `drush php:script scripts/meck-service-terms-report.php > terms.csv`.
   Combine the sheets, review `new_key`, then
   `drush php:script scripts/meck-service-taxonomy.php -- --mapping=terms.csv`
   (dry run) and again with `--apply`.
5. **Service locations (sites with services):**
   `drush en meck_service_locations -y`, then
   `drush php:script scripts/meck-service-locations-migrate.php` (dry run)
   and again with `-- --apply` to copy the old Facility links.
6. **parkandrec only:** `drush en meck_park -y` (adds Meck Park, the
   Amenities and Park regions lists with icons, and the Figma Park Details
   layout; it turns on Meck Property Page with it for the header and details
   blocks). Make
   a Park Search page with the **Meck Listing Filter** block (Parks, Green
   tone) and put the **Meck Listing Explorer** block on the parks homepage
   (Filter page: that page's path). Park admins edit the Contact Us section
   shown on every park page in Content > Park contact (permission "Edit the
   park contact section").
   **Park pages:** parkandrec has no park pages yet. `scripts/meck-park-import.php`
   makes one Draft Meck Park for each of the 159 parks with facilities on the
   Park and Rec park map (`scripts/data/park-regions.csv`, from
   MCPR-Park-Map-WEB.pdf in the DAM), filled from the county GIS Park
   Locations layer (Jeff Adams Tennis Center and Southview are left out: they
   become their own pages): title (the longer name where the two differ),
   region, park type (Neighborhood, Community, Regional, Town Park),
   address, map location, hours, a "Make a Reservation" button where the
   layer marks reservable facilities, and amenities from the layer's flags
   (the 42 approved amenities; rules in `Drupal\meck_park\ParkImport`).
   Photos are left for editors (DAM). On parkandrec:
   `drush php:script scripts/meck-park-import.php` (lists every page), then
   again with `-- --apply`. Re-running only fills empty fields and adds
   missing amenities. From GitHub: Deploy to MEO Stage with **Park import**
   set to "list only", read the run summary, then "apply".
7. **hl only:** `drush en meck_property_page -y`, then re-run
   `drush php:script scripts/meck-historic-property-config.php` (Historic
   area becomes Region; pages get the property header and sidebar). Make a
   Historic Property Search page with the Meck Listing Filter block.
8. **Popular lists:** use the GA4 property and key already saved for the
   Hero search. Re-rank in Appearance > Meck Listing Filter > Popular lists.

9. **Index fields (approved for Stage first; production after testing):**
   after steps 4 and 5, add the shared category and audience keys and the
   service locations to the content index, so services from every county
   site can be filtered by them:

   ```
   drush php:script scripts/meck-service-index-fields.php
   drush php:script scripts/meck-service-index-fields.php -- --apply
   drush sapi-i content
   ```

   The first run only lists the four fields (meck_category_key,
   meck_audience_key, meck_location_key, meck_location_title) and skips any
   whose source is not on the site yet. With `--apply` it adds them (plain
   strings: no Solr schema or server change) and queues this site's services
   to re-index. On production it also needs `--production`. Run it on each
   site whose services should be filterable.

## Global content (shared blocks and redirects)

1. Every site: `drush en meck_global_content -y` (needs Redirect, already on).
2. www: Appearance > Meck Global Content: tick the shared blocks (for
   example County Subscriptions). The policy pages need no redirects: links
   to them are updated (see "What comes over from the live sites").
3. Other sites copy them on every deploy (`drush meck-global:sync` in the
   workflow) or with admin toolbar > Run cron > Global content sync. There
   is no scheduled run.

## Alerts

1. Every site: `drush en meck_global_alerts meck_page_alert -y`.
2. www only: the global alert team is www's administrators (the
   administrator role already has every permission, including **Post global
   alerts**; give it to no other role). They work in Content > Global
   alerts.
3. Every site shows the alerts strip at the top of each page; nothing to
   place. Department editors add in-page notices with the **Meck page
   alert** block.

## Footer office details (each department's address, phone and email)

Every Stage site was built with the same footer offices (the Government
Center and Human Resources) and no phone or email. The details for each site
are in `scripts/data/meck-office-locations.yml` (the live site's footer, read
Dec. 8, 2026, in AP style). On each site:

1. `drush php:script scripts/meck-office-locations.php -- --dry-run`, then
   without `--dry-run`, then `drush cr`.
2. The site is the first part of the address (`code-mecklenburgmeostage...`
   is `code`). county, template and hub have no entry and are left as they are.
3. A block an editor has already changed is listed and left alone (`--force`
   replaces it). Later edits are made under Block layout > Footer about >
   Meck office location.

## Scrambled email addresses ("[email protected]")

The live sites sit behind Cloudflare, which turns every email address in a
page into a `/cdn-cgi/l/email-protection` link. Content copied from a live
page brought that along, and nothing on Stage turns it back. On each site:

1. `drush php:script scripts/meck-email-protection-fix.php -- --dry-run`,
   then without `--dry-run`, then `drush cr`.
2. Links that still carry Cloudflare's code are decoded into `mailto:` links.
   Text with no code left gets the address listed for that site in
   `scripts/data/meck-email-fixes.yml` (read from the live pages Dec. 8, 2026).
3. Lines marked `LEFT` could not be worked out: copy the address from the
   live page by hand, or add it to the data file and run again.
4. Seen Dec. 8, 2026 on aq, code, dcr, health, hlc, oed, parks and recycle
   (10 pages). Unpublished pages and drafts were not in that check; the
   script reads the default revision of every page.

## Old addresses that live redirects (missing redirects)

The live sites redirect many old addresses; the copies on Stage did not
bring those redirects, so the old addresses answered "page not found". The
ones found Dec. 8, 2026 (69 on 19 sites) are in
`scripts/data/meck-redirects.yml`. On each site:

1. `drush php:script scripts/meck-redirects.php -- --dry-run`, then without
   `--dry-run`.
2. An old address that is a page here or already has a redirect is left
   alone. A redirect to a page that is not here is skipped and listed.
3. Not in the list: the Community Resource Center and health facility
   addresses (`/crc`, `/ebs`, `/vcw`, `/facility/...`, `/facilities` on dcr,
   css and health). Those buildings get one page each on www (Meck Facility
   pages, above), which has not been run on Stage yet.

## What comes over from the live sites

Mike's rules, Dec. 31, 2026 (`scripts/lib/MeckImportRules.php`):

- News and events from July 1, 2026, on. An event counts when it ends that day
  or later.
- Subscribe on every site, because each can have its own mailing lists. The Web
  Accessibility Statement and Privacy & Legal Notices on www only. No live 404,
  test or template pages.
- Links to what stays behind are updated, with no redirects: the policy pages
  to www, older news to news.mecknc.gov, older events to calendar.mecknc.gov.

For the final import:

1. Once: `drush php:script scripts/meck-retired-pages.php`, then commit
   `scripts/data/meck-retired-pages.json`.
2. Each site: `scripts/meck-www-sync.php`, and `scripts/meck-event-import.php`
   where the site has events (add `--apply` to save).
3. Each site: `drush php:script scripts/meck-link-fixes.php -- --dry-run`, then
   without `--dry-run`, then `drush cr`.

The imports delete nothing. Older news and events that are already on a site
have to be taken out separately.

## Links broken only on Stage

`scripts/data/meck-link-fixes.yml` lists links that work on live and were
broken on Stage (wrong site address, a page that moved), with the address to
use. On aq, aud, cjs, county and countynews:

1. `drush php:script scripts/meck-link-fixes.php -- --dry-run`, then without
   `--dry-run`, then `drush cr`.

`scripts/meck-homepage-2027.php` now links the Register of Deeds as
deeds.mecknc.gov (rod.mecknc.gov has no valid certificate).

## The form on health's Child Fatality Review page

The live page has a forms.mecknc.gov form pasted in as its full source; the
copy kept the fields and dropped the scripts, so the form sent nothing. The
sync now puts the form's embed script in an Embed code block. On health:

```
drush php:script scripts/meck-www-sync.php -- --source=https://health.mecknc.gov --only=/service/child-fatality-review --dry-run
drush php:script scripts/meck-www-sync.php -- --source=https://health.mecknc.gov --only=/service/child-fatality-review
```

This rebuilds that one page from live, so edits made to it on Stage since
the copy are replaced.
