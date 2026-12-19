# content-translation

## Purpose

Let editors translate Canvas page content (the `canvas_page` content entity)
in-house — without a third-party translation service — through a dedicated
workspace, with a creation-and-editing workflow that mirrors Canvas's own
draft-then-publish model and never loses source content.
## Requirements
### Requirement: Translation workspace access

The module MUST expose its translation workspace as a Canvas page extension,
restricted to users holding the `translate canvas content` permission, and all
per-page mutations MUST additionally require entity update access to that page.

#### Scenario: Authorized editor opens the workspace

- **WHEN** a user with the `translate canvas content` permission opens the Canvas Translate extension
- **THEN** the system MUST render the translation dashboard

#### Scenario: Unauthorized user is denied

- **WHEN** a user without the `translate canvas content` permission requests any Canvas Translate endpoint
- **THEN** the system MUST deny access

#### Scenario: Reading a translation requires page update access

- **WHEN** a user with the workspace permission but without update access to a page requests its side-by-side fields
- **THEN** the request MUST be denied (403)

### Requirement: Translation dashboard

The system MUST list every translatable page, and every other content entity
with a translatable component tree field, that the editor can update, showing,
for each configured non-source language, the translation state and a link into
the editor. An item's source language is the language that item was authored in,
which is not necessarily the site default language. The dashboard MUST
therefore offer the site default language as a target column whenever at least
one listed item has a different source language, and MUST NOT offer it when
every listed item is sourced in it. The dashboard MUST support filtering by
language and status and searching by label. Filtering MUST happen before
content entities are loaded, and the dashboard MUST page its list, so its cost
follows the page size rather than the amount of content on the site. Its
per-language progress and its draft and outdated counts MUST cover every
matching item, not only the loaded page.

#### Scenario: Listing pages with per-language state

- **WHEN** the editor opens the dashboard
- **THEN** the system MUST list each updatable page with one column per non-source language
- **AND** each cell MUST show that language's translation status

#### Scenario: An item is sourced in a non-default language

- **WHEN** the dashboard lists an item whose source language differs from the site default language
- **THEN** the site default language MUST be offered as a target column
- **AND** that item's cell in that column MUST show its translation status into the site default language

#### Scenario: Every item is sourced in the site default language

- **WHEN** every item the dashboard lists is sourced in the site default language
- **THEN** the site default language MUST NOT be offered as a target column

#### Scenario: The source language cell is not a translation target

- **WHEN** the dashboard shows an item's cell in that item's own source language
- **THEN** the cell MUST be labeled as the source language
- **AND** it MUST NOT show a translation status, completeness, or an action that opens the editor

#### Scenario: Filtering

- **WHEN** the editor filters by a language and a status
- **THEN** the system MUST list only items whose translation in that language has that status

#### Scenario: Filtering by status in any language

- **WHEN** the editor filters by a status without a language
- **THEN** the system MUST list only items where at least one non-source language has that status

#### Scenario: Paging

- **WHEN** more items match than fit on one page
- **THEN** the system MUST return one page of them with the total number of matches
- **AND** MUST load only the content entities on that page

#### Scenario: Items the editor can view but not translate

- **WHEN** the editor can view a matching item but not update (translate) it
- **THEN** the item MUST be listed, counted in the total and progress, and shown with its status
- **AND** it MUST NOT offer a way into the editor, or be publishable or discardable from the review queue

#### Scenario: Unpublished items the editor cannot view

- **WHEN** an item is unpublished and the editor may not view unpublished content of its type (for a node: neither their own unpublished content nor any, and no node grants module decides access; for a page: no page create, edit or delete permission)
- **THEN** the item MUST NOT be listed or counted, also not as a read-only row
- **AND** an item whose source is unpublished MUST count as unpublished even when one of its translations is published, since its row shows the source's label

#### Scenario: Progress covers every match

- **WHEN** the dashboard shows a page of a larger result
- **THEN** each language's progress (the share of matching items up to date in it) and the draft and outdated counts MUST cover every matching item

### Requirement: Side-by-side editor

