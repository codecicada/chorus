## ADDED Requirements

### Requirement: Element id length

The element `id`, `from` and `to` of `whiteboard_create` and `whiteboard_add_elements` SHALL have `maxLength` 255.

#### Scenario: Id too long

- **WHEN** the user calls `whiteboard_add_elements` with one rectangle whose `id` has 256 characters
- **THEN** the client gets the tool error `elements[0].id must be at most 255 characters long`
- **AND** the board is unchanged

#### Scenario: Arrow end too long

- **WHEN** the user calls `whiteboard_create` with one arrow whose `from` has 256 characters
- **THEN** the client gets the tool error `elements[0].from must be at most 255 characters long`
- **AND** no file is created
