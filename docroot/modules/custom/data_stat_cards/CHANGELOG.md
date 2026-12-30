# Changelog

## 1.5.2 – Dec. 30, 2026

- Regular is no longer an icon style; cards saved with it show Solid.

## 1.5.1 – Dec. 17, 2026

- Drupal Canvas can offer this block (its settings are fully described). No change to pages.

## 1.5.0 – Dec. 7, 2026

Reading order: number first (Mike, Dec. 7).

- Labels are written to follow the number ("8%" then "Of all individuals living in
  Mecklenburg County have a disability."), but screen readers and the card link's name read
  the label first. The DOM is now value, label, trend, the same as the visual order, so the
  link name is "8% Of all individuals living in Mecklenburg County have a disability."
  The CSS `order` that moved the value up is gone; the layout looks the same.
- Because a value-first `dt`/`dd` pair isn't valid, the card is a `div` of blocks
  (`dsc__value`, `dsc__label`, `dsc__trend`) instead of a `dl`. Still one link per card.
- Unchanged: the visible count-up copy is `aria-hidden` and the final value is in
  `dsc__vh` text, so each number is announced once.
- Count-up: with reduced motion the final number shows with no animation (as before); if
  the setting turns on while a number is counting, it jumps straight to the final value.
- No new fields, no content or config changes. `drush cr` after deploy.

## 1.4.3 – Nov. 15, 2026

Muted gray (Mike approved; brief drewb-muted-gray-29-modules, Jarvis 9:17 PM ET).

- Muted text uses MeckNC Colors County 2020 Dark Grey #5d594d instead of the off-palette
  #565c65 (root `--meck-block-muted` reset and `var(--meck-block-muted, …)` fallbacks).
  7.0:1 on white (was 6.7:1); #5d594d is darker, so every light background gains contrast.
  Muted text on the 7 mid-tone tints keeps #3d4551 from meck_component_base.
- StatCardStyles::CARD meta (as-of/source text) is #5d594d.
- No update hook, no config change. Install: replace the module folder, then `drush cr`.

## 1.4.2 – Nov. 15, 2026

Body text size and line height come from the MeckNC Typography tokens.

- Mike (Nov. 15, 8:08 PM ET): "They should pull from tokens, not hard
  coding." Body text in the intro and the card labels now uses
  `font-size: var(--meck-type-body-size, 1.125rem)` and
  `line-height: var(--meck-type-body-line-height, 1.5rem)`.
- The tokens are the meck_typography body aliases of the Paragraph style
  (`--meck-type-body-size` = `--meck-type-paragraph-size`, 1.0.9 default
  1.125rem / unitless 1.333 = 18px / 24px). Changing the Paragraph style in
  MeckNC Typography now changes this text too. Without meck_typography the
  Figma values 18px / 24px apply. Before: a hard-coded 1.0625rem (17px)
  or the paragraph size with the card's 1.35 / 1.5 line height.
- Files: `components/stat-cards/stat-cards.css`. Type only: colors, headings and spacing are unchanged.
- Test: `BodyTypographyTokenTest` (Unit); the Kernel test expects 1.4.2.
- CSS only. No PHP, template, update hook or config change. Install:
  replace the module folder, then `drush cr`.

## 1.4.1 – Nov. 15, 2026

Hardcoded gray text now uses --meck-block-muted.

- Tints follow-up 2 (Checker, 2:35 PM ET): stat-card meta text that was a literal #565c65 now uses
  var(--meck-block-muted, #565c65) (or the component muted variable that
  already points at it), so it reaches 4.5:1 on the 7 mid-tone tint
  backgrounds. Borders and backgrounds are unchanged.
- Requires `meck_component_base (>=1.5.1)`.
- Install: replace the module folder, then `drush updb -y` and `drush cr`.
  No update hook, no config change; saved blocks render as before.

## 1.4.0 – Nov. 15, 2026

Theme-independent colors and type.

- Card accent, icon color and section background pickers offer every visible
  MeckNC Colors group (County 2020, County 2027, Park and Rec), kept to
  colors that pass: accent 3:1 on the white card, icon 3:1 on its own badge
  tint, background 4.5:1 for every section text color.
- A palette pick is saved as its ref and printed as one inline variable on
  its own element (--dsc-accent on the card, --dsc-icon on the badge,
  --meck-block-bg on the section). Saved theme names render exactly as
  before (same classes).
- The section root resets --meck-block-primary (purple, or the section group
  primary inside a .meck-colors--{group} section), --meck-block-bg and
  --meck-block-highlight, so nested copies never inherit.
- Small text uses --meck-type-small-size (fallback 0.875rem).
- Requires `meck_component_base (>=1.5.0)`. Install: replace the module
  folder, then `drush updb -y` and `drush cr`. No update hook, no config
  change; saved blocks render as before.

## 1.3.3 – Nov. 14, 2026

Colors now use the MeckNC Colors picker.

- Section background, card accent, icon color and the settings page's
  "Accent for the first new card" show the MeckNC Colors swatch picker
  (only the colors each one offered before, no shades). Without meck_colors
  they stay select lists.
- The picker submits palette refs (for example `county_2020/teal`); they are
  saved as the same theme names as before (`primary-color-teal`), so saved
  blocks and markup are unchanged. The 1.0.x `meck_*`, `white` and
  `faded_purple` keys are still read (they were already rewritten by update
  10101), so no new post update is needed.
- Requires `meck_component_base (>=1.4.2)` and `meck_colors (>=1.0.2)`;
  `data_stat_cards_update_10104` turns on MeckNC Colors if it is not on yet.
  Run `drush updb` then `drush cr`.
- County 2020 colors in the CSS are written as
  `var(--meck-county-2020-*, #hex)`, so a color changed on the MeckNC
  Colors page reaches this component; the fallback hex keeps today's look
  when the token CSS is missing.

## 1.3.2 – Nov. 13, 2026

- **Watch how to update this component.** The Layout Builder configure form
  now calls `HowtoVideo::addToForm()`, so a **Watch how to update this
  component** button sits at the top of the form (above Title). It opens the
  shared accessible player from `meck_component_base` (captions on by
  default, transcript, Close and Esc). The button is a plain
  `type="button"`: it never submits, rebuilds or autosaves the form and
  stores no config.
- Ships the how-to video in this module: `howto/data_stat_cards.mp4` (2:01),
  `howto/data_stat_cards.vtt` captions and `howto/data_stat_cards.txt` transcript.
- No stored data or config changes; no update hook. Still depends on
  `meck_component_base` (heading library rules unchanged).

## 1.3.1 – Nov. 12, 2026

- Headings use the shared heading API in `meck_component_base` 1.2.0: the shared `HeadingSettingsTrait` and `Heading` class replace this module's copy of `HeadingSettingsTrait`, its `heading` component and its `heading_fallback` library and `css/heading-fallback.css` (the shared zero-specificity `meck_component_base/heading` library is attached instead).
- Settings use the six shared keys (`heading`, `heading_level`, `heading_display`, `heading_highlight`, `heading_center`, `heading_none`) instead of the nested `heading` mapping.
- The block form shows the shared "Title and intro" group: Title (optional), Heading level H1–H6, Display heading style (now also "Hidden (screen readers only)"), Highlight, Text align center and No heading, with the shared help text.
- "No heading" now always means no heading.
- Update hooks `data_stat_cards_update_10103`, `data_stat_cards_post_update_shared_heading_api`: install `meck_component_base` and move saved settings onto the shared keys, so existing pages keep the same heading text, level and classes.
- Depends on `meck_component_base:meck_component_base (>=1.3.0)`.
- Block Title is relabelled "Admin label (editors only)"; the core "Display title" checkbox is hidden.

## 1.3.0 (27 Oct 2026)

### Added

- **Font Awesome icon** per card (optional): icon name without the `fa-`
  prefix (the field links to fontawesome.com/search), **Icon style** (Solid,
  Regular, Light, Thin, Duotone, Brands) and **Icon color** (Purple, Teal,
  Logo blue, Poppy red, Poppy red adjusted, Black, Cool gray; only colors
  with at least 3:1 on the tinted badge are offered). Printed the same way as
  the site's other icon components:
  `<i class="meckco-fa-icon fa-{style} fa-{icon} meckco-{color}" aria-hidden="true">`
  in a tinted round badge above the number. A pasted class list such as
  `fa-solid fa-users` is cleaned to `users`.
- Font Awesome is not bundled. The module reuses the theme library
  `meck/icon-fa` when the meck theme provides it (`data_stat_cards/fontawesome`
  depends on it; `hook_library_info_alter()` drops the dependency on sites
  without it). When Font Awesome is not on the page, icon badges are hidden
  and trend arrows fall back to inline SVG arrows, so nothing breaks.
- **Structured trend**: Direction (Up, Down, No change), **Change** ("4%",
  "3 points"), **Compared with** ("from last year") and **Is up good or
  bad?** (Up is good, Up is bad, Neither). The direction is always written
  out ("Up 4%", "Down 5 days", "No change") in a chip with a Font Awesome
  arrow (`arrow-trend-up`, `arrow-trend-down`, `arrow-right`). Teal = better,
  red = worse, gray = neither; screen readers also hear ", an improvement" or
  ", a decline".
- **As of date** (date picker, printed as `<time datetime>` in AP style,
  e.g. "As of Sept. 30, 2026") next to the existing free-text period
  ("FY2026", "Q3 2026"). Use one or the other.
- **Corner style**: Rounded (12 px, default) or Square.
- Builder: each card is a collapsible "Card N: label" panel with Icon, Trend
  and Source and date groups. The first card, new cards, the card just
  moved or changed and cards with errors are open. "Add card" is now "Add
  another card".
- Editor notes in the Layout Builder preview when cards have icons but Font
  Awesome is not available, and per card still using 1.2.0 trend text.
- Update hook `data_stat_cards_update_10102`.

### Changed

- **Count-up is on by default for new blocks.** Blocks saved before 1.3.0
  keep their own setting. Still skipped under reduced motion, and the final
  number is always in the HTML.
- When count-up is turned off site-wide the per-block checkbox is hidden and
  each block keeps its saved setting (1.2.0 cleared it on the next save).
- Cards and the filled background use 12 px corners (was 6 px).
- The trend text field from 1.2.0 is only shown on cards that already have
  one; it is cleared as soon as Change or Compared with is filled in. Trend
  text is no longer required.
- Poppy red (#ef3e3d) stays in the accent and icon color lists. It is used
  only as a thin accent bar or icon color, never as a background behind
  text (nothing in 1.2.0 put it behind text, so no swap to Poppy red
  adjusted was needed).

### Upgrade notes

- Run `drush updb -y` then `drush cr` after replacing the files.
  `data_stat_cards_update_10102` writes `count_up` out explicitly (off where
  it was never saved, so old blocks do not start animating), adds
  `corners: rounded` and the new empty card keys to every block in block
  layout, Layout Builder defaults and overrides. Blocks render the same as
  before apart from the 12 px corners; 1.2.0 trend text is kept and shown
  as written.
- No new entity types, media types or fields; no CDN assets.

## 1.2.0 (26 Oct 2026)

### Added

- **Link (optional)** on every card. When filled, the whole card (label,
  value and trend) becomes one link. Start typing a page title to pick a node
  from the suggestions (stored as `entity:node/N`, so the link follows URL
  alias changes), or enter a local path (`/node/123`, `/search?keyword=parks`,
  `#id`, `?query`) or a full `http://`/`https://` address. Other schemes
  (`javascript:`, `data:`, `mailto:`, protocol-relative `//host`) are
  rejected with an error on the card. Stored in the block configuration as
  `stat_cards.cards[].link` (schema: string).
- Hover and keyboard focus states for linked cards: link-blue border
  (#1a4480), deeper shadow, blue underlined label and a small arrow after the
  label. The card lifts 2 px only when the visitor has not asked for reduced
  motion. Keyboard focus shows a 3 px #1a4480 ring around the whole card
  (on the link itself in browsers without `:has()`).

### Changed

- Linked cards are access-checked at render time: a link to an unpublished,
  deleted or otherwise inaccessible page renders the card unlinked for that
  visitor instead of producing a broken link (cache tags and contexts are
  merged into the block).

### Upgrade notes

- No update hook and no `drush updb`: cards saved with 1.1.x have no `link`
  key and render exactly as before. Run `drush cr` after replacing the files.
- Unlinked cards keep the same markup and styling as 1.1.3.

## 1.1.3 (23 Oct 2026)

### Changed

- The block is listed under **Mecklenburg Components** in Layout Builder's
  "Add block" list and the block library.

## 1.1.2 (23 Oct 2026)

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
- The Layout Builder preview has an editor note when the block Title is used
  as the heading (where the component has editor notes).

## 1.1.1 (23 Oct 2026)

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
- The intro editor is no longer restricted to `basic_html`.

## 1.1.0 (23 Oct 2026)

- Heading settings, matching the meck theme (subheading / image-text): a
  **Title and heading** group in the block form with **Title** (optional;
  empty renders no heading), **Heading level** (H1–H6, default H2),
  **Display heading style** ("Same as heading level" or H1–H6), **Highlight**
  (None or the meck colors) and **Text align center**. Markup:
  `<hN class="dsc__heading meckco-heading-M meckco-highlight <color>
  meckco-heading-text-align--center">`. The section stays a `<section>`
  labelled by the heading id (`aria-labelledby`).
- The section heading and heading level moved from the card builder to the
  block's "Title and heading" settings.
- Accent keys now use the meck values (labels in brackets): `primary-color-teal`
  (Teal), `primary-color-poppy-red` (Poppy red),
  `primary-color-poppy-red-adjusted` (Poppy red adjusted),
  `primary-color-purple` (Purple), `secondary-color-cool-gray` (Cool gray),
  `secondary-color-gold` (Gold), `secondary-color-blue` (Blue),
  `secondary-color-green` (Green), `secondary-color-logo-blue` (Logo blue).
  1.0.x keys still work: meck_purple → primary-color-purple, meck_teal →
  primary-color-teal, meck_poppy_red → primary-color-poppy-red-adjusted (the
  same #d93838), meck_logo_blue, meck_blue, meck_gold, meck_green and
  meck_cool_gray → the matching secondary-color-* value.
- Backgrounds now use the meck bgColor values: `''` "None (white)",
  `color-overlay-gray` "Overlay gray" (new), `color-faded-purple` "Faded
  purple". 1.0.x `white` and `faded_purple` still work. The meck
  `bg-meckco-*` classes are added so the theme can style them.
- Update 10101: the section heading becomes the block title with the same
  level and "Same as heading level" (unchanged outline and look); a visible
  block label with no heading becomes the title (H2) and the label is hidden;
  accent and background keys and the default accent setting are renamed.
  Covers the block layout and Layout Builder defaults and overrides.
- Minimal fallback CSS for the meck heading classes when the meck theme is not
  the active theme.

## 1.0.0 (22 Oct 2026)

- Initial release: "Data stat cards" Layout Builder block, card builder form
  element (AJAX Add/Move/Remove with announcements and focus management),
  `stat-cards` Single Directory Component, optional count-up (off by default,
  respects reduced motion), settings page with contrast table, config schema,
  Layout Builder preview notes for missing headings and abbreviated values.
