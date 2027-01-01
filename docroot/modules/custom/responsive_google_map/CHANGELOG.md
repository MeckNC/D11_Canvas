# Changelog

## 1.6.0 – Jan. 1, 2027

- Takes maps made in Google My Maps (`google.com/maps/d/…?mid=`), such as the commissioner district
  maps: the link or the "Embed on my site" code. "Open in Google Maps" opens that map. There is no
  "Get directions" link, because such a map has many places. Saved maps do not change.


## 1.5.1 – Dec. 17, 2026

- Drupal Canvas can offer this block (its settings are fully described). No change to pages.

## 1.5.0 – Dec. 11, 2026

- Every map (block and field) uses Google's keyless embed, as the Meck property maps have since
  1.2.2. Google refused the Maps Embed API key on the Stage addresses (the key is limited to
  certain websites), so maps showed "Google Maps Platform rejected your request" instead of the
  map. Pasted embed code was already keyless. `MapRenderer::build()` takes `use_key` to use the
  key again once it allows every address the sites run on. No update hook; saved maps change
  only in the iframe address.

## 1.4.0 – Dec. 9, 2026

- Width (Mike, Dec. 9): "Width in the column" (100%, 75%, 67%, 50%) and "Place the block" (Left,
  Middle, Right), the same settings as the Meck Text block (meck_component_base `BlockWidth`).
  "Same width as the text" (46rem, 1.3.0) is removed: maps saved with it fill their column. A
  narrower map saved before stays centered. The module's own `BlockWidth` class and `width`
  library are removed.

## 1.3.0 – Dec. 9, 2026

