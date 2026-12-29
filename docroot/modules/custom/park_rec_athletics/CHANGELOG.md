# Changelog

## 1.5.4 – Dec. 29, 2026

- Bracket rows on the admin page keep their padding, so the time is clear of the border.
- Rainout or change lists every coming day, and says before the button that the website changes right away.
- Canceled games: marked beside the time, with "Put back on or move" instead of a score button.
- Links on a form with unsaved work ask first, with "Stay" picked. Game and score forms link back to the league.
- League tabs stay in view on phones. No update hook.

## 1.5.3 – Dec. 29, 2026

- Buttons of Athletics forms stay in the form (Gin's copy at the top trapped the Tab key).
- Leaving a form with unsaved work asks first; after a save the message has the focus.
- Start a season: the season, league name and days off follow the first day of games (`Season`).
- Public league page: next games and canceled games come before the standings.
- One name for each thing: Rainout or change, Playoffs, bracket, place. No update hook.

## 1.5.2 – Dec. 29, 2026

- Content Contributors run Athletics (Mike, Dec. 29): update 10005 gives the role "Administer
  leagues" and "Administer tournaments". Deleting a whole league or tournament also needs
  "Administer Park and Rec athletics", which only developers have.

## 1.4.0 – Dec. 8, 2026

- Scorekeeping uses the Content Contributor role (Mike, Dec. 8). The Parks & Rec scorekeeper role
  is removed: no longer installed or created by League Schedule, and update 10004 gives Content
  Contributor the league and tournament score permissions and deletes the old role. Each
  person's sport and age-group limits still apply.

## 1.3.4 – Nov. 15, 2026

Muted gray (Mike approved; brief drewb-muted-gray-29-modules, Jarvis 9:17 PM ET).

- Muted text uses MeckNC Colors County 2020 Dark Grey #5d594d instead of the off-palette
  #565c65 (root `--meck-block-muted` reset and `var(--meck-block-muted, …)` fallbacks).
  7.0:1 on white (was 6.7:1); #5d594d is darker, so every light background gains contrast.
  Muted text on the 7 mid-tone tints keeps #3d4551 from meck_component_base.
- league_schedule 1.3.3 (library `league` 1.3.3) and tournament_bracket 1.3.2 (library `bracket` 1.3.2).
- No update hook, no config change. Install: replace the module folder, then `drush cr`.

## 1.3.3 – Nov. 15, 2026

League schedule 1.3.2: no sideways scroll at 320px.

- League schedule standings: the scroll box (`.ls-scroll`) is now
  `position: relative`, so the visually hidden column names ("Wins",
  "Losses", "Games back", "First place") are clipped by it instead of being
  laid out past the screen edge (page 323px wide at 320px; node 533 sideways
  scroll). Nothing visible changes. New test StandingsScrollTest.
- With meck_component_base 1.5.4 the league schedule and tournament bracket
  blocks keep the theme's 1rem mobile gutter in a full-width section.
- Install: replace the module folder, then `drush updb -y` and `drush cr`.
  No update hook, no config change.

## 1.3.2 – Nov. 15, 2026

Hardcoded gray text now uses --meck-block-muted.

- Tints follow-up 2 (Checker, 2:35 PM ET): tournament bracket muted text (--tb-muted) that was a literal #4a4a4a now uses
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

- Tournament bracket: the accent picker stays closed to its own colors
  (meck_component_base 1.5.0 opens accents elsewhere); the default accent
  stays Poppy #EF3E3D and saved accents render as before.
- League schedule (.ls) and tournament bracket (.tb) roots reset the block
  roles; their default purple (Filter button outline, bracket headings,
  borders and buttons) follows a .meck-colors--{group} section. Accents are
  unchanged.
- Bracket body font reads --meck-font-lato (fallback Lato, same stack);
  schedule small text uses --meck-type-small-size (fallback .875rem).
- Requires `meck_component_base (>=1.5.0)`. Install: replace the module
  folder, then `drush updb -y` and `drush cr`. No update hook, no config
  change; saved blocks render as before.

## 1.2.8 – Nov. 15, 2026

- League schedule 1.2.6: the instance-id subscriber and block-build hook
  never fatal if `setInstanceId()` is missing on the loaded class (stale
  web PHP opcache). They guard with `method_exists` and also pass the
  Layout Builder component UUID (or block entity id) through a runtime
  `instance_id` configuration key that `build()` reads, falling back to
  `Html::getUniqueId()`. Unique per-instance ids and colors are unchanged.
  Tournament bracket unchanged (1.2.5). Restart PHP-FPM on the Cloud IDE
  (`acli ide:service-restart php`) after installing so opcache loads this
  class before the page is retested.


## 1.2.7 – Nov. 14, 2026

- League schedule 1.2.5: two league blocks with the same settings on one
  page no longer repeat HTML ids (section, title, caption, team filter,
  week panels). The id seed includes the Layout Builder component UUID or
  the block entity id, falling back to `Html::getUniqueId()`. Colors and
  tournament bracket (1.2.5) unchanged.

## 1.2.6 – Nov. 14, 2026

- League schedule 1.2.4: the **Show games** filter button is County 2020
  purple (`var(--meck-county-2020-purple, #211746)`, 15.38:1) instead of
  the meck theme's red outline button (#d93838, 4.29:1 on the filter panel
  #f7f7f8). Fixes axe color-contrast on league pages and the league block.
  CSS only. Tournament bracket unchanged (1.2.5).

## 1.2.5 – Nov. 14, 2026

- Park & Rec 1.2.5: `css/results.css` (6) and `css/settings.css` (1).
- League schedule 1.2.3: `css/admin.css` (7) and `css/league.css` (1,
  `--ls-accent`).
- Tournament bracket 1.2.5: `css/bracket.css` (1, fallback of
  `--tb-logo-blue`).
- County 2020 colors left as raw hex in the CSS are now written as
  `var(--meck-county-2020-*, #hex)` with the same hex as fallback, so the
  look is unchanged and a color changed on the MeckNC Colors page reaches
  them (Addendum 15).
- No PHP, config or update changes.

## 1.2.4 – Nov. 14, 2026

- Tournament bracket 1.2.4: County 2020 colors in the CSS are written as
  `var(--meck-county-2020-*, #hex)`, so a color changed on the MeckNC Colors
  page reaches this component; the fallback hex keeps today's look when the
  token CSS is missing.

## 1.2.3 – Nov. 14, 2026

- Tournament bracket 1.2.3: the accent color and heading highlight use
  the MeckNC Colors picker. Saved `poppy` / `teal` / `gold` / `purple` /
  `logo-blue` are changed to theme names (`primary-color-poppy-red`,
  `primary-color-teal`, `secondary-color-gold`, `primary-color-purple`,
  `secondary-color-logo-blue`) by
  `tournament_bracket_post_update_palette_colors`; the bracket still gets
  the same accent class. Update `tournament_bracket_update_10003` turns
  on MeckNC Colors. Requires `meck_component_base (>=1.4.2)` and
  `meck_colors (>=1.0.2)`. League schedule is unchanged (1.2.2).

## 1.2.2 – Nov. 13, 2026

- League schedule 1.2.2 and Tournament bracket 1.2.2: Watch how to update this component button wired and how-to videos added (`modules/league_schedule/howto/`, `modules/tournament_bracket/howto/`). The parent module has no Layout Builder block, so it has no video. No update hook.

## 1.2.1 – Nov. 12, 2026

- League schedule 1.2.1: "Title and intro" is the first group, with "Title (optional)" (empty: the league name) and Heading level. Saved keys are unchanged. Block Title is relabelled "Admin label (editors only)"; the core "Display title" checkbox is hidden. Update hook `league_schedule_update_10003` installs `meck_component_base` on sites without it.
- Tournament bracket 1.2.1: headings use the shared heading API in `meck_component_base` (shared `HeadingSettingsTrait` and `Heading`); the module's own trait, `heading_fallback` library and `css/heading-fallback.css` are removed. Settings use the six shared keys instead of the nested `heading` mapping. The form shows the shared "Title and intro" group (Title, Heading level, Display heading style with "Hidden (screen readers only)", Highlight, Text align center, No heading). An empty Title still shows the tournament name; "No heading" now always means no heading.
- Tournament bracket: the "Tournaments" admin link in the form opens in a new tab and says so, so unsaved Layout Builder work is not lost. Block Title is relabelled "Admin label (editors only)"; the core "Display title" checkbox is hidden.
- Update hooks: `tournament_bracket_update_10002` installs `meck_component_base`; `tournament_bracket_post_update_shared_heading_api` moves saved headings onto the shared keys with the same text, level, classes, highlight and alignment.
- Both submodules depend on `meck_component_base:meck_component_base (>=1.3.0)`.

## 1.2.0 (Nov. 1, 2026)

One folder, three modules. Park and Rec Athletics, League Schedule &
Standings and Tournament Bracket now ship together in one folder,
`park_rec_athletics`.

- League Schedule & Standings is now at
  `park_rec_athletics/modules/league_schedule` and Tournament Bracket at
  `park_rec_athletics/modules/tournament_bracket`. Both are submodules and
  depend on `park_rec_athletics:park_rec_athletics`.
- All three modules and their libraries are version 1.2.0. The new library
  version makes browsers load the CSS and JavaScript from the new location.
- All three keep the package "Mecklenburg Components", now written the same
  way in each .info.yml file. The Park and Rec Athletics description now
  names its two submodules. The League schedule and standings and
  Tournament Bracket blocks stay in the "Mecklenburg Components" category.
- Unchanged: machine names, database tables and schema versions,
  configuration, routes, permissions, the scorekeeper role, libraries,
  block plugin IDs and the `tournament_bracket:heading` component. There
  are no new update hooks and no data changes. The code already looked up
  module paths with Drupal's extension list, so no paths had to change.
- Help text fixes (wording only):
  - Athletics settings and Build schedule pointed to a "Setup" tab that no
    longer exists. They now name the Details tab, or the Teams tab for
    adding teams.
  - The Tournament Bracket help page now sends scorekeepers to Athletics >
    Schedules & results (not My tournaments) and names the block
    "Tournament Bracket", as it appears in Layout Builder.
  - The Park and Rec Athletics help page now lists regions, the sport on
    each age group, game lengths and Schedules & results.
- Docs: one README, this combined CHANGELOG, an updated SHARED-API.md and
  SCOREKEEPER-SETUP.md (moved here from tournament_bracket), and a docs/
  folder for the 1.1.0 upgrade notes and the WCAG reports.
- Upgrade: delete the three old folders, unzip the new folder into
  modules/custom, then run `drush updb -y && drush cr`. No uninstall is
  needed and all data is kept. See README.md.

## Earlier history

Before 1.2.0 the three modules shipped as separate folders with their own
version numbers.

## Park and Rec Athletics (park_rec_athletics)

### park_rec_athletics 1.1.1 (Oct. 30, 2026)

- Fixed: "Back to site" in the admin toolbar could lead to a "Page not found"
  page, such as /admin/athletics/settings/regions. Core's toolbar (and Gin)
  remembered a mistyped Athletics admin URL as the last public page, because
  error pages are not admin pages. Error pages at Athletics admin paths now
  count as admin pages, including a custom 404 or 403 page, so they are never
  remembered.
- New short URLs: /admin/athletics/settings goes to Athletics settings, and
  /admin/athletics/settings/regions goes to its Regions section. Both are
  permanent redirects and need the "administer park and rec athletics"
  permission. Any saved "Back to site" link to that address now works.
- New Sports field on age groups (field_pr_sport, more than one allowed), so
  you can put age groups under a sport, for example Soccer > Boys U11. It
  ships in config/optional and is added by update 10003. Existing age groups
  have no sport set, so they still work with every sport.
- Athletics settings has a new "Age groups by sport" table above Regions.
- Developers: AthleticsLists has sportsOfAgeGroup(), ageGroupFitsSport(),
  ageGroupOptions() and ageGroupsBySport().

### park_rec_athletics 1.1.0 (Oct. 30, 2026)

- One "Athletics" admin menu item (soccer ball icon) at /admin/athletics with
  four children: My Leagues, Schedules & results, Tournaments, Athletics
  settings. Each user sees only the children they have access to, so
  scorekeepers see only Schedules & results. The old "League games to score"
  (basketball) link and the old separate links are gone.
- New Schedules & results page (/admin/athletics/schedules-results). It
  defaults to today, has previous, today and next links, and lists only games
  the user can score. Each game has its own Save button. Modules add games
  through the new hook_park_rec_athletics_day_games($date, $account), which
  is documented in park_rec_athletics.api.php.
- Regions: a new "Regions" vocabulary (pr_region) and a Region field on
  facilities (field_pr_region). There is a new Regions section in Athletics
  settings for setting each facility's region. Leagues get their region
  from their facility. No new entity types.
- Update hook park_rec_athletics_update_10002 creates the vocabulary and the
  field on existing sites. The config ships in config/optional and is
  imported by the update hook. Regions start empty.

### park_rec_athletics 1.0.3 (Oct. 27, 2026)

- Settings, Sports section: new "Sports: game length" table to set a game
  length in minutes for each sport, plus a site default (60). Used by
  league_schedule 1.0.3 to find overlapping games on a court.
- New API: AthleticsLists::gameLength($sportTid) returns the sport's length,
  else the site default, else 60.
- Update hook park_rec_athletics_update_10001 adds default_game_length (60) and
  sport_game_lengths to existing settings. Run drush updb, then clear caches.

### park_rec_athletics 1.0.2 (Oct. 27, 2026)

- Soccer ball admin menu icon for league_schedule 1.0.2's new top-level
  "League games to score" link (Gin, core Toolbar with Claro, core
  Navigation).
- SHARED-API.md: `$keep` in `options()` and `courts()` is per list; pass only
  the terms that belong in that list. The API itself is unchanged.
- toolbar_icons library version 1.0.2 (cache bust). No update hook: clear
  caches.

### park_rec_athletics 1.0.1 (Oct. 27, 2026)

- Sport icons for the Park and Rec admin menu links, in place of the plain
  square Gin shows when a link has no icon. Basketball: My tournaments,
  Tournaments, Parks & Rec scorekeepers, Park and Rec Athletics Settings.
  Soccer ball: Today's games, Leagues.
- Works with Gin (classic, vertical, horizontal and new navigation), core
  Toolbar with Claro, and the core Navigation module. Icons follow the admin
  theme's icon color.
- New library `park_rec_athletics/toolbar_icons`, attached by
  `hook_page_attachments()` for people with "access toolbar" or
  "access navigation". No database update; clear caches after upload.

### park_rec_athletics 1.0.0 (Oct. 27, 2026)

First release.

## League Schedule & Standings (league_schedule)

### league_schedule 1.1.3 (Nov. 1, 2026)

- Every week in the public schedule now works the same way. Each week title
  is a heading with a button inside it that opens or closes the week, with
  an arrow (Font Awesome chevron-down, SVG fallback) that points right when
  closed and down when open. All week titles are the same size.
- Past weeks start closed and show "Results, N games". This week and
  upcoming weeks start open. "This week" badge kept.
- Day headings are always one level below the week heading.
- Choosing a team in "Show games for" opens any closed week that has that
  team's games. Pages loaded with ?ls_team= keep every week open.
- Without JavaScript the titles stay plain headings and every week is open.
  Print shows every week.
- The Map link no longer prints its own external-link icon; the meck theme
  adds one to new-tab links. The hidden "(opens in a new tab)" text stays.
  The unused "external" icon was removed from Icons.php.
- Template, CSS and JavaScript only: clear caches. No database update.

### league_schedule 1.1.2 (Oct. 30, 2026)

- Fixed: the "Age group list updated" message counted the empty "- Select -"
  choice, so it said one more age group than the list has.

### league_schedule 1.1.1 (Oct. 30, 2026)

- The league form's Age group list shows only the age groups for the chosen
  sport, plus age groups with no sport set. It updates right away when you
  change the sport. Screen readers hear "Age group list updated" with the
  count, and focus stays on Sport.
- The server now checks the pair. Saving an age group that is not set up for
  the sport shows a plain message that says how to fix it.
- A league's current age group stays in the list and saves as is while its
  sport is unchanged, even if the age group is not set up for that sport.
  Change the sport, and you need to choose an age group listed for it.
- Needs park_rec_athletics 1.1.1.

### league_schedule 1.1.0 (Oct. 30, 2026)

- The league list is now "My Leagues", with Active and Archived tabs. You can
  filter by sport, age group, region and season. Each league has Details,
  Schedule, Archive or Restore, and Delete actions.
- League tabs are now Details, Teams, Schedule, Tournaments and Change log.
  - Region shows read-only on Details and comes from the facility.
  - The new Teams tab (/admin/content/leagues/{league}/teams) saves teams
    only.
  - The new Tournaments tab lists the league's tournaments.
  - Old routes still work, so links and blocks don't break.
- Archive and Restore:
  - Archive (/admin/content/leagues/{league}/archive) hides a league and its
    tournaments from all public output: the league page (403 for
    anonymous users), blocks and term pages. Data is kept.
  - Editors can still see archived leagues, with an "Archived" notice.
  - Restore puts back the prior status, and the league's tournaments
    return with it.
- The old Scores page (/admin/content/leagues/scores) permanently redirects
  to Schedules & results and keeps ?date. The league score form works
  inline there.
- Scorekeepers no longer see the My Leagues list. They score from Schedules
  & results.
- Update hook league_schedule_update_10002 adds the archived columns and
  maps the old "archived" status to "completed" (see docs/UPGRADE-1.1.0.md).

### league_schedule 1.0.4 (Oct. 29, 2026)

- Dates now follow AP Style, the county standard for all public dates:
  Jan., Feb., Aug., Sept., Oct., Nov. and Dec. are abbreviated with a day;
  March, April, May, June and July are always spelled out; no ordinals;
  weekdays spelled out; the year is always shown (public record).
- Times follow AP Style: "9 a.m.", "4:30 p.m.", "noon", "midnight", and
  ranges as "9 a.m. to 5 p.m.".
  Day headings read "Saturday, Nov. 7, 2026", week ranges "Oct. 5 to 11,
  2026", times "6:30 p.m.", and "Updated 4:30 p.m. Oct. 29, 2026".
  Help text on the schedule builder and game form now shows AP examples
  ("6 p.m. or 6:30 p.m.", "Moved from Nov. 3, 2026 (rain)"); start times
  can be typed as "6 p.m.", "6:30 p.m.", "noon" or the older "6:00 PM".
- New `src/ApDate.php` helper (copied into this module, no dependency on any
  other module). `<time datetime>` attributes stay machine-readable ISO.
- No update hook and no stored data changes.

### league_schedule 1.0.3 (Oct. 27, 2026)

- Game length: leagues have a new "Game length (minutes)" setting on the Setup
  tab (5 to 720). New leagues fill it from the sport's default in Park and Rec
  Athletics settings; leave it empty to keep following the sport. With nothing
  set anywhere, games are treated as 60 minutes.
- Court conflicts now catch overlapping games, not just identical start times.
  An 18:00 game and an 18:30 game on the same court are flagged; back-to-back
  games are not. A booking on a whole facility clashes with every court in it.
  Games from other leagues on the same court are checked too. Warnings are
  plain text and name both games and their times.
- Build schedule places games so they do not overlap on a court.
- Needs park_rec_athletics 1.0.3 (sport game lengths).
- Update hook league_schedule_update_10001 adds the game_length column. Run
  database updates (drush updb), then clear caches.

### league_schedule 1.0.2 (Oct. 27, 2026)

- Setup tab, editing an existing league: each saved court is listed once,
  under the facility it belongs to. Before, every saved court was passed as a
  "keep" term to every facility lookup, so saved courts showed up as extra
  facility groups and were repeated under every facility (for example Court A
  under Freedom Park). Saved courts are now grouped by their parent facility
  first. A "whole facility" choice saved before the facility got courts is
  still listed, labeled "(whole facility)".
- New top-level admin menu link "League games to score"
  (/admin/content/leagues/scores), next to "My tournaments" and "Today's
  games". Shown to people with "Manage league scores" or "Administer leagues".
  Its soccer ball icon comes from park_rec_athletics 1.0.2 (with 1.0.1 or
  older the link works but Gin shows its plain square).
- No update hook: clear caches after updating (menu links are read from
  league_schedule.links.menu.yml on cache rebuild).

### league_schedule 1.0.1 (Oct. 27, 2026)

- Schedule, standings, soccer and Layout Builder block now draw their own
  padded card (white, 12px corners, same shadow as the bracket card): 1.5rem
  inside on desktop, 1rem at phone widths. Nothing touches the edges, even in
  theme containers with 0 padding.
- Team filter sits in a padded soft panel; select and button no longer run
  edge to edge.
- Week panels, past-week summaries, open past weeks and game cards get more
  inner padding and spacing (game cards 1rem, 0.75rem gap).
- Location pin stays beside the court name (theme svg/icon styles no longer
  push it onto its own line). Public CSS is scoped under `.ls` so theme
  element styles do not leak in.
- Term page league lists use the same card.
- /admin/content/leagues: the top links are a spaced row of 44px link
  buttons instead of a tight bulleted list.
- Days inside an opened past week use the week heading level, so headings
  no longer skip a level (axe heading-order).
- No update hook needed (CSS and template only). Library versions bumped to
  1.0.1 to bust caches; clear caches after updating.

### league_schedule 1.0.0 (Oct. 27, 2026)

- First release: leagues, teams, automatic round robin and manual schedules with
  conflict checks and skip dates, scorekeeper score entry with sport and age
  group limits, score corrections, change log.
- Standings: games back (ties count half a win and half a loss) or points
  (3/1/0), tiebreak choice, per-league ties setting, sport defaults.
- Public league page with week cards, team filter (works without JavaScript)
  and "Updated" line.
- Layout Builder block in "Mecklenburg Components".
- League lists on sport, age group, season and facility term pages.
- Seed a Tournament Bracket tournament from standings (admins only, until a
  tournament game has a score).

## Tournament Bracket (tournament_bracket)

### tournament_bracket 1.1.2 (Nov. 1, 2026)

- The Directions button and the facility links no longer print their own
  external-link icon. The meck theme already adds one to links that open in
  a new tab, so pages showed two. The hidden "(opens Google Maps in a new
  tab)" text stays. Template change only: clear caches. No database update.

