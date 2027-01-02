# Changelog

## 0.44.0 – Jan. 1, 2027

- The six air quality components (current index, readings by station, recent days, weather, camera and
  map) are in the library under Listings.
- Web frame also shows the readings of the Air Quality Learning Station.

## 0.43.0 – Jan. 1, 2027

- New component: Web frame. It shows a page of an approved County service inside a page, such as the
  Granicus boards directory on Advisory Boards. Only granicus.com addresses work. Embed code blocks
  that hold such a frame become this component.

## 0.42.2 – Dec. 31, 2026

- In the editor, each tab's link shows at the top of its own tab, not beside the other links.
  Visitors see no change.

## 0.42.1 – Dec. 31, 2026

- Commissioner cards (and any block with an optional email) move from Layout Builder to Canvas when
  the email is empty. Before, the page was not accepted.
- In the editor, the links of the tabs no longer run together.

## 0.42.0 – Dec. 31, 2026

- Tabs: a Canvas Tabs with Tab components inside. Each tab has a short form of its own, and any
  content can be dragged into it. In the editor every tab is open, so content can go into each.
  Visitors see the same tabs as before, with the same keyboard and phone behavior.
- Tabs on Layout Builder pages become these, with their listings, shared content and links to
  ?tab=. Tabs that show something Canvas can't place by itself, such as a Views listing, stay
  "Tabs (older)".
- Adding inside Tabs, an Accordion, cards or Quick links offers the right item first, under
  "Goes here".
- A newly added item is selected, so its settings are ready.
- Editing an item no longer saves "undefined" for a color or choice nobody touched, which stopped
  the page from publishing.
- New components go to their own library folder by themselves after a cache rebuild.

## 0.41.6 – Dec. 31, 2026

- Scheduled AI work also waits while AI is stopped on all County sites from the parent site.

## 0.41.5 – Dec. 31, 2026

- While all AI is stopped, the AI buttons stay, grayed out, instead of going away.

## 0.41.4 – Dec. 30, 2026

- DAM photos in Canvas components load in the County's sizes at normal quality, not as full quality JPEGs (one card photo was 646 KB).

## 0.40.0 – Dec. 28, 2026

- Takes the Acquia CMS starter kit (Common, Document, Image) off a site with `drush updb`. The Image and Document media types, their fields, image styles, DAM image layouts, emails and password rules stay.

## 0.39.3 – Dec. 28, 2026

- A page whose links alone were corrected (PDF Check, "Fix and publish") is not translated again.

## 0.39.2 – Dec. 27, 2026

- "Use it" in the plain-language review waits for an item's settings on a slow server. It gave up after 6 seconds.

## 0.39.1 – Dec. 27, 2026

- Plain-language review: advice to the editor, such as "Replace the placeholder text," is no longer offered as new wording, and line breaks no longer join two words.

## 0.39.0 – Dec. 27, 2026

- "AI suggestions" beside "Check page" in Canvas: ideas for the title, summary and search description, and a plain-language review of the whole page. A click uses a suggestion and another click undoes it. Nothing is saved until the editor saves.
- "Explain (AI)" on accessibility problems in the page check: who has trouble because of it, what to do, and better words when they are certain.
- "Show me" in the page check selects the right item when the preview is zoomed.
- Page data no longer shows the regular form's AI suggestions and page check, which could not see the page's text.

## 0.38.6 – Dec. 27, 2026

- Content review lists pages that had fewer than 12 visitors on the live site in a year (A08, from Google Analytics). Pages younger than a year and pages Google does not know are left out.

## 0.38.5 – Dec. 27, 2026

- Ordinances, policies and other official text are translated exactly, with their labels, instead of in simpler words.

## 0.38.4 – Dec. 27, 2026

- Canvas's own AI assistant is for the developer role only. Editors draft pages with the page builder (A03).

## 0.38.3 – Dec. 26, 2026

- A block with nothing to show, such as an events list with no events, shows a note in the editor, so it no longer looks deleted. Visitors still see nothing.

## 0.38.2 – Dec. 26, 2026

- On a page that opens with a hero banner, the breadcrumb sits in the banner, above the title. New pages that open with a banner hide the page's own title band, so there is one title.
- Ready-made patterns keep the page's margins. Only the hero banner runs edge to edge. Saved patterns are updated in place.
- Suggest (AI): when Canvas holds a change back, it is released, so the page changes along with the field.

## 0.38.1 – Dec. 26, 2026

- Suggest (AI) works on formatted text in the Canvas settings panel. Clicking a suggestion changes the text on the page, and links and formatting are kept.

## 0.38.0 – Dec. 26, 2026

- Unpublish: a tab on each live page and a choice in the Operations menu. It takes the page down in every language and keeps any newer draft. Nothing is deleted.
- "Unpublish content" on the Content page works for pages in the workflow.
- When an English page is archived, its translations come down too.
- The edit form says that Draft leaves the live page up.

## 0.37.2 – Dec. 26, 2026

