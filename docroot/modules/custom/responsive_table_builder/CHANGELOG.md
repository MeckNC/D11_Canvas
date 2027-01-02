# Changelog



## 1.8.0 – Jan. 1, 2027

- A chart above the table, drawn from the table's own numbers: each row a bar, each column a part
  of it. Standing bars, or lying bars on phones. Screen readers get the table.

## 1.7.2 – Dec. 17, 2026

- Drupal Canvas can offer this block (its settings are fully described). No change to pages.

## 1.7.1 – Dec. 7, 2026

- **Layout could not be saved with many tables** (AQ /forms, node 61, Dec. 7). Layout Builder
  keeps each section in one MySQL BLOB value (`node__layout_builder__layout.layout_builder__layout_section`,
  65,535 bytes). Saving failed with `SQLSTATE[22001]: String data, right truncated: 1406 Data too
  long for column 'layout_builder__layout_section'` once a section held eight tables of links.
  Tables are now stored compact: each cell keeps only what differs from the defaults, the most
  common text format is saved once per table (`cell_format`), and a large table's rows are stored
  deflated (`rows_z`). Every reader normalizes, so tables read back unchanged; tables saved before
  this keep working and become compact the next time their block is saved. Test: 10 tables of
  22 rows of links, bold and lists fit in one section.
- **Pasted cells keep their HTML.** "Or paste cells" and file import share one parser
  (TablePaste::parse). A pasted HTML table (paste.js puts the clipboard's table in the box when
  its cells have links, bold, italics, line breaks or lists) is read cell by cell; a cell with
  HTML keeps it, filtered to links (web, mail, phone or site addresses only), strong/b, em/i, u,
  br, p, lists, sub/sup, code and abbr. Scripts, event handlers, styles and javascript: links
  never survive. Plain tab-separated or CSV text parses exactly as before. The preview shows the
  formatting. (1.7.0's note that imports kept HTML was wrong: the parser stripped tags first.)

## 1.7.0 – Dec. 7, 2026

- Full HTML in cells (Mike, Dec. 7). HTML typed into a grid cell, pasted or imported (for
  example `<a href="…">Form</a>`) is kept as HTML in the cell's text format (Full HTML on the
  Meck sites) and filtered by it on output, instead of showing the tags as text.
- Every cell has its own "Edit" button that opens the rich text editor (links, bold, lists) for
  that cell; the "Cell to edit" picker stays.

## 1.6.4 – Nov. 15, 2026

Muted gray from the palette; gray header focus outline.

- Muted gray (Mike, approved 8:53 PM ET): the table's `--meck-block-muted`
  reset and the `--rtb-label-fg` fallback change from #565c65 (USWDS gray-50,
  not a MeckNC Colors palette color) to palette County 2020 Dark Grey
  #5d594d. The stacked-card column labels are the only text that uses it:
  7.00:1 on the white card (was 6.74:1). Same color as MeckNC Typography
  1.0.10's form text and meck_component_base 1.5.5's muted text.
- Gray header focus (Mike, approved 8:54 PM ET): on the meck theme, links in
  gray header cells (#e9eef3: row headers and header rows after the first)
  showed the theme's #2491ff focus outline, 2.74:1 on #e9eef3 (3:1
  needed). They now get palette County 2027 Bright Blue #2058ca, 5.43:1, in
  the theme's own shape (0.25rem, offset 0). Bright Blue is the closest
  palette color to #2491ff (CIEDE2000 21.48) that reaches 3:1 on #e9eef3.
  Runner-ups: County 2027 Teal #337687 (22.28, 4.41:1) and County 2020 Teal
  #00768a (23.86, 4.54:1). County 2020 Blue #5aa3d2 is closer (8.45) but only
  2.37:1. The rule is in `css/meck-head.css` (meck theme only). The teal first
  row keeps its white outline (1.6.3), so the blue never sits on teal.
- Tests: ResponsiveTableMutedGrayTest.
- No update hook: no stored configuration holds the gray. Install: replace
  the module folder, then `drush updb -y` and `drush cr`.

## 1.6.3 – Nov. 15, 2026

Header text, links and focus on the meck theme's teal header row.