The system MUST present, per page and target language, the translatable strings
grouped by component, each as a read-only source value beside an editable target
value. Plain-text props MUST use a text field; rich-text props (those carrying a
text format) MUST use the editor that text format configures, with the same
features and allowed markup as in Canvas.

#### Scenario: Opening a page for a target language

- **WHEN** the editor opens a page for a target language
- **THEN** the system MUST list every translatable string with its source value and current target value, grouped by component

#### Scenario: Rich text uses the format's editor

- **WHEN** a rich-text prop's text format uses CKEditor 5
- **THEN** its target value MUST be edited in CKEditor 5 configured by that format
- **AND** markup the format allows (such as headings, embedded media, or a managed link's `data-entity-*` attributes) MUST be kept in the editor

### Requirement: Draft autosave

While editing, the system MUST persist target edits as a language-scoped draft
without publishing them, so work is not lost and is not visible to readers until
published.

#### Scenario: Editing a field

- **WHEN** the editor changes a target value
- **THEN** the system MUST save the change to a draft keyed by the page and target language
- **AND** the published page MUST be unchanged until the draft is published

#### Scenario: A draft stays on its component

- **GIVEN** a draft for a component's string, whose row key names the component's UUID, not its position
- **WHEN** a component is inserted before it in the source, and the draft is then published
- **THEN** the draft's text MUST be written onto the same component, and the inserted one MUST keep its source text
- **AND** drafts saved with position keys before this change MUST be moved onto the UUID of the component then at that position by an update

### Requirement: Source fallback for untranslated content

The system MUST preserve the source value for every prop a translator has not
translated. Saving or publishing MUST never write an empty value over a prop
that has source content.

#### Scenario: Partial translation publishes without loss

- **WHEN** a translator translates some props, leaves others untranslated, and publishes
- **THEN** the untranslated props MUST retain their source value in the published translation
- **AND** publishing MUST NOT fail validation for an emptied required prop

#### Scenario: Untranslated props are surfaced as untranslated

- **WHEN** a prop's stored target value equals its source value
- **THEN** the editor MUST present that prop as untranslated (empty target)

### Requirement: Copy source

The system MUST let the editor copy a source value into the corresponding target
field, individually or for all currently-empty fields at once.

#### Scenario: Copy source then publish

- **WHEN** the editor copies source values into target fields and publishes
- **THEN** the published translation MUST contain those values
- **AND** the translation MUST NOT publish empty

### Requirement: Never write a non-translatable page field

The module MUST never write a non-translatable page field.

Publishing writes the target text onto the `title`, `description` and
`components` fields of the target translation. A write to a non-translatable
field lands on field values shared with the source language and overwrites the
original page (Canvas ships these base fields with `translatable: false`
overrides), so the module MUST never write a non-translatable field, at two
tiers:

- **Blocked** — translation cannot work at all: content translation is not
  enabled for the `canvas_page` bundle, or no written field is translatable.
  Loading the side-by-side editor, saving a draft, and publishing (single or
  batch) MUST fail with `409 Conflict` and a machine-readable `code` of
  `translation_not_enabled`, without modifying the page. The dashboard payload
  MUST carry `translationBlocked: true`, and the UI MUST hide the entire
  translation workspace behind setup instructions (what to enable, linking to
  the Content language settings page — without prescribing which fields to
  select) rather than a bare error string. The status report MUST surface this
  via a runtime requirement, as an error when the site is multilingual.
- **Excluded fields** — an individual field being non-translatable while
  others remain translatable is normal site configuration, not an error.
  Such fields MUST be excluded everywhere — editor rows, saved draft values,
  publish writes, completeness math, outdated tracking — while the rest of
  the workspace keeps working, and MUST NOT trigger any warning or notice.

#### Scenario: Workspace hidden when translation is not enabled

- **GIVEN** content translation is disabled for the `canvas_page` bundle (or
  no written field is translatable)
- **WHEN** the translator opens any translation surface or publishes a
  pending draft
- **THEN** the request MUST fail with `409 Conflict` and code `translation_not_enabled`
- **AND** the source page MUST be unchanged and any pending draft preserved
- **AND** the UI MUST show only setup instructions in place of the workspace

#### Scenario: A single non-translatable field is excluded silently

- **GIVEN** the `description` base field is not translatable while `title` and
  `components` are
- **WHEN** the translator opens the editor, drafts values (including one for
  `description`), and publishes
- **THEN** the editor MUST omit the `description` row without any warning
- **AND** publish MUST write the other fields and MUST NOT touch
  `description`'s (source-shared) storage

### Requirement: Publish translation

The system MUST publish a draft by writing the translated values onto the target
translation as a new revision, leaving the source translation and every other
translation unchanged, and MUST then clear the draft. The system MUST be able to
publish a single draft or, in one operation, a set of drafts selected from the
review workspace.

#### Scenario: Publishing a translation

- **WHEN** the editor publishes a target-language draft
- **THEN** the system MUST create a new revision carrying the translated values for that language
- **AND** the source and all other translations MUST be unchanged
- **AND** the draft MUST be cleared

### Requirement: Discard draft

The system MUST let the editor discard an in-progress draft, reverting the
target language to its last published state.

#### Scenario: Discarding a draft

- **WHEN** the editor discards a draft
- **THEN** the system MUST remove the draft and report the resulting published status

### Requirement: Draft cleanup on page deletion

The system MUST remove every language-scoped draft of a deleted content entity
with a component tree field (a page, or for example a node), including drafts
for languages that were never published.

#### Scenario: Deleting a page with an open draft

- **WHEN** a page that has an unpublished translation draft is deleted
- **THEN** the system MUST delete that draft so no orphaned draft remains

#### Scenario: Deleting a node with an open draft

- **WHEN** a node that has an unpublished translation draft is deleted
- **THEN** the system MUST delete that draft so no orphaned draft remains

### Requirement: Draft approval (review staging)

The system MUST support a review-staging step between drafting and publishing: a
reviewer can mark a pending draft approved, making that flag visible to the
dashboard and the editor. Approval is always scoped to the exact draft that was
reviewed and MUST be cleared automatically whenever that draft changes, is
discarded, or is published.

#### Scenario: Approving a pending draft

- **WHEN** a reviewer approves a pending draft
- **THEN** the system MUST set the draft's approved flag to TRUE
- **AND** the flag MUST be surfaced on the editor document and on the dashboard cell

#### Scenario: Approving with no pending draft is rejected

- **WHEN** approve is called and no draft exists for that page + language
- **THEN** the system MUST return 400 Bad Request

#### Scenario: Editing the draft clears the approval

- **WHEN** a draft is edited (autosaved) after it was approved
- **THEN** the approved flag MUST be cleared so the updated draft must be reviewed again

#### Scenario: Discarding the draft clears the approval

- **WHEN** an approved draft is discarded
- **THEN** the approved flag MUST be cleared together with the draft

#### Scenario: Publishing the draft clears the approval

- **WHEN** an approved draft is published
- **THEN** the approved flag MUST be cleared; the published document reports not-approved

#### Scenario: Unapprove withdraws a prior approval

- **WHEN** a reviewer calls unapprove on an approved draft
- **THEN** the system MUST clear the approved flag and return approved: FALSE

#### Scenario: Unapprove is a no-op when not approved

- **WHEN** unapprove is called and no approval is set
- **THEN** the system MUST return approved: FALSE without error

#### Scenario: Approve and unapprove require page update access

- **WHEN** a user without page update access calls approve or unapprove
- **THEN** the system MUST deny access (403)

### Requirement: Mark reviewed without rewrite

The system MUST let a translator mark an outdated translation reviewed —
accepting the existing values as still valid for the changed source — without
rewriting any values. Marking reviewed MUST clear the outdated flag and cut a
new revision so that future source changes are measured from this point.

#### Scenario: Mark reviewed clears the outdated flag

- **WHEN** a reviewer marks a published but outdated translation as reviewed
- **THEN** the system MUST set the outdated flag to FALSE and create a new revision
- **AND** every translated value MUST remain exactly as it was before

### Requirement: Review diff exposes pending changes

While a draft is pending, the system MUST expose, per changed field, the
currently-published target value (`targetWas`) so that a reviewer can diff what
will change on publish. The system MUST also expose, per changed source field
when the translation is outdated, the source value as it was at the last publish
(`sourceWas`), derived live from revision history.

#### Scenario: targetWas for a brand-new draft

- **WHEN** a draft is saved for a language that has no published translation
- **THEN** every field in the draft MUST carry targetWas: '' (all-added)

#### Scenario: targetWas for an updated draft

- **WHEN** a draft changes only some fields of an existing published translation
- **THEN** each changed field MUST carry the prior published value as targetWas
- **AND** unchanged fields MUST carry no targetWas

#### Scenario: sourceWas for changed source fields

- **WHEN** the translation is outdated and the editor opens it
- **THEN** each field whose source changed since the last publish MUST carry the prior source text as sourceWas
- **AND** fields whose source is unchanged MUST carry no sourceWas

### Requirement: Per-page translation overview

The system MUST offer an overview of a single page listing each of its
non-source languages with that language's translation status and a link into
the editor. Core's translation overview for a `canvas_page` (the "Translate"
operation and tab) MUST open this overview for that page, not the dashboard.

