# Changelog

## 1.1.6 – Dec. 17, 2026

- Drupal Canvas can offer this block (its settings are fully described). No change to pages.

## 1.1.5 – Nov. 19, 2026

- The image picker is the DAM image picker (meck_component_base 1.5.7,
  `#dam_default`): the dialog opens on the Acquia DAM tab, DAM only on a site
  that has Acquia DAM; a saved image is kept. Requires meck_component_base
  >= 1.5.7. No saved value or config change.

## 1.1.4 – Nov. 17, 2026

DAM alt text follow-up (Mike chose A2: "fix the 9 components and the photo gallery to never use
the image name as alt text"; brief dam-alt-followup, Jarvis 4:11 PM ET).

- Image alt text comes from the shared `AltText::mediaAlt()` (meck_component_base 1.5.6): an
  Acquia DAM image uses its DAM description only; other images their own image alt. Never
  the media name, title or file name. `TimelineMedia` no longer falls back to the image alt
  copied from the title, the thumbnail alt, or the media name.
- No description: the alt is empty, so the existing "write alt text or choose Decorative"
  validation applies. Saved blocks and typed alt text are unchanged; no new update hooks.
- Requires meck_component_base 1.5.6 (`>=1.5.6`).

## 1.1.3 – Nov. 15, 2026

Muted gray (Mike approved; brief drewb-muted-gray-29-modules, Jarvis 9:17 PM ET).

- Muted text uses MeckNC Colors County 2020 Dark Grey #5d594d instead of the off-palette
  #565c65 (root `--meck-block-muted` reset and `var(--meck-block-muted, …)` fallbacks).
  7.0:1 on white (was 6.7:1); #5d594d is darker, so every light background gains contrast.
  Muted text on the 7 mid-tone tints keeps #3d4551 from meck_component_base.
- No update hook, no config change. Install: replace the module folder, then `drush cr`.

## 1.1.2 – Nov. 15, 2026

Hardcoded gray text now uses --meck-block-muted.

- Tints follow-up 2 (Checker, 2:35 PM ET): disabled control text that was a literal #565c65 now uses
  var(--meck-block-muted, #565c65) (or the component muted variable that
  already points at it), so it reaches 4.5:1 on the 7 mid-tone tint
  backgrounds. Borders and backgrounds are unchanged.
- Install: replace the module folder, then `drush updb -y` and `drush cr`.
  No update hook, no config change; saved blocks render as before.

## 1.1.1 – Nov. 15, 2026

Darker muted text on tinted backgrounds.

- Tints follow-up (Mike, 1:53 PM ET): muted/secondary text on the 7 mid-tone
  tint backgrounds uses #3d4551 via --meck-block-muted (reset on the root,
  with a literal #565c65 fallback) so it reaches 4.5:1.
- Requires `meck_component_base (>=1.5.1)`. Install: replace the module
  folder, then `drush updb -y` and `drush cr`. No update hook, no config
  change; saved blocks render as before.

## 1.1.0 – Nov. 15, 2026

Theme-independent colors and type.

- Background picker offers every visible palette group; a palette pick
  renders as itl--bg-palette with an inline --meck-block-bg (before 1.1.0
  such a value would have failed).
- Heading highlight refs from any visible group print one inline
  --meck-block-highlight on the root (shared .meckco-highlight--block rule
  in meck_component_base).
- The root .itl resets the block roles; the default purple/teal follow a
  .meck-colors--{group} section.
- Text sizes equal to MeckNC Typography values use --meck-type-* tokens with
  fallbacks.
- Requires `meck_component_base (>=1.5.0)`. Install: replace the module
  folder, then `drush updb -y` and `drush cr`. No update hook, no config
  change; saved blocks render as before.

## 1.0.19 – Nov. 14, 2026

- County 2020 colors in the CSS are written as `var(--meck-county-2020-*,
  #hex)`, so a color changed on the MeckNC Colors page reaches this
  component; the fallback hex keeps today's look when the token CSS is
  missing.

## 1.0.18 – Nov. 14, 2026

Section background now uses the MeckNC Colors picker (none, white,
faded purple). Saved `none` / `white` / `faded-purple` are changed to
`''` / `color-white` / `color-faded-purple` by
`interactive_timeline_post_update_palette_colors`; the section still gets
the same `itl--bg-*` class.

Saved values keep rendering exactly the same (checked before and after
on block layout blocks and a Layout Builder page). Requires
`meck_component_base (>=1.4.2)` and `meck_colors (>=1.0.2)`; update
`interactive_timeline_update_10803` turns on MeckNC Colors if it is not on yet. Run `drush updb`
then `drush cr`.

## 1.0.17 – Nov. 13, 2026

- **Watch how to update this component** now shows: the how-to video is
  added, so the button already wired at the top of the Layout Builder
  configure form (above Title) opens it in the shared accessible player.
- Ships the how-to video in this module: `howto/interactive_timeline.mp4` (2:04),
  `howto/interactive_timeline.vtt` captions and `howto/interactive_timeline.txt` transcript.
- No stored data or config changes; no update hook. Still depends on
  `meck_component_base` (heading library rules unchanged).

## 1.0.16 – Nov. 13, 2026

- The intro renders again. The 1.0.14 "Title and intro" group is also
  named `intro`, the same as the formatted intro field. Reading a saved
  block treated that field as the group and dropped the text, so a saved
  intro did not appear on the page. `TimelineData::flatten()` now keeps a
  stored formatted `intro` and still unpacks the group from the form.
- The heading and intro sit in the same 1100px container as the entries
  (`.itl__inner`), in both vertical and horizontal layouts, so the
  heading no longer lines up with the left edge of the section while the
  entries are centered.
- Horizontal enhanced entry text still uses the full component width:
  `max-width: 62ch` stays removed from `.itl.is-enhanced .itl-h__text
  :is(p, li)`; `font-size: 1.08rem` is unchanged. No update hook
  (saved settings are already correct).


## 1.0.15 – Nov. 12, 2026

- Shared "Alternative text" radios under each entry's image (`meck_component_base` AltText); errors read "Entry N: Alternative text: …". New keys image_alt and image_alt_text per entry; update hook `interactive_timeline_post_update_alt_text` sets "Use the image's own alt text", the alt used before.
- The image picker is the shared `meck_media_picker` from meck_component_base ("Choose image", thumbnail, "Selected image: NAME", Replace, Remove) instead of the core Media Library widget.
- Depends on `meck_component_base:meck_component_base (>=1.4.0)`.

## 1.0.14 – Nov. 12, 2026

- Headings use the shared heading API in `meck_component_base` (`Heading::specFields()`, `Heading::resolve()` and the shared `HeadingSettingsTrait`). This module's own copy of `HeadingSettingsTrait` is removed.
- The form is split into "Title and intro" (open), "Timeline entries", then "Display" (closed). The heading fields have the shared labels and help: Title (optional), Heading level, Display heading style (with "Hidden (screen readers only)"), Highlight, Text align center and No heading.
- "Show the heading on the page" is replaced by the standard "No heading". With "No heading" there is no heading element and the region is named "Timeline" for screen readers. An empty Title now falls back to the Admin label, like the other components.
- "Horizontal layout: open on entry" is a list of the entry titles instead of a number. The saved value is the same entry number.
- Background names are plain ("Faded purple", no CSS class) and listed in the standard order, None first. New timelines default to None.
- "Machine-readable date" is renamed "Exact date for screen readers and search (optional)". A four-digit year is still used automatically when it is empty.
- Entries are collapsible, with a summary line such as "Entry 3: 1927 – Freedom Park opens". Each item has "Move up", "Move down" and "Remove" buttons that name the item for screen readers, and "Add another entry". A new, empty or invalid entry opens on its own.
- Links in entries use the shared link field: start typing a page title and pick it, or paste a full web address. Error messages name the field and say how to fix it. "About text formats" opens in a new tab. Block Title is relabelled "Admin label (editors only)"; the core "Display title" checkbox is hidden.
- Update hook `interactive_timeline_post_update_shared_heading_api` moves saved settings onto the shared keys. "Show the heading" off becomes Display heading style "Hidden (screen readers only)"; an empty heading becomes a hidden "Timeline" heading, which screen readers already heard; a missing background is saved as Faded purple, the old default. Pages look and read the same. Covers the block layout, Layout Builder defaults and overrides.
- Depends on `meck_component_base:meck_component_base (>=1.3.0)`.
- The module's `FormattedText` now extend the shared copies in `meck_component_base` 1.3.0, so wording fixes land once. Class names are unchanged.

## 1.0.13 (Nov. 12, 2026)

Update: replace the changed files, run `drush updb -y && drush cr`. No
update hook (updb reports none). The new setting is optional, so saved
timelines are unchanged and still open on their first entry.

### Added

- **Horizontal layout: open on entry.** A new Display setting, "Horizontal
  layout: open on entry" (an entry number; empty = the first entry), picks
  the entry the year picker shows first. The component prop is `start` (0 is
  the first shown entry) and the markup carries it as `data-itl-start` on
  the `.itl` section. Phones (the stacked list) are unchanged.

### Fixed

- **The selected entry's text could be the previous entry's.** In a column
  (for example the budget book's right column) the slide strip scrolled by
  `slides[i].offsetLeft - list.offsetLeft`, which is measured from a
  different ancestor, so it underscrolled (June 2 selected, May 14 text
  shown). It now scrolls by
  `slides[i].getBoundingClientRect().left - list.getBoundingClientRect().left + list.scrollLeft`,
  scrolls again when the component is resized while enhanced, and selects
  the entry again after the first layout (two animation frames).
- The 1.0.12 full-width entry text (no 62ch cap) is kept.

## 1.0.12 (Nov. 12, 2026)

### Changed

- **Horizontal enhanced entry text uses the full width of the component.**
  Removed `max-width: 62ch` from `.itl.is-enhanced .itl-h__text :is(p, li)`.
  Font size stays 1.08rem. The heading and intro are unchanged.

## 1.0.11 – Nov. 9, 2026

- Headings use the shared `meck_component_base/heading` library instead of this module's copy. Saved heading text, level, style, highlight and alignment are unchanged. Update hook `interactive_timeline_update_10802` installs `meck_component_base` on existing sites.

## 1.0.10 (Nov. 1, 2026)

### Fixed

- **The DAM image picker still listed PDFs when the DAM Images view is a
  remote Acquia DAM view.** On the County site, `acquia_dam_asset_entity_browser`
  is based on `acquia_dam_assets`: its rows come from the Acquia DAM search
  API, not the media table. 1.0.9 only filtered views on `media_field_data`,
  so it skipped this view and the pop-up listed every asset ("Displaying
  1 - 12 of 10000"). Now, inside the `meck_dam_image_modal_browser` pop-up
  only, `interactive_timeline_views_pre_execute()` → `DamBrowserPicker::alterRemoteQuery()`
  adds the allowed types to the DAM search itself, the same way acquia_dam's
  own "File type" contextual filter does: `$query->addWhere()` with the media
  source's `asset_search_key` and `asset_search_value` (for Acquia DAM: Image,
  `ft` and `image`). acquia_dam sends it as `ft:(image)`, so the DAM returns
  images only and the count is the image count. The view needs no change:
  the condition is added at run time, with or without the File type
  contextual filter.
- **Picks from the remote view are checked by asset type.** There a row is
  `media:<DAM asset id>` (a UUID), which 1.0.9 refused as "not a media item".
  `DamBrowserPicker::validateBrowserSelection()` now reads the type from the
  media item already imported for that asset, else asks the DAM (acquia_dam's
  client and `MediaTypeResolver`). A PDF is refused as before. If the DAM
  can't be reached, the pick is let through and logged, since the list is
  already images only.

### Added

- `DamBrowserPicker::remoteSearchTerms()` maps media types to DAM search
  terms (`ft:image`, `ft:pdf`, `ft:office`, `ff:SpinSet` and so on). With
  several DAM types allowed, one OR group is sent. With none (core Image
  only, for example), a term that matches nothing is sent, so the list is
  empty rather than complete.
- Safety net: `interactive_timeline_views_post_execute()` →
  `DamBrowserPicker::pruneRemoteResults()` drops any row the DAM returns that
  is not an allowed type. The pager count is not changed.
- In this pop-up only, the remote view's results cache is turned off. Views
  keys cached results by SQL query, which a remote view doesn't have, so a
  cached list could leak between browsers. acquia_dam's own views use no
  cache for the same reason.

### Notes

- Views on `media_field_data` (local media) are filtered as in 1.0.9.
- Other entity browsers, other views and the Media Library are unchanged, so
  the Document list and Project status tracker pickers still list PDFs.
- acquia_dam's views data has no exposed "type" filter (only search,
  category, collection and metadata), so there is no type dropdown to hide.
  A site-built one would still show, but the list stays images only.
- Relies on acquia_dam 1.1.16 code that is the same in 1.1.19 (the
  `RemoteDataSubscriber` search builder, `AssetTypeArgument` and the
  `acquia_dam_assets` views data).
- No update hook and no config change. Run `drush updb -y && drush cr`.
- No new entity or media types.

## 1.0.9 (Nov. 1, 2026)

### Changed

- **The DAM image picker lists images only.** The "Add media" pop-up
  (`meck_dam_image_modal_browser`) no longer lists PDFs, documents or other
  non-image DAM assets. The filter is added on the server by
  `interactive_timeline_views_pre_view()` → `DamBrowserPicker::filterBrowserView()`, only
  while that pop-up is open (its own route, or Views AJAX paging from it).
  The shared view, other entity browsers and the Media Library are
  unchanged, so the Document list and Project status tracker document
  pickers (both Media Library) still show PDFs.
- **The list follows the field.** The `bundles` option of
  `DamBrowserPicker::element()` is now passed to the pop-up in the widget
  context (`meck_dam_bundles`), server side only. Empty means every image
  media type (`DamBrowserPicker::imageMediaTypeIds()`). This block passes
  every image media type on the site (`TimelineData::imageMediaTypes()`).

### Added

- **Server-side check on selection.** The pop-up form validates every pick
  (`DamBrowserPicker::validateBrowserSelection()`): a non-image, a missing
  item or a non-media value is refused with an error such as "FY2027
  budget ordinance.pdf (Acquia DAM: PDF) is not an image, so it can’t be
  used here. Pick an image." The pop-up stays open and nothing is added.
  The field's own check (`DamBrowserPicker::process()`) now also defaults
  to image types when no `bundles` are set.

### Fixed

- Pop-up accessibility (`js/dam-browser.js`, library `dam_browser` 1.1):
  Entity Browser's tab bar list no longer carries `role="navigation"`
  (axe aria-allowed-role, listitem); the label moved to the `<nav>`. The
  pager's hidden `<h4>` heading is now an `<h2>` (axe heading-order). Rows
  loaded by Views AJAX paging get their checkbox label linked again (axe
  label).
- `js/dam-browser.js` is identical in image_long_description, interactive_timeline, rammer_jammer_panorammer and responsive_photo_gallery; its header lists all four.

### Notes

- No update hook and no config change. Run `drush updb -y && drush cr`.
- No new entity or media types.

## 1.0.8 (Nov. 1, 2026)

### Changed

- **Entry image uses the County's shared DAM image picker**, the same one as
  image_long_description 1.1.1, rammer_jammer_panorammer 1.2.1 and
  responsive_photo_gallery 1.3.1 (`src/DamBrowserPicker.php`, copied and
  namespaced):
  - **Add media** opens the `meck_dam_image_modal_browser` entity browser
    (DAM Images view, card grid, **Select image**) in a dialog over the
    Layout Builder sidebar.
  - One image per entry: a live status line ("1 image selected." / "No images
    selected yet."), a small card with the thumbnail, the image name and
    **Remove** (accessible name "Remove <image name>"). Picking another image
    replaces the current one.
  - Alt text comes from the media item, as before (Acquia DAM alt text, then
    the image alt); no per-entry alt override, same as Image with Long
    Description.
  - Fallbacks: without Entity Browser, the browser or its view (missing or
    disabled), or with the setting set to "Media Library", the Media Library
    picker stays (autocomplete without Media Library).

### Added

- Setting `interactive_timeline.settings:picker_browser` (default
  `meck_dam_image_modal_browser`) and settings page
  `/admin/config/media/interactive-timeline` ("administer site
  configuration").
- `config/optional/entity_browser.browser.meck_dam_image_modal_browser.yml`
  (identical to the other components), `hook_install()` and
  `hook_modules_installed()` that create the shared browser when missing.
- Route subscriber `interactive_timeline.dam_browser_route_subscriber`
  (pop-up page in the admin theme), libraries `interactive_timeline/dam_picker`
  and `interactive_timeline/dam_browser` (attached only by the first module's
  form alter, so it never runs twice), and the fieldset preprocess that drops
  `required`/`aria-required` from the picker fieldset.

### Upgrade

- `drush updb -y && drush cr`. `interactive_timeline_update_10801()` adds the
  setting and creates the browser if it does not exist (an existing browser
  is left unchanged).
- Saved timelines keep their images: entries still store the media UUID (no
  data change). The picker also accepts the "media:ID" value the entity
  browser returns.

## 1.0.7 (Nov. 1, 2026)

### Changed

- **Read more is a card footer row** (Option C, approved by Mike as a style
  exception to the usa-button rule; Previous and Next keep
  `usa-button usa-button--outline`).
  - Full-width row at the bottom of the card, divider line above, label on
    the left ("Read more" / "Show less", plus the hidden "about [title]"),
    chevron in a circle on the right that flips when open.
  - Hover: faded purple tint and underlined label. 3px focus ring drawn
    inside the row; 44px tall; purple #211746 text; the row's bottom corners
    follow the card's 12px corners.
  - The extra text opens above the footer row, so the toggle stays at the
    bottom of the card.
  - Icon: the theme's Font Awesome `fa-solid fa-chevron-down` when the theme
    loads Font Awesome, otherwise the module's inline SVG chevron. The module
    still loads no icon library itself.
  - Still a real `button` with `aria-expanded` and `aria-controls`; no-JS
    behavior unchanged (text shown, toggle hidden). Reduced motion turns off
    the chevron animation.

### Accessibility

- Rechecked on Drupal 10 with axe (WCAG 2.0/2.1 A and AA): 0 violations,
  collapsed and expanded, at 1280 and 320 px, with and without reduced motion.

## 1.0.6 (Nov. 1, 2026)

### Changed

- **Summary is now formatted text** (CKEditor 5), the same as Intro and More
  detail: Full HTML or any text format the editor is allowed to use.
  Paragraphs, lists and links are kept. The summary is wrapped in a `div`
  (it was a `p`), so rich text never nests a `p` inside a `p`.
- Existing plain-text summaries are kept word for word: the text is escaped,
  blank lines become paragraphs and line breaks stay line breaks, saved as
  Full HTML (Basic HTML if the site has no Full HTML).
  - `interactive_timeline_post_update_summary_formatted` converts placed
    blocks and Layout Builder default layouts.
  - Page-specific layouts (for example node 502) are converted on the fly
    when shown, and saved in the new form the next time the block is edited
    and the layout saved. No content revisions are created by the update.
- Config schema: `summary` is `text_format`.
- County standards: Read more, Previous and Next buttons carry
  `usa-button usa-button--outline`; cards, panels and images use 12px corners.

### Accessibility

- WCAG 2.1 AA audit of 1.0.5 found no failures (see `WCAG-2.1-AA-report.md`).
  1.0.6 with rich and legacy summaries was rechecked on Drupal 10 with axe
  (WCAG 2.0/2.1 A and AA): 0 violations once entries have finished revealing.

## 1.0.5 (Oct. 29, 2026)

- AP Style (the county standard for public dates): The date label help text now shows AP Style examples ("1927",
  "Spring 2025", "March 2026"). Date labels stay free text, so existing
  items are unchanged.
- No update hook and no stored data changes.

## 1.0.4 (Oct. 23, 2026)

### Changed

- The block is listed under **Mecklenburg Components** in Layout Builder's
  "Add block" list and the block library.

## 1.0.3 (Oct. 23, 2026)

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

## 1.0.2 (Oct. 23, 2026)

### Added

- Shared title settings (`HeadingSettingsTrait`, same as job_listings,
  board_vacancies and image_long_description): Title, Heading level H1 to H6
  (default H2), Display heading style, Highlight (including None) and Text
  align center, using the meck classes `meckco-heading-N`,
  `meckco-highlight <color>` and `meckco-heading-text-align--center`.
  Inner headings stay one level below the title.
- Config schema `interactive_timeline.heading_settings` and `css/heading.css` fallback.

### Changed

- Heading level options are now `1` to `6` (H1 was added). Existing `h2`/`h3`
  values are read as `2`/`3`, so no update hook is needed.
- Tested again on Drupal 10.6 and 11.4 with axe: 0 violations in the module.

## 1.0.1 (Oct. 23, 2026)

### Fixed

- **Acquia DAM images in embed mode now display.** With "Download and sync
  assets" off there is no local file. Before, the image fell back to the
  media thumbnail (or was missing). Now it loads from the Widen CDN through
  Acquia DAM's `acquia-dam://` stream wrapper, with a `srcset` sized to the
  image styles. The cache is cleared when Acquia DAM syncs a new version.
- **Broken images.** Media whose local file is missing or unreadable, or
  whose DAM asset can't be found, fall back to the thumbnail or are left out,
  and a warning is logged with the media name. A broken image is never shown.
- **Alt text is never empty.** Order: Acquia DAM alt text, image alt, then the media name without its extension (logged).
- Image media types for the picker are detected more safely (sources from
  uninstalled modules are skipped; any image source field counts).

## 1.0.0 (Oct. 23, 2026)

- Initial release: "Interactive timeline" Layout Builder block with vertical
  and horizontal layouts, entry builder form element (AJAX Add/Move/Remove
  with announcements and focus management), `timeline` Single Directory
  Component, optional Acquia DAM (Widen) images through the Media Library,
  config schema, and Layout Builder preview notes for editors.
- Vertical: scroll reveal, line fill and a one-time dot pulse; optional
  "Read more" toggles.
- Horizontal: year picker with Previous/Next, arrow keys, Home/End and swipe,
  plus an aria-live announcement. Falls back to a stacked list below 640 px
  and without JavaScript.
- Respects prefers-reduced-motion, forced colours and print.
