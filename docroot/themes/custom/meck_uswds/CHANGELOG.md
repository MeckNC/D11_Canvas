# Changelog

## 1.0.194 – Jan. 1, 2027

- On computers, the breadcrumb is at the top of a photo hero instead of partway down. The title, text and buttons stay centered under it.

## 1.0.193 – Dec. 31, 2026

- An empty section shows in the Canvas editor, so content can be dropped into it. It was hidden there, as it is for visitors.

## 1.0.192 – Dec. 30, 2026

- The white header seal is a file of its own instead of being drawn in every page, so a page is about half the size and a browser gets the seal once. A seal in another color, or a logo that a site uploads, works as before.
- The seal's drawing is lighter: 72 KB instead of 114 KB, with no difference to see.

## 1.0.191 – Dec. 30, 2026

- The USWDS stylesheet no longer has the 4,363 helper classes that nothing on the site uses, and it is minified. Browsers download 31 KB of it instead of 76 KB. The full stylesheet is kept in `sass/uswds.full.css`.

## 1.0.190 – Dec. 30, 2026

- The accessibility icon in the header is Solid; Regular icons are no longer shipped.

## 1.0.189 – Dec. 26, 2026

- For signed-in editors, hero banners and other edge-to-edge bands fit beside the admin sidebar. Their left side was hidden under it. Nothing changes for visitors.

## 1.0.188 – Dec. 26, 2026

- Styles for the breadcrumb inside a hero banner. That hero starts right under the header.

## 1.0.187 – Dec. 25, 2026

- Language select: a page opened with "View in English" in the translation notice stays in English for visitors who saved another language. Other pages still open in their language.

## 1.0.186 – Dec. 20, 2026

- Any wide table in a page (pasted HTML, embeds), not only in Text blocks, scrolls inside its own box, so the page never scrolls sideways on a phone.

## 1.0.185 – Dec. 19, 2026

- Department menu: "PID Home" is 10% smaller, has no underline, and sits closer to its house icon (Mike, Dec. 19).

## 1.0.184 – Dec. 19, 2026

- Official banner: "Official website of Mecklenburg County." (was "An official website of Mecklenburg County.") (Mike, Dec. 19). New wording means a new interface string: run `drush meck-canvas:translate-site` for Spanish and Vietnamese.

## 1.0.183 – Dec. 19, 2026

- Department menu: the house icon now shows. 1.0.182 used Font Awesome's own markup, which these sites don't style; the icon now comes from meck_fontawesome.

## 1.0.182 – Dec. 19, 2026

- Department menu: the first link is now the breadcrumb's short name plus "Home" ("PID Home"), with a Font Awesome house icon on its left, on every site (Mike, Dec. 19). A site whose home page has no Breadcrumb title uses the home page's title.

## 1.0.181 – Dec. 19, 2026

- Select a language: the chosen language shows a spinner and "Loading
  Español (Spanish)…" while its page loads (a dotted ring, not spinning,
  for people who prefer reduced motion).

## 1.0.180 – Dec. 19, 2026

- Every H2 in the page content has the accent bar, wherever it lives
  (Mike, Dec. 19, 2026). Components with their own bar keep it.

## 1.0.178 – Dec. 18, 2026

