# Changelog

## 1.15.5 – Dec. 27, 2026

- The Google Analytics reader can run other reports, for the A11 analytics agent. No change to pages.

## 1.15.4 – Dec. 17, 2026

- Drupal Canvas can offer this block (its settings are fully described). No change to pages.

## 1.15.3 – Dec. 16, 2026

- Drupal Canvas can offer the Hero search and department Hero blocks (their settings are fully described). No change to pages.

## 1.15.2 – Dec. 16, 2026

- Acquia DAM photos are asked for at quality 80 (`ImageSizes::HERO_QUALITY`). The card image is
  not changed.

## 1.15.1 – Dec. 14, 2026

- Smaller background photos on phones: an Acquia DAM photo now offers 480, 768, 960, 1280 and
  1920 pixel widths (was 1920 and 960), so a phone downloads one near its screen size. Widen
  sends WebP to browsers that accept it.








## 1.15.0 – Dec. 15, 2026

- Department hero: the intro under the title runs to 75% of the hero's text area (it was the
  75-character reading width), to match the 75% width of Text blocks. With buttons beside the
  text it keeps 52rem.
- The intro wraps so no single word is left alone on its last line (`text-wrap: pretty`; Chrome,
  Edge and Safari, other browsers wrap as before).

## 1.14.1 – Dec. 12, 2026

- The hero heading takes the font, size, weight and line height of its heading level from MeckNC Typography
  (theme meck_uswds 1.0.157, meck-headings.css); the component no longer sets its own heading
  size. Colors are unchanged.

## 1.14.0 – Dec. 12, 2026

- Department hero breadcrumb (Mike, Dec. 12): the crumb is the home page's Breadcrumb title (the
  home page's Edit form, "Breadcrumb"), as on every other page; empty, the home page's title. The
  Meck regions Department abbreviation no longer sets it. Needs meck_regions 1.0.19.

## 1.13.2 – Dec. 10, 2026

- Department hero: the orange accent bar now matches the County hero. It is 4.5rem by 6px and sits
  between the title and the intro (it was a 6rem by 14px bar above the title).

## 1.13.1 – Dec. 10, 2026

- Department hero: the intro under the title is wider, up to the 75-character reading width
  (it was 40rem, about 640px).

## 1.13.0 – Dec. 9, 2026

- Heading styles: a Heading style choice next to each heading level (main heading, Popular searches
  heading and feature card heading), in the Hero search and the Hero, department home blocks, so
  each heading can look like any level (the main and Popular searches headings can also be screen
  reader only) wherever the block is placed. It does not change the heading level. Saved blocks
  look the same (empty style: no class). A chosen style sets the size, line height and weight; the
  hero's heading colors stay.

## 1.12.6 – Dec. 9, 2026

