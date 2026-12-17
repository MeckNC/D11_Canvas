# Changelog

## 1.2.6 – Dec. 17, 2026

- Drupal Canvas can offer this block (its settings are fully described). No change to pages.

## 1.2.5 – Dec. 10, 2026

- Buttons look like Meck buttons again (Mike, Dec. 10): the component's link rule
  (`a:not(.usa-button)`) also styled its Meck buttons (`.meck-button`), so they showed as an
  underlined link color on a button background. The rule now skips `.meck-button`.

## 1.2.4 – Nov. 15, 2026

Muted gray (Mike approved; brief drewb-muted-gray-29-modules, Jarvis 9:17 PM ET).

- Muted text uses MeckNC Colors County 2020 Dark Grey #5d594d instead of the off-palette
  #565c65 (root `--meck-block-muted` reset and `var(--meck-block-muted, …)` fallbacks).
  7.0:1 on white (was 6.7:1); #5d594d is darker, so every light background gains contrast.
  Muted text on the 7 mid-tone tints keeps #3d4551 from meck_component_base.
- No update hook, no config change. Install: replace the module folder, then `drush cr`.

## 1.2.3 – Nov. 15, 2026

Body text size and line height come from the MeckNC Typography tokens.

- Mike (Nov. 15, 8:08 PM ET): "They should pull from tokens, not hard
  coding." Body text in the intro paragraph (it read --meck-type-paragraph-size with a 17px fallback and no line height) now uses
  `font-size: var(--meck-type-body-size, 1.125rem)` and
  `line-height: var(--meck-type-body-line-height, 1.5rem)`.
- The tokens are the meck_typography body aliases of the Paragraph style
  (`--meck-type-body-size` = `--meck-type-paragraph-size`, 1.0.9 default
  1.125rem / unitless 1.333 = 18px / 24px). Changing the Paragraph style in
  MeckNC Typography now changes this text too. Without meck_typography the
  Figma values 18px / 24px apply. Before: a hard-coded 1.0625rem (17px)
  or the paragraph size with the card's 1.35 / 1.5 line height.
- Files: `components/step-guide/step-guide.css`. Type only: colors, headings and spacing are unchanged.
- Test: `IntroTypographyTokenTest` (Unit); the Kernel test expects 1.2.3.
- CSS only. No PHP, template, update hook or config change. Install:
  replace the module folder, then `drush cr`.

## 1.2.2 – Nov. 15, 2026

Intro paragraph follows the MeckNC Typography paragraph size.

- Checker flag (node 533, Nov. 15): the intro paragraph (`.sbs__intro`)
  computed 17px / 22.66px instead of the meck_typography 1.0.8 paragraph
  token 18px / 24px. Its `font-size: 1.0625rem` (class, 0-1-0) beat the
  theme's `p` rule (0-0-1), while the line height still came from the
  unitless 1.333 paragraph token (17 x 1.333 = 22.66px).
- `components/step-guide/step-guide.css`: `.sbs__intro` now uses
  `font-size: var(--meck-type-paragraph-size, 1.0625rem)`, so it is 18px /
  24px with the 1.0.8 tokens and still 17px without meck_typography.
- Test: `IntroTypographyTokenTest` (Unit); the Kernel test expects 1.2.2.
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

- Step number color: a palette ref from any visible group is drawn with its
  own hex (white or dark text chosen for contrast) instead of failing.
- Background picker offers every visible palette group; a palette pick
  renders as sbs--bg-palette with an inline --meck-block-bg (merged into the
  existing root style attribute).
- Heading highlight refs from any visible group print one inline
  --meck-block-highlight on the root (shared .meckco-highlight--block rule
  in meck_component_base).
- The root .sbs resets the block roles; the default purple/teal follow a
  .meck-colors--{group} section.
- Requires `meck_component_base (>=1.5.0)`. Install: replace the module
  folder, then `drush updb -y` and `drush cr`. No update hook, no config
  change; saved blocks render as before.

## 1.1.4 – Nov. 14, 2026

- **Button color**, **Background** and **Step number color** (10 colors) use
  the MeckNC Colors swatch picker. Saved values stay theme class names, so
  the markup is unchanged.
- County 2020 colors in the CSS are written as `var(--meck-county-2020-*,
  #hex)`, so a color changed on the MeckNC Colors page reaches this
  component; the fallback hex keeps today's look when the token CSS is
  missing.
- Update `step_by_step_guide_update_10002` turns on MeckNC Colors. Requires
  `meck_component_base (>=1.4.2)` and `meck_colors (>=1.0.2)`.

## 1.1.3 – Nov. 13, 2026

- **Watch how to update this component** now shows: the how-to video is
  added, so the button already wired at the top of the Layout Builder
  configure form (above Title) opens it in the shared accessible player.
