# Changelog


## 1.20.2 – Dec. 17, 2026

- Drupal Canvas can offer this block (its settings are fully described). No change to pages.

## 1.20.1 – Dec. 10, 2026

- Buttons look like Meck buttons again (Mike, Dec. 10): the component's link rule
  (`a:not(.usa-button)`) also styled its Meck buttons (`.meck-button`), so they showed as an
  underlined link color on a button background. The rule now skips `.meck-button`.

## 1.20.0 – Dec. 9, 2026

- Moved book (Mike, Dec. 9): a new setting, `meck_budget_book.settings:moved_to` (an https://
  site address). When set, every public budget page (/budget, /budget/... and /budget/api/...)
  answers 301 to the same path on that site, query included; admin pages stay. County uses it
  to send /budget to OMB (budget.mecknc.gov). Empty by default: nothing changes.

## 1.19.0 – Dec. 9, 2026

- Budget book block: a "Heading style" choice after Heading level sets how big the book title
  looks (like H1 to H6, or hidden for screen readers) without changing its level. "- Same as the
  heading level -" (the default) keeps today's look; saved blocks do not change. New config schema
  for the block's settings.
- Budget book block with no published year: the "Budget" title uses the block's Heading level
  (it was always H1).

## 1.18.0 – Dec. 8, 2026

- The budget is edited by the Content Contributor role (Mike, Dec. 8). The Budget editor role is
  removed: no longer installed with the module, and update 10162 gives Content Contributor the
  budget and admin-screen permissions and deletes the old role.

## 1.17.0 – Dec. 7, 2026

