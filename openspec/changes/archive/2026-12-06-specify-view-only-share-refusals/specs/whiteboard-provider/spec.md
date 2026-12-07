## MODIFIED Requirements

### Requirement: Board path errors

Every tool that takes `path` SHALL give `Not a whiteboard: /<path>` for a path that does not end in `.whiteboard`, `Not found: /<path>` for a missing board, `Not a readable board: /<path>` for a file that is not board JSON, and `Not permitted: /<path>` for a board the user may not access or change.

#### Scenario: Not a whiteboard

- **WHEN** a user calls `whiteboard_read` with path `notes.txt`
- **THEN** the client gets the tool error `Not a whiteboard: /notes.txt`

## ADDED Requirements

### Requirement: Boards a share withholds

`whiteboard_read` and `whiteboard_add_elements` SHALL give `Not permitted: /<path>` for a board in a share whose content the user may not see, and `whiteboard_add_elements` SHALL then leave the board unchanged.

#### Scenario: Board in a share whose content the user may not see

- **GIVEN** the board `Shared/plan.whiteboard` is shared with the user with download disabled, and `shareapi_allow_view_without_download` is off
- **WHEN** the user calls `whiteboard_read` or `whiteboard_add_elements` with path `Shared/plan.whiteboard`
- **THEN** the client gets the tool error `Not permitted: /Shared/plan.whiteboard`
- **AND** the board is unchanged
