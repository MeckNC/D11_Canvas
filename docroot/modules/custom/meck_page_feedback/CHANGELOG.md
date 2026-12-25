# Changelog


## 1.4.3 – Dec. 25, 2026

- Phones: the widget is centered again, with the same space on both sides. It sat against the left
  edge with a gap on the right.
- The accent bar under the question and the thank-you starts under the heading's first letter. It
  sat at the left edge of the card while the heading was centered.

## 1.4.2 – Dec. 17, 2026

- Drupal Canvas can offer this block (its settings are fully described). No change to pages.

## 1.4.1 – Dec. 12, 2026

- #986: the question and thank-you headings are H2s at the MeckNC Typography H2 size (they were
  20px, below the page's 24px H3s). The size comes from the theme's meck-headings.css; the
  component sets none.

## 1.4.0 – Dec. 10, 2026

- Display only (Mike, Dec. 10, style guide 1.4): a new block setting, "Display only (a sample)".
  The widget then shows to everyone, signed in or not (the block was visible to anonymous
  visitors only, so it never appeared for signed-in editors), its Yes and No buttons are
  disabled with a short "Display only" note, and it has no script, so nothing can be sent. A
  display-only block does not stop the automatic widget from being added to the page.

## 1.3.2 – Dec. 7, 2026

- The thumbs-up icon in the "Page feedback" tab badge has its size in the markup (14px), so it no
  longer draws huge on pages where the tab's stylesheet isn't attached (Layout Builder).

## 1.3.1 – Dec. 4, 2026

- Update `meck_page_feedback_update_10106`: each older content type checked
  for automatic placement (Page, Service, News, Facility, Global, Event,
  Historic Property, Ordinance) now also checks its Meck type, so Meck Page,
  Meck Service and the other Meck types show the widget again.

## 1.3.0 – Nov. 30, 2026

Page feedback on the Content page.

- New **Page feedback** column on Content (`/admin/content`), after Updated,
  for users with "View page feedback": a green bar for the helpful share when
  at least half the answers are Yes, or a red bar for the not-helpful share
  when most are No. The longer the bar, the closer to 100%. Text beside it
  says the same with the number of responses; "No feedback" when there are
  none. Each bar links to the page's Page feedback tab. Sortable by helpful %
  (pages without answers last).
- Views field "Page feedback" (`meck_page_feedback_bar`) on content, so other
  content views can use it. One query per page of results
  (`FeedbackStorage::nodeStats()`).
- Colors from MeckNC Colors: County 2027 Green and County 2020 Poppy Red
  adjusted (palette variables).
- Update `meck_page_feedback_update_10105` adds the column to each site's
  Content view (the deploy runs `drush updb`; no config import needed). The
  module's install does the same; uninstalling takes it off first so the
  Content view is not disabled.
- Install: replace the module folder, then `drush updb -y` and `drush cr`.

## 1.2.3 – Nov. 23, 2026

- Show the “Was this page helpful?” widget only to anonymous users.
- Vary cached pages by whether the visitor is signed in.

## 1.2.2 – Nov. 15, 2026

Muted gray (Mike approved; brief drewb-muted-gray-29-modules, Jarvis 9:17 PM ET).

- Muted text uses MeckNC Colors County 2020 Dark Grey #5d594d instead of the off-palette
  #565c65 (root `--meck-block-muted` reset and `var(--meck-block-muted, …)` fallbacks).
  7.0:1 on white (was 6.7:1); #5d594d is darker, so every light background gains contrast.
  Muted text on the 7 mid-tone tints keeps #3d4551 from meck_component_base.
- No update hook, no config change. Install: replace the module folder, then `drush cr`.

## 1.2.1 – Nov. 15, 2026

Hardcoded gray text now uses --meck-block-muted.

- Tints follow-up 2 (Checker, 2:35 PM ET): the character-counter text that was a literal #4a4a4a now uses
  var(--meck-block-muted, #565c65) (or the component muted variable that
  already points at it), so it reaches 4.5:1 on the 7 mid-tone tint
  backgrounds. Borders and backgrounds are unchanged.
- Requires `meck_component_base (>=1.5.1)`.
- Install: replace the module folder, then `drush updb -y` and `drush cr`.
  No update hook, no config change; saved blocks render as before.

## 1.2.0 – Nov. 15, 2026

Theme-independent colors and type.

- Heading highlight picker (widget settings) keeps palette refs from any
  visible group instead of dropping them; the heading prints one inline
  --meck-block-highlight.
- The root .mpf resets the block roles; the default purple warning icon
  follows a .meck-colors--{group} section. Focus outlines are unchanged.
- Text sizes equal to MeckNC Typography values use --meck-type-* tokens with
  fallbacks.
- Requires `meck_component_base (>=1.5.0)`. Install: replace the module
  folder, then `drush updb -y` and `drush cr`. No update hook, no config
  change; saved blocks render as before.

