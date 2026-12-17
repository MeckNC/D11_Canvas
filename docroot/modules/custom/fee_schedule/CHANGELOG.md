# Changelog

## 1.5.1 – Dec. 17, 2026

- Drupal Canvas can offer this block (its settings are fully described). No change to pages.

## 1.5.0 – Dec. 11, 2026

Fees from a CSV file, for long schedules such as the Public Health fee schedule (472 fees),
which outgrew the 200-fee block and lived in embedded JavaScript.

- **Fee data** group: "Where the fees come from" is *Entered in this block (up to 200
  fees)* (as before, the default) or *A CSV file (any number of fees)*. A CSV is a local
  Document media item chosen with the Meck media picker ("Choose document"). Acquia DAM
  documents are not offered: Edit rows saves new files, which only a local file can take.
- The first row names the columns, in any order: Code, Description, Cost, Program,
  Service area (also Unit, Notes). Description and Cost are required. Rows show in the
  file's order in one table; Service area is the category filter. "163.57" shows as
  "$163.57", "1.50-3.00" as "$1.50–$3.00". Excel's "CSV UTF-8" and plain "CSV" both read.
- Optional **Code** and **Program** columns (shown when the file uses them) and
  **Service / Fee column headings** (for example "Treatment or service", "FY 27 fee").
- Under the file picker (editors only): "N fees read", **Download current CSV** (an
  editor-only download route; visitors get no link to the file), **Edit rows** (opens in
  a new tab) and the **file check**: rows with no description or cost, costs that are
  not amounts, exact duplicates, the same code and description with different costs, and
  rows that differ only in capitals or spacing. Warnings only; they never block a save.
- **Edit rows** page (`/admin/content/fee-schedule/{media}/rows`, media update access):
  find a row, edit any cell, Delete / Undo per row (the status, "Changed", "Deleted",
  "New" or "Check cost", to the right of the button), Add a row (warns about an exact
  duplicate), an unsaved-changes bar, **Save new version** and Discard. Saving writes a
  new CSV file on a new media revision with a log of the changes; the earlier file stays
  on the earlier revision. The rows travel as one JSON field, so 472 rows never hit
  `max_input_vars`. A save made meanwhile in another tab is not overwritten.
- **Fees effective line (optional)**: "Fees effective November 2026." under the table and
  at the end of the printout.
- Printout: **line above the title** (for example "Mecklenburg County Public Health") and
  **"Complete schedule — all N fees." / "Printed DATE."** (today's date, set when the
  page is printed). New blocks have the count on; saved blocks keep their printout
  unchanged. A file-based schedule prints without the dates box and intro, with centered
  light headings and gray rules, as the FY 2027 printout.
- No update hook. Install: replace the module folder, then `drush cr` (the new routes
  need the cache clear).

## 1.4.8 – Dec. 10, 2026

- Buttons look like Meck buttons again (Mike, Dec. 10): the component's link rule
  (`a:not(.usa-button)`) also styled its Meck buttons (`.meck-button`), so they showed as an
  underlined link color on a button background. The rule now skips `.meck-button`.

## 1.4.7 – Nov. 26, 2026

- The fallback Print button class is a Meck Button (White Orange).

## 1.4.6 – Nov. 15, 2026

Muted gray (Mike approved; brief drewb-muted-gray-29-modules, Jarvis 9:17 PM ET).

- Muted text uses MeckNC Colors County 2020 Dark Grey #5d594d instead of the off-palette
  #565c65 (root `--meck-block-muted` reset and `var(--meck-block-muted, …)` fallbacks).
  7.0:1 on white (was 6.7:1); #5d594d is darker, so every light background gains contrast.
  Muted text on the 7 mid-tone tints keeps #3d4551 from meck_component_base.
- No update hook, no config change. Install: replace the module folder, then `drush cr`.

## 1.4.5 – Nov. 15, 2026

The Print button label is Poppy red on white, and its hover passes.

- Print on white (Checker FAIL, Nov. 15, 5:25 PM ET): the meck theme rule
  `.bg-meckco-color-white span { color: #333 }` (also faded purple and
  overlay gray) hit the Print label, which is a `<span>`. On white it read
  #333333 instead of Poppy red (adjusted) #d93838, and on hover it stayed
  #333333 on the #d93838 fill (2.751:1). On faded purple and overlay gray
  the hover was #333333 on the #811818 fill (1.25:1).
- Fix (fee-schedule.css only, no `!important`, theme not changed):
  `.fee .usa-button.fee__print span` (specificity 0-3-1, beats 0-1-1) takes
  the button's color in every state. The theme-color Print button (white or
  no background) also sets its own colors, so it no longer depends on which
  theme build or CSS order is live: #d93838 text and border (4.592:1), white
  text on a #d93838 fill on hover and press (4.592:1). Its focus ring is
  link blue #1a4480 (9.622:1 on white; was the theme's #2491ff, 3.197:1),
  like the tinted buttons.
