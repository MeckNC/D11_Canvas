# Changelog

## 1.3.3 – Jan. 1, 2027

- A 4:3 preview image no longer runs over what is below the video.

## 1.3.2 – Dec. 17, 2026

- Drupal Canvas can offer this block (its settings are fully described). No change to pages.

## 1.3.1 – Dec. 10, 2026

- Editoria11y: the facade poster image is decorative (`role="presentation"`); the play button names the video.

## 1.3.0 – Dec. 9, 2026

- Width (Mike, Dec. 9): "Width in the column" (100%, 75%, 67%, 50%) and "Place the block" (Left,
  Middle, Right), the same settings as the Meck Text block (meck_component_base `BlockWidth`). A
  narrower video saved before stays centered. The module's own `BlockWidth` class and `width`
  library are removed.

## 1.2.1 – Nov. 15, 2026

Muted gray (Mike approved; brief drewb-muted-gray-29-modules, Jarvis 9:17 PM ET).

- The only #565c65 here was `--ryt-placeholder-fg`, a token declared for text on the
  #1b1b1b placeholder and not used by any rule. #5d594d would be 2.46:1 there, so it is now
  the closest passing MeckNC Colors color (CIEDE2000): County 2020 Cool Grey #a1a1a4, 6.68:1.
  Nothing on the page looks different.
- No update hook, no config change. Install: replace the module folder, then `drush cr`.

## 1.2.0 – Nov. 15, 2026

Theme-independent colors and type.

- The root .ryt resets the block roles; the default purple play button (teal
  hover) follows a .meck-colors--{group} section.
- The placeholder title uses --meck-type-paragraph-size (fallback 1.125rem).
- Requires `meck_component_base (>=1.5.0)`. Install: replace the module
  folder, then `drush updb -y` and `drush cr`. No update hook, no config
  change; saved blocks render as before.

## 1.1.8 – Nov. 14, 2026

- County 2020 colors in the CSS are written as `var(--meck-county-2020-*,
  #hex)`, so a color changed on the MeckNC Colors page reaches this
  component; the fallback hex keeps today's look when the token CSS is
  missing.
- Update `responsive_youtube_update_10103` turns on MeckNC Colors. Requires
  `meck_component_base (>=1.4.2)` and `meck_colors (>=1.0.2)`.

## 1.1.7 – Nov. 13, 2026

- **Width menu.** New **Width** select in the block form (after **Player
  options**): Full width (default), 75%, Two-thirds (67%) or Half (50%). A
  narrower video is centered in its column; on phones (640 px and less) it
  always uses the full width (`BlockWidth`, `responsive_youtube/width`,
  `css/width.css`). Existing blocks have no value and stay full width.
- Config schema: `width` on the block. No update hook. Still depends on
  `meck_component_base` and uses its heading library.

## 1.1.6 – Nov. 13, 2026

- **Watch how to update this component.** The Layout Builder configure form
  now calls `HowtoVideo::addToForm()`, so a **Watch how to update this
  component** button sits at the top of the form (above Title). It opens the
  shared accessible player from `meck_component_base` (captions on by
  default, transcript, Close and Esc). The button is a plain
  `type="button"`: it never submits, rebuilds or autosaves the form and
  stores no config.
- Ships the how-to video in this module: `howto/responsive_youtube.mp4` (1:59),
  `howto/responsive_youtube.vtt` captions and `howto/responsive_youtube.txt` transcript.
- No stored data or config changes; no update hook. Still depends on
  `meck_component_base` (heading library rules unchanged).

## 1.1.5 – Nov. 12, 2026