### tournament_bracket 1.1.1 (Oct. 30, 2026)

- The tournament form's Age group list shows only the age groups for the
  chosen sport, plus age groups with no sport set. Before a sport is chosen,
  every age group is listed. The list updates right away when you change the
  sport. Screen readers hear "Age group list updated" with the count, and
  focus stays on Sport.
- The server now checks the pair. Saving an age group that is not set up for
  the sport shows the same plain message as the league form.
- A tournament's current age group stays in the list and saves as is while
  its sport is unchanged. Change the sport, and you need to choose an age
  group listed for it.
- Uses the shared age group helpers in park_rec_athletics 1.1.1. Needs
  park_rec_athletics 1.1.1. No database update.

### tournament_bracket 1.1.0 (Oct. 30, 2026)

- The Tournaments list has a "From league" column (a league name or
  "Stand-alone"), plus Active and Archived tabs.
- Tournaments seeded from a league are archived and restored only with that
  league. Their status reads "Archived with league".
- Only finished stand-alone tournaments have their own Archive button
  (/admin/content/tournaments/{tournament}/archive) and Restore button.
- Archived tournaments are hidden from public blocks and term pages and from
  scorekeeper lists. Editors still see them.
- The old Today page (/admin/content/tournaments/today) permanently
  redirects to Schedules & results and keeps ?date. The tournament score
  form works inline there.
