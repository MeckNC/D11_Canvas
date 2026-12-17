# Changelog

## 1.7.4 – Dec. 17, 2026

- Drupal Canvas can offer this block (its settings are fully described). No change to pages.

## 1.7.3 – Dec. 15, 2026

- Collection covers and cropped gallery photos keep the image's focal point in view.

## 1.7.2 – Dec. 14, 2026

- Speed: photos from Acquia DAM (Widen) were downloaded as full-size originals (often 4,000+ px)
  wherever they appeared, because Widen ignores `w=`, `h=` and `crop=` on `/original/` URLs. Tiles,
  gallery images, the viewer and its thumbnails now use Widen's resizable `/jpeg/` rendition
  (`/png/` for PNGs) at quality 80, sized by the gallery image styles. The original is used only
  for "Download full size" and Zoom.
- Photo viewer: thumbnails in the strip lazy-load as it scrolls, and only the photo itself keeps the
  viewer busy (it used to wait for every thumbnail). Once a photo is in, the previous and next
  photos load in the background.

## 1.7.1 – Dec. 14, 2026

- Photo collection grid (Mike, Dec. 14): tile titles use the Meck heading 5 style and section
  headings the Meck heading style of their level (`meckco-heading-N`).
- A collection with no photos to show gets no tile, for editors too; layout editors see one note
  above the grid naming the collections left out and why (not read yet, gone from the DAM, nothing
  released).
- Photo viewer (gallery and grid): a progress ring and "Loading photos: n of N" while the photo
  and, in a collection, its thumbnails download; Previous, Next, the thumbnails, Zoom and Download
  stay inactive (`aria-disabled`, still focusable) until they're in, or for 30 seconds at most.
  Close and Esc always work. The ring stops spinning when reduced motion is on.
- Zoom: click the photo (or "Zoom in") to see it at 2.5 times, from its full-size file; drag,
  scroll or use the arrow keys to move around; click, "Zoom out" or Esc to go back.
- New Photo collection grids offer "Download full size" in the viewer by default.

## 1.7.0 – Dec. 14, 2026

- New Layout Builder block "Photo collection grid" (Mike, Dec. 14), to replace embedded Widen
  portal iframes such as the photos site's "Latest Photo Collections" (portal f7exihds). Editors
  add 1 to 30 Acquia DAM collections with the same collection picker as the gallery, each with an
  optional tile title, cover image (Meck media picker, Acquia DAM first; default: the collection's
  first photo) and section heading. Visitors see a grid of tiles (cover, title, photo count); a
  tile opens the collection in the gallery's photo viewer with previous/next, a thumbnail strip,
  alt text and credits from the DAM, and an address (`#<grid>-<collection>[-<photo>]`) that opens
  the same photo when shared.
- Reads only the site's copy of each collection (Meck DAM Collections), never Acquia DAM while a
  page is shown. Saving the block marks each collection as used and reads any the site has not
  copied yet, so cron and the DAM webhooks keep it fresh.
- Accessibility: tiles are buttons named by their title and photo count; the viewer is a modal
  dialog (focus kept inside, Esc closes and returns to the tile, arrow keys change photos);
  targets at least 44px; reduced motion and forced colors respected; covers are decorative
  (`alt=""`), viewer photos use the DAM alt text. Covers load lazily; viewer photos load only when
  a collection is opened. Without JavaScript each tile lists links to its photos.
- Layout editors see a note on a tile whose collection has not been read yet, is no longer in the
  DAM or has no released photos; visitors don't see those tiles.
- The gallery's photo viewer script is now shared (`Drupal.responsivePhotoGallery.createLightbox`);
  galleries behave as before.

## 1.6.0 – Dec. 12, 2026

- Photos from an Acquia DAM collection (Mike, Dec. 12). "Photos": pick photos one by one (as
  before; every saved gallery stays this way and renders unchanged) or pick an Acquia DAM
  collection that the gallery follows (Meck DAM Collections 1.0.0). Released, not expired images
  only, served from the Widen CDN at the gallery's sizes; alt text from the DAM Alt Text field
  (else Description), credit from Credit or Photographer; files that are not images are skipped.
  The photos picked before switching are kept, so switching back restores them.

