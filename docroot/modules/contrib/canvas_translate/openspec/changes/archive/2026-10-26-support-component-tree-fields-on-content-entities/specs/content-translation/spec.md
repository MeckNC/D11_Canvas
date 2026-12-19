# Spec Delta

## ADDED Requirements

### Requirement: Component tree fields on any content entity

The system MUST let editors translate the component tree field of any content
entity whose bundle has content translation enabled and whose tree field is
translatable, such as a node with a Canvas Override layout. For entities other
than `canvas_page` the component tree strings are the only translatable rows;
title and other fields MUST be left to core's content translation.

#### Scenario: A node with an override layout is translatable

- **GIVEN** a node bundle with content translation enabled and a translatable `component_tree` field holding a layout
- **WHEN** the editor opens the dashboard
- **THEN** the node MUST be listed with one column per non-source language
- **AND** opening a language MUST show the node's component strings side by side, grouped by component

#### Scenario: Only the tree is offered for non-page entities

- **WHEN** the editor opens a node's translation
- **THEN** the editor MUST NOT offer rows for the node's title or other fields
- **AND** publishing MUST write only the component tree field of the target translation

#### Scenario: Publishing a node translation

- **WHEN** the editor publishes a node translation draft
- **THEN** the system MUST apply it exactly as for a page: onto the node's current stored structure, unconditionally, as a new revision
- **AND** the source and every other translation MUST be unchanged

#### Scenario: Translation is not enabled for the node bundle

- **GIVEN** content translation is disabled for the node's bundle, or its tree field is not translatable
- **WHEN** the editor requests that node's translation
- **THEN** the request MUST fail with `409 Conflict` and code `translation_not_enabled`
- **AND** the node MUST NOT be listed in the dashboard

#### Scenario: Entities without a tree are not listed

- **WHEN** a node's tree field is empty, or has no translatable strings
- **THEN** the dashboard MUST NOT list that node

#### Scenario: Update access is required

- **WHEN** a user with the workspace permission but without update access to a node requests its translation
- **THEN** the dashboard MUST NOT list it and its endpoints MUST deny the request (403)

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
language and status and searching by label.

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

### Requirement: Draft cleanup on page deletion

When a content entity with a component tree field (a page, or for example a
node) is deleted, the system MUST remove every language-scoped draft for that
entity, including drafts for languages that were never published.

#### Scenario: Deleting a page with an open draft

- **WHEN** a page that has an unpublished translation draft is deleted
- **THEN** the system MUST delete that draft so no orphaned draft remains

#### Scenario: Deleting a node with an open draft

- **WHEN** a node that has an unpublished translation draft is deleted
- **THEN** the system MUST delete that draft so no orphaned draft remains
