# Changelog


## 1.1.6 – Dec. 17, 2026

- Drupal Canvas can offer this block (its settings are fully described). No change to pages.

## 1.1.5 – Dec. 10, 2026

- Buttons look like Meck buttons again (Mike, Dec. 10): the component's link rule
  (`a:not(.usa-button)`) also styled its Meck buttons (`.meck-button`), so they showed as an
  underlined link color on a button background. The rule now skips `.meck-button`.

## 1.1.4 – Dec. 7, 2026

- Print and Clear button text: up to 80 characters (was 40).

## 1.1.3 – Nov. 15, 2026

Muted gray (Mike approved; brief drewb-muted-gray-29-modules, Jarvis 9:17 PM ET).

- Muted text uses MeckNC Colors County 2020 Dark Grey #5d594d instead of the off-palette
  #565c65 (root `--meck-block-muted` reset and `var(--meck-block-muted, …)` fallbacks).
  7.0:1 on white (was 6.7:1); #5d594d is darker, so every light background gains contrast.
  Muted text on the 7 mid-tone tints keeps #3d4551 from meck_component_base.
- No update hook, no config change. Install: replace the module folder, then `drush cr`.

## 1.1.2 – Nov. 15, 2026

Outline buttons keep their contrast on tinted backgrounds.