#### Scenario: Translate opens the page's overview

- **WHEN** the editor follows the "Translate" operation or tab of a page
- **THEN** the system MUST open the Canvas Translate overview of that page
- **AND** the overview MUST list each non-source language with its translation status

#### Scenario: Opening a language from the overview

- **WHEN** the editor selects a language on the page's overview
- **THEN** the system MUST open the side-by-side editor for that page and language

#### Scenario: Overview data is limited to the page

- **WHEN** the dashboard data is requested for a single page id
- **THEN** the system MUST return only that page, and no config items

### Requirement: Translation row operations

The operations of a page translation's row MUST lead with "Edit translation"
in entity listings that show one row per translation, opening the
side-by-side editor for that page and language, for users with the
`translate canvas content` permission and update access to the page. Core's
"Edit" operation on that row MUST be labelled "Edit original", since the
Canvas editor always opens the source. The original's row MUST be unchanged.

#### Scenario: Operations on a translation's row

- **WHEN** the editor opens the operations of a page translation's row
- **THEN** the first operation MUST be "Edit translation" into that language's editor
- **AND** core's "Edit" MUST be labelled "Edit original"

#### Scenario: Operations on the original's row

- **WHEN** the editor opens the operations of a page's original row
- **THEN** the system MUST NOT add "Edit translation" or relabel "Edit"