- Update hook tournament_bracket_update_10001 adds league_id, archived,
  archived_by and archived_with_league. It fills league_id from the
  league and tournament change logs (see docs/UPGRADE-1.1.0.md).
- The change log has a new "Archive and restore" type.

### tournament_bracket 1.0.2 (Oct. 29, 2026)

- Dates now follow AP Style, the county standard for all public dates:
  Jan., Feb., Aug., Sept., Oct., Nov. and Dec. are abbreviated with a day;
  March, April, May, June and July are always spelled out; no ordinals;
  weekdays spelled out; the year is always shown (public record).
- Times follow AP Style: "9 a.m.", "4:30 p.m.", "noon", "midnight", and
  ranges as "9 a.m. to 5 p.m.".
  Game dates read "Saturday, Nov. 7, 2026" and times "6:30 p.m."; change
  log and scorekeeper pages use "6:30 p.m. Saturday, Nov. 7, 2026".
  Change log rows saved before this version keep the text they were saved
  with (for example "Tue, Oct 27, 2026"); new rows use AP Style.
- New `src/ApDate.php` helper (copied into this module, no dependency on any
  other module). `<time datetime>` attributes stay machine-readable ISO.
- No update hook and no stored data changes.

### tournament_bracket 1.0.1 (Oct. 27, 2026)

