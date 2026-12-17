# Changelog

## 1.4.7 – Dec. 17, 2026

- Drupal Canvas can offer this block (its settings are fully described). No change to pages.

## 1.4.6 – Dec. 16, 2026

- Location photos offer the small size they are shown at.

## 1.4.5 – Dec. 15, 2026

- Cropped images keep the image's focal point in view, when an editor set one.

## 1.4.4 – Dec. 14, 2026

- The Title and Map heading use the Meck heading styles (Mike, Dec. 14). The component's own heading sizes are gone, and its heading margin no longer cancels the highlight bar's space.
- The directory and map fill their column, so they take a 1-column section's full width like other Meck components. The wrapper no longer adds its own maximum width (87.5rem) and side padding (up to 4rem). No update hook: run `drush cr`.

## 1.4.3 – Dec. 12, 2026

- Fix: the "Print Listings" button opened no print window in 1.4.1 and 1.4.2. Its script still looked for the `<h1>` that 1.4.1 removed. No update hook: run `drush cr`.

## 1.4.2 – Dec. 12, 2026

- The print button now says "Print Listings" and no longer mentions PDFs, on the page and in the block form. It still prints every location that matches the visitor's search and category. No update hook: run `drush cr`.

## 1.4.1 – Dec. 12, 2026

- Fix: with the Print button on, headings after the component could move up a level (for example the location names and "Map heading", from H3 to H2) and look different. The hidden printed list held an `<h1>`, which the site's heading check counted. The printed title is still a level 1 heading when printed. No update hook: run `drush cr`.

## 1.4.0 – Dec. 12, 2026

- Layout and printing (new group in the block form). "Where the listings go": beside the map (as before, still the default), beside the map in a scrolling list with its own always-drawn scroll bar that ends level with the map section, or below the map in two columns.
- "Print or save as PDF" button (off by default): prints every location that matches the visitor's search and category as a table, not only the loaded cards, without the map or the rest of the page. The browser's print window saves it as a PDF.
- "Title of the printed list": the heading on the printed page and the PDF's title. Empty uses the component's Title.
- "Map heading": an optional visible heading above the map, with its own level (H2 to H6). It also names the map for screen readers.
- The map button "Show all loaded locations" is now "Show all locations".
- The Category dropdown's arrow has more space from the right border.
- **Locations from a CSV file** ("Location data" group), like the Fee Schedule's: choose a .csv document in the Media Library, up to 1,000 locations. The first row names the columns in any order: Name and Address (required), Phone, Category, Description, Web address, Latitude, Longitude; separate City, State and ZIP columns are added to the address. Categories come from the file. The block form shows Download current CSV, Edit rows, a file check and an example file. Images cannot come from a file. The block's own locations are kept and come back when "Entered in this block" is chosen.
- **Edit rows** (`/admin/content/property-map/{media}/rows`, media update access): change, add or delete locations and Save new version, which writes a new file on a new media revision.
- Pins for a file are looked up when an editor chooses a new file (for at most 20 seconds), saves rows, or selects **Find missing pins**. Visitors and cron still never make a paid request.
- No gradient behind Load more.
- Phones: full-width Search, Clear, Print, Load more and Show all buttons.
- Directions button on each location (off by default) and an optional Phone for each location, on the card and in the printed list.
- The scrolling list is a named region that can be scrolled with the keyboard. Choosing a marker scrolls its card into view in the list. Choosing a card whose map is off screen brings the map into view, moves focus to the location's details, and Escape or Close returns to the card.
- Saved blocks are unchanged until an editor picks something new. No update hook: deploy the code and run `drush cr` (there are new routes).

## 1.3.1 – Dec. 10, 2026

- Editoria11y ignores the images Google Maps draws inside the map (`.property-map .gm-style img`). Update 10004 adds the selector to existing sites' Editoria11y "ignore elements" setting.

## 1.2.0 – Nov. 26, 2026

- Both Google keys are entered on **Configuration > Meck Components > Keys and settings** (Property map tab): the public browser key and the server geocoding key. New dependency: meck_keys 1.2.0.
- Update 10003 moves the browser key from configuration into Keys and settings and empties the configuration value, so it is no longer exported. `$settings['property_map_geocoding_key']` in settings.php still wins for the geocoding key.

## 1.1.11 – Nov. 19, 2026