#### Scenario: Without the workspace permission (row operations)

- **WHEN** a user without the `translate canvas content` permission opens the operations of a page translation's row
- **THEN** the system MUST NOT offer "Edit translation"
- **AND** core's "Edit" MUST still be labelled "Edit original"

### Requirement: Language switcher translation links

The Canvas editor's language switcher MUST offer, for each configured language
other than the page's source language, "Edit translation" when the page has
that translation and "Add translation" when it does not, each opening
the side-by-side editor for that page and language. The system MUST offer
these links only to users with the `translate canvas content` permission and
update access to the page, and MUST keep the switcher's other options, such as
"Delete translation", unchanged.

#### Scenario: Existing translation

- **WHEN** the editor opens the options of a language the page is translated into
- **THEN** the system MUST offer "Edit translation" into that language's side-by-side editor
- **AND** "Delete translation" MUST still be offered where Canvas offers it

#### Scenario: Missing translation

- **WHEN** the editor opens the options of a language the page is not translated into
- **THEN** the system MUST offer "Add translation" into that language's side-by-side editor

#### Scenario: Source language

- **WHEN** the editor opens the options of the page's source language
- **THEN** the system MUST NOT offer "Edit translation" or "Add translation"

#### Scenario: Without the workspace permission (language switcher)

- **WHEN** a user without the `translate canvas content` permission opens the language switcher
- **THEN** the system MUST NOT offer "Edit translation" or "Add translation"

