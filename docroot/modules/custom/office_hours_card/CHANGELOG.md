# Changelog


## 1.4.10 – Dec. 17, 2026

- Drupal Canvas can offer this block (its settings are fully described). No change to pages.

## 1.4.9 – Dec. 9, 2026

- Buttons (Mike, Dec. 9, style guide): with Meck Buttons on, the buttons (Get directions,
  Details, Load interactive map) already had `.meck-button` classes, but the card's own link rule
  (`.ohc a:not(.usa-button)`) colored and underlined them like links, and the Meck Buttons
  styles were not loaded. The link rule now skips `.meck-button`, the layout rules cover both
  button kinds, and the `meck_buttons/buttons` library is attached when the module is on.
- Google map key: the embedded map uses the same key as the Google Map block
  (`MapRenderer::apiKey()`: settings.php, then Meck Keys, then the old stored setting) instead
  of only the old stored setting, so a key kept in Meck Keys is used.

## 1.4.8 – Dec. 7, 2026

- Details and Directions button text: up to 80 characters (was 40).

## 1.4.7 – Nov. 23, 2026

- The single-card hours table has a wider day-label column so weekday range
  labels stay on one line at desktop widths.
- A combined Saturday and Sunday range appears as two rows at display time
  only. Stored hours and fields are unchanged. TODAY marks the individual
  Saturday or Sunday row.

## 1.4.6 – Nov. 19, 2026

- The image picker is the DAM image picker (meck_component_base 1.5.7,
  `#dam_default`): the dialog opens on the Acquia DAM tab, DAM only on a site
  that has Acquia DAM; a saved image is kept. Requires meck_component_base
  >= 1.5.7. No saved value or config change.
- Bug F1 (Checker, Nov. 17): submitting the full block form said "Location 1:
  choose a Map image". `OfficeHoursCardData::mediaUuid()` now reads the
  shared picker's "media:ID" value, as the other components do.

## 1.4.5 – Nov. 17, 2026

