# Changelog


## 1.2.2 – Dec. 17, 2026

- Drupal Canvas can offer this block (its settings are fully described). No change to pages.

## 1.2.1 – Dec. 7, 2026

- Apply and Learn more link text: up to 80 characters (was 40).

## 1.2.0 – Dec. 1, 2026

- Color settings use the Meck color picker (CLAUDE.md), not plain lists of
  colors: Highlight, Background, Accent. The picker offers the same colors as
  before, so saved blocks look the same.
- board_vacancies_post_update_meck_color_picker() rewrites saved
  settings; older values still render through the read-time mapping.

## 1.1.1 – Dec. 1, 2026

- Muted text uses the theme's muted color (var(--meck-block-muted, #5d594d))
  instead of a hard-coded gray, so it follows palette changes.

## 1.1.0 – Nov. 11, 2026

Admin usability fixes (Layout Builder block forms).

- Block form: the core block Title field is now labelled **Admin label (editors only)**, with a note on when visitors can see it. Heading help text says "Admin label" instead of "block Title".
- Heading fields use the same wording as every Meck component: **Display heading style**, **Highlight**, **Text align center**, **No heading** (the old "the page title already says it" moved into the help text), grouped in an open **Title and intro** section.
- Repeating items are collapsible sections, closed by default. The summary line shows the item's name ("Board 3" style while empty). A new or empty item, the item an Add/Move/Remove button just acted on, and an item with a validation error open automatically.
- The Intro editor is smaller (4 rows, compact editor height).
- Headings use the shared `meck_component_base/heading` library instead of this module's copy (`css/heading.css` and the `heading` library are removed; the CSS was identical). Depends on `meck_component_base`. Update hook `board_vacancies_update_10101` installs it on sites that do not have it.
- Saved block settings keep the same keys and values; no stored data changes.

## 1.0.4 (Oct. 29, 2026)

- Dates now follow AP Style, the county standard for all public dates:
  Jan., Feb., Aug., Sept., Oct., Nov. and Dec. are abbreviated with a day;
  March, April, May, June and July are always spelled out; no ordinals;
  weekdays spelled out; the year is always shown (public record).
  Example: "Nov. 20, 2026" (was "November 20, 2026" or "Nov 20, 2026").
- New `src/ApDate.php` helper (copied into this module, no dependency on any
  other module). `<time datetime>` attributes stay machine-readable ISO.
- No update hook and no stored data changes.

## 1.0.3 (Oct. 23, 2026)

### Changed

- The block is listed under **Mecklenburg Components** in Layout Builder's
  "Add block" list and the block library.

## 1.0.2 (Oct. 23, 2026)

### Fixed

- The heading did not show when the title was typed only in the block's own
  **Title** field (the one Layout Builder pre-fills with the block name) and
  the component's Heading field was left empty. Now an empty heading uses the
  block Title, at the chosen heading level and style. This is read at render
  time, so blocks saved with older versions get their heading without being
  re-saved and no update hook is needed.
- New **No heading (the page title already says it)** checkbox, for blocks
  that should have no heading at all (`heading_none` in the block settings
  schema).
- Checking the core **Display title** box no longer prints the title twice:
  the Title becomes the component heading and the core title stays hidden.
  Blocks saved earlier with **Display title** on keep their single core title
  until they are re-saved.
- The Layout Builder preview has an editor note when the block Title is used
  as the heading.

## 1.0.1 (Oct. 23, 2026)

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

## 1.0.0 (Oct. 23, 2026)

- First release: "Board and commission vacancies" Layout Builder block and
  SDC component `board_vacancies:board-vacancies`. One card per board:
  seats open, what the board does, requirements, term, meetings, deadline,
  and Apply and Learn more links that name the board for screen readers.
- Boards ordered by deadline (soonest first) or as entered. After a
  deadline passes, hide the board or show "Applications closed" with no
  Apply link. Optional intro, tag, contact email/phone and footnote.
- Shared title settings (HeadingSettingsTrait): Title, Heading level H1-H6,
  Display heading style, Highlight color, Text align center, with config
  schema. Background (`colors.bgColor`) and accent (`colors.primaryColor`)
  use the meck theme colors.
- No JavaScript, no fields, no entity or media types. Example content only.
- Tested on Drupal 10.6 and 11.4 (Olivero, Claro), with 0 axe violations.