### Requirement: Rich text without an editor is edited as HTML

The translation editor MUST let a rich-text value be edited as HTML, instead
of in a substitute editor, when its format has no usable CKEditor 5 editor.
Markup the format's editor does not allow is handled as Canvas handles it.

#### Scenario: No editor available for the format

- **WHEN** a rich-text prop's format has no CKEditor 5 editor, or the editor fails to load
- **THEN** the field MUST be edited as HTML, with a notice explaining why
- **AND** publishing MUST write exactly the HTML the translator left

### Requirement: Rich text follows core's text format rules

The translation editor MUST apply the same text format rules as core's own
forms: a rich-text value MUST reach the editor only after core's text editor
XSS filter, and a rich-text field in a format the user may not use MUST be
read-only.

#### Scenario: Value with unsafe markup

- **WHEN** a rich-text source or target value contains markup core's text editor XSS filter removes, such as an event handler attribute or a `javascript:` URL
- **THEN** the editor MUST receive and display the filtered value

#### Scenario: Format the user may not use

- **WHEN** a rich-text field's format is one the user may not use
- **THEN** the field MUST be shown read-only, with a notice explaining why
- **AND** the format's editor MUST NOT be served to that user
- **AND** saving the translation MUST leave that field's value unchanged

### Requirement: Component tree fields on any content entity

The system MUST let editors translate every component tree field of any content
entity whose bundle has content translation enabled and whose tree field is
translatable, such as a node with a Canvas Override layout, or a node with one
tree field per exposed slot of its content template. For entities other than
`canvas_page` the component tree strings are the only translatable rows; title
and other fields MUST be left to core's content translation. Each component
row MUST be keyed by its tree field's name (`{field}.{uuid}.…`), so rows of
different tree fields never collide; a page's tree field is `components`.

#### Scenario: A node with an override layout is translatable

- **GIVEN** a node bundle with content translation enabled and a translatable `component_tree` field holding a layout
- **WHEN** the editor opens the dashboard
- **THEN** the node MUST be listed with one column per non-source language
- **AND** opening a language MUST show the node's component strings side by side, grouped by component

#### Scenario: Every tree field is translated

- **GIVEN** a node bundle with several translatable `component_tree` fields
- **WHEN** the editor opens a node's translation
- **THEN** the editor MUST offer the strings of every tree field, each row keyed by its field's name
- **AND** publishing MUST write each tree field from its own rows only
- **AND** a node MUST be listed when any one of its tree fields has content, even when another is empty

#### Scenario: Only the tree is offered for non-page entities

- **WHEN** the editor opens a node's translation
- **THEN** the editor MUST NOT offer rows for the node's title or other fields
- **AND** publishing MUST write only the component tree fields of the target translation

#### Scenario: Publishing a node translation

- **WHEN** the editor publishes a node translation draft
- **THEN** the system MUST apply it exactly as for a page: onto the node's current stored structure, unconditionally, as a new revision
- **AND** the source and every other translation MUST be unchanged

#### Scenario: A new node translation starts unpublished

- **WHEN** the editor publishes a draft into a language the node has no translation in yet
- **THEN** the new translation MUST be created unpublished, since its title and other fields are still the source's
- **AND** publishing into an existing translation MUST keep the published state its editor set through core

#### Scenario: The editor says a node translation is unpublished

- **WHEN** the editor opens a node translation that does not exist yet or is unpublished
- **THEN** the editor MUST say that publishing here does not publish the translation, and show the path of the node's core Translate tab to copy, since the extension iframe cannot navigate out of Canvas

#### Scenario: Translation is not enabled for the node bundle

- **GIVEN** content translation is disabled for the node's bundle, or none of its tree fields is translatable
- **WHEN** the editor requests that node's translation
- **THEN** the request MUST fail with `409 Conflict` and code `translation_not_enabled`
- **AND** the node MUST NOT be listed in the dashboard

#### Scenario: Entities without a tree are not listed

- **WHEN** every tree field of a node is empty
- **THEN** the dashboard MUST NOT list that node