## 1.1.8 – Nov. 14, 2026

- Widget settings **Heading highlight** and **Button color** use the MeckNC
  Colors swatch picker; saved palette refs are stored as theme names. The
  private `ButtonStyles` extends the shared one. Saved values stay theme
  class names, so the markup is unchanged.
- County 2020 colors in the CSS are written as `var(--meck-county-2020-*,
  #hex)`, so a color changed on the MeckNC Colors page reaches this
  component; the fallback hex keeps today's look when the token CSS is
  missing.
- Update `meck_page_feedback_update_10104` turns on MeckNC Colors. Requires
  `meck_component_base (>=1.4.2)` and `meck_colors (>=1.0.2)`.

## 1.1.7 – Nov. 13, 2026

- **Watch how to update this component.** The Layout Builder configure form
  now calls `HowtoVideo::addToForm()`, so a **Watch how to update this
  component** button sits at the top of the form (above Title). It opens the
  shared accessible player from `meck_component_base` (captions on by
  default, transcript, Close and Esc). The button is a plain
  `type="button"`: it never submits, rebuilds or autosaves the form and
  stores no config.
- Ships the how-to video in this module: `howto/meck_page_feedback.mp4` (1:38),
  `howto/meck_page_feedback.vtt` captions and `howto/meck_page_feedback.txt` transcript.
- No stored data or config changes; no update hook. Still depends on
  `meck_component_base` (heading library rules unchanged).

## 1.1.6 – Nov. 12, 2026

- Headings use the shared `HeadingSettingsTrait` from `meck_component_base`; this module's own copy is removed. Saved settings use the same keys and values, so no update hook is needed.
- Block Title is relabelled "Admin label (editors only)"; the core "Display title" checkbox is hidden.
- Depends on `meck_component_base:meck_component_base (>=1.3.0)`.

## 1.1.5 – Nov. 11, 2026

Admin usability fixes (Layout Builder block forms).

- Block form: the core block Title field is now labelled **Admin label (editors only)**, with a note on when visitors can see it. Heading help text says "Admin label" instead of "block Title".
- Block form: the question and heading settings are grouped in an open **Title and intro** section. Labels match the other Meck components: **Display heading style**, **Highlight**, **Text align center** (also on the site-wide settings form).
- The block still saves `data.heading`, `data.heading_level`, `data.heading_display`, `data.heading_highlight`, `data.heading_center`; no stored data changes.

## 1.1.4 – Nov. 9, 2026

- Headings use the shared `meck_component_base/heading` library instead of this module's copy. Saved heading text, level, style, highlight and alignment are unchanged. Update hook `meck_page_feedback_update_10103` installs `meck_component_base` on existing sites.
- The shared stylesheet includes the poppy-red highlight rule this module's old `css/heading.css` left out.

## 1.1.3 (Nov. 1, 2026)

- **12px corners:** the Yes / No and Send feedback / Skip buttons now have
  12px rounded corners (they were 8px), in every button color, with the meck
  theme and with other themes. The widget panel and the personal-information
  note, which used the same 8px corner, are now 12px too.
- The comment box keeps its 4px corner, so it still looks like a text field.
- The new corner applies inside the widget only (`.mpf .usa-button`); other
  buttons on the site are not changed.
- Layout, button classes, colors, focus outlines and text sizes are
  unchanged from 1.1.2.
- Files: `components/page-feedback/page-feedback.css`,
  `css/button-fallback.css`.
- No update hook, no config or database changes. Run `drush cr`.

## 1.1.2 (Nov. 1, 2026)

- **Centered buttons:** the Yes / No buttons and the Send feedback / Skip
  buttons are now centered in the widget, on desktop and phone. On phones
  (767px and narrower) the buttons still share the full width, as before.
- **Centered question and thank-you:** the question (“Was this page
  helpful?”) and the thank-you message are centered with the buttons. The
  thank-you check mark now sits above the text. The template adds
  `meckco-heading-text-align--center` to those two headings, so a heading
  highlight bar is centered by the meck theme too.
- **Follow-up form stays left-aligned:** its heading, reasons, personal-
  information note, comment box and counter are unchanged, for easier
  reading. The **Center the heading** setting now only changes this
  follow-up heading, and its help text says so.
- Button classes (`usa-button usa-button--secondary` / `--outline`), colors,
  corners, focus outlines and text sizes are unchanged.
- Files: `components/page-feedback/page-feedback.css`,
  `components/page-feedback/page-feedback.twig`,
  `src/Form/WidgetSettingsElements.php` (help text),
  `src/HeadingSettingsTrait.php` (comment).
- No update hook, no config or database changes. Run `drush cr`.
- Docs: README and WCAG report headings now show the current version; WCAG
  report dates use AP Style; README notes the 1.1.1 AP Style dates; the
  1.1.0 entry below now names the permission as it appears on the
  Permissions page (*View page feedback*).

