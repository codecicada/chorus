## MODIFIED Requirements

### Requirement: Delete a note

`notes_delete` SHALL require `id`, delete the note's file (to the Files trash bin when it is enabled), and return `{"deleted": <id>}`. A read-only note SHALL give `Note is read-only: <id>`. A note inside a shared folder with download disabled SHALL give `Not permitted: note <id>`, whatever `shareapi_allow_view_without_download` is, and SHALL stay.

#### Scenario: Delete a note

- **WHEN** a user calls `notes_delete` with the id of a note
- **THEN** the result is `{"deleted": <id>}`
- **AND** `notes_read` with that id gives `Not found: note <id>`

#### Scenario: Note in a shared folder without download

- **GIVEN** a folder of notes shared with the user with delete permission and download disabled
- **WHEN** the user calls `notes_delete` with the id of a note in it
- **THEN** the client gets the tool error `Not permitted: note <id>`
- **AND** the note is still there