- Contrast (Mike, approved 8:06 PM ET; ADA Tester, node 533 Lighthouse
  item 5): the meck theme paints the first header row teal (#00768a) with
  white text, but cells saved as plain text (the plain_text format, e.g. from
  an Excel import) print a `<p>` that the theme's `p { color: #333 }`
  repainted: #333 on teal, 2.38:1. Everything inside a header cell now takes
  the cell's text color (`.rtb th.rtb__cell:not(.rtb__cell--hs) * { color:
  inherit; }`), so those headers show the white the cell already had
  (palette White, 5.31:1 on teal).
- On the meck theme (or a sub-theme) only, links in that first header row
  use the cell's text color, underlined (5.31:1; the default-header #1a4d8f
  was 1.58:1 on teal), and their focus outline is 3px in that color, offset
  2px (5.31:1; the theme's #2491ff was 1.66:1). New library
  `responsive_table_builder/meck_head` (css/meck-head.css), attached by
  TableRenderer::libraries() when the active theme is meck; the table
  render array now carries the `theme` cache context.
- No other visual change: every other header, body cell, styled header and
  stacked card renders pixel-identical (meck and Olivero, 1280 and 390 px).
  No new colors (the rules use inherit and currentColor). The table has no
  sort buttons or sort icons.
- Tests: ResponsiveTableHeaderContrastTest.
- No update hook, no config change. Install: replace the module folder,
  then `drush updb -y` and `drush cr`.

## 1.6.2 – Nov. 15, 2026

Sample workbook link, accessible.

- Excel templates (Mike, approved Nov. 12): the **Download a sample
  workbook (.xlsx)** link sits right above **Choose file** in the import
  group and now says it is an Excel file and gives its size in the link
  text ("Download a sample workbook (.xlsx), Excel workbook, 5.9 KB"), with
  the .xlsx MIME `type`, a `download` file name and a line saying what is
  in it (ResponsiveTableBuilder::sampleLink()). The workbook
  (`assets/responsive-table-sample.xlsx`) is unchanged.
- Tests: ResponsiveTableSampleWorkbookTest (the sample parses into a
  3 x 5 table plus headings within 30 x 10; link name/type/size).
- No update hook, no config change. Install: replace the module folder,
  then `drush updb -y` and `drush cr`.

## 1.6.1 – Nov. 15, 2026

Hardcoded gray text now uses --meck-block-muted.

- Tints follow-up 2 (Checker, 2:35 PM ET): stacked-card column labels that were a literal #3d3d3d now use
  var(--meck-block-muted, #565c65) (or the component muted variable that
  already points at it), so it reaches 4.5:1 on the 7 mid-tone tint
  backgrounds. Borders and backgrounds are unchanged.
- Requires `meck_component_base (>=1.5.1)`.
- Install: replace the module folder, then `drush updb -y` and `drush cr`.
  No update hook, no config change; saved blocks render as before.

## 1.6.0 – Nov. 15, 2026

Theme-independent colors and type.

- Picker everywhere (Mike, 12:16 PM ET): the table's "Header style" and the
  settings page "Text color" use the MeckNC Colors picker (button + dialog).
  Header styles show as swatches (background with its text color and
  contrast); saved values stay the style keys and text refs. Without
  meck_colors they stay selects.
- Styled header cells take their colors only from the validated --rtb-hs-bg
  / --rtb-hs-fg variables; the style's theme classes (bg-meckco-*) are kept
  in configuration but no longer printed, so header colors are identical on
  meck, Olivero or any theme.
- The header style background picker already offers every visible palette
  group with a 4.5:1 text check; unchanged.
- Requires `meck_component_base (>=1.5.0)`. Install: replace the module
  folder, then `drush updb -y` and `drush cr`. No update hook, no config
  change; saved blocks render as before.

## 1.5.4 – Nov. 14, 2026

- **"Ink" text becomes palette Black.** The header text color "Dark text
  (#1b1b1b, the theme text color)" is gone; the five dark-text styles
  (overlay gray, cool gray, blue, gold, green) use MeckNC Colors Black
  `county_2020/black` #333333. Visible change (approved): header text
  #1b1b1b → #333333. Contrast after: overlay gray 11.60:1, cool gray 4.90:1,
  blue 4.58:1, gold 4.61:1, green 7.29:1 (all ≥4.5:1). The module's default
  light gray header text and the builder status text use
  `var(--meck-county-2020-black, #333333)` too.
- **Post update** `responsive_table_builder_post_update_ink_to_black`
  relinks every saved style with `text_ref: ink` or #1b1b1b text to Black
  (and links its background when it is exactly a palette color). A custom
  pair where Black would be under 4.5:1 keeps #1b1b1b and is listed. Until
  it runs, "ink" already renders as Black. Runs in either order with
  `post_update_palette_pairs`; running it again changes nothing.
- **Settings page "saved" message** is shown in the form as a `role="status"`
  message (once, after a save) instead of the core status message: Claro
  prints core messages in a `role="contentinfo"` container inside `main`
  (axe landmark-contentinfo-is-top-level). New `settings` library
  (`css/settings.css`).
- Tests: fixture `tests/fixtures/settings-1.5.3.yml`, Kernel tests for the
  relink, Functional `SettingsSavedStatusTest`.

## 1.5.3 – Nov. 14, 2026

- **Header colors from MeckNC Colors.** The settings page picks each header
  style as a palette pair (background swatch picker + text color) instead of
  typing hex codes in a YAML box. Pairs under 4.5:1 text contrast are still
  rejected. Saved styles keep their keys, classes and hex, so blocks and
  markup are unchanged; each style also stores `background_ref`/`text_ref`
  and reads its hex from the palette at render time. Text may be the theme
  text color `#1b1b1b` ("ink"), which is not a palette color. Without
  meck_colors the old YAML box is shown.
- **Update.** `responsive_table_builder_update_10204` enables meck_colors;
  `post_update_palette_pairs` links styles whose hex are exactly palette
  colors and lists custom hex it kept (with the nearest pair) in the update
  message and the `responsive_table_builder.unmatched_hex` state.
- Requires meck_component_base >=1.4.2 and meck_colors >=1.0.2.

## 1.5.2 – Nov. 13, 2026

- **Row alignment.** Each row in **Table cells** has a new **Row alignment**
  column (before **Row buttons**) with two menus: **Horizontal** (Theme
  default, Left, Center, Right) and **Vertical** (Top (default), Middle,
  Bottom). The labels name the row for screen readers ("Horizontal, row 2").
  The choice is stored on each cell of the row (`align`, `valign`), so it
  moves with **Up**/**Down**, survives **Remove**, column changes and
  **Edit cell**; new columns take the row's alignment. Imported rows and
  tables saved before 1.5.2 have none (`''`): they follow the theme exactly
  as before. Rendered as `rtb__cell--align-*` / `rtb__cell--valign-*`
  classes (new `responsive_table_builder/align` library, `css/align.css`).
  In stacked (card) mode body cells go back to start alignment so the cards
  stay readable.
- **Width menu.** New **Width** select in the block form: Full width
  (default), 75%, Two-thirds (67%) or Half (50%). A narrower table is
  centered in its column; on phones (640 px and less) it always uses the full
  width (`BlockWidth`, `responsive_table_builder/width`, `css/width.css`).
  Existing blocks have no value and stay full width.
- **Focus outline fix.** The "Editing Row N, Column N" focus outline
  (`.rtb-builder__editing`) was white in the Layout Builder tray, invisible on
  a light tray. It is now a two-tone ring (3 px white inside, 3 px #1a4d8f
  outside), at least 3:1 against light and dark trays.
- Config schema: `align`/`valign` on cells and `width` on the block. No update
  hook: missing values mean the old behavior. Still depends on
  `meck_component_base` and uses its heading library.

## 1.5.1 – Nov. 13, 2026

- **Watch how to update this component.** The Layout Builder configure form
  now calls `HowtoVideo::addToForm()`, so a **Watch how to update this
  component** button sits at the top of the form (above Title). It opens the
  shared accessible player from `meck_component_base` (captions on by
  default, transcript, Close and Esc). The button is a plain
  `type="button"`: it never submits, rebuilds or autosaves the form and
  stores no config.
- Ships the how-to video in this module: `howto/responsive_table_builder.mp4` (1:59),
  `howto/responsive_table_builder.vtt` captions and `howto/responsive_table_builder.txt` transcript.
- No stored data or config changes; no update hook. Still depends on
  `meck_component_base` (heading library rules unchanged).

## 1.5.0 – Nov. 12, 2026

- Cells grid redesign: the cells are a compact table of plain text boxes (no editor per cell), with Up/Down/Remove per row and Left/Right/Remove per column (screen-reader names say which row or column), and Add row / Add column under it. A 30 × 10 table no longer loads any rich-text editors until you ask for one.
- Rich text only in "Edit cell": pick the cell, then one text_format editor (CKEditor 5) and the Cell type (Automatic, Data cell, Column heading, Row heading); Done or Cancel. Cells that already hold formatting show a preview in the grid and are only changed here, so formatting is never flattened. A plain cell is rewritten only when its text changes.
- Shared "Import from Excel or CSV" group (meck_component_base ImportBox file chooser): first and open for a new empty table; Choose file or paste, Sheet, First row is headings, First column is headings, Preview, "Add the rows below the current table" or "Replace the current table", Import. Replaces "Load file into cells box", "Preview pasted data", "Import pasted data" and the required "Replace current table" checkbox with its second confirmation.
- New sample workbook (assets/responsive-table-sample.xlsx) linked from the import group.
- Plain wording: "Headings", "Top row is headings", "First column is headings", "Column heading" / "Row heading" (no th, td or scope). Table caption keeps its required marker. Table size moved into a closed group.
- The module's own SheetJS copy, js/excel-import.js, css/excel-import.css and the excel_import library are removed. Stored table data is unchanged, so no update hook is needed.
- Depends on `meck_component_base:meck_component_base (>=1.4.0)`.

## 1.4.1 – Nov. 12, 2026

- Headings use the shared heading API in `meck_component_base` 1.2.0: the shared `HeadingSettingsTrait` and `Heading` class replace this module's copy of `HeadingSettingsTrait`, its `heading` component and its `heading_fallback` library and `css/heading-fallback.css` (the shared zero-specificity `meck_component_base/heading` library is attached instead).
- Settings use the six shared keys (`heading`, `heading_level`, `heading_display`, `heading_highlight`, `heading_center`, `heading_none`) instead of the nested `heading` mapping.
- The block form shows the shared "Title and intro" group: Title (optional), Heading level H1–H6, Display heading style (now also "Hidden (screen readers only)"), Highlight, Text align center and No heading, with the shared help text.
- "No heading" now always means no heading.
- Update hooks `responsive_table_builder_update_10203`, `responsive_table_builder_post_update_shared_heading_api`: install `meck_component_base` and move saved settings onto the shared keys, so existing pages keep the same heading text, level and classes.
- Depends on `meck_component_base:meck_component_base (>=1.3.0)`.
- Block Title is relabelled "Admin label (editors only)"; the core "Display title" checkbox is hidden.
- Plain words for header settings: "Top row is headings", "First column is headings", and cell types "Column heading" and "Row heading" (no th/scope terms). "Table caption" no longer says "Required." in its help; it keeps its required marker.

## 1.4.0 (31 Oct 2026)

### Added

- **Import from an Excel or CSV file** in the builder's "Paste or import
  from a spreadsheet" section. Accepts .xlsx, .xls and .csv. The file is read
  in the browser with SheetJS Community Edition 0.20.3 (Apache-2.0, bundled
  in `libraries/sheetjs/`, no CDN) and is never uploaded or saved.
- Sheet picker for workbooks with more than one visible sheet.
- Imports only the text Excel displays (dates and money as formatted).
  Fonts, colors, formulas and links are dropped. A merged cell's value goes
  in its first cell. Trailing empty rows and columns are trimmed.
- The file fills the existing "Spreadsheet cells" box, so the existing
  header row / header column options, Preview, "Replace current table"
  confirmation, cleaning and limits (30 rows, 10 columns) all apply.
- Status messages in a polite live region; errors are linked to the file
  input with `aria-describedby` and `aria-invalid`.

### Changed

- The section title "Paste from spreadsheet" is now "Paste or import from a
  spreadsheet".

### Upgrade

- No database updates, schema or config changes. Replace the module folder
  and run `drush cr`. See UPGRADE-1.4.0.md.

## 1.3.2 (23 Oct 2026)

### Changed

- The block is listed under **Mecklenburg Components** in Layout Builder's
  "Add block" list and the block library.
- The field type is grouped under **Mecklenburg Components** in "Add
  field".

## 1.3.1 (23 Oct 2026)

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

## 1.3.0 (23 Oct 2026)

### Added

- **Paste from spreadsheet** in the table builder (Layout Builder block form
  and field widget). Paste cells copied from Excel or Google Sheets into a
  plain text box, preview them, then import. Options: *First row is a header
  row* (on by default) and *First column contains row headers (th
  scope=row)* (off by default). When the table already has content,
  *Replace current table* must be checked and a preview is shown before
  anything is replaced.
- Only plain text is imported. No Microsoft Office or Google Sheets
  formatting, HTML, styles, colors, fonts or links carry over: every cell is
  stripped of tags (including Office `<style>`, `<o:p>`, `mso-` spans and
  conditional comments), entities are decoded, non-breaking and zero-width
  spaces are removed or turned into normal spaces, whitespace is collapsed,
  and Windows-1252 smart-quote mojibake is repaired. Real characters (accents,
  curly quotes, emoji) are kept. `=SUM(...)`-style formulas stay as text.
- Tab-separated text is used when the paste contains a tab; otherwise
  comma-separated (CSV). Quoted cells with tabs or line breaks, CRLF line
  endings and trailing empty rows and columns are handled.
- Imported cells use the editor's first allowed text format (no format
  machine name is assumed). The 30 rows × 10 columns and per-cell limits
  apply, with an error linked to the paste box when exceeded.
- Works with and without JavaScript. With JavaScript the paste handler reads
  only the clipboard's `text/plain`, results are announced
  (`Drupal.announce`) and focus moves to the preview, the error or the
  import status.
- Unit tests for the parser: `tests/src/Unit/TablePasteTest.php`.

## 1.2.1 (23 Oct 2026)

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
- Default config no longer ships `basic_html`/`full_html` in
  `allowed_formats`. Empty now means "every text format the editor may use".
  Update 10202 removes format ids that no longer exist from saved settings.
- Cells whose saved format is missing get the editor's first allowed format
  when the row is opened, instead of a disabled editor.

## 1.2.0 (23 Oct 2026)

- Heading settings, matching the meck theme (subheading / image-text): a
  **Title and heading** group in the block form and the formatter settings
  with **Title** (optional; empty renders no heading), **Heading level**
  (H1–H6, default H2), **Display heading style** ("Same as heading level" or
  H1–H6), **Highlight** (None or the meck colors) and **Text align center**.
  Markup: `<hN class="meckco-heading-M meckco-highlight <color>
  meckco-heading-text-align--center">` above the table (once per field). The
  table caption still names the table.
- Header style keys are now the meck color values, labels use the meck
  names: `primary-color-purple` "Purple, white text",
  `secondary-color-logo-blue` "Logo blue, white text", `primary-color-teal`
  "Teal, white text", `primary-color-poppy-red-adjusted` "Poppy red adjusted,
  white text" (was "Poppy red (adjusted), …"), `color-faded-purple` "Faded
  purple, purple text", `color-overlay-gray` "Overlay gray, dark text" (was
  "Light gray, …"), `secondary-color-cool-gray` "Cool gray, dark text",
  `secondary-color-blue` "Blue, dark text" (was "Light blue, …"),
  `secondary-color-gold` "Gold, dark text", `secondary-color-green` "Green,
  dark text". Colors, classes and contrast are unchanged. Keys may now
  contain hyphens.
- 1.1.x keys (`meck_purple`, `meck_logo_blue`, `meck_teal`,
  `meck_poppy_red_adjusted`, `meck_faded_purple`, `meck_overlay_gray`,
  `meck_cool_gray`, `meck_blue`, `meck_gold`, `meck_green`) keep working:
  they map to the new keys unless the site still defines the old key.
- Update 10201: renames the built-in header style keys in the settings (a
  label is updated only if it was the 1.1 default) and in blocks; adds the
  heading settings (empty title) to blocks and formatters; a block whose core
  title was displayed gets that text as an H2 heading and the core title is
  hidden. Covers the block layout, view displays and Layout Builder defaults
  and overrides. Field data keeps the old keys and is mapped when rendered.
- Minimal fallback CSS for the meck heading classes when the meck theme is not
  the active theme.
- Added a `version` to the info file.

## 1.1.0

- Header color styles (meck palette, every pair at least 4.5:1) and
  CKEditor 5 in every cell (update 10001 installs the settings).

## 1.0.0

- Initial release.
