# Changelog

## 1.2.13 – Dec. 17, 2026

- Drupal Canvas can offer this block (its settings are fully described). No change to pages.

## 1.2.12 – Nov. 14, 2026

- The component CSS has no County 2020 palette colors. The shared media
  browser/picker CSS (`dam-browser.css`, `dam-picker.css`) is left as it is
  on purpose (same files in several modules), so the CSS is unchanged.
- Update `rammer_jammer_panorammer_update_10105` turns on MeckNC Colors.
  Requires `meck_component_base (>=1.4.2)` and `meck_colors (>=1.0.2)`.

## 1.2.11 – Nov. 13, 2026

- **Watch how to update this component.** The Layout Builder configure form
  now calls `HowtoVideo::addToForm()`, so a **Watch how to update this
  component** button sits at the top of the form (above Title). It opens the
  shared accessible player from `meck_component_base` (captions on by
  default, transcript, Close and Esc). The button is a plain
  `type="button"`: it never submits, rebuilds or autosaves the form and
  stores no config.
- Ships the how-to video in this module: `howto/rammer_jammer_panorammer.mp4` (2:29),
  `howto/rammer_jammer_panorammer.vtt` captions and `howto/rammer_jammer_panorammer.txt` transcript.
- No stored data or config changes; no update hook. Still depends on
  `meck_component_base` (heading library rules unchanged).

## 1.2.10 – Nov. 12, 2026

- "Accessible label (optional)" is now the shared "Alternative text" choice (`meck_component_base` AltText) with two options, Use the image's own alt text / Write alt text for this block only. There is no Decorative because the 360° viewer is interactive. New key alt_mode; update hook `rammer_jammer_panorammer_post_update_alt_text` sets "Write…" where a label was written and "Use the image's own…" otherwise, so the output is the same.
- Field formatters are unchanged (they have no alt setting).
- Depends on `meck_component_base:meck_component_base (>=1.4.0)`.

## 1.2.9 – Nov. 12, 2026

- Headings use the shared heading API in `meck_component_base` 1.2.0: the shared `HeadingSettingsTrait` and `Heading` class replace this module's copy of `HeadingSettingsTrait`, its `heading` component and its `heading_fallback` library and `css/heading-fallback.css` (the shared zero-specificity `meck_component_base/heading` library is attached instead).
- Settings use the six shared keys (`heading`, `heading_level`, `heading_display`, `heading_highlight`, `heading_center`, `heading_none`) instead of the nested `heading` mapping.
- The block form shows the shared "Title and intro" group: Title (optional), Heading level H1–H6, Display heading style (now also "Hidden (screen readers only)"), Highlight, Text align center and No heading, with the shared help text.
- "No heading" now always means no heading.
- Update hooks `rammer_jammer_panorammer_update_10104`, `rammer_jammer_panorammer_post_update_shared_heading_api`: install `meck_component_base` and move saved settings onto the shared keys, so existing pages keep the same heading text, level and classes.
- Depends on `meck_component_base:meck_component_base (>=1.3.0)`.
- "Aspect ratio" is a list: 16:9 (the default), 2:1 (shows a full 360° image) and 4:3. A different value saved before stays as its own option.
- Panorama image style, preview image style, the angles of view and the vertical offset are in a closed "Advanced" group inside Viewer settings, with the same defaults. Saved values keep the same keys, so no update is needed.
- Block Title uses the shared `Heading::adminLabelField()`, which also hides the core "Display title" checkbox.

## 1.2.8 – Nov. 11, 2026

Admin usability fixes (Layout Builder block forms).

- Block is listed as **360° panorama viewer** in the block library (placed blocks keep their own labels).
- New update hook `rammer_jammer_panorammer_update_10103` creates the **Panorama 360 (4096 wide)** image style (`panorammer_4096`, scale to 4096 px wide, no upscale) when it is missing. An existing style is left alone. New installs still get it from `config/optional`.
- Block form: core Title is **Admin label (editors only)**; the heading section is **Title and intro**; "No heading" wording matches the other components.

## 1.2.7 (Nov. 9, 2026)

### Changed

- **The block form only offers the DAM image browser.** The per-block Image
  source radios and the Media Library picker, opener, and element are gone.
  Saving a block drops a leftover `image_source` key. Media already stored
  on the block, including a core Image file, still renders.
- **Embed-mode Acquia DAM images are accepted.** The panorama URL comes from
  Acquia DAM's `acquia-dam://` stream wrapper, or the asset's original embed
  metadata when that URL is empty. A JPEG rendition at 4096×2048 is
  preferred (WebGL texture limit on many phones); the original embed URL is
  the fallback. Pannellum requests it with `crossOrigin: anonymous`. A
  downloaded local file is still used when the media type syncs assets.

## 1.2.6 (Nov. 9, 2026)

### Fixed

