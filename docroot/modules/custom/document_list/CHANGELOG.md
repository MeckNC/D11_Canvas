# Changelog

## 1.7.1 – Dec. 17, 2026

- Drupal Canvas can offer this block (its settings are fully described). No change to pages.

## 1.7.0 – Dec. 12, 2026

- Documents from an Acquia DAM collection (Mike, Dec. 12). "Where the documents come from":
  pick documents one by one (as before; every saved block stays this way) or pick an Acquia DAM
  collection. The block stores the collection's ID; the list follows the collection: files added,
  removed, replaced, renamed or deleted in Widen show within the sync interval (5 minutes with the
  scheduled job), and webhook-covered changes sooner (Meck DAM Collections 1.0.0). Only released,
  not expired files show, titled with their file name; the category comes from the DAM field the
  editor picks (Document Type, Categories or Department); the description from the DAM
  Description; the Updated date from the DAM upload date.
- No limit of 60: a collection shows 10, 25 or 50 documents first (or all), then a "Show more
  documents" button (focus moves to the first new document; the count is announced). The filter,
  category list and sort cover the whole collection; without JavaScript every document shows.
- Editor notes in Layout Builder: how many files the collection has and shows, when it was last
  read, and when the last read failed (visitors keep the last good list).

## 1.6.1 – Dec. 10, 2026

- Buttons look like Meck buttons again (Mike, Dec. 10): the component's link rule
  (`a:not(.usa-button)`) also styled its Meck buttons (`.meck-button`), so they showed as an
  underlined link color on a button background. The rule now skips `.meck-button`.

## 1.6.0

- File icons (cards, the List style and the picker) and the autofill note's info icon come from Meck Font Awesome (`meck_fontawesome`) instead of the old meck theme's `icon-fa` library, so that theme can be retired. It has every icon Document List uses. Without Meck Font Awesome each document keeps its colored file-type tile, as before.

## 1.5.4

- Use the shared filterable DAM document list.

## 1.5.3 – Nov. 20, 2026

