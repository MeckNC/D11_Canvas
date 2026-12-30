# Changelog


## 1.2.5 – Dec. 30, 2026

- The copy icon is Solid; Regular icons are no longer shipped.

## 1.2.4 – Dec. 12, 2026

- #994: a related-event card whose event has no type (In person, Online or Hybrid) has no type
  band; it showed an empty navy bar.
- #993: the type band text is 15px (was 14px) and card date and place lines have a 1.5 line
  height.

## 1.2.3 – Dec. 10, 2026

- The event page's centered reading column (52rem, margin auto) keys on meck_layouts 2.0.43's
  `meck-section--empty-column-two` instead of an invalid nested `:has()`.

## 1.2.2 – Dec. 10, 2026

UX/UI round 3 (Mike, Dec. 10):

- Event page with an empty side column: one centered reading column (C-7, with meck_layouts
  2.0.42). Related events fill the row (3 events use the full width, not 3 of 4 tracks).
- Section headings (`.meck-event-h2`) use the Typography card title color #213F7D, not #283E79
  (RC-5).

## 1.2.1 – Dec. 9, 2026

- The event title band and the related-events band use the same page column as
  the header and the body (`--meck-page-inset`), instead of a 76rem column.

## 1.2.0 – Dec. 7, 2026

- #586: AP style dates and times on event pages: the date under the title, the other dates and
  the related events list read "Tuesday, Dec. 8" (the year only when not this year), times "6 to
  8 p.m." ("to", a shared a.m./p.m.), noon and midnight, "All day" for all-day events. Dates are
  in <time datetime>. The cache never outlives Dec. 31. The Event date field formatter matches.

## 1.1.2 – Dec. 6, 2026

- The Share dialog is its own template and theme hook (`meck_event_share`), so the news title
  band uses the same dialog.

## 1.1.1 – Dec. 6, 2026

- Share dialog: the social links that open a new tab say so to screen readers (#365).

## 1.1.0 – Dec. 5, 2026

- **The event page (Figma "Events").** New Layout Builder blocks (category
  Meck Event):
  - **Banner:** the title (H1), the next date and time ("Thursday, April 2,
    2026 / 2 p.m. - 3:30 p.m."), and the Sign Up, Add to Calendar, Join
    Online and Share buttons. Share opens a dialog with LinkedIn, WhatsApp, X,
    Facebook, Threads, Email and a copy-the-address box.
  - **Info message and locations:** the event's places (with links to the
    facility page or a map).
  - **Event contacts:** name with email and phone chips.
  - **Future dates:** the event's other upcoming dates and the upcoming
    dates of events in the same Series (linked), each with Sign up and Add to
    Calendar.
  - **Related events:** three upcoming events in the same category (others
    when too few), on cards with an In person (teal), Online (purple) or
    Hybrid (orange) bar.
- **Add to Calendar:** `/meck-event/{node}/calendar/{start}` downloads one
  date as an .ics file, with its own time and place.
- **Update 10002** (and install) sets the Meck Event default layout: banner;
  main column (info and locations, details, contacts) beside Future dates;
  related events. Members: add Commissioner cards (Compact) to the main
  column of an event.
- Times are AP style (2 p.m., 3:30 p.m., noon).

## 1.0.0 – Dec. 4, 2026

- Dates (own time, place, Sign up and Join online links, note), Series, Join
  Online link, Info message and Event contacts; In person / Online / Hybrid
  and the Event datetime filled in from Dates; old dates copied in.
