# Changelog

## 1.3.7 – Dec. 17, 2026

- Drupal Canvas can offer this block (its settings are fully described). No change to pages.

## 1.3.6 – Dec. 10, 2026

- Buttons look like Meck buttons again (Mike, Dec. 10): the component's link rule
  (`a:not(.usa-button)`) also styled its Meck buttons (`.meck-button`), so they showed as an
  underlined link color on a button background. The rule now skips `.meck-button`.

## 1.3.5 – Nov. 26, 2026

- The fallback Copy link button class is a Meck Button (White Orange).

## 1.3.4 – Nov. 15, 2026

Muted gray (Mike approved; brief drewb-muted-gray-29-modules, Jarvis 9:17 PM ET).

- Muted text uses MeckNC Colors County 2020 Dark Grey #5d594d instead of the off-palette
  #565c65 (root `--meck-block-muted` reset and `var(--meck-block-muted, …)` fallbacks).
  7.0:1 on white (was 6.7:1); #5d594d is darker, so every light background gains contrast.
  Muted text on the 7 mid-tone tints keeps #3d4551 from meck_component_base.
- No update hook, no config change. Install: replace the module folder, then `drush cr`.

## 1.3.3 – Nov. 15, 2026

"Copy link" buttons keep their contrast on tinted backgrounds.

- Print button fix (Mike, 3:22 PM ET), same fix for the FAQ: the "Copy link
  to this question" icon buttons are theme-red outline buttons on the block
  background. They are now built with ButtonStyles::build(): unchanged on
  white; on a background where #d93838 misses 4.5:1 they use Poppy red
  (dark) #811818 for the icon and border, and a #811818 fill with a white
  icon on hover and press.
- Pressed (:active) <button>s with custom colors use the hover colors, and
  custom (tinted) buttons show a link-blue (#1a4480) focus ring: the
  theme's #2491ff ring missed 3:1 on the tints.
- Found by this fix's axe run: the module's own
  HeadingSettingsTrait::backgroundStyle() printed only --meck-block-bg, so
  on the 7 mid-tone tints the filter hint (.faq__hint) stayed #565c65
  (3.18:1 to 4.28:1). It now uses ComponentColors::blockStyle(), which adds
  --meck-block-muted: #3d4551 on those tints (4.565:1 or better).
- Requires `meck_component_base (>=1.5.3)`. Install: replace the module
  folder, then `drush updb -y` and `drush cr`. No update hook, no config
  change.

## 1.3.2 – Nov. 15, 2026

Hardcoded gray text now uses --meck-block-muted.

- Tints follow-up 2 (Checker, 2:35 PM ET): hint text that was a literal #4a4a4a now uses
  var(--meck-block-muted, #565c65) (or the component muted variable that
  already points at it), so it reaches 4.5:1 on the 7 mid-tone tint
  backgrounds. Borders and backgrounds are unchanged.
- Install: replace the module folder, then `drush updb -y` and `drush cr`.
  No update hook, no config change; saved blocks render as before.

## 1.3.1 – Nov. 15, 2026

Darker muted text on tinted backgrounds.

- Tints follow-up (Mike, 1:53 PM ET): muted/secondary text on the 7 mid-tone
  tint backgrounds uses #3d4551 via --meck-block-muted (reset on the root,
  with a literal #565c65 fallback) so it reaches 4.5:1.
- Requires `meck_component_base (>=1.5.1)`. Install: replace the module
  folder, then `drush updb -y` and `drush cr`. No update hook, no config
  change; saved blocks render as before.

## 1.3.0 – Nov. 15, 2026

Theme-independent colors and type.

- Background and heading highlight pickers offer every visible palette
  group; refs render as inline --meck-block-bg / --meck-block-highlight on
  the root only. Saved theme names render exactly as before.
- The help button checks contrast against a palette background's own hex.
- The root .faq resets the block roles; the default purple (title, topics,
  chips) follows a .meck-colors--{group} section.
- Removed the unused .faq--accent-* rules and --faq-accent (no accent
  setting exists).
- Intro text uses --meck-type-paragraph-size (fallback 1.125rem).
- Requires `meck_component_base (>=1.5.0)`. Install: replace the module
  folder, then `drush updb -y` and `drush cr`. No update hook, no config
  change; saved blocks render as before.

## 1.2.3 – Nov. 14, 2026

- **Button color**, **Background** and **Heading highlight** use the MeckNC
  Colors swatch picker. The private `ButtonStyles` now extends the shared
  `meck_component_base` one, so palette refs work. A **Black** heading
  highlight also prints `text-color-cool-black`, like the shared heading.
  Saved values stay theme class names, so the markup is unchanged.
- County 2020 colors in the CSS are written as `var(--meck-county-2020-*,
  #hex)`, so a color changed on the MeckNC Colors page reaches this
  component; the fallback hex keeps today's look when the token CSS is
  missing.
- Update `faq_list_update_10002` turns on MeckNC Colors. Requires
  `meck_component_base (>=1.4.2)` and `meck_colors (>=1.0.2)`.

## 1.2.2 – Nov. 13, 2026

- **Watch how to update this component.** The block form has a how-to video
  button at the top (above Title). It opens the shared, accessible player
  from `meck_component_base` 1.1.0 (captions, transcript, Close, Esc). The
  button is `type="button"` and never submits or saves the form.
- Video, captions and transcript live in this module:
  `howto/faq_list.mp4`, `howto/faq_list.vtt`, `howto/faq_list.txt`. The
  button only shows when the `.mp4` is present.
- Ships the how-to video: `howto/faq_list.mp4` (1:55), `howto/faq_list.vtt`
  captions and `howto/faq_list.txt` transcript.
- Requires `meck_component_base` 1.1.0 or later (already a dependency since
  1.2.1). No stored data or config changes, no update hook.

## 1.2.1 – Nov. 9, 2026

- Headings use the shared `meck_component_base/heading` library instead of this module's copy. Saved heading text, level, style, highlight and alignment are unchanged. Update hook `faq_list_update_10001` installs `meck_component_base` on existing sites.

## 1.2.0 (Oct. 30, 2026)

- **Rich text answers.** Each answer is now a Drupal `text_format` field with CKEditor 5 (stored as `{value, format}`). The format defaults to **Full HTML** when the editor may use it, otherwise the first format they may use; editors can pick any format they have access to.
- Works in the Layout Builder off-canvas tray: CKEditor attaches to rows added by **Add question**, and survives remove, move up/down and other AJAX rebuilds. A small `js/builder.js` behavior copies every editor's content back into its textarea before any tray button submits (belt and braces on top of core's serialize step).
- Answers render with `processed_text` and the saved format (cache metadata and attachments from the filters bubble up).
- **Backward compatible, no update hook.** Answers saved by 1.0–1.1.1 are plain strings and render byte-for-byte as before. Editing such a block prefills the editor with the same HTML (paragraphs, line breaks, bullet lists, auto-linked URLs, emails and phone numbers) plus a note; saving the block stores rich text.
- FAQPage JSON-LD `acceptedAnswer.text` is the processed answer HTML reduced to plain text, whitespace collapsed.
- The **Filter questions** box searches the rendered answer text (word boundaries kept between paragraphs and list items).
- Help text now says answers are rich text; "Plain text only" removed. The 5,000-character answer limit was removed (HTML markup counts toward length).
- CSS for rich answers: numbered lists, nested lists, blockquotes, tables (scroll), images and figures. Tray CSS keeps the editor inside the narrow tray.
- Config schema: `answer` is now `text_format`.