## 1.5.1 – Dec. 10, 2026

- Editoria11y: each thumbnail link is named by `aria-label` ("View larger photo N of M: alt text") instead of a visually hidden span.
- The overlay's empty placeholder image is `role="presentation"` while closed; the script removes the role when it sets the photo's alt text and restores it on close.

## 1.5.0 – Dec. 9, 2026

- Width (Mike, Dec. 9): new "Width in the column" (100%, the default; 75%; 67%; 50%) and "Place the
  block" (Left, Middle, Right) settings, the same as the Meck Text block (meck_component_base
  `BlockWidth`). Saved galleries keep filling their column.

## 1.4.7 – Dec. 3, 2026

- A picked photo's alt text field shows its Widen description (or the media item's alt text) instead of being empty. Left unchanged it is saved empty, so the photo keeps following its source; changed, it is this gallery's own alt text.

## 1.4.6 – Nov. 21, 2026

- Use the shared Meck DAM image picker whenever core Media Library and
  meck_component_base's picker are available, including on sites with
  `picker_browser: meck_dam_image_modal_browser`. Fall back to autocomplete.
- Retire the picker selector in gallery settings. Keep the stored setting
  and schema for compatibility. Saved galleries require no migration.
- Requires meck_component_base 1.5.10 or newer.

## 1.4.5 – Nov. 21, 2026

