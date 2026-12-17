# Changelog

## 1.2.4 – Dec. 17, 2026

- Drupal Canvas can offer this block (its settings are fully described). No change to pages.

## 1.2.3 – Dec. 10, 2026

- Buttons look like Meck buttons again (Mike, Dec. 10): the component's link rule
  (`a:not(.usa-button)`) also styled its Meck buttons (`.meck-button`), so they showed as an
  underlined link color on a button background. The rule now skips `.meck-button`.

## 1.2.2 – Nov. 15, 2026

Muted gray (Mike approved; brief drewb-muted-gray-29-modules, Jarvis 9:17 PM ET).

- Muted text uses MeckNC Colors County 2020 Dark Grey #5d594d instead of the off-palette
  #565c65 (root `--meck-block-muted` reset and `var(--meck-block-muted, …)` fallbacks).
  7.0:1 on white (was 6.7:1); #5d594d is darker, so every light background gains contrast.
  Muted text on the 7 mid-tone tints keeps #3d4551 from meck_component_base.
- No update hook, no config change. Install: replace the module folder, then `drush cr`.

## 1.2.1 – Nov. 15, 2026

Darker muted text on tinted backgrounds.

- Tints follow-up (Mike, 1:53 PM ET): muted/secondary text on the 7 mid-tone
  tint backgrounds uses #3d4551 via --meck-block-muted (reset on the root,
  with a literal #565c65 fallback) so it reaches 4.5:1.
- Requires `meck_component_base (>=1.5.1)`. Install: replace the module
  folder, then `drush updb -y` and `drush cr`. No update hook, no config
  change; saved blocks render as before.

## 1.2.0 – Nov. 15, 2026

Theme-independent colors and type.

- Accent picker offers every visible palette color with 4.5:1 under white
  text (banner and date tile); a palette pick is the ddr--c-block modifier
  plus an inline --meck-block-accent. Saved purple/logo blue/teal render as
  before.
- Background picker offers every visible palette group (County 2020, County
  2027, Park and Rec) with the 4.5:1 text check; a palette pick is printed
  only as an inline --meck-block-bg on the root (class meck-block-bg). Saved
  theme names render exactly as before.
- Heading highlight refs from any visible group print one inline
  --meck-block-highlight on the root (shared .meckco-highlight--block rule
  in meck_component_base).
- The root .ddr resets the block roles; the default purple follows a
  .meck-colors--{group} section.
- Removed the unused .ddr--accent-primary-color-* rules and --ddr-accent.
- Text sizes equal to MeckNC Typography values use --meck-type-* tokens with
  fallbacks.
- Requires `meck_component_base (>=1.5.0)`. Install: replace the module
  folder, then `drush updb -y` and `drush cr`. No update hook, no config
  change; saved blocks render as before.

## 1.1.5 – Nov. 14, 2026

- County 2020 colors in the CSS are written as `var(--meck-county-2020-*,
  #hex)`, so a color changed on the MeckNC Colors page reaches this
  component; the fallback hex keeps today's look when the token CSS is
  missing.

## 1.1.4 – Nov. 14, 2026

Colors now use the MeckNC Colors picker.

- Accent color: the picker (purple, logo blue, teal). Saved short names
  `purple`, `logo-blue`, `teal` are changed to the theme names
  `primary-color-purple`, `secondary-color-logo-blue`,
  `primary-color-teal` by `due_date_reminder_post_update_palette_colors`
  (block layout blocks, Layout Builder defaults and overrides). The card
  still gets the same `ddr--c-purple` / `ddr--c-logo-blue` / `ddr--c-teal`
  class. Old names still render the same before the update runs.
- Button color and section background use the shared lists from
  `meck_component_base` (no more copied lists). The module's own copy of
  `ButtonStyles` now extends the shared one (same output).

Saved values keep rendering exactly the same (checked before and after
on block layout blocks and a Layout Builder page). Requires
`meck_component_base (>=1.4.2)` and `meck_colors (>=1.0.2)`; update
`due_date_reminder_update_10002` turns on MeckNC Colors if it is not on yet. Run `drush updb`
then `drush cr`.

## 1.1.3 – Nov. 13, 2026

- **Watch how to update this component** now shows: the how-to video is
  added, so the button already wired at the top of the Layout Builder
  configure form (above Title) opens it in the shared accessible player.
- Ships the how-to video in this module: `howto/due_date_reminder.mp4` (2:02),
  `howto/due_date_reminder.vtt` captions and `howto/due_date_reminder.txt` transcript.
- No stored data or config changes; no update hook. Still depends on
  `meck_component_base` (heading library rules unchanged).

## 1.1.2 – Nov. 12, 2026

Shared heading API plus the approved admin form fixes (Optimizer review,
Nov. 12). Needs `meck_component_base` 1.2.0. Run `drush updb` and `drush cr`.

