# Changelog


## 1.2.2 – Dec. 17, 2026

- Drupal Canvas can offer this block (its settings are fully described). No change to pages.

## 1.2.1 – Dec. 7, 2026

- #570: "Last checked" and "Last successful retrieval" read in AP style, "Dec. 7, 1:20 a.m." (no
  seconds or time zone; the year only when not this year), in <time datetime>. The refresh button
  reloads this server-rendered text, so there is no separate JavaScript formatting.

## 1.1.0 – Nov. 26, 2026

- The AirNow API key is entered on **Configuration > Meck Components > Keys and settings** (Air quality tab) with the other component keys. New dependency: meck_keys 1.2.0.
- Update 10003 moves a key entered on the Air quality settings page to Keys and settings and removes the old copy. It is never printed or logged.
- The Air quality settings page keeps the ZIP code and shows where the key comes from, with a link to Keys and settings. settings.php and the `MECK_AIRNOW_API_KEY` environment variable still take priority.

## 1.0.8 – Nov. 14, 2026

- The CSS has no County 2020 palette colors (the AQI category colors are the
  EPA scale and stay as they are), so it is unchanged.
- Update `meck_air_quality_update_10002` turns on MeckNC Colors. Requires
  `meck_component_base (>=1.4.2)` and `meck_colors (>=1.0.2)`.

## 1.0.7 – Nov. 13, 2026

- **Watch how to update this component.** The Layout Builder configure form
  now calls `HowtoVideo::addToForm()`, so a **Watch how to update this
  component** button sits at the top of the form (above Title). It opens the
  shared accessible player from `meck_component_base` (captions on by
  default, transcript, Close and Esc). The button is a plain
  `type="button"`: it never submits, rebuilds or autosaves the form and
  stores no config.
- Ships the how-to video in this module: `howto/meck_air_quality.mp4` (1:28),
  `howto/meck_air_quality.vtt` captions and `howto/meck_air_quality.txt` transcript.
- No stored data or config changes; no update hook. Still depends on
  `meck_component_base` (heading library rules unchanged).

## 1.0.6 – Nov. 12, 2026

- The "Title and intro" group uses the shared heading fields from `meck_component_base`: Title (optional; empty shows "Air Quality Data"), Heading level, Display heading style, Highlight and Text align center, with the shared help. Levels are H2 to H5 (was H2 to H4), because the day cards use the next level down and the refresh address takes 2 to 5. There is no "No heading": the block always has a heading.
- The heading prints the shared style classes and loads `meck_component_base/heading`.
- Block Title uses the shared `Heading::adminLabelField()`, which also hides the core "Display title" checkbox.
- Update hooks: `meck_air_quality_update_10001` installs `meck_component_base` on sites without it; `meck_air_quality_post_update_shared_heading_api` saves the level as text and adds the new heading settings empty, so pages look the same.
- Depends on `meck_component_base:meck_component_base (>=1.3.0)`.

## 1.0.5 – Nov. 11, 2026

Admin usability fixes (Layout Builder block forms).

- Block form: the core block Title field is now labelled **Admin label (editors only)**, with a note on when visitors can see it. Heading help text says "Admin label" instead of "block Title".
- Heading fields are in an open **Title and intro** section (Title, Heading level). `blockSubmit()` reads them from the group; saved keys unchanged.

## 1.0.3 – 2026-11-07
- Explicit missing-pollutant rows (no invented values); compact mobile spacing and aligned responsive forecast rows.
## 1.0.2 – 2026-11-07
- Switch retired AirNow forecast-by-ZIP endpoint to current ZIP-filtered endpoint; remove obsolete distance parameter. No layout, key resolution, current AQI or styling changes.
## 1.0.1 – 2026-11-07
- Move the block picker category to AQ Widgets. Plugin ID and instance settings unchanged.
## 1.0.0 – 2026-11-06
- Initial release: Air quality block (current AQI + dated ozone/PM2.5 forecast), server-side cached feeds, private key handling, scoped CSS, optional quiet refresh.
