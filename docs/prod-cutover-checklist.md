# D11 production cutover checklist (MEO Prod)

Written Dec. 3, 2026, from the Stage work; updated Dec. 6. Nothing here has
been done on Prod. Rules that still apply: no ACSF; no full `drush cim` without
sign-off; never write to production SearchStax without sign-off; no secrets in
the repo.

Kept in two places with the same text: the D11 Claude project
(`claude/d11-prod-cutover-checklist.md`) and this repository
(`docs/prod-cutover-checklist.md`). Change both together.

## 0. Approval and access
- [x] Stage access extended one week (granted Dec. 4): through Fri Dec. 11.
- [ ] Prod authority grant for the cutover window (expected the week of Dec. 7).
- [ ] Agree the date, the content freeze window and the rollback plan.

## 1. Search (biggest risk)
- [x] **Prod index is read-only until sign-off** (PR #306, Dec. 5):
      `$meck_search_prod_writable = FALSE` in `docroot/sites/settings/global.settings.php`.
      While FALSE, D11 Prod searches the production SearchStax collection
      (`mecklenburgmeoprod-8118`) but never indexes, deletes or clears there, even with a
      write token, so it cannot overwrite D10's items.
- [ ] **Sign-off, then the switch, in this order:**
      1. Stop D10 production indexing.
      2. Set `$meck_search_prod_writable = TRUE`, merge, deploy to Prod.
      3. Run `bash /var/www/html/scripts/meo-reindex-all.sh &>> /shared/logs/meo-reindex.log`
         on Prod (County News, Calendar and County first).
      4. Check the deploy summary's "Search" section (`scripts/meck-search-check.php`).
- [ ] New Prod write token after the Acquia incident (coordinate rotation with the D10 owner).
- [ ] After the re-index, cron keeps every site's index current (every 30 min).

## 2. Content
- [ ] Content freeze on the live D10 sites, or a final www-sync (`--new-only`) just before cutover.
- [ ] Check each site's content against live. (Dec. 4: Stage has 640 service pages
      across all sites vs 617 in production search, so services are not short.)
- [ ] Calendar: 63 upcoming events imported Dec. 4 (`scripts/meck-event-import.php`);
      run it again (`--apply`, updates by UUID) just before cutover for new events.