## 1.1.1 (Oct. 29, 2026)

- Dates now follow AP Style, the county standard for all public dates:
  Jan., Feb., Aug., Sept., Oct., Nov. and Dec. are abbreviated with a day;
  March, April, May, June and July are always spelled out; no ordinals;
  weekdays spelled out; the year is always shown (public record).
- Times follow AP Style: "9 a.m.", "4:30 p.m.", "noon", "midnight", and
  ranges as "9 a.m. to 5 p.m.".
  Applies to the node feedback tab and the site report. Chart week labels
  stay compact ("Oct. 5–11") with no year. CSV exports keep Y-m-d H:i.
- New `src/ApDate.php` helper (copied into this module, no dependency on any
  other module). `<time datetime>` attributes stay machine-readable ISO.
- No update hook and no stored data changes.

## 1.1.0 (Oct. 27, 2026)
- **Report upgrades** at `/admin/reports/page-feedback` (Reports › Page feedback, permission *View page feedback* / `view page feedback`):
  - *Helpful rate by page* columns are sortable (Page, Responses, Yes, No, Helpful %, Latest comment) with `aria-sort`; default remains least helpful first.
  - New **Latest comment** column (date of the newest response with a comment, in the date range).
  - **Drill-down**: the page title opens the report filtered to that page, jumping to its individual responses; a banner shows which page and links back to all pages. “View page” and “Page feedback tab” links stay in the row.
  - **Export by page (CSV)**: new route `/admin/reports/page-feedback/export-pages` (same permission, same filters and sort): path, node ID, title, responses, yes, no, helpful %, needs review, latest response, latest comment. The existing responses CSV is now labelled *Export responses (CSV)*.
- No database or config changes, no update hook. Run `drush cr` so the new route is registered.

## 1.0.2 (Oct. 26, 2026)
- **New setting: Text size** (Small, Medium, Large) on the settings page (`/admin/config/content/page-feedback`, under *Widget text and style*). Config key `text_size` in `meck_page_feedback.settings`.
  - **Small** (default): 14px text, 17.5px question. **Medium**: 16px text, 20px question. **Large**: the original 1.0.0/1.0.1 look.
  - Applies to the automatic widget and to placed blocks. A block's own *Text size* defaults to “- Use site-wide setting -” (block config `data.text_size`, empty = site setting).
  - The widget wrapper gets `mpf--size-small`, `mpf--size-medium` or `mpf--size-large`. Small and Medium size everything in em from the wrapper: question, buttons, reasons, comment form, personal-information note, counter, errors and thank-you.
  - A heading style chosen in the settings (“Looks like H…”) keeps its own size.
- **Update hook `meck_page_feedback_update_10102`:** sets `text_size: small` on existing sites. If a valid value is already there, it is left alone. Run `drush updb -y` then `drush cr`.
- No database table changes.

## 1.0.1 (Oct. 24, 2026)
- **Widget:** the first step is now just the question and the Yes / No buttons. The line “This is only for comments about this page. Need help? Contact us.” was removed.
- **After Yes:** the vote is saved, then an optional “Anything we could improve? (optional)” comment box appears with Send feedback and Skip. Skip, or sending, shows “Thank you for your feedback. … Glad it helped.” There are no reason checkboxes for Yes.
- **Contact link:** “Need help or an answer? Contact us” now appears only in the personal-information warning above the comment box, after both Yes and No.
- **Server:** Yes responses can now get a comment once, through the same signed token, time window and personal-information scrubbing as No. Reasons sent with a Yes are ignored.
- **Reports:** Yes comments appear in the report, the node tab and the CSV (Reason shows “—”).
- No database changes and no update hook. Clear caches after upgrading.

## 1.0.0 (Oct. 24, 2026)
First release.
- **Widget:** “Was this page helpful?” (SDC `page-feedback`).
  - After No, optional reasons and a 500-character comment.
  - Personal information is removed on the server before saving.
  - Honeypot, flood limits, CSRF and same-origin checks; works with the page cache.
- **Block:** Page feedback (Mecklenburg Components), with heading H1–H6, display style, highlight, center, and button color.
- **Automatic placement:** at the bottom of the full node view for chosen content types, new pages included, with path exclusions. No second widget where the block is placed.
- **Settings:** `/admin/config/content/page-feedback`.
- **Drush:** `meck-feedback:enable|disable|stats|purge`.
- **Report:** `/admin/reports/page-feedback`.
  - Filters for date range, page, Yes/No and keyword.
  - Helpful % by page with a “Needs review” flag.
  - Responses table, CSV export and paging.
- **Node tab:** “Page feedback” tab with a helpful-% badge, weekly trend, latest comments, filters and export. Includes an empty state and a “widget isn’t on this page” state.
- **Cron:** retention purge (off by default) and an optional weekly digest email.
- **Permissions:** *view page feedback*, *administer page feedback*.
