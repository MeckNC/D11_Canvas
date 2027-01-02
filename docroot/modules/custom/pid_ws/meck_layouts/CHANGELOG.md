# Changelog

## 2.0.57 – Jan. 1, 2027

- Text no longer touches the links, cards, videos or frames right above or below it in a section. Two alerts in a row have space between them.

## 2.0.56 – Dec. 26, 2026

- Canvas headings, text, buttons, questions and cards placed straight in a Full width section get the site gutter instead of touching the edge of the page. Heroes stay edge to edge.
- Action cards line up with the heading above them.

## 2.0.55 – Dec. 19, 2026

- Canvas: content inside One, Two, Three and Four column sections can be
  clicked and selected in the preview again (the shared section template now
  marks each column for Canvas). Before, only the section itself could be.

## 2.0.54 – Dec. 19, 2026

- Turns off the old toolbars that core Navigation replaced: Gin Layout
  Builder, Gin Toolbar, Admin Toolbar and core Toolbar. Admin Toolbar Extra
  Tools stays for Navigation's Tools menu. Editors see no change.

## 2.0.51 – Dec. 18, 2026

- Plain-language section settings: "Space above and below", "Space inside",
  "Column widths" and "Space between columns", with named choices (Small,
  Medium, "Half and half"...) instead of codes. Plainer section and page
  title descriptions. Stored values are unchanged.

## 2.0.50 – Dec. 18, 2026

- Sections' background color is marked as a palette ref (a JSON schema pattern that also allows
  empty), so Drupal Canvas offers the Meck color picker instead of a text box.

## 2.0.49 – Dec. 18, 2026

- Drupal Canvas lists the sections as Full width, One column, Two columns, Three columns, Four
  columns and Card row, without "Meck". Layout Builder's names are unchanged.

## 2.0.48 – Dec. 16, 2026

- Meck page title: the plain-text summary shows in Drupal Canvas when the filtered summary is empty.

## 2.0.47 – Dec. 15, 2026

- New sections start with Medium space above and below (outer) instead of Small (2.0.46).

## 2.0.46 – Dec. 15, 2026

- New sections start with Small space above and below (outer) instead of None, in Layout Builder
  and Canvas. Sections saved with None keep it, so heroes and full-bleed images do not move.

## 2.0.45 – Dec. 13, 2026

- Edit forms on phones: the text editor's buttons ran off the side of the editor, with no "Show
  more items" (⋮) menu. The admin CSS let the editor's button row shrink, so CKEditor never saw
  it as full and never moved the extra buttons into the menu. Only wrapping toolbars shrink now;
  the default toolbar groups its extra buttons under ⋮ again.

## 2.0.44 – Dec. 12, 2026

- #989: a section with a background keeps at most 32px outer and 48px inner space on each edge
  (less if its setting is smaller). A colored section right after another drops its top outer
  space, and two light grey sections in a row are one inner space apart, so stacked sections no
  longer leave 200px+ of empty color before a heading.

## 2.0.43 – Dec. 10, 2026

- An empty second column collapses for real: the section template renders the regions first
  and adds `meck-section--empty-column-two` to a two-column section whose second column renders
  nothing; the CSS keys on that class. 2.0.42's selector nested `:has()` inside `:has()`,
  which browsers drop, so those sections still showed an empty right column.

## 2.0.42 – Dec. 10, 2026

UX/UI round 3 (Mike, Dec. 10):

