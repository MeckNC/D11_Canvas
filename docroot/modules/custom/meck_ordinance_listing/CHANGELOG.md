# Changelog

## 1.1.7 – Dec. 17, 2026

- Drupal Canvas can offer this block (its settings are fully described). No change to pages.

## 1.1.6 – Nov. 26, 2026

- The Search and Apply buttons are Meck Buttons (Solid Orange).

## 1.1.2 – Nov. 15, 2026

Muted gray (Mike approved; brief drewb-muted-gray-29-modules, Jarvis 9:17 PM ET).

- Muted text uses MeckNC Colors County 2020 Dark Grey #5d594d instead of the off-palette
  #565c65 (root `--meck-block-muted` reset and `var(--meck-block-muted, …)` fallbacks).
  7.0:1 on white (was 6.7:1); #5d594d is darker, so every light background gains contrast.
  Muted text on the 7 mid-tone tints keeps #3d4551 from meck_component_base.
- Unchanged on purpose: `--meck-ol-gray` (search and select borders) stays #565c65 (not muted text).
- No update hook, no config change. Install: replace the module folder, then `drush cr`.

## 1.1.1 – Nov. 15, 2026

Hardcoded gray text now uses --meck-block-muted.

- Tints follow-up 2 (Checker, 2:35 PM ET): disabled pager text that used --meck-ol-gray (#565c65) now uses
  var(--meck-block-muted, #565c65) (or the component muted variable that
  already points at it), so it reaches 4.5:1 on the 7 mid-tone tint
  backgrounds. Borders and backgrounds are unchanged.
- Requires `meck_component_base (>=1.5.1)`.
- Install: replace the module folder, then `drush updb -y` and `drush cr`.
  No update hook, no config change; saved blocks render as before.

## 1.1.0 – Nov. 15, 2026

Theme-independent colors and type.

- The card top bar picker offers every visible palette group (3:1 checks
  unchanged); a palette pick prints its inline bar variable from the palette
  token with its hex fallback.
- The root .meck-ol resets the block roles; the default purple/teal
  (heading, default teal card bar) follow a .meck-colors--{group} section.
- The root also resets `--meck-ol-bar: initial`, so a nested copy never
  inherits a parent's card bar color.
- Requires `meck_component_base (>=1.5.0)`. Install: replace the module
  folder, then `drush updb -y` and `drush cr`. No update hook, no config
  change; saved blocks render as before.

## 1.0.15 – Nov. 15, 2026

- **Clicking Search runs the search.** On the MikeT IDE (node 533), a
  click on the listing's Search button (`.meck-ol__submit`, including its
  icon or the "Search" label) did not submit, while Enter in the search
  box did. The theme's USWDS CSS sets `[type=search] { float: left }` on
  every search input, not only those inside `.usa-search`, which can let
  the input cover the button; a click can also be canceled by an ancestor
  click listener (the native submit is then skipped), while Enter fires
  `submit` on the form directly. The module now sets `float: none` and
  `width: auto` on the input, keeps Search and Apply above a neighbouring
  stretched link, ignores pointer events on the icon and label so the
  click lands on the button, and handles that click in the capture phase
  with `requestSubmit()` so the existing in-place submit path always
  runs. Apply is included. Unique ids, the setInstanceId guard, whole-card
  click, middle click and the `#005ea2` pressed border are unchanged.


## 1.0.14 – Nov. 15, 2026

- **Instance id cannot 500 the page.** 1.0.13 added `setInstanceId()` and an
  `InstanceIdSubscriber` that always called it. After a file install, a
  stale web PHP opcache could still be serving the older block class
  (without that method), so a Layout Builder page (node 533) fatalling
  with "Call to undefined method OrdinanceListingBlock::setInstanceId()".
  The subscriber and `hook_block_build_meck_ordinance_listing_alter()` now
  guard with `method_exists($plugin, 'setInstanceId')` and also write the
  placement id to a runtime-only block configuration key `instance_id`
  (never saved in `blockSubmit()`). `build()` uses the setter value, or
  that configuration key, or `Html::getUniqueId()` if neither is set.
  Unique per-instance ids and the rest of 1.0.13 (pressed-card border,
  middle click, documented limits) are unchanged. Restart PHP-FPM on the
  Cloud IDE (`acli ide:service-restart php`) after installing so opcache
  loads this class before the page is retested.


