# Changelog

## 1.2.5 – Dec. 17, 2026

- Drupal Canvas can offer this block (its settings are fully described). No change to pages.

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
  the media name, title or file name. `ImageLongDescriptionMedia` no longer falls back to the image alt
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

- Accent picker offers every visible palette group (3:1 on white); a palette
  pick is the ild--accent-block modifier plus an inline --meck-block-accent.
- Background picker offers every visible palette group (County 2020, County
  2027, Park and Rec) with the 4.5:1 text check; a palette pick is printed
  only as an inline --meck-block-bg on the root (class meck-block-bg). Saved
  theme names render exactly as before.
- Heading highlight refs from any visible group print one inline
  --meck-block-highlight on the root (shared .meckco-highlight--block rule
  in meck_component_base).
- The root .ild resets the block roles; the default purple (accent, table
  header) follows a .meck-colors--{group} section.
- Text sizes equal to MeckNC Typography values use --meck-type-* tokens with
  fallbacks.
- Requires `meck_component_base (>=1.5.0)`. Install: replace the module
  folder, then `drush updb -y` and `drush cr`. No update hook, no config
  change; saved blocks render as before.

## 1.1.8 – Nov. 14, 2026

- **Accent color** (4 colors) and **Background** use the MeckNC Colors
  swatch picker. The select fallback reads "Poppy red (adjusted)". Saved
  values stay theme class names, so the markup is unchanged.
- County 2020 colors in the CSS are written as `var(--meck-county-2020-*,
  #hex)`, so a color changed on the MeckNC Colors page reaches this
  component; the fallback hex keeps today's look when the token CSS is
  missing.
- Update `image_long_description_update_10103` turns on MeckNC Colors.
  Requires `meck_component_base (>=1.4.2)` and `meck_colors (>=1.0.2)`.

## 1.1.7 – Nov. 13, 2026

- **Watch how to update this component** now shows: the how-to video is
  added, so the button already wired at the top of the Layout Builder
  configure form (above Title) opens it in the shared accessible player.
- Ships the how-to video in this module: `howto/image_long_description.mp4` (2:17),
  `howto/image_long_description.vtt` captions and `howto/image_long_description.txt` transcript.
- No stored data or config changes; no update hook. Still depends on
  `meck_component_base` (heading library rules unchanged).

## 1.1.6 – Nov. 12, 2026

- Shared "Alternative text" radios under the image (`meck_component_base` AltText): "Use the image's own alt text (shows: '…')" or "Write alt text for this block only" with "Alt text for this block". No Decorative choice: the image is the content the long description describes. Saved blocks keep their choice (an alt typed before means "Write alt text"). New key alt_mode; update hook `image_long_description_post_update_alt_text`.
- Image picker is the shared `meck_media_picker` (Choose image, thumbnail, "Selected image: NAME", Replace, Remove), replacing the core Media Library widget.
- Data table: paste cells copied from Excel or Google Sheets, or choose an .xlsx, .xls or .csv file (shared file chooser, read in the browser and never uploaded). Replaces the typed pipe syntax; tables saved with | between cells still work, so no update is needed.
- Field type 'radios' is now supported by the form builder.
- Depends on `meck_component_base:meck_component_base (>=1.4.0)`.

## 1.1.5 – Nov. 12, 2026

- Headings use the shared heading API in `meck_component_base` 1.2.0 (`Heading::specFields()`, `Heading::resolve()` and the shared `HeadingSettingsTrait`). This module's own copy of `HeadingSettingsTrait` is removed.
- The "Title and intro" heading fields now have the shared labels and help: Title (optional), Heading level H1–H6, Display heading style (now also "Hidden (screen readers only)"), Highlight, Text align center and No heading.
- "No heading" now always means no heading. Before, a filled-in title still printed with it checked.
- Update hook `image_long_description_post_update_shared_heading_api` moves saved settings onto the shared keys, so existing pages keep the same heading text and level. A saved title with "No heading" checked keeps printing because "No heading" is turned off. Covers the block layout, Layout Builder defaults and overrides.
- Depends on `meck_component_base:meck_component_base (>=1.3.0)`.
- Block Title is relabelled "Admin label (editors only)"; the core "Display title" checkbox is hidden. The editor note for an empty Title now says the Admin label is used. A "Watch how to update this component" link shows once the how-to video is added.
- Link fields use the shared link field (`meck_component_base` `LinkField`): start typing a page title and pick it, or paste a full web address. A picked page is saved as /node/ID, so no update is needed.
- Error messages name the field and say how to fix it, for example "Link: pick a page, or enter a full web address starting with https://." "About text formats" opens in a new tab. A failed Update no longer leaves an old status message on the form.
- Wording: "Leave empty" for "Leave blank", "button link text", plain color lists (no CSS class names or contrast-ratio jargon).
- Background is listed in the standard order (None first) and new blocks default to None. Update hook `image_long_description_post_update_background_default` saves the old default (Faded purple) on any block saved without one.
- The module's `FormattedText` now extend the shared copies in `meck_component_base` 1.3.0, so wording fixes land once. Class names are unchanged.

