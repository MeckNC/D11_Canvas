## MODIFIED Requirements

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

## ADDED Requirements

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