- Content review and My content to review no longer scroll sideways on phones.

## 0.37.1 – Dec. 26, 2026

- Content review and My content to review show each page as a card on phones, with no sideways scrolling.
- The buttons on Content review, Review and Compare two pages stay in the form instead of moving to the top bar.
- Page status on the Content page lists every reason instead of "and 1 more."

## 0.37.0 – Dec. 26, 2026

- A08, content upkeep. When it is turned on in the County AI Center, Content review and "My content to review" also list pages with dates that have passed, pages that repeat another page (85% or more of the text), pages on the same topic (60% to 85%, compared by AI, which adds one sentence on the difference), pages with no usable owner, pages nothing links to and pages above a 10th-grade reading level. The Review tab shows the evidence for each.
- Compare two pages: both side by side, and once one is unpublished, a button that sends its visitors to the other.
- "Page status" column on the Content page: a dot with "Good" or the page's most urgent problem, linked to its Review tab.
- Monthly emails, off by default: one email per owner on the first working day of the month and a summary to the team address. They replace the separate overdue emails.
- News, events and ordinances are no longer listed or emailed as overdue or not updated. They are records.
- "Who links here" also finds links in Layout Builder sections.
- "drush meck-canvas:upkeep" checks every page now.

## 0.36.0 – Dec. 26, 2026

- "My content to review" is at the top of the page staff land on after signing in (their account page or the Moderation Dashboard). It lists their own pages that are overdue for review, have broken links, have not been updated in two years or are due in the next 30 days, with a Review link. A page drops off when it is fixed or marked reviewed.
- Content review moved from the seal menu to Content. It opens on the pages that need attention, says why each one is listed, and filters by owner and problem.
- Links and photos are rechecked daily, 50 pages at a time: pages with broken ones first, then the pages checked longest ago. Rechecks send no email.
- "Save" on a page's Review tab no longer counts as a review; only "Mark reviewed" does.
- Overdue pages no longer create Monday.com items. Owners still get the email.

## 0.35.3 – Dec. 25, 2026

- Translating site text (translate-site and cron) also clears Drupal's saved script lists. They still named the old translated script file, so signed-in staff saw a "Warning: file_get_contents(assets://languages/vi_...js)" message, on English pages too.

## 0.35.2 – Dec. 20, 2026

- Meck Global pages are created on www (the parent site) only. Everywhere else Meck Global is not in the Create menu, Add content or the page layouts, and its add form is refused. Existing Meck Global pages can still be edited.

## 0.35.1 – Dec. 20, 2026

- The Create menu's page types open their layouts: Meck Page, Meck Service, Meck Facility, Meck Historic Property and Meck Global go to "New page from a template" with only that type's layouts, instead of the empty form. "Use the full form instead" keeps the old form (?classic=1). News, events, ordinances, parks and alerts are unchanged.
- New layouts: Historic property page (its standard layout) and Global page (a heading and a paragraph).

## 0.35.0 – Dec. 20, 2026

Canvas looks and behaves more like Layout Builder Plus:

