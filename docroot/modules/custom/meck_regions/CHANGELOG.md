# Changelog

## 1.0.28 – Dec. 20, 2026

- A translated page whose own description override is still the English one (the home page on /es) uses its translated summary instead.

## 1.0.27 – Dec. 20, 2026

- A translated page that still has the English summary gets the title-based description in its language, and the share descriptions follow.
- No keywords tag when it would be empty (","); on the home page og:url and twitter:url match the canonical address.

## 1.0.21 – Dec. 18, 2026

- County regions shown on a department site (footer menu, footer contact
  and the like, sent as HTML) show their visible text in the visitor's
  language: in any language but the site's own, each text goes through t()
  with the context "meck site text" (meck_canvas translates it with AI).
  Links and markup are unchanged; in the site's own language the HTML is
  shown as it is.

## 1.0.20 – Dec. 12, 2026

- #991: a meta description for every page. When a page's summary is empty, or the same summary
  is on another published page of its type, the description is the page title plus "in
  Mecklenburg County" (park pages: "…, a Mecklenburg County park: hours, amenities, address,
  contacts and map."). Fixes the 159 parks pages with none and the copied "Learn about Sheffield
  Park" (38 project pages) and "League Information" (12 athletics pages). A description typed in
  a page's own Meta tags field still wins. `MetaDescription` + `hook_metatags_alter()`.

## 1.0.19 – Dec. 12, 2026

- One tool for the breadcrumb (Mike, Dec. 12): the home page's Breadcrumb title (its Edit form)
  names the site in the breadcrumb, in the department hero and as the first crumb on every page;
  empty, the home page's title. "Use the abbreviation in the breadcrumb" is removed (update 10009
  clears it). The Department abbreviation stays for other uses but no longer sets the breadcrumb.
  New SiteDepartment::homeCrumb() and homeBreadcrumbTitle(). Needs meck_uswds 1.0.155 and
  meck_hero_search 1.14.0.

## 1.0.18 – Dec. 11, 2026

- Breadcrumb title on the Edit form shows the page title as its placeholder and says that an empty
  box means the breadcrumb uses the page title (Mike, Dec. 11).
- "Use the abbreviation in the breadcrumb" now changes only the first (home) crumb; page crumbs are
  their titles or Breadcrumb titles again (needs meck_uswds 1.0.154).

## 1.0.17 – Dec. 11, 2026

- Breadcrumb title (Mike, Dec. 11): an optional field on every page's Edit form (sidebar,
  "Breadcrumb", beside URL alias). Filled in, the breadcrumb shows it for that page, also where
  the page is a parent crumb; empty, the page title as before. The page heading does not change.
  Update 10008 adds the field (a node base field, so every content type has it). Needs
  meck_uswds 1.0.152.

## 1.0.16 – Dec. 11, 2026

- "Use the abbreviation in the breadcrumb" (Mike, Dec. 11): a department site can show its
  abbreviation (AFM) as the breadcrumb's first crumb instead of its full name, and the full name
  in other crumbs is shortened to it ("About AFM"). Off by default; page titles do not change.

## 1.0.12 – Nov. 26, 2026

- Each MEO environment reads its own County (parent) site by default: dev `https://county-mecklenburgmeodev.prod.acquia-sites.com`, stage `https://county-mecklenburgmeostage.prod.acquia-sites.com`, prod `https://www.mecknc.gov`. Those hosts are allowed on the Meck regions form. The Site Factory hosts stay allowed until it is retired.
- `config/default/meck_regions.settings.yml` no longer sets `county_base_url` to an old Cloud IDE address, which overrode the environment default on every site that imported config.

## 1.0.11

- **Meck Colors (groups, colors and gradients) and Meck Typography come live from the parent site.** On cron, each department site reads `/meck-regions/settings/colors` and `/meck-regions/settings/typography` and applies them through the modules' own import (validate first, write only what changed, remove what the parent no longer has). Before, the feed was read only to clear caches; the values actually came from git on each deploy. A failed or invalid read changes nothing and is logged.
- The colors feed now carries the gradients (Gradient Hero).
- Department sites show a note on the Meck Colors and Typography pages: change them on the parent site.
- `config_ignore` keeps `meck_colors.*`, `meck_typography.*` and `meck_layouts.settings:spacing` out of `drush cim`, so a deploy no longer overwrites them on any site.
- Removed the broken `tabs` entry from the settings feed (it called a method that does not exist). Meck Tabs' allowed components have their own feed from the same parent.

## 1.0.10

- Section spacing (meck_layouts) is shared from the parent site through the Meck regions settings feed, `/meck-regions/settings/spacing`, like Meck Colors, Typography and Tabs. One source for all sites.

## 1.0.9

- Added Header title to Meck regions (shown when This site is = Mecklenburg County). It sets the text next to the seal on the parent site. Default: Mecklenburg County Government, replacing the fixed "MeckNC.gov".

## 1.0.8

- On Meck regions, choosing Mecklenburg County (www) greys out the inheritance choices and the county source settings, with a note that they don't apply to the parent site. Their saved values are kept.
- The county source fields moved into a collapsed "Advanced: county source" section.

## 1.0.7

- Added "This site is" to Appearance > Meck regions. Choose Mecklenburg County (www) or a Department term (synced from Content Hub). The choice is saved by term UUID.
- The choice sets the site role: www for Mecklenburg County, department for any term. A settings.php `site_role` override still wins. With nothing chosen, the site_county config split decides, as before.
- Department sites show the chosen term's name in the header instead of the site name.

## 1.0.6

- Meck Social now installs with the county links for LinkedIn, X, Facebook, Instagram, YouTube and Threads.
- Update 10005 fills in these links on existing sites where all six are blank. Sites with any saved link keep their own links.

## 1.0.5

- Moved Social links to Appearance > Meck Social (`/admin/appearance/meck-social`) and redirected the former URL.
- Meck Social is available on every site, not only the county site, so department sites can enter the links used by "Use this site's own social links" and as the fallback.
- Ships `meck_regions.social_links` in `config/install`, so new installs get the settings object.
- Removed this module's duplicate Configuration > Meck Components page; Meck keys provides that page.

## 1.0.4

- Moved Meck regions settings under Appearance and redirected the former URL.
- Added separate inheritance settings for the footer, social links, and utility links.

## 1.0.3 (Nov. 23, 2026)

- Used the county config split as the site role fallback and tagged role-dependent caches.

## 1.0.2

- Export structured banner links from the county menu. Department sites follow Main menu mode for banner links and use their local menu if the county feed fails or is invalid.
- Add a folding how-to panel to Regions settings. Place the video at `public://meck-regions/how-to.mp4`, with optional English captions at `public://meck-regions/how-to.vtt` and a transcript at `public://meck-regions/how-to.txt`.

## 1.0.1

- Configure an allowlisted county origin with automatic environment fallback.
- Share the Main navigation as anonymous structured JSON for the existing USWDS
  desktop and phone menu templates, or use the site's own Main navigation.
- Build all region feeds as the anonymous account.

## 1.0.0

- Add the environment site role, county source resolver, and county JSON feeds.

