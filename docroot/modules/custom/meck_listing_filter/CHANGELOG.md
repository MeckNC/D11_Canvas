# Changelog

## 2.0.2 – Dec. 30, 2026

- Automatic on the Cloud IDE is the site its name says (it held Public Information, not www).

## 2.0.1 – Dec. 30, 2026

- Popular pages: category (taxonomy term) pages are left out, and one page visited under addresses that differ only in capital letters is counted once.

## 2.0.0 – Dec. 30, 2026

- New **Meck Popular Pages** block: links to the most visited pages of any kind over the last 7, 30
  or 90 days or the last year (Google Analytics, read once a day and only for periods in use).
  Pages from this site (Automatic), all County sites or chosen sites. Pin pages first or hide some.
  Home, search, translated, editing and error pages, and pages visitors can't open, are left out.
- Automatic on the Cloud IDE is www.mecknc.gov, the site it is a copy of.

## 1.9.0 – Dec. 29, 2026

- Services (Listing Explorer and Listing Filter): **Services from** picks Automatic (only the
  site the block is on, www included; the default for new blocks), All County sites or Chosen
  sites. Blocks already on a page keep listing every site until changed. The filters, counts, keyword suggestions, results and Popular list all
  keep to the choice. The sites offered come from the services themselves, so the list keeps
  itself up. Sites are saved by live address, so a choice made on Stage holds on the live site.
- The Parks site's Stage address counts as parkandrec.mecknc.gov (was parks.mecknc.gov).
- A service on two sites is still listed once; when only its second site is chosen, it opens there.
- Popular and Most visited read every site in the listing (was the first 20) and rank every listed
  page (was the top 100), so a small site's own Popular list is not empty.

## 1.8.2 – Dec. 17, 2026

- Drupal Canvas can offer this block (its settings are fully described). No change to pages.

## 1.8.1 – Dec. 15, 2026

- Speed: a listing of this site's own pages (parks, historic properties) is rebuilt once at the
  end of a request, not on every save. On hl each save took about 34 seconds, so a deploy's
  update of all its pages ran out of time.

## 1.8.0 – Dec. 13, 2026

- Facilities: **Region** and **Amenities** filters (shown once facilities carry them), and the
  grid with grid / list icons and 20, 50 or 100 a page, as on Park Search (was wide rows).
- New setting **Filters shown**: untick a filter group to leave it out of that listing.

## 1.7.3 – Dec. 12, 2026

- #993: no text under 15px: card tags (12px), card addresses, option counts and pager links
  (14px) are 15px, and card addresses wrap at a 1.4 line height.

## 1.7.2 – Dec. 10, 2026

- Meck Listing Explorer is in the "Meck Listings" category in Layout Builder; messages name Meck Services Listing (renamed from Meck Services Cards).

## 1.7.1 – Dec. 10, 2026

- Editoria11y: card photos with empty alt text (grid listings) are `role="presentation"`; the card title link names the card. Wide listings keep their alt text.

## 1.7.0 – Dec. 9, 2026

- Heading level and style: each heading the editor places can now be set to any level (H1 to H6,
  for the page outline) and, separately, a style (how big it looks, or hidden for screen readers),
  so the blocks fit anywhere on a page. Listing Explorer: the heading (H2 by default) and the
  Popular heading (H3 by default). Listing Filter: the Filters heading (H2 by default) and the
  result titles (H3 by default; style without "hidden"). The defaults are today's tags and look;
  saved blocks do not change.

## 1.6.0 – Dec. 9, 2026

- Most visited and Popular lists (Mike, Dec. 9): a new setting, "Match page views by", in
  Appearance > Meck Listing Filter > Popular lists. "Content type" (the default, as before) ranks
  pages that report the listing's content type to Google Analytics. "Page address on the live
  site" ranks the live sites' page views by address: a Stage site counts as its live site
  (county = www.mecknc.gov, the exceptions such as tax.mecknc.gov included), and only pages
  that are the listing's own items count. Either way Services count only service pages, Parks
  only park pages and Historic Properties only historic property pages. Other listings (for
  example Facilities) are no longer ranked.

## 1.5.4 – Dec. 9, 2026

- Cards with no photo use the no-image variant. The empty grey image block is
  not rendered, including on the services listing. Parks still use the park
  illustration.

## 1.5.3 – Dec. 8, 2026

- Pager (Mike, Dec. 8): on a phone (under 40em) it fits on one line: Pager::compact() gives
  arrows for Back and Next (their words for screen readers), no First and Last, and one page
  each side of the current page (‹ 1 … 4 5 6 … 10 ›). The full pager is unchanged on wider
  screens.

## 1.5.2 – Dec. 8, 2026

- Listing Explorer: the block can be saved again. The Filter page check's pattern was broken (its
  "#" delimiter also appeared inside it), so every path, /services included, was refused with
  "The filter page is a path on this site".

## 1.5.1 – Dec. 8, 2026

