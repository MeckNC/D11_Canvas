# Changelog

## 1.1.3 – Dec. 17, 2026

- Drupal Canvas can offer this block (its settings are fully described). No change to pages.

## 1.1.2 – Nov. 15, 2026

Muted gray (Mike approved; brief drewb-muted-gray-29-modules, Jarvis 9:17 PM ET).

- Muted text uses MeckNC Colors County 2020 Dark Grey #5d594d instead of the off-palette
  #565c65 (root `--meck-block-muted` reset and `var(--meck-block-muted, …)` fallbacks).
  7.0:1 on white (was 6.7:1); #5d594d is darker, so every light background gains contrast.
  Muted text on the 7 mid-tone tints keeps #3d4551 from meck_component_base.
- No update hook, no config change. Install: replace the module folder, then `drush cr`.

## 1.1.1 – Nov. 15, 2026

Hardcoded gray text now uses --meck-block-muted.

- Tints follow-up 2 (Checker, 2:35 PM ET): the English language name on each card that was a literal #555 now uses
  var(--meck-block-muted, #565c65) (or the component muted variable that
  already points at it), so it reaches 4.5:1 on the 7 mid-tone tint
  backgrounds. Borders and backgrounds are unchanged.
- Requires `meck_component_base (>=1.5.1)`.
- Install: replace the module folder, then `drush updb -y` and `drush cr`.
  No update hook, no config change; saved blocks render as before.

## 1.1.0 – Nov. 15, 2026

Theme-independent colors and type.

- Picker everywhere (Mike, 12:16 PM ET): "Accent color" is now the MeckNC
  Colors picker for all five choices: the three colors and the two edge
  styles ("White with a gold edge", "Faded purple with a purple edge") as
  swatches in a Styles group. Saved values are unchanged (theme names,
  light-gold, faded-purple).
- Heading highlight refs from any visible group print one inline
  --meck-block-highlight on the root (shared .meckco-highlight--block rule
  in meck_component_base).
- The root .lan resets the block roles; the default purple notice follows a
  .meck-colors--{group} section. The color setting keeps its five
  choices (it includes the two edge styles), so it does not open to other
  groups; they show in the picker (see above).
- Requires `meck_component_base (>=1.5.0)`. Install: replace the module
  folder, then `drush updb -y` and `drush cr`. No update hook, no config
  change; saved blocks render as before.

## 1.0.7 – Nov. 14, 2026

- County 2020 colors in the CSS are written as `var(--meck-county-2020-*,
  #hex)`, so a color changed on the MeckNC Colors page reaches this
  component; the fallback hex keeps today's look when the token CSS is
  missing.

## 1.0.6 – Nov. 14, 2026

Colors now use the MeckNC Colors palette.

- Accent color: purple, teal and logo blue are saved as theme names
  (`primary-color-purple`, `primary-color-teal`,
  `secondary-color-logo-blue`) by
  `language_access_notice_post_update_palette_colors`. The two edge
  styles "Light gold" and "Faded purple" are not palette colors and stay
  as they are, so this field stays a list.
- Button 1 and button 2 colors use the shared button list from
  `meck_component_base` (picker when MeckNC Colors is on).

Saved values keep rendering exactly the same (checked before and after
on block layout blocks and a Layout Builder page). Requires
`meck_component_base (>=1.4.2)` and `meck_colors (>=1.0.2)`; update
`language_access_notice_update_10002` turns on MeckNC Colors if it is not on yet. Run `drush updb`
then `drush cr`.

## 1.0.5 – Nov. 13, 2026

- **Watch how to update this component** now shows: the how-to video is
  added, so the button already wired at the top of the Layout Builder
  configure form (above Title) opens it in the shared accessible player.
- Ships the how-to video in this module: `howto/language_access_notice.mp4` (2:09),
  `howto/language_access_notice.vtt` captions and `howto/language_access_notice.txt` transcript.
- No stored data or config changes; no update hook. Still depends on
  `meck_component_base` (heading library rules unchanged).

## 1.0.4 – Nov. 12, 2026