- Phone menu: the one large blue button is replaced by two buttons with icon
  and text: the language select (current language's own name) and
  Accessibility (native panel). The round language and accessibility icons
  in the navy bar are hidden on phones, since they are now in the menu.
  Closing either panel returns focus to the menu button.
- The accessibility button's open ring is white like the language button's
  (it was teal).

## 1.0.177 – Dec. 18, 2026

- When meck_accessibility's native panel is on (meck_a11y_native), the header
  accessibility button (desktop and phone menu) opens it instead of Recite Me.
  The Recite Me button is kept for the "legacy" provider.

## 1.0.176 – Dec. 18, 2026

- The site's own name (the department menu's first link, "Public Information
  Department", and the first breadcrumb) is shown in the visitor's language
  through _meck_uswds_site_text(), like the department tab above it.





## 1.0.175 – Dec. 18, 2026

- Menu link titles (all menus, also those inherited from the County site)
  and the department name are shown in the visitor's language: through
  t() with the context "meck site text" in any language but the site's own
  (_meck_uswds_site_text()). meck_canvas 0.15.0 translates them.

## 1.0.174 – Dec. 18, 2026

- Fix (from 1.0.168): Employment and Accessibility Support are back at the
  bottom of the phone menu and hidden from the phone banner, as on Stage.
  The language tab now wraps the banner links only in the desktop banner
  row (meck_banner_row); meck_banner_links is unchanged for the menu.

## 1.0.173 – Dec. 18, 2026

- Language select buttons (banner tab and phone button) use the Font
  Awesome "language" icon instead of "globe".

## 1.0.172 – Dec. 18, 2026

- "Select a language": the check moves to the tapped language right away,
  while the page in that language loads.

## 1.0.171 – Dec. 18, 2026

- Phone globe button: no background (like the other header buttons), and
  its ring is centered on the icon when hovered, open or focused.

## 1.0.170 – Dec. 18, 2026

- "Select a language" offers only the languages that are active on the
  County languages page (meck_canvas 0.14.0), with its Quick access order,
  names and flags.

## 1.0.169 – Dec. 18, 2026

- "Select a language" redone from the Dec. 18 design: a centered window on
  desktop and a sheet under the navy bar on phones, over a dimmed page (a
  modal dialog: focus stays inside, Escape or a click outside closes it).
- Search by language name (own name, English name or code), with a
  "Search results (n)" list; Enter opens a single match.
- "Quick access" tiles for English, Español, Telugu and Tiếng Việt; every
  other language A to Z by English name, in three columns on desktop and one
  on phones, each with its English name.
- "Remember my choice on this device" (ticked by default): the choice is
  kept in this browser (localStorage, no cookie, nothing sent to the
  server), and later pages published in that language open in it.
- Flags for Brazil (Portuguese) and Afghanistan (Dari); Hmong shows a globe.

## 1.0.168 – Dec. 18, 2026

- Language select, from the Dec. 18 mockups: on desktop a tab at the right
  of the official website banner (globe, the current language's own name,
  chevron); on phones a round globe button beside the menu button. Both open
  a "Select a language" card: each language with a flag and its own name,
  the current one highlighted with a check, a close button; Escape or a
  click outside closes it. Replaces the 1.0.167 list.
- Only the languages the page is published in are listed; pages with no
  translations (listings, search) show no language select.
- Flags for all 22 languages; Hmong and Dari, which have no single country
  flag, get a neutral language badge. The list scrolls inside the card when
  it is taller than the screen.

## 1.0.167 – Dec. 18, 2026

- Language menu in the official website banner, once the site has more than
  one language: the page in each language, each named in its own language
  (Español, Tiếng Việt…) with its lang and dir. It opens without
  JavaScript and stays in the banner row on phones.

## 1.0.166 – Dec. 16, 2026

- Department menu: each level opens in its own column on desktop, up to four, and one list is never
  split over two columns. Items with pages under them have an arrow and open on click.
- Phones: the third and fourth levels open under their parent, like the second.
- The Resident, Businesses and Government menus are unchanged.

## 1.0.165 – Dec. 16, 2026

- The 18px text and the third level of the department menu use the Meck design tokens. Looks the same.

## 1.0.164 – Dec. 15, 2026

- Department menu: pages on the third level and below show, indented under their parent link.
  Before, the menu stopped at the second level, so those pages were missing.
- Department menu: a link with pages under it opens a list, and its own page is now the first link
  in that list. Before, that page could not be reached from the menu.

## 1.0.163 – Dec. 15, 2026

- Mega menus (department menu and county mega panels, desktop): the second column stays closed
  until a first-column item is clicked (or Enter/Space). No branch opens on its own when the menu
  opens, hovering no longer opens or swaps branches, and clicking the open item again closes it.
  Matches the main menu and USWDS, and keeps each button's `aria-expanded` true only when the
  visitor opened it. Phones are unchanged (tap, one section at a time).

## 1.0.162 – Dec. 15, 2026

- Text that is not a heading is 18px (it was about 16px): page text, tables, forms, buttons, menus,
  the footer and component text. Headings and deliberately smaller text (dates, captions, notes)
  keep their size. The component modules' own 16px text moved with it.

## 1.0.161 – Dec. 15, 2026

- Department mega menu: a submenu with up to 4 links keeps them together in one column (Current
  Projects and Park and Recreation Commission were split across two). Longer submenus still use
  two columns, and the Resident, Businesses and Government menus are unchanged.
- Department mega menu: the line to the right of an open submenu is as tall as the line beside
  the first column.

## 1.0.160 – Dec. 13, 2026

- Breadcrumb links on phones: the bigger click area from 1.0.159 was cut off by the list
  (USWDS hides its overflow), so the list now leaves room for it without moving anything. Click
  area 37-43px tall (was 27-35 in practice). Taps show at once (thicker underline while pressed).

## 1.0.159 – Dec. 13, 2026

- Breadcrumb links are easier to click: each link's clickable area reaches 0.5rem above and
  below its words and a little to each side (at least 24px tall), without moving the text.

## 1.0.158 – Dec. 12, 2026

- The centered "Was this page helpful?" question takes the Typography H2 size like the other
  component titles. Its `meckco-heading-text-align--center` class matched the "has a heading
  style" test, so it stayed at 24px. Only the Heading style classes (meckco-heading-1 to 6) now
  turn the Typography mapping off.

## 1.0.157 – Dec. 12, 2026

UI/UX/QA scan fixes (Dec. 12, 2026 MEO Stage scan).

- #986 / #1019 (Mike's decision, Dec. 12): a heading look an editor chose (meckco-heading-N) keeps
  setting its size, so an H2 with the Heading 4 look stays 20px; pages with collisions are fixed
  in content. The page feedback question is an H2 at the Typography H2 size.
- One source for heading sizes (Mike, Dec. 12): the park header H1, the page feedback question,
  Image Text titles and the hero titles (gradient hero, hero search, services hero, Meck Hero)
  take the font, size, weight and line height of their heading level from MeckNC Typography in
  meck-headings.css. The components no longer set heading sizes; colors stay with them. Hero
  H1s are now the Typography H1 (48px desktop) instead of their own 44 to 64px.
- #990 / #1020 (Mike's decision): the page summary under the title stops at about 75 characters a
  line. Meck Text, Quick Links, page alerts and tables use their own "Width in the column"
  setting (new blocks start at 75%; saved blocks keep their width).
- #993: list items in page content have a 1.5 line height (the base theme's fixed 24px was 1.34
  in Meck Text), inline line heights pasted from Word (107%) are 1.5 in text bodies, and the
  title band summary is 1.4 on desktop (was 1.17).

## 1.0.156 – Dec. 12, 2026

- The highlight's left bar shows on headings only, as on live. Migrated text also has
  `meckco-highlight` on plain wrappers around addresses and contact details; those got a stray
  short bar beside the text and an indent (251 pages on 24 Stage sites). No content changes.

## 1.0.155 – Dec. 12, 2026

- Breadcrumb home crumb (Mike, Dec. 12): the home page's Breadcrumb title (its Edit form), else the
  home page's title. Every crumb now comes from the page's own Edit form; the Meck regions
  abbreviation setting is gone (meck_regions 1.0.19).

## 1.0.154 – Dec. 11, 2026

- Breadcrumbs are page titles again (Mike, Dec. 11): each page's crumb, current or parent, is its
  title, or its Breadcrumb title when one is filled in on the Edit form. "Use the abbreviation in
  the breadcrumb" now changes only the first (site home) crumb; it no longer shortens the
  department name inside page titles ("About AFM"), which editors could not see or change.

## 1.0.153 – Dec. 11, 2026

- Meck Facility pages print the page title band like Meck Pages: the breadcrumb in the band, the
  H1 and the summary, in the Page title color (meck_page_title_color 1.7.5).

## 1.0.152 – Dec. 11, 2026

- The breadcrumb uses a page's Breadcrumb title (meck_regions 1.0.17) when it has one, for the
  current page and where the page is a parent crumb. Empty: the page title as before.

## 1.0.151 – Dec. 11, 2026

- Breadcrumb abbreviation (Mike, Dec. 11): on a site with "Use the abbreviation in the
  breadcrumb" on (meck_regions 1.0.16), the first crumb is the abbreviation ("AFM") and the site's
  full name in other crumbs and the current page is shortened to it ("About AFM"). Other sites
  still spell the name out (1.0.139).

## 1.0.150 – Dec. 10, 2026

- Meck Style Guide pages (meck_style_guide 1.0.0) own their h1 and title band, like Meck Pages.

## 1.0.149 – Dec. 10, 2026

- Meck Accordion: one chevron again. The legacy question-and-answer script for migrated text
  (`<h3><button>…</button></h3><div>…</div>`) also took the Meck Accordion block's headings
  (each holds one button) and added its own chevron. It now skips the Meck Accordion and any
  button that already controls a panel (aria-controls).

## 1.0.148 – Dec. 10, 2026

- Headings in a Meck Text block on a white or light grey section keep their Typography colors:
  the block's heading color is no longer forced to the section text color there (with
  meck_text 1.2.2).

## 1.0.147 – Dec. 10, 2026

UX/UI round 3 (Mike, Dec. 10):

- Line length: the 75-character cap on Text-block prose from 1.0.145 is gone; Meck Text 1.2.1's
  "Reading width (75ch, default)" does it per block, and a block set to 100% fills its column.
  Text outside Text blocks that ran past 1,300px a line (news listing and news story text,
  facility and service card summaries, map and video text) stops at 75 characters (C-1, A-9).
- Headings in County News story bodies and Embed code blocks get the Typography heading styles
  (RC-3; they were browser defaults).