- Ships the how-to video in this module: `howto/step_by_step_guide.mp4` (1:50),
  `howto/step_by_step_guide.vtt` captions and `howto/step_by_step_guide.txt` transcript.
- No stored data or config changes; no update hook. Still depends on
  `meck_component_base` (heading library rules unchanged).

## 1.1.2 – Nov. 13, 2026

- Button color is set once for the block, in Display, instead of on every step. Each step still has its own Button style (Primary filled or Secondary outline).
- Update hook `step_by_step_guide_post_update_button_color` copies the color most of the steps already used, so pages look the same when every step matched. If steps used more than one color, they all take the most common one (ties go to the earlier step). Covers the block layout, Layout Builder defaults and overrides.
- The online location "Web address" field is now the standard link field ("Online link"): start typing a page title and pick it, or paste a full web address. Saved https:// values stay as they are, so no update is needed for this field. Pages and `/path` links work too.
- Old "Old location text" and "Remove the old location text" still show only when a step has leftover 1.0.x location text. The checkbox now says the text will be removed when you save.

## 1.1.1 – Nov. 12, 2026

- Headings use the shared heading API in `meck_component_base` 1.2.0 (`Heading::specFields()`, `Heading::resolve()` and the shared `HeadingSettingsTrait`). This module's own copy of `HeadingSettingsTrait` is removed, and so are its `heading` library and `css/heading.css`.
- The "Title and intro" heading fields now have the shared labels and help: Title (optional), Heading level H1–H6, Display heading style (now also "Hidden (screen readers only)"), Highlight, Text align center and No heading.
- "No heading" now always means no heading. Before, a filled-in title still printed with it checked.
- Update hook `step_by_step_guide_update_10001`, `step_by_step_guide_post_update_shared_heading_api` moves saved settings onto the shared keys, so existing pages keep the same heading text and level. A saved title with "No heading" checked keeps printing because "No heading" is turned off. Covers the block layout, Layout Builder defaults and overrides.
- Depends on `meck_component_base:meck_component_base (>=1.3.0)`.
- Repeating items are collapsible, with a summary line such as "Step 1: Gather your documents". A new, empty or invalid item opens on its own; the item the last Add, Move or Remove points to stays open.
- Items have "Move up", "Move down" and "Remove" buttons that name the item for screen readers (for example "Move up: step 2, …"), and "Add another step".
- Block Title is relabelled "Admin label (editors only)"; the core "Display title" checkbox is hidden. The editor note for an empty Title now says the Admin label is used. A "Watch how to update this component" link shows once the how-to video is added.
- Link fields use the shared link field (`meck_component_base` `LinkField`): start typing a page title and pick it, or paste a full web address. A picked page is saved as /node/ID, so no update is needed.
- Error messages name the field and say how to fix it, for example "Link: pick a page, or enter a full web address starting with https://." "About text formats" opens in a new tab. A failed Update no longer leaves an old status message on the form.
- Wording: "Leave empty" for "Leave blank", "button link text", plain color lists (no CSS class names or contrast-ratio jargon).
- The module's `ButtonStyles`, `FormattedText` now extend the shared copies in `meck_component_base` 1.3.0, so wording fixes land once. Class names are unchanged. Plain Poppy red is no longer offered as a button color (it fails contrast); saved Poppy red buttons show as Poppy red adjusted.

## 1.0.1 (25 Oct 2026)

- The guide now always has the same padding (2rem 1.5rem 2.5rem), 72rem max
  width and centering as the other Mecklenburg Components, with or without a
  background color, so it no longer runs wider than its neighbors.
- CSS only. Run `drush cr` after updating.

## 1.0.0 (23 Oct 2026)

- First release: "Step-by-step guide" Layout Builder block (category
  Mecklenburg Components), SDC component `step_by_step_guide:step-guide`.
- "At a glance" summary (total time, cost, who it's for) and 1 to 15 steps,
  each with a title, text, "What you'll need" checklist, time, place, fee and
  a button.
- Vertical stepper or expandable steps (`aria-expanded`, "Expand all
  steps", open by `#step` link, all open without JavaScript).
- Optional "Mark step done" checkboxes with a live progress count, and an
  optional localStorage memory on the visitor's device.
- Selectable step number color; buttons as Primary (`usa-button--secondary`)
  or Secondary (`usa-button--outline`) in any county color except plain poppy
  red; `button_fallback` library for themes other than meck.
- Shared title settings (Title, Heading level H1 to H6 default H2, Display
  style, Highlight, Center), with the block Title as the fallback heading.
- Tested on Drupal 10.6.20 and 11.4.11 (with and without the meck theme CSS)
  with axe-core: 0 violations. phpstan level 5: no errors.
