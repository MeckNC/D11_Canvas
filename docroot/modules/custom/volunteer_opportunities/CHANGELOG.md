# Changelog


## 1.2.3 – Dec. 17, 2026

- Drupal Canvas can offer this block (its settings are fully described). No change to pages.

## 1.2.2 – Dec. 10, 2026

- Buttons look like Meck buttons again (Mike, Dec. 10): the component's link rule
  (`a:not(.usa-button)`) also styled its Meck buttons (`.meck-button`), so they showed as an
  underlined link color on a button background. The rule now skips `.meck-button`.

## 1.2.1 – Dec. 7, 2026

- Sign-up and Waitlist button text: up to 80 characters (was 40).

## 1.2.0 – Dec. 1, 2026

- Color settings use the Meck color picker (CLAUDE.md), not plain lists of
  colors: Highlight, Accent, Button color and Background. The picker offers the same colors as
  before, so saved blocks look the same.
- volunteer_opportunities_post_update_meck_color_picker() rewrites saved
  settings; older values still render through the read-time mapping.

## 1.1.2 – Dec. 1, 2026

- Muted text uses the theme's muted color (var(--meck-block-muted, #5d594d))
  instead of a hard-coded gray, so it follows palette changes.

## 1.1.1 – Nov. 26, 2026

- Buttons are Meck Buttons when meck_buttons is installed (shared mapping in meck_component_base 1.6.0).

## 1.1.0 – Nov. 11, 2026

Admin usability fixes (Layout Builder block forms).

- Block form: the core block Title field is now labelled **Admin label (editors only)**, with a note on when visitors can see it. Heading help text says "Admin label" instead of "block Title".
- Heading fields use the same wording as every Meck component: **Display heading style**, **Highlight**, **Text align center**, **No heading** (the old "the page title already says it" moved into the help text), grouped in an open **Title and intro** section.
- Repeating items are collapsible sections, closed by default. The summary line shows the item's name ("Board 3" style while empty). A new or empty item, the item an Add/Move/Remove button just acted on, and an item with a validation error open automatically.
- **Spots filled (optional)**; the Sign-up link help says why it is required.
- **Last day (optional)** sits right after When.
- Headings use the shared `meck_component_base/heading` library instead of this module's copy (`css/heading.css` and the `heading` library are removed; the CSS was identical). Depends on `meck_component_base`. Update hook `volunteer_opportunities_update_10101` installs it on sites that do not have it.
- Saved block settings keep the same keys and values; no stored data changes.

## 1.0.1 (Oct. 29, 2026)

- AP Style (the county standard for public dates): The "When" field help text now shows an AP Style example:
  "Saturday, Nov. 7, 2026, 9 a.m. to noon". "When" stays free text, so
  existing blocks are unchanged; editors should follow the new example.
- No update hook and no stored data changes.

## 1.0.0 (Oct. 23, 2026)

- First release: Volunteer Opportunities Layout Builder block in “Mecklenburg Components”.
- Heading with level H1–H6, display style, highlight color and center align.
- Plain-text fields, server-side validation and editor-only notes.
- Tested on Drupal 10 and 11 with the meck theme CSS; axe 0 violations.