- **Choosing Media Library or DAM in the block form now shows that picker.**
  The radios no longer use AJAX. In Layout Builder the clicked radio is the
  triggering element, so the old callback looked for the picker under
  `image_source/<choice>` and replaced the picker with an empty response.
  Site default, DAM, and Media Library are all rendered, and `#states` shows
  the one that matches the selected radio. The site-wide default is still
  the DAM browser.

## 1.2.5 (Nov. 9, 2026)

### Fixed

- **Configuring an existing Layout Builder block no longer returns a 500.**
  The block form was calling `getValue()` on the SubformState Drupal creates
  before the settings element has `#parents`. That throws. The chosen Image
  source is now read from the complete form's submitted input
  (`settings[image_source]`), then from the saved block configuration.
  Blocks saved before 1.2.4 have no `image_source` key and still open on
  Site default. Switching Image source still rebuilds the picker.

## 1.2.4 (Nov. 9, 2026)

### Added

- **Per-block image source.** The block form has **Image source**: Site
  default, DAM images, or Media Library (upload or pick). New and existing
  blocks stay on Site default, which still uses
  `picker_browser: meck_dam_image_modal_browser`. There is no update hook
  and the install default is unchanged. A site that set the admin picker to
  Media Library is still honored by Site default.
- **Upload from Media Library.** Choosing Media Library opens core's Media
  Library dialog (no `media_library_form_element` module). The dialog's
  **Add file** form is core's, for the Image media type when that type
  exists. Saving it creates a reusable Image media item and selects it on
  the block. The editor needs `view media` to open the library and
  `create image media` to see Add file. Local-file validation is unchanged:
  DAM embed-mode items are still refused.

## 1.2.3 (Nov. 1, 2026)

### Fixed

- **The DAM image picker still listed PDFs when the DAM Images view is a
  remote Acquia DAM view.** On the County site, `acquia_dam_asset_entity_browser`
  is based on `acquia_dam_assets`: its rows come from the Acquia DAM search
  API, not the media table. 1.2.2 only filtered views on `media_field_data`,
  so it skipped this view and the pop-up listed every asset ("Displaying
  1 - 12 of 10000"). Now, inside the `meck_dam_image_modal_browser` pop-up
  only, `rammer_jammer_panorammer_views_pre_execute()` → `DamBrowserPicker::alterRemoteQuery()`
  adds the allowed types to the DAM search itself, the same way acquia_dam's
  own "File type" contextual filter does: `$query->addWhere()` with the media
  source's `asset_search_key` and `asset_search_value` (for Acquia DAM: Image,
  `ft` and `image`). acquia_dam sends it as `ft:(image)`, so the DAM returns
  images only and the count is the image count. The view needs no change:
  the condition is added at run time, with or without the File type
  contextual filter.
- **Picks from the remote view are checked by asset type.** There a row is
  `media:<DAM asset id>` (a UUID), which 1.2.2 refused as "not a media item".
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
- Safety net: `rammer_jammer_panorammer_views_post_execute()` →
  `DamBrowserPicker::pruneRemoteResults()` drops any row the DAM returns that
  is not an allowed type. The pager count is not changed.
- In this pop-up only, the remote view's results cache is turned off. Views
  keys cached results by SQL query, which a remote view doesn't have, so a
  cached list could leak between browsers. acquia_dam's own views use no
  cache for the same reason.

### Notes

- Views on `media_field_data` (local media) are filtered as in 1.2.2.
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

## 1.2.2 (Nov. 1, 2026)

### Changed

- **The DAM image picker lists images only.** The "Add media" pop-up
  (`meck_dam_image_modal_browser`) no longer lists PDFs, documents or other
  non-image DAM assets. The filter is added on the server by
  `rammer_jammer_panorammer_views_pre_view()` → `DamBrowserPicker::filterBrowserView()`, only
  while that pop-up is open (its own route, or Views AJAX paging from it).
  The shared view, other entity browsers and the Media Library are
  unchanged, so the Document list and Project status tracker document
  pickers (both Media Library) still show PDFs.
- **The list follows the field.** The `bundles` option of
  `DamBrowserPicker::element()` is now passed to the pop-up in the widget
  context (`meck_dam_bundles`), server side only. Empty means every image
  media type (`DamBrowserPicker::imageMediaTypeIds()`). This block passes
  only image media types with a local image file (`localImageMediaTypes()`: core Image, or Acquia DAM: Image with "Download and sync assets" on). In DAM embed mode, DAM images are no longer listed; before, they were listed but refused when the block was saved.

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

## 1.2.1 (Oct. 26, 2026)

### Fixed