- Light sections keep brand heading colors (RC-2): a section with a white or light grey
  background (`meck-section--bg-light-neutral`, new `SectionSettings::lightNeutral()`) no longer
  turns its headings the section text color (#333333); headings keep their navy and teal
  Typography colors. Dark and colored backgrounds work as before.
- Section spacing (C-4): a section with no background has no inner space and 24 to 48px above
  and below on desktop (16 to 32px on phones), so two plain sections are 48 to 96px apart (32 to
  64px on phones) instead of up to 332px or under 24px. "None" still means none. The first
  heading in a section has no top margin.
- A two-column section whose second column has no blocks is one column (C-7).

## 2.0.41 – Dec. 9, 2026

- Two-column section widths (Mike, Dec. 9): the section's Column widths are three radios, 50-50
  (equal columns, the default for a new section), 67-33 (wide left, narrow right) and 75-25 (wider
  left, narrow right), like core's two-column section. A section saved with 25-75 or 33-67 keeps
  it and its form lists that width too until another is picked. Widths, the gap tokens and
  stacking to one column under the theme's 48em section breakpoint are unchanged.
- Three-column section widths (Mike, Dec. 9): radios 33-33-33 (equal columns, the default),
  25-50-25 (wide middle) and the new 20-60-20 (wider middle). Sections saved with 50-25-25 or
  25-25-50 keep it and see it listed.
- Block Configure form (Mike, Dec. 9): "Space outside the block (outer)" and "Space inside the
  block (inner)" are no longer on the block (component) form; spacing is set on the section's
  Configure form. The block tab is now "Background". A block's saved spacing is kept as it is
  (carried through when the block is saved) and pages render as before.
- Layout editor (Mike, Dec. 9): each section's "Configure Section" and "Remove section" are
  outlined buttons like "Add section", "Add from library" and "Save to library", not small
  underlined links (editor library 2.0.41).

## 2.0.40 – Dec. 9, 2026

- Layout editor (Mike, Dec. 9): beside each "Add section", "Add from library" (sections saved in
  the Section library) and "Import from file" (the other half of the section export; the import
  screen opens with that spot chosen under Insert). Each section's bar has "Save to library", to
  re-use the section on other pages. Shown only to people with the Section library and
  "exchange meck layout sections" permissions.

## 2.0.35 – Dec. 5, 2026

- A public page with no H1 gets its title as the H1 at the top of main (PageTitleFallbackSubscriber).
  The H1 audit found 1,179 news stories and 145 facility pages whose own layouts had no
  page-title block, plus the site search page. The finished page is checked, so a page that
  already has an H1 (from any component) is never given a second one. Admin and Layout Builder
  screens are skipped.

## 2.0.33

- Move section up/down, drag (grabber) and other Layout Builder actions work again on pages with unsaved layout changes. Tempstore Plus's entity converter compared the draft with toArray(), whose Metatag [node:url] token went through Navigation Plus's URL processor back into the same converter, looping until the request timed out (502 after two minutes). A re-entrancy guard (GuardedEntityConverter) stops the loop.

## 2.0.32

- Layout Builder "Choose a block" list: each block link is a full-width row again, with no overlap. Core's off-canvas reset had turned Gin LB's links back into inline text, so their padding overlapped the next link and a click could open the wrong block.

## 2.0.31

- **Card components can go in any content section,** not only a Card container's card row (Mike: "let the components manage the number of cards that fit"). Icon card (Popular Services), CTA cards and other Meck card blocks set their own columns. A Card container's card row still takes only cards.
- **Card container is no longer offered in "Add section".** Sections that already use it keep working and can still be edited.

## 2.0.30

- Fixed: **typing in the "Choose a block" filter did nothing.** Layout Builder+ does not load core's layout-builder.js, which holds the filter. `js/meck-layouts-block-filter.js` does the same: from two characters it shows only matching blocks and hides empty categories; clearing the box restores the list.

## 2.0.29

- Fixed: **contained sections were wider than the menu on wide screens** (and narrower on smaller ones). From 64em their content used a 12% side margin with no limit. Now it lines up with the navigation bar at every width, like a Full width section with inner spacing: the navbar's 2rem gutter, centered within its 90rem on wide screens.

## 2.0.28

- **Section spacing has one source:** the parent site set in Meck regions. Department sites read it from `/meck-regions/settings/spacing` (meck_regions 1.0.10), the same feed as Meck Colors, Typography and Tabs, and always follow it: the per-site `pull_enabled` switch is no longer read. The spacing form stays read-only on department sites; the Import tab warns that an import is replaced at the next read.

## 2.0.27

- Fixed: **a Full width section's inner spacing left the content edge to edge.** Inner spacing only added space above and below. Now, in a Full width section with any inner size, the background still runs edge to edge but the content is inset to the site gutter, lined up with the navigation bar: 1rem on phones; from 64em 2rem, centered within the navbar's 90rem on wide screens. Inner spacing **None** keeps the content edge to edge (heroes, full-bleed images). Blocks' own 1rem phone gutter is dropped inside, so it isn't doubled.
- The Full width section form says so under "Space inside the section (inner)".

## 2.0.26

- Status report: the "Gin Toolbar and core Navigation are both on" check is now information, not a warning, while Gin Layout Builder is installed, because Gin Layout Builder requires Gin Toolbar and Navigation is the toolbar editors see. It still warns if Gin Toolbar is on without Gin Layout Builder.

## 2.0.25

- Editorial workflow switch: when an original type no longer exists (for example Event, once events move to Meck Event), the workflow widgets are copied from Basic page instead of being skipped.

## 2.0.24

- Fixed: **Discard changes saved the layout.** Gin Layout Builder hides the button (#access FALSE); it was turned back on only in #after_build, so the Form API never registered it and a click submitted the default button, Save layout. Access is now set in a form_alter that runs last, before the form is built.

## 2.0.23

- Fixed: saving a layout could fail with "Column 'title' cannot be null". The editor's title preview was a form element named `title`, and Drupal copies top-level form values named like a field onto the page, so it emptied the node title. It is now `meck_node_title_preview`.

## 2.0.22

- Gin dark mode: the Layout Builder settings sidebar, off-canvas tray and dialogs stay dark with Gin's dark colours. Before, they were forced white while their labels stayed light, so text was hard to read. Light mode is unchanged.
- Close layout is a secondary button, like Discard changes, instead of a link.
- Configure section has a Section type select for existing Meck sections: Full width, One to Four columns, Card container. Blocks keep their order; with fewer columns, the extra columns' blocks join the last one. Blocks from columns go into a Card container's header row. A Card container that has cards can't become a column section, and the form says why. Shared settings (label, background, spacing) carry over.

## 2.0.21

- Classify each section by its layout ID before the meck_kind key, including stored Datum IDs, so a section labeled Full width in Layout Builder renders as Full width instead of falling back to a contained One column. One column sections keep the 1rem gutter on phones and the 12% gutter from 64em, even when they hold the search hero.
- Remove the 2.0.20 search hero exception for one-column sections. The homepage hero stays edge to edge because its section is Full width.
- Keep Full width sections as wide as their parent on public pages, with no full-viewport width, so the page does not scroll sideways and the gray hero lines up with the title band when the admin rail is open.

## 2.0.20

- Extend the search hero's gray background edge to edge in one-column sections with the contained width, such as the homepage. The section drops its side margins only when it holds the search hero, and other blocks in that section keep the 1rem gutter on phones and the 12% gutter from 64em. The hero keeps its own content padding, and no full-viewport width is used, so the page does not scroll sideways and the gray lines up with the title band when the admin rail is open.

## 2.0.19

- Extend the search hero's gray background edge to edge in Full width sections while preserving vertical block spacing.

## 2.0.18

- Remove backgrounds, visible borders, and box shadows from formatted summaries in the Layout Builder title preview so the saved title band color shows through.

## 2.0.17

- Wrap the Layout Builder title preview summary inside the title band and use the saved title-band text color throughout the summary, including formatted text.

## 2.0.16

- Remove horizontal padding from all Full width sections on public pages and in the Layout Builder canvas. Blocks keep their own padding.

## 2.0.15

- Move the node's page tasks on the Layout Builder page from a list at the top of the canvas to the same docked bar at the bottom as view mode. It uses the theme's Page tasks markup, library, and More menu, marks Layout as the current page, and keeps Page feedback's badge markup.
- Keep the bar clear of the settings sidebar, the off-canvas tray, and the phone Layout settings drawer, and keep the drawer from covering the bar.
- Filter the title preview summary through its text format, so pasted markup renders instead of showing as escaped tags. The Meck page title component gains a filtered summary slot; the plain-text summary prop is unchanged.

## 2.0.14

- Show the node's primary local tasks and title/intro preview on the Layout Builder canvas above its sections at desktop and phone widths, using a form key the theme already treats as a canvas child.
- Reflow Gin admin actions, forms, tables, and Layout Builder controls on phones. Keep the Save, Preview, Delete, and sidebar triggers inside the phone top bar, and keep the Published toggle's existing label available to assistive technology.
- Restore navigation drawer contrast and use manual hyphenation in Gin and the canvas.
- Give shade labels and swatches room in the editor and let full-width sections fill the canvas.

## 2.0.13

- Restore the full section grip hit area and keep Remove section on the inline chrome with Drupal's confirmation form.
- Show the node's primary local tasks and title/intro preview inside the Layout Builder canvas above its sections.
- Preview the saved title-band palette and full summary with manual hyphenation.

## 2.0.12

- Show labeled, dashed outlines on Meck regions when Gin's Preview Regions is on, including when core region info is absent.
- Put the section grip, Configure Section, and Remove section on one row in the Layout Builder Plus canvas.

## 2.0.11

- Add Remove section to the Meck section bar and the Layout Builder Plus canvas. Both links open Drupal's confirmation form.
- Keep the Meck section bar visible below 1024 pixels.
- Give Layout Builder config trays a white background so labels, descriptions, and dropdowns stay readable.

## 2.0.10

- Open the phone Layout Builder settings drawer from either Meck or Gin across both sidebar and form arrangements.
- Fit the Gin Layout Builder toolbar into two rows on phones and keep both preview labels readable.

## 2.0.9

- Open Layout Builder settings in a keyboard-accessible drawer below 1024 pixels.
- Give canvas controls a white backing and readable blue text on saved section colors.
- Add Meck section grab handles to the classic Layout tab and retain the keyboard Move section controls.

## 2.0.8

- Remove the purple background from shipped default layouts. Sections with a palette color keep their selected background and readable text.
- Give contained sections 12% side margins on desktop and retain the phone gutter.
- Restore missing Layout Builder Plus section indicators after Ajax canvas updates.

## 2.0.7

- Put Close layout in the keyboard tab order next to Save layout when the layout is clean. Changed layouts retain keyboard access to Save layout and Discard changes.

## 2.0.6

- Restore direct block drag and drop within and between regions and sections on the Layout Builder Plus canvas. Each block has a visible grab handle and a Move block link that opens the core off-canvas form.

## 2.0.5

- Show Add section, Add block, and Configure Section on the Layout Builder Plus canvas.
- Update hook `10201` enables `lb_plus.settings:contextual_links` when Plus is installed and the setting is off. This restores the block pencil.
- Filter eligible blocks by Meck section type, including Datum section aliases, and restrict the Card container's Cards region to card components. The www allowlists came from Layout Builder Restrictions. Datum supplied component categories and section IDs. The new filter adds per-section choices alongside existing restrictions.
- Offer Close layout in the editor actions for unchanged layouts. It clears an identical temporary draft and returns to the entity view without saving or prompting for confirmation. Changed layouts retain Save and Discard changes, including with Gin's hide-discard setting enabled.

## 2.0.4

2.0.4 adds compatibility aliases for stored Datum section IDs so existing sections render without migrating content.

## 2.0.3

- Remove the hard runtime dependency on Layout Builder Plus. Its editor
  tools remain available when Plus is installed.
- Add Meck full width as a core Single Directory Component listed in Drupal
  Canvas and shared by Layout Builder.
- Add the one-, two-, three- and four-column sections as core Single Directory
  Components listed in Drupal Canvas and shared by Layout Builder.
- Add Card container as a core Single Directory Component listed in Drupal
  Canvas and shared by Layout Builder.

## 2.0.2

- Add Meck page title as a core Single Directory Component listed in Drupal
  Canvas and shared by the Layout Builder block and Meck node template.
- Support optional summary, title visibility and Meck palette title band props.

## 2.0.1

- Resolve the shared spacing feed from the county site for this environment.


## 2.0.0 – unreleased

Built on Layout Builder Plus 3.6.13, Drupal 11 only.

- Spacing is a setting (Appearance > Meck Layouts, with Export and Import
  tabs and the automatic pull from www); inner spacing has its own scale;
  every size is printed as a CSS custom property.
- Block padding and background for every block in a Meck section, on the
  smaller block scale, with the shared MeckNC Colors 1.1.3 picker (colors
  and tints). "Content" and "Padding and background" tabs in block settings.
- Meck section bar in the Layout Builder Plus editor: Move section up, Move
  section down, Duplicate section, Export section to file. Meck tools in the
  editing toolbar: Move up/down, Export sections, Import from file. The
  Duplicate tool also offers Duplicate section.
- Export page sections and Import sections from file (files only), with a
  preview of what is added, matched, missing or skipped. Imports land in the
  unsaved layout.
- Upgrade from 1.0.0 in place (update 10200); saved sections keep working.

## 1.0.0 – Nov. 16, 2026

First release (Datum replacement, phase 1).

- Six section layouts: Meck: Full width, One column, Two columns, Three
  columns, Four columns, Card container. Token styled, palette colors only
  (shared picker dialog), theme independent, columns stack on phones.
- Six new content types: Meck Event, Facility, Global, News, Page, Service,
  with the same fields as the originals and Meck sections as their Layout
  Builder defaults (overrides allowed). The old types and pages are not
  changed.
- Meck: Page title block (the page H1).
- Editorial workflow switch for the Meck types: `meck_layouts.settings
  editorial_workflow`, default ON (the six Meck types use the Editorial
  workflow like the originals); set it to 0 to take them out. Update 10101
  applies the stored setting.
- Shipped config has stable uuids and matches the site's config/default.