- Icons: every component has an icon in the library and in the "+ Add" picker (Picker::ICONS; others get their folder's icon).
- The library is the block tray: it opens by itself when the editor loads with no side panel open, and its items drag onto the page (Canvas's own drag).
- Drag to move: a grip at the start of the item bar starts Canvas's own drag, so an item can go into any section or column. Keyboard users keep Move up and Move down.
- Tools on hover: the item bar shows, lighter, on the item under the pointer, not only on the selected one.
- County colors: Canvas's outlines, accent and our buttons use County blue, navy and gold; the hovered and selected items get a firmer outline.
- The page fits the window: the preview opens scaled to show the whole page width (it opened at 100% scrolled to the middle, with both sides cut off) and fits again when a side panel opens or closes, until the editor picks a zoom.
- A simpler editor: Pages and Extensions are hidden for everyone without the developer tools.
- An empty page says what to do, with an "Add a section" button.

## 0.34.0 – Dec. 20, 2026

- New page from a template (Content > "New page from a template", also on Add content): name the page, pick a County layout, and it opens in Canvas with the sections in place and sample text to replace, saved as an unpublished draft. Layouts: Service page, Department or division home, Program or campaign page, Information page, Facility page (its standard layout) and Blank page. Each card lists its sections, top to bottom. Only layouts the editor may create, with Canvas turned on for that type, show. A link sends news stories to the news form.

## 0.33.7 – Dec. 20, 2026

- AI translation waits and tries again (after 5, 15 and 30 seconds) when the AI service refuses a request, usually its rate limit.
- A page with pieces that still fail stays queued and is not saved, instead of being marked done with its old text. The run stops there; run the queue again a few minutes later.
- "drush meck-canvas:translate-now --english-dates" queues every page whose translation still has an English date.

## 0.33.6 – Dec. 20, 2026

- Translations write dates in the target language ("6 de agosto de 2026", "ngày 6 tháng 8 năm 2026"), never English AP dates such as "Aug. 6, 2026". The prompt had said to keep dates exactly as written.
- Update hook saves the new prompt and queues every page whose translation still holds an English date; "drush meck-canvas:translate-now" works the queue. Reviewed text is kept.

## 0.33.5 – Dec. 20, 2026

- When Canvas shows its "unexpected error" box, our "+ Add" buttons, trail and toolbars hide, so they no longer cover the "Try again" button.

## 0.33.4 – Dec. 20, 2026

- Check page reads the Summary in Page data as it is now, so "No summary" shows as soon as it is empty, and "Put it in the summary" fills Canvas's rich text Summary editor (it set a hidden box CKEditor never saw).

## 0.33.3 – Dec. 20, 2026

- Summary shows in Canvas's Page data again. Canvas hides content fields in Page data for pages built from a content template, so the summary could not be set, cleared or drafted with AI there.
- A page just published is translated first, ahead of the queue (which can hold every page after translate-site), instead of waiting its turn.
- Canvas's bare "Error 404: false" gets a line saying the page could not be found, with a link to Content.
- The glossary and content team forms keep their buttons at the bottom (Gin's fixed button bar sat under Drupal's top bar).

## 0.33.2 – Dec. 20, 2026

- "Undo changes" confirms in the panel (click again within 8 seconds) instead of a browser dialog.
- Library: a "use this when" line is added only when Canvas does not already show the same words (they showed twice).
- Trail and messages name an item with no preview (an empty Shared content block) by its library name, not its machine name.
- Compare versions: the previews also hide Drupal's top bar and "Expand sidebar" bar.

## 0.33.1 – Dec. 20, 2026

- Review translation, "Translate now": translates this page right away instead of running the whole queue (which can hold every page after translate-site, so the page stayed "Queued").
- Picker: tiles fit the dialog (the right column was cut off).

## 0.33.0 – Dec. 20, 2026

- Root cause of most Canvas QA failures: the editor helpers read the page layout from `layoutModel.layout`, but Canvas keeps it in its undo history at `layoutModel.present`. So "+ Add" never showed, the where-am-I trail was empty, Esc picked the column instead of the section, the Layout switch did nothing and Duplicate/lock state could not find items. They now read `present` (as Canvas's own selectLayout does).
- "More settings (n)" works: Canvas names fields `canvas_component_props[UUID][prop]`, which the folding did not read. Hero heading level, gradient and photo layout fold too.
- Double-click on text in the preview selects the matching field's words, so typing replaces them.
- Duplicate, Move up and Move down call Canvas's store directly instead of opening its right-click menu with made-up events.
- Layout switch: a message after the change, saying where content from removed columns went (nothing is dropped).
- A section dropped into a column from Canvas's own library is moved out after its section, with a message.
- Esc closes the "+ Add" picker wherever the focus is.
- Lock button: an error message when the lock cannot be changed; locked parts show a dashed outline and a "Locked" tag.
- Publish anyway: the page check keeps Canvas's review popover open behind it, so Publish anyway clicks Canvas's own Publish button in one step.
- Background color "None": saved as `meck/none` (read as no color) instead of an empty value that Canvas turned into "0", which failed validation (HTTP 422) on publish.
- Review translation: shows where a page's translation stands (queued, waiting with the reason, failed with the error, or no AI provider) and a "Translate now" button.
- Glossary: "Check for updates now" says why the parent's glossary could not be read (HTTP 404 means the parent site has no feed yet) and shows it as a warning, not a green message.
- Library: "use this when" lines for Accordion (block), Color block, Data stat cards, Accessible PDF alternative, Hero search, Project status tracker and Air quality, and for library items the picker leaves out.
- Shared content names blocks as the Canvas library does ("Office hours card").
- Quick edit: boxes named by part and field ("Hero: Alt text"), with a note on boxes that show formatting tags.
- Compare versions: previews without the admin toolbar; words on either side of a paragraph break no longer run together.

## 0.32.2 – Dec. 20, 2026

- Where-am-I trail and other editor helpers: no more "Cannot read properties of undefined (reading 'length')" when Canvas has not loaded the page's layout yet or a column has no content list. Each helper now runs on its own, so one problem is logged once instead of every 200 ms (Mike, Dec. 20).

## 0.32.1 – Dec. 20, 2026

- Page check: "Publish anyway" reopens Canvas's review and publishes, with no browser alert; if it cannot, the check shows a note and lets the next Publish through. The editor shows short messages at the bottom of the screen instead of alerts (Mike, Dec. 20).

## 0.32.0 – Dec. 20, 2026

- Translated pages' own meta tags (Mike, Dec. 20): a page's Metatag overrides (title, description, social share text) are translated with the page (MetatagFieldExtractor); before, translations kept the English.
- og:locale (es_US on a Spanish page) and og:locale:alternate for the page's other languages.

## 0.31.0 – Dec. 20, 2026

Mike, Dec. 20:

- Shared components: Seal › Shared content sets up a Meck component once (office hours, contact info, office location, location map card, park contact, page alert, banner CTA, icon CTA card, director card, language notice, FAQ list, preparedness checklist, plain-language summary). The "Shared content" component in Canvas places it; editing it changes every page that shows it. New permission: Manage shared content.
- Review reminders and broken-link emails can also go to groups: "Also email" on each page's Review tab, and a team email for every page on Content review.

## 0.30.0 – Dec. 20, 2026

Mike, Dec. 20:

- Locked page parts: people with "Lock page parts" lock a component from the navy bar; editors see it outlined as locked, its settings read only, and publishing (or Quick edit) is refused if it changed (Locks, MeckCanvasLocked).
- Shared content: a "Shared content" component places a reusable block (Seal › Blocks), so office hours or a contact card is edited once for every page.
- Save as pattern in the navy bar (Canvas's "Create pattern"); content admins may now create patterns.
- Compare versions tab: any two saved versions, the text that changed, and both side by side.
- Quick edit tab, for phones: the page's title and text, with Save as draft and Publish; not offered while Canvas changes are unpublished.
- Content review: each page has an owner and a review-by date (Review tab, "Mark reviewed"); overdue pages get one Monday ticket and one email; Seal › Content review lists pages by review date or reading grade.
- After publishing, links and photos are checked in the background and the owner gets an email listing broken ones.
- Who links here on the delete form, with "Send visitors to" to make redirects.
- Reading grade kept on save for every page.
- Page check: PDF links get a "web page version?" item; "No summary" has "Draft with AI" (A07), which can put the draft in the summary.

## 0.29.0 – Dec. 20, 2026

Canvas, closer to Layout Builder Plus (Mike, Dec. 20):

- "+ Add" under the item you point at, and "+ Add content here" in empty columns, open a picker: Most used first, then the library's folders and section patterns, each with a "use this when" line, plus search. Sections come first between sections and are left out inside a column.
- A "where am I" trail above the settings (Section › Column 2 › Card). Click a step to select it; Esc selects the item around the selection.
- "Layout" in the navy bar of a selected section switches it between Full width and one to four columns, keeping its content (extra columns' content moves to the last column) and its background, spacing and gap.
- Copy and Paste after in the navy bar (Canvas's own copy and paste, which also works across pages in the same browser).
- Double-click text in the preview: its component is selected and the field holding that text gets the cursor.
- "More settings (n)": spacing, colors, widths and similar settings fold away in the panel until asked for; the choice is remembered.
- The library shows each component's "use this when" line (Picker::USE_WHEN).
- New endpoint /meck-canvas/picker for the picker's list.

## 0.28.0 – Dec. 19, 2026

- Page check in Canvas (Mike, Dec. 19): "Check page" in each panel's Save draft bar lists what to fix before publishing: photos with no alt text or a file name as alt text, link text that says nothing, empty or skipped headings, centered body text, no summary, a long meta description, dates and times not in AP style, dates that look out of date and a reading grade over 8. "Show me" scrolls the preview to the item and selects its component. Publish runs the check first and offers "Fix first" or "Publish anyway"; it never blocks publishing.
- Translation review (Mike, Dec. 19): a "Review translation" tab on each page shows the English and the Spanish or Vietnamese side by side, one row per piece of text. Corrected or reviewed text is kept the next time the page is translated (TranslationFixes); tags and links must stay as in the English. "Check with AI" (A02) marks pieces to look at. On the parent site a term can be added to the glossary; child sites link to the parent's glossary. New permission: Review translations.

## 0.27.0 – Dec. 19, 2026

- One translation glossary for every County site (Mike, Dec. 19). It is managed on the parent site (the Meck regions County site). Child sites copy it about once an hour and show it read only, with a link to the parent's glossary, "Check for updates now" and "Translate all pages again." If the parent can't be reached, the last copy stays in use. The parent publishes the list at /meck-translation-glossary.json (terms and County names only). `$settings['meck_canvas_glossary_role']` ('parent' or 'child') overrides the role on a test site.

## 0.26.1 – Dec. 19, 2026

- Clears the "Non-translatable field elements" errors Canvas had saved from
  earlier Page data checks; they kept blocking publishing after 0.25.0.

## 0.26.0 – Dec. 19, 2026

- Appearance > MeckNC Translation Glossary
  (/admin/config/mecknc/translation-glossary): names kept as written, and a
  table of English terms with the preferred translation in each active County
  language. Saving rebuilds the AI Translate prompt; "Save and translate all
  pages again" queues every page. "Add names from the County style checker"
  brings in the County names from the CKEditor "Check style" rules (full
  names as terms, their short forms such as DSS kept as written).
- The first list: the starting terms plus the style checker's names
  (post-update).

## 0.25.0 – Dec. 19, 2026

- Translated pages publish: core's synchronized-fields rule ("Non-translatable
  field elements can only be changed when updating the original language")
  is skipped for entities with a Canvas layout, everywhere (publish and the
  Page data checks), not only in Canvas's publish step.
- Photo alt texts are translated: a photo's own alt text (DAM description)
  on a Spanish or Vietnamese page is translated once with AI Translate and
  stored (AltTranslations, queue meck_canvas_alt_translate; run after each
  page translation and on cron).
- Page summaries (field_summary) are translatable and translated with the
  page.
- AI Translate uses a County prompt and glossary (Glossary): County names
  stay as written and terms like "Top Stories" always get the same
  translation.

## 0.24.2 – Dec. 19, 2026

- Suggest alt text uses the shared A06 endpoint in Meck AI Editor
  (/meck-ai/alt-text/{media}).

## 0.24.1 – Dec. 19, 2026

- The AI Suggest buttons now show: the panel asks /meck-canvas/ai/status
  (Canvas builds its own page, so page attachments never reached it).

## 0.24.0 – Dec. 19, 2026

- Photos in Canvas get the same "Alternative text" choice as every Meck image
  picker: the photo's own alt text (a DAM photo's DAM description),
  Decorative, or alt text written for this block only. Image card, Image and
  text item, Hero, Gradient hero and News story have new image_alt_mode and
  image_alt props (new component versions: run drush meck-canvas:upgrade).
- The settings panel shows what screen readers will read, or a warning when
  the photo has no alt text. "Alt text for this block" shows only when it is
  chosen.
- A photo with no alt text blocks publishing (MeckCanvasPhotoAlt constraint
  on nodes and Canvas pages), with a link to the card.
- AI: "Suggest alt text" (A06, looks at the photo; may use a name the card's
  text gives) and "Suggest" under short text fields (A01, plain language and
  AP style, as clickable cards). Shown to users with "Use AI suggestions on
  content forms".

## 0.23.3 – Dec. 19, 2026

- Hides the language button (EN) in Canvas's top bar. Translations open at
  /es/canvas/editor/… and /vi/canvas/editor/… when needed.

## 0.23.2 – Dec. 19, 2026

- The top bar's Save draft and Undo no longer blink on and off when the
  top bar has no room.
- The Save draft bar stays at the bottom of the panel when Canvas redraws
  the fields.

## 0.23.1 – Dec. 19, 2026

- When the top bar has no room, its Save draft and Undo hide instead of
  covering the right panel's tabs; the panel's bottom bar has Save draft and
  now Undo changes too.

## 0.23.0 – Dec. 19, 2026

- Photos: component photo fields accept Acquia DAM images and the site's
  Image media again, so photos already on pages stay valid (adding a photo
  to a card made with the earlier version failed). "Add media" offers only
  the DAM: no media library browsing and no uploads.

## 0.22.0 – Dec. 19, 2026

- A "Save draft" button at the bottom of the Page data, Content and Settings
  tabs. It saves the whole page, the same as Save draft in the top bar.

## 0.21.1 – Dec. 19, 2026

- The Duplicate / Move / Delete bar stays inside the visible preview when a
  section runs under the settings panel or above the top.

## 0.21.0 – Dec. 19, 2026

- Duplicate, Move up, Move down and Delete buttons on the selected section
  or component in the preview, like Layout Builder. They use Canvas's own
  menu, so undo and drafts work as usual.

## 0.20.0 – Dec. 19, 2026

- "Unpublished changes" lists only the page being edited, so Publish covers
  only that page. Shared regions, templates and components still show. A
  "Show all pages" link switches back to the whole site.

## 0.19.2 – Dec. 19, 2026

- Translated pages can publish layout changes again: turns off "Hide non
  translatable fields on translation forms" for node types with a Canvas
  layout, as Canvas does for its own pages.

## 0.15.6 – Dec. 19, 2026

- New Canvas pattern "Upcoming events" (the Events listing block).
- `drush meck-canvas:add-pattern <pattern> [nid] [--save]` adds a library
  pattern to the end of a page (the front page when no ID is given) as a new
  revision, without the Canvas editor.

## 0.15.5 – Dec. 19, 2026

- `drush meck-canvas:translate-news --since=YYYY-MM-DD [--languages=es,vi] [--dry-run]`:
  translates News and Meck News stories published on or after a date. Turns
  translation on for those types first (title, address, Details, Summary),
  prints the number of stories and an estimate of the words to translate,
  then queues and runs them like translate-now. Text inside a story's own
  Layout Builder blocks is not translated; those stories are counted.

## 0.15.4 – Dec. 18, 2026

- translate-site also translates literal t('…') text in the meck_uswds theme's
  PHP (Employment, Accessibility Support, the search page summary, No results
  found) and meck_search.site_settings (the search page summary when set).

## 0.15.3 – Dec. 18, 2026

- translate-site also translates views with a public page (such as Search
  results): page titles, exposed filter labels and placeholders, header and
  empty text.

## 0.15.2 – Dec. 18, 2026

- translate-site paces its requests and, when OpenAI refuses one (its
  per-minute limit), waits and tries again (5, 15, 30, 60 seconds) instead
  of leaving the text untranslated.

## 0.15.1 – Dec. 18, 2026

- translate-site also translates any other text Drupal showed on a page in
  one of the languages (not admin, edit or Canvas pages), such as text set
  in a module's code ("Was this page helpful?").

## 0.15.0 – Dec. 18, 2026

- Site text translation (src/SiteTranslate.php): everything around the
  page, with AI, into the languages pages are translated into.
  - Fixed text of the theme and County components ('…'|t in Twig,
    Drupal.t() in scripts): the official banner, "Was this page helpful?",
    Yes/No and the like, as interface translations.
  - Site text shown through t() with the context "meck site text" by
    meck_uswds 1.0.175: menu link titles (also the menus inherited from the
    County site) and the department name. Drupal lists it once a page shows
    it in another language.
  - Settings: blocks of the meck_uswds theme (footer contact, office
    location), the site name and the County front-end settings, by their
    settings schema (only text people read), as settings translations.
  Interface translations are marked customized (an import never replaces
  them); a translation is kept unless --refresh. Placeholders and HTML tags
  must come back unchanged, or the text is left untranslated.
- `drush meck-canvas:translate-site [--languages=es,vi] [--refresh]`.
- Cron translates new site text into the languages pages are translated
  into (once an AI provider is set).

## 0.14.4 – Dec. 18, 2026

- Blocks placed in Canvas (such as the hero with search: heading, intro,
  button and card text) are now translated too. Their settings schema
  decides what is text people read (types "label" and "text"); links,
  colors, IDs and choices are left as they are.

## 0.14.3 – Dec. 18, 2026

- Translations also keep email (mailto:) links and links to any mecknc.gov
  site: the AI module's link filter runs in its plain-text mode while a page
  is translated (javascript: and data: links, and links to sites the English
  page does not link to, are still removed).

## 0.14.2 – Dec. 18, 2026

- Translations keep the page's links. The AI module removes every link the
  AI returns unless its site is on its allowed list; while a page is
  translated, the sites its English version already links to are allowed
  too. A link the AI adds on its own is still removed.

## 0.14.1 – Dec. 18, 2026

- `drush meck-canvas:translate-now --all --languages=es,vi`: translates
  every published page that can be translated, into only the languages
  given (they must be active). The limit stays with each queued page, so
  pages left for cron are not translated into other languages.
- `drush meck-canvas:ai-setup [--model=...]`: connects AI Translate to
  ChatGPT (OpenAI). The key's value is read from the environment secrets
  file ($config['key.key.openai']['key_provider_settings']['key_value']),
  never saved in the database or the repository.

## 0.14.0 – Dec. 18, 2026

- County languages page (Configuration > Regional and language > County
  languages), laid out like Font Awesome icons: language tiles in Quick
  access (up to four, English first, arrows set the order), More languages
  (A to Z) and Inactive (every other language Drupal knows, plus Hmong, with
  a search). Buttons on each tile move it; Save adds any new active language
  to the site, named in its own language. Needs "Administer languages".
- The language select and automatic translation use the active languages
  from that page (until it is saved, the County's 22 of Dec. 18). An
  inactive language is no longer offered or translated; its translations
  are kept, and its addresses go to the page in English.
- A page's address in a language it is not translated into (for example
  /de/social-media-policy) now goes to the page in English instead of "Page
  not found": the address only exists in the languages a page has.
- New service meck_canvas.languages (src/Languages.php) with the names,
  flags and groups; config meck_canvas.languages.

## 0.13.1 – Dec. 18, 2026

- Visitors only see pages that are translated: a page's address in a
  language it is not published in sends them to the page's own language
  (302). The language menu (meck_uswds 1.0.168) lists only the languages the
  page is published in, and does not show on pages with no translations.
- Approved languages are now the County's list of 21 (in this order, after
  English): Spanish, Telugu, Vietnamese, French, Simplified and Traditional
  Chinese, Russian, Arabic, Portuguese, Haitian Creole, Korean, Gujarati,
  Hindi, Burmese, Nepali, Tamil, Hmong, Filipino, Ukrainian, Dari and German.
  Hmong (hmn) and Dari (prs) are custom languages; Dari is right to left.
  Run `drush meck-canvas:languages --save` to add the new ones.

## 0.13.0 – Dec. 18, 2026

- Automatic translation: when the English version of a page is published,
  it is translated with AI Translate into each approved language (Spanish,
  Vietnamese, Chinese (Simplified), Arabic, French, Korean, Russian,
  Portuguese) and the translations are published. An existing translation is
  brought up to date. Translations keep the English page's address under
  their prefix (/es/social-media-policy) and are noted as machine translated
  in the revision log. The queue runs after the publishing request and on
  cron; until an AI provider is set for translating text, it waits.
- `meck-canvas:languages [--save]` adds the approved languages, named in
  their own language, in the order of the Language access notice.
- `meck-canvas:translate-now [nids]` runs the translation queue.

## 0.12.0 – Dec. 18, 2026

- `meck-canvas:upgrade [--save]` moves saved pages, templates and patterns
  to the newest component versions, so opening a page's editor no longer
  makes a draft. Run it after each component release. Pages with someone's
  unpublished changes are left alone; drafts that only held such updates are
  discarded.
- `meck-canvas:roles [--save]` gives the roles Canvas permissions that match
  the editorial workflow: Content Contributors edit but do not publish;
  Communication Specialists and Department Webmasters publish (webmasters
  also save patterns); only Developers get the developer tools (code
  components, components, templates, folders, page template, brand kit).
- The Layers panel names each item after its text, for example
  "Quick link · Facebook" (patches/canvas-layer-names.patch, and names given
  when a page is saved). `meck-canvas:labels [--save]` names existing pages.
- Plainer help for icons.
- New County, Global and Service pages start with one section: a heading
  and a paragraph to replace.
- `meck-canvas:translation [--save]` turns on translation for the Canvas
  content types (each language shares the sections; the text is
  translated).
- AI Translate can translate the text of Canvas pages (a field text
  extractor for Canvas sections; only used when AI Translate is on).
- The Canvas Accordion takes heading and panel colors from the palette,
  checked for contrast as in Layout Builder; the converter carries Layout
  Builder accordion colors over.

## 0.11.2 – Dec. 18, 2026

- Brand icons in Canvas: the icon picker also offers the brand logos www
  allows (Facebook, Instagram, LinkedIn, X, YouTube and others), marked
  "(brand)" and drawn as their logos. Components already draw an icon with no
  solid version in its brand style, so nothing else changes.
- The converter carries brand icons over from Layout Builder instead of
  stopping the page.

## 0.11.1 – Dec. 18, 2026

- The icon picker in Canvas shows the icons: under the icon list, a grid of
  icons with their names, drawn from the self-hosted solid webfont, with a
  "Search icons" box. Picking an icon there sets the list, which is still
  what Canvas saves (the icon's name).

## 0.11.0 – Dec. 18, 2026

- The Meck pickers in Canvas's settings panel:
  - **Colors:** section backgrounds (meck_layouts 2.0.50 marks them as palette refs) and the color
    lists of cards and text offer the Meck color picker's colors, in its order and with its names,
    each radio button painted as its swatch. Canvas draws its forms with React and saves only
    standard radios, so the picker element itself (and its dialog) is not used there.
  - **Icons:** CTA card, Icon card, Quick link and Accordion panel icons offer the icons www allows,
    by name, in the solid style (a form input cannot show a glyph, and the picker's grid does not
    save in Canvas).
  - **Photos:** on a site with Acquia DAM images, photos are DAM images only and the Media Library
    dialog opens on the DAM tab, as the Meck media picker does.
- Accordion: a Canvas Accordion with Accordion panel components inside, one small form per panel.
  Layout Builder's Accordion block (every panel in one form, up to 25 rich text editors) froze
  Canvas's settings panel. Same markup, classes and script as the Meck Accordion; numbered steps
  come from a CSS counter. The converter turns Accordion blocks into it (an accordion with its own
  colors stops the page), and the library offers it instead of the block.

## 0.10.0 – Dec. 18, 2026

- `drush meck-canvas:patterns --save` adds 12 ready-made sections to the library's Patterns tab,
  chosen from what editors build most on *.mecknc.gov (1,336 pages on 47 sites): Hero banner with
  buttons, Heading and cards, Call to action, Questions and answers, Colored band, Latest news,
  Services, Two and three columns of text, Text with quick links beside it, Alert above text and
  Action cards. They are built through the Layout Builder converter, so they use the same
  components and settings as converted pages. Editors add one from a pattern's "…" menu (Insert) or
  by dragging it onto the page.

## 0.9.0 – Dec. 18, 2026

- The Canvas library is sorted like Layout Builder's "Choose a block": `drush meck-canvas:library
  --save` puts components in folders (Sections, Text and content, Cards, Photos and video, Listings,
  Forms, Page parts, and More for anything new) and removes the empty folders Canvas made from block
  categories. It turns off site parts editors never place by hand (header, footer,
  menus, moderation, search and facet blocks, the older Datum listings and the Meck theme's own
  components), unless a page or template already uses them. Reports only without `--save`.
- Meck blocks have plain names in the library: Accordion, Tabs, News listing, Events listing and
  more. The older Datum listings are marked "(older)".

## 0.8.0 – Dec. 18, 2026

- `drush meck-canvas:move-types`: moves the pages of the original Facility, Global, News, Page and
  Service types to their Meck types. Pages keep their node ID, address, revisions and workflow
  state; values in a field the Meck type lacks (Page title color) are left out and counted. Reports
  only unless `--save`.
- `drush meck-canvas:remove-layouts`: turns Layout Builder off for each type Canvas shows, deleting
  its pages' Layout Builder layouts. Only for a type whose template is on and whose pages are all
  converted. Reports only unless `--save`. Cannot be undone.
- Order on a site: `templates`, `move-types --save`, `convert --save`, `switch on`, check the pages,
  then `remove-layouts --save`. Meck Event and Meck Park templates are built from their Layout
  Builder display, so build them before removing it.

## 0.7.3 – Dec. 18, 2026

- The page comparison knows a DAM photo by its asset address, not its alt text: Layout Builder shows
  many with a file name or no alt text. A photo that loses its alt text in Canvas is reported.
  Replaces the alt text matching of 0.7.1.

## 0.7.2 – Dec. 18, 2026

- Fixed: the news story photo had no alt text in Canvas. The template now reads the photo's alt
  text, the County's (its DAM description). Run `drush meck-canvas:templates meck_news` again.

## 0.7.1 – Dec. 18, 2026

- The page comparison no longer reports a DAM photo as missing when Layout Builder shows it with its
  media name or DAM alt text and Canvas with the County's alt text (its DAM description).
- Share links count as the same when the only change is a title's trailing space, which Canvas trims.

## 0.7.0 – Dec. 17, 2026

- Templates for Meck Event and Meck Park: the site's own standard layout, then an area for a page's
  own sections.
- Meck Facility, Meck Historic Property and Meck Style Guide convert as section pages. A new facility
  or historic property starts with its type's standard sections.
- New component: Page details (an event's dates, a park's amenities, an address and more, read from
  the page's fields).

## 0.6.0 – Dec. 17, 2026

- Every Meck block that can stand alone is offered in Drupal Canvas, and the converter keeps its
  saved settings (checked with about 1,000 saved blocks from the Stage sites).
- `patches/canvas-block-settings.patch`: editing a page in Canvas keeps every block setting. Without
  it, Canvas dropped rows (videos, cards, facilities) and settings that have no field of their own.
- Block titles saved as off in older ways convert, and labels saved with line breaks are cleaned.

## 0.5.2 – Dec. 16, 2026

- Fixed: section pages lost their title band (breadcrumb, summary, title buttons and title color) in
  Drupal Canvas and showed a plain title. Canvas pages now use the theme's page template, as Layout
  Builder pages do.
- A new page starts with the title band and an empty content area. The purple title section is gone.

## 0.5.1 – Dec. 16, 2026

- New component: County form (a go.mecknc.gov form, by number). Embed code blocks that hold one
  convert to it; other embed code is reported.
- Fixed: the news title band failed on stories whose Published date has a time. It now reads the
  story's own date.
- Share on a news story uses the story's own address.
- The page comparison treats /node/12 and that page's friendly address as the same link.

## 0.5.0 – Dec. 16, 2026

- New components: Icon cards, Icon card, Extra link, CTA cards and CTA card.
- The Tabbed, YouTube gallery and live stream blocks work in Drupal Canvas.
- Blocks kept as blocks get any settings added since the page was saved.
- Fixed: Canvas stopped with an error on content types with a DAM photo, so the News template was not
  created.

## 0.4.1 – Dec. 16, 2026

- Photos from Acquia DAM use their DAM description as alt text in Canvas, as in every Meck component.
- Fixed: settings missing from an older saved block now get the same defaults the live page uses.
  Some cards' "Learn More" links would have become orange buttons.
- The page comparison also checks link and button styles.

## 0.4.0 – Dec. 16, 2026

- New components: Photo banner with gradient, and Buttons. Both convert from Layout Builder.
- Fixed: the conversion treated every Text block as empty and left its text out. No page had been
  saved.
- The conversion now shows each page both ways and compares them. A page that would lose words,
  headings, links, photos or embeds is stopped, and so is a page with a newer unpublished draft.
- `drush meck-canvas:compare meck_news` makes the same comparison for news.
- Saving a conversion keeps the page's changed date and workflow state.

## 0.3.0 – Dec. 16, 2026

- Templates for Meck News, Meck Page, Meck Global and Meck Service: `drush meck-canvas:templates`
  (saved turned off).
- Page conversion: `drush meck-canvas:convert` reports what would happen and saves with `--save`. A
  page with anything that has no exact match is left alone. Layout Builder layouts are kept.
- `drush meck-canvas:switch on|off` shows pages with Canvas or goes back to Layout Builder.
- Formatted text in Canvas uses the site's text formats, so headings, tables and videos are kept.
- News buttons and photo galleries come from the story. New Page title and Page content area
  components.

## 0.2.0 – Dec. 16, 2026

- New components: Heading, Hero, Quick links with Quick link, Image text with Image text item, and
  Image cards with Image card. Items are their own components inside a container, so each one can be
  moved, translated and edited on its own.

## 0.1.0 – Dec. 16, 2026

- Trial components for Drupal Canvas: News title band, News story and Text. Each one shows the
  template and styles of its Layout Builder block, so there is one design to maintain.
