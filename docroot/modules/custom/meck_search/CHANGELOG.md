# Changelog

## 1.9.5 – Dec. 29, 2026

- A listing that sorts out its sites itself (Meck Listing Filter) can ask for every site. No change to other listings.

## 1.9.4 – Dec. 20, 2026

- "An error occurred while searching, try again later." (search server unreachable) shows only to people who manage search; visitors no longer see it. Search API Solr logs the details.





## 1.9.2 – Dec. 10, 2026

- Listing filters are inclusive (Mike, Dec. 10): an item with any ticked category OR any ticked department is listed, this site's own items included (1.9.1 still kept them to the categories); a block whose departments include the site's own department lists all of the site's items. News listings work the same way (News Category field uuid_6).

## 1.9.1 – Dec. 10, 2026

- Events blocks (Mike, Dec. 10): Departments add to Event Categories instead of narrowing them.
  The site filter (MeckSiteHash) takes the block's categories (`$view->meck_categories`, see
  `SiteScope::categoriesFor()`) and shows Calendar events in those categories OR tagged with the
  departments. This site's own events still need one of the categories. With no categories,
  Calendar events still show only for the departments.

## 1.9.0 – Dec. 10, 2026

- /search runs a query only when there are search words. Opening /search bare, or submitting
  the box empty (`?keyword=`), ran a match-all query against SearchStax, so bots could run up
  the query count without typing anything. The view's query is now stopped before it reaches
  Solr, and the page asks for a word or phrase. ("Input required" on the view could not do
  this, because it counts an empty `?keyword=` as input.)
- Search results pages send `X-Robots-Tag: noindex, follow`.

## 1.8.9 – Dec. 8, 2026

- Site settings (Mike, Dec. 8): a "Search results page" section with the title band color
  (Meck color picker, stored as a palette ref) and the description under the title. Used by
  meck_uswds 1.0.116.

## 1.8.8 – Dec. 8, 2026

- Department sites' news lists include County News stories whose news category is the
  department's name (Mike, Dec. 8: "Mecklenburg County and Discovery Place agree on path forward"
  has the Asset and Facility Management category but only Board of County Commissioners as its
  department, so AFM /news left it out). Stories tagged with the department are kept as before.

## 1.8.7 – Dec. 8, 2026

- Listings sort again (Mike, Dec. 8: AFM news "Newest first" was out of order). SearchStax's
  "discard parameters" setting (sort, facets, keys on most sites) is meant for Site Search, but it
  also stripped the sort from every listing query, so they came back in index order.
  SiteSearchRouting now notes each listing query's sorts, components and parameters before
  SearchStax alters it, and puts them back when it returns the query to the standard handler.
  /search is unchanged.

## 1.8.6 – Dec. 8, 2026

- Fixes /search failing ("unexpected error") after the filters were placed (1.8.5): the Content
  type facet's List item processor throws on the index's type field, which has no datasource.
  Update 10111 removes it; the type names ("Service", "Page") come from
  meck_search_preprocess_facets_result_item() instead.

## 1.8.5 – Dec. 8, 2026

- "Search in" offers "All County sites" or "This site" (was "This department"); nothing found
  on this site says "No results on this site".
- Update 10110: the Content type and Department filters are placed on /search in the site's
  theme (they were only in the old themes, so no filters showed).

## 1.8.4 – Dec. 8, 2026

- /search follows Mike's mockup: a stacked panel with the Search box, "Search in" as plain radio
  buttons ("All County sites" / "This department", this site's name under it), and a full-width
  solid Search button. The choices no longer show "(optional)".
- Nothing found in this department: a card offers "Search all County sites →" (the same words,
  every site), or fewer or more general words.

## 1.8.3 – Dec. 8, 2026

- "This site only" now limits the search: the default "every site" value was Views' skip value
  ("all"), so the contextual filter never ran (nor the current-sites and term-page filters).
  MeckSiteHash never treats "all" as the skip value; its query() decides the sites.
- "Search in" is two Meck buttons (radio buttons, the chosen one solid) on their own row, not a
  dropdown that ran off the screen on phones.

## 1.8.2 – Dec. 8, 2026

- "Every site" in /search and the listings means the 48 sites on this platform (read from MEO's
  sites list): the Stage index also holds thousands of old items under earlier site ids
  (duplicates of today's pages without today's fields), which no longer show.

## 1.8.1 – Dec. 7, 2026

- Only /search goes through SearchStax Site Search (emselect). Component listings (services,
  news, events, facilities, landmarks) use the standard handler again: through Site Search their
  pages came back the same (Find a Service saw 1,000 rows but 346 services) and without fields
  Site Search does not return (audience, category, location).
- Update 10109: SearchStax flood protection allows 60 searches in 10 seconds per visitor (was 5),
  so pages with several listings and the services list refresh no longer fail with "search limit
  reached".

## 1.8.0 – Dec. 7, 2026

- Department filter on /search: a new index field, Meck department (the page's Departments or
  Department, else the department of the site it is on), and update 10108 points the Department
  facet at it and places its block. Items are queued to be indexed again.
- "Search in": all county sites (default) or this site only (?scope=site), beside the search box.
- Taxonomy term pages are no longer search results (the same terms were listed once per site).
- Update 10108 turns off local_solr_server (the production SearchStax core) when no index uses it.

## 1.7.1 – Dec. 6, 2026

- Every site sends its searches through SearchStax Site Search (update 10107; County already
  did). Ranking, synonyms, promotions and spellcheck now come from the Site Search app.
  Keywords, filters, sorts and paging still come from Drupal.

## 1.7.0 – Dec. 5, 2026

- Site search ranks Title matches 8 times and Summary matches 3 times as high as body text
  (update 10106; query-time boosts, nothing reindexed). "property tax" put niche pages first.
- Duplicate results (the same page indexed by more than one site) show once.
- Clearer no-results text.

## 1.6.0 – Dec. 5, 2026

- **Department sites get only their County News stories and Calendar events.** On a site
  other than County, County News and Calendar, news and events listings show County News /
  Calendar items only when tagged with the site's department (Meck Regions) or the block's
  **Departments** (index field `departments_uuid`); the site's own items always show. County
  still shows every County News story and Calendar event. Before, department sites showed all
  of them. Falls back to the old rule where the index has no departments yet.
- `SiteScope::departmentOptions()`: the shared Department list for the blocks, programs indented.
