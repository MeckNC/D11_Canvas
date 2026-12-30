# Changelog

## 1.7.6 – Dec. 30, 2026

- Card photos come in five sizes, and each screen loads the one it needs. A regular desktop screen loads less than half as much. They look the same.

## 1.7.5 – Dec. 30, 2026

- The calendar icon is Solid; Regular icons are no longer shipped.

## 1.7.4 – Dec. 27, 2026

- With the view title hidden, cards left at the default H4 are H2 now, so headings no longer skip from H1 to H4 (found by Page health on Top Stories). They look the same.

## 1.7.3 – Dec. 26, 2026

- With no search server, the search row counts this site's own news instead of saying "No results," and the search error is only logged.

## 1.7.2 – Dec. 20, 2026

- The DAM warning count comes from the photos with no preview (Acquia DAM's raw warnings are now logged, not shown).

## 1.7.1 – Dec. 20, 2026

- News photos missing alt text: photos gone from the DAM give one plain warning instead of raw Widen API messages, and list with "No preview".

## 1.7.0 – Dec. 19, 2026

- New page, News photos missing alt text (seal menu, /admin/content/news-alt-text): the photos in news stories that have no alt text, with their stories, a box for the alt text and "Suggest alt text (AI)" (Mike, Dec. 19). Saving puts the text on the photo, so every card, rollup and page gets it. No story needs editing.
- A DAM sync with no alt text now keeps alt text saved on the site.

## 1.6.2 – Dec. 19, 2026

- News Category names on the cards ("Top Stories") are shown in the page's
  language as County site text; `drush meck-canvas:translate-site` translates
  them once they have been seen on a page in that language.

## 1.6.1 – Dec. 19, 2026

- The fallback in 1.6.0 now also starts when Search API aborts the query
  instead of failing (what it does when the search server is unreachable,
  as on the IDE), so the list is no longer empty there.

## 1.6.0 – Dec. 19, 2026

- When the search server fails (SearchStax down, or no token on the IDE), the
  list shows this site's own published News and Meck News from the database
  instead of nothing: newest Published Date first, in the current language
  when translated, with the ticked News Categories, facilities and title
  keywords. County News shared from other sites comes only through search,
  so it is not in this list, and departments are not applied. The warning
  "News listing view failed" is still logged.

## 1.5.5 – Dec. 17, 2026

- Turning off "Show the View all link" is saved. Before, the box came back checked.

## 1.5.4 – Dec. 16, 2026

- Drupal Canvas can offer this block (its settings are fully described). No change to pages.

## 1.5.3 – Dec. 16, 2026

- `CardImage` also returns the image's smaller sizes (`srcset`). An uploaded image comes from an
  image style instead of the original file.

## 1.5.2 – Dec. 14, 2026

- The listing carries the `meck_remote_news` cache tag, so a news story published or changed on
  any site refreshes it right away (Meck Cache Policy 1.1.0).

## 1.5.1 – Dec. 14, 2026

- The listing asks for a 15-minute lifetime (render cache `max-age` 900), like Meck Events
  Listing, so pages that show it refresh every 15 minutes with Meck Cache Policy.

## 1.5.0 – Dec. 14, 2026

- "Show the number of stories" ("Displaying 1 - 6 of 54") above the cards, for listings without
  the search bar (which shows its own count). Off by default.
- `per_page` (set by Meck Tabbed 1.6.0, not in this form): 3, 6, 9 or 12 stories a page with a
  pager. Saved blocks are unchanged.

## 1.4.6 – Dec. 12, 2026

- #988: the cards per row follow the number of cards, so no card sits alone on the
  last row (Meck Component Base `GridColumns`).

## 1.4.5 – Dec. 10, 2026

- Filters are inclusive: a story with any ticked News Category OR any ticked department is listed (the categories go to meck_search's site filter instead of narrowing).

## 1.4.4 – Dec. 10, 2026

- The block is in the "Meck Listings" category in Layout Builder.

## 1.4.2 – Dec. 5, 2026

- Card titles are never more than one heading level below a shown title (an H2 title with the
  default H4 cards now gives H3 cards, still styled as H4).

## 1.4.1 – Dec. 5, 2026

- Stories indexed by another site are no longer loaded for card images (Search API logged an
  error for every such row).

## 1.4.0 – Dec. 5, 2026

- **Search bar** setting (off by default): a keyword box with a clear button, a Search button
  (Meck Buttons, blue) and **Sort by** (Relevance, Newest first, Oldest first) in one row above the
  cards, then "1 - 10 of 36 Results" (Figma News Listing 472:9537). A plain GET form
  (`?news_search=…&news_sort=…`), so results can be bookmarked; works without JavaScript.
  Phones: keywords and a square Search button on one row, Sort by under them.
- **Card layout** setting: Grid (as before) or **List**, the Figma listing cards: full width, the
  image on the left, date pill, tag, title and a two-line summary (the Summary field); stacked
  without the image on phones. White cards turn County Blue on hover and focus, as before.
- Needs meck_listings_date 1.1.0 and meck_buttons.

## 1.3.0 – Dec. 5, 2026

- **Departments** setting: County News stories from other sites show only when tagged with one
  of these departments (programs listed under their department). Empty: this site's department.
  The site's own news always shows. Needs meck_search 1.6.0.

## 1.1.1 – Dec. 3, 2026

- News Category lists the county news site's categories as well as this site's own, so department sites (which have few or no News Category terms) can filter by category. Same UUIDs the stories carry in the shared index; names come from RemoteCategories (cached 6 hours).
- A saved category that neither list knows stays checked (shown by its UUID) instead of being dropped on save.

## 1.0.8

- New layout **3x3**: the 9 newest items, no pager (the block_1 view
  display with 9 per page; no view config change). Set "Card-grid columns"
  to 3 for three cards across.

- Inside Meck Tabbed, headings start where the tabs say (`meck_heading_base`):
  the title there and the cards one level below it (the cards there when the
  title is hidden). Under an H2 tabs heading the cards are H3 instead of
  jumping to H4. Outside tabs the H-tag settings apply as before; the visual
  heading styles never change.

## 1.0.7

- A story with no News Category is tagged "News Release" (the Figma tag
  line is never empty).

## 1.0.6

- Grid rows are all the height of the tallest card, so a second row matches the first. One-column (phone) lists keep natural heights.

## 1.0.5

- News from a county site on the old codebase (news.mecknc.gov) shows its
  News Category tag: the shared index has only the category term UUIDs, so
  the names come from the news site's public JSON:API, read once and cached
  for 6 hours (10 minutes after a failure; requests time out after 4
  seconds). No tag when the site cannot be reached. Source setting:
  $settings['meck_news_listing.categories_source'] (empty turns it off).
- Every category UUID on a row is used, not only the first.

## 1.0.4

- The News Category tag under the date also shows for news from another
  county site: the names are read from the new Search API field
  news_category_name (index "content", config/default), then from the row,
  then from the term on this site.

## 1.0.3

- Use AP style for News date pills, omitting the current New York year.
- Share the formatter and year-aware cache handling with the other listing.

## 1.0.2

- Add White and County Blue Figma card styles through the shared Meck Colors picker.

## 1.0.1 (Nov 21, 2026)
Public view only. No new fields, content types, views, Search API or other
config; the module still installs no config.
- New Figma news card (node 15:751), replacing the 1.0.0 card that reused
  the Teal event frame: white card, County Blue border, County Blue date pill
  with calendar icon, News Category tag, bold title. Hover, keyboard focus
  and active: County Blue card, white pill, white text.
- The card shows the same data as the Datum news card (card-news-simple):
  Published Date ("Monday, April 13, 2026"), News Category, title. The
  summary line of 1.0.0 is gone (not in Figma, not on the Datum card).
- "Display images" now works: an image area at the top of each card from
  the news item's existing Image field (field_image). No image, no image
  area. Alt text is the media's own alt text, or empty (decorative).
- New component setting "Card-grid columns": 2, 3 or 4 (default 3); 2 at
  most at 64rem and below, 1 at 48rem and below. Long words wrap.

## 1.0.0 (Nov 20, 2026)
- First release: Meck News Listing Layout Builder block (Datum Latest News
  listing / News listing settings, Figma news cards).
