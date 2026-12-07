## MODIFIED Requirements

### Requirement: Read a note

`notes_read` SHALL require `id` and return the note with its content. A note larger than 1048576 bytes SHALL give the tool error `The note has <size> bytes. This tool reads at most 1048576 bytes.` A note in a share whose content the user may not see SHALL give the tool error `Not permitted: note <id>`.

#### Scenario: Note too large

- **GIVEN** a note of 2000000 bytes
- **WHEN** a user calls `notes_read` with its id
- **THEN** the client gets that tool error and no content

#### Scenario: Note in a share whose content the user may not see

- **GIVEN** a note shared with the user with download disabled, and `shareapi_allow_view_without_download` off
- **WHEN** the user calls `notes_read` with its id
- **THEN** the client gets the tool error `Not permitted: note <id>` and no content

### Requirement: Update a note

`notes_update` SHALL require `id`, change only the fields given among `title`, `content`, `category` and `favorite`, and return the note. With no field to change it SHALL give the tool error `Give at least one field to change`. A read-only note SHALL give the tool error `Note is read-only: <id>`. A note in a share whose content the user may not see SHALL give the tool error `Not permitted: note <id>`, and the note SHALL be unchanged.

#### Scenario: Update a note

- **GIVEN** the note `Shopping` with content `milk` in category `Home`
- **WHEN** a user calls `notes_update` with its id and content `milk, bread`
- **THEN** the result has content `milk, bread`, title `Shopping` and category `Home`

#### Scenario: Read-only note

- **GIVEN** a note shared with the user without edit rights
- **WHEN** the user calls `notes_update` with its id and content `x`
- **THEN** the client gets the tool error `Note is read-only: <id>`

#### Scenario: Note in a share whose content the user may not see

- **GIVEN** a note shared with the user with edit rights and download disabled, and `shareapi_allow_view_without_download` off
- **WHEN** the user calls `notes_update` with its id and title `Renamed`
- **THEN** the client gets the tool error `Not permitted: note <id>`
- **AND** the note is unchanged
