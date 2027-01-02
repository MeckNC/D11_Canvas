# Changelog

## 1.5.1 – Jan. 1, 2027

- The description in search results is the page's summary, on ordinances and policies. It was empty.

## 1.5.0 – Jan. 1, 2027

- All text follows MeckNC Typography: the title and headings (size, weight, line height and color of H1 to H4), paragraphs,
  lists, tables and the Contents list. Paragraphs had the browser's line height (1.15).

## 1.4.5 – Jan. 1, 2027

- A heading with no text of its own has no Back to top button after it.

## 1.4.4 – Dec. 27, 2026

- "Section IX" becomes a link when the page has Sec. IX.
- Lists that keep the labels of the law, such as (a) and iii., have hanging labels.

## 1.4.3 – Dec. 27, 2026

- Policies have a default official version note, worded as the one for ordinances (update 10116; a note someone wrote is kept).

## 1.4.2 – Dec. 27, 2026

- The icons are drawn with the County icon font (1.4.1 loaded it but did not use it).

## 1.4.1 – Dec. 27, 2026

- Icons show again: the Contents arrows, Copy link, Print, Filter and Back to top.
- No red line beside the "Contents" title.

## 1.4.0 – Dec. 27, 2026

- New Policy content type (Meck Policy). It works the same way as Ordinance: same fields, page, Contents, filter, section links, Print and list. Only the words differ, and numbers show as the policy writes them. Policies have their own topics and official version note (blank until someone writes it).
- `/policies` lists policies, with full-text search. The Ordinance list block can show policies.
- Roles get for policies what they have for ordinances, and the editorial workflow covers them (update 10115).
- Tables show as the County responsive table. One that it cannot hold keeps its scrolling box.
- A section body can have pictures from this site.
- "Section 2" and "Section 2.1.3" become links when the page has that section.
- Install: `drush updb -y`, then `drush cr`.

## 1.3.2 – Dec. 17, 2026

- Drupal Canvas can offer this block (its settings are fully described). No change to pages.

## 1.2.3 – Nov. 15, 2026

Muted gray (Mike approved; brief drewb-muted-gray-29-modules, Jarvis 9:17 PM ET).

- Muted text uses MeckNC Colors County 2020 Dark Grey #5d594d instead of the off-palette
  #565c65 (root `--meck-block-muted` reset and `var(--meck-block-muted, …)` fallbacks).
  7.0:1 on white (was 6.7:1); #5d594d is darker, so every light background gains contrast.
  Muted text on the 7 mid-tone tints keeps #3d4551 from meck_component_base.
- Libraries `ordinance` and `list` version 1.2.3.
- Unchanged on purpose: `--mo-gray` (search box and select borders) stays #565c65 (not muted text).
- No update hook, no config change. Install: replace the module folder, then `drush cr`.

## 1.2.2 – Nov. 15, 2026

Hardcoded gray text now uses --meck-block-muted.