Headings
- The heading uses the shared API in `meck_component_base` 1.2.0
  (`Heading::specFields()`, `Heading::resolve()`, the shared
  `HeadingSettingsTrait` and `meck_component_base/heading` CSS). This
  module's copy of `HeadingSettingsTrait` is removed.
- "Title and intro" has the shared fields, labels and help, in the standard
  order: Title (optional), Heading level H1–H6, Display heading style (now
  also "Hidden (screen readers only)"), Highlight, Text align center, No
  heading, Intro (optional).
- "No heading" now always means no heading. Before, a filled-in Title still
  printed with it checked.
- `due_date_reminder_post_update_shared_heading_api` updates saved blocks
  (block layout, Layout Builder defaults and overrides, default and latest
  revisions): a saved Title with "No heading" checked keeps printing
  ("No heading" is turned off for it). Headings on existing pages do not
  change. No config keys are renamed.

Editor form
- Core's Title is "Admin label (editors only)"; "Display title" is hidden
  (`Heading::adminLabelField()`). The editor note says "Admin label".
- Deadlines are collapsible, closed by default, titled "1. Property tax
  bill – Jan. 5, 2027". New, empty, just-moved and invalid items open.
- Buttons: "Add another deadline", "Move up", "Move down", "Remove"; their
  accessible names add the deadline number and name ("Move up: deadline 2,
  Property tax bill").
- Button fields: "Primary/Secondary button link text (optional)" and
  "… link (optional)", with plain help (no URL scheme list). One pair error:
  "Deadline 2: Primary button link: add the link, or clear the link text."
- Errors follow "[Item N:] Field name: what to do", for example "Deadline 3:
  Deadline name is required." and "Due date: pick a date from the calendar."
- Display group (last, closed): Layout is "Full block (…)" / "Compact banner
  (…)"; "Color" is "Accent color"; contrast ratios are no longer in help;
  optional fields say "(optional)" and what happens when left empty.
- Shorter help on Intro, Details and If you are late; Due date help shows
  how the date appears ("Jan. 5, 2027").
- "About text formats" links open in a new tab ("(opens in a new tab)"),
  so unsaved Layout Builder changes are not lost.
- Fixed: after a failed Update, the last Add/Move/Remove status message
  ("Deadline 1 moved to position 2.") was shown and announced again.
- `HowtoVideo::addToForm()` is called, so the "Watch how to update this
  component" button appears once `howto/due_date_reminder.mp4` is added.

Depends on `meck_component_base:meck_component_base (>=1.2.0)`.

## 1.1.1 – Nov. 9, 2026

- Headings use the shared `meck_component_base/heading` library instead of this module's copy. Saved heading text, level, style, highlight and alignment are unchanged. Update hook `due_date_reminder_update_10001` installs `meck_component_base` on existing sites.

## 1.1.0 (Oct. 31, 2026)

- "Pay button text/link" renamed **Primary button text/link**; it renders as the
  primary button style. "Second link text/Second link" renamed **Secondary
  button text/link**; it renders as the secondary (outline) style. Labels and
  help text only: config keys stay `pay_*` / `more_*`, so saved blocks keep working.
- **Details** and **If you are late** are now rich text (CKEditor 5 text
  format), default **Full HTML** (first allowed format if the editor lacks
  Full HTML). Stored as `{value, format}` and rendered through the text format.
- Plain text saved by 1.0.x renders exactly as before. When edited, it opens as
  the equivalent HTML with a note; the next save stores rich text. No update hook.
- Help text: editors are responsible for headings inside the rich text (one
  level below the deadline name) and for descriptive link text.
- New `js/builder.js` keeps CKEditor content through add/remove/move; tray CSS
  for the editors; front-end styles for rich text (`.ddr__details`, `.ddr__late-body`).
- Config schema: `description` and `late` are `type: ignore` (they may be a
  legacy string or a `{value, format}` mapping).

## 1.0.1 (Oct. 29, 2026)

- Dates now follow AP Style, the county standard for all public dates:
  Jan., Feb., Aug., Sept., Oct., Nov. and Dec. are abbreviated with a day;
  March, April, May, June and July are always spelled out; no ordinals;
  weekdays spelled out; the year is always shown (public record).
  Example: "Thursday, Jan. 15, 2026"; list items now show the year visibly
  ("Jan. 15, 2026"), not only to screen readers. The calendar tile month
  uses AP abbreviations ("Sept.", "March").
- New `src/ApDate.php` helper (copied into this module, no dependency on any
  other module). `<time datetime>` attributes stay machine-readable ISO.
- No update hook and no stored data changes.

## 1.0.0 (Oct. 23, 2026)

- First release: Due Date Reminder Layout Builder block in “Mecklenburg Components”.
- Heading with level H1–H6, display style, highlight color and center align.
- Plain-text fields, server-side validation and editor-only notes.
- Tested on Drupal 10 and 11 with the meck theme CSS; axe 0 violations.