- [ ] Only news and events from July 1, 2026, on (Mike, Dec. 31). Take out the older ones
      already on Stage, then update links (`scripts/STAGING.md`, "What comes over from
      the live sites"). Keep a full backup of the live sites first.
- [ ] Department Subscriptions: ask each department for its own mailing lists.
- [x] Unsaved County Layout Builder drafts: nodes 1 and 25 deleted, node 9 (Department
      Directory) published (Dec. 5, Mike's call).
- [ ] Remove Stage-only test content.
- [x] 24 missing pages imported Dec. 4 (CIT resources, County News, PI Top Stories,
      Health, Parks Contact, County Brand Guidelines), plus County /weather.
- [x] BOCC /arthur-griffin, Budget /about and Tax /tax-foreclosure-properties built from
      the Wayback Machine, because they crash on live (Dec. 4). `meck-www-sync.php
      --wayback` (PR #289) does this for any page that answers 5xx. Budget /about is the
      June 2023 snapshot; its buttons were brought up to date Dec. 5 (FY2027 adopted
      budget, /services/community-service-grants, /budget-engagement).
- [x] Health /service/hiv-sti-community-services-advocate (health node 1196) rebuilt and
      published on Stage. The live crashes don't need diagnosing: D11 replaces that code.
- [ ] Hand-finish: widgets on Parks Contact, County Weather, and Health's art and Kratom pages.
- [x] **County News departments** (Dec. 5): all 868 County News stories on Stage have
      their departments (reviewed with Mike; countywide stories have none). They're copied
      with the countynews database. Stories added on live after Dec. 5 need tagging.
- [ ] **Page tidy-up** (Dec. 5): dry run of 1,603 pages on Stage (hidden Cloudflare emails
      restored, bold lines to headings, heading levels, spacing, one-sided columns) is with
      Mike for approval (`page-tidy-dry-run.xlsx`, emailed Dec. 5). Apply on Stage before the
      database copy; 8 email addresses had nothing left to decode and need a person.

## 2a. Shared terms (replaces Content Hub) — on Stage Dec. 5
- [x] **Meck Shared Terms** (PRs #303–#305) on all 48 sites: Department, Service type,
      Program type, Age group, News category and Events category are made **on County
      only**. County publishes `/meck-shared-terms.json`; every other site matches it by ID
      on cron (at most every 10 minutes; an unchanged list is a small 304), and its copies
      are read-only. Status and **Load now**: Configuration › Meck Components › Shared terms.
      Every deploy also runs `drush meck-shared-terms:sync`.
- [x] Stage is in step: 0 clashes on every site. County's five duplicate service types
      were unpublished after its 10 service pages moved to the shared terms (Dec. 5).
      County holds 50 news and 65 event categories (every site's, merged by name).
- [x] Department list: Community Resources and CFAS are children of Social Services
      (tagging either adds Social Services), and the program sub-departments are on every
      site, through the shared terms.
- [ ] Prod: works the same once the databases are copied. Sites find County through the
      Meck Regions parent site (`www.mecknc.gov` on Prod), so check County Prod is the
      parent (section 3) and that `/meck-shared-terms.json` answers on County Prod.
      Shield (Dev) lets the feed through.
- [ ] **Department term links point at Stage** (Mike, Dec. 7): the 34 Department terms'
      Department URL (`field_department_url`) were changed from `https://<dept>.mecknc.gov…`
      to `https://<site>-mecklenburgmeostage.prod.acquia-sites.com…` (path kept). On Prod set
      them back to the production addresses (e.g. airquality, afm, code, eh, gis, hhs,
      conserve, budget, strategy, tax, wipeoutwaste, stormwater, bocc, bocc/Clerk, vote,
      css, mgr, cfas, cjs, dcr, dss, fin, hl, hr, it, audit, luesa, med, oed, aty,
      parkandrec, health, pi, deeds `.mecknc.gov`), on County; the shared-terms sync carries
      them to the other sites. Fire Marshal, County Assessor and Tax Collector were left
      on their production links (no Stage site).
- [ ] **Facility term links point at Stage** (found Dec. 14 by the internal-links audit):
      75 facility terms on County have a Facility page (`field_facility_page`) on Stage,
      `https://<site>-mecklenburgmeostage.prod.acquia-sites.com/…`: 58 on parks, 9 on recycle
      and 8 on afm. On Prod set them to the production addresses (`parkandrec.mecknc.gov`,
      `wipeoutwaste.mecknc.gov`, `afm.mecknc.gov`, path kept), on County; the shared-terms
      sync carries them to the other sites. Check: no County term should hold
      `mecklenburgmeostage` (`scripts/meck-internal-links.php` leaves terms alone).
- [x] Department pages showing County News stories and Calendar events for their department:
      the Department filter on the Meck News and Events listings (PR #308, Dec. 5).

## 2b. News, events and listings (Figma) — Dec. 6
- [x] **Event page** (Meck Event page 1.1.x, Dec. 4–5): banner (H1, date and time, Sign Up,
      Add to Calendar, Join Online, Share), info and locations, contacts, future dates and
      series, related events. It's the Meck Event default; every Calendar event uses it.
- [x] **News page** (Meck News page 1.4.x, PRs #320–#322, Dec. 6): title band (H1, date, up
      to three buttons, Share as on events), "News" breadcrumb, story text with the featured
      image, photo gallery. It's the Meck News default on every site.
- [ ] **Move news stories onto it**: all 1,179 stories still carry the layout copied from the
      old sites (no title block; two lost their text after an embedded video). Dry run with
      Mike for approval (`news-layout-switch-dry-run.xlsx`, Dec. 6): 1,162 switch, 17 need a
      person. Apply on Stage before the database copy.
- [x] **Listing search row and cards** (PRs #314–#317): keywords, Search and Sort by in one
      row, results count, list cards; on County /news and /calendar (Dec. 6) and the
      Calendar home page.
- [x] **Page H1 fallback** (meck_layouts 2.0.35, PR #318): a public page with no H1 gets
      its title as the H1.
- [x] **Site search through SearchStax Site Search** on every site (PR #418, Dec. 6).
      Ranking, synonyms, promotions and spellcheck are set in the Site Search app. The
      SearchStax analytics key was empty on the sites checked (County, Health, Tax).
- [x] Front pages that were `/user/login`: countynews (News), tax (/home2), dcr (/home2),
      mgr (/homepage) fixed on Stage Dec. 6 (copied with the databases). hub is internal.
- [ ] Grok usability and accessibility issues: GitHub issues #322–#417, labelled
      `fixed-on-stage`, `code`, `content`, `vendor-config`, `needs-decision`.

## 3. Keys
- [x] Stage's `secrets.settings.php` holds County's 23 keys in a
      `// BEGIN meck_keys … // END meck_keys` block (Dec. 4); every Stage site reads them.
- [x] Leftover search tokens removed from the 47 other sites' databases (Dec. 4);
      County's database keeps its 23 as a backup.
- [x] **County is the parent site for keys** (meck_keys 1.3.0, PR #287, Dec. 4). Keys and
      settings is editable only on County. A save there goes to
      `/mnt/files/<group>.<env>/meck-keys.platform.json`, which every site reads and which
      wins over `secrets.settings.php`. Every other site's page is read-only.
- [ ] Copy the meck_keys block into Prod's `secrets.settings.php`
      (`/mnt/files/mecklenburgmeo.prod/`). It already has the `_prod` search tokens and
      endpoints; replace any value rotated after the Acquia incident.
- [ ] Prod: check that the web user can write to `/mnt/files/mecklenburgmeo.prod/`, so County
      Prod can create `meck-keys.platform.json` on its first save (it can on Stage).
      **Don't copy Stage's `meck-keys.platform.json` to Prod:** it would carry Stage values.
- [ ] Prod: County must be the Meck regions parent site (`site_role: county`), or no site
      can edit keys or follow shared terms. County Prod's Keys page should say "This is the
      parent site".
- [ ] DAM token on each site (Configuration > Media > Acquia DAM; state `acquia_dam_token`).

## 4. Copying Stage to Prod (per site, 48 sites)
- [ ] Database + files copy Stage → Prod in Acquia Cloud, per site.
- [ ] Shared files not in any database: `/mnt/files/<group>.<env>/meck-shared/`
      (global header scripts, `header-scripts/*.json`) copied to Prod.

## 5. Domains
- [ ] Prod domains, SSL (Acquia issues) and DNS pointed at MEO Prod.
- [ ] `sites.php` / `mecklenburgmeo-sites.inc` maps every Prod domain to its site.
- [ ] Search names come from the address (`meck_meo_site_key()` + SiteScope):
      check each Prod site's "Name in the search index" (Mecklenburg search > Site settings).

## 6. Cron
- [ ] Acquia Cloud > meo-prod > Scheduled jobs: "Drupal cron, all sites (every 30 min)",
      `bash /var/www/html/scripts/meo-cron-all.sh &>> /shared/logs/meo-cron-all.log`, `*/30 * * * *`.
      Shared terms, Service Categories and the Acquia Optimize domain check run on it.

## 7. Integrations
- [x] **Content Hub removed** (Dec. 5): uninstalled on all 48 Stage sites; out of
      `core.extension.yml`, the two `site_type` splits (now inactive, no modules), role
      permissions and config_ignore (PR #305). Copied databases carry no Content Hub.
- [x] Content Hub code removed (PR #309, Dec. 5): the module, `depcalc` and the libraries only
      it used; deployed to all 48 Stage sites.
- [x] **Security updates** (PR #310, Dec. 5): `composer audit` had 18 advisories in 5 packages;
      samlauth 3.17.0 (critical access bypass; no site uses samlauth), PHPMailer 7.4.1, Symfony
      http-client / expression-language 7.4.25, framework-bundle 7.4.24. The samlauth presave
      patch was dropped. `composer audit` is clean. Run it again just before cutover.
- [x] **Layout Builder Plus stays as it is** (Mike, Dec. 5): `lb_plus`, `navigation_plus` and
      `tempstore_plus` are marked abandoned (the author points to `drupal/daedalus`), but they
      are not vulnerable. Don't update, replace or remove them unless Mike decides to. **No
      Daedalus until it has a full stable release** (not alpha, beta or RC); then Mike decides.
      (`doctrine/common`, a library, is also marked abandoned; nothing to do.)
- [x] Contrib updates (PR #302, Dec. 5): Allowed Formats 3.0.2 and Section Library 2.0.3
      (security), plus Acquia DAM, Devel, Layout Builder Restrictions, Memcache, Metatag,
      Username Enumeration Prevention, Views Remote Data; Guzzle 7.17.2, Symfony 7.4.25.
- [ ] SearchStax 1.14.0: read its release notes, then update (not yet done).
- [ ] miniOrange SSO / OAuth for Prod (new secret after the incident).
- [ ] GA4: register `contentType` as a custom dimension (GTM Data Layer Variable + GA4 tag
      parameter, then GA4 Admin › Custom definitions, Event scope). Directions emailed to
      Mike Dec. 5. Stage already pushes it into GTM-N2WXR4H. Popular parks lists then rank
      by analytics.

## 7a. Acquia Optimize (Monsido) — on Stage Dec. 5
- [x] `drupal/acquia_optimize` 2.0.0 + `meck_optimize` (PRs #299–#301) on all 48 Stage sites,
      in the "Every site" group of `scripts/meck-modules.yml` (new sites get them from the
      deploy's "Turn on modules").
- [x] Service account (Customer/CMS-type API user) entered in Keys and settings on County
      Stage: API key, API URL `https://api.monsido.com/api`, standard WCAG22-AA. Every site
      reads it from the platform file; connection checked on County and Health.
- [ ] **Prod: enter the same three values in Keys and settings on County Prod** after the
      database copy (Stage's `meck-keys.platform.json` is not copied, see section 3), or put
      them in Prod's `secrets.settings.php` (`meck_optimize.api_key`, `.api_url`,
      `.accessibility`).
- [ ] Optional: **Admin API key** (a separate Admin-type API user) in Keys and settings on
      County Prod. With it, County's cron on Prod adds new live sites to Acquia Optimize once a
      day (copying an existing "- MeckNC" domain's settings). Without it, add new domains by
      hand; `drush meck-optimize:domains` lists the ones missing (Dec. 5: housing,
      housingdata, themeckeffect). Live addresses: spe is strategy.mecknc.gov, stormwater is
      stormwaterservices.mecknc.gov; hub (not public) and qol (gone) are never added.
- [ ] After go-live: a webmaster signs in and checks the **Site health** panel on their account
      page (accessibility, SEO, broken links, pages to fix first) and the Quick Scan on a page.

## 7b. Settings copied with the databases (Dec. 4)
- [x] **Page feedback on the Meck types** (meck_page_feedback 1.3.1, update 10106, PR #286):
      Meck Page, Service, News, Facility, Global and Event show the widget. It runs with
      `drush updb`, so Prod gets it from the deploy or from the copied databases.
- [x] **Tabs allow-list** (Appearance › Meck Tabs on County, State `meck_tabs.allowed`): new
      tab items are limited to the Department, Event and News listings and the Meck News
      and Events listing components. It's copied with County's database. Other sites read it
      from County's `/meck-tabs/allowed.json`, so on Prod they need County Prod's address.
- [x] County homepage tabs: the news and events blocks have "View all" off, so only the tab
      row's links show; `scripts/meck-homepage-2027.php` sets this too.
- [x] Hero gradient picker (meck_hero 1.2.0, meck_uswds 1.0.83, PR #288): a Hero without a
      saved color follows the site's default hero gradient (Appearance › Meck page defaults);
      a color picked on the block wins.

## 8. After go-live
- [ ] Spot checks: home pages, /search (filters: Department, Service type, Event category,
      Program type), news/event listings (www: countynews/calendar only), Facilities
      (all sites), Explorer pages, editor sign-in and saving.
- [ ] Datum news/event conversion script on Prod (dry run first).
- [ ] Turn off or remove D10 indexing; keep a D10 rollback point until signed off.
