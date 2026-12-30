# Font Awesome icons (meck_fontawesome) 1.0.2

Self-hosted Font Awesome webfont, a site-wide allowed-icon list managed on www, and the visual
icon picker used by Meck components (CTA cards, Icon card, Meck Tabbed). No kit, no CDN, no
API key, token or cross-site credential anywhere.

Requires: Drupal 10.3+ or 11, **meck_component_base 1.4.2+**, **meck_colors 1.0.2+**.

## What it does
- **Webfont, self-hosted.** The font files, licence and icon catalog are in `fontawesome/`;
  `css/meck-fa-fonts.css` has one `@font-face` per style with `font-display: swap`. The
  library `meck_fontawesome/webfont` is attached only when an icon renders, so pages without
  icons load nothing. Icons are a fixed 1.25em x 1em box (`aria-hidden`), so CLS stays 0
  while the font loads. Duotone draws two layers.
- **Admin page** (Appearance > Font Awesome icons, `/admin/appearance/meck-fontawesome`,
  permissions "Choose allowed Font Awesome styles and icons" + "Administer blocks"): every shipped style with
  its icon count, the allowed styles (checkboxes) and allowed icons (search all icons, press
  to add or remove). Editable on www only; read-only on every other site, with "Check www now".
- **Icon picker** (`#type => 'meck_fa_icon_picker'`, value `['icon' => name, 'style' => key]`):
  the form shows the current icon and a "Choose…" button; the dialog (the shared
  `meck_colors/picker_dialog`, the same as the color picker, 1.0.2) has a "Search icons" box,
  the style radios, a grid of glyph tiles and "No icon", with X, Save and Cancel. It offers only
  allowed icons in allowed styles (plus the saved icon, so nothing is lost); a search also finds
  allowed icons in another allowed style and picking one switches the style. Without JavaScript
  it is plain radios.
- **Brands icons** (android, github…): tick **Brands** under "Styles sites may use" as well as
  adding the icon, or pickers cannot offer it; the page warns when an icon is in no ticked style.
  Names can be typed or pasted as fontawesome.com shows them (`fa-brands fa-android`,
  `<i class="fa-brands fa-android"></i>`), one per line.

## The allowed list: www is the single source of truth
- **Where it is stored:** State, never config. On www: `meck_fontawesome.allowed`. On other
  sites: `meck_fontawesome.remote` (last good copy) + `meck_fontawesome.remote_status`.
  It is not in `config/default`, so `drush cim` / Site Factory config imports never touch it
  (tested: the list is identical before and after cim on www and on other sites).
- **How it travels:** www serves it at `/meck-fontawesome/allowed.json`, a public, anonymous,
  read-only JSON feed (`{"format":"meck_fontawesome.allowed/1","updated":...,"styles":[...],
  "icons":[...]}`), names only. Every other site reads it **live**: on cron and whenever a
  picker or the admin page is built, when its copy is older than `cache_ttl` (600 s = 10 min).
  If www cannot be read, the last good list is kept (and a status warning shows). Until a site
  has a list, the County icon set (201 icons, Solid; `scripts/data/fa-county-set.txt`) is used. Other sites answer the feed
  URL with 404, so nobody passes on a copy.
- **No key:** the feed is public data (style and icon names). Nothing is created, stored or
  sent: no API key, token, shared secret or cross-site account.
- **Fetch safety:** https only (http only with the box-only setting below), no redirects,
  3 s connect / 5 s total timeout, JSON content type, 1 MB max, strict validation (a feed with
  any bad entry is rejected whole; the last good list stays).

## How a site knows it is www
1. `$settings['meck_fontawesome_role'] = 'source';` (or `'subscriber'`) in settings.php
   forces the role (optional; no secret).
2. Otherwise: the request host equals the host of `source_url` (config
   `meck_fontawesome.settings`, shipped as `https://www.mecknc.gov`) or one of `source_hosts`.
   `source_hosts` ships **empty**: www.mecknc.gov is the county's only www address (confirmed
   Nov 16, 2026). Everything else is a subscriber and reads https://www.mecknc.gov.
3. `$settings['meck_fontawesome_source_url']` overrides the URL per environment (for example
   a Dev site reading Dev www). `$settings['meck_fontawesome_allow_http']` is for the box only.

The shipped config (`meck_fontawesome.settings`: `source_url`, `source_hosts`, `cache_ttl`)
belongs in each site's config/default (simple config, no uuid). It holds no list.

## Shield on Dev
Shield (drupal/shield 8.x-1.x, HTTP auth) protects Dev, and would block anonymous reads of the
feed. The module ships a config override (`ShieldDevExclusion`, service
`meck_fontawesome.shield_dev_exclusion`) that, **on Acquia Dev only**, adds
`/meck-fontawesome/allowed.json` to Shield's excluded paths:
- Dev means `AH_SITE_ENVIRONMENT` is `dev` (Acquia Cloud) or `01dev` (Site Factory; also
  `02dev` and so on). Test, Prod (`01test`, `01live`, `test`, `prod`, `live`), the IDE (`ide`)
  and anywhere without that variable: no change at all.
