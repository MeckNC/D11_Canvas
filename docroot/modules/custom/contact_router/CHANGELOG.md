# Changelog

## 1.1.5 – Dec. 17, 2026

- Drupal Canvas can offer this block (its settings are fully described). No change to pages.

## 1.1.4 – Dec. 10, 2026

- Buttons look like Meck buttons again (Mike, Dec. 10): the component's link rule
  (`a:not(.usa-button)`) also styled its Meck buttons (`.meck-button`), so they showed as an
  underlined link color on a button background. The rule now skips `.meck-button`.

## 1.1.3 – Nov. 15, 2026

Muted gray (Mike approved; brief drewb-muted-gray-29-modules, Jarvis 9:17 PM ET).

- Muted text uses MeckNC Colors County 2020 Dark Grey #5d594d instead of the off-palette
  #565c65 (root `--meck-block-muted` reset and `var(--meck-block-muted, …)` fallbacks).
  7.0:1 on white (was 6.7:1); #5d594d is darker, so every light background gains contrast.
  Muted text on the 7 mid-tone tints keeps #3d4551 from meck_component_base.
- No update hook, no config change. Install: replace the module folder, then `drush cr`.

## 1.1.2 – Nov. 15, 2026

Hardcoded gray text now uses --meck-block-muted.

- Tints follow-up 2 (Checker, 2:35 PM ET): option hint text that was a literal #4a4a4a now uses
  var(--meck-block-muted, #565c65) (or the component muted variable that
  already points at it), so it reaches 4.5:1 on the 7 mid-tone tint
  backgrounds. Borders and backgrounds are unchanged.
- Install: replace the module folder, then `drush updb -y` and `drush cr`.
  No update hook, no config change; saved blocks render as before.

## 1.1.1 – Nov. 15, 2026

Darker muted text on tinted backgrounds.

- Tints follow-up (Mike, 1:53 PM ET): muted/secondary text on the 7 mid-tone
  tint backgrounds uses #3d4551 via --meck-block-muted (reset on the root,
  with a literal #565c65 fallback) so it reaches 4.5:1.
- Requires `meck_component_base (>=1.5.1)`. Install: replace the module
  folder, then `drush updb -y` and `drush cr`. No update hook, no config
  change; saved blocks render as before.

## 1.1.0 – Nov. 15, 2026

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
- The root .crt resets the block roles; the default purple follows a
  .meck-colors--{group} section.
- Removed the unused .crt--accent-primary-color-* rules and the unused
  --crt-accent variable (no accent setting reads them).
- Text sizes equal to MeckNC Typography values use --meck-type-* tokens with
  fallbacks.
- The root also resets `--crt-bar: initial`, so a nested copy never inherits
  a parent's card bar color.
- Requires `meck_component_base (>=1.5.0)`. Install: replace the module
  folder, then `drush updb -y` and `drush cr`. No update hook, no config
  change; saved blocks render as before.

## 1.0.7 – Nov. 14, 2026

- **Card top bar color** (MeckNC Colors picker, Addendum 17): one new
  setting for the colored bar on the answer panel and the empty-state panel (their 6px top bar). Only the bar; the card background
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

## 1.0.6 – Nov. 14, 2026

- **Button color** and **Background** use the MeckNC Colors swatch picker.
  Saved values stay theme class names, so the markup is unchanged.
- County 2020 colors in the CSS are written as `var(--meck-county-2020-*,
  #hex)`, so a color changed on the MeckNC Colors page reaches this
  component; the fallback hex keeps today's look when the token CSS is
  missing.
- Update `contact_router_update_10002` turns on MeckNC Colors. Requires
  `meck_component_base (>=1.4.2)` and `meck_colors (>=1.0.2)`.

## 1.0.5 – Nov. 13, 2026

- **Watch how to update this component** now shows: the how-to video is
  added, so the button already wired at the top of the Layout Builder
  configure form (above Title) opens it in the shared accessible player.
- Ships the how-to video in this module: `howto/contact_router.mp4` (2:02),
  `howto/contact_router.vtt` captions and `howto/contact_router.txt` transcript.
- No stored data or config changes; no update hook. Still depends on
  `meck_component_base` (heading library rules unchanged).

## 1.0.4 – Nov. 13, 2026

