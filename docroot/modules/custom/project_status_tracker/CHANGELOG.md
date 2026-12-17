# Changelog

## 1.3.7 – Dec. 17, 2026

- Drupal Canvas can offer this block (its settings are fully described). No change to pages.

## 1.3.6

- Use the shared filterable DAM document list.

## 1.3.5 – Nov. 20, 2026

DAM document picker (Mike's ask, Nov. 19, 2026 8:20 PM and 8:34 PM ET;
consolidated DAM build, Nov. 20, 2026 5:14 PM ET; the DAM image picker's
feature lock applies, dam-header-search-LOCK.md 1-4).

- The document picker (Documents > Document) opens on the Acquia DAM document
  tab: `#dam_default` on `project_status_tracker_document_picker`, with the
  tabs from the shared `MediaPicker::dialogBundles()` (meck_component_base
  1.5.7). On a site that has Acquia DAM document media types the dialog
  offers only those (no upload tab); a site without them keeps every
  document type, including the upload tab. The DAM tab lists the DAM
  documents already in the Media Library.
- Saved values do not change: a saved document of any document type (for
  example a local Document) is still shown, kept and saved; only the
  dialog's tabs for a new pick change. Help text says "pick an Acquia DAM
  (Widen) document" when only DAM is offered; otherwise it is unchanged.
- Accessibility fix: closing the dialog without a pick (Escape, X) left focus
  on the page body. The picker button now joins the shared focus return
  (`meck_component_base/media_picker`, `data-mmp-dialog-return`).
- Same buttons and look; no CSS change. No config change, no update hook.
  Requires meck_component_base >= 1.5.7 (unchanged).

## 1.3.4 – Nov. 19, 2026

- The image picker is the DAM image picker (meck_component_base 1.5.7,
  `#dam_default`): the dialog opens on the Acquia DAM tab, DAM only on a site
  that has Acquia DAM; a saved image is kept. Requires meck_component_base
  >= 1.5.7. No saved value or config change.
- Bug F1 (Checker, Nov. 17): submitting the full block form lost the image.
  The field "image" shares its name with its group; `normalize()` flattens
  already flat values, so the picker's value was taken for the group. A
  group is now an array that holds one of that group's fields
  (`ProjectTrackerData::isGroupValue()`).

## 1.3.3 – Nov. 17, 2026