## 1.1.1 (Oct. 29, 2026)

- Dates now follow AP Style, the county standard for all public dates:
  Jan., Feb., Aug., Sept., Oct., Nov. and Dec. are abbreviated with a day;
  March, April, May, June and July are always spelled out; no ordinals;
  weekdays spelled out; the year is always shown (public record).
  Example: "Last reviewed: Oct. 29, 2026".
- New `src/ApDate.php` helper (copied into this module, no dependency on any
  other module). `<time datetime>` attributes stay machine-readable ISO.
- No update hook and no stored data changes.

## 1.1.0 (Oct. 27, 2026)

- **Deep linking** (new block setting *Link to each question*, on by default; config key `deep_links`, existing blocks get it on).
  - Every question gets a stable id made from its text (`faq-how-do-i-pay`), unique within the block and on the page (`-2`, `-3`).
  - Opening `page#faq-…` scrolls to the question, moves focus to it and highlights it (poppy red left accent bar). If the search filter hides it, the filter is cleared first. Also works on `hashchange`.
  - Each question has a **Copy link** button (`usa-button usa-button--outline`, theme Font Awesome link icon, visually hidden label “Copy link to this question”). It updates the address bar with `history.replaceState` and copies the full link; a polite status says “Link copied”.
  - Turning the setting off keeps the 1.0.0 markup and ids.
- The search filter now only matches question and answer text.
- No update hook needed (new setting defaults on when missing).

## 1.0.0 (Oct. 24, 2026)

- First release: FAQ List Layout Builder block (“FAQ list (all answers visible)”) in “Mecklenburg Components”.
- Heading with level H1–H6, display style, highlight color and center align.
- Plain-text fields, server-side validation and editor-only notes.
- Tested on Drupal 10 and 11 with the meck theme CSS; axe (WCAG 2.0/2.1 A and AA): 0 violations.