- Headings use the shared heading API in `meck_component_base` 1.2.0 (`Heading::specFields()`, `Heading::resolve()` and the shared `HeadingSettingsTrait`). This module's own copy of `HeadingSettingsTrait` is removed.
- The "Title and intro" heading fields now have the shared labels and help: Title (optional), Heading level H1–H6, Display heading style (now also "Hidden (screen readers only)"), Highlight, Text align center and No heading.
- "No heading" now always means no heading. Before, a filled-in title still printed with it checked.
- Update hook `language_access_notice_post_update_shared_heading_api` moves saved settings onto the shared keys, so existing pages keep the same heading text and level. A saved title with "No heading" checked keeps printing because "No heading" is turned off. Covers the block layout, Layout Builder defaults and overrides.
- Depends on `meck_component_base:meck_component_base (>=1.3.0)`.
- Repeating items are collapsible, with a summary line such as "Language 2: es – Español". A new, empty or invalid item opens on its own; the item the last Add, Move or Remove points to stays open.
- Items have "Move up", "Move down" and "Remove" buttons that name the item for screen readers (for example "Move up: language 2, …"), and "Add another language".
- Block Title is relabelled "Admin label (editors only)"; the core "Display title" checkbox is hidden. The editor note for an empty Title now says the Admin label is used. A "Watch how to update this component" link shows once the how-to video is added.
- Link fields use the shared link field (`meck_component_base` `LinkField`): start typing a page title and pick it, or paste a full web address. A picked page is saved as /node/ID, so no update is needed.
- Error messages name the field and say how to fix it, for example "Link: pick a page, or enter a full web address starting with https://." "About text formats" opens in a new tab. A failed Update no longer leaves an old status message on the form.
- Wording: "Leave empty" for "Leave blank", "button link text", plain color lists (no CSS class names or contrast-ratio jargon).
- Plain help: "Other language code (ask the Language Access office)" with no "BCP 47"; the interpreter phone help no longer talks about XXX-XXX-XXXX placeholders.
- The module's `ButtonStyles`, `FormattedText` now extend the shared copies in `meck_component_base` 1.3.0, so wording fixes land once. Class names are unchanged. Plain Poppy red is no longer offered as a button color (it fails contrast); saved Poppy red buttons show as Poppy red adjusted.

## 1.0.3 – Nov. 9, 2026

- Headings use the shared `meck_component_base/heading` library instead of this module's copy. Saved heading text, level, style, highlight and alignment are unchanged. Update hook `language_access_notice_update_10001` installs `meck_component_base` on existing sites.

## 1.0.2 (Oct. 29, 2026)

- The interpreter phone number renders as a `tel:` link in the phone band
  and in every language card. A card whose translated text has no
  `[phone]` token now still shows the number (on its own line under the
  text) instead of leaving it out; the editor note says so. The
  `[phone]` check in editor notes is now case-insensitive, matching the
  renderer.
- Companion script `set-phone-502.php` (outside the module) sets
  980-395-2488 on node 502 (`tel:+19803952488`).
- No update hook and no stored data changes.

## 1.0.1 (Oct. 29, 2026)

- Fix: Tamil (and other non-Latin scripts) could render in an oversized,
  heavy display font. The theme font (Lato) has no Tamil glyphs, so the
  browser fell back to whatever installed font had them. The component CSS
  now names a font stack per script with `:lang()` (Tamil, Devanagari,
  Telugu, Bengali, Gujarati, Gurmukhi, Kannada, Malayalam, Burmese, Khmer,
  Lao, Thai, Ethiopic, Arabic/Dari/Urdu/Pashto, Hebrew, Korean, Japanese,
  Chinese Simplified and Traditional), with Lato first for digits and the
  phone number.
- Those language names use bold (700) instead of black (900), with no
  letter spacing or case change; taller line height for tall scripts
  (Burmese and Khmer most); long words wrap inside the card.
- Traditional Chinese names no longer pick the Japanese font; English names
  under each language keep the theme font. Font sizes, markup and settings
  are unchanged.

## 1.0.0 (Oct. 23, 2026)

- First release: "Language access notice" Layout Builder block (category
  Mecklenburg Components), SDC component
  `language_access_notice:language-notice`.
- Intro and interpreter phone (a `tel:` link, empty by default with an
  XXX-XXX-XXXX placeholder), and 1 to 24 languages with code (30 listed or
  any BCP 47 code), native and English names, the notice (with a `[phone]`
  token) and an optional link.
- Automatic `lang`, `dir` and right-to-left layout for Arabic, Urdu,
  Persian, Hebrew, Pashto and other RTL languages.
- Full block or compact banner, in five colors that all pass 4.5:1.
- Optional Primary/Secondary buttons in county colors (not plain poppy red);
  `button_fallback` library for themes other than meck.
- Shared title settings (Title, Heading level H1 to H6 default H2, Display
  style, Highlight, Center), with the block Title as the fallback.
- New blocks are pre-filled with 8 sample notices and a visible "Sample
  text" note; these need review by a qualified translator.
- Tested on Drupal 10.6.20 and 11.4.11 (with and without the meck theme CSS)
  with axe-core: 0 violations. phpstan level 5: no errors.
