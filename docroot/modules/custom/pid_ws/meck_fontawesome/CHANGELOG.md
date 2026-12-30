# Changelog

## 1.4.0 – Dec. 30, 2026

- Only Department Webmasters and Developers can pick brand icons, and the pickers offer them the social media ones. Other editors do not see Brands, even where the allowed list has it. A brand icon already on a page stays when they edit it.
- New permission "Pick social media icons"; update 10401 gives it to both roles.

## 1.3.1 – Dec. 30, 2026

- The gif icon is in the County icon set (201 icons).

## 1.3.0 – Dec. 30, 2026

- **The County icon set.** Pages get 200 icons, and the social media icons, from two small fonts (about 23 KB in all) instead of the full Solid and Brands fonts (388 KB). A page that shows any other icon also loads the full font, so nothing breaks.
- The set is what editors pick from until www saves a list of its own. On Appearance > Font Awesome icons, www can turn it on with one button.
- To change the set, edit `scripts/data/fa-county-set.txt` and run `scripts/meck-fa-from-theme.py`.

## 1.2.0 – Dec. 30, 2026

- **Regular is gone.** The Regular font (358 KB) is no longer shipped or offered. Every icon saved in Regular is drawn in Solid; nothing has to be saved again. An icon picker that opens on one shows Solid, and an allowed list that still names Regular means Solid.

## 1.1.0

- **County icons.** The county's own icons from its Font Awesome Kit (Gazebo, Indoor Pavilion, Playground, Skatepark, Swings) are now real font characters in the Solid, Regular and Duotone styles, picked like any other icon. They are built by `scripts/meck-fa-from-theme.py` (with `scripts/meck_fa_custom.py`) from the shapes in `scripts/data/fa-custom-icons.txt` into small WOFF fonts, added to each style's font name with `unicode-range` U+E9C0 to U+E9C4. Every site may use them whatever the allowed list says (`Catalog::county()`); the Allowed icons page lists them.
- **Duotone (Pro).** Font Awesome 7 Duotone is shipped. Its secondary layer is the same character in stylistic set 1 (`ss01`), so the catalog marks the style `"layer": "ss01"` and `Icon::markup()` draws one character with class `meck-fa__s--ss01`; Font Awesome 6 files still use the doubled-character ligature. The picker preview adds or removes the layer when the style changes. 229 Pro icons (letters, digits, simple arrows) have no duotone shape and are left out of that style (`scripts/data/fa-no-duotone.txt`).
- Duotone is not on the starter list; www's administrators add the style to the allowed list when they want it.
- Module only: no config, no update hook.

## 1.0.5

- The allowed icon list comes from the **Meck regions parent site**, the same source as menus, Meck Colors, Typography, Tabs, Buttons and section spacing. The parent site publishes it; every other site follows it. Meck Tabs' allowed components follow the same parent (they use this module's source). `$settings['meck_fontawesome_source_url']` and `$settings['meck_fontawesome_role']` still win; this module's own `source_url` is only used where meck_regions is not installed.

## 1.0.4 (Nov 17, 2026)
- Load more now announces how many icons loaded, in the same single polite
  status region as the count: "240 more icons loaded. Showing 480 of 1,895."
  (singular "1 more icon loaded."; numbers in the page language format). A
  search or filter change says "Showing 240 of 765 icons." Before, only
  "Showing 480 of 1895 icons" was announced (Mike, Nov 17, 2026 10:38 AM ET).
- Focus moves to the first newly loaded icon BEFORE the status text changes,
  on every press including the last (button hidden), and after a search or
  filter reset, so keyboard users never Tab through the earlier ~240 icons.
- No second live region and no Drupal.announce(), so nothing is announced
  twice. The pending-changes status region is not touched by Load more.
- Module only: no config, no update hook. Upgrade from 1.0.2 or 1.0.3.
- FA push/PR HELD.

## 1.0.3 (Nov 17, 2026)
- On the www Font Awesome admin page, "Load more icons" appends the next 240
  icons until the full set is shown; a visible polite live count says "Showing
  X of N icons". The button hides when all matches are shown. It is a native
  button (Enter/Space), at least 44px tall, with visible Meck-blue focus.