- Tints follow-up 2 (Checker, 2:35 PM ET): the search-box icon color that used --mo-gray (#565c65) now uses
  var(--meck-block-muted, #565c65) (or the component muted variable that
  already points at it), so it reaches 4.5:1 on the 7 mid-tone tint
  backgrounds. Borders and backgrounds are unchanged.
- Install: replace the module folder, then `drush updb -y` and `drush cr`.
  No update hook, no config change; saved blocks render as before.

## 1.2.1 – Nov. 15, 2026

Darker muted text on tinted backgrounds.

- Tints follow-up (Mike, 1:53 PM ET): muted/secondary text on the 7 mid-tone
  tint backgrounds uses #3d4551 via --meck-block-muted (reset on the root,
  with a literal #565c65 fallback) so it reaches 4.5:1.
- Requires `meck_component_base (>=1.5.1)`. Install: replace the module
  folder, then `drush updb -y` and `drush cr`. No update hook, no config
  change; saved blocks render as before.

## 1.2.0 – Nov. 15, 2026

Theme-independent colors and type.

- The card top bar picker offers every visible palette group (3:1 checks
  unchanged); a palette pick prints its inline bar variable from the palette
  token with its hex fallback.
- The root .meck-ord resets the block roles; the default purple/teal follow
  a .meck-colors--{group} section.
- Small text uses --meck-type-small-size (fallback unchanged).
- The root also resets `--mo-bar: initial`, so a nested copy never inherits
  a parent's card bar color.
- Requires `meck_component_base (>=1.5.0)`. Install: replace the module
  folder, then `drush updb -y` and `drush cr`. No update hook, no config
  change; saved blocks render as before.

## 1.1.10 – Nov. 14, 2026

- **Card top bar color** (MeckNC Colors picker, Addendum 17) in the block
  form: the color of the 4px top bar on each ordinance card in the Ordinance list block. Only the bar. It opens
  on the color the bar has always had (poppy red); that color is not saved, so
  saved blocks keep the same settings and HTML. Another color prints the bar
  variable with a same-hex fallback. Colors under 3:1 against the white card
  and page are refused (WCAG 2.2 1.4.11); the default never is.
- Without meck_colors the setting is a plain select of the same colors.
- The bar color is not part of the block's HTML id, so ids never change.

## 1.1.9 – Nov. 14, 2026

- County 2020 colors in the CSS are written as `var(--meck-county-2020-*,
  #hex)`, so a color changed on the MeckNC Colors page reaches this
  component; the fallback hex keeps today's look when the token CSS is
  missing.
- Update `meck_ordinance_update_10113` turns on MeckNC Colors. Requires
  `meck_component_base (>=1.4.2)` and `meck_colors (>=1.0.2)`.

## 1.1.8 – Nov. 13, 2026

- **Watch how to update this component.** The Layout Builder configure form
  now calls `HowtoVideo::addToForm()`, so a **Watch how to update this
  component** button sits at the top of the form (above Title). It opens the
  shared accessible player from `meck_component_base` (captions on by
  default, transcript, Close and Esc). The button is a plain
  `type="button"`: it never submits, rebuilds or autosaves the form and
  stores no config.
- Ships the how-to video in this module: `howto/meck_ordinance.mp4` (1:40),
  `howto/meck_ordinance.vtt` captions and `howto/meck_ordinance.txt` transcript.
- No stored data or config changes; no update hook. Still depends on
  `meck_component_base` (heading library rules unchanged).

## 1.1.7 – Nov. 12, 2026

- The ordinance list block uses the shared "Title and intro" fields from `meck_component_base` (Title, Heading level, Display heading style, Highlight, Text align center, No heading) plus a separate "Show the title in a purple banner with the intro text" toggle, instead of the one "Heading style" select. Intro moves into "Title and intro" and shows only when Banner is on.
- An empty Title now falls back to the Admin label, like the other components; "No heading" means no heading. Block Title is relabelled "Admin label (editors only)"; the core "Display title" checkbox is hidden.
- The heading prints the shared style classes and loads `meck_component_base/heading`. The /ordinances page keeps its H1 banner.
- Update hooks: `meck_ordinance_update_10112` installs `meck_component_base` on sites without it; `meck_ordinance_post_update_shared_heading_api` maps Heading style to the new settings (Title banner → Banner on; Plain heading → Banner off; Visually hidden → Banner off and "Hidden (screen readers only)"), and saves an empty heading with "No heading" checked, so pages look the same. Blocks not yet updated are read the same way at runtime.
- Depends on `meck_component_base:meck_component_base (>=1.3.0)`.

## 1.1.6 (Nov. 1, 2026)

- Fixed: in **Contents**, articles with no sections (for example Subdivision
  "5. Amendments", "9. Enforcement", "10. Application and Processing Fees",
  "Appendix B" and the Zoning appendices) sat slightly out of line with the
  articles that have a chevron. Cause: the two kinds of entry were built
  differently. Articles with sections are a button with a 4px left border,
  14px padding, the Font Awesome chevron at its natural width and a 6px gap;
  articles without sections were a plain link with a fixed 24px left padding.
  The 24px guessed the chevron's width, so the names started about 5px
  apart (more or less depending on the icon font).
- Both kinds now use the same layout: the link has the same padding and gap
  as the button and an empty, hidden (`aria-hidden="true"`) spacer the same
  width as the chevron (`.625em`), and the chevron gets that same fixed width.
  Every article name now starts at the same place on desktop and in the phone
  Contents panel, on any ordinance.
- Changed files: `templates/meck-ordinance-page.html.twig` (the spacer) and
  `css/meck-ordinance.css` (`.meck-ord__tico`, `.meck-ord__side a.meck-ord__tlink`).
  The link text, link target and screen-reader output are unchanged.
- No update hook and no content or config change. Run `drush updb -y && drush cr`
  (updb reports no pending updates; `drush cr` applies the new template).
- Library versions set to 1.1.6. README and WCAG report updated.

## 1.1.5 (Nov. 1, 2026)

Documentation only. No change to markup, CSS, JavaScript behavior or stored content.

- Added `README.md`, `CHANGELOG.md` and `WCAG-2.1-AA.md`.
- Module description (`meck_ordinance.info.yml`) now lists the In plain words
  summary, cross-reference links, Back to top and full-text search.
- Help page (`/admin/help/meck_ordinance`) now describes the page features,
  the phone Contents bar and panel, full-text search, the settings page and
  the import scripts.
- **Sections** help text now lists every HTML tag the Body allows (it left out
  superscript, subscript, abbreviations, definition lists and preformatted text).
- **In plain words** help text now says the box sits under the title and
  summary, above the Official version notice, and that the reading grade shows
  once there are at least 12 words.
- New update `10111` swaps in the new help text on existing sites, only where
  the old default wording is still in place.
- Code comments corrected: the template lists `xref_count`; the formatter and
  `ordinance.js` describe the pinned phone Contents bar and panel; the CSS
  explains that phones use the measured `--meck-ord-top`; the import scripts
  give their alias, topics and safety rules.
- Library versions set to 1.1.5.

## 1.1.4 (Oct. 30, 2026)

- Phones: the Contents bar is pinned to the top of the screen. Its offset
  (`--meck-ord-top`) is measured, so jumps land below the bar.

## 1.1.3 (Oct. 30, 2026)

- Phones: Contents opens as a panel in view, with Close and Escape.

## 1.1.2 (Oct. 30, 2026)

- Added the Zoning Ordinance import (`import_zoning.php`, `zoning_sections.json`, alias `/zoning`).
- Wide tables scroll sideways in their own box.

## 1.1.1 (Oct. 28, 2026)

- Phones: no sideways page scroll (`minmax(0, 1fr)` columns); tables scroll in
  a box up to 640px wide; tables are labelled "Table: caption".

## 1.1.0 (Oct. 28, 2026)

- **In plain words** summary box (`field_ord_plain`, update 10110) with an
  editor-only reading grade.
- Cross-reference links ("Section 7.200", "Article 7", "of the zoning ordinance").
- Full-text search across ordinances on the list (`/ordinances/search.json`).

## 1.0.3 (Oct. 28, 2026)

- Smooth in-page jumps that update the address bar and move focus; none under
  reduced motion. Back to top after each article. Contents follows your scroll.

## 1.0.2 (Oct. 28, 2026)

- Print shows only the ordinance, with fallbacks for browsers without `:has()`.

## 1.0.1 (Oct. 28, 2026)

- Page padding, print starts at Article 1, exactly one H1 (update 10101),
  sticky header offset.

## 1.0.0 (Oct. 28, 2026)

- Ordinance content type, ordinance page, Ordinance list block and the
  Subdivision Ordinance import (76 items).
