# Changelog

## 1.9.2 – Jan. 1, 2027

- The hidden month and week labels are never empty headings.

## 1.9.1 – Jan. 1, 2027

- An all-day event says "All day," not "midnight-11:59 p.m."

## 1.9.0 – Jan. 1, 2027

- With no events, the listing says "No Events Currently Scheduled," or the message set for it, instead of showing nothing.

## 1.8.2 – Dec. 26, 2026

- The grid view also keeps the search error off the page when the search server cannot be reached.

## 1.8.1 – Dec. 26, 2026

- With no search server, the search row counts this site's own events instead of saying "No results," and the search error is only logged.

## 1.8.0 – Dec. 19, 2026

- When the search server fails or Search API aborts the query (no SearchStax
  token on the IDE, an outage), the list and grid show this site's own
  upcoming Meck Event and Event nodes from the database instead of nothing:
  soonest first, the next occurrence of each, in the current language when
  translated, with the Event Category and facility filters and title
  keywords. Calendar events from other sites and the department, age group
  and program type filters come only through search.

## 1.7.2 – Dec. 17, 2026

- Drupal Canvas can offer this block (its settings are fully described). No change to pages.

## 1.7.1 – Dec. 14, 2026

- The listing carries the `meck_remote_events` cache tag, so a change to an event on any site
  refreshes it right away (Meck Cache Policy 1.1.0).

## 1.7.0 – Dec. 14, 2026

- "Show the number of events" ("Displaying 1 - 6 of 54") above the List view, for listings without
  the search bar (which shows its own count). Off by default; Meck Tabbed 1.6.0 turns it on for a
  tab's own Events listing.

## 1.6.4 – Dec. 13, 2026