- After loading, focus moves to the first newly added icon (including the final
  batch, when the button hides). Existing tiles are kept in place.
- Search, style filter and list filter (all / on the list / not on the list)
  run across the full catalog before pagination; changing one resets to the
  first 240 matches. The style filter only changes browsing, not the styles
  sites may use (the checkboxes still control those).
- Shared dialog and Brands/android fixes from 1.0.2 unchanged. No config/data
  change or update hook. FA push/PR HELD until Mike says otherwise.

## 1.0.2 (Nov 16, 2026)
- Icon picker in the shared picker dialog (meck_colors 1.1.2,
  `meck_colors/picker_dialog`), the same as the color picker: the form shows
  the current icon and a "Choose…" button; the dialog has a labelled
  "Search icons" box (16px text, so iPhone does not zoom), the style choice,
  a roomy grid (tiles at least 6.5rem; the name is below the glyph and never
  over the tile border, also under Gin Layout Builder) and "No icon". X,
  Save, Cancel and Esc; X/Cancel/Esc put back the icon and the style.
- Fix (Mike: "android" did not show up): a Brands icon added on the www
  admin page.
  - The box of names was split on every space, so a name copied from
    fontawesome.com ("fa-brands fa-android", "fab fa-android" or
    `<i class="fa-brands fa-android"></i>`) became the "names" brands/fab/
    `<i`, the form refused them ("Not Font Awesome icon names…") and nothing
    was saved. Each line is now cleaned as a whole (`parseNames()`).
  - A pick under "Add or remove icons" now shows at once in "Icons sites may
    use" (marked "not saved yet") with a reminder to press Save; before, only
    the text box changed, so the list looked as if the icon had not been
    added.
  - An icon that is in no ticked style (android is only in Brands, and
    Brands is not ticked by default) is saved but no picker can offer it.
    The page now says so before and after saving ("tick Brands"), and the
    tile is marked "not offered".
  - In the picker, a search also finds allowed icons that are only in
    another allowed style (marked with the style); picking one switches the
    style to it.
- Fix: in the Layout Builder tray without Gin Layout Builder, core's tray
  reset (`all: revert` under `#drupal-off-canvas-wrapper`) dropped the icon
  font, so tiles showed empty boxes. The webfont rules also apply inside
  the tray (fa-build.php writes them).
- Tests: kernel `testBrandsIcon`, unit `parseNames()` cases, box e2e
  (admin add + paste + picker on iPhone WebKit).
- Requires meck_colors 1.1.2. No config, schema or update hook change.
  Install: replace the folder, `drush cr`.

## 1.0.1 (Nov 16, 2026)
- New: on Acquia Dev only (`AH_SITE_ENVIRONMENT` dev / 01dev), the feed path
  `/meck-fontawesome/allowed.json` is added to Shield's excluded paths by a config override,
  merged with the paths already there. No change on Test, Prod, the IDE or without Shield;
  stored config is never changed.
- Docs: `source_hosts` ships empty; www.mecknc.gov is the only www address.

## 1.0.0 (Nov 16, 2026)
- New: self-hosted Font Awesome webfont (Free 6.7.2 stand-in; Pro drops in with fa-build.php),
  loaded only on pages that show an icon, font-display: swap, CLS 0.
- New: Appearance > Font Awesome icons: allowed styles and icons, editable on www only,
  read-only elsewhere with "Check www now".
- New: public read-only feed `/meck-fontawesome/allowed.json` on www; other sites read it live
  (10-minute cache, last good copy kept). The list lives in State, never config, so config
  imports leave it alone. No key, token or credential.
- New: visual icon picker element `meck_fa_icon_picker` used by CTA cards, Icon card and
  Meck Tabbed 1.1.0.
- New: `Usage` helper for component update hooks (Block layout + Layout Builder, current
  revisions, no new revisions).
- How-to video (mp4 + captions + transcript) in `howto/`, served by the site.
