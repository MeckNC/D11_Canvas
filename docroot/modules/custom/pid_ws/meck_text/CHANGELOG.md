# Changelog

## 1.3.4 – Jan. 1, 2027

- Lists lettered A, B, C or i, ii, iii show those labels, not numbers.

## 1.3.2 – Dec. 19, 2026

- H2s in Meck Text blocks have the accent bar again: every H2 has one.

## 1.3.1 – Dec. 16, 2026

- The styled text box can be used by other modules (the Drupal Canvas trial). No change to what
  pages show.

## 1.3.0 – Dec. 15, 2026

- Text blocks fill their column (100%) everywhere except on news. New blocks start at 100%, and a
  block saved with no width now shows at 100% (it was Reading width).
- `drush updb` sets every saved Text block to 100%, also one where 75%, 67%, 50% or Reading width
  was chosen: placed blocks, default layouts and pages (the published version and a newer draft).
  The widths replaced are kept in the `meck_text.widths_before_1_3_0` key-value collection.
- News stories (`news`, `meck_news`) do not change: saved blocks keep the width they show and new
  ones start at 75%.
- Editors can still choose a narrower width, such as Reading width for very long text.
- No line (accent bar) under H2 headings in Text blocks by default, on the page and in the editor.
  To show one, choose an "H2 bar" color in the editor's Styles menu; headings that already have a
  bar color or a highlight keep it. Other text and components are unchanged.

## 1.2.4 – Dec. 15, 2026

- Paragraphs, list items, quotes and captions wrap so no single word is left alone on their last
  line (`text-wrap: pretty`; Chrome, Edge and Safari, other browsers wrap as before).

## 1.2.3 – Dec. 12, 2026

- #1020 (Mike's decision): a newly added Meck Text block (no text yet) starts with 75% chosen
  in its width select. Blocks
  already saved keep their width; one saved with no width stays at Reading width.

## 1.2.2 – Dec. 10, 2026

- Headings in a Text block on a white or light grey section (meck_layouts
  `meck-section--bg-light-neutral`) keep their Typography colors (navy #213F7D, teal #00768A)
  instead of the section text color #333333. Such a section counts as no background for the
  block's colors, so the Typography styles apply; dark and colored sections are unchanged.

## 1.2.1 – Dec. 10, 2026

- Reading width (Mike, Dec. 10): a new first choice in "Width in the column", "Reading width
  (75ch, default)": the block is at most 75 characters wide (about 720px), so running text in a
  wide one-column section keeps a readable line length; in a narrower column (two columns, a
  sidebar) it simply fills the column. It is the default for new blocks and for blocks saved
  with no width (all blocks from before 1.2.0); "Place the block" works as for 75/67/50%.
  "100% (fill the column)" stays for embeds, maps and wide tables, and blocks saved with 100%,
  75%, 67% or 50% keep it. Phones always fill the column.

## 1.2.0 – Dec. 9, 2026

- Width and placement (Mike, Dec. 9): above the text editor, "Width in the column" (100% to fill
  the column, the default; 75%; 67%; 50%) and "Place the block" (Left, the default; Middle; Right,
  shown when the width is under 100%). The text inside always stays left aligned. On phones the
  block always fills the column. Saved blocks keep filling their column.

## 1.1.3 – Nov. 26, 2026

- Meck Buttons inside text keep their own look: the text link styles (underline, link colors, focus ring) no longer apply to `.meck-button` links.

## 1.1.2 – Nov. 26, 2026

- Text that holds only a script (such as a County sign-up form embed in Full
  HTML) is shown instead of being treated as empty.

## 1.1.1 – Nov. 22, 2026

- Use MeckNC Typography colors by default. The block's Colors settings can
  opt into the MeckNC Colors palette from 1.1.0.
- The separate AP toolbar button and its block-form integration were removed.
  County Style Checker 1.0.3 offers the cleanup through **Check style**.

## 1.1.0 – Nov. 21, 2026

AP style button, Full HTML by default and MeckNC Colors on the page.

- New blocks start in the existing Full HTML format (when the editor may use
  it). Saved blocks keep their format. No text format or editor config is
  added or changed.
- "AP style" button in the CKEditor 5 toolbar of the Meck Text block form
  only. It fixes days, dates and times in one Undo step and announces how
  many fixes it made. Other Full HTML editors on the site, and on the same
  page, do not get it: the button is added to a copy of the format's editor
  settings when CKEditor starts inside the block form
  (js/ap-style-ckeditor.js), never to the saved editor config.
- The rules (js/ap-style.js): weekdays spelled out; Jan., Feb., Aug.,
  Sept., Oct., Nov., Dec. with a day (March to July spelled out), full month
  name without a day; no ordinals; the year only when it is not the current
  year; 9 a.m., 9:30 p.m., noon, midnight; ranges 9-11 a.m. Month and day
  names come from meck_component_base's ApDate.
- Fix-up (Nov. 21, 2026, before release): every weekday abbreviation (Mon,
  Tue, Tues, Wed, Weds, Thu, Thur, Thurs, Fri, Sat, Sun) is spelled out with
  or without a period and in any case, as a whole word ("Weds, Feb 3rd,
  2027" -> "Wednesday, Feb. 3, 2027"); lowercase "sat", "sun" and "wed" are
  still left alone. A time at the end of a sentence that becomes noon or
  midnight keeps the sentence's period ("Doors open 12:00 PM." -> "Doors
  open noon.").
- Page styles use MeckNC Colors palette colors only: text, headings, links
  (visited, hover, focus), lists, quotes and tables, each pair 4.5:1 or more
  for text and 3:1 or more for focus rings. Links are always underlined.
  With a block or section background, one checked text color is used for
  everything, as before.
- Tables scroll inside their own box, named by the table caption and
  reachable with the keyboard while the table is wider than the box
  (src/TableRegions.php, js/meck-text.js). The theme's own table wrapper
  steps aside inside the block.
- Focus is kept clear of the theme's fixed header (scroll margin);
  prefers-reduced-motion and forced colors are respected.
- Typography color tokens (--meck-type-*-color) are no longer used for
  colors; type sizes, weights and spacing still are.
- Tests: Node unit tests for the transform (tests/js), the same cases and an
  ApDate check in PHPUnit (ApStyleTransformTest), TableRegionsTest, and a
  kernel test for the Full HTML default, the block-scoped button and table
  regions. No config change, no update hook.

## 1.0.0 – Nov. 16, 2026

First release (Datum replacement, phase 1).

- Meck Text block: CKEditor 5 with the county typography tokens, palette
  background and text colors with the shared picker dialog and a contrast
  check, no width or padding settings.
- Preview-first copy from a Datum text block on the same page; the original
  is kept. Off by default (`meck_text.settings datum_import`).
- Safe embed text format and filter: iframes from allowed hosts only,
  sandboxed; scripts and handlers removed. No role grants (administrators
  only).
- Optional county style checker button (only when meck_style_checker is
  installed; it is not on www).
- How-to video (MP4, captions, transcript) served by the site.
- The CKEditor 5 config ships in the Drupal 10 form; on Drupal 11 core adds
  the list `styles: false` key when it saves, with no warnings.