DAM document picker (queue line 57; Mike's ask, Nov. 19, 2026 6:33 PM,
8:20 PM and 8:34 PM ET; consolidated DAM build, Nov. 20, 2026 5:14 PM ET;
the DAM image picker's feature lock applies, dam-header-search-LOCK.md 1-4).

- The document picker (Documents > Document) opens on the Acquia DAM document
  tab: `#dam_default` on `document_list_media_picker`, with the tabs from the
  shared `MediaPicker::dialogBundles()` (meck_component_base 1.5.7). On a site
  that has Acquia DAM document media types the dialog offers only those (no
  upload tab); a site without them keeps every document type, including the
  upload tab. The DAM tab lists the DAM documents already in the Media
  Library.
- Saved values do not change: a saved document of any document type (for
  example a local Document) is still shown, kept and saved; only the
  dialog's tabs for a new pick change. Help text says "pick an Acquia DAM
  (Widen) document" when only DAM is offered; otherwise it is unchanged.
- Accessibility fix: closing the dialog without a pick (Escape, X) left focus
  on the page body. The picker button now joins the shared focus return
  (`meck_component_base/media_picker`, `data-mmp-dialog-return`).
- Same buttons and look; no CSS change. No config change, no update hook.
  Requires meck_component_base >= 1.5.7 (was >= 1.5.1).

## 1.5.2 – Nov. 15, 2026

Muted gray (Mike approved; brief drewb-muted-gray-29-modules, Jarvis 9:17 PM ET).

- Muted text uses MeckNC Colors County 2020 Dark Grey #5d594d instead of the off-palette
  #565c65 (root `--meck-block-muted` reset and `var(--meck-block-muted, …)` fallbacks).
  7.0:1 on white (was 6.7:1); #5d594d is darker, so every light background gains contrast.
  Muted text on the 7 mid-tone tints keeps #3d4551 from meck_component_base.
- The admin picker file icon (css/picker.css) is #5d594d.
- Unchanged on purpose: the 2px search field border and the white-on-gray file badge backgrounds stay #565c65 (not muted text).
- No update hook, no config change. Install: replace the module folder, then `drush cr`.

## 1.5.1 – Nov. 15, 2026

Darker muted text on tinted backgrounds.

- Tints follow-up (Mike, 1:53 PM ET): muted/secondary text on the 7 mid-tone
  tint backgrounds uses #3d4551 via --meck-block-muted (reset on the root,
  with a literal #565c65 fallback) so it reaches 4.5:1.
- Requires `meck_component_base (>=1.5.1)`. Install: replace the module
  folder, then `drush updb -y` and `drush cr`. No update hook, no config
  change; saved blocks render as before.

## 1.5.0 – Nov. 15, 2026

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
- The root .docl resets the block roles; the default purple follows a
  .meck-colors--{group} section.
- Removed the unused .docl--accent-primary-color-* rules and the unused
  --docl-accent variable (no accent setting reads them).
- Text sizes equal to MeckNC Typography values use --meck-type-* tokens with
  fallbacks.
- The root also resets `--docl-bar: initial`, so a nested copy never
  inherits a parent's card bar color.
- Requires `meck_component_base (>=1.5.0)`. Install: replace the module
  folder, then `drush updb -y` and `drush cr`. No update hook, no config
  change; saved blocks render as before.

## 1.4.4 – Nov. 14, 2026

- **Card top bar color** (MeckNC Colors picker, Addendum 17): one new
  setting for the colored bar on Grid cards (4px top bar) and Compact cards (4px side bar). Only the bar; the card background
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

## 1.4.3 – Nov. 14, 2026

- **Background** uses the MeckNC Colors swatch picker. Saved values stay
  theme class names, so the markup is unchanged.
- County 2020 colors in the CSS are written as `var(--meck-county-2020-*,
  #hex)`, so a color changed on the MeckNC Colors page reaches this
  component; the fallback hex keeps today's look when the token CSS is
  missing.
- Update `document_list_update_10302` turns on MeckNC Colors. Requires
  `meck_component_base (>=1.4.2)` and `meck_colors (>=1.0.2)`.

## 1.4.2 – Nov. 13, 2026

- **Watch how to update this component** now shows: the how-to video is
  added, so the button already wired at the top of the Layout Builder
  configure form (above Title) opens it in the shared accessible player.
- Ships the how-to video in this module: `howto/document_list.mp4` (2:05),
  `howto/document_list.vtt` captions and `howto/document_list.txt` transcript.
- No stored data or config changes; no update hook. Still depends on
  `meck_component_base` (heading library rules unchanged).

## 1.4.1 – Nov. 12, 2026

- Headings use the shared heading API in `meck_component_base` 1.2.0 (`Heading::specFields()`, `Heading::resolve()` and the shared `HeadingSettingsTrait`). This module's own copy of `HeadingSettingsTrait` is removed.
- The "Title and intro" heading fields now have the shared labels and help: Title (optional), Heading level H1–H6, Display heading style (now also "Hidden (screen readers only)"), Highlight, Text align center and No heading.
- "No heading" now always means no heading. Before, a filled-in title still printed with it checked.
- Update hook `document_list_post_update_shared_heading_api` moves saved settings onto the shared keys, so existing pages keep the same heading text and level. A saved title with "No heading" checked keeps printing because "No heading" is turned off. Covers the block layout, Layout Builder defaults and overrides.
- Depends on `meck_component_base:meck_component_base (>=1.3.0)`.
- Repeating items are collapsible, with a summary line such as "Document 1: Annual report – Forms". A new, empty or invalid item opens on its own; the item the last Add, Move or Remove points to stays open.
- Items have "Move up", "Move down" and "Remove" buttons that name the item for screen readers (for example "Move up: document 2, …"), and "Add another document".
- Block Title is relabelled "Admin label (editors only)"; the core "Display title" checkbox is hidden. The editor note for an empty Title now says the Admin label is used. A "Watch how to update this component" link shows once the how-to video is added.
- Link fields use the shared link field (`meck_component_base` `LinkField`): start typing a page title and pick it, or paste a full web address. A picked page is saved as /node/ID, so no update is needed.
- Error messages name the field and say how to fix it, for example "Link: pick a page, or enter a full web address starting with https://." "About text formats" opens in a new tab. A failed Update no longer leaves an old status message on the form.
- Wording: "Leave empty" for "Leave blank", "button link text", plain color lists (no CSS class names or contrast-ratio jargon).
- The module's `ApDate`, `ButtonStyles`, `FormattedText` now extend the shared copies in `meck_component_base` 1.3.0, so wording fixes land once. Class names are unchanged. Plain Poppy red is no longer offered as a button color (it fails contrast); saved Poppy red buttons show as Poppy red adjusted.

## 1.4.0 - Nov. 12, 2026

Feature. Update: replace the module folder, run `drush updb -y && drush cr`.
No update hook is needed (updb reports none for this module): items saved
before 1.4.0 have no type and are read as documents, so every existing
block shows exactly as before. The config schema adds three optional keys
per item (`kind`, `page`, `page_date`, `requiredKey: false`).

- **New item type: Web page.** Each item now has a **Type**: "Document (a
  file)" (the default, unchanged) or "Web page". A web page links to a page
  on this site (start typing its title and pick it, saved as
  `entity:node/ID`, like the core Link field) or to a web address
  (`https://…`, `http://…` or a path starting with `/`; `javascript:`,
  `data:`, `mailto:` and `tel:` are refused).
  - It shows a teal (#005c6e) Font Awesome `fa-file-lines` icon, with a
    "WEB" type tile as the fallback where Font Awesome is not loaded.
  - The meta line reads "Web page · Updated <date>" (AP Style). "Web page"
    is read out; there is no file size and no hidden "(PDF, …)" text in the
    link. Grid cards show a "Web page" badge.
  - Updated date: the item's optional "Updated date (web page)", or else
    the date the page last changed. A web address shows a date only when
    one is set.
  - A page on this site shows only to visitors who may view it, with its
    current title unless the item has a Title (cache tags follow the
    node). A web address needs a Title. No "Read the HTML version" link.
  - The editor shows the Document picker for a document and the Web page
    fields for a web page (`#states`; all fields show without JavaScript).
    Validation: "Web page is required." and "a web address needs a Title".
- Document items, their markup, icons, sizes, dates and "(PDF, …)" text are
  unchanged.

## 1.3.1 – Nov. 9, 2026

- Headings use the shared `meck_component_base/heading` library instead of this module's copy. Saved heading text, level, style, highlight and alignment are unchanged. Update hook `document_list_update_10301` installs `meck_component_base` on existing sites.

## 1.3.0 (Nov. 1, 2026)

- **File icons by extension.** Every document gets a Font Awesome icon picked from its file extension: PDF `file-pdf`, Word (doc, docx, odt, rtf) `file-word`, Excel (xls, xlsx, ods) `file-excel`, CSV `file-csv`, PowerPoint (ppt, pptx, odp) `file-powerpoint`, archives `file-zipper`, images `file-image`, audio `file-audio`, video `file-video`, text `file-lines`, HTML/XML/JSON `file-code`. Anything else gets the generic `file` icon. Each family has its own color. Icons now show in the **List** style too, not just on cards. Icons are classes only (`fa-solid fa-file-pdf`); Font Awesome Pro 7.3.1 comes from the meck theme (`meck/icon-fa`), and the module ships no icon font. The 1.2.2 equal-height icon CSS is unchanged. Icons are `aria-hidden`.
- **Removed from the form: File type, File size and Updated date.** All three are now read automatically. The card still shows the visible "PDF · 2.4 MB" badge, and the link text still ends with the hidden "(PDF, 2.4 MB)".
- **Updated date from the DAM.** For Acquia DAM documents the date is the DAM's `file_upload_date` (when the current file version was uploaded). It comes from the same cached asset data as the size and format. When the DAM has no date, or for core File media, the media's last-changed date is used. Sort by "Newest first" uses this date. Dates stay in AP Style.
- **Title auto-fill.** When an editor picks a document and the Title is empty, the Title is filled in (by AJAX) with a cleaned-up document name: no extension, and underscores and dashes turned into spaces. For example, "Annual-Budget-Report_2026.pdf" becomes "Annual Budget Report 2026". A note under the field says "Filled in from the DAM. You can change it." (for local File media: "Filled in from the media name. You can change it."). The note is linked to the field with `aria-describedby`, and the change is announced to screen readers ("Title filled in from the DAM: …"). A title the editor typed is never replaced. If the editor picks a different document without touching the suggestion, the suggestion follows the new pick. Typing in the field clears the note.
- The Title help text now reads: "This is the link text. Say what the document is, not the file name. If left empty, the document's name is used."
- The picker in the Layout Builder tray shows the file icon, the name, and type, size and date chips. Core's off-canvas style reset (`all: revert`) had been undoing the module's tray CSS and webfont icons. The tray rules now also have a `#drupal-off-canvas-wrapper` prefix, and the icon sits inside a `data-drupal-ck-style-fence` span, which core leaves alone.
- Buttons use the USWDS `usa-button usa-button--secondary` / `usa-button--outline` classes with 12px corners, including the module's own fallback CSS.
- **Upgrade:** no update hook and no migration. The config schema keeps `type_override`, `size_override` and `date` on each item, marked deprecated. Saved values are ignored and are dropped the next time the block is saved. Clear caches after updating.
- **DAM calls:** the date comes from Acquia DAM's own `getMetadata()`, which is cached under `asset:{id}`. When that cache is warm there are no extra calls. When the Acquia DAM cache has expired, one Document list refresh (every 24 hours per asset) can make one more GET than 1.2.2 did (3 instead of 2). Document list's own 24-hour cache means repeat page views make no calls.

## 1.2.2 (Nov. 1, 2026)

- File icons on cards are now all the same height (2rem). Font Awesome icons have different widths (for example, PDF is wider than Excel), and the old fixed 24 x 32px box shrank the wider ones. Icons now keep the same height with natural width, centered in a 2.25rem-wide space, whether the theme renders them as a webfont or inline SVG.

## 1.2.1 (Oct. 29, 2026)

- Dates now follow AP Style, the county standard for all public dates:
  Jan., Feb., Aug., Sept., Oct., Nov. and Dec. are abbreviated with a day;
  March, April, May, June and July are always spelled out; no ordinals;
  weekdays spelled out; the year is always shown (public record).
  Example: "Updated Sept. 3, 2026" (was "Sep 3, 2026").
- New `src/ApDate.php` helper (copied into this module, no dependency on any
  other module). `<time datetime>` attributes stay machine-readable ISO.
- No update hook and no stored data changes.

## 1.2.0 (Oct. 29, 2026)

- Acquia DAM (Widen) documents now get their **file size and type automatically** from the DAM asset's metadata (`file_properties.size_in_kbytes` and `format`), so editors no longer type a size. The order is: (1) a media field mapped to the DAM "size" or "format" attribute on the media type, if there is one; (2) Document list's own cache; (3) the Acquia DAM module's own source plugin and API client (`getMetadata('size' / 'format')`), which reuses the module's site token and its asset cache. The module never makes its own HTTP calls and never reads, logs or prints tokens.
- Type: still taken from the file name extension. When a DAM file name has no extension, the Widen format is used (for example `PdfDocument` → PDF, `MicrosoftWordOoXmlDocument` → DOCX, `MicrosoftExcelOoXmlDocument` → XLSX, `MicrosoftPowerpointOoXmlDocument` → PPTX).
- Caching: the size and format are cached for 24 hours, tagged with `acquia-dam-asset:ID` (cleared by Acquia DAM's own asset sync and webhooks) and the media's cache tags. A failed lookup is cached for 15 minutes, and the block's max-age drops to 15 minutes, so it is tried again soon without calling the DAM on every page view.
- Failing gracefully: if the site is not connected to the DAM, the DAM does not answer, or the asset has no size, the document still shows (type only), and the editor note asks for a **File size**. A notice is logged with the media id and error type only.
- A size typed in **File size** still always wins. Core File media, styles, the Category filter and sort, and card output (no HTML-version link on cards) are unchanged; rendered markup for core File documents is byte-for-byte the same as 1.1.0.
- Upgrade: no update hook, no config or schema change. Clear caches after updating.

## 1.1.0 (Oct. 29, 2026)

- New **Style** setting: **List** (default, unchanged), **Grid cards** (3 / 2 / 1 across, equal heights, file icon with a “PDF · 1.2 MB” badge, title link, short description, category tag, Updated date at the bottom) or **Compact cards** (2 / 1 across, icon on the left, title and one line of details, no description).
- The old **Layout** setting is now **Arrange** (One list / Grouped by category). It is the same stored `layout` key, so nothing changes for saved blocks.
- New **Category A to Z** sort, ties by title A–Z, uncategorized last. It is offered in the editor’s **Order** and in the visitor **Sort by** list in all three styles. The visitor option is hidden when Arrange is “Grouped by category” (it would do nothing), unless the editor’s saved Order is already Category. It is also hidden when the block has fewer than two categories.
- Cards do not show the “Accessible HTML version” link (per Mike, every posted document is accessible). The field and the List output are unchanged. An editor note says so when a card style is picked and a document has that link.
- Card icons use Font Awesome from the meck theme (`meck/icon-fa`). Without the theme, a colored file-type tile shows instead.
- Upgrade: no update hook and no config change. Saved blocks have no `style` value, which is read as List, so they render exactly as before. Element ids do not change. The only visible change on a saved List block with two or more categories is the new “Category A to Z” choice in Sort by.
- Config schema: added `style`.

## 1.0.1 (Oct. 23, 2026)

- Fixed: the Document field showed a plain autocomplete instead of the Media Library on sites without the contrib media_library_form_element module. The block now has its own picker that opens the core Media Library dialog (Choose / Replace / Remove document).
- Document media types are found at runtime: core File-source types, and Acquia DAM types with a document asset type (PDF, Office, spreadsheet, presentation, generic). Image, video and audio types are left out.
- If Media Library is off or no document media type exists, the field falls back to an autocomplete with an editor note.
- Removed the unused DamBrowserPicker and its settings page. Update 10101 deletes the leftover `document_list.settings` config (run `drush updb`; nothing breaks if you do not).
- Saved blocks keep working; stored documents are unchanged.

## 1.0.0 (Oct. 23, 2026)

- First release: Document List Layout Builder block in “Mecklenburg Components”.
- Heading with level H1–H6, display style, highlight color and center align.
- Plain-text fields, server-side validation and editor-only notes.
- Tested on Drupal 10 and 11 with the meck theme CSS; axe 0 violations.
