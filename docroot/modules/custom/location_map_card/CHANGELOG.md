# Changelog


## 1.2.9 – Dec. 17, 2026

- Drupal Canvas can offer this block (its settings are fully described). No change to pages.

## 1.2.8 – Dec. 9, 2026

- Buttons (Mike, Dec. 9, style guide): with Meck Buttons on, the buttons (Get directions,
  Details, Load interactive map) already had `.meck-button` classes, but the card's own link rule
  (`.lmc a:not(.usa-button)`) colored and underlined them like links, and the Meck Buttons
  styles were not loaded. The link rule now skips `.meck-button`, the layout rules cover both
  button kinds, and the `meck_buttons/buttons` library is attached when the module is on.
- Google map key: the embedded map uses the same key as the Google Map block
  (`MapRenderer::apiKey()`: settings.php, then Meck Keys, then the old stored setting) instead
  of only the old stored setting, so a key kept in Meck Keys is used.

## 1.2.7 – Dec. 7, 2026

- Directions button text: up to 80 characters (was 40).

## 1.2.6 – Nov. 19, 2026

- The image picker is the DAM image picker (meck_component_base 1.5.7,
  `#dam_default`): the dialog opens on the Acquia DAM tab, DAM only on a site
  that has Acquia DAM; a saved image is kept. Requires meck_component_base
  >= 1.5.7. No saved value or config change.

## 1.2.5 – Nov. 17, 2026