- The pencil icon on "Correct" buttons (Today's games, My tournaments, games
  overview) is now a 1em inline icon. Admin pages load only admin.css, which
  had no size for icons, so the built-in SVG grew to fill the button (about
  50px on desktop and 300px on phones). Sizes cover the built-in SVG, the
  theme's Font Awesome `<i>` and Font Awesome's SVG replacement, in Gin, Claro
  and front-end themes. The icon stays aria-hidden and the button keeps its
  44px minimum height.
- Admin library version 1.0.1 (cache bust). No update hook: clear caches.

### tournament_bracket 1.0.0 (Oct. 27, 2026)

First release.

- Single-elimination brackets for 2 to 32 teams, with byes and seeds set by
  hand (by number or by dragging). Winners advance automatically, and a
  correction updates the later games that depend on it.
- Admin area at `/admin/content/tournaments`: a list with filters, search and
  a pager; add, edit and delete; games; a change log with filters and CSV
  export.
- Phone-friendly score entry: large −/+ steppers and forfeit choices. A
  correction that changes who advances shows a polite inline warning first and
  a status message after.
- Scorekeepers can edit game date, time and court (logged).
- "My tournaments" and "Today's games" pages for scorekeepers.
- One shared **Parks & Rec scorekeeper** role (`parks_rec_scorekeeper`), plus
  per-person sport and age-group limits kept in the shared
  `parks_rec_scorekeeper_access` table. Both are provided by the new base
  module **park_rec_athletics** 1.0.0 through the
  `park_rec_athletics.scorekeeper_access` service.
- Admin-only API `TournamentStorage::seedFromStandings()` and
  `hook_tournament_bracket_seed_order_alter()`. Seeding is blocked once any
  score is entered, and it is logged.
- Public Layout Builder block in "Mecklenburg Components", with per-tournament
  cache tags.
- Shared lists use core Taxonomy, from park_rec_athletics: Athletics sports
  (standings style, ties allowed, tiebreak, score label), age groups, seasons
  (optional dates), and facilities (maps address; courts as child terms).
  Tournaments store term IDs. Terms can be retired (unpublished) rather than
  deleted, and used terms are protected from deletion.
- **Park and Rec Athletics Settings** page at `/admin/config/park-rec-athletics`
  (permission "Administer Park and Rec athletics"), with public term pages.