## 1.1.4 – Nov. 9, 2026

- Headings use the shared `meck_component_base/heading` library instead of this module's copy. Saved heading text, level, style, highlight and alignment are unchanged. Update hook `image_long_description_update_10102` installs `meck_component_base` on existing sites.

## 1.1.3 (Nov. 1, 2026)

### Fixed

- **The DAM image picker still listed PDFs when the DAM Images view is a
  remote Acquia DAM view.** On the County site, `acquia_dam_asset_entity_browser`
  is based on `acquia_dam_assets`: its rows come from the Acquia DAM search
  API, not the media table. 1.1.2 only filtered views on `media_field_data`,
  so it skipped this view and the pop-up listed every asset ("Displaying
  1 - 12 of 10000"). Now, inside the `meck_dam_image_modal_browser` pop-up
  only, `image_long_description_views_pre_execute()` → `DamBrowserPicker::alterRemoteQuery()`
  adds the allowed types to the DAM search itself, the same way acquia_dam's
  own "File type" contextual filter does: `$query->addWhere()` with the media
  source's `asset_search_key` and `asset_search_value` (for Acquia DAM: Image,
  `ft` and `image`). acquia_dam sends it as `ft:(image)`, so the DAM returns
  images only and the count is the image count. The view needs no change:
  the condition is added at run time, with or without the File type
  contextual filter.
- **Picks from the remote view are checked by asset type.** There a row is
  `media:<DAM asset id>` (a UUID), which 1.1.2 refused as "not a media item".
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
- Safety net: `image_long_description_views_post_execute()` →
  `DamBrowserPicker::pruneRemoteResults()` drops any row the DAM returns that
  is not an allowed type. The pager count is not changed.
- In this pop-up only, the remote view's results cache is turned off. Views
  keys cached results by SQL query, which a remote view doesn't have, so a
  cached list could leak between browsers. acquia_dam's own views use no
  cache for the same reason.

### Notes

- Views on `media_field_data` (local media) are filtered as in 1.1.2.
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

## 1.1.2 (Nov. 1, 2026)

### Changed

- **The DAM image picker lists images only.** The "Add media" pop-up
  (`meck_dam_image_modal_browser`) no longer lists PDFs, documents or other
  non-image DAM assets. The filter is added on the server by
  `image_long_description_views_pre_view()` → `DamBrowserPicker::filterBrowserView()`, only
  while that pop-up is open (its own route, or Views AJAX paging from it).
  The shared view, other entity browsers and the Media Library are
  unchanged, so the Document list and Project status tracker document
  pickers (both Media Library) still show PDFs.
- **The list follows the field.** The `bundles` option of
  `DamBrowserPicker::element()` is now passed to the pop-up in the widget
  context (`meck_dam_bundles`), server side only. Empty means every image
  media type (`DamBrowserPicker::imageMediaTypeIds()`). This block passes
  every image media type on the site (`ImageLongDescriptionData::imageMediaTypes()`).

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

## 1.1.1 (Oct. 26, 2026)

### Fixed

