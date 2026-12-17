# Changelog

## 1.2.5 – Dec. 17, 2026

- Drupal Canvas can offer this block (its settings are fully described). No change to pages.

## 1.2.4 – Dec. 10, 2026

- Buttons look like Meck buttons again (Mike, Dec. 10): the component's link rule
  (`a:not(.usa-button)`) also styled its Meck buttons (`.meck-button`), so they showed as an
  underlined link color on a button background. The rule now skips `.meck-button`.

## 1.2.3 – Nov. 15, 2026

Muted gray (Mike approved; brief drewb-muted-gray-29-modules, Jarvis 9:17 PM ET).

- Muted text uses MeckNC Colors County 2020 Dark Grey #5d594d instead of the off-palette
  #565c65 (root `--meck-block-muted` reset and `var(--meck-block-muted, …)` fallbacks).
  7.0:1 on white (was 6.7:1); #5d594d is darker, so every light background gains contrast.
  Muted text on the 7 mid-tone tints keeps #3d4551 from meck_component_base.
- No update hook, no config change. Install: replace the module folder, then `drush cr`.

## 1.2.2 – Nov. 15, 2026

Body text size and line height come from the MeckNC Typography tokens.

- Mike (Nov. 15, 8:08 PM ET): "They should pull from tokens, not hard
  coding." Body text in the intro, the total label and the chart row names (narrow cards keep their 1rem bold row names) now uses
  `font-size: var(--meck-type-body-size, 1.125rem)` and
  `line-height: var(--meck-type-body-line-height, 1.5rem)`.
- The tokens are the meck_typography body aliases of the Paragraph style
  (`--meck-type-body-size` = `--meck-type-paragraph-size`, 1.0.9 default
  1.125rem / unitless 1.333 = 18px / 24px). Changing the Paragraph style in
  MeckNC Typography now changes this text too. Without meck_typography the
  Figma values 18px / 24px apply. Before: a hard-coded 1.0625rem (17px)
  or the paragraph size with the card's 1.35 / 1.5 line height.
- Files: `components/budget-at-a-glance/budget-at-a-glance.css`. Type only: colors, headings and spacing are unchanged.
- Test: `BodyTypographyTokenTest` (Unit); the Kernel test expects 1.2.2.
- CSS only. No PHP, template, update hook or config change. Install:
  replace the module folder, then `drush cr`.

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

- Picker everywhere (Mike, 12:16 PM ET): the per-category "Bar color" uses
  the MeckNC Colors picker (button + dialog) with the eight chart colors as
  swatches (hatched ones shown hatched); saved values stay p1-p8 or
  Automatic. Without meck_colors it stays the select.
- Background picker offers every visible palette group (County 2020, County
  2027, Park and Rec) with the 4.5:1 text check; a palette pick is printed
  only as an inline --meck-block-bg on the root (class meck-block-bg). Saved
  theme names render exactly as before.
- The card top bar picker offers every visible palette group (3:1 checks
  unchanged); a palette pick prints its inline bar variable from the palette
  token with its hex fallback.
- Heading highlight refs from any visible group print one inline
  --meck-block-highlight on the root (shared .meckco-highlight--block rule
  in meck_component_base).
- The root .bag resets the block roles; the default purple/teal follow a
  .meck-colors--{group} section.
- Removed the unused .bag--accent-primary-color-* rules and the unused
  --bag-accent variable (no accent setting reads them).
- Text sizes equal to MeckNC Typography values use --meck-type-* tokens with
  the old literal as fallback.
- The root also resets `--bag-bar: initial`, so a nested copy never inherits
  a parent's card bar color.
- Requires `meck_component_base (>=1.5.0)`. Install: replace the module
  folder, then `drush updb -y` and `drush cr`. No update hook, no config
  change; saved blocks render as before.

## 1.1.8 – Nov. 14, 2026

- **The section's accessible name starts with the component name**
  (Addendum 19): "Budget at a Glance: <title>", or "Budget at a Glance:
  <chart heading>" with No heading. The section's `aria-labelledby` points
  at a hidden span with the component name and then the heading, so two
  sections (or another component) with the same heading no longer share a
  landmark name (axe landmark-unique). Nothing visible changes; no update
  hook, no config change.

## 1.1.7 – Nov. 14, 2026

- **Card top bar color** (MeckNC Colors picker, Addendum 17): one new setting
  for the colored bar on the total card (its 6px top bar). Only the bar; the
  card background and text are unchanged. It opens on the color the bar has
  always had (teal); that color prints nothing new, so saved blocks render the
  same HTML and keep their element ids. Another color prints the bar variable
  with a same-hex fallback, e.g. `var(--meck-county-2020-logo-blue, #001e62)`.
- Colors under 3:1 against the white card or the section background around
  it are refused with a message that names the background and the ratio
  (WCAG 2.2 1.4.11 non-text contrast). The default is never refused, so a
  saved block can always be saved again unchanged.
- No update hook: blocks without the setting use the default.

## 1.1.6 – Nov. 14, 2026

- **Button color** and **Background** use the MeckNC Colors swatch picker.
  Saved values stay theme class names, so the markup is unchanged.
- County 2020 colors in the CSS are written as `var(--meck-county-2020-*,
  #hex)`, so a color changed on the MeckNC Colors page reaches this
  component; the fallback hex keeps today's look when the token CSS is
  missing.
- Update `budget_at_a_glance_update_10002` turns on MeckNC Colors. Requires
  `meck_component_base (>=1.4.2)` and `meck_colors (>=1.0.2)`.