The shared Meck DAM image picker (Mike, Nov. 21, 2026, 7:39 AM ET: "switch the
Responsive Photo Gallery's image selection from core media_library to the shared
Meck DAM image picker, the way the other DAM image components use it").

- Without the DAM entity browser, the block form picks images with the shared
  picker from meck_component_base (`'#type' => 'meck_media_picker'` made the DAM
  image picker with `MediaPicker::damImage()`), one per photo, like
  meck_hero_search, image_long_description and the other DAM image components.
  Before 1.4.5 this was the `media_library_form_element` picker (or, without that
  contrib module, the autocomplete field).
  - "Choose image" opens the Media Library on the Acquia DAM image tab: only the
    DAM image types on a site that has them, every image type otherwise.
  - Focus returns to the picker button when the dialog closes
    (meck_component_base/media_picker).
  - "Add another image" adds a picker row and moves focus to its "Choose image".
    Rows are ordered by drag and drop or "Show row weights", as before.
  - Each photo keeps the same alt text, caption and credit fields, and the same
    alt rule: `GalleryBuilder::mediaAltOrNull()` (a DAM image's description only).
- Unchanged: the DAM entity browser picker (`picker_browser`, used first when it
  is available), the autocomplete fallback, every other form field, the front
  end, and the saved values (`media_uuids` in order and one alt, caption and
  credit line per photo). A saved photo of any media type is still shown and
  kept. No config schema change, no update hook.
- Requires meck_component_base 1.5.10 (`>=1.5.10`).
- New kernel test `SharedPickerSavedGalleryTest`.

## 1.4.4 – Nov. 17, 2026

DAM alt text follow-up (Mike chose A2: "fix the 9 components and the photo gallery to never use
the image name as alt text"; brief dam-alt-followup, Jarvis 4:11 PM ET).

- Image alt text comes from the shared `AltText::mediaAlt()` (meck_component_base 1.5.6): an
  Acquia DAM image uses its DAM description only; other images their own image alt. Never
  the media name, title or file name. `GalleryBuilder` no longer falls back to the image alt
  copied from the title, the thumbnail alt, or the media name.
- No description: the alt is empty, so the existing "write alt text or choose Decorative"
  validation applies. Saved blocks and typed alt text are unchanged; no new update hooks.
- `GalleryBuilder::mediaAltOrNull()` (the picker and block form's "own alt") is
  `AltText::mediaAlt()`, NULL when empty, so a DAM photo with no description needs alt text
  typed in the gallery block (existing required-alt validation). Rendered photos no longer
  fall back to the file name (or "Photo N") in `GalleryBuilder` or the Responsive photo
  gallery image field formatter; a missing alt is logged as before.
- Picker and block form wording: "Leave empty to use the Widen description: …" and "No alt
  text: this photo has no description in Widen. Add alt text here, or a description in
  Widen." Captions (name/title options) are unchanged.
- Requires meck_component_base 1.5.6 (`>=1.5.6`).

## 1.4.3 – Nov. 15, 2026

Muted gray (Mike approved; brief drewb-muted-gray-29-modules, Jarvis 9:17 PM ET).

- Muted text uses MeckNC Colors County 2020 Dark Grey #5d594d instead of the off-palette
  #565c65 (root `--meck-block-muted` reset and `var(--meck-block-muted, …)` fallbacks).
  7.0:1 on white (was 6.7:1); #5d594d is darker, so every light background gains contrast.
  Muted text on the 7 mid-tone tints keeps #3d4551 from meck_component_base.
- Unchanged on purpose: the gray accent option's hover color (`--rpg-accent-hover`), the lightbox button border and the disabled button's 2px inset ring stay #565c65 (not muted text).
- No update hook, no config change. Install: replace the module folder, then `drush cr`.

## 1.4.2 – Nov. 15, 2026

Hardcoded gray text now uses --meck-block-muted.

- Tints follow-up 2 (Checker, 2:35 PM ET): disabled control text that was a literal #565c65 now uses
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

- The accent color picker keeps its three theme names and adds every visible
  palette color that reaches 4.5:1 on white (it fills buttons under white
  text); a palette pick is saved as its ref and printed only as an inline
  --meck-block-accent (class rpg--theme-block; hover darkened).
- Saved purple/teal/black render exactly as before.
- The root .rpg resets the block roles; the default purple/teal (accent,
  photo count icon, featured-thumbnail ring and "Now showing" badge) follow
  a .meck-colors--{group} section.
- Small labels use --meck-type-small-size (fallback unchanged).
- Requires `meck_component_base (>=1.5.0)`. Install: replace the module
  folder, then `drush updb -y` and `drush cr`. No update hook, no config
  change; saved blocks render as before.

## 1.3.9 – Nov. 14, 2026

- **Theme** (purple, teal, logo blue) uses the MeckNC Colors swatch picker;
  a picked ref is saved as the same theme key. Saved values stay theme class
  names, so the markup is unchanged.
- County 2020 colors in the CSS are written as `var(--meck-county-2020-*,
  #hex)`, so a color changed on the MeckNC Colors page reaches this
  component; the fallback hex keeps today's look when the token CSS is
  missing.
- Update `responsive_photo_gallery_update_10107` turns on MeckNC Colors.
  Requires `meck_component_base (>=1.4.2)` and `meck_colors (>=1.0.2)`.

## 1.3.8 – Nov. 13, 2026

- **"Show row weights" is now a clear button on any tray.** On the IDE's white
  Gin Layout Builder tray (gin_lb), the 1.3.7 style (white chip, 1 px border,
  underlined dark blue text) did load, but white on white just looked like an
  underlined link. 1.3.8 gives the DAM picker's tabledrag toggle a tinted
  fill, a 2 px #1a4d8f border, bold #0f2f57 text and no underline (11.5:1).
  Hover and focus invert it to white on #1a4d8f (8.4:1). Focus keeps the
  two-tone ring (white inside, dark blue outside). The chip is applied to the
  `<button>` only. In Claro/Gin's tabledrag markup, the button has an inner
  span that also has the class, so styling that span too drew a chip inside
  a chip. The span's icon now follows the button colour (`css/dam-picker.css`).
- The Media Library fallback's **Show media item weights** button gets the
  same look (`css/block-form.css`).
- CSS only: no form, stored data or config changes; no update hook. Still
  depends on `meck_component_base` and uses its heading library.

## 1.3.7 – Nov. 13, 2026

- **Contrast fix: "Show row weights".** The core tabledrag toggle above the
  DAM picker's photo list inherited the theme's link blue in the dark Layout
  Builder tray (about 1.8:1 reported on the IDE). It is now a white chip
  with #1a4d8f underlined text (8.4:1) on any tray; on hover and focus
  #0f2f57 on #e9eef3 (11.5:1), which also overrides the tray's light-blue
  `button.link:focus` color. Two-tone focus ring (white inside, dark blue
  outside; at least 3:1 on light and dark trays) and forced-colors support
  (`css/dam-picker.css`).
- The Media Library fallback's **Show media item weights** toggle gets the
  same chip (its #9fd1ff text failed on a light tray).
- CSS only: no form, stored data or config changes. Still depends on
  `meck_component_base` and uses its heading library.

## 1.3.6 – Nov. 13, 2026

- **Watch how to update this component.** The Layout Builder configure form
  now calls `HowtoVideo::addToForm()`, so a **Watch how to update this
  component** button sits at the top of the form (above Title). It opens the
  shared accessible player from `meck_component_base` (captions on by
  default, transcript, Close and Esc). The button is a plain
  `type="button"`: it never submits, rebuilds or autosaves the form and
  stores no config.
- Ships the how-to video in this module: `howto/responsive_photo_gallery.mp4` (2:05),
  `howto/responsive_photo_gallery.vtt` captions and `howto/responsive_photo_gallery.txt` transcript.
- No stored data or config changes; no update hook. Still depends on
  `meck_component_base` (heading library rules unchanged).

## 1.3.5 – Nov. 13, 2026

- The Media Library and autocomplete fallbacks now use a per-row alt text, caption and photo credit box for each image, the same as the DAM picker. The three “one line per image, in order” text boxes are gone.
- Typed overrides stay with their image when photos are added, removed or reordered.
- Alt text errors still link to that photo’s alt text box.
- “Button colour” in the config schema is spelled “Button color”.
- No update hook: galleries are still stored as `media_uuids` with `alts`, `captions` and `credits` as one line per image.


## 1.3.4 – Nov. 12, 2026

- Headings use the shared heading API in `meck_component_base` 1.2.0: the shared `HeadingSettingsTrait` and `Heading` class replace this module's copy of `HeadingSettingsTrait`, its `heading` component and its `heading_fallback` library and `css/heading-fallback.css` (the shared zero-specificity `meck_component_base/heading` library is attached instead).
- Settings use the six shared keys (`heading`, `heading_level`, `heading_display`, `heading_highlight`, `heading_center`, `heading_none`) instead of the nested `heading` mapping.
- The block form shows the shared "Title and intro" group: Title (optional), Heading level H1–H6, Display heading style (now also "Hidden (screen readers only)"), Highlight, Text align center and No heading, with the shared help text.
- "No heading" now always means no heading. An empty Title now uses the Admin label, as in every other component.
- Update hooks `responsive_photo_gallery_update_10106`, `responsive_photo_gallery_post_update_shared_heading_api`: install `meck_component_base` and move saved settings onto the shared keys, so existing pages keep the same heading text, level and classes.
- Depends on `meck_component_base:meck_component_base (>=1.3.0)`.
- Block Title is relabelled "Admin label (editors only)"; the core "Display title" checkbox is hidden.
- "Extra CSS classes" is shown only to site staff (people who can administer site configuration). A saved value is kept.
- "Button colour" is spelled "Button color".

## 1.3.3 (Nov. 1, 2026)

### Fixed

- **The DAM image picker still listed PDFs when the DAM Images view is a
  remote Acquia DAM view.** On the County site, `acquia_dam_asset_entity_browser`
  is based on `acquia_dam_assets`: its rows come from the Acquia DAM search
  API, not the media table. 1.3.2 only filtered views on `media_field_data`,
  so it skipped this view and the pop-up listed every asset ("Displaying
  1 - 12 of 10000"). Now, inside the `meck_dam_image_modal_browser` pop-up
  only, `responsive_photo_gallery_views_pre_execute()` → `DamBrowserPicker::alterRemoteQuery()`
  adds the allowed types to the DAM search itself, the same way acquia_dam's
  own "File type" contextual filter does: `$query->addWhere()` with the media
  source's `asset_search_key` and `asset_search_value` (for Acquia DAM: Image,
  `ft` and `image`). acquia_dam sends it as `ft:(image)`, so the DAM returns
  images only and the count is the image count. The view needs no change:
  the condition is added at run time, with or without the File type
  contextual filter.
- **Picks from the remote view are checked by asset type.** There a row is
  `media:<DAM asset id>` (a UUID), which 1.3.2 refused as "not a media item".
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
- Safety net: `responsive_photo_gallery_views_post_execute()` →
  `DamBrowserPicker::pruneRemoteResults()` drops any row the DAM returns that
  is not an allowed type. The pager count is not changed.
- In this pop-up only, the remote view's results cache is turned off. Views
  keys cached results by SQL query, which a remote view doesn't have, so a
  cached list could leak between browsers. acquia_dam's own views use no
  cache for the same reason.

### Notes

- Views on `media_field_data` (local media) are filtered as in 1.3.2.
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

## 1.3.2 (Nov. 1, 2026)

### Changed

- **The DAM image picker lists images only.** The "Add media" pop-up
  (`meck_dam_image_modal_browser`) no longer lists PDFs, documents or other
  non-image DAM assets. The filter is added on the server by
  `responsive_photo_gallery_views_pre_view()` → `DamBrowserPicker::filterBrowserView()`, only
  while that pop-up is open (its own route, or Views AJAX paging from it).
  The shared view, other entity browsers and the Media Library are
  unchanged, so the Document list and Project status tracker document
  pickers (both Media Library) still show PDFs.
- **The list follows the field.** The `bundles` option of
  `DamBrowserPicker::element()` is now passed to the pop-up in the widget
  context (`meck_dam_bundles`), server side only. Empty means every image
  media type (`DamBrowserPicker::imageMediaTypeIds()`). This block passes
  the image types the gallery accepts (`allowedMediaTypes()`: the "Which media types galleries accept" setting, else every image media type).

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

## 1.3.1 (Oct. 27, 2026)

### Changed

- **Poppy red is now an accent only.** On the meck theme the overlay's
  Close, Previous and Next buttons had red text on white, and turned solid
  red (`#d93838`) behind white text on hover. They are now dark text
  (`#1b1b1b`) on white (17.2:1), light gray on hover (13.1:1), with a thin
  poppy red (`#ef3e3d`) bar under them as the brand accent.
- Buttons use the site classes: `usa-button usa-button--secondary` (Previous,
  Next, Close; was `usa-button--secondary_dark_bg`) and
  `usa-button usa-button--outline` (carousel Pause, Download). The gallery
  sets their colours itself, so the meck red `--secondary` fill never shows.
  Carousel Previous/Next keep the gallery button colour (Purple, Teal or
  Black).
- Corners: buttons, numbered slide buttons and the overlay are 12px (were
  4px, 8px or round).
- Checked with no red background found: captions, credits, the photo count,
  the "Photo 1 of 10" counter, numbered slide buttons (active and not), the
  "Showing" thumbnail label, the missing-alt badge and editor note, and the
  block form and DAM picker styles. The heading highlight's poppy red option
  is a bar beside the heading, not behind it, and is unchanged.

No database update is needed; clear caches after installing.

## 1.3.0 (Oct. 27, 2026)

### Added

- **Featured (large photo with thumbnails)** layout (`featured_strip`): a
  large stage photo with a row of thumbnail buttons (`aria-pressed`, a
  non-colour selected cue, and a status message).
- **Download full-size** link in the overlay, **on by default** for new
  blocks and (via `responsive_photo_gallery_update_10105`) for existing
  blocks and formatters. Its accessible name includes the file type, size and
  photo.
- **Photo credits** setting: under the photo and in the overlay, only in the
  overlay, or don't show. Credits fill in from Widen **Credit** /
  **Photographer** metadata; each photo has a **Photo credit** override.
- **Corner style** setting (Rounded 12px, default, or Square).
- Photo count ("12 photos"), keyboard and swipe tips in the overlay, and
  Prev/Next buttons that show the caption of the photo they go to.
- Layout picker shown as picture cards (radio buttons, arrow keys work).

### Changed

- **Alt text is now required.** The block form won't save until every photo
  (Media Library and Widen) has alt text, from the media item or the
  override. Each missing photo gets an error linked to its alt text box, plus
  a summary. The "Photos without alt text" setting is removed. Blocks saved
  before 1.3.0 keep the front-end fallback (media name plus a log warning)
  until they are edited.
- The pre-1.3 featured layout is kept, renamed **Big first tile** (value
  `featured`, so existing galleries look the same).
- Overlay restyled to match YouTube gallery 1.4.0; the counter reads
  "Photo N of M".

### Upgrade

- Upload, then `drush updb -y` (runs update 10105, which sets the new
  defaults on Layout Builder blocks, defaults and overrides, and on formatter
  displays), then `drush cr`.

## 1.2.2 (Oct. 26, 2026)

### Fixed

- **Image picker in the Layout Builder sidebar.** The selected-images table
  was wider than the Configure block tray (names and **Remove** cut off,
  sideways scrolling). In the tray each row's cells now stack (drag handle and
  thumbnail, then name, alt/caption overrides and **Remove**), the header row
  is visually hidden but kept for screen readers, and empty cells are hidden.
  Drag-to-reorder and "Show row weights" still work. Wide forms unchanged.
- **"Add media" pop-up was almost unstyled** (serif text, bare "Select image"
  button, fieldset legend through its border, plain error messages): Entity
  Browser rendered it in the front-end theme. New route subscriber
  `Drupal\responsive_photo_gallery\Routing\DamBrowserRouteSubscriber` (service
  `responsive_photo_gallery.dam_browser_route_subscriber`) marks the route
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
  `responsive_photo_gallery/dam_browser` (`css/dam-browser.css`, `js/dam-browser.js`), attached
  only to the form `entity_browser_meck_dam_image_modal_browser_form` by
  `responsive_photo_gallery_form_entity_browser_meck_dam_image_modal_browser_form_alter()`; every
  rule is scoped to `form.meck-dam-browser` and works in any theme:
  - Cards in a `repeat(auto-fill, minmax(9rem, 1fr))` grid; 4:3 thumbnail box
    (`object-fit: contain`, light background), file name wrapping below.
  - Clicking anywhere on a card toggles its real checkbox, which is visible
    in the corner and stays in the tab order (Space or Enter toggles; links
    inside cards are taken out of the tab order). Focus shows a 3 px blue
    ring around the card; selected cards get a 3 px navy (#211746) edge, a
    tint and a check badge (not colour alone). Forced-colours mode supported.
  - Several cards can be selected: the gallery allows unlimited images. The picker passes its cardinality to the pop-up as Entity Browser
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

## 1.2.1 (Oct. 23, 2026)

### Fixed

- The gallery title showed twice in heading lists (WAVE, ANDI,
  HeadingsMap): the closed lightbox `<dialog>` had its own `<h2>` with the
  same text. The lightbox title is now a paragraph that still names the
  dialog (`aria-labelledby`), so the page has exactly one heading per
  gallery, also when the lightbox is open.
- A block with the core **Display title** checked no longer prints the core
  title next to the gallery heading. As in the other Mecklenburg
  components, the block Title becomes the gallery heading when the heading
  Title is empty, and the core title is hidden (also for saved or imported
  blocks, via `hook_preprocess_block()`). New blocks default to a hidden
  core title.
- Update `responsive_photo_gallery_update_10104`: saves that rule on
  existing blocks (block layout, Layout Builder defaults and overrides).
  Only blocks with **Display title** checked change. Run `drush updb`.
- Image picker: the **Add media** button was core's off-canvas grey
  (#f5f5f5 on #777, 4.3:1); it now matches **Remove** (white on #595959,
  7:1).
- Image picker: "… was not added: only image media can be used here." is
  now said in the picker's live status line instead of a page message (in
  the sidebar that message added a second `contentinfo` landmark).

### Tests

- `tools/heading-once.mjs` with `test-fixtures/scripts/heading-once.php`:
  every title state prints its title as exactly one heading (DOM and
  accessibility tree) and the open lightbox adds none.

## 1.2.0 (Oct. 23, 2026)

### Added

- **DAM image picker** in the block: the same DAM Images entity browser
  as the site's RJSF components, in a modal (`rjsf_modal` only works inside
  RJSF). Multi-select, drag or weight reorder, **Remove** per image, and
  per-image **Alt text override** and **Caption override** fields. A live
  status ("4 images selected.") and the missing-alt warning are kept.
- Optional config `entity_browser.browser.meck_dam_image_modal_browser`
  (needs Entity Browser and the `acquia_dam_asset_entity_browser` view).
- Update `responsive_photo_gallery_update_10103`: creates that browser on
  existing sites, copying the widgets from `rjsf_dam_image_browser`, and
  copies its access permission to the same roles. Run `drush updb`.
- **Image picker in the block form** setting (DAM browser or Media Library).
- Block setting `alts`: alt text overrides, one line per image (also as a
  textarea in Media Library mode).

### Changed

- Block category is now **Mecklenburg Components** (was Media).
- Falls back to the Media Library picker (then autocomplete) when Entity
  Browser, the browser or its view is missing. Saved galleries are
  unchanged.

## 1.1.0 (Oct. 23, 2026)

### Added

- **Title and heading** settings on the block and on both field formatters
  (image and media), matching the meck theme (subheading / image-text):
  **Title** (optional; empty = no heading), **Heading level** (H1–H6, default
  H2), **Display heading style** (H1–H6 or "Same as heading level"),
  **Highlight** (meck colors or None) and **Text align center**. Markup:
  `<hN class="responsive-photo-gallery-title meckco-heading-M
  meckco-highlight <color> meckco-heading-text-align--center">`. The title
  also names the gallery, carousel and lightbox for screen readers (block:
  instead of the block label; formatters: when "Gallery name" is empty).
- Minimal fallback CSS for the meck heading classes when the meck theme is
  not the active theme.
- Update `responsive_photo_gallery_update_10102`: adds the heading settings
  to blocks and formatters (empty title, so pages look the same) and maps the
  button colour. A block whose core title was displayed gets that text as an
  H2 heading and the core title is hidden. Covers the block layout, view
  displays and Layout Builder defaults and overrides. Run `drush updb`.

### Changed

- Button colour values now use the meck theme keys: `purple` →
  `primary-color-purple` ("Purple", was "Mecklenburg purple"), `teal` →
  `primary-color-teal` ("Teal", was "Mecklenburg teal"), `neutral` →
  `text-color-black` ("Black", was "Neutral dark gray"). Colours are
  unchanged; 1.0.x values still work. CSS classes `rpg--theme-<value>` (old
  classes kept).

## 1.0.1 (Oct. 23, 2026)

### Fixed

- **Acquia DAM (Widen) images could not be picked.** The Media Library
  picker only allowed media types with a local image file, so Acquia DAM
  image types in embed mode ("Download and sync assets" off, the default)
  were left out and searches said "There are no media items matching".
  The picker now allows every image media type.
- **Acquia DAM images in embed mode now display.** Gallery images, `srcset`
  and the lightbox image load from the Widen CDN through Acquia DAM's own
  stream wrapper, with Widen resize options sized to match the image styles.
  Galleries clear their cache when Acquia DAM syncs a new asset version.
- **Broken images.** Media items whose file is missing or unreadable, or whose
  DAM asset can't be found, are left out of the gallery (or replaced by the
  thumbnail, depending on the setting) and logged with the media name. Before,
  they showed as broken images. Images that image styles can't process (for
  example SVG) use the original file.
- **Alt text is never empty.** It comes from the media alt text (Acquia DAM
  alt text or the image field) and falls back to the media name. The image
  field formatter falls back to the file name.

### Added

- A settings page at **Configuration > Media > Responsive photo gallery** to
  choose which image media types galleries accept. Default: all detected image
  types.
- Update hook `responsive_photo_gallery_update_10101` adds the settings.
  Run `drush updb` after upgrading.

## 1.0.0

- First release: grid, masonry, featured and carousel layouts, lightbox,
  Layout Builder block, media and image field formatters.
