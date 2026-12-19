# translation-status

## Purpose

Give editors an at-a-glance view of how complete and how current each
translation is, across the whole site and within a single page, so they can see
what still needs work and which translations have drifted from the source.

## Requirements

### Requirement: Per-language translation status

The system MUST report, for each page and language, exactly one status:
`not_translated`, `draft`, `up_to_date`, or `outdated` (the source language is
reported as `source`).

#### Scenario: No translation and no draft

- **WHEN** a language has neither a published translation nor a draft
- **THEN** the system MUST report `not_translated`

#### Scenario: Draft in progress

- **WHEN** a language has an unpublished draft
- **THEN** the system MUST report `draft`

#### Scenario: Published and current

- **WHEN** a language has a published translation that is not flagged outdated and has no draft
- **THEN** the system MUST report `up_to_date`

#### Scenario: Node translation created in core

- **GIVEN** a node whose translation was created through core content translation, which copied the source's component strings into it
- **WHEN** none of its component strings have been published from this module, and it has no draft
- **THEN** the system MUST report `not_translated`, in the item's status, the status filter and the dashboard summary
- **AND** once its component strings are published from this module, the system MUST report `up_to_date`
- **AND** when core deletes that translation, a translation added again later MUST start as `not_translated`

### Requirement: Completeness percentage

The system MUST report a completeness percentage per page and language, counting
a prop as translated only when its target value is non-empty and differs from the
source. Props whose source is empty MUST NOT count toward the total.

#### Scenario: Partially translated page

- **WHEN** half of a page's translatable props (by count of props with source content) are translated to values differing from the source
- **THEN** the system MUST report approximately 50% complete

#### Scenario: Values equal to source do not count as translated

- **WHEN** a prop's target value equals its source value
- **THEN** that prop MUST NOT count toward completeness

### Requirement: Outdated tracking

The system MUST flag an entity's existing translations as outdated when the
translatable source content of a page, or of any component tree field of another
content entity, changes; publishing a translation MUST clear its outdated flag.

#### Scenario: Source content changes

- **WHEN** the source (default) translation's translatable strings change and the page is saved
- **THEN** the system MUST mark each existing non-source translation as outdated

#### Scenario: Node component strings change

- **WHEN** the source translation of a node changes a translatable string in any of its component tree fields and the node is saved
- **THEN** the system MUST mark each existing non-source translation of that node as outdated

#### Scenario: Non-translatable change does not flag outdated

- **WHEN** the source changes only in non-translatable ways (e.g. layout)
- **THEN** the system MUST NOT mark translations outdated

#### Scenario: Republishing clears outdated

- **WHEN** an outdated translation is published
- **THEN** the system MUST clear its outdated flag

### Requirement: Separate outdated tracking outside pages

For a page, the outdated flag MUST be core's `content_translation_outdated`.
For any other content entity, core's flag also covers fields translated through
core, so the system MUST track component staleness in its own record and MUST
NOT read or write core's flag.

#### Scenario: Core's outdated flag on a node is left alone

- **GIVEN** a node translation whose component strings were published from this module
- **WHEN** an editor flags it outdated in core, and its component strings are later published or marked reviewed here
- **THEN** the system MUST keep reporting `up_to_date` while only core's flag is set
- **AND** publishing or marking reviewed MUST NOT clear core's flag
- **AND** a change to the source's component strings MUST report `outdated` without setting core's flag, with the changed strings since the last publish