- The interpreter and relay line is now two sentences with a [phone] token, like language_access_notice, instead of five fields (text before, number, text after). Defaults: "Need help in another language? Call [phone] and ask for an interpreter." and "Deaf, hard of hearing or speech disabled? Dial [phone]."
- "Interpreter phone number" and "Relay number" replace [phone] in those sentences. Leave a sentence or a number empty to hide that line. If a sentence has no [phone], the number is shown at the end.
- Update hook `contact_router_post_update_phone_token` writes the new sentences from the old fields, so existing blocks keep the same wording. Covers the block layout, Layout Builder defaults and overrides.
- Editor labels drop the "TTY" jargon ("Show the interpreter and relay line", "Relay number"). 711 still shows the "TTY relay" hint in the link when the sentence does not already say relay or TTY.
- Editor notes remind you when a sentence has a number but no [phone]. The relay number is validated like the interpreter number.

## 1.0.3 – Nov. 12, 2026

- Headings use the shared heading API in `meck_component_base` 1.2.0 (`Heading::specFields()`, `Heading::resolve()` and the shared `HeadingSettingsTrait`). This module's own copy of `HeadingSettingsTrait` is removed.
- The "Title and intro" heading fields now have the shared labels and help: Title (optional), Heading level H1–H6, Display heading style (now also "Hidden (screen readers only)"), Highlight, Text align center and No heading.
- "No heading" now always means no heading. Before, a filled-in title still printed with it checked.
- Update hook `contact_router_post_update_shared_heading_api` moves saved settings onto the shared keys, so existing pages keep the same heading text and level. A saved title with "No heading" checked keeps printing because "No heading" is turned off. Covers the block layout, Layout Builder defaults and overrides.
- Depends on `meck_component_base:meck_component_base (>=1.3.0)`.
- Repeating items are collapsible, with a summary line such as "Topic 3: Property tax bill → Assessor's Office". A new, empty or invalid item opens on its own; the item the last Add, Move or Remove points to stays open.
- Items have "Move up", "Move down" and "Remove" buttons that name the item for screen readers (for example "Move up: topic 2, …"), and "Add another topic".
- Block Title is relabelled "Admin label (editors only)"; the core "Display title" checkbox is hidden. The editor note for an empty Title now says the Admin label is used. A "Watch how to update this component" link shows once the how-to video is added.
- Link fields use the shared link field (`meck_component_base` `LinkField`): start typing a page title and pick it, or paste a full web address. A picked page is saved as /node/ID, so no update is needed.
- Error messages name the field and say how to fix it, for example "Link: pick a page, or enter a full web address starting with https://." "About text formats" opens in a new tab. A failed Update no longer leaves an old status message on the form.
- Wording: "Leave empty" for "Leave blank", "button link text", plain color lists (no CSS class names or contrast-ratio jargon).
- The topic summary line shows the topic and department ("Property tax bill → Assessor's Office").
- The module's `ButtonStyles`, `FormattedText` now extend the shared copies in `meck_component_base` 1.3.0, so wording fixes land once. Class names are unchanged. Plain Poppy red is no longer offered as a button color (it fails contrast); saved Poppy red buttons show as Poppy red adjusted.

## 1.0.2 – Nov. 9, 2026

- Headings use the shared `meck_component_base/heading` library instead of this module's copy. Saved heading text, level, style, highlight and alignment are unchanged. Update hook `contact_router_update_10001` installs `meck_component_base` on existing sites.

## 1.0.1 – Oct. 24, 2026

- Phone fields (topic Phone and Interpreter phone) now accept the N11 short numbers 211, 311, 411, 511, 711 and 911 as well as full phone numbers. They become tel:311 style links.
- Short numbers show a short hint inside the link text, for example "711 (TTY relay)" and "311 (city and county services)". The relay line says "711 (TTY relay)" unless the text before it already says relay or TTY.
- The phone error message now mentions short numbers.
- New helper class `PhoneNumber` (inside this module, no new dependency). No settings or schema changes; no update hook.
- Docs (Nov. 1, 2026, no code change): README and WCAG report matched to the code (field labels and defaults, install path `docroot/modules/custom/`, screenshot list, report version).

## 1.0.0 – Oct. 24, 2026

- First release: Contact Us Router Layout Builder block (“Contact us router”) in “Mecklenburg Components”.
- Title (optional) with Heading level H1–H6, Display heading style, Highlight, Text align center and No heading (the page title already says it).
- 1 to 20 topics, each with department, division or desk, phone, email, hours, online form and department page buttons (`usa-button usa-button--secondary` and `usa-button usa-button--outline`) and a Good to know note; interpreter and 711 relay (TTY) line; Button color and Background settings.
- Plain-text fields, server-side validation and editor-only notes.
- Tested on Drupal 10 and 11 with the meck theme CSS; axe (WCAG 2.0/2.1 A and AA): 0 violations.