- A meeting that will not be held shows "Will not be held" in the card's band, in place of In
  person, Online or Hybrid (Black light 1 band, white text 17.4:1). Read from the title: Legistar
  imports start it with "Will not be held:" (meck_legistar 1.0.1), and titles editors wrote as
  "Cancelled: …", "CANCELED - …" or "… (Cancelled)" are recognized too. The marker is taken off
  the card title, so a card never says "cancelled" (the Clerk's wording). "Postponed: …" shows
  "Postponed". Same in the JS Grid view.

## 1.6.3 – Dec. 12, 2026

- #992: the event date in the page title ("Lake Norman Marine Commission, Feb. 18, 2027 | …"), so
  each date of a recurring meeting has its own title. Only the default `[node:title]…` pattern is
  changed; a title typed in the event's Meta tags field wins.
- #993: event card date and place lines have a 1.5 line height (was 1.35).

## 1.6.2 – Dec. 10, 2026

- Departments help text: filters are inclusive, and ticking the site's own department lists all of the site's events (meck_search 1.9.2).

## 1.6.1 – Dec. 10, 2026

- The block is in the "Meck Listings" category in Layout Builder.

## 1.6.0 – Dec. 10, 2026

- Event Category and Departments add up (Mike, Dec. 10): the block shows Calendar events in the
  ticked categories plus Calendar events tagged with the ticked departments. Before, an event
  needed both, so a category's events from the Calendar site (which has no departments on them)
  never showed. The categories now go to meck_search's site filter (needs meck_search 1.9.1)
  instead of the view's category argument. Departments help text updated.

## 1.5.1 – Dec. 10, 2026

UX/UI round 3 (Mike, Dec. 10):

- Event card location and date lines are 16px (A-8; were 14px).

## 1.5.0 – Dec. 9, 2026

- Title heading level and style: after the title, "Heading level" ("Automatic (H2, or one below the
  tab heading in Meck Tabbed)", the default and today's behavior, or H1 to H6) and "Heading style"
  (how big the title looks, or hidden for screen readers) let the block sit anywhere on a page. The
  week and month labels and the event cards follow one level below the title, as before. Saved
  blocks do not change.

## 1.4.3 – Dec. 6, 2026

- The Grid's week and month headings start hidden in the page's HTML (they were empty H3s
  until JavaScript hid them in the List view). The Grid view shows them.

## 1.4.2 – Dec. 5, 2026

- Attendance bands now show for events another site indexed: the listing asks the search
  server for Attendance (and Address), which the view did not request, so every such card
  had an empty teal band. Events with no Attendance get no band.
- Hover tint 6% (band-colour text 4.69:1 or better).
- List view: the week and month headings are hidden (they belong to the Grid view), and the
  address only carries view, week and day in the Grid view.

## 1.4.1 – Dec. 5, 2026

- Calendar events indexed by another site are no longer loaded for card images (Search API
  logged an error for every such row).

## 1.4.0 – Dec. 5, 2026

- **Search bar** setting (off by default): keywords, Search and **Sort by** (Relevance, Soonest
  first, Latest first) in one row, then the results count (Figma Events 32:7193). The Grid view
  shows the same keyword matches. `?event_search=…&event_sort=…`.
- Cards match Figma Events: Hybrid events get the orange band (Light Orange darker 2, white text
  5.1:1) labelled "Hybrid"; the line under the title and the hover tint follow each card's band
  colour (teal, orange or purple; the tint keeps band-colour text at 4.5:1 or better).

## 1.3.0 – Dec. 5, 2026

- **Departments** setting: Calendar events show only when tagged with one of these departments
  (programs listed under their department). Empty: this site's department. The site's own
  events always show. Needs meck_search 1.6.0.

## 1.0.10

- One heading sequence with no skips (`MeckEventsListingBlock::levels()`): the
  title (H2, or inside Meck Tabbed where the tabs say), then the week and
  month labels and the list cards one level below it (at the start when the
  title is hidden), then the grid cards one level below the labels. Before,
  the labels were always H2 and the grid cards H4.

## 1.0.9

- Grid view opens on the first week that has events when the current week
  has none (and no week was saved), so a quiet or holiday week no longer
  looks like the grid is broken. Applies to the desktop week grid and the
  phone week strip.
- An empty week says "No events this week." with a "Next event: …" button
  that jumps to it (library 1.0.6).

## 1.0.8

- Grid view on desktop shows one week (the current week to start), not the
  whole month: one row of seven days with the same event chips and "+ more"
  list. Previous week / Next week replace Previous month / Next month; the
  heading reads "Week of …". Arrow keys move across days and into the next
  or previous week; Page Up / Page Down move a week. Phones keep the week
  strip (library 1.0.5).

## 1.0.7

- Meck Event pages get the same Schema.org eventAttendanceMode from their Attendance field as Event pages (`hook_metatags_alter()` handles both types).

## 1.0.6

- The event's Schema.org eventAttendanceMode (Meta tags) now comes from Attendance: In person → Offline, Online → Online, In person and online → Mixed. A value typed into the event's Meta tags still wins.

## 1.0.5

- Cards have a solid 2rem band across the top in the card colour, matching the Figma Events cards. It shows the new Attendance field: In person (teal), Online (purple), In person & online (dark blue). Events with no Attendance get an empty teal band.
- Calendar and clock icons are solid.
- Location shows for events from other sites too, from the indexed address and facility names.
- The address links to Google Maps (with a facility only, the facility name does).
- "United States" (and US/USA) is trimmed from addresses.

## 1.0.4

- Phone week strip: dots under each date show the day has events (one per
  event, up to 3). They follow the button colour, so they turn white on the
  selected day. Screen readers already get the count.

## 1.0.3

- Use AP style for card dates, calendar labels and event times.
- Format time ranges for the occurrence shown when its end is available.
- Share the formatter and year-aware cache handling with the other listing.

## 1.0.2

- Show linked facilities followed by the event address. Remove inferred meeting types.

## 1.0.1 (Nov 21, 2026)
Public view only. No new fields, content types, views, Search API or other
config; the module still installs no config.
- Cards use only fields the Event type already has. Removed the
  `field_event_location_type` idea and every line of code that read it.
- Type bar: "In person" when the event has a street address (Location >
  Address: Street address or Company) or a Facility (Location > Facility);
  "Online" when it has neither. The Address field's default value
  (Charlotte, NC, US) on its own is not a venue. No Hybrid: no field says it.
- Location line: the street address, else the Facility titles, else
  "Online"; then " | " and the Category (meeting type), as before.
- "Display images" now works: an image area at the top of each card from
  the event's existing Image field (field_image). No image, no image area.
  Alt text is the media's own alt text, or empty (decorative); never the
  file name.
- New component setting "Card-grid columns": 2, 3 or 4 (default 3). Wide
  screens use it; 64rem and below use 2 at most; 48rem and below (phones,
  320px, 200% zoom) use 1. Long words wrap instead of clipping.
- Grid view cards and the day list get the same image area.

## 1.0.0 (Nov 20, 2026)
- First release: Meck Events Listing Layout Builder block (Datum Events
  component / Event listing settings, Figma event cards, List and Grid views).
