# Spec Delta

## ADDED Requirements

### Requirement: Preview for any content entity with a component tree

The preview MUST be offered for every content entity the workspace can
translate, not only pages, rendering the entity's full view mode in the target
language with the draft applied.

#### Scenario: Previewing a node translation

- **WHEN** the editor enables the preview while translating a node
- **THEN** the system MUST render the node in the target language with the current draft applied
- **AND** the node MUST NOT be modified