- The image picker is the DAM image picker (meck_component_base 1.5.7,
  `#dam_default`): the dialog opens on the Acquia DAM tab, DAM only on a site
  that has Acquia DAM; a saved image is kept. Requires meck_component_base
  >= 1.5.7. No saved value or config change.

## 1.1.10 – Nov. 17, 2026

DAM alt text follow-up (Mike chose A2: "fix the 9 components and the photo gallery to never use
the image name as alt text"; brief dam-alt-followup, Jarvis 4:11 PM ET).

- Image alt text comes from the shared `AltText::mediaAlt()` (meck_component_base 1.5.6): an
  Acquia DAM image uses its DAM description only; other images their own image alt. Never
  the media name, title or file name. `DirectoryMedia` no longer falls back to the image alt
  copied from the title, the thumbnail alt, or the media name.
- No description: the alt is empty, so the existing "write alt text or choose Decorative"
  validation applies. Saved blocks and typed alt text are unchanged; no new update hooks.
- The directory renderer's field-access check now also covers the DAM description field.
- Requires meck_component_base 1.5.6 (`>=1.5.6`).

## 1.1.9 – Nov. 15, 2026

Muted gray (Mike approved; brief drewb-muted-gray-29-modules, Jarvis 9:17 PM ET).

- Muted text uses MeckNC Colors County 2020 Dark Grey #5d594d instead of the off-palette
  #565c65 (root `--meck-block-muted` reset and `var(--meck-block-muted, …)` fallbacks).
  7.0:1 on white (was 6.7:1); #5d594d is darker, so every light background gains contrast.
  Muted text on the 7 mid-tone tints keeps #3d4551 from meck_component_base.
- tests/compact-cards.mjs expects the address in #5d594d (rgb(93, 89, 77)). Library `directory` version 1.1.9.
- No update hook, no config change. Install: replace the module folder, then `drush cr`.

## 1.1.8 – Nov. 15, 2026

Hardcoded gray text now uses --meck-block-muted.

- Tints follow-up 2 (Checker, 2:35 PM ET): address and unavailable text that was a literal #565c65 now uses
  var(--meck-block-muted, #565c65) (or the component muted variable that
  already points at it), so it reaches 4.5:1 on the 7 mid-tone tint
  backgrounds. Borders and backgrounds are unchanged.
- Requires `meck_component_base (>=1.5.1)`.
- Install: replace the module folder, then `drush updb -y` and `drush cr`.
  No update hook, no config change; saved blocks render as before.

## 1.1.6 – Nov. 14, 2026

- **No Previous page button after Load more** (Mike: "On the map list when
  you load more locations a 'previous page' button appears. This is not
  necessary, please remove."). The last Load more replaced the pager with
  the fetched page's pager, which on page 2 or later has a Previous page
  link. Load more now drops it; the list ends with "All N locations
  loaded" and Load more is gone.
- After each load, focus moves to the first newly loaded location, and the
  status line says "N more locations loaded. Showing 1–M of T locations"
  (plus "All T locations loaded." at the end). The Go to newly added
  locations link is removed.
- Without JavaScript the plain pager is unchanged (Next page, and Previous
  page on later pages).
- The AQ station map (meck_aq_data_widgets) uses this list, so it gets the
  same behavior; it shows all its stations on one page today.
- The directory library is version 1.1.6, so browsers fetch the new JS and
  CSS. No config, no update hook. Kernel test PropertyMapLoadMoreTest.

## 1.1.7 – Nov. 15, 2026

Theme-independent type.

- Picker everywhere (Mike, 12:16 PM ET): the heading Highlight is the MeckNC
  Colors picker (shared heading form, meck_component_base 1.5.0); a palette
  highlight is now kept when the directory settings are cleaned (it was
  reset to none). Requires meck_component_base 1.5.0.
- Small text (address, unavailable note, card help, Show button) uses
  --meck-type-small-size (fallback .875rem). Category colors already offered
  every palette group; unchanged.
- Install: replace the module folder, then `drush updb -y` and `drush cr`.
  No update hook, no config change; saved blocks render as before.

## 1.1.5 – Nov. 14, 2026

- **The six legacy category colors move to the palette** (Addendum 19; Mike
  approved this visible change). Each goes to its nearest palette color by
  CIEDE2000 among the colors that pass 3:1 against white (#ffffff, the
  marker ring and the card) and keep the white marker number at 4.5:1 or
  more (the 1.1.4 warning rule); all six stay distinct:
  - #123a70 → County 2027 County dark blue #213f7d (ΔE 2.74, 10.14:1)
  - #236d32 → County 2027 Green #357320 (ΔE 5.59, 5.79:1)
  - #007572 → County 2020 Teal #00768a (ΔE 9.98, 5.31:1)
  - #a54600 → Park and Rec Light orange darker #bf472d (ΔE 10.75, 5.05:1)
  - #6b327e → County 2027 Purple #3b1d6c (ΔE 10.55, 13.31:1)
  - #a32e3a → County 2020 Poppy red adjusted #d93838 (ΔE 12.82, 4.59:1)
- Maps draw the new colors right away (`CategoryColors::REMAP`), with the
  `--pm-category` variable and a same-hex fallback.
- `property_map_post_update_category_colors_palette` saves the palette
  color for every `legacy:#hex` value and for maps saved before 1.1.4, and
  lists each change with its map and category. Colors editors picked are
  left alone; it can run twice. Afterwards no legacy color is left (unless
  the MeckNC Colors palette is missing, which the message lists).
- Maps with more than six categories still repeat colors (7th = 1st, ...),
  so their duplicate warning stays until an editor picks other colors.

## 1.1.4 – Nov. 14, 2026

- **Category colors from the MeckNC Colors palette** (Addendum 18). Under
  Categories, each category has a color picker (palette colors only; no
  free hex). The color is used for its map markers, legend and card badges
  and the card top bar.
- Maps keep their look. Before 1.1.4 categories took six fixed colors in A-Z
  order (#123a70, #236d32, #007572, #a54600, #6b327e, #a32e3a); none has a
  palette entry with the same hex, so they are kept as **legacy colors**:
  shown as "Keep legacy color #hex (not in the palette)", kept as they are,
  never offered for a new pick. Legacy colors keep the same CSS classes, so
  the HTML is unchanged.
- `property_map_post_update_category_colors` saves each map's current colors
  (same-hex palette color, else legacy) in `data.category_colors` and lists
  every legacy color with its hex, map and category. Maps that already have
  category colors are skipped; it can run twice.
- New categories get a palette color no other category uses, dark enough for
  the white number.
- **Warnings, not errors**, when two categories share a color, or a marker
  color is under 3:1 against white (#ffffff: the 2px white ring around every
  marker and the card background), or the white number on it is under 4.5:1.
  The block still saves. The warnings show in the form as soon as a color is
  picked (js/category-colors.js), when the form opens, and after saving.

## 1.1.0 – Nov. 13, 2026

- Rebuilds the Layout Builder form on the same pattern as the other components: an open "Title and intro" group, "Categories", collapsible Locations with a summary line ("1. Name · Category"), Move up, Move down and Remove buttons, and a closed "Advanced (site staff)" group.
- Title and intro uses the shared heading fields from `meck_component_base`, in the standard order: Title (optional) first, then Heading level, Display heading style, Highlight, Text align center and No heading. "Map name for screen readers (optional)" stays last in the group.
- Categories stay one per line. The location menus update when the box changes (or with "Update category menus" when JavaScript is off), so editors no longer have to press a separate Update button first.
- Name, address and category show the required marker. Empty locations are left out on save. Errors name the location and open it, for example "Location 2: choose a category."
- Each location uses the shared image picker (`meck_media_picker`) and the shared "Alternative text" radios (use the image's own alt text, Decorative, or write alt text for this block). Written alt text from before 1.1.0 is kept as "Write alt text for this block only"; a location with no alt text uses the image's own alt text.
- Latitude, longitude, the source note and "Look up the pin from the address again when saving" sit in a closed "Map pin (site staff)" group on each location. "Locations per page" and the Import/export link (opens in a new tab) sit in Advanced.
- Existing blocks keep their headings, categories, locations, images and pins. `property_map_post_update_alt_text` sets each location's Alternative text choice and renumbers editor order (weight) to match the saved order. Visitor lists are still A–Z, not editor order.
- Depends on `meck_component_base:meck_component_base (>=1.4.0)`.

## 1.1.3 – Nov. 14, 2026

- **Unique pager landmark name.** The pager `nav` is named by the map
  heading plus "Location pages" (as the filter form already was), so two
  maps on one page no longer have identical navigation names (axe
  landmark-unique). The words are in a visually hidden span inside the nav.

## 1.1.1 – Nov. 13, 2026

- **Watch how to update this component.** The Layout Builder configure form
  now calls `HowtoVideo::addToForm()`, so a **Watch how to update this
  component** button sits at the top of the form (above Title). It opens the
  shared accessible player from `meck_component_base` (captions on by
  default, transcript, Close and Esc). The button is a plain
  `type="button"`: it never submits, rebuilds or autosaves the form and
  stores no config.
- Ships the how-to video in this module: `howto/property_map.mp4` (2:31),
  `howto/property_map.vtt` captions and `howto/property_map.txt` transcript.
- No stored data or config changes; no update hook. Still depends on
  `meck_component_base` (heading library rules unchanged).

## 1.0.11 – Nov. 12, 2026

- A "Title and intro" group comes first, with the shared heading fields from `meck_component_base`: Title (optional), Heading level (was "Semantic heading level"), Display heading style (was "Heading visual style"; now also "Hidden (screen readers only)"), Highlight (new), Text align center and No heading, with the shared help. "Map accessible title" is now "Map name for screen readers (optional)" with one-sentence help.
- "Locations per batch" is "Locations per page" in a closed "Advanced" group. Per-location wording: "Coordinate source note (optional)" and "Look up the map pin again when saving". Saved values keep the same names.
- The heading prints the shared classes (style, highlight, alignment).
- The Import/export link opens in a new tab and says so, so unsaved Layout Builder work is not lost. Block Title is relabelled "Admin label (editors only)"; the core "Display title" checkbox is hidden.
- Update hooks: `property_map_update_10001` installs `meck_component_base` on sites without it; `property_map_post_update_shared_heading_api` adds the new Highlight setting empty, so pages look the same.
- Not done in this pass (report item #1, effort L): rebuilding the form on the spec builder with collapsible locations, Move/Remove buttons, required markers and categories as a list.
- Depends on `meck_component_base:meck_component_base (>=1.3.0)`.

## 1.0.10 — Picker image preview

- Resolve DAM previews through the existing access-checked directory media resolver, avoiding dependency on local thumbnail derivatives that may return 404.
- Retain readable local thumbnail previews for non-DAM media; resolve supported originals when no usable thumbnail is available.
- Respect media, source/thumbnail/related field and file access, with cacheability metadata.
- Replace failed image loads with a clear preview-unavailable message; selection, buttons and AJAX focus remain unchanged.
- No new URL availability probes. Existing Acquia resolver metadata/API behavior is retained.
- Preserve 1.0.9's alt-field order; no configuration, IDs, map/canvas or AQ changes.
- Add offline preview-builder and client load-error regressions. Live site verification is still required.

## 1.0.9 — Image alternative-text field order

- Place the existing image alternative-text field immediately after its image picker.
- Preserve field keys, saved defaults, descriptions, validation, access checks, location IDs and map data.
- No media picker, DAM rendering or AQ changes. Missing-image behavior remains under separate browser investigation.
- Add a standalone real form-builder regression with minimal Drupal dependency doubles.

# Changelog

## 1.1.2 – Nov. 14, 2026

- County 2020 colors in the CSS are written as `var(--meck-county-2020-*,
  #hex)`, so a color changed on the MeckNC Colors page reaches this
  component; the fallback hex keeps today's look when the token CSS is
  missing.
- Update `property_map_update_10002` turns on MeckNC Colors. Requires
  `meck_component_base (>=1.4.2)` and `meck_colors (>=1.0.2)`.

## 1.0.5 — 2026-11-06

* Add predictable Escape dismissal only at the exact focused card/marker opener of its own currently open popup, using public InfoWindow.isOpen/close and retained close-event return. Preserve shouldFocus=false.
* Leave stale/closed/other-instance/outside/filter focus, already-handled/composing/modified keys and all programmatic closure paths untouched. No private Google DOM/API additions.
* Add5 regression checks (23 integration checks/core total), retained19-group/core full regression and fresh pixel contrast review. This is an advisory keyboard-predictability improvement, not a demonstrated automatic104 WCAG failure or certification.
* Only production key-handler JS and version metadata change. Preserve104 source/packages, native SVG/AJAX/inside-close safeguards and all saved data/settings/keys. No deployment/source control/directions/styling/PHP/Twig/schema change.

## 1.0.4 — 2026-11-06

* Integrate the approved External Links2.0.5 SVG mode with newly fetched cards and popup links using only its native behavior on those fragments; no global reattachment, duplicate initialization or component optout/icon/policy override. Standalone/noJS links retain normal detail access.
* Restore the actual card/marker opener after user popup Escape/Close, including offscreen visibility; cancel stale returns for code/API/filter/failure/new-selection/detach and preserve ordinary map/AJAX no-focus-theft.
* Add native SVG/idempotence/handler/title/icon/AJAX/popup/axe and public-API focus regressions, fresh screenshot-pixel contrast review and scoped55-criterion audit. Font Awesome's upstream defect is explicitly retained as incompatible, not misclaimed fixed.
* Production changes only JS and two version metadata files. All PHP/CSS/Twig/settings/schema/install/seed remain identical to1.0.3. No deployment, directions, migration, reseed, layout resave or key change.

## 1.0.3 — 2026-11-06

* Implement user-approved compact v2 cards: white12px-radius surfaces,12px insets,8px list gaps, full16px description immediately below bold sans underlined title, then address; preserve optional single image and full category text/number.
* Use one existing category custom property for6px trim and card/marker/legend badge color. No palette/category/data changes.
* Replace visible map button with native whole-card sibling action; Tab/Enter/Space and delegated non-link clicks select map location. Title navigation stays independent; preserve real text selection and modified/non-primary click behavior. No nested controls or false toggle semantics.
* Expose checked “Selected on map” and current-location state separately from keyboard focus; clear stale current state/actions on map failure and preserve focus recovery. No dead action for no coordinates/no map/noJS; AJAX cards enhance only with active markers.
* Fix reproduced one-character title hit area and image-plus-text-spacing crowding; use solid white card surface and true6px trim border to make text contrast automatically assessable. Preserve gutter/editor/access/data/loader behavior.
* Add native/axe/contrast/reflow/full-copy/image regression evidence and refreshed55-criterion WCAG2.2 A/AA scope matrix. No deployment, migration, reseeding, layout resave, settings/key changes or legal ADA certification.

## 1.0.2 — 2026-11-06

* Add backward-compatible optional Map accessible title, visible-heading labeling, persistent named map region and map/list/keyboard instructions.
* Name reused Google InfoWindow from the selected location; retain meaningful clickable marker titles; explicitly enable Camera pan/zoom and keyboard controls, disable unrelated drag-only Street View launcher.
* Provide meaningful visible-on-focus skip destination and disappearing-control focus recovery; fix exact active-filter focus recovery and loading/selection/map-failure status.
* Explain conditional required editor data and associate validation messages directly with the invalid input, without an optional core module dependency.
* Fix reproduced long-word/fallback/button overflow under 200% text and text spacing; preserve 1.0.1 gutter rules and all existing IDs/data/access/retention behavior.
* Add targeted accessibility/native/no-JS/editor regressions and criterion-level audit with explicit live/AT limitations. No blanket conformance claim or automatic saved-data migration.


## 1.0.1 — 2026-11-06

* Fix edge-to-edge rendering in full-width Meck Layout Builder regions with the theme's horizontal grid-container/row/column geometry; preserve existing vertical spacing and component behavior.
* Avoid double gutters/secondary narrowing inside an existing grid-container, including non-canceling intermediate-breakpoint row/column gutters and either stylesheet order.
* Add desktop/mobile, multiple-instance, already-contained/narrow and non-grid-theme fallback geometry regression coverage.
* Asset version bump only; no PHP, JavaScript, settings/schema/data or database changes. Upgrade by replacing code and rebuilding caches; do not uninstall or resave layouts.


## 1.0.0 — 2026-11-06

Initial standalone multi-location Layout Builder/standard-placement block, keyword/category server filtering, no-JS pagination, AJAX cumulative loading, category-numbered colored AdvancedMarkerElement pins, map legend, safe links/media selection, separate Maps settings and short-lived lawful-policy Google geocoding cache. Includes a new-unpublished-page-only seed helper, templates, tests and operational documentation. No data, content type, View, valid credentials or installation on a customer site included.