DAM alt text follow-up (Mike chose A2: "fix the 9 components and the photo gallery to never use
the image name as alt text"; brief dam-alt-followup, Jarvis 4:11 PM ET).

- Image alt text comes from the shared `AltText::mediaAlt()` (meck_component_base 1.5.6): an
  Acquia DAM image uses its DAM description only; other images their own image alt. Never
  the media name, title or file name. `ProjectTrackerMedia` no longer falls back to the image alt
  copied from the title, the thumbnail alt, or the media name.
- No description: the alt is empty, so the existing "write alt text or choose Decorative"
  validation applies. Saved blocks and typed alt text are unchanged; no new update hooks.
- Requires meck_component_base 1.5.6 (`>=1.5.6`).

## 1.3.2 – Nov. 15, 2026

Muted gray (Mike approved; brief drewb-muted-gray-29-modules, Jarvis 9:17 PM ET).

- Muted text uses MeckNC Colors County 2020 Dark Grey #5d594d instead of the off-palette
  #565c65 (root `--meck-block-muted` reset and `var(--meck-block-muted, …)` fallbacks).
  7.0:1 on white (was 6.7:1); #5d594d is darker, so every light background gains contrast.
  Muted text on the 7 mid-tone tints keeps #3d4551 from meck_component_base.
- The admin picker icon (css/picker.css) is #5d594d.
- No update hook, no config change. Install: replace the module folder, then `drush cr`.

## 1.3.1 – Nov. 15, 2026

Darker muted text on tinted backgrounds.

- Tints follow-up (Mike, 1:53 PM ET): muted/secondary text on the 7 mid-tone
  tint backgrounds uses #3d4551 via --meck-block-muted (reset on the root,
  with a literal #565c65 fallback) so it reaches 4.5:1.
- Requires `meck_component_base (>=1.5.1)`. Install: replace the module
  folder, then `drush updb -y` and `drush cr`. No update hook, no config
  change; saved blocks render as before.

## 1.3.0 – Nov. 15, 2026

Theme-independent colors and type.

- Background picker offers every visible palette group; a palette pick
  renders as pst--bg-palette with an inline --meck-block-bg.
- The card top bar picker offers every visible palette group (3:1 checks
  unchanged); a palette pick prints its inline bar variable from the palette
  token with its hex fallback.
- Heading highlight refs from any visible group print one inline
  --meck-block-highlight on the root (shared .meckco-highlight--block rule
  in meck_component_base).
- The root .pst resets the block roles; the default purple/teal follow a
  .meck-colors--{group} section.
- Text sizes equal to MeckNC Typography values use --meck-type-* tokens with
  fallbacks.
- The root also resets `--pst-bar: initial`, so a nested copy never inherits
  a parent's card bar color.
- Requires `meck_component_base (>=1.5.0)`. Install: replace the module
  folder, then `drush updb -y` and `drush cr`. No update hook, no config
  change; saved blocks render as before.

## 1.2.9 – Nov. 14, 2026

- **Card top bar color** (MeckNC Colors picker, Addendum 17): one new
  setting for the colored bar on the tracker box (its 4px top bar). Only the bar; the card background
  and text are unchanged. It opens on the color the bar has always had
  (poppy red adjusted); that color prints nothing new, so saved blocks render the same
  HTML and keep their element ids. Another color prints the bar variable
  with a same-hex fallback, e.g. `var(--meck-county-2020-logo-blue,
  #001e62)`.
- Colors under 3:1 against the white card or the section background around
  it are refused with a message that names the background and the ratio
  (WCAG 2.2 1.4.11 non-text contrast). The default is never refused, so a
  saved block can always be saved again unchanged.
- No update hook: blocks without the setting use the default.

## 1.2.8 – Nov. 14, 2026

- **Unique panel landmark names.** The Phases, Updates, Documents and Key
  facts panels are named by the tracker heading plus the panel heading
  (for example "Library expansion Latest updates"), so two trackers on one
  page no longer have identical region names (axe landmark-unique).

## 1.2.7 – Nov. 14, 2026

- County 2020 colors in the CSS are written as `var(--meck-county-2020-*,
  #hex)`, so a color changed on the MeckNC Colors page reaches this
  component; the fallback hex keeps today's look when the token CSS is
  missing.

## 1.2.6 – Nov. 14, 2026

Background now uses the MeckNC Colors picker (none, white, faded purple).
Saved `none` / `white` / `faded-purple` are changed to `''` /
`color-white` / `color-faded-purple` by
`project_status_tracker_post_update_palette_colors`; the tracker still
gets the same `pst--bg-*` class.

Saved values keep rendering exactly the same (checked before and after
on block layout blocks and a Layout Builder page). Requires
`meck_component_base (>=1.4.2)` and `meck_colors (>=1.0.2)`; update
`project_status_tracker_update_10002` turns on MeckNC Colors if it is not on yet. Run `drush updb`
then `drush cr`.

## 1.2.5 – Nov. 14, 2026

- Map or project image alt text is read through `meck_component_base`
  `AltText::mediaAlt()` (DAM Alt Text, then DAM Description, then the
  previous image-field fallbacks). The default choice for new blocks was
  already "Use the image's own alt text". Saved choices are unchanged;
  no update hook.
- Depends on `meck_component_base:meck_component_base (>=1.4.1)`.


## 1.2.4 – Nov. 13, 2026

- **Watch how to update this component** now shows: the how-to video is
  added, so the button already wired at the top of the Layout Builder
  configure form (above Title) opens it in the shared accessible player.
- Ships the how-to video in this module: `howto/project_status_tracker.mp4` (2:33),
  `howto/project_status_tracker.vtt` captions and `howto/project_status_tracker.txt` transcript.
- No stored data or config changes; no update hook. Still depends on
  `meck_component_base` (heading library rules unchanged).

## 1.2.3 – Nov. 12, 2026

- Shared "Alternative text" radios under the image (`meck_component_base` AltText): Use the image's own alt text / Decorative / Write alt text for this block only. New keys image_alt and image_alt_text; update hook `project_status_tracker_post_update_alt_text` sets "Use the image's own alt text", the alt used before.
- The image picker is the shared `meck_media_picker` from meck_component_base ("Choose image", thumbnail, "Selected image: NAME", Replace, Remove) instead of the core Media Library widget.
- Depends on `meck_component_base:meck_component_base (>=1.4.0)`.

## 1.2.2 – Nov. 12, 2026

- Headings use the shared heading API in `meck_component_base` (`Heading::specFields()` and the shared `HeadingSettingsTrait`). This module's own `HeadingSettingsTrait` is removed. "Project name" stays the required heading; the other heading fields have the shared labels and help, and Display heading style now also offers "Hidden (screen readers only)". There is no "No heading", because the project name is always the heading.
- Each list has its own closed group, in this order: Project, Phases, Updates, Documents, Key facts, Map or project image, Panel headings and display. Items are collapsible with a summary line such as "Phase 2: Design – In progress". A new, empty or invalid item opens on its own.
- Items have "Move up", "Move down" and "Remove" buttons that name the item for screen readers, and "Add another phase" (update, document, fact).
- Background names are plain ("Faded purple", no CSS class) and listed in the standard order, None first. New trackers default to None.
- Links use the standard pair: "Link text (optional)" and "Link (optional)", and the shared link field: start typing a page title and pick it, or paste a full web address. Pair errors say which half is missing, for example "Update 2: add the link text, or clear the link." The image's "Text description link" fields say "(optional)" and stay in the "Map or project image" group next to the image.
- Error messages name the field and say how to fix it. "About text formats" opens in a new tab. Block Title is relabelled "Admin label (editors only)"; the core "Display title" checkbox is hidden. The module's `FormattedText` and `ApDate` now extend the shared copies in `meck_component_base`.
- The old "URL" and "File type and size" document values are hidden fields; editors never see them, and they are kept only so documents saved before 1.1.0 still work.
- Update hook `project_status_tracker_post_update_background_default` saves the old default background (Faded purple) on any block saved without one. Heading settings use the same keys and values, so they need no update.
- Depends on `meck_component_base:meck_component_base (>=1.3.0)`.

## 1.2.1 – Nov. 9, 2026

- Headings use the shared `meck_component_base/heading` library instead of this module's copy. Saved heading text, level, style, highlight and alignment are unchanged. Update hook `project_status_tracker_update_10001` installs `meck_component_base` on existing sites.

## 1.2.0 (Nov. 1, 2026)

### Added

- **Documents fold open and closed, one fold per phase** (the
  league_schedule week pattern). Each phase's document list sits behind its
  heading, which shows the phase name, a count ("Documents (2)"), a
  "Current phase" badge on the current phase's group and a chevron. A small
  new script, `js/collapse.js` (library `project_status_tracker/collapse`,
  attached only when the block has documents), turns each heading into a
  `<button type="button">` with `aria-expanded` and `aria-controls`, and
  hides the folded list with the `hidden` attribute. "Other documents" is a
  fold too. With no phase groups, the "Related documents" panel heading is
  the one toggle.
- New setting **Documents at page load** (radios under Headings and display):
  **Open** (default) or **Closed**. Closed starts every list folded.
- A phase's "2 documents" link in the timeline opens that phase's list and
  moves focus to its button. A visit to a group's address
  (`#...-docs-p3`) opens that group too.
- Without JavaScript, the headings stay plain headings and every list
  shows, whatever the setting. Folded lists also print.

### Fixed

- On phones, a phase's "2 documents" link fell into the narrow dot column
  and wrapped letter by letter. It now sits in the text column on one line.

### Unchanged

- The #d93838 top border, the panel layout, the documents' icons, badges
  and dates.

### Upgrading

- No update hook. `drush updb -y && drush cr` reports "No pending updates."
  Blocks saved before 1.2.0 have no `docs_initial` value and are read as
  **Open**, so they look as before (each list now has a fold heading that
  starts open). The new key is stored the next time the block is saved.

## 1.1.0 (Nov. 1, 2026)

### Changed

- **Documents are chosen from the Media Library** with the same picker as
  the Document list module 1.3.0 (Acquia DAM documents, PDFs and generic
  assets first, then local file media). The picker was copied into this
  module as `project_status_tracker_document_picker`; there is no
  dependency on document_list. It has **Choose document**, **Replace
  document** and **Remove document** buttons and shows read-only facts
  (type, size, Updated date). Before 1.1.0 editors typed a URL and a
  "File type and size" text.
- **Title** is now optional. An empty Title is filled in after a pick from
  the DAM title or the media name, with a note under the field; a typed
  Title is never replaced. Remove also clears a Title that was filled in and
  not changed.
- **Documents by phase**: each document has **Show under phase** ("No phase
  (whole project)" or "Phase N: name"; the choices follow the phase names as
  they are typed). The documents panel groups documents under a subheading
  per phase, in phase order, then "Other documents". Each phase in the
  timeline links to its group ("2 documents"). Up to 30 documents in all
  (was 20), any number per phase. Phases now have a hidden, stable key
  (`p1`, `p2`...), so documents follow their phase when phases are moved;
  removing a phase moves its documents to "No phase" and announces it.
- Each document shows a Font Awesome icon by file type (classes only, from
  the meck theme's `icon-fa` library; a plain SVG icon when the theme is not
  there), a "PDF · 2.4 MB" badge (`aria-hidden`; screen readers hear
  " (PDF, 2.4 MB)" in the link), and "Updated" plus the DAM date or the
  media item's last change, in AP Style. New setting **Hide the "Updated"
  date on documents**.
- The builder's Add, Move and Remove buttons use `usa-button
  usa-button--secondary` (Add) and `usa-button usa-button--outline` (Move,
  Remove) with 12px corners. The Layout Builder tray's grey buttons were
  4.1:1 contrast (under 4.5:1).
- Panels have 12px corners (were 6px).

### Fixed

- The "Phase: ..." badge text stayed readable when the meck theme's
  `.bg-meckco-color-white p { color: #333 }` rule applied (it made the
  badge 1.3:1 on purple). The badge rule is now `.pst .pst__badge`.

### Upgrading

- No update hook and no data change. Blocks saved with 1.0.x keep their
  typed document links: they still render (the old "PDF, 2.4 MB" text shows
  as the "PDF · 2.4 MB" badge), the old `url` and `file_info` keys stay in
  the schema (deprecated), and the form shows a note offering to replace
  each one with a chosen document. Phases without a key get one by
  position when the block is read or saved.

## 1.0.6 (Oct. 29, 2026)

- Dates now follow AP Style, the county standard for all public dates:
  Jan., Feb., Aug., Sept., Oct., Nov. and Dec. are abbreviated with a day;
  March, April, May, June and July are always spelled out; no ordinals;
  weekdays spelled out; the year is always shown (public record).
  Example: "Dec. 15, 2026"; "March 1, 2027" (March to July spelled out).
  The free-text phase note help now shows "Finished March 2024" and
  "Started June 2025" (a month with no day is spelled out).
- New `src/ApDate.php` helper (copied into this module, no dependency on any
  other module). `<time datetime>` attributes stay machine-readable ISO.
- No update hook and no stored data changes.

## 1.0.5 (Oct. 23, 2026)

### Changed

- The block is listed under **Mecklenburg Components** in Layout Builder's
  "Add block" list and the block library.

## 1.0.4 (Oct. 23, 2026)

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

## 1.0.3 (Oct. 23, 2026)

### Added

- Shared title settings (`HeadingSettingsTrait`, same as job_listings,
  board_vacancies and image_long_description): Title, Heading level H1 to H6
  (default H2), Display heading style, Highlight (including None) and Text
  align center, using the meck classes `meckco-heading-N`,
  `meckco-highlight <color>` and `meckco-heading-text-align--center`.
  Inner headings stay one level below the title.
- Config schema `project_status_tracker.heading_settings` and `css/heading.css` fallback.

### Changed

- Heading level options are now `1` to `6` (H1 was added). Existing `h2`/`h3`
  values are read as `2`/`3`, so no update hook is needed.
- Tested again on Drupal 10.6 and 11.4 with axe: 0 violations in the module.

## 1.0.2 (Oct. 23, 2026)

### Fixed

- **The image chosen in the Layout Builder form was not saved.** The form
  group "Map or project image" and its image field are both named `image`,
  and the form value flattening dropped the field. Group values are now
  merged after plain values, so a field named like its group is kept.
  Tested by choosing an Acquia DAM image in the Media Library (download
  and sync off) on Drupal 10 and 11: it saves, renders from the Widen CDN
  with the DAM alt text, caption and text-description link.
- `aria-required` is now set only on the required formatted text textarea,
  not on its wrapper `div` (invalid ARIA there).
- Error messages say "Link URL" rather than "Link URL (optional)".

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

- First release: "Project status tracker" Layout Builder block, SDC component
  `project_status_tracker:tracker`, and the editor form (phases, updates,
  documents, key facts) with announced Add/Move/Remove.
- Tested on Drupal 10.6 and 11.4 (Olivero, Claro), with 0 axe violations.
