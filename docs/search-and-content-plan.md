# Search pages and shared content: plan and decisions

Agreed November 2026. This records what was decided, so the build and the
data clean-up follow one plan. "Index" means the shared Search API index
`content` on SearchStax, which every county site writes to.

## 1. Where each content type lives

| Content type | Created and found only on | Linked to | Search page facets |
|---|---|---|---|
| Meck Facility | www (mecknc.gov) | Services | (used as the Location facet of service search) |
| Park | parkandrec.mecknc.gov | Amenities, Park region | Region, Amenities |
| Meck Historic Property | hl.mecknc.gov | Property type, Region | Region, Property type |
| Meck Service | every department site | Department, Facility, Audience, Category | Department, Facility, Audience, Category |

- The three property types are separate and never share content:
  parks and historic properties never have services; facilities never have
  amenities.
- Each type (and its vocabularies) is installed only on its home site, so
  copies cannot be created elsewhere.
- Every park page shows the same Contact Us section, edited once by park
  admins in Content > Park contact.
- Amenity icons are picked with the Meck Font Awesome picker (only icons
  allowed on www).
- Recreation centers, pools, nature centers, pavilions and greenways are
  **park amenities**, not separate pages. A few amenities get a feature card
  on the park page (photo, text, "Reserve" or "MeckPass" badge).
- Other sites show parks, properties and facilities from the index (card
  blocks, map block, site search); they never hold copies of these
  vocabularies.

## 2. Duplicate facilities

- Today the same building exists on several sites (the CRC on up to five),
  because services could only link to facilities on their own site.
- Clean-up: a review spreadsheet lists each building, its copies, its home
  site (www, parkandrec or hl) and the proposed main copy. After approval a
  script creates the one page on the home site, adds 301 redirects from every
  copy, unpublishes the copies and relinks services, events and news.

## 3. Services

### Facets

| Facet | Field | Source of options |
|---|---|---|
| Department | `field_department` (one per service, required) | Shared list on www; each site has a default department filled in automatically |
| Facility | New location field: **Online** + www Meck Facility pages, several allowed, optional short note per location ("Tuesdays only") | Cached snapshot of www facilities |
| Audience | `field_user_type` (changed to allow several) | Shared list on www |
| Category | `field_service_type` | Shared list on www |

Starting lists (to be checked against the real terms):

- Audience: Residents (everyone), Seniors, Veterans, Families & children,
  Youth & teens, People with disabilities, Businesses, Property owners, Job
  seekers, Immigrants & new residents, Nonprofits & partners.
- Category: Health & wellness, Mental health & substance use, Housing &
  homelessness, Food & nutrition, Jobs & financial help, Taxes & property,
  Courts, legal & justice, Voting & elections, Records, permits & licenses,
  Environment, trash & recycling, Animals & pets, Safety & emergencies,
  Children & family support, Senior & adult services, Community &
  volunteering.

### Appearance > Meck Service Categories

- Edited on www only (permission "Edit Meck Service Categories"); every
  other site shows it read-only ("Managed on www.mecknc.gov") and reads it
  from a feed, as Meck Tabs does.
- Tabs: Departments, Categories, Audiences, Search settings (facets shown,
  order, labels, collapsed, "Show more" limit, refresh window).
- Every option has a fixed key (for example `seniors`), so renaming a label
  never breaks services. Sites copy the options into local vocabularies
  matched by key; editors can only tick them, never add terms.

### Breaking off the shared taxonomy

- New clean vocabularies `meck_department`, `meck_service_category`,
  `meck_audience`, filled only from the www feed.
- The service fields keep their names and point at the new vocabularies,
  so the index paths (`field_department:entity:name` and so on) stay the same.
- Existing services move across with an approved mapping spreadsheet
  (old term -> new key); the old shared vocabularies are hidden, then deleted.
- Local vocabularies (news, events, `pr_*` on parkandrec, historic on hl)
  stay local and editable.

## 4. Search pages

- One shared component for services, parks and historic properties, built
  from the Figma designs:
  - Services: "Final Meck Design Files", Services Search (desktop and mobile).
  - Parks: "Park and Rec Figma CN", Park Search, Park Explorer and Park
    Details.
  - Historic properties: the park design in full, with Region and Property
    type facets, no icons, and a "Property details" sidebar instead of
    amenities.
- Layout: Keyword box, facet groups with counts, **Apply** and **Clear All**
  buttons (nothing filters until Apply is pressed; Clear All is gray and
  disabled until something is ticked or typed), result count, Sort,
  numbered pages (10 per page).
- Data: a cached snapshot of the index, refreshed on a schedule (default
  hourly, 8am to 6pm Eastern, weekdays; editable in Search settings).
  Filtering, keywords, counts, sorting and paging run in PHP on that
  snapshot, so visitors never cause SearchStax queries. If a refresh fails,
  the last good snapshot stays.
- Options with no results are hidden; long groups show about 8 options
  and "Show more".