## 1.1.5 – Nov. 13, 2026

- **Watch how to update this component** now shows: the how-to video is
  added, so the button already wired at the top of the Layout Builder
  configure form (above Title) opens it in the shared accessible player.
- Ships the how-to video in this module: `howto/budget_at_a_glance.mp4` (2:00),
  `howto/budget_at_a_glance.vtt` captions and `howto/budget_at_a_glance.txt` transcript.
- No stored data or config changes; no update hook. Still depends on
  `meck_component_base` (heading library rules unchanged).

## 1.1.4 – Nov. 12, 2026

- Headings use the shared heading API in `meck_component_base` 1.2.0 (`Heading::specFields()`, `Heading::resolve()` and the shared `HeadingSettingsTrait`). This module's own copy of `HeadingSettingsTrait` is removed.
- The "Title and intro" heading fields now have the shared labels and help: Title (optional), Heading level H1–H6, Display heading style (now also "Hidden (screen readers only)"), Highlight, Text align center and No heading.
- "No heading" now always means no heading. Before, a filled-in title still printed with it checked.
- Update hook `budget_at_a_glance_post_update_shared_heading_api` moves saved settings onto the shared keys, so existing pages keep the same heading text and level. A saved title with "No heading" checked keeps printing because "No heading" is turned off. Covers the block layout, Layout Builder defaults and overrides.
- Depends on `meck_component_base:meck_component_base (>=1.3.0)`.
- Repeating items are collapsible, with a summary line such as "Category 2: Public safety – $412,000,000". A new, empty or invalid item opens on its own; the item the last Add, Move or Remove points to stays open.
- Items have "Move up", "Move down" and "Remove" buttons that name the item for screen readers (for example "Move up: category 2, …"), and "Add another category".
- Block Title is relabelled "Admin label (editors only)"; the core "Display title" checkbox is hidden. The editor note for an empty Title now says the Admin label is used. A "Watch how to update this component" link shows once the how-to video is added.
- Link fields use the shared link field (`meck_component_base` `LinkField`): start typing a page title and pick it, or paste a full web address. A picked page is saved as /node/ID, so no update is needed.
- Error messages name the field and say how to fix it, for example "Link: pick a page, or enter a full web address starting with https://." "About text formats" opens in a new tab. A failed Update no longer leaves an old status message on the form.
- Wording: "Leave empty" for "Leave blank", "button link text", plain color lists (no CSS class names or contrast-ratio jargon).
- "Data file link" shows only for "Link to a file I give below", and "Data download text" only when there is a download (`#states`; without JavaScript every field shows).
- The module's `ButtonStyles`, `FormattedText` now extend the shared copies in `meck_component_base` 1.3.0, so wording fixes land once. Class names are unchanged. Plain Poppy red is no longer offered as a button color (it fails contrast); saved Poppy red buttons show as Poppy red adjusted.

## 1.1.3 – Nov. 11, 2026

- The Bar color help now actually appears above the category list. In 1.1.2 it was set as the fieldset description, which this admin theme renders below the list.


## 1.1.2 – Nov. 11, 2026

Admin usability fixes (Layout Builder block forms).

- Block form: the core block Title field is now labelled **Admin label (editors only)**, with a note on when visitors can see it. Heading help text says "Admin label" instead of "block Title".
- Heading wording matches every Meck component (**No heading**).
- The Bar color help is shown once, above the categories, instead of under every category.
- Saved block settings keep the same keys and values; no stored data changes.

## 1.1.1 – Nov. 9, 2026

- Headings use the shared `meck_component_base/heading` library instead of this module's copy. Saved heading text, level, style, highlight and alignment are unchanged. Update hook `budget_at_a_glance_update_10001` installs `meck_component_base` on existing sites.

## 1.1.0 – Nov. 1, 2026

- New look to match the complete budget book components; settings, stored data and heading options are unchanged (no update hooks).
- Total is a stat card with a 6px teal top bar; the amount uses Lato 700 (no more Merriweather fallback) at 2.75rem, 2.25rem in narrow containers.
- Chart sits in a chart card with a Lato chart heading; bars use the brand chart colors in budget book order instead of patterns, square-ended with no outline, and the value shows beside each bar as “$800M (40.0%)”.
- The three light fills (light gray, green, light green) carry a dark `#211746` hatch; table swatches match the bars.
- “Bar pattern” is now “Bar color”, with color names for the same `p1`–`p8` keys. A block that picked a pattern shows that slot's new color.
- The table toggle is styled as an outline button (2px purple, 12px corners, 44px tall) with a CSS chevron.
- Table restyled: bordered with 12px corners, Merriweather caption, tinted header with a purple rule, zebra rows, bold total.
- Phones (container 36rem and below): stacked table rows with `data-label` labels; explicit ARIA table roles keep the semantics.
- Font Awesome `fa-sack-dollar` badge and `fa-table` toggle icon print only when the meck theme's `icon-fa` library exists (the module attaches `meck/icon-fa` then); no icon otherwise.
- Theme `usa-button` classes, the button fallback library and the heading settings are unchanged.

## 1.0.0 – 2026-10-23

- First release: Budget at a Glance Layout Builder block in “Mecklenburg Components”.
- Heading with level H1–H6, display style, highlight color and center align.
- Plain-text fields, server-side validation and editor-only notes.
- Tested on Drupal 10 and 11 with the meck theme CSS; axe 0 violations.
