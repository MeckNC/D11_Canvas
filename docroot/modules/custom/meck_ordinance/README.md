# Mecklenburg Ordinance (meck_ordinance) 1.4.0

Puts each County ordinance on one accessible HTML page, and lists them all at
`/ordinances` with full-text search. Built for ordinances.mecknc.gov (a single
site; no cross-site search).

- Drupal `^10.3 || ^11` (tested on 10.6 and 11.4)
- Depends on core Node, Taxonomy and Field only
- Package: Mecklenburg Components
- Icons are Font Awesome classes (`fa-solid fa-…`) from the meck theme; the
  module ships no icon font. Buttons use `usa-button usa-button--outline` /
  `--secondary` with 12px corners.

## Install or update

1. Upload the `meck_ordinance` folder to `docroot/modules/custom/`
   (unzip `meck_ordinance.zip` there; it has one top-level `meck_ordinance/` folder).
2. New site: `drush en meck_ordinance -y && drush cr`
3. Update: `drush updb -y && drush cr`
   (1.1.5 adds update 10111, which only refreshes two field help texts;
   1.1.6 has no update hook, so `drush cr` is what applies it).
4. Optional content: `drush php:script docroot/modules/custom/meck_ordinance/scripts/import_subdivision.php`
   and `.../scripts/import_zoning.php` (see "Import scripts" below).

On install the module turns on **Print the ordinance title as the H1 inside
the ordinance layout**, so the page has exactly one H1.

## What it adds

**Ordinance content type** (`ordinance`) with these fields:

| Field label | Machine name | Notes |
|---|---|---|
| Title | `title` | The ordinance name, for example "Zoning Ordinance". |
| Summary | `field_ord_summary` | Plain text, up to 200 characters. Shown on the card and under the title. |
| In plain words | `field_ord_plain` | Optional. 3 to 5 short points, one per line, plain text. Leave blank to hide the box. |
| Ordinance number or code reference | `field_ord_number` | Optional. |
| Official version note | `field_ord_official_note` | Optional. Blank uses the site-wide default. |
| Sections | `field_ord_sections` | Articles, sections and subsections in reading order (field type `meck_ordinance_section`). |
| Tags | `field_ord_tags` | Ordinance topics vocabulary (`ordinance_topics`). Used by the list filter. |

Each **Sections** item has **Level** (Article, Section or Subsection),
**Number** (for example 7.000, 7.200, 7.210; becomes the link `#sec-7-200`),
**Heading**, **Body** (basic HTML: paragraphs, line breaks, bold, italic,
links, superscript, subscript, abbreviations, lists, definition lists,
preformatted text and tables) and **History notes**.

**Policy content type** (`policy`): the same fields (its topics are in
`policy_topics`), the same page and the same list, at `/policies`. The wording
is in `src/DocumentType.php`.

**Ordinance page** (the "Ordinance layout" formatter on Sections), in this order:

1. Title as the H1 (when the setting is on), then the Summary.
2. **In plain words** box, with "Read the full ordinance" and the note
   "This summary is for help only. The full text below is the official version."
   People who can edit the ordinance also see an editor-only reading-grade note
   (Flesch-Kincaid) once the points have at least 12 words. Aim for grade 8 or lower.
3. **Official version** notice.
4. **Contents** (sticky on desktop; it highlights the article you are reading),
   **Filter within this ordinance** (shows "5 sections match …" and highlights
   matches), **Print**. In Contents, an article with sections has a chevron
   button that shows or hides its sections. An article with no sections is a
   plain link straight to the article (in the Subdivision Ordinance these are
   Article 5 Amendments, Article 9 Enforcement, Article 10 Application and
   Processing Fees and Appendix B; in the Zoning Ordinance, the appendices).
   It keeps an empty chevron-width space, so every article name starts in the
   same place on desktop and in the phone panel.
5. The articles. Every heading has **Copy link**; every article ends with
   **Back to top of [title]**.
   - Plain-text references such as "Section 7.200", "Sec. 7.200", "§ 7.200",
     "Article 7" and "Section 11.208 of the county zoning ordinance" become
     links at display time. Text inside links, headings and table header cells
     is never changed. Nothing is saved.
   - Wide tables scroll sideways inside their own box, labelled "Table: caption".
6. **Phones (900px and narrower):** a Contents bar is pinned to the top of
   the screen and shows where you are. Contents opens as a panel with a Close
   button; Escape closes it and focus goes back to the Contents button.