- Sort: A to Z, and best match when a keyword is entered.
- Keyword box suggestions (from the saved copy, matched in the browser):
  names open the page; filter options tick their box; synonyms fill the box.
  For parks this includes every amenity ("Dog Park", "Splash Pad"…), with its
  icon, both on the Park Search page and in the Park Explorer box on the
  parks homepage. In Park Explorer, picking an amenity adds it to the
  Amenities field; Search then opens Park Search with those filters ticked.

### Popular lists

- Popular Parks and Popular Historic Properties (and later Popular services):
  a daily cron job asks Google Analytics (GA4 Data API) for the most-viewed
  pages over 30 days, using the property and key already saved for the Hero
  search (Keys and settings), and matches them to the listing.
  Editors can pin or hide items; the last good list (or a manual list) is
  used if analytics is unavailable.

## 5. Global pages and Content Hub

- Content Hub is used today only for shared taxonomy and the Global page
  type. Both are replaced, so Content Hub will be removed from D11 (after
  checking production use and the contract).
- Identical policy pages (Web Accessibility Statement, Privacy & Legal
  Notices): one page each, on www. Links on the other sites are updated to the
  www address, with no redirects (Mike, Dec. 31, 2026).
- The live 404, test and template global pages are not copied.
- /subscribe: the County Subscriptions block is shared from www by Meck
  Global Content (copied on every deploy and with Run cron > Global content
  sync; never on a schedule), read-only on other sites, shown with Meck
  Tabs:
  - **County Subscriptions**: the shared block from www.
  - **Department Subscriptions**: a local block each site edits; hidden when
    empty (Meck Tabs gets a single-panel option).
- What is shared (blocks and redirects) is set on www in Appearance > Meck
  Global Content.

## 6. Alerts

- **Global alerts** (Meck Global Alerts): full width across the top of
  every page on every site (Figma Global Alert: red, yellow, blue, green;
  Font Awesome icon from the picker). Only www's administrators, only on
  www. Save, switch on or off, duplicate, delete; optional start and end;
  links in the message and an optional button (pick a news story or paste
  an address). Up to three at once, red first; red cannot be closed. The
  strip is always in the page and shown or hidden within about a minute by
  a browser check of www; cron keeps a copy for visitors without
  JavaScript. Push notifications later, from the same form.
- **Page alerts** (Meck Page Alert): USWDS alert boxes inside one page for
  department editors and less urgent notices.

## 7. Build order

1. Shared search component (snapshot, facets, layout): module
   `meck_listing_filter` (built; services and historic property sources).
2. Appearance > Meck Service Categories (lists, feed, keyed vocabularies):
   module `meck_service_categories` (built; service fields not yet pointed
   at the new vocabularies).
3. Service form: department default and required, location checklist with
   notes, Audience allows several (built: `meck_service_categories` This
   site setting, `meck_service_locations`, scripts
   `meck-service-terms-report.php`, `meck-service-taxonomy.php`,
   `meck-service-locations-migrate.php`).
4. Historic property search page (built: reads hl's own pages there;
   Region label; header and sidebar from `meck_property_page`).
5. Park type, its vocabularies and the Park search page on parkandrec
   (built: `meck_park`, parks source, Meck Listing Explorer, Popular from
   GA4 page views via the Hero search's key).
6. Global content: shared blocks and redirects (built: `meck_global_content`);
   Meck Tabs single-panel option still to do.

Needs Acquia and live data first:

- Term mapping and facility duplicate spreadsheets, and the scripts that
  apply them.
- Production checks: Content Hub use, /subscribe differences.
- Adding the location field to the index (needs sign-off; reindex).
- Testing on the IDE, then Stage.

## 8. Config splits for MEO (started on feature/meo-config-splits)

For Stage testing, modules are turned on from a checked-in list
(`scripts/meck-modules.yml`, the deploy workflow's **Turn on modules** option)
with `drush en`, and config is never imported. Moving MEO to proper config
management, so each site's config lives in Git:

- Done on the branch: `factory-hooks/post-settings-php/meo-splits.php`
  switches environment splits on from Acquia's `AH_SITE_ENVIRONMENT` (dev,
  stage for test/stage, prod, local for the IDE and on-demand environments)
  and site splits from the hostname's site key (www and the bare domain are
  County, parkandrec and hl have their own splits, the rest are Other). The
  site key rule matches `scripts/meck_modules.py`. The old Site Factory rule
  (site 126 is County) is removed; Site Factory is retired. New splits:
  `site_parkandrec` (Meck Park, Meck Property Page) and `site_hl` (Meck
  Property Page). Search config (`search_api.*`, `search_api_solr.*`,
  `search_api_autocomplete.*`, `searchstax.*`) is now in config_ignore.
- Still to do: check every real dev, stage and prod hostname with
  `php scripts/check-meo-splits.php < domains.txt` once Acquia is back;
  re-export config/default and the split
  folders from a known-good site; try `drush cim` on one Stage site, with
  sign-off, before any deploy runs it.

Until that sign-off, deploys never run `drush cim`.