DAM alt text follow-up (Mike chose A2: "fix the 9 components and the photo gallery to never use
the image name as alt text"; brief dam-alt-followup, Jarvis 4:11 PM ET).

- Image alt text comes from the shared `AltText::mediaAlt()` (meck_component_base 1.5.6): an
  Acquia DAM image uses its DAM description only; other images their own image alt. Never
  the media name, title or file name. `OfficeHoursCardMedia` no longer falls back to the image alt
  copied from the title, the thumbnail alt, or the media name.
- No description: the alt is empty, so the existing "write alt text or choose Decorative"
  validation applies. Saved blocks and typed alt text are unchanged; no new update hooks.
- Requires meck_component_base 1.5.6 (`>=1.5.6`).

## 1.4.4 – Nov. 15, 2026

Muted gray (Mike approved; brief drewb-muted-gray-29-modules, Jarvis 9:17 PM ET).

- Muted text uses MeckNC Colors County 2020 Dark Grey #5d594d instead of the off-palette
  #565c65 (root `--meck-block-muted` reset and `var(--meck-block-muted, …)` fallbacks).
  7.0:1 on white (was 6.7:1); #5d594d is darker, so every light background gains contrast.
  Muted text on the 7 mid-tone tints keeps #3d4551 from meck_component_base.
- Unchanged on purpose: the 2px select border stays #565c65 (not muted text).
- No update hook, no config change. Install: replace the module folder, then `drush cr`.

## 1.4.3 – Nov. 15, 2026

Body text size and line height come from the MeckNC Typography tokens.

- Mike (Nov. 15, 8:08 PM ET): "They should pull from tokens, not hard
  coding." Body text in the intro, location address and contact list now uses
  `font-size: var(--meck-type-body-size, 1.125rem)` and
  `line-height: var(--meck-type-body-line-height, 1.5rem)`.
- The tokens are the meck_typography body aliases of the Paragraph style
  (`--meck-type-body-size` = `--meck-type-paragraph-size`, 1.0.9 default
  1.125rem / unitless 1.333 = 18px / 24px). Changing the Paragraph style in
  MeckNC Typography now changes this text too. Without meck_typography the
  Figma values 18px / 24px apply. Before: a hard-coded 1.0625rem (17px)
  or the paragraph size with the card's 1.35 / 1.5 line height.
- Files: `components/office-hours-card/office-hours-card.css`. Type only: colors, headings and spacing are unchanged.
- Test: `BodyTypographyTokenTest` (Unit); the Kernel test expects 1.4.3.
- CSS only. No PHP, template, update hook or config change. Install:
  replace the module folder, then `drush cr`.

## 1.4.2 – Nov. 15, 2026

Hardcoded gray text now uses --meck-block-muted.

- Tints follow-up 2 (Checker, 2:35 PM ET): info headings that were a literal #3d3d3d now use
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
- The card top bar picker offers every visible palette group (3:1 checks
  unchanged); a palette pick prints its inline bar variable from the palette
  token with its hex fallback.
- Heading highlight refs from any visible group print one inline
  --meck-block-highlight on the root (shared .meckco-highlight--block rule
  in meck_component_base).
- The root .ohc resets the block roles; the default purple/teal follow a
  .meck-colors--{group} section.
- Removed the unused .ohc--accent-primary-color-* rules and the unused
  --ohc-accent variable (no accent setting reads them).
- Text sizes equal to MeckNC Typography values use --meck-type-* tokens with
  fallbacks.
- The root also resets `--ohc-bar: initial`, so a nested copy never inherits
  a parent's card bar color.
- Requires `meck_component_base (>=1.5.0)`. Install: replace the module
  folder, then `drush updb -y` and `drush cr`. No update hook, no config
  change; saved blocks render as before.

## 1.3.6 – Nov. 14, 2026

- **Card top bar color** (MeckNC Colors picker, Addendum 17): one new
  setting for the colored bar on the Compact sidebar card (its 6px top bar). Only the bar; the card background
  and text are unchanged. It opens on the color the bar has always had
  (teal); that color prints nothing new, so saved blocks render the same
  HTML and keep their element ids. Another color prints the bar variable
  with a same-hex fallback, e.g. `var(--meck-county-2020-logo-blue,
  #001e62)`.
- Colors under 3:1 against the white card or the section background around
  it are refused with a message that names the background and the ratio
  (WCAG 2.2 1.4.11 non-text contrast). The default is never refused, so a
  saved block can always be saved again unchanged.
- No update hook: blocks without the setting use the default.

## 1.3.5 – Nov. 14, 2026

- **Status badge text readable on a colored section.** The meck theme colors
  every `span` inside a white, faded purple or overlay gray section #333333,
  so the "Closed" badge text was #333333 on red #d93838 (2.75:1). Badge text
  now takes the badge's own color: white on red (4.59:1), white on purple
  for holidays, purple on the Open/Soon badges. Fixes axe color-contrast
  (3 nodes on the sample page). CSS only.

## 1.3.4 – Nov. 14, 2026

- **Button color** and **Background** use the MeckNC Colors swatch picker.
  Saved values stay theme class names, so the markup is unchanged.
- County 2020 colors in the CSS are written as `var(--meck-county-2020-*,
  #hex)`, so a color changed on the MeckNC Colors page reaches this
  component; the fallback hex keeps today's look when the token CSS is
  missing.
- Update `office_hours_card_update_10002` turns on MeckNC Colors. Requires
  `meck_component_base (>=1.4.2)` and `meck_colors (>=1.0.2)`.

## 1.3.3 – Nov. 13, 2026

- **Watch how to update this component** now shows: the how-to video is
  added, so the button already wired at the top of the Layout Builder
  configure form (above Title) opens it in the shared accessible player.
- Ships the how-to video in this module: `howto/office_hours_card.mp4` (2:22),
  `howto/office_hours_card.vtt` captions and `howto/office_hours_card.txt` transcript.
- No stored data or config changes; no update hook. Still depends on
  `meck_component_base` (heading library rules unchanged).

## 1.3.2 – Nov. 12, 2026

- Shared "Alternative text" radios under each location's map image (`meck_component_base` AltText); errors read "Location N: Alternative text: …". New key map_alt_text; update hook `office_hours_card_post_update_alt_text`. When a map has no alt text, its title still falls back to "Map of NAME".
- The map image picker is the shared `meck_media_picker`; this module's own picker copy is removed.
- "Status badge" and "Closed days" are one tab, "Status badge and closed days": badge settings, then a "Closed days from a Holiday schedule page" sub-heading with its two fields, then "Other closed days". Saved settings are unchanged.
- Depends on `meck_component_base:meck_component_base (>=1.4.0)`.

## 1.3.1 – Nov. 12, 2026

- Headings use the shared heading API in `meck_component_base` 1.2.0 (`Heading::specFields()`, `Heading::resolve()` and the shared `HeadingSettingsTrait`). This module's own copy of `HeadingSettingsTrait` is removed.
- The "Title and intro" heading fields now have the shared labels and help: Title (optional), Heading level H1–H6, Display heading style (now also "Hidden (screen readers only)"), Highlight, Text align center and No heading.
- "No heading" now always means no heading. Before, a filled-in title still printed with it checked.
- Update hook `office_hours_card_post_update_shared_heading_api` moves saved settings onto the shared keys, so existing pages keep the same heading text and level. A saved title with "No heading" checked keeps printing because "No heading" is turned off. Covers the block layout, Layout Builder defaults and overrides.
- Depends on `meck_component_base:meck_component_base (>=1.3.0)`.
- Repeating items are collapsible, with a summary line such as "Location 1: Valerie C. Woodard Center · Charlotte". A new, empty or invalid item opens on its own; the item the last Add, Move or Remove points to stays open.
- Items have "Move up", "Move down" and "Remove" buttons that name the item for screen readers (for example "Move up: location 2, …"), and "Add another location".
- Block Title is relabelled "Admin label (editors only)"; the core "Display title" checkbox is hidden. The editor note for an empty Title now says the Admin label is used. A "Watch how to update this component" link shows once the how-to video is added.
- Link fields use the shared link field (`meck_component_base` `LinkField`): start typing a page title and pick it, or paste a full web address. A picked page is saved as /node/ID, so no update is needed.
- Error messages name the field and say how to fix it, for example "Link: pick a page, or enter a full web address starting with https://." "About text formats" opens in a new tab. A failed Update no longer leaves an old status message on the form.
- Wording: "Leave empty" for "Leave blank", "button link text", plain color lists (no CSS class names or contrast-ratio jargon).
- The module's `ApDate`, `ButtonStyles`, `FormattedText` now extend the shared copies in `meck_component_base` 1.3.0, so wording fixes land once. Class names are unchanged. Plain Poppy red is no longer offered as a button color (it fails contrast); saved Poppy red buttons show as Poppy red adjusted.

## 1.3.0 – Nov. 11, 2026

Admin usability fixes (Layout Builder block forms).

- Block form: the core block Title field is now labelled **Admin label (editors only)**, with a note on when visitors can see it. Heading help text says "Admin label" instead of "block Title".
- Heading fields use the same wording as every Meck component: **Display heading style**, **Highlight**, **Text align center**, **No heading** (the old "the page title already says it" moved into the help text), grouped in an open **Title and intro** section.
- Repeating items are collapsible sections, closed by default. The summary line shows the item's name ("Board 3" style while empty). A new or empty item, the item an Add/Move/Remove button just acted on, and an item with a validation error open automatically.
- The form is split into vertical tabs (Title and intro, Layout, Map, Locations, Closures, Status badge, Closed days, Directions button and display). Only the layout changed: every value keeps its key.
- New blocks start with one empty location instead of the "EXAMPLE Services Center" (704-555-0100) sample. Blocks already placed keep what they saved; the editor note still flags a leftover example location.
- Saved block settings keep the same keys and values; no stored data changes.

## 1.2.2 – Nov. 9, 2026

- Headings use the shared `meck_component_base/heading` library instead of this module's copy. Saved heading text, level, style, highlight and alignment are unchanged. Update hook `office_hours_card_update_10001` installs `meck_component_base` on existing sites.

## 1.2.1 (Nov. 1, 2026)

- The **Get directions** button now has 12px corners, matching the card,
  instead of the meck theme’s 8px. The new rule,
  `.ohc .ohc__dir-buttons a.usa-button { border-radius: 12px; }` in
  `components/office-hours-card/office-hours-card.css`, applies only to the
  card’s own Get directions button and is more specific than the theme’s
  `.usa-button`, so it wins whether or not the theme CSS loads (the
  `button_fallback` library is unchanged).
- Unchanged: the map’s **Load interactive map** button and the grid
  **Details** buttons keep the theme’s 8px corners, and the grid’s Get
  directions text link has no corners.
- CSS-only change: no PHP, Twig, JavaScript, config or schema change and no
  update hook. Run `drush updb -y && drush cr` (updb reports no pending
  updates).
- README and WCAG report updated for the new corners.

## 1.2.0 (Nov. 1, 2026)

- New Single card layout, like the Location and map card: two columns, with
  the map flush down the left side and its **Map description** under it, and
  the location name, address, **Get directions** button, hours and contact
  on the right. With Map type None, address, Get directions and contact are
  on the left and hours on the right.
- On phones, in narrow sections (card narrower than 46rem) and in the
  Compact sidebar the map sits flush across the top of the card with no gap.
- The block title and intro now sit above the card. Hours and Contact are
  headings one level below the location name (or below the title when the
  title is the location name).
- **Get directions** is now a button (`usa-button usa-button--secondary`)
  under the address. It opens Google Maps directions
  (`/maps/dir/?api=1&destination=…`) in a new tab (`target="_blank"`,
  `rel="noopener"`) with hidden text “to LOCATION NAME (opens in a new
  tab)”. No external-link icon is added. New setting **Directions button
  text** (default “Get directions”). The grid keeps its text link.
- Removed the **Map position** setting; every stored position renders as the
  new layout. Map type (None, Map image, Embedded Google map), Zoom, Click
  to load, the Skip map link and the required Map description are unchanged.
- Removed the closure alert banner, the “Holiday and special closures” list
  and the **Show a closure notice this many days ahead** setting. Closed
  days are still entered (and still pulled from a Holiday schedule page);
  they only switch the badge to “Closed today”. The groups are retitled
  **Closed days (status badge only)** and **Closed days from a Holiday
  schedule page (status badge only)** with help text saying so.
- Removed the optional **Primary button** and **Secondary button** (“Make an
  appointment”, “Services offered”). Stored values are ignored; the Layout
  Builder preview shows an editor-only note naming them.
- Compact sidebar: the expander is labeled **Full hours** (was “Full hours
  and holidays”).
- No update hook: removed settings stay valid in the config schema
  (“removed in 1.2.0; ignored”) and are dropped when a block is next saved.
  Tested by updating 1.1.0 blocks with every map type and position on
  Drupal 10 and 11.
- Docs: README, WCAG report and screenshots updated for 1.2.0; the
  closure Message schema label now matches the form.

## 1.1.0 (Nov. 1, 2026)

- New optional map for each location, in a new **Map** group:
  - **Map type**: None (default), Map image or Embedded Google map. Existing
    cards have no map settings and read as None, so they do not change.
  - **Map position** (Single card): Map on the right, full height (default),
    Under the contact details, or Across the top of the card. Compact sidebar
    always shows the map under the contact details. The Multi-location grid
    never shows maps (an editor-only note says so if a Map type is set).
  - **Zoom** (Automatic, 12, 14, 16, 17 or 18) and **Click to load** (off by
    default, so the map loads with the page) for the Google map.
  - Per location: **Map address (optional)**, **Map image** (Media Library)
    and **Map description**, which is required while a map is shown.
  - Google map embed works like Responsive Google Map: the keyless
    `google.com/maps?q=…&output=embed` link, or the Maps Embed API when
    `responsive_google_map.settings:api_key` is set (soft dependency; the
    key is never logged or shown to editors).
  - Each map has a **Skip map** link to its description, an iframe title
    “Google map of LOCATION NAME” and a text description under it. Click to
    load moves focus to the map once it loads.
- Layout: on desktop, the map on the right runs the full height of the
  contact details and hours. On phones the order is contact, hours, map.
- Hours use AP Style everywhere, with the same words for screen readers:
  “Monday to Friday” (the visible “Mon–Fri” short form and en dash are gone),
  “8 a.m. to 5 p.m.”, “9 a.m. to noon”. The compact summary reads
  “Monday to Friday, 8 a.m. to 5 p.m.; Saturday, 9 a.m. to noon”.
- Dates: a comma now follows the year inside a sentence (“Closed Wednesday,
  Nov. 11, 2026, for Veterans Day.”).
- Corners are 12px on cards, the map, the closure note and the closures
  disclosure (were 8px).
- Editor form: the gray Add / Remove / Move buttons in the Layout Builder
  sidebar are darker (core’s #777 was 4.1:1, now 6.1:1).
- Buttons are unchanged: `usa-button usa-button--secondary` and
  `usa-button usa-button--outline`; no external-link icon added by the
  component.
- Config schema: new map settings. No update hook: existing blocks keep
  rendering as before (tested by updating from 1.0.1 on Drupal 10 and 11).
- Media is optional: without the Media module the Map image field says so.

## 1.0.1 (Oct. 29, 2026)

- Dates now follow AP Style, the county standard for all public dates:
  Jan., Feb., Aug., Sept., Oct., Nov. and Dec. are abbreviated with a day;
  March, April, May, June and July are always spelled out; no ordinals;
  weekdays spelled out; the year is always shown (public record).
- Times follow AP Style: "9 a.m.", "4:30 p.m.", "noon", "midnight", and
  ranges as "9 a.m. to 5 p.m.".
  Examples: "Opens tomorrow at 8 a.m." (no double period), "Closes at 5 p.m.
  today.", "8 a.m. to 5 p.m.", "8 a.m. to noon, 1 p.m. to 5 p.m.",
  closures "Thursday, Nov. 26, to Friday, Nov. 27, 2026". Time ranges use a
  visible "to" instead of an en dash. The live status script uses the same
  rules. Editors can type hours either way ("8 a.m. to 5 p.m." or
  "8:00 AM – 5:00 PM"); help text and sample hours now show AP Style.
- New `src/ApDate.php` helper (copied into this module, no dependency on any
  other module). `<time datetime>` attributes stay machine-readable ISO.
- No update hook and no stored data changes.

## 1.0.0 (Oct. 24, 2026)

- First release: Office Hours Card Layout Builder block in “Mecklenburg Components”.
- Heading with level H1–H6, display style, highlight color and center align.
- Plain-text fields, server-side validation and editor-only notes.
- Tested on Drupal 10 and 11 with the meck theme CSS; axe 0 violations.