- **Image picker in the Layout Builder sidebar.** After an image was picked,
  the selection table (header row "Image | Details", thumbnail column with an
  empty cell under it) was wider than the Configure block tray: the image
  name and **Remove** were cut off and the field scrolled sideways. One image
  is now shown as a small card, not a table: thumbnail, then the name (wraps
  at any character), then **Remove**. In a wide form the name and Remove sit
  next to the thumbnail. No header row, no empty cell, no horizontal scroll.
  The tray's style reset (`#drupal-off-canvas-wrapper`, `all: revert`) undid
  the class-only picker styles, so the rules are now also written with that
  ID. The multi-image table (used when cardinality is unlimited, not by this
  block) stacks its cells in the tray and keeps its header for screen readers
  only; the drag handle stays next to the thumbnail.
- **"Add media" pop-up was almost unstyled** (serif text, bare "Select image"
  button, fieldset legend through its border, plain error messages). Entity
  Browser rendered the pop-up page in the front-end theme. New route
  subscriber `Drupal\image_long_description\Routing\DamBrowserRouteSubscriber`
  (service `image_long_description.dam_browser_route_subscriber`) marks the
  route `entity_browser.meck_dam_image_modal_browser`
  (`/entity-browser/modal/meck_dam_image_modal_browser`) as an admin route,
  so it uses Gin/Claro for editors with "View the administration theme". It
  does nothing when Entity Browser or the browser is missing.
- **Dialog title and close button.** The Layout Builder page uses the
  front-end theme, which does not style jQuery UI dialogs: the title "Add
  media" did not show and the close button showed a broken glyph. The dialog
  around this browser now has a visible title, a 44 x 44 px close button with
  a text "×" (shows in Windows high contrast; its name stays "Close") and a
  visible focus outline. Scoped with `:has()` to this browser's iframe.

