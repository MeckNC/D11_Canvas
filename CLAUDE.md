# Mecklenburg D11: standing rules for components

These apply to every Meck component (Layout Builder blocks, SDCs and their
settings forms), new or changed.

## Image pickers

- Always use the Meck media picker (`'#type' => 'meck_media_picker'`, from
  `meck_component_base`) with `'#dam_default' => TRUE`, so the Acquia DAM
  picker opens first, as in most Meck components.
- Offer the site's image media types (`StaffDirectoryData::imageMediaTypes()`)
  as `#allowed_bundles`, and describe the choice with
  `MediaPicker::chooseHelp($bundles, TRUE)`.
- Store the media **UUID** in block settings (convert the picker's
  `media:ID` value), and render with `StaffDirectoryMedia::image()`.
- When the picker is unavailable, keep the saved value (a `#type => value`
  element) rather than dropping it.
- Do not use plain file uploads, `media_library` widgets, `managed_file` or
  URL text fields for component images.

## Color pickers

- Always use the Meck color picker (`'#type' => 'meck_color_picker'`, from
  `meck_colors`) with `#groups` and/or `#refs` from the Meck palette, and
  `'#shades' => FALSE` unless shades are needed.
- Store the palette **ref** (for example `county_2027/county_blue`) and
  render it with `meck_colors.palette`'s `cssVar()` (a `var(--meck-…)`
  value), never a raw hex typed by an editor.
- Do not use `#type => color`, free-text hex fields or plain selects of
  colors when the Meck picker is available.

## Other house rules