DAM alt text follow-up (Mike chose A2: "fix the 9 components and the photo gallery to never use
the image name as alt text"; brief dam-alt-followup, Jarvis 4:11 PM ET).

- Image alt text comes from the shared `AltText::mediaAlt()` (meck_component_base 1.5.6): an
  Acquia DAM image uses its DAM description only; other images their own image alt. Never
  the media name, title or file name. `LocationMapCardMedia` no longer falls back to the image alt
  copied from the title, the thumbnail alt, or the media name.
- No description: the alt is empty, so the existing "write alt text or choose Decorative"
  validation applies. Saved blocks and typed alt text are unchanged; no new update hooks.
- The map image no longer falls back to "Map of NAME" when the image has no alt text: the
  alt stays empty and the block form's rule applies. Typed (custom) alt text, including the
  "Map of NAME" text 1.1.5 wrote into saved blocks, is unchanged.
- Requires meck_component_base 1.5.6 (`>=1.5.6`).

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
  coding." Body text in the card intro, address, contact list and map placeholder title now uses
  `font-size: var(--meck-type-body-size, 1.125rem)` and
  `line-height: var(--meck-type-body-line-height, 1.5rem)`.
- The tokens are the meck_typography body aliases of the Paragraph style
  (`--meck-type-body-size` = `--meck-type-paragraph-size`, 1.0.9 default
  1.125rem / unitless 1.333 = 18px / 24px). Changing the Paragraph style in
  MeckNC Typography now changes this text too. Without meck_typography the
  Figma values 18px / 24px apply. Before: a hard-coded 1.0625rem (17px)
  or the paragraph size with the card's 1.35 / 1.5 line height.
- Files: `components/location-map-card/location-map-card.css`. Type only: colors, headings and spacing are unchanged.
- Test: `BodyTypographyTokenTest` (Unit); the Kernel test expects 1.2.3.
- CSS only. No PHP, template, update hook or config change. Install:
  replace the module folder, then `drush cr`.

## 1.2.2 – Nov. 15, 2026

Hardcoded gray text now uses --meck-block-muted.

- Tints follow-up 2 (Checker, 2:35 PM ET): info headings that were a literal #3d3d3d now use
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

- Background picker offers every visible palette group (County 2020, County
  2027, Park and Rec) with the 4.5:1 text check; a palette pick is printed
  only as an inline --meck-block-bg on the root (class meck-block-bg). Saved
  theme names render exactly as before.
- Heading highlight refs from any visible group print one inline
  --meck-block-highlight on the root (shared .meckco-highlight--block rule
  in meck_component_base).
- The root .lmc resets the block roles; the default purple follows a
  .meck-colors--{group} section.
- Removed the unused .lmc--accent-primary-color-* rules and the unused
  --lmc-accent variable (no accent setting reads them).
- Text sizes equal to MeckNC Typography values use --meck-type-* tokens with
  fallbacks.
- Requires `meck_component_base (>=1.5.0)`. Install: replace the module
  folder, then `drush updb -y` and `drush cr`. No update hook, no config
  change; saved blocks render as before.

## 1.1.8 – Nov. 14, 2026

- **Button color** and **Background** use the MeckNC Colors swatch picker.
  Saved values stay theme class names, so the markup is unchanged.
- County 2020 colors in the CSS are written as `var(--meck-county-2020-*,
  #hex)`, so a color changed on the MeckNC Colors page reaches this
  component; the fallback hex keeps today's look when the token CSS is
  missing.
- Update `location_map_card_update_10002` turns on MeckNC Colors. Requires
  `meck_component_base (>=1.4.2)` and `meck_colors (>=1.0.2)`.

## 1.1.7 – Nov. 14, 2026

- Map image alt text is read through `meck_component_base` `AltText::mediaAlt()`
  (DAM Alt Text, then DAM Description, then the previous image-field
  fallbacks). The default choice for new blocks was already "Use the
  image's own alt text". Saved choices are unchanged; no update hook.
- Depends on `meck_component_base:meck_component_base (>=1.4.1)`.


## 1.1.6 – Nov. 13, 2026

- **Watch how to update this component** now shows: the how-to video is
  added, so the button already wired at the top of the Layout Builder
  configure form (above Title) opens it in the shared accessible player.
- Ships the how-to video in this module: `howto/location_map_card.mp4` (2:24),
  `howto/location_map_card.vtt` captions and `howto/location_map_card.txt` transcript.
- No stored data or config changes; no update hook. Still depends on
  `meck_component_base` (heading library rules unchanged).

## 1.1.5 – Nov. 12, 2026

- Shared "Alternative text" radios under the map image (`meck_component_base` AltText): Use the image's own alt text (shows it) / Decorative / Write alt text for this block only, with "Alt text for this block" shown and required only for the last choice. Replaces the select between the media alt and "Map of NAME": blocks that used "Map of NAME" now have that text written in (update hook `location_map_card_post_update_alt_text`). New key map_alt_text.
- The map image picker is the shared `meck_media_picker` from meck_component_base (same look: Choose image, thumbnail, "Selected image: NAME", Replace, Remove). This module's own picker element, opener service, picker library and CSS are removed.
- The groups are vertical tabs, like office_hours_card, so the form is short; the tab with an error opens on its own.
- Depends on `meck_component_base:meck_component_base (>=1.4.0)`.

## 1.1.4 – Nov. 12, 2026

- Headings use the shared heading API in `meck_component_base` 1.2.0 (`Heading::specFields()`, `Heading::resolve()` and the shared `HeadingSettingsTrait`). This module's own copy of `HeadingSettingsTrait` is removed.
- The "Title and intro" heading fields now have the shared labels and help: Title (optional), Heading level H1–H6, Display heading style (now also "Hidden (screen readers only)"), Highlight, Text align center and No heading.
- "No heading" now always means no heading. Before, a filled-in title still printed with it checked.
- Update hook `location_map_card_post_update_shared_heading_api` moves saved settings onto the shared keys, so existing pages keep the same heading text and level. A saved title with "No heading" checked keeps printing because "No heading" is turned off. Covers the block layout, Layout Builder defaults and overrides.
- Depends on `meck_component_base:meck_component_base (>=1.3.0)`.
- Repeating items are collapsible, with a summary line such as "Hours 1". A new, empty or invalid item opens on its own; the item the last Add, Move or Remove points to stays open.
- Items have "Move up", "Move down" and "Remove" buttons that name the item for screen readers (for example "Move up: hours 2, …"), and "Add another hours".
- Block Title is relabelled "Admin label (editors only)"; the core "Display title" checkbox is hidden. The editor note for an empty Title now says the Admin label is used. A "Watch how to update this component" link shows once the how-to video is added.
- Link fields use the shared link field (`meck_component_base` `LinkField`): start typing a page title and pick it, or paste a full web address. A picked page is saved as /node/ID, so no update is needed.
- Error messages name the field and say how to fix it, for example "Link: pick a page, or enter a full web address starting with https://." "About text formats" opens in a new tab. A failed Update no longer leaves an old status message on the form.
- Wording: "Leave empty" for "Leave blank", "button link text", plain color lists (no CSS class names or contrast-ratio jargon).
- Only "Title and intro" and "Address and directions" open by default; Hours and contact, Map, Parking and Colors start closed.
- The module's `ButtonStyles`, `FormattedText` now extend the shared copies in `meck_component_base` 1.3.0, so wording fixes land once. Class names are unchanged. Plain Poppy red is no longer offered as a button color (it fails contrast); saved Poppy red buttons show as Poppy red adjusted.

## 1.1.3 – Nov. 9, 2026

- Headings use the shared `meck_component_base/heading` library instead of this module's copy. Saved heading text, level, style, highlight and alignment are unchanged. Update hook `location_map_card_update_10001` installs `meck_component_base` on existing sites.

## 1.1.2 – Nov. 1, 2026

### Changed

- The **Get directions** button now has 12px corners, matching the card, instead of the meck theme's 8px. The new rule, `.lmc .lmc__buttons a.usa-button { border-radius: 12px; }` in `components/location-map-card/location-map-card.css`, applies only to the card's own Get directions button and is more specific than the theme's `.usa-button`, so it wins whether or not the theme CSS loads (the `button_fallback` library is unchanged).
- The map's **Load interactive map** button keeps the theme's 8px corners.

### Notes

- CSS-only change: no PHP, Twig, JavaScript, config or schema change and no update hook. Run `drush updb -y && drush cr` (updb reports no pending updates).
- README and WCAG report updated for the new corners.

## 1.1.1 – Nov. 1, 2026

### Fixed

- The **Hours** help text in the form described typed text ("Monday to Friday: 8 a.m. to 5 p.m."), but hours are entered as rows of select lists and the card shows them as a two-column list. It now says: add one row per day or range of days; pick the First day, an optional Last day, and the Opens and Closes times, or check "Closed all day"; the card lists the days and times side by side in AP Style, for example "Monday to Friday" with "8 a.m. to 5 p.m.", "Saturday" with "9 a.m. to noon" and "Sunday" with "Closed".
- The `LocationMapCardHours` class comment describes the same input and display.

### Notes

- Text-only change: no config, schema, markup, CSS or JavaScript change and no update hook. Run `drush cr` (or `drush updb -y && drush cr`) so the new help text shows.

## 1.1.0 – Nov. 1, 2026

### Added

- **Map type** (None / Map image / Embedded Google map).
  - New blocks default to an Embedded Google map that loads with the page, showing the street address and city at Automatic zoom.
  - Show on the map: the street address or the Directions address.
  - Zoom: Automatic (Google decides), City (12), Neighborhood (14), Streets (16), Block (17) or Building (18).
  - Optional **Click to load**, off by default.
- **Google embed.**
  - The map uses the Responsive Google Map API key when that module is enabled and has a key. Otherwise it uses Google's keyless embed.
  - No dependency is added. The key is never logged or shown.
  - The iframe title is "Google map of NAME".
- **Skip map** link: visible on focus, it moves focus to the map description, which remains required.
- **Hours** section with an AP Style hours repeater (1 to 7 rows: first day, last day, opens, closes, closed all day; new blocks start with one row, 8 a.m. to 5 p.m.), Hours notes and a More hours information link. Hours show as a two-column list (days, then time), for example "Monday to Friday" and "8 a.m. to 5 p.m.".
- **Contact** section: Phone and Email (moved here from under the address) and a new More contact info link (text and link, both needed).
- Library `location_map_card/map` (`js/map.js`), attached only to cards with an embedded Google map.
- Post update `location_map_card_post_update_hours_more_link` for block layout blocks, Layout Builder defaults and Layout Builder overrides.

### Changed

- The second button (`hours_text` / `hours_url`, the outline `usa-button--outline` button, default text "Hours and contact") is replaced by the inline Hours and Contact sections. Its link moves to **More hours information link**, both by the post update and by a lazy upgrade at render time; its button text is dropped. The card now has one button, Get directions (`usa-button--secondary`).
- Existing blocks get Map type **Map image** if they have a map image, otherwise **None**. The update never switches an existing block to an Embedded Google map.
- Removed the external-link icon from the Get directions button (the site's extlink module adds its own where set). Card corners are 12px (were 8px).
- The form gains a **Hours and contact** group. The Map group fields show and hide by Map type.
- The Map description caption uses normal (not italic) text.

### Docs

- README, this changelog and the WCAG report re-checked against the 1.1.0 code (exact field labels, install path `docroot/modules/custom`, hours display, buttons, screenshot list).

### Deprecated

- Config keys `hours_text` and `hours_url` are marked `deprecated` in the schema and removed from blocks by the post update.


## 1.0.1 – Oct. 24, 2026

- New optional Phone and Email fields (Address and buttons group). They show under the address as a tel: link and a mailto: link, with icons and screen reader labels ("Phone:", "Email:").
- Phone accepts full numbers or the N11 short numbers 211, 311, 411, 511, 711 and 911 (shown as, for example, "711 (TTY relay)"). Email is validated.
- New config schema keys `phone` and `email` with empty defaults: blocks saved with 1.0.0 keep working unchanged; no update hook.
- New helper class `PhoneNumber` (inside this module, no new dependency).

## 1.0.0 – Oct. 24, 2026

- First release: Location and Map Card Layout Builder block (“Location and map card”) in “Mecklenburg Components”.
- Heading with level H1–H6, display style, highlight color and center align.
- Plain-text fields, server-side validation and editor-only notes.
- Tested on Drupal 10 and 11 with the meck theme CSS; axe (WCAG 2.0/2.1 A and AA): 0 violations.