- Title band like the standard pages (Mike, Dec. 7): the breadcrumb sits in the band above the
  H1 (the meck theme passes it in as `band_breadcrumb` and drops its separate breadcrumb row on
  the book's pages), and there is always a line under the title: the year's subtitle on /budget
  (or, when none is set, the fiscal year's dates), and "FY2027 Adopted Budget" on agency and
  section pages, moved from above the page content into the band.

## 1.15.0 – Dec. 1, 2026

Non-departmental budgets, grouped by what the money is for.

- "Non-County Agency Budgets" is now **Non-departmental Budgets** (nav link
  and section, #agencies-nondept): only some programs are outside agencies.
  The cards sit under five groups, each with a one-line description:
  Outside agencies and partners; Pass-through funds; Countywide employee
  costs; Reserves and accounting; Other Non-departmental budgets
  (`NdpGroups`).
- OMB sets each program's group per year on **Manage agencies →
  Non-departmental groups** (/admin/content/budget-book/{fy}/non-departmental-groups,
  `Form\NdpGroupsForm`). "Suggested" keeps the built-in grouping of the
  FY2027 programs; new programs default to Other. Choices are saved in the
  year's texts and copied forward when a new year starts.
- Program pages move to /budget/non-departmental/{slug} (jump bar fallback
  /budget/non-departmental-budgets). The eyebrow and the note at the top
  name the program's group. The jump bar reads "Jump to a Non-departmental
  budget".

## 1.14.0 – Dec. 1, 2026

Non-County agency budgets.

- **Contents nav:** the Agencies chapter, "All agency budgets" and every
  department and Non-departmental program link are gone. In their place,
  two plain in-page links: **Department Budgets** (#agencies-departments)
  and **Non-County Agency Budgets** (#agencies-noncounty).
- **Cards:** on /budget the Agency budgets section has "Department Budgets"
  (the department cards, as before) and "Non-County Agency Budgets": one
  card per Non-departmental program (16 for FY2027), its budget, positions
  and a bar scaled among them. It replaces the single Non-departmental
  card. Names drop "(NDP)" and are title-cased (`Spec::programName()`).
- **Pages:** each non-County agency has its own page,
  /budget/non-county/{slug} (route `meck_budget_book.noncounty`): At a
  glance cards, Budget overview (every line item), Position summary and the
  three-year chart, from its program block; a note linking to its line in
  the Non-departmental budget; and "Jump to a non-County agency" (type-ahead,
  Full approved budget, previous and next; GET /budget/non-county without
  JavaScript). Funding adjustments stay on the Non-departmental page, which
  is unchanged.

## 1.13.0 – Dec. 1, 2026

Introduction: carousel, in-page Contents link, section jump bar.

- **Contents nav:** the Introduction is one plain link to #introduction on
  /budget. Its section sublinks (which left the page) and "Introduction
  overview" are gone; the nav keeps to links on the page.
- **Carousel:** the Introduction box on /budget shows one section at a time
  (WAI-ARIA APG carousel, no auto-rotation): Previous and Next (small Meck
  Buttons, wrapping round, naming the section they go to for screen
  readers), numbered dots between them, "2 of 6" above. Left and Right
  arrows, Home and End work anywhere in the carousel; swipe on touch
  screens; the shown slide is announced. Each slide shows its read time.
  Phones: icon-only Previous and Next. Print and no-JavaScript show every
  section.
- **Section pages:** "Jump to a section" at the top, laid out and working
  like "Jump to an agency": type-ahead box (a select and Go without
  JavaScript, GET /budget/introduction, route
  `meck_budget_book.intro_jump`), Full approved budget, and the previous and
  next sections (wrapping round; the Roadmap links to /budget). It replaces
  the agency bar on those pages. `mbb_jump` takes `kind` ('agency' or
  'section').

## 1.12.1 – Dec. 1, 2026

- Phones (under 40em): buttons that stack are full width, one per line
  (`meck-button--phone-full`): Go, Full approved budget, the previous and
  next agency links, the sort toggle, Show, Back to top and Expand all.
  The Contents button in the sticky bar keeps its size.
- All budget book buttons use the new Small Meck Button size
  (`meck-button--small`, meck_buttons 1.5.0): same colors, 44px high.
  The orange "Read the …" button in the Introduction stays full size.

## 1.12.0 – Dec. 1, 2026

Public buttons are Meck Buttons.

- Go (agency finder) and Show (year picker) are Solid Purple; Full approved
  budget, the previous and next agency links, the sort toggle (By service
  area, A–Z, Largest), Contents and Back to top are White Purple. The sort
  toggle's pressed button takes the Solid look. The old usa-button
  overrides are gone. Admin screens are unchanged.

## 1.11.3 – Dec. 1, 2026

- Wide screens: the row count in each group's caption bar ("3 programs")
  is right-aligned. Phones keep it under the name, with the key figure on
  the right.

## 1.11.2 – Dec. 1, 2026

- Phones: a department (or other group) with one program no longer lists
  the same figures twice. Its caption names the program ("1 program: Board
  Governance") and the open card shows only the Department total. Wide
  screens keep both rows.

## 1.11.1 – Dec. 1, 2026

Clearer division between groups in the accordion tables.

- Each group (department, quadrant, focus area, agency) opens with a solid
  purple caption bar (white text) and closes with its total row on a light
  purple tint over a 3px purple rule.
- Gap between groups widened to 1.75rem (1rem on phones); the "All" table
  sits 2.5rem (1.5rem on phones) below the last group and its Total row
  gets the same tint and rule.
- Phones: cards take a purple border to match the caption bar.

## 1.11.0 – Dec. 1, 2026

Each department is its own table, and opening one moves nothing.

- The accordion tables (Budget by agency and program, Program funding choice
  matrix, Budget by Balanced Scorecard focus area, Staff by agency, Budget
  summary by agency and funding source, and the service district tables)
  are one table per group (`Tables::parts()`): its caption is the toggle
  (name, row count, key figure), then its own column headers, rows and
  total. The grand total is a last table, "All departments" (or quadrants,
  focus areas, agencies).
- **No shifting:** every part shares the same column widths. `js/mbb-fit.js`
  lays all parts out once, open, as one table at the page width and gives
  each part's `<col>` those widths (`alignCols()`); the template's
  `Tables::colWidths()` is the fallback without JavaScript. The first table
  keeps its header row visible; closed tables after it keep theirs for
  screen readers only, and show it when opened.
- Phones: unchanged, one card per group, its total in the button; the "All"
  table folds to one line there and is a plain caption on wide screens.
- The fit check measures every part, so all stack or none do.
- Library `public` 1.11.0. Unit test `TablesCollapseTest::testParts`.
- No update hook. Install: `git pull`, then `drush cr`.

## 1.10.1 – Dec. 1, 2026

- Accordion tables: every department shows its "Department total" (and every
  quadrant or focus area its total), one-program ones included; open, it
  sits under the program, as for the others.
- A white gap between departments on wide screens, so each reads as its own
  block (phones already show one card per department).
- No update hook. Install: `git pull`, then `drush cr`.

## 1.10.0 – Dec. 1, 2026

- **Page title band.** /budget, the agency list, agency pages and the
  Introduction pages print their H1 in the same solid color title band as
  standard pages (`header.meck-node-title.meck-title-band`), edge to edge
  above the book. Without meck_page_title_color the plain H1 stays. The
  Budget book block is unchanged.
- **Page title color** on the Budget book settings page
  (/admin/config/content/budget-book): the Meck color picker with the same
  choices as the standard pages' Page title color. "Default" (empty, the
  default) uses the standard pages' default color. Stored as a palette ref
  (`title_band_color`) and rendered as its `var(--meck-…)` token.
- **Subtitle.** Each year has an optional subtitle, shown under the title on
  /budget (the band's summary line). It is edited in the setup steps: Text
  to check > "Landing page: subtitle and "In plain words"" > Subtitle. A new
  year copies it from the year before, to check like the other text.
- Back to top still focuses the H1 now that it sits in the band.
- Library `public` 1.10.0. No update hook (an unset `title_band_color` reads
  as Default). Install: `git pull`, then `drush cr`, then add the FY2027
  subtitle in the year's setup steps.

## 1.9.2 – Dec. 1, 2026

- The pages really are full width now: the meck theme (meck_uswds
  meck-content.css) caps elements in the main area at 1200px unless their
  class contains "full-width", and that rule outranked the book's own
  (1.9.1). The page wrapper gets `mbb-wrap--full-width`, which the theme
  leaves alone; the book keeps its own side gutters.
- No CSS or update hook. Install: `git pull`, then `drush cr`.

## 1.9.1 – Dec. 1, 2026

- /budget, the Introduction pages and agency pages use the full page width,
  with the same side gutters; the 87.5rem (1200px here) cap is gone. The
  Budget book block was already full width in a full-width section.
- Library `public` 1.9.1. No update hook. Install: `git pull`, then `drush cr`.

## 1.9.0 – Dec. 1, 2026

The Introduction: the budget book's narrative sections, written for the web.

- **Introduction chapter** on /budget, right after Budget at a glance: the
  year's text sections (Transmittal Letter, Executive Summary, Budget Process
  Overview, Balanced Scorecard Development, Program Review & Deep Dive) as a
  list beside a preview (kicker, summary, fact chips, "Read the …" Meck
  Button, Orange), then the **Budget Roadmap**.
- **Budget Roadmap** is the Interactive timeline chapter ("How this budget
  was made", renamed), now inside the Introduction only (no chapter or
  Contents link of its own). Its heading is an H3.
- **Section pages** at `/budget/introduction/{section}`: Contents nav,
  progress bar, kicker, read time, summary, facts, "On this page" from the
  body's Heading 3s (ids added on render), key figure cards on the Executive
  Summary, body, "In plain words", Previous / Next.
- **Admin:** Text and workbooks has an Introduction table (status, Edit
  section, Edit roadmap). `IntroForm` at
  `/admin/content/budget-book/{fy}/intro/{section}`, with limits (kicker 60,
  summary 320, 4 facts of 40). Saving marks the section checked. New years
  copy the text unchecked; Review and publish lists unchecked sections.
- **Contents nav:** Introduction is the first chapter, before the flat links
  after Budget at a glance; on a section page it is open with the page
  marked.
- **Links:** Meck Buttons inside the book keep their own colors (the book's
  link rule skips `.meck-button`).
- `scripts/meck-budget-intro-examples.php`: example text for trying the
  pages (marked "Example text"; `--clear` removes it).
- New: `Intro` class, theme hooks `mbb_intro` and `mbb_intro_page`,
  `js/mbb-intro.js` (ARIA tabs), routes `meck_budget_book.intro` and
  `meck_budget_book.intro_edit`. Library `public` 1.9.0. Kernel test
  `MeckBudgetBookIntroTest`.
- No update hook, no schema or config change. Install: `git pull`, then
  `drush cr` (new routes and theme hooks).

## 1.8.6 – Dec. 1, 2026

Every table in Budget at a glance, Budget Summaries and Revenue Detail folds
on phones, so those chapters are much shorter.

- Staff summary by agency and Staff changes by agency are one table, Staff by
  agency (`Tables::staff()`, `Builder::staffSection()`; anchor
  `#mbb-staffsummary` kept). Each agency is one accordion: closed, its
  budget-year FT and net FT change ("339 FT · +6"); open, its three earlier
  years, "What changed" (one line per position and kind of change that is not
  zero, signed, e.g. "Nurse (change in FY2027) +2"), then its budget year.
  Agencies with no position lines use their total row ("All positions").
  The duplicate Prior year / Budget year columns and agency total rows of
  Staff changes are gone. On phones each year and change is one line. Find
  an agency or position. Both workbook sheets are unchanged; compare view
  keeps the two tables. Unit test `TablesStaffTest`.
- Revenue Detail: the flat tables fold row by row on phones; Fire protection
  and law enforcement service districts and Service district revenue summary
  (by district type) and Budget summary by agency and funding source (by
  section) are accordions. A grouped table without totals folds without a
  total line.
- The key figure is the compare column, else the share, chart or change
  column, else the last.
- `js/mbb-fit.js` also marks tables in a column under 36rem as stacked (the
  CSS already shows them as cards), so they fold too.

- Grouped tables are accordions (phones and wide screens): Budget by agency
  and program (departments), Program funding choice matrix (quadrants) and
  Budget by Balanced Scorecard focus area (focus areas, with objectives).
- Flat tables fold row by row on phones only (Spec `fold`): Key figures
  compared, Charlotte-Mecklenburg Schools funding, Central Piedmont funding,
  Staff summary by agency and Staff changes by agency. Each row is one line
  with its name (and position title, in Staff changes) and its key figure
  (the compare column, else the last), named above the table ("Closed rows
  show FY2027 FT."); tap to see every column. Expand all above. Wide screens
  show these tables as before.

- Each department (or quadrant, in the choice matrix) opens and closes on its
  own; opening one never closes another. Closed, it is one button row:
  chevron, name, row count and, on phones, Total cost. On wide screens its
  "Department total" / "Quadrant total" row also shows. Opening it shows its
  program rows.
- Every department folds, including one-program departments: closed they
  show their total, open their one program (no repeated total).
- Phones: each department is one card; open, its programs are flat sections
  inside that card, not cards inside a card. The grand Total folds too:
  closed, one dark line with Total cost (wide screens keep the one Total row).
- Above each table: "Find a department or program" / "Find a quadrant or
  program" (a program match opens its group; the count is announced) and
  "Expand all" / "Collapse all" (accessible name ends "departments" or
  "quadrants").
- Accessibility: the chevron is an inline SVG (no icon font); the button has
  `aria-expanded` and `aria-controls`; totals are no longer italic or repeat
  the group name; focus and opened rows are kept clear of the sticky bars
  (WCAG 2.2 2.4.11); the hover underline only applies on devices that hover.
- Without JavaScript, and when printing, every row shows. A link to a row in
  a closed group opens it.
- New display rules in `Spec::DISPLAY`: `collapse` (the group noun), `rows`
  (the row noun, default program) and `fold`. Closed groups and folded rows
  show the key column (Total cost, Total budget, Budget year FT, ...). Compare
  view has no groups; with `fold` its rows fold on phones too.
- `js/mbb-fit.js` measures accordion tables open, so opening a group never
  switches the table to cards; `Drupal.mbbFit(wrap)` re-checks after a toggle.
- Library `public` version 1.8.6. Unit test `TablesCollapseTest`.
- Agency code CSG (Community Service Grants) added to the AgencyCodes list
  (schema and the Budget summaries and Agency templates' Lists sheet and
  named range), so the choice matrix's 21 Community Service Grants programs
  import without warnings. Earlier templates still import; download the new
  template to pick CSG from the dropdown. Unit test `AgencyCodesTest`.
- No update hook, no config change. Install: `git pull`, then `drush cr`.

## 1.8.5 – Nov. 26, 2026

- The JSON and CSV download buttons are Meck Buttons (White Orange) in a .meck-buttons group.

## 1.8.4 – Nov. 23, 2026

- Restored `/budget` as a module route for the full budget book.
  `/budget/agencies` now renders the agency list directly.
- The public book and agency list default to the newest published fiscal
  year and share the empty message “No annual budget has been published yet.”
- Inbound path processing preserves `/budget` and its subpaths through alias
  processing. Existing aliases and content can stay in place.

## 1.8.3 – Nov. 15, 2026

Muted gray (Mike approved; brief drewb-muted-gray-29-modules, Jarvis 9:17 PM ET).

- Muted text uses MeckNC Colors County 2020 Dark Grey #5d594d instead of the off-palette
  #565c65 (root `--meck-block-muted` reset and `var(--meck-block-muted, …)` fallbacks).
  7.0:1 on white (was 6.7:1); #5d594d is darker, so every light background gains contrast.
  Muted text on the 7 mid-tone tints keeps #3d4551 from meck_component_base.
- Library `public` version 1.8.3.
- Unchanged on purpose: field, select, search box and bar-track borders stay #565c65 (not muted text).
- No update hook, no config change. Install: replace the module folder, then `drush cr`.

## 1.8.2 – Nov. 15, 2026

Body text size and line height come from the MeckNC Typography tokens.

- Mike (Nov. 15, 8:08 PM ET): "They should pull from tokens, not hard
  coding." Body text in the book intro and the stat-card intro and labels now uses
  `font-size: var(--meck-type-body-size, 1.125rem)` and
  `line-height: var(--meck-type-body-line-height, 1.5rem)`.
- The tokens are the meck_typography body aliases of the Paragraph style
  (`--meck-type-body-size` = `--meck-type-paragraph-size`, 1.0.9 default
  1.125rem / unitless 1.333 = 18px / 24px). Changing the Paragraph style in
  MeckNC Typography now changes this text too. Without meck_typography the
  Figma values 18px / 24px apply. Before: a hard-coded 1.0625rem (17px)
  or the paragraph size with the card's 1.35 / 1.5 line height.
- Files: `css/mbb.css`, `components/stat-cards/stat-cards.css`. Type only: colors, headings and spacing are unchanged.
- Test: `BodyTypographyTokenTest` (Unit); the Kernel test expects 1.8.2.
- CSS only. No PHP, template, update hook or config change. Install:
  replace the module folder, then `drush cr`.

## 1.8.1 – Nov. 15, 2026

Hardcoded gray text now uses --meck-block-muted.

- Tints follow-up 2 (Checker, 2:35 PM ET): stat-card meta text and the jump-box icon that were a literal #565c65 now use
  var(--meck-block-muted, #565c65) (or the component muted variable that
  already points at it), so it reaches 4.5:1 on the 7 mid-tone tint
  backgrounds. Borders and backgrounds are unchanged.
- Requires `meck_component_base (>=1.5.1)`.
- Install: replace the module folder, then `drush updb -y` and `drush cr`.
  No update hook, no config change; saved blocks render as before.

## 1.8.0 – Nov. 15, 2026

Theme-independent colors and type.

- The single stat card top bar color (settings) offers every visible palette
  group, kept to colors with 3:1 on the white card (the existing save check
  still runs); a palette pick is saved as its ref and printed only as an
  inline --mbbsc-accent on each card. Rotating colors and saved theme names
  render exactly as before.
- The .mbbsc and .mbb roots reset the block roles; the default purple of the
  stat-card heading/value/bar and the block-level budget tables follows a
  .meck-colors--{group} section. Budget-book page chrome (jump menu, agency
  cards, side navigation) keeps County 2020 purple.
- Intro text uses --meck-type-paragraph-size (fallback 1.125rem).
- Requires `meck_component_base (>=1.5.0)`. Install: replace the module
  folder, then `drush updb -y` and `drush cr`. No update hook, no config
  change; saved blocks render as before.

## 1.7.5 – Nov. 14, 2026

- **Stat card top bars all pass 3:1 on the white card** (Addendum 19). In
  the rotation, gold and green are replaced by the nearest palette colors
  (CIEDE2000) that pass 3:1 and stay distinct from teal, purple, poppy red
  and logo blue (ΔE 10 or more):
  - Gold #c1962e (2.74:1) → County 2027 Light orange #df663d (3.44:1,
    ΔE 26.70)
  - Green #b0d239 (1.73:1) → County 2027 Green #357320 (5.79:1, ΔE 33.45)
- The new colors print `var(--meck-county-2027-*, #hex)` with a same-hex
  fallback, and can be picked as the one stat card color too.
- `meck_budget_book_post_update_stat_card_bar_colors` moves a site-wide
  setting saved as gold or green (any name or ref) to its replacement;
  other values are left alone.

## 1.7.4 – Nov. 14, 2026

- **Stat card top bar color** on the Budget book settings page (MeckNC Colors
  picker, Addendum 17). Empty, the default and every site before 1.7.4: the
  cards rotate their bar colors exactly as before (teal, purple, poppy red,
  logo blue, gold, green). A chosen color is used on every stat card. Colors
  under 3:1 against the white card are refused (WCAG 2.2 1.4.11).
- Known, unchanged: in the rotation, gold (2.74:1) and green (1.73:1) are
  under 3:1 on white. Pick one color to avoid them.

## 1.7.3 – Nov. 14, 2026

- County 2020 colors in the CSS are written as `var(--meck-county-2020-*,
  #hex)`, so a color changed on the MeckNC Colors page reaches this
  component; the fallback hex keeps today's look when the token CSS is
  missing.
- Update `meck_budget_book_update_10161` turns on MeckNC Colors. Requires
  `meck_component_base (>=1.4.2)` and `meck_colors (>=1.0.2)`.

## 1.7.2 – Nov. 13, 2026

- **Watch how to update this component.** The Layout Builder configure form
  now calls `HowtoVideo::addToForm()`, so a **Watch how to update this
  component** button sits at the top of the form (above Title). It opens the
  shared accessible player from `meck_component_base` (captions on by
  default, transcript, Close and Esc). The button is a plain
  `type="button"`: it never submits, rebuilds or autosaves the form and
  stores no config.
- Ships the how-to video in this module: `howto/meck_budget_book.mp4` (1:57),
  `howto/meck_budget_book.vtt` captions and `howto/meck_budget_book.txt` transcript.
- No stored data or config changes; no update hook. Still depends on
  `meck_component_base` (heading library rules unchanged).

## 1.7.1 – Nov. 12, 2026

- Budget book block: the heading fields are the shared "Title and intro" group from `meck_component_base` (Title, Heading level, Display heading style, Highlight, Text align center, No heading). New blocks start with "No heading" checked, as before (no heading). The heading prints with the shared classes; without a Display heading style it keeps its old look (`meckco-heading-N`).
- "Show" lists only the parts on the chosen Page and refreshes with AJAX when the Page changes. Without JavaScript every saved choice is still checked on save.
- All three blocks (Budget book, Budget book page, Department budget): Block Title is relabelled "Admin label (editors only)"; the core "Display title" checkbox is hidden.
- Update hook `meck_budget_book_post_update_shared_heading_api` adds the new heading settings and saves an empty heading with "No heading" checked, so pages look the same. Blocks not yet updated are read the same way at runtime.
- Depends on `meck_component_base:meck_component_base (>=1.3.0)`.

## 1.7.0 - Nov. 12, 2026

Feature. Update: replace the changed files, run `drush updb -y && drush cr`.
No update hooks (updb reports none) and no table, settings or permission
change: the new chapters are stored per year in the year's texts JSON.
Needs Document List (`document_list`) and Interactive Timeline
(`interactive_timeline` 1.0.13 or later, for "open on entry" and the
column scroll fix), now declared as dependencies with
`meck_component_base`.

- **Two new chapters on /budget, right after Budget at a glance**, in the
  right column with the usual chapter chrome (2px #dfe1e2 rule between
  chapters, Back to top at the end):
  - **Budget documents** (`#budget-documents`): the Document list
    component, Compact cards (2 across, so five documents are 2 + 2 + 1),
    one list, no background.
  - **How this budget was made** (`#budget-process`): the Interactive
    timeline component, horizontal, white background, opening on the entry
    chosen in its "Horizontal layout: open on entry" setting. On phones the
    entries are stacked, as the component does.
  The headings are the components' own (H2 on /budget, one level lower in
  the Budget book block when its title shows), styled by the
  meck_component_base heading library; the chapter wrapper prints no
  heading of its own (`mbb_chapter` `component_heading`).
- **Contents** lists both as plain links right after Budget at a glance
  (no chevrons, no sub-sections). Phones: Contents stays above Budget at a
  glance, unchanged. Scroll spy and smooth links work as for every chapter.
- **Editing**: Annual budget > a year > Text and workbooks has a new
  "Chapters from components" table with **Edit chapter** for each
  (`/admin/content/budget-book/{fy}/chapter/documents` and `.../process`).
  The form is the component's own editor (Media Library / DAM picker for
  documents; entries with dates for the timeline). The book sets the
  heading text and level, style, layout and background. An empty chapter
  is not shown and has no Contents link; each new year starts empty.

## 1.6.2 - Nov. 11, 2026

Admin usability. Update: replace the changed files, run `drush cr`. No
update hooks, and no database, workbook, settings or permission change.

- **Shorter Department budget help.** The Department field help is one
  line, in both This site and Remote budget site modes.


## 1.6.1 - Nov. 5, 2026

Feature. Update: replace the folder, run `drush updb -y && drush cr`. No
update hooks (updb reports none), no database, workbook, settings or
permission change; `drush cr` rebuilds the theme registry for the new
template variables.

- **Agency page Contents lists that agency's sections.** On
  `/budget/agency/{slug}` the left Contents nav (and the phone Contents
  panel) is now a flat list of in-page links to the sections the page
  actually shows, in page order: At a glance (`#mbb-agency-cards`), Budget
  overview (`#mbb-budget-overview`), Position summary (`#mbb-positions`),
  Total expense over three years (`#mbb-expense-trend`), Programs
  (`#mbb-programs`, one link) and Major funding adjustments
  (`#mbb-adjustments`). A section the page does not have (for example
  Position summary and the three-year chart when comparing years) is not
  listed. No chapter, Budget at a glance or other-agency links; the nav is
  named "Agency contents". Scroll spy, smooth links and the phone panel work
  as before. `/budget` keeps the full book Contents, unchanged.
- **Full approved budget button in the Jump bar.** On agency pages an
  outline button, **Full approved budget**, sits next to Go and opens that
  fiscal year's full book: `/budget`, or `/budget?fy=YYYY` when the page was
  opened for a chosen year (with `preview=1` for admin previews), the same
  rule as every other book link. Not shown on `/budget`. The Jump search
  field is smaller (16rem basis, 20rem at most) so the buttons fit beside it
  on desktop; on phones it is still full width. Go and Previous / Next are
  unchanged.

## 1.6.0 - Nov. 4, 2026

Feature. Update: replace the folder, run `drush updb -y && drush cr`.
Update 10160 sets Budget data source to This site, so nothing changes until
you choose Remote. New permission-free public routes; no workbook re-import.

- **Budget feed.** Public, read-only JSON by fiscal year folder:
  `/budget/api/years`, `/budget/api/fy{YYYY}/departments`,
  `/budget/api/fy{YYYY}/departments/all` (every department's full budget in
  one file), `/budget/api/fy{YYYY}/department/{slug}`, each also as
  `newest`. Published years only, `schema: 1`, cacheable (tag
  `meck_budget_book`), no CORS, `noindex`.
- **Downloads.** `departments/all?download=1` saves
  `mecklenburg-budget-fy2027.json`; `departments/all.csv` gives flat rows
  (Fiscal year, Budget, Department, Department slug, Table, Row, Row label,
  Column, Value), UTF-8 with BOM. The Budget book block on /budget ends with
  "Download the data" (JSON and CSV buttons for the year shown), block
  setting "Show data download links", on by default.
- **Remote mode.** Configuration > Content authoring > Budget data source
  (`/admin/config/content/budget-book`): This site or Remote budget site
  plus a validated https address. In remote mode the Department budget
  block and its dropdown read one all-departments file per year from that
  site, cached 6 hours and shared by every block, refreshed by cron and
  after the response (visitors never wait), with the last copy kept and a
  watchdog warning when the site is down. It renders the same as local mode;
  View full budget book goes to `{address}/budget?fy=YYYY`.
- Tests: `tests/scripts/remote_mock_test.php` (mocked HTTP responses).


## 1.5.7 - Nov. 4, 2026

Fix. Update: replace the folder, run `drush updb -y && drush cr`. No update
hooks, no database, workbook or settings change.

- Five-year comparison of peer county tax rates and Project count by fiscal
  year start date were long grouped lists (67 and 32 rows, about 2,900 and
  1,400 pixels tall) and, with JavaScript off, could fall back to cards on
  laptops through the fixed-breakpoint wide-table rules. A new Spec `pivot`
  option rebuilds them from the same rows: one row per county with a banded
  Tax rate / Change header per fiscal year and an accessible R marker plus
  legend for revaluation years; one row per department with a column per
  start year and a Total column and row. They now need about 611 and 321
  pixels, fit the 910-pixel column at 1,280 and stay tables down to tablet
  width. Phone cards label each value in full. Every other table is unchanged.

## 1.5.6 - Nov. 4, 2026

Fix. Update: replace the folder, run `drush updb -y && drush cr`. No update
hooks, no database changes, no new permissions, no block settings change.

- **Budget by agency and program and Program funding choice matrix stay
  tables on laptop screens.** Every table on /budget and on all 27 agency
  pages was measured against the 910-pixel book column next to Contents at
  1,280 pixels. These two were the only ones too wide: Budget by agency and
  program (11 columns) needed 1,065 pixels and was cards at 1,280, 1,366
  and 1,600; the choice matrix (10 columns) needed 945 and was cards at
  1,280. Their cells now use 4-pixel side padding, figures and headings are
  .8125rem, and the Program name wraps (7rem minimum). They now need 865 and
  765 pixels. Phones still show cards. No data or labels changed; no other
  table changed. The two tables carry a new `programs` class in `Spec.php`.
- Five-year comparison of peer county tax rates (363 pixels) and Project
  count by fiscal year start date (206 pixels) fit with room to spare and
  are tables at every width from 1,280 to 1,600 in the test pages.

## 1.5.5 - Nov. 4, 2026

Fix. Update: replace the folder, run `drush updb -y && drush cr`. No update
hooks, no database changes, no new permissions, no block settings change.

- **Staff changes by agency stays a table on laptop screens.** It turned into
  cards at 1,536 and 1,600 pixels next to Contents. It now uses the 1.5.4
  two-row header: FY2026, Transfers, Changes after prior-year budget,
  Changes in budget year and FY2027 each sit once over their FT, PT and LPT
  columns (long group names wrap). Position title wraps (6rem minimum) and
  the number cells of this 17-column table use 5-pixel side padding. Its
  narrowest width dropped from 1,337 to 852 pixels, so it stays a table next
  to Contents on screens 1,280 pixels and wider. Phones still show cards,
  each value labeled "Transfers FT" and so on. No data or labels changed.
- **Accessibility.** Same as 1.5.4: `scope="colgroup"` group headers, hidden
  group text in each FT, PT and LPT header, `headers` on every cell, and the
  FT, PT and LPT headers are the sort buttons.
- `Tables::bands()` now also groups any label before FT, PT or LPT (not only
  years). It runs only for tables with `'band' => TRUE` in `Spec.php` (Staff
  summary and Staff changes). Other tables are unchanged.

## 1.5.4 - Nov. 4, 2026

Fix. Update: replace the folder, run `drush updb -y && drush cr`. No update
hooks, no database changes, no new permissions, no block settings change.

- **Staff summary stays a table on laptop screens.** On a laptop set to 125%
  display scaling (about 1,536 pixels wide) Staff summary by agency still
  turned into cards. It now has a two-row header: each year (FY2024 to
  FY2027) sits once over its FT, PT and LPT columns (`scope="colgroup"`,
  with `<colgroup>`s). Its narrowest width dropped from 949 to 693 pixels,
  so it stays a table next to Contents on screens 1,280 pixels and wider.
  Phones still show cards, each value labeled "FY2025 FT" and so on.
- **Accessibility.** Each FT, PT and LPT header carries its year as hidden
  text and every cell names its row and column headers (`headers`), so
  screen readers read "FY2025 FT" once. The FT, PT and LPT headers (and
  Agency) are the sort buttons; the year row does not sort.
- Other tables are unchanged. The banded header is turned on per table
  (`'band' => TRUE` in `Spec.php`) and only when two or more years share
  column labels.

## 1.5.3 - Nov. 4, 2026

Fix. Update: replace the folder, run `drush updb -y && drush cr`. No update
hooks, no database changes, no new permissions, no block settings change.

- **Wide tables fit a 1600-pixel screen next to Contents.** Staff summary by
  agency (13 columns) turned into stacked cards on a 1600-pixel screen,
  because its narrowest table width was 1,321 pixels: the 12 column headers
  ("FY2024 FT" and so on) could not wrap. Tables with 8 or more columns now
  let numeric headers wrap ("FY2024" over "FT"), use slightly tighter cells
  (6 by 8 pixels) and 15-pixel text, and let long agency names wrap. Staff
  summary now needs 949 pixels, so it stays a table in both One column
  (960) and One column full width (1,160). Phones still show cards.
- **Tables line up with the heading above.** The table wrapper and table
  ignore theme margins and padding, so the left edge matches the heading.

## 1.5.2 - Nov. 3, 2026

Change. Update: replace the folder, run `drush updb -y && drush cr`. No update
hooks, no database changes, no new permissions, no block settings change.

- **Department budget block: View full budget book links to that year's
  book.** The outline button at the bottom of the block now opens the full
  budget book for the fiscal year the block shows, for example
  `/budget?fy=2027`, instead of the agency page `/budget/agency/NAME`. When a
  new year is published the block and its button switch to that year by
  themselves. Label, placement and styling are unchanged. No other links
  change (links without `?fy=` still show the newest published year).

## 1.5.1 - Nov. 3, 2026

Fix. Update: replace the folder, run `drush updb -y && drush cr`. No update
hooks, no database changes, no new permissions, no block settings change.

- **Department budget block keeps the page margins.** In the meck theme a
  One column Layout Builder section is the full screen width and each
  component sets the 1,400-pixel site width and gutters itself (the Datum
  Text block prints `div.grid-container.usa-section ...` > `.grid-row.grid-gap`
  > `.grid-col.inner-children`). The block now prints the same container
  markup, so the theme's max width and padding apply and its left and right
  edges line up with the blocks above and below it. It ran edge to edge
  before.
- The **Budget book** block is unchanged: it still follows the section it
  is placed in (One column or One column full width).
- Themes without the USWDS grid get a fallback from the module CSS: max
  width 1,400 pixels, centered, padding 1rem (2rem from 640 pixels, 4rem
  from 1,024). Inside an element that is already a `.grid-container` the
  block adds no second set of padding.
- The table fit (1.4.2/1.4.3) measures the new inner column.
- Tests: Department block edges match a Datum Text sibling within 0 pixels at 1,920,
  1,600, 1,171, 922, 625 and 390 on Drupal 10 and 11, with and without
  JavaScript; axe clean; 1.5.0 and 1.4.3 suites (including /budget at
  1,600 full width) still pass.

## 1.5.0 - Nov. 3, 2026

New block. Update: replace the folder, run `drush updb -y && drush cr`. No
update hooks, no database changes, no new permissions.

- **New "Department budget" block** (`meck_budget_book_department`, Layout
  Builder category Mecklenburg Components). Puts one department's budget on
  any page, for example a department homepage. Its one setting is
  **Department** (every agency in the budget book, plus Non-departmental),
  next to Drupal's standard Title and Display title fields.
- It shows the same figures and layout as that department's page,
  /budget/agency/NAME: the eyebrow (for example "FY2027 Adopted Budget"),
  the year picker and compare option, At a glance cards, Budget overview,
  Position summary, Total expense over three years, Programs and Major
  funding adjustments. There is no Contents list, phone Contents bar,
  jump box or Previous/Next agency buttons, and it fits the page column it
  is placed in.
- Fixed by design, with no form settings: the newest published fiscal year
  (readers can still pick another published year), the department name as
  an H2 heading with H3 section headings and H4 program headings, and a
  "View full budget book" outline button (12px corners) to
  /budget/agency/NAME, keeping a chosen year.
- Uses the 1.4.3 table fit: tables that do not fit the column stack into
  cards, the meck theme's table wrapper is skipped, and the page never
  scrolls sideways. Use one Department budget block per page (section
  anchors such as `#mbb-budget-overview` repeat).
- Tested on Drupal 10 and 11 at 1,600, 1,171, 922, 625 and 390 pixels wide,
  with and without JavaScript: axe finds no WCAG 2.1 AA problems.

## 1.4.3 - Nov. 3, 2026

Fixes from the meck theme on the IDE at desktop width. Update: replace the
folder, run `drush updb -y && drush cr`. No update hooks.

- **Tables fit inside the meck theme's table wrapper.** The meck theme
  (`responsiveTableStyling`) wraps every `<table>` in
  `div.text-editor-table-responsive` with `overflow-x:auto;
  white-space:nowrap`. Inside it no budget cell wrapped, the wrapper
  scrolled instead of the budget column, and the 1.4.2 fit check never saw
  a table as too wide: Adopted fee changes was 2,361px wide (Comments on one
  line, Revenue generated off-screen), and Program funding choice matrix,
  Budget by Balanced Scorecard focus area, Fund balance allocation and the
  agency tables were wider than their column. Budget tables now carry
  `data-once="article"` so the theme skips them; `js/mbb-fit.js` removes any
  such wrapper that still appears inside the book, and checks the real
  table's width against the budget column; `css/mbb.css` turns off nowrap
  and the wrapper's scrolling inside the book. Numbers still stay on one
  line.
- **Built for a 1600px screen.** The Contents column is 272px (was 300px)
  with a 32px gap (was 40px), and tables with 7 or more columns use tighter
  cell padding, so tables use more of the width. At 1600px Adopted fee
  changes is a real 6-column table with Comments wrapping, in both the full
  width and the 1400px page layout; only tables that still cannot fit
  (Staff summary and Staff changes; at 1400px also Agency program summary)
  become cards.
- In a phone card a long word ("Windsor/Winterfield/Idlewild" in Capital
  projects) breaks instead of running past the card.
- Tested with a copy of the live meck theme's table script and styles: all
  40 /budget tables and two agency pages at 1600px (full width and 1400px),
  1171, 922, 625px columns and a 390px phone, D10 and D11, JS on and off, axe
  clean.

## 1.4.2 - Nov. 3, 2026

Fixes from the meck theme on the IDE. Update: replace the folder, run
`drush updb -y && drush cr`. No update hooks; the /budget page stays.

- **Tables fit narrow columns.** In the meck theme the content column next
  to Contents is about 625px, so Adopted fee changes clipped Comments and
  pushed Revenue generated off to the right. Every budget table now
  measures its own column (new `js/mbb-fit.js`) and becomes stacked cards
  when it does not fit, at any screen width; it goes back to a table when
  there is room. Without JavaScript, container queries by column count do
  the same. Checked for all 40 tables in 560-1000px columns: no clipped
  text, no sideways scroll. Wraps get `mbb-table-wrap--cN` classes.
- **One H1 with the Budget book block at H1.** The theme's page title is
  now hidden on that page wherever it comes from: a page title block in a
  region (block access), a Page title component in the page's layout,
  core or Datum `page-title` (Layout Builder render event; still shown in
  the Layout editor), and as a fallback any `.page-title` hero
  (`body.mbb-book-h1`). If another H1 is still visible, the book title is
  read as a level-2 heading (`aria-level="2"`).
  **H2 remains the default and is recommended.** No-code alternative:
  remove the Page title component from the /budget layout.
- Jump to an agency's no-JavaScript list fits a 390px phone.

## 1.4.1 - Nov. 3, 2026

**/budget is now a Basic page with the "Budget book" block**, like the
zoning ordinance pages (meck_ordinance). The module no longer has a /budget
route, so a node can own the /budget URL alias and editors get the normal
View / Edit / Layout tabs there.

Update: replace the folder, run `drush updb -y && drush cr`, then **create
the /budget page right away** (until you do, /budget is "Page not found"):

1. Content > Add content > Basic page. Title "Budget". URL alias `/budget`.
   Published. Save.
2. Layout tab > Add section > **One column** (or **One column full width**).
3. Add block > **Mecklenburg Components** > **Budget book**. Keep the
   defaults (Newest published year, show the title, H2) or choose H1 (see
   below). Add block > **Save layout**.

Basic page needs Layout Builder on with "Allow each content item to have
its layout customized" (Structure > Content types > Basic page > Manage
display). `drush cex` afterward to keep that display setting.

- **New block "Budget book"** (`meck_budget_book_page`, category
  Mecklenburg Components) renders the whole one-page book exactly as
  /budget did: year picker, Jump to an agency, the Contents nav, every
  chapter and table anchor (/budget#revenue, /budget#mbb-revenuebysource),
  smooth scroll and heading focus, Back to top, the agency cards and the
  phone Contents bar. Readers still use ?fy= and ?compare=; admins
  ?preview=1.
  - Fiscal year: Newest published year (default; follows each new
    publish) or one fixed published year (the year picker is then hidden).
  - Show the book title (on by default; "FY2027 Adopted Budget").
  - Heading level H1–H6, default H2: the book title uses that level and
    every heading in the book moves down with it (chapters one level lower,
    capped at H6). The look does not change. At H2 the node title stays the
    page's H1. At **H1** the book title is the page H1 and the theme's page
    title is hidden on that node (as meck_ordinance does), so the page
    looks exactly like 1.4.0's /budget.
  - The block title is hidden by default (`label_display: 0`).
- **The old "Budget book" block is now "Budget book part (one chapter,
  table or agency)"**. Same plugin id (`meck_budget_book`) and settings, so
  placed blocks are unchanged.
- **Removed the `meck_budget_book.landing` route (/budget).** Agency pages
  (/budget/agency/NAME, /budget/non-departmental) stay module routes; their
  Contents, Back and chapter links still go to /budget#… anchors.
  /budget/agencies still redirects to /budget#agencies. Links are built
  with `Builder::bookUrl()` (`Url::fromUserInput('/budget')`).
- **Post-update `meck_budget_book_post_update_book_page_node`** rebuilds the
  router and re-saves menu links that point at /budget (`internal:/budget`,
  or `route:meck_budget_book.landing`, which it changes to
  `internal:/budget`). **It creates no content.** The main menu "Budget"
  link (id 732, `internal:/budget`) keeps working: it lands on the new
  page once the alias exists (core re-saves it when the alias is created).
- **Status report warning** "Budget book page (/budget): No page has the
  URL alias /budget", with the steps; also a warning box on Manage years.
  OK once a node has the alias.
- **Built-in admin icons.** The pencil on the Departments Edit button and
  every other admin icon (Manage years, chapters, agencies, import, review,
  rename, remove) are inline SVGs from the module (`src/Icon.php`):
  `aria-hidden="true"`, `focusable="false"`, `currentColor`, 16px. They show
  in Claro and Gin without Font Awesome. The button keeps its accessible
  name "Edit <name>", outline look, 12px corners, 44px phone target,
  `aria-expanded` and Escape. The "Edit" text fallback is gone (not
  needed). Public pages still use the theme's Font Awesome as before.
- **Adopted fee changes table (Financial Appendices) laid out like the
  printed book** (FY2027 pages 488–496). It was squeezed: a repeated "Fee
  group" column, the Change column off the right edge, text columns right
  aligned in the phone cards and a sliver-thin Comments column.
  - Columns now Item, Current fee, New fee, Change, Comments, Revenue
    generated (the printed order). Item is the row header.
  - A heading row per department (`th scope="colgroup"`), then each fee
    group (e.g. "Immunizations", "GIS") as its own row group: its own
    `<tbody>` headed by a `th scope="rowgroup"` row. No repeated fee group.
  - Item and Comments take the spare width and wrap; the four money
    columns are right aligned and stay on one line. Comments are smaller,
    left aligned.
  - A blank Current fee reads "New" (as printed); Change is then the new fee.
  - No department subtotals or Total row (the printed book has none; they
    only summed Revenue generated).
  - Phones and narrow columns: the same stacked cards as the other budget
    tables, the item as the card heading and Comments under its label;
    empty Comments and Revenue rows are hidden. Wider screens: the usual
    focusable, labelled table region (scrolls sideways only if needed).
  - The import mapping was already right (Department, Fee group, Item,
    Current fee, New fee, Revenue generated, Comments); no workbook change.
  - New table options for this (in `Spec`): `subgroup`, `order`, `wide`,
    `blank`, `class`. Other tables are unchanged.
- Admin tables on phones (under 40rem) use .5rem cell padding and wrap
  long words, so the 3-column review table on a year page no longer runs
  5px past a 390px screen in Claro.
- Help, README and the guide (1.4.1 section) describe the new setup.

## 1.4.0 - Nov. 3, 2026

Replace the folder, then run `drush updb -y && drush cr`. There are no
update hooks (updb reports none) and no table or config changes. Removed
agencies' addresses and old names are kept in the state key
`meck_budget_book.retired_agencies`.

- **Departments on the year page.** `/admin/content/budget-book/{fy}` now
  has a Departments table (Status, Department, Workbook, Actions) with
  **Add department**, and per row **Import**, **Download template** and a
  pencil **Edit** menu with **Rename** and **Remove**.
  - Add uses the 1.3.0 name check: exact matches are refused or put back on
    their old address; likely matches ask, with nothing picked, and are
    never linked on their own.
  - Rename keeps the address (slug), saves the old name in `aliases`, and
    changes only this year unless "Show the new name in earlier years too"
    is ticked (unticked by default).
  - Remove goes to a confirm page and deletes only this year's row and data
    set. The address and old names are kept. Non-departmental can't be
    removed.
  - Published years: allowed, with a warning that the live site changes
    right away.
  - Every action is logged. Permission: `administer budget book`.
- **Edit menu.** `fa-solid fa-pen` (aria-hidden), name "Edit <name>",
  `aria-expanded`/`aria-controls`, Enter/Space/Escape, closes on Tab out or
  outside click; plain links without JavaScript; "Edit" text if Font
  Awesome is missing. New file `js/mbb-admin.js` (core/drupal, core/once).
- **"Template" is now "Download template"** on every row of the year page and Manage chapters, with the
  accessible name "Download template for <name>". It downloads the blank
  Excel workbook for that row (agencies all use the Agency page template).
- **Error summary** on the Add, Rename and Remove forms (forms use
  `novalidate` so the summary, not the browser bubble, reports problems).
- **Phone layout.** Under 40rem the chapter and department tables stack as
  cards with labels; buttons and menu items are at least 44px, cards grow
  with their buttons, and the Edit menu opens inside the screen.
- **Buttons** stay brand purple (#211746, filled or outline, 12px corners)
  in Claro and Gin, which otherwise restyle `.button`, including the
  Remove department button (no red buttons).
- **Agency page title per year.** With `?fy=`, the agency page title and
  heading use the name printed in that year, so a rename doesn't rewrite
  earlier years. New `Store::department($slug, $fy)`.

## 1.3.0 - Nov. 3, 2026

Run `drush updb -y && drush cr` after replacing the folder. There are no
database updates (updb reports none) and no table changes. Former agency
names are kept in each year's department list, which is already stored as
JSON, so nothing has to be converted.

- **Agency name check.** When a new year's agency is not spelled exactly
  like an agency from an earlier year, the admin forms ask before anything
  is saved, so a renamed or misspelled agency keeps one page, its past
  years and the year compare.
  - **Step 1: Departments.** New names that are like an earlier agency open
    a confirmation screen. Each name has its own group of choices: the best
    matches (up to 3, with a match score, the agency's name and the years
    it is in), Another existing agency (choose from a list of every agency)
    and Create as a new agency. Likely matches have no answer picked; a
    name like no earlier agency starts on Create as a new agency. Confirm
    and save stays blocked, with a list of problems at the top, until
    every name has an answer. Back to Step 1 keeps what was typed; Cancel
    saves nothing.
  - **Linking** keeps the existing agency's address (slug) and data sets.
    It keeps the existing name unless "it was renamed" is ticked, and both
    names are remembered, so the next year matches by itself. **Create as a
    new agency** adds a new address, as before.
  - Exact matches (same address, or a name already remembered for that
    agency) are linked with no questions. A likely match is never linked
    without a person's choice.
  - **Import.** When an Agency workbook's Settings B4 is like, but not
    exactly, its row's agency, the preview asks "Is this the same agency?"
    (no answer picked). Yes saves and remembers the name; No saves nothing.
    A clearly different agency is still refused, as before.
  - Every choice is written to the site log (Reports > Recent log
    messages, type meck_budget_book).
- New class `AgencyMatcher` (matching rules in the README) with unit tests
  in `tests/src/Unit/AgencyMatcherTest.php`.
- The FY2027 import script (Acquia Cloud IDE) stops before changing
  anything when an agency name is only like an earlier one, prints the
  likely matches and needs `MBB_MAP="Name=slug"` or `"Name=new"`.

## 1.2.1 - Nov. 2, 2026

Run `drush updb -y && drush cr` after replacing the folder. There are no
database updates (updb reports none) and no data changes. `drush cr` picks
up the new JavaScript and CSS.

- **Back to top** now goes all the way to the top of the page (scroll
  position 0, above the site header), as on meck_ordinance pages. Before,
  it stopped at the start of the budget content, below the top. It still
  scrolls smoothly (instantly with reduced motion) and moves focus to the
  H1 without the page moving again.
- In-page jumps keep their target and its focus outline clear of the
  mecknc.gov header, which turns fixed once the reader scrolls. The header
  height is measured at every width (and again on scroll and resize, like
  the 1.1.6 phone bar), so a jump made from the top of the page no longer
  lands a heading under the header. On phones the pinned Contents bar is
  still added below it.
- No other changes.

## 1.2.0 - Nov. 2, 2026

Run `drush updb -y && drush cr` after replacing the folder. There are no
database updates (updb reports none), no data changes and no workbook needs
to be imported again. `drush cr` is required: it removes the chapter page
routes and picks up the new templates and CSS.

The budget book is one page
- `/budget` now holds the whole book in order: Budget at a glance, Budget
  Summaries, Revenue Detail, Expenditure Detail, Capital Improvement
  Program, Financial Appendices, then Agencies (Departments with filter,
  sort and focus-area groups, then Non-departmental). Agency cards still
  link to the separate agency pages.
- Stable anchors: `#glance`, `#summaries`, `#revenue`, `#expenditure`,
  `#capital`, `#appendices`, `#agencies`, and every table keeps its
  `#mbb-{table}` id (for example `/budget#mbb-revenuebysource`).
- The Contents nav works like meck_ordinance 1.1.6 on the long page: sticky
  sidebar on desktop, sticky bar and panel on phones, each chapter's list
  opens as you scroll into it and closes as you leave it. A Contents click
  scrolls smoothly (instantly with reduced motion), moves focus to the
  heading and updates the address.
- Each chapter ends with the ordinance **Back to top** button (outline
  button, arrow-up icon, 12px corners, hidden in print). It scrolls to the
  top and focuses the H1.
- Everything is rendered in the page (no lazy rendering), so find in page
  and deep links work. Table rows are rendered without template whitespace,
  which halves the HTML: about 1.0 MB (about 74 KB gzipped) with the
  example data.
- The "Budget chapters" cards row is gone from `/budget` (the Contents nav
  replaces it), and the glance revenue and spending tables now appear once,
  in their chapters. The agency grid heading on `/budget` is "Agencies".

Removed pages
- `/budget/summaries`, `/budget/revenue`, `/budget/expenditure`,
  `/budget/capital` and `/budget/appendices` are removed: no routes and no
  redirects, so they return "Page not found" (404).
- Every link to them now goes to `/budget#chapter`: the agency-page Contents
  nav, the admin View links and path list on Manage chapters, the review
  preview links, the block chapter links, help and the guide. The chapter
  pager (previous and next chapter) is removed.
- Agency pages and `/budget/non-departmental` are unchanged, with the same
  nav, Jump to an agency and the previous and next agency buttons.
- Code: `Builder::chapterUrl()`, `Builder::buildBook()`, new `mbb_chapter`
  and `mbb-totop` templates, `chapterNav('book', ...)`; the `pager`
  variable of `mbb_page` is removed.

## 1.1.7 - Nov. 2, 2026

Run `drush updb -y && drush cr` after replacing the folder. There are no
database updates (updb reports none) and no workbook needs to be imported
again. `drush cr` is required (template, CSS and theme hook changes).

Budget at a glance gets the Contents nav
- `/budget` now has the same Contents nav as the chapter and agency pages:
  the ordinance-style list on the left on desktop, and the sticky Contents
  bar and panel on phones (900px and below). It lists every chapter in book
  order with Agencies last, including its Departments and Non-departmental
  sub-lists.
- "Budget at a glance" is marked as the current page (`aria-current="page"`,
  red bar and gray shading); no chapter is marked. The phone bar reads
  "Budget at a glance".
- On `/budget` the Agencies "All agency budgets" link is the in-page
  `#agencies`, so scrolling into Agency budgets opens Agencies and marks it.
- The key figures, Budget chapters cards and agency cards (filter, sort,
  groups) sit in the content column; the first block's top margin matches
  a chapter page's first section.
- Code: `Builder::buildPage()` calls `chapterNav()` for the landing in page
  mode (not for blocks or the agencies-only block); `chapterNav('landing')`
  returns the side and bar text with no pager. New `mbb_side` variable
  `glance_current`.

## 1.1.6 - Nov. 2, 2026

Run `drush updb -y && drush cr` after replacing the folder. There are no
database updates (updb reports none) and no workbook needs to be imported
again. `drush cr` is required (new nav markup, CSS and script).

Phone Contents bar (fix)
- On a phone the Contents bar was hidden behind the site header as soon as
  the page scrolled. The mecknc.gov header sits at the top of the page and
  becomes `position: fixed` (class `sticky`) only after you scroll. 1.1.5
  looked for fixed or sticky headers once, at page load, while the header
  was still static, so it never counted it: the bar stuck to the very top
  of the screen, under the header (z-index 300). The budget bar sits right
  under the breadcrumb, so it disappeared after a short scroll and stayed
  hidden. 1.1.6 checks every candidate header's position on each scroll,
  so the bar sticks just below the header, like meck_ordinance.
- The bar now sits between the page heading and the content, outside the
  content column, like the ordinance bar, and it is only shown once
  `js/mbb-nav.js` has run. Until then, and without JavaScript, the full
  Contents list shows in the page with every list open.
- Container queries now run on the heading block and the content column
  instead of the whole page wrapper, so no size container sits between the
  sticky bar or the panel and the screen (a precaution for older
  browsers). Tables in the content column now switch to their stacked
  phone layout by the column's width, not the page's.

Contents nav matches meck_ordinance 1.1.6
- Same markup pattern with an `mbb__` prefix: `.mbb__mbar` (outline button
  `.mbb__mtoggle` with the list icon and "Contents", then `.mbb__where`),
  `.mbb__layout`, `.mbb__side` (`aria-label="Budget book contents"`),
  `.mbb__side-hd` with an H2 and a `.mbb__close` button, `.mbb__tart`
  rows with `.mbb__tog` toggles (chevron on the left that turns to point
  down when open) or `.mbb__tlink` links, `.mbb__scrim` and
  `body.mbb-lock`. The 1.1.5 classes (`.mbb-side`, `.mbb-mbar`,
  `.mbb-layout`, `.mbb-main`, `.tog`) are gone; theme overrides that used
  them need the new names.
- Same CSS: 300px sidebar with a 2px border and 12px corners, sticky under
  the header, beside the content from 901px; the same 900px breakpoint for
  the bar; the bar's white background, 2px bottom rule, 12px margins and
  8px padding; the same type sizes and the theme's line height in the nav.
- Phones: Contents opens as a card over the page (12px from the sides, 10vh
  from the top, up to 80vh tall) with a dimmed backdrop, instead of full
  screen. Close (the ordinance's bordered button), the backdrop, Escape or
  a link closes it, and focus returns to the Contents button.
- The toggle that holds the section you are reading is marked like the
  ordinance's current article: poppy bar on the left and light gray
  background (1.1.5: purple bar). Before you reach a listed section, the
  chapter (and Agencies sub-section) that holds the page is marked.
- `--mbb-header-h` is now 7.5rem under 64em and 9.5rem from 64em, the
  ordinance's sticky offsets (1.1.5: 6.5rem and 10rem). Both clear the
  live header and its round logo (90px and 150px).

Kept from 1.1.5 (content-driven differences)
- Every list starts collapsed and opens as you scroll into its sections.
- Agencies has two sub-section toggles, Departments and Non-departmental.
- "Budget at a glance" is the first Contents row.
- The bar names the page until you reach a listed section.

## 1.1.5 - Nov. 2, 2026

Run `drush updb -y && drush cr` after replacing the folder. There are no
database updates (updb reports none) and no workbook needs to be imported
again.

Contents nav (chapter and agency pages)
- No list opens on page load any more. Like the meck_ordinance nav, a list
  opens when you scroll into its sections and closes when you scroll out,
  above the first section or past the last one. This covers each chapter
  on its chapter page and Non-departmental (with Agencies) on the
  Non-departmental page. Departments was open on every page in 1.1.4 and
  the current chapter was open on load; both now start collapsed.
- Only the lists that hold the section you are reading are open. A list
  you open or close with its toggle stays that way until you scroll into a
  different list (same as meck_ordinance). `aria-expanded` and the list's
  `hidden` state always change together.
- If keyboard focus is in a list when it closes on scroll, focus moves to
  the outermost toggle that closed, so it is never left on a hidden link.
- The chapter and sub-section that hold the page shown keep a purple bar
  and now have hidden text for screen readers: "(this page)" on a chapter
  page, "(includes this page)" on Agencies and its sub-section. 1.1.4 also
  marked Departments on chapter pages; it is now marked only on a
  department page.
- Department pages: the department links are other pages, so nothing on
  the page opens a list. Agencies and Departments stay collapsed and
  marked; open them to reach the department (`aria-current="page"`). The
  sidebar no longer scrolls to the department on load.
- The list you have scrolled into gets a light background on its toggle.
- Phone Contents panel: opens at the current section, or else at the
  marked toggle.
- Fixed: in Olivero the site header covered the top of the phone Contents
  panel (its Close button) at the top of the page, because the theme's
  main wrapper has its own z-index. While the panel is open the module
  lifts such wrappers and restores them on close.
- Phone Contents bar: on a chapter page it shows the chapter name until
  you scroll into a section (1.1.4 showed the first section's name even
  before you reached it), and again after you scroll back out.
- Without JavaScript every list is still open.

## 1.1.4 - Nov. 2, 2026

Run `drush updb -y && drush cr` after replacing the folder. There are no
database updates (updb reports none) and no workbook needs to be imported
again.

Public pages
- Departments and Non-departmental are now two separate sections, with
  departments first.
- Contents nav: the **Agencies** chapter has an "All agency budgets" link,
  then two sub-sections, each with its own toggle: **Departments** (the 26
  county departments A to Z) and **Non-departmental** (a "Non-departmental
  overview" link plus its 16 programs, linked to their sections on its
  page). On a department page Departments is open with the department
  marked; on the Non-departmental page Non-departmental is open and the
  program links follow your place on the page. Elsewhere Departments is
  open and Non-departmental collapsed. Each sub-section list is labeled by
  its toggle (`aria-labelledby`).
- `/budget#agencies` (Agency budgets): a **Departments** part
  (`#agencies-departments`) with the filter, the 3-button sort and the
  service-area groups, then a separate **Non-departmental** part
  (`#agencies-nondept`) with one card and its total. Non-departmental is no
  longer listed under Internal services, and the filter and sort skip it.
- Wording: "Filter departments", "Sort departments", "Showing 26 of 26
  departments", "All departments, A to Z".
- Jump to an agency: still lists every agency, now departments A to Z and
  then "Non-departmental (countywide costs)" last. Previous and next links
  follow that order: the last department (Sheriff's Office) leads to
  Non-departmental, which leads back to the first department.
- Previous and next agency links are now slim buttons (`usa-button
  usa-button--outline`, never `--secondary`): purple outline, 12px corners,
  smaller bold text and Font Awesome chevrons (`fa-chevron-left`,
  `fa-chevron-right`, hidden from screen readers). They keep a 44px touch
  target, a visible focus ring and the accessible names "Previous agency:
  ..." and "Next agency: ...".
- Unchanged: 1.1.1 anchor offsets, 1.1.2 sort, 1.1.3 nav (chapters in book
  order, Agencies last, phone Contents bar) and the jump box.

## 1.1.3 - Nov. 2, 2026

Run `drush updb -y && drush cr` after replacing the folder. There are no
database updates (updb reports none) and no workbook needs to be imported
again.

Public pages
- The left **Contents** nav now works like the meck_ordinance nav. It lists
  every chapter in book order, with the current chapter open to show its
  sections and the others collapsed (open one with its toggle).
- **Agencies** is the final chapter in the nav. It holds an "All agency
  budgets" link to `/budget#agencies` and every agency A to Z, including
  Non-departmental. The separate Agencies links under the chapters (Jump to
  an agency, Non-departmental) are gone.
- Agency pages now have the nav too. Agencies is open, the agency is marked
  `aria-current="page"` (bold, with a poppy left bar and light background)
  and the list scrolls so it is in view. The phone Contents bar shows the
  agency name and opens the same full-screen list. The "Jump to an agency"
  box and previous and next links stay.
- The Financial Appendices pager now ends with "Next chapter: Agencies".
- `/budget` keeps no left nav, matching the meck_ordinance index page. Its
  **Budget chapters** cards follow the nav order and end with **Agencies**
  (to `/budget#agencies`); the Non-departmental card moved into the
  agency list.
- Accessibility: the nav is a `<nav>` landmark labeled by its "Contents"
  heading, toggles use `aria-expanded` and `aria-controls`, the page's
  location uses `aria-current`. Without JavaScript every list is open.
  1.1.1 anchor offsets and the 1.1.2 sort are unchanged.

## 1.1.2 - Nov. 2, 2026

Run `drush updb -y && drush cr` after replacing the folder. There are no
database updates (updb reports none) and no workbook needs to be imported
again.

Public pages
- The **Agency budgets** sort on `/budget` now has 3 buttons:
  **By service area** (the cards grouped by focus area; selected when the
  page loads), **A–Z** and **Largest** (one list of every card, with no
  group headings, by name or by budget total, largest first).
- The filter box works in all 3 views.
- The buttons are a labeled toggle group ("Sort agencies") using
  `aria-pressed`. Tab reaches each button, arrow keys, Home and End move
  between them, and Space or Enter selects one. The status line announces
  the count and the sort, for example "Showing 27 of 27 agencies, sorted
  A to Z".
- Buttons use the usa-button outline style with 12px corners. The selected
  button is filled purple and also shows a check mark and an underline, so
  the state does not depend on color.
- The A–Z and Largest lists have a heading for screen readers ("All
  agencies, A to Z" or "All agencies, largest budget first"), so heading
  levels stay in order.
- A link to a focus-area group (for example `/budget#mbb-ag-internal-services`)
  switches back to By service area first.
- Without JavaScript the grouped view shows and the sort and filter
  controls stay hidden. The controls were showing without JavaScript in
  themes that do not hide `[hidden]` elements (Olivero); fixed.
- The 1.1.1 sticky-header fixes are unchanged.

## 1.1.1 - Nov. 2, 2026

Run `drush updb -y && drush cr` after replacing the folder. There are no
database updates (updb reports none) and no workbook needs to be imported
again.

Public pages
- In-page links and headings now stop below the meck theme's sticky header
  and round logo: `/budget#agencies`, "On this page", the chapter Contents
  nav, focus-area groups and agency page sections. Clearance comes from the
  new `--mbb-header-h` CSS variable (6.5rem under 64em, 10rem at 64em and
  up, measured on mecknc.gov) plus the admin toolbar offset Drupal reports.
  The desktop Contents nav sticks at the same offset. On phones, chapter
  pages also clear the Contents bar.
- New `js/mbb-anchor.js`: the meck theme pins its header only after the
  page scrolls, which pulled a jump target back under the header. After the
  scroll settles, the script lines the target up again (also after charts
  or phone table cards change the page height). It stops as soon as the
  visitor scrolls, types or touches the page.

Templates
- Templates are now labeled version 1.1 (Instructions sheet and the hidden
  `_meta` sheet). 1.1 has the agency Focus area row added in module 1.1.0;
  the label had stayed at 1.0. Version 1.0 workbooks still import.
- Manage years shows the template version and module version from the
  files themselves instead of a fixed "version 1.0".
- README and help text updated to match.

## 1.1.0 - Nov. 2, 2026

Run `drush updb -y && drush cr` after replacing the folder. Updates 10100
and 10101 run. Imported data is kept and no workbook needs to be imported
again.

Public pages
- Standard site margins: page content and the H1 sit inside `.mbb-wrap`,
  and the theme page title is hidden on budget routes (one H1 per page).
- `/budget/agencies` removed. It redirects (301) to `/budget#agencies`,
  keeping `fy` and `compare`.
- **Jump to an agency** combobox on `/budget` and every agency page. Without
  JavaScript it is a select list and a Go button (GET `/budget/agency`).
  Previous and next agency links on each agency page.
- **Agency cards** on `/budget`: total budget and full-time positions for
  each agency, grouped by the 5 Scorecard focus areas plus Internal
  services, with a filter box and a "Largest budget" sort.
- **Contents** left nav on chapter pages, like the ordinance pages: sticky
  with the current section marked on desktop; a Contents bar that opens a
  full-screen list on phones (Escape closes it, focus returns).
- Outline buttons in budget navigation use purple, not the theme's red.

Focus areas
- New per-year department setting **Focus area**. The Agency template
  Settings sheet has a Focus area row (drop-down) that import reads. An
  unknown value gives a warning and keeps the current group.
- **Manage agencies** shows the automatic value and allows a per-year
  override; overrides are kept when a workbook is imported again.
- Update **10100** backfills the focus area for the 27 FY2027 departments
  in every stored year.

Admin
- New toolbar item **Annual budget** (book-open icon) with **Manage years**
  (`/admin/budget/years`), **Manage chapters** (`/admin/budget/chapters`)
  and **Manage agencies** (`/admin/budget/agencies`). The "Budget book"
  link under Content is gone; `/admin/content/budget-book` redirects (301)
  to Manage years. Wizard paths are unchanged.
- Breadcrumbs: Home › Administration › Annual budget › Manage years › FY….
- Secondary actions use `usa-button--outline`; `usa-button--secondary`
  (red) is no longer used.
- Update **10101** gives the Budget editor role access to the Navigation
  sidebar when the Navigation module is on.

Kept from 1.0.1: the renderRoot() safety fix for the meck theme.

## 1.0.1 - Nov. 2, 2026

Bug fix. No database updates; imported data is kept.

- Fixed HTTP 500 "A stray renderRoot() invocation is causing bubbling of
  attached assets to break" on every public budget page with the meck theme.
  The theme's meck_preprocess_html() (meck.theme line 47) calls renderRoot()
  on the sidebar region. On budget book routes the module now swaps in a
  safe version (hook_theme_registry_alter) that renders a copy with
  renderInIsolation(). Other routes still run the theme's own code.
- Links between budget pages are generated without early rendering
  (Url::toString(TRUE)), and their cacheability metadata is added to the page
  and block render arrays.
- Help and README: version, update note and theme compatibility section.

## 1.0.0 - Nov. 1, 2026

First release.

- Permanent pages for the landing page, 5 chapters, the agency list, each
  agency and Non-departmental, with year picker and compare.
- Newest published fiscal year is the default; years sort by fiscal year
  and can be imported in any order.
- Start new budget year wizard: departments step, one screen of workbooks
  with Import buttons and Uploaded / Not uploaded status, review and publish.
- Excel import with header, number, formula and Settings checks, a preview
  and a confirm step before replacing data.
- 7 blank templates, EXAMPLE workbooks for FY2026 and FY2027 and a broken
  test file.
- Brand guide 2.4 bar charts with data-table alternatives; stacked tables
  on phones.
- "Budget book" Layout Builder block (Mecklenburg Components) with heading
  level setting.
- "Administer budget book" permission and "Budget editor" role.