7. **Print** starts at Article 1 and prints only the ordinance.
8. In-page jumps scroll smoothly, update the address bar and move focus to
   the heading; no animation when the visitor asks for reduced motion.

**Ordinance list block** ("Ordinance list", category Mecklenburg Components)
and the `/ordinances` page ("Code of Ordinances"). Block settings: **Heading**,
**Heading level**, **Heading style** (Title banner, Plain heading, Visually
hidden), **Intro text**, **Show "How to read the code" box**, **How to read the
code text**, **Show "Official version" box**. The list has **Filter
ordinances** and **Sort** (Title A–Z, Title Z–A). Typing 3 or more letters also
searches the full text through `/ordinances/search.json` (250ms after the last
key press), and each card shows up to 3 matching sections with links.

**Settings** at Configuration > Content authoring > Ordinance settings
(`/admin/config/content/meck-ordinance`, permission "Administer ordinance
settings"): **Default official version note** and **Print the ordinance title
as the H1 inside the ordinance layout**.

## Import scripts

Run from the project root (on the IDE, `/home/ide/project`):

    drush php:script docroot/modules/custom/meck_ordinance/scripts/import_subdivision.php
    drush php:script docroot/modules/custom/meck_ordinance/scripts/import_zoning.php

| Script | Node title | Alias | Topics | Items |
|---|---|---|---|---|
| `import_subdivision.php` | Subdivision Ordinance | `/subdivision` | Land development, Watershed, Streets | 76 (11 articles, 41 sections, 24 subsections), 4 tables |
| `import_zoning.php` (reads `zoning_sections.json`) | Zoning Ordinance | `/zoning` | Land development, Zoning districts, Watershed | 430 (19 articles, 50 sections, 361 subsections), 41 tables |

Both are safe to run again: they update the same node as a new revision. They
touch no other node, refuse to edit test nodes 501–504, and leave the alias
alone if another path already uses it.

## Update hooks

- `10101`: turn on the title-as-H1 setting.
- `10110`: add the In plain words field.
- `10111` (1.1.5): refresh the Sections and In plain words help text. Only
  replaces the old default wording; text an admin changed is kept.

## Remove the module

Uninstalling leaves the Ordinance content type, its fields and the Ordinance
topics vocabulary in place (they are normal site config). Before
`drush pmu meck_ordinance`, delete all Ordinance content (the Sections field
type is in use otherwise). To install again on the same site, also delete the
Ordinance content type and the Ordinance topics vocabulary first, or Drupal
reports that the config already exists.

## Accessibility

WCAG 2.1 AA. See `WCAG-2.1-AA.md` for test results.

## Card top bar color (1.1.10)

The block form's **Card top bar color** picks the color of the top bar on
each ordinance card in the Ordinance list block from the MeckNC Colors palette. It starts on the color the bar has
always had (poppy red); colors under 3:1 against white are refused.

## Theme-independent colors and type (1.2.1)

<!-- theme-independent 1.2.1 -->
Darker muted text on tinted backgrounds.

- Tints follow-up (Mike, 1:53 PM ET): muted/secondary text on the 7 mid-tone
  tint backgrounds uses #3d4551 via --meck-block-muted (reset on the root,
  with a literal #565c65 fallback) so it reaches 4.5:1.
- Requires `meck_component_base (>=1.5.1)`. Install: replace the module
  folder, then `drush updb -y` and `drush cr`. No update hook, no config
  change; saved blocks render as before.

## Theme-independent colors and type (1.2.0)

<!-- theme-independent 1.2.0 -->
The component styles itself from MeckNC Colors and MeckNC Typography tokens
with literal fallbacks, so it looks the same on the meck theme, Olivero or
any other theme, and with meck_colors or meck_typography turned off.

- The card top bar picker offers every visible palette group (3:1 checks
  unchanged); a palette pick prints its inline bar variable from the palette
  token with its hex fallback.
- The root .meck-ord resets the block roles; the default purple/teal follow
  a .meck-colors--{group} section.
- Small text uses --meck-type-small-size (fallback unchanged).
- The root also resets `--mo-bar: initial`, so a nested copy never inherits
  a parent's card bar color.

Shared rules (meck_component_base 1.5.0): the stylesheet resets its block
roles on the component root, so a nested copy never inherits a parent's
colors; a Layout Builder section class such as `meck-colors--park-and-rec`
cascades in; a block's own pick is an inline `--meck-block-*` variable that
wins over the section. Default blocks carry no inline style.

Install / update: replace the module folder, then `drush updb -y` and
`drush cr`. There is no update hook and no config change.