- **DAM image pop-up results (with Widen connected).** The results were a
  rough grid with uneven heights and overlapping captions, the checkboxes were
  moved off-screen by the theme, only the file name selected an image, there
  was no visible selected state, the first image could open already checked,
  "Select image" was a grey button over the thumbnails, and the filters,
  Apply and pager were unstyled with serif labels. New library
  `image_long_description/dam_browser` (`css/dam-browser.css`, `js/dam-browser.js`), attached
  only to the form `entity_browser_meck_dam_image_modal_browser_form` by
  `image_long_description_form_entity_browser_meck_dam_image_modal_browser_form_alter()`; every
  rule is scoped to `form.meck-dam-browser` and works in any theme:
  - Cards in a `repeat(auto-fill, minmax(9rem, 1fr))` grid; 4:3 thumbnail box
    (`object-fit: contain`, light background), file name wrapping below.
  - Clicking anywhere on a card toggles its real checkbox, which is visible
    in the corner and stays in the tab order (Space or Enter toggles; links
    inside cards are taken out of the tab order). Focus shows a 3 px blue
    ring around the card; selected cards get a 3 px navy (#211746) edge, a
    tint and a check badge (not colour alone). Forced-colours mode supported.
  - Selecting one card unchecks the others: this picker holds one image. The picker passes its cardinality to the pop-up as Entity Browser
    widget context (`#widget_context['cardinality']`); the form alter writes
    it to `data-meck-dam-cardinality` on the form.
  - Checkboxes the server did not render checked are cleared on first load
    (browser form-state restore), and the form has `autocomplete="off"`.
  - Sticky white action bar (top border) with "Select image" as the county
    primary button (navy, white text, 44 px high).
  - Filters in a wrapping row with sans-serif labels and bordered inputs,
    Apply as an outline button, pager as an inline list without bullets,
    result count in muted text, sans-serif throughout.
  The same library ships in image_long_description, rammer_jammer_panorammer
  and responsive_photo_gallery; only the first module's form alter attaches
  it, so it never runs twice.

- DAM image pop-up: choosing a second image in a one-image picker no longer leaves the first image outlined. The "Use field cardinality" setting shows round buttons for one-image pickers, and the browser clears these without telling the page. The outlines now follow every button's real state. The pop-up also works out the picker's limit from more places, including a `meck_dam_cardinality` value added to the pop-up address. The form shows the result in `data-meck-dam-cardinality-resolved` and `data-meck-dam-cardinality-source`.
- DAM image pop-up: the horizontal scrollbar is removed. The action bar no longer uses negative side margins, the grid columns can shrink below 9rem, and nothing in the pop-up can be wider than the pop-up.

### Upgrade

- `drush cr` only (rebuilds the container for the new service and the
  router). No schema or config change, no `drush updb`.
- The new form alter hook and `dam_browser` library are also picked up by
  `drush cr`. Block forms already open in Layout Builder keep the old pop-up
  context; close and reopen "Configure block" after the cache clear.

## 1.1.0 (Oct. 23, 2026)

### Added

- **DAM image picker** in the block form, the same one the Responsive Photo
  Gallery block uses (1.2.0): **Add media** opens the
  `meck_dam_image_modal_browser` entity browser (DAM Images view, button
  **Select image**) in a dialog over the Layout Builder sidebar. The picked
  image shows as one row with a thumbnail, its name and **Remove** (named
  "Remove <image name>"); picking another image replaces it. A live status
  line says "1 image selected." or why an image was not added.
- Fallbacks: when Entity Browser is off, the browser or its view is missing
  or disabled, or the setting below is "Media Library", the block keeps the
  Media Library picker (and the autocomplete field without
  `media_library_form_element`).
- Settings page `/admin/config/media/image-long-description` (permission "administer site
  configuration"): **Image picker in the block form** (`picker_browser`).
- The module ships its own copy of the picker and of the optional
  `entity_browser.browser.meck_dam_image_modal_browser` config, so it
  installs and uninstalls on its own (no dependency on
  responsive_photo_gallery or entity_browser). The update hook leaves an
  existing browser (for example from the photo gallery module) unchanged.
- Update `image_long_description_update_10101` (new
  `image_long_description.install`): creates the settings
  (`picker_browser: meck_dam_image_modal_browser`) and installs the browser
  if the site has none. Run `drush updb`.

### Changed

- Coding standards: long array lines in the builder element and data
  class split up (phpcs Drupal/DrupalPractice clean). No change in behaviour.
- Adding or removing an image no longer shows "Image is required." before
  the block is submitted; the block is still validated on **Add block** /
  **Update**.

### Unchanged

- Saved blocks keep working: the block still stores the image's media UUID
  and saved blocks open in the picker with their image. Short alternative
  text, caption and image title are unchanged.

## 1.0.3 (Oct. 23, 2026)

### Changed

- The block is listed under **Mecklenburg Components** in Layout Builder's
  "Add block" list and the block library.

## 1.0.2 (Oct. 23, 2026)

### Fixed

- The heading did not show when the title was typed only in the block's own
  **Title** field (the one Layout Builder pre-fills with the block name) and
  the component's Title field was left empty. The block rendered only its
  own Title field, so the H2 was missing. Now an empty Title field uses the
  block Title, at the chosen heading level and style. This is read at render
  time, so blocks saved with older versions get their heading without being
  re-saved and no update hook is needed.
- New **No heading (the page title already says it)** checkbox, for blocks
  that should have no heading at all.
- Checking the core **Display title** box no longer prints the title twice:
  the Title becomes the component heading and the core title stays hidden.
- The Layout Builder preview has an editor note when the block Title is used
  as the heading.

## 1.0.1 (Oct. 23, 2026)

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

## 1.0.0 (Oct. 23, 2026)

- First release: "Image with long description" Layout Builder block and
  SDC component `image_long_description:image-long-description`.
- One image (Acquia DAM/Widen or core media, picked in the Media Library)
  with optional short alt text override, image title, caption and
  footnote. A long description in a native `<details>` panel with an
  editable button label, an "open on page load" option and an optional
  data table typed as `cell | cell` lines (real `<caption>`, column and row
  headers, number columns right-aligned).
- Acquia DAM embed mode ("Download and sync assets" off): images come from
  the Widen CDN (`acquia-dam://` / embed.widencdn.net) with a srcset, alt
  text fallback chain (block override, DAM alt, media alt, media name), and
  broken or deleted sources are skipped and logged while the description
  still shows.
- Shared title settings (HeadingSettingsTrait): Title, Heading level H1-H6,
  Display heading style, Highlight color, Text align center, with config
  schema. Background (`colors.bgColor`) and accent (`colors.primaryColor`)
  use the meck theme colors.
- No JavaScript, no fields, no entity or media types. Example content only.
- Tested on Drupal 10.6 and 11.4 (Olivero, Claro), with 0 axe violations.
