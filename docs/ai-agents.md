# County AI agents on Drupal (v3.1 chapters 4 and 5)

Three modules, package "Mecklenburg AI". Built Dec. 19, 2026 on D11_Canvas
for the Public Information IDE. Nothing here publishes; people publish.

| Module | What it does |
| --- | --- |
| `meck_ai_core` 0.1.0 | The 15-agent catalog (tiers A0-A4, tools, owners), the gate every AI action passes, the audit log, monthly budgets, a stop-all switch, the County AI Center (`/admin/config/meck-ai`), and a subscriber that puts every Drupal AI module call (AI CKEditor, AI Image Alt Text, AI Translate, Canvas AI) through the gate |
| `meck_ai_quality` 0.1.0 | A10 link checks, evidence-backed fixes saved as draft revisions, Monday.com tickets; A05 deterministic accessibility checks |
| `meck_ai_editor` 0.2.0 | A07 title, summary and description suggestions and A01 plain-language review on the content form; A01 "Draft the summary from the full text" in the Plain Language Summary component (plain_language 1.3.0); the County A06 alt-text prompt |

## Page check on save, justified text, Acquia Optimize (meck_ai_quality 0.2.0)

- **On save:** A05 checks the page during the save and the editor sees a
  warning with the counts; A10 checks its links after the response (saving
  stays fast). Results are in "Page check" on the edit form, with
  "Check now" for unsaved changes. Nothing is changed or ticketed.
  `drush meck-ai:check-page <nid>` runs the same check.
- **A05 checks:** lang, alt text missing or poor (file names, "image of",
  generic words, over 150 characters), link names (empty, vague, a web
  address, same text to different places, files without a type, new tabs
  without warning), buttons, h1, heading order, empty, bold text used as a
  heading, long headings, lists (typed bullets, invalid children, empty
  items), justified text (error), centered body text (warning), all caps,
  underlines that are not links, empty paragraphs for spacing, tables,
  frames, form labels, duplicate ids. Critical and serious are errors;
  moderate and minor are warnings.
- **Justified text is not allowed:** the Justify button is removed from
  every CKEditor 5 format (post update), and justified text becomes
  left-aligned when content is saved.
- **Acquia Optimize, first Sunday of each month (cron):** broken links and
  accessibility errors to Monday.com, one item per page and kind; unchanged
  pages get nothing, changed pages an update on the same item, pages no
  longer reported a closing note. Links with their own A10 ticket are left
  out. `drush meck-ai:optimize` reports; `--ticket` writes. Needs
  `$settings['meck_ai_optimize']` (token, domain_id) in the secrets file.

## Writing style

Every agent prompt starts from `meck_ai_core` `Style::AP`: AP style as County
staff use it (dates, times, numbers, addresses, titles, "Mecklenburg County"
on first use, no Oxford comma). The A06 alt-text prompt asks for AP style in
English. Translations (A02) follow the target language's conventions.

## The gate

Deny by default. An action is allowed only when the agent is built and
turned on, the tool is one of the agent's tools below tier A4, AI is not
stopped, and (for model calls) the agent's monthly budget is not used up.
Every decision and every model call (tokens, estimated cents, provider,
model) goes to the audit log. Model output is data: lengths, protected
values and link evidence are checked by code.

AI calls that belong to no agent are logged (setting "log", for the proof of
concept) or refused (setting "deny", the v3.1 default for production).

## Agents built

| Agent | Tier | What it can do | What it cannot do |
| --- | --- | --- | --- |
| A01 Editorial | A1 | Suggest sentence rewrites; the editor applies each one into the form | Save, publish, change numbers, dates, phones, emails or links (such suggestions are dropped) |
| A02 Translation | A1/A3 | Existing meck_canvas translation, now gated, logged and budgeted | Translate drafts |
| A05 Accessibility | A0/A1 | Deterministic checks: lang, alt missing, link and button names, vague links, headings, tables, frames, form labels, duplicate referenced ids | Claim compliance; contrast, keyboard and screen reader checks need a person or a browser scanner |
| A06 Media | A1 | Alt-text suggestion on request (AI Image Alt Text) with the County prompt: no identities or personal traits, DECORATIVE for decorative images | Write alt text automatically or change the DAM |
| A07 Metadata | A1 | 3 titles (70), summary (300), description (155) with counted lengths; numbers not in the page are flagged | Save or publish |
| A10 QA | A0-A3 | Check links on published pages; save evidence-backed replacements as a draft revision; one Monday.com item per issue describing the change | Publish, invent a URL, change a page that already has an open draft, ticket transient errors |

A10 fixes (Mike, Dec. 19, 2026): a replacement is made only with evidence:
a chain of permanent redirects (301/308) ending on a working page on the
same site (any two mecknc.gov sites count as one), or a Drupal redirect set
up on this site for an internal path. The change goes into a new draft
revision with a revision log message; the live page keeps the old link until
a person publishes. Pages without the editorial workflow, or with an open
draft, are not changed; the ticket says so.

## Set-up on a site

```
drush en meck_ai_core meck_ai_quality meck_ai_editor -y && drush cr
drush meck-ai:enable A01,A02,A05,A06,A07,A10
drush meck-ai:setup-editor
drush role:perm:add content_editor "use meck ai editor"
drush meck-ai:agents
```

Monday.com (optional), in the environment's secrets file, never in git:

```php
$settings['meck_ai_monday'] = ['token' => '...', 'board_id' => '...', 'group_id' => '...'];
```

## Running scans

```
drush meck-ai:scan --limit=20                # report only (links and accessibility)
drush meck-ai:scan --links --fix --ticket    # fix in drafts and ticket
drush meck-ai:stop                           # stop all AI at once
```

Findings, tickets and the audit log: `/admin/config/meck-ai`.

## Not built yet

A03 Canvas page builder, A04, A08, A09, A11-A15. A05's AI layer
(explanations) and Monsido import. A01/A07 inside the Canvas editor (today
they work on content-form fields such as News Details and Summary).
Department owner mapping for tickets.
