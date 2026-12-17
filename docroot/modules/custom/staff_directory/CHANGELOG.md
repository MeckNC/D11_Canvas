# Changelog

## 1.7.3 – Dec. 17, 2026

- Drupal Canvas can offer this block (its settings are fully described). No change to pages.

## 1.7.2 – Dec. 15, 2026

- Photos with no focus of their own use the image's focal point. `StaffDirectoryMedia::image()`
  returns it as `position` for every component that uses it.

## 1.7.1 – Dec. 10, 2026

- Save contact: white text, no underline (A-2). The directory's link rule still applied to the
  Meck button, giving it dark blue text on solid blue (1.52:1); the rule now skips `.meck-button`.
- Hints under the search fields are 16px (A-8; were 14.7px).

## 1.7.0 – Dec. 9, 2026

Visual round 2 (BOCC home page):

- Small directories (12 people or fewer): with two or more divisions they open organized by
  division instead of A to Z, and the A to Z bar is not shown (it listed all 26 letters, most
  of them empty, and put single cards on their own rows). "Organize by" still offers A to Z.
- The directory fills its section column like the blocks around it (the 72rem cap is gone).
- Save contact is a Meck button (solid blue, meck_buttons) instead of the theme's red Secondary
  button with a blue outline. New dependency: meck_buttons.
- Email addresses in cards break only after the @ or before a dot, never in the middle of a word.

## 1.6.1 – Dec. 7, 2026

- Each person's email address shows as a mailto: link (Email row), and the phone link uses digits only (tel:7043361234). Only a valid 10-digit phone number is a link; anything else stays plain text. Phone and email links are at least 24px tall with a visible focus ring.

## 1.6.0 – Dec. 7, 2026

- One block holds up to 500 people (was 100; `StaffDirectoryData::MAX_PEOPLE`), so a large
  department's staff fit in one block, grouped by division. The paste box takes up to 200,000
  characters (about 500 rows); file import, Add and Replace use the same limit.
- Edit form: once a block has more than 25 people, they are edited 25 at a time, with Previous,
  Next and page buttons above and below the list ("Showing people 26 to 50 of 285"). The other
  people stay in the form state, so saving keeps everyone, and the form stays well under PHP's
  max_input_vars (1000 on Acquia).
- Saving: a long people list is stored compressed (`people_z`), so 500 people fit Layout
  Builder's 64 KB section column; normalize() unpacks it. Short lists are saved as before.
- Public page: every photo is loaded with one query per block, not one per person.

## 1.5.5 – Nov. 19, 2026

- The image picker is the DAM image picker (meck_component_base 1.5.7,
  `#dam_default`): the dialog opens on the Acquia DAM tab, DAM only on a site
  that has Acquia DAM; a saved image is kept. Requires meck_component_base
  >= 1.5.7. No saved value or config change.
- The photo picker (its own copy) offers the same tabs via
  `MediaPicker::dialogBundles()`, and focus returns to its button when the
  dialog closes (`data-mmp-dialog-return`).

## 1.5.4 – Nov. 17, 2026

