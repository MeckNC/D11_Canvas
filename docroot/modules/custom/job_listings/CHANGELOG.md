# Changelog

## 1.1.6 – Dec. 17, 2026

- Drupal Canvas can offer this block (its settings are fully described). No change to pages.

## 1.1.5 – Dec. 10, 2026

- Meck Buttons (Mike, Dec. 10, style guide 9.6): Search is a solid orange Meck button and
  View job a white Meck button with orange text and border, instead of the USWDS
  usa-button--secondary and usa-button--outline classes.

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

Darker muted text on the tints now reaches the job listing note.

- Found by the Print button fix's axe run (Nov. 15, 2026, ~3:30 PM ET): the
  module's own HeadingSettingsTrait::backgroundStyle() printed only
  --meck-block-bg, so on the 7 mid-tone tints the note under the list
  (.job__note, var(--job-muted)) stayed #565c65 (3.18:1 to 4.28:1). It now
  uses ComponentColors::blockStyle(), which adds --meck-block-muted:
  #3d4551 on those tints (4.565:1 or better), like the other components.
- Install: replace the module folder, then `drush updb -y` and `drush cr`.
  No update hook, no config change.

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

- Background, accent and heading highlight pickers offer every visible
  palette group (with the shared contrast filters); a palette pick is saved
  as its ref and printed only as an inline --meck-block-bg /
  --meck-block-accent / --meck-block-highlight on the block root. Saved
  theme names render exactly as before.
- The root .job resets --meck-block-primary/accent/bg/highlight; the default
  purple (title, tags, pills, default accent) follows a
  .meck-colors--{group} section; a block's own pick overrides it.
- Intro text uses --meck-type-paragraph-size (fallback 1.125rem).
- Requires `meck_component_base (>=1.5.0)`. Install: replace the module
  folder, then `drush updb -y` and `drush cr`. No update hook, no config
  change; saved blocks render as before.

## 1.0.9 – Nov. 14, 2026

- **Accent color** (4 colors), **Background** (faded purple, overlay gray,
  white; default faded purple) and **Heading highlight** use the MeckNC
  Colors swatch picker. A **Black** heading highlight also prints
  `text-color-cool-black`. Select fallback label changes only: "Poppy red
  (adjusted)", "None" listed first. Saved values stay theme class names, so
  the markup is unchanged.
- County 2020 colors in the CSS are written as `var(--meck-county-2020-*,
  #hex)`, so a color changed on the MeckNC Colors page reaches this
  component; the fallback hex keeps today's look when the token CSS is
  missing.
- Update `job_listings_update_10002` turns on MeckNC Colors. Requires
  `meck_component_base (>=1.4.2)` and `meck_colors (>=1.0.2)`.

## 1.0.8 – Nov. 14, 2026

- **Watch how to update this component.** The Layout Builder configure form
  now calls `HowtoVideo::addToForm()`, so a **Watch how to update this
  component** button sits at the top of the form (above Title). It opens the
  shared accessible player from `meck_component_base` (captions on by
  default, transcript, Close and Esc). The button is a plain
  `type="button"`: it never submits, rebuilds or autosaves the form and
  stores no config. The button is hidden when `howto/job_listings.mp4` is
  missing.
- Ships the how-to video in this module: `howto/job_listings.mp4` (2:14),
  `howto/job_listings.vtt` captions and `howto/job_listings.txt` transcript.
  The first package may ship a short placeholder video so the button can be
  checked; replace the three files with the recorded how-to (see
  `/workspace/job-listings-full/push/rebuild-with-video.sh`) before the
  branch is pushed.
- The `meck_component_base` dependency now requires `>=1.1.0` (the how-to
  player; the IDE and component-base branch have 1.4.0). Saved settings are
  unchanged. No update hook.

## 1.0.7 – Nov. 9, 2026

- Headings use the shared `meck_component_base/heading` library instead of this module's copy. Saved heading text, level, style, highlight and alignment are unchanged. Update hook `job_listings_update_10001` installs `meck_component_base` on existing sites.

## 1.0.6 (Nov. 1, 2026)

