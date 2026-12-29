# County AI agents on Drupal (v3.1 chapters 4 and 5)

Three modules, package "Mecklenburg AI". Built Dec. 19, 2026 on D11_Canvas
for the Public Information IDE. Nothing here publishes; people publish.

| Module | What it does |
| --- | --- |
| `meck_ai_core` 0.1.0 | The agent catalog (tiers A0-A4, tools, owners), the gate every AI action passes, the audit log, monthly budgets, a stop-all switch, the County AI Center ("AI Center" in the admin sidebar, `/admin/config/meck-ai`), and a subscriber that puts every Drupal AI module call (AI CKEditor, AI Image Alt Text, AI Translate, Canvas AI) through the gate |
| `meck_ai_quality` 0.4.0 | A10 link checks, evidence-backed fixes saved as draft revisions; A05 deterministic accessibility checks |
| `meck_ai_editor` 0.2.0 | A07 title, summary and description suggestions and A01 plain-language review on the content form; A01 "Draft the summary from the full text" in the Plain Language Summary component (plain_language 1.3.0); the County A06 alt-text prompt |

`meck_ai_canvas` 0.2.0: A03, Content > Draft with AI; and A04, which is Canvas's
own AI assistant set up for the County instead of a separate agent (Mike's
decision, Dec. 27, 2026). Developers only, off until A04 is turned on:

- The site's palette is in the Canvas Brand Kit (`BrandKit::sync()`, also after
  each palette change). Color choices are `kit-only`.
- `CanvasAiRules` adds the County rules to its instructions on each run, so a
  Canvas update cannot drop them.
- `ComponentRules` checks every coded component, by AI or a person: palette
  colors, centered body text, Meck buttons, basic accessibility. Canvas AI gets
  the problems back and fixes them; a component with problems cannot be
  published. It reads source code, so a developer still reviews the result.

## Page check on save, justified text, Acquia Optimize (meck_ai_quality 0.2.0)

- **On save:** A05 checks the page during the save and the editor sees a
  warning with the counts; A10 checks its links after the response (saving
  stays fast). Results are in "Page check" on the edit form, with
  "Check now" for unsaved changes. Nothing is changed.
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
  accessibility errors as findings in the County AI Center, one per page and
  kind; pages no longer reported are resolved. Links A10 already lists are
  left out. `drush meck-ai:optimize` reports; `--save` saves. Needs
  `$settings['meck_ai_optimize']` (token, domain_id) in the secrets file.

## Writing style

Every agent prompt starts from `meck_ai_core` `Style::AP`: AP style as County
staff use it (dates, times, numbers, addresses, titles, "Mecklenburg County"
on first use, no Oxford comma). The A06 alt-text prompt asks for AP style in
English. Translations (A02) follow the target language's conventions.

## Official text (Mike, Dec. 27, 2026)

Ordinances, resolutions, policies and other records follow `Style::RECORD`,
which wins over AP style. The page builder, Canvas AI and the editing assistant
all get it.

- Copied letter for letter, with every label ((a), (1), iii.). AI never
  rewords, simplifies or corrects it, and never writes new official text.
  Code keeps the rewrite tools off ordinance and policy forms.
- [unclear] and [Signature], never a guess.
- A likely mistake in the text goes to a person: A16 lists them with the draft,
  each with a quote that code finds in the PDF. The County Attorney decides.
- A summary is allowed, apart from the official text.
- Translations are exact, not simplified (`Glossary::RECORD_RULE`).