- Popular and Most visited for services rank Google Analytics views of meck_service pages (the
  data layer's D11 service content type; was "service").

## 1.5.0 – Dec. 8, 2026

- Filter counts follow the ticked boxes (Mike, Dec. 8): ticking a filter or typing a keyword
  updates the counts beside the other options and shows "N services match. Select Apply to show
  them." without reloading the page. Options nothing would match are grayed (still selectable).
  The counts come from /meck-listing-filter/counts/{source}, which reads the listing's saved copy
  on the site, like the suggestions: no SearchStax queries. Results still change on Apply.
- Sort by "Most visited" (Mike, Dec. 8): Google Analytics page views, from the same daily ranking
  as the Explorer's Popular list (PopularItems::rank()); items not ranked follow, A to Z. Offered
  only on listings that have a ranking.

## 1.4.1 – Dec. 8, 2026

- Clear All and Apply fit the filter column (Find a Service, Park Search, Historic Property
  Search): Meck Buttons' 183px minimum width made the pair wider than the 240px column, so Apply
  ran under the results. They now share the column and stack if it is too narrow.

## 1.4.0 – Dec. 7, 2026

Grid listings (Park Search, Historic Landmark Search); wide listings are unchanged.

- Columns follow the width of the results area: 1 under 640px, 2 from 640px, 3 from 1024px,
  4 from 1440px (container query), equal-height cards.
- Grid view and List view buttons (`aria-pressed`, 36px targets) beside Sort by. The choice is in
  the address (`?view=list`), kept by Apply, Sort, Show and the pager, and remembered on the
  device (localStorage). With JavaScript the view changes in place and is announced once.
- Show 20 / 50 / 100 (`?per=`), default 20 (the block's "per page" setting now applies to wide
  listings only). After a change, focus returns to Show and the new count is announced once.
- Card photos: decorative (`alt=""`, the title names the place), lazy loaded, 16:9 in grid and
  square in list, with a srcset (400/800/1200) for Acquia DAM images; a neutral placeholder of the
  same size when there is no photo. Parks without a photo show a park illustration instead
  (`images/park-placeholder-*.webp`, 400/800/1200 wide; Mike, Dec. 7).
- Services use grid cards too (grid and list views, Show 20/50/100). Until services carry the
  shared category keys, Category lists their Service types (meck_services_cards 1.4.2).
- The services listing shows county services only: a service with no county department (outside
  organizations in a resource directory) is left out.

## 1.3.3 – Dec. 3, 2026

- Popular list: ranked only from pages of the listing's content type (parks: contentType meck_park from the Meck dataLayer). No fallback to other pages when GA4 has no contentType dimension; the refresh reports the error and Override analytics is the way to show a list.

## 1.3.2 – Dec. 3, 2026

- Historic properties: the Region filter is labeled Location (Explorer and filter page).
- Filter page Clear All and Apply buttons are smaller.

## 1.3.1 – Dec. 3, 2026

- Explorer default headings capitalize every word ("Historic Property Explorer", "Popular Historic Properties").

## 1.3.0 – Dec. 3, 2026

- Explorer "Popular" list is set up in the component (Layout Builder), on the site that shows it:
  - How many to show (1-24), Columns (1-4; items split evenly top to bottom, one column on phones), and Most viewed over 7, 30 or 90 days.
  - Ranking asks this site's Google Analytics only for pages of the listing's content type (Park pages: contentType meck_park, pushed by Meck dataLayer and registered in GA4 as customEvent:contentType). When the property has no contentType dimension yet, it ranks every page and matches them to the list as before. Re-ranked once a day per period (cron).
  - "Override analytics": pick the items yourself in an autocomplete (type a name, pick it; shown in that order; unpublished picks are skipped).
- The site-wide pins and hides (Appearance > Meck Listing Filter) still apply to the analytics list.

## 1.2.1 – Dec. 3, 2026

- Park and Historic Property Explorer: Keyword is the same width as the other filters (it took double), and Apply is only as wide as its text, so Keyword and three filters fit one row.
- Shorter placeholders: "Search parks" and "Any park type" / "Any amenities" (were "Type to search parks", "Type to search for park type").

## 1.1.1 – Dec. 1, 2026

- Depends on meck_component_base, so its blocks get the 1rem side gutter
  on phones in a full-width section, like the other Meck components.

## 1.1.0

- Historic properties: a **Neighborhood** filter (this site's Meck Historic
  Property pages), after Region and Property type.
- A listing can mark a filter group as starting closed (Neighborhood does).
  It applies until the block's settings form is saved; after that,
  "Groups that start closed" decides, as before.

## 1.0.0

- First version: the Meck Listing Filter block (Figma Services Search and
  Park Search layouts) for filtering one list (services, historic
  properties; parks to come). Not a whole-site search: "Showing 1 - 10 of
  36 services", "Filter by name or keyword", and a "Search the whole site"
  link when nothing matches.
- Results from saved copies of the index, refreshed on a schedule
  (Appearance > Meck Listing Filter), synonyms, `drush
  meck-listing-filter:refresh`.
- Keyword box suggestions (names, filter options, synonyms) from the saved
  copy, matched in the browser.
- Parks (Meck Park, parkandrec) and historic properties on hl read from the
  site's own content, rebuilt as soon as one is saved; amenity icons in the
  filters, cards and suggestions.
- Facilities list (one per building), also used by Meck Service Locations.
- Meck Listing Explorer block (Figma "Park Explorer"): Keyword, dropdowns,
  type-to-search Amenities, Apply opens the filter page; Popular list from
  Google Analytics page views (the Hero search's GA4 key), with pins and
  hides, re-ranked daily.
- Synonyms also accept the SearchStax (Solr) format.
