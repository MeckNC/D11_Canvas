# Changelog

## 1.1.3 – Dec. 17, 2026

- Drupal Canvas can offer this block (its settings are fully described). No change to pages.

## 1.1.2 – Dec. 14, 2026

- Images load lazily. The current camera image starts loading when the widget comes within
  300px of the screen (it stays hidden until it loads, so native lazy loading would never
  start it); the reference photo and landmark diagram use `loading="lazy"`.

## 1.1.1 – Dec. 7, 2026

- #570: "Last checked" and "Last successful retrieval" read in AP style, "Dec. 7, 1:20 a.m." (no
  seconds or time zone; the year only when not this year), in <time datetime>. The refresh button
  reloads this server-rendered text, so there is no separate JavaScript formatting.

## 1.0.20 – Dec. 2, 2026

- The AQ widgets are offered in Layout Builder and Block layout only on the
  Air Quality site (site key airquality or aq). Blocks already placed
  elsewhere keep rendering. `$settings['meck_aq_widgets_everywhere'] = TRUE`
  offers them on any site.

## 1.0.19 – Nov. 26, 2026

- The AirNow exchange link is a Meck Button (White Orange).

## 1.0.16 – Nov. 15, 2026

Theme-independent type.

- Small text and the month heading use --meck-type-small-size /
  --meck-type-paragraph-size with the old literals as fallbacks. EPA AQI
  colors are unchanged.
- Install: replace the module folder, then `drush updb -y` and `drush cr`.
  No update hook, no config change; saved blocks render as before.

## 1.0.15 – Nov. 14, 2026

- The CSS has no County 2020 palette colors (the AQI category colors are the
  EPA scale and stay as they are), so it is unchanged.
- Update `meck_aq_data_widgets_update_10002` turns on MeckNC Colors.
  Requires `meck_component_base (>=1.4.2)` and `meck_colors (>=1.0.2)`.

## 1.0.14 – Nov. 13, 2026

- **Watch how to update this component.** The Layout Builder configure form
  now calls `HowtoVideo::addToForm()`, so a **Watch how to update this
  component** button sits at the top of the form (above Title). It opens the
  shared accessible player from `meck_component_base` (captions on by
  default, transcript, Close and Esc). The button is a plain
  `type="button"`: it never submits, rebuilds or autosaves the form and
  stores no config.
- Ships the how-to video in this module: `howto/meck_aq_data_widgets.mp4` (1:40),
  `howto/meck_aq_data_widgets.vtt` captions and `howto/meck_aq_data_widgets.txt` transcript.
- No stored data or config changes; no update hook. Still depends on
  `meck_component_base` (heading library rules unchanged).

## 1.0.13 – Nov. 12, 2026

- All six AQ widget blocks use the shared heading fields from `meck_component_base` in "Title and intro": Title (optional; empty shows the widget's usual title), Heading level H2 to H6 (was H2 to H4), Display heading style, Highlight and Text align center, with the shared help. There is no "No heading": each widget always has a heading.
- Headings print the shared style classes and load `meck_component_base/heading`. Inner headings stay one level down, at most H6. The station map accepts H2 to H6; its heading style options are not applied yet (it uses property_map's renderer).
- Block Title uses the shared `Heading::adminLabelField()`, which also hides the core "Display title" checkbox. The Import/export link already opens in a new tab.
- Update hooks: `meck_aq_data_widgets_update_10001` installs `meck_component_base` on sites without it; `meck_aq_data_widgets_post_update_shared_heading_api` saves the level as text and adds the new heading settings empty on all six blocks, so pages look the same.
- Depends on `meck_component_base:meck_component_base (>=1.3.0)`.

## 1.0.12 – Nov. 11, 2026

Admin usability fixes (Layout Builder block forms).

- Block form: the core block Title field is now labelled **Admin label (editors only)**, with a note on when visitors can see it. Heading help text says "Admin label" instead of "block Title".
- Heading fields (and the Current AQI explanatory text) are in an open **Title and intro** section; saved keys unchanged.
- "Import/export saved locations" is a real button with space around it (new `block_form` library) and opens in a new tab so unsaved Layout Builder work is not lost.

# 1.0.10 — November 8, 2026 (candidate C, supersedes uninstalled candidates A/B)
- Visibility camera: reference-scene paragraph no longer repeated in the landmark long description; landmark image aria-describedby now references the first scene paragraph plus its own description.
- Station map + readings (maq_map): same outer border/radius/padding as Current AQI via .aqw-frame; removed the same two routine lines (initial + refreshed meta). Map, cards, search, pins, refresh, notes and timestamps unchanged.
- Current AQI indicator only: removed the routine "Source checked; readings may be unchanged. Retrieval age…backoff." line and "Observation times not shown…" line (initial render and refreshed region). Timestamps, refresh, stale/failed/backoff/cache notes, other blocks unchanged.

# 1.0.9 — November 8, 2026
- Built on the installed 1.0.8 (timing/refresh/lock) source, all preserved. Current AQI indicator (maq_current): optional per-block plain-text "Explanatory text". When set: equal two columns at >=48rem (indicator left, text right); stacked text-first below. Empty = installed 1.0.8 markup. Intro lives inside the refreshable reading region.

# 1.0.2 — November7,2026
- Activate real camera/reference images by default, with checked scene/landmark descriptions and honest
  missing current-condition text limitation; no editorial gate hiding functional images.
- Bundle official six-station AQS registry and real Census county outline, with provenance/datum handling.
- Add keyboard Locate, current selected-station summary, Escape and independent map instances.
- Preserve working current AQI, monitoring table, weather, independent Bar/Dial, plugin IDs and source cache.

## 1.0.11
- New `maq_recent` block (AQ Widgets): Recent AQI calendar + Highest Daily AQIs from live public feeds.
  New: src/Recent.php, src/RecentFeed.php, src/RecentBuilder.php, src/Plugin/Block/RecentAqiBlock.php,
  templates/meck-aq-recent.html.twig, css/recent.css, js/recent.js, exchange/*.json + exchange/README.md, RECENT-1.0.11.md.
- Changed: info (1.0.11), services, libraries (`recent`), schema (`block.settings.maq_recent`), theme hook,
  AqBlockBase (exchange link also on maq_recent). Existing widgets unchanged.
