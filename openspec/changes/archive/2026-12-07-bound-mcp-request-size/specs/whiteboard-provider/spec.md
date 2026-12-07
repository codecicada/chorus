## ADDED Requirements

### Requirement: Element text length

The element `text` of `whiteboard_create` and `whiteboard_add_elements` SHALL have `maxLength` 4096.

#### Scenario: Text too long

- **WHEN** the user calls `whiteboard_add_elements` with one `text` element whose text has 4097 characters
- **THEN** the client gets the tool error `elements[0].text must be at most 4096 characters long`
- **AND** the board is unchanged