#### Scenario: Update access is required

- **WHEN** a user with the workspace permission but without update access to a node's target translation reads, saves, approves, previews, publishes or AI-translates it, or withdraws its approval
- **THEN** the endpoint MUST deny the request (403), also when the user can update the source or another translation
- **AND** a translation that does not exist yet MUST be checked as it would be created, seeded from the source

### Requirement: Canvas content row operation

The system MUST offer "Translate Canvas content" in the entity listing
operations of a content entity other than `canvas_page` whose bundle is
translatable and whose component tree holds content, for users with the
`translate canvas content`
permission and update access to the entity. On the original's row it MUST open
the entity's translation overview; on a translation's row, the side-by-side
editor for that language.

#### Scenario: Operations on a node with Canvas content

- **WHEN** the editor opens the operations of a node whose tree holds content
- **THEN** the system MUST offer "Translate Canvas content" into that node's translation overview

#### Scenario: Operations on a node without Canvas content

- **WHEN** the editor opens the operations of a node whose tree fields are all empty
- **THEN** the system MUST NOT offer "Translate Canvas content"

### Requirement: Translation drafts are private to the workspace

Translation drafts MUST be held in storage owned by the translation workspace,
such that Canvas's content publish workflow neither lists them as pending changes
nor publishes them. A translation goes live only when published from the
translation workspace.

#### Scenario: Publishing source content does not publish a translation draft

- **WHEN** an editor publishes a page's default-language content through the Canvas editor's publish workflow
- **AND** that page has a pending translation draft in another language
- **THEN** the translation draft MUST remain unpublished and intact
- **AND** the draft's values MUST NOT be written to the page's other-language translation

#### Scenario: Translation drafts are absent from Canvas's pending changes

- **WHEN** a translation draft exists for a page
- **THEN** that draft MUST NOT appear in Canvas's list of pending auto-saved changes

### Requirement: Publish preserves concurrent structural changes

Publishing a translation MUST apply the draft's translated values onto the current
stored translation, so that a structural change (e.g. a component version update)
published after the draft was saved is preserved rather than overwritten by stale
structure carried in the draft.

#### Scenario: Publishing after a structural change preserves structure

- **WHEN** a component version update has been published to a page after a translation draft was saved
- **AND** the editor then publishes that translation draft
- **THEN** the published translation MUST carry the updated component structure
- **AND** the published translation MUST carry the draft's translated values

### Requirement: Review and batch publish translations

The system MUST provide a review workspace that lists every pending translation
draft, in every language, on the content entities with a component tree field
and the config layouts the editor can view. Drafts on items the editor cannot
update MUST be listed read-only, and MUST NOT be publishable or discardable
there. The system MUST let the editor publish a selected set of drafts in one
operation. Publishing the selected content drafts MUST be all-or-nothing: if any
of them fails validation, has no stored draft, or targets a translation the
editor cannot update, the system MUST publish none of them and leave every draft
intact. Selected config layout drafts MUST be published after the content
drafts, each in its own request.

#### Scenario: Reviewing pending drafts

- **WHEN** the editor opens the review workspace
- **THEN** the system MUST list each item and language that has a pending draft
- **AND** items without a pending draft MUST NOT appear

#### Scenario: Publishing a selected set of drafts

- **WHEN** the editor selects multiple pending drafts and publishes them
- **THEN** the system MUST publish each selected draft as described in "Publish translation"
- **AND** each published draft MUST be cleared
- **AND** unselected drafts, the source, and every other translation MUST be unchanged

#### Scenario: Multiple languages of one page publish as one revision

- **WHEN** the editor publishes drafts for two languages of the same page in one operation
- **THEN** the system MUST apply both translations to that page and create a single new revision

#### Scenario: Batch publish is all-or-nothing

- **WHEN** a batch of content drafts includes one draft that fails validation, has no stored draft, or targets a translation the editor cannot update
- **THEN** the system MUST publish none of the content drafts in that batch
- **AND** every draft in the batch MUST remain unpublished and intact