DAM alt text follow-up (Mike chose A2: "fix the 9 components and the photo gallery to never use
the image name as alt text"; brief dam-alt-followup, Jarvis 4:11 PM ET).

- Image alt text comes from the shared `AltText::mediaAlt()` (meck_component_base 1.5.6): an
  Acquia DAM image uses its DAM description only; other images their own image alt. Never
  the media name, title or file name. `StaffDirectoryMedia` no longer falls back to the image alt
  copied from the title, the thumbnail alt, or the media name.
- No description: the alt is empty, so the existing "write alt text or choose Decorative"
  validation applies. Saved blocks and typed alt text are unchanged; no new update hooks.
- `StaffDirectoryMedia::mediaAlt()` (the photo's own alt the block form and the
  "Alternative text" choice use) also comes from `AltText::mediaAlt()` only.
- Requires meck_component_base 1.5.6 (`>=1.5.6`).

## 1.5.3 – Nov. 15, 2026

Muted gray (Mike approved; brief drewb-muted-gray-29-modules, Jarvis 9:17 PM ET).

- Muted text uses MeckNC Colors County 2020 Dark Grey #5d594d instead of the off-palette
  #565c65 (root `--meck-block-muted` reset and `var(--meck-block-muted, …)` fallbacks).
  7.0:1 on white (was 6.7:1); #5d594d is darker, so every light background gains contrast.
  Muted text on the 7 mid-tone tints keeps #3d4551 from meck_component_base.
- Unchanged on purpose: the 2px search field border stays #565c65 (not muted text).
- No update hook, no config change. Install: replace the module folder, then `drush cr`.

## 1.5.2 – Nov. 15, 2026

Hardcoded gray text now uses --meck-block-muted.

- Tints follow-up 2 (Checker, 2:35 PM ET): inactive A–Z letters that were a literal #5c5c5c now use
  var(--meck-block-muted, #565c65) (or the component muted variable that
  already points at it), so it reaches 4.5:1 on the 7 mid-tone tint
  backgrounds. Borders and backgrounds are unchanged.
- Install: replace the module folder, then `drush updb -y` and `drush cr`.
  No update hook, no config change; saved blocks render as before.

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
- The root .sdir resets the block roles; the default purple follows a
  .meck-colors--{group} section.
- Removed the unused .sdir--accent-primary-color-* rules and the unused
  --sdir-accent variable (no accent setting reads them).
- Text sizes equal to MeckNC Typography values use --meck-type-* tokens with
  fallbacks.
- The root also resets `--sdir-bar: initial`, so a nested copy never
  inherits a parent's card bar color.
- Requires `meck_component_base (>=1.5.0)`. Install: replace the module
  folder, then `drush updb -y` and `drush cr`. No update hook, no config
  change; saved blocks render as before.

## 1.4.5 – Nov. 14, 2026

- **Card top bar color** (MeckNC Colors picker, Addendum 17): one new
  setting for the colored bar on each person card in the Cards display (its 4px top bar). Only the bar; the card background
  and text are unchanged. It opens on the color the bar has always had
  (purple); that color prints nothing new, so saved blocks render the same
  HTML and keep their element ids. Another color prints the bar variable
  with a same-hex fallback, e.g. `var(--meck-county-2020-logo-blue,
  #001e62)`.
- Colors under 3:1 against the white card or the section background around
  it are refused with a message that names the background and the ratio
  (WCAG 2.2 1.4.11 non-text contrast). The default is never refused, so a
  saved block can always be saved again unchanged.
- No update hook: blocks without the setting use the default.

## 1.4.4 – Nov. 14, 2026

- **"Save contact" button text readable on a colored section.** The meck
  theme colors every `span` inside a white, faded purple or overlay gray
  section #333333, so the button text was #333333 on red #d93838 (2.75:1).
  It now takes the button's white (4.59:1). Fixes axe color-contrast
  (3 nodes on the sample page). CSS only.

## 1.4.3 – Nov. 14, 2026

- **Button color** and **Background** use the MeckNC Colors swatch picker.
  Saved values stay theme class names, so the markup is unchanged.
- County 2020 colors in the CSS are written as `var(--meck-county-2020-*,
  #hex)`, so a color changed on the MeckNC Colors page reaches this
  component; the fallback hex keeps today's look when the token CSS is
  missing.
- Update `staff_directory_update_10002` turns on MeckNC Colors. Requires
  `meck_component_base (>=1.4.2)` and `meck_colors (>=1.0.2)`.

## 1.4.2 – Nov. 14, 2026

- New and unset people default to "Use the image's own alt text" under
  each photo (was Decorative). Saved choices are unchanged; no update
  hook. The form still offers Decorative, which stays a good choice when
  the name next to the photo already says who it is.
- Photo alt text is read through `meck_component_base` `AltText::mediaAlt()`
  (DAM Alt Text, then DAM Description, then the previous image-field
  fallbacks). Depends on `meck_component_base:meck_component_base (>=1.4.1)`.


## 1.4.1 – Nov. 13, 2026

- **Watch how to update this component** now shows: the how-to video is
  added, so the button already wired at the top of the Layout Builder
  configure form (above Title) opens it in the shared accessible player.
- Ships the how-to video in this module: `howto/staff_directory.mp4` (2:06),
  `howto/staff_directory.vtt` captions and `howto/staff_directory.txt` transcript.
- No stored data or config changes; no update hook. Still depends on
  `meck_component_base` (heading library rules unchanged).

## 1.4.0 – Nov. 12, 2026

- Shared "Alternative text" radios under each person's photo (`meck_component_base` AltText): Use the image's own alt text (shows it) / Decorative (default, the name is next to it) / Write alt text for this block only, with a text field that shows and is required only for the last choice. Errors read "Person N: Alternative text: …". New key photo_alt_text; update hook `staff_directory_post_update_alt_text`.
- One shared "Import from Excel or CSV" group replaces "Import people from Excel" (server-side .xlsx upload, replace-only) and "Paste people from Excel or CSV": Choose file (.xlsx, .xls, .csv, read in the browser) or paste, Sheet, First row is headings, Preview, Add or Replace, Import. Columns matched by heading; the template and its ignored sample row are kept, instructions updated. StaffDirectoryXlsx and StaffDirectoryImport (and their CSS) are removed.
- Update hook `staff_directory_post_update_import_group`: bulk_replace becomes bulk_mode, bulk_headings on. Schema updated.
- Phone extensions are accepted (ext., extension, x, #; 1 to 6 digits): shown as 704-555-0123 ext. 12, dialed as tel:+17045550123,12, kept in the vCard.
- Field type 'radios' is now supported by the form builder, and radios no longer make an empty person count as filled in.
- Depends on `meck_component_base:meck_component_base (>=1.4.0)`.

## 1.3.2 – Nov. 12, 2026

- Headings use the shared heading API in `meck_component_base` 1.2.0 (`Heading::specFields()`, `Heading::resolve()` and the shared `HeadingSettingsTrait`). This module's own copy of `HeadingSettingsTrait` is removed.
- The "Title and intro" heading fields now have the shared labels and help: Title (optional), Heading level H1–H6, Display heading style (now also "Hidden (screen readers only)"), Highlight, Text align center and No heading.
- "No heading" now always means no heading. Before, a filled-in title still printed with it checked.
- Update hook `staff_directory_post_update_shared_heading_api` moves saved settings onto the shared keys, so existing pages keep the same heading text and level. A saved title with "No heading" checked keeps printing because "No heading" is turned off. Covers the block layout, Layout Builder defaults and overrides.
- Depends on `meck_component_base:meck_component_base (>=1.3.0)`.
- Repeating items are collapsible, with a summary line such as "Person 3: Ana · Diaz". A new, empty or invalid item opens on its own; the item the last Add, Move or Remove points to stays open.
- Items have "Move up", "Move down" and "Remove" buttons that name the item for screen readers (for example "Move up: person 2, …"), and "Add another person".
- Block Title is relabelled "Admin label (editors only)"; the core "Display title" checkbox is hidden. The editor note for an empty Title now says the Admin label is used. A "Watch how to update this component" link shows once the how-to video is added.
- Link fields use the shared link field (`meck_component_base` `LinkField`): start typing a page title and pick it, or paste a full web address. A picked page is saved as /node/ID, so no update is needed.
- Error messages name the field and say how to fix it, for example "Link: pick a page, or enter a full web address starting with https://." "About text formats" opens in a new tab. A failed Update no longer leaves an old status message on the form.
- Wording: "Leave empty" for "Leave blank", "button link text", plain color lists (no CSS class names or contrast-ratio jargon).
- The module's `ButtonStyles`, `FormattedText` now extend the shared copies in `meck_component_base` 1.3.0, so wording fixes land once. Class names are unchanged. Plain Poppy red is no longer offered as a button color (it fails contrast); saved Poppy red buttons show as Poppy red adjusted.
- The update hook keeps blocks whose level was saved in the old "h3" form at H2, because that is what they printed (the old code did not recognize "h3"). Found in the sandbox before/after comparison (node 176).

## 1.3.1 – Nov. 11, 2026

- Dropped the leftover sentence "The example people are made up: replace them" from the form intro, because new blocks now start empty. The editor note still flags leftover example people on blocks that already have them.


## 1.3.0 – Nov. 11, 2026

Admin usability fixes (Layout Builder block forms).

- Block form: the core block Title field is now labelled **Admin label (editors only)**, with a note on when visitors can see it. Heading help text says "Admin label" instead of "block Title".
- Heading fields use the same wording as every Meck component: **Display heading style**, **Highlight**, **Text align center**, **No heading** (the old "the page title already says it" moved into the help text), grouped in an open **Title and intro** section.
- Repeating items are collapsible sections, closed by default. The summary line shows the item's name ("Board 3" style while empty). A new or empty item, the item an Add/Move/Remove button just acted on, and an item with a validation error open automatically.
- The form is split into vertical tabs (Title and intro, People, Import from Excel, Paste people, Organize and filter, Display). Only the layout changed: every value keeps its key.
- New blocks start with one empty person instead of the three EXAMPLE people. Blocks already placed keep what they saved; the editor note still flags leftover example people.
- Shorter help text for "Paste people from Excel or a CSV file".
- Saved block settings keep the same keys and values; no stored data changes.

## 1.2.1 – Nov. 9, 2026

- Headings use the shared `meck_component_base/heading` library instead of this module's copy. Saved heading text, level, style, highlight and alignment are unchanged. Update hook `staff_directory_update_10001` installs `meck_component_base` on existing sites.

## 1.2.0 – Oct. 29, 2026

- **Photo focus ("face focus").** Under each person's photo picker in the block form, a new **Photo focus** fieldset shows the photo with a draggable focal dot, a live 60px round card preview and a status line. When a photo is picked or changed, the editor's browser finds the face and sets the focus at the center of the largest face ("Face found, focus set automatically."). Editors can drag the dot or use the arrow keys ("Focus set by hand."); **Reset to automatic** (shown only after a manual change) goes back to the detected focus. With no face the card keeps the 1.1.10 top crop ("No face found, using top crop. Drag the dot to set focus."). If the photo can't be read: "Could not read this photo; drag the dot to set focus."
- **Face detection runs only in the editor's browser.** MediaPipe Tasks Vision 1.2.0 (Apache-2.0) with the BlazeFace short-range model is bundled in `js/vendor/mediapipe/` (SIMD build, with LICENSE.txt and NOTICE.txt). No CDN, no API key, nothing is sent anywhere. It is loaded with a dynamic `import()` only after a photo is picked in this form. Wide photos are also checked in square sections, so small faces in group or landscape shots are found.
- **Storage:** three new keys per person in the block configuration: `photo_focus_x` and `photo_focus_y` (0–100, percent) and `photo_focus_mode` (`auto`, `manual` or `none`). They are in the config schema and survive Add person, Remove and Move up/down. No new entity or media types, no update hook.
- **Front end:** when a person has a focus, the round photo gets an inline `style="object-position: X% Y%"`. Without one it keeps `center 20%` from 1.1.10. Visitors load nothing new. The lightbox is unchanged (full image). Excel and paste imports set no focus.
- **Existing blocks render byte-for-byte the same.** The focus keys are left out of the seed for element ids, so ids and links don't change. Blocks saved before 1.2.0 show a **Find the face automatically** link in the form instead of running detection on open.
- **New route** `/staff-directory/focus-image/{media}` streams the picked photo at the "medium" image style size from this site, so the browser can read its pixels (Acquia DAM photos are on another domain). Editors only (configure any layout, administer blocks or a layout override permission), a CSRF token bound to the media id, and only image media the editor can view. Acquia DAM: the local medium derivative, then the Widen image over https (image types only, 5 MB cap, 10-second timeout, https redirects only), then the media thumbnail.
- **Server notes:** a site Content Security Policy needs `'wasm-unsafe-eval'` in `script-src` for the editor pages. `.wasm` must be served as `application/wasm` and `.mjs` as JavaScript (`js/vendor/mediapipe/.htaccess` sets this on Apache; check nginx and other servers). The MediaPipe runtime writes a few informational lines to the editor's browser console ("Created TensorFlow Lite XNNPACK delegate for CPU", WebGL notes); they are harmless.
- Run `drush cr` after updating.

## 1.1.10 – Oct. 29, 2026

- **Photo crop.** Round card and list photos now crop toward the top (`object-position: center 20%`, still `object-fit: cover`) so faces stay in frame on tall portraits. The lightbox still shows the full, uncropped image.

## 1.1.9 – Oct. 29, 2026

- **Photo lightbox.** Clicking or tapping a person's round photo opens one larger image (not a gallery) in a native `<dialog>` opened with `showModal()`. The backdrop is black at 88% opacity. The image fits within 90vw × 85vh (`object-fit: contain`, 12px corners). The caption shows the name and title, and the dialog is labelled by that caption. A visible **Close** button (usa-button style, X icon from the theme's Font Awesome or an inline SVG fallback, 44px target) gets focus on open. Esc, Close or a click on the backdrop closes the dialog, and focus goes back to the photo. Page scroll is locked while it is open.
- **Trigger:** only people with a photo get it. The photo is a link to the full image, and the script turns it into a `<button type="button">` named "View larger photo of NAME". Without JavaScript, or in a browser without `<dialog>`, the link just opens the image. Initials circles are unchanged. Hover adds a 2px #1a4480 ring, keyboard focus a 3px #1a4480 outline, and the cursor is zoom-in.
- **Image and alt text:** the large image is the original file (DAM: the original, capped at 2048px wide through Widen). It loads only when the dialog opens. Alt text is the media alt, or "Photo of NAME" when the media has none (also when the thumbnail is set to decorative).
- Reduced motion: no zoom, and the 0.15s fade is turned off. The dialog is hidden when printing; forced-colors uses system colors.
- No data, config, schema or route changes. New component prop `has_photos`. Run `drush cr` after updating.

## 1.1.8 – Oct. 29, 2026

- **LinkedIn icon now uses Font Awesome from the meck theme.** The link holds `<span class="sdir__li-icon fa-brands fa-linkedin" aria-hidden="true"></span>`, colored #0A66C2. That glyph is LinkedIn's blue square with the "in" knocked out to the white background. It is still 28px (32px font-size; the square is 0.875em) inside the 44×44 target. The hover ring (2px #0A66C2), the focus outline (3px #1a4480), the forced-colors rule and the accessible name "LinkedIn profile for NAME (opens in a new tab)" are unchanged. The color never changes.
- **How Font Awesome loads:** a new `staff_directory/fontawesome` library depends on `meck/icon-fa`. That is the theme's Font Awesome Pro 7.3.1 SVG+JS bundle, which registers the brands set (`fab`). The library is attached only when someone in the block has a LinkedIn link. No CDN is used. This works the same way as Data Stat Cards 1.3.0.
- **Fallback:** if the site's theme has no `meck/icon-fa` library (not meck, or meck without its buttons), `staff_directory_library_info_alter()` drops the dependency and the card keeps the 1.1.7 inline SVG mark, so the link is never empty. New `src/FontAwesome.php`; new `fa_icons` component prop.
- No data, config, schema or route changes. Run `drush cr` after updating.

## 1.1.7 – Oct. 29, 2026

- **Optional LinkedIn profile per person.** New builder field **LinkedIn profile URL (optional)**. Only `https://linkedin.com/in/…` or `https://www.linkedin.com/in/…` (and legacy `/pub/…`) profile links are accepted; `linkedin.com/in/…` without `https://` is fixed up, while `http://`, other hosts (including look-alikes such as `linkedin.com.evil.com`), company pages, user/password/port parts, spaces and quotes are rejected with a message. The query string (`?trk=…`, `utm_…`) and `#fragment` are removed and the link is saved as `https://www.linkedin.com/in/slug` (plain text, 255 characters max).
- **Card and compact list:** when set, a LinkedIn icon link sits on the same bottom row as Save contact, to its right (or alone if the person has no phone or email). The icon is LinkedIn's own blue mark (inline SVG: white "in" on a #0A66C2 rounded square, 28px, no Font Awesome brands needed) in a 44×44 target with 12px corners. Hover and focus never recolor it: hover adds a 2px #0A66C2 ring, keyboard focus a 3px #1a4480 outline. Accessible name "LinkedIn profile for NAME (opens in a new tab)", `target="_blank"`, `rel="noopener noreferrer"`. Save contact buttons still line up at the bottom of each card row; in the compact list the button column widens to 14.5rem when anyone has LinkedIn, and rows without it keep the slot empty so every Save contact lines up. Hidden when printing; forced-colors keeps the mark visible and uses Highlight for focus.
- **vCard:** the file adds `URL:` and `X-SOCIALPROFILE;type=linkedin:` lines with the profile link. The link travels as signed query parameter `u` (part of the HMAC), so changing, adding or removing it returns 404; the controller also re-checks it.
- **Paste and Excel import:** paste column 9 (after Department and Location) is LinkedIn; a header row containing "LinkedIn" puts that column anywhere. Excel import finds a LinkedIn column by header ("LinkedIn", "LinkedIn URL", "LinkedIn profile", "LinkedIn profile URL", each with "(optional)"). Bad links are flagged as a row problem. The template workbook has a new **LinkedIn** column (G) and an Instructions line.
- **AP Style dates:** `StaffDirectoryData::displayDate()` now defaults to AP Style ("Oct. 29, 2026", "March 3, 2026", "Sept. 8, 2026"); pass a PHP format to override. Changelog headings and the WCAG report use AP Style dates.
- Config schema adds `linkedin` (string) to the person mapping. No update hook: existing blocks simply have no LinkedIn value until one is entered.

## 1.1.6 – Oct. 29, 2026

- **Save contact now works on iPhone and iPad.** iOS Safari does not save `data:` link downloads, so the button now links to a new route, `/staff-directory/vcard`. It returns the same vCard 3.0 file with `Content-Type: text/vcard; charset=utf-8`, `Content-Disposition: attachment; filename="first-last.vcf"`, `X-Content-Type-Options: nosniff` and `Cache-Control: public, max-age=86400`. On iOS it opens the contact card with Add to Contacts (or Create New Contact). Android and desktop browsers download the `.vcf`, and Outlook can open it.
- **Stateless and signed.** The link carries only what the card already shows (first name, last name, title, division, phone, email) plus an HMAC-SHA256 signature keyed with the site's hash salt (`Settings::getHashSalt()`), checked with `hash_equals()`. A missing, wrong or tampered signature, a value over 255 bytes, an array value or a card with no phone and no email all return 404. The route is public (anonymous visitors use it), but it only serves cards this site rendered, so nobody can use it to make arbitrary files. Nothing is stored, and there is no ID to guess. GET and HEAD only.
- The `download` attribute is gone (it is not needed with the attachment header). The button's classes, icon, text, screen-reader text and styling are unchanged.
- The vCard content is unchanged: N, FN, ORG (Mecklenburg County;Division), TITLE, TEL;TYPE=WORK,VOICE, EMAIL;TYPE=INTERNET,WORK, CRLF line ends and 75-byte folding.
- New `staff_directory.routing.yml` and `src/Controller/StaffDirectoryVcardController.php`; `StaffDirectoryVcard` adds `url()`, `sign()` and `verify()`. No data, config, schema or update-hook changes. Run `drush cr` after the update so the new route is registered.

## 1.1.5 – Oct. 29, 2026

- Cards: the Copy email button is pinned to the top-right corner of each card (`position: absolute` in the card), so it never drops onto a line by itself after the name. The name area keeps room on the right (1.75rem, only when the button shows) so long names never run under it.
- The button is still right after the name link in the markup and tab order, with the accessible name “Copy email for NAME”. It stays a 14px teal (#00768A) glyph, now in a 32×32 px target with 12px corners, and the 3px focus ring is drawn inside the target so the card edge never clips it. The check mark and the “Email copied” announcement are unchanged.
- Compact list: the button sits in its own column right beside the name, top-aligned, so it can't wrap alone there either.
- The no-wrap last-word span from 1.1.4 (`.sdir__name-last`) is removed; names wrap normally. The mailto link still reads “NAME, email”.
- CSS, Twig and JS only. No data, config or PHP changes.

## 1.1.4 – Oct. 29, 2026

- Cards: the initials circle is 25% smaller. It goes from 80px to 60px (5rem → 3.75rem), and from 56px to 42px (3.5rem → 2.625rem) in narrow containers. The initials text shrinks to match (1.6rem → 1.2rem, and 1.2rem → 0.9rem), still white on #211746 (16.5:1). It stays a perfect circle and does not shrink in the flex row.
- The gap between the circle and the text in cards goes from 1rem to 0.75rem, so the name, title and facts get the freed space. The space above Save contact is unchanged.
- Card photos now match the initials circle: 60px (3.75rem), or 42px (2.625rem) in narrow containers, and stay round. Compact list photos are unchanged.
- The Copy email button never wraps onto a line by itself. The last word of the name, the hidden “, email” text and the button stay on one line (`.sdir__name-last` with `white-space: nowrap`, and no break opportunity before the button). The mailto link and its accessible name (“Leslie Rhodes, email”) are unchanged.
- The compact list has no initials circle. Changes are in the CSS and the Twig name markup only.

## 1.1.3 – Oct. 29, 2026

- **Copy email** is smaller. It is now a 14px (0.875rem) teal glyph sitting inline right after the name and lined up with the name text; when a name wraps, it follows the last line. The clickable target stays 24×24 px (transparent around the glyph, light teal on hover), with a 3px focus ring.
- **Copied state is now visible with Font Awesome’s SVG replacement.** The button has both icons in separate wrapper spans (copy and check). JavaScript only toggles `.is-copied` (and `data-sdir-copied`) on the button, and CSS shows the check, so it no longer depends on changing classes on an `<i>` that Font Awesome has swapped for an `<svg>`. The check shows for 4 seconds, and “Email copied” is still announced politely.
- **Cards:** Save contact buttons sit at the bottom of each card and line up across a row. Cards in a row are the same height, and the card content stays at the top. The compact list is unchanged.
- CSS, Twig and JS only. No data, config or PHP changes.

## 1.1.2 – Oct. 29, 2026

- **Save contact** (cards and compact list): the theme’s red button (`usa-button usa-button--secondary`, white on hover) with an address-card icon and “Save contact”; accessible name “Save contact for NAME”. Shown when the person has a phone or an email.
- It downloads a vCard 3.0 file named after the person (`leslie-rhodes.vcf`): FN, N, ORG “Mecklenburg County;Division”, TITLE, TEL;TYPE=WORK as nnn-nnn-nnnn, EMAIL. The card is built on the server when the block renders and set as a `data:` link, so it works without JavaScript. There is no new route, controller, file or entity type, nothing for anyone to request by ID, and it is cached with the block. Values are escaped (`\ , ;` and line breaks), lines are CRLF and folded at 75 bytes, and the file name is ASCII only.
- **Copy email**: a small teal (#00768A) icon-only button (fa-copy) right after the linked name, 32×32 px with 12px corners, accessible name “Copy email for NAME” and a 3px focus outline. On click it copies the address, shows a check for 3 seconds and announces “Email copied” in the block’s polite live region. It is in the markup with `hidden` and only JavaScript shows it, so it never appears when JavaScript is off; people without an email get no button.
- New `src/StaffDirectoryVcard.php`. No data, config, form or update-hook changes.

## 1.1.1 – Oct. 29, 2026

- Public display (cards and compact list, in every Organize by view): the email address line is removed. When a person has an email, their name is a `mailto:` link to it, with visually hidden text so it reads as “Leslie Rhodes, email”. A person without an email keeps a plain-text name.
- The name link uses the theme link color, underline and 3px focus outline. Heading levels are unchanged (the name is still a heading one level below its group).
- No data, config or form changes; the email field, import and paste are the same as 1.1.0.

## 1.1.0 – Oct. 29, 2026

- **Import people from Excel** (block form): upload an .xlsx file, preview the people grouped by division with counts and flagged problem rows (icon and text), then **Replace directory** or **Cancel import**. An import replaces everyone in the block; up to 100 people.
- **Download template (.xlsx)** ships in the module (`assets/staff-directory-import-template.xlsx`): Staff sheet (Division, First name, Last name, Title, Phone, Email) with one sample row that is ignored if left as is, and an Instructions sheet.
- The .xlsx file is read with PHP ZipArchive and SimpleXML (shared strings, inline strings, rich text, numbers, formulas). No Composer packages, no files saved on the server, no new entity or media types.
- Phones use one format everywhere: nnn-nnn-nnnn. Any way of typing 10 digits (or 11 starting with 1) is accepted and saved as 980-314-3366, linked as tel:+19803143366. 7-digit numbers, extensions and other values are flagged (Excel, paste box) or blocked with a plain message (manual entry). Numeric phone cells in Excel keep all digits.
- Update from 1.0.0: no update hook and no config change. Saved phones are reformatted when shown; a phone saved with an extension or fewer than 10 digits still displays, but must be fixed before that block can be saved again.

## 1.0.0 – Oct. 23, 2026

- First release: Staff Directory Layout Builder block in “Mecklenburg Components”.
- Heading with level H1–H6, display style, highlight color and center align.
- People entered in the block (first and last name, job title, division, department, phone, email, location, photo from the core Media Library picker; up to 100).
- Organize by name A to Z (with A–Z jump bar), job title or division; editor default plus a visitor **Organize by** select and optional **Division** select.
- Predictive **Filter people** combobox (ARIA 1.2) filtering only the people in the block, with suggestions, live counts and **Clear filter**.
- Cards or compact list display; background, optional site button.
- **Paste people from Excel or CSV**: plain-text bulk add (append or replace).
- Plain-text fields, server-side validation and editor-only notes.
- Tested on Drupal 10 and 11 with the meck theme CSS; axe 0 violations.