- **Image picker in the Layout Builder sidebar.** After the panorama image
  was picked, the selection table (header "Image | Details", thumbnail with an
  empty cell under it) was wider than the Configure block tray: the name and
  **Remove** were cut off and the field scrolled sideways. One image is now a
  small card: thumbnail, then the name (wraps at any character), then
  **Remove**; side by side in a wide form. No header row, no empty cell, no
  horizontal scroll. The tray's style reset (`#drupal-off-canvas-wrapper`,
  `all: revert`) undid the class-only picker styles, so the rules are also
  written with that ID. Saved values and the form value structure are
  unchanged.
- **"Add media" pop-up was almost unstyled** (serif text, bare "Select image"
  button, fieldset legend through its border, plain error messages): Entity
  Browser rendered it in the front-end theme. New route subscriber
  `Drupal\rammer_jammer_panorammer\Routing\DamBrowserRouteSubscriber` (service
  `rammer_jammer_panorammer.dam_browser_route_subscriber`) marks the route
  `entity_browser.meck_dam_image_modal_browser` as an admin route, so it uses
  Gin/Claro for editors with "View the administration theme". Same subscriber
  as image_long_description 1.1.1 and the other Mecklenburg picker modules;
  each only sets the option to TRUE, so any combination of them is safe. Does
  nothing when Entity Browser or the browser is missing.
- **Dialog title and close button.** The Layout Builder page uses the
  front-end theme, which does not style jQuery UI dialogs: the title "Add
  media" did not show and the close button showed a broken glyph. The dialog
  around this browser now has a visible title, a 44 x 44 px close button with
  a text "×" (its name stays "Close") and a visible focus outline. Scoped with
  `:has()` to this browser's iframe.

- **DAM image pop-up results (with Widen connected).** The results were a
  rough grid with uneven heights and overlapping captions, the checkboxes were
  moved off-screen by the theme, only the file name selected an image, there
  was no visible selected state, the first image could open already checked,
  "Select image" was a grey button over the thumbnails, and the filters,
  Apply and pager were unstyled with serif labels. New library
  `rammer_jammer_panorammer/dam_browser` (`css/dam-browser.css`, `js/dam-browser.js`), attached
  only to the form `entity_browser_meck_dam_image_modal_browser_form` by
  `rammer_jammer_panorammer_form_entity_browser_meck_dam_image_modal_browser_form_alter()`; every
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

- `drush cr` only (new service and router rebuild). No schema or config
  change, no `drush updb`.
- The new form alter hook and `dam_browser` library are also picked up by
  `drush cr`. Block forms already open in Layout Builder keep the old pop-up
  context; close and reopen "Configure block" after the cache clear.

## 1.2.0 (Oct. 23, 2026)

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
- Settings page `/admin/config/media/rammer-jammer-panorammer` (permission "administer site
  configuration"): **Image picker in the block form** (`picker_browser`).
- The module ships its own copy of the picker and of the optional
  `entity_browser.browser.meck_dam_image_modal_browser` config, so it
  installs and uninstalls on its own (no dependency on
  responsive_photo_gallery or entity_browser). The update hook leaves an
  existing browser (for example from the photo gallery module) unchanged.
- Update `rammer_jammer_panorammer_update_10102`: creates the settings
  (`picker_browser: meck_dam_image_modal_browser`) and installs the browser
  if the site has none. Run `drush updb`.

### Unchanged

- Saved blocks keep working: the block still stores `media_uuid`, and saved
  panoramas open in the picker with their image. Only media with a local
  image file can be used (core Image, or DAM images with "Download and sync
  assets"); other picks are refused with a message in the picker.

## 1.1.2 (Oct. 23, 2026)

### Changed

- The block is listed under **Mecklenburg Components** in Layout Builder's
  "Add block" list and the block library.

## 1.1.1 (Oct. 23, 2026)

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
- The core **Display title** box is now always switched off on save (before,
  it stayed on when the heading Title was empty).
- New blocks start with the core title hidden (`label_display: '0'`), like the
  other components.

## 1.1.0 (Oct. 23, 2026)

- Added: **Title and heading** settings on the block and on both field
  formatters (image and media), matching the meck theme (subheading /
  image-text): **Title** (optional; empty = no heading), **Heading level**
  (H1–H6, default H2), **Display heading style** (H1–H6 or "Same as heading
  level"), **Highlight** (meck colors or None) and **Text align center**.
  Markup: `<hN class="rammer-jammer-panorammer-title meckco-heading-M
  meckco-highlight <color> meckco-heading-text-align--center">`. Formatters
  print the heading once, above the first panorama.
- Added: minimal fallback CSS for the meck heading classes when the meck
  theme is not the active theme.
- Added: update 10101. Existing blocks and formatters get empty heading
  settings (no visual change); a block whose core title was displayed gets
  that text as an H2 heading and the core title is hidden. Covers the block
  layout, view displays and Layout Builder defaults and overrides.
- Changed: the viewer's accessible label (alt / "Accessible label") is
  unchanged and separate from the heading.

## 1.0.0 (Oct. 22, 2026)

- Initial release.