## 1.0.13 – Nov. 14, 2026

- **Each listing has its own HTML ids** (ADA report, ordinance 533, FAIL 1:
  WCAG 1.3.1, 3.3.2, 4.1.2). The id seed was the block plugin id, its
  settings and its label, so two listings with the same settings on one
  page both used `meck-ol-76aad3a1`: the section, Search, Topic and Sort
  labels, the results region and the result count were repeated, and
  every `for`, `aria-labelledby`, `aria-controls` and `aria-describedby`
  pointed at the first listing. The seed now also includes the placement:
  the Layout Builder component UUID (new `InstanceIdSubscriber`, priority
  150 on `section_component.build.render_array`), or `block:` plus the
  block entity id for block layout placements
  (`hook_block_build_meck_ordinance_listing_alter()`). Both are stable, so
  ids do not change across page loads or in-place search. A listing
  rendered any other way falls back to `Html::getUniqueId()`. The
  JavaScript already worked from each listing's own section id.
- Search, Topic, Sort, the results region and the count each have exactly
  one accessible name per listing; axe duplicate-id and label are clean
  with two identical listings on one page.
- **Pressed card border** is `#005ea2` (6.17:1 against the card tint
  `#eef6ff`, 6.72:1 against white). The `#2491ff` border was 2.93:1
  against the tint (under the 3:1 non-text contrast minimum). The top bar
  keeps its color.
- **Middle click on the summary opens the ordinance in a new tab** again
  (1.0.12 regression), from an `auxclick` handler on each card.
- Known, by design since 1.0.12 (the summary sits above the link so its
  text can be selected):
  - Right click on the summary shows the browser's text menu, with no
    "Open link in new tab" or "Copy link" items. Right click the title or
    the card outside the summary for those.
  - The pointer over the summary is a text cursor, not a hand.
  - Double click on the summary opens the card on the first click, so
    double click word selection does not work there. Drag to select.
  - A drag that starts in the space between summary lines may select
    nothing; start the drag on the text. Not fixed in this release.
- Unchanged: whole-card tap and click, the 1.0.11 tap highlight, the
  1.0.12 selectable summary, the keyboard focus ring and the page's
  sideways scroll (held).
- Two listings on one page still share the `q`, `topic` and `sort` query
  keys and pager element 0. With JavaScript, each listing's search updates
  only that listing; without JavaScript or after a reload with those keys
  in the address, both listings use them.

## 1.0.12 – Nov. 14, 2026

- **Card summaries can be selected** with a mouse drag (Checker, on 1.0.10).
  The stretched title link covered the summary, so a drag started a link
  drag and selected nothing. With JavaScript on, the summary now sits above
  the link (`.meck-ol--js .meck-ol__summary`, `position: relative;
  z-index: 2`). A click or tap on it still opens the card: a click handler
  on each card follows the title link, unless text in the card is selected,
  the press moved more than 8px (a drag), or the click was on a link or
  other control. Ctrl, Cmd or Shift click opens the card in a new tab.
- Kept: whole-card tap and click, the 1.0.11 tap highlight fix, the
  keyboard focus ring on the focused card and the tab order. Without
  JavaScript the summary stays under the link and the whole card is a
  plain link (the summary is not selectable by drag then).
- Known: a double click on the summary opens the card on the first click
  (no word selection by double click); a drag selects. Middle click on the
  summary does nothing (it works on the title and the rest of the card).

## 1.0.11 – Nov. 14, 2026