- One card title style (RC-5 to RC-8): Image and text card, news, event, listing, property map,
  commissioner and other card titles use the Typography "Card title" style (Roboto 700, 20px
  desktop, 18px phones, County dark blue #213F7D) whatever their tag or heading look; the
  call-to-action heading uses Roboto 700. No title uses Lato, Merriweather or a one-off navy.
- Headings on white or light grey sections keep their navy and teal colors (RC-2, with
  meck_layouts 2.0.42).
- Legacy question-and-answer blocks in migrated text (RC-1): the title is the H4 size of the
  heading scale (20px) whatever its stored tag, with no H2 accent bar; a question whose answer is
  empty stays a plain heading instead of a toggle that opens nothing.
- Word Online paste (SCXW classes with an inline 12px size) is never smaller than 16px (A-8).

## 1.0.146 – Dec. 10, 2026

- Department home hero breadcrumb lines up with the hero text (for example the Public Health
  home page). The page-column inset meant for breadcrumbs under a hero was also applied to the
  breadcrumb inside the hero, so it started to the right of the heading and intro (global
  library 1.0.146).

## 1.0.145 – Dec. 10, 2026

Visual round 2:

- Readable line length again in one-column and full-width sections: running text (paragraphs,
  lists, quotes) in a Text block stops at 75 characters, where the column is the whole page
  (about 170 characters a line since 1.0.142). The Text block still fills its column, so
  headings, tables, embeds and images use the full width; text in two-, three- and four-column
  sections, and text an editor centered or right-aligned, is not capped.
- No browser-default blue (#0000EE) or purple links in the page body: plain links that no
  other rule styles take the theme link color, visited, hover and focus styles. The rule has
  zero specificity, so every component's own link color still wins.
- Images never use a bare UUID as alt text. Acquia DAM falls back to the media name, which
  for migrated DAM media is the Widen asset UUID (about 480 pages, mostly County News); such
  an image is now decorative (alt="") until the asset gets a description in the DAM.
- County News stories show the standard breadcrumb in the title band, above the H1, as every
  other page does (meck_news_page 1.5.0), instead of a "News" breadcrumb under the band.

## 1.0.144 – Dec. 10, 2026

- Breadcrumb (Natascha, Dec. 10): the house icon is back before the first crumb (the site's name, or
  "Home" on the County site), on every breadcrumb: the title band, the row on pages without one, and
  the department hero. It is smaller than before (0.85em, was 1.15em), part of the link in the link's
  color, and centered on the link text, which still lines up with the other crumbs. It shows on
  phones too (global library 1.0.144).

## 1.0.143 – Dec. 9, 2026

- Sticky header on phones and tablets (Mike, Dec. 9): the navy bar (logo, menu and search) stays
  at the top while scrolling on every screen at least 500px tall, as it already did on desktops;
  the official banner above it still scrolls away. A phone turned sideways (under 500px tall)
  keeps the old behavior. Jump links stop below the bar (header library 1.0.143).

## 1.0.142 – Dec. 9, 2026

- Text blocks fill their column (Mike, Dec. 9): paragraphs, lists and quotes in a Text block are
  no longer stopped at about 85 characters (46rem, 1.0.135); they run the full width of the
  section column they are in, so a one-column section's text lines up with everything else. Use
  a two-column section (for example 67-33) for a shorter line. News card summaries, the Subscribe
  form and maps keep their own widths (global library 1.0.142).

## 1.0.141 – Dec. 9, 2026

- Content iframes with no width and height fill their column at 16:9. An iframe that
  sets its own size, or is hidden, is left alone. In a full-bleed section, an Embed code
  block that holds a player uses the page column, so the player lines up with the header
  and the body; hand-built banners in an Embed code block stay full width (global library
  1.0.141).
- News bodies, event prose, responsive-table cells and "View all" links use the theme
  link color (bright blue, 6.3:1 on white), with an underline and a visible focus ring.
- The Subscribe form (Mautic) is left aligned, with site form fields, a Meck button,
  styled checkboxes, and the extra "Required" line hidden.

## 1.0.140 – Dec. 9, 2026

- Tables in news and advisory story bodies (#883–#886) get the same treatment as tables in Text
  blocks: a table with no caption is named by the heading before it or its column headers, a table
  with one header row stacks into cards on phones, and any other table scrolls inside its own box,
  so the page no longer scrolls sideways at 375px.

## 1.0.139 – Dec. 9, 2026

- Department menu (Natascha, Dec. 9): the link back to the site's homepage, first in the menu, is the
  site's full name ("Historic Landmarks", not "HL Home") as a larger, bolder, underlined link with
  no house icon. Screen readers hear "Historic Landmarks home". The links under it start at the
  same left edge, no longer inset. The department name in the bar still opens and closes the menu
  (header library 1.0.53).
- Breadcrumb (Natascha, Dec. 9): the first crumb is the site's full name on every site (the
  Department's name, or the site name on a site with no Department), not the abbreviation, and the
  house icon before it is gone. The County site still says "Home" (global library 1.0.68).

## 1.0.138 – Dec. 9, 2026

- Search page (Mike, Dec. 9): with no results the page had an empty heading (WCAG 1.3.1;
  "Heading tag without any text"). The SearchStax UI's results summary was an `<h4>` whose text
  shows only when there are results; it is now a `<div>` in the three UI copies' built files
  (noted in their READMEs for the search-ui source), styled at the same size.

## 1.0.137 – Dec. 9, 2026

- Official website banner on phones and tablets: the two lines ("An official website of
  Mecklenburg County." and "Here's how you know") sit together, one line under the other. The
  button was 44px tall around one line of text, which left a gap between the lines; it is now
  as tall as its text, and the area that takes a tap is still 44px.
- The banner text no longer touches the top of the screen: the row's 0.5rem of space above and
  below was being reset to 0 by `.meck-wrap` and now applies (banner library 1.0.13).

## 1.0.136 – Dec. 9, 2026

- News listing: the summary on a news card fills the card again. 1.0.135 stopped it at the
  reading width, which left the right half of a full-width card empty (global library 1.0.66).

## 1.0.135 – Dec. 9, 2026

- Readable line length: running text in a text block (paragraphs, lists, quotes) and news
  listing summaries stop at about 85 characters a line (`--meck-measure`, 46rem) and stay at
  the column's left edge. In the full page column a paragraph ran to about 190 characters.
  Headings, tables, images, cards and narrower columns are unchanged; centered or
  right-aligned text keeps the full width (global library 1.0.65).

## 1.0.134 – Dec. 9, 2026

- One page column: everything lines up with the navigation bar, left and right, as on the
  county home page. The hero text and photo, the breadcrumb under a hero, pages without Meck
  sections (the news listing), the news and listing bands, the search page, the feedback block,
  the menu panels and the footer sat in a narrower centered column (1200px, the footer 1180px)
  and now use the navigation's column (`--meck-page-inset`: its gutter, within 90rem on wide
  screens).
- Phones and tablets: blocks in a Contained section, and on pages without Meck sections, sat
  2rem from the screen edge while the logo, title band and footer sat 1rem from it. They now
  share the 1rem gutter.
- Libraries: global 1.0.64, header 1.0.52, banner 1.0.12, footer 1.0.12.

## 1.0.133 – Dec. 9, 2026

- Hero (Meck Hero block): a hero that opens the page now touches the navigation bar. When the
  first block of the first section is a hero, that section's top spacing is dropped, so the
  white strip between the navigation and the hero is gone (global library 1.0.63). Pages
  without a hero at the top are unchanged.

## 1.0.132 – Dec. 9, 2026

- Header search (magnifying glass) and the phone menu search: one focus ring, tight to the box, as on the search page. The focused field no longer gets USWDS's blue outline inside a second blue ring set off the box (header library 1.0.51).

## 1.0.131 – Dec. 9, 2026

- Hero (Meck Hero block, meck_hero 1.4.0): with the photo beside the text, the hero can carry
  its own text color (`--meck-hero-text`, a Meck palette value) for the heading and text, next
  to its own band color (`--meck-hero-band`, now any palette color). Without one the text
  stays white.

## 1.0.130 – Dec. 9, 2026

- Hero (Meck Hero block): the color no longer changes between screen sizes. Phones and tablets
  drew the text band in the theme's bright blue whatever gradient color the hero had (Stage test
  page: navy on desktop, bright blue on phones). The band now uses the hero's own solid color
  (`--meck-hero-band`), for both photo placements. Heroes without a color of their own (the
  event and park headers) are unchanged.

## 1.0.129 – Dec. 8, 2026

- Search page pager: a repeated press could overshoot when SearchStax answered slowly (Stage
  test: page 5 to page 3 landed on page 1). Before pressing again the pager checks whether the
  page already moved; each wait is 4 s and the pause after a move 400 ms. Tested on Stage:
  1 → 3 → 5 → 4 → 2, First and Last.

## 1.0.128 – Dec. 8, 2026

- Header search panel (Mike, Dec. 8): the box looks like the search page's, as the mega menu's
  does since 1.0.122: white, 2px light gray border, 0.5rem corners, no leading icon, Lato text,
  and the square dark purple button with a white magnifier (teal on hover) in place of the
  orange "Search" button. meck_search_form prints the icon button for every variant.

## 1.0.127 – Dec. 8, 2026

- Search page pager: jumping more than one page stopped after one step (tested on Stage: page 3
  and Last stayed on page 2). The UI ignores a press while it finishes the last page; each step
  now presses again if nothing changed (up to 3 times) and waits 250 ms after a move.

## 1.0.126 – Dec. 8, 2026

- Search page pager: page buttons now work. The SearchStax UI only searches from its own Previous
  and Next (an address with searchstax[page], or a popstate event, is not searched), so a page
  button presses the UI's hidden Previous or Next until it shows that page, one search per step.
  The page numbers are buttons (the address cannot open a page), with aria-busy while moving.

## 1.0.125 – Dec. 8, 2026

- SearchStax search page without keys in the browser (Mike, Dec. 8): the three UI copies
  (mecknc-search, -dev, -stage) ask this site (/meck-search/emselect and /meck-search/emsuggest,
  meck_search_suggest 1.4.0), which asks SearchStax with the keys in Meck keys. Their built
  settings blocks were edited (searchURL, suggesterURL, searchAuth "", trackApiKey from
  drupalSettings.meckSearchstax, relatedSearchesAPIKey ""); each folder's README says what to
  carry into the search-ui source. The UI libraries depend on core/drupalSettings.

## 1.0.124 – Dec. 8, 2026

- Predictive search in the phone menu (Mike, Dec. 8): the suggestion list sits under the search
  box (top: 100%), as in the header search panel; it sat over the box itself.

## 1.0.123 – Dec. 8, 2026

- Hero: a "beside" photo placement (Meck Hero 1.3.0, the block's Photo
  placement choice). On desktop the photo sits in a 4:3 frame with rounded
  corners to the right of the text, on a band in the gradient's solid color
  (`--meck-hero-band`, else the theme navy), instead of behind the text.
  Phones and tablets are unchanged: the photo above the text.

## 1.0.122 – Dec. 8, 2026

- Mega menu search box (Mike, Dec. 8): looks like the search page's (the SearchStax UI): white
  box, 2px light gray border, 0.5rem corners, no leading icon, Lato text, and a square dark
  purple (#211746) search button with a white magnifier that turns teal (#00768a) on hover.

## 1.0.121 – Dec. 8, 2026

- Search page pager (Mike, Dec. 8): the SearchStax UI's own "< Previous 1 - 10 of 13 Next >" still
  showed above the new pager; its stylesheet loads later with the same specificity. The hiding
  rule now uses the container's id (and :has() as a second hook), and the script re-adds its
  class whenever the UI redraws.
- Predictive search back on (Mike, Dec. 8): with the SearchStax UI on, the header and hero search
  boxes use Search suggest again (the browser asks this site; the site asks SearchStax with the
  keys in Meck keys). The UI copies' own suggestion scripts are no longer attached to every page:
  they carry their tokens in the browser, and the Stage copy's token is refused by the Stage
  suggester (401), which is why suggestions had stopped.

## 1.0.120 – Dec. 8, 2026

- SearchStax search page pager (Mike, Dec. 8): looks and works like the Service Finder's: First,
  Back, page numbers, Next, Last, and on a phone one line with arrows. js/meck-searchstax-pager.js
  sits beside the SearchStax UI (it does not change mecknc-search*): it reads the UI's pager
  ("11 - 20 of 340"), hides it and prints .meck-pager; a page link goes to the UI's own address
  for that page (searchstax[page]=N) and tells the UI with popstate, which it already listens to.
  If the script fails, the UI's own pager stays.

## 1.0.119 – Dec. 8, 2026

- Search results pager (Mike, Dec. 8): mirrors the Service Finder pager (First, Back, page
  numbers, Next, Last as bordered buttons; meck_listing_filter's Pager), and on a phone fits on
  one line: arrows for Back and Next, no First and Last, one page each side of the current one.

## 1.0.118 – Dec. 8, 2026

- SearchStax search UI, Stage copy 1.3.1: suggestions use the Stage app's own auto-suggest
  address.

## 1.0.117 – Dec. 8, 2026

- SearchStax search UI: a third copy, mecknc-search-stage/ (1.3.0), that searches the Stage
  app, the one the Stage sites index into. Switched on per site with
  `drush cset meck_uswds.settings meck_searchstax_ui stage` and `drush cr`.

## 1.0.116 – Dec. 8, 2026

- Search results page (Mike, Dec. 8): the title band, as on other pages, for brand consistency:
  the breadcrumb, the H1 and a description, on the band color chosen in Mecklenburg search >
  Site settings (the site's default page title color when none is chosen). The breadcrumb is
  printed in the band instead of above it.

## 1.0.115 – Dec. 8, 2026

- Mega menus, desktop (Mike, Dec. 8): links that wrap to two lines ("Business and Individual
  Personal Property") no longer have 38px between their lines; line height 1.3 with more
  padding around each link.

## 1.0.114 – Dec. 8, 2026

- Mega menus, desktop (Mike, Dec. 8): on hover and keyboard focus a bright blue fill wipes in
  from the left behind the link (0.22s), with a County light orange bar on its left edge. On
  the department menu and the County column menus. No motion with reduced motion turned on;
  the current page keeps its underline.

## 1.0.113 – Dec. 8, 2026

- Department menu home link (Mike, Dec. 8): named like the breadcrumb's first crumb, with the
  department abbreviation ("AFM Home"); sites without one use the site name.

## 1.0.112 – Dec. 8, 2026

- Department menu home link (Mike, Dec. 8): no rule under it, slightly larger text, and the
  links under it indented to line up with its text (desktop and phone menu).

## 1.0.111 – Dec. 8, 2026

- Department menu (Mike, Dec. 8): the first link goes back to the site's homepage, with a house
  icon and a rule under it ("Board of County Commissioners home"), on desktop and in the phone
  menu. It's added on every department site from the site's front page; marked as the current
  page on the homepage.

## 1.0.110 – Dec. 8, 2026

- /search (Mike, Dec. 8): the search panel and the no-results card run the full content width;
  on wide screens the box and the Search button share a row. "Search in" is a two-part switch
  (radio buttons, the chosen one filled): All County sites or This site. The Content type and
  Department filters show in a column beside the results (a Filter results button opens them on
  phones and tablets).

## 1.0.109 – Dec. 8, 2026

- A switch for the SearchStax search UI (the mecknc-search folders), off on every site unless
  set: theme setting `meck_searchstax_ui` = `dev` (the Dev app copy), `prod` (the production app
  copy) or empty (off). With it on, /search shows that UI in place of the Drupal results,
  filters and "Search in" choices, the search boxes get its suggestions, and Search suggest's
  combobox script is left out. Set it with
  `drush cset meck_uswds.settings meck_searchstax_ui dev -y && drush cr`.
- MeckNC search 1.2.0 in both folders: the "Search within" dropdown (current site or all of
  MeckNC.gov) shows the site's name, and the Dev copy knows the Stage and Dev site addresses.

## 1.0.108 – Dec. 8, 2026

- Phone menu: one department section (third-level links) open at a time. Opening one closes the
  others, and each button's aria-expanded follows. The tapped section stays where it was on the
  screen when the ones above it close.

## 1.0.107 – Dec. 8, 2026

- /search as Mike's mockup: one light panel with the Search box (a clear × button inside it),
  "Search in" as plain radio buttons with the site's name under "This department", and a
  full-width solid Search button with a magnifier. The "No results in this department" card
  is styled.

## 1.0.106 – Dec. 8, 2026

- /search "Search in": the two Meck buttons on a full-width row above the search box; they wrap
  on phones.

## 1.0.105 – Dec. 7, 2026

- /search: the "Search in" select (all county sites or this site only) sits on its own row above the
  search box.

## 1.0.104 – Dec. 7, 2026

- Breadcrumb: less space around the › separator (0.2em each side, was 0.6em).

## 1.0.103 – Dec. 7, 2026

- Breadcrumb on phones: the parent crumb no longer drops below the others (USWDS padding), and in
  the title band a visited link keeps the band's text color.

## 1.0.82 – Dec. 3, 2026

- Photo gallery headings follow Typography H2, and every highlighted H2 (old left bar) gets the Typography accent bar under it in its highlight color.

## 1.0.81 – Dec. 3, 2026

- Historic property pages print the page title band (title and summary, colored by Page title color), like pages.

## 1.0.80 – Dec. 3, 2026

- Headings follow MeckNC Typography everywhere (assets/css/meck-headings.css): headings in text (WYSIWYG fields, Meck Text) and component section headings (Meck Heading, Icon cards, Quick links, Tabs, Ravnur live stream, Park Explorer, Image and text cards, YouTube gallery) take font, size, weight, line height and color from the Typography style of their level. A meckco-heading-N class picks the level.
- H2s carry the County accent bar. Components with their own bar keep their picked color; text H2s, Park Explorer, Image and text cards and highlighted H2s use --meck-heading-bar (Light Orange Darker, or the highlight color).
- Colored sections, colored Meck Text blocks and dark Ravnur cards keep their readable heading color (--meck-heading-color).

## 1.0.78 – Dec. 2, 2026

- Department sites' header bar is the County height (4.9375rem) on desktop,
  not 96px, so the main menu is no longer about 20% taller than County's.
- The county seal links to the parent (County) site on department sites
  (Meck Regions' parent address); on County it links to its own front page.

## 1.0.77

- Footer "Sign up" (Stay connected) is a Meck button: Meck Buttons' solid
  orange, the tone closest to its old color (#bf472d). It now has the
  buttons' own hover, pressed and focus states instead of an underline.
  Full width on phones, its own width on desktop (footer library 1.0.11).

## 1.0.76

- Media pickers fill their window. USWDS caps `.usa-form` at 20rem, which
  squeezed the media library's filters and asset grid into one narrow
  column. Applies to every picker: Acquia DAM and core media, images and
  documents (global library 1.0.47).

## 1.0.75

- Header search: the search suggestions show in full on desktop. The
  search panel had the mega menus' "scroll if taller than the screen"
  rule, which cut the list off at the panel's edge so it looked hidden
  behind the hero. The panel is one row, so it no longer scrolls (header
  library 1.0.40).

## 1.0.74

- Status messages (errors, warnings, confirmations) run the full width of
  the page: the colored band goes edge to edge, while the icon, side bar and
  text line up with the header and full-width sections (new templates/misc/status-messages.html.twig
  and assets/css/meck-messages.css). Text stays left-aligned.

## 1.0.73

- Layout Builder dialog Cancel really has the Remove button's shape: the rule now carries #drupal-off-canvas-wrapper, because the off-canvas reset (an ID selector) outranked it in the side dialog.

## 1.0.72

- The page title shows on pages with a Gradient Hero too. Only the page's
  Hide page title option hides it (meck_gradient_hero 1.2.0 makes the hero
  heading an H2, so the page keeps one h1).

## 1.0.71

- Layout Builder dialogs (Remove section, Remove block and other confirmations): Cancel has the same shape as the Remove button beside it (6px corners, 48px tall, 16px bold). Its colors are unchanged.

## 1.0.70

- Meck Service pages print their own page title (with the title band), like Meck Page.
- Title buttons: up to two Meck Buttons (primary Solid, secondary White, one color) on the right of the page title, from field_title_buttons and field_title_button_tone. On narrow screens they sit under the title.

## 1.0.69

- Meck Global pages print their own page title, like Meck Page.

## 1.0.68

- The footer contact panel shows the offices from Meck office location even when there is only one. Before, fewer than two offices hid every address.

## 1.0.67

- Layout Builder forms (configure block, add block, section settings) no longer get USWDS `usa-form`, which capped them at 20rem. Block settings now use the full width of their dialog or tray instead of a 320px strip, so tables such as the Quick links tiles no longer overflow.
- New library `layout-builder-dialog-forms`: in those forms (class `meck-lb-form-full`) text fields, selects, textareas, labels, combo boxes and file inputs fill the dialog or tray, instead of stopping at the USWDS 30rem field cap. The main layout form and public-site forms are unchanged.

## 1.0.62

- Removed the 1.0.59 page-title side padding. Full width sections with inner spacing now inset their content to the navbar gutter (meck_layouts 2.0.27), which lines the page title up the same way.

## 1.0.61

- Every search button (header search panel, phone menu, search page) is County 2027 Light Orange (#DF663D, Figma Primary) with a black label and icon (6.1:1, WCAG AA; white would be 3.4:1). Same color as the Hero search button (meck_hero_search 1.5.1).

## 1.0.60

- The header search panel matches the Hero search bar: a 10px-radius box with a 2px dark edge, the search icon at the left, a solid red Search button joined to the right (Meck Buttons solid red, was white and blue), larger text, and "Popular searches" inline before the teal pills at the Hero's size. The phone menu search is unchanged.

## 1.0.59

- A Page title block in a Full width section (the Meck Event layout) lines up with the navigation bar on desktop, like the title band, instead of sitting at the page edge.

## 1.0.58

- **Meck Hero block uses this theme's hero design.** The module's template is built for the old meck theme, and both use the class `meck-hero`, so the two sets of styles collided and the photo had no height limit (it ran about 800px tall on a wide screen). New `templates/block/meck-hero.html.twig` renders the block through `meck_uswds:meck_hero`: photo behind the blue gradient on desktop (28.5rem), stacked on phones, the block's Photo focus as the photo's object-position, intro paragraphs, and the buttons as Meck Buttons (white on blue).
- `meck_uswds:meck_hero` has a new optional `heading_level` prop (h1 to h6, default h1), so a hero below the page title can use h2. The event and parks headers are unchanged. Buttons use Meck Buttons for the `block` modifier as well as `node`.

## 1.0.57

- Fixed: **the Meck Hero block broke in this theme.** The theme's own hero template was named `meck-hero.html.twig`, the same name as the Meck Hero module's template, so Drupal used the theme's template for the Meck Hero block. It expects different variables: a hero with a photo crashed the page ("src is an invalid render array key") and one without a photo lost its intro text and buttons. The theme template is now `templates/content/meck-uswds-hero.html.twig`; the event and parks headers include it by its new name, and the Meck Hero block uses its own template again.

## 1.0.56

- News and events cards and the local event card rows treat Meck Event the same as Event (date, location, category, no image), so listings keep working when events move to Meck Event and when the old Event type is gone.

## 1.0.55

- Responsive image breakpoints moved here from the old meck theme (`meck_uswds.breakpoints.yml`, same media queries). The Hero, Hero with textbox, CTA with image, Image with textbox and Department listing responsive image styles now use them, so the old theme can be uninstalled later. The README has notes on retiring it.
- The Lato font entry is removed from the site configuration (`config/default/meck_typography.font.lato.yml`): Lato is replaced by Roboto, and no text style used it. Meck Typography's own default copy stays, for its tests and new installs.

## 1.0.54

- Phones: the icon on the "Languages and accessibility" menu button is larger (30px) and centered on the text.
- Phones: the "Languages and accessibility" button is the theme's bright blue and pill-shaped, like the search bar.
- Phones: the "Languages and accessibility" button only appears when Recite Me is on; it no longer falls back to a link.
- Header (all sizes): the accessibility icon only appears when Recite Me is on; it no longer falls back to an Accessibility Support link.
- Phones: the menu search's "Search" text button is now a round magnifier button inside the bar; the extra magnifier at the start of the bar is gone. New `menu` variant of the Search form component.

## 1.0.53

- Phones: the header search button is gone. The site search (with suggestions) sits at the top of the menu in place of the "Filter menu" box, without the popular-search capsules.
- Phones: "Languages and accessibility" is a full-width button (icon, then text) above that search; the header icon is hidden on phones.
- The header accessibility icon's screen reader text is now "Languages and accessibility".

## 1.0.52

- Search results: the result styles (divider, title link color and size) now apply; the rows have no views-row class.

## 1.0.51

- www header: "Mecklenburg County Government" is the same size as the department name on department sites (18px, semi-bold) instead of 28px bold. Phones may wrap it.

## 1.0.50

- Site search results show titles and summaries as plain text: summaries from the older county sites no longer show HTML such as `<p>` and `&nbsp;`, and are cut at about 300 characters.
- Search results sit in the page width with padding, a divider between results, and linked titles.

## 1.0.49

- Phones: the site name in the header is smaller (18–24px, scaling with the screen) and wraps to a second line instead of running off the edge.

## 1.0.48

- County main menu: a top item whose children are all headings (no page) with links under them opens a column mega menu, as on www.mecknc.gov: each heading over its list of links, side by side, with the promo on the right when set. Other mega menus keep the flyout layout. Phones list the headings and links as before.

## 1.0.47

- Desktop header: the main menu sits next to search and accessibility instead of floating midway between the site name and the tools.

## 1.0.46

- The header search panel shows the site-wide capsules from Appearance > Meck Search (meck_hero_search 1.5.0) on every site, when "Show these capsules in the header search" is on. Links to other sites open in a new tab and say so to screen readers. Without meck_hero_search 1.5.0, the www-only SearchStax capsules show as before.

## 1.0.45

- Footer social links: hover and keyboard focus now show a solid white circle with the icon in the footer navy (`#1e2f5b`, about 12:1 contrast), and no underline. The footer's general link rule (underline on hover) now skips `.meck-social__link`, as it already skips `.meck-subscribe__link`. The color change is animated only when the visitor allows motion, and focus keeps the footer's 3px white outline.

## 1.0.44

- Footer social icons are now Font Awesome Brands glyphs from the self-hosted meck_fontawesome webfont (linkedin-in, x-twitter, facebook-f, instagram, youtube and threads), not inline SVG. Each link still has the accessible name "Mecklenburg County on <network>", and the glyph is `aria-hidden`.
- `meck_uswds/footer-v2` depends on `meck_fontawesome/webfont`, so department sites that show the county's social markup also load the font.

## 1.0.43

- Footer contact: add 12px above each office and Business Hours after the first entry (`dd + dt`).
- Footer social links: reduce the desktop gap from 16px to 6px, so all six icons fit on one line in the 230px brand column. Targets stay 32×32px, above the 24×24px minimum in WCAG 2.2 SC 2.5.8 (Target Size, Minimum). The phone layout is unchanged: 36px targets with a 12px gap.

## 1.0.42

- Stop adding the USWDS accordion button class to Layout Builder, Gin, and admin details summaries, such as Revision information in the Gin sidebar. Gin Layout Builder renders these details without the USWDS accordion wrapper, so USWDS accordion init threw an error and stopped later scripts. The toolbar Save button did nothing and the toolbar stayed loading. Public details and accordions keep USWDS styles.
- Print the Gin sidebar (Save, Discard, preview toggles, revision fields, and hidden form tokens) before the Layout Builder canvas in the layout form template. A canvas preview with its own form, such as the hero search form, used to end the layout form early. Save then had no form owner and sent no request. CSS still shows the canvas first, and the settings stay docked on the right at desktop widths.
- Add a Layout Builder-only behavior that gives any sidebar control outside the layout form a `form` attribute that points back to it. The top-bar Save proxy gets this attribute only when its sidebar target is missing.

## 1.0.41

- Stop adding the USWDS checkbox classes to Layout Builder, Gin, and admin switches. These include the Layout Builder Plus Preview Regions and Preview Content toggles, the Gin sidebar switches, and checkboxes in off-canvas block forms such as "Show a feature card." The USWDS box no longer covers the switch labels, and the padded label no longer covers the toolbar Save button. Public views filters and webform checkboxes keep USWDS styles.
- Add a safety net at all widths that hides the USWDS checkbox box and removes the label padding and white background on those switches.

## 1.0.40

- Run the full-width search hero's gray band to the viewport edges on phones. Below 64em, the component block wrapper that holds the hero drops its 1rem gutter margin. The hero keeps its inner gutter, and other components keep theirs.

## 1.0.39

- Extend public full-width section bands to the viewport edges and allow search pill labels to wrap.

## 1.0.38

- Dock Layout Builder settings on the right at desktop widths and reserve space beside the canvas.

## 1.0.37

- Let Meck sections span the page in Layout Builder and on public pages. The layout module applies the inner margins for contained sections.
- Dim the viewport below open desktop county and department menus while keeping the header and panel above the dim.

## 1.0.36

- Open the desktop main menu and department menus as a layer over the page, so the page
  content no longer moves down. Phone menus are unchanged.

## 1.0.35

- Keep the Layout Builder canvas in the main content region. The Gin sidebar holds Save, Discard, preview toggles, and revision settings only.

## 1.0.34

- Show the local main menu on county sites when the header navigation region has no blocks.

## 1.0.33

- Update the department title button and its desktop menu. On phones, the department
  name appears beside the seal, and the department menu opens from the main menu button.

## 1.0.32

- Use white at 50% opacity for the decorative header and desktop footer dividers.
- Hide empty leftover Layout Builder sections in CSS as well as in JavaScript.

## 1.0.31

- Suppress legacy title block markup and collapse empty Layout Builder sections.

## 1.0.30 (Nov. 23, 2026)

- Removed the title band summary width cap so the summary spans the full container at every breakpoint.

## 1.0.29 (Nov. 23, 2026)

- Shared the navbar inset with title bands, applied consistent summary weights and added cache tags for the county role.

## 1.0.28 (Nov. 23, 2026)

- Add a link filter with match announcements to the county and combined
  department and county phone menus.

## 1.0.27 (Nov. 23, 2026)

- Updated title band typography and spacing at the mobile and desktop
  breakpoints while keeping the title aligned with the header seal.

## 1.0.26 (Nov. 23, 2026)

- Add the MeckNC.gov title and divider beside the seal in one county home link.
- Place the department title beside the seal on desktop and mobile. Keep the existing desktop disclosure and combined mobile menu.

## 1.0.25 (Nov. 23, 2026)

- Show the node title as the h1 on Meck page full views, with the summary below it. When a Gradient Hero provides the h1, use the hero title.

## 1.0.24 (Nov. 23, 2026)

- Set the desktop gap between the search and accessibility controls to 8 pixels, matching the main navigation.
- Center the accessibility icon within its hover and keyboard focus rings.
- Raise official website banner text to 13 pixels on desktop and scale the chevron with the text.

## 1.0.23 (Nov. 23, 2026)

- Render inherited county banner links through the existing banner menu template. Local mode and unavailable or invalid feeds use the site's own banner menu.
- Regions settings includes a folding how-to panel for `public://meck-regions/how-to.mp4`, with optional `how-to.vtt` captions and `how-to.txt` transcript in the same directory.

## 1.0.22 (Nov. 23, 2026)

- Add a test-source override and a per-site Main menu mode (inherit from the county source, or use this site's own Main navigation). Banner links stay on the local banner-links menu, matching the IDE's live 1.0.18 behavior.
- Built on the 1.0.21 tree that was rebased onto the IDE's live theme PHP (Popular Searches bar removed; teal removed behind the page tasks buttons; live department header nav assignment and cache tags kept).
- Add the Group 6 SDCs so Canvas can list and place them: Mega grid, Mega links, Mega promo, Meck social links, Meck icon, and Meck disclosure icon. Existing chrome templates include the SDCs.
- R12d's unreleased 1.0.19 is superseded by this line. 1.0.22 does not collide with it.

## 1.0.21 (Nov. 23, 2026)

- Rebase the theme PHP on the IDE's live 1.0.18 theme. Keep the local `banner-links` menu and the department header navigation build and cache behavior.
- Remove the markup for the bright blue “Popular Searches” utility bar under the main nav. Search-panel popular term pills are unchanged.
- Make the logged-in page tasks bar background transparent. The More overflow panel keeps its existing background.
- Give More the same blue button fill as the other page tasks so it stays readable on the transparent bar.
- Carry forward the 1.0.20 SDC work from groups 3, 4, 5, and 7: Card, Parks card, Service card; Content (AP date/time) and Theme hero; Official banner, Header brand, Search form; Site footer, Footer secondary, Simple Google map. Group 6 (Mega menu, Social links, Icons) is not in this version.
- Version 1.0.20 was renumbered from 1.0.19 to avoid a collision with the unreleased R12d 1.0.19.

## 1.0.20 (Nov. 23, 2026)

This is the Group 3 and Group 5 SDC version. It was renumbered from 1.0.19 so it does not collide with the unreleased R12d 1.0.19. It includes everything listed below for the Group 3 cards.

- Add core SDCs for the Group 7 footer and map so Canvas can list and place them: Site footer (`meck_uswds:meck_site_footer`), Footer secondary (`meck_uswds:meck_footer_secondary`) and Simple Google map (`meck_uswds:meck_simple_gmap`).
- `templates/chrome/site-footer.html.twig`, `templates/chrome/footer-secondary.html.twig` and `templates/simple-gmap-output.html.twig` now include the SDCs. `page.html.twig` and the block templates are unchanged, and the rendered HTML stays the same. The footer lockup is unchanged.
- Simple Google map keeps the same URLs, iframe title, static map alt text and new-window link. For Canvas 1.13, `zoom` and `static_scale` are integer props.
- Add core SDCs for the site chrome so Canvas can list and place them: Official banner (`meck_uswds:meck_official_banner`), Header brand (`meck_uswds:meck_header_brand`) and Search form (`meck_uswds:meck_search_form`).
- `templates/chrome/official-banner.html.twig`, `brand.html.twig` and `search-form.html.twig` now include the SDCs. `page.html.twig` and the branding block template are unchanged, and the rendered HTML stays the same.
- Flatten object props for Canvas 1.13: brand becomes `seal_svg`, `seal_src` and `color`; search becomes `action` and `param`. The banner links are a slot. Existing includes still pass `brand`, `search` and `chevrons`, which win when set.
- Search form has two variants, header and dept (department phone menu), with the same markup and accessibility as before.
- Add core SDCs for the listing Card (`meck_uswds:meck_card`), Parks card (`meck_uswds:meck_parks_card`) and Service card (`meck_uswds:meck_service_card`) so Canvas can list and place them.
- Existing views includes render through the card SDCs. The rendered HTML stays the same.
- Flatten the card category and amenities into simple props for Canvas 1.13, which rejects object and array-of-objects props. Views still pass `category` and `amenities`.
- Leave the node service `result_card_content_cta` article template unchanged. Its `<article>` markup would not match the div-based SDC.
- Add core SDCs for Content (`meck_uswds:meck_content`, `meck_uswds:meck_ap_time`, `meck_uswds:meck_ap_time_range`) and Theme hero (`meck_uswds:meck_hero`). Existing date/time and theme-hero templates include the SDCs. Version stays 1.0.20.

## 1.0.18

- Show circle-only seals in the header and phone menu. The footer lockup is unchanged.

## 1.0.17

- Stack phone-menu banner links as full-width rows with navy text on the pale-blue band.

## 1.0.16

- Keep the docked Page tasks bar and More disclosure clear of floating Drupal toolbar and help controls.

## 1.0.15

- Keep docked page tasks reachable on narrow screens with a More disclosure for overflow tabs.

## 1.0.13

- Dock authenticated frontend node tasks to the bottom of the viewport and reserve space for the bar.
- Support the optional Page feedback results tab and its badge in the docked bar.

## 1.0.12

- Render Meck theme settings previews that lack block plugin metadata as plain render arrays.

## 1.0.11

- Invert the palette red and white buttons in page feedback on hover and press. Reserve the blue focus ring for keyboard focus.
- Restore the white official banner bar and keep the toggle text underlined across states and layouts. Show editable Banner links on desktop and in place of Popular Searches in the mobile menu.
- Set the document language to `en-US` on English pages.
- Crop the header seal SVG to its artwork and enlarge the visible seal by about 10%.

- Fix (round 4 IDE regression): Page, Global, Service and Facility pages without a Gradient Hero show the node title as the one h1 again, with the summary under it and the page content below, in the content gutter. 1.0.9 removed the only thing that printed this h1 on the IDE (the node hero template); the IDE has no page title block and its Datum page title prints nothing under this theme, so those pages, the homepage and /404 had no h1 and lost the summary. The 1.0.7 image hero (field_image) stays removed.
- On those pages a placed page title block (core, Datum or Meck layouts) prints nothing, so there is still one h1. With a Gradient Hero (meck_gradient_hero 1.1.1) the hero title is the h1 and the node title is not printed; the page content still shows.
- Webform title (1.0.10) no longer applies to Page, Global, Service and Facility nodes, which print their own h1.
- Includes 1.0.9 (external link icon in the link color) and 1.0.10 (webform page title). Install over 1.0.8 or 1.0.9.

## 1.0.10

- Webform pages print the form or page title as one h1 at the top of main, inside the 1.0.8 content gutter, in the theme's h1 type. This covers the webform page at /form/{name}, webform nodes and nodes with a webform field, such as the Contact page. No h1 is added when a page title block (core, Datum or Meck layouts) is placed and visible, or when the node's layout has one or a Gradient Hero.
- Works with meck_gradient_hero 1.1.0 (gradient colors) and meck_colors 1.1.4.

## 1.0.9

- Remove the 1.0.7 hero from Page, Global, Service and Facility nodes. These pages print the normal page title again, so each has one h1. Event and park headers keep their hero. Editors add the new Gradient Hero block (module meck_gradient_hero 1.0.0, released with this version) in Layout Builder.
- Remove the unused node hero styles (.meck-hero--node) and the node--meck-hero template.
- Show the external site icon in the link color on every page instead of gray, at the end of the link text with the last word so it never wraps alone. Add hidden "(opens external site)" text inside the link. The 1.0.8 header menu rules stay.

## 1.0.8

- Show the official website banner on Meck bright blue with white text, toggle, chevron and focus outline. Place each county icon on a white disc.
- Phone menu: remove the USWDS plus and minus icons so each expandable row shows one turning chevron. Show links and group headings in white with one left inset, 44px rows and matching dividers.
- Show the external site icon in white at the end of the link text and add hidden "(opens external site)" text inside the link.
- Fix-up: Contain main page output that is outside a Meck container or Layout Builder section, such as webform nodes, plain node bodies, webform confirmations and user forms. It gets the 1200px width and left and right gutters. Heroes stay full-bleed and Layout Builder sections are not padded twice.

## 1.0.7

- Hero fix-up. Show one source photo, restore the desktop photo behind the scrim, and display summaries without literal HTML tags.

- Ship the Event and News cards with the shared county event category palette. Extend the card styling to other listings and filters.
- Use the Meck hero for Page, Global, Service and Facility titles, with a stacked photo and text on phones.
- Apply Meck button styles to native Drupal and Webform actions.

## 1.0.6

- Fix-up: Use a white keyboard focus outline for all footer controls in local and shared USWDS markup.
- Apply Meck footer link colors, focus styles, and spacing to local and shared USWDS markup. Collapse footer sections below 1024px and open one at a time.
- Support shared USWDS primary navigation in the desktop bar and phone menu. Use an icon-only menu button with an accessible name.
- Restore both county banner icons and hide the legacy floating Recite Me launcher.

## 1.0.5

- Open the Recite Me accessibility and language tools from the shared masthead when configured. Keep the Accessibility support link when the tools are unavailable.

## 1.0.4

- Aligned the county masthead and utility bar with Figma. Added a dedicated accessibility support link and a labeled mobile menu control.
- Kept the county and department mega menu data and layouts, with Font Awesome chrome icons and inline SVG fallbacks.

## 1.0.3

- Added a translated Stay connected panel below the footer menus with a site-relative Sign up link. The footer suppresses an existing footer sign-up webform placement in the right region.
- Matched the Sign up link to the Figma orange fill and white label.

## 1.0.2

- Header shows the round Mecklenburg County seal inline (white by default) next to the wordmark, with the logo upload and a validated seal color (Meck palette or hex, 3:1 contrast warning) in the theme settings.

## 1.0.1

- Matched the desktop footer spacing to Figma and added mobile disclosures for the contact details and footer menus.