- It **adds** the path to Shield's existing `paths` list (`method` 0 = exclude); the paths
  already there stay, in the site's own line separator. If the path is already listed, or
  Shield is set to "include" paths (`method` 1, only listed paths are shielded), it does nothing.
- No Shield installed: nothing happens.
- Runtime only: stored config, config export/import and Shield's settings form are not
  changed, so there is no config drift and nothing to deploy by hand. The rest of Dev stays
  behind Shield.
- Tested with Shield 8.x-1.8 (the county's version) on Drupal 10 and 11.

## Pro or Free
The box build ships **Font Awesome Free 6.7.2** as a stand-in. To swap in Pro (licensed files
supplied by the county, never downloaded by a bot):
1. Unzip the Pro "for the web" zip somewhere outside the repo.
2. `php fa-build.php <unzipped dir> <this module dir>` (the box build step) rewrites
   `fontawesome/` (woff2 files, LICENSE.txt, catalog.json, index.json) and
   `css/meck-fa-fonts.css`. Pro styles (Light, Thin, Duotone, Sharp...) then show on the
   admin page; tick the ones sites may use on www.
3. Clear caches. Saved icons keep their names; a style the files lack is drawn in Solid.

**Now Pro (Nov. 28, 2026):** the module ships Font Awesome **Pro 7.3.1** (Solid, Regular,
Light, Thin, Duotone, Brands; 5,406 icons), copied from the meck theme's own build of the
county's licensed Pro package by `python3 scripts/meck-fa-from-theme.py` (no zip or download
needed; re-run it after the theme's Font Awesome is updated). Every Free 6.7.2 icon name is
still there. On www, tick the new styles (Light, Thin, Duotone) on the admin page if sites
may use them.

## County icons (from the Font Awesome Kit)
The county's own icons, uploaded to its Font Awesome Kit (MeckNC.gov), are drawn as font
characters in the Solid, Regular and Duotone styles, so editors pick them like any other icon,
and every site may use them whatever the allowed list says. The sites do not load the Kit, so
an icon added or changed in the Kit is brought in by hand:

1. Copy each icon's SVG shapes into `scripts/data/fa-custom-icons.txt` (one line per icon and
   style: `name-style#viewBox#paths`; see `scripts/meck_fa_custom.py`).
2. Run `python3 scripts/meck-fa-from-theme.py`. It builds `fa-custom-{solid,duotone}.woff`
   and adds the icons to the catalog (code points from U+E9C0, in name order).
3. Commit and deploy; clear caches.

## Updates from component 1.0.0
CTA cards, Icon card and Meck Tabbed 1.1.0 each have an update hook that turns this module on
and walks every saved block (Block layout, Layout Builder defaults and overrides, current
revisions only, no new revisions). Icon names and styles are kept; Meck Tabbed maps its 16
built-in ids to Font Awesome names and keeps the old id in `icon_legacy`. On www, icons in use
are added to the allowed list so none falls off.

## How-to video
`howto/meck_fontawesome.mp4` (captions `.vtt`, transcript `.txt`), served by the site, on the
admin page's "Watch how to update this component" button.

## Accessibility
Icons are decorative (`aria-hidden`), use the text color and follow forced colors. The picker
and admin page pass axe (WCAG 2.2 AA rules) on Claro, Olivero and the meck theme; tiles are
radios or buttons with visible focus and 24px targets. UI colors are MeckNC Colors palette
tokens only.

## 1.0.3: browse the full catalog
On the www admin page, the first 240 icons are shown. **Load more icons** adds
240 more each time (no replacement of the old tiles); it hides once all matching
icons are shown. The visible count "Showing X of N icons" is a polite, atomic
live region. Focus moves to the first newly added icon, including the final
batch, so it never falls off a hidden button. The button supports native
Enter/Space and has a 44px minimum target and visible Meck-blue focus.

Search (name, label or search words), **Filter by style** and **Filter by list**
(all / on the list / not on the list) work on the full catalog, not just the
rendered tiles. Changing any resets to the first 240 matching results. Filters
combine. A pick stays visible and pressed until a search/filter change (even
under "Not on the list"), so focus is not lost; the next filter applies to the
current list. The browsing style filter does not change the allowed-style
checkboxes. Existing Save, Cancel, X, Esc and Brands/android behavior is unchanged.

## 1.0.4: what Load more announces
The count line above the tiles is the only live region of the browse box
(role=status, aria-live=polite, aria-atomic). After **Load more icons**, focus
moves to the first newly loaded icon first, then the line changes to "240 more
icons loaded. Showing 480 of 1,895." (last press: "215 more icons loaded.
Showing 1,895 of 1,895." and the button hides). A search or filter change
resets to "Showing 240 of N icons." Keyboard users continue from the first new
icon; they never Tab through the earlier tiles again.

Release 1.0.3: module only (no config patch or update hook). Install after the
picker-fixes line (meck_fontawesome 1.0.2 and meck_colors 1.1.2). No dependency on
Datum phase 1 (queue line 14) or Meck Accordion (line 16 and its replacement).
**FA push/PR HELD**: v2 must not open or push anything for FA until told.
