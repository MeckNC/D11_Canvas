# Spec Delta

## MODIFIED Requirements

### Requirement: Outdated tracking

When the translatable source content of a page, or of any of another content
entity's component tree fields, changes, the system MUST flag the entity's
existing translations as outdated; publishing a translation MUST clear its
outdated flag.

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