- **Width: "Same width as the text".** A new choice in the block's Width menu: the map is as
  wide as a paragraph of running text (the theme's `--meck-measure`, 46rem) and stays at the
  column's left edge, so it lines up with the text above it.
- **Location text and links above the map.** A new block setting, "Location text and links":
  Below the map (default) or Above the map. Above, the address, "Open in Google Maps" and
  "Get directions" come before the map, and "Skip map" goes to an "End of map" marker after
  it (shown only while it has focus).
- Config schema: `info_position` on the block. No update hook; saved blocks have no value and
  render as before.

## 1.2.2 – Dec. 7, 2026

- `MapRenderer::build()` takes `keyless` to use the keyless embed even when an API key is set.

## 1.2.1 – Nov. 26, 2026

- The "Load interactive map" button is a Meck Button (Solid Orange).

## 1.2.0 – Nov. 26, 2026

- The optional Maps Embed API key is entered on **Configuration > Meck Components > Keys and settings** (Google Map tab). New dependency: meck_keys 1.2.0.
- Update 10104 moves a key saved on the Google Map settings page into Keys and settings and empties the configuration value, so the key is no longer exported. `$config['responsive_google_map.settings']['api_key']` in settings.php still wins.

## 1.1.7 – Nov. 15, 2026

Theme-independent colors and type.

- The facade title uses --meck-type-paragraph-size (fallback 1.125rem).
- Requires `meck_component_base (>=1.5.0)`. Install: replace the module
  folder, then `drush updb -y` and `drush cr`. No update hook, no config
  change; saved blocks render as before.

## 1.1.6 – Nov. 14, 2026

- The CSS has no County 2020 palette colors, so it is unchanged.
- Update `responsive_google_map_update_10103` turns on MeckNC Colors.
  Requires `meck_component_base (>=1.4.2)` and `meck_colors (>=1.0.2)`.

## 1.1.5 – Nov. 13, 2026

- **Width menu.** New **Width** select in the block form (after the map
  settings): Full width (default), 75%, Two-thirds (67%) or Half (50%). A
  narrower map is centered in its column; on phones (640 px and less) it
  always uses the full width (`BlockWidth`, `responsive_google_map/width`,
  `css/width.css`). Existing blocks have no value and stay full width.
- Config schema: `width` on the block. No update hook. Still depends on
  `meck_component_base` and uses its heading library.

## 1.1.4 – Nov. 13, 2026

- **Watch how to update this component.** The Layout Builder configure form
  now calls `HowtoVideo::addToForm()`, so a **Watch how to update this
  component** button sits at the top of the form (above Title). It opens the
  shared accessible player from `meck_component_base` (captions on by
  default, transcript, Close and Esc). The button is a plain
  `type="button"`: it never submits, rebuilds or autosaves the form and
  stores no config.
- Ships the how-to video in this module: `howto/responsive_google_map.mp4` (1:54),
  `howto/responsive_google_map.vtt` captions and `howto/responsive_google_map.txt` transcript.
- No stored data or config changes; no update hook. Still depends on
  `meck_component_base` (heading library rules unchanged).

## 1.1.3 – Nov. 12, 2026

- Headings use the shared heading API in `meck_component_base` 1.2.0: the shared `HeadingSettingsTrait` and `Heading` class replace this module's copy of `HeadingSettingsTrait`, its `heading` component and its `heading_fallback` library and `css/heading-fallback.css` (the shared zero-specificity `meck_component_base/heading` library is attached instead).
- Settings use the six shared keys (`heading`, `heading_level`, `heading_display`, `heading_highlight`, `heading_center`, `heading_none`) instead of the nested `heading` mapping.
- The block form shows the shared "Title and intro" group: Title (optional), Heading level H1–H6, Display heading style (now also "Hidden (screen readers only)"), Highlight, Text align center and No heading, with the shared help text.
- "No heading" now always means no heading.
- Update hooks `responsive_google_map_update_10102`, `responsive_google_map_post_update_shared_heading_api`: install `meck_component_base` and move saved settings onto the shared keys, so existing pages keep the same heading text, level and classes.
- Depends on `meck_component_base:meck_component_base (>=1.3.0)`.
- Block Title is relabelled "Admin label (editors only)"; the core "Display title" checkbox is hidden.

## 1.1.2 (23 Oct 2026)

### Changed

- The block is listed under **Mecklenburg Components** in Layout Builder's
  "Add block" list and the block library.
- The field type is grouped under **Mecklenburg Components** in "Add
  field".

## 1.1.1 (23 Oct 2026)

### Fixed

- The heading did not show when the title was typed only in the block's own
  **Title** field (the one Layout Builder pre-fills with the block name) and
  the component's heading **Title** (under "Title and heading") was left
  empty. Now an empty heading uses the block Title, at the chosen heading
  level and style. This is read at render time, so blocks saved with older
  versions get their heading without being re-saved and no update hook is
  needed.
- New **No heading (the page title already says it)** checkbox, for blocks
  that should have no heading at all (`heading_none` in the block settings
  schema).
- Checking the core **Display title** box no longer prints the title twice:
  the Title becomes the component heading and the core title stays hidden.
  Blocks saved earlier with **Display title** on keep their single core title
  until they are re-saved.
- The core **Display title** box is now always switched off on save (before,
  it stayed on when the heading Title was empty).

## 1.1.0 (23 Oct 2026)

- Heading settings, matching the meck theme (subheading / image-text): a
  **Title and heading** group in the block form and the formatter settings
  with **Title** (optional; empty renders no heading), **Heading level**
  (H1–H6, default H2), **Display heading style** ("Same as heading level" or
  H1–H6), **Highlight** (None or the meck colors) and **Text align center**.
  Markup: `<hN class="meckco-heading-M meckco-highlight <color>
  meckco-heading-text-align--center">` above the map (the formatter prints it
  once, above the first map). The map title (iframe title) is unchanged.
- Update 10101: adds the heading settings (empty title) to blocks and
  formatters; a block whose core title was displayed gets that text as an H2
  heading and the core title is hidden (same text, shown once). Covers the
  block layout, view displays and Layout Builder defaults and overrides.
- Minimal fallback CSS for the meck heading classes when the meck theme is not
  the active theme.
- Added a `version` to the info file.

## 1.0.0 (22 Oct 2026)

- Initial release.
