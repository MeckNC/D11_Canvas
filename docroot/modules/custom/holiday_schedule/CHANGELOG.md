# Changelog

## 1.1.1 – Dec. 17, 2026

- Drupal Canvas can offer this block (its settings are fully described). No change to pages.

## 1.1.0 – Dec. 1, 2026

- Color settings use the Meck color picker (CLAUDE.md), not plain lists of
  colors: Highlight, Background. The picker offers the same colors as
  before, so saved blocks look the same.
- Background is saved as a theme name (color-faded-purple, color-white,
  or none); holiday_schedule_post_update_meck_color_picker() rewrites saved
  settings; older values still render through the read-time mapping.

## 1.0.6 – Dec. 1, 2026

- Muted text uses the theme's muted color (var(--meck-block-muted, #5d594d))
  instead of a hard-coded gray, so it follows palette changes.

## 1.0.5 (Oct. 29, 2026)

- Dates now follow AP Style, the county standard for all public dates:
  Jan., Feb., Aug., Sept., Oct., Nov. and Dec. are abbreviated with a day;
  March, April, May, June and July are always spelled out; no ordinals;
  weekdays spelled out; the year is always shown (public record).
  Examples: "Thursday, Nov. 26, 2026"; multi-day closures read
  "Thursday, Dec. 24, to Saturday, Dec. 26, 2026".
- New `src/ApDate.php` helper (copied into this module, no dependency on any
  other module). `<time datetime>` attributes stay machine-readable ISO.
- No update hook and no stored data changes.

## 1.0.4 (Oct. 23, 2026)

### Changed

- The block is listed under **Mecklenburg Components** in Layout Builder's
  "Add block" list and the block library.

## 1.0.3 (Oct. 23, 2026)

### Fixed

- The heading did not show when the title was typed only in the block's own
  **Title** field (the one Layout Builder pre-fills with the block name) and
  the component's Heading field was left empty. The block rendered only its
  own Heading field, so the H2 was missing. Now an empty Heading field uses the
  block Title, at the chosen heading level and style. This is read at render
  time, so blocks saved with older versions get their heading without being
  re-saved and no update hook is needed.
- New **No heading (the page title already says it)** checkbox, for blocks
  that should have no heading at all.
- Checking the core **Display title** box no longer prints the title twice:
  the Title becomes the component heading and the core title stays hidden.
- The Layout Builder preview has an editor note when the block Title is used
  as the heading.

## 1.0.2 (Oct. 23, 2026)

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

## 1.0.1 (Oct. 23, 2026)

### Added

- Shared title settings (`HeadingSettingsTrait`, same as job_listings,
  board_vacancies and image_long_description): Title, Heading level H1 to H6
  (default H2), Display heading style, Highlight (including None) and Text
  align center, using the meck classes `meckco-heading-N`,
  `meckco-highlight <color>` and `meckco-heading-text-align--center`.
  Inner headings stay one level below the title.
- Config schema `holiday_schedule.heading_settings` and `css/heading.css` fallback.

### Changed

- Heading level options are now `1` to `6` (H1 was added). Existing `h2`/`h3`
  values are read as `2`/`3`, so no update hook is needed.
- Tested again on Drupal 10.6 and 11.4 with axe: 0 violations in the module.

## 1.0.0 (Oct. 23, 2026)

- First release: "Holiday and closure schedule" Layout Builder block and SDC
  component `holiday_schedule:holiday-schedule`. Up to 6 services, holidays
  sorted by date, one status per service (with optional text), an automatic
  status key, a table on wide containers and cards on narrow ones, a callout,
  a calendar link, and an option to hide past holidays.
- Tested on Drupal 10.6 and 11.4 (Olivero, Claro), with 0 axe violations.
