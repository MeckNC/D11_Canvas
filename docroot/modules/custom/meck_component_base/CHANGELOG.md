# Changelog

## 1.12.1 – Jan. 1, 2027

- A picture description that is only a file name ("Mow Green.png, Air Quality document") counts as none, so screen readers do not read it.

## 1.11.0 – Dec. 30, 2026

- On pages with a hero photo, the scripts (Tag Manager too) also wait until it shows: four seconds at most, or until someone taps or types. A slow phone now shows the photo in under 2.5 seconds every time. A visitor who leaves before the photo shows is not counted in Google Analytics.

## 1.10.1 – Dec. 30, 2026

- Browsers keep to HTTPS for a year (Security Kit's Max-Age), as on the live sites. It was 17 minutes. `drush updb` sets it on each site.

## 1.10.0 – Dec. 30, 2026

The hero photo first, so a slow phone shows a page sooner. For people who are not signed in:

- The full style sheets and the photos lower on the page wait until the hero photo shows, four seconds at most. Without JavaScript nothing waits.
- The hero photo comes from this site. It stays in Acquia DAM: the site makes a copy when a browser first asks, makes a new one when the photo changes in the DAM and removes old ones after 30 days. If a copy cannot be made, the browser gets the photo from the DAM.

## 1.9.0 – Dec. 30, 2026

- Visitors' pages carry the styles they use, so a page shows without waiting for the style sheets; those load behind it. A page looks the same. Signed-in people get pages as before. To turn it off: `$settings['meck_page_styles'] = FALSE;`.

## 1.8.1

- Phones no longer load the desktop-size hero photo as well as their own.

## 1.8.0 – Dec. 30, 2026

What ScanGov, an outside grader of government sites, checks:

- Social cards get the site name, a picture (the page's photo, else the County logo) and its description when the page has none.
- The home page is marked up as a government organization.
- A short content security policy: only the site itself may show its pages in a frame, plug-in content comes only from the County, HTTPS only. Scripts are not limited. A Security Kit policy is used instead when one is set.
- /.well-known/security.txt, once a Security contact is saved on Keys and settings (on the County's main site, for every site).
- The hero photo starts loading at the very top of the page.
- Google Fonts no longer hold up the first paint.
- `ImageSizes` leaves Canvas's own list of sizes out of photo addresses.

## 1.7.3 – Dec. 20, 2026

- ComponentColors::canonical() reads `meck/none` (Canvas's "no color"), "0" and "undefined" as no color.

## 1.7.2 – Dec. 19, 2026

- AltText::mediaAlt() returns the photo's alt text in the page's language once
  it is translated (stored by meck_canvas); until then the English text.

## 1.7.1 – Dec. 19, 2026

- "Alt text for this block" gets a "Suggest alt text (AI)" button (Meck AI
  Editor) for editors allowed AI help, in every image picker.

## 1.7.0 – Dec. 16, 2026

- Design tokens for cards and icons in `css/tokens.css`, on every page: space, corners, card padding, gaps
  and border, icon and icon circle sizes, icon card label, focus ring. See "Design tokens" in README.md.

## 1.6.14 – Dec. 16, 2026

- `ImageSizes::heroQuality()`: the large hero photos from Acquia DAM use quality 80.

## 1.6.13 – Dec. 16, 2026

- `ImageSizes`: the srcset of an Acquia DAM or uploaded image, so each screen loads the size it needs.

## 1.6.12 – Dec. 15, 2026

- `ImageFocus`: the focal point an editor set on an uploaded or Acquia DAM image, as a CSS
  `object-position`, for components that crop in the browser.

## 1.6.11 – Dec. 12, 2026

- #988: `GridColumns::balanced($columns, $count, $max)` picks a card grid's column count so the
  last row never holds one lone card (7 in 3 → 4 + 3, 4 in 3 → 2 + 2, 5 in 4 → 3 + 2), keeping
  the editor's choice when no nearby count helps. Unit test `GridColumnsTest`.

## 1.6.10 – Dec. 10, 2026

- robots.txt keeps crawlers off search results (`Disallow: /search?`). The old `/search/` rule
  did not match `/search?keyword=…`. A bare `/search` prefix is not used, because it would also
  block pages such as /search-and-rescue.

## 1.6.9 – Dec. 9, 2026

- Shared block width (Mike, Dec. 9): `BlockWidth` gives a block the Meck Text block's "Width in
  the column" (100%, 75%, 67%, 50%) and "Place the block" (Left, Middle, Right), with the
  `block_width` library. On phones a block always fills its column. Used by the Google Map,
  Photo Gallery and YouTube video blocks.

## 1.6.8 – Dec. 7, 2026

- ApDate (#586): timeSpan() ("6 to 8 p.m.", "11:30 a.m. to 1 p.m.", "noon to 1:30 p.m."),
  dateThisYear() ("Tuesday, Dec. 8", the year only when not this year) and secondsToYearEnd()
  for cache max-age; stamp() (#570): "Dec. 7, 1:20 a.m.".

## 1.6.7 – Dec. 7, 2026

- XML sitemap: a post-update puts the public content types in each site's default sitemap
  (Meck Page, News, Event, Service, Facility, Park, Historic Property and Global; index on,
  priority 0.5, weekly, no images) and queues a rebuild. Safe to run again. Only published
  content is listed (Simple XML Sitemap's own rule). The legacy types (page, news, service,
  facility, global, ordinance; none published on Stage) are left out.
- /robots.txt is served by the module: the same rules as the old static file
  (assets/robots.txt) plus "Sitemap: https://<this site>/sitemap.xml". The static
  docroot/robots.txt is removed, since one file could not name each site's sitemap.

## 1.6.6 – Dec. 7, 2026

- New ContactLinks: emails and US phone numbers in plain text become mailto: and tel: links (digits only in the href), with hidden context ("email for NAME") for screen readers; anything else stays escaped text.

## 1.6.4 – Dec. 2, 2026

- AQ Widgets: every block in that category (including Air quality, from
  meck_air_quality) is left out of Layout Builder and Block layout except
  on the Air Quality site. Placed blocks keep rendering.

## 1.6.3 – Dec. 2, 2026

- Acquia DAM media dialog: the Category dropdown opens over the results
  instead of being cut off behind the images (Gin Layout Builder hid the
  filter form's overflow).

## 1.6.2 – Dec. 2, 2026

- One Layout Builder category, "MeckNC Components", for every Meck block
  (it replaces "Meck", "Meck Components" and "Mecklenburg Components";
  hook_block_alter()). Meck single-directory components use the same
  group.
- Layout Builder's "Lists (Views)" no longer offers the county's older
  search listings (News, Event, News event, Services, Facilities and
  Department listing; replaced by the Meck components) or the core and
  contrib views (Archive, Recent content, Who's new, Who's online,
  Editoria11y, Moderation Dashboard). Blocks already placed keep
  rendering; new views still show.

## 1.6.1 – Dec. 1, 2026

- Gutter: Meck Gradient Hero is self-contained (full width by design).
- Tests brought up to date: version checks are minimums; the color-field
  check installs core date formats and allows approved Meck Button styles,
  gradient presets and alert kinds; the gutter check leaves out theme
  header and footer region modules (meck_regions, meck_footer_blocks); the
  gray-text check leaves out miniOrange's oauth_server_sso.

## 1.6.0

- Component buttons are Meck Buttons. With meck_buttons installed, `ButtonStyles::build()` returns `meck-button`, a style (`meck-button--solid` for Primary, `meck-button--white` for Secondary and Primary on dark background) and a tone. The theme color is Orange; a County color becomes the nearest Meck tone (`ButtonStyles::tone()`). Saved block settings are unchanged. Without meck_buttons the USWDS classes are still used.

## 1.5.11

- Media picker: `#mmp_extra` adds controls under a picked image (Meck Hero's photo focus uses it), and `#mmp_changed` is called after a pick or Remove. Both take a static callable string.

## 1.5.10

- Show DAM document previews in the Media Library tile grid.

## 1.5.9

- Add the shared DAM document list and file type filter. Show DAM description as the only alt text source on Acquia DAM: Image forms.

## 1.5.8 – Nov. 20, 2026

Consolidated DAM build (Mike, Nov. 20, 2026 5:14 PM ET): DAM round 2 (queue
line 55, decision B) plus the DAM document picker (queue line 57; the
pickers live in document_list 1.5.3 and project_status_tracker 1.3.5).

- New post update `meck_component_base_post_update_dam_image_asset_description`
  (new `DamDescriptionField`): the "Acquia DAM: Image" media type
  (`acquia_dam_image_asset`) gets the same Description field as "Acquia DAM
  Image" (`field_acquiadam_asset_descrip`, long text), mapped from the DAM
  `description` metadata, a 5-row textarea in its edit form and hidden in
  the Media Library add form. Its images then get alt text from the DAM
  description (the existing description-only rule, `AltText::mediaAlt()`).
- Config only: no media item is written, so saved values do not change.
  Acquia DAM fills the field when it creates a media item or syncs an
  asset. A site without `acquia_dam_image_asset` is left alone; an existing
  `description` mapping to another field is kept.
- Decision C (render the DAM description as alt) is accepted with no change.
- No PHP change to the picker, no CSS or JavaScript change.

## 1.5.7 – Nov. 19, 2026

DAM image picker as the default (queue items 43 + 43a; Mike's feature lock,
Nov. 19, 2026).

- New `'#dam_default' => TRUE` on `meck_media_picker` (or
  `MediaPicker::damImage($element)`, or the new last argument of
  `MediaPicker::specElement()`): the Media Library dialog opens on the Acquia
  DAM image tab. On a site that has Acquia DAM image media types the dialog
  offers only those (no upload tab); a site without them keeps every allowed
  type. DAM types are found with the same rule as `AltText::isDam()` (an
  Acquia DAM source, or the DAM description / DAM Alt Text field). The DAM tab
  is the usual Media Library list, so DAM images already on the site are
  listed. New helpers: `dialogBundles()`, `damBundles()`, `isDamType()`,
  `chooseHelp()` (the help sentence says "pick an Acquia DAM (Widen) image"
  when only DAM is offered; otherwise it is unchanged).
- Saved values do not change: a saved image of any allowed type (for example
  a local Image) is still shown, kept and saved; only the dialog's tabs
  change. Without `#dam_default` nothing changes.
- Accessibility fix: closing the dialog without a pick (Escape, X) left focus
  on the page body. New `js/media-picker.js` (library `media_picker` 1.5.7)
  returns focus to the button that opened it. A component's own picker can
  join with `data-mmp-dialog-return`.
- No config change, no update hook, no CSS change.

## 1.5.6 – Nov. 17, 2026

Picking a DAM image fills the alt text from its DAM description, never its
title.

- Bug (Mike, Nov. 17 3:41 PM ET): the alt text came from the DAM image's
  TITLE, not its DESCRIPTION. `AltText::mediaAlt()` used the DAM Alt Text
  field (`acquia_dam_alt_text`) first, then the image alt; when those hold
  the title, the description was never used. Fix: a DAM image's alt text is
  its DAM description (`field_acquiadam_asset_descrip`) only. DAM Alt Text,
  the image alt and the title are never used; an empty description gives no
  alt, so the required / Decorative rule applies. Other (non-DAM) media keep
  their own image alt, but an alt that is just the media name never counts.
  `AltText::isDam()` is new; `AltText::preferredMediaAlt()` is deprecated
  (no longer used, kept for callers).
- Bug (Mike, Nov. 17): after picking a DAM image in the shared image picker,
  the "Alternative text" radios kept showing the old state ("Use the image's
  own alt text", with no text), so the DAM description never appeared. The
  picker's refresh replaced only the picker; the radios under it were not
  updated until the form was opened again. Saving already used the
  description (`AltText::mediaAlt()`, since 1.4.1); the form did not show it.
- Fix: the picker's refresh now also sends `meckAltPicked`
  (`Drupal\meck_component_base\Ajax\AltPickedCommand`). `js/alt-text.js`
  rewrites the "Use the image's own alt text" label of the radios that
  follow the picker ("shows: 'DESCRIPTION'", or "this image has none"), and
  the announcement after a pick adds "Alt text from the image: …".
- Pre-fill: choosing "Write alt text for this block only" with an empty
  field fills it with the image's alt text (the DAM description), and the
  editor can edit it. Text the editor typed is never
  replaced. Text that was only pre-filled follows a new pick. An empty
  description keeps the field empty, so the required / Decorative rule is
  unchanged. Radios carry the image's alt in `data-meck-alt-media`.
- Rendered alt: blocks saved with "Use the image's own alt text" now show
  the DAM description (before: DAM Alt Text when set). Saved values are
  unchanged.
- No saved value changes: nothing is written on the server, and the text
  field is only filled when "Write alt text" is chosen. Library
  `alt_text` 1.5.6 now depends on `core/drupal.ajax`; the picker attaches it.
- Every component that uses the shared picker with `AltText::elements()` or
  `AltText::decorate()` gets the fix; no component change.
- Tests: kernel DamAltPrefillKernelTest; test module
  `meck_component_base_alt_test` (hidden) for the box e2e.
- No update hook, no config change. Install: replace the module folder,
  then `drush updb -y` and `drush cr`.

## 1.5.5 – Nov. 15, 2026

Muted text is palette County 2020 Dark Grey #5d594d.

- Muted gray (Mike, approved 8:53 PM ET): `ComponentColors::MUTED_TEXT`
  changes from #565c65 (USWDS gray-50, not a MeckNC Colors palette color) to
  palette County 2020 Dark Grey #5d594d (7.00:1 on white; was 6.74:1). Same
  color as MeckNC Typography 1.0.10's form text and responsive_table_builder
  1.6.4's muted labels.
- Contrast: checked on every palette background the picker offers (and their
  shades). Where #5d594d keeps 4.5:1 it is used. On the 7 mid-tone tints it
  does not, so they keep the darker #3d4551 (4.56:1 to 6.15:1), as since
  1.5.1. The lowest #5d594d background is Light Turquoise 50 #b8dce1 at
  4.79:1 (was 4.61:1). The background picker offers the same colors as 1.5.4.
- `blockStyle()` sets `--meck-block-muted` for every picked background, not
  only the tints: other component roots still reset it to the old gray, so
  the picked background now always carries the muted color it was checked
  with. Blocks with no
  background pick still print no inline style.
- Tests: ThemeIndependentColorsTest and the new MutedTextPaletteTest;
  NoHardcodedGrayTextTest docs. It still bans the old gray as a literal text
  color and accepts it as the var(--meck-block-muted, …) fallback that other
  modules print until they move.
- No update hook, no config change: no stored configuration holds the gray.
  Install: replace the module folder, then `drush updb -y` and `drush cr`.

## 1.5.4 – Nov. 15, 2026

Component blocks keep the theme's mobile gutter (node 533).

- Mobile margins (Mike, 4:59 PM ET): in the meck theme a "One column full
  width" Layout Builder section has no side padding; the theme's own blocks
  print `div.grid-container` (1rem side padding below 64em). Most components
  printed only their own root, so on phones and tablets they ran to the
  screen edge. Not a 1.5.x regression: the 1.5.0–1.5.3 root resets only set
  `--meck-block-*` color/type variables; no margin, padding or width rule
  changed against 1.4.x.
- New `Gutter` class, `meck_component_base_preprocess_block()` and library
  `meck_component_base/gutter` (`css/gutter.css`): the block wrapper of every
  block whose module depends on this one gets the class `meck-gutter`; below
  64em it has `margin-inline: var(--meck-gutter-inline, 1rem)`. A margin,
  so a wrapper that carries the component's own border or background (the
  air quality station map's `.aqw-frame` card) moves off the edge too. From
  64em up nothing changes, so desktop widths stay as they were. Works on any
  theme; with no theme CSS the components get the same 1rem side space.
- No second gutter: inside a `.grid-container` (theme column sections),
  Olivero's `.container`, a Budget book `.mbb-wrap` or another `.meck-gutter`,
  and for blocks that print the theme container or their own gutter
  (`Gutter::SELF_CONTAINED`: property_map, meck_ordinance_listing,
  meck_budget_book_department, meck_not_found_feedback; also any block whose
  first child is `.grid-container`, `.mbb-wrap`, `.mbb-container` or
  `.meck-full-bleed`, where `:has()` is supported).
- A block meant to run to the screen edge can opt out with
  `'#meck_full_bleed' => TRUE` in its render array (none do today).
- New tests: GutterTest (which blocks get it; the CSS is below 64em only;
  the self-contained blocks really print their own gutter; every component
  block module depends on this module) and GutterKernelTest (rendered block
  wrapper gets the class and the library; full-bleed and core blocks do not),
  with the hidden test module meck_component_base_gutter_test.
- Install: replace the module folder, then `drush updb -y` and `drush cr`.
  No update hook, no config change; saved blocks keep their settings.

## 1.5.3 – Nov. 15, 2026

Outline buttons keep their contrast on tinted backgrounds.

- Print button fix (Mike, 3:22 PM ET): ButtonStyles::outlineColor() gives
  an outline (Secondary) button whose color misses 4.5:1 on the block
  background a darker shade of the same color. The theme red #d93838 uses
  THEME_COLOR_ON_TINT, Poppy red (dark) #811818: 4.765:1 or better on every
  background the picker offers (the 7 tints, light_turquoise_50, faded
  purple, overlay gray), white text on it 10.1:1. Other colors step down in
  HSL lightness until they reach 4.5:1 on the background and with white
  text. ButtonStyles::vars('secondary') uses that one color for text,
  border and the filled hover, so text keeps 4.5:1 and the border and the
  hover fill keep 3:1 (in fact 4.5:1) against the tint. On white, and on
  any background where the color already reaches 4.5:1, nothing changes:
  the theme styles the button.
- Every component that builds its outline buttons with ButtonStyles::build()
  (contact router, FAQ help link, fee schedule contact/Clear, preparedness
  checklist, staff directory "more" link, budget at a glance, due date
  reminder, step-by-step guide) gets the fix through this module.
- On a dark background (white text reads better than dark) nothing
  changes: no darker shade is tried, and the button keeps its white or dark
  text as before.
- New guard tests: OutlineButtonOnTintTest (contrast of every outline color
  on every offered background, in each state), NoBareOutlineButtonTest
  (a theme-red usa-button--outline written straight into a component
  template or script on a block background fails unless it sits on its own
  white surface) and BackgroundStyleUsesBlockStyleTest (a component that
  prints --meck-block-bg itself, skipping blockStyle() and its darker
  muted text on the tints, fails; faq_list and job_listings did).
- Install: replace the module folder, then `drush updb -y` and `drush cr`.
  No update hook, no config change.

## 1.5.2 – Nov. 15, 2026

Guard test for hardcoded gray text.

- Tints follow-up 2 (Checker, 2:35 PM ET): NoHardcodedGrayTextTest fails
  when a component CSS file, or a Twig/PHP/JS inline style, paints muted
  or hint text with a hardcoded gray instead of var(--meck-block-muted,
  #565c65). Admin-only form CSS, borders, backgrounds, AQ EPA colors,
  the YouTube placeholder on its dark background, meck_colors and
  meck_typography are excluded. Install: replace the module folder, then
  `drush updb -y` and `drush cr`. No update hook, no config change.

## 1.5.1 – Nov. 15, 2026

Darker muted text on the 7 tint backgrounds, which stay available.

- Tints follow-up (Mike, 1:53 PM ET): on the 7 mid-tone tint backgrounds
  (green, amber, blush, lime_green, periwinkle, county_blue_600,
  light_turquoise_200), muted/secondary text uses #3d4551 (USWDS gray-60)
  instead of #565c65, set as --meck-block-muted on the component root by
  blockStyle() when #565c65 would miss 4.5:1. The root-class reset keeps the
  default #565c65 (literal fallback) so a nested copy does not inherit the
  override. Those 7 tints stay in the background picker; the contrast test
  now asserts that all 7 pass. Body text and links already reached 4.5:1 on
  each tint. No theme change. AQ colors and tournament-bracket Poppy are
  unchanged.
- Install: replace the module folder, then `drush updb -y` and `drush cr`.
  No update hook, no config change; saved blocks render as before.

## 1.5.0 – Nov. 15, 2026

Theme-independent colors: shared roles, palette refs and the section cascade.

- Picker everywhere (Mike, 12:16 PM ET): the shared heading Highlight is the
  MeckNC Colors picker (button + dialog) in every component
  (Heading::formElements() color_picker now defaults to TRUE; FALSE keeps
  the select; without meck_colors the select shows). Spec fields with
  'color_extra' (style choices that are not one palette color) now use the
  picker too: the extras show as swatches in the dialog's own group
  ('color_extra_swatches', 'color_extra_title', 'color_empty_label') and
  keep their saved values. New guard test ColorFieldsUsePickerTest fails if
  any color select or radios is left in a Meck component form.
- ComponentColors: background, highlight and accent pickers (and buttons, as
  before) offer every visible MeckNC Colors group (County 2020, County 2027,
  Park and Rec), filtered per role: accent/highlight 3:1 on white,
  background 4.5:1 for body text, links and the muted gray #565c65,
  button text 4.5:1. Theme names stay first and are still saved as theme
  names; other picks are saved as group/key refs.
- key() stays backward compatible: theme names, short names, bg-meckco-* and
  none map exactly as before; a new optional $open argument lets a component
  keep a picker closed (tournament brackets).
- New helpers: token(), cssValue() (var(--meck-group-key, #hex)),
  blockStyle() (--meck-block-{role}: ...), roleColorOk(),
  textRefs()/textOk() (4.5:1 for colors that carry text), refPick(); spec
  fields accept color_open and color_text.
- Heading: a palette highlight gets classes meckco-highlight
  meckco-highlight--block and one inline --meck-block-highlight;
  HeadingSettingsTrait gains backgroundStyle() and rootStyle();
  backgroundClass() returns meck-block-bg for a palette ref.
- css/heading.css is the one shared fallback stylesheet: the section cascade
  ([class*="meck-colors--"], [data-meck-colors] map
  --meck-section-primary/secondary from the group's semantic colors),
  .meckco-highlight--block, .meck-block-bg, and :where() heading sizes from
  --meck-type-hN-* tokens with the old literals as fallbacks.
- Install: replace the module folder, then `drush updb -y` and `drush cr`.
  No update hook, no config change; saved blocks render as before.

## 1.4.3 – Nov. 14, 2026

- `css/heading.css`: the heading highlight colors are written as
  `var(--meck-county-2020-*, #hex)` (same look; follows the MeckNC Colors
  page when meck_colors is on). No PHP changes; base still does not need
  meck_colors.

## 1.4.2 – Nov. 14, 2026

Shared color lists now come from the MeckNC Colors palette when
`meck_colors` is on. No dependency on `meck_colors` (it depends on this
module), so this module still works on its own with the same lists.

- New `ComponentColors` class: one list of the 15 theme color names the
  components save (`primary-color-purple`, `color-faded-purple`, ...),
  each matched to its MeckNC Colors reference with the same hex (for
  example `primary-color-purple` = `county_2020/purple` #211746). Roles:
  button (10 colors), background (3), heading highlight (12), accent (11).
- `ComponentColors::element()` / `specField()` show the MeckNC Colors
  picker (`meck_color_picker`, no shades) when `meck_colors` is on, and
  the old select list when it is not. The picker saves the same theme
  names as before, so markup and saved values do not change.
- Buttons can also use any other palette color whose text passes 4.5:1
  (saved as a palette reference such as `county_2027/navy`, colored with
  CSS custom properties). Backgrounds, highlights and accents stay
  limited to today's colors.
- `ButtonStyles`, `DisplayOptions::background()`, `Heading` and
  `HeadingSettingsTrait` accept palette references as well as the old
  names. `Heading::specFields()` adds `color_role: highlight` (type stays
  `select`, so modules that are not updated keep working).
- **Black heading highlight fix:** a "Black" highlight saves
  `text-color-black`, but the theme only draws the highlight bar for
  `text-color-cool-black`. The heading now also gets
  `text-color-cool-black` (same #333333), and `css/heading.css` adds the
  bar as a fallback. Nothing else in the markup changes.
- No stored data changes, no update hook.

## 1.4.1 – Nov. 14, 2026

The image's own alt text now falls back to the DAM Description when the
DAM Alt Text field is empty, and the alt text field warns when the text
is over 150 characters. Backward compatible: no stored data changes, no
update hook. Existing saved "Alternative text" choices are unchanged.

- `AltText::mediaAlt()` order is now: the DAM Alt Text field
  (`acquia_dam_alt_text`, trimmed, non-empty), else the DAM Description
  (`field_acquiadam_asset_descrip`, trimmed, non-empty, only when that
  field exists on the bundle), else the previous default (the source
  image's alt, the DAM local copy's alt, then the thumbnail's alt).
  Whitespace-only values count as empty.
- A live character warning under the shared alt text field (and, when
  the image's own alt is already over 150 characters, under the radios)
  reads for example "215/150 characters. Please shorten this alt text."
  The text is not cut off, and saving is not blocked at 150 (custom text
  is still capped at 300). The warning is an `aria-live="polite"` region
  tied to the field with `aria-describedby`, with readable contrast
  (`#a01300` on `#fff`). Library `meck_component_base/alt_text`.
- The default choice for a new or unset block stays "Use the image's own
  alt text" (`AltText::elements()` already defaulted to `"media"`).

Components that use these helpers should declare
`meck_component_base:meck_component_base (>=1.4.1)` when they rely on
the Description fallback or the length warning.


## 1.4.0 – Nov. 13, 2026

Shared image-picker, alt-text and import helpers so those forms look and
behave the same in every component. Backward compatible: only new classes,
a new form element, a library and a service. Nothing that 1.3.0 offered
changes, no stored data changes, no update hook.

- New `AltText`: three radios under an image picker (“Use the image’s own
  alt text”, “Decorative”, “Write alt text for this block only”) plus the
  custom text field, `resolve()`, `error()` and `decorate()`. Stored as two
  plain strings (mode and text).
- New form element `meck_media_picker` (`Element\MediaPicker`) and the
  `meck_component_base.media_library_opener` service (`MediaPickerOpener`):
  “Choose image” (or “Choose document”) opens the core Media Library
  dialog; the form then shows a thumbnail, “Selected image: NAME”, and
  Replace and Remove. Uses core Media Library only (no
  media_library_form_element contrib module). Library
  `meck_component_base/media_picker`.
- New `ImportBox`: the shared “Import from Excel or CSV” group (file or
  paste, sheet, “First row is headings”, Preview, Add or Replace, Import),
  with a first-row-not-headings fallback, a warnings list, and shared
  wording and parsing. Components keep their own checks, limits and
  buttons.

Components that use these helpers declare
`meck_component_base:meck_component_base (>=1.4.0)`.


## 1.3.0 – Nov. 12, 2026

Shared editor helpers that were copied into many components, so wording and
color fixes land once. Backward compatible: only new classes. Nothing that
1.2.0 offered changes, no stored data changes, no update hook.
due_date_reminder 1.1.2 (which keeps its own helper copies) works unchanged
on 1.3.0.

- New `ButtonStyles`, `FormattedText` and `ApDate`: the superset of the
  copies in the spec-builder components (non-final, `static::` calls), so a
  component keeps its class name with
  `final class ButtonStyles extends \Drupal\meck_component_base\ButtonStyles {}`.
  `FormattedText` logs and stores its "missing format" notices under the
  calling module's name, as each copy did. `ButtonStyles` no longer offers
  plain Poppy red as a button color (it fails contrast with white text);
  saved Poppy red values render as Poppy red adjusted.
- New `LinkField`: one link field for every component. `element()` turns a
  text field into a page autocomplete that also takes a full web address,
  `/path`, `#anchor`, `mailto:` or `tel:` ("Start typing a page title and
  pick it, or paste a full web address."). A picked page is stored as
  `/node/ID`, so stored values stay plain strings. Also `safe()`,
  `isExternal()`, `attributes()` (outside links open in a new tab with
  "(opens in a new tab)") and `pairMissing()` with the standard
  "add the link text, or clear the link" wording.
- New `DisplayOptions`: the standard background list (None, White, Faded
  purple, Overlay gray; no CSS class names), the 11 standard button colors
  and their help text, and `background()` to read older `bg-meckco-…`
  values.
- `ComponentConfigUpdater::run()` saves block and view display config as
  trusted data. A Layout Builder default layout can hold several
  components' formatters; without this, the first component's update failed
  on another component's not-yet-updated settings ("The configuration
  property …heading.title doesn't exist"), found in the sandbox run.

## 1.2.0 – Nov. 12, 2026

The shared heading API, so every Mecklenburg component has the same heading
fields and behavior. Backward compatible: only new classes, a new schema
type and a new optional helper. The `meck_component_base/heading` library,
`css/heading.css`, `HowtoVideo` and the 1.0.1 library fixes are unchanged.
No update hook (nothing stored by this module changes).

- New `\Drupal\meck_component_base\Heading`: the six shared keys
  (`heading`, `heading_level`, `heading_display`, `heading_highlight`,
  `heading_center`, `heading_none`), defaults, options (H1–H6; display
  "- Same as the heading level -", H1–H6 or "Hidden (screen readers only)";
  the 12 highlight colors), one set of labels and help text, `normalize()`
  (also reads older nested, `h2`, `show_heading`, `heading_hidden` and
  `heading_text` settings), `resolve()` (empty Title uses the Admin label
  unless "No heading" is checked), `props()`/`build()` (render),
  `formElements()`/`specFields()` (the "Title and intro" fields, in the
  standard order), `migrate()`/`migrateNested()` (for update hooks) and
  `adminLabelField()`.
- `Heading::adminLabelField($form)`: call from a block's
  `buildConfigurationForm()` to relabel core's Title as "Admin label
  (editors only)" and hide "Display title". Opt-in; nothing changes for
  components that do not call it.
- New `\Drupal\meck_component_base\HeadingSettingsTrait`: the render
  helpers the components copied (`headingProps()`, `headingAttached()`,
  `backgroundClass()`, …) in one place.
- New `\Drupal\meck_component_base\ComponentConfigUpdater::run()`: batch
  helper for update hooks. It rewrites a block plugin's settings in block
  config entities, Layout Builder defaults (view displays) and overrides
  (default and latest revisions), and optionally field formatter settings.
- New config schema type `meck_component_base.heading_settings`.
- "No heading" now means no heading at all in components on this API. Before,
  some components still printed a filled-in title; their update hooks turn
  "No heading" off for those blocks so pages do not change.

## 1.1.0 – Nov. 12, 2026

How-to videos for component editors. No breaking changes; the shared
`meck_component_base/heading` library is unchanged.

- New `\Drupal\meck_component_base\HowtoVideo::addToForm($form, 'my_module', 'Name')`.
  Call it from a component's `blockForm()`. It adds a **Watch how to update
  this component** button at the top of the block form (above Title), only
  when `my_module/howto/my_module.mp4` exists.
- The button is `<button type="button">` in a render element with no input,
  so it never submits, rebuilds or autosaves the Layout Builder or off-canvas
  form, and adds no form values or config.
- New `meck_component_base/howto` library and `meck_howto_video` theme hook:
  a native `<dialog>` player with a labelled title, `<video controls>` (no
  autoplay, `preload="metadata"`), a default English WebVTT captions track
  (`my_module.vtt`), a Show/Hide transcript toggle (`my_module.txt`), a
  visible Close button, Esc and backdrop click to close, focus moved to the
  title on open and back to the button on close. The video pauses on close.
  While open, the dialog is moved to `<body>` so Esc never closes the
  Layout Builder tray.
- No config, schema or stored data changes; no update hook.

## 1.0.1 – Nov. 11, 2026

Admin usability fixes (Layout Builder block forms).

- New `hook_library_info_alter()`: when `/libraries/chart.js/dist/chart.umd.js` is missing on the site, Chart.js 4.4.1 loads from the jsDelivr CDN instead (same position in the library, external, minified); when the meck theme's `js/accessibility.js` is missing, that dead reference is dropped. This stops the PHP warnings in Layout Builder. If the local files are added later, they are used again. No config or stored data.

## 1.0.0

- Add `meck_component_base/heading`, the shared zero-specificity heading CSS
  that 15 components currently copy as `css/heading.css`.