- **A tap highlights the ordinance card, not the results box** (Mike: "When
  I click an ordinance to open, it highlights the container div, not the
  specific ordinance card"). iOS Safari does not focus a link on a tap; it
  focuses the nearest focusable ancestor, the results region
  (`tabindex="-1"`, used when results update in place). The theme's global
  `[tabindex]:focus` outline ties with the module's `outline: none` and
  loads later, so the whole results box got a blue ring. Taps on a card's
  border, outside the old link box, also went to the section and flashed the
  native tap highlight over it.
- Fix: no native tap highlight on the listing, section, region, card or
  link; the link's `::after` box now covers the card's border too, so it is
  exactly the card; no outline on the section, region or link after a tap or
  click focus (`:focus:not(:focus-visible)`); a pressed card is tinted with a
  blue border. Keyboard focus is unchanged: a ring on the focused card, or on
  the link where `:has()` is not supported.
- JS: a passive, empty `touchstart` listener on the listing so iOS applies
  `:active` (the press style). No other behavior change.

## 1.0.10 – Nov. 14, 2026

- **The whole ordinance card opens the ordinance** (Mike: "On the ordinance
  page, in mobile, I click an ordinance but nothing opens"). Only the title
  text was a link, about 4% of the card; a tap on the summary, topic, date
  or section count did nothing. On a phone the card is a full-width tile, so
  most taps missed. The title link now stretches over the card (CSS
  `::after`, the same pattern as the meck_ordinance list cards). The HTML is
  unchanged: one link per card, named by the title, same tab order. Focus
  shows on the whole card; hovering the card underlines the title. CSS only.

## 1.0.9 – Nov. 14, 2026

- **Card top bar color** (MeckNC Colors picker, Addendum 17) in the block
  form: the color of the 4px top bar on each ordinance card in the Ordinance
  listing block. Only the bar. It opens on the color the bar has always had
  (teal); that color is not saved, so saved blocks keep the same settings and
  HTML. Another color prints the bar variable with a same-hex fallback. Colors
  under 3:1 against the white card and page are refused (WCAG 2.2 1.4.11); the
  default never is.
- Without meck_colors the setting is a plain select of the same colors.
- The bar color is not part of the block's HTML id, so ids never change.

## 1.0.8 – Nov. 14, 2026

- County 2020 colors in the CSS are written as `var(--meck-county-2020-*,
  #hex)`, so a color changed on the MeckNC Colors page reaches this
  component; the fallback hex keeps today's look when the token CSS is
  missing.
- Update `meck_ordinance_listing_update_10101` turns on MeckNC Colors.
  Requires `meck_component_base (>=1.4.2)` and `meck_colors (>=1.0.2)`.

## 1.0.7 – Nov. 13, 2026

- **Watch how to update this component.** The Layout Builder configure form
  now calls `HowtoVideo::addToForm()`, so a **Watch how to update this
  component** button sits at the top of the form (above Title). It opens the
  shared accessible player from `meck_component_base` (captions on by
  default, transcript, Close and Esc). The button is a plain
  `type="button"`: it never submits, rebuilds or autosaves the form and
  stores no config.
- Ships the how-to video in this module: `howto/meck_ordinance_listing.mp4`
  (2:10), `howto/meck_ordinance_listing.vtt` captions and
  `howto/meck_ordinance_listing.txt` transcript.
- No stored data or config changes; no update hook. Still depends on
  `meck_component_base` (heading library rules unchanged).

## 1.0.6 – Nov. 13, 2026

- **The listing stays put when you search, filter, sort or page.** Search,
  Apply (Topic and Sort), the pager links and "Clear search and filters"
  used to reload the page, which could jump back to the top. With
  JavaScript they now fetch the same URL and swap in only the results
  region (count line, cards or empty state, pager). No reload, no scroll
  jump.
  - The URL is updated with `history.replaceState`, so it stays shareable
    and a reload shows the same results.
  - The count line stays a polite live region and announces "Showing X to Y
    of Z ordinances" (with the search words and topic) after each update,
    even when the text is the same as before.
  - Focus: Search and Apply keep focus where it was; after a pager link,
    focus moves to the results (and the page scrolls only if their start is
    above the window); after Clear, to the search box.
  - Ctrl/Cmd/Shift-click still opens a link in a new tab. If the request
    fails, the browser loads the URL normally.
- **Without JavaScript** the form, pager and Clear link point at
  `#<block id>-results` (was `#<block id>`), so the reloaded page lands on
  the results instead of above the form.
- New library `meck_ordinance_listing/listing` (core/drupal, core/once). No
  stored settings change; no update hook. Still depends on
  meck_component_base (>=1.3.0) for the shared heading.

## 1.0.5 – Nov. 13, 2026

- Heading fields match the shared `meck_component_base` set: Heading level
  H1 to H6, Display heading style including Hidden (screen readers only),
  Highlight, Text align center, and a No heading checkbox.
- The custom "Hide heading (screen readers still hear it)" checkbox is
  removed. Saved blocks that had it checked keep the screen-reader-only
  heading by mapping to the Hidden display style, not to No heading.
  Read-time mapping covers blocks until the update hook runs;
  `meck_ordinance_listing_post_update_shared_heading_fields` writes the
  new keys and drops the old checkbox.
- An empty title still names the listing "Ordinance listing" for
  assistive tech (the section `aria-label`) and does not print a heading
  element.
- Depends on `meck_component_base:meck_component_base (>=1.3.0)`.


## 1.0.4 – Nov. 12, 2026

- Headings use the shared `HeadingSettingsTrait` from `meck_component_base`;
  this module's own copy is removed. Saved settings use the same keys and
  values, so no update hook is needed.
- The checkbox that only hides the heading on screen is renamed "Hide heading
  (screen readers still hear it)", because elsewhere "No heading" means no
  heading at all. Its saved value and behavior are unchanged.
- Block Title is relabelled "Admin label (editors only)"; the core "Display
  title" checkbox is hidden.
- Depends on `meck_component_base:meck_component_base (>=1.3.0)`.

## 1.0.3 – Nov. 11, 2026

Admin usability fixes (Layout Builder block forms).

- Block form: the core block Title field is now labelled **Admin label (editors
  only)**, with a note on when visitors can see it. Heading help text says
  "Admin label" instead of "block Title".
- Heading fields are grouped in an open **Title and intro** section, like the
  other Meck components: **Title (optional)**, Heading level, **Display heading
  style**, **Highlight**, **Text align center**, **No heading** (still visually
  hidden only; screen readers hear it, as before).
- `blockSubmit()` reads the values from the new group (falls back to the old
  place); the saved keys (`heading`, `heading_level`, `heading_display`,
  `heading_highlight`, `heading_center`, `heading_hidden`) are unchanged.

## 1.0.2 (2026-11-10)

- New sort option **Z to A** (title, descending; URL value `sort=za`, next to
  `updated` and `az`). The sort is still applied with the Apply button; no
  control submits on change.
- Default "Ordinances per page" raised from 10 to 24 (a multiple of 3, so the
  3-column card grid fills its rows). The form allows 1 to 50, so 24, 36 and
  48 all work.
- Existing blocks keep their saved "Ordinances per page" value (for example,
  node 528's block stays at 9 until it is changed in the block settings). The
  new default applies only to newly placed blocks. No config schema change
  and no update hook.

## 1.0.1 (2026-11-10)

Fixes from Mike's review in the MikeT IDE.

- Margins and padding: the block now prints the meck theme's site container
  (`div.grid-container > div.grid-row.grid-gap > div.grid-col`), the same
  containment as property_map 1.1.x and meck_budget_book 1.5.1+, so its
  width and side gutters match the blocks around it. No double gutters when
  it is already inside a `.grid-container`; zero-specificity fallback for
  other themes. Inner spacing moved to the USWDS 0.5/1/1.5rem steps; vertical
  margin is 2rem above and below.
- Search and Apply use the theme's filled red button
  (`usa-button usa-button--secondary`, as meck_page_feedback's "Primary").
  Custom button colors removed; the theme supplies color, font and padding.
- Result cards are an equal-height grid: 3 columns from 64em (desktop),
  2 from 40em (tablet), 1 on phones. Reading and DOM order are unchanged.
- No schema, config or PHP changes; no update hook needed.

## 1.0.0 (2026-11-10)

- New Ordinance listing block (Layout Builder, Mecklenburg Components).
- Keyword search over title and Summary with `<mark>` highlighting (escaped).
- Topic filter (Ordinance topics) and Sort (Recently updated, A to Z).
- Result count in an `aria-live` region; cards with title link, Summary,
  topics, Updated date and article count; empty state.
- Core pager with USWDS-style labeled pagination; GET form with shareable URLs.
- Settings: heading text, level, style, highlight, center, visually hidden;
  search hint; items per page (default 10); default topic.
- Uses the shared `meck_component_base/heading` library.
- Cache tags `node_list:ordinance`, `taxonomy_term_list:ordinance_topics`;
  contexts `url.query_args`, `url.path`, `user.node_grants:view`.