- Print button fix (Mike, 3:22 PM ET), same fix for the checklist: the
  Secondary (outline) buttons come from ButtonStyles::build(), which in
  meck_component_base 1.5.3 gives them a darker shade of their color on a
  background where the color misses 4.5:1 (theme red: Poppy red (dark)
  #811818). Custom-colored buttons now show a link-blue (#1a4480) focus
  ring instead of the theme's #2491ff, which missed 3:1 on the tints, and
  pressed (:active) <button>s use the hover colors.
- Requires `meck_component_base (>=1.5.3)`. Install: replace the module
  folder, then `drush updb -y` and `drush cr`. No update hook, no config
  change.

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

- Group heading color picker offers every visible palette color with 4.5:1
  on white; a palette pick is the prep--g-block modifier plus an inline
  --meck-block-accent.
- Background picker offers every visible palette group (County 2020, County
  2027, Park and Rec) with the 4.5:1 text check; a palette pick is printed
  only as an inline --meck-block-bg on the root (class meck-block-bg). Saved
  theme names render exactly as before.
- Heading highlight refs from any visible group print one inline
  --meck-block-highlight on the root (shared .meckco-highlight--block rule
  in meck_component_base).
- The root .prep resets the block roles; the default purple follows a
  .meck-colors--{group} section.
- Removed the unused .prep--accent-primary-color-* rules and --prep-accent.
- Known and kept as is: the .prep rule after the .prep--g-* modifiers means
  saved teal/logo blue/black group colors render purple (unchanged from
  1.0.7).
- Requires `meck_component_base (>=1.5.0)`. Install: replace the module
  folder, then `drush updb -y` and `drush cr`. No update hook, no config
  change; saved blocks render as before.

## 1.0.7 – Nov. 14, 2026

- **Button color**, **Background** and **Group color** (4 colors) use the
  MeckNC Colors swatch picker. Saved values stay theme class names, so the
  markup is unchanged.
- County 2020 colors in the CSS are written as `var(--meck-county-2020-*,
  #hex)`, so a color changed on the MeckNC Colors page reaches this
  component; the fallback hex keeps today's look when the token CSS is
  missing.
- Update `preparedness_checklist_update_10002` turns on MeckNC Colors.
  Requires `meck_component_base (>=1.4.2)` and `meck_colors (>=1.0.2)`.

## 1.0.6 – Nov. 13, 2026

- **Watch how to update this component** now shows: the how-to video is
  added, so the button already wired at the top of the Layout Builder
  configure form (above Title) opens it in the shared accessible player.
- Ships the how-to video in this module: `howto/preparedness_checklist.mp4` (1:42),
  `howto/preparedness_checklist.vtt` captions and `howto/preparedness_checklist.txt` transcript.
- No stored data or config changes; no update hook. Still depends on
  `meck_component_base` (heading library rules unchanged).

## 1.0.5 – Nov. 12, 2026

- Headings use the shared heading API in `meck_component_base` 1.2.0 (`Heading::specFields()`, `Heading::resolve()` and the shared `HeadingSettingsTrait`). This module's own copy of `HeadingSettingsTrait` is removed.
- The "Title and intro" heading fields now have the shared labels and help: Title (optional), Heading level H1–H6, Display heading style (now also "Hidden (screen readers only)"), Highlight, Text align center and No heading.
- "No heading" now always means no heading. Before, a filled-in title still printed with it checked.
- Update hook `preparedness_checklist_post_update_shared_heading_api` moves saved settings onto the shared keys, so existing pages keep the same heading text and level. A saved title with "No heading" checked keeps printing because "No heading" is turned off. Covers the block layout, Layout Builder defaults and overrides.
- Depends on `meck_component_base:meck_component_base (>=1.3.0)`.
- Repeating items are collapsible, with a summary line such as "Group 1: Water". A new, empty or invalid item opens on its own; the item the last Add, Move or Remove points to stays open.
- Items have "Move up", "Move down" and "Remove" buttons that name the item for screen readers (for example "Move up: group 2, …"), and "Add another group".
- Block Title is relabelled "Admin label (editors only)"; the core "Display title" checkbox is hidden. The editor note for an empty Title now says the Admin label is used. A "Watch how to update this component" link shows once the how-to video is added.
- Link fields use the shared link field (`meck_component_base` `LinkField`): start typing a page title and pick it, or paste a full web address. A picked page is saved as /node/ID, so no update is needed.
- Error messages name the field and say how to fix it, for example "Link: pick a page, or enter a full web address starting with https://." "About text formats" opens in a new tab. A failed Update no longer leaves an old status message on the form.
- Wording: "Leave empty" for "Leave blank", "button link text", plain color lists (no CSS class names or contrast-ratio jargon).
- The module's `ButtonStyles`, `FormattedText` now extend the shared copies in `meck_component_base` 1.3.0, so wording fixes land once. Class names are unchanged. Plain Poppy red is no longer offered as a button color (it fails contrast); saved Poppy red buttons show as Poppy red adjusted.

## 1.0.4 – Nov. 9, 2026

- Headings use the shared `meck_component_base/heading` library instead of this module's copy. Saved heading text, level, style, highlight and alignment are unchanged. Update hook `preparedness_checklist_update_10001` installs `meck_component_base` on existing sites.

## 1.0.3 – Oct. 29, 2026

- Fixes a blank printout on iPhone and iPad (1.0.2). Safari there no longer prints from a frame. Instead, Print checklist briefly swaps the page for a clean copy of that checklist: the copy is added to the page, everything else is hidden (so the copy shows at the top), and the print sheet opens. Only the checklist, with its current checks, is printed.
- While the print sheet is open, the screen shows that copy with a "Back to page" button (not printed). The page comes back after printing, on the next tap or key press after one second, with Back to page, or when Print is pressed again. Scroll position is kept and focus returns to the Print button. An `afterprint` sent in the first second (iPhone Safari can send it early) is ignored.
- Other browsers still print from a hidden frame, now sized as a Letter page (816 × 1056) and placed off screen instead of 0 × 0, with no opacity or visibility tricks, since a 0 × 0 or see-through frame can print blank. It prints once its document is ready.
- The print copy no longer carries `id`, `style`, `role="status"`, `aria-live` or behavior attributes, so it can't clash with the page.
- Test hook: add `?prep_print=swap` or `?prep_print=frame` to the page URL to force a method.
- No database updates and no setting changes. After updating, run `drush updb -y && drush cr`; placed blocks keep their settings.

## 1.0.2 – Oct. 29, 2026

- Print checklist now prints from its own small document, so Safari on iPhone and iPad prints only that checklist (1.0.1 printed the whole page there). On click, a copy of just that checklist, with its current checks, goes into a hidden same-origin frame, and the frame is printed. Nothing else on the page can end up on paper.
- The print copy keeps the heading (same level), intro, "N of M items checked" line, groups with their counts and the storage note. Buttons, the progress bar, contextual links and Editoria11y marks are left out. Checked items print as a ticked black box and unchecked items as an empty box, so the state is clear in black and white. Items and group boxes don't split across pages.
- The print stylesheet is inlined in the frame, so printing starts right away in the click, as iPhone and iPad need.
- The frame is removed after printing, or on the next tap or key press. Focus returns to the Print button.
- If the frame can't be made, the button falls back to the 1.0.1 in-page method. The browser's own Print (Ctrl+P / Cmd+P) still prints the whole page.

## 1.0.1 – Oct. 29, 2026

- Print checklist button now prints only the checklist it belongs to. While printing, every element outside the chain from the page body down to that checklist is removed from the printout (site header, menus, page title, other blocks and checklists, banners, feedback tabs, admin toolbar, contextual links and Editoria11y marks), so it starts at the top of page 1 with no blank pages.
- With two or more checklists on a page, only the one whose button was clicked prints.
- The browser’s own Print (Ctrl+P / Cmd+P) still prints the whole page.
- Print marks are removed on `afterprint`, when print media ends, or (Safari on iPhone and iPad) on the next tap or key press; the old one-second timer, which could undo the marks before a slow print preview was built, is gone. Focus returns to the Print button.
- Printed checkboxes are drawn as black boxes with a black tick when checked, so the state is clear in black and white. Items and group boxes don't split across pages; the heading stays with its content.

## 1.0.0 – Oct. 23, 2026

- First release: “Preparedness checklist” Layout Builder block in “Mecklenburg Components”.
- Groups of checkboxes (up to 20 groups of up to 30 items), starting with an example basic kit; checks remembered in the visitor’s browser (localStorage) with a privacy note; an announced progress count and bar; Print checklist and Clear all buttons.
- Heading with level H1–H6, display style, highlight color and center align.
- Plain-text fields, server-side validation and editor-only notes.
- Tested on Drupal 10 and 11 with the meck theme CSS; axe 0 violations.