Alt text by any agent follows `Style::ALT`: only what is in the picture.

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
| A03 Page builder | A1/A2 | From a description: questions, an outline to approve, then an unpublished Canvas draft from County components (`meck_ai_canvas`) | Publish, change an existing page, invent facts or links, write components or code |
| A04 Canvas AI | A1 | Write a component in Canvas for a developer to review, with County colors, buttons and rules | Be used by editors; publish a component; pass a component that breaks a County rule |
| A05 Accessibility | A0/A1 | Deterministic checks: lang, alt missing, link and button names, vague links, headings, tables, frames, form labels, duplicate referenced ids. On request, AI explains each problem: who has trouble, what to do, and words to try that pass the same check (page check on the edit form, Review tab, Canvas's Check page) | Claim compliance; contrast, keyboard and screen reader checks need a person or a browser scanner |
| A06 Media | A1 | Alt-text suggestion on request (AI Image Alt Text) with the County prompt: no identities or personal traits, DECORATIVE for decorative images | Write alt text automatically or change the DAM |
| A07 Metadata | A1 | 3 titles (70), summary (300), description (155) with counted lengths; numbers not in the page are flagged | Save or publish |
| A08 Content upkeep | A0/A1 | Daily checks (50 pages): passed dates, repeated pages, no usable owner, nothing links to it, few visitors in a year, hard to read. AI compares similar pages only. Listed on Content review and each owner's list | Change, unpublish, merge or delete a page; let anyone dismiss a problem |
| A09 Search (`meck_ai_analytics`) | A0/A1 | Monthly list of what people search for on the live site (Google Analytics), rising searches, topics, and searches that find nothing in site search, with other words that code has tried (Reports > What people search for) | Change search, synonyms or pages; list a search made fewer than 3 times or with personal information |
| A10 QA | A0-A3 | Check links on published pages; save evidence-backed replacements as a draft revision; one finding per issue | Publish, invent a URL, change a page that already has an open draft |
| A11 Analytics (`meck_ai_analytics`) | A0/A1 | Monthly brief for each department (Reports > Analytics brief), made on the 3rd: tasks with a start page and a finish click, Google Analytics totals, page feedback, comments grouped into themes, broken links. Two signs of trouble before a page is listed | See or report individuals; count (code counts); keep a number that is not in the data; change a page |
| A12 Performance | A0/A1 | Page speed: Google PageSpeed Insights for each page's live address, up to 50 a day; Speed and Health columns on the Content page. Each morning: AI service, search, DAM, parent site, scheduled tasks, waiting work, errors, missing pages, security updates, certificate, slow pages by cause. Shown under Site health in the AI Center | Change anything; send email (Mike, Dec. 27, 2026: the Health column on the Content page instead); replace an uptime monitor; test the IDE or Stage (Google opens public pages only) |
| A16 Documents (`meck_ai_documents`) | A0-A2 | Find the PDFs in files, document media and page links; check tags, scans, language, title, picture descriptions, table headers, form labels (code, no AI). Content > PDF check. On request, an unpublished Canvas page from a PDF with the PDF Alternative component; code compares every word and number with the PDF. Pictures come along, with the PDF's own alt text or AI's. A PDF can also become an Ordinance or Policy, split into sections by code | Publish; change or delete a PDF or a page; say that a PDF is accessible; open files outside this site, County sites and the DAM; read locked files |
| A17 Publishing checks (`meck_publish_checks`) | A0-A2 | Fix and check a page that is set to Ready to publish; two approvals, accessibility and editorial | Publish; decide whether a page passes (code does); change a fact, a quote or official text; say that a page meets WCAG |

A10 fixes (Mike, Dec. 19, 2026): a replacement is made only with evidence:
a chain of permanent redirects (301/308) ending on a working page on the
same site (any two mecknc.gov sites count as one), or a Drupal redirect set
up on this site for an internal path. The change goes into a new draft
revision with a revision log message; the live page keeps the old link until
a person publishes. Pages without the editorial workflow, or with an open
draft, are not changed; the finding says so.

## In the Canvas editor

"AI suggestions" beside "Check page" (`page-ideas.js`): A07 ideas for the
title, summary and search description, and an A01 review of the whole page.
"Use it" changes the sentence in the settings of the item it is in, and "Put
it back" undoes that. The editor saves. Ordinances and policies are refused.

## Set-up on a site

```
drush en meck_ai_core meck_ai_quality meck_ai_editor -y && drush cr
drush meck-ai:enable A01,A02,A05,A06,A07,A10
drush meck-ai:setup-editor
drush role:perm:add content_editor "use meck ai editor"
drush meck-ai:agents
```

## Running scans

```
drush meck-ai:scan --limit=20                # report only (links and accessibility)
drush meck-ai:scan --links --fix             # fix in drafts
drush meck-canvas:upkeep                     # A08 content checks, every page now
drush meck-ai:check-pages                   # Health column: check every page now, no AI
drush meck-ai:speed --limit=5               # A12 page speed, 15 to 60 seconds a page
drush meck-ai:health                        # A12 health checks, changes nothing
drush meck-ai:searches                      # A09 last month's searches
drush meck-ai:visits                        # A08 pages with few visits in a year
drush meck-ai:documents                     # A16 find and check PDFs, no AI, changes nothing
drush meck-ai:documents-samples             # made-up PDFs for testing; --remove deletes them; not on Stage or live
drush meck-ai:stop                           # stop all AI at once
```

Findings and the audit log: `/admin/config/meck-ai`. Pages that need a
person (overdue, not updated in two years, broken links): Content > Content
review, and each owner's own list on the page they land on after signing in.
Everything is tracked in Drupal only.

## Publishing checks (A17, `meck_publish_checks`, Mike, Dec. 28, 2026)

A page goes live only after two checks approve that exact version. Approvals are
kept in Drupal: Content > Ready to publish, and Publishing checks on each page.

The workflow (Mike, Dec. 28, 2026): **Draft** (a contributor writes) >
**Submitted** (the checks run) > **Ready to publish** (set by the site when both
checks pass, never by hand) > **Published** (by a Department Webmaster). A page
that does not pass goes back to Draft with the list of what to fix. An edit of a
page that is ready is submitted again. When AI cannot read a page, it stays
Submitted. PIOs (Communication Specialist role) also publish, on the news and
calendar site only (`PioPublishing`). A reading level above grade 8 is a warning:
the webmaster publishes the page as it is, has AI simplify it, or edits it.

1. An editor submits the page (or presses Publish, which saves it as
   Submitted when it has not passed). In Canvas, a chip in the top bar shows both
   approvals for what is on the screen. It runs the checks and lists what to
   fix, and it opens by itself when Publish is held back.
2. Code and AI fix what they can in the waiting version. The live page is not
   touched. Every change is listed with before and after and a "Put back" button.
3. Code decides whether each check passes. AI never decides.
4. A person publishes. Nothing publishes by itself.

- **Accessibility:** what a program can tell for certain about WCAG 2.1 A and AA:
  alt text, link words, headings, lists, tables, frames, form labels, alignment.
  Fixed: alt text for this page only (A06), "click here" links, typed lists,
  bold lines used as headings, skipped levels, table header rows, centered and
  justified text, file types in links. It does not show that a page meets WCAG:
  contrast, keyboard use and screen reader use need a person.
- **Editorial:** spelling, grammar, AP style, unfinished text such as "[Add ...]"
  or "[unclear]", template text that was never replaced, and broken links. Plain-language changes are made too, but
  putting them back does not stop the page. Putting back a mistake does.
- When a link gets new words, AI repairs the sentence around it, and "Put back"
  returns the whole sentence. Any other broken sentence is repaired as grammar.
- AI changes are dropped by code when they touch a number, date, amount, name,
  quote, link, "not", "must", "may", "only" or a time limit.
- Ordinances and policies are only checked, never changed (`Style::RECORD`).
- An approval belongs to a fingerprint of the content. Any edit needs a new one.
  Text that was reviewed once is not reviewed or paid for again.
- Pages that are live stay live. The next edit has to pass.
- Every way to publish is covered, because the save itself asks: the edit form,
  Canvas, Quick edit, the moderation sidebar, Scheduler, restored and reverted
  versions, JSON:API. Not covered: command line scripts, link addresses that
  "Fix and publish" corrects, and translations, which follow the English page.
- "Publish without passing" is for web administrators and Department Webmasters
  (permission "override meck publishing checks"). It needs a reason, counts for
  one version, and goes to the audit log.
- When AI is stopped, over budget or down, the editorial check cannot pass.
  Turning A17 off in the AI Center takes the requirement away; the status report
  says so.

One version counts (Dec. 28, 2026): when a page has changes in Canvas that are
not published, those changes are what gets checked, whatever screen the checks
are started from. The checks page, the list, the edit form and Canvas all show
the result of that version (`Runner::current()`). What someone saves in the edit
form is added to the changes in Canvas (`Runner::carryOver()`), and the form says
so. In Canvas, Publish means go live: it is refused until both checks pass, and
then the page is published, also when it was a draft. For someone who may not
publish, it saves the page in the state it has.

Canvas opens the newest saved draft of a live page, not the live version
(`Runner::openDraft()`). What would stop Publish in Canvas, such as a required
setting that is empty, is listed with the checks (`Runner::blockers()`). When
Canvas tidies its settings during the save, the page keeps its approval. The
Publish button on the checks page publishes the changes in Canvas too. Two
patches belong to this: `canvas-untouched-choices.patch` (a choice that nobody
touched keeps its value) and `canvas-same-content-no-conflict.patch` (a workflow
step or a translation does not lock out the tab that has the page open).

A mistake that someone put back stops the page until the sentence is corrected,
also when other text changes or AI misses it the next time. A picture with no
file is taken out and listed. New words for a link never ask people to contact,
call or apply when the sentence did not.

## Taken off the plan

A13 (emergency communications), A14 (developer QA) and A15 (staff knowledge):
the site is for the public, and the other two are not worth the time or cost
(Mike, Dec. 28, 2026).
