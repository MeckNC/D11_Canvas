# Changelog

## 1.2.1 – Dec. 26, 2026

- Counts for lists shown from this site's own database, for news and events.

## 1.2.0 – Dec. 19, 2026

- Dates on pages in another language use that language
  ("Thứ Tư, 11 tháng 11", "miércoles, 11 de noviembre", with the year when it
  is not this year). English keeps AP style. Needs PHP intl; without it,
  English as before.

## 1.1.4 – Dec. 9, 2026

- The keyword box has its right border. USWDS removes the right border of every search input
  and won over this module's border on that side, so the box looked cut off before the Search
  button (news and events listings).

## 1.1.3 – Dec. 5, 2026

- ✕ on a page showing a search clears it and shows every item again (focus goes to the new
  count). With no search showing, ✕ only empties the box and keeps focus there.
- The count line is a status region again, as well as taking focus after a search.

## 1.1.2 – Dec. 5, 2026

Fixes from the listing-page usability and accessibility test:
- The keyword box has a visible label ("Search news" / "Search events") matching its accessible
  name; shorter placeholders that fit on phones.
- ✕ only empties the box and keeps focus in it (no reload).
- After Search or a Sort by change, focus moves to the results count, so screen readers announce it.
- Back and Forward show the keywords the page was searched with.
- Typed text is kept and shown as typed (escaped), not stripped of tags.
- `ListingSearch::retrieve()`: ask the search server for index fields a view doesn't list.

## 1.1.1 – Dec. 5, 2026

- ListingSearch: refresh the Views results-cache key after adding keywords and sorts, so a
  cached unfiltered result is never served for a search.

## 1.1.0 – Dec. 5, 2026

- `ListingSearch` and the `meck_listings_date/search` library: the shared Figma listing search
  row (keywords, Search, Sort by, results count) used by Meck News Listing and Meck Events
  Listing. Keywords are plain text (tags stripped, 128 characters at most).