- Hero buttons (Mike, Dec. 9): the Search button and the card button change as a whole on hover,
  like the Meck Buttons elsewhere (the Explorer's Apply): the fill shifts smoothly toward white
  under black text, or toward black under white text, with no underline. Colors chosen in the
  block, focus rings and sizes are unchanged; no motion for people who ask for reduced motion.

## 1.12.5 – Dec. 8, 2026

- Department home hero (Mike, Dec. 8): the text sits higher on wide screens. The extra 2rem above
  the breadcrumb is gone, the top padding is smaller, and there is more room above the wave, so the
  intro no longer runs into it.

## 1.12.4 – Dec. 7, 2026

- Button, pill and capsule text: up to 80 characters (was 40), for labels like "Plan de acción para enfermedades crónicas".

## 1.12.3 – Dec. 7, 2026

- Department home hero breadcrumb starts at this site, not the County site: one crumb, the home
  icon and the department's short name ("PRK"), linking to this site's home page, with the full
  name for screen readers.

## 1.12.2 – Dec. 7, 2026

- Breadcrumb: less space around the › separator (0.2em each side, was 0.6em).

## 1.12.1 – Dec. 7, 2026

- Department home hero breadcrumb: the current crumb shows the site abbreviation ("BOCC"; the
  heading keeps the full name, which screen readers hear in the crumb too). On phones the County
  link keeps the hero text color when visited and no longer sits lower than the current crumb.

## 1.12.0 – Dec. 7, 2026

- Department home hero (Mike, Dec. 7): a breadcrumb above the heading, like the inner pages'
  title band: home icon and "Mecklenburg County" (the County site, Meck Regions' parent, the same
  link as the seal), then the department. Hero text color, links underlined, regular weight.
  Only on department sites.

## 1.11.0 – Dec. 7, 2026

- Department home hero (Mike, Dec. 7): on screens 56.25em and wider, the one or two buttons sit
  to the right of the heading and intro, stacked and the same size as before, instead of under
  the intro. The intro gets more room (52rem). Phones and tablets keep the buttons under the
  intro. Reading and tab order are unchanged (heading, intro, buttons); layout only, no
  settings change.

## 1.8.1 – Dec. 6, 2026

- Shorter default search hint, "Try “pay taxes”" (#386); update 10007 changes saved blocks
  still showing the old default.

## 1.8.0 – Dec. 3, 2026

- Ga4Client::topPagesOfType(): most-viewed pages filtered on the dataLayer contentType (customEvent:contentType, pushed by meck_datalayer), for component Popular lists such as Popular Parks.

## 1.7.2 – Dec. 1, 2026

- The SearchStax list of suggested pills is most viewed first, as the form
  says (it kept SearchStax's order before). Ties go A to Z.

## 1.7.1 – Nov. 30, 2026

Meck Search page (Appearance > Meck Search):

- **Fetch now** under "Suggestions from Google Analytics": gets the top
  searches straight away instead of waiting for the nightly refresh. It
  saves nothing else on the page; tick terms and save as before. Until
  Google Analytics is connected it is shown greyed out, with a link to
  Keys and settings. The section opens when there is nothing to pick.
- **This site's public address** under "Search terms from", shown with
  "This site's address only": the host name Google Analytics records for
  the site, for example www.mecknc.gov. Set it where the site is opened on
  another address (the Cloud IDE, Stage's Acquia address); empty keeps the
  address the page is open on. Ga4Settings::publicHost() and
  setPublicHost(); siteHost() uses it first, currentHost() is the old
  behavior.

Google Analytics settings in one place:

- The **GA4 property ID** is now on Configuration > Meck Components > Keys
  and settings (Hero search group), next to the Google Analytics key. Empty
  means mecknc.gov's property, 307552172. Like the other keys it can be set
  once per environment in that environment's secrets file
  (`$settings['meck_keys']['meck_hero_search.ga4_property']`).
- Hero search suggestions shows the property ID read-only, with a link;
  **Test connection** uses the saved one. "Save connection" is gone.
- Update 10006 copies a property ID saved on the old page to Keys and
  settings, so nothing needs re-entering.
- Tests: version checks now read 1.7.1 (they still expected 1.6.2).

## 1.7.0 – Nov. 27, 2026

- Ga4Client::topPages(): most-viewed pages by host and path, for Meck Listing Filter's Popular lists (Popular Parks, Popular Historic Properties). Uses the same GA4 property and key; read on a daily schedule, never per visit.

## 1.6.3 – Nov. 27, 2026

- Photo design on wide screens: the content is the navigation bar's content width (its 90rem less its gutters), so the heading lines up with the logo and the card with the header tools. It was the full 90rem, 2rem wider on each side.

## 1.6.1 – Nov. 26, 2026

- Photo design: the accent bar moves **under** the heading (72 × 6px, rounded), like the other homepage section headings. It has its own Meck color picker, **Accent bar under the heading**, with Light Orange as the default. It no longer follows the search button color.

## 1.6.0 – Nov. 25, 2026

**Photo design** (the Nov. 25 redesign mockup), now the default for new Hero search blocks. Same search, pills, Search suggest, GA4 and SearchStax features as before.

- **Background photo** (optional): Meck media picker with the Acquia DAM tab first, saved by media **UUID**. It is decorative (empty alt, inside an `aria-hidden` backdrop). It is a real `<img>` with `srcset` (the Gradient hero image styles, 1920 and 960 wide, when the site has them) and `fetchpriority="high"`. **Keep in view** setting: center, left, right, top or bottom.
- **Palette tint** over the photo: **Tint color** under the text, fading to the **Tint fade color** on the right (wide screens) or at the bottom (phones). Defaults: County 2027 Navy to County 2027 Teal. Without a photo the hero is the tint.
- **Curved edge (wave)**, on by default: a **Wave color** band fading to the **Wave fade color**, over the **Color under the wave**. Defaults: Light Turquoise to Light Turquoise 200, over white. It is inline SVG, colored by CSS variables.
- All colors are Meck color pickers saving palette refs, printed as `var(--meck-…)` tokens, and only when changed. The **Popular searches capsules** color picker is unchanged; its default is still County 2020 Teal.
- White text. The tint is never thinner than 0.85 under text, and **Tint color** only offers colors where white text passes 4.5:1 even over a white part of the photo (`HeroColors::tintOk()`). Capsules keep the 4.5:1 text check. They are not checked 3:1 against the tint, because their own text identifies them (WCAG 1.4.11).
- Layout: two columns from 900px with the card over the wave. Below that the card moves under the wave, sideways from 600 to 900px and stacked under 600px. An orange accent bar uses the search button color. The visible search label becomes screen-reader only, and the white bar and icon show its role. The card tag gets a star icon and the card corners are rounder.
- **Classic** keeps the 1.0 to 1.5 flat look (Design: Classic). **Update 10005 sets Classic on every existing block**, so nothing changes on live pages until an editor switches.
- New `HeroSearchMedia::loadByUuid()` and `imageByUuid()`. `image()` takes the small `srcset` style.

## 1.5.1 – Nov. 25, 2026

- **Search and feature card buttons default to County 2027 Light Orange** (#DF663D, the Figma primary) with **black** text (County 2027 Black, 6.1:1). White would be 3.4:1. Same color as every header search button (meck_uswds 1.0.61).
- Text on a fill is white, County 2020 Black (#333) or, new, County 2027 Black (#000), the first that reaches 4.5:1. Light Orange and similar colors can now be picked.
- The search button's 3:1 check is against the white search bar it sits in (it was the hero background). The pills are still checked against the background.
- Update 10004: blocks saved with the old default (#BF472D) move to Light Orange; other picks stay.

## 1.5.0 – Nov. 24, 2026

**Appearance > Meck Search** (`/admin/appearance/meck-search`, permission *Administer Meck Search capsules*): one set of Popular searches capsules per site, shown in the header search panel (theme meck_uswds 1.0.46) and in Hero search blocks that use them.

- **Capsules are approved, never automatic.** Google Analytics only *suggests* (its top 25 searches, nightly). Editors tick suggestions to add them. Nothing is replaced on its own.
- **Top-search status per live capsule:** "Top search #N" (green), **"No longer a top search"** (amber row, amber label and a note at the top of the page) or "Link" / "No search data yet". The label is words plus color, never color alone.
- **Search terms from:** *All county sites*, *This site's address only* or *These addresses*. This adds a GA4 `hostName` filter to the report (`Ga4Client::body()`). Until it is saved, the county (www) site uses all sites and every other site uses its own address. It is per site (State), so a reinstall gets the right default. When the site's own address is not known (drush cron without `--uri`), the last real address seen is used, or nothing is fetched and the refresh reports why.
- **Hero search block:** "Use site-wide Meck Search capsules". It is on for new blocks and hides the block's own pill settings when on. Update 10003 sets it off on every existing block, so existing blocks keep their own pills (layouts on content, published and latest revisions; default layouts; placed blocks).
- `meck_hero_search.site_pills` config (installed by update 10002, exported in `config/default`), the `meck_hero_search.site_pills` service, and the `MeckSearchKernelTest` test.
- Not changed: Hero search suggestions page, SearchStax list, blocks set to Top N automatic.

## 1.4.1 – Nov. 24, 2026

Block form fixes for the Layout Builder Configure tray (about 300 to 400px wide). No new
fields, no schema or config changes, and no change to the page markup, SearchStax, or GA4.
Saved values load and save as before.

- **Pills**: each pill row is now a stacked card instead of a six-column table that the tray
  clipped on the right. Each control shows its own label ("Pill 1 text", "Pill 1 goes to",
  "Pill 1 search term", "Pill 1 link", "Remove pill 1", and "Order of pill 1" when row weights
  are shown). These are the same accessible names as before. Drag handles, "Show row
  weights", field names and values are unchanged.
- The tray no longer scrolls sideways: fieldsets, inputs, selects and long button labels
  (such as "Re-rank suggestions for this range") fit and wrap inside the tray.
- **Feature card**: "Show a feature card" is one switch with its full label. The stray box comes
  from meck_uswds (fixed in meck_uswds 1.0.41). This form also hides that box if an older theme
  still adds it. Replace image and Remove image line up on the left, side by side when
  they fit and stacked at full width otherwise.
- The tray's Update and Remove buttons wrap inside the tray. Drag handles, the Remove
  checkboxes, and the "Show row weights" button have targets of at least 24 x 24 CSS px.
- Section class hooks (`mhs-builder__section`, `mhs-popular`, `mhs-card`, `mhs-card-toggle`) for
  the form CSS. The block settings subform has no wrapper of its own, so `mhs-builder` was not
  printed.
- **Pills fix-up**: Claro and Gin Layout Builder give every table cell a fixed height of 4rem,
  so a stacked pill card's text field overlapped the next label and select. The pill cells now
  grow with their label, control and margins, and the drag handle stays inside its card,
  beside or above the pill text field.

## 1.4.0 – Nov. 22, 2026

Search hero to SearchStax (feature lock FINAL, Nov. 22, 2026). Install Search suggest
(`meck_search_suggest` 1.0.0) first; this version is installed only over 1.3.2.

- The search input gets `data-meck-suggest` (the only markup change). When Search suggest is on
  and this environment has a usable auto-suggest endpoint, the block attaches its shared
  combobox library (`meck_search_suggest/combobox`): suggestions under the search box as
  visitors type, from SearchStax through the Drupal route `/meck-search/suggest`. Without
  JavaScript, without Search suggest or without the entries, the form is exactly 1.3.2 and still
  submits to `/search?keyword=`.
- **SearchStax popular searches** is a real source now. It reads Search suggest's popular-terms
  service (`@?meck_search_suggest.popular`) and no longer reads
  `$settings['meck_hero_search']['sources']`. Without Search suggest it stays "Not connected."
- Block form, **Suggested pills**: two labeled lists (each a fieldset with a legend),
  "Google Analytics (GA4) top searches" first (always shown) and "SearchStax popular searches"
  (shown only when the latest SearchStax fetch worked and is under 7 days old; otherwise the
  plain note "SearchStax popular searches are unavailable right now."). Each row reads
  "term (1,234)", with a visually hidden " views" for screen readers. Approve / Dismiss, Save
  and the 0-8 pill limit work as before. A term in both lists is one pill: ticked in either
  means approved; the GA4 spelling is kept when GA4 has it.
- SearchStax terms and counts are a separate list: never written over GA4 rows or counts, and the
  GA4 re-rank never touches them. Dismissing a SearchStax-only term stores a dismissed row with
  no count (source "searchstax"), so it can be restored on the Hero search suggestions page.
  Top N automatic and Most popular first stay GA4 only, as in 1.3.2.
- Nightly cron and the **Get suggestions** / **Re-rank** buttons on the Hero search suggestions
  page also ask Search suggest for a new SearchStax list (at most one call an hour).
- Blocks that read the suggestion store also carry the cache tag `meck_search_suggest:popular`.
- No update hooks, no schema or config change.

## 1.3.2 – Nov. 19, 2026

- The feature card image uses the DAM image picker (meck_component_base 1.5.7,
  `#dam_default`): the dialog opens on the Acquia DAM tab, DAM only on a site
  that has Acquia DAM. A saved image is kept. Requires meck_component_base
  >= 1.5.7. No saved value or config change.

## 1.3.1 (Nov 17, 2026)

DAM alt text follow-up (Mike chose A2: "fix the 9 components and the photo gallery to never use
the image name as alt text"; brief dam-alt-followup, Jarvis 4:11 PM ET).

- Image alt text comes from the shared `AltText::mediaAlt()` (meck_component_base 1.5.6): an
  Acquia DAM image uses its DAM description only; other images their own image alt. Never
  the media name, title or file name. `HeroSearchMedia` no longer falls back to the image alt
  copied from the title, the thumbnail alt, or the media name.
- No description: the alt is empty, so the existing "write alt text or choose Decorative"
  validation applies. Saved blocks and typed alt text are unchanged; no new update hooks.
- Requires meck_component_base 1.5.6 (`>=1.5.6`).

## 1.3.0 (Nov 17, 2026)
- The GA4 service-account key moved to **Configuration > Meck Components > Keys and settings**
  (new module Meck keys and settings, `meck_keys` 1.0.0, now a dependency). Store id
  `meck_hero_search.ga4_key`, kept in the Meck keys store (key/value), never in config. The
  Keys and settings page checks a pasted key is a service-account JSON key before saving it.
- Hero search settings page (`/admin/config/mecknc/hero-search`): the key field is removed. It
  still shows "Key saved" + the last 4 characters of client_email, with a link to Keys and
  settings. **Save connection** saves the Property ID; **Test connection** uses the saved key.
- The Key module key `meck_hero_search_ga4`, when present, still wins (unchanged).
- Update 10001: turns on `meck_keys` if needed, moves a saved key from State
  (`meck_hero_search.ga4_key`) into the Meck keys store and removes the State copy. A key
  already saved on Keys and settings is kept. The key is never printed or logged.
- Uninstall also clears the key from the Meck keys store.
- Everything else (block, pills, suggestions, ranges, cron) is unchanged. The how-to video still
  shows the old key box on the settings page (Round 2: re-record steps 9-10).

## 1.2.0 (Nov 16, 2026)
- New block setting **Sort pills**: "My order" (default, as before) or "Most popular first"
  (the saved pills re-sorted on the page by searches in the block's time range; refreshed
  nightly). The saved order is never rewritten; pills with no search data keep their order.
- New block setting **Which pills to show**: "Pick pills by hand" (default, as before) or
  **Top N automatic** (N = 4 to 12, default 8): the N most searched terms for the block's range,
  no approval needed. Dismissed suggestions are never shown, nor terms with no searches in the
  range, nor terms that look like personal data (an e-mail address or 6+ digits). Hand-picked
  pills are kept for switching back.
- New in the block form: **Time range for search counts** (site default, 7, 30, 90, 365 or custom
  1-730) and **Re-rank suggestions for this range** (AJAX, live Google Analytics query for that
  range; suggestions/counts only). The block form only shows whether Google Analytics is
  connected; the key stays write-only on the settings page. Re-rank is limited to 10 per editor
  per hour (flood).
- Store keeps one count per range (`counts[days]`), so blocks with different ranges each sort by
  their own range. Every store write invalidates the cache tag `meck_hero_search_suggestions`,
  which only blocks on "Most popular first" or "Top N automatic" carry.
- Nightly cron also re-ranks the ranges saved in blocks (at most 4, kept 180 days), then the
  default range last.
- Upgrade: no update hook and no config change. Blocks saved before 1.2.0 have no new keys and
  read as "My order" + "Pick pills by hand": same pills, same order, and they still never read
  the suggestion store.
- How-to video: new steps 11-14.

## 1.1.0 (Nov 16, 2026)
- New: GA4 site-search suggestion source (Data API runReport: searchTerm / eventCount,
  eventName = view_search_results, top 25). Install after 1.0.0.
- New: settings on /admin/config/mecknc/hero-search: write-only service-account key (State API,
  or the Key module when present; never config/code/repo), "Key saved" + last 4 characters of
  client_email, GA4 Property ID (default 307552172), Test connection with plain-language results.
- New: time-range picker (7, 30 default, 90, 365 days or custom 1-730): re-rank live from Google
  for exactly that range (counts + dates used shown), save the nightly default.
- New: nightly cron refresh with the saved range. Suggestions only; live pills never change.
- Changed: duplicate suggestions merge (trim + case-insensitive, most common spelling, counts
  summed), for GA4 and for CSV import. Suggestions list shows the range.
- No update hook: nothing in config changes; settings and key live in State.
- How-to video: new steps 9-10 (connection, time range).

## 1.0.0 (Nov 16, 2026)
- New: Hero search block and SDC (heading + intro, GET site search, 0-8 approved pills,
  palette colors with contrast blocking, optional feature card, heading levels with warnings).
- Suggested pills: approve-only workflow, pluggable sources (GA4 / SearchStax not connected),
  CSV/paste import, dismiss/restore.
- How-to video (mp4 + captions + transcript) in `howto/`.
