# Changelog

## 1.1.6 – Dec. 17, 2026

- Drupal Canvas can offer this block (its settings are fully described). No change to pages.

## 1.1.5 – Dec. 14, 2026

- On ordinary pages ("Only on page not found") the empty block is cacheable. Its max-age 0
  made every page with the block uncacheable for visitors once Cache Control Override was
  installed. 404 pages and editor previews are unchanged.

## 1.1.4 – Nov. 30, 2026

- The 404 page's search box shows search suggestions as you type, like the
  header, menu, hero and results-page search boxes. It uses Search
  suggest's combobox when that module is installed and connected; without
  it the box works as before.
- Tests: version check reads 1.1.4.

## 1.1.3 – Nov. 23, 2026

The theme-region block no longer previews on every Layout Builder editor page. It still appears on real 404s and when viewing or editing the layout of the site’s 404 page.

## 1.1.2 – Nov. 15, 2026

Muted gray (Mike approved; brief drewb-muted-gray-29-modules, Jarvis 9:17 PM ET).

- Muted text uses MeckNC Colors County 2020 Dark Grey #5d594d instead of the off-palette
  #565c65 (root `--meck-block-muted` reset and `var(--meck-block-muted, …)` fallbacks).
  7.0:1 on white (was 6.7:1); #5d594d is darker, so every light background gains contrast.
  Muted text on the 7 mid-tone tints keeps #3d4551 from meck_component_base.
- Unchanged on purpose: the 2px search and comment field borders stay #565c65 (not muted text).
- No update hook, no config change. Install: replace the module folder, then `drush cr`.

## 1.1.1 – Nov. 15, 2026

Hardcoded gray text now uses --meck-block-muted.

- Tints follow-up 2 (Checker, 2:35 PM ET): the character-counter text that was a literal #4a4a4a now uses
  var(--meck-block-muted, #565c65) (or the component muted variable that
  already points at it), so it reaches 4.5:1 on the 7 mid-tone tint
  backgrounds. Borders and backgrounds are unchanged.
- Requires `meck_component_base (>=1.5.1)`.
- Install: replace the module folder, then `drush updb -y` and `drush cr`.
  No update hook, no config change; saved blocks render as before.

## 1.1.0 – Nov. 15, 2026

Theme-independent colors and type.

- Heading highlight picker keeps palette refs from any visible group instead
  of dropping them; the heading prints one inline --meck-block-highlight.
- The root .mnf resets the block roles; the default purple (link hover,
  warning icon) follows a .meck-colors--{group} section. Focus outlines are
  unchanged.
- Requires `meck_component_base (>=1.5.0)`. Install: replace the module
  folder, then `drush updb -y` and `drush cr`. No update hook, no config
  change; saved blocks render as before.

## 1.0.7 – Nov. 14, 2026

- Widget settings **Heading highlight** and **Button color** use the MeckNC
  Colors swatch picker; saved palette refs are stored as theme names. The
  private `ButtonStyles` extends the shared one. Saved values stay theme
  class names, so the markup is unchanged.
- County 2020 colors in the CSS are written as `var(--meck-county-2020-*,
  #hex)`, so a color changed on the MeckNC Colors page reaches this
  component; the fallback hex keeps today's look when the token CSS is
  missing.
- Update `meck_not_found_feedback_update_10002` turns on MeckNC Colors.
  Requires `meck_component_base (>=1.4.2)` and `meck_colors (>=1.0.2)`.

## 1.0.6 – Nov. 13, 2026

- **Watch how to update this component.** The Layout Builder configure form
  now calls `HowtoVideo::addToForm()`, so a **Watch how to update this
  component** button sits at the top of the form (above Title). It opens the
  shared accessible player from `meck_component_base` (captions on by
  default, transcript, Close and Esc). The button is a plain
  `type="button"`: it never submits, rebuilds or autosaves the form and
  stores no config.
- Ships the how-to video in this module: `howto/meck_not_found_feedback.mp4` (1:54),
  `howto/meck_not_found_feedback.vtt` captions and `howto/meck_not_found_feedback.txt` transcript.
- No stored data or config changes; no update hook. Still depends on
  `meck_component_base` (heading library rules unchanged).

## 1.0.5 – Nov. 12, 2026

- Headings use the shared `HeadingSettingsTrait` and `meck_component_base/heading` library from `meck_component_base`. This module's own trait, `heading` library and `css/heading.css` are removed. Saved settings use the same keys and values.
- Heading fields use the shared labels: Title (optional), Heading level, Display heading style, Highlight, Text align center. Button color help no longer mentions contrast ratios.
- The search settings are in a closed "Advanced: search box" group.
- Block Title is relabelled "Admin label (editors only)"; the core "Display title" checkbox is hidden.
- Update hook `meck_not_found_feedback_update_10001` installs `meck_component_base` on sites that do not have it yet.
- Depends on `meck_component_base:meck_component_base (>=1.3.0)`.

## 1.0.4 (Oct. 29, 2026)

- Dates now follow AP Style, the county standard for all public dates:
  Jan., Feb., Aug., Sept., Oct., Nov. and Dec. are abbreviated with a day;
  March, April, May, June and July are always spelled out; no ordinals;
  weekdays spelled out; the year is always shown (public record).
  Applies to the staff report (first/last seen, comment dates).
  CSV exports keep machine-readable Y-m-d H:i.