- Same cause, same file: the plain column-heading label that shows when
  JavaScript is off (`th > span[data-fee-sort-plain]`) was #333333 on the
  purple header (1.3:1) on white, faded purple and overlay gray. It now
  takes the header's white (axe color-contrast 0).
- Tints unchanged: the custom (#811818) Print button on the 7 tints and
  light_turquoise_50 measures the same as 1.4.4 (lowest 4.765:1 on
  county_blue_600, focus ring #1a4480).
- Test: PrintButtonOnWhiteTest (unit; reads the component CSS). Three of
  its four tests fail on 1.4.4 (the tints test passes on both).
  FeeScheduleMeckColorsTest expects version 1.4.5.
- No update hook, no config or schema change, no PHP or template change.
  Install: replace the module folder, then `drush cr`.

## 1.4.4 – Nov. 15, 2026

Excel import template, staff_directory pattern.

- Excel templates (Mike, approved Nov. 12): **Download template (.xlsx)**
  (`assets/fee-schedule-import-template.xlsx`) now follows the
  staff_directory template: a **Fees** sheet (Category, Service, Fee, Unit,
  Notes; Fee column formatted as text so "$24.00" stays as typed) with one
  sample row, "EXAMPLE Residential building permit", and an
  **Instructions** sheet. It replaces the "How to fill this in" sheet.
- The untouched sample row is skipped by Preview, Import and on save
  (FeeScheduleSpec::SAMPLE / isSample(): all five columns, case and extra
  spaces ignored). Any change to it imports it as a fee. Preview and the
  import message say the sample row was skipped; with only the sample row,
  "Replace the current list" keeps the current fees.
- The link says it is an Excel file and gives its size, in the link text:
  "Download template (.xlsx), Excel workbook, 7.4 KB"
  (`type` = the .xlsx MIME type, `download` file name), with a line
  saying what is in it (FeeScheduleSpec::templateLink()).
- Tests: FeeScheduleImportTemplateTest (workbook layout, sample skipped,
  changed sample imports, link name/type/size).
- No update hook, no config or schema change; saved blocks render as
  before. Install: replace the module folder, then `drush updb -y` and
  `drush cr`.

## 1.4.3 – Nov. 15, 2026

The Print button keeps its contrast on tinted backgrounds.

- Print button fix (Mike, 3:22 PM ET): the Print button is built with
  ButtonStyles::build() like the other buttons. On white it is unchanged
  (Poppy red (adjusted) #d93838 outline, theme styles). On a background
  where #d93838 misses 4.5:1 (the 7 tints, light_turquoise_50, faded
  purple, overlay gray) it gets inline --fee-btn-* variables with Poppy red
  (dark) #811818 for text and border, and a #811818 fill with white text on
  hover and press. The Checker's 3.14:1 on light_turquoise_50 is now
  6.914:1; the lowest on any tint is 4.765:1 (county_blue_600).
- Pressed (:active) <button>s with custom colors use the hover colors, like
  links already did, and custom (tinted) buttons show a link-blue (#1a4480)
  focus ring: the theme's #2491ff ring missed 3:1 on the tints.
- Requires `meck_component_base (>=1.5.3)`. Install: replace the module
  folder, then `drush updb -y` and `drush cr`. No update hook, no config
  change; saved blocks render as before on white.

## 1.4.2 – Nov. 15, 2026

Hardcoded gray text now uses --meck-block-muted.

- Tints follow-up 2 (Checker, 2:35 PM ET): hint, note and stacked-table labels that were literal #4a4a4a / #3d3d3d now use
  var(--meck-block-muted, #565c65) (or the component muted variable that
  already points at it), so it reaches 4.5:1 on the 7 mid-tone tint
  backgrounds. Borders and backgrounds are unchanged.
- Install: replace the module folder, then `drush updb -y` and `drush cr`.
  No update hook, no config change; saved blocks render as before.

## 1.4.1 – Nov. 15, 2026

Darker muted text on tinted backgrounds.

- Tints follow-up (Mike, 1:53 PM ET): muted/secondary text on the 7 mid-tone
  tint backgrounds uses #3d4551 via --meck-block-muted (reset on the root,
  with a literal #565c65 fallback) so it reaches 4.5:1.
- Requires `meck_component_base (>=1.5.1)`. Install: replace the module
  folder, then `drush updb -y` and `drush cr`. No update hook, no config
  change; saved blocks render as before.

## 1.4.0 – Nov. 15, 2026

Theme-independent colors and type.

- Background picker offers every visible palette group (County 2020, County
  2027, Park and Rec) with the 4.5:1 text check; a palette pick is printed
  only as an inline --meck-block-bg on the root (class meck-block-bg). Saved
  theme names render exactly as before.
- Heading highlight refs from any visible group print one inline
  --meck-block-highlight on the root (shared .meckco-highlight--block rule
  in meck_component_base).
- The root .fee resets the block roles; the default purple follows a
  .meck-colors--{group} section.
- Removed the unused .fee--accent-primary-color-* rules and the unused
  --fee-accent variable (no accent setting reads them).
- Text sizes equal to MeckNC Typography values use --meck-type-* tokens with
  fallbacks.
- Requires `meck_component_base (>=1.5.0)`. Install: replace the module
  folder, then `drush updb -y` and `drush cr`. No update hook, no config
  change; saved blocks render as before.

## 1.3.3 – Nov. 14, 2026

- **Sort buttons readable on a colored section.** The meck theme colors
  every `span` inside a white, faded purple or overlay gray section #333333,
  which made the sortable column labels and icons #333333 on the purple
  table header (1.3:1). They now take the button's white (16.46:1). Fixes
  axe color-contrast (3 nodes on the sample page). CSS only.

## 1.3.2 – Nov. 14, 2026

- **Button color** and **Background** use the MeckNC Colors swatch picker.
  Saved values stay theme class names, so the markup is unchanged.
- County 2020 colors in the CSS are written as `var(--meck-county-2020-*,
  #hex)`, so a color changed on the MeckNC Colors page reaches this
  component; the fallback hex keeps today's look when the token CSS is
  missing.
- Update `fee_schedule_update_10002` turns on MeckNC Colors. Requires
  `meck_component_base (>=1.4.2)` and `meck_colors (>=1.0.2)`.

## 1.3.1 – Nov. 13, 2026

- **Watch how to update this component** now shows: the how-to video is
  added, so the button already wired at the top of the Layout Builder
  configure form (above Title) opens it in the shared accessible player.
- Ships the how-to video in this module: `howto/fee_schedule.mp4` (2:01),
  `howto/fee_schedule.vtt` captions and `howto/fee_schedule.txt` transcript.
- No stored data or config changes; no update hook. Still depends on
  `meck_component_base` (heading library rules unchanged).

## 1.3.0 – Nov. 12, 2026

- Shared "Import from Excel or CSV" group (`meck_component_base` 1.4.0 ImportBox), closed, in the standard order: Choose file (.xlsx, .xls, .csv, read in the browser and never uploaded) or paste cells, Sheet, "First row is headings", **Preview** (shows how many fees will be added or replace the current ones, skipped lines and the first rows; nothing changes), "When importing: Add to the current list / Replace the current list", **Import**. Replaces the two-step "Load file into the paste box" + "Add the pasted fees" and the self-clearing "Replace the current fees" checkbox.
- Columns are matched by their headings (Category, Service, Fee/Amount/Cost/Price, Unit/Per, Notes) in any order; without matching headings they are read in order. If the first row does not look like headings it is imported as a row.
- New "Download template (.xlsx)" (assets/fee-schedule-import-template.xlsx): a Fees sheet with the headings and a How to fill this in sheet with example rows.
- Each fee's collapsed summary line reads "Permits: Residential building permit, $24.00".
- The module's own SheetJS copy, js/excel-import.js and the excel_import library are removed (the shared copy in meck_component_base is used).
- Field type 'radios' is now supported by the form builder.
- Update hook `fee_schedule_post_update_import_group`: saved "Replace" (bulk_replace) becomes bulk_mode add/replace, bulk_headings on. Schema updated.
- Depends on `meck_component_base:meck_component_base (>=1.4.0)`.

## 1.2.2 – Nov. 12, 2026

- Headings use the shared heading API in `meck_component_base` 1.2.0 (`Heading::specFields()`, `Heading::resolve()` and the shared `HeadingSettingsTrait`). This module's own copy of `HeadingSettingsTrait` is removed.
- The "Title and intro" heading fields now have the shared labels and help: Title (optional), Heading level H1–H6, Display heading style (now also "Hidden (screen readers only)"), Highlight, Text align center and No heading.
- "No heading" now always means no heading. Before, a filled-in title still printed with it checked.
- Update hook `fee_schedule_post_update_shared_heading_api` moves saved settings onto the shared keys, so existing pages keep the same heading text and level. A saved title with "No heading" checked keeps printing because "No heading" is turned off. Covers the block layout, Layout Builder defaults and overrides.
- Depends on `meck_component_base:meck_component_base (>=1.3.0)`.
- Repeating items are collapsible, with a summary line such as "Fee 4: Permits – Residential building permit – 24.00". A new, empty or invalid item opens on its own; the item the last Add, Move or Remove points to stays open.
- Items have "Move up", "Move down" and "Remove" buttons that name the item for screen readers (for example "Move up: fee 2, …"), and "Add another fee".
- Block Title is relabelled "Admin label (editors only)"; the core "Display title" checkbox is hidden. The editor note for an empty Title now says the Admin label is used. A "Watch how to update this component" link shows once the how-to video is added.
- Link fields use the shared link field (`meck_component_base` `LinkField`): start typing a page title and pick it, or paste a full web address. A picked page is saved as /node/ID, so no update is needed.
- Error messages name the field and say how to fix it, for example "Link: pick a page, or enter a full web address starting with https://." "About text formats" opens in a new tab. A failed Update no longer leaves an old status message on the form.
- Wording: "Leave empty" for "Leave blank", "button link text", plain color lists (no CSS class names or contrast-ratio jargon).
- The fee summary line shows category, service and fee.
- The module's `ApDate`, `ButtonStyles`, `FormattedText` now extend the shared copies in `meck_component_base` 1.3.0, so wording fixes land once. Class names are unchanged. Plain Poppy red is no longer offered as a button color (it fails contrast); saved Poppy red buttons show as Poppy red adjusted.

## 1.2.1 – Nov. 9, 2026

- Headings use the shared `meck_component_base/heading` library instead of this module's copy. Saved heading text, level, style, highlight and alignment are unchanged. Update hook `fee_schedule_update_10001` installs `meck_component_base` on existing sites.

## 1.2.0 (Oct. 31, 2026)

- **Import from an Excel or CSV file** in the block form, under the renamed
  "Paste or import fees from Excel or CSV" section: choose an .xlsx, .xls or
  .csv file (up to 5 MB), pick the sheet (shown when there are 2 or more
  visible sheets; hidden sheets are not listed), keep or clear "First row is
  headers" (checked by default), then "Load file into the paste box"
  (`usa-button usa-button--secondary`). The rows fill the existing paste box
  as tab-separated plain text; "Add the pasted fees" or saving adds them as
  before. When the header row names a Service and a Fee column, columns are
  matched by heading, so column order does not matter; otherwise they are
  read in order (Category, Service, Fee, Unit, Notes).
- Cells come in as plain text: the text Excel shows (formatted money and
  dates, the saved result of a formula). Fonts, colors, links and comments
  are dropped.
- The file is read in the browser with bundled SheetJS 0.20.3
  (`libraries/sheetjs`, loaded only after a file is chosen; no CDN) and is
  never uploaded or saved. Sheets with more than 200 fee rows are refused.
  Without JavaScript the import box stays hidden.
- "Replace the current fees" now unchecks itself after "Add the pasted
  fees" adds fees, so a second paste or file adds instead of replacing again.
- New library `fee_schedule/excel_import` (attached only to the block form).
- No update hook and no stored data changes.

## 1.1.1 (Oct. 29, 2026)

- Dates now follow AP Style, the county standard for all public dates:
  Jan., Feb., Aug., Sept., Oct., Nov. and Dec. are abbreviated with a day;
  March, April, May, June and July are always spelled out; no ordinals;
  weekdays spelled out; the year is always shown (public record).
  Example: "Effective July 1, 2026".
- New `src/ApDate.php` helper (copied into this module, no dependency on any
  other module). `<time datetime>` attributes stay machine-readable ISO.
- No update hook and no stored data changes.

## 1.1.0 (Oct. 27, 2026)

- **Sortable columns** (new setting *Let visitors sort the table*, on by default; config key `sortable`). Service, Fee and Unit headings become buttons inside the `<th>` with `aria-sort`. Fee sorts as money (strips `$`, commas; “Free”, “No charge” and “No fee” = 0; text values after numbers, empty last). A polite status announces the sort (“Sorted by Fee, low to high”). On narrow screens (card layout) a “Sort by” select does the same and also offers “Original order”.
- **Print view** (new setting *Show a "Print" button*, on by default; config key `show_print`). `usa-button usa-button--outline` button calls `window.print()` and prints only this fee schedule. Print CSS for any print: hides filters/buttons, shows every row as a full table, repeats the header row on each page and avoids breaking rows across pages.
- Theme Font Awesome icons (sort, print) with an SVG fallback.
- No update hook needed (new settings default on when missing).

## 1.0.0 (Oct. 24, 2026)

- First release: Fee Schedule Layout Builder block (“Fee schedule”) in “Mecklenburg Components”.
- Title with heading level H1–H6 (default H2), display heading style, highlight and text align center.
- Plain-text fields, server-side validation and editor-only notes.
- Tested on Drupal 10 and 11 with the meck theme CSS; axe (WCAG 2.0/2.1 A and AA): 0 violations.
