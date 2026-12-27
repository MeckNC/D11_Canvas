# Changelog

## 1.2.3 – Dec. 27, 2026

- An empty header cell of a table shows as an ordinary empty cell.

## 1.2.2 – Dec. 27, 2026

- Fixed: a second table under one heading took the first table's hidden caption.

## 1.2.1 – Dec. 27, 2026

- Headings and text follow the Meck typography styles (color, size, line height) instead of the component's own purple and sizes.

## 1.2.0 – Dec. 27, 2026

- Tables in the document text show as the County responsive table (Responsive Table Builder): stacked cards on phones, header cells tied to their columns. A table with no caption takes the heading right above it as a hidden caption. Editors keep ordinary tables in the text. Tables with merged cells or more than 10 columns are left as they are.

## 1.1.1 – Dec. 17, 2026

- Drupal Canvas can offer this block (its settings are fully described). No change to pages.

## 1.1.0 – Dec. 1, 2026

- Color settings use the Meck color picker (CLAUDE.md), not plain lists of
  colors: Highlight, Background. The picker offers the same colors as
  before, so saved blocks look the same.
- Background is saved as a theme name (color-faded-purple, color-white,
  or none); pdf_alternative_post_update_meck_color_picker() rewrites saved
  settings; older values still render through the read-time mapping.

## 1.0.5 – Dec. 1, 2026

- Muted text uses the theme's muted color (var(--meck-block-muted, #5d594d))
  instead of a hard-coded gray, so it follows palette changes.

## 1.0.4 (Oct. 29, 2026)

- Dates now follow AP Style, the county standard for all public dates:
  Jan., Feb., Aug., Sept., Oct., Nov. and Dec. are abbreviated with a day;
  March, April, May, June and July are always spelled out; no ordinals;
  weekdays spelled out; the year is always shown (public record).
  Example: "Aug. 14, 2026".
- New `src/ApDate.php` helper (copied into this module, no dependency on any
  other module). `<time datetime>` attributes stay machine-readable ISO.
- No update hook and no stored data changes.

## 1.0.3 (Oct. 23, 2026)

### Changed

- The block is listed under **Mecklenburg Components** in Layout Builder's
  "Add block" list and the block library.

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
- Config schema `pdf_alternative.heading_settings` and `css/heading.css` fallback.

### Changed

- Heading level options are now `1` to `6` (H1 was added). Existing `h2`/`h3`
  values are read as `2`/`3`, so no update hook is needed.
- Tested again on Drupal 10.6 and 11.4 with axe: 0 violations in the module.

## 1.0.0 (Oct. 23, 2026)

- First release: "Accessible PDF alternative" Layout Builder block, SDC
  component `pdf_alternative:pdf-alternative`, an automatic "On this page"
  list, heading levels shifted to sit under the title, and an "Other formats"
  panel.
- Tested on Drupal 10.6 and 11.4 (Olivero, Claro), with 0 axe violations.