- Headings use the shared heading API in `meck_component_base` 1.2.0: the shared `HeadingSettingsTrait` and `Heading` class replace this module's copy of `HeadingSettingsTrait`, its `heading` component and its `heading_fallback` library and `css/heading-fallback.css` (the shared zero-specificity `meck_component_base/heading` library is attached instead).
- Settings use the six shared keys (`heading`, `heading_level`, `heading_display`, `heading_highlight`, `heading_center`, `heading_none`) instead of the nested `heading` mapping.
- The block form shows the shared "Title and intro" group: Title (optional), Heading level H1–H6, Display heading style (now also "Hidden (screen readers only)"), Highlight, Text align center and No heading, with the shared help text.
- "No heading" now always means no heading.
- Update hooks `responsive_youtube_update_10102`, `responsive_youtube_post_update_shared_heading_api`: install `meck_component_base` and move saved settings onto the shared keys, so existing pages keep the same heading text, level and classes.
- Depends on `meck_component_base:meck_component_base (>=1.3.0)`.
- Block Title is relabelled "Admin label (editors only)"; the core "Display title" checkbox is hidden.

## 1.1.4 (Oct. 29, 2026)

- AP Style (the county standard for public dates): The video title help text and component example now read
  "Board of County Commissioners meeting, Oct. 7, 2026".
- No update hook and no stored data changes.

## 1.1.3 (Oct. 23, 2026)

### Changed

- The block is listed under **Mecklenburg Components** in Layout Builder's
  "Add block" list and the block library.
- The field type is grouped under **Mecklenburg Components** in "Add
  field".

## 1.1.2 (Oct. 23, 2026)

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

## 1.1.1 (Oct. 23, 2026)

### Fixed

- Text no longer disappears when the site has no `basic_html` text format
  (for example a site whose HTML format is "Simple"). Each formatted text
  field now renders with the format saved alongside it; nothing assumes a
  format machine name, and new content starts with no format id so the
  editor's first allowed format is used.
- If a saved format has been deleted or disabled, the text is shown as plain
  text through the site's fallback format instead of being blanked, and one
  warning per module and format is logged (at most once a day) telling
  editors to re-save the block. Core's "Missing text format" alert is no
  longer triggered.
- A problem in one text field can no longer empty the whole block.

## 1.1.0 (Oct. 23, 2026)

- Heading settings, matching the meck theme (subheading / image-text): a
  **Title and heading** group in the block form and the formatter settings
  with **Title** (optional; empty renders no heading), **Heading level**
  (H1–H6, default H2), **Display heading style** ("Same as heading level" or
  H1–H6), **Highlight** (None or the meck colors) and **Text align center**.
  Markup: `<hN class="meckco-heading-M meckco-highlight <color>
  meckco-heading-text-align--center">` above the player (the formatter
  prints it once, above the first video). The accessible video title (iframe
  title, Play button name, optional caption below the player) is unchanged.
- Update 10101: adds the heading settings (empty title) to blocks and
  formatters; a block whose core title was displayed gets that text as an H2
  heading and the core title is hidden (same text, shown once). Covers the
  block layout, view displays and Layout Builder defaults and overrides.
- Minimal fallback CSS for the meck heading classes when the meck theme is not
  the active theme.
- Added a `version` to the info file.
- Fixed: one-click play for the click-to-load facade. Pressing Play now
  starts the video without a second click in the YouTube player, also in
  browsers that only allow autoplay inside a frame after a gesture in that
  frame (Safari, stricter Chrome/Firefox settings). The iframe is still
  created inside the click, now with `autoplay=1&playsinline=1&enablejsapi=1`
  and the page `origin`, and `allow="autoplay; encrypted-media;
  picture-in-picture; fullscreen; …"`; the YouTube IFrame API (loaded only
  after the press) calls `playVideo()` when the player is ready. Videos start
  with sound; if the browser blocks sound, the video plays muted and
  "Playing muted, use the player's volume to unmute" is shown under the
  player and announced (polite live region). Focus still moves into the
  player. If the API script is blocked (for example by a CSP), the
  `autoplay=1` iframe works as in 1.0.0.

## 1.0.0 (Oct. 22, 2026)

- Initial release.