- Buttons now use the meck theme's USWDS classes instead of the module's
  purple `job-btn` style: **Show jobs** (the filter's main action) is
  `usa-button usa-button--secondary` and **View job** on each card is
  `usa-button usa-button--outline`. Both keep 12px corners, a 44px minimum
  height and the 3px #1a4480 focus outline. Contrast is 4.59:1 at rest and
  on hover (white on #d93838 and #d93838 on white).
- Removed all `job-btn` CSS, including the purple-only white icon rules.
  The external-link icon rules (for an icon added by extlink or the theme)
  now target `.job .usa-button` and follow the button text color.
- New `job_listings/button_fallback` library (`css/button-fallback.css`),
  attached only when the active theme is not meck or a meck sub-theme, so
  the buttons keep the same look on other themes.
- Links styled as buttons no longer get the module's blue underlined link
  color (`.job a:not(.usa-button)`).
- No update hook: no setting or saved block stores a button style.

## 1.0.5 (Oct. 29, 2026)

- Cards, panels, messages and buttons now use 12px corners (cards, panels
  and messages were 6px, buttons 4px), matching the other Mecklenburg
  components. Form fields and tags are unchanged.
- Dates now follow AP Style, the county standard for all public dates:
  Jan., Feb., Aug., Sept., Oct., Nov. and Dec. are abbreviated with a day;
  March, April, May, June and July are always spelled out; no ordinals;
  weekdays spelled out; the year is always shown (public record).
  Example: closing date "Nov. 6, 2026" (was "November 6, 2026"),
  "March 15, 2027".
- New `src/ApDate.php` helper (copied into this module, no dependency on any
  other module). `<time datetime>` attributes stay machine-readable ISO.
- No update hook and no stored data changes.

## 1.0.4 (Oct. 29, 2026)

### Added

- **Short description (optional)** for each typed-in job: plain text, up to
  300 characters, with a live "N characters left" count in the editor form
  (announced to screen readers at 20, 10 and 0 left) and server-side length
  validation. It shows on the card under the Department / Salary / Closes
  facts as `<p class="job-card__desc">`, and the keyword filter searches it.
- The jobs feed can map a **Short description** too (Configuration > Web
  services > Job listings feed > "Where each value is"). Tags are stripped
  and it is cut to 300 characters. New installs map `description`; existing
  sites leave it empty until an administrator sets it.
- Jobs saved before 1.0.4 have no description and render exactly as before.
  No update hook is needed and no data is changed.

### Fixed

- The external-link icon added by the extlink module or theme
  (`span.extlink` / `svg.svg-inline--fa`) showed dark on the purple
  **View job** button. Scoped rules in the component CSS now make the icon
  follow the button text color (`currentColor`): white on the purple button
  at rest, on hover and on focus, and matching the text on any outline or
  secondary variant. In forced-colors mode it uses the link color.

## 1.0.3 (Oct. 23, 2026)

### Changed

- The block is listed under **Mecklenburg Components** in Layout Builder's
  "Add block" list and the block library.

## 1.0.2 (Oct. 23, 2026)

### Fixed

- The heading did not show when the title was typed only in the block's own
  **Title** field (the one Layout Builder pre-fills with the block name) and
  the component's Heading field was left empty. Now an empty heading uses the
  block Title, at the chosen heading level and style. This is read at render
  time, so blocks saved with older versions get their heading without being
  re-saved and no update hook is needed.
- New **No heading (the page title already says it)** checkbox, for blocks
  that should have no heading at all (`heading_none` in the block settings
  schema).
- Checking the core **Display title** box no longer prints the title twice:
  the Title becomes the component heading and the core title stays hidden.
  Blocks saved earlier with **Display title** on keep their single core title
  until they are re-saved.
- The Layout Builder preview has an editor note when the block Title is used
  as the heading.

## 1.0.1 (Oct. 23, 2026)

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

## 1.0.0 (Oct. 23, 2026)

- First release: "Job openings" Layout Builder block and SDC component
  `job_listings:job-listings`. Jobs from a configurable RSS, Atom or JSON
  feed, or typed in by editors. Department and keyword filters (a GET form
  that works without JavaScript, enhanced with in-place filtering and an
  announced count), department-only mode, sorting, hiding closed jobs, and
  empty, no-match and feed-error messages.
- Title settings from the meck subheading atom in a reusable
  `HeadingSettingsTrait` with config schema (`job_listings.heading_settings`):
  Title, Heading level H1–H6, Display heading style, Highlight, Text align
  center. Background (`colors.bgColor`) and accent (`colors.primaryColor`)
  options.
- Feed settings: https only, no redirects, 2 MB cap, no DTDs, URLs with
  keys or tokens refused, last good copy kept, 60-second retry after a
  failure, cron refresh. No secrets stored.
- Tested on Drupal 10.6 and 11.4 (Olivero, Claro), with 0 axe violations on
  the front end and the Layout Builder form.
