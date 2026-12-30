# Changelog

## 1.2.0 – Dec. 30, 2026

- The site serves Roboto, Lato, Merriweather and Roboto Mono itself, so visitors' browsers no longer contact Google for them. They are the same files, made by `scripts/meck-fonts.php`. Another Google font, or a weight that is not here, still comes from Google.

## 1.1.7 – Dec. 19, 2026

- No "H2 bar: none" style: every H2 has the accent bar (update 10016).

## 1.1.6 – Dec. 15, 2026

- Body text is 18px (1.125rem), desktop and phones: Paragraph, Paragraph SemiBold, Bold, Italic,
  Underline, Code, Table cell, Table header, Caption, Form label, Form input and Form help. Update
  10015 raises these on every site when they are smaller; a larger size is kept. Headings and
  Small, Citation, Figcaption and Preformatted are unchanged. Replaces the 16px paragraph of 1.0.11.

## 1.1.5 – Dec. 10, 2026

- One heading scale (Mike, Dec. 10, UX/UI round 3): H2 2rem, H3 1.5rem, H4 1.25rem on desktop
  (32, 24, 20px) and 1.75rem, 1.375rem, 1.125rem on phones (28, 22, 18px), so H2 > H3 > H4 at
  every breakpoint. The shipped scale (2.5, 2.24, 1.99rem) made H3 and H4 nearly as large as
  H2. Update 10014 sets the scale on every site and the install defaults match; font, weight,
  color, line height and spacing are kept. H5 (1.125rem, 1.0625rem on phones) and H6 (1rem)
  step down below H4.

## 1.1.4 (2026-12-08)

- Bulleted and numbered lists stay at 1.125rem (18px). 1.1.3 had moved them to the paragraph size (1rem); that change is withdrawn. Update 10013 puts a list at 1rem back to 1.125rem; any other size is kept.

## 1.1.0 (2026-12-03)

- H2 is the County section heading: Roboto Bold 2.5rem (2rem on phones), line height 1.25, County 2020 Teal, with the accent bar (drawn by the theme). Update 10009 moves sites still on the shipped H2 to it; a changed H2 is kept.
- The Component heading style is removed (update 10009): every H2, in text or a component section heading, follows H2.
- "Live sample in the site theme" on the Typography page: an iframe of /admin/config/mecknc/typography/sample, rendered in the front-end theme, shows text headings and component section headings exactly as on the site.
- H2 accent bar color classes: one class per palette color (meck-bar-{group}-{color}, such as meck-bar-county-2020-teal, plus meck-bar-none), written into the generated Typography stylesheet and listed on the Typography page under "H2 accent bar colors for text editors", so a text H2 can match a component's bar.

## 1.0.13 (2026-11-25)

- Mobile line height for H1 (was 1.104) and H5 (was 1.174) is now 1.2, the bottom of the WCAG 1.2–1.3 heading range. Clears the status report warning.

## 1.0.12 (2026-11-21)

- Drupal 11 readiness: replaced deprecated FileSystemInterface::EXISTS_REPLACE with FileExists::Replace; no feature changes. Built on typo-r1c 1.0.11.

## 1.0.11 (2026-11-17) - Meck Typography Round 1

Locked by Mike, Nov 17, 2026 10:11 AM ET. Follows Figma (Park Explorer,
vwZsh9hNkuvWzp70kXMIfX) where it defines a value; the rest comes from the
current meck theme build. Built on 1.0.10 (Form gray) plus the font preview
fix below.

