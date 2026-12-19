# Spec Delta

## MODIFIED Requirements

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

#### Scenario: Progress covers every match

- **WHEN** the dashboard shows a page of a larger result
- **THEN** each language's progress (the share of matching items up to date in it) and the draft and outdated counts MUST cover every matching item

### Requirement: Component tree fields on any content entity

The system MUST let editors translate every component tree field of any content
entity whose bundle has content translation enabled and whose tree field is
translatable, such as a node with a Canvas Override layout, or a node with one
tree field per exposed slot of its content template. For entities other than
`canvas_page` the component tree strings are the only translatable rows; title
and other fields MUST be left to core's content translation. Each component
row MUST be keyed by its tree field's name (`{field}.{delta}.…`), so rows of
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

#### Scenario: Translation is not enabled for the node bundle

- **GIVEN** content translation is disabled for the node's bundle, or none of its tree fields is translatable
- **WHEN** the editor requests that node's translation
- **THEN** the request MUST fail with `409 Conflict` and code `translation_not_enabled`
- **AND** the node MUST NOT be listed in the dashboard

#### Scenario: Entities without a tree are not listed

- **WHEN** every tree field of a node is empty
- **THEN** the dashboard MUST NOT list that node

#### Scenario: Update access is required

- **WHEN** a user with the workspace permission but without update access to a node requests its translation
- **THEN** the dashboard MUST NOT list it and its endpoints MUST deny the request (403)

## ADDED Requirements

### Requirement: Canvas content row operation

In entity listings, the operations of a content entity other than `canvas_page`
whose bundle is translatable and whose component tree holds content MUST offer
"Translate Canvas content", for users with the `translate canvas content`
permission and update access to the entity. On the original's row it MUST open
the entity's translation overview; on a translation's row, the side-by-side
editor for that language.

#### Scenario: Operations on a node with Canvas content

- **WHEN** the editor opens the operations of a node whose tree holds content
- **THEN** the system MUST offer "Translate Canvas content" into that node's translation overview

#### Scenario: Operations on a node without Canvas content

- **WHEN** the editor opens the operations of a node whose tree fields are all empty
- **THEN** the system MUST NOT offer "Translate Canvas content"