- New `src/ApDate.php` helper (copied into this module, no dependency on any
  other module). `<time datetime>` attributes stay machine-readable ISO.
- No update hook and no stored data changes.

## 1.0.3 (Oct. 25, 2026)
- **Mobile search field:** on phones the search field looked cut off on the right. Cause: the mecknc.gov (USWDS) theme styles every search box as a field with the button attached on its right — `.usa-search__input, [type=search] { border-right: none; border-top-right-radius: 0; border-bottom-right-radius: 0; float: left; height: 2rem; padding-top: 0; padding-bottom: 0 }` — and that rule loads after the module CSS. Below 768 px our Search button sits under the field, so the field was left with no right border. The field, its row, the comment box and the popular links now use stronger selectors (`box-sizing: border-box; width: 100%; max-width: 100%; min-width: 0`, full 2 px border, no float, auto height, 16 px+ text so iOS Safari does not zoom), so they fit the card at 320–430 px and on desktop whatever the theme sets for width, max-width, padding, box-sizing, float or `size`.
- **Comment box:** the same hardening stops USWDS-style field rules (fixed width, content-box padding) from pushing the comment box past the card.
- **“You tried to open”:** long addresses wrap only where needed instead of breaking mid-word.
- **Site search parity:** the search form matches the mecknc.gov header search: `GET /search`, field `keyword`, `maxlength="128"`, `size="30"`, `accept-charset="UTF-8"` (plus `enterkeyhint="search"`). The search page and field name stay configurable in the block (defaults `/search` and `keyword`).
- No configuration or database schema change, no update hook. Run `drush cr` after deploying.

## 1.0.2 (Oct. 25, 2026)
- **Comment box always shown on real 404s.** In 1.0.1 the “What were you looking for?” box only appeared after the browser hit call returned a token. It stayed hidden when (a) the hourly hit flood limit was reached, which is common when all visitors reach Drupal from one proxy/load-balancer IP and many 404s were opened during testing, or (b) the site sends `Referrer-Policy: origin`/`strict-origin`, so the hit call was refused with HTTP 400. The box now shows straight away on every real 404, including repeat visits and signed-in admins.
- **Comment fallback:** if no comment token is available (flood limit, failed or blocked hit call, token older than one hour), the note is sent with the page address instead. The server checks it against the page the request came from, confirms the matching server-logged hit from the last 2 minutes or records a new one, and saves the note. The comment flood limit still applies, ignored addresses and bots are still refused, and a note for a different address than the current page is refused.
- **Referrer-Policy:** a same-origin Referer reduced to the site root (`origin`/`strict-origin`) is accepted for the hit and comment calls.
- **Admin note:** the block now varies by `user.permissions`, so the “Preview: visitors see this on broken links.” note is shown to admins and never to visitors, whatever was rendered first. The note needs a signed-in user with *Administer 404 feedback*.
- No configuration or database schema change, no update hook. Run `drush cr` after deploying.

## 1.0.1 (Oct. 25, 2026)
- **Layout:** the block is now a self-contained, centered card like the approved mockup (white, max 860 px, 32 px padding, 0.5 rem radius, shadow); the comment card spans the full block width; popular links in a 3-column grid. Centered in any container, including full-width Layout Builder sections.
- **Preview:** opening the 404 node directly (HTTP 200) shows a preview with “You tried to open: /example-old-page” instead of an empty page. Admins (*Administer 404 feedback*) see “Preview: visitors see this on broken links.” Nothing is logged or sent in preview; the thank-you says so.
- **Search label:** new “Search label” block setting (plain text, default “Search this site”). Replaces the old “Search *site host*” default; existing blocks with no label get the new default.
- **Page feedback:** “Was this page helpful?” (`meck_page_feedback`) is hidden on 404 responses and on the site 404 node (automatic, Block Layout and Layout Builder placements), without changes to `meck_page_feedback`.
- No configuration schema change, no update hook. Run `drush cr` after deploying (new service and event subscriber).

## 1.0.0 (Oct. 24, 2026)
First release.
- **Block:** “Page not found” (SDC `not-found`, category *Mecklenburg Components*): heading H1–H6 (default H2), display style, highlight, center, button color; intro, “You tried to open” line, search box, up to 8 reorderable popular links, optional 500-character comment with counter, personal-information warning and Contact us link; focused, announced thank-you.
- **Logging:** HTTP middleware outside the page cache logs every 404 page view (path + query without tracking parameters, referrer type internal/external/none, timestamp). No IP, user ID or cookies. Signed `Server-Timing` marker and comment token tie a comment to its hit; browser fallback for CDN-cached 404s. Asset 404s, ignore patterns and bots are skipped. Flood limits.
- **Report:** Reports → Broken links, with KPIs, filters, grouped table, CSV export, detail page (referrers, comments, CSV, Mark as fixed, Ignore), Edit page links, and Create redirect when the Redirect module is enabled.
- **Settings:** `/admin/config/content/404-feedback` — comment box, show path, retention (180 days), ignore list, skip bots, weekly summary email, internal domains, contact link, flood limit.
- **Cron:** retention purge and weekly summary email.
- **Drush:** `meck-404:stats`, `meck-404:purge`.
- **Permissions:** *view 404 feedback*, *administer 404 feedback*.