- Headings: H1 Figma 48/58 (3rem / 1.208), H6 Figma 24/28 (1.5rem / 1.167).
  H2-H5 and all mobile sizes from the current theme build, so H1 > H2 > ...
  > H6 strictly: desktop 48 / 39.84 / 35.84 / 31.84 / 27.84 / 24 px, mobile
  39.84 / 35.84 / 31.84 / 27.84 / 23.84 / 19.84 px. All Roboto Bold, color
  County Dark Blue `#213F7D` (the theme's heading color).
- Paragraph 16px / 24px (1rem / 1.5; Mike changed Figma's 18/24), also for
  Paragraph SemiBold, Bold, Italic and Underline. Lead 18px (1.125rem),
  Roboto, `#213F7D`. Small 14px (0.875rem).
- Body font Roboto (Figma): every style that used Lato, and the form label
  and input (Merriweather), now use Roboto. Blockquote keeps Merriweather
  italic; code and pre keep Roboto Mono.
- Buttons: regular capitalization (`text_transform: none`), line height 1.2,
  Roboto SemiBold 1.25rem (theme). White on Teal `#337687` 5.14:1.
- Link and link focus text: County 2027 Dark Teal `#1B3B3B` (closest palette
  color to `#00768A` that passes 4.5:1 on white and every surface-alt).
  Focus ring `0.25rem solid #2058CA` (Bright Blue; closest palette color to
  `#2491FF` that passes 3:1 on every surface-alt). Visited link `#54278F`
  (kept by Mike). Link hover `#211746` (unchanged).
- Table cell `#1B1B1B` (not a palette color) -> County 2027 Black `#000000`.
- Form help text keeps County 2020 Dark Grey `#5D594D`, the closest MeckNC
  Colors palette gray that passes WCAG AA (Round 1 item 4; Checker, Nov 17):
  7.00:1 on white, 5.89:1 on `#E6ECF6`, 4.79:1 on `#B8DCE1`, 6.04:1 on
  `#EFEEED`. Its `color_token` is now `county_2020/dark_grey` and its font
  Roboto. The meck theme help text (`.usa-hint`, was `#a1a1a4`, 2.58:1)
  now uses this color.
- Color tokens: each style's `color_token` now names the MeckNC Colors
  palette color of its stored hex as `group/color` (for example
  `county_2027/county_dark_blue`), so token and stored value agree.
  Visited (`#54278F`, not a palette color) has none.
- Fonts: Merriweather and Roboto Mono use their Google Fonts family names
  (`Merriweather`, `Roboto Mono`); the meck theme no longer self-hosts
  "Merriweather Web" and "Roboto Mono Web", so each font loads once.
- `meck_typography_update_10007` applies all of this to an existing site,
  only where a value is still its 1.0.10 seed. `meck_typography_update_10005`
  now uses fixed 1.0.8 targets (it read config/install before).
- Install: replace the folder, `drush updb -y`, `drush cr`.

### Font preview fix (ported)

- Ported from the box build of the font preview fix (commit 84ecddef, built
  on 1.0.9), onto this branch's 1.0.10 (Form gray). Same code: the
  Typography page font card samples render in their own font (render array
  + `data-meck-stack` instead of `#markup` with a stripped `style`), and the
  style card specimens read that stack. `admin` library version 1.0.10.
  Admin page only. Released as part of 1.0.11.

## 1.0.10 (2026-11-15)

- Off-palette gray replaced (Mike, Nov 15, 2026 8:10 PM ET): Form help
  text color, Form input color and the Form input border
  `1px solid #565C65` now use MeckNC Colors **County 2020 Dark Grey
  `#5D594D`** (7.00:1 on white). `#565C65` is not a palette color. Dark
  Grey is the closest base palette color to it that passes 4.5:1 on white
  (CIEDE2000 12.3). Runners-up: County 2020 Black `#333333` (14.6, 12.63:1)
  and County 2027 Teal `#337687` (16.3, 5.14:1).
- `color_token` stays `text-muted`. County 2020's `text-muted` role is Dark
  Grey (and its `border-strong` role too), so the hex and the token now name
  the same palette color.
- `meck_typography_update_10006` changes each of the 3 values only while it
  is still `#565C65` (any letter case; border spacing ignored). A site that
  picked its own color or border keeps it. It refreshes the two card notes
  only while they are the 1.0.9 seed notes and sets `color_token` to
  `text-muted` only where it is empty or already `text-muted`. With MeckNC
  Colors enabled it changes nothing if `#5D594D` is not in the site's
  palette. It rebuilds the tokens file. Running it again changes nothing.
- 1.0.9 picker mapping: the Form help and Form input seeds now show as the
  palette color County 2020 Dark Grey, not as "Current color (not in MeckNC
  Colors)". A site that kept `#565C65` still sees that entry.
- config/install has the new values, so a fresh install needs no update.
- Built on 1.0.9 (module tree 5c096e4c). Install: replace the folder,
  `drush updb -y`, `drush cr`.

## 1.0.9 (2026-11-15)

- Style Color fields use the MeckNC Colors button + dialog picker
  (`#type meck_color_picker`, meck_colors 1.1.x) instead of a hex text box,
  on the Typography page (base palette colors) and on the style edit form
  (palette colors and shades). Mike, Nov 15, 2026 7:05 PM ET.
- Stored config is unchanged: `color` is still a `#RRGGBB` hex (or '').
  The picked ref is turned back into its hex on save (`PaletteColor`), so
  the token CSS and the front end do not change. No update hook.
- A saved hex shows as the palette color with the same hex (base before
  shades; site default group, then County 2020, then the rest). A hex with
  no palette color (seeds: Form help / Form input `#565C65`, Table cell
  `#1B1B1B`) is offered as "Current color (not in MeckNC Colors)" and kept
  unchanged until an editor picks a palette color.
- WCAG 2.2 contrast notes unchanged (card notes and save message). The
  live specimen reads the picked swatch's hex.
- Without meck_colors the Color fields are the 1.0.8 hex box (no new
  dependency).
- Built on 1.0.8 (module tree 808e1356). Install: replace the folder,
  `drush cr` (no `updb` needed).

## 1.0.8 (2026-11-15)

- Heading and body sizes (Mike, Nov 15, 2026 5:15 PM ET: addendum 6 items
  1-3 released; everything else stays held). Figma (Park Explorer
  `vwZsh9hNkuvWzp70kXMIfX`, node `1:4114`) wherever it defines a value,
  Jarvis's recommendations elsewhere:
  - H1 3rem / 1.208 (Figma 48/58) and H6 1.5rem / 1.167 (Figma 24/28):
    already seeded, unchanged.
  - H5 desktop 1.46rem / 1.458 -> 1.625rem / 1.308 (26px, keeps 34px line
    box) so it is larger than H6.
  - Mobile H3 1.24rem / 1.915 -> 1.375rem / 1.3, H4 0.98rem / 1.5 ->
    1.3rem / 1.3, H5 0.85rem / 1.5 -> 1.2rem / 1.3, so H1 > ... > H6 on
    mobile too (H6 mobile 1.1rem is not shrunk).
  - Paragraph 1.125rem / 1.333 (Figma 18/24): unchanged; the WCAG note
    (line height under 1.5) stays.
  - Lead 0.98rem -> 1.125rem (18px) desktop and mobile.
  - Small 0.875rem (14px): unchanged; the WCAG note (under 16px) stays.
- config/install has the new values (preload, addendum 8), so a fresh
  install after an IDE reset needs no re-entry.
- `meck_typography_update_10005` sets them on existing sites, only where a
  value still has its 1.0.6 seed (an editor's change is kept and listed),
  and refreshes the 9 style notes while they are the 1.0.6 seed notes. It
  rebuilds the tokens file. Running it again changes nothing. It runs
  after 1.0.7's `meck_typography_update_10004` (Form help color) and never
  reads or writes the form_help style, so `#565C65` is kept.
- Heading order check is strict: a heading the same size as the one above
  it now warns too ("H5 (24px) is the same size as H4 (24px)").
- Docs: the meck theme now reads the heading, paragraph, lead and small
  size and line-height tokens through a separate theme change (branch
  `meckco-theme/typography-vars`); README, info description and status
  report text updated.
- Built on 1.0.7 (Form help `#565C65`, update 10004), which stays as it
  is. Not changed (held): visited link, button caps and line height,
  addendum 7 items, duplicate fonts.
- Install: replace the folder, `drush updb -y`, `drush cr`.

## 1.0.7 (2026-11-15)

- Contrast fix (Mike, Nov 15, 2026 ~5:00 PM ET: "fix the contrast issue
  now", ahead of the Nov 21 typography work): the seeded "Form help text"
  style color was the meck theme hint gray `#A1A1A4`, 2.58:1 on white, which
  failed WCAG 1.4.3 (4.5:1) and axe color-contrast on the Typography tab
  (its specimen). New installs now seed `#565C65`, the MeckNC muted gray
  (`--meck-block-muted`, the same color the Form input style uses), 6.74:1
  on white. config/install/meck_typography.style.form_help.yml: color and
  note only.
- `meck_typography_update_10004` changes the existing form_help color to
  `#565C65` only while it still equals `#A1A1A4` (any letter case), then
  rebuilds the tokens file. A site that set its own color keeps it. No
  other style, field or setting changes. Running it again changes nothing.
- New test `MeckTypographyUpdate10004Test` (old seed updated, lower case,
  customised color kept, deleted style left alone, rerun no-op);
  `MeckTypographyKernelTest::testSeedWarnings` now expects no seed text
  contrast note; `AccessibilityTest` checks `#565C65` passes;
  `MeckTypographyExchangeTest` expects module_version 1.0.7.
- Install: replace the folder, `drush updb`, `drush cr`.
- The Typography tab how-to video (recorded on 1.0.6) still shows the old
  Form help text card (`#A1A1A4`, "Text contrast is 2.58:1") for about a
  second while it scrolls to Save styles. Not re-recorded.

## 1.0.6 (2026-11-15)

- How-to videos (Mike, Nov 15, 2026 1:57 PM ET): each tab (Typography,
  Tokens, Site token overrides, Export, Import) has a folded "Watch how-to
  video: <tab> tab (n min)" panel at the top. Inside: short directions,
  then the shared meck_component_base player (the same "Watch" button and
  captioned video dialog with transcript that the component forms use;
  theme hook `meck_howto_video`, library `meck_component_base/howto`), then
  an "Open video in a new window" link. The panel is a core details
  element, folded shut by default, keyboard operable (Enter/Space,
  aria-expanded). New class `HowtoTabs`; `hook_form_alter()` adds it to
  the 4 tab forms and `TokensController` adds it to the Tokens page. No new
  player code.
- New library meck_typography/howto_tab (js/howto-tab.js): keeps the panel summary's
  aria-expanded in step with the details toggle. Core details-aria.js
  computes it from the open attribute's value, so closing a natively
  opened details with Enter or Space left aria-expanded="true" (a core
  bug that also affects other details elements; only the panel is fixed).
- Ships `howto/meck_typography_{typography,tokens,overrides,export,import}`
  `.mp4` with `.vtt` captions and `.txt` transcripts (lengths:
  typography 1:15, tokens 0:46, overrides 0:56, export 0:30, import 0:47). Recorded on a box sandbox with example data; nothing
  was saved.
- New test `HowtoTabsTest`.
- No typography setting, seed config, schema or update hook change
  (typography setting work is held until Nov 21). Install: replace the
  folder, `drush cr`.

## 1.0.5 (2026-11-15)

- Admin menu (Mike, Nov 15, 2026 12:16 PM ET): MeckNC Typography is now
  under Admin > Appearance (parent `system.themes_page`). Same paths
  (`/admin/config/mecknc/typography/...`) and permissions. The old
  "MeckNC" link under Configuration is gone; its path /admin/config/mecknc
  now redirects to Appearance (an empty admin page would be a 403), and
  the hook that hung this link under meck_colors' MeckNC link is removed.
- `meck_typography_update_10003` rebuilds the router and menu links,
  removes a saved menu override of the link or of the old parent, and
  moves any custom menu link under the old parent to Configuration
  (nothing is deleted), so `drush updb` alone moves it. A fresh install
  gets it from meck_typography.links.menu.yml. No config changes.
- Install: replace the module folder, then `drush updb -y` and `drush cr`.

## 1.0.4 (2026-11-14)

- Import preview: rows that will be **removed** are listed first (14a).
- Import errors: plain quotes instead of `&quot;` (14b).
- Google Fonts only by source (14 update, Mike: "only use google fonts"):
  - The 4 seed fonts (Lato, Merriweather, Roboto, Roboto Mono) have
    source `google` in config/install.
  - `meck_typography_update_10002` sets source = google on those 4 fonts
    on existing sites; nothing else changes (family, stack, weights,
    notes, styles, settings). A deleted seed font is not recreated.
    Running it twice changes nothing.
  - The public loader loads a font only when its source is `google`; a
    Google Fonts family name alone no longer counts.
  - No double download: families the active theme already loads
    (`@font-face` in its global libraries, or a Google Fonts link there)
    are left out of the css2 request. The meck theme self-hosts Lato, so
    Lato is left out there. New page cache context `theme`.
- JSON export/import unchanged apart from `module_version`; `drush
  meck-typography:export` works as before.

## 1.0.3 (2026-11-14)

- Google Fonts on the public site (Mike's addendum 13). New library
  `meck_typography/google_fonts` builds ONE `css2` request for the Google
  fonts that visible type styles use, with only the weights and styles they
  use, `display=swap`, and preconnects to `fonts.googleapis.com` and
  `fonts.gstatic.com` (crossorigin). Added by `hook_page_attachments` on
  non-admin routes only; no request when no Google font is in use or the
  setting is off.
- A font counts as Google when its source is "Google Fonts" or it has a
  Google Fonts family name. Weights a font does not offer are skipped;
  italics only when the font offers italic. Family names are checked
  (letters, digits, single spaces) before they reach the URL; the font
  form and JSON import refuse unsafe names.
- New setting **Load fonts on the public site** (`load_fonts`, on by
  default, in config/install and the schema). Update
  `meck_typography_update_10001` turns it on for existing sites
  (run `drush updb`).
- Cache: page attachments carry `config:meck_font_list`,
  `config:meck_type_style_list`, `config:meck_typography.settings` and
  `meck_typography_tokens` plus the `route` context; saves invalidate
  `library_info`, so edits refresh the request.
- JSON export/import includes `load_fonts` (still `schema_version` 1); an
  older file without it keeps the site's current value.
- The meck theme is NOT rewired to the type styles (addenda 6 and 7 stay
  on hold): loading the fonts alone does not change what visitors see.
- 1.0.2 was never pushed on its own; this release includes it.

## 1.0.2 (2026-11-14)

- JSON export and import (Mike's addendum 12). New **Export** and **Import**
  tabs under `/admin/config/mecknc/typography` (permission
  `administer meck typography`) and `drush meck-typography:export [path]`.
- One file holds every font family, type style and the site settings, with
  `schema` `meck_typography.export`, `schema_version` 1, the module version
  and the export date.
- Import checks the file, shows a preview and writes only after
  **Apply import**. Items not in the file are kept; removing them is a
  separate checkbox, off by default. Invalid files list their errors and
  change nothing.
- Same `src/Exchange` code as meck_colors 1.0.3 (own namespace, no new
  dependency). No seed value, look or schema change; addenda 6 and 7 stay
  on hold. No update hook (run `drush cr`).
- Tests: kernel round trip, invalid files, preview, no deletes by default;
  functional access, download, preview and confirm.

## 1.0.1 (2026-11-14)

- Test only: `MeckTypographyFreshInstallTest` installs the module fresh
  (as after an IDE reset) and checks that every font, style and setting in
  `config/install` is in place with its seeded value (4 fonts, 33 styles,
  settings) and that the tokens stylesheet is written. No seed value,
  code or look changes (Mike's addenda 6 and 7 stay on hold).

## 1.0.0 (2026-11-14)

- First release: font and style config entities, Adobe Fonts-style admin
  page with live specimens, 3-layer typography tokens, WCAG 2.2 warnings.
- Seeded Roboto from the Park Explorer Figma and Lato, Merriweather and
  Roboto Mono from the meck theme.
- Installing the module does not rewire the theme or change front-end look.