- All English text follows AP style (Mike's rule, Dec. 19, 2026): labels,
  help text, messages, default component text, docs and
  everything the AI agents write. Format dates and times with the Meck
  `ApDate` helpers ("Oct. 6, 2026", "9 a.m.", "noon"), never PHP `date()`
  patterns like "October 6th" or "9:00 AM". Agent prompts start from
  `Drupal\meck_ai_core\Style::AP`.
- Translations write dates the way the target language does, with the month
  in that language ("6 de agosto de 2026", "ngày 6 tháng 8 năm 2026"); never
  leave an English AP date like "Aug. 6, 2026" in a translation (Mike's rule,
  Dec. 20, 2026). Every AI translation prompt uses
  `\Drupal\meck_canvas\Glossary::DATE_RULE`.
- Tables always use the County responsive table component
  (`responsive_table_builder`), including tables made by AI agents (Mike's
  rule, Dec. 27, 2026). In Canvas and Layout Builder place that block; inside
  a component that shows formatted text, render its tables with
  `TableRenderer::build()`, as `pdf_alternative` does (`BodyTables`).
- Pictures in a PDF go into the web page made from it, and every one needs
  alt text (Mike's rule, Dec. 27, 2026): the PDF's own when it is good, or
  else written by AI with the County alt text prompt and checked by code
  (`Converter::alt()` in `meck_ai_documents`). It describes only what is in the
  picture. Header and footer strips are left out.
- Ordinances, policies and other official text stay letter for letter (Mike's
  rule, Dec. 27, 2026): AI never rewords, simplifies or corrects them, keeps
  labels such as (a) and iii., writes [unclear] or [Signature] instead of
  guessing, and reports likely mistakes to a person. Ask
  `Style::isOfficial()`, which also covers ordinary pages named "… Policy" or "Code of
  Ethics". Every agent that writes or
  edits text gets `Drupal\meck_ai_core\Style::RECORD`; every alt text prompt
  gets `Style::ALT`. What is learned while making pages by hand becomes a rule
  or a check for the site's AI in the same change.
- Links to a PDF in the DAM use `/content/ID/original/NAME.pdf` (learned Dec.
  27, 2026). Share links (`/s/…`) open a viewer page or a converted copy, and
  the copy (also `/content/ID/pdf/…`) has lost its accessibility tags and its
  language. PDF Check finds the wrong ones (`Dam` in `meck_ai_documents`).
  PDFs are added in the DAM only (Mike's rule): no upload button.
- No page is published before its accessibility and editorial checks pass
  (Mike's rule, Dec. 28, 2026; `meck_publish_checks`). Checks approve, a person
  publishes. New code that publishes pages for a person must go through a normal
  node save, so that the gate sees it, and must not set `meckAiSkipCheck` unless
  it changes nothing but link addresses.
- The page workflow is Draft, Submitted, Ready to publish, Published (Mike's
  rule, Dec. 28, 2026). Submitting starts the checks. Only the site sets Ready to
  publish, when both checks pass; a page that fails goes back to Draft. Only
  Department Webmasters publish, and PIOs on the news and calendar site
  (`PioPublishing`). A high reading level only warns; the webmaster approves it,
  has AI simplify it or edits it. Official text is never simplified.
- The automatic checks only correct mistakes (spelling, grammar, AP style). Hard
  wording is a warning on the page, and nothing is reworded until a person
  presses the button for it.
- Turning off "Enable AI Features" (County AI Center) keeps every AI button and link in place, grayed
  out (Mike's rule, Dec. 31, 2026). Give each new AI control the attribute
  `data-meck-ai`, and decide whether to show it with `Gate::offered()`, never with
  `stop_all`. Checks by fixed rules go on. A submitted page skips the AI review and
  can become Ready to publish; everyone is told that spelling and grammar were not
  checked (`Store::SKIPPED`).
- One on/off switch stops or turns on the AI of every County site, on the parent site
  (www) only (Mike's rule, Dec. 31, 2026; `AllSites` in `meck_ai_core`). The other
  sites follow within about a minute. Ask `Gate::stopped()` or `Gate::running()`,
  never the `stop_all` setting, which is only the site's own switch.
- What comes over from the live sites (Mike's rules, Dec. 31, 2026;
  `scripts/lib/MeckImportRules.php`): news and events from July 1, 2026, on;
  Subscribe on every site; the two policy pages on www only; no live 404, test or
  template pages. Links to what stays behind are updated, never redirected.
- How live pages come over (Mike's rules, Jan. 1, 2027): no old CSS at all (classes, inline
  styles, style tags), only USWDS 3 and the Meck theme. Google maps become the Responsive Google
  Map and videos the responsive video components. Color boxes with a number (`culturebox`)
  become Data Stat Cards. The custom Public Health pages do not change: their hand-built
  tools and designs are kept exactly as they are.
- Athletics stays simple (Mike's rule, Dec. 29, 2026): it is run by a recreation
  admin with no technical background, who is a Content Contributor. Only
  developers delete a whole league or tournament or change Athletics settings. The main page has four buttons (Enter
  scores, Rainout or change, Start a season, Playoffs). Every change can be
  undone, and nothing asks for a file. Rainouts only update the website; teams
  are told in a different system. Delete and "Remove this score" stay in a closed
  section away from Save.
- No Acquia CMS starter kit (Mike's rule, Dec. 28, 2026): never add a
  `drupal/acquia_cms_*` package or module back. Acquia DAM, Connector, Purge
  and Optimize are separate and stay.
- Unused USWDS helper classes (such as `margin-top-4` or `tablet:padding-2`) are
  not in the theme's stylesheet (Dec. 30, 2026). Before using one, check
  `scripts/data/uswds-removed-classes.txt`; to bring one back, delete its line
  and run `php scripts/meck-trim-css.php`. Run `scripts/meck-unused-css.php` on
  each site before it goes live.
- All public text follows MeckNC Typography, always and everywhere (Mike's rule, Jan. 1, 2027): font, size,
  weight, line height and heading color come from its `--meck-type-*` values, with the current value only as
  the fallback (`font-size: var(--meck-type-body-size, 1.125rem)`), never typed in. That goes for components,
  templates and the theme. Run `python3 scripts/meck-typography-check.py NAME` on what you changed.
- County staff emails are always `First.Last@MeckNC.gov`, with those capitals, on every site (Mike's rule, Jan. 1,
  2027); never `@mecklenburgcountync.gov`. `StaffEmail` in `meck_component_base` formats every page for visitors.
  Shared addresses keep their name (`AQ@MeckNC.gov`). Ordinances and policies stay letter for letter.
- Body text is never centered.
- Buttons use the Meck Buttons classes (`meck-button meck-button--solid
  meck-button--{tone}`), not underlined links.
- Never commit secrets; they live in `/mnt/files/<group>.<env>/secrets.settings.php`.
- The D11 sites hold no PII or personal data (Stage included), so testing and
  tooling need no personal-data precautions.

## Commits and pull requests

- No AI attribution anywhere: no `Co-Authored-By` lines for AI tools, no
  session links, no "Generated with/by" footers, and no AI tool names in
  commit messages, author or committer names, branch names or PR text.
  Commits are authored as Mike Taylor <Mike.Taylor@mecklenburgcountync.gov>.
- Claude opens and merges pull requests itself (Mike's rule, Dec. 4, 2026).
  Write no AI notes in the PR text; if the tool appends its own footer,
  give Mike the one-line command to strip it from the IDE terminal:
  `bash scripts/strip-pr-footer.sh <PR number>`. Do not hand over compare
  links.
