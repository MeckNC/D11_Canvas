# Changelog

## 1.2.6 – Dec. 17, 2026

- Drupal Canvas can offer this block (its settings are fully described). No change to pages.

## 1.2.5 – Dec. 10, 2026

- Buttons look like Meck buttons again (Mike, Dec. 10): the component's link rule
  (`a:not(.usa-button)`) also styled its Meck buttons (`.meck-button`), so they showed as an
  underlined link color on a button background. The rule now skips `.meck-button`.

## 1.2.4 – Nov. 19, 2026

- The image picker is the DAM image picker (meck_component_base 1.5.7,
  `#dam_default`): the dialog opens on the Acquia DAM tab, DAM only on a site
  that has Acquia DAM; a saved image is kept. Requires meck_component_base
  >= 1.5.7. No saved value or config change.

## 1.2.3 – Nov. 17, 2026

DAM alt text follow-up (Mike chose A2: "fix the 9 components and the photo gallery to never use
the image name as alt text"; brief dam-alt-followup, Jarvis 4:11 PM ET).

- Image alt text comes from the shared `AltText::mediaAlt()` (meck_component_base 1.5.6): an
  Acquia DAM image uses its DAM description only; other images their own image alt. Never
  the media name, title or file name. `RoadClosuresMedia` no longer falls back to the image alt
  copied from the title, the thumbnail alt, or the media name.
- No description: the alt is empty, so the existing "write alt text or choose Decorative"
  validation applies. Saved blocks and typed alt text are unchanged; no new update hooks.
- Requires meck_component_base 1.5.6 (`>=1.5.6`).

## 1.2.2 – Nov. 15, 2026

Muted gray (Mike approved; brief drewb-muted-gray-29-modules, Jarvis 9:17 PM ET).

- Muted text uses MeckNC Colors County 2020 Dark Grey #5d594d instead of the off-palette
  #565c65 (root `--meck-block-muted` reset and `var(--meck-block-muted, …)` fallbacks).
  7.0:1 on white (was 6.7:1); #5d594d is darker, so every light background gains contrast.
  Muted text on the 7 mid-tone tints keeps #3d4551 from meck_component_base.
- No update hook, no config change. Install: replace the module folder, then `drush cr`.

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
- The root .rdc resets the block roles; the default purple follows a
  .meck-colors--{group} section.
- Removed the unused .rdc--accent-primary-color-* rules and the unused
  --rdc-accent variable (no accent setting reads them).
- Text sizes equal to MeckNC Typography values use --meck-type-* tokens with
  fallbacks.
- Requires `meck_component_base (>=1.5.0)`. Install: replace the module
  folder, then `drush updb -y` and `drush cr`. No update hook, no config
  change; saved blocks render as before.

## 1.1.5 – Nov. 14, 2026

- **Background** uses the MeckNC Colors swatch picker. Saved values stay
  theme class names, so the markup is unchanged.
- County 2020 colors in the CSS are written as `var(--meck-county-2020-*,
  #hex)`, so a color changed on the MeckNC Colors page reaches this
  component; the fallback hex keeps today's look when the token CSS is
  missing.
- Update `road_closures_update_10104` turns on MeckNC Colors. Requires
  `meck_component_base (>=1.4.2)` and `meck_colors (>=1.0.2)`.
- Adds the missing config schema for `road_closures.settings`
  (`picker_browser`); no data change.

## 1.1.4 – Nov. 14, 2026

- New and unset map images default to "Use the image's own alt text"
  (was Decorative). Saved choices are unchanged; no update hook. The
  form still offers Decorative, which stays a good choice when the
  numbered list already says everything on the map.
- Depends on `meck_component_base:meck_component_base (>=1.4.1)` for the
  DAM Alt Text then Description fallback and the 150-character warning.


## 1.1.3 – Nov. 13, 2026

- **Watch how to update this component** now shows: the how-to video is
  added, so the button already wired at the top of the Layout Builder
  configure form (above Title) opens it in the shared accessible player.
- Ships the how-to video in this module: `howto/road_closures.mp4` (1:39),
  `howto/road_closures.vtt` captions and `howto/road_closures.txt` transcript.
- No stored data or config changes; no update hook. Still depends on
  `meck_component_base` (heading library rules unchanged).

## 1.1.2 – Nov. 12, 2026

- Shared "Alternative text" radios under the map image (`meck_component_base` AltText), default Decorative because everything on the map is also in the numbered list. New keys map_alt and map_alt_text; update hook `road_closures_post_update_alt_text` sets Decorative on saved blocks, so the map keeps its empty alt. The template prints the chosen alt.
- The map image picker is the shared `meck_media_picker`.
- Latitude, longitude and the two pin position fields are in a closed "Map pin (optional)" group in each closure. It opens when one of them has a value or an error. Saved keys are unchanged, so no update hook for this.
- Depends on `meck_component_base:meck_component_base (>=1.4.0)`.

## 1.1.1 – Nov. 12, 2026

- Headings use the shared heading API in `meck_component_base` 1.2.0 (`Heading::specFields()`, `Heading::resolve()` and the shared `HeadingSettingsTrait`). This module's own copy of `HeadingSettingsTrait` is removed.
- The "Title and intro" heading fields now have the shared labels and help: Title (optional), Heading level H1–H6, Display heading style (now also "Hidden (screen readers only)"), Highlight, Text align center and No heading.
- "No heading" now always means no heading. Before, a filled-in title still printed with it checked.
- Update hook `road_closures_post_update_shared_heading_api` moves saved settings onto the shared keys, so existing pages keep the same heading text and level. A saved title with "No heading" checked keeps printing because "No heading" is turned off. Covers the block layout, Layout Builder defaults and overrides.
- Depends on `meck_component_base:meck_component_base (>=1.3.0)`.
- Repeating items are collapsible, with a summary line such as "Closure 2: Beatties Ford Rd · Closed". A new, empty or invalid item opens on its own; the item the last Add, Move or Remove points to stays open.
- Items have "Move up", "Move down" and "Remove" buttons that name the item for screen readers (for example "Move up: closure 2, …"), and "Add another closure".
- Block Title is relabelled "Admin label (editors only)"; the core "Display title" checkbox is hidden. The editor note for an empty Title now says the Admin label is used. A "Watch how to update this component" link shows once the how-to video is added.
- Link fields use the shared link field (`meck_component_base` `LinkField`): start typing a page title and pick it, or paste a full web address. A picked page is saved as /node/ID, so no update is needed.
- Error messages name the field and say how to fix it, for example "Link: pick a page, or enter a full web address starting with https://." "About text formats" opens in a new tab. A failed Update no longer leaves an old status message on the form.
- Wording: "Leave empty" for "Leave blank", "button link text", plain color lists (no CSS class names or contrast-ratio jargon).
- The module's `ApDate`, `ButtonStyles`, `FormattedText` now extend the shared copies in `meck_component_base` 1.3.0, so wording fixes land once. Class names are unchanged. Plain Poppy red is no longer offered as a button color (it fails contrast); saved Poppy red buttons show as Poppy red adjusted.

## 1.1.0 – Nov. 11, 2026

Admin usability fixes (Layout Builder block forms).

- Block form: the core block Title field is now labelled **Admin label (editors only)**, with a note on when visitors can see it. Heading help text says "Admin label" instead of "block Title".
- Heading fields use the same wording as every Meck component: **Display heading style**, **Highlight**, **Text align center**, **No heading** (the old "the page title already says it" moved into the help text), grouped in an open **Title and intro** section.
- Repeating items are collapsible sections, closed by default. The summary line shows the item's name ("Board 3" style while empty). A new or empty item, the item an Add/Move/Remove button just acted on, and an item with a validation error open automatically.
- "Location" is now **Street or intersection**.
- The **Map (optional)** section is above the closures list.
- Headings use the shared `meck_component_base/heading` library instead of this module's copy (`css/heading.css` and the `heading` library are removed; the CSS was identical). Depends on `meck_component_base`. Update hook `road_closures_update_10103` installs it on sites that do not have it.
- Saved block settings keep the same keys and values; no stored data changes.

## 1.0.3 (Oct. 29, 2026)

- Dates now follow AP Style, the county standard for all public dates:
  Jan., Feb., Aug., Sept., Oct., Nov. and Dec. are abbreviated with a day;
  March, April, May, June and July are always spelled out; no ordinals;
  weekdays spelled out; the year is always shown (public record).
  Both ends of a range show the year, joined with "to" (the dash is gone):
  "Oct. 29, 2026, to Nov. 2, 2026", "March 1, 2027, to June 30, 2027".
- New `src/ApDate.php` helper (copied into this module, no dependency on any
  other module). `<time datetime>` attributes stay machine-readable ISO.
- No update hook and no stored data changes.

## 1.0.2 (Oct. 23, 2026)

- Fixed: the **Map image** field showed a plain autocomplete instead of the Media Library on sites without the contrib media_library_form_element module. The block now has its own picker that opens the core Media Library dialog (Choose / Replace / Remove image), with a small thumbnail of the picked image.
- Image media types are found at runtime from the media source: Acquia DAM (Widen) image types first, then core Image-source types.
- If Media Library is off or no image media type exists, the field falls back to an autocomplete with an editor note.
- Removed the unused Widen image entity browser picker (DamBrowserPicker), its settings page and its optional entity browser config. Update 10102 deletes the leftover `road_closures.settings` config (run `drush updb`; nothing breaks if you do not). An existing `meck_dam_image_modal_browser` entity browser on a site is left in place.
- The builder’s Add / Move / Remove buttons in the Layout Builder tray now use the outline button look; core’s grey tray button was 4.1:1.
- Saved blocks keep working; stored map images are unchanged.

## 1.0.1 (Oct. 23, 2026)

- The legend lists only the statuses used by the closures shown (fixed order: Road closed, Lane closure, Upcoming, Reopened). When an ended closure is hidden in the browser, its status leaves the legend too.
- The option is now labeled **Show legend** (on by default). Same setting as before, so saved blocks keep their choice; no update needed.

## 1.0.0 (Oct. 23, 2026)

- First release: Road Closures Layout Builder block in “Mecklenburg Components”.
- Heading with level H1–H6, display style, highlight color and center align.
- Plain-text fields, server-side validation and editor-only notes.
- Tested on Drupal 10 and 11 with the meck theme CSS; axe 0 violations.
